<?php
class Category
{
    public static function all(): array
    {
        return Database::pdo()->query('SELECT * FROM categories ORDER BY category_name')->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM categories WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function create(string $name, ?string $description): int
    {
        $stmt = Database::pdo()->prepare('INSERT INTO categories (category_name, description) VALUES (?, ?)');
        $stmt->execute([$name, $description]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function update(int $id, string $name, ?string $description): bool
    {
        $stmt = Database::pdo()->prepare('UPDATE categories SET category_name = ?, description = ? WHERE id = ?');
        return $stmt->execute([$name, $description, $id]);
    }

    public static function delete(int $id): bool
    {
        $stmt = Database::pdo()->prepare('DELETE FROM categories WHERE id = ?');
        return $stmt->execute([$id]);
    }

    public static function search(string $term): array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM categories WHERE category_name LIKE ? ORDER BY category_name');
        $stmt->execute(["%$term%"]);
        return $stmt->fetchAll();
    }
}
