<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/customer_layout.php';
require_once __DIR__ . '/../includes/order_chat_view.php';

$user = require_role('customer');
$customerId = (int) $user['id'];

$order = null; $list = []; $messages = []; $dbError = null;
try {
    $pdo = db();
    $list = oc_list($pdo, 'customer', $customerId);
    if (isset($_GET['order'])) {
        $oid = oc_id($_GET['order']);
        $order = $oid !== null ? oc_find($pdo, 'customer', $customerId, $oid) : null;
        if ($order === null) {                                   // bad id or someone else's order: reveal nothing
            flash_set('error', 'That order conversation could not be found.');
            redirect('customer/chatbox.php');
        }
    } elseif ($list) {
        $order = oc_find($pdo, 'customer', $customerId, (int) $list[0]['order_id']);   // newest order
    }
    if ($order) {
        $messages = array_map(static fn ($m) => oc_message_view($m, 'customer'), oc_messages($pdo, (int) $order['order_id'], 0, 500));
    }
} catch (PDOException $ex) {
    error_log('SettleJe customer chatbox error: ' . $ex->getMessage());
    $dbError = 'Unable to load the chat right now. Please try again later.';
}

customer_page_start($user, 'Chatbox', 'chatbox', '', 0);
?>
<div class="page-head">
  <h1>Chatbox</h1>
  <p class="muted">Chat with your runner about each order.</p>
</div>
<?php
if ($dbError) {
    echo alert('error', $dbError);
} else {
    oc_render(['role' => 'customer', 'page' => 'customer/chatbox.php', 'api' => 'customer/chat_api.php', 'order' => $order, 'list' => $list, 'messages' => $messages]);
}
customer_page_end('assets/js/chat.js');
