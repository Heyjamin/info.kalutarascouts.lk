<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin($conn);

$flash = flash_pull();
$report = null;
if (!empty($_SESSION['integrity_report']) && is_array($_SESSION['integrity_report'])) {
    $report = $_SESSION['integrity_report'];
    unset($_SESSION['integrity_report']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['run_integrity'])) {
    if (!csrf_verify()) {
        flash_set('danger', 'Your session expired. Please refresh and try again.');
    } else {
        $report = run_system_integrity($conn, $conn_wdb instanceof mysqli ? $conn_wdb : null);
        $_SESSION['integrity_report'] = $report;
        log_scout_activity(
            $conn,
            null,
            'system.integrity',
            'System integrity updated ' . (int) $report['updated_total'] . ' rows and listed ' . (int) $report['listed_total'] . ' items to check',
            ['updated' => (int) $report['updated_total'], 'listed' => (int) $report['listed_total']]
        );
        flash_set('success', 'Integrity finished. ' . (int) $report['updated_total'] . ' rows updated.');
    }
    header('Location: Integrity.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System integrity</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('shield-check', 'ks-icon', 20); ?> System integrity</h2>
            <p class="lede">Fills blank ages, group links, section and award ids, contact defaults, and photo paths from values already stored. Converts old or non-standard registration numbers to the current format, and corrects a patterned number whose group segment does not match the scout group name (saving the previous value in OLD_Reg_No). Syncs membership year from the latest paid census year. It also marks an active scout as Aged out after 18 in Supipi, Singithi, Cub or Scout, or 26 in Rover. Aged-out scouts can still open their profile until an administrator marks them inactive.</p>
        </div>
    </div>
    <?php render_flash($flash); ?>

    <form method="post" class="ks-sheet" style="margin-bottom:1rem;">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="run_integrity" value="1">
        <p>Phone numbers that are empty become <strong>000000000</strong>. Addresses that are empty become <strong>TO BE CONFIRMED</strong>. Registration numbers that do not match <strong>District/Group/Serial/Year/Section/Gender</strong> are replaced with a new number in that format; the previous number is kept in <strong>OLD_Reg_No</strong>. New serials are assigned in seniority order (join date, then date of birth, then name). A number that already matches the pattern is kept, except when its group segment differs from the scout group name: then only the group segment is corrected. Example: <strong>14/30/6150/2025/SC/M</strong> in <strong>21st Kalutara</strong> becomes <strong>14/21/6150/2025/SC/M</strong>. An active Supipi, Singithi, Cub or Scout who has passed 18, and an active Rover who has passed 26, is set to <strong>Aged out</strong> and taken off the active roll. Profile login stays open until an administrator marks the scout <strong>Inactive</strong>. A filled value is otherwise left as entered. An administrator can archive or restore any scout from the scout profile at any time.</p>
        <button class="btn btn-primary" type="submit"><?php echo ks_icon('shield-check', 'ks-icon', 16); ?> Run integrity</button>
    </form>

    <?php if (is_array($report) && !empty($report['steps'])): ?>
        <div class="ks-sheet">
            <h3 style="margin-top:0;">Last run</h3>
            <p><?php echo (int) ($report['updated_total'] ?? 0); ?> rows updated. <?php echo (int) ($report['listed_total'] ?? 0); ?> items left for a person to check.</p>
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>Check</th>
                            <th>Updated</th>
                            <th>Listed</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($report['steps'] as $step): ?>
                        <tr>
                            <td><?php echo h($step['name'] ?? ''); ?></td>
                            <td><?php echo (int) ($step['updated'] ?? 0); ?></td>
                            <td><?php echo (int) ($step['listed'] ?? 0); ?></td>
                        </tr>
                        <?php if (!empty($step['notes'])): ?>
                            <tr>
                                <td colspan="3">
                                    <ul class="mb-0">
                                        <?php foreach ($step['notes'] as $note): ?>
                                            <li><?php echo h($note); ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                    <?php if ((int) ($step['listed'] ?? 0) > count($step['notes'])): ?>
                                        <p class="hint mb-0">Showing the first <?php echo count($step['notes']); ?> of <?php echo (int) $step['listed']; ?>.</p>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
