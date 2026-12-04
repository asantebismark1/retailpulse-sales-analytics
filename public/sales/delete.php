<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('delete_sales');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/sales/list.php');
    exit;
}

$id = (int) ($_POST['id'] ?? 0);
$sale = Sale::find($id);
if ($sale) {
    Sale::delete($id);
    Auth::log('Delete Sale', 'sales', $id);
    redirectWith(BASE_URL . '/sales/list.php', 'success', 'Sale #' . e($sale['transaction_no']) . ' deleted.');
}
redirectWith(BASE_URL . '/sales/list.php', 'error', 'Sale not found.');
