<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/runner_layout.php';
require_once __DIR__ . '/../includes/runner_dashboard.php';
require_once __DIR__ . '/../includes/runner_notices.php';

$user     = require_role('runner');
$runnerId = (int) $user['id'];            // always the logged-in runner; nothing from the URL or a form is used

$profile = null;
$stats   = ['total' => 0, 'active' => 0, 'completed' => 0, 'pending' => 0, 'income' => 0.0];
$sub     = null;
$recent  = [];
$dbError = null;

try {
    $pdo     = db();
    $profile = runner_dash_profile($pdo, $runnerId);
    $stats   = runner_dash_stats($pdo, $runnerId);
    $sub     = runner_dash_subscription($pdo, $runnerId);
    $recent  = runner_dash_recent_orders($pdo, $runnerId);
} catch (PDOException $ex) {
    error_log('SettleJe runner dashboard error: ' . $ex->getMessage());
    $dbError = 'Unable to load your dashboard information right now. Please try again later.';
}

$notices   = $dbError ? [] : runner_all_notices($pdo, $runnerId, $profile, $stats, $sub);   // existing notices + System Report notices, each with its read state
$unread    = runner_unread_count($notices);
$firstName = trim((string) (preg_split('/\s+/u', trim($user['name']))[0] ?? $user['name']));

runner_page_start($user, 'Runner Dashboard', 'dashboard', 'Your deliveries, income and subscription at a glance.');

if ($dbError) {
    echo alert('error', $dbError);
}
?>
<section class="cust-hero" aria-label="Welcome">
  <div>
    <p class="cust-eyebrow">Runner Dashboard</p>
    <h1>Welcome back, <?= e($firstName) ?>!</h1>
    <p>Here is your SettleJe runner overview.</p>
  </div>
  <span class="cust-hero-art" aria-hidden="true"><?= runner_icon('truck') ?></span>
</section>

<section class="stat-grid" aria-label="Runner statistics">
  <article class="stat-card">
    <span class="stat-icon"><?= runner_icon('orders') ?></span>
    <div><p class="stat-label">Total Orders</p><p class="stat-value"><?= e((string) $stats['total']) ?></p></div>
  </article>
  <article class="stat-card stat-new">
    <span class="stat-icon"><?= runner_icon('truck') ?></span>
    <div><p class="stat-label">Active Deliveries</p><p class="stat-value"><?= e((string) $stats['active']) ?></p></div>
  </article>
  <article class="stat-card stat-active">
    <span class="stat-icon"><?= runner_icon('check') ?></span>
    <div><p class="stat-label">Completed Orders</p><p class="stat-value"><?= e((string) $stats['completed']) ?></p></div>
  </article>
  <article class="stat-card stat-active">
    <span class="stat-icon"><?= runner_icon('wallet') ?></span>
    <div>
      <p class="stat-label">Monthly Income</p>
      <p class="stat-value"><?= e(order_money($stats['income'])) ?></p>
      <p class="stat-note">Delivery fees, <?= e(date('F Y')) ?></p>
    </div>
  </article>
</section>
<p class="muted form-note stat-help">Active Deliveries = Accepted, In Progress and Delivered orders. Monthly Income = delivery fees of orders completed this month whose payment is Paid; item costs are not income.</p>

