<?php
/**
 * Secondary Shop tabs under Finance Hub navigation.
 * @var string|null $shopSubActive Optional forced active key (catalog|cashiers|pos|orders|deliveries|accounts|drawer|reports|audit|daily|pl|stock|logs)
 */
$shopCur = basename((string) ($_SERVER['PHP_SELF'] ?? ''));
$shopForced = isset($shopSubActive) ? (string) $shopSubActive : '';

$shopMainTabs = [
    ['key' => 'catalog', 'href' => 'ScoutShop.php', 'label' => 'Catalog', 'icon' => 'store', 'match' => ['ScoutShop.php']],
    ['key' => 'cashiers', 'href' => 'ShopCashiers.php', 'label' => 'Cashiers', 'icon' => 'users', 'match' => ['ShopCashiers.php']],
    ['key' => 'pos', 'href' => 'ShopCashier.php', 'label' => 'POS (Sell)', 'icon' => 'scan-barcode', 'match' => ['ShopCashier.php']],
    ['key' => 'orders', 'href' => 'ShopOrders.php', 'label' => 'Orders', 'icon' => 'shopping-bag', 'match' => ['ShopOrders.php']],
    ['key' => 'deliveries', 'href' => 'ShopDeliveries.php', 'label' => 'Deliveries', 'icon' => 'truck', 'match' => ['ShopDeliveries.php']],
    ['key' => 'accounts', 'href' => 'ShopAccounts.php', 'label' => 'Accounts', 'icon' => 'wallet', 'match' => ['ShopAccounts.php']],
    ['key' => 'drawer', 'href' => 'ShopPosSession.php', 'label' => 'Drawer', 'icon' => 'banknote', 'match' => ['ShopPosSession.php']],
    ['key' => 'reports', 'href' => 'ShopReports.php', 'label' => 'Reports', 'icon' => 'file-spreadsheet', 'match' => [
        'ShopReports.php', 'ShopReportDaily.php', 'ShopReportPl.php', 'ShopReportStock.php', 'ShopReportLogs.php',
    ]],
    ['key' => 'audit', 'href' => 'ShopAudit.php', 'label' => 'Audit', 'icon' => 'shield-check', 'match' => ['ShopAudit.php']],
];

$shopReportTabs = [
    ['key' => 'daily', 'href' => 'ShopReportDaily.php', 'label' => 'Daily sales', 'icon' => 'calendar', 'match' => ['ShopReportDaily.php']],
    ['key' => 'pl', 'href' => 'ShopReportPl.php', 'label' => 'Profit & loss', 'icon' => 'trending-up', 'match' => ['ShopReportPl.php']],
    ['key' => 'stock', 'href' => 'ShopReportStock.php', 'label' => 'Stock balance', 'icon' => 'package', 'match' => ['ShopReportStock.php']],
    ['key' => 'logs', 'href' => 'ShopReportLogs.php', 'label' => 'Report logs', 'icon' => 'scroll-text', 'match' => ['ShopReportLogs.php']],
    ['key' => 'audit', 'href' => 'ShopAudit.php', 'label' => 'Audit', 'icon' => 'shield', 'match' => ['ShopAudit.php']],
];

$isShopReportArea = in_array($shopCur, [
    'ShopReports.php', 'ShopReportDaily.php', 'ShopReportPl.php', 'ShopReportStock.php', 'ShopReportLogs.php', 'ShopAudit.php',
], true);
?>
<nav class="fin-sub-tabs no-print" aria-label="Shop submenu">
    <?php foreach ($shopMainTabs as $tab):
        $active = $shopForced !== ''
            ? ($shopForced === $tab['key'] || ($tab['key'] === 'reports' && in_array($shopForced, ['daily', 'pl', 'stock', 'logs'], true)))
            : in_array($shopCur, $tab['match'], true);
    ?>
        <a class="fin-hub-tab<?php echo $active ? ' is-active' : ''; ?>" href="<?php echo h($tab['href']); ?>">
            <?php echo ks_icon($tab['icon'], 'ks-icon', 16); ?> <?php echo h($tab['label']); ?>
        </a>
    <?php endforeach; ?>
</nav>
<?php if ($isShopReportArea): ?>
<nav class="fin-sub-tabs no-print" aria-label="Shop reports">
    <?php foreach ($shopReportTabs as $tab):
        $active = $shopForced !== ''
            ? ($shopForced === $tab['key'])
            : in_array($shopCur, $tab['match'], true);
        if ($shopCur === 'ShopReports.php' && $shopForced === '' && $tab['key'] === 'daily') {
            $active = false;
        }
    ?>
        <a class="fin-hub-tab<?php echo $active ? ' is-active' : ''; ?>" href="<?php echo h($tab['href']); ?>">
            <?php echo ks_icon($tab['icon'], 'ks-icon', 16); ?> <?php echo h($tab['label']); ?>
        </a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
