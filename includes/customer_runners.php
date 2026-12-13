<?php
declare(strict_types=1);

/**
 * Customer > Select Runner (Find Runner + Select Runner in one feature). Read-only for runners.
 *
 * Runner data comes from the existing `runners` table only (name, gender, availability, account_status, created_at)
 * plus a count of the runner's Completed orders. availability is ALWAYS read from runners.availability; nothing here
 * can change it. There is no profile-picture or description column, so none is shown. Contact details are not shown.
 *
 * WHERE THE SELECTION IS KEPT: in the customer's own PHP session ($_SESSION['selected_runner']), together with the
 * customer's id. No database table, column or order is used. The selection is private to the logged-in customer's
 * session and is cleared on logout. The future Create Order page must call cr_revalidate_selection(), which re-reads
 * the runner from the database and re-checks Active + Online at the moment of use.
 */

require_once __DIR__ . '/customer_dashboard.php';      // order_admin.php chain: customer_format_date(), runner_availability_badge(), customer_id_from()
require_once __DIR__ . '/runner_subscription.php';       // rs_sql_valid(): Active account + valid subscription

const CR_PER_PAGE      = 9;
const CR_AVAILABILITY  = ['Online', 'Offline'];                     // runners.availability
const CR_GENDERS       = ['Male', 'Female'];                        // runners.gender (optional column value)
const CR_SORTS         = ['online' => 'Online first', 'name_asc' => 'Name A–Z', 'name_desc' => 'Name Z–A'];

/* ------------------------------------------------------------------ */
/* Filters                                                            */
/* ------------------------------------------------------------------ */

/** Cleans GET/POST input to known-good values (anything unexpected is ignored). */
function cr_filters(array $src): array
{
    $q = is_string($src['q'] ?? null) ? trim($src['q']) : '';
    $q = mb_substr($q, 0, 100);
    $availability = is_string($src['availability'] ?? null) && in_array($src['availability'], CR_AVAILABILITY, true) ? $src['availability'] : '';
    $gender       = is_string($src['gender'] ?? null) && in_array($src['gender'], CR_GENDERS, true) ? $src['gender'] : '';
    $sort         = is_string($src['sort'] ?? null) && isset(CR_SORTS[$src['sort']]) ? $src['sort'] : 'online';
    $page         = is_string($src['page'] ?? null) && ctype_digit($src['page']) && strlen($src['page']) <= 6 ? max(1, (int) $src['page']) : 1;
    return ['q' => $q, 'availability' => $availability, 'gender' => $gender, 'sort' => $sort, 'page' => $page];
}

function cr_query_string(array $f, array $override = []): string
{
    $f = array_merge($f, $override);
    $p = [];
    foreach (['q', 'availability', 'gender'] as $k) {
        if ($f[$k] !== '') {
            $p[$k] = $f[$k];
        }
    }
    if ($f['sort'] !== 'online') {
        $p['sort'] = $f['sort'];
    }
    if ((int) $f['page'] > 1) {
        $p['page'] = (int) $f['page'];
    }
    return http_build_query($p);
}

function cr_list_url(array $f, array $override = []): string
{
    $qs = cr_query_string($f, $override);
    return url('customer/select_runner.php') . ($qs !== '' ? '?' . $qs : '');
}

/* ------------------------------------------------------------------ */
/* Listing                                                            */
/* ------------------------------------------------------------------ */

/** Runners with an Active account (Inactive accounts are never listed). Returns [rows, total, page, pages]. */
function cr_fetch_page(PDO $pdo, array $f): array
{
    $where  = ["r.account_status = 'Active'", rs_sql_valid('r')];   // Active account AND a valid, unexpired subscription
    $params = [];
    if ($f['q'] !== '') {
        $where[] = "r.name LIKE :q ESCAPE '|'";
        $params[':q'] = '%' . str_replace(['|', '%', '_'], ['||', '|%', '|_'], $f['q']) . '%';
    }
    if ($f['availability'] !== '') {
        $where[] = 'r.availability = :availability';
        $params[':availability'] = $f['availability'];
    }
    if ($f['gender'] !== '') {
        $where[] = 'r.gender = :gender';
        $params[':gender'] = $f['gender'];
    }
    $whereSql = 'WHERE ' . implode(' AND ', $where);

    $count = $pdo->prepare("SELECT COUNT(*) FROM runners r {$whereSql}");
    $count->execute($params);
    $total = (int) $count->fetchColumn();
    $pages = max(1, (int) ceil($total / CR_PER_PAGE));
    $page  = min($f['page'], $pages);

    $order = [
        'online'    => "CASE WHEN r.availability = 'Online' THEN 0 ELSE 1 END, r.name ASC, r.runner_id ASC",
        'name_asc'  => 'r.name ASC, r.runner_id ASC',
        'name_desc' => 'r.name DESC, r.runner_id ASC',
    ][$f['sort']];

    $stmt = $pdo->prepare(
        "SELECT r.runner_id, r.name, r.gender, r.availability, r.created_at,
                (SELECT COUNT(*) FROM orders o WHERE o.runner_id = r.runner_id AND o.order_status = 'Completed') AS completed_count
         FROM runners r {$whereSql}
         ORDER BY {$order}
         LIMIT " . CR_PER_PAGE . ' OFFSET ' . (($page - 1) * CR_PER_PAGE)
    );
    $stmt->execute($params);
    return [$stmt->fetchAll(), $total, $page, $pages];
}

