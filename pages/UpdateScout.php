<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_district_op('scouts_manage');

$id = request_int('sc_Id', 0);
if ($id <= 0) {
    $id = request_int('id', 0, 'GET');
}
if ($id <= 0) {
    flash_set('danger', 'Scout not found.');
    header('Location: Scout.php');
    exit();
}

$stmt = $conn->prepare('SELECT * FROM scout WHERE sc_Id = ? LIMIT 1');
$stmt->bind_param('i', $id);
$stmt->execute();
$scout = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$scout) {
    flash_set('danger', 'Scout not found.');
    header('Location: Scout.php');
    exit();
}

$errors = [];
$sections = scout_section_catalog();
$groups = fetch_wdb_groups($conn_wdb, false);
$statusOpts = membership_status_options();
ensure_scout_photo_schema($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('update-scout', $guardError)) {
        $errors['general'] = $guardError ?? 'Security check failed.';
    } else {
        $reg = request_string('sc_RegNo', 80);
        $first = upper_text(request_string('sc_firstName', 100));
        $last = upper_text(request_string('sc_lastName', 100));
        $dobRaw = request_string('sc_DOB', 10);
        $dob = request_date('sc_DOB');
        $gender = request_enum('sc_Gender', ['Male', 'Female'], '');
        $phone = request_string('sc_Telephone', 20);
        $emailRaw = request_string('sc_Email', 150);
        $email = request_email('sc_Email');
        $address = upper_text(request_multiline('sc_Address', 500));
        $section = request_string('sc_Section', 50);
        $joinRaw = request_string('sc_JoinDate', 10);
        $join = request_date('sc_JoinDate');
        $gid = request_int('wdb_group_id', 0);
        $ms = request_enum('membership_status', array_keys($statusOpts), 'active');
        $highest = upper_text(request_string('sc_highestAwd', 200));
        $preferred = upper_text(request_string('preferred_name', 100));
        $patrol = request_string('patrol_name', 100);
        $school = request_string('school_name', 200);
        $grade = request_string('grade_class', 50);
        $en = upper_text(request_string('emergency_name', 150));
        $ep = request_string('emergency_phone', 20);
        $er = request_string('emergency_relation', 80);
        $photoConsent = request_bool('photo_consent') ? 1 : 0;
        $notes = request_multiline('staff_notes', 2000);
        $photoUpload = !empty($_FILES['scout_photo']) && (int) ($_FILES['scout_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($photoUpload && $photoConsent !== 1) {
            $errors['scout_photo'] = 'Confirm photo consent before uploading a scout photo.';
        }

        $err = null;
        if ($reg === '' || !validate_person_name($first, 'First name', $err) || !validate_person_name($last, 'Last name', $err)) {
            $errors['general'] = $err ?: 'Registration number and name are required.';
        }
        $regErr = null;
        $parsed = parse_scout_reg_no($reg);
        if ($reg !== '' && $parsed === null) {
            $legacy = (string) ($scout['sc_RegNo'] ?? '');
            if ($reg !== $legacy && !validate_scout_reg_no($reg, $regErr)) {
                $errors['sc_RegNo'] = $regErr;
            }
        } elseif ($parsed !== null) {
            // Keep Junior/Senior Scout choice; only sync gender from the reg number.
            $gender = $parsed['gender'];
            if (scout_section_code_from_name($section) === '') {
                $section = $parsed['section_name'];
            }
        }
        if (!is_valid_scout_section($section)) {
            $errors['sc_Section'] = 'Section must be Supipi, Singithi, Cub, Junior Scout, Senior Scout, or Rover';
        } else {
            $section = normalize_scout_section($section);
        }
        if ($dobRaw !== '' && $dob === '') {
            $errors['sc_DOB'] = 'Invalid date of birth';
        }
        if ($joinRaw !== '' && $join === '') {
            $errors['sc_JoinDate'] = 'Invalid join date';
        }
        if (empty($errors['sc_Section']) && empty($errors['sc_DOB']) && empty($errors['sc_JoinDate'])) {
            $dobForAge = $dob !== '' ? $dob : (string) ($scout['sc_DOB'] ?? '');
            $joinForAge = $join !== '' ? $join : ((string) ($scout['sc_JoinDate'] ?? '') !== '' ? (string) $scout['sc_JoinDate'] : date('Y-m-d'));
            if ($dobForAge === '' || strpos($dobForAge, '0000') === 0) {
                $errors['sc_DOB'] = 'Date of birth is required to check the section age band.';
            } else {
                $sectionAgeErr = scout_section_age_failure($dobForAge, $joinForAge, $section);
                if ($sectionAgeErr !== null) {
                    $errors['sc_DOB'] = $sectionAgeErr;
                }
            }
        }
        if ($emailRaw !== '' && $email === '') {
            $errors['sc_Email'] = 'Email is invalid';
        }
        if (!validate_phone_field($phone, 'Telephone', $err)) {
            $errors['sc_Telephone'] = $err;
        }
        if (!validate_phone_field($ep, 'Emergency phone', $err)) {
            $errors['emergency_phone'] = $err;
        }
        if (!isset($statusOpts[$ms])) {
            $ms = 'active';
        }
        $groupName = $gid > 0 ? wdb_group_name($conn_wdb, $gid) : ($scout['sc_Group'] ?? '');
        if ($gid > 0 && $groupName === '') {
            $errors['wdb_group_id'] = 'Invalid Scout group';
        }

        $chk = $conn->prepare('SELECT sc_Id FROM scout WHERE sc_RegNo = ? AND sc_Id <> ? LIMIT 1');
        $chk->bind_param('si', $reg, $id);
        $chk->execute();
        $chk->store_result();
        if ($chk->num_rows > 0) {
            $errors['sc_RegNo'] = 'Registration number already in use';
        }
        $chk->close();

        if (!$errors) {
            $phone = integrity_phone_default($phone);
            $address = integrity_address_default($address);
            $by = current_username();
            $oldSection = $scout['sc_Section'] ?? '';
            // Aged out leaves the active roll, but the scout can still open the profile until marked inactive.
            $status = in_array($ms, ['active', 'aged_out'], true) ? 1 : 0;
            $dobVal = $dob !== '' ? $dob : null;
            $joinVal = $join !== '' ? $join : null;

            if (column_exists($conn, 'scout', 'wdb_group_id')) {
                $sql = 'UPDATE scout SET sc_RegNo=?, sc_firstName=?, sc_lastName=?, sc_Address=?, sc_Telephone=?, sc_Email=?,
                        sc_Section=?, sc_DOB=?, sc_Gender=?, sc_Group=?, wdb_group_id=?, sc_JoinDate=?, sc_status=?,
                        membership_status=?, sc_highestAwd=?, preferred_name=?, patrol_name=?, school_name=?, grade_class=?,
                        emergency_name=?, emergency_phone=?, emergency_relation=?, photo_consent=?, staff_notes=?, sc_updatedBy=?
                        WHERE sc_Id=?';
                $stmt = $conn->prepare($sql);
                $gidVal = $gid > 0 ? $gid : 0;
                // Types must match 26 params: 10s,i,s,i,s,8s,i,2s,i
                $stmt->bind_param(
                    'ssssssssssisisssssssssissi',
                    $reg, $first, $last, $address, $phone, $email, $section, $dobVal, $gender, $groupName,
                    $gidVal, $joinVal, $status, $ms, $highest, $preferred, $patrol, $school, $grade,
                    $en, $ep, $er, $photoConsent, $notes, $by, $id
                );
            } else {
                $sql = 'UPDATE scout SET sc_RegNo=?, sc_firstName=?, sc_lastName=?, sc_Address=?, sc_Telephone=?, sc_Email=?,
                        sc_Section=?, sc_DOB=?, sc_Gender=?, sc_Group=?, sc_JoinDate=?, sc_status=?, sc_highestAwd=?, sc_updatedBy=?
                        WHERE sc_Id=?';
                $stmt = $conn->prepare($sql);
                $stmt->bind_param(
                    'sssssssssssissi',
                    $reg, $first, $last, $address, $phone, $email, $section, $dobVal, $gender, $groupName,
                    $joinVal, $status, $highest, $by, $id
                );
            }

            if ($stmt && $stmt->execute()) {
                if ($section !== '' && $section !== $oldSection && column_exists($conn, 'scout_section_history', 'sc_RegNo')) {
                    $conn->query("UPDATE scout_section_history SET ended_on = CURDATE() WHERE sc_RegNo = '" . $conn->real_escape_string($reg) . "' AND ended_on IS NULL");
                    $h = $conn->prepare('INSERT INTO scout_section_history (sc_RegNo, section_name, started_on, recorded_by) VALUES (?,?,CURDATE(),?)');
                    if ($h) {
                        $h->bind_param('sss', $reg, $section, $by);
                        $h->execute();
                        $h->close();
                    }
                }
                $oldReg = (string) ($scout['sc_RegNo'] ?? '');
                $guardians = parse_guardians_from_post();
                if ($oldReg !== '' && $oldReg !== $reg) {
                    // Drop rows keyed to the previous registration number before writing the new one.
                    $conn->query("DELETE FROM scout_guardian WHERE sc_RegNo = '" . $conn->real_escape_string($oldReg) . "'");
                }
                sync_scout_guardians($conn, $reg, $guardians);
                log_scout_activity($conn, $reg, 'scout.update', 'Scout profile updated');
                log_scout_activity($conn, $reg, 'guardian.sync', 'Guardian details saved (' . count($guardians) . ')');
                if (!empty($photoUpload)) {
                    $photoErr = null;
                    if (save_scout_photo($conn, $reg, $_FILES['scout_photo'], $photoErr)) {
                        log_scout_activity($conn, $reg, 'scout.photo', 'Passport photo updated');
                    } elseif ($photoErr) {
                        flash_set('warning', 'Scout updated, but photo upload failed: ' . $photoErr);
                        header('Location: UpdateScout.php?id=' . $id);
                        exit();
                    }
                }
                if (column_exists($conn, 'scout', 'archived_at')) {
                    if (in_array($ms, ['active', 'aged_out'], true)) {
                        $conn->query('UPDATE scout SET archived_at = NULL WHERE sc_Id = ' . (int) $id);
                    } else {
                        $conn->query('UPDATE scout SET archived_at = COALESCE(archived_at, NOW()) WHERE sc_Id = ' . (int) $id);
                        $wasActive = (string) ($scout['membership_status'] ?? 'active') === 'active' && (int) ($scout['sc_status'] ?? 1) === 1;
                        if ($wasActive) {
                            log_scout_activity($conn, $reg, 'scout.archive', 'Archived from the scout profile (' . $ms . ')');
                        }
                    }
                }
                flash_set('success', 'Scout updated.');
                header('Location: Scout.php');
                exit();
            }
            $errors['general'] = 'Could not update scout.';
            error_log($stmt ? $stmt->error : $conn->error);
        }

        $scout = array_merge($scout, [
            'sc_RegNo' => $reg, 'sc_firstName' => $first, 'sc_lastName' => $last,
            'sc_DOB' => $dob, 'sc_Gender' => $gender, 'sc_Telephone' => $phone, 'sc_Email' => $email,
            'sc_Address' => $address, 'sc_Section' => $section, 'sc_JoinDate' => $join,
            'wdb_group_id' => $gid, 'membership_status' => $ms, 'sc_highestAwd' => $highest,
            'preferred_name' => $preferred, 'patrol_name' => $patrol, 'school_name' => $school,
            'grade_class' => $grade, 'emergency_name' => $en, 'emergency_phone' => $ep,
            'emergency_relation' => $er, 'staff_notes' => $notes, 'photo_consent' => $photoConsent,
        ]);
    }
}

