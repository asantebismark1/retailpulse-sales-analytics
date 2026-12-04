<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('manage_users');
$users = User::all();
[$pageUsers, $meta] = paginateArray($users, 15);

$pageTitle = 'Users';
$activeNav = 'users.list';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Administration</div>
    <h2 class="page-heading-title">Users</h2>
    <p class="page-heading-sub">Accounts and role-based access to the sales system.</p>
  </div>
  <a class="btn btn-sm btn-accent" href="<?= BASE_URL ?>/users/new.php">New User</a>
</div>

<div class="table-card">
  <div class="table-scroll">
    <table class="data-table">
      <thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
      <tbody>
        <?php if (!$pageUsers): ?><tr><td colspan="5" class="empty-state">No users yet.</td></tr><?php endif; ?>
        <?php foreach ($pageUsers as $u): ?>
          <tr>
            <td><strong><?= e($u['fullname']) ?></strong></td>
            <td class="num"><?= e($u['username']) ?></td>
            <td><span class="type-chip"><?= e($u['role']) ?></span></td>
            <td><span class="badge-soft <?= $u['status'] === 'Active' ? 'badge-active' : 'badge-inactive' ?>"><?= e($u['status']) ?></span></td>
            <td class="text-end"><a href="<?= BASE_URL ?>/users/edit.php?id=<?= (int) $u['id'] ?>" class="btn btn-sm btn-outline-secondary">Edit</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= renderPagination($meta, 'users') ?>
</div>

<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
