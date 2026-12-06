<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
$id = request_int('id', 0, 'GET');
$note = $id ? finance_credit_note_get($conn, $id) : null;
if (!$note) {
    http_response_code(404);
    echo 'Credit note not found';
    exit();
}
$isVoid = ($note['status'] ?? '') === 'void';
$issued = finance_print_fmt_date((string) ($note['credit_date'] ?? ''));
$fyLabel = trim((string) ($note['fy_label'] ?? ''));
$amount = (float) ($note['amount'] ?? 0);
$outstanding = (float) ($note['amount_outstanding'] ?? 0);
$purpose = trim((string) ($note['purpose'] ?? ''));
$notesText = trim((string) ($note['notes'] ?? ''));
$creditorName = trim((string) ($note['creditor_name'] ?? ''));
$creditorNic = trim((string) ($note['creditor_nic'] ?? ''));
$creditorAddress = trim((string) ($note['creditor_address'] ?? ''));
$creditorPhone = trim((string) ($note['creditor_phone'] ?? ''));
$creditorEmail = trim((string) ($note['creditor_email'] ?? ''));
$creditorBank = trim((string) ($note['creditor_bank_details'] ?? ''));

finance_print_start([
    'title' => (string) ($note['credit_no'] ?? 'Credit note'),
    'doc_title' => 'Staff credit note',
    'doc_code' => trim((string) (($note['credit_no'] ?? '') . ($fyLabel !== '' ? ' · FY ' . $fyLabel : ''))),
    'issued' => $issued,
    'void' => $isVoid,
    'close_href' => 'CreditNoteView.php?id=' . (int) $id,
]);
?>
    <section class="fp-section">
        <table class="fp-kv">
            <tr><th>Date</th><td><?php echo h($issued); ?></td></tr>
            <tr><th>Amount</th><td class="finance-amount"><?php echo h(finance_lkr($amount)); ?></td></tr>
            <tr><th>In words</th><td><?php echo h(finance_amount_in_words($amount)); ?></td></tr>
            <tr><th>Outstanding</th><td class="finance-amount"><?php echo h(finance_lkr($outstanding)); ?></td></tr>
            <tr><th>Purpose</th><td><?php echo h($purpose !== '' ? $purpose : '—'); ?></td></tr>
            <tr><th>Status</th><td><?php echo h(strtoupper((string) ($note['status'] ?? ''))); ?></td></tr>
            <?php if ($notesText !== ''): ?>
                <tr><th>Notes</th><td><?php echo h($notesText); ?></td></tr>
            <?php endif; ?>
        </table>
        <p class="fp-note">This note records personal cash advanced into district cash on hand. The district owes the credit payer until settled by payment voucher (from cash on hand, or from bank if selected).</p>
    </section>

    <section class="fp-section">
        <h2 class="fp-section-title">Credit payer</h2>
        <table class="fp-kv">
            <tr><th>Name</th><td><?php echo h($creditorName !== '' ? $creditorName : '—'); ?></td></tr>
            <tr><th>NIC</th><td><?php echo h($creditorNic !== '' ? $creditorNic : '—'); ?></td></tr>
            <tr><th>Address</th><td><?php echo h($creditorAddress !== '' ? $creditorAddress : '—'); ?></td></tr>
            <tr><th>Contact</th><td><?php echo h($creditorPhone !== '' ? $creditorPhone : '—'); ?></td></tr>
            <?php if ($creditorEmail !== ''): ?>
                <tr><th>Email</th><td><?php echo h($creditorEmail); ?></td></tr>
            <?php endif; ?>
            <?php if ($creditorBank !== ''): ?>
                <tr><th>Bank details</th><td><?php echo h($creditorBank); ?></td></tr>
            <?php endif; ?>
        </table>
    </section>

    <?php
    $wdb = (isset($conn_wdb) && $conn_wdb instanceof mysqli) ? $conn_wdb : null;
    $recorder = finance_staff_display($wdb, (string) ($note['recorded_by'] ?? ''), 'Finance officer');
    finance_print_signatures([
        [
            'label' => 'Recorded by finance officer',
            'name' => $recorder['name'],
            'detail' => trim($recorder['title'] . ($recorder['title'] !== '' ? ' · ' : '') . $issued),
        ],
        [
            'label' => 'Acknowledged by credit payer',
            'name' => $creditorName,
            'detail' => 'NIC ' . ($creditorNic !== '' ? $creditorNic : '—') . ' · Date ______________',
            'wide' => true,
        ],
    ]);

    finance_print_end('Staff credit note · Retain with district finance records');
    $conn->close();
    if (isset($conn_wdb) && $conn_wdb instanceof mysqli) {
        $conn_wdb->close();
    }
