<?php
require_once __DIR__ . '/../includes/bootstrap.php';

// Administrators decide what each staff account may see.
require_admin($conn);
ensure_access_schema($conn);

$flash = flash_pull();
$error = '';
$levels = access_level_labels();
$groups = fetch_wdb_groups($conn_wdb, false);
$sectionChoices = ['' => 'Detect from warrant record', 'Supipi' => 'Supipi', 'Singithi' => 'Singithi', 'Cub' => 'Cub', 'Scout' => 'Scout (Junior and Senior)', 'Rover' => 'Rover'];
$opsDefs = district_ops_definitions();

$users = [];
$res = @$conn_wdb->query('SELECT id, full_name, email, username, role, is_active FROM users ORDER BY is_active DESC, full_name');
while ($res && ($row = $res->fetch_assoc())) {
    $users[(int) $row['id']] = $row;
}
if ($res) {
    $res->free();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    $uid = request_int('user_id', 0);
    if (!form_guard('staff-access', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif (!isset($users[$uid])) {
        $error = 'Choose a staff account.';
    } elseif (request_enum('do', ['save', 'clear'], '') === 'clear') {
        $del = $conn->prepare('DELETE FROM portal_staff_access WHERE wdb_user_id = ?');
        $del->bind_param('i', $uid);
        $del->execute();
        $del->close();
        district_ops_clear($conn, $uid);
        badge_secretary_close_user($conn, $uid);
        log_scout_activity($conn, null, 'access.clear', 'Cleared access override for ' . $users[$uid]['username']);
        flash_set('success', 'Override removed. ' . $users[$uid]['full_name'] . ' now follows the warrant record.');
        header('Location: StaffAccess.php');
        exit();
    } else {
        $level = request_enum('access_level', array_keys($levels), '');
        $gid = request_int('wdb_group_id', 0);
        $section = request_enum('section_name', array_keys($sectionChoices), '');
        $note = request_string('note', 200);
        $validGroup = false;
        foreach ($groups as $g) {
            if ((int) $g['id'] === $gid) {
                $validGroup = true;
                break;
            }
        }
        $opsPayload = [];
        foreach (district_ops_keys() as $opKey) {
            $opsPayload[$opKey] = isset($_POST['ops'][$opKey]);
        }
        $bsName = request_string('bs_full_name', 150);
        $bsPhone = request_string('bs_contact', 40);
        $bsEmail = request_string('bs_email', 150);
        $bsFrom = request_string('bs_valid_from', 10);
        $bsUntil = request_string('bs_valid_until', 10);
        $bsNote = request_string('bs_note', 255);
        $bsDatesOk = preg_match('/^\d{4}-\d{2}-\d{2}$/', $bsFrom) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $bsUntil) && $bsUntil >= $bsFrom;
        if ($level === '') {
            $error = 'Choose an access level.';
        } elseif ($level === ACCESS_BADGE_SECRETARY && ($bsName === '' || !$bsDatesOk)) {
            $error = 'Enter the Badge Secretary name and a validity period. The end date must be on or after the start date.';
        } elseif ($level === ACCESS_LEADER && !$validGroup) {
            $error = 'Choose the scout group this leader may see.';
        } elseif ($level === ACCESS_DISTRICT && !array_filter($opsPayload)) {
            $error = 'Select at least one allowed operation for a District Official.';
        } else {
            $gidVal = ($level === ACCESS_LEADER && $validGroup) ? $gid : null;
            $secVal = $level === ACCESS_LEADER && $section !== '' ? $section : null;
            $by = current_username();
            $stmt = $conn->prepare('INSERT INTO portal_staff_access (wdb_user_id, access_level, wdb_group_id, section_name, note, updated_by)
                VALUES (?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE access_level=VALUES(access_level), wdb_group_id=VALUES(wdb_group_id),
                    section_name=VALUES(section_name), note=VALUES(note), updated_by=VALUES(updated_by)');
            if ($stmt) {
                $stmt->bind_param('isisss', $uid, $level, $gidVal, $secVal, $note, $by);
                if ($stmt->execute()) {
                    if ($level === ACCESS_DISTRICT) {
                        district_ops_save($conn, $uid, $opsPayload, $by);
                    } else {
                        district_ops_clear($conn, $uid);
                    }
                    log_scout_activity($conn, null, 'access.set', 'Access for ' . $users[$uid]['username'] . ' set to ' . $level, [
                        'group_id' => $gidVal,
                        'section' => $secVal,
                        'ops' => $level === ACCESS_DISTRICT ? array_keys(array_filter($opsPayload)) : [],
                    ]);
                    if ($level === ACCESS_BADGE_SECRETARY) {
                        $appointed = badge_secretary_appoint($conn, $uid, [
                            'full_name' => $bsName,
                            'contact_number' => $bsPhone,
                            'email' => $bsEmail !== '' ? $bsEmail : (string) $users[$uid]['email'],
                            'valid_from' => $bsFrom,
                            'valid_until' => $bsUntil,
                            'note' => $bsNote,
                        ]);
                        if (empty($appointed['ok'])) {
                            $error = $appointed['error'] ?? 'Access was saved, but the Badge Secretary profile was not.';
                        } else {
                            $sigFile = $_FILES['bs_signature'] ?? [];
                            if ((int) ($sigFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                                $signed = badge_secretary_current($conn);
                                if ($signed && (int) $signed['wdb_user_id'] === $uid) {
                                    $savedSig = badge_secretary_save_signature($conn, (int) $signed['id'], $sigFile);
                                    if (empty($savedSig['ok'])) {
                                        $error = $savedSig['error'] ?? 'Access was saved, but the signature was not.';
                                    }
                                }
                            }
                        }
                    } else {
                        badge_secretary_close_user($conn, $uid);
                    }
                    if ($error === '') {
                        flash_set('success', 'Access saved for ' . $users[$uid]['full_name'] . '. It applies from their next sign-in (or within a few minutes).');
                        header('Location: StaffAccess.php');
                        exit();
                    }
                    $stmt->close();
                } else {
                    $stmt->close();
                    $error = 'Could not save the access setting.';
                }
            } else {
                $error = 'Could not save the access setting.';
            }
        }
    }
}

$editId = request_int('user', 0, 'GET');
if ($editId <= 0) {
    $editId = request_int('user_id', 0);
}
$editUser = $users[$editId] ?? null;
$editOverride = $editUser ? access_fetch_override($conn, $editId) : null;
$editOps = $editUser ? district_ops_fetch($conn, $editId) : district_ops_blank();
// Overlay finance facility capabilities so Bank-officer grants still show here.
if ($editUser && function_exists('finance_capability')) {
    $editCaps = finance_capability($conn, $editId);
    if (!empty($editCaps['procurement'])) {
        // Legacy combined capability → show all four until re-saved with split ticks.
        if (empty($editOps['finance_suppliers']) && empty($editOps['finance_po'])
            && empty($editOps['finance_grn']) && empty($editOps['finance_stock'])) {
            $editOps['finance_suppliers'] = true;
            $editOps['finance_po'] = true;
            $editOps['finance_grn'] = true;
            $editOps['finance_stock'] = true;
        }
    }
    if (!empty($editCaps['shop_cashier'])) {
        $editOps['finance_shop_cashier'] = true;
    }
    if (!empty($editCaps['shop_supervisor'])) {
        $editOps['finance_shop_supervisor'] = true;
        $editOps['finance_shop_cashier'] = true;
    }
    if (
        !empty($editCaps['collector'])
        || !empty($editCaps['authorizer'])
        || !empty($editCaps['dc_approver'])
        || !empty($editCaps['reconciler'])
        || !empty($editCaps['procurement'])
        || !empty($editCaps['shop_cashier'])
        || !empty($editCaps['shop_supervisor'])
    ) {
        $editOps['finance_view'] = true;
    }
    if (!empty($editCaps['collector'])) {
        $editOps['finance_collect'] = true;
    }
    if (!empty($editCaps['authorizer'])) {
        $editOps['finance_authorize'] = true;
    }
    if (!empty($editCaps['dc_approver'])) {
        $editOps['finance_dc'] = true;
    }
    if (!empty($editCaps['reconciler'])) {
        $editOps['finance_reconcile'] = true;
    }
}
$editLevelPrefill = (string) ($editOverride['access_level'] ?? '');
if ($editLevelPrefill === '' && $editUser) {
    $effPreview = resolve_staff_access($conn, $conn_wdb, $editId, (string) $editUser['role'], (string) $editUser['email']);
    if (($effPreview['level'] ?? '') === ACCESS_DISTRICT && !role_is_admin((string) $editUser['role'])) {
        $editLevelPrefill = ACCESS_DISTRICT;
    }
}

$rows = [];
foreach ($users as $uid => $u) {
    $detected = access_lookup_leader($conn_wdb, (string) $u['email']);
    $effective = resolve_staff_access($conn, $conn_wdb, $uid, (string) $u['role'], (string) $u['email']);
    $opsRow = district_ops_fetch($conn, $uid);
    if (function_exists('finance_capability')) {
        $capsRow = finance_capability($conn, $uid);
        if (!empty($capsRow['procurement'])
            && empty($opsRow['finance_suppliers']) && empty($opsRow['finance_po'])
            && empty($opsRow['finance_grn']) && empty($opsRow['finance_stock'])) {
            $opsRow['finance_suppliers'] = true;
            $opsRow['finance_po'] = true;
            $opsRow['finance_grn'] = true;
            $opsRow['finance_stock'] = true;
        }
        if (!empty($capsRow['shop_cashier'])) {
            $opsRow['finance_shop_cashier'] = true;
        }
        if (!empty($capsRow['shop_supervisor'])) {
            $opsRow['finance_shop_supervisor'] = true;
            $opsRow['finance_shop_cashier'] = true;
        }
    }
    $rows[] = [
        'user' => $u,
        'detected' => $detected,
        'effective' => $effective,
        'override' => access_fetch_override($conn, $uid),
        'ops' => $opsRow,
    ];
}

$opsByGroup = [];
foreach ($opsDefs as $key => $meta) {
    $opsByGroup[$meta['group']][$key] = $meta['label'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff access</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('shield', 'ks-icon', 20); ?> Staff access</h2>
            <p class="lede">Administrators keep full access. District Officials only receive the module and facility operations you assign here.</p>
        </div>
    </div>
    <div class="ks-sheet ks-role-guide">
        <ul class="ks-role-list">
            <li>
                <strong>Administrator (WDB admin role)</strong>
                <ul>
                    <li>Full portal access to all data operations.</li>
                    <li>Only administrators can open Staff access and System integrity.</li>
                    <li>Overrides cannot reduce an administrator.</li>
                </ul>
            </li>
            <li>
                <strong>District Official</strong>
                <ul>
                    <li>Sees all scout groups when a module is assigned, but only the operations you tick below.</li>
                    <li>Facility ops (Suppliers, POs, GRN, Stock, Scout Shop) are granted separately here.</li>
                    <li>With no operations assigned, they cannot use district modules.</li>
                </ul>
            </li>
            <li>
                <strong>Badge Secretary</strong>
                <ul>
                    <li>Sees every scout's progress, proficiency badges and awards.</li>
                    <li>Can assign, edit and remove awards and proficiency badges for any scout.</li>
                    <li>Reviews award requests from scout leaders and scouts, and approves them onto the scout record.</li>
                    <li>The appointment has a start and end date. After the end date that sign-in is closed until an administrator extends it.</li>
                    <li>The stored signature is printed on each badge chit a scout pastes in the log book.</li>
                </ul>
            </li>
            <li>
                <strong>Scout leader</strong>
                <ul>
                    <li>Sees the dashboard and scout records of their own scout group and section only.</li>
                    <li>Can mark event attendance for those scouts.</li>
                    <li>Can submit a bulk progress or proficiency request for scouts in their own group. They cannot record the pass themselves.</li>
                </ul>
            </li>
            <li>
                <strong>No scout access</strong>
                <ul>
                    <li>Signed in, but not linked to a leader or district post. Sees no scout data.</li>
                </ul>
            </li>
        </ul>
    </div>
    <?php render_flash($flash); ?>
    <?php if ($error !== ''): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>
    <?php $secretaryNow = badge_secretary_current($conn); if ($secretaryNow):
        $bsStatus = badge_secretary_period_status($secretaryNow);
        $bsStatusLabel = $bsStatus === 'open' ? 'Active' : ($bsStatus === 'pending' ? 'Not started' : 'Ended');
        ?>
        <div class="ks-sheet mb-3">
            <strong>Current Badge Secretary</strong>
            <p class="mb-0"><?php echo h($secretaryNow['full_name']); ?> · <?php echo h(badge_secretary_period_label($secretaryNow)); ?> · <?php echo h($bsStatusLabel); ?><?php if ($secretaryNow['contact_number'] !== ''): ?> · <?php echo h($secretaryNow['contact_number']); ?><?php endif; ?><?php if ($secretaryNow['email'] !== ''): ?> · <?php echo h($secretaryNow['email']); ?><?php endif; ?></p>
            <?php if ($bsStatus !== 'open'): ?>
                <p class="hint mb-0 mt-1">This sign-in is closed. Open Set access for this person and save a new end date to extend the appointment.</p>
            <?php endif; ?>
            <p class="hint mb-0 mt-1"><?php echo badge_secretary_signature_file($conn, (int) $secretaryNow['id']) ? 'Signature is stored for badge chits.' : 'No signature is stored yet. Open Set access for this person and upload one.'; ?></p>
        </div>
    <?php endif; ?>

    <?php if ($editUser): ?>
        <form method="post" enctype="multipart/form-data" class="ks-sheet" id="staff-access-form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="user_id" value="<?php echo (int) $editId; ?>">
            <h3 style="margin-top:0;"><?php echo h_upper($editUser['full_name']); ?> <small class="text-muted"><?php echo h($editUser['email']); ?></small></h3>
            <?php if (role_is_admin((string) $editUser['role'])): ?>
                <p class="hint">This account is a WDB administrator, so it always has full access. An override has no effect.</p>
            <?php endif; ?>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Access level</label>
                    <select class="form-select" name="access_level" id="access_level" required>
                        <option value="">Choose an access level…</option>
                        <?php foreach ($levels as $k => $label): ?>
                            <option value="<?php echo h($k); ?>" <?php echo $editLevelPrefill === $k ? 'selected' : ''; ?>><?php echo h($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Note</label>
                    <input class="form-control" name="note" maxlength="200" value="<?php echo h($editOverride['note'] ?? ''); ?>" placeholder="Why this override">
                </div>
                <?php
                $bsCurrent = badge_secretary_current($conn);
                $bsForUser = ($bsCurrent && (int) $bsCurrent['wdb_user_id'] === (int) $editId) ? $bsCurrent : null;
                ?>
                <div class="col-12" data-secretary-only>
                    <h3 class="ops-panel-title">Badge Secretary profile</h3>
                    <p class="hint">Choose the person and the dates they may sign in as Badge Secretary. Saving a new secretary closes the previous appointment. To extend someone, keep the same person and set a later end date.</p>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label" for="bs_full_name">Name</label>
                            <input class="form-control" id="bs_full_name" name="bs_full_name" maxlength="150" value="<?php echo h($bsForUser['full_name'] ?? $editUser['full_name']); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="bs_contact">Contact number</label>
                            <input class="form-control" id="bs_contact" name="bs_contact" maxlength="40" value="<?php echo h($bsForUser['contact_number'] ?? ''); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="bs_email">Email</label>
                            <input class="form-control" id="bs_email" name="bs_email" maxlength="150" value="<?php echo h($bsForUser['email'] ?? $editUser['email']); ?>">
                        </div>
                        <?php
                        $bsFromValue = trim((string) ($bsForUser['valid_from'] ?? ''));
                        $bsUntilValue = trim((string) ($bsForUser['valid_until'] ?? ''));
                        if ($bsFromValue === '' || $bsUntilValue === '') {
                            $bsYearValue = (int) ($bsForUser['appointment_year'] ?? date('Y'));
                            if ($bsYearValue < 2000) {
                                $bsYearValue = (int) date('Y');
                            }
                            $bsFromValue = $bsFromValue !== '' ? $bsFromValue : sprintf('%04d-01-01', $bsYearValue);
                            $bsUntilValue = $bsUntilValue !== '' ? $bsUntilValue : sprintf('%04d-12-31', $bsYearValue);
                        }
                        ?>
                        <div class="col-md-3">
                            <label class="form-label" for="bs_valid_from">Valid from</label>
                            <input class="form-control" type="date" id="bs_valid_from" name="bs_valid_from" value="<?php echo h($bsFromValue); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="bs_valid_until">Valid until</label>
                            <input class="form-control" type="date" id="bs_valid_until" name="bs_valid_until" value="<?php echo h($bsUntilValue); ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="bs_note">Appointment note</label>
                            <input class="form-control" id="bs_note" name="bs_note" maxlength="255" value="<?php echo h($bsForUser['note'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="bs_signature">Signature</label>
                            <?php
                            $bsSig = $bsForUser ? badge_secretary_signature_file($conn, (int) $bsForUser['id']) : null;
                            $bsSigUri = $bsSig ? badge_chit_data_uri($bsSig) : '';
                            if ($bsSigUri !== ''): ?>
                                <img src="<?php echo h($bsSigUri); ?>" alt="Stored Badge Secretary signature" style="display:block;max-height:72px;max-width:220px;margin-bottom:0.4rem;background:#fff;border:1px solid var(--line);border-radius:8px;padding:4px;">
                            <?php endif; ?>
                            <input class="form-control" type="file" id="bs_signature" name="bs_signature" accept="image/jpeg,image/png,image/webp">
                            <p class="hint mb-0">JPG, PNG, or WEBP, up to 2 MB. Leave this empty to keep the signature already stored. It is printed on badge chits.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-6" data-leader-only>
                    <label class="form-label">Scout group (leaders only)</label>
                    <select class="form-select" name="wdb_group_id">
                        <option value="0">— choose a group —</option>
                        <?php foreach ($groups as $g): ?>
                            <option value="<?php echo (int) $g['id']; ?>" <?php echo (int) ($editOverride['wdb_group_id'] ?? 0) === (int) $g['id'] ? 'selected' : ''; ?>><?php echo h(wdb_group_option_label($g)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6" data-leader-only>
                    <label class="form-label">Section (leaders only)</label>
                    <select class="form-select" name="section_name">
                        <?php foreach ($sectionChoices as $k => $label): ?>
                            <option value="<?php echo h($k); ?>" <?php echo ($editOverride['section_name'] ?? '') === $k ? 'selected' : ''; ?>><?php echo h($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="hint">Leave on "Detect" to use the section on the leader's warrant record.</p>
                </div>

                <div class="col-12">
                    <div class="ops-panel<?php echo $editLevelPrefill === ACCESS_DISTRICT ? ' is-open' : ''; ?>" id="district-ops-panel">
                        <h3 class="ops-panel-title">Allowed operations</h3>
                        <p class="hint ops-panel-lede">Tick every module and facility this District Official may use. Administrators always have all operations.</p>
                        <?php foreach ($opsByGroup as $group => $items): ?>
                            <div class="ops-group">
                                <h4><?php echo h($group); ?></h4>
                                <div class="ops-grid">
                                    <?php foreach ($items as $opKey => $opLabel): ?>
                                        <label>
                                            <input type="checkbox" name="ops[<?php echo h($opKey); ?>]" value="1" <?php echo !empty($editOps[$opKey]) ? 'checked' : ''; ?>>
                                            <span><?php echo h($opLabel); ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="col-12 form-security"><?php echo turnstile_widget('staff-access'); ?></div>
                <div class="col-12 ks-auth-actions">
                    <button class="btn btn-primary" type="submit" name="do" value="save">Save access</button>
                    <?php if ($editOverride): ?><button class="btn btn-outline-danger" type="submit" name="do" value="clear">Remove override</button><?php endif; ?>
                    <a class="btn btn-secondary" href="StaffAccess.php">Close</a>
                </div>
            </div>
        </form>
    <?php endif; ?>

    <div class="table-responsive ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0">
            <thead>
            <tr>
                <th>Staff</th>
                <th>WDB role</th>
                <th>From warrant record</th>
                <th>Override</th>
                <th>Effective access</th>
                <th>Assigned ops</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): $u = $r['user']; $eff = $r['effective']; ?>
                <tr>
                    <td>
                        <strong><?php echo h_upper($u['full_name']); ?></strong><br>
                        <small class="text-muted"><?php echo h($u['email']); ?><?php echo (int) $u['is_active'] === 1 ? '' : ' · inactive'; ?></small>
                    </td>
                    <td><?php echo h($u['role']); ?><?php echo role_is_admin((string) $u['role']) ? ' · Admin' : ''; ?></td>
                    <td>
                        <?php echo h(access_level_label($r['detected']['level'])); ?>
                        <?php if ($r['detected']['posts']): ?><br><small class="text-muted"><?php echo h(implode(', ', $r['detected']['posts'])); ?></small><?php endif; ?>
                    </td>
                    <td><?php echo $r['override'] ? h(access_level_label((string) $r['override']['access_level'])) : '—'; ?></td>
                    <td><strong><?php echo role_is_admin((string) $u['role']) ? 'Administrator (full access)' : h(access_level_label($eff['level'])); ?></strong></td>
                    <td>
                        <?php
                        if (role_is_admin((string) $u['role'])) {
                            echo 'All';
                        } elseif (($eff['level'] ?? '') === ACCESS_DISTRICT) {
                            $labels = [];
                            foreach ($r['ops'] as $opKey => $on) {
                                if ($on && isset($opsDefs[$opKey])) {
                                    $labels[] = $opsDefs[$opKey]['label'];
                                }
                            }
                            echo $labels ? h(implode('; ', $labels)) : '<span class="text-muted">None assigned</span>';
                        } else {
                            echo '—';
                        }
                        ?>
                    </td>
                    <td class="text-nowrap"><a class="btn btn-sm btn-secondary" href="StaffAccess.php?user=<?php echo (int) $u['id']; ?>">Set access</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<script>
(function () {
  var level = document.getElementById('access_level');
  var opsPanel = document.getElementById('district-ops-panel');
  var leaderBlocks = document.querySelectorAll('[data-leader-only]');
  var secretaryBlocks = document.querySelectorAll('[data-secretary-only]');
  function sync() {
    if (!level) return;
    var v = level.value;
    if (opsPanel) opsPanel.classList.toggle('is-open', v === 'district');
    leaderBlocks.forEach(function (el) { el.style.display = v === 'leader' ? '' : 'none'; });
    secretaryBlocks.forEach(function (el) { el.style.display = v === 'badge_secretary' ? '' : 'none'; });
  }
  if (level) {
    level.addEventListener('change', sync);
    sync();
  }
})();
</script>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
