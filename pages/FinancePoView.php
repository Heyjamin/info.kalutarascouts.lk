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
?>
<!DOCTYPE html>
<html lang="en">
<head>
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

    <div class="mb-2 d-flex flex-wrap gap-2">
        <a class="btn btn-secondary" href="FinancePurchaseOrders.php">All POs</a>
        <a class="btn btn-secondary" href="FinanceGit.php?po_id=<?php echo (int) $id; ?>">Mark GIT</a>
        <a class="btn btn-secondary" href="FinanceGrn.php?po_id=<?php echo (int) $id; ?>">Receive GRN</a>
        <?php if ($canAct && ($po['status'] ?? '') === 'draft'): ?>
        <form method="post" class="d-inline"><?php echo csrf_field(); ?>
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
