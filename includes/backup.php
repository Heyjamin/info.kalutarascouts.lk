<?php
/**
 * Full SQL backups of this portal's database (kalutar1_info).
 * Files stay outside direct web access and are downloaded only by an administrator.
 */

function ensure_system_backup_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    @$conn->query(
        "CREATE TABLE IF NOT EXISTS `system_backup` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `kind` ENUM('manual','weekly','monthly') NOT NULL DEFAULT 'manual',
          `period_key` VARCHAR(20) NOT NULL DEFAULT '',
          `filename` VARCHAR(180) NOT NULL,
          `byte_size` BIGINT UNSIGNED NOT NULL DEFAULT 0,
          `sha256` CHAR(64) NOT NULL DEFAULT '',
          `created_by` VARCHAR(80) NULL,
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_sb_kind` (`kind`, `period_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $dir = backup_storage_dir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $ht = $dir . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Require all denied\nDeny from all\n");
    }
}

function backup_storage_dir(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups';
}

function backup_period_key(string $kind): string
{
    if ($kind === 'weekly') {
        return date('o-\WW');
    }
    if ($kind === 'monthly') {
        return date('Y-m');
    }
    return date('Ymd-His');
}

/**
 * @return array{ok:bool,error?:string,id?:int,path?:string}
 */
function backup_create(mysqli $conn, string $kind, ?string $actor = null): array
{
    ensure_system_backup_schema($conn);
    if (!in_array($kind, ['manual', 'weekly', 'monthly'], true)) {
        return ['ok' => false, 'error' => 'Choose a manual, weekly, or monthly backup.'];
    }
    $dir = backup_storage_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
        return ['ok' => false, 'error' => 'The backup folder could not be created.'];
    }
    $period = backup_period_key($kind);
    $token = bin2hex(random_bytes(8));
    $filename = 'kalutar1_info-' . $kind . '-' . $period . '-' . $token . '.sql';
    $path = $dir . DIRECTORY_SEPARATOR . $filename;
    $fh = @fopen($path, 'wb');
    if (!$fh) {
        return ['ok' => false, 'error' => 'Could not write the backup file.'];
    }
    $dbRes = $conn->query('SELECT DATABASE()');
    $dbName = 'kalutar1_info';
    if ($dbRes && ($dbRow = $dbRes->fetch_row())) {
        $dbName = (string) ($dbRow[0] ?? $dbName);
    }
    if ($dbRes) {
        $dbRes->free();
    }
    fwrite($fh, "-- Kalutara District Scout Association portal backup\n");
    fwrite($fh, '-- Database: ' . $dbName . "\n");
    fwrite($fh, '-- Created: ' . date('Y-m-d H:i:s') . "\n");
    fwrite($fh, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");

    $tables = [];
    $list = $conn->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
    while ($list && ($row = $list->fetch_row())) {
        $tables[] = (string) $row[0];
    }
    if ($list) {
        $list->free();
    }
    foreach ($tables as $table) {
        $safe = '`' . str_replace('`', '``', $table) . '`';
        fwrite($fh, 'DROP TABLE IF EXISTS ' . $safe . ";\n");
        $create = $conn->query('SHOW CREATE TABLE ' . $safe);
        $createRow = $create ? $create->fetch_assoc() : null;
        if ($create) {
            $create->free();
        }
        $ddl = (string) ($createRow['Create Table'] ?? '');
        if ($ddl === '') {
            fclose($fh);
            @unlink($path);
            return ['ok' => false, 'error' => 'Could not read the structure of ' . $table . '.'];
        }
        fwrite($fh, $ddl . ";\n\n");
        $offset = 0;
        $batch = 200;
        while (true) {
            $res = $conn->query('SELECT * FROM ' . $safe . ' LIMIT ' . (int) $offset . ',' . (int) $batch);
            if (!$res) {
                break;
            }
            $n = 0;
            $cols = [];
            while ($row = $res->fetch_assoc()) {
                $n++;
                if ($cols === []) {
                    $cols = array_keys($row);
                }
                $vals = [];
                foreach ($row as $value) {
                    $vals[] = backup_sql_literal($conn, $value);
                }
                $colSql = implode(',', array_map(static function ($c) {
                    return '`' . str_replace('`', '``', $c) . '`';
                }, $cols));
                fwrite($fh, 'INSERT INTO ' . $safe . ' (' . $colSql . ') VALUES (' . implode(',', $vals) . ");\n");
            }
            $res->free();
            if ($n < $batch) {
                break;
            }
            $offset += $batch;
        }
        fwrite($fh, "\n");
    }
    fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
    fclose($fh);
    $size = (int) filesize($path);
    $hash = hash_file('sha256', $path) ?: '';
    $actor = $actor ?? (function_exists('finance_actor') ? finance_actor() : 'cron');

    if ($kind !== 'manual') {
        $old = $conn->prepare('SELECT id, filename FROM system_backup WHERE kind = ? AND period_key = ?');
        if ($old) {
            $old->bind_param('ss', $kind, $period);
            $old->execute();
            $res = $old->get_result();
            while ($res && ($row = $res->fetch_assoc())) {
                backup_delete_file((string) $row['filename']);
                $conn->query('DELETE FROM system_backup WHERE id = ' . (int) $row['id']);
            }
            $old->close();
        }
    }

    $stmt = $conn->prepare(
        'INSERT INTO system_backup (kind, period_key, filename, byte_size, sha256, created_by) VALUES (?,?,?,?,?,?)'
    );
    if (!$stmt) {
        @unlink($path);
        return ['ok' => false, 'error' => 'Could not record the backup.'];
    }
    $stmt->bind_param('sssiss', $kind, $period, $filename, $size, $hash, $actor);
    if (!$stmt->execute()) {
        $stmt->close();
        @unlink($path);
        return ['ok' => false, 'error' => 'Could not record the backup.'];
    }
    $id = (int) $stmt->insert_id;
    $stmt->close();
    backup_prune($conn, $kind);
    if (function_exists('finance_audit')) {
        finance_audit($conn, 'backup.create', 'system_backup', $id, ['kind' => $kind, 'period' => $period, 'bytes' => $size]);
    }
    return ['ok' => true, 'id' => $id, 'path' => $path];
}

