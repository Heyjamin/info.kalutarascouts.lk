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

// --- CSV downloads (GET) ---
$download = request_enum('download', ['', 'template', 'unpaid'], '', 'GET');
if ($download === 'template' || $download === 'unpaid') {
    $dlYear = request_int('year', $year, 'GET');
    if ($dlYear < 1900) {
        $dlYear = $year;
    }
    $dlTab = request_enum('member_type', ['scout', 'leader'], $tab, 'GET');
    $filename = $download === 'template'
        ? 'census-bulk-template.csv'
        : ('census-unpaid-' . $dlTab . '-' . $dlYear . '.csv');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'wb');
    fputcsv($out, $headers);

    if ($download === 'template') {
        fputcsv($out, ['scout', 'KA/S/0001', (string) $dlYear, $defaultPaid, 'Example Scout Name', 'Example Group']);
        fputcsv($out, ['leader', 'KA/L/0001', (string) $dlYear, $defaultPaid, 'Example Leader Name', 'Example Group']);
        fputcsv($out, ['scout', '', (string) $dlYear, $defaultPaid, '', '']);
        fputcsv($out, ['scout', '', (string) $dlYear, $defaultPaid, '', '']);
        fputcsv($out, ['scout', '', (string) $dlYear, $defaultPaid, '', '']);
    } else {
        if ($dlTab === 'scout') {
            $scope = access_scout_scope_sql('s', false);
            foreach (census_unpaid_scouts($conn, $dlYear, $scope) as $s) {
                fputcsv($out, [
                    'scout',
                    $s['sc_RegNo'],
                    (string) $dlYear,
                    $defaultPaid,
                    trim(($s['sc_firstName'] ?? '') . ' ' . ($s['sc_lastName'] ?? '')),
                    (string) ($s['sc_Group'] ?? ''),
                ]);
            }
        } elseif ($conn_wdb instanceof mysqli) {
            foreach (census_unpaid_leaders($conn, $conn_wdb, $dlYear) as $l) {
                fputcsv($out, [
                    'leader',
                    $l['registration_number'],
                    (string) $dlYear,
                    $defaultPaid,
                    (string) ($l['full_name'] ?? ''),
                    (string) ($l['group_name'] ?? ''),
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
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk census collect</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2>Bulk census collect</h2>
            <p class="lede">Download the CSV format, fill register numbers (and optional paid dates), then upload to mark many members paid in one invoice.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-secondary" href="CensusUnpaid.php">Unpaid list</a>
            <a class="btn btn-secondary" href="Finance.php">Finance</a>
        </div>
    </div>

    <?php render_flash($flash); ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>

    <section class="ks-sheet mb-3">
        <h3 style="margin-top:0;font-size:1.05rem;">1. Download CSV format</h3>
        <p class="hint">Columns: <code><?php echo h(implode(', ', $headers)); ?></code>.
            <code>name</code> and <code>group_name</code> are optional labels for your worksheet — only <code>register_no</code> is required to collect.
            Leave <code>paid_date</code> blank to use the date you enter on upload.</p>
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="dl_year">Census year</label>
                <input type="number" class="form-control" id="dl_year" name="year" value="<?php echo (int) $year; ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="dl_type">Member type (for unpaid list)</label>
                <select class="form-select" id="dl_type" name="member_type">
                    <option value="scout" <?php echo $tab === 'scout' ? 'selected' : ''; ?>>Scouts</option>
                    <option value="leader" <?php echo $tab === 'leader' ? 'selected' : ''; ?>>Leaders</option>
                </select>
            </div>
            <div class="col-md-6 d-flex flex-wrap gap-2">
                <button class="btn btn-primary" type="submit" name="download" value="template">Download blank template</button>
                <button class="btn btn-secondary" type="submit" name="download" value="unpaid">Download unpaid as CSV</button>
            </div>
        </form>
        <p class="hint mb-0 mt-2">
            Scout fee <?php echo $year; ?>:
            <strong><?php echo $scoutFee !== null ? ('Rs. ' . h(number_format($scoutFee, 2))) : 'not set'; ?></strong>
            · Leader fee:
            <strong><?php echo $leaderFee !== null ? ('Rs. ' . h(number_format($leaderFee, 2))) : 'not set'; ?></strong>
        </p>
    </section>

    <section class="ks-sheet mb-3">
        <h3 style="margin-top:0;font-size:1.05rem;">2. Upload filled CSV</h3>
        <form method="post" enctype="multipart/form-data">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="do" value="csv">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Default member type</label>
                    <select name="member_type" class="form-select">
                        <option value="scout" <?php echo $tab === 'scout' ? 'selected' : ''; ?>>Scout (if column blank)</option>
                        <option value="leader" <?php echo $tab === 'leader' ? 'selected' : ''; ?>>Leader (if column blank)</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Default census year</label>
                    <input type="number" class="form-control" name="census_year" value="<?php echo (int) $year; ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Default paid date</label>
                    <input type="date" class="form-control" name="paid_date" value="<?php echo h($defaultPaid); ?>" required>
                </div>
                <div class="col-md-12">
                    <label class="form-label" for="census_csv">CSV file</label>
                    <input class="form-control" type="file" id="census_csv" name="census_csv" accept=".csv,text/csv,text/plain" required>
                </div>
            </div>
            <div class="form-security mt-3"><?php echo turnstile_widget('census-bulk'); ?></div>
            <button class="btn btn-primary mt-3" type="submit">Upload and issue invoice</button>
        </form>
    </section>

    <details class="ks-sheet mb-3" <?php echo $mode === 'paste' ? 'open' : ''; ?>>
        <summary style="cursor:pointer;font-weight:600;">Or paste register numbers</summary>
        <form method="post" class="mt-3">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="do" value="paste">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Member type</label>
                    <select name="member_type" class="form-select">
                        <option value="scout" <?php echo $tab === 'scout' ? 'selected' : ''; ?>>Scouts</option>
                        <option value="leader" <?php echo $tab === 'leader' ? 'selected' : ''; ?>>Leaders</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Census year</label>
                    <input type="number" class="form-control" name="census_year" value="<?php echo (int) $year; ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Paid date</label>
                    <input type="date" class="form-control" name="paid_date" value="<?php echo h($defaultPaid); ?>" required>
                </div>
                <div class="col-md-12">
                    <label class="form-label">Register numbers</label>
                    <textarea class="form-control" name="reg_list" rows="10" required placeholder="One register number per line"></textarea>
                </div>
            </div>
            <div class="form-security mt-3"><?php echo turnstile_widget('census-bulk'); ?></div>
            <button class="btn btn-primary mt-3" type="submit">Collect and issue invoice</button>
        </form>
    </details>

    <?php if ($results): ?>
        <div class="ks-sheet">
            <h3 style="margin-top:0;font-size:1.05rem;">Row report</h3>
            <div class="table-responsive">
                <table class="table table-sm">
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
        </div>
    <?php endif; ?>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
