<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);

$fy = request_string('fy', 20) ?: finance_fy_label_for_date($conn, date('Y-m-d'));
$export = request_enum('export', ['', 'csv'], '');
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
    fputcsv($out, ['bank', 'nhq', $report['nhq']]);
    foreach ($vouchers as $v) {
        fputcsv($out, ['voucher', $v['voucher_no'], $v['amount']]);
    }
    fclose($out);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Annual finance FY <?php echo h($fy); ?></title>
    <?php if (!$print) {
        portal_styles('../');
    } else {
        echo '<style>body{font-family:Georgia,serif;margin:24px} table{border-collapse:collapse;width:100%} td,th{border-bottom:1px solid #ccc;padding:.4rem;text-align:left}@media print{.no-print{display:none}}</style>';
    } ?>
</head>
<body class="<?php echo $print ? '' : 'is-staff'; ?>">
<?php if (!$print) {
    include '../components/HeaderNav.php';
} ?>
<div class="container my-4">
    <?php if (!$print): ?>
    <div class="ks-page-head">
        <div>
            <h2>Annual finance report</h2>
            <p class="lede">FY <?php echo h($fy); ?> (<?php echo h($dates['start']); ?> to <?php echo h($dates['end']); ?>)</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <form method="get" class="d-flex gap-2">
                <input class="form-control" name="fy" value="<?php echo h($fy); ?>" style="max-width:8rem">
                <button class="btn btn-secondary" type="submit">Open</button>
            </form>
            <a class="btn btn-secondary" href="?fy=<?php echo urlencode($fy); ?>&export=csv">CSV</a>
            <a class="btn btn-secondary" href="?fy=<?php echo urlencode($fy); ?>&print=1" target="_blank">Print / PDF</a>
            <a class="btn btn-secondary" href="Finance.php">Finance</a>
        </div>
    </div>
    <?php else: ?>
        <p class="no-print"><button onclick="window.print()">Print</button></p>
        <h1>Annual finance report — FY <?php echo h($fy); ?></h1>
        <p><?php echo h($dates['start']); ?> to <?php echo h($dates['end']); ?></p>
    <?php endif; ?>

    <div class="<?php echo $print ? '' : 'ks-sheet mb-3'; ?>">
        <h3>Receipts by type</h3>
        <table class="table table-sm">
            <?php foreach ($report['income'] as $k => $v): ?>
                <tr><td><?php echo h($k); ?></td><td>Rs. <?php echo h(finance_money($v)); ?></td></tr>
            <?php endforeach; ?>
        </table>
        <h3>Bank movements</h3>
        <table class="table table-sm">
            <tr><td>Deposits from cash</td><td>Rs. <?php echo h(finance_money($report['deposits'])); ?></td></tr>
            <tr><td>General withdrawals</td><td>Rs. <?php echo h(finance_money($report['withdrawals'])); ?></td></tr>
            <tr><td>NHQ remittances</td><td>Rs. <?php echo h(finance_money($report['nhq'])); ?></td></tr>
        </table>
        <h3>Balances now</h3>
        <table class="table table-sm">
            <tr><td>Cash</td><td>Rs. <?php echo h(finance_money($report['balances']['cash_on_hand'])); ?></td></tr>
            <tr><td>Bank</td><td>Rs. <?php echo h(finance_money($report['balances']['bank'])); ?></td></tr>
            <tr><td>Due to NHQ</td><td>Rs. <?php echo h(finance_money($report['balances']['due_to_nhq'])); ?></td></tr>
        </table>
        <h3>Payment voucher register</h3>
        <table class="table table-sm">
            <thead><tr><th>No.</th><th>Date</th><th>Payee</th><th>Type</th><th>Amount</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($vouchers as $v): ?>
                <tr>
                    <td><?php echo h($v['voucher_no']); ?></td>
                    <td><?php echo h($v['voucher_date']); ?></td>
                    <td><?php echo h($v['payee_name']); ?></td>
                    <td><?php echo h($v['purpose_type']); ?></td>
                    <td>Rs. <?php echo h(finance_money($v['amount'])); ?></td>
                    <td><?php echo h($v['status']); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$vouchers): ?><tr><td colspan="6">No vouchers in this FY.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php if (!$print) {
    include '../components/Footer.php';
    portal_scripts('../');
} ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
