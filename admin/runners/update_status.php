<?php
declare(strict_types=1);

/**
 * Activates / deactivates a runner account (POST + CSRF only). Runners are never deleted.
 * Deactivating also sets availability to Offline; activating leaves availability unchanged.
 * Runner login is allowed while Inactive (they need the Subscription page); Inactive only blocks NEW orders.
 * Activating requires a valid subscription (see runner_set_status).
 */

require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/../../includes/runner_admin.php';

require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin/runners/index.php');
}

$filters = runner_filters($_POST, 'f_');
$back    = ($_POST['back'] ?? '') === 'view' ? 'view' : 'list';
$id      = customer_id_from($_POST['runner_id'] ?? null);
$status  = (string) ($_POST['new_status'] ?? '');

$listUrl = 'admin/runners/index.php' . (runner_query_string($filters) !== '' ? '?' . runner_query_string($filters) : '');
$target  = ($back === 'view' && $id !== null) ? 'admin/runners/view.php?id=' . $id : $listUrl;

if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    flash_set('error', 'Your session has expired. Please try again.');
    redirect($target);
}
if ($id === null || !in_array($status, RUNNER_STATUSES, true)) {
    flash_set('error', 'Invalid request.');
    redirect($listUrl);
}

try {
    $result = runner_set_status(db(), $id, $status);
} catch (PDOException $ex) {
    error_log('SettleJe runner status connection error: ' . $ex->getMessage());
    $result = 'error';
}

switch ($result) {
    case 'updated':
        flash_set('success', $status === 'Inactive'
            ? 'Runner account deactivated. The runner can still log in, but can no longer accept new orders and is now Offline.'
            : 'Runner account activated. The runner can accept new orders again while the subscription is valid.');
        break;
    case 'no_subscription':
        flash_set('error', 'This runner has no valid subscription, so the account cannot be activated here. Approve the runner\'s subscription payment under Subscription Fee Management instead.');
        break;
    case 'unchanged':
        flash_set('info', 'The account is already ' . $status . '. No changes were made.');
        break;
    case 'missing':
        flash_set('error', 'Runner not found.');
        $target = $listUrl;
        break;
    default:
        flash_set('error', 'Unable to update the account status right now. Please try again.');
}

redirect($target);
