<?php
/**
 * Secondary Fixed Assets tabs under Finance Hub navigation.
 */
$asCur = basename((string) ($_SERVER['PHP_SELF'] ?? ''));
$asTabs = [
    ['href' => 'FinanceAssets.php', 'label' => 'Register', 'icon' => 'building', 'match' => ['FinanceAssets.php', 'FinanceAssetView.php']],
    ['href' => 'FinanceAssetDepreciation.php', 'label' => 'Depreciation', 'icon' => 'trending-down', 'match' => ['FinanceAssetDepreciation.php']],
    ['href' => 'FinanceAssetRevaluation.php', 'label' => 'Revaluation', 'icon' => 'refresh-cw', 'match' => ['FinanceAssetRevaluation.php']],
];
?>
<nav class="fin-sub-tabs no-print" aria-label="Assets submenu">
    <?php foreach ($asTabs as $tab):
        $active = in_array($asCur, $tab['match'], true);
    ?>
        <a class="fin-hub-tab<?php echo $active ? ' is-active' : ''; ?>" href="<?php echo h($tab['href']); ?>">
            <?php echo ks_icon($tab['icon'], 'ks-icon', 16); ?> <?php echo h($tab['label']); ?>
        </a>
    <?php endforeach; ?>
</nav>
