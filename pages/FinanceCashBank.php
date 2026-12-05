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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && finance_can_collect($conn)) {
    $guardError = null;
    $postedAction = request_enum('do', ['deposit', 'cash_draw'], 'deposit');
    $postedAmount = request_string('amount', 20);
    $postedDate = request_string('transfer_date', 12) ?: date('Y-m-d');
    $postedDesc = request_string('description', 200);
    if (!form_guard('finance-deposit', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif (!valid_date($postedDate)) {
        $error = 'Enter a valid date.';
    } elseif ($postedDesc === '') {
        $error = $postedAction === 'cash_draw'
            ? 'Enter the purpose of this cash draw.'
            : 'Enter the purpose of this bank deposit.';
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
    <div class="ks-page-head"><div><h2>Cash &amp; bank</h2><p class="lede">Bank holds deposits. Cash on hand holds undeposited receipts and cash drawn for spending. Deposit cash to bank, or draw cash from bank for payments.</p></div>
        <a class="btn btn-secondary" href="Finance.php">Finance</a></div>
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
                <h3 class="finance-transfer-title">Deposit cash to bank</h3>
                <p class="hint">Move cash on hand into the district bank account.</p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="deposit_date">Date</label>
                        <input type="date" class="form-control" id="deposit_date" name="transfer_date" value="<?php echo h($postedAction === 'deposit' ? $postedDate : date('Y-m-d')); ?>" required>
                    </div>
                    <div class="col-md-6 finance-money-field">
                        <label class="form-label" for="deposit_amount">Amount <span class="finance-money-currency">LKR</span></label>
                        <input class="form-control finance-money-input" id="deposit_amount" name="amount" data-finance-money data-money-positive="1" required value="<?php echo h($postedAction === 'deposit' ? $postedAmount : ''); ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="deposit_description">Purpose</label>
                        <input class="form-control" id="deposit_description" name="description" required maxlength="200" placeholder="e.g. Banking of census collections" value="<?php echo h($postedAction === 'deposit' ? $postedDesc : ''); ?>">
                    </div>
                </div>
                <button class="btn btn-primary finance-transfer-submit" type="submit">Record deposit</button>
            </form>
        </div>
        <div class="col-md-6">
            <form method="post" class="ks-sheet finance-transfer-card" data-finance-form data-finance-alert="finance-form-alert-draw" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="cash_draw">
                <h3 class="finance-transfer-title">Draw cash from bank</h3>
                <p class="hint">ATM or counter withdrawal into cash on hand. Spend later with a payment voucher.</p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="draw_date">Date</label>
                        <input type="date" class="form-control" id="draw_date" name="transfer_date" value="<?php echo h($postedAction === 'cash_draw' ? $postedDate : date('Y-m-d')); ?>" required>
                    </div>
                    <div class="col-md-6 finance-money-field">
                        <label class="form-label" for="draw_amount">Amount <span class="finance-money-currency">LKR</span></label>
                        <input class="form-control finance-money-input" id="draw_amount" name="amount" data-finance-money data-money-positive="1" required value="<?php echo h($postedAction === 'cash_draw' ? $postedAmount : ''); ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="draw_description">Purpose</label>
                        <input class="form-control" id="draw_description" name="description" required maxlength="200" placeholder="e.g. Cash for camp supplies" value="<?php echo h($postedAction === 'cash_draw' ? $postedDesc : ''); ?>">
                    </div>
                </div>
                <button class="btn btn-primary finance-transfer-submit" type="submit">Record cash draw</button>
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
