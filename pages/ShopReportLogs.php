<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_coa_schema($conn);

$flash = flash_pull();
$error = '';
$rows = [];
$res = @$conn->query(
    "SELECT * FROM finance_report_log WHERE module = 'shop' ORDER BY id DESC LIMIT 100"
);
while ($res && ($row = $res->fetch_assoc())) {
    $rows[] = $row;
}
if ($res) {
    $res->free();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shop Report Logs</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Shop reports</p>
            <h1><?php echo ks_icon('scroll-text', 'ks-icon', 26); ?> Report logs</h1>
            <p class="lede">Who generated which shop report and with which parameters.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Entries</span><strong><?php echo count($rows); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ShopSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>


    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-page-length="50" data-order-col="0" data-order-dir="desc">
            <thead>
                <tr>
                    <th>#</th>
                    <th>When</th>
                    <th>Report</th>
                    <th>Params</th>
                    <th>Format</th>
                    <th>By</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?php echo (int) $r['id']; ?></td>
                    <td><?php echo h($r['generated_at'] ?? $r['created_at'] ?? ''); ?></td>
                    <td><?php echo h($r['report_key']); ?></td>
                    <td><code><?php echo h($r['params_json']); ?></code></td>
                    <td><?php echo h($r['format']); ?></td>
                    <td><?php echo h($r['generated_by']); ?></td>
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
