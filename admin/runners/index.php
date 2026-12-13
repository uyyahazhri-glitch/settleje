<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/../../includes/admin_layout.php';
require_once __DIR__ . '/../../includes/runner_admin.php';

$user    = require_role('admin');
$filters = runner_filters($_GET);

$stats = ['total' => 0, 'active' => 0, 'inactive' => 0, 'online' => 0];
$rows = [];
$total = 0;
$pages = 1;
$dbError = null;

try {
    $pdo = db();
    $stats = runner_stats($pdo);
    [$rows, $total, $page, $pages] = runner_fetch_page($pdo, $filters);
    $filters['page'] = $page;
} catch (PDOException $ex) {
    error_log('SettleJe runner list error: ' . $ex->getMessage());
    $dbError = 'Unable to load runner records right now. Please try again later.';
}

$isFiltered = $filters['q'] !== '' || $filters['status'] !== '' || $filters['availability'] !== '' || $filters['gender'] !== '' || $filters['period'] !== '';
$perPage    = RUNNER_PER_PAGE;
$firstNo    = ($filters['page'] - 1) * $perPage;
$showFrom   = $total === 0 ? 0 : $firstNo + 1;
$showTo     = $firstNo + count($rows);

admin_page_start($user, 'Runner Management', 'runners',
    [['Dashboard', 'admin/dashboard.php'], ['Runner Management', null]],
    'Manage and monitor registered runner accounts.');

if ($dbError) {
    echo alert('error', $dbError);
}
?>
<section class="stat-grid" aria-label="Runner statistics">
  <article class="stat-card">
    <span class="stat-icon"><?= admin_icon('users') ?></span>
    <div><p class="stat-label">Total Runners</p><p class="stat-value"><?= e((string) $stats['total']) ?></p></div>
  </article>
  <article class="stat-card stat-active">
    <span class="stat-icon"><?= admin_icon('checkc') ?></span>
    <div><p class="stat-label">Active Runners</p><p class="stat-value"><?= e((string) $stats['active']) ?></p></div>
  </article>
  <article class="stat-card stat-inactive">
    <span class="stat-icon"><?= admin_icon('ban') ?></span>
    <div><p class="stat-label">Inactive Runners</p><p class="stat-value"><?= e((string) $stats['inactive']) ?></p></div>
  </article>
  <article class="stat-card stat-new">
    <span class="stat-icon"><?= admin_icon('runner') ?></span>
    <div><p class="stat-label">Online Runners</p><p class="stat-value"><?= e((string) $stats['online']) ?></p></div>
  </article>
</section>

