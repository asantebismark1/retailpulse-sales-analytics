<?php
class Product
{
    public static function all(): array
    {
        return Database::pdo()->query(
            'SELECT p.*, c.category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id ORDER BY p.item_description'
        )->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM products WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function findByItemNo(string $itemNo): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM products WHERE item_no = ?');
        $stmt->execute([$itemNo]);
        return $stmt->fetch() ?: null;
    }

    public static function search(string $term): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM products WHERE item_no LIKE ? OR item_description LIKE ? ORDER BY item_description LIMIT 20'
        );
        $stmt->execute(["%$term%", "%$term%"]);
        return $stmt->fetchAll();
    }

    /** Registers (or updates the reference price of) a product the moment it's sold. Not inventory — just a lookup cache. */
    public static function findOrCreate(string $itemNo, string $description, ?int $categoryId, float $price): int
    {
        $existing = self::findByItemNo($itemNo);
        if ($existing) {
            $stmt = Database::pdo()->prepare(
                'UPDATE products SET item_description = ?, category_id = ?, default_price = ? WHERE id = ?'
            );
            $stmt->execute([$description, $categoryId, $price, $existing['id']]);
            return (int) $existing['id'];
        }
        $stmt = Database::pdo()->prepare(
            'INSERT INTO products (item_no, item_description, category_id, default_price) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$itemNo, $description, $categoryId, $price]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function delete(int $id): bool
    {
        $stmt = Database::pdo()->prepare('DELETE FROM products WHERE id = ?');
        return $stmt->execute([$id]);
    }
}
