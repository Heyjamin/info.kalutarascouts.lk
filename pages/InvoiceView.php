<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
$id = request_int('id', 0);
$inv = $id ? finance_invoice_get($conn, $id) : null;
if (!$inv) {
    flash_set('danger', 'Invoice not found.');
    header('Location: Finance.php');
    exit();
}
$lines = finance_invoice_lines($conn, $id);
$flash = flash_pull();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice <?php echo h($inv['invoice_no']); ?></title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <?php render_flash($flash); ?>
    <div class="ks-page-head">
        <div>
            <h2><?php echo h($inv['invoice_no']); ?></h2>
            <p class="lede"><?php echo h($inv['invoice_date']); ?> · <?php echo h($inv['status']); ?> · Rs. <?php echo h(finance_money($inv['total'])); ?></p>
        </div>
        <div class="d-flex gap-2">
            <a class="btn btn-primary" href="InvoicePrint.php?id=<?php echo (int) $id; ?>" target="_blank">Print / PDF</a>
            <a class="btn btn-secondary" href="Finance.php">Finance</a>
        </div>
    </div>
    <div class="ks-sheet">
        <p><strong>Payer:</strong> <?php echo h($inv['payer_name']); ?>
            <?php if ($inv['payer_reg_no']): ?> · <?php echo h($inv['payer_reg_no']); ?><?php endif; ?>
            <?php if ($inv['payer_group']): ?> · <?php echo h($inv['payer_group']); ?><?php endif; ?></p>
        <p class="hint">Issued by <?php echo h($inv['issued_by']); ?> · Officer: <?php echo h($inv['officer_name_snapshot'] ?: '—'); ?></p>
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1"
               data-export-title="Invoice <?php echo h($inv['invoice_no']); ?>" data-page-length="25" data-order-col="0" data-order-dir="asc">
            <thead><tr><th>Description</th><th>Type</th><th>Amount</th></tr></thead>
            <tbody>
            <?php foreach ($lines as $ln): ?>
                <tr>
                    <td><?php echo h($ln['description']); ?></td>
                    <td><?php echo h($ln['line_type']); ?></td>
                    <td data-order="<?php echo (float) $ln['line_total']; ?>">Rs. <?php echo h(finance_money($ln['line_total'])); ?></td>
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
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
