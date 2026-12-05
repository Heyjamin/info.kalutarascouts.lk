<?php
/**
 * Shared CSS/JS asset tags for the portal design system.
 * $base arg is kept for call-site compatibility; URLs are rooted via portal_base_path().
 */
require_once __DIR__ . '/brand.php';

/**
 * Web path prefix for this app ('' at domain root, '/subdir' when hosted in a folder).
 */
function portal_base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }

    $doc = isset($_SERVER['DOCUMENT_ROOT']) ? realpath((string) $_SERVER['DOCUMENT_ROOT']) : false;
    $root = realpath(dirname(__DIR__));
    if ($doc && $root) {
        $docN = str_replace('\\', '/', $doc);
        $rootN = str_replace('\\', '/', $root);
        if (str_starts_with($rootN, $docN)) {
            $rel = substr($rootN, strlen($docN));
            $base = rtrim(str_replace('\\', '/', $rel), '/');
            return $base;
        }
    }

    // Fallback from script path: /pages/Login.php → '' ; /app/pages/Login.php → /app
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (preg_match('#^(.*)/pages/[^/]+$#', $script, $m)) {
        $base = rtrim($m[1], '/');
        return $base;
    }
    if (preg_match('#^(.*)/[^/]+\.php$#', $script, $m) && !str_contains($m[1], '/pages')) {
        $base = rtrim($m[1], '/');
        return $base;
    }

    $base = '';
    return $base;
}

function portal_url(string $path): string
{
    $path = '/' . ltrim($path, '/');
    return portal_base_path() . $path;
}

function portal_asset_version(string $relativeFromWebRoot): string
{
    $path = dirname(__DIR__) . str_replace('/', DIRECTORY_SEPARATOR, $relativeFromWebRoot);
    $mtime = @filemtime($path);
    return $mtime ? (string) $mtime : '1';
}

function portal_styles($base = '../', array $extraCss = [])
{
    $admin = portal_url('css/admin.css') . '?v=' . rawurlencode(portal_asset_version('/css/admin.css'));
    $portal = portal_url('css/portal.css') . '?v=' . rawurlencode(portal_asset_version('/css/portal.css'));
    brand_favicon_tags();
    ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Fraunces:opsz,wght@9..144,600;9..144,700&display=swap">
<link rel="stylesheet" href="<?php echo htmlspecialchars($admin, ENT_QUOTES, 'UTF-8'); ?>">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tom-select@2.4.3/dist/css/tom-select.css">
<?php foreach ($extraCss as $href): ?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($href, ENT_QUOTES, 'UTF-8'); ?>">
<?php endforeach; ?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($portal, ENT_QUOTES, 'UTF-8'); ?>">
    <?php
}

function portal_datatable_styles(): void
{
    $dtCss = portal_url('1.11.5/css/jquery.dataTables.min.css') . '?v=' . rawurlencode(portal_asset_version('/1.11.5/css/jquery.dataTables.min.css'));
    ?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($dtCss, ENT_QUOTES, 'UTF-8'); ?>">
    <?php
}

function portal_datatable_scripts(): void
{
    $dt = portal_url('1.11.5/js/jquery.dataTables.min.js') . '?v=' . rawurlencode(portal_asset_version('/1.11.5/js/jquery.dataTables.min.js'));
    $tables = portal_url('js/portal-tables.js') . '?v=' . rawurlencode(portal_asset_version('/js/portal-tables.js'));
    ?>
<script src="<?php echo htmlspecialchars($dt, ENT_QUOTES, 'UTF-8'); ?>"></script>
<script src="<?php echo htmlspecialchars($tables, ENT_QUOTES, 'UTF-8'); ?>"></script>
    <?php
}

