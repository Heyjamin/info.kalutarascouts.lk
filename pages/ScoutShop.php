<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_shop_schema($conn);

$flash = flash_pull();
$error = '';
$canManage = finance_can_shop_supervisor($conn)
    || (function_exists('role_is_admin') && role_is_admin(app_role()));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    $guardError = null;
    $action = request_enum('do', ['create', 'update'], '');
    if (!form_guard('scout-shop', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($action === 'create') {
        $result = finance_inventory_item_create($conn, [
            'sku' => request_string('sku', 60),
            'name' => request_string('name', 200),
            'unit' => request_string('unit', 40) ?: 'ea',
            'unit_cost' => (float) (finance_parse_money_input(request_string('unit_cost', 20), true, 0.0) ?? 0),
            'sell_price' => (float) (finance_parse_money_input(request_string('sell_price', 20), true, 0.0) ?? 0),
            'promo_discount_pct' => (float) (finance_parse_money_input(request_string('promo_discount_pct', 20), true, 0.0) ?? 0),
            'barcode' => request_string('barcode', 80),
            'is_shop_item' => 1,
            'category' => request_string('category', 40) ?: 'shop',
            'inventory_coa' => '1250',
            'qty_on_hand' => (float) (finance_parse_money_input(request_string('qty_on_hand', 20), true, 0.0) ?? 0),
            'reorder_level' => (float) (finance_parse_money_input(request_string('reorder_level', 20), true, 0.0) ?? 0),
        ]);
        if (!empty($result['ok'])) {
            flash_set('success', 'Shop item added.');
            header('Location: ScoutShop.php');
            exit();
        }
        $error = $result['error'] ?? 'Could not create item.';
    } elseif ($action === 'update') {
        $result = finance_inventory_item_update($conn, request_int('item_id', 0), [
            'sell_price' => (float) (finance_parse_money_input(request_string('sell_price', 20), true, 0.0) ?? 0),
            'promo_discount_pct' => (float) (finance_parse_money_input(request_string('promo_discount_pct', 20), true, 0.0) ?? 0),
            'is_active' => request_string('is_active', 5) === '1' ? 1 : 0,
            'is_shop_item' => 1,
        ]);
        if (!empty($result['ok'])) {
            flash_set('success', 'Catalog item updated.');
            header('Location: ScoutShop.php');
            exit();
        }
        $error = $result['error'] ?? 'Update failed.';
    }
}

$items = finance_inventory_item_list($conn, ['is_shop_item' => 1, 'include_inactive' => true]);
$activeCount = 0;
$stockValue = 0.0;
foreach ($items as $it) {
    if (!empty($it['is_active'])) {
        $activeCount++;
    }
    $stockValue = round($stockValue + ((float) $it['qty_on_hand'] * (float) $it['unit_cost']), 2);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Scout Shop</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Shop</p>
            <h1><?php echo ks_icon('store', 'ks-icon', 26); ?> Scout Shop catalog</h1>
            <p class="lede">Staff catalog management and listing of shop items available for POS and orders.</p>
        </div>
        <div class="finance-hero-meta finance-hero-meta--2">
            <div><span class="finance-meta-label">Active</span><strong><?php echo $activeCount; ?></strong></div>
            <div><span class="finance-meta-label">Stock value</span><strong><?php echo h(finance_lkr($stockValue)); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <?php include '../components/ShopSubNav.php'; ?>
    <?php render_finance_capability_notice($canManage, 'Scout Shop supervisor', 'Cashiers can sell at POS; only supervisors manage the catalog.'); ?>

    <?php if ($canManage): ?>
    <form method="post" class="ks-sheet mb-3" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="create">
        <h3 style="margin-top:0;">Add shop item</h3>
        <div class="row g-3">
            <div class="col-md-3"><label class="form-label" for="sku">SKU</label><input class="form-control" id="sku" name="sku" required maxlength="60"></div>
            <div class="col-md-5"><label class="form-label" for="name">Name</label><input class="form-control" id="name" name="name" required maxlength="200"></div>
            <div class="col-md-4"><label class="form-label" for="barcode">Barcode</label><input class="form-control" id="barcode" name="barcode" maxlength="80"></div>
            <div class="col-md-3"><label class="form-label" for="unit_cost">Cost</label><input class="form-control finance-money-input" id="unit_cost" name="unit_cost" data-finance-money></div>
            <div class="col-md-3"><label class="form-label" for="sell_price">Sell</label><input class="form-control finance-money-input" id="sell_price" name="sell_price" data-finance-money required></div>
            <div class="col-md-2"><label class="form-label" for="promo_discount_pct">Promo %</label><input class="form-control" id="promo_discount_pct" name="promo_discount_pct" value="0"></div>
            <div class="col-md-2"><label class="form-label" for="qty_on_hand">Qty</label><input class="form-control" id="qty_on_hand" name="qty_on_hand" value="0"></div>
            <div class="col-md-2"><label class="form-label" for="reorder_level">Reorder</label><input class="form-control" id="reorder_level" name="reorder_level" value="0"></div>
        </div>
        <button class="btn btn-primary mt-3" type="submit">Add to catalog</button>
    </form>
    <?php endif; ?>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-page-length="25" data-export-title="Scout Shop">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Name</th>
                    <th>Barcode</th>
                    <th class="finance-amount">Qty</th>
                    <th class="finance-amount">List</th>
                    <th class="finance-amount">Net</th>
                    <th>Active</th>
                    <?php if ($canManage): ?><th class="no-export no-sort">Quick update</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($items as $it): ?>
                <tr>
                    <td><?php echo h($it['sku']); ?></td>
                    <td><?php echo h($it['name']); ?></td>
                    <td><?php echo h($it['barcode'] ?? ''); ?></td>
                    <td class="finance-amount"><?php echo h((string) $it['qty_on_hand']); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($it['sell_price'])); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr(finance_inventory_net_sell_price($it))); ?></td>
                    <td><?php echo !empty($it['is_active']) ? 'Yes' : 'No'; ?></td>
                    <?php if ($canManage): ?>
                    <td>
                        <form method="post" class="d-flex flex-wrap gap-1"><?php echo csrf_field(); ?>
                            <input type="hidden" name="do" value="update">
                            <input type="hidden" name="item_id" value="<?php echo (int) $it['id']; ?>">
                            <input class="form-control form-control-sm finance-money-input" style="width:6rem" name="sell_price" data-finance-money value="<?php echo h((string) $it['sell_price']); ?>">
                            <input class="form-control form-control-sm" style="width:4rem" name="promo_discount_pct" value="<?php echo h((string) $it['promo_discount_pct']); ?>">
                            <input type="hidden" name="is_active" value="<?php echo !empty($it['is_active']) ? '1' : '0'; ?>">
                            <button class="btn btn-sm btn-secondary" type="submit">Save</button>
                        </form>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_finance_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
</body>
</html>
