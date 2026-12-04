<?php
/**
 * A "sale" is a transaction header (branch, date) with one or more line items
 * in sale_details. The system only records what was sold — it never checks stock.
 */
class Sale
{
    /**
     * @param array $data ['branch_id','sale_date','created_by','items' => [['item_no','item_description','category_id','quantity','unit_price'], ...]]
     */
    public static function create(array $data): int
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            [$totalAmount, $totalQty] = self::totals($data['items']);

            $stmt = $pdo->prepare(
                'INSERT INTO sales (transaction_no, branch_id, sale_date, total_amount, total_quantity, created_by) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $txnNo = generateTransactionNo();
            $stmt->execute([$txnNo, $data['branch_id'], $data['sale_date'], $totalAmount, $totalQty, $data['created_by']]);
            $saleId = (int) $pdo->lastInsertId();

            self::insertItems($saleId, $data['items']);

            $pdo->commit();
            return $saleId;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function update(int $id, array $data): bool
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            [$totalAmount, $totalQty] = self::totals($data['items']);

            $stmt = $pdo->prepare(
                'UPDATE sales SET branch_id = ?, sale_date = ?, total_amount = ?, total_quantity = ? WHERE id = ?'
            );
            $stmt->execute([$data['branch_id'], $data['sale_date'], $totalAmount, $totalQty, $id]);

            $pdo->prepare('DELETE FROM sale_details WHERE sale_id = ?')->execute([$id]);
            self::insertItems($id, $data['items']);

            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function delete(int $id): bool
    {
        // sale_details cascade-delete via FK
        $stmt = Database::pdo()->prepare('DELETE FROM sales WHERE id = ?');
        return $stmt->execute([$id]);
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT s.*, b.branch_name FROM sales s JOIN branches b ON b.id = s.branch_id WHERE s.id = ?'
        );
        $stmt->execute([$id]);
        $sale = $stmt->fetch();
        if (!$sale) return null;

        $stmt2 = Database::pdo()->prepare(
            'SELECT d.*, c.category_name FROM sale_details d LEFT JOIN categories c ON c.id = d.category_id WHERE d.sale_id = ? ORDER BY d.id'
        );
        $stmt2->execute([$id]);
        $sale['items'] = $stmt2->fetchAll();
        return $sale;
    }

    /** Header-level list of transactions for the Sales List / recent activity, most recent first. */
    public static function transactions(array $filters = [], int $limit = 200): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['branch_id'])) { $where[] = 's.branch_id = ?'; $params[] = $filters['branch_id']; }
        if (!empty($filters['date'])) { $where[] = 's.sale_date = ?'; $params[] = $filters['date']; }
        if (!empty($filters['date_from'])) { $where[] = 's.sale_date >= ?'; $params[] = $filters['date_from']; }
        if (!empty($filters['date_to'])) { $where[] = 's.sale_date <= ?'; $params[] = $filters['date_to']; }
        if (!empty($filters['month'])) {
            if (preg_match('/^\d{4}-\d{2}$/', (string) $filters['month'])) {
                $where[] = 'DATE_FORMAT(s.sale_date, "%Y-%m") = ?';
                $params[] = $filters['month'];
            } else {
                $mNum = (int) $filters['month'];
                if ($mNum >= 1 && $mNum <= 12) {
                    $yr = !empty($filters['year']) ? (int) $filters['year'] : (int) date('Y');
                    $where[] = 'DATE_FORMAT(s.sale_date, "%Y-%m") = ?';
                    $params[] = sprintf('%04d-%02d', $yr, $mNum);
                }
            }
        }
        if (!empty($filters['year'])) { $where[] = 'YEAR(s.sale_date) = ?'; $params[] = $filters['year']; }

        $sql = 'SELECT s.*, b.branch_name,
                       (SELECT COUNT(*) FROM sale_details d WHERE d.sale_id = s.id) AS item_count
                FROM sales s JOIN branches b ON b.id = s.branch_id';
        if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= ' ORDER BY s.sale_date DESC, s.id DESC LIMIT ' . (int) $limit;

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function countAll(): int
    {
        return (int) Database::pdo()->query('SELECT COUNT(*) FROM sales')->fetchColumn();
    }

    private static function totals(array $items): array
    {
        $amount = 0.0;
        $qty = 0;
        foreach ($items as $item) {
            $amount += ((float) $item['quantity']) * ((float) $item['unit_price']);
            $qty += (int) $item['quantity'];
        }
        return [$amount, $qty];
    }

    private static function insertItems(int $saleId, array $items): void
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO sale_details (sale_id, product_id, item_no, item_description, category_id, quantity, unit_price, total)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($items as $item) {
            $lineTotal = ((float) $item['quantity']) * ((float) $item['unit_price']);
            $productId = Product::findOrCreate(
                $item['item_no'],
                $item['item_description'],
                $item['category_id'] ?: null,
                (float) $item['unit_price']
            );
            $stmt->execute([
                $saleId,
                $productId,
                $item['item_no'],
                $item['item_description'],
                $item['category_id'] ?: null,
                $item['quantity'],
                $item['unit_price'],
                $lineTotal,
            ]);
        }
    }
}
