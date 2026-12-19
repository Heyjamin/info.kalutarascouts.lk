<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_district_op('scouts_manage');

$district = scout_district_reg_no($conn);
$errors = [];
$fields = [
    'sc_firstName' => '', 'sc_lastName' => '', 'sc_DOB' => '',
    'sc_Gender' => 'Male', 'sc_Telephone' => '', 'sc_Email' => '', 'sc_Address' => '',
    'sc_Section' => 'Junior Scout', 'sc_JoinDate' => '', 'wdb_group_id' => '',
    'reg_year' => (string) date('Y'),
    'reg_serial' => (string) next_scout_serial($conn, $district),
    'preferred_name' => '', 'patrol_name' => '', 'school_name' => '', 'grade_class' => '',
    'emergency_name' => '', 'emergency_phone' => '', 'emergency_relation' => '',
    'photo_consent' => '0',
];
$sections = scout_section_catalog();
$groups = fetch_wdb_groups($conn_wdb);
$builtReg = '';
ensure_scout_photo_schema($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('register-scout', $guardError)) {
        $errors['general'] = $guardError ?? 'Security check failed.';
    } else {
        $fields['sc_firstName'] = upper_text(request_string('sc_firstName', 100));
        $fields['sc_lastName'] = upper_text(request_string('sc_lastName', 100));
        $fields['sc_DOB'] = request_date('sc_DOB');
        $fields['sc_Gender'] = request_enum('sc_Gender', ['Male', 'Female'], '');
        $fields['sc_Telephone'] = request_string('sc_Telephone', 20);
        $fields['sc_Email'] = request_email('sc_Email');
        $fields['sc_Address'] = upper_text(request_multiline('sc_Address', 500));
        $fields['sc_Section'] = request_string('sc_Section', 50);
        $fields['sc_JoinDate'] = request_date('sc_JoinDate');
        $fields['wdb_group_id'] = (string) request_int('wdb_group_id', 0);
        $fields['reg_year'] = request_string('reg_year', 4);
        $fields['reg_serial'] = request_string('reg_serial', 12);
        $fields['preferred_name'] = upper_text(request_string('preferred_name', 100));
        $fields['patrol_name'] = request_string('patrol_name', 100);
        $fields['school_name'] = request_string('school_name', 200);
        $fields['grade_class'] = request_string('grade_class', 50);
        $fields['emergency_name'] = upper_text(request_string('emergency_name', 150));
        $fields['emergency_phone'] = request_string('emergency_phone', 20);
        $fields['emergency_relation'] = request_string('emergency_relation', 80);
        $fields['photo_consent'] = request_bool('photo_consent') ? '1' : '0';
        $photoUpload = !empty($_FILES['scout_photo']) && (int) ($_FILES['scout_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($photoUpload && $fields['photo_consent'] !== '1') {
            $errors['scout_photo'] = 'Confirm photo consent before uploading a scout photo.';
        }

        $err = null;
        if (!validate_person_name($fields['sc_firstName'], 'First name', $err)) {
            $errors['sc_firstName'] = $err;
        }
        if (!validate_person_name($fields['sc_lastName'], 'Last name', $err)) {
            $errors['sc_lastName'] = $err;
        }
        if ($fields['sc_DOB'] === '') {
            $errors['sc_DOB'] = request_string('sc_DOB', 10) !== ''
                ? 'Date of birth is invalid.'
                : 'Date of birth is required to check the section age band.';
        }
        if ($fields['sc_Gender'] === '') {
            $errors['sc_Gender'] = 'Gender is required.';
        }
        if (!validate_phone_field($fields['sc_Telephone'], 'Telephone', $err)) {
            $errors['sc_Telephone'] = $err;
        }
        if (request_string('sc_Email', 150) !== '' && $fields['sc_Email'] === '') {
            $errors['sc_Email'] = 'Email is invalid.';
        }
        if ($fields['sc_JoinDate'] === '' && request_string('sc_JoinDate', 10) !== '') {
            $errors['sc_JoinDate'] = 'Join date is invalid.';
        }
        if (!validate_person_name($fields['preferred_name'], 'Preferred name', $err, false)) {
            $errors['preferred_name'] = $err;
        }
        if (!validate_phone_field($fields['emergency_phone'], 'Emergency phone', $err)) {
            $errors['emergency_phone'] = $err;
        }

        $sectionCode = scout_section_code_from_name($fields['sc_Section']);
        if ($sectionCode === '' || !is_valid_scout_section($fields['sc_Section'])) {
            $errors['sc_Section'] = 'Select Supipi, Singithi, Cub, Junior Scout, Senior Scout, or Rover.';
        } else {
            $fields['sc_Section'] = normalize_scout_section($fields['sc_Section']);
            $sectionCode = scout_section_code_from_name($fields['sc_Section']);
            if (empty($errors['sc_DOB'])) {
                $joinForAge = $fields['sc_JoinDate'] !== '' ? $fields['sc_JoinDate'] : date('Y-m-d');
                $sectionAgeErr = scout_section_age_failure($fields['sc_DOB'], $joinForAge, $fields['sc_Section']);
                if ($sectionAgeErr !== null) {
                    $errors['sc_DOB'] = $sectionAgeErr;
                }
            }
        }

        $year = preg_replace('/\D+/', '', $fields['reg_year']);
        $serial = preg_replace('/\D+/', '', $fields['reg_serial']);
        $fields['reg_year'] = $year;
        $fields['reg_serial'] = $serial;
        if ($year === '' || strlen($year) !== 4 || (int) $year < 1990 || (int) $year > ((int) date('Y') + 1)) {
            $errors['reg_year'] = 'Registered year must be a valid 4-digit year.';
        }
        if ($serial === '' || !ctype_digit($serial) || (int) $serial < 1) {
            $errors['reg_serial'] = 'Serial number must be a positive number.';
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
                    $groupReg = (string) ($g['group_no'] ?? group_number_from_name((string) $g['name']));
                    if ($groupName === '') {
                        $groupName = (string) $g['name'];
                    }
                    break;
                }
            }
            if ($groupName === '') {
                $errors['wdb_group_id'] = 'Select a valid Scout group';
            } elseif ($groupReg === '') {
                $errors['wdb_group_id'] = 'The selected group name has no number, so a register number cannot be built.';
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
            $fields['sc_Telephone'] = integrity_phone_default($fields['sc_Telephone']);
            $fields['sc_Address'] = integrity_address_default($fields['sc_Address']);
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
                $newScoutId = (int) $conn->insert_id;
                log_scout_activity($conn, $builtReg, 'scout.create', 'Scout registered');
                if (column_exists($conn, 'scout', 'photo_consent')) {
                    $consent = $fields['photo_consent'] === '1' ? 1 : 0;
                    if (column_exists($conn, 'scout', 'photo_consent_at') && $consent === 1) {
                        $c = $conn->prepare('UPDATE scout SET photo_consent = 1, photo_consent_at = NOW() WHERE sc_RegNo = ?');
                        if ($c) {
                            $c->bind_param('s', $builtReg);
                            $c->execute();
                            $c->close();
                        }
                    } else {
                        $c = $conn->prepare('UPDATE scout SET photo_consent = ? WHERE sc_RegNo = ?');
                        if ($c) {
                            $c->bind_param('is', $consent, $builtReg);
                            $c->execute();
                            $c->close();
                        }
                    }
                }
                if (column_exists($conn, 'scout_section_history', 'sc_RegNo')) {
                    $sec = $fields['sc_Section'];
                    $h = $conn->prepare('INSERT INTO scout_section_history (sc_RegNo, section_name, started_on, recorded_by) VALUES (?,?,?,?)');
                    if ($h) {
                        $h->bind_param('ssss', $builtReg, $sec, $join, $by);
                        $h->execute();
                        $h->close();
                    }
                }
                $guardians = parse_guardians_from_post();
                sync_scout_guardians($conn, $builtReg, $guardians);
                if ($guardians) {
                    log_scout_activity($conn, $builtReg, 'guardian.sync', 'Guardian details saved (' . count($guardians) . ')');
                }
                if (!empty($photoUpload)) {
                    $photoErr = null;
                    if (save_scout_photo($conn, $builtReg, $_FILES['scout_photo'], $photoErr)) {
                        log_scout_activity($conn, $builtReg, 'scout.photo', 'Passport photo uploaded');
                    } elseif ($photoErr) {
                        flash_set('warning', 'Scout saved, but photo upload failed: ' . $photoErr);
                        header('Location: UpdateScout.php?id=' . $newScoutId);
                        exit();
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
$guardianForm = guardians_for_form(
    $_SERVER['REQUEST_METHOD'] === 'POST' ? parse_guardians_from_post() : [],
    2
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register Scout</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('user-plus', 'ks-icon', 20); ?> Register scout</h2>
            <p class="lede">New youth membership for the Kalutara District register.</p>
        </div>
        <div class="ks-page-actions">
            <a href="BulkRegisterScouts.php" class="btn btn-primary"><?php echo ks_icon('upload', 'ks-icon', 16); ?> Bulk upload</a>
            <a href="Scout.php" class="btn btn-secondary"><?php echo ks_icon('arrow-left', 'ks-icon', 16); ?> Back to records</a>
        </div>
    </div>
    <?php if (isset($errors['general'])): ?><div class="alert alert-danger"><?php echo h($errors['general']); ?></div><?php endif; ?>
    <?php if (isset($errors['sc_RegNo'])): ?><div class="alert alert-danger"><?php echo h($errors['sc_RegNo']); ?></div><?php endif; ?>

    <form method="post" id="scoutRegisterForm" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <div class="reg-layout">
            <aside class="reg-ticket">
                <strong>Register number</strong>
                <input id="reg_preview" value="<?php echo h($builtReg); ?>" readonly aria-label="Register number preview">
            </aside>
            <div class="ks-sheet" style="margin-bottom:0;">
                <div class="form-block">
                    <h3>Membership</h3>
                    <div class="row g-3">
                        <div class="col-md-2">
                            <label class="form-label">District</label>
                            <input class="form-control" value="<?php echo h($district); ?>" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Scout group *</label>
                            <select class="form-select" name="wdb_group_id" id="wdb_group_id" required>
                                <option value="">Select group…</option>
                                <?php foreach ($groups as $g): ?>
                                    <option value="<?php echo (int) $g['id']; ?>"
                                            data-reg="<?php echo h((string) ($g['group_no'] ?? '')); ?>"
                                            data-school="<?php echo h((string) ($g['school'] ?? '')); ?>"
                                        <?php echo (string) $fields['wdb_group_id'] === (string) $g['id'] ? 'selected' : ''; ?>>
                                        <?php echo h(wdb_group_option_label($g)); ?>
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
                        <div class="col-md-6">
                            <label class="form-label">Section *</label>
                                <select class="form-select" name="sc_Section" id="sc_Section" required>
                                    <?php foreach ($sections as $s): ?>
                                        <option value="<?php echo h($s['name']); ?>" data-code="<?php echo h($s['code']); ?>"
                                            <?php echo $fields['sc_Section'] === $s['name'] ? 'selected' : ''; ?>>
                                            <?php echo h($s['label']); ?><?php echo !empty($s['parent']) ? ' · ' . h($s['parent']) : ''; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php if (isset($errors['sc_Section'])): ?><div class="text-danger"><?php echo h($errors['sc_Section']); ?></div><?php endif; ?>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Gender *</label>
                            <select class="form-select" name="sc_Gender" id="sc_Gender" required>
                                <option value="Male" <?php echo $fields['sc_Gender'] === 'Male' ? 'selected' : ''; ?>>Male</option>
                                <option value="Female" <?php echo $fields['sc_Gender'] === 'Female' ? 'selected' : ''; ?>>Female</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="form-block">
                    <h3>Personal details</h3>
                    <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">First name *</label>
                <input class="form-control ks-upper" name="sc_firstName" value="<?php echo h_upper($fields['sc_firstName']); ?>" required>
            </div>
            <div class="col-md-6">
                <label class="form-label">Last name *</label>
                <input class="form-control ks-upper" name="sc_lastName" value="<?php echo h_upper($fields['sc_lastName']); ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label">Date of birth *</label>
                <input type="date" class="form-control" name="sc_DOB" value="<?php echo h($fields['sc_DOB']); ?>" required>
                <?php if (isset($errors['sc_DOB'])): ?><div class="text-danger"><?php echo h($errors['sc_DOB']); ?></div><?php endif; ?>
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
                <input class="form-control ks-upper" name="preferred_name" value="<?php echo h_upper($fields['preferred_name']); ?>">
            </div>
            <div class="col-12">
                <label class="form-label">Address</label>
                <textarea class="form-control ks-upper" name="sc_Address" rows="2"><?php echo h_upper($fields['sc_Address']); ?></textarea>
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
                <input class="form-control ks-upper" name="emergency_name" value="<?php echo h_upper($fields['emergency_name']); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Emergency phone</label>
                <input class="form-control" name="emergency_phone" value="<?php echo h($fields['emergency_phone']); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Relation</label>
                <input class="form-control" name="emergency_relation" value="<?php echo h($fields['emergency_relation']); ?>">
            </div>
            <div class="col-md-6">
                <?php render_portrait_upload_field('scout_photo', 'scoutPhotoPreview', '', 'Passport photo', 'Passport-size bust photo (JPG/PNG/WEBP/GIF, max 2 MB).'); ?>
                <?php if (isset($errors['scout_photo'])): ?><div class="text-danger"><?php echo h($errors['scout_photo']); ?></div><?php endif; ?>
            </div>
            <div class="col-md-6">
                <label class="form-label">Photo consent</label>
                <div class="form-check" style="margin-top:0.45rem;">
                    <input class="form-check-input" type="checkbox" name="photo_consent" id="photo_consent" value="1" <?php echo $fields['photo_consent'] === '1' ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="photo_consent">Photo consent on file (required to upload)</label>
                </div>
            </div>
                    </div>
                </div>
                <?php render_guardian_form_fields($guardianForm); ?>
                <div class="form-block">
                    <div class="mt-3 ks-auth-actions">
                        <button type="submit" class="btn btn-primary">Save scout</button>
                        <a href="Scout.php" class="btn btn-secondary">Cancel</a>
                    </div>
                </div>
            </div>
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
