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
$tenderLabel = [
    'cash' => 'Cash',
    'shop_bank' => 'Bank transfer',
    'cheque' => 'Cheque',
][(string) ($sale['tender'] ?? '')] ?? ucfirst((string) ($sale['tender'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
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
            <p class="finance-eyebrow">Scout Shop · Sales receipt</p>
            <h1><?php echo ks_icon('receipt', 'ks-icon', 26); ?> <?php echo h($sale['bill_no']); ?></h1>
            <p class="lede"><?php echo h($sale['sale_date']); ?> · <?php echo h($tenderLabel); ?> · <?php echo h(ucfirst((string) $sale['status'])); ?></p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Total</span><strong><?php echo h(finance_lkr($sale['total'])); ?></strong></div>
            <div><span class="finance-meta-label">Cashier</span><strong><?php echo h($cashier['display_name'] ?? '—'); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ShopSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <div class="mb-3 d-flex flex-wrap gap-2 no-print">
        <a class="btn btn-primary" href="ShopBillPrint.php?id=<?php echo (int) $id; ?>" target="_blank" rel="noopener"><?php echo ks_icon('printer', 'ks-icon', 16); ?> Print receipt</a>
        <a class="btn btn-secondary" href="ShopCashier.php">New sale</a>
        <a class="btn btn-outline-secondary" href="ShopOrders.php">All orders</a>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="pos-receipt-card">
                <div class="pos-receipt-brand">
                    <img src="<?php echo h(brand_logo_url('192')); ?>" alt="" width="48" height="48">
                    <div>
                        <strong><?php echo h(brand_org_name()); ?></strong>
                        <span>Scout Shop · Sales Receipt</span>
                    </div>
                </div>
                <div class="pos-receipt-meta">
                    <div><span>Bill No</span><strong><?php echo h($sale['bill_no']); ?></strong></div>
                    <div><span>Date</span><strong><?php echo h($sale['sale_date']); ?></strong></div>
                    <div><span>Cashier</span><strong><?php echo h($cashier['display_name'] ?? '—'); ?></strong></div>
                    <div><span>Tender</span><strong><?php echo h($tenderLabel); ?></strong></div>
                    <div><span>Customer</span><strong><?php echo h($sale['customer_name'] ?: 'Walk-in'); ?></strong></div>
                    <?php if (trim((string) ($sale['customer_contact'] ?? '')) !== ''): ?>
                    <div><span>Contact</span><strong><?php echo h($sale['customer_contact']); ?></strong></div>
                    <?php endif; ?>
                    <?php if (trim((string) ($sale['customer_address'] ?? '')) !== ''): ?>
                    <div><span>Address</span><strong><?php echo h($sale['customer_address']); ?></strong></div>
                    <?php endif; ?>
                    <div><span>Session</span><strong>#<?php echo (int) $sale['session_id']; ?></strong></div>
                    <?php if (($sale['tender'] ?? '') === 'shop_bank' && trim((string) ($sale['bank_ref'] ?? '')) !== ''): ?>
                    <div><span>Bank ref</span><strong><?php echo h($sale['bank_ref']); ?></strong></div>
                    <?php endif; ?>
                    <?php if (($sale['tender'] ?? '') === 'cheque'): ?>
                    <div><span>Cheque No</span><strong><?php echo h($sale['cheque_no'] ?: '—'); ?></strong></div>
                    <div><span>Cheque Date</span><strong><?php echo h($sale['cheque_date'] ?: '—'); ?></strong></div>
                    <div><span>Bank</span><strong><?php echo h($sale['cheque_bank'] ?: '—'); ?></strong></div>
                    <div><span>Drawn by</span><strong><?php echo h($sale['cheque_drawer'] ?: '—'); ?></strong></div>
                    <?php endif; ?>
                </div>
                <table class="pos-receipt-lines">
                    <thead>
                        <tr><th>Item</th><th class="r">Qty</th><th class="r">Amt</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($lines as $ln): ?>
                        <tr>
                            <td>
                                <strong><?php echo h($ln['name'] ?? ''); ?></strong>
                                <small><?php echo h($ln['sku'] ?? ''); ?></small>
                            </td>
                            <td class="r"><?php echo h((string) $ln['qty']); ?></td>
                            <td class="r"><?php echo h(number_format((float) $ln['line_total'], 2)); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="pos-receipt-totals">
                    <div><span>Subtotal</span><strong><?php echo h(finance_lkr($sale['subtotal'])); ?></strong></div>
                    <div><span>Discount</span><strong><?php echo h(finance_lkr($sale['discount'])); ?></strong></div>
                    <div class="is-grand"><span>Total</span><strong><?php echo h(finance_lkr($sale['total'])); ?></strong></div>
                </div>
                <p class="pos-receipt-thanks">Thank you — Be Prepared.</p>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="ks-sheet p-0 ks-table-card">
                <table class="table table-striped mb-0">
                    <thead>
                        <tr>
                            <th>SKU</th>
                            <th>Item</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">List</th>
                            <th class="text-end">Disc</th>
                            <th class="text-end">Net</th>
                            <th class="text-end">Line</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($lines as $ln): ?>
                        <tr>
                            <td><?php echo h($ln['sku'] ?? ''); ?></td>
                            <td><?php echo h($ln['name'] ?? ''); ?></td>
                            <td class="text-end finance-amount"><?php echo h((string) $ln['qty']); ?></td>
                            <td class="text-end finance-amount"><?php echo h(finance_lkr($ln['list_price'])); ?></td>
                            <td class="text-end finance-amount"><?php echo h(finance_lkr($ln['discount'])); ?></td>
                            <td class="text-end finance-amount"><?php echo h(finance_lkr($ln['net_price'])); ?></td>
                            <td class="text-end finance-amount"><?php echo h(finance_lkr($ln['line_total'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="6" class="text-end">Subtotal</th>
                            <th class="text-end finance-amount"><?php echo h(finance_lkr($sale['subtotal'])); ?></th>
                        </tr>
                        <tr>
                            <th colspan="6" class="text-end">Discount</th>
                            <th class="text-end finance-amount"><?php echo h(finance_lkr($sale['discount'])); ?></th>
                        </tr>
                        <tr>
                            <th colspan="6" class="text-end">Total</th>
                            <th class="text-end finance-amount"><?php echo h(finance_lkr($sale['total'])); ?></th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
