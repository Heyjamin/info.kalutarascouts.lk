<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_coa_schema($conn);

$flash = flash_pull();
$error = '';
$preview = null;
$canAdmin = function_exists('role_is_admin') && role_is_admin(app_role());

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAdmin) {
    $guardError = null;
    $action = request_enum('do', ['flags', 'preview_openings', 'apply_openings'], '');
    if (!form_guard('finance-coa', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($action === 'flags') {
        $by = current_username();
        $dual = request_enum('dual_write', ['0', '1'], '1');
        $sor = request_enum('system_of_record', ['0', '1'], '0');
        finance_setting_set($conn, 'finance_coa_dual_write', $dual, $by, true);
        finance_setting_set($conn, 'finance_coa_system_of_record', $sor, $by, true);
        flash_set('success', 'Chart of accounts cutover flags updated.');
        header('Location: FinanceCoa.php');
        exit();
    } elseif ($action === 'preview_openings' || $action === 'apply_openings') {
        $date = request_string('opening_date', 12) ?: date('Y-m-d');
        if (!valid_date($date)) {
            $error = 'Enter a valid opening date.';
        } else {
            $apply = $action === 'apply_openings';
            $result = finance_coa_seed_openings_from_ops($conn, $date, $apply);
            if (empty($result['ok'])) {
                $error = $result['error'] ?? 'Opening sync failed.';
                $preview = $result;
            } elseif ($apply && !empty($result['applied'])) {
                $jno = $result['journal']['journal_no'] ?? '';
                flash_set('success', 'Opening balances posted' . ($jno !== '' ? ' as ' . $jno : '') . '.');
                header('Location: FinanceCoa.php');
                exit();
            } else {
                $preview = $result;
                if (!$apply) {
                    flash_set('success', 'Opening sync preview ready — review lines below before applying.');
                }
            }
        }
    } else {
        $error = 'Unknown action.';
    }
}

$accounts = finance_coa_list($conn, false);
$dualOn = finance_coa_dual_write_enabled($conn);
$sorOn = finance_coa_is_system_of_record($conn);
$byType = [];
foreach ($accounts as $a) {
    $t = (string) ($a['type'] ?? 'other');
    $byType[$t] = ($byType[$t] ?? 0) + 1;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chart of Accounts</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Accounting</p>
            <h1><?php echo ks_icon('book-open', 'ks-icon', 26); ?> Chart of Accounts</h1>
            <p class="lede">District chart of accounts, opening balances, and (administrators) dual-write cutover controls for the GAAP ledger.</p>
        </div>
        <div class="finance-hero-meta">
            <div>
                <span class="finance-meta-label">Accounts</span>
                <strong><?php echo count($accounts); ?></strong>
            </div>
            <?php if ($canAdmin): ?>
            <div>
                <span class="finance-meta-label">Dual write</span>
                <strong class="finance-pill <?php echo $dualOn ? 'is-open' : 'is-done'; ?>"><?php echo $dualOn ? 'On' : 'Off'; ?></strong>
            </div>
            <div>
                <span class="finance-meta-label">System of record</span>
                <strong class="finance-pill <?php echo $sorOn ? 'is-open' : 'is-done'; ?>"><?php echo $sorOn ? 'COA' : 'Ops'; ?></strong>
            </div>
            <?php endif; ?>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/AccountingSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <div class="dash-kpi-row finance-kpi-row finance-kpi-row--5">
        <?php foreach (['asset' => 'Assets', 'liability' => 'Liabilities', 'net_assets' => 'Net assets', 'income' => 'Income', 'expense' => 'Expenses'] as $k => $label): ?>
        <article class="dash-kpi finance-kpi">
            <div class="finance-kpi-top">
                <span class="dash-kpi-label"><?php echo h($label); ?></span>
            </div>
            <strong class="dash-kpi-value"><?php echo (int) ($byType[$k] ?? 0); ?></strong>
            <span class="dash-kpi-meta">Active accounts</span>
        </article>
        <?php endforeach; ?>
    </div>

    <?php if ($canAdmin): ?>
    <div class="row g-3 mb-3">
        <div class="col-lg-5">
            <form method="post" class="ks-sheet" data-finance-form data-finance-alert="finance-form-alert" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="flags">
                <h3 style="margin-top:0;"><?php echo ks_icon('toggle-left', 'ks-icon', 18); ?> Cutover flags</h3>
                <p class="hint">Dual write posts bridge journals alongside ops ledger. System of record marks COA as authoritative once cutover is complete.</p>
                <div class="mb-3">
                    <span class="form-label d-block">Dual write</span>
                    <label class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="dual_write" value="1" <?php echo $dualOn ? 'checked' : ''; ?>> On
                    </label>
                    <label class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="dual_write" value="0" <?php echo !$dualOn ? 'checked' : ''; ?>> Off
                    </label>
                </div>
                <div class="mb-3">
                    <span class="form-label d-block">System of record</span>
                    <label class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="system_of_record" value="0" <?php echo !$sorOn ? 'checked' : ''; ?>> Ops ledger
                    </label>
                    <label class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="system_of_record" value="1" <?php echo $sorOn ? 'checked' : ''; ?>> Chart of accounts
                    </label>
                </div>
                <button class="btn btn-primary" type="submit">Save flags</button>
            </form>
        </div>
        <div class="col-lg-7">
            <form method="post" class="ks-sheet" data-finance-form data-finance-alert="finance-form-alert" novalidate>
                <?php echo csrf_field(); ?>
                <h3 style="margin-top:0;"><?php echo ks_icon('scale', 'ks-icon', 18); ?> Opening sync from ops</h3>
                <p class="hint">Preview maps cash, bank, Due to NHQ and creditors into COA, plugging residual to equity 3010.</p>
                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label" for="opening_date">Opening date</label>
                        <input type="date" class="form-control" id="opening_date" name="opening_date" value="<?php echo h(request_string('opening_date', 12) ?: date('Y-m-d')); ?>" required>
                    </div>
                    <div class="col-md-8 d-flex flex-wrap gap-2">
                        <button class="btn btn-outline-primary" type="submit" name="do" value="preview_openings">Preview</button>
                        <button class="btn btn-primary" type="submit" name="do" value="apply_openings" data-ks-confirm="Post opening journal from ops balances?" data-ks-confirm-detail="This posts opening balances into the chart of accounts ledger.">Apply openings</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php if (is_array($preview)): ?>
    <div class="ks-sheet mb-3">
        <h3 style="margin-top:0;">Opening preview</h3>
        <div class="table-responsive">
            <table class="table table-sm">
                <thead><tr><th>Ops</th><th>COA</th><th class="finance-amount">Balance</th></tr></thead>
                <tbody>
                <?php foreach (($preview['preview'] ?? []) as $p): ?>
                    <tr>
                        <td><?php echo h($p['ops']); ?></td>
                        <td><?php echo h($p['coa']); ?></td>
                        <td class="finance-amount"><?php echo h(finance_lkr($p['balance'])); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (!empty($preview['lines'])): ?>
        <h4>Journal lines</h4>
        <div class="table-responsive">
            <table class="table table-sm">
                <thead><tr><th>COA</th><th class="finance-amount">Debit</th><th class="finance-amount">Credit</th></tr></thead>
                <tbody>
                <?php foreach ($preview['lines'] as $ln): ?>
                    <tr>
                        <td><?php echo h($ln['coa_code']); ?></td>
                        <td class="finance-amount"><?php echo h(finance_lkr($ln['debit'] ?? 0)); ?></td>
                        <td class="finance-amount"><?php echo h(finance_lkr($ln['credit'] ?? 0)); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1"
               data-export-title="Chart of Accounts" data-page-length="50" data-order-col="0" data-order-dir="asc">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Name</th>
                    <th>Description</th>
                    <th>Type</th>
                    <th>Normal</th>
                    <th>Postable</th>
                    <th>Maps ops</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($accounts as $a): ?>
                <tr>
                    <td><?php echo h($a['code']); ?></td>
                    <td><?php echo h($a['name']); ?></td>
                    <td><?php echo h($a['description'] ?? ''); ?></td>
                    <td><?php echo h($a['type']); ?></td>
                    <td><?php echo h($a['normal_balance']); ?></td>
                    <td><?php echo !empty($a['is_postable']) ? 'Yes' : 'No'; ?></td>
                    <td><?php echo h(($a['maps_ops_code'] ?? '') !== '' && ($a['maps_ops_code'] ?? null) !== null ? $a['maps_ops_code'] : '—'); ?></td>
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
