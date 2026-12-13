<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/../../includes/admin_layout.php';
require_once __DIR__ . '/../../includes/customer_admin.php';

$user = require_role('admin');
$id   = customer_id_from($_GET['id'] ?? null);

if ($id === null) {
    flash_set('error', 'Invalid customer.');
    redirect('admin/customers/index.php');
}

try {
    $customer = customer_find(db(), $id);
} catch (PDOException $ex) {
    error_log('SettleJe customer view error: ' . $ex->getMessage());
    flash_set('error', 'Unable to load the customer right now. Please try again later.');
    redirect('admin/customers/index.php');
}

if ($customer === null) {
    flash_set('error', 'Customer not found.');
    redirect('admin/customers/index.php');
}

$isActive  = $customer['account_status'] === 'Active';
$newStatus = $isActive ? 'Inactive' : 'Active';

admin_page_start($user, 'Customer Details', 'customers',
    [['Dashboard', 'admin/dashboard.php'], ['Customer Management', 'admin/customers/index.php'], ['Customer #' . $customer['customer_id'], null]],
    'View the registered information for this customer.');
?>
<section class="panel detail-card">
  <div class="detail-head">
    <span class="avatar avatar-lg" aria-hidden="true"><?= e(admin_initials($customer['name'])) ?></span>
    <div>
      <h2 class="panel-title"><?= e($customer['name']) ?></h2>
      <p class="muted">Customer #<?= e((string) $customer['customer_id']) ?></p>
    </div>
    <div class="detail-status"><?= customer_status_badge($customer['account_status']) ?></div>
  </div>

  <dl class="detail-grid">
    <div><dt>Customer ID</dt><dd><?= e((string) $customer['customer_id']) ?></dd></div>
    <div><dt>Full Name</dt><dd><?= e($customer['name']) ?></dd></div>
    <div><dt>Student ID</dt><dd><?= e($customer['student_id']) ?></dd></div>
    <div><dt>Email</dt><dd class="break"><?= e($customer['email']) ?></dd></div>
    <div><dt>Phone Number</dt><dd><?= e($customer['phone_number']) ?></dd></div>
    <div><dt>Gender</dt><dd><?= $customer['gender'] !== null ? e($customer['gender']) : 'Not specified' ?></dd></div>
    <div><dt>Account Status</dt><dd><?= customer_status_badge($customer['account_status']) ?></dd></div>
    <div><dt>Registration Date</dt><dd><?= e(customer_format_date($customer['created_at'], true)) ?></dd></div>
    <div><dt>Last Updated</dt><dd><?= e(customer_format_date($customer['updated_at'], true)) ?></dd></div>
  </dl>

  <div class="detail-actions">
    <a class="btn btn-outline" href="<?= e(url('admin/customers/index.php')) ?>"><?= admin_icon('back') ?> Back to list</a>
    <button type="button" class="btn <?= $isActive ? 'btn-danger' : 'btn-success' ?>"
            data-status-action
            data-id="<?= e((string) (int) $customer['customer_id']) ?>"
            data-name="<?= e($customer['name']) ?>"
            data-student="<?= e($customer['student_id']) ?>"
            data-new-status="<?= e($newStatus) ?>">
      <?= admin_icon($isActive ? 'ban' : 'checkc') ?> <?= $isActive ? 'Deactivate Account' : 'Activate Account' ?>
    </button>
  </div>
</section>

<?php customer_status_modal('view', customer_filters([])); ?>
<?php admin_page_end(); ?>
