<?php
/**
 * Authentication for Kalutara Scouts Data Portal.
 * Staff: kalutar1_wdb.users (same accounts as Warrant DB).
 * Scout: kalutar1_info.scout registration number + hashed PIN.
 */

const WDB_LEADERS_URL = 'https://adm.kalutarascouts.lk';
const WDB_STAFF_ACCOUNT_URL = 'https://adm.kalutarascouts.lk/sign-in';
/** Base URL for Warrant DB media (leader photos, etc.). */
const WDB_MEDIA_BASE_URL = 'https://adm.kalutarascouts.lk';

/** Map WDB / legacy role strings to portal roles */
function normalize_user_role($role)
{
    $key = strtolower(trim((string) $role));
    $map = [
        'administrator' => 'administrator',
        'admin' => 'administrator',
        'operator' => 'operator',
        'officer' => 'operator',
        'manager' => 'operator',
        'editor' => 'operator',
        'viewer' => 'viewer',
        'guest' => 'viewer',
    ];
    return $map[$key] ?? $key;
}

function role_can_write($role)
{
    return in_array(normalize_user_role($role), ['administrator', 'operator'], true);
}

function role_is_admin($role)
{
    return normalize_user_role($role) === 'administrator';
}

function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function csrf_verify()
{
    $sent = (string) ($_POST['csrf_token'] ?? '');
    $session = (string) ($_SESSION['csrf_token'] ?? '');
    if ($sent === '' || $session === '' || !hash_equals($session, $sent)) {
        return false;
    }
    // Rotate after successful check to limit replay of captured tokens.
    unset($_SESSION['csrf_token']);
    csrf_token();
    return true;
}

/** Staff attempt against kalutar1_wdb.users */
/**
 * Re-check the signed-in staff member's Warrant DB password without changing the session.
 * Used for sensitive actions (e.g. editing district bank account details).
 */