/** One runner by id (any availability), or null when it does not exist or its account is not Active. */
function cr_find_runner(PDO $pdo, int $runnerId): ?array
{
    $stmt = $pdo->prepare(
        "SELECT runner_id, name, gender, availability, account_status, created_at
         FROM runners WHERE runner_id = :id AND account_status = 'Active' AND " . rs_sql_valid('runners') . " LIMIT 1"
    );
    $stmt->execute([':id' => $runnerId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/* ------------------------------------------------------------------ */
/* Selection (kept in the customer's session)                         */
/* ------------------------------------------------------------------ */

/** The runner id this customer selected, or null. Ignores a selection that belongs to a different customer. */
function cr_selected_id(int $customerId): ?int
{
    $sel = $_SESSION['selected_runner'] ?? null;
    if (!is_array($sel) || (int) ($sel['customer_id'] ?? 0) !== $customerId || (int) ($sel['runner_id'] ?? 0) < 1) {
        return null;
    }
    return (int) $sel['runner_id'];
}

function cr_clear_selection(): void
{
    unset($_SESSION['selected_runner']);
}

/**
 * SELECT a runner for the logged-in customer. The availability check happens NOW, from the database.
 * Returns ['ok' => bool, 'type' => 'success'|'info'|'error', 'message' => string].
 */
function cr_select_runner(PDO $pdo, int $customerId, $runnerIdRaw): array
{
    $fail = static fn (string $m): array => ['ok' => false, 'type' => 'error', 'message' => $m];

    $runnerId = customer_id_from($runnerIdRaw);
    if ($runnerId === null) {
        return $fail('Invalid runner. Please choose a runner from the list.');
    }
    $runner = cr_find_runner($pdo, $runnerId);
    if ($runner === null) {
        return $fail('That runner could not be found.');
    }
    if ($runner['availability'] !== 'Online') {
        return $fail($runner['name'] . ' is currently Offline and cannot be selected. Please choose an Online runner.');
    }
    if (cr_selected_id($customerId) === $runnerId) {
        return ['ok' => true, 'type' => 'info', 'message' => $runner['name'] . ' is already your selected runner.'];
    }
    $_SESSION['selected_runner'] = ['customer_id' => $customerId, 'runner_id' => $runnerId, 'selected_at' => time()];
    return ['ok' => true, 'type' => 'success', 'message' => 'You selected ' . $runner['name'] . '. Now tell them what you need delivered.'];
}

/**
 * INTEGRATION POINT for the future Create Order page (call it when the page opens AND again when the order is submitted):
 *     $r = cr_revalidate_selection(db(), (int) current_user()['id']);
 *     if (!$r['ok']) { ...show $r['message'], send the customer back to Select Runner... }
 *     $runnerId = $r['runner']['runner_id'];      // use THIS value, never a runner id posted by the browser
 * It re-reads the runner from the database, so a runner who switched Offline after being selected is refused.
 * Returns ['ok' => bool, 'runner' => ?array, 'message' => string].
 */
function cr_revalidate_selection(PDO $pdo, int $customerId): array
{
    $id = cr_selected_id($customerId);
    if ($id === null) {
        return ['ok' => false, 'runner' => null, 'message' => 'Please select a runner first.'];
    }
    $runner = cr_find_runner($pdo, $id);
    if ($runner === null) {
        cr_clear_selection();
        return ['ok' => false, 'runner' => null, 'message' => 'Your selected runner is no longer available. Please select another runner.'];
    }
    if ($runner['availability'] !== 'Online') {
        return ['ok' => false, 'runner' => $runner, 'message' => $runner['name'] . ' is now Offline. Please select another runner.'];
    }
    return ['ok' => true, 'runner' => $runner, 'message' => ''];
}
