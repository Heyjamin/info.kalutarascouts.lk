<?php
/**
 * Cookie consent and small preference cookies.
 * Session cookies stay necessary. Preference cookies and the browser cache
 * of static files are used only after the visitor accepts.
 */

const PORTAL_CONSENT_COOKIE = 'ks_consent';
const PORTAL_THEME_COOKIE = 'ks_theme';
const PORTAL_SIDEBAR_COOKIE = 'ks_sidebar';
const PORTAL_CONSENT_MAX_AGE = 31536000;

function portal_cookie_consent(): string
{
    $value = (string) ($_COOKIE[PORTAL_CONSENT_COOKIE] ?? '');
    return in_array($value, ['all', 'essential'], true) ? $value : '';
}

function portal_cookies_accepted(): bool
{
    return portal_cookie_consent() === 'all';
}

function portal_cookie_params(int $maxAge): array
{
    return [
        'expires' => $maxAge > 0 ? time() + $maxAge : time() - 42000,
        'path' => '/',
        'secure' => function_exists('portal_is_https') ? portal_is_https() : false,
        'httponly' => false,
        'samesite' => 'Lax',
    ];
}

function portal_set_cookie(string $name, string $value, int $maxAge): void
{
    if (headers_sent()) {
        return;
    }
    setcookie($name, $value, portal_cookie_params($maxAge));
    if ($maxAge > 0) {
        $_COOKIE[$name] = $value;
    } else {
        unset($_COOKIE[$name]);
    }
}

function portal_set_consent_cookie(string $choice): void
{
    if (!in_array($choice, ['all', 'essential'], true)) {
        return;
    }
    portal_set_cookie(PORTAL_CONSENT_COOKIE, $choice, PORTAL_CONSENT_MAX_AGE);
    if ($choice === 'essential') {
        portal_clear_preference_cookies();
    }
}

function portal_clear_preference_cookies(): void
{
    portal_set_cookie(PORTAL_THEME_COOKIE, '', 0);
    portal_set_cookie(PORTAL_SIDEBAR_COOKIE, '', 0);
}

/**
 * Honour a no-JavaScript Accept / Essential only choice, then return to the same page.
 */
function portal_handle_cookie_choice(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return;
    }
    $choice = (string) ($_POST['ks_cookie_choice'] ?? '');
    if (!in_array($choice, ['all', 'essential'], true)) {
        return;
    }
    portal_set_consent_cookie($choice);
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    if ($uri === '' || $uri[0] !== '/') {
        $uri = '/';
    }
    header('Location: ' . $uri, true, 303);
    exit();
}
