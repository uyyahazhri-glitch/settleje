<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

// Logout is POST + CSRF protected so other sites cannot log a user out.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify($_POST['csrf_token'] ?? null)) {
    logout_user();
    flash_set('success', 'You have been logged out.');
}
redirect('auth/login.php');
