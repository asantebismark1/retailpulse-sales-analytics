<?php
/**
 * Spec §11 — automatically detects sales/product/category decline by comparing
 * this month to last month. Call AlertEngine::run() once per dashboard load;
 * existsToday() keeps it from spamming duplicate alerts on every page hit.
 */
class AlertEngine
{
    public static function run(): void
    {
        $today = new DateTime();
        $thisMonthStart = $today->format('Y-m-01');
        $thisMonthEnd = $today->format('Y-m-d');

        // Compare like with like: month-to-date against the same number of days
        // at the start of the previous month. Comparing a partial month with a
        // full month would manufacture false declines.
        $daysElapsed   = (int) $today->format('j');
        $prevMonth     = (new DateTime($thisMonthStart))->modify('-1 month');
        $prevMonthDays = (int) $prevMonth->format('t');
        $prevEndDay    = min($daysElapsed, $prevMonthDays);
        $lastMonthStart = $prevMonth->format('Y-m-01');
        $lastMonthEnd   = $prevMonth->format('Y-m-') . sprintf('%02d', $prevEndDay);

        self::checkBranches($thisMonthStart, $thisMonthEnd, $lastMonthStart, $lastMonthEnd);
        self::checkProducts($thisMonthStart, $thisMonthEnd, $lastMonthStart, $lastMonthEnd);
        self::checkCategories($thisMonthStart, $thisMonthEnd, $lastMonthStart, $lastMonthEnd);
    }

    private static function checkBranches(string $curStart, string $curEnd, string $prevStart, string $prevEnd): void
    {
        $current = SaleDetail::branchPerformance(['date_from' => $curStart, 'date_to' => $curEnd]);
        $previous = SaleDetail::branchPerformance(['date_from' => $prevStart, 'date_to' => $prevEnd]);
        $prevByBranch = array_column($previous, null, 'branch_id');

        foreach ($current as $row) {
            $prev = $prevByBranch[$row['branch_id']] ?? null;
            if (!$prev) continue;
            $pct = percentChange((float) $row['revenue'], (float) $prev['revenue']);
            if ($pct !== null && $pct <= -ALERT_BRANCH_DECLINE_THRESHOLD && !Alert::existsToday('Branch Decline', (int) $row['branch_id'])) {
                Alert::create('Branch Decline', sprintf(
                    '%s sales decreased by %s%% compared to last month',
                    $row['branch_name'], number_format(abs($pct), 0)
                ), (int) $row['branch_id']);
            }
        }
    }

    private static function checkProducts(string $curStart, string $curEnd, string $prevStart, string $prevEnd): void
    {
        $current = SaleDetail::productPerformance(['date_from' => $curStart, 'date_to' => $curEnd], 'revenue', 'DESC', 1000);
        $previous = SaleDetail::productPerformance(['date_from' => $prevStart, 'date_to' => $prevEnd], 'revenue', 'DESC', 1000);
        $prevByItem = array_column($previous, null, 'item_no');

        foreach ($current as $row) {
            $prev = $prevByItem[$row['item_no']] ?? null;
            if (!$prev) continue;
            $pct = percentChange((float) $row['revenue'], (float) $prev['revenue']);
            $ref = Alert::productReference((string) $row['item_no']);
            if ($pct !== null && $pct <= -ALERT_PRODUCT_DECLINE_THRESHOLD && !Alert::existsToday('Product Decline', $ref)) {
                Alert::create('Product Decline', sprintf(
                    '%s sales dropped by %s%%', $row['item_description'], number_format(abs($pct), 0)
                ), $ref);
            }
        }
    }

    private static function checkCategories(string $curStart, string $curEnd, string $prevStart, string $prevEnd): void
    {
        $current = SaleDetail::categoryPerformance(['date_from' => $curStart, 'date_to' => $curEnd]);
        $previous = SaleDetail::categoryPerformance(['date_from' => $prevStart, 'date_to' => $prevEnd]);
        $prevByCat = array_column($previous, null, 'category_id');

        foreach ($current as $row) {
            if (!$row['category_id']) continue;
            $prev = $prevByCat[$row['category_id']] ?? null;
            if (!$prev) continue;
            $pct = percentChange((float) $row['revenue'], (float) $prev['revenue']);
            if ($pct !== null && $pct <= -ALERT_CATEGORY_DECLINE_THRESHOLD && !Alert::existsToday('Category Decline', (int) $row['category_id'])) {
                Alert::create('Category Decline', sprintf(
                    '%s category revenue reduced by %s%%', $row['category_name'], number_format(abs($pct), 0)
                ), (int) $row['category_id']);
            }
        }
    }
}
