<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_writer($conn);

$flash = flash_pull();
$error = '';
$sections = scout_section_catalog();
$editId = request_int('edit', 0, 'GET');
$form = [
    'sca_Id' => 0,
    'sca_Name' => '',
    'sca_Description' => '',
    'section_name' => 'Scout',
    'age_min_years' => '',
    'age_max_years' => '',
    'sc_AwardPic' => '',
];
$selectedReq = [];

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
        $form['age_min_years'] = $row['age_min_years'] === null ? '' : (string) $row['age_min_years'];
        $form['age_max_years'] = $row['age_max_years'] === null ? '' : (string) $row['age_max_years'];
        $form['sc_AwardPic'] = (string) ($row['sc_AwardPic'] ?? '');
        $selectedReq = award_required_ids($conn, $form['sca_Id']);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_award'])) {
    $guardError = null;
    if (!form_guard('award-catalogue', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $form['sca_Id'] = request_int('sca_Id', 0);
        $form['sca_Name'] = request_string('sca_Name', 200);
        $form['sca_Description'] = request_string('sca_Description', 200);
        $form['section_name'] = request_string('section_name', 50);
        $form['sc_AwardPic'] = request_string('current_pic', 200);
        if ($form['sc_AwardPic'] !== '' && !preg_match('#^uploads/awards/[A-Za-z0-9._-]+$#', $form['sc_AwardPic'])) {
            $form['sc_AwardPic'] = '';
        }
        $selectedReq = [];
        foreach ((array) ($_POST['required_prof'] ?? []) as $rid) {
            $rid = filter_var($rid, FILTER_VALIDATE_INT);
            if ($rid) {
                $selectedReq[] = (int) $rid;
            }
        }
        $ageErr = null;
        $min = parse_age_limit(request_string('age_min_years', 8), $ageErr, 'Minimum age');
        $max = $ageErr === null ? parse_age_limit(request_string('age_max_years', 8), $ageErr, 'Maximum age') : null;
        $form['age_min_years'] = request_string('age_min_years', 8);
        $form['age_max_years'] = request_string('age_max_years', 8);
        if ($form['sca_Name'] === '') {
            $error = 'Award name is required.';
        } elseif (scout_section_code_from_name($form['section_name']) === '') {
            $error = 'Select the scout section this award belongs to.';
        } elseif ($ageErr !== null) {
            $error = $ageErr;
        } elseif ((float) $min > (float) $max) {
            $error = 'Minimum age cannot be higher than the maximum age.';
        } else {
            $uploadErr = null;
            $uploaded = save_badge_image($_FILES['badge_image'] ?? [], 'award', $uploadErr);
            if ($uploadErr !== null) {
                $error = $uploadErr;
            } elseif ($uploaded === null && $form['sc_AwardPic'] === '') {
                $error = 'Upload the award badge image.';
            } else {
                if ($uploaded !== null) {
                    $form['sc_AwardPic'] = $uploaded;
                }
                $section = scout_section_name_from_code(scout_section_code_from_name($form['section_name']));
                $form['section_name'] = $section;
                if ($form['sca_Id'] > 0) {
                    $stmt = $conn->prepare('UPDATE sc_award SET sca_Name=?, sca_Description=?, sc_AwardPic=?, section_name=?, age_min_years=NULLIF(?, \'\'), age_max_years=NULLIF(?, \'\'), is_active=1 WHERE sca_Id=?');
                    $stmt->bind_param('ssssssi', $form['sca_Name'], $form['sca_Description'], $form['sc_AwardPic'], $section, $min, $max, $form['sca_Id']);
                    $ok = $stmt->execute();
                    $awardId = $form['sca_Id'];
                    if (!$ok) {
                        $error = 'Could not update the award. The name may already exist.';
                    }
                    $stmt->close();
                } else {
                    $stmt = $conn->prepare('INSERT INTO sc_award (sca_Name, sca_Description, sc_AwardPic, section_name, age_min_years, age_max_years, is_active) VALUES (?,?,?,?,NULLIF(?, \'\'),NULLIF(?, \'\'),1)');
                    $stmt->bind_param('ssssss', $form['sca_Name'], $form['sca_Description'], $form['sc_AwardPic'], $section, $min, $max);
                    $ok = $stmt->execute();
                    $awardId = $ok ? (int) $stmt->insert_id : 0;
                    if (!$ok) {
                        $error = 'Could not save the award. The name may already exist.';
                    }
                    $stmt->close();
                }
                if ($error === '' && $awardId > 0) {
                    $reqErr = save_award_requirements($conn, $awardId, $selectedReq, $section);
                    if ($reqErr !== null) {
                        $error = $reqErr;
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

$profs = fetch_proficiency_catalog($conn);
$awards = [];
$res = @$conn->query('SELECT * FROM sc_award ORDER BY section_name, COALESCE(sort_order, sca_Id), sca_Name');
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $awards[] = $row;
    }
    $res->free();
}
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
            <h2>Award catalogue</h2>
            <p class="lede">Section, eligible ages, badge image, and the proficiency badges required before the award.</p>
        </div>
        <a href="AssignAward.php" class="btn btn-primary">Assign award</a>
    </div>
    <?php render_flash($flash); ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="ks-sheet">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="sca_Id" value="<?php echo (int) $form['sca_Id']; ?>">
        <input type="hidden" name="current_pic" value="<?php echo h($form['sc_AwardPic']); ?>">
        <h3 class="form-block" style="margin-top:0;"><?php echo $form['sca_Id'] ? 'Update award' : 'Add award'; ?></h3>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Name *</label>
                <input class="form-control" name="sca_Name" value="<?php echo h($form['sca_Name']); ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Section *</label>
                <select class="form-select" name="section_name" id="award_section" required>
                    <?php foreach ($sections as $s): ?>
                        <option value="<?php echo h($s['name']); ?>" <?php echo sections_match($form['section_name'], $s['name']) ? 'selected' : ''; ?>><?php echo h($s['label']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Minimum age *</label>
                <input class="form-control" type="number" name="age_min_years" min="0" max="40" step="0.5" value="<?php echo h($form['age_min_years']); ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Maximum age *</label>
                <input class="form-control" type="number" name="age_max_years" min="0" max="40" step="0.5" value="<?php echo h($form['age_max_years']); ?>" required>
            </div>
            <div class="col-12">
                <label class="form-label">Description</label>
                <input class="form-control" name="sca_Description" value="<?php echo h($form['sca_Description']); ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Badge image <?php echo $form['sc_AwardPic'] === '' ? '*' : ''; ?></label>
                <div class="file-field">
                    <?php $awardPicUrl = badge_web_url($form['sc_AwardPic']); ?>
                    <img id="awardPreview" class="badge-preview" alt="" <?php if ($awardPicUrl !== ''): ?>src="<?php echo h($awardPicUrl); ?>"<?php else: ?>hidden<?php endif; ?>>
                    <input type="file" name="badge_image" accept="image/jpeg,image/png,image/webp,image/gif" data-file-preview="#awardPreview" <?php echo $form['sc_AwardPic'] === '' ? 'required' : ''; ?>>
                </div>
            </div>
            <div class="col-md-6">
                <label class="form-label">Mandatory proficiency badges</label>
                <div class="req-box" id="reqList">
                    <?php if (!$profs): ?>
                        <p class="hint">Add proficiency badges in the catalogue before linking them to an award.</p>
                    <?php endif; ?>
                    <?php foreach ($profs as $p):
                        $profCode = scout_section_code_from_name((string) ($p['Section'] ?? ''));
                        $profSection = $profCode !== '' ? scout_section_name_from_code($profCode) : (string) ($p['Section'] ?? '');
                    ?>
                        <label class="req-item" data-section="<?php echo h($profSection); ?>">
                            <input type="checkbox" name="required_prof[]" value="<?php echo (int) $p['scf_Id']; ?>" <?php echo in_array((int) $p['scf_Id'], $selectedReq, true) ? 'checked' : ''; ?>>
                            <span><?php echo h($p['scf_Name']); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p class="hint">Only badges in the selected section can be required.</p>
            </div>
            <div class="col-12 form-security"><?php echo turnstile_widget('award-catalogue'); ?></div>
            <div class="col-12 ks-auth-actions">
                <button class="btn btn-success" type="submit" name="save_award" value="1"><?php echo $form['sca_Id'] ? 'Save award' : 'Add award'; ?></button>
                <?php if ($form['sca_Id']): ?><a class="btn btn-secondary" href="Awards.php">Cancel</a><?php endif; ?>
            </div>
        </div>
    </form>

    <div class="table-responsive ks-sheet p-0">
        <table class="table table-striped mb-0" data-ks-table data-export-title="Award catalogue" data-page-length="10" data-order-col="2" data-order-dir="asc">
            <thead>
            <tr>
                <th class="no-sort no-export">Badge</th>
                <th>Name</th>
                <th>Section</th>
                <th>Eligible age</th>
                <th>Required badges</th>
                <th class="no-print no-export no-sort"></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($awards as $row): ?>
                <tr>
                    <td class="thumb-cell no-export"><?php echo badge_img_html($row['sc_AwardPic'] ?? '', $row['sca_Name']); ?></td>
                    <td>
                        <strong><?php echo h($row['sca_Name']); ?></strong>
                        <?php if (!empty($row['sca_Description'])): ?><div class="hint"><?php echo h($row['sca_Description']); ?></div><?php endif; ?>
                    </td>
                    <td><span class="pill"><?php echo h($row['section_name'] ?? ''); ?></span></td>
                    <td data-order="<?php echo (int) ($row['age_min_years'] ?? 0); ?>"><?php echo h(render_age_range($row['age_min_years'] ?? '', $row['age_max_years'] ?? '')); ?></td>
                    <td><?php echo h(implode(', ', $reqNames[(int) $row['sca_Id']] ?? []) ?: '—'); ?></td>
                    <td class="text-nowrap no-print no-export"><a class="btn btn-sm btn-secondary" href="Awards.php?edit=<?php echo (int) $row['sca_Id']; ?>">Edit</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
<script>
(function () {
  var section = document.getElementById('award_section');
  var list = document.getElementById('reqList');
  if (!section || !list) return;
  function sync() {
    var wanted = (section.value || '').toLowerCase();
    list.querySelectorAll('.req-item').forEach(function (item) {
      var own = (item.getAttribute('data-section') || '').toLowerCase();
      var show = own === wanted;
      item.classList.toggle('is-hidden', !show);
      if (!show) {
        var box = item.querySelector('input');
        if (box) box.checked = false;
      }
    });
  }
  section.addEventListener('change', sync);
  sync();
})();
</script>
</body>
</html>
<?php $conn->close(); $conn_wdb->close(); ?>
