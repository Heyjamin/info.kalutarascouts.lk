<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_finance_collect($conn);

$flash = flash_pull();
$error = '';
$year = census_current_year($conn);
$scoutFee = census_fee_for_year($conn, $year, 'scout');
$leaderFee = census_fee_for_year($conn, $year, 'leader');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guardError = null;
    if (!form_guard('invoice-create', $guardError)) {
        $error = $guardError ?? 'Security check failed.';
    } else {
        $payerType = request_enum('payer_type', ['scout', 'leader', 'donor'], 'scout');
        $purposeMode = request_enum('purpose_mode', ['census', 'non_census'], 'census');
        if ($payerType === 'donor') {
            $purposeMode = 'non_census';
        }
        $date = request_string('invoice_date', 12) ?: date('Y-m-d');
        $notes = request_string('notes', 200);
        $amountRaw = request_string('amount', 20);
        $amountParsed = finance_parse_money_input($amountRaw, true, 0.0);
        $amount = $amountParsed === null ? -1.0 : $amountParsed;
        $purposeText = request_string('purpose_text', 200);
        if (!valid_date($date)) {
            $error = 'Enter a valid invoice date.';
        } elseif ($amountParsed === null) {
            $error = 'Amount must be a valid LKR value (numbers only, max 2 decimals), or leave blank for the census fee.';
        }
        $nonCensusKind = request_enum('non_census_kind', ['donation', 'other'], 'other');
        $lines = [];
        $header = [
            'invoice_date' => $date,
            'notes' => $notes,
            'payer_type' => $payerType,
            'payer_ref' => null,
            'payer_name' => '',
            'payer_reg_no' => '',
            'payer_group' => '',
            'payer_section' => '',
            'payer_address' => '',
            'payer_phone' => '',
            'payer_email' => '',
        ];

        if ($error !== '') {
            // Keep prior validation error (date/amount).
        } elseif ($payerType === 'scout') {
            $scId = request_int('scout_id', 0);
            $scout = finance_resolve_scout_by_id($conn, $scId);
            if (!$scout) {
                $error = 'Select a scout from the search list.';
            } elseif (!access_reg_in_scope($conn, (string) $scout['sc_RegNo'])) {
                $error = 'That scout is outside your access scope.';
            } else {
                $header['payer_ref'] = (int) $scout['sc_Id'];
                $header['payer_name'] = trim(($scout['sc_firstName'] ?? '') . ' ' . ($scout['sc_lastName'] ?? ''));
                $header['payer_reg_no'] = (string) $scout['sc_RegNo'];
                $header['payer_group'] = (string) ($scout['sc_Group'] ?? '');
                $header['payer_section'] = (string) ($scout['sc_Section'] ?? '');
                if ($purposeMode === 'census') {
                    if ($scoutFee === null) {
                        $error = 'Set a scout census fee first.';
                    } else {
                        $fee = $amount > 0 ? $amount : (float) $scoutFee;
                        $lines[] = [
                            'line_type' => 'census_scout',
                            'description' => 'Scout census ' . $year,
                            'unit_amount' => $fee,
                            'qty' => 1,
                            'census_year' => $year,
                            'sc_Id' => (int) $scout['sc_Id'],
                            'scout_reg' => (string) $scout['sc_RegNo'],
                        ];
                    }
                } else {
                    if ($purposeText === '' || $amount <= 0) {
                        $error = 'Enter purpose and amount for this scout payment.';
                    } else {
                        $lines[] = [
                            'line_type' => $nonCensusKind,
                            'description' => $purposeText,
                            'unit_amount' => $amount,
                            'qty' => 1,
                            'sc_Id' => (int) $scout['sc_Id'],
                            'scout_reg' => (string) $scout['sc_RegNo'],
                        ];
                    }
                }
            }
        } elseif ($payerType === 'leader') {
            $leaderId = request_int('leader_id', 0);
            $leader = ($conn_wdb instanceof mysqli) ? finance_resolve_leader_by_id($conn_wdb, $leaderId) : null;
            if (!$leader) {
                $error = 'Select a scout leader from the warrant registry search.';
            } else {
                $header['payer_ref'] = (int) $leader['id'];
                $header['payer_name'] = (string) ($leader['full_name'] ?? '');
                $header['payer_reg_no'] = (string) ($leader['registration_number'] ?? '');
                $header['payer_group'] = (string) ($leader['group_name'] ?? '');
                if ($purposeMode === 'census') {
                    if ($leaderFee === null) {
                        $error = 'Set a leader census fee first.';
                    } else {
                        $fee = $amount > 0 ? $amount : (float) $leaderFee;
                        $lines[] = [
                            'line_type' => 'census_leader',
                            'description' => 'Leader census ' . $year,
                            'unit_amount' => $fee,
                            'qty' => 1,
                            'census_year' => $year,
                            'wdb_leader_id' => (int) $leader['id'],
                            'leader_reg' => (string) $leader['registration_number'],
                            'leader_name' => (string) ($leader['full_name'] ?? ''),
                            'group_id' => (int) ($leader['scout_group_id'] ?? 0) ?: null,
                        ];
                    }
                } else {
                    if ($purposeText === '' || $amount <= 0) {
                        $error = 'Enter purpose and amount for this leader payment.';
                    } else {
                        $lines[] = [
                            'line_type' => $nonCensusKind,
                            'description' => $purposeText,
                            'unit_amount' => $amount,
                            'qty' => 1,
                            'wdb_leader_id' => (int) $leader['id'],
                            'leader_reg' => (string) $leader['registration_number'],
                            'leader_name' => (string) ($leader['full_name'] ?? ''),
                            'group_id' => (int) ($leader['scout_group_id'] ?? 0) ?: null,
                        ];
                    }
                }
            }
        } else {
            $name = request_string('donor_name', 150);
            $address = request_string('donor_address', 255);
            $phone = request_string('donor_phone', 40);
            $email = request_string('donor_email', 120);
            if ($name === '' || $address === '') {
                $error = 'Enter well-wisher name and address.';
            } elseif ($purposeText === '' || $amount <= 0) {
                $error = 'Enter purpose and amount for this donation.';
            } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Enter a valid email address or leave it blank.';
            } else {
                $header['payer_type'] = 'donor';
                $header['payer_name'] = $name;
                $header['payer_address'] = $address;
                $header['payer_phone'] = $phone;
                $header['payer_email'] = $email;
                $lines[] = [
                    'line_type' => 'donation',
                    'description' => $purposeText,
                    'unit_amount' => $amount,
                    'qty' => 1,
                ];
            }
        }

        if ($error === '' && $lines) {
            $result = finance_create_invoice($conn, $header, $lines, 'manual');
            if (!empty($result['ok'])) {
                flash_set('success', 'Invoice ' . $result['invoice_no'] . ' issued. Cash on hand updated.');
                header('Location: InvoiceView.php?id=' . (int) $result['id']);
                exit();
            }
            $error = $result['error'] ?? 'Could not create invoice.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New invoice</title>
    <?php portal_styles('../'); ?>
    <style>
      .invoice-payer-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        margin-bottom: 1rem;
      }
      .invoice-payer-tabs label {
        margin: 0;
        cursor: pointer;
      }
      .invoice-payer-tabs input {
        position: absolute;
        opacity: 0;
        pointer-events: none;
      }
      .invoice-payer-tabs span {
        display: inline-block;
        padding: 0.55rem 0.9rem;
        border: 1px solid rgba(74, 34, 120, 0.18);
        border-radius: 10px;
        background: #fff;
        font-weight: 600;
        font-size: 0.9rem;
        color: #4a2278;
      }
      .invoice-payer-tabs input:checked + span {
        background: #4a2278;
        border-color: #4a2278;
        color: #fff;
      }
      .invoice-panel {
        display: none;
        margin-top: 0.35rem;
        padding-top: 0.85rem;
        border-top: 1px solid rgba(74, 34, 120, 0.1);
      }
      .invoice-panel.is-open { display: block; }
      .invoice-selected {
        margin-top: 0.55rem;
        padding: 0.65rem 0.8rem;
        border-radius: 8px;
        background: linear-gradient(180deg, #fcfaff, #f7f2fc);
        border: 1px solid rgba(74, 34, 120, 0.12);
        font-size: 0.9rem;
      }
      .invoice-selected strong { display: block; margin-bottom: 0.15rem; }
      .invoice-selected span { display: block; color: var(--muted, #5c6b63); }
    </style>
</head>
<body class="is-staff">
<?php include '../components/HeaderNav.php'; ?>
<div class="container my-4">
    <div class="ks-page-head">
        <div>
            <h2>New invoice / receipt</h2>
            <p class="lede">Record who paid, then census or a free-typed purpose. Census marks membership paid; other purposes do not.</p>
        </div>
        <a class="btn btn-secondary" href="Finance.php">Finance</a>
    </div>
    <?php render_flash($flash); ?>
    <?php render_finance_error($error); ?>

    <form method="post" class="ks-sheet" id="invoice-create-form" data-finance-form data-finance-alert="finance-form-alert" novalidate>
        <?php echo csrf_field(); ?>

        <h3 style="margin-top:0;font-size:1.05rem;">Paid by</h3>
        <div class="invoice-payer-tabs" role="radiogroup" aria-label="Paid by">
            <label><input type="radio" name="payer_type" value="scout" checked> <span>Scout</span></label>
            <label><input type="radio" name="payer_type" value="leader"> <span>Scout Leader</span></label>
            <label><input type="radio" name="payer_type" value="donor"> <span>Well Wisher (Non-Scout)</span></label>
        </div>

        <div class="invoice-panel is-open" data-panel="scout" id="panel-scout">
            <div class="row g-3">
                <div class="col-md-8">
                    <label class="form-label" for="scout_pick">Search scout</label>
                    <select id="scout_pick" data-no-search="1" placeholder="Type name or register number…"></select>
                    <input type="hidden" name="scout_id" id="scout_id" value="">
                </div>
                <div class="col-md-4">
                    <div class="invoice-selected" id="scout_selected"><strong>No scout selected</strong><span>Search and choose a scout.</span></div>
                </div>
            </div>
        </div>

        <div class="invoice-panel" data-panel="leader" id="panel-leader">
            <div class="row g-3">
                <div class="col-md-8">
                    <label class="form-label" for="leader_pick">Search scout leader (warrant registry)</label>
                    <select id="leader_pick" data-no-search="1" placeholder="Type name or warrant number…"></select>
                    <input type="hidden" name="leader_id" id="leader_id" value="">
                </div>
                <div class="col-md-4">
                    <div class="invoice-selected" id="leader_selected"><strong>No leader selected</strong><span>Search and choose a leader.</span></div>
                </div>
            </div>
        </div>

        <div class="invoice-panel" data-panel="donor" id="panel-donor">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="donor_name">Full name *</label>
                    <input class="form-control" id="donor_name" name="donor_name" maxlength="150">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="donor_phone">Contact number (optional)</label>
                    <input class="form-control" id="donor_phone" name="donor_phone" maxlength="40">
                </div>
                <div class="col-md-12">
                    <label class="form-label" for="donor_address">Address *</label>
                    <input class="form-control" id="donor_address" name="donor_address" maxlength="255">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="donor_email">Email (optional)</label>
                    <input class="form-control" id="donor_email" name="donor_email" type="email" maxlength="120">
                </div>
            </div>
        </div>

        <h3 style="margin-top:1.35rem;font-size:1.05rem;">Payment</h3>
        <div class="row g-3">
            <div class="col-md-4" id="purpose-mode-wrap">
                <label class="form-label" for="purpose_mode">Purpose type</label>
                <select class="form-select" name="purpose_mode" id="purpose_mode" data-no-search="1">
                    <option value="census">Census <?php echo (int) $year; ?></option>
                    <option value="non_census">Non-census (manual purpose)</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="invoice_date">Invoice date</label>
                <input type="date" class="form-control" id="invoice_date" name="invoice_date" value="<?php echo h(date('Y-m-d')); ?>" required>
            </div>
            <div class="col-md-4 finance-money-field">
                <label class="form-label" for="amount" id="amount-label">Amount (blank = census fee) <span class="finance-money-currency">LKR</span></label>
                <input class="form-control finance-money-input" id="amount" name="amount" data-finance-money data-money-allow-empty="1" inputmode="decimal" placeholder="0.00" value="<?php echo h($_SERVER['REQUEST_METHOD'] === 'POST' ? request_string('amount', 20) : ''); ?>">
                <p class="hint mb-0" id="fee-hint">Scout fee <?php echo h(finance_lkr($scoutFee ?? 0)); ?> · Leader fee <?php echo h(finance_lkr($leaderFee ?? 0)); ?></p>
            </div>
            <div class="col-md-8" id="purpose-text-wrap" hidden>
                <label class="form-label" for="purpose_text">Purpose *</label>
                <input class="form-control" id="purpose_text" name="purpose_text" maxlength="200" placeholder="Describe what this payment is for" value="<?php echo h($_SERVER['REQUEST_METHOD'] === 'POST' ? request_string('purpose_text', 200) : ''); ?>">
            </div>
            <div class="col-md-4" id="non-census-kind-wrap" hidden>
                <label class="form-label" for="non_census_kind">Record as</label>
                <select class="form-select" name="non_census_kind" id="non_census_kind" data-no-search="1">
                    <option value="other">Other receipt</option>
                    <option value="donation">Donation</option>
                </select>
            </div>
            <div class="col-md-12">
                <label class="form-label" for="notes">Internal notes (optional)</label>
                <input class="form-control" id="notes" name="notes" maxlength="200">
            </div>
        </div>

        <div class="form-security mt-3"><?php echo turnstile_widget('invoice-create'); ?></div>
        <button class="btn btn-primary mt-3" type="submit">Issue invoice</button>
    </form>
</div>
<?php include '../components/Footer.php'; ?>
<?php portal_scripts('../'); ?>
<?php portal_finance_scripts('../'); ?>
<script>
(function () {
  var form = document.getElementById('invoice-create-form');
  var payerRadios = document.querySelectorAll('input[name="payer_type"]');
  var purposeMode = document.getElementById('purpose_mode');
  var purposeModeWrap = document.getElementById('purpose-mode-wrap');
  var purposeTextWrap = document.getElementById('purpose-text-wrap');
  var nonCensusKindWrap = document.getElementById('non-census-kind-wrap');
  var amountLabel = document.getElementById('amount-label');
  var amountInput = document.getElementById('amount');
  var purposeText = document.getElementById('purpose_text');
  var feeHint = document.getElementById('fee-hint');
  var scoutId = document.getElementById('scout_id');
  var leaderId = document.getElementById('leader_id');
  var scoutSelected = document.getElementById('scout_selected');
  var leaderSelected = document.getElementById('leader_selected');
  var donorName = document.getElementById('donor_name');
  var donorAddress = document.getElementById('donor_address');
  var donorEmail = document.getElementById('donor_email');

  function payerType() {
    var el = document.querySelector('input[name="payer_type"]:checked');
    return el ? el.value : 'scout';
  }

  function syncPanels() {
    var type = payerType();
    document.querySelectorAll('.invoice-panel').forEach(function (p) {
      p.classList.toggle('is-open', p.getAttribute('data-panel') === type);
    });
    var isDonor = type === 'donor';
    purposeModeWrap.hidden = isDonor;
    if (isDonor) {
      purposeMode.value = 'non_census';
    }
    syncPurpose();
  }

  function syncPurpose() {
    var isDonor = payerType() === 'donor';
    var nonCensus = isDonor || purposeMode.value === 'non_census';
    purposeTextWrap.hidden = !nonCensus;
    nonCensusKindWrap.hidden = isDonor || !nonCensus;
    amountLabel.innerHTML = nonCensus
      ? 'Amount * <span class="finance-money-currency">LKR</span>'
      : 'Amount (blank = census fee) <span class="finance-money-currency">LKR</span>';
    feeHint.hidden = nonCensus;
    if (amountInput) {
      if (nonCensus) {
        amountInput.setAttribute('data-money-positive', '1');
        amountInput.removeAttribute('data-money-allow-empty');
        amountInput.required = true;
      } else {
        amountInput.removeAttribute('data-money-positive');
        amountInput.setAttribute('data-money-allow-empty', '1');
        amountInput.required = false;
      }
    }
    if (purposeText) purposeText.required = nonCensus;
  }

  function remoteSelect(el, type, onPick) {
    if (!el || typeof TomSelect === 'undefined') return null;
    return new TomSelect(el, {
      valueField: 'id',
      labelField: 'label',
      searchField: ['label', 'name', 'reg'],
      create: false,
      maxOptions: 25,
      loadThrottle: 250,
      preload: false,
      dropdownParent: 'body',
      placeholder: el.getAttribute('placeholder') || 'Search…',
      plugins: ['dropdown_input'],
      load: function (query, callback) {
        if (!query || query.length < 2) return callback();
        fetch('FinancePayerSearch.php?type=' + encodeURIComponent(type) + '&q=' + encodeURIComponent(query), {
          credentials: 'same-origin',
          headers: { 'Accept': 'application/json' }
        })
          .then(function (r) { return r.json(); })
          .then(function (data) { callback((data && data.results) || []); })
          .catch(function () { callback(); });
      },
      render: {
        option: function (item, escape) {
          return '<div><strong>' + escape(item.name || item.label) + '</strong>' +
            (item.reg ? '<div class="text-muted" style="font-size:.8rem">' + escape(item.reg) + (item.group ? ' · ' + escape(item.group) : '') + '</div>' : '') +
            '</div>';
        },
        item: function (item, escape) {
          return '<div>' + escape(item.label || item.name || '') + '</div>';
        },
        no_results: function () { return '<div class="no-results">No matches</div>'; }
      },
      onChange: function (value) {
        var item = this.options[value] || null;
        onPick(item);
      },
      onInitialize: function () {
        this.wrapper.classList.add('ks-tomselect');
      }
    });
  }

  payerRadios.forEach(function (r) { r.addEventListener('change', syncPanels); });
  purposeMode.addEventListener('change', syncPurpose);

  remoteSelect(document.getElementById('scout_pick'), 'scout', function (item) {
    if (!item) {
      scoutId.value = '';
      scoutSelected.innerHTML = '<strong>No scout selected</strong><span>Search and choose a scout.</span>';
      return;
    }
    scoutId.value = item.id || '';
    scoutSelected.innerHTML = '<strong>' + (item.name || '') + '</strong>' +
      '<span>' + [item.reg, item.group, item.section].filter(Boolean).join(' · ') + '</span>';
  });

  remoteSelect(document.getElementById('leader_pick'), 'leader', function (item) {
    if (!item) {
      leaderId.value = '';
      leaderSelected.innerHTML = '<strong>No leader selected</strong><span>Search and choose a leader.</span>';
      return;
    }
    leaderId.value = item.id || '';
    leaderSelected.innerHTML = '<strong>' + (item.name || '') + '</strong>' +
      '<span>' + [item.reg, item.group].filter(Boolean).join(' · ') + '</span>';
  });

  if (form) {
    form.addEventListener('submit', function (e) {
      if (!window.KSFinanceForms) return;
      var type = payerType();
      var F = window.KSFinanceForms;
      F.clearFormErrors(form);
      if (type === 'scout' && !(scoutId && scoutId.value)) {
        e.preventDefault();
        F.showError(form, 'Select a scout from the search list.', document.getElementById('scout_pick'));
        return;
      }
      if (type === 'leader' && !(leaderId && leaderId.value)) {
        e.preventDefault();
        F.showError(form, 'Select a scout leader from the warrant registry search.', document.getElementById('leader_pick'));
        return;
      }
      if (type === 'donor') {
        if (!donorName || !donorName.value.trim()) {
          e.preventDefault();
          F.showError(form, 'Enter well-wisher name.', donorName);
          return;
        }
        if (!donorAddress || !donorAddress.value.trim()) {
          e.preventDefault();
          F.showError(form, 'Enter well-wisher address.', donorAddress);
          return;
        }
      }
      var nonCensus = type === 'donor' || (purposeMode && purposeMode.value === 'non_census');
      if (nonCensus) {
        if (!purposeText || !purposeText.value.trim()) {
          e.preventDefault();
          F.showError(form, 'Enter the payment purpose.', purposeText);
          return;
        }
        if (!amountInput || !F.isValidMoney(amountInput.value, false) || !(Number(amountInput.value) > 0)) {
          e.preventDefault();
          F.showError(form, 'Enter a positive LKR amount for this payment.', amountInput);
          return;
        }
      } else if (amountInput && amountInput.value.trim() !== '' && !F.isValidMoney(amountInput.value, true)) {
        e.preventDefault();
        F.showError(form, 'Amount must be a valid LKR value, or leave blank for the census fee.', amountInput);
      }
    }, true);
  }

  syncPanels();
})();
</script>
</body>
</html>
<?php $conn->close(); if (isset($conn_wdb) && $conn_wdb instanceof mysqli) { $conn_wdb->close(); } ?>
