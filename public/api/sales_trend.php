<?php
require_once __DIR__ . '/_api_bootstrap.php';

$period = in_array(queryValue('period'), ['weekly', 'monthly', 'yearly'], true) ? queryValue('period') : 'weekly';

// Trend charts default to a sensible lookback window per granularity unless explicit dates are given.
if (!empty(queryValue('date_from')) && !empty(queryValue('date_to'))) {
    [$start, $end] = [queryValue('date_from'), queryValue('date_to')];
} else {
    $end = date('Y-m-d');
    $start = match ($period) {
        'weekly' => (new DateTime())->modify('-12 weeks')->format('Y-m-d'),
        'monthly' => (new DateTime())->modify('-12 months')->format('Y-m-d'),
        'yearly' => (new DateTime())->modify('-5 years')->format('Y-m-d'),
        default => (new DateTime())->modify('-12 weeks')->format('Y-m-d'),
    };
}

$branchId = queryValue('branch_id');
$itemNo = queryValue('item_no');
$filters = ['date_from' => $start, 'date_to' => $end];
if ($branchId) $filters['branch_id'] = $branchId;
if ($itemNo) $filters['item_no'] = $itemNo;

echo json_encode(SaleDetail::trend($period, $filters));
