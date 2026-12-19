<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);

$flash = flash_pull();
$error = '';
$year = census_current_year($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    $action = request_enum('do', ['request', 'authorize', 'approve', 'reject'], '');
    if (!form_guard('finance-withdraw', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($action === 'request' && finance_can_collect($conn)) {
        $date = request_string('request_date', 12) ?: date('Y-m-d');
        $desc = request_string('description', 200);
        $ptype = request_enum('purpose_type', ['general', 'nhq_census', 'other_payment', 'staff_credit_settle'], 'general');
        $cy = $ptype === 'nhq_census' ? request_int('census_year', $year) : null;
        $creditNoteId = $ptype === 'staff_credit_settle' ? request_int('credit_note_id', 0) : null;
        $payFrom = request_enum('pay_from', ['cash', 'bank'], 'cash');
        $bankAccountId = $payFrom === 'bank' ? request_int('bank_account_id', 0) : 0;
        $payMethod = $payFrom === 'bank'
            ? request_enum('pay_method', ['cash', 'bank_transfer', 'cheque'], 'bank_transfer')
            : 'cash';
        $chequeBookId = request_int('cheque_book_id', 0);
        $amount = finance_parse_money_input(request_string('amount', 20), false);
        $isStaff = request_string('is_staff', 5) === '1';
        $leaderId = request_int('leader_id', 0);
        $payeeRaw = [
            'name' => request_string('payee_name', 200),
            'address' => request_string('payee_address', 255),
            'phone' => request_string('payee_phone', 40),
            'email' => request_string('payee_email', 120),
            'nic' => request_string('payee_nic', 20),
            'bank_details' => request_string('payee_bank_details', 255),
        ];
        if (!valid_date($date)) {
            $error = 'Enter a valid request date.';
        } elseif ($desc === '') {
            $error = 'Enter a description / purpose for this withdrawal.';
        } elseif ($amount === null || $amount <= 0) {
            $error = 'Enter a valid positive LKR amount (numbers only, max 2 decimals).';
        } elseif ($ptype === 'nhq_census' && ($cy === null || $cy < 1900)) {
            $error = 'Enter a valid census year for NHQ remittance.';
        } elseif ($ptype === 'staff_credit_settle' && (int) $creditNoteId <= 0) {
            $error = 'Choose the staff credit note to settle.';
        } elseif ($isStaff && $ptype !== 'nhq_census' && $ptype !== 'staff_credit_settle') {
            if ($leaderId <= 0) {
                $error = 'Search and select a staff / leader payee.';
            } else {
                global $conn_wdb;
                $leader = ($conn_wdb instanceof mysqli) ? finance_resolve_leader_by_id($conn_wdb, $leaderId) : null;
                if (!$leader || (isset($leader['is_active']) && (int) $leader['is_active'] === 0)) {
                    $error = 'Selected staff / leader was not found or is inactive.';
                } else {
                    $fromLeader = finance_creditor_from_leader($leader);
                    foreach (['name', 'address', 'phone', 'email', 'nic'] as $field) {
                        if (trim((string) ($payeeRaw[$field] ?? '')) === '' && $fromLeader[$field] !== '') {
                            $payeeRaw[$field] = $fromLeader[$field];
                        }
                    }
                    if ($fromLeader['name'] !== '') {
                        $payeeRaw['name'] = $fromLeader['name'];
                    }
                    if ($payeeRaw['name'] === '') {
                        $error = 'Selected leader has no name on record.';
                    } else {
                        $result = finance_request_withdrawal($conn, $amount, $date, $desc, $ptype, $cy, $payeeRaw, $creditNoteId, $payFrom, $bankAccountId);
                        if (!empty($result['ok'])) {
                            $wdId = (int) $result['id'];
                            $msg = 'Payment request #' . $wdId . ' submitted for authorization.';
                            if (column_exists($conn, 'finance_withdrawal', 'pay_method')) {
                                $pm = $conn->real_escape_string($payMethod);
                                @$conn->query('UPDATE finance_withdrawal SET pay_method=\'' . $pm . '\' WHERE id=' . $wdId);
                            }
                            if ($payFrom === 'bank' && $payMethod === 'cheque' && $chequeBookId > 0 && function_exists('finance_cheque_issue')) {
                                $ch = finance_cheque_issue($conn, $chequeBookId, $date, (float) $amount, (string) ($payeeRaw['name'] ?? 'Payee'), $desc, 'withdrawal', $wdId);
                                if (!empty($ch['ok'])) {
                                    if (column_exists($conn, 'finance_withdrawal', 'cheque_id')) {
                                        @$conn->query('UPDATE finance_withdrawal SET cheque_id=' . (int) $ch['id'] . ' WHERE id=' . $wdId);
                                    }
                                    $msg = 'Payment request #' . $wdId . ' submitted; cheque #' . ($ch['cheque_no'] ?? '') . ' issued.';
                                } else {
                                    $msg .= ' Cheque not issued: ' . ($ch['error'] ?? 'failed');
                                }
                            }
                            flash_set('success', $msg);
                            header('Location: FinanceWithdrawals.php');
                            exit();
                        }
                        $error = $result['error'] ?? 'Request failed.';
                    }
                }
            }
        } else {
            $result = finance_request_withdrawal($conn, $amount, $date, $desc, $ptype, $cy, $payeeRaw, $creditNoteId, $payFrom, $bankAccountId);
            if (!empty($result['ok'])) {
                $wdId = (int) $result['id'];
                $msg = 'Payment request #' . $wdId . ' submitted for authorization.';
                if (column_exists($conn, 'finance_withdrawal', 'pay_method')) {
                    $pm = $conn->real_escape_string($payMethod);
                    @$conn->query('UPDATE finance_withdrawal SET pay_method=\'' . $pm . '\' WHERE id=' . $wdId);
                }
                if ($payFrom === 'bank' && $payMethod === 'cheque' && $chequeBookId > 0 && function_exists('finance_cheque_issue')) {
                    $ch = finance_cheque_issue($conn, $chequeBookId, $date, (float) $amount, (string) ($payeeRaw['name'] ?? 'Payee'), $desc, 'withdrawal', $wdId);
                    if (!empty($ch['ok'])) {
                        if (column_exists($conn, 'finance_withdrawal', 'cheque_id')) {
                            @$conn->query('UPDATE finance_withdrawal SET cheque_id=' . (int) $ch['id'] . ' WHERE id=' . $wdId);
                        }
                        $msg = 'Payment request #' . $wdId . ' submitted; cheque #' . ($ch['cheque_no'] ?? '') . ' issued.';
                    } else {
                        $msg .= ' Cheque not issued: ' . ($ch['error'] ?? 'failed');
                    }
                }
                flash_set('success', $msg);
                header('Location: FinanceWithdrawals.php');
                exit();
            }
            $error = $result['error'] ?? 'Request failed.';
        }
    } elseif ($action === 'authorize' && finance_can_authorize($conn)) {
        $id = request_int('id', 0);
        $result = finance_authorize_withdrawal($conn, $id);
        if (!empty($result['ok'])) {
            flash_set('success', 'Request #' . $id . ' authorized. Waiting for District Commissioner approval.');
            header('Location: FinanceWithdrawals.php');
            exit();
        }
        $error = $result['error'] ?? 'Authorize failed.';
    } elseif ($action === 'approve' && finance_can_dc_approve($conn)) {
        $id = request_int('id', 0);
        $result = finance_approve_withdrawal($conn, $id);
        if (!empty($result['ok'])) {
            $voucherId = (int) ($result['voucher_id'] ?? 0);
            // If bank+cheque was chosen but cheque was not issued at request time, try once after voucher create.
            if (function_exists('finance_cheque_issue') && column_exists($conn, 'finance_withdrawal', 'pay_method')) {
                $wd = finance_withdrawal_get($conn, $id);
                if ($wd
                    && (($wd['pay_from'] ?? '') === 'bank')
                    && (($wd['pay_method'] ?? '') === 'cheque')
                    && empty($wd['cheque_id'])
                ) {
                    $books = finance_cheque_books_list($conn, 'district', true);
                    $bookId = $books ? (int) $books[0]['id'] : 0;
                    if ($bookId > 0) {
                        $ch = finance_cheque_issue(
                            $conn,
                            $bookId,
                            date('Y-m-d'),
                            (float) $wd['amount'],
                            (string) ($wd['payee_name'] ?? 'Payee'),
                            (string) ($wd['description'] ?? ''),
                            'payment_voucher',
                            $voucherId
                        );
                        if (!empty($ch['ok'])) {
                            @$conn->query('UPDATE finance_withdrawal SET cheque_id=' . (int) $ch['id'] . ' WHERE id=' . (int) $id);
                            if ($voucherId > 0 && column_exists($conn, 'finance_payment_voucher', 'cheque_id')) {
                                @$conn->query('UPDATE finance_payment_voucher SET pay_method=\'cheque\', cheque_id=' . (int) $ch['id'] . ' WHERE id=' . $voucherId);
                            }
                        }
                    }
                } elseif ($wd && $voucherId > 0 && column_exists($conn, 'finance_payment_voucher', 'pay_method')) {
                    $pm = $conn->real_escape_string((string) ($wd['pay_method'] ?? 'cash'));
                    $chSql = !empty($wd['cheque_id']) ? (', cheque_id=' . (int) $wd['cheque_id']) : '';
                    @$conn->query('UPDATE finance_payment_voucher SET pay_method=\'' . $pm . '\'' . $chSql . ' WHERE id=' . $voucherId);
                }
            }
            flash_set('success', 'Approved. Payment voucher #' . $voucherId . ' issued.');
            header('Location: PaymentVoucherView.php?id=' . $voucherId);
            exit();
        }
        $error = $result['error'] ?? 'Approve failed.';
    } elseif ($action === 'reject' && (finance_can_authorize($conn) || finance_can_dc_approve($conn))) {
        $id = request_int('id', 0);
        $reason = request_string('reject_reason', 200);
        if ($id <= 0) {
            $error = 'Choose a withdrawal request to reject.';
        } elseif (trim($reason) === '') {
            $error = 'Enter a reject reason.';
        } else {
            $result = finance_reject_withdrawal($conn, $id, $reason);
            if (!empty($result['ok'])) {
                flash_set('success', 'Request #' . $id . ' rejected.');
                header('Location: FinanceWithdrawals.php');
                exit();
            }
            $error = $result['error'] ?? 'Reject failed.';
        }
    } else {
        $error = 'Not allowed for this action.';
    }
}

$rows = [];
$res = @$conn->query('SELECT * FROM finance_withdrawal ORDER BY id DESC LIMIT 80');
while ($res && ($row = $res->fetch_assoc())) {
    $rows[] = $row;
}
if ($res) {
    $res->free();
}
$nhqOut = census_nhq_outstanding($conn, $year);
$collection = census_collection_status($conn, $year);
$nhqPayeeName = finance_setting($conn, 'finance_nhq_payee_name', 'National Headquarters — Sri Lanka Scout Association');
$nhqPayeeDetails = finance_setting($conn, 'finance_nhq_payee_details', '');
$openCredits = finance_credit_notes_list($conn, 200, true);
$settleId = request_int('settle_credit', 0, 'GET');
$settleNote = $settleId > 0 ? finance_credit_note_get($conn, $settleId) : null;
if ($settleNote && !in_array((string) ($settleNote['status'] ?? ''), ['open', 'partially_settled'], true)) {
    $settleNote = null;
    $settleId = 0;
}
$defaultPurpose = $settleNote ? 'staff_credit_settle' : 'general';
$chequeBooks = function_exists('finance_cheque_books_list') ? finance_cheque_books_list($conn, 'district', true) : [];
$posted = static function (string $key, string $fallback = '') {
    return $_SERVER['REQUEST_METHOD'] === 'POST' ? request_string($key, 255) : $fallback;
};
$prefill = static function (string $key, string $fromNote = '') use ($posted, $settleNote) {
    $postVal = $posted($key);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        return $postVal;
    }
    if ($settleNote && $fromNote !== '') {
        return (string) ($settleNote[$fromNote] ?? '');
    }
    return $postVal;
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payments</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('arrow-up-from-line', 'ks-icon', 20); ?> Payment vouchers</h2>
            <p class="lede">Authorize then DC-approve to issue a voucher. By default the amount is deducted from <strong>cash on hand</strong>. Choose <strong>Deduct from bank</strong> only when the payment should come straight from the district bank.</p>
        </div>
        <div class="ks-page-actions">
            <a class="btn btn-secondary" href="FinanceCreditNotes.php"><?php echo ks_icon('hand-coins', 'ks-icon', 16); ?> Credit notes</a>
        </div>
    </div>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <?php if (finance_can_collect($conn)): ?>
    <form method="post" class="ks-sheet mb-3" id="finance-withdraw-request" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="request">
        <h3 style="margin-top:0;">New payment request</h3>
        <p class="hint">Cash on hand <?php echo h(finance_lkr(finance_cash_spendable($conn))); ?>
            · Bank <?php echo h(finance_lkr(finance_account_balance($conn, 'bank'))); ?>
            · Bank draw headroom <?php echo h(finance_lkr(finance_unrestricted_headroom($conn))); ?>
            · Due to creditors <?php echo h(finance_lkr(finance_account_balance($conn, 'due_to_creditors'))); ?>
            · Census <?php echo (int) $year; ?> collection is <strong><?php echo h($collection); ?></strong>
            · NHQ outstanding <?php echo h(finance_lkr($nhqOut)); ?>.
            <a href="FinanceCashBank.php">Cash &amp; bank</a> for deposits / draws.</p>
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label" for="request_date">Date</label>
                <input type="date" class="form-control" id="request_date" name="request_date" value="<?php echo h($posted('request_date', date('Y-m-d'))); ?>" required>
            </div>
            <div class="col-md-3 finance-money-field">
                <label class="form-label" for="wd_amount">Amount <span class="finance-money-currency">LKR</span></label>
                <input class="form-control finance-money-input" id="wd_amount" name="amount" data-finance-money data-money-positive="1" required value="<?php echo h($posted('amount', $settleNote ? (string) $settleNote['amount_outstanding'] : '')); ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="purpose_type">Purpose type</label>
                <select name="purpose_type" id="purpose_type" class="form-select" data-no-search="1">
                    <option value="general" <?php echo $posted('purpose_type', $defaultPurpose) === 'general' ? 'selected' : ''; ?>>General</option>
                    <option value="nhq_census" <?php echo $posted('purpose_type', $defaultPurpose) === 'nhq_census' ? 'selected' : ''; ?>>Pay NHQ (census)</option>
                    <option value="other_payment" <?php echo $posted('purpose_type', $defaultPurpose) === 'other_payment' ? 'selected' : ''; ?>>Other payment</option>
                    <option value="staff_credit_settle" <?php echo $posted('purpose_type', $defaultPurpose) === 'staff_credit_settle' ? 'selected' : ''; ?>>Settle staff credit</option>
                </select>
            </div>
            <div class="col-md-3" id="census_year_wrap">
                <label class="form-label" for="census_year">Census year (NHQ)</label>
                <input type="number" class="form-control" id="census_year" name="census_year" min="1900" max="2100" data-finance-int value="<?php echo (int) ($posted('census_year') !== '' ? $posted('census_year') : (string) $year); ?>">
            </div>
            <div class="col-md-6" id="credit_note_wrap" hidden>
                <label class="form-label" for="credit_note_id">Credit note to settle</label>
                <select class="form-select" id="credit_note_id" name="credit_note_id" data-no-search="1">
                    <option value="">— Choose open credit note —</option>
                    <?php foreach ($openCredits as $cn): ?>
                        <option value="<?php echo (int) $cn['id']; ?>"
                            data-amount="<?php echo h((string) $cn['amount_outstanding']); ?>"
                            data-name="<?php echo h($cn['creditor_name']); ?>"
                            data-address="<?php echo h($cn['creditor_address']); ?>"
                            data-phone="<?php echo h($cn['creditor_phone']); ?>"
                            data-email="<?php echo h((string) ($cn['creditor_email'] ?? '')); ?>"
                            data-nic="<?php echo h($cn['creditor_nic']); ?>"
                            data-bank="<?php echo h((string) ($cn['creditor_bank_details'] ?? '')); ?>"
                            data-purpose="<?php echo h('Settle credit ' . $cn['credit_no'] . ' — ' . $cn['creditor_name']); ?>"
                            <?php echo (int) $posted('credit_note_id', (string) $settleId) === (int) $cn['id'] ? 'selected' : ''; ?>>
                            <?php echo h($cn['credit_no'] . ' · ' . $cn['creditor_name'] . ' · out ' . finance_lkr($cn['amount_outstanding'])); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="wd_description">Description / purpose</label>
                <input class="form-control" id="wd_description" name="description" required maxlength="200" value="<?php echo h($posted('description', $settleNote ? ('Settle credit ' . $settleNote['credit_no'] . ' — ' . $settleNote['creditor_name']) : '')); ?>">
            </div>
            <div class="col-md-6">
                <span class="form-label d-block">Deduct from</span>
                <?php $payFromPosted = $posted('pay_from', 'cash'); ?>
                <div class="d-flex flex-wrap gap-3 mt-1">
                    <label class="form-check mb-0">
                        <input class="form-check-input" type="radio" name="pay_from" id="pay_from_cash" value="cash" <?php echo $payFromPosted !== 'bank' ? 'checked' : ''; ?>>
                        <span class="form-check-label">Cash on hand</span>
                    </label>
                    <label class="form-check mb-0">
                        <input class="form-check-input" type="radio" name="pay_from" id="pay_from_bank" value="bank" <?php echo $payFromPosted === 'bank' ? 'checked' : ''; ?>>
                        <span class="form-check-label">Bank account</span>
                    </label>
                </div>
                <p class="hint mb-0 mt-1">Cash on hand is the default. Bank deducts a current or savings account. The primary account is selected unless you choose another.</p>
                <div class="mt-2" id="pay_bank_wrap" <?php echo $payFromPosted === 'bank' ? '' : 'hidden'; ?>>
                    <label class="form-label" for="bank_account_id">Bank account</label>
                    <select class="form-select" id="bank_account_id" name="bank_account_id">
                        <?php foreach (finance_bank_accounts($conn, 'district', true) as $b): ?>
                            <?php if (!finance_bank_is_spendable($b)) { continue; } ?>
                            <option value="<?php echo (int) $b['id']; ?>"<?php echo (int) $b['is_primary'] === 1 ? ' selected' : ''; ?>><?php echo h(finance_bank_label($b)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="col-md-6" id="pay_method_wrap" <?php echo $payFromPosted === 'bank' ? '' : 'hidden'; ?>>
                <span class="form-label d-block">Bank pay method</span>
                <?php $payMethodPosted = $posted('pay_method', 'bank_transfer'); ?>
                <div class="d-flex flex-wrap gap-3 mt-1">
                    <label class="form-check mb-0">
                        <input class="form-check-input" type="radio" name="pay_method" value="cash" <?php echo $payMethodPosted === 'cash' ? 'checked' : ''; ?>>
                        <span class="form-check-label">Cash</span>
                    </label>
                    <label class="form-check mb-0">
                        <input class="form-check-input" type="radio" name="pay_method" value="bank_transfer" <?php echo $payMethodPosted === 'bank_transfer' || $payMethodPosted === '' ? 'checked' : ''; ?>>
                        <span class="form-check-label">Bank transfer</span>
                    </label>
                    <label class="form-check mb-0">
                        <input class="form-check-input" type="radio" name="pay_method" value="cheque" <?php echo $payMethodPosted === 'cheque' ? 'checked' : ''; ?>>
                        <span class="form-check-label">Cheque</span>
                    </label>
                </div>
                <div class="mt-2" id="cheque_book_wrap" <?php echo $payMethodPosted === 'cheque' ? '' : 'hidden'; ?>>
                    <label class="form-label" for="cheque_book_id">Cheque book</label>
                    <select class="form-select" id="cheque_book_id" name="cheque_book_id" data-no-search="1">
                        <option value="">— Choose book —</option>
                        <?php foreach ($chequeBooks as $b): ?>
                            <option value="<?php echo (int) $b['id']; ?>" <?php echo (int) $posted('cheque_book_id') === (int) $b['id'] ? 'selected' : ''; ?>>
                                <?php echo h($b['book_name'] . ' · next ' . $b['next_no']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <h3 class="mt-4" style="font-size:1.05rem;">Payee</h3>
        <?php
        $isStaffPosted = $posted('is_staff') === '1'
            && $posted('purpose_type', $defaultPurpose) !== 'nhq_census'
            && $posted('purpose_type', $defaultPurpose) !== 'staff_credit_settle';
        ?>
        <div class="form-check mb-3" id="payee_staff_check_wrap">
            <input class="form-check-input" type="checkbox" name="is_staff" id="is_staff" value="1" <?php echo $isStaffPosted ? 'checked' : ''; ?>>
            <label class="form-check-label" for="is_staff">Is Staff?</label>
        </div>
        <div class="row g-3">
            <div class="col-md-12" id="staff_search_wrap" <?php echo $isStaffPosted ? '' : 'hidden'; ?>>
                <label class="form-label" for="staff_pick">Search staff / leader *</label>
                <select id="staff_pick" data-no-search="1" placeholder="Click to browse or type a name, registration, or NIC…"></select>
                <input type="hidden" name="leader_id" id="leader_id" value="<?php echo h($posted('leader_id')); ?>">
                <p class="hint mb-0 mt-1">Click to browse staff, then type to filter. Details fill from the leaders database — complete any blanks if needed.</p>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="payee_name">Payee name *</label>
                <input class="form-control" id="payee_name" name="payee_name" required maxlength="200" value="<?php echo h($prefill('payee_name', 'creditor_name')); ?>" <?php echo $isStaffPosted ? 'readonly' : ''; ?>>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="payee_nic">NIC *</label>
                <input class="form-control ks-upper" id="payee_nic" name="payee_nic" required maxlength="20" placeholder="123456789V or 12 digits" value="<?php echo h($prefill('payee_nic', 'creditor_nic')); ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="payee_phone">Contact number *</label>
                <input class="form-control" id="payee_phone" name="payee_phone" required maxlength="40" value="<?php echo h($prefill('payee_phone', 'creditor_phone')); ?>">
            </div>
            <div class="col-md-12">
                <label class="form-label" for="payee_address">Address *</label>
                <input class="form-control" id="payee_address" name="payee_address" required maxlength="255" value="<?php echo h($prefill('payee_address', 'creditor_address')); ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="payee_email">Email (optional)</label>
                <input class="form-control" id="payee_email" name="payee_email" type="email" maxlength="120" value="<?php echo h($prefill('payee_email', 'creditor_email')); ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="payee_bank_details">Bank details (optional)</label>
                <input class="form-control" id="payee_bank_details" name="payee_bank_details" maxlength="255" placeholder="Bank / branch / account no." value="<?php echo h($prefill('payee_bank_details', 'creditor_bank_details')); ?>">
            </div>
        </div>
        <button class="btn btn-primary mt-3" type="submit">Submit for authorization</button>
    </form>
    <?php endif; ?>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1"
               data-export-title="Withdrawals" data-page-length="25" data-order-col="0" data-order-dir="desc">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Date</th>
                    <th class="finance-amount">Amount (LKR)</th>
                    <th>Payee</th>
                    <th>Type</th>
                    <th>From</th>
                    <th>Status</th>
                    <th>Purpose</th>
                    <th class="no-export no-sort no-print">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $w): ?>
                <?php $fromLabel = (($w['pay_from'] ?? 'cash') === 'bank') ? 'Bank' : 'Cash'; ?>
                <tr>
                    <td data-order="<?php echo (int) $w['id']; ?>"><?php echo (int) $w['id']; ?></td>
                    <td data-order="<?php echo h($w['request_date']); ?>"><?php echo h($w['request_date']); ?></td>
                    <td class="finance-amount" data-order="<?php echo h((string) $w['amount']); ?>"><?php echo h(finance_lkr($w['amount'])); ?></td>
                    <td><?php echo h($w['payee_name'] ?? '—'); ?><?php if (!empty($w['payee_nic'])): ?><div class="hint mb-0"><?php echo h($w['payee_nic']); ?></div><?php endif; ?></td>
                    <td><?php echo h($w['purpose_type']); ?></td>
                    <td><?php echo h($fromLabel); ?></td>
                    <td><?php echo h($w['status']); ?></td>
                    <td><?php echo h($w['description']); ?></td>
                    <td class="no-export no-print text-nowrap">
                        <?php if ($w['voucher_id']): ?>
                            <a class="btn btn-sm btn-secondary" href="PaymentVoucherView.php?id=<?php echo (int) $w['voucher_id']; ?>">Voucher</a>
                        <?php endif; ?>
                        <?php if ($w['status'] === 'pending_auth' && finance_can_authorize($conn)): ?>
                            <form method="post" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="do" value="authorize"><input type="hidden" name="id" value="<?php echo (int) $w['id']; ?>">
                                <button class="btn btn-sm btn-primary" type="submit">Authorize</button></form>
                        <?php endif; ?>
                        <?php if (in_array($w['status'], ['authorized', 'pending_dc'], true) && finance_can_dc_approve($conn)): ?>
                            <form method="post" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="do" value="approve"><input type="hidden" name="id" value="<?php echo (int) $w['id']; ?>">
                                <button class="btn btn-sm btn-primary" type="submit">DC approve</button></form>
                        <?php endif; ?>
                        <?php if (in_array($w['status'], ['pending_auth', 'authorized', 'pending_dc'], true) && (finance_can_authorize($conn) || finance_can_dc_approve($conn))): ?>
                            <form method="post" class="d-inline finance-reject-form" data-finance-form data-finance-alert="finance-form-alert" novalidate>
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="do" value="reject">
                                <input type="hidden" name="id" value="<?php echo (int) $w['id']; ?>">
                                <input class="form-control form-control-sm d-inline-block mb-1" style="width:9rem" name="reject_reason" maxlength="200" required placeholder="Reject reason" aria-label="Reject reason">
                                <button class="btn btn-sm btn-secondary" type="submit">Reject</button>
                            </form>
                        <?php endif; ?>
                    </td>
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
<script>
(function () {
  var purpose = document.getElementById('purpose_type');
  var nameEl = document.getElementById('payee_name');
  var addrEl = document.getElementById('payee_address');
  var phoneEl = document.getElementById('payee_phone');
  var nicEl = document.getElementById('payee_nic');
  var emailEl = document.getElementById('payee_email');
  var bankEl = document.getElementById('payee_bank_details');
  var amountEl = document.getElementById('wd_amount');
  var descEl = document.getElementById('wd_description');
  var censusWrap = document.getElementById('census_year_wrap');
  var creditWrap = document.getElementById('credit_note_wrap');
  var creditSel = document.getElementById('credit_note_id');
  var isStaff = document.getElementById('is_staff');
  var staffCheckWrap = document.getElementById('payee_staff_check_wrap');
  var searchWrap = document.getElementById('staff_search_wrap');
  var staffPick = document.getElementById('staff_pick');
  var leaderId = document.getElementById('leader_id');
  var staffTs = null;
  if (!purpose || !nameEl || !addrEl) return;
  var nhqName = <?php echo json_encode($nhqPayeeName, JSON_UNESCAPED_UNICODE); ?>;
  var nhqAddr = <?php echo json_encode($nhqPayeeDetails, JSON_UNESCAPED_UNICODE); ?>;
  var touched = { name: nameEl.value.trim() !== '', address: addrEl.value.trim() !== '' };
  nameEl.addEventListener('input', function () { touched.name = true; });
  addrEl.addEventListener('input', function () { touched.address = true; });

  function setPayeeLocked(locked) {
    [nameEl, addrEl, phoneEl, nicEl, emailEl, bankEl].forEach(function (el) {
      if (!el) return;
      el.readOnly = !!locked;
    });
  }

  function applyLeader(item) {
    if (!item) {
      if (leaderId) leaderId.value = '';
      return;
    }
    if (leaderId) leaderId.value = item.id || '';
    nameEl.value = item.name || '';
    nameEl.setAttribute('readonly', 'readonly');
    if (nicEl && item.nic) nicEl.value = String(item.nic).toUpperCase();
    if (phoneEl && item.phone) phoneEl.value = item.phone;
    if (addrEl && item.address) addrEl.value = item.address;
    if (emailEl && item.email) emailEl.value = item.email;
    touched.name = true;
    touched.address = true;
  }

  function clearStaffPayee() {
    if (leaderId) leaderId.value = '';
    if (staffTs) {
      staffTs.clear(true);
      staffTs.clearOptions();
    }
    [nameEl, addrEl, phoneEl, nicEl, emailEl, bankEl].forEach(function (el) {
      if (!el) return;
      el.value = '';
      el.removeAttribute('readonly');
    });
    touched.name = false;
    touched.address = false;
  }

  function loadLeaders(query, callback) {
    fetch('FinancePayerSearch.php?type=leader&q=' + encodeURIComponent(query || ''), {
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' }
    })
      .then(function (r) { return r.json(); })
      .then(function (data) { callback((data && data.results) || []); })
      .catch(function () { callback(); });
  }

  function initStaffSearch() {
    if (!staffPick || typeof TomSelect === 'undefined') return;
    if (staffTs) return;
    if (staffPick.tomselect) {
      try { staffPick.tomselect.destroy(); } catch (e) {}
    }
    var staffCfg = {
      valueField: 'id',
      labelField: 'label',
      searchField: ['label', 'name', 'reg', 'nic', 'group'],
      create: false,
      maxOptions: 50,
      loadThrottle: 200,
      preload: 'focus',
      openOnFocus: true,
      dropdownParent: 'body',
      placeholder: staffPick.getAttribute('placeholder') || 'Search…',
      plugins: ['dropdown_input'],
      shouldLoad: function () { return true; },
      load: function (query, callback) { loadLeaders(query || '', callback); },
      render: {
        option: function (item, escape) {
          var meta = [item.reg, item.nic ? ('NIC ' + item.nic) : '', item.group].filter(Boolean).join(' · ');
          return '<div><strong>' + escape(item.name || item.label) + '</strong>' +
            (meta ? '<div class="text-muted" style="font-size:.8rem">' + escape(meta) + '</div>' : '') +
            '</div>';
        },
        item: function (item, escape) {
          return '<div>' + escape(item.label || item.name || '') + '</div>';
        },
        no_results: function () { return '<div class="no-results">No matches</div>'; },
        loading: function () { return '<div class="no-results">Searching…</div>'; }
      },
      onChange: function (value) {
        applyLeader(value ? (this.options[value] || null) : null);
      },
      onInitialize: function () {
        this.wrapper.classList.add('ks-tomselect');
        this.wrapper.classList.add('ks-staff-pick');
      },
      onDropdownOpen: function () {
        if (typeof window.ksPinTomSelectDropdown === 'function') {
          window.ksPinTomSelectDropdown(this);
        }
        if (Object.keys(this.options).length === 0) {
          this.load('');
        }
      },
      onFocus: function () {
        if (!this.isOpen) this.open();
      }
    };
    if (typeof window.ksTomSelectSettings === 'function') {
      staffCfg = window.ksTomSelectSettings(staffCfg);
    }
    staffTs = new TomSelect(staffPick, staffCfg);
  }

  function syncStaffMode(fromToggle) {
    var purposeLocksStaff = purpose.value === 'nhq_census' || purpose.value === 'staff_credit_settle';
    var on = !purposeLocksStaff && !!(isStaff && isStaff.checked);
    if (staffCheckWrap) staffCheckWrap.hidden = purposeLocksStaff;
    if (searchWrap) searchWrap.hidden = !on;
    if (purposeLocksStaff) {
      if (isStaff) isStaff.checked = false;
      if (leaderId) leaderId.value = '';
      if (staffTs) {
        staffTs.clear(true);
        staffTs.clearOptions();
      }
      return;
    }
    if (!on) {
      if (fromToggle) clearStaffPayee();
      else nameEl.removeAttribute('readonly');
      return;
    }
    nameEl.setAttribute('readonly', 'readonly');
    initStaffSearch();
    if (staffTs) {
      window.setTimeout(function () {
        try { staffTs.positionDropdown(); } catch (e) {}
        staffTs.focus();
        staffTs.open();
        staffTs.load('');
      }, 30);
    }
  }

  function applyCreditOption(opt) {
    if (!opt) return;
    if (amountEl) amountEl.value = opt.getAttribute('data-amount') || '';
    if (descEl && (!descEl.value.trim() || descEl.value.indexOf('Settle credit') === 0)) {
      descEl.value = opt.getAttribute('data-purpose') || '';
    }
    nameEl.value = opt.getAttribute('data-name') || '';
    addrEl.value = opt.getAttribute('data-address') || '';
    if (phoneEl) phoneEl.value = opt.getAttribute('data-phone') || '';
    if (nicEl) nicEl.value = opt.getAttribute('data-nic') || '';
    if (emailEl) emailEl.value = opt.getAttribute('data-email') || '';
    if (bankEl) bankEl.value = opt.getAttribute('data-bank') || '';
    touched.name = true;
    touched.address = true;
  }

  function syncPurpose() {
    var isNhq = purpose.value === 'nhq_census';
    var isSettle = purpose.value === 'staff_credit_settle';
    if (censusWrap) censusWrap.hidden = isSettle;
    if (creditWrap) creditWrap.hidden = !isSettle;
    if (creditSel) creditSel.required = isSettle;
    setPayeeLocked(isSettle);
    syncStaffMode(false);
    if (isNhq) {
      if (!touched.name || nameEl.value.trim() === '') nameEl.value = nhqName || '';
      if (!touched.address || addrEl.value.trim() === '') addrEl.value = nhqAddr || '';
    }
    if (isSettle && creditSel && creditSel.selectedOptions.length) {
      applyCreditOption(creditSel.selectedOptions[0]);
    }
  }

  if (creditSel) {
    creditSel.addEventListener('change', function () {
      if (purpose.value !== 'staff_credit_settle') return;
      applyCreditOption(creditSel.selectedOptions[0]);
    });
  }
  if (isStaff) {
    isStaff.addEventListener('change', function () { syncStaffMode(true); });
  }
  if (isStaff && isStaff.checked) initStaffSearch();
  purpose.addEventListener('change', syncPurpose);
  syncPurpose();

  var payFromBank = document.getElementById('pay_from_bank');
  var payFromCash = document.getElementById('pay_from_cash');
  var payMethodWrap = document.getElementById('pay_method_wrap');
  var payBankWrap = document.getElementById('pay_bank_wrap');
  var chequeBookWrap = document.getElementById('cheque_book_wrap');
  function syncPayMethod() {
    var fromBank = !!(payFromBank && payFromBank.checked);
    if (payMethodWrap) payMethodWrap.hidden = !fromBank;
    if (payBankWrap) payBankWrap.hidden = !fromBank;
    var chequeOn = false;
    document.querySelectorAll('input[name="pay_method"]').forEach(function (r) {
      if (r.checked && r.value === 'cheque') chequeOn = true;
    });
    if (chequeBookWrap) chequeBookWrap.hidden = !(fromBank && chequeOn);
  }
  if (payFromBank) payFromBank.addEventListener('change', syncPayMethod);
  if (payFromCash) payFromCash.addEventListener('change', syncPayMethod);
  document.querySelectorAll('input[name="pay_method"]').forEach(function (r) {
    r.addEventListener('change', syncPayMethod);
  });
  syncPayMethod();
})();
</script>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
