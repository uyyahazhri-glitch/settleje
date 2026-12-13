<?php
declare(strict_types=1);

/**
 * Marks ONE notification of the logged-in runner as read (POST only, CSRF protected).
 * The runner id always comes from the session. Answers JSON for the Dashboard script, or redirects back to the
 * Dashboard notification section when JavaScript is not used.
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/runner_notices.php';

$user      = require_role('runner');
$runnerId  = (int) $user['id'];
$wantsJson = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';

function rn_reply(bool $wantsJson, bool $ok, int $status, ?int $unread, string $message): void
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
    redirect('runner/dashboard.php#notifications');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    rn_reply($wantsJson, false, 405, null, 'Please click a notification on your Dashboard.');
}
if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    rn_reply($wantsJson, false, 403, null, 'Your session expired. Please try again.');
}

try {
    $pdo = db();
    if (!runner_mark_notice_read($pdo, $runnerId, $_POST['notice'] ?? null)) {
        rn_reply($wantsJson, false, 404, runner_current_unread($pdo, $runnerId), 'That notification is no longer available.');
    }
    rn_reply($wantsJson, true, 200, runner_current_unread($pdo, $runnerId), '');
} catch (PDOException $ex) {
    error_log('SettleJe runner notice read error: ' . $ex->getMessage());
    rn_reply($wantsJson, false, 500, null, 'Could not update the notification. Please try again.');
}
