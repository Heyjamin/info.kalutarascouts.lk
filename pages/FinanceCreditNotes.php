<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_view($conn);

$flash = flash_pull();
$error = '';
$balances = finance_balances($conn);
$canCollect = finance_can_collect($conn);
$canVoid = finance_can_authorize($conn) || (function_exists('role_is_admin') && role_is_admin(app_role()));

$posted = static function (string $key, string $fallback = '') {
    return $_SERVER['REQUEST_METHOD'] === 'POST' ? request_string($key, 255) : $fallback;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    $action = request_enum('do', ['issue', 'void'], '');
    if (!form_guard('finance-credit-note', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } elseif ($action === 'issue' && $canCollect) {
        $date = request_string('credit_date', 12) ?: date('Y-m-d');
        $purpose = request_string('purpose', 255);
        $notes = request_string('notes', 255);
        $amount = finance_parse_money_input(request_string('amount', 20), false);
        $isStaff = request_string('is_staff', 5) === '1';
        $leaderId = request_int('leader_id', 0);
        $creditorRaw = [
            'name' => request_string('creditor_name', 200),
            'address' => request_string('creditor_address', 255),
            'phone' => request_string('creditor_phone', 40),
            'email' => request_string('creditor_email', 120),
            'nic' => request_string('creditor_nic', 20),
            'bank_details' => request_string('creditor_bank_details', 255),
        ];
        if (!valid_date($date)) {
            $error = 'Enter a valid credit note date.';
        } elseif ($amount === null || $amount <= 0) {
            $error = 'Enter a valid positive LKR amount (numbers only, max 2 decimals).';
        } elseif ($isStaff) {
            if ($leaderId <= 0) {
                $error = 'Search and select a staff / leader.';
            } else {
                global $conn_wdb;
                $leader = ($conn_wdb instanceof mysqli) ? finance_resolve_leader_by_id($conn_wdb, $leaderId) : null;
                if (!$leader || (isset($leader['is_active']) && (int) $leader['is_active'] === 0)) {
                    $error = 'Selected staff / leader was not found or is inactive.';
                } else {
                    $fromLeader = finance_creditor_from_leader($leader);
                    // Prefer values on the form; fill blanks from the leaders database.
                    foreach (['name', 'address', 'phone', 'email', 'nic'] as $field) {
                        if (trim((string) ($creditorRaw[$field] ?? '')) === '' && $fromLeader[$field] !== '') {
                            $creditorRaw[$field] = $fromLeader[$field];
                        }
                    }
                    if ($fromLeader['name'] !== '') {
                        $creditorRaw['name'] = $fromLeader['name'];
                    }
                    if ($creditorRaw['name'] === '') {
                        $error = 'Selected leader has no name on record.';
                    } else {
                        $result = finance_issue_credit_note($conn, $amount, $date, $purpose, $creditorRaw, $notes);
                        if (!empty($result['ok'])) {
                            flash_set('success', 'Credit note ' . ($result['credit_no'] ?? '') . ' issued. Cash on hand increased.');
                            header('Location: CreditNoteView.php?id=' . (int) ($result['id'] ?? 0));
                            exit();
                        }
                        $error = $result['error'] ?? 'Could not issue credit note.';
                    }
                }
            }
        } else {
            $result = finance_issue_credit_note($conn, $amount, $date, $purpose, $creditorRaw, $notes);
            if (!empty($result['ok'])) {
                flash_set('success', 'Credit note ' . ($result['credit_no'] ?? '') . ' issued. Cash on hand increased.');
                header('Location: CreditNoteView.php?id=' . (int) ($result['id'] ?? 0));
                exit();
            }
            $error = $result['error'] ?? 'Could not issue credit note.';
        }
    } elseif ($action === 'void' && $canVoid) {
        $id = request_int('id', 0);
        $reason = request_string('void_reason', 200);
        $result = finance_void_credit_note($conn, $id, $reason);
        if (!empty($result['ok'])) {
            flash_set('success', 'Credit note #' . $id . ' voided.');
            header('Location: FinanceCreditNotes.php');
            exit();
        }
        $error = $result['error'] ?? 'Could not void credit note.';
    } else {
        $error = 'Not allowed for this action.';
    }
}

$notes = finance_credit_notes_list($conn, 120, false);
$openNotes = array_values(array_filter($notes, static function (array $n): bool {
    return in_array((string) ($n['status'] ?? ''), ['open', 'partially_settled'], true)
        && (float) ($n['amount_outstanding'] ?? 0) > 0.009;
}));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff credit notes</title>
    <?php portal_styles('../'); ?>
    <?php portal_datatable_styles(); ?>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2><?php echo ks_icon('hand-coins', 'ks-icon', 20); ?> Staff credit notes</h2>
            <p class="lede">When cash on hand is short, record personal cash advanced by an officer into the till. That raises cash and creates a Due to creditors balance. Settle later by payment voucher (cash on hand by default, or bank if selected).</p>
        </div>
        <a class="btn btn-secondary" href="Finance.php"><?php echo ks_icon('wallet', 'ks-icon', 16); ?> Finance</a>
    </div>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <div class="row g-3 mb-3 finance-balance-row">
        <div class="col-md-4">
            <div class="ks-sheet finance-balance-card">
                <div class="hint">Cash on hand</div>
                <strong class="finance-amount"><?php echo h(finance_lkr($balances['cash_on_hand'])); ?></strong>
            </div>
        </div>
        <div class="col-md-4">
            <div class="ks-sheet finance-balance-card">
                <div class="hint">Due to creditors</div>
                <strong class="finance-amount"><?php echo h(finance_lkr($balances['due_to_creditors'] ?? 0)); ?></strong>
            </div>
        </div>
        <div class="col-md-4">
            <div class="ks-sheet finance-balance-card">
                <div class="hint">Open credit notes</div>
                <strong class="finance-amount"><?php echo (int) count($openNotes); ?></strong>
            </div>
        </div>
    </div>

    <?php if ($canCollect): ?>
    <form method="post" class="ks-sheet mb-3" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="issue">
        <h3 style="margin-top:0;font-size:1.05rem;">Issue credit note</h3>
        <p class="hint">Use when a district official advances personal cash for a project/event into cash on hand.</p>
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label" for="credit_date">Date</label>
                <input type="date" class="form-control" id="credit_date" name="credit_date" value="<?php echo h($posted('credit_date', date('Y-m-d'))); ?>" required>
            </div>
            <div class="col-md-3 finance-money-field">
                <label class="form-label" for="cn_amount">Amount <span class="finance-money-currency">LKR</span></label>
                <input class="form-control finance-money-input" id="cn_amount" name="amount" data-finance-money data-money-positive="1" required value="<?php echo h($posted('amount')); ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="cn_purpose">Project / event purpose</label>
                <input class="form-control" id="cn_purpose" name="purpose" required maxlength="255" value="<?php echo h($posted('purpose')); ?>" placeholder="e.g. District camp catering advance">
            </div>
            <div class="col-md-12">
                <label class="form-label" for="cn_notes">Notes (optional)</label>
                <input class="form-control" id="cn_notes" name="notes" maxlength="255" value="<?php echo h($posted('notes')); ?>">
            </div>
        </div>

        <h3 class="mt-4" style="font-size:1.05rem;">Credit payer</h3>
        <p class="hint">Person advancing personal cash into the till (not a payment payee).</p>
        <?php $isStaffPosted = $posted('is_staff') === '1'; ?>
        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="is_staff" id="is_staff" value="1" <?php echo $isStaffPosted ? 'checked' : ''; ?>>
            <label class="form-check-label" for="is_staff">Is Staff?</label>
        </div>
        <div class="row g-3">
            <div class="col-md-12" id="staff_search_wrap" <?php echo $isStaffPosted ? '' : 'hidden'; ?>>
                <label class="form-label" for="staff_pick">Search staff / leader *</label>
                <select id="staff_pick" data-no-search="1" placeholder="Click to browse or type a name, registration, or NIC…"></select>
                <input type="hidden" name="leader_id" id="leader_id" value="<?php echo h($posted('leader_id')); ?>">
                <p class="hint mb-0 mt-1">Click the box to see staff, then type to filter. NIC, contact, address and email fill from the leaders database — complete any blanks if needed.</p>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="creditor_name">Name *</label>
                <input class="form-control" id="creditor_name" name="creditor_name" required maxlength="200" value="<?php echo h($posted('creditor_name')); ?>" <?php echo $isStaffPosted ? 'readonly' : ''; ?>>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="creditor_nic">NIC *</label>
                <input class="form-control ks-upper" id="creditor_nic" name="creditor_nic" required maxlength="20" value="<?php echo h($posted('creditor_nic')); ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="creditor_phone">Contact *</label>
                <input class="form-control" id="creditor_phone" name="creditor_phone" required maxlength="40" value="<?php echo h($posted('creditor_phone')); ?>">
            </div>
            <div class="col-md-12">
                <label class="form-label" for="creditor_address">Address *</label>
                <input class="form-control" id="creditor_address" name="creditor_address" required maxlength="255" value="<?php echo h($posted('creditor_address')); ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="creditor_email">Email (optional)</label>
                <input class="form-control" type="email" id="creditor_email" name="creditor_email" maxlength="120" value="<?php echo h($posted('creditor_email')); ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="creditor_bank_details">Bank details (optional)</label>
                <input class="form-control" id="creditor_bank_details" name="creditor_bank_details" maxlength="255" value="<?php echo h($posted('creditor_bank_details')); ?>">
            </div>
        </div>
        <button class="btn btn-primary mt-3" type="submit">Issue credit note</button>
    </form>
    <?php endif; ?>

    <div class="ks-sheet">
        <h3 style="margin-top:0;font-size:1.05rem;">Credit notes</h3>
        <div class="table-responsive">
            <table class="table table-striped mb-0" data-ks-table data-ks-search="1"
                   data-export-title="Staff credit notes" data-page-length="25" data-order-col="0" data-order-dir="desc">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Date</th>
                        <th>Credit payer</th>
                        <th>Purpose</th>
                        <th class="finance-amount">Amount</th>
                        <th class="finance-amount">Outstanding</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$notes): ?>
                    <tr><td colspan="8" class="finance-empty">No credit notes yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($notes as $n): ?>
                    <tr>
                        <td><a href="CreditNoteView.php?id=<?php echo (int) $n['id']; ?>"><?php echo h($n['credit_no']); ?></a></td>
                        <td data-order="<?php echo h($n['credit_date']); ?>"><?php echo h($n['credit_date']); ?></td>
                        <td><?php echo h($n['creditor_name']); ?></td>
                        <td><?php echo h($n['purpose']); ?></td>
                        <td class="finance-amount" data-order="<?php echo h((string) $n['amount']); ?>"><?php echo h(finance_lkr($n['amount'])); ?></td>
                        <td class="finance-amount" data-order="<?php echo h((string) $n['amount_outstanding']); ?>"><?php echo h(finance_lkr($n['amount_outstanding'])); ?></td>
                        <td><?php echo h(strtoupper((string) $n['status'])); ?></td>
                        <td class="text-nowrap">
                            <?php if (in_array((string) $n['status'], ['open', 'partially_settled'], true) && (float) $n['amount_outstanding'] > 0.009): ?>
                                <a class="btn btn-sm btn-primary" href="FinanceWithdrawals.php?settle_credit=<?php echo (int) $n['id']; ?>">Settle</a>
                            <?php endif; ?>
                            <a class="btn btn-sm btn-secondary" href="CreditNotePrint.php?id=<?php echo (int) $n['id']; ?>" target="_blank">Print</a>
                            <?php if ($canVoid && (string) $n['status'] === 'open' && abs((float) $n['amount_outstanding'] - (float) $n['amount']) < 0.01): ?>
                                <form method="post" class="d-inline" onsubmit="return confirm('Void this credit note and reverse cash/liability?');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="do" value="void">
                                    <input type="hidden" name="id" value="<?php echo (int) $n['id']; ?>">
                                    <input type="hidden" name="void_reason" value="Voided by finance officer">
                                    <button class="btn btn-sm btn-secondary" type="submit">Void</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_finance_scripts('../'); ?>
