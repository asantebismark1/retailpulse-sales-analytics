<?php
class SalesTarget
{
    /**
     * Get the permanent monthly target for a specific shop.
     */
    public static function getShopTarget(int $branchId): ?array
    {
        $stmt = Database::pdo()->prepare('
            SELECT t.*, b.branch_name, b.branch_code, b.status AS branch_status
            FROM sales_targets t
            JOIN branches b ON b.id = t.branch_id
            WHERE t.branch_id = ?
            ORDER BY t.id DESC
            LIMIT 1
        ');
        $stmt->execute([$branchId]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Set or update a permanent recurring monthly target for a shop.
     * This target applies permanently to every month and year.
     */
    public static function setShopTarget(int $branchId, float $amount): bool
    {
        $pdo = Database::pdo();
        $existing = self::getShopTarget($branchId);

        if ($existing) {
            $stmt = $pdo->prepare('UPDATE sales_targets SET target_amount = ? WHERE branch_id = ?');
            return $stmt->execute([$amount, $branchId]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO sales_targets (branch_id, target_month, target_amount) VALUES (?, "2000-01-01", ?)');
            return $stmt->execute([$branchId, $amount]);
        }
    }

    /**
     * Delete a shop's permanent target.
     */
    public static function deleteShopTarget(int $branchId): bool
    {
        $stmt = Database::pdo()->prepare('DELETE FROM sales_targets WHERE branch_id = ?');
        return $stmt->execute([$branchId]);
    }

    /**
     * Retrieve target summaries for all shops evaluated against a specific month and year.
     * Each shop has its permanent monthly target, and we calculate how it performed in the given month/year.
     */
    public static function getShopSummaries(int $year, int $monthNum, ?int $filterBranchId = null): array
    {
        $pdo = Database::pdo();
        $monthStr = sprintf('%04d-%02d', $year, $monthNum);

        $params = [$monthStr, $year];
        $where = '';
        if ($filterBranchId && $filterBranchId > 0) {
            $where = 'AND b.id = ?';
            $params[] = $filterBranchId;
        }

        // Fetch each shop with its permanent target, actual sales for the selected month, and year sales
        $sql = "
            SELECT 
                b.id AS branch_id,
                b.branch_name,
                b.branch_code,
                b.status AS branch_status,
                t.id AS target_id,
                COALESCE(t.target_amount, 0) AS monthly_target,
                COALESCE(ms.month_sales, 0) AS month_actual,
                COALESCE(ys.year_sales, 0) AS year_actual
            FROM branches b
            LEFT JOIN (
                SELECT t.branch_id, t.target_amount, t.id
                FROM sales_targets t
                INNER JOIN (
                    SELECT branch_id, MAX(id) AS max_id
                    FROM sales_targets
                    GROUP BY branch_id
                ) latest ON latest.max_id = t.id
            ) t ON t.branch_id = b.id
            LEFT JOIN (
                SELECT branch_id, SUM(total_amount) AS month_sales
                FROM sales
                WHERE DATE_FORMAT(sale_date, '%Y-%m') = ?
                GROUP BY branch_id
            ) ms ON ms.branch_id = b.id
            LEFT JOIN (
                SELECT branch_id, SUM(total_amount) AS year_sales
                FROM sales
                WHERE YEAR(sale_date) = ?
                GROUP BY branch_id
            ) ys ON ys.branch_id = b.id
            WHERE 1=1 $where
            ORDER BY monthly_target DESC, b.branch_name ASC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$r) {
            $monthlyTarget = (float) $r['monthly_target'];
            $monthActual = (float) $r['month_actual'];
            $hasTarget = $monthlyTarget > 0;

            $variance = $monthActual - $monthlyTarget;
            $percent = $hasTarget ? round(($monthActual / $monthlyTarget) * 100, 1) : 0.0;

            if (!$hasTarget) {
                $status = 'No Target';
            } elseif ($monthActual >= $monthlyTarget) {
                $status = 'Met';
            } elseif ($percent >= 75) {
                $status = 'On Track';
            } elseif ($percent >= 40) {
                $status = 'In Progress';
            } else {
                $status = 'Behind';
            }

            $r['has_target'] = $hasTarget;
            $r['variance'] = $variance;
            $r['progress_percent'] = $percent;
            $r['status'] = $status;
        }
        unset($r);

        return $rows;
    }

    /**
     * Finds a target row by ID.
     */
    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('
            SELECT t.*, b.branch_name, b.branch_code
            FROM sales_targets t
            JOIN branches b ON b.id = t.branch_id
            WHERE t.id = ?
            LIMIT 1
        ');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Latest recurring monthly target for every branch, keyed by branch id.
     * Used by reports that need the full target map in one query.
     */
    public static function targetMap(): array
    {
        $stmt = Database::pdo()->query('
            SELECT t.branch_id, t.target_amount
            FROM sales_targets t
            INNER JOIN (
                SELECT branch_id, MAX(id) AS id
                FROM sales_targets
                GROUP BY branch_id
            ) latest ON latest.id = t.id
        ');

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int) $row['branch_id']] = (float) $row['target_amount'];
        }
        return $map;
    }

    /**
     * Sales totals grouped by branch and calendar month for a year.
     * Returns [branch_id => [month_number => total]].
     */
    public static function monthlyActuals(int $year, ?int $branchId = null): array
    {
        $sql = "SELECT branch_id, MONTH(sale_date) AS m, SUM(total_amount) AS total
                FROM sales
                WHERE YEAR(sale_date) = ?";
        $params = [$year];
        if ($branchId && $branchId > 0) {
            $sql .= ' AND branch_id = ?';
            $params[] = $branchId;
        }
        $sql .= ' GROUP BY branch_id, MONTH(sale_date)';

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);

        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['branch_id']][(int) $row['m']] = (float) $row['total'];
        }
        return $out;
    }

    /**
     * 12-month comparison of actual sales against the shop's permanent monthly target for any year.
     * If branchId = 0, aggregates for all shops (network total).
     */
    public static function monthlyComparison(int $branchId, int $year): array
    {
        $pdo = Database::pdo();

        // 1. Permanent monthly target
        if ($branchId > 0) {
            $targetRow = self::getShopTarget($branchId);
            $monthlyTarget = $targetRow ? (float) $targetRow['target_amount'] : 0.0;
        } else {
            // Sum of all shops' permanent monthly targets
            $monthlyTarget = (float) $pdo->query('
                SELECT COALESCE(SUM(t.target_amount), 0)
                FROM sales_targets t
                INNER JOIN (
                    SELECT branch_id, MAX(id) AS max_id
                    FROM sales_targets
                    GROUP BY branch_id
                ) latest ON latest.max_id = t.id
            ')->fetchColumn();
        }

        // 2. Monthly sales for that year
        if ($branchId > 0) {
            $stmt = $pdo->prepare("
                SELECT DATE_FORMAT(sale_date, '%m') AS m, SUM(total_amount) AS total_sales
                FROM sales
                WHERE branch_id = ? AND YEAR(sale_date) = ?
                GROUP BY DATE_FORMAT(sale_date, '%m')
            ");
            $stmt->execute([$branchId, $year]);
        } else {
            $stmt = $pdo->prepare("
                SELECT DATE_FORMAT(sale_date, '%m') AS m, SUM(total_amount) AS total_sales
                FROM sales
                WHERE YEAR(sale_date) = ?
                GROUP BY DATE_FORMAT(sale_date, '%m')
            ");
            $stmt->execute([$year]);
        }
        $salesRaw = $stmt->fetchAll();
        $salesByMonth = [];
        foreach ($salesRaw as $s) {
            $m = (int) $s['m'];
            $salesByMonth[$m] = (float) $s['total_sales'];
        }

        // 3. Assemble 12 months data
        $months = [];
        $totalTarget = $monthlyTarget * 12;
        $totalActual = 0.0;
        $metCount = 0;
        $monthShort = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Aug',
            9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec'
        ];

        for ($m = 1; $m <= 12; $m++) {
            $actualAmt = $salesByMonth[$m] ?? 0.0;
            $variance = $actualAmt - $monthlyTarget;
            $percent = $monthlyTarget > 0 ? round(($actualAmt / $monthlyTarget) * 100, 1) : 0.0;

            if ($monthlyTarget > 0 && $actualAmt >= $monthlyTarget) {
                $metCount++;
            }

            $totalActual += $actualAmt;

            $months[] = [
                'month_num'   => $m,
                'month_short' => $monthShort[$m],
                'target'      => $monthlyTarget,
                'actual'      => $actualAmt,
                'variance'    => $variance,
                'percent'     => $percent,
                'met'         => ($monthlyTarget > 0 && $actualAmt >= $monthlyTarget),
            ];
        }

        $overallPercent = $totalTarget > 0 ? round(($totalActual / $totalTarget) * 100, 1) : 0.0;

        return [
            'year'            => $year,
            'branch_id'       => $branchId,
            'monthly_target'  => $monthlyTarget,
            'months'          => $months,
            'total_target'    => $totalTarget,
            'total_actual'    => $totalActual,
            'total_variance'  => $totalActual - $totalTarget,
            'overall_percent' => $overallPercent,
            'met_count'       => $metCount,
        ];
    }
}
