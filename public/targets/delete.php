<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('manage_targets');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/targets/list.php');
    exit;
}

$branchId = (int) ($_POST['branch_id'] ?? 0);

if ($branchId <= 0 && isset($_POST['id'])) {
    $row = SalesTarget::find((int) $_POST['id']);
    if ($row) {
        $branchId = (int) $row['branch_id'];
    }
}

if ($branchId > 0) {
    $branch = Branch::find($branchId);
    SalesTarget::deleteShopTarget($branchId);
    Auth::log('Delete Shop Target', 'sales_targets', $branchId);
    redirectWith(
        BASE_URL . '/targets/list.php',
        'success',
        sprintf('Target for %s removed.', e($branch['branch_name'] ?? 'Shop'))
    );
}

redirectWith(BASE_URL . '/targets/list.php', 'error', 'Target not found.');
