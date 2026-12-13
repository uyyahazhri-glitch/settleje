<?php
declare(strict_types=1);

/**
 * Admin > Customer Management: data access, filtering and validation.
 *
 * Reuses db(), e(), url(), csrf_* and flash_* from the existing includes.
 * Every query uses PDO prepared statements. password_hash is never selected.
 */

require_once __DIR__ . '/auth.php';

const CUSTOMER_PER_PAGE = 10;
const CUSTOMER_FILTER_GENDERS = ['Male', 'Female'];       // options of the list filter
const CUSTOMER_STATUSES = ['Active', 'Inactive'];
const CUSTOMER_PERIODS  = ['this_month' => 'This Month', 'last_month' => 'Last Month'];

/* Month boundaries are calculated by MySQL itself so they always use the same clock as created_at. */
const SQL_MONTH_START      = "DATE_FORMAT(CURDATE(), '%Y-%m-01')";
const SQL_NEXT_MONTH_START = "DATE_FORMAT(CURDATE() + INTERVAL 1 MONTH, '%Y-%m-01')";
const SQL_PREV_MONTH_START = "DATE_FORMAT(CURDATE() - INTERVAL 1 MONTH, '%Y-%m-01')";

/* ------------------------------------------------------------------ */
/* Filters                                                            */
/* ------------------------------------------------------------------ */

/**
 * Reads and whitelists the list filters from $_GET (prefix '') or from hidden POST fields (prefix 'f_').
 * Returns ['q', 'status', 'gender', 'period', 'page'].
 */
function customer_filters(array $src, string $prefix = ''): array
{
    $q = trim((string) ($src[$prefix . 'q'] ?? ''));
    $q = mb_check_encoding($q, 'UTF-8') ? mb_substr(preg_replace('/\s+/u', ' ', $q) ?? '', 0, 100) : '';

    $status = (string) ($src[$prefix . 'status'] ?? '');
    $gender = (string) ($src[$prefix . 'gender'] ?? '');
    $period = (string) ($src[$prefix . 'period'] ?? '');

    return [
        'q'      => $q,
        'status' => in_array($status, CUSTOMER_STATUSES, true) ? $status : '',
        'gender' => in_array($gender, CUSTOMER_FILTER_GENDERS, true) ? $gender : '',
        'period' => isset(CUSTOMER_PERIODS[$period]) ? $period : '',
        'page'   => max(1, (int) ($src[$prefix . 'page'] ?? 1)),
    ];
}

/** Builds a query string from the filters, leaving out empty/default values. */
function customer_query_string(array $filters, array $override = []): string
{
    $f = array_merge($filters, $override);
    $params = [];
    foreach (['q', 'status', 'gender', 'period'] as $key) {
        if ($f[$key] !== '') {
            $params[$key] = $f[$key];
        }
    }
    if ((int) $f['page'] > 1) {
        $params['page'] = (int) $f['page'];
    }
    return http_build_query($params);
}

function customer_list_url(array $filters, array $override = []): string
{
    $qs = customer_query_string($filters, $override);
    return url('admin/customers/index.php') . ($qs !== '' ? '?' . $qs : '');
}

/** Returns [whereSql, params] for the combined search + filters. */
function customer_where(array $f): array
{
    $conditions = [];
    $params     = [];

    if ($f['q'] !== '') {
        // '|' is the LIKE escape character so that typed % and _ are matched literally.
        $like = '%' . str_replace(['|', '%', '_'], ['||', '|%', '|_'], $f['q']) . '%';
        // Native prepared statements cannot reuse a named parameter, so each column has its own.
        $conditions[] = "(name LIKE :q1 ESCAPE '|'"
            . " OR CAST(customer_id AS CHAR) LIKE :q2 ESCAPE '|'"
            . " OR student_id LIKE :q3 ESCAPE '|'"
            . " OR email LIKE :q4 ESCAPE '|'"
            . " OR phone_number LIKE :q5 ESCAPE '|')";
        for ($i = 1; $i <= 5; $i++) {
            $params[':q' . $i] = $like;
        }
    }
    if ($f['status'] !== '') {
        $conditions[] = 'account_status = :status';
        $params[':status'] = $f['status'];
    }
    if ($f['gender'] !== '') {
        $conditions[] = 'gender = :gender';
        $params[':gender'] = $f['gender'];
    }
    if ($f['period'] === 'this_month') {
        $conditions[] = 'created_at >= ' . SQL_MONTH_START . ' AND created_at < ' . SQL_NEXT_MONTH_START;
    } elseif ($f['period'] === 'last_month') {
        $conditions[] = 'created_at >= ' . SQL_PREV_MONTH_START . ' AND created_at < ' . SQL_MONTH_START;
    }

    return [$conditions ? 'WHERE ' . implode(' AND ', $conditions) : '', $params];
}

/* ------------------------------------------------------------------ */
/* Queries                                                            */
/* ------------------------------------------------------------------ */

