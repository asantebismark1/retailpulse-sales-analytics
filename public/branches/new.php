<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('manage_branches');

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
        $id = Branch::create($d);
        Auth::log('Add Branch', 'branches', $id);
        redirectWith(BASE_URL . '/branches/list.php', 'success', 'Branch added successfully.');
    }
}

$pageTitle = 'New Branch';
$activeNav = 'branches.new';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Network</div>
    <h2 class="page-heading-title">New Branch</h2>
    <p class="page-heading-sub">Add an outlet to the Royalfoam sales network.</p>
  </div>
</div>

<?php foreach ($errors as $err): ?><div class="flash flash-error"><?= e($err) ?></div><?php endforeach; ?>
<div class="row justify-content-center">
  <div class="col-lg-6">
    <form method="post" class="form-card">
      <div class="mb-3"><label class="form-label">Branch Name</label><input type="text" name="branch_name" class="form-control" value="<?= e($_POST['branch_name'] ?? '') ?>" required></div>
      <div class="mb-3"><label class="form-label">Branch Code</label><input type="text" name="branch_code" class="form-control" value="<?= e($_POST['branch_code'] ?? '') ?>"></div>
      <div class="mb-3"><label class="form-label">Location</label><input type="text" name="location" class="form-control" value="<?= e($_POST['location'] ?? '') ?>"></div>
      <div class="mb-3"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control" value="<?= e($_POST['phone'] ?? '') ?>"></div>
      <div class="mb-4"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="<?= e($_POST['email'] ?? '') ?>"></div>
      <button type="submit" class="btn btn-accent">Save Branch</button>
    </form>
  </div>
</div>
<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
