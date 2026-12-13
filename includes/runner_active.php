<?php
declare(strict_types=1);

/**
 * Runner > Active Orders: the orders assigned to THIS runner that are being handled.
 *   In Progress ('Accepted' only matches old rows, shown as In Progress)   waiting for the runner to deliver: the Confirm Delivery button
 *   Delivered                                                              delivered, waiting for the CUSTOMER to confirm receipt: no delivery action left
 * (Completed orders leave this page; they stay in the order records.) Every query is restricted to the logged-in runner's id.
 * The Confirm Delivery action itself lives in includes/order_delivery.php. Uses only existing tables.
 */

require_once __DIR__ . '/customer_order.php';      // co_unpack_details()
require_once __DIR__ . '/order_admin.php';         // order_status_badge(), order_money(), order_payment_badge()

const RA_STATUSES = ['Accepted', 'In Progress', 'Delivered'];
const RA_LIMIT = 50;

function ra_time(?string $ts): string
{
    $t = $ts ? strtotime($ts) : false;
    return $t === false ? '' : date('d M Y, g:i A', $t);
}

function ra_list(PDO $pdo, int $runnerId): array
{
    $in = "'" . implode("','", RA_STATUSES) . "'";                       // constants, never user input
    $stmt = $pdo->prepare(
        "SELECT o.order_id, o.order_datetime, o.delivery_location, o.delivery_fee, o.order_status,
                c.name AS customer_name, i.item_name, i.item_details, i.quantity, p.payment_status
           FROM orders o
           JOIN customers c ON c.customer_id = o.customer_id
           LEFT JOIN order_items i ON i.order_item_id = (SELECT MIN(x.order_item_id) FROM order_items x WHERE x.order_id = o.order_id)
           LEFT JOIN payments p ON p.order_id = o.order_id
          WHERE o.runner_id = :rid AND o.order_status IN ({$in})
          ORDER BY o.order_datetime DESC, o.order_id DESC
          LIMIT " . RA_LIMIT
    );
    $stmt->execute([':rid' => $runnerId]);
    return $stmt->fetchAll();
}
