<?php
/**
 * Sign-in for warranted scout leaders: NIC as the user name, the warrant PIN as the password.
 *
 * This is the same credential the Leaders app (adm.kalutarascouts.lk) uses for its public
 * "NIC + PIN" profile page. The PIN lives in kalutar1_wdb.people.pin, sealed with AES-256-GCM
 * (prefix "enc1:", bound to "person:{id}"), see Kalutara Scout Warrant DB OwnerPinCipher. The
 * portal only reads it; PIN_ENCRYPTION_KEY in .env must be the same key as the Leaders app.
 *
 * A successful sign-in starts a staff session with the read-only `viewer` role and a negative
 * user id (-people.id) so it can never collide with a kalutar1_wdb.users account. What the
 * leader may see comes from includes/access.php (warrant record), exactly as for an email
 * sign-in.
 */

const LEADER_LOGIN_IP_LIMIT = 8;
const LEADER_LOGIN_IP_WINDOW = 900;
const LEADER_LOGIN_NIC_LIMIT = 8;
const LEADER_LOGIN_NIC_WINDOW = 3600;

function leader_nic_normalize(string $value): string
{
    $clean = preg_replace('/[^0-9VX]/', '', strtoupper($value));
    return is_string($clean) ? $clean : '';
}

function leader_nic_valid(string $value): bool
{
    $nic = leader_nic_normalize($value);
    return preg_match('/^\d{9}[VX]$/', $nic) === 1 || preg_match('/^\d{12}$/', $nic) === 1;
}

function leader_pin_normalize(string $value): string
{
    $clean = preg_replace('/\s+/', '', trim($value));
    return is_string($clean) ? $clean : '';
}

/** Four digits, or the older 8-character PIN with upper case, lower case and a digit. */
function leader_pin_valid(string $value): bool
{
    $value = leader_pin_normalize($value);
    if (preg_match('/^[0-9]{4}$/', $value) === 1) {
        return true;
    }
    return preg_match('/^[A-Za-z0-9]{8}$/', $value) === 1
        && preg_match('/[A-Z]/', $value) === 1
        && preg_match('/[a-z]/', $value) === 1
        && preg_match('/[0-9]/', $value) === 1;
}

/** The 32-byte PIN encryption key shared with the Leaders app, or null when not configured. */
function leader_pin_key(): ?string
{
    $encoded = portal_env('PIN_ENCRYPTION_KEY');
    if ($encoded === '') {
        return null;
    }
    $key = base64_decode($encoded, true);
    return ($key !== false && strlen($key) === 32) ? $key : null;
}

function leader_pin_is_sealed(string $stored): bool
{
    return str_starts_with($stored, 'enc1:');
}

function leader_pin_open(string $stored, string $aad, string $key): ?string
{
    if (!leader_pin_is_sealed($stored) || !function_exists('openssl_decrypt')) {
        return null;
    }
    $raw = base64_decode(substr($stored, 5), true);
    if ($raw === false || strlen($raw) < 29) {
        return null;
    }
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $aad);
    if (!is_string($plain)) {
        return null;
    }
    $plain = leader_pin_normalize($plain);
    return leader_pin_valid($plain) ? $plain : null;
}

/**
 * Whether the typed PIN matches the stored one.
 *
 * @param list<int> $warrantIds warrant ids of the person (older PINs were bound to the warrant)
 */
function leader_pin_matches(string $stored, string $pin, int $personId, array $warrantIds = []): bool
{
    $pin = leader_pin_normalize($pin);
    if ($stored === '' || !leader_pin_valid($pin)) {
        return false;
    }
    if (!leader_pin_is_sealed($stored)) {
        $plain = leader_pin_normalize($stored);
        return leader_pin_valid($plain) && hash_equals($plain, $pin);
    }
    $key = leader_pin_key();
    if ($key === null) {
        error_log('leader_pin_matches: PIN_ENCRYPTION_KEY is missing or not a base64 32-byte key');
        return false;
    }
    $plain = leader_pin_open($stored, 'person:' . $personId, $key);
    if ($plain !== null) {
        return hash_equals($plain, $pin);
    }
    foreach ($warrantIds as $wid) {
        $plain = leader_pin_open($stored, 'warrant:' . (int) $wid, $key);
        if ($plain !== null) {
            return hash_equals($plain, $pin);
        }
    }
    return false;
}

