<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);

$fy = request_string('fy', 20) ?: finance_fy_label_for_date($conn, date('Y-m-d'));
$fyDates = finance_fy_dates($conn, $fy);
$fromRaw = request_string('from', 10, 'GET');
$toRaw = request_string('to', 10, 'GET');
$from = valid_date($fromRaw) ? $fromRaw : $fyDates['start'];
$to = valid_date($toRaw) ? $toRaw : $fyDates['end'];
if ($to < $from) {
    $to = $from;
}
$export = request_enum('export', ['', 'csv'], '', 'GET');
$print = isset($_GET['print']);

$bankAccountId = request_int('bank_account_id', 0, 'GET');
$rep = finance_bank_transactions_report($conn, $from, $to, $bankAccountId);
$entries = $rep['entries'];
$byCat = $rep['by_category'];
$acct = $rep['account'] ?? null;
$bankInfo = $acct ? [
    'bank_name' => (string) ($acct['bank_name'] ?? ''),
    'branch_name' => (string) ($acct['branch_name'] ?? ''),
    'account_name' => (string) ($acct['account_name'] ?? ''),
    'account_number' => (string) ($acct['account_number'] ?? ''),
] : finance_bank_account_get($conn);
$bankAccountId = (int) ($acct['id'] ?? $bankAccountId);
$isFixedDeposit = is_array($acct) && (string) ($acct['account_kind'] ?? '') === 'fixed_deposit';
$accountKindLabel = $isFixedDeposit ? 'Fixed deposit' : ucfirst(str_replace('_', ' ', is_array($acct) ? (string) ($acct['account_kind'] ?? 'current') : 'current'));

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
            'Kind', $accountKindLabel,
        ]);
    }
    if ($isFixedDeposit && $acct) {
        fputcsv($out, [
            'Certificate', (string) ($acct['fd_reference'] ?? ''),
            'Annual rate %', (string) ($acct['fd_rate'] ?? ''),
            'Start', (string) ($acct['fd_start'] ?? ''),
            'Maturity', (string) ($acct['fd_maturity'] ?? ''),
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
    if ($rep['unrestricted_headroom'] !== null) {
        fputcsv($out, ['Unrestricted Bank Headroom', number_format((float) $rep['unrestricted_headroom'], 2, '.', '')]);
    }
    fclose($out);
    exit();
}

$qs = 'fy=' . rawurlencode($fy) . '&from=' . rawurlencode($from) . '&to=' . rawurlencode($to) . '&bank_account_id=' . (int) $bankAccountId;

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
        <div class="fp-bank">
            <strong><?php echo h((string) ($bankInfo['bank_name'] ?? 'District bank')); ?></strong>
            <?php if (!empty($bankInfo['branch_name'])): ?> · <?php echo h((string) $bankInfo['branch_name']); ?><?php endif; ?>
            <?php if (!empty($bankInfo['account_name'])): ?> · <?php echo h((string) $bankInfo['account_name']); ?><?php endif; ?>
            <?php if (!empty($bankInfo['account_number'])): ?> · A/C <?php echo h((string) $bankInfo['account_number']); ?><?php endif; ?>
            · <?php echo h($accountKindLabel); ?>
            <?php if ($isFixedDeposit && $acct): ?>
                <div>Certificate <?php echo h((string) ($acct['fd_reference'] ?? '')); ?>
                    · <?php echo h((string) ($acct['fd_rate'] ?? '')); ?>% per year
                    · <?php echo h((string) ($acct['fd_start'] ?? '')); ?> to <?php echo h((string) ($acct['fd_maturity'] ?? '')); ?></div>
            <?php endif; ?>
        </div>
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
                    <?php if ($rep['unrestricted_headroom'] !== null): ?><tr style="font-weight:700;"><td>Unrestricted Bank Headroom</td><td class="num finance-amount"><?php echo h($fmtBal((float) $rep['unrestricted_headroom'])); ?></td></tr><?php endif; ?>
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
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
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
        </div>
    </div>

    <form method="get" class="ks-sheet ks-filterbar fin-filter-bar mb-3">
        <div class="ks-filter-field">
            <label class="form-label" for="bank_account_id">Account</label>
            <select class="form-select" id="bank_account_id" name="bank_account_id">
                <?php foreach (finance_bank_accounts($conn, 'district', false) as $b): ?>
                    <option value="<?php echo (int) $b['id']; ?>"<?php echo (int) $b['id'] === $bankAccountId ? ' selected' : ''; ?>><?php echo h(finance_bank_label($b) . ' · ' . finance_bank_kind_label((string) $b['account_kind'])); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="ks-filter-field">
            <label class="form-label" for="bt_from">From date</label>
            <input type="date" class="form-control" id="bt_from" name="from" value="<?php echo h($from); ?>" required>
        </div>
        <div class="ks-filter-field">
            <label class="form-label" for="bt_to">To date</label>
            <input type="date" class="form-control" id="bt_to" name="to" value="<?php echo h($to); ?>" required>
        </div>
        <div class="ks-filter-field">
            <label class="form-label" for="bt_fy">FY label</label>
            <input type="text" class="form-control" id="bt_fy" name="fy" value="<?php echo h($fy); ?>">
        </div>
        <div class="ks-filter-actions">
            <button class="btn btn-primary" type="submit"><?php echo ks_icon('funnel', 'ks-icon', 16); ?> Apply period</button>
            <a class="btn btn-secondary" href="FinanceReportBankTransactions.php?fy=<?php echo rawurlencode($fy); ?>"><?php echo ks_icon('rotate-ccw', 'ks-icon', 16); ?> Reset to FY</a>
        </div>
    </form>

    <?php if ($bankInfo): ?>
        <div class="fin-bank-strip mb-3">
            <strong><?php echo h((string) ($bankInfo['bank_name'] ?? 'District Bank')); ?></strong>
            <?php if (!empty($bankInfo['branch_name'])): ?><span>Branch: <strong><?php echo h((string) $bankInfo['branch_name']); ?></strong></span><?php endif; ?>
            <?php if (!empty($bankInfo['account_name'])): ?><span>Account: <strong><?php echo h((string) $bankInfo['account_name']); ?></strong></span><?php endif; ?>
            <?php if (!empty($bankInfo['account_number'])): ?><span>A/C No.: <strong><?php echo h((string) $bankInfo['account_number']); ?></strong></span><?php endif; ?>
            <span><?php echo h($accountKindLabel); ?></span>
        </div>
        <?php if ($isFixedDeposit && $acct): ?>
            <div class="fin-bank-strip mb-3">
                <span>Certificate: <strong><?php echo h((string) ($acct['fd_reference'] ?? '')); ?></strong></span>
                <span>Annual rate: <strong><?php echo h((string) ($acct['fd_rate'] ?? '')); ?>%</strong></span>
                <span>Start: <strong><?php echo h((string) ($acct['fd_start'] ?? '')); ?></strong></span>
                <span>Maturity: <strong><?php echo h((string) ($acct['fd_maturity'] ?? '')); ?></strong></span>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <div class="fin-kpi-grid">
        <div class="fin-kpi-card is-bank"><div class="fin-kpi-label">Opening Bank B/F</div><div class="fin-kpi-val finance-amount">LKR <?php echo h($fmtBal($rep['opening_bank'])); ?></div></div>
        <div class="fin-kpi-card is-in"><div class="fin-kpi-label">Total Inflows (Dr)</div><div class="fin-kpi-val finance-amount">LKR <?php echo h($fmtBal($rep['total_in'])); ?></div></div>
        <div class="fin-kpi-card is-out"><div class="fin-kpi-label">Total Outflows (Cr)</div><div class="fin-kpi-val finance-amount">LKR <?php echo h($fmtBal($rep['total_out'])); ?></div></div>
        <div class="fin-kpi-card is-bank"><div class="fin-kpi-label">Closing Bank C/F</div><div class="fin-kpi-val finance-amount">LKR <?php echo h($fmtBal($rep['closing_bank'])); ?></div></div>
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
                    <?php if ($rep['unrestricted_headroom'] !== null): ?><tr class="fw-bold"><td>Unrestricted Bank Headroom</td><td class="text-end finance-amount"><?php echo h($fmtBal((float) $rep['unrestricted_headroom'])); ?></td></tr><?php endif; ?>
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
