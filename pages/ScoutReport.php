<?php
session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/portal_assets.php';

require_staff();

$reg = trim($_GET['reg'] ?? $_POST['reg'] ?? '');
$scout = null;
$awards = [];
$profs = [];
$error = '';

if ($reg !== '') {
    $stmt = $conn->prepare('SELECT * FROM scout WHERE sc_RegNo = ? LIMIT 1');
    $stmt->bind_param('s', $reg);
    $stmt->execute();
    $scout = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$scout) {
        $error = 'No scout found for that registration number.';
    } else {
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
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Scout Report</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head no-print">
        <h2>Scout report</h2>
        <?php if ($scout): ?><button class="btn btn-secondary" onclick="window.print()">Print</button><?php endif; ?>
    </div>
    <form method="get" class="ks-sheet no-print row g-2 align-items-end">
        <div class="col-md-6">
            <label class="form-label" for="reg">Registration number</label>
            <input class="form-control" id="reg" name="reg" value="<?php echo h($reg); ?>" placeholder="KL/…/SC/…">
        </div>
        <div class="col-md-3"><button class="btn btn-primary" type="submit">Open report</button></div>
    </form>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>
    <?php if ($scout): ?>
        <div class="scout-report">
            <div class="brand-mark" style="color:var(--ink);">
                <img src="<?php echo h(brand_logo_url('192')); ?>" alt="" width="44" height="44">
                <span class="brand-mark-text">
                    <strong>Youth scout record</strong>
                    <small><?php echo h(brand_org_name()); ?></small>
                </span>
            </div>
            <h1><?php echo h($scout['sc_firstName'] . ' ' . $scout['sc_lastName']); ?></h1>
            <p><strong><?php echo h($scout['sc_RegNo']); ?></strong> · <?php echo h($scout['sc_Section'] ?? ''); ?> · <?php echo h($scout['sc_Group'] ?? ''); ?></p>
            <div class="row g-2 mb-3">
                <div class="col-md-4"><strong>DOB:</strong> <?php echo h(fmt_date($scout['sc_DOB'] ?? '')); ?></div>
                <div class="col-md-4"><strong>Gender:</strong> <?php echo h($scout['sc_Gender'] ?? ''); ?></div>
                <div class="col-md-4"><strong>Joined:</strong> <?php echo h(fmt_date($scout['sc_JoinDate'] ?? '')); ?></div>
                <div class="col-md-4"><strong>Phone:</strong> <?php echo h($scout['sc_Telephone'] ?? ''); ?></div>
                <div class="col-md-4"><strong>Email:</strong> <?php echo h($scout['sc_Email'] ?? ''); ?></div>
                <div class="col-md-4"><strong>Highest award:</strong> <?php echo h($scout['sc_highestAwd'] ?? ''); ?></div>
            </div>
            <?php if (!empty($scout['sc_Address'])): ?>
                <p><strong>Address:</strong><br><?php echo nl2br(h($scout['sc_Address'])); ?></p>
            <?php endif; ?>

            <h3 style="font-size:1.15rem;">Awards</h3>
            <table class="table table-sm">
                <thead><tr><th>Award</th><th>Completed</th><th>Age</th></tr></thead>
                <tbody>
                <?php if (!$awards): ?><tr><td colspan="3" class="text-muted">No awards recorded.</td></tr><?php endif; ?>
                <?php foreach ($awards as $a): ?>
                    <tr>
                        <td><?php echo h($a['sca_Name']); ?></td>
                        <td><?php echo h(fmt_date($a['CompleteDate'])); ?></td>
                        <td><?php echo h($a['age'] ?: age_at_date($scout['sc_DOB'] ?? '', $a['CompleteDate'])); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <h3 style="font-size:1.15rem;">Proficiencies</h3>
            <table class="table table-sm">
                <thead><tr><th>Proficiency</th><th>Completed</th><th>Age</th></tr></thead>
                <tbody>
                <?php if (!$profs): ?><tr><td colspan="3" class="text-muted">No proficiencies recorded.</td></tr><?php endif; ?>
                <?php foreach ($profs as $p): ?>
                    <tr>
                        <td><?php echo h($p['scpr_Name']); ?></td>
                        <td><?php echo h(fmt_date($p['CompleteDate'])); ?></td>
                        <td><?php echo h($p['age'] ?: age_at_date($scout['sc_DOB'] ?? '', $p['CompleteDate'])); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
