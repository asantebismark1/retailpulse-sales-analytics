<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('manage_users');

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$user = User::find($id);
if (!$user) redirectWith(BASE_URL . '/users/list.php', 'error', 'User not found.');

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullname = trim($_POST['fullname'] ?? '');
    $role = in_array($_POST['role'] ?? '', ['Admin', 'Manager', 'Sales Clerk']) ? $_POST['role'] : $user['role'];
    $status = in_array($_POST['status'] ?? '', ['Active', 'Inactive']) ? $_POST['status'] : $user['status'];
    $newPassword = (string) ($_POST['new_password'] ?? '');

    if ($fullname === '') $errors[] = 'Full name is required.';
    if ($newPassword !== '' && strlen($newPassword) < 6) $errors[] = 'New password must be at least 6 characters.';

    if (!$errors) {
        User::update($id, $fullname, $role, $status);
        if ($newPassword !== '') {
            User::updatePassword($id, $newPassword);
        }
        if ($id === (int) (Auth::user()['id'] ?? 0)) {
            Auth::refresh();
        }
        Auth::log('Edit User', 'users', $id);
        redirectWith(BASE_URL . '/users/list.php', 'success', 'User updated.');
    }

    $user = array_merge($user, ['fullname' => $fullname, 'role' => $role, 'status' => $status]);
}
$pageTitle = 'Edit User';
$activeNav = 'users.list';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Access</div>
    <h2 class="page-heading-title">Edit User</h2>
    <p class="page-heading-sub">Update profile, role, and account status for <?= e($user['fullname']) ?>.</p>
  </div>
</div>

<?php foreach ($errors as $err): ?><div class="flash flash-error"><?= e($err) ?></div><?php endforeach; ?>
<div class="row justify-content-center">
  <div class="col-lg-6">
    <form method="post" class="form-card">
      <div class="mb-3"><label class="form-label">Full Name</label><input type="text" name="fullname" class="form-control" value="<?= e($user['fullname']) ?>" required></div>
      <div class="mb-3"><label class="form-label">Username</label><input type="text" class="form-control" value="<?= e($user['username']) ?>" disabled></div>
      <div class="mb-3">
        <label class="form-label">Role</label>
        <select name="role" class="form-select">
          <?php foreach (['Sales Clerk', 'Manager', 'Admin'] as $r): ?>
            <option value="<?= $r ?>" <?= $user['role'] === $r ? 'selected' : '' ?>><?= $r ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="mb-3">
        <label class="form-label">Status</label>
        <select name="status" class="form-select">
          <option value="Active" <?= $user['status'] === 'Active' ? 'selected' : '' ?>>Active</option>
          <option value="Inactive" <?= $user['status'] === 'Inactive' ? 'selected' : '' ?>>Inactive</option>
        </select>
      </div>
      <div class="mb-4"><label class="form-label">Reset Password <small class="text-muted">(leave blank to keep current)</small></label><input type="password" name="new_password" class="form-control" minlength="6"></div>
      <button type="submit" class="btn btn-accent">Save Changes</button>
    </form>
  </div>
</div>
<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
