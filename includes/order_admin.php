<?php
declare(strict_types=1);

/**
 * Admin > Order Management (read-only monitoring): filtering and data access.
 *
 * Uses the existing tables only: orders, customers, runners, order_items, payments, order_cancellations.
 * Nothing in this file changes an order. Order status and runner are controlled by the customer and the runner
 * (see the order workflow in settleje_database.sql), so the admin module only monitors them.
 * Every query uses PDO prepared statements. password_hash and qr_image_path are never selected.
 */

require_once __DIR__ . '/runner_admin.php';     // also loads customer_admin.php (date format, badges, id parser, month SQL)

const ORDER_PER_PAGE      = 10;
const ORDER_STATUSES      = ['Pending', 'Accepted', 'Rejected', 'In Progress', 'Delivered', 'Completed', 'Cancelled'];   // orders.order_status
const ORDER_PAYMENT_STATUSES = ['Pending', 'Awaiting Verification', 'Paid', 'Rejected'];                                // payments.payment_status
const ORDER_NO_PAYMENT    = 'None';                                                                                    // filter value: order has no payments row yet
const ORDER_PERIODS       = ['today' => 'Today', 'this_week' => 'This Week', 'this_month' => 'This Month'];

/* Day / week boundaries are calculated by MySQL itself (weeks run Monday to Sunday). */
const SQL_DAY_START  = 'CURDATE()';
const SQL_DAY_END    = 'DATE_ADD(CURDATE(), INTERVAL 1 DAY)';
const SQL_WEEK_START = 'DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY)';
const SQL_WEEK_END   = 'DATE_ADD(CURDATE(), INTERVAL 7 - WEEKDAY(CURDATE()) DAY)';

/** Reads and whitelists the list filters from $_GET. Returns ['q', 'status', 'payment', 'period', 'page']. */
function order_filters(array $src): array
{
    $q = trim((string) ($src['q'] ?? ''));
    $q = mb_check_encoding($q, 'UTF-8') ? mb_substr(preg_replace('/\s+/u', ' ', $q) ?? '', 0, 100) : '';

    $status  = (string) ($src['status'] ?? '');
    $payment = (string) ($src['payment'] ?? '');
    $period  = (string) ($src['period'] ?? '');

    return [
        'q'       => $q,
        'status'  => in_array($status, ORDER_STATUSES, true) ? $status : '',
        'payment' => (in_array($payment, ORDER_PAYMENT_STATUSES, true) || $payment === ORDER_NO_PAYMENT) ? $payment : '',
        'period'  => isset(ORDER_PERIODS[$period]) ? $period : '',
        'page'    => max(1, (int) ($src['page'] ?? 1)),
    ];
}

function order_query_string(array $filters, array $override = []): string
{
    $f = array_merge($filters, $override);
    $params = [];
    foreach (['q', 'status', 'payment', 'period'] as $key) {
        if ($f[$key] !== '') {
            $params[$key] = $f[$key];
        }
    }
    if ((int) $f['page'] > 1) {
        $params['page'] = (int) $f['page'];
    }
    return http_build_query($params);
}

function order_list_url(array $filters, array $override = []): string
{
    $qs = order_query_string($filters, $override);
    return url('admin/orders/index.php') . ($qs !== '' ? '?' . $qs : '');
}

/** FROM clause shared by the list, the count and the statistics. */
const ORDER_FROM = 'FROM orders o
    JOIN customers c ON c.customer_id = o.customer_id
    JOIN runners r   ON r.runner_id   = o.runner_id
    LEFT JOIN payments p ON p.order_id = o.order_id';

/** Returns [whereSql, params] for search + filters. */
function order_where(array $f): array
{
    $conditions = [];
    $params     = [];

    if ($f['q'] !== '') {
        $like = '%' . str_replace(['|', '%', '_'], ['||', '|%', '|_'], $f['q']) . '%';
        $conditions[] = "(CAST(o.order_id AS CHAR) LIKE :q1 ESCAPE '|'"
            . " OR c.name LIKE :q2 ESCAPE '|'"
            . " OR CAST(c.customer_id AS CHAR) LIKE :q3 ESCAPE '|'"
            . " OR c.student_id LIKE :q4 ESCAPE '|'"
            . " OR r.name LIKE :q5 ESCAPE '|')";
        for ($i = 1; $i <= 5; $i++) {
            $params[':q' . $i] = $like;
        }
    }
    if ($f['status'] !== '') {
        $conditions[] = 'o.order_status = :status';
        $params[':status'] = $f['status'];
    }
    if ($f['payment'] === ORDER_NO_PAYMENT) {
        $conditions[] = 'p.payment_id IS NULL';
    } elseif ($f['payment'] !== '') {
        $conditions[] = 'p.payment_status = :payment';
        $params[':payment'] = $f['payment'];
    }
    if ($f['period'] === 'today') {
        $conditions[] = 'o.order_datetime >= ' . SQL_DAY_START . ' AND o.order_datetime < ' . SQL_DAY_END;
    } elseif ($f['period'] === 'this_week') {
        $conditions[] = 'o.order_datetime >= ' . SQL_WEEK_START . ' AND o.order_datetime < ' . SQL_WEEK_END;
    } elseif ($f['period'] === 'this_month') {
        $conditions[] = 'o.order_datetime >= ' . SQL_MONTH_START . ' AND o.order_datetime < ' . SQL_NEXT_MONTH_START;
    }

    return [$conditions ? 'WHERE ' . implode(' AND ', $conditions) : '', $params];
}