<?php
// Quick Access uses the SAME label, icon and page as the sidebar entries (runner_nav_items()).
$navByKey = [];
foreach (runner_nav_items() as $item) {
    $navByKey[$item['key']] = $item;
}
$quick = [];
foreach ([['requests', 'See new delivery requests.'], ['active', 'Manage your current deliveries.'], ['chatbox', 'Chat with your customers.'], ['income', 'Review your delivery income.'], ['feedback', 'See what customers said.']] as [$navKey, $hint]) {
    $quick[] = [$navByKey[$navKey]['label'], $navByKey[$navKey]['icon'], $hint, $navByKey[$navKey]['href']];
}
?>
<section class="panel" aria-label="Quick access">
  <h2 class="panel-title">Quick Access</h2>
  <p class="muted">Jump straight to the main parts of SettleJe.</p>
  <div class="quick-grid">
    <?php foreach ($quick as [$label, $icon, $hint, $href]): ?>
      <a class="quick-tile" href="<?= e(url($href)) ?>">
        <span class="quick-icon"><?= runner_icon($icon) ?></span>
        <strong><?= e($label) ?></strong>
        <small><?= e($hint) ?></small>
      </a>
    <?php endforeach; ?>
  </div>
</section>

<div class="dash-grid">
  <section class="panel" id="availability" aria-label="Availability">
    <h2 class="panel-title">Availability</h2>
    <?php if ($profile): $isOnline = $profile['availability'] === 'Online'; ?>
      <div class="avail-box <?= $isOnline ? 'is-online' : 'is-offline' ?>">
        <form method="post" action="<?= e(url('runner/availability.php')) ?>" class="availability-form">
          <?= csrf_field() ?>
          <input type="hidden" name="availability" value="<?= $isOnline ? 'Offline' : 'Online' ?>">
          <button type="submit" class="switch <?= $isOnline ? 'is-on' : '' ?>" role="switch" aria-checked="<?= $isOnline ? 'true' : 'false' ?>"
                  aria-label="<?= $isOnline ? 'You are Online. Click to go Offline' : 'You are Offline. Click to go Online' ?>">
            <span class="switch-knob" aria-hidden="true"></span>
          </button>
          <span class="big-status <?= $isOnline ? 'is-online' : 'is-offline' ?>" aria-live="polite">
            <span class="dot" aria-hidden="true"></span><?= e($profile['availability']) ?>
          </span>
        </form>
        <p class="muted availability-text">
          <?= $isOnline ? 'You are available to receive new delivery requests.' : 'You will not receive new delivery requests.' ?>
        </p>
      </div>
      <p class="muted form-note">Use the switch to go <?= $isOnline ? 'Offline' : 'Online' ?>. Going Offline only stops new requests; your existing deliveries and orders are not changed.</p>
    <?php else: ?>
      <p class="muted">Availability is not available right now.</p>
    <?php endif; ?>
  </section>

  <section class="panel" aria-label="Subscription">
    <h2 class="panel-title">Subscription</h2>
    <?php if ($sub): ?>
      <dl class="kv-list">
        <div><dt>Subscription Status</dt><dd><?= sub_status_badge($sub['subscription_status']) ?></dd></div>
        <div><dt>Payment Status</dt><dd><?= sub_payment_badge($sub['payment_status']) ?></dd></div>
        <div><dt>Amount</dt><dd><?= e(order_money($sub['amount'])) ?></dd></div>
        <div><dt>Start Date</dt><dd><?= e(runner_dash_date($sub['start_date'])) ?></dd></div>
        <div><dt>End Date</dt><dd><?= e(runner_dash_date($sub['end_date'])) ?></dd></div>
      </dl>
    <?php else: ?>
      <p class="muted">You do not have a subscription record yet.</p>
    <?php endif; ?>
    <p class="muted form-note">Information only. Subscription payment will be added later.</p>
  </section>
</div>

