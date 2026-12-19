<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_district_op('catalogue');
ensure_programme_schema($conn);
ensure_examiner_schema($conn);

$flash = flash_pull();
$error = '';
$isAdmin = role_is_admin(app_role());
$sections = scout_section_catalog();
$editId = request_int('edit', 0, 'GET');
$form = [
    'sca_Id' => 0,
    'sca_Name' => '',
    'sca_Description' => '',
    'section_name' => 'Junior Scout',
    'age_min_y' => '',
    'age_min_m' => '',
    'age_max_y' => '',
    'age_max_m' => '',
    'sc_AwardPic' => '',
    'is_active' => 1,
];
$selectedReq = [];
$selectedExaminers = [];

if ($editId > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $stmt = $conn->prepare('SELECT * FROM sc_award WHERE sca_Id = ? LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row) {
        $form['sca_Id'] = (int) $row['sca_Id'];
        $form['sca_Name'] = (string) $row['sca_Name'];
        $form['sca_Description'] = (string) ($row['sca_Description'] ?? '');
        $form['section_name'] = (string) ($row['section_name'] ?? 'Scout');
        [$form['age_min_y'], $form['age_min_m']] = age_ym_form_parts($row['age_min_months'] ?? null, $row['age_min_years'] ?? null);
        [$form['age_max_y'], $form['age_max_m']] = age_ym_form_parts($row['age_max_months'] ?? null, $row['age_max_years'] ?? null);
        $form['sc_AwardPic'] = (string) ($row['sc_AwardPic'] ?? '');
        $form['is_active'] = (int) ($row['is_active'] ?? 1) === 1 ? 1 : 0;
        $selectedReq = award_required_ids($conn, $form['sca_Id']);
        $selectedExaminers = fetch_catalogue_examiner_ids($conn, 'award', $form['sca_Id']);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_award'])) {
    $guardError = null;
    if (!form_guard('award-catalogue', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $form['sca_Id'] = request_int('sca_Id', 0);
        $form['sca_Name'] = upper_text(request_string('sca_Name', 200));
        $form['sca_Description'] = request_string('sca_Description', 200);
        $form['section_name'] = request_string('section_name', 50);
        $form['sc_AwardPic'] = request_string('current_pic', 200);
        if ($form['sc_AwardPic'] !== '' && !preg_match('#^uploads/awards/[A-Za-z0-9._-]+$#', $form['sc_AwardPic'])) {
            $form['sc_AwardPic'] = '';
        }
        $selectedReq = request_id_list('required_prof');
        $form['age_min_y'] = request_string('age_min_y', 3);
        $form['age_min_m'] = request_string('age_min_m', 2);
        $form['age_max_y'] = request_string('age_max_y', 3);
        $form['age_max_m'] = request_string('age_max_m', 2);
        $form['is_active'] = isset($_POST['is_active']) ? 1 : 0;
        $selectedExaminers = request_id_list('examiner_ids');
        $ageErr = null;
        $minMonths = parse_age_ym($form['age_min_y'], $form['age_min_m'], $ageErr, 'Minimum age');
        $maxMonths = $ageErr === null ? parse_age_ym($form['age_max_y'], $form['age_max_m'], $ageErr, 'Maximum age') : null;
        if ($form['sca_Name'] === '') {
            $error = 'Enter the award name.';
        } elseif (scout_section_code_from_name($form['section_name']) === '') {
            $error = 'Choose the scout section this award belongs to.';
        } elseif ($ageErr !== null) {
            $error = $ageErr;
        } elseif ($minMonths > $maxMonths) {
            $error = 'The minimum age is higher than the maximum age. Check the years and months.';
        } else {
            $minYears = months_to_years_decimal((int) $minMonths);
            $maxYears = months_to_years_decimal((int) $maxMonths);
            $uploadErr = null;
            $uploaded = save_badge_image($_FILES['badge_image'] ?? [], 'award', $uploadErr);
            if ($uploadErr !== null) {
                $error = $uploadErr;
            } elseif ($uploaded === null && $form['sc_AwardPic'] === '') {
                $error = 'Add the award badge image. Use a JPG, PNG, WEBP, or GIF up to 2 MB.';
            } else {
                if ($uploaded !== null) {
                    $form['sc_AwardPic'] = $uploaded;
                }
                $section = normalize_scout_section($form['section_name']);
                $form['section_name'] = $section;
                $sortOrder = 0;
                $serviceMonths = 0;
                if ($form['sca_Id'] > 0) {
                    $keep = $conn->prepare('SELECT sort_order, min_service_months FROM sc_award WHERE sca_Id = ? LIMIT 1');
                    if ($keep) {
                        $keep->bind_param('i', $form['sca_Id']);
                        $keep->execute();
                        $kept = $keep->get_result()->fetch_assoc();
                        $keep->close();
                        if ($kept) {
                            $sortOrder = (int) ($kept['sort_order'] ?? 0);
                            $serviceMonths = (int) ($kept['min_service_months'] ?? 0);
                        }
                    }
                    $activeFlag = (int) $form['is_active'] === 1 ? 1 : 0;
                    if ($activeFlag === 1 && $sortOrder > 0) {
                        $stepOwner = active_pathway_step_owner($conn, $section, $sortOrder, (int) $form['sca_Id']);
                        if ($stepOwner !== null) {
                            $error = 'Step ' . $sortOrder . ' is already used by the active award "' . $stepOwner . '". Leave this award inactive, or give it a free pathway step before marking it active.';
                        }
                    }
                }
                $awardId = 0;
                if ($error === '' && $form['sca_Id'] > 0) {
                    $activeFlag = (int) $form['is_active'] === 1 ? 1 : 0;
                    $stmt = $conn->prepare('UPDATE sc_award SET sca_Name=?, sca_Description=?, sc_AwardPic=?, section_name=?, age_min_years=?, age_max_years=?, age_min_months=?, age_max_months=?, sort_order=?, min_service_months=?, is_active=? WHERE sca_Id=?');
                    $stmt->bind_param('ssssssiiiiii', $form['sca_Name'], $form['sca_Description'], $form['sc_AwardPic'], $section, $minYears, $maxYears, $minMonths, $maxMonths, $sortOrder, $serviceMonths, $activeFlag, $form['sca_Id']);
                    $ok = $stmt->execute();
                    $awardId = $form['sca_Id'];
                    if (!$ok) {
                        $error = 'This award could not be updated. Another award may already use that name.';
                    }
                    $stmt->close();
                } elseif ($error === '') {
                    $activeFlag = (int) $form['is_active'] === 1 ? 1 : 0;
                    $stmt = $conn->prepare('INSERT INTO sc_award (sca_Name, sca_Description, sc_AwardPic, section_name, age_min_years, age_max_years, age_min_months, age_max_months, sort_order, min_service_months, is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
                    $stmt->bind_param('ssssssiiiii', $form['sca_Name'], $form['sca_Description'], $form['sc_AwardPic'], $section, $minYears, $maxYears, $minMonths, $maxMonths, $sortOrder, $serviceMonths, $activeFlag);
                    $ok = $stmt->execute();
                    $awardId = $ok ? (int) $stmt->insert_id : 0;
                    if (!$ok) {
                        $error = 'This award could not be saved. Another award may already use that name.';
                    }
                    $stmt->close();
                }
                if ($error === '' && $awardId > 0) {
                    $reqErr = save_award_requirements($conn, $awardId, $selectedReq, $section);
                    if ($reqErr !== null) {
                        $error = $reqErr;
                        $form['sca_Id'] = $awardId;
                    } elseif (!sync_catalogue_examiners($conn, 'award', $awardId, examiner_links_merge_locked(fetch_catalogue_examiner_ids($conn, 'award', $awardId), $selectedExaminers))) {
                        $error = 'The award was saved, but the examiner list could not be updated.';
                        $form['sca_Id'] = $awardId;
                    } else {
                        flash_set('success', $form['sca_Id'] > 0 ? 'Award updated.' : 'Award added to the catalogue.');
                        header('Location: Awards.php');
                        exit();
                    }
                }
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_award_order'])) {
    if (!$isAdmin) {
        $error = 'Only an administrator can configure award pathways.';
    } else {
        $guardError = null;
        if (!form_guard('award-order', $guardError)) {
            $error = $guardError ?? 'Security check failed.';
        } else {
            $ruleError = save_section_award_rules(
                $conn,
                (array) ($_POST['award_order'] ?? []),
                (array) ($_POST['award_service'] ?? [])
            );
            if ($ruleError !== null) {
                $error = $ruleError;
            } else {
                flash_set('success', 'Award pathways saved.');
                header('Location: Awards.php');
                exit();
            }
        }
    }
}

$profs = fetch_proficiency_catalog($conn);
$awards = [];
$res = @$conn->query('SELECT * FROM sc_award ORDER BY section_name, COALESCE(sort_order, sca_Id), sca_Name');
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $awards[] = $row;
    }
    $res->free();
}
$examiners = fetch_registered_examiners($conn, false, 'internal');
$examinerCounts = fetch_catalogue_examiner_counts($conn, 'award');
$reqNames = [];
$res = @$conn->query('SELECT r.award_id, p.scf_Name FROM award_required_badge r INNER JOIN sc_profeciency p ON p.scf_Id = r.proficiency_id ORDER BY p.scf_Name');
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $reqNames[(int) $row['award_id']][] = (string) $row['scf_Name'];
    }
    $res->free();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Award catalogue</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('award', 'ks-icon', 20); ?> Award catalogue</h2>
            <p class="lede">Section, eligible age in years and months, badge image, and the proficiency badges required before the award. Mark an award inactive when a new syllabus replaces it. An inactive award stays on old scout records, cannot be assigned, and its pathway step can be used by a new award. Administrators set each section’s award pathway here.</p>
        </div>
        <div class="ks-page-actions">
            <?php if ($isAdmin): ?><a href="#award-pathways" class="btn btn-secondary"><?php echo ks_icon('route', 'ks-icon', 16); ?> Configure pathways</a><?php endif; ?>
            <a href="AssignAward.php" class="btn btn-primary"><?php echo ks_icon('badge-check', 'ks-icon', 16); ?> Assign award</a>
        </div>
    </div>
    <?php render_flash($flash); ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="ks-sheet form-card">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="sca_Id" value="<?php echo (int) $form['sca_Id']; ?>">
        <input type="hidden" name="current_pic" value="<?php echo h($form['sc_AwardPic']); ?>">
        <div class="form-card-head">
            <h3><?php echo $form['sca_Id'] ? 'Update award' : 'Add award'; ?></h3>
            <p>Name the award, set who it is for, and choose the badges a scout must already hold.</p>
        </div>

        <section class="form-section">
            <h4>Award</h4>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="sca_Name">Name *</label>
                    <input class="form-control ks-upper" id="sca_Name" name="sca_Name" value="<?php echo h_upper($form['sca_Name']); ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="award_section">Section *</label>
                    <select class="form-select" name="section_name" id="award_section" required>
                        <?php foreach ($sections as $s): ?>
                            <option value="<?php echo h($s['name']); ?>" <?php echo sections_match($form['section_name'], $s['name']) ? 'selected' : ''; ?>><?php echo h($s['label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label" for="sca_Description">Description</label>
                    <input class="form-control" id="sca_Description" name="sca_Description" value="<?php echo h($form['sca_Description']); ?>" placeholder="Short note shown with the award">
                </div>
                <div class="col-12">
                    <label class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" <?php echo (int) $form['is_active'] === 1 ? 'checked' : ''; ?>>
                        <span class="form-check-label">Active award</span>
                    </label>
                    <p class="hint">Uncheck this when a new syllabus replaces the award. Inactive awards are left out of the pathway, so that step number can be given to the new award.</p>
                </div>
            </div>
        </section>

        <section class="form-section">
            <h4>Eligible age</h4>
            <p class="section-note">Use years and months, for example 10 y and 6 m. Age is checked from the scout's birthday on the passed date. The anniversary day itself is included.</p>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Minimum age *</label>
                    <?php render_age_ym_fields('age_min', $form['age_min_y'], $form['age_min_m']); ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Maximum age *</label>
                    <?php render_age_ym_fields('age_max', $form['age_max_y'], $form['age_max_m']); ?>
                </div>
            </div>
        </section>

        <section class="form-section">
            <h4>Badge and requirements</h4>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Badge image <?php echo $form['sc_AwardPic'] === '' ? '*' : ''; ?></label>
                    <div class="file-field">
                        <?php $awardPicUrl = badge_web_url($form['sc_AwardPic']); ?>
                        <img id="awardPreview" class="badge-preview" alt="" <?php if ($awardPicUrl !== ''): ?>src="<?php echo h($awardPicUrl); ?>"<?php else: ?>hidden<?php endif; ?>>
                        <input type="file" name="badge_image" accept="image/jpeg,image/png,image/webp,image/gif" data-file-preview="#awardPreview" <?php echo $form['sc_AwardPic'] === '' ? 'required' : ''; ?>>
                    </div>
                </div>
                <div class="col-12">
                    <label class="form-label">Mandatory proficiency badges</label>
                    <p class="hint">Search and add the proficiency badges that must be held before this award. Only badges in the selected section can be added. Use Remove to take one off the list.</p>
                    <div id="awardRequiredPicker">
                        <?php render_examiner_eligibility_checklist('required_prof', $profs, $selectedReq, 'scf_Id', 'scf_Name', 'Section', 'Add proficiency badges in the catalogue before linking them to an award.', true, 'Currently required'); ?>
                    </div>
                </div>
                <div class="col-12">
                    <label class="form-label">Examiners who may pass this award</label>
                    <p class="hint">Search and add every examiner allowed to pass it. One award can have many examiners, and one examiner can pass many awards. Only an administrator can remove an examiner who is already allowed.</p>
                    <?php render_examiner_eligibility_checklist('examiner_ids', $examiners, $selectedExaminers, 'id', 'full_name', 'position_name', 'Register badge examiners before linking them to this award.'); ?>
                </div>
            </div>
        </section>
        <div class="form-card-foot">
            <button class="btn btn-success" type="submit" name="save_award" value="1"><?php echo $form['sca_Id'] ? 'Save award' : 'Add award'; ?></button>
            <?php if ($form['sca_Id']): ?><a class="btn btn-secondary" href="Awards.php">Cancel</a><?php endif; ?>
        </div>
    </form>

    <div class="table-responsive ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-export-title="Award catalogue" data-page-length="10" data-order-col="2" data-order-dir="asc">
            <thead>
            <tr>
                <th class="no-sort no-export">Badge</th>
                <th>Name</th>
                <th>Section</th>
                <th>Eligible age</th>
                <th>Step</th>
                <th>Minimum Service Period</th>
                <th>Required badges</th>
                <th>Status</th>
                <th>Examiners</th>
                <th class="no-print no-export no-sort"></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($awards as $row): ?>
                <tr>
                    <td class="thumb-cell no-export"><?php echo badge_img_html($row['sc_AwardPic'] ?? '', $row['sca_Name']); ?></td>
                    <td>
                        <strong><?php echo h_upper($row['sca_Name']); ?></strong>
                        <?php if (!empty($row['sca_Description'])): ?><div class="hint"><?php echo h($row['sca_Description']); ?></div><?php endif; ?>
                    </td>
                    <td><span class="pill"><?php echo h($row['section_name'] ?? ''); ?></span></td>
                    <td data-order="<?php echo (int) (stored_age_months($row, 'age_min') ?? 0); ?>"><?php echo h(render_row_age_range($row)); ?></td>
                    <td data-order="<?php echo (int) ($row['sort_order'] ?? 0); ?>">
                        <?php $awardActive = (int) ($row['is_active'] ?? 1) === 1; ?>
                        <?php echo (int) ($row['sort_order'] ?? 0) > 0 ? (int) $row['sort_order'] : '—'; ?>
                        <?php if (!$awardActive && (int) ($row['sort_order'] ?? 0) > 0): ?><div class="hint">Not on the pathway</div><?php endif; ?>
                    </td>
                    <td><?php
                        $hold = (int) ($row['min_service_months'] ?? 0);
                        echo $hold > 0 ? h($hold . ' month' . ($hold === 1 ? '' : 's')) : '—';
                    ?></td>
                    <td><?php echo h(implode(', ', $reqNames[(int) $row['sca_Id']] ?? []) ?: '—'); ?></td>
                    <td><?php echo $awardActive ? 'Active' : 'Inactive'; ?></td>
                    <td><?php echo (int) ($examinerCounts[(int) $row['sca_Id']] ?? 0); ?></td>
                    <td class="text-nowrap no-print no-export"><a class="btn btn-sm btn-secondary" href="Awards.php?edit=<?php echo (int) $row['sca_Id']; ?>">Edit</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($isAdmin && $awards): ?>
        <form method="post" id="award-pathways" class="ks-sheet form-card">
            <?php echo csrf_field(); ?>
            <div class="form-card-head">
                <h3>Award pathways</h3>
                <p>Set one pathway for each section. Step 1 is awarded first, then step 2, and so on. A scout cannot skip a step. Minimum Service Period is how many months that award must be held before the next one. Use 0 when the next award can follow straight away. Step 0 leaves an award off the pathway. An inactive award is also left out, so its old step number can be given to a new award.</p>
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-3">
                    <thead>
                    <tr>
                        <th>Award</th>
                        <th>Step</th>
                        <th>Minimum Service Period</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php
                    $orderSection = null;
                    foreach ($awards as $row):
                        $sectionLabel = trim((string) ($row['section_name'] ?? ''));
                        if ($sectionLabel === '') {
                            $sectionLabel = 'No section';
                        }
                        if ($sectionLabel !== $orderSection):
                            $orderSection = $sectionLabel;
                            $pathPreview = award_track_summary($awards, $sectionLabel);
                    ?>
                        <tr>
                            <td colspan="3">
                                <strong><?php echo h($orderSection); ?></strong>
                                <div class="hint"><?php echo $pathPreview !== '' ? 'Pathway: ' . h($pathPreview) : 'No pathway yet. Number the awards from 1 upward.'; ?></div>
                            </td>
                        </tr>
                    <?php endif; ?>
                        <tr>
                            <td>
                                <?php echo h_upper($row['sca_Name']); ?>
                                <?php if ((int) ($row['is_active'] ?? 1) !== 1): ?><div class="hint">Inactive. This step is not used and can be given to an active award.</div><?php endif; ?>
                            </td>
                            <td>
                                <input class="form-control order-input" type="number" name="award_order[<?php echo (int) $row['sca_Id']; ?>]" min="0" max="999" step="1" value="<?php echo (int) ($row['sort_order'] ?? 0); ?>" required aria-label="Pathway step for <?php echo h_upper($row['sca_Name']); ?>">
                            </td>
                            <td>
                                <input class="form-control order-input" type="number" name="award_service[<?php echo (int) $row['sca_Id']; ?>]" min="0" max="240" step="1" value="<?php echo (int) ($row['min_service_months'] ?? 0); ?>" required aria-label="Minimum service period for <?php echo h_upper($row['sca_Name']); ?>">
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="ks-auth-actions">
                <button class="btn btn-primary" type="submit" name="save_award_order" value="1">Save award pathways</button>
            </div>
        </form>
    <?php elseif (!$isAdmin): ?>
        <p class="hint">Award pathways for each section are configured by an administrator on this page.</p>
    <?php endif; ?>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
<script>
(function () {
  function sectionCode(name) {
    name = String(name || '').toLowerCase().trim();
    if (name.indexOf('supipi') !== -1) return 'SU';
    if (name.indexOf('singithi') !== -1) return 'SI';
    if (/\bcub\b/.test(name)) return 'CU';
    if (name.indexOf('rover') !== -1) return 'RO';
    if (name.indexOf('scout') !== -1) return 'SC';
    return '';
  }
  function sectionSub(name) {
    name = String(name || '').toLowerCase().trim();
    if (name.indexOf('junior') !== -1) return 'junior';
    if (name.indexOf('senior') !== -1) return 'senior';
    return 'general';
  }
  window.ksSectionsMatch = function (a, b) {
    a = String(a || '').trim();
    b = String(b || '').trim();
    if (!a || !b) return false;
    if (a.toLowerCase() === b.toLowerCase()) return true;
    var ca = sectionCode(a), cb = sectionCode(b);
    if (!ca || !cb || ca !== cb) return false;
    if (ca === 'SC') {
      var sa = sectionSub(a), sb = sectionSub(b);
      if (sa === 'general' || sb === 'general') return true;
      return sa === sb;
    }
    return true;
  };

  var section = document.getElementById('award_section');
  var wrap = document.getElementById('awardRequiredPicker');
  if (!section || !wrap) return;
  var picker = wrap.querySelector('[data-ks-picker]');
  if (!picker) return;

  function refreshCount() {
    var list = picker.querySelector('[data-picker-list]');
    var count = picker.querySelector('[data-picker-count]');
    var empty = picker.querySelector('[data-picker-empty]');
    var n = list ? list.querySelectorAll('li.ks-picker-item').length : 0;
    if (count) count.textContent = String(n);
    if (empty) empty.hidden = n > 0;
  }

  function applyWanted() {
    picker.setAttribute('data-section-wanted', section.value || '');
    var search = picker.querySelector('[data-picker-search]');
    if (search) search.dispatchEvent(new Event('input'));
  }

  function dropWrongSection() {
    var wanted = section.value || '';
    var list = picker.querySelector('[data-picker-list]');
    if (!list) return;
    list.querySelectorAll('li.ks-picker-item').forEach(function (item) {
      if (window.ksSectionsMatch(wanted, item.getAttribute('data-section') || '')) return;
      var id = item.getAttribute('data-id');
      item.parentNode.removeChild(item);
      var opt = picker.querySelector('[data-picker-menu] li[data-id="' + id + '"]');
      if (opt) opt.removeAttribute('data-taken');
    });
    refreshCount();
    applyWanted();
  }

  // Keep every saved badge on first paint; only limit what can be newly added.
  applyWanted();
  section.addEventListener('change', dropWrongSection);
})();
</script>
</body>
</html>
<?php $conn->close(); $conn_wdb->close(); ?>
