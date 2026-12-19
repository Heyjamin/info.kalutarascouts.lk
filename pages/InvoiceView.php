<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
$id = request_int('id', 0, 'GET');
$inv = $id ? finance_invoice_get($conn, $id) : null;
if (!$inv) {
    flash_set('danger', 'Invoice not found.');
    header('Location: Finance.php');
    exit();
}
$canVoid = finance_can_collect($conn) || finance_can_authorize($conn) || role_is_admin(app_role());
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canVoid) {
    $guardError = null;
    if (!form_guard('invoice-void', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif (request_string('action', 20) === 'void') {
        $reason = request_string('void_reason', 255);
        $result = finance_void_invoice($conn, $id, $reason);
        if (!empty($result['ok'])) {
            flash_set('success', 'Invoice ' . ($inv['invoice_no'] ?? '') . ' voided.');
            header('Location: InvoiceView.php?id=' . (int) $id);
            exit();
        }
        $error = $result['error'] ?? 'Could not void invoice.';
    }
    $inv = finance_invoice_get($conn, $id) ?: $inv;
}
$lines = finance_invoice_lines($conn, $id);
$flash = flash_pull();
$payerType = (string) ($inv['payer_type'] ?? 'other');
$isVoid = (string) ($inv['status'] ?? '') === 'void';
$isIssued = (string) ($inv['status'] ?? '') === 'issued';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice <?php echo h($inv['invoice_no']); ?></title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <?php render_flash($flash); ?>
    <?php render_finance_error($error, 'invoice-void-alert'); ?>
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('receipt', 'ks-icon', 20); ?> <?php echo h($inv['invoice_no']); ?></h2>
            <p class="lede">
                <?php echo h($inv['invoice_date']); ?>
                · <span class="finance-tag<?php echo $isVoid ? ' is-warn' : ''; ?>"><?php echo h($inv['status']); ?></span>
                · <?php echo h(finance_lkr($inv['total'])); ?>
            </p>
        </div>
        <div class="ks-page-actions">
            <a class="btn btn-primary" href="InvoicePrint.php?id=<?php echo (int) $id; ?>" target="_blank"><?php echo ks_icon('printer', 'ks-icon', 16); ?> Print / PDF</a>
            <a class="btn btn-secondary" href="Finance.php?tab=collect"><?php echo ks_icon('wallet', 'ks-icon', 16); ?> Collect</a>
        </div>
    </div>
    <?php if ($isVoid && !empty($inv['void_reason'])): ?>
        <div class="finance-banner is-warn mb-3" role="status">
            Voided<?php echo !empty($inv['voided_at']) ? ' on ' . h(substr((string) $inv['voided_at'], 0, 16)) : ''; ?>
            <?php if (!empty($inv['voided_by'])): ?> by <?php echo h((string) $inv['voided_by']); ?><?php endif; ?>
            — <?php echo h((string) $inv['void_reason']); ?>
        </div>
    <?php endif; ?>
    <div class="ks-sheet mb-3">
        <h3 style="margin-top:0;font-size:1.05rem;">Received from</h3>
        <p class="mb-1"><span class="finance-tag"><?php echo h(finance_payer_type_label($payerType)); ?></span></p>
        <p class="mb-1"><strong><?php echo h($inv['payer_name'] ?: '—'); ?></strong></p>
        <?php if (!empty($inv['payer_reg_no'])): ?>
            <p class="mb-1 hint">Reg. No. <?php echo h($inv['payer_reg_no']); ?></p>
        <?php endif; ?>
        <?php if (!empty($inv['payer_group'])): ?>
            <p class="mb-1 hint">Scout group: <?php echo h($inv['payer_group']); ?></p>
        <?php endif; ?>
        <?php if (!empty($inv['payer_section'])): ?>
            <p class="mb-1 hint">Section: <?php echo h($inv['payer_section']); ?></p>
        <?php endif; ?>
        <?php if (!empty($inv['payer_address'])): ?>
            <p class="mb-1 hint">Address: <?php echo h($inv['payer_address']); ?></p>
        <?php endif; ?>
        <?php if (!empty($inv['payer_phone'])): ?>
            <p class="mb-1 hint">Contact: <?php echo h($inv['payer_phone']); ?></p>
        <?php endif; ?>
        <?php if (!empty($inv['payer_email'])): ?>
            <p class="mb-1 hint">Email: <?php echo h($inv['payer_email']); ?></p>
        <?php endif; ?>
        <?php
        $wdb = (isset($conn_wdb) && $conn_wdb instanceof mysqli) ? $conn_wdb : null;
        $issuer = finance_staff_display($wdb, (string) ($inv['issued_by'] ?? ''), 'Finance officer');
        ?>
        <p class="hint mb-0 mt-2">Issued by <?php echo h($issuer['name']); ?><?php echo $issuer['title'] !== '' ? ' (' . h($issuer['title']) . ')' : ''; ?>
            · Officer: <?php echo h($inv['officer_name_snapshot'] ?: '—'); ?>
            <?php if (!empty($inv['notes'])): ?> · Notes: <?php echo h($inv['notes']); ?><?php endif; ?></p>
    </div>
    <div class="ks-sheet p-0 ks-table-card mb-3">
        <table class="table table-striped mb-0" data-ks-table data-ks-search="1"
               data-export-title="Invoice <?php echo h($inv['invoice_no']); ?>" data-page-length="25" data-order-col="0" data-order-dir="asc">
            <thead><tr><th>Description</th><th>Type</th><th class="finance-amount">Amount (LKR)</th></tr></thead>
            <tbody>
            <?php foreach ($lines as $ln): ?>
                <tr>
                    <td><?php echo h($ln['description']); ?></td>
                    <td><?php echo h(finance_line_type_label((string) $ln['line_type'])); ?></td>
                    <td class="finance-amount" data-order="<?php echo (float) $ln['line_total']; ?>"><?php echo h(finance_lkr($ln['line_total'])); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($isIssued && $canVoid): ?>
        <div class="ks-sheet">
            <h3 style="margin-top:0;font-size:1.05rem;"><?php echo ks_icon('ban', 'ks-icon', 18); ?> Void invoice</h3>
            <p class="hint">Reverses cash and Due to NHQ posts, clears linked census payment marks, and keeps this invoice number as void. Cannot void if cash or NHQ balances are already spent or remitted.</p>
            <form method="post" class="row g-2 align-items-end" data-finance-form data-finance-alert="invoice-void-alert" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="void">
                <div class="col-md-8">
                    <label class="form-label" for="void_reason">Reason *</label>
                    <input class="form-control" id="void_reason" name="void_reason" required maxlength="255" placeholder="e.g. Issued in error / wrong payer">
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-outline-danger w-100" data-ks-confirm="Void this invoice?" data-ks-confirm-detail="Ledger posts for this invoice will reverse." data-ks-confirm-danger="1">
                        <?php echo ks_icon('ban', 'ks-icon', 16); ?> Void invoice
                    </button>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
<?php portal_finance_scripts('../'); ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
