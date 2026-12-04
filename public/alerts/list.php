<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $returnStatus = $_POST['status'] ?? '';
    $returnQuery  = in_array($returnStatus, ['unread', 'read'], true) ? '?status=' . $returnStatus : '';

    if (!empty($_POST['mark_all_read'])) {
        $count = Alert::markAllRead();
        redirectWith(BASE_URL . '/alerts/list.php' . $returnQuery, 'success', $count > 0 ? "Marked {$count} notifications as read." : 'All notifications are already marked as read.');
    } elseif (!empty($_POST['mark_read_id'])) {
        Alert::markRead((int) $_POST['mark_read_id']);
        header('Location: ' . BASE_URL . '/alerts/list.php' . $returnQuery);
        exit;
    } elseif (!empty($_POST['delete_selected']) && !empty($_POST['delete_ids'])) {
        $count = Alert::deleteMany((array) $_POST['delete_ids']);
        redirectWith(BASE_URL . '/alerts/list.php' . $returnQuery, 'success', $count > 0 ? "Deleted {$count} notifications." : 'No notifications were deleted.');
    } elseif (!empty($_POST['delete_all'])) {
        $deleteStatus = in_array($returnStatus, ['unread', 'read'], true) ? ucfirst($returnStatus) : null;
        $count = Alert::deleteAll($deleteStatus);
        redirectWith(BASE_URL . '/alerts/list.php' . $returnQuery, 'success', $count > 0 ? "Deleted all {$count} notifications." : 'There were no notifications to delete.');
    }
}

$status = queryValue('status');
$statusValue = $status === 'unread' ? 'Unread' : ($status === 'read' ? 'Read' : null);

$unreadTotal = Alert::unreadCount();
$total = Alert::count($statusValue);
$meta  = paginationMeta($total, 20);
$alerts = Alert::all($statusValue, $meta['per_page'], $meta['offset']);
$filterLabel = $status === 'unread' ? 'unread' : ($status === 'read' ? 'read' : '');

$pageTitle = 'Alerts';
$activeNav = 'alerts';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Operations</div>
    <h2 class="page-heading-title">Alerts</h2>
    <p class="page-heading-sub">Automatic decline signals from branches, products and categories.</p>
  </div>
  <div class="d-flex align-items-center gap-2 flex-wrap">
    <?php if ($unreadTotal > 0): ?>
      <form method="post" class="d-inline" data-confirm="Mark all notifications as read?" data-confirm-title="Mark all as read" data-confirm-ok="Mark all read">
        <input type="hidden" name="mark_all_read" value="1">
        <input type="hidden" name="status" value="<?= e($status ?? '') ?>">
        <button type="submit" class="btn btn-sm btn-outline-secondary">
          <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="me-1"><polyline points="20 6 9 17 4 12"></polyline></svg>
          Mark all as read
        </button>
      </form>
    <?php endif; ?>
    <?php if ($total > 0): ?>
      <button type="submit" form="alerts-bulk-form" name="delete_selected" value="1" id="delete-selected"
              class="btn btn-sm btn-outline-danger" disabled
              data-confirm="Delete the selected notifications? This cannot be undone."
              data-confirm-title="Delete notifications" data-confirm-ok="Delete" data-confirm-variant="danger">
        Delete selected
      </button>
      <form method="post" class="d-inline" data-confirm="Delete all <?= (int) $total ?> <?= e($filterLabel) ?> notifications? This cannot be undone."
            data-confirm-title="Delete all notifications" data-confirm-ok="Delete all" data-confirm-variant="danger">
        <input type="hidden" name="delete_all" value="1">
        <input type="hidden" name="status" value="<?= e($status ?? '') ?>">
        <button type="submit" class="btn btn-sm btn-outline-danger">Delete all<?= $filterLabel ? ' ' . e($filterLabel) : '' ?></button>
      </form>
    <?php endif; ?>
    <div class="segmented-control" role="group" aria-label="Filter alerts by status">
      <a class="segmented-item <?= !$status ? 'active' : '' ?>" href="?">All</a>
      <a class="segmented-item <?= $status === 'unread' ? 'active' : '' ?>" href="?status=unread">Unread</a>
      <a class="segmented-item <?= $status === 'read' ? 'active' : '' ?>" href="?status=read">Read</a>
    </div>
  </div>
</div>

<div class="table-card">
  <form method="post" id="alerts-bulk-form">
    <input type="hidden" name="status" value="<?= e($status ?? '') ?>">
    <div class="table-scroll">
      <table class="data-table">
        <thead>
          <tr>
            <th style="width:34px"><input type="checkbox" id="check-all" aria-label="Select all notifications on this page"></th>
            <th>Type</th><th>Message</th><th>Raised</th><th>Status</th><th class="text-end">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$alerts): ?>
            <tr><td colspan="6" class="empty-state">No alerts — sales are steady across branches, products, and categories.</td></tr>
          <?php endif; ?>
          <?php foreach ($alerts as $a): ?>
            <tr>
              <td><input type="checkbox" class="alert-check" name="delete_ids[]" value="<?= (int) $a['id'] ?>" aria-label="Select notification"></td>
              <td><span class="type-chip"><?= e($a['alert_type']) ?></span></td>
              <td>
                <div class="alert-message">
                  <span class="status-dot <?= $a['status'] === 'Unread' ? 'dot-warn' : 'dot-ok' ?>" aria-hidden="true"></span>
                  <?= e($a['message']) ?>
                </div>
              </td>
              <td class="num"><?= e($a['created_at']) ?></td>
              <td><span class="badge-soft <?= $a['status'] === 'Unread' ? 'badge-inactive' : 'badge-active' ?>"><?= e($a['status']) ?></span></td>
              <td class="text-end">
                <?php if ($a['status'] === 'Unread'): ?>
                  <button type="submit" name="mark_read_id" value="<?= (int) $a['id'] ?>" class="btn btn-sm btn-outline-secondary">Mark Read</button>
                <?php else: ?>
                  <span class="text-muted small">—</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </form>
  <?= renderPagination($meta, 'alerts') ?>
</div>

<script>
(function () {
  var all = document.getElementById('check-all');
  var del = document.getElementById('delete-selected');
  var boxes = function () {
    return Array.prototype.slice.call(document.querySelectorAll('.alert-check'));
  };
  var sync = function () {
    var list = boxes();
    var checked = list.filter(function (b) { return b.checked; });
    if (all) {
      all.checked = list.length > 0 && checked.length === list.length;
      all.indeterminate = checked.length > 0 && checked.length < list.length;
    }
    if (del) del.disabled = checked.length === 0;
  };
  if (all) {
    all.addEventListener('change', function () {
      boxes().forEach(function (b) { b.checked = all.checked; });
      sync();
    });
  }
  document.addEventListener('change', function (e) {
    if (e.target && e.target.classList.contains('alert-check')) sync();
  });
  sync();
})();
</script>

<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
