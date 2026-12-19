<?php
/**
 * Shared CSS/JS asset tags for the portal design system.
 * $base arg is kept for call-site compatibility; URLs are rooted via portal_base_path().
 */
require_once __DIR__ . '/brand.php';
require_once __DIR__ . '/icons.php';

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
<script>(function(){function c(n){var p=('; '+document.cookie).split('; '+n+'=');return p.length<2?'':decodeURIComponent(p.pop().split(';').shift()||'');}try{var ok=c('ks_consent')==='all';var t=(ok&&c('ks_theme'))||localStorage.getItem('ks_theme');if(t==='dark'){document.documentElement.setAttribute('data-theme','dark');}var s=(ok&&c('ks_sidebar'))||localStorage.getItem('ks_sidebar');if(s==='collapsed'){document.documentElement.setAttribute('data-sidebar','collapsed');}}catch(e){}})();</script>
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
    $cookieJs = portal_url('js/portal-cookies.js') . '?v=' . rawurlencode(portal_asset_version('/js/portal-cookies.js'));
    $portalBase = portal_base_path();
    ?>
<script>window.ksPortalBase=<?php echo json_encode($portalBase, JSON_UNESCAPED_SLASHES); ?>;</script>
<script src="<?php echo htmlspecialchars($cookieJs, ENT_QUOTES, 'UTF-8'); ?>"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
(function(){
  function applyTheme(t){
    if(t==='dark'){ document.documentElement.setAttribute('data-theme','dark'); }
    else { document.documentElement.removeAttribute('data-theme'); }
    document.querySelectorAll('[data-theme-toggle]').forEach(function(btn){
      var isDark = t==='dark';
      btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
      btn.setAttribute('title', isDark ? 'Switch to light mode' : 'Switch to dark mode');
      btn.setAttribute('aria-label', isDark ? 'Switch to light mode' : 'Switch to dark mode');
    });
    document.querySelectorAll('.cf-turnstile').forEach(function(el){
      el.setAttribute('data-theme', t === 'dark' ? 'dark' : 'light');
    });
  }
  document.addEventListener('DOMContentLoaded', function(){
    var cur = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
    applyTheme(cur);
    document.querySelectorAll('[data-theme-toggle]').forEach(function(btn){
      btn.addEventListener('click', function(){
        var next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        try { localStorage.setItem('ks_theme', next); } catch(e){}
        if (window.ksWritePref) window.ksWritePref('ks_theme', next);
        applyTheme(next);
      });
    });
  });
})();
</script>
<script>
(function () {
  var navBtn = document.querySelector('[data-nav-toggle]');
  var mqDesktop = window.matchMedia('(min-width: 901px)');
  function isDesktopNav() {
    return mqDesktop.matches;
  }
  function sidebarCollapsed() {
    return document.documentElement.getAttribute('data-sidebar') === 'collapsed'
      || document.body.classList.contains('sidebar-collapsed');
  }
  function setSidebarCollapsed(on) {
    if (on) {
      document.documentElement.setAttribute('data-sidebar', 'collapsed');
      document.body.classList.add('sidebar-collapsed');
      try { localStorage.setItem('ks_sidebar', 'collapsed'); } catch (e) {}
      if (window.ksWritePref) window.ksWritePref('ks_sidebar', 'collapsed');
    } else {
      document.documentElement.removeAttribute('data-sidebar');
      document.body.classList.remove('sidebar-collapsed');
      try { localStorage.setItem('ks_sidebar', 'expanded'); } catch (e) {}
      if (window.ksWritePref) window.ksWritePref('ks_sidebar', 'expanded');
    }
  }
  function syncNavToggleIcon() {
    if (!navBtn) return;
    var ico = navBtn.querySelector('[data-lucide]');
    if (isDesktopNav()) {
      var collapsed = sidebarCollapsed();
      navBtn.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
      navBtn.setAttribute('title', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
      navBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
      if (ico) {
        ico.setAttribute('data-lucide', collapsed ? 'panel-left-open' : 'panel-left-close');
        if (window.ksPaintIcons) window.ksPaintIcons();
      }
      return;
    }
    var open = document.body.classList.contains('nav-open');
    navBtn.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
    navBtn.setAttribute('title', open ? 'Close navigation' : 'Open navigation');
    navBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (ico) {
      ico.setAttribute('data-lucide', open ? 'x' : 'menu');
      if (window.ksPaintIcons) window.ksPaintIcons();
    }
  }
  if (navBtn) {
    if (isDesktopNav() && document.documentElement.getAttribute('data-sidebar') === 'collapsed') {
      document.body.classList.add('sidebar-collapsed');
    }
    syncNavToggleIcon();
    navBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      if (isDesktopNav()) {
        setSidebarCollapsed(!sidebarCollapsed());
        document.body.classList.remove('nav-open');
      } else {
        document.body.classList.toggle('nav-open');
      }
      syncNavToggleIcon();
    });
  }
  if (typeof mqDesktop.addEventListener === 'function') {
    mqDesktop.addEventListener('change', function () {
      document.body.classList.remove('nav-open');
      if (!isDesktopNav()) {
        /* Keep preference, but drawer mode ignores collapse width. */
      } else if (sidebarCollapsed()) {
        document.body.classList.add('sidebar-collapsed');
      }
      syncNavToggleIcon();
    });
  }
  document.addEventListener('click', function (e) {
    if (!document.body.classList.contains('nav-open')) return;
    if (e.target.closest('.sidebar') || e.target.closest('[data-nav-toggle]')) return;
    document.body.classList.remove('nav-open');
    syncNavToggleIcon();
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
      syncNavToggleIcon();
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
    btn.innerHTML = '<i data-lucide="eye" class="icon-eye ks-icon" aria-hidden="true"></i>'
      + '<i data-lucide="eye-off" class="icon-eye-off ks-icon" aria-hidden="true"></i>';
    btn.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      wrap.classList.toggle('is-visible', show);
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      btn.setAttribute('aria-label', show ? (isPin ? 'Hide PIN' : 'Hide password') : (isPin ? 'Show PIN' : 'Show password'));
      if (window.ksPaintIcons) window.ksPaintIcons();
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
<script src="https://cdn.jsdelivr.net/npm/lucide@0.469.0/dist/umd/lucide.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.4.3/dist/js/tom-select.complete.min.js"></script>
<script src="<?php echo htmlspecialchars(portal_url('js/portal-selects.js') . '?v=' . rawurlencode(portal_asset_version('/js/portal-selects.js')), ENT_QUOTES, 'UTF-8'); ?>"></script>
<script src="<?php echo htmlspecialchars(portal_url('js/portal-picker.js') . '?v=' . rawurlencode(portal_asset_version('/js/portal-picker.js')), ENT_QUOTES, 'UTF-8'); ?>"></script>
<script src="<?php echo htmlspecialchars(portal_url('js/portal-confirm.js') . '?v=' . rawurlencode(portal_asset_version('/js/portal-confirm.js')), ENT_QUOTES, 'UTF-8'); ?>"></script>
<script>
(function () {
  function paintIcons() {
    if (!window.lucide || typeof window.lucide.createIcons !== 'function') return;
    try {
      window.lucide.createIcons({
        attrs: { 'stroke-width': 1.75, 'aria-hidden': 'true' },
        nameAttr: 'data-lucide'
      });
    } catch (e) {}
  }
  window.ksPaintIcons = paintIcons;
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', paintIcons);
  } else {
    paintIcons();
  }
})();
</script>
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
