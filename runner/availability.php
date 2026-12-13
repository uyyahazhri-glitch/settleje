<?php
declare(strict_types=1);

/**
 * Runner > change availability (Online / Offline). POST only; the form lives on the Runner Dashboard.
 * Only a logged-in runner can reach this (everyone else gets login / 403), and only their OWN row is updated.
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/runner_dashboard.php';

$user = require_role('runner');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('runner/dashboard.php');                       // nothing is changed by a plain visit (GET)
}

if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    flash_set('error', 'Your session has expired. Please try again.');
    redirect('runner/dashboard.php');
}

try {
    // The runner id is the logged-in runner's; any runner_id sent by the browser is ignored.
    $result = runner_set_availability(db(), (int) $user['id'], $_POST['availability'] ?? null);
} catch (PDOException $ex) {
    error_log('SettleJe runner availability connection error: ' . $ex->getMessage());
    $result = ['type' => 'error', 'message' => 'Your availability could not be updated. Please try again.'];
}

flash_set($result['type'], $result['message']);
redirect('runner/dashboard.php');
