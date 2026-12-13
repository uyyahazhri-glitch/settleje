<?php
declare(strict_types=1);

/**
 * Runner > My System Report: the logged-in runner's own reports (list only, read only). The submission form is on its own
 * page (system_report_new.php), reached only through the "+ Create New Report" button here; it is not a sidebar item.
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/runner_layout.php';
require_once __DIR__ . '/../includes/system_report_view.php';

$user   = require_role('runner');
$userId = (int) $user['id'];
$role   = 'Runner';

$dbError = null;
$rows    = [];
$total   = 0;
$page    = 1;
$pages   = 1;

try {
    $wantPage = is_string($_GET['page'] ?? null) && ctype_digit($_GET['page']) && strlen($_GET['page']) < 7 ? (int) $_GET['page'] : 1;
    [$rows, $total, $page, $pages] = sr_list_own(db(), $role, $userId, $wantPage);
} catch (PDOException $ex) {
    error_log('SettleJe runner system report error: ' . $ex->getMessage());
    $dbError = 'Unable to load System Report right now. Please try again later.';
}

$create = '<a class="btn btn-primary" id="create-report" href="' . e(url('runner/system_report_new.php')) . '">+ Create New Report</a>';
runner_page_start($user, 'My System Report', 'system-report', "Track the admin's response to the problems you reported.", 0, $create);
if ($dbError) {
    echo alert('error', $dbError);
    runner_page_end();
    exit;
}
sr_render_list($rows, $total, $page, $pages, 'runner/system_report_view.php', 'runner/system_report.php');
runner_page_end();
