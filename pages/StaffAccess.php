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
        if ($level === '') {
            $error = 'Choose an access level.';
        } elseif ($level === ACCESS_LEADER && !$validGroup) {
            $error = 'Choose the scout group this leader may see.';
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
                    $stmt->close();
                    log_scout_activity($conn, null, 'access.set', 'Access for ' . $users[$uid]['username'] . ' set to ' . $level, [
                        'group_id' => $gidVal,
                        'section' => $secVal,
                    ]);
                    flash_set('success', 'Access saved for ' . $users[$uid]['full_name'] . '. It applies from their next sign-in (or within a few minutes).');
                    header('Location: StaffAccess.php');
                    exit();
                }
                $stmt->close();
            }
            $error = 'Could not save the access setting.';
        }
    }
}

$editId = request_int('user', 0, 'GET');
if ($editId <= 0) {
    $editId = request_int('user_id', 0);
}
$editUser = $users[$editId] ?? null;
$editOverride = $editUser ? access_fetch_override($conn, $editId) : null;

$rows = [];
foreach ($users as $uid => $u) {
    $detected = access_lookup_leader($conn_wdb, (string) $u['email']);
    $effective = resolve_staff_access($conn, $conn_wdb, $uid, (string) $u['role'], (string) $u['email']);
    $rows[] = ['user' => $u, 'detected' => $detected, 'effective' => $effective, 'override' => access_fetch_override($conn, $uid)];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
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
            <h2>Staff access</h2>
        </div>
    </div>
    <div class="ks-sheet ks-role-guide">
        <ul class="ks-role-list">
            <li>
                <strong>Administrator and district official</strong>
                <ul>
                    <li>Sees all scouts and the full dashboard.</li>
                    <li>Can register and edit scouts, issue PINs, and manage catalogues, examiners and events (administrator or operator account).</li>
                    <li>Only an administrator can remove a badge or award from an examiner.</li>
                </ul>
            </li>
            <li>
                <strong>Badge Secretary</strong>
                <ul>
                    <li>Sees every scout's progress, proficiency badges and awards.</li>
                    <li>Can assign, edit and remove awards and proficiency badges for any scout. Each change is logged.</li>
                    <li>No other editing.</li>
                </ul>
            </li>
            <li>
                <strong>Scout leader</strong>
                <ul>
                    <li>Sees the dashboard and scout records of their own scout group and section only.</li>
                    <li>Can mark event attendance for those scouts.</li>
                    <li>Cannot edit scouts, awards or proficiency badges.</li>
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

    <?php if ($editUser): ?>
        <form method="post" class="ks-sheet">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="user_id" value="<?php echo (int) $editId; ?>">
            <h3 style="margin-top:0;"><?php echo h_upper($editUser['full_name']); ?> <small class="text-muted"><?php echo h($editUser['email']); ?></small></h3>
            <?php if (role_is_admin((string) $editUser['role'])): ?>
                <p class="hint">This account is a WDB administrator, so it always has district-level access. An override has no effect.</p>
            <?php endif; ?>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Access level</label>
                    <select class="form-select" name="access_level" id="access_level" required>
                        <option value="">Choose an access level…</option>
                        <?php foreach ($levels as $k => $label): ?>
                            <option value="<?php echo h($k); ?>" <?php echo ($editOverride['access_level'] ?? '') === $k ? 'selected' : ''; ?>><?php echo h($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Note</label>
                    <input class="form-control" name="note" maxlength="200" value="<?php echo h($editOverride['note'] ?? ''); ?>" placeholder="Why this override">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Scout group (leaders only)</label>
                    <select class="form-select" name="wdb_group_id">
                        <option value="0">— choose a group —</option>
                        <?php foreach ($groups as $g): ?>
                            <option value="<?php echo (int) $g['id']; ?>" <?php echo (int) ($editOverride['wdb_group_id'] ?? 0) === (int) $g['id'] ? 'selected' : ''; ?>><?php echo h(wdb_group_option_label($g)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Section (leaders only)</label>
                    <select class="form-select" name="section_name">
                        <?php foreach ($sectionChoices as $k => $label): ?>
                            <option value="<?php echo h($k); ?>" <?php echo ($editOverride['section_name'] ?? '') === $k ? 'selected' : ''; ?>><?php echo h($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="hint">Leave on "Detect" to use the section on the leader's warrant record. With no section at all, a leader sees every section of the group.</p>
                </div>
                <div class="col-12 form-security"><?php echo turnstile_widget('staff-access'); ?></div>
                <div class="col-12 ks-auth-actions">
                    <button class="btn btn-primary" type="submit" name="do" value="save">Save override</button>
                    <?php if ($editOverride): ?><button class="btn btn-outline-danger" type="submit" name="do" value="clear">Remove override</button><?php endif; ?>
                    <a class="btn btn-secondary" href="StaffAccess.php">Close</a>
                </div>
            </div>
        </form>
    <?php endif; ?>

    <div class="table-responsive ks-sheet p-0">
        <table class="table table-striped mb-0">
            <thead>
            <tr>
                <th>Staff</th>
                <th>WDB role</th>
                <th>From warrant record</th>
                <th>Override</th>
                <th>Effective access</th>
                <th>Group · section</th>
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
                    <td><?php echo h($u['role']); ?></td>
                    <td>
                        <?php echo h(access_level_label($r['detected']['level'])); ?>
                        <?php if ($r['detected']['posts']): ?><br><small class="text-muted"><?php echo h(implode(', ', $r['detected']['posts'])); ?></small><?php endif; ?>
                    </td>
                    <td><?php echo $r['override'] ? h(access_level_label((string) $r['override']['access_level'])) : '—'; ?></td>
                    <td><strong><?php echo h(access_level_label($eff['level'])); ?></strong></td>
                    <td>
                        <?php if ($eff['level'] === ACCESS_LEADER): ?>
                            <?php echo h($eff['group_names'] ? implode(', ', $eff['group_names']) : ($eff['group_ids'] ? 'Group #' . implode(', #', $eff['group_ids']) : 'No group')); ?>
                            <?php echo $eff['section_name'] !== '' ? ' · ' . h($eff['section_name']) : ' · all sections'; ?>
                        <?php else: ?>—<?php endif; ?>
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
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
