<?php
declare(strict_types=1);

/**
 * Customer > JSON feed for Order Tracking (polled by assets/js/tracking.js). GET only, read-only.
 *   ?order=ID            -> that one order (must be the logged-in customer's own)
 *   ?view=all|active|... &page=N -> the same page of orders the list shows
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/customer_tracking.php';

$user = require_role('customer');
$customerId = (int) $user['id'];

try {
    $pdo = db();
    if (isset($_GET['order'])) {
        $oid = ct_id($_GET['order']);
        $o = $oid !== null ? ct_find($pdo, $customerId, $oid) : null;
        if ($o === null) {
            ct_json(['ok' => false, 'error' => 'Order not found.'], 404);
        }
        ct_json(['ok' => true, 'orders' => [ct_view($o)]]);
    }
    [$rows] = ct_list($pdo, $customerId, ct_view_name($_GET['view'] ?? null), ct_id($_GET['page'] ?? null) ?? 1);
    ct_json(['ok' => true, 'orders' => array_map('ct_view', $rows), 'counts' => ct_counts($pdo, $customerId)]);
} catch (PDOException $ex) {
    error_log('SettleJe order tracking api error: ' . $ex->getMessage());
    ct_json(['ok' => false, 'error' => 'Something went wrong.'], 500);
}
