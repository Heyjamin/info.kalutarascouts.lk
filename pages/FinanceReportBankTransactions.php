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

$rep = finance_bank_transactions_report($conn, $from, $to);
$entries = $rep['entries'];
$byCat = $rep['by_category'];
$bankInfo = finance_bank_account_get($conn);

$fmtOpt = static function (float $v): string {
    return abs($v) < 0.005 ? '' : number_format($v, 2);
};
$fmtBal = static function (float $v): string {
    return $v < 0 ? '(' . number_format(abs($v), 2) . ')' : number_format($v, 2);
};

if ($export === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="bank-transactions-' . $from . '-to-' . $to . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['KALUTARA DISTRICT SCOUT ASSOCIATION — BANK TRANSACTIONS REPORT (BANK LEDGER STATEMENT)']);
    fputcsv($out, ['Period', $from . ' to ' . $to, 'Currency', 'LKR']);
    if ($bankInfo) {
        fputcsv($out, [
            'Bank', (string) ($bankInfo['bank_name'] ?? ''),
            'Branch', (string) ($bankInfo['branch_name'] ?? ''),
            'Account', (string) ($bankInfo['account_number'] ?? ''),
        ]);
    }
    fputcsv($out, []);
    fputcsv($out, ['Date', 'Entry No.', 'Doc Ref', 'Category', 'Particulars', 'Debit / Deposit (In) LKR', 'Credit / Withdrawal (Out) LKR', 'Running Balance LKR', 'Recorded By']);
    fputcsv($out, [$from, '', 'B/F', 'Opening Balance', 'Opening Bank Balance Brought Forward', '', '', number_format($rep['opening_bank'], 2, '.', ''), '']);
    foreach ($entries as $e) {
        fputcsv($out, [
            $e['entry_date'],
            $e['entry_no'],
            $e['doc_ref'],
            $e['category'],
            $e['description'],
            $e['debit_in'] > 0 ? number_format($e['debit_in'], 2, '.', '') : '',
            $e['credit_out'] > 0 ? number_format($e['credit_out'], 2, '.', '') : '',
            number_format($e['balance'], 2, '.', ''),
            $e['recorded_by'],
        ]);
    }
    fputcsv($out, [$to, '', '', 'Period Totals', '', number_format($rep['total_in'], 2, '.', ''), number_format($rep['total_out'], 2, '.', ''), '', '']);
    fputcsv($out, [$to, '', 'C/F', 'Closing Balance', 'Closing Bank Balance Carried Forward', '', '', number_format($rep['closing_bank'], 2, '.', ''), '']);
    fputcsv($out, []);
    fputcsv($out, ['RECONCILIATION SUMMARY', 'Amount (LKR)']);
    fputcsv($out, ['Opening Bank Balance B/F', number_format($rep['opening_bank'], 2, '.', '')]);
    fputcsv($out, ['Add: Total Deposits & Interest (In)', number_format($rep['total_in'], 2, '.', '')]);
    fputcsv($out, ['Less: Total Withdrawals, Remittances & Charges (Out)', number_format($rep['total_out'], 2, '.', '')]);
    fputcsv($out, ['Closing Bank Balance C/F', number_format($rep['closing_bank'], 2, '.', '')]);
    fputcsv($out, ['Less: Custodial Due to NHQ (as at ' . $to . ')', number_format($rep['due_to_nhq_as_at'], 2, '.', '')]);
    fputcsv($out, ['Unrestricted Bank Headroom', number_format($rep['unrestricted_headroom'], 2, '.', '')]);
    fclose($out);
    exit();
}

$qs = 'fy=' . rawurlencode($fy) . '&from=' . rawurlencode($from) . '&to=' . rawurlencode($to);

