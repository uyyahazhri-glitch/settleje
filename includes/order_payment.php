<?php
declare(strict_types=1);

/**
 * Payment arrangement INSIDE the order chat (no payment page). Uses ONLY existing tables/columns:
 *   payments  (one row per order): payment_method 'QR' | 'Cash', payment_status Pending -> Awaiting Verification -> Paid / Rejected,
 *             payment_proof_path, verified_by_runner_id, verified_at, amount (= orders.total_amount when the row is created)
 *   order_messages (message_text) carries the chat side. Images and payment notes are stored as a small, strictly
 *             validated marker at the start of message_text (see oc_parse_text in order_chat.php); only the server can write
 *             one, because oc_clean() defuses "[[" in anything a user types.
 * Payment status and order status stay separate: nothing here ever touches orders.order_status.
 * 'QR' is used for bank transfers in general (the QR code OR the account number); 'Cash' for cash. Nothing becomes
 * 'Paid' unless the runner presses "Confirm payment received".
 *
 * Who may do what (all re-checked on the server inside a transaction, with the order row locked):
 *   Runner   send_qr / send_bank / send_cash   payment not yet awaiting verification / paid
 *            pay_confirm                       payment Pending or Awaiting Verification  -> Paid
 *            pay_reject                        bank-transfer payment Awaiting Verification -> Rejected
 *   Customer proof_image / proof_paid          bank-transfer payment Pending or Rejected -> Awaiting Verification
 * Only while the order is Accepted / In Progress / Delivered.
 *
 * The customer's choice on the Review Order Summary (orders.payment_preference) narrows what the runner may do:
 *   Cash      the runner agrees to cash simply by accepting the order. The Cash payment row is created as Pending when the runner
 *             submits the actual item cost (order_cost.php), NOT at acceptance (item cost is still 0.00 then). No instruction
 *             buttons at all - only "Confirm cash received".
 * Item cost rule: every payment action needs orders.item_cost > 0 and no open price revision (see order_cost.php), and a stored
 * payment amount that equals the CURRENT orders.total_amount.
 *   QR Code   the runner only gets the "QR code" button (to send the image); Bank details / Cash are not offered.
 *   (none)    older orders keep every button, exactly as before.
 */

require_once __DIR__ . '/order_chat.php';
require_once __DIR__ . '/order_cost.php';

const OP_ORDER_STATUSES = ['Accepted', 'In Progress', 'Delivered'];
const OP_MAX_BYTES = 2 * 1024 * 1024;
const OP_METHOD_LABEL = ['QR' => 'Bank transfer', 'Cash' => 'Cash'];
const OP_RUNNER_ACTIONS = ['send_qr', 'send_bank', 'send_cash', 'pay_confirm', 'pay_reject', 'submit_cost'];
const OP_CUSTOMER_ACTIONS = ['proof_image', 'proof_paid', 'request_revision'];
/** Payment actions that need a known price and no open revision (the price actions themselves are exempt). */
const OP_NEEDS_PRICE = ['send_qr', 'send_bank', 'send_cash', 'pay_confirm', 'pay_reject', 'proof_image', 'proof_paid'];

function op_upload_dir(int $orderId): string
{
    return dirname(__DIR__) . '/uploads/chat/' . $orderId;
}

function op_get(PDO $pdo, int $orderId): ?array
{
    $stmt = $pdo->prepare('SELECT payment_id, order_id, payment_method, amount, payment_proof_path, payment_status, verified_at FROM payments WHERE order_id = :o LIMIT 1');
    $stmt->execute([':o' => $orderId]);
    return $stmt->fetch() ?: null;
}

