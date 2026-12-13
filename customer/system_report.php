<?php
declare(strict_types=1);

/**
 * Customer > My System Report: the logged-in customer's own reports (list only, read only). The submission form is on its own
 * page (system_report_new.php), reached only through the "+ Create New Report" button here; it is not a sidebar item.
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/customer_layout.php';
require_once __DIR__ . '/../includes/system_report_view.php';

$user   = require_role('customer');
$userId = (int) $user['id'];
$role   = 'Customer';

$dbError = null;
$rows    = [];
$total   = 0;
$page    = 1;
$pages   = 1;

try {
    $wantPage = is_string($_GET['page'] ?? null) && ctype_digit($_GET['page']) && strlen($_GET['page']) < 7 ? (int) $_GET['page'] : 1;
    [$rows, $total, $page, $pages] = sr_list_own(db(), $role, $userId, $wantPage);
} catch (PDOException $ex) {
    error_log('SettleJe customer system report error: ' . $ex->getMessage());
    $dbError = 'Unable to load System Report right now. Please try again later.';
}

$create = '<a class="btn btn-primary" id="create-report" href="' . e(url('customer/system_report_new.php')) . '">+ Create New Report</a>';
customer_page_start($user, 'System Report', 'system-report');
?>
<div class="sr-head-row">
  <div class="page-head">
    <h1>My System Report</h1>
    <p class="muted">Track the admin's response to the problems you reported.</p>
  </div>
  <div class="page-head-action"><?= $create ?></div>
</div>
<?php
if ($dbError) {
    echo alert('error', $dbError);
    customer_page_end();
    exit;
}
sr_render_list($rows, $total, $page, $pages, 'customer/system_report_view.php', 'customer/system_report.php');
customer_page_end();
