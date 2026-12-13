<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/../../includes/admin_layout.php';
require_once __DIR__ . '/../../includes/fee_admin.php';

$user    = require_role('admin');
$errors  = [];
$general = null;
$dbError = null;
$settings = array_fill_keys(FEE_CATEGORIES, ['fee' => null, 'updated_at' => null, 'updated_by' => null]);
$charged  = null;

try {
    $pdo = db();
    $settings = fee_current_settings($pdo);
} catch (PDOException $ex) {
    error_log('SettleJe delivery fee load error: ' . $ex->getMessage());
    $dbError = 'Unable to load the delivery fee settings right now. Please try again later.';
    $pdo = null;
}

$old = [];
foreach (FEE_CATEGORIES as $cat) {
    $old[$cat] = $settings[$cat]['fee'] ?? '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null) {
    foreach (FEE_CATEGORIES as $cat) {
        $old[$cat] = trim((string) (($_POST['fee'] ?? [])[$cat] ?? ''));
    }
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $general = 'Your session has expired. Please try again.';
    } else {
        $posted = is_array($_POST['fee'] ?? null) ? $_POST['fee'] : [];
        $result = fee_update_settings($pdo, $posted, (int) $user['id']);
        if ($result['ok']) {
            flash_set($result['changed'] ? 'success' : 'info',
                $result['changed']
                    ? 'Delivery fee updated for: ' . implode(', ', $result['changed']) . '. New orders will use the updated fee; existing orders keep their original fee.'
                    : 'No changes were made. The delivery fees are already set to these amounts.');
            redirect('admin/delivery-fees/index.php');
        }
        $errors  = $result['errors'];
        $general = $result['general'];
    }
}

try {
    if ($pdo !== null) {
        $charged = fee_charged_stats($pdo);
    }
} catch (PDOException $ex) {
    error_log('SettleJe delivery fee stats error: ' . $ex->getMessage());
    $dbError = 'Unable to load the delivery fee statistics right now. Please try again later.';
}

$rate = static fn (?string $v): string => $v === null ? 'Not set' : order_money($v);

admin_page_start($user, 'Delivery Fee Management', 'fees',
    [['Dashboard', 'admin/dashboard.php'], ['Delivery Fee Management', null]],
    'Manage and monitor delivery fee settings for customer orders.');

if ($dbError) {
    echo alert('error', $dbError);
}
if ($general) {
    echo alert('error', $general);
}
?>
<section class="stat-grid" aria-label="Delivery fee statistics">
  <article class="stat-card">
    <span class="stat-icon"><?= admin_icon('tag') ?></span>
    <div><p class="stat-label">Campus Fee (current rate)</p><p class="stat-value"><?= e($rate($settings['Campus']['fee'])) ?></p></div>
  </article>
  <article class="stat-card">
    <span class="stat-icon"><?= admin_icon('tag') ?></span>
    <div><p class="stat-label">Out-Campus Fee (current rate)</p><p class="stat-value"><?= e($rate($settings['Out-Campus']['fee'])) ?></p></div>
  </article>
  <article class="stat-card stat-active">
    <span class="stat-icon"><?= admin_icon('chart') ?></span>
    <div><p class="stat-label">Fees Earned (Completed Orders)</p><p class="stat-value"><?= e(order_money($charged['completed_sum'] ?? 0)) ?></p></div>
  </article>
  <article class="stat-card stat-new">
    <span class="stat-icon"><?= admin_icon('orders') ?></span>
    <div><p class="stat-label">Average Fee Charged per Order</p><p class="stat-value"><?= e(order_money($charged['avg'] ?? 0)) ?></p></div>
  </article>
</section>

<section class="panel">
  <h2 class="panel-title">Delivery Fee Settings</h2>
  <p class="muted">Every order is charged one fixed fee, set by its delivery category. A new order copies the fee below when it is placed,
    so changing a fee affects <strong>new orders only</strong>; existing orders keep the fee they were charged. Order total = item cost + delivery fee.</p>

  <form method="post" action="<?= e(url('admin/delivery-fees/index.php')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="grid-2">
      <?php foreach (FEE_CATEGORIES as $cat):
          $id = 'fee_' . ($cat === 'Campus' ? 'campus' : 'outcampus'); ?>
      <div class="field">
        <label for="<?= e($id) ?>"><?= e($cat) ?> delivery fee (RM)</label>
        <input type="text" id="<?= e($id) ?>" name="fee[<?= e($cat) ?>]" value="<?= e($old[$cat]) ?>" inputmode="decimal" maxlength="9" required placeholder="0.00">
        <small class="hint">
          <?php if ($settings[$cat]['updated_at'] !== null): ?>
            Last updated <?= e(customer_format_date($settings[$cat]['updated_at'], true)) ?><?= $settings[$cat]['updated_by'] !== null ? ' by ' . e($settings[$cat]['updated_by']) : '' ?>.
          <?php else: ?>
            Not set yet.
          <?php endif; ?>
        </small>
        <?= field_error($errors, $cat) ?>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="form-actions">
      <a class="btn btn-outline" href="<?= e(url('admin/delivery-fees/index.php')) ?>">Reset</a>
      <button type="submit" class="btn btn-primary">Save changes</button>
    </div>
  </form>
</section>

<section class="panel">
  <h2 class="panel-title">Delivery Fees Charged on Orders</h2>
  <p class="muted">These figures come from the fee saved on each order (not from the current rate above), and each order is counted once.</p>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr><th>Category</th><th>Current Rate</th><th>Orders</th><th>Total Recorded</th><th>Average Charged</th><th>Lowest – Highest Charged</th></tr>
      </thead>
      <tbody>
      <?php foreach (FEE_CATEGORIES as $cat): $c = $charged['by_category'][$cat] ?? ['n' => 0, 'sum' => 0, 'avg' => 0, 'min' => null, 'max' => null]; ?>
        <tr>
          <td data-label="Category" class="cell-name"><?= e($cat) ?></td>
          <td data-label="Current Rate"><?= e($rate($settings[$cat]['fee'])) ?></td>
          <td data-label="Orders"><?= e((string) $c['n']) ?></td>
          <td data-label="Total Recorded"><?= e(order_money($c['sum'])) ?></td>
          <td data-label="Average Charged"><?= $c['n'] > 0 ? e(order_money($c['avg'])) : '<span class="muted-dash">—</span>' ?></td>
          <td data-label="Lowest – Highest Charged"><?= $c['n'] > 0 ? e(order_money($c['min']) . ($c['min'] == $c['max'] ? '' : ' – ' . order_money($c['max']))) : '<span class="muted-dash">—</span>' ?></td>
        </tr>
      <?php endforeach; ?>
        <tr>
          <td data-label="Category" class="cell-name">All orders</td>
          <td data-label="Current Rate"><span class="muted-dash">—</span></td>
          <td data-label="Orders"><?= e((string) ($charged['orders'] ?? 0)) ?></td>
          <td data-label="Total Recorded"><?= e(order_money($charged['total'] ?? 0)) ?></td>
          <td data-label="Average Charged"><?= ($charged['orders'] ?? 0) > 0 ? e(order_money($charged['avg'])) : '<span class="muted-dash">—</span>' ?></td>
          <td data-label="Lowest – Highest Charged"><span class="muted-dash">—</span></td>
        </tr>
      </tbody>
    </table>
  </div>
  <p class="muted form-note">"Total Recorded" includes every order, whatever its status. "Fees Earned" above counts Completed orders only.
    Open an order in <a href="<?= e(url('admin/orders/index.php')) ?>">Order Management</a> to see the fee charged on that order.</p>
</section>
<?php admin_page_end(); ?>
