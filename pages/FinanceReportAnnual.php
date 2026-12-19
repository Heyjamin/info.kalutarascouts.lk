<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);

$fy = request_string('fy', 20) ?: finance_fy_label_for_date($conn, date('Y-m-d'));
$export = request_enum('export', ['', 'csv'], '', 'GET');
$print = isset($_GET['print']);
$report = finance_report_summary($conn, $fy);
$dates = finance_fy_dates($conn, $fy);

$vouchers = [];
$vs = $conn->prepare("SELECT voucher_no, voucher_date, payee_name, amount, purpose_type, status FROM finance_payment_voucher WHERE fy_label=? ORDER BY id");
if ($vs) {
    $vs->bind_param('s', $fy);
    $vs->execute();
    $res = $vs->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $vouchers[] = $row;
    }
    $vs->close();
}

if ($export === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="finance-fy-' . preg_replace('/\W+/', '', $fy) . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['section', 'key', 'value']);
    fputcsv($out, ['period', 'start', $report['start']]);
    fputcsv($out, ['period', 'end', $report['end']]);
    foreach ($report['income'] as $k => $v) {
        fputcsv($out, ['income', $k, $v]);
    }
    fputcsv($out, ['bank', 'deposits', $report['deposits']]);
    fputcsv($out, ['bank', 'withdrawals', $report['withdrawals']]);
    fputcsv($out, ['bank', 'charges', $report['bank_charges'] ?? 0]);
    fputcsv($out, ['bank', 'interest', $report['bank_interest'] ?? 0]);
    foreach (finance_bank_accounts($conn, 'district', false) as $b) {
        $mov = finance_bank_movement($conn, $b, (string) $report['start'], (string) $report['end']);
        fputcsv($out, ['account', $mov['label'], $mov['closing']]);
            fputcsv($out, ['account_move', $mov['label'] . ' opening', $mov['opening']]);
        fputcsv($out, ['account_move', $mov['label'] . ' deposits', $mov['deposits']]);
        fputcsv($out, ['account_move', $mov['label'] . ' transfers in', $mov['transfers_in']]);
        fputcsv($out, ['account_move', $mov['label'] . ' transfers out', $mov['transfers_out']]);
        fputcsv($out, ['account_move', $mov['label'] . ' vouchers', $mov['vouchers']]);
        fputcsv($out, ['account_move', $mov['label'] . ' nhq', $mov['nhq']]);
        fputcsv($out, ['account_move', $mov['label'] . ' interest', $mov['interest']]);
        fputcsv($out, ['account_move', $mov['label'] . ' charges', $mov['charges']]);
        fputcsv($out, ['account_move', $mov['label'] . ' closing', $mov['closing']]);
    }
    fputcsv($out, ['shop', 'cash', finance_coa_signed_balance($conn, '1050', (string) $report['end'], false)]);
    fputcsv($out, ['shop', 'bank', finance_coa_signed_balance($conn, '1150', (string) $report['end'], false)]);
    fputcsv($out, ['shop', 'inventory', finance_coa_signed_balance($conn, '1250', (string) $report['end'], false)]);
    fputcsv($out, ['bank', 'nhq', $report['nhq']]);
    foreach ($vouchers as $v) {
        fputcsv($out, ['voucher', $v['voucher_no'], $v['amount']]);
    }
    fclose($out);
    exit();
}

