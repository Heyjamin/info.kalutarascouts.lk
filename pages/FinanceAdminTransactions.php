<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/finance_admin.php';

require_admin();
ensure_finance_schema($conn);

$flash = flash_pull();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('finance-admin-tx', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $txType = request_enum('tx_type', ['invoice', 'credit_note', 'withdrawal', 'bank_transfer'], '');
        $txAction = request_enum('tx_action', ['edit', 'delete'], '');
        $txId = request_int('tx_id', 0);
        $remarks = request_string('remarks', 500);

        $res = ['ok' => false, 'error' => 'Invalid transaction request.'];
        if ($txId > 0 && $txType !== '' && $txAction !== '') {
            if ($txType === 'invoice') {
                $res = $txAction === 'delete'
                    ? finance_admin_delete_invoice($conn, $txId, $remarks)
                    : finance_admin_update_invoice($conn, $txId, [
                        'invoice_date' => request_date('invoice_date'),
                        'payer_name' => request_string('payer_name', 200),
                        'total_amount' => request_string('total_amount', 30),
                        'notes' => request_string('notes', 255),
                    ], $remarks);
            } elseif ($txType === 'credit_note') {
                $res = $txAction === 'delete'
                    ? finance_admin_delete_credit_note($conn, $txId, $remarks)
                    : finance_admin_update_credit_note($conn, $txId, [
                        'note_date' => request_date('note_date'),
                        'creditor_name' => request_string('creditor_name', 200),
                        'amount' => request_string('amount', 30),
                        'purpose' => request_string('purpose', 255),
                    ], $remarks);
            } elseif ($txType === 'withdrawal') {
                $res = $txAction === 'delete'
                    ? finance_admin_delete_withdrawal($conn, $txId, $remarks)
                    : finance_admin_update_withdrawal($conn, $txId, [
                        'request_date' => request_date('request_date'),
                        'payee_name' => request_string('payee_name', 200),
                        'amount' => request_string('amount', 30),
                        'pay_from' => request_enum('pay_from', ['cash', 'bank'], 'cash'),
                        'description' => request_string('description', 255),
                    ], $remarks);
            } elseif ($txType === 'bank_transfer') {
                $res = $txAction === 'delete'
                    ? finance_admin_delete_bank_transfer($conn, $txId, $remarks)
                    : finance_admin_update_bank_transfer($conn, $txId, [
                        'transfer_date' => request_date('transfer_date'),
                        'amount' => request_string('amount', 30),
                        'description' => request_string('description', 255),
                    ], $remarks);
            }
        }

        if (!empty($res['ok'])) {
            $verb = $txAction === 'delete' ? 'removed' : 'updated';
            flash_set('success', 'Transaction ' . $verb . ' successfully. Account balances recalculated and logged.');
            header('Location: FinanceAdminTransactions.php#' . rawurlencode($txType . 's'));
            exit();
        }
        $error = (string) ($res['error'] ?? 'Action failed.');
    }
}

$actType = request_enum('type', ['', 'invoice', 'credit_note', 'withdrawal', 'bank_transfer'], '', 'GET');
$actMode = request_enum('mode', ['', 'edit', 'delete'], '', 'GET');
$actId = request_int('id', 0, 'GET');
$selectedRow = null;
$selectedHasCensus = false;
$selectedLineCount = 0;

if ($actType !== '' && $actMode !== '' && $actId > 0) {
    $tableMap = [
        'invoice' => 'SELECT *, total AS total_amount FROM finance_invoice WHERE id = ? LIMIT 1',
        'credit_note' => 'SELECT *, credit_no AS note_no, credit_date AS note_date, (amount - amount_outstanding) AS settled_amount FROM finance_credit_note WHERE id = ? LIMIT 1',
        'withdrawal' => 'SELECT w.*, pv.voucher_no FROM finance_withdrawal w LEFT JOIN finance_payment_voucher pv ON pv.withdrawal_id = w.id WHERE w.id = ? LIMIT 1',
        'bank_transfer' => 'SELECT * FROM finance_bank_transfer WHERE id = ? LIMIT 1',
    ];
    $st = $conn->prepare($tableMap[$actType]);
    if ($st) {
        $st->bind_param('i', $actId);
        $st->execute();
        $selectedRow = $st->get_result()->fetch_assoc() ?: null;
        $st->close();
    }
    if ($selectedRow && $actType === 'invoice') {
        $ls = $conn->prepare('SELECT line_type FROM finance_invoice_line WHERE invoice_id = ?');
        if ($ls) {
            $ls->bind_param('i', $actId);
            $ls->execute();
            $lr = $ls->get_result();
            while ($lr && ($lrow = $lr->fetch_assoc())) {
                $selectedLineCount++;
                if (in_array((string) $lrow['line_type'], ['census_scout', 'census_leader', 'census_recruit'], true)) {
                    $selectedHasCensus = true;
                }
            }
            $ls->close();
        }
    }
}

