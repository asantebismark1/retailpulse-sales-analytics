<?php
require_once __DIR__ . '/_api_bootstrap.php';

$categoryId = (int) ($_GET['id'] ?? 0);
[$start, $end] = apiRange();
$filters = ['category_id' => $categoryId, 'date_from' => $start, 'date_to' => $end];

echo json_encode([
    'summary' => SaleDetail::totals($filters),
    'products' => array_map(fn($p) => [
        'item' => $p['item_description'], 'revenue' => money((float) $p['revenue']), 'units' => (int) $p['units'],
    ], SaleDetail::productsForCategory($categoryId, ['date_from' => $start, 'date_to' => $end])),
]);
