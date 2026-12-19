<?php
/**
 * Portal security: session hardening, HTTP headers, CSRF + Turnstile,
 * input sanitization / validation helpers.
 */

function portal_load_dotenv(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);
        if ($name === '') {
            continue;
        }
        if (
            (str_starts_with($value, '"') && str_ends_with($value, '"'))
            || (str_starts_with($value, "'") && str_ends_with($value, "'"))
        ) {
            $value = substr($value, 1, -1);
        }
        if (getenv($name) === false) {
            putenv($name . '=' . $value);
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
}

function portal_env(string $key, string $default = ''): string
{
    $v = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    if ($v === false || $v === null) {
        return $default;
    }
    return trim((string) $v);
}

function turnstile_site_key(): string
{
    if (defined('TURNSTILE_SITE_KEY') && TURNSTILE_SITE_KEY !== '') {
        return (string) TURNSTILE_SITE_KEY;
    }
    return portal_env('TURNSTILE_SITE_KEY');
}

/**
 * Server-only secret. Prefers TURNSTILE_SECRET (Spin / Cloudflare convention),
 * then TURNSTILE_SECRET_KEY for backwards compatibility.
 */
function turnstile_secret_key(): string
{
    if (defined('TURNSTILE_SECRET') && TURNSTILE_SECRET !== '') {
        return (string) TURNSTILE_SECRET;
    }
    if (defined('TURNSTILE_SECRET_KEY') && TURNSTILE_SECRET_KEY !== '') {
        return (string) TURNSTILE_SECRET_KEY;
    }
    $secret = portal_env('TURNSTILE_SECRET');
    if ($secret !== '') {
        return $secret;
    }
    return portal_env('TURNSTILE_SECRET_KEY');
}

function turnstile_widget_ready(): bool
{
    return turnstile_site_key() !== '';
}

function turnstile_verify_ready(): bool
{
    return turnstile_site_key() !== '' && turnstile_secret_key() !== '';
}

/** @deprecated use turnstile_verify_ready() */
function turnstile_is_configured(): bool
{
    return turnstile_verify_ready();
}

/**
 * Deployment hostnames allowed by siteverify (comma-separated in TURNSTILE_HOSTNAMES).
 * Production must list the live frontend host only; add localhost only for local PHP.
 *
 * @return list<string>
 */
function turnstile_allowed_hostnames(): array
{
    $raw = portal_env('TURNSTILE_HOSTNAMES');
    if ($raw === '') {
        $raw = 'info.kalutarascouts.lk';
    }
    $hosts = [];
    foreach (explode(',', $raw) as $host) {
        $host = strtolower(trim($host));
        if ($host !== '') {
            $hosts[$host] = $host;
        }
    }
    return array_values($hosts);
}

function portal_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    $fwd = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    return $fwd === 'https';
}

function portal_client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function portal_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.gc_maxlifetime', '7200');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => portal_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_name('KDSASESSID');
    session_start();

    if (!isset($_SESSION['_created'])) {
        $_SESSION['_created'] = time();
    } elseif ((time() - (int) $_SESSION['_created']) > 1800) {
        session_regenerate_id(true);
        $_SESSION['_created'] = time();
    }
}

