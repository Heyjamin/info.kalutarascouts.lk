<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);

$year = request_int('year', census_current_year($conn), 'GET');
if ($year < 1900) {
    $year = census_current_year($conn);
}
$tab = request_enum('tab', ['scout', 'leader'], 'scout', 'GET');
$groupId = request_int('group_id', 0, 'GET');
$section = request_string('section', 40, 'GET');
$sectionOptions = scout_section_filter_options();
if ($section === '' || !array_key_exists($section, $sectionOptions)) {
    $section = 'all';
}

$groups = ($conn_wdb instanceof mysqli) ? fetch_wdb_groups($conn_wdb, true) : [];
$allowedGroupIds = [];
if (!access_sees_all_scouts()) {
    $allowedGroupIds = array_map('intval', staff_access()['group_ids'] ?? []);
    if ($groupId > 0 && $allowedGroupIds && !in_array($groupId, $allowedGroupIds, true)) {
        $groupId = 0;
    }
}

$groupName = '';
if ($groupId > 0) {
    foreach ($groups as $g) {
        if ((int) $g['id'] === $groupId) {
            $groupName = (string) ($g['name'] ?? '');
            break;
        }
    }
}

$filters = [];
if ($groupId > 0) {
    $filters['group_id'] = $groupId;
    if ($groupName !== '') {
        $filters['group_name'] = $groupName;
    }
}
if ($tab === 'scout' && $section !== 'all') {
    $filters['section'] = $section;
}

$scope = access_scout_scope_sql('s', false);
$scouts = $tab === 'scout' ? census_unpaid_scouts($conn, $year, $scope, $filters) : [];
$leaders = ($tab === 'leader' && $conn_wdb instanceof mysqli)
    ? census_unpaid_leaders($conn, $conn_wdb, $year, $filters)
    : [];
$canCollect = finance_can_collect($conn);

$qs = http_build_query([
    'year' => $year,
    'member_type' => $tab,
    'group_id' => $groupId,
    'section' => $section,
]);
$downloadHref = 'CensusBulkCollect.php?download=unpaid&' . $qs;
$bulkHref = 'CensusBulkCollect.php?' . http_build_query([
    'year' => $year,
    'member_type' => $tab,
    'group_id' => $groupId,
    'section' => $section,
]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Census unpaid</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('circle-alert', 'ks-icon', 20); ?> Census unpaid</h2>
            <p class="lede">Active members with no payment recorded for the selected census year. Filter by scout group and section, then download or collect.</p>
        </div>
        <div class="ks-page-actions">
            <a class="btn btn-secondary" href="Finance.php"><?php echo ks_icon('wallet', 'ks-icon', 16); ?> Finance</a>
        </div>
    </div>

    <form method="get" class="ks-sheet finance-filter-panel">
        <div class="row g-3 align-items-end">
            <div class="col-md-2">
                <label class="form-label" for="year">Census year</label>
                <input type="number" class="form-control" id="year" name="year" value="<?php echo (int) $year; ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="tab">Member type</label>
                <select class="form-select" id="tab" name="tab">
                    <option value="scout" <?php echo $tab === 'scout' ? 'selected' : ''; ?>>Scouts</option>
                    <option value="leader" <?php echo $tab === 'leader' ? 'selected' : ''; ?>>Leaders</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="group_id">Scout group</label>
                <select class="form-select" id="group_id" name="group_id">
                    <option value="0">All groups</option>
                    <?php foreach ($groups as $g):
                        $gid = (int) $g['id'];
                        if ($allowedGroupIds && !in_array($gid, $allowedGroupIds, true)) {
                            continue;
                        }
                        ?>
                        <option value="<?php echo $gid; ?>" <?php echo $groupId === $gid ? 'selected' : ''; ?>>
                            <?php echo h(wdb_group_option_label($g)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="section">Section (scouts)</label>
                <select class="form-select" id="section" name="section" <?php echo $tab === 'leader' ? 'disabled' : ''; ?>>
                    <?php foreach ($sectionOptions as $val => $label): ?>
                        <option value="<?php echo h($val); ?>" <?php echo $section === (string) $val ? 'selected' : ''; ?>>
                            <?php echo h($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-12 finance-filter-actions">
                <button class="btn btn-primary" type="submit">Show unpaid</button>
                <?php if ($canCollect): ?>
                    <a class="btn btn-secondary" href="<?php echo h($bulkHref); ?>">Open bulk CSV collect</a>
                    <a class="btn btn-secondary" href="<?php echo h($downloadHref); ?>">Download unpaid CSV</a>
                <?php endif; ?>
            </div>
        </div>
        <p class="hint mb-0 mt-2">Section applies to scouts only. Downloads keep the same year, group and section filters.</p>
    </form>

    <div class="ks-sheet p-0 ks-table-card">
        <?php if ($tab === 'scout'): ?>
            <table class="table table-striped mb-0" data-ks-table data-ks-search="1"
                   data-export-title="Census unpaid scouts <?php echo (int) $year; ?>"
                   data-page-length="25" data-order-col="2" data-order-dir="asc">
                <thead>
                    <tr>
                        <th>Reg</th>
                        <th>Name</th>
                        <th>Group</th>
                        <th>Section</th>
                        <th>Phone</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($scouts as $s): ?>
                    <tr>
                        <td><?php echo h($s['sc_RegNo']); ?></td>
                        <td><?php echo h(trim(($s['sc_firstName'] ?? '') . ' ' . ($s['sc_lastName'] ?? ''))); ?></td>
                        <td><?php echo h($s['sc_Group'] ?? ''); ?></td>
                        <td><?php echo h($s['sc_Section'] ?? ''); ?></td>
                        <td><?php echo h($s['sc_Telephone'] ?? ''); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <table class="table table-striped mb-0" data-ks-table data-ks-search="1"
                   data-export-title="Census unpaid leaders <?php echo (int) $year; ?>"
                   data-page-length="25" data-order-col="2" data-order-dir="asc">
                <thead>
                    <tr>
                        <th>Reg</th>
                        <th>Name</th>
                        <th>Group</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($leaders as $l): ?>
                    <tr>
                        <td><?php echo h($l['registration_number']); ?></td>
                        <td><?php echo h($l['full_name'] ?? ''); ?></td>
                        <td><?php echo h($l['group_name'] ?? ''); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
<script>
(function () {
  var tab = document.getElementById('tab');
  var section = document.getElementById('section');
  if (!tab || !section) return;
  function sync() {
    section.disabled = tab.value === 'leader';
  }
  tab.addEventListener('change', sync);
  sync();
})();
</script>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
