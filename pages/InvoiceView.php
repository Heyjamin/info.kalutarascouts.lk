<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
$id = request_int('id', 0, 'GET');
$inv = $id ? finance_invoice_get($conn, $id) : null;
if (!$inv) {
    flash_set('danger', 'Invoice not found.');
    header('Location: Finance.php');
    exit();
}
$lines = finance_invoice_lines($conn, $id);
$flash = flash_pull();
$payerType = (string) ($inv['payer_type'] ?? 'other');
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
            <h2><?php echo ks_icon('receipt', 'ks-icon', 20); ?> <?php echo h($inv['invoice_no']); ?></h2>
            <p class="lede"><?php echo h($inv['invoice_date']); ?> · <?php echo h($inv['status']); ?> · <?php echo h(finance_lkr($inv['total'])); ?></p>
        </div>
        <div class="ks-page-actions">
            <a class="btn btn-primary" href="InvoicePrint.php?id=<?php echo (int) $id; ?>" target="_blank"><?php echo ks_icon('printer', 'ks-icon', 16); ?> Print / PDF</a>
            <a class="btn btn-secondary" href="Finance.php"><?php echo ks_icon('wallet', 'ks-icon', 16); ?> Finance</a>
        </div>
    </div>
    <div class="ks-sheet mb-3">
        <h3 style="margin-top:0;font-size:1.05rem;">Received from</h3>
        <p class="mb-1"><span class="finance-tag"><?php echo h(finance_payer_type_label($payerType)); ?></span></p>
        <p class="mb-1"><strong><?php echo h($inv['payer_name'] ?: '—'); ?></strong></p>
        <?php if (!empty($inv['payer_reg_no'])): ?>
            <p class="mb-1 hint">Reg. No. <?php echo h($inv['payer_reg_no']); ?></p>
        <?php endif; ?>
        <?php if (!empty($inv['payer_group'])): ?>
            <p class="mb-1 hint">Scout group: <?php echo h($inv['payer_group']); ?></p>
        <?php endif; ?>
        <?php if (!empty($inv['payer_section'])): ?>
            <p class="mb-1 hint">Section: <?php echo h($inv['payer_section']); ?></p>
        <?php endif; ?>
        <?php if (!empty($inv['payer_address'])): ?>
            <p class="mb-1 hint">Address: <?php echo h($inv['payer_address']); ?></p>
        <?php endif; ?>
        <?php if (!empty($inv['payer_phone'])): ?>
            <p class="mb-1 hint">Contact: <?php echo h($inv['payer_phone']); ?></p>
        <?php endif; ?>
        <?php if (!empty($inv['payer_email'])): ?>
            <p class="mb-1 hint">Email: <?php echo h($inv['payer_email']); ?></p>
        <?php endif; ?>
        <?php
        $wdb = (isset($conn_wdb) && $conn_wdb instanceof mysqli) ? $conn_wdb : null;
        $issuer = finance_staff_display($wdb, (string) ($inv['issued_by'] ?? ''), 'Finance officer');
        ?>
        <p class="hint mb-0 mt-2">Issued by <?php echo h($issuer['name']); ?><?php echo $issuer['title'] !== '' ? ' (' . h($issuer['title']) . ')' : ''; ?>
            · Officer: <?php echo h($inv['officer_name_snapshot'] ?: '—'); ?>
            <?php if (!empty($inv['notes'])): ?> · Notes: <?php echo h($inv['notes']); ?><?php endif; ?></p>
    </div>
    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1"
               data-export-title="Invoice <?php echo h($inv['invoice_no']); ?>" data-page-length="25" data-order-col="0" data-order-dir="asc">
            <thead><tr><th>Description</th><th>Type</th><th class="finance-amount">Amount (LKR)</th></tr></thead>
            <tbody>
            <?php foreach ($lines as $ln): ?>
                <tr>
                    <td><?php echo h($ln['description']); ?></td>
                    <td><?php echo h(finance_line_type_label((string) $ln['line_type'])); ?></td>
                    <td class="finance-amount" data-order="<?php echo (float) $ln['line_total']; ?>"><?php echo h(finance_lkr($ln['line_total'])); ?></td>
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
