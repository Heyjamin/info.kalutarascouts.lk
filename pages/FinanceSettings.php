<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin($conn);
ensure_finance_schema($conn);

$flash = flash_pull();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('finance-settings', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $by = current_username();
        $keys = [
            'finance_fy_end_month', 'finance_census_officer_name', 'finance_census_officer_title',
            'finance_bank_name', 'finance_bank_account_name', 'finance_bank_account_no',
            'finance_nhq_payee_name', 'finance_nhq_payee_details', 'finance_undeposited_warn_days',
            'finance_retention_note',
        ];
        foreach ($keys as $k) {
            finance_setting_set($conn, $k, request_string($k, 255), $by, true);
        }
        // Capabilities
        $uid = request_int('cap_user_id', 0);
        if ($uid > 0) {
            finance_save_capability($conn, $uid, [
                'collector' => !empty($_POST['cap_collector']),
                'authorizer' => !empty($_POST['cap_authorizer']),
                'dc_approver' => !empty($_POST['cap_dc_approver']),
                'reconciler' => !empty($_POST['cap_reconciler']),
            ], $by);
        }
        // Open FY
        $fyOpen = request_string('open_fy_label', 20);
        if ($fyOpen !== '') {
            finance_ensure_fy($conn, $fyOpen);
            $oc = (float) str_replace(',', '', request_string('opening_cash', 20));
            $ob = (float) str_replace(',', '', request_string('opening_bank', 20));
            $od = (float) str_replace(',', '', request_string('opening_due_to_nhq', 20));
            $u = $conn->prepare('UPDATE finance_fy SET opening_cash=?, opening_bank=?, opening_due_to_nhq=? WHERE fy_label=? AND status=\'open\'');
            if ($u) {
                $u->bind_param('ddds', $oc, $ob, $od, $fyOpen);
                $u->execute();
                $u->close();
            }
            // Seed opening ledger if balances are zero accounts
            if (finance_account_balance($conn, 'cash_on_hand') == 0.0 && $oc > 0) {
                finance_ledger_post($conn, 'cash_on_hand', 'in', $oc, 'opening', 'Opening cash FY ' . $fyOpen, date('Y-m-d'), 'fy', null);
            }
            if (finance_account_balance($conn, 'bank') == 0.0 && $ob > 0) {
                finance_ledger_post($conn, 'bank', 'in', $ob, 'opening', 'Opening bank FY ' . $fyOpen, date('Y-m-d'), 'fy', null);
            }
            if (finance_account_balance($conn, 'due_to_nhq') == 0.0 && $od > 0) {
                finance_ledger_post($conn, 'due_to_nhq', 'in', $od, 'opening', 'Opening Due to NHQ FY ' . $fyOpen, date('Y-m-d'), 'fy', null);
            }
        }
        flash_set('success', 'Finance settings saved.');
        header('Location: FinanceSettings.php');
        exit();
    }
}

