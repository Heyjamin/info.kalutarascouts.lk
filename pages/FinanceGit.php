<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_procurement_schema($conn);

$flash = flash_pull();
$error = '';
$canAct = finance_can_grn($conn);
$poId = request_int('po_id', 0, 'GET');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAct) {
    $guardError = null;
    if (!form_guard('finance-git', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $qty = finance_parse_money_input(request_string('qty', 20), false);
        $result = finance_git_mark_shipped(
            $conn,
            request_int('po_line_id', 0),
            (float) ($qty ?? 0),
            request_string('shipped_on', 12) ?: date('Y-m-d'),
            request_string('carrier_ref', 120),
            request_string('post_je', 5) !== '0'
        );
        if (!empty($result['ok'])) {
            flash_set('success', 'GIT recorded #' . (int) ($result['id'] ?? 0));
            header('Location: FinanceGit.php' . ($poId > 0 ? '?po_id=' . $poId : ''));
            exit();
        }
        $error = $result['error'] ?? 'GIT failed.';
    }
}

$openLines = [];
$sql = "SELECT l.*, p.po_no, p.status AS po_status, s.name AS supplier_name
        FROM finance_po_line l
        INNER JOIN finance_purchase_order p ON p.id = l.po_id
        INNER JOIN finance_supplier s ON s.id = p.supplier_id
        WHERE p.status IN ('issued','partial')
          AND (l.qty_ordered - l.qty_received - l.qty_in_transit) > 0.0005";
if ($poId > 0) {
    $sql .= ' AND p.id = ' . (int) $poId;
}
$sql .= ' ORDER BY p.id DESC, l.id ASC LIMIT 200';
$res = @$conn->query($sql);
while ($res && ($row = $res->fetch_assoc())) {
    $openLines[] = $row;
}
if ($res) {
    $res->free();
}

$gits = [];
$gr = @$conn->query(
    'SELECT g.*, p.po_no FROM finance_git g
     INNER JOIN finance_purchase_order p ON p.id = g.po_id
     ORDER BY g.id DESC LIMIT 60'
);
while ($gr && ($row = $gr->fetch_assoc())) {
    $gits[] = $row;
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
    <title>Goods in Transit</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Procurement</p>
            <h1><?php echo ks_icon('ship', 'ks-icon', 26); ?> Goods in transit</h1>
            <p class="lede">Mark PO lines as shipped / in transit (optional JE Dr 1280 / Cr 1290).</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Open lines</span><strong><?php echo count($openLines); ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ProcurementSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>
    <?php render_finance_capability_notice($canAct, 'GRN / goods in transit'); ?>

    <?php if ($canAct): ?>
    <form method="post" class="ks-sheet mb-3" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <h3 style="margin-top:0;">Mark shipped</h3>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="po_line_id">PO line</label>
                <select class="form-select" id="po_line_id" name="po_line_id" required>
                    <option value="">— Choose —</option>
                    <?php foreach ($openLines as $ln): ?>
                        <?php $remain = round((float) $ln['qty_ordered'] - (float) $ln['qty_received'] - (float) $ln['qty_in_transit'], 3); ?>
                        <option value="<?php echo (int) $ln['id']; ?>">
                            <?php echo h($ln['po_no'] . ' · ' . $ln['description'] . ' · remain ' . $remain); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="qty">Qty</label>
                <input class="form-control" id="qty" name="qty" required>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="shipped_on">Shipped on</label>
                <input type="date" class="form-control" id="shipped_on" name="shipped_on" value="<?php echo h(date('Y-m-d')); ?>" required>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="carrier_ref">Carrier ref</label>
                <input class="form-control" id="carrier_ref" name="carrier_ref" maxlength="120">
            </div>
            <div class="col-12">
                <label class="form-check">
                    <input class="form-check-input" type="checkbox" name="post_je" value="1" checked>
                    <span class="form-check-label">Post GIT journal</span>
                </label>
            </div>
        </div>
        <button class="btn btn-primary mt-3" type="submit">Record GIT</button>
    </form>
    <?php endif; ?>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-page-length="25" data-order-col="0" data-order-dir="desc">
            <thead>
                <tr>
                    <th>#</th>
                    <th>PO</th>
                    <th>Line</th>
                    <th class="finance-amount">Qty</th>
                    <th>Shipped</th>
                    <th>Status</th>
                    <th>Carrier</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($gits as $g): ?>
                <tr>
                    <td><?php echo (int) $g['id']; ?></td>
                    <td><?php echo h($g['po_no']); ?></td>
                    <td><?php echo (int) $g['po_line_id']; ?></td>
                    <td class="finance-amount"><?php echo h((string) $g['qty']); ?></td>
                    <td><?php echo h($g['shipped_on']); ?></td>
                    <td><?php echo h($g['status']); ?></td>
                    <td><?php echo h($g['carrier_ref']); ?></td>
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
