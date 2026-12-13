<?php
declare(strict_types=1);

/**
 * Admins cannot edit runner information (view-only plus Activate/Deactivate).
 * This file is kept only so that an old bookmark, a typed URL or a manually submitted form is refused safely:
 * it reads nothing from the request, never writes to the database, and redirects with a message.
 */

require_once __DIR__ . '/../../includes/role_check.php';

require_role('admin');

flash_set('error', 'Editing runner information is not allowed. Admins can only view runner details and activate or deactivate accounts.');
redirect('admin/runners/index.php');
