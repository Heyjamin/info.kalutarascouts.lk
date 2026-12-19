<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_shop_schema($conn);

$flash = flash_pull();
$error = '';
$rows = [];
if (table_exists($conn, 'finance_audit_log')) {
    $res = @$conn->query(
        "SELECT * FROM finance_audit_log
         WHERE action LIKE 'shop.%' OR ref_type LIKE 'shop%'
         ORDER BY id DESC LIMIT 150"
    );
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    if ($res) {
        $res->free();
    }
} else {
    $error = 'Audit table not available.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shop Audit</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Shop reports</p>
            <h1><?php echo ks_icon('shield', 'ks-icon', 26); ?> Shop audit</h1>
            <p class="lede">Recent shop-related finance audit events.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Events</span><strong><?php echo count($rows); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ShopSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>


    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-page-length="50" data-order-col="0" data-order-dir="desc">
            <thead>
                <tr>
                    <th>#</th>
                    <th>When</th>
                    <th>Action</th>
                    <th>Entity</th>
                    <th>By</th>
                    <th>Detail</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?php echo (int) $r['id']; ?></td>
                    <td><?php echo h($r['created_at'] ?? $r['recorded_at'] ?? ''); ?></td>
                    <td><?php echo h($r['action']); ?></td>
                    <td><?php echo h(($r['ref_type'] ?? '') . ' #' . ($r['ref_id'] ?? '')); ?></td>
                    <td><?php echo h($r['actor'] ?? ''); ?></td>
                    <td><code><?php echo h(substr((string) ($r['detail_json'] ?? ''), 0, 160)); ?></code></td>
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
