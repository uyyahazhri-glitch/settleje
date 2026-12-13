<?php
declare(strict_types=1);

/**
 * Shared Customer Module shell (light sidebar, top bar, flash message). It reuses the admin stylesheet for the
 * common building blocks (cards, tables, badges) and adds assets/css/customer.css for the customer look.
 * No admin or runner file is changed.
 * Usage in a customer page, AFTER require_role('customer'):
 *     customer_page_start($user, 'Dashboard', 'dashboard', 'Subtitle');
 * The bell number is read from the database here (unread notices of the logged-in customer), so every page shows the same count.
 *     ... content ...
 *     customer_page_end();
 */

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/admin_layout.php';     // admin_icon(), admin_initials() (functions only)
require_once __DIR__ . '/customer_notices.php'; // cn_bell_count(): the same unread count on every customer page

/** Customer-only icons first, then the shared admin icons. */
function customer_icon(string $name): string
{
    $own = [
        'truck'   => '<path d="M2 6h11v10H2zM13 9h4l4 4v3h-8"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
        'receipt' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z"/><path d="M9 8h6M9 12h6"/>',
        'star'    => '<path d="M12 3l2.7 5.6 6.1.8-4.4 4.3 1 6.1L12 17l-5.4 2.8 1-6.1L3.2 9.4l6.1-.8L12 3z"/>',
        'bell'    => '<path d="M6 16V11a6 6 0 0112 0v5l2 2H4l2-2z"/><path d="M10 21h4"/>',
        'bag'     => '<path d="M5 8h14l-1 12H6L5 8z"/><path d="M9 8V6a3 3 0 016 0v2"/>',
        'pin'     => '<path d="M12 21s7-6.2 7-11.5A7 7 0 005 9.5C5 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
        'clock'   => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'check'   => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
        'user'    => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6.5 8-6.5s8 2.5 8 6.5"/>',
        'mail'    => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
        'phone'   => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2z"/>',
        'id'      => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.5-1.6 1.8-2.3 3-2.3s2.5.7 3 2.3M14 10h4M14 14h3"/>',
    ];
    if (isset($own[$name])) {
        return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $own[$name] . '</svg>';
    }
    return admin_icon($name);
}

/** Planned Customer Module navigation. href = null means "coming soon" (not built yet). */
function customer_nav_items(): array
{
    return [
        ['key' => 'dashboard',    'label' => 'Dashboard',      'icon' => 'home',    'href' => 'customer/dashboard.php'],
        ['key' => 'select-runner','label' => 'Select Runner',  'icon' => 'users',   'href' => 'customer/select_runner.php'],
        ['key' => 'create-order', 'label' => 'Create Order',   'icon' => 'calplus', 'href' => 'customer/create_order.php'],
        ['key' => 'chatbox',      'label' => 'Chatbox',        'icon' => 'chat',    'href' => 'customer/chatbox.php'],
        ['key' => 'tracking',     'label' => 'Order Tracking', 'icon' => 'truck',   'href' => 'customer/order_tracking.php'],
        ['key' => 'history',      'label' => 'Order History',  'icon' => 'receipt', 'href' => 'customer/order_history.php'],
        ['key' => 'feedback',     'label' => 'Feedback',       'icon' => 'star',    'href' => 'customer/feedback_orders.php'],
        ['key' => 'system-report','label' => 'System Report',  'icon' => 'report',  'href' => 'customer/system_report.php'],
    ];
}

function customer_page_start(array $user, string $title, string $activeNav, string $subtitle = '', int $notificationCount = 0): void
{
    // $notificationCount is kept only so older calls still work; the real unread count always comes from the database.
    $notificationCount = cn_bell_count((int) $user['id']);
    // Variables read by includes/header.php
    $pageTitle = $title;
    $bodyClass = 'admin-body customer-body';
    $extraCss  = array_map('customer_versioned', ['assets/css/admin.css', 'assets/css/customer.css', 'assets/css/chat.css', 'assets/css/system_report.css']);
    require __DIR__ . '/header.php';
    ?>
<div class="admin-shell">
  <aside class="admin-sidebar" id="admin-sidebar" aria-label="Customer navigation">
    <div class="sidebar-brand">
      <?= logo_html('dark') ?>
      <button type="button" class="sidebar-close" data-sidebar-close aria-label="Close menu"><?= customer_icon('close') ?></button>
    </div>
    <nav class="sidebar-nav">
      <?php foreach (customer_nav_items() as $item): ?>
        <?php if ($item['href'] !== null): ?>
          <a class="nav-link<?= $item['key'] === $activeNav ? ' is-active' : '' ?>"
             href="<?= e(url($item['href'])) ?>"<?= $item['key'] === $activeNav ? ' aria-current="page"' : '' ?>>
            <?= customer_icon($item['icon']) ?><span><?= e($item['label']) ?></span>
          </a>
        <?php else: ?>
          <span class="nav-link is-disabled" aria-disabled="true" title="Coming soon">
            <?= customer_icon($item['icon']) ?><span><?= e($item['label']) ?></span><em class="soon">Soon</em>
          </span>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">SettleJe Customer Portal</div>
  </aside>
  <div class="admin-overlay" data-sidebar-close></div>

  <div class="admin-main">
    <header class="admin-topbar">
      <button type="button" class="sidebar-toggle" data-sidebar-open aria-controls="admin-sidebar" aria-label="Open menu"><?= customer_icon('menu') ?></button>
      <div class="topbar-title"><?= e($title) ?></div>
      <div class="topbar-user">
        <a class="notify-link" href="<?= e(url('customer/dashboard.php#notifications')) ?>" aria-label="Notifications: <?= e((string) $notificationCount) ?> unread" data-notify-link>
          <?= customer_icon('bell') ?>
          <?php if ($notificationCount > 0): ?><span class="notify-count" data-notify-count><?= e((string) $notificationCount) ?></span><?php endif; ?>
        </a>
        <span class="avatar" aria-hidden="true"><?= e(admin_initials($user['name'])) ?></span>
        <span class="user-meta">
          <strong><?= e($user['name']) ?></strong>
          <small><?= e($user['email']) ?></small>
        </span>
        <form method="post" action="<?= e(url('auth/logout.php')) ?>">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-outline btn-sm"><?= customer_icon('logout') ?> Log out</button>
        </form>
      </div>
    </header>

    <main class="admin-content">
      <?php
      $flash = flash_get();
      if ($flash) {
          echo alert($flash['type'], $flash['message']);
      }
}

/** Adds ?v=<last-changed time> so the browser re-downloads a CSS/JS file after an update instead of using an old cached copy. */
function customer_versioned(string $path): string
{
    $file = __DIR__ . '/../' . $path;
    return is_file($file) ? $path . '?v=' . filemtime($file) : $path;
}

function customer_page_end(string ...$moreJs): void
{
    $extraJs = array_map('customer_versioned', array_merge(['assets/js/admin.js'], $moreJs));   // sidebar open/close; read by includes/footer.php
    ?>
    </main>
  </div>
</div>
<?php
    require __DIR__ . '/footer.php';
}
