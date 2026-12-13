<?php
declare(strict_types=1);

/**
 * Admin Dashboard: live overview (customers, runners, orders, subscription fee) and the Pending Admin Action list.
 * Read only. Figures come from includes/admin_dashboard.php. Buttons go to the existing admin modules only.
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/admin_layout.php';
require_once __DIR__ . '/../includes/admin_dashboard.php';

$user = require_role('admin');

$cust = $run = $ord = $sub = null;
$reports = [0, []]; $subq = [0, []]; $perDay = []; $custMonths = []; $feeMonths = [];
$dbError = null;
try {
    $pdo    = db();
    $cust   = customer_stats($pdo);
    $run    = runner_stats($pdo);
    $ord    = order_stats($pdo);
    $sub    = ad_subscription_stats($pdo);
    $reports = ad_pending_reports($pdo);
    $perDay = ad_orders_by_day($pdo);
    $custMonths = ad_customers_by_month($pdo);
    $feeMonths  = ad_fee_by_month($pdo);
    $subq   = ad_pending_subscriptions($pdo);
} catch (PDOException $ex) {
    error_log('SettleJe admin dashboard error: ' . $ex->getMessage());
    $dbError = 'Unable to load the dashboard figures right now. Please try again later.';
}
// Order status split for the chart: same numbers as the Campus Errands card
$stages = [
    ['Completed',      (int) ($ord['Completed'] ?? 0),  'var(--c1)'],
    ['Pending',        (int) ($ord['Pending'] ?? 0),    'var(--c2)'],
    ['Cancelled',      (int) ($ord['Cancelled'] ?? 0),  'var(--c3)'],
    ['Other stages',   $ord ? ad_orders_other($ord) : 0, 'var(--c4)'],
];
$stageTotal = array_sum(array_column($stages, 1));
$dayMax     = $perDay ? max(1, ...array_column($perDay, 'n')) : 1;
$yTop       = max(4, (int) (ceil($dayMax / 4) * 4));     // axis top: a multiple of 4 so the 3 grid lines fall on whole numbers
$rm = static fn (float $v): string => 'RM ' . number_format($v, 2);

admin_page_start($user, 'Admin Dashboard', 'dashboard', [['Dashboard', null]], '', true, ['assets/css/admin_dashboard.css']);
?>
<div class="ad-dash">
  <section class="ad-hero" aria-label="Dashboard header">
    <div>
      <p class="ad-eyebrow">ADMIN DASHBOARD</p>
      <h1>SettleJe Overview</h1>
      <p class="ad-sub">Monitoring customer registrations, student runners, campus errand orders and runner subscription fees across SettleJe.</p>
    </div>
    <div class="ad-hero-actions">
      <a class="btn btn-soft" id="btn-adjust-rates" href="<?= e(url('admin/delivery-fees/index.php')) ?>"><?= admin_icon('tag') ?> Adjust Rates</a>
      <a class="btn btn-primary" id="btn-monitor-orders" href="<?= e(url('admin/orders/index.php')) ?>"><?= admin_icon('orders') ?> Monitor All Orders</a>
    </div>
  </section>
<?php if ($dbError): echo alert('error', $dbError); else: ?>
  <section class="ad-cards" aria-label="Summary">
    <article class="ad-card" id="card-customers">
      <div class="ad-card-head"><h2>Total Registered Customers</h2><span class="ad-ico"><?= admin_icon('users') ?></span></div>
      <p class="ad-big" data-v="customers"><?= e(number_format($cust['total'])) ?></p>
      <p class="ad-note" data-v="customers-new">↗ +<?= e(number_format($cust['new_this_month'])) ?> new registrations this month</p>
      <div class="ad-visual"><?= ad_spark($custMonths, static fn ($v) => number_format((int) $v) . ' new', 'New customers per month, last 6 months') ?><span class="ad-vcap">New customers per month</span></div>
      <a class="ad-link" href="<?= e(url('admin/customers/index.php')) ?>">Manage Customer Registry <span class="ad-arrow"><?= admin_icon('next') ?></span></a>
    </article>

    <article class="ad-card" id="card-runners">
      <div class="ad-card-head"><h2>Runners Fleet Breakdown</h2><span class="ad-ico"><?= admin_icon('runner') ?></span></div>
      <p class="ad-big"><span data-v="runners"><?= e(number_format($run['total'])) ?></span> <small>Registered Runners</small></p>
      <div class="ad-box ad-split">
        <div><span class="ad-k">Account Status</span><strong data-v="active"><?= e((string) $run['active']) ?> Active</strong> / <span data-v="inactive"><?= e((string) $run['inactive']) ?> Inactive</span></div>
        <div><span class="ad-k">Live Presence</span><strong data-v="online"><?= e((string) $run['online']) ?> Online</strong> / <span data-v="offline"><?= e((string) ($run['total'] - $run['online'])) ?> Offline</span></div>
      </div>
      <div class="ad-meters">
        <?= ad_meter('Active accounts', $run['active'] . ' of ' . $run['total'], $run['total'] ? $run['active'] * 100 / $run['total'] : 0) ?>
        <?= ad_meter('Online now', $run['online'] . ' of ' . $run['total'], $run['total'] ? $run['online'] * 100 / $run['total'] : 0) ?>
      </div>
      <a class="ad-link" href="<?= e(url('admin/runners/index.php')) ?>">Inspect Runner Licenses <span class="ad-arrow"><?= admin_icon('next') ?></span></a>
    </article>

    <article class="ad-card" id="card-orders">
      <div class="ad-card-head"><h2>Campus Errands Handled</h2><span class="ad-ico"><?= admin_icon('checkc') ?></span></div>
      <div class="ad-bigrow">
        <p class="ad-big" data-v="orders"><?= e(number_format($ord['total'])) ?></p>
        <?php $rate = $ord['total'] ? $ord['Completed'] * 100 / $ord['total'] : 0.0; ?>
        <div class="ad-ringbox"><?= ad_ring($rate, round($rate) . '%', 'Completion rate ' . round($rate) . ' percent') ?><span class="ad-vcap">completed</span></div>
      </div>
      <div class="ad-pills">
        <span class="ad-pill ad-pill-ok" data-v="completed"><?= e(number_format($ord['Completed'])) ?> Completed</span>
        <span class="ad-pill" data-v="pending"><?= e(number_format($ord['Pending'])) ?> Pending</span>
        <span class="ad-pill ad-pill-bad" data-v="cancelled"><?= e(number_format($ord['Cancelled'])) ?> Cancelled</span>
      </div>
      <p class="ad-note ad-note-small" data-v="other"><?= e(number_format(ad_orders_other($ord))) ?> more in other stages (Accepted, In Progress, Delivered, Rejected)</p>
      <a class="ad-link" href="<?= e(url('admin/orders/index.php')) ?>">Inspect Live Dispatch List <span class="ad-arrow"><?= admin_icon('next') ?></span></a>
    </article>

    <article class="ad-card" id="card-subscription">
      <div class="ad-card-head"><h2>Total Subscription Fee</h2><span class="ad-ico"><?= admin_icon('card') ?></span></div>
      <p class="ad-big ad-money" data-v="sub-total"><?= e($rm($sub['total'])) ?></p>
      <div class="ad-box ad-rows">
        <div><span>Successful payments</span><strong data-v="sub-paid"><?= e(number_format($sub['paid'])) ?></strong></div>
        <div><span>Pending verification</span><strong data-v="sub-pending"><?= e(number_format($sub['pending'])) ?></strong></div>
      </div>
      <div class="ad-visual"><?= ad_spark($feeMonths, static fn ($v) => 'RM ' . number_format((float) $v, 2), 'Subscription fee collected per month, last 6 months') ?><span class="ad-vcap">Collected per month</span></div>
      <p class="ad-note ad-note-small">Counts only paid and admin-verified payments.</p>
      <a class="ad-link" href="<?= e(url('admin/subscriptions/index.php')) ?>">View Subscription Report <span class="ad-arrow"><?= admin_icon('next') ?></span></a>
    </article>
  </section>

  <div class="ad-lower">
  <section class="ad-charts" id="order-overview" aria-label="Order overview">
    <h2 class="ad-pending-title"><?= admin_icon('chart') ?> Order Overview</h2>

    <div class="ad-chart" id="chart-status">
      <h3>Orders by status <small><?= e(number_format($stageTotal)) ?> in total</small></h3>
<?php if ($stageTotal === 0): ?>
      <p class="ad-empty">No orders yet</p>
<?php else: ?>
      <div class="ad-donut-row">
        <svg class="ad-donut" viewBox="0 0 42 42" role="img" aria-label="<?= e(implode(', ', array_map(static fn ($x) => $x[0] . ' ' . $x[1], $stages))) ?>">
          <circle class="ad-dn-bg" cx="21" cy="21" r="15.915"/>
<?php $cum = 0.0; foreach ($stages as [$name, $n, $col]): if ($n > 0): $share = $n * 100 / $stageTotal; $dash = max(0.4, $share - 1.2); ?>
          <circle class="ad-dn-seg" cx="21" cy="21" r="15.915" style="stroke: <?= $col ?>" data-n="<?= $n ?>" stroke-dasharray="<?= round($dash, 2) ?> <?= round(100 - $dash, 2) ?>" stroke-dashoffset="<?= round(-$cum, 2) ?>" transform="rotate(-90 21 21)"><title><?= e($name . ': ' . $n . ' (' . round($share) . '%)') ?></title></circle>
<?php $cum += $share; endif; endforeach; ?>
          <text x="21" y="21.6" text-anchor="middle" class="ad-dn-num"><?= e((string) $stageTotal) ?></text>
          <text x="21" y="26.4" text-anchor="middle" class="ad-dn-cap">orders</text>
        </svg>
      <ul class="ad-legend">
<?php foreach ($stages as [$name, $n, $col]): ?>
        <li><i style="background: <?= $col ?>"></i><span class="ad-lg-name"><?= e($name) ?></span><strong data-v="stage-<?= e(strtolower(strtok($name, ' '))) ?>"><?= e(number_format($n)) ?></strong><span class="ad-lg-pct"><?= e((string) round($n * 100 / $stageTotal)) ?>%</span></li>
<?php endforeach; ?>
      </ul>
      </div>
<?php endif; ?>
    </div>

    <div class="ad-chart" id="chart-days">
      <h3>Orders placed, last <?= AD_CHART_DAYS ?> days <small><?= e(number_format(array_sum(array_column($perDay, 'n')))) ?> orders</small></h3>
<?php
$W = 560; $H = 230; $L = 34; $R = 8; $T = 14; $Bm = 30; $pw = $W - $L - $R; $ph = $H - $T - $Bm; $cnt = count($perDay); $slot = $pw / max(1, $cnt); $bw = min(44, $slot * 0.56);
$maxIdx = null; foreach ($perDay as $i => $d) { if ($d['n'] > 0 && ($maxIdx === null || $d['n'] > $perDay[$maxIdx]['n'])) { $maxIdx = $i; } }
?>
<?php $avg = $cnt ? array_sum(array_column($perDay, 'n')) / $cnt : 0; $avgY = $T + $ph - ($ph * min($avg, $yTop) / $yTop); ?>
      <svg class="ad-bars" viewBox="0 0 <?= $W ?> <?= $H ?>" role="img" aria-label="Orders placed per day for the last <?= AD_CHART_DAYS ?> days">
        <defs>
          <linearGradient id="adBarGrad" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3fb67e"/><stop offset="1" stop-color="#17704a"/></linearGradient>
          <linearGradient id="adBarNow" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f6c343"/><stop offset="1" stop-color="#e59a00"/></linearGradient>
        </defs>
<?php for ($g = 0; $g <= 4; $g++): $val = (int) ($yTop * $g / 4); $y = $T + $ph - ($ph * $g / 4); ?>
        <line x1="<?= $L ?>" x2="<?= $W - $R ?>" y1="<?= round($y, 1) ?>" y2="<?= round($y, 1) ?>" class="<?= $g === 0 ? 'ad-axis' : 'ad-grid' ?>"/>
        <text x="<?= $L - 8 ?>" y="<?= round($y + 4, 1) ?>" text-anchor="end" class="ad-tick"><?= $val ?></text>
<?php endfor; ?>
<?php foreach ($perDay as $i => $d): $h = $d['n'] > 0 ? max(3, $ph * $d['n'] / $yTop) : 0; $x = $L + $slot * $i + ($slot - $bw) / 2; $y = $T + $ph - $h; ?>
        <g class="ad-bar" data-day="<?= e($d['date']) ?>" data-n="<?= (int) $d['n'] ?>" tabindex="0">
          <title><?= e($d['short'] . ': ' . $d['n'] . ($d['n'] === 1 ? ' order' : ' orders')) ?></title>
          <rect x="<?= round($x - 4, 1) ?>" y="<?= $T ?>" width="<?= round($bw + 8, 1) ?>" height="<?= $ph ?>" class="ad-hit"/>
<?php if ($h > 0): ?>
          <path style="--i: <?= $i ?>" fill="url(#<?= $i === $cnt - 1 ? 'adBarNow' : 'adBarGrad' ?>)" d="M<?= round($x, 1) ?> <?= round($y + $h, 1) ?>V<?= round($y + 4, 1) ?>a4 4 0 0 1 4 -4h<?= round($bw - 8, 1) ?>a4 4 0 0 1 4 4V<?= round($y + $h, 1) ?>z" class="ad-bar-fill"/>
<?php endif; ?>
<?php if ($i === $maxIdx): ?>
          <text x="<?= round($x + $bw / 2, 1) ?>" y="<?= round($y - 6, 1) ?>" text-anchor="middle" class="ad-val"><?= (int) $d['n'] ?></text>
<?php elseif ($d['n'] > 0): ?>
          <text x="<?= round($x + $bw / 2, 1) ?>" y="<?= round($y - 6, 1) ?>" text-anchor="middle" class="ad-val ad-val-hover"><?= (int) $d['n'] ?></text>
<?php endif; ?>
          <text x="<?= round($x + $bw / 2, 1) ?>" y="<?= $H - 10 ?>" text-anchor="middle" class="ad-tick<?= $i === $cnt - 1 ? ' ad-today' : '' ?>"><?= e($i === $cnt - 1 ? 'Today' : $d['label']) ?></text>
        </g>
<?php endforeach; ?>
<?php if ($avg > 0): ?>
        <line x1="<?= $L ?>" x2="<?= $W - $R ?>" y1="<?= round($avgY, 1) ?>" y2="<?= round($avgY, 1) ?>" class="ad-avg"/>
        <text x="<?= $L + 6 ?>" y="<?= round($avgY - 5, 1) ?>" text-anchor="start" class="ad-avg-lbl">average <?= e(number_format($avg, 1)) ?> a day</text>
<?php endif; ?>
      </svg>
      <details class="ad-table-view">
        <summary>View as table</summary>
        <table><thead><tr><th>Day</th><th>Orders placed</th></tr></thead><tbody>
<?php foreach ($perDay as $d): ?>
          <tr><td><?= e($d['label'] . ', ' . $d['short']) ?></td><td><?= (int) $d['n'] ?></td></tr>
<?php endforeach; ?>
        </tbody></table>
      </details>
    </div>
  </section>

  <section class="ad-pending" id="pending-actions" aria-label="Pending Admin Action">
    <h2 class="ad-pending-title"><?= admin_icon('bell') ?> Pending Admin Action</h2>
    <div class="ad-pending-grid">
      <div class="ad-group" id="pa-reports">
        <h3>System Report <em data-v="pa-reports-count"><?= e((string) $reports[0]) ?></em></h3>
        <p class="ad-group-sub">Reports waiting for action</p>
<?php if (!$reports[1]): ?>
        <p class="ad-empty">No pending actions</p>
<?php else: foreach ($reports[1] as $r): ?>
        <a class="ad-item" href="<?= e(url('admin/system-reports/view.php')) ?>?id=<?= (int) $r['report_id'] ?>">
          <span class="ad-item-top"><strong><?= e(sr_code((int) $r['report_id'])) ?> · <?= e($r['submitted_by_role']) ?></strong><time><?= e(ad_when($r['submitted_at'])) ?></time></span>
          <span class="ad-item-meta"><?= e($r['submitter_name']) ?></span>
          <span class="ad-item-text"><?= e(ad_short((string) $r['issue_description'], 70)) ?></span>
        </a>
<?php endforeach; endif; ?>
      </div>

      <div class="ad-group" id="pa-subs">
        <h3>Runner Subscription <em data-v="pa-subs-count"><?= e((string) $subq[0]) ?></em></h3>
        <p class="ad-group-sub">Payment proofs awaiting verification</p>
<?php if (!$subq[1]): ?>
        <p class="ad-empty">No pending actions</p>
<?php else: foreach ($subq[1] as $s): ?>
        <a class="ad-item" href="<?= e(url('admin/subscriptions/view.php')) ?>?id=<?= (int) $s['subscription_id'] ?>">
          <span class="ad-item-top"><strong><?= e($s['runner_name']) ?></strong><time><?= e(ad_when($s['proof_submitted_at'])) ?></time></span>
          <span class="ad-item-text">Payment proof submitted · <?= e($rm((float) $s['amount'])) ?> · needs verification</span>
        </a>
<?php endforeach; endif; ?>
      </div>
    </div>
    <div class="ad-pending-actions">
      <span class="btn btn-soft is-disabled" id="btn-generate-reports" aria-disabled="true" title="The Reports module is not built yet">Generate Reports <em class="soon">Soon</em></span>
      <a class="btn btn-primary" id="btn-review-feedback" href="<?= e(url('admin/feedback/index.php')) ?>">Review Feedback</a>
    </div>
  </section>
  </div>
<?php endif; ?>
</div>
<?php admin_page_end();
