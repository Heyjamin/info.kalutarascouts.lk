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
    $bootstrap = portal_url('css/css/bootstrap.min.css') . '?v=' . rawurlencode(portal_asset_version('/css/css/bootstrap.min.css'));
    $portal = portal_url('css/portal.css') . '?v=' . rawurlencode(portal_asset_version('/css/portal.css'));
    brand_favicon_tags();
    ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Fraunces:opsz,wght@9..144,600;9..144,700&display=swap">
<link rel="stylesheet" href="<?php echo htmlspecialchars($bootstrap, ENT_QUOTES, 'UTF-8'); ?>">
<?php foreach ($extraCss as $href): ?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($href, ENT_QUOTES, 'UTF-8'); ?>">
<?php endforeach; ?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($portal, ENT_QUOTES, 'UTF-8'); ?>">
    <?php
}

function portal_scripts($base = '../')
{
    $js = portal_url('css/js/bootstrap.bundle.min.js') . '?v=' . rawurlencode(portal_asset_version('/css/js/bootstrap.bundle.min.js'));
    ?>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="<?php echo htmlspecialchars($js, ENT_QUOTES, 'UTF-8'); ?>"></script>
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
})();
</script>
    <?php
}