/** Which payment buttons this role may use right now (the server re-checks every action; this only drives the screen). */
function op_can(?array $p, array $order, string $role): array
{
    if (!in_array($order['order_status'], OP_ORDER_STATUSES, true)) {
        return [];
    }
    $status = $p['payment_status'] ?? null;
    $cost = pc_state($order);
    if ($role === 'runner') {
        if (!$cost['ready']) {                                   // no price yet / revision open: only the price entry is possible
            return pc_runner_can_submit($order, $p) ? ['submit_cost'] : [];
        }
        $pref = $order['payment_preference'] ?? null;
        if ($pref === 'Cash') {                                  // agreed by accepting: only the receipt confirmation is left
            return $p === null || $status === 'Pending' ? ['pay_confirm'] : [];
        }
        $can = [];
        if ($p === null || in_array($status, ['Pending', 'Rejected'], true)) {
            $can = $pref === 'QR' ? ['send_qr'] : ['send_qr', 'send_bank', 'send_cash'];
        }
        if ($p !== null && in_array($status, ['Pending', 'Awaiting Verification'], true)) {
            $can[] = 'pay_confirm';
        }
        if ($p !== null && $p['payment_method'] === 'QR' && $status === 'Awaiting Verification') {
            $can[] = 'pay_reject';
        }
        return $can;
    }
    $can = pc_customer_can_revise($order, $p) ? ['request_revision'] : [];
    if ($cost['ready'] && $p !== null && $p['payment_method'] === 'QR' && in_array($status, ['Pending', 'Rejected'], true)) {
        $can = array_merge(['proof_image', 'proof_paid'], $can);
    }
    return $can;
}

/** Plain data for the chat screen (rendered with textContent by chat.js). */
function op_view(?array $p, array $order, string $role): array
{
    $badge = $p === null ? 'status-offline' : ([
        'Pending' => 'status-pending', 'Awaiting Verification' => 'status-progress', 'Paid' => 'status-active', 'Rejected' => 'status-inactive',
    ][$p['payment_status']] ?? 'status-offline');
    return [
        'exists'  => $p !== null,
        'status'  => $p['payment_status'] ?? null,
        'badge'   => $badge,
        'method'  => $p ? (OP_METHOD_LABEL[$p['payment_method']] ?? $p['payment_method']) : null,
        'cash'    => ($p !== null && $p['payment_method'] === 'Cash') || ($p === null && ($order['payment_preference'] ?? null) === 'Cash'),
        'amount'  => order_money($p['amount'] ?? $order['total_amount']),
        'can'     => op_can($p, $order, $role),
        'arrange' => in_array($order['order_status'], OP_ORDER_STATUSES, true),   // false = order not accepted yet / finished
        'role'    => $role,
        'cost'    => pc_state($order) + ['item' => order_money($order['item_cost']), 'fee' => order_money($order['delivery_fee']), 'total' => order_money($order['total_amount'])],
    ];
}

/* ------------------------------------------------------------------ */
/* Image upload (QR code / proof of payment)                          */
/* ------------------------------------------------------------------ */

/** Validates and stores an uploaded image. Returns [stored file name, error]. */
function op_store_image($file, int $orderId): array
{
    if (!is_array($file) || !isset($file['error'], $file['tmp_name'], $file['size']) || is_array($file['error'])) {
        return ['', 'Please choose an image.'];
    }
    switch ((int) $file['error']) {
        case UPLOAD_ERR_OK: break;
        case UPLOAD_ERR_NO_FILE: return ['', 'Please choose an image.'];
        case UPLOAD_ERR_INI_SIZE: case UPLOAD_ERR_FORM_SIZE: return ['', 'That image is too large (maximum 2 MB).'];
        default: return ['', 'The image could not be uploaded. Please try again.'];
    }
    $size = (int) $file['size'];
    if ($size <= 0 || $size > OP_MAX_BYTES) {
        return ['', 'That image is too large (maximum 2 MB).'];
    }
    $tmp = (string) $file['tmp_name'];
    if (!is_uploaded_file($tmp)) {
        return ['', 'The image could not be uploaded. Please try again.'];
    }
    $probe = @getimagesize($tmp);
    $mime = class_exists('finfo') ? (string) (new finfo(FILEINFO_MIME_TYPE))->file($tmp) : (string) ($probe['mime'] ?? '');   // from the file CONTENT either way
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;      // the CONTENT decides; the client's name and type are ignored
    if ($ext === null) {
        return ['', 'Only JPG, PNG or WebP images can be sent.'];
    }
    $info = $probe;
    if (!$info || $info[0] < 20 || $info[1] < 20 || $info[0] > 6000 || $info[1] > 6000 || $info[0] * $info[1] > 25000000) {
        return ['', 'That file is not a usable image.'];
    }
    $dir = op_upload_dir($orderId);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        error_log('SettleJe chat upload: cannot create ' . $dir);
        return ['', 'The image could not be saved. Please try again.'];
    }
    $guard = dirname($dir, 2) . '/.htaccess';               // uploads/.htaccess: nothing in here is ever served directly
    if (!is_file($guard)) {
        @file_put_contents($guard, "# Chat images are served only through the chat page after a permission check.\nRequire all denied\n<IfModule mod_php.c>\n  php_flag engine off\n</IfModule>\n");
    }
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    $dest = $dir . '/' . $name;

    // Re-encode with GD when available: this drops any hidden data (metadata, appended code) from the upload.
    $saved = false;
    if (function_exists('imagecreatefromstring')) {
        $img = @imagecreatefromstring((string) file_get_contents($tmp));
        if ($img !== false) {
            if ($ext === 'jpg') { $saved = imagejpeg($img, $dest, 88); }
            elseif ($ext === 'png') { imagesavealpha($img, true); $saved = imagepng($img, $dest, 6); }
            elseif (function_exists('imagewebp')) { $saved = imagewebp($img, $dest, 88); }
            imagedestroy($img);
        }
    }
    if (!$saved) {
        if (function_exists('imagecreatefromstring')) {
            return ['', 'That file is not a usable image.'];
        }
        $saved = move_uploaded_file($tmp, $dest);            // no GD on this server: store the validated original
    }
    if (!$saved) {
        return ['', 'The image could not be saved. Please try again.'];
    }
    @chmod($dest, 0644);
    return [$name, ''];
}

