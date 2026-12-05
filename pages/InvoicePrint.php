<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
$id = request_int('id', 0);
$inv = $id ? finance_invoice_get($conn, $id) : null;
if (!$inv) {
    http_response_code(404);
    echo 'Invoice not found';
    exit();
}
$lines = finance_invoice_lines($conn, $id);
$bankName = finance_setting($conn, 'finance_bank_name', '');
$bankBranch = finance_setting($conn, 'finance_bank_branch', '');
$bankAcc = finance_setting($conn, 'finance_bank_account_no', '');
$org = finance_setting($conn, 'finance_bank_account_name', 'Kalutara District Scout Association');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?php echo h($inv['invoice_no']); ?></title>
    <style>
        body { font-family: Georgia, "Times New Roman", serif; color: #1a1a1a; margin: 24px; }
        h1 { font-size: 1.4rem; margin: 0 0 .25rem; }
        .meta { color: #444; margin-bottom: 1.5rem; }
        table { width: 100%; border-collapse: collapse; margin: 1rem 0; }
        th, td { border-bottom: 1px solid #ccc; padding: .45rem .25rem; text-align: left; }
        .sign { display: flex; justify-content: space-between; margin-top: 3rem; gap: 2rem; }
        .sign div { flex: 1; border-top: 1px solid #333; padding-top: .5rem; font-size: .9rem; }
        @media print { .no-print { display: none; } body { margin: 12mm; } }
    </style>
</head>
<body>
<p class="no-print"><button onclick="window.print()">Print / Save as PDF</button></p>
<h1><?php echo h($org); ?></h1>
<p class="meta">Official receipt / invoice<br>
<strong><?php echo h($inv['invoice_no']); ?></strong> · <?php echo h($inv['invoice_date']); ?> · FY <?php echo h($inv['fy_label']); ?>
<?php if ($inv['status'] === 'void'): ?> · <strong>VOID</strong><?php endif; ?></p>
<p><strong>Received from:</strong> <?php echo h($inv['payer_name'] ?: '—'); ?><br>
<?php if ($inv['payer_reg_no']): ?>Reg. No. <?php echo h($inv['payer_reg_no']); ?><br><?php endif; ?>
<?php if ($inv['payer_group']): ?>Group: <?php echo h($inv['payer_group']); ?><?php endif; ?></p>
<table>
    <thead><tr><th>Description</th><th>Amount (Rs.)</th></tr></thead>
    <tbody>
    <?php foreach ($lines as $ln): ?>
        <tr><td><?php echo h($ln['description']); ?></td><td><?php echo h(finance_money($ln['line_total'])); ?></td></tr>
    <?php endforeach; ?>
    <tr><th>Total</th><th><?php echo h(finance_money($inv['total'])); ?></th></tr>
    </tbody>
</table>
<p>Amount in words: <?php echo h(finance_amount_in_words((float) $inv['total'])); ?></p>
<p class="meta">Census collections are held for remittance to National Headquarters.
    Bank: <?php echo h($bankName ?: '—'); ?><?php echo $bankBranch ? ' · ' . h($bankBranch) : ''; ?><?php echo $bankAcc ? ' · A/C ' . h($bankAcc) : ''; ?></p>
<div class="sign">
    <div>Issued by<br><?php echo h($inv['issued_by']); ?></div>
    <div>Authorized Census Officer<br><?php echo h($inv['officer_name_snapshot'] ?: '________________'); ?><br><span style="font-size:.85em"><?php echo h($inv['officer_title_snapshot'] ?: ''); ?></span></div>
</div>
</body>
</html>
<?php $conn->close(); ?>
