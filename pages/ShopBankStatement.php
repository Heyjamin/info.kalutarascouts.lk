<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);

$fromRaw = request_string('from', 10, 'GET');
$toRaw = request_string('to', 10, 'GET');
$from = valid_date($fromRaw) ? $fromRaw : date('Y-m-01');
$to = valid_date($toRaw) ? $toRaw : date('Y-m-d');
if ($to < $from) {
    $to = $from;
}
$shop = finance_bank_shop($conn);
$opening = finance_coa_signed_balance($conn, '1150', $from, true);
$rows = finance_shop_bank_statement($conn, $from, $to);
$closing = $opening;
foreach ($rows as $row) {
    $closing = (float) $row['balance'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shop bank statement</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Shop</p>
            <h1><?php echo ks_icon('landmark', 'ks-icon', 26); ?> Shop bank ledger</h1>
            <p class="lede"><?php echo h($shop ? finance_bank_label($shop) : 'Shop bank'); ?> · <?php echo h($from); ?> to <?php echo h($to); ?>. Brought forward <?php echo h(finance_lkr($opening)); ?> · carried forward <?php echo h(finance_lkr($closing)); ?>.</p>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ShopSubNav.php'; ?>
    <form method="get" class="ks-sheet mb-3 row g-3 align-items-end">
        <div class="col-md-3"><label class="form-label" for="from">From</label><input type="date" class="form-control" id="from" name="from" value="<?php echo h($from); ?>"></div>
        <div class="col-md-3"><label class="form-label" for="to">To</label><input type="date" class="form-control" id="to" name="to" value="<?php echo h($to); ?>"></div>
        <div class="col-md-3"><button class="btn btn-primary" type="submit">Show</button></div>
    </form>
    <div class="ks-sheet p-0">
        <table class="table table-sm mb-0">
            <thead><tr><th>Date</th><th>Reference</th><th>Particulars</th><th class="text-end">Debit</th><th class="text-end">Credit</th><th class="text-end">Balance</th></tr></thead>
            <tbody>
            <tr><td><?php echo h($from); ?></td><td>B/F</td><td>Opening balance brought forward</td><td></td><td></td><td class="text-end finance-amount"><?php echo h(finance_lkr($opening)); ?></td></tr>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><?php echo h($row['date']); ?></td>
                    <td><?php echo h($row['ref']); ?></td>
                    <td><?php echo h($row['particulars']); ?></td>
                    <td class="text-end finance-amount"><?php echo $row['debit'] > 0 ? h(finance_lkr($row['debit'])) : ''; ?></td>
                    <td class="text-end finance-amount"><?php echo $row['credit'] > 0 ? h(finance_lkr($row['credit'])) : ''; ?></td>
                    <td class="text-end finance-amount"><?php echo h(finance_lkr($row['balance'])); ?></td>
                </tr>
            <?php endforeach; ?>
            <tr><td><?php echo h($to); ?></td><td>C/F</td><td>Closing balance carried forward</td><td></td><td></td><td class="text-end finance-amount"><?php echo h(finance_lkr($closing)); ?></td></tr>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
