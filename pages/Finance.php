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
$canProcurement = finance_can_procurement($conn) || $isAdmin;
$canShop = finance_can_shop_cashier($conn) || finance_can_shop_supervisor($conn) || $isAdmin;

$remitPct = $collected > 0.009 ? (int) min(100, round(($remitted / $collected) * 100)) : 0;
$collectionOpen = $collection === 'open';

$recentInv = [];
$res = @$conn->query('SELECT id, invoice_no, invoice_date, payer_name, payer_type, total, status FROM finance_invoice ORDER BY id DESC LIMIT 100');
while ($res && ($row = $res->fetch_assoc())) {
    $recentInv[] = $row;
}
if ($res) {
    $res->free();
}
$pending = [];
$res = @$conn->query("SELECT id, amount, description, purpose_type, status, requested_by FROM finance_withdrawal WHERE status IN ('pending_auth','pending_dc','authorized') ORDER BY id DESC LIMIT 100");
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

/** Lucide icons for finance hub. */
$finIcon = static function (string $name): string {
    if (!function_exists('ks_fin_icon')) {
        require_once __DIR__ . '/../includes/icons.php';
    }
    return ks_fin_icon($name);
};

$dueCreditors = (float) ($balances['due_to_creditors'] ?? 0);
$kpis = [
    [
        'label' => 'Cash on hand',
        'value' => $balances['cash_on_hand'],
        'meta' => $undep['warning']
            ? ('On hand ~' . (int) $undep['days'] . ' days — deposit or spend via voucher')
            : 'May include census cash until remitted',
        'tone' => $undep['warning'] ? 'is-warn' : '',
        'icon' => 'cash',
    ],
    [
        'label' => 'District bank',
        'value' => $balances['bank'],
        'meta' => ($primaryBankCard = finance_bank_primary($conn))
            ? (finance_bank_label($primaryBankCard) . ' · headroom ' . finance_lkr($headroom))
            : ('Draw headroom ' . finance_lkr($headroom)),
        'tone' => 'is-primary',
        'icon' => 'bank',
    ],
    [
        'label' => 'Due to NHQ',
        'value' => $balances['due_to_nhq'],
        'meta' => 'Census held for remittance (custodial)',
        'tone' => 'is-warn',
        'icon' => 'nhq',
    ],
    [
        'label' => 'Due to creditors',
        'value' => $dueCreditors,
        'meta' => 'Staff credit notes to settle',
        'tone' => $dueCreditors > 0.009 ? 'is-warn' : 'is-ok',
        'icon' => 'credit',
    ],
];

