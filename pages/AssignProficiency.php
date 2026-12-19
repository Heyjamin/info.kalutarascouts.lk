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
$examiners = $profId > 0 ? fetch_examiners_for_proficiency($conn, $profId) : [];
$examinerMap = [];
foreach (fetch_registered_examiners($conn, true) as $ex) {
    $pids = fetch_examiner_proficiency_ids($conn, (int) $ex['id']);
    if (!$pids) {
        continue;
    }
    $examinerMap[(int) $ex['id']] = [
        'label' => examiner_option_label($ex),
        'profs' => $pids,
    ];
}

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
            $error = 'Enter a valid passed date.';
        }
        if ($error === '' && $profId <= 0) {
            $error = 'Choose a proficiency badge.';
        }
        $exam = $error === '' ? examiner_bind_payload($conn, $examinerId) : null;
        if ($error === '' && !$exam) {
            $error = 'Choose a badge examiner who can pass this proficiency badge.';
        }
        if ($error === '' && $exam && !examiner_is_eligible_for_proficiency($conn, (int) $exam['examiner_id'], $profId)) {
            $error = 'That examiner is not allowed to pass the selected proficiency badge.';
        }
        $examiners = $profId > 0 ? fetch_examiners_for_proficiency($conn, $profId) : [];
        $check = $error !== '' ? ['error' => $error, 'scout' => [], 'item' => [], 'age' => '', 'age_years' => null] : validate_proficiency_assignment($conn, $reg, $profId, $date);
        if ($check['error'] !== null) {
            $error = $check['error'];
            $scout = $check['scout'] ?: $scout;
        } else {
            $name = upper_text($check['item']['scf_Name'] ?? '');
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
            $error = 'The proficiency badge could not be saved. Try again.';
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
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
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
            <h2><?php echo ks_icon('badge-check', 'ks-icon', 20); ?> Assign proficiency badge</h2>
            <p class="lede">A scout can receive only one proficiency badge in any 7-day week. Age is years and months, checked from the birthday on the passed date, and the badge must be passed by a registered Scout Leader or District Officer.</p>
        </div>
        <div class="ks-page-actions">
            <a href="BadgeExaminers.php" class="btn btn-secondary"><?php echo ks_icon('user-cog', 'ks-icon', 16); ?> Badge examiners</a>
            <a href="Proficiencies.php" class="btn btn-secondary"><?php echo ks_icon('sparkles', 'ks-icon', 16); ?> Catalogue</a>
        </div>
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
                        $label = upper_text($row['scf_Name'] ?? '') . ' · ' . render_row_age_range($row);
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
                    <option value=""><?php echo $profId > 0 ? 'Select eligible examiner…' : 'Select a badge first…'; ?></option>
                    <?php foreach ($examiners as $ex): ?>
                        <option value="<?php echo (int) $ex['id']; ?>" <?php echo $examinerId === (int) $ex['id'] ? 'selected' : ''; ?>>
                            <?php echo h(examiner_option_label($ex)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="hint">Only examiners linked to the selected proficiency badge are listed.</p>
                <p class="hint" id="assign_examiner_empty" style="<?php echo ($profId > 0 && !$examiners) ? '' : 'display:none;'; ?>">
                    No eligible examiners for this badge. <a href="BadgeExaminers.php">Assign badges on examiner details</a>.
                </p>
            </div>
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
  var emptyHint = document.getElementById('assign_examiner_empty');
  if (!profSel || !examSel) return;
  var map = <?php echo json_encode($examinerMap, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP) ?: '{}'; ?>;
  function refresh() {
    var profId = parseInt(profSel.value || '0', 10);
    var current = examSel.value;
    var items = [{ value: '', label: profId > 0 ? 'Select eligible examiner…' : 'Select a badge first…' }];
    if (profId > 0) {
      Object.keys(map).forEach(function (id) {
        var row = map[id];
        var profs = (row.profs || []).map(Number);
        if (profs.indexOf(profId) === -1) return;
        items.push({ value: id, label: row.label });
      });
    }
    // Goes through Tom Select when the list is enhanced, otherwise edits the native options.
    window.ksSetSelectOptions(examSel, items, current);
    if (emptyHint) emptyHint.style.display = (profId > 0 && items.length === 1) ? '' : 'none';
  }
  profSel.addEventListener('change', refresh);
  refresh();
})();
</script>
</body>
</html>
<?php $conn->close(); $conn_wdb->close(); ?>
