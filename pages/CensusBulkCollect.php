<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_collect($conn);

$flash = flash_pull();
$error = '';
$results = [];
$year = census_current_year($conn);
$tab = request_enum('tab', ['scout', 'leader'], 'scout');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('census-bulk', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $tab = request_enum('member_type', ['scout', 'leader'], 'scout');
        $date = request_string('paid_date', 12) ?: date('Y-m-d');
        $year = request_int('census_year', $year);
        $list = (string) ($_POST['reg_list'] ?? '');
        $fee = census_fee_for_year($conn, $year, $tab);
        if ($fee === null) {
            $error = 'Configure the ' . $tab . ' census fee before collecting.';
        } else {
            $lines = [];
            $seen = [];
            foreach (preg_split('/[\r\n,;]+/', $list) as $raw) {
                $reg = trim($raw);
                if ($reg === '') {
                    continue;
                }
                $key = strtoupper($reg);
                if (isset($seen[$key])) {
                    $results[] = ['reg' => $reg, 'ok' => false, 'msg' => 'Duplicate in list'];
                    continue;
                }
                $seen[$key] = true;
                if ($tab === 'scout') {
                    $scout = census_resolve_scout($conn, $reg);
                    if (!$scout) {
                        $results[] = ['reg' => $reg, 'ok' => false, 'msg' => 'Not found'];
                        continue;
                    }
                    if ((int) ($scout['sc_status'] ?? 1) === 0) {
                        $results[] = ['reg' => $reg, 'ok' => false, 'msg' => 'Inactive'];
                        continue;
                    }
                    $lines[] = [
                        'line_type' => 'census_scout',
                        'description' => 'Scout census ' . $year . ' · ' . $scout['sc_RegNo'],
                        'unit_amount' => (float) $fee,
                        'qty' => 1,
                        'census_year' => $year,
                        'sc_Id' => (int) $scout['sc_Id'],
                        'scout_reg' => $scout['sc_RegNo'],
                    ];
                    $results[] = ['reg' => $scout['sc_RegNo'], 'ok' => true, 'msg' => trim($scout['sc_firstName'] . ' ' . $scout['sc_lastName'])];
                } else {
                    $leader = census_resolve_leader($conn_wdb, $reg);
                    if (!$leader) {
                        $results[] = ['reg' => $reg, 'ok' => false, 'msg' => 'Not found'];
                        continue;
                    }
                    if ((int) ($leader['is_active'] ?? 0) !== 1) {
                        $results[] = ['reg' => $reg, 'ok' => false, 'msg' => 'Inactive'];
                        continue;
                    }
                    $lines[] = [
                        'line_type' => 'census_leader',
                        'description' => 'Leader census ' . $year . ' · ' . $leader['registration_number'],
                        'unit_amount' => (float) $fee,
                        'qty' => 1,
                        'census_year' => $year,
                        'wdb_leader_id' => (int) $leader['id'],
                        'leader_reg' => (string) $leader['registration_number'],
                        'leader_name' => (string) ($leader['full_name'] ?? ''),
                        'group_id' => (int) ($leader['scout_group_id'] ?? 0) ?: null,
                    ];
                    $results[] = ['reg' => $leader['registration_number'], 'ok' => true, 'msg' => (string) ($leader['full_name'] ?? '')];
                }
            }
            if (!$lines) {
                $error = 'No valid register numbers to collect.';
            } else {
                $header = [
                    'invoice_date' => $date,
                    'payer_type' => 'other',
                    'payer_name' => 'Bulk ' . $tab . ' census collection ' . $year,
                    'notes' => 'Bulk collect · ' . count($lines) . ' lines',
                ];
                $result = finance_create_invoice($conn, $header, $lines, 'bulk');
                if (!empty($result['ok'])) {
                    flash_set('success', 'Bulk invoice ' . $result['invoice_no'] . ' issued for ' . count($lines) . ' payments.');
                    header('Location: InvoiceView.php?id=' . (int) $result['id']);
                    exit();
                }
                $error = $result['error'] ?? 'Bulk collect failed.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk census collect</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head"><div><h2>Bulk census collect</h2><p class="lede">Paste register numbers (one per line). Creates one invoice and marks each person paid for the census year.</p></div>
        <a class="btn btn-secondary" href="Finance.php">Finance</a></div>
    <?php render_flash($flash); ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>
    <form method="post" class="ks-sheet">
        <?php echo csrf_field(); ?>
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label">Member type</label>
                <select name="member_type" class="form-select">
                    <option value="scout" <?php echo $tab === 'scout' ? 'selected' : ''; ?>>Scouts</option>
                    <option value="leader" <?php echo $tab === 'leader' ? 'selected' : ''; ?>>Leaders</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Census year</label>
                <input type="number" class="form-control" name="census_year" value="<?php echo (int) $year; ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Paid date</label>
                <input type="date" class="form-control" name="paid_date" value="<?php echo h(date('Y-m-d')); ?>" required>
            </div>
            <div class="col-md-12">
                <label class="form-label">Register numbers</label>
                <textarea class="form-control" name="reg_list" rows="12" required placeholder="One register number per line"></textarea>
            </div>
        </div>
        <div class="form-security mt-3"><?php echo turnstile_widget('census-bulk'); ?></div>
        <button class="btn btn-primary mt-3" type="submit">Collect and issue invoice</button>
    </form>
    <?php if ($results): ?>
        <div class="ks-sheet mt-3">
            <h3 style="margin-top:0;">Parse preview</h3>
            <ul><?php foreach ($results as $r): ?>
                <li><?php echo h($r['reg']); ?> — <?php echo $r['ok'] ? h($r['msg']) : ('Error: ' . h($r['msg'])); ?></li>
            <?php endforeach; ?></ul>
        </div>
    <?php endif; ?>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
