<?php
declare(strict_types=1);

/**
 * Runner > Income Reports (read-only). Every query is limited to ONE runner: the logged-in runner's id from the session
 * (never from the URL or a form), uses PDO prepared statements, and writes nothing.
 *
 * Income rule (agreed): total income = SUM(orders.delivery_fee) of this runner's orders whose status is 'Completed'.
 *   - delivery_fee is the fee stored on the order (item_cost / total_amount are never used);
 *   - Pending / In Progress / Delivered / Cancelled / Rejected never count;
 *   - the order table is read on its own (no joins), so an order can never be counted twice;
 *   - subscription tables are never touched: this is gross delivery income, the RM10 subscription fee is not deducted.
 * Date filters use the order's COMPLETION time: orders.completed_at (set when the customer confirms receipt). Should an old
 * Completed row have no completed_at, customer_received_at and then updated_at are used, the same fallback idea as the Dashboard.
 *
 * Time zone: SettleJe has no application-wide PHP time zone setting (its SQL file sets +08:00), so this module fixes one:
 * RI_TIMEZONE. "Today", "This Week" (Monday to Sunday) and "This Month" are worked out in that zone, not in the server's,
 * and turned into plain "YYYY-MM-DD HH:MM:SS" bounds [start, end) that are compared with the stored completion time.
 */

require_once __DIR__ . '/order_admin.php';          // order_money()

const RI_TIMEZONE = 'Asia/Kuala_Lumpur';
const RI_PER_PAGE = 10;
const RI_PERIODS  = ['all' => 'All Time', 'today' => 'Today', 'week' => 'This Week', 'month' => 'This Month', 'custom' => 'Custom Date Range'];
/** The completion time of an order (see the file comment). */
const RI_DONE_AT  = 'COALESCE(o.completed_at, o.customer_received_at, o.updated_at)';

function ri_now(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone(RI_TIMEZONE));
}

/** A strict YYYY-MM-DD (a real calendar date, 2000-2100) as a DateTimeImmutable at 00:00 in RI_TIMEZONE, or null. */
function ri_date($raw): ?DateTimeImmutable
{
    if (!is_string($raw) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
        return null;
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $raw, new DateTimeZone(RI_TIMEZONE));
    $err = DateTimeImmutable::getLastErrors();
    if ($d === false || ($err && ($err['warning_count'] > 0 || $err['error_count'] > 0)) || $d->format('Y-m-d') !== $raw) {
        return null;
    }
    $y = (int) $d->format('Y');
    return $y >= 2000 && $y <= 2100 ? $d : null;
}

/**
 * Reads and validates the filter from the query string.
 * Returns ['period', 'from', 'to' (the typed dates, for the form), 'start', 'end' (SQL bounds or null), 'label', 'error' (string),
 * 'pending' (custom range chosen but no dates typed yet)].
 * The period is always one of RI_PERIODS (anything else = 'all'); a bad custom range gives an error and no bounds.
 */
