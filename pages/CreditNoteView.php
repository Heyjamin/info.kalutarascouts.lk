<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
$flash = flash_pull();
$id = request_int('id', 0, 'GET');
$note = $id ? finance_credit_note_get($conn, $id) : null;
if (!$note) {
    flash_set('danger', 'Credit note not found.');
    header('Location: FinanceCreditNotes.php');
    exit();
}
$creditorName = trim((string) ($note['creditor_name'] ?? ''));
$creditorNic = trim((string) ($note['creditor_nic'] ?? ''));
$creditorAddress = trim((string) ($note['creditor_address'] ?? ''));
$creditorPhone = trim((string) ($note['creditor_phone'] ?? ''));
$creditorEmail = trim((string) ($note['creditor_email'] ?? ''));
$creditorBank = trim((string) ($note['creditor_bank_details'] ?? ''));
$purpose = trim((string) ($note['purpose'] ?? ''));
$notesText = trim((string) ($note['notes'] ?? ''));
$amount = (float) ($note['amount'] ?? 0);
$outstanding = (float) ($note['amount_outstanding'] ?? 0);
$wdb = (isset($conn_wdb) && $conn_wdb instanceof mysqli) ? $conn_wdb : null;
$recorder = finance_staff_display($wdb, (string) ($note['recorded_by'] ?? ''), 'Finance officer');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Credit note <?php echo h($note['credit_no']); ?></title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('hand-coins', 'ks-icon', 20); ?> <?php echo h($note['credit_no']); ?></h2>
            <p class="lede"><?php echo h($note['credit_date'] ?: '—'); ?> · <?php echo h(finance_lkr($amount)); ?> · <?php echo h(strtoupper((string) ($note['status'] ?: '—'))); ?></p>
        </div>
        <div class="ks-page-actions">
            <a class="btn btn-primary" href="CreditNotePrint.php?id=<?php echo (int) $id; ?>" target="_blank"><?php echo ks_icon('printer', 'ks-icon', 16); ?> Print / PDF</a>
            <?php if (in_array((string) $note['status'], ['open', 'partially_settled'], true) && $outstanding > 0.009): ?>
                <a class="btn btn-secondary" href="FinanceWithdrawals.php?settle_credit=<?php echo (int) $id; ?>"><?php echo ks_icon('banknote', 'ks-icon', 16); ?> Settle by voucher</a>
            <?php endif; ?>
            <a class="btn btn-secondary" href="FinanceCreditNotes.php"><?php echo ks_icon('arrow-left', 'ks-icon', 16); ?> All credit notes</a>
        </div>
    </div>
    <?php render_flash($flash); ?>

    <div class="ks-sheet mb-3">
        <h3 style="margin-top:0;font-size:1rem;">Advance</h3>
        <div class="row g-2">
            <div class="col-md-6"><span class="hint">Purpose</span><div><?php echo h($purpose !== '' ? $purpose : '—'); ?></div></div>
            <div class="col-md-3"><span class="hint">Amount</span><div class="finance-amount"><strong><?php echo h(finance_lkr($amount)); ?></strong></div></div>
            <div class="col-md-3"><span class="hint">Outstanding</span><div class="finance-amount"><strong><?php echo h(finance_lkr($outstanding)); ?></strong></div></div>
            <div class="col-md-12"><span class="hint">In words</span><div><?php echo h(finance_amount_in_words($amount)); ?></div></div>
            <?php if ($notesText !== ''): ?>
                <div class="col-md-12"><span class="hint">Notes</span><div><?php echo h($notesText); ?></div></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="ks-sheet">
        <h3 style="margin-top:0;font-size:1rem;">Credit payer</h3>
        <div class="row g-2">
            <div class="col-md-6"><span class="hint">Name</span><div><?php echo h($creditorName !== '' ? $creditorName : '—'); ?></div></div>
            <div class="col-md-6"><span class="hint">NIC</span><div><?php echo h($creditorNic !== '' ? $creditorNic : '—'); ?></div></div>
            <div class="col-md-12"><span class="hint">Address</span><div><?php echo h($creditorAddress !== '' ? $creditorAddress : '—'); ?></div></div>
            <div class="col-md-6"><span class="hint">Contact</span><div><?php echo h($creditorPhone !== '' ? $creditorPhone : '—'); ?></div></div>
            <div class="col-md-6"><span class="hint">Email</span><div><?php echo h($creditorEmail !== '' ? $creditorEmail : '—'); ?></div></div>
            <?php if ($creditorBank !== ''): ?>
                <div class="col-md-12"><span class="hint">Bank details</span><div><?php echo h($creditorBank); ?></div></div>
            <?php endif; ?>
        </div>
        <p class="hint mb-0 mt-3">Recorded by <?php echo h($recorder['name'] !== '' ? $recorder['name'] : ($note['recorded_by'] ?: '—')); ?> · <?php echo h($note['recorded_at'] ?? ''); ?></p>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
