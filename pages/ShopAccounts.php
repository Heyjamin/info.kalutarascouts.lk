<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_shop_schema($conn);
ensure_finance_coa_schema($conn);

$flash = flash_pull();
$error = '';
$asAt = request_string('as_at', 12, 'GET') ?: date('Y-m-d');
if (!valid_date($asAt)) {
    $asAt = date('Y-m-d');
}

$tb = finance_coa_trial_balance($conn, $asAt);
$shopCodes = ['1050', '1150', '1250', '4200', '5200', '5210'];
$byCode = [];
foreach ($tb as $r) {
    $byCode[$r['code']] = $r;
}

$kpis = [
    ['code' => '1050', 'label' => 'Shop cash', 'icon' => 'wallet'],
    ['code' => '1150', 'label' => 'Shop bank', 'icon' => 'landmark'],
    ['code' => '1250', 'label' => 'Shop inventory', 'icon' => 'package'],
    ['code' => '4200', 'label' => 'Shop sales (Cr)', 'icon' => 'trending-up'],
    ['code' => '5200', 'label' => 'COGS (Dr)', 'icon' => 'arrow-down'],
    ['code' => '5210', 'label' => 'Shop expenses', 'icon' => 'receipt'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shop Accounts</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Shop</p>
            <h1><?php echo ks_icon('book', 'ks-icon', 26); ?> Shop COA balances</h1>
            <p class="lede">Key shop chart-of-accounts balances as at a chosen date.</p>
        </div>
        <div class="finance-hero-meta finance-hero-meta--1">
            <div><span class="finance-meta-label">As at</span><strong><?php echo h($asAt); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ShopSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <form method="get" class="ks-sheet mb-3">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="as_at">As at</label>
                <input type="date" class="form-control" id="as_at" name="as_at" value="<?php echo h($asAt); ?>">
            </div>
            <div class="col-md-3">
                <button class="btn btn-primary" type="submit">Refresh</button>
            </div>
        </div>
    </form>

    <div class="dash-kpi-row finance-kpi-row finance-kpi-row--auto">
        <?php foreach ($kpis as $k): ?>
            <?php
            $row = $byCode[$k['code']] ?? null;
            $bal = $row ? (float) $row['balance'] : 0.0;
            // For credit-normal sales show credit magnitude as positive activity
            if ($k['code'] === '4200' && $row) {
                $bal = (float) $row['credit'] - (float) $row['debit'];
            }
            ?>
            <article class="dash-kpi finance-kpi">
                <div class="finance-kpi-top">
                    <span class="finance-kpi-icon" aria-hidden="true"><?php echo ks_icon($k['icon'], 'ks-icon', 18); ?></span>
                    <span class="dash-kpi-label"><?php echo h($k['label']); ?></span>
                </div>
                <strong class="dash-kpi-value finance-amount"><?php echo h(finance_lkr($bal)); ?></strong>
                <span class="dash-kpi-meta"><?php echo h($k['code']); ?><?php echo $row ? ' · ' . h($row['name']) : ''; ?></span>
            </article>
        <?php endforeach; ?>
    </div>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0">
            <thead>
                <tr><th>Code</th><th>Name</th><th class="finance-amount">Debit</th><th class="finance-amount">Credit</th><th class="finance-amount">Balance</th></tr>
            </thead>
            <tbody>
            <?php foreach ($shopCodes as $code): ?>
                <?php $r = $byCode[$code] ?? null; ?>
                <tr>
                    <td><?php echo h($code); ?></td>
                    <td><?php echo h($r['name'] ?? '—'); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($r['debit'] ?? 0)); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($r['credit'] ?? 0)); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($r['balance'] ?? 0)); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_finance_scripts('../'); ?>
</body>
</html>
