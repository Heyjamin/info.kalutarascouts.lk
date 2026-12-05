<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin($conn);
ensure_finance_schema($conn);

$flash = flash_pull();
$error = '';
$year = census_current_year($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('census-fees', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $action = request_enum('do', ['fee', 'year'], 'fee');
        $by = current_username();
        if ($action === 'year') {
            $y = request_int('census_year', $year);
            if ($y < 1900) {
                $error = 'Enter a valid census year.';
            } else {
                finance_setting_set($conn, 'census_year', (string) $y, $by, true);
                flash_set('success', 'Current census year set to ' . $y . '.');
                header('Location: CensusFees.php');
                exit();
            }
        } else {
            $y = request_int('fee_year', $year);
            $type = request_enum('member_type', ['scout', 'leader'], 'scout');
            $amt = (float) str_replace(',', '', request_string('fee_amount', 20));
            $notes = request_string('notes', 200);
            if ($amt < 0) {
                $error = 'Fee cannot be negative.';
            } elseif (census_set_fee($conn, $y, $type, $amt, $by, $notes)) {
                flash_set('success', ucfirst($type) . ' fee for ' . $y . ' saved.');
                header('Location: CensusFees.php');
                exit();
            } else {
                $error = 'Could not save fee.';
            }
        }
    }
}

$fees = [];
$res = @$conn->query('SELECT * FROM census_fee ORDER BY census_year DESC, member_type');
while ($res && ($row = $res->fetch_assoc())) {
    $fees[] = $row;
}
if ($res) {
    $res->free();
}
$history = [];
$res = @$conn->query('SELECT * FROM census_fee_history ORDER BY id DESC LIMIT 40');
while ($res && ($row = $res->fetch_assoc())) {
    $history[] = $row;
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
    <title>Census fees</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head"><div><h2>Census fees</h2><p class="lede">Separate scout and leader fees per year. If a year has no fee, the latest configured fee for that type is used.</p></div>
        <a class="btn btn-secondary" href="Finance.php">Finance</a></div>
    <?php render_flash($flash); ?>
    <?php if ($error): ?><div class="alert alert-danger"><?php echo h($error); ?></div><?php endif; ?>

    <form method="post" class="ks-sheet mb-3">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="year">
        <label class="form-label">Current district census year</label>
        <div class="d-flex gap-2">
            <input type="number" class="form-control" style="max-width:8rem" name="census_year" value="<?php echo (int) $year; ?>" required>
            <button class="btn btn-primary" type="submit">Save year</button>
        </div>
        <div class="form-security mt-2"><?php echo turnstile_widget('census-fees'); ?></div>
    </form>

    <form method="post" class="ks-sheet mb-3">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="fee">
        <div class="row g-3">
            <div class="col-md-3"><label class="form-label">Year</label><input type="number" class="form-control" name="fee_year" value="<?php echo (int) $year; ?>" required></div>
            <div class="col-md-3"><label class="form-label">Type</label>
                <select name="member_type" class="form-select"><option value="scout">Scout</option><option value="leader">Leader</option></select>
            </div>
            <div class="col-md-3"><label class="form-label">Fee (LKR)</label><input class="form-control" name="fee_amount" required></div>
            <div class="col-md-3"><label class="form-label">Notes</label><input class="form-control" name="notes"></div>
        </div>
        <div class="form-security mt-2"><?php echo turnstile_widget('census-fees'); ?></div>
        <button class="btn btn-primary mt-3" type="submit">Save fee</button>
    </form>

    <div class="ks-sheet mb-3">
        <h3 style="margin-top:0;">Configured fees</h3>
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1"
               data-export-title="Census fees" data-page-length="25" data-order-col="0" data-order-dir="desc">
            <thead><tr><th>Year</th><th>Type</th><th class="finance-amount">Fee (LKR)</th><th>Notes</th></tr></thead>
            <tbody>
            <?php foreach ($fees as $f): ?>
                <tr>
                    <td data-order="<?php echo (int) $f['census_year']; ?>"><?php echo (int) $f['census_year']; ?></td>
                    <td><?php echo h($f['member_type']); ?></td>
                    <td class="finance-amount" data-order="<?php echo h((string) $f['fee_amount']); ?>"><?php echo h(finance_lkr($f['fee_amount'])); ?></td>
                    <td><?php echo h($f['notes']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="ks-sheet">
        <h3 style="margin-top:0;">Fee change history</h3>
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1"
               data-export-title="Census fee history" data-page-length="25" data-order-col="0" data-order-dir="desc">
            <thead><tr><th>When</th><th>Year</th><th>Type</th><th class="finance-amount">Fee (LKR)</th><th>By</th></tr></thead>
            <tbody>
            <?php foreach ($history as $hrow): ?>
                <tr>
                    <td data-order="<?php echo h($hrow['changed_at']); ?>"><?php echo h($hrow['changed_at']); ?></td>
                    <td><?php echo (int) $hrow['census_year']; ?></td>
                    <td><?php echo h($hrow['member_type']); ?></td>
                    <td class="finance-amount" data-order="<?php echo h((string) $hrow['fee_amount']); ?>"><?php echo h(finance_lkr($hrow['fee_amount'])); ?></td>
                    <td><?php echo h($hrow['changed_by']); ?></td>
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
