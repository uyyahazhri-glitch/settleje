<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/../../includes/admin_layout.php';
require_once __DIR__ . '/../../includes/runner_admin.php';

$user = require_role('admin');
$id   = customer_id_from($_GET['id'] ?? null);

if ($id === null) {
    flash_set('error', 'Invalid runner.');
    redirect('admin/runners/index.php');
}

try {
    $runner = runner_find(db(), $id);
} catch (PDOException $ex) {
    error_log('SettleJe runner view error: ' . $ex->getMessage());
    flash_set('error', 'Unable to load the runner right now. Please try again later.');
    redirect('admin/runners/index.php');
}

if ($runner === null) {
    flash_set('error', 'Runner not found.');
    redirect('admin/runners/index.php');
}

$isActive  = $runner['account_status'] === 'Active';
$newStatus = $isActive ? 'Inactive' : 'Active';
$runnerId  = (int) $runner['runner_id'];

admin_page_start($user, 'Runner Details', 'runners',
    [['Dashboard', 'admin/dashboard.php'], ['Runner Management', 'admin/runners/index.php'], ['Runner #' . $runnerId, null]],
    'View the registered information for this runner.');
?>
<section class="panel detail-card">
  <div class="detail-head">
    <span class="avatar avatar-lg" aria-hidden="true"><?= e(admin_initials($runner['name'])) ?></span>
    <div>
      <h2 class="panel-title"><?= e($runner['name']) ?></h2>
      <p class="muted">Runner #<?= e((string) $runnerId) ?></p>
    </div>
    <div class="detail-status"><?= customer_status_badge($runner['account_status']) ?> <?= runner_availability_badge($runner['availability']) ?></div>
  </div>

  <dl class="detail-grid">
    <div><dt>Runner ID</dt><dd><?= e((string) $runnerId) ?></dd></div>
    <div><dt>Full Name</dt><dd><?= e($runner['name']) ?></dd></div>
    <div><dt>Student ID</dt><dd><?= e($runner['student_id']) ?></dd></div>
    <div><dt>Email</dt><dd class="break"><?= e($runner['email']) ?></dd></div>
    <div><dt>Phone Number</dt><dd><?= e($runner['phone_number']) ?></dd></div>
    <div><dt>Gender</dt><dd><?= $runner['gender'] !== null ? e($runner['gender']) : 'Not specified' ?></dd></div>
    <div><dt>Account Status</dt><dd><?= customer_status_badge($runner['account_status']) ?></dd></div>
    <div><dt>Availability</dt><dd><?= runner_availability_badge($runner['availability']) ?></dd></div>
    <div><dt>Registration Date</dt><dd><?= e(customer_format_date($runner['created_at'], true)) ?></dd></div>
    <div><dt>Last Updated</dt><dd><?= e(customer_format_date($runner['updated_at'], true)) ?></dd></div>
  </dl>

  <div class="detail-actions">
    <a class="btn btn-outline" href="<?= e(url('admin/runners/index.php')) ?>"><?= admin_icon('back') ?> Back to list</a>
    <button type="button" class="btn <?= $isActive ? 'btn-danger' : 'btn-success' ?>"
            data-status-action
            data-id="<?= e((string) $runnerId) ?>"
            data-name="<?= e($runner['name']) ?>"
            data-student="<?= e($runner['student_id']) ?>"
            data-new-status="<?= e($newStatus) ?>">
      <?= admin_icon($isActive ? 'ban' : 'checkc') ?> <?= $isActive ? 'Deactivate Account' : 'Activate Account' ?>
    </button>
  </div>
</section>

<?php runner_status_modal('view', runner_filters([])); ?>
<?php admin_page_end(); ?>
