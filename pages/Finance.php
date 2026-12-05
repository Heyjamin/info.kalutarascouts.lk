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

/** Inline SVG icons for finance hub (stroke, 24×24). */
$finIcon = static function (string $name): string {
    $icons = [
        'cash' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 10v4M18 10v4"/></svg>',
        'bank' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M3 10h18"/><path d="M5 10v8M9 10v8M15 10v8M19 10v8"/><path d="M2 18h20"/><path d="M12 3 3 9h18L12 3z"/></svg>',
        'nhq' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 19h14"/></svg>',
        'headroom' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M12 3 4 7v5c0 4.5 3.2 7.9 8 9 4.8-1.1 8-4.5 8-9V7l-8-4z"/><path d="M9 12h6"/></svg>',
        'invoice' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M14 2H7a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M9 13h6M9 17h4"/><path d="M12 9v.01"/></svg>',
        'csv' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M14 2H7a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h2.5l1.5 4 1.5-4H16"/><path d="M12 17v3"/></svg>',
        'deposit' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M12 3v12"/><path d="m8 11 4 4 4-4"/><rect x="4" y="17" width="16" height="4" rx="1"/></svg>',
        'unpaid' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v6"/><path d="M12 16h.01"/></svg>',
        'withdraw' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M12 21V9"/><path d="m8 13 4-4 4 4"/><path d="M4 5h16"/></svg>',
        'recon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>',
        'status' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M4 19V5"/><path d="M4 19h16"/><path d="M8 16V10"/><path d="M12 16V7"/><path d="M16 16v-4"/></svg>',
        'annual' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M14 2H7a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h8M8 17h5"/></svg>',
        'fees' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M14.5 9.5A2.5 2.5 0 0 0 12 8c-1.5 0-2.5.8-2.5 2s1 1.7 2.5 2 2.5.8 2.5 2-1 2-2.5 2a2.5 2.5 0 0 1-2.5-1.5"/><path d="M12 6v2M12 16v2"/></svg>',
        'collection' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="m9 15 2 2 4-4"/></svg>',
        'officers' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'settings' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9c.3.6.9 1 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>',
        'warn' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M10.3 3.9 1.9 18a2 2 0 0 0 1.7 3h16.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>',
        'credit' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M12 3v18"/><path d="M7 8h7a3 3 0 0 1 0 6H9a3 3 0 0 0 0 6h8"/></svg>',
    ];
    return $icons[$name] ?? '';
};

