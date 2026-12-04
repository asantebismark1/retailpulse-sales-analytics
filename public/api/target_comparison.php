<?php
require_once __DIR__ . '/_api_bootstrap.php';

$branchId = (int) ($_GET['branch_id'] ?? 0);
$year = resolveFilterYear($_GET['year'] ?? date('Y'));

$branch = $branchId > 0 ? Branch::find($branchId) : null;
$data = SalesTarget::monthlyComparison($branchId, $year);
$data['branch'] = $branch ? [
    'id' => $branch['id'],
    'branch_name' => $branch['branch_name'],
    'branch_code' => $branch['branch_code'],
] : [
    'id' => 0,
    'branch_name' => 'All Shops (Network Total)',
    'branch_code' => null,
];

echo json_encode($data);
