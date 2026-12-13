<?php
declare(strict_types=1);

/**
 * Customer > Order Tracking. READ-ONLY: this never changes an order, a status or a payment.
 * Every query is filtered by the logged-in customer's id, so a customer can only ever see their own orders.
 *
 * Statuses used (existing orders.order_status ENUM, nothing added):
 *   Pending      the customer confirmed the order; it is waiting for the selected runner to accept or reject
 *   In Progress  the runner accepted (orders.runner_responded_at) and is handling the delivery
 *   Accepted     OLD value only: accepting now goes straight to 'In Progress'; an old 'Accepted' row is shown as In Progress
 *   Rejected     the runner rejected (orders.runner_responded_at) - the order is NOT cancelled
 *   Delivered    the runner marked the items delivered (orders.runner_delivered_at)
 *   Completed    finished (orders.customer_received_at / completed_at)
 *   Cancelled    cancelled (order_cancellations: who, why, when)
 * Nothing in the app sets these yet except 'Pending' (created by Confirm Order); the runner / delivery screens that
 * move an order forward are separate components. Tracking simply shows whatever the database holds.
 */

require_once __DIR__ . '/customer_order.php';      // co_unpack_details()
require_once __DIR__ . '/order_admin.php';         // order_status_badge(), order_money(), order_payment_badge()
require_once __DIR__ . '/runner_admin.php';        // runner_availability_badge()
require_once __DIR__ . '/order_delivery.php';      // od_customer_confirm_received()

const CT_PER_PAGE = 8;

/** The status the customer sees: an old 'Accepted' row is shown as 'In Progress' (accepting no longer stops at 'Accepted'). */
function ct_shown_status(string $status): string
{
    return $status === 'Accepted' ? 'In Progress' : $status;
}
const CT_VIEWS = [
    'all'       => ['All Orders', null],
    'pending'   => ['Pending', ['Pending']],
    'progress'  => ['In Progress', ['Accepted', 'In Progress', 'Delivered']],   // accepted by the runner and not yet completed ('Accepted' = old rows only)
    'completed' => ['Completed', ['Completed']],
    'closed'    => ['Rejected / Cancelled', ['Rejected', 'Cancelled']],           // tab is only shown when such orders exist
];

function ct_view_name($raw): string
{
    return is_string($raw) && isset(CT_VIEWS[$raw]) ? $raw : 'all';
}

function ct_id($raw): ?int
{
    if (!is_int($raw) && !is_string($raw)) {
        return null;
    }
    $t = (string) $raw;
    if (!ctype_digit($t) || strlen($t) > 12 || (int) $t < 1) {
        return null;
    }
    return (int) $t;
}

function ct_time(?string $ts): string
{
    $t = $ts ? strtotime($ts) : false;
    return $t === false ? '' : date('d M Y, g:i A', $t);
}

const CT_SELECT = "SELECT o.order_id, o.order_datetime, o.delivery_location, o.delivery_category, o.item_cost, o.delivery_fee, o.total_amount,
        o.order_status, o.runner_responded_at, o.cost_confirmed_at, o.runner_delivered_at, o.customer_received_at, o.completed_at,
        r.name AS runner_name, r.availability AS runner_availability,
        i.item_name, i.item_details, i.quantity,
        c.cancelled_by, c.cancellation_reason, c.cancelled_at,
        p.payment_method, p.payment_status, p.refund_status
    FROM orders o
    JOIN runners r ON r.runner_id = o.runner_id
    LEFT JOIN order_items i ON i.order_item_id = (SELECT MIN(x.order_item_id) FROM order_items x WHERE x.order_id = o.order_id)
    LEFT JOIN order_cancellations c ON c.order_id = o.order_id
    LEFT JOIN payments p ON p.order_id = o.order_id";

/** Orders of THIS customer for a filter view, newest first. Returns [rows, total, page, pages]. */
function ct_list(PDO $pdo, int $customerId, string $view, int $page): array
{
    $statuses = CT_VIEWS[$view][1];
    $in = '';
    if ($statuses !== null) {
        $in = " AND o.order_status IN ('" . implode("','", $statuses) . "')";   // constants from CT_VIEWS, never user input
    }
    $count = $pdo->prepare("SELECT COUNT(*) FROM orders o WHERE o.customer_id = :cid{$in}");
    $count->execute([':cid' => $customerId]);
    $total = (int) $count->fetchColumn();
    $pages = max(1, (int) ceil($total / CT_PER_PAGE));
    $page  = max(1, min($page, $pages));
    $stmt = $pdo->prepare(CT_SELECT . " WHERE o.customer_id = :cid{$in} ORDER BY o.order_datetime DESC, o.order_id DESC LIMIT " . CT_PER_PAGE . ' OFFSET ' . (($page - 1) * CT_PER_PAGE));
    $stmt->execute([':cid' => $customerId]);
    return [$stmt->fetchAll(), $total, $page, $pages];
}

