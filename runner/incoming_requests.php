<?php
declare(strict_types=1);

/**
 * Runner > Incoming Requests. ONE page: it lists the orders waiting for this runner AND handles Accept / Reject
 * (POST to this same file, then redirect back = no repeat on refresh). All rules live in includes/runner_requests.php.
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/runner_layout.php';
require_once __DIR__ . '/../includes/runner_requests.php';

$user     = require_role('runner');
$runnerId = (int) $user['id'];                       // always the logged-in runner; a runner id sent by the browser is ignored

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        flash_set('error', 'Your session has expired. Please try again.');
    } else {
        try {
            $result = rr_respond(db(), $runnerId, $_POST['order_id'] ?? null, $_POST['decision'] ?? null);
        } catch (PDOException $ex) {
            error_log('SettleJe incoming request connection error: ' . $ex->getMessage());
            $result = ['type' => 'error', 'message' => 'Something went wrong and nothing was changed. Please try again.'];
        }
        flash_set($result['type'], $result['message']);
    }
    redirect('runner/incoming_requests.php');
}

$rows = []; $state = null; $eligible = false; $total = 0; $dbError = null;
try {
    $pdo   = db();
    $state = rr_runner_state($pdo, $runnerId);
    $eligible = rs_eligibility($pdo, $runnerId)['ok'];
    $rows  = rr_list($pdo, $runnerId);
    $total = rr_count($pdo, $runnerId);
} catch (PDOException $ex) {
    error_log('SettleJe incoming requests error: ' . $ex->getMessage());
    $dbError = 'Unable to load your requests right now. Please try again later.';
}
$canAccept = $state !== null && $eligible && $state['availability'] === 'Online';

runner_page_start($user, 'Incoming Requests', 'requests', 'Review and respond to new delivery requests.', 0);
if ($dbError) {
    echo alert('error', $dbError);
}
if (!$dbError && !$eligible && $state !== null) {
    echo '<div class="alert alert-error" role="alert">' . e(RS_ALREADY_MSG) . ' <a href="' . e(url('runner/subscription.php')) . '">Go to Subscription</a></div>';
} elseif (!$dbError && !$canAccept && $rows) {
    echo '<div class="alert alert-info" role="status">You are not Online, so you cannot accept new requests. '
        . 'Switch to Online on your <a href="' . e(url('runner/dashboard.php')) . '#availability">Dashboard</a> to accept.</div>';
}
?>
<?php if ($rows): ?>
  <?php foreach ($rows as $o): $d = co_unpack_details($o['item_details']); $oid = (int) $o['order_id']; ?>
  <article class="panel req-card" data-order="<?= $oid ?>">
    <header class="req-top">
      <div>
        <h2>Order #<?= $oid ?></h2>
        <p class="muted"><?= e(rr_time($o['order_datetime'])) ?></p>
      </div>
      <div class="req-fee"><span>Delivery fee (your earning)</span><strong><?= e(order_money($o['delivery_fee'])) ?></strong></div>
    </header>
    <dl class="req-info">
      <div><dt>Customer</dt><dd><?= e($o['customer_name']) ?></dd></div>
      <div><dt>Contact</dt><dd><?= $o['customer_phone'] !== '' && $o['customer_phone'] !== null ? e($o['customer_phone']) : '—' ?></dd></div>
      <div><dt>Item</dt><dd><?= e((string) $o['item_name']) ?> × <?= (int) $o['quantity'] ?></dd></div>
      <div><dt>Pickup</dt><dd><?= $d['pickup'] !== '' ? e($d['pickup']) : '—' ?></dd></div>
      <div><dt>Delivery</dt><dd><?= e($o['delivery_location']) ?> <span class="muted">(<?= e($o['delivery_category']) ?>)</span></dd></div>
      <?php if ($d['details'] !== ''): ?><div><dt>Description</dt><dd><?= e($d['details']) ?></dd></div><?php endif; ?>
      <?php if ($d['instructions'] !== ''): ?><div class="req-wide"><dt>Special instructions</dt><dd><?= e($d['instructions']) ?></dd></div><?php endif; ?>
    </dl>
    <footer class="req-actions">
      <form method="post" action="<?= e(url('runner/incoming_requests.php')) ?>" class="req-form"
            data-confirm-message="Accept order #<?= $oid ?>? It will be assigned to you and moved to your Active Deliveries.">
        <?= csrf_field() ?>
        <input type="hidden" name="order_id" value="<?= $oid ?>">
        <input type="hidden" name="decision" value="accept">
        <button type="submit" class="btn btn-success"<?= $canAccept ? '' : ' disabled title="' . ($eligible ? 'Go Online on your Dashboard to accept orders' : 'Your subscription is not active') . '"' ?>>Accept</button>
      </form>
      <form method="post" action="<?= e(url('runner/incoming_requests.php')) ?>" class="req-form"
            data-confirm-message="Reject order #<?= $oid ?>? The customer's order will not be cancelled, but you will no longer see this request.">
        <?= csrf_field() ?>
        <input type="hidden" name="order_id" value="<?= $oid ?>">
        <input type="hidden" name="decision" value="reject">
        <button type="submit" class="btn btn-outline btn-reject">Reject</button>
      </form>
    </footer>
  </article>
  <?php endforeach; ?>
  <?php if ($total > count($rows)): ?><p class="muted">Showing the oldest <?= e((string) count($rows)) ?> of <?= e((string) $total) ?> requests. Respond to these to see the rest.</p><?php endif; ?>
<?php elseif (!$dbError): ?>
  <section class="panel"><div class="empty-state"><p><strong>No incoming requests at the moment.</strong></p></div></section>
<?php endif; ?>
<?php runner_page_end('assets/js/requests.js'); ?>
