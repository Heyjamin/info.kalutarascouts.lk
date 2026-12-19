<?php
require_once __DIR__ . '/../includes/bootstrap.php';

// Correct or remove a recorded award / proficiency badge.
// Badge Secretary and district-level writers only. Leaders and scouts can never reach this page.
require_progress_editor();
ensure_programme_schema($conn);
ensure_examiner_schema($conn);

$kind = request_enum('type', ['award', 'proficiency'], '', 'GET');
if ($kind === '') {
    $kind = request_enum('type', ['award', 'proficiency'], '');
}
$recordId = request_int('id', 0, 'GET');
if ($recordId <= 0) {
    $recordId = request_int('id', 0);
}

$isAward = $kind === 'award';
$table = $isAward ? 'scoutaward' : 'scoutprof';
$idCol = $isAward ? 'scaw_Id' : 'scpr_Id';
$nameCol = $isAward ? 'sca_Name' : 'scpr_Name';
$kindLabel = $isAward ? 'award' : 'proficiency badge';

$record = null;
$scout = null;
if ($kind !== '' && $recordId > 0) {
    $stmt = $conn->prepare("SELECT * FROM `$table` WHERE `$idCol` = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('i', $recordId);
        $stmt->execute();
        $record = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
}
if (!$record) {
    flash_set('danger', 'That record was not found.');
    header('Location: Scout.php');
    exit();
}
$reg = (string) ($record['sc_RegNo'] ?? '');
$s = $conn->prepare('SELECT * FROM scout WHERE sc_RegNo = ? LIMIT 1');
$s->bind_param('s', $reg);
$s->execute();
$scout = $s->get_result()->fetch_assoc();
$s->close();
$badgeName = (string) ($record[$nameCol] ?? '');

// Catalogue item id (to find the examiners allowed to pass it).
$itemId = 0;
if ($isAward) {
    $q = $conn->prepare('SELECT sca_Id FROM sc_award WHERE sca_Name = ? LIMIT 1');
} else {
    $q = $conn->prepare('SELECT scf_Id FROM sc_profeciency WHERE scf_Name = ? LIMIT 1');
}
if ($q) {
    $q->bind_param('s', $badgeName);
    $q->execute();
    $q->bind_result($foundId);
    if ($q->fetch()) {
        $itemId = (int) $foundId;
    }
    $q->close();
}
$examiners = $itemId > 0 ? ($isAward ? fetch_examiners_for_award($conn, $itemId) : fetch_examiners_for_proficiency($conn, $itemId)) : [];

$error = '';
$date = date_input_value($record['CompleteDate'] ?? '');
$examinerId = 0;
$back = 'ScoutReport.php?reg=' . urlencode($reg);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    $do = request_enum('do', ['save', 'remove'], '');
    if (!form_guard('edit-progress', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($do === 'remove') {
        $del = $conn->prepare("DELETE FROM `$table` WHERE `$idCol` = ? LIMIT 1");
        $ok = false;
        if ($del) {
            $del->bind_param('i', $recordId);
            $ok = $del->execute();
            $del->close();
        }
        if ($ok) {
            if ($isAward) {
                $hi = $conn->prepare('SELECT sca_Name FROM scoutaward WHERE sc_RegNo = ? ORDER BY CompleteDate DESC, scaw_Id DESC LIMIT 1');
                $highest = '';
                if ($hi) {
                    $hi->bind_param('s', $reg);
                    $hi->execute();
                    $hi->bind_result($hn);
                    if ($hi->fetch()) {
                        $highest = (string) $hn;
                    }
                    $hi->close();
                }
                $by = current_username();
                $up = $conn->prepare('UPDATE scout SET sc_highestAwd = ?, sc_updatedBy = ? WHERE sc_RegNo = ?');
                if ($up) {
                    $up->bind_param('sss', $highest, $by, $reg);
                    $up->execute();
                    $up->close();
                }
            }
            log_scout_activity($conn, $reg, $isAward ? 'award.remove' : 'proficiency.remove', 'Removed ' . $kindLabel . ': ' . $badgeName, [
                'record_id' => $recordId,
                'passed' => (string) ($record['CompleteDate'] ?? ''),
                'examiner' => (string) ($record['examiner_name'] ?? ''),
            ]);
            flash_set('success', ucfirst($kindLabel) . ' removed from the scout record.');
            header('Location: ' . $back);
            exit();
        }
        $error = 'The record could not be removed.';
    } else {
        $dateRaw = request_string('CompleteDate', 10);
        $date = request_date('CompleteDate');
        $examinerId = request_int('examiner_id', 0);
        $exam = null;
        if ($date === '' || $dateRaw === '') {
            $error = 'Enter a valid passed date.';
            $date = $dateRaw;
        } elseif ($date > date('Y-m-d')) {
            $error = 'The passed date cannot be in the future.';
        } elseif (!empty($scout['sc_DOB']) && strpos((string) $scout['sc_DOB'], '0000') !== 0 && $date < substr((string) $scout['sc_DOB'], 0, 10)) {
            $error = 'The passed date is before the scout was born.';
        }
        if ($error === '' && $examinerId > 0) {
            $eligible = $isAward
                ? examiner_is_eligible_for_award($conn, $examinerId, $itemId)
                : examiner_is_eligible_for_proficiency($conn, $examinerId, $itemId);
            $exam = $eligible ? examiner_bind_payload($conn, $examinerId) : null;
            if (!$exam) {
                $error = 'That examiner is not allowed to pass this ' . $kindLabel . '.';
            }
        }
        if ($error === '') {
            $age = age_at_date((string) ($scout['sc_DOB'] ?? ''), $date);
            $years = age_years_at((string) ($scout['sc_DOB'] ?? ''), $date);
            $yearsSql = $years === null ? '' : number_format($years, 2, '.', '');
            $by = current_username();
            $sets = ['CompleteDate = ?', 'age = ?'];
            $types = 'ss';
            $vals = [$date, $age];
            if (column_exists($conn, $table, 'age_years')) {
                $sets[] = "age_years = NULLIF(?, '')";
                $types .= 's';
                $vals[] = $yearsSql;
            }
            if (column_exists($conn, $table, 'recorded_by')) {
                $sets[] = 'recorded_by = ?';
                $types .= 's';
                $vals[] = $by;
            }
            if ($exam && column_exists($conn, $table, 'examiner_id')) {
                $sets[] = 'examiner_id = ?, examiner_leader_id = ?, examiner_name = ?, examiner_position = ?, examiner_warrant = ?';
                $types .= 'iisss';
                array_push($vals, (int) $exam['examiner_id'], (int) $exam['examiner_leader_id'], $exam['examiner_name'], $exam['examiner_position'], $exam['examiner_warrant']);
            }
            $types .= 'i';
            $vals[] = $recordId;
            $up = $conn->prepare("UPDATE `$table` SET " . implode(', ', $sets) . " WHERE `$idCol` = ? LIMIT 1");
            if ($up) {
                $up->bind_param($types, ...$vals);
            }
            if ($up && $up->execute()) {
                $up->close();
                log_scout_activity($conn, $reg, $isAward ? 'award.edit' : 'proficiency.edit', 'Updated ' . $kindLabel . ': ' . $badgeName, [
                    'record_id' => $recordId,
                    'passed' => $date,
                    'examiner' => $exam['examiner_name'] ?? ($record['examiner_name'] ?? null),
                    'previous_passed' => (string) ($record['CompleteDate'] ?? ''),
                    'previous_examiner' => (string) ($record['examiner_name'] ?? ''),
                ]);
                flash_set('success', ucfirst($kindLabel) . ' record updated.');
                header('Location: ' . $back);
                exit();
            }
            $error = 'The record could not be updated.';
        }
    }
}

$currentExaminer = trim((string) ($record['examiner_name'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit <?php echo h($kindLabel); ?> record</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4" style="max-width:720px;">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('pen-line', 'ks-icon', 20); ?> Edit <?php echo h($kindLabel); ?> record</h2>
            <p class="lede"><?php echo h_upper($badgeName); ?> · <?php echo h_upper(trim(($scout['sc_firstName'] ?? '') . ' ' . ($scout['sc_lastName'] ?? ''))); ?> · <?php echo h($reg); ?></p>
        </div>
        <a class="btn btn-secondary" href="<?php echo h($back); ?>"><?php echo ks_icon('arrow-left', 'ks-icon', 16); ?> Back to report</a>
    </div>
    <?php if ($error !== ''): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>
    <form method="post" class="ks-sheet">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="type" value="<?php echo h($kind); ?>">
        <input type="hidden" name="id" value="<?php echo (int) $recordId; ?>">
        <div class="mb-3">
            <label class="form-label">Passed date *</label>
            <input type="date" class="form-control" name="CompleteDate" value="<?php echo h($date); ?>" required>
        </div>
        <div class="mb-3">
            <label class="form-label">Badge examiner</label>
            <select class="form-select" name="examiner_id">
                <option value="0">Keep current<?php echo $currentExaminer !== '' ? ': ' . h_upper($currentExaminer) : ''; ?></option>
                <?php foreach ($examiners as $ex): ?>
                    <option value="<?php echo (int) $ex['id']; ?>" <?php echo $examinerId === (int) $ex['id'] ? 'selected' : ''; ?>><?php echo h(examiner_option_label($ex)); ?></option>
                <?php endforeach; ?>
            </select>
            <p class="hint">Only examiners allowed to pass this <?php echo h($kindLabel); ?> are listed. Add more on the Badge examiners page.</p>
        </div>
        <div class="ks-auth-actions">
            <button class="btn btn-primary" type="submit" name="do" value="save">Save changes</button>
            <button class="btn btn-outline-danger" type="submit" name="do" value="remove" data-ks-confirm="Remove this <?php echo h($kindLabel); ?> from the scout record?" data-ks-confirm-detail="This cannot be undone." data-ks-confirm-danger="1">Remove from record</button>
        </div>
    </form>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php
$conn->close();
$conn_wdb->close();
