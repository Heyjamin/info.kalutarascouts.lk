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
$tenderLabel = [
    'cash' => 'CASH',
    'shop_bank' => 'BANK TRANSFER',
    'cheque' => 'CHEQUE',
][(string) ($sale['tender'] ?? '')] ?? strtoupper((string) ($sale['tender'] ?? ''));
$printedAt = date('Y-m-d H:i');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt <?php echo h($sale['bill_no']); ?></title>
    <?php portal_styles('../'); ?>
    <style>
      :root { color-scheme: light; }
      body { background: #eef1f6; margin: 0; color: #111; }
      .no-print { padding: 1rem; text-align: center; }
      .receipt {
        width: 80mm;
        max-width: 100%;
        margin: 1rem auto 2rem;
        background: #fff;
        color: #111;
        padding: 14px 12px 18px;
        box-shadow: 0 8px 28px rgba(15, 23, 42, 0.12);
        font-family: "Courier New", ui-monospace, Consolas, monospace;
        font-size: 12px;
        line-height: 1.35;
      }
      .receipt-brand { text-align: center; margin-bottom: 10px; }
      .receipt-brand img { width: 52px; height: 52px; object-fit: contain; margin-bottom: 6px; }
      .receipt-brand strong { display: block; font-size: 13px; letter-spacing: 0.02em; }
      .receipt-brand span { display: block; font-size: 11px; color: #444; }
      .receipt-rule { border: 0; border-top: 1px dashed #999; margin: 8px 0; }
      .receipt-meta { width: 100%; }
      .receipt-meta td { padding: 1px 0; vertical-align: top; }
      .receipt-meta td.r { text-align: right; }
      .receipt-lines { width: 100%; border-collapse: collapse; }
      .receipt-lines th { text-align: left; border-bottom: 1px solid #bbb; padding: 2px 0; font-size: 11px; }
      .receipt-lines th.r, .receipt-lines td.r { text-align: right; }
      .receipt-lines td { padding: 4px 0; vertical-align: top; }
      .receipt-lines small { display: block; color: #555; font-size: 10px; }
      .receipt-totals { width: 100%; margin-top: 4px; }
      .receipt-totals td { padding: 2px 0; }
      .receipt-totals td.r { text-align: right; }
      .receipt-totals .grand td { font-weight: 700; font-size: 13px; border-top: 1px solid #111; padding-top: 6px; }
      .receipt-thanks { text-align: center; margin: 12px 0 0; font-size: 11px; }
      .receipt-footer { text-align: center; margin-top: 8px; font-size: 10px; color: #555; }
      @media print {
        .no-print { display: none !important; }
        body { background: #fff; }
        .receipt { box-shadow: none; margin: 0 auto; width: 80mm; }
      }
    </style>
</head>
<body>
<div class="no-print">
    <button class="btn btn-primary" type="button" onclick="window.print()"><?php echo ks_icon('printer', 'ks-icon', 16); ?> Print</button>
    <a class="btn btn-secondary" href="ShopBillView.php?id=<?php echo (int) $id; ?>">Back</a>
    <a class="btn btn-outline-secondary" href="ShopCashier.php">New sale</a>
</div>

<article class="receipt" aria-label="Sales receipt">
    <div class="receipt-brand">
        <img src="<?php echo h(brand_logo_url('192')); ?>" alt="">
        <strong><?php echo h(strtoupper(brand_org_name())); ?></strong>
        <span>SCOUT SHOP · SALES RECEIPT</span>
    </div>
    <hr class="receipt-rule">
    <table class="receipt-meta">
        <tr><td>Bill</td><td class="r"><?php echo h($sale['bill_no']); ?></td></tr>
        <tr><td>Date</td><td class="r"><?php echo h($sale['sale_date']); ?></td></tr>
        <tr><td>Printed</td><td class="r"><?php echo h($printedAt); ?></td></tr>
        <tr><td>Cashier</td><td class="r"><?php echo h($cashier['display_name'] ?? '—'); ?></td></tr>
        <tr><td>Tender</td><td class="r"><?php echo h($tenderLabel); ?></td></tr>
        <tr><td>Customer</td><td class="r"><?php echo h($sale['customer_name'] ?: 'Walk-in'); ?></td></tr>
        <?php if (trim((string) ($sale['customer_contact'] ?? '')) !== ''): ?>
        <tr><td>Contact</td><td class="r"><?php echo h($sale['customer_contact']); ?></td></tr>
        <?php endif; ?>
        <?php if (trim((string) ($sale['customer_address'] ?? '')) !== ''): ?>
        <tr><td>Address</td><td class="r"><?php echo h($sale['customer_address']); ?></td></tr>
        <?php endif; ?>
        <?php if (($sale['tender'] ?? '') === 'shop_bank' && trim((string) ($sale['bank_ref'] ?? '')) !== ''): ?>
        <tr><td>Bank ref</td><td class="r"><?php echo h($sale['bank_ref']); ?></td></tr>
        <?php endif; ?>
        <?php if (($sale['tender'] ?? '') === 'cheque'): ?>
        <tr><td>Chq No</td><td class="r"><?php echo h($sale['cheque_no'] ?: '—'); ?></td></tr>
        <tr><td>Chq Date</td><td class="r"><?php echo h($sale['cheque_date'] ?: '—'); ?></td></tr>
        <tr><td>Bank</td><td class="r"><?php echo h($sale['cheque_bank'] ?: '—'); ?></td></tr>
        <tr><td>Drawn by</td><td class="r"><?php echo h($sale['cheque_drawer'] ?: '—'); ?></td></tr>
        <?php endif; ?>
    </table>
    <hr class="receipt-rule">
    <table class="receipt-lines">
        <thead>
            <tr><th>Item</th><th class="r">Qty</th><th class="r">Amt</th></tr>
        </thead>
        <tbody>
        <?php foreach ($lines as $ln): ?>
            <tr>
                <td>
                    <?php echo h($ln['name'] ?? ''); ?>
                    <small><?php echo h($ln['sku'] ?? ''); ?> @ <?php echo h(number_format((float) $ln['net_price'], 2)); ?></small>
                </td>
                <td class="r"><?php echo h((string) $ln['qty']); ?></td>
                <td class="r"><?php echo h(number_format((float) $ln['line_total'], 2)); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <hr class="receipt-rule">
    <table class="receipt-totals">
        <tr><td>Subtotal</td><td class="r"><?php echo h(number_format((float) $sale['subtotal'], 2)); ?></td></tr>
        <tr><td>Discount</td><td class="r"><?php echo h(number_format((float) $sale['discount'], 2)); ?></td></tr>
        <tr class="grand"><td>TOTAL (LKR)</td><td class="r"><?php echo h(number_format((float) $sale['total'], 2)); ?></td></tr>
    </table>
    <p class="receipt-thanks">Thank you — Be Prepared.</p>
    <div class="receipt-footer">
        Kalutara District Scout Association<br>
        Keep this receipt for your records
    </div>
</article>
<script>
window.addEventListener('load', function () {
  // Auto-open print dialog for receipt printers
  setTimeout(function () { window.print(); }, 250);
});
</script>
</body>
</html>
