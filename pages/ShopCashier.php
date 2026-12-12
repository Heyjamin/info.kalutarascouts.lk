<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_shop_schema($conn);

$flash = flash_pull();
$error = '';
$canPos = finance_can_shop_cashier($conn) || finance_can_shop_supervisor($conn);
$cashiers = shop_cashier_list($conn, true);
$chequeBooks = finance_cheque_books_list($conn, 'shop', true);
if (!$chequeBooks) {
    $chequeBooks = finance_cheque_books_list($conn, 'district', true);
}
$shopItems = finance_inventory_item_list($conn, ['is_shop_item' => 1]);
$barcodeMode = finance_setting($conn, 'shop_barcode_mode', 'wedge');

$cashierId = request_int('cashier_id', 0);
if ($cashierId <= 0) {
    $cashierId = request_int('cashier_id', 0, 'GET');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canPos) {
    $guardError = null;
    $action = request_enum('do', ['check_in', 'login', 'sell', 'logout'], '');
    if (!form_guard('shop-cashier-pos', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($action === 'check_in') {
        $cashierId = request_int('cashier_id', 0);
        $result = shop_cashier_check_in($conn, $cashierId, request_string('device_note', 120));
        if (!empty($result['ok'])) {
            flash_set('success', 'Checked in.');
            header('Location: ShopCashier.php?cashier_id=' . $cashierId);
            exit();
        }
        $error = $result['error'] ?? 'Check-in failed.';
    } elseif ($action === 'login') {
        $cashierId = request_int('cashier_id', 0);
        $sess = shop_pos_session_open_for_cashier($conn, $cashierId);
        $result = shop_pos_login($conn, $cashierId, request_string('pin', 40), $sess ? (int) $sess['id'] : null);
        if (!empty($result['ok'])) {
            flash_set('success', 'POS login open.');
            header('Location: ShopCashier.php?cashier_id=' . $cashierId);
            exit();
        }
        $error = $result['error'] ?? 'Login failed.';
    } elseif ($action === 'logout') {
        $cashierId = request_int('cashier_id', 0);
        shop_pos_logout($conn, $cashierId);
        flash_set('success', 'Logged out of POS.');
        header('Location: ShopCashier.php?cashier_id=' . $cashierId);
        exit();
    } elseif ($action === 'sell') {
        $cashierId = request_int('cashier_id', 0);
        $itemIds = $_POST['item_id'] ?? [];
        $qtys = $_POST['qty'] ?? [];
        $lines = [];
        if (is_array($itemIds)) {
            foreach ($itemIds as $i => $iid) {
                $iid = (int) $iid;
                $qty = (float) (is_array($qtys) ? ($qtys[$i] ?? 0) : 0);
                if ($iid > 0 && $qty > 0) {
                    $lines[] = ['item_id' => $iid, 'qty' => $qty];
                }
            }
        }
        $tender = request_enum('tender', ['cash', 'shop_bank', 'cheque'], 'cash');
        $chequeOpts = [];
        if ($tender === 'cheque') {
            $chequeOpts = [
                'book_id' => request_int('cheque_book_id', 0),
                'payee' => request_string('cheque_payee', 200) ?: 'Scout Shop',
            ];
        }
        $result = shop_sale_post(
            $conn,
            $cashierId,
            $lines,
            $tender,
            request_string('sale_date', 12) ?: date('Y-m-d'),
            request_string('customer_name', 200),
            null,
            $chequeOpts
        );
        if (!empty($result['ok'])) {
            flash_set('success', 'Sale ' . ($result['bill_no'] ?? '') . ' posted.');
            header('Location: ShopBillView.php?id=' . (int) $result['id']);
            exit();
        }
        $error = $result['error'] ?? 'Sale failed.';
    }
}

$session = $cashierId > 0 ? shop_pos_session_open_for_cashier($conn, $cashierId) : null;
$login = $cashierId > 0 ? shop_pos_active_login($conn, $cashierId) : null;
$attendance = $cashierId > 0 ? shop_cashier_open_attendance($conn, $cashierId) : null;
$gate = $cashierId > 0 ? shop_pos_can_sell($conn, $cashierId) : ['ok' => false, 'error' => 'Select a cashier'];
$catalogJson = [];
foreach ($shopItems as $it) {
    $catalogJson[] = [
        'id' => (int) $it['id'],
        'sku' => $it['sku'],
        'name' => $it['name'],
        'barcode' => (string) ($it['barcode'] ?? ''),
        'barcode_alt' => (string) ($it['barcode_alt'] ?? ''),
        'price' => finance_inventory_net_sell_price($it),
        'qty' => (float) $it['qty_on_hand'],
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="shop-barcode-mode" content="<?php echo h($barcodeMode); ?>">
    <title>Shop POS</title>
    <?php portal_styles('../'); ?>
    <style>
      .shop-pos-layout { display:grid; grid-template-columns: 1.1fr 1fr; gap:1rem; }
      @media (max-width: 900px) { .shop-pos-layout { grid-template-columns: 1fr; } }
      .shop-pos-cart { min-height: 18rem; }
      .shop-pos-cart .table { font-size: 1.05rem; }
      .shop-pos-total { font-size: 1.75rem; font-weight: 700; }
    </style>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Shop POS</p>
            <h1><?php echo ks_icon('scan-barcode', 'ks-icon', 26); ?> Sell</h1>
            <p class="lede">Simplified mast · large cart · tender cash / shop bank / cheque. Open a drawer session first.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Session</span><strong><?php echo $session ? h($session['session_no']) : 'None'; ?></strong></div>
            <div><span class="finance-meta-label">Login</span><strong><?php echo $login ? 'Active' : 'Off'; ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ShopSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <?php if (!$canPos): ?>
        <div class="ks-sheet"><p class="hint mb-0">You need shop cashier access to use POS.</p></div>
    <?php else: ?>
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
            <div class="col-md-7 d-flex flex-wrap gap-2">
                <a class="btn btn-secondary" href="ShopPosSession.php<?php echo $cashierId ? '?cashier_id=' . (int) $cashierId : ''; ?>">Drawer session</a>
                <a class="btn btn-secondary" href="ScoutShop.php">Catalog</a>
            </div>
        </div>
    </form>

    <?php if ($cashierId > 0): ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <?php if (!$attendance): ?>
        <form method="post"><?php echo csrf_field(); ?>
            <input type="hidden" name="do" value="check_in">
            <input type="hidden" name="cashier_id" value="<?php echo (int) $cashierId; ?>">
            <button class="btn btn-outline-primary" type="submit">Check in</button>
        </form>
        <?php endif; ?>
        <?php if ($attendance && !$login): ?>
        <form method="post" class="d-flex gap-2"><?php echo csrf_field(); ?>
            <input type="hidden" name="do" value="login">
            <input type="hidden" name="cashier_id" value="<?php echo (int) $cashierId; ?>">
            <input class="form-control" style="width:8rem" type="password" name="pin" placeholder="PIN" required>
            <button class="btn btn-primary" type="submit">POS login</button>
        </form>
        <?php endif; ?>
        <?php if ($login): ?>
        <form method="post"><?php echo csrf_field(); ?>
            <input type="hidden" name="do" value="logout">
            <input type="hidden" name="cashier_id" value="<?php echo (int) $cashierId; ?>">
            <button class="btn btn-secondary" type="submit">Logout</button>
        </form>
        <?php endif; ?>
        <?php if (empty($gate['ok'])): ?>
            <span class="hint align-self-center"><?php echo h($gate['error'] ?? ''); ?></span>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if (!empty($gate['ok'])): ?>
    <form method="post" class="shop-pos-layout" id="pos-form" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="sell">
        <input type="hidden" name="cashier_id" value="<?php echo (int) $cashierId; ?>">
        <div class="ks-sheet">
            <h3 style="margin-top:0;">Scan / add</h3>
            <input class="form-control form-control-lg mb-3" id="pos_scan" data-barcode-target="pos" autocomplete="off" placeholder="Scan barcode or type SKU + Enter">
            <div class="mb-3">
                <label class="form-label" for="catalog_pick">Catalog</label>
                <select class="form-select" id="catalog_pick">
                    <option value="">— Add item —</option>
                    <?php foreach ($shopItems as $it): ?>
                        <option value="<?php echo (int) $it['id']; ?>"
                            data-price="<?php echo h((string) finance_inventory_net_sell_price($it)); ?>"
                            data-name="<?php echo h($it['name']); ?>">
                            <?php echo h($it['sku'] . ' · ' . $it['name'] . ' · ' . finance_lkr(finance_inventory_net_sell_price($it))); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="customer_name">Customer</label>
                    <input class="form-control" id="customer_name" name="customer_name" maxlength="200">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="sale_date">Sale date</label>
                    <input type="date" class="form-control" id="sale_date" name="sale_date" value="<?php echo h(date('Y-m-d')); ?>">
                </div>
            </div>
        </div>
        <div class="ks-sheet shop-pos-cart">
            <h3 style="margin-top:0;">Cart</h3>
            <table class="table" id="cart-table">
                <thead><tr><th>Item</th><th>Qty</th><th class="finance-amount">Price</th><th></th></tr></thead>
                <tbody id="cart-body"></tbody>
            </table>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span>Total</span>
                <span class="shop-pos-total finance-amount" id="cart-total">LKR 0.00</span>
            </div>
            <div class="mb-3">
                <span class="form-label d-block">Tender</span>
                <label class="form-check form-check-inline"><input class="form-check-input" type="radio" name="tender" value="cash" checked> Cash</label>
                <label class="form-check form-check-inline"><input class="form-check-input" type="radio" name="tender" value="shop_bank"> Bank transfer</label>
                <label class="form-check form-check-inline"><input class="form-check-input" type="radio" name="tender" value="cheque"> Cheque</label>
            </div>
            <div id="cheque-fields" class="row g-2 mb-3" hidden>
                <div class="col-md-6">
                    <select class="form-select" name="cheque_book_id" data-no-search="1">
                        <option value="">Cheque book</option>
                        <?php foreach ($chequeBooks as $b): ?>
                            <option value="<?php echo (int) $b['id']; ?>"><?php echo h($b['book_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <input class="form-control" name="cheque_payee" value="Scout Shop" maxlength="200">
                </div>
            </div>
            <button class="btn btn-primary btn-lg w-100" type="submit">Complete sale</button>
        </div>
    </form>
    <?php endif; ?>
    <?php endif; ?>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_finance_scripts('../'); ?>
<script src="../js/shop-barcode.js"></script>
<script>
(function () {
  var catalog = <?php echo json_encode($catalogJson, JSON_UNESCAPED_UNICODE); ?>;
  var body = document.getElementById('cart-body');
  var totalEl = document.getElementById('cart-total');
  var pick = document.getElementById('catalog_pick');
  if (!body) return;
  var cart = {};

  function money(n) {
    return 'LKR ' + (Math.round(n * 100) / 100).toFixed(2);
  }
  function render() {
    body.innerHTML = '';
    var total = 0;
    Object.keys(cart).forEach(function (id) {
      var line = cart[id];
      total += line.price * line.qty;
      var tr = document.createElement('tr');
      tr.innerHTML = '<td>' + line.name +
        '<input type="hidden" name="item_id[]" value="' + id + '"></td>' +
        '<td><input class="form-control" name="qty[]" value="' + line.qty + '" data-id="' + id + '" style="width:5rem"></td>' +
        '<td class="finance-amount">' + money(line.price) + '</td>' +
        '<td><button type="button" class="btn btn-sm btn-secondary" data-rm="' + id + '">×</button></td>';
      body.appendChild(tr);
    });
    totalEl.textContent = money(total);
    body.querySelectorAll('input[name="qty[]"]').forEach(function (inp) {
      inp.addEventListener('change', function () {
        var id = inp.getAttribute('data-id');
        cart[id].qty = Math.max(0.001, parseFloat(inp.value) || 1);
        render();
      });
    });
    body.querySelectorAll('[data-rm]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        delete cart[btn.getAttribute('data-rm')];
        render();
      });
    });
  }
  function addItem(item, qty) {
    if (!item) return;
    qty = qty || 1;
    if (cart[item.id]) cart[item.id].qty += qty;
    else cart[item.id] = { name: item.name, price: item.price, qty: qty };
    render();
  }
  function findCode(code) {
    code = String(code || '').trim();
    for (var i = 0; i < catalog.length; i++) {
      var it = catalog[i];
      if (it.sku === code || it.barcode === code || it.barcode_alt === code) return it;
    }
    return null;
  }
  if (pick) {
    pick.addEventListener('change', function () {
      var id = parseInt(pick.value, 10);
      if (!id) return;
      for (var i = 0; i < catalog.length; i++) {
        if (catalog[i].id === id) { addItem(catalog[i], 1); break; }
      }
      pick.value = '';
    });
  }
  document.querySelectorAll('input[name="tender"]').forEach(function (r) {
    r.addEventListener('change', function () {
      var box = document.getElementById('cheque-fields');
      if (box) box.hidden = r.value !== 'cheque' || !r.checked ? (document.querySelector('input[name="tender"]:checked').value !== 'cheque') : false;
      box.hidden = document.querySelector('input[name="tender"]:checked').value !== 'cheque';
    });
  });
  window.ShopBarcode && window.ShopBarcode.init({
    mode: <?php echo json_encode($barcodeMode); ?>,
    onScan: function (code) {
      var item = findCode(code);
      if (item) addItem(item, 1);
      else {
        var scan = document.getElementById('pos_scan');
        if (scan) scan.value = code;
      }
    }
  });
  var scan = document.getElementById('pos_scan');
  if (scan) {
    scan.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        var item = findCode(scan.value);
        if (item) { addItem(item, 1); scan.value = ''; }
      }
    });
  }
})();
</script>
</body>
</html>
