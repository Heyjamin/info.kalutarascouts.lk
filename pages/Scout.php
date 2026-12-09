<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_scout_viewer();
$role = app_role();
$canEdit = access_can_manage();
$isAdmin = role_is_admin($role);
$scopeNote = access_sees_all_scouts() ? '' : access_scope_description();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['archive_scout_id']) && $canEdit) {
    $guardError = null;
    if (!form_guard('archive-scout', $guardError)) {
        flash_set('danger', $guardError ?? 'Security check failed.');
    } else {
        $sid = request_int('archive_scout_id', 0);
        if ($sid <= 0) {
            flash_set('danger', 'Invalid scout record.');
        } else {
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
    }
    header('Location: Scout.php');
    exit();
}

$flash = flash_pull();
$q = request_string('q', 100, 'GET');
$statusFilter = request_enum('status', ['active', 'all', 'inactive', 'transferred', 'aged_out', 'left'], 'active', 'GET');
$sectionOptions = scout_section_filter_options();
$sectionFilter = request_enum('section', array_keys($sectionOptions), 'all', 'GET');
$groups = fetch_wdb_groups($conn_wdb, false);
if (!access_sees_all_scouts()) {
    // Leaders only see (and can filter by) their own scout group.
    $ownGroupIds = array_map('intval', staff_access()['group_ids'] ?? []);
    $ownGroupNames = array_map('strtolower', staff_access()['group_names'] ?? []);
    $groups = array_values(array_filter($groups, static function ($g) use ($ownGroupIds, $ownGroupNames) {
        return in_array((int) $g['id'], $ownGroupIds, true) || in_array(strtolower((string) ($g['name'] ?? '')), $ownGroupNames, true);
    }));
}
$groupIds = ['all'];
foreach ($groups as $g) {
    $groupIds[] = (string) (int) $g['id'];
}
$groupFilter = request_enum('group', $groupIds, 'all', 'GET');
$censusPaidFilter = request_enum('census_paid', ['all', 'paid', 'unpaid'], 'all', 'GET');
$censusYearFilter = request_int('census_year', function_exists('census_current_year') ? census_current_year($conn) : (int) date('Y'), 'GET');
$hasWdbGroupCol = column_exists($conn, 'scout', 'wdb_group_id');
$hasCensusPay = function_exists('table_exists') && table_exists($conn, 'scout_census_payment');

$scouts = [];
$loadError = '';
$sql = "SELECT sc_Id, sc_RegNo, sc_firstName, sc_lastName, sc_DOB, sc_Gender, sc_Telephone, sc_Email,
               sc_Section, sc_Group, COALESCE(membership_status,'active') AS membership_status, sc_status
        FROM scout WHERE " . access_scout_scope_sql();
$types = '';
$params = [];

if ($statusFilter === 'active') {
    $sql .= " AND sc_status = 1 AND COALESCE(membership_status,'active') = 'active'";
} elseif ($statusFilter !== '' && $statusFilter !== 'all') {
    $sql .= " AND membership_status = ?";
    $types .= 's';
    $params[] = $statusFilter;
}

$sectionValues = scout_section_filter_values($sectionFilter);
if (count($sectionValues) === 1) {
    $sql .= " AND sc_Section = ?";
    $types .= 's';
    $params[] = $sectionValues[0];
} elseif (count($sectionValues) > 1) {
    $placeholders = implode(',', array_fill(0, count($sectionValues), '?'));
    $sql .= " AND sc_Section IN ($placeholders)";
    $types .= str_repeat('s', count($sectionValues));
    foreach ($sectionValues as $sv) {
        $params[] = $sv;
    }
}

if ($groupFilter !== 'all') {
    $gid = (int) $groupFilter;
    $groupName = '';
    foreach ($groups as $g) {
        if ((int) $g['id'] === $gid) {
            $groupName = (string) $g['name'];
            break;
        }
    }
    if ($hasWdbGroupCol && $groupName !== '') {
        $sql .= ' AND (wdb_group_id = ? OR sc_Group = ?)';
        $types .= 'is';
        $params[] = $gid;
        $params[] = $groupName;
    } elseif ($hasWdbGroupCol) {
        $sql .= ' AND wdb_group_id = ?';
        $types .= 'i';
        $params[] = $gid;
    } elseif ($groupName !== '') {
        $sql .= ' AND sc_Group = ?';
        $types .= 's';
        $params[] = $groupName;
    }
}

if ($q !== '') {
    $like = '%' . $q . '%';
    if (column_exists($conn, 'scout', 'OLD_Reg_No')) {
        $sql .= " AND (sc_RegNo LIKE ? OR OLD_Reg_No LIKE ? OR sc_firstName LIKE ? OR sc_lastName LIKE ? OR sc_Group LIKE ? OR sc_Section LIKE ?)";
        $types .= 'ssssss';
        array_push($params, $like, $like, $like, $like, $like, $like);
    } else {
        $sql .= " AND (sc_RegNo LIKE ? OR sc_firstName LIKE ? OR sc_lastName LIKE ? OR sc_Group LIKE ? OR sc_Section LIKE ?)";
        $types .= 'sssss';
        array_push($params, $like, $like, $like, $like, $like);
    }
}
if ($hasCensusPay && $censusPaidFilter === 'paid') {
    $sql .= ' AND EXISTS (SELECT 1 FROM scout_census_payment p WHERE p.sc_Id = scout.sc_Id AND p.census_year = ?)';
    $types .= 'i';
    $params[] = $censusYearFilter;
} elseif ($hasCensusPay && $censusPaidFilter === 'unpaid') {
    $sql .= ' AND NOT EXISTS (SELECT 1 FROM scout_census_payment p WHERE p.sc_Id = scout.sc_Id AND p.census_year = ?)';
    $types .= 'i';
    $params[] = $censusYearFilter;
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
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('users', 'ks-icon', 20); ?> Scout records</h2>
            <p class="lede">Search and manage youth membership for your access scope.</p>
        </div>
        <?php if ($canEdit): ?>
            <div class="ks-page-actions">
                <a href="BulkRegisterScouts.php" class="btn btn-primary"><?php echo ks_icon('upload', 'ks-icon', 16); ?> Bulk upload</a>
                <a href="CreateScout.php" class="btn btn-success"><?php echo ks_icon('user-plus', 'ks-icon', 16); ?> Register scout</a>
            </div>
        <?php endif; ?>
    </div>
    <?php render_flash($flash); ?>
    <?php if ($scopeNote !== ''): ?><div class="alert alert-info">Showing only your own scouts: <?php echo h($scopeNote); ?>.</div><?php endif; ?>
    <?php if ($loadError): ?><div class="alert alert-danger"><?php echo h($loadError); ?></div><?php endif; ?>

    <form class="ks-sheet row g-2 align-items-end" method="get">
        <div class="col-md-3">
            <label class="form-label" for="q">Search</label>
            <input class="form-control" type="search" name="q" id="q" value="<?php echo h($q); ?>" placeholder="Name, reg no, group…">
        </div>
        <div class="col-md-3">
            <label class="form-label" for="group">Group</label>
            <select class="form-select" name="group" id="group">
                <option value="all" <?php echo $groupFilter === 'all' ? 'selected' : ''; ?>>All groups</option>
                <?php foreach ($groups as $g): ?>
                    <option value="<?php echo (int) $g['id']; ?>" <?php echo $groupFilter === (string) (int) $g['id'] ? 'selected' : ''; ?>>
                        <?php echo h(wdb_group_option_label($g)); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label" for="section">Section</label>
            <select class="form-select" name="section" id="section">
                <?php foreach ($sectionOptions as $value => $label): ?>
                    <option value="<?php echo h($value); ?>" <?php echo $sectionFilter === $value ? 'selected' : ''; ?>>
                        <?php echo h($label); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label" for="status">Status</label>
            <select class="form-select" name="status" id="status">
                <option value="active" <?php echo $statusFilter === 'active' ? 'selected' : ''; ?>>Active</option>
                <option value="all" <?php echo $statusFilter === 'all' ? 'selected' : ''; ?>>All</option>
                <?php foreach (membership_status_options() as $k => $label): ?>
                    <option value="<?php echo h($k); ?>" <?php echo $statusFilter === $k ? 'selected' : ''; ?>><?php echo h($label); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if ($hasCensusPay): ?>
        <div class="col-md-2">
            <label class="form-label" for="census_paid">Census <?php echo (int) $censusYearFilter; ?></label>
            <select class="form-select" name="census_paid" id="census_paid">
                <option value="all" <?php echo $censusPaidFilter === 'all' ? 'selected' : ''; ?>>All</option>
                <option value="paid" <?php echo $censusPaidFilter === 'paid' ? 'selected' : ''; ?>>Paid</option>
                <option value="unpaid" <?php echo $censusPaidFilter === 'unpaid' ? 'selected' : ''; ?>>Not paid</option>
            </select>
            <input type="hidden" name="census_year" value="<?php echo (int) $censusYearFilter; ?>">
        </div>
        <?php endif; ?>
        <div class="col-md-2">
            <button class="btn btn-primary" type="submit">Filter</button>
            <a class="btn btn-secondary" href="Scout.php">Reset</a>
        </div>
    </form>

    <?php if ($canEdit): ?>
        <div class="ks-sheet form-security" id="archiveHumanCheck">
            <p class="hint" style="margin-top:0;">Complete human verification once, then use Archive on a scout row.</p>
            <?php echo turnstile_widget('archive-scout'); ?>
        </div>
    <?php endif; ?>

    <div class="table-responsive ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-export-title="Scout records" data-page-length="10" data-order-col="2" data-order-dir="asc">
            <thead>
            <tr>
                <th>Reg. No</th>
                <th>Name</th>
                <th>DOB</th>
                <th>Section</th>
                <th>Group</th>
                <th>Status</th>
                <th class="no-print no-export no-sort">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($scouts as $row): ?>
                <tr>
                    <td><?php echo h($row['sc_RegNo']); ?></td>
                    <td><?php echo h_upper($row['sc_firstName'] . ' ' . $row['sc_lastName']); ?></td>
                    <td data-order="<?php echo h($row['sc_DOB'] ?? ''); ?>"><?php echo h(fmt_date($row['sc_DOB'])); ?></td>
                    <td><?php echo h($row['sc_Section']); ?></td>
                    <td><?php echo h($row['sc_Group']); ?></td>
                    <td><?php echo h($row['membership_status']); ?></td>
                    <td class="no-print no-export text-nowrap">
                        <a class="btn btn-sm btn-secondary" href="ScoutReport.php?reg=<?php echo urlencode($row['sc_RegNo']); ?>">Report</a>
                        <?php if ($canEdit): ?>
                            <a class="btn btn-sm btn-primary" href="UpdateScout.php?id=<?php echo (int) $row['sc_Id']; ?>">Edit</a>
                            <a class="btn btn-sm btn-warning" href="IssuePin.php?id=<?php echo (int) $row['sc_Id']; ?>">PIN</a>
                            <?php if ((int) $row['sc_status'] === 1): ?>
                                <form method="post" class="d-inline" data-archive-form onsubmit="return window.ksArchiveSubmit(this);">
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
<?php portal_datatable_scripts(); ?>
<script>
window.ksArchiveSubmit = function (form) {
  if (!confirm('Archive this scout? History is kept.')) return false;
  var host = document.getElementById('archiveHumanCheck');
  var token = host ? host.querySelector('[name="cf-turnstile-response"]') : null;
  if (!token || !token.value) {
    alert('Complete the human verification check above before archiving.');
    return false;
  }
  var existing = form.querySelector('input[name="cf-turnstile-response"]');
  if (!existing) {
    existing = document.createElement('input');
    existing.type = 'hidden';
    existing.name = 'cf-turnstile-response';
    form.appendChild(existing);
  }
  existing.value = token.value;
  return true;
};
</script>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
