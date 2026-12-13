<?php
declare(strict_types=1);

/**
 * Shared admin shell (sidebar, top bar, breadcrumb, flash message).
 * Usage in an admin page, AFTER require_role('admin'):
 *     admin_page_start($user, 'Title', 'customers', [['Dashboard', 'admin/dashboard.php'], ['Customer Management', null]], 'Subtitle');
 *     ... page content ...
 *     admin_page_end();
 */

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/system_report.php';     // sr_admin_unread_count_safe(): new-report bell

/** Inline SVG icons used only by the admin interface (the shared icon() in session.php is left untouched). */
function admin_icon(string $name): string
{
    $paths = [
        'home'     => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h5v-6h4v6h5V10"/>',
        'users'    => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.5 3-5.5 6.5-5.5s6.5 2 6.5 5.5"/><path d="M16 4.7a3.5 3.5 0 010 6.6M18 14.8c2.2.7 3.5 2.5 3.5 5.2"/>',
        'runner'   => '<path d="M13 2L4 14h7l-1 8 9-12h-7l1-8z"/>',
        'orders'   => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4h6v3H9zM9 12h6M9 16h6"/>',
        'tag'      => '<path d="M3 12V4h8l10 10-8 8L3 12z"/><circle cx="7.5" cy="8.5" r="1.2"/>',
        'chart'    => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'card'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/>',
        'chat'     => '<path d="M4 5h16v11H9l-5 4V5z"/>',
        'menu'     => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'search'   => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l5 5"/>',
        'eye'      => '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'pencil'   => '<path d="M4 20l1-4L16 5l3 3L8 19l-4 1z"/>',
        'logout'   => '<path d="M9 4H5v16h4M16 8l4 4-4 4M20 12H9"/>',
        'ban'      => '<circle cx="12" cy="12" r="9"/><path d="M5.7 5.7l12.6 12.6"/>',
        'checkc'   => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
        'calplus'  => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4M12 13v5M9.5 15.5h5"/>',
        'back'     => '<path d="M15 5l-7 7 7 7"/>',
        'next'     => '<path d="M9 5l7 7-7 7"/>',
        'close'    => '<path d="M6 6l12 12M18 6L6 18"/>',
        'bell'     => '<path d="M6 16V11a6 6 0 0112 0v5l2 2H4l2-2z"/><path d="M10 21h4"/>',
        'report'   => '<path d="M6 3h9l4 4v14H6z"/><path d="M14 3v5h5M12 11v4M12 18h.01"/>',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($paths[$name] ?? '') . '</svg>';
}

/** Sidebar entries. href = null means "coming soon" (no page yet). */
function admin_nav_items(): array
{
    return [
        ['key' => 'dashboard', 'label' => 'Dashboard',           'icon' => 'home',   'href' => 'admin/dashboard.php'],
        ['key' => 'customers', 'label' => 'Customer Management', 'icon' => 'users',  'href' => 'admin/customers/index.php'],
        ['key' => 'runners',   'label' => 'Runner Management',   'icon' => 'runner', 'href' => 'admin/runners/index.php'],
        ['key' => 'orders',    'label' => 'Order Management',    'icon' => 'orders', 'href' => 'admin/orders/index.php'],
        ['key' => 'fees',      'label' => 'Delivery Fee Management', 'icon' => 'tag', 'href' => 'admin/delivery-fees/index.php'],
        ['key' => 'subscriptions', 'label' => 'Subscription Fee Management', 'icon' => 'card', 'href' => 'admin/subscriptions/index.php'],
        ['key' => 'system-reports', 'label' => 'System Report Management', 'icon' => 'report', 'href' => 'admin/system-reports/index.php'],
        ['key' => 'feedback',  'label' => 'Feedback Management', 'icon' => 'chat',   'href' => 'admin/feedback/index.php'],
    ];
}

/** Subscription payments waiting for verification (sidebar indicator); 0 when it cannot be read. */
function admin_pending_subscriptions(): int
{
    require_once __DIR__ . '/runner_subscription.php';
    try {
        return rs_pending_count(db());
    } catch (Throwable $ex) {
        return 0;
    }
}

function admin_initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
    }
    return $initials !== '' ? $initials : 'A';
}

/**
 * Opens the admin page. $crumbs = [[label, href|null], ...]; the last crumb is the current page.
 */