function op_delete_image(int $orderId, string $name): void
{
    if (preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name)) {
        @unlink(op_upload_dir($orderId) . '/' . $name);
    }
}

/** Streams a stored chat image if (and only if) a message of this order refers to it. Call after ownership was proven. */
function op_serve_image(PDO $pdo, int $orderId, string $name): void
{
    $notFound = static function (): void { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); echo 'Not found'; exit; };
    if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name, $m)) {
        $notFound();
    }
    $stmt = $pdo->prepare('SELECT 1 FROM order_messages WHERE order_id = :o AND message_text IN (:a, :b) LIMIT 1');
    $stmt->execute([':o' => $orderId, ':a' => '[[img:qr:' . $name . ']]', ':b' => '[[img:proof:' . $name . ']]']);
    $path = op_upload_dir($orderId) . '/' . $name;
    if ($stmt->fetchColumn() === false || !is_file($path)) {
        $notFound();
    }
    header('Content-Type: ' . ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$m[1]]);
    header('Content-Length: ' . (string) filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: inline; filename="chat-image.' . $m[1] . '"');
    header('Cache-Control: private, max-age=3600');
    readfile($path);
    exit;
}

/* ------------------------------------------------------------------ */
/* Bank details                                                       */
/* ------------------------------------------------------------------ */

function op_one_line($raw): string
{
    if (!is_string($raw)) { return ''; }
    return trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\P{C}]/u', '', $raw) ?? '') ?? '');
}

/** Returns [text, error] where text is the stored chat message for the bank details. */
function op_bank_message(array $in): array
{
    $bank = op_one_line($in['bank_name'] ?? null); $no = op_one_line($in['account_number'] ?? null); $holder = op_one_line($in['account_name'] ?? null);
    if ($bank === '' || mb_strlen($bank) < 2 || mb_strlen($bank) > 60 || !preg_match('/^[\p{L}\p{N} .,&()\'\/-]+$/u', $bank)) {
        return ['', 'Please enter the bank name (2-60 letters or numbers).'];
    }
    if (!preg_match('/^[0-9][0-9 -]{3,28}[0-9]$/', $no)) {
        return ['', 'Please enter a valid account number (digits only, 5-30 characters).'];
    }
    if ($holder === '' || mb_strlen($holder) < 2 || mb_strlen($holder) > 80 || !preg_match('/^[\p{L}\p{N} .,&()\'\/@-]+$/u', $holder)) {
        return ['', 'Please enter the account holder name (2-80 characters).'];
    }
    return ["[[bank]]\nBank: {$bank}\nAccount number: {$no}\nAccount name: {$holder}", ''];
}

/* ------------------------------------------------------------------ */
/* The actions                                                        */
/* ------------------------------------------------------------------ */

/**
 * Performs one payment action for the logged-in user. $order is the row from oc_find() (proves the order is theirs).
 * Returns ['ok' => bool, 'error' => string, 'info' => string, 'message' => row|null].
 */
