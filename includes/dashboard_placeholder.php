<?php
/** Shared Phase 1 placeholder. Expects $user (session user) from the calling dashboard. */
$roleLabel = ROLE_CONFIG[$user['role']]['label'];
$pageTitle = $roleLabel . ' Dashboard';
$bodyClass = 'dash-page';
require __DIR__ . '/header.php';
?>
<header class="topbar">
  <?= logo_html('dark') ?>
  <form method="post" action="<?= e(url('auth/logout.php')) ?>">
    <?= csrf_field() ?>
    <button type="submit" class="btn btn-outline">Log out</button>
  </form>
</header>
<main class="dash-main">
  <div class="dash-card">
    <span class="badge"><?= icon($user['role'] === 'admin' ? 'shield' : ($user['role'] === 'runner' ? 'bolt' : 'user')) ?> <?= e($roleLabel) ?></span>
    <h1>Welcome, <?= e($user['name']) ?></h1>
    <p class="muted">Authentication works. This is a placeholder page for the <?= e($roleLabel) ?> module, which will be built in a later phase.</p>
    <dl class="details">
      <dt>User ID</dt><dd><?= e((string) $user['id']) ?></dd>
      <dt>Email</dt><dd><?= e($user['email']) ?></dd>
      <dt>Role</dt><dd><?= e($user['role']) ?></dd>
    </dl>
  </div>
</main>
<?php require __DIR__ . '/footer.php'; ?>
