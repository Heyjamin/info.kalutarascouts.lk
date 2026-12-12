<?php
/**
 * Secondary Cash & Bank tabs under Finance Hub navigation.
 */
$cbCur = basename((string) ($_SERVER['PHP_SELF'] ?? ''));
$cbHasDb = isset($conn) && $conn instanceof mysqli;
$cbCanCollect = $cbHasDb && function_exists('finance_can_collect') && finance_can_collect($conn);
$cbCanRecon = $cbHasDb && function_exists('finance_can_reconcile') && finance_can_reconcile($conn);
$cbIsAdmin = function_exists('role_is_admin') && function_exists('app_role') && role_is_admin(app_role());

$cbTabs = [];
if ($cbCanCollect || $cbIsAdmin) {
    $cbTabs[] = ['href' => 'FinanceCashBank.php', 'label' => 'Cash & bank', 'icon' => 'landmark', 'match' => ['FinanceCashBank.php']];
    $cbTabs[] = ['href' => 'FinanceCheques.php', 'label' => 'Cheques', 'icon' => 'file-check', 'match' => ['FinanceCheques.php']];
    $cbTabs[] = ['href' => 'FinanceBankImport.php', 'label' => 'Bank import', 'icon' => 'upload', 'match' => ['FinanceBankImport.php']];
}
if ($cbCanCollect || $cbCanRecon || $cbIsAdmin) {
    $cbTabs[] = ['href' => 'FinanceBankRecon.php', 'label' => 'Reconciliation', 'icon' => 'git-compare', 'match' => ['FinanceBankRecon.php']];
}
if ($cbTabs === []) {
    return;
}
?>
<nav class="fin-sub-tabs no-print" aria-label="Cash and bank submenu">
    <?php foreach ($cbTabs as $tab):
        $active = in_array($cbCur, $tab['match'], true);
    ?>
        <a class="fin-hub-tab<?php echo $active ? ' is-active' : ''; ?>" href="<?php echo h($tab['href']); ?>">
            <?php echo ks_icon($tab['icon'], 'ks-icon', 16); ?> <?php echo h($tab['label']); ?>
        </a>
    <?php endforeach; ?>
</nav>
