<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);

$fy = request_string('fy', 20) ?: finance_fy_label_for_date($conn, date('Y-m-d'));
$export = request_enum('export', ['', 'csv'], '', 'GET');
$print = isset($_GET['print']);
$bs = finance_balance_sheet($conn, $fy);
$open = $bs['opening'];
$close = $bs['closing'];
$notes = $bs['notes'];
$shopNote = 'Scout Shop bank';
if (is_array($notes['shop_account'] ?? null)) {
    $sa = $notes['shop_account'];
    $shopBits = array_filter([
        trim((string) ($sa['bank_name'] ?? '')),
        trim((string) ($sa['branch_name'] ?? '')),
        trim((string) ($sa['account_name'] ?? '')),
        trim((string) ($sa['account_number'] ?? '')),
    ]);
    if ($shopBits) {
        $shopNote = implode(' · ', $shopBits);
    }
}

$fmtAmt = static function (float $v): string {
    return $v < 0 ? '(' . number_format(abs($v), 2) . ')' : number_format($v, 2);
};

if ($export === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="balance-sheet-fy-' . preg_replace('/\W+/', '', $fy) . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['KALUTARA DISTRICT SCOUT ASSOCIATION']);
    fputcsv($out, ['STATEMENT OF FINANCIAL POSITION (BALANCE SHEET)']);
    fputcsv($out, ['Financial Year', $fy, 'As at', $bs['end'], 'Currency', 'LKR']);
    fputcsv($out, []);
    fputcsv($out, ['Section', 'Line Item', 'Note', 'Opening (' . $bs['start'] . ') LKR', 'Closing (' . $bs['end'] . ') LKR']);
    fputcsv($out, ['ASSETS - Current Assets', 'Cash on Hand', '1', number_format($open['cash_on_hand'], 2, '.', ''), number_format($close['cash_on_hand'], 2, '.', '')]);
    foreach ($close['bank_lines'] as $line) {
        $name = $line['label'] . ((int) ($line['is_primary'] ?? 0) === 1 ? ' (operating account)' : '');
        fputcsv($out, ['ASSETS - Current Assets', 'Cash at bank — ' . $name, '2', number_format((float) $line['opening'], 2, '.', ''), number_format((float) $line['closing'], 2, '.', '')]);
    }
    foreach ($close['fd_lines'] as $line) {
        fputcsv($out, ['ASSETS - Fixed deposits', $line['label'], '2A', number_format((float) $line['opening'], 2, '.', ''), number_format((float) $line['closing'], 2, '.', '')]);
    }
    fputcsv($out, ['ASSETS - Scout Shop', 'Shop cash', '6', number_format($open['shop']['cash'], 2, '.', ''), number_format($close['shop']['cash'], 2, '.', '')]);
    fputcsv($out, ['ASSETS - Scout Shop', 'Shop bank', '6', number_format($open['shop']['bank'], 2, '.', ''), number_format($close['shop']['bank'], 2, '.', '')]);
    fputcsv($out, ['ASSETS - Scout Shop', 'Shop inventory', '6', number_format($open['shop']['inventory'], 2, '.', ''), number_format($close['shop']['inventory'], 2, '.', '')]);
    fputcsv($out, ['ASSETS', 'TOTAL ASSETS', '', number_format($open['total_assets'], 2, '.', ''), number_format($close['total_assets'], 2, '.', '')]);
    fputcsv($out, ['FUNDS', 'Scout Shop fund', '6', number_format($open['shop_fund'], 2, '.', ''), number_format($close['shop_fund'], 2, '.', '')]);
    fputcsv($out, []);
    fputcsv($out, ['FUNDS & LIABILITIES - Accumulated Fund', 'Opening Accumulated Fund', '3', number_format($open['accumulated_fund'], 2, '.', ''), number_format($close['opening_fund'], 2, '.', '')]);
    fputcsv($out, ['FUNDS & LIABILITIES - Accumulated Fund', 'Net Surplus / (Deficit) for the Year', '3', '0.00', number_format($close['net_surplus'], 2, '.', '')]);
    fputcsv($out, ['FUNDS & LIABILITIES - Accumulated Fund', 'Total Accumulated Fund', '3', number_format($open['accumulated_fund'], 2, '.', ''), number_format($close['accumulated_fund'], 2, '.', '')]);
    fputcsv($out, ['FUNDS & LIABILITIES - Current Liabilities', 'Due to National Headquarters (Census)', '4', number_format($open['due_to_nhq'], 2, '.', ''), number_format($close['due_to_nhq'], 2, '.', '')]);
    fputcsv($out, ['FUNDS & LIABILITIES - Current Liabilities', 'Due to Creditors (Staff Advances)', '5', number_format($open['due_to_creditors'], 2, '.', ''), number_format($close['due_to_creditors'], 2, '.', '')]);
    fputcsv($out, ['FUNDS & LIABILITIES - Current Liabilities', 'Total Current Liabilities', '', number_format($open['total_liabilities'], 2, '.', ''), number_format($close['total_liabilities'], 2, '.', '')]);
    fputcsv($out, ['FUNDS & LIABILITIES', 'TOTAL FUNDS & LIABILITIES', '', number_format($open['total_funds_and_liabilities'], 2, '.', ''), number_format($close['total_funds_and_liabilities'], 2, '.', '')]);
    fputcsv($out, []);
    fputcsv($out, ['NOTES TO THE FINANCIAL STATEMENTS', 'Item', '', 'Amount (LKR)']);
    fputcsv($out, ['Note 6', 'Scout Shop bank', $shopNote, '']);
    fputcsv($out, ['Note 6', 'Shop sales', '', number_format($notes['shop_sales'], 2, '.', '')]);
    fputcsv($out, ['Note 6', 'Shop cost of goods sold', '', number_format($notes['shop_cogs'], 2, '.', '')]);
    fputcsv($out, ['Note 6', 'Shop expenses', '', number_format($notes['shop_expenses'], 2, '.', '')]);
    fputcsv($out, ['Note 3', 'Unrestricted Receipts (Donations & Other)', '', number_format($notes['unrestricted_receipts'], 2, '.', '')]);
    fputcsv($out, ['Note 3', 'Bank Interest Received', '', number_format($notes['bank_interest'], 2, '.', '')]);
    fputcsv($out, ['Note 3', 'Operating Payments (General & Other Vouchers)', '', number_format($notes['operating_payments'], 2, '.', '')]);
    fputcsv($out, ['Note 3', 'Bank Charges', '', number_format($notes['bank_charges'], 2, '.', '')]);
    fputcsv($out, ['Note 4', 'Census Collected (Custodial for NHQ)', '', number_format($notes['census_receipts'], 2, '.', '')]);
    fputcsv($out, ['Note 4', 'Census Remitted to NHQ', '', number_format($notes['nhq_remitted'], 2, '.', '')]);
    fclose($out);
    exit();
}

