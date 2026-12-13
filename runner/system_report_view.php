<?php
declare(strict_types=1);

/**
 * Runner System Report details (read only). Shows ONLY the logged-in runner's own report; anyone else's report,
 * or the other role's report, is "not found". Opening it marks its current notification as read.
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/runner_layout.php';
require_once __DIR__ . '/../includes/system_report_view.php';

$user   = require_role('runner');
$userId = (int) $user['id'];
$role   = 'Runner';
$id     = sr_id_from($_GET['report'] ?? null);

if ($id === null) {
    flash_set('error', 'Invalid report.');
    redirect('runner/system_report.php');
}
try {
    $pdo    = db();
    $report = sr_find_own($pdo, $role, $userId, $id);
    if ($report !== null) {
        sr_mark_seen_by_owner($pdo, $role, $userId, $id);
    }
} catch (PDOException $ex) {
    error_log('SettleJe runner system report view error: ' . $ex->getMessage());
    flash_set('error', 'Unable to load the report right now. Please try again later.');
    redirect('runner/system_report.php');
}
if ($report === null) {
    flash_set('error', 'Report not found.');
    redirect('runner/system_report.php');
}

runner_page_start($user, 'System Report ' . sr_code($id), 'system-report', 'Details of your report (read only).');
sr_render_detail($report, $role, url('runner/system_report_file.php?report=' . $id), url('runner/system_report.php'));
runner_page_end('assets/js/system_report.js');
