<?php
/** Expects $activeNav to be set by the including page (e.g. 'dashboard', 'sales.list', 'reports.summary'). */
$activeNav = $activeNav ?? '';

function navActive(string $key, string $active): string
{
    return $active === $key || str_starts_with($active, $key . '.') ? 'active' : '';
}

/** True if the current page belongs to this section — used to auto-expand it on load. */
function sectionOpen(string $prefix, string $active): bool
{
    return str_starts_with($active, $prefix . '.');
}

/**
 * Renders one collapsible section: a toggle header + its links.
 * $links is [key => [label, href]]; $key is matched against $activeNav via navActive().
 */
function navSection(string $id, string $label, array $links, string $activeNav): void
{
    $open = sectionOpen($id, $activeNav);
    ?>
    <div class="nav-group">
      <button class="nav-group-toggle <?= $open ? 'active' : '' ?>" type="button"
              data-bs-toggle="collapse" data-bs-target="#nav-<?= $id ?>"
              aria-expanded="<?= $open ? 'true' : 'false' ?>" aria-controls="nav-<?= $id ?>">
        <span><?= e($label) ?></span>
        <svg class="chevron" xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
      </button>
      <div class="collapse <?= $open ? 'show' : '' ?>" id="nav-<?= $id ?>">
        <?php foreach ($links as $key => [$linkLabel, $href]): ?>
          <a class="nav-link sub <?= navActive($key, $activeNav) ?>" href="<?= $href ?>"><?= e($linkLabel) ?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php
}
?>
<aside class="sidebar" aria-label="Main navigation">
  <div class="brand">
    <div class="brand-name">
      <?php if ($companyLogo): ?><img src="<?= e($companyLogo) ?>" alt="" class="brand-logo"><?php endif; ?>
      <span><?= e($companyName) ?></span>
    </div>
    <div class="brand-sub">Sales Intelligence</div>
  </div>
  <nav>
    <div class="nav-section-label">Workspace</div>
    <a class="nav-link <?= navActive('dashboard', $activeNav) ?>" href="<?= BASE_URL ?>/dashboard.php">Dashboard</a>

    <?php navSection('sales', 'Sales', [
        'sales.new'  => ['New Sale', BASE_URL . '/sales/new.php'],
        'sales.list' => ['Sales List', BASE_URL . '/sales/list.php'],
    ], $activeNav); ?>

    <?php
    $targetLinks = [];
    if (Auth::can('manage_targets')) {
        $targetLinks['targets.new'] = ['New Target', BASE_URL . '/targets/new.php'];
    }
    $targetLinks['targets.list'] = ['Target List', BASE_URL . '/targets/list.php'];
    navSection('targets', 'Targets', $targetLinks, $activeNav);
    ?>

    <?php navSection('reports', 'Reports', [
        'reports.summary'  => ['Sales Summary', BASE_URL . '/reports/summary.php'],
        'reports.branch'   => ['Branch Reports', BASE_URL . '/reports/branch.php'],
        'reports.product'  => ['Product Reports', BASE_URL . '/reports/product.php'],
        'reports.category' => ['Category Reports', BASE_URL . '/reports/category.php'],
        'reports.trend'    => ['Trend Analysis', BASE_URL . '/reports/trend.php'],
    ], $activeNav); ?>

    <?php navSection('analytics', 'Analytics', [
        'analytics.branch'   => ['Branch Analytics', BASE_URL . '/analytics/branch.php'],
        'analytics.product'  => ['Product Analytics', BASE_URL . '/analytics/product.php'],
        'analytics.category' => ['Category Analytics', BASE_URL . '/analytics/category.php'],
        'analytics.trends'   => ['Sales Trends', BASE_URL . '/analytics/trends.php'],
    ], $activeNav); ?>

    <div class="nav-section-label">Manage</div>

    <?php if (Auth::can('manage_branches')): ?>
      <?php navSection('branches', 'Branches', [
          'branches.new'      => ['New Branch', BASE_URL . '/branches/new.php'],
          'branches.list'     => ['Branch List', BASE_URL . '/branches/list.php'],
          'branches.analysis' => ['Branch Analysis', BASE_URL . '/branches/analysis.php'],
      ], $activeNav); ?>
    <?php endif; ?>

    <?php if (Auth::can('manage_categories')): ?>
      <?php navSection('categories', 'Categories', [
          'categories.new'  => ['New Category', BASE_URL . '/categories/new.php'],
          'categories.list' => ['Category List', BASE_URL . '/categories/list.php'],
      ], $activeNav); ?>
    <?php endif; ?>

    <a class="nav-link <?= navActive('alerts', $activeNav) ?>" href="<?= BASE_URL ?>/alerts/list.php">
      Alerts
      <?php if (!empty($unreadAlerts)): ?><span class="nav-badge"><?= (int) $unreadAlerts ?></span><?php endif; ?>
    </a>

    <?php if (Auth::can('manage_users')): ?>
      <?php navSection('users', 'Users', [
          'users.list' => ['User List', BASE_URL . '/users/list.php'],
          'users.new'  => ['New User', BASE_URL . '/users/new.php'],
      ], $activeNav); ?>
    <?php endif; ?>

    <?php
    $settingsLinks = [
        'settings.company' => ['Company Settings', BASE_URL . '/settings/company.php'],
        'settings.system'  => ['System Settings', BASE_URL . '/settings/system.php'],
    ];
    if (Auth::can('backup'))  $settingsLinks['settings.backup']  = ['Backup Database', BASE_URL . '/settings/backup.php'];
    if (Auth::can('restore')) $settingsLinks['settings.restore'] = ['Restore Database', BASE_URL . '/settings/restore.php'];
    navSection('settings', 'Settings', $settingsLinks, $activeNav);
    ?>
  </nav>
</aside>
<script>
  // Scroll the active link into view on load — the correct section is already
  // expanded server-side, this just makes sure it's visible without a manual scroll.
  document.addEventListener('DOMContentLoaded', () => {
    const active = document.querySelector('.sidebar .nav-link.active');
    if (active) active.scrollIntoView({ block: 'center' });
  });
</script>
