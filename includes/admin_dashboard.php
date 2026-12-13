<?php
declare(strict_types=1);

/**
 * Admin Dashboard figures. Every number is read live from the existing tables (nothing is stored or hard-coded):
 *   customers            -> customer_stats()   (customers.created_at; "this month" = same rule as Customer Management)
 *   runners              -> runner_stats()     (runners.account_status, runners.availability)
 *   orders               -> order_stats()      (orders.order_status)
 *   subscription fee     -> ad_subscription_stats()  (runner_subscriptions, see below)
 *   pending admin action -> ad_pending_reports() (system_reports), ad_pending_subscriptions()
 *   charts               -> order_stats() (status split) and ad_orders_by_day() (orders placed per day, last 7 days)
 * Only SELECT statements; no personal data beyond a first-name-level display name is read.
 */

require_once __DIR__ . '/customer_admin.php';
require_once __DIR__ . '/runner_admin.php';
require_once __DIR__ . '/order_admin.php';
require_once __DIR__ . '/runner_subscription.php';

const AD_ITEMS        = 3;    // records listed per Pending Admin Action category
const AD_CHART_DAYS   = 7;    // days shown in the orders-per-day chart

/**
 * Subscription fee collected. One runner_subscriptions row = ONE monthly payment (a renewal is a new row), so adding the
 * amounts of rows that are really paid cannot count a payment twice. A row counts only when ALL of these hold:
 *   payment_status = 'Paid'  AND  proof_status = 'Approved'  AND  verified_at IS NOT NULL  AND  subscription_status <> 'Cancelled'
 * Unpaid, Submitted (waiting for the admin), Rejected and Cancelled rows are never added. The runner count is never used.
 * "Pending" = proof submitted and waiting for the admin to verify (same rule as the sidebar badge, rs_pending_count()).
 */
function ad_subscription_stats(PDO $pdo): array
{
    $row = $pdo->query(
        "SELECT COALESCE(SUM(amount), 0) AS total, COUNT(*) AS paid
           FROM runner_subscriptions
          WHERE payment_status = 'Paid' AND proof_status = 'Approved' AND verified_at IS NOT NULL AND subscription_status <> 'Cancelled'"
    )->fetch();
    return ['total' => (float) $row['total'], 'paid' => (int) $row['paid'], 'pending' => rs_pending_count($pdo)];
}

/** Orders that are not Completed, Pending or Cancelled (Accepted, Rejected, In Progress, Delivered), so the card adds up to the total. */
function ad_orders_other(array $o): int
{
    return $o['total'] - $o['Completed'] - $o['Pending'] - $o['Cancelled'];
}

function ad_short(string $text, int $max): string
{
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max)) . '…' : $text;
}

/** [count, rows]: System Reports still waiting for the admin to act (report_status = 'Submitted'), oldest first. */
function ad_pending_reports(PDO $pdo): array
{
    try {
        $count = (int) $pdo->query("SELECT COUNT(*) FROM system_reports WHERE report_status = 'Submitted'")->fetchColumn();
        $rows  = $pdo->query(
            "SELECT report_id, submitted_by_role, submitter_name, issue_description, submitted_at
               FROM system_reports WHERE report_status = 'Submitted' ORDER BY submitted_at ASC, report_id ASC LIMIT " . AD_ITEMS
        )->fetchAll();
        return [$count, $rows];
    } catch (PDOException $ex) {      // add_system_reports.sql not run yet: the rest of the dashboard must still load
        return [0, []];
    }
}

/** Orders placed per day for the last AD_CHART_DAYS days (today last): [['date' => 'Y-m-d', 'label' => 'Mon', 'n' => int], ...]. */
function ad_orders_by_day(PDO $pdo): array
{
    $days = [];
    for ($i = AD_CHART_DAYS - 1; $i >= 0; $i--) {
        $t = strtotime("-{$i} day");
        $days[date('Y-m-d', $t)] = ['date' => date('Y-m-d', $t), 'label' => date('D', $t), 'short' => date('d M', $t), 'n' => 0];
    }
    $st = $pdo->prepare('SELECT DATE(order_datetime) AS d, COUNT(*) AS n FROM orders WHERE order_datetime >= :from GROUP BY DATE(order_datetime)');
    $st->execute([':from' => array_key_first($days) . ' 00:00:00']);
    foreach ($st->fetchAll() as $r) {
        if (isset($days[$r['d']])) {
            $days[$r['d']]['n'] = (int) $r['n'];
        }
    }
    return array_values($days);
}

/** [count, rows]: runner payment proofs waiting for verification (oldest first = waiting longest). */
function ad_pending_subscriptions(PDO $pdo): array
{
    $rows = $pdo->query(
        "SELECT s.subscription_id, s.amount, s.proof_submitted_at, r.name AS runner_name
           FROM runner_subscriptions s JOIN runners r ON r.runner_id = s.runner_id
          WHERE s.subscription_status = 'Pending' AND s.proof_status = 'Submitted'
          ORDER BY s.proof_submitted_at ASC, s.subscription_id ASC LIMIT " . AD_ITEMS
    )->fetchAll();
    return [rs_pending_count($pdo), $rows];
}

