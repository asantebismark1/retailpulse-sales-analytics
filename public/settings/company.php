<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('manage_settings');

$company = CompanySetting::get();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = [
        'company_name' => trim($_POST['company_name'] ?? ''),
        'currency' => trim($_POST['currency'] ?? 'GHS'),
        'address' => trim($_POST['address'] ?? ''),
        'phone' => trim($_POST['phone'] ?? ''),
        'email' => trim($_POST['email'] ?? ''),
        'logo' => $company['logo'] ?? null,
    ];
    if ($d['company_name'] === '') $errors[] = 'Company name is required.';

    if (!$errors && !empty($_FILES['logo']['tmp_name'])) {
        $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['png', 'jpg', 'jpeg', 'svg', 'webp'])) {
            $destName = 'logo_' . time() . '.' . $ext;
            $destPath = __DIR__ . '/../assets/img/' . $destName;
            if (move_uploaded_file($_FILES['logo']['tmp_name'], $destPath)) {
                $d['logo'] = 'assets/img/' . $destName;
            }
        } else {
            $errors[] = 'Logo must be a PNG, JPG, SVG, or WEBP image.';
        }
    }

    if (!$errors) {
        CompanySetting::update($d);
        Auth::log('Update Company Settings', 'company_settings', null);
        redirectWith(BASE_URL . '/settings/company.php', 'success', 'Company settings saved.');
    }
    $company = array_merge($company, $d);
}

$pageTitle = 'Company Settings';
$activeNav = 'settings.company';
include __DIR__ . '/../../app/includes/header.php';
?>

<div class="page-heading">
  <div>
    <div class="page-eyebrow">Settings</div>
    <h2 class="page-heading-title">Company Settings</h2>
    <p class="page-heading-sub">Identity, contact details, and the logo used on reports.</p>
  </div>
</div>

<?php foreach ($errors as $err): ?><div class="flash flash-error"><?= e($err) ?></div><?php endforeach; ?>
<div class="row justify-content-center">
  <div class="col-lg-6">
    <form method="post" enctype="multipart/form-data" class="form-card">
      <?php if (!empty($company['logo'])): ?>
        <div class="mb-3"><img src="<?= BASE_URL ?>/<?= e($company['logo']) ?>" style="max-height:60px;"></div>
      <?php endif; ?>
      <div class="mb-3"><label class="form-label">Company Name</label><input type="text" name="company_name" class="form-control" value="<?= e($company['company_name']) ?>" required></div>
      <div class="mb-3"><label class="form-label">Logo</label><input type="file" name="logo" class="form-control" accept="image/*"></div>
      <div class="mb-3"><label class="form-label">Currency</label>
        <select name="currency" class="form-select">
          <?php foreach (['GHS' => 'Ghana Cedi (₵)', 'USD' => 'US Dollar ($)', 'NGN' => 'Naira (₦)'] as $code => $label): ?>
            <option value="<?= $code ?>" <?= $company['currency'] === $code ? 'selected' : '' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="mb-3"><label class="form-label">Address</label><input type="text" name="address" class="form-control" value="<?= e($company['address'] ?? '') ?>"></div>
      <div class="mb-3"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control" value="<?= e($company['phone'] ?? '') ?>"></div>
      <div class="mb-4"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="<?= e($company['email'] ?? '') ?>"></div>
      <button type="submit" class="btn btn-accent">Save Settings</button>
    </form>
  </div>
</div>
<?php include __DIR__ . '/../../app/includes/footer.php'; ?>
