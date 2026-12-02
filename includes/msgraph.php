<?php
/**
 * Microsoft Graph client authenticated with an Entra application certificate
 * (OAuth client_credentials with a signed client assertion). No client secret and no SMTP.
 *
 * Used to load a signed-in staff member's Microsoft 365 profile picture by email address.
 *
 * Environment (see .env.example):
 *   MS_TENANT_ID, MS_CLIENT_ID          Entra tenant and application (client) id
 *   MS_CERT_PATH                        PEM certificate (public part) registered on the application
 *   MS_CERT_KEY_PATH                    PEM private key; defaults to MS_CERT_PATH for a combined PEM
 *   MS_CERT_KEY_PASSPHRASE              optional, when the private key is encrypted
 *   MS_PHOTO_CACHE_DIR                  optional cache folder (default: system temp folder)
 *
 * The PEM files must stay outside public_html. The application needs the
 * User.Read.All application permission (admin consent) to read profile pictures.
 */

const GRAPH_LOGIN_HOST = 'https://login.microsoftonline.com';
const GRAPH_API_BASE = 'https://graph.microsoft.com/v1.0';
const GRAPH_PHOTO_TTL = 86400;
const GRAPH_PHOTO_MISSING_TTL = 3600;
const GRAPH_PHOTO_ERROR_TTL = 600;

/**
 * @return array{tenant:string,client:string,cert:string,key:string,passphrase:string}
 */
function graph_config(): array
{
    $cert = portal_env('MS_CERT_PATH');
    $key = portal_env('MS_CERT_KEY_PATH');
    return [
        'tenant' => portal_env('MS_TENANT_ID'),
        'client' => portal_env('MS_CLIENT_ID'),
        'cert' => $cert,
        'key' => $key !== '' ? $key : $cert,
        'passphrase' => portal_env('MS_CERT_KEY_PASSPHRASE'),
    ];
}

function graph_enabled(): bool
{
    $c = graph_config();
    if ($c['tenant'] === '' || $c['client'] === '' || $c['cert'] === '') {
        return false;
    }
    if (!preg_match('/^[A-Za-z0-9.-]+$/', $c['tenant']) || !preg_match('/^[A-Fa-f0-9-]{36}$/', $c['client'])) {
        return false;
    }
    return is_file($c['cert']) && is_readable($c['cert']) && is_file($c['key']) && is_readable($c['key']);
}

function graph_log(string $message): void
{
    error_log('msgraph: ' . $message);
}

function graph_b64url(string $raw): string
{
    return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}

/** DER bytes of the first certificate in a PEM file. */
function graph_cert_der(string $pem): string
{
    if (!preg_match('/-----BEGIN CERTIFICATE-----(.+?)-----END CERTIFICATE-----/s', $pem, $m)) {
        return '';
    }
    $der = base64_decode((string) preg_replace('/\s+/', '', $m[1]), true);
    return $der === false ? '' : $der;
}

/** Signed JWT proving the application owns the registered certificate. */
function graph_client_assertion(array $cfg, string &$error = ''): string
{
    $certPem = (string) @file_get_contents($cfg['cert']);
    $der = graph_cert_der($certPem);
    if ($der === '') {
        $error = 'certificate file has no CERTIFICATE block';
        return '';
    }
    $keyPem = $cfg['key'] === $cfg['cert'] ? $certPem : (string) @file_get_contents($cfg['key']);
    $key = openssl_pkey_get_private($keyPem, $cfg['passphrase']);
    if ($key === false) {
        $error = 'private key could not be read';
        return '';
    }

    $now = time();
    $header = [
        'alg' => 'RS256',
        'typ' => 'JWT',
        'x5t' => graph_b64url(sha1($der, true)),
        'x5t#S256' => graph_b64url(hash('sha256', $der, true)),
    ];
    $payload = [
        'aud' => GRAPH_LOGIN_HOST . '/' . $cfg['tenant'] . '/oauth2/v2.0/token',
        'iss' => $cfg['client'],
        'sub' => $cfg['client'],
        'jti' => bin2hex(random_bytes(16)),
        'nbf' => $now - 30,
        'exp' => $now + 540,
    ];
    $signing = graph_b64url((string) json_encode($header)) . '.' . graph_b64url((string) json_encode($payload));
    $signature = '';
    if (!openssl_sign($signing, $signature, $key, OPENSSL_ALGO_SHA256)) {
        $error = 'signing failed';
        return '';
    }
    return $signing . '.' . graph_b64url($signature);
}

