<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
$id = request_int('id', 0, 'GET');
$inv = $id ? finance_invoice_get($conn, $id) : null;
if (!$inv) {
    http_response_code(404);
    echo 'Invoice not found';
    exit();
}
$lines = finance_invoice_lines($conn, $id);
$isVoid = ($inv['status'] ?? '') === 'void';
$issued = finance_print_fmt_date((string) ($inv['invoice_date'] ?? ''));
$payerType = (string) ($inv['payer_type'] ?? 'other');
$hasCensusLine = false;
foreach ($lines as $ln) {
    if (in_array((string) ($ln['line_type'] ?? ''), ['census_scout', 'census_leader', 'census_recruit'], true)) {
        $hasCensusLine = true;
        break;
    }
}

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
        <h2 class="fp-section-title">Received from</h2>
        <div class="fp-party">
            <strong><?php echo h(finance_payer_type_label($payerType)); ?></strong>
            <span><?php echo h($inv['payer_name'] ?: '—'); ?></span>
            <?php if (!empty($inv['payer_reg_no'])): ?><small>Reg. No. <?php echo h($inv['payer_reg_no']); ?></small><?php endif; ?>
            <?php if (!empty($inv['payer_group'])): ?><small>Scout group: <?php echo h($inv['payer_group']); ?></small><?php endif; ?>
            <?php if (!empty($inv['payer_section'])): ?><small>Section: <?php echo h($inv['payer_section']); ?></small><?php endif; ?>
            <?php if (!empty($inv['payer_address'])): ?><small>Address: <?php echo h($inv['payer_address']); ?></small><?php endif; ?>
            <?php if (!empty($inv['payer_phone'])): ?><small>Contact: <?php echo h($inv['payer_phone']); ?></small><?php endif; ?>
            <?php if (!empty($inv['payer_email'])): ?><small>Email: <?php echo h($inv['payer_email']); ?></small><?php endif; ?>
        </div>
    </section>

    <section class="fp-section">
        <h2 class="fp-section-title">Particulars</h2>
        <table class="fp-table">
            <thead>
                <tr>
                    <th>Description</th>
                    <th>Type</th>
                    <th class="num">Amount (LKR)</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($lines as $ln): ?>
                <tr>
                    <td><?php echo h($ln['description']); ?></td>
                    <td><?php echo h(finance_line_type_label((string) $ln['line_type'])); ?></td>
                    <td class="num finance-amount"><?php echo h(finance_lkr($ln['line_total'])); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="2">Total</th>
                    <th class="num finance-amount"><?php echo h(finance_lkr($inv['total'])); ?></th>
                </tr>
            </tfoot>
        </table>
        <p class="fp-words"><strong>Amount in words:</strong> <?php echo h(finance_amount_in_words((float) $inv['total'])); ?></p>
        <?php
        if ($hasCensusLine) {
            finance_print_bank_strip($conn, 'Census collections are held for remittance to National Headquarters.');
        } else {
            finance_print_bank_strip($conn);
        }
        ?>
        <?php if (!empty($inv['notes'])): ?>
            <p class="fp-note">Notes: <?php echo h($inv['notes']); ?></p>
        <?php endif; ?>
    </section>

    <?php
    $wdb = (isset($conn_wdb) && $conn_wdb instanceof mysqli) ? $conn_wdb : null;
    $issuer = finance_staff_display($wdb, (string) ($inv['issued_by'] ?? ''), 'Finance officer');
    $censusOfficerName = trim((string) ($inv['officer_name_snapshot'] ?? ''));
    $censusOfficerTitle = trim((string) ($inv['officer_title_snapshot'] ?? 'Authorized Census Officer'));
    finance_print_signatures([
        [
            'label' => 'Issued by',
            'name' => $issuer['name'],
            'detail' => trim($issuer['title'] . ($issuer['title'] !== '' ? ' · ' : '') . $issued),
        ],
        [
            'label' => 'Authorized Census Officer',
            'name' => $censusOfficerName !== '' ? $censusOfficerName : '—',
            'detail' => $censusOfficerTitle,
        ],
    ]);

    finance_print_end('Official receipt · Retain with district finance records');
    $conn->close();
    if (isset($conn_wdb) && $conn_wdb instanceof mysqli) {
        $conn_wdb->close();
    }
