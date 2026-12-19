<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_shop_schema($conn);
ensure_finance_coa_schema($conn);

$flash = flash_pull();
$error = '';
$canEditShopBank = finance_can_shop_supervisor($conn) || role_is_admin(app_role());
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEditShopBank) {
    $guardError = null;
    if (!form_guard('shop-bank', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $saved = finance_bank_save_shop($conn, [
            'bank_name' => request_string('bank_name', 120),
            'branch_name' => request_string('branch_name', 120),
            'account_name' => request_string('account_name', 150),
            'account_number' => request_string('account_number', 80),
            'notes' => request_string('notes', 255),
        ]);
        if (!empty($saved['ok'])) {
            flash_set('success', 'Shop bank account saved.');
            header('Location: ShopAccounts.php');
            exit();
        }
        $error = $saved['error'] ?? 'Could not save the shop bank account.';
    }
}
$shopBank = finance_bank_shop($conn);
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
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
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

    <?php
    $shopCash = (float) (($byCode['1050']['balance'] ?? 0));
    $shopBankBal = (float) (($byCode['1150']['balance'] ?? 0));
    $shopStock = (float) (($byCode['1250']['balance'] ?? 0));
    $shopFund = round($shopCash + $shopBankBal + $shopStock, 2);
    ?>
    <div class="ks-sheet mb-3">
        <h3 style="margin-top:0;">Statement of shop assets</h3>
        <p class="hint">Shop cash, shop bank, and shop inventory are assets of the Scout Shop fund. They stay off the district Bank Balance card.</p>
        <table class="table table-sm">
            <tr><td>Shop cash</td><td class="finance-amount"><?php echo h(finance_lkr($shopCash)); ?></td></tr>
            <tr><td>Shop bank<?php if ($shopBank): ?> — <?php echo h(finance_bank_label($shopBank)); ?><?php endif; ?></td><td class="finance-amount"><?php echo h(finance_lkr($shopBankBal)); ?></td></tr>
            <tr><td>Shop inventory</td><td class="finance-amount"><?php echo h(finance_lkr($shopStock)); ?></td></tr>
            <tr><th>Scout Shop fund</th><th class="finance-amount"><?php echo h(finance_lkr($shopFund)); ?></th></tr>
        </table>
        <p><a href="ShopBankStatement.php">Shop bank ledger</a></p>
        <?php if ($canEditShopBank): ?>
        <form method="post" class="row g-3">
            <?php echo csrf_field(); ?>
            <div class="col-md-4"><label class="form-label" for="bank_name">Bank</label><input class="form-control" id="bank_name" name="bank_name" required maxlength="120" value="<?php echo h((string) ($shopBank['bank_name'] ?? '')); ?>"></div>
            <div class="col-md-4"><label class="form-label" for="branch_name">Branch</label><input class="form-control" id="branch_name" name="branch_name" maxlength="120" value="<?php echo h((string) ($shopBank['branch_name'] ?? '')); ?>"></div>
            <div class="col-md-4"><label class="form-label" for="account_name">Account name</label><input class="form-control" id="account_name" name="account_name" required maxlength="150" value="<?php echo h((string) ($shopBank['account_name'] ?? '')); ?>"></div>
            <div class="col-md-4"><label class="form-label" for="account_number">Account number</label><input class="form-control" id="account_number" name="account_number" required maxlength="80" value="<?php echo h((string) ($shopBank['account_number'] ?? '')); ?>"></div>
            <div class="col-md-8"><label class="form-label" for="notes">Notes</label><input class="form-control" id="notes" name="notes" maxlength="255" value="<?php echo h((string) ($shopBank['notes'] ?? '')); ?>"></div>
            <div class="col-12"><button class="btn btn-primary" type="submit">Save shop bank</button></div>
        </form>
        <?php endif; ?>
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