function op_action(PDO $pdo, array $order, string $role, int $userId, string $action, array $input, $file): array
{
    $fail = static fn (string $m): array => ['ok' => false, 'error' => $m, 'info' => '', 'message' => null];
    $allowed = $role === 'runner' ? OP_RUNNER_ACTIONS : OP_CUSTOMER_ACTIONS;
    if (!in_array($action, $allowed, true)) {
        return $fail('That action is not available.');
    }
    $orderId = (int) $order['order_id'];
    if ($action === 'submit_cost') {                            // item cost: its own transaction, see order_cost.php
        return pc_submit($pdo, $order, $userId, $input['item_cost'] ?? null);
    }
    if ($action === 'request_revision') {
        return pc_request_revision($pdo, $order, $userId);
    }

    // 1. validate / prepare the content BEFORE touching the database
    $text = ''; $stored = '';
    if ($action === 'send_bank') {
        [$text, $err] = op_bank_message($input);
        if ($err !== '') { return $fail($err); }
    } elseif ($action === 'send_qr' || $action === 'proof_image') {
        [$stored, $err] = op_store_image($file, $orderId);
        if ($err !== '') { return $fail($err); }
        $text = '[[img:' . ($action === 'send_qr' ? 'qr' : 'proof') . ':' . $stored . ']]';
    }

    $result = null;
    try {
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT order_status, item_cost, total_amount, customer_id, runner_id, payment_preference FROM orders WHERE order_id = :o LIMIT 1 FOR UPDATE');
        $lock->execute([':o' => $orderId]);
        $o = $lock->fetch();
        $owner = $o ? (int) ($role === 'runner' ? $o['runner_id'] : $o['customer_id']) : 0;
        if (!$o || $owner !== $userId) {
            $result = $fail('Order conversation not found.');
        } elseif (!in_array($o['order_status'], OP_ORDER_STATUSES, true)) {
            $result = $fail($o['order_status'] === 'Pending'
                ? 'Payment can be arranged once the runner has accepted the order.'
                : 'This order is ' . $o['order_status'] . ', so payment can no longer be arranged here.');
        } elseif (in_array($action, OP_NEEDS_PRICE, true) && (float) $o['item_cost'] <= 0) {
            $result = $fail($role === 'runner' ? 'Enter the actual item cost first. Payment can only be arranged for the final total.' : 'The runner has not entered the item cost yet, so there is nothing to pay yet.');
        } elseif (in_array($action, OP_NEEDS_PRICE, true) && pc_marker($pdo, $orderId) === 'revision') {
            $result = $fail($role === 'runner' ? 'The customer asked for a price revision. Submit the item cost again before arranging payment.' : 'A price revision is pending. Payment is paused until the runner submits the item cost again.');
        } else {
            $payStmt = $pdo->prepare('SELECT payment_method, payment_status, amount FROM payments WHERE order_id = :o LIMIT 1 FOR UPDATE');
            $payStmt->execute([':o' => $orderId]);
            $p = $payStmt->fetch() ?: null;
            $status = $p['payment_status'] ?? null;
            $total = (float) $o['total_amount']; $money = order_money($total);
            $msg = null;                                         // text of the chat message to add

            // the stored payment amount must equal the CURRENT total before it is proven, confirmed or rejected
            if ($p !== null && in_array($action, ['proof_image', 'proof_paid', 'pay_confirm', 'pay_reject'], true) && $status !== 'Paid'
                && abs((float) $p['amount'] - $total) >= 0.005) {
                $result = $fail($role === 'runner' ? 'The payment amount no longer matches the order total. Send the payment instructions again.' : 'The amount to pay changed. Please wait for the runner to resend the payment instructions.');
            } else switch ($action) {
                case 'send_qr': case 'send_bank': case 'send_cash':
                    if (($o['payment_preference'] ?? null) === 'Cash') {
                        $result = $fail('The customer chose to pay in cash, which you agreed to by accepting the order. Just confirm here once you have received the cash.');
                        break;
                    }
                    if (($o['payment_preference'] ?? null) === 'QR' && $action !== 'send_qr') {
                        $result = $fail('The customer chose to pay with a QR code. Please send your QR code image.');
                        break;
                    }
                    if ($p !== null && !in_array($status, ['Pending', 'Rejected'], true)) {
                        $result = $fail($status === 'Paid' ? 'This payment has already been confirmed.' : 'A payment is already waiting for your verification. Confirm or reject it first.');
                        break;
                    }
                    $method = $action === 'send_cash' ? 'Cash' : 'QR';
                    if ($p === null) {
                        $pdo->prepare("INSERT INTO payments (order_id, payment_method, amount, payment_status) VALUES (:o, :m, :a, 'Pending')")
                            ->execute([':o' => $orderId, ':m' => $method, ':a' => $total]);
                    } else {
                        $pdo->prepare("UPDATE payments SET payment_method = :m, amount = :a, payment_status = 'Pending', payment_proof_path = NULL, verified_by_runner_id = NULL, verified_at = NULL WHERE order_id = :o AND payment_status IN ('Pending', 'Rejected')")
                            ->execute([':m' => $method, ':a' => $total, ':o' => $orderId]);
                    }
                    $msg = $action === 'send_cash'
                        ? "[[sys:cash]]\nPayment by cash: " . $money . '. Please arrange with the runner where to hand over the cash. The runner will confirm here once it is received.'
                        : $text;
                    break;

                case 'proof_image': case 'proof_paid':
                    if ($p === null || $p['payment_method'] !== 'QR' || !in_array($status, ['Pending', 'Rejected'], true)) {
                        $result = $fail($p === null ? 'The runner has not sent payment instructions yet.' : ($p['payment_method'] === 'Cash' ? 'This is a cash payment. Please tell the runner in the chat once you have paid.' : 'Your payment is already ' . $status . '.'));
                        break;
                    }
                    $upd = $pdo->prepare("UPDATE payments SET payment_status = 'Awaiting Verification', payment_proof_path = :p, verified_by_runner_id = NULL, verified_at = NULL WHERE order_id = :o AND payment_status IN ('Pending', 'Rejected')");
                    $upd->execute([':p' => $stored !== '' ? 'uploads/chat/' . $orderId . '/' . $stored : null, ':o' => $orderId]);
                    $msg = $action === 'proof_image' ? $text : "[[sys:customer-paid]]\nI have made the payment of " . $money . '. Please check and confirm.';
                    break;

                case 'pay_confirm':
                    if ($p === null && ($o['payment_preference'] ?? null) === 'Cash') {     // older accepted order: record the cash payment now
                        $pdo->prepare("INSERT INTO payments (order_id, payment_method, amount, payment_status, verified_by_runner_id, verified_at) VALUES (:o, 'Cash', :a, 'Paid', :r, NOW())")
                            ->execute([':o' => $orderId, ':a' => $total, ':r' => $userId]);
                        $msg = "[[sys:paid]]\nPayment of " . $money . ' confirmed by the runner. Thank you!';
                        break;
                    }
                    if ($p === null) { $result = $fail('No payment has been arranged for this order yet.'); break; }
                    if ($status === 'Paid') { $result = ['ok' => true, 'error' => '', 'info' => 'This payment was already confirmed. No changes were made.', 'message' => null]; break; }
                    $upd = $pdo->prepare("UPDATE payments SET payment_status = 'Paid', verified_by_runner_id = :r, verified_at = NOW() WHERE order_id = :o AND payment_status IN ('Pending', 'Awaiting Verification')");
                    $upd->execute([':r' => $userId, ':o' => $orderId]);
                    if ($upd->rowCount() !== 1) { $result = $fail('This payment cannot be confirmed right now.'); break; }
                    $msg = "[[sys:paid]]\nPayment of " . $money . ' confirmed by the runner. Thank you!';
                    break;

                case 'pay_reject':
                    $upd = $pdo->prepare("UPDATE payments SET payment_status = 'Rejected', verified_by_runner_id = :r, verified_at = NOW() WHERE order_id = :o AND payment_method = 'QR' AND payment_status = 'Awaiting Verification'");
                    $upd->execute([':r' => $userId, ':o' => $orderId]);
                    if ($upd->rowCount() !== 1) { $result = $fail('There is no payment waiting for verification.'); break; }
                    $msg = "[[sys:rejected]]\nThe runner could not find your payment. Please check it and send the proof of payment again, or talk to the runner here.";
                    break;
            }

            if ($result === null) {
                $row = oc_insert($pdo, $o + ['order_id' => $orderId], $role, $userId, (string) $msg);
                $result = ['ok' => true, 'error' => '', 'info' => '', 'message' => $row];
            }
        }
        if ($result['ok']) { $pdo->commit(); } else { $pdo->rollBack(); }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('SettleJe chat payment error: ' . $ex->getMessage());
        $result = $fail('Something went wrong and nothing was changed. Please try again.');
    }
    if (!$result['ok'] && $stored !== '') {
        op_delete_image($orderId, $stored);                       // nothing refers to the file: do not keep it
    }
    return $result;
}
