<?php
declare(strict_types=1);

/** Customer > Order History: a table of ALL of the logged-in customer's orders, newest first. Read-only. */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/customer_layout.php';
require_once __DIR__ . '/../includes/customer_history.php';

$user       = require_role('customer');
$customerId = (int) $user['id'];                       // always the logged-in customer; nothing from the URL selects whose orders to show
$pageNo     = ct_id($_GET['page'] ?? null) ?? 1;

$rows = []; $total = 0; $pages = 1; $dbError = null;
try {
    [$rows, $total, $pageNo, $pages] = ch_list(db(), $customerId, $pageNo);
} catch (PDOException $ex) {
    error_log('SettleJe order history error: ' . $ex->getMessage());
    $dbError = 'Unable to load your order history right now. Please try again later.';
}
$pageUrl = static fn (int $p): string => url('customer/order_history.php') . ($p > 1 ? '?page=' . $p : '');

customer_page_start($user, 'Order History', 'history', 'Your previous and current orders, newest first.', 0);
if ($dbError) {
    echo alert('error', $dbError);
}
if (!$dbError && !$rows): ?>
  <section class="panel"><div class="empty-state"><p><strong>No orders found yet.</strong></p>
    <a class="btn btn-primary btn-sm" href="<?= e(url('customer/select_runner.php')) ?>">Select Runner</a></div></section>
<?php elseif ($rows): ?>
  <div class="hist-wrap" role="region" aria-label="Order history table" tabindex="0">
    <table class="hist-table" id="history-table">
      <thead>
        <tr><th>Order ID</th><th>Date / Time</th><th>Runner</th><th>Errand Details</th><th>Items / Fee</th><th>Total</th><th>Order Status</th><th>Payment</th><th>Details</th></tr>
      </thead>
      <tbody>
<?php foreach ($rows as $o): [$errand, $errandMore] = ch_errand($o); ?>
        <tr data-order="<?= (int) $o['order_id'] ?>">
          <td data-label="Order ID" class="hist-id">#<?= (int) $o['order_id'] ?></td>
          <td data-label="Date / Time" class="hist-nowrap"><?= e(ch_when($o['order_datetime'])) ?></td>
          <td data-label="Runner"><?= e($o['runner_name']) ?> <span class="hist-sub">(<?= e(ch_runner_code($o['runner_id'])) ?>)</span></td>
          <td data-label="Errand Details"><span class="hist-errand"><?= e($errand) ?></span><?php if ($errandMore !== ''): ?><span class="hist-sub hist-block"><?= e($errandMore) ?></span><?php endif; ?></td>
          <td data-label="Items / Fee" class="hist-nowrap"><?= e(order_money($o['item_cost'])) ?> + <?= e(order_money($o['delivery_fee'])) ?></td>
          <td data-label="Total" class="hist-total"><?= e(order_money($o['total_amount'])) ?></td>
          <td data-label="Order Status"><?= ch_status_badge($o['order_status']) ?></td>
          <td data-label="Payment"><?= ch_payment_label($o) ?></td>
          <td data-label="Details"><a class="hist-view" href="<?= e(url('customer/order_history_view.php') . '?order=' . (int) $o['order_id']) ?>">View</a></td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
  <nav class="pagination" aria-label="Order history pages">
    <?php if ($pageNo > 1): ?><a class="btn btn-outline btn-sm" href="<?= e($pageUrl($pageNo - 1)) ?>">← Previous</a><?php else: ?><span class="btn btn-outline btn-sm is-disabled" aria-disabled="true">← Previous</span><?php endif; ?>
    <span class="page-info">Page <?= e((string) $pageNo) ?> of <?= e((string) $pages) ?></span>
    <?php if ($pageNo < $pages): ?><a class="btn btn-outline btn-sm" href="<?= e($pageUrl($pageNo + 1)) ?>">Next →</a><?php else: ?><span class="btn btn-outline btn-sm is-disabled" aria-disabled="true">Next →</span><?php endif; ?>
  </nav>
  <?php endif; ?>
<?php endif;
customer_page_end();
