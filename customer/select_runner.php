<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/customer_layout.php';
require_once __DIR__ . '/../includes/customer_runners.php';

$user       = require_role('customer');
$customerId = (int) $user['id'];              // always the logged-in customer
$f          = cr_filters($_GET);

$rows = [];
$total = 0;
$pages = 1;
$selected = null;                              // the customer's selected runner (fresh from the database)
$selectedId = cr_selected_id($customerId);
$dbError = null;

try {
    $pdo = db();
    [$rows, $total, $page, $pages] = cr_fetch_page($pdo, $f);
    $f['page'] = $page;
    if ($selectedId !== null) {
        $selected = cr_find_runner($pdo, $selectedId);
        if ($selected === null) {              // the runner no longer exists / is not Active: forget it
            cr_clear_selection();
            $selectedId = null;
        }
    }
} catch (PDOException $ex) {
    error_log('SettleJe select runner page error: ' . $ex->getMessage());
    $dbError = 'Unable to load runners right now. Please try again later.';
}

$isFiltered = $f['q'] !== '' || $f['availability'] !== '' || $f['gender'] !== '';
$firstNo    = ($f['page'] - 1) * CR_PER_PAGE;
$showFrom   = $total === 0 ? 0 : $firstNo + 1;
$showTo     = $firstNo + count($rows);
$checkedAt  = date('g:i:s A');

/** Hidden inputs that keep the current search / filters / page after a Select or Clear click. */
$keep = static function (array $f): string {
    $out = '';
    foreach (['q' => $f['q'], 'availability' => $f['availability'], 'gender' => $f['gender'], 'sort' => $f['sort'], 'page' => (string) $f['page']] as $k => $v) {
        if ($v !== '' && !($k === 'page' && $v === '1') && !($k === 'sort' && $v === 'online')) {
            $out .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
        }
    }
    return $out;
};

customer_page_start($user, 'Select Runner', 'select-runner', '', 0);
?>
<div class="page-head">
  <h1>Select Runner</h1>
  <p class="muted">Find an available runner and select who will deliver your next order.</p>
</div>
<?php
if ($dbError) {
    echo alert('error', $dbError);
}
?>
<?php if ($selected): $selOnline = $selected['availability'] === 'Online'; ?>
<section class="panel sel-banner <?= $selOnline ? 'is-ok' : 'is-warn' ?>" aria-label="Your selected runner">
  <div class="sel-banner-main">
    <span class="runner-avatar" aria-hidden="true"><?= e(admin_initials($selected['name'])) ?></span>
    <div>
      <p class="sel-eyebrow">Your selected runner</p>
      <h2 class="sel-name"><?= e($selected['name']) ?> <?= runner_availability_badge($selected['availability']) ?></h2>
      <p class="muted sel-note">
        <?= $selOnline
            ? 'Availability is checked again when you review and confirm your order.'
            : $selected['name'] . ' is now Offline. Please select another runner before ordering.' ?>
      </p>
    </div>
  </div>
  <?php if ($selOnline): ?><a class="btn btn-primary btn-sm" href="<?= e(url('customer/create_order.php')) ?>">Continue to Create Order</a><?php endif; ?>
  <form method="post" action="<?= e(url('customer/select_runner_action.php')) ?>">
    <?= csrf_field() ?>
    <?= $keep($f) ?>
    <input type="hidden" name="action" value="clear">
    <button type="submit" class="btn btn-outline btn-sm">Clear selection</button>
  </form>
</section>
<?php endif; ?>

<section class="panel">
  <form method="get" action="<?= e(url('customer/select_runner.php')) ?>" class="filter-bar runner-filter" data-filter-form>
    <div class="search-box">
      <?= customer_icon('search') ?>
      <input type="search" name="q" value="<?= e($f['q']) ?>" maxlength="100" placeholder="Search runner by name" aria-label="Search runner by name">
    </div>
    <label class="filter-field"><span>Availability</span>
      <select name="availability" data-autosubmit>
        <option value="">All</option>
        <?php foreach (CR_AVAILABILITY as $a): ?><option value="<?= e($a) ?>" <?= $f['availability'] === $a ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label class="filter-field"><span>Gender</span>
      <select name="gender" data-autosubmit>
        <option value="">All</option>
        <?php foreach (CR_GENDERS as $g): ?><option value="<?= e($g) ?>" <?= $f['gender'] === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label class="filter-field"><span>Sort by</span>
      <select name="sort" data-autosubmit>
        <?php foreach (CR_SORTS as $key => $label): ?><option value="<?= e($key) ?>" <?= $f['sort'] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
      </select>
    </label>
    <div class="filter-actions">
      <button type="submit" class="btn btn-primary btn-sm">Search</button>
      <a class="btn btn-outline btn-sm" href="<?= e(url('customer/select_runner.php')) ?>">Reset</a>
    </div>
  </form>
  <div class="table-meta runner-meta">
    <p>
      <?php if ($total > 0): ?>Showing <strong><?= e((string) $showFrom) ?>–<?= e((string) $showTo) ?></strong> of <strong><?= e((string) $total) ?></strong> runner<?= $total === 1 ? '' : 's' ?><?php else: ?>No runners to show<?php endif; ?>
      <span class="checked-at">· availability checked at <?= e($checkedAt) ?> <a href="<?= e(cr_list_url($f)) ?>">Refresh</a></span>
    </p>
  </div>
