<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/../../includes/admin_layout.php';
require_once __DIR__ . '/../../includes/subscription_admin.php';

$user = require_role('admin');
$id   = customer_id_from($_GET['id'] ?? null);

if ($id === null) {
    flash_set('error', 'Invalid subscription.');
    redirect('admin/subscriptions/index.php');
}

try {
    $sub = sub_find(db(), $id);
} catch (PDOException $ex) {
    error_log('SettleJe subscription view error: ' . $ex->getMessage());
    flash_set('error', 'Unable to load the subscription right now. Please try again later.');
    redirect('admin/subscriptions/index.php');
}

if ($sub === null) {
    flash_set('error', 'Subscription not found.');
    redirect('admin/subscriptions/index.php');
}

$subId = (int) $sub['subscription_id'];

admin_page_start($user, 'Subscription Details', 'subscriptions',
    [['Dashboard', 'admin/dashboard.php'], ['Subscription Fee Management', 'admin/subscriptions/index.php'], ['Subscription #' . $subId, null]],
    'View the complete information for this subscription.');
?>
<section class="panel detail-card">
  <div class="detail-head">
    <span class="avatar avatar-lg" aria-hidden="true"><?= admin_icon('card') ?></span>
    <div>
      <h2 class="panel-title">Subscription #<?= e((string) $subId) ?></h2>
      <p class="muted"><?= e($sub['runner_name']) ?></p>
    </div>
    <div class="detail-status"><?= sub_status_badge($sub['subscription_status']) ?> <?= sub_payment_badge($sub['payment_status']) ?></div>
  </div>

  <h3 class="detail-section-title">Runner Information</h3>
  <dl class="detail-grid">
    <div><dt>Runner ID</dt><dd><?= e((string) (int) $sub['runner_id']) ?></dd></div>
    <div><dt>Runner Name</dt><dd><?= e($sub['runner_name']) ?></dd></div>
  </dl>

  <h3 class="detail-section-title">Subscription Information</h3>
  <dl class="detail-grid">
    <div><dt>Subscription ID</dt><dd>#<?= e((string) $subId) ?></dd></div>
    <div><dt>Amount</dt><dd><?= e(order_money($sub['amount'])) ?></dd></div>
    <div><dt>Subscription Status</dt><dd><?= sub_status_badge($sub['subscription_status']) ?></dd></div>
    <div><dt>Start Date</dt><dd><?= e(sub_format_date($sub['start_date'])) ?></dd></div>
    <div><dt>End Date</dt><dd><?= e(sub_format_date($sub['end_date'])) ?></dd></div>
    <div><dt>Created At</dt><dd><?= e(sub_format_date($sub['created_at'], true)) ?></dd></div>
    <div><dt>Updated At</dt><dd><?= e(sub_format_date($sub['updated_at'], true)) ?></dd></div>
  </dl>

  <h3 class="detail-section-title">Payment Information</h3>
  <dl class="detail-grid">
    <div><dt>Payment Status</dt><dd><?= sub_payment_badge($sub['payment_status']) ?></dd></div>
    <div><dt>Payment Date</dt><dd><?= e(sub_format_date($sub['payment_date'], true)) ?></dd></div>
  </dl>
  <h3 class="detail-section-title">Payment Proof</h3>
  <dl class="detail-grid">
    <div><dt>Proof Status</dt><dd data-field="proof-status"><?= sub_proof_cell($sub) ?></dd></div>
    <div><dt>Submitted At</dt><dd><?= e(sub_format_date($sub['proof_submitted_at'], true)) ?></dd></div>
    <div><dt>Verified At</dt><dd><?= e(sub_format_date($sub['verified_at'], true)) ?></dd></div>
    <?php if (($sub['rejection_reason'] ?? '') !== ''): ?><div><dt>Rejection Reason</dt><dd><?= e($sub['rejection_reason']) ?></dd></div><?php endif; ?>
  </dl>
<?php if (($sub['payment_proof_path'] ?? '') !== ''): ?>
  <p><img class="sub-proof" src="<?= e(url('admin/subscriptions/file.php?type=proof&id=' . $subId)) ?>" alt="Payment proof for subscription #<?= e((string) $subId) ?>" style="max-width:100%;max-height:420px"></p>
<?php endif; ?>
<?php if ($sub['subscription_status'] === 'Pending' && $sub['payment_status'] === 'Unpaid' && $sub['proof_status'] === 'Submitted'): ?>
  <div class="detail-actions" id="verify-actions">
    <form method="post" action="<?= e(url('admin/subscriptions/action.php')) ?>" class="inline-form"
          data-confirm-message="Approve this payment? The subscription will become Active for 30 days and the runner account will become Active." data-confirm-lock>
      <?= csrf_field() ?><input type="hidden" name="subscription_id" value="<?= $subId ?>"><input type="hidden" name="action" value="approve">
      <button type="submit" class="btn btn-success">Approve Payment</button>
    </form>
    <form method="post" action="<?= e(url('admin/subscriptions/action.php')) ?>" class="inline-form"
          data-confirm-message="Reject this payment? The runner account stays Inactive and the runner can upload a new payment proof." data-confirm-lock>
      <?= csrf_field() ?><input type="hidden" name="subscription_id" value="<?= $subId ?>"><input type="hidden" name="action" value="reject">
      <input type="text" name="reason" maxlength="255" placeholder="Reason for rejection (optional)" aria-label="Reason for rejection">
      <button type="submit" class="btn btn-outline btn-reject">Reject Payment</button>
    </form>
  </div>
<?php endif; ?>
  <p class="muted form-note">Subscription status and payment status are recorded separately. The payment status shown here is the recorded value; it is not worked out from the payment date.</p>

  <div class="detail-actions">
    <a class="btn btn-outline" href="<?= e(url('admin/subscriptions/index.php')) ?>"><?= admin_icon('back') ?> Back to list</a>
  </div>
</section>
<?php admin_page_end(); ?>
