<?php
declare(strict_types=1);

/**
 * Customer > Order History. READ-ONLY: nothing here changes an order, a status or a payment.
 * Every query is filtered by the logged-in customer's id, so a customer only ever sees their own orders.
 *
 * Tables used (no database change): orders (customer_id, runner_id, order_datetime, item_cost, delivery_fee,
 * total_amount = item_cost + delivery_fee, order_status), runners (name, runner_id, phone_number), order_items
 * (item_name, item_details, quantity), payments (payment_method, payment_status, refund_status; at most one row per order).
 * One row per order: the first item is joined through a MIN(order_item_id) sub-select and the payment through its
 * UNIQUE order_id, so an order can never appear twice.
 */

require_once __DIR__ . '/customer_tracking.php';   // ct_id(), ct_shown_status(), order_money(), co_unpack_details()

const CH_PER_PAGE = 10;

/** Order status shown to the customer (workflow wording: Pending = "Order Placed"; an old 'Accepted' row = "In Progress"). */
function ch_status(string $status): array
{
    $shown = ct_shown_status($status);
    $label = $shown === 'Pending' ? 'Order Placed' : $shown;
    $class = [
        'Pending' => 'status-pending', 'In Progress' => 'status-progress', 'Delivered' => 'hist-delivered',
        'Completed' => 'hist-completed', 'Rejected' => 'status-inactive', 'Cancelled' => 'status-inactive',
    ][$shown] ?? 'status-offline';
    return [$label, $class];
}

function ch_status_badge(string $status): string
{
    [$label, $class] = ch_status($status);
    return '<span class="status-badge ' . $class . '">' . e($label) . '</span>';
}

/**
 * Outlined payment label from the REAL payment row. Choosing QR or Cash never counts as paid: a label says PAID only when
 * payments.payment_status = 'Paid'. Returns [text, css class, tooltip].
 */
function ch_payment(array $o): array
{
    $status = $o['payment_status'] ?? null;
    $method = $o['payment_method'] ?? null;
    $refund = $o['refund_status'] ?? 'Not Applicable';
    $pref   = $o['payment_preference'] ?? null;
    if ($refund === 'Refunded') {
        return ['REFUNDED', 'pay-refund', 'Payment refunded'];
    }
    if ($refund === 'Refund Pending') {
        return ['REFUND PENDING', 'pay-wait', 'Refund is being processed'];
    }
    if ($status === null) {
        if (in_array($o['order_status'], ['Rejected', 'Cancelled'], true)) {
            return ['—', 'pay-none', 'No payment for this order'];
        }
        return ['UNPAID', 'pay-unpaid', $pref ? 'Preferred method: ' . ($pref === 'QR' ? 'QR Code' : 'Cash') . ' (not paid yet)' : 'No payment recorded yet'];
    }
    switch ($status) {
        case 'Paid':
            return [$method === 'Cash' ? 'CASH PAID' : 'PAID (' . strtoupper((string) $method) . ')', 'pay-paid', 'Payment confirmed'];
        case 'Awaiting Verification':
            return ['VERIFYING (' . strtoupper((string) $method) . ')', 'pay-wait', 'Payment proof is waiting for the runner to verify'];
        case 'Rejected':
            return ['REJECTED (' . strtoupper((string) $method) . ')', 'pay-bad', 'Payment was rejected'];
    }
    return ['UNPAID', 'pay-unpaid', $method ? 'Method: ' . ($method === 'QR' ? 'QR Code' : 'Cash') . ' (not paid yet)' : 'Payment not completed'];
}

function ch_payment_label(array $o): string
{
    [$text, $class, $tip] = ch_payment($o);
    return '<span class="pay-label ' . $class . '" title="' . e($tip) . '">' . e($text) . '</span>';
}

function ch_runner_code($id): string
{
    return 'RN-' . (int) $id;
}

