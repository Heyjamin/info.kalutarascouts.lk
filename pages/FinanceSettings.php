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
        if ($officerId <= 0) {
            $error = 'Choose the census officer from the district officials list.';
        } elseif (!isset($officialById[$officerId])) {
            $error = 'That census officer is not in the current district officials list. Choose someone with a system account and district access.';
        } else {
            $officer = $officialById[$officerId];
            finance_setting_set($conn, 'finance_census_officer_wdb_user_id', (string) $officerId, $by, true);
            finance_setting_set($conn, 'finance_census_officer_name', (string) $officer['full_name'], $by, true);
            finance_setting_set($conn, 'finance_census_officer_title', request_string('finance_census_officer_title', 120) ?: 'Authorized Census Officer', $by, true);

            // Census officer must be able to use Finance (collector access).
            finance_ensure_collector_capability($conn, $officerId, $by);
            if (function_exists('district_ops_fetch') && function_exists('district_ops_save')) {
                $ops = district_ops_fetch($conn, $officerId);
                $ops['finance_view'] = true;
                $ops['finance_collect'] = true;
                district_ops_save($conn, $officerId, $ops, $by);
            }

            $fyMonth = request_int('finance_fy_end_month', 12);
            $warnDays = request_int('finance_undeposited_warn_days', 3);
            if ($fyMonth < 1 || $fyMonth > 12) {
                $error = 'FY end month must be a whole number from 1 to 12.';
            } elseif ($warnDays < 0 || $warnDays > 365) {
                $error = 'Undeposited warn days must be a whole number from 0 to 365.';
            }

            $fyOpen = request_string('open_fy_label', 20);
            $oc = finance_parse_money_input(request_string('opening_cash', 20), true, 0.0);
            $ob = finance_parse_money_input(request_string('opening_bank', 20), true, 0.0);
            $od = finance_parse_money_input(request_string('opening_due_to_nhq', 20), true, 0.0);
            $ocr = finance_parse_money_input(request_string('opening_due_to_creditors', 20), true, 0.0);
            if ($error === '' && ($oc === null || $ob === null || $od === null || $ocr === null)) {
                $error = 'Opening balances must be valid LKR amounts with up to two decimal places (numbers only).';
            }
            // Default blank FY label to the current financial year whenever openings are being set.
            if ($error === '' && $fyOpen === '') {
                $fyOpen = finance_fy_current_label($conn);
            }
            if ($error === '' && $fyOpen !== '' && !preg_match('/^\d{4}([-\/]\d{2,4})?$/', $fyOpen)) {
                $error = 'FY label should look like 2026 or 2025-2026.';
            }

            if ($error === '') {
                finance_setting_set($conn, 'finance_fy_end_month', (string) $fyMonth, $by, true);
                finance_setting_set($conn, 'finance_undeposited_warn_days', (string) $warnDays, $by, true);
                finance_setting_set($conn, 'finance_nhq_payee_name', request_string('finance_nhq_payee_name', 255), $by, true);
                finance_setting_set($conn, 'finance_nhq_payee_details', request_string('finance_nhq_payee_details', 255), $by, true);
                finance_setting_set($conn, 'finance_retention_note', request_string('finance_retention_note', 255), $by, true);

                $openingsSaved = finance_set_opening_balances(
                    $conn,
                    $fyOpen,
                    (float) $oc,
                    (float) $ob,
                    (float) $od,
                    (float) $ocr
                );
                if (!$openingsSaved) {
                    $error = 'Could not save opening balances for FY ' . $fyOpen . '. Try again.';
                }
            }

            if ($error === '') {
                finance_audit($conn, 'settings.census_officer', 'user', $officerId, [
                    'name' => $officer['full_name'],
                    'title' => finance_setting($conn, 'finance_census_officer_title'),
                ]);
                flash_set(
                    'success',
                    'Finance settings saved. Census officer set to ' . $officer['full_name']
                    . '. Opening balances for FY ' . $fyOpen . ': cash '
                    . finance_lkr((float) $oc) . ', bank ' . finance_lkr((float) $ob)
                    . ', due to NHQ ' . finance_lkr((float) $od)
                    . ', due to creditors ' . finance_lkr((float) $ocr) . '.'
                );
                header('Location: FinanceSettings.php');
                exit();
            }
        }
    }
}

