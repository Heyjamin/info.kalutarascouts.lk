<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_inventory_schema($conn);

$flash = flash_pull();
$error = '';
$canAct = finance_can_stock($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAct) {
    $guardError = null;
    $action = request_enum('do', ['create', 'adjust', 'update'], '');
    if (!form_guard('finance-inventory', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($action === 'create') {
        $result = finance_inventory_item_create($conn, [
            'sku' => request_string('sku', 60),
            'name' => request_string('name', 200),
            'unit' => request_string('unit', 40) ?: 'ea',
            'reorder_level' => (float) (finance_parse_money_input(request_string('reorder_level', 20), true, 0.0) ?? 0),
            'unit_cost' => (float) (finance_parse_money_input(request_string('unit_cost', 20), true, 0.0) ?? 0),
            'sell_price' => (float) (finance_parse_money_input(request_string('sell_price', 20), true, 0.0) ?? 0),
            'promo_discount_pct' => (float) (finance_parse_money_input(request_string('promo_discount_pct', 20), true, 0.0) ?? 0),
            'barcode' => request_string('barcode', 80),
            'barcode_alt' => request_string('barcode_alt', 80),
            'is_shop_item' => request_string('is_shop_item', 5) === '1' ? 1 : 0,
            'category' => request_string('category', 40) ?: 'general',
            'qty_on_hand' => (float) (finance_parse_money_input(request_string('qty_on_hand', 20), true, 0.0) ?? 0),
        ]);
        if (!empty($result['ok'])) {
            flash_set('success', 'Item created.');
            header('Location: FinanceInventory.php');
            exit();
        }
        $error = $result['error'] ?? 'Could not create item.';
    } elseif ($action === 'adjust') {
        $qty = finance_parse_money_input(request_string('qty_delta', 20), true);
        $result = finance_inventory_txn_post(
            $conn,
            request_int('item_id', 0),
            'adjust',
            (float) ($qty ?? 0),
            null,
            'manual_adjust',
            null,
            request_string('memo', 200)
        );
        if (!empty($result['ok'])) {
            flash_set('success', 'Stock adjusted. On hand: ' . (float) ($result['qty_on_hand'] ?? 0));
            header('Location: FinanceInventory.php');
            exit();
        }
        $error = $result['error'] ?? 'Adjust failed.';
    } elseif ($action === 'update') {
        $result = finance_inventory_item_update($conn, request_int('item_id', 0), [
            'barcode' => request_string('barcode', 80),
            'sell_price' => (float) (finance_parse_money_input(request_string('sell_price', 20), true, 0.0) ?? 0),
            'is_shop_item' => request_string('is_shop_item', 5) === '1' ? 1 : 0,
        ]);
        if (!empty($result['ok'])) {
            flash_set('success', 'Item updated.');
            header('Location: FinanceInventory.php');
            exit();
        }
        $error = $result['error'] ?? 'Update failed.';
    }
}

$q = request_string('q', 80, 'GET');
$items = finance_inventory_item_list($conn, ['q' => $q, 'include_inactive' => false]);
$low = 0;
foreach ($items as $it) {
    if ((float) $it['qty_on_hand'] <= (float) $it['reorder_level']) {
        $low++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Inventory</p>
            <h1><?php echo ks_icon('package', 'ks-icon', 26); ?> Inventory items</h1>
            <p class="lede">Catalog, barcode fields, and stock adjustments. Scan into the barcode field with a HID wedge.</p>
        </div>
        <div class="finance-hero-meta finance-hero-meta--2">
            <div><span class="finance-meta-label">Items</span><strong><?php echo count($items); ?></strong></div>
            <div><span class="finance-meta-label">At / below reorder</span><strong><?php echo $low; ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>
    <?php render_finance_capability_notice($canAct, 'Stock (inventory & fixed assets)'); ?>

    <?php if ($canAct): ?>
    <div class="row g-3 mb-3">
        <div class="col-lg-7">
            <form method="post" class="ks-sheet" data-finance-form data-finance-alert="finance-form-alert" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="create">
                <h3 style="margin-top:0;">New item</h3>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="sku">SKU</label>
                        <input class="form-control" id="sku" name="sku" required maxlength="60">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="name">Name</label>
                        <input class="form-control" id="name" name="name" required maxlength="200">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="barcode">Barcode</label>
                        <input class="form-control" id="barcode" name="barcode" maxlength="80" data-barcode-target="inventory-create" autocomplete="off">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="barcode_alt">Alt barcode</label>
                        <input class="form-control" id="barcode_alt" name="barcode_alt" maxlength="80">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="unit">Unit</label>
                        <input class="form-control" id="unit" name="unit" value="ea" maxlength="40">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="unit_cost">Unit cost</label>
                        <input class="form-control finance-money-input" id="unit_cost" name="unit_cost" data-finance-money>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="sell_price">Sell price</label>
                        <input class="form-control finance-money-input" id="sell_price" name="sell_price" data-finance-money>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="qty_on_hand">Opening qty</label>
                        <input class="form-control" id="qty_on_hand" name="qty_on_hand" value="0">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="reorder_level">Reorder</label>
                        <input class="form-control" id="reorder_level" name="reorder_level" value="0">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="category">Category</label>
                        <input class="form-control" id="category" name="category" value="general" maxlength="40">
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <label class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" name="is_shop_item" value="1">
                            <span class="form-check-label">Shop catalog item</span>
                        </label>
                    </div>
                </div>
                <button class="btn btn-primary mt-3" type="submit">Create item</button>
            </form>
        </div>
        <div class="col-lg-5">
            <form method="post" class="ks-sheet" data-finance-form data-finance-alert="finance-form-alert" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="adjust">
                <h3 style="margin-top:0;">Stock adjust</h3>
                <p class="hint">Positive adds stock; negative reduces. Scan barcode into the lookup field first if needed.</p>
                <div class="mb-3">
                    <label class="form-label" for="scan_lookup">Scan / lookup</label>
                    <input class="form-control" id="scan_lookup" data-barcode-target="inventory-adjust" autocomplete="off" placeholder="Scan barcode">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="item_id">Item</label>
                    <select class="form-select" id="item_id" name="item_id" required>
                        <option value="">— Choose —</option>
                        <?php foreach ($items as $it): ?>
                            <option value="<?php echo (int) $it['id']; ?>" data-barcode="<?php echo h((string) ($it['barcode'] ?? '')); ?>" data-sku="<?php echo h($it['sku']); ?>">
                                <?php echo h($it['sku'] . ' · ' . $it['name'] . ' (' . $it['qty_on_hand'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="qty_delta">Qty delta</label>
                    <input class="form-control" id="qty_delta" name="qty_delta" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="adj_memo">Memo</label>
                    <input class="form-control" id="adj_memo" name="memo" maxlength="200">
                </div>
                <button class="btn btn-primary" type="submit">Post adjustment</button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <form method="get" class="mb-2">
        <input class="form-control" style="max-width:20rem" name="q" value="<?php echo h($q); ?>" placeholder="Search SKU / name / barcode">
    </form>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-page-length="25" data-export-title="Inventory">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Name</th>
                    <th>Barcode</th>
                    <th class="finance-amount">Qty</th>
                    <th class="finance-amount">Cost</th>
                    <th class="finance-amount">Sell</th>
                    <th>Shop</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($items as $it): ?>
                <tr class="<?php echo (float) $it['qty_on_hand'] <= (float) $it['reorder_level'] ? 'table-warning' : ''; ?>">
                    <td><?php echo h($it['sku']); ?></td>
                    <td><?php echo h($it['name']); ?></td>
                    <td><?php echo h($it['barcode'] ?? ''); ?></td>
                    <td class="finance-amount"><?php echo h((string) $it['qty_on_hand']); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($it['unit_cost'])); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr(finance_inventory_net_sell_price($it))); ?></td>
                    <td><?php echo !empty($it['is_shop_item']) ? 'Yes' : 'No'; ?></td>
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
<script src="../js/shop-barcode.js"></script>
<script>
window.ShopBarcode && window.ShopBarcode.init({
  mode: 'wedge',
  onScan: function (code) {
    var sel = document.getElementById('item_id');
    if (!sel) return;
    var opts = sel.options;
    for (var i = 0; i < opts.length; i++) {
      if ((opts[i].getAttribute('data-barcode') || '') === code || (opts[i].getAttribute('data-sku') || '') === code) {
        sel.value = opts[i].value;
        break;
      }
    }
  }
});
</script>
</body>
</html>