/** One count per real order status (no grouping, so the cards always add up to the total). */
function order_stats(PDO $pdo): array
{
    $stats = ['total' => 0];
    foreach (ORDER_STATUSES as $s) {
        $stats[$s] = 0;
    }
    foreach ($pdo->query('SELECT order_status, COUNT(*) AS n FROM orders GROUP BY order_status')->fetchAll() as $row) {
        if (isset($stats[$row['order_status']])) {
            $stats[$row['order_status']] = (int) $row['n'];
            $stats['total'] += (int) $row['n'];
        }
    }
    return $stats;
}

/** One page of orders, newest first. Returns [rows, total, page, pages]. */
function order_fetch_page(PDO $pdo, array $f): array
{
    [$where, $params] = order_where($f);

    $count = $pdo->prepare('SELECT COUNT(*) ' . ORDER_FROM . " {$where}");
    $count->execute($params);
    $total = (int) $count->fetchColumn();

    $pages  = max(1, (int) ceil($total / ORDER_PER_PAGE));
    $page   = min((int) $f['page'], $pages);
    $offset = ($page - 1) * ORDER_PER_PAGE;

    $stmt = $pdo->prepare(
        'SELECT o.order_id, o.order_datetime, o.delivery_location, o.total_amount, o.order_status,
                c.customer_id, c.name AS customer_name, c.student_id AS customer_student_id,
                r.runner_id, r.name AS runner_name, p.payment_status '
        . ORDER_FROM . " {$where}
         ORDER BY o.order_datetime DESC, o.order_id DESC
         LIMIT " . ORDER_PER_PAGE . ' OFFSET ' . $offset
    );
    $stmt->execute($params);

    return [$stmt->fetchAll(), $total, $page, $pages];
}

/**
 * Everything shown on the details page for one order, or null.
 * Returns ['order' => row, 'items' => rows, 'payment' => row|null, 'cancellation' => row|null].
 */
function order_find(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare(
        'SELECT o.order_id, o.order_datetime, o.delivery_location, o.delivery_category, o.item_cost, o.delivery_fee,
                o.total_amount, o.order_status, o.runner_responded_at, o.cost_confirmed_at, o.runner_delivered_at,
                o.customer_received_at, o.completed_at, o.created_at, o.updated_at,
                c.customer_id, c.name AS customer_name, c.student_id AS customer_student_id,
                c.email AS customer_email, c.phone_number AS customer_phone,
                r.runner_id, r.name AS runner_name, r.student_id AS runner_student_id, r.phone_number AS runner_phone,
                r.account_status AS runner_account_status, r.availability AS runner_availability
         FROM orders o
         JOIN customers c ON c.customer_id = o.customer_id
         JOIN runners r   ON r.runner_id   = o.runner_id
         WHERE o.order_id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $id]);
    $order = $stmt->fetch();
    if ($order === false) {
        return null;
    }

    $items = $pdo->prepare('SELECT item_name, item_details, quantity FROM order_items WHERE order_id = :id ORDER BY order_item_id');
    $items->execute([':id' => $id]);

    $payment = $pdo->prepare(
        'SELECT p.payment_method, p.amount, p.payment_proof_path, p.payment_status, p.verified_at, p.refund_status,
                p.refund_amount, p.refunded_at, p.refund_note, p.created_at, vr.name AS verified_by_name
         FROM payments p LEFT JOIN runners vr ON vr.runner_id = p.verified_by_runner_id
         WHERE p.order_id = :id LIMIT 1'
    );
    $payment->execute([':id' => $id]);
    $paymentRow = $payment->fetch();

    $cancel = $pdo->prepare(
        'SELECT cancelled_by, cancellation_reason, cancelled_at, order_status_before_cancel, payment_status_at_cancel
         FROM order_cancellations WHERE order_id = :id LIMIT 1'
    );
    $cancel->execute([':id' => $id]);
    $cancelRow = $cancel->fetch();

    return [
        'order'        => $order,
        'items'        => $items->fetchAll(),
        'payment'      => $paymentRow === false ? null : $paymentRow,
        'cancellation' => $cancelRow === false ? null : $cancelRow,
    ];
}

/* ------------------------------------------------------------------ */
/* View helpers                                                       */
/* ------------------------------------------------------------------ */

function order_money($amount): string
{
    return 'RM ' . number_format((float) $amount, 2);
}

function order_status_badge(string $status): string
{
    $class = [
        'Pending' => 'status-pending', 'Accepted' => 'status-accepted', 'In Progress' => 'status-progress',
        'Delivered' => 'status-delivered', 'Completed' => 'status-completed',
        'Rejected' => 'status-inactive', 'Cancelled' => 'status-inactive',
    ][$status] ?? 'status-offline';
    return '<span class="status-badge ' . $class . '">' . e($status) . '</span>';
}

/** $status is null when the order has no payment record yet. */
function order_payment_badge(?string $status): string
{
    if ($status === null) {
        return '<span class="muted-dash" title="No payment record yet">No payment yet</span>';
    }
    $class = [
        'Pending' => 'status-pending', 'Awaiting Verification' => 'status-progress',
        'Paid' => 'status-active', 'Rejected' => 'status-inactive',
    ][$status] ?? 'status-offline';
    return '<span class="status-badge ' . $class . '">' . e($status) . '</span>';
}
