<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/customer_layout.php';
require_once __DIR__ . '/../includes/customer_tracking.php';

$user       = require_role('customer');
$customerId = (int) $user['id'];

$oid = ct_id($_GET['order'] ?? null);
ct_handle_confirm($customerId, 'customer/order_tracking_view.php' . ($oid !== null ? '?order=' . $oid : ''));   // Confirm Received (POST) -> back to this order
$o = null; $dbError = null;
try {
    $o = $oid !== null ? ct_find(db(), $customerId, $oid) : null;      // only this customer's own order
} catch (PDOException $ex) {
    error_log('SettleJe order tracking detail error: ' . $ex->getMessage());
    $dbError = 'Unable to load this order right now. Please try again later.';
}
if ($o === null && $dbError === null) {                                // invalid id, or an order that is not theirs: reveal nothing
    flash_set('error', 'That order could not be found.');
    redirect('customer/order_tracking.php');
}

customer_page_start($user, 'Order Details', 'tracking', '', 0);
if ($dbError) {
    echo alert('error', $dbError);
    echo '<a class="btn btn-outline btn-sm" href="' . e(url('customer/order_tracking.php')) . '">Back to Order Tracking</a>';
    customer_page_end();
    exit;
}
$v = ct_view($o); $d = co_unpack_details($o['item_details']);
?>
<div class="page-head">
  <p class="crumb"><a href="<?= e(url('customer/order_tracking.php')) ?>">← Back to Order Tracking</a></p>
  <h1>Order #<?= (int) $v['id'] ?> <span data-badge><?= order_status_badge($v['status']) ?></span></h1>
  <p class="muted">Placed <?= e(ct_time($o['order_datetime'])) ?></p>
</div>

<div id="track-detail" data-api="<?= e(url('customer/order_tracking_api.php')) ?>" data-order="<?= (int) $v['id'] ?>" data-status="<?= e($v['status']) ?>" data-can-confirm="<?= $v['can_confirm'] ? '1' : '0' ?>">
  <section class="panel track-hero<?= $v['closed'] ? ' is-closed' : '' ?>">
    <p class="track-summary" data-summary><?= e($v['summary']) ?></p>
    <div data-steps><?= ct_render_steps($v['steps']) ?></div>
    <?php if ($v['can_confirm']): ?><p class="track-notice" role="status">The runner has confirmed delivery. <?= e($v['summary']) ?></p><?php endif; ?>
    <div class="track-actions">
      <?php if ($v['can_confirm']) { echo ct_confirm_form((int) $v['id'], url('customer/order_tracking_view.php') . '?order=' . (int) $v['id']); } ?>
      <a class="btn btn-primary" href="<?= e(url('customer/chatbox.php') . '?order=' . (int) $v['id']) ?>">Chat with Runner</a>
      <?php if ($o['order_status'] === 'Rejected'): ?><a class="btn btn-outline" href="<?= e(url('customer/select_runner.php')) ?>">Select another runner</a><?php endif; ?>
    </div>
  </section>

  <div class="detail-grid">
    <section class="panel">
      <h2 class="panel-title">Order Information</h2>
      <dl class="summary">
        <div><dt>Order ID</dt><dd>#<?= (int) $v['id'] ?></dd></div>
        <div><dt>Order date</dt><dd><?= e(ct_time($o['order_datetime'])) ?></dd></div>
        <div><dt>Item</dt><dd><?= e((string) $o['item_name']) ?> × <?= (int) $o['quantity'] ?></dd></div>
        <?php if ($d['details'] !== ''): ?><div><dt>Description</dt><dd><?= e($d['details']) ?></dd></div><?php endif; ?>
        <div><dt>Pickup location</dt><dd><?= $d['pickup'] !== '' ? e($d['pickup']) : '—' ?></dd></div>
        <div><dt>Delivery location</dt><dd><?= e($o['delivery_location']) ?></dd></div>
        <?php if ($d['instructions'] !== ''): ?><div><dt>Special instructions</dt><dd><?= e($d['instructions']) ?></dd></div><?php endif; ?>
      </dl>
    </section>
    <div class="detail-side">
      <section class="panel">
        <h2 class="panel-title">Runner Information</h2>
        <div class="order-runner flat">
          <span class="runner-avatar" aria-hidden="true"><?= e(admin_initials($o['runner_name'])) ?></span>
          <div><h3 class="sel-name"><?= e($o['runner_name']) ?></h3><span data-availability><?= runner_availability_badge($o['runner_availability']) ?></span></div>
        </div>
      </section>
      <section class="panel">
        <h2 class="panel-title">Payment Summary</h2>
        <dl class="summary money">
          <div><dt>Item cost</dt><dd data-item-cost><?= e($v['item_cost']) ?></dd></div>
          <div><dt>Delivery fee</dt><dd><?= e(order_money($o['delivery_fee'])) ?></dd></div>
          <div class="total"><dt>Total amount</dt><dd data-total><?= e($v['total']) ?></dd></div>
          <div data-payment-row<?= $v['payment'] === null ? ' hidden' : '' ?>><dt>Payment</dt><dd data-payment><?= e((string) $v['payment']) ?></dd></div>
        </dl>
      </section>
    </div>
  </div>
</div>
<?php customer_page_end('assets/js/tracking.js'); ?>
