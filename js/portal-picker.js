/**
 * Search-and-select list (examiner eligibility).
 * Markup comes from render_examiner_eligibility_checklist() in includes/examiners.php.
 * Selected ids are posted as hidden inputs named by data-field.
 */
(function (window, document) {
  'use strict';

  function init(root) {
    if (!root || root.dataset.pickerReady === '1') return;
    root.dataset.pickerReady = '1';

    var field = root.getAttribute('data-field');
    var canRemove = root.getAttribute('data-can-remove') === '1';
    var search = root.querySelector('[data-picker-search]');
    var menu = root.querySelector('[data-picker-menu]');
    var list = root.querySelector('[data-picker-list]');
    var empty = root.querySelector('[data-picker-empty]');
    var count = root.querySelector('[data-picker-count]');
    var none = root.querySelector('[data-picker-none]');
    if (!search || !menu || !list) return;

    function options() {
      return Array.prototype.slice.call(menu.querySelectorAll('li[data-id]'));
    }

    function refreshCount() {
      var n = list.querySelectorAll('li.ks-picker-item').length;
      if (count) count.textContent = String(n);
      if (empty) empty.hidden = n > 0;
    }

    function sectionOk(li) {
      var wanted = root.getAttribute('data-section-wanted');
      if (!wanted) return true;
      var own = li.getAttribute('data-section') || '';
      if (typeof window.ksSectionsMatch === 'function') {
        return window.ksSectionsMatch(wanted, own);
      }
      return own.toLowerCase() === String(wanted).toLowerCase();
    }

    function filter() {
      var q = (search.value || '').trim().toLowerCase();
      var shown = 0;
      options().forEach(function (li) {
        var taken = li.getAttribute('data-taken') === '1';
        var match = q === '' || (li.getAttribute('data-search') || '').indexOf(q) !== -1;
        var visible = !taken && match && sectionOk(li);
        li.hidden = !visible;
        if (visible) shown += 1;
      });
      if (none) none.hidden = shown > 0;
      return shown;
    }

    function openMenu() {
      filter();
      menu.hidden = false;
    }

    function closeMenu() {
      menu.hidden = true;
    }

    function addItem(li) {
      var id = li.getAttribute('data-id');
      if (!id || list.querySelector('li.ks-picker-item[data-id="' + id + '"]')) return;
      var item = document.createElement('li');
      item.className = 'ks-picker-item is-new';
      item.setAttribute('data-id', id);

      var name = document.createElement('span');
      name.className = 'ks-picker-name';
      name.textContent = li.getAttribute('data-label') || ('#' + id);
      item.appendChild(name);

      var meta = li.getAttribute('data-meta');
      if (meta) {
        var small = document.createElement('small');
        small.className = 'ks-picker-meta';
        small.textContent = meta;
        item.appendChild(small);
      }
      var section = li.getAttribute('data-section');
      if (section) item.setAttribute('data-section', section);

      var input = document.createElement('input');
      input.type = 'hidden';
      input.name = field;
      input.value = id;
      item.appendChild(input);

      // Newly added items can always be taken back before saving.
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn btn-sm btn-outline-danger';
      btn.setAttribute('data-picker-remove', '1');
      btn.textContent = 'Remove';
      item.appendChild(btn);

      list.appendChild(item);
      li.setAttribute('data-taken', '1');
      li.hidden = true;
      refreshCount();
      search.value = '';
      filter();
      search.focus();
    }

    function removeItem(item) {
      if (item.getAttribute('data-locked') === '1' && !canRemove) return;
      var id = item.getAttribute('data-id');
      item.parentNode.removeChild(item);
      var opt = menu.querySelector('li[data-id="' + id + '"]');
      if (opt) {
        opt.removeAttribute('data-taken');
      }
      refreshCount();
      filter();
    }

    // Mark options that are already selected on load.
    list.querySelectorAll('li.ks-picker-item').forEach(function (item) {
      var opt = menu.querySelector('li[data-id="' + item.getAttribute('data-id') + '"]');
      if (opt) opt.setAttribute('data-taken', '1');
    });

    search.addEventListener('focus', openMenu);
    search.addEventListener('input', openMenu);
    search.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault(); // never submit the form from the search box
        var first = options().filter(function (li) { return !li.hidden; })[0];
        if (first) addItem(first);
      } else if (e.key === 'Escape') {
        closeMenu();
      }
    });

    menu.addEventListener('mousedown', function (e) {
      e.preventDefault(); // keep focus in the search box
    });
    menu.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-picker-add]');
      if (!btn) return;
      addItem(btn.closest('li[data-id]'));
    });

    list.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-picker-remove]');
      if (!btn) return;
      removeItem(btn.closest('li.ks-picker-item'));
    });

    document.addEventListener('click', function (e) {
      if (!root.contains(e.target)) closeMenu();
    });

    refreshCount();
  }

  function initAll(scope) {
    (scope || document).querySelectorAll('[data-ks-picker]').forEach(init);
  }

  window.ksInitPickers = initAll;
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { initAll(document); });
  } else {
    initAll(document);
  }
})(window, document);