if ($print) {
    $periodLabel = finance_print_fmt_date($from) . ' – ' . finance_print_fmt_date($to);
    finance_print_start([
        'title' => 'Bank Transactions Report ' . $from . ' to ' . $to,
        'doc_title' => 'Bank Transactions Report (Bank Ledger Statement)',
        'doc_code' => $periodLabel,
        'issued' => date('d M Y'),
        'close_href' => 'FinanceReportBankTransactions.php?' . $qs,
    ]);
    ?>
    <section class="fp-section">
        <?php finance_print_bank_strip($conn); ?>
        <table class="fp-table" style="font-size:11px;margin-top:0.65rem;">
            <thead>
            <tr>
                <th>Date</th>
                <th>Doc Ref</th>
                <th>Category</th>
                <th>Particulars</th>
                <th class="num">Debit / In (LKR)</th>
                <th class="num">Credit / Out (LKR)</th>
                <th class="num">Balance (LKR)</th>
            </tr>
            </thead>
            <tbody>
            <tr style="font-weight:700;background:#f8fafc;">
                <td><?php echo h(finance_print_fmt_date($from)); ?></td>
                <td>B/F</td>
                <td>Opening Balance</td>
                <td>Opening Bank Balance Brought Forward</td>
                <td></td>
                <td></td>
                <td class="num finance-amount"><?php echo h($fmtBal($rep['opening_bank'])); ?></td>
            </tr>
            <?php if (!$entries): ?>
                <tr><td colspan="7">No bank transactions recorded in this period.</td></tr>
            <?php else: ?>
                <?php foreach ($entries as $e): ?>
                    <tr>
                        <td style="white-space:nowrap;"><?php echo h(finance_print_fmt_date($e['entry_date'])); ?></td>
                        <td style="white-space:nowrap;"><?php echo h($e['doc_ref']); ?></td>
                        <td><?php echo h($e['category']); ?></td>
                        <td><?php echo h($e['description']); ?></td>
                        <td class="num finance-amount"><?php echo h($fmtOpt($e['debit_in'])); ?></td>
                        <td class="num finance-amount"><?php echo h($fmtOpt($e['credit_out'])); ?></td>
                        <td class="num finance-amount"><?php echo h($fmtBal($e['balance'])); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            <tr style="font-weight:700;border-top:2px solid #0f172a;">
                <td colspan="4">Period Totals</td>
                <td class="num finance-amount"><?php echo h($fmtBal($rep['total_in'])); ?></td>
                <td class="num finance-amount"><?php echo h($fmtBal($rep['total_out'])); ?></td>
                <td></td>
            </tr>
            <tr style="font-weight:700;background:#f1f5f9;border-bottom:3px double #0f172a;">
                <td><?php echo h(finance_print_fmt_date($to)); ?></td>
                <td>C/F</td>
                <td colspan="4">Closing Bank Balance Carried Forward</td>
                <td class="num finance-amount"><?php echo h($fmtBal($rep['closing_bank'])); ?></td>
            </tr>
            </tbody>
        </table>
    </section>

    <section class="fp-section">
        <div class="fp-grid-2">
            <div class="fp-card">
                <h3>Summary by Transaction Category</h3>
                <table class="fp-table">
                    <thead><tr><th>Category</th><th class="num">In (LKR)</th><th class="num">Out (LKR)</th></tr></thead>
                    <tbody>
                    <?php if (!$byCat): ?>
                        <tr><td colspan="3">No movements in period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($byCat as $cat => $c): ?>
                            <tr>
                                <td><?php echo h($cat); ?> (<?php echo (int) $c['count']; ?>)</td>
                                <td class="num finance-amount"><?php echo h($fmtOpt($c['in'])); ?></td>
                                <td class="num finance-amount"><?php echo h($fmtOpt($c['out'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="fp-card">
                <h3>Bank Control Reconciliation</h3>
                <table class="fp-table">
                    <tbody>
                    <tr><td>Opening Bank Balance B/F</td><td class="num finance-amount"><?php echo h($fmtBal($rep['opening_bank'])); ?></td></tr>
                    <tr><td>Add: Total Bank Inflows</td><td class="num finance-amount"><?php echo h($fmtBal($rep['total_in'])); ?></td></tr>
                    <tr><td>Less: Total Bank Outflows</td><td class="num finance-amount"><?php echo h($fmtBal(-$rep['total_out'])); ?></td></tr>
                    <tr style="font-weight:700;"><td>Closing Bank Balance C/F</td><td class="num finance-amount"><?php echo h($fmtBal($rep['closing_bank'])); ?></td></tr>
                    <tr><td>Less: Custodial Due to NHQ</td><td class="num finance-amount"><?php echo h($fmtBal(-$rep['due_to_nhq_as_at'])); ?></td></tr>
                    <tr style="font-weight:700;"><td>Unrestricted Bank Headroom</td><td class="num finance-amount"><?php echo h($fmtBal($rep['unrestricted_headroom'])); ?></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <section class="fp-section" style="margin-top:1.25rem;">
        <div class="fp-sigs">
            <div class="fp-sig"><div class="fp-sig-line"></div><strong>Prepared by</strong><br><small>District Treasurer / Finance Officer</small></div>
            <div class="fp-sig"><div class="fp-sig-line"></div><strong>Verified by</strong><br><small>Bank Reconciler / Authorised Officer</small></div>
            <div class="fp-sig"><div class="fp-sig-line"></div><strong>Approved by</strong><br><small>District Commissioner</small></div>
        </div>
    </section>
    <?php
    finance_print_end('Kalutara District Scout Association · Bank Transactions Report');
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
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bank Transactions Report</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('landmark', 'ks-icon', 20); ?> Bank Transactions Report</h2>
            <p class="lede">District bank ledger statement (<?php echo h($from); ?> to <?php echo h($to); ?>) with running balance, category breakdown, and headroom reconciliation.</p>
        </div>
        <div class="ks-page-actions">
            <a class="btn btn-secondary" href="FinanceReportBankTransactions.php?<?php echo h($qs); ?>&amp;export=csv"><?php echo ks_icon('download', 'ks-icon', 16); ?> Export CSV</a>
            <a class="btn btn-primary" target="_blank" rel="noopener" href="FinanceReportBankTransactions.php?<?php echo h($qs); ?>&amp;print=1"><?php echo ks_icon('printer', 'ks-icon', 16); ?> Print / PDF</a>
            <a class="btn btn-secondary" href="Finance.php">Finance hub</a>
        </div>
    </div>

    <form method="get" class="ks-sheet fin-filter-bar mb-3">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="bt_from">From date</label>
                <input type="date" class="form-control" id="bt_from" name="from" value="<?php echo h($from); ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="bt_to">To date</label>
                <input type="date" class="form-control" id="bt_to" name="to" value="<?php echo h($to); ?>" required>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="bt_fy">FY label</label>
                <input type="text" class="form-control" id="bt_fy" name="fy" value="<?php echo h($fy); ?>">
            </div>
            <div class="col-md-4">
                <button class="btn btn-primary" type="submit">Apply period</button>
                <a class="btn btn-secondary" href="FinanceReportBankTransactions.php?fy=<?php echo rawurlencode($fy); ?>">Reset to FY</a>
            </div>
        </div>
    </form>

    <?php if ($bankInfo): ?>
        <div class="fin-bank-strip mb-3">
            <strong><?php echo h((string) ($bankInfo['bank_name'] ?? 'District Bank')); ?></strong>
            <?php if (!empty($bankInfo['branch_name'])): ?><span>Branch: <strong><?php echo h((string) $bankInfo['branch_name']); ?></strong></span><?php endif; ?>
            <?php if (!empty($bankInfo['account_name'])): ?><span>Account: <strong><?php echo h((string) $bankInfo['account_name']); ?></strong></span><?php endif; ?>
            <?php if (!empty($bankInfo['account_number'])): ?><span>A/C No.: <strong><?php echo h((string) $bankInfo['account_number']); ?></strong></span><?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="fin-kpi-card is-bank"><div class="fin-kpi-label">Opening Bank B/F</div><div class="fin-kpi-val finance-amount">LKR <?php echo h($fmtBal($rep['opening_bank'])); ?></div></div></div>
        <div class="col-md-3"><div class="fin-kpi-card is-in"><div class="fin-kpi-label">Total Inflows (Dr)</div><div class="fin-kpi-val finance-amount">LKR <?php echo h($fmtBal($rep['total_in'])); ?></div></div></div>
        <div class="col-md-3"><div class="fin-kpi-card is-out"><div class="fin-kpi-label">Total Outflows (Cr)</div><div class="fin-kpi-val finance-amount">LKR <?php echo h($fmtBal($rep['total_out'])); ?></div></div></div>
        <div class="col-md-3"><div class="fin-kpi-card is-bank"><div class="fin-kpi-label">Closing Bank C/F</div><div class="fin-kpi-val finance-amount">LKR <?php echo h($fmtBal($rep['closing_bank'])); ?></div></div></div>
    </div>

    <div class="ks-sheet p-0 ks-table-card mb-4">
        <div class="table-responsive">
            <table class="table table-striped mb-0" style="min-width:64rem;">
                <thead>
                <tr>
                    <th>Date</th>
                    <th>Doc Ref</th>
                    <th>Category</th>
                    <th>Particulars</th>
                    <th class="text-end finance-amount">Debit / In (LKR)</th>
                    <th class="text-end finance-amount">Credit / Out (LKR)</th>
                    <th class="text-end finance-amount">Running Balance</th>
                    <th>By</th>
                </tr>
                </thead>
                <tbody>
                <tr class="table-light fw-bold">
                    <td><?php echo h($from); ?></td>
                    <td>B/F</td>
                    <td>Opening Balance</td>
                    <td>Opening Bank Balance Brought Forward</td>
                    <td></td>
                    <td></td>
                    <td class="text-end finance-amount"><?php echo h($fmtBal($rep['opening_bank'])); ?></td>
                    <td></td>
                </tr>
                <?php if (!$entries): ?>
                    <tr><td colspan="8">No bank transactions recorded in this period.</td></tr>
                <?php else: ?>
                    <?php foreach ($entries as $e): ?>
                        <tr>
                            <td class="text-nowrap"><?php echo h($e['entry_date']); ?></td>
                            <td class="text-nowrap"><?php echo h($e['doc_ref']); ?></td>
                            <td><?php echo h($e['category']); ?></td>
                            <td><?php echo h($e['description']); ?></td>
                            <td class="text-end finance-amount"><?php echo h($fmtOpt($e['debit_in'])); ?></td>
                            <td class="text-end finance-amount"><?php echo h($fmtOpt($e['credit_out'])); ?></td>
                            <td class="text-end finance-amount"><?php echo h($fmtBal($e['balance'])); ?></td>
                            <td><?php echo h($e['recorded_by']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                <tr class="fin-subtotal-row">
                    <td colspan="4">Period Totals</td>
                    <td class="text-end finance-amount"><?php echo h($fmtBal($rep['total_in'])); ?></td>
                    <td class="text-end finance-amount"><?php echo h($fmtBal($rep['total_out'])); ?></td>
                    <td></td>
                    <td></td>
                </tr>
                <tr class="fin-total-row">
                    <td><?php echo h($to); ?></td>
                    <td>C/F</td>
                    <td colspan="4">Closing Bank Balance Carried Forward</td>
                    <td class="text-end finance-amount"><?php echo h($fmtBal($rep['closing_bank'])); ?></td>
                    <td></td>
                </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-md-6">
            <div class="ks-sheet">
                <h3 style="margin-top:0;">Summary by Category</h3>
                <table class="table table-sm mb-0">
                    <thead><tr><th>Category</th><th class="text-end finance-amount">In (LKR)</th><th class="text-end finance-amount">Out (LKR)</th></tr></thead>
                    <tbody>
                    <?php if (!$byCat): ?>
                        <tr><td colspan="3">No movements in this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($byCat as $cat => $c): ?>
                            <tr>
                                <td><?php echo h($cat); ?> <span class="hint">(<?php echo (int) $c['count']; ?>)</span></td>
                                <td class="text-end finance-amount"><?php echo h($fmtOpt($c['in'])); ?></td>
                                <td class="text-end finance-amount"><?php echo h($fmtOpt($c['out'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="col-md-6">
            <div class="ks-sheet">
                <h3 style="margin-top:0;">Bank Control Reconciliation</h3>
                <table class="table table-sm mb-0">
                    <tbody>
                    <tr><td>Opening Bank Balance B/F</td><td class="text-end finance-amount"><?php echo h($fmtBal($rep['opening_bank'])); ?></td></tr>
                    <tr><td>Add: Total Deposits &amp; Interest (In)</td><td class="text-end finance-amount"><?php echo h($fmtBal($rep['total_in'])); ?></td></tr>
                    <tr><td>Less: Total Withdrawals, Remittances &amp; Charges (Out)</td><td class="text-end finance-amount"><?php echo h($fmtBal(-$rep['total_out'])); ?></td></tr>
                    <tr class="fw-bold"><td>Closing Bank Balance C/F</td><td class="text-end finance-amount"><?php echo h($fmtBal($rep['closing_bank'])); ?></td></tr>
                    <tr><td>Less: Custodial Due to NHQ (as at <?php echo h($to); ?>)</td><td class="text-end finance-amount"><?php echo h($fmtBal(-$rep['due_to_nhq_as_at'])); ?></td></tr>
                    <tr class="fw-bold"><td>Unrestricted Bank Headroom</td><td class="text-end finance-amount"><?php echo h($fmtBal($rep['unrestricted_headroom'])); ?></td></tr>
                    </tbody>
                </table>
            </div>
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
