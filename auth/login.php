<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if (is_logged_in()) {
    redirect(dashboard_path(current_user()['role']));
}

$error = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $error = 'Your session has expired. Please refresh the page and try again.';
    } else {
        // The role is found from the account itself (e-mail + password); any "role" sent by the browser is ignored.
        $result = authenticate_any($email, (string) ($_POST['password'] ?? ''));
        if ($result['ok']) {
            login_user($result['user'], $result['role']);
            redirect(dashboard_path($result['role']));
        }
        $error = $result['error'];
    }
}

$flash     = flash_get();
$pageTitle = 'Log in';
$bodyClass = 'auth-page login-page';
$extraCss  = ['assets/css/login.css?v=' . (string) @filemtime(__DIR__ . '/../assets/css/login.css')];
require __DIR__ . '/../includes/header.php';

?>
<main class="auth-shell">
  <?php require __DIR__ . '/../includes/auth_brand.php'; ?>
  <section class="auth-card-wrap">
    <div class="auth-card">
      <div class="mobile-logo"><?= logo_html('dark') ?></div>
      <span class="login-badge" aria-hidden="true"><?= icon('user') ?></span>
      <h1>Welcome back</h1>
      <p class="muted">Log in to continue to SettleJe.</p>

      <?php
      if ($flash) echo alert($flash['type'], $flash['message']);
      if ($error) echo alert('error', $error);
      ?>

      <form method="post" action="" novalidate data-validate>
        <?= csrf_field() ?>

        <div class="field">
          <label for="email">Email</label>
          <div class="input-icon input-icon-mail">
            <input type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="email" maxlength="150" required>
          </div>
          <small class="field-error" data-error-for="email"></small>
        </div>

        <div class="field">
          <label for="password">Password</label>
          <div class="input-group">
            <input type="password" id="password" name="password" autocomplete="current-password" maxlength="72" required>
            <button type="button" class="toggle-pw" data-toggle-password="password" aria-pressed="false">Show</button>
          </div>
          <small class="field-error" data-error-for="password"></small>
        </div>

        <div class="row-end"><a href="<?= e(url('auth/forgot_password.php')) ?>">Forgot password?</a></div>
        <button type="submit" class="btn btn-primary btn-block">Log in</button>
      </form>

      <p class="switch-link">New to SettleJe?
        <a href="<?= e(url('auth/customer_register.php')) ?>">Sign up as customer</a> or
        <a href="<?= e(url('auth/runner_register.php')) ?>">as runner</a>
      </p>
    </div>
  </section>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
