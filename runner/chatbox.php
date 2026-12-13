<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/runner_layout.php';
require_once __DIR__ . '/../includes/order_chat_view.php';

$user = require_role('runner');
$runnerId = (int) $user['id'];

$order = null; $list = []; $messages = []; $dbError = null;
try {
    $pdo = db();
    $list = oc_list($pdo, 'runner', $runnerId);
    if (isset($_GET['order'])) {
        $oid = oc_id($_GET['order']);
        $order = $oid !== null ? oc_find($pdo, 'runner', $runnerId, $oid) : null;
        if ($order === null) {                                   // bad id or another runner's order: reveal nothing
            flash_set('error', 'That order conversation could not be found.');
            redirect('runner/chatbox.php');
        }
    } elseif ($list) {
        $order = oc_find($pdo, 'runner', $runnerId, (int) $list[0]['order_id']);
    }
    if ($order) {
        $messages = array_map(static fn ($m) => oc_message_view($m, 'runner'), oc_messages($pdo, (int) $order['order_id'], 0, 500));
    }
} catch (PDOException $ex) {
    error_log('SettleJe runner chatbox error: ' . $ex->getMessage());
    $dbError = 'Unable to load the chat right now. Please try again later.';
}

runner_page_start($user, 'Chatbox', 'chatbox', 'Chats for the orders customers have placed with you.');
if ($dbError) {
    echo alert('error', $dbError);
} else {
    oc_render(['role' => 'runner', 'page' => 'runner/chatbox.php', 'api' => 'runner/chat_api.php', 'order' => $order, 'list' => $list, 'messages' => $messages]);
}
runner_page_end('assets/js/chat.js');