<?php portal_datatable_scripts(); ?>
<?php if ($canCollect): ?>
<script>
(function () {
  var isStaff = document.getElementById('is_staff');
  var searchWrap = document.getElementById('staff_search_wrap');
  var staffPick = document.getElementById('staff_pick');
  var leaderId = document.getElementById('leader_id');
  var nameEl = document.getElementById('creditor_name');
  var nicEl = document.getElementById('creditor_nic');
  var phoneEl = document.getElementById('creditor_phone');
  var addressEl = document.getElementById('creditor_address');
  var emailEl = document.getElementById('creditor_email');
  var bankEl = document.getElementById('creditor_bank_details');
  var staffTs = null;

  function applyLeader(item) {
    if (!item) {
      if (leaderId) leaderId.value = '';
      return;
    }
    if (leaderId) leaderId.value = item.id || '';
    if (nameEl) {
      nameEl.value = item.name || '';
      nameEl.setAttribute('readonly', 'readonly');
    }
    if (nicEl && item.nic) nicEl.value = String(item.nic).toUpperCase();
    if (phoneEl && item.phone) phoneEl.value = item.phone;
    if (addressEl && item.address) addressEl.value = item.address;
    if (emailEl && item.email) emailEl.value = item.email;
  }

  function clearPayeeFields() {
    if (leaderId) leaderId.value = '';
    [nameEl, nicEl, phoneEl, addressEl, emailEl, bankEl].forEach(function (el) {
      if (!el) return;
      el.value = '';
      el.removeAttribute('readonly');
    });
  }

  function loadLeaders(query, callback) {
    fetch('FinancePayerSearch.php?type=leader&q=' + encodeURIComponent(query || ''), {
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' }
    })
      .then(function (r) { return r.json(); })
      .then(function (data) { callback((data && data.results) || []); })
      .catch(function () { callback(); });
  }

  function initStaffSearch() {
    if (!staffPick || typeof TomSelect === 'undefined') return;
    if (staffTs) return;
    // Replace any accidental global select enhancement with remote staff search.
    if (staffPick.tomselect) {
      try { staffPick.tomselect.destroy(); } catch (e) {}
    }
    staffTs = new TomSelect(staffPick, {
      valueField: 'id',
      labelField: 'label',
      searchField: ['label', 'name', 'reg', 'nic', 'group'],
      create: false,
      maxOptions: 50,
      loadThrottle: 200,
      preload: 'focus',
      openOnFocus: true,
      dropdownParent: 'body',
      placeholder: staffPick.getAttribute('placeholder') || 'Search…',
      plugins: ['dropdown_input'],
      shouldLoad: function () { return true; },
      load: function (query, callback) {
        loadLeaders(query || '', callback);
      },
      render: {
        option: function (item, escape) {
          var meta = [item.reg, item.nic ? ('NIC ' + item.nic) : '', item.group].filter(Boolean).join(' · ');
          return '<div><strong>' + escape(item.name || item.label) + '</strong>' +
            (meta ? '<div class="text-muted" style="font-size:.8rem">' + escape(meta) + '</div>' : '') +
            '</div>';
        },
        item: function (item, escape) {
          return '<div>' + escape(item.label || item.name || '') + '</div>';
        },
        no_results: function () { return '<div class="no-results">No matches</div>'; },
        loading: function () { return '<div class="no-results">Searching…</div>'; }
      },
      onChange: function (value) {
        applyLeader(value ? (this.options[value] || null) : null);
      },
      onInitialize: function () {
        this.wrapper.classList.add('ks-tomselect');
        this.wrapper.classList.add('ks-staff-pick');
      },
      onDropdownOpen: function () {
        var self = this;
        var control = self.control || self.wrapper;
        if (self.dropdown && control) {
          var w = Math.max(control.offsetWidth || 0, 280);
          self.dropdown.style.width = w + 'px';
          self.dropdown.style.minWidth = w + 'px';
          self.dropdown.style.zIndex = '5000';
        }
        if (Object.keys(self.options).length === 0) {
          self.load('');
        }
      },
      onFocus: function () {
        if (!this.isOpen) this.open();
      }
    });
  }

  function syncStaffMode(fromToggle) {
    var on = !!(isStaff && isStaff.checked);
    if (searchWrap) searchWrap.hidden = !on;
    if (!on) {
      if (fromToggle) {
        if (staffTs) {
          staffTs.clear(true);
          staffTs.clearOptions();
        }
        clearPayeeFields();
      } else if (nameEl) {
        nameEl.removeAttribute('readonly');
      }
      return;
    }
    if (nameEl) nameEl.setAttribute('readonly', 'readonly');
    initStaffSearch();
    if (staffTs) {
      // Recalculate width after un-hiding, then preload the staff list.
      window.setTimeout(function () {
        try { staffTs.positionDropdown(); } catch (e) {}
        staffTs.focus();
        staffTs.open();
        staffTs.load('');
      }, 30);
    }
  }

  if (isStaff) {
    isStaff.addEventListener('change', function () { syncStaffMode(true); });
  }
  if (isStaff && isStaff.checked) {
    initStaffSearch();
  }
  syncStaffMode(false);
})();
</script>
<?php endif; ?>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
