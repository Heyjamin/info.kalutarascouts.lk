<?php
session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/portal_assets.php';

require_writer($conn);

$flash = flash_pull();
$error = '';
$code = $name = $group = $section = $desc = $pic = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_prof'])) {
    if (!csrf_verify()) {
        $error = 'Invalid security token.';
    } else {
        $code = trim($_POST['scf_RegNo'] ?? '');
        $name = trim($_POST['scf_Name'] ?? '');
        $group = trim($_POST['prof_Group'] ?? '');
        $section = trim($_POST['Section'] ?? '');
        $desc = trim($_POST['scf_Description'] ?? '');
        $pic = trim($_POST['ProficiencyPic'] ?? '');
        if ($code === '' || $name === '') {
            $error = 'Code and name are required.';
        } else {
            $stmt = $conn->prepare('INSERT INTO sc_profeciency (scf_RegNo, scf_Name, prof_Group, Section, scf_Description, ProficiencyPic) VALUES (?,?,?,?,?,?)');
            $stmt->bind_param('ssssss', $code, $name, $group, $section, $desc, $pic);
            if ($stmt->execute()) {
                flash_set('success', 'Proficiency added.');
                header('Location: Proficiencies.php');
                exit();
            }
            $error = 'Could not save proficiency.';
            $stmt->close();
        }
    }
}

$rows = [];
$res = @$conn->query('SELECT * FROM sc_profeciency ORDER BY Section, prof_Group, scf_Name LIMIT 500');
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $rows[] = $row;
    }
    $res->free();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Proficiency catalogue</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head"><h2>Proficiency catalogue</h2><a href="AssignProficiency.php" class="btn btn-primary">Assign proficiency</a></div>
    <?php render_flash($flash); ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>
    <form method="post" class="ks-sheet row g-2">
        <?php echo csrf_field(); ?>
        <div class="col-md-2"><label class="form-label">Code *</label><input class="form-control" name="scf_RegNo" value="<?php echo h($code); ?>" required></div>
        <div class="col-md-3"><label class="form-label">Name *</label><input class="form-control" name="scf_Name" value="<?php echo h($name); ?>" required></div>
        <div class="col-md-2"><label class="form-label">Group</label><input class="form-control" name="prof_Group" value="<?php echo h($group); ?>"></div>
        <div class="col-md-2"><label class="form-label">Section</label><input class="form-control" name="Section" value="<?php echo h($section); ?>"></div>
        <div class="col-md-3"><label class="form-label">Image</label><input class="form-control" name="ProficiencyPic" value="<?php echo h($pic); ?>"></div>
        <div class="col-12"><label class="form-label">Description</label><input class="form-control" name="scf_Description" value="<?php echo h($desc); ?>"></div>
        <div class="col-12"><button class="btn btn-success" type="submit" name="add_prof" value="1">Add proficiency</button></div>
    </form>
    <div class="table-responsive ks-sheet p-0">
        <table class="table table-striped mb-0">
            <thead><tr><th>Code</th><th>Name</th><th>Group</th><th>Section</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><?php echo h($row['scf_RegNo']); ?></td>
                    <td><?php echo h($row['scf_Name']); ?></td>
                    <td><?php echo h($row['prof_Group'] ?? ''); ?></td>
                    <td><?php echo h($row['Section'] ?? ''); ?></td>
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
<?php $conn->close(); $conn_wdb->close(); ?>
