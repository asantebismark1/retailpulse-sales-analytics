<?php
require_once __DIR__ . '/_api_bootstrap.php';
[$start, $end] = apiRange();
echo json_encode(SaleDetail::branchPerformance(['date_from' => $start, 'date_to' => $end]));
