<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/order_chat.php';

$user = require_role('runner');
try {
    oc_handle_api('runner', $user, 'runner/chatbox.php');
} catch (PDOException $ex) {
    error_log('SettleJe runner chat api error: ' . $ex->getMessage());
    oc_json(['ok' => false, 'error' => 'Something went wrong. Please try again.'], 500);
}
