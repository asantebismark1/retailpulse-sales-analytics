<?php
require_once __DIR__ . '/Database.php';

/**
 * Session-based auth with three roles: Admin, Manager, Sales Clerk.
 * Permissions map roughly to the spec: Add Sales, Edit Sales, Delete Sales,
 * View Reports, Backup Database, Restore Database.
 */
class Auth
{
    private static array $permissions = [
        'Admin' => ['add_sales', 'edit_sales', 'delete_sales', 'view_reports', 'backup', 'restore', 'manage_users', 'manage_branches', 'manage_categories', 'manage_settings', 'manage_targets', 'view_targets'],
        'Manager' => ['add_sales', 'edit_sales', 'delete_sales', 'view_reports', 'manage_branches', 'manage_categories', 'manage_targets', 'view_targets'],
        'Sales Clerk' => ['add_sales', 'view_reports', 'view_targets'],
    ];

    public static function attempt(string $username, string $password): bool
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE username = ? AND status = "Active" LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id'       => $user['id'],
                'fullname' => $user['fullname'],
                'username' => $user['username'],
                'role'     => $user['role'],
            ];
            self::log('Login', 'users', $user['id']);
            return true;
        }
        return false;
    }

    public static function logout(): void
    {
        if (self::check()) {
            self::log('Logout', 'users', self::user()['id']);
        }
        $_SESSION = [];
        session_destroy();
    }

    public static function check(): bool
    {
        return isset($_SESSION['user']);
    }

    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public static function role(): ?string
    {
        return $_SESSION['user']['role'] ?? null;
    }

    /** Re-reads the signed-in user's row so name and role changes show immediately. */
    public static function refresh(): void
    {
        $id = self::user()['id'] ?? null;
        if (!$id) return;

        $stmt = Database::pdo()->prepare('SELECT id, fullname, username, role FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) return;

        $_SESSION['user'] = [
            'id'       => (int) $row['id'],
            'fullname' => $row['fullname'],
            'username' => $row['username'],
            'role'     => $row['role'],
        ];
    }

    public static function can(string $permission): bool
    {
        $role = self::role();
        return $role && in_array($permission, self::$permissions[$role] ?? [], true);
    }

    public static function requireLogin(): void
    {
        if (!self::check()) {
            header('Location: ' . BASE_URL . '/login.php');
            exit;
        }
    }

    public static function requirePermission(string $permission): void
    {
        self::requireLogin();
        if (!self::can($permission)) {
            http_response_code(403);
            echo '<div style="padding:2rem;font-family:sans-serif">You do not have permission to view this page.</div>';
            exit;
        }
    }

    /** Writes a row to activity_logs. Never throws — logging failures shouldn't break the app. */
    public static function log(string $action, string $table, ?int $recordId = null): void
    {
        try {
            $stmt = Database::pdo()->prepare(
                'INSERT INTO activity_logs (user_id, action, table_name, record_id) VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([self::user()['id'] ?? null, $action, $table, $recordId]);
        } catch (Throwable $e) {
            // swallow — activity logging is best-effort
        }
    }
}
