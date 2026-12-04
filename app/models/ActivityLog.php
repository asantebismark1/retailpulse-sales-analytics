<?php
class ActivityLog
{
    public static function recent(int $limit = 50): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT a.*, u.fullname FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.created_at DESC LIMIT ?'
        );
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
