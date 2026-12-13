<?php
declare(strict_types=1);

/** Admin only (POST + CSRF): approve or reject a subscription payment. All checks and the transaction are in rs_admin_approve / rs_admin_reject. */

require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/../../includes/runner_subscription.php';
require_once __DIR__ . '/../../includes/customer_admin.php';   // customer_id_from() style helpers load the same chain as the other admin pages

$user = require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin/subscriptions/index.php');
}
$id     = rs_id($_POST['subscription_id'] ?? null);
$back   = $id !== null ? 'admin/subscriptions/view.php?id=' . $id : 'admin/subscriptions/index.php';
if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    flash_set('error', 'Your session has expired. Please try again.');
    redirect($back);
}
$action = (string) ($_POST['action'] ?? '');
try {
    $pdo = db();
    if ($action === 'approve') {
        $res = rs_admin_approve($pdo, (int) $user['id'], $id);
    } elseif ($action === 'reject') {
        $res = rs_admin_reject($pdo, (int) $user['id'], $id, (string) ($_POST['reason'] ?? ''));
    } else {
        $res = ['type' => 'error', 'message' => 'Invalid request.'];
    }
} catch (PDOException $ex) {
    error_log('SettleJe subscription action error: ' . $ex->getMessage());
    $res = ['type' => 'error', 'message' => 'Something went wrong and nothing was changed. Please try again.'];
}
flash_set($res['type'], $res['message']);
redirect($back);
