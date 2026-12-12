<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_shop_schema($conn);

$flash = flash_pull();
$error = '';
$id = request_int('id', 0, 'GET');
$sale = $id > 0 ? shop_sale_get($conn, $id) : null;
if (!$sale) {
    flash_set('error', 'Bill not found.');
    header('Location: ShopCashier.php');
    exit();
}
$lines = [];
$lr = @$conn->query(
    'SELECT l.*, i.sku, i.name FROM shop_sale_line l
     LEFT JOIN finance_inventory_item i ON i.id = l.item_id
     WHERE l.sale_id = ' . (int) $id . ' ORDER BY l.id'
);
while ($lr && ($row = $lr->fetch_assoc())) {
    $lines[] = $row;
}
if ($lr) {
    $lr->free();
}
$cashier = shop_cashier_get($conn, (int) $sale['cashier_id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo h($sale['bill_no']); ?></title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Shop</p>
            <h1><?php echo ks_icon('receipt', 'ks-icon', 26); ?> <?php echo h($sale['bill_no']); ?></h1>
            <p class="lede">Sale on <?php echo h($sale['sale_date']); ?> · <?php echo h($sale['tender']); ?> · <?php echo h($sale['status']); ?></p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Total</span><strong><?php echo h(finance_lkr($sale['total'])); ?></strong></div>
            <div><span class="finance-meta-label">Cashier</span><strong><?php echo h($cashier['display_name'] ?? ''); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <div class="mb-2 d-flex flex-wrap gap-2">
        <a class="btn btn-primary" href="ShopBillPrint.php?id=<?php echo (int) $id; ?>" target="_blank">Print</a>
        <a class="btn btn-secondary" href="ShopCashier.php">Back to POS</a>
    </div>

    <div class="ks-sheet mb-3">
        <p class="mb-1"><strong>Customer:</strong> <?php echo h($sale['customer_name'] ?: '—'); ?></p>
        <p class="mb-1"><strong>Business date:</strong> <?php echo h($sale['business_date']); ?></p>
        <p class="mb-0"><strong>Session:</strong> #<?php echo (int) $sale['session_id']; ?></p>
    </div>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Item</th>
                    <th class="finance-amount">Qty</th>
                    <th class="finance-amount">List</th>
                    <th class="finance-amount">Disc</th>
                    <th class="finance-amount">Net</th>
                    <th class="finance-amount">Line</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($lines as $ln): ?>
                <tr>
                    <td><?php echo h($ln['sku'] ?? ''); ?></td>
                    <td><?php echo h($ln['name'] ?? ''); ?></td>
                    <td class="finance-amount"><?php echo h((string) $ln['qty']); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($ln['list_price'])); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($ln['discount'])); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($ln['net_price'])); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($ln['line_total'])); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="6" class="text-end">Subtotal</th>
                    <th class="finance-amount"><?php echo h(finance_lkr($sale['subtotal'])); ?></th>
                </tr>
                <tr>
                    <th colspan="6" class="text-end">Discount</th>
                    <th class="finance-amount"><?php echo h(finance_lkr($sale['discount'])); ?></th>
                </tr>
                <tr>
                    <th colspan="6" class="text-end">Total</th>
                    <th class="finance-amount"><?php echo h(finance_lkr($sale['total'])); ?></th>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
