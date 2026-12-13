<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/customer_layout.php';
require_once __DIR__ . '/../includes/customer_order.php';

$user       = require_role('customer');
$customerId = (int) $user['id'];

// The customer's payment choice is remembered in their draft as soon as they click a card (so Back / refresh keep it).
// Only 'QR' or 'Cash' is accepted; this saves nothing about payment itself - it is just the preference.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $okPost = csrf_verify($_POST['csrf_token'] ?? null) && co_draft($customerId) !== null && ($m = co_payment_clean($_POST['payment_method'] ?? null)) !== null;
    if ($okPost) { co_payment_set($customerId, $m); }
    http_response_code($okPost ? 204 : 400);
    exit;
}

$draft = co_draft($customerId);
if ($draft === null) {                                           // nothing to review (e.g. already confirmed, or session ended)
    flash_set('info', 'There is no order to review. Please fill in the order form.');
    redirect('customer/create_order.php');
}
[$f, $fieldErrors] = co_validate($draft['fields']);              // never trust the stored answers blindly
if ($fieldErrors) {
    flash_set('error', 'Please check your order details.');
    redirect('customer/create_order.php');
}

$runner = null; $pricing = null; $problem = ''; $dbError = null;
try {
    $pdo = db();
    $check = cr_revalidate_selection($pdo, $customerId);
    if ($check['ok']) { $runner = $check['runner']; } else { $problem = $check['message']; }
    $pricing = co_pricing($pdo, $f['delivery_category']);
} catch (PDOException $ex) {
    error_log('SettleJe review order page error: ' . $ex->getMessage());
    $dbError = 'Unable to load your order summary right now. Please try again later.';
}
$payChoice  = co_payment_get($customerId);
$canConfirm = $runner !== null && $pricing !== null && !$dbError;

customer_page_start($user, 'Review Order', 'create-order', '', 0);
?>
<div class="page-head">
  <h1>Review Order Summary</h1>
  <p class="muted">Check everything below. Your order is not sent until you click <strong>Confirm Order</strong>.</p>
</div>
<?php
if ($dbError) { echo alert('error', $dbError); }
if (!$dbError && $runner === null) { echo alert('error', $problem !== '' ? $problem : 'Please select a runner first.'); }
if (!$dbError && $pricing === null && $runner !== null) { echo alert('error', 'The delivery fee for this category is not available right now. Please go back and try later.'); }
?>
<div class="review-grid">
  <section class="panel">
    <h2 class="panel-title">Runner</h2>
    <?php if ($runner): ?>
    <div class="order-runner flat">
      <span class="runner-avatar" aria-hidden="true"><?= e(admin_initials($runner['name'])) ?></span>
      <div><h3 class="sel-name"><?= e($runner['name']) ?></h3><?= runner_availability_badge($runner['availability']) ?></div>
    </div>
    <?php else: ?><p class="muted">No eligible runner selected.</p><?php endif; ?>
  </section>

  <section class="panel">
    <h2 class="panel-title">Order information</h2>
    <dl class="summary">
      <div><dt>Delivery category</dt><dd><?= e($f['delivery_category']) ?></dd></div>
      <div><dt>Item</dt><dd><?= e($f['item_name']) ?></dd></div>
      <div><dt>Quantity</dt><dd><?= e($f['quantity']) ?></dd></div>
      <div><dt>Item description</dt><dd><?= $f['item_details'] !== '' ? e($f['item_details']) : '<span class="muted-dash">—</span>' ?></dd></div>
      <div><dt>Pickup location</dt><dd><?= e($f['pickup_location']) ?></dd></div>
      <div><dt>Delivery location</dt><dd><?= e($f['delivery_location']) ?></dd></div>
      <div><dt>Additional instructions</dt><dd><?= $f['instructions'] !== '' ? e($f['instructions']) : '<span class="muted-dash">—</span>' ?></dd></div>
      <div><dt>Payment method</dt><dd id="pay-summary"><?= $payChoice !== null ? e(CO_PAYMENT_METHODS[$payChoice]) : '<span class="muted-dash">Not selected yet</span>' ?></dd></div>
    </dl>
  </section>

  <section class="panel">
    <h2 class="panel-title">Payment summary</h2>
    <?php if ($pricing): ?>
    <dl class="summary money">
      <div><dt>Item cost</dt><dd>RM <?= e($pricing['item_cost']) ?><small class="muted">The runner confirms the item cost after accepting your order.</small></dd></div>
      <div><dt>Delivery fee (<?= e($f['delivery_category']) ?>)</dt><dd>RM <?= e($pricing['delivery_fee']) ?></dd></div>
      <div class="total"><dt>Total amount</dt><dd>RM <?= e($pricing['total']) ?></dd></div>
    </dl>
    <p class="muted fine">No payment is taken now. Your payment method is only a preference: you and the runner arrange the actual payment in the Chatbox.</p>
    <?php else: ?><p class="muted">Not available.</p><?php endif; ?>
  </section>
