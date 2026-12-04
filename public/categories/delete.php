<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('manage_categories');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: ' . BASE_URL . '/categories/list.php'); exit; }

$id = (int) ($_POST['id'] ?? 0);
if (Category::find($id)) {
    Category::delete($id);
    Auth::log('Delete Category', 'categories', $id);
    redirectWith(BASE_URL . '/categories/list.php', 'success', 'Category deleted.');
}
redirectWith(BASE_URL . '/categories/list.php', 'error', 'Category not found.');
