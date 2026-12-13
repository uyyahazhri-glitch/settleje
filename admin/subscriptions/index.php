<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/../../includes/admin_layout.php';
require_once __DIR__ . '/../../includes/subscription_admin.php';

$user    = require_role('admin');
$filters = sub_filters($_GET);

$stats = ['total' => 0, 'paid' => 0, 'unpaid' => 0, 'collected' => 0.0] + array_fill_keys(SUB_STATUSES, 0);
$rows = [];
$total = 0;
$pages = 1;
$dbError = null;

try {
    $pdo = db();
    $stats = sub_stats($pdo);
    [$rows, $total, $page, $pages] = sub_fetch_page($pdo, $filters);
    $filters['page'] = $page;
} catch (PDOException $ex) {
    error_log('SettleJe subscription list error: ' . $ex->getMessage());
    $dbError = 'Unable to load subscription records right now. Please try again later.';
}

$feeInfo  = ['available' => false, 'fee' => null, 'updated_at' => null, 'updated_by' => null];
$feeError = null;
$feeInput = '';
if (isset($pdo)) {
    $feeInfo = sub_fee_current($pdo);
}
$instrError = null;
$instr = ['bank_name' => null, 'account_holder_name' => null, 'bank_account_number' => null, 'duitnow_qr_path' => null, 'configured' => false];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($pdo) && ($_POST['form'] ?? '') === 'instructions') {
    // Payment instructions (bank details + DuitNow QR) shown to runners on their Subscription page.
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $instrError = 'Your session has expired. Please try again.';
    } else {
        $res = rs_instructions_save($pdo, (int) $user['id'], $_POST, $_FILES['duitnow_qr'] ?? null);
        if ($res['ok']) {
            flash_set('success', $res['message']);
            redirect('admin/subscriptions/index.php#payment-instructions');
        }
        $instrError = $res['error'];
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($pdo)) {
    $feeInput = trim((string) ($_POST['new_fee'] ?? ''));
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $feeError = 'Your session has expired. Please try again.';
    } else {
        $result = sub_fee_update($pdo, (string) ($_POST['new_fee'] ?? ''), (int) $user['id']);
        if ($result['ok']) {
            flash_set($result['unchanged'] ? 'info' : 'success',
                $result['unchanged']
                    ? 'No changes were made. The subscription fee is already RM ' . $result['fee'] . '.'
                    : 'Subscription fee updated to RM ' . $result['fee'] . '. New subscriptions will use this fee; existing subscriptions keep their original amount.');
            redirect('admin/subscriptions/index.php#fee-configuration');
        }
        $feeError = $result['error'];
    }
}

$pendingProofs = isset($pdo) ? rs_pending_count($pdo) : 0;
if (isset($pdo)) {
    $instr = rs_instructions($pdo);
}
$isFiltered = $filters['proof'] !== '' || $filters['q'] !== '' || $filters['status'] !== '' || $filters['payment'] !== '' || $filters['period'] !== '';
$perPage    = SUB_PER_PAGE;
$firstNo    = ($filters['page'] - 1) * $perPage;
$showFrom   = $total === 0 ? 0 : $firstNo + 1;
$showTo     = $firstNo + count($rows);

admin_page_start($user, 'Subscription Fee Management', 'subscriptions',
    [['Dashboard', 'admin/dashboard.php'], ['Subscription Fee Management', null]],
    'Monitor runner subscriptions and subscription payments.');

if ($dbError) {
    echo alert('error', $dbError);
}
if ($pendingProofs > 0): ?>
<div class="alert alert-info" role="status" id="pending-banner">
  <strong><?= e((string) $pendingProofs) ?> subscription payment<?= $pendingProofs === 1 ? '' : 's' ?></strong> awaiting verification.
  <a href="<?= e(sub_list_url($filters, ['proof' => 'Submitted', 'page' => 1])) ?>">Review now</a>