if ($print) {
    $periodLabel = finance_print_fmt_date((string) $dates['start']) . ' – ' . finance_print_fmt_date((string) $dates['end']);
    finance_print_start([
        'title' => 'Annual finance FY ' . $fy,
        'doc_title' => 'Annual finance report',
        'doc_code' => 'FY ' . $fy . ' · ' . $periodLabel,
        'issued' => date('d M Y'),
        'close_href' => 'FinanceReportAnnual.php?fy=' . rawurlencode($fy),
    ]);
    ?>
    <section class="fp-section">
        <div class="fp-grid-2">
            <div class="fp-card">
                <h3>Receipts by type</h3>
                <table class="fp-table">
                    <thead><tr><th>Type</th><th class="num">Amount (LKR)</th></tr></thead>
                    <tbody>
                    <?php if ($report['income']): ?>
                        <?php foreach ($report['income'] as $k => $v): ?>
                            <tr><td><?php echo h($k); ?></td><td class="num finance-amount"><?php echo h(finance_lkr($v)); ?></td></tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="2">No receipts recorded in this FY.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="fp-card">
                <h3>Balances now</h3>
                <table class="fp-table">
                    <tbody>
                        <tr><td>Cash on hand</td><td class="num finance-amount"><?php echo h(finance_lkr($report['balances']['cash_on_hand'])); ?></td></tr>
                        <tr><td>Bank</td><td class="num finance-amount"><?php echo h(finance_lkr($report['balances']['bank'])); ?></td></tr>
                        <tr><td>Due to NHQ</td><td class="num finance-amount"><?php echo h(finance_lkr($report['balances']['due_to_nhq'])); ?></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <section class="fp-section">
        <h2 class="fp-section-title">Bank account movements</h2>
        <table class="fp-table">
            <thead><tr><th>Account</th><th class="num">Opening</th><th class="num">Cash in / placed</th><th class="num">Transfers in</th><th class="num">Transfers out / matured</th><th class="num">Payments</th><th class="num">NHQ</th><th class="num">Charges</th><th class="num">Interest</th><th class="num">Closing</th></tr></thead>
            <tbody>
            <?php foreach (finance_bank_accounts($conn, 'district', false) as $b):
                $mov = finance_bank_movement($conn, $b, (string) $dates['start'], (string) $dates['end']);
                $isFd = ($mov['kind'] ?? '') === 'fixed_deposit'; ?>
                <tr>
                    <td><?php echo h($mov['label'] . ' · ' . $mov['kind_label']); ?></td>
                    <td class="num finance-amount"><?php echo h(finance_lkr($mov['opening'])); ?></td>
                    <td class="num finance-amount"><?php echo h(finance_lkr($isFd ? $mov['transfers_in'] : $mov['deposits'])); ?></td>
                    <td class="num finance-amount"><?php echo h(finance_lkr($isFd ? 0 : $mov['transfers_in'])); ?></td>
                    <td class="num finance-amount"><?php echo h(finance_lkr($mov['transfers_out'])); ?></td>
                    <td class="num finance-amount"><?php echo h(finance_lkr($mov['vouchers'] + $mov['draws'])); ?></td>
                    <td class="num finance-amount"><?php echo h(finance_lkr($mov['nhq'])); ?></td>
                    <td class="num finance-amount"><?php echo h(finance_lkr($mov['charges'])); ?></td>
                    <td class="num finance-amount"><?php echo h(finance_lkr($mov['interest'])); ?></td>
                    <td class="num finance-amount"><?php echo h(finance_lkr($mov['closing'])); ?></td>
                </tr>
            <?php endforeach; ?>
            <tr><td>Shop cash</td><td class="num" colspan="8"></td><td class="num finance-amount"><?php echo h(finance_lkr(finance_coa_signed_balance($conn, '1050', (string) $dates['end'], false))); ?></td></tr>
            <tr><td>Shop bank</td><td class="num" colspan="8"></td><td class="num finance-amount"><?php echo h(finance_lkr(finance_coa_signed_balance($conn, '1150', (string) $dates['end'], false))); ?></td></tr>
            <tr><td>Shop inventory</td><td class="num" colspan="8"></td><td class="num finance-amount"><?php echo h(finance_lkr(finance_coa_signed_balance($conn, '1250', (string) $dates['end'], false))); ?></td></tr>
            </tbody>
        </table>
    </section>

    <section class="fp-section">
        <h2 class="fp-section-title">Payment voucher register</h2>
        <table class="fp-table">
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Date</th>
                    <th>Payee</th>
                    <th>Type</th>
                    <th class="num">Amount (LKR)</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($vouchers): ?>
                <?php foreach ($vouchers as $v): ?>
                    <tr>
                        <td><?php echo h($v['voucher_no']); ?></td>
                        <td><?php echo h(finance_print_fmt_date((string) $v['voucher_date'])); ?></td>
                        <td><?php echo h($v['payee_name']); ?></td>
                        <td><?php echo h($v['purpose_type']); ?></td>
                        <td class="num finance-amount"><?php echo h(finance_lkr($v['amount'])); ?></td>
                        <td><?php echo h($v['status']); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="6">No payment vouchers in this financial year.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
        <?php finance_print_bank_strip($conn); ?>
    </section>
    <?php
    finance_print_end('Annual finance report · Generated for district audit and board review');
    $conn->close();
    if (isset($conn_wdb) && $conn_wdb instanceof mysqli) {
        $conn_wdb->close();
    }
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Annual finance FY <?php echo h($fy); ?></title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('file-bar-chart', 'ks-icon', 20); ?> Annual finance report</h2>
            <p class="lede">FY <?php echo h($fy); ?> (<?php echo h($dates['start']); ?> to <?php echo h($dates['end']); ?>)</p>
        </div>
        <div class="ks-page-actions">
            <a class="btn btn-secondary" href="?fy=<?php echo urlencode($fy); ?>&export=csv"><?php echo ks_icon('file-spreadsheet', 'ks-icon', 16); ?> CSV</a>
            <a class="btn btn-secondary" href="?fy=<?php echo urlencode($fy); ?>&print=1" target="_blank"><?php echo ks_icon('printer', 'ks-icon', 16); ?> Print / PDF</a>
        </div>
    </div>

    <form method="get" class="ks-sheet ks-filterbar fin-filter-bar mb-3">
        <div class="ks-filter-field">
            <label class="form-label" for="annual_fy">Financial year</label>
            <input class="form-control" id="annual_fy" name="fy" value="<?php echo h($fy); ?>" maxlength="20">
        </div>
        <div class="ks-filter-actions">
            <button class="btn btn-primary" type="submit"><?php echo ks_icon('funnel', 'ks-icon', 16); ?> Open FY</button>
        </div>
    </form>

    <div class="ks-sheet mb-3">
        <h3>Receipts by type</h3>
        <table class="table table-sm">
            <?php foreach ($report['income'] as $k => $v): ?>
                <tr><td><?php echo h($k); ?></td><td class="finance-amount"><?php echo h(finance_lkr($v)); ?></td></tr>
            <?php endforeach; ?>
        </table>
        <h3>Account movements and closing balances</h3>
        <table class="table table-sm">
            <tr><td>Cash on hand</td><td class="finance-amount"><?php echo h(finance_lkr($report['balances']['cash_on_hand'])); ?></td></tr>
            <?php foreach (finance_bank_accounts($conn, 'district', false) as $b):
                $mov = finance_bank_movement($conn, $b, (string) $dates['start'], (string) $dates['end']); ?>
                <tr><td><?php echo h($mov['kind_label'] . ' — ' . $mov['label']); ?> (in <?php echo h(finance_lkr($mov['deposits'] + $mov['transfers_in'] + $mov['interest'])); ?>, out <?php echo h(finance_lkr($mov['draws'] + $mov['vouchers'] + $mov['nhq'] + $mov['transfers_out'] + $mov['charges'])); ?>)</td><td class="finance-amount"><?php echo h(finance_lkr($mov['closing'])); ?></td></tr>
            <?php endforeach; ?>
            <tr><td>Shop cash</td><td class="finance-amount"><?php echo h(finance_lkr(finance_coa_signed_balance($conn, '1050', (string) $dates['end'], false))); ?></td></tr>
            <tr><td>Shop bank</td><td class="finance-amount"><?php echo h(finance_lkr(finance_coa_signed_balance($conn, '1150', (string) $dates['end'], false))); ?></td></tr>
            <tr><td>Shop inventory</td><td class="finance-amount"><?php echo h(finance_lkr(finance_coa_signed_balance($conn, '1250', (string) $dates['end'], false))); ?></td></tr>
            <tr><td>Due to NHQ</td><td class="finance-amount"><?php echo h(finance_lkr($report['balances']['due_to_nhq'])); ?></td></tr>
        </table>
        <h3>Payment voucher register</h3>
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-export-title="Payment vouchers" data-page-length="25" data-order-col="1" data-order-dir="desc">
            <thead><tr><th>No.</th><th>Date</th><th>Payee</th><th>Type</th><th class="finance-amount">Amount (LKR)</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($vouchers as $v): ?>
                <tr>
                    <td><?php echo h($v['voucher_no']); ?></td>
                    <td data-order="<?php echo h($v['voucher_date']); ?>"><?php echo h($v['voucher_date']); ?></td>
                    <td><?php echo h($v['payee_name']); ?></td>
                    <td><?php echo h($v['purpose_type']); ?></td>
                    <td class="finance-amount" data-order="<?php echo h((string) $v['amount']); ?>"><?php echo h(finance_lkr($v['amount'])); ?></td>
                    <td><?php echo h($v['status']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
