<?php
require_once __DIR__ . '/_api_bootstrap.php';
[$start, $end] = apiRange();
$filters = [];
if (!empty(queryValue('branch_id'))) $filters['branch_id'] = queryValue('branch_id');
echo json_encode(SalesCalculator::periodWithGrowth($start, $end, $filters));
