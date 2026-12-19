<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_shop_schema($conn);

$flash = flash_pull();
$error = '';
$canAct = finance_can_shop_cashier($conn) || finance_can_shop_supervisor($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAct) {
    $guardError = null;
    if (!form_guard('shop-deliveries', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $result = shop_delivery_update_status(
            $conn,
            request_int('delivery_id', 0),
            request_enum('status', ['pending', 'dispatched', 'delivered', 'failed', 'returned'], 'pending'),
            request_string('courier_name', 120),
            request_string('courier_ref', 80)
        );
        if (!empty($result['ok'])) {
            flash_set('success', 'Delivery updated.');
            header('Location: ShopDeliveries.php');
            exit();
        }
        $error = $result['error'] ?? 'Update failed.';
    }
}

$rows = [];
$res = @$conn->query(
    'SELECT d.*, o.order_no, o.customer_name, o.customer_phone
     FROM shop_delivery d
     LEFT JOIN shop_order o ON o.id = d.order_id
     ORDER BY d.id DESC LIMIT 100'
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
    <title>Shop Deliveries</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Shop</p>
            <h1><?php echo ks_icon('bike', 'ks-icon', 26); ?> Deliveries</h1>
            <p class="lede">Track dispatch and delivery status for shop orders.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Deliveries</span><strong><?php echo count($rows); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ShopSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-page-length="25" data-order-col="0" data-order-dir="desc">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Order</th>
                    <th>Customer</th>
                    <th>Status</th>
                    <th>Courier</th>
                    <th class="no-export no-sort">Update</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $d): ?>
                <tr>
                    <td><?php echo (int) $d['id']; ?></td>
                    <td><?php echo h($d['order_no'] ?? ('#' . (int) ($d['order_id'] ?? 0))); ?></td>
                    <td><?php echo h(($d['customer_name'] ?? '') . ' ' . ($d['customer_phone'] ?? '')); ?></td>
                    <td><?php echo h($d['status']); ?></td>
                    <td><?php echo h(trim(($d['courier_name'] ?? '') . ' ' . ($d['courier_ref'] ?? ''))); ?></td>
                    <td>
                        <?php if ($canAct): ?>
                        <form method="post" class="d-flex flex-wrap gap-1 align-items-center"><?php echo csrf_field(); ?>
                            <input type="hidden" name="delivery_id" value="<?php echo (int) $d['id']; ?>">
                            <select class="form-select form-select-sm" name="status" data-no-search="1" style="width:8rem">
                                <?php foreach (['pending', 'dispatched', 'delivered', 'failed', 'returned'] as $st): ?>
                                    <option value="<?php echo $st; ?>" <?php echo ($d['status'] ?? '') === $st ? 'selected' : ''; ?>><?php echo $st; ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input class="form-control form-control-sm" name="courier_name" placeholder="Courier" value="<?php echo h($d['courier_name'] ?? ''); ?>" style="width:8rem">
                            <input class="form-control form-control-sm" name="courier_ref" placeholder="Ref" value="<?php echo h($d['courier_ref'] ?? ''); ?>" style="width:6rem">
                            <button class="btn btn-sm btn-primary" type="submit">Save</button>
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
</body>
</html>
