<?php
/**
 * Secondary Procurement tabs under Finance Hub navigation.
 */
$procCur = basename((string) ($_SERVER['PHP_SELF'] ?? ''));
$procHasDb = isset($conn) && $conn instanceof mysqli;
$procCanSuppliers = $procHasDb && function_exists('finance_can_suppliers') && finance_can_suppliers($conn);
$procCanPo = $procHasDb && function_exists('finance_can_po') && finance_can_po($conn);
$procCanGrn = $procHasDb && function_exists('finance_can_grn') && finance_can_grn($conn);
$procIsAdmin = function_exists('role_is_admin') && function_exists('app_role') && role_is_admin(app_role());
// Anyone who can open Finance view may browse the area; action forms stay capability-gated.
$procShowAll = $procIsAdmin || $procCanSuppliers || $procCanPo || $procCanGrn
    || ($procHasDb && function_exists('finance_can_collect') && finance_can_collect($conn))
    || ($procHasDb && function_exists('finance_can_view') && finance_can_view($conn));

$procTabs = [];
if ($procShowAll || $procCanSuppliers || $procIsAdmin) {
    $procTabs[] = [
        'href' => 'FinanceSuppliers.php',
        'label' => 'Suppliers',
        'icon' => 'truck',
        'match' => ['FinanceSuppliers.php'],
    ];
}
if ($procShowAll || $procCanPo || $procIsAdmin) {
    $procTabs[] = [
        'href' => 'FinancePurchaseOrders.php',
        'label' => 'Purchase orders',
        'icon' => 'clipboard-list',
        'match' => ['FinancePurchaseOrders.php', 'FinancePoView.php'],
    ];
}
if ($procShowAll || $procCanGrn || $procIsAdmin) {
    $procTabs[] = [
        'href' => 'FinanceGit.php',
        'label' => 'GIT',
        'icon' => 'ship',
        'match' => ['FinanceGit.php'],
    ];
    $procTabs[] = [
        'href' => 'FinanceGrn.php',
        'label' => 'GRN',
        'icon' => 'package-check',
        'match' => ['FinanceGrn.php'],
    ];
}
if ($procShowAll || $procCanSuppliers || $procIsAdmin) {
    $procTabs[] = [
        'href' => 'FinanceSupplierInvoices.php',
        'label' => 'Supplier invoices',
        'icon' => 'file-text',
        'match' => ['FinanceSupplierInvoices.php'],
    ];
    $procTabs[] = [
        'href' => 'FinanceThreeWayMatch.php',
        'label' => '3-way match',
        'icon' => 'git-compare',
        'match' => ['FinanceThreeWayMatch.php'],
    ];
    $procTabs[] = [
        'href' => 'FinanceEdiImport.php',
        'label' => 'EDI import',
        'icon' => 'upload',
        'match' => ['FinanceEdiImport.php'],
    ];
}
if ($procTabs === []) {
    return;
}
?>
<nav class="fin-sub-tabs no-print" aria-label="Procurement submenu">
    <?php foreach ($procTabs as $tab):
        $active = in_array($procCur, $tab['match'], true);
    ?>
        <a class="fin-hub-tab<?php echo $active ? ' is-active' : ''; ?>" href="<?php echo h($tab['href']); ?>">
            <?php echo ks_icon($tab['icon'], 'ks-icon', 16); ?> <?php echo h($tab['label']); ?>
        </a>
    <?php endforeach; ?>
</nav>
