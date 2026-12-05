<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
$id = request_int('id', 0, 'GET');
$n = $id ? finance_credit_note_get($conn, $id) : null;
if (!$n) {
    flash_set('danger', 'Credit note not found.');
    header('Location: FinanceCreditNotes.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Credit note <?php echo h($n['credit_no']); ?></title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo h($n['credit_no']); ?></h2>
            <p class="lede"><?php echo h($n['credit_date']); ?> · <?php echo h(finance_lkr($n['amount'])); ?> · <?php echo h(strtoupper((string) $n['status'])); ?></p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a class="btn btn-primary" href="CreditNotePrint.php?id=<?php echo (int) $id; ?>" target="_blank">Print / PDF</a>
            <?php if (in_array((string) $n['status'], ['open', 'partially_settled'], true) && (float) $n['amount_outstanding'] > 0.009): ?>
                <a class="btn btn-secondary" href="FinanceWithdrawals.php?settle_credit=<?php echo (int) $id; ?>">Settle by voucher</a>
            <?php endif; ?>
            <a class="btn btn-secondary" href="FinanceCreditNotes.php">All credit notes</a>
        </div>
    </div>

    <div class="ks-sheet mb-3">
        <h3 style="margin-top:0;font-size:1rem;">Advance</h3>
        <p><strong>Purpose:</strong> <?php echo h($n['purpose']); ?></p>
        <p><strong>Amount:</strong> <?php echo h(finance_lkr($n['amount'])); ?></p>
        <p><strong>Outstanding:</strong> <?php echo h(finance_lkr($n['amount_outstanding'])); ?></p>
        <?php if (!empty($n['notes'])): ?>
            <p class="mb-0"><strong>Notes:</strong> <?php echo h($n['notes']); ?></p>
        <?php endif; ?>
    </div>

    <div class="ks-sheet">
        <h3 style="margin-top:0;font-size:1rem;">Creditor</h3>
        <div class="row g-2">
            <div class="col-md-6"><span class="hint">Name</span><div><?php echo h($n['creditor_name'] ?: '—'); ?></div></div>
            <div class="col-md-6"><span class="hint">NIC</span><div><?php echo h($n['creditor_nic'] ?: '—'); ?></div></div>
            <div class="col-md-12"><span class="hint">Address</span><div><?php echo h($n['creditor_address'] ?: '—'); ?></div></div>
            <div class="col-md-6"><span class="hint">Contact</span><div><?php echo h($n['creditor_phone'] ?: '—'); ?></div></div>
            <div class="col-md-6"><span class="hint">Email</span><div><?php echo h($n['creditor_email'] ?: '—'); ?></div></div>
            <?php if (!empty($n['creditor_bank_details'])): ?>
                <div class="col-md-12"><span class="hint">Bank details</span><div><?php echo h($n['creditor_bank_details']); ?></div></div>
            <?php endif; ?>
        </div>
        <p class="hint mb-0 mt-3">Recorded by <?php echo h($n['recorded_by'] ?: '—'); ?> · <?php echo h($n['recorded_at'] ?? ''); ?></p>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
