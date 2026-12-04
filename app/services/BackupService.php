<?php
/**
 * Spec §12 — Database Backup & Restore via mysqldump / mysql CLI.
 * Requires the mysqldump/mysql binaries to be available on the server (typical on shared/VPS hosting).
 */
class BackupService
{
    public static function backup(int $userId): array
    {
        $cfg = require __DIR__ . '/../config/database.php';
        $filename = 'backup_' . date('Ymd_His') . '.sql';
        $path = STORAGE_PATH . '/backups/' . $filename;

        $dumpCmd = 'mysqldump';
        if (file_exists('c:/xampp/mysql/bin/mysqldump.exe')) {
            $dumpCmd = 'c:/xampp/mysql/bin/mysqldump.exe';
        }

        $cmd = sprintf(
            '%s --host=%s --port=%s --user=%s %s %s > %s 2>&1',
            escapeshellarg($dumpCmd),
            escapeshellarg($cfg['host']),
            escapeshellarg($cfg['port']),
            escapeshellarg($cfg['user']),
            $cfg['pass'] !== '' ? '--password=' . escapeshellarg($cfg['pass']) : '',
            escapeshellarg($cfg['name']),
            escapeshellarg($path)
        );
        exec($cmd, $output, $exitCode);

        if ($exitCode !== 0 || !file_exists($path)) {
            return ['success' => false, 'error' => implode("\n", $output) ?: 'mysqldump failed or is not installed on this server.'];
        }

        BackupHistory::create($filename, $path, $userId);
        Auth::log('Backup Database', 'company_settings', null);
        return ['success' => true, 'filename' => $filename, 'path' => $path];
    }

    public static function restore(string $uploadedFilePath): array
    {
        $cfg = require __DIR__ . '/../config/database.php';

        $mysqlCmd = 'mysql';
        if (file_exists('c:/xampp/mysql/bin/mysql.exe')) {
            $mysqlCmd = 'c:/xampp/mysql/bin/mysql.exe';
        }

        $cmd = sprintf(
            '%s --host=%s --port=%s --user=%s %s %s < %s 2>&1',
            escapeshellarg($mysqlCmd),
            escapeshellarg($cfg['host']),
            escapeshellarg($cfg['port']),
            escapeshellarg($cfg['user']),
            $cfg['pass'] !== '' ? '--password=' . escapeshellarg($cfg['pass']) : '',
            escapeshellarg($cfg['name']),
            escapeshellarg($uploadedFilePath)
        );
        exec($cmd, $output, $exitCode);

        if ($exitCode !== 0) {
            return ['success' => false, 'error' => implode("\n", $output) ?: 'Restore failed.'];
        }

        Auth::log('Restore Database', 'company_settings', null);
        return ['success' => true];
    }
}
