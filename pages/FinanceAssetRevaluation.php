<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_inventory_schema($conn);

$flash = flash_pull();
$error = '';
$canAct = finance_can_stock($conn) || (function_exists('role_is_admin') && role_is_admin(app_role()));
$preselect = request_int('asset_id', 0, 'GET');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAct) {
    $guardError = null;
    if (!form_guard('finance-asset-reval', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $fv = finance_parse_money_input(request_string('fair_value', 20), true);
        $result = finance_asset_revaluation_post(
            $conn,
            request_int('asset_id', 0),
            request_string('reval_date', 12) ?: date('Y-m-d'),
            (float) ($fv ?? -1),
            request_string('remarks', 255)
        );
        if (!empty($result['ok'])) {
            flash_set('success', 'Revaluation posted. Surplus/(deficit): ' . finance_lkr($result['surplus_deficit'] ?? 0));
            header('Location: FinanceAssetView.php?id=' . request_int('asset_id', 0));
            exit();
        }
        $error = $result['error'] ?? 'Revaluation failed.';
    }
}

$assets = array_values(array_filter(
    finance_fixed_asset_list($conn, 'active'),
    static fn($a) => !empty($a['revaluation_model'])
));
$recent = [];
$rr = @$conn->query(
    'SELECT r.*, a.asset_no, a.name FROM finance_asset_revaluation r
     INNER JOIN finance_fixed_asset a ON a.id = r.asset_id
     ORDER BY r.id DESC LIMIT 40'
);
while ($rr && ($row = $rr->fetch_assoc())) {
    $recent[] = $row;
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
    <title>Asset Revaluation</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Assets</p>
            <h1><?php echo ks_icon('trending-up', 'ks-icon', 26); ?> Revaluation</h1>
            <p class="lede">Post fair-value revaluations for assets on the revaluation model (surplus to 3200).</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Eligible assets</span><strong><?php echo count($assets); ?></strong></div>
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
        <h3 style="margin-top:0;">Post revaluation</h3>
        <?php if (!$assets): ?>
            <p class="hint">No active assets marked for the revaluation model. Enable the flag when registering an asset.</p>
        <?php else: ?>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="asset_id">Asset</label>
                <select class="form-select" id="asset_id" name="asset_id" required>
                    <option value="">— Choose —</option>
                    <?php foreach ($assets as $a): ?>
                        <option value="<?php echo (int) $a['id']; ?>" <?php echo $preselect === (int) $a['id'] ? 'selected' : ''; ?>
                            data-carrying="<?php echo h((string) $a['carrying_amount']); ?>">
                            <?php echo h($a['asset_no'] . ' · ' . $a['name'] . ' · carrying ' . finance_lkr($a['carrying_amount'])); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="reval_date">Date</label>
                <input type="date" class="form-control" id="reval_date" name="reval_date" value="<?php echo h(date('Y-m-d')); ?>" required>
            </div>
            <div class="col-md-3 finance-money-field">
                <label class="form-label" for="fair_value">Fair value</label>
                <input class="form-control finance-money-input" id="fair_value" name="fair_value" data-finance-money required>
            </div>
            <div class="col-12">
                <label class="form-label" for="remarks">Remarks (required)</label>
                <input class="form-control" id="remarks" name="remarks" required maxlength="255">
            </div>
        </div>
        <button class="btn btn-primary mt-3" type="submit">Post revaluation</button>
        <?php endif; ?>
    </form>
    <?php endif; ?>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-page-length="25" data-order-col="0" data-order-dir="desc">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Asset</th>
                    <th>Date</th>
                    <th class="finance-amount">Fair value</th>
                    <th class="finance-amount">Surplus/(deficit)</th>
                    <th>Remarks</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($recent as $r): ?>
                <tr>
                    <td><?php echo (int) $r['id']; ?></td>
                    <td><a href="FinanceAssetView.php?id=<?php echo (int) $r['asset_id']; ?>"><?php echo h($r['asset_no'] . ' · ' . $r['name']); ?></a></td>
                    <td><?php echo h($r['reval_date'] ?? $r['revaluation_date'] ?? ''); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($r['fair_value'] ?? 0)); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($r['surplus_deficit'] ?? 0)); ?></td>
                    <td><?php echo h($r['remarks'] ?? ''); ?></td>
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
