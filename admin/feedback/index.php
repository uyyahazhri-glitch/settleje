<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/../../includes/admin_layout.php';
require_once __DIR__ . '/../../includes/customer_admin.php';
require_once __DIR__ . '/../../includes/admin_feedback.php';

$user = require_role('admin');
af_require_read_only();
$f = af_filters($_GET);

$rows = []; $total = 0; $pages = 1; $dbError = null; $stats = [0, null, 0];
try {
    $pdo = db();
    $stats = af_stats($pdo);
    [$rows, $total, $page, $pages] = af_list($pdo, $f);
    $f['page'] = $page;
} catch (PDOException $ex) {
    error_log('SettleJe admin feedback error: ' . $ex->getMessage());
    $dbError = 'Unable to load customer feedback right now. Please try again later.';
}
$isFiltered = $f['q'] !== '' || $f['rating'] !== '' || $f['sort'] !== 'newest';
$firstNo = ($f['page'] - 1) * AF_PER_PAGE;

admin_page_start($user, 'Feedback Management', 'feedback',
    [['Dashboard', 'admin/dashboard.php'], ['Feedback Management', null]],
    'View feedback that customers gave about their runners (view only).', false, ['assets/css/admin_feedback.css']);
if ($dbError) {
    echo alert('error', $dbError);
}
?>
<section class="stat-grid fb-stats" aria-label="Feedback summary">
  <article class="stat-card" id="fb-stat-total">
    <span class="stat-icon"><?= admin_icon('chat') ?></span>
    <div><p class="stat-label">Customer Feedback</p><p class="stat-value"><?= e((string) $stats[0]) ?></p></div>
  </article>
  <article class="stat-card stat-active" id="fb-stat-avg">
    <span class="stat-icon"><?= admin_icon('checkc') ?></span>
    <div><p class="stat-label">Average Rating</p><p class="stat-value"><?= $stats[1] === null ? '—' : e(number_format($stats[1], 1)) . '<small> / 5</small>' ?></p></div>
  </article>
  <article class="stat-card" id="fb-stat-rated">
    <span class="stat-icon"><?= admin_icon('orders') ?></span>
    <div><p class="stat-label">With a Rating</p><p class="stat-value"><?= e((string) $stats[2]) ?></p></div>
  </article>
</section>

<section class="panel">
  <form method="get" action="<?= e(url('admin/feedback/index.php')) ?>" class="filter-bar fb-filter" data-filter-form>
    <div class="search-box">
      <?= admin_icon('search') ?>
      <input type="search" name="q" value="<?= e($f['q']) ?>" maxlength="100"
             placeholder="Search order ID, customer or runner name" title="Search by order ID, customer name or runner name" aria-label="Search feedback">
    </div>
    <label class="filter-field"><span>Rating</span>
      <select name="rating" data-autosubmit>
        <option value="">All ratings</option>
        <?php for ($i = 5; $i >= 1; $i--): ?>
          <option value="<?= $i ?>" <?= $f['rating'] === (string) $i ? 'selected' : '' ?>><?= $i ?> star<?= $i === 1 ? '' : 's' ?></option>
        <?php endfor; ?>
        <option value="none" <?= $f['rating'] === 'none' ? 'selected' : '' ?>>Not rated</option>
      </select>
    </label>
    <label class="filter-field"><span>Sort by date</span>
      <select name="sort" data-autosubmit>
        <?php foreach (AF_SORTS as $k => $label): ?>
          <option value="<?= e($k) ?>" <?= $f['sort'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <div class="filter-actions">
      <button type="submit" class="btn btn-primary btn-sm">Search</button>
      <a class="btn btn-outline btn-sm" href="<?= e(url('admin/feedback/index.php')) ?>">Reset Filters</a>
    </div>
  </form>

  <div class="table-meta"><p>
    <?php if ($total === 0): ?>
      No feedback<?= $isFiltered ? ' matches the current search or filters' : '' ?>.
    <?php else: ?>
      Showing <strong><?= e((string) ($firstNo + 1)) ?>–<?= e((string) ($firstNo + count($rows))) ?></strong> of
      <strong><?= e((string) $total) ?></strong> feedback record<?= $total === 1 ? '' : 's' ?><?= $isFiltered ? ' (filtered)' : '' ?>
    <?php endif; ?>
  </p></div>

  <?php if ($rows): ?>
  <div class="table-wrap">
    <table class="data-table" id="feedback-table">
      <thead>
        <tr><th>Feedback ID</th><th>Order ID</th><th>Customer</th><th>Runner</th><th>Rating</th><th>Comment</th><th>Submitted</th><th>Action</th></tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $row): $id = (int) $row['feedback_id']; ?>
        <tr data-feedback="<?= $id ?>">
          <td data-label="Feedback ID"><?= e(af_code($id)) ?></td>
          <td data-label="Order ID">#<?= e((string) (int) $row['order_id']) ?></td>
          <td data-label="Customer" class="cell-name"><?= e($row['customer_name']) ?></td>
          <td data-label="Runner"><?= e($row['runner_name']) ?></td>
          <td data-label="Rating" class="fb-rating"><?= af_stars($row['rating'] !== null ? (int) $row['rating'] : null) ?></td>
          <td data-label="Comment" class="fb-comment"><?= e(mb_strlen($row['comments']) > 90 ? mb_substr($row['comments'], 0, 90) . '…' : $row['comments']) ?></td>
          <td data-label="Submitted"><?= e(af_when($row['created_at'])) ?></td>
          <td data-label="Action" class="cell-actions">
            <a class="btn-icon" href="<?= e(url('admin/feedback/view.php?id=' . $id)) ?>" title="View details"><?= admin_icon('eye') ?><span>View</span></a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <nav class="pagination" aria-label="Feedback pages">
    <?php if ($f['page'] > 1): ?>
      <a class="btn btn-outline btn-sm" href="<?= e(url('admin/feedback/index.php') . af_query($f, ['page' => $f['page'] - 1])) ?>"><?= admin_icon('back') ?> Previous</a>
    <?php else: ?>
      <span class="btn btn-outline btn-sm is-disabled" aria-disabled="true"><?= admin_icon('back') ?> Previous</span>
    <?php endif; ?>
    <span class="page-info">Page <?= e((string) $f['page']) ?> of <?= e((string) $pages) ?></span>
    <?php if ($f['page'] < $pages): ?>
      <a class="btn btn-outline btn-sm" href="<?= e(url('admin/feedback/index.php') . af_query($f, ['page' => $f['page'] + 1])) ?>">Next <?= admin_icon('next') ?></a>
    <?php else: ?>
      <span class="btn btn-outline btn-sm is-disabled" aria-disabled="true">Next <?= admin_icon('next') ?></span>
    <?php endif; ?>
  </nav>
  <?php elseif (!$dbError): ?>
  <div class="empty-state" id="feedback-empty">
    <p><?= $isFiltered ? 'No feedback matches your search or filters.' : 'No customer feedback available yet.' ?></p>
    <?php if ($isFiltered): ?><a class="btn btn-outline btn-sm" href="<?= e(url('admin/feedback/index.php')) ?>">Reset Filters</a><?php endif; ?>
  </div>
  <?php endif; ?>
</section>
<?php admin_page_end(); ?>
