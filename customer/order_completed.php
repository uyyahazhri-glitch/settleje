<?php
declare(strict_types=1);

/**
 * Customer > Order Completion Details. Opened right after "Confirm Received" (and safe to refresh: it only READS).
 * Only the logged-in customer's own COMPLETED order is shown; anything else redirects back with the same message.
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/customer_layout.php';
require_once __DIR__ . '/../includes/customer_history.php';
require_once __DIR__ . '/../includes/customer_feedback.php';

$user       = require_role('customer');
$customerId = (int) $user['id'];
$oid        = ct_id($_GET['order'] ?? null);

$o = null; $items = []; $sent = null; $dbError = null;
try {
    $pdo = db();
    $o = $oid !== null ? ch_find($pdo, $customerId, $oid) : null;
    if ($o !== null && $o['order_status'] === 'Completed') {
        $items = ch_items($pdo, (int) $o['order_id']);
        try { $sent = cf_existing($pdo, $customerId, (int) $o['order_id']); } catch (PDOException $ex) { error_log('SettleJe feedback lookup (is add_feedback_order.sql applied?): ' . $ex->getMessage()); }   // never break the completion page
    }
} catch (PDOException $ex) {
    error_log('SettleJe order completion page error: ' . $ex->getMessage());
    $dbError = 'Unable to load this order right now. Please try again later.';
}
if ($dbError === null && ($o === null || $o['order_status'] !== 'Completed')) {
    flash_set('error', $o === null ? 'That order could not be found.' : 'Order #' . (int) $o['order_id'] . ' is not completed yet.');
    redirect($o === null ? 'customer/order_tracking.php' : 'customer/order_tracking_view.php?order=' . (int) $o['order_id']);
}

customer_page_start($user, 'Order Completed', 'tracking', '', 0);
if ($dbError) {
    echo alert('error', $dbError);
    customer_page_end();
    exit;
}
$d = ch_details($o['item_details'] ?? null);
$method = $o['payment_method'] ?? $o['payment_preference'] ?? null;
$methodLabel = $method === null ? 'Not chosen' : ($method === 'QR' ? 'QR Code' : 'Cash');
if (($o['payment_method'] ?? null) === null && $method !== null) { $methodLabel .= ' (preferred)'; }
$payStatus = ($o['payment_status'] ?? null) ?? 'Not paid yet';
?>
<div class="page-head">
  <h1>Order #<?= (int) $o['order_id'] ?> <span data-badge><?= ch_status_badge($o['order_status']) ?></span></h1>
  <p class="muted">Thank you for confirming. Here are the details of your completed order.</p>
</div>

<div class="detail-grid" id="completion-detail" data-order="<?= (int) $o['order_id'] ?>">
  <section class="panel">
    <h2 class="panel-title">Order Information</h2>
    <dl class="summary">
      <div><dt>Order ID</dt><dd data-f="id">#<?= (int) $o['order_id'] ?></dd></div>
      <div><dt>Order date &amp; time</dt><dd data-f="date"><?= e(ct_time($o['order_datetime'])) ?></dd></div>
      <div><dt>Order status</dt><dd data-f="status">Completed</dd></div>
      <?php if ($o['completed_at'] || $o['customer_received_at']): ?><div><dt>Completed</dt><dd><?= e(ct_time($o['completed_at'] ?: $o['customer_received_at'])) ?></dd></div><?php endif; ?>
      <div><dt>Pickup location</dt><dd><?= $d['pickup'] !== '' ? e($d['pickup']) : '—' ?></dd></div>
      <div><dt>Delivery location</dt><dd data-f="delivery"><?= e($o['delivery_location']) ?></dd></div>
      <?php if ($d['instructions'] !== ''): ?><div><dt>Special instructions</dt><dd><?= e($d['instructions']) ?></dd></div><?php endif; ?>
    </dl>
    <h2 class="panel-title">Errand Details</h2>
<?php if ($items): ?>
    <div class="hist-wrap flat"><table class="hist-table small" id="detail-items">
      <thead><tr><th>Item</th><th>Description</th><th>Qty</th></tr></thead>
      <tbody>
<?php foreach ($items as $it): $id = ch_details($it['item_details'] ?? null); ?>
        <tr><td><?= e($it['item_name']) ?></td><td><?= $id['details'] !== '' ? e($id['details']) : '—' ?></td><td><?= (int) $it['quantity'] ?></td></tr>
<?php endforeach; ?>
      </tbody>
    </table></div>
<?php else: ?>
    <p class="muted">No item details were recorded for this order.</p>
<?php endif; ?>
  </section>

  <div class="detail-side">
    <section class="panel">
      <h2 class="panel-title">Runner Information</h2>
      <div class="order-runner flat">
        <span class="runner-avatar" aria-hidden="true"><?= e(admin_initials($o['runner_name'])) ?></span>
        <div><h3 class="sel-name" data-f="runner"><?= e($o['runner_name']) ?></h3><span class="hist-sub"><?= e(ch_runner_code($o['runner_id'])) ?></span></div>
      </div>
      <?php if (($o['runner_phone'] ?? '') !== ''): ?><dl class="summary"><div><dt>Contact number</dt><dd data-f="runner-phone"><?= e($o['runner_phone']) ?></dd></div></dl><?php endif; ?>
    </section>
    <section class="panel">
      <h2 class="panel-title">Payment Information</h2>
      <dl class="summary money">
        <div><dt>Item cost</dt><dd data-f="item"><?= e(order_money($o['item_cost'])) ?></dd></div>
        <div><dt>Delivery fee</dt><dd data-f="fee"><?= e(order_money($o['delivery_fee'])) ?></dd></div>
        <div class="total"><dt>Total payment</dt><dd data-f="total"><?= e(order_money($o['total_amount'])) ?></dd></div>
        <div><dt>Payment method</dt><dd data-f="method"><?= e($methodLabel) ?></dd></div>
        <div><dt>Payment status</dt><dd data-f="paystatus"><?= e((string) $payStatus) ?> <?= ch_payment_label($o) ?></dd></div>
      </dl>
    </section>
  </div>
</div>
<div class="track-actions completion-actions">
  <a class="btn btn-primary" id="go-history" href="<?= e(url('customer/order_history.php')) ?>">Go to Order History</a>
  <a class="btn btn-outline" id="go-feedback" href="<?= e(url('customer/feedback.php?order=' . (int) $o['order_id'])) ?>"><?= $sent ? 'View my feedback' : 'Report Issue / Give Feedback' ?></a>
</div>
<p class="muted completion-note">Feedback is optional. You can go straight to Order History at any time.</p>
<?php customer_page_end(); ?>
