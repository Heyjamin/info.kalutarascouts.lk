<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_procurement_schema($conn);

$flash = flash_pull();
$error = '';
$canAct = finance_can_suppliers($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAct) {
    $guardError = null;
    $action = request_enum('do', ['create', 'update'], '');
    if (!form_guard('finance-suppliers', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($action === 'create') {
        $result = finance_supplier_create($conn, [
            'name' => request_string('name', 200),
            'address' => request_string('address', 255),
            'phone' => request_string('phone', 40),
            'email' => request_string('email', 120),
            'tax_no' => request_string('tax_no', 60),
            'payment_terms' => request_string('payment_terms', 120),
            'notes' => request_string('notes', 255),
        ]);
        if (!empty($result['ok'])) {
            flash_set('success', 'Supplier created.');
            header('Location: FinanceSuppliers.php');
            exit();
        }
        $error = $result['error'] ?? 'Create failed.';
    } elseif ($action === 'update') {
        $result = finance_supplier_update($conn, request_int('id', 0), [
            'name' => request_string('name', 200),
            'address' => request_string('address', 255),
            'phone' => request_string('phone', 40),
            'email' => request_string('email', 120),
            'tax_no' => request_string('tax_no', 60),
            'payment_terms' => request_string('payment_terms', 120),
            'notes' => request_string('notes', 255),
            'is_active' => request_string('is_active', 5) === '1' ? 1 : 0,
        ]);
        if (!empty($result['ok'])) {
            flash_set('success', 'Supplier updated.');
            header('Location: FinanceSuppliers.php');
            exit();
        }
        $error = $result['error'] ?? 'Update failed.';
    }
}

$suppliers = finance_supplier_list($conn, false);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Suppliers</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Procurement</p>
            <h1><?php echo ks_icon('truck', 'ks-icon', 26); ?> Suppliers</h1>
            <p class="lede">Vendor master for purchase orders, GRNs and supplier invoices.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Suppliers</span><strong><?php echo count($suppliers); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ProcurementSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>
    <?php render_finance_capability_notice($canAct, 'Suppliers & supplier invoices'); ?>

    <?php if ($canAct): ?>
    <form method="post" class="ks-sheet mb-3" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="create">
        <h3 style="margin-top:0;">New supplier</h3>
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label" for="name">Name</label><input class="form-control" id="name" name="name" required maxlength="200"></div>
            <div class="col-md-3"><label class="form-label" for="phone">Phone</label><input class="form-control" id="phone" name="phone" maxlength="40"></div>
            <div class="col-md-3"><label class="form-label" for="email">Email</label><input class="form-control" id="email" name="email" type="email" maxlength="120"></div>
            <div class="col-md-6"><label class="form-label" for="address">Address</label><input class="form-control" id="address" name="address" maxlength="255"></div>
            <div class="col-md-3"><label class="form-label" for="tax_no">Tax no</label><input class="form-control" id="tax_no" name="tax_no" maxlength="60"></div>
            <div class="col-md-3"><label class="form-label" for="payment_terms">Payment terms</label><input class="form-control" id="payment_terms" name="payment_terms" maxlength="120"></div>
            <div class="col-12"><label class="form-label" for="notes">Notes</label><input class="form-control" id="notes" name="notes" maxlength="255"></div>
        </div>
        <button class="btn btn-primary mt-3" type="submit">Create</button>
    </form>
    <?php endif; ?>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-page-length="25" data-export-title="Suppliers">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Name</th>
                    <th>Phone</th>
                    <th>Email</th>
                    <th>Terms</th>
                    <th>Active</th>
                    <?php if ($canAct): ?><th class="no-export no-sort">Update</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php if (count($suppliers) === 0): ?>
                <?php render_finance_empty_row(
                    $canAct ? 7 : 6,
                    $canAct ? 'No suppliers yet — use New supplier above.' : 'No suppliers yet.'
                ); ?>
            <?php endif; ?>
            <?php foreach ($suppliers as $s): ?>
                <tr>
                    <td><?php echo (int) $s['id']; ?></td>
                    <td><?php echo h($s['name']); ?></td>
                    <td><?php echo h($s['phone']); ?></td>
                    <td><?php echo h($s['email']); ?></td>
                    <td><?php echo h($s['payment_terms']); ?></td>
                    <td><?php echo !empty($s['is_active']) ? 'Yes' : 'No'; ?></td>
                    <?php if ($canAct): ?>
                    <td>
                        <form method="post" class="d-flex flex-wrap gap-1 align-items-center"><?php echo csrf_field(); ?>
                            <input type="hidden" name="do" value="update">
                            <input type="hidden" name="id" value="<?php echo (int) $s['id']; ?>">
                            <input type="hidden" name="name" value="<?php echo h($s['name']); ?>">
                            <input type="hidden" name="address" value="<?php echo h($s['address']); ?>">
                            <input type="hidden" name="phone" value="<?php echo h($s['phone']); ?>">
                            <input type="hidden" name="email" value="<?php echo h($s['email']); ?>">
                            <input type="hidden" name="tax_no" value="<?php echo h($s['tax_no']); ?>">
                            <input type="hidden" name="payment_terms" value="<?php echo h($s['payment_terms']); ?>">
                            <input type="hidden" name="notes" value="<?php echo h($s['notes']); ?>">
                            <input type="hidden" name="is_active" value="<?php echo !empty($s['is_active']) ? '0' : '1'; ?>">
                            <button class="btn btn-sm btn-secondary" type="submit"><?php echo !empty($s['is_active']) ? 'Deactivate' : 'Activate'; ?></button>
                        </form>
                    </td>
                    <?php endif; ?>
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
