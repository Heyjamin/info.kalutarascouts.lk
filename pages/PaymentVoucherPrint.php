<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
$id = request_int('id', 0, 'GET');
$v = $id ? finance_voucher_get($conn, $id) : null;
if (!$v) {
    http_response_code(404);
    echo 'Voucher not found';
    exit();
}
$isVoid = ($v['status'] ?? '') === 'void';
$issued = finance_print_fmt_date((string) ($v['voucher_date'] ?? ''));

$fyLabel = trim((string) ($v['fy_label'] ?? ''));
finance_print_start([
    'title' => (string) $v['voucher_no'],
    'doc_title' => 'Payment voucher',
    'doc_code' => trim((string) $v['voucher_no'] . ($fyLabel !== '' ? ' · FY ' . $fyLabel : '')),
    'issued' => $issued,
    'void' => $isVoid,
    'close_href' => 'PaymentVoucherView.php?id=' . (int) $id,
]);
?>
    <section class="fp-section">
        <table class="fp-kv">
            <tr><th>Date</th><td><?php echo h($issued); ?></td></tr>
            <tr><th>Amount</th><td class="finance-amount"><?php echo h(finance_lkr($v['amount'])); ?></td></tr>
            <tr><th>In words</th><td><?php echo h($v['amount_words'] ?: finance_amount_in_words((float) $v['amount'])); ?></td></tr>
            <tr><th>Purpose</th><td><?php echo h($v['purpose'] ?? '—'); ?></td></tr>
            <tr>
                <th>Type</th>
                <td>
                    <?php echo h($v['purpose_type'] ?? '—'); ?>
                    <?php if (!empty($v['census_year'])): ?> · census <?php echo (int) $v['census_year']; ?><?php endif; ?>
                </td>
            </tr>
            <tr><th>Withdrawal ref.</th><td>#<?php echo (int) ($v['withdrawal_id'] ?? 0); ?></td></tr>
            <tr><th>Status</th><td><?php echo h(strtoupper((string) ($v['status'] ?? ''))); ?></td></tr>
        </table>
        <?php finance_print_bank_strip($conn); ?>
    </section>

    <section class="fp-section">
        <h2 class="fp-section-title">Payee</h2>
        <table class="fp-kv">
            <tr><th>Name</th><td><?php echo h($v['payee_name'] ?? '—'); ?></td></tr>
            <tr><th>NIC *</th><td><?php echo h($v['payee_nic'] !== null && $v['payee_nic'] !== '' ? $v['payee_nic'] : '—'); ?></td></tr>
            <tr><th>Address</th><td><?php echo h($v['payee_address'] !== null && $v['payee_address'] !== '' ? $v['payee_address'] : '—'); ?></td></tr>
            <tr><th>Contact</th><td><?php echo h($v['payee_phone'] !== null && $v['payee_phone'] !== '' ? $v['payee_phone'] : '—'); ?></td></tr>
            <?php if (!empty($v['payee_email'])): ?>
                <tr><th>Email</th><td><?php echo h($v['payee_email']); ?></td></tr>
            <?php endif; ?>
            <?php if (!empty($v['payee_bank_details'])): ?>
                <tr><th>Bank details</th><td><?php echo h($v['payee_bank_details']); ?></td></tr>
            <?php endif; ?>
            <?php if (!empty($v['payee_details']) && empty($v['payee_nic'])): ?>
                <tr><th>Other details</th><td><?php echo h($v['payee_details']); ?></td></tr>
            <?php endif; ?>
        </table>
        <div class="fp-ack">
            <p>I acknowledge receipt of the amount stated on this voucher.</p>
            <p class="hint">Payee must sign in the “Received by payee” box below. Keep this voucher with bank and audit files.</p>
        </div>
    </section>

    <?php
    $wdb = (isset($conn_wdb) && $conn_wdb instanceof mysqli) ? $conn_wdb : null;
    $issuer = finance_staff_display($wdb, (string) ($v['issued_by'] ?? ''), 'Finance officer');
    $authoriser = finance_staff_display($wdb, (string) ($v['authorized_by_name'] ?? ''), 'Authoriser');
    $approver = finance_staff_display($wdb, (string) ($v['approved_by_name'] ?? ''), 'District Commissioner / Approver');
    // No separate Census Officer signature — census vouchers are already raised via census officer workflow.
    finance_print_signatures([
        [
            'label' => 'Prepared / issued',
            'name' => $issuer['name'],
            'detail' => trim($issuer['title'] . ($issuer['title'] !== '' ? ' · ' : '') . $issued),
        ],
        [
            'label' => 'Authorized',
            'name' => $authoriser['name'],
            'detail' => trim(
                $authoriser['title']
                . ($authoriser['title'] !== '' ? ' · ' : '')
                . finance_print_fmt_date((string) ($v['authorized_at'] ?? ''), true)
            ),
        ],
        [
            'label' => 'Approved — District Commissioner',
            'name' => $approver['name'],
            'detail' => trim(
                $approver['title']
                . ($approver['title'] !== '' ? ' · ' : '')
                . finance_print_fmt_date((string) ($v['approved_at'] ?? ''), true)
            ),
        ],
        [
            'label' => 'Received by payee',
            'name' => (string) ($v['payee_name'] ?? ''),
            'detail' => trim(
                'NIC ' . (string) ($v['payee_nic'] ?? '—')
                . ' · Date ______________'
            ),
            'wide' => true,
        ],
    ]);

    finance_print_end('Payment voucher · Keep with bank and audit files');
    $conn->close();
    if (isset($conn_wdb) && $conn_wdb instanceof mysqli) {
        $conn_wdb->close();
    }