$balances = finance_balances($conn);

// Load all 4 lists (DataTables handles pagination & search)
$invoices = [];
$r = @$conn->query('SELECT id, invoice_no, invoice_date, payer_type, payer_name, total AS total_amount, status, issued_by FROM finance_invoice ORDER BY id DESC');
while ($r && ($row = $r->fetch_assoc())) { $invoices[] = $row; }
if ($r) $r->free();

$creditNotes = [];
$r = @$conn->query('SELECT id, credit_no AS note_no, credit_date AS note_date, creditor_name, amount, (amount - amount_outstanding) AS settled_amount, status, purpose, recorded_by FROM finance_credit_note ORDER BY id DESC');
while ($r && ($row = $r->fetch_assoc())) { $creditNotes[] = $row; }
if ($r) $r->free();

$withdrawals = [];
$r = @$conn->query('SELECT w.id, pv.voucher_no, w.request_date, w.purpose_type, w.pay_from, w.payee_name, w.amount, w.status, w.description FROM finance_withdrawal w LEFT JOIN finance_payment_voucher pv ON pv.withdrawal_id = w.id ORDER BY w.id DESC');
while ($r && ($row = $r->fetch_assoc())) { $withdrawals[] = $row; }
if ($r) $r->free();

$bankTransfers = [];
$r = @$conn->query('SELECT id, transfer_date, transfer_kind, amount, description, recorded_by FROM finance_bank_transfer ORDER BY id DESC');
while ($r && ($row = $r->fetch_assoc())) { $bankTransfers[] = $row; }
if ($r) $r->free();

$auditLogs = [];
$r = @$conn->query("SELECT id, action, ref_type, ref_id, actor, detail_json, created_at FROM finance_audit_log WHERE action LIKE 'admin.%' ORDER BY id DESC LIMIT 100");
while ($r && ($row = $r->fetch_assoc())) { $auditLogs[] = $row; }
if ($r) $r->free();

