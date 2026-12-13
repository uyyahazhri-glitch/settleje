<?php
declare(strict_types=1);

/**
 * Customer > select / clear the chosen runner. POST only; the buttons live on customer/select_runner.php.
 * Only a logged-in customer gets here (everyone else: login redirect / 403). The selection is stored in THIS
 * customer's own session, so it cannot affect any other customer. No order is created.
 * After a successful selection the customer continues to Create Order (the selected runner is kept in the session).
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/customer_runners.php';

$user = require_role('customer');

$f    = cr_filters($_POST);                                     // keeps the customer's search / filters after the action
$back = cr_list_url($f);
$back = substr($back, strlen(url('')));                         // redirect() expects a path relative to the project

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('customer/select_runner.php');                     // a plain visit (GET) never changes anything
}

if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    flash_set('error', 'Your session has expired. Please try again.');
    redirect($back);
}

$action = $_POST['action'] ?? null;
if ($action === 'select') {
    try {
        $result = cr_select_runner(db(), (int) $user['id'], $_POST['runner_id'] ?? null);
    } catch (PDOException $ex) {
        error_log('SettleJe select runner error: ' . $ex->getMessage());
        $result = ['type' => 'error', 'message' => 'Your runner could not be selected. Please try again.'];
    }
} elseif ($action === 'clear') {
    cr_clear_selection();
    $result = ['type' => 'info', 'message' => 'Your runner selection has been cleared.'];
} else {
    $result = ['type' => 'error', 'message' => 'Invalid action.'];
}

flash_set($result['type'], $result['message']);
if ($action === 'select' && !empty($result['ok'])) {
    redirect('customer/create_order.php');                       // next step of the workflow: Create Order (no order is created yet)
}
redirect($back);