$workspace = [];
if ($canCollect) {
    $workspace['collect'] = [
        'key' => 'collect',
        'label' => 'Collect',
        'icon' => 'invoice',
        'hint' => 'Issue invoices, bulk census receipts, and staff credit notes',
        'items' => [
            ['href' => 'InvoiceCreate.php', 'title' => 'New invoice', 'desc' => 'Collect census, donation or other cash', 'tone' => 'primary', 'icon' => 'invoice'],
            ['href' => 'CensusBulkCollect.php', 'title' => 'Bulk census CSV', 'desc' => 'Download template, fill, upload many payments', 'tone' => '', 'icon' => 'csv'],
            ['href' => 'CensusMembersForm.php', 'title' => 'Members information form', 'desc' => 'Excel census list, then upload the paid names', 'tone' => '', 'icon' => 'csv'],
            ['href' => 'FinanceCreditNotes.php', 'title' => 'Staff credit notes', 'desc' => 'Personal cash advances into the till', 'tone' => $dueCreditors > 0.009 ? 'warn' : '', 'icon' => 'credit'],
        ],
    ];
}
$followUpItems = [
    ['href' => 'CensusUnpaid.php', 'title' => 'Unpaid census', 'desc' => 'Who still owes for ' . $year, 'tone' => '', 'icon' => 'unpaid'],
    ['href' => 'FinanceWithdrawals.php', 'title' => 'Payment vouchers', 'desc' => 'Pay from cash or bank · Pay NHQ · Settle credits', 'tone' => count($pending) ? 'warn' : '', 'icon' => 'withdraw'],
    ['href' => 'FinanceBankRecon.php', 'title' => 'Bank reconciliation', 'desc' => 'Monthly statement match', 'tone' => '', 'icon' => 'recon'],
];
if (!$canCollect) {
    array_splice($followUpItems, 1, 0, [[
        'href' => 'CensusMembersForm.php',
        'title' => 'Members form',
        'desc' => 'Download the census eligible list for a scout group',
        'tone' => '',
        'icon' => 'csv',
    ]]);
}
if (!$canCollect && $dueCreditors > 0.009) {
    $followUpItems[] = [
        'href' => 'FinanceCreditNotes.php',
        'title' => 'Staff credit notes',
        'desc' => 'Outstanding personal advances',
        'tone' => 'warn',
        'icon' => 'credit',
    ];
}
$workspace['followup'] = [
    'key' => 'followup',
    'label' => 'Follow up',
    'icon' => 'withdraw',
    'hint' => 'Unpaid census · payment vouchers · bank reconciliation',
    'items' => $followUpItems,
];
$workspace['reports'] = [
    'key' => 'reports',
    'label' => 'Reports',
    'icon' => 'annual',
    'hint' => 'Chartered Accountant–standard financial statements · print/PDF or CSV',
    'items' => [
        ['href' => 'FinanceReportStatus.php', 'title' => 'Current status', 'desc' => 'As-at snapshot · print or CSV', 'tone' => '', 'icon' => 'status'],
        ['href' => 'FinanceReportAnnual.php?fy=' . rawurlencode($fy), 'title' => 'Annual report', 'desc' => 'Financial year ' . $fy . ' summary', 'tone' => '', 'icon' => 'annual'],
        ['href' => 'FinanceReportBalanceSheet.php?fy=' . rawurlencode($fy), 'title' => 'Annual Balance Sheet', 'desc' => 'Statement of Financial Position (FY ' . $fy . ')', 'tone' => '', 'icon' => 'scale'],
        ['href' => 'FinanceReportCashBook.php?fy=' . rawurlencode($fy), 'title' => 'Cash Book', 'desc' => 'Two-column Cash & Bank ledger with contra', 'tone' => '', 'icon' => 'book-open'],
        ['href' => 'FinanceReportBankTransactions.php?fy=' . rawurlencode($fy), 'title' => 'Bank Transactions', 'desc' => 'Bank ledger statement & headroom recon', 'tone' => '', 'icon' => 'bank'],
        ['href' => 'FinanceTrialBalance.php', 'title' => 'Trial balance', 'desc' => 'GAAP COA trial balance as at date', 'tone' => '', 'icon' => 'scale'],
    ],
];
if ($canShop) {
    $workspace['reports']['items'][] = [
        'href' => 'ShopReports.php',
        'title' => 'Scout Shop reports',
        'desc' => 'Daily sales · P&L · stock · drawer · audit',
        'tone' => '',
        'icon' => 'annual',
    ];
}
$canEditBank = finance_can_edit_bank_account($conn_wdb instanceof mysqli ? $conn_wdb : null);
if ($isAdmin) {
    $workspace['admin'] = [
        'key' => 'admin',
        'label' => 'Administration',
        'icon' => 'settings',
        'hint' => 'Fees, collection year, bank & officers, transaction edits & integrity',
        'items' => [
            ['href' => 'CensusFees.php', 'title' => 'Census fees', 'desc' => 'Scout and leader fee schedule', 'tone' => '', 'icon' => 'fees'],
            ['href' => 'CensusCollection.php', 'title' => 'Collection status', 'desc' => 'Open or finish census year', 'tone' => '', 'icon' => 'collection'],
            ['href' => 'FinanceBankAccount.php', 'title' => 'Bank & officers', 'desc' => 'Account, branch, officers · bank edit is ADC Admin only', 'tone' => 'primary', 'icon' => 'officers'],
            ['href' => 'FinanceSettings.php', 'title' => 'FY settings', 'desc' => 'Year end, opening balances, NHQ payee', 'tone' => '', 'icon' => 'settings'],
            ['href' => 'FinanceAdminTransactions.php', 'title' => 'Manage transactions', 'desc' => 'Admin edit / remove invoices, credits, vouchers & bank entries', 'tone' => 'warn', 'icon' => 'shield-alert'],
            ['href' => 'FinanceIntegrity.php', 'title' => 'Financial integrity', 'desc' => 'Scan & repair missing / partial ledger posts & recalculate balances', 'tone' => '', 'icon' => 'shield-check'],
            ['href' => 'SystemBackup.php', 'title' => 'System backup', 'desc' => 'Create and download weekly or monthly SQL backups', 'tone' => '', 'icon' => 'shield-check'],
        ],
    ];
} elseif ($canEditBank) {
    $workspace['admin'] = [
        'key' => 'admin',
        'label' => 'Bank account',
        'icon' => 'officers',
        'hint' => 'ADC Admin — update district bank details',
        'items' => [
            ['href' => 'FinanceBankAccount.php', 'title' => 'Bank account', 'desc' => 'Edit district bank details (password required)', 'tone' => 'primary', 'icon' => 'officers'],
        ],
    ];
}