if ($print) {
    $asAtLabel = finance_print_fmt_date((string) $bs['end']);
    $openLabel = finance_print_fmt_date((string) $bs['start']);
    finance_print_start([
        'title' => 'Annual Balance Sheet FY ' . $fy,
        'doc_title' => 'Statement of Financial Position (Balance Sheet)',
        'doc_code' => 'FY ' . $fy . ' · As at ' . $asAtLabel,
        'issued' => date('d M Y'),
        'close_href' => 'FinanceReportBalanceSheet.php?fy=' . rawurlencode($fy),
    ]);
    ?>
    <section class="fp-section">
        <p style="margin:0 0 0.65rem;font-size:12px;color:#475569;">
            Prepared in accordance with Sri Lanka Statement of Recommended Practice (SL SoRP) for Not-for-Profit Organisations · Currency: Sri Lankan Rupees (LKR)
        </p>
        <table class="fp-table">
            <thead>
            <tr>
                <th>Statement of Financial Position</th>
                <th style="width:52px;text-align:center;">Note</th>
                <th class="num" style="width:150px;">Opening<br><small><?php echo h($openLabel); ?> (LKR)</small></th>
                <th class="num" style="width:150px;">Closing<br><small><?php echo h($asAtLabel); ?> (LKR)</small></th>
            </tr>
            </thead>
            <tbody>
            <tr><th colspan="4" style="background:#f1f5f9;">ASSETS — Current Assets</th></tr>
            <tr>
                <td>Cash on Hand</td>
                <td style="text-align:center;">1</td>
                <td class="num finance-amount"><?php echo h($fmtAmt($open['cash_on_hand'])); ?></td>
                <td class="num finance-amount"><?php echo h($fmtAmt($close['cash_on_hand'])); ?></td>
            </tr>
            <?php foreach ($close['bank_lines'] as $line): ?>
            <tr>
                <td>Cash at bank — <?php echo h($line['label']); ?><?php echo (int) ($line['is_primary'] ?? 0) === 1 ? ' (operating account)' : ''; ?></td>
                <td style="text-align:center;">2</td>
                <td class="num finance-amount"><?php echo h($fmtAmt((float) $line['opening'])); ?></td>
                <td class="num finance-amount"><?php echo h($fmtAmt((float) $line['closing'])); ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if ($close['fd_lines']): ?>
            <tr><th colspan="4" style="background:#f8fafc;">Fixed deposits</th></tr>
            <?php foreach ($close['fd_lines'] as $line): ?>
            <tr>
                <td><?php echo h($line['label']); ?></td>
                <td style="text-align:center;">2A</td>
                <td class="num finance-amount"><?php echo h($fmtAmt((float) $line['opening'])); ?></td>
                <td class="num finance-amount"><?php echo h($fmtAmt((float) $line['closing'])); ?></td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            <tr><th colspan="4" style="background:#f8fafc;">Scout Shop (separately operated)</th></tr>
            <tr>
                <td>Shop cash</td><td style="text-align:center;">6</td>
                <td class="num finance-amount"><?php echo h($fmtAmt($open['shop']['cash'])); ?></td>
                <td class="num finance-amount"><?php echo h($fmtAmt($close['shop']['cash'])); ?></td>
            </tr>
            <tr>
                <td>Shop bank</td><td style="text-align:center;">6</td>
                <td class="num finance-amount"><?php echo h($fmtAmt($open['shop']['bank'])); ?></td>
                <td class="num finance-amount"><?php echo h($fmtAmt($close['shop']['bank'])); ?></td>
            </tr>
            <tr>
                <td>Shop inventory</td><td style="text-align:center;">6</td>
                <td class="num finance-amount"><?php echo h($fmtAmt($open['shop']['inventory'])); ?></td>
                <td class="num finance-amount"><?php echo h($fmtAmt($close['shop']['inventory'])); ?></td>
            </tr>
            <tr style="font-weight:700;border-top:2px solid #0f172a;border-bottom:3px double #0f172a;">
                <td>TOTAL ASSETS</td>
                <td></td>
                <td class="num finance-amount"><?php echo h($fmtAmt($open['total_assets'])); ?></td>
                <td class="num finance-amount"><?php echo h($fmtAmt($close['total_assets'])); ?></td>
            </tr>

            <tr><th colspan="4" style="background:#f1f5f9;">FUNDS &amp; LIABILITIES — Accumulated Fund</th></tr>
            <tr>
                <td>Opening Accumulated Fund</td>
                <td style="text-align:center;">3</td>
                <td class="num finance-amount"><?php echo h($fmtAmt($open['accumulated_fund'])); ?></td>
                <td class="num finance-amount"><?php echo h($fmtAmt($close['opening_fund'])); ?></td>
            </tr>
            <tr>
                <td>Add / (Less): Net Surplus / (Deficit) for the Year</td>
                <td style="text-align:center;">3</td>
                <td class="num finance-amount">—</td>
                <td class="num finance-amount"><?php echo h($fmtAmt($close['net_surplus'])); ?></td>
            </tr>
            <tr style="font-weight:700;">
                <td>Total Accumulated Fund</td>
                <td></td>
                <td class="num finance-amount"><?php echo h($fmtAmt($open['accumulated_fund'])); ?></td>
                <td class="num finance-amount"><?php echo h($fmtAmt($close['accumulated_fund'])); ?></td>
            </tr>
            <tr>
                <td>Scout Shop fund</td>
                <td style="text-align:center;">6</td>
                <td class="num finance-amount"><?php echo h($fmtAmt($open['shop_fund'])); ?></td>
                <td class="num finance-amount"><?php echo h($fmtAmt($close['shop_fund'])); ?></td>
            </tr>

            <tr><th colspan="4" style="background:#f1f5f9;">Current Liabilities</th></tr>
            <tr>
                <td>Due to National Headquarters (Custodial Census Fees)</td>
                <td style="text-align:center;">4</td>
                <td class="num finance-amount"><?php echo h($fmtAmt($open['due_to_nhq'])); ?></td>
                <td class="num finance-amount"><?php echo h($fmtAmt($close['due_to_nhq'])); ?></td>
            </tr>
            <tr>
                <td>Due to Creditors (Staff Cash Advances)</td>
                <td style="text-align:center;">5</td>
                <td class="num finance-amount"><?php echo h($fmtAmt($open['due_to_creditors'])); ?></td>
                <td class="num finance-amount"><?php echo h($fmtAmt($close['due_to_creditors'])); ?></td>
            </tr>
            <tr style="font-weight:700;">
                <td>Total Current Liabilities</td>
                <td></td>
                <td class="num finance-amount"><?php echo h($fmtAmt($open['total_liabilities'])); ?></td>
                <td class="num finance-amount"><?php echo h($fmtAmt($close['total_liabilities'])); ?></td>
            </tr>
            <tr style="font-weight:700;border-top:2px solid #0f172a;border-bottom:3px double #0f172a;">
                <td>TOTAL FUNDS &amp; LIABILITIES</td>
                <td></td>
                <td class="num finance-amount"><?php echo h($fmtAmt($open['total_funds_and_liabilities'])); ?></td>
                <td class="num finance-amount"><?php echo h($fmtAmt($close['total_funds_and_liabilities'])); ?></td>
            </tr>
            </tbody>
        </table>
    </section>

    <section class="fp-section">
        <h2 class="fp-section-title">Notes to the Financial Statements (FY <?php echo h($fy); ?>)</h2>
        <table class="fp-table">
            <thead>
            <tr><th>Note</th><th>Particulars</th><th class="num">Amount (LKR)</th></tr>
            </thead>
            <tbody>
            <tr><td>Note 1</td><td>Cash on Hand held by District Treasurer / Collectors</td><td class="num finance-amount"><?php echo h($fmtAmt($close['cash_on_hand'])); ?></td></tr>
            <tr><td>Note 2</td><td>Operating bank headroom (primary balance minus Due to NHQ): LKR <?php echo h($fmtAmt(max(0.0, $close['bank'] - $close['due_to_nhq']))); ?></td><td class="num finance-amount"><?php echo h($fmtAmt($close['bank'])); ?></td></tr>
            <?php foreach ($close['bank_lines'] as $line): ?>
            <tr><td>Note 2</td><td><?php echo h($line['bank_name'] . ' ' . $line['branch_name'] . ' · ' . $line['account_name'] . ' · ' . $line['account_number'] . ' · ' . $line['kind_label'] . ((int) ($line['is_primary'] ?? 0) === 1 ? ' · primary' : '')); ?></td><td class="num finance-amount"><?php echo h($fmtAmt((float) $line['closing'])); ?></td></tr>
            <?php endforeach; ?>
            <?php foreach ($close['fd_lines'] as $line): ?>
            <tr><td>Note 2A</td><td><?php echo h($line['label'] . ' · ' . ($line['fd_reference'] ?? '') . ' · ' . ($line['fd_rate'] !== null && $line['fd_rate'] !== '' ? $line['fd_rate'] . '%' : '') . ' · ' . ($line['fd_start'] ?? '') . ' to ' . ($line['fd_maturity'] ?? '') . ' · placed ' . number_format((float) ($line['transfers_in'] ?? 0), 2) . ' · interest ' . number_format((float) ($line['interest'] ?? 0), 2) . ' · matured ' . number_format((float) ($line['transfers_out'] ?? 0), 2)); ?></td><td class="num finance-amount"><?php echo h($fmtAmt((float) $line['closing'])); ?></td></tr>
            <?php endforeach; ?>
            <tr><td>Note 3a</td><td>Unrestricted Receipts (Donations &amp; Other Deposits) in FY</td><td class="num finance-amount"><?php echo h($fmtAmt($notes['unrestricted_receipts'])); ?></td></tr>
            <tr><td>Note 3b</td><td>Bank Interest Earned in FY</td><td class="num finance-amount"><?php echo h($fmtAmt($notes['bank_interest'])); ?></td></tr>
            <?php foreach ($notes['interest_lines'] as $line): ?>
            <tr><td>Note 3b</td><td><?php echo h($line['label']); ?></td><td class="num finance-amount"><?php echo h($fmtAmt((float) $line['amount'])); ?></td></tr>
            <?php endforeach; ?>
            <tr><td>Note 3c</td><td>Operating Payments (General &amp; Other Payment Vouchers) in FY</td><td class="num finance-amount"><?php echo h($fmtAmt(-$notes['operating_payments'])); ?></td></tr>
            <tr><td>Note 3d</td><td>Bank Charges in FY</td><td class="num finance-amount"><?php echo h($fmtAmt(-$notes['bank_charges'])); ?></td></tr>
            <?php foreach ($notes['charge_lines'] as $line): ?>
            <tr><td>Note 3d</td><td><?php echo h($line['label']); ?></td><td class="num finance-amount"><?php echo h($fmtAmt(-(float) $line['amount'])); ?></td></tr>
            <?php endforeach; ?>
            <tr><td>Note 6</td><td>Scout Shop bank: <?php echo h($shopNote); ?>. Sales <?php echo h($fmtAmt($notes['shop_sales'])); ?> · COGS <?php echo h($fmtAmt($notes['shop_cogs'])); ?> · expenses <?php echo h($fmtAmt($notes['shop_expenses'])); ?> · result <?php echo h($fmtAmt($notes['shop_pnl'])); ?>. Bank balances are the ledger balances. Fixed deposits are carried at the amount recorded in the books. Interest is recognised when it is recorded. Inter-account transfers are not income.</td><td class="num finance-amount"><?php echo h($fmtAmt($close['shop_fund'])); ?></td></tr>
            <tr><td>Note 4</td><td>Custodial Census Collected in FY: LKR <?php echo h($fmtAmt($notes['census_receipts'])); ?> · Remitted to NHQ: LKR <?php echo h($fmtAmt($notes['nhq_remitted'])); ?></td><td class="num finance-amount"><?php echo h($fmtAmt($close['due_to_nhq'])); ?></td></tr>
            <tr><td>Note 5</td><td>Outstanding Staff Credit Notes (Personal Advances)</td><td class="num finance-amount"><?php echo h($fmtAmt($close['due_to_creditors'])); ?></td></tr>
            </tbody>
        </table>
        <?php finance_print_bank_strip($conn); ?>
    </section>

    <section class="fp-section" style="margin-top:1.5rem;">
        <div class="fp-sigs">
            <div class="fp-sig"><div class="fp-sig-line"></div><strong>Prepared by</strong><br><small>District Treasurer / Finance Officer</small></div>
            <div class="fp-sig"><div class="fp-sig-line"></div><strong>Certified by</strong><br><small>District Commissioner</small></div>
            <div class="fp-sig"><div class="fp-sig-line"></div><strong>Audited by</strong><br><small>Chartered Accountant / Auditor</small></div>
        </div>
    </section>
    <?php
    finance_print_end('Kalutara District Scout Association · Statement of Financial Position FY ' . $fy);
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
    <title>Annual Balance Sheet — FY <?php echo h($fy); ?></title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('scale', 'ks-icon', 20); ?> Annual Balance Sheet (FY <?php echo h($fy); ?>)</h2>
            <p class="lede">Statement of Financial Position as at <?php echo h($bs['end']); ?> · Opening <?php echo h($bs['start']); ?> · Currency: LKR.</p>
        </div>
        <div class="ks-page-actions">
            <form method="get" class="d-inline-flex gap-2 align-items-center">
                <input class="form-control" name="fy" value="<?php echo h($fy); ?>" style="max-width:110px;" aria-label="Financial year">
                <button class="btn btn-primary" type="submit">Load</button>
            </form>
            <a class="btn btn-secondary" href="FinanceReportBalanceSheet.php?fy=<?php echo rawurlencode($fy); ?>&amp;export=csv"><?php echo ks_icon('download', 'ks-icon', 16); ?> Export CSV</a>
            <a class="btn btn-primary" target="_blank" rel="noopener" href="FinanceReportBalanceSheet.php?fy=<?php echo rawurlencode($fy); ?>&amp;print=1"><?php echo ks_icon('printer', 'ks-icon', 16); ?> Print / PDF</a>
        </div>
    </div>

    <div class="ks-sheet mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <h3 class="mb-0">Statement of Financial Position</h3>
                <p class="hint mb-0">Kalutara District Scout Association · As at <?php echo h($bs['end']); ?> (All amounts in LKR)</p>
            </div>
            <span class="badge <?php echo $bs['balanced'] ? 'bg-success' : 'bg-danger'; ?>">
                <?php echo $bs['balanced'] ? 'Balanced (Assets = Funds + Liabilities)' : 'Out of balance'; ?>
            </span>
        </div>

        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                <tr>
                    <th>Account / Line Item</th>
                    <th class="text-center" style="width:70px;">Note</th>
                    <th class="text-end finance-amount" style="width:200px;">Opening (<?php echo h($bs['start']); ?>)</th>
                    <th class="text-end finance-amount" style="width:200px;">Closing (<?php echo h($bs['end']); ?>)</th>
                </tr>
                </thead>
                <tbody>
                <tr class="fin-sec-row"><th colspan="4">ASSETS — Current Assets</th></tr>
                <tr>
                    <td>Cash on Hand</td>
                    <td class="text-center">1</td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($open['cash_on_hand'])); ?></td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($close['cash_on_hand'])); ?></td>
                </tr>
                <?php foreach ($close['bank_lines'] as $line): ?>
                <tr>
                    <td>Cash at bank — <?php echo h($line['label']); ?><?php echo (int) ($line['is_primary'] ?? 0) === 1 ? ' (operating account)' : ''; ?></td>
                    <td class="text-center">2</td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt((float) $line['opening'])); ?></td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt((float) $line['closing'])); ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if ($close['fd_lines']): ?>
                <tr class="fin-sec-row"><th colspan="4">Fixed deposits</th></tr>
                <?php foreach ($close['fd_lines'] as $line): ?>
                <tr>
                    <td><?php echo h($line['label']); ?><?php if (($line['fd_reference'] ?? '') !== ''): ?> · <?php echo h($line['fd_reference']); ?><?php endif; ?></td>
                    <td class="text-center">2A</td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt((float) $line['opening'])); ?></td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt((float) $line['closing'])); ?></td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
                <tr class="fin-sec-row"><th colspan="4">Scout Shop (separately operated)</th></tr>
                <tr>
                    <td>Shop cash</td><td class="text-center">6</td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($open['shop']['cash'])); ?></td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($close['shop']['cash'])); ?></td>
                </tr>
                <tr>
                    <td>Shop bank</td><td class="text-center">6</td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($open['shop']['bank'])); ?></td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($close['shop']['bank'])); ?></td>
                </tr>
                <tr>
                    <td>Shop inventory</td><td class="text-center">6</td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($open['shop']['inventory'])); ?></td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($close['shop']['inventory'])); ?></td>
                </tr>
                <tr class="fin-total-row">
                    <td>TOTAL ASSETS</td>
                    <td></td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($open['total_assets'])); ?></td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($close['total_assets'])); ?></td>
                </tr>

                <tr class="fin-sec-row"><th colspan="4">FUNDS &amp; LIABILITIES — Accumulated Fund</th></tr>
                <tr>
                    <td>Opening Accumulated Fund</td>
                    <td class="text-center">3</td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($open['accumulated_fund'])); ?></td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($close['opening_fund'])); ?></td>
                </tr>
                <tr>
                    <td>Add / (Less): Net Surplus / (Deficit) for the Year</td>
                    <td class="text-center">3</td>
                    <td class="text-end finance-amount">—</td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($close['net_surplus'])); ?></td>
                </tr>
                <tr class="fin-subtotal-row">
                    <td>Total Accumulated Fund</td>
                    <td></td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($open['accumulated_fund'])); ?></td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($close['accumulated_fund'])); ?></td>
                </tr>
                <tr>
                    <td>Scout Shop fund<?php if (abs($close['shop_surplus']) > 0.009): ?> (movement <?php echo h($fmtAmt($close['shop_surplus'])); ?>)<?php endif; ?></td>
                    <td class="text-center">6</td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($open['shop_fund'])); ?></td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($close['shop_fund'])); ?></td>
                </tr>

                <tr class="fin-sec-row"><th colspan="4">Current Liabilities</th></tr>
                <tr>
                    <td>Due to National Headquarters (Custodial Census Fees)</td>
                    <td class="text-center">4</td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($open['due_to_nhq'])); ?></td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($close['due_to_nhq'])); ?></td>
                </tr>
                <tr>
                    <td>Due to Creditors (Staff Cash Advances)</td>
                    <td class="text-center">5</td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($open['due_to_creditors'])); ?></td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($close['due_to_creditors'])); ?></td>
                </tr>
                <tr class="fin-subtotal-row">
                    <td>Total Current Liabilities</td>
                    <td></td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($open['total_liabilities'])); ?></td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($close['total_liabilities'])); ?></td>
                </tr>
                <tr class="fin-total-row">
                    <td>TOTAL FUNDS &amp; LIABILITIES</td>
                    <td></td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($open['total_funds_and_liabilities'])); ?></td>
                    <td class="text-end finance-amount"><?php echo h($fmtAmt($close['total_funds_and_liabilities'])); ?></td>
                </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="ks-sheet">
        <h3 style="margin-top:0;">Notes to the Financial Statements</h3>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead><tr><th style="width:90px;">Note</th><th>Particulars</th><th class="text-end finance-amount" style="width:200px;">Amount (LKR)</th></tr></thead>
                <tbody>
                <tr><td>Note 1</td><td>Cash on Hand held by District Treasurer / Collectors</td><td class="text-end finance-amount"><?php echo h($fmtAmt($close['cash_on_hand'])); ?></td></tr>
                <tr><td>Note 2</td><td>Operating bank headroom (primary balance minus Due to NHQ): LKR <?php echo h($fmtAmt(max(0.0, $close['bank'] - $close['due_to_nhq']))); ?></td><td class="text-end finance-amount"><?php echo h($fmtAmt($close['bank'])); ?></td></tr>
                <?php foreach ($close['bank_lines'] as $line): ?>
                <tr><td>Note 2</td><td><?php echo h(trim($line['bank_name'] . ' ' . $line['branch_name'] . ' · ' . $line['account_name'] . ' · ' . $line['account_number'] . ' · ' . $line['kind_label'] . ((int) ($line['is_primary'] ?? 0) === 1 ? ' · primary' : ''))); ?></td><td class="text-end finance-amount"><?php echo h($fmtAmt((float) $line['closing'])); ?></td></tr>
                <?php endforeach; ?>
                <?php foreach ($close['fd_lines'] as $line): ?>
                <tr><td>Note 2A</td><td><?php echo h($line['label'] . ' · cert ' . ($line['fd_reference'] ?? '') . ' · ' . ($line['fd_start'] ?? '') . ' to ' . ($line['fd_maturity'] ?? '') . ' · placed ' . number_format((float) ($line['transfers_in'] ?? 0), 2) . ' · interest ' . number_format((float) ($line['interest'] ?? 0), 2) . ' · matured ' . number_format((float) ($line['transfers_out'] ?? 0), 2)); ?></td><td class="text-end finance-amount"><?php echo h($fmtAmt((float) $line['closing'])); ?></td></tr>
                <?php endforeach; ?>
                <tr><td>Note 3a</td><td>Unrestricted Receipts (Donations &amp; Other Deposits) during FY</td><td class="text-end finance-amount"><?php echo h($fmtAmt($notes['unrestricted_receipts'])); ?></td></tr>
                <tr><td>Note 3b</td><td>Bank Interest Earned during FY</td><td class="text-end finance-amount"><?php echo h($fmtAmt($notes['bank_interest'])); ?></td></tr>
                <?php foreach ($notes['interest_lines'] as $line): ?>
                <tr><td>Note 3b</td><td><?php echo h($line['label']); ?></td><td class="text-end finance-amount"><?php echo h($fmtAmt((float) $line['amount'])); ?></td></tr>
                <?php endforeach; ?>
                <tr><td>Note 3c</td><td>Operating Payments (General &amp; Other Vouchers) during FY</td><td class="text-end finance-amount"><?php echo h($fmtAmt(-$notes['operating_payments'])); ?></td></tr>
                <tr><td>Note 3d</td><td>Bank Charges during FY</td><td class="text-end finance-amount"><?php echo h($fmtAmt(-$notes['bank_charges'])); ?></td></tr>
                <?php foreach ($notes['charge_lines'] as $line): ?>
                <tr><td>Note 3d</td><td><?php echo h($line['label']); ?></td><td class="text-end finance-amount"><?php echo h($fmtAmt(-(float) $line['amount'])); ?></td></tr>
                <?php endforeach; ?>
                <tr><td>Note 4</td><td>Custodial Census Collected: LKR <?php echo h($fmtAmt($notes['census_receipts'])); ?> · Remitted to NHQ: LKR <?php echo h($fmtAmt($notes['nhq_remitted'])); ?></td><td class="text-end finance-amount"><?php echo h($fmtAmt($close['due_to_nhq'])); ?></td></tr>
                <tr><td>Note 5</td><td>Outstanding Staff Credit Notes (Personal Advances)</td><td class="text-end finance-amount"><?php echo h($fmtAmt($close['due_to_creditors'])); ?></td></tr>
                <tr><td>Note 6</td><td>Scout Shop bank: <?php echo h($shopNote); ?>. Sales <?php echo h($fmtAmt($notes['shop_sales'])); ?> · COGS <?php echo h($fmtAmt($notes['shop_cogs'])); ?> · expenses <?php echo h($fmtAmt($notes['shop_expenses'])); ?> · ledger result <?php echo h($fmtAmt($notes['shop_pnl'])); ?>. Bank balances are the ledger balances. Fixed deposits are carried at the amount recorded. Interest is recognised when recorded. Inter-account transfers are not income.</td><td class="text-end finance-amount"><?php echo h($fmtAmt($close['shop_fund'])); ?></td></tr>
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