function admin_page_start(array $user, string $title, string $activeNav, array $crumbs, string $subtitle = '', bool $customHead = false, array $moreCss = []): void
{
    // Variables read by includes/header.php
    $pageTitle = $title;
    $bodyClass = 'admin-body';
    $extraCss  = array_map('admin_versioned', array_merge(['assets/css/admin.css', 'assets/css/system_report.css'], $moreCss));
    $newReports = sr_admin_unread_count_safe();       // reports no admin has opened yet (0 before add_system_reports.sql is run)
    require __DIR__ . '/header.php';
    ?>
<div class="admin-shell">
  <aside class="admin-sidebar" id="admin-sidebar" aria-label="Admin navigation">
    <div class="sidebar-brand">
      <?= logo_html('light') ?>
      <button type="button" class="sidebar-close" data-sidebar-close aria-label="Close menu"><?= admin_icon('close') ?></button>
    </div>
    <nav class="sidebar-nav">
      <?php foreach (admin_nav_items() as $item): ?>
        <?php if ($item['href'] !== null): ?>
          <a class="nav-link<?= $item['key'] === $activeNav ? ' is-active' : '' ?>"
             href="<?= e(url($item['href'])) ?>"<?= $item['key'] === $activeNav ? ' aria-current="page"' : '' ?>>
            <?= admin_icon($item['icon']) ?><span><?= e($item['label']) ?></span>
            <?php if ($item['key'] === 'system-reports' && $newReports > 0): ?><em class="soon" id="nav-new-reports" title="New system reports"><?= e((string) $newReports) ?></em><?php endif; ?>
            <?php if ($item['key'] === 'subscriptions' && ($pendingSubs = admin_pending_subscriptions()) > 0): ?><em class="soon" id="nav-pending-subs" title="Payments awaiting verification"><?= e((string) $pendingSubs) ?></em><?php endif; ?>
          </a>
        <?php else: ?>
          <span class="nav-link is-disabled" aria-disabled="true" title="Coming soon">
            <?= admin_icon($item['icon']) ?><span><?= e($item['label']) ?></span><em class="soon">Soon</em>
          </span>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">SettleJe Admin Panel</div>
  </aside>
  <div class="admin-overlay" data-sidebar-close></div>

  <div class="admin-main">
    <header class="admin-topbar">
      <button type="button" class="sidebar-toggle" data-sidebar-open aria-controls="admin-sidebar" aria-label="Open menu"><?= admin_icon('menu') ?></button>
      <div class="topbar-title">Admin Panel</div>
      <div class="topbar-user">
        <a class="notify-link" href="<?= e(url('admin/system-reports/index.php#new-reports')) ?>" aria-label="New system reports: <?= e((string) $newReports) ?>" title="New system reports">
          <?= admin_icon('bell') ?>
          <?php if ($newReports > 0): ?><span class="notify-count"><?= e((string) $newReports) ?></span><?php endif; ?>
        </a>
        <span class="avatar" aria-hidden="true"><?= e(admin_initials($user['name'])) ?></span>
        <span class="user-meta">
          <strong><?= e($user['name']) ?></strong>
          <small><?= e($user['email']) ?></small>
        </span>
        <form method="post" action="<?= e(url('auth/logout.php')) ?>">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-outline btn-sm"><?= admin_icon('logout') ?> Log out</button>
        </form>
      </div>
    </header>

    <main class="admin-content">
      <?php if (!$customHead): ?>
      <nav class="breadcrumb" aria-label="Breadcrumb">
        <ol>
          <?php foreach ($crumbs as $i => [$label, $href]): ?>
            <li<?= $href === null ? ' aria-current="page"' : '' ?>>
              <?php if ($href !== null): ?><a href="<?= e(url($href)) ?>"><?= e($label) ?></a><?php else: ?><?= e($label) ?><?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ol>
      </nav>
      <div class="page-head">
        <h1><?= e($title) ?></h1>
        <?php if ($subtitle !== ''): ?><p class="muted"><?= e($subtitle) ?></p><?php endif; ?>
      </div>
      <?php endif; ?>
      <?php
      $flash = flash_get();
      if ($flash) {
          echo alert($flash['type'], $flash['message']);
      }
}

/**
 * Adds ?v=<last-changed time> to a CSS/JS path (the Customer and Runner layouts already do this). Without it a browser that
 * cached an older admin.css keeps using it next to the new page, which shows as an unstyled "plain HTML" page.
 */
function admin_versioned(string $path): string
{
    $file = __DIR__ . '/../' . $path;
    return is_file($file) ? $path . '?v=' . filemtime($file) : $path;
}

/** Closes the layout opened by admin_page_start(). */
function admin_page_end(): void
{
    $extraJs = array_map('admin_versioned', ['assets/js/admin.js']);   // read by includes/footer.php
    ?>
    </main>
  </div>
</div>
<?php
    require __DIR__ . '/footer.php';
}
