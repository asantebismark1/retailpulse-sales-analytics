<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('backup');

$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = BackupService::backup(Auth::user()['id']);
    if ($result['success']) {
        redirectWith(BASE_URL . '/settings/backup.php', 'success', 'Backup created: ' . $result['filename']);
    }
}

$meta    = paginationMeta(BackupHistory::count(), 10);
$history = BackupHistory::all($meta['per_page'], $meta['offset']);
$pageTitle = 'Backup Database';
$activeNav = 'settings.backup';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Settings</div>
    <h2 class="page-heading-title">Backup Database</h2>
    <p class="page-heading-sub">Export a full .sql snapshot and review recent backups.</p>
  </div>
</div>

<?php if ($result && !$result['success']): ?>
  <div class="flash flash-error">Backup failed: <?= e($result['error']) ?></div>
<?php endif; ?>

<div class="form-card mb-3">
  <h6 class="mb-2">Export Database to .SQL</h6>
  <p class="text-muted small">Creates a full mysqldump of <?= e((require __DIR__ . '/../../app/config/database.php')['name']) ?> and saves it to the server's backup folder. Requires the <code>mysqldump</code> binary to be available.</p>
  <form method="post" id="backupForm" onsubmit="handleBackup(event)">
    <button type="submit" class="btn btn-accent">Run Backup Now</button>
  </form>
</div>

<style>
.loading-overlay {
  display: none;
  position: fixed;
  top: 0; left: 0; width: 100%; height: 100%;
  background: rgba(0,0,0,0.7);
  z-index: 9999;
  justify-content: center;
  align-items: center;
  flex-direction: column;
  color: white;
}
.spinner {
  width: 50px; height: 50px;
  border: 5px solid rgba(255,255,255,0.3);
  border-radius: 50%;
  border-top-color: #fff;
  animation: spin 1s ease-in-out infinite;
  margin-bottom: 15px;
}
@keyframes spin { to { transform: rotate(360deg); } }
</style>

<div class="loading-overlay" id="backupOverlay">
  <div class="spinner"></div>
  <h4>Backing up database...</h4>
  <p>Please wait, do not close this window.</p>
</div>

<script>
function handleBackup(e) {
  e.preventDefault();
  document.getElementById('backupOverlay').style.display = 'flex';
  setTimeout(() => {
    document.getElementById('backupForm').submit();
  }, 3000);
}
</script>

<div class="section-title">Backup History</div>
<div class="table-card">
  <div class="table-scroll">
    <table class="data-table">
      <thead><tr><th>Filename</th><th>Location</th><th>Created By</th><th>Date</th></tr></thead>
      <tbody>
        <?php if (!$history): ?><tr><td colspan="4" class="empty-state">No backups yet.</td></tr><?php endif; ?>
        <?php foreach ($history as $h): ?>
          <tr>
            <td class="num"><?= e($h['filename']) ?></td>
            <td><?= e($h['backup_location']) ?></td>
            <td><?= e($h['fullname'] ?? 'System') ?></td>
            <td class="num"><?= e($h['created_at']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= renderPagination($meta, 'backups') ?>
</div>
<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