function ri_filter(array $get, ?DateTimeImmutable $now = null): array
{
    $now = $now ?? ri_now();
    $period = is_string($get['period'] ?? null) && isset(RI_PERIODS[$get['period']]) ? $get['period'] : 'all';
    $fmt = 'Y-m-d H:i:s';
    $out = ['period' => $period, 'from' => '', 'to' => '', 'start' => null, 'end' => null, 'label' => RI_PERIODS[$period], 'error' => '', 'pending' => false];
    $today = $now->setTime(0, 0, 0);

    switch ($period) {
        case 'today':
            $out['start'] = $today->format($fmt); $out['end'] = $today->modify('+1 day')->format($fmt);
            $out['label'] = 'Today (' . $today->format('d M Y') . ')';
            break;
        case 'week':                                            // Monday 00:00 to next Monday 00:00
            $mon = $today->modify('-' . ((int) $today->format('N') - 1) . ' days');
            $out['start'] = $mon->format($fmt); $out['end'] = $mon->modify('+7 days')->format($fmt);
            $out['label'] = 'This Week (' . $mon->format('d M') . ' – ' . $mon->modify('+6 days')->format('d M Y') . ')';
            break;
        case 'month':
            $first = $today->modify('first day of this month');
            $out['start'] = $first->format($fmt); $out['end'] = $first->modify('first day of next month')->format($fmt);
            $out['label'] = 'This Month (' . $first->format('F Y') . ')';
            break;
        case 'custom':
            $rawFrom = is_string($get['from'] ?? null) ? trim($get['from']) : '';
            $rawTo   = is_string($get['to'] ?? null) ? trim($get['to']) : '';
            $out['from'] = mb_substr($rawFrom, 0, 10); $out['to'] = mb_substr($rawTo, 0, 10);
            if ($rawFrom === '' && $rawTo === '') {
                $out['pending'] = true;                       // the custom form was just opened: wait for the dates, no error yet
            } elseif ($rawFrom === '' || $rawTo === '') {
                $out['error'] = 'Please choose both a start date and an end date.';
            } else {
                $f = ri_date($rawFrom); $t = ri_date($rawTo);
                if ($f === null || $t === null) {
                    $out['error'] = 'Please enter valid dates (YYYY-MM-DD).';
                } elseif ($f > $t) {
                    $out['error'] = 'The start date cannot be later than the end date.';
                } else {
                    $out['start'] = $f->format($fmt); $out['end'] = $t->modify('+1 day')->format($fmt);     // end date included for the whole day
                    $out['label'] = 'Custom range (' . $f->format('d M Y') . ' – ' . $t->format('d M Y') . ')';
                }
            }
            break;
    }
    return $out;
}

/** WHERE part + parameters shared by the summary and the table. */
function ri_where(int $runnerId, ?string $start, ?string $end): array
{
    $sql = "o.runner_id = :rid AND o.order_status = 'Completed'";
    $params = [':rid' => $runnerId];
    if ($start !== null && $end !== null) {
        $sql .= ' AND ' . RI_DONE_AT . ' >= :s AND ' . RI_DONE_AT . ' < :e';
        $params[':s'] = $start; $params[':e'] = $end;
    }
    return [$sql, $params];
}

/** ['total' => 'RM …', 'count' => int, 'average' => 'RM …'] for the runner and period. Money is summed by the database; no completed orders = RM 0.00. */
function ri_summary(PDO $pdo, int $runnerId, ?string $start, ?string $end): array
{
    [$where, $params] = ri_where($runnerId, $start, $end);
    $stmt = $pdo->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(o.delivery_fee), 0) AS total FROM orders o WHERE {$where}");
    $stmt->execute($params);
    $r = $stmt->fetch() ?: ['n' => 0, 'total' => 0];
    $n = (int) $r['n']; $total = (float) $r['total'];
    return ['total' => order_money($total), 'count' => $n, 'average' => order_money($n > 0 ? round($total / $n + 1e-9, 2) : 0)];
}

/** One page of the Income History, newest completion first. Returns [rows, total, page, pages]. */
function ri_history(PDO $pdo, int $runnerId, ?string $start, ?string $end, int $page): array
{
    [$where, $params] = ri_where($runnerId, $start, $end);
    $c = $pdo->prepare("SELECT COUNT(*) FROM orders o WHERE {$where}");
    $c->execute($params);
    $total = (int) $c->fetchColumn();
    $pages = max(1, (int) ceil($total / RI_PER_PAGE));
    $page  = max(1, min($page, $pages));
    $stmt = $pdo->prepare(
        'SELECT o.order_id, ' . RI_DONE_AT . " AS done_at, o.delivery_fee
           FROM orders o WHERE {$where}
          ORDER BY done_at DESC, o.order_id DESC
          LIMIT " . RI_PER_PAGE . ' OFFSET ' . (($page - 1) * RI_PER_PAGE)
    );
    $stmt->execute($params);
    return [$stmt->fetchAll(), $total, $page, $pages];
}
