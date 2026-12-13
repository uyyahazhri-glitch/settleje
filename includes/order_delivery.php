<?php
declare(strict_types=1);

/**
 * Delivery Confirmation. Two steps, two people, one status line:
 *
 *   In Progress --(runner: Confirm Delivery)--> Delivered --(customer: Confirm Received)--> Completed
 *
 * Uses ONLY existing columns: orders.order_status (the ENUM already has 'Delivered' and 'Completed'),
 * orders.runner_delivered_at, orders.customer_received_at, orders.completed_at. No database change.
 *
 * Every rule is checked here on the server, inside a transaction with the order row locked, and the UPDATE is conditional
 * (it only matches the exact expected status and the right owner), so hiding a button is never the only protection:
 *   - the order must be the logged-in runner's / customer's own (a foreign or missing order gives the same answer);
 *   - the runner can only go In Progress -> Delivered, the customer can only go Delivered -> Completed;
 *   - nothing moves backwards, In Progress can never jump to Completed, and a repeated click changes nothing.
 * Payment is a separate process: nothing here reads or writes the payments table or any payment status.
 * An old 'Accepted' row (from before accepting went straight to 'In Progress') is treated exactly like 'In Progress'.
 */

require_once __DIR__ . '/session.php';

const OD_WORKING = ['In Progress', 'Accepted'];

function od_id($raw): ?int
{
    return is_string($raw) && ctype_digit($raw) && strlen($raw) <= 9 && (int) $raw > 0 ? (int) $raw : null;
}

/** Runner pressed "Confirm Delivery". Returns ['ok' => bool, 'type' => success|info|error, 'message' => string]. */
function od_runner_confirm_delivery(PDO $pdo, int $runnerId, $orderIdRaw): array
{
    $fail = static fn (string $m): array => ['ok' => false, 'type' => 'error', 'message' => $m];
    $orderId = od_id($orderIdRaw);
    if ($orderId === null) {
        return $fail('That order could not be processed. Please try again.');
    }
    try {
        $pdo->beginTransaction();
        $sel = $pdo->prepare('SELECT order_id, runner_id, order_status FROM orders WHERE order_id = :o LIMIT 1 FOR UPDATE');
        $sel->execute([':o' => $orderId]);
        $o = $sel->fetch();
        if (!$o || (int) $o['runner_id'] !== $runnerId) {
            $pdo->rollBack();
            return $fail('This order is not available.');                       // same text for a missing and a foreign order
        }
        $status = (string) $o['order_status'];
        if (!in_array($status, OD_WORKING, true)) {
            $pdo->rollBack();
            if ($status === 'Delivered' || $status === 'Completed') {
                return ['ok' => true, 'type' => 'info', 'message' => 'Order #' . $orderId . ' was already confirmed as delivered. No changes were made.'];
            }
            return $fail($status === 'Pending'
                ? 'Order #' . $orderId . ' is still waiting to be accepted, so it cannot be marked as delivered.'
                : 'Order #' . $orderId . ' is ' . $status . ', so it cannot be marked as delivered.');
        }
        $upd = $pdo->prepare("UPDATE orders SET order_status = 'Delivered', runner_delivered_at = NOW()
                              WHERE order_id = :o AND runner_id = :r AND order_status IN ('In Progress', 'Accepted')");
        $upd->execute([':o' => $orderId, ':r' => $runnerId]);
        if ($upd->rowCount() !== 1) {
            $pdo->rollBack();
            return $fail('Order #' . $orderId . ' could not be updated. Please refresh and try again.');
        }
        $pdo->commit();
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('SettleJe confirm delivery error: ' . $ex->getMessage());
        return $fail('Something went wrong and nothing was changed. Please try again.');
    }
    return ['ok' => true, 'type' => 'success', 'message' => 'Order #' . $orderId . ' marked as Delivered. The customer has been asked to confirm receipt.'];
}

/** Customer pressed "Confirm Received". Same return shape. */
function od_customer_confirm_received(PDO $pdo, int $customerId, $orderIdRaw): array
{
    $fail = static fn (string $m): array => ['ok' => false, 'type' => 'error', 'message' => $m];
    $orderId = od_id($orderIdRaw);
    if ($orderId === null) {
        return $fail('That order could not be processed. Please try again.');
    }
    try {
        $pdo->beginTransaction();
        $sel = $pdo->prepare('SELECT order_id, customer_id, order_status FROM orders WHERE order_id = :o LIMIT 1 FOR UPDATE');
        $sel->execute([':o' => $orderId]);
        $o = $sel->fetch();
        if (!$o || (int) $o['customer_id'] !== $customerId) {
            $pdo->rollBack();
            return $fail('This order is not available.');
        }
        $status = (string) $o['order_status'];
        if ($status !== 'Delivered') {
            $pdo->rollBack();
            if ($status === 'Completed') {
                return ['ok' => true, 'order_id' => $orderId, 'type' => 'info', 'message' => 'Order #' . $orderId . ' was already completed. No changes were made.'];
            }
            if (in_array($status, ['Pending', 'In Progress', 'Accepted'], true)) {
                return $fail('Your runner has not confirmed delivery of order #' . $orderId . ' yet, so you cannot confirm receipt.');
            }
            return $fail('Order #' . $orderId . ' is ' . $status . ', so receipt cannot be confirmed.');
        }
        // runner_delivered_at is kept when it exists (it always does for orders confirmed by a runner); the database requires it on Completed orders
        $upd = $pdo->prepare("UPDATE orders SET order_status = 'Completed', customer_received_at = NOW(), completed_at = NOW(),
                                     runner_delivered_at = COALESCE(runner_delivered_at, NOW())
                              WHERE order_id = :o AND customer_id = :c AND order_status = 'Delivered'");
        $upd->execute([':o' => $orderId, ':c' => $customerId]);
        if ($upd->rowCount() !== 1) {
            $pdo->rollBack();
            return $fail('Order #' . $orderId . ' could not be updated. Please refresh and try again.');
        }
        $pdo->commit();
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('SettleJe confirm received error: ' . $ex->getMessage());
        return $fail('Something went wrong and nothing was changed. Please try again.');
    }
    return ['ok' => true, 'order_id' => $orderId, 'type' => 'success', 'message' => 'Thank you! Order #' . $orderId . ' is now Completed.'];
}
