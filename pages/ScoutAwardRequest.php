<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_scout();
ensure_award_request_schema($conn);
ensure_examiner_schema($conn);

$reg = (string) ($_SESSION['scout_reg_no'] ?? '');
$scout = award_request_fetch_scout($conn, $reg);
if (!$scout) {
    scout_sign_out();
    header('Location: ScoutLogin.php');
    exit();
}
$section = (string) ($scout['sc_Section'] ?? '');
$flash = flash_pull();
$error = '';
$rowErrors = [];
$kind = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? request_enum('request_kind', ['progress', 'proficiency'], 'progress')
    : request_enum('request_kind', ['progress', 'proficiency'], 'progress', 'GET');
$date = request_date('complete_date');
$itemId = request_int('item_id', 0);
$examinerId = request_int('examiner_id', 0);
$replaceId = request_int('replace_id', 0);
if ($replaceId <= 0) {
    $replaceId = request_int('edit', 0, 'GET');
}

if ($replaceId > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $editing = award_request_get($conn, $replaceId);
    if ($editing && ($editing['status'] ?? '') === 'returned' && award_request_owned_by_actor($editing) && !empty($editing['lines'][0])) {
        $line = $editing['lines'][0];
        $kind = (string) $editing['request_kind'];
        $date = (string) $line['complete_date'];
        $itemId = (int) $line['item_id'];
        $examinerId = (int) $line['examiner_id'];
    } else {
        $replaceId = 0;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('scout-award-request', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $groupId = (int) ($scout['wdb_group_id'] ?? 0);
        $result = award_request_submit($conn, [
            'request_kind' => $kind,
            'section_name' => $section,
            'source' => 'scout',
            'requester_label' => trim((string) ($scout['sc_firstName'] ?? '') . ' ' . (string) ($scout['sc_lastName'] ?? '')),
            'group_name' => (string) ($scout['sc_Group'] ?? ''),
            'wdb_group_id' => $groupId,
        ], [[
            'reg' => $reg,
            'date' => $date,
            'item_id' => $itemId,
            'examiner_id' => $examinerId,
        ]], $replaceId);
        if (!empty($result['ok'])) {
            flash_set('success', 'Request ' . $result['reference'] . ' submitted. You can print it now.');
            header('Location: AwardRequestPrint.php?id=' . (int) $result['id']);
            exit();
        }
        $error = $result['error'] ?? 'Could not submit the request.';
        $rowErrors = $result['errors'] ?? [];
    }
}

$badges = award_request_catalog($conn, $kind, $section);
if ($kind === 'progress') {
    $allowed = array_flip(award_request_eligible_progress_ids($conn, $reg, $section));
    $badges = array_values(array_filter($badges, static fn (array $b): bool => isset($allowed[(int) $b['id']])));
} else {
    $badges = array_values(array_filter($badges, static function (array $b) use ($conn, $reg): bool {
        return !scout_already_has_named($conn, 'scoutprof', 'scpr_Name', $reg, (string) $b['name']);
    }));
}
$examiners = award_request_examiner_map($conn, $kind, $badges);
$age = ($date !== '' && valid_date($date)) ? age_at_date((string) ($scout['sc_DOB'] ?? ''), $date) : '';
$mine = award_request_list($conn, 'scout');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Request a badge</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-scout">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4" style="max-width:820px;">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('badge-check', 'ks-icon', 20); ?> Request a badge</h2>
            <p class="lede">This request is only for your own record, <?php echo h(trim((string) $scout['sc_firstName'] . ' ' . (string) $scout['sc_lastName'])); ?>. Progress awards follow your pathway. The Badge Secretary approves it before it is added to your profile.</p>
        </div>
    </div>
    <?php render_flash($flash); ?>
    <?php if ($error !== ''): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>
    <?php if ($rowErrors): ?>
        <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($rowErrors as $rowError): ?><li><?php echo h($rowError['message']); ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <form method="get" class="ks-sheet mb-3 row g-3 align-items-end">
        <div class="col-md-6">
            <label class="form-label" for="request_kind">Award type</label>
            <select class="form-select" id="request_kind" name="request_kind" onchange="this.form.submit()">
                <option value="progress"<?php echo $kind === 'progress' ? ' selected' : ''; ?>>Progress award</option>
                <option value="proficiency"<?php echo $kind === 'proficiency' ? ' selected' : ''; ?>>Proficiency badge</option>
            </select>
        </div>
        <div class="col-md-6">
            <p class="hint mb-0">Section: <strong><?php echo h($section); ?></strong></p>
        </div>
    </form>

    <form method="post" class="ks-sheet mb-4">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="request_kind" value="<?php echo h($kind); ?>">
        <input type="hidden" name="replace_id" value="<?php echo (int) ($replaceId > 0 ? $replaceId : 0); ?>">
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label" for="complete_date">Completed date</label>
                <input type="date" class="form-control" id="complete_date" name="complete_date" required value="<?php echo h($date); ?>" data-dob="<?php echo h(date_input_value($scout['sc_DOB'] ?? '')); ?>">
            </div>
            <div class="col-md-8">
                <label class="form-label">Age on that date</label>
                <p class="form-control-plaintext mb-0" id="age_preview"><?php echo h($age !== '' ? $age : 'Choose a completed date.'); ?></p>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="item_id"><?php echo $kind === 'progress' ? 'Progress award' : 'Proficiency badge'; ?></label>
                <select class="form-select" id="item_id" name="item_id" required>
                    <option value="">Choose…</option>
                    <?php foreach ($badges as $b): ?>
                        <option value="<?php echo (int) $b['id']; ?>"<?php echo (int) $b['id'] === $itemId ? ' selected' : ''; ?>><?php echo h($b['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (!$badges): ?><p class="hint">Nothing in your section is open for this type of request.</p><?php endif; ?>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="examiner_id">Badge examiner</label>
                <select class="form-select" id="examiner_id" name="examiner_id" required>
                    <option value="">Choose a badge first…</option>
                </select>
            </div>
        </div>
        <button class="btn btn-primary mt-3" type="submit">Submit request</button>
    </form>

    <div class="ks-sheet p-0">
        <h3 class="p-3 mb-0">Your requests</h3>
        <table class="table table-sm mb-0">
            <thead><tr><th>Reference</th><th>Type</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php if (!$mine): ?>
                <tr><td colspan="4">No requests yet.</td></tr>
            <?php else: foreach ($mine as $row): ?>
                <tr>
                    <td><?php echo h($row['reference_no']); ?></td>
                    <td><?php echo h($row['request_kind'] === 'progress' ? 'Progress' : 'Proficiency'); ?></td>
                    <td><?php echo h(ucfirst((string) $row['status'])); ?><?php if ($row['status'] === 'returned' && $row['secretary_note'] !== ''): ?><br><small><?php echo h($row['secretary_note']); ?></small><?php endif; ?></td>
                    <td class="text-nowrap">
                        <a class="btn btn-sm btn-secondary" href="AwardRequestPrint.php?id=<?php echo (int) $row['id']; ?>">Print</a>
                        <?php if ($row['status'] === 'returned'): ?><a class="btn btn-sm btn-primary" href="ScoutAwardRequest.php?edit=<?php echo (int) $row['id']; ?>">Correct</a><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<script>
(function () {
  var map = <?php echo json_encode($examiners, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
  var badge = document.getElementById('item_id');
  var exam = document.getElementById('examiner_id');
  var date = document.getElementById('complete_date');
  var age = document.getElementById('age_preview');
  var selected = <?php echo json_encode($examinerId); ?>;
  function fill() {
    var list = map[badge.value] || [];
    exam.innerHTML = '<option value="">Choose examiner…</option>';
    list.forEach(function (ex) {
      var opt = document.createElement('option');
      opt.value = String(ex.id);
      opt.textContent = ex.label;
      if (String(ex.id) === String(selected)) opt.selected = true;
      exam.appendChild(opt);
    });
  }
  function ageText(dob, on) {
    if (!dob || !on) return '';
    var a = new Date(dob + 'T00:00:00');
    var b = new Date(on + 'T00:00:00');
    if (isNaN(a.getTime()) || isNaN(b.getTime()) || b < a) return '';
    var y = b.getFullYear() - a.getFullYear();
    var m = b.getMonth() - a.getMonth();
    var d = b.getDate() - a.getDate();
    if (d < 0) { m -= 1; d += new Date(b.getFullYear(), b.getMonth(), 0).getDate(); }
    if (m < 0) { y -= 1; m += 12; }
    return y + ' Years ' + m + ' Months ' + d + ' Days';
  }
  if (badge) badge.addEventListener('change', function () { selected = ''; fill(); });
  if (date && age) date.addEventListener('change', function () {
    age.textContent = ageText(date.getAttribute('data-dob'), date.value) || 'Choose a completed date on or after the birthday.';
  });
  fill();
})();
</script>
</body>
</html>
<?php
$conn->close();
if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); }
