<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_coa_schema($conn);

$flash = flash_pull();
$error = '';
$asAt = request_string('as_at', 12, 'GET') ?: date('Y-m-d');
if (!valid_date($asAt)) {
    $asAt = date('Y-m-d');
    $error = 'Invalid as-at date; using today.';
}

$rows = finance_coa_trial_balance($conn, $asAt);
finance_report_log_write($conn, 'finance', 'trial_balance', ['as_at' => $asAt], 'screen');

$totalDr = 0.0;
$totalCr = 0.0;
foreach ($rows as $r) {
    $totalDr = round($totalDr + (float) $r['debit'], 2);
    $totalCr = round($totalCr + (float) $r['credit'], 2);
}

$logs = [];
$lr = @$conn->query("SELECT * FROM finance_report_log WHERE module='finance' AND report_key='trial_balance' ORDER BY id DESC LIMIT 20");
while ($lr && ($row = $lr->fetch_assoc())) {
    $logs[] = $row;
}
if ($lr) {
    $lr->free();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Trial Balance</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Accounting</p>
            <h1><?php echo ks_icon('scale', 'ks-icon', 26); ?> Trial Balance</h1>
            <p class="lede">As-at balances for postable COA accounts from posted journals.</p>
        </div>
        <div class="finance-hero-meta">
            <div>
                <span class="finance-meta-label">As at</span>
                <strong><?php echo h($asAt); ?></strong>
            </div>
            <div>
                <span class="finance-meta-label">Debits</span>
                <strong><?php echo h(finance_lkr($totalDr)); ?></strong>
            </div>
            <div>
                <span class="finance-meta-label">Credits</span>
                <strong><?php echo h(finance_lkr($totalCr)); ?></strong>
            </div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/AccountingSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <form method="get" class="ks-sheet mb-3">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="as_at">As at</label>
                <input type="date" class="form-control" id="as_at" name="as_at" value="<?php echo h($asAt); ?>" required>
            </div>
            <div class="col-md-3">
                <button class="btn btn-primary" type="submit">Run trial balance</button>
            </div>
        </div>
    </form>

    <div class="dash-kpi-row finance-kpi-row" style="margin-bottom:1.35rem;">
        <article class="dash-kpi finance-kpi is-primary">
            <div class="finance-kpi-top"><span class="dash-kpi-label">Total debit</span></div>
            <strong class="dash-kpi-value finance-amount"><?php echo h(finance_lkr($totalDr)); ?></strong>
        </article>
        <article class="dash-kpi finance-kpi is-ok">
            <div class="finance-kpi-top"><span class="dash-kpi-label">Total credit</span></div>
            <strong class="dash-kpi-value finance-amount"><?php echo h(finance_lkr($totalCr)); ?></strong>
        </article>
        <article class="dash-kpi finance-kpi <?php echo abs($totalDr - $totalCr) >= 0.01 ? 'is-warn' : 'is-ok'; ?>">
            <div class="finance-kpi-top"><span class="dash-kpi-label">Difference</span></div>
            <strong class="dash-kpi-value finance-amount"><?php echo h(finance_lkr($totalDr - $totalCr)); ?></strong>
            <span class="dash-kpi-meta"><?php echo abs($totalDr - $totalCr) < 0.01 ? 'Balanced' : 'Out of balance'; ?></span>
        </article>
    </div>

    <div class="ks-sheet p-0 ks-table-card mb-3">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1"
               data-export-title="Trial Balance <?php echo h($asAt); ?>" data-page-length="50">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Name</th>
                    <th>Type</th>
                    <th class="finance-amount">Debit</th>
                    <th class="finance-amount">Credit</th>
                    <th class="finance-amount">Balance (Dr−Cr)</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <?php if ((float) $r['debit'] < 0.005 && (float) $r['credit'] < 0.005) {
                    continue;
                } ?>
                <tr>
                    <td><?php echo h($r['code']); ?></td>
                    <td><?php echo h($r['name']); ?></td>
                    <td><?php echo h($r['type']); ?></td>
                    <td class="finance-amount" data-order="<?php echo h((string) $r['debit']); ?>"><?php echo h(finance_lkr($r['debit'])); ?></td>
                    <td class="finance-amount" data-order="<?php echo h((string) $r['credit']); ?>"><?php echo h(finance_lkr($r['credit'])); ?></td>
                    <td class="finance-amount" data-order="<?php echo h((string) $r['balance']); ?>"><?php echo h(finance_lkr($r['balance'])); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="ks-sheet">
        <h3 style="margin-top:0;">Report log</h3>
        <p class="hint">Recent trial balance runs recorded for audit.</p>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead><tr><th>When</th><th>By</th><th>Params</th><th>Format</th></tr></thead>
                <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?php echo h($log['generated_at'] ?? $log['created_at'] ?? ''); ?></td>
                        <td><?php echo h($log['generated_by']); ?></td>
                        <td><code><?php echo h($log['params_json']); ?></code></td>
                        <td><?php echo h($log['format']); ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$logs): ?>
                    <tr><td colspan="4" class="hint">No prior runs logged.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_finance_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
</body>
</html>
