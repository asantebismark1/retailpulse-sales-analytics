<?php
class Branch
{
    public static function all(bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM branches';
        if ($activeOnly) $sql .= ' WHERE status = "Active"';
        $sql .= ' ORDER BY branch_name';
        return Database::pdo()->query($sql)->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM branches WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function create(array $d): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO branches (branch_name, branch_code, location, phone, email, status) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$d['branch_name'], $d['branch_code'], $d['location'], $d['phone'], $d['email'], $d['status'] ?? 'Active']);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function update(int $id, array $d): bool
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE branches SET branch_name=?, branch_code=?, location=?, phone=?, email=? WHERE id=?'
        );
        return $stmt->execute([$d['branch_name'], $d['branch_code'], $d['location'], $d['phone'], $d['email'], $id]);
    }

    public static function setStatus(int $id, string $status): bool
    {
        $stmt = Database::pdo()->prepare('UPDATE branches SET status = ? WHERE id = ?');
        return $stmt->execute([$status, $id]);
    }

    public static function delete(int $id): bool
    {
        $stmt = Database::pdo()->prepare('DELETE FROM branches WHERE id = ?');
        return $stmt->execute([$id]);
    }
}