<section class="panel" aria-label="Recent orders">
  <div class="panel-head">
    <div>
      <h2 class="panel-title">Recent Orders</h2>
      <p class="muted">Your five most recent orders. View only.</p>
    </div>
  </div>
  <?php if ($recent): ?>
    <div class="table-wrap">
      <table class="data-table data-table-compact">
        <thead>
          <tr><th>Order ID</th><th>Order Date</th><th>Delivery Location</th><th>Delivery Category</th><th>Order Status</th></tr>
        </thead>
        <tbody>
        <?php foreach ($recent as $o): ?>
          <tr>
            <td data-label="Order ID" class="cell-name">#<?= e((string) (int) $o['order_id']) ?></td>
            <td data-label="Order Date"><?= e(customer_format_date($o['order_datetime'], true)) ?></td>
            <td data-label="Delivery Location"><?= $o['delivery_location'] !== '' ? e($o['delivery_location']) : '<span class="muted-dash">—</span>' ?></td>
            <td data-label="Delivery Category"><?= e($o['delivery_category']) ?></td>
            <td data-label="Order Status"><?= order_status_badge($o['order_status']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <div class="empty-state"><p><strong>No orders yet.</strong></p><p class="muted">Orders assigned to you will appear here.</p></div>
  <?php endif; ?>
</section>

<div class="dash-grid">
  <section class="panel" id="notifications" aria-label="Notifications">
    <h2 class="panel-title">Notifications</h2>
    <?php if ($notices): ?>
      <p class="muted notice-summary" id="notice-summary" data-unread="<?= e((string) $unread) ?>"><?= $unread > 0 ? e($unread . ' unread. Click a notification to read it.') : 'All notifications are read.' ?></p>
      <ul class="notice-list">
        <?php foreach ($notices as $n): ?>
          <?php if (isset($n['href'])): ?>
          <li class="notice notice-<?= e($n['type']) ?> <?= $n['read'] ? 'is-read' : 'is-unread' ?>" data-notice="<?= e($n['key']) ?>">
            <a class="notice-link" href="<?= e(url($n['href'])) ?>"><?= runner_icon('bell') ?><span><?= e($n['text']) ?></span><?php if (!$n['read']): ?><em class="notice-new">New</em><?php endif; ?></a>
          </li>
          <?php elseif (!$n['read']): ?>
          <li class="notice notice-<?= e($n['type']) ?> is-unread" data-notice="<?= e($n['hash']) ?>">
            <form method="post" action="<?= e(url('runner/notice_read.php')) ?>" class="notice-form" data-notice-form>
              <?= csrf_field() ?>
              <input type="hidden" name="notice" value="<?= e($n['hash']) ?>">
              <button type="submit" class="notice-btn" title="Click to mark as read"><?= runner_icon('bell') ?><span><?= e($n['text']) ?></span><em class="notice-new">New</em></button>
            </form>
          </li>
          <?php else: ?>
          <li class="notice notice-<?= e($n['type']) ?> is-read" data-notice="<?= e($n['hash']) ?>"><?= runner_icon('bell') ?><span><?= e($n['text']) ?></span></li>
          <?php endif; ?>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p class="muted">You're all caught up. There is nothing that needs your attention.</p>
    <?php endif; ?>
  </section>
  <section class="panel" aria-label="Account information">
    <h2 class="panel-title">My Account</h2>
    <dl class="account-list">
      <div><dt><?= runner_icon('user') ?> Full name</dt><dd><?= e($profile['name'] ?? $user['name']) ?></dd></div>
      <div><dt><?= runner_icon('id') ?> Student ID</dt><dd><?= $profile ? e($profile['student_id']) : '<span class="muted-dash">—</span>' ?></dd></div>
      <div><dt><?= runner_icon('mail') ?> Email</dt><dd><?= e($profile['email'] ?? $user['email']) ?></dd></div>
      <div><dt><?= runner_icon('phone') ?> Phone</dt><dd><?= $profile ? e($profile['phone_number']) : '<span class="muted-dash">—</span>' ?></dd></div>
      <div><dt><?= runner_icon('check') ?> Account</dt><dd><?= $profile ? '<span class="status-badge ' . ($profile['account_status'] === 'Active' ? 'status-active' : 'status-inactive') . '">' . e($profile['account_status']) . '</span>' : '<span class="muted-dash">—</span>' ?></dd></div>
    </dl>
  </section>
</div>
<?php runner_page_end('assets/js/notices.js'); ?>
