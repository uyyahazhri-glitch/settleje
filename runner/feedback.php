<?php
declare(strict_types=1);

/**
 * Runner > Feedback (sidebar). READ ONLY list of the feedback customers gave for THIS runner's orders (existing `feedback`
 * table, joined through orders.runner_id = the logged-in runner). No form, no POST action: nothing here can change feedback.
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/runner_layout.php';
require_once __DIR__ . '/../includes/runner_feedback.php';

$user     = require_role('runner');
$runnerId = (int) $user['id'];
$pageNo   = rf_id($_GET['page'] ?? null) ?? 1;

$rows = []; $total = 0; $pages = 1; $dbError = null;
try {
    [$rows, $total, $pageNo, $pages] = rf_list(db(), $runnerId, $pageNo);
} catch (PDOException $ex) {
    error_log('SettleJe runner feedback error: ' . $ex->getMessage());
    $dbError = 'Unable to load your feedback right now. Please try again later.';
}
$pageUrl = static fn (int $p): string => url('runner/feedback.php') . ($p > 1 ? '?page=' . $p : '');

runner_page_start($user, 'Feedback', 'feedback', 'Feedback customers gave for your orders. View only.', 0);
if ($dbError) { echo alert('error', $dbError); }
?>
<section class="panel">
  <h2 class="panel-title">Customer Feedback<?= !$dbError && $total ? ' <small class="muted">(' . e((string) $total) . ')</small>' : '' ?></h2>
<?php if (!$dbError && !$rows): ?>
  <div class="empty-state"><p><strong>No customer feedback available yet.</strong></p></div>
<?php elseif ($rows): ?>
  <div class="table-wrap">
    <table class="data-table data-table-compact fb-runner-table" id="runner-feedback-table">
      <thead><tr><th>Feedback ID</th><th>Order ID</th><th>Customer</th><th>Date</th><th>Rating</th><th>Feedback</th><th>Action</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $f): $id = (int) $f['feedback_id']; ?>
        <tr data-feedback="<?= $id ?>">
          <td data-label="Feedback ID"><?= e(rf_code($id)) ?></td>
          <td data-label="Order ID">#<?= (int) $f['order_id'] ?></td>
          <td data-label="Customer"><?= e($f['customer_name']) ?></td>
          <td data-label="Date"><?= e(rf_when($f['created_at'])) ?></td>
          <td data-label="Rating" class="fb-stars"><?= e(rf_rating($f['rating'] !== null ? (int) $f['rating'] : null)) ?></td>
          <td data-label="Feedback" class="fb-comment"><?= e(mb_strlen($f['comments']) > 90 ? mb_substr($f['comments'], 0, 90) . '…' : $f['comments']) ?></td>
          <td data-label="Action"><a class="btn btn-outline btn-sm" href="<?= e(url('runner/feedback_view.php') . '?feedback=' . $id) ?>">View</a></td>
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
<?php endif; ?>
</section>
<?php runner_page_end();
