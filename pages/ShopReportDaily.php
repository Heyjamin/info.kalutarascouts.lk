<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_shop_schema($conn);

$flash = flash_pull();
$error = '';
$date = request_string('business_date', 12, 'GET') ?: date('Y-m-d');
if (!valid_date($date)) {
    $date = date('Y-m-d');
    $error = 'Invalid date; using today.';
}
$rep = shop_report_daily_sales($conn, $date);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daily Sales</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Shop reports</p>
            <h1><?php echo ks_icon('calendar', 'ks-icon', 26); ?> Daily sales</h1>
            <p class="lede">Posted sales for a business date by tender.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Date</span><strong><?php echo h($date); ?></strong></div>
            <div><span class="finance-meta-label">Bills</span><strong><?php echo (int) $rep['bill_count']; ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ShopSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <form method="get" class="ks-sheet mb-3">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="business_date">Business date</label>
                <input type="date" class="form-control" id="business_date" name="business_date" value="<?php echo h($date); ?>">
            </div>
            <div class="col-md-3"><button class="btn btn-primary" type="submit">Run</button></div>
        </div>
    </form>

    <div class="dash-kpi-row finance-kpi-row" style="margin-bottom:1.35rem;">
        <article class="dash-kpi finance-kpi is-primary"><div class="finance-kpi-top"><span class="dash-kpi-label">Net sales</span></div>
            <strong class="dash-kpi-value finance-amount"><?php echo h(finance_lkr($rep['net'])); ?></strong></article>
        <article class="dash-kpi finance-kpi"><div class="finance-kpi-top"><span class="dash-kpi-label">Cash</span></div>
            <strong class="dash-kpi-value finance-amount"><?php echo h(finance_lkr($rep['cash'])); ?></strong></article>
        <article class="dash-kpi finance-kpi"><div class="finance-kpi-top"><span class="dash-kpi-label">Shop bank</span></div>
            <strong class="dash-kpi-value finance-amount"><?php echo h(finance_lkr($rep['shop_bank'])); ?></strong></article>
        <article class="dash-kpi finance-kpi"><div class="finance-kpi-top"><span class="dash-kpi-label">Cheque</span></div>
            <strong class="dash-kpi-value finance-amount"><?php echo h(finance_lkr($rep['cheque'])); ?></strong></article>
        <article class="dash-kpi finance-kpi"><div class="finance-kpi-top"><span class="dash-kpi-label">COGS</span></div>
            <strong class="dash-kpi-value finance-amount"><?php echo h(finance_lkr($rep['cogs'])); ?></strong></article>
        <article class="dash-kpi finance-kpi is-ok"><div class="finance-kpi-top"><span class="dash-kpi-label">Gross margin</span></div>
            <strong class="dash-kpi-value finance-amount"><?php echo h(finance_lkr($rep['gross_margin'] ?? 0)); ?></strong></article>
    </div>

    <div class="ks-sheet">
        <dl class="row mb-0">
            <dt class="col-sm-3">Gross</dt><dd class="col-sm-9 finance-amount"><?php echo h(finance_lkr($rep['gross'])); ?></dd>
            <dt class="col-sm-3">Discounts</dt><dd class="col-sm-9 finance-amount"><?php echo h(finance_lkr($rep['discounts'])); ?></dd>
            <dt class="col-sm-3">Void bills</dt><dd class="col-sm-9"><?php echo (int) $rep['void_count']; ?></dd>
        </dl>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
