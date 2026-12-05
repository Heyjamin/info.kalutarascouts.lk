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
        $amount = finance_parse_money_input(request_string('amount', 20), false);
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
        } else {
            $result = finance_request_withdrawal($conn, $amount, $date, $desc, $ptype, $cy, $payeeRaw, $creditNoteId);
            if (!empty($result['ok'])) {
                flash_set('success', 'Payment request #' . (int) $result['id'] . ' submitted for authorization.');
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
            flash_set('success', 'Approved. Payment voucher #' . (int) ($result['voucher_id'] ?? 0) . ' issued.');
            header('Location: PaymentVoucherView.php?id=' . (int) ($result['voucher_id'] ?? 0));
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
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payments</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head"><div><h2>Payments from cash on hand</h2><p class="lede">Pay or buy from <strong>cash on hand</strong> only. Draw cash from the bank first if needed. Authorize then DC-approve — approval issues a payment voucher and deducts cash. Settle staff credit notes the same way after bank cash is available.</p></div>
        <div class="d-flex gap-2 flex-wrap">
            <a class="btn btn-secondary" href="FinanceCreditNotes.php">Credit notes</a>
            <a class="btn btn-secondary" href="Finance.php">Finance</a>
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
            · Due to creditors <?php echo h(finance_lkr(finance_account_balance($conn, 'due_to_creditors'))); ?>
            · Census <?php echo (int) $year; ?> collection is <strong><?php echo h($collection); ?></strong>
            · NHQ outstanding <?php echo h(finance_lkr($nhqOut)); ?>.
            <a href="FinanceCashBank.php">Draw cash from bank</a> if cash is low.</p>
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
            <div class="col-md-12">
                <label class="form-label" for="wd_description">Description / purpose</label>
                <input class="form-control" id="wd_description" name="description" required maxlength="200" value="<?php echo h($posted('description', $settleNote ? ('Settle credit ' . $settleNote['credit_no'] . ' — ' . $settleNote['creditor_name']) : '')); ?>">
            </div>
        </div>

        <h3 class="mt-4" style="font-size:1.05rem;">Payee</h3>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="payee_name">Payee name *</label>
                <input class="form-control" id="payee_name" name="payee_name" required maxlength="200" value="<?php echo h($prefill('payee_name', 'creditor_name')); ?>">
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
                    <th>Status</th>
                    <th>Purpose</th>
                    <th class="no-export no-sort no-print">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $w): ?>
                <tr>
                    <td data-order="<?php echo (int) $w['id']; ?>"><?php echo (int) $w['id']; ?></td>
                    <td data-order="<?php echo h($w['request_date']); ?>"><?php echo h($w['request_date']); ?></td>
                    <td class="finance-amount" data-order="<?php echo h((string) $w['amount']); ?>"><?php echo h(finance_lkr($w['amount'])); ?></td>
                    <td><?php echo h($w['payee_name'] ?? '—'); ?><?php if (!empty($w['payee_nic'])): ?><div class="hint mb-0"><?php echo h($w['payee_nic']); ?></div><?php endif; ?></td>
                    <td><?php echo h($w['purpose_type']); ?></td>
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
  purpose.addEventListener('change', syncPurpose);
  syncPurpose();
})();
</script>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
