/**
 * Shared finance form helpers: money-only inputs, client validation, error UI.
 */
(function (window, document) {
  'use strict';

  function trim(v) {
    return String(v == null ? '' : v).trim();
  }

  function isValidMoney(raw, allowEmpty) {
    var v = trim(raw);
    if (v === '') return !!allowEmpty;
    return /^\d+(\.\d{1,2})?$/.test(v);
  }

  function sanitizeMoneyInput(el) {
    var start = el.selectionStart;
    var before = el.value;
    var cleaned = before.replace(/[^\d.]/g, '');
    var parts = cleaned.split('.');
    if (parts.length > 2) {
      cleaned = parts[0] + '.' + parts.slice(1).join('');
      parts = cleaned.split('.');
    }
    if (parts.length === 2) {
      cleaned = parts[0] + '.' + parts[1].slice(0, 2);
    }
    if (cleaned !== before) {
      el.value = cleaned;
      if (typeof start === 'number' && typeof el.setSelectionRange === 'function') {
        var pos = Math.min(start, cleaned.length);
        try { el.setSelectionRange(pos, pos); } catch (e) {}
      }
    }
  }

  function clearInvalid(el) {
    if (!el) return;
    el.classList.remove('is-invalid');
    el.removeAttribute('aria-invalid');
    var tip = el.parentElement && el.parentElement.querySelector('[data-finance-feedback="' + (el.id || el.name) + '"]');
    if (tip) tip.hidden = true;
    if (el.tomselect && el.tomselect.wrapper) {
      el.tomselect.wrapper.classList.remove('is-invalid');
    }
  }

  function markInvalid(el, message) {
    if (!el) return;
    el.classList.add('is-invalid');
    el.setAttribute('aria-invalid', 'true');
    var key = el.id || el.name || '';
    var host = el.parentElement;
    if (!host) return;
    var tip = host.querySelector('[data-finance-feedback="' + key + '"]');
    if (!tip) {
      tip = document.createElement('div');
      tip.className = 'invalid-feedback';
      tip.setAttribute('data-finance-feedback', key);
      host.appendChild(tip);
    }
    tip.textContent = message || 'Invalid value.';
    tip.hidden = false;
    if (el.tomselect && el.tomselect.wrapper) {
      el.tomselect.wrapper.classList.add('is-invalid');
    }
  }

  function resolveAlert(form) {
    var id = form.getAttribute('data-finance-alert');
    if (id) {
      var el = document.getElementById(id);
      if (el) return el;
    }
    var scoped = form.querySelector('[data-finance-alert-box]');
    if (scoped) return scoped;
    return document.getElementById('finance-form-alert') || document.querySelector('.finance-form-alert');
  }

  function showError(form, msg, field) {
    var alertEl = resolveAlert(form);
    if (alertEl) {
      alertEl.hidden = false;
      alertEl.textContent = msg;
      alertEl.setAttribute('role', 'alert');
      try {
        alertEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      } catch (e) {}
    } else if (msg) {
      window.alert(msg);
    }
    if (field) {
      markInvalid(field, msg);
      try { field.focus(); } catch (e) {}
      if (field.tomselect) {
        try { field.tomselect.focus(); } catch (e2) {}
      }
    }
  }

  function clearFormErrors(form) {
    form.querySelectorAll('.is-invalid').forEach(clearInvalid);
    var alertEl = resolveAlert(form);
    if (alertEl && !alertEl.getAttribute('data-server-error')) {
      alertEl.hidden = true;
      alertEl.textContent = '';
    }
  }

  function bindMoneyField(el) {
    if (!el || el.getAttribute('data-finance-money-bound')) return;
    el.setAttribute('data-finance-money-bound', '1');
    el.classList.add('finance-money-input');
    if (!el.getAttribute('inputmode')) el.setAttribute('inputmode', 'decimal');
    if (!el.getAttribute('autocomplete')) el.setAttribute('autocomplete', 'off');

    el.addEventListener('beforeinput', function (e) {
      if (!e.data) return;
      if (!/[\d.]/.test(e.data)) e.preventDefault();
    });
    el.addEventListener('input', function () {
      sanitizeMoneyInput(el);
      clearInvalid(el);
    });
    el.addEventListener('paste', function () {
      window.setTimeout(function () { sanitizeMoneyInput(el); }, 0);
    });
    el.addEventListener('blur', function () {
      var allowEmpty = el.getAttribute('data-money-allow-empty') === '1';
      var v = trim(el.value);
      if (v === '') {
        if (!allowEmpty) el.value = '0.00';
        return;
      }
      if (isValidMoney(v, false)) {
        el.value = Number(v).toFixed(2);
      }
    });
  }

  function labelFor(el) {
    if (el.id) {
      var lab = document.querySelector('label[for="' + el.id + '"]');
      if (lab) return trim(lab.textContent.replace(/\*/g, ''));
    }
    return el.getAttribute('data-finance-label') || el.name || 'This field';
  }

  function validateField(el) {
    if (!el || el.disabled || el.type === 'hidden') return null;
    if (el.closest('[hidden]')) return null;

    var name = labelFor(el);

    if (el.type === 'file') {
      if (el.required && !(el.files && el.files.length)) {
        return { el: el, msg: name + ' is required.' };
      }
      return null;
    }

    if (el.hasAttribute('data-finance-money') || el.classList.contains('finance-money-input')) {
      var allowEmpty = el.getAttribute('data-money-allow-empty') === '1';
      var requirePositive = el.getAttribute('data-money-positive') === '1';
      if (!isValidMoney(el.value, allowEmpty)) {
        return { el: el, msg: name + ' must be a valid LKR amount (numbers only, max 2 decimals).' };
      }
      var num = trim(el.value) === '' ? 0 : Number(el.value);
      if (requirePositive && !(num > 0)) {
        return { el: el, msg: 'Enter a positive amount for ' + name + '.' };
      }
      return null;
    }

    if (el.hasAttribute('data-finance-int') || (el.type === 'number' && el.hasAttribute('data-finance-validate'))) {
      var raw = trim(el.value);
      if (el.required && raw === '') {
        return { el: el, msg: name + ' is required.' };
      }
      if (raw === '') return null;
      if (!/^-?\d+$/.test(raw)) {
        return { el: el, msg: name + ' must be a whole number.' };
      }
      var n = parseInt(raw, 10);
      var min = el.min !== '' ? Number(el.min) : null;
      var max = el.max !== '' ? Number(el.max) : null;
      if (min !== null && !isNaN(min) && n < min) {
        return { el: el, msg: name + ' must be at least ' + min + '.' };
      }
      if (max !== null && !isNaN(max) && n > max) {
        return { el: el, msg: name + ' must be at most ' + max + '.' };
      }
      return null;
    }

    if (el.type === 'email' && trim(el.value) !== '') {
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trim(el.value))) {
        return { el: el, msg: 'Enter a valid email address or leave it blank.' };
      }
    }

    if (el.type === 'date' && el.required && trim(el.value) === '') {
      return { el: el, msg: name + ' is required.' };
    }

    if (el.required && el.type !== 'checkbox' && el.type !== 'radio') {
      var val = trim(el.value);
      if (el.tagName === 'SELECT' && el.tomselect) {
        val = trim(el.tomselect.getValue() || '');
      }
      if (val === '' || (el.getAttribute('data-required-nonzero') === '1' && (val === '0'))) {
        return { el: el, msg: name + ' is required.' };
      }
    }

    return null;
  }

  function validateForm(form) {
    clearFormErrors(form);
    var fields = form.querySelectorAll('input, select, textarea');
    for (var i = 0; i < fields.length; i++) {
      var issue = validateField(fields[i]);
      if (issue) {
        showError(form, issue.msg, issue.el);
        return false;
      }
    }
    return true;
  }

  function bindForm(form) {
    if (!form || form.getAttribute('data-finance-form-bound')) return;
    form.setAttribute('data-finance-form-bound', '1');
    if (!form.hasAttribute('novalidate')) form.setAttribute('novalidate', 'novalidate');

    form.querySelectorAll('[data-finance-money], .finance-money-input').forEach(bindMoneyField);

    form.querySelectorAll('input, select, textarea').forEach(function (el) {
      el.addEventListener('input', function () { clearInvalid(el); });
      el.addEventListener('change', function () { clearInvalid(el); });
    });

    form.addEventListener('submit', function (e) {
      if (form.getAttribute('data-finance-skip-validate') === '1') return;
      var submitter = e.submitter;
      if (submitter && submitter.hasAttribute('formnovalidate')) return;
      if (!validateForm(form)) {
        e.preventDefault();
        e.stopPropagation();
        return;
      }
      // Prevent double-submit (CSRF token rotates after first successful POST).
      if (form.getAttribute('data-finance-submitting') === '1') {
        e.preventDefault();
        e.stopPropagation();
        return;
      }
      form.setAttribute('data-finance-submitting', '1');
      var buttons = form.querySelectorAll('button[type="submit"], input[type="submit"]');
      buttons.forEach(function (btn) {
        btn.disabled = true;
        btn.setAttribute('aria-busy', 'true');
        if (btn.tagName === 'BUTTON' && !btn.getAttribute('data-finance-busy-label')) {
          btn.setAttribute('data-finance-busy-label', btn.textContent || '');
          if ((btn.textContent || '').trim() !== '') {
            btn.textContent = 'Saving…';
          }
        }
      });
    });
  }

  function init() {
    document.querySelectorAll('form[data-finance-form]').forEach(bindForm);
    document.querySelectorAll('[data-finance-money]').forEach(function (el) {
      if (el.closest('form[data-finance-form]')) return;
      bindMoneyField(el);
    });
    var serverAlert = document.querySelector('.finance-form-alert:not([hidden])');
    if (serverAlert) {
      try { serverAlert.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); } catch (e) {}
    }
  }

  window.KSFinanceForms = {
    init: init,
    bindForm: bindForm,
    bindMoneyField: bindMoneyField,
    validateForm: validateForm,
    showError: showError,
    clearFormErrors: clearFormErrors,
    markInvalid: markInvalid,
    clearInvalid: clearInvalid,
    isValidMoney: isValidMoney,
    sanitizeMoneyInput: sanitizeMoneyInput
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})(window, document);
