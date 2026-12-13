<?php
declare(strict_types=1);

/**
 * Runner Dashboard data (read-only). Every query is limited to ONE runner (the logged-in runner's id, taken from the
 * session, never from the URL or a form) and uses PDO prepared statements. Nothing here writes to the database.
 */

require_once __DIR__ . '/order_admin.php';          // order_money(), order_status_badge(), SQL_*_MONTH_START, customer_format_date()
require_once __DIR__ . '/runner_admin.php';         // runner_availability_badge()
require_once __DIR__ . '/subscription_admin.php';   // sub_status_badge(), sub_payment_badge()
require_once __DIR__ . '/runner_subscription.php';  // eligibility + subscription notices

const RUNNER_DASH_RECENT        = 5;
/** Orders that are still being handled by the runner (accepted but not yet completed). */
const RUNNER_ACTIVE_STATUSES    = ['Accepted', 'In Progress', 'Delivered'];

/** The runner's own profile row, or null if it does not exist. */
function runner_dash_profile(PDO $pdo, int $runnerId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT runner_id, name, student_id, email, phone_number, account_status, availability, created_at
         FROM runners WHERE runner_id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $runnerId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Order counts and this month's income for one runner.
 *   total     : every order assigned to the runner (any status)
 *   active    : Accepted + In Progress + Delivered
 *   completed : Completed
 *   pending   : Pending (new requests waiting for the runner; shown in the notification area only)
 *   income    : SUM(orders.delivery_fee) of orders that are Completed AND have a payments row with status 'Paid',
 *               completed in the current month. item_cost / total_amount are never used.
 * Income is summed from orders with an EXISTS test on payments, so an order is never counted twice by a join.
 */
function runner_dash_stats(PDO $pdo, int $runnerId): array
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN order_status IN ('Accepted', 'In Progress', 'Delivered') THEN 1 ELSE 0 END), 0) AS active,
                COALESCE(SUM(CASE WHEN order_status = 'Completed' THEN 1 ELSE 0 END), 0) AS completed,
                COALESCE(SUM(CASE WHEN order_status = 'Pending' THEN 1 ELSE 0 END), 0) AS pending
         FROM orders WHERE runner_id = :id"
    );
    $stmt->execute([':id' => $runnerId]);
    $row = $stmt->fetch() ?: [];

    $inc = $pdo->prepare(
        "SELECT COALESCE(SUM(o.delivery_fee), 0)
         FROM orders o
         WHERE o.runner_id = :id
           AND o.order_status = 'Completed'
           AND EXISTS (SELECT 1 FROM payments p WHERE p.order_id = o.order_id AND p.payment_status = 'Paid')
           AND COALESCE(o.completed_at, o.updated_at) >= " . SQL_MONTH_START . '
           AND COALESCE(o.completed_at, o.updated_at) < ' . SQL_NEXT_MONTH_START
    );
    $inc->execute([':id' => $runnerId]);

    return [
        'total'     => (int) ($row['total'] ?? 0),
        'active'    => (int) ($row['active'] ?? 0),
        'completed' => (int) ($row['completed'] ?? 0),
        'pending'   => (int) ($row['pending'] ?? 0),
        'income'    => (float) $inc->fetchColumn(),
    ];
}

/**
 * The subscription record to show: the runner's Active one if any, otherwise the one that ends last.
 * Returns null when the runner has no subscription record.
 */