/**
 * Small HTTPS helper. Returns the response body; $status is 0 when the call could not be made.
 *
 * @param string[] $headers
 */
function graph_http(string $method, string $url, array $headers, ?string $body, int &$status): string
{
    $status = 0;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $opts);
        $out = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return is_string($out) ? $out : '';
    }

    $http = [
        'method' => $method,
        'header' => implode("\r\n", $headers),
        'timeout' => 6,
        'ignore_errors' => true,
    ];
    if ($body !== null) {
        $http['content'] = $body;
    }
    $out = @file_get_contents($url, false, stream_context_create(['http' => $http, 'ssl' => ['verify_peer' => true]]));
    if (isset($http_response_header[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', (string) $http_response_header[0], $m)) {
        $status = (int) $m[1];
    }
    return is_string($out) ? $out : '';
}

/** App-only access token for Microsoft Graph, or '' on failure. */
function graph_access_token(string &$error = ''): string
{
    if (!graph_enabled()) {
        $error = 'not configured';
        return '';
    }
    $cfg = graph_config();
    $assertion = graph_client_assertion($cfg, $error);
    if ($assertion === '') {
        return '';
    }
    $form = http_build_query([
        'client_id' => $cfg['client'],
        'scope' => 'https://graph.microsoft.com/.default',
        'grant_type' => 'client_credentials',
        'client_assertion_type' => 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer',
        'client_assertion' => $assertion,
    ]);
    $status = 0;
    $raw = graph_http(
        'POST',
        GRAPH_LOGIN_HOST . '/' . rawurlencode($cfg['tenant']) . '/oauth2/v2.0/token',
        ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
        $form,
        $status
    );
    $json = json_decode($raw, true);
    if ($status !== 200 || !is_array($json) || empty($json['access_token'])) {
        $code = is_array($json) ? (string) ($json['error'] ?? '') : '';
        $error = 'token request failed (HTTP ' . $status . ($code !== '' ? ', ' . $code : '') . ')';
        return '';
    }
    return (string) $json['access_token'];
}

/**
 * @return array{bytes:string,mime:string}|null
 */
function graph_image_from_bytes(string $bytes): ?array
{
    if ($bytes === '' || strlen($bytes) > 2 * 1024 * 1024) {
        return null;
    }
    $info = @getimagesizefromstring($bytes);
    $mime = is_array($info) ? (string) ($info['mime'] ?? '') : '';
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
        return null;
    }
    return ['bytes' => $bytes, 'mime' => $mime];
}

/**
 * Fetch the photo for a mailbox address.
 * $found is false when the user has no photo (or no matching user); $error is set on a call failure.
 *
 * @return array{bytes:string,mime:string}|null
 */
