<?php
declare(strict_types=1);

/**
 * Runner > Income Reports. Read-only. The runner is always the logged-in runner (session); a runner id in the URL or a form
 * is ignored. All rules (Completed orders only, delivery_fee only, completion-time filters) live in includes/runner_income.php.
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/runner_layout.php';
require_once __DIR__ . '/../includes/runner_income.php';

$user     = require_role('runner');
$runnerId = (int) $user['id'];

$f      = ri_filter($_GET);
$pageNo = is_string($_GET['page'] ?? null) && ctype_digit($_GET['page']) && strlen($_GET['page']) <= 6 ? max(1, (int) $_GET['page']) : 1;

$summary = null; $rows = []; $total = 0; $pages = 1; $dbError = null;
if ($f['error'] === '' && !$f['pending']) {
    try {
        $pdo = db();
        $summary = ri_summary($pdo, $runnerId, $f['start'], $f['end']);
        [$rows, $total, $pageNo, $pages] = ri_history($pdo, $runnerId, $f['start'], $f['end'], $pageNo);
    } catch (PDOException $ex) {
        error_log('SettleJe income reports error: ' . $ex->getMessage());
        $dbError = 'Unable to load your income right now. Please try again later.';
    }
}

/** Link that keeps the filter and changes the page. */
$link = static function (array $over = []) use ($f): string {
    $q = ['period' => $f['period']];
    if ($f['period'] === 'custom') { $q['from'] = $f['from']; $q['to'] = $f['to']; }
    $q = array_merge($q, $over);
    if ($q['period'] !== 'custom') { unset($q['from'], $q['to']); }
    if ($q['period'] === 'all') { unset($q['period']); }
    if (isset($q['page']) && (int) $q['page'] <= 1) { unset($q['page']); }
    return url('runner/income_reports.php') . ($q ? '?' . http_build_query($q) : '');
};

runner_page_start($user, 'Income Reports', 'income', 'Your delivery earnings from completed orders.', 0);
if ($dbError) { echo alert('error', $dbError); }
?>
<nav class="income-filters" aria-label="Date filter">
  <?php foreach (['all', 'today', 'week', 'month'] as $key): ?>
    <a class="income-pill<?= $f['period'] === $key ? ' is-active' : '' ?>" href="<?= e($link(['period' => $key, 'page' => 1])) ?>"<?= $f['period'] === $key ? ' aria-current="page"' : '' ?>><?= e(RI_PERIODS[$key]) ?></a>
  <?php endforeach; ?>
  <a class="income-pill<?= $f['period'] === 'custom' ? ' is-active' : '' ?>" href="<?= e(url('runner/income_reports.php') . '?period=custom') ?>"<?= $f['period'] === 'custom' ? ' aria-current="page"' : '' ?>><?= e(RI_PERIODS['custom']) ?></a>
</nav>

<?php if ($f['period'] === 'custom'): ?>
<form method="get" action="<?= e(url('runner/income_reports.php')) ?>" class="panel income-custom" id="custom-range">
  <input type="hidden" name="period" value="custom">
  <label>Start date <input type="date" name="from" value="<?= e($f['from']) ?>" min="2000-01-01" max="2100-12-31" required></label>
  <label>End date <input type="date" name="to" value="<?= e($f['to']) ?>" min="2000-01-01" max="2100-12-31" required></label>
  <button type="submit" class="btn btn-primary">Apply</button>
</form>
<?php endif; ?>

<?php if ($f['error'] !== ''): ?>
  <?= alert('error', $f['error']) ?>
<?php elseif ($f['pending']): ?>
  <p class="muted">Choose a start date and an end date, then press Apply.</p>
<?php elseif ($summary !== null): ?>
<p class="income-period muted">Showing: <strong><?= e($f['label']) ?></strong></p>
<section class="stat-grid income-stats" aria-label="Income summary">
  <article class="stat-card stat-active">
    <span class="stat-icon"><?= runner_icon('wallet') ?></span>
    <div><p class="stat-label"><?= $f['period'] === 'all' ? 'All-Time Earnings' : 'Total Earnings' ?></p><p class="stat-value" data-total><?= e($summary['total']) ?></p></div>
  </article>
  <article class="stat-card stat-active">
    <span class="stat-icon"><?= runner_icon('check') ?></span>
    <div><p class="stat-label">Completed Deliveries</p><p class="stat-value" data-count><?= e((string) $summary['count']) ?> <small><?= $summary['count'] === 1 ? 'delivery' : 'deliveries' ?></small></p></div>
  </article>
  <article class="stat-card">
    <span class="stat-icon"><?= runner_icon('chart') ?></span>
    <div><p class="stat-label">Average per Delivery</p><p class="stat-value" data-average><?= e($summary['average']) ?></p></div>
  </article>
</section>
<p class="muted fine">Gross delivery earnings only: the sum of the delivery fees of your Completed orders. The subscription fee is not deducted.</p>

<section class="panel">
  <h2 class="panel-title">Income History</h2>
  <?php if ($rows): ?>
  <div class="table-wrap">
    <table class="data-table data-table-compact income-table">
      <thead><tr><th>Order ID</th><th>Completed Date</th><th class="num">Delivery Fee</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): $t = strtotime((string) $r['done_at']); ?>
        <tr>
          <td data-label="Order ID">#<?= (int) $r['order_id'] ?></td>
          <td data-label="Completed Date" title="<?= e($t ? date('d M Y, g:i A', $t) : '') ?>"><?= e($t ? date('d/m/Y', $t) : '—') ?></td>
          <td class="num" data-label="Delivery Fee"><?= e(order_money($r['delivery_fee'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
  <nav class="pagination" aria-label="Income pages">
    <?php if ($pageNo > 1): ?><a class="btn btn-outline btn-sm" href="<?= e($link(['page' => $pageNo - 1])) ?>">← Previous</a><?php else: ?><span class="btn btn-outline btn-sm is-disabled" aria-disabled="true">← Previous</span><?php endif; ?>
    <span class="page-info">Page <?= e((string) $pageNo) ?> of <?= e((string) $pages) ?> (<?= e((string) $total) ?> records)</span>
    <?php if ($pageNo < $pages): ?><a class="btn btn-outline btn-sm" href="<?= e($link(['page' => $pageNo + 1])) ?>">Next →</a><?php else: ?><span class="btn btn-outline btn-sm is-disabled" aria-disabled="true">Next →</span><?php endif; ?>
  </nav>
  <?php endif; ?>
  <?php else: ?>
  <div class="empty-state"><p><strong>No income records found for the selected period.</strong></p></div>
  <?php endif; ?>
</section>
<?php endif; ?>
<?php runner_page_end(); ?>
