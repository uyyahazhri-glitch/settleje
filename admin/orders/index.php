<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/../../includes/admin_layout.php';
require_once __DIR__ . '/../../includes/order_admin.php';

$user    = require_role('admin');
$filters = order_filters($_GET);

$stats = ['total' => 0] + array_fill_keys(ORDER_STATUSES, 0);
$rows = [];
$total = 0;
$pages = 1;
$dbError = null;

try {
    $pdo = db();
    $stats = order_stats($pdo);
    [$rows, $total, $page, $pages] = order_fetch_page($pdo, $filters);
    $filters['page'] = $page;
} catch (PDOException $ex) {
    error_log('SettleJe order list error: ' . $ex->getMessage());
    $dbError = 'Unable to load order records right now. Please try again later.';
}

$isFiltered = $filters['q'] !== '' || $filters['status'] !== '' || $filters['payment'] !== '' || $filters['period'] !== '';
$perPage    = ORDER_PER_PAGE;
$firstNo    = ($filters['page'] - 1) * $perPage;
$showFrom   = $total === 0 ? 0 : $firstNo + 1;
$showTo     = $firstNo + count($rows);

admin_page_start($user, 'Order Management', 'orders',
    [['Dashboard', 'admin/dashboard.php'], ['Order Management', null]],
    'Manage and monitor customer orders and delivery progress.');

if ($dbError) {
    echo alert('error', $dbError);
}
?>
<section class="stat-grid" aria-label="Order statistics">
  <article class="stat-card ">
    <span class="stat-icon"><?= admin_icon('orders') ?></span>
    <div><p class="stat-label">Total Orders</p><p class="stat-value"><?= e((string) $stats['total']) ?></p></div>
  </article>
  <article class="stat-card stat-new">
    <span class="stat-icon"><?= admin_icon('calplus') ?></span>
    <div><p class="stat-label">Pending</p><p class="stat-value"><?= e((string) $stats['Pending']) ?></p></div>
  </article>
  <article class="stat-card stat-active">
    <span class="stat-icon"><?= admin_icon('checkc') ?></span>
    <div><p class="stat-label">Accepted</p><p class="stat-value"><?= e((string) $stats['Accepted']) ?></p></div>
  </article>
  <article class="stat-card stat-inactive">
    <span class="stat-icon"><?= admin_icon('ban') ?></span>
    <div><p class="stat-label">Rejected</p><p class="stat-value"><?= e((string) $stats['Rejected']) ?></p></div>
  </article>
  <article class="stat-card ">
    <span class="stat-icon"><?= admin_icon('runner') ?></span>
    <div><p class="stat-label">In Progress</p><p class="stat-value"><?= e((string) $stats['In Progress']) ?></p></div>
  </article>
  <article class="stat-card stat-active">
    <span class="stat-icon"><?= admin_icon('orders') ?></span>
    <div><p class="stat-label">Delivered</p><p class="stat-value"><?= e((string) $stats['Delivered']) ?></p></div>
  </article>
  <article class="stat-card stat-active">
    <span class="stat-icon"><?= admin_icon('checkc') ?></span>
    <div><p class="stat-label">Completed</p><p class="stat-value"><?= e((string) $stats['Completed']) ?></p></div>
  </article>
  <article class="stat-card stat-inactive">
    <span class="stat-icon"><?= admin_icon('ban') ?></span>
    <div><p class="stat-label">Cancelled</p><p class="stat-value"><?= e((string) $stats['Cancelled']) ?></p></div>
  </article>
</section>

