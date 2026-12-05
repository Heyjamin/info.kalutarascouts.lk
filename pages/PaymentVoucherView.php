<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
$id = request_int('id', 0);
$v = $id ? finance_voucher_get($conn, $id) : null;
if (!$v) {
    flash_set('danger', 'Voucher not found.');
    header('Location: Finance.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Voucher <?php echo h($v['voucher_no']); ?></title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo h($v['voucher_no']); ?></h2>
            <p class="lede"><?php echo h($v['voucher_date']); ?> · Rs. <?php echo h(finance_money($v['amount'])); ?> · <?php echo h($v['status']); ?></p>
        </div>
        <div class="d-flex gap-2">
            <a class="btn btn-primary" href="PaymentVoucherPrint.php?id=<?php echo (int) $id; ?>" target="_blank">Print / PDF</a>
            <a class="btn btn-secondary" href="FinanceWithdrawals.php">Withdrawals</a>
        </div>
    </div>
    <div class="ks-sheet">
        <p><strong>Payee:</strong> <?php echo h($v['payee_name']); ?><br><?php echo h($v['payee_details']); ?></p>
        <p><strong>Purpose:</strong> <?php echo h($v['purpose']); ?> (<?php echo h($v['purpose_type']); ?>)</p>
        <p><strong>In words:</strong> <?php echo h($v['amount_words']); ?></p>
        <p class="hint">Authorized by <?php echo h($v['authorized_by_name']); ?> · Approved by <?php echo h($v['approved_by_name']); ?></p>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