/* ---------- Attempt limiting (stored in kalutar1_info, so a new cookie does not reset it) ---------- */

function ensure_leader_login_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    @$conn->query(
        'CREATE TABLE IF NOT EXISTS `portal_login_attempts` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `bucket` CHAR(64) NOT NULL,
            `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `ix_bucket_time` (`bucket`, `attempted_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function leader_login_buckets(string $nic): array
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return [
        'ip' => hash('sha256', 'leader-ip|' . $ip),
        'nic' => hash('sha256', 'leader-nic|' . $nic),
    ];
}

function leader_login_count(mysqli $conn, string $bucket, int $window): int
{
    $stmt = @$conn->prepare('SELECT COUNT(*) FROM portal_login_attempts WHERE bucket = ? AND attempted_at > (NOW() - INTERVAL ? SECOND)');
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('si', $bucket, $window);
    $stmt->execute();
    $stmt->bind_result($n);
    $stmt->fetch();
    $stmt->close();
    return (int) $n;
}

function leader_login_blocked(mysqli $conn, string $nic): bool
{
    ensure_leader_login_schema($conn);
    $b = leader_login_buckets($nic);
    return leader_login_count($conn, $b['ip'], LEADER_LOGIN_IP_WINDOW) >= LEADER_LOGIN_IP_LIMIT
        || leader_login_count($conn, $b['nic'], LEADER_LOGIN_NIC_WINDOW) >= LEADER_LOGIN_NIC_LIMIT;
}

function leader_login_record_failure(mysqli $conn, string $nic): void
{
    ensure_leader_login_schema($conn);
    $b = leader_login_buckets($nic);
    $stmt = @$conn->prepare('INSERT INTO portal_login_attempts (bucket) VALUES (?), (?)');
    if ($stmt) {
        $stmt->bind_param('ss', $b['ip'], $b['nic']);
        $stmt->execute();
        $stmt->close();
    }
    @$conn->query('DELETE FROM portal_login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
}

function leader_login_clear(mysqli $conn, string $nic): void
{
    $b = leader_login_buckets($nic);
    $stmt = @$conn->prepare('DELETE FROM portal_login_attempts WHERE bucket = ?');
    if ($stmt) {
        $stmt->bind_param('s', $b['nic']);
        $stmt->execute();
        $stmt->close();
    }
}

/* ---------- Sign in ---------- */

/**
 * Check NIC + PIN against kalutar1_wdb and start the session.
 *
 * @return array{ok:bool,error:string}
 */
function leader_attempt(mysqli $conn, mysqli $conn_wdb, string $nicInput, string $pinInput): array
{
    $generic = 'The NIC and PIN do not match a warranted leader. Check them and try again.';
    $nic = leader_nic_normalize($nicInput);
    $pin = leader_pin_normalize($pinInput);
    if (!leader_nic_valid($nic)) {
        return ['ok' => false, 'error' => 'Enter your NIC as 9 digits followed by V or X, or as 12 digits.'];
    }
    if (!leader_pin_valid($pin)) {
        return ['ok' => false, 'error' => 'Enter the PIN given with your warrant.'];
    }
    if (leader_login_blocked($conn, $nic)) {
        return ['ok' => false, 'error' => 'Too many attempts. Please wait a while and try again.'];
    }

    $stmt = @$conn_wdb->prepare(
        'SELECT p.id, p.full_name, p.email, p.pin, l.id AS leader_id, l.is_active
         FROM people p
         JOIN leaders l ON l.person_id = p.id
         WHERE p.nic = ?
         ORDER BY l.is_active DESC, l.id DESC
         LIMIT 1'
    );
    if (!$stmt) {
        error_log('leader_attempt prepare: ' . $conn_wdb->error);
        return ['ok' => false, 'error' => 'Sign in is not available right now. Try again later.'];
    }
    $stmt->bind_param('s', $nic);
    $stmt->execute();
    $person = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$person) {
        leader_login_record_failure($conn, $nic);
        return ['ok' => false, 'error' => $generic];
    }
    $personId = (int) $person['id'];
    $leaderId = (int) $person['leader_id'];

    $warrantIds = [];
    $wres = @$conn_wdb->query('SELECT id FROM warrants WHERE leader_id = ' . $leaderId);
    while ($wres && ($w = $wres->fetch_row())) {
        $warrantIds[] = (int) $w[0];
    }
    if ($wres) {
        $wres->free();
    }

    if (!leader_pin_matches((string) ($person['pin'] ?? ''), $pin, $personId, $warrantIds)) {
        leader_login_record_failure($conn, $nic);
        return ['ok' => false, 'error' => $generic];
    }

    // The PIN is right; now require a current warrant.
    $okWarrant = false;
    if ((int) $person['is_active'] === 1) {
        $wst = @$conn_wdb->prepare("SELECT 1 FROM warrants WHERE leader_id = ? AND status = 'active' AND valid_until >= CURDATE() LIMIT 1");
        if ($wst) {
            $wst->bind_param('i', $leaderId);
            $wst->execute();
            $wst->store_result();
            $okWarrant = $wst->num_rows > 0;
            $wst->close();
        }
    }
    if (!$okWarrant) {
        return ['ok' => false, 'error' => 'Your warrant is not active, so you cannot sign in. Contact ADC Admin.'];
    }

    leader_login_clear($conn, $nic);
    leader_start_session($conn, $conn_wdb, $person, $nic);
    if (!isset($_SESSION['user_id']) && !empty($_SESSION['login_notice'])) {
        $notice = (string) $_SESSION['login_notice'];
        unset($_SESSION['login_notice']);
        return ['ok' => false, 'error' => $notice];
    }
    return ['ok' => true, 'error' => ''];
}

