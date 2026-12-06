<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);

$flash = flash_pull();
$error = '';
$balances = finance_balances($conn);
$headroom = finance_unrestricted_headroom($conn);

$postedAmount = '';
$postedDate = date('Y-m-d');
$postedDesc = '';
$postedAction = 'deposit';

$allowedActions = ['deposit', 'cash_draw', 'bank_charge', 'bank_interest'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && finance_can_collect($conn)) {
    $guardError = null;
    $postedAction = request_enum('do', $allowedActions, 'deposit');
    $postedAmount = request_string('amount', 20);
    $postedDate = request_string('transfer_date', 12) ?: date('Y-m-d');
    $postedDesc = request_string('description', 200);
    if (!form_guard('finance-deposit', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif (!valid_date($postedDate)) {
        $error = 'Enter a valid date.';
    } elseif ($postedDesc === '') {
        $error = match ($postedAction) {
            'cash_draw' => 'Enter the purpose of this cash draw.',
            'bank_charge' => 'Enter what this bank charge is for.',
            'bank_interest' => 'Enter a note for this bank interest credit.',
            default => 'Enter the purpose of this bank deposit.',
        };
    } else {
        $amount = finance_parse_money_input($postedAmount, false);
        if ($amount === null || $amount <= 0) {
            $error = 'Enter a valid positive LKR amount (numbers only, max 2 decimals).';
        } elseif ($postedAction === 'cash_draw') {
            $result = finance_draw_cash_from_bank($conn, $amount, $postedDate, $postedDesc);
            if (!empty($result['ok'])) {
                flash_set('success', 'Drew ' . finance_lkr($amount) . ' from bank to cash on hand.');
                header('Location: FinanceCashBank.php');
                exit();
            }
            $error = $result['error'] ?? 'Cash draw failed.';
        } elseif ($postedAction === 'bank_charge') {
            $result = finance_record_bank_charge($conn, $amount, $postedDate, $postedDesc);
            if (!empty($result['ok'])) {
                flash_set('success', 'Bank charge ' . finance_lkr($amount) . ' deducted from the district bank.');
                header('Location: FinanceCashBank.php');
                exit();
            }
            $error = $result['error'] ?? 'Bank charge failed.';
        } elseif ($postedAction === 'bank_interest') {
            $result = finance_record_bank_interest($conn, $amount, $postedDate, $postedDesc);
            if (!empty($result['ok'])) {
                flash_set('success', 'Bank interest ' . finance_lkr($amount) . ' added to the district bank.');
                header('Location: FinanceCashBank.php');
                exit();
            }
            $error = $result['error'] ?? 'Bank interest failed.';
        } else {
            $result = finance_deposit_to_bank($conn, $amount, $postedDate, $postedDesc);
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
$res = @$conn->query("SELECT * FROM finance_ledger_entry WHERE account_code IN ('cash_on_hand','bank') ORDER BY id DESC LIMIT 200");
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
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cash &amp; bank</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('landmark', 'ks-icon', 20); ?> Cash &amp; bank</h2>
            <p class="lede">Deposit or draw cash, and record bank statement charges or interest so the district bank balance stays matched.</p>
        </div>
        <a class="btn btn-secondary" href="Finance.php"><?php echo ks_icon('wallet', 'ks-icon', 16); ?> Finance</a>
    </div>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <div class="row g-3 mb-3 finance-balance-row">
        <div class="col-md-3">
            <div class="ks-sheet finance-balance-card">
                <div class="hint">Cash on hand</div>
                <strong class="finance-amount"><?php echo h(finance_lkr($balances['cash_on_hand'])); ?></strong>
            </div>
        </div>
        <div class="col-md-3">
            <div class="ks-sheet finance-balance-card">
                <div class="hint">Bank</div>
                <strong class="finance-amount"><?php echo h(finance_lkr($balances['bank'])); ?></strong>
            </div>
        </div>
        <div class="col-md-3">
            <div class="ks-sheet finance-balance-card">
                <div class="hint">Due to NHQ</div>
                <strong class="finance-amount"><?php echo h(finance_lkr($balances['due_to_nhq'])); ?></strong>
            </div>
        </div>
        <div class="col-md-3">
            <div class="ks-sheet finance-balance-card">
                <div class="hint">Bank draw headroom</div>
                <strong class="finance-amount"><?php echo h(finance_lkr($headroom)); ?></strong>
                <div class="hint finance-balance-meta">Bank less Due to NHQ</div>
            </div>
        </div>
    </div>

    <?php if (finance_can_collect($conn)): ?>
    <div class="row g-3 mb-3 finance-transfer-row">
        <div class="col-md-6">
            <form method="post" class="ks-sheet finance-transfer-card" data-finance-form data-finance-alert="finance-form-alert" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="deposit">
                <h3 class="finance-transfer-title"><?php echo ks_icon('arrow-down-to-line', 'ks-icon', 18); ?> Deposit cash to bank</h3>
                <p class="hint">Move cash on hand into the district bank account.</p>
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
                <button class="btn btn-primary finance-transfer-submit" type="submit">Record deposit</button>
            </form>
        </div>
        <div class="col-md-6">
            <form method="post" class="ks-sheet finance-transfer-card" data-finance-form data-finance-alert="finance-form-alert-draw" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="cash_draw">
                <h3 class="finance-transfer-title"><?php echo ks_icon('arrow-up-from-line', 'ks-icon', 18); ?> Draw cash from bank</h3>
                <p class="hint">ATM or counter withdrawal into cash on hand. Spend later with a payment voucher.</p>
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
                <button class="btn btn-primary finance-transfer-submit" type="submit">Record cash draw</button>
            </form>
        </div>
        <div class="col-md-6">
            <form method="post" class="ks-sheet finance-transfer-card" data-finance-form data-finance-alert="finance-form-alert-charge" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="bank_charge">
                <h3 class="finance-transfer-title"><?php echo ks_icon('circle-minus', 'ks-icon', 18); ?> Bank charges</h3>
                <p class="hint">Debit fees from the bank statement (service charge, stamp duty, etc.). Deducts the district bank balance only.</p>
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
                <button class="btn btn-primary finance-transfer-submit" type="submit">Record bank charge</button>
            </form>
        </div>
        <div class="col-md-6">
            <form method="post" class="ks-sheet finance-transfer-card" data-finance-form data-finance-alert="finance-form-alert-interest" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="bank_interest">
                <h3 class="finance-transfer-title"><?php echo ks_icon('circle-plus', 'ks-icon', 18); ?> Bank interest</h3>
                <p class="hint">Credit interest from the bank statement. Increases the district bank balance only.</p>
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
                <button class="btn btn-primary finance-transfer-submit" type="submit">Record bank interest</button>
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
