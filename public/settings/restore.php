<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('restore');

$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_FILES['sql_file']['tmp_name']) || $_FILES['sql_file']['error'] !== UPLOAD_ERR_OK) {
        $result = ['success' => false, 'error' => 'Please choose a .sql file to upload.'];
    } elseif (strtolower(pathinfo($_FILES['sql_file']['name'], PATHINFO_EXTENSION)) !== 'sql') {
        $result = ['success' => false, 'error' => 'File must have a .sql extension.'];
    } else {
        $result = BackupService::restore($_FILES['sql_file']['tmp_name']);
        if ($result['success']) {
            redirectWith(BASE_URL . '/settings/restore.php', 'success', 'Database restored successfully.');
        }
    }
}

$pageTitle = 'Restore Database';
$activeNav = 'settings.restore';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Settings</div>
    <h2 class="page-heading-title">Restore Database</h2>
    <p class="page-heading-sub">Replace current data with the contents of a .sql backup.</p>
  </div>
</div>

<?php if ($result && !$result['success']): ?>
  <div class="flash flash-error">Restore failed: <?= e($result['error']) ?></div>
<?php endif; ?>

<div class="form-card">
  <h6 class="mb-2">Import .SQL File</h6>
  <p class="text-muted small">This <strong>overwrites current data</strong> with the contents of the uploaded file. Take a fresh backup first if you're not sure.</p>
  <form method="post" enctype="multipart/form-data" id="restoreForm" onsubmit="handleRestore(event)">
    <div class="mb-3"><input type="file" name="sql_file" accept=".sql" class="form-control" required></div>
    <button type="submit" class="btn btn-accent">Restore Database</button>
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

<div class="loading-overlay" id="restoreOverlay">
  <div class="spinner"></div>
  <h4>Restoring database...</h4>
  <p>Please wait, do not close this window.</p>
</div>

<script>
async function handleRestore(e) {
  e.preventDefault();
  const ok = await confirmAction({
    title: 'Restore database',
    message: 'This will overwrite existing data with the contents of the uploaded file. Continue?',
    ok: 'Restore',
    variant: 'danger',
    trigger: e.submitter || document.activeElement
  });
  if (!ok) {
    return;
  }
  document.getElementById('restoreOverlay').style.display = 'flex';
  setTimeout(() => {
    document.getElementById('restoreForm').submit();
  }, 3000);
}
</script>
<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