/** @param array<string,mixed> $person */
function leader_start_session(mysqli $conn, mysqli $conn_wdb, array $person, string $nic): void
{
    $personId = (int) $person['id'];
    $leaderId = (int) $person['leader_id'];
    $fullName = trim((string) $person['full_name']);

    session_regenerate_id(true);
    unset($_SESSION['scout_id'], $_SESSION['scout_reg_no'], $_SESSION['scout_auth']);
    $_SESSION['auth_type'] = 'staff';
    $_SESSION['login_via'] = 'nic';
    $_SESSION['user_id'] = -$personId;
    $_SESSION['person_id'] = $personId;
    $_SESSION['leader_id'] = $leaderId;
    $_SESSION['user_role'] = 'viewer';
    $_SESSION['full_name'] = $fullName;
    // actor_name columns are 60 characters: name plus the last four characters of the NIC.
    $_SESSION['username'] = mb_substr($fullName, 0, 46) . ' [' . substr($nic, -4) . ']';
    $_SESSION['staff_email'] = filter_var((string) ($person['email'] ?? ''), FILTER_VALIDATE_EMAIL) ? (string) $person['email'] : '';
    $_SESSION['staff_photo'] = '';
    $_SESSION['staff_photo_folder'] = 'profiles';
    $_SESSION['staff_leader_photo'] = function_exists('fetch_wdb_leader_photo_path')
        ? fetch_wdb_leader_photo_path($conn_wdb, $leaderId)
        : '';
    unset($_SESSION['staff_graph_photo'], $_SESSION['staff_graph_checked'], $_SESSION['staff_access']);
    csrf_token();
    if (function_exists('staff_access_refresh')) {
        $access = staff_access_refresh();
        if (function_exists('badge_secretary_login_blocked') && badge_secretary_login_blocked($access)) {
            badge_secretary_block_session();
            return;
        }
    }
    if (function_exists('log_portal_login')) {
        log_portal_login($conn, 'staff', (string) $_SESSION['username'], null, $fullName);
    }
}
