<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_shop_schema($conn);

$flash = flash_pull();
$error = '';
$rows = shop_report_stock($conn);
$below = 0;
$value = 0.0;
foreach ($rows as $r) {
    if (!empty($r['below_reorder'])) {
        $below++;
    }
    $value = round($value + (float) $r['stock_value'], 2);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shop Stock</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Shop reports</p>
            <h1><?php echo ks_icon('package', 'ks-icon', 26); ?> Stock balance</h1>
            <p class="lede">Shop inventory on hand with reorder alerts.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Items</span><strong><?php echo count($rows); ?></strong></div>
            <div><span class="finance-meta-label">Below reorder</span><strong><?php echo $below; ?></strong></div>
            <div><span class="finance-meta-label">Stock value</span><strong><?php echo h(finance_lkr($value)); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ShopSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>


    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-page-length="50" data-export-title="Shop Stock">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Name</th>
                    <th class="finance-amount">Qty</th>
                    <th class="finance-amount">Reorder</th>
                    <th class="finance-amount">Cost</th>
                    <th class="finance-amount">Value</th>
                    <th class="finance-amount">Net sell</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr class="<?php echo !empty($r['below_reorder']) ? 'table-warning' : ''; ?>">
                    <td><?php echo h($r['sku']); ?></td>
                    <td><?php echo h($r['name']); ?></td>
                    <td class="finance-amount"><?php echo h((string) $r['qty_on_hand']); ?></td>
                    <td class="finance-amount"><?php echo h((string) $r['reorder_level']); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($r['unit_cost'])); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($r['stock_value'])); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($r['net_sell_price'])); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
</body>
</html>
