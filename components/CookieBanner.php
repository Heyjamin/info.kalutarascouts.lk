<?php
if (!function_exists('portal_cookie_consent')) {
    require_once __DIR__ . '/../includes/cookies.php';
}
$ksConsent = portal_cookie_consent();
$ksBannerHidden = $ksConsent !== '';
?>
<div class="ks-cookie no-print" id="ksCookieBanner" role="dialog" aria-labelledby="ksCookieTitle" aria-describedby="ksCookieText" <?php echo $ksBannerHidden ? 'hidden' : ''; ?>>
    <div class="ks-cookie-card">
        <div class="ks-cookie-copy">
            <strong id="ksCookieTitle">Cookies and saved data</strong>
            <p id="ksCookieText">This portal always uses a necessary sign-in cookie. Accept to remember display settings, keep pages, badges, and images in this browser, and allow Google Analytics visit counts.</p>
        </div>
        <div class="ks-cookie-actions">
            <form method="post" action="">
                <button type="submit" class="btn btn-primary" name="ks_cookie_choice" value="all">Accept</button>
            </form>
            <form method="post" action="">
                <button type="submit" class="btn btn-secondary" name="ks_cookie_choice" value="essential">Essential only</button>
            </form>
        </div>
    </div>
</div>