$guardianForm = guardians_for_form(
    $_SERVER['REQUEST_METHOD'] === 'POST'
        ? parse_guardians_from_post()
        : fetch_scout_guardians($conn, (string) ($scout['sc_RegNo'] ?? '')),
    2
);
$scoutPhotoPath = fetch_scout_photo_path($conn, (string) ($scout['sc_RegNo'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Scout</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4" style="max-width:820px;">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('user-pen', 'ks-icon', 20); ?> Edit scout</h2>
        </div>
        <div class="ks-page-actions">
            <a class="btn btn-warning" href="IssuePin.php?id=<?php echo $id; ?>"><?php echo ks_icon('key-round', 'ks-icon', 16); ?> Issue PIN</a>
            <a class="btn btn-secondary" href="ScoutReport.php?reg=<?php echo urlencode($scout['sc_RegNo']); ?>"><?php echo ks_icon('file-text', 'ks-icon', 16); ?> Report</a>
            <a class="btn btn-secondary" href="Scout.php"><?php echo ks_icon('arrow-left', 'ks-icon', 16); ?> Back</a>
        </div>
    </div>
    <?php if (isset($errors['general'])): ?><div class="alert alert-danger"><?php echo h($errors['general']); ?></div><?php endif; ?>
    <form method="post" class="ks-sheet" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="sc_Id" value="<?php echo $id; ?>">
        <div class="form-block">
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Registration number *</label>
                <input class="form-control" name="sc_RegNo" value="<?php echo h($scout['sc_RegNo']); ?>" required>
                <div class="form-text">New format: <code>14/129/3042/2026/SI/M</code> (District/Group/Serial/Year/Section/Gender)</div>
                <?php if (isset($errors['sc_RegNo'])): ?><div class="text-danger"><?php echo h($errors['sc_RegNo']); ?></div><?php endif; ?>
                <?php
                $oldRegNo = trim((string) ($scout['OLD_Reg_No'] ?? ''));
                if ($oldRegNo !== ''):
                ?>
                <div class="form-text">Previous register number: <strong><?php echo h($oldRegNo); ?></strong></div>
                <?php endif; ?>
            </div>
            <div class="col-md-6">
                <label class="form-label">Scout group</label>
                <select class="form-select" name="wdb_group_id">
                    <option value="0">— Keep / unset —</option>
                    <?php foreach ($groups as $g): ?>
                        <option value="<?php echo (int) $g['id']; ?>" <?php echo (int) ($scout['wdb_group_id'] ?? 0) === (int) $g['id'] ? 'selected' : ''; ?>>
                            <?php echo h(wdb_group_option_label($g)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Current label: <?php echo h($scout['sc_Group'] ?? ''); ?></div>
            </div>
            <div class="col-md-6"><label class="form-label">First name</label><input class="form-control ks-upper" name="sc_firstName" value="<?php echo h_upper($scout['sc_firstName']); ?>" required></div>
            <div class="col-md-6"><label class="form-label">Last name</label><input class="form-control ks-upper" name="sc_lastName" value="<?php echo h_upper($scout['sc_lastName']); ?>" required></div>
            <div class="col-md-4"><label class="form-label">DOB</label><input type="date" class="form-control" name="sc_DOB" value="<?php echo h(date_input_value($scout['sc_DOB'] ?? '')); ?>"></div>
            <div class="col-md-4">
                <label class="form-label">Gender</label>
                <select class="form-select" name="sc_Gender">
                    <option value="">—</option>
                    <option value="Male" <?php echo ($scout['sc_Gender'] ?? '') === 'Male' ? 'selected' : ''; ?>>Male</option>
                    <option value="Female" <?php echo ($scout['sc_Gender'] ?? '') === 'Female' ? 'selected' : ''; ?>>Female</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Section</label>
                <select class="form-select" name="sc_Section">
                    <?php
                    $curSec = normalize_scout_section((string) ($scout['sc_Section'] ?? ''));
                    foreach ($sections as $s):
                        $sel = strcasecmp($curSec, $s['name']) === 0;
                    ?>
                        <option value="<?php echo h($s['name']); ?>" <?php echo $sel ? 'selected' : ''; ?>>
                            <?php echo h($s['label']); ?><?php echo !empty($s['parent']) ? ' · ' . h($s['parent']) : ''; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['sc_Section'])): ?><div class="text-danger"><?php echo h($errors['sc_Section']); ?></div><?php endif; ?>
            </div>
            <div class="col-md-4"><label class="form-label">Join date</label><input type="date" class="form-control" name="sc_JoinDate" value="<?php echo h(date_input_value($scout['sc_JoinDate'] ?? '')); ?>"></div>
            <div class="col-md-4">
                <label class="form-label">Membership status</label>
                <select class="form-select" name="membership_status">
                    <?php foreach ($statusOpts as $k => $label): ?>
                        <option value="<?php echo h($k); ?>" <?php echo ($scout['membership_status'] ?? 'active') === $k ? 'selected' : ''; ?>><?php echo h($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="hint">Aged out keeps profile login. Choose Inactive, Transferred, or Left to archive this scout and stop scout login. Choose Active to put them back on the roll. Integrity marks Supipi, Singithi, Cub and Scout as Aged out at 18, and Rover at 26.</p>
            </div>
            <div class="col-md-4"><label class="form-label">Highest award</label><input class="form-control ks-upper" name="sc_highestAwd" value="<?php echo h_upper($scout['sc_highestAwd'] ?? ''); ?>"></div>
            <div class="col-md-4"><label class="form-label">Telephone</label><input class="form-control" name="sc_Telephone" value="<?php echo h($scout['sc_Telephone'] ?? ''); ?>"></div>
            <div class="col-md-4"><label class="form-label">Email</label><input class="form-control" name="sc_Email" value="<?php echo h($scout['sc_Email'] ?? ''); ?>"></div>
            <div class="col-md-4"><label class="form-label">Preferred name</label><input class="form-control ks-upper" name="preferred_name" value="<?php echo h_upper($scout['preferred_name'] ?? ''); ?>"></div>
            <div class="col-12"><label class="form-label">Address</label><textarea class="form-control ks-upper" name="sc_Address" rows="2"><?php echo h_upper($scout['sc_Address'] ?? ''); ?></textarea></div>
            <div class="col-md-4"><label class="form-label">Patrol</label><input class="form-control" name="patrol_name" value="<?php echo h($scout['patrol_name'] ?? ''); ?>"></div>
            <div class="col-md-4"><label class="form-label">School</label><input class="form-control" name="school_name" value="<?php echo h($scout['school_name'] ?? ''); ?>"></div>
            <div class="col-md-4"><label class="form-label">Grade</label><input class="form-control" name="grade_class" value="<?php echo h($scout['grade_class'] ?? ''); ?>"></div>
            <div class="col-md-4"><label class="form-label">Emergency name</label><input class="form-control ks-upper" name="emergency_name" value="<?php echo h_upper($scout['emergency_name'] ?? ''); ?>"></div>
            <div class="col-md-4"><label class="form-label">Emergency phone</label><input class="form-control" name="emergency_phone" value="<?php echo h($scout['emergency_phone'] ?? ''); ?>"></div>
            <div class="col-md-4"><label class="form-label">Relation</label><input class="form-control" name="emergency_relation" value="<?php echo h($scout['emergency_relation'] ?? ''); ?>"></div>
            <div class="col-md-6">
                <?php render_portrait_upload_field('scout_photo', 'scoutPhotoPreview', $scoutPhotoPath, 'Passport photo', 'Passport-size bust photo (JPG/PNG/WEBP/GIF, max 2 MB). Leave empty to keep the current photo.'); ?>
                <?php if (isset($errors['scout_photo'])): ?><div class="text-danger"><?php echo h($errors['scout_photo']); ?></div><?php endif; ?>
            </div>
            <div class="col-md-6">
                <label class="form-label">Photo consent</label>
                <div class="form-check" style="margin-top:0.45rem;">
                    <input class="form-check-input" type="checkbox" name="photo_consent" id="photo_consent" <?php echo !empty($scout['photo_consent']) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="photo_consent">Photo consent on file (required to upload)</label>
                </div>
            </div>
            <div class="col-12"><label class="form-label">Staff notes</label><textarea class="form-control" name="staff_notes" rows="2"><?php echo h($scout['staff_notes'] ?? ''); ?></textarea></div>
        </div>
        </div>
        <?php render_guardian_form_fields($guardianForm); ?>
        <div class="form-block">
        <div class="mt-3 ks-auth-actions">
            <button type="submit" class="btn btn-primary">Save changes</button>
            <a href="Scout.php" class="btn btn-secondary">Cancel</a>
        </div>
        </div>
    </form>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
