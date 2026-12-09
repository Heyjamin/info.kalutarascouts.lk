/**
 * Kalutara Scout Data Centre — sortable, paginated tables with
 * CSV / PDF export for selected, filtered, or all rows.
 */
(function (window, $) {
  'use strict';
  if (!$ || !$.fn || !$.fn.DataTable) return;

  function csvEscape(value) {
    var text = String(value == null ? '' : value).replace(/\r?\n/g, ' ').trim();
    if (/[",]/.test(text)) {
      return '"' + text.replace(/"/g, '""') + '"';
    }
    return text;
  }

  function downloadCsv(filename, rows) {
    var csv = rows.map(function (row) {
      return row.map(csvEscape).join(',');
    }).join('\r\n');
    var blob = new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8;' });
    var url = URL.createObjectURL(blob);
    var a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(function () { URL.revokeObjectURL(url); }, 500);
  }

  function exportColumns(api) {
    return api.columns(':visible').indexes().filter(function (idx) {
      var node = api.column(idx).header();
      return !$(node).hasClass('no-export') && !$(node).hasClass('no-print');
    });
  }

  function headerLabels(api, cols) {
    return cols.map(function (idx) {
      return $(api.column(idx).header()).text().replace(/\s+/g, ' ').trim();
    }).toArray();
  }

  function collectRows(api, mode) {
    var cols = exportColumns(api);
    var headers = headerLabels(api, cols);
    var selector = { page: 'all' };
    if (mode === 'filtered') {
      selector.search = 'applied';
      selector.order = 'applied';
    } else if (mode === 'all') {
      selector.search = 'none';
      selector.order = 'applied';
    } else if (mode === 'selected') {
      selector.search = 'none';
    }

    var rows = [];
    api.rows(selector).every(function () {
      var node = this.node();
      if (mode === 'selected') {
        var box = node ? node.querySelector('.ks-row-select') : null;
        if (!box || !box.checked) return;
      }
      var data = this.data();
      var cells = cols.map(function (idx) {
        var cellNode = api.cell(this.index(), idx).node();
        if (cellNode) {
          return $(cellNode).text().replace(/\s+/g, ' ').trim();
        }
        var raw = data[idx];
        return $('<div>').html(raw == null ? '' : raw).text().replace(/\s+/g, ' ').trim();
      }.bind(this));
      rows.push(cells);
    });
    return { headers: headers, rows: rows };
  }

  function openPdf(title, payload) {
    var win = window.open('', '_blank');
    if (!win) {
      alert('Allow pop-ups to export PDF.');
      return;
    }
    var html = [
      '<!DOCTYPE html><html><head><meta charset="utf-8"><title>',
      $('<div>').text(title).html(),
      '</title><style>',
      'body{font-family:Segoe UI,Tahoma,sans-serif;font-size:12px;color:#1a1a1a;padding:24px;}',
      'h1{font-size:18px;margin:0 0 6px;}',
      'p{margin:0 0 16px;color:#555;}',
      'table{width:100%;border-collapse:collapse;}',
      'th,td{border:1px solid #ccc;padding:6px 8px;text-align:left;vertical-align:top;}',
      'th{background:#f3f3f3;}',
      '@media print{body{padding:0;} .no-print{display:none!important;}}',
      '</style></head><body>',
      '<h1>', $('<div>').text(title).html(), '</h1>',
      '<p>', payload.rows.length, ' record(s) · Generated ',
      $('<div>').text(new Date().toLocaleString()).html(),
      '</p><table><thead><tr>'
    ];
    payload.headers.forEach(function (h) {
      html.push('<th>' + $('<div>').text(h).html() + '</th>');
    });
    html.push('</tr></thead><tbody>');
    if (!payload.rows.length) {
      html.push('<tr><td colspan="' + payload.headers.length + '">No records to export.</td></tr>');
    } else {
      payload.rows.forEach(function (row) {
        html.push('<tr>');
        row.forEach(function (cell) {
          html.push('<td>' + $('<div>').text(cell).html() + '</td>');
        });
        html.push('</tr>');
      });
    }
    html.push('</tbody></table>');
    html.push('<p class="no-print" style="margin-top:18px;"><button onclick="window.print()">Print / Save as PDF</button></p>');
    html.push('<script>window.addEventListener("load",function(){setTimeout(function(){window.print();},250);});<\/script>');
    html.push('</body></html>');
    win.document.open();
    win.document.write(html.join(''));
    win.document.close();
  }

  function selectedCount($table) {
    return $table.find('tbody .ks-row-select:checked').length;
  }

  function syncSelectAll($table, api) {
    var master = $table.find('thead .ks-select-all');
    if (!master.length) return;
    var boxes = api
      ? $(api.rows({ page: 'current' }).nodes()).find('.ks-row-select')
      : $table.find('tbody .ks-row-select');
    var checked = boxes.filter(':checked').length;
    master.prop('checked', boxes.length > 0 && checked === boxes.length);
    master.prop('indeterminate', checked > 0 && checked < boxes.length);
  }

  function wireToolbar($wrap, api, $table, title) {
    var $bar = $('<div class="ks-table-toolbar"></div>');
    var $left = $('<div class="ks-table-toolbar-left"><span class="ks-table-meta"></span></div>');
    if ($table.attr('data-ks-search') === '1') {
      var $search = $(
        '<label class="ks-table-search">' +
          '<span>Search</span>' +
          '<input type="search" placeholder="Keyword" aria-label="Search this table by keyword" autocomplete="off">' +
        '</label>'
      );
      $search.find('input').on('input', function () {
        api.search(this.value).draw();
      });
      $left.prepend($search);
    }
    var $right = $('<div class="ks-table-toolbar-right"></div>');
    var $export = $(
      '<div class="ks-export">' +
        '<button type="button" class="btn btn-secondary btn-sm" data-ks-export-toggle aria-expanded="false">Export ▾</button>' +
        '<div class="ks-export-menu" hidden>' +
          '<button type="button" data-export="csv" data-mode="selected">CSV · selected</button>' +
          '<button type="button" data-export="csv" data-mode="filtered">CSV · filtered</button>' +
          '<button type="button" data-export="csv" data-mode="all">CSV · all</button>' +
          '<hr>' +
          '<button type="button" data-export="pdf" data-mode="selected">PDF · selected</button>' +
          '<button type="button" data-export="pdf" data-mode="filtered">PDF · filtered</button>' +
          '<button type="button" data-export="pdf" data-mode="all">PDF · all</button>' +
        '</div>' +
      '</div>'
    );
    $right.append($export);
    $bar.append($left, $right);
    $wrap.prepend($bar);

    function refreshMeta() {
      var info = api.page.info();
      var sel = selectedCount($table);
      var parts = [
        info.recordsDisplay + ' shown',
        info.recordsTotal + ' total'
      ];
      if (sel) parts.push(sel + ' selected');
      $left.find('.ks-table-meta').text(parts.join(' · '));
    }

    api.on('draw.dt', function () {
      syncSelectAll($table, api);
      refreshMeta();
    });
    refreshMeta();

    $export.on('click', '[data-ks-export-toggle]', function (e) {
      e.preventDefault();
      e.stopPropagation();
      var menu = $export.find('.ks-export-menu');
      var open = menu.prop('hidden');
      document.querySelectorAll('.ks-export-menu').forEach(function (el) {
        el.hidden = true;
      });
      document.querySelectorAll('[data-ks-export-toggle]').forEach(function (el) {
        el.setAttribute('aria-expanded', 'false');
      });
      menu.prop('hidden', !open);
      this.setAttribute('aria-expanded', open ? 'true' : 'false');
    });

    $export.on('click', '[data-export]', function (e) {
      e.preventDefault();
      var format = this.getAttribute('data-export');
      var mode = this.getAttribute('data-mode');
      if (mode === 'selected' && selectedCount($table) === 0) {
        alert('Select one or more rows first.');
        return;
      }
      var payload = collectRows(api, mode);
      var stamp = new Date().toISOString().slice(0, 10);
      var fileBase = (title || 'export').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'export';
      if (format === 'csv') {
        downloadCsv(fileBase + '-' + mode + '-' + stamp + '.csv', [payload.headers].concat(payload.rows));
      } else {
        openPdf(title + ' (' + mode + ')', payload);
      }
      $export.find('.ks-export-menu').prop('hidden', true);
      $export.find('[data-ks-export-toggle]').attr('aria-expanded', 'false');
    });

    $(document).on('click.ksExport', function () {
      $export.find('.ks-export-menu').prop('hidden', true);
      $export.find('[data-ks-export-toggle]').attr('aria-expanded', 'false');
    });
    $export.on('click', function (e) { e.stopPropagation(); });
  }

  function ensureSelectColumn($table) {
    if ($table.find('thead th.ks-select-col').length) return;
    $table.find('thead tr').prepend(
      '<th class="ks-select-col no-export no-print" style="width:2.2rem;">' +
      '<input type="checkbox" class="ks-select-all" title="Select all on this page" aria-label="Select all on this page">' +
      '</th>'
    );
    $table.find('tbody tr').each(function () {
      if ($(this).children('td').length === 1 && $(this).children('td').attr('colspan')) {
        var span = parseInt($(this).children('td').attr('colspan'), 10) || 1;
        $(this).children('td').attr('colspan', span + 1);
        return;
      }
      $(this).prepend('<td class="ks-select-col no-export no-print"><input type="checkbox" class="ks-row-select" aria-label="Select row"></td>');
    });
  }

  function initOne(table) {
    var $table = $(table);
    if ($table.data('ksDt')) return;
    // Skip legacy empty-state placeholder rows (single colspan “No …” cell)
    var onlyEmpty = $table.find('tbody tr').length === 1 &&
      $table.find('tbody td[colspan]').length === 1 &&
      !$table.find('tbody .ks-row-select').length &&
      /^\s*no\b/i.test($table.find('tbody td').text());
    if (onlyEmpty) {
      $table.find('tbody').empty();
    }

    ensureSelectColumn($table);

    var pageLen = parseInt($table.attr('data-page-length') || '10', 10);
    var title = $table.attr('data-export-title') || document.title || 'Export';
    var searchable = $table.attr('data-ks-search') === '1';
    var orderAttr = $table.attr('data-order-col');
    var orderDir = $table.attr('data-order-dir') || 'asc';
    var order = orderAttr != null && orderAttr !== ''
      ? [[parseInt(orderAttr, 10), orderDir]]
      : [];

    var $wrap = $('<div class="ks-table-shell"></div>');
    $table.wrap($wrap);
    $wrap = $table.parent();

    var scrollX = $table.attr('data-ks-scroll-x') === '1';
    var api = $table.DataTable({
      paging: true,
      pageLength: pageLen,
      lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, 'All']],
      ordering: true,
      order: order,
      info: true,
      searching: searchable,
      search: { smart: true },
      autoWidth: !scrollX,
      scrollX: scrollX,
      stateSave: false,
      columnDefs: [
        { targets: 'ks-select-col', orderable: false, searchable: false, className: 'no-export no-print' },
        { targets: 'no-sort', orderable: false },
        { targets: 'no-print', className: 'no-print' }
      ],
      language: {
        lengthMenu: 'Show _MENU_',
        info: 'Showing _START_–_END_ of _TOTAL_',
        infoEmpty: 'No records',
        zeroRecords: 'No matching records',
        emptyTable: 'No records available',
        paginate: { previous: 'Prev', next: 'Next' }
      },
      dom: 'lrtip'
    });

    $table.data('ksDt', api);
    wireToolbar($wrap, api, $table, title);

    $table.on('change', '.ks-select-all', function () {
      var on = this.checked;
      $(api.rows({ page: 'current' }).nodes()).find('.ks-row-select').prop('checked', on);
      syncSelectAll($table, api);
      refreshMetaSafe();
    });
    $table.on('change', '.ks-row-select', function () {
      syncSelectAll($table, api);
      refreshMetaSafe();
    });

    function refreshMetaSafe() {
      var info = api.page.info();
      var sel = selectedCount($table);
      $wrap.find('.ks-table-meta').text(
        info.recordsDisplay + ' shown · ' + info.recordsTotal + ' total' + (sel ? ' · ' + sel + ' selected' : '')
      );
    }
  }

  function initAll(root) {
    $(root || document).find('table[data-ks-table]').each(function () {
      initOne(this);
    });
  }

  window.ksInitTables = initAll;
  $(function () { initAll(document); });
})(window, window.jQuery);
