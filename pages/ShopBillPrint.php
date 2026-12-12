<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_shop_schema($conn);

$id = request_int('id', 0, 'GET');
$sale = $id > 0 ? shop_sale_get($conn, $id) : null;
if (!$sale) {
    http_response_code(404);
    echo 'Bill not found.';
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
    <title>Print <?php echo h($sale['bill_no']); ?></title>
    <?php portal_styles('../'); ?>
    <style>
      @media print { .no-print { display:none !important; } body { background:#fff; } }
      .bill-print { max-width: 28rem; margin: 1rem auto; font-family: ui-monospace, Consolas, monospace; }
      .bill-print h1 { font-size: 1.15rem; margin: 0 0 .25rem; }
      .bill-print table { width: 100%; border-collapse: collapse; font-size: .9rem; }
      .bill-print td, .bill-print th { padding: .2rem 0; vertical-align: top; }
      .bill-print .r { text-align: right; }
    </style>
</head>
<body>
<div class="no-print container my-3">
    <button class="btn btn-primary" type="button" onclick="window.print()">Print</button>
    <a class="btn btn-secondary" href="ShopBillView.php?id=<?php echo (int) $id; ?>">Back</a>
</div>
<div class="bill-print">
    <h1>Kalutara Scout Shop</h1>
    <div><?php echo h($sale['bill_no']); ?></div>
    <div><?php echo h($sale['sale_date']); ?> · <?php echo h($sale['tender']); ?></div>
    <div>Cashier: <?php echo h($cashier['display_name'] ?? ''); ?></div>
    <?php if (!empty($sale['customer_name'])): ?>
    <div>Customer: <?php echo h($sale['customer_name']); ?></div>
    <?php endif; ?>
    <hr>
    <table>
        <thead>
            <tr><th>Item</th><th class="r">Qty</th><th class="r">Amt</th></tr>
        </thead>
        <tbody>
        <?php foreach ($lines as $ln): ?>
            <tr>
                <td><?php echo h(($ln['sku'] ?? '') . ' ' . ($ln['name'] ?? '')); ?></td>
                <td class="r"><?php echo h((string) $ln['qty']); ?></td>
                <td class="r"><?php echo h(finance_lkr($ln['line_total'])); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <hr>
    <table>
        <tr><td>Subtotal</td><td class="r"><?php echo h(finance_lkr($sale['subtotal'])); ?></td></tr>
        <tr><td>Discount</td><td class="r"><?php echo h(finance_lkr($sale['discount'])); ?></td></tr>
        <tr><td><strong>Total</strong></td><td class="r"><strong><?php echo h(finance_lkr($sale['total'])); ?></strong></td></tr>
    </table>
    <p style="margin-top:1rem;font-size:.8rem;">Thank you — Be Prepared.</p>
</div>
<script>window.addEventListener('load', function () { /* optional auto-print */ });</script>
</body>
</html>
