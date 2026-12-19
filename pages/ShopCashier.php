<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);
ensure_finance_shop_schema($conn);

$flash = flash_pull();
$error = '';
$canPos = finance_can_shop_cashier($conn) || finance_can_shop_supervisor($conn);
$cashiers = shop_cashier_list($conn, true);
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
                'cheque_no' => request_string('cheque_no', 40),
                'cheque_bank' => request_string('cheque_bank', 120),
                'cheque_date' => request_string('cheque_date', 12),
                'cheque_drawer' => request_string('cheque_drawer', 200),
            ];
        } elseif ($tender === 'shop_bank') {
            $chequeOpts = [
                'bank_ref' => request_string('bank_ref', 80),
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
            $chequeOpts,
            request_string('customer_address', 255),
            request_string('customer_contact', 80)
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
$cashierName = '';
foreach ($cashiers as $c) {
    if ((int) $c['id'] === $cashierId) {
        $cashierName = (string) $c['display_name'];
        break;
    }
}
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
    <?php if (function_exists("portal_analytics_tags")) { portal_analytics_tags(); } ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="shop-barcode-mode" content="<?php echo h($barcodeMode); ?>">
    <title>Shop POS</title>
    <?php portal_styles('../'); ?>
</head>
<body class="is-staff is-pos">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4 finance-hub">
    <header class="finance-hero">
        <div class="finance-hero-copy">
            <p class="finance-eyebrow">Scout Shop</p>
            <h1><?php echo ks_icon('scan-barcode', 'ks-icon', 26); ?> Point of Sale</h1>
            <p class="lede">Scan or pick items · build the cart · take cash, bank transfer, or cheque · print the receipt.</p>
        </div>
        <div class="finance-hero-meta">
            <div><span class="finance-meta-label">Drawer</span><strong><?php echo $session ? h($session['session_no']) : 'Closed'; ?></strong></div>
            <div><span class="finance-meta-label">POS login</span><strong><?php echo $login ? 'Active' : 'Off'; ?></strong></div>
            <div><span class="finance-meta-label">Cashier</span><strong><?php echo $cashierName !== '' ? h($cashierName) : '—'; ?></strong></div>
        </div>
    </header>
    <?php include '../components/FinanceNav.php'; ?>
    <?php include '../components/ShopSubNav.php'; ?>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <?php if (!$canPos): ?>
        <div class="ks-sheet"><p class="hint mb-0">You need shop cashier access to use the POS terminal.</p></div>
    <?php else: ?>

    <div class="pos-terminal<?php echo !empty($gate['ok']) ? ' is-selling' : ''; ?>">
        <?php if (empty($gate['ok'])): ?>
        <aside class="pos-side">
            <form method="get" class="pos-panel">
                <div class="pos-panel-head">
                    <h3>Terminal</h3>
                    <p>Select cashier and open the drawer session before selling.</p>
                </div>
                <label class="form-label" for="cashier_id">Cashier</label>
                <select class="form-select form-select-lg mb-3" id="cashier_id" name="cashier_id" onchange="this.form.submit()">
                    <option value="">— Choose cashier —</option>
                    <?php foreach ($cashiers as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>" <?php echo $cashierId === (int) $c['id'] ? 'selected' : ''; ?>><?php echo h($c['display_name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-secondary" href="ShopPosSession.php<?php echo $cashierId ? '?cashier_id=' . (int) $cashierId : ''; ?>">Drawer session</a>
                    <a class="btn btn-outline-secondary" href="ScoutShop.php">Catalog</a>
                </div>
            </form>

            <?php if ($cashierId > 0): ?>
            <div class="pos-panel">
                <div class="pos-panel-head">
                    <h3>Shift controls</h3>
                    <p><?php echo h($cashierName); ?></p>
                </div>
                <div class="pos-shift-actions">
                    <?php if (!$attendance): ?>
                    <form method="post"><?php echo csrf_field(); ?>
                        <input type="hidden" name="do" value="check_in">
                        <input type="hidden" name="cashier_id" value="<?php echo (int) $cashierId; ?>">
                        <button class="btn btn-outline-primary w-100" type="submit">Check in</button>
                    </form>
                    <?php endif; ?>
                    <?php if ($attendance && !$login): ?>
                    <form method="post" class="pos-pin-form"><?php echo csrf_field(); ?>
                        <input type="hidden" name="do" value="login">
                        <input type="hidden" name="cashier_id" value="<?php echo (int) $cashierId; ?>">
                        <input class="form-control form-control-lg" type="password" name="pin" placeholder="Enter PIN" required autocomplete="off">
                        <button class="btn btn-primary w-100" type="submit">Unlock POS</button>
                    </form>
                    <?php endif; ?>
                    <?php if (empty($gate['ok'])): ?>
                        <p class="hint mb-0"><?php echo h($gate['error'] ?? ''); ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </aside>
        <div class="pos-panel pos-locked">
            <div class="pos-locked-copy">
                <?php echo ks_icon('lock', 'ks-icon', 28); ?>
                <h3>POS locked</h3>
                <p>Select a cashier, check in, open a drawer session, then unlock with PIN to start selling.</p>
            </div>
        </div>
        <?php else: ?>

        <form method="post" class="pos-selling" id="pos-form" data-finance-form data-finance-alert="finance-form-alert" novalidate>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="do" value="sell">
            <input type="hidden" name="cashier_id" value="<?php echo (int) $cashierId; ?>">

            <div class="pos-toolbar">
                <div class="pos-toolbar-status">
                    <span class="pos-status-ok"><?php echo ks_icon('shield-check', 'ks-icon', 16); ?> Ready</span>
                    <strong><?php echo h($cashierName); ?></strong>
                    <span class="pos-toolbar-sep">·</span>
                    <span><?php echo $session ? h($session['session_no']) : '—'; ?></span>
                </div>
                <div class="pos-toolbar-actions">
                    <label class="pos-toolbar-date" for="sale_date">
                        <span>Sale date</span>
                        <input type="date" class="form-control form-control-sm" id="sale_date" name="sale_date" value="<?php echo h(date('Y-m-d')); ?>">
                    </label>
                    <a class="btn btn-sm btn-outline-secondary" href="ShopPosSession.php?cashier_id=<?php echo (int) $cashierId; ?>">Drawer</a>
                    <a class="btn btn-sm btn-outline-secondary" href="ScoutShop.php">Catalog</a>
                    <button class="btn btn-sm btn-secondary" type="submit" form="pos-lock-form">Lock</button>
                </div>
            </div>

            <div class="pos-main">
                <section class="pos-panel pos-scan-panel">
                    <div class="pos-panel-head">
                        <h3>Products</h3>
                        <p>Scan barcode, search SKU, or tap + Add</p>
                    </div>
                    <div class="pos-search-bar">
                        <input class="form-control pos-scan-input" id="pos_scan" data-barcode-target="pos" autocomplete="off" autofocus placeholder="Search item, SKU, or scan barcode…">
                    </div>
                    <div class="pos-catalog-pick">
                        <label class="visually-hidden" for="catalog_pick">Catalog pick</label>
                        <select class="form-select" id="catalog_pick">
                            <option value="">— Quick pick from catalog —</option>
                            <?php foreach ($shopItems as $it): ?>
                                <option value="<?php echo (int) $it['id']; ?>">
                                    <?php echo h($it['sku'] . ' · ' . $it['name'] . ' · ' . finance_lkr(finance_inventory_net_sell_price($it))); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="pos-catalog-grid" id="pos-quick-grid" aria-label="Quick items">
                        <?php foreach (array_slice($shopItems, 0, 24) as $it): ?>
                            <button type="button" class="pos-quick-item" data-add-id="<?php echo (int) $it['id']; ?>">
                                <div class="pos-quick-thumb" aria-hidden="true"><?php echo ks_icon('package', 'ks-icon', 22); ?></div>
                                <strong><?php echo h($it['name']); ?></strong>
                                <span><?php echo h($it['sku']); ?></span>
                                <em><?php echo h(finance_lkr(finance_inventory_net_sell_price($it))); ?></em>
                                <span class="pos-quick-add">+ Add</span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </section>

                <section class="pos-panel pos-cart-panel">
                    <div class="pos-customer-block" aria-label="Customer details">
                        <div class="pos-customer-head">
                            <strong>Customer</strong>
                            <span>Optional · saved on the bill</span>
                        </div>
                        <div class="pos-customer-grid">
                            <div>
                                <label class="form-label" for="customer_name">Name</label>
                                <input class="form-control" id="customer_name" name="customer_name" maxlength="200" placeholder="Walk-in" autocomplete="name">
                            </div>
                            <div>
                                <label class="form-label" for="customer_contact">Contact</label>
                                <input class="form-control" id="customer_contact" name="customer_contact" maxlength="80" placeholder="Phone or email" autocomplete="tel">
                            </div>
                            <div class="pos-customer-address">
                                <label class="form-label" for="customer_address">Address</label>
                                <input class="form-control" id="customer_address" name="customer_address" maxlength="255" placeholder="Optional address" autocomplete="street-address">
                            </div>
                        </div>
                    </div>

                    <div class="pos-panel-head pos-cart-head">
                        <div>
                            <h3>Current order</h3>
                            <p><span id="cart-count">0</span> line(s)</p>
                        </div>
                        <button class="btn btn-sm btn-outline-secondary" type="button" id="pos-clear-cart" title="Clear cart"><?php echo ks_icon('trash-2', 'ks-icon', 14); ?> Clear</button>
                    </div>
                    <div class="pos-cart-list" id="cart-body">
                        <div class="pos-cart-empty">Cart is empty — scan or pick an item</div>
                    </div>

                    <div class="pos-totals">
                        <div class="pos-total-row"><span>Subtotal</span><strong id="cart-subtotal">LKR 0.00</strong></div>
                        <div class="pos-total-row is-grand"><span>Total</span><strong id="cart-total">LKR 0.00</strong></div>
                    </div>

                    <div class="pos-tender" role="radiogroup" aria-label="Tender">
                        <label class="pos-tender-opt">
                            <input type="radio" name="tender" value="cash" checked>
                            <span><?php echo ks_icon('banknote', 'ks-icon', 18); ?> Cash</span>
                        </label>
                        <label class="pos-tender-opt">
                            <input type="radio" name="tender" value="shop_bank">
                            <span><?php echo ks_icon('landmark', 'ks-icon', 18); ?> Bank</span>
                        </label>
                        <label class="pos-tender-opt">
                            <input type="radio" name="tender" value="cheque">
                            <span><?php echo ks_icon('file-check', 'ks-icon', 18); ?> Cheque</span>
                        </label>
                    </div>

                    <div id="bank-fields" class="pos-tender-extra d-none" hidden>
                        <div class="pos-extra-field">
                            <label class="form-label" for="bank_ref">Transfer / slip reference</label>
                            <input class="form-control" id="bank_ref" name="bank_ref" maxlength="80" autocomplete="off" placeholder="Bank transfer or deposit slip no." disabled>
                        </div>
                    </div>

                    <div id="cheque-fields" class="pos-tender-extra pos-cheque-grid d-none" hidden>
                        <div class="pos-extra-field">
                            <label class="form-label" for="cheque_no">Cheque number</label>
                            <input class="form-control" id="cheque_no" name="cheque_no" maxlength="40" autocomplete="off" placeholder="e.g. 001234" disabled>
                        </div>
                        <div class="pos-extra-field">
                            <label class="form-label" for="cheque_date">Cheque date</label>
                            <input class="form-control" type="date" id="cheque_date" name="cheque_date" value="<?php echo h(date('Y-m-d')); ?>" disabled>
                        </div>
                        <div class="pos-extra-field">
                            <label class="form-label" for="cheque_bank">Bank</label>
                            <input class="form-control" id="cheque_bank" name="cheque_bank" maxlength="120" autocomplete="off" placeholder="Buyer's bank" disabled>
                        </div>
                        <div class="pos-extra-field">
                            <label class="form-label" for="cheque_drawer">Drawn by</label>
                            <input class="form-control" id="cheque_drawer" name="cheque_drawer" maxlength="200" autocomplete="name" placeholder="Name on cheque" disabled>
                        </div>
                    </div>

                    <button class="btn pos-pay-btn" type="submit" id="pos-pay-btn" disabled>
                        <?php echo ks_icon('credit-card', 'ks-icon', 18); ?>
                        <span>Pay now</span>
                        <strong id="cart-pay-total">LKR 0.00</strong>
                    </button>
                </section>
            </div>
        </form>
        <form method="post" id="pos-lock-form" class="d-none"><?php echo csrf_field(); ?>
            <input type="hidden" name="do" value="logout">
            <input type="hidden" name="cashier_id" value="<?php echo (int) $cashierId; ?>">
        </form>
        <?php endif; ?>
    </div>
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
  var subEl = document.getElementById('cart-subtotal');
  var countEl = document.getElementById('cart-count');
  var payBtn = document.getElementById('pos-pay-btn');
  var pick = document.getElementById('catalog_pick');
  if (!body) return;
  var cart = {};

  function money(n) {
    return 'LKR ' + (Math.round(n * 100) / 100).toFixed(2);
  }
  function byId(id) {
    id = parseInt(id, 10);
    for (var i = 0; i < catalog.length; i++) if (catalog[i].id === id) return catalog[i];
    return null;
  }
  var payTotalEl = document.getElementById('cart-pay-total');
  function render() {
    body.innerHTML = '';
    var total = 0;
    var lines = Object.keys(cart);
    if (!lines.length) {
      body.innerHTML = '<div class="pos-cart-empty">Cart is empty — scan or pick an item</div>';
      if (totalEl) totalEl.textContent = money(0);
      if (subEl) subEl.textContent = money(0);
      if (payTotalEl) payTotalEl.textContent = money(0);
      if (countEl) countEl.textContent = '0';
      if (payBtn) payBtn.disabled = true;
      return;
    }
    lines.forEach(function (id) {
      var line = cart[id];
      var lineTotal = line.price * line.qty;
      total += lineTotal;
      var row = document.createElement('div');
      row.className = 'pos-cart-line';
      row.innerHTML =
        '<div class="pos-cart-line-copy">' +
          '<strong>' + line.name + '</strong>' +
          '<small>' + (line.sku || '') + ' · ' + money(line.price) + '</small>' +
          '<input type="hidden" name="item_id[]" value="' + id + '">' +
          '<input type="hidden" name="qty[]" value="' + line.qty + '" data-qty-for="' + id + '">' +
        '</div>' +
        '<div class="pos-qty-stepper">' +
          '<button type="button" class="pos-qty-btn" data-dec="' + id + '" aria-label="Decrease">−</button>' +
          '<span>' + line.qty + '</span>' +
          '<button type="button" class="pos-qty-btn" data-inc="' + id + '" aria-label="Increase">+</button>' +
        '</div>' +
        '<div class="pos-cart-line-amt">' + money(lineTotal) + '</div>' +
        '<button type="button" class="pos-cart-remove" data-rm="' + id + '" aria-label="Remove">×</button>';
      body.appendChild(row);
    });
    if (totalEl) totalEl.textContent = money(total);
    if (subEl) subEl.textContent = money(total);
    if (payTotalEl) payTotalEl.textContent = money(total);
    if (countEl) countEl.textContent = String(lines.length);
    if (payBtn) payBtn.disabled = total <= 0;
    body.querySelectorAll('[data-inc]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var id = btn.getAttribute('data-inc');
        cart[id].qty = Math.round((cart[id].qty + 1) * 1000) / 1000;
        render();
      });
    });
    body.querySelectorAll('[data-dec]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var id = btn.getAttribute('data-dec');
        cart[id].qty = Math.max(1, Math.round((cart[id].qty - 1) * 1000) / 1000);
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
    else cart[item.id] = { name: item.name, sku: item.sku, price: item.price, qty: qty };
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
      var item = byId(pick.value);
      if (item) addItem(item, 1);
      pick.value = '';
    });
  }
  document.querySelectorAll('[data-add-id]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      addItem(byId(btn.getAttribute('data-add-id')), 1);
      var scan = document.getElementById('pos_scan');
      if (scan) scan.focus();
    });
  });
  var clearBtn = document.getElementById('pos-clear-cart');
  if (clearBtn) clearBtn.addEventListener('click', function () { cart = {}; render(); });
  function setTenderExtras() {
    var checked = document.querySelector('input[name="tender"]:checked');
    var tender = checked ? checked.value : 'cash';
    var bankBox = document.getElementById('bank-fields');
    var chequeBox = document.getElementById('cheque-fields');
    var showBank = tender === 'shop_bank';
    var showCheque = tender === 'cheque';
    function toggleBox(box, show) {
      if (!box) return;
      box.hidden = !show;
      box.classList.toggle('d-none', !show);
      box.querySelectorAll('input, select, textarea').forEach(function (el) {
        el.disabled = !show;
      });
    }
    toggleBox(bankBox, showBank);
    toggleBox(chequeBox, showCheque);
  }
  document.querySelectorAll('input[name="tender"]').forEach(function (r) {
    r.addEventListener('change', setTenderExtras);
  });
  setTenderExtras();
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
  render();
})();
</script>
</body>
</html>