function backup_sql_literal(mysqli $conn, $value): string
{
    if ($value === null) {
        return 'NULL';
    }
    return '\'' . $conn->real_escape_string((string) $value) . '\'';
}

function backup_prune(mysqli $conn, string $kind): void
{
    $keep = $kind === 'weekly' ? 8 : ($kind === 'monthly' ? 12 : 0);
    if ($keep <= 0) {
        return;
    }
    $res = @$conn->query(
        'SELECT id, filename FROM system_backup WHERE kind = \'' . $conn->real_escape_string($kind) . '\' ORDER BY id DESC'
    );
    $i = 0;
    while ($res && ($row = $res->fetch_assoc())) {
        $i++;
        if ($i <= $keep) {
            continue;
        }
        backup_delete_file((string) $row['filename']);
        $conn->query('DELETE FROM system_backup WHERE id = ' . (int) $row['id']);
    }
    if ($res) {
        $res->free();
    }
}

function backup_delete_file(string $filename): void
{
    $path = backup_resolve_path($filename);
    if ($path !== null && is_file($path)) {
        @unlink($path);
    }
}

function backup_resolve_path(string $filename): ?string
{
    $filename = basename($filename);
    if ($filename === '' || !preg_match('/^[A-Za-z0-9._-]+$/', $filename)) {
        return null;
    }
    $dir = realpath(backup_storage_dir());
    if ($dir === false) {
        return null;
    }
    $path = $dir . DIRECTORY_SEPARATOR . $filename;
    if (!is_file($path)) {
        return null;
    }
    $real = realpath($path);
    if ($real === false || !str_starts_with($real, $dir . DIRECTORY_SEPARATOR)) {
        return null;
    }
    return $real;
}

/** @return list<array<string,mixed>> */
function backup_list(mysqli $conn): array
{
    ensure_system_backup_schema($conn);
    $rows = [];
    $res = @$conn->query('SELECT * FROM system_backup ORDER BY id DESC LIMIT 100');
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    if ($res) {
        $res->free();
    }
    return $rows;
}

/**
 * @return array{ok:bool,error?:string}
 */
function backup_remove(mysqli $conn, int $id): array
{
    ensure_system_backup_schema($conn);
    $stmt = $conn->prepare('SELECT filename FROM system_backup WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not load the backup.'];
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$row) {
        return ['ok' => false, 'error' => 'Backup not found.'];
    }
    backup_delete_file((string) $row['filename']);
    $conn->query('DELETE FROM system_backup WHERE id = ' . (int) $id);
    if (function_exists('finance_audit')) {
        finance_audit($conn, 'backup.delete', 'system_backup', $id, ['filename' => $row['filename']]);
    }
    return ['ok' => true];
}
