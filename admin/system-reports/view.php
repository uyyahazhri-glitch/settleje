<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/../../includes/admin_layout.php';
require_once __DIR__ . '/../../includes/customer_admin.php';
require_once __DIR__ . '/../../includes/system_report_view.php';

$user = require_role('admin');
$id   = sr_id_from($_GET['id'] ?? null);
if ($id === null) {
    flash_set('error', 'Invalid report.');
    redirect('admin/system-reports/index.php');
}
try {
    $pdo = db();
    $r   = sr_admin_find($pdo, $id);
    if ($r !== null) {
        sr_mark_seen_by_admin($pdo, $id);          // opening the report reads the "new report" notification
    }
} catch (PDOException $ex) {
    error_log('SettleJe admin system report view error: ' . $ex->getMessage());
    flash_set('error', 'Unable to load the report right now. Please try again later.');
    redirect('admin/system-reports/index.php');
}
if ($r === null) {
    flash_set('error', 'Report not found.');
    redirect('admin/system-reports/index.php');
}
$old = $_SESSION['sr_old'] ?? null;
unset($_SESSION['sr_old']);
$oldText = is_array($old) && (int) ($old['id'] ?? 0) === $id ? (string) ($old['text'] ?? '') : '';
$isCustomer = $r['submitted_by_role'] === 'Customer';
$uid  = $isCustomer ? (int) $r['customer_id'] : (int) $r['runner_id'];
$code = sr_code($id);
$fileUrl = url('admin/system-reports/file.php?id=' . $id);

admin_page_start($user, 'System Report Details', 'system-reports',
    [['Dashboard', 'admin/dashboard.php'], ['System Report Management', 'admin/system-reports/index.php'], [$code, null]],
    'View the complete report, then review and resolve it.');
?>
<section class="panel detail-card" id="report-detail" data-report="<?= $id ?>">
  <div class="detail-head">
    <span class="avatar avatar-lg" aria-hidden="true"><?= admin_icon('report') ?></span>
    <div>
      <h2 class="panel-title"><?= e($code) ?></h2>
      <p class="muted">Submitted <?= e(sr_when($r['submitted_at'])) ?></p>
    </div>
    <div class="detail-status" data-f="status"><?= sr_status_badge($r['report_status']) ?></div>
  </div>

  <h3 class="detail-section-title">User Information</h3>
  <dl class="detail-grid">
    <div><dt>Submitted By</dt><dd data-f="role"><?= e($r['submitted_by_role']) ?></dd></div>
    <div><dt><?= $isCustomer ? 'Customer' : 'Runner' ?> ID</dt><dd data-f="user-id"><?= e((string) $uid) ?></dd></div>
    <div><dt>Name</dt><dd data-f="name"><?= e($r['submitter_name']) ?></dd></div>
    <div><dt>Telephone Number</dt><dd data-f="phone"><?= $r['submitter_phone'] !== '' ? e($r['submitter_phone']) : '<span class="muted-dash">—</span>' ?></dd></div>
  </dl>

  <h3 class="detail-section-title">Report Information</h3>
  <dl class="detail-grid">
    <div><dt>System Report ID</dt><dd data-f="code"><?= e($code) ?></dd></div>
    <div><dt>Submission Date &amp; Time</dt><dd><?= e(sr_when($r['submitted_at'])) ?></dd></div>
    <div><dt>Current Status</dt><dd><?= sr_status_badge($r['report_status']) ?></dd></div>
    <div><dt>Last Updated</dt><dd><?= e(sr_when($r['updated_at'])) ?></dd></div>
  </dl>
  <h3 class="sr-sub">Issue description</h3>
  <p class="sr-text" data-f="description"><?= nl2br(e($r['issue_description'])) ?></p>
  <h3 class="sr-sub">Uploaded proof</h3>
  <?php sr_render_proof($r, $fileUrl); ?>

  <h3 class="detail-section-title">Admin Review and Resolution</h3>
  <?php if ($r['review_explanation'] !== null): ?>
    <div class="sr-reply">
      <p class="sr-reply-head"><?= sr_status_badge('Under Review') ?> <span class="muted"><?= e(sr_when($r['reviewed_at'])) ?><?= $r['reviewed_by_name'] !== null ? ' · ' . e($r['reviewed_by_name']) : '' ?></span></p>
      <p class="sr-text" data-f="review-explanation"><?= nl2br(e($r['review_explanation'])) ?></p>
    </div>
  <?php endif; ?>
  <?php if ($r['resolution_explanation'] !== null): ?>
    <div class="sr-reply sr-reply-resolved">
      <p class="sr-reply-head"><?= sr_status_badge('Resolved') ?> <span class="muted"><?= e(sr_when($r['resolved_at'])) ?><?= $r['resolved_by_name'] !== null ? ' · ' . e($r['resolved_by_name']) : '' ?></span></p>
      <p class="sr-text" data-f="resolution-explanation"><?= nl2br(e($r['resolution_explanation'])) ?></p>
    </div>
  <?php endif; ?>

  <?php if ($r['report_status'] === 'Submitted'): ?>
  <form method="post" action="<?= e(url('admin/system-reports/action.php')) ?>" class="sr-action-form" id="review-form">
    <?= csrf_field() ?>
    <input type="hidden" name="report_id" value="<?= $id ?>">
    <input type="hidden" name="action" value="review">
    <div class="sr-field">
      <label for="explanation-review">Explanation / action message <span class="req">*</span></label>
      <textarea id="explanation-review" name="explanation" rows="4" maxlength="<?= SR_MAX_NOTE ?>" required
                placeholder="e.g. Your report has been received and is currently being investigated."><?= e($oldText) ?></textarea>
      <small class="muted">The submitter will see this message and will be notified that the report is under review.</small>
    </div>
    <button type="submit" class="btn btn-primary" id="btn-review">Mark as Under Review</button>
  </form>
  <?php elseif ($r['report_status'] === 'Under Review'): ?>
  <form method="post" action="<?= e(url('admin/system-reports/action.php')) ?>" class="sr-action-form" id="resolve-form">
    <?= csrf_field() ?>
    <input type="hidden" name="report_id" value="<?= $id ?>">
    <input type="hidden" name="action" value="resolve">
    <div class="sr-field">
      <label for="explanation-resolve">Resolution explanation <span class="req">*</span></label>
      <textarea id="explanation-resolve" name="explanation" rows="4" maxlength="<?= SR_MAX_NOTE ?>" required
                placeholder="e.g. The reported login issue has been fixed. Please try logging in again."><?= e($oldText) ?></textarea>
      <small class="muted">Required. The submitter will be notified that the problem has been resolved and can read this explanation.</small>
    </div>
    <button type="submit" class="btn btn-primary" id="btn-resolve">Mark as Resolved</button>
  </form>
  <?php else: ?>
  <p class="muted form-note" id="resolved-note">This report has been resolved. No further action is needed.</p>
  <?php endif; ?>
  <p class="muted form-note">The original issue description and proof are kept as submitted and cannot be changed.</p>
</section>
<div class="form-actions"><a class="btn btn-outline" href="<?= e(url('admin/system-reports/index.php')) ?>">Back to System Reports</a></div>
<?php admin_page_end(); ?>
