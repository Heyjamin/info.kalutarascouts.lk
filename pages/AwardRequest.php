<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_award_leader();
ensure_award_request_schema($conn);
ensure_examiner_schema($conn);

$flash = flash_pull();
$error = '';
$rowErrors = [];
$sections = award_request_leader_sections($conn);
$kind = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? request_enum('request_kind', ['progress', 'proficiency'], 'progress')
    : request_enum('request_kind', ['progress', 'proficiency'], 'progress', 'GET');
$section = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? request_string('section_name', 40)
    : request_string('section_name', 40, 'GET');
if ($section === '' && $sections) {
    $section = $sections[0];
}
$replaceId = $_SERVER['REQUEST_METHOD'] === 'POST' ? request_int('replace_id', 0) : request_int('edit', 0, 'GET');
$postedLines = [];

if ($replaceId > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $editing = award_request_get($conn, $replaceId);
    if ($editing && ($editing['status'] ?? '') === 'returned' && award_request_owned_by_actor($editing)) {
        $kind = (string) $editing['request_kind'];
        $section = (string) $editing['section_name'];
        foreach ($editing['lines'] as $line) {
            $postedLines[] = [
                'reg' => (string) $line['sc_reg_no'],
                'date' => (string) $line['complete_date'],
                'item_id' => (int) $line['item_id'],
                'examiner_id' => (int) $line['examiner_id'],
            ];
        }
    } else {
        $replaceId = 0;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    $regs = $_POST['reg'] ?? [];
    $dates = $_POST['complete_date'] ?? [];
    $items = $_POST['item_id'] ?? [];
    $exams = $_POST['examiner_id'] ?? [];
    if (is_array($regs)) {
        foreach ($regs as $i => $reg) {
            $reg = trim((string) $reg);
            $date = trim((string) ($dates[$i] ?? ''));
            $itemId = (int) ($items[$i] ?? 0);
            $examId = (int) ($exams[$i] ?? 0);
            if ($reg === '' && $date === '' && $itemId <= 0 && $examId <= 0) {
                continue;
            }
            $postedLines[] = ['reg' => $reg, 'date' => $date, 'item_id' => $itemId, 'examiner_id' => $examId];
        }
    }
    if (!form_guard('award-request', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif (!award_request_section_allowed($conn, $section)) {
        $error = 'Choose a section in your Scout group.';
    } else {
        $acc = staff_access();
        $adminRequester = function_exists('access_is_portal_admin') && access_is_portal_admin();
        $result = award_request_submit($conn, [
            'request_kind' => $kind,
            'section_name' => $section,
            'source' => 'leader',
            'requester_label' => current_username(),
            'group_name' => $adminRequester ? '' : (string) ($acc['group_names'][0] ?? ''),
            'wdb_group_id' => $adminRequester ? 0 : (int) ($acc['group_ids'][0] ?? 0),
        ], $postedLines, $replaceId);
        if (!empty($result['ok'])) {
            flash_set('success', 'Request ' . $result['reference'] . ' submitted. You can print it now.');
            header('Location: AwardRequestPrint.php?id=' . (int) $result['id']);
            exit();
        }
        $error = $result['error'] ?? 'Could not submit the request.';
        $rowErrors = $result['errors'] ?? [];
    }
}

$ready = $section !== '' && award_request_section_allowed($conn, $section);
$scouts = $ready ? award_request_group_scouts($conn, $section) : [];
$badges = $ready ? award_request_catalog($conn, $kind, $section) : [];
$examiners = $ready ? award_request_examiner_map($conn, $kind, $badges) : [];
$scoutJson = [];
foreach ($scouts as $s) {
    $name = trim((string) $s['sc_firstName'] . ' ' . (string) $s['sc_lastName']);
    $reg = (string) $s['sc_RegNo'];
    $group = trim((string) ($s['sc_Group'] ?? ''));
    $scoutSection = trim((string) ($s['sc_Section'] ?? ''));
    $label = $name . ' · ' . $reg;
    if ($group !== '') {
        $label .= ' · ' . $group;
    }
    if ($scoutSection !== '') {
        $label .= ' · ' . $scoutSection;
    }
    $scoutJson[] = [
        'reg' => $reg,
        'name' => $name,
        'dob' => date_input_value($s['sc_DOB'] ?? ''),
        'group' => $group,
        'section' => $scoutSection,
        'label' => $label,
    ];
}
$badgeJson = [];
foreach ($badges as $b) {
    $badgeJson[] = ['id' => (int) $b['id'], 'name' => (string) $b['name']];
}
$mine = award_request_list($conn, 'leader');
$isAdminRequester = function_exists('access_is_portal_admin') && access_is_portal_admin();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Award request</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('badge-check', 'ks-icon', 20); ?> Award request</h2>
            <p class="lede"><?php echo $isAdminRequester
                ? 'Choose the award type and section, then add any active scout in that section. The list covers every Scout group. Age and pathway checks run before the request is saved.'
                : 'Choose the award type and section, then add scouts from your own Scout group. Age and pathway checks run before the request is saved.'; ?></p>
        </div>
    </div>
    <?php render_flash($flash); ?>
    <?php if ($error !== ''): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>
    <?php if ($rowErrors): ?>
        <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($rowErrors as $rowError): ?><li><?php echo h($rowError['message']); ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <form method="get" class="ks-sheet award-request-filters mb-3">
        <div>
            <label class="form-label" for="request_kind">Award type</label>
            <select class="form-select" id="request_kind" name="request_kind">
                <option value="progress"<?php echo $kind === 'progress' ? ' selected' : ''; ?>>Progress award</option>
                <option value="proficiency"<?php echo $kind === 'proficiency' ? ' selected' : ''; ?>>Proficiency badge</option>
            </select>
        </div>
        <div>
            <label class="form-label" for="section_name">Section</label>
            <select class="form-select" id="section_name" name="section_name">
                <?php foreach ($sections as $sec): ?>
                    <option value="<?php echo h($sec); ?>"<?php echo strcasecmp($sec, $section) === 0 ? ' selected' : ''; ?>><?php echo h($sec); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="btn btn-secondary" type="submit">Show scouts</button>
    </form>

    <?php if (!$sections): ?>
        <div class="alert alert-warning"><?php echo $isAdminRequester
            ? 'There are no active scouts to request for.'
            : 'Your sign-in is not linked to a Scout group, so there are no scouts to request for.'; ?></div>
    <?php elseif ($ready): ?>
        <form method="post" class="ks-sheet mb-4" id="award-request-form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="request_kind" value="<?php echo h($kind); ?>">
            <input type="hidden" name="section_name" value="<?php echo h($section); ?>">
            <input type="hidden" name="replace_id" value="<?php echo (int) $replaceId; ?>">
            <div class="award-request-add mb-3">
                <div>
                    <label class="form-label" for="scout_pick"><?php echo $isAdminRequester ? 'Add a scout from any group' : 'Add a scout from your group'; ?></label>
                    <select class="form-select" id="scout_pick">
                        <option value=""><?php echo $scoutJson ? 'Choose a scout…' : 'No scouts in this section'; ?></option>
                        <?php foreach ($scoutJson as $s): ?>
                            <option value="<?php echo h($s['reg']); ?>"><?php echo h($s['label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="btn btn-secondary" type="button" id="add_scout">Add to request</button>
                <p class="hint award-request-add-note"><?php echo $isAdminRequester
                    ? count($scoutJson) . ' active scouts in ' . $section . ', from every Scout group. Each name shows the group and section.'
                    : count($scoutJson) . ' scouts in your Scout group for ' . $section . '.'; ?></p>
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 award-request-table" id="request_table">
                    <thead>
                    <tr>
                        <th>Scout</th>
                        <th>Completed date</th>
                        <th>Age</th>
                        <th><?php echo $kind === 'progress' ? 'Progress award' : 'Proficiency badge'; ?></th>
                        <th>Badge examiner</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
            <p class="hint mt-2">Age is calculated from the completed date and the scout’s birthday. The examiner list is the examiners allowed for the badge you select.</p>
            <button class="btn btn-primary mt-3" type="submit">Submit request</button>
        </form>
    <?php endif; ?>

    <div class="ks-sheet p-0 award-request-history">
        <h3 class="award-request-history-title">Your requests</h3>
        <div class="table-responsive">
        <table class="table table-striped mb-0">
            <thead><tr><th>Reference</th><th>Type</th><th>Section</th><th>Status</th><th>Submitted</th><th></th></tr></thead>
            <tbody>
            <?php if (!$mine): ?>
                <tr><td colspan="6">No requests yet.</td></tr>
            <?php else: foreach ($mine as $row): ?>
                <tr>
                    <td><?php echo h($row['reference_no']); ?></td>
                    <td><?php echo h($row['request_kind'] === 'progress' ? 'Progress' : 'Proficiency'); ?></td>
                    <td><?php echo h($row['section_name']); ?></td>
                    <td><?php echo h(ucfirst((string) $row['status'])); ?></td>
                    <td><?php echo h((string) $row['submitted_at']); ?></td>
                    <td class="text-nowrap">
                        <a class="btn btn-sm btn-secondary" href="AwardRequestPrint.php?id=<?php echo (int) $row['id']; ?>">Print</a>
                        <?php if ($row['status'] === 'returned'): ?>
                            <a class="btn btn-sm btn-primary" href="AwardRequest.php?edit=<?php echo (int) $row['id']; ?>">Correct</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<script>
(function () {
  var scouts = <?php echo json_encode($scoutJson, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
  var badges = <?php echo json_encode($badgeJson, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
  var examiners = <?php echo json_encode($examiners, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
  var initial = <?php echo json_encode($postedLines, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
  var body = document.querySelector('#request_table tbody');
  var pick = document.getElementById('scout_pick');
  var addBtn = document.getElementById('add_scout');
  if (!body) return;
  function scoutByReg(reg) {
    return scouts.filter(function (s) { return s.reg === reg; })[0] || null;
  }
  function ageText(dob, on) {
    if (!dob || !on) return '';
    var a = new Date(dob + 'T00:00:00');
    var b = new Date(on + 'T00:00:00');
    if (isNaN(a.getTime()) || isNaN(b.getTime()) || b < a) return '';
    var y = b.getFullYear() - a.getFullYear();
    var m = b.getMonth() - a.getMonth();
    var d = b.getDate() - a.getDate();
    if (d < 0) {
      m -= 1;
      d += new Date(b.getFullYear(), b.getMonth(), 0).getDate();
    }
    if (m < 0) { y -= 1; m += 12; }
    return y + ' Years ' + m + ' Months ' + d + ' Days';
  }
  function fillExaminers(select, itemId, selected) {
    var list = examiners[String(itemId)] || examiners[itemId] || [];
    select.innerHTML = '<option value="">Choose examiner…</option>';
    list.forEach(function (ex) {
      var opt = document.createElement('option');
      opt.value = String(ex.id);
      opt.textContent = ex.label;
      if (String(ex.id) === String(selected)) opt.selected = true;
      select.appendChild(opt);
    });
  }
  function addRow(data) {
    data = data || {};
    var scout = scoutByReg(data.reg || '');
    if (!scout && data.reg) {
      scout = { reg: data.reg, name: data.reg, dob: '' };
    }
    if (!scout) return;
    var tr = document.createElement('tr');
    tr.innerHTML = '<td></td><td></td><td class="age-cell"></td><td></td><td></td><td></td>';
    var name = document.createElement('div');
    name.textContent = scout.label || (scout.name + ' · ' + scout.reg);
    var reg = document.createElement('input');
    reg.type = 'hidden';
    reg.name = 'reg[]';
    reg.value = scout.reg;
    tr.cells[0].appendChild(name);
    tr.cells[0].appendChild(reg);
    var date = document.createElement('input');
    date.type = 'date';
    date.className = 'form-control';
    date.name = 'complete_date[]';
    date.required = true;
    date.value = data.date || '';
    tr.cells[1].appendChild(date);
    var badge = document.createElement('select');
    badge.className = 'form-select';
    badge.name = 'item_id[]';
    badge.required = true;
    badge.innerHTML = '<option value="">Choose badge…</option>';
    badges.forEach(function (b) {
      var opt = document.createElement('option');
      opt.value = String(b.id);
      opt.textContent = b.name;
      if (String(b.id) === String(data.item_id || '')) opt.selected = true;
      badge.appendChild(opt);
    });
    tr.cells[3].appendChild(badge);
    var exam = document.createElement('select');
    exam.className = 'form-select';
    exam.name = 'examiner_id[]';
    exam.required = true;
    tr.cells[4].appendChild(exam);
    var remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'btn btn-sm btn-outline-danger';
    remove.textContent = 'Remove';
    remove.addEventListener('click', function () { tr.remove(); });
    tr.cells[5].appendChild(remove);
    function refreshAge() { tr.cells[2].textContent = ageText(scout.dob, date.value); }
    date.addEventListener('change', refreshAge);
    badge.addEventListener('change', function () { fillExaminers(exam, badge.value, ''); });
    fillExaminers(exam, badge.value, data.examiner_id || '');
    refreshAge();
    body.appendChild(tr);
  }
  if (addBtn && pick) {
    addBtn.addEventListener('click', function () {
      if (!pick.value) return;
      addRow({ reg: pick.value });
      pick.value = '';
    });
  }
  initial.forEach(function (row) { addRow(row); });
})();
</script>
</body>
</html>
<?php
$conn->close();
if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); }