</div>
<?php endif; ?>
<section class="stat-grid" aria-label="Subscription statistics">
  <article class="stat-card ">
    <span class="stat-icon"><?= admin_icon('orders') ?></span>
    <div><p class="stat-label">Total Subscriptions</p><p class="stat-value"><?= e((string) $stats['total']) ?></p></div>
  </article>
  <article class="stat-card stat-new">
    <span class="stat-icon"><?= admin_icon('calplus') ?></span>
    <div><p class="stat-label">Pending Subscriptions</p><p class="stat-value"><?= e((string) $stats['Pending']) ?></p></div>
  </article>
  <article class="stat-card stat-active">
    <span class="stat-icon"><?= admin_icon('checkc') ?></span>
    <div><p class="stat-label">Active Subscriptions</p><p class="stat-value"><?= e((string) $stats['Active']) ?></p></div>
  </article>
  <article class="stat-card stat-inactive">
    <span class="stat-icon"><?= admin_icon('calplus') ?></span>
    <div><p class="stat-label">Expired Subscriptions</p><p class="stat-value"><?= e((string) $stats['Expired']) ?></p></div>
  </article>
  <article class="stat-card stat-inactive">
    <span class="stat-icon"><?= admin_icon('ban') ?></span>
    <div><p class="stat-label">Cancelled Subscriptions</p><p class="stat-value"><?= e((string) $stats['Cancelled']) ?></p></div>
  </article>
  <article class="stat-card stat-active">
    <span class="stat-icon"><?= admin_icon('checkc') ?></span>
    <div><p class="stat-label">Paid Subscriptions</p><p class="stat-value"><?= e((string) $stats['paid']) ?></p></div>
  </article>
  <article class="stat-card stat-new">
    <span class="stat-icon"><?= admin_icon('tag') ?></span>
    <div><p class="stat-label">Unpaid Subscriptions</p><p class="stat-value"><?= e((string) $stats['unpaid']) ?></p></div>
  </article>
  <article class="stat-card stat-active">
    <span class="stat-icon"><?= admin_icon('chart') ?></span>
    <div><p class="stat-label">Total Subscription Fee Collected</p><p class="stat-value"><?= e(order_money($stats['collected'])) ?></p></div>
  </article>
</section>

<section class="panel" id="fee-configuration">
  <h2 class="panel-title">Subscription Fee Configuration</h2>
<?php if (!$feeInfo['available']): ?>
  <div class="alert alert-info" role="status">
    The subscription fee setting could not be read. Check that the <code>subscription_fee_settings</code> table exists in <code>settleje_db</code>.
  </div>
<?php else: ?>
  <p class="muted">Changing the fee affects <strong>new subscriptions only</strong>. Existing subscription records keep the <code>amount</code> they were created with.</p>
  <?php if ($feeError): ?><?= alert('error', $feeError) ?><?php endif; ?>
  <p><span class="muted">Current Subscription Fee</span><br>
     <strong style="font-size:1.6rem"><?= $feeInfo['fee'] === null ? 'Not set' : e(order_money($feeInfo['fee'])) ?></strong>
     <?php if ($feeInfo['updated_at'] !== null): ?>
       <br><small class="muted">Last updated <?= e(customer_format_date($feeInfo['updated_at'], true)) ?><?= $feeInfo['updated_by'] !== null ? ' by ' . e($feeInfo['updated_by']) : '' ?>.</small>
     <?php endif; ?></p>
  <form method="post" action="<?= e(url('admin/subscriptions/index.php')) ?>#fee-configuration" novalidate
        data-confirm-message="Change the subscription fee for new subscriptions? Existing subscriptions will keep their current amount.">
    <?= csrf_field() ?>
    <div class="field">
      <label for="new_fee">New Subscription Fee (RM)</label>
      <input type="text" id="new_fee" name="new_fee" value="<?= e($feeInput) ?>" inputmode="decimal" maxlength="9" required placeholder="e.g. 10.00">
    </div>
    <div class="form-actions">
      <button type="submit" class="btn btn-primary">Save Changes</button>
    </div>
  </form>
