<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_shop_schema($conn);

$flash = flash_pull();
$error = '';
$canManage = finance_can_shop_supervisor($conn) || (function_exists('role_is_admin') && role_is_admin(app_role()));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    $guardError = null;
    $action = request_enum('do', ['register', 'reset_pin'], '');
    if (!form_guard('shop-cashiers', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($action === 'register') {
        $result = shop_cashier_register(
            $conn,
            request_string('display_name', 150),
            request_string('pin', 40),
            request_int('wdb_user_id', 0) ?: null
        );
        if (!empty($result['ok'])) {
            flash_set('success', 'Cashier registered.');
            header('Location: ShopCashiers.php');
            exit();
        }
        $error = $result['error'] ?? 'Register failed.';
    } elseif ($action === 'reset_pin') {
        $result = shop_cashier_set_pin($conn, request_int('cashier_id', 0), request_string('pin', 40));
        if (!empty($result['ok'])) {
            flash_set('success', 'PIN reset.');
            header('Location: ShopCashiers.php');
            exit();
        }
        $error = $result['error'] ?? 'PIN reset failed.';
    }
}

$cashiers = shop_cashier_list($conn, false);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shop Cashiers</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Shop</p>
            <h1><?php echo ks_icon('users', 'ks-icon', 26); ?> Cashiers</h1>
            <p class="lede">Register shop cashiers and reset POS PINs.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Cashiers</span><strong><?php echo count($cashiers); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ShopSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <?php if ($canManage): ?>
    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <form method="post" class="ks-sheet" data-finance-form data-finance-alert="finance-form-alert" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="register">
                <h3 style="margin-top:0;">Register cashier</h3>
                <div class="mb-3">
                    <label class="form-label" for="display_name">Display name</label>
                    <input class="form-control" id="display_name" name="display_name" required maxlength="150">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="pin">PIN (min 4)</label>
                    <input class="form-control" id="pin" name="pin" type="password" required minlength="4" maxlength="40">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="wdb_user_id">WDB user id (optional)</label>
                    <input class="form-control" id="wdb_user_id" name="wdb_user_id">
                </div>
                <button class="btn btn-primary" type="submit">Register</button>
            </form>
        </div>
        <div class="col-lg-6">
            <form method="post" class="ks-sheet" data-finance-form data-finance-alert="finance-form-alert" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="reset_pin">
                <h3 style="margin-top:0;">Reset PIN</h3>
                <div class="mb-3">
                    <label class="form-label" for="cashier_id">Cashier</label>
                    <select class="form-select" id="cashier_id" name="cashier_id" required>
                        <option value="">—</option>
                        <?php foreach ($cashiers as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>"><?php echo h($c['display_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="pin2">New PIN</label>
                    <input class="form-control" id="pin2" name="pin" type="password" required minlength="4" maxlength="40">
                </div>
                <button class="btn btn-primary" type="submit">Reset PIN</button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-page-length="25">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Name</th>
                    <th>Active</th>
                    <th>Registered</th>
                    <th>By</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($cashiers as $c): ?>
                <tr>
                    <td><?php echo (int) $c['id']; ?></td>
                    <td><?php echo h($c['display_name']); ?></td>
                    <td><?php echo !empty($c['is_active']) ? 'Yes' : 'No'; ?></td>
                    <td><?php echo h($c['registered_at'] ?? ''); ?></td>
                    <td><?php echo h($c['registered_by'] ?? ''); ?></td>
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
