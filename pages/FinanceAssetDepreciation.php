<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_inventory_schema($conn);

$flash = flash_pull();
$error = '';
$canAct = finance_can_stock($conn) || (function_exists('role_is_admin') && role_is_admin(app_role()));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAct) {
    $guardError = null;
    if (!form_guard('finance-asset-depr', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $period = request_string('period_label', 7);
        $runDate = request_string('run_date', 12);
        $result = finance_asset_depr_run_period($conn, $period, $runDate !== '' ? $runDate : null);
        if (!empty($result['ok'])) {
            flash_set('success', 'Depreciation posted for ' . $period . ': ' . finance_lkr($result['total'] ?? 0));
            header('Location: FinanceAssetDepreciation.php');
            exit();
        }
        $error = $result['error'] ?? 'Depreciation run failed.';
    }
}

$runs = [];
$rr = @$conn->query('SELECT * FROM finance_asset_depr_run ORDER BY id DESC LIMIT 36');
while ($rr && ($row = $rr->fetch_assoc())) {
    $runs[] = $row;
}
if ($rr) {
    $rr->free();
}
$assets = finance_fixed_asset_list($conn, 'active');
$previewTotal = 0.0;
foreach ($assets as $a) {
    $previewTotal = round($previewTotal + finance_asset_monthly_depr($a), 2);
}
$defaultPeriod = date('Y-m', strtotime('first day of last month'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Asset Depreciation</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Assets</p>
            <h1><?php echo ks_icon('calendar-clock', 'ks-icon', 26); ?> Depreciation</h1>
            <p class="lede">Run monthly depreciation (Dr 5300 / Cr 1590) for active fixed assets.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Active assets</span><strong><?php echo count($assets); ?></strong></div>
            <div><span class="finance-meta-label">Est. monthly</span><strong><?php echo h(finance_lkr($previewTotal)); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/AssetsSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>
    <?php render_finance_capability_notice($canAct, 'Stock (inventory & fixed assets)'); ?>

    <?php if ($canAct): ?>
    <form method="post" class="ks-sheet mb-3" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <h3 style="margin-top:0;">Run period</h3>
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="period_label">Period (YYYY-MM)</label>
                <input class="form-control" id="period_label" name="period_label" pattern="\d{4}-\d{2}" value="<?php echo h($defaultPeriod); ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="run_date">Run date</label>
                <input type="date" class="form-control" id="run_date" name="run_date" value="">
                <p class="hint mb-0">Blank = period end date</p>
            </div>
            <div class="col-md-3">
                <button class="btn btn-primary" type="submit" data-ks-confirm="Post depreciation for this period?" data-ks-confirm-detail="Depreciation journals will post for active assets in this period.">Post depreciation</button>
            </div>
        </div>
    </form>
    <?php endif; ?>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-page-length="25" data-order-col="0" data-order-dir="desc">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Period</th>
                    <th>Run date</th>
                    <th class="finance-amount">Total</th>
                    <th>Journal</th>
                    <th>Status</th>
                    <th>By</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($runs as $r): ?>
                <tr>
                    <td><?php echo (int) $r['id']; ?></td>
                    <td><?php echo h($r['period_label']); ?></td>
                    <td><?php echo h($r['run_date']); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($r['total_amount'])); ?></td>
                    <td><?php echo (int) ($r['journal_id'] ?? 0); ?></td>
                    <td><?php echo h($r['status']); ?></td>
                    <td><?php echo h($r['recorded_by']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_finance_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
</body>
</html>
