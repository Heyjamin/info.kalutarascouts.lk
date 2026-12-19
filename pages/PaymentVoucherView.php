<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
$id = request_int('id', 0, 'GET');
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
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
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
            <h2><?php echo ks_icon('banknote', 'ks-icon', 20); ?> <?php echo h($v['voucher_no']); ?></h2>
            <p class="lede"><?php echo h($v['voucher_date']); ?> · <?php echo h(finance_lkr($v['amount'])); ?> · <?php echo h($v['status']); ?></p>
        </div>
        <div class="ks-page-actions">
            <a class="btn btn-primary" href="PaymentVoucherPrint.php?id=<?php echo (int) $id; ?>" target="_blank"><?php echo ks_icon('printer', 'ks-icon', 16); ?> Print / PDF</a>
            <a class="btn btn-secondary" href="FinanceWithdrawals.php"><?php echo ks_icon('arrow-left', 'ks-icon', 16); ?> Withdrawals</a>
        </div>
    </div>
    <div class="ks-sheet mb-3">
        <h3 style="margin-top:0;font-size:1rem;">Payment</h3>
        <p><strong>Purpose:</strong> <?php echo h($v['purpose']); ?> (<?php echo h($v['purpose_type']); ?>)</p>
        <p><strong>In words:</strong> <?php echo h($v['amount_words']); ?></p>
        <?php
        $wdb = (isset($conn_wdb) && $conn_wdb instanceof mysqli) ? $conn_wdb : null;
        $authoriser = finance_staff_display($wdb, (string) ($v['authorized_by_name'] ?? ''), 'Authoriser');
        $approver = finance_staff_display($wdb, (string) ($v['approved_by_name'] ?? ''), 'Approver');
        ?>
        <p class="hint mb-0">Authorized by <?php echo h($authoriser['name']); ?><?php echo $authoriser['title'] !== '' ? ' (' . h($authoriser['title']) . ')' : ''; ?>
            · Approved by <?php echo h($approver['name']); ?><?php echo $approver['title'] !== '' ? ' (' . h($approver['title']) . ')' : ''; ?></p>
    </div>
    <div class="ks-sheet">
        <h3 style="margin-top:0;font-size:1rem;">Payee</h3>
        <div class="row g-2">
            <div class="col-md-6"><span class="hint">Name</span><div><?php echo h($v['payee_name'] ?: '—'); ?></div></div>
            <div class="col-md-6"><span class="hint">NIC *</span><div><?php echo h($v['payee_nic'] ?: '—'); ?></div></div>
            <div class="col-md-12"><span class="hint">Address</span><div><?php echo h($v['payee_address'] ?: '—'); ?></div></div>
            <div class="col-md-4"><span class="hint">Contact</span><div><?php echo h($v['payee_phone'] ?: '—'); ?></div></div>
            <div class="col-md-4"><span class="hint">Email</span><div><?php echo h($v['payee_email'] ?: '—'); ?></div></div>
            <div class="col-md-4"><span class="hint">Bank details</span><div><?php echo h($v['payee_bank_details'] ?: '—'); ?></div></div>
        </div>
        <p class="hint mb-0 mt-3">Printed voucher includes prepared / authorised / approved signature boxes and a <strong>Received by payee</strong> acknowledgment.</p>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
