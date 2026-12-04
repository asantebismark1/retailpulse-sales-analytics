<?php
require_once __DIR__ . '/../app/core/bootstrap.php';
Auth::logout();
header('Location: ' . BASE_URL . '/login.php');
exit;
