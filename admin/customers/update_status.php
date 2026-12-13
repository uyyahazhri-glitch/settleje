<?php
declare(strict_types=1);

/**
 * Activates / deactivates a customer account (POST + CSRF only). Customers are never deleted.
 * The existing login (auth/login.php) already rejects accounts whose account_status is not Active.
 */

require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/../../includes/customer_admin.php';

require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin/customers/index.php');
}

$filters = customer_filters($_POST, 'f_');
$back    = ($_POST['back'] ?? '') === 'view' ? 'view' : 'list';
$id      = customer_id_from($_POST['customer_id'] ?? null);
$status  = (string) ($_POST['new_status'] ?? '');

$listUrl = 'admin/customers/index.php' . (customer_query_string($filters) !== '' ? '?' . customer_query_string($filters) : '');
$target  = ($back === 'view' && $id !== null) ? 'admin/customers/view.php?id=' . $id : $listUrl;

if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    flash_set('error', 'Your session has expired. Please try again.');
    redirect($target);
}
if ($id === null || !in_array($status, CUSTOMER_STATUSES, true)) {
    flash_set('error', 'Invalid request.');
    redirect($listUrl);
}

try {
    $result = customer_set_status(db(), $id, $status);
} catch (PDOException $ex) {      // database unreachable
    error_log('SettleJe customer status connection error: ' . $ex->getMessage());
    $result = 'error';
}

switch ($result) {
    case 'updated':
        flash_set('success', $status === 'Inactive'
            ? 'Customer account deactivated. The customer can no longer log in.'
            : 'Customer account activated. The customer can log in again.');
        break;
    case 'unchanged':
        flash_set('info', 'The account is already ' . $status . '. No changes were made.');
        break;
    case 'missing':
        flash_set('error', 'Customer not found.');
        $target = $listUrl;
        break;
    default:
        flash_set('error', 'Unable to update the account status right now. Please try again.');
}

redirect($target);
