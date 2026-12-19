<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_shop_schema($conn);

$flash = flash_pull();
$error = '';
$canAct = finance_can_shop_cashier($conn) || finance_can_shop_supervisor($conn);
$shopItems = finance_inventory_item_list($conn, ['is_shop_item' => 1]);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAct) {
    $guardError = null;
    $action = request_enum('do', ['create', 'release'], '');
    if (!form_guard('shop-orders', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($action === 'release') {
        $result = shop_order_release_stock($conn, request_int('order_id', 0));
        if (!empty($result['ok'])) {
            flash_set('success', 'Reserved stock released.');
            header('Location: ShopOrders.php');
            exit();
        }
        $error = $result['error'] ?? 'Release failed.';
    } elseif ($action === 'create') {
        $itemIds = $_POST['item_id'] ?? [];
        $qtys = $_POST['qty'] ?? [];
        $lines = [];
        if (is_array($itemIds)) {
            foreach ($itemIds as $i => $iid) {
                $iid = (int) $iid;
                $qty = (float) (is_array($qtys) ? ($qtys[$i] ?? 0) : 0);
                if ($iid > 0 && $qty > 0) {
                    $lines[] = ['item_id' => $iid, 'qty' => $qty];
                }
            }
        }
        $fulfilment = request_enum('fulfilment', ['pickup', 'delivery'], 'pickup');
        $delivery = null;
        $fee = 0.0;
        if ($fulfilment === 'delivery') {
            $fee = (float) (finance_parse_money_input(request_string('delivery_fee', 20), true, 0.0) ?? 0);
            $delivery = [
                'address' => request_string('delivery_address', 255),
                'phone' => request_string('customer_phone', 40),
            ];
        }
        $result = shop_order_create(
            $conn,
            $lines,
            $fulfilment,
            request_string('customer_name', 200),
            request_string('customer_phone', 40),
            request_int('scout_ref', 0) ?: null,
            request_string('notes', 255),
            $fee,
            $delivery,
            request_string('reserve_stock', 5) !== '0'
        );
        if (!empty($result['ok'])) {
            flash_set('success', 'Order ' . ($result['order_no'] ?? '') . ' created.');
            header('Location: ShopOrders.php');
            exit();
        }
        $error = $result['error'] ?? 'Order failed.';
    }
}

$orders = [];
$or = @$conn->query('SELECT * FROM shop_order ORDER BY id DESC LIMIT 80');
while ($or && ($row = $or->fetch_assoc())) {
    $orders[] = $row;
}
if ($or) {
    $or->free();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shop Orders</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Shop</p>
            <h1><?php echo ks_icon('shopping-bag', 'ks-icon', 26); ?> Orders</h1>
            <p class="lede">Scout / customer orders with optional stock reservation and delivery.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Recent</span><strong><?php echo count($orders); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ShopSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <?php if ($canAct): ?>
    <form method="post" class="ks-sheet mb-3" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="create">
        <h3 style="margin-top:0;">New order</h3>
        <div class="row g-3 mb-3">
            <div class="col-md-4"><label class="form-label" for="customer_name">Customer</label><input class="form-control" id="customer_name" name="customer_name" maxlength="200"></div>
            <div class="col-md-3"><label class="form-label" for="customer_phone">Phone</label><input class="form-control" id="customer_phone" name="customer_phone" maxlength="40"></div>
            <div class="col-md-2">
                <label class="form-label" for="fulfilment">Fulfilment</label>
                <select class="form-select" id="fulfilment" name="fulfilment" data-no-search="1">
                    <option value="pickup">Pickup</option>
                    <option value="delivery">Delivery</option>
                </select>
            </div>
            <div class="col-md-3"><label class="form-label" for="delivery_fee">Delivery fee</label><input class="form-control finance-money-input" id="delivery_fee" name="delivery_fee" data-finance-money value="0"></div>
            <div class="col-md-8"><label class="form-label" for="delivery_address">Delivery address</label><input class="form-control" id="delivery_address" name="delivery_address" maxlength="255"></div>
            <div class="col-md-4"><label class="form-label" for="notes">Notes</label><input class="form-control" id="notes" name="notes" maxlength="255"></div>
        </div>
        <table class="table table-sm">
            <thead><tr><th>Item</th><th>Qty</th></tr></thead>
            <tbody>
            <?php for ($i = 0; $i < 4; $i++): ?>
                <tr>
                    <td>
                        <select class="form-select" name="item_id[]">
                            <option value="">—</option>
                            <?php foreach ($shopItems as $it): ?>
                                <option value="<?php echo (int) $it['id']; ?>"><?php echo h($it['sku'] . ' · ' . $it['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td style="width:8rem"><input class="form-control" name="qty[]"></td>
                </tr>
            <?php endfor; ?>
            </tbody>
        </table>
        <label class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="reserve_stock" value="1" checked>
            <span class="form-check-label">Reserve stock</span>
        </label>
        <button class="btn btn-primary" type="submit">Create order</button>
    </form>
    <?php endif; ?>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-page-length="25" data-order-col="0" data-order-dir="desc">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Order</th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th>Fulfilment</th>
                    <th>Status</th>
                    <th class="finance-amount">Total</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($orders as $o): ?>
                <tr>
                    <td><?php echo (int) $o['id']; ?></td>
                    <td><?php echo h($o['order_no']); ?></td>
                    <td><?php echo h($o['order_date']); ?></td>
                    <td><?php echo h($o['customer_name']); ?></td>
                    <td><?php echo h($o['fulfilment']); ?></td>
                    <td><?php echo h($o['status']); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($o['total'])); ?></td>
                    <td class="text-nowrap">
                        <?php if (!empty($o['sale_id'])): ?>
                            <a class="btn btn-sm btn-secondary" href="ShopBillView.php?id=<?php echo (int) $o['sale_id']; ?>">Bill</a>
                        <?php endif; ?>
                        <?php if ($canAct && ($o['status'] ?? '') === 'reserved'): ?>
                        <form method="post" class="d-inline"><?php echo csrf_field(); ?>
                            <input type="hidden" name="do" value="release">
                            <input type="hidden" name="order_id" value="<?php echo (int) $o['id']; ?>">
                            <button class="btn btn-sm btn-outline-secondary" type="submit">Release stock</button>
                        </form>
                        <?php endif; ?>
                    </td>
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
