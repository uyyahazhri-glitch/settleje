<?php
declare(strict_types=1);

/**
 * Admin > Runner Management: data access, filtering and validation.
 *
 * Reuses the Customer Management helpers (month boundaries, date format, status badge, id parser).
 * Admin access to runners is view-only plus Activate/Deactivate: no function here changes personal information.
 * Every query uses PDO prepared statements. password_hash and qr_image_path are never selected or changed here.
 */

require_once __DIR__ . '/customer_admin.php';

const RUNNER_PER_PAGE     = 10;
const RUNNER_STATUSES     = ['Active', 'Inactive'];       // runners.account_status
const RUNNER_AVAILABILITY = ['Online', 'Offline'];        // runners.availability (a separate field)
const RUNNER_GENDERS      = ['Male', 'Female'];

/** Reads and whitelists the list filters from $_GET (prefix '') or hidden POST fields (prefix 'f_'). */
function runner_filters(array $src, string $prefix = ''): array
{
    $f = customer_filters($src, $prefix);    // q, status, gender, period, page (same whitelisting rules)
    $availability = (string) ($src[$prefix . 'availability'] ?? '');
    $f['availability'] = in_array($availability, RUNNER_AVAILABILITY, true) ? $availability : '';
    return $f;
}

function runner_query_string(array $filters, array $override = []): string
{
    $f = array_merge($filters, $override);
    $params = [];
    foreach (['q', 'status', 'availability', 'gender', 'period'] as $key) {
        if (($f[$key] ?? '') !== '') {
            $params[$key] = $f[$key];
        }
    }
    if ((int) $f['page'] > 1) {
        $params['page'] = (int) $f['page'];
    }
    return http_build_query($params);
}

function runner_list_url(array $filters, array $override = []): string
{
    $qs = runner_query_string($filters, $override);
    return url('admin/runners/index.php') . ($qs !== '' ? '?' . $qs : '');
}

/** Returns [whereSql, params] for search + filters. */
function runner_where(array $f): array
{
    $conditions = [];
    $params     = [];

    if ($f['q'] !== '') {
        $like = '%' . str_replace(['|', '%', '_'], ['||', '|%', '|_'], $f['q']) . '%';
        $conditions[] = "(name LIKE :q1 ESCAPE '|'"
            . " OR CAST(runner_id AS CHAR) LIKE :q2 ESCAPE '|'"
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
    if ($f['availability'] !== '') {
        $conditions[] = 'availability = :availability';
        $params[':availability'] = $f['availability'];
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

/** Statistics cards, calculated live. Account status and availability are counted independently. */
function runner_stats(PDO $pdo): array
{
    $row = $pdo->query(
        "SELECT COUNT(*) AS total,
                COALESCE(SUM(account_status = 'Active'), 0)   AS active,
                COALESCE(SUM(account_status = 'Inactive'), 0) AS inactive,
                COALESCE(SUM(availability = 'Online'), 0)     AS online
         FROM runners"
    )->fetch();

    return [
        'total'    => (int) $row['total'],
        'active'   => (int) $row['active'],
        'inactive' => (int) $row['inactive'],
        'online'   => (int) $row['online'],
    ];
}

/** One page of runners, newest first. Returns [rows, total, page, pages]. */
function runner_fetch_page(PDO $pdo, array $f): array
{
    [$where, $params] = runner_where($f);

    $count = $pdo->prepare("SELECT COUNT(*) FROM runners {$where}");
    $count->execute($params);
    $total = (int) $count->fetchColumn();

    $pages  = max(1, (int) ceil($total / RUNNER_PER_PAGE));
    $page   = min((int) $f['page'], $pages);
    $offset = ($page - 1) * RUNNER_PER_PAGE;

    $stmt = $pdo->prepare(
        "SELECT runner_id, name, student_id, email, phone_number, gender, availability, account_status, created_at
         FROM runners {$where}
         ORDER BY created_at DESC, runner_id DESC
         LIMIT " . RUNNER_PER_PAGE . ' OFFSET ' . $offset
    );
    $stmt->execute($params);

    return [$stmt->fetchAll(), $total, $page, $pages];
}

/** Single runner (never includes password_hash). */
function runner_find(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare(
        'SELECT runner_id, name, student_id, email, phone_number, gender, availability, account_status, created_at, updated_at
         FROM runners WHERE runner_id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/* ------------------------------------------------------------------ */
/* Account status                                                     */
/* ------------------------------------------------------------------ */

/**
 * Activates / deactivates a runner. Returns 'updated', 'unchanged', 'missing', 'no_subscription' or 'error'. Runners are never deleted.
 * Deactivating also sets availability to Offline in the same statement, so an Inactive runner is never Online.
 * Activating leaves availability exactly as it is.
 */
function runner_set_status(PDO $pdo, int $id, string $status): string
{
    if (!in_array($status, RUNNER_STATUSES, true)) {
        return 'error';
    }
    try {
        $runner = runner_find($pdo, $id);
        if ($runner === null) {
            return 'missing';
        }
        if ($runner['account_status'] === $status) {
            return 'unchanged';
        }
        if ($status === 'Active') {
            // An account can be Active only while the runner has a valid subscription (approve the payment instead).
            require_once __DIR__ . '/runner_subscription.php';
            if (!rs_has_valid_subscription($pdo, $id)) {
                return 'no_subscription';
            }
        }
        $sql = $status === 'Inactive'
            ? "UPDATE runners SET account_status = 'Inactive', availability = 'Offline' WHERE runner_id = :id"
            : "UPDATE runners SET account_status = 'Active' WHERE runner_id = :id";
        $pdo->prepare($sql)->execute([':id' => $id]);
        return 'updated';
    } catch (PDOException $ex) {
        error_log('SettleJe runner status error: ' . $ex->getMessage());
        return 'error';
    }
}

/* ------------------------------------------------------------------ */
/* View helpers                                                       */
/* ------------------------------------------------------------------ */

function runner_availability_badge(string $availability): string
{
    $class = $availability === 'Online' ? 'status-online' : 'status-offline';
    return '<span class="status-badge ' . $class . '">' . e($availability) . '</span>';
}

/** Confirmation dialog for activating/deactivating a runner (driven by assets/js/admin.js). */
function runner_status_modal(string $back, array $filters): void
{
    ?>
<dialog class="modal" id="status-modal" data-noun="runner" aria-labelledby="status-modal-title">
  <form method="post" action="<?= e(url('admin/runners/update_status.php')) ?>" class="modal-card">
    <?= csrf_field() ?>
    <input type="hidden" name="runner_id" value="" data-modal-id>
    <input type="hidden" name="new_status" value="" data-modal-status>
    <input type="hidden" name="back" value="<?= e($back) ?>">
    <?php foreach (['q', 'status', 'availability', 'gender', 'period'] as $key): ?>
      <input type="hidden" name="f_<?= e($key) ?>" value="<?= e((string) $filters[$key]) ?>">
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
