<?php
declare(strict_types=1);

/**
 * Marks ONE notification of the logged-in customer as read (POST only, CSRF protected).
 * The customer id always comes from the session. Answers JSON for the Dashboard script, or redirects back to the
 * Dashboard notification section when JavaScript is not used.
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/customer_notices.php';

$user       = require_role('customer');
$customerId = (int) $user['id'];
$wantsJson  = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';

function cn_reply(bool $wantsJson, bool $ok, int $status, ?int $unread, string $message): void
{
    if ($wantsJson) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok, 'unread' => $unread, 'error' => $ok ? null : $message], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!$ok) {
        flash_set('error', $message);
    }
    redirect('customer/dashboard.php#notifications');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    cn_reply($wantsJson, false, 405, null, 'Please click a notification on your Dashboard.');
}
if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    cn_reply($wantsJson, false, 403, null, 'Your session expired. Please try again.');
}

$key = $_POST['notice'] ?? '';
try {
    $pdo = db();
    if (!is_string($key) || !cn_mark_read($pdo, $customerId, $key)) {
        cn_reply($wantsJson, false, 404, cn_unread_count(cn_list($pdo, $customerId)), 'That notification is no longer available.');
    }
    cn_reply($wantsJson, true, 200, cn_unread_count(cn_list($pdo, $customerId)), '');
} catch (PDOException $ex) {
    error_log('SettleJe notice read error: ' . $ex->getMessage());
    cn_reply($wantsJson, false, 500, null, 'Could not update the notification. Please try again.');
}