</section>

<?php if ($rows): ?>
<div class="runner-grid">
  <?php foreach ($rows as $r):
      $rid = (int) $r['runner_id']; $online = $r['availability'] === 'Online'; $isSel = $selectedId === $rid; ?>
  <article class="panel runner-card <?= $online ? 'is-online' : 'is-offline' ?><?= $isSel ? ' is-selected' : '' ?>" aria-label="Runner <?= e($r['name']) ?>">
    <header class="runner-head">
      <span class="runner-avatar" aria-hidden="true"><?= e(admin_initials($r['name'])) ?></span>
      <div class="runner-title">
        <h2><?= e($r['name']) ?></h2>
        <?= runner_availability_badge($r['availability']) ?>
      </div>
    </header>
    <dl class="runner-facts">
      <div><dt>Gender</dt><dd><?= $r['gender'] !== null && $r['gender'] !== '' ? e($r['gender']) : '<span class="muted-dash">Not specified</span>' ?></dd></div>
      <div><dt>Completed deliveries</dt><dd><?= e((string) (int) $r['completed_count']) ?></dd></div>
      <div><dt>Runner since</dt><dd><?= e(customer_format_date($r['created_at'])) ?></dd></div>
    </dl>
    <footer class="runner-action">
      <?php if ($isSel): ?>
        <span class="btn btn-success is-disabled" aria-disabled="true">Selected ✓</span>
      <?php elseif ($online): ?>
        <form method="post" action="<?= e(url('customer/select_runner_action.php')) ?>">
          <?= csrf_field() ?>
          <?= $keep($f) ?>
          <input type="hidden" name="action" value="select">
          <input type="hidden" name="runner_id" value="<?= e((string) $rid) ?>">
          <button type="submit" class="btn btn-primary btn-block">Select Runner</button>
        </form>
      <?php else: ?>
        <span class="btn btn-outline btn-block is-disabled" aria-disabled="true" title="This runner is Offline and cannot be selected">Offline – not available</span>
      <?php endif; ?>
    </footer>
  </article>
  <?php endforeach; ?>
</div>
<?php if ($pages > 1): ?>
<nav class="pagination" aria-label="Runner pages">
  <?php if ($f['page'] > 1): ?><a class="btn btn-outline btn-sm" href="<?= e(cr_list_url($f, ['page' => $f['page'] - 1])) ?>"><?= customer_icon('back') ?> Previous</a>
  <?php else: ?><span class="btn btn-outline btn-sm is-disabled" aria-disabled="true"><?= customer_icon('back') ?> Previous</span><?php endif; ?>
  <span class="page-info">Page <?= e((string) $f['page']) ?> of <?= e((string) $pages) ?></span>
  <?php if ($f['page'] < $pages): ?><a class="btn btn-outline btn-sm" href="<?= e(cr_list_url($f, ['page' => $f['page'] + 1])) ?>">Next <?= customer_icon('next') ?></a>
  <?php else: ?><span class="btn btn-outline btn-sm is-disabled" aria-disabled="true">Next <?= customer_icon('next') ?></span><?php endif; ?>
</nav>
<?php endif; ?>
<?php elseif (!$dbError): ?>
<section class="panel">
  <div class="empty-state">
    <p><strong><?= $isFiltered ? 'No runners match your search or filters.' : 'There are no runners to show yet.' ?></strong></p>
    <?php if ($isFiltered): ?><a class="btn btn-outline btn-sm" href="<?= e(url('customer/select_runner.php')) ?>">Reset filters</a><?php endif; ?>
  </div>
</section>
<?php endif; ?>
<script>
  // Keep availability fresh: reload every 60 seconds while the tab is visible and nothing is being typed.
  setTimeout(function () { if (!document.hidden && !document.querySelector('input[type="search"]:focus')) { location.reload(); } }, 60000);
</script>
<?php customer_page_end(); ?>
