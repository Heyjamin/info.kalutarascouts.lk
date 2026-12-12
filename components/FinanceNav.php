<?php
/**
 * Unified Finance Hub category navigation bar shared across all Finance pages.
 */
$fnCur = basename((string) ($_SERVER['PHP_SELF'] ?? ''));
$fnIsAdmin = function_exists('role_is_admin') && function_exists('app_role') && role_is_admin(app_role());
$fnCanCollect = function_exists('finance_can_collect') && isset($conn) && $conn instanceof mysqli ? finance_can_collect($conn) : false;
$fnCanReconcile = function_exists('finance_can_reconcile') && isset($conn) && $conn instanceof mysqli ? finance_can_reconcile($conn) : false;
$fnCanProcurement = isset($conn) && $conn instanceof mysqli && (
    (function_exists('finance_can_suppliers') && finance_can_suppliers($conn))
    || (function_exists('finance_can_po') && finance_can_po($conn))
    || (function_exists('finance_can_grn') && finance_can_grn($conn))
    || (function_exists('finance_can_procurement') && finance_can_procurement($conn))
);
$fnCanShop = (
    (function_exists('finance_can_shop_cashier') && isset($conn) && $conn instanceof mysqli && finance_can_shop_cashier($conn))
    || (function_exists('finance_can_shop_supervisor') && isset($conn) && $conn instanceof mysqli && finance_can_shop_supervisor($conn))
    || $fnIsAdmin
);
$fnHubTab = '';
if ($fnCur === 'Finance.php') {
    $fnHubTab = strtolower(trim((string) ($_GET['tab'] ?? 'overview')));
    if ($fnHubTab === '') {
        $fnHubTab = 'overview';
    }
}

