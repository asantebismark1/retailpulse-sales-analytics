<?php
require_once __DIR__ . '/_api_bootstrap.php';

$branchId = (int) ($_GET['id'] ?? 0);
[$start, $end] = apiRange();
$filters = ['branch_id' => $branchId, 'date_from' => $start, 'date_to' => $end];

echo json_encode([
    'summary' => SaleDetail::totals($filters),
    'top_products' => array_map(fn($p) => [
        'item' => $p['item_description'], 'revenue' => money((float) $p['revenue']), 'units' => (int) $p['units'],
    ], SaleDetail::topProductsForBranch($branchId, 5, ['date_from' => $start, 'date_to' => $end])),
]);
