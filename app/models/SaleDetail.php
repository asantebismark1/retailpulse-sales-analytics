<?php
/**
 * Every sale line item, flattened and joined to branch/category/product.
 * This is what powers the Sales List table, all Reports, all Analytics charts,
 * and the click-through drill-downs. Nothing here looks at stock — only at
 * what was recorded as sold.
 */
class SaleDetail
{
    /** Builds the WHERE clause + params shared by every query below. */
    private static function whereClause(array $f): array
    {
        $where = [];
        $params = [];

        if (!empty($f['branch_id']))    { $where[] = 's.branch_id = ?';           $params[] = $f['branch_id']; }
        if (!empty($f['category_id']))  { $where[] = 'd.category_id = ?';         $params[] = $f['category_id']; }
        if (!empty($f['item_no']))      { $where[] = 'd.item_no = ?';             $params[] = $f['item_no']; }
        if (!empty($f['description']))  { $where[] = 'd.item_description LIKE ?';  $params[] = '%' . $f['description'] . '%'; }
        if (!empty($f['keyword']))      { $where[] = '(d.item_description LIKE ? OR d.item_no LIKE ?)'; $params[] = '%' . $f['keyword'] . '%'; $params[] = '%' . $f['keyword'] . '%'; }
        if (!empty($f['date']))         { $where[] = 's.sale_date = ?';           $params[] = $f['date']; }
        if (!empty($f['date_from']))    { $where[] = 's.sale_date >= ?';          $params[] = $f['date_from']; }
        if (!empty($f['date_to']))      { $where[] = 's.sale_date <= ?';          $params[] = $f['date_to']; }
        if (!empty($f['month'])) {
            if (preg_match('/^\d{4}-\d{2}$/', (string) $f['month'])) {
                $where[] = 'DATE_FORMAT(s.sale_date, "%Y-%m") = ?';
                $params[] = $f['month'];
            } else {
                $mNum = (int) $f['month'];
                if ($mNum >= 1 && $mNum <= 12) {
                    $yr = !empty($f['year']) ? (int) $f['year'] : (int) date('Y');
                    $where[] = 'DATE_FORMAT(s.sale_date, "%Y-%m") = ?';
                    $params[] = sprintf('%04d-%02d', $yr, $mNum);
                }
            }
        }
        if (!empty($f['year']))         { $where[] = 'YEAR(s.sale_date) = ?';     $params[] = $f['year']; }

        return [$where ? ('WHERE ' . implode(' AND ', $where)) : '', $params];
    }

    private static function baseJoin(): string
    {
        return 'FROM sale_details d
                JOIN sales s ON s.id = d.sale_id
                JOIN branches b ON b.id = s.branch_id
                LEFT JOIN categories c ON c.id = d.category_id';
    }

