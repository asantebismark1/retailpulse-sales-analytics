<?php
require_once __DIR__ . '/_api_bootstrap.php';
[$start, $end] = apiRange();
$order = strtoupper(queryValue('order', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
$limit = max(1, min(50, (int) ($_GET['limit'] ?? 10)));
$filters = ['date_from' => $start, 'date_to' => $end];
if (!empty(queryValue('branch_id'))) $filters['branch_id'] = queryValue('branch_id');
if (!empty(queryValue('category_id'))) $filters['category_id'] = queryValue('category_id');
echo json_encode(SaleDetail::productPerformance($filters, 'revenue', $order, $limit));
