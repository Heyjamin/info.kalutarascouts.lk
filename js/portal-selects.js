/**
 * Enhance all form <select> elements with searchable Tom Select.
 * Dropdowns append to body and are kept under their control while any
 * ancestor (e.g. .content) scrolls — not only the window.
 */
(function (window, document) {
  'use strict';

  var openInstances = new Set();
  var rafId = 0;
  var hookedScrollRoots = new WeakSet();
  var globalHooksInstalled = false;

  function shouldSkip(el) {
    if (!el || el.tagName !== 'SELECT') return true;
    if (el.dataset.noSearch === '1' || el.dataset.noSearch === 'true') return true;
    if (el.tomselect) return true;
    if (el.closest('.dataTables_wrapper')) return true;
    if (el.closest('.ks-export')) return true;
    if (el.classList.contains('ks-row-select') || el.classList.contains('ks-select-all')) return true;
    return false;
  }

  function isBodyParented(ts) {
    if (!ts || !ts.dropdown) return false;
    if (ts.settings && ts.settings.dropdownParent === 'body') return true;
    return ts.dropdown.parentNode === document.body;
  }

  /** Keep dropdown glued to the control with viewport (fixed) coordinates. */
  function pinDropdown(ts) {
    if (!ts || !ts.dropdown || !ts.control) return;
    if (ts.isOpen === false) return;

    var control = ts.control;
    var dd = ts.dropdown;
    var rect = control.getBoundingClientRect();
    var spaceBelow = window.innerHeight - rect.bottom;
    var spaceAbove = rect.top;
    var preferUp = spaceBelow < 220 && spaceAbove > spaceBelow;
    var width = Math.max(rect.width, 160);
    var left = Math.min(Math.max(8, rect.left), Math.max(8, window.innerWidth - width - 8));

    dd.style.setProperty('position', 'fixed', 'important');
    dd.style.left = left + 'px';
    dd.style.width = width + 'px';
    dd.style.minWidth = width + 'px';
    dd.style.right = 'auto';
    dd.style.marginTop = '0';
    dd.style.zIndex = '5000';
    dd.style.maxHeight = Math.max(160, Math.min(320, preferUp ? spaceAbove - 12 : spaceBelow - 12)) + 'px';

    if (preferUp) {
      dd.style.top = 'auto';
      dd.style.bottom = (window.innerHeight - rect.top + 4) + 'px';
    } else {
      dd.style.bottom = 'auto';
      dd.style.top = (rect.bottom + 4) + 'px';
    }
  }

  function scheduleReposition(e) {
    if (!openInstances.size) return;
    // Allow the dropdown's own list to scroll without re-pinning.
    if (e && e.target && e.target.closest && e.target.closest('.ts-dropdown-content')) {
      return;
    }
    if (rafId) return;
    rafId = window.requestAnimationFrame(function () {
      rafId = 0;
      openInstances.forEach(function (ts) {
        if (ts && ts.isOpen) pinDropdown(ts);
      });
    });
  }

  function watchScrollRoot(el) {
    if (!el || hookedScrollRoots.has(el)) return;
    hookedScrollRoots.add(el);
    el.addEventListener('scroll', scheduleReposition, { passive: true, capture: true });
  }

  function watchScrollAncestors(node) {
    var el = node && node.nodeType === 1 ? node : null;
    while (el && el !== document.documentElement) {
      var style = window.getComputedStyle(el);
      var oy = style.overflowY;
      var ox = style.overflowX;
      if (
        oy === 'auto' || oy === 'scroll' || oy === 'overlay'
        || ox === 'auto' || ox === 'scroll' || ox === 'overlay'
      ) {
        watchScrollRoot(el);
      }
      el = el.parentElement;
    }
    watchScrollRoot(document.querySelector('.content'));
    watchScrollRoot(document.scrollingElement || document.documentElement);
  }

  function trackOpen(ts) {
    if (!ts) return;
    openInstances.add(ts);
    watchScrollAncestors(ts.control || ts.wrapper || ts.input);
    pinDropdown(ts);
    window.requestAnimationFrame(function () {
      pinDropdown(ts);
    });
  }

  function trackClose(ts) {
    if (!ts) return;
    openInstances.delete(ts);
  }

  function installGlobalHooks() {
    if (globalHooksInstalled || typeof TomSelect === 'undefined') return;
    globalHooksInstalled = true;

    var proto = TomSelect.prototype;
    var origOpen = proto.open;
    var origClose = proto.close;
    var origPosition = proto.positionDropdown;

    proto.open = function () {
      var result = origOpen.apply(this, arguments);
      trackOpen(this);
      return result;
    };
    proto.close = function () {
      trackClose(this);
      return origClose.apply(this, arguments);
    };
    // Tom Select repositions with absolute coords; override for body-parented menus.
    proto.positionDropdown = function () {
      if (isBodyParented(this) && this.isOpen) {
        pinDropdown(this);
        return;
      }
      return origPosition.apply(this, arguments);
    };
  }

  function mergeScrollHooks(settings) {
    settings = settings || {};
    var userOpen = settings.onDropdownOpen;
    var userClose = settings.onDropdownClose;
    settings.dropdownParent = settings.dropdownParent || 'body';
    settings.onDropdownOpen = function () {
      trackOpen(this);
      if (typeof userOpen === 'function') userOpen.apply(this, arguments);
    };
    settings.onDropdownClose = function () {
      trackClose(this);
      if (typeof userClose === 'function') userClose.apply(this, arguments);
    };
    return settings;
  }

  function initOne(el, extraSettings) {
    if (shouldSkip(el) || typeof TomSelect === 'undefined') return null;
    installGlobalHooks();
    var settings = mergeScrollHooks({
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
    if (extraSettings && typeof extraSettings === 'object') {
      Object.keys(extraSettings).forEach(function (key) {
        if (key === 'onDropdownOpen' || key === 'onDropdownClose' || key === 'onInitialize') {
          var prev = settings[key];
          var next = extraSettings[key];
          settings[key] = function () {
            if (typeof prev === 'function') prev.apply(this, arguments);
            if (typeof next === 'function') next.apply(this, arguments);
          };
        } else {
          settings[key] = extraSettings[key];
        }
      });
      settings = mergeScrollHooks(settings);
    }
    return new TomSelect(el, settings);
  }

  function initAll(root) {
    installGlobalHooks();
    var scope = root && root.querySelectorAll ? root : document;
    scope.querySelectorAll('select').forEach(function (el) {
      initOne(el);
    });
  }

  /**
   * Replace the options of a <select> that may already be enhanced by Tom Select.
   * @param {HTMLSelectElement} sel
   * @param {Array<{value:string,label:string}>} items
   * @param {string} current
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

  /** Public helper for page-local Tom Select configs (staff search, etc.). */
  function enhanceSettings(settings) {
    installGlobalHooks();
    return mergeScrollHooks(settings || {});
  }

  window.ksSetSelectOptions = setOptions;
  window.ksInitSelects = initAll;
  window.ksInitSelect = initOne;
  window.ksTomSelectSettings = enhanceSettings;
  window.ksPinTomSelectDropdown = pinDropdown;

  window.addEventListener('scroll', scheduleReposition, { passive: true, capture: true });
  window.addEventListener('resize', scheduleReposition, { passive: true });
  if (window.visualViewport) {
    window.visualViewport.addEventListener('resize', scheduleReposition, { passive: true });
    window.visualViewport.addEventListener('scroll', scheduleReposition, { passive: true });
  }
  document.addEventListener('scroll', scheduleReposition, { passive: true, capture: true });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      installGlobalHooks();
      watchScrollRoot(document.querySelector('.content'));
      initAll(document);
    });
  } else {
    installGlobalHooks();
    watchScrollRoot(document.querySelector('.content'));
    initAll(document);
  }
})(window, document);
