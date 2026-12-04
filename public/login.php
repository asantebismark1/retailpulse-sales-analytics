<?php
require_once __DIR__ . '/../app/core/bootstrap.php';

if (Auth::check()) {
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($username && $password && Auth::attempt($username, $password)) {
        header('Location: ' . BASE_URL . '/dashboard.php');
        exit;
    }
    $error = 'Invalid username or password.';
}
$company = CompanySetting::get();
$logo = !empty($company['logo']) ? BASE_URL . '/' . $company['logo'] : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sign in · <?= e(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="<?= BASE_URL ?>/assets/css/theme.css" rel="stylesheet">
<link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
</head>
<body class="auth-body">
<main class="auth-shell">
  <section class="auth-brand-panel">
    <div class="auth-brand-top">
      <?php if ($logo): ?><img src="<?= e($logo) ?>" alt="" class="auth-logo"><?php endif; ?>
      <span class="auth-brand-name"><?= e($company['company_name'] ?? APP_NAME) ?></span>
    </div>
    <div class="auth-brand-copy">
      <div class="auth-eyebrow">Sales Intelligence</div>
      <h1>Clear numbers.<br>Better decisions.</h1>
      <p>Quarterly performance, branch rankings, product momentum and decline alerts — in one focused workspace.</p>
      <ul class="auth-points">
        <li><span class="auth-point-dot"></span> Quarter-first reporting</li>
        <li><span class="auth-point-dot"></span> Branch and product rankings</li>
        <li><span class="auth-point-dot"></span> Role-based access</li>
      </ul>
    </div>
    <div class="auth-brand-foot">RetailPulse · <?= date('Y') ?></div>
  </section>

  <section class="auth-form-panel">
    <div class="auth-card">
      <div class="auth-card-head">
        <div class="auth-card-eyebrow">Welcome back</div>
        <h2>Sign in to your workspace</h2>
        <p>Use the credentials issued by your administrator.</p>
      </div>

      <?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>

      <form method="post">
        <div class="mb-3">
          <label class="form-label" for="username">Username</label>
          <input type="text" name="username" id="username" class="form-control" autocomplete="username" required autofocus>
        </div>
        <div class="mb-4">
          <label class="form-label" for="password">Password</label>
          <input type="password" name="password" id="password" class="form-control" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn btn-accent w-100">Sign In</button>
      </form>

      <div class="auth-card-foot">Protected internal system · <?= e(APP_NAME) ?></div>
    </div>
  </section>
</main>
</body>
</html>
