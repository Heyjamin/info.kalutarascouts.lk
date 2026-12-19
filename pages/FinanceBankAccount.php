<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff();
ensure_finance_schema($conn);

$isPortalAdmin = role_is_admin(app_role());
$canEditBank = finance_can_edit_bank_account($conn_wdb instanceof mysqli ? $conn_wdb : null);
// Portal administrators manage officers; only ADC Admin may edit bank details.
if (!$isPortalAdmin && !$canEditBank) {
    header('Location: /pages/unauthorized.php');
    exit();
}

$flash = flash_pull();
$error = '';
$by = current_username();
$bankEditTtl = 600; // seconds unlocked after password confirm

$users = finance_list_district_officials($conn, $conn_wdb instanceof mysqli ? $conn_wdb : null);
$userById = [];
foreach ($users as $row) {
    $userById[(int) $row['id']] = $row;
}

$g = static function (string $k, string $d = '') use ($conn) {
    return finance_setting($conn, $k, $d);
};

$bankKeys = [
    'finance_bank_name',
    'finance_bank_branch',
    'finance_bank_account_name',
    'finance_bank_account_no',
    'finance_bank_notes',
];
$currentBank = [];
foreach ($bankKeys as $k) {
    $currentBank[$k] = $g($k, $k === 'finance_bank_account_name' ? 'Kalutara District Scout Association' : '');
}
$accountConfigured = trim($currentBank['finance_bank_name']) !== ''
    && trim($currentBank['finance_bank_account_no']) !== '';

$editUnlocked = $canEditBank
    && !empty($_SESSION['finance_bank_edit_until'])
    && (int) $_SESSION['finance_bank_edit_until'] >= time();
if (!$editUnlocked) {
    unset($_SESSION['finance_bank_edit_until']);
}

