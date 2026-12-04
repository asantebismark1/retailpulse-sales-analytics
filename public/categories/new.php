<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('manage_categories');

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['category_name'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    if ($name === '') $errors[] = 'Category name is required.';
    if (!$errors) {
        $id = Category::create($name, $desc);
        Auth::log('Add Category', 'categories', $id);
        redirectWith(BASE_URL . '/categories/list.php', 'success', 'Category added.');
    }
}
$pageTitle = 'New Category';
$activeNav = 'categories.new';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Catalogue</div>
    <h2 class="page-heading-title">New Category</h2>
    <p class="page-heading-sub">Group products so reports and analytics stay readable.</p>
  </div>
</div>

<?php foreach ($errors as $err): ?><div class="flash flash-error"><?= e($err) ?></div><?php endforeach; ?>
<div class="row justify-content-center">
  <div class="col-lg-6">
    <form method="post" class="form-card">
      <div class="mb-3"><label class="form-label">Category Name</label><input type="text" name="category_name" class="form-control" value="<?= e($_POST['category_name'] ?? '') ?>" required></div>
      <div class="mb-4"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="3"><?= e($_POST['description'] ?? '') ?></textarea></div>
      <button type="submit" class="btn btn-accent">Save Category</button>
    </form>
  </div>
</div>
<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
