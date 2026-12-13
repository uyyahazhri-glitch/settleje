<?php
declare(strict_types=1);

/**
 * Shared Runner Module shell (sidebar, top bar, flash message). It reuses the admin shell's CSS and icons so the
 * runner pages look like the rest of SettleJe, and does not change any admin file.
 * Usage in a runner page, AFTER require_role('runner'):
 *     runner_page_start($user, 'Runner Dashboard', 'dashboard', 'Subtitle', $notificationCount);
 *     ... page content ...
 *     runner_page_end();
 */

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/admin_layout.php';     // admin_icon(), admin_initials() (functions only)
require_once __DIR__ . '/runner_notices.php';   // runner_bell_count(): the same count on every runner page

/** Runner-only icons first, then the shared admin icons. */
function runner_icon(string $name): string
{
    $own = [
        'power'    => '<path d="M12 3v8"/><path d="M6.4 6.6a8 8 0 1011.2 0"/>',
        'inbox'    => '<path d="M3 13l3-8h12l3 8v6H3v-6z"/><path d="M3 13h5l1 3h6l1-3h5"/>',
        'receipt'  => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z"/><path d="M9 8h6M9 12h6"/>',
        'truck'    => '<path d="M2 6h11v10H2zM13 9h4l4 4v3h-8"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
        'wallet'   => '<path d="M3 7h16a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V7z"/><path d="M3 7l12-3v3M17 14h2"/>',
        'bell'     => '<path d="M6 16V11a6 6 0 0112 0v5l2 2H4l2-2z"/><path d="M10 21h4"/>',
        'bag'      => '<path d="M5 8h14l-1 12H6L5 8z"/><path d="M9 8V6a3 3 0 016 0v2"/>',
        'star'     => '<path d="M12 3l2.7 5.6 6.1.8-4.4 4.3 1 6.1L12 17l-5.4 2.8 1-6.1L3.2 9.4l6.1-.8L12 3z"/>',
        'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6.5 8-6.5s8 2.5 8 6.5"/>',
        'mail'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
        'phone'    => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2z"/>',
        'id'       => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.5-1.6 1.8-2.3 3-2.3s2.5.7 3 2.3M14 10h4M14 14h3"/>',
        'check'    => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
    ];
    if (isset($own[$name])) {
        return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $own[$name] . '</svg>';
    }
    return admin_icon($name);
}

/** Planned Runner Module navigation. href = null means "coming soon" (not built yet). */
function runner_nav_items(): array
{
    return [
        ['key' => 'dashboard',    'label' => 'Dashboard',             'icon' => 'home',    'href' => 'runner/dashboard.php'],
        ['key' => 'requests',     'label' => 'Incoming Requests',     'icon' => 'inbox',   'href' => 'runner/incoming_requests.php'],
        ['key' => 'active',       'label' => 'Active Orders',         'icon' => 'bag',     'href' => 'runner/active_orders.php'],
        ['key' => 'chatbox',      'label' => 'Chatbox',               'icon' => 'chat',    'href' => 'runner/chatbox.php'],
        ['key' => 'income',       'label' => 'Income Reports',        'icon' => 'chart',   'href' => 'runner/income_reports.php'],
        ['key' => 'feedback',     'label' => 'Feedback',              'icon' => 'star',    'href' => 'runner/feedback.php'],
        ['key' => 'subscription', 'label' => 'Subscription',          'icon' => 'card',    'href' => 'runner/subscription.php'],
        ['key' => 'system-report','label' => 'System Report',         'icon' => 'report',  'href' => 'runner/system_report.php'],
    ];
}

