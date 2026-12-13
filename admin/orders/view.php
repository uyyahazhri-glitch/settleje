<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/../../includes/admin_layout.php';
require_once __DIR__ . '/../../includes/order_admin.php';

$user = require_role('admin');
$id   = customer_id_from($_GET['id'] ?? null);

if ($id === null) {
    flash_set('error', 'Invalid order.');
    redirect('admin/orders/index.php');
}

try {
    $data = order_find(db(), $id);
} catch (PDOException $ex) {
    error_log('SettleJe order view error: ' . $ex->getMessage());
    flash_set('error', 'Unable to load the order right now. Please try again later.');
    redirect('admin/orders/index.php');
}

if ($data === null) {
    flash_set('error', 'Order not found.');
    redirect('admin/orders/index.php');
}

['order' => $o, 'items' => $items, 'payment' => $pay, 'cancellation' => $cancel] = $data;
$orderId = (int) $o['order_id'];
$when    = static fn (?string $v): string => customer_format_date($v, true);

admin_page_start($user, 'Order Details', 'orders',
    [['Dashboard', 'admin/dashboard.php'], ['Order Management', 'admin/orders/index.php'], ['Order #' . $orderId, null]],
    'View the complete information for this order.');
?>
<section class="panel detail-card">
  <div class="detail-head">
    <span class="avatar avatar-lg" aria-hidden="true"><?= admin_icon('orders') ?></span>
    <div>
      <h2 class="panel-title">Order #<?= e((string) $orderId) ?></h2>
      <p class="muted"><?= e($when($o['order_datetime'])) ?></p>
    </div>
    <div class="detail-status"><?= order_status_badge($o['order_status']) ?> <?= order_payment_badge($pay['payment_status'] ?? null) ?></div>
  </div>

  <h3 class="detail-section-title">Order Information</h3>
  <dl class="detail-grid">
    <div><dt>Order ID</dt><dd>#<?= e((string) $orderId) ?></dd></div>
    <div><dt>Order Date</dt><dd><?= e(customer_format_date($o['order_datetime'])) ?></dd></div>
    <div><dt>Order Time</dt><dd><?= e((new DateTime($o['order_datetime']))->format('g:i A')) ?></dd></div>
    <div><dt>Order Status</dt><dd><?= order_status_badge($o['order_status']) ?></dd></div>
    <div><dt>Runner Responded</dt><dd><?= e($when($o['runner_responded_at'])) ?></dd></div>
    <div><dt>Cost Confirmed by Customer</dt><dd><?= e($when($o['cost_confirmed_at'])) ?></dd></div>
    <div><dt>Items Delivered (Runner)</dt><dd><?= e($when($o['runner_delivered_at'])) ?></dd></div>
    <div><dt>Items Received (Customer)</dt><dd><?= e($when($o['customer_received_at'])) ?></dd></div>
    <div><dt>Completed</dt><dd><?= e($when($o['completed_at'])) ?></dd></div>
  </dl>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>No.</th><th>Item</th><th>Details</th><th>Quantity</th></tr></thead>
      <tbody>
      <?php if (!$items): ?>
        <tr><td colspan="4"><span class="muted-dash">No items recorded.</span></td></tr>
      <?php endif; ?>
      <?php foreach ($items as $i => $item): ?>
        <tr>
          <td data-label="No."><?= e((string) ($i + 1)) ?></td>
          <td data-label="Item" class="cell-name"><?= e($item['item_name']) ?></td>
          <td data-label="Details"><?= $item['item_details'] !== null && $item['item_details'] !== '' ? e($item['item_details']) : '<span class="muted-dash">—</span>' ?></td>
          <td data-label="Quantity"><?= e((string) $item['quantity']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <h3 class="detail-section-title">Customer Information</h3>
  <dl class="detail-grid">
    <div><dt>Customer ID</dt><dd><?= e((string) (int) $o['customer_id']) ?></dd></div>
    <div><dt>Customer Name</dt><dd><?= e($o['customer_name']) ?></dd></div>
    <div><dt>Student ID</dt><dd><?= e($o['customer_student_id']) ?></dd></div>
    <div><dt>Email</dt><dd class="break"><?= e($o['customer_email']) ?></dd></div>
    <div><dt>Phone Number</dt><dd><?= e($o['customer_phone']) ?></dd></div>
  </dl>

  <h3 class="detail-section-title">Delivery Information</h3>
  <dl class="detail-grid">
    <div><dt>Delivery Location</dt><dd><?= e($o['delivery_location']) ?></dd></div>
    <div><dt>Delivery Category</dt><dd><?= e($o['delivery_category']) ?></dd></div>
    <div><dt>Delivery Fee</dt><dd><?= e(order_money($o['delivery_fee'])) ?></dd></div>
    <div><dt>Delivery Status</dt><dd><?= order_status_badge($o['order_status']) ?></dd></div>
  </dl>

  <h3 class="detail-section-title">Runner Information</h3>
  <dl class="detail-grid">
    <div><dt>Runner ID</dt><dd><?= e((string) (int) $o['runner_id']) ?></dd></div>
    <div><dt>Runner Name</dt><dd><?= e($o['runner_name']) ?></dd></div>
    <div><dt>Student ID</dt><dd><?= e($o['runner_student_id']) ?></dd></div>
    <div><dt>Phone Number</dt><dd><?= e($o['runner_phone']) ?></dd></div>
    <div><dt>Account Status</dt><dd><?= customer_status_badge($o['runner_account_status']) ?></dd></div>
    <div><dt>Availability</dt><dd><?= runner_availability_badge($o['runner_availability']) ?></dd></div>
  </dl>

  <h3 class="detail-section-title">Payment Information</h3>
  <dl class="detail-grid">
    <div><dt>Item Cost</dt><dd><?= e(order_money($o['item_cost'])) ?></dd></div>
    <div><dt>Delivery Fee</dt><dd><?= e(order_money($o['delivery_fee'])) ?></dd></div>
    <div><dt>Total Amount</dt><dd><?= e(order_money($o['total_amount'])) ?></dd></div>
    <?php if ($pay === null): ?>
      <div><dt>Payment</dt><dd><?= order_payment_badge(null) ?></dd></div>
    <?php else: ?>
      <div><dt>Payment Method</dt><dd><?= e($pay['payment_method']) ?></dd></div>
      <div><dt>Payment Status</dt><dd><?= order_payment_badge($pay['payment_status']) ?></dd></div>
      <div><dt>Amount Paid</dt><dd><?= e(order_money($pay['amount'])) ?></dd></div>
      <div><dt>Payment Proof</dt><dd><?= $pay['payment_proof_path'] !== null && $pay['payment_proof_path'] !== '' ? 'Uploaded' : ($pay['payment_method'] === 'Cash' ? 'Not required (cash)' : 'Not uploaded') ?></dd></div>
      <div><dt>Verified By</dt><dd><?= $pay['verified_by_name'] !== null ? e($pay['verified_by_name']) : '<span class="muted-dash">—</span>' ?></dd></div>
      <div><dt>Payment Date (Verified)</dt><dd><?= e($when($pay['verified_at'])) ?></dd></div>
      <div><dt>Refund Status</dt><dd><?= e($pay['refund_status']) ?></dd></div>
      <?php if ($pay['refund_status'] !== 'Not Applicable'): ?>
        <div><dt>Refund Amount</dt><dd><?= $pay['refund_amount'] !== null ? e(order_money($pay['refund_amount'])) : '—' ?></dd></div>
        <div><dt>Refunded On</dt><dd><?= e($when($pay['refunded_at'])) ?></dd></div>
        <div><dt>Refund Note</dt><dd><?= $pay['refund_note'] !== null && $pay['refund_note'] !== '' ? e($pay['refund_note']) : '—' ?></dd></div>
      <?php endif; ?>
    <?php endif; ?>
  </dl>

  <?php if ($cancel !== null || $o['order_status'] === 'Cancelled'): ?>
  <h3 class="detail-section-title">Cancellation</h3>
  <?php if ($cancel === null): ?>
    <p class="muted">This order is cancelled, but no cancellation details were recorded.</p>
  <?php else: ?>
  <dl class="detail-grid">
    <div><dt>Cancelled By</dt><dd><?= e($cancel['cancelled_by']) ?></dd></div>
    <div><dt>Cancelled On</dt><dd><?= e($when($cancel['cancelled_at'])) ?></dd></div>
    <div><dt>Status Before Cancellation</dt><dd><?= e($cancel['order_status_before_cancel']) ?></dd></div>
    <div><dt>Payment Status at Cancellation</dt><dd><?= $cancel['payment_status_at_cancel'] !== null ? e($cancel['payment_status_at_cancel']) : 'No payment yet' ?></dd></div>
    <div class="break"><dt>Reason</dt><dd><?= e($cancel['cancellation_reason']) ?></dd></div>
  </dl>
  <?php endif; ?>
  <?php endif; ?>

  <div class="detail-actions">
    <a class="btn btn-outline" href="<?= e(url('admin/orders/index.php')) ?>"><?= admin_icon('back') ?> Back to list</a>
  </div>
</section>
<?php admin_page_end(); ?>
