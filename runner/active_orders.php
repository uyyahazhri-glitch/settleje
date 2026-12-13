<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/runner_layout.php';
require_once __DIR__ . '/../includes/runner_active.php';
require_once __DIR__ . '/../includes/order_delivery.php';

$user     = require_role('runner');
$runnerId = (int) $user['id'];                       // always the logged-in runner

// Confirm Delivery (POST to this same page, then redirect back = a refresh never repeats it). The rules live in includes/order_delivery.php.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        flash_set('error', 'Your session has expired. Please try again.');
    } else {
        try {
            $r = od_runner_confirm_delivery(db(), $runnerId, $_POST['order_id'] ?? null);
        } catch (PDOException $ex) {
            error_log('SettleJe confirm delivery connection error: ' . $ex->getMessage());
            $r = ['type' => 'error', 'message' => 'Something went wrong and nothing was changed. Please try again.'];
        }
        flash_set($r['type'], $r['message']);
    }
    redirect('runner/active_orders.php');
}

$rows = []; $dbError = null;
try {
    $rows = ra_list(db(), $runnerId);
} catch (PDOException $ex) {
    error_log('SettleJe active orders error: ' . $ex->getMessage());
    $dbError = 'Unable to load your active orders right now. Please try again later.';
}

runner_page_start($user, 'Active Orders', 'active', 'Orders you have accepted. Chat with the customer, then press Confirm Delivery once the order has been delivered.', 0);
if ($dbError) {
    echo alert('error', $dbError);
}
?>
<?php
$working = array_values(array_filter($rows, static fn ($o) => $o['order_status'] !== 'Delivered'));
$delivered = array_values(array_filter($rows, static fn ($o) => $o['order_status'] === 'Delivered'));
$renderCard = static function (array $o, bool $isDelivered): void {
    $d = co_unpack_details($o['item_details']); $oid = (int) $o['order_id']; ?>
  <article class="panel req-card<?= $isDelivered ? ' is-delivered' : '' ?>" data-order="<?= $oid ?>">
    <header class="req-top">
      <div>
        <h2>Order #<?= $oid ?> <?= order_status_badge($o['order_status'] === 'Accepted' ? 'In Progress' : $o['order_status']) ?></h2>
        <p class="muted"><?= e(ra_time($o['order_datetime'])) ?></p>
      </div>
      <div class="req-fee"><span>Delivery fee (your earning)</span><strong><?= e(order_money($o['delivery_fee'])) ?></strong></div>
    </header>
    <dl class="req-info">
      <div><dt>Customer</dt><dd><?= e($o['customer_name']) ?></dd></div>
      <div><dt>Item</dt><dd><?= e((string) $o['item_name']) ?> × <?= (int) $o['quantity'] ?><?php if ($d['details'] !== ''): ?> <span class="muted">– <?= e($d['details']) ?></span><?php endif; ?></dd></div>
      <div><dt>Payment</dt><dd><?= order_payment_badge($o['payment_status']) ?></dd></div>
      <div><dt>Pickup</dt><dd><?= $d['pickup'] !== '' ? e($d['pickup']) : '—' ?></dd></div>
      <div><dt>Delivery</dt><dd><?= e($o['delivery_location']) ?></dd></div>
    </dl>
    <?php if ($isDelivered): ?><p class="muted fine">Delivery confirmed. Waiting for the customer to confirm receipt.</p><?php endif; ?>
    <footer class="req-actions">
      <?php if (!$isDelivered): ?>
      <form method="post" action="<?= e(url('runner/active_orders.php')) ?>" data-confirm-message="Have you successfully delivered this order to the customer?" data-confirm-lock>
        <?= csrf_field() ?>
        <input type="hidden" name="order_id" value="<?= $oid ?>">
        <button type="submit" class="btn btn-success">Confirm Delivery</button>
      </form>
      <?php endif; ?>
      <a class="btn btn-primary" href="<?= e(url('runner/chatbox.php') . '?order=' . $oid) ?>">Open Chatbox</a>
    </footer>
  </article>
<?php }; ?>
<?php if ($rows): ?>
  <?php foreach ($working as $o) { $renderCard($o, false); } ?>
  <?php if (!$working): ?>
  <section class="panel"><div class="empty-state"><p><strong>No orders waiting for delivery.</strong></p><p class="muted">Orders you accept appear here until you confirm delivery.</p></div></section>
  <?php endif; ?>
  <?php if ($delivered): ?>
  <h2 class="section-title">Delivered – waiting for the customer to confirm receipt</h2>
  <?php foreach ($delivered as $o) { $renderCard($o, true); } ?>
  <?php endif; ?>
<?php elseif (!$dbError): ?>
  <section class="panel"><div class="empty-state">
    <p><strong>No active orders at the moment.</strong></p>
    <p class="muted">Orders you accept appear here.</p>
    <a class="btn btn-outline btn-sm" href="<?= e(url('runner/incoming_requests.php')) ?>">Incoming Requests</a>
  </div></section>
<?php endif; ?>
<?php runner_page_end(); ?>
