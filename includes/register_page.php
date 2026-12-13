<?php
/**
 * Shared registration page logic and view. The calling page must set $role = 'customer' | 'runner'.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/validation.php';

if (is_logged_in()) {
    redirect(dashboard_path(current_user()['role']));
}

$isCustomer = $role === 'customer';
$errors     = [];
$general    = null;
$old        = ['name' => '', 'student_id' => '', 'email' => '', 'phone' => '', 'gender' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($old as $k => $_) {
        $old[$k] = trim((string) ($_POST[$k] ?? ''));
    }
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $general = 'Your session has expired. Please try again.';
    } else {
        [$errors, $clean] = validate_registration($_POST);
        if (!$errors) {
            $result = register_account($role, $clean);
            if ($result['ok']) {
                flash_set('success', $role === 'runner'
                    ? 'Registration successful! You can now log in. Your runner account is Inactive until your subscription payment is approved by the admin.'
                    : 'Registration successful! You can now log in.');
                redirect('auth/login.php?role=' . $role);
            }
            $errors  = $result['errors'];
            $general = $result['general'];
        }
    }
}

$pageTitle = $isCustomer ? 'Customer Sign Up' : 'Runner Sign Up';
$bodyClass = 'auth-page';
require __DIR__ . '/header.php';
?>
<main class="auth-shell">
  <?php require __DIR__ . '/auth_brand.php'; ?>
  <section class="auth-card-wrap">
    <div class="auth-card auth-card-wide">
      <div class="mobile-logo"><?= logo_html('dark') ?></div>
      <h1><?= $isCustomer ? 'Create your customer account' : 'Become a SettleJe runner' ?></h1>
      <p class="muted"><?= $isCustomer
          ? 'Order essential items from student runners on campus.'
          : 'Register to deliver items for fellow students. New runners start Offline and Inactive until the subscription is approved.' ?></p>

      <?php if ($general) echo alert('error', $general); ?>

      <form method="post" action="" novalidate data-validate>
        <?= csrf_field() ?>
        <div class="field">
          <label for="name">Full name</label>
          <input type="text" id="name" name="name" value="<?= e($old['name']) ?>" maxlength="100" autocomplete="name" required
                 data-capitalize
                 data-required-msg="Full name is required."
                 data-pattern="^(?=.*\p{L})[\p{L}\p{M}' .@/-]{2,100}$"
                 data-pattern-msg="Please enter a valid full name (letters, 2-100 characters).">
          <?= field_error($errors, 'name') ?>
        </div>
        <div class="grid-2">
          <div class="field">
            <label for="student_id">Student ID</label>
            <input type="text" id="student_id" name="student_id" value="<?= e($old['student_id']) ?>" maxlength="20" inputmode="numeric" placeholder="e.g. 311678" required
                   data-required-msg="Student ID is required."
                   data-pattern="^[0-9]{1,6}$"
                   data-pattern-msg="Please enter a valid student ID (maximum 6 digits).">
            <small class="hint">Numbers only, maximum 6 digits.</small>
            <?= field_error($errors, 'student_id') ?>
          </div>
          <div class="field">
            <label for="phone">Phone number</label>
            <input type="tel" id="phone" name="phone" value="<?= e($old['phone']) ?>" maxlength="20" placeholder="011-12345678" autocomplete="tel" required
                   data-required-msg="Phone number is required."
                   data-pattern="^[0-9]{3}-[0-9]{7,9}$"
                   data-pattern-msg="Phone number must contain 10-12 digits and follow the format 011-12345678.">
            <small class="hint">Format: 011-12345678 (10-12 digits).</small>
            <?= field_error($errors, 'phone') ?>
          </div>
        </div>
        <div class="field">
          <label for="email">Email</label>
          <input type="email" id="email" name="email" value="<?= e($old['email']) ?>" maxlength="150" autocomplete="email" required
                 data-required-msg="Email is required.">
          <?= field_error($errors, 'email') ?>
        </div>
        <div class="field">
          <label for="gender">Gender</label>
          <select id="gender" name="gender" required data-required-msg="Please select your gender.">
            <option value="">Select gender</option>
            <?php foreach (REGISTRATION_GENDERS as $g): ?>
              <option value="<?= e($g) ?>" <?= $old['gender'] === $g ? 'selected' : '' ?>><?= e($g) ?></option>
            <?php endforeach; ?>
          </select>
          <?= field_error($errors, 'gender') ?>
        </div>
        <div class="field">
          <label for="password">Password</label>
          <div class="input-group">
            <input type="password" id="password" name="password" autocomplete="new-password" maxlength="72" data-strength="pw-hint" required
                   data-password-rule data-required-msg="Password is required.">
            <button type="button" class="toggle-pw" data-toggle-password="password" aria-pressed="false">Show</button>
          </div>
          <small class="hint" id="pw-hint">At least 8 characters with uppercase, lowercase and a number.</small>
          <?= field_error($errors, 'password') ?>
        </div>
        <div class="field">
          <label for="confirm_password">Confirm password</label>
          <div class="input-group">
            <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" maxlength="72" data-match="password" required
                   data-required-msg="Please confirm your password.">
            <button type="button" class="toggle-pw" data-toggle-password="confirm_password" aria-pressed="false">Show</button>
          </div>
          <?= field_error($errors, 'confirm_password') ?>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Create account</button>
      </form>

      <p class="switch-link">Already have an account? <a href="<?= e(url('auth/login.php?role=' . $role)) ?>">Log in</a></p>
      <p class="switch-link small"><?= $isCustomer
          ? 'Want to deliver instead? <a href="' . e(url('auth/runner_register.php')) . '">Register as a runner</a>'
          : 'Need items delivered? <a href="' . e(url('auth/customer_register.php')) . '">Register as a customer</a>' ?></p>
    </div>
  </section>
</main>
<?php require __DIR__ . '/footer.php'; ?>
