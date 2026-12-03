<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_progress_editor();
ensure_programme_schema($conn);

$flash = flash_pull();
$error = '';
$reg = request_string('sc_RegNo', 80);
if ($reg === '') {
    $reg = request_string('reg', 80, 'GET');
}
$awardId = request_int('sca_Id', 0);
$date = request_date('CompleteDate');
if ($date === '' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $date = date('Y-m-d');
}
$scout = null;

if ($reg !== '') {
    $s = $conn->prepare('SELECT * FROM scout WHERE sc_RegNo = ? LIMIT 1');
    $s->bind_param('s', $reg);
    $s->execute();
    $scout = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$scout && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $error = 'No scout found for that registration number.';
    }
}

$catalog = [];
$res = @$conn->query('SELECT * FROM sc_award WHERE COALESCE(is_active,1)=1 ORDER BY section_name, sca_Name');
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $catalog[] = $row;
    }
    $res->free();
}
ensure_examiner_schema($conn);
$examinerId = request_int('examiner_id', 0);
$examiners = $awardId > 0 ? fetch_examiners_for_award($conn, $awardId) : [];
$examinerMap = [];
foreach (fetch_registered_examiners($conn, true) as $ex) {
    $aids = fetch_examiner_award_ids($conn, (int) $ex['id']);
    if (!$aids) {
        continue;
    }
    $examinerMap[(int) $ex['id']] = [
        'label' => examiner_option_label($ex),
        'awards' => $aids,
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('assign-award', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $reg = request_string('sc_RegNo', 80);
        $awardId = request_int('sca_Id', 0);
        $examinerId = request_int('examiner_id', 0);
        $dateRaw = request_string('CompleteDate', 10);
        $date = request_date('CompleteDate');
        if ($dateRaw !== '' && $date === '') {
            $error = 'Enter a valid passed date.';
        }
        if ($error === '' && $awardId <= 0) {
            $error = 'Choose an award.';
        }
        $exam = $error === '' ? examiner_bind_payload($conn, $examinerId) : null;
        if ($error === '' && !$exam) {
            $error = 'Choose a badge examiner who can pass this award.';
        }
        if ($error === '' && $exam && !examiner_is_eligible_for_award($conn, (int) $exam['examiner_id'], $awardId)) {
            $error = 'That examiner is not allowed to pass the selected award.';
        }
        $examiners = $awardId > 0 ? fetch_examiners_for_award($conn, $awardId) : [];
        $check = $error !== '' ? ['error' => $error, 'scout' => [], 'item' => [], 'age' => '', 'age_years' => null] : validate_award_assignment($conn, $reg, $awardId, $date);
        if ($check['error'] !== null) {
            $error = $check['error'];
            $scout = $check['scout'] ?: $scout;
        } else {
            $name = upper_text($check['item']['sca_Name'] ?? '');
            $age = $check['age'];
            $years = $check['age_years'];
            $yearsSql = $years === null ? '' : number_format($years, 2, '.', '');
            $by = current_username();
            $exId = (int) $exam['examiner_id'];
            $exLeader = (int) $exam['examiner_leader_id'];
            $exName = $exam['examiner_name'];
            $exPos = $exam['examiner_position'];
            $exWarrant = $exam['examiner_warrant'];
            if (column_exists($conn, 'scoutaward', 'examiner_id')) {
                $stmt = $conn->prepare('INSERT INTO scoutaward (sc_RegNo, sca_Name, CompleteDate, age, age_years, recorded_by, examiner_id, examiner_leader_id, examiner_name, examiner_position, examiner_warrant)
                    VALUES (?,?,?,?,NULLIF(?, \'\'),?,?,?,?,?,?)');
                $stmt->bind_param('ssssssiisss', $reg, $name, $date, $age, $yearsSql, $by, $exId, $exLeader, $exName, $exPos, $exWarrant);
            } elseif (column_exists($conn, 'scoutaward', 'age_years') && column_exists($conn, 'scoutaward', 'recorded_by')) {
                $stmt = $conn->prepare('INSERT INTO scoutaward (sc_RegNo, sca_Name, CompleteDate, age, age_years, recorded_by) VALUES (?,?,?,?,NULLIF(?, \'\'),?)');
                $stmt->bind_param('ssssss', $reg, $name, $date, $age, $yearsSql, $by);
            } else {
                $stmt = $conn->prepare('INSERT INTO scoutaward (sc_RegNo, sca_Name, CompleteDate, age) VALUES (?,?,?,?)');
                $stmt->bind_param('ssss', $reg, $name, $date, $age);
            }
            if ($stmt && $stmt->execute()) {
                $upd = $conn->prepare('UPDATE scout SET sc_highestAwd = ?, sc_updatedBy = ? WHERE sc_RegNo = ?');
                if ($upd) {
                    $upd->bind_param('sss', $name, $by, $reg);
                    $upd->execute();
                    $upd->close();
                }
                log_scout_activity($conn, $reg, 'award.add', 'Award assigned: ' . $name . ' (examiner: ' . $exName . ')', [
                    'passed' => $date,
                    'age' => $age,
                    'examiner' => $exName,
                    'examiner_position' => $exPos,
                ]);
                flash_set('success', 'Award recorded with examiner ' . $exName . '.');
                header('Location: ScoutReport.php?reg=' . urlencode($reg));
                exit();
            }
            $error = 'The award could not be saved. Try again.';
            if ($stmt) {
                $stmt->close();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assign award</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4" style="max-width:760px;">
    <div class="ks-page-head">
        <div>
            <h2>Assign award</h2>
            <p class="lede">One award in any 7-day period. Age is checked from the birthday on the passed date. The scout must already hold every earlier award on the section pathway. A later award is refused until those steps are recorded and each hold period is finished.</p>
        </div>
        <a href="Awards.php" class="btn btn-secondary">Catalogue</a>
    </div>
    <?php render_flash($flash); ?>
    <?php if ($error !== '' && !$scout): render_assignment_error($error); endif; ?>

    <form method="get" class="ks-sheet row g-2 align-items-end">
        <div class="col-md-6">
            <label class="form-label" for="lookup">Scout registration number</label>
            <input class="form-control" id="lookup" name="reg" value="<?php echo h($reg); ?>" required>
        </div>
        <div class="col-md-3"><button class="btn btn-secondary" type="submit">Load scout</button></div>
    </form>

    <?php if ($scout): ?>
        <form method="post" class="ks-sheet">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="sc_RegNo" value="<?php echo h($scout['sc_RegNo']); ?>">
            <?php if ($error !== ''): render_assignment_error($error); endif; ?>
            <p><strong><?php echo h_upper(trim($scout['sc_firstName'] . ' ' . $scout['sc_lastName'])); ?></strong>
                · <?php echo h($scout['sc_RegNo']); ?>
                · <span class="pill"><?php echo h($scout['sc_Section'] ?? ''); ?></span>
                <?php $ageToday = format_completed_age($scout['sc_DOB'] ?? '', date('Y-m-d')); ?>
                <?php if ($ageToday !== ''): ?> · age today <?php echo h($ageToday); ?><?php endif; ?></p>
            <?php
            $sectionName = (string) ($scout['sc_Section'] ?? '');
            $track = award_track_summary($catalog, $sectionName);
            $progress = scout_pathway_progress_note($conn, (string) $scout['sc_RegNo'], $catalog, $sectionName);
            ?>
            <?php if ($track !== ''): ?><p class="hint">Pathway: <?php echo h($track); ?></p><?php endif; ?>
            <?php if ($progress !== ''): ?><p class="hint"><?php echo h($progress); ?></p><?php endif; ?>
            <div class="mb-3">
                <label class="form-label">Award *</label>
                <select class="form-select" name="sca_Id" id="assign_award_id" required>
                    <option value="">Select an award in this section…</option>
                    <?php foreach ($catalog as $row):
                        if (!sections_match((string) ($scout['sc_Section'] ?? ''), (string) ($row['section_name'] ?? ''))) {
                            continue;
                        }
                        $label = award_assign_label($row, $catalog);
                    ?>
                        <option value="<?php echo (int) $row['sca_Id']; ?>" <?php echo $awardId === (int) $row['sca_Id'] ? 'selected' : ''; ?>><?php echo h($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label">Passed date *</label>
                <input type="date" class="form-control" name="CompleteDate" value="<?php echo h($date); ?>" required>
            </div>
            <div class="mb-3">
                <label class="form-label">Badge examiner *</label>
                <select class="form-select" name="examiner_id" id="assign_examiner_id" required>
                    <option value=""><?php echo $awardId > 0 ? 'Select eligible examiner…' : 'Select an award first…'; ?></option>
                    <?php foreach ($examiners as $ex): ?>
                        <option value="<?php echo (int) $ex['id']; ?>" <?php echo $examinerId === (int) $ex['id'] ? 'selected' : ''; ?>>
                            <?php echo h(examiner_option_label($ex)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="hint" id="assign_examiner_hint">Only examiners linked to the selected award are listed.</p>
                <p class="hint" id="assign_examiner_empty" style="<?php echo ($awardId > 0 && !$examiners) ? '' : 'display:none;'; ?>">
                    No eligible examiners for this award. <a href="BadgeExaminers.php">Assign awards on examiner details</a>.
                </p>
            </div>
            <div class="form-security"><?php echo turnstile_widget('assign-award'); ?></div>
            <div class="ks-auth-actions">
                <button class="btn btn-primary" type="submit">Record award</button>
                <a class="btn btn-secondary" href="AssignProficiency.php?reg=<?php echo urlencode($scout['sc_RegNo']); ?>">Assign proficiency badge</a>
            </div>
        </form>
    <?php endif; ?>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<script>
(function () {
  var awardSel = document.getElementById('assign_award_id');
  var examSel = document.getElementById('assign_examiner_id');
  var emptyHint = document.getElementById('assign_examiner_empty');
  if (!awardSel || !examSel) return;
  var map = <?php echo json_encode($examinerMap, JSON_UNESCAPED_UNICODE); ?>;
  function refresh() {
    var awardId = parseInt(awardSel.value || '0', 10);
    var current = examSel.value;
    var matched = 0;
    examSel.innerHTML = '';
    var blank = document.createElement('option');
    blank.value = '';
    blank.textContent = awardId > 0 ? 'Select eligible examiner…' : 'Select an award first…';
    examSel.appendChild(blank);
    if (awardId > 0) {
      Object.keys(map).forEach(function (id) {
        var row = map[id];
        var awards = row.awards || [];
        if (awards.indexOf(awardId) === -1) return;
        matched += 1;
        var opt = document.createElement('option');
        opt.value = id;
        opt.textContent = row.label;
        if (String(current) === String(id)) opt.selected = true;
        examSel.appendChild(opt);
      });
    }
    if (emptyHint) emptyHint.style.display = (awardId > 0 && matched === 0) ? '' : 'none';
  }
  awardSel.addEventListener('change', refresh);
  refresh();
})();
</script>
</body>
</html>
<?php $conn->close(); $conn_wdb->close(); ?>
