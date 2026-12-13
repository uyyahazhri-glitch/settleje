<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/../../includes/admin_layout.php';
require_once __DIR__ . '/../../includes/customer_admin.php';      // customer_format_date()
require_once __DIR__ . '/../../includes/system_report.php';

$user    = require_role('admin');
$filters = sr_admin_filters($_GET);

$stats   = ['total' => 0, 'submitted' => 0, 'review' => 0, 'resolved' => 0];
$rows    = [];
$news    = [];
$total   = 0;
$pages   = 1;
$dbError = null;

try {
    $pdo   = db();
    $stats = sr_admin_stats($pdo);
    $news  = sr_admin_notices($pdo);
    [$rows, $total, $page, $pages] = sr_admin_page($pdo, $filters);
    $filters['page'] = $page;
} catch (PDOException $ex) {
    error_log('SettleJe system report list error: ' . $ex->getMessage());
    $dbError = 'Unable to load system reports right now. Please make sure add_system_reports.sql has been run, then try again.';
}

$isFiltered = $filters['q'] !== '' || $filters['filter'] !== 'all';
$firstNo    = ($filters['page'] - 1) * SR_PER_PAGE;
$showFrom   = $total === 0 ? 0 : $firstNo + 1;
$showTo     = $firstNo + count($rows);

admin_page_start($user, 'System Report Management', 'system-reports',
    [['Dashboard', 'admin/dashboard.php'], ['System Report Management', null]],
    'Review the problems reported by customers and runners, and respond to them.');

if ($dbError) {
    echo alert('error', $dbError);
}
?>
<section class="stat-grid" aria-label="System report statistics">
  <article class="stat-card">
    <span class="stat-icon"><?= admin_icon('report') ?></span>
    <div><p class="stat-label">Total Reports</p><p class="stat-value"><?= e((string) $stats['total']) ?></p></div>
  </article>
  <article class="stat-card stat-new">
    <span class="stat-icon"><?= admin_icon('calplus') ?></span>
    <div><p class="stat-label">Submitted</p><p class="stat-value"><?= e((string) $stats['submitted']) ?></p></div>
  </article>
  <article class="stat-card stat-info">
    <span class="stat-icon"><?= admin_icon('search') ?></span>
    <div><p class="stat-label">Under Review</p><p class="stat-value"><?= e((string) $stats['review']) ?></p></div>
  </article>
  <article class="stat-card stat-active">
    <span class="stat-icon"><?= admin_icon('checkc') ?></span>
    <div><p class="stat-label">Resolved</p><p class="stat-value"><?= e((string) $stats['resolved']) ?></p></div>
  </article>
</section>

<section class="panel" id="new-reports" aria-label="New report notifications">
  <h2 class="panel-title">New Report Notifications</h2>
  <?php if ($news): ?>
    <p class="muted"><?= e((string) count($news)) ?> new report<?= count($news) === 1 ? '' : 's' ?> waiting to be opened.</p>
    <ul class="sr-new-list">
      <?php foreach ($news as $n): ?>
        <li><a href="<?= e(url($n['href'])) ?>" data-report="<?= (int) $n['report_id'] ?>"><?= admin_icon('bell') ?><span><?= e($n['text']) ?></span><em class="notice-new">New</em></a></li>
      <?php endforeach; ?>
    </ul>
  <?php else: ?>
    <p class="muted">No new reports. Every submitted report has been opened.</p>
  <?php endif; ?>
</section>

