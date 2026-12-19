<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);

$fy = request_string('fy', 20) ?: finance_fy_label_for_date($conn, date('Y-m-d'));
$fyDates = finance_fy_dates($conn, $fy);
$from = request_date('from', 'GET') ?: $fyDates['start'];
$to = request_date('to', 'GET') ?: $fyDates['end'];
if ($to < $from) {
    $to = $from;
}
$export = request_enum('export', ['', 'csv'], '');
$print = isset($_GET['print']);

$cb = finance_cash_book($conn, $from, $to);
$entries = $cb['entries'];
$tot = $cb['totals'];

$fmtOpt = static function (float $v): string {
    return abs($v) < 0.005 ? '' : number_format($v, 2);
};
$fmtBal = static function (float $v): string {
    return $v < 0 ? '(' . number_format(abs($v), 2) . ')' : number_format($v, 2);
};

if ($export === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="cash-book-' . $from . '-to-' . $to . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['KALUTARA DISTRICT SCOUT ASSOCIATION — TWO-COLUMN CASH BOOK (CASH & BANK)']);
    fputcsv($out, ['Period', $from . ' to ' . $to, 'Currency', 'LKR']);
    fputcsv($out, []);
    fputcsv($out, [
        'Date', 'Ref No.', 'Entry No.', 'Particulars', 'Category', 'Folio (C)',
        'Cash Dr (In)', 'Cash Cr (Out)', 'Cash Balance',
        'Bank Dr (In)', 'Bank Cr (Out)', 'Bank Balance', 'Recorded By',
    ]);
    fputcsv($out, [
        $from, '', '', 'Balance Brought Forward (B/F)', 'Opening Balance', '',
        '', '', number_format($cb['opening_cash'], 2, '.', ''),
        '', '', number_format($cb['opening_bank'], 2, '.', ''), '',
    ]);
    foreach ($entries as $e) {
        fputcsv($out, [
            $e['entry_date'],
            $e['doc_ref'],
            $e['entry_no'],
            $e['description'],
            $e['type_label'],
            $e['contra'],
            $e['cash_dr'] > 0 ? number_format($e['cash_dr'], 2, '.', '') : '',
            $e['cash_cr'] > 0 ? number_format($e['cash_cr'], 2, '.', '') : '',
            number_format($e['cash_bal'], 2, '.', ''),
            $e['bank_dr'] > 0 ? number_format($e['bank_dr'], 2, '.', '') : '',
            $e['bank_cr'] > 0 ? number_format($e['bank_cr'], 2, '.', '') : '',
            number_format($e['bank_bal'], 2, '.', ''),
            $e['recorded_by'],
        ]);
    }
    fputcsv($out, [
        $to, '', '', 'Period Totals', '', '',
        number_format($tot['cash_dr'], 2, '.', ''),
        number_format($tot['cash_cr'], 2, '.', ''),
        '',
        number_format($tot['bank_dr'], 2, '.', ''),
        number_format($tot['bank_cr'], 2, '.', ''),
        '', '',
    ]);
    fputcsv($out, [
        $to, '', '', 'Balance Carried Forward (C/F)', 'Closing Balance', '',
        '', '', number_format($cb['closing_cash'], 2, '.', ''),
        '', '', number_format($cb['closing_bank'], 2, '.', ''), '',
    ]);
    fclose($out);
    exit();
}

$qs = 'fy=' . rawurlencode($fy) . '&from=' . rawurlencode($from) . '&to=' . rawurlencode($to);

