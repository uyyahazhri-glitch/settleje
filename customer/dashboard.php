<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/customer_layout.php';
require_once __DIR__ . '/../includes/customer_dashboard.php';
require_once __DIR__ . '/../includes/customer_notices.php';

$user       = require_role('customer');
$customerId = (int) $user['id'];          // always the logged-in customer; nothing from the URL or a form is used

$profile = null;
$stats   = ['total' => 0, 'pending' => 0, 'active' => 0, 'completed' => 0, 'delivered' => 0, 'rejected' => 0, 'cancelled' => 0];
$recent  = [];
$dbError = null;

try {
    $pdo     = db();
    $profile = cust_dash_profile($pdo, $customerId);
    $stats   = cust_dash_stats($pdo, $customerId);
    $recent  = cust_dash_recent_orders($pdo, $customerId);
} catch (PDOException $ex) {
    error_log('SettleJe customer dashboard error: ' . $ex->getMessage());
    $dbError = 'Unable to load your dashboard information right now. Please try again later.';
}

$notices   = [];
if (!$dbError) {
    try {
        $notices = cn_list($pdo, $customerId);          // same notices as before + read / unread state
    } catch (PDOException $ex) {
        error_log('SettleJe customer notices error: ' . $ex->getMessage());
    }
}
$unread    = cn_unread_count($notices);
$firstName = trim((string) (preg_split('/\s+/u', trim($user['name']))[0] ?? $user['name']));
$none      = '<span class="muted-dash">—</span>';

// Quick Access uses the SAME label, icon and page as the sidebar entries (customer_nav_items()).
$navByKey = [];
foreach (customer_nav_items() as $item) {
    $navByKey[$item['key']] = $item;
}
$quick = [
    ['Select a Runner', 'search',  'Choose an available runner.', 'customer/select_runner.php'],
    ['Create an Order', 'calplus', 'Request items to be delivered.', 'customer/create_order.php'],
];
foreach ([['tracking', 'See where your orders are.'], ['history', 'Review your past orders.'], ['feedback', 'Tell us about your experience.']] as [$navKey, $hint]) {
    $quick[] = [$navByKey[$navKey]['label'], $navByKey[$navKey]['icon'], $hint, $navByKey[$navKey]['href']];
}
$quick[2][0] = 'Track My Orders';      // the dashboard shortcut keeps its own wording; the destination is the sidebar's

customer_page_start($user, 'Dashboard', 'dashboard');

if ($dbError) {
    echo alert('error', $dbError);
}
?>
<section class="cust-hero" aria-label="Welcome">
  <div>
    <p class="cust-eyebrow">Customer Dashboard</p>
    <h1>Welcome back, <?= e($firstName) ?>!</h1>
    <p>Here is an overview of your SettleJe orders and account.</p>
  </div>
  <span class="cust-hero-art" aria-hidden="true"><?= customer_icon('bag') ?></span>
</section>

<section class="stat-grid" aria-label="Order statistics">
  <article class="stat-card">
    <span class="stat-icon"><?= customer_icon('orders') ?></span>
    <div>
      <p class="stat-label">Total Orders</p>
      <p class="stat-value"><?= e((string) $stats['total']) ?></p>
      <?php if ($stats['cancelled'] + $stats['rejected'] > 0): ?>
        <p class="stat-note">Includes <?= e((string) ($stats['cancelled'] + $stats['rejected'])) ?> cancelled / rejected</p>
      <?php endif; ?>
    </div>
  </article>
  <article class="stat-card stat-new">
    <span class="stat-icon"><?= customer_icon('clock') ?></span>
    <div><p class="stat-label">Pending Orders</p><p class="stat-value"><?= e((string) $stats['pending']) ?></p></div>
  </article>
  <article class="stat-card stat-info">
    <span class="stat-icon"><?= customer_icon('truck') ?></span>
    <div><p class="stat-label">Active Orders</p><p class="stat-value"><?= e((string) $stats['active']) ?></p></div>
  </article>
  <article class="stat-card stat-active">
    <span class="stat-icon"><?= customer_icon('check') ?></span>
    <div><p class="stat-label">Completed Orders</p><p class="stat-value"><?= e((string) $stats['completed']) ?></p></div>
  </article>
</section>
<p class="muted form-note stat-help">Pending = waiting for the runner. Active = Accepted, In Progress or Delivered. Cancelled and rejected orders are not counted as pending, active or completed.</p>

<section class="panel" aria-label="Quick access">
  <h2 class="panel-title">Quick Access</h2>
  <p class="muted">Jump straight to the main parts of SettleJe.</p>
  <div class="quick-grid">
    <?php foreach ($quick as [$label, $icon, $hint, $href]): ?>
      <?php if ($href !== null): ?>
      <a class="quick-tile" href="<?= e(url($href)) ?>">
        <span class="quick-icon"><?= customer_icon($icon) ?></span>
        <strong><?= e($label) ?></strong>
        <small><?= e($hint) ?></small>
      </a>
      <?php else: ?>
      <span class="quick-tile is-disabled" aria-disabled="true" title="Coming soon">
        <span class="quick-icon"><?= customer_icon($icon) ?></span>
        <strong><?= e($label) ?></strong>
        <small><?= e($hint) ?></small>
        <em class="soon">Soon</em>
      </span>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
