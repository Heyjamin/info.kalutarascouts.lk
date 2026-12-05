<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
$id = request_int('id', 0, 'GET');
$n = $id ? finance_credit_note_get($conn, $id) : null;
if (!$n) {
    http_response_code(404);
    echo 'Credit note not found';
    exit();
}
$isVoid = ($n['status'] ?? '') === 'void';
$issued = finance_print_fmt_date((string) ($n['credit_date'] ?? ''));
$fyLabel = trim((string) ($n['fy_label'] ?? ''));

finance_print_start([
    'title' => (string) $n['credit_no'],
    'doc_title' => 'Staff credit note',
    'doc_code' => trim((string) $n['credit_no'] . ($fyLabel !== '' ? ' · FY ' . $fyLabel : '')),
    'issued' => $issued,
    'void' => $isVoid,
    'close_href' => 'CreditNoteView.php?id=' . (int) $id,
]);
?>
    <section class="fp-section">
        <table class="fp-kv">
            <tr><th>Date</th><td><?php echo h($issued); ?></td></tr>
            <tr><th>Amount</th><td class="finance-amount"><?php echo h(finance_lkr($n['amount'])); ?></td></tr>
            <tr><th>In words</th><td><?php echo h(finance_amount_in_words((float) $n['amount'])); ?></td></tr>
            <tr><th>Outstanding</th><td class="finance-amount"><?php echo h(finance_lkr($n['amount_outstanding'])); ?></td></tr>
            <tr><th>Purpose</th><td><?php echo h($n['purpose'] ?? '—'); ?></td></tr>
            <tr><th>Status</th><td><?php echo h(strtoupper((string) ($n['status'] ?? ''))); ?></td></tr>
            <?php if (!empty($n['notes'])): ?>
                <tr><th>Notes</th><td><?php echo h($n['notes']); ?></td></tr>
            <?php endif; ?>
        </table>
        <p class="fp-note">This note records personal cash advanced into district cash on hand. The district owes the creditor until settled by payment voucher.</p>
    </section>

    <section class="fp-section">
        <h2 class="fp-section-title">Creditor</h2>
        <table class="fp-kv">
            <tr><th>Name</th><td><?php echo h($n['creditor_name'] ?? '—'); ?></td></tr>
            <tr><th>NIC</th><td><?php echo h($n['creditor_nic'] ?: '—'); ?></td></tr>
            <tr><th>Address</th><td><?php echo h($n['creditor_address'] ?: '—'); ?></td></tr>
            <tr><th>Contact</th><td><?php echo h($n['creditor_phone'] ?: '—'); ?></td></tr>
            <?php if (!empty($n['creditor_email'])): ?>
                <tr><th>Email</th><td><?php echo h($n['creditor_email']); ?></td></tr>
            <?php endif; ?>
            <?php if (!empty($n['creditor_bank_details'])): ?>
                <tr><th>Bank details</th><td><?php echo h($n['creditor_bank_details']); ?></td></tr>
            <?php endif; ?>
        </table>
    </section>

    <?php
    $wdb = (isset($conn_wdb) && $conn_wdb instanceof mysqli) ? $conn_wdb : null;
    $recorder = finance_staff_display($wdb, (string) ($n['recorded_by'] ?? ''), 'Finance officer');
    finance_print_signatures([
        [
            'label' => 'Recorded by finance officer',
            'name' => $recorder['name'],
            'detail' => trim($recorder['title'] . ($recorder['title'] !== '' ? ' · ' : '') . $issued),
        ],
        [
            'label' => 'Acknowledged by creditor',
            'name' => (string) ($n['creditor_name'] ?? ''),
            'detail' => 'NIC ' . (string) ($n['creditor_nic'] ?? '—') . ' · Date ______________',
            'wide' => true,
        ],
    ]);

    finance_print_end('Staff credit note · Retain with district finance records');
    $conn->close();
    if (isset($conn_wdb) && $conn_wdb instanceof mysqli) {
        $conn_wdb->close();
    }
