<?php
declare(strict_types=1);

/**
 * Customer > Report Issue / Give Feedback about ONE completed order (opened from the Order Completion page).
 * Optional: nothing is stored unless the form is submitted. Order and runner come from the database through the order id,
 * checked against the logged-in customer on the server; the form only carries the rating, the comment and the order id
 * (re-verified). PRG: a refresh after submitting never sends it again, and a second submit never adds a second row.
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/customer_layout.php';
require_once __DIR__ . '/../includes/customer_feedback.php';

$user       = require_role('customer');
$customerId = (int) $user['id'];
$isPost     = $_SERVER['REQUEST_METHOD'] === 'POST';
$oid        = ct_id($isPost ? ($_POST['order_id'] ?? null) : ($_GET['order'] ?? null));
$self       = 'customer/feedback.php' . ($oid !== null ? '?order=' . $oid : '');

$order = null; $existing = null; $dbError = null; $errors = []; $rating = null; $comment = '';
try {
    $pdo = db();
    $order = $oid !== null ? cf_order($pdo, $customerId, $oid) : null;
    if ($order === null) {
        flash_set('error', 'Feedback can only be given for your own completed orders.');
        redirect('customer/order_history.php');
    }
    $existing = cf_existing($pdo, $customerId, (int) $order['order_id']);
    if ($isPost) {
        if (!csrf_verify($_POST['csrf_token'] ?? null)) {
            flash_set('error', 'Your session has expired. Please try again.');
            redirect($self);
        }
        [$rating, $comment, $errors] = cf_clean($_POST);
        if (!$errors) {
            $r = cf_submit($pdo, $customerId, (int) $order['order_id'], $rating, $comment);
            flash_set($r['type'], $r['message']);
            redirect($self);
        }
    }
} catch (PDOException $ex) {
    error_log('SettleJe feedback page error: ' . $ex->getMessage());
    $dbError = 'Unable to load this page right now. Please try again later.';
}

customer_page_start($user, 'Feedback', 'feedback', '', 0);
if ($dbError) {
    echo alert('error', $dbError);
    customer_page_end();
    exit;
}
$err = static fn (string $k): string => isset($errors[$k]) ? '<small class="field-error">' . e($errors[$k]) . '</small>' : '';
?>
<div class="page-head">
  <p class="crumb"><a href="<?= e(url('customer/order_completed.php?order=' . (int) $order['order_id'])) ?>">← Back to order details</a></p>
  <h1>Report Issue / Give Feedback</h1>
  <p class="muted">Optional. Tell us how this order went. You can skip this and nothing changes for your order.</p>
</div>

<section class="panel order-runner" id="feedback-order" data-order="<?= (int) $order['order_id'] ?>">
  <span class="runner-avatar" aria-hidden="true"><?= e(admin_initials($order['runner_name'])) ?></span>
  <div>
    <p class="sel-eyebrow">Feedback about order #<?= (int) $order['order_id'] ?><?= $order['item_name'] ? ' · ' . e((string) $order['item_name']) : '' ?></p>
    <h2 class="sel-name" data-f="runner"><?= e($order['runner_name']) ?> <span class="hist-sub"><?= e(ch_runner_code($order['runner_id'])) ?></span></h2>
    <p class="muted">Ordered <?= e(ct_time($order['order_datetime'])) ?> · <?= ch_status_badge('Completed') ?></p>
  </div>
</section>

<?php if ($existing): ?>
<section class="panel" id="feedback-sent">
  <h2 class="panel-title">Your feedback was sent</h2>
  <dl class="summary">
    <div><dt>Rating</dt><dd><?= $existing['rating'] !== null ? (int) $existing['rating'] . ' / 5' : 'Not rated' ?></dd></div>
    <div><dt>Your feedback</dt><dd class="fb-text"><?= nl2br(e($existing['comments'])) ?></dd></div>
    <div><dt>Sent</dt><dd><?= e(ct_time($existing['created_at'])) ?></dd></div>
  </dl>
</section>
<div class="track-actions"><a class="btn btn-primary" href="<?= e(url('customer/order_history.php')) ?>">Go to Order History</a></div>
<?php else: ?>
<form method="post" action="<?= e(url('customer/feedback.php')) ?>" class="panel order-form" id="feedback-form" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="order_id" value="<?= (int) $order['order_id'] ?>">
  <?php if ($errors): ?><div class="alert alert-error" role="alert">Please fix the highlighted fields below.</div><?php endif; ?>
  <fieldset class="field">
    <legend>Rating <small class="muted">(optional)</small></legend>
    <div class="cat-options">
      <?php foreach ([5 => 'Excellent', 4 => 'Good', 3 => 'Okay', 2 => 'Poor', 1 => 'Bad'] as $n => $label): ?>
      <label class="cat-option"><input type="radio" name="rating" value="<?= $n ?>" <?= $rating === $n ? 'checked' : '' ?>><span><strong><?= $n ?> ★</strong><small><?= e($label) ?></small></span></label>
      <?php endforeach; ?>
    </div>
    <?= $err('rating') ?>
  </fieldset>
  <div class="field wide">
    <label for="comments">Your feedback or issue <span class="req">*</span></label>
    <textarea id="comments" name="comments" rows="5" maxlength="<?= CF_MAX_COMMENT ?>" placeholder="e.g. The runner was quick and polite / The item was wrong" class="<?= isset($errors['comments']) ? 'invalid' : '' ?>"><?= e($comment) ?></textarea>
    <?= $err('comments') ?>
  </div>
  <div class="form-actions completion-actions">
    <button type="submit" class="btn btn-primary">Submit Feedback</button>
    <a class="btn btn-outline" id="skip-feedback" href="<?= e(url('customer/order_history.php')) ?>">Skip, go to Order History</a>
  </div>
</form>
<?php endif; ?>
<?php customer_page_end(); ?>
