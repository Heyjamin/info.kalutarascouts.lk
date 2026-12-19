<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_shop_schema($conn);

$flash = flash_pull();
$error = '';
$canAct = finance_can_shop_cashier($conn) || finance_can_shop_supervisor($conn);
$cashiers = shop_cashier_list($conn, true);
$cashierId = request_int('cashier_id', 0, 'GET');
if ($cashierId <= 0) {
    $cashierId = request_int('cashier_id', 0);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAct) {
    $guardError = null;
    $action = request_enum('do', ['open', 'close', 'movement'], '');
    if (!form_guard('shop-pos-session', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($action === 'open') {
        $cashierId = request_int('cashier_id', 0);
        $float = finance_parse_money_input(request_string('opening_float', 20), true, 0.0);
        $result = shop_pos_session_open(
            $conn,
            $cashierId,
            request_string('business_date', 12) ?: date('Y-m-d'),
            (float) ($float ?? 0)
        );
        if (!empty($result['ok'])) {
            flash_set('success', 'Drawer session ' . ($result['session_no'] ?? '') . ' opened.');
            header('Location: ShopPosSession.php?cashier_id=' . $cashierId);
            exit();
        }
        $error = $result['error'] ?? 'Could not open session.';
    } elseif ($action === 'close') {
        $sid = request_int('session_id', 0);
        $counted = finance_parse_money_input(request_string('closing_counted', 20), true);
        $result = shop_pos_session_close($conn, $sid, (float) ($counted ?? 0), request_string('notes', 255));
        if (!empty($result['ok'])) {
            flash_set('success', 'Session closed. Over/short: ' . finance_lkr($result['over_short'] ?? 0));
            header('Location: ShopPosSession.php?cashier_id=' . request_int('cashier_id', 0));
            exit();
        }
        $error = $result['error'] ?? 'Close failed.';
    } elseif ($action === 'movement') {
        $amt = finance_parse_money_input(request_string('amount', 20), false);
        $result = shop_pos_cash_movement_add(
            $conn,
            request_int('session_id', 0),
            request_enum('movement_type', ['top_up', 'drop', 'payout'], 'drop'),
            (float) ($amt ?? 0),
            request_string('reason', 255)
        );
        if (!empty($result['ok'])) {
            flash_set('success', 'Cash movement recorded.');
            header('Location: ShopPosSession.php?cashier_id=' . request_int('cashier_id', 0));
            exit();
        }
        $error = $result['error'] ?? 'Movement failed.';
    }
}

$openSession = $cashierId > 0 ? shop_pos_session_open_for_cashier($conn, $cashierId) : null;
$expected = $openSession ? shop_pos_session_expected_cash($conn, (int) $openSession['id']) : 0.0;

$sessions = [];
$sql = 'SELECT s.*, c.display_name FROM shop_pos_session s
        LEFT JOIN shop_cashier c ON c.id = s.cashier_id';
if ($cashierId > 0) {
    $sql .= ' WHERE s.cashier_id = ' . (int) $cashierId;
}
$sql .= ' ORDER BY s.id DESC LIMIT 40';
$sr = @$conn->query($sql);
while ($sr && ($row = $sr->fetch_assoc())) {
    $sessions[] = $row;
}
if ($sr) {
    $sr->free();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS Drawer Session</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Shop</p>
            <h1><?php echo ks_icon('door-open', 'ks-icon', 26); ?> Drawer open / close</h1>
            <p class="lede">Open a POS float, record drops / top-ups, and close with a cash count.</p>
        </div>
        <div class="finance-hero-meta">
            <?php if ($openSession): ?>
            <div><span class="finance-meta-label">Open</span><strong><?php echo h($openSession['session_no']); ?></strong></div>
            <div><span class="finance-meta-label">Expected cash</span><strong><?php echo h(finance_lkr($expected)); ?></strong></div>
            <?php else: ?>
            <div><span class="finance-meta-label">Open session</span><strong>None</strong></div>
            <?php endif; ?>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ShopSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <form method="get" class="ks-sheet mb-3">
        <div class="row g-3 align-items-end">
            <div class="col-md-5">
                <label class="form-label" for="cashier_id">Cashier</label>
                <select class="form-select" id="cashier_id" name="cashier_id" onchange="this.form.submit()">
                    <option value="">— Choose —</option>
                    <?php foreach ($cashiers as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>" <?php echo $cashierId === (int) $c['id'] ? 'selected' : ''; ?>><?php echo h($c['display_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3"><a class="btn btn-secondary" href="ShopCashier.php<?php echo $cashierId ? '?cashier_id=' . (int) $cashierId : ''; ?>">Go to POS</a></div>
        </div>
    </form>

    <?php if ($canAct && $cashierId > 0 && !$openSession): ?>
    <form method="post" class="ks-sheet mb-3" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="open">
        <input type="hidden" name="cashier_id" value="<?php echo (int) $cashierId; ?>">
        <h3 style="margin-top:0;">Open drawer</h3>
        <p class="hint">Cashier must be checked in and POS-logged before opening.</p>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label" for="business_date">Business date</label>
                <input type="date" class="form-control" id="business_date" name="business_date" value="<?php echo h(date('Y-m-d')); ?>" required>
            </div>
            <div class="col-md-4 finance-money-field">
                <label class="form-label" for="opening_float">Opening float</label>
                <input class="form-control finance-money-input" id="opening_float" name="opening_float" data-finance-money value="0" required>
            </div>
        </div>
        <button class="btn btn-primary mt-3" type="submit">Open session</button>
    </form>
    <?php endif; ?>

    <?php if ($canAct && $openSession): ?>
    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <form method="post" class="ks-sheet" data-finance-form data-finance-alert="finance-form-alert" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="movement">
                <input type="hidden" name="cashier_id" value="<?php echo (int) $cashierId; ?>">
                <input type="hidden" name="session_id" value="<?php echo (int) $openSession['id']; ?>">
                <h3 style="margin-top:0;">Cash movement</h3>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="movement_type">Type</label>
                        <select class="form-select" id="movement_type" name="movement_type" data-no-search="1">
                            <option value="drop">Drop</option>
                            <option value="top_up">Top up</option>
                            <option value="payout">Payout</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="amount">Amount</label>
                        <input class="form-control finance-money-input" id="amount" name="amount" data-finance-money data-money-positive="1" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="reason">Reason</label>
                        <input class="form-control" id="reason" name="reason" maxlength="255">
                    </div>
                </div>
                <button class="btn btn-primary mt-3" type="submit">Record</button>
            </form>
        </div>
        <div class="col-lg-6">
            <form method="post" class="ks-sheet" data-finance-form data-finance-alert="finance-form-alert" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="close">
                <input type="hidden" name="cashier_id" value="<?php echo (int) $cashierId; ?>">
                <input type="hidden" name="session_id" value="<?php echo (int) $openSession['id']; ?>">
                <h3 style="margin-top:0;">Close drawer</h3>
                <p class="hint">Expected cash <?php echo h(finance_lkr($expected)); ?></p>
                <div class="mb-3">
                    <label class="form-label" for="closing_counted">Counted cash</label>
                    <input class="form-control finance-money-input" id="closing_counted" name="closing_counted" data-finance-money required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="notes">Notes</label>
                    <input class="form-control" id="notes" name="notes" maxlength="255">
                </div>
                <button class="btn btn-primary" type="submit" data-ks-confirm="Close this drawer session?" data-ks-confirm-detail="Counted cash will be recorded and the POS drawer locked.">Close session</button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <div class="ks-sheet p-0 ks-table-card">
        <table class="table table-striped mb-0" data-ks-table data-page-length="25" data-order-col="0" data-order-dir="desc">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Session</th>
                    <th>Cashier</th>
                    <th>Date</th>
                    <th>Status</th>
                    <th class="finance-amount">Open float</th>
                    <th class="finance-amount">Expected</th>
                    <th class="finance-amount">Counted</th>
                    <th class="finance-amount">Over/short</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($sessions as $s): ?>
                <tr>
                    <td><?php echo (int) $s['id']; ?></td>
                    <td><?php echo h($s['session_no']); ?></td>
                    <td><?php echo h($s['display_name'] ?? ''); ?></td>
                    <td><?php echo h($s['business_date']); ?></td>
                    <td><?php echo h($s['status']); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($s['opening_float'])); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($s['expected_cash'] ?? 0)); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($s['closing_counted_cash'] ?? 0)); ?></td>
                    <td class="finance-amount"><?php echo h(finance_lkr($s['over_short'] ?? 0)); ?></td>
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
