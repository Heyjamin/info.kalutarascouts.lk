/**
 * In-app confirm dialog for destructive / irreversible actions.
 * Usage:
 *   <button type="submit" data-ks-confirm="Void this cheque?">Void</button>
 *   <form data-ks-confirm="Reverse this journal?" data-ks-confirm-detail="Ledger posts will reverse.">
 *   window.ksConfirm('Archive this scout?', { detail: 'History is kept.' }).then(ok => …)
 */
(function (window, document) {
  'use strict';

  var dialog = null;
  var titleEl = null;
  var detailEl = null;
  var okBtn = null;
  var cancelBtn = null;
  var pending = null;

  function ensureDialog() {
    if (dialog) return dialog;
    dialog = document.createElement('div');
    dialog.className = 'ks-confirm';
    dialog.hidden = true;
    dialog.setAttribute('role', 'dialog');
    dialog.setAttribute('aria-modal', 'true');
    dialog.setAttribute('aria-labelledby', 'ks-confirm-title');
    dialog.innerHTML =
      '<div class="ks-confirm-backdrop" data-ks-confirm-cancel="1"></div>' +
      '<div class="ks-confirm-panel">' +
      '  <h2 class="ks-confirm-title" id="ks-confirm-title"></h2>' +
      '  <p class="ks-confirm-detail" hidden></p>' +
      '  <div class="ks-confirm-actions">' +
      '    <button type="button" class="btn btn-secondary" data-ks-confirm-cancel="1">Cancel</button>' +
      '    <button type="button" class="btn btn-primary" data-ks-confirm-ok="1">Confirm</button>' +
      '  </div>' +
      '</div>';
    document.body.appendChild(dialog);
    titleEl = dialog.querySelector('.ks-confirm-title');
    detailEl = dialog.querySelector('.ks-confirm-detail');
    okBtn = dialog.querySelector('[data-ks-confirm-ok]');
    cancelBtn = dialog.querySelector('[data-ks-confirm-cancel].btn');

    dialog.addEventListener('click', function (e) {
      var t = e.target;
      if (!t || !t.closest) return;
      if (t.closest('[data-ks-confirm-cancel]')) {
        close(false);
      } else if (t.closest('[data-ks-confirm-ok]')) {
        close(true);
      }
    });

    document.addEventListener('keydown', function (e) {
      if (!dialog || dialog.hidden) return;
      if (e.key === 'Escape') {
        e.preventDefault();
        close(false);
      }
    });

    return dialog;
  }

  function open(message, options) {
    options = options || {};
    ensureDialog();
    titleEl.textContent = message || 'Are you sure?';
    var detail = options.detail || '';
    if (detail) {
      detailEl.textContent = detail;
      detailEl.hidden = false;
    } else {
      detailEl.textContent = '';
      detailEl.hidden = true;
    }
    var danger = !!options.danger;
    okBtn.textContent = options.okLabel || 'Confirm';
    okBtn.className = 'btn ' + (danger ? 'btn-danger' : 'btn-primary');
    cancelBtn.textContent = options.cancelLabel || 'Cancel';
    dialog.hidden = false;
    document.body.classList.add('ks-confirm-open');
    try { okBtn.focus(); } catch (err) { /* ignore */ }
  }

  function close(ok) {
    if (!dialog || dialog.hidden) return;
    dialog.hidden = true;
    document.body.classList.remove('ks-confirm-open');
    var resolve = pending;
    pending = null;
    if (typeof resolve === 'function') resolve(!!ok);
  }

  function ksConfirm(message, options) {
    return new Promise(function (resolve) {
      if (pending) {
        resolve(false);
        return;
      }
      pending = resolve;
      open(message, options || {});
    });
  }

  function readOpts(el) {
    return {
      detail: el.getAttribute('data-ks-confirm-detail') || '',
      danger: el.getAttribute('data-ks-confirm-danger') === '1',
      okLabel: el.getAttribute('data-ks-confirm-ok') || '',
      cancelLabel: el.getAttribute('data-ks-confirm-cancel-label') || ''
    };
  }

  function bind() {
    document.addEventListener('click', function (e) {
      var btn = e.target && e.target.closest
        ? e.target.closest('[data-ks-confirm]')
        : null;
      if (!btn) return;
      // Form-level confirm is handled on submit.
      if (btn.tagName === 'FORM') return;
      var form = btn.closest('form');
      var msg = btn.getAttribute('data-ks-confirm');
      if (!msg) return;
      // Let form handler own it when the form also has data-ks-confirm.
      if (form && form.hasAttribute('data-ks-confirm')) return;
      e.preventDefault();
      e.stopPropagation();
      ksConfirm(msg, readOpts(btn)).then(function (ok) {
        if (!ok) return;
        if (form) {
          if (typeof form.requestSubmit === 'function') {
            // Avoid re-triggering this button's confirm: temporarily clear attr.
            var saved = btn.getAttribute('data-ks-confirm');
            btn.removeAttribute('data-ks-confirm');
            form.requestSubmit(btn);
            if (saved) btn.setAttribute('data-ks-confirm', saved);
          } else {
            form.submit();
          }
        } else if (typeof btn.onclick === 'function') {
          btn.onclick();
        } else if (btn.tagName === 'A' && btn.href) {
          window.location.href = btn.href;
        }
      });
    }, true);

    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!form || form.tagName !== 'FORM') return;
      if (form.getAttribute('data-ks-confirm-accepted') === '1') {
        form.removeAttribute('data-ks-confirm-accepted');
        return;
      }
      var msg = form.getAttribute('data-ks-confirm');
      var submitter = e.submitter;
      if (!msg && submitter && submitter.hasAttribute('data-ks-confirm')) {
        msg = submitter.getAttribute('data-ks-confirm');
      }
      if (!msg) return;
      e.preventDefault();
      e.stopPropagation();
      var opts = readOpts(form);
      if (submitter) {
        var fromBtn = readOpts(submitter);
        if (fromBtn.detail) opts.detail = fromBtn.detail;
        if (fromBtn.danger) opts.danger = true;
        if (fromBtn.okLabel) opts.okLabel = fromBtn.okLabel;
        if (fromBtn.cancelLabel) opts.cancelLabel = fromBtn.cancelLabel;
      }
      ksConfirm(msg, opts).then(function (ok) {
        if (!ok) return;
        form.setAttribute('data-ks-confirm-accepted', '1');
        if (typeof form.requestSubmit === 'function' && submitter) {
          form.requestSubmit(submitter);
        } else {
          form.submit();
        }
      });
    }, true);
  }

  window.ksConfirm = ksConfirm;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bind);
  } else {
    bind();
  }
})(window, document);
