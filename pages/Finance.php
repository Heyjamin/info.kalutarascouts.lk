<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);

$flash = flash_pull();
$balances = finance_balances($conn);
$year = census_current_year($conn);
$undep = finance_undeposited_info($conn);
$collection = census_collection_status($conn, $year);
$collected = census_nhq_collected($conn, $year);
$remitted = census_nhq_remitted($conn, $year);
$outstanding = census_nhq_outstanding($conn, $year);
$headroom = finance_unrestricted_headroom($conn);
$fy = finance_fy_label_for_date($conn, date('Y-m-d'));

$recentInv = [];
$res = @$conn->query('SELECT id, invoice_no, invoice_date, payer_name, total, status FROM finance_invoice ORDER BY id DESC LIMIT 8');
while ($res && ($row = $res->fetch_assoc())) {
    $recentInv[] = $row;
}
if ($res) {
    $res->free();
}
$pending = [];
$res = @$conn->query("SELECT id, amount, description, purpose_type, status, requested_by FROM finance_withdrawal WHERE status IN ('pending_auth','pending_dc','authorized') ORDER BY id DESC LIMIT 10");
while ($res && ($row = $res->fetch_assoc())) {
    $pending[] = $row;
}
if ($res) {
    $res->free();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finance</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2>Finance</h2>
            <p class="lede">District cash, bank, census fees due to NHQ, invoices and payment vouchers. Not part of the programme dashboard.</p>
        </div>
    </div>
    <?php render_flash($flash); ?>

    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="ks-sheet"><div class="hint">Cash on hand</div><strong>Rs. <?php echo h(finance_money($balances['cash_on_hand'])); ?></strong></div></div>
        <div class="col-md-3"><div class="ks-sheet"><div class="hint">Bank</div><strong>Rs. <?php echo h(finance_money($balances['bank'])); ?></strong></div></div>
        <div class="col-md-3"><div class="ks-sheet"><div class="hint">Due to NHQ</div><strong>Rs. <?php echo h(finance_money($balances['due_to_nhq'])); ?></strong></div></div>
        <div class="col-md-3"><div class="ks-sheet"><div class="hint">Unrestricted headroom</div><strong>Rs. <?php echo h(finance_money($headroom)); ?></strong></div></div>
    </div>

    <?php if ($undep['warning']): ?>
        <div class="alert alert-warning">Undeposited cash Rs. <?php echo h(finance_money($undep['cash'])); ?> has been on hand about <?php echo (int) $undep['days']; ?> days. Deposit promptly.</div>
    <?php endif; ?>

    <div class="ks-sheet mb-3">
        <h3 style="margin-top:0;">Census <?php echo (int) $year; ?> · collection <?php echo h($collection); ?></h3>
        <p>Collected Rs. <?php echo h(finance_money($collected)); ?> · Remitted Rs. <?php echo h(finance_money($remitted)); ?> · Outstanding Rs. <?php echo h(finance_money($outstanding)); ?></p>
        <div class="d-flex flex-wrap gap-2">
            <?php if (finance_can_collect($conn)): ?>
                <a class="btn btn-primary" href="InvoiceCreate.php">New invoice</a>
                <a class="btn btn-secondary" href="CensusBulkCollect.php">Bulk census collect</a>
                <a class="btn btn-secondary" href="FinanceCashBank.php">Cash &amp; bank</a>
            <?php endif; ?>
            <a class="btn btn-secondary" href="CensusUnpaid.php">Unpaid census</a>
            <a class="btn btn-secondary" href="FinanceWithdrawals.php">Withdrawals / Pay NHQ</a>
            <a class="btn btn-secondary" href="FinanceBankRecon.php">Bank reconciliation</a>
            <a class="btn btn-secondary" href="FinanceReportStatus.php">Current status</a>
            <a class="btn btn-secondary" href="FinanceReportAnnual.php?fy=<?php echo urlencode($fy); ?>">Annual FY <?php echo h($fy); ?></a>
            <?php if (role_is_admin(app_role())): ?>
                <a class="btn btn-secondary" href="CensusFees.php">Census fees</a>
                <a class="btn btn-secondary" href="CensusCollection.php">Collection status</a>
                <a class="btn btn-secondary" href="FinanceSettings.php">Finance settings</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="ks-sheet">
                <h3 style="margin-top:0;">Recent invoices</h3>
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead><tr><th>No.</th><th>Date</th><th>Payer</th><th>Total</th></tr></thead>
                        <tbody>
                        <?php foreach ($recentInv as $inv): ?>
                            <tr>
                                <td><a href="InvoiceView.php?id=<?php echo (int) $inv['id']; ?>"><?php echo h($inv['invoice_no']); ?></a></td>
                                <td><?php echo h($inv['invoice_date']); ?></td>
                                <td><?php echo h($inv['payer_name']); ?></td>
                                <td>Rs. <?php echo h(finance_money($inv['total'])); ?><?php if ($inv['status'] === 'void'): ?> <span class="hint">(void)</span><?php endif; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$recentInv): ?><tr><td colspan="4" class="hint">No invoices yet.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="ks-sheet">
                <h3 style="margin-top:0;">Pending approvals</h3>
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead><tr><th>#</th><th>Amount</th><th>Status</th><th>Purpose</th></tr></thead>
                        <tbody>
                        <?php foreach ($pending as $w): ?>
                            <tr>
                                <td><a href="FinanceWithdrawals.php"><?php echo (int) $w['id']; ?></a></td>
                                <td>Rs. <?php echo h(finance_money($w['amount'])); ?></td>
                                <td><?php echo h($w['status']); ?></td>
                                <td><?php echo h($w['description']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$pending): ?><tr><td colspan="4" class="hint">Nothing pending.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
