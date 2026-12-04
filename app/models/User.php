<?php
class User
{
    public static function all(): array
    {
        return Database::pdo()->query('SELECT id, fullname, username, role, status, created_at FROM users ORDER BY fullname')->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT id, fullname, username, role, status, created_at FROM users WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function findByUsername(string $username): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE username = ?');
        $stmt->execute([$username]);
        return $stmt->fetch() ?: null;
    }

    public static function create(string $fullname, string $username, string $password, string $role): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO users (fullname, username, password, role) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$fullname, $username, password_hash($password, PASSWORD_BCRYPT), $role]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function update(int $id, string $fullname, string $role, string $status): bool
    {
        $stmt = Database::pdo()->prepare('UPDATE users SET fullname = ?, role = ?, status = ? WHERE id = ?');
        return $stmt->execute([$fullname, $role, $status, $id]);
    }

    public static function updatePassword(int $id, string $newPassword): bool
    {
        $stmt = Database::pdo()->prepare('UPDATE users SET password = ? WHERE id = ?');
        return $stmt->execute([password_hash($newPassword, PASSWORD_BCRYPT), $id]);
    }

    public static function delete(int $id): bool
    {
        $stmt = Database::pdo()->prepare('UPDATE users SET status = "Inactive" WHERE id = ?');
        return $stmt->execute([$id]);
    }
}
