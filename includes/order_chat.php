<?php
declare(strict_types=1);

/**
 * Order-specific chat between a customer and the runner of ONE order. Uses the existing `order_messages` table
 * (message_id, order_id, sender_role, sender_customer_id / sender_runner_id, message_text, sent_at), so there is no
 * database change. The conversation IS the order: two orders with the same runner are two separate conversations.
 * Every query is filtered by the logged-in user's id (orders.customer_id or orders.runner_id), so nobody can read or
 * write an order chat that is not theirs.
 */

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/order_admin.php';          // order_status_badge(), order_money()
require_once __DIR__ . '/customer_order.php';       // co_unpack_details()
require_once __DIR__ . '/admin_layout.php';
require_once __DIR__ . '/order_cost.php';           // PC_MARKER_SQL, pc_*()

const OC_MAX_LENGTH = 1000;
/** Order statuses in which the chat can be written to. Rejected / Completed / Cancelled chats stay readable only. */
const OC_OPEN_STATUSES = ['Pending', 'Accepted', 'In Progress', 'Delivered'];

function oc_id($value): ?int
{
    if (!is_int($value) && !is_string($value)) {
        return null;
    }
    $t = (string) $value;
    if (!ctype_digit($t) || strlen($t) > 12) {
        return null;
    }
    $n = (int) $t;
    return $n >= 1 ? $n : null;
}

function oc_time(?string $ts): string
{
    $t = $ts ? strtotime($ts) : false;
    if ($t === false) {
        return '';
    }
    return date('Y-m-d', $t) === date('Y-m-d') ? date('g:i A', $t) : date('d M, g:i A', $t);
}

function oc_time_full(?string $ts): string
{
    $t = $ts ? strtotime($ts) : false;
    return $t === false ? '' : date('d M Y, g:i A', $t);
}

