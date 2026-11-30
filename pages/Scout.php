<?php
session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/portal_assets.php';

require_staff();
$role = app_role();
$canEdit = role_can_write($role);
$isAdmin = role_is_admin($role);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['archive_scout_id']) && $canEdit) {
    if (!csrf_verify()) {
        flash_set('danger', 'Invalid security token.');
    } else {
        $sid = (int) $_POST['archive_scout_id'];
        $stmt = $conn->prepare("UPDATE scout SET sc_status = 0, membership_status = 'left', left_date = COALESCE(left_date, CURDATE()), archived_at = NOW(), sc_updatedBy = ? WHERE sc_Id = ?");
        if ($stmt) {
            $by = current_username();
            $stmt->bind_param('si', $by, $sid);
            if ($stmt->execute()) {
                flash_set('success', 'Scout archived (history kept).');
            } else {
                flash_set('danger', 'Could not archive scout.');
            }
            $stmt->close();
        }
    }
    header('Location: Scout.php');
    exit();
}

$flash = flash_pull();
$q = trim($_GET['q'] ?? '');
$statusFilter = trim($_GET['status'] ?? 'active');

$scouts = [];
$loadError = '';
$sql = "SELECT sc_Id, sc_RegNo, sc_firstName, sc_lastName, sc_DOB, sc_Gender, sc_Telephone, sc_Email,
               sc_Section, sc_Group, COALESCE(membership_status,'active') AS membership_status, sc_status
        FROM scout WHERE 1=1";
$types = '';
$params = [];

if ($statusFilter === 'active') {
    $sql .= " AND sc_status = 1 AND COALESCE(membership_status,'active') = 'active'";
} elseif ($statusFilter !== '' && $statusFilter !== 'all') {
    $sql .= " AND membership_status = ?";
    $types .= 's';
    $params[] = $statusFilter;
}

if ($q !== '') {
    $sql .= " AND (sc_RegNo LIKE ? OR sc_firstName LIKE ? OR sc_lastName LIKE ? OR sc_Group LIKE ? OR sc_Section LIKE ?)";
    $like = '%' . $q . '%';
    $types .= 'sssss';
    array_push($params, $like, $like, $like, $like, $like);
}
$sql .= " ORDER BY sc_firstName, sc_lastName LIMIT 500";

$stmt = $conn->prepare($sql);
if ($stmt) {
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $scouts[] = $row;
        }
    }
    $stmt->close();
} else {
    $loadError = 'Unable to load scout records.';
    error_log($conn->error);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Scout Records</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <h2>Scout records</h2>
        <?php if ($canEdit): ?>
            <a href="CreateScout.php" class="btn btn-success">Register scout</a>
        <?php endif; ?>
    </div>
    <?php render_flash($flash); ?>
    <?php if ($loadError): ?><div class="alert alert-danger"><?php echo h($loadError); ?></div><?php endif; ?>

    <form class="ks-sheet row g-2 align-items-end" method="get">
        <div class="col-md-5">
            <label class="form-label" for="q">Search</label>
            <input class="form-control" type="search" name="q" id="q" value="<?php echo h($q); ?>" placeholder="Name, reg no, group…">
        </div>
        <div class="col-md-3">
            <label class="form-label" for="status">Status</label>
            <select class="form-select" name="status" id="status">
                <option value="active" <?php echo $statusFilter === 'active' ? 'selected' : ''; ?>>Active</option>
                <option value="all" <?php echo $statusFilter === 'all' ? 'selected' : ''; ?>>All</option>
                <?php foreach (membership_status_options() as $k => $label): ?>
                    <option value="<?php echo h($k); ?>" <?php echo $statusFilter === $k ? 'selected' : ''; ?>><?php echo h($label); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-secondary" href="Scout.php">Reset</a>
        </div>
    </form>

    <div class="table-responsive ks-sheet p-0">
        <table class="table table-striped mb-0">
            <thead>
            <tr>
                <th>Reg. No</th>
                <th>Name</th>
                <th>DOB</th>
                <th>Section</th>
                <th>Group</th>
                <th>Status</th>
                <th class="no-print">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$scouts): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">No scouts found.</td></tr>
            <?php endif; ?>
            <?php foreach ($scouts as $row): ?>
                <tr>
                    <td><?php echo h($row['sc_RegNo']); ?></td>
                    <td><?php echo h($row['sc_firstName'] . ' ' . $row['sc_lastName']); ?></td>
                    <td><?php echo h(fmt_date($row['sc_DOB'])); ?></td>
                    <td><?php echo h($row['sc_Section']); ?></td>
                    <td><?php echo h($row['sc_Group']); ?></td>
                    <td><?php echo h($row['membership_status']); ?></td>
                    <td class="no-print text-nowrap">
                        <a class="btn btn-sm btn-secondary" href="ScoutReport.php?reg=<?php echo urlencode($row['sc_RegNo']); ?>">Report</a>
                        <?php if ($canEdit): ?>
                            <a class="btn btn-sm btn-primary" href="UpdateScout.php?id=<?php echo (int) $row['sc_Id']; ?>">Edit</a>
                            <a class="btn btn-sm btn-warning" href="IssuePin.php?id=<?php echo (int) $row['sc_Id']; ?>">PIN</a>
                            <?php if ((int) $row['sc_status'] === 1): ?>
                                <form method="post" class="d-inline" onsubmit="return confirm('Archive this scout? History is kept.');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="archive_scout_id" value="<?php echo (int) $row['sc_Id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Archive</button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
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
<?php
$conn->close();
$conn_wdb->close();