</div>

<?php if ($canConfirm): ?>
<form method="post" action="<?= e(url('customer/confirm_order.php')) ?>" data-confirm-lock id="confirm-form">
  <?= csrf_field() ?>
  <input type="hidden" name="nonce" value="<?= e((string) $draft['nonce']) ?>">
  <input type="hidden" name="fee" value="<?= e($pricing['delivery_fee']) ?>">
  <section class="panel pay-pick">
    <h2 class="panel-title" id="pay-title">Select Payment Method</h2>
    <p class="muted fine">Choose how you prefer to pay. The runner will see your choice in the Chatbox.</p>
    <div class="cat-options pay-options" role="radiogroup" aria-labelledby="pay-title">
      <label class="cat-option pay-option">
        <input type="radio" name="payment_method" value="QR" required <?= $payChoice === 'QR' ? 'checked' : '' ?>>
        <svg class="pay-icon" viewBox="0 0 24 24" width="30" height="30" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20 14v1M14 20h1M18 19h3v2h-3z"/></svg>
        <span><strong>QR Code</strong><small>Pay using the runner's bank QR code.</small></span>
      </label>
      <label class="cat-option pay-option">
        <input type="radio" name="payment_method" value="Cash" required <?= $payChoice === 'Cash' ? 'checked' : '' ?>>
        <svg class="pay-icon" viewBox="0 0 24 24" width="30" height="30" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.8"/><path d="M6 9.5v.01M18 14.5v.01"/></svg>
        <span><strong>Cash</strong><small>Pay directly in cash to the runner.</small></span>
      </label>
    </div>
  </section>
</form>
<?php endif; ?>

<div class="review-actions">
  <a class="btn btn-outline btn-lg" href="<?= e(url('customer/create_order.php')) ?>">← Back (edit order)</a>
  <?php if ($canConfirm): ?>
  <button type="submit" form="confirm-form" class="btn btn-success btn-lg" id="confirm-btn">Confirm Order</button>
  <?php else: ?>
  <span class="btn btn-success btn-lg is-disabled" aria-disabled="true">Confirm Order</span>
  <?php endif; ?>
</div>
<script>
  // Stops accidental double clicks: the button is disabled as soon as the form is sent (the server also refuses duplicates).
  // A browser needs one payment card chosen before it will send the form; the server checks again.
  (function () {
    var f = document.getElementById('confirm-form'); if (!f) { return; }
    var names = { QR: 'QR Code', Cash: 'Cash' }, sum = document.getElementById('pay-summary');
    f.addEventListener('submit', function () { var b = document.getElementById('confirm-btn'); setTimeout(function () { b.disabled = true; b.textContent = 'Placing order…'; }, 0); });
    f.querySelectorAll('input[name=payment_method]').forEach(function (r) {
      r.addEventListener('change', function () {
        if (!r.checked) { return; }
        if (sum) { sum.textContent = names[r.value] || ''; }
        var fd = new FormData(); fd.append('csrf_token', f.elements.csrf_token.value); fd.append('payment_method', r.value);
        fetch(location.pathname, { method: 'POST', body: fd, credentials: 'same-origin' }).catch(function () {});   // remembered on the server for Back / refresh
      });
    });
  })();
</script>
<?php customer_page_end(); ?>
