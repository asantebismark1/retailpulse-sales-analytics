<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('manage_branches');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: ' . BASE_URL . '/branches/list.php'); exit; }

$id = (int) ($_POST['id'] ?? 0);
$branch = Branch::find($id);
if ($branch) {
    $newStatus = $branch['status'] === 'Active' ? 'Inactive' : 'Active';
    Branch::setStatus($id, $newStatus);
    Auth::log($newStatus === 'Active' ? 'Activate Branch' : 'Deactivate Branch', 'branches', $id);
    redirectWith(BASE_URL . '/branches/list.php', 'success', 'Branch ' . strtolower($newStatus) . '.');
}
redirectWith(BASE_URL . '/branches/list.php', 'error', 'Branch not found.');
