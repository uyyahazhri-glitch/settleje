<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/../../includes/admin_layout.php';
require_once __DIR__ . '/../../includes/customer_admin.php';
require_once __DIR__ . '/../../includes/admin_feedback.php';

$user = require_role('admin');
af_require_read_only();
$id = af_id($_GET['id'] ?? null);
if ($id === null) {
    flash_set('error', 'Invalid feedback.');
    redirect('admin/feedback/index.php');
}
try {
    $fb = af_find(db(), $id);
} catch (PDOException $ex) {
    error_log('SettleJe admin feedback view error: ' . $ex->getMessage());
    flash_set('error', 'Unable to load the feedback right now. Please try again later.');
    redirect('admin/feedback/index.php');
}
if ($fb === null) {
    flash_set('error', 'Feedback not found.');
    redirect('admin/feedback/index.php');
}

admin_page_start($user, 'Feedback Details', 'feedback',
    [['Dashboard', 'admin/dashboard.php'], ['Feedback Management', 'admin/feedback/index.php'], [af_code($id), null]],
    'Complete customer feedback (view only).', false, ['assets/css/admin_feedback.css']);
?>
<section class="panel detail-card" id="feedback-detail">
  <div class="detail-head">
    <span class="avatar avatar-lg" aria-hidden="true"><?= admin_icon('chat') ?></span>
    <div>
      <h2 class="panel-title"><?= e(af_code($id)) ?></h2>
      <p class="muted">Submitted <?= e(af_when($fb['created_at'])) ?></p>
    </div>
    <div class="detail-status" data-f="rating"><?= af_stars($fb['rating'] !== null ? (int) $fb['rating'] : null) ?></div>
  </div>

  <h3 class="detail-section-title">Feedback</h3>
  <dl class="detail-grid">
    <div><dt>Feedback ID</dt><dd><?= e(af_code($id)) ?></dd></div>
    <div><dt>Related Order ID</dt><dd>#<?= e((string) (int) $fb['order_id']) ?></dd></div>
    <div><dt>Submitted</dt><dd><?= e(af_when($fb['created_at'])) ?></dd></div>
  </dl>
  <div class="fb-full" data-f="comment"><?= nl2br(e($fb['comments'])) ?></div>

  <h3 class="detail-section-title">Customer Information</h3>
  <dl class="detail-grid">
    <div><dt>Customer ID</dt><dd><?= e((string) (int) $fb['customer_id']) ?></dd></div>
    <div><dt>Customer Name</dt><dd><?= e($fb['customer_name']) ?></dd></div>
    <div><dt>Student ID</dt><dd><?= e($fb['customer_student_id']) ?></dd></div>
  </dl>

  <h3 class="detail-section-title">Runner Information</h3>
  <dl class="detail-grid">
    <div><dt>Runner ID</dt><dd><?= e((string) (int) $fb['runner_id']) ?></dd></div>
    <div><dt>Runner Name</dt><dd><?= e($fb['runner_name']) ?></dd></div>
    <div><dt>Student ID</dt><dd><?= e($fb['runner_student_id']) ?></dd></div>
  </dl>

  <h3 class="detail-section-title">Order Information</h3>
  <dl class="detail-grid">
    <div><dt>Order ID</dt><dd>#<?= e((string) (int) $fb['order_id']) ?></dd></div>
    <div><dt>Order Date</dt><dd><?= e(customer_format_date($fb['order_datetime'], true)) ?></dd></div>
    <div><dt>Completed</dt><dd><?= e(customer_format_date($fb['completed_at'], true)) ?></dd></div>
    <div><dt>Delivery Category</dt><dd><?= e($fb['delivery_category']) ?></dd></div>
    <div><dt>Delivery Location</dt><dd><?= e($fb['delivery_location']) ?></dd></div>
    <div><dt>Order Status</dt><dd><?= e($fb['order_status']) ?></dd></div>
  </dl>

  <p class="muted fine">This feedback is shown exactly as the customer submitted it. Admin cannot edit or delete it.</p>
  <div class="form-actions"><a class="btn btn-outline" href="<?= e(url('admin/feedback/index.php')) ?>"><?= admin_icon('back') ?> Back to Feedback</a>
    <?php if ($fb['order_id']): ?><a class="btn btn-outline" href="<?= e(url('admin/orders/view.php?id=' . (int) $fb['order_id'])) ?>">View Order</a><?php endif; ?></div>
</section>
<?php admin_page_end(); ?>
