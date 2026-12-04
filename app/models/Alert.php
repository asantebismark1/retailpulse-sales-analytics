<?php
class Alert
{
    public static function all(?string $status = null, ?int $limit = null, int $offset = 0): array
    {
        $sql = 'SELECT * FROM alerts';
        $params = [];
        if ($status) {
            $sql .= ' WHERE status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY created_at DESC';
        if ($limit !== null) {
            $sql .= ' LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);
        }
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Total alerts, optionally filtered by status — pairs with all() pagination. */
    public static function count(?string $status = null): int
    {
        $sql = 'SELECT COUNT(*) FROM alerts';
        $params = [];
        if ($status) {
            $sql .= ' WHERE status = ?';
            $params[] = $status;
        }
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public static function create(string $type, string $message, ?int $referenceId = null): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO alerts (alert_type, message, reference_id) VALUES (?, ?, ?)'
        );
        $stmt->execute([$type, $message, $referenceId]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function markRead(int $id): bool
    {
        $stmt = Database::pdo()->prepare('UPDATE alerts SET status = "Read" WHERE id = ?');
        return $stmt->execute([$id]);
    }

    public static function markAllRead(): int
    {
        $stmt = Database::pdo()->prepare('UPDATE alerts SET status = "Read" WHERE status = "Unread"');
        $stmt->execute();
        return $stmt->rowCount();
    }

    /** Deletes the given alerts. Ids are cast to int, so the query stays safe. */
    public static function deleteMany(array $ids): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0)));
        if (!$ids) {
            return 0;
        }

        $stmt = Database::pdo()->prepare(
            'DELETE FROM alerts WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'
        );
        $stmt->execute($ids);
        return $stmt->rowCount();
    }

    /** Deletes every alert, or only those matching a status (Unread / Read). */
    public static function deleteAll(?string $status = null): int
    {
        if ($status) {
            $stmt = Database::pdo()->prepare('DELETE FROM alerts WHERE status = ?');
            $stmt->execute([$status]);
        } else {
            $stmt = Database::pdo()->prepare('DELETE FROM alerts');
            $stmt->execute();
        }
        return $stmt->rowCount();
    }

    public static function unreadCount(): int
    {
        return (int) Database::pdo()->query('SELECT COUNT(*) FROM alerts WHERE status = "Unread"')->fetchColumn();
    }

    /** Avoids raising the same alert twice within a given day. */
    public static function existsToday(string $type, int $referenceId): bool
    {
        $stmt = Database::pdo()->prepare(
            'SELECT COUNT(*) FROM alerts WHERE alert_type = ? AND reference_id = ? AND DATE(created_at) = CURDATE()'
        );
        $stmt->execute([$type, $referenceId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Reference for product alerts. crc32() is unsigned and can exceed the
     * signed INT range of alerts.reference_id, which makes duplicate checks
     * fail; masking to 31 bits keeps the value storable and stable.
     */
    public static function productReference(string $itemNo): int
    {
        return crc32($itemNo) & 0x7FFFFFFF;
    }
}
