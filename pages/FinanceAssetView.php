<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_inventory_schema($conn);

$flash = flash_pull();
$error = '';
$id = request_int('id', 0, 'GET');
if ($id <= 0) {
    $id = request_int('id', 0);
}
$asset = $id > 0 ? finance_fixed_asset_get($conn, $id) : null;
if (!$asset) {
    flash_set('error', 'Asset not found.');
    header('Location: FinanceAssets.php');
    exit();
}

$canAct = finance_can_stock($conn);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAct) {
    $guardError = null;
    if (!form_guard('finance-asset-view', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $proceeds = finance_parse_money_input(request_string('proceeds', 20), true, 0.0);
        $result = finance_fixed_asset_dispose(
            $conn,
            $id,
            request_string('dispose_date', 12) ?: date('Y-m-d'),
            (float) ($proceeds ?? 0),
            request_string('proceeds_coa', 20) ?: '1010',
            request_string('memo', 255)
        );
        if (!empty($result['ok'])) {
            flash_set('success', 'Asset disposed.');
            header('Location: FinanceAssetView.php?id=' . $id);
            exit();
        }
        $error = $result['error'] ?? 'Disposal failed.';
        $asset = finance_fixed_asset_get($conn, $id) ?: $asset;
    }
}

$monthly = finance_asset_monthly_depr($asset);
$deprLines = [];
$dr = @$conn->query(
    'SELECT l.*, r.period_label FROM finance_asset_depr_line l
     INNER JOIN finance_asset_depr_run r ON r.id = l.run_id
     WHERE l.asset_id = ' . (int) $id . ' ORDER BY l.id DESC LIMIT 24'
);
while ($dr && ($row = $dr->fetch_assoc())) {
    $deprLines[] = $row;
}
if ($dr) {
    $dr->free();
}
$revals = [];
$rr = @$conn->query('SELECT * FROM finance_asset_revaluation WHERE asset_id = ' . (int) $id . ' ORDER BY id DESC LIMIT 20');
while ($rr && ($row = $rr->fetch_assoc())) {
    $revals[] = $row;
}
if ($rr) {
    $rr->free();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo h($asset['asset_no']); ?></title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Assets</p>
            <h1><?php echo ks_icon('building', 'ks-icon', 26); ?> <?php echo h($asset['asset_no']); ?></h1>
            <p class="lede"><?php echo h($asset['name']); ?></p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Status</span><strong><?php echo h($asset['status']); ?></strong></div>
            <div><span class="finance-meta-label">Carrying</span><strong><?php echo h(finance_lkr($asset['carrying_amount'])); ?></strong></div>
            <div><span class="finance-meta-label">Monthly depr</span><strong><?php echo h(finance_lkr($monthly)); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/AssetsSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <div class="mb-2 d-flex flex-wrap gap-2">
        <a class="btn btn-secondary" href="FinanceAssets.php">Back to register</a>
        <?php if (!empty($asset['revaluation_model'])): ?>
            <a class="btn btn-secondary" href="FinanceAssetRevaluation.php?asset_id=<?php echo (int) $id; ?>">Revalue</a>
        <?php endif; ?>
    </div>

    <div class="dash-kpi-row finance-kpi-row" style="margin-bottom:1.35rem;">
        <article class="dash-kpi finance-kpi"><div class="finance-kpi-top"><span class="dash-kpi-label">Cost</span></div>
            <strong class="dash-kpi-value finance-amount"><?php echo h(finance_lkr($asset['cost'])); ?></strong></article>
        <article class="dash-kpi finance-kpi"><div class="finance-kpi-top"><span class="dash-kpi-label">Accum. depr</span></div>
            <strong class="dash-kpi-value finance-amount"><?php echo h(finance_lkr($asset['accum_depr'])); ?></strong></article>
        <article class="dash-kpi finance-kpi is-primary"><div class="finance-kpi-top"><span class="dash-kpi-label">Carrying amount</span></div>
            <strong class="dash-kpi-value finance-amount"><?php echo h(finance_lkr($asset['carrying_amount'])); ?></strong></article>
        <article class="dash-kpi finance-kpi"><div class="finance-kpi-top"><span class="dash-kpi-label">Life</span></div>
            <strong class="dash-kpi-value"><?php echo (int) $asset['useful_life_months']; ?> mo</strong>
            <span class="dash-kpi-meta"><?php echo h($asset['method']); ?></span></article>
    </div>

    <div class="ks-sheet mb-3">
        <h3 style="margin-top:0;">Details</h3>
        <dl class="row mb-0">
            <dt class="col-sm-3">Category</dt><dd class="col-sm-9"><?php echo h($asset['category_name'] ?? '—'); ?></dd>
            <dt class="col-sm-3">Purchase date</dt><dd class="col-sm-9"><?php echo h($asset['purchase_date']); ?></dd>
            <dt class="col-sm-3">Residual</dt><dd class="col-sm-9"><?php echo h(finance_lkr($asset['residual'])); ?></dd>
            <dt class="col-sm-3">Revaluation model</dt><dd class="col-sm-9"><?php echo !empty($asset['revaluation_model']) ? 'Yes' : 'No'; ?></dd>
            <dt class="col-sm-3">Memo</dt><dd class="col-sm-9"><?php echo h($asset['memo'] ?? ''); ?></dd>
            <?php if (($asset['status'] ?? '') === 'disposed'): ?>
            <dt class="col-sm-3">Disposed on</dt><dd class="col-sm-9"><?php echo h($asset['disposed_on'] ?? ''); ?></dd>
            <dt class="col-sm-3">Proceeds</dt><dd class="col-sm-9"><?php echo h(finance_lkr($asset['dispose_proceeds'] ?? 0)); ?></dd>
            <?php endif; ?>
        </dl>
    </div>

    <?php if ($canAct && ($asset['status'] ?? '') === 'active'): ?>
    <form method="post" class="ks-sheet mb-3" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <h3 style="margin-top:0;">Dispose asset</h3>
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label" for="dispose_date">Date</label>
                <input type="date" class="form-control" id="dispose_date" name="dispose_date" value="<?php echo h(date('Y-m-d')); ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="proceeds">Proceeds</label>
                <input class="form-control finance-money-input" id="proceeds" name="proceeds" data-finance-money value="0">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="proceeds_coa">Proceeds COA</label>
                <input class="form-control" id="proceeds_coa" name="proceeds_coa" value="1010" maxlength="20">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="memo">Memo</label>
                <input class="form-control" id="memo" name="memo" maxlength="255">
            </div>
        </div>
        <button class="btn btn-primary mt-3" type="submit" data-ks-confirm="Dispose this asset?" data-ks-confirm-detail="Disposal posts to the ledger and ends depreciation for this asset." data-ks-confirm-danger="1">Post disposal</button>
    </form>
    <?php endif; ?>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="ks-sheet">
                <h3 style="margin-top:0;">Depreciation history</h3>
                <table class="table table-sm mb-0">
                    <thead><tr><th>Period</th><th class="finance-amount">Amount</th><th class="finance-amount">After</th></tr></thead>
                    <tbody>
                    <?php foreach ($deprLines as $d): ?>
                        <tr>
                            <td><?php echo h($d['period_label']); ?></td>
                            <td class="finance-amount"><?php echo h(finance_lkr($d['amount'])); ?></td>
                            <td class="finance-amount"><?php echo h(finance_lkr($d['carrying_after'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$deprLines): ?><tr><td colspan="3" class="hint">None yet.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="ks-sheet">
                <h3 style="margin-top:0;">Revaluations</h3>
                <table class="table table-sm mb-0">
                    <thead><tr><th>Date</th><th class="finance-amount">Fair value</th><th class="finance-amount">Surplus/(deficit)</th></tr></thead>
                    <tbody>
                    <?php foreach ($revals as $rv): ?>
                        <tr>
                            <td><?php echo h($rv['reval_date'] ?? $rv['revaluation_date'] ?? ''); ?></td>
                            <td class="finance-amount"><?php echo h(finance_lkr($rv['fair_value'] ?? 0)); ?></td>
                            <td class="finance-amount"><?php echo h(finance_lkr($rv['surplus_deficit'] ?? 0)); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$revals): ?><tr><td colspan="3" class="hint">None yet.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_finance_scripts('../'); ?>
</body>
</html>
