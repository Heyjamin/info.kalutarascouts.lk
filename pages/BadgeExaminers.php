<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_district_op('examiners');
ensure_examiner_schema($conn);

if (isset($_GET['wdb_lookup_nic'])) {
    header('Content-Type: application/json; charset=utf-8');
    $nic = request_string('wdb_lookup_nic', 20, 'GET');
    $found = lookup_wdb_examiner_by_nic($conn_wdb, $nic);
    echo json_encode(['found' => $found !== null, 'data' => $found], JSON_UNESCAPED_UNICODE);
    exit();
}

$flash = flash_pull();
$error = '';
$awardCatalog = fetch_award_catalog($conn, false);
$profCatalog = fetch_proficiency_catalog($conn);
$externalFailed = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('badge-examiners', $guardError)) {
        flash_set('danger', $guardError ?? 'Security check failed.');
        header('Location: BadgeExaminers.php');
        exit();
    }

    if (isset($_POST['register_leader_id'])) {
        $leaderId = request_int('register_leader_id', 0);
        $awardIds = request_id_list('award_ids');
        $profIds = request_id_list('proficiency_ids');
        $candidate = null;
        foreach (fetch_wdb_examiner_candidates($conn_wdb) as $row) {
            if ((int) $row['leader_id'] === $leaderId) {
                $candidate = $row;
                break;
            }
        }
        if (!$candidate) {
            flash_set('danger', 'Leader not found or not eligible as a badge examiner.');
            header('Location: BadgeExaminers.php');
            exit();
        }
        $photoNote = '';
        $photoUpload = !empty($_FILES['examiner_photo']) && (int) ($_FILES['examiner_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($photoUpload) {
            $photoErr = null;
            $stored = store_examiner_photo_upload($conn_wdb, $leaderId, $_FILES['examiner_photo'], $photoErr);
            if ($stored === null) {
                flash_set('danger', $photoErr ?? 'Could not save the examiner photo.');
                header('Location: BadgeExaminers.php?from_leader=' . $leaderId);
                exit();
            }
            $candidate['photo_path'] = $stored['path'];
            $photoNote = $stored['warning']
                ? ' The photo was saved here, but the warrant registry could not be updated.'
                : ' Warrant registry photo updated.';
        }
        $result = register_badge_examiner($conn, $candidate, current_username());
        if ($result['ok']) {
            $eid = (int) ($result['id'] ?? 0);
            if ($eid > 0) {
                sync_examiner_awards($conn, $eid, $awardIds);
                sync_examiner_proficiencies($conn, $eid, $profIds);
            }
            log_scout_activity($conn, null, 'examiner.register', 'Registered badge examiner: ' . $candidate['full_name'], [
                'wdb_leader_id' => $leaderId,
                'position' => $candidate['position_name'],
                'awards' => count($awardIds),
                'proficiencies' => count($profIds),
            ]);
            flash_set('success', 'Badge examiner registered: ' . upper_text($candidate['full_name']) . $photoNote);
            header('Location: BadgeExaminers.php' . ($eid > 0 ? '?edit=' . $eid : ''));
            exit();
        }
        flash_set('danger', $result['error'] ?? 'Could not register examiner.');
        header('Location: BadgeExaminers.php?from_leader=' . $leaderId);
        exit();
    }

    if (isset($_POST['register_manual_examiner'])) {
        $awardIds = request_id_list('award_ids');
        $profIds = request_id_list('proficiency_ids');
        $photoPath = '';
        $photoErr = null;
        $photoUpload = !empty($_FILES['examiner_photo']) && (int) ($_FILES['examiner_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($photoUpload) {
            $saved = save_badge_image($_FILES['examiner_photo'], 'examiner', $photoErr);
            if ($saved) {
                $photoPath = $saved;
            } elseif ($photoErr) {
                flash_set('danger', $photoErr);
                header('Location: BadgeExaminers.php?new=1');
                exit();
            }
        }
        $result = register_manual_badge_examiner($conn, [
            'full_name' => request_string('full_name', 200),
            'position_name' => request_string('position_name', 120),
            'warrant_no' => request_string('warrant_no', 80),
            'group_name' => request_string('group_name', 200),
            'school_name' => request_string('school_name', 200),
            'address' => request_string('address', 255),
            'contact_number' => request_string('contact_number', 30),
            'email_address' => request_string('email_address', 150),
            'photo_path' => $photoPath,
        ], current_username());
        if ($result['ok']) {
            $eid = (int) ($result['id'] ?? 0);
            if ($eid > 0) {
                sync_examiner_awards($conn, $eid, $awardIds);
                sync_examiner_proficiencies($conn, $eid, $profIds);
            }
            log_scout_activity($conn, null, 'examiner.register', 'Registered badge examiner (manual): ' . request_string('full_name', 200), [
                'position' => request_string('position_name', 120),
                'awards' => count($awardIds),
                'proficiencies' => count($profIds),
            ]);
            flash_set('success', 'Badge examiner registered: ' . upper_text(request_string('full_name', 200)));
            header('Location: BadgeExaminers.php' . ($eid > 0 ? '?edit=' . $eid : ''));
            exit();
        }
        flash_set('danger', $result['error'] ?? 'Could not register examiner.');
        header('Location: BadgeExaminers.php?new=1');
        exit();
    }

    if (isset($_POST['register_external_examiner'])) {
        $profIds = request_id_list('proficiency_ids');
        $photoPath = '';
        $photoErr = null;
        $photoUpload = !empty($_FILES['examiner_photo']) && (int) ($_FILES['examiner_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($photoUpload) {
            $saved = save_badge_image($_FILES['examiner_photo'], 'examiner', $photoErr);
            if ($saved) {
                $photoPath = $saved;
            }
        }
        if ($photoErr) {
            $error = $photoErr;
            $externalFailed = true;
        } else {
            $result = register_external_badge_examiner($conn, [
                'full_name' => request_string('full_name', 200),
                'nic' => request_string('nic', 20),
                'address' => request_string('address', 255),
                'contact_number' => request_string('contact_number', 30),
                'email_address' => request_string('email_address', 150),
                'photo_path' => $photoPath,
            ], current_username());
            if ($result['ok']) {
                $eid = (int) ($result['id'] ?? 0);
                if ($eid > 0) {
                    sync_examiner_proficiencies($conn, $eid, $profIds);
                }
                log_scout_activity($conn, null, 'examiner.register', 'Registered external badge examiner: ' . request_string('full_name', 200), [
                    'type' => 'external',
                    'proficiencies' => count($profIds),
                ]);
                flash_set('success', 'External badge examiner registered: ' . upper_text(request_string('full_name', 200)));
                header('Location: BadgeExaminers.php' . ($eid > 0 ? '?edit=' . $eid : ''));
                exit();
            }
            $error = $result['error'] ?? 'Could not register external examiner.';
            $externalFailed = true;
        }
    }

    if (isset($_POST['save_examiner_signature'])) {
        $eid = request_int('examiner_id', 0);
        $result = examiner_save_signature($conn, $eid, $_FILES['examiner_signature'] ?? []);
        flash_set(!empty($result['ok']) ? 'success' : 'danger', !empty($result['ok']) ? 'Examiner signature saved. Only the Badge Secretary sees it on a request.' : ($result['error'] ?? 'Could not save the signature.'));
        header('Location: BadgeExaminers.php?edit=' . $eid);
        exit();
    }

    if (isset($_POST['toggle_examiner_id'])) {
        $eid = request_int('toggle_examiner_id', 0);
        $active = request_int('set_active', 0) === 1;
        if ($eid > 0 && set_badge_examiner_active($conn, $eid, $active)) {
            flash_set('success', $active ? 'Examiner reactivated.' : 'Examiner deactivated.');
        } else {
            flash_set('danger', 'Could not update examiner status.');
        }
        header('Location: BadgeExaminers.php');
        exit();
    }

    if (isset($_POST['save_examiner_profile'])) {
        $eid = request_int('examiner_id', 0);
        $exRow = null;
        foreach (fetch_registered_examiners($conn, false) as $row) {
            if ((int) $row['id'] === $eid) {
                $exRow = $row;
                break;
            }
        }
        if ($exRow && !examiner_is_external($exRow)) {
            flash_set('warning', 'Internal examiner personal details are synced from the Warrant registry and cannot be edited here.');
            header('Location: BadgeExaminers.php?edit=' . $eid);
            exit();
        }
        $payload = [
            'examiner_type' => request_enum('examiner_type', ['internal', 'external'], 'internal'),
            'full_name' => request_string('full_name', 200),
            'nic' => request_string('nic', 20),
            'position_name' => request_string('position_name', 120),
            'warrant_no' => request_string('warrant_no', 80),
            'group_name' => request_string('group_name', 200),
            'school_name' => request_string('school_name', 200),
            'address' => request_string('address', 255),
            'contact_number' => request_string('contact_number', 30),
            'email_address' => request_string('email_address', 150),
            'wdb_leader_id' => request_int('synced_wdb_leader_id', 0),
        ];
        $syncedPhoto = request_string('synced_photo_path', 200);
        if ($syncedPhoto !== '') {
            $payload['photo_path'] = $syncedPhoto;
        }
        $exRow = null;
        foreach (fetch_registered_examiners($conn, false) as $row) {
            if ((int) $row['id'] === $eid) {
                $exRow = $row;
                break;
            }
        }
        $leaderId = (int) ($exRow['wdb_leader_id'] ?? 0);
        $photoNote = '';
        $photoUpload = !empty($_FILES['examiner_photo']) && (int) ($_FILES['examiner_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($photoUpload) {
            $photoErr = null;
            $stored = store_examiner_photo_upload($conn_wdb, $leaderId, $_FILES['examiner_photo'], $photoErr);
            if ($stored === null) {
                flash_set('danger', $photoErr ?? 'Could not save the examiner photo.');
                header('Location: BadgeExaminers.php?edit=' . $eid);
                exit();
            }
            $payload['photo_path'] = $stored['path'];
            if ($leaderId > 0) {
                $photoNote = $stored['warning']
                    ? ' The photo was saved here, but the warrant registry could not be updated.'
                    : ' Warrant registry photo updated.';
            }
        }
        $result = update_badge_examiner_profile($conn, $eid, $payload);
        $savedMsg = 'Contact details saved.' . $photoNote;
        flash_set($result['ok'] ? 'success' : 'danger', $result['ok'] ? $savedMsg : ($result['error'] ?? 'Could not save examiner profile.'));
        header('Location: BadgeExaminers.php?edit=' . $eid);
        exit();
    }

    if (isset($_POST['save_examiner_awards'])) {
        $eid = request_int('examiner_id', 0);
        // Only administrators may take an award away from an examiner; others can only add.
        $awardIds = examiner_links_merge_locked($eid > 0 ? fetch_examiner_award_ids($conn, $eid) : [], request_id_list('award_ids'));
        $exists = false;
        if ($eid > 0) {
            $chk = $conn->prepare("SELECT id FROM badge_examiner WHERE id = ? AND examiner_type <> 'external' LIMIT 1");
            if ($chk) {
                $chk->bind_param('i', $eid);
                $chk->execute();
                $exists = (bool) $chk->get_result()->fetch_assoc();
                $chk->close();
            }
        }
        if ($exists && sync_examiner_awards($conn, $eid, $awardIds)) {
            log_scout_activity($conn, null, 'examiner.awards', 'Updated examiner award eligibility', [
                'examiner_id' => $eid,
                'count' => count($awardIds),
            ]);
            flash_set('success', 'Awards this examiner may pass were updated.');
        } else {
            flash_set('danger', 'Could not update award eligibility.');
        }
        header('Location: BadgeExaminers.php?edit=' . $eid . '#examiner-awards');
        exit();
    }

    if (isset($_POST['save_examiner_proficiencies'])) {
        $eid = request_int('examiner_id', 0);
        // Only administrators may take a badge away from an examiner; others can only add.
        $profIds = examiner_links_merge_locked($eid > 0 ? fetch_examiner_proficiency_ids($conn, $eid) : [], request_id_list('proficiency_ids'));
        $exists = false;
        if ($eid > 0) {
            $chk = $conn->prepare('SELECT id FROM badge_examiner WHERE id = ? LIMIT 1');
            if ($chk) {
                $chk->bind_param('i', $eid);
                $chk->execute();
                $exists = (bool) $chk->get_result()->fetch_assoc();
                $chk->close();
            }
        }
        if ($exists && sync_examiner_proficiencies($conn, $eid, $profIds)) {
            log_scout_activity($conn, null, 'examiner.proficiencies', 'Updated examiner proficiency eligibility', [
                'examiner_id' => $eid,
                'count' => count($profIds),
            ]);
            flash_set('success', 'Proficiency badges this examiner may assess were updated.');
        } else {
            flash_set('danger', 'Could not update proficiency eligibility.');
        }
        header('Location: BadgeExaminers.php?edit=' . $eid . '#examiner-proficiencies');
        exit();
    }

    if (!$externalFailed) {
        header('Location: BadgeExaminers.php');
        exit();
    }
}

$editId = request_int('edit', 0, 'GET');
$fromLeaderId = request_int('from_leader', 0, 'GET');
$editExaminer = null;
foreach (fetch_registered_examiners($conn, false) as $row) {
    if ((int) $row['id'] === $editId) {
        $editExaminer = $row;
        break;
    }
}
if ($editExaminer && !examiner_is_external($editExaminer)) {
    $editExaminer = sync_internal_examiner_from_wdb($conn, $conn_wdb, $editExaminer);
}
$editAwardIds = $editExaminer ? fetch_examiner_award_ids($conn, (int) $editExaminer['id']) : [];
$editProfIds = $editExaminer ? fetch_examiner_proficiency_ids($conn, (int) $editExaminer['id']) : [];

$registered = fetch_registered_examiners($conn, false);
$registeredLeaderIds = [];
foreach ($registered as $row) {
    $lid = (int) ($row['wdb_leader_id'] ?? 0);
    if ($lid > 0 && (int) ($row['is_active'] ?? 0) === 1) {
        $registeredLeaderIds[$lid] = true;
    }
}
$candidates = fetch_wdb_examiner_candidates($conn_wdb);
$available = [];
$fromLeader = null;
foreach ($candidates as $row) {
    $lid = (int) $row['leader_id'];
    if ($fromLeaderId > 0 && $lid === $fromLeaderId) {
        $fromLeader = $row;
    }
    if (!isset($registeredLeaderIds[$lid])) {
        $available[] = $row;
    }
}
if ($fromLeader && isset($registeredLeaderIds[(int) $fromLeader['leader_id']])) {
    $fromLeader = null;
}
$wdbGroups = function_exists('fetch_wdb_groups') ? fetch_wdb_groups($conn_wdb, true) : [];
$showExternal = (request_string('external', 20, 'GET') === '1' || $externalFailed) && !$editExaminer && !$fromLeader;
$showManual = false;
$externalProfIds = $externalFailed ? request_id_list('proficiency_ids') : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Badge examiners</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('user-cog', 'ks-icon', 20); ?> Badge examiners</h2>
            <p class="lede">Register Scout Leaders and District Officers (internal examiners) and outside professional people (external examiners) so every proficiency or award pass can name an examiner.</p>
        </div>
        <div class="ks-page-actions">
            <a class="btn btn-success" href="BadgeExaminers.php?external=1#register-external"><?php echo ks_icon('user-round', 'ks-icon', 16); ?> Register external examiner</a>
            <a class="btn btn-secondary" href="AssignProficiency.php"><?php echo ks_icon('badge-check', 'ks-icon', 16); ?> Assign badge</a>
        </div>
    </div>
    <?php render_flash($flash); ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>

    <?php if ($fromLeader && !$editExaminer): ?>
        <form method="post" class="ks-sheet" id="register-examiner" data-examiner-form enctype="multipart/form-data" style="margin-bottom:1rem;">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="register_leader_id" value="<?php echo (int) $fromLeader['leader_id']; ?>">
            <h3 style="margin-top:0;">Register leader as badge examiner</h3>
            <?php
            $leaderPhotoPath = trim((string) ($fromLeader['photo_path'] ?? ''));
            if ($leaderPhotoPath === '') {
                $leaderPhotoPath = fetch_wdb_leader_photo_path($conn_wdb, (int) $fromLeader['leader_id']);
            }
            $leaderPhotoUrl = wdb_leader_photo_url($leaderPhotoPath);
            ?>
            <div class="examiner-register-layout">
                <div class="examiner-register-photo">
                    <?php if ($leaderPhotoUrl !== ''): ?>
                        <img class="portrait-bust" src="<?php echo h($leaderPhotoUrl); ?>" alt="">
                        <p class="hint">Photo from the warrant registry.</p>
                    <?php else: ?>
                        <?php render_portrait_upload_field('examiner_photo', 'leaderExaminerPhoto', '', 'Passport photo', 'No warrant photo yet. Upload one and it is saved on the warrant registry as well.'); ?>
                    <?php endif; ?>
                </div>
                <div>
                    <p class="hint" style="margin-top:0;">
                        <strong><?php echo h_upper($fromLeader['full_name']); ?></strong>
                        · <?php echo h($fromLeader['position_name']); ?>
                        <?php if (!empty($fromLeader['group_name'])): ?> · <?php echo h($fromLeader['group_name']); ?><?php endif; ?>
                        <?php if (!empty($fromLeader['warrant_no'])): ?> · Warrant <?php echo h($fromLeader['warrant_no']); ?><?php endif; ?>
                    </p>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Awards eligible to pass as examiner</label>
                    <?php render_examiner_eligibility_checklist('award_ids', $awardCatalog, [], 'sca_Id', 'sca_Name', 'section_name', 'No awards in the catalogue yet.'); ?>
                    <p class="hint">Select awards this leader may examine and pass.</p>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Proficiency badges eligible to assess</label>
                    <?php render_examiner_eligibility_checklist('proficiency_ids', $profCatalog, [], 'scf_Id', 'scf_Name', 'Section', 'No proficiency badges in the catalogue yet.'); ?>
                    <p class="hint">Optional — can also be set later from examiner details.</p>
                </div>
                <div class="col-12 ks-auth-actions">
                    <button class="btn btn-success" type="submit">Register examiner</button>
                    <a class="btn btn-secondary" href="BadgeExaminers.php">Cancel</a>
                </div>
            </div>
        </form>
    <?php endif; ?>

    <?php if ($showExternal): ?>
        <form method="post" class="ks-sheet" id="register-external" data-examiner-form enctype="multipart/form-data" style="margin-bottom:1rem;">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="register_external_examiner" value="1">
            <h3 style="margin-top:0;">Register external badge examiner</h3>
            <p class="hint">For an outside professional person who is not a Scout Leader. External examiners are kept in this portal only and can examine proficiency badges.</p>
            <div class="examiner-register-layout">
                <div class="examiner-register-photo">
                    <?php render_portrait_upload_field('examiner_photo', 'externalExaminerPhoto', '', 'Photo', 'Passport-size photo (JPG, PNG, WEBP, or GIF, up to 2 MB).'); ?>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Full name *</label>
                        <input class="form-control ks-upper" name="full_name" required maxlength="200" value="<?php echo $externalFailed ? h_upper(request_string('full_name', 200, 'POST')) : ''; ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">NIC *</label>
                        <input class="form-control ks-upper" name="nic" required maxlength="20" autocomplete="off" placeholder="123456789V or 200012345678" pattern="[0-9]{9}[VvXx]|[0-9]{12}" value="<?php echo $externalFailed ? h_upper(request_string('nic', 20, 'POST')) : ''; ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Address *</label>
                        <textarea class="form-control ks-upper" name="address" rows="2" required maxlength="255"><?php echo $externalFailed ? h_upper(request_string('address', 255, 'POST')) : ''; ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Contact number *</label>
                        <input class="form-control" name="contact_number" required maxlength="30" value="<?php echo $externalFailed ? h(request_string('contact_number', 30, 'POST')) : ''; ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Email address</label>
                        <input type="email" class="form-control" name="email_address" maxlength="150" value="<?php echo $externalFailed ? h(request_string('email_address', 150, 'POST')) : ''; ?>">
                    </div>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label">Examines proficiency badges</label>
                    <?php render_examiner_eligibility_checklist('proficiency_ids', $profCatalog, $externalProfIds, 'scf_Id', 'scf_Name', 'Section', 'No proficiency badges in the catalogue yet.'); ?>
                    <p class="hint">One examiner can examine many badges, and one badge can have many examiners. Can also be changed later from the examiner details.</p>
                </div>
                <div class="col-12 ks-auth-actions">
                    <button class="btn btn-success" type="submit">Register external examiner</button>
                    <a class="btn btn-secondary" href="BadgeExaminers.php">Cancel</a>
                </div>
            </div>
        </form>
    <?php endif; ?>

    <?php if ($showManual): ?>
        <form method="post" class="ks-sheet" id="register-examiner" data-examiner-form enctype="multipart/form-data" style="margin-bottom:1rem;">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="register_manual_examiner" value="1">
            <h3 style="margin-top:0;">Register badge examiner</h3>
            <p class="hint">Use this when the leader is not in the warrant list, or to add an examiner directly.</p>
            <div class="examiner-register-layout">
                <div class="examiner-register-photo">
                    <?php render_portrait_upload_field('examiner_photo', 'examinerPhotoPreview', '', 'Passport photo', 'Passport-size photo (JPG, PNG, WEBP, or GIF, up to 2 MB).'); ?>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Full name *</label>
                        <input class="form-control ks-upper" name="full_name" required maxlength="200" value="<?php echo h_upper(request_string('full_name', 200, 'POST')); ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Position *</label>
                        <select class="form-select" name="position_name" required data-ks-select>
                            <option value="">Select position</option>
                            <?php foreach (examiner_allowed_positions() as $posName): ?>
                                <option value="<?php echo h($posName); ?>"><?php echo h($posName); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Warrant number</label>
                        <input class="form-control" name="warrant_no" maxlength="80">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Group</label>
                        <?php if ($wdbGroups): ?>
                            <select class="form-select" name="group_name" data-ks-select data-group-school-target="manual_school_name">
                                <option value="" data-school="">Select group</option>
                                <?php foreach ($wdbGroups as $g): ?>
                                    <option value="<?php echo h($g['name'] ?? ''); ?>" data-school="<?php echo h((string) ($g['school'] ?? '')); ?>"><?php echo h(wdb_group_option_label($g)); ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <input class="form-control" name="group_name" maxlength="200">
                        <?php endif; ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">School / institute</label>
                        <input class="form-control" name="school_name" id="manual_school_name" maxlength="200" readonly placeholder="Auto-filled from group">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Address</label>
                        <textarea class="form-control ks-upper" name="address" rows="2"></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Contact number</label>
                        <input class="form-control" name="contact_number" maxlength="30">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Email</label>
                        <input type="email" class="form-control" name="email_address" maxlength="150">
                    </div>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Awards eligible to pass as examiner</label>
                    <?php render_examiner_eligibility_checklist('award_ids', $awardCatalog, [], 'sca_Id', 'sca_Name', 'section_name', 'No awards in the catalogue yet.'); ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Proficiency badges eligible to assess</label>
                    <?php render_examiner_eligibility_checklist('proficiency_ids', $profCatalog, [], 'scf_Id', 'scf_Name', 'Section', 'No proficiency badges in the catalogue yet.'); ?>
                </div>
                <div class="col-12 ks-auth-actions">
                    <button class="btn btn-success" type="submit">Register examiner</button>
                    <?php if ($available): ?>
                        <a class="btn btn-secondary" href="BadgeExaminers.php">Cancel</a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    <?php endif; ?>

    <?php if ($editExaminer):
        $editLeaderId = (int) ($editExaminer['wdb_leader_id'] ?? 0);
        $editIsManual = $editLeaderId <= 0;
        $editIsExternal = examiner_is_external($editExaminer);
        $editPhotoUrl = examiner_photo_url($editExaminer, $conn_wdb);
        $editCanUpload = $editIsManual || $editPhotoUrl === '';
        $editLocalPhoto = str_starts_with((string) ($editExaminer['photo_path'] ?? ''), 'uploads/examiners/')
            ? (string) $editExaminer['photo_path']
            : '';
    ?>
        <div class="ks-sheet" style="margin-bottom:1rem;">
            <h3 style="margin-top:0;">Examiner profile · <?php echo h_upper($editExaminer['full_name']); ?></h3>
            <p class="hint">
                <?php if ($editIsExternal): ?>
                    External examiner (outside professional person)
                <?php else: ?>
                    <?php echo h($editExaminer['position_name']); ?><?php echo !empty($editExaminer['group_name']) ? ' · ' . h($editExaminer['group_name']) : ''; ?>
                <?php endif; ?>
            </p>

            <?php if (!$editIsExternal): ?>
                <div class="row g-3" style="margin-bottom:1.25rem;">
                    <div class="col-12">
                        <h4 class="examiner-subhead">Examiner details</h4>
                        <p class="hint mb-0">Synced from the Warrant registry by NIC. Personal details are read-only here; edit awards and proficiency badges below.</p>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Passport photo</label>
                        <div class="examiner-photo-box">
                            <?php if ($editPhotoUrl !== ''): ?>
                                <img class="portrait-bust" src="<?php echo h($editPhotoUrl); ?>" alt="">
                            <?php else: ?>
                                <span class="portrait-missing">No photo</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-md-9">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Examiner type</label>
                                <input class="form-control" readonly value="Internal">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label">Full name</label>
                                <input class="form-control ks-upper" readonly value="<?php echo h_upper($editExaminer['full_name'] ?? ''); ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">NIC</label>
                                <input class="form-control ks-upper" readonly value="<?php echo h_upper($editExaminer['nic'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Position name</label>
                                <input class="form-control" readonly value="<?php echo h($editExaminer['position_name'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Warrant no</label>
                                <input class="form-control" readonly value="<?php echo h($editExaminer['warrant_no'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Group name</label>
                                <input class="form-control" readonly value="<?php echo h($editExaminer['group_name'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">School / institute</label>
                                <input class="form-control" readonly value="<?php echo h($editExaminer['school_name'] ?? ''); ?>">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Address</label>
                                <textarea class="form-control ks-upper" rows="2" readonly><?php echo h_upper($editExaminer['address'] ?? ''); ?></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Contact number</label>
                                <input class="form-control" readonly value="<?php echo h($editExaminer['contact_number'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Email address</label>
                                <input class="form-control" readonly value="<?php echo h($editExaminer['email_address'] ?? ''); ?>">
                            </div>
                        </div>
                    </div>
                </div>
            <?php else: ?>
            <form method="post" data-examiner-form class="row g-3" style="margin-bottom:1.25rem;" <?php echo $editCanUpload ? 'enctype="multipart/form-data"' : ''; ?>>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="examiner_id" value="<?php echo (int) $editExaminer['id']; ?>">
                <input type="hidden" name="save_examiner_profile" value="1">
                <input type="hidden" name="synced_wdb_leader_id" id="edit_synced_leader_id" value="">
                <input type="hidden" name="synced_photo_path" id="edit_synced_photo_path" value="">
                <div class="col-12"><h4 class="examiner-subhead">Contact details</h4></div>
                <div class="col-md-3">
                    <label class="form-label">Passport photo</label>
                    <div class="examiner-photo-box" id="edit_examiner_photo_box">
                        <?php if ($editPhotoUrl !== ''): ?>
                            <img class="portrait-bust" src="<?php echo h($editPhotoUrl); ?>" alt="">
                        <?php else: ?>
                            <span class="portrait-missing">No photo</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($editPhotoUrl !== '' && !$editIsManual): ?>
                        <p class="hint">Photo from the warrant registry.</p>
                    <?php endif; ?>
                </div>
                <div class="col-md-9">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label" for="edit_examiner_type">Examiner type *</label>
                            <select class="form-select" name="examiner_type" id="edit_examiner_type" data-no-search="1">
                                <option value="internal" <?php echo !$editIsExternal ? 'selected' : ''; ?>>Internal</option>
                                <option value="external" <?php echo $editIsExternal ? 'selected' : ''; ?>>External</option>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Full name *</label>
                            <input class="form-control ks-upper" name="full_name" required maxlength="200" value="<?php echo h_upper($editExaminer['full_name'] ?? ''); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="edit_examiner_nic">NIC</label>
                            <input class="form-control ks-upper" id="edit_examiner_nic" name="nic" maxlength="20" autocomplete="off" placeholder="123456789V" pattern="[0-9]{9}[VvXx]|[0-9]{12}" value="<?php echo h_upper($editExaminer['nic'] ?? ''); ?>">
                            <?php if ($editIsExternal): ?>
                                <div class="hint mt-1" id="edit_nic_sync_status" hidden></div>
                            <?php endif; ?>
                        </div>
                        <div class="col-12" id="edit-internal-fields" <?php echo $editIsExternal ? 'hidden' : ''; ?>>
                            <?php
                            $curPos = !$editIsExternal ? trim((string) ($editExaminer['position_name'] ?? '')) : '';
                            $posList = examiner_allowed_positions();
                            if ($curPos !== '' && !in_array($curPos, $posList, true)) {
                                array_unshift($posList, $curPos);
                            }
                            $curGroup = trim((string) ($editExaminer['group_name'] ?? ''));
                            $groupHasCur = false;
                            foreach ($wdbGroups as $g) {
                                if (strcasecmp((string) ($g['name'] ?? ''), $curGroup) === 0) {
                                    $groupHasCur = true;
                                    break;
                                }
                            }
                            ?>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Position name</label>
                                    <select class="form-select" name="position_name" data-ks-select>
                                        <option value="">Select position</option>
                                        <?php foreach ($posList as $posName): ?>
                                            <option value="<?php echo h($posName); ?>" <?php echo strcasecmp($curPos, $posName) === 0 ? 'selected' : ''; ?>><?php echo h($posName); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Warrant no</label>
                                    <input class="form-control" name="warrant_no" maxlength="80" value="<?php echo h($editExaminer['warrant_no'] ?? ''); ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Group name</label>
                                    <?php if ($wdbGroups): ?>
                                        <select class="form-select" name="group_name" data-ks-select data-group-school-target="edit_school_name">
                                            <option value="" data-school="">Select group</option>
                                            <?php if ($curGroup !== '' && !$groupHasCur): ?>
                                                <option value="<?php echo h($curGroup); ?>" data-school="<?php echo h($editExaminer['school_name'] ?? ''); ?>" selected><?php echo h($curGroup); ?></option>
                                            <?php endif; ?>
                                            <?php foreach ($wdbGroups as $g): ?>
                                                <?php $gName = (string) ($g['name'] ?? ''); ?>
                                                <option value="<?php echo h($gName); ?>" data-school="<?php echo h((string) ($g['school'] ?? '')); ?>" <?php echo strcasecmp($curGroup, $gName) === 0 ? 'selected' : ''; ?>><?php echo h(wdb_group_option_label($g)); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php else: ?>
                                        <input class="form-control" name="group_name" maxlength="200" value="<?php echo h($curGroup); ?>">
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">School / institute</label>
                                    <input class="form-control" name="school_name" id="edit_school_name" maxlength="200" readonly placeholder="Auto-filled from group" value="<?php echo h($editExaminer['school_name'] ?? ''); ?>">
                                </div>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Address</label>
                            <textarea class="form-control ks-upper" name="address" rows="2"><?php echo h_upper($editExaminer['address'] ?? ''); ?></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Contact number</label>
                            <input class="form-control" name="contact_number" value="<?php echo h($editExaminer['contact_number'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email address</label>
                            <input type="email" class="form-control" name="email_address" value="<?php echo h($editExaminer['email_address'] ?? ''); ?>">
                        </div>
                        <?php if ($editCanUpload): ?>
                            <div class="col-12" id="edit_photo_upload_wrap">
                                <?php
                                $uploadHint = $editLeaderId > 0
                                    ? 'No warrant photo yet. Upload one and it is saved on the warrant registry as well.'
                                    : 'Upload a passport-size photo. Leave empty to keep the current one.';
                                render_portrait_upload_field('examiner_photo', 'examinerEditPhotoPreview', $editLocalPhoto, $editPhotoUrl === '' ? 'Passport photo' : 'Replace passport photo', $uploadHint);
                                ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-12 ks-auth-actions">
                    <button class="btn btn-success" type="submit">Save examiner details</button>
                </div>
            </form>
            <script>
            (function () {
              var sel = document.getElementById('edit_examiner_type');
              var box = document.getElementById('edit-internal-fields');
              if (!sel || !box) return;
              var wasExternal = <?php echo $editIsExternal ? 'true' : 'false'; ?>;
              var nicInput = document.getElementById('edit_examiner_nic');
              var statusEl = document.getElementById('edit_nic_sync_status');
              var form = sel.closest('form');
              var photoBox = document.getElementById('edit_examiner_photo_box');
              var photoUploadWrap = document.getElementById('edit_photo_upload_wrap');
              var syncedLeaderInput = document.getElementById('edit_synced_leader_id');
              var syncedPhotoInput = document.getElementById('edit_synced_photo_path');
              var origPhotoHtml = photoBox ? photoBox.innerHTML : '';
              var lastSyncedNic = '';

              function setStatus(msg) {
                if (!statusEl) return;
                statusEl.textContent = msg || '';
                statusEl.hidden = !msg;
              }

              function setInputField(name, val, lock) {
                var el = form ? form.querySelector('input[name="' + name + '"], textarea[name="' + name + '"]') : null;
                if (!el) return;
                if (val !== null) el.value = val;
                el.readOnly = !!lock;
              }

              function setSelectField(name, val, lock) {
                var el = form ? form.querySelector('select[name="' + name + '"]') : null;
                if (!el) return;
                var mirrorId = 'wdb_mirror_' + name;
                var displayId = 'wdb_display_' + name;
                var mirror = document.getElementById(mirrorId);
                var display = document.getElementById(displayId);
                var wrapper = (el.tomselect && el.tomselect.wrapper) ? el.tomselect.wrapper : el;
                if (val !== null && val !== '') {
                  var matched = false;
                  for (var i = 0; i < el.options.length; i++) {
                    if (el.options[i].value.toLowerCase() === val.toLowerCase()) {
                      el.value = el.options[i].value;
                      matched = true;
                      break;
                    }
                  }
                  if (!matched) {
                    var opt = document.createElement('option');
                    opt.value = val;
                    opt.textContent = val;
                    el.appendChild(opt);
                    el.value = val;
                  }
                  if (el.tomselect) {
                    if (!el.tomselect.options[el.value]) {
                      el.tomselect.addOption({ value: el.value, text: el.value });
                    }
                    el.tomselect.setValue(el.value, true);
                  }
                }
                if (lock) {
                  el.disabled = true;
                  if (el.tomselect) el.tomselect.disable();
                  wrapper.style.display = 'none';
                  if (!display) {
                    display = document.createElement('input');
                    display.type = 'text';
                    display.id = displayId;
                    display.className = 'form-control';
                    display.readOnly = true;
                    wrapper.parentNode.insertBefore(display, wrapper.nextSibling);
                  }
                  var selOpt = el.options[el.selectedIndex];
                  display.value = (selOpt && selOpt.textContent) ? selOpt.textContent.trim() : el.value;
                  if (!mirror) {
                    mirror = document.createElement('input');
                    mirror.type = 'hidden';
                    mirror.id = mirrorId;
                    mirror.name = name;
                    form.appendChild(mirror);
                  }
                  mirror.value = el.value;
                } else {
                  el.disabled = false;
                  if (el.tomselect) el.tomselect.enable();
                  wrapper.style.display = '';
                  if (display) display.remove();
                  if (mirror) mirror.remove();
                }
              }

              function unlockAll() {
                setInputField('full_name', null, false);
                setSelectField('position_name', null, false);
                setSelectField('group_name', null, false);
                setInputField('warrant_no', null, false);
                setInputField('school_name', null, true);
                setInputField('address', null, false);
                setInputField('contact_number', null, false);
                setInputField('email_address', null, false);
                if (syncedLeaderInput) syncedLeaderInput.value = '';
                if (syncedPhotoInput) syncedPhotoInput.value = '';
                if (photoBox) photoBox.innerHTML = origPhotoHtml;
                if (photoUploadWrap) photoUploadWrap.hidden = false;
              }

              function runWdbSync(force) {
                if (!wasExternal || sel.value !== 'internal' || !nicInput) return;
                var nic = (nicInput.value || '').trim().toUpperCase();
                if (!nic) {
                  lastSyncedNic = '';
                  setStatus('');
                  return;
                }
                if (!force && nic === lastSyncedNic) return;
                lastSyncedNic = nic;
                setStatus('Checking Warrant registry…');
                fetch('BadgeExaminers.php?wdb_lookup_nic=' + encodeURIComponent(nic), { credentials: 'same-origin' })
                  .then(function (r) { return r.json(); })
                  .then(function (res) {
                    if (!res || !res.found || !res.data) {
                      unlockAll();
                      setStatus('No warrant record found for this NIC. You can enter details manually.');
                      return;
                    }
                    var d = res.data;
                    setInputField('full_name', d.full_name ? d.full_name.toUpperCase() : '', !!d.full_name);
                    setSelectField('position_name', d.position_name || '', !!d.position_name);
                    setInputField('warrant_no', d.warrant_no || '', !!d.warrant_no);
                    setSelectField('group_name', d.group_name || '', !!d.group_name);
                    setInputField('school_name', d.school_name || '', !!d.school_name);
                    setInputField('address', d.address ? d.address.toUpperCase() : '', !!d.address);
                    setInputField('contact_number', d.contact_number || '', !!d.contact_number);
                    setInputField('email_address', d.email_address || '', !!d.email_address);
                    if (syncedLeaderInput) syncedLeaderInput.value = d.leader_id ? String(d.leader_id) : '';
                    if (d.photo_url) {
                      if (photoBox) {
                        var img = document.createElement('img');
                        img.className = 'portrait-bust';
                        img.src = d.photo_url;
                        img.alt = '';
                        photoBox.innerHTML = '';
                        photoBox.appendChild(img);
                      }
                      if (syncedPhotoInput) syncedPhotoInput.value = d.photo_path || '';
                      if (photoUploadWrap) photoUploadWrap.hidden = true;
                    } else {
                      if (syncedPhotoInput) syncedPhotoInput.value = '';
                      if (photoBox) photoBox.innerHTML = origPhotoHtml;
                      if (photoUploadWrap) photoUploadWrap.hidden = false;
                    }
                    setStatus('Warrant record synced. Empty fields remain editable.');
                  })
                  .catch(function () {
                    lastSyncedNic = '';
                    setStatus('Could not reach Warrant registry.');
                  });
              }

              function syncType() {
                var isInternal = sel.value === 'internal';
                box.hidden = !isInternal;
                if (!isInternal) {
                  lastSyncedNic = '';
                  unlockAll();
                  setStatus('');
                } else if (wasExternal && nicInput && (nicInput.value || '').trim() !== '') {
                  runWdbSync(false);
                }
              }

              sel.addEventListener('change', syncType);
              if (nicInput && wasExternal) {
                nicInput.addEventListener('keydown', function (e) {
                  if (sel.value !== 'internal') return;
                  if (e.key === 'Enter') {
                    e.preventDefault();
                    runWdbSync(true);
                  }
                });
                nicInput.addEventListener('blur', function () {
                  if (sel.value !== 'internal') return;
                  runWdbSync(false);
                });
              }
              syncType();
            })();
            </script>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" class="examiner-signature-form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="examiner_id" value="<?php echo (int) $editExaminer['id']; ?>">
                <input type="hidden" name="save_examiner_signature" value="1">
                <h4 class="examiner-subhead">Signature for award requests</h4>
                <p class="hint">Stored so the Badge Secretary can compare it with the signature on the scout’s paper. Scout leaders and scouts cannot see this image.</p>
                <div class="examiner-signature-row">
                    <div class="examiner-signature-preview">
                        <?php if (examiner_signature_file($conn, (int) $editExaminer['id'])): ?>
                            <img src="ExaminerSignature.php?id=<?php echo (int) $editExaminer['id']; ?>" alt="Stored signature">
                        <?php else: ?>
                            <span class="text-muted">No signature yet</span>
                        <?php endif; ?>
                    </div>
                    <div class="examiner-signature-field">
                        <label class="form-label" for="examiner_signature">Signature image</label>
                        <div class="examiner-signature-controls">
                            <input class="form-control" type="file" id="examiner_signature" name="examiner_signature" accept="image/jpeg,image/png,image/webp">
                            <button class="btn btn-primary" type="submit">Save signature</button>
                        </div>
                    </div>
                </div>
            </form>

            <?php if (!$editIsExternal): ?>
            <form method="post" id="examiner-awards" data-examiner-form class="row g-3" style="margin-bottom:1.25rem;">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="examiner_id" value="<?php echo (int) $editExaminer['id']; ?>">
                <input type="hidden" name="save_examiner_awards" value="1">
                <div class="col-12">
                    <h4 class="examiner-subhead">Awards this examiner may pass</h4>
                    <p class="hint">Search and add awards this examiner may pass. Administrators can remove an award that is no longer allowed. One examiner can pass many awards, and one award can be passed by many examiners. Inactive awards stay in the list so an old link can be removed.</p>
                    <?php render_examiner_eligibility_checklist('award_ids', $awardCatalog, $editAwardIds, 'sca_Id', 'sca_Name', 'section_name', 'No awards in the catalogue yet.'); ?>
                </div>
                <div class="col-12 ks-auth-actions">
                    <button class="btn btn-success" type="submit">Save awards</button>
                </div>
            </form>
            <?php endif; ?>

            <form method="post" id="examiner-proficiencies" data-examiner-form class="row g-3">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="examiner_id" value="<?php echo (int) $editExaminer['id']; ?>">
                <input type="hidden" name="save_examiner_proficiencies" value="1">
                <div class="col-12">
                    <h4 class="examiner-subhead"><?php echo $editIsExternal ? 'Proficiency badges this external examiner may examine' : 'Proficiency badges this examiner may assess'; ?></h4>
                    <p class="hint">Search and add badges this examiner may assess. Administrators can remove a badge that is no longer allowed. One examiner can assess many badges, and one badge can be assessed by many examiners. Inactive badges stay in the list so an old link can be removed.</p>
                    <?php render_examiner_eligibility_checklist('proficiency_ids', $profCatalog, $editProfIds, 'scf_Id', 'scf_Name', 'Section', 'No proficiency badges in the catalogue yet.'); ?>
                </div>
                <div class="col-12 ks-auth-actions">
                    <button class="btn btn-success" type="submit">Save proficiency badges</button>
                    <a class="btn btn-secondary" href="BadgeExaminers.php">Close</a>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <div class="dash-split" style="margin-bottom:1rem;">
        <section class="ks-sheet">
            <h3 style="margin-top:0;">Eligible from leaders database</h3>
            <?php if (!$candidates && !$available): ?>
                <?php $leadersDiag = wdb_leaders_last_error(); ?>
                <p class="text-muted mb-0">
                    <?php echo $leadersDiag !== ''
                        ? h($leadersDiag)
                        : 'No eligible Scout Leaders / District Officers were found in Warrant DB.'; ?>
                </p>
            <?php elseif (!$available): ?>
                <p class="text-muted mb-0">All eligible leaders are already registered.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-export-title="Eligible examiners" data-page-length="10" data-order-col="2">
                        <thead>
                        <tr>
                            <th class="no-sort no-export">Photo</th>
                            <th>Name</th>
                            <th>Position</th>
                            <th>Group</th>
                            <th>Warrant</th>
                            <th class="no-export no-sort no-print"></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($available as $row): ?>
                            <tr>
                                <td class="thumb-cell no-export">
                                    <?php
                                    $candPhoto = wdb_leader_photo_url((string) ($row['photo_path'] ?? ''));
                                    if ($candPhoto !== ''):
                                    ?>
                                        <img class="portrait-thumb-sm" src="<?php echo h($candPhoto); ?>" alt="">
                                    <?php else: ?>
                                        <span class="portrait-missing" style="width:40px;height:50px;font-size:0.65rem;">No photo</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo h_upper($row['full_name']); ?></td>
                                <td><?php echo h($row['position_name']); ?></td>
                                <td><?php echo h($row['group_name'] !== '' ? $row['group_name'] : ($row['school_name'] ?? '')); ?></td>
                                <td><?php echo h($row['warrant_no']); ?></td>
                                <td class="no-export no-print">
                                    <a class="btn btn-sm btn-success" href="BadgeExaminers.php?from_leader=<?php echo (int) $row['leader_id']; ?>#register-examiner">Register</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="ks-sheet">
            <h3 style="margin-top:0;">Registered examiners</h3>
            <p class="hint">These names appear when recording a proficiency or award pass.</p>
            <?php if (!$registered): ?>
                <p class="text-muted mb-0">No examiners registered yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-export-title="Registered examiners" data-page-length="10" data-order-col="1">
                        <thead>
                        <tr>
                            <th>Name</th>
                            <th>Position</th>
                            <th>Type</th>
                            <th>Group</th>
                            <th>Status</th>
                            <th class="no-export no-sort no-print"></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($registered as $row):
                            $active = (int) ($row['is_active'] ?? 0) === 1;
                            $rowExternal = examiner_is_external($row);
                            $aidCount = count(fetch_examiner_award_ids($conn, (int) $row['id']));
                            $pidCount = count(fetch_examiner_proficiency_ids($conn, (int) $row['id']));
                        ?>
                            <tr>
                                <td>
                                    <div class="examiner-list-name">
                                        <?php echo examiner_photo_html($row, $conn_wdb, (string) $row['full_name'], 'portrait-thumb-sm'); ?>
                                        <div>
                                            <strong><?php echo h_upper($row['full_name']); ?></strong>
                                            <?php if (!empty($row['warrant_no'])): ?>
                                                <div class="hint">Warrant <?php echo h($row['warrant_no']); ?></div>
                                            <?php endif; ?>
                                            <div class="hint"><?php echo $rowExternal ? '' : (int) $aidCount . ' awards · '; ?><?php echo (int) $pidCount; ?> proficiencies</div>
                                        </div>
                                    </div>
                                </td>
                                <td><?php echo h($row['position_name']); ?></td>
                                <td><?php echo $rowExternal ? 'External' : 'Internal'; ?></td>
                                <td><?php echo h($row['group_name'] ?? ''); ?></td>
                                <td><?php echo $active ? 'Active' : 'Inactive'; ?></td>
                                <td class="no-export no-print text-nowrap">
                                    <a class="btn btn-sm btn-secondary" href="BadgeExaminers.php?edit=<?php echo (int) $row['id']; ?>">Details</a>
                                    <form method="post" class="d-inline" data-examiner-form>
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="toggle_examiner_id" value="<?php echo (int) $row['id']; ?>">
                                        <input type="hidden" name="set_active" value="<?php echo $active ? '0' : '1'; ?>">
                                        <button class="btn btn-sm <?php echo $active ? 'btn-outline-danger' : 'btn-success'; ?>" type="submit">
                                            <?php echo $active ? 'Deactivate' : 'Activate'; ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>

</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
<script>
(function () {
  document.querySelectorAll('select[data-group-school-target]').forEach(function (sel) {
    var target = document.getElementById(sel.getAttribute('data-group-school-target'));
    if (!target) return;
    function syncSchool() {
      var opt = sel.options[sel.selectedIndex];
      target.value = opt ? (opt.getAttribute('data-school') || '') : '';
    }
    sel.addEventListener('change', syncSchool);
    if (sel.value && !target.value) syncSchool();
  });
})();
</script>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
