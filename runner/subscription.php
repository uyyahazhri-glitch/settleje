<?php
declare(strict_types=1);

/**
 * Runner > Subscription (RM10 / 30 days). The runner is ALWAYS the logged-in runner (session); a runner or subscription id
 * sent by the browser is ignored. Available to Inactive runners too (that is how they get activated).
 * Actions (POST + CSRF): upload payment proof, renew. Neither changes account / subscription / payment status:
 * only an Admin approval does (admin/subscriptions/action.php).
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/runner_layout.php';
require_once __DIR__ . '/../includes/runner_subscription.php';
require_once __DIR__ . '/../includes/subscription_admin.php';   // sub_status_badge(), sub_payment_badge()

$user     = require_role('runner');
$runnerId = (int) $user['id'];
$self     = 'runner/subscription.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        flash_set('error', 'Your session has expired. Please try again.');
        redirect($self);
    }
    try {
        $pdo = db();
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'upload') {
            $result = rs_submit_proof($pdo, $runnerId, $_FILES['payment_proof'] ?? null);
        } elseif ($action === 'renew') {
            $result = rs_renew($pdo, $runnerId);
        } else {
            $result = ['type' => 'error', 'message' => 'Invalid request.'];
        }
    } catch (PDOException $ex) {
        error_log('SettleJe runner subscription error: ' . $ex->getMessage());
        $result = ['type' => 'error', 'message' => 'Something went wrong. Please try again.'];
    }
    flash_set($result['type'], $result['message']);
    redirect($self);
}

$runner = null; $sub = null; $history = []; $instr = null; $dbError = null; $eligible = false;
try {
    $pdo = db();
    rs_ensure_initial($pdo, $runnerId);               // runners registered before this feature get their Pending record
    $st = $pdo->prepare('SELECT account_status, availability FROM runners WHERE runner_id = :r');
    $st->execute([':r' => $runnerId]);
    $runner  = $st->fetch() ?: null;
    $history = rs_history($pdo, $runnerId);
    $sub     = $history[0] ?? null;
    $instr   = rs_instructions($pdo);
    $eligible = rs_eligibility($pdo, $runnerId)['ok'];
} catch (PDOException $ex) {
    error_log('SettleJe runner subscription load error: ' . $ex->getMessage());
    $dbError = 'Unable to load your subscription right now. Please try again later.';
}

$notices   = $dbError ? [] : rs_notices($runner, $sub, count($history) > 1);
$canUpload = $sub !== null && $sub['subscription_status'] === 'Pending' && $sub['payment_status'] === 'Unpaid' && $sub['proof_status'] !== 'Submitted';
$canRenew  = $sub !== null && in_array($sub['subscription_status'], ['Expired', 'Cancelled'], true);
$fee       = $sub !== null ? number_format((float) $sub['amount'], 2) : rs_fee(db());

runner_page_start($user, 'Subscription', 'subscription', 'Your RM ' . $fee . ' monthly runner subscription.', count($notices));
if ($dbError) {
    echo alert('error', $dbError);
}
foreach ($notices as $n) {
    echo alert($n['type'] === 'warn' ? 'error' : 'info', $n['text']);
}
if ($dbError || $sub === null) {
    runner_page_end();
    return;
}
$accountBadge = '<span class="status-badge ' . ($runner['account_status'] === 'Active' ? 'status-active' : 'status-inactive') . '">' . e($runner['account_status']) . '</span>';
?>
<section class="panel" id="subscription-info">
  <h2 class="panel-title">Subscription Information</h2>
  <dl class="detail-grid">
    <div><dt>Subscription Fee</dt><dd data-field="fee">RM <?= e($fee) ?></dd></div>
    <div><dt>Subscription Duration</dt><dd data-field="duration"><?= (int) RS_DAYS ?> Days</dd></div>
    <div><dt>Account Status</dt><dd data-field="account"><?= $accountBadge ?></dd></div>
    <div><dt>Subscription Status</dt><dd data-field="sub-status"><?= sub_status_badge($sub['subscription_status']) ?></dd></div>
    <div><dt>Payment Status</dt><dd data-field="pay-status"><?= sub_payment_badge($sub['payment_status']) ?></dd></div>
    <div><dt>Subscription Start Date</dt><dd data-field="start"><?= e(rs_date($sub['start_date'])) ?></dd></div>
    <div><dt>Subscription End Date</dt><dd data-field="end"><?= e(rs_date($sub['end_date'])) ?></dd></div>
    <div><dt>Payment Date</dt><dd data-field="pay-date"><?= e(sub_format_date($sub['payment_date'], true)) ?></dd></div>
  </dl>
  <p class="muted form-note">A subscription is valid for 30 days, counting the start date: both the start date and the end date are included. Your account stays Active only while the subscription is valid. Orders you already accepted can always be completed.</p>
<?php if ($canRenew): ?>
  <form method="post" action="<?= e(url($self)) ?>" class="inline-form" data-confirm-message="Prepare a new RM <?= e(rs_fee($pdo)) ?> subscription? Your old subscription record stays in your history.">
    <?= csrf_field() ?><input type="hidden" name="action" value="renew">
    <button type="submit" class="btn btn-primary">Renew Subscription</button>
  </form>
<?php endif; ?>
</section>

<section class="panel" id="payment-instructions">
  <h2 class="panel-title">Payment Instructions</h2>
<?php if ($instr['configured']): ?>
  <p class="muted">Pay RM <?= e($fee) ?> by bank transfer or DuitNow QR, then upload your receipt below.</p>
  <dl class="detail-grid">
    <?php if ($instr['bank_name'] !== null): ?><div><dt>Bank Name</dt><dd data-field="bank"><?= e($instr['bank_name']) ?></dd></div><?php endif; ?>
    <?php if ($instr['account_holder_name'] !== null): ?><div><dt>Account Holder Name</dt><dd data-field="holder"><?= e($instr['account_holder_name']) ?></dd></div><?php endif; ?>
    <?php if ($instr['bank_account_number'] !== null): ?><div><dt>Bank Account Number</dt><dd data-field="account-number"><?= e($instr['bank_account_number']) ?></dd></div><?php endif; ?>
  </dl>
  <?php if ($instr['duitnow_qr_path'] !== null): ?>
    <p><strong>DuitNow QR</strong></p>
    <img class="sub-qr" src="<?= e(url('runner/subscription_file.php?type=qr')) ?>" alt="DuitNow QR code for the subscription payment" width="240">
  <?php endif; ?>
<?php else: ?>
  <div class="alert alert-info" role="status">The payment details have not been set up by the administrator yet. Please check again later.</div>
<?php endif; ?>
</section>

<section class="panel" id="upload-proof">
  <h2 class="panel-title">Upload Payment Proof</h2>
<?php if ($canUpload): ?>
  <form method="post" action="<?= e(url($self)) ?>" enctype="multipart/form-data" novalidate
        data-confirm-message="Submit this payment proof for admin verification? Your account stays Inactive until the admin approves it." data-confirm-lock>
    <?= csrf_field() ?><input type="hidden" name="action" value="upload">
    <div class="field">
      <label for="payment_proof">Payment receipt or screenshot</label>
      <input type="file" id="payment_proof" name="payment_proof" accept="image/jpeg,image/png,.jpg,.jpeg,.png" required>
      <small class="hint">JPG, JPEG or PNG, up to 3 MB.</small>
    </div>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Submit Payment Proof</button></div>
  </form>
<?php elseif ($sub['subscription_status'] === 'Pending' && $sub['proof_status'] === 'Submitted'): ?>
  <p>Your subscription payment has been submitted and is awaiting admin verification.</p>
  <p class="muted">Submitted <?= e(sub_format_date($sub['proof_submitted_at'], true)) ?>. <a href="<?= e(url('runner/subscription_file.php?type=proof&id=' . (int) $sub['subscription_id'])) ?>" target="_blank" rel="noopener">View my submitted proof</a></p>
<?php else: ?>
  <p class="muted">No payment is needed right now.<?= $canRenew ? ' Click Renew Subscription above to start a new 30-day subscription.' : '' ?></p>
<?php endif; ?>
</section>

<section class="panel" id="subscription-history">
  <h2 class="panel-title">Subscription History</h2>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>ID</th><th>Amount</th><th>Start Date</th><th>End Date</th><th>Subscription</th><th>Payment</th><th>Payment Date</th></tr></thead>
      <tbody>
<?php foreach ($history as $h): ?>
        <tr data-sub="<?= (int) $h['subscription_id'] ?>">
          <td data-label="ID">#<?= (int) $h['subscription_id'] ?></td>
          <td data-label="Amount">RM <?= e(number_format((float) $h['amount'], 2)) ?></td>
          <td data-label="Start Date"><?= e(rs_date($h['start_date'])) ?></td>
          <td data-label="End Date"><?= e(rs_date($h['end_date'])) ?></td>
          <td data-label="Subscription"><?= sub_status_badge($h['subscription_status']) ?></td>
          <td data-label="Payment"><?= sub_payment_badge($h['payment_status']) ?></td>
          <td data-label="Payment Date"><?= e(sub_format_date($h['payment_date'], true)) ?></td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php runner_page_end(); ?>