function portal_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://challenges.cloudflare.com https://code.jquery.com https://cdn.jsdelivr.net https://fonts.googleapis.com https://www.googletagmanager.com https://www.google-analytics.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net; font-src 'self' https://fonts.gstatic.com data:; img-src 'self' data: blob: https://www.google-analytics.com https://www.googletagmanager.com https://*.google-analytics.com https://*.googletagmanager.com; frame-src https://challenges.cloudflare.com; connect-src 'self' https://challenges.cloudflare.com https://www.google-analytics.com https://*.google-analytics.com https://*.analytics.google.com https://www.googletagmanager.com https://*.googletagmanager.com; base-uri 'self'; form-action 'self'; object-src 'none';");
    if (portal_is_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function sanitize_string($value, int $maxLen = 255): string
{
    $value = str_replace("\0", '', (string) $value);
    $value = strip_tags($value);
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
    $value = trim($value);
    if ($maxLen > 0 && mb_strlen($value) > $maxLen) {
        $value = mb_substr($value, 0, $maxLen);
    }
    return $value;
}

function sanitize_multiline($value, int $maxLen = 2000): string
{
    $value = str_replace("\0", '', (string) $value);
    $value = strip_tags($value);
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
    $value = trim($value);
    if ($maxLen > 0 && mb_strlen($value) > $maxLen) {
        $value = mb_substr($value, 0, $maxLen);
    }
    return $value;
}

function request_string(string $key, int $maxLen = 255, string $method = 'POST'): string
{
    $src = $method === 'GET' ? $_GET : $_POST;
    return sanitize_string($src[$key] ?? '', $maxLen);
}

function request_multiline(string $key, int $maxLen = 2000): string
{
    return sanitize_multiline($_POST[$key] ?? '', $maxLen);
}

function request_int(string $key, int $default = 0, string $method = 'POST'): int
{
    $src = $method === 'GET' ? $_GET : $_POST;
    if (!isset($src[$key]) || $src[$key] === '') {
        return $default;
    }
    return filter_var($src[$key], FILTER_VALIDATE_INT, ['options' => ['default' => $default]]);
}

function request_bool(string $key): bool
{
    return isset($_POST[$key]) && $_POST[$key] !== '0' && $_POST[$key] !== '';
}

function request_enum(string $key, array $allowed, string $default = '', string $method = 'POST'): string
{
    $value = request_string($key, 80, $method);
    return in_array($value, $allowed, true) ? $value : $default;
}

function request_email(string $key, int $maxLen = 150): string
{
    $value = request_string($key, $maxLen);
    if ($value === '') {
        return '';
    }
    $email = filter_var($value, FILTER_VALIDATE_EMAIL);
    return $email ? $email : '';
}

function request_date(string $key): string
{
    $value = request_string($key, 10);
    if ($value === '') {
        return '';
    }
    return valid_date($value) ? $value : '';
}

function validate_required(string $value, string $label, ?string &$error = null): bool
{
    if (trim($value) === '') {
        $error = $label . ' is required.';
        return false;
    }
    return true;
}

function validate_max_len(string $value, int $max, string $label, ?string &$error = null): bool
{
    if (mb_strlen($value) > $max) {
        $error = $label . ' must be at most ' . $max . ' characters.';
        return false;
    }
    return true;
}

function validate_username(string $value, ?string &$error = null): bool
{
    if ($value === '') {
        $error = 'Enter your username.';
        return false;
    }
    if (!preg_match('/^[A-Za-z0-9._@-]{3,60}$/', $value)) {
        $error = 'Usernames use 3 to 60 letters, numbers, dots, dashes, or @.';
        return false;
    }
    return true;
}

function validate_person_name(string $value, string $label, ?string &$error = null, bool $required = true): bool
{
    if ($value === '') {
        if ($required) {
            $error = 'Enter the ' . strtolower($label) . '.';
            return false;
        }
        return true;
    }
    if (!preg_match("/^[\p{L}\p{M}\s'.-]{1,100}$/u", $value)) {
        $error = 'Use letters, spaces, apostrophes, or hyphens in the ' . strtolower($label) . '.';
        return false;
    }
    return true;
}

function validate_phone_field(string $value, string $label, ?string &$error = null, bool $required = false): bool
{
    if ($value === '') {
        if ($required) {
            $error = 'Enter the ' . strtolower($label) . '.';
            return false;
        }
        return true;
    }
    if (!valid_phone($value)) {
        $error = 'Enter the ' . strtolower($label) . ' as 9 to 11 digits.';
        return false;
    }
    return true;
}

function validate_email_field(string $value, string $label, ?string &$error = null, bool $required = false): bool
{
    if ($value === '') {
        if ($required) {
            $error = 'Enter the ' . strtolower($label) . '.';
            return false;
        }
        return true;
    }
    if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid ' . strtolower($label) . ', such as name@example.com.';
        return false;
    }
    return true;
}

function validate_date_field(string $value, string $label, ?string &$error = null, bool $required = false): bool
{
    if ($value === '') {
        if ($required) {
            $error = 'Enter the ' . strtolower($label) . '.';
            return false;
        }
        return true;
    }
    if (!valid_date($value)) {
        $error = 'Enter a valid ' . strtolower($label) . '.';
        return false;
    }
    return true;
}

/**
 * Embed a managed Turnstile widget. $action must match the server expectedAction.
 */
function turnstile_widget(string $action = 'login', string $theme = 'auto'): string
{
    if (!turnstile_widget_ready()) {
        return '<div class="alert alert-danger">Human verification is not configured. Set TURNSTILE_SITE_KEY.</div>';
    }
    if (!turnstile_verify_ready()) {
        return '<div class="alert alert-danger">Human verification secret is missing. Set TURNSTILE_SECRET in .env so siteverify can run.</div>';
    }
    $action = preg_replace('/[^a-zA-Z0-9_-]/', '', $action) ?? '';
    if ($action === '' || strlen($action) > 32) {
        $action = 'login';
    }
    $site = htmlspecialchars(turnstile_site_key(), ENT_QUOTES, 'UTF-8');
    $theme = in_array($theme, ['dark', 'light', 'auto'], true) ? $theme : 'auto';
    $actionAttr = htmlspecialchars($action, ENT_QUOTES, 'UTF-8');
    return '<div class="cf-turnstile" data-sitekey="' . $site . '" data-theme="' . $theme . '" data-action="' . $actionAttr . '"></div>';
}

