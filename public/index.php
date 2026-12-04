<?php
require_once __DIR__ . '/../app/core/bootstrap.php';
header('Location: ' . (Auth::check() ? BASE_URL . '/dashboard.php' : BASE_URL . '/login.php'));
exit;
