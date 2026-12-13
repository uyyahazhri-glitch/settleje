<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if (is_logged_in()) {
    redirect(dashboard_path(current_user()['role']));
}

/*
 * Phase 1: interface only. The existing database has no password-reset token storage and no
 * email service is configured, so this page validates input but does NOT send any email.
 */
$error     = null;
$notice    = null;
$email     = '';
$role      = 'customer';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role  = (string) ($_POST['role'] ?? '');
    $email = trim((string) ($_POST['email'] ?? ''));

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $error = 'Your session has expired. Please refresh the page and try again.';
    } elseif (!isset(ROLE_CONFIG[$role])) {
        $error = 'Please select a valid account role.';
    } elseif ($email === '') {
        $error = 'Please enter your email.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $notice = 'Email-based password recovery is not available yet, so no email has been sent. '
                . 'Please contact the SettleJe administrator to have your password reset.';
    }
}

$pageTitle = 'Forgot Password';
$bodyClass = 'auth-page';
require __DIR__ . '/../includes/header.php';
?>
<main class="auth-shell">
  <?php require __DIR__ . '/../includes/auth_brand.php'; ?>
  <section class="auth-card-wrap">
    <div class="auth-card">
      <div class="mobile-logo"><?= logo_html('dark') ?></div>
      <h1>Forgot your password?</h1>
      <p class="muted">Enter your email and account type. Automatic recovery is coming in a later phase.</p>

      <?php
      if ($error) echo alert('error', $error);
      if ($notice) echo alert('info', $notice);
      ?>

      <form method="post" action="" novalidate data-validate>
        <?= csrf_field() ?>
        <div class="field">
          <label for="email">Email</label>
          <input type="email" id="email" name="email" value="<?= e($email) ?>" maxlength="150" autocomplete="email" required>
          <small class="field-error" data-error-for="email"></small>
        </div>
        <div class="field">
          <label for="role">Account type</label>
          <select id="role" name="role" required>
            <?php foreach (ROLE_CONFIG as $key => $cfg): ?>
              <option value="<?= e($key) ?>" <?= $role === $key ? 'selected' : '' ?>><?= e($cfg['label']) ?></option>
            <?php endforeach; ?>
          </select>
          <small class="field-error" data-error-for="role"></small>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Submit</button>
      </form>
      <p class="switch-link"><a href="<?= e(url('auth/login.php')) ?>">&larr; Back to login</a></p>
    </div>
  </section>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
