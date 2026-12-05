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
$isAdmin = role_is_admin(app_role());
$canCollect = finance_can_collect($conn);

$remitPct = $collected > 0.009 ? (int) min(100, round(($remitted / $collected) * 100)) : 0;
$collectionOpen = $collection === 'open';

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

$statusLabel = static function (string $status): string {
    return match ($status) {
        'pending_auth' => 'Awaiting authorisation',
        'authorized', 'pending_dc' => 'Awaiting DC approval',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'cancelled' => 'Cancelled',
        default => $status,
    };
};

$actions = [];
if ($canCollect) {
    $actions[] = ['href' => 'InvoiceCreate.php', 'title' => 'New invoice', 'desc' => 'Collect census, donation or other cash', 'tone' => 'primary'];
    $actions[] = ['href' => 'CensusBulkCollect.php', 'title' => 'Bulk census', 'desc' => 'Mark many register numbers paid', 'tone' => ''];
    $actions[] = ['href' => 'FinanceCashBank.php', 'title' => 'Cash & bank', 'desc' => 'Deposit cash to the district account', 'tone' => ''];
}
$actions[] = ['href' => 'CensusUnpaid.php', 'title' => 'Unpaid census', 'desc' => 'Who still owes for ' . $year, 'tone' => ''];
$actions[] = ['href' => 'FinanceWithdrawals.php', 'title' => 'Withdrawals', 'desc' => 'General payouts and Pay NHQ', 'tone' => count($pending) ? 'warn' : ''];
$actions[] = ['href' => 'FinanceBankRecon.php', 'title' => 'Bank reconciliation', 'desc' => 'Monthly statement match', 'tone' => ''];
$actions[] = ['href' => 'FinanceReportStatus.php', 'title' => 'Current status', 'desc' => 'As-at snapshot · print or CSV', 'tone' => ''];
$actions[] = ['href' => 'FinanceReportAnnual.php?fy=' . rawurlencode($fy), 'title' => 'Annual report', 'desc' => 'Financial year ' . $fy, 'tone' => ''];
if ($isAdmin) {
    $actions[] = ['href' => 'CensusFees.php', 'title' => 'Census fees', 'desc' => 'Scout and leader fee schedule', 'tone' => ''];
    $actions[] = ['href' => 'CensusCollection.php', 'title' => 'Collection status', 'desc' => 'Open or finish census year', 'tone' => ''];
    $actions[] = ['href' => 'FinanceSettings.php', 'title' => 'Settings', 'desc' => 'FY, officer, bank, capabilities', 'tone' => ''];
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
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">District treasury</p>
            <h1>Finance</h1>
            <p class="lede">Cash, bank, census collections held for NHQ, invoices and payment vouchers — separate from the programme dashboard.</p>
        </div>
        <div class="finance-hero-meta">
            <div>
                <span class="finance-meta-label">Financial year</span>
                <strong><?php echo h($fy); ?></strong>
            </div>
            <div>
                <span class="finance-meta-label">Census year</span>
                <strong><?php echo (int) $year; ?></strong>
            </div>
            <div>
                <span class="finance-meta-label">Collection</span>
                <strong class="finance-pill <?php echo $collectionOpen ? 'is-open' : 'is-done'; ?>">
                    <?php echo $collectionOpen ? 'Open' : 'Finished'; ?>
                </strong>
            </div>
        </div>
    </header>

    <?php render_flash($flash); ?>

    <?php if ($undep['warning']): ?>
        <div class="finance-banner is-warn" role="status">
            <div>
                <strong>Undeposited cash</strong>
                <p>Rs. <?php echo h(finance_money($undep['cash'])); ?> has been on hand for about <?php echo (int) $undep['days']; ?> days. Deposit to the district bank promptly.</p>
            </div>
            <?php if ($canCollect): ?>
                <a class="btn btn-primary" href="FinanceCashBank.php">Deposit now</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <section class="dash-zone" aria-label="Balances">
        <div class="dash-zone-head">
            <h2>Balances</h2>
            <p>Live positions across cash, bank and custodial liability</p>
        </div>
        <div class="dash-kpi-row">
            <article class="dash-kpi">
                <span class="dash-kpi-label">Cash on hand</span>
                <strong class="dash-kpi-value">Rs.&nbsp;<?php echo h(finance_money($balances['cash_on_hand'])); ?></strong>
                <span class="dash-kpi-meta">Awaiting bank deposit</span>
            </article>
            <article class="dash-kpi is-primary">
                <span class="dash-kpi-label">District bank</span>
                <strong class="dash-kpi-value">Rs.&nbsp;<?php echo h(finance_money($balances['bank'])); ?></strong>
                <span class="dash-kpi-meta">Scout association account</span>
            </article>
            <article class="dash-kpi is-warn">
                <span class="dash-kpi-label">Due to NHQ</span>
                <strong class="dash-kpi-value">Rs.&nbsp;<?php echo h(finance_money($balances['due_to_nhq'])); ?></strong>
                <span class="dash-kpi-meta">Census held for remittance</span>
            </article>
            <article class="dash-kpi is-ok">
                <span class="dash-kpi-label">Unrestricted headroom</span>
                <strong class="dash-kpi-value">Rs.&nbsp;<?php echo h(finance_money($headroom)); ?></strong>
                <span class="dash-kpi-meta">Bank less Due to NHQ</span>
            </article>
        </div>
    </section>

    <section class="dash-zone" aria-label="Census remittance">
        <div class="dash-zone-head">
            <h2>Census <?php echo (int) $year; ?></h2>
            <p>Collected for NHQ · remitted · still outstanding</p>
        </div>
        <div class="ks-sheet finance-census-panel">
            <div class="finance-census-stats">
                <div>
                    <span class="finance-meta-label">Collected</span>
                    <strong>Rs. <?php echo h(finance_money($collected)); ?></strong>
                </div>
                <div>
                    <span class="finance-meta-label">Remitted</span>
                    <strong>Rs. <?php echo h(finance_money($remitted)); ?></strong>
                </div>
                <div>
                    <span class="finance-meta-label">Outstanding</span>
                    <strong>Rs. <?php echo h(finance_money($outstanding)); ?></strong>
                </div>
                <div>
                    <span class="finance-meta-label">Remitted share</span>
                    <strong><?php echo $remitPct; ?>%</strong>
                </div>
            </div>
            <div class="finance-progress" aria-hidden="true">
                <span style="width:<?php echo $remitPct; ?>%;"></span>
            </div>
            <p class="finance-census-note">
                <?php if ($collectionOpen): ?>
                    Collection is <strong>open</strong>. You may deposit census cash to the district bank; NHQ remittance unlocks when an administrator finishes the year.
                <?php else: ?>
                    Collection is <strong>finished</strong>. Request Pay NHQ from Withdrawals when ready (authorise, then DC approve).
                <?php endif; ?>
            </p>
        </div>
    </section>

    <section class="dash-zone" aria-label="Finance actions">
        <div class="dash-zone-head">
            <h2>Workspace</h2>
            <p>Open the task you need — collections, banking, approvals and reports</p>
        </div>
        <div class="finance-action-grid">
            <?php foreach ($actions as $a): ?>
                <a class="finance-action <?php echo h($a['tone']); ?>" href="<?php echo h($a['href']); ?>">
                    <strong><?php echo h($a['title']); ?></strong>
                    <span><?php echo h($a['desc']); ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="dash-zone" aria-label="Activity">
        <div class="dash-zone-head">
            <h2>Recent activity</h2>
            <p>Latest invoices and payouts waiting for approval</p>
        </div>
        <div class="dash-grid">
            <section class="ks-sheet dash-panel dash-span-6">
                <div class="dash-panel-head">
                    <div>
                        <h3>Recent invoices</h3>
                        <p>Last 8 receipts</p>
                    </div>
                    <?php if ($canCollect): ?>
                        <a class="btn btn-sm btn-primary" href="InvoiceCreate.php">New</a>
                    <?php endif; ?>
                </div>
                <div class="table-responsive finance-table-wrap">
                    <table class="table table-sm finance-table">
                        <thead>
                            <tr><th>Invoice</th><th>Date</th><th>Payer</th><th class="text-end">Amount</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($recentInv as $inv): ?>
                            <tr>
                                <td><a href="InvoiceView.php?id=<?php echo (int) $inv['id']; ?>"><?php echo h($inv['invoice_no']); ?></a>
                                    <?php if ($inv['status'] === 'void'): ?><span class="finance-tag is-void">Void</span><?php endif; ?>
                                </td>
                                <td><?php echo h($inv['invoice_date']); ?></td>
                                <td><?php echo h($inv['payer_name'] ?: '—'); ?></td>
                                <td class="text-end">Rs.&nbsp;<?php echo h(finance_money($inv['total'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$recentInv): ?>
                            <tr><td colspan="4" class="finance-empty">No invoices yet. Issue one when you collect cash.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="ks-sheet dash-panel dash-span-6">
                <div class="dash-panel-head">
                    <div>
                        <h3>Pending approvals</h3>
                        <p><?php echo count($pending); ?> open request<?php echo count($pending) === 1 ? '' : 's'; ?></p>
                    </div>
                    <a class="btn btn-sm btn-secondary" href="FinanceWithdrawals.php">Open queue</a>
                </div>
                <div class="table-responsive finance-table-wrap">
                    <table class="table table-sm finance-table">
                        <thead>
                            <tr><th>#</th><th class="text-end">Amount</th><th>Status</th><th>Purpose</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($pending as $w): ?>
                            <tr>
                                <td><a href="FinanceWithdrawals.php">#<?php echo (int) $w['id']; ?></a></td>
                                <td class="text-end">Rs.&nbsp;<?php echo h(finance_money($w['amount'])); ?></td>
                                <td><span class="finance-tag"><?php echo h($statusLabel((string) $w['status'])); ?></span></td>
                                <td><?php echo h($w['description']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$pending): ?>
                            <tr><td colspan="4" class="finance-empty">Nothing waiting for authorisation or DC approval.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </section>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
