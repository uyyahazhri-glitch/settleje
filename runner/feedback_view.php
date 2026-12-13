<?php
declare(strict_types=1);

/**
 * Runner > Feedback details. READ ONLY (GET only, no form). The feedback must belong to an order of the logged-in runner
 * (orders.runner_id from the session); another runner's feedback, a missing id or a bad id all give the same 404 page.
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/runner_layout.php';
require_once __DIR__ . '/../includes/runner_feedback.php';

$user     = require_role('runner');
$runnerId = (int) $user['id'];
$id       = rf_id($_GET['feedback'] ?? null);

$fb = null; $dbError = null;
try {
    $fb = $id !== null ? rf_find(db(), $runnerId, $id) : null;
} catch (PDOException $ex) {
    error_log('SettleJe runner feedback view error: ' . $ex->getMessage());
    $dbError = 'Unable to load this feedback right now. Please try again later.';
}
if ($fb === null && $dbError === null) {
    http_response_code(404);
}

runner_page_start($user, 'Feedback Details', 'feedback', 'Customer feedback for one of your orders (view only).', 0);
if ($dbError) { echo alert('error', $dbError); runner_page_end(); exit; }
if ($fb === null): ?>
  <section class="panel"><div class="empty-state"><p><strong>Feedback not found.</strong></p>
    <p class="muted">It does not exist or it is not for one of your orders.</p>
    <a class="btn btn-primary btn-sm" href="<?= e(url('runner/feedback.php')) ?>">Back to Feedback</a></div></section>
<?php runner_page_end(); exit; endif; ?>
<p class="crumb"><a href="<?= e(url('runner/feedback.php')) ?>">← Back to Feedback</a></p>
<section class="panel">
  <h2 class="panel-title">Customer</h2>
  <dl class="summary"><div><dt>Name</dt><dd><?= e($fb['customer_name']) ?></dd></div></dl>
</section>
<section class="panel" id="feedback-detail">
  <h2 class="panel-title">Order Information</h2>
  <dl class="summary">
    <div><dt>Order ID</dt><dd>#<?= (int) $fb['order_id'] ?></dd></div>
    <div><dt>Errand</dt><dd><?= e((string) ($fb['item_name'] ?? '—')) ?></dd></div>
    <div><dt>Order date</dt><dd><?= e(rf_when($fb['order_datetime'])) ?></dd></div>
    <div><dt>Completed</dt><dd><?= e(rf_when($fb['completed_at'])) ?></dd></div>
    <div><dt>Delivery category</dt><dd><?= e($fb['delivery_category']) ?></dd></div>
    <div><dt>Order status</dt><dd><?= e($fb['order_status']) ?></dd></div>
  </dl>
</section>
<section class="panel">
  <h2 class="panel-title">Feedback</h2>
  <dl class="summary">
    <div><dt>Feedback ID</dt><dd><?= e(rf_code((int) $fb['feedback_id'])) ?></dd></div>
    <div><dt>Submitted</dt><dd><?= e(rf_when($fb['created_at'])) ?></dd></div>
    <div><dt>Rating</dt><dd data-f="rating"><?= e(rf_rating($fb['rating'] !== null ? (int) $fb['rating'] : null)) ?></dd></div>
    <div><dt>Comment</dt><dd class="fb-comment-full" data-f="comment"><?= nl2br(e($fb['comments'])) ?></dd></div>
  </dl>
  <p class="muted fine">This feedback is shown exactly as the customer submitted it. Runners cannot change it.</p>
</section>
<?php runner_page_end();
