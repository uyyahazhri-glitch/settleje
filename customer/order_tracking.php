<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/customer_layout.php';
require_once __DIR__ . '/../includes/customer_tracking.php';

$user       = require_role('customer');
$customerId = (int) $user['id'];                       // always the logged-in customer
$view       = ct_view_name($_GET['view'] ?? null);
$pageNo     = ct_id($_GET['page'] ?? null) ?? 1;
$selfPath   = 'customer/order_tracking.php?' . http_build_query(array_filter(['view' => $view === 'all' ? null : $view, 'page' => $pageNo > 1 ? $pageNo : null]));
$selfUrl    = url($selfPath);                           // full URL for form actions; redirect() wants the PATH ($selfPath) and adds the base itself
ct_handle_confirm($customerId, $selfPath);      // Confirm Received (POST) -> back to this same list

$rows = []; $total = 0; $pages = 1; $counts = array_fill_keys(array_keys(CT_VIEWS), 0); $dbError = null;
try {
    $pdo = db();
    [$rows, $total, $pageNo, $pages] = ct_list($pdo, $customerId, $view, $pageNo);
    $counts = ct_counts($pdo, $customerId);
} catch (PDOException $ex) {
    error_log('SettleJe order tracking error: ' . $ex->getMessage());
    $dbError = 'Unable to load your orders right now. Please try again later.';
}
$listUrl = static fn (string $v, int $p = 1): string => url('customer/order_tracking.php') . '?' . http_build_query(array_filter(['view' => $v === 'all' ? null : $v, 'page' => $p > 1 ? $p : null]));

customer_page_start($user, 'Order Tracking', 'tracking', '', 0);
?>
<div class="page-head">
  <h1>Order Tracking</h1>
  <p class="muted">Track your orders and stay updated on their delivery progress.</p>
</div>
<?php if ($dbError) { echo alert('error', $dbError); } ?>

<nav class="track-tabs" aria-label="Order filters">
  <?php foreach (CT_VIEWS as $key => [$label]): ?>
  <?php if ($key === 'closed' && $counts['closed'] === 0 && $view !== 'closed') { continue; } ?>
  <a class="track-tab<?= $view === $key ? ' is-active' : '' ?>" data-view="<?= e($key) ?>" href="<?= e($listUrl($key)) ?>"<?= $view === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?> <span data-count><?= e((string) $counts[$key]) ?></span></a>
  <?php endforeach; ?>
</nav>

<div id="track-list" data-api="<?= e(url('customer/order_tracking_api.php')) ?>" data-view="<?= e($view) ?>" data-page="<?= e((string) $pageNo) ?>">
<?php if ($rows): ?>
  <?php foreach ($rows as $o): $v = ct_view($o); $d = co_unpack_details($o['item_details']); ?>
  <article class="panel track-card" data-order="<?= (int) $v['id'] ?>" data-status="<?= e($v['status']) ?>" data-can-confirm="<?= $v['can_confirm'] ? '1' : '0' ?>">
    <header class="tc-top">
      <div>
        <h2>Order #<?= (int) $v['id'] ?></h2>
        <p class="muted"><?= e(ct_time($o['order_datetime'])) ?></p>
      </div>
      <span data-badge><?= order_status_badge($v['status']) ?></span>
    </header>
    <dl class="tc-info">
      <div><dt>Item</dt><dd><?= e((string) $o['item_name']) ?> × <?= (int) $o['quantity'] ?></dd></div>
      <div><dt>Runner</dt><dd><?= e($o['runner_name']) ?></dd></div>
      <div><dt>Pickup</dt><dd><?= $d['pickup'] !== '' ? e($d['pickup']) : '—' ?></dd></div>
      <div><dt>Delivery</dt><dd><?= e($o['delivery_location']) ?></dd></div>
    </dl>
    <div data-steps><?= ct_render_steps($v['steps'], true) ?></div>
    <?php if ($v['can_confirm']): ?><p class="track-notice" role="status"><?= e($v['summary']) ?></p><?php endif; ?>
    <footer class="tc-bottom">
      <p class="tc-total"><span>Total</span> <strong data-total><?= e($v['total']) ?></strong></p>
      <div class="tc-actions">
        <?php if ($v['can_confirm']) { echo ct_confirm_form((int) $v['id'], $selfUrl); } ?>
        <a class="btn btn-primary btn-sm" href="<?= e(url('customer/order_tracking_view.php') . '?order=' . (int) $v['id']) ?>">View Details</a>
        <a class="btn btn-outline btn-sm" href="<?= e(url('customer/chatbox.php') . '?order=' . (int) $v['id']) ?>">Chat with Runner</a>
      </div>
    </footer>
  </article>
  <?php endforeach; ?>
  <?php if ($pages > 1): ?>
  <nav class="pagination" aria-label="Order pages">
    <?php if ($pageNo > 1): ?><a class="btn btn-outline btn-sm" href="<?= e($listUrl($view, $pageNo - 1)) ?>">← Previous</a><?php else: ?><span class="btn btn-outline btn-sm is-disabled" aria-disabled="true">← Previous</span><?php endif; ?>
    <span class="page-info">Page <?= e((string) $pageNo) ?> of <?= e((string) $pages) ?></span>
    <?php if ($pageNo < $pages): ?><a class="btn btn-outline btn-sm" href="<?= e($listUrl($view, $pageNo + 1)) ?>">Next →</a><?php else: ?><span class="btn btn-outline btn-sm is-disabled" aria-disabled="true">Next →</span><?php endif; ?>
  </nav>
  <?php endif; ?>
<?php elseif (!$dbError): ?>
  <section class="panel">
    <div class="empty-state">
      <?php if ($counts['all'] === 0): ?>
        <p><strong>You have no orders yet.</strong></p>
        <p class="muted">Select a runner and create an order to start tracking it here.</p>
        <a class="btn btn-primary btn-sm" href="<?= e(url('customer/select_runner.php')) ?>">Select Runner</a>
      <?php else: ?>
        <p><strong>No orders in this view.</strong></p>
        <a class="btn btn-outline btn-sm" href="<?= e($listUrl('all')) ?>">Show all orders</a>
      <?php endif; ?>
    </div>
  </section>
<?php endif; ?>
</div>
<?php customer_page_end('assets/js/tracking.js'); ?>