$fnLinks = [
    [
        'href' => 'Finance.php?tab=overview',
        'label' => 'Overview',
        'icon' => 'layout-dashboard',
        'hub' => 'overview',
        'match' => [],
    ],
];
if ($fnCanCollect || $fnCanReconcile || $fnIsAdmin) {
    $fnCashHome = ($fnCanCollect || $fnIsAdmin) ? 'FinanceCashBank.php' : 'FinanceBankRecon.php';
    $fnLinks[] = [
        'href' => $fnCashHome,
        'label' => 'Cash & Bank',
        'icon' => 'landmark',
        'hub' => '',
        'match' => ['FinanceCashBank.php', 'FinanceCheques.php', 'FinanceBankImport.php', 'FinanceBankRecon.php'],
    ];
}
if ($fnCanCollect) {
    $fnLinks[] = [
        'href' => 'Finance.php?tab=collect',
        'label' => 'Collect',
        'icon' => 'receipt',
        'hub' => 'collect',
        'match' => ['InvoiceCreate.php', 'InvoiceView.php', 'CensusBulkCollect.php', 'FinanceCreditNotes.php', 'CreditNoteView.php'],
    ];
}
$fnLinks[] = [
    'href' => 'Finance.php?tab=followup',
    'label' => 'Follow up',
    'icon' => 'arrow-up-from-line',
    'hub' => 'followup',
    'match' => ['CensusUnpaid.php', 'FinanceWithdrawals.php', 'PaymentVoucherView.php'],
];
$fnLinks[] = [
    'href' => 'FinanceCoa.php',
    'label' => 'Accounting',
    'icon' => 'book-open',
    'hub' => '',
    'match' => ['FinanceCoa.php', 'FinanceJournal.php', 'FinanceTrialBalance.php'],
];
if ($fnCanProcurement || $fnIsAdmin) {
    // Start at Suppliers (documented entry); fall back to PO/GRN if that is all they can act on.
    $fnProcHome = 'FinanceSuppliers.php';
    if (isset($conn) && $conn instanceof mysqli) {
        if (function_exists('finance_can_suppliers') && finance_can_suppliers($conn)) {
            $fnProcHome = 'FinanceSuppliers.php';
        } elseif (function_exists('finance_can_po') && finance_can_po($conn)) {
            $fnProcHome = 'FinancePurchaseOrders.php';
        } elseif (function_exists('finance_can_grn') && finance_can_grn($conn)) {
            $fnProcHome = 'FinanceGrn.php';
        }
    }
    $fnLinks[] = [
        'href' => $fnProcHome,
        'label' => 'Procurement',
        'icon' => 'truck',
        'hub' => '',
        'match' => [
            'FinanceSuppliers.php',
            'FinancePurchaseOrders.php',
            'FinancePoView.php',
            'FinanceGit.php',
            'FinanceGrn.php',
            'FinanceSupplierInvoices.php',
            'FinanceThreeWayMatch.php',
            'FinanceEdiImport.php',
        ],
    ];
}
$fnLinks[] = [
    'href' => 'FinanceAssets.php',
    'label' => 'Assets',
    'icon' => 'building',
    'hub' => '',
    'match' => [
        'FinanceAssets.php',
        'FinanceAssetView.php',
        'FinanceAssetDepreciation.php',
        'FinanceAssetRevaluation.php',
    ],
];
$fnLinks[] = [
    'href' => 'FinanceInventory.php',
    'label' => 'Inventory',
    'icon' => 'package',
    'hub' => '',
    'match' => ['FinanceInventory.php'],
];
if ($fnCanShop) {
    $fnLinks[] = [
        'href' => 'ScoutShop.php',
        'label' => 'Shop',
        'icon' => 'store',
        'hub' => '',
        'match' => [
            'ScoutShop.php',
            'ShopCashiers.php',
            'ShopCashier.php',
            'ShopOrders.php',
            'ShopBillView.php',
            'ShopBillPrint.php',
            'ShopAccounts.php',
            'ShopDeliveries.php',
            'ShopPosSession.php',
            'ShopReports.php',
            'ShopReportPl.php',
            'ShopReportDaily.php',
            'ShopReportStock.php',
            'ShopAudit.php',
            'ShopReportLogs.php',
        ],
    ];
}
$fnLinks[] = [
    'href' => 'Finance.php?tab=reports',
    'label' => 'Reports',
    'icon' => 'file-spreadsheet',
    'hub' => 'reports',
    'match' => [
        'FinanceReportStatus.php',
        'FinanceReportAnnual.php',
        'FinanceReportBalanceSheet.php',
        'FinanceReportCashBook.php',
        'FinanceReportBankTransactions.php',
    ],
];
if ($fnIsAdmin) {
    $fnLinks[] = [
        'href' => 'Finance.php?tab=admin',
        'label' => 'Administration',
        'icon' => 'settings',
        'hub' => 'admin',
        'match' => [
            'CensusFees.php',
            'CensusCollection.php',
            'FinanceBankAccount.php',
            'FinanceSettings.php',
            'FinanceAdminTransactions.php',
            'FinanceIntegrity.php',
        ],
    ];
}
?>
<nav class="fin-hub-tabs no-print" aria-label="Finance Hub categories">
    <?php foreach ($fnLinks as $lnk):
        $isAct = false;
        if ($fnCur === 'Finance.php' && ($lnk['hub'] ?? '') !== '') {
            $isAct = $fnHubTab === (string) $lnk['hub'];
        } elseif (!empty($lnk['match'])) {
            $isAct = in_array($fnCur, $lnk['match'], true);
        } elseif (($lnk['hub'] ?? '') === 'overview' && $fnCur === 'Finance.php') {
            $isAct = $fnHubTab === 'overview';
        }
    ?>
        <a class="fin-hub-tab <?php echo $isAct ? 'is-active' : ''; ?>" href="<?php echo h($lnk['href']); ?>">
            <?php echo ks_icon($lnk['icon'], 'ks-icon', 16); ?> <?php echo h($lnk['label']); ?>
        </a>
    <?php endforeach; ?>
</nav>
