<?php
declare(strict_types=1);

/**
 * Admins cannot edit customer information. This page is kept only so that a bookmarked or typed URL
 * receives a clear refusal (HTTP 403) instead of a form. It never reads a form submission and never writes
 * to the database. The only change an admin can make to a customer is the account status
 * (Activate / Deactivate) through update_status.php.
 */

require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/../../includes/admin_layout.php';

$user = require_role('admin');

http_response_code(403);

admin_page_start($user, 'Editing Not Available', 'customers',
    [['Dashboard', 'admin/dashboard.php'], ['Customer Management', 'admin/customers/index.php'], ['Edit', null]],
    'Customer information cannot be edited by an administrator.');
?>
<section class="panel form-panel">
  <p>Admins can view customer details and activate or deactivate customer accounts, but they cannot change a customer's information.</p>
  <div class="form-actions">
    <a class="btn btn-primary" href="<?= e(url('admin/customers/index.php')) ?>">Back to Customer Management</a>
  </div>
</section>
<?php admin_page_end(); ?>