function runner_dash_subscription(PDO $pdo, int $runnerId): ?array
{
    $stmt = $pdo->prepare(
        "SELECT subscription_id, amount, start_date, end_date, subscription_status, payment_status, payment_date, proof_status, rejection_reason,
                (SELECT COUNT(*) FROM runner_subscriptions x WHERE x.runner_id = runner_subscriptions.runner_id AND x.subscription_id < runner_subscriptions.subscription_id) AS earlier
         FROM runner_subscriptions WHERE runner_id = :id
         ORDER BY CASE WHEN subscription_status = 'Active' THEN 0 ELSE 1 END, subscription_id DESC
         LIMIT 1"
    );
    $stmt->execute([':id' => $runnerId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** The runner's latest orders (newest first). */
function runner_dash_recent_orders(PDO $pdo, int $runnerId, int $limit = RUNNER_DASH_RECENT): array
{
    $stmt = $pdo->prepare(
        'SELECT order_id, order_datetime, delivery_location, delivery_category, order_status
         FROM orders WHERE runner_id = :id
         ORDER BY order_datetime DESC, order_id DESC
         LIMIT ' . max(1, min(20, $limit))
    );
    $stmt->execute([':id' => $runnerId]);
    return $stmt->fetchAll();
}

/** "2026-12-31" -> "31 Dec 2026"; NULL/invalid -> an em dash. */
function runner_dash_date(?string $date): string
{
    if ($date === null || $date === '') {
        return '—';
    }
    $dt = DateTime::createFromFormat('Y-m-d', substr($date, 0, 10));
    return $dt ? $dt->format('d M Y') : '—';
}

/** Whole days from today to a Y-m-d date (negative when the date has passed), or null when invalid. */
function runner_dash_days_left(?string $date): ?int
{
    $dt = $date ? DateTimeImmutable::createFromFormat('Y-m-d', substr($date, 0, 10)) : false;
    if (!$dt) {
        return null;
    }
    return (int) (new DateTimeImmutable('today'))->diff($dt->setTime(0, 0))->format('%r%a');
}

/**
 * Informational notices for the notification area. Display only: [['type' => 'info'|'warn', 'text' => string], ...].
 */
function runner_dash_notifications(?array $profile, array $stats, ?array $sub): array
{
    $out = [];
    if ($stats['pending'] > 0) {
        $n = $stats['pending'];
        $out[] = ['type' => 'info', 'text' => 'You have ' . $n . ' pending order request' . ($n === 1 ? '' : 's') . ' waiting for your response.'];
    }
    // Subscription / account notices come from the stored records (includes/runner_subscription.php).
    foreach (rs_notices($profile, $sub, $sub !== null && (int) ($sub['earlier'] ?? 0) > 0) as $n) {
        $out[] = $n;
    }
    return $out;
}

/* ------------------------------------------------------------------ */
/* Availability (Online / Offline)                                    */
/* ------------------------------------------------------------------ */

/** runners.availability is ENUM('Online','Offline'); these are the only values the server accepts. */
const RUNNER_AVAILABILITY_VALUES = ['Online', 'Offline'];

/**
 * Sets ONE runner's availability. $runnerId must come from the session, never from the request.
 * Only the availability column of that runner's row is written: orders, payments, subscriptions and other runners
 * are never touched, so ongoing deliveries are not affected.
 * Returns ['ok' => bool, 'type' => 'success'|'info'|'error', 'message' => string].
 */
function runner_set_availability(PDO $pdo, int $runnerId, $requested): array
{
    $fail = static fn (string $m): array => ['ok' => false, 'type' => 'error', 'message' => $m];

    if (!is_string($requested) || !in_array($requested, RUNNER_AVAILABILITY_VALUES, true)) {
        return $fail('Invalid availability value. Please use the Online / Offline switch.');
    }
    try {
        $stmt = $pdo->prepare('SELECT account_status, availability FROM runners WHERE runner_id = :id LIMIT 1');
        $stmt->execute([':id' => $runnerId]);
        $row = $stmt->fetch();
        if (!$row) {
            return $fail('Your runner account could not be found.');
        }
        if ($row['availability'] === $requested) {
            return ['ok' => true, 'type' => 'info', 'message' => 'You are already ' . $requested . '. No changes were made.'];
        }
        if ($requested === 'Online') {
            // Account Active AND a valid, unexpired subscription are both required (Offline is always allowed).
            $elig = rs_eligibility($pdo, $runnerId);
            if (!$elig['ok']) {
                return $fail($elig['message']);
            }
        }

        $upd = $pdo->prepare('UPDATE runners SET availability = :a WHERE runner_id = :id');
        $upd->execute([':a' => $requested, ':id' => $runnerId]);

        // Confirm from the database so the message always matches what is stored.
        $stmt->execute([':id' => $runnerId]);
        $after = $stmt->fetch();
        if (!$after || $after['availability'] !== $requested) {
            return $fail('Your availability could not be updated. Please try again.');
        }
        return ['ok' => true, 'type' => 'success', 'message' => $requested === 'Online'
            ? 'You are now Online. You are available to receive new delivery requests.'
            : 'You are now Offline. You will not receive new delivery requests. Your existing deliveries are not affected.'];
    } catch (PDOException $ex) {
        error_log('SettleJe runner availability error: ' . $ex->getMessage());
        return $fail('Your availability could not be updated. Please try again.');
    }
}
