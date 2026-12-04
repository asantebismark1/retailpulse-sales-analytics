<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
$branches = Branch::all();
[$pageBranches, $meta] = paginateArray($branches, 15);

$pageTitle = 'Branch List';
$activeNav = 'branches.list';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Network</div>
    <h2 class="page-heading-title">Branches</h2>
    <p class="page-heading-sub">Every outlet in the Royalfoam sales network.</p>
  </div>
  <?php if (Auth::can('manage_branches')): ?>
    <a class="btn btn-sm btn-accent" href="<?= BASE_URL ?>/branches/new.php">New Branch</a>
  <?php endif; ?>
</div>

<div class="table-card">
  <div class="table-scroll">
    <table class="data-table">
      <thead><tr><th>Name</th><th>Code</th><th>Location</th><th>Phone</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
      <tbody>
        <?php if (!$pageBranches): ?><tr><td colspan="6" class="empty-state">No branches yet.</td></tr><?php endif; ?>
        <?php foreach ($pageBranches as $b): ?>
          <tr>
            <td><strong><?= e($b['branch_name']) ?></strong></td>
            <td class="num"><?= e($b['branch_code']) ?></td>
            <td><?= e($b['location']) ?></td>
            <td class="num"><?= e($b['phone']) ?></td>
            <td><span class="badge-soft <?= $b['status'] === 'Active' ? 'badge-active' : 'badge-inactive' ?>"><?= e($b['status']) ?></span></td>
            <td class="text-end">
              <?php if (Auth::can('manage_branches')): ?>
                <a href="<?= BASE_URL ?>/branches/edit.php?id=<?= (int) $b['id'] ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                <form method="post" action="<?= BASE_URL ?>/branches/delete.php" class="d-inline"
                      data-confirm="<?= $b['status'] === 'Active' ? 'Deactivate' : 'Activate' ?> this branch?"
                      data-confirm-title="Change branch status"
                      data-confirm-ok="<?= $b['status'] === 'Active' ? 'Deactivate' : 'Activate' ?>">
                  <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                  <input type="hidden" name="action" value="toggle">
                  <button type="submit" class="btn btn-sm btn-outline-secondary"><?= $b['status'] === 'Active' ? 'Deactivate' : 'Activate' ?></button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= renderPagination($meta, 'branches') ?>
</div>

<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