<section class="panel">
  <form method="get" action="<?= e(url('admin/runners/index.php')) ?>" class="filter-bar" data-filter-form>
    <div class="search-box">
      <?= admin_icon('search') ?>
      <input type="search" name="q" value="<?= e($filters['q']) ?>" maxlength="100"
             placeholder="Search name, ID, email, phone" title="Search by name, runner ID, student ID, email or phone number" aria-label="Search runners">
    </div>
    <label class="filter-field"><span>Status</span>
      <select name="status" data-autosubmit>
        <option value="">All</option>
        <?php foreach (RUNNER_STATUSES as $s): ?>
          <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="filter-field"><span>Availability</span>
      <select name="availability" data-autosubmit>
        <option value="">All</option>
        <?php foreach (RUNNER_AVAILABILITY as $a): ?>
          <option value="<?= e($a) ?>" <?= $filters['availability'] === $a ? 'selected' : '' ?>><?= e($a) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="filter-field"><span>Gender</span>
      <select name="gender" data-autosubmit>
        <option value="">All</option>
        <?php foreach (RUNNER_GENDERS as $g): ?>
          <option value="<?= e($g) ?>" <?= $filters['gender'] === $g ? 'selected' : '' ?>><?= e($g) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="filter-field"><span>Registered</span>
      <select name="period" data-autosubmit>
        <option value="">All</option>
        <?php foreach (CUSTOMER_PERIODS as $key => $label): ?>
          <option value="<?= e($key) ?>" <?= $filters['period'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <div class="filter-actions">
      <button type="submit" class="btn btn-primary btn-sm">Search</button>
      <a class="btn btn-outline btn-sm" href="<?= e(url('admin/runners/index.php')) ?>">Reset Filters</a>
    </div>
  </form>

  <div class="table-meta">
    <p>
      <?php if ($total === 0): ?>
        No runner records<?= $isFiltered ? ' match the current search or filters' : '' ?>.
      <?php else: ?>
        Showing <strong><?= e((string) $showFrom) ?>–<?= e((string) $showTo) ?></strong> of
        <strong><?= e((string) $total) ?></strong> runner record<?= $total === 1 ? '' : 's' ?><?= $isFiltered ? ' (filtered)' : '' ?>
      <?php endif; ?>
    </p>
  </div>

  <?php if ($rows): ?>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>No.</th><th>Runner ID</th><th>Name</th><th>Student ID</th><th>Email</th>
          <th>Phone Number</th><th>Gender</th><th>Availability</th><th>Account Status</th><th>Registered Date</th><th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $i => $row):
            $isActive  = $row['account_status'] === 'Active';
            $newStatus = $isActive ? 'Inactive' : 'Active';
            $id        = (int) $row['runner_id'];
            ?>
        <tr>
          <td data-label="No."><?= e((string) ($firstNo + $i + 1)) ?></td>
          <td data-label="Runner ID"><?= e((string) $id) ?></td>
          <td data-label="Name" class="cell-name"><?= e($row['name']) ?></td>
          <td data-label="Student ID"><?= e($row['student_id']) ?></td>
          <td data-label="Email" class="cell-email"><?= e($row['email']) ?></td>
          <td data-label="Phone Number"><?= e($row['phone_number']) ?></td>
          <td data-label="Gender"><?= $row['gender'] !== null ? e($row['gender']) : '<span class="muted-dash">—</span>' ?></td>
          <td data-label="Availability"><?= runner_availability_badge($row['availability']) ?></td>
          <td data-label="Account Status"><?= customer_status_badge($row['account_status']) ?></td>
          <td data-label="Registered Date"><?= e(customer_format_date($row['created_at'])) ?></td>
          <td data-label="Action" class="cell-actions">
            <a class="btn-icon" href="<?= e(url('admin/runners/view.php?id=' . $id)) ?>" title="View details"><?= admin_icon('eye') ?><span>View</span></a>
            <button type="button"
                    class="btn-icon <?= $isActive ? 'is-danger' : 'is-ok' ?>"
                    title="<?= $isActive ? 'Deactivate account' : 'Activate account' ?>"
                    data-status-action
                    data-id="<?= e((string) $id) ?>"
                    data-name="<?= e($row['name']) ?>"
                    data-student="<?= e($row['student_id']) ?>"
                    data-new-status="<?= e($newStatus) ?>">
              <?= admin_icon($isActive ? 'ban' : 'checkc') ?><span><?= $isActive ? 'Deactivate' : 'Activate' ?></span>
            </button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <nav class="pagination" aria-label="Runner pages">
    <?php if ($filters['page'] > 1): ?>
      <a class="btn btn-outline btn-sm" href="<?= e(runner_list_url($filters, ['page' => $filters['page'] - 1])) ?>"><?= admin_icon('back') ?> Previous</a>
    <?php else: ?>
      <span class="btn btn-outline btn-sm is-disabled" aria-disabled="true"><?= admin_icon('back') ?> Previous</span>
    <?php endif; ?>
    <span class="page-info">Page <?= e((string) $filters['page']) ?> of <?= e((string) $pages) ?></span>
    <?php if ($filters['page'] < $pages): ?>
      <a class="btn btn-outline btn-sm" href="<?= e(runner_list_url($filters, ['page' => $filters['page'] + 1])) ?>">Next <?= admin_icon('next') ?></a>
    <?php else: ?>
      <span class="btn btn-outline btn-sm is-disabled" aria-disabled="true">Next <?= admin_icon('next') ?></span>
    <?php endif; ?>
  </nav>
  <?php elseif (!$dbError): ?>
  <div class="empty-state">
    <p><?= $isFiltered ? 'No runners match your search or filters.' : 'No runners have registered yet.' ?></p>
    <?php if ($isFiltered): ?><a class="btn btn-outline btn-sm" href="<?= e(url('admin/runners/index.php')) ?>">Reset Filters</a><?php endif; ?>
  </div>
  <?php endif; ?>
</section>

<?php runner_status_modal('list', $filters); ?>
<?php admin_page_end(); ?>