$kindLabels = [
    'deposit' => 'Deposit (Cash → Bank)',
    'cash_draw' => 'Cash Draw (Bank → Cash)',
    'bank_charge' => 'Bank Charge (− Bank)',
    'bank_interest' => 'Bank Interest (+ Bank)',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Finance Transactions (Admin)</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('shield-alert', 'ks-icon', 20); ?> Manage Finance Transactions</h2>
            <p class="lede">Administrator-only corrections. Edits reverse old ledger posts and write new ones (append-only). Removals hard-delete ledger rows as an audited emergency override — prefer void on invoices/credit notes when possible. Every change needs remarks and is written to the audit log.</p>
        </div>
        <div class="ks-page-actions">
            <a class="btn btn-secondary" href="#invoices">Invoices</a>
            <a class="btn btn-secondary" href="#credit_notes">Credit notes</a>
            <a class="btn btn-secondary" href="#withdrawals">Vouchers</a>
            <a class="btn btn-secondary" href="#bank_transfers">Bank</a>
        </div>
    </div>

    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <div class="fin-kpi-grid">
        <div class="fin-kpi-card is-cash"><div class="fin-kpi-label">Cash on hand</div><div class="fin-kpi-val finance-amount"><?php echo h(finance_lkr($balances['cash_on_hand'])); ?></div><div class="fin-kpi-sub">District till balance</div></div>
        <div class="fin-kpi-card is-bank"><div class="fin-kpi-label">Bank balance</div><div class="fin-kpi-val finance-amount"><?php echo h(finance_lkr($balances['bank'])); ?></div><div class="fin-kpi-sub">District bank ledger</div></div>
        <div class="fin-kpi-card is-nhq"><div class="fin-kpi-label">Due to NHQ</div><div class="fin-kpi-val finance-amount"><?php echo h(finance_lkr($balances['due_to_nhq'])); ?></div><div class="fin-kpi-sub">Custodial census liability</div></div>
        <div class="fin-kpi-card is-cred"><div class="fin-kpi-label">Due to creditors</div><div class="fin-kpi-val finance-amount"><?php echo h(finance_lkr($balances['due_to_creditors'])); ?></div><div class="fin-kpi-sub">Open staff credit notes</div></div>
    </div>

    <?php if ($selectedRow): ?>
        <form method="post" class="ks-sheet mb-4" id="tx-action" data-finance-form data-finance-alert="finance-form-alert"
              data-ks-confirm="<?php echo $actMode === 'delete' ? 'Permanently remove this transaction?' : 'Save this correction?'; ?>"
              data-ks-confirm-detail="<?php echo $actMode === 'delete'
                  ? 'Ledger entries are removed and balances recalculate. Prefer void when available.'
                  : 'Old ledger posts reverse and new posts are written. Remarks are audited.'; ?>"
              data-ks-confirm-danger="<?php echo $actMode === 'delete' ? '1' : '0'; ?>"
              style="border-left:4px solid <?php echo $actMode === 'delete' ? '#dc2626' : '#2563eb'; ?>;">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="tx_type" value="<?php echo h($actType); ?>">
            <input type="hidden" name="tx_action" value="<?php echo h($actMode); ?>">
            <input type="hidden" name="tx_id" value="<?php echo (int) $actId; ?>">

            <h3 class="ks-sheet-title">
                <?php echo $actMode === 'delete' ? 'Remove' : 'Correct / Edit'; ?>
                <?php echo h(ucwords(str_replace('_', ' ', $actType))); ?> #<?php echo (int) $actId; ?>
            </h3>

            <?php if ($actMode === 'edit'): ?>
                <div class="row g-3 mb-3">
                    <?php if ($actType === 'invoice'): ?>
                        <div class="col-md-3">
                            <label class="form-label" for="tx_invoice_no">Invoice no.</label>
                            <input class="form-control" id="tx_invoice_no" readonly value="<?php echo h((string) ($selectedRow['invoice_no'] ?? '')); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="invoice_date">Invoice date *</label>
                            <input type="date" class="form-control" id="invoice_date" name="invoice_date" required value="<?php echo h((string) ($selectedRow['invoice_date'] ?? '')); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="payer_name">Payer name *</label>
                            <input class="form-control" id="payer_name" name="payer_name" required maxlength="200" value="<?php echo h((string) ($selectedRow['payer_name'] ?? '')); ?>">
                        </div>
                        <div class="col-md-2 finance-money-field">
                            <label class="form-label" for="total_amount">Amount (LKR)</label>
                            <?php if (!$selectedHasCensus && $selectedLineCount <= 1): ?>
                                <input class="form-control finance-money-input" id="total_amount" name="total_amount" data-finance-money data-money-positive="1" required value="<?php echo h(number_format((float) $selectedRow['total_amount'], 2, '.', '')); ?>">
                            <?php else: ?>
                                <input class="form-control" id="total_amount" readonly value="<?php echo h(number_format((float) $selectedRow['total_amount'], 2, '.', '')); ?>">
                                <div class="hint mt-1">Census / multi-line amount fixed; remove &amp; re-issue to change lines.</div>
                            <?php endif; ?>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="notes">Notes</label>
                            <input class="form-control" id="notes" name="notes" maxlength="255" value="<?php echo h((string) ($selectedRow['notes'] ?? '')); ?>">
                        </div>
                    <?php elseif ($actType === 'credit_note'): ?>
                        <div class="col-md-3">
                            <label class="form-label" for="tx_note_no">Note no.</label>
                            <input class="form-control" id="tx_note_no" readonly value="<?php echo h((string) ($selectedRow['note_no'] ?? '')); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="note_date">Date *</label>
                            <input type="date" class="form-control" id="note_date" name="note_date" required value="<?php echo h((string) ($selectedRow['note_date'] ?? '')); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="creditor_name">Creditor name *</label>
                            <input class="form-control" id="creditor_name" name="creditor_name" required maxlength="200" value="<?php echo h((string) ($selectedRow['creditor_name'] ?? '')); ?>">
                        </div>
                        <div class="col-md-2 finance-money-field">
                            <label class="form-label" for="amount">Amount (LKR) *</label>
                            <input class="form-control finance-money-input" id="amount" name="amount" data-finance-money data-money-positive="1" required value="<?php echo h(number_format((float) $selectedRow['amount'], 2, '.', '')); ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="purpose">Purpose</label>
                            <input class="form-control" id="purpose" name="purpose" maxlength="255" value="<?php echo h((string) ($selectedRow['purpose'] ?? '')); ?>">
                        </div>
                    <?php elseif ($actType === 'withdrawal'): ?>
                        <div class="col-md-3">
                            <label class="form-label" for="tx_voucher_ref">Voucher / Ref</label>
                            <input class="form-control" id="tx_voucher_ref" readonly value="<?php echo h((string) ($selectedRow['voucher_no'] ?? ('REQ #' . $actId))); ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" for="request_date">Date *</label>
                            <input type="date" class="form-control" id="request_date" name="request_date" required value="<?php echo h((string) ($selectedRow['request_date'] ?? '')); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="payee_name">Payee name *</label>
                            <input class="form-control" id="payee_name" name="payee_name" required maxlength="200" value="<?php echo h((string) ($selectedRow['payee_name'] ?? '')); ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" for="pay_from">Pay from *</label>
                            <select class="form-select" id="pay_from" name="pay_from" data-no-search="1">
                                <option value="cash" <?php echo ($selectedRow['pay_from'] ?? 'cash') === 'cash' ? 'selected' : ''; ?>>Cash</option>
                                <option value="bank" <?php echo ($selectedRow['pay_from'] ?? '') === 'bank' ? 'selected' : ''; ?>>Bank</option>
                            </select>
                        </div>
                        <div class="col-md-2 finance-money-field">
                            <label class="form-label" for="amount">Amount (LKR) *</label>
                            <input class="form-control finance-money-input" id="amount" name="amount" data-finance-money data-money-positive="1" required value="<?php echo h(number_format((float) $selectedRow['amount'], 2, '.', '')); ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="description">Description</label>
                            <input class="form-control" id="description" name="description" maxlength="255" value="<?php echo h((string) ($selectedRow['description'] ?? '')); ?>">
                        </div>
                    <?php elseif ($actType === 'bank_transfer'): ?>
                        <div class="col-md-3">
                            <label class="form-label" for="tx_transfer_kind">Type</label>
                            <input class="form-control" id="tx_transfer_kind" readonly value="<?php echo h($kindLabels[$selectedRow['transfer_kind']] ?? (string) $selectedRow['transfer_kind']); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="transfer_date">Date *</label>
                            <input type="date" class="form-control" id="transfer_date" name="transfer_date" required value="<?php echo h((string) ($selectedRow['transfer_date'] ?? '')); ?>">
                        </div>
                        <div class="col-md-2 finance-money-field">
                            <label class="form-label" for="amount">Amount (LKR) *</label>
                            <input class="form-control finance-money-input" id="amount" name="amount" data-finance-money data-money-positive="1" required value="<?php echo h(number_format((float) $selectedRow['amount'], 2, '.', '')); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="description">Description *</label>
                            <input class="form-control" id="description" name="description" required maxlength="255" value="<?php echo h((string) ($selectedRow['description'] ?? '')); ?>">
                        </div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="alert alert-warning mb-3">
                    <strong>Confirm permanent removal:</strong> This removes the transaction and its ledger entries and immediately recalculates Cash on hand, Bank, Due to NHQ, and Due to creditors.
                </div>
            <?php endif; ?>

            <div class="mb-3">
                <label class="form-label" for="tx_remarks">Admin remarks / reason *</label>
                <textarea class="form-control" id="tx_remarks" name="remarks" rows="2" required maxlength="500" placeholder="Explain why this transaction is being corrected or removed (saved in audit log)…"></textarea>
            </div>
            <div class="d-flex gap-2">
                <button class="btn <?php echo $actMode === 'delete' ? 'btn-danger' : 'btn-primary'; ?>" type="submit"
                        data-ks-confirm-ok="<?php echo $actMode === 'delete' ? 'Remove & recalculate' : 'Save & recalculate'; ?>">
                    <?php echo $actMode === 'delete' ? 'Confirm remove & recalculate' : 'Save correction & recalculate'; ?>
                </button>
                <a class="btn btn-secondary" href="FinanceAdminTransactions.php">Cancel</a>
            </div>
        </form>
    <?php endif; ?>

    <!-- 1. INVOICES -->
    <div class="ks-page-head" id="invoices">
        <div>
            <h3><?php echo ks_icon('receipt', 'ks-icon', 18); ?> Invoices (<?php echo count($invoices); ?>)</h3>
        </div>
    </div>
    <div class="ks-sheet p-0 ks-table-card mb-4">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-ks-scroll-x="1" data-page-length="10" data-export-title="Invoices">
            <thead>
            <tr>
                <th>Invoice No.</th>
                <th>Date</th>
                <th>Payer</th>
                <th>Type</th>
                <th class="text-end finance-amount">Amount (LKR)</th>
                <th>Status</th>
                <th>By</th>
                <th class="no-sort no-export">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($invoices as $row): ?>
                <tr>
                    <td><a href="InvoiceView.php?id=<?php echo (int) $row['id']; ?>"><?php echo h((string) $row['invoice_no']); ?></a></td>
                    <td class="text-nowrap"><?php echo h((string) $row['invoice_date']); ?></td>
                    <td><?php echo h((string) $row['payer_name']); ?></td>
                    <td><?php echo h((string) $row['payer_type']); ?></td>
                    <td class="text-end finance-amount"><?php echo h(finance_lkr($row['total_amount'])); ?></td>
                    <td><?php echo h((string) $row['status']); ?></td>
                    <td><?php echo h((string) ($row['issued_by'] ?? '')); ?></td>
                    <td class="text-nowrap no-export">
                        <a class="btn btn-sm btn-secondary" href="FinanceAdminTransactions.php?type=invoice&amp;mode=edit&amp;id=<?php echo (int) $row['id']; ?>#tx-action">Edit</a>
                        <a class="btn btn-sm btn-outline-danger" href="FinanceAdminTransactions.php?type=invoice&amp;mode=delete&amp;id=<?php echo (int) $row['id']; ?>#tx-action">Remove</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- 2. CREDIT NOTES -->
    <div class="ks-page-head" id="credit_notes">
        <div>
            <h3><?php echo ks_icon('hand-coins', 'ks-icon', 18); ?> Credit Notes (<?php echo count($creditNotes); ?>)</h3>
        </div>
    </div>
    <div class="ks-sheet p-0 ks-table-card mb-4">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-ks-scroll-x="1" data-page-length="10" data-export-title="Credit Notes">
            <thead>
            <tr>
                <th>Note No.</th>
                <th>Date</th>
                <th>Creditor</th>
                <th>Purpose</th>
                <th class="text-end finance-amount">Amount (LKR)</th>
                <th class="text-end finance-amount">Settled</th>
                <th>Status</th>
                <th class="no-sort no-export">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($creditNotes as $row): ?>
                <tr>
                    <td><a href="CreditNoteView.php?id=<?php echo (int) $row['id']; ?>"><?php echo h((string) $row['note_no']); ?></a></td>
                    <td class="text-nowrap"><?php echo h((string) $row['note_date']); ?></td>
                    <td><?php echo h((string) $row['creditor_name']); ?></td>
                    <td><?php echo h((string) ($row['purpose'] ?? '')); ?></td>
                    <td class="text-end finance-amount"><?php echo h(finance_lkr($row['amount'])); ?></td>
                    <td class="text-end finance-amount"><?php echo h(finance_lkr($row['settled_amount'])); ?></td>
                    <td><?php echo h((string) $row['status']); ?></td>
                    <td class="text-nowrap no-export">
                        <a class="btn btn-sm btn-secondary" href="FinanceAdminTransactions.php?type=credit_note&amp;mode=edit&amp;id=<?php echo (int) $row['id']; ?>#tx-action">Edit</a>
                        <a class="btn btn-sm btn-outline-danger" href="FinanceAdminTransactions.php?type=credit_note&amp;mode=delete&amp;id=<?php echo (int) $row['id']; ?>#tx-action">Remove</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- 3. VOUCHER PAYMENTS -->
    <div class="ks-page-head" id="withdrawals">
        <div>
            <h3><?php echo ks_icon('arrow-up-from-line', 'ks-icon', 18); ?> Voucher Payments (<?php echo count($withdrawals); ?>)</h3>
        </div>
    </div>
    <div class="ks-sheet p-0 ks-table-card mb-4">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-ks-scroll-x="1" data-page-length="10" data-export-title="Voucher Payments">
            <thead>
            <tr>
                <th>Voucher / ID</th>
                <th>Date</th>
                <th>Payee</th>
                <th>Purpose</th>
                <th>From</th>
                <th class="text-end finance-amount">Amount (LKR)</th>
                <th>Status</th>
                <th class="no-sort no-export">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($withdrawals as $row): ?>
                <tr>
                    <td class="text-nowrap"><?php echo h((string) ($row['voucher_no'] ?: ('#' . (int) $row['id']))); ?></td>
                    <td class="text-nowrap"><?php echo h((string) $row['request_date']); ?></td>
                    <td><?php echo h((string) $row['payee_name']); ?></td>
                    <td><?php echo h((string) $row['purpose_type']); ?></td>
                    <td><?php echo h(ucfirst((string) ($row['pay_from'] ?? 'cash'))); ?></td>
                    <td class="text-end finance-amount"><?php echo h(finance_lkr($row['amount'])); ?></td>
                    <td><?php echo h((string) $row['status']); ?></td>
                    <td class="text-nowrap no-export">
                        <a class="btn btn-sm btn-secondary" href="FinanceAdminTransactions.php?type=withdrawal&amp;mode=edit&amp;id=<?php echo (int) $row['id']; ?>#tx-action">Edit</a>
                        <a class="btn btn-sm btn-outline-danger" href="FinanceAdminTransactions.php?type=withdrawal&amp;mode=delete&amp;id=<?php echo (int) $row['id']; ?>#tx-action">Remove</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- 4. BANK TRANSACTIONS -->
    <div class="ks-page-head" id="bank_transfers">
        <div>
            <h3><?php echo ks_icon('landmark', 'ks-icon', 18); ?> Bank Transactions (<?php echo count($bankTransfers); ?>)</h3>
        </div>
    </div>
    <div class="ks-sheet p-0 ks-table-card mb-4">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-ks-scroll-x="1" data-page-length="10" data-export-title="Bank Transactions">
            <thead>
            <tr>
                <th>#</th>
                <th>Date</th>
                <th>Kind</th>
                <th>Description</th>
                <th class="text-end finance-amount">Amount (LKR)</th>
                <th>By</th>
                <th class="no-sort no-export">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($bankTransfers as $row): ?>
                <tr>
                    <td>#<?php echo (int) $row['id']; ?></td>
                    <td class="text-nowrap"><?php echo h((string) $row['transfer_date']); ?></td>
                    <td><?php echo h($kindLabels[$row['transfer_kind']] ?? (string) $row['transfer_kind']); ?></td>
                    <td><?php echo h((string) $row['description']); ?></td>
                    <td class="text-end finance-amount"><?php echo h(finance_lkr($row['amount'])); ?></td>
                    <td><?php echo h((string) ($row['recorded_by'] ?? '')); ?></td>
                    <td class="text-nowrap no-export">
                        <a class="btn btn-sm btn-secondary" href="FinanceAdminTransactions.php?type=bank_transfer&amp;mode=edit&amp;id=<?php echo (int) $row['id']; ?>#tx-action">Edit</a>
                        <a class="btn btn-sm btn-outline-danger" href="FinanceAdminTransactions.php?type=bank_transfer&amp;mode=delete&amp;id=<?php echo (int) $row['id']; ?>#tx-action">Remove</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- AUDIT LOG -->
    <div class="ks-page-head" id="audit-log">
        <div>
            <h3><?php echo ks_icon('history', 'ks-icon', 18); ?> Admin Correction &amp; Removal Log</h3>
        </div>
    </div>
    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-page-length="10" data-export-title="Finance Admin Audit Log">
            <thead>
            <tr>
                <th>When</th>
                <th>Actor</th>
                <th>Action</th>
                <th>Ref</th>
                <th>Remarks</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($auditLogs as $log):
                $detail = json_decode((string) ($log['detail_json'] ?? ''), true);
                $rem = is_array($detail) ? (string) ($detail['remarks'] ?? '') : '';
            ?>
                <tr>
                    <td class="text-nowrap"><?php echo h((string) $log['created_at']); ?></td>
                    <td><?php echo h((string) $log['actor']); ?></td>
                    <td><?php echo h((string) $log['action']); ?></td>
                    <td class="text-nowrap"><?php echo h((string) $log['ref_type'] . ' #' . (int) $log['ref_id']); ?></td>
                    <td><?php echo h($rem); ?></td>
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
<?php
$conn->close();
if (isset($conn_wdb) && $conn_wdb instanceof mysqli) {
    $conn_wdb->close();
}
