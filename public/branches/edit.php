<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('manage_branches');

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$branch = Branch::find($id);
if (!$branch) redirectWith(BASE_URL . '/branches/list.php', 'error', 'Branch not found.');

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = [
        'branch_name' => trim($_POST['branch_name'] ?? ''),
        'branch_code' => trim($_POST['branch_code'] ?? ''),
        'location' => trim($_POST['location'] ?? ''),
        'phone' => trim($_POST['phone'] ?? ''),
        'email' => trim($_POST['email'] ?? ''),
    ];
    if ($d['branch_name'] === '') $errors[] = 'Branch name is required.';
    if (!$errors) {
        Branch::update($id, $d);
        Auth::log('Edit Branch', 'branches', $id);
        redirectWith(BASE_URL . '/branches/list.php', 'success', 'Branch updated.');
    }
    $branch = array_merge($branch, $d);
}

$pageTitle = 'Edit Branch';
$activeNav = 'branches.list';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Network</div>
    <h2 class="page-heading-title">Edit Branch</h2>
    <p class="page-heading-sub">Update outlet details and contact information.</p>
  </div>
</div>

<?php foreach ($errors as $err): ?><div class="flash flash-error"><?= e($err) ?></div><?php endforeach; ?>
<div class="row justify-content-center">
  <div class="col-lg-6">
    <form method="post" class="form-card">
      <div class="mb-3"><label class="form-label">Branch Name</label><input type="text" name="branch_name" class="form-control" value="<?= e($branch['branch_name']) ?>" required></div>
      <div class="mb-3"><label class="form-label">Branch Code</label><input type="text" name="branch_code" class="form-control" value="<?= e($branch['branch_code']) ?>"></div>
      <div class="mb-3"><label class="form-label">Location</label><input type="text" name="location" class="form-control" value="<?= e($branch['location']) ?>"></div>
      <div class="mb-3"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control" value="<?= e($branch['phone']) ?>"></div>
      <div class="mb-4"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="<?= e($branch['email']) ?>"></div>
      <button type="submit" class="btn btn-accent">Save Changes</button>
    </form>
  </div>
</div>
<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
