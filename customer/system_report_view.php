<?php
declare(strict_types=1);

/**
 * Customer System Report details (read only). Shows ONLY the logged-in customer's own report; anyone else's report,
 * or the other role's report, is "not found". Opening it marks its current notification as read.
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/customer_layout.php';
require_once __DIR__ . '/../includes/system_report_view.php';

$user   = require_role('customer');
$userId = (int) $user['id'];
$role   = 'Customer';
$id     = sr_id_from($_GET['report'] ?? null);

if ($id === null) {
    flash_set('error', 'Invalid report.');
    redirect('customer/system_report.php');
}
try {
    $pdo    = db();
    $report = sr_find_own($pdo, $role, $userId, $id);
    if ($report !== null) {
        sr_mark_seen_by_owner($pdo, $role, $userId, $id);
    }
} catch (PDOException $ex) {
    error_log('SettleJe customer system report view error: ' . $ex->getMessage());
    flash_set('error', 'Unable to load the report right now. Please try again later.');
    redirect('customer/system_report.php');
}
if ($report === null) {
    flash_set('error', 'Report not found.');
    redirect('customer/system_report.php');
}

customer_page_start($user, 'System Report Details', 'system-report');
?>
<div class="page-head">
  <p class="crumb"><a href="<?= e(url('customer/system_report.php')) ?>">← Back to System Reports</a></p>
  <h1>System Report <?= e(sr_code($id)) ?></h1>
</div>
<?php
sr_render_detail($report, $role, url('customer/system_report_file.php?report=' . $id), url('customer/system_report.php'));
customer_page_end('assets/js/system_report.js');
