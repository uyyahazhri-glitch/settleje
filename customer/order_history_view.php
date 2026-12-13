<?php
declare(strict_types=1);

/**
 * Customer > Order History > View. READ-ONLY details of ONE order. The order is looked up by id AND the logged-in
 * customer's id, so another customer's id in the URL shows nothing (same message as a missing order).
 * (The live Order Tracking page stays untouched; this page is the history version of the details.)
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/customer_layout.php';
require_once __DIR__ . '/../includes/customer_history.php';

$user       = require_role('customer');
$customerId = (int) $user['id'];
$oid        = ct_id($_GET['order'] ?? null);

$o = null; $items = []; $dbError = null;
try {
    $pdo = db();
    $o = $oid !== null ? ch_find($pdo, $customerId, $oid) : null;
    if ($o !== null) {
        $items = ch_items($pdo, (int) $o['order_id']);
    }
} catch (PDOException $ex) {
    error_log('SettleJe order history detail error: ' . $ex->getMessage());
    $dbError = 'Unable to load this order right now. Please try again later.';
}
if ($o === null && $dbError === null) {            // invalid id, or an order that is not theirs: reveal nothing
    flash_set('error', 'That order could not be found.');
    redirect('customer/order_history.php');
}

customer_page_start($user, 'Order Details', 'history', '', 0);
if ($dbError) {
    echo alert('error', $dbError);
    echo '<a class="btn btn-outline btn-sm" href="' . e(url('customer/order_history.php')) . '">Back to Order History</a>';
    customer_page_end();
    exit;
}
$d        = ch_details($o['item_details'] ?? null);
$accepted = in_array($o['order_status'], ['Accepted', 'In Progress', 'Delivered', 'Completed'], true);   // runner phone only for a runner who took the order
[$payText] = ch_payment($o);
$method = $o['payment_method'] ?? $o['payment_preference'] ?? null;
$methodLabel = $method === null ? 'Not chosen' : ($method === 'QR' ? 'QR Code' : 'Cash');
if (($o['payment_method'] ?? null) === null && $method !== null) { $methodLabel .= ' (preferred)'; }
$payStatus = ($o['payment_status'] ?? null) ?? 'Not paid yet';
?>
<div class="page-head">
  <p class="crumb"><a href="<?= e(url('customer/order_history.php')) ?>">← Back to Order History</a></p>
  <h1>Order #<?= (int) $o['order_id'] ?> <span data-badge><?= ch_status_badge($o['order_status']) ?></span></h1>
  <p class="muted">Placed <?= e(ct_time($o['order_datetime'])) ?></p>
</div>

<div class="detail-grid" id="history-detail" data-order="<?= (int) $o['order_id'] ?>">
  <section class="panel">
    <h2 class="panel-title">Order Information</h2>
    <dl class="summary">
      <div><dt>Order ID</dt><dd data-f="id">#<?= (int) $o['order_id'] ?></dd></div>
      <div><dt>Order date &amp; time</dt><dd data-f="date"><?= e(ct_time($o['order_datetime'])) ?></dd></div>
      <div><dt>Current status</dt><dd data-f="status"><?= e(ch_status($o['order_status'])[0]) ?></dd></div>
      <?php if ($o['runner_delivered_at']): ?><div><dt>Delivered</dt><dd><?= e(ct_time($o['runner_delivered_at'])) ?></dd></div><?php endif; ?>
      <?php if ($o['completed_at'] || $o['customer_received_at']): ?><div><dt>Completed</dt><dd><?= e(ct_time($o['completed_at'] ?: $o['customer_received_at'])) ?></dd></div><?php endif; ?>
      <div><dt>Pickup location</dt><dd><?= $d['pickup'] !== '' ? e($d['pickup']) : '—' ?></dd></div>
      <div><dt>Delivery location</dt><dd><?= e($o['delivery_location']) ?></dd></div>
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
        <div><h3 class="sel-name" data-f="runner"><?= e($o['runner_name']) ?></h3><span class="hist-sub" data-f="runner-id"><?= e(ch_runner_code($o['runner_id'])) ?></span></div>
      </div>
      <?php if ($accepted && ($o['runner_phone'] ?? '') !== ''): ?><dl class="summary"><div><dt>Contact number</dt><dd data-f="runner-phone"><?= e($o['runner_phone']) ?></dd></div></dl><?php endif; ?>
    </section>
    <section class="panel">
      <h2 class="panel-title">Payment Summary</h2>
      <dl class="summary money">
        <div><dt>Item amount</dt><dd data-f="item"><?= e(order_money($o['item_cost'])) ?></dd></div>
        <div><dt>Delivery fee</dt><dd data-f="fee"><?= e(order_money($o['delivery_fee'])) ?></dd></div>
        <div class="total"><dt>Total amount</dt><dd data-f="total"><?= e(order_money($o['total_amount'])) ?></dd></div>
        <div><dt>Payment method</dt><dd data-f="method"><?= e($methodLabel) ?></dd></div>
        <div><dt>Payment status</dt><dd data-f="paystatus"><?= e((string) $payStatus) ?> <?= ch_payment_label($o) ?></dd></div>
      </dl>
    </section>
  </div>
</div>
<div class="track-actions"><a class="btn btn-outline" href="<?= e(url('customer/order_history.php')) ?>">Back to Order History</a></div>
<?php customer_page_end(); ?>
