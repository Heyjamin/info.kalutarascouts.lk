<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/scout_bulk.php';

require_district_op('scouts_manage');
ensure_programme_schema($conn);
ensure_examiner_schema($conn);
ensure_scout_import_batch_table($conn);

$flash = flash_pull();
$error = '';
$summary = null;
$groups = fetch_wdb_groups($conn_wdb, true);
$membershipAwards = scout_bulk_membership_awards($conn);
$awardIdMethod = $_SERVER['REQUEST_METHOD'] === 'POST' ? 'POST' : 'GET';
$awardId = request_int('membership_award_id', 0, $awardIdMethod);
$examinerId = request_int('examiner_id', 0, $awardIdMethod);
$enforceRegRule = $_SERVER['REQUEST_METHOD'] === 'POST' ? !empty($_POST['enable_reg_rule']) : true;

$allExaminers = fetch_registered_examiners($conn, true);
$examinerOptions = $awardId > 0 ? fetch_examiners_for_award($conn, $awardId) : [];
if (!$examinerOptions) {
    $examinerOptions = $allExaminers;
}

/** @var array<string,list<array{value:string,label:string}>> $examinerMap */
$examinerMap = [
    '0' => array_merge(
        [['value' => '', 'label' => 'Select examiner…']],
        array_map(static function (array $ex): array {
            return ['value' => (string) (int) $ex['id'], 'label' => examiner_option_label($ex)];
        }, $allExaminers)
    ),
];
foreach ($membershipAwards as $a) {
    $aid = (int) ($a['sca_Id'] ?? 0);
    if ($aid <= 0) {
        continue;
    }
    $list = fetch_examiners_for_award($conn, $aid);
    if (!$list) {
        $list = $allExaminers;
    }
    $examinerMap[(string) $aid] = array_merge(
        [['value' => '', 'label' => 'Select examiner…']],
        array_map(static function (array $ex): array {
            return ['value' => (string) (int) $ex['id'], 'label' => examiner_option_label($ex)];
        }, $list)
    );
}

