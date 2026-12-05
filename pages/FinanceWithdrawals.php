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
        $amount = (float) str_replace(',', '', request_string('amount', 20));
        $date = request_string('request_date', 12) ?: date('Y-m-d');
        $desc = request_string('description', 200);
        $ptype = request_enum('purpose_type', ['general', 'nhq_census', 'other_payment'], 'general');
        $cy = $ptype === 'nhq_census' ? request_int('census_year', $year) : null;
        $result = finance_request_withdrawal($conn, $amount, $date, $desc, $ptype, $cy);
        if (!empty($result['ok'])) {
            flash_set('success', 'Withdrawal request #' . (int) $result['id'] . ' submitted for authorization.');
            header('Location: FinanceWithdrawals.php');
            exit();
        }
        $error = $result['error'] ?? 'Request failed.';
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
        $result = finance_reject_withdrawal($conn, $id, $reason ?: 'Rejected');
        if (!empty($result['ok'])) {
            flash_set('success', 'Request #' . $id . ' rejected.');
            header('Location: FinanceWithdrawals.php');
            exit();
        }
        $error = $result['error'] ?? 'Reject failed.';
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Withdrawals</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head"><div><h2>Withdrawals &amp; NHQ payments</h2><p class="lede">Authorize then DC-approve. Each approval issues a payment voucher. NHQ remittance requires finished census collection.</p></div>
        <a class="btn btn-secondary" href="Finance.php">Finance</a></div>
    <?php render_flash($flash); ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>

    <?php if (finance_can_collect($conn)): ?>
    <form method="post" class="ks-sheet mb-3">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="request">
        <h3 style="margin-top:0;">New request</h3>
        <p class="hint">Census <?php echo (int) $year; ?> collection is <strong><?php echo h($collection); ?></strong>. NHQ outstanding <?php echo h(finance_lkr($nhqOut)); ?>. Unrestricted headroom <?php echo h(finance_lkr(finance_unrestricted_headroom($conn))); ?>.</p>
        <div class="row g-3">
            <div class="col-md-3"><label class="form-label">Date</label><input type="date" class="form-control" name="request_date" value="<?php echo h(date('Y-m-d')); ?>" required></div>
            <div class="col-md-3"><label class="form-label">Amount</label><input class="form-control" name="amount" required></div>
            <div class="col-md-3"><label class="form-label">Purpose type</label>
                <select name="purpose_type" class="form-select">
                    <option value="general">General</option>
                    <option value="nhq_census">Pay NHQ (census)</option>
                    <option value="other_payment">Other payment</option>
                </select>
            </div>
            <div class="col-md-3"><label class="form-label">Census year (NHQ)</label><input type="number" class="form-control" name="census_year" value="<?php echo (int) $year; ?>"></div>
            <div class="col-md-12"><label class="form-label">Description / purpose</label><input class="form-control" name="description" required></div>
        </div>
        <div class="form-security mt-2"><?php echo turnstile_widget('finance-withdraw'); ?></div>
        <button class="btn btn-primary mt-3" type="submit">Submit for authorization</button>
    </form>
    <?php endif; ?>

    <div class="ks-sheet p-0 overflow-hidden">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1"
               data-export-title="Withdrawals" data-page-length="25" data-order-col="0" data-order-dir="desc">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Date</th>
                    <th class="finance-amount">Amount (LKR)</th>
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
                    <td><?php echo h($w['purpose_type']); ?></td>
                    <td><?php echo h($w['status']); ?></td>
                    <td><?php echo h($w['description']); ?></td>
                    <td class="no-export no-print text-nowrap">
                        <?php if ($w['voucher_id']): ?>
                            <a class="btn btn-sm btn-secondary" href="PaymentVoucherView.php?id=<?php echo (int) $w['voucher_id']; ?>">Voucher</a>
                        <?php endif; ?>
                        <?php if ($w['status'] === 'pending_auth' && finance_can_authorize($conn)): ?>
                            <form method="post" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="do" value="authorize"><input type="hidden" name="id" value="<?php echo (int) $w['id']; ?>">
                                <div class="form-security d-none"><?php echo turnstile_widget('finance-withdraw'); ?></div>
                                <button class="btn btn-sm btn-primary" type="submit">Authorize</button></form>
                        <?php endif; ?>
                        <?php if (in_array($w['status'], ['authorized', 'pending_dc'], true) && finance_can_dc_approve($conn)): ?>
                            <form method="post" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="do" value="approve"><input type="hidden" name="id" value="<?php echo (int) $w['id']; ?>">
                                <div class="form-security d-none"><?php echo turnstile_widget('finance-withdraw'); ?></div>
                                <button class="btn btn-sm btn-primary" type="submit">DC approve</button></form>
                        <?php endif; ?>
                        <?php if (in_array($w['status'], ['pending_auth', 'authorized', 'pending_dc'], true) && (finance_can_authorize($conn) || finance_can_dc_approve($conn))): ?>
                            <form method="post" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="do" value="reject"><input type="hidden" name="id" value="<?php echo (int) $w['id']; ?>">
                                <input type="hidden" name="reject_reason" value="Rejected">
                                <div class="form-security d-none"><?php echo turnstile_widget('finance-withdraw'); ?></div>
                                <button class="btn btn-sm btn-secondary" type="submit">Reject</button></form>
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
<?php portal_datatable_scripts(); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