// Load saved openings for the current FY (or preserve posted values after validation errors).
$currentFyLabel = finance_fy_current_label($conn);
$savedFy = finance_fy_get($conn, $currentFyLabel);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCash = request_string('opening_cash', 20);
    $postedBank = request_string('opening_bank', 20);
    $postedDue = request_string('opening_due_to_nhq', 20);
    $postedCred = request_string('opening_due_to_creditors', 20);
    $postedFyLabel = request_string('open_fy_label', 20);
} else {
    $postedFyLabel = $savedFy['fy_label'] ?? $currentFyLabel;
    $postedCash = isset($savedFy['opening_cash']) ? number_format((float) $savedFy['opening_cash'], 2, '.', '') : '0.00';
    $postedBank = isset($savedFy['opening_bank']) ? number_format((float) $savedFy['opening_bank'], 2, '.', '') : '0.00';
    $postedDue = isset($savedFy['opening_due_to_nhq']) ? number_format((float) $savedFy['opening_due_to_nhq'], 2, '.', '') : '0.00';
    $postedCred = isset($savedFy['opening_due_to_creditors']) ? number_format((float) $savedFy['opening_due_to_creditors'], 2, '.', '') : '0.00';
}
if ($postedCash === '') {
    $postedCash = '0.00';
}
if ($postedBank === '') {
    $postedBank = '0.00';
}
if ($postedDue === '') {
    $postedDue = '0.00';
}
if ($postedCred === '') {
    $postedCred = '0.00';
}
if ($postedFyLabel === '') {
    $postedFyLabel = $currentFyLabel;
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
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finance settings</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Administration</p>
            <h1><?php echo ks_icon('settings', 'ks-icon', 26); ?> Finance settings</h1>
            <p class="lede">Financial year, authorised census officer (district official with system access), NHQ payee, and opening balances.</p>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error, 'finance-settings-alert'); ?>

    <form method="post" class="ks-sheet" id="finance-settings-form" data-finance-form data-finance-alert="finance-settings-alert" novalidate>
        <?php echo csrf_field(); ?>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label" for="finance_fy_end_month">FY end month (1–12)</label>
                <input type="number" id="finance_fy_end_month" name="finance_fy_end_month" class="form-control" min="1" max="12" step="1" inputmode="numeric" data-finance-int required value="<?php echo h($_SERVER['REQUEST_METHOD'] === 'POST' ? (string) request_int('finance_fy_end_month', 12) : $g('finance_fy_end_month', '12')); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="finance_undeposited_warn_days">Undeposited warn days</label>
                <input type="number" id="finance_undeposited_warn_days" name="finance_undeposited_warn_days" class="form-control" min="0" max="365" step="1" inputmode="numeric" data-finance-int required value="<?php echo h($_SERVER['REQUEST_METHOD'] === 'POST' ? (string) request_int('finance_undeposited_warn_days', 3) : $g('finance_undeposited_warn_days', '3')); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="finance_census_officer_wdb_user_id">Census officer *</label>
                <select class="form-select" id="finance_census_officer_wdb_user_id" name="finance_census_officer_wdb_user_id" required data-required-nonzero="1">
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
                    <p class="hint text-danger mb-0">No district officials with system accounts were found. Check district appointments and Staff access, then reload this page.</p>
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
        <p class="hint">Opening balances are numbers only (max 2 decimals). Saving writes them to the FY below (defaults to the current year) and seeds cash, bank, Due to NHQ, and Due to creditors openings.</p>
        <div class="row g-3">
            <div class="col-md-4 col-lg-2">
                <label class="form-label" for="open_fy_label">FY label</label>
                <input class="form-control" id="open_fy_label" name="open_fy_label" inputmode="text" maxlength="20" placeholder="<?php echo h($currentFyLabel); ?>" value="<?php echo h($postedFyLabel); ?>">
            </div>
            <div class="col-md-4 col-lg-2 finance-money-field">
                <label class="form-label" for="opening_cash">Opening cash <span class="finance-money-currency">LKR</span></label>
                <input class="form-control finance-money-input" id="opening_cash" name="opening_cash" type="text" inputmode="decimal" autocomplete="off" data-finance-money data-money-allow-empty="1" value="<?php echo h($postedCash); ?>">
            </div>
            <div class="col-md-4 col-lg-2 finance-money-field">
                <label class="form-label" for="opening_bank">Opening bank <span class="finance-money-currency">LKR</span></label>
                <input class="form-control finance-money-input" id="opening_bank" name="opening_bank" type="text" inputmode="decimal" autocomplete="off" data-finance-money data-money-allow-empty="1" value="<?php echo h($postedBank); ?>">
            </div>
            <div class="col-md-4 col-lg-3 finance-money-field">
                <label class="form-label" for="opening_due_to_nhq">Opening due to NHQ <span class="finance-money-currency">LKR</span></label>
                <input class="form-control finance-money-input" id="opening_due_to_nhq" name="opening_due_to_nhq" type="text" inputmode="decimal" autocomplete="off" data-finance-money data-money-allow-empty="1" value="<?php echo h($postedDue); ?>">
            </div>
            <div class="col-md-4 col-lg-3 finance-money-field">
                <label class="form-label" for="opening_due_to_creditors">Opening due to creditors <span class="finance-money-currency">LKR</span></label>
                <input class="form-control finance-money-input" id="opening_due_to_creditors" name="opening_due_to_creditors" type="text" inputmode="decimal" autocomplete="off" data-finance-money data-money-allow-empty="1" value="<?php echo h($postedCred); ?>">
            </div>
        </div>
        <button class="btn btn-primary mt-3" type="submit" id="finance-settings-save">Save settings</button>
    </form>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_finance_scripts('../'); ?>
<script>
(function () {
  var form = document.getElementById('finance-settings-form');
  var officer = document.getElementById('finance_census_officer_wdb_user_id');
  if (!form || !officer || !window.KSFinanceForms) return;
  form.addEventListener('submit', function (e) {
    var value = officer.value || '';
    if (officer.tomselect) value = officer.tomselect.getValue() || '';
    if (!value || String(value) === '0') {
      e.preventDefault();
      window.KSFinanceForms.showError(form, 'Choose the census officer from the district officials list before saving.', officer);
    }
  }, true);
})();
</script>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