$allowedTabs = array_merge(['overview'], array_keys($workspace));
$activeTab = request_enum('tab', $allowedTabs, 'overview', 'GET');

$heroTitle = 'Finance Hub';
$heroIcon = ks_icon('wallet', 'ks-icon', 26);
$heroDesc = 'Cash on hand and bank are separate. Collect or staff credit → cash; deposit or draw with the bank; pay by voucher from cash (or from bank when selected).';
if ($activeTab !== 'overview' && isset($workspace[$activeTab])) {
    $heroTitle = (string) $workspace[$activeTab]['label'];
    $heroIcon = $finIcon($workspace[$activeTab]['icon']);
    $heroDesc = (string) $workspace[$activeTab]['hint'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo h($heroTitle); ?> · Finance Hub</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">District treasury</p>
            <h1><?php echo $heroIcon; ?> <?php echo h($heroTitle); ?></h1>
            <p class="lede"><?php echo h($heroDesc); ?></p>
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

    <?php include __DIR__ . '/../components/FinanceNav.php'; ?>

    <?php render_flash($flash); ?>

    <?php if ($activeTab === 'overview'): ?>
        <?php if ($undep['warning']): ?>
            <div class="finance-banner is-warn" role="status">
                <div class="finance-banner-icon"><?php echo $finIcon('warn'); ?></div>
                <div class="finance-banner-copy">
                    <strong>Undeposited cash</strong>
                    <p><?php echo h(finance_lkr($undep['cash'])); ?> has been on hand for about <?php echo (int) $undep['days']; ?> days. Deposit to the district bank promptly.</p>
                </div>
                <?php if ($canCollect): ?>
                    <a class="btn btn-primary" href="FinanceCashBank.php"><?php echo ks_icon('arrow-down-to-line', 'ks-icon', 16); ?> Deposit now</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <section class="dash-zone finance-zone" aria-label="Balances">
            <div class="dash-zone-head">
                <h2><?php echo ks_icon('scale', 'ks-icon', 18); ?> Balances</h2>
                <p>Live positions across cash, bank and custodial liability</p>
            </div>
            <div class="dash-kpi-row finance-kpi-row">
                <?php foreach ($kpis as $kpi): ?>
                    <article class="dash-kpi finance-kpi <?php echo h($kpi['tone']); ?>">
                        <div class="finance-kpi-top">
                            <span class="finance-kpi-icon" aria-hidden="true"><?php echo $finIcon($kpi['icon']); ?></span>
                            <span class="dash-kpi-label"><?php echo h($kpi['label']); ?></span>
                        </div>
                        <strong class="dash-kpi-value finance-amount"><?php echo h(finance_lkr($kpi['value'])); ?></strong>
                        <span class="dash-kpi-meta"><?php echo h($kpi['meta']); ?></span>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="dash-zone finance-zone" aria-label="Modules">
            <div class="dash-zone-head">
                <h2><?php echo ks_icon('layout-grid', 'ks-icon', 18); ?> Modules</h2>
                <p>Accounting · procurement · assets · inventory · Scout Shop</p>
            </div>
            <div class="finance-action-grid">
                <a class="finance-action" href="FinanceCoa.php">
                    <span class="finance-action-icon" aria-hidden="true"><?php echo ks_icon('book-open', 'ks-icon', 18); ?></span>
                    <span class="finance-action-copy">
                        <strong>Accounting</strong>
                        <span>COA · journals · trial balance · cutover</span>
                    </span>
                    <span class="finance-action-chevron" aria-hidden="true"><?php echo ks_icon('chevron-right', 'ks-icon', 16); ?></span>
                </a>
                <?php if ($canProcurement): ?>
                <a class="finance-action" href="FinanceSuppliers.php">
                    <span class="finance-action-icon" aria-hidden="true"><?php echo ks_icon('truck', 'ks-icon', 18); ?></span>
                    <span class="finance-action-copy">
                        <strong>Procurement</strong>
                        <span>Suppliers · PO · GRN · GIT · 3-way match</span>
                    </span>
                    <span class="finance-action-chevron" aria-hidden="true"><?php echo ks_icon('chevron-right', 'ks-icon', 16); ?></span>
                </a>
                <?php endif; ?>
                <a class="finance-action" href="FinanceAssets.php">
                    <span class="finance-action-icon" aria-hidden="true"><?php echo ks_icon('building', 'ks-icon', 18); ?></span>
                    <span class="finance-action-copy">
                        <strong>Fixed assets</strong>
                        <span>Register · depreciation · revaluation</span>
                    </span>
                    <span class="finance-action-chevron" aria-hidden="true"><?php echo ks_icon('chevron-right', 'ks-icon', 16); ?></span>
                </a>
                <a class="finance-action" href="FinanceInventory.php">
                    <span class="finance-action-icon" aria-hidden="true"><?php echo ks_icon('package', 'ks-icon', 18); ?></span>
                    <span class="finance-action-copy">
                        <strong>Inventory</strong>
                        <span>SKU stock · cost · barcodes · adjustments</span>
                    </span>
                    <span class="finance-action-chevron" aria-hidden="true"><?php echo ks_icon('chevron-right', 'ks-icon', 16); ?></span>
                </a>
                <?php if ($canShop): ?>
                <a class="finance-action primary" href="ScoutShop.php">
                    <span class="finance-action-icon" aria-hidden="true"><?php echo ks_icon('store', 'ks-icon', 18); ?></span>
                    <span class="finance-action-copy">
                        <strong>Scout Shop</strong>
                        <span>Catalog · cashiers · POS · deliveries · reports</span>
                    </span>
                    <span class="finance-action-chevron" aria-hidden="true"><?php echo ks_icon('chevron-right', 'ks-icon', 16); ?></span>
                </a>
                <?php endif; ?>
                <?php if ($canCollect): ?>
                <a class="finance-action" href="FinanceCheques.php">
                    <span class="finance-action-icon" aria-hidden="true"><?php echo ks_icon('file-check', 'ks-icon', 18); ?></span>
                    <span class="finance-action-copy">
                        <strong>Cheques</strong>
                        <span>Cheque books · clear · void · stop</span>
                    </span>
                    <span class="finance-action-chevron" aria-hidden="true"><?php echo ks_icon('chevron-right', 'ks-icon', 16); ?></span>
                </a>
                <a class="finance-action" href="FinanceBankImport.php">
                    <span class="finance-action-icon" aria-hidden="true"><?php echo ks_icon('upload', 'ks-icon', 18); ?></span>
                    <span class="finance-action-copy">
                        <strong>Bank import</strong>
                        <span>CSV / OFX / QIF / MT940 statement lines</span>
                    </span>
                    <span class="finance-action-chevron" aria-hidden="true"><?php echo ks_icon('chevron-right', 'ks-icon', 16); ?></span>
                </a>
                <?php endif; ?>
            </div>
        </section>

        <section class="dash-zone finance-zone" aria-label="Census remittance">
            <div class="dash-zone-head">
                <h2><?php echo ks_icon('building-2', 'ks-icon', 18); ?> Census <?php echo (int) $year; ?></h2>
                <p>Collected for NHQ · remitted · still outstanding</p>
            </div>
            <div class="ks-sheet finance-census-panel">
                <div class="finance-census-stats">
                    <div>
                        <span class="finance-meta-label">Collected</span>
                        <strong class="finance-amount"><?php echo h(finance_lkr($collected)); ?></strong>
                    </div>
                    <div>
                        <span class="finance-meta-label">Remitted</span>
                        <strong class="finance-amount"><?php echo h(finance_lkr($remitted)); ?></strong>
                    </div>
                    <div>
                        <span class="finance-meta-label">Outstanding</span>
                        <strong class="finance-amount"><?php echo h(finance_lkr($outstanding)); ?></strong>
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

        <section class="dash-zone finance-zone" aria-label="Activity">
            <div class="dash-zone-head">
                <h2><?php echo ks_icon('activity', 'ks-icon', 18); ?> Recent activity</h2>
                <p>Latest invoices and payouts waiting for approval</p>
            </div>
            <div class="dash-grid">
                <section class="ks-sheet dash-panel dash-span-6">
                    <div class="dash-panel-head">
                        <div>
                            <h3>Recent invoices</h3>
                            <p>Latest receipts</p>
                        </div>
                        <?php if ($canCollect): ?>
                            <a class="btn btn-sm btn-primary" href="InvoiceCreate.php"><?php echo ks_icon('plus', 'ks-icon', 14); ?> New</a>
                        <?php endif; ?>
                    </div>
                    <div class="table-responsive finance-table-wrap">
                        <table class="table table-sm finance-table mb-0" data-ks-table data-ks-search="1"
                               data-export-title="Recent invoices" data-page-length="10" data-order-col="1" data-order-dir="desc">
                            <thead>
                                <tr><th>Invoice</th><th>Date</th><th>Payer</th><th class="text-end finance-amount">Amount (LKR)</th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($recentInv as $inv): ?>
                                <tr>
                                    <td><a href="InvoiceView.php?id=<?php echo (int) $inv['id']; ?>"><?php echo h($inv['invoice_no']); ?></a>
                                        <?php if ($inv['status'] === 'void'): ?><span class="finance-tag is-void">Void</span><?php endif; ?>
                                    </td>
                                    <td data-order="<?php echo h($inv['invoice_date']); ?>"><?php echo h($inv['invoice_date']); ?></td>
                                    <td><?php echo h($inv['payer_name'] ?: '—'); ?>
                                        <?php if (!empty($inv['payer_type'])): ?>
                                            <span class="hint" style="display:block"><?php echo h(finance_payer_type_label((string) $inv['payer_type'])); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end finance-amount" data-order="<?php echo h((string) $inv['total']); ?>"><?php echo h(finance_lkr($inv['total'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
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
                        <table class="table table-sm finance-table mb-0" data-ks-table data-ks-search="1"
                               data-export-title="Pending withdrawals" data-page-length="10" data-order-col="0" data-order-dir="desc">
                            <thead>
                                <tr><th>#</th><th class="text-end finance-amount">Amount (LKR)</th><th>Status</th><th>Purpose</th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($pending as $w): ?>
                                <tr>
                                    <td data-order="<?php echo (int) $w['id']; ?>"><a href="FinanceWithdrawals.php">#<?php echo (int) $w['id']; ?></a></td>
                                    <td class="text-end finance-amount" data-order="<?php echo h((string) $w['amount']); ?>"><?php echo h(finance_lkr($w['amount'])); ?></td>
                                    <td><span class="finance-tag"><?php echo h($statusLabel((string) $w['status'])); ?></span></td>
                                    <td><?php echo h($w['description']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </section>
    <?php else: ?>
        <?php $group = $workspace[$activeTab]; ?>
        <section class="dash-zone finance-zone" aria-label="<?php echo h($group['label']); ?>">
            <div class="finance-action-grid">
                <?php foreach ($group['items'] as $a): ?>
                    <a class="finance-action <?php echo h($a['tone']); ?>" href="<?php echo h($a['href']); ?>">
                        <span class="finance-action-icon" aria-hidden="true"><?php echo $finIcon($a['icon']); ?></span>
                        <span class="finance-action-copy">
                            <strong><?php echo h($a['title']); ?></strong>
                            <span><?php echo h($a['desc']); ?></span>
                        </span>
                        <span class="finance-action-chevron" aria-hidden="true"><?php echo ks_icon('chevron-right', 'ks-icon', 16); ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>

        <?php if ($activeTab === 'collect'): ?>
            <section class="dash-zone finance-zone" aria-label="Recent invoices">
                <section class="ks-sheet dash-panel">
                    <div class="dash-panel-head">
                        <div>
                            <h3>Recent invoices</h3>
                            <p>Latest receipts</p>
                        </div>
                        <a class="btn btn-sm btn-primary" href="InvoiceCreate.php"><?php echo ks_icon('plus', 'ks-icon', 14); ?> New invoice</a>
                    </div>
                    <div class="table-responsive finance-table-wrap">
                        <table class="table table-sm finance-table mb-0" data-ks-table data-ks-search="1"
                               data-export-title="Recent invoices" data-page-length="10" data-order-col="1" data-order-dir="desc">
                            <thead>
                                <tr><th>Invoice</th><th>Date</th><th>Payer</th><th class="text-end finance-amount">Amount (LKR)</th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($recentInv as $inv): ?>
                                <tr>
                                    <td><a href="InvoiceView.php?id=<?php echo (int) $inv['id']; ?>"><?php echo h($inv['invoice_no']); ?></a>
                                        <?php if ($inv['status'] === 'void'): ?><span class="finance-tag is-void">Void</span><?php endif; ?>
                                    </td>
                                    <td data-order="<?php echo h($inv['invoice_date']); ?>"><?php echo h($inv['invoice_date']); ?></td>
                                    <td><?php echo h($inv['payer_name'] ?: '—'); ?>
                                        <?php if (!empty($inv['payer_type'])): ?>
                                            <span class="hint" style="display:block"><?php echo h(finance_payer_type_label((string) $inv['payer_type'])); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end finance-amount" data-order="<?php echo h((string) $inv['total']); ?>"><?php echo h(finance_lkr($inv['total'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </section>
        <?php elseif ($activeTab === 'followup'): ?>
            <section class="dash-zone finance-zone" aria-label="Pending approvals">
                <section class="ks-sheet dash-panel">
                    <div class="dash-panel-head">
                        <div>
                            <h3>Pending approvals</h3>
                            <p><?php echo count($pending); ?> open request<?php echo count($pending) === 1 ? '' : 's'; ?></p>
                        </div>
                        <a class="btn btn-sm btn-secondary" href="FinanceWithdrawals.php">Open queue</a>
                    </div>
                    <div class="table-responsive finance-table-wrap">
                        <table class="table table-sm finance-table mb-0" data-ks-table data-ks-search="1"
                               data-export-title="Pending withdrawals" data-page-length="10" data-order-col="0" data-order-dir="desc">
                            <thead>
                                <tr><th>#</th><th class="text-end finance-amount">Amount (LKR)</th><th>Status</th><th>Purpose</th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($pending as $w): ?>
                                <tr>
                                    <td data-order="<?php echo (int) $w['id']; ?>"><a href="FinanceWithdrawals.php">#<?php echo (int) $w['id']; ?></a></td>
                                    <td class="text-end finance-amount" data-order="<?php echo h((string) $w['amount']); ?>"><?php echo h(finance_lkr($w['amount'])); ?></td>
                                    <td><span class="finance-tag"><?php echo h($statusLabel((string) $w['status'])); ?></span></td>
                                    <td><?php echo h($w['description']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
