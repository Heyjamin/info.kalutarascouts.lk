<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_procurement_schema($conn);

$flash = flash_pull();
$error = '';
$canAct = finance_can_po($conn);
$suppliers = finance_supplier_list($conn, true);
$items = finance_inventory_item_list($conn, []);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAct) {
    $guardError = null;
    $action = request_enum('do', ['create', 'issue'], '');
    if (!form_guard('finance-po', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($action === 'issue') {
        $result = finance_po_issue($conn, request_int('po_id', 0));
        if (!empty($result['ok'])) {
            flash_set('success', 'Purchase order issued.');
            header('Location: FinancePoView.php?id=' . request_int('po_id', 0));
            exit();
        }
        $error = $result['error'] ?? 'Issue failed.';
    } elseif ($action === 'create') {
        $descs = $_POST['line_desc'] ?? [];
        $qtys = $_POST['line_qty'] ?? [];
        $costs = $_POST['line_cost'] ?? [];
        $itemIds = $_POST['line_item_id'] ?? [];
        $fa = $_POST['line_fa'] ?? [];
        $lines = [];
        if (is_array($descs)) {
            foreach ($descs as $i => $desc) {
                $desc = trim((string) $desc);
                $qty = (float) (finance_parse_money_input(is_array($qtys) ? (string) ($qtys[$i] ?? '') : '', true, 0.0) ?? 0);
                $uc = (float) (finance_parse_money_input(is_array($costs) ? (string) ($costs[$i] ?? '') : '', true, 0.0) ?? 0);
                if ($desc === '' && $qty <= 0) {
                    continue;
                }
                $lines[] = [
                    'item_id' => is_array($itemIds) ? (int) ($itemIds[$i] ?? 0) : 0,
                    'description' => $desc,
                    'qty' => $qty,
                    'unit_cost' => $uc,
                    'is_fixed_asset' => is_array($fa) && !empty($fa[$i]) ? 1 : 0,
                ];
            }
        }
        $result = finance_po_create(
            $conn,
            request_int('supplier_id', 0),
            request_string('order_date', 12) ?: date('Y-m-d'),
            $lines,
            request_string('expected_date', 12) ?: null,
            request_string('memo', 255)
        );
        if (!empty($result['ok'])) {
            flash_set('success', 'Draft PO ' . ($result['po_no'] ?? '') . ' created.');
            header('Location: FinancePoView.php?id=' . (int) $result['id']);
            exit();
        }
        $error = $result['error'] ?? 'Could not create PO.';
    }
}

$pos = [];
$pr = @$conn->query(
    'SELECT p.*, s.name AS supplier_name FROM finance_purchase_order p
     INNER JOIN finance_supplier s ON s.id = p.supplier_id
     ORDER BY p.id DESC LIMIT 80'
);
while ($pr && ($row = $pr->fetch_assoc())) {
    $pos[] = $row;
}
if ($pr) {
    $pr->free();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase Orders</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Procurement</p>
            <h1><?php echo ks_icon('clipboard-list', 'ks-icon', 26); ?> Purchase orders</h1>
            <p class="lede">Create draft POs and issue them to suppliers.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Recent POs</span><strong><?php echo count($pos); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ProcurementSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>
    <?php render_finance_capability_notice($canAct, 'Purchase orders'); ?>

    <?php if ($canAct && count($suppliers) === 0): ?>
    <div class="alert alert-info" role="status">
        No suppliers yet.
        <a href="FinanceSuppliers.php">Register a supplier</a> before creating a purchase order.
    </div>
    <?php elseif ($canAct): ?>
    <form method="post" class="ks-sheet mb-3" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="create">
        <h3 class="ks-sheet-title">New purchase order</h3>
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label class="form-label" for="supplier_id">Supplier</label>
                <select class="form-select" id="supplier_id" name="supplier_id" required>
                    <option value="">— Choose —</option>
                    <?php foreach ($suppliers as $s): ?>
                        <option value="<?php echo (int) $s['id']; ?>"><?php echo h($s['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="order_date">Order date</label>
                <input type="date" class="form-control" id="order_date" name="order_date" value="<?php echo h(date('Y-m-d')); ?>" required>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="expected_date">Expected</label>
                <input type="date" class="form-control" id="expected_date" name="expected_date">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="memo">Memo</label>
                <input class="form-control" id="memo" name="memo" maxlength="255">
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-sm">
                <thead><tr><th>Item</th><th>Description</th><th>Qty</th><th>Unit cost</th><th>FA</th></tr></thead>
                <tbody>
                <?php for ($i = 0; $i < 4; $i++): ?>
                    <tr>
                        <td>
                            <select class="form-select" name="line_item_id[]">
                                <option value="">—</option>
                                <?php foreach ($items as $it): ?>
                                    <option value="<?php echo (int) $it['id']; ?>"><?php echo h($it['sku'] . ' · ' . $it['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td><input class="form-control" name="line_desc[]" maxlength="255"></td>
                        <td><input class="form-control" name="line_qty[]"></td>
                        <td><input class="form-control finance-money-input" name="line_cost[]" data-finance-money></td>
                        <td><input class="form-check-input" type="checkbox" name="line_fa[<?php echo $i; ?>]" value="1"></td>
                    </tr>
                <?php endfor; ?>
                </tbody>
            </table>
        </div>
        <button class="btn btn-primary" type="submit">Create draft PO</button>
    </form>
    <?php endif; ?>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1" data-page-length="25" data-order-col="0" data-order-dir="desc">
            <thead>
                <tr>
                    <th>#</th>
                    <th>PO no</th>
                    <th>Supplier</th>
                    <th>Date</th>
                    <th>Status</th>
                    <th class="finance-amount">Total</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($pos as $p): ?>
                <tr>
                    <td><?php echo (int) $p['id']; ?></td>
                    <td><?php echo h($p['po_no']); ?></td>
                    <td><?php echo h($p['supplier_name']); ?></td>
                    <td><?php echo h($p['order_date']); ?></td>
                    <td><?php echo h($p['status']); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($p['total'])); ?></td>
                    <td class="text-nowrap">
                        <a class="btn btn-sm btn-secondary" href="FinancePoView.php?id=<?php echo (int) $p['id']; ?>">View</a>
                        <?php if ($canAct && ($p['status'] ?? '') === 'draft'): ?>
                        <form method="post" class="d-inline"><?php echo csrf_field(); ?>
                            <input type="hidden" name="do" value="issue">
                            <input type="hidden" name="po_id" value="<?php echo (int) $p['id']; ?>">
                            <button class="btn btn-sm btn-primary" type="submit">Issue</button>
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
