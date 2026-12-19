<?php
/**
 * Google tag for Tag Manager container GTM-K8P8FZ88.
 * Printed once, immediately after <head>. Consent stays denied until Accept.
 */

function portal_ga_measurement_id(): string
{
    $id = strtoupper(portal_env('GA_MEASUREMENT_ID', 'GTM-K8P8FZ88'));
    if ($id === '' || !preg_match('/^(?:G|GT|GTM)-[A-Z0-9]+$/', $id)) {
        return 'GTM-K8P8FZ88';
    }
    return $id;
}

function portal_analytics_tags(): void
{
    static $printed = false;
    if ($printed) {
        return;
    }
    $printed = true;

    $id = portal_ga_measurement_id();
    $granted = function_exists('portal_cookies_accepted') && portal_cookies_accepted();
    $storage = $granted ? 'granted' : 'denied';
    $src = portal_url('js/portal-analytics.js') . '?v=' . rawurlencode(portal_asset_version('/js/portal-analytics.js'));
    ?>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('consent', 'default', {
    ad_storage: 'denied',
    ad_user_data: 'denied',
    ad_personalization: 'denied',
    analytics_storage: '<?php echo $storage; ?>'
  });
</script>
<?php if (str_starts_with($id, 'GTM-')): ?>
<script async src="https://www.googletagmanager.com/gtm.js?id=<?php echo htmlspecialchars($id, ENT_QUOTES, 'UTF-8'); ?>"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
</script>
<?php else: ?>
<script async src="https://www.googletagmanager.com/gtag/js?id=<?php echo htmlspecialchars($id, ENT_QUOTES, 'UTF-8'); ?>"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', '<?php echo htmlspecialchars($id, ENT_QUOTES, 'UTF-8'); ?>');
</script>
<?php endif; ?>
<script src="<?php echo htmlspecialchars($src, ENT_QUOTES, 'UTF-8'); ?>"></script>
    <?php
}