function graph_fetch_user_photo(string $email, bool &$found, string &$error = ''): ?array
{
    $found = false;
    $token = graph_access_token($error);
    if ($token === '') {
        return null;
    }
    $headers = ['Authorization: Bearer ' . $token, 'Accept: image/*'];

    $status = 0;
    $bytes = graph_http('GET', GRAPH_API_BASE . '/users/' . rawurlencode($email) . '/photo/$value', $headers, null, $status);
    if ($status === 200) {
        $img = graph_image_from_bytes($bytes);
        $found = $img !== null;
        return $img;
    }
    if ($status !== 404) {
        $error = 'photo request failed (HTTP ' . $status . ')';
        return null;
    }

    // The address may be a mail alias rather than the sign-in name: look the user up by mail.
    $filter = "mail eq '" . str_replace("'", "''", $email) . "'";
    $lookup = graph_http(
        'GET',
        GRAPH_API_BASE . '/users?$select=id&$top=1&$filter=' . rawurlencode($filter),
        ['Authorization: Bearer ' . $token, 'Accept: application/json'],
        null,
        $status
    );
    $data = json_decode($lookup, true);
    $id = ($status === 200 && is_array($data)) ? (string) ($data['value'][0]['id'] ?? '') : '';
    if ($id === '' || !preg_match('/^[A-Fa-f0-9-]{36}$/', $id)) {
        return null;
    }
    $bytes = graph_http('GET', GRAPH_API_BASE . '/users/' . $id . '/photo/$value', $headers, null, $status);
    if ($status === 200) {
        $img = graph_image_from_bytes($bytes);
        $found = $img !== null;
        return $img;
    }
    if ($status !== 404) {
        $error = 'photo request failed (HTTP ' . $status . ')';
    }
    return null;
}

function graph_cache_dir(): string
{
    $dir = portal_env('MS_PHOTO_CACHE_DIR');
    if ($dir === '') {
        $dir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'ks-graph-photos';
    }
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    return is_dir($dir) && is_writable($dir) ? $dir : '';
}

/**
 * Photo for an email address, cached on disk. Missing photos and failures are cached briefly
 * so a page load never repeats a slow or failing Graph call.
 *
 * @return array{bytes:string,mime:string}|null
 */
function graph_cached_photo(string $email): ?array
{
    $email = strtolower(trim($email));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !graph_enabled()) {
        return null;
    }
    $dir = graph_cache_dir();
    $base = $dir !== '' ? $dir . DIRECTORY_SEPARATOR . hash('sha256', $email) : '';

    if ($base !== '') {
        $photoFile = $base . '.img';
        $markFile = $base . '.mark';
        $stale = null;
        if (is_file($photoFile)) {
            $bytes = (string) @file_get_contents($photoFile);
            $img = graph_image_from_bytes($bytes);
            if ($img !== null) {
                if (time() - (int) @filemtime($photoFile) < (int) (portal_env('MS_PHOTO_TTL', (string) GRAPH_PHOTO_TTL))) {
                    return $img;
                }
                $stale = $img;
            }
        }
        if (is_file($markFile)) {
            $kind = trim((string) @file_get_contents($markFile));
            $ttl = $kind === 'missing' ? GRAPH_PHOTO_MISSING_TTL : GRAPH_PHOTO_ERROR_TTL;
            if (time() - (int) @filemtime($markFile) < $ttl) {
                return $stale;
            }
        }
    } else {
        $stale = null;
    }

    $found = false;
    $error = '';
    $img = graph_fetch_user_photo($email, $found, $error);

    if ($img !== null) {
        if ($base !== '') {
            @file_put_contents($base . '.img', $img['bytes'], LOCK_EX);
            @chmod($base . '.img', 0600);
            @unlink($base . '.mark');
        }
        return $img;
    }

    if ($error !== '') {
        graph_log($error);
    }
    if ($base !== '') {
        @file_put_contents($base . '.mark', $error === '' ? 'missing' : 'error', LOCK_EX);
        if ($error === '' && is_file($base . '.img')) {
            @unlink($base . '.img');
            return null;
        }
    }
    return $stale;
}

/** Email of a staff account in kalutar1_wdb.users (column checked defensively). */
function fetch_staff_email(mysqli $conn_wdb, int $userId): string
{
    if ($userId <= 0) {
        return '';
    }
    $users = wdb_column_map($conn_wdb, 'users');
    $emailCol = wdb_pick_column($users, ['email', 'email_address']);
    $idCol = wdb_pick_column($users, ['id']) ?? 'id';
    if (!$emailCol) {
        return '';
    }
    $stmt = @$conn_wdb->prepare("SELECT `$emailCol` AS email FROM `users` WHERE `$idCol` = ? LIMIT 1");
    if (!$stmt) {
        return '';
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $email = trim((string) ($row['email'] ?? ''));
    return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
}