function ad_when(?string $ts): string
{
    $t = $ts ? strtotime($ts) : false;
    return $t === false ? '—' : date('d M, g:i A', $t);
}


/** Last $months calendar months (oldest first): [['key' => 'Y-m', 'label' => 'Jan', 'n' => 0.0], ...]. */
function ad_month_slots(int $months = 6): array
{
    $slots = [];
    for ($i = $months - 1; $i >= 0; $i--) {
        $t = strtotime('first day of -' . $i . ' month');
        $slots[date('Y-m', $t)] = ['key' => date('Y-m', $t), 'label' => date('M', $t), 'n' => 0.0];
    }
    return $slots;
}

/** Customers registered per month, last 6 months (customers.created_at). Display only. */
function ad_customers_by_month(PDO $pdo): array
{
    $slots = ad_month_slots();
    $st = $pdo->prepare('SELECT SUBSTR(created_at, 1, 7) AS m, COUNT(*) AS n FROM customers WHERE created_at >= :from GROUP BY SUBSTR(created_at, 1, 7)');
    $st->execute([':from' => array_key_first($slots) . '-01 00:00:00']);
    foreach ($st->fetchAll() as $r) {
        if (isset($slots[$r['m']])) { $slots[$r['m']]['n'] = (float) $r['n']; }
    }
    return array_values($slots);
}

/** Subscription fee collected per month, last 6 months, by the day the admin verified it. Same paid + approved + verified rule as the total. */
function ad_fee_by_month(PDO $pdo): array
{
    $slots = ad_month_slots();
    $st = $pdo->prepare(
        "SELECT SUBSTR(verified_at, 1, 7) AS m, COALESCE(SUM(amount), 0) AS n FROM runner_subscriptions
          WHERE payment_status = 'Paid' AND proof_status = 'Approved' AND verified_at IS NOT NULL AND subscription_status <> 'Cancelled' AND verified_at >= :from
          GROUP BY SUBSTR(verified_at, 1, 7)"
    );
    $st->execute([':from' => array_key_first($slots) . '-01 00:00:00']);
    foreach ($st->fetchAll() as $r) {
        if (isset($slots[$r['m']])) { $slots[$r['m']]['n'] = (float) $r['n']; }
    }
    return array_values($slots);
}

/** Tiny bar chart (inline SVG). $fmt formats the tooltip value. The last bar (this month) is the strong one. */
function ad_spark(array $slots, callable $fmt, string $label): string
{
    $max = max(1.0, ...array_column($slots, 'n'));
    $w = 300; $h = 58; $n = count($slots); $gap = 16; $bw = ($w - $gap * ($n - 1)) / $n;
    $out = '<svg class="ad-spark" viewBox="0 0 ' . $w . ' ' . ($h + 18) . '" role="img" aria-label="' . e($label) . '">';
    foreach ($slots as $i => $sl) {
        $bh = $sl['n'] > 0 ? max(3.0, $h * $sl['n'] / $max) : 2.0;
        $x  = $i * ($bw + $gap);
        $out .= '<g class="ad-sp' . ($i === $n - 1 ? ' is-now' : '') . '"><title>' . e($sl['label'] . ': ' . $fmt($sl['n'])) . '</title>'
              . '<rect x="' . round($x, 1) . '" y="' . round($h - $bh, 1) . '" width="' . round($bw, 1) . '" height="' . round($bh, 1) . '" rx="5"' . ($sl['n'] > 0 ? '' : ' class="is-zero"') . '/>'
              . '<text x="' . round($x + $bw / 2, 1) . '" y="' . ($h + 15) . '" text-anchor="middle">' . e(mb_substr($sl['label'], 0, 1)) . '</text></g>';
    }
    return $out . '</svg>';
}

/** Progress ring (inline SVG), $pct 0-100, centre text inside. */
function ad_ring(float $pct, string $center, string $label): string
{
    $pct = max(0.0, min(100.0, $pct));
    return '<svg class="ad-ring" viewBox="0 0 42 42" role="img" aria-label="' . e($label) . '"><circle class="ad-ring-bg" cx="21" cy="21" r="15.915"/>'
         . '<circle class="ad-ring-fg" cx="21" cy="21" r="15.915" stroke-dasharray="' . round($pct, 1) . ' 100" transform="rotate(-90 21 21)"/>'
         . '<text x="21" y="24.2" text-anchor="middle">' . e($center) . '</text></svg>';
}

/** Thin progress meter: label, value text and a filled track. */
function ad_meter(string $label, string $value, float $pct): string
{
    return '<div class="ad-meter"><span class="ad-meter-top"><span>' . e($label) . '</span><strong>' . e($value) . '</strong></span>'
         . '<span class="ad-meter-track"><i style="width:' . round(max(0.0, min(100.0, $pct)), 1) . '%"></i></span></div>';
}