/** "25 Oct, 12:30 PM" (the year is added when it is not the current year). */
function ch_when(?string $ts): string
{
    $t = $ts ? strtotime($ts) : false;
    if ($t === false) {
        return '—';
    }
    return date(date('Y', $t) === date('Y') ? 'd M, g:i A' : 'd M Y, g:i A', $t);
}

const CH_SELECT = "SELECT o.order_id, o.order_datetime, o.delivery_location, o.delivery_category, o.item_cost, o.delivery_fee, o.total_amount,
        o.order_status, o.payment_preference, o.runner_responded_at, o.runner_delivered_at, o.customer_received_at, o.completed_at,
        r.runner_id AS runner_id, r.name AS runner_name, r.phone_number AS runner_phone,
        i.item_name, i.item_details, i.quantity,
        (SELECT COUNT(*) FROM order_items n WHERE n.order_id = o.order_id) AS item_count,
        p.payment_method, p.payment_status, p.refund_status
    FROM orders o
    JOIN runners r ON r.runner_id = o.runner_id
    LEFT JOIN order_items i ON i.order_item_id = (SELECT MIN(x.order_item_id) FROM order_items x WHERE x.order_id = o.order_id)
    LEFT JOIN payments p ON p.order_id = o.order_id";

/** This customer's orders, newest first. Returns [rows, total, page, pages]. */
function ch_list(PDO $pdo, int $customerId, int $page): array
{
    $count = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE customer_id = :cid');
    $count->execute([':cid' => $customerId]);
    $total = (int) $count->fetchColumn();
    $pages = max(1, (int) ceil($total / CH_PER_PAGE));
    $page  = max(1, min($page, $pages));
    $stmt = $pdo->prepare(CH_SELECT . ' WHERE o.customer_id = :cid ORDER BY o.order_datetime DESC, o.order_id DESC LIMIT ' . CH_PER_PAGE . ' OFFSET ' . (($page - 1) * CH_PER_PAGE));
    $stmt->execute([':cid' => $customerId]);
    return [$stmt->fetchAll(), $total, $page, $pages];
}

/** One order, only if it belongs to this customer; otherwise null (a missing and a foreign order look the same). */
function ch_find(PDO $pdo, int $customerId, int $orderId): ?array
{
    $stmt = $pdo->prepare(CH_SELECT . ' WHERE o.order_id = :oid AND o.customer_id = :cid LIMIT 1');
    $stmt->execute([':oid' => $orderId, ':cid' => $customerId]);
    return $stmt->fetch() ?: null;
}

/** All items of one order (read-only). */
function ch_items(PDO $pdo, int $orderId): array
{
    $stmt = $pdo->prepare('SELECT item_name, item_details, quantity FROM order_items WHERE order_id = :oid ORDER BY order_item_id');
    $stmt->execute([':oid' => $orderId]);
    return $stmt->fetchAll();
}

/**
 * Item description fields. Orders made through Create Order store labelled lines (Pickup location / Details / Instructions);
 * an old or hand-entered plain text without labels is shown as the description.
 */
function ch_details(?string $text): array
{
    $d = co_unpack_details($text);
    if ($d['pickup'] === '' && $d['details'] === '' && $d['instructions'] === '' && trim((string) $text) !== '') {
        $d['details'] = trim((string) $text);
    }
    return $d;
}

/** Short errand text for the table: item name (x quantity) and, when present, the first part of the description. */
function ch_errand(array $o): array
{
    $name = (string) ($o['item_name'] ?? '');
    $d = ch_details($o['item_details'] ?? null);
    $text = $d['details'] !== '' ? $d['details'] : '';
    if (mb_strlen($text) > 70) {
        $text = rtrim(mb_substr($text, 0, 67)) . '…';
    }
    $title = $name !== '' ? $name . ((int) ($o['quantity'] ?? 1) > 1 ? ' × ' . (int) $o['quantity'] : '') : 'Errand';
    if ((int) $o['item_count'] > 1) {
        $title .= ' +' . ((int) $o['item_count'] - 1) . ' more';
    }
    return [$title, $text];
}