/** One order (with item + parties), only if it belongs to this user ($role 'customer' | 'runner'); otherwise null. */
function oc_find(PDO $pdo, string $role, int $userId, int $orderId): ?array
{
    $owner = $role === 'customer' ? 'o.customer_id' : 'o.runner_id';
    $stmt = $pdo->prepare(
        "SELECT o.order_id, o.customer_id, o.runner_id, o.order_datetime, o.delivery_location, o.delivery_category,
                o.item_cost, o.delivery_fee, o.total_amount, o.order_status, o.payment_preference,
                cu.name AS customer_name, cu.phone_number AS customer_phone,
                r.name AS runner_name, r.availability AS runner_availability,
                i.item_name, i.item_details, i.quantity, " . PC_MARKER_SQL . "
         FROM orders o
         JOIN customers cu ON cu.customer_id = o.customer_id
         JOIN runners r ON r.runner_id = o.runner_id
         LEFT JOIN order_items i ON i.order_item_id = (SELECT MIN(x.order_item_id) FROM order_items x WHERE x.order_id = o.order_id)
         WHERE o.order_id = :oid AND {$owner} = :uid LIMIT 1"
    );
    $stmt->execute([':oid' => $orderId, ':uid' => $userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** This user's orders (= conversations), newest first, with the last message as a preview. */
function oc_list(PDO $pdo, string $role, int $userId): array
{
    $owner = $role === 'customer' ? 'o.customer_id' : 'o.runner_id';
    $stmt = $pdo->prepare(
        "SELECT o.order_id, o.order_status, o.order_datetime, cu.name AS customer_name, r.name AS runner_name,
                (SELECT m.message_text FROM order_messages m WHERE m.order_id = o.order_id ORDER BY m.message_id DESC LIMIT 1) AS last_text,
                (SELECT m.sent_at FROM order_messages m WHERE m.order_id = o.order_id ORDER BY m.message_id DESC LIMIT 1) AS last_at,
                (SELECT x.item_name FROM order_items x WHERE x.order_id = o.order_id ORDER BY x.order_item_id ASC LIMIT 1) AS item_name
         FROM orders o
         JOIN customers cu ON cu.customer_id = o.customer_id
         JOIN runners r ON r.runner_id = o.runner_id
         WHERE {$owner} = :uid
         ORDER BY o.order_id DESC LIMIT 50"
    );
    $stmt->execute([':uid' => $userId]);
    return $stmt->fetchAll();
}

function oc_is_open(array $order): bool
{
    return in_array($order['order_status'], OC_OPEN_STATUSES, true);
}

/** Cleans a message: trims, normalises line breaks, drops control characters. Returns [text, error]. */
function oc_clean($raw): array
{
    if (!is_string($raw)) {
        return ['', 'Please type a message.'];
    }
    $t = str_replace(["\r\n", "\r"], "\n", $raw);
    $t = preg_replace('/[^\P{C}\n\t]/u', '', $t);
    if ($t === null) {
        return ['', 'Your message contains invalid characters.'];
    }
    $t = trim(preg_replace("/\n{3,}/", "\n\n", $t));
    $t = preg_replace('/\[(?=\[)/', '[ ', $t);          // "[[" is reserved for server-made messages (image / bank details / payment notice)
    if ($t === '') {
        return ['', 'Please type a message.'];
    }
    if (mb_strlen($t) > OC_MAX_LENGTH) {
        return ['', 'Your message is too long (maximum ' . OC_MAX_LENGTH . ' characters).'];
    }
    return [$t, ''];
}

function oc_messages(PDO $pdo, int $orderId, int $afterId = 0, int $limit = 200): array
{
    $stmt = $pdo->prepare(
        'SELECT message_id, sender_role, message_text, sent_at FROM order_messages
         WHERE order_id = :oid AND message_id > :after ORDER BY message_id ASC LIMIT ' . max(1, min(500, $limit))
    );
    $stmt->execute([':oid' => $orderId, ':after' => $afterId]);
    return $stmt->fetchAll();
}

/** Inserts one message row for an order that was already proven to belong to the sender. Returns the stored row. */
function oc_insert(PDO $pdo, array $order, string $role, int $senderId, string $text): ?array
{
    $isCustomer = $role === 'customer';
    $pdo->prepare(
        'INSERT INTO order_messages (order_id, sender_role, sender_customer_id, sender_runner_id, message_text)
         VALUES (:oid, :role, :cid, :rid, :txt)'
    )->execute([
        ':oid' => (int) $order['order_id'], ':role' => $isCustomer ? 'Customer' : 'Runner',
        ':cid' => $isCustomer ? $senderId : null, ':rid' => $isCustomer ? null : $senderId, ':txt' => $text,
    ]);
    $id = (int) $pdo->lastInsertId();
    $row = $pdo->prepare('SELECT message_id, sender_role, message_text, sent_at FROM order_messages WHERE message_id = :id');
    $row->execute([':id' => $id]);
    return $row->fetch() ?: null;
}

/** Stores a typed message. $order must already have been proven to belong to the sender. Returns [row|null, error]. */
function oc_send(PDO $pdo, array $order, string $role, int $senderId, $raw): array
{
    [$text, $err] = oc_clean($raw);
    if ($err !== '') {
        return [null, $err];
    }
    if (!oc_is_open($order)) {
        return [null, 'This order is ' . $order['order_status'] . ', so the chat is read-only.'];
    }
    return [oc_insert($pdo, $order, $role, $senderId, $text), ''];
}

/**
 * Turns a stored message_text into what the screen shows. Typed text can never contain "[[" (see oc_clean), so a
 * marker can only have been written by the server's own payment code.
 *   [[img:qr:FILE]] / [[img:proof:FILE]]   an image (FILE = 32 hex + .jpg|.png|.webp)
 *   [[bank]] + 3 lines                     bank details
 *   [[sys:cash|paid|rejected|customer-paid|revision]] + text   a payment / price notice
 *   [[sys:price]] + 5-6 fixed lines    the runner's item cost summary (see order_cost.php)
 *   [[sys:pref]] + "Payment Method: QR Code|Cash"     the customer's payment preference (written when the order is confirmed)
 */
function oc_parse_text(string $t): array
{
    if (preg_match('/^\[\[img:(qr|proof):([a-f0-9]{32}\.(?:jpg|png|webp))\]\]$/', $t, $m)) {
        return ['kind' => 'image', 'label' => $m[1] === 'qr' ? 'Payment QR code' : 'Proof of payment', 'file' => $m[2], 'text' => ''];
    }
    if (preg_match('/^\[\[bank\]\]\nBank: (.+)\nAccount number: (.+)\nAccount name: (.+)$/', $t, $m)) {
        return ['kind' => 'bank', 'lines' => [['Bank', $m[1]], ['Account number', $m[2]], ['Account name', $m[3]]], 'text' => ''];
    }
    if (preg_match('/^\[\[sys:price\]\]\nOrder: #(\d+)\nItem cost: (\d+\.\d{2})\nDelivery fee: (\d+\.\d{2})\nTotal payment: (\d+\.\d{2})\nRevised: (yes|no)(?:\nNote: ([^\n]+))?$/', $t, $m)) {
        return ['kind' => 'price', 'order' => (int) $m[1], 'item' => $m[2], 'fee' => $m[3], 'total' => $m[4], 'revised' => $m[5] === 'yes', 'note' => $m[6] ?? '', 'text' => ''];
    }
    if (preg_match('/^\[\[sys:(cash|paid|rejected|customer-paid|pref|revision)\]\]\n(.+)$/s', $t, $m)) {
        return ['kind' => 'notice', 'tone' => $m[1], 'text' => $m[2]];
    }
    return ['kind' => 'text', 'text' => $t];
}

/** Short one-line text for the conversation list. */
function oc_preview(?string $t): string
{
    if ($t === null) {
        return '';
    }
    $p = oc_parse_text($t);
    if ($p['kind'] === 'image') { return 'Photo: ' . $p['label']; }
    if ($p['kind'] === 'bank') { return 'Bank details'; }
    if ($p['kind'] === 'price') { return 'Price updated: RM ' . $p['total']; }
    return str_replace("\n", ' ', $p['text']);
}

function oc_message_view(array $m, string $viewerRole): array
{
    return [
        'id'   => (int) $m['message_id'],
        'mine' => strtolower((string) $m['sender_role']) === $viewerRole,
        'time' => oc_time($m['sent_at']),
        'full' => oc_time_full($m['sent_at']),
    ] + oc_parse_text((string) $m['message_text']);
}

function oc_json(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * JSON endpoint behind the chat screen (both roles).
 *   GET  ?order=ID&after=LAST_MESSAGE_ID -> new messages + the order's current status / runner availability
 *   POST order_id, message, csrf_token    -> store a message
 */
function oc_handle_api(string $role, array $user, string $backPage): void
{
    $userId = (int) $user['id'];
    $isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
    $wantsJson = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    $fail = static function (int $status, string $msg) use ($wantsJson, $isPost, $backPage): void {
        if ($wantsJson || !$isPost) {
            oc_json(['ok' => false, 'error' => $msg], $status);
        }
        flash_set('error', $msg);
        redirect($backPage);
    };

    require_once __DIR__ . '/order_payment.php';

    if ($isPost && !csrf_verify($_POST['csrf_token'] ?? null)) {
        $fail(403, 'Your session has expired. Please refresh the page and try again.');
    }
    $oid = oc_id($isPost ? ($_POST['order_id'] ?? null) : ($_GET['order'] ?? null));
    $pdo = db();
    $order = $oid !== null ? oc_find($pdo, $role, $userId, $oid) : null;
    if ($order === null) {
        $fail(404, 'Order conversation not found.');
    }
    if ($isPost) {
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : 'send';
        if ($action === 'send') {
            [$row, $err] = oc_send($pdo, $order, $role, $userId, $_POST['message'] ?? null);
            if ($row === null) {
                $fail(422, $err !== '' ? $err : 'Your message could not be sent.');
            }
            if ($wantsJson) {
                oc_json(['ok' => true, 'message' => oc_message_view($row, $role)]);
            }
            redirect($backPage . '?order=' . $oid);
        }
        // payment actions (QR / bank details / cash / proof / confirm) - JSON only, all inside the chat
        $res = op_action($pdo, $order, $role, $userId, $action, $_POST, $_FILES['image'] ?? null);
        if (!$res['ok']) {
            $fail(422, $res['error']);
        }
        $fresh = oc_find($pdo, $role, $userId, $oid) ?? $order;
        oc_json(['ok' => true, 'info' => $res['info'], 'message' => $res['message'] ? oc_message_view($res['message'], $role) : null,
                 'payment' => op_view(op_get($pdo, $oid), $fresh, $role)]);
    }
    if (isset($_GET['file'])) {
        op_serve_image($pdo, $oid, is_string($_GET['file']) ? $_GET['file'] : '');
    }
    $after = oc_id($_GET['after'] ?? null) ?? 0;
    oc_json([
        'ok' => true,
        'messages' => array_map(static fn ($m) => oc_message_view($m, $role), oc_messages($pdo, $oid, $after)),
        'status' => $order['order_status'], 'open' => oc_is_open($order), 'availability' => $order['runner_availability'],
        'payment' => op_view(op_get($pdo, $oid), $order, $role),
    ]);
}