<?php endif; ?>
</section>


<section class="panel" id="payment-instructions">
  <h2 class="panel-title">Payment Instructions for Runners</h2>
  <p class="muted">Shown on every runner's Subscription page. Only enter real details: nothing is filled in for you. Runners pay by bank transfer or DuitNow QR.</p>
  <?php if ($instrError): ?><?= alert('error', $instrError) ?><?php endif; ?>
  <form method="post" action="<?= e(url('admin/subscriptions/index.php')) ?>#payment-instructions" enctype="multipart/form-data" novalidate
        data-confirm-message="Save these payment instructions? Runners will see them on their Subscription page.">
    <?= csrf_field() ?><input type="hidden" name="form" value="instructions">
    <div class="grid-2">
      <div class="field"><label for="bank_name">Bank Name</label>
        <input type="text" id="bank_name" name="bank_name" maxlength="100" value="<?= e($_POST['bank_name'] ?? (string) $instr['bank_name']) ?>"></div>
      <div class="field"><label for="account_holder_name">Account Holder Name</label>
        <input type="text" id="account_holder_name" name="account_holder_name" maxlength="150" value="<?= e($_POST['account_holder_name'] ?? (string) $instr['account_holder_name']) ?>"></div>
    </div>
    <div class="field"><label for="bank_account_number">Bank Account Number</label>
      <input type="text" id="bank_account_number" name="bank_account_number" maxlength="30" inputmode="numeric" value="<?= e($_POST['bank_account_number'] ?? (string) $instr['bank_account_number']) ?>"></div>
    <div class="field"><label for="duitnow_qr">DuitNow QR image (optional, JPG or PNG, up to 3 MB)</label>
      <input type="file" id="duitnow_qr" name="duitnow_qr" accept="image/jpeg,image/png,.jpg,.jpeg,.png">
      <?php if ($instr['duitnow_qr_path'] !== null): ?>
        <small class="hint">Current QR: <a href="<?= e(url('admin/subscriptions/file.php?type=qr')) ?>" target="_blank" rel="noopener">view</a>. Choosing a new file replaces it.</small>
      <?php endif; ?></div>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Save Payment Instructions</button></div>
  </form>
</section>