</section>

<section class="panel" aria-label="Recent orders">
  <div class="panel-head">
    <div>
      <h2 class="panel-title">Recent Orders</h2>
      <p class="muted">Your five most recent orders.</p>
    </div>
    <a class="btn btn-outline btn-sm" href="<?= e(url('customer/order_history.php')) ?>">View All Orders</a>
  </div>
  <?php if ($recent): ?>
    <div class="table-wrap">
      <table class="data-table data-table-compact">
        <thead>
          <tr><th>Order ID</th><th>Order Date</th><th>Delivery Category</th><th>Delivery Location</th><th>Runner</th><th>Total Amount</th><th>Order Status</th></tr>
        </thead>
        <tbody>
        <?php foreach ($recent as $o): ?>
          <tr>
            <td data-label="Order ID" class="cell-name">#<?= e((string) (int) $o['order_id']) ?></td>
            <td data-label="Order Date"><?= e(customer_format_date($o['order_datetime'], true)) ?></td>
            <td data-label="Delivery Category"><?= e($o['delivery_category']) ?></td>
            <td data-label="Delivery Location"><?= $o['delivery_location'] !== '' ? e($o['delivery_location']) : $none ?></td>
            <td data-label="Runner"><?= $o['runner_name'] !== null ? e($o['runner_name']) : '<span class="muted-dash">Not assigned yet</span>' ?></td>
            <td data-label="Total Amount"><?= e(order_money($o['total_amount'])) ?></td>
            <td data-label="Order Status"><?= order_status_badge($o['order_status']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <div class="empty-state"><p><strong>You have no orders yet.</strong></p><p class="muted">When you create an order, it will appear here.</p></div>
  <?php endif; ?>
</section>

<div class="dash-grid">
  <section class="panel" id="notifications" aria-label="Notifications">
    <h2 class="panel-title">Notifications</h2>
    <?php if ($notices): ?>
      <p class="muted notice-summary" id="notice-summary" data-unread="<?= e((string) $unread) ?>"><?= $unread > 0 ? e($unread . ' unread. Click a notification to read it.') : 'All notifications are read.' ?></p>
      <ul class="notice-list">
        <?php foreach ($notices as $n): ?>
          <li class="notice notice-<?= e($n['type']) ?> <?= $n['read'] ? 'is-read' : 'is-unread' ?>" data-notice="<?= e($n['key']) ?>">
            <?php if (isset($n['href'])): ?>
              <a class="notice-link" href="<?= e(url($n['href'])) ?>"><?= customer_icon('bell') ?><span><?= e($n['text']) ?></span><?php if (!$n['read']): ?><em class="notice-new">New</em><?php endif; ?></a>
            <?php elseif (!$n['read']): ?>
              <form method="post" action="<?= e(url('customer/notice_read.php')) ?>" class="notice-form" data-notice-form>
                <?= csrf_field() ?>
                <input type="hidden" name="notice" value="<?= e($n['key']) ?>">
                <button type="submit" class="notice-btn" title="Click to mark as read"><?= customer_icon('bell') ?><span><?= e($n['text']) ?></span><em class="notice-new">New</em></button>
              </form>
            <?php else: ?>
              <?= customer_icon('bell') ?><span><?= e($n['text']) ?></span>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p class="muted">You're all caught up. There is nothing that needs your attention.</p>
    <?php endif; ?>
  </section>

  <section class="panel" aria-label="Account information">
    <h2 class="panel-title">My Account</h2>
    <dl class="account-list">
      <div><dt><?= customer_icon('user') ?> Name</dt><dd><?= e($profile['name'] ?? $user['name']) ?></dd></div>
      <div><dt><?= customer_icon('id') ?> Student ID</dt><dd><?= $profile && $profile['student_id'] !== '' ? e($profile['student_id']) : $none ?></dd></div>
      <div><dt><?= customer_icon('phone') ?> Phone Number</dt><dd><?= $profile && $profile['phone_number'] !== '' ? e($profile['phone_number']) : $none ?></dd></div>
      <div><dt><?= customer_icon('mail') ?> Email</dt><dd><?= e($profile['email'] ?? $user['email']) ?></dd></div>
      <div><dt><?= customer_icon('check') ?> Account Status</dt><dd><?= $profile ? '<span class="status-badge ' . ($profile['account_status'] === 'Active' ? 'status-active' : 'status-inactive') . '">' . e($profile['account_status']) . '</span>' : $none ?></dd></div>
    </dl>
    <p class="muted form-note">Account details are view only.</p>
  </section>
</div>
<?php customer_page_end('assets/js/notices.js'); ?>