/** One order, only if it belongs to this customer; otherwise null (a missing and a foreign order look the same). */
function ct_find(PDO $pdo, int $customerId, int $orderId): ?array
{
    $stmt = $pdo->prepare(CT_SELECT . ' WHERE o.order_id = :oid AND o.customer_id = :cid LIMIT 1');
    $stmt->execute([':oid' => $orderId, ':cid' => $customerId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Number of this customer's orders per view tab. */
function ct_counts(PDO $pdo, int $customerId): array
{
    $stmt = $pdo->prepare('SELECT order_status, COUNT(*) AS n FROM orders WHERE customer_id = :cid GROUP BY order_status');
    $stmt->execute([':cid' => $customerId]);
    $by = [];
    foreach ($stmt->fetchAll() as $r) {
        $by[$r['order_status']] = (int) $r['n'];
    }
    $out = [];
    foreach (CT_VIEWS as $key => [, $statuses]) {
        $out[$key] = $statuses === null ? array_sum($by) : array_sum(array_intersect_key($by, array_flip($statuses)));
    }
    return $out;
}

/**
 * Progress timeline for an order, derived ONLY from the real status + timestamps.
 * Each step: ['label', 'state' => done|current|pending|failed, 'time' => string, 'note' => string].
 */
function ct_steps(array $o): array
{
    $s = $o['order_status'];
    $step = static fn (string $label, string $state, ?string $time = null, string $note = ''): array =>
        ['label' => $label, 'state' => $state, 'time' => $time ? ct_time($time) : '', 'note' => $note];
    $placed = $step('Order Placed', 'done', $o['order_datetime']);

    if ($s === 'Cancelled') {
        $by = $o['cancelled_by'] ? 'Cancelled by ' . $o['cancelled_by'] : '';
        $why = $o['cancellation_reason'] ? ($by !== '' ? $by . ' – ' : '') . $o['cancellation_reason'] : $by;
        return [$placed, $step('Cancelled', 'failed', $o['cancelled_at'], $why)];
    }
    if ($s === 'Rejected') {
        return [$placed, $step('Runner Rejected', 'failed', $o['runner_responded_at'], 'The order was not cancelled.')];
    }

    // Four stages: Order Placed -> In Progress -> Delivered -> Completed
    $rank = ['Pending' => 1, 'In Progress' => 2, 'Delivered' => 3, 'Completed' => 4][ct_shown_status($s)] ?? 1;
    // a step is done once the order is past it, current when it is the latest reached step, otherwise still ahead
    $state = static function (int $n) use ($rank): string {
        if ($n < $rank) { return 'done'; }
        if ($n === $rank) { return $n === 4 ? 'done' : 'current'; }
        return 'pending';
    };
    $costNote = $o['cost_confirmed_at'] ? 'Item cost confirmed ' . ct_time($o['cost_confirmed_at']) : '';
    $placed['state'] = $state(1);
    return [
        $placed,
        $step('In Progress', $state(2), $rank >= 2 ? $o['runner_responded_at'] : null, $rank >= 2 ? $costNote : ''),
        $step('Delivered', $state(3), $rank >= 3 ? $o['runner_delivered_at'] : null),
        $step('Completed', $state(4), $rank >= 4 ? ($o['completed_at'] ?: $o['customer_received_at']) : null),
    ];
}

/** Plain-language "what is happening now" line. */
function ct_summary(array $o): string
{
    $runner = (string) $o['runner_name'];
    switch (ct_shown_status($o['order_status'])) {
        case 'Pending':     return 'Waiting for ' . $runner . ' to accept or reject your order. Your order is not accepted yet.';
        case 'In Progress': return $runner . ' accepted your order and is handling it. Use the Chatbox to arrange the item cost and payment.';
        case 'Delivered':   return 'Your runner has confirmed that your order has been delivered. Please confirm once you have received your order.';
        case 'Completed':   return 'Your order is completed.';
        case 'Rejected':    return $runner . ' could not take this order. Your order was not cancelled – you can chat with the runner, or select another runner and create a new order.';
        case 'Cancelled':   return 'This order was cancelled.';
    }
    return '';
}

/** Everything the page and the polling endpoint need for one order, as plain data (strings are escaped by the output layer). */
function ct_view(array $o): array
{
    $steps = ct_steps($o);
    $shown = ct_shown_status($o['order_status']);
    $reached = 0;
    foreach ($steps as $st) {
        if ($st['state'] === 'done' || $st['state'] === 'current') {
            $reached++;
        }
    }
    $badgeClass = [
        'Pending' => 'status-pending', 'Accepted' => 'status-accepted', 'In Progress' => 'status-progress',
        'Delivered' => 'status-delivered', 'Completed' => 'status-completed', 'Rejected' => 'status-inactive', 'Cancelled' => 'status-inactive',
    ][$shown] ?? 'status-offline';
    $payment = $o['payment_status'] !== null ? $o['payment_status'] . ($o['payment_method'] ? ' (' . $o['payment_method'] . ')' : '') : null;
    return [
        'id'       => (int) $o['order_id'],
        'status'   => $shown,
        'badge'    => $badgeClass,
        'summary'  => ct_summary($o),
        'steps'    => $steps,
        'percent'  => in_array($o['order_status'], ['Rejected', 'Cancelled'], true) ? 100 : (int) round($reached / count($steps) * 100),
        'closed'   => in_array($o['order_status'], ['Rejected', 'Cancelled'], true),
        'item_cost' => order_money($o['item_cost']),
        'total'    => order_money($o['total_amount']),
        'payment'  => $payment,
        'availability' => $o['runner_availability'],
        'can_confirm' => $o['order_status'] === 'Delivered',      // the Confirm Received button exists ONLY while Delivered
    ];
}

/** Server-side HTML for a timeline (the browser re-draws the same markup from the JSON when it refreshes). */
function ct_render_steps(array $steps, bool $compact = false): string
{
    $html = '<ol class="track-steps' . ($compact ? ' compact' : '') . '">';
    foreach ($steps as $st) {
        $html .= '<li class="track-step is-' . e($st['state']) . '"><span class="track-dot" aria-hidden="true"></span><div class="track-text"><strong>' . e($st['label']) . '</strong>';
        if (!$compact) {
            if ($st['time'] !== '') { $html .= '<small>' . e($st['time']) . '</small>'; }
            if ($st['note'] !== '') { $html .= '<small class="track-note">' . e($st['note']) . '</small>'; }
        }
        $html .= '</div></li>';
    }
    return $html . '</ol>';
}

function ct_json(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}


/**
 * "Confirm Received" (customer). Called at the top of the Order Tracking pages: handles the POST, then redirects back to
 * $backPage so a refresh never repeats the action. CSRF and the logged-in customer are checked here; every status rule is
 * re-checked in od_customer_confirm_received().
 */
function ct_handle_confirm(int $customerId, string $backPage): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        flash_set('error', 'Your session has expired. Please try again.');
    } else {
        try {
            $r = od_customer_confirm_received(db(), $customerId, $_POST['order_id'] ?? null);
        } catch (PDOException $ex) {
            error_log('SettleJe confirm received connection error: ' . $ex->getMessage());
            $r = ['type' => 'error', 'message' => 'Something went wrong and nothing was changed. Please try again.'];
        }
        flash_set($r['type'], $r['message']);
        if (($r['ok'] ?? false) === true && isset($r['order_id'])) {          // Completed (now, or already): show the completion page; a refresh there changes nothing
            redirect('customer/order_completed.php?order=' . (int) $r['order_id']);
        }
    }
    redirect($backPage);
}

/** The Confirm Received button (a small form). Only ever printed for a Delivered order; the server checks again. */
function ct_confirm_form(int $orderId, string $actionUrl): string
{
    return '<form method="post" action="' . e($actionUrl) . '" class="confirm-received" data-confirm-message="Have you successfully received this order?" data-confirm-lock>'
        . csrf_field() . '<input type="hidden" name="order_id" value="' . $orderId . '">'
        . '<button type="submit" class="btn btn-success btn-sm">Confirm Received</button></form>';
}