// --- Downloads ---
$download = request_enum('download', ['', 'template', 'result'], '', 'GET');
if ($download === 'template') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="scout-bulk-register-template.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'wb');
    fputcsv($out, scout_bulk_csv_headers());
    fputcsv($out, [
        'D.T.N',
        'Thirimanna',
        '',
        'F',
        '2020-03-21',
        '2025-10-13',
        '2026-02-16',
        'Singithi',
        '123RD KALUTARA',
        '',
    ]);
    fputcsv($out, [
        '',
        '',
        'S.Y Adikaram',
        'F',
        '2020-01-21',
        '2025-10-13',
        '2026-02-16',
        'Singithi',
        '123',
        '',
    ]);
    fclose($out);
    exit();
}
if ($download === 'result') {
    $batchId = request_int('batch', 0, 'GET');
    if ($batchId <= 0) {
        $batchId = (int) (($_SESSION['scout_bulk_result']['batch_id'] ?? 0));
    }
    $payload = $batchId > 0 ? scout_bulk_batch_get($conn, $batchId) : null;
    if (!$payload || empty($payload['rows'])) {
        $sessionPayload = $_SESSION['scout_bulk_result'] ?? null;
        if (is_array($sessionPayload) && !empty($sessionPayload['rows']) && is_array($sessionPayload['rows'])) {
            $payload = $sessionPayload;
        }
    }
    if (!$payload || empty($payload['rows']) || !is_array($payload['rows'])) {
        flash_set('danger', 'No bulk result file is available. Run an upload first.');
        header('Location: BulkRegisterScouts.php');
        exit();
    }
    $stamp = date('Ymd-His');
    $filename = 'scout-bulk-result-' . (int) ($payload['batch_id'] ?? $batchId) . '-' . $stamp . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'wb');
    fputcsv($out, scout_bulk_result_headers());
    foreach ($payload['rows'] as $r) {
        $line = [];
        foreach (scout_bulk_result_headers() as $h) {
            $line[] = (string) ($r[$h] ?? '');
        }
        fputcsv($out, $line);
    }
    fclose($out);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('bulk-register-scouts', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $awardId = request_int('membership_award_id', 0);
        $examinerId = request_int('examiner_id', 0);
        $examinerOptions = $awardId > 0 ? fetch_examiners_for_award($conn, $awardId) : [];
        if (!$examinerOptions) {
            $examinerOptions = fetch_registered_examiners($conn, true);
        }

        if ($awardId <= 0) {
            $error = 'Select the Membership Badge award for this upload.';
        } elseif ($examinerId <= 0) {
            $error = 'Select the badge examiner for this upload.';
        } elseif (empty($_FILES['csv_file']) || (int) ($_FILES['csv_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $error = 'Choose a CSV file to upload.';
        } elseif ((int) ($_FILES['csv_file']['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $error = 'The CSV upload failed. Try again.';
        } else {
            $tmp = (string) ($_FILES['csv_file']['tmp_name'] ?? '');
            $size = (int) ($_FILES['csv_file']['size'] ?? 0);
            $origName = (string) ($_FILES['csv_file']['name'] ?? 'upload.csv');
            if ($size <= 0 || $size > 2 * 1024 * 1024) {
                $error = 'CSV must be between 1 byte and 2 MB.';
            } else {
                $parsed = scout_bulk_parse_csv($tmp);
                if (empty($parsed['ok'])) {
                    $error = $parsed['error'] ?? 'Could not parse the CSV.';
                } else {
                    $import = scout_bulk_import(
                        $conn,
                        $parsed['rows'] ?? [],
                        $groups,
                        $awardId,
                        $examinerId,
                        $origName,
                        $enforceRegRule
                    );
                    if (empty($import['ok'])) {
                        $error = $import['error'] ?? 'Import failed.';
                    } else {
                        $success = (int) ($import['success'] ?? 0);
                        $failed = (int) ($import['failed'] ?? 0);
                        $batchId = (int) ($import['batch_id'] ?? 0);
                        $_SESSION['scout_bulk_batch_id'] = $batchId;
                        $summary = $batchId > 0 ? scout_bulk_batch_get($conn, $batchId) : [
                            'batch_id' => 0,
                            'section' => (string) ($import['section'] ?? ''),
                            'success' => $success,
                            'failed' => $failed,
                            'rows' => $import['results'] ?? [],
                        ];
                        if ($success > 0 && $failed === 0) {
                            flash_set('success', 'Bulk register complete: ' . $success . ' scout(s) saved.');
                        } elseif ($success > 0) {
                            flash_set('warning', 'Bulk register finished with ' . $success . ' saved and ' . $failed . ' skipped.');
                        } else {
                            flash_set('danger', 'No scouts were saved. All ' . $failed . ' row(s) had errors.');
                        }
                        $flash = flash_pull();
                    }
                }
            }
        }
    }
}

$viewingBatch = false;
if ($summary === null) {
    $batchId = request_int('batch', 0, 'GET');
    if ($batchId > 0) {
        $viewingBatch = true;
        $_SESSION['scout_bulk_batch_id'] = $batchId;
    } else {
        $batchId = (int) ($_SESSION['scout_bulk_batch_id'] ?? 0);
    }
    if ($batchId > 0) {
        $summary = scout_bulk_batch_get($conn, $batchId);
        if ($summary === null && $viewingBatch) {
            flash_set('danger', 'Import batch #' . $batchId . ' was not found.');
            unset($_SESSION['scout_bulk_batch_id']);
            header('Location: BulkRegisterScouts.php');
            exit();
        }
    }
}

$historyBatches = scout_bulk_batch_list($conn, 100);
$activeBatchId = is_array($summary) ? (int) ($summary['batch_id'] ?? 0) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk register scouts</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('upload', 'ks-icon', 20); ?> Bulk register scouts</h2>
            <p class="lede">Download the CSV template, fill one section per file, choose the Membership Badge and examiner, then upload. Past uploads stay in history so you can view a batch or download its result CSV again.</p>
        </div>
        <div class="ks-page-actions">
            <a class="btn btn-secondary" href="BulkRegisterScouts.php?download=template"><?php echo ks_icon('download', 'ks-icon', 16); ?> Download template</a>
            <a class="btn btn-secondary" href="CreateScout.php"><?php echo ks_icon('user-plus', 'ks-icon', 16); ?> Single register</a>
            <a class="btn btn-secondary" href="Scout.php"><?php echo ks_icon('arrow-left', 'ks-icon', 16); ?> Back to records</a>
        </div>
    </div>
    <?php render_flash($flash); ?>
    <?php if ($error !== ''): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>

    <div class="ks-sheet mb-3">
        <h3 style="margin-top:0;">How it works</h3>
        <ol class="mb-0">
            <li>Download the template. Use <strong>firstname</strong> + <strong>lastname</strong>, or a single <strong>name</strong> column (the system splits before/after the last space).</li>
            <li>Keep <strong>one section only</strong> in the file (e.g. all Singithi).</li>
            <li>Leave <strong>reg_no</strong> blank to auto-generate, or supply a valid register number.</li>
            <li>Section and Membership Badge age bands are checked on <strong>date_passed_membership_badge</strong> (not join date). Out-of-band rows are skipped with an error in the result CSV.</li>
            <li>Select the Membership Badge and one examiner for the whole file, then upload.</li>
            <li>Download the result CSV for assigned register numbers and any row errors.</li>
        </ol>
    </div>

    <?php if (!$membershipAwards): ?>
        <div class="alert alert-warning">No active award with “Membership” in the name was found. Add one under <a href="Awards.php">Award catalogue</a> before bulk upload.</div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="ks-sheet mb-4" id="bulk-register-form" style="max-width:920px;" novalidate>
        <?php echo csrf_field(); ?>
        <h3 style="margin-top:0;">Upload CSV</h3>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="membership_award_id">Membership Badge *</label>
                <select class="form-select" name="membership_award_id" id="membership_award_id" data-no-search="1" required <?php echo $membershipAwards ? '' : 'disabled'; ?>>
                    <option value="">Select award…</option>
                    <?php foreach ($membershipAwards as $a): ?>
                        <option value="<?php echo (int) $a['sca_Id']; ?>" <?php echo $awardId === (int) $a['sca_Id'] ? 'selected' : ''; ?>>
                            <?php echo h((string) $a['sca_Name'] . (!empty($a['section_name']) ? ' · ' . $a['section_name'] : '')); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="hint mb-0 mt-1">Awards whose name contains “Membership”.</p>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="examiner_id">Badge examiner *</label>
                <select class="form-select" name="examiner_id" id="examiner_id" data-no-search="1" required <?php echo $examinerOptions ? '' : 'disabled'; ?>>
                    <option value="">Select examiner…</option>
                    <?php foreach ($examinerOptions as $ex): ?>
                        <option value="<?php echo (int) $ex['id']; ?>" <?php echo $examinerId === (int) $ex['id'] ? 'selected' : ''; ?>>
                            <?php echo h(examiner_option_label($ex)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="hint mb-0 mt-1">One examiner is applied to every membership award in this file.</p>
            </div>
            <div class="col-md-12">
                <label class="form-label" for="csv_file">CSV file *</label>
                <input class="form-control" type="file" name="csv_file" id="csv_file" accept=".csv,text/csv" required>
                <p class="hint mb-0 mt-1">Max 2 MB · max 1000 rows · UTF-8 CSV recommended.</p>
            </div>
            <div class="col-md-12">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="enable_reg_rule" id="enable_reg_rule" value="1" <?php echo $enforceRegRule ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="enable_reg_rule">Enable Register number rule</label>
                </div>
                <p class="hint mb-0 mt-1">When unticked, provided register numbers skip format checks and only check uniqueness.</p>
            </div>
        </div>
        <button class="btn btn-primary mt-3" type="submit" <?php echo $membershipAwards ? '' : 'disabled'; ?>>
            <?php echo ks_icon('upload', 'ks-icon', 16); ?> Upload and register
        </button>
    </form>

    <?php if (is_array($summary)): ?>
        <?php
        $resultRows = is_array($summary['rows'] ?? null) ? $summary['rows'] : [];
        $batchId = (int) ($summary['batch_id'] ?? 0);
        $batchWhen = (string) ($summary['completed_at'] ?? '');
        if ($batchWhen === '') {
            $batchWhen = (string) ($summary['created_at'] ?? '');
        }
        ?>
        <div class="ks-page-head" id="bulk-result">
            <div>
                <h2><?php echo ks_icon('file-spreadsheet', 'ks-icon', 20); ?> Upload result</h2>
                <p class="lede">
                    <?php if ($batchId > 0): ?>Batch #<?php echo $batchId; ?> · <?php endif; ?>
                    <?php if (!empty($summary['filename'])): ?><?php echo h((string) $summary['filename']); ?> · <?php endif; ?>
                    Section <strong><?php echo h((string) ($summary['section'] ?? '—') !== '' ? (string) $summary['section'] : '—'); ?></strong>
                    · <?php echo count($resultRows); ?> row(s)
                    · Saved <?php echo (int) ($summary['success'] ?? 0); ?>
                    · Skipped <?php echo (int) ($summary['failed'] ?? 0); ?>
                    <?php if ($batchWhen !== ''): ?> · <?php echo h($batchWhen); ?><?php endif; ?>
                </p>
            </div>
            <div class="ks-page-actions">
                <?php if ($batchId > 0 && $resultRows): ?>
                    <a class="btn btn-secondary" href="BulkRegisterScouts.php?download=result&amp;batch=<?php echo $batchId; ?>">
                        <?php echo ks_icon('download', 'ks-icon', 16); ?> Download result CSV
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($resultRows): ?>
            <div class="ks-sheet p-0 ks-table-card ks-bulk-result-card mb-4">
                <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-ks-scroll-x="1"
                       data-export-title="Bulk register result" data-page-length="10" data-order-col="1" data-order-dir="asc">
                    <thead>
                    <tr>
                        <th>#</th>
                        <th>Name</th>
                        <th>Gender</th>
                        <th>DOB</th>
                        <th>Joined</th>
                        <th>Badge date</th>
                        <th>Section</th>
                        <th>Group</th>
                        <th>Reg no</th>
                        <th>Membership award</th>
                        <th>Status</th>
                        <th>Error</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($resultRows as $i => $r): ?>
                        <?php
                        $status = (string) ($r['status'] ?? '');
                        $fullName = trim((string) ($r['firstname'] ?? '') . ' ' . (string) ($r['lastname'] ?? ''));
                        if ($fullName === '') {
                            $fullName = trim((string) ($r['name'] ?? ''));
                        }
                        ?>
                        <tr class="<?php echo $status === 'ok' ? '' : 'table-warning'; ?>">
                            <td data-order="<?php echo (int) $i + 1; ?>"><?php echo (int) $i + 1; ?></td>
                            <td><?php echo h($fullName); ?></td>
                            <td><?php echo h((string) ($r['gender'] ?? '')); ?></td>
                            <td data-order="<?php echo h((string) ($r['DOB'] ?? '')); ?>"><?php echo h((string) ($r['DOB'] ?? '')); ?></td>
                            <td data-order="<?php echo h((string) ($r['date_of_joined'] ?? '')); ?>"><?php echo h((string) ($r['date_of_joined'] ?? '')); ?></td>
                            <td data-order="<?php echo h((string) ($r['date_passed_membership_badge'] ?? '')); ?>"><?php echo h((string) ($r['date_passed_membership_badge'] ?? '')); ?></td>
                            <td><?php echo h((string) ($r['section'] ?? '')); ?></td>
                            <td><?php echo h((string) ($r['scout_group'] ?? '')); ?></td>
                            <td><?php echo h((string) ($r['reg_no'] ?? '')); ?></td>
                            <td><?php echo h((string) ($r['membership_award'] ?? '')); ?></td>
                            <td><?php echo h($status === 'ok' ? 'Saved' : 'Skipped'); ?></td>
                            <td class="text-nowrap"><?php echo h((string) ($r['error_message'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="hint mt-0 mb-4">Use <strong>Export</strong> in the table toolbar for filtered/selected rows, or <strong>Download result CSV</strong> for the full batch file.</p>
        <?php else: ?>
            <div class="alert alert-warning mb-4">This batch has no saved row details to display or download (older uploads before result storage).</div>
        <?php endif; ?>
    <?php endif; ?>

    <div class="ks-page-head" id="bulk-history">
        <div>
            <h2><?php echo ks_icon('history', 'ks-icon', 20); ?> Upload history</h2>
            <p class="lede">Past bulk register runs. Open a batch to review rows, or download its result CSV.</p>
        </div>
    </div>
    <div class="ks-sheet p-0 ks-table-card ks-bulk-result-card mb-2">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-ks-scroll-x="1"
               data-export-title="Bulk upload history" data-page-length="10" data-order-col="1" data-order-dir="desc">
            <thead>
            <tr>
                <th>Batch</th>
                <th>When</th>
                <th>File</th>
                <th>Section</th>
                <th>By</th>
                <th>Rows</th>
                <th>Saved</th>
                <th>Skipped</th>
                <th>Status</th>
                <th class="no-sort no-export">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$historyBatches): ?>
                <tr>
                    <td colspan="10">No bulk uploads yet.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($historyBatches as $b): ?>
                    <?php
                    $hid = (int) ($b['batch_id'] ?? 0);
                    $when = (string) ($b['completed_at'] ?? '');
                    if ($when === '') {
                        $when = (string) ($b['created_at'] ?? '');
                    }
                    $statusLabel = (string) ($b['status'] ?? '');
                    if ($statusLabel === 'completed') {
                        $statusLabel = 'Completed';
                    } elseif ($statusLabel === 'failed') {
                        $statusLabel = 'Failed';
                    } elseif ($statusLabel === 'pending') {
                        $statusLabel = 'Pending';
                    }
                    $isActive = $activeBatchId > 0 && $hid === $activeBatchId;
                    ?>
                    <tr class="<?php echo $isActive ? 'table-primary' : ''; ?>">
                        <td data-order="<?php echo $hid; ?>">#<?php echo $hid; ?></td>
                        <td data-order="<?php echo h($when); ?>"><?php echo h($when !== '' ? $when : '—'); ?></td>
                        <td><?php echo h((string) ($b['filename'] ?? '') !== '' ? (string) $b['filename'] : '—'); ?></td>
                        <td><?php echo h((string) ($b['section'] ?? '') !== '' ? (string) $b['section'] : '—'); ?></td>
                        <td><?php echo h((string) ($b['uploaded_by'] ?? '') !== '' ? (string) $b['uploaded_by'] : '—'); ?></td>
                        <td data-order="<?php echo (int) ($b['row_count'] ?? 0); ?>"><?php echo (int) ($b['row_count'] ?? 0); ?></td>
                        <td data-order="<?php echo (int) ($b['success'] ?? 0); ?>"><?php echo (int) ($b['success'] ?? 0); ?></td>
                        <td data-order="<?php echo (int) ($b['failed'] ?? 0); ?>"><?php echo (int) ($b['failed'] ?? 0); ?></td>
                        <td><?php echo h($statusLabel !== '' ? $statusLabel : '—'); ?></td>
                        <td class="text-nowrap no-export">
                            <a class="btn btn-sm btn-secondary" href="BulkRegisterScouts.php?batch=<?php echo $hid; ?>#bulk-result">
                                <?php echo ks_icon('eye', 'ks-icon', 14); ?> View
                            </a>
                            <?php if (!empty($b['has_results'])): ?>
                                <a class="btn btn-sm btn-secondary" href="BulkRegisterScouts.php?download=result&amp;batch=<?php echo $hid; ?>">
                                    <?php echo ks_icon('download', 'ks-icon', 14); ?> CSV
                                </a>
                            <?php else: ?>
                                <span class="hint">No CSV</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
<script>
(function () {
  var award = document.getElementById('membership_award_id');
  var examiner = document.getElementById('examiner_id');
  if (!award || !examiner) return;
  var map = <?php echo json_encode($examinerMap, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

  function fillExaminers(awardId, keepId) {
    var items = map[String(awardId)] || map['0'] || [{ value: '', label: 'Select examiner…' }];
    if (typeof window.ksSetSelectOptions === 'function') {
      window.ksSetSelectOptions(examiner, items, keepId || '');
      return;
    }
    var keep = '';
    examiner.innerHTML = '';
    items.forEach(function (it) {
      var opt = document.createElement('option');
      opt.value = String(it.value || '');
      opt.textContent = it.label || '';
      if (keepId && String(it.value) === String(keepId)) {
        keep = String(it.value);
        opt.selected = true;
      }
      examiner.appendChild(opt);
    });
    if (keep) examiner.value = keep;
  }

  award.addEventListener('change', function () {
    var current = examiner.value || '';
    fillExaminers(award.value || '0', current);
  });
})();
</script>
</body>
</html>