    /** Flat, filterable line-item list for the Sales List table and CSV/Excel export. */
    public static function search(array $f = [], int $limit = 500, int $offset = 0): array
    {
        [$whereSql, $params] = self::whereClause($f);
        $sql = 'SELECT d.*, s.id AS sale_id, s.sale_date, s.transaction_no, b.branch_name, c.category_name '
             . self::baseJoin() . ' ' . $whereSql
             . ' ORDER BY s.sale_date DESC, d.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . max(0, (int) $offset);
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Total number of line items matching the same filters as search() — used for pagination. */
    public static function countSearch(array $f = []): int
    {
        [$whereSql, $params] = self::whereClause($f);
        $sql = 'SELECT COUNT(*) ' . self::baseJoin() . ' ' . $whereSql;
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /** Revenue, units, transaction count, avg/highest/lowest sale for a filtered period — feeds KPI cards and Sales Summary Report. */
    public static function totals(array $f = []): array
    {
        [$whereSql, $params] = self::whereClause($f);
        $sql = 'SELECT
                    COALESCE(SUM(d.total), 0) AS revenue,
                    COALESCE(SUM(d.quantity), 0) AS units,
                    COUNT(DISTINCT s.id) AS transactions '
             . self::baseJoin() . ' ' . $whereSql;
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        $totals = $stmt->fetch() ?: ['revenue' => 0, 'units' => 0, 'transactions' => 0];

        // Transaction value is the sum of the matching line items of each sale.
        // Aggregating in a subquery keeps multi-line sales from being weighted
        // more heavily, and respects category/product filters.
        $txSql = 'SELECT
                    COALESCE(AVG(t.sale_total), 0) AS avg_transaction,
                    COALESCE(MAX(t.sale_total), 0) AS highest_sale,
                    COALESCE(MIN(t.sale_total), 0) AS lowest_sale
                  FROM (
                    SELECT d.sale_id, SUM(d.total) AS sale_total '
             . self::baseJoin() . ' ' . $whereSql .
             '  GROUP BY d.sale_id
                  ) t';
        $txStmt = Database::pdo()->prepare($txSql);
        $txStmt->execute($params);
        $tx = $txStmt->fetch() ?: ['avg_transaction' => 0, 'highest_sale' => 0, 'lowest_sale' => 0];

        return array_merge($totals, $tx);
    }

    /** Sales trend grouped by day/week/month/year for the dashboard line/area chart. */
    public static function trend(string $groupBy, array $f = []): array
    {
        $format = match ($groupBy) {
            'weekly' => '%x-W%v',
            'monthly' => '%Y-%m',
            'yearly' => '%Y',
            default => '%Y-%m-%d', // daily
        };
        [$whereSql, $params] = self::whereClause($f);
        $sql = "SELECT DATE_FORMAT(s.sale_date, '$format') AS period, SUM(d.total) AS revenue,
                       SUM(d.quantity) AS units, COUNT(DISTINCT s.id) AS transactions
                " . self::baseJoin() . " $whereSql
                GROUP BY period ORDER BY MIN(s.sale_date)";
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Revenue/units/transactions per branch — feeds branch bar/pie charts and rankings. */
    public static function branchPerformance(array $f = []): array
    {
        [$whereSql, $params] = self::whereClause($f);
        $sql = 'SELECT b.id AS branch_id, b.branch_name, SUM(d.total) AS revenue, SUM(d.quantity) AS units, COUNT(DISTINCT s.id) AS transactions '
             . self::baseJoin() . ' ' . $whereSql
             . ' GROUP BY b.id, b.branch_name ORDER BY revenue DESC';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Top or bottom N products by revenue (or units) — Product Performance charts + reports. */
    public static function productPerformance(array $f = [], string $orderBy = 'revenue', string $direction = 'DESC', int $limit = 10, int $offset = 0): array
    {
        [$whereSql, $params] = self::whereClause($f);
        $col = $orderBy === 'units' ? 'units' : 'revenue';
        $dir = strtoupper($direction) === 'ASC' ? 'ASC' : 'DESC';
        $sql = "SELECT d.item_no, d.item_description, SUM(d.total) AS revenue, SUM(d.quantity) AS units, COUNT(DISTINCT s.id) AS transactions
                " . self::baseJoin() . " $whereSql
                GROUP BY d.item_no, d.item_description
                ORDER BY $col $dir LIMIT " . (int) $limit . ' OFFSET ' . max(0, (int) $offset);
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Total distinct products matching the filters — pairs with productPerformance() pagination. */
    public static function countProducts(array $f = []): int
    {
        [$whereSql, $params] = self::whereClause($f);
        $sql = 'SELECT COUNT(DISTINCT d.item_no, d.item_description) ' . self::baseJoin() . ' ' . $whereSql;
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /** Revenue/units per category — Category Charts + Category Reports. */
    public static function categoryPerformance(array $f = []): array
    {
        [$whereSql, $params] = self::whereClause($f);
        $sql = 'SELECT c.id AS category_id, c.category_name, SUM(d.total) AS revenue, SUM(d.quantity) AS units, COUNT(DISTINCT s.id) AS transactions '
             . self::baseJoin() . ' ' . $whereSql
             . ' GROUP BY c.id, c.category_name ORDER BY revenue DESC';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Which branch sells a given product best — used by the Product drill-down. */
    public static function branchesForProduct(string $itemNo, array $f = []): array
    {
        $f['item_no'] = $itemNo;
        [$whereSql, $params] = self::whereClause($f);
        $sql = 'SELECT b.branch_name, SUM(d.total) AS revenue, SUM(d.quantity) AS units '
             . self::baseJoin() . ' ' . $whereSql
             . ' GROUP BY b.id, b.branch_name ORDER BY revenue DESC';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Top products within one branch — used by the Branch drill-down. */
    public static function topProductsForBranch(int $branchId, int $limit = 5, array $f = []): array
    {
        $f['branch_id'] = $branchId;
        return self::productPerformance($f, 'revenue', 'DESC', $limit);
    }

    /** Products within one category — used by the Category drill-down and Category Analytics. */
    public static function productsForCategory(int $categoryId, array $f = [], int $limit = 500, int $offset = 0): array
    {
        $f['category_id'] = $categoryId;
        return self::productPerformance($f, 'revenue', 'DESC', $limit, $offset);
    }
}
