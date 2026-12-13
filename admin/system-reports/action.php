<?php
declare(strict_types=1);

/**
 * Admin moves a system report forward (POST only, CSRF protected):
 *   action=review   Submitted    -> Under Review  (explanation required)
 *   action=resolve  Under Review -> Resolved      (resolution explanation required)
 * Only the status / explanation / time columns change; the original report is never edited.
 */

require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/../../includes/customer_admin.php';
require_once __DIR__ . '/../../includes/system_report.php';

$user = require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin/system-reports/index.php');        // a plain GET never changes anything
}
$id = sr_id_from($_POST['report_id'] ?? null);
if ($id === null) {
    flash_set('error', 'Invalid report.');
    redirect('admin/system-reports/index.php');
}
$back = 'admin/system-reports/view.php?id=' . $id;
if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    flash_set('error', 'Your session has expired. Please try again.');
    redirect($back);
}
$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$text   = $_POST['explanation'] ?? '';
try {
    $pdo = db();
    if (sr_admin_find($pdo, $id) === null) {
        flash_set('error', 'Report not found.');
        redirect('admin/system-reports/index.php');
    }
    $res = sr_admin_transition($pdo, (int) $user['id'], $id, $action, $text);
} catch (PDOException $ex) {
    error_log('SettleJe system report action error: ' . $ex->getMessage());
    flash_set('error', 'Could not update the report right now. Please try again.');
    redirect($back);
}
if ($res['ok']) {
    unset($_SESSION['sr_old']);
    flash_set('success', (string) $res['message']);
} else {
    $_SESSION['sr_old'] = ['id' => $id, 'action' => $action, 'text' => is_string($text) ? mb_substr($text, 0, SR_MAX_NOTE) : ''];   // keep what the admin typed
    flash_set('error', (string) $res['error']);
}
redirect($back);