function runner_page_start(array $user, string $title, string $activeNav, string $subtitle = '', int $notificationCount = 0, string $headAction = ''): void
{
    // $notificationCount is kept only so older calls still work; the number always comes from runner_bell_count().
    $notificationCount = runner_bell_count((int) $user['id']);
    // Variables read by includes/header.php
    $pageTitle = $title;
    $bodyClass = 'admin-body runner-body';
    $extraCss  = array_map('runner_versioned', ['assets/css/admin.css', 'assets/css/runner.css', 'assets/css/chat.css', 'assets/css/system_report.css']);
    require __DIR__ . '/header.php';
    ?>
<div class="admin-shell">
  <aside class="admin-sidebar" id="admin-sidebar" aria-label="Runner navigation">
    <div class="sidebar-brand">
      <?= logo_html('light') ?>
      <button type="button" class="sidebar-close" data-sidebar-close aria-label="Close menu"><?= runner_icon('close') ?></button>
    </div>
    <nav class="sidebar-nav">
      <?php foreach (runner_nav_items() as $item): ?>
        <?php if ($item['href'] !== null): ?>
          <a class="nav-link<?= $item['key'] === $activeNav ? ' is-active' : '' ?>"
             href="<?= e(url($item['href'])) ?>"<?= $item['key'] === $activeNav ? ' aria-current="page"' : '' ?>>
            <?= runner_icon($item['icon']) ?><span><?= e($item['label']) ?></span>
          </a>
        <?php else: ?>
          <span class="nav-link is-disabled" aria-disabled="true" title="Coming soon">
            <?= runner_icon($item['icon']) ?><span><?= e($item['label']) ?></span><em class="soon">Soon</em>
          </span>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">SettleJe Runner Panel</div>
  </aside>
  <div class="admin-overlay" data-sidebar-close></div>

  <div class="admin-main">
    <header class="admin-topbar">
      <button type="button" class="sidebar-toggle" data-sidebar-open aria-controls="admin-sidebar" aria-label="Open menu"><?= runner_icon('menu') ?></button>
      <div class="topbar-title">Runner Panel</div>
      <div class="topbar-user">
        <a class="notify-link" href="<?= e(url('runner/chatbox.php')) ?>" aria-label="Chatbox (order chats)" title="Chatbox"><?= runner_icon('chat') ?></a>
        <a class="notify-link" href="<?= e(url('runner/dashboard.php#notifications')) ?>" aria-label="Notifications: <?= e((string) $notificationCount) ?> unread" data-notify-link>
          <?= runner_icon('bell') ?>
          <?php if ($notificationCount > 0): ?><span class="notify-count" data-notify-count><?= e((string) $notificationCount) ?></span><?php endif; ?>
        </a>
        <span class="avatar" aria-hidden="true"><?= e(admin_initials($user['name'])) ?></span>
        <span class="user-meta">
          <strong><?= e($user['name']) ?></strong>
          <small><?= e($user['email']) ?></small>
        </span>
        <form method="post" action="<?= e(url('auth/logout.php')) ?>">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-outline btn-sm"><?= runner_icon('logout') ?> Log out</button>
        </form>
      </div>
    </header>

    <main class="admin-content">
      <div class="page-head<?= $headAction !== '' ? ' page-head-row' : '' ?>">
        <div>
          <h1><?= e($title) ?></h1>
          <?php if ($subtitle !== ''): ?><p class="muted"><?= e($subtitle) ?></p><?php endif; ?>
        </div>
        <?php if ($headAction !== ''): ?><div class="page-head-action"><?= $headAction /* trusted HTML built by the page */ ?></div><?php endif; ?>
      </div>
      <?php
      $flash = flash_get();
      if ($flash) {
          echo alert($flash['type'], $flash['message']);
      }
}

/** Adds ?v=<last-changed time> so the browser re-downloads a CSS/JS file after an update instead of using an old cached copy. */
function runner_versioned(string $path): string
{
    $file = __DIR__ . '/../' . $path;
    return is_file($file) ? $path . '?v=' . filemtime($file) : $path;
}

function runner_page_end(string ...$moreJs): void
{
    $extraJs = array_map('runner_versioned', array_merge(['assets/js/admin.js'], $moreJs));   // sidebar open/close; read by includes/footer.php
    ?>
    </main>
  </div>
</div>
<?php
    require __DIR__ . '/footer.php';
}
