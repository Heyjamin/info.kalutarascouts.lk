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
$prof = '';
$date = date('Y-m-d');

$names = [];
$res = @$conn->query('SELECT scf_Name FROM sc_profeciency WHERE COALESCE(is_active,1)=1 ORDER BY scf_Name');
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $names[] = $row['scf_Name'];
    }
    $res->free();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Invalid security token.';
    } else {
        $reg = trim($_POST['sc_RegNo'] ?? '');
        $prof = trim($_POST['scpr_Name'] ?? '');
        $date = trim($_POST['CompleteDate'] ?? '');
        if ($reg === '' || $prof === '' || !valid_date($date) || $date === '') {
            $error = 'Registration number, proficiency, and date are required.';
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
                if (column_exists($conn, 'scoutprof', 'recorded_by')) {
                    $stmt = $conn->prepare('INSERT INTO scoutprof (sc_RegNo, scpr_Name, CompleteDate, age, recorded_by) VALUES (?,?,?,?,?)');
                    $stmt->bind_param('sssss', $reg, $prof, $date, $age, $by);
                } else {
                    $stmt = $conn->prepare('INSERT INTO scoutprof (sc_RegNo, scpr_Name, CompleteDate, age) VALUES (?,?,?,?)');
                    $stmt->bind_param('ssss', $reg, $prof, $date, $age);
                }
                if ($stmt->execute()) {
                    log_scout_activity($conn, $reg, 'prof.add', 'Proficiency assigned: ' . $prof);
                    flash_set('success', 'Proficiency assigned.');
                    header('Location: ScoutReport.php?reg=' . urlencode($reg));
                    exit();
                }
                $error = 'Could not assign proficiency.';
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
    <title>Assign proficiency</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4" style="max-width:560px;">
    <div class="ks-page-head"><h2>Assign proficiency</h2><a href="Proficiencies.php" class="btn btn-secondary">Catalogue</a></div>
    <?php render_flash($flash); ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>
    <form method="post" class="ks-sheet">
        <?php echo csrf_field(); ?>
        <div class="mb-3">
            <label class="form-label">Scout registration number *</label>
            <input class="form-control" name="sc_RegNo" value="<?php echo h($reg); ?>" required>
        </div>
        <div class="mb-3">
            <label class="form-label">Proficiency *</label>
            <select class="form-select" name="scpr_Name" required>
                <option value="">Select…</option>
                <?php foreach ($names as $n): ?>
                    <option value="<?php echo h($n); ?>" <?php echo $prof === $n ? 'selected' : ''; ?>><?php echo h($n); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="mb-3">
            <label class="form-label">Completion date *</label>
            <input type="date" class="form-control" name="CompleteDate" value="<?php echo h($date); ?>" required>
        </div>
        <button class="btn btn-primary" type="submit">Assign</button>
        <a class="btn btn-secondary" href="AssignAward.php">Assign award</a>
    </form>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php $conn->close(); $conn_wdb->close(); ?>
