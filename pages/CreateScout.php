<?php
session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/portal_assets.php';

require_writer($conn);

$district = scout_district_reg_no($conn);
$errors = [];
$fields = [
    'sc_firstName' => '', 'sc_lastName' => '', 'sc_DOB' => '',
    'sc_Gender' => 'Male', 'sc_Telephone' => '', 'sc_Email' => '', 'sc_Address' => '',
    'sc_Section' => 'Scout', 'sc_JoinDate' => '', 'wdb_group_id' => '',
    'reg_year' => (string) date('Y'),
    'reg_serial' => (string) next_scout_serial($conn, $district),
    'preferred_name' => '', 'patrol_name' => '', 'school_name' => '', 'grade_class' => '',
    'emergency_name' => '', 'emergency_phone' => '', 'emergency_relation' => '',
];
$sections = scout_section_catalog();
$groups = fetch_wdb_groups($conn_wdb);
$builtReg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors['general'] = 'Invalid security token.';
    } else {
        foreach ($fields as $k => $_) {
            if (isset($_POST[$k])) {
                $fields[$k] = trim((string) $_POST[$k]);
            }
        }

        if ($fields['sc_firstName'] === '') {
            $errors['sc_firstName'] = 'First name is required';
        }
        if ($fields['sc_lastName'] === '') {
            $errors['sc_lastName'] = 'Last name is required';
        }
        if ($fields['sc_DOB'] !== '' && !valid_date($fields['sc_DOB'])) {
            $errors['sc_DOB'] = 'Date of birth is invalid';
        }
        if (!in_array($fields['sc_Gender'], ['Male', 'Female'], true)) {
            $errors['sc_Gender'] = 'Gender is required';
        }
        if ($fields['sc_Telephone'] !== '' && !valid_phone($fields['sc_Telephone'])) {
            $errors['sc_Telephone'] = 'Contact number must be 9–11 digits';
        }
        if ($fields['sc_Email'] !== '' && !filter_var($fields['sc_Email'], FILTER_VALIDATE_EMAIL)) {
            $errors['sc_Email'] = 'Email is invalid';
        }
        if ($fields['sc_JoinDate'] !== '' && !valid_date($fields['sc_JoinDate'])) {
            $errors['sc_JoinDate'] = 'Join date is invalid';
        }

        $sectionCode = scout_section_code_from_name($fields['sc_Section']);
        if ($sectionCode === '') {
            $errors['sc_Section'] = 'Select Supipi, Singithi, Cub, Scout, or Rover';
        } else {
            $fields['sc_Section'] = scout_section_name_from_code($sectionCode);
        }

        $year = preg_replace('/\D+/', '', $fields['reg_year']);
        $serial = preg_replace('/\D+/', '', $fields['reg_serial']);
        if ($year === '' || strlen($year) !== 4) {
            $errors['reg_year'] = 'Registered year must be a 4-digit year';
        }
        if ($serial === '') {
            $errors['reg_serial'] = 'Serial number is required';
        }

        $gid = (int) $fields['wdb_group_id'];
        $groupName = '';
        $groupReg = '';
        if ($gid <= 0) {
            $errors['wdb_group_id'] = 'Scout group is required';
        } else {
            $groupName = wdb_group_name($conn_wdb, $gid);
            foreach ($groups as $g) {
                if ((int) $g['id'] === $gid) {
                    $groupReg = preg_replace('/\D+/', '', (string) $g['reg']);
                    break;
                }
            }
            if ($groupName === '') {
                $errors['wdb_group_id'] = 'Select a valid Scout group';
            } elseif ($groupReg === '') {
                $errors['wdb_group_id'] = 'Selected group has no numeric district registration number in the Leaders app.';
            }
        }

        if (!$errors) {
            $builtReg = build_scout_reg_no(
                $district,
                $groupReg,
                $serial,
                $year,
                $sectionCode,
                gender_code_from_label($fields['sc_Gender'])
            );
            $regErr = null;
            if (!validate_scout_reg_no($builtReg, $regErr)) {
                $errors['sc_RegNo'] = $regErr;
            } else {
                $chk = $conn->prepare('SELECT sc_Id FROM scout WHERE sc_RegNo = ? LIMIT 1');
                $chk->bind_param('s', $builtReg);
                $chk->execute();
                $chk->store_result();
                if ($chk->num_rows > 0) {
                    $errors['sc_RegNo'] = 'A scout with this register number already exists';
                }
                $chk->close();
            }
        }

        if (!$errors) {
            $by = current_username();
            $join = $fields['sc_JoinDate'] !== '' ? $fields['sc_JoinDate'] : date('Y-m-d');
            $dob = $fields['sc_DOB'] !== '' ? $fields['sc_DOB'] : null;
            $status = 1;
            $hasExtra = column_exists($conn, 'scout', 'wdb_group_id');
            $fields['sc_RegNo'] = $builtReg;

            if ($hasExtra) {
                $sql = 'INSERT INTO scout (
                    sc_RegNo, sc_firstName, sc_lastName, sc_Address, sc_Telephone, sc_Email, sc_Section,
                    sc_DOB, sc_Gender, sc_Group, wdb_group_id, sc_JoinDate, sc_status, membership_status,
                    preferred_name, patrol_name, school_name, grade_class,
                    emergency_name, emergency_phone, emergency_relation,
                    sc_createdBy, sc_updatedBy
                ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
                $stmt = $conn->prepare($sql);
                $ms = 'active';
                $stmt->bind_param(
                    'ssssssssssisissssssssss',
                    $builtReg, $fields['sc_firstName'], $fields['sc_lastName'], $fields['sc_Address'],
                    $fields['sc_Telephone'], $fields['sc_Email'], $fields['sc_Section'],
                    $dob, $fields['sc_Gender'], $groupName, $gid, $join, $status, $ms,
                    $fields['preferred_name'], $fields['patrol_name'], $fields['school_name'], $fields['grade_class'],
                    $fields['emergency_name'], $fields['emergency_phone'], $fields['emergency_relation'],
                    $by, $by
                );
            } else {
                $sql = 'INSERT INTO scout (sc_RegNo, sc_firstName, sc_lastName, sc_Address, sc_Telephone, sc_Email, sc_Section, sc_DOB, sc_Gender, sc_Group, sc_JoinDate, sc_status, sc_createdBy, sc_updatedBy)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
                $stmt = $conn->prepare($sql);
                $stmt->bind_param(
                    'sssssssssssiss',
                    $builtReg, $fields['sc_firstName'], $fields['sc_lastName'], $fields['sc_Address'],
                    $fields['sc_Telephone'], $fields['sc_Email'], $fields['sc_Section'],
                    $dob, $fields['sc_Gender'], $groupName, $join, $status, $by, $by
                );
            }

            if ($stmt && $stmt->execute()) {
                log_scout_activity($conn, $builtReg, 'scout.create', 'Scout registered');
                if (column_exists($conn, 'scout_section_history', 'sc_RegNo')) {
                    $sec = $fields['sc_Section'];
                    $h = $conn->prepare('INSERT INTO scout_section_history (sc_RegNo, section_name, started_on, recorded_by) VALUES (?,?,?,?)');
                    if ($h) {
                        $h->bind_param('ssss', $builtReg, $sec, $join, $by);
                        $h->execute();
                        $h->close();
                    }
                }
                flash_set('success', 'Scout registered: ' . $builtReg);
                header('Location: Scout.php');
                exit();
            }
            $errors['general'] = 'Could not save the scout.';
            error_log($stmt ? $stmt->error : $conn->error);
            if ($stmt) {
                $stmt->close();
            }
        }
    }
} else {
    $builtReg = '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register Scout</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4" style="max-width:860px;">
    <div class="ks-page-head"><h2>Register scout</h2><a href="Scout.php" class="btn btn-secondary">Back</a></div>
    <?php if (isset($errors['general'])): ?><div class="alert alert-danger"><?php echo h($errors['general']); ?></div><?php endif; ?>
    <?php if (isset($errors['sc_RegNo'])): ?><div class="alert alert-danger"><?php echo h($errors['sc_RegNo']); ?></div><?php endif; ?>

    <form method="post" class="ks-sheet" id="scoutRegisterForm">
        <?php echo csrf_field(); ?>
        <h3 style="font-size:1.05rem;margin-top:0;">Registration number</h3>
        <p class="text-muted" style="font-size:0.85rem;">
            Format: <code>District / Group / Serial / Year / Section / Gender</code>
            — e.g. <code>14/129/3042/2026/SI/M</code>
            (SU Supipi · SI Singithi · CU Cub · SC Scout · RO Rover)
        </p>
        <div class="row g-3 mb-3">
            <div class="col-md-2">
                <label class="form-label">District</label>
                <input class="form-control" value="<?php echo h($district); ?>" readonly>
            </div>
            <div class="col-md-4">
                <label class="form-label">Scout group *</label>
                <select class="form-select" name="wdb_group_id" id="wdb_group_id" required>
                    <option value="">Select group…</option>
                    <?php foreach ($groups as $g): ?>
                        <option value="<?php echo (int) $g['id']; ?>"
                                data-reg="<?php echo h(preg_replace('/\D+/', '', (string) $g['reg'])); ?>"
                            <?php echo (string) $fields['wdb_group_id'] === (string) $g['id'] ? 'selected' : ''; ?>>
                            <?php echo h($g['name']); ?> (<?php echo h($g['reg']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['wdb_group_id'])): ?><div class="text-danger"><?php echo h($errors['wdb_group_id']); ?></div><?php endif; ?>
            </div>
            <div class="col-md-2">
                <label class="form-label">Serial *</label>
                <input class="form-control" name="reg_serial" value="<?php echo h($fields['reg_serial']); ?>" required>
                <?php if (isset($errors['reg_serial'])): ?><div class="text-danger"><?php echo h($errors['reg_serial']); ?></div><?php endif; ?>
            </div>
            <div class="col-md-2">
                <label class="form-label">Year *</label>
                <input class="form-control" name="reg_year" value="<?php echo h($fields['reg_year']); ?>" required>
                <?php if (isset($errors['reg_year'])): ?><div class="text-danger"><?php echo h($errors['reg_year']); ?></div><?php endif; ?>
            </div>
            <div class="col-md-2">
                <label class="form-label">Preview</label>
                <input class="form-control" id="reg_preview" value="<?php echo h($builtReg); ?>" readonly>
            </div>
            <div class="col-md-4">
                <label class="form-label">Section *</label>
                <select class="form-select" name="sc_Section" id="sc_Section" required>
                    <?php foreach ($sections as $s): ?>
                        <option value="<?php echo h($s['name']); ?>" data-code="<?php echo h($s['code']); ?>"
                            <?php echo $fields['sc_Section'] === $s['name'] ? 'selected' : ''; ?>>
                            <?php echo h($s['label']); ?> (<?php echo h($s['code']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['sc_Section'])): ?><div class="text-danger"><?php echo h($errors['sc_Section']); ?></div><?php endif; ?>
            </div>
            <div class="col-md-4">
                <label class="form-label">Gender *</label>
                <select class="form-select" name="sc_Gender" id="sc_Gender" required>
                    <option value="Male" <?php echo $fields['sc_Gender'] === 'Male' ? 'selected' : ''; ?>>Male (M)</option>
                    <option value="Female" <?php echo $fields['sc_Gender'] === 'Female' ? 'selected' : ''; ?>>Female (F)</option>
                </select>
            </div>
        </div>

        <h3 style="font-size:1.05rem;">Personal details</h3>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">First name *</label>
                <input class="form-control" name="sc_firstName" value="<?php echo h($fields['sc_firstName']); ?>" required>
            </div>
            <div class="col-md-6">
                <label class="form-label">Last name *</label>
                <input class="form-control" name="sc_lastName" value="<?php echo h($fields['sc_lastName']); ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label">Date of birth</label>
                <input type="date" class="form-control" name="sc_DOB" value="<?php echo h($fields['sc_DOB']); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Join date</label>
                <input type="date" class="form-control" name="sc_JoinDate" value="<?php echo h($fields['sc_JoinDate']); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Telephone</label>
                <input class="form-control" name="sc_Telephone" value="<?php echo h($fields['sc_Telephone']); ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Email</label>
                <input type="email" class="form-control" name="sc_Email" value="<?php echo h($fields['sc_Email']); ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Preferred name</label>
                <input class="form-control" name="preferred_name" value="<?php echo h($fields['preferred_name']); ?>">
            </div>
            <div class="col-12">
                <label class="form-label">Address</label>
                <textarea class="form-control" name="sc_Address" rows="2"><?php echo h($fields['sc_Address']); ?></textarea>
            </div>
            <div class="col-md-4">
                <label class="form-label">Patrol</label>
                <input class="form-control" name="patrol_name" value="<?php echo h($fields['patrol_name']); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">School</label>
                <input class="form-control" name="school_name" value="<?php echo h($fields['school_name']); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Grade</label>
                <input class="form-control" name="grade_class" value="<?php echo h($fields['grade_class']); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Emergency name</label>
                <input class="form-control" name="emergency_name" value="<?php echo h($fields['emergency_name']); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Emergency phone</label>
                <input class="form-control" name="emergency_phone" value="<?php echo h($fields['emergency_phone']); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Relation</label>
                <input class="form-control" name="emergency_relation" value="<?php echo h($fields['emergency_relation']); ?>">
            </div>
        </div>
        <div class="mt-3 ks-auth-actions">
            <button type="submit" class="btn btn-primary">Save scout</button>
            <a href="Scout.php" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<script>
(function () {
  var district = <?php echo json_encode($district); ?>;
  var groupSel = document.getElementById('wdb_group_id');
  var serial = document.querySelector('[name="reg_serial"]');
  var year = document.querySelector('[name="reg_year"]');
  var section = document.getElementById('sc_Section');
  var gender = document.getElementById('sc_Gender');
  var preview = document.getElementById('reg_preview');
  function code() {
    var opt = section.options[section.selectedIndex];
    return opt ? (opt.getAttribute('data-code') || '') : '';
  }
  function gcode() {
    return gender.value === 'Female' ? 'F' : 'M';
  }
  function refresh() {
    var opt = groupSel.options[groupSel.selectedIndex];
    var g = opt ? (opt.getAttribute('data-reg') || '') : '';
    var parts = [district, g, (serial.value || '').replace(/\D/g,''), (year.value || '').replace(/\D/g,''), code(), gcode()];
    preview.value = parts.every(Boolean) ? parts.join('/') : '';
  }
  [groupSel, serial, year, section, gender].forEach(function (el) {
    el.addEventListener('change', refresh);
    el.addEventListener('input', refresh);
  });
  refresh();
})();
</script>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
