/**
 * Enhance all form <select> elements with searchable Tom Select.
 */
(function (window, document) {
  'use strict';

  function shouldSkip(el) {
    if (!el || el.tagName !== 'SELECT') return true;
    if (el.dataset.noSearch === '1' || el.dataset.noSearch === 'true') return true;
    if (el.tomselect) return true;
    if (el.closest('.dataTables_wrapper')) return true;
    if (el.closest('.ks-export')) return true;
    if (el.classList.contains('ks-row-select') || el.classList.contains('ks-select-all')) return true;
    return false;
  }

  function initOne(el) {
    if (shouldSkip(el) || typeof TomSelect === 'undefined') return null;
    var ts = new TomSelect(el, {
      allowEmptyOption: true,
      create: false,
      maxOptions: null,
      hideSelected: false,
      closeAfterSelect: true,
      dropdownParent: 'body',
      placeholder: el.getAttribute('placeholder') || 'Search or select…',
      plugins: ['dropdown_input'],
      render: {
        no_results: function () {
          return '<div class="no-results">No matches</div>';
        }
      },
      onInitialize: function () {
        this.wrapper.classList.add('ks-tomselect');
      },
      onDropdownOpen: function () {
        openInstances.add(this);
        this.positionDropdown();
      },
      onDropdownClose: function () {
        openInstances.delete(this);
      }
    });
    return ts;
  }

  var openInstances = new Set();
  var rafId = 0;
  function repositionOpen(e) {
    if (!openInstances.size) return;
    if (e && e.target && e.target.closest && e.target.closest('.ts-dropdown')) return;
    if (rafId) return;
    rafId = window.requestAnimationFrame(function () {
      rafId = 0;
      openInstances.forEach(function (ts) {
        if (ts.isOpen) ts.positionDropdown();
      });
    });
  }
  window.addEventListener('scroll', repositionOpen, { passive: true, capture: true });
  window.addEventListener('resize', repositionOpen, { passive: true });

  function initAll(root) {
    var scope = root && root.querySelectorAll ? root : document;
    scope.querySelectorAll('select').forEach(function (el) {
      initOne(el);
    });
  }

  /**
   * Replace the options of a <select> that may already be enhanced by Tom Select.
   * Writing to the native <option> list alone leaves the visible Tom Select list stale, so
   * enhanced selects are updated through the Tom Select API.
   *
   * @param {HTMLSelectElement} sel
   * @param {Array<{value:string,label:string}>} items first item is normally the blank prompt (value '')
   * @param {string} current value to keep selected when it is still offered
   */
  function setOptions(sel, items, current) {
    if (!sel) return;
    var keep = '';
    items.forEach(function (it) {
      if (it.value !== '' && String(it.value) === String(current)) keep = String(it.value);
    });
    var ts = sel.tomselect;
    if (ts) {
      ts.clear(true);
      ts.clearOptions();
      items.forEach(function (it) {
        ts.addOption({ value: String(it.value), text: it.label });
      });
      ts.refreshOptions(false);
      ts.setValue(keep, true);
      return;
    }
    sel.innerHTML = '';
    items.forEach(function (it) {
      var opt = document.createElement('option');
      opt.value = String(it.value);
      opt.textContent = it.label;
      if (keep !== '' && String(it.value) === keep) opt.selected = true;
      sel.appendChild(opt);
    });
  }

  window.ksSetSelectOptions = setOptions;
  window.ksInitSelects = initAll;
  window.ksInitSelect = initOne;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { initAll(document); });
  } else {
    initAll(document);
  }
})(window, document);
