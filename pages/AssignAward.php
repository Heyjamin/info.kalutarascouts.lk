<?php
session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/portal_assets.php';

require_writer($conn);

$flash = flash_pull();
$error = '';
$reg = trim($_GET['reg'] ?? '');
$award = '';
$date = date('Y-m-d');

$awardNames = [];
$res = @$conn->query('SELECT sca_Name FROM sc_award WHERE COALESCE(is_active,1)=1 ORDER BY sca_Name');
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $awardNames[] = $row['sca_Name'];
    }
    $res->free();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Invalid security token.';
    } else {
        $reg = trim($_POST['sc_RegNo'] ?? '');
        $award = trim($_POST['sca_Name'] ?? '');
        $date = trim($_POST['CompleteDate'] ?? '');
        if ($reg === '' || $award === '' || !valid_date($date) || $date === '') {
            $error = 'Registration number, award, and completion date are required.';
        } else {
            $s = $conn->prepare('SELECT sc_DOB FROM scout WHERE sc_RegNo = ? LIMIT 1');
            $s->bind_param('s', $reg);
            $s->execute();
            $scout = $s->get_result()->fetch_assoc();
            $s->close();
            if (!$scout) {
                $error = 'Scout not found.';
            } else {
                $age = age_at_date($scout['sc_DOB'] ?? '', $date);
                $by = current_username();
                if (column_exists($conn, 'scoutaward', 'recorded_by')) {
                    $stmt = $conn->prepare('INSERT INTO scoutaward (sc_RegNo, sca_Name, CompleteDate, age, recorded_by) VALUES (?,?,?,?,?)');
                    $stmt->bind_param('sssss', $reg, $award, $date, $age, $by);
                } else {
                    $stmt = $conn->prepare('INSERT INTO scoutaward (sc_RegNo, sca_Name, CompleteDate, age) VALUES (?,?,?,?)');
                    $stmt->bind_param('ssss', $reg, $award, $date, $age);
                }
                if ($stmt->execute()) {
                    $conn->query("UPDATE scout SET sc_highestAwd = '" . $conn->real_escape_string($award) . "', sc_updatedBy = '" . $conn->real_escape_string($by) . "' WHERE sc_RegNo = '" . $conn->real_escape_string($reg) . "'");
                    log_scout_activity($conn, $reg, 'award.add', 'Award assigned: ' . $award);
                    flash_set('success', 'Award assigned.');
                    header('Location: ScoutReport.php?reg=' . urlencode($reg));
                    exit();
                }
                $error = 'Could not assign award.';
                $stmt->close();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assign award</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4" style="max-width:560px;">
    <div class="ks-page-head"><h2>Assign award</h2><a href="Awards.php" class="btn btn-secondary">Catalogue</a></div>
    <?php render_flash($flash); ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>
    <form method="post" class="ks-sheet">
        <?php echo csrf_field(); ?>
        <div class="mb-3">
            <label class="form-label">Scout registration number *</label>
            <input class="form-control" name="sc_RegNo" value="<?php echo h($reg); ?>" required>
        </div>
        <div class="mb-3">
            <label class="form-label">Award *</label>
            <select class="form-select" name="sca_Name" required>
                <option value="">Select…</option>
                <?php foreach ($awardNames as $n): ?>
                    <option value="<?php echo h($n); ?>" <?php echo $award === $n ? 'selected' : ''; ?>><?php echo h($n); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="mb-3">
            <label class="form-label">Completion date *</label>
            <input type="date" class="form-control" name="CompleteDate" value="<?php echo h($date); ?>" required>
        </div>
        <button class="btn btn-primary" type="submit">Assign</button>
        <a class="btn btn-secondary" href="AssignProficiency.php">Assign proficiency</a>
    </form>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php $conn->close(); $conn_wdb->close(); ?>