function staff_verify_current_password(?mysqli $conn_wdb, string $password): bool
{
    $dummy = '$argon2id$v=19$m=65536,t=4,p=1$dGltZV9zYWZlX2R1bW15X3NhbHQ$dGltZV9zYWZlX2R1bW15X2hhc2hfZm9ydHljaGFycw';
    if (!$conn_wdb instanceof mysqli || $password === '' || mb_strlen($password) > 200) {
        password_verify($password !== '' ? $password : 'x', $dummy);
        return false;
    }
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $username = trim((string) ($_SESSION['username'] ?? ''));
    if ($userId <= 0 && $username === '') {
        password_verify($password, $dummy);
        return false;
    }
    if ($userId > 0) {
        $stmt = $conn_wdb->prepare('SELECT password_hash, is_active, activated_at FROM users WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $userId);
    } else {
        $stmt = $conn_wdb->prepare('SELECT password_hash, is_active, activated_at FROM users WHERE username = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('s', $username);
    }
    $stmt->execute();
    $stmt->bind_result($hash, $isActive, $activatedAt);
    $found = $stmt->fetch();
    $stmt->close();
    if (!$found || !is_string($hash) || $hash === '') {
        password_verify($password, $dummy);
        return false;
    }
    if (!(int) $isActive || $activatedAt === null || $activatedAt === '') {
        password_verify($password, $dummy);
        return false;
    }
    return password_verify($password, $hash);
}

function staff_attempt(mysqli $conn_wdb, string $username, string $password): bool
{
    $username = trim($username);
    if ($username === '' || $password === '') {
        return false;
    }

    $sql = 'SELECT id, username, password_hash, role, full_name, is_active, activated_at
            FROM users WHERE username = ? LIMIT 1';
    $stmt = $conn_wdb->prepare($sql);
    if (!$stmt) {
        error_log('staff_attempt prepare: ' . $conn_wdb->error);
        return false;
    }
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $stmt->bind_result($id, $dbUser, $hash, $role, $fullName, $isActive, $activatedAt);
    $found = $stmt->fetch();
    $stmt->close();

    // Timing-safe path when user missing
    $dummy = '$argon2id$v=19$m=65536,t=4,p=1$dGltZV9zYWZlX2R1bW15X3NhbHQ$dGltZV9zYWZlX2R1bW15X2hhc2hfZm9ydHljaGFycw';
    if (!$found || !is_string($hash) || $hash === '') {
        password_verify($password, $dummy);
        return false;
    }

    if (!(int) $isActive || $activatedAt === null || $activatedAt === '') {
        return false;
    }

    if (!password_verify($password, $hash)) {
        return false;
    }

    session_regenerate_id(true);
    unset($_SESSION['scout_id'], $_SESSION['scout_reg_no'], $_SESSION['scout_auth']);
    unset($_SESSION['login_via'], $_SESSION['person_id'], $_SESSION['leader_id'], $_SESSION['staff_leader_photo']);
    $_SESSION['user_id'] = (int) $id;
    $_SESSION['username'] = $dbUser !== '' ? $dbUser : $username;
    $_SESSION['user_role'] = normalize_user_role($role);
    $_SESSION['full_name'] = (string) $fullName;
    $_SESSION['auth_type'] = 'staff';
    $_SESSION['staff_photo'] = function_exists('fetch_staff_photo_path')
        ? fetch_staff_photo_path($conn_wdb, (int) $id)
        : '';
    $_SESSION['staff_photo_folder'] = 'profiles';
    unset($_SESSION['staff_graph_photo'], $_SESSION['staff_graph_checked']);
    $_SESSION['staff_email'] = function_exists('fetch_staff_email')
        ? fetch_staff_email($conn_wdb, (int) $id)
        : '';
    csrf_token();
    global $conn;
    unset($_SESSION['staff_access']);
    if (function_exists('staff_access_refresh')) {
        $access = staff_access_refresh();
        if (badge_secretary_login_blocked($access)) {
            badge_secretary_block_session();
            return false;
        }
    }
    if (isset($conn) && $conn instanceof mysqli && function_exists('log_portal_login')) {
        log_portal_login($conn, 'staff', (string) $_SESSION['username'], (int) $id, (string) $fullName);
    }
    return true;
}

function staff_sign_out()
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function require_login()
{
    if (!isset($_SESSION['user_id']) || ($_SESSION['auth_type'] ?? '') === 'scout') {
        header('Location: /pages/Login.php');
        exit();
    }
}

function require_staff()
{
    require_login();
    if (($_SESSION['auth_type'] ?? '') !== 'staff') {
        header('Location: /pages/Login.php');
        exit();
    }
    if (function_exists('staff_access') && badge_secretary_login_blocked(staff_access())) {
        badge_secretary_block_session();
        header('Location: /pages/Login.php');
        exit();
    }
    global $conn;
    if (isset($conn) && $conn instanceof mysqli && function_exists('ensure_portal_schema')) {
        ensure_portal_schema($conn);
    }
}

/** @deprecated use require_staff */
function require_non_guest()
{
    require_staff();
}

/**
 * @param mysqli|null $conn Unused (kept for call-site compatibility); roles come from session / WDB.
 * @param array $allowedAppRoles administrator|operator|viewer (aliases admin|officer accepted)
 */
function require_roles($conn, array $allowedAppRoles)
{
    require_staff();
    $role = normalize_user_role($_SESSION['user_role'] ?? '');
    $allowed = array_map('normalize_user_role', $allowedAppRoles);
    if (!in_array($role, $allowed, true)) {
        header('Location: /pages/unauthorized.php');
        exit();
    }
    return $role;
}

/**
 * Register scouts, issue PINs, catalogue, examiners, events: district level (administrators and
 * district officials) with a write role. See includes/access.php for the other access levels.
 */
function require_writer($conn = null)
{
    return require_district_writer($conn);
}

function require_admin($conn = null)
{
    return require_roles($conn, ['administrator']);
}

/* ---------- Scout PIN auth ---------- */

function scout_attempt(mysqli $conn, string $regNo, string $pin): bool
{
    $regNo = trim($regNo);
    $pin = trim($pin);
    if ($regNo === '' || $pin === '') {
        return false;
    }

    // Simple rate limit: 8 fails / 15 min per IP+reg
    $key = 'pin_fail_' . md5(($regNo) . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
    $bucket = $_SESSION[$key] ?? ['n' => 0, 't' => time()];
    if ((time() - (int) $bucket['t']) > 900) {
        $bucket = ['n' => 0, 't' => time()];
    }
    if ((int) $bucket['n'] >= 8) {
        return false;
    }

    // Accept current sc_RegNo or previous OLD_Reg_No (session always stores current reg).
    if (function_exists('column_exists') && column_exists($conn, 'scout', 'OLD_Reg_No')) {
        $sql = 'SELECT sc_Id, sc_RegNo, access_pin, sc_status, membership_status
                FROM scout WHERE sc_RegNo = ? OR (OLD_Reg_No IS NOT NULL AND OLD_Reg_No <> \'\' AND OLD_Reg_No = ?)
                LIMIT 1';
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            error_log('scout_attempt prepare: ' . $conn->error);
            return false;
        }
        $stmt->bind_param('ss', $regNo, $regNo);
    } else {
        $sql = 'SELECT sc_Id, sc_RegNo, access_pin, sc_status, membership_status
                FROM scout WHERE sc_RegNo = ? LIMIT 1';
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            error_log('scout_attempt prepare: ' . $conn->error);
            return false;
        }
        $stmt->bind_param('s', $regNo);
    }
    $stmt->execute();
    $stmt->bind_result($id, $dbReg, $hash, $status, $membership);
    $found = $stmt->fetch();
    $stmt->close();

    $dummy = '$2y$10$usesomesillystringforebgeakGresym9a.H2/8n.6n.6n.6n.';
    if (!$found || !is_string($hash) || $hash === '') {
        password_verify($pin, $dummy);
        $bucket['n']++;
        $bucket['t'] = time();
        $_SESSION[$key] = $bucket;
        return false;
    }

    if (!scout_profile_login_allowed((int) $status, (string) $membership)) {
        $bucket['n']++;
        $_SESSION[$key] = $bucket;
        return false;
    }

    if (!password_verify($pin, $hash)) {
        $bucket['n']++;
        $bucket['t'] = time();
        $_SESSION[$key] = $bucket;
        return false;
    }

    unset($_SESSION[$key]);
    session_regenerate_id(true);
    unset($_SESSION['user_id'], $_SESSION['user_role'], $_SESSION['username'], $_SESSION['full_name']);
    unset($_SESSION['login_via'], $_SESSION['person_id'], $_SESSION['leader_id'], $_SESSION['staff_leader_photo'], $_SESSION['staff_access']);
    $_SESSION['auth_type'] = 'scout';
    $_SESSION['scout_id'] = (int) $id;
    $_SESSION['scout_reg_no'] = $dbReg;
    csrf_token();
    if (function_exists('log_portal_login')) {
        log_portal_login($conn, 'scout', $dbReg, (int) $id, $dbReg);
    }
    return true;
}

/**
 * Active and aged-out scouts may open their profile.
 * Inactive, transferred, and left records stay closed until an administrator restores them.
 */
function scout_profile_login_allowed(int $status, string $membership): bool
{
    $membership = $membership !== '' ? $membership : 'active';
    if ($membership === 'aged_out') {
        return true;
    }
    return $membership === 'active' && $status === 1;
}

function require_scout()
{
    if (($_SESSION['auth_type'] ?? '') !== 'scout' || empty($_SESSION['scout_reg_no'])) {
        header('Location: /pages/ScoutLogin.php');
        exit();
    }
    global $conn;
    if (isset($conn) && $conn instanceof mysqli && function_exists('ensure_portal_schema')) {
        ensure_portal_schema($conn);
    }
}

function scout_sign_out()
{
    unset($_SESSION['scout_id'], $_SESSION['scout_reg_no'], $_SESSION['auth_type']);
    session_regenerate_id(true);
}

function issue_scout_pin(mysqli $conn, string $regNo, ?string $forcedPin = null): ?string
{
    $pin = $forcedPin;
    if ($pin === null || $pin === '') {
        $pin = (string) random_int(1000, 999999);
        $pin = str_pad($pin, 4, '0', STR_PAD_LEFT);
        if (strlen($pin) > 6) {
            $pin = substr($pin, -6);
        }
    }
    $hash = password_hash($pin, PASSWORD_DEFAULT);
    $by = current_username();
    $sql = 'UPDATE scout SET access_pin = ?, pin_issued_at = NOW(), pin_issued_by = ? WHERE sc_RegNo = ?';
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('sss', $hash, $by, $regNo);
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
        return null;
    }
    if (function_exists('log_scout_activity')) {
        log_scout_activity($conn, $regNo, 'pin.issue', 'Access PIN issued/reset');
    }
    return $pin;
}
