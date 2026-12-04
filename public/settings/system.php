<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('manage_settings');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $theme = in_array($_POST['theme'] ?? '', ['light', 'dark']) ? $_POST['theme'] : 'light';
    setcookie('theme', $theme, time() + 60 * 60 * 24 * 365, '/');
    Auth::log('Update System Settings', 'company_settings', null);
    redirectWith(BASE_URL . '/settings/system.php', 'success', 'Theme updated.');
}

$dbCfg = require __DIR__ . '/../../app/config/database.php';
$currentTheme = $_COOKIE['theme'] ?? 'light';

$pageTitle = 'System Settings';
$activeNav = 'settings.system';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Settings</div>
    <h2 class="page-heading-title">System Settings</h2>
    <p class="page-heading-sub">Theme preference and the active database connection.</p>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-6">
    <form method="post" class="form-card">
      <h6 class="mb-3">Theme</h6>
      <div class="btn-group mb-4" role="group">
        <input type="radio" class="btn-check" name="theme" id="theme-light" value="light" <?= $currentTheme === 'light' ? 'checked' : '' ?>>
        <label class="btn btn-outline-secondary" for="theme-light">Light</label>
        <input type="radio" class="btn-check" name="theme" id="theme-dark" value="dark" <?= $currentTheme === 'dark' ? 'checked' : '' ?>>
        <label class="btn btn-outline-secondary" for="theme-dark">Dark</label>
      </div>
      <button type="submit" class="btn btn-accent d-block">Save Theme</button>
    </form>
  </div>
  <div class="col-lg-6">
    <div class="card-tile">
      <h6 class="mb-3">Backup Location</h6>
      <p class="text-muted small mb-0"><?= e(STORAGE_PATH . '/backups') ?></p>
    </div>
    <div class="card-tile mt-3">
      <h6 class="mb-3">Database Connection</h6>
      <table class="table table-sm mb-0">
        <tr><td class="text-muted">Host</td><td><?= e($dbCfg['host']) ?></td></tr>
        <tr><td class="text-muted">Port</td><td><?= e($dbCfg['port']) ?></td></tr>
        <tr><td class="text-muted">Database</td><td><?= e($dbCfg['name']) ?></td></tr>
        <tr><td class="text-muted">User</td><td><?= e($dbCfg['user']) ?></td></tr>
      </table>
      <p class="text-muted small mt-2 mb-0">Edit <code>app/config/database.php</code> to change these.</p>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
