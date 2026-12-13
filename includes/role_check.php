<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

/** Redirects to login when there is no authenticated session. Returns the session user. */
function require_login(): array
{
    // Prevent the browser from showing protected pages from cache after logout (Back button).
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    if (!is_logged_in()) {
        flash_set('error', 'Please log in to continue.');
        redirect('auth/login.php');
    }
    // Expire due subscriptions (and deactivate runners without a valid one) on every authenticated request.
    require_once __DIR__ . '/runner_subscription.php';
    rs_expire_due_safe();
    return current_user();
}

/** Server-side authorisation: only the given role may continue; everyone else gets HTTP 403. */
function require_role(string $role): array
{
    $user = require_login();
    if ($user['role'] !== $role) {
        http_response_code(403);
        $pageTitle = 'Access denied';
        $bodyClass = 'plain-page';
        require __DIR__ . '/header.php';
        echo '<main class="center-card"><div class="auth-card">'
            . logo_html('dark')
            . '<h1>Access denied</h1>'
            . '<p class="muted">Your account does not have permission to view this page.</p>'
            . '<a class="btn btn-primary btn-block" href="' . e(url(dashboard_path($user['role']))) . '">Go to my dashboard</a>'
            . '</div></main>';
        require __DIR__ . '/footer.php';
        exit;
    }
    return $user;
}
