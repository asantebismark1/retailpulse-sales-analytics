<?php
require_once __DIR__ . '/../../app/includes/auth_check.php';
Auth::requirePermission('view_reports');

$filter = queryValue('filter', 'q'.currentQuarter());
$year   = resolveFilterYear(queryValue('year'));
$month  = queryValue('month');
[$start, $end] = resolveDateRange($filter, queryValue('date_from'), queryValue('date_to'), $year, $month);
$branchId = queryValue('branch_id');
$report = queryValue('report', 'summary');
$format = queryValue('format', 'csv');
$granularity = in_array(queryValue('granularity'), ['weekly', 'monthly', 'yearly'], true) ? queryValue('granularity') : 'monthly';

$days     = (new DateTime($start))->diff(new DateTime($end))->days + 1;
$prevEnd  = (new DateTime($start))->modify('-1 day')->format('Y-m-d');
$prevStart= (new DateTime($prevEnd))->modify('-' . max(0, $days - 1) . ' days')->format('Y-m-d');

$f = ['date_from' => $start, 'date_to' => $end];
if ($branchId) $f['branch_id'] = $branchId;

$company = CompanySetting::get();
$periodLabel = filterLabel($filter, $year, $month);

if ($format === 'excel') {
    require_once __DIR__ . '/../../app/services/SimpleXlsx.php';
    require_once __DIR__ . '/../../app/services/CorporateWorkbook.php';
    try {
        CorporateWorkbook::download([
            'company'      => $company,
            'report'       => $report,
            'period_label' => $periodLabel,
            'granularity'  => $granularity,
            'start'        => $start,
            'end'          => $end,
            'prev_start'   => $prevStart,
            'prev_end'     => $prevEnd,
            'branch_id'    => $branchId ?: null,
        ]);
    } catch (Throwable $e) {
        // Fallback to legacy export if the enhanced workbook fails
        switch ($report) {
            case 'branch':
                $headers = ['Branch', 'Revenue', 'Transactions', 'Units Sold'];
                $rows = array_map(fn($r) => [$r['branch_name'], $r['revenue'], $r['transactions'], $r['units']], SaleDetail::branchPerformance($f));
                break;
            case 'product':
                $headers = ['Item No', 'Product', 'Qty Sold', 'Revenue', 'Transactions'];
                $productCount = max(1, SaleDetail::countProducts($f));
                $rows = array_map(fn($r) => [$r['item_no'], $r['item_description'], $r['units'], $r['revenue'], $r['transactions']], SaleDetail::productPerformance($f, 'revenue', 'DESC', $productCount));
                break;
            case 'category':
                $headers = ['Category', 'Revenue', 'Units Sold', 'Transactions'];
                $rows = array_map(fn($r) => [$r['category_name'] ?? 'Uncategorized', $r['revenue'], $r['units'], $r['transactions']], SaleDetail::categoryPerformance($f));
                break;
            case 'trend':
                $headers = ['Period', 'Revenue', 'Units', 'Transactions'];
                $rows = array_map(fn($r) => [$r['period'], $r['revenue'], $r['units'], $r['transactions'] ?? 0], SaleDetail::trend($granularity, $f));
                break;
            case 'summary':
            default:
                $t = SaleDetail::totals($f);
                $headers = ['Metric', 'Value'];
                $rows = [
                    ['Total Revenue', $t['revenue']],
                    ['Total Quantity Sold', $t['units']],
                    ['Total Transactions', $t['transactions']],
                    ['Average Sale Value', $t['avg_transaction']],
                    ['Highest Sale', $t['highest_sale']],
                    ['Lowest Sale', $t['lowest_sale']],
                ];
                break;
        }
        ExportService::excel($rows, $headers, $filename, $title);
        exit;
    }
    exit;
}

$title = ucfirst($report) . ' Report — ' . $periodLabel . ' (' . $start . ' to ' . $end . ')';
$filename = 'report_' . $report . '_' . date('Ymd');

switch ($report) {
    case 'branch':
        $headers = ['Branch', 'Revenue', 'Transactions', 'Units Sold'];
        $rows = array_map(fn($r) => [$r['branch_name'], $r['revenue'], $r['transactions'], $r['units']], SaleDetail::branchPerformance($f));
        break;

    case 'product':
        $headers = ['Item No', 'Product', 'Qty Sold', 'Revenue', 'Transactions'];
        $productCount = max(1, SaleDetail::countProducts($f));
        $rows = array_map(fn($r) => [$r['item_no'], $r['item_description'], $r['units'], $r['revenue'], $r['transactions']], SaleDetail::productPerformance($f, 'revenue', 'DESC', $productCount));
        break;

    case 'category':
        $headers = ['Category', 'Revenue', 'Units Sold', 'Transactions'];
        $rows = array_map(fn($r) => [$r['category_name'] ?? 'Uncategorized', $r['revenue'], $r['units'], $r['transactions']], SaleDetail::categoryPerformance($f));
        break;

    case 'trend':
        $headers = ['Period', 'Revenue', 'Units', 'Transactions'];
        $rows = array_map(fn($r) => [$r['period'], $r['revenue'], $r['units'], $r['transactions'] ?? 0], SaleDetail::trend($granularity, $f));
        break;

    case 'summary':
    default:
        $t = SaleDetail::totals($f);
        $headers = ['Metric', 'Value'];
        $rows = [
            ['Total Revenue', $t['revenue']],
            ['Total Quantity Sold', $t['units']],
            ['Total Transactions', $t['transactions']],
            ['Average Sale Value', $t['avg_transaction']],
            ['Highest Sale', $t['highest_sale']],
            ['Lowest Sale', $t['lowest_sale']],
        ];
        break;
}

ExportService::csv($rows, $headers, $filename);

