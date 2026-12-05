<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin($conn);
ensure_finance_schema($conn);

$flash = flash_pull();
$error = '';
$year = census_current_year($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('census-collection', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $y = request_int('census_year', $year);
        $do = request_enum('do', ['finish', 'reopen'], 'finish');
        $by = current_username();
        if ($y < 1900 || $y > 2100) {
            $error = 'Enter a valid census year.';
        } elseif ($do === 'finish') {
            if (census_collection_finish($conn, $y, $by, request_string('notes', 200))) {
                flash_set('success', 'Census collection for ' . $y . ' marked finished. NHQ remittance can now be requested.');
                header('Location: CensusCollection.php');
                exit();
            }
            $error = 'Could not finish collection for ' . $y . '.';
        } else {
            $reason = request_string('reopen_reason', 200);
            if ($reason === '') {
                $error = 'Enter a reason to reopen collection.';
            } elseif (census_collection_reopen($conn, $y, $by, $reason)) {
                flash_set('success', 'Census collection for ' . $y . ' reopened.');
                header('Location: CensusCollection.php');
                exit();
            } else {
                $error = 'Could not reopen collection for ' . $y . '.';
            }
        }
    }
}

$status = census_collection_status($conn, $year);
$periods = [];
$res = @$conn->query('SELECT * FROM census_collection_period ORDER BY census_year DESC');
while ($res && ($row = $res->fetch_assoc())) {
    $periods[] = $row;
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
    <title>Census collection</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head"><div><h2>Census collection status</h2><p class="lede">While open, census cash may be deposited to the district bank. When finished, dual-approved NHQ remittance is allowed.</p></div>
        <a class="btn btn-secondary" href="Finance.php">Finance</a></div>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <div class="ks-sheet mb-3">
        <p>Current census year <strong><?php echo (int) $year; ?></strong> is <strong><?php echo h($status); ?></strong>.</p>
        <p>Collected <?php echo h(finance_lkr(census_nhq_collected($conn, $year))); ?> · Remitted <?php echo h(finance_lkr(census_nhq_remitted($conn, $year))); ?> · Outstanding <?php echo h(finance_lkr(census_nhq_outstanding($conn, $year))); ?></p>
    </div>

    <form method="post" class="ks-sheet mb-3" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="finish">
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label" for="finish_year">Year</label>
                <input type="number" class="form-control" id="finish_year" name="census_year" min="1900" max="2100" data-finance-int value="<?php echo (int) $year; ?>" required>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="finish_notes">Notes</label>
                <input class="form-control" id="finish_notes" name="notes" maxlength="200">
            </div>
        </div>
        <div class="form-security mt-2"><?php echo turnstile_widget('census-collection'); ?></div>
        <button class="btn btn-primary mt-3" type="submit">Mark collection finished</button>
    </form>

    <form method="post" class="ks-sheet mb-3" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="reopen">
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label" for="reopen_year">Year</label>
                <input type="number" class="form-control" id="reopen_year" name="census_year" min="1900" max="2100" data-finance-int value="<?php echo (int) $year; ?>" required>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="reopen_reason">Reason to reopen</label>
                <input class="form-control" id="reopen_reason" name="reopen_reason" required maxlength="200" placeholder="Why is collection being reopened?">
            </div>
        </div>
        <div class="form-security mt-2"><?php echo turnstile_widget('census-collection'); ?></div>
        <button class="btn btn-secondary mt-3" type="submit">Reopen collection</button>
    </form>

    <div class="ks-sheet">
        <h3 style="margin-top:0;">Periods</h3>
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1"
               data-export-title="Census collection periods" data-page-length="25" data-order-col="0" data-order-dir="desc">
            <thead><tr><th>Year</th><th>Status</th><th>Finished</th><th>Reopened</th></tr></thead>
            <tbody>
            <?php foreach ($periods as $p): ?>
                <tr>
                    <td data-order="<?php echo (int) $p['census_year']; ?>"><?php echo (int) $p['census_year']; ?></td>
                    <td><?php echo h($p['status']); ?></td>
                    <td><?php echo h(trim(($p['finished_at'] ?? '') . ' ' . ($p['finished_by'] ?? ''))); ?></td>
                    <td><?php echo h(trim(($p['reopened_at'] ?? '') . ' ' . ($p['reopen_reason'] ?? ''))); ?></td>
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
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
