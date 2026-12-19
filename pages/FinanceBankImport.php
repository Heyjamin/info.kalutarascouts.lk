<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_bank_import_schema($conn);

$flash = flash_pull();
$error = '';
$canAct = finance_can_collect($conn) || finance_can_reconcile($conn);
$importId = request_int('id', 0, 'GET');
$lines = [];
$import = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAct) {
    $guardError = null;
    $action = request_enum('do', ['upload', 'rematch'], '');
    if (!form_guard('finance-bank-import', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($action === 'rematch') {
        $lineId = request_int('line_id', 0);
        $result = finance_bank_import_suggest_match($conn, $lineId);
        if (!empty($result['ok'])) {
            flash_set('success', $result['match_type']
                ? ('Suggested ' . $result['match_type'] . ' #' . (int) ($result['match_ref_id'] ?? 0) . ' (score ' . round((float) ($result['score'] ?? 0), 1) . ').')
                : 'No confident match found.');
            $back = request_int('import_id', 0);
            header('Location: FinanceBankImport.php' . ($back > 0 ? '?id=' . $back : ''));
            exit();
        }
        $error = 'Could not suggest a match.';
    } elseif ($action === 'upload') {
        $format = request_enum('format', ['auto', 'csv', 'ofx', 'qif', 'mt940'], 'auto');
        $accountLabel = request_string('account_label', 120);
        $bankAccountId = request_int('bank_account_id', 0);
        $content = '';
        $sourceName = 'paste';
        if (!empty($_FILES['import_file']['tmp_name']) && is_uploaded_file($_FILES['import_file']['tmp_name'])) {
            $content = (string) file_get_contents($_FILES['import_file']['tmp_name']);
            $sourceName = substr((string) ($_FILES['import_file']['name'] ?? 'upload'), 0, 160);
        } else {
            $content = (string) ($_POST['paste_content'] ?? '');
        }
        if (trim($content) === '') {
            $error = 'Upload a file or paste statement content.';
        } else {
            $result = finance_bank_import_from_content($conn, $content, $format, [], $sourceName, $accountLabel, $bankAccountId);
            if (!empty($result['ok'])) {
                flash_set('success', 'Imported ' . (int) ($result['inserted'] ?? 0) . ' lines'
                    . (!empty($result['skipped']) ? ' (skipped ' . (int) $result['skipped'] . ')' : '') . '.');
                header('Location: FinanceBankImport.php?id=' . (int) $result['id']);
                exit();
            }
            $error = $result['error'] ?? 'Import failed.';
        }
    }
}

if ($importId > 0) {
    $import = finance_bank_import_get($conn, $importId);
    if ($import) {
        $lines = finance_bank_import_lines($conn, $importId);
    }
}

$imports = [];
$ir = @$conn->query('SELECT * FROM finance_bank_import ORDER BY id DESC LIMIT 40');
while ($ir && ($row = $ir->fetch_assoc())) {
    $imports[] = $row;
}
if ($ir) {
    $ir->free();
}
$matched = 0;
foreach ($lines as $ln) {
    if (!empty($ln['match_ref_id'])) {
        $matched++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bank Import</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Cash &amp; Bank</p>
            <h1><?php echo ks_icon('upload', 'ks-icon', 26); ?> Bank import</h1>
            <p class="lede">Upload CSV / OFX / QIF / MT940 statements, review lines, and suggest ledger or cheque matches.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Imports</span><strong><?php echo count($imports); ?></strong></div>
            <?php if ($import): ?>
            <div><span class="finance-meta-label">Lines</span><strong><?php echo count($lines); ?></strong></div>
            <div><span class="finance-meta-label">Matched</span><strong><?php echo $matched; ?></strong></div>
            <?php endif; ?>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/CashBankSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <?php if ($canAct): ?>
    <form method="post" enctype="multipart/form-data" class="ks-sheet mb-3" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="upload">
        <h3 style="margin-top:0;">Upload statement</h3>
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label" for="format">Format</label>
                <select class="form-select" id="format" name="format" data-no-search="1">
                    <option value="auto">Auto-detect</option>
                    <option value="csv">CSV</option>
                    <option value="ofx">OFX</option>
                    <option value="qif">QIF</option>
                    <option value="mt940">MT940</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="bank_account_id">Bank account</label>
                <select class="form-select mb-2" id="bank_account_id" name="bank_account_id">
                    <?php foreach (finance_bank_accounts($conn, 'district', true) as $b): ?>
                        <option value="<?php echo (int) $b['id']; ?>"<?php echo (int) $b['is_primary'] === 1 ? ' selected' : ''; ?>><?php echo h(finance_bank_label($b)); ?></option>
                    <?php endforeach; ?>
                </select>
                <label class="form-label" for="account_label">Account label</label>
                <input class="form-control" id="account_label" name="account_label" maxlength="120" placeholder="District bank">
            </div>
            <div class="col-md-5">
                <label class="form-label" for="import_file">File</label>
                <input type="file" class="form-control" id="import_file" name="import_file" accept=".csv,.ofx,.qif,.txt,.sta,.mt940">
            </div>
            <div class="col-12">
                <label class="form-label" for="paste_content">Or paste content</label>
                <textarea class="form-control" id="paste_content" name="paste_content" rows="5" placeholder="Paste CSV / OFX / QIF / MT940 text"></textarea>
            </div>
        </div>
        <button class="btn btn-primary mt-3" type="submit">Import</button>
    </form>
    <?php endif; ?>

    <?php if ($import): ?>
    <div class="ks-sheet mb-3">
        <h3 style="margin-top:0;">Import #<?php echo (int) $import['id']; ?> · <?php echo h($import['source_name']); ?></h3>
        <p class="hint mb-2"><?php echo h($import['format']); ?> · <?php echo (int) $import['line_count']; ?> lines · matched <?php echo (int) ($import['matched_count'] ?? 0); ?></p>
        <div class="table-responsive">
            <table class="table table-sm table-striped mb-0" data-ks-table data-ks-search="1" data-page-length="50">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th class="finance-amount">Amount</th>
                        <th>Description</th>
                        <th>Match</th>
                        <th>Score</th>
                        <th class="no-export no-sort">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($lines as $ln): ?>
                    <tr>
                        <td><?php echo h($ln['line_date'] ?? ''); ?></td>
                        <td class="finance-amount"><?php echo h(finance_lkr($ln['amount'])); ?></td>
                        <td><?php echo h($ln['description']); ?></td>
                        <td><?php echo !empty($ln['match_ref_id']) ? h(($ln['match_type'] ?? '') . ' #' . $ln['match_ref_id']) : '—'; ?></td>
                        <td><?php echo isset($ln['match_score']) ? h((string) round((float) $ln['match_score'], 1)) : '—'; ?></td>
                        <td>
                            <?php if ($canAct): ?>
                            <form method="post" class="d-inline"><?php echo csrf_field(); ?>
                                <input type="hidden" name="do" value="rematch">
                                <input type="hidden" name="line_id" value="<?php echo (int) $ln['id']; ?>">
                                <input type="hidden" name="import_id" value="<?php echo (int) $importId; ?>">
                                <button class="btn btn-sm btn-secondary" type="submit">Suggest</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-page-length="25" data-order-col="0" data-order-dir="desc">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Source</th>
                    <th>Format</th>
                    <th>Account</th>
                    <th>Lines</th>
                    <th>Matched</th>
                    <th>By</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($imports as $im): ?>
                <tr>
                    <td><?php echo (int) $im['id']; ?></td>
                    <td><?php echo h($im['source_name']); ?></td>
                    <td><?php echo h($im['format']); ?></td>
                    <td><?php echo h($im['account_label']); ?></td>
                    <td><?php echo (int) $im['line_count']; ?></td>
                    <td><?php echo (int) ($im['matched_count'] ?? 0); ?></td>
                    <td><?php echo h($im['recorded_by']); ?></td>
                    <td><a class="btn btn-sm btn-secondary" href="FinanceBankImport.php?id=<?php echo (int) $im['id']; ?>">Review</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_finance_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
</body>
</html>
