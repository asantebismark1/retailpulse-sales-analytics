<?php
require_once __DIR__ . '/_api_bootstrap.php';

$itemNo = queryValue('id', '');
[$start, $end] = apiRange();
$filters = ['item_no' => $itemNo, 'date_from' => $start, 'date_to' => $end];

echo json_encode([
    'summary' => SaleDetail::totals($filters),
    'branches' => array_map(fn($b) => [
        'branch' => $b['branch_name'], 'revenue' => money((float) $b['revenue']), 'units' => (int) $b['units'],
    ], SaleDetail::branchesForProduct($itemNo, ['date_from' => $start, 'date_to' => $end])),
]);