function portal_scripts($base = '../')
{
    ?>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
(function () {
  var navBtn = document.querySelector('[data-nav-toggle]');
  if (navBtn) {
    navBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      document.body.classList.toggle('nav-open');
    });
  }
  document.addEventListener('click', function (e) {
    if (!document.body.classList.contains('nav-open')) return;
    if (e.target.closest('.sidebar') || e.target.closest('[data-nav-toggle]')) return;
    document.body.classList.remove('nav-open');
  });
  function closeMenus(except) {
    document.querySelectorAll('[data-menu].is-open').forEach(function (m) {
      if (except && m === except) return;
      m.classList.remove('is-open');
      var panel = m.querySelector('.mast-dropdown');
      var toggle = m.querySelector('[data-menu-toggle]');
      if (panel) panel.hidden = true;
      if (toggle) toggle.setAttribute('aria-expanded', 'false');
    });
  }
  document.querySelectorAll('[data-menu]').forEach(function (menu) {
    var btn = menu.querySelector('[data-menu-toggle]');
    var panel = menu.querySelector('.mast-dropdown');
    if (!btn) return;
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = menu.classList.contains('is-open');
      closeMenus();
      if (!open) {
        menu.classList.add('is-open');
        if (panel) panel.hidden = false;
        btn.setAttribute('aria-expanded', 'true');
      }
    });
    if (panel) {
      panel.addEventListener('click', function (e) { e.stopPropagation(); });
    }
  });
  document.addEventListener('click', function () { closeMenus(); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      closeMenus();
      document.body.classList.remove('nav-open');
    }
  });
  document.querySelectorAll('input[type="password"]').forEach(function (input) {
    if (input.closest('.secret-field')) return;
    var wrap = document.createElement('div');
    wrap.className = 'secret-field';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    var isPin = (input.name || input.id || '').toLowerCase().indexOf('pin') !== -1;
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'secret-toggle';
    btn.setAttribute('aria-pressed', 'false');
    btn.setAttribute('aria-label', isPin ? 'Show PIN' : 'Show password');
    btn.innerHTML = '<svg class="icon-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>'
      + '<svg class="icon-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 10.6A3 3 0 0 0 12 15a3 3 0 0 0 2.4-4.4"/><path d="M9.9 5.2A10.8 10.8 0 0 1 12 5c6.5 0 10 7 10 7a18.2 18.2 0 0 1-3.2 4.2"/><path d="M6.1 6.1C3.8 7.8 2 12 2 12s3.5 6 10 6c1.3 0 2.5-.2 3.6-.7"/></svg>';
    btn.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      wrap.classList.toggle('is-visible', show);
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      btn.setAttribute('aria-label', show ? (isPin ? 'Hide PIN' : 'Hide password') : (isPin ? 'Show PIN' : 'Show password'));
    });
    wrap.appendChild(btn);
  });
  document.querySelectorAll('input.ks-upper, textarea.ks-upper').forEach(function (el) {
    function toUpper() {
      var start = el.selectionStart;
      var end = el.selectionEnd;
      var next = (el.value || '').toLocaleUpperCase();
      if (next === el.value) return;
      el.value = next;
      if (typeof start === 'number' && typeof el.setSelectionRange === 'function') {
        el.setSelectionRange(start, end);
      }
    }
    toUpper();
    el.addEventListener('input', toUpper);
  });
  document.querySelectorAll('[data-file-preview]').forEach(function (input) {
    var img = document.querySelector(input.getAttribute('data-file-preview'));
    if (!img) return;
    input.addEventListener('change', function () {
      var file = input.files && input.files[0];
      if (!file) return;
      img.src = URL.createObjectURL(file);
      img.hidden = false;
    });
  });
  // Reset Turnstile after a failed submit so a fresh token is required (tokens are single-use).
  if (window.turnstile) {
    document.querySelectorAll('.cf-turnstile').forEach(function (el) {
      var form = el.closest('form') || document.getElementById('archiveHumanCheck');
      if (!form) return;
      // Widgets already rendered by api.js; store widget id when available.
    });
  }
  window.ksResetTurnstile = function () {
    if (!window.turnstile) return;
    document.querySelectorAll('.cf-turnstile').forEach(function (el) {
      try { window.turnstile.reset(el); } catch (e) {}
    });
  };
  if (document.querySelector('.alert-danger') && document.querySelector('.cf-turnstile')) {
    window.addEventListener('load', function () { window.ksResetTurnstile(); });
  }
})();
</script>
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.4.3/dist/js/tom-select.complete.min.js"></script>
<script src="<?php echo htmlspecialchars(portal_url('js/portal-selects.js') . '?v=' . rawurlencode(portal_asset_version('/js/portal-selects.js')), ENT_QUOTES, 'UTF-8'); ?>"></script>
<script src="<?php echo htmlspecialchars(portal_url('js/portal-picker.js') . '?v=' . rawurlencode(portal_asset_version('/js/portal-picker.js')), ENT_QUOTES, 'UTF-8'); ?>"></script>
    <?php
    if (function_exists('turnstile_script_tag')) {
        turnstile_script_tag();
    }
}

/** Finance module validation / money-field helpers (call after portal_scripts). */
function portal_finance_scripts($base = '../')
{
    unset($base);
    ?>
<script src="<?php echo htmlspecialchars(portal_url('js/finance-forms.js') . '?v=' . rawurlencode(portal_asset_version('/js/finance-forms.js')), ENT_QUOTES, 'UTF-8'); ?>"></script>
    <?php
}
