<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_writer($conn);

$flash = flash_pull();
$error = '';
$reg = request_string('sc_RegNo', 80);
if ($reg === '') {
    $reg = request_string('reg', 80, 'GET');
}
$profId = request_int('scf_Id', 0);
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

$catalog = fetch_proficiency_catalog($conn);
ensure_examiner_schema($conn);
$examinerId = request_int('examiner_id', 0);
$examiners = $profId > 0
    ? fetch_examiners_for_proficiency($conn, $profId)
    : fetch_registered_examiners($conn, true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('assign-proficiency', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $reg = request_string('sc_RegNo', 80);
        $profId = request_int('scf_Id', 0);
        $examinerId = request_int('examiner_id', 0);
        $dateRaw = request_string('CompleteDate', 10);
        $date = request_date('CompleteDate');
        if ($dateRaw !== '' && $date === '') {
            $error = 'Passed date is invalid.';
        }
        $exam = $error === '' ? examiner_bind_payload($conn, $examinerId) : null;
        if ($error === '' && !$exam) {
            $error = 'Select a registered badge examiner (Scout Leader or District Officer).';
        }
        if ($error === '' && $exam && $profId > 0) {
            $eligible = fetch_examiners_for_proficiency($conn, $profId);
            $eligibleIds = array_map(static fn ($row) => (int) $row['id'], $eligible);
            if (!in_array((int) $exam['examiner_id'], $eligibleIds, true)) {
                $error = 'That examiner is not eligible to assess the selected proficiency badge.';
            }
        }
        $check = $error !== '' ? ['error' => $error, 'scout' => [], 'item' => [], 'age' => '', 'age_years' => null] : validate_proficiency_assignment($conn, $reg, $profId, $date);
        if ($check['error'] !== null) {
            $error = $check['error'];
            $scout = $check['scout'] ?: $scout;
        } else {
            $name = (string) $check['item']['scf_Name'];
            $age = $check['age'];
            $years = $check['age_years'];
            $yearsSql = $years === null ? '' : number_format($years, 2, '.', '');
            $by = current_username();
            $exId = (int) $exam['examiner_id'];
            $exLeader = (int) $exam['examiner_leader_id'];
            $exName = $exam['examiner_name'];
            $exPos = $exam['examiner_position'];
            $exWarrant = $exam['examiner_warrant'];
            if (column_exists($conn, 'scoutprof', 'examiner_id')) {
                $stmt = $conn->prepare('INSERT INTO scoutprof (sc_RegNo, scpr_Name, CompleteDate, age, age_years, recorded_by, examiner_id, examiner_leader_id, examiner_name, examiner_position, examiner_warrant)
                    VALUES (?,?,?,?,NULLIF(?, \'\'),?,?,?,?,?,?)');
                $stmt->bind_param('ssssssiisss', $reg, $name, $date, $age, $yearsSql, $by, $exId, $exLeader, $exName, $exPos, $exWarrant);
            } elseif (column_exists($conn, 'scoutprof', 'age_years') && column_exists($conn, 'scoutprof', 'recorded_by')) {
                $stmt = $conn->prepare('INSERT INTO scoutprof (sc_RegNo, scpr_Name, CompleteDate, age, age_years, recorded_by) VALUES (?,?,?,?,NULLIF(?, \'\'),?)');
                $stmt->bind_param('ssssss', $reg, $name, $date, $age, $yearsSql, $by);
            } else {
                $stmt = $conn->prepare('INSERT INTO scoutprof (sc_RegNo, scpr_Name, CompleteDate, age) VALUES (?,?,?,?)');
                $stmt->bind_param('ssss', $reg, $name, $date, $age);
            }
            if ($stmt && $stmt->execute()) {
                log_scout_activity($conn, $reg, 'prof.add', 'Proficiency assigned: ' . $name . ' (examiner: ' . $exName . ')', [
                    'passed' => $date,
                    'age' => $age,
                    'examiner' => $exName,
                    'examiner_position' => $exPos,
                ]);
                flash_set('success', 'Proficiency badge recorded with examiner ' . $exName . '.');
                header('Location: ScoutReport.php?reg=' . urlencode($reg));
                exit();
            }
            $error = 'Could not assign the proficiency badge.';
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
    <title>Assign proficiency</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4" style="max-width:760px;">
    <div class="ks-page-head">
        <div>
            <h2>Assign proficiency badge</h2>
            <p class="lede">A scout can receive only one proficiency badge in any 7-day week, inside that badge's age range, and only when passed by a registered Scout Leader or District Officer.</p>
        </div>
        <div>
            <a href="BadgeExaminers.php" class="btn btn-secondary">Badge examiners</a>
            <a href="Proficiencies.php" class="btn btn-secondary">Catalogue</a>
        </div>
    </div>
    <?php render_flash($flash); ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>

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
            <p><strong><?php echo h(trim($scout['sc_firstName'] . ' ' . $scout['sc_lastName'])); ?></strong>
                · <?php echo h($scout['sc_RegNo']); ?>
                · <span class="pill"><?php echo h($scout['sc_Section'] ?? ''); ?></span></p>
            <div class="mb-3">
                <label class="form-label">Proficiency badge *</label>
                <select class="form-select" name="scf_Id" id="assign_prof_id" required>
                    <option value="">Select a badge in this section…</option>
                    <?php foreach ($catalog as $row):
                        if ((int) ($row['is_active'] ?? 1) !== 1) {
                            continue;
                        }
                        if (!sections_match((string) ($scout['sc_Section'] ?? ''), (string) ($row['Section'] ?? ''))) {
                            continue;
                        }
                        $label = $row['scf_Name'] . ' · ' . render_age_range($row['age_min_years'] ?? '', $row['age_max_years'] ?? '');
                    ?>
                        <option value="<?php echo (int) $row['scf_Id']; ?>" <?php echo $profId === (int) $row['scf_Id'] ? 'selected' : ''; ?>><?php echo h($label); ?></option>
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
                    <option value="">Select Scout Leader / District Officer…</option>
                    <?php
                    $examinerMap = [];
                    foreach (fetch_registered_examiners($conn, true) as $ex) {
                        $examinerMap[(int) $ex['id']] = [
                            'label' => examiner_option_label($ex),
                            'profs' => fetch_examiner_proficiency_ids($conn, (int) $ex['id']),
                        ];
                    }
                    foreach ($examiners as $ex):
                    ?>
                        <option value="<?php echo (int) $ex['id']; ?>" <?php echo $examinerId === (int) $ex['id'] ? 'selected' : ''; ?>>
                            <?php echo h(examiner_option_label($ex)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="hint">List filters to examiners eligible for the selected badge when eligibility is configured.</p>
                <?php if (!$examiners): ?>
                    <p class="hint">No eligible examiners. <a href="BadgeExaminers.php">Register or update examiner badges</a>.</p>
                <?php endif; ?>
            </div>
            <div class="form-security"><?php echo turnstile_widget('assign-proficiency'); ?></div>
            <div class="ks-auth-actions">
                <button class="btn btn-primary" type="submit">Record badge</button>
                <a class="btn btn-secondary" href="AssignAward.php?reg=<?php echo urlencode($scout['sc_RegNo']); ?>">Assign award</a>
            </div>
        </form>
    <?php endif; ?>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<script>
(function () {
  var profSel = document.getElementById('assign_prof_id');
  var examSel = document.getElementById('assign_examiner_id');
  if (!profSel || !examSel) return;
  var map = <?php echo json_encode($examinerMap ?? [], JSON_UNESCAPED_UNICODE); ?>;
  var anyLinked = Object.keys(map).some(function (id) {
    return (map[id].profs || []).length > 0;
  });
  function refresh() {
    var profId = parseInt(profSel.value || '0', 10);
    var current = examSel.value;
    examSel.innerHTML = '';
    var blank = document.createElement('option');
    blank.value = '';
    blank.textContent = 'Select Scout Leader / District Officer…';
    examSel.appendChild(blank);
    Object.keys(map).forEach(function (id) {
      var row = map[id];
      var profs = row.profs || [];
      var ok = !anyLinked || !profs.length || !profId || profs.indexOf(profId) !== -1;
      if (!ok) return;
      var opt = document.createElement('option');
      opt.value = id;
      opt.textContent = row.label;
      if (String(current) === String(id)) opt.selected = true;
      examSel.appendChild(opt);
    });
  }
  profSel.addEventListener('change', refresh);
  refresh();
})();
</script>
</body>
</html>
<?php $conn->close(); $conn_wdb->close(); ?>
