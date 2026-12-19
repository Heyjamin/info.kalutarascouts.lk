<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_procurement_schema($conn);

$flash = flash_pull();
$error = '';
$id = request_int('id', 0, 'GET');
$po = $id > 0 ? finance_po_get($conn, $id) : null;
if (!$po) {
    flash_set('error', 'Purchase order not found.');
    header('Location: FinancePurchaseOrders.php');
    exit();
}
$lines = finance_po_lines($conn, $id);
$canAct = finance_can_po($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAct) {
    $guardError = null;
    $action = request_enum('do', ['issue'], '');
    if (!form_guard('finance-po-view', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($action === 'issue') {
        $result = finance_po_issue($conn, $id);
        if (!empty($result['ok'])) {
            flash_set('success', 'PO issued.');
            header('Location: FinancePoView.php?id=' . $id);
            exit();
        }
        $error = $result['error'] ?? 'Issue failed.';
    }
    $po = finance_po_get($conn, $id) ?: $po;
}

$qtyOrdered = 0.0;
$qtyReceived = 0.0;
$qtyTransit = 0.0;
foreach ($lines as $ln) {
    $qtyOrdered += (float) ($ln['qty_ordered'] ?? 0);
    $qtyReceived += (float) ($ln['qty_received'] ?? 0);
    $qtyTransit += (float) ($ln['qty_in_transit'] ?? 0);
}

$invoiceDoc = '';
$invoiceId = 0;
$si = @$conn->prepare(
    "SELECT id, doc_no, status FROM finance_supplier_invoice
     WHERE po_id = ? AND status IN ('posted','paid','draft')
     ORDER BY FIELD(status,'posted','paid','draft'), id DESC LIMIT 1"
);
if ($si) {
    $si->bind_param('i', $id);
    $si->execute();
    $siRow = $si->get_result()->fetch_assoc();
    $si->close();
    if ($siRow) {
        $invoiceId = (int) $siRow['id'];
        $invoiceDoc = (string) ($siRow['doc_no'] ?? '');
    }
}
$invoicedPosted = $invoiceId > 0 && $invoiceDoc !== '';

$status = (string) ($po['status'] ?? 'draft');
$isCancelled = $status === 'cancelled';
$isDraft = $status === 'draft';
$isIssued = in_array($status, ['issued', 'partial', 'received'], true);
$hasGit = $qtyTransit > 0.0005;
$hasGrn = $qtyReceived > 0.0005 || in_array($status, ['partial', 'received'], true);

// Workflow: Draft → Issued → GIT (optional) → GRN → Invoiced
$steps = [
    [
        'key' => 'draft',
        'label' => 'Draft',
        'done' => !$isDraft && !$isCancelled,
        'href' => '',
    ],
    [
        'key' => 'issued',
        'label' => 'Issued',
        'done' => $isIssued,
        'href' => '',
    ],
    [
        'key' => 'git',
        'label' => 'GIT',
        'done' => $hasGit || $hasGrn,
        'href' => 'FinanceGit.php?po_id=' . $id,
        'title' => 'Goods in transit',
    ],
    [
        'key' => 'grn',
        'label' => 'GRN',
        'done' => $hasGrn,
        'href' => 'FinanceGrn.php?po_id=' . $id,
        'title' => 'Goods received note',
    ],
    [
        'key' => 'invoiced',
        'label' => 'Invoiced',
        'done' => $invoicedPosted,
        'href' => $invoiceId > 0
            ? ('FinanceSupplierInvoices.php?id=' . $invoiceId)
            : ('FinanceSupplierInvoices.php?po_id=' . $id),
        'title' => 'Supplier invoice',
    ],
];

// Mark the earliest incomplete step as current (GIT is skippable once GRN exists).
$foundCurrent = false;
foreach ($steps as $i => $st) {
    $steps[$i]['current'] = false;
    if ($isCancelled || !empty($st['done']) || $foundCurrent) {
        continue;
    }
    $steps[$i]['current'] = true;
    $foundCurrent = true;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo h($po['po_no']); ?></title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Procurement</p>
            <h1><?php echo ks_icon('clipboard-list', 'ks-icon', 26); ?> <?php echo h($po['po_no']); ?></h1>
            <p class="lede"><?php echo h($po['supplier_name'] ?? ''); ?> · <?php echo h($po['status']); ?></p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Order date</span><strong><?php echo h($po['order_date']); ?></strong></div>
            <div><span class="finance-meta-label">Total</span><strong><?php echo h(finance_lkr($po['total'])); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ProcurementSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <ol class="po-stepper" aria-label="Purchase order progress">
        <?php foreach ($steps as $idx => $st):
            $cls = [];
            if (!empty($st['done'])) {
                $cls[] = 'is-done';
            }
            if (!empty($st['current'])) {
                $cls[] = 'is-current';
            }
            $label = h($st['label']);
            $title = h($st['title'] ?? $st['label']);
            $href = (string) ($st['href'] ?? '');
            $canLink = $href !== '' && (empty($st['done']) || $st['key'] === 'invoiced');
        ?>
        <li class="<?php echo h(implode(' ', $cls)); ?>">
            <span class="po-step-mark" aria-hidden="true"><?php echo !empty($st['done']) ? '✓' : (string) ($idx + 1); ?></span>
            <?php if ($canLink && !empty($st['current'])): ?>
                <a class="po-step-label" href="<?php echo h($href); ?>" title="<?php echo $title; ?>"><?php echo $label; ?></a>
            <?php else: ?>
                <span class="po-step-label" title="<?php echo $title; ?>"><?php echo $label; ?></span>
            <?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ol>
    <?php if ($isCancelled): ?>
        <div class="alert alert-warning">This purchase order is cancelled.</div>
    <?php elseif ($invoiceDoc !== ''): ?>
        <p class="hint mb-3">Supplier invoice: <strong><?php echo h($invoiceDoc); ?></strong></p>
    <?php endif; ?>

    <div class="mb-2 d-flex flex-wrap gap-2">
        <a class="btn btn-secondary" href="FinancePurchaseOrders.php">All POs</a>
        <?php if ($isIssued): ?>
        <a class="btn btn-secondary" href="FinanceGit.php?po_id=<?php echo (int) $id; ?>">Mark GIT</a>
        <a class="btn btn-secondary" href="FinanceGrn.php?po_id=<?php echo (int) $id; ?>">Receive GRN</a>
        <a class="btn btn-secondary" href="FinanceSupplierInvoices.php?po_id=<?php echo (int) $id; ?>">Supplier invoice</a>
        <?php endif; ?>
        <?php if ($canAct && $isDraft): ?>
        <form method="post" class="d-inline" data-ks-confirm="Issue this purchase order?" data-ks-confirm-detail="The supplier can be fulfilled against this PO after issue.">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="do" value="issue">
            <button class="btn btn-primary" type="submit">Issue PO</button>
        </form>
        <?php endif; ?>
    </div>

    <div class="ks-sheet mb-3">
        <p class="mb-1"><strong>Expected:</strong> <?php echo h($po['expected_date'] ?? '—'); ?></p>
        <p class="mb-0"><strong>Memo:</strong> <?php echo h($po['memo'] ?? ''); ?></p>
    </div>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0">
            <thead>
                <tr>
                    <th>Line</th>
                    <th>Description</th>
                    <th class="finance-amount">Ordered</th>
                    <th class="finance-amount">Received</th>
                    <th class="finance-amount">In transit</th>
                    <th class="finance-amount">Unit cost</th>
                    <th class="finance-amount">Total</th>
                    <th>FA</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($lines as $ln): ?>
                <tr>
                    <td><?php echo (int) $ln['id']; ?></td>
                    <td><?php echo h($ln['description']); ?></td>
                    <td class="finance-amount"><?php echo h((string) $ln['qty_ordered']); ?></td>
                    <td class="finance-amount"><?php echo h((string) $ln['qty_received']); ?></td>
                    <td class="finance-amount"><?php echo h((string) $ln['qty_in_transit']); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($ln['unit_cost'])); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($ln['line_total'])); ?></td>
                    <td><?php echo !empty($ln['is_fixed_asset']) ? 'Yes' : ''; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_finance_scripts('../'); ?>
</body>
</html>