// First-time setup (never saved): ADC Admin may edit without unlock.
$forceSetup = $canEditBank && !$accountConfigured;
$wantEdit = $canEditBank && (request_enum('edit', ['', '1'], '', 'GET') === '1' || $forceSetup);
$editing = $forceSetup || ($wantEdit && $editUnlocked);
$showUnlock = $canEditBank && $accountConfigured && $wantEdit && !$editUnlocked;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    $do = request_enum('do', ['unlock', 'cancel_edit', 'account', 'officer_save', 'officer_clear', 'set_primary'], 'account');
    if (!form_guard('finance-bank-account', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
        if ($do === 'unlock' || $do === 'account') {
            $showUnlock = $canEditBank && $accountConfigured;
            $editing = $forceSetup;
        }
    } elseif (in_array($do, ['unlock', 'account', 'cancel_edit'], true) && !$canEditBank) {
        unset($_SESSION['finance_bank_edit_until']);
        $error = 'Only ADC Admin can change district bank account details.';
        $showUnlock = false;
        $editing = false;
        finance_audit($conn, 'bank.account.denied', 'settings', null, ['by' => $by, 'do' => $do]);
    } elseif ($do === 'cancel_edit') {
        unset($_SESSION['finance_bank_edit_until']);
        flash_set('success', 'Edit cancelled. Bank details remain unchanged.');
        header('Location: FinanceBankAccount.php');
        exit();
    } elseif ($do === 'unlock') {
        $password = (string) ($_POST['confirm_password'] ?? '');
        if (!staff_verify_current_password($conn_wdb instanceof mysqli ? $conn_wdb : null, $password)) {
            $error = 'Password not recognised. Enter your Warrant DB password to edit bank details.';
            $showUnlock = true;
            $editing = false;
            finance_audit($conn, 'bank.account.unlock_failed', 'settings', null, ['by' => $by]);
        } else {
            $_SESSION['finance_bank_edit_until'] = time() + $bankEditTtl;
            finance_audit($conn, 'bank.account.unlock', 'settings', null, ['by' => $by, 'ttl_sec' => $bankEditTtl]);
            flash_set('success', 'Identity confirmed. You can edit bank details for the next 10 minutes.');
            header('Location: FinanceBankAccount.php?edit=1#bank');
            exit();
        }
    } elseif ($do === 'account') {
        if ($accountConfigured && !$editUnlocked) {
            $error = 'Confirm your password before editing bank account details.';
            $showUnlock = true;
            $editing = false;
        } else {
            // Require password again on save when changing an existing account.
            if ($accountConfigured) {
                $password = (string) ($_POST['confirm_password'] ?? '');
                if (!staff_verify_current_password($conn_wdb instanceof mysqli ? $conn_wdb : null, $password)) {
                    $error = 'Password required to save bank account changes.';
                    $editing = true;
                    finance_audit($conn, 'bank.account.save_auth_failed', 'settings', null, ['by' => $by]);
                }
            }
            if ($error === '') {
                $before = $currentBank;
                $after = [];
                foreach ($bankKeys as $k) {
                    $after[$k] = request_string($k, 255);
                }
                $requiredBank = [
                    'finance_bank_name' => 'Bank',
                    'finance_bank_branch' => 'Branch',
                    'finance_bank_account_name' => 'Account name',
                    'finance_bank_account_no' => 'Account number',
                ];
                foreach ($requiredBank as $k => $label) {
                    if (trim((string) ($after[$k] ?? '')) === '') {
                        $error = $label . ' is required.';
                        $editing = true;
                        break;
                    }
                }
            }
            if ($error === '') {
                foreach ($bankKeys as $k) {
                    finance_setting_set($conn, $k, $after[$k], $by, true);
                }
                finance_bank_apply_settings_to_primary($conn);
                $changed = [];
                foreach ($bankKeys as $k) {
                    if ((string) $before[$k] !== (string) $after[$k]) {
                        $changed[$k] = [
                            'from' => $before[$k],
                            'to' => $after[$k],
                        ];
                    }
                }
                finance_audit($conn, 'bank.account.save', 'settings', null, [
                    'changed' => $changed,
                    'fields' => array_keys($changed),
                    'first_setup' => !$accountConfigured,
                    'actor_role' => 'adc_admin',
                ]);
                unset($_SESSION['finance_bank_edit_until']);
                if (!$changed && $accountConfigured) {
                    flash_set('success', 'No bank details were changed.');
                } else {
                    flash_set('success', $accountConfigured
                        ? 'District bank account updated. Change logged.'
                        : 'District bank account details saved.');
                }
                header('Location: FinanceBankAccount.php#bank');
                exit();
            }
        }
    } elseif ($do === 'set_primary') {
        if (!$isPortalAdmin) {
            $error = 'Only a portal administrator can change the primary bank account.';
        } else {
            $password = (string) ($_POST['confirm_password'] ?? '');
            if (!staff_verify_current_password($conn_wdb instanceof mysqli ? $conn_wdb : null, $password)) {
                $error = 'Password required to change the primary bank account.';
            } else {
                $result = finance_bank_set_primary($conn, request_int('bank_account_id', 0));
                if (!empty($result['ok'])) {
                    flash_set('success', 'Primary bank account updated. Existing balances stay on their own accounts.');
                    header('Location: FinanceBankAccount.php#primary');
                    exit();
                }
                $error = $result['error'] ?? 'Could not change the primary account.';
            }
        }
    } elseif ($do === 'officer_save' || $do === 'officer_clear') {
        if (!$isPortalAdmin) {
            $error = 'Only portal administrators can change finance officer assignments.';
        } elseif ($do === 'officer_save') {
            $uid = request_int('wdb_user_id', 0);
            if ($uid <= 0 || !isset($userById[$uid])) {
                $error = 'Choose a district official with a system account.';
            } else {
                $flags = [
                    'collector' => !empty($_POST['role_collector']),
                    'authorizer' => !empty($_POST['role_authorizer']),
                    'dc_approver' => !empty($_POST['role_dc_approver']),
                    'reconciler' => !empty($_POST['role_reconciler']),
                ];
                if (!array_filter($flags)) {
                    $error = 'Tick at least one responsibility, or use Remove.';
                } else {
                    // Keep facility ticks; sync role flags into both district_ops + capability.
                    $ops = function_exists('district_ops_fetch')
                        ? district_ops_fetch($conn, $uid)
                        : [];
                    $ops['finance_collect'] = !empty($flags['collector']);
                    $ops['finance_authorize'] = !empty($flags['authorizer']);
                    $ops['finance_dc'] = !empty($flags['dc_approver']);
                    $ops['finance_reconcile'] = !empty($flags['reconciler']);
                    $ok = function_exists('district_ops_save')
                        ? district_ops_save($conn, $uid, $ops, $by)
                        : finance_save_capability($conn, $uid, $flags, $by);
                    if ($ok) {
                        finance_audit($conn, 'bank.officer.save', 'user', $uid, $flags);
                        flash_set('success', 'Officer access updated for ' . $userById[$uid]['full_name'] . '.');
                        header('Location: FinanceBankAccount.php#officers');
                        exit();
                    }
                    $error = 'Could not save officer access.';
                }
            }
        } else {
            $uid = request_int('wdb_user_id', 0);
            if ($uid <= 0) {
                $error = 'Choose an officer to remove.';
            } else {
                // Clear both Staff Access ops and capability row (single source of truth).
                if (function_exists('district_ops_clear')) {
                    district_ops_clear($conn, $uid);
                } else {
                    $del = $conn->prepare('DELETE FROM finance_staff_capability WHERE wdb_user_id = ?');
                    if ($del) {
                        $del->bind_param('i', $uid);
                        $del->execute();
                        $del->close();
                    }
                }
                finance_audit($conn, 'bank.officer.clear', 'user', $uid, null);
                $name = $userById[$uid]['full_name'] ?? ('#' . $uid);
                flash_set('success', 'Finance access removed for ' . $name . '.');
                header('Location: FinanceBankAccount.php#officers');
                exit();
            }
        }
    }
}