function turnstile_script_tag(): void
{
    if (!turnstile_widget_ready()) {
        return;
    }
    echo '<script>(function(){try{var t=localStorage.getItem("ks_theme")==="dark"?"dark":"light";document.querySelectorAll(".cf-turnstile").forEach(function(el){el.setAttribute("data-theme",t);});}catch(e){}})();</script>' . "\n";
    echo '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>' . "\n";
    echo '<script>(function(){document.addEventListener("DOMContentLoaded",function(){document.querySelectorAll("form").forEach(function(form){form.addEventListener("submit",function(){form.dataset.turnstileSubmitted="1";});});});})();</script>';
}

/**
 * Canonical server-side siteverify (browser → this backend → Cloudflare).
 * Requires success === true, matching action, and an allowlisted hostname.
 */
function turnstile_verify(string $expectedAction, ?string &$error = null): bool
{
    $expectedAction = preg_replace('/[^a-zA-Z0-9_-]/', '', $expectedAction) ?? '';
    $allowedHosts = turnstile_allowed_hostnames();

    if (!turnstile_verify_ready() || $expectedAction === '' || !$allowedHosts) {
        $error = 'Human verification is not configured on this server.';
        return false;
    }

    $token = (string) ($_POST['cf-turnstile-response'] ?? '');
    if (!is_string($token) || $token === '' || strlen($token) > 2048) {
        $error = 'Please complete the human verification check.';
        return false;
    }

    // Always call Cloudflare siteverify — never trust the browser alone.
    $payload = http_build_query([
        'secret' => turnstile_secret_key(),
        'response' => $token,
        'remoteip' => portal_client_ip(),
    ], '', '&', PHP_QUERY_RFC3986);

    $raw = null;
    $httpOk = false;
    if (function_exists('curl_init')) {
        $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errno = curl_errno($ch);
        curl_close($ch);
        $httpOk = !$errno && $raw !== false && $status >= 200 && $status < 300;
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => $payload,
                'timeout' => 10,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents('https://challenges.cloudflare.com/turnstile/v0/siteverify', false, $ctx);
        $httpOk = $raw !== false;
    }

    if (!$httpOk || !is_string($raw)) {
        error_log('turnstile siteverify transport failure');
        $error = 'Could not verify the human check. Try again.';
        return false;
    }

    $result = json_decode($raw, true);
    if (!is_array($result)) {
        error_log('turnstile siteverify invalid JSON');
        $error = 'Human verification failed. Please try again.';
        return false;
    }

    $success = !empty($result['success']);
    $actionOk = isset($result['action']) && hash_equals($expectedAction, (string) $result['action']);
    $hostname = strtolower(trim((string) ($result['hostname'] ?? '')));
    $hostOk = $hostname !== '' && in_array($hostname, $allowedHosts, true);

    if (!$success || !$actionOk || !$hostOk) {
        $codes = isset($result['error-codes']) && is_array($result['error-codes'])
            ? implode(',', $result['error-codes'])
            : 'none';
        error_log('turnstile siteverify rejected action=' . $expectedAction . ' host=' . $hostname . ' codes=' . $codes);
        $error = 'Human verification failed. Please try again.';
        return false;
    }

    return true;
}

/**
 * Actions that still require Cloudflare Turnstile (critical / unauthenticated / high-impact).
 * Routine authenticated forms use CSRF only.
 */
function form_guard_requires_human(string $action): bool
{
    $action = preg_replace('/[^a-zA-Z0-9_-]/', '', $action) ?? '';
    static $critical = [
        'login',
        'leader-login',
        'scout-login',
        'issue-pin',
        'staff-access',
        'system-integrity',
        'finance-bank-account',
        'archive-scout',
    ];
    return in_array($action, $critical, true);
}

/**
 * Combined CSRF gate for POST forms. Turnstile only for critical actions
 * listed in form_guard_requires_human().
 */
function form_guard(string $expectedAction, ?string &$error = null): bool
{
    if (!csrf_verify()) {
        $error = 'This form was already submitted or expired. Please try again (do not double-click Save).';
        return false;
    }
    if (form_guard_requires_human($expectedAction) && !turnstile_verify($expectedAction, $error)) {
        return false;
    }
    return true;
}
