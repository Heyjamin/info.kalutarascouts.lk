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
$isVoid = ($inv['status'] ?? '') === 'void';
$issued = finance_print_fmt_date((string) ($inv['invoice_date'] ?? ''));

$fyLabel = trim((string) ($inv['fy_label'] ?? ''));
finance_print_start([
    'title' => (string) $inv['invoice_no'],
    'doc_title' => 'Official receipt / invoice',
    'doc_code' => trim((string) $inv['invoice_no'] . ($fyLabel !== '' ? ' · FY ' . $fyLabel : '')),
    'issued' => $issued,
    'void' => $isVoid,
    'close_href' => 'InvoiceView.php?id=' . (int) $id,
]);
?>
    <section class="fp-section">
        <div class="fp-party">
            <strong>Received from</strong>
            <span><?php echo h($inv['payer_name'] ?: '—'); ?></span>
            <?php if (!empty($inv['payer_reg_no'])): ?><small>Reg. No. <?php echo h($inv['payer_reg_no']); ?></small><?php endif; ?>
            <?php if (!empty($inv['payer_group'])): ?><small>Scout group: <?php echo h($inv['payer_group']); ?></small><?php endif; ?>
        </div>
    </section>

    <section class="fp-section">
        <h2 class="fp-section-title">Particulars</h2>
        <table class="fp-table">
            <thead>
                <tr>
                    <th>Description</th>
                    <th>Type</th>
                    <th class="num">Amount (Rs.)</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($lines as $ln): ?>
                <tr>
                    <td><?php echo h($ln['description']); ?></td>
                    <td><?php echo h($ln['line_type']); ?></td>
                    <td class="num"><?php echo h(finance_money($ln['line_total'])); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="2">Total</th>
                    <th class="num"><?php echo h(finance_money($inv['total'])); ?></th>
                </tr>
            </tfoot>
        </table>
        <p class="fp-words"><strong>Amount in words:</strong> <?php echo h(finance_amount_in_words((float) $inv['total'])); ?></p>
        <?php
        finance_print_bank_strip($conn, 'Census collections are held for remittance to National Headquarters.');
        ?>
    </section>

    <?php
    finance_print_signatures([
        [
            'label' => 'Issued by',
            'name' => (string) ($inv['issued_by'] ?? ''),
            'detail' => $issued,
        ],
        [
            'label' => 'Authorized Census Officer',
            'name' => (string) ($inv['officer_name_snapshot'] ?? ''),
            'detail' => (string) ($inv['officer_title_snapshot'] ?? ''),
        ],
    ]);

    finance_print_end('Official receipt · Retain with district finance records');
    $conn->close();
    if (isset($conn_wdb) && $conn_wdb instanceof mysqli) {
        $conn_wdb->close();
    }
