<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/backup.php';
require_admin($conn);

$flash = flash_pull();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    $do = request_enum('do', ['manual', 'weekly', 'monthly', 'download', 'delete'], '');
    if (!form_guard('system-backup', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($do === 'download') {
        $password = (string) ($_POST['confirm_password'] ?? '');
        if (!staff_verify_current_password($conn_wdb instanceof mysqli ? $conn_wdb : null, $password)) {
            $error = 'Password required to download a backup.';
        } else {
            $id = request_int('backup_id', 0);
            $stmt = $conn->prepare('SELECT * FROM system_backup WHERE id = ? LIMIT 1');
            $row = null;
            if ($stmt) {
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $res = $stmt->get_result();
                $row = $res ? $res->fetch_assoc() : null;
                $stmt->close();
            }
            $path = $row ? backup_resolve_path((string) $row['filename']) : null;
            if (!$row || $path === null) {
                $error = 'That backup file is no longer on the server.';
            } else {
                if (function_exists('finance_audit')) {
                    finance_audit($conn, 'backup.download', 'system_backup', (int) $row['id'], ['filename' => $row['filename']]);
                }
                header('Content-Type: application/sql');
                header('X-Content-Type-Options: nosniff');
                header('Content-Disposition: attachment; filename="' . basename((string) $row['filename']) . '"');
                header('Content-Length: ' . (string) filesize($path));
                readfile($path);
                exit();
            }
        }
    } elseif ($do === 'delete') {
        $result = backup_remove($conn, request_int('backup_id', 0));
        if (!empty($result['ok'])) {
            flash_set('success', 'Backup deleted.');
            header('Location: SystemBackup.php');
            exit();
        }
        $error = $result['error'] ?? 'Could not delete the backup.';
    } elseif (in_array($do, ['manual', 'weekly', 'monthly'], true)) {
        @set_time_limit(0);
        $result = backup_create($conn, $do, finance_actor());
        if (!empty($result['ok'])) {
            flash_set('success', ucfirst($do) . ' backup created. Download it with your password.');
            header('Location: SystemBackup.php');
            exit();
        }
        $error = $result['error'] ?? 'Backup failed.';
    }
}

$rows = backup_list($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System backup</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('database', 'ks-icon', 20); ?> System backup</h2>
            <p class="lede">Full SQL dump of this portal’s database, including tables, views, triggers, and stored procedures. Restore is done by an administrator in phpMyAdmin or the mysql client. Staff logins and leader records live in the warrant database and are not in this dump.</p>
        </div>
    </div>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <div class="ks-sheet mb-3">
        <form method="post" class="d-flex flex-wrap gap-2">
            <?php echo csrf_field(); ?>
            <button class="btn btn-primary" name="do" value="manual" type="submit">Create backup now</button>
            <button class="btn btn-secondary" name="do" value="weekly" type="submit">Create this week’s backup</button>
            <button class="btn btn-secondary" name="do" value="monthly" type="submit">Create this month’s backup</button>
        </form>
        <p class="hint mt-2 mb-0">A weekly or monthly backup replaces the file already stored for that period. The newest 8 weekly and 12 monthly files are kept. Manual backups stay until you delete them. A cPanel cron job can run <code>php cron/backup.php weekly TOKEN</code> and <code>php cron/backup.php monthly TOKEN</code> when <code>BACKUP_CRON_TOKEN</code> is set in <code>.env</code>.</p>
    </div>

    <div class="ks-sheet p-0">
        <table class="table table-sm mb-0">
            <thead><tr><th>When</th><th>Kind</th><th>Period</th><th>Size</th><th>SHA-256</th><th></th></tr></thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="6">No backups yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><?php echo h((string) $row['created_at']); ?></td>
                    <td><?php echo h((string) $row['kind']); ?></td>
                    <td><?php echo h((string) $row['period_key']); ?></td>
                    <td><?php echo h(number_format(((int) $row['byte_size']) / 1024, 1)); ?> KB</td>
                    <td><code><?php echo h(substr((string) $row['sha256'], 0, 12)); ?></code></td>
                    <td>
                        <form method="post" class="d-inline-flex gap-1 align-items-center">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="backup_id" value="<?php echo (int) $row['id']; ?>">
                            <input type="password" name="confirm_password" class="form-control form-control-sm" placeholder="Password" autocomplete="current-password" required>
                            <button class="btn btn-sm btn-primary" name="do" value="download" type="submit">Download</button>
                        </form>
                        <form method="post" class="d-inline">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="backup_id" value="<?php echo (int) $row['id']; ?>">
                            <button class="btn btn-sm btn-outline-danger" name="do" value="delete" type="submit">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
