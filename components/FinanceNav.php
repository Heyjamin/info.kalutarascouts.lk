<?php
/**
 * Unified Finance Hub category navigation bar shared across all Finance sub-pages.
 */
$fnCur = basename((string) ($_SERVER['PHP_SELF'] ?? ''));
$fnIsAdmin = function_exists('role_is_admin') && function_exists('app_role') && role_is_admin(app_role());
$fnCanCollect = function_exists('finance_can_collect') && isset($conn) && $conn instanceof mysqli ? finance_can_collect($conn) : false;

$fnLinks = [
    [
        'href' => 'Finance.php?tab=overview',
        'label' => 'Overview',
        'icon' => 'layout-dashboard',
        'match' => ['Finance.php'],
    ],
];
if ($fnCanCollect) {
    $fnLinks[] = [
        'href' => 'FinanceCashBank.php',
        'label' => 'Bank Account',
        'icon' => 'landmark',
        'match' => ['FinanceCashBank.php'],
    ];
    $fnLinks[] = [
        'href' => 'Finance.php?tab=collect',
        'label' => 'Collect',
        'icon' => 'receipt',
        'match' => ['InvoiceCreate.php', 'InvoiceView.php', 'CensusBulkCollect.php', 'FinanceCreditNotes.php', 'CreditNoteView.php'],
    ];
}
$fnLinks[] = [
    'href' => 'Finance.php?tab=followup',
    'label' => 'Follow up',
    'icon' => 'arrow-up-from-line',
    'match' => ['CensusUnpaid.php', 'FinanceWithdrawals.php', 'PaymentVoucherView.php', 'FinanceBankRecon.php'],
];
$fnLinks[] = [
    'href' => 'Finance.php?tab=reports',
    'label' => 'Reports',
    'icon' => 'file-spreadsheet',
    'match' => ['FinanceReportStatus.php', 'FinanceReportAnnual.php', 'FinanceReportBalanceSheet.php', 'FinanceReportCashBook.php', 'FinanceReportBankTransactions.php'],
];
if ($fnIsAdmin) {
    $fnLinks[] = [
        'href' => 'Finance.php?tab=admin',
        'label' => 'Administration',
        'icon' => 'settings',
        'match' => ['CensusFees.php', 'CensusCollection.php', 'FinanceBankAccount.php', 'FinanceSettings.php', 'FinanceAdminTransactions.php', 'FinanceIntegrity.php'],
    ];
}
?>
<nav class="fin-hub-tabs no-print" aria-label="Finance Hub categories">
    <?php foreach ($fnLinks as $lnk):
        $isAct = in_array($fnCur, $lnk['match'], true);
    ?>
        <a class="fin-hub-tab <?php echo $isAct ? 'is-active' : ''; ?>" href="<?php echo h($lnk['href']); ?>">
            <?php echo ks_icon($lnk['icon'], 'ks-icon', 16); ?> <?php echo h($lnk['label']); ?>
        </a>
    <?php endforeach; ?>
</nav>
