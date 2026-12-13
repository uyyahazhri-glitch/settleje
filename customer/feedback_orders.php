<?php
declare(strict_types=1);

/**
 * Customer > Feedback (sidebar). A read-only list of the logged-in customer's COMPLETED orders; each row opens the existing
 * order feedback page (customer/feedback.php?order=ID): "Give feedback" when none was sent, "View my feedback" when it was.
 * Nothing is created here; feedback is optional.
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/customer_layout.php';
require_once __DIR__ . '/../includes/customer_feedback.php';

$user       = require_role('customer');
$customerId = (int) $user['id'];
$pageNo     = ct_id($_GET['page'] ?? null) ?? 1;

$rows = []; $total = 0; $pages = 1; $dbError = null;
try {
    [$rows, $total, $pageNo, $pages] = cf_list(db(), $customerId, $pageNo);
} catch (PDOException $ex) {
    error_log('SettleJe feedback list error (is add_feedback_order.sql applied?): ' . $ex->getMessage());
    $dbError = 'Unable to load your completed orders right now. Please try again later.';
}
$pageUrl = static fn (int $p): string => url('customer/feedback_orders.php') . ($p > 1 ? '?page=' . $p : '');

customer_page_start($user, 'Feedback', 'feedback', 'Tell us how your completed orders went. Feedback is always optional.', 0);
if ($dbError) {
    echo alert('error', $dbError);
}
if (!$dbError && !$rows): ?>
  <section class="panel"><div class="empty-state"><p><strong>No completed orders yet.</strong></p>
    <p class="muted">You can give feedback once an order is completed.</p>
    <a class="btn btn-primary btn-sm" href="<?= e(url('customer/order_tracking.php')) ?>">Go to Order Tracking</a></div></section>
<?php elseif ($rows): ?>
  <div class="hist-wrap" role="region" aria-label="Completed orders for feedback" tabindex="0">
    <table class="hist-table fb-table" id="feedback-table">
      <thead><tr><th>Order ID</th><th>Completed</th><th>Runner</th><th>Errand</th><th>Your Feedback</th><th>Action</th></tr></thead>
      <tbody>
<?php foreach ($rows as $o): $given = $o['feedback_id'] !== null; ?>
        <tr data-order="<?= (int) $o['order_id'] ?>">
          <td data-label="Order ID" class="hist-id">#<?= (int) $o['order_id'] ?></td>
          <td data-label="Completed" class="hist-nowrap"><?= e(ch_when($o['completed_at'] ?: $o['order_datetime'])) ?></td>
          <td data-label="Runner"><?= e($o['runner_name']) ?> <span class="hist-sub">(<?= e(ch_runner_code($o['runner_id'])) ?>)</span></td>
          <td data-label="Errand"><span class="hist-errand"><?= e((string) $o['item_name']) ?></span><?php if ((int) $o['item_count'] > 1): ?><span class="hist-sub hist-block">+<?= (int) $o['item_count'] - 1 ?> more</span><?php endif; ?></td>
          <td data-label="Your Feedback"><?php if ($given): ?><span class="pay-label pay-paid" data-f="given">SENT<?= $o['rating'] !== null ? ' · ' . (int) $o['rating'] . '/5' : '' ?></span><?php else: ?><span class="pay-label pay-none" data-f="given">NOT YET</span><?php endif; ?></td>
          <td data-label="Action"><a class="hist-view" href="<?= e(url('customer/feedback.php') . '?order=' . (int) $o['order_id']) ?>"><?= $given ? 'View my feedback' : 'Give feedback' ?></a></td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
  <nav class="pagination" aria-label="Feedback pages">
    <?php if ($pageNo > 1): ?><a class="btn btn-outline btn-sm" href="<?= e($pageUrl($pageNo - 1)) ?>">← Previous</a><?php else: ?><span class="btn btn-outline btn-sm is-disabled" aria-disabled="true">← Previous</span><?php endif; ?>
    <span class="page-info">Page <?= e((string) $pageNo) ?> of <?= e((string) $pages) ?></span>
    <?php if ($pageNo < $pages): ?><a class="btn btn-outline btn-sm" href="<?= e($pageUrl($pageNo + 1)) ?>">Next →</a><?php else: ?><span class="btn btn-outline btn-sm is-disabled" aria-disabled="true">Next →</span><?php endif; ?>
  </nav>
  <?php endif; ?>
<?php endif;
customer_page_end();