/** Statistics cards (all calculated live from the customers table). */
function customer_stats(PDO $pdo): array
{
    $sql = "SELECT COUNT(*) AS total,
                   COALESCE(SUM(account_status = 'Active'), 0)   AS active,
                   COALESCE(SUM(account_status = 'Inactive'), 0) AS inactive,
                   COALESCE(SUM(created_at >= " . SQL_MONTH_START . ' AND created_at < ' . SQL_NEXT_MONTH_START . "), 0) AS new_this_month
            FROM customers";
    $row = $pdo->query($sql)->fetch();

    return [
        'total'          => (int) $row['total'],
        'active'         => (int) $row['active'],
        'inactive'       => (int) $row['inactive'],
        'new_this_month' => (int) $row['new_this_month'],
    ];
}

/** One page of customers for the current filters, newest first. Returns [rows, total, page, pages]. */
function customer_fetch_page(PDO $pdo, array $f): array
{
    [$where, $params] = customer_where($f);

    $count = $pdo->prepare("SELECT COUNT(*) FROM customers {$where}");
    $count->execute($params);
    $total = (int) $count->fetchColumn();

    $pages  = max(1, (int) ceil($total / CUSTOMER_PER_PAGE));
    $page   = min((int) $f['page'], $pages);
    $offset = ($page - 1) * CUSTOMER_PER_PAGE;

    // LIMIT/OFFSET are integers computed above, never user text.
    $stmt = $pdo->prepare(
        "SELECT customer_id, name, student_id, email, phone_number, gender, account_status, created_at
         FROM customers {$where}
         ORDER BY created_at DESC, customer_id DESC
         LIMIT " . CUSTOMER_PER_PAGE . ' OFFSET ' . $offset
    );
    $stmt->execute($params);

    return [$stmt->fetchAll(), $total, $page, $pages];
}

/** Single customer (never includes password_hash). */
function customer_find(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare(
        'SELECT customer_id, name, student_id, email, phone_number, gender, account_status, created_at, updated_at
         FROM customers WHERE customer_id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/**
 * Reads a positive integer id from a request value, or null.
 * Digits only; leading zeros are accepted because the customer_id column can return zero-padded values
 * such as "0000000003" (FILTER_VALIDATE_INT rejects those, which caused "Invalid request.").
 */
function customer_id_from($value): ?int
{
    if (!is_int($value) && !is_string($value)) {
        return null;
    }
    $text = (string) $value;
    if (!ctype_digit($text) || strlen($text) > 12) {
        return null;
    }
    $id = (int) $text;
    return $id >= 1 ? $id : null;
}

/* ------------------------------------------------------------------ */
/* Account status                                                     */
/* ------------------------------------------------------------------ */

/** Returns 'updated', 'unchanged', 'missing' or 'error'. Customers are never deleted. */
function customer_set_status(PDO $pdo, int $id, string $status): string
{
    if (!in_array($status, CUSTOMER_STATUSES, true)) {
        return 'error';
    }
    try {
        $customer = customer_find($pdo, $id);
        if ($customer === null) {
            return 'missing';
        }
        if ($customer['account_status'] === $status) {
            return 'unchanged';
        }
        $stmt = $pdo->prepare('UPDATE customers SET account_status = :status WHERE customer_id = :id');
        $stmt->execute([':status' => $status, ':id' => $id]);
        return 'updated';
    } catch (PDOException $ex) {
        error_log('SettleJe customer status error: ' . $ex->getMessage());
        return 'error';
    }
}

/* ------------------------------------------------------------------ */
/* View helpers                                                       */
/* ------------------------------------------------------------------ */

function customer_status_badge(string $status): string
{
    $class = $status === 'Active' ? 'status-active' : 'status-inactive';
    return '<span class="status-badge ' . $class . '">' . e($status) . '</span>';
}

function customer_format_date(?string $value, bool $withTime = false): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    $dt = DateTime::createFromFormat('Y-m-d H:i:s', $value);
    return $dt ? $dt->format($withTime ? 'd M Y, g:i A' : 'd M Y') : e($value);
}

/**
 * Shared confirmation dialog for activating/deactivating an account.
 * $back = 'list' (return to the filtered list) or 'view' (return to the details page).
 */
function customer_status_modal(string $back, array $filters): void
{
    ?>
<dialog class="modal" id="status-modal" aria-labelledby="status-modal-title">
  <form method="post" action="<?= e(url('admin/customers/update_status.php')) ?>" class="modal-card">
    <?= csrf_field() ?>
    <input type="hidden" name="customer_id" value="" data-modal-id>
    <input type="hidden" name="new_status" value="" data-modal-status>
    <input type="hidden" name="back" value="<?= e($back) ?>">
    <?php foreach (['q', 'status', 'gender', 'period'] as $key): ?>
      <input type="hidden" name="f_<?= e($key) ?>" value="<?= e($filters[$key]) ?>">
    <?php endforeach; ?>
    <input type="hidden" name="f_page" value="<?= e((string) $filters['page']) ?>">

    <h2 id="status-modal-title" data-modal-title>Change account status</h2>
    <p class="modal-question" data-modal-question></p>
    <p class="modal-customer" data-modal-customer></p>
    <p class="muted modal-note" data-modal-note></p>

    <div class="modal-actions">
      <button type="button" class="btn btn-outline" data-modal-cancel>Cancel</button>
      <button type="submit" class="btn btn-primary" data-modal-confirm>Confirm</button>
    </div>
  </form>
</dialog>
    <?php
}
