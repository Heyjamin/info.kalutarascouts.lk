<?php
session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/portal_assets.php';

require_writer($conn);

$flash = flash_pull();
$error = '';
$name = $desc = $pic = $section = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_award'])) {
    if (!csrf_verify()) {
        $error = 'Invalid security token.';
    } else {
        $name = trim($_POST['sca_Name'] ?? '');
        $desc = trim($_POST['sca_Description'] ?? '');
        $pic = trim($_POST['sc_AwardPic'] ?? '');
        $section = trim($_POST['section_name'] ?? '');
        if ($name === '') {
            $error = 'Award name is required.';
        } else {
            if (column_exists($conn, 'sc_award', 'section_name')) {
                $stmt = $conn->prepare('INSERT INTO sc_award (sca_Name, sca_Description, sc_AwardPic, section_name, is_active) VALUES (?,?,?,?,1)');
                $stmt->bind_param('ssss', $name, $desc, $pic, $section);
            } else {
                $stmt = $conn->prepare('INSERT INTO sc_award (sca_Name, sca_Description, sc_AwardPic) VALUES (?,?,?)');
                $stmt->bind_param('sss', $name, $desc, $pic);
            }
            if ($stmt->execute()) {
                flash_set('success', 'Award added to catalogue.');
                header('Location: Awards.php');
                exit();
            }
            $error = 'Could not save award (name may already exist).';
            $stmt->close();
        }
    }
}

$awards = [];
$res = @$conn->query('SELECT * FROM sc_award ORDER BY COALESCE(sort_order, sca_Id), sca_Name');
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $awards[] = $row;
    }
    $res->free();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Award catalogue</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head"><h2>Award catalogue</h2><a href="AssignAward.php" class="btn btn-primary">Assign award</a></div>
    <?php render_flash($flash); ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>
    <form method="post" class="ks-sheet row g-2">
        <?php echo csrf_field(); ?>
        <div class="col-md-4"><label class="form-label">Name *</label><input class="form-control" name="sca_Name" value="<?php echo h($name); ?>" required></div>
        <div class="col-md-3"><label class="form-label">Section</label><input class="form-control" name="section_name" value="<?php echo h($section); ?>"></div>
        <div class="col-md-5"><label class="form-label">Image path</label><input class="form-control" name="sc_AwardPic" value="<?php echo h($pic); ?>" placeholder="IMG/…"></div>
        <div class="col-12"><label class="form-label">Description</label><input class="form-control" name="sca_Description" value="<?php echo h($desc); ?>"></div>
        <div class="col-12"><button class="btn btn-success" type="submit" name="add_award" value="1">Add award</button></div>
    </form>
    <div class="table-responsive ks-sheet p-0">
        <table class="table table-striped mb-0">
            <thead><tr><th>Name</th><th>Section</th><th>Description</th><th>Image</th></tr></thead>
            <tbody>
            <?php foreach ($awards as $row): ?>
                <tr>
                    <td><?php echo h($row['sca_Name']); ?></td>
                    <td><?php echo h($row['section_name'] ?? ''); ?></td>
                    <td><?php echo h($row['sca_Description'] ?? ''); ?></td>
                    <td><?php echo h($row['sc_AwardPic'] ?? ''); ?></td>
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
