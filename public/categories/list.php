<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
$categories = Category::all();
[$pageCategories, $meta] = paginateArray($categories, 15);

$pageTitle = 'Category List';
$activeNav = 'categories.list';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Catalogue</div>
    <h2 class="page-heading-title">Categories</h2>
    <p class="page-heading-sub">Product groups used across sales and reports.</p>
  </div>
  <?php if (Auth::can('manage_categories')): ?>
    <a class="btn btn-sm btn-accent" href="<?= BASE_URL ?>/categories/new.php">New Category</a>
  <?php endif; ?>
</div>

<div class="table-card">
  <div class="table-scroll">
    <table class="data-table">
      <thead><tr><th>Name</th><th>Description</th><th class="text-end">Actions</th></tr></thead>
      <tbody>
        <?php if (!$pageCategories): ?><tr><td colspan="3" class="empty-state">No categories yet.</td></tr><?php endif; ?>
        <?php foreach ($pageCategories as $c): ?>
          <tr>
            <td><strong><?= e($c['category_name']) ?></strong></td>
            <td class="text-muted"><?= e($c['description']) ?: '—' ?></td>
            <td class="text-end">
              <?php if (Auth::can('manage_categories')): ?>
                <a href="<?= BASE_URL ?>/categories/edit.php?id=<?= (int) $c['id'] ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                <form method="post" action="<?= BASE_URL ?>/categories/delete.php" class="d-inline" data-confirm="Delete this category? Products keep their sales history." data-confirm-title="Delete category" data-confirm-ok="Delete" data-confirm-variant="danger">
                  <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= renderPagination($meta, 'categories') ?>
</div>

<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
