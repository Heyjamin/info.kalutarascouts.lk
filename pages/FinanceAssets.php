<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_inventory_schema($conn);

$flash = flash_pull();
$error = '';
$canAct = finance_can_stock($conn);
$categories = finance_fixed_asset_categories($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAct) {
    $guardError = null;
    if (!form_guard('finance-assets', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $cost = finance_parse_money_input(request_string('cost', 20), false);
        $result = finance_fixed_asset_create($conn, [
            'name' => request_string('name', 200),
            'purchase_date' => request_string('purchase_date', 12) ?: date('Y-m-d'),
            'cost' => (float) ($cost ?? 0),
            'residual' => (float) (finance_parse_money_input(request_string('residual', 20), true, 0.0) ?? 0),
            'useful_life_months' => request_int('useful_life_months', 60),
            'method' => request_enum('method', ['straight_line', 'reducing_balance'], 'straight_line'),
            'revaluation_model' => request_string('revaluation_model', 5) === '1' ? 1 : 0,
            'category_id' => request_int('category_id', 0) ?: null,
            'memo' => request_string('memo', 255),
            'post_purchase_je' => request_string('post_purchase_je', 5) === '1' ? 1 : 0,
            'credit_coa' => request_string('credit_coa', 20) ?: '1290',
        ]);
        if (!empty($result['ok'])) {
            flash_set('success', 'Asset ' . ($result['asset_no'] ?? '') . ' created.');
            header('Location: FinanceAssetView.php?id=' . (int) $result['id']);
            exit();
        }
        $error = $result['error'] ?? 'Could not create asset.';
    }
}

$status = request_string('status', 20, 'GET');
if ($status === '') {
    $status = 'active';
}
$assets = finance_fixed_asset_list($conn, $status === 'all' ? null : $status);
$totalCarrying = 0.0;
foreach ($assets as $a) {
    $totalCarrying = round($totalCarrying + (float) $a['carrying_amount'], 2);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fixed Assets</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Assets</p>
            <h1><?php echo ks_icon('building', 'ks-icon', 26); ?> Fixed asset register</h1>
            <p class="lede">Create and review district fixed assets for depreciation and revaluation.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Assets</span><strong><?php echo count($assets); ?></strong></div>
            <div><span class="finance-meta-label">Carrying</span><strong><?php echo h(finance_lkr($totalCarrying)); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <div class="mb-2 d-flex flex-wrap gap-2">
        <a class="btn btn-sm btn-secondary" href="FinanceAssetDepreciation.php">Depreciation</a>
        <a class="btn btn-sm btn-secondary" href="FinanceAssetRevaluation.php">Revaluation</a>
    </div>

    <?php if ($canAct): ?>
    <form method="post" class="ks-sheet mb-3" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <h3 style="margin-top:0;">Register asset</h3>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="name">Name</label>
                <input class="form-control" id="name" name="name" required maxlength="200">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="purchase_date">Purchase date</label>
                <input type="date" class="form-control" id="purchase_date" name="purchase_date" value="<?php echo h(date('Y-m-d')); ?>" required>
            </div>
            <div class="col-md-3 finance-money-field">
                <label class="form-label" for="cost">Cost</label>
                <input class="form-control finance-money-input" id="cost" name="cost" data-finance-money data-money-positive="1" required>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="residual">Residual</label>
                <input class="form-control finance-money-input" id="residual" name="residual" data-finance-money value="0">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="useful_life_months">Life (months)</label>
                <input type="number" class="form-control" id="useful_life_months" name="useful_life_months" value="60" min="1">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="method">Method</label>
                <select class="form-select" id="method" name="method" data-no-search="1">
                    <option value="straight_line">Straight line</option>
                    <option value="reducing_balance">Reducing balance</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="category_id">Category</label>
                <select class="form-select" id="category_id" name="category_id" data-no-search="1">
                    <option value="">—</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>"><?php echo h($c['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="memo">Memo</label>
                <input class="form-control" id="memo" name="memo" maxlength="255">
            </div>
            <div class="col-md-6 d-flex flex-wrap gap-3 align-items-end">
                <label class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="revaluation_model" value="1">
                    <span class="form-check-label">Revaluation model</span>
                </label>
                <label class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="post_purchase_je" value="1" checked>
                    <span class="form-check-label">Post purchase journal</span>
                </label>
            </div>
        </div>
        <button class="btn btn-primary mt-3" type="submit">Create asset</button>
    </form>
    <?php endif; ?>

    <form method="get" class="mb-2">
        <select class="form-select" style="max-width:12rem" name="status" data-no-search="1" onchange="this.form.submit()">
            <option value="active" <?php echo $status === 'active' ? 'selected' : ''; ?>>Active</option>
            <option value="disposed" <?php echo $status === 'disposed' ? 'selected' : ''; ?>>Disposed</option>
            <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>All</option>
        </select>
    </form>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-page-length="25" data-export-title="Fixed Assets">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Name</th>
                    <th>Category</th>
                    <th>Purchased</th>
                    <th class="finance-amount">Cost</th>
                    <th class="finance-amount">Accum</th>
                    <th class="finance-amount">Carrying</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($assets as $a): ?>
                <tr>
                    <td><?php echo h($a['asset_no']); ?></td>
                    <td><?php echo h($a['name']); ?></td>
                    <td><?php echo h($a['category_name'] ?? ''); ?></td>
                    <td><?php echo h($a['purchase_date']); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($a['cost'])); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($a['accum_depr'])); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($a['carrying_amount'])); ?></td>
                    <td><?php echo h($a['status']); ?></td>
                    <td><a class="btn btn-sm btn-secondary" href="FinanceAssetView.php?id=<?php echo (int) $a['id']; ?>">View</a></td>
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
