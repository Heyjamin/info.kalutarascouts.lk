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
      }
    });
    return ts;
  }

  function initAll(root) {
    var scope = root && root.querySelectorAll ? root : document;
    scope.querySelectorAll('select').forEach(function (el) {
      initOne(el);
    });
  }

  window.ksInitSelects = initAll;
  window.ksInitSelect = initOne;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { initAll(document); });
  } else {
    initAll(document);
  }
})(window, document);
