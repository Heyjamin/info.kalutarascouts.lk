<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_district_op('catalogue');
ensure_programme_schema($conn);
ensure_examiner_schema($conn);

$flash = flash_pull();
$error = '';
$sections = scout_section_catalog();
$editId = request_int('edit', 0, 'GET');
$form = [
    'scf_Id' => 0,
    'scf_RegNo' => '',
    'scf_Name' => '',
    'prof_Group' => '',
    'Section' => 'Junior Scout',
    'scf_Description' => '',
    'age_min_y' => '',
    'age_min_m' => '',
    'age_max_y' => '',
    'age_max_m' => '',
    'ProficiencyPic' => '',
    'is_active' => 1,
];
$selectedExaminers = [];

if ($editId > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $stmt = $conn->prepare('SELECT * FROM sc_profeciency WHERE scf_Id = ? LIMIT 1');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row) {
        foreach (['scf_RegNo', 'scf_Name', 'prof_Group', 'Section', 'scf_Description', 'ProficiencyPic'] as $key) {
            $form[$key] = (string) ($row[$key] ?? '');
        }
        $form['scf_Id'] = (int) $row['scf_Id'];
        $form['is_active'] = (int) ($row['is_active'] ?? 1) === 1 ? 1 : 0;
        $selectedExaminers = fetch_catalogue_examiner_ids($conn, 'proficiency', $form['scf_Id']);
        [$form['age_min_y'], $form['age_min_m']] = age_ym_form_parts($row['age_min_months'] ?? null, $row['age_min_years'] ?? null);
        [$form['age_max_y'], $form['age_max_m']] = age_ym_form_parts($row['age_max_months'] ?? null, $row['age_max_years'] ?? null);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_prof'])) {
    $guardError = null;
    if (!form_guard('proficiency-catalogue', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $form['scf_Id'] = request_int('scf_Id', 0);
        $form['scf_RegNo'] = request_string('scf_RegNo', 50);
        $form['scf_Name'] = upper_text(request_string('scf_Name', 200));
        $form['prof_Group'] = request_string('prof_Group', 100);
        $form['Section'] = request_string('Section', 50);
        $form['scf_Description'] = request_string('scf_Description', 400);
        $form['ProficiencyPic'] = request_string('current_pic', 200);
        if ($form['ProficiencyPic'] !== '' && !preg_match('#^uploads/badges/[A-Za-z0-9._-]+$#', $form['ProficiencyPic'])) {
            $form['ProficiencyPic'] = '';
        }
        $form['is_active'] = isset($_POST['is_active']) ? 1 : 0;
        $selectedExaminers = request_id_list('examiner_ids');
        $form['age_min_y'] = request_string('age_min_y', 3);
        $form['age_min_m'] = request_string('age_min_m', 2);
        $form['age_max_y'] = request_string('age_max_y', 3);
        $form['age_max_m'] = request_string('age_max_m', 2);
        $ageErr = null;
        $minMonths = parse_age_ym($form['age_min_y'], $form['age_min_m'], $ageErr, 'Minimum age');
        $maxMonths = $ageErr === null ? parse_age_ym($form['age_max_y'], $form['age_max_m'], $ageErr, 'Maximum age') : null;
        if ($form['scf_RegNo'] === '' || $form['scf_Name'] === '') {
            $error = 'Enter the badge code and name.';
        } elseif (!preg_match('/^[A-Za-z0-9._-]{1,50}$/', $form['scf_RegNo'])) {
            $error = 'The badge code can use letters, numbers, dots, dashes, and underscores only.';
        } elseif (scout_section_code_from_name($form['Section']) === '') {
            $error = 'Choose the scout section this badge belongs to.';
        } elseif ($ageErr !== null) {
            $error = $ageErr;
        } elseif ($minMonths > $maxMonths) {
            $error = 'The minimum age is higher than the maximum age. Check the years and months.';
        } else {
            $minYears = months_to_years_decimal((int) $minMonths);
            $maxYears = months_to_years_decimal((int) $maxMonths);
            $uploadErr = null;
            $uploaded = save_badge_image($_FILES['badge_image'] ?? [], 'badge', $uploadErr);
            if ($uploadErr !== null) {
                $error = $uploadErr;
            } elseif ($uploaded === null && $form['ProficiencyPic'] === '') {
                $error = 'Add the proficiency badge image. Use a JPG, PNG, WEBP, or GIF up to 2 MB.';
            } else {
                if ($uploaded !== null) {
                    $form['ProficiencyPic'] = $uploaded;
                }
                $section = normalize_scout_section($form['Section']);
                $form['Section'] = $section;
                $activeFlag = (int) $form['is_active'] === 1 ? 1 : 0;
                if ($form['scf_Id'] > 0) {
                    $stmt = $conn->prepare('UPDATE sc_profeciency SET scf_RegNo=?, scf_Name=?, prof_Group=?, Section=?, scf_Description=?, ProficiencyPic=?, age_min_years=?, age_max_years=?, age_min_months=?, age_max_months=?, is_active=? WHERE scf_Id=?');
                    $stmt->bind_param('ssssssssiiii', $form['scf_RegNo'], $form['scf_Name'], $form['prof_Group'], $section, $form['scf_Description'], $form['ProficiencyPic'], $minYears, $maxYears, $minMonths, $maxMonths, $activeFlag, $form['scf_Id']);
                } else {
                    $stmt = $conn->prepare('INSERT INTO sc_profeciency (scf_RegNo, scf_Name, prof_Group, Section, scf_Description, ProficiencyPic, age_min_years, age_max_years, age_min_months, age_max_months, is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
                    $stmt->bind_param('ssssssssiii', $form['scf_RegNo'], $form['scf_Name'], $form['prof_Group'], $section, $form['scf_Description'], $form['ProficiencyPic'], $minYears, $maxYears, $minMonths, $maxMonths, $activeFlag);
                }
                $savedId = 0;
                if ($stmt && $stmt->execute()) {
                    $savedId = $form['scf_Id'] > 0 ? (int) $form['scf_Id'] : (int) $stmt->insert_id;
                }
                if ($stmt) {
                    $stmt->close();
                }
                if ($savedId > 0 && sync_catalogue_examiners($conn, 'proficiency', $savedId, examiner_links_merge_locked(fetch_catalogue_examiner_ids($conn, 'proficiency', $savedId), $selectedExaminers))) {
                    flash_set('success', $form['scf_Id'] > 0 ? 'Proficiency badge updated.' : 'Proficiency badge added.');
                    header('Location: Proficiencies.php');
                    exit();
                }
                if ($savedId > 0) {
                    $form['scf_Id'] = $savedId;
                    $error = 'The badge was saved, but the examiner list could not be updated.';
                } else {
                    $error = 'This badge could not be saved. Another badge may already use that code.';
                }
            }
        }
    }
}

$rows = fetch_proficiency_catalog($conn);
$examiners = fetch_registered_examiners($conn, false);
$examinerCounts = fetch_catalogue_examiner_counts($conn, 'proficiency');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Proficiency catalogue</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('sparkles', 'ks-icon', 20); ?> Proficiency badges</h2>
            <p class="lede">Each badge belongs to one scout section. Eligible age is years and months, checked from the scout's birthday on the passed date. Mark a badge inactive when a new syllabus replaces it. Inactive badges stay on old scout records and cannot be assigned.</p>
        </div>
        <a href="AssignProficiency.php" class="btn btn-primary"><?php echo ks_icon('badge-check', 'ks-icon', 16); ?> Assign badge</a>
    </div>
    <?php render_flash($flash); ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="ks-sheet form-card">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="scf_Id" value="<?php echo (int) $form['scf_Id']; ?>">
        <input type="hidden" name="current_pic" value="<?php echo h($form['ProficiencyPic']); ?>">
        <div class="form-card-head">
            <h3><?php echo $form['scf_Id'] ? 'Update proficiency badge' : 'Add proficiency badge'; ?></h3>
            <p>Each badge belongs to one section and has its own age window, checked from the birthday on the passed date.</p>
        </div>
        <div class="row g-3">
            <div class="col-md-2">
                <label class="form-label">Code *</label>
                <input class="form-control" name="scf_RegNo" value="<?php echo h($form['scf_RegNo']); ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label">Name *</label>
                <input class="form-control ks-upper" name="scf_Name" value="<?php echo h_upper($form['scf_Name']); ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Group</label>
                <input class="form-control" name="prof_Group" value="<?php echo h($form['prof_Group']); ?>" placeholder="Interest, service…">
            </div>
            <div class="col-md-3">
                <label class="form-label">Section *</label>
                <select class="form-select" name="Section" required>
                    <?php foreach ($sections as $s): ?>
                        <option value="<?php echo h($s['name']); ?>" <?php echo sections_match($form['Section'], $s['name']) ? 'selected' : ''; ?>><?php echo h($s['label']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Minimum age *</label>
                <?php render_age_ym_fields('age_min', $form['age_min_y'], $form['age_min_m']); ?>
            </div>
            <div class="col-md-3">
                <label class="form-label">Maximum age *</label>
                <?php render_age_ym_fields('age_max', $form['age_max_y'], $form['age_max_m']); ?>
            </div>
            <div class="col-md-8">
                <label class="form-label">Description</label>
                <input class="form-control" name="scf_Description" value="<?php echo h($form['scf_Description']); ?>">
            </div>
            <div class="col-12">
                <label class="form-check">
                    <input class="form-check-input" type="checkbox" name="is_active" value="1" <?php echo (int) $form['is_active'] === 1 ? 'checked' : ''; ?>>
                    <span class="form-check-label">Active badge</span>
                </label>
                <p class="hint">Uncheck this when a new syllabus replaces the badge. Inactive badges cannot be assigned.</p>
            </div>
            <div class="col-12">
                <label class="form-label">Examiners who may assess this badge</label>
                <p class="hint">Search and add every examiner allowed to assess it. One badge can have many examiners, and one examiner can assess many badges. Only an administrator can remove an examiner who is already allowed.</p>
                <?php render_examiner_eligibility_checklist('examiner_ids', $examiners, $selectedExaminers, 'id', 'full_name', 'position_name', 'Register badge examiners before linking them to this badge.'); ?>
            </div>
            <div class="col-12">
                <label class="form-label">Badge image <?php echo $form['ProficiencyPic'] === '' ? '*' : ''; ?></label>
                <div class="file-field">
                    <?php $profPicUrl = badge_web_url($form['ProficiencyPic']); ?>
                    <img id="profPreview" class="badge-preview" alt="" <?php if ($profPicUrl !== ''): ?>src="<?php echo h($profPicUrl); ?>"<?php else: ?>hidden<?php endif; ?>>
                    <input type="file" name="badge_image" accept="image/jpeg,image/png,image/webp,image/gif" data-file-preview="#profPreview" <?php echo $form['ProficiencyPic'] === '' ? 'required' : ''; ?>>
                </div>
            </div>
            <div class="col-12 form-security"></div>
            <div class="col-12 ks-auth-actions">
                <button class="btn btn-success" type="submit" name="save_prof" value="1"><?php echo $form['scf_Id'] ? 'Save badge' : 'Add badge'; ?></button>
                <?php if ($form['scf_Id']): ?><a class="btn btn-secondary" href="Proficiencies.php">Cancel</a><?php endif; ?>
            </div>
        </div>
    </form>

    <div class="table-responsive ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-export-title="Proficiency badges" data-page-length="10" data-order-col="3" data-order-dir="asc">
            <thead>
            <tr>
                <th class="no-sort no-export">Badge</th>
                <th>Code</th>
                <th>Name</th>
                <th>Group</th>
                <th>Section</th>
                <th>Eligible age</th>
                <th>Status</th>
                <th>Examiners</th>
                <th class="no-print no-export no-sort"></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td class="thumb-cell no-export"><?php echo badge_img_html($row['ProficiencyPic'] ?? '', $row['scf_Name']); ?></td>
                    <td><?php echo h($row['scf_RegNo']); ?></td>
                    <td><?php echo h_upper($row['scf_Name']); ?></td>
                    <td><?php echo h($row['prof_Group'] ?? ''); ?></td>
                    <td><span class="pill"><?php echo h($row['Section'] ?? ''); ?></span></td>
                    <td data-order="<?php echo (int) (stored_age_months($row, 'age_min') ?? 0); ?>"><?php echo h(render_row_age_range($row)); ?></td>
                    <td><?php echo (int) ($row['is_active'] ?? 1) === 1 ? 'Active' : 'Inactive'; ?></td>
                    <td><?php echo (int) ($examinerCounts[(int) $row['scf_Id']] ?? 0); ?></td>
                    <td class="text-nowrap no-print no-export"><a class="btn btn-sm btn-secondary" href="Proficiencies.php?edit=<?php echo (int) $row['scf_Id']; ?>">Edit</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
</body>
</html>
<?php $conn->close(); $conn_wdb->close(); ?>
