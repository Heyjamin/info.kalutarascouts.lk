<?php
session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/portal_assets.php';

require_scout();
$reg = (string) $_SESSION['scout_reg_no'];

$stmt = $conn->prepare('SELECT * FROM scout WHERE sc_RegNo = ? LIMIT 1');
$stmt->bind_param('s', $reg);
$stmt->execute();
$scout = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$scout) {
    scout_sign_out();
    header('Location: ScoutLogin.php');
    exit();
}

$awards = [];
$profs = [];
$a = $conn->prepare('SELECT sca_Name, CompleteDate, age FROM scoutaward WHERE sc_RegNo = ? ORDER BY CompleteDate');
$a->bind_param('s', $reg);
$a->execute();
$res = $a->get_result();
while ($row = $res->fetch_assoc()) {
    $awards[] = $row;
}
$a->close();
$p = $conn->prepare('SELECT scpr_Name, CompleteDate, age FROM scoutprof WHERE sc_RegNo = ? ORDER BY CompleteDate');
$p->bind_param('s', $reg);
$p->execute();
$res = $p->get_result();
while ($row = $res->fetch_assoc()) {
    $profs[] = $row;
}
$p->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Scout Profile</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-scout">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head no-print">
        <h2>My profile</h2>
        <button class="btn btn-secondary" onclick="window.print()">Print</button>
    </div>
    <div class="scout-report">
        <div class="brand-mark" style="color:var(--ink);">
            <img src="<?php echo h(brand_logo_url('192')); ?>" alt="" width="44" height="44">
            <span class="brand-mark-text">
                <strong>Your scout record</strong>
                <small><?php echo h(brand_org_name()); ?></small>
            </span>
        </div>
        <h1><?php echo h($scout['sc_firstName'] . ' ' . $scout['sc_lastName']); ?></h1>
        <p><strong><?php echo h($scout['sc_RegNo']); ?></strong> · <?php echo h($scout['sc_Section'] ?? ''); ?> · <?php echo h($scout['sc_Group'] ?? ''); ?></p>
        <div class="row g-2 mb-3">
            <div class="col-md-4"><strong>Date of birth:</strong> <?php echo h(fmt_date($scout['sc_DOB'] ?? '')); ?></div>
            <div class="col-md-4"><strong>Joined:</strong> <?php echo h(fmt_date($scout['sc_JoinDate'] ?? '')); ?></div>
            <div class="col-md-4"><strong>Highest award:</strong> <?php echo h($scout['sc_highestAwd'] ?? ''); ?></div>
        </div>
        <h3 style="font-size:1.15rem;">Awards</h3>
        <table class="table table-sm">
            <thead><tr><th>Award</th><th>Completed</th><th>Age</th></tr></thead>
            <tbody>
            <?php foreach ($awards as $row): ?>
                <tr>
                    <td><?php echo h($row['sca_Name']); ?></td>
                    <td><?php echo h(fmt_date($row['CompleteDate'])); ?></td>
                    <td><?php echo h($row['age'] ?: age_at_date($scout['sc_DOB'] ?? '', $row['CompleteDate'])); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$awards): ?><tr><td colspan="3" class="text-muted">No awards yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
        <h3 style="font-size:1.15rem;">Proficiencies</h3>
        <table class="table table-sm">
            <thead><tr><th>Proficiency</th><th>Completed</th><th>Age</th></tr></thead>
            <tbody>
            <?php foreach ($profs as $row): ?>
                <tr>
                    <td><?php echo h($row['scpr_Name']); ?></td>
                    <td><?php echo h(fmt_date($row['CompleteDate'])); ?></td>
                    <td><?php echo h($row['age'] ?: age_at_date($scout['sc_DOB'] ?? '', $row['CompleteDate'])); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$profs): ?><tr><td colspan="3" class="text-muted">No proficiencies yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
