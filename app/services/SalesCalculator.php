<?php
/**
 * Central place for the "Automatic Calculations" in spec §15 — period totals plus
 * current-vs-previous-period growth. Used by the dashboard KPI cards and every report.
 */
class SalesCalculator
{
    /**
     * Returns totals for the given filter/date range, plus the same totals for the
     * immediately preceding period of equal length, plus percentage growth for each metric.
     */
    public static function periodWithGrowth(string $start, string $end, array $extraFilters = []): array
    {
        $current = SaleDetail::totals(array_merge($extraFilters, ['date_from' => $start, 'date_to' => $end]));

        $days = (new DateTime($start))->diff(new DateTime($end))->days + 1;
        $prevEnd = (new DateTime($start))->modify('-1 day')->format('Y-m-d');
        $prevStart = (new DateTime($prevEnd))->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
        $previous = SaleDetail::totals(array_merge($extraFilters, ['date_from' => $prevStart, 'date_to' => $prevEnd]));

        return [
            'current' => $current,
            'previous' => $previous,
            'growth' => [
                'revenue' => percentChange((float) $current['revenue'], (float) $previous['revenue']),
                'units' => percentChange((float) $current['units'], (float) $previous['units']),
                'transactions' => percentChange((float) $current['transactions'], (float) $previous['transactions']),
                'avg_transaction' => percentChange((float) $current['avg_transaction'], (float) $previous['avg_transaction']),
            ],
        ];
    }
}