<section class="panel">
  <form method="get" action="<?= e(url('admin/orders/index.php')) ?>" class="filter-bar" data-filter-form>
    <div class="search-box">
      <?= admin_icon('search') ?>
      <input type="search" name="q" value="<?= e($filters['q']) ?>" maxlength="100"
             placeholder="Search order ID, customer, runner" title="Search by order ID, customer name, customer ID, student ID or runner name" aria-label="Search orders">
    </div>
    <label class="filter-field"><span>Order Status</span>
      <select name="status" data-autosubmit>
        <option value="">All</option>
        <?php foreach (ORDER_STATUSES as $st): ?>
          <option value="<?= e($st) ?>" <?= $filters['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="filter-field"><span>Payment Status</span>
      <select name="payment" data-autosubmit>
        <option value="">All</option>
        <?php foreach (ORDER_PAYMENT_STATUSES as $ps): ?>
          <option value="<?= e($ps) ?>" <?= $filters['payment'] === $ps ? 'selected' : '' ?>><?= e($ps) ?></option>
        <?php endforeach; ?>
        <option value="<?= e(ORDER_NO_PAYMENT) ?>" <?= $filters['payment'] === ORDER_NO_PAYMENT ? 'selected' : '' ?>>No payment yet</option>
      </select>
    </label>
    <label class="filter-field"><span>Order Date</span>
      <select name="period" data-autosubmit>
        <option value="">All</option>
        <?php foreach (ORDER_PERIODS as $key => $label): ?>
          <option value="<?= e($key) ?>" <?= $filters['period'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <div class="filter-actions">
      <button type="submit" class="btn btn-primary btn-sm">Search</button>
      <a class="btn btn-outline btn-sm" href="<?= e(url('admin/orders/index.php')) ?>">Reset Filters</a>
    </div>
  </form>

  <div class="table-meta">
    <p>
      <?php if ($total === 0): ?>
        No order records<?= $isFiltered ? ' match the current search or filters' : '' ?>.
      <?php else: ?>
        Showing <strong><?= e((string) $showFrom) ?>–<?= e((string) $showTo) ?></strong> of
        <strong><?= e((string) $total) ?></strong> order record<?= $total === 1 ? '' : 's' ?><?= $isFiltered ? ' (filtered)' : '' ?>
      <?php endif; ?>
    </p>
  </div>

  <?php if ($rows): ?>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>No.</th><th>Order ID</th><th>Customer Name</th><th>Student ID</th><th>Order Date</th>
          <th>Delivery Location</th><th>Runner</th><th>Total Amount</th><th>Payment Status</th><th>Order Status</th><th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $i => $row):
            $id = (int) $row['order_id'];
            ?>
        <tr>
          <td data-label="No."><?= e((string) ($firstNo + $i + 1)) ?></td>
          <td data-label="Order ID">#<?= e((string) $id) ?></td>
          <td data-label="Customer Name" class="cell-name"><?= e($row['customer_name']) ?></td>
          <td data-label="Student ID"><?= e($row['customer_student_id']) ?></td>
          <td data-label="Order Date"><?= e(customer_format_date($row['order_datetime'], true)) ?></td>
          <td data-label="Delivery Location"><?= e($row['delivery_location']) ?></td>
          <td data-label="Runner"><?= e($row['runner_name']) ?></td>
          <td data-label="Total Amount"><?= e(order_money($row['total_amount'])) ?></td>
          <td data-label="Payment Status"><?= order_payment_badge($row['payment_status']) ?></td>
          <td data-label="Order Status"><?= order_status_badge($row['order_status']) ?></td>
          <td data-label="Action" class="cell-actions">
            <a class="btn-icon" href="<?= e(url('admin/orders/view.php?id=' . $id)) ?>" title="View details"><?= admin_icon('eye') ?><span>View</span></a>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <nav class="pagination" aria-label="Order pages">
    <?php if ($filters['page'] > 1): ?>
      <a class="btn btn-outline btn-sm" href="<?= e(order_list_url($filters, ['page' => $filters['page'] - 1])) ?>"><?= admin_icon('back') ?> Previous</a>
    <?php else: ?>
      <span class="btn btn-outline btn-sm is-disabled" aria-disabled="true"><?= admin_icon('back') ?> Previous</span>
    <?php endif; ?>
    <span class="page-info">Page <?= e((string) $filters['page']) ?> of <?= e((string) $pages) ?></span>
    <?php if ($filters['page'] < $pages): ?>
      <a class="btn btn-outline btn-sm" href="<?= e(order_list_url($filters, ['page' => $filters['page'] + 1])) ?>">Next <?= admin_icon('next') ?></a>
    <?php else: ?>
      <span class="btn btn-outline btn-sm is-disabled" aria-disabled="true">Next <?= admin_icon('next') ?></span>
    <?php endif; ?>
  </nav>
  <?php elseif (!$dbError): ?>
  <div class="empty-state">
    <p><?= $isFiltered ? 'No orders match your search or filters.' : 'No orders have been placed yet.' ?></p>
    <?php if ($isFiltered): ?><a class="btn btn-outline btn-sm" href="<?= e(url('admin/orders/index.php')) ?>">Reset Filters</a><?php endif; ?>
  </div>
  <?php endif; ?>
</section>

<?php admin_page_end(); ?>
