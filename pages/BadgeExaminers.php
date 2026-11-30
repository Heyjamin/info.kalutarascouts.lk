<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_writer($conn);
ensure_examiner_schema($conn);

$flash = flash_pull();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('badge-examiners', $guardError)) {
        flash_set('danger', $guardError ?? 'Security check failed.');
    } elseif (isset($_POST['register_leader_id'])) {
        $leaderId = request_int('register_leader_id', 0);
        $candidate = null;
        foreach (fetch_wdb_examiner_candidates($conn_wdb) as $row) {
            if ((int) $row['leader_id'] === $leaderId) {
                $candidate = $row;
                break;
            }
        }
        if (!$candidate) {
            flash_set('danger', 'Leader not found or not eligible as a badge examiner.');
        } else {
            $result = register_badge_examiner($conn, $candidate, current_username());
            if ($result['ok']) {
                log_scout_activity($conn, null, 'examiner.register', 'Registered badge examiner: ' . $candidate['full_name'], [
                    'wdb_leader_id' => $leaderId,
                    'position' => $candidate['position_name'],
                ]);
                flash_set('success', 'Badge examiner registered: ' . $candidate['full_name']);
            } else {
                flash_set('danger', $result['error'] ?? 'Could not register examiner.');
            }
        }
    } elseif (isset($_POST['register_manual_examiner'])) {
        $result = register_manual_badge_examiner($conn, [
            'full_name' => request_string('full_name', 200),
            'position_name' => request_string('position_name', 120),
            'warrant_no' => request_string('warrant_no', 80),
            'group_name' => request_string('group_name', 200),
            'school_name' => request_string('school_name', 200),
            'address' => request_string('address', 255),
            'contact_number' => request_string('contact_number', 30),
            'email_address' => request_string('email_address', 150),
        ], current_username());
        if ($result['ok']) {
            log_scout_activity($conn, null, 'examiner.register', 'Registered badge examiner (manual): ' . request_string('full_name', 200), [
                'position' => request_string('position_name', 120),
            ]);
            flash_set('success', 'Badge examiner registered: ' . request_string('full_name', 200));
        } else {
            flash_set('danger', $result['error'] ?? 'Could not register examiner.');
        }
    } elseif (isset($_POST['toggle_examiner_id'])) {
        $eid = request_int('toggle_examiner_id', 0);
        $active = request_int('set_active', 0) === 1;
        if ($eid > 0 && set_badge_examiner_active($conn, $eid, $active)) {
            flash_set('success', $active ? 'Examiner reactivated.' : 'Examiner deactivated.');
        } else {
            flash_set('danger', 'Could not update examiner status.');
        }
    } elseif (isset($_POST['save_examiner_profile'])) {
        $eid = request_int('examiner_id', 0);
        $result = update_badge_examiner_profile($conn, $eid, [
            'address' => request_string('address', 255),
            'contact_number' => request_string('contact_number', 30),
            'email_address' => request_string('email_address', 150),
        ]);
        $profIds = [];
        if (!empty($_POST['proficiency_ids']) && is_array($_POST['proficiency_ids'])) {
            foreach ($_POST['proficiency_ids'] as $pid) {
                $profIds[] = (int) $pid;
            }
        }
        if ($result['ok']) {
            sync_examiner_proficiencies($conn, $eid, $profIds);
            flash_set('success', 'Examiner contact details and proficiency badges saved.');
            header('Location: BadgeExaminers.php?edit=' . $eid);
            exit();
        }
        flash_set('danger', $result['error'] ?? 'Could not save examiner profile.');
        header('Location: BadgeExaminers.php?edit=' . $eid);
        exit();
    }
    header('Location: BadgeExaminers.php');
    exit();
}

