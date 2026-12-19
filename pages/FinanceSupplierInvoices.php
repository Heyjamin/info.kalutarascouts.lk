<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_procurement_schema($conn);

$flash = flash_pull();
$error = '';
$canAct = finance_can_suppliers($conn);
$suppliers = finance_supplier_list($conn, true);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAct) {
    $guardError = null;
    $action = request_enum('do', ['create', 'post'], '');
    if (!form_guard('finance-supplier-inv', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($action === 'post') {
        $result = finance_supplier_invoice_post($conn, request_int('invoice_id', 0), request_string('override_remarks', 255));
        if (!empty($result['ok'])) {
            flash_set('success', 'Supplier invoice posted to AP.');
            header('Location: FinanceSupplierInvoices.php');
            exit();
        }
        $error = $result['error'] ?? 'Post failed.';
    } elseif ($action === 'create') {
        $descs = $_POST['line_desc'] ?? [];
        $qtys = $_POST['line_qty'] ?? [];
        $costs = $_POST['line_cost'] ?? [];
        $amts = $_POST['line_amount'] ?? [];
        $lines = [];
        if (is_array($descs)) {
            foreach ($descs as $i => $desc) {
                $desc = trim((string) $desc);
                if ($desc === '') {
                    continue;
                }
                $lines[] = [
                    'description' => $desc,
                    'qty' => (float) (finance_parse_money_input(is_array($qtys) ? (string) ($qtys[$i] ?? '') : '', true, 0.0) ?? 0),
                    'unit_cost' => (float) (finance_parse_money_input(is_array($costs) ? (string) ($costs[$i] ?? '') : '', true, 0.0) ?? 0),
                    'amount' => (float) (finance_parse_money_input(is_array($amts) ? (string) ($amts[$i] ?? '') : '', true, 0.0) ?? 0),
                ];
            }
        }
        $tax = finance_parse_money_input(request_string('tax', 20), true, 0.0);
        $result = finance_supplier_invoice_create(
            $conn,
            request_int('supplier_id', 0),
            request_string('invoice_date', 12) ?: date('Y-m-d'),
            $lines,
            request_int('po_id', 0) ?: null,
            request_int('grn_id', 0) ?: null,
            request_string('supplier_invoice_no', 80),
            request_string('due_date', 12) ?: null,
            (float) ($tax ?? 0),
            request_string('memo', 255)
        );
        if (!empty($result['ok'])) {
            flash_set('success', 'Draft invoice ' . ($result['doc_no'] ?? '') . ' created.');
            header('Location: FinanceSupplierInvoices.php');
            exit();
        }
        $error = $result['error'] ?? 'Create failed.';
    }
}

$invoices = [];
$ir = @$conn->query(
    'SELECT i.*, s.name AS supplier_name FROM finance_supplier_invoice i
     INNER JOIN finance_supplier s ON s.id = i.supplier_id
     ORDER BY i.id DESC LIMIT 80'
);
while ($ir && ($row = $ir->fetch_assoc())) {
    $invoices[] = $row;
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
    <title>Supplier Invoices</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Procurement</p>
            <h1><?php echo ks_icon('file-text', 'ks-icon', 26); ?> Supplier invoices</h1>
            <p class="lede">Draft AP invoices linked to PO/GRN, then post after three-way match.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Invoices</span><strong><?php echo count($invoices); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ProcurementSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>
    <?php render_finance_capability_notice($canAct, 'Suppliers & supplier invoices'); ?>

    <?php if ($canAct): ?>
    <form method="post" class="ks-sheet mb-3" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="create">
        <h3 style="margin-top:0;">New supplier invoice</h3>
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label class="form-label" for="supplier_id">Supplier</label>
                <select class="form-select" id="supplier_id" name="supplier_id" required>
                    <option value="">—</option>
                    <?php foreach ($suppliers as $s): ?>
                        <option value="<?php echo (int) $s['id']; ?>"><?php echo h($s['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="invoice_date">Invoice date</label>
                <input type="date" class="form-control" id="invoice_date" name="invoice_date" value="<?php echo h(date('Y-m-d')); ?>" required>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="due_date">Due date</label>
                <input type="date" class="form-control" id="due_date" name="due_date">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="po_id">PO id</label>
                <input class="form-control" id="po_id" name="po_id">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="grn_id">GRN id</label>
                <input class="form-control" id="grn_id" name="grn_id">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="supplier_invoice_no">Supplier inv #</label>
                <input class="form-control" id="supplier_invoice_no" name="supplier_invoice_no" maxlength="80">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="tax">Tax</label>
                <input class="form-control finance-money-input" id="tax" name="tax" data-finance-money value="0">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="memo">Memo</label>
                <input class="form-control" id="memo" name="memo" maxlength="255">
            </div>
        </div>
        <table class="table table-sm">
            <thead><tr><th>Description</th><th>Qty</th><th>Unit cost</th><th>Amount</th></tr></thead>
            <tbody>
            <?php for ($i = 0; $i < 4; $i++): ?>
                <tr>
                    <td><input class="form-control" name="line_desc[]"></td>
                    <td><input class="form-control" name="line_qty[]"></td>
                    <td><input class="form-control finance-money-input" name="line_cost[]" data-finance-money></td>
                    <td><input class="form-control finance-money-input" name="line_amount[]" data-finance-money></td>
                </tr>
            <?php endfor; ?>
            </tbody>
        </table>
        <button class="btn btn-primary" type="submit">Create draft</button>
    </form>
    <?php endif; ?>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-page-length="25" data-order-col="0" data-order-dir="desc">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Doc</th>
                    <th>Supplier</th>
                    <th>Date</th>
                    <th class="finance-amount">Total</th>
                    <th>Status</th>
                    <th>Match</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($invoices as $inv): ?>
                <tr>
                    <td><?php echo (int) $inv['id']; ?></td>
                    <td><?php echo h($inv['doc_no']); ?></td>
                    <td><?php echo h($inv['supplier_name']); ?></td>
                    <td><?php echo h($inv['invoice_date']); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($inv['total'])); ?></td>
                    <td><?php echo h($inv['status']); ?></td>
                    <td><?php echo h($inv['match_status'] ?? '—'); ?></td>
                    <td class="text-nowrap">
                        <a class="btn btn-sm btn-secondary" href="FinanceThreeWayMatch.php?invoice_id=<?php echo (int) $inv['id']; ?>">Match</a>
                        <?php if ($canAct && ($inv['status'] ?? '') === 'draft'): ?>
                        <form method="post" class="d-inline"><?php echo csrf_field(); ?>
                            <input type="hidden" name="do" value="post">
                            <input type="hidden" name="invoice_id" value="<?php echo (int) $inv['id']; ?>">
                            <input type="hidden" name="override_remarks" value="">
                            <button class="btn btn-sm btn-primary" type="submit">Post AP</button>
                        </form>
                        <?php endif; ?>
                    </td>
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
