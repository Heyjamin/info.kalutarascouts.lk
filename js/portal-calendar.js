/**
 * Interactive membership calendar widget for the dashboard.
 * Supports month/year pickers and typed event flags (join / award / prof).
 */
(function (window, document) {
  'use strict';

  var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  var MONTHS_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  var TYPE_LABEL = { join: 'Join', award: 'Award', prof: 'Badge' };

  function pad(n) {
    return n < 10 ? '0' + n : String(n);
  }

  function ymd(d) {
    return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
  }

  function normalizeDate(value) {
    if (value == null) return '';
    var s = String(value).trim();
    var m = s.match(/^(\d{4}-\d{2}-\d{2})/);
    return m ? m[1] : '';
  }

  function escapeHtml(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function initCalendar(root, events) {
    if (!root) return;

    var cursor = new Date();
    cursor.setDate(1);
    cursor.setHours(0, 0, 0, 0);
    var view = 'days'; // days | months | years
    var yearPivot = cursor.getFullYear();
    var byDay = {};

    (events || []).forEach(function (ev) {
      if (!ev) return;
      var key = normalizeDate(ev.date);
      if (!key || key.indexOf('0000-00-00') === 0) return;
      var type = ev.type === 'award' || ev.type === 'prof' || ev.type === 'join' ? ev.type : 'join';
      if (!byDay[key]) byDay[key] = [];
      byDay[key].push({
        date: key,
        type: type,
        label: ev.label || TYPE_LABEL[type] || type,
        meta: ev.meta || ''
      });
    });

    function render() {
      if (view === 'years') {
        renderYears();
      } else if (view === 'months') {
        renderMonths();
      } else {
        renderDays();
      }
    }

    function bindNav(prevFn, nextFn) {
      var prev = root.querySelector('[data-cal-prev]');
      var next = root.querySelector('[data-cal-next]');
      if (prev) prev.addEventListener('click', prevFn);
      if (next) next.addEventListener('click', nextFn);
    }

    function renderHead(titleHtml, titleAction) {
      return (
        '<div class="ks-cal-head">' +
          '<button type="button" class="btn btn-secondary btn-sm" data-cal-prev aria-label="Previous">‹</button>' +
          '<button type="button" class="ks-cal-title" data-cal-title ' + (titleAction ? '' : 'disabled') + '>' + titleHtml + '</button>' +
          '<button type="button" class="btn btn-secondary btn-sm" data-cal-next aria-label="Next">›</button>' +
        '</div>'
      );
    }

    function renderDays() {
      var year = cursor.getFullYear();
      var month = cursor.getMonth();
      var firstDow = new Date(year, month, 1).getDay();
      var daysInMonth = new Date(year, month + 1, 0).getDate();
      var todayKey = ymd(new Date());
      var html = [];

      html.push(renderHead(MONTHS[month] + ' ' + year, true));
      html.push('<div class="ks-cal-weekdays"><span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span></div>');
      html.push('<div class="ks-cal-grid">');

      for (var i = 0; i < firstDow; i++) {
        html.push('<div class="ks-cal-cell is-empty"></div>');
      }

      for (var day = 1; day <= daysInMonth; day++) {
        var key = year + '-' + pad(month + 1) + '-' + pad(day);
        var list = byDay[key] || [];
        var counts = { join: 0, award: 0, prof: 0 };
        list.forEach(function (ev) {
          if (counts[ev.type] != null) counts[ev.type]++;
        });
        var total = list.length;
        var classes = ['ks-cal-cell'];
        if (total) classes.push('has-events');
        if (key === todayKey) classes.push('is-today');
        if (counts.join) classes.push('flag-join');
        if (counts.award) classes.push('flag-award');
        if (counts.prof) classes.push('flag-prof');

        html.push('<button type="button" class="' + classes.join(' ') + '" data-cal-day="' + key + '" aria-label="' + key + ', ' + total + ' events">');
        html.push('<span class="ks-cal-daynum">' + day + '</span>');
        if (total) {
          html.push('<span class="ks-cal-dots" aria-hidden="true">');
          if (counts.join) html.push('<i class="is-join" title="Joins"></i>');
          if (counts.award) html.push('<i class="is-award" title="Awards"></i>');
          if (counts.prof) html.push('<i class="is-prof" title="Badges"></i>');
          html.push('</span>');
        }
        html.push('</button>');
      }
      html.push('</div>');
      html.push('<div class="ks-cal-legend"><span><i class="is-join"></i> Joins</span><span><i class="is-award"></i> Awards</span><span><i class="is-prof"></i> Badges</span></div>');
      html.push('<div class="ks-cal-detail" data-cal-detail><p class="text-muted mb-0">Select a day to see membership activity.</p></div>');
      root.innerHTML = html.join('');

      bindNav(function () {
        cursor.setMonth(cursor.getMonth() - 1);
        render();
      }, function () {
        cursor.setMonth(cursor.getMonth() + 1);
        render();
      });

      var titleBtn = root.querySelector('[data-cal-title]');
      if (titleBtn) {
        titleBtn.addEventListener('click', function () {
          view = 'months';
          yearPivot = cursor.getFullYear();
          render();
        });
      }

      root.querySelectorAll('[data-cal-day]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var dayKey = btn.getAttribute('data-cal-day');
          var detail = root.querySelector('[data-cal-detail]');
          var list = byDay[dayKey] || [];
          root.querySelectorAll('.ks-cal-cell.is-selected').forEach(function (el) {
            el.classList.remove('is-selected');
          });
          btn.classList.add('is-selected');
          if (!list.length) {
            detail.innerHTML = '<p class="text-muted mb-0">No membership activity on ' + dayKey + '.</p>';
            return;
          }
          var items = list.map(function (ev) {
            var badge = '<em class="ks-cal-type is-' + escapeHtml(ev.type) + '">' + escapeHtml(TYPE_LABEL[ev.type] || ev.type) + '</em>';
            return '<li>' + badge + '<div><strong>' + escapeHtml(ev.label) + '</strong><span>' + escapeHtml(ev.meta) + '</span></div></li>';
          }).join('');
          detail.innerHTML = '<p class="ks-cal-detail-title">' + dayKey + ' · ' + list.length + ' event(s)</p><ul class="ks-cal-detail-list">' + items + '</ul>';
        });
      });
    }

    function renderMonths() {
      var year = cursor.getFullYear();
      var html = [];
      html.push(renderHead(String(year), true));
      html.push('<div class="ks-cal-picker ks-cal-months">');
      for (var m = 0; m < 12; m++) {
        var classes = ['ks-cal-pick'];
        if (m === cursor.getMonth() && year === yearPivot) classes.push('is-current');
        html.push('<button type="button" class="' + classes.join(' ') + '" data-cal-month="' + m + '">' + MONTHS_SHORT[m] + '</button>');
      }
      html.push('</div>');
      html.push('<p class="ks-cal-hint">Choose a month, or click the year to jump by year.</p>');
      root.innerHTML = html.join('');

      bindNav(function () {
        cursor.setFullYear(cursor.getFullYear() - 1);
        yearPivot = cursor.getFullYear();
        render();
      }, function () {
        cursor.setFullYear(cursor.getFullYear() + 1);
        yearPivot = cursor.getFullYear();
        render();
      });

      root.querySelector('[data-cal-title]').addEventListener('click', function () {
        view = 'years';
        yearPivot = cursor.getFullYear();
        render();
      });

      root.querySelectorAll('[data-cal-month]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          cursor.setMonth(parseInt(btn.getAttribute('data-cal-month'), 10));
          cursor.setDate(1);
          view = 'days';
          render();
        });
      });
    }

    function renderYears() {
      var start = Math.floor(yearPivot / 12) * 12;
      var html = [];
      html.push(renderHead(start + ' – ' + (start + 11), false));
      html.push('<div class="ks-cal-picker ks-cal-years">');
      for (var y = start; y < start + 12; y++) {
        var classes = ['ks-cal-pick'];
        if (y === cursor.getFullYear()) classes.push('is-current');
        html.push('<button type="button" class="' + classes.join(' ') + '" data-cal-year="' + y + '">' + y + '</button>');
      }
      html.push('</div>');
      html.push('<p class="ks-cal-hint">Choose a year, then a month.</p>');
      root.innerHTML = html.join('');

      bindNav(function () {
        yearPivot -= 12;
        render();
      }, function () {
        yearPivot += 12;
        render();
      });

      root.querySelectorAll('[data-cal-year]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var y = parseInt(btn.getAttribute('data-cal-year'), 10);
          cursor.setFullYear(y);
          cursor.setDate(1);
          yearPivot = y;
          view = 'months';
          render();
        });
      });
    }

    render();
  }

  window.ksMembershipCalendar = initCalendar;
})(window, document);
