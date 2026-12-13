<?php
declare(strict_types=1);

/**
 * Customer > Confirm Order (POST only). The ONLY place an order is created.
 * Duplicate protection: the review page carries a one-time token. The first request consumes it (PHP serialises
 * requests of one session), so a second click / refresh / re-sent form finds it used and is simply sent to the order
 * that was already created - it can never create another one.
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/customer_order.php';

$user       = require_role('customer');
$customerId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('customer/create_order.php');                       // a plain visit never creates anything
}
if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    flash_set('error', 'Your session has expired. Please try again.');
    redirect('customer/review_order.php');
}

$nonce = is_string($_POST['nonce'] ?? null) ? $_POST['nonce'] : '';
$shownFee = is_string($_POST['fee'] ?? null) ? $_POST['fee'] : '';

// 1) Already confirmed with this token? (double click, refresh, back-and-resubmit)
$done = $_SESSION['order_done'][$nonce] ?? null;
if ($nonce !== '' && is_array($done) && (int) $done['customer_id'] === $customerId) {
    flash_set('info', 'Your order #' . (int) $done['order_id'] . ' was already placed.');
    redirect('customer/chatbox.php?order=' . (int) $done['order_id']);
}

// 1b) A payment method must be chosen. Checked against a whitelist on the server; the order is not created and the token
//     is NOT used up, so the customer simply picks one and confirms again.
$payment = co_payment_clean($_POST['payment_method'] ?? null);
if ($payment === null) {
    flash_set('error', 'Please select a payment method (QR Code or Cash) before confirming your order.');
    redirect('customer/review_order.php');
}
co_payment_set($customerId, $payment);                           // the latest choice is also what "Back" and a refresh show

// 2) Token must match the current draft; consume it right away.
$draft = co_draft($customerId);
if ($draft === null || $nonce === '' || !hash_equals((string) $draft['nonce'], $nonce)) {
    flash_set('error', 'This order page has expired. Please review your order again.');
    redirect($draft === null ? 'customer/create_order.php' : 'customer/review_order.php');
}
$_SESSION['order_draft']['nonce'] = bin2hex(random_bytes(16));   // old token is dead from now on (a failure still lets the customer retry)

// 3) The selected runner must still be eligible.
try {
    $pdo = db();
    $check = cr_revalidate_selection($pdo, $customerId);
    if (!$check['ok']) {
        flash_set('error', $check['message']);
        redirect('customer/select_runner.php');
    }
    $result = co_create_order($pdo, $customerId, (int) $check['runner']['runner_id'], $draft['fields'], $shownFee, $payment);
} catch (PDOException $ex) {
    error_log('SettleJe confirm order error: ' . $ex->getMessage());
    flash_set('error', 'Your order could not be placed. Nothing was saved. Please try again.');
    redirect('customer/review_order.php');
}

if ($result['id'] === null) {
    flash_set('error', $result['error']);
    redirect(!empty($result['need_payment']) || $result['fee_changed'] ? 'customer/review_order.php' : 'customer/select_runner.php');
}

$_SESSION['order_done'] = [$nonce => ['customer_id' => $customerId, 'order_id' => $result['id']]] + array_slice($_SESSION['order_done'] ?? [], 0, 9, true);
co_clear_draft();
flash_set('success', 'Order #' . $result['id'] . ' placed! It is now waiting for ' . $check['runner']['name'] . ' to respond. You can chat about it below.');
redirect('customer/chatbox.php?order=' . $result['id']);
