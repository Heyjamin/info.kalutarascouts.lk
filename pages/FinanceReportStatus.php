<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);

$export = request_enum('export', ['', 'csv'], '');
$balances = finance_balances($conn);
$year = census_current_year($conn);
$undep = finance_undeposited_info($conn);
$fy = finance_fy_label_for_date($conn, date('Y-m-d'));
$summary = [
    'as_at' => date('Y-m-d H:i'),
    'cash' => $balances['cash_on_hand'],
    'bank' => $balances['bank'],
    'due_to_nhq' => $balances['due_to_nhq'],
    'headroom' => finance_unrestricted_headroom($conn),
    'census_year' => $year,
    'collection' => census_collection_status($conn, $year),
    'collected' => census_nhq_collected($conn, $year),
    'remitted' => census_nhq_remitted($conn, $year),
    'outstanding' => census_nhq_outstanding($conn, $year),
    'undeposited_days' => $undep['days'],
];

$labels = [
    'as_at' => 'As at',
    'cash' => 'Cash on hand',
    'bank' => 'Bank balance',
    'due_to_nhq' => 'Due to NHQ',
    'headroom' => 'Unrestricted headroom',
    'census_year' => 'Census year',
    'collection' => 'Collection status',
    'collected' => 'NHQ collected',
    'remitted' => 'NHQ remitted',
    'outstanding' => 'NHQ outstanding',
    'undeposited_days' => 'Undeposited cash (days)',
];

if ($export === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="finance-status-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['key', 'value']);
    foreach ($summary as $k => $v) {
        fputcsv($out, [$k, $v]);
    }
    fclose($out);
    exit();
}

$print = isset($_GET['print']);

if ($print) {
    finance_print_start([
        'title' => 'Current financial status',
        'doc_title' => 'Current financial status',
        'doc_code' => 'FY ' . $fy,
        'issued' => date('d M Y H:i'),
        'close_href' => 'FinanceReportStatus.php',
    ]);
    ?>
    <section class="fp-section">
        <table class="fp-kv">
            <?php foreach ($summary as $k => $v):
                $label = $labels[$k] ?? str_replace('_', ' ', $k);
                $moneyKeys = ['cash', 'bank', 'due_to_nhq', 'headroom', 'collected', 'remitted', 'outstanding'];
                $display = in_array($k, $moneyKeys, true)
                    ? (finance_lkr($v))
                    : (string) $v;
                ?>
                <tr>
                    <th><?php echo h($label); ?></th>
                    <td<?php echo in_array($k, $moneyKeys, true) ? ' class="finance-amount"' : ''; ?>><?php echo h($display); ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <h3>Assets at this date</h3>
        <table class="fp-table">
            <tbody>
            <tr><td>Cash on hand</td><td class="num finance-amount"><?php echo h(finance_lkr($balances['cash_on_hand'])); ?></td></tr>
            <?php foreach (finance_bank_accounts($conn, 'district', false) as $b): ?>
                <tr><td><?php echo h(finance_bank_kind_label((string) $b['account_kind']) . ' — ' . finance_bank_label($b) . ((int) $b['is_primary'] === 1 ? ' (primary)' : '') . (($b['fd_maturity'] ?? '') ? ' · matures ' . $b['fd_maturity'] : '')); ?></td><td class="num finance-amount"><?php echo h(finance_lkr(finance_bank_balance_of($conn, $b))); ?></td></tr>
            <?php endforeach; ?>
            <tr><td>Shop cash</td><td class="num finance-amount"><?php echo h(finance_lkr(finance_coa_signed_balance($conn, '1050', date('Y-m-d'), false))); ?></td></tr>
            <tr><td>Shop bank</td><td class="num finance-amount"><?php echo h(finance_lkr(finance_coa_signed_balance($conn, '1150', date('Y-m-d'), false))); ?></td></tr>
            <tr><td>Shop inventory</td><td class="num finance-amount"><?php echo h(finance_lkr(finance_coa_signed_balance($conn, '1250', date('Y-m-d'), false))); ?></td></tr>
            <tr><td>Due to NHQ</td><td class="num finance-amount"><?php echo h(finance_lkr($balances['due_to_nhq'])); ?></td></tr>
            <tr><td>Due to creditors</td><td class="num finance-amount"><?php echo h(finance_lkr($balances['due_to_creditors'])); ?></td></tr>
            <tr><td>Primary headroom</td><td class="num finance-amount"><?php echo h(finance_lkr($summary['headroom'])); ?></td></tr>
            </tbody>
        </table>
        <?php finance_print_bank_strip($conn); ?>
    </section>
    <?php
    finance_print_end('Internal Use Only · Generated for district finance oversight');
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
    <title>Finance status</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('chart-column', 'ks-icon', 20); ?> Current financial status</h2>
            <p class="lede">As-at snapshot for DC / board packs.</p>
        </div>
        <div class="ks-page-actions">
            <a class="btn btn-secondary" href="?export=csv"><?php echo ks_icon('file-spreadsheet', 'ks-icon', 16); ?> CSV</a>
            <a class="btn btn-secondary" href="?print=1" target="_blank"><?php echo ks_icon('printer', 'ks-icon', 16); ?> Print / PDF</a>
        </div>
    </div>
    <div class="ks-sheet">
        <table class="table table-sm">
            <?php foreach ($summary as $k => $v):
                $label = $labels[$k] ?? str_replace('_', ' ', $k);
                $moneyKeys = ['cash', 'bank', 'due_to_nhq', 'headroom', 'collected', 'remitted', 'outstanding'];
                ?>
                <tr>
                    <th><?php echo h($label); ?></th>
                    <td<?php echo in_array($k, $moneyKeys, true) ? ' class="finance-amount"' : ''; ?>><?php echo in_array($k, $moneyKeys, true) ? h(finance_lkr($v)) : h((string) $v); ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        <p class="hint">FY in view: <?php echo h($fy); ?>.</p>
        <h3>Asset schedule</h3>
        <table class="table table-sm">
            <tbody>
            <?php foreach (finance_bank_accounts($conn, 'district', false) as $b): ?>
                <tr><th><?php echo h(finance_bank_kind_label((string) $b['account_kind']) . ' — ' . finance_bank_label($b) . ((int) $b['is_primary'] === 1 ? ' (primary)' : '')); ?></th><td class="finance-amount"><?php echo h(finance_lkr(finance_bank_balance_of($conn, $b))); ?></td></tr>
            <?php endforeach; ?>
            <tr><th>Shop cash</th><td class="finance-amount"><?php echo h(finance_lkr(finance_coa_signed_balance($conn, '1050', date('Y-m-d'), false))); ?></td></tr>
            <tr><th>Shop bank</th><td class="finance-amount"><?php echo h(finance_lkr(finance_coa_signed_balance($conn, '1150', date('Y-m-d'), false))); ?></td></tr>
            <tr><th>Shop inventory</th><td class="finance-amount"><?php echo h(finance_lkr(finance_coa_signed_balance($conn, '1250', date('Y-m-d'), false))); ?></td></tr>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
