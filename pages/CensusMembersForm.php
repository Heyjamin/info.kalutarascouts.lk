<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();

if (!census_form_can_open() && !census_form_can_upload($conn)) {
    header('Location: /pages/unauthorized.php');
    exit();
}

$canUpload = census_form_can_upload($conn);
$flash = flash_pull();
$error = '';
$results = [];
$invoiceId = 0;
$invoiceNo = '';
$year = census_current_year($conn);
$defaultPaid = date('Y-m-d');
$groups = census_form_allowed_groups($conn_wdb instanceof mysqli ? $conn_wdb : null);
$scoutFee = census_fee_for_year($conn, $year, 'scout');

$requestedGroup = request_int('group_id', 0, $_SERVER['REQUEST_METHOD'] === 'POST' ? 'POST' : 'GET');
if (count($groups) === 1) {
    $requestedGroup = (int) $groups[0]['id'];
}
$selected = null;
foreach ($groups as $g) {
    if ((int) $g['id'] === $requestedGroup) {
        $selected = $g;
        break;
    }
}

$download = request_enum('download', ['', 'form'], '', 'GET');
if ($download === 'form') {
    $dlYear = request_int('year', $year, 'GET');
    if ($dlYear < 2000 || $dlYear > 2100) {
        $dlYear = $year;
    }
    if (!$selected) {
        $error = 'Choose your scout group before downloading the form.';
    } else {
        $scouts = census_form_eligible_scouts($conn, $dlYear, (int) $selected['id'], (string) $selected['name']);
        $bin = census_form_build_xlsx($dlYear, $selected, $scouts);
        if ($bin === '') {
            $error = 'Could not build the Excel file on this server.';
        } else {
            $slug = preg_replace('/[^A-Za-z0-9]+/', '-', (string) $selected['name']) ?: 'group';
            $filename = 'Members-Information-Form-' . $dlYear . '-' . trim($slug, '-') . '.xlsx';
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . strlen($bin));
            header('Cache-Control: private, no-store');
            echo $bin;
            exit();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canUpload) {
        header('Location: /pages/unauthorized.php');
        exit();
    }
    $guardError = null;
    if (!form_guard('census-members-form', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $year = request_int('census_year', $year);
        if ($year < 2000 || $year > 2100) {
            $year = census_current_year($conn);
        }
        $paidDate = request_string('paid_date', 12) ?: $defaultPaid;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $paidDate)) {
            $paidDate = $defaultPaid;
        }
        $scoutFee = census_fee_for_year($conn, $year, 'scout');
        if (!$selected) {
            $error = 'Choose the scout group this paid list belongs to.';
        } elseif ($scoutFee === null) {
            $error = 'Set the scout census fee for ' . $year . ' before uploading a paid list.';
        } else {
            $file = $_FILES['census_xlsx'] ?? null;
            $uploadError = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
            $tmp = is_array($file) ? (string) ($file['tmp_name'] ?? '') : '';
            $orig = is_array($file) ? (string) ($file['name'] ?? '') : '';
            $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
            if ($uploadError === UPLOAD_ERR_NO_FILE || $tmp === '') {
                $error = 'Choose the paid Members Information Form (.xlsx).';
            } elseif ($uploadError !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
                $error = 'The Excel file did not upload. Try again.';
            } elseif ($ext !== 'xlsx') {
                $error = 'Upload the same .xlsx file that was downloaded. Other spreadsheet types are not accepted.';
            } elseif ((int) ($file['size'] ?? 0) > 3 * 1024 * 1024) {
                $error = 'That file is larger than 3 MB.';
            } else {
                $parsed = census_form_parse_xlsx($tmp);
                if (empty($parsed['ok'])) {
                    $error = (string) ($parsed['error'] ?? 'Could not read the Excel file.');
                } elseif (!$parsed['rows']) {
                    $error = 'The sheet has no paid names. Leave only the scouts who paid, and type Recruit with a blank Dis. Regd. No. for new recruits.';
                } else {
                    $built = census_form_build_paid_lines(
                        $conn,
                        $parsed['rows'],
                        $year,
                        $paidDate,
                        (int) $selected['id'],
                        (string) $selected['name']
                    );
                    $results = $built['results'];
                    $lines = $built['lines'];
                    if (!$lines) {
                        $error = 'Nothing on this sheet could be recorded. See the row report below.';
                    } else {
                        $scoutCount = 0;
                        foreach ($lines as $ln) {
                            if (($ln['line_type'] ?? '') === 'census_scout') {
                                $scoutCount++;
                            }
                        }
                        $recruitCount = (int) $built['recruit_count'];
                        $header = [
                            'invoice_date' => $paidDate,
                            'payer_type' => 'other',
                            'payer_name' => (string) $selected['name'],
                            'payer_group' => (string) $selected['name'],
                            'payer_reg_no' => (string) ($selected['reg'] ?? ''),
                            'notes' => 'Members form · ' . $scoutCount . ' scouts · ' . $recruitCount . ' recruits',
                        ];
                        $created = finance_create_invoice($conn, $header, $lines, 'bulk');
                        if (empty($created['ok'])) {
                            $error = (string) ($created['error'] ?? 'Could not issue the census invoice.');
                        } else {
                            $invoiceId = (int) $created['id'];
                            $invoiceNo = (string) $created['invoice_no'];
                        }
                    }
                }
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
    <title>Members information form</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('file-spreadsheet', 'ks-icon', 20); ?> Members information form</h2>
            <p class="lede">Download the census payment list for one scout group in the Sri Lanka Scout Association members sheet. Finance staff upload the paid copy of that same sheet.</p>
        </div>
        <?php if ($canUpload): ?>
        <div class="ks-page-actions">
            <a class="btn btn-secondary" href="CensusUnpaid.php">Unpaid list</a>
            <a class="btn btn-secondary" href="Finance.php">Finance Hub</a>
        </div>
        <?php endif; ?>
    </div>

    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <?php if ($invoiceId > 0): ?>
        <section class="ks-sheet mb-3">
            <h3 style="margin-top:0;font-size:1.05rem;">Census invoice <?php echo h($invoiceNo); ?> issued</h3>
            <p class="mb-2">Registered scouts on the sheet are marked census paid. Recruit rows with Highest Award “Recruit” and a blank or “-” Dis. Regd. No. are counted on this invoice and in the census total. They are not added to the scout register.</p>
            <a class="btn btn-primary" href="InvoiceView.php?id=<?php echo (int) $invoiceId; ?>">Open invoice</a>
        </section>
    <?php endif; ?>

    <?php if (!$groups): ?>
        <section class="ks-sheet">
            <p class="mb-0">No scout group is linked to this login, so the members form cannot be downloaded.</p>
        </section>
    <?php else: ?>
        <section class="ks-sheet mb-3">
            <h3 style="margin-top:0;font-size:1.05rem;">Download eligible list</h3>
            <p class="hint">The sheet lists active scouts in the group who have not yet paid census for the year, with date of birth, M/F, district registration number, and highest award. Blank rows are left so new recruits can be written in before the sheet is returned.</p>
            <form method="get" class="row g-3 align-items-end">
                <div class="col-md-2">
                    <label class="form-label" for="dl_year">Census year</label>
                    <input type="number" class="form-control" id="dl_year" name="year" min="2000" max="2100" value="<?php echo (int) $year; ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="dl_group">Scout group</label>
                    <?php if (count($groups) === 1): ?>
                        <input type="hidden" name="group_id" value="<?php echo (int) $groups[0]['id']; ?>">
                        <input class="form-control" value="<?php echo h(wdb_group_option_label($groups[0])); ?>" readonly>
                    <?php else: ?>
                        <select class="form-select" id="dl_group" name="group_id" required>
                            <option value="">Choose a group</option>
                            <?php foreach ($groups as $g): ?>
                                <option value="<?php echo (int) $g['id']; ?>" <?php echo $selected && (int) $selected['id'] === (int) $g['id'] ? 'selected' : ''; ?>>
                                    <?php echo h(wdb_group_option_label($g)); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
                <div class="col-md-4">
                    <button class="btn btn-primary" type="submit" name="download" value="form">Download Excel form</button>
                </div>
            </form>
            <p class="hint mb-0 mt-2">Scout census fee <?php echo (int) $year; ?>:
                <strong><?php echo $scoutFee !== null ? h(finance_lkr($scoutFee)) : 'not set'; ?></strong>
            </p>
        </section>

        <?php if ($canUpload): ?>
        <section class="ks-sheet mb-3">
            <h3 style="margin-top:0;font-size:1.05rem;">Upload paid list</h3>
            <p class="hint">Keep only the names who paid. A row with Highest Award typed as <strong>Recruit</strong> and Dis. Regd. No. blank or “-” is counted as a recruit census payment. It is not created as a scout. Every other row must have a district registration number and is marked census paid on that scout’s profile.</p>
            <form method="post" enctype="multipart/form-data" class="row g-3 align-items-end">
                <?php echo csrf_field(); ?>
                <div class="col-md-2">
                    <label class="form-label" for="up_year">Census year</label>
                    <input type="number" class="form-control" id="up_year" name="census_year" min="2000" max="2100" value="<?php echo (int) $year; ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="up_group">Scout group</label>
                    <?php if (count($groups) === 1): ?>
                        <input type="hidden" name="group_id" value="<?php echo (int) $groups[0]['id']; ?>">
                        <input class="form-control" value="<?php echo h(wdb_group_option_label($groups[0])); ?>" readonly>
                    <?php else: ?>
                        <select class="form-select" id="up_group" name="group_id" required>
                            <option value="">Choose a group</option>
                            <?php foreach ($groups as $g): ?>
                                <option value="<?php echo (int) $g['id']; ?>" <?php echo $selected && (int) $selected['id'] === (int) $g['id'] ? 'selected' : ''; ?>>
                                    <?php echo h(wdb_group_option_label($g)); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="up_date">Paid date</label>
                    <input type="date" class="form-control" id="up_date" name="paid_date" value="<?php echo h($defaultPaid); ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="census_xlsx">Paid Excel file</label>
                    <input type="file" class="form-control" id="census_xlsx" name="census_xlsx" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                </div>
                <div class="col-md-12">
                    <button class="btn btn-primary" type="submit">Upload and issue invoice</button>
                </div>
            </form>
        </section>
        <?php else: ?>
        <section class="ks-sheet mb-3">
            <p class="mb-0">Returning the paid sheet is done by an administrator or a finance staff member who can collect census. Scout leaders can download this group’s list only.</p>
        </section>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($results): ?>
        <section class="ks-sheet">
            <h3 style="margin-top:0;font-size:1.05rem;">Row report</h3>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr><th>Row</th><th>Dis. Regd. No.</th><th>Result</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($results as $r): ?>
                        <tr>
                            <td><?php echo h((string) ($r['row'] ?? '')); ?></td>
                            <td><?php echo h((string) ($r['reg'] ?? '')); ?></td>
                            <td><?php echo empty($r['ok']) ? 'Skipped' : 'Recorded'; ?> · <?php echo h((string) ($r['msg'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
</div>
</body>
</html>
