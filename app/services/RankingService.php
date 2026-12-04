<?php
/** Best/worst branch, product, category for a period — spec §2 "Performance Ranking" and §15 "Ranking". */
class RankingService
{
    public static function branches(array $f = []): array
    {
        $rows = SaleDetail::branchPerformance($f);
        return ['best' => $rows[0] ?? null, 'worst' => $rows ? end($rows) : null, 'all' => $rows];
    }

    public static function products(array $f = []): array
    {
        $rows = SaleDetail::productPerformance($f, 'revenue', 'DESC', 1000);
        return ['best' => $rows[0] ?? null, 'worst' => $rows ? end($rows) : null, 'all' => $rows];
    }

    public static function categories(array $f = []): array
    {
        $rows = SaleDetail::categoryPerformance($f);
        return ['best' => $rows[0] ?? null, 'worst' => $rows ? end($rows) : null, 'all' => $rows];
    }
}