$users = [];
if ($conn_wdb instanceof mysqli) {
    $res = @$conn_wdb->query('SELECT id, full_name, username, role FROM users WHERE is_active=1 ORDER BY full_name LIMIT 500');
    while ($res && ($row = $res->fetch_assoc())) {
        $users[] = $row;
    }
    if ($res) {
        $res->free();
    }
}
$caps = [];
$res = @$conn->query('SELECT * FROM finance_staff_capability');
while ($res && ($row = $res->fetch_assoc())) {
    $caps[(int) $row['wdb_user_id']] = $row;
}
if ($res) {
    $res->free();
}
$g = static function (string $k, string $d = '') use ($conn) {
    return finance_setting($conn, $k, $d);
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finance settings</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head"><div><h2>Finance settings</h2><p class="lede">Financial year, officer, bank/NHQ details, and staff finance capabilities.</p></div>
        <a class="btn btn-secondary" href="Finance.php">Finance</a></div>
    <?php render_flash($flash); ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>

    <form method="post" class="ks-sheet">
        <?php echo csrf_field(); ?>
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label">FY end month (1–12)</label><input type="number" min="1" max="12" class="form-control" name="finance_fy_end_month" value="<?php echo h($g('finance_fy_end_month', '12')); ?>"></div>
            <div class="col-md-4"><label class="form-label">Undeposited warn days</label><input type="number" class="form-control" name="finance_undeposited_warn_days" value="<?php echo h($g('finance_undeposited_warn_days', '3')); ?>"></div>
            <div class="col-md-4"><label class="form-label">Census officer name</label><input class="form-control" name="finance_census_officer_name" value="<?php echo h($g('finance_census_officer_name')); ?>"></div>
            <div class="col-md-4"><label class="form-label">Census officer title</label><input class="form-control" name="finance_census_officer_title" value="<?php echo h($g('finance_census_officer_title', 'Authorized Census Officer')); ?>"></div>
            <div class="col-md-4"><label class="form-label">Bank name</label><input class="form-control" name="finance_bank_name" value="<?php echo h($g('finance_bank_name')); ?>"></div>
            <div class="col-md-4"><label class="form-label">Account name</label><input class="form-control" name="finance_bank_account_name" value="<?php echo h($g('finance_bank_account_name')); ?>"></div>
            <div class="col-md-4"><label class="form-label">Account number</label><input class="form-control" name="finance_bank_account_no" value="<?php echo h($g('finance_bank_account_no')); ?>"></div>
            <div class="col-md-4"><label class="form-label">NHQ payee name</label><input class="form-control" name="finance_nhq_payee_name" value="<?php echo h($g('finance_nhq_payee_name')); ?>"></div>
            <div class="col-md-4"><label class="form-label">NHQ payee details</label><input class="form-control" name="finance_nhq_payee_details" value="<?php echo h($g('finance_nhq_payee_details')); ?>"></div>
            <div class="col-md-12"><label class="form-label">Retention note</label><input class="form-control" name="finance_retention_note" value="<?php echo h($g('finance_retention_note')); ?>"></div>
        </div>

        <h3 class="mt-4">Open / seed financial year</h3>
        <div class="row g-3">
            <div class="col-md-3"><label class="form-label">FY label</label><input class="form-control" name="open_fy_label" placeholder="<?php echo h(date('Y')); ?>"></div>
            <div class="col-md-3"><label class="form-label">Opening cash</label><input class="form-control" name="opening_cash" value="0"></div>
            <div class="col-md-3"><label class="form-label">Opening bank</label><input class="form-control" name="opening_bank" value="0"></div>
            <div class="col-md-3"><label class="form-label">Opening due to NHQ</label><input class="form-control" name="opening_due_to_nhq" value="0"></div>
        </div>

        <h3 class="mt-4">Staff finance capability</h3>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Staff user</label>
                <select name="cap_user_id" class="form-select">
                    <option value="0">— Optional update —</option>
                    <?php foreach ($users as $u): ?>
                        <option value="<?php echo (int) $u['id']; ?>"><?php echo h($u['full_name'] . ' (' . $u['username'] . ')'); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6 d-flex align-items-end gap-3 flex-wrap">
                <label><input type="checkbox" name="cap_collector" value="1"> Collector</label>
                <label><input type="checkbox" name="cap_authorizer" value="1"> Authorizer</label>
                <label><input type="checkbox" name="cap_dc_approver" value="1"> DC approver</label>
                <label><input type="checkbox" name="cap_reconciler" value="1"> Reconciler</label>
            </div>
        </div>
        <?php if ($caps): ?>
            <p class="hint mt-2">Current flags:
                <?php foreach ($caps as $uid => $c): ?>
                    #<?php echo (int) $uid; ?>
                    <?php echo !empty($c['collector']) ? 'C' : ''; ?>
                    <?php echo !empty($c['authorizer']) ? 'A' : ''; ?>
                    <?php echo !empty($c['dc_approver']) ? 'D' : ''; ?>
                    <?php echo !empty($c['reconciler']) ? 'R' : ''; ?>;
                <?php endforeach; ?>
            </p>
        <?php endif; ?>

        <div class="form-security mt-3"><?php echo turnstile_widget('finance-settings'); ?></div>
        <button class="btn btn-primary mt-3" type="submit">Save settings</button>
    </form>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
