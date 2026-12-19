<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_shop_schema($conn);

$flash = flash_pull();
$error = '';
$from = request_string('from', 12, 'GET') ?: date('Y-m-01');
$to = request_string('to', 12, 'GET') ?: date('Y-m-d');
if (!valid_date($from) || !valid_date($to)) {
    $from = date('Y-m-01');
    $to = date('Y-m-d');
    $error = 'Invalid range; using current month to date.';
}
$pl = shop_report_pl($conn, $from, $to);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shop P&amp;L</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Shop reports</p>
            <h1><?php echo ks_icon('trending-up', 'ks-icon', 26); ?> Profit &amp; loss</h1>
            <p class="lede">Shop sales, cost of goods sold, and shop expenses<?php $plBank = finance_bank_shop($conn); if ($plBank && trim((string) $plBank['bank_name']) !== ''): ?> · bank <?php echo h(finance_bank_label($plBank)); ?><?php endif; ?>.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">From</span><strong><?php echo h($from); ?></strong></div>
            <div><span class="finance-meta-label">To</span><strong><?php echo h($to); ?></strong></div>
            <div><span class="finance-meta-label">Net result</span><strong><?php echo h(finance_lkr($pl['net_result'])); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ShopSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <form method="get" class="ks-sheet mb-3">
        <div class="row g-3 align-items-end">
            <div class="col-md-3"><label class="form-label" for="from">From</label><input type="date" class="form-control" id="from" name="from" value="<?php echo h($from); ?>"></div>
            <div class="col-md-3"><label class="form-label" for="to">To</label><input type="date" class="form-control" id="to" name="to" value="<?php echo h($to); ?>"></div>
            <div class="col-md-3"><button class="btn btn-primary" type="submit">Run</button></div>
        </div>
    </form>

    <div class="ks-sheet">
        <table class="table mb-0">
            <tbody>
                <tr><td>Sales gross</td><td class="finance-amount"><?php echo h(finance_lkr($pl['sales_gross'])); ?></td></tr>
                <tr><td>Discounts</td><td class="finance-amount"><?php echo h(finance_lkr($pl['discounts'])); ?></td></tr>
                <tr><td><strong>Sales net</strong></td><td class="finance-amount"><strong><?php echo h(finance_lkr($pl['sales_net'])); ?></strong></td></tr>
                <tr><td>COGS</td><td class="finance-amount"><?php echo h(finance_lkr($pl['cogs'])); ?></td></tr>
                <tr><td><strong>Gross profit</strong></td><td class="finance-amount"><strong><?php echo h(finance_lkr($pl['gross_profit'])); ?></strong></td></tr>
                <tr><td>Operating expense (5210)</td><td class="finance-amount"><?php echo h(finance_lkr($pl['operating_expense'])); ?></td></tr>
                <tr><td><strong>Net result</strong></td><td class="finance-amount"><strong><?php echo h(finance_lkr($pl['net_result'])); ?></strong></td></tr>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