<section class="panel">
  <nav class="sr-filter-tabs" aria-label="Report filters">
    <?php foreach (SR_FILTERS as $key => $label): ?>
      <a href="<?= e(sr_admin_list_url($filters, ['filter' => $key, 'page' => 1])) ?>" class="<?= $filters['filter'] === $key ? 'is-active' : '' ?>"
         <?= $filters['filter'] === $key ? 'aria-current="true"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <form method="get" action="<?= e(url('admin/system-reports/index.php')) ?>" class="filter-bar">
    <?php if ($filters['filter'] !== 'all'): ?><input type="hidden" name="filter" value="<?= e($filters['filter']) ?>"><?php endif; ?>
    <div class="search-box">
      <?= admin_icon('search') ?>
      <input type="search" name="q" value="<?= e($filters['q']) ?>" maxlength="100"
             placeholder="Search report ID, user ID or name" title="Search by report ID (e.g. SR-0012), customer / runner ID or name" aria-label="Search reports">
    </div>
    <div class="filter-actions">
      <button type="submit" class="btn btn-primary btn-sm">Search</button>
      <a class="btn btn-outline btn-sm" href="<?= e(url('admin/system-reports/index.php')) ?>">Reset Filters</a>
    </div>
  </form>

  <div class="table-meta">
    <p>
      <?php if ($total === 0): ?>
        No reports<?= $isFiltered ? ' match the current search or filter' : '' ?>.
      <?php else: ?>
        Showing <strong><?= e((string) $showFrom) ?>–<?= e((string) $showTo) ?></strong> of <strong><?= e((string) $total) ?></strong> report<?= $total === 1 ? '' : 's' ?><?= $isFiltered ? ' (filtered)' : '' ?>
      <?php endif; ?>
    </p>
  </div>

  <?php if ($rows): ?>
  <div class="table-wrap">
    <table class="data-table sr-table">
      <thead>
        <tr><th>Report ID</th><th>Submitted By</th><th>User ID</th><th>Name</th><th>Telephone</th><th>Submission Date</th><th>Status</th><th>Action</th></tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r):
          $id = (int) $r['report_id'];
          $uid = $r['submitted_by_role'] === 'Runner' ? (int) $r['runner_id'] : (int) $r['customer_id'];
          ?>
        <tr data-report="<?= $id ?>" class="<?= $r['admin_seen_at'] === null ? 'sr-unread' : '' ?>">
          <td data-label="Report ID" class="cell-name"><?= e(sr_code($id)) ?><?= $r['admin_seen_at'] === null ? ' <em class="notice-new">New</em>' : '' ?></td>
          <td data-label="Submitted By"><?= e($r['submitted_by_role']) ?></td>
          <td data-label="User ID"><?= e((string) $uid) ?></td>
          <td data-label="Name"><?= e($r['submitter_name']) ?></td>
          <td data-label="Telephone"><?= $r['submitter_phone'] !== '' ? e($r['submitter_phone']) : '<span class="muted-dash">—</span>' ?></td>
          <td data-label="Submission Date"><?= e(sr_when($r['submitted_at'])) ?></td>
          <td data-label="Status"><?= sr_status_badge($r['report_status']) ?></td>
          <td data-label="Action" class="cell-actions"><a class="btn-icon" href="<?= e(url('admin/system-reports/view.php?id=' . $id)) ?>" title="View details"><?= admin_icon('eye') ?><span>View Details</span></a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <nav class="pagination" aria-label="Report pages">
    <?php if ($filters['page'] > 1): ?><a class="btn btn-outline btn-sm" href="<?= e(sr_admin_list_url($filters, ['page' => $filters['page'] - 1])) ?>"><?= admin_icon('back') ?> Previous</a>
    <?php else: ?><span class="btn btn-outline btn-sm is-disabled" aria-disabled="true"><?= admin_icon('back') ?> Previous</span><?php endif; ?>
    <span class="page-info">Page <?= e((string) $filters['page']) ?> of <?= e((string) $pages) ?></span>
    <?php if ($filters['page'] < $pages): ?><a class="btn btn-outline btn-sm" href="<?= e(sr_admin_list_url($filters, ['page' => $filters['page'] + 1])) ?>">Next <?= admin_icon('next') ?></a>
    <?php else: ?><span class="btn btn-outline btn-sm is-disabled" aria-disabled="true">Next <?= admin_icon('next') ?></span><?php endif; ?>
  </nav>
  <?php elseif (!$dbError): ?>
  <div class="empty-state">
    <p><?= $isFiltered ? 'No reports match your search or filter.' : 'No system reports have been submitted yet.' ?></p>
    <?php if ($isFiltered): ?><a class="btn btn-outline btn-sm" href="<?= e(url('admin/system-reports/index.php')) ?>">Reset Filters</a><?php endif; ?>
  </div>
  <?php endif; ?>
</section>
<?php admin_page_end(); ?>
