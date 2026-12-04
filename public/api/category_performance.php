<?php
require_once __DIR__ . '/_api_bootstrap.php';
[$start, $end] = apiRange();
$filters = ['date_from' => $start, 'date_to' => $end];
if (!empty(queryValue('branch_id'))) $filters['branch_id'] = queryValue('branch_id');
echo json_encode(SaleDetail::categoryPerformance($filters));
