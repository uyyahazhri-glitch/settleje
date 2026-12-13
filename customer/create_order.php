<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/customer_layout.php';
require_once __DIR__ . '/../includes/customer_order.php';

$user       = require_role('customer');
$customerId = (int) $user['id'];

$fields = co_empty_fields();
$errors = [];
$runner = null;          // the selected runner, fresh from the database (null = cannot order yet)
$problem = '';           // why the form is not shown
$fees = [];
$contact = ['name' => '', 'phone_number' => '', 'email' => ''];
$dbError = null;

try {
    $pdo = db();
    $check = cr_revalidate_selection($pdo, $customerId);          // exists + Active + Online, checked now
    if ($check['ok']) {
        $runner = $check['runner'];
    } else {
        $problem = $check['message'];
    }
    foreach (FEE_CATEGORIES as $cat) {
        $fees[$cat] = fee_rate_for_category($pdo, $cat);
    }
    $contact = co_contact($pdo, $customerId);

    $draft = co_draft($customerId);
    if ($draft) {
        $fields = array_merge($fields, $draft['fields']);          // "Back" and a later visit keep what was typed
    }
    if ($runner && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!csrf_verify($_POST['csrf_token'] ?? null)) {
            flash_set('error', 'Your session has expired. Please try again.');
            redirect('customer/create_order.php');
        }
        [$clean, $errors] = co_validate($_POST);
        $fields = $clean;
        if (!$errors && $fees[$clean['delivery_category']] === null) {
            $errors['delivery_category'] = 'The delivery fee for this category is not available right now. Please choose another category or try later.';
        }
        if (!$errors) {
            co_save_draft($customerId, $clean);                    // saved in the session only - no order yet
            redirect('customer/review_order.php');
        }
    }
} catch (PDOException $ex) {
    error_log('SettleJe create order page error: ' . $ex->getMessage());
    $dbError = 'Unable to load the order form right now. Please try again later.';
}

$val = static fn (string $k): string => e((string) ($fields[$k] ?? ''));
$err = static fn (string $k): string => isset($errors[$k]) ? '<small class="field-error" role="alert">' . e($errors[$k]) . '</small>' : '';

customer_page_start($user, 'Create Order', 'create-order', '', 0);
?>
<div class="page-head">
  <h1>Create Order</h1>
  <p class="muted">Tell your runner what you need delivered. You can review everything before it is sent.</p>
</div>
<?php if ($dbError) { echo alert('error', $dbError); } ?>

<?php if (!$dbError && $runner === null): ?>
<section class="panel">
  <div class="empty-state">
    <p><strong><?= e($problem !== '' ? $problem : 'Please select a runner first.') ?></strong></p>
    <a class="btn btn-primary btn-sm" href="<?= e(url('customer/select_runner.php')) ?>">Select Runner</a>
  </div>
</section>
<?php elseif ($runner !== null): ?>
<section class="panel order-runner">
  <span class="runner-avatar" aria-hidden="true"><?= e(admin_initials($runner['name'])) ?></span>
  <div>
    <p class="sel-eyebrow">Your selected runner</p>
    <h2 class="sel-name"><?= e($runner['name']) ?> <?= runner_availability_badge($runner['availability']) ?></h2>
  </div>
  <a class="btn btn-outline btn-sm" href="<?= e(url('customer/select_runner.php')) ?>">Change runner</a>
</section>

<form method="post" action="<?= e(url('customer/create_order.php')) ?>" class="panel order-form" novalidate>
  <?= csrf_field() ?>
  <?php if ($errors): ?><div class="alert alert-error" role="alert">Please fix the highlighted fields below.</div><?php endif; ?>

  <fieldset class="field">
    <legend>Delivery category <span class="req">*</span></legend>
    <div class="cat-options">
      <?php foreach (FEE_CATEGORIES as $cat): ?>
      <label class="cat-option">
        <input type="radio" name="delivery_category" value="<?= e($cat) ?>" <?= $fields['delivery_category'] === $cat ? 'checked' : '' ?> <?= $fees[$cat] === null ? 'disabled' : '' ?>>
        <span><strong><?= e($cat) ?></strong><small><?= $fees[$cat] === null ? 'Fee not available' : 'Delivery fee RM ' . e($fees[$cat]) ?></small></span>
      </label>
      <?php endforeach; ?>
    </div>
    <?= $err('delivery_category') ?>
  </fieldset>

  <div class="order-grid">
    <div class="field wide">
      <label for="item_name">Item name <span class="req">*</span></label>
      <input type="text" id="item_name" name="item_name" maxlength="<?= CO_MAX_ITEM_NAME ?>" value="<?= $val('item_name') ?>" placeholder="e.g. Chicken rice (less spicy)" class="<?= isset($errors['item_name']) ? 'invalid' : '' ?>">
      <?= $err('item_name') ?>
    </div>
    <div class="field">
      <label for="quantity">Quantity <span class="req">*</span></label>
      <input type="number" id="quantity" name="quantity" min="1" max="<?= CO_MAX_QUANTITY ?>" step="1" inputmode="numeric" value="<?= $val('quantity') ?>" class="<?= isset($errors['quantity']) ? 'invalid' : '' ?>">
      <?= $err('quantity') ?>
    </div>
    <div class="field wide">
      <label for="item_details">Item description <small class="muted">(optional)</small></label>
      <textarea id="item_details" name="item_details" rows="3" maxlength="<?= CO_MAX_DETAILS ?>" placeholder="Brand, size, flavour, anything that helps the runner find the right item"><?= $val('item_details') ?></textarea>
      <?= $err('item_details') ?>
    </div>
    <div class="field">
      <label for="pickup_location">Pickup location <span class="req">*</span></label>
      <input type="text" id="pickup_location" name="pickup_location" maxlength="<?= CO_MAX_PICKUP ?>" value="<?= $val('pickup_location') ?>" placeholder="Where should the runner buy / collect it?" class="<?= isset($errors['pickup_location']) ? 'invalid' : '' ?>">
      <?= $err('pickup_location') ?>
    </div>
    <div class="field">
      <label for="delivery_location">Delivery location <span class="req">*</span></label>
      <input type="text" id="delivery_location" name="delivery_location" maxlength="<?= CO_MAX_DELIVERY ?>" value="<?= $val('delivery_location') ?>" placeholder="e.g. Block C, Room 214" class="<?= isset($errors['delivery_location']) ? 'invalid' : '' ?>">
      <?= $err('delivery_location') ?>
    </div>
    <div class="field wide">
      <label for="instructions">Additional instructions <small class="muted">(optional)</small></label>
      <textarea id="instructions" name="instructions" rows="2" maxlength="<?= CO_MAX_INSTRUCTIONS ?>" placeholder="e.g. Call me when you arrive"><?= $val('instructions') ?></textarea>
      <?= $err('instructions') ?>
    </div>
  </div>

  <div class="contact-box">
    <p class="sel-eyebrow">Your contact details <span class="muted">(from your account, shared with your runner for this delivery)</span></p>
    <p><strong><?= e($contact['name']) ?></strong> · <?= e($contact['phone_number']) ?> · <?= e($contact['email']) ?></p>
  </div>

  <div class="form-actions order-actions">
    <a class="btn btn-outline" href="<?= e(url('customer/select_runner.php')) ?>">Back to Select Runner</a>
    <button type="submit" class="btn btn-primary">Review Order</button>
  </div>
</form>
<?php endif; ?>
<?php customer_page_end(); ?>