$editId = request_int('edit', 0, 'GET');
$editExaminer = null;
foreach (fetch_registered_examiners($conn, false) as $row) {
    if ((int) $row['id'] === $editId) {
        $editExaminer = $row;
        break;
    }
}
$editProfIds = $editExaminer ? fetch_examiner_proficiency_ids($conn, (int) $editExaminer['id']) : [];
$profCatalog = fetch_proficiency_catalog($conn);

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
foreach ($candidates as $row) {
    if (!isset($registeredLeaderIds[(int) $row['leader_id']])) {
        $available[] = $row;
    }
}
$wdbGroups = function_exists('fetch_wdb_groups') ? fetch_wdb_groups($conn_wdb, true) : [];
$showManual = request_string('new', 20, 'GET') === '1' || !$available;
?>
<!DOCTYPE html>
<html lang="en">
<head>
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
            <h2>Badge examiners</h2>
            <p class="lede">Register Scout Leaders and District Officers so every proficiency or award pass can name an examiner.</p>
        </div>
        <div class="ks-auth-actions">
            <a class="btn btn-success" href="BadgeExaminers.php?new=1#register-examiner">Register examiner</a>
            <a class="btn btn-secondary" href="AssignProficiency.php">Assign badge</a>
        </div>
    </div>
    <?php render_flash($flash); ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>

    <div class="ks-sheet form-security" id="examinerHumanCheck" style="margin-bottom:1rem;">
        <p class="hint" style="margin-top:0;">Complete human verification once before registering or changing examiners.</p>
        <?php echo turnstile_widget('badge-examiners'); ?>
    </div>

    <?php if ($showManual && !$editExaminer): ?>
        <form method="post" class="ks-sheet" id="register-examiner" data-examiner-form style="margin-bottom:1rem;">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="register_manual_examiner" value="1">
            <h3 style="margin-top:0;">Register badge examiner</h3>
            <p class="hint">Use this when importing from Warrant DB is unavailable, or to add an examiner directly.</p>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Full name *</label>
                    <input class="form-control" name="full_name" required maxlength="200" value="<?php echo h(request_string('full_name', 200, 'POST')); ?>">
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
                        <select class="form-select" name="group_name" data-ks-select>
                            <option value="">Select group</option>
                            <?php foreach ($wdbGroups as $g): ?>
                                <option value="<?php echo h($g['name'] ?? ''); ?>"><?php echo h(wdb_group_option_label($g)); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input class="form-control" name="group_name" maxlength="200">
                    <?php endif; ?>
                </div>
                <div class="col-md-4">
                    <label class="form-label">School / institute</label>
                    <input class="form-control" name="school_name" maxlength="200">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Address</label>
                    <textarea class="form-control" name="address" rows="2"></textarea>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Contact number</label>
                    <input class="form-control" name="contact_number" maxlength="30">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Email</label>
                    <input type="email" class="form-control" name="email_address" maxlength="150">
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

    <?php if ($editExaminer): ?>
        <form method="post" class="ks-sheet" data-examiner-form>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="examiner_id" value="<?php echo (int) $editExaminer['id']; ?>">
            <input type="hidden" name="save_examiner_profile" value="1">
            <h3 style="margin-top:0;">Examiner profile · <?php echo h($editExaminer['full_name']); ?></h3>
            <p class="hint"><?php echo h($editExaminer['position_name']); ?><?php echo !empty($editExaminer['group_name']) ? ' · ' . h($editExaminer['group_name']) : ''; ?></p>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Address</label>
                    <textarea class="form-control" name="address" rows="2"><?php echo h($editExaminer['address'] ?? ''); ?></textarea>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Contact number</label>
                    <input class="form-control" name="contact_number" value="<?php echo h($editExaminer['contact_number'] ?? ''); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Email address</label>
                    <input type="email" class="form-control" name="email_address" value="<?php echo h($editExaminer['email_address'] ?? ''); ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Proficiency badges this examiner may assess</label>
                    <div class="req-list" style="max-height:220px;overflow:auto;border:1px solid var(--line);border-radius:10px;padding:0.65rem;">
                        <?php foreach ($profCatalog as $p): ?>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="proficiency_ids[]" value="<?php echo (int) $p['scf_Id']; ?>"
                                    <?php echo in_array((int) $p['scf_Id'], $editProfIds, true) ? 'checked' : ''; ?>>
                                <span class="form-check-label"><?php echo h($p['scf_Name']); ?> · <?php echo h($p['Section'] ?? ''); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <p class="hint">One examiner can assess many proficiency badges.</p>
                </div>
                <div class="col-12 ks-auth-actions">
                    <button class="btn btn-success" type="submit">Save examiner details</button>
                    <a class="btn btn-secondary" href="BadgeExaminers.php">Close</a>
                </div>
            </div>
        </form>
    <?php endif; ?>

    <div class="dash-split" style="margin-bottom:1rem;">
        <section class="ks-sheet">
            <h3 style="margin-top:0;">Eligible from leaders database</h3>
            <p class="hint">Sourced from Warrant DB <code>leaders</code> → <code>people</code> → active <code>warrants</code>/<code>appointment_posts</code> (and current district posts). Only Scout Leaders / District Officers can be registered.</p>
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
                    <table class="table table-striped mb-0" data-ks-table data-export-title="Eligible examiners" data-page-length="10" data-order-col="1">
                        <thead>
                        <tr>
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
                                <td><?php echo h($row['full_name']); ?></td>
                                <td><?php echo h($row['position_name']); ?></td>
                                <td><?php echo h($row['group_name'] !== '' ? $row['group_name'] : ($row['school_name'] ?? '')); ?></td>
                                <td><?php echo h($row['warrant_no']); ?></td>
                                <td class="no-export no-print">
                                    <form method="post" class="d-inline" data-examiner-form>
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="register_leader_id" value="<?php echo (int) $row['leader_id']; ?>">
                                        <button class="btn btn-sm btn-success" type="submit">Register</button>
                                    </form>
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
                    <table class="table table-striped mb-0" data-ks-table data-export-title="Registered examiners" data-page-length="10" data-order-col="1">
                        <thead>
                        <tr>
                            <th>Name</th>
                            <th>Position</th>
                            <th>Group</th>
                            <th>Status</th>
                            <th class="no-export no-sort no-print"></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($registered as $row):
                            $active = (int) ($row['is_active'] ?? 0) === 1;
                        ?>
                            <tr>
                                <td>
                                    <strong><?php echo h($row['full_name']); ?></strong>
                                    <?php if (!empty($row['warrant_no'])): ?>
                                        <div class="hint">Warrant <?php echo h($row['warrant_no']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo h($row['position_name']); ?></td>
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
  document.querySelectorAll('[data-examiner-form]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      var host = document.getElementById('examinerHumanCheck');
      var widget = host ? host.querySelector('.cf-turnstile') : null;
      var token = host ? host.querySelector('[name="cf-turnstile-response"]') : null;
      if (widget) {
        if (!token || !token.value) {
          e.preventDefault();
          alert('Complete the human verification check before continuing.');
          host.scrollIntoView({ behavior: 'smooth', block: 'center' });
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
      }
      return true;
    });
  });
})();
</script>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
