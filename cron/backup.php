<?php
/**
 * Create a weekly or monthly backup from cPanel cron.
 * Usage: php cron/backup.php weekly THE_TOKEN
 *        php cron/backup.php monthly THE_TOKEN
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script runs only from the command line.\n");
    exit(1);
}

require_once dirname(__DIR__) . '/includes/security.php';
portal_load_dotenv(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env');

$kind = $argv[1] ?? '';
$token = (string) ($argv[2] ?? '');
$expected = portal_env('BACKUP_CRON_TOKEN', '');
if ($expected === '' || $token === '' || !hash_equals($expected, $token)) {
    fwrite(STDERR, "Backup cron token was refused.\n");
    exit(1);
}
if (!in_array($kind, ['weekly', 'monthly'], true)) {
    fwrite(STDERR, "Use weekly or monthly.\n");
    exit(1);
}

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/backup.php';

if (!isset($conn) || !$conn instanceof mysqli) {
    fwrite(STDERR, "Database connection is not available.\n");
    exit(1);
}

$result = backup_create($conn, $kind, 'cron');
if (empty($result['ok'])) {
    fwrite(STDERR, ($result['error'] ?? 'Backup failed.') . "\n");
    exit(1);
}
fwrite(STDOUT, "Backup " . $kind . " #" . (int) $result['id'] . " written.\n");
exit(0);
