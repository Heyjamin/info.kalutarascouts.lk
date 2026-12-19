<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_procurement_schema($conn);

$flash = flash_pull();
$error = '';
$canAct = finance_can_suppliers($conn);
$suppliers = finance_supplier_list($conn, true);
$importId = request_int('id', 0, 'GET');
$lines = [];
$import = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAct) {
    $guardError = null;
    if (!form_guard('finance-edi', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $content = '';
        $sourceName = 'paste.csv';
        if (!empty($_FILES['edi_file']['tmp_name']) && is_uploaded_file($_FILES['edi_file']['tmp_name'])) {
            $content = (string) file_get_contents($_FILES['edi_file']['tmp_name']);
            $sourceName = substr((string) ($_FILES['edi_file']['name'] ?? 'upload.csv'), 0, 160);
        } else {
            $content = (string) ($_POST['paste_content'] ?? '');
        }
        $map = [
            'supplier_invoice_no' => request_string('map_supplier_invoice_no', 40) ?: 'supplier_invoice_no',
            'invoice_date' => request_string('map_invoice_date', 40) ?: 'invoice_date',
            'po_no' => request_string('map_po_no', 40) ?: 'po_no',
            'sku' => request_string('map_sku', 40) ?: 'sku',
            'description' => request_string('map_description', 40) ?: 'description',
            'qty' => request_string('map_qty', 40) ?: 'qty',
            'unit_cost' => request_string('map_unit_cost', 40) ?: 'unit_cost',
            'amount' => request_string('map_amount', 40) ?: 'amount',
        ];
        $result = finance_edi_import_csv(
            $conn,
            $content,
            $map,
            request_int('supplier_id', 0) ?: null,
            $sourceName
        );
        if (!empty($result['ok'])) {
            flash_set('success', 'Staged ' . (int) ($result['row_count'] ?? 0) . ' EDI rows.');
            header('Location: FinanceEdiImport.php?id=' . (int) $result['id']);
            exit();
        }
        $error = $result['error'] ?? 'EDI import failed.';
    }
}

if ($importId > 0) {
    $stmt = $conn->prepare('SELECT * FROM finance_edi_import WHERE id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $importId);
        $stmt->execute();
        $res = $stmt->get_result();
        $import = $res ? $res->fetch_assoc() : null;
        $stmt->close();
    }
    if ($import) {
        $lines = finance_edi_import_lines($conn, $importId);
    }
}

$imports = [];
$ir = @$conn->query('SELECT * FROM finance_edi_import ORDER BY id DESC LIMIT 40');
while ($ir && ($row = $ir->fetch_assoc())) {
    $imports[] = $row;
}
if ($ir) {
    $ir->free();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EDI Import</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Procurement</p>
            <h1><?php echo ks_icon('file-input', 'ks-icon', 26); ?> EDI / CSV import</h1>
            <p class="lede">Stage supplier invoice lines from CSV for review before creating AP documents.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Imports</span><strong><?php echo count($imports); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ProcurementSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <?php if ($canAct): ?>
    <form method="post" enctype="multipart/form-data" class="ks-sheet mb-3" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <h3 style="margin-top:0;">Upload CSV</h3>
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label class="form-label" for="supplier_id">Supplier (optional)</label>
                <select class="form-select" id="supplier_id" name="supplier_id">
                    <option value="">—</option>
                    <?php foreach ($suppliers as $s): ?>
                        <option value="<?php echo (int) $s['id']; ?>"><?php echo h($s['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="edi_file">CSV file</label>
                <input type="file" class="form-control" id="edi_file" name="edi_file" accept=".csv,text/csv">
            </div>
        </div>
        <details class="mb-3">
            <summary>Column map</summary>
            <div class="row g-2 mt-2">
                <?php foreach (['supplier_invoice_no','invoice_date','po_no','sku','description','qty','unit_cost','amount'] as $f): ?>
                <div class="col-md-3">
                    <label class="form-label" for="map_<?php echo h($f); ?>"><?php echo h($f); ?></label>
                    <input class="form-control" id="map_<?php echo h($f); ?>" name="map_<?php echo h($f); ?>" value="<?php echo h($f); ?>">
                </div>
                <?php endforeach; ?>
            </div>
        </details>
        <div class="mb-3">
            <label class="form-label" for="paste_content">Or paste CSV</label>
            <textarea class="form-control" id="paste_content" name="paste_content" rows="5"></textarea>
        </div>
        <button class="btn btn-primary" type="submit">Stage import</button>
    </form>
    <?php endif; ?>

    <?php if ($import): ?>
    <div class="ks-sheet mb-3">
        <h3 style="margin-top:0;">Import #<?php echo (int) $import['id']; ?> · <?php echo h($import['source_name']); ?></h3>
        <p class="hint"><?php echo h($import['status']); ?> · <?php echo (int) $import['row_count']; ?> rows</p>
        <div class="table-responsive">
            <table class="table table-sm table-striped mb-0" data-ks-table data-page-length="50">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Inv #</th>
                        <th>Date</th>
                        <th>PO</th>
                        <th>SKU</th>
                        <th>Description</th>
                        <th class="finance-amount">Qty</th>
                        <th class="finance-amount">Cost</th>
                        <th class="finance-amount">Amount</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($lines as $ln): ?>
                    <tr>
                        <td><?php echo (int) $ln['line_no']; ?></td>
                        <td><?php echo h($ln['supplier_invoice_no']); ?></td>
                        <td><?php echo h($ln['invoice_date'] ?? ''); ?></td>
                        <td><?php echo h($ln['po_no']); ?></td>
                        <td><?php echo h($ln['sku']); ?></td>
                        <td><?php echo h($ln['description']); ?></td>
                        <td class="finance-amount"><?php echo h((string) $ln['qty']); ?></td>
                        <td class="finance-amount"><?php echo h(finance_lkr($ln['unit_cost'])); ?></td>
                        <td class="finance-amount"><?php echo h(finance_lkr($ln['amount'])); ?></td>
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
                    <th>Status</th>
                    <th>Rows</th>
                    <th>By</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($imports as $im): ?>
                <tr>
                    <td><?php echo (int) $im['id']; ?></td>
                    <td><?php echo h($im['source_name']); ?></td>
                    <td><?php echo h($im['status']); ?></td>
                    <td><?php echo (int) $im['row_count']; ?></td>
                    <td><?php echo h($im['recorded_by']); ?></td>
                    <td><a class="btn btn-sm btn-secondary" href="FinanceEdiImport.php?id=<?php echo (int) $im['id']; ?>">Review</a></td>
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
