<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_collect($conn);

$flash = flash_pull();
$error = '';
$year = census_current_year($conn);
$scoutFee = census_fee_for_year($conn, $year, 'scout');
$leaderFee = census_fee_for_year($conn, $year, 'leader');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('invoice-create', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $kind = request_enum('kind', ['census_scout', 'census_leader', 'donation', 'other'], 'census_scout');
        $date = request_string('invoice_date', 12) ?: date('Y-m-d');
        $notes = request_string('notes', 200);
        $reg = request_string('reg_no', 80);
        $amount = (float) str_replace(',', '', request_string('amount', 20));
        $payerName = request_string('payer_name', 150);
        $lines = [];
        $header = ['invoice_date' => $date, 'notes' => $notes, 'payer_type' => 'other'];

        if ($kind === 'census_scout') {
            $scout = census_resolve_scout($conn, $reg);
            if (!$scout) {
                $error = 'Scout not found for that register number.';
            } elseif ($scoutFee === null) {
                $error = 'Set a scout census fee first.';
            } else {
                $fee = $amount > 0 ? $amount : (float) $scoutFee;
                $header['payer_type'] = 'scout';
                $header['payer_ref'] = (int) $scout['sc_Id'];
                $header['payer_name'] = trim($scout['sc_firstName'] . ' ' . $scout['sc_lastName']);
                $header['payer_reg_no'] = $scout['sc_RegNo'];
                $header['payer_group'] = (string) ($scout['sc_Group'] ?? '');
                $lines[] = [
                    'line_type' => 'census_scout',
                    'description' => 'Scout census ' . $year,
                    'unit_amount' => $fee,
                    'qty' => 1,
                    'census_year' => $year,
                    'sc_Id' => (int) $scout['sc_Id'],
                    'scout_reg' => $scout['sc_RegNo'],
                ];
            }
        } elseif ($kind === 'census_leader') {
            $leader = census_resolve_leader($conn_wdb, $reg);
            if (!$leader) {
                $error = 'Leader not found for that registration number.';
            } elseif ($leaderFee === null) {
                $error = 'Set a leader census fee first.';
            } else {
                $fee = $amount > 0 ? $amount : (float) $leaderFee;
                $header['payer_type'] = 'leader';
                $header['payer_ref'] = (int) $leader['id'];
                $header['payer_name'] = (string) ($leader['full_name'] ?? '');
                $header['payer_reg_no'] = (string) $leader['registration_number'];
                $header['payer_group'] = (string) ($leader['group_name'] ?? '');
                $lines[] = [
                    'line_type' => 'census_leader',
                    'description' => 'Leader census ' . $year,
                    'unit_amount' => $fee,
                    'qty' => 1,
                    'census_year' => $year,
                    'wdb_leader_id' => (int) $leader['id'],
                    'leader_reg' => (string) $leader['registration_number'],
                    'leader_name' => (string) ($leader['full_name'] ?? ''),
                    'group_id' => (int) ($leader['scout_group_id'] ?? 0) ?: null,
                ];
            }
        } else {
            if ($payerName === '' || $amount <= 0) {
                $error = 'Enter payer name and amount.';
            } else {
                $header['payer_name'] = $payerName;
                $header['payer_reg_no'] = $reg;
                $lines[] = [
                    'line_type' => $kind === 'donation' ? 'donation' : 'other',
                    'description' => $kind === 'donation' ? 'Donation' : (request_string('description', 200) !== '' ? request_string('description', 200) : 'Other receipt'),
                    'unit_amount' => $amount,
                    'qty' => 1,
                ];
            }
        }

        if ($error === '' && $lines) {
            $result = finance_create_invoice($conn, $header, $lines, 'manual');
            if (!empty($result['ok'])) {
                flash_set('success', 'Invoice ' . $result['invoice_no'] . ' issued. Cash on hand updated.');
                header('Location: InvoiceView.php?id=' . (int) $result['id']);
                exit();
            }
            $error = $result['error'] ?? 'Could not create invoice.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New invoice</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head"><div><h2>New invoice</h2><p class="lede">Collect census, donation or other cash. Increases cash on hand (and Due to NHQ for census).</p></div>
        <a class="btn btn-secondary" href="Finance.php">Finance</a></div>
    <?php render_flash($flash); ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>
    <form method="post" class="ks-sheet">
        <?php echo csrf_field(); ?>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Type</label>
                <select class="form-select" name="kind" id="kind">
                    <option value="census_scout">Scout census (<?php echo (int) $year; ?> · Rs. <?php echo h(finance_money($scoutFee ?? 0)); ?>)</option>
                    <option value="census_leader">Leader census (<?php echo (int) $year; ?> · Rs. <?php echo h(finance_money($leaderFee ?? 0)); ?>)</option>
                    <option value="donation">Donation</option>
                    <option value="other">Other</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Invoice date</label>
                <input type="date" class="form-control" name="invoice_date" value="<?php echo h(date('Y-m-d')); ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label">Amount (blank = fee)</label>
                <input class="form-control" name="amount" inputmode="decimal" placeholder="Optional override">
            </div>
            <div class="col-md-6">
                <label class="form-label">Register / warrant number</label>
                <input class="form-control" name="reg_no" maxlength="80" placeholder="Scout or leader reg">
            </div>
            <div class="col-md-6">
                <label class="form-label">Payer name (donation / other)</label>
                <input class="form-control" name="payer_name" maxlength="150">
            </div>
            <div class="col-md-12">
                <label class="form-label">Description (other)</label>
                <input class="form-control" name="description" maxlength="200">
            </div>
            <div class="col-md-12">
                <label class="form-label">Notes</label>
                <input class="form-control" name="notes" maxlength="200">
            </div>
        </div>
        <div class="form-security mt-3"><?php echo turnstile_widget('invoice-create'); ?></div>
        <button class="btn btn-primary mt-3" type="submit">Issue invoice</button>
    </form>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
