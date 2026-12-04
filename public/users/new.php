<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('manage_users');

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullname = trim($_POST['fullname'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = in_array($_POST['role'] ?? '', ['Admin', 'Manager', 'Sales Clerk']) ? $_POST['role'] : 'Sales Clerk';

    if ($fullname === '' || $username === '') $errors[] = 'Full name and username are required.';
    if (strlen($password) < 6) $errors[] = 'Password must be at least 6 characters.';
    if (!$errors && User::findByUsername($username)) $errors[] = 'That username is already taken.';

    if (!$errors) {
        $id = User::create($fullname, $username, $password, $role);
        Auth::log('Add User', 'users', $id);
        redirectWith(BASE_URL . '/users/list.php', 'success', 'User created.');
    }
}
$pageTitle = 'New User';
$activeNav = 'users.new';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Access</div>
    <h2 class="page-heading-title">New User</h2>
    <p class="page-heading-sub">Create a login and assign the right level of access.</p>
  </div>
</div>

<?php foreach ($errors as $err): ?><div class="flash flash-error"><?= e($err) ?></div><?php endforeach; ?>
<div class="row justify-content-center">
  <div class="col-lg-6">
    <form method="post" class="form-card">
      <div class="mb-3"><label class="form-label">Full Name</label><input type="text" name="fullname" class="form-control" value="<?= e($_POST['fullname'] ?? '') ?>" required></div>
      <div class="mb-3"><label class="form-label">Username</label><input type="text" name="username" class="form-control" value="<?= e($_POST['username'] ?? '') ?>" required></div>
      <div class="mb-3"><label class="form-label">Password</label><input type="password" name="password" class="form-control" minlength="6" required></div>
      <div class="mb-4">
        <label class="form-label">Role</label>
        <select name="role" class="form-select">
          <option value="Sales Clerk">Sales Clerk</option>
          <option value="Manager">Manager</option>
          <option value="Admin">Admin</option>
        </select>
      </div>
      <button type="submit" class="btn btn-accent">Create User</button>
    </form>
  </div>
</div>
<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