// Refresh values after possible failed save attempt display
foreach ($bankKeys as $k) {
    $currentBank[$k] = $g($k, $k === 'finance_bank_account_name' ? 'Kalutara District Scout Association' : '');
}
$accountConfigured = trim($currentBank['finance_bank_name']) !== ''
    && trim($currentBank['finance_bank_account_no']) !== '';

$changeLog = [];
$logRes = @$conn->query("SELECT actor, action, detail_json, created_at FROM finance_audit_log
    WHERE action IN ('bank.account.save','bank.account.unlock','bank.account.unlock_failed','bank.account.save_auth_failed')
    ORDER BY id DESC LIMIT 20");
while ($logRes && ($row = $logRes->fetch_assoc())) {
    $changeLog[] = $row;
}
if ($logRes) {
    $logRes->free();
}

$caps = [];
$res = @$conn->query('SELECT * FROM finance_staff_capability ORDER BY wdb_user_id');
while ($res && ($row = $res->fetch_assoc())) {
    $caps[(int) $row['wdb_user_id']] = $row;
}
if ($res) {
    $res->free();
}

$roleBuckets = [
    'collector' => [
        'label' => 'Cash handlers',
        'hint' => 'Invoices, deposits, cash draws, and payment requests',
    ],
    'authorizer' => [
        'label' => 'Authorisers',
        'hint' => 'Authorise payment requests before DC approval',
    ],
    'dc_approver' => [
        'label' => 'Approvers',
        'hint' => 'Final approval — issues voucher and deducts cash or bank as selected',
    ],
    'reconciler' => [
        'label' => 'Bank reconcilers',
        'hint' => 'Prepare monthly bank statement reconciliation',
    ],
];
$officersByRole = [];
foreach ($roleBuckets as $key => $_meta) {
    $officersByRole[$key] = [];
}
foreach ($caps as $uid => $c) {
    $person = $userById[$uid] ?? [
        'id' => $uid,
        'full_name' => 'User #' . $uid,
        'username' => '',
        'role' => '',
        'post_label' => '',
    ];
    foreach (['collector', 'authorizer', 'dc_approver', 'reconciler'] as $key) {
        if (!empty($c[$key])) {
            $officersByRole[$key][] = $person;
        }
    }
}

$fieldLabels = [
    'finance_bank_name' => 'Bank',
    'finance_bank_branch' => 'Branch',
    'finance_bank_account_name' => 'Account name',
    'finance_bank_account_no' => 'Account number',
    'finance_bank_notes' => 'Notes',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>District bank account</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">District treasury</p>
            <h1><?php echo ks_icon('landmark', 'ks-icon', 26); ?> Bank account &amp; officers</h1>
            <p class="lede">Official district Scout bank details and the people authorised to handle cash, authorise payments, and approve withdrawals.</p>
        </div>
        <div class="finance-hero-meta">
            <div>
                <span class="finance-meta-label">Bank</span>
                <strong><?php echo h($currentBank['finance_bank_name'] !== '' ? $currentBank['finance_bank_name'] : 'Not set'); ?></strong>
            </div>
            <div>
                <span class="finance-meta-label">Branch</span>
                <strong><?php echo h($currentBank['finance_bank_branch'] !== '' ? $currentBank['finance_bank_branch'] : '—'); ?></strong>
            </div>
            <div>
                <span class="finance-meta-label">Account</span>
                <strong><?php echo h($currentBank['finance_bank_account_no'] !== '' ? $currentBank['finance_bank_account_no'] : '—'); ?></strong>
            </div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <section class="dash-zone finance-zone" id="bank" aria-label="Bank account">
        <div class="dash-zone-head">
            <h2><?php echo ks_icon('landmark', 'ks-icon', 18); ?> District bank account</h2>
            <p>Printed on invoices, payment vouchers and finance reports</p>
        </div>

        <?php
        $primaryNow = finance_bank_primary($conn);
        $switchable = array_values(array_filter(finance_bank_accounts($conn, 'district', true), 'finance_bank_is_spendable'));
        $nhqNow = finance_account_balance($conn, 'due_to_nhq');
        ?>
        <section class="ks-sheet mb-3" id="primary">
            <h3 style="margin-top:0;">Primary bank account</h3>
            <p class="hint">The dashboard Bank Balance card, cash book, and default payments use this account. Changing it does not move money.</p>
            <?php if ($nhqNow > 0.009): ?>
                <div class="alert alert-warning">Due to NHQ is <?php echo h(finance_lkr($nhqNow)); ?>. That reserve follows the primary account. Switch primary only when the census money sits in the account you are choosing.</div>
            <?php endif; ?>
            <p><strong><?php echo h($primaryNow ? finance_bank_label($primaryNow) : 'Not set'); ?></strong></p>
            <?php if ($isPortalAdmin && count($switchable) > 1): ?>
            <form method="post" class="row g-3 align-items-end" data-finance-form>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="set_primary">
                <div class="col-md-5">
                    <label class="form-label" for="primary_account">Set as primary</label>
                    <select class="form-select" id="primary_account" name="bank_account_id">
                        <?php foreach ($switchable as $b): ?>
                            <option value="<?php echo (int) $b['id']; ?>"<?php echo (int) $b['is_primary'] === 1 ? ' selected' : ''; ?>><?php echo h(finance_bank_label($b)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="primary_password">Your password</label>
                    <input type="password" class="form-control" id="primary_password" name="confirm_password" required autocomplete="current-password">
                </div>
                <div class="col-md-3">
                    <button class="btn btn-primary" type="submit">Set primary</button>
                </div>
            </form>
            <?php elseif (!$isPortalAdmin): ?>
                <p class="hint">A portal administrator changes the primary account from this page.</p>
            <?php endif; ?>
        </section>

        <?php if (!$canEditBank): ?>
            <div class="alert alert-secondary mb-3">The <strong>Edit bank details</strong> action is shown only to <strong>ADC Admin</strong>. Other administrators can view the locked account<?php echo $isPortalAdmin ? ' and manage finance officers' : ''; ?>.</div>
        <?php endif; ?>

        <?php if ($showUnlock): ?>
            <form method="post" class="ks-sheet finance-census-panel" data-finance-form data-finance-alert="finance-form-alert" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="unlock">
                <div class="finance-bank-toolbar">
                    <h3>Confirm your identity</h3>
                    <a class="btn btn-secondary btn-sm" href="FinanceBankAccount.php#bank">Cancel</a>
                </div>
                <p class="hint">Bank account details are locked after saving. Enter your Warrant DB password to unlock editing for 10 minutes.</p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="confirm_password">Your password</label>
                        <input class="form-control" type="password" id="confirm_password" name="confirm_password"
                               autocomplete="current-password" required maxlength="200">
                    </div>
                </div>
                <div class="form-security mt-3"><?php echo turnstile_widget('finance-bank-account'); ?></div>
                <div class="finance-bank-actions">
                    <button class="btn btn-primary" type="submit">Unlock editing</button>
                </div>
            </form>

        <?php elseif ($editing): ?>
            <form method="post" class="ks-sheet finance-census-panel" autocomplete="off" data-finance-form data-finance-alert="finance-form-alert" novalidate>
                <?php echo csrf_field(); ?>
                <div class="finance-bank-toolbar">
                    <h3><?php echo $accountConfigured ? 'Edit bank details' : 'Set bank details'; ?></h3>
                    <?php if ($accountConfigured): ?>
                        <button class="btn btn-secondary btn-sm" type="submit" name="do" value="cancel_edit" formnovalidate>Cancel</button>
                    <?php endif; ?>
                </div>
                <?php if ($accountConfigured): ?>
                    <p class="hint">Editing unlocked. Re-enter your password when you save. Unlock expires automatically.</p>
                <?php else: ?>
                    <p class="hint">Enter the official district bank details. After the first save they stay locked until you unlock with your password.</p>
                <?php endif; ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="finance_bank_name">Bank</label>
                        <input class="form-control" id="finance_bank_name" name="finance_bank_name" maxlength="120"
                               value="<?php echo h($currentBank['finance_bank_name']); ?>" placeholder="e.g. Bank of Ceylon" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="finance_bank_branch">Branch</label>
                        <input class="form-control" id="finance_bank_branch" name="finance_bank_branch" maxlength="120"
                               value="<?php echo h($currentBank['finance_bank_branch']); ?>" placeholder="e.g. Kalutara" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="finance_bank_account_name">Account name</label>
                        <input class="form-control" id="finance_bank_account_name" name="finance_bank_account_name" maxlength="150"
                               value="<?php echo h($currentBank['finance_bank_account_name']); ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="finance_bank_account_no">Account number</label>
                        <input class="form-control" id="finance_bank_account_no" name="finance_bank_account_no" maxlength="80"
                               value="<?php echo h($currentBank['finance_bank_account_no']); ?>" required autocomplete="off">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label" for="finance_bank_notes">Notes (optional)</label>
                        <input class="form-control" id="finance_bank_notes" name="finance_bank_notes" maxlength="255"
                               value="<?php echo h($currentBank['finance_bank_notes']); ?>" placeholder="e.g. Current account · dual signatories">
                    </div>
                    <?php if ($accountConfigured): ?>
                        <div class="col-md-6">
                            <label class="form-label" for="confirm_password_save">Confirm password to save</label>
                            <input class="form-control" type="password" id="confirm_password_save" name="confirm_password"
                                   autocomplete="current-password" required maxlength="200">
                        </div>
                    <?php endif; ?>
                </div>
                <div class="form-security mt-3"><?php echo turnstile_widget('finance-bank-account'); ?></div>
                <div class="finance-bank-actions">
                    <button class="btn btn-primary" type="submit" name="do" value="account">Save bank details</button>
                </div>
            </form>

        <?php else: ?>
            <div class="ks-sheet finance-census-panel finance-bank-readonly">
                <div class="finance-bank-toolbar">
                    <h3>Saved account</h3>
                    <?php if ($canEditBank === true && $accountConfigured): ?>
                        <a class="btn btn-primary btn-sm" href="FinanceBankAccount.php?edit=1#bank">Edit bank details</a>
                    <?php endif; ?>
                </div>
                <dl class="finance-bank-dl">
                    <?php foreach ($fieldLabels as $key => $label): ?>
                        <div>
                            <dt><?php echo h($label); ?></dt>
                            <dd><?php echo h($currentBank[$key] !== '' ? $currentBank[$key] : '—'); ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
                <?php if ($canEditBank): ?>
                    <p class="hint mb-0">These details are locked. Use <strong>Edit bank details</strong> and confirm your password to change them. Every change is logged.</p>
                <?php elseif (!$accountConfigured): ?>
                    <p class="hint mb-0">No district bank account has been saved yet. Ask ADC Admin to enter the official account details.</p>
                <?php else: ?>
                    <p class="hint mb-0">These details are locked. Only ADC Admin can change them.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($changeLog): ?>
            <div class="ks-sheet mt-3">
                <h3 style="margin-top:0;font-size:1rem;">Bank account change log</h3>
                <div class="table-responsive finance-table-wrap">
                    <table class="table table-sm finance-table mb-0" data-ks-table data-ks-search="1"
                           data-export-title="Bank account change log" data-page-length="10" data-order-col="0" data-order-dir="desc">
                        <thead>
                            <tr><th>When</th><th>Who</th><th>Action</th><th>Detail</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($changeLog as $log):
                            $detail = json_decode((string) ($log['detail_json'] ?? ''), true);
                            $detailText = '—';
                            if ($log['action'] === 'bank.account.save' && is_array($detail)) {
                                if (!empty($detail['first_setup'])) {
                                    $detailText = 'Initial account saved';
                                } elseif (!empty($detail['changed']) && is_array($detail['changed'])) {
                                    $bits = [];
                                    foreach ($detail['changed'] as $fk => $pair) {
                                        $lab = $fieldLabels[$fk] ?? $fk;
                                        $bits[] = $lab . ': “' . (string) ($pair['from'] ?? '') . '” → “' . (string) ($pair['to'] ?? '') . '”';
                                    }
                                    $detailText = $bits ? implode('; ', $bits) : 'Saved (no field differences)';
                                }
                            } elseif ($log['action'] === 'bank.account.unlock') {
                                $detailText = 'Password confirmed — edit unlocked';
                            } elseif ($log['action'] === 'bank.account.unlock_failed' || $log['action'] === 'bank.account.save_auth_failed') {
                                $detailText = 'Password check failed';
                            }
                            $actionLabel = match ((string) $log['action']) {
                                'bank.account.save' => 'Saved',
                                'bank.account.unlock' => 'Unlocked',
                                'bank.account.unlock_failed' => 'Unlock failed',
                                'bank.account.save_auth_failed' => 'Save auth failed',
                                default => (string) $log['action'],
                            };
                            ?>
                            <tr>
                                <td><?php echo h((string) $log['created_at']); ?></td>
                                <td><?php echo h((string) $log['actor']); ?></td>
                                <td><?php echo h($actionLabel); ?></td>
                                <td><?php echo h($detailText); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </section>

    <section class="dash-zone finance-zone" id="officers" aria-label="Authorised officers">
        <div class="dash-zone-head">
            <h2><?php echo ks_icon('users-round', 'ks-icon', 18); ?> Authorised officers</h2>
            <p>District officials assigned to cash handling, authorisation, approval, and bank reconciliation</p>
        </div>

        <div class="finance-officer-grid mb-3">
            <?php foreach ($roleBuckets as $key => $meta):
                $people = $officersByRole[$key];
                $count = count($people);
                ?>
                <article class="finance-officer-card<?php echo $key === 'dc_approver' ? ' is-approver' : ($key === 'authorizer' ? ' is-authoriser' : ''); ?>">
                    <header class="finance-officer-card-head">
                        <div>
                            <h3><?php echo h($meta['label']); ?></h3>
                            <p><?php echo h($meta['hint']); ?></p>
                        </div>
                        <span class="finance-officer-count" title="<?php echo (int) $count; ?> assigned"><?php echo (int) $count; ?></span>
                    </header>
                    <?php if ($people): ?>
                        <ul class="finance-officer-people">
                            <?php foreach ($people as $p):
                                $post = trim((string) ($p['post_label'] ?? ''));
                                if ($post === '') {
                                    $post = trim((string) ($p['role'] ?? ''));
                                }
                                ?>
                                <li>
                                    <span class="finance-officer-name"><?php echo h($p['full_name']); ?></span>
                                    <?php if ($post !== ''): ?>
                                        <span class="finance-officer-post"><?php echo h($post); ?></span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="finance-officer-empty">None assigned</p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if ($isPortalAdmin): ?>
        <form method="post" class="ks-sheet finance-census-panel" data-finance-form data-finance-alert="finance-form-alert" novalidate>
            <?php echo csrf_field(); ?>
            <div class="finance-bank-toolbar">
                <h3>Add or update an officer</h3>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="wdb_user_id">District official</label>
                    <select class="form-select" id="wdb_user_id" name="wdb_user_id" required data-required-nonzero="1">
                        <option value="">— Choose district official —</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?php echo (int) $u['id']; ?>">
                                <?php echo h($u['full_name'] . ' · ' . ($u['post_label'] ?? $u['role']) . ' (' . $u['username'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!$users): ?>
                        <p class="hint text-danger mb-0 mt-1">No district officials with system accounts found.</p>
                    <?php endif; ?>
                </div>
                <div class="col-md-6">
                    <span class="form-label">Responsibilities</span>
                    <div class="finance-role-checks">
                        <label><input type="checkbox" name="role_collector" value="1"> Cash handler</label>
                        <label><input type="checkbox" name="role_authorizer" value="1"> Authoriser</label>
                        <label><input type="checkbox" name="role_dc_approver" value="1"> Approver (DC)</label>
                        <label><input type="checkbox" name="role_reconciler" value="1"> Bank reconciler</label>
                    </div>
                </div>
            </div>
            <div class="form-security mt-3"><?php echo turnstile_widget('finance-bank-account'); ?></div>
            <div class="finance-bank-actions">
                <button class="btn btn-primary" type="submit" name="do" value="officer_save">Save officer</button>
                <button class="btn btn-secondary" type="submit" name="do" value="officer_clear"
                        data-ks-confirm="Remove all finance access for the selected person?"
                        data-ks-confirm-detail="Clears Staff Access finance ticks and officer capabilities for this person."
                        data-ks-confirm-danger="1">Remove all access</button>
            </div>
        </form>
        <?php endif; ?>

        <div class="ks-sheet mt-3">
            <div class="finance-bank-toolbar">
                <h3>Current assignments</h3>
            </div>
            <div class="table-responsive finance-table-wrap">
                <table class="table table-sm finance-table mb-0" data-ks-table data-ks-search="1"
                       data-export-title="Finance officers" data-page-length="25" data-order-col="0" data-order-dir="asc">
                    <thead>
                        <tr>
                            <th>Officer</th>
                            <th>Post</th>
                            <th>Cash</th>
                            <th>Authorise</th>
                            <th>Approve</th>
                            <th>Reconcile</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$caps): ?>
                        <tr><td colspan="6" class="finance-empty">No finance officers assigned yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($caps as $uid => $c):
                        $p = $userById[$uid] ?? null;
                        $post = trim((string) ($p['post_label'] ?? ''));
                        if ($post === '') {
                            $post = trim((string) ($p['role'] ?? ''));
                        }
                        $yes = static function (bool $on): string {
                            return $on
                                ? '<span class="finance-role-pill is-on">Yes</span>'
                                : '<span class="finance-role-pill">—</span>';
                        };
                        ?>
                        <tr>
                            <td>
                                <div class="finance-assign-name"><?php echo h($p['full_name'] ?? ('#' . $uid)); ?></div>
                                <div class="finance-assign-user"><?php echo h($p['username'] ?? '—'); ?></div>
                            </td>
                            <td><?php echo h($post !== '' ? $post : '—'); ?></td>
                            <td><?php echo $yes(!empty($c['collector'])); ?></td>
                            <td><?php echo $yes(!empty($c['authorizer'])); ?></td>
                            <td><?php echo $yes(!empty($c['dc_approver'])); ?></td>
                            <td><?php echo $yes(!empty($c['reconciler'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="hint mb-0 mt-3">Administrators always have full finance rights. The same person cannot authorise and DC-approve the same payment.<?php echo $isPortalAdmin ? ' To remove someone, select them above and choose Remove all access.' : ''; ?></p>
        </div>
    </section>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_finance_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
<script>
(function () {
  document.querySelectorAll('form[data-finance-form]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      var submitter = e.submitter;
      if (!submitter || submitter.value !== 'officer_save') return;
      if (!window.KSFinanceForms) return;
      var checks = f.querySelectorAll('input[type="checkbox"][name^="role_"]');
      if (!checks.length) return;
      var any = false;
      checks.forEach(function (c) { if (c.checked) any = true; });
      if (!any) {
        e.preventDefault();
        window.KSFinanceForms.showError(f, 'Tick at least one responsibility, or use Remove all access.');
      }
    }, true);
  });
})();
</script>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
