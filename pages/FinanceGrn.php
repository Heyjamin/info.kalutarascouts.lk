<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_procurement_schema($conn);

$flash = flash_pull();
$error = '';
$canAct = finance_can_grn($conn);
$poId = request_int('po_id', 0, 'GET');
if ($poId <= 0) {
    $poId = request_int('po_id', 0);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAct) {
    $guardError = null;
    if (!form_guard('finance-grn', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $poId = request_int('po_id', 0);
        $lineIds = $_POST['po_line_id'] ?? [];
        $qtys = $_POST['qty_received'] ?? [];
        $costs = $_POST['unit_cost'] ?? [];
        $gitIds = $_POST['git_id'] ?? [];
        $lines = [];
        if (is_array($lineIds)) {
            foreach ($lineIds as $i => $plId) {
                $plId = (int) $plId;
                $qty = (float) (finance_parse_money_input(is_array($qtys) ? (string) ($qtys[$i] ?? '') : '', true, 0.0) ?? 0);
                if ($plId < 1 || $qty <= 0) {
                    continue;
                }
                $ln = ['po_line_id' => $plId, 'qty_received' => $qty];
                if (is_array($costs) && trim((string) ($costs[$i] ?? '')) !== '') {
                    $ln['unit_cost'] = (float) (finance_parse_money_input((string) $costs[$i], true, 0.0) ?? 0);
                }
                if (is_array($gitIds) && (int) ($gitIds[$i] ?? 0) > 0) {
                    $ln['git_id'] = (int) $gitIds[$i];
                }
                $lines[] = $ln;
            }
        }
        $result = finance_grn_post(
            $conn,
            $poId,
            request_string('received_on', 12) ?: date('Y-m-d'),
            $lines,
            request_string('memo', 255),
            request_string('override_remarks', 255)
        );
        if (!empty($result['ok'])) {
            flash_set('success', 'GRN ' . ($result['grn_no'] ?? '') . ' posted.');
            header('Location: FinanceGrn.php?po_id=' . $poId);
            exit();
        }
        $error = $result['error'] ?? 'GRN failed.';
    }
}

$openPos = [];
$opr = @$conn->query(
    "SELECT p.id, p.po_no, s.name AS supplier_name FROM finance_purchase_order p
     INNER JOIN finance_supplier s ON s.id = p.supplier_id
     WHERE p.status IN ('issued','partial') ORDER BY p.id DESC LIMIT 80"
);
while ($opr && ($row = $opr->fetch_assoc())) {
    $openPos[] = $row;
}
if ($opr) {
    $opr->free();
}

$po = $poId > 0 ? finance_po_get($conn, $poId) : null;
$poLines = $po ? finance_po_lines($conn, $poId) : [];

$grns = [];
$gr = @$conn->query(
    'SELECT g.*, p.po_no FROM finance_grn g
     INNER JOIN finance_purchase_order p ON p.id = g.po_id
     ORDER BY g.id DESC LIMIT 40'
);
while ($gr && ($row = $gr->fetch_assoc())) {
    $grns[] = $row;
}
if ($gr) {
    $gr->free();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Goods Receipt</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Procurement</p>
            <h1><?php echo ks_icon('package-check', 'ks-icon', 26); ?> Goods receipt notes</h1>
            <p class="lede">Receive against open POs. Barcode scan focuses the receive qty fields.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Open POs</span><strong><?php echo count($openPos); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ProcurementSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>
    <?php render_finance_capability_notice($canAct, 'GRN / goods in transit'); ?>

    <form method="get" class="ks-sheet mb-3">
        <div class="row g-3 align-items-end">
            <div class="col-md-6">
                <label class="form-label" for="po_id">Purchase order</label>
                <select class="form-select" id="po_id" name="po_id" onchange="this.form.submit()">
                    <option value="">— Choose PO —</option>
                    <?php foreach ($openPos as $p): ?>
                        <option value="<?php echo (int) $p['id']; ?>" <?php echo $poId === (int) $p['id'] ? 'selected' : ''; ?>>
                            <?php echo h($p['po_no'] . ' · ' . $p['supplier_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="grn_scan">Scan barcode</label>
                <input class="form-control" id="grn_scan" data-barcode-target="grn" autocomplete="off" placeholder="Scan to jump to a line">
            </div>
        </div>
    </form>

    <?php if ($canAct && $po && in_array($po['status'], ['issued', 'partial'], true)): ?>
    <form method="post" class="ks-sheet mb-3" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="po_id" value="<?php echo (int) $poId; ?>">
        <h3 style="margin-top:0;">Receive <?php echo h($po['po_no']); ?></h3>
        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <label class="form-label" for="received_on">Received on</label>
                <input type="date" class="form-control" id="received_on" name="received_on" value="<?php echo h(date('Y-m-d')); ?>" required>
            </div>
            <div class="col-md-5">
                <label class="form-label" for="memo">Memo</label>
                <input class="form-control" id="memo" name="memo" maxlength="255">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="override_remarks">Override remarks</label>
                <input class="form-control" id="override_remarks" name="override_remarks" maxlength="255" placeholder="Required if over-receiving">
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>Description</th>
                        <th>SKU / barcode</th>
                        <th class="finance-amount">Remain</th>
                        <th>Qty receive</th>
                        <th>Unit cost</th>
                        <th>GIT id</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($poLines as $ln): ?>
                    <?php
                    $remain = round((float) $ln['qty_ordered'] - (float) $ln['qty_received'], 3);
                    if ($remain <= 0) {
                        continue;
                    }
                    $item = !empty($ln['item_id']) ? finance_inventory_item_get($conn, (int) $ln['item_id']) : null;
                    $barcode = $item['barcode'] ?? '';
                    $sku = $item['sku'] ?? '';
                    ?>
                    <tr data-barcode="<?php echo h((string) $barcode); ?>" data-sku="<?php echo h((string) $sku); ?>">
                        <td>
                            <?php echo h($ln['description']); ?>
                            <input type="hidden" name="po_line_id[]" value="<?php echo (int) $ln['id']; ?>">
                        </td>
                        <td><?php echo h(trim($sku . ($barcode ? ' / ' . $barcode : ''))); ?></td>
                        <td class="finance-amount"><?php echo h((string) $remain); ?></td>
                        <td><input class="form-control grn-qty" name="qty_received[]" data-barcode-target="grn-qty-<?php echo (int) $ln['id']; ?>"></td>
                        <td><input class="form-control finance-money-input" name="unit_cost[]" data-finance-money value="<?php echo h((string) $ln['unit_cost']); ?>"></td>
                        <td><input class="form-control" name="git_id[]" placeholder="optional"></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <button class="btn btn-primary" type="submit">Post GRN</button>
    </form>
    <?php endif; ?>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-page-length="25" data-order-col="0" data-order-dir="desc">
            <thead>
                <tr>
                    <th>#</th>
                    <th>GRN no</th>
                    <th>PO</th>
                    <th>Received</th>
                    <th class="finance-amount">Total</th>
                    <th>By</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($grns as $g): ?>
                <tr>
                    <td><?php echo (int) $g['id']; ?></td>
                    <td><?php echo h($g['grn_no']); ?></td>
                    <td><?php echo h($g['po_no']); ?></td>
                    <td><?php echo h($g['received_on']); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($g['total'] ?? $g['amount'] ?? 0)); ?></td>
                    <td><?php echo h($g['recorded_by']); ?></td>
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
<script src="../js/shop-barcode.js"></script>
<script>
window.ShopBarcode && window.ShopBarcode.init({
  mode: 'wedge',
  onScan: function (code) {
    var rows = document.querySelectorAll('tr[data-barcode], tr[data-sku]');
    for (var i = 0; i < rows.length; i++) {
      if (rows[i].getAttribute('data-barcode') === code || rows[i].getAttribute('data-sku') === code) {
        var qty = rows[i].querySelector('.grn-qty');
        if (qty) {
          qty.focus();
          if (!qty.value) qty.value = '1';
        }
        break;
      }
    }
  }
});
</script>
</body>
</html>
