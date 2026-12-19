<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);

$flash = flash_pull();
$error = '';
$balances = finance_balances($conn);
$headroom = finance_unrestricted_headroom($conn);
$primaryBank = finance_bank_primary($conn);
$districtBanks = finance_bank_accounts($conn, 'district', true);
$bankSelect = static function (string $id, array $rows, bool $spendableOnly = false) use ($primaryBank): void {
    echo '<select class="form-select" name="bank_account_id" id="' . h($id) . '">';
    foreach ($rows as $b) {
        if ($spendableOnly && !finance_bank_is_spendable($b)) {
            continue;
        }
        $selected = (int) ($b['is_primary'] ?? 0) === 1 ? ' selected' : '';
        echo '<option value="' . (int) $b['id'] . '"' . $selected . '>'
            . h(finance_bank_label($b) . ' · ' . finance_bank_kind_label((string) $b['account_kind']))
            . '</option>';
    }
    echo '</select>';
};

$postedAmount = '';
$postedDate = date('Y-m-d');
$postedDesc = '';
$postedAction = 'deposit';

$allowedActions = ['deposit', 'cash_draw', 'bank_charge', 'bank_interest', 'create_account', 'opening', 'transfer'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && finance_can_collect($conn)) {
    $guardError = null;
    $postedAction = request_enum('do', $allowedActions, 'deposit');
    $postedAmount = request_string('amount', 20);
    $postedDate = request_string('transfer_date', 12) ?: date('Y-m-d');
    $postedDesc = request_string('description', 200);
    $postedBankId = request_int('bank_account_id', 0);
    if (!form_guard('finance-deposit', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($postedAction === 'create_account') {
        $opening = 0.0;
        if (trim($postedAmount) !== '') {
            $parsedOpen = finance_parse_money_input($postedAmount, true, 0.0);
            if ($parsedOpen === null || $parsedOpen < 0) {
                $error = 'Opening balance must be a valid LKR amount, or leave it blank.';
            } else {
                $opening = $parsedOpen;
            }
        }
        if ($error === '' && $postedDate !== '' && !valid_date($postedDate)) {
            $error = 'Enter a valid opening date, or leave the date as today.';
        }
        if ($error === '') {
            $result = finance_bank_create($conn, [
                'account_kind' => request_enum('account_kind', ['current', 'savings', 'fixed_deposit'], 'current'),
                'bank_name' => request_string('bank_name', 120),
                'branch_name' => request_string('branch_name', 120),
                'account_name' => request_string('account_name', 150),
                'account_number' => request_string('account_number', 80),
                'notes' => request_string('notes', 255),
                'fd_reference' => request_string('fd_reference', 80),
                'fd_start' => request_string('fd_start', 12),
                'fd_maturity' => request_string('fd_maturity', 12),
                'fd_rate' => request_string('fd_rate', 20),
            ], $opening, $postedDate);
            if (!empty($result['ok'])) {
                flash_set('success', 'Bank account saved.');
                header('Location: FinanceCashBank.php');
                exit();
            }
            $error = $result['error'] ?? 'Could not save the bank account.';
        }
    } elseif (!valid_date($postedDate)) {
        $error = 'Enter a valid date.';
    } elseif ($postedDesc === '') {
        $error = match ($postedAction) {
            'cash_draw' => 'Enter the purpose of this cash draw.',
            'bank_charge' => 'Enter what this bank charge is for.',
            'bank_interest' => 'Enter a note for this bank interest credit.',
            'opening' => 'Enter a note for this opening balance.',
            'transfer' => 'Enter the purpose of this transfer.',
            default => 'Enter the purpose of this bank deposit.',
        };
    } else {
        $amount = finance_parse_money_input($postedAmount, false);
        if ($amount === null || $amount <= 0) {
            $error = 'Enter a valid positive LKR amount (numbers only, max 2 decimals).';
        } elseif ($postedAction === 'opening') {
            $result = finance_bank_post_opening($conn, $postedBankId, $amount, $postedDate, $postedDesc);
            if (!empty($result['ok'])) {
                flash_set('success', 'Opening balance posted.');
                header('Location: FinanceCashBank.php');
                exit();
            }
            $error = $result['error'] ?? 'Opening balance failed.';
        } elseif ($postedAction === 'transfer') {
            $result = finance_bank_transfer_between($conn, request_int('from_account_id', 0), request_int('to_account_id', 0), $amount, $postedDate, $postedDesc);
            if (!empty($result['ok'])) {
                flash_set('success', 'Transfer posted. The source account balance has moved to the destination account.');
                header('Location: FinanceCashBank.php');
                exit();
            }
            $error = $result['error'] ?? 'Transfer failed.';
        } elseif ($postedAction === 'cash_draw') {
            $result = finance_draw_cash_from_bank($conn, $amount, $postedDate, $postedDesc, $postedBankId);
            if (!empty($result['ok'])) {
                flash_set('success', 'Drew ' . finance_lkr($amount) . ' from bank to cash on hand.');
                header('Location: FinanceCashBank.php');
                exit();
            }
            $error = $result['error'] ?? 'Cash draw failed.';
        } elseif ($postedAction === 'bank_charge') {
            $result = finance_record_bank_charge($conn, $amount, $postedDate, $postedDesc, $postedBankId);
            if (!empty($result['ok'])) {
                flash_set('success', 'Bank charge ' . finance_lkr($amount) . ' deducted from the district bank.');
                header('Location: FinanceCashBank.php');
                exit();
            }
            $error = $result['error'] ?? 'Bank charge failed.';
        } elseif ($postedAction === 'bank_interest') {
            $result = finance_record_bank_interest($conn, $amount, $postedDate, $postedDesc, $postedBankId);
            if (!empty($result['ok'])) {
                flash_set('success', 'Bank interest ' . finance_lkr($amount) . ' added to the district bank.');
                header('Location: FinanceCashBank.php');
                exit();
            }
            $error = $result['error'] ?? 'Bank interest failed.';
        } else {
            $result = finance_deposit_to_bank($conn, $amount, $postedDate, $postedDesc, $postedBankId);
            if (!empty($result['ok'])) {
                flash_set('success', 'Deposited ' . finance_lkr($amount) . ' to the district bank.');
                header('Location: FinanceCashBank.php');
                exit();
            }
            $error = $result['error'] ?? 'Deposit failed.';
        }
    }
}

$ledger = [];
$opsIn = ["'cash_on_hand'"];
foreach ($districtBanks as $b) {
    $ops = trim((string) ($b['ops_code'] ?? ''));
    if ($ops !== '') {
        $opsIn[] = '\'' . $conn->real_escape_string($ops) . '\'';
    }
}
$res = @$conn->query('SELECT * FROM finance_ledger_entry WHERE account_code IN (' . implode(',', $opsIn) . ') ORDER BY id DESC LIMIT 200');
while ($res && ($row = $res->fetch_assoc())) {
    $ledger[] = $row;
}
if ($res) {
    $res->free();
}

$fieldVal = static function (string $action, string $current, string $postedAction, string $posted) {
    return $postedAction === $action ? $posted : $current;
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cash &amp; Bank</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <?php
    $cbFy = finance_fy_label_for_date($conn, date('Y-m-d'));
    $cbYear = census_current_year($conn);
    $cbOpen = census_collection_status($conn, $cbYear) === 'open';
    ?>
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">District treasury</p>
            <h1><?php echo ks_icon('landmark', 'ks-icon', 26); ?> Cash &amp; Bank</h1>
            <p class="lede">Deposit or draw cash, and record bank statement charges or interest so the district bank balance stays matched.</p>
        </div>
        <div class="finance-hero-meta">
            <div>
                <span class="finance-meta-label">Financial year</span>
                <strong><?php echo h($cbFy); ?></strong>
            </div>
            <div>
                <span class="finance-meta-label">Census year</span>
                <strong><?php echo (int) $cbYear; ?></strong>
            </div>
            <div>
                <span class="finance-meta-label">Collection</span>
                <strong class="finance-pill <?php echo $cbOpen ? 'is-open' : 'is-done'; ?>">
                    <?php echo $cbOpen ? 'Open' : 'Finished'; ?>
                </strong>
            </div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/CashBankSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>
    <?php render_finance_error('', 'finance-form-alert-draw'); ?>
    <?php render_finance_error('', 'finance-form-alert-charge'); ?>
    <?php render_finance_error('', 'finance-form-alert-interest'); ?>

    <div class="dash-kpi-row finance-kpi-row" style="margin-bottom:1.35rem;">
        <article class="dash-kpi finance-kpi is-primary">
            <div class="finance-kpi-top">
                <span class="finance-kpi-icon" aria-hidden="true"><?php echo ks_icon('wallet', 'ks-icon', 18); ?></span>
                <span class="dash-kpi-label">Cash on hand</span>
            </div>
            <strong class="dash-kpi-value finance-amount"><?php echo h(finance_lkr($balances['cash_on_hand'])); ?></strong>
            <span class="dash-kpi-meta">District till balance</span>
        </article>
        <article class="dash-kpi finance-kpi is-ok">
            <div class="finance-kpi-top">
                <span class="finance-kpi-icon" aria-hidden="true"><?php echo ks_icon('landmark', 'ks-icon', 18); ?></span>
                <span class="dash-kpi-label">Bank balance</span>
            </div>
            <strong class="dash-kpi-value finance-amount"><?php echo h(finance_lkr($balances['bank'])); ?></strong>
            <span class="dash-kpi-meta"><?php echo h($primaryBank ? finance_bank_label($primaryBank) . ' · primary' : 'Primary bank'); ?></span>
        </article>
        <article class="dash-kpi finance-kpi <?php echo $balances['due_to_nhq'] > 0.009 ? 'is-warn' : ''; ?>">
            <div class="finance-kpi-top">
                <span class="finance-kpi-icon" aria-hidden="true"><?php echo ks_icon('building-2', 'ks-icon', 18); ?></span>
                <span class="dash-kpi-label">Due to NHQ</span>
            </div>
            <strong class="dash-kpi-value finance-amount"><?php echo h(finance_lkr($balances['due_to_nhq'])); ?></strong>
            <span class="dash-kpi-meta">Custodial census liability</span>
        </article>
        <article class="dash-kpi finance-kpi is-ok">
            <div class="finance-kpi-top">
                <span class="finance-kpi-icon" aria-hidden="true"><?php echo ks_icon('shield-check', 'ks-icon', 18); ?></span>
                <span class="dash-kpi-label">Bank draw headroom</span>
            </div>
            <strong class="dash-kpi-value finance-amount"><?php echo h(finance_lkr($headroom)); ?></strong>
            <span class="dash-kpi-meta">Bank less Due to NHQ</span>
        </article>
    </div>

    <?php
    $otherBanks = array_values(array_filter($districtBanks, static function ($b) {
        return (int) ($b['is_primary'] ?? 0) !== 1;
    }));
    ?>
    <?php if ($otherBanks): ?>
    <div class="ks-sheet mb-3">
        <h3 style="margin-top:0;">Other district bank accounts</h3>
        <p class="hint">These balances are separate from the primary Bank balance card. Fixed deposits are assets held at the bank.</p>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead><tr><th>Account</th><th>Kind</th><th>Number</th><th>Maturity</th><th class="text-end">Balance</th></tr></thead>
                <tbody>
                <?php foreach ($otherBanks as $b): ?>
                    <tr>
                        <td><?php echo h(finance_bank_label($b)); ?></td>
                        <td><?php echo h(finance_bank_kind_label((string) $b['account_kind'])); ?></td>
                        <td><?php echo h((string) $b['account_number']); ?></td>
                        <td><?php echo h((string) ($b['fd_maturity'] ?? '') !== '' ? (string) $b['fd_maturity'] : '—'); ?></td>
                        <td class="text-end finance-amount"><?php echo h(finance_lkr(finance_bank_balance_of($conn, $b))); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <?php if (finance_can_collect($conn)): ?>
    <div class="row g-3 mb-3 finance-transfer-row">
        <div class="col-md-6">
            <form method="post" class="ks-sheet finance-transfer-card" data-finance-form data-finance-alert="finance-form-alert" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="deposit">
                <h3 class="finance-transfer-title"><?php echo ks_icon('arrow-down-to-line', 'ks-icon', 18); ?> Deposit cash to bank</h3>
                <p class="hint">Move cash on hand into a current or savings account. The default is the primary account.</p>
                <div class="mb-2"><label class="form-label" for="deposit_bank">Account</label><?php $bankSelect('deposit_bank', $districtBanks, true); ?></div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="deposit_date">Date</label>
                        <input type="date" class="form-control" id="deposit_date" name="transfer_date" value="<?php echo h($fieldVal('deposit', date('Y-m-d'), $postedAction, $postedDate)); ?>" required>
                    </div>
                    <div class="col-md-6 finance-money-field">
                        <label class="form-label" for="deposit_amount">Amount <span class="finance-money-currency">LKR</span></label>
                        <input class="form-control finance-money-input" id="deposit_amount" name="amount" data-finance-money data-money-positive="1" required value="<?php echo h($fieldVal('deposit', '', $postedAction, $postedAmount)); ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="deposit_description">Purpose</label>
                        <input class="form-control" id="deposit_description" name="description" required maxlength="200" placeholder="e.g. Banking of census collections" value="<?php echo h($fieldVal('deposit', '', $postedAction, $postedDesc)); ?>">
                    </div>
                </div>
                <div class="d-flex gap-2 mt-3">
                    <button class="btn btn-primary" type="submit">Record deposit</button>
                    <button class="btn btn-outline-secondary" type="reset">Clear</button>
                </div>
            </form>
        </div>
        <div class="col-md-6">
            <form method="post" class="ks-sheet finance-transfer-card" data-finance-form data-finance-alert="finance-form-alert-draw" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="cash_draw">
                <h3 class="finance-transfer-title"><?php echo ks_icon('arrow-up-from-line', 'ks-icon', 18); ?> Draw cash from bank</h3>
                <p class="hint">ATM or counter withdrawal into cash on hand. A fixed deposit cannot be drawn. Headroom applies to the primary account.</p>
                <div class="mb-2"><label class="form-label" for="draw_bank">Account</label><?php $bankSelect('draw_bank', $districtBanks, true); ?></div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="draw_date">Date</label>
                        <input type="date" class="form-control" id="draw_date" name="transfer_date" value="<?php echo h($fieldVal('cash_draw', date('Y-m-d'), $postedAction, $postedDate)); ?>" required>
                    </div>
                    <div class="col-md-6 finance-money-field">
                        <label class="form-label" for="draw_amount">Amount <span class="finance-money-currency">LKR</span></label>
                        <input class="form-control finance-money-input" id="draw_amount" name="amount" data-finance-money data-money-positive="1" required value="<?php echo h($fieldVal('cash_draw', '', $postedAction, $postedAmount)); ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="draw_description">Purpose</label>
                        <input class="form-control" id="draw_description" name="description" required maxlength="200" placeholder="e.g. Cash for camp supplies" value="<?php echo h($fieldVal('cash_draw', '', $postedAction, $postedDesc)); ?>">
                    </div>
                </div>
                <div class="d-flex gap-2 mt-3">
                    <button class="btn btn-primary" type="submit">Record cash draw</button>
                    <button class="btn btn-outline-secondary" type="reset">Clear</button>
                </div>
            </form>
        </div>
        <div class="col-md-6">
            <form method="post" class="ks-sheet finance-transfer-card" data-finance-form data-finance-alert="finance-form-alert-charge" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="bank_charge">
                <h3 class="finance-transfer-title"><?php echo ks_icon('circle-minus', 'ks-icon', 18); ?> Bank charges</h3>
                <p class="hint">Debit fees from the selected account, including a fixed deposit.</p>
                <div class="mb-2"><label class="form-label" for="charge_bank">Account</label><?php $bankSelect('charge_bank', $districtBanks, false); ?></div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="charge_date">Date</label>
                        <input type="date" class="form-control" id="charge_date" name="transfer_date" value="<?php echo h($fieldVal('bank_charge', date('Y-m-d'), $postedAction, $postedDate)); ?>" required>
                    </div>
                    <div class="col-md-6 finance-money-field">
                        <label class="form-label" for="charge_amount">Amount <span class="finance-money-currency">LKR</span></label>
                        <input class="form-control finance-money-input" id="charge_amount" name="amount" data-finance-money data-money-positive="1" required value="<?php echo h($fieldVal('bank_charge', '', $postedAction, $postedAmount)); ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="charge_description">Charge details</label>
                        <input class="form-control" id="charge_description" name="description" required maxlength="200" placeholder="e.g. Monthly account maintenance fee" value="<?php echo h($fieldVal('bank_charge', '', $postedAction, $postedDesc)); ?>">
                    </div>
                </div>
                <div class="d-flex gap-2 mt-3">
                    <button class="btn btn-primary" type="submit">Record bank charge</button>
                    <button class="btn btn-outline-secondary" type="reset">Clear</button>
                </div>
            </form>
        </div>
        <div class="col-md-6">
            <form method="post" class="ks-sheet finance-transfer-card" data-finance-form data-finance-alert="finance-form-alert-interest" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="bank_interest">
                <h3 class="finance-transfer-title"><?php echo ks_icon('circle-plus', 'ks-icon', 18); ?> Bank interest</h3>
                <p class="hint">Credit interest on the selected account. Interest on a fixed deposit increases that deposit.</p>
                <div class="mb-2"><label class="form-label" for="interest_bank">Account</label><?php $bankSelect('interest_bank', $districtBanks, false); ?></div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="interest_date">Date</label>
                        <input type="date" class="form-control" id="interest_date" name="transfer_date" value="<?php echo h($fieldVal('bank_interest', date('Y-m-d'), $postedAction, $postedDate)); ?>" required>
                    </div>
                    <div class="col-md-6 finance-money-field">
                        <label class="form-label" for="interest_amount">Amount <span class="finance-money-currency">LKR</span></label>
                        <input class="form-control finance-money-input" id="interest_amount" name="amount" data-finance-money data-money-positive="1" required value="<?php echo h($fieldVal('bank_interest', '', $postedAction, $postedAmount)); ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="interest_description">Interest note</label>
                        <input class="form-control" id="interest_description" name="description" required maxlength="200" placeholder="e.g. Quarterly savings interest" value="<?php echo h($fieldVal('bank_interest', '', $postedAction, $postedDesc)); ?>">
                    </div>
                </div>
                <div class="d-flex gap-2 mt-3">
                    <button class="btn btn-primary" type="submit">Record bank interest</button>
                    <button class="btn btn-outline-secondary" type="reset">Clear</button>
                </div>
            </form>
        </div>
    </div>
    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <form method="post" class="ks-sheet" data-finance-form novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="create_account">
                <h3 class="finance-transfer-title">Add a bank account</h3>
                <p class="hint">Use this for another current account, a savings account, or a fixed deposit. An existing fixed deposit is entered with an opening balance and does not reduce the primary account. A new placement uses the transfer form.</p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="account_kind">Kind</label>
                        <select class="form-select" id="account_kind" name="account_kind">
                            <option value="current">Current</option>
                            <option value="savings">Savings</option>
                            <option value="fixed_deposit">Fixed deposit</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="new_bank_name">Bank</label>
                        <input class="form-control" id="new_bank_name" name="bank_name" maxlength="120" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="branch_name">Branch</label>
                        <input class="form-control" id="branch_name" name="branch_name" maxlength="120" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="account_name">Account name</label>
                        <input class="form-control" id="account_name" name="account_name" maxlength="150" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="account_number">Account number</label>
                        <input class="form-control" id="account_number" name="account_number" maxlength="80" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="fd_reference">Certificate / receipt no.</label>
                        <input class="form-control" id="fd_reference" name="fd_reference" maxlength="80">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="fd_start">FD start</label>
                        <input type="date" class="form-control" id="fd_start" name="fd_start">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="fd_maturity">FD maturity</label>
                        <input type="date" class="form-control" id="fd_maturity" name="fd_maturity">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="fd_rate">Annual rate %</label>
                        <input class="form-control" id="fd_rate" name="fd_rate" maxlength="20">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="open_date">Opening date</label>
                        <input type="date" class="form-control" id="open_date" name="transfer_date" value="<?php echo h(date('Y-m-d')); ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="open_amount">Opening balance</label>
                        <input class="form-control" id="open_amount" name="amount" inputmode="decimal" placeholder="0.00">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="acct_notes">Notes</label>
                        <input class="form-control" id="acct_notes" name="notes" maxlength="255">
                    </div>
                </div>
                <button class="btn btn-primary mt-3" type="submit">Save account</button>
            </form>
        </div>
        <div class="col-lg-6">
            <form method="post" class="ks-sheet" data-finance-form novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="transfer">
                <h3 class="finance-transfer-title">Transfer between accounts</h3>
                <p class="hint">Place a fixed deposit, move money back when it matures, or transfer between current accounts. Total assets stay the same.</p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="from_account_id">From</label>
                        <select class="form-select" id="from_account_id" name="from_account_id">
                            <?php foreach ($districtBanks as $b): ?>
                                <option value="<?php echo (int) $b['id']; ?>"<?php echo (int) $b['is_primary'] === 1 ? ' selected' : ''; ?>><?php echo h(finance_bank_label($b)); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="to_account_id">To</label>
                        <select class="form-select" id="to_account_id" name="to_account_id">
                            <?php foreach ($districtBanks as $b): ?>
                                <option value="<?php echo (int) $b['id']; ?>"><?php echo h(finance_bank_label($b) . ' · ' . finance_bank_kind_label((string) $b['account_kind'])); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="xfer_date">Date</label>
                        <input type="date" class="form-control" id="xfer_date" name="transfer_date" value="<?php echo h(date('Y-m-d')); ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="xfer_amount">Amount</label>
                        <input class="form-control" id="xfer_amount" name="amount" required inputmode="decimal">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="xfer_desc">Purpose</label>
                        <input class="form-control" id="xfer_desc" name="description" maxlength="200" required placeholder="e.g. Place 12-month fixed deposit">
                    </div>
                </div>
                <button class="btn btn-primary mt-3" type="submit">Post transfer</button>
            </form>
        </div>
    </div>
    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <form method="post" class="ks-sheet" data-finance-form novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="opening">
                <h3 class="finance-transfer-title">Opening balance</h3>
                <p class="hint">Use this when a fixed deposit or another account already exists at the bank. The amount is added to that account only. The primary account is left as it is.</p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="opening_bank">Account</label>
                        <?php $bankSelect('opening_bank', $districtBanks, false); ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="opening_date">Date</label>
                        <input type="date" class="form-control" id="opening_date" name="transfer_date" value="<?php echo h(date('Y-m-d')); ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="opening_amount">Amount</label>
                        <input class="form-control" id="opening_amount" name="amount" required inputmode="decimal">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="opening_desc">Note</label>
                        <input class="form-control" id="opening_desc" name="description" maxlength="200" required placeholder="e.g. Fixed deposit already held">
                    </div>
                </div>
                <button class="btn btn-primary mt-3" type="submit">Post opening balance</button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <div class="ks-sheet">
        <h3 style="margin-top:0;">Recent cash / bank ledger</h3>
        <div class="table-responsive">
            <table class="table table-striped mb-0" data-ks-table data-ks-search="1"
                   data-export-title="Cash bank ledger" data-page-length="25" data-order-col="0" data-order-dir="desc">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Entry</th>
                        <th>Account</th>
                        <th>Type</th>
                        <th>Dir</th>
                        <th class="finance-amount">Amount (LKR)</th>
                        <th class="finance-amount">Balance after (LKR)</th>
                        <th>Description</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($ledger as $e): ?>
                    <tr>
                        <td data-order="<?php echo h($e['entry_date']); ?>"><?php echo h($e['entry_date']); ?></td>
                        <td><?php echo h($e['entry_no']); ?></td>
                        <td><?php echo h($e['account_code']); ?></td>
                        <td><?php echo h($e['entry_type']); ?></td>
                        <td><?php echo h($e['direction']); ?></td>
                        <td class="finance-amount" data-order="<?php echo h((string) $e['amount']); ?>"><?php echo h(finance_lkr($e['amount'])); ?></td>
                        <td class="finance-amount" data-order="<?php echo h((string) $e['balance_after']); ?>"><?php echo h(finance_lkr($e['balance_after'])); ?></td>
                        <td><?php echo h($e['description']); ?></td>
                    </tr>
                <?php endforeach; ?>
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
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
