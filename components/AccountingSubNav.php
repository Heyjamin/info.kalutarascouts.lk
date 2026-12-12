<?php
/**
 * Secondary Accounting tabs under Finance Hub navigation.
 */
$accCur = basename((string) ($_SERVER['PHP_SELF'] ?? ''));
$accTabs = [
    ['href' => 'FinanceCoa.php', 'label' => 'Chart of Accounts', 'icon' => 'book-open', 'match' => ['FinanceCoa.php']],
    ['href' => 'FinanceJournal.php', 'label' => 'Journals', 'icon' => 'notebook-pen', 'match' => ['FinanceJournal.php']],
    ['href' => 'FinanceTrialBalance.php', 'label' => 'Trial balance', 'icon' => 'scale', 'match' => ['FinanceTrialBalance.php']],
];
?>
<nav class="fin-sub-tabs no-print" aria-label="Accounting submenu">
    <?php foreach ($accTabs as $tab):
        $active = in_array($accCur, $tab['match'], true);
    ?>
        <a class="fin-hub-tab<?php echo $active ? ' is-active' : ''; ?>" href="<?php echo h($tab['href']); ?>">
            <?php echo ks_icon($tab['icon'], 'ks-icon', 16); ?> <?php echo h($tab['label']); ?>
        </a>
    <?php endforeach; ?>
</nav>
