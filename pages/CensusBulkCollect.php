<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_collect($conn);

$flash = flash_pull();
$error = '';
$results = [];
$year = census_current_year($conn);
$tab = request_enum('tab', ['scout', 'leader'], 'scout');
$mode = request_enum('mode', ['csv', 'paste'], 'csv');
$defaultPaid = date('Y-m-d');
$headers = census_bulk_csv_headers();

$groups = ($conn_wdb instanceof mysqli) ? fetch_wdb_groups($conn_wdb, true) : [];
$sectionOptions = scout_section_filter_options();
$dlGroupId = request_int('group_id', 0, 'GET');
$dlSection = request_string('section', 40, 'GET');
if ($dlSection === '' || !array_key_exists($dlSection, $sectionOptions)) {
    $dlSection = 'all';
}
// Keep selected group within access scope when staff are group-scoped.
$allowedGroupIds = [];
if (!access_sees_all_scouts()) {
    $allowedGroupIds = array_map('intval', staff_access()['group_ids'] ?? []);
    if ($dlGroupId > 0 && $allowedGroupIds && !in_array($dlGroupId, $allowedGroupIds, true)) {
        $dlGroupId = 0;
    }
}

// --- CSV downloads (GET) ---
$download = request_enum('download', ['', 'template', 'unpaid'], '', 'GET');
if ($download === 'template' || $download === 'unpaid') {
    $dlYear = request_int('year', $year, 'GET');
    if ($dlYear < 1900) {
        $dlYear = $year;
    }
    $dlTab = request_enum('member_type', ['scout', 'leader'], $tab, 'GET');
    $groupId = request_int('group_id', 0, 'GET');
    $section = request_string('section', 40, 'GET');
    if ($section === '' || !array_key_exists($section, $sectionOptions)) {
        $section = 'all';
    }
    if (!access_sees_all_scouts()) {
        $allowed = array_map('intval', staff_access()['group_ids'] ?? []);
        if ($groupId > 0 && $allowed && !in_array($groupId, $allowed, true)) {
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

    $slugParts = ['census-unpaid', $dlTab, (string) $dlYear];
    if ($groupName !== '') {
        $slugParts[] = preg_replace('/\W+/', '-', strtolower($groupName)) ?: 'group';
    }
    if ($dlTab === 'scout' && $section !== 'all') {
        $slugParts[] = preg_replace('/\W+/', '-', strtolower($section)) ?: 'section';
    }
    $filename = $download === 'template'
        ? 'census-bulk-template.csv'
        : (implode('-', $slugParts) . '.csv');

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'wb');
    fputcsv($out, $headers);

    if ($download === 'template') {
        fputcsv($out, ['scout', 'KA/S/0001', (string) $dlYear, $defaultPaid, 'Example Scout Name', 'Example Group', 'Cub']);
        fputcsv($out, ['leader', 'KA/L/0001', (string) $dlYear, $defaultPaid, 'Example Leader Name', 'Example Group', '']);
        fputcsv($out, ['scout', '', (string) $dlYear, $defaultPaid, '', '', '']);
        fputcsv($out, ['scout', '', (string) $dlYear, $defaultPaid, '', '', '']);
        fputcsv($out, ['scout', '', (string) $dlYear, $defaultPaid, '', '', '']);
    } else {
        $filters = [];
        if ($groupId > 0) {
            $filters['group_id'] = $groupId;
            if ($groupName !== '') {
                $filters['group_name'] = $groupName;
            }
        }
        if ($dlTab === 'scout') {
            if ($section !== 'all') {
                $filters['section'] = $section;
            }
            $scope = access_scout_scope_sql('s', false);
            foreach (census_unpaid_scouts($conn, $dlYear, $scope, $filters) as $s) {
                fputcsv($out, [
                    'scout',
                    $s['sc_RegNo'],
                    (string) $dlYear,
                    $defaultPaid,
                    trim(($s['sc_firstName'] ?? '') . ' ' . ($s['sc_lastName'] ?? '')),
                    (string) ($s['sc_Group'] ?? ''),
                    (string) ($s['sc_Section'] ?? ''),
                ]);
            }
        } elseif ($conn_wdb instanceof mysqli) {
            foreach (census_unpaid_leaders($conn, $conn_wdb, $dlYear, $filters) as $l) {
                fputcsv($out, [
                    'leader',
                    $l['registration_number'],
                    (string) $dlYear,
                    $defaultPaid,
                    (string) ($l['full_name'] ?? ''),
                    (string) ($l['group_name'] ?? ''),
                    '',
                ]);
            }
        }
    }
    fclose($out);
    $conn->close();
    if (isset($conn_wdb) && $conn_wdb instanceof mysqli) {
        $conn_wdb->close();
    }
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    $do = request_enum('do', ['csv', 'paste'], 'csv');
    $mode = $do;
    if (!form_guard('census-bulk', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $tab = request_enum('member_type', ['scout', 'leader'], 'scout');
        $date = request_string('paid_date', 12) ?: date('Y-m-d');
        $year = request_int('census_year', $year);
        $entries = [];

        if ($do === 'csv') {
            $file = $_FILES['census_csv'] ?? null;
            if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                $error = 'Choose a CSV file to upload.';
            } elseif ((int) ($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                $error = 'Upload failed. Try again with a smaller CSV.';
            } elseif ((int) ($file['size'] ?? 0) > 2 * 1024 * 1024) {
                $error = 'CSV must be 2 MB or smaller.';
            } else {
                $name = (string) ($file['name'] ?? '');
                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if ($ext !== '' && $ext !== 'csv' && $ext !== 'txt') {
                    $error = 'Upload a .csv file.';
                } else {
                    $parsed = census_parse_bulk_csv((string) $file['tmp_name']);
                    if (empty($parsed['ok'])) {
                        $error = $parsed['error'] ?? 'Could not parse CSV.';
                    } else {
                        $entries = $parsed['rows'];
                    }
                }
            }
        } else {
            $list = (string) ($_POST['reg_list'] ?? '');
            foreach (preg_split('/[\r\n,;]+/', $list) as $raw) {
                $reg = trim($raw);
                if ($reg === '') {
                    continue;
                }
                $entries[] = [
                    'member_type' => $tab,
                    'register_no' => $reg,
                    'census_year' => (string) $year,
                    'paid_date' => $date,
                ];
            }
        }

        if ($error === '' && !$entries) {
            $error = 'No register numbers to collect.';
        }

        if ($error === '') {
            $built = census_bulk_build_lines(
                $conn,
                $conn_wdb instanceof mysqli ? $conn_wdb : null,
                $entries,
                $year,
                $date,
                $tab
            );
            $results = $built['results'];
            $lines = $built['lines'];
            if (!$lines) {
                $error = 'No valid unpaid members found in the upload. See the row report below.';
            } else {
                // Prefer invoice_date from form; payment rows may carry their own paid_date.
                $header = [
                    'invoice_date' => $date,
                    'payer_type' => 'other',
                    'payer_name' => 'Bulk census collection ' . $year,
                    'notes' => 'Bulk ' . $do . ' · ' . count($lines) . ' payments',
                ];
                $result = finance_create_invoice($conn, $header, $lines, 'bulk');
                if (!empty($result['ok'])) {
                    $skipped = 0;
                    foreach ($results as $r) {
                        if (empty($r['ok'])) {
                            $skipped++;
                        }
                    }
                    $msg = 'Bulk invoice ' . $result['invoice_no'] . ' issued for ' . count($lines) . ' payment(s).';
                    if ($skipped > 0) {
                        $msg .= ' ' . $skipped . ' row(s) skipped.';
                    }
                    flash_set('success', $msg);
                    header('Location: InvoiceView.php?id=' . (int) $result['id']);
                    exit();
                }
                $error = $result['error'] ?? 'Bulk collect failed.';
            }
        }
    }
}

$scoutFee = census_fee_for_year($conn, $year, 'scout');
$leaderFee = census_fee_for_year($conn, $year, 'leader');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk census collect</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('file-spreadsheet', 'ks-icon', 20); ?> Bulk census collect</h2>
            <p class="lede">Download the CSV format, fill register numbers (and optional paid dates), then upload to mark many members paid in one invoice.</p>
        </div>
        <div class="ks-page-actions">
            <a class="btn btn-secondary" href="CensusUnpaid.php"><?php echo ks_icon('circle-alert', 'ks-icon', 16); ?> Unpaid list</a>
            <a class="btn btn-secondary" href="CensusMembersForm.php"><?php echo ks_icon('file-spreadsheet', 'ks-icon', 16); ?> Members form</a>
        </div>
    </div>

    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <section class="ks-sheet mb-3">
        <h3 style="margin-top:0;font-size:1.05rem;">1. Download CSV format</h3>
        <p class="hint">Columns: <code><?php echo h(implode(', ', $headers)); ?></code>.
            <code>name</code>, <code>group_name</code> and <code>section</code> are optional labels for your worksheet — only <code>register_no</code> is required to collect.
            Filter unpaid downloads by scout group and section, then fill paid dates and upload.</p>
        <form method="get" class="row g-3 align-items-end finance-filter-panel" style="margin-bottom:0;padding:0;border:0;background:transparent;box-shadow:none;">
            <div class="col-md-2">
                <label class="form-label" for="dl_year">Census year</label>
                <input type="number" class="form-control" id="dl_year" name="year" value="<?php echo (int) $year; ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="dl_type">Member type</label>
                <select class="form-select" id="dl_type" name="member_type">
                    <option value="scout" <?php echo $tab === 'scout' ? 'selected' : ''; ?>>Scouts</option>
                    <option value="leader" <?php echo $tab === 'leader' ? 'selected' : ''; ?>>Leaders</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="dl_group">Scout group</label>
                <select class="form-select" id="dl_group" name="group_id">
                    <option value="0">All groups</option>
                    <?php foreach ($groups as $g):
                        $gid = (int) $g['id'];
                        if ($allowedGroupIds && !in_array($gid, $allowedGroupIds, true)) {
                            continue;
                        }
                        ?>
                        <option value="<?php echo $gid; ?>" <?php echo $dlGroupId === $gid ? 'selected' : ''; ?>>
                            <?php echo h(wdb_group_option_label($g)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="dl_section">Section (scouts)</label>
                <select class="form-select" id="dl_section" name="section">
                    <?php foreach ($sectionOptions as $val => $label): ?>
                        <option value="<?php echo h($val); ?>" <?php echo $dlSection === (string) $val ? 'selected' : ''; ?>>
                            <?php echo h($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-12 finance-filter-actions">
                <button class="btn btn-primary" type="submit" name="download" value="unpaid">Download unpaid CSV</button>
                <button class="btn btn-secondary" type="submit" name="download" value="template">Download blank template</button>
                <a class="btn btn-secondary" href="CensusUnpaid.php?year=<?php echo (int) $year; ?>&amp;tab=<?php echo urlencode($tab); ?>&amp;group_id=<?php echo (int) $dlGroupId; ?>&amp;section=<?php echo urlencode($dlSection); ?>">View unpaid list</a>
            </div>
        </form>
        <p class="hint mb-0 mt-2">
            Section filter applies to scout unpaid lists only. Leader downloads use scout group only.
            Scout fee <?php echo $year; ?>:
            <strong><?php echo $scoutFee !== null ? h(finance_lkr($scoutFee)) : 'not set'; ?></strong>
            · Leader fee:
            <strong><?php echo $leaderFee !== null ? h(finance_lkr($leaderFee)) : 'not set'; ?></strong>
        </p>
    </section>

    <section class="ks-sheet mb-3">
        <h3 style="margin-top:0;font-size:1.05rem;">2. Upload filled CSV</h3>
        <form method="post" enctype="multipart/form-data" data-finance-form data-finance-alert="finance-form-alert" novalidate>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="do" value="csv">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label" for="csv_member_type">Default member type</label>
                    <select name="member_type" id="csv_member_type" class="form-select" data-no-search="1">
                        <option value="scout" <?php echo $tab === 'scout' ? 'selected' : ''; ?>>Scout (if column blank)</option>
                        <option value="leader" <?php echo $tab === 'leader' ? 'selected' : ''; ?>>Leader (if column blank)</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="csv_census_year">Default census year</label>
                    <input type="number" class="form-control" id="csv_census_year" name="census_year" min="1900" max="2100" data-finance-int value="<?php echo (int) $year; ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="csv_paid_date">Default paid date</label>
                    <input type="date" class="form-control" id="csv_paid_date" name="paid_date" value="<?php echo h($defaultPaid); ?>" required>
                </div>
                <div class="col-md-12">
                    <label class="form-label" for="census_csv">CSV file</label>
                    <input class="form-control" type="file" id="census_csv" name="census_csv" accept=".csv,text/csv,text/plain" required>
                </div>
            </div>
            <button class="btn btn-primary mt-3" type="submit">Upload and issue invoice</button>
        </form>
    </section>

    <details class="ks-sheet mb-3" <?php echo $mode === 'paste' ? 'open' : ''; ?>>
        <summary style="cursor:pointer;font-weight:600;">Or paste register numbers</summary>
        <form method="post" class="mt-3" data-finance-form data-finance-alert="finance-form-alert" novalidate>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="do" value="paste">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label" for="paste_member_type">Member type</label>
                    <select name="member_type" id="paste_member_type" class="form-select" data-no-search="1">
                        <option value="scout" <?php echo $tab === 'scout' ? 'selected' : ''; ?>>Scouts</option>
                        <option value="leader" <?php echo $tab === 'leader' ? 'selected' : ''; ?>>Leaders</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="paste_census_year">Census year</label>
                    <input type="number" class="form-control" id="paste_census_year" name="census_year" min="1900" max="2100" data-finance-int value="<?php echo (int) $year; ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="paste_paid_date">Paid date</label>
                    <input type="date" class="form-control" id="paste_paid_date" name="paid_date" value="<?php echo h($defaultPaid); ?>" required>
                </div>
                <div class="col-md-12">
                    <label class="form-label" for="reg_list">Register numbers</label>
                    <textarea class="form-control" id="reg_list" name="reg_list" rows="10" required placeholder="One register number per line"></textarea>
                </div>
            </div>
            <button class="btn btn-primary mt-3" type="submit">Collect and issue invoice</button>
        </form>
    </details>

    <?php if ($results): ?>
        <div class="ks-sheet">
            <h3 style="margin-top:0;font-size:1.05rem;">Row report</h3>
            <table class="table table-striped mb-0" data-ks-table data-ks-search="1"
                   data-export-title="Bulk census row report" data-page-length="25" data-order-col="1" data-order-dir="asc">
                <thead><tr><th>Register</th><th>Status</th><th>Detail</th></tr></thead>
                <tbody>
                <?php foreach ($results as $r): ?>
                    <tr>
                        <td><?php echo h($r['reg']); ?></td>
                        <td><?php echo !empty($r['ok']) ? 'OK' : 'Skipped'; ?></td>
                        <td><?php echo h($r['msg']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_finance_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
