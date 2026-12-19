<?php
/**
 * Full SQL backups of this portal's database (kalutar1_info).
 * Includes tables, views, triggers, stored procedures, functions, and events.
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
    $dumpError = backup_write_dump($conn, $fh, $dbName);
    fclose($fh);
    if ($dumpError !== null) {
        @unlink($path);
        return ['ok' => false, 'error' => $dumpError];
    }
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

function backup_ident(string $name): string
{
    return '`' . str_replace('`', '``', $name) . '`';
}

/**
 * Write a restore-ready dump of the current database.
 *
 * @param resource $fh
 */
function backup_write_dump(mysqli $conn, $fh, string $dbName): ?string
{
    fwrite($fh, "-- Kalutara District Scout Association portal backup\n");
    fwrite($fh, '-- Database: ' . $dbName . "\n");
    fwrite($fh, '-- Created: ' . date('Y-m-d H:i:s') . "\n");
    fwrite($fh, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");

    $views = backup_list_names($conn, "SHOW FULL TABLES WHERE Table_type = 'VIEW'");
    if ($views === null) {
        return 'Could not list database views.';
    }
    foreach ($views as $view) {
        fwrite($fh, 'DROP VIEW IF EXISTS ' . backup_ident($view) . ";\n");
    }
    if ($views) {
        fwrite($fh, "\n");
    }

    $tables = backup_list_names($conn, "SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
    if ($tables === null) {
        return 'Could not list database tables.';
    }
    foreach ($tables as $table) {
        $safe = backup_ident($table);
        fwrite($fh, 'DROP TABLE IF EXISTS ' . $safe . ";\n");
        $create = $conn->query('SHOW CREATE TABLE ' . $safe);
        $createRow = $create ? $create->fetch_assoc() : null;
        if ($create) {
            $create->free();
        }
        $ddl = (string) ($createRow['Create Table'] ?? '');
        if ($ddl === '') {
            return 'Could not read the structure of ' . $table . '.';
        }
        fwrite($fh, $ddl . ";\n\n");
        $offset = 0;
        $batch = 200;
        while (true) {
            $res = $conn->query('SELECT * FROM ' . $safe . ' LIMIT ' . (int) $offset . ',' . (int) $batch);
            if (!$res) {
                return 'Could not read the rows of ' . $table . '.';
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
                    return backup_ident((string) $c);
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

    $viewError = backup_dump_views($conn, $fh, $views);
    if ($viewError !== null) {
        return $viewError;
    }
    $routineError = backup_dump_routines($conn, $fh);
    if ($routineError !== null) {
        return $routineError;
    }
    $triggerError = backup_dump_triggers($conn, $fh);
    if ($triggerError !== null) {
        return $triggerError;
    }
    $eventError = backup_dump_events($conn, $fh);
    if ($eventError !== null) {
        return $eventError;
    }

    fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
    return null;
}

/**
 * @return list<string>|null
 */
function backup_list_names(mysqli $conn, string $sql): ?array
{
    $list = $conn->query($sql);
    if (!$list) {
        return null;
    }
    $names = [];
    while ($row = $list->fetch_row()) {
        $names[] = (string) $row[0];
    }
    $list->free();
    return $names;
}

/**
 * @param resource $fh
 * @param list<string> $views
 */
function backup_dump_views(mysqli $conn, $fh, array $views): ?string
{
    if (!$views) {
        return null;
    }
    fwrite($fh, "-- Views\n");
    foreach (backup_order_views($conn, $views) as $view) {
        $safe = backup_ident($view);
        $create = $conn->query('SHOW CREATE VIEW ' . $safe);
        $createRow = $create ? $create->fetch_assoc() : null;
        if ($create) {
            $create->free();
        }
        $ddl = (string) ($createRow['Create View'] ?? '');
        if ($ddl === '') {
            return 'Could not read the view ' . $view . '.';
        }
        fwrite($fh, 'DROP VIEW IF EXISTS ' . $safe . ";\n");
        fwrite($fh, $ddl . ";\n\n");
    }
    return null;
}

/**
 * @param list<string> $views
 * @return list<string>
 */
function backup_order_views(mysqli $conn, array $views): array
{
    $defs = [];
    $res = @$conn->query('SELECT TABLE_NAME, VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE()');
    while ($res && ($row = $res->fetch_assoc())) {
        $defs[(string) $row['TABLE_NAME']] = (string) $row['VIEW_DEFINITION'];
    }
    if ($res) {
        $res->free();
    }

    $deps = [];
    foreach ($views as $view) {
        $deps[$view] = [];
        $def = $defs[$view] ?? '';
        if ($def === '') {
            continue;
        }
        foreach ($views as $other) {
            if ($other === $view) {
                continue;
            }
            $quoted = '`' . $other . '`';
            if (str_contains($def, $quoted) || preg_match('/(?<![A-Za-z0-9_])' . preg_quote($other, '/') . '(?![A-Za-z0-9_])/', $def)) {
                $deps[$view][] = $other;
            }
        }
    }

    $ordered = [];
    $seen = [];
    $visit = static function (string $view) use (&$visit, &$deps, &$ordered, &$seen): void {
        if (isset($seen[$view])) {
            return;
        }
        $seen[$view] = true;
        foreach ($deps[$view] as $dep) {
            $visit($dep);
        }
        $ordered[] = $view;
    };
    foreach ($views as $view) {
        $visit($view);
    }
    return $ordered;
}

/**
 * @param resource $fh
 */
function backup_dump_routines(mysqli $conn, $fh): ?string
{
    $dbRes = $conn->query('SELECT DATABASE()');
    $dbName = $dbRes ? (string) ($dbRes->fetch_row()[0] ?? '') : '';
    if ($dbRes) {
        $dbRes->free();
    }
    $db = $conn->real_escape_string($dbName);
    $groups = [
        ['FUNCTION', 'SHOW FUNCTION STATUS WHERE Db = \'' . $db . '\'', 'SHOW CREATE FUNCTION ', 'Create Function', 'DROP FUNCTION IF EXISTS '],
        ['PROCEDURE', 'SHOW PROCEDURE STATUS WHERE Db = \'' . $db . '\'', 'SHOW CREATE PROCEDURE ', 'Create Procedure', 'DROP PROCEDURE IF EXISTS '],
    ];
    foreach ($groups as [$label, $listSql, $showPrefix, $createKey, $dropPrefix]) {
        $list = $conn->query($listSql);
        if (!$list) {
            return 'Could not list database ' . strtolower($label) . 's.';
        }
        $names = [];
        while ($row = $list->fetch_assoc()) {
            $names[] = (string) $row['Name'];
        }
        $list->free();
        if (!$names) {
            continue;
        }
        fwrite($fh, '-- ' . ucfirst(strtolower($label)) . "s\n");
        fwrite($fh, "DELIMITER ;;\n");
        foreach ($names as $name) {
            $safe = backup_ident($name);
            $create = $conn->query($showPrefix . $safe);
            $createRow = $create ? $create->fetch_assoc() : null;
            if ($create) {
                $create->free();
            }
            $ddl = (string) ($createRow[$createKey] ?? '');
            if ($ddl === '') {
                return 'Could not read the ' . strtolower($label) . ' ' . $name . '.';
            }
            backup_write_program_header($fh, $createRow);
            fwrite($fh, $dropPrefix . $safe . ";;\n");
            fwrite($fh, $ddl . ";;\n");
            backup_write_program_footer($fh);
        }
        fwrite($fh, "DELIMITER ;\n\n");
    }
    return null;
}

/**
 * @param resource $fh
 */
function backup_dump_triggers(mysqli $conn, $fh): ?string
{
    $list = $conn->query('SHOW TRIGGERS');
    if (!$list) {
        return 'Could not list database triggers.';
    }
    $names = [];
    while ($row = $list->fetch_assoc()) {
        $names[] = (string) $row['Trigger'];
    }
    $list->free();
    if (!$names) {
        return null;
    }
    fwrite($fh, "-- Triggers\n");
    fwrite($fh, "DELIMITER ;;\n");
    foreach ($names as $name) {
        $safe = backup_ident($name);
        $create = $conn->query('SHOW CREATE TRIGGER ' . $safe);
        $createRow = $create ? $create->fetch_assoc() : null;
        if ($create) {
            $create->free();
        }
        $ddl = (string) ($createRow['SQL Original Statement'] ?? '');
        if ($ddl === '') {
            return 'Could not read the trigger ' . $name . '.';
        }
        backup_write_program_header($fh, $createRow);
        fwrite($fh, 'DROP TRIGGER IF EXISTS ' . $safe . ";;\n");
        fwrite($fh, $ddl . ";;\n");
        backup_write_program_footer($fh);
    }
    fwrite($fh, "DELIMITER ;\n\n");
    return null;
}

/**
 * @param resource $fh
 */
function backup_dump_events(mysqli $conn, $fh): ?string
{
    $dbRes = $conn->query('SELECT DATABASE()');
    $dbName = $dbRes ? (string) ($dbRes->fetch_row()[0] ?? '') : '';
    if ($dbRes) {
        $dbRes->free();
    }
    $db = $conn->real_escape_string($dbName);
    $list = $conn->query("SHOW EVENTS WHERE Db = '" . $db . "'");
    if (!$list) {
        return 'Could not list database events.';
    }
    $names = [];
    while ($row = $list->fetch_assoc()) {
        $names[] = (string) $row['Name'];
    }
    $list->free();
    if (!$names) {
        return null;
    }
    fwrite($fh, "-- Events\n");
    fwrite($fh, "DELIMITER ;;\n");
    foreach ($names as $name) {
        $safe = backup_ident($name);
        $create = $conn->query('SHOW CREATE EVENT ' . $safe);
        $createRow = $create ? $create->fetch_assoc() : null;
        if ($create) {
            $create->free();
        }
        $ddl = (string) ($createRow['Create Event'] ?? '');
        if ($ddl === '') {
            return 'Could not read the event ' . $name . '.';
        }
        backup_write_program_header($fh, $createRow);
        fwrite($fh, 'DROP EVENT IF EXISTS ' . $safe . ";;\n");
        fwrite($fh, $ddl . ";;\n");
        backup_write_program_footer($fh);
    }
    fwrite($fh, "DELIMITER ;\n\n");
    return null;
}

/**
 * @param resource $fh
 * @param array<string,mixed>|null $createRow
 */
function backup_write_program_header($fh, ?array $createRow): void
{
    $sqlMode = (string) ($createRow['sql_mode'] ?? '');
    $charset = (string) ($createRow['character_set_client'] ?? 'utf8mb4');
    $collation = (string) ($createRow['collation_connection'] ?? 'utf8mb4_unicode_ci');
    fwrite($fh, "SET @backup_sql_mode = @@sql_mode;;\n");
    fwrite($fh, "SET sql_mode = '" . str_replace("'", "''", $sqlMode) . "';;\n");
    fwrite($fh, "SET character_set_client = '" . str_replace("'", "''", $charset) . "';;\n");
    fwrite($fh, "SET collation_connection = '" . str_replace("'", "''", $collation) . "';;\n");
}

/**
 * @param resource $fh
 */
function backup_write_program_footer($fh): void
{
    fwrite($fh, "SET sql_mode = @backup_sql_mode;;\n\n");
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
