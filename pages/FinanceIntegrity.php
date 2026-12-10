<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/finance_admin.php';

require_admin();
ensure_finance_schema($conn);

$flash = flash_pull();
$error = '';
$result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('finance-integrity', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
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
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Financial Integrity</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('shield-check', 'ks-icon', 20); ?> Financial Integrity</h2>
            <p class="lede">Scan and repair missing or partially posted ledger entries across Invoices, Credit Notes, Payment Vouchers, and Bank Transfers, remove orphaned ledger rows, and recalculate all four account balances.</p>
        </div>
        <div class="ks-page-actions">
            <a class="btn btn-secondary" href="FinanceAdminTransactions.php">Manage transactions</a>
            <a class="btn btn-secondary" href="Finance.php">Finance hub</a>
        </div>
    </div>

    <?php render_flash($flash); ?>
    <?php if ($error !== ''): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>

    <div class="row g-3 mb-4">
        <div class="col-md-3"><div class="fin-kpi-card is-cash"><div class="fin-kpi-label">Cash on hand</div><div class="fin-kpi-val finance-amount"><?php echo h(finance_lkr($balances['cash_on_hand'])); ?></div></div></div>
        <div class="col-md-3"><div class="fin-kpi-card is-bank"><div class="fin-kpi-label">Bank balance</div><div class="fin-kpi-val finance-amount"><?php echo h(finance_lkr($balances['bank'])); ?></div></div></div>
        <div class="col-md-3"><div class="fin-kpi-card is-nhq"><div class="fin-kpi-label">Due to NHQ</div><div class="fin-kpi-val finance-amount"><?php echo h(finance_lkr($balances['due_to_nhq'])); ?></div></div></div>
        <div class="col-md-3"><div class="fin-kpi-card is-cred"><div class="fin-kpi-label">Due to creditors</div><div class="fin-kpi-val finance-amount"><?php echo h(finance_lkr($balances['due_to_creditors'])); ?></div></div></div>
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
