<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);

$year = request_int('year', census_current_year($conn));
$tab = request_enum('tab', ['scout', 'leader'], 'scout');
$scope = access_scout_scope_sql('s', false);
$scouts = $tab === 'scout' ? census_unpaid_scouts($conn, $year, $scope) : [];
$leaders = ($tab === 'leader' && $conn_wdb instanceof mysqli) ? census_unpaid_leaders($conn, $conn_wdb, $year) : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Census unpaid</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head"><div><h2>Census unpaid</h2><p class="lede">Active members with no payment recorded for the selected census year.</p></div>
        <a class="btn btn-secondary" href="Finance.php">Finance</a></div>
    <form method="get" class="ks-sheet mb-3 d-flex flex-wrap gap-2 align-items-end">
        <div><label class="form-label">Year</label><input type="number" class="form-control" name="year" value="<?php echo (int) $year; ?>"></div>
        <div><label class="form-label">Tab</label>
            <select name="tab" class="form-select"><option value="scout" <?php echo $tab==='scout'?'selected':''; ?>>Scouts</option><option value="leader" <?php echo $tab==='leader'?'selected':''; ?>>Leaders</option></select>
        </div>
        <button class="btn btn-primary" type="submit">Show</button>
        <?php if (finance_can_collect($conn)): ?>
            <a class="btn btn-secondary" href="CensusBulkCollect.php">Bulk CSV</a>
            <a class="btn btn-secondary" href="CensusBulkCollect.php?download=unpaid&amp;year=<?php echo (int) $year; ?>&amp;member_type=<?php echo urlencode($tab); ?>">Download unpaid CSV</a>
        <?php endif; ?>
    </form>
    <div class="ks-sheet">
        <?php if ($tab === 'scout'): ?>
            <table class="table table-sm"><thead><tr><th>Reg</th><th>Name</th><th>Group</th><th>Section</th><th>Phone</th></tr></thead>
                <tbody>
                <?php foreach ($scouts as $s): ?>
                    <tr>
                        <td><?php echo h($s['sc_RegNo']); ?></td>
                        <td><?php echo h($s['sc_firstName'] . ' ' . $s['sc_lastName']); ?></td>
                        <td><?php echo h($s['sc_Group']); ?></td>
                        <td><?php echo h($s['sc_Section']); ?></td>
                        <td><?php echo h($s['sc_Telephone']); ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$scouts): ?><tr><td colspan="5" class="hint">None unpaid (or none in scope).</td></tr><?php endif; ?>
                </tbody>
            </table>
        <?php else: ?>
            <table class="table table-sm"><thead><tr><th>Reg</th><th>Name</th><th>Group</th></tr></thead>
                <tbody>
                <?php foreach ($leaders as $l): ?>
                    <tr>
                        <td><?php echo h($l['registration_number']); ?></td>
                        <td><?php echo h($l['full_name']); ?></td>
                        <td><?php echo h($l['group_name']); ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$leaders): ?><tr><td colspan="3" class="hint">None unpaid.</td></tr><?php endif; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
