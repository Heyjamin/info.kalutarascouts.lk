<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
$id = request_int('id', 0);
$v = $id ? finance_voucher_get($conn, $id) : null;
if (!$v) {
    http_response_code(404);
    echo 'Voucher not found';
    exit();
}
$org = finance_setting($conn, 'finance_bank_account_name', 'Kalutara District Scout Association');
$bank = finance_setting($conn, 'finance_bank_name', '');
$branch = finance_setting($conn, 'finance_bank_branch', '');
$acc = finance_setting($conn, 'finance_bank_account_no', '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?php echo h($v['voucher_no']); ?></title>
    <style>
        body { font-family: Georgia, "Times New Roman", serif; margin: 24px; color: #111; }
        h1 { font-size: 1.35rem; margin: 0; }
        .box { border: 1px solid #222; padding: 1rem 1.25rem; margin-top: 1rem; }
        .row { display: flex; justify-content: space-between; gap: 1rem; margin: .4rem 0; }
        .sign { display: flex; gap: 1.5rem; margin-top: 2.5rem; }
        .sign > div { flex: 1; border-top: 1px solid #222; padding-top: .4rem; min-height: 4.5rem; font-size: .9rem; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
<p class="no-print"><button onclick="window.print()">Print / Save as PDF</button></p>
<h1><?php echo h($org); ?></h1>
<p>PAYMENT VOUCHER · <strong><?php echo h($v['voucher_no']); ?></strong>
<?php if ($v['status'] === 'void'): ?> · VOID<?php endif; ?></p>
<div class="box">
    <div class="row"><span>Date</span><strong><?php echo h($v['voucher_date']); ?></strong></div>
    <div class="row"><span>FY</span><strong><?php echo h($v['fy_label']); ?></strong></div>
    <div class="row"><span>Payee</span><strong><?php echo h($v['payee_name']); ?></strong></div>
    <?php if ($v['payee_details']): ?><div class="row"><span>Payee details</span><span><?php echo h($v['payee_details']); ?></span></div><?php endif; ?>
    <div class="row"><span>Amount</span><strong>Rs. <?php echo h(finance_money($v['amount'])); ?></strong></div>
    <div class="row"><span>In words</span><span><?php echo h($v['amount_words']); ?></span></div>
    <div class="row"><span>Purpose</span><span><?php echo h($v['purpose']); ?></span></div>
    <div class="row"><span>Type</span><span><?php echo h($v['purpose_type']); ?><?php if ($v['census_year']): ?> · census <?php echo (int) $v['census_year']; ?><?php endif; ?></span></div>
    <div class="row"><span>Withdrawal ref</span><span>#<?php echo (int) $v['withdrawal_id']; ?></span></div>
    <p style="margin-top:1rem;font-size:.9rem;">This payment is a valid obligation of the district. Drawn from district bank<?php
        echo $bank ? ' (' . h($bank) : '';
        echo $branch ? ($bank ? ', ' : ' (') . h($branch) : '';
        echo ($bank || $branch) ? ')' : '';
        echo $acc ? ' A/C ' . h($acc) : '';
    ?>.</p>
</div>
<div class="sign">
    <div>Prepared / issued<br><?php echo h($v['issued_by']); ?></div>
    <div>Authorized<br><?php echo h($v['authorized_by_name'] ?: '________________'); ?><br><?php echo h($v['authorized_at']); ?></div>
    <div>Approved — District Commissioner<br><?php echo h($v['approved_by_name'] ?: '________________'); ?><br><?php echo h($v['approved_at']); ?></div>
    <div>Census Officer<br><?php echo h($v['officer_name'] ?: '________________'); ?><br><?php echo h($v['officer_title']); ?></div>
</div>
</body>
</html>
<?php $conn->close(); ?>
