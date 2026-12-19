<?php
require_once __DIR__ . '/../includes/bootstrap.php';

// Scout self-service: personal details, guardian details and profile picture.
// A scout can NOT reset or change the PIN here. A forgotten PIN is reset by ADC Admin,
// asked for through the scout's own scout leader.
require_scout();
$reg = (string) $_SESSION['scout_reg_no'];
ensure_scout_photo_schema($conn);

$stmt = $conn->prepare('SELECT * FROM scout WHERE sc_RegNo = ? LIMIT 1');
$stmt->bind_param('s', $reg);
$stmt->execute();
$scout = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$scout) {
    scout_sign_out();
    header('Location: ScoutLogin.php');
    exit();
}

$errors = [];
$flash = flash_pull();
$existingGuardians = fetch_scout_guardians($conn, $reg);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('my-details', $guardError)) {
        $errors['general'] = $guardError ?? 'Security check failed.';
    } else {
        $preferred = upper_text(request_string('preferred_name', 100));
        $phone = request_string('sc_Telephone', 20);
        $emailRaw = request_string('sc_Email', 150);
        $email = request_email('sc_Email');
        $address = upper_text(request_multiline('sc_Address', 500));
        $school = request_string('school_name', 200);
        $grade = request_string('grade_class', 50);
        $en = upper_text(request_string('emergency_name', 150));
        $ep = request_string('emergency_phone', 20);
        $er = request_string('emergency_relation', 80);
        $consent = request_bool('photo_consent') ? 1 : 0;
        $photoUpload = !empty($_FILES['scout_photo']) && (int) ($_FILES['scout_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        $err = null;
        if ($preferred !== '' && !validate_person_name($preferred, 'Preferred name', $err, false)) {
            $errors['preferred_name'] = $err;
        }
        if (!validate_phone_field($phone, 'Telephone', $err)) {
            $errors['sc_Telephone'] = $err;
        }
        if ($emailRaw !== '' && $email === '') {
            $errors['sc_Email'] = 'Email is invalid.';
        }
        if (!validate_phone_field($ep, 'Emergency phone', $err)) {
            $errors['emergency_phone'] = $err;
        }
        if ($photoUpload && $consent !== 1) {
            $errors['scout_photo'] = 'Tick the photo consent box before uploading a photo.';
        }
        $guardians = parse_guardians_from_post();
        if ($existingGuardians && !$guardians) {
            $errors['guardian'] = 'Keep at least one guardian on your record.';
        }

        if (!$errors) {
            $phone = integrity_phone_default($phone);
            $address = integrity_address_default($address);
            $by = 'scout ' . $reg;
            $up = $conn->prepare('UPDATE scout SET preferred_name=?, sc_Telephone=?, sc_Email=?, sc_Address=?, school_name=?, grade_class=?,
                    emergency_name=?, emergency_phone=?, emergency_relation=?, photo_consent=?, sc_updatedBy=? WHERE sc_RegNo=?');
            $ok = false;
            if ($up) {
                $up->bind_param('sssssssssiss', $preferred, $phone, $email, $address, $school, $grade, $en, $ep, $er, $consent, $by, $reg);
                $ok = $up->execute();
                $up->close();
            }
            if ($ok) {
                sync_scout_guardians($conn, $reg, $guardians);
                log_scout_activity($conn, $reg, 'scout.self_update', 'Scout updated own details');
                log_scout_activity($conn, $reg, 'guardian.sync', 'Guardian details saved by scout (' . count($guardians) . ')');
                if ($photoUpload) {
                    $photoErr = null;
                    if (save_scout_photo($conn, $reg, $_FILES['scout_photo'], $photoErr)) {
                        log_scout_activity($conn, $reg, 'scout.photo', 'Profile picture updated by scout');
                    } else {
                        flash_set('warning', 'Your details were saved, but the picture could not be uploaded: ' . ($photoErr ?: 'try a different file.'));
                        header('Location: MyDetails.php');
                        exit();
                    }
                }
                flash_set('success', 'Your details were updated.');
                header('Location: MyProfile.php');
                exit();
            }
            $errors['general'] = 'Your details could not be saved. Try again.';
            error_log('MyDetails update failed for ' . $reg . ': ' . $conn->error);
        }

        $scout = array_merge($scout, [
            'preferred_name' => $preferred, 'sc_Telephone' => $phone, 'sc_Email' => $emailRaw, 'sc_Address' => $address,
            'school_name' => $school, 'grade_class' => $grade, 'emergency_name' => $en, 'emergency_phone' => $ep,
            'emergency_relation' => $er, 'photo_consent' => $consent,
        ]);
    }
}

$guardianForm = guardians_for_form(
    $_SERVER['REQUEST_METHOD'] === 'POST' ? parse_guardians_from_post() : $existingGuardians,
    2
);
$scoutPhotoPath = fetch_scout_photo_path($conn, $reg);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update my details</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-scout">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4" style="max-width:820px;">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('pen-line', 'ks-icon', 20); ?> Update my details</h2>
            <p class="lede">Keep your contact details, guardian details and picture up to date.</p>
        </div>
        <a class="btn btn-secondary" href="MyProfile.php"><?php echo ks_icon('arrow-left', 'ks-icon', 16); ?> Back to my profile</a>
    </div>
    <?php render_flash($flash); ?>
    <?php if (isset($errors['general'])): ?><div class="alert alert-danger"><?php echo h($errors['general']); ?></div><?php endif; ?>

    <div class="alert alert-info">
        Your name, date of birth, section, group and registration number are set by your scout leader. If any of them is wrong, ask your scout leader to correct it.
        You cannot change your PIN here. If you forgot your PIN or need a new one, ask your scout leader to contact ADC Admin to reset it.
    </div>

    <form method="post" class="ks-sheet" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <div class="form-block">
            <h3>About me</h3>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Name</label>
                    <input class="form-control" value="<?php echo h_upper(trim(($scout['sc_firstName'] ?? '') . ' ' . ($scout['sc_lastName'] ?? ''))); ?>" disabled>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Registration number</label>
                    <input class="form-control" value="<?php echo h($scout['sc_RegNo']); ?>" disabled>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="preferred_name">Preferred name</label>
                    <input class="form-control ks-upper" id="preferred_name" name="preferred_name" maxlength="100" value="<?php echo h_upper($scout['preferred_name'] ?? ''); ?>">
                    <?php if (isset($errors['preferred_name'])): ?><div class="text-danger"><?php echo h($errors['preferred_name']); ?></div><?php endif; ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="sc_Telephone">Telephone</label>
                    <input class="form-control" id="sc_Telephone" name="sc_Telephone" inputmode="tel" maxlength="20" value="<?php echo h($scout['sc_Telephone'] ?? ''); ?>">
                    <?php if (isset($errors['sc_Telephone'])): ?><div class="text-danger"><?php echo h($errors['sc_Telephone']); ?></div><?php endif; ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="sc_Email">Email</label>
                    <input class="form-control" type="email" id="sc_Email" name="sc_Email" maxlength="150" value="<?php echo h($scout['sc_Email'] ?? ''); ?>">
                    <?php if (isset($errors['sc_Email'])): ?><div class="text-danger"><?php echo h($errors['sc_Email']); ?></div><?php endif; ?>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="school_name">School</label>
                    <input class="form-control" id="school_name" name="school_name" maxlength="200" value="<?php echo h($scout['school_name'] ?? ''); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="grade_class">Grade</label>
                    <input class="form-control" id="grade_class" name="grade_class" maxlength="50" value="<?php echo h($scout['grade_class'] ?? ''); ?>">
                </div>
                <div class="col-12">
                    <label class="form-label" for="sc_Address">Address</label>
                    <textarea class="form-control ks-upper" id="sc_Address" name="sc_Address" rows="2"><?php echo h_upper($scout['sc_Address'] ?? ''); ?></textarea>
                </div>
            </div>
        </div>

        <div class="form-block">
            <h3>Emergency contact</h3>
            <div class="row g-3">
                <div class="col-md-4"><label class="form-label">Name</label><input class="form-control ks-upper" name="emergency_name" maxlength="150" value="<?php echo h_upper($scout['emergency_name'] ?? ''); ?>"></div>
                <div class="col-md-4">
                    <label class="form-label">Phone</label>
                    <input class="form-control" name="emergency_phone" inputmode="tel" maxlength="20" value="<?php echo h($scout['emergency_phone'] ?? ''); ?>">
                    <?php if (isset($errors['emergency_phone'])): ?><div class="text-danger"><?php echo h($errors['emergency_phone']); ?></div><?php endif; ?>
                </div>
                <div class="col-md-4"><label class="form-label">Relation</label><input class="form-control" name="emergency_relation" maxlength="80" value="<?php echo h($scout['emergency_relation'] ?? ''); ?>"></div>
            </div>
        </div>

        <?php if (isset($errors['guardian'])): ?><div class="alert alert-danger"><?php echo h($errors['guardian']); ?></div><?php endif; ?>
        <?php render_guardian_form_fields($guardianForm, 'Guardian details'); ?>

        <div class="form-block">
            <h3>Profile picture</h3>
            <div class="row g-3">
                <div class="col-md-6">
                    <?php render_portrait_upload_field('scout_photo', 'myPhotoPreview', $scoutPhotoPath, 'My picture', 'A clear passport-style photo (JPG, PNG, WEBP or GIF, up to 2 MB). Leave empty to keep the current picture.'); ?>
                    <?php if (isset($errors['scout_photo'])): ?><div class="text-danger"><?php echo h($errors['scout_photo']); ?></div><?php endif; ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Photo consent</label>
                    <div class="form-check" style="margin-top:0.45rem;">
                        <input class="form-check-input" type="checkbox" name="photo_consent" id="photo_consent" <?php echo !empty($scout['photo_consent']) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="photo_consent">My guardian and I agree that my photo is kept on my scout record.</label>
                    </div>
                </div>
            </div>
        </div>

        <div class="form-block">
            <div class="mt-3 ks-auth-actions">
                <button type="submit" class="btn btn-primary">Save my details</button>
                <a href="MyProfile.php" class="btn btn-secondary">Cancel</a>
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
