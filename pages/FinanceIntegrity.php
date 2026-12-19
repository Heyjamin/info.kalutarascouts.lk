<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/finance_admin.php';

require_admin();
ensure_finance_schema($conn);

$flash = flash_pull();
$error = '';
$result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Your session expired. Please refresh and try again.';
    } else {
        $mode = request_enum('mode', ['scan', 'repair'], 'scan');
        $result = finance_integrity_run($conn, $mode === 'repair');
        if (empty($result['ok'])) {
            $error = (string) ($result['error'] ?? 'Integrity check failed.');
        } elseif ($mode === 'repair') {
            $n = (int) ($result['fixed_count'] ?? 0);
            flash_set('success', $n > 0
                ? 'Finance integrity repair complete: ' . $n . ' issue(s) fixed and all account balances recalculated.'
                : 'Finance integrity check complete: no issues found. All account balances verified and recalculated.');
            $flash = flash_pull();
        }
    }
} else {
    // Automatic non-destructive scan on page load so admin immediately sees ledger health
    $result = finance_integrity_run($conn, false);
}

$balances = finance_balances($conn);
$issues = is_array($result['issues'] ?? null) ? $result['issues'] : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Financial Integrity</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Administration</p>
            <h1><?php echo ks_icon('shield-check', 'ks-icon', 26); ?> Financial Integrity</h1>
            <p class="lede">Scan and repair missing or partial ledger posts. Manual SQL: <code>sql/finance_integrity_check.sql</code>, <code>sql/finance_erp_integrity_check.sql</code>, COA cutover preview/apply (ROLLBACK by default).</p>
        </div>
        <div class="finance-hero-meta">
            <div>
                <span class="finance-meta-label">Issues</span>
                <strong><?php echo count($issues); ?></strong>
            </div>
            <div>
                <span class="finance-meta-label">Mode</span>
                <strong><?php echo !empty($result['applied']) ? 'Repaired' : 'Scan'; ?></strong>
            </div>
            <div>
                <span class="finance-meta-label">Tools</span>
                <strong><a href="FinanceCoa.php">COA</a></strong>
            </div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php if ($error !== ''): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>

    <div class="fin-kpi-grid">
        <div class="fin-kpi-card is-cash"><div class="fin-kpi-label">Cash on hand</div><div class="fin-kpi-val finance-amount"><?php echo h(finance_lkr($balances['cash_on_hand'])); ?></div><div class="fin-kpi-sub">District till balance</div></div>
        <div class="fin-kpi-card is-bank"><div class="fin-kpi-label">Bank balance</div><div class="fin-kpi-val finance-amount"><?php echo h(finance_lkr($balances['bank'])); ?></div><div class="fin-kpi-sub">District bank ledger</div></div>
        <div class="fin-kpi-card is-nhq"><div class="fin-kpi-label">Due to NHQ</div><div class="fin-kpi-val finance-amount"><?php echo h(finance_lkr($balances['due_to_nhq'])); ?></div><div class="fin-kpi-sub">Custodial census liability</div></div>
        <div class="fin-kpi-card is-cred"><div class="fin-kpi-label">Due to creditors</div><div class="fin-kpi-val finance-amount"><?php echo h(finance_lkr($balances['due_to_creditors'])); ?></div><div class="fin-kpi-sub">Open staff credit notes</div></div>
    </div>

    <div class="ks-sheet mb-4">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <h3 class="mb-1">
                    <?php if (empty($issues)): ?>
                        Ledger Healthy — 0 issues detected
                    <?php elseif (!empty($result['applied'])): ?>
                        Repair Completed — <?php echo (int) ($result['fixed_count'] ?? 0); ?> issue(s) fixed
                    <?php else: ?>
                        <?php echo count($issues); ?> issue(s) detected
                    <?php endif; ?>
                </h3>
                <p class="hint mb-0">
                    Checks issued invoices (cash &amp; NHQ), credit notes (cash, creditors &amp; settled status), approved payment vouchers (cash/bank &amp; liabilities), bank transfers, orphaned ledger rows, and cached account balances.
                </p>
            </div>
            <div class="d-flex gap-2">
                <form method="post" class="d-inline">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="mode" value="scan">
                    <button class="btn btn-secondary" type="submit"><?php echo ks_icon('refresh-cw', 'ks-icon', 16); ?> Re-scan</button>
                </form>
                <form method="post" class="d-inline">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="mode" value="repair">
                    <button class="btn btn-primary" type="submit"><?php echo ks_icon('wrench', 'ks-icon', 16); ?> Run integrity repair &amp; recalculate</button>
                </form>
            </div>
        </div>
    </div>

    <div class="ks-sheet p-0 ks-table-card">
        <div class="table-responsive">
            <table class="table table-striped mb-0">
                <thead>
                <tr>
                    <th>#</th>
                    <th>Category</th>
                    <th>Reference</th>
                    <th>Finding</th>
                    <th>Status</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$issues): ?>
                    <tr>
                        <td colspan="5" class="text-center py-4 text-muted">
                            All invoices, credit notes, payment vouchers, bank transfers, and account balances are fully reconciled.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($issues as $i => $it): ?>
                        <tr>
                            <td><?php echo (int) $i + 1; ?></td>
                            <td><strong><?php echo h((string) $it['category']); ?></strong></td>
                            <td class="text-nowrap"><?php echo h((string) $it['ref']); ?></td>
                            <td><?php echo h((string) $it['issue']); ?></td>
                            <td>
                                <?php if (!empty($it['fixed'])): ?>
                                    <span class="badge bg-success">Fixed</span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark">Pending repair</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php
$conn->close();
if (isset($conn_wdb) && $conn_wdb instanceof mysqli) {
    $conn_wdb->close();
}
