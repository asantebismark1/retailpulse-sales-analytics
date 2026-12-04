<?php
class BackupHistory
{
    public static function all(?int $limit = null, int $offset = 0): array
    {
        $sql = 'SELECT b.*, u.fullname FROM backup_history b LEFT JOIN users u ON u.id = b.created_by ORDER BY b.created_at DESC';
        if ($limit !== null) {
            $sql .= ' LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);
        }
        return Database::pdo()->query($sql)->fetchAll();
    }

    public static function count(): int
    {
        return (int) Database::pdo()->query('SELECT COUNT(*) FROM backup_history')->fetchColumn();
    }

    public static function create(string $filename, string $location, ?int $userId): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO backup_history (filename, backup_location, created_by) VALUES (?, ?, ?)'
        );
        $stmt->execute([$filename, $location, $userId]);
        return (int) Database::pdo()->lastInsertId();
    }
}
