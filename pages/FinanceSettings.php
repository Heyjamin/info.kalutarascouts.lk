<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin($conn);
ensure_finance_schema($conn);

$flash = flash_pull();
$error = '';

$officials = finance_list_district_officials($conn, $conn_wdb instanceof mysqli ? $conn_wdb : null);
$officialById = [];
foreach ($officials as $o) {
    $officialById[(int) $o['id']] = $o;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('finance-settings', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $by = current_username();
        $officerId = request_int('finance_census_officer_wdb_user_id', 0);
        if ($officerId <= 0 || !isset($officialById[$officerId])) {
            $error = 'Choose the census officer from the district officials list. That person must have a system account.';
        } else {
            $officer = $officialById[$officerId];
            finance_setting_set($conn, 'finance_census_officer_wdb_user_id', (string) $officerId, $by, true);
            finance_setting_set($conn, 'finance_census_officer_name', (string) $officer['full_name'], $by, true);
            finance_setting_set($conn, 'finance_census_officer_title', request_string('finance_census_officer_title', 120) ?: 'Authorized Census Officer', $by, true);

            // Census officer must be able to use Finance (collector access).
            finance_ensure_collector_capability($conn, $officerId, $by);

            $keys = [
                'finance_fy_end_month',
                'finance_nhq_payee_name', 'finance_nhq_payee_details', 'finance_undeposited_warn_days',
                'finance_retention_note',
            ];
            foreach ($keys as $k) {
                finance_setting_set($conn, $k, request_string($k, 255), $by, true);
            }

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

            finance_audit($conn, 'settings.census_officer', 'user', $officerId, [
                'name' => $officer['full_name'],
                'title' => finance_setting($conn, 'finance_census_officer_title'),
            ]);
            flash_set('success', 'Finance settings saved. Census officer set to ' . $officer['full_name'] . ' with Finance access.');
            header('Location: FinanceSettings.php');
            exit();
        }
    }
}

$g = static function (string $k, string $d = '') use ($conn) {
    return finance_setting($conn, $k, $d);
};
$selectedOfficerId = (int) $g('finance_census_officer_wdb_user_id', '0');
if ($selectedOfficerId > 0 && !isset($officialById[$selectedOfficerId])) {
    // Previously saved id no longer qualifies — keep name visible in hint.
    $selectedOfficerId = 0;
}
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
    <div class="ks-page-head"><div><h2>Finance settings</h2><p class="lede">Financial year, authorised census officer (district official with system access), NHQ payee, and opening balances.</p></div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-secondary" href="FinanceBankAccount.php">Bank &amp; officers</a>
            <a class="btn btn-secondary" href="Finance.php">Finance</a>
        </div>
    </div>
    <?php render_flash($flash); ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>

    <form method="post" class="ks-sheet">
        <?php echo csrf_field(); ?>
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label">FY end month (1–12)</label><input type="number" min="1" max="12" class="form-control" name="finance_fy_end_month" value="<?php echo h($g('finance_fy_end_month', '12')); ?>"></div>
            <div class="col-md-4"><label class="form-label">Undeposited warn days</label><input type="number" class="form-control" name="finance_undeposited_warn_days" value="<?php echo h($g('finance_undeposited_warn_days', '3')); ?>"></div>
            <div class="col-md-4">
                <label class="form-label" for="finance_census_officer_wdb_user_id">Census officer</label>
                <select class="form-select" id="finance_census_officer_wdb_user_id" name="finance_census_officer_wdb_user_id" required>
                    <option value="">— Choose a district official —</option>
                    <?php foreach ($officials as $o): ?>
                        <option value="<?php echo (int) $o['id']; ?>" <?php echo $selectedOfficerId === (int) $o['id'] ? 'selected' : ''; ?>>
                            <?php echo h($o['full_name'] . ' · ' . $o['post_label'] . ' (' . $o['username'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="hint mb-0 mt-1">Must be a district official with a Warrant DB login. Saving grants them Finance collector access so they can use the Finance pages.</p>
                <?php if ($g('finance_census_officer_name') !== '' && $selectedOfficerId <= 0): ?>
                    <p class="hint text-danger mb-0">Previously saved “<?php echo h($g('finance_census_officer_name')); ?>” is not in the current district officials list — choose again.</p>
                <?php endif; ?>
                <?php if (!$officials): ?>
                    <p class="hint text-danger mb-0">No district officials with system accounts were found. Check district appointments and Staff access.</p>
                <?php endif; ?>
            </div>
            <div class="col-md-4"><label class="form-label">Census officer title</label><input class="form-control" name="finance_census_officer_title" value="<?php echo h($g('finance_census_officer_title', 'Authorized Census Officer')); ?>"></div>
            <div class="col-md-4"><label class="form-label">NHQ payee name</label><input class="form-control" name="finance_nhq_payee_name" value="<?php echo h($g('finance_nhq_payee_name')); ?>"></div>
            <div class="col-md-4"><label class="form-label">NHQ payee details</label><input class="form-control" name="finance_nhq_payee_details" value="<?php echo h($g('finance_nhq_payee_details')); ?>"></div>
            <div class="col-md-12"><label class="form-label">Retention note</label><input class="form-control" name="finance_retention_note" value="<?php echo h($g('finance_retention_note')); ?>"></div>
            <div class="col-md-12">
                <p class="hint mb-0">Finance pages are only available to <strong>district staff</strong> who also have a finance role (collector, authoriser, approver or reconciler). Bank account and those roles are managed on
                    <a href="FinanceBankAccount.php">Bank account &amp; officers</a>.
                </p>
            </div>
        </div>

        <h3 class="mt-4">Open / seed financial year</h3>
        <div class="row g-3">
            <div class="col-md-3"><label class="form-label">FY label</label><input class="form-control" name="open_fy_label" placeholder="<?php echo h(date('Y')); ?>"></div>
            <div class="col-md-3"><label class="form-label">Opening cash</label><input class="form-control" name="opening_cash" value="0"></div>
            <div class="col-md-3"><label class="form-label">Opening bank</label><input class="form-control" name="opening_bank" value="0"></div>
            <div class="col-md-3"><label class="form-label">Opening due to NHQ</label><input class="form-control" name="opening_due_to_nhq" value="0"></div>
        </div>

        <div class="form-security mt-3"><?php echo turnstile_widget('finance-settings'); ?></div>
        <button class="btn btn-primary mt-3" type="submit" <?php echo !$officials ? 'disabled' : ''; ?>>Save settings</button>
    </form>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
