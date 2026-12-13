<?php
declare(strict_types=1);

/**
 * Customer > Report a System Problem (the form). A separate page opened only from the "+ Create New Report" button on
 * My System Report; it is NOT a sidebar item. Nothing is stored until the form is submitted (opening or cancelling creates
 * no record). All rules live in includes/system_report.php (sr_submit): the id comes from the session, name and telephone
 * are read from the customer's own account, the proof is validated by the server. After a successful submit the user goes
 * back to My System Report, where the new report is listed.
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/customer_layout.php';
require_once __DIR__ . '/../includes/system_report_view.php';

$user   = require_role('customer');
$userId = (int) $user['id'];
$role   = 'Customer';
$listUrl = 'customer/system_report.php';

$errors  = [];
$desc    = '';
$dbError = null;
$who     = ['id' => $userId, 'name' => $user['name'], 'phone' => ''];

try {
    $pdo = db();
    $me  = $pdo->prepare('SELECT name, phone_number FROM customers WHERE customer_id = :id LIMIT 1');
    $me->execute([':id' => $userId]);
    if ($row = $me->fetch()) {
        $who['name']  = (string) $row['name'];
        $who['phone'] = (string) $row['phone_number'];
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($_POST === [] && $_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $errors['proof'] = 'The file is too large. The maximum size is 5 MB.';          // PHP dropped the whole request
        } elseif (!csrf_verify($_POST['csrf_token'] ?? null)) {
            $errors['form'] = 'Your session has expired. Please try again.';
            $desc = is_string($_POST['issue_description'] ?? null) ? mb_substr((string) $_POST['issue_description'], 0, SR_MAX_DESC) : '';
        } elseif (!sr_token_consume($_POST['form_token'] ?? null)) {
            flash_set('info', 'That report form was already sent. Your report is listed below.');   // double click / refresh: nothing is created twice
            redirect($listUrl);
        } else {
            $desc = is_string($_POST['issue_description'] ?? null) ? mb_substr((string) $_POST['issue_description'], 0, SR_MAX_DESC) : '';
            $res  = sr_submit($pdo, $role, $userId, $_POST, $_FILES['proof'] ?? null);
            if ($res['ok']) {
                flash_set('success', 'Your System Report ' . sr_code($res['id']) . ' was submitted successfully. The admin will review it and you will be notified here.');
                redirect($listUrl);
            }
            $errors = $res['errors'];
        }
    }
} catch (PDOException $ex) {
    error_log('SettleJe customer system report form error: ' . $ex->getMessage());
    $dbError = 'Unable to load this page right now. Please try again later.';
}

customer_page_start($user, 'System Report', 'system-report');
?>
<div class="page-head">
  <p class="crumb"><a href="<?= e(url($listUrl)) ?>">← Back to My System Report</a></p>
  <h1>Report a System Problem</h1>
  <p class="muted">Tell the SettleJe admin about a problem you found.</p>
</div>
<?php
if ($dbError) {
    echo alert('error', $dbError);
    customer_page_end('assets/js/system_report.js');
    exit;
}
sr_render_form($role, $who, $errors, $desc, sr_token_issue(), url('customer/system_report_new.php'), url($listUrl));
customer_page_end('assets/js/system_report.js');