<section class="panel">
  <form method="get" action="<?= e(url('admin/subscriptions/index.php')) ?>" class="filter-bar" data-filter-form>
    <div class="search-box">
      <?= admin_icon('search') ?>
      <input type="search" name="q" value="<?= e($filters['q']) ?>" maxlength="100"
             placeholder="Search subscription ID, runner ID, runner name" title="Search by subscription ID, runner ID or runner name" aria-label="Search subscriptions">
    </div>
    <label class="filter-field"><span>Subscription Status</span>
      <select name="status" data-autosubmit>
        <option value="">All</option>
        <?php foreach (SUB_STATUSES as $st): ?>
          <option value="<?= e($st) ?>" <?= $filters['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="filter-field"><span>Payment Status</span>
      <select name="payment" data-autosubmit>
        <option value="">All</option>
        <?php foreach (SUB_PAYMENT_STATUSES as $ps): ?>
          <option value="<?= e($ps) ?>" <?= $filters['payment'] === $ps ? 'selected' : '' ?>><?= e($ps) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="filter-field"><span>Payment Proof</span>
      <select name="proof" data-autosubmit>
        <option value="">All</option>
        <?php foreach (SUB_PROOF_FILTERS as $key => $label): ?>
          <option value="<?= e($key) ?>" <?= $filters['proof'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="filter-field"><span>Start Date</span>
      <select name="period" data-autosubmit>
        <option value="">All</option>
        <?php foreach (SUB_PERIODS as $key => $label): ?>
          <option value="<?= e($key) ?>" <?= $filters['period'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <div class="filter-actions">
      <button type="submit" class="btn btn-primary btn-sm">Search</button>
      <a class="btn btn-outline btn-sm" href="<?= e(url('admin/subscriptions/index.php')) ?>">Reset Filters</a>
    </div>
  </form>

  <div class="table-meta">
    <p>
      <?php if ($total === 0): ?>
        No subscription records<?= $isFiltered ? ' match the current search or filters' : '' ?>.
      <?php else: ?>
        Showing <strong><?= e((string) $showFrom) ?>–<?= e((string) $showTo) ?></strong> of
        <strong><?= e((string) $total) ?></strong> subscription record<?= $total === 1 ? '' : 's' ?><?= $isFiltered ? ' (filtered)' : '' ?>
      <?php endif; ?>
    </p>
  </div>

  <?php if ($rows): ?>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>Subscription ID</th><th>Runner ID</th><th>Runner Name</th><th>Amount</th><th>Start Date</th><th>End Date</th>
          <th>Subscription Status</th><th>Payment Status</th><th>Payment Date</th><th>Payment Proof</th><th>Created At</th><th>Updated At</th><th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $row):
            $id = (int) $row['subscription_id'];
            ?>
        <tr>
          <td data-label="Subscription ID">#<?= e((string) $id) ?></td>
          <td data-label="Runner ID"><?= e((string) (int) $row['runner_id']) ?></td>
          <td data-label="Runner Name" class="cell-name"><?= e($row['runner_name']) ?></td>
          <td data-label="Amount"><?= e(order_money($row['amount'])) ?></td>
          <td data-label="Start Date"><?= e(sub_format_date($row['start_date'])) ?></td>
          <td data-label="End Date"><?= e(sub_format_date($row['end_date'])) ?></td>
          <td data-label="Subscription Status"><?= sub_status_badge($row['subscription_status']) ?></td>
          <td data-label="Payment Status"><?= sub_payment_badge($row['payment_status']) ?></td>
          <td data-label="Payment Date"><?= $row['payment_date'] !== null ? e(sub_format_date($row['payment_date'], true)) : '<span class="muted-dash">—</span>' ?></td>
          <td data-label="Payment Proof"><?= sub_proof_cell($row) ?></td>
          <td data-label="Created At"><?= e(sub_format_date($row['created_at'], true)) ?></td>
          <td data-label="Updated At"><?= e(sub_format_date($row['updated_at'], true)) ?></td>
          <td data-label="Action" class="cell-actions">
            <a class="btn-icon" href="<?= e(url('admin/subscriptions/view.php?id=' . $id)) ?>" title="View details"><?= admin_icon('eye') ?><span>View</span></a>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <nav class="pagination" aria-label="Subscription pages">
    <?php if ($filters['page'] > 1): ?>
      <a class="btn btn-outline btn-sm" href="<?= e(sub_list_url($filters, ['page' => $filters['page'] - 1])) ?>"><?= admin_icon('back') ?> Previous</a>
    <?php else: ?>
      <span class="btn btn-outline btn-sm is-disabled" aria-disabled="true"><?= admin_icon('back') ?> Previous</span>
    <?php endif; ?>
    <span class="page-info">Page <?= e((string) $filters['page']) ?> of <?= e((string) $pages) ?></span>
    <?php if ($filters['page'] < $pages): ?>
      <a class="btn btn-outline btn-sm" href="<?= e(sub_list_url($filters, ['page' => $filters['page'] + 1])) ?>">Next <?= admin_icon('next') ?></a>
    <?php else: ?>
      <span class="btn btn-outline btn-sm is-disabled" aria-disabled="true">Next <?= admin_icon('next') ?></span>
    <?php endif; ?>
  </nav>
  <?php elseif (!$dbError): ?>
  <div class="empty-state">
    <p><?= $isFiltered ? 'No subscriptions match your search or filters.' : 'No subscription records exist yet.' ?></p>
    <?php if ($isFiltered): ?><a class="btn btn-outline btn-sm" href="<?= e(url('admin/subscriptions/index.php')) ?>">Reset Filters</a><?php endif; ?>
  </div>
  <?php endif; ?>
</section>

<?php admin_page_end(); ?>
