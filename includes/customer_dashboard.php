<?php
declare(strict_types=1);

/**
 * Customer Dashboard data (read-only). Every query is limited to ONE customer: the logged-in customer's id taken
 * from the session (never from the URL or a form). PDO prepared statements only; nothing here writes to the database.
 * Uses the existing orders.order_status values only: Pending, Accepted, Rejected, In Progress, Delivered, Completed, Cancelled.
 */

require_once __DIR__ . '/order_admin.php';      // order_money(), order_status_badge(), customer_format_date()

const CUSTOMER_DASH_RECENT = 5;

/** The customer's own profile row, or null. */
function cust_dash_profile(PDO $pdo, int $customerId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT customer_id, name, student_id, email, phone_number, account_status, created_at
         FROM customers WHERE customer_id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $customerId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Order counts for one customer.
 *   total     : every order the customer created (any status)
 *   pending   : Pending (waiting for the runner)
 *   active    : Accepted + In Progress + Delivered (being handled / delivered, not yet Completed)
 *   completed : Completed
 *   delivered / rejected / cancelled : extra counts used for notices and the Total card note
 * Cancelled and Rejected orders are never counted as pending, active or completed.
 */
function cust_dash_stats(PDO $pdo, int $customerId): array
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN order_status = 'Pending' THEN 1 ELSE 0 END), 0) AS pending,
                COALESCE(SUM(CASE WHEN order_status IN ('Accepted', 'In Progress', 'Delivered') THEN 1 ELSE 0 END), 0) AS active,
                COALESCE(SUM(CASE WHEN order_status = 'Completed' THEN 1 ELSE 0 END), 0) AS completed,
                COALESCE(SUM(CASE WHEN order_status = 'Delivered' THEN 1 ELSE 0 END), 0) AS delivered,
                COALESCE(SUM(CASE WHEN order_status = 'Rejected' THEN 1 ELSE 0 END), 0) AS rejected,
                COALESCE(SUM(CASE WHEN order_status = 'Cancelled' THEN 1 ELSE 0 END), 0) AS cancelled
         FROM orders WHERE customer_id = :id"
    );
    $stmt->execute([':id' => $customerId]);
    $row = $stmt->fetch() ?: [];
    $out = [];
    foreach (['total', 'pending', 'active', 'completed', 'delivered', 'rejected', 'cancelled'] as $k) {
        $out[$k] = (int) ($row[$k] ?? 0);
    }
    return $out;
}

/** The customer's latest orders (newest first) with the runner's name (LEFT JOIN: the name may be missing). */
function cust_dash_recent_orders(PDO $pdo, int $customerId, int $limit = CUSTOMER_DASH_RECENT): array
{
    $stmt = $pdo->prepare(
        'SELECT o.order_id, o.order_datetime, o.delivery_category, o.delivery_location, o.total_amount, o.order_status,
                r.name AS runner_name
         FROM orders o
         LEFT JOIN runners r ON r.runner_id = o.runner_id
         WHERE o.customer_id = :id
         ORDER BY o.order_datetime DESC, o.order_id DESC
         LIMIT ' . max(1, min(20, $limit))
    );
    $stmt->execute([':id' => $customerId]);
    return $stmt->fetchAll();
}

/** Informational notices: [['key' => stable id, 'type' => 'info'|'warn', 'text' => string], ...]. The text is unchanged; 'key' is only used to remember which notice was read. */
function cust_dash_notifications(?array $profile, array $stats): array
{
    $out = [];
    $n = static fn (int $c, string $one, string $many): string => $c . ' ' . ($c === 1 ? $one : $many);
    if ($profile && $profile['account_status'] !== 'Active') {
        $out[] = ['key' => 'account', 'type' => 'warn', 'text' => 'Your account is ' . $profile['account_status'] . '. Please contact the SettleJe administrator.'];
    }
    if ($stats['pending'] > 0) {
        $out[] = ['key' => 'pending', 'type' => 'info', 'text' => $n($stats['pending'], 'order is', 'orders are') . ' waiting for a runner to respond.'];
    }
    if ($stats['delivered'] > 0) {
        $out[] = ['key' => 'delivered', 'type' => 'info', 'text' => $n($stats['delivered'], 'order has', 'orders have') . ' been delivered by the runner.'];
    }
    $inProgress = $stats['active'] - $stats['delivered'];
    if ($inProgress > 0) {
        $out[] = ['key' => 'progress', 'type' => 'info', 'text' => $n($inProgress, 'order is', 'orders are') . ' being handled by a runner.'];
    }
    if ($stats['rejected'] > 0) {
        $out[] = ['key' => 'rejected', 'type' => 'warn', 'text' => $n($stats['rejected'], 'order was', 'orders were') . ' rejected by the runner.'];
    }
    return $out;
}
