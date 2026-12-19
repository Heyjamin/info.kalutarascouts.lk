<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_procurement_schema($conn);

$flash = flash_pull();
$error = '';
$canAct = finance_can_grn($conn) || finance_can_suppliers($conn) || finance_can_po($conn);
$invoiceId = request_int('invoice_id', 0, 'GET');
$runId = 0;
$run = null;
$matchLines = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAct) {
    $guardError = null;
    $action = request_enum('do', ['match', 'post'], '');
    if (!form_guard('finance-3way', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($action === 'match') {
        $invoiceId = request_int('invoice_id', 0);
        $result = finance_match_run_for_invoice($conn, $invoiceId);
        if (!empty($result['ok'])) {
            flash_set('success', 'Match run #' . (int) ($result['run_id'] ?? 0) . ' → ' . ($result['status'] ?? ''));
            header('Location: FinanceThreeWayMatch.php?invoice_id=' . $invoiceId);
            exit();
        }
        $error = $result['error'] ?? 'Match failed.';
    } elseif ($action === 'post') {
        $invoiceId = request_int('invoice_id', 0);
        $result = finance_supplier_invoice_post($conn, $invoiceId, request_string('override_remarks', 255));
        if (!empty($result['ok'])) {
            flash_set('success', 'Invoice posted to AP.');
            header('Location: FinanceThreeWayMatch.php?invoice_id=' . $invoiceId);
            exit();
        }
        $error = $result['error'] ?? 'Post failed.';
    }
}

$invoice = $invoiceId > 0 ? finance_supplier_invoice_get($conn, $invoiceId) : null;
$invLines = $invoice ? finance_supplier_invoice_lines($conn, $invoiceId) : [];
if ($invoice && !empty($invoice['match_run_id'])) {
    $runId = (int) $invoice['match_run_id'];
    $rs = @$conn->query('SELECT * FROM finance_match_run WHERE id = ' . $runId . ' LIMIT 1');
    $run = $rs ? $rs->fetch_assoc() : null;
    if ($rs) {
        $rs->free();
    }
    $ml = @$conn->query('SELECT * FROM finance_match_line WHERE run_id = ' . $runId . ' ORDER BY id');
    while ($ml && ($row = $ml->fetch_assoc())) {
        $matchLines[] = $row;
    }
    if ($ml) {
        $ml->free();
    }
}

$drafts = [];
$dr = @$conn->query(
    "SELECT i.id, i.doc_no, i.total, i.match_status, s.name AS supplier_name
     FROM finance_supplier_invoice i
     INNER JOIN finance_supplier s ON s.id = i.supplier_id
     WHERE i.status = 'draft' ORDER BY i.id DESC LIMIT 40"
);
while ($dr && ($row = $dr->fetch_assoc())) {
    $drafts[] = $row;
}
if ($dr) {
    $dr->free();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Three-way Match</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Procurement</p>
            <h1><?php echo ks_icon('git-compare', 'ks-icon', 26); ?> Three-way match</h1>
            <p class="lede">Compare supplier invoice lines to linked PO and GRN quantities and amounts.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Draft invoices</span><strong><?php echo count($drafts); ?></strong></div>
            <?php if ($run): ?>
            <div><span class="finance-meta-label">Match status</span><strong><?php echo h($run['status']); ?></strong></div>
            <?php endif; ?>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ProcurementSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <form method="get" class="ks-sheet mb-3">
        <div class="row g-3 align-items-end">
            <div class="col-md-8">
                <label class="form-label" for="invoice_id">Supplier invoice</label>
                <select class="form-select" id="invoice_id" name="invoice_id" onchange="this.form.submit()">
                    <option value="">— Choose draft —</option>
                    <?php foreach ($drafts as $d): ?>
                        <option value="<?php echo (int) $d['id']; ?>" <?php echo $invoiceId === (int) $d['id'] ? 'selected' : ''; ?>>
                            <?php echo h($d['doc_no'] . ' · ' . $d['supplier_name'] . ' · ' . finance_lkr($d['total'])); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </form>

    <?php if ($invoice): ?>
    <div class="ks-sheet mb-3">
        <h3 style="margin-top:0;"><?php echo h($invoice['doc_no']); ?></h3>
        <p class="hint">PO #<?php echo (int) ($invoice['po_id'] ?? 0); ?> · GRN #<?php echo (int) ($invoice['grn_id'] ?? 0); ?> ·
            Total <?php echo h(finance_lkr($invoice['total'])); ?> · Status <?php echo h($invoice['status']); ?></p>
        <?php if ($canAct): ?>
        <div class="d-flex flex-wrap gap-2">
            <form method="post"><?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="match">
                <input type="hidden" name="invoice_id" value="<?php echo (int) $invoiceId; ?>">
                <button class="btn btn-primary" type="submit">Run match</button>
            </form>
            <?php if (($invoice['status'] ?? '') === 'draft'): ?>
            <form method="post" class="d-flex gap-2 align-items-center"><?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="post">
                <input type="hidden" name="invoice_id" value="<?php echo (int) $invoiceId; ?>">
                <input class="form-control" name="override_remarks" placeholder="Override remarks if not matched" maxlength="255" style="min-width:16rem">
                <button class="btn btn-outline-primary" type="submit">Post AP</button>
            </form>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <div class="ks-sheet mb-3">
        <h3 style="margin-top:0;">Invoice lines</h3>
        <table class="table table-sm">
            <thead><tr><th>Description</th><th class="finance-amount">Qty</th><th class="finance-amount">Amount</th></tr></thead>
            <tbody>
            <?php foreach ($invLines as $il): ?>
                <tr>
                    <td><?php echo h($il['description']); ?></td>
                    <td class="finance-amount"><?php echo h((string) $il['qty']); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($il['amount'])); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($matchLines): ?>
    <div class="ks-sheet">
        <h3 style="margin-top:0;">Match lines <?php echo $run ? '· ' . h($run['summary'] ?? '') : ''; ?></h3>
        <table class="table table-sm mb-0">
            <thead>
                <tr>
                    <th>Status</th>
                    <th class="finance-amount">PO qty</th>
                    <th class="finance-amount">GRN qty</th>
                    <th class="finance-amount">Inv qty</th>
                    <th class="finance-amount">PO amt</th>
                    <th class="finance-amount">GRN amt</th>
                    <th class="finance-amount">Inv amt</th>
                    <th>Notes</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($matchLines as $ml): ?>
                <tr>
                    <td><?php echo h($ml['status']); ?></td>
                    <td class="finance-amount"><?php echo h((string) $ml['po_qty']); ?></td>
                    <td class="finance-amount"><?php echo h((string) $ml['grn_qty']); ?></td>
                    <td class="finance-amount"><?php echo h((string) $ml['inv_qty']); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($ml['po_amount'])); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($ml['grn_amount'])); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($ml['inv_amount'])); ?></td>
                    <td><?php echo h($ml['notes']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_finance_scripts('../'); ?>
</body>
</html>