$dueCreditors = (float) ($balances['due_to_creditors'] ?? 0);
$kpis = [
    [
        'label' => 'Cash on hand',
        'value' => $balances['cash_on_hand'],
        'meta' => $undep['warning']
            ? ('On hand ~' . (int) $undep['days'] . ' days — deposit or spend via voucher')
            : 'Receipts, draws, and staff credits',
        'tone' => $undep['warning'] ? 'is-warn' : '',
        'icon' => 'cash',
    ],
    [
        'label' => 'District bank',
        'value' => $balances['bank'],
        'meta' => 'Draw headroom ' . finance_lkr($headroom),
        'tone' => 'is-primary',
        'icon' => 'bank',
    ],
    [
        'label' => 'Due to NHQ',
        'value' => $balances['due_to_nhq'],
        'meta' => 'Census held for remittance',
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
    $workspace[] = [
        'label' => 'Collect',
        'hint' => 'Record money received',
        'items' => [
            ['href' => 'InvoiceCreate.php', 'title' => 'New invoice', 'desc' => 'Collect census, donation or other cash', 'tone' => 'primary', 'icon' => 'invoice'],
            ['href' => 'CensusBulkCollect.php', 'title' => 'Bulk census CSV', 'desc' => 'Download template, fill, upload many payments', 'tone' => '', 'icon' => 'csv'],
            ['href' => 'FinanceCashBank.php', 'title' => 'Cash & bank', 'desc' => 'Deposit to bank or draw cash for spending', 'tone' => '', 'icon' => 'deposit'],
            ['href' => 'FinanceCreditNotes.php', 'title' => 'Staff credit notes', 'desc' => 'Personal cash advances into the till', 'tone' => $dueCreditors > 0.009 ? 'warn' : '', 'icon' => 'credit'],
        ],
    ];
}
$workspace[] = [
    'label' => 'Follow up',
    'hint' => 'Who still owes · payouts · bank match',
    'items' => [
        ['href' => 'CensusUnpaid.php', 'title' => 'Unpaid census', 'desc' => 'Who still owes for ' . $year, 'tone' => '', 'icon' => 'unpaid'],
        ['href' => 'FinanceWithdrawals.php', 'title' => 'Payment vouchers', 'desc' => 'Pay from cash · Pay NHQ · Settle credits', 'tone' => count($pending) ? 'warn' : '', 'icon' => 'withdraw'],
        ['href' => 'FinanceBankRecon.php', 'title' => 'Bank reconciliation', 'desc' => 'Monthly statement match', 'tone' => '', 'icon' => 'recon'],
    ],
];
if (!$canCollect && $dueCreditors > 0.009) {
    // Non-collectors still see open credits under follow-up.
    $workspace[0]['items'][] = [
        'href' => 'FinanceCreditNotes.php',
        'title' => 'Staff credit notes',
        'desc' => 'Outstanding personal advances',
        'tone' => 'warn',
        'icon' => 'credit',
    ];
}
$workspace[] = [
    'label' => 'Reports',
    'hint' => 'Print or export snapshots',
    'items' => [
        ['href' => 'FinanceReportStatus.php', 'title' => 'Current status', 'desc' => 'As-at snapshot · print or CSV', 'tone' => '', 'icon' => 'status'],
        ['href' => 'FinanceReportAnnual.php?fy=' . rawurlencode($fy), 'title' => 'Annual report', 'desc' => 'Financial year ' . $fy, 'tone' => '', 'icon' => 'annual'],
    ],
];
$canEditBank = finance_can_edit_bank_account($conn_wdb instanceof mysqli ? $conn_wdb : null);
if ($isAdmin) {
    $adminItems = [
        ['href' => 'CensusFees.php', 'title' => 'Census fees', 'desc' => 'Scout and leader fee schedule', 'tone' => '', 'icon' => 'fees'],
        ['href' => 'CensusCollection.php', 'title' => 'Collection status', 'desc' => 'Open or finish census year', 'tone' => '', 'icon' => 'collection'],
        ['href' => 'FinanceBankAccount.php', 'title' => 'Bank & officers', 'desc' => 'Account, branch, officers · bank edit is ADC Admin only', 'tone' => 'primary', 'icon' => 'officers'],
        ['href' => 'FinanceSettings.php', 'title' => 'FY settings', 'desc' => 'Year end, opening balances, NHQ payee', 'tone' => '', 'icon' => 'settings'],
    ];
    $workspace[] = [
        'label' => 'Administration',
        'hint' => 'Fees, collection year, bank & officers',
        'items' => $adminItems,
    ];
} elseif ($canEditBank) {
    $workspace[] = [
        'label' => 'Bank account',
        'hint' => 'ADC Admin — update district bank details',
        'items' => [
            ['href' => 'FinanceBankAccount.php', 'title' => 'Bank account', 'desc' => 'Edit district bank details (password required)', 'tone' => 'primary', 'icon' => 'officers'],
        ],
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finance</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">District treasury</p>
            <h1>Finance</h1>
            <p class="lede">Cash on hand and bank are separate. Collect or staff credit → cash; deposit or draw with the bank; pay and settle credits from cash via voucher.</p>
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
            <div class="finance-banner-icon"><?php echo $finIcon('warn'); ?></div>
            <div class="finance-banner-copy">
                <strong>Undeposited cash</strong>
                <p><?php echo h(finance_lkr($undep['cash'])); ?> has been on hand for about <?php echo (int) $undep['days']; ?> days. Deposit to the district bank promptly.</p>
            </div>
            <?php if ($canCollect): ?>
                <a class="btn btn-primary" href="FinanceCashBank.php">Deposit now</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <section class="dash-zone finance-zone" aria-label="Balances">
        <div class="dash-zone-head">
            <h2>Balances</h2>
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

    <section class="dash-zone finance-zone" aria-label="Census remittance">
        <div class="dash-zone-head">
            <h2>Census <?php echo (int) $year; ?></h2>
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

    <section class="dash-zone finance-zone" aria-label="Finance workspace">
        <div class="dash-zone-head">
            <h2>Workspace</h2>
            <p>Choose a task — grouped by what you need to do next</p>
        </div>
        <div class="finance-workspace">
            <?php foreach ($workspace as $group): ?>
                <div class="finance-work-group">
                    <div class="finance-work-group-head">
                        <h3><?php echo h($group['label']); ?></h3>
                        <p><?php echo h($group['hint']); ?></p>
                    </div>
                    <div class="finance-action-grid">
                        <?php foreach ($group['items'] as $a): ?>
                            <a class="finance-action <?php echo h($a['tone']); ?>" href="<?php echo h($a['href']); ?>">
                                <span class="finance-action-icon" aria-hidden="true"><?php echo $finIcon($a['icon']); ?></span>
                                <span class="finance-action-copy">
                                    <strong><?php echo h($a['title']); ?></strong>
                                    <span><?php echo h($a['desc']); ?></span>
                                </span>
                                <span class="finance-action-chevron" aria-hidden="true">→</span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="dash-zone finance-zone" aria-label="Activity">
        <div class="dash-zone-head">
            <h2>Recent activity</h2>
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
                        <a class="btn btn-sm btn-primary" href="InvoiceCreate.php">New</a>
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
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
