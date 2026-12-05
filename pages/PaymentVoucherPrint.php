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
            <tr><th>Payee</th><td><?php echo h($v['payee_name'] ?? '—'); ?></td></tr>
            <?php if (!empty($v['payee_details'])): ?>
                <tr><th>Payee details</th><td><?php echo h($v['payee_details']); ?></td></tr>
            <?php endif; ?>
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

    <?php
    finance_print_signatures([
        [
            'label' => 'Prepared / issued',
            'name' => (string) ($v['issued_by'] ?? ''),
            'detail' => $issued,
        ],
        [
            'label' => 'Authorized',
            'name' => (string) ($v['authorized_by_name'] ?? ''),
            'detail' => finance_print_fmt_date((string) ($v['authorized_at'] ?? ''), true),
        ],
        [
            'label' => 'Approved — District Commissioner',
            'name' => (string) ($v['approved_by_name'] ?? ''),
            'detail' => finance_print_fmt_date((string) ($v['approved_at'] ?? ''), true),
        ],
        [
            'label' => 'Census Officer',
            'name' => (string) ($v['officer_name'] ?? ''),
            'detail' => (string) ($v['officer_title'] ?? ''),
        ],
    ]);

    finance_print_end('Payment voucher · Keep with bank and audit files');
    $conn->close();
    if (isset($conn_wdb) && $conn_wdb instanceof mysqli) {
        $conn_wdb->close();
    }