if ($print) {
    $periodLabel = finance_print_fmt_date($from) . ' – ' . finance_print_fmt_date($to);
    finance_print_start([
        'title' => 'Cash Book ' . $from . ' to ' . $to,
        'doc_title' => 'Two-Column Cash Book (Cash & Bank)',
        'doc_code' => $periodLabel,
        'issued' => date('d M Y'),
        'close_href' => 'FinanceReportCashBook.php?' . $qs,
    ]);
    ?>
    <section class="fp-section">
        <p style="margin:0 0 0.55rem;font-size:11px;color:#475569;">
            All amounts in Sri Lankan Rupees (LKR) · <strong>C</strong> = contra between cash and the primary bank · <strong>T</strong> = transfer to another bank account or fixed deposit
            <?php $cbPrintBank = finance_bank_primary($conn); if ($cbPrintBank): ?> · <?php echo h(finance_bank_label($cbPrintBank)); ?><?php endif; ?>
        </p>
        <table class="fp-table" style="font-size:11px;">
            <thead>
            <tr>
                <th>Date</th>
                <th>Ref No.</th>
                <th>Particulars</th>
                <th style="text-align:center;">F</th>
                <th class="num">Cash Dr</th>
                <th class="num">Cash Cr</th>
                <th class="num">Cash Bal</th>
                <th class="num">Bank Dr</th>
                <th class="num">Bank Cr</th>
                <th class="num">Bank Bal</th>
            </tr>
            </thead>
            <tbody>
            <tr style="font-weight:700;background:#f8fafc;">
                <td><?php echo h(finance_print_fmt_date($from)); ?></td>
                <td>B/F</td>
                <td>Balance Brought Forward</td>
                <td></td>
                <td class="num"></td>
                <td class="num"></td>
                <td class="num finance-amount"><?php echo h($fmtBal($cb['opening_cash'])); ?></td>
                <td class="num"></td>
                <td class="num"></td>
                <td class="num finance-amount"><?php echo h($fmtBal($cb['opening_bank'])); ?></td>
            </tr>
            <?php if (!$entries): ?>
                <tr><td colspan="10">No cash or bank transactions in this period.</td></tr>
            <?php else: ?>
                <?php foreach ($entries as $e): ?>
                    <tr>
                        <td style="white-space:nowrap;"><?php echo h(finance_print_fmt_date($e['entry_date'])); ?></td>
                        <td style="white-space:nowrap;"><?php echo h($e['doc_ref']); ?></td>
                        <td><?php echo h($e['description'] !== '' ? $e['description'] : $e['type_label']); ?></td>
                        <td style="text-align:center;font-weight:700;"><?php echo h($e['contra']); ?></td>
                        <td class="num finance-amount"><?php echo h($fmtOpt($e['cash_dr'])); ?></td>
                        <td class="num finance-amount"><?php echo h($fmtOpt($e['cash_cr'])); ?></td>
                        <td class="num finance-amount"><?php echo h($fmtBal($e['cash_bal'])); ?></td>
                        <td class="num finance-amount"><?php echo h($fmtOpt($e['bank_dr'])); ?></td>
                        <td class="num finance-amount"><?php echo h($fmtOpt($e['bank_cr'])); ?></td>
                        <td class="num finance-amount"><?php echo h($fmtBal($e['bank_bal'])); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            <tr style="font-weight:700;border-top:2px solid #0f172a;">
                <td colspan="4">Period Totals</td>
                <td class="num finance-amount"><?php echo h($fmtBal($tot['cash_dr'])); ?></td>
                <td class="num finance-amount"><?php echo h($fmtBal($tot['cash_cr'])); ?></td>
                <td></td>
                <td class="num finance-amount"><?php echo h($fmtBal($tot['bank_dr'])); ?></td>
                <td class="num finance-amount"><?php echo h($fmtBal($tot['bank_cr'])); ?></td>
                <td></td>
            </tr>
            <tr style="font-weight:700;background:#f1f5f9;border-bottom:3px double #0f172a;">
                <td><?php echo h(finance_print_fmt_date($to)); ?></td>
                <td>C/F</td>
                <td colspan="2">Balance Carried Forward (Combined: LKR <?php echo h($fmtBal($cb['closing_cash'] + $cb['closing_bank'])); ?>)</td>
                <td colspan="2"></td>
                <td class="num finance-amount"><?php echo h($fmtBal($cb['closing_cash'])); ?></td>
                <td colspan="2"></td>
                <td class="num finance-amount"><?php echo h($fmtBal($cb['closing_bank'])); ?></td>
            </tr>
            </tbody>
        </table>
    </section>

    <section class="fp-section" style="margin-top:1.25rem;">
        <div class="fp-sigs">
            <div class="fp-sig"><div class="fp-sig-line"></div><strong>Prepared by</strong><br><small>District Treasurer / Cashier</small></div>
            <div class="fp-sig"><div class="fp-sig-line"></div><strong>Verified by</strong><br><small>Authorised Officer</small></div>
            <div class="fp-sig"><div class="fp-sig-line"></div><strong>Approved by</strong><br><small>District Commissioner</small></div>
        </div>
    </section>
    <?php
    finance_print_end('Kalutara District Scout Association · Two-Column Cash Book');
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
    <title>Cash Book Report</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('book-open', 'ks-icon', 20); ?> Cash Book Report</h2>
            <p class="lede">Two-column Cash &amp; primary bank book (<?php echo h($from); ?> to <?php echo h($to); ?>)<?php $cbBank = finance_bank_primary($conn); if ($cbBank): ?> · <?php echo h(finance_bank_label($cbBank)); ?><?php endif; ?>. <strong>C</strong> marks cash and bank contra. <strong>T</strong> marks a transfer to another bank account or a fixed deposit.</p>
        </div>
        <div class="ks-page-actions">
            <a class="btn btn-secondary" href="FinanceReportCashBook.php?<?php echo h($qs); ?>&amp;export=csv"><?php echo ks_icon('download', 'ks-icon', 16); ?> Export CSV</a>
            <a class="btn btn-primary" target="_blank" rel="noopener" href="FinanceReportCashBook.php?<?php echo h($qs); ?>&amp;print=1"><?php echo ks_icon('printer', 'ks-icon', 16); ?> Print / PDF</a>
        </div>
    </div>

    <form method="get" class="ks-sheet ks-filterbar fin-filter-bar mb-3">
        <div class="ks-filter-field">
            <label class="form-label" for="cb_from">From date</label>
            <input type="date" class="form-control" id="cb_from" name="from" value="<?php echo h($from); ?>" required>
        </div>
        <div class="ks-filter-field">
            <label class="form-label" for="cb_to">To date</label>
            <input type="date" class="form-control" id="cb_to" name="to" value="<?php echo h($to); ?>" required>
        </div>
        <div class="ks-filter-field">
            <label class="form-label" for="cb_fy">FY label</label>
            <input type="text" class="form-control" id="cb_fy" name="fy" value="<?php echo h($fy); ?>">
        </div>
        <div class="ks-filter-actions">
            <button class="btn btn-primary" type="submit"><?php echo ks_icon('funnel', 'ks-icon', 16); ?> Apply period</button>
            <a class="btn btn-secondary" href="FinanceReportCashBook.php?fy=<?php echo rawurlencode($fy); ?>"><?php echo ks_icon('rotate-ccw', 'ks-icon', 16); ?> Reset to FY</a>
        </div>
    </form>

    <div class="fin-kpi-grid mb-3">
        <div class="fin-kpi-card is-cash"><div class="fin-kpi-label">Opening Cash B/F</div><div class="fin-kpi-val finance-amount">LKR <?php echo h($fmtBal($cb['opening_cash'])); ?></div></div>
        <div class="fin-kpi-card is-cash"><div class="fin-kpi-label">Closing Cash C/F</div><div class="fin-kpi-val finance-amount">LKR <?php echo h($fmtBal($cb['closing_cash'])); ?></div></div>
        <div class="fin-kpi-card is-bank"><div class="fin-kpi-label">Opening Bank B/F</div><div class="fin-kpi-val finance-amount">LKR <?php echo h($fmtBal($cb['opening_bank'])); ?></div></div>
        <div class="fin-kpi-card is-bank"><div class="fin-kpi-label">Closing Bank C/F</div><div class="fin-kpi-val finance-amount">LKR <?php echo h($fmtBal($cb['closing_bank'])); ?></div></div>
    </div>

    <div class="ks-sheet p-0 ks-table-card">
        <div class="table-responsive">
            <table class="table table-striped mb-0" style="min-width:70rem;">
                <thead>
                <tr>
                    <th>Date</th>
                    <th>Ref No.</th>
                    <th>Particulars</th>
                    <th class="text-center">Folio</th>
                    <th class="text-end finance-amount">Cash Dr (In)</th>
                    <th class="text-end finance-amount">Cash Cr (Out)</th>
                    <th class="text-end finance-amount">Cash Bal</th>
                    <th class="text-end finance-amount">Bank Dr (In)</th>
                    <th class="text-end finance-amount">Bank Cr (Out)</th>
                    <th class="text-end finance-amount">Bank Bal</th>
                </tr>
                </thead>
                <tbody>
                <tr class="table-light fw-bold">
                    <td><?php echo h($from); ?></td>
                    <td>B/F</td>
                    <td>Balance Brought Forward</td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td class="text-end finance-amount"><?php echo h($fmtBal($cb['opening_cash'])); ?></td>
                    <td></td>
                    <td></td>
                    <td class="text-end finance-amount"><?php echo h($fmtBal($cb['opening_bank'])); ?></td>
                </tr>
                <?php if (!$entries): ?>
                    <tr><td colspan="10">No cash or bank transactions in this period.</td></tr>
                <?php else: ?>
                    <?php foreach ($entries as $e): ?>
                        <tr>
                            <td class="text-nowrap"><?php echo h($e['entry_date']); ?></td>
                            <td class="text-nowrap"><?php echo h($e['doc_ref']); ?></td>
                            <td>
                                <?php echo h($e['description'] !== '' ? $e['description'] : $e['type_label']); ?>
                                <div class="hint mb-0"><?php echo h($e['type_label']); ?><?php echo $e['recorded_by'] !== '' ? ' · ' . h($e['recorded_by']) : ''; ?></div>
                            </td>
                            <td class="text-center"><?php if ($e['contra'] !== ''): ?><span class="fin-contra-pill" title="<?php echo $e['contra'] === 'T' ? 'Transfer between bank accounts' : 'Contra entry'; ?>"><?php echo h($e['contra']); ?></span><?php endif; ?></td>
                            <td class="text-end finance-amount"><?php echo h($fmtOpt($e['cash_dr'])); ?></td>
                            <td class="text-end finance-amount"><?php echo h($fmtOpt($e['cash_cr'])); ?></td>
                            <td class="text-end finance-amount"><?php echo h($fmtBal($e['cash_bal'])); ?></td>
                            <td class="text-end finance-amount"><?php echo h($fmtOpt($e['bank_dr'])); ?></td>
                            <td class="text-end finance-amount"><?php echo h($fmtOpt($e['bank_cr'])); ?></td>
                            <td class="text-end finance-amount"><?php echo h($fmtBal($e['bank_bal'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                <tr class="fin-subtotal-row">
                    <td colspan="4">Period Totals</td>
                    <td class="text-end finance-amount"><?php echo h($fmtBal($tot['cash_dr'])); ?></td>
                    <td class="text-end finance-amount"><?php echo h($fmtBal($tot['cash_cr'])); ?></td>
                    <td></td>
                    <td class="text-end finance-amount"><?php echo h($fmtBal($tot['bank_dr'])); ?></td>
                    <td class="text-end finance-amount"><?php echo h($fmtBal($tot['bank_cr'])); ?></td>
                    <td></td>
                </tr>
                <tr class="fin-total-row">
                    <td><?php echo h($to); ?></td>
                    <td>C/F</td>
                    <td colspan="2">Balance Carried Forward (Combined: LKR <?php echo h($fmtBal($cb['closing_cash'] + $cb['closing_bank'])); ?>)</td>
                    <td colspan="2"></td>
                    <td class="text-end finance-amount"><?php echo h($fmtBal($cb['closing_cash'])); ?></td>
                    <td colspan="2"></td>
                    <td class="text-end finance-amount"><?php echo h($fmtBal($cb['closing_bank'])); ?></td>
                </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php
$conn->close();
if (isset($conn_wdb) && $conn_wdb instanceof mysqli) {
    $conn_wdb->close();
}
