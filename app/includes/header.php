<?php
/**
 * Include after setting $pageTitle and (optionally) $activeNav.
 * Expects bootstrap.php to already be loaded and Auth::requireLogin() already called.
 */
$unreadAlerts = class_exists('Alert') ? Alert::unreadCount() : 0;
$currentUser = Auth::user();
$company = CompanySetting::get();
$companyName = $company['company_name'] ?? APP_NAME;
$companyLogo = !empty($company['logo']) ? BASE_URL . '/' . $company['logo'] : null;

$initials = '';
foreach (preg_split('/\s+/', trim((string) ($currentUser['fullname'] ?? ''))) as $part) {
    if ($part !== '') $initials .= mb_strtoupper(mb_substr($part, 0, 1));
}
$initials = mb_substr($initials, 0, 2) ?: 'RF';

// Optional page-level head injection and stylesheets (set before including this file).
// Used by the redesigned dashboard; harmless for every other page.
$bodyClass = $bodyClass ?? '';
$extraHead = $extraHead ?? '';
$extraCss  = $extraCss ?? [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="description" content="<?= e(APP_NAME) ?> sales intelligence — reporting, analytics and performance tracking.">
<title><?= e($pageTitle ?? APP_NAME) ?> · <?= e(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="<?= BASE_URL ?>/assets/css/theme.css" rel="stylesheet">
<link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
<?php if ($extraHead): ?><?= $extraHead ?><?php endif; ?>
<?php foreach ((array) $extraCss as $href): ?>
<link href="<?= e($href) ?>" rel="stylesheet">
<?php endforeach; ?>
<script>const BASE_URL = "<?= BASE_URL ?>";</script>
</head>
<body class="<?= e($bodyClass) ?>" data-theme="<?= e($_COOKIE['theme'] ?? 'light') ?>">
<a class="skip-link" href="#main-content">Skip to content</a>
<div class="app-shell">
  <?php include __DIR__ . '/sidebar.php'; ?>

  <div class="main">
    <div class="topbar">
      <div class="d-flex align-items-center gap-2 min-w-0">
        <button class="sidebar-toggle-btn" onclick="toggleSidebar()" aria-label="Toggle navigation" title="Toggle navigation">
          <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="9" y1="3" x2="9" y2="21"/></svg>
        </button>
        <h1 class="topbar-title"><?= e($pageTitle ?? 'Dashboard') ?></h1>
      </div>
      <div class="d-flex align-items-center gap-2 gap-md-3">
        <label class="theme-switch" title="Toggle light and dark theme">
          <span class="visually-hidden">Toggle dark theme</span>
          <input type="checkbox" id="themeToggleCheckbox" onchange="toggleTheme()">
          <span class="slider round" aria-hidden="true">
            <span class="icon-sun">
              <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
            </span>
            <span class="icon-moon">
              <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
            </span>
          </span>
        </label>
        <a href="<?= BASE_URL ?>/alerts/list.php" class="alert-bell" title="Alerts" aria-label="Alerts<?= $unreadAlerts > 0 ? ' (' . (int) $unreadAlerts . ' unread)' : '' ?>">
          <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
          <?php if ($unreadAlerts > 0): ?><span class="alert-count"><?= (int) $unreadAlerts ?></span><?php endif; ?>
        </a>
        <div class="user-pill">
          <span class="user-avatar" aria-hidden="true"><?= e($initials) ?></span>
          <span class="user-meta d-none d-md-flex">
            <span class="user-name"><?= e($currentUser['fullname'] ?? '') ?></span>
            <span class="user-role"><?= e($currentUser['role'] ?? '') ?></span>
          </span>
        </div>
        <a href="<?= BASE_URL ?>/logout.php" class="btn btn-sm btn-outline-secondary">Logout</a>
      </div>
    </div>
    <main class="page-content" id="main-content">
      <?php $flash = getFlash(); if ($flash): ?>
        <div class="flash flash-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
      <?php endif; ?>
