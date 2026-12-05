<?php
/**
 * Staff access levels (what a signed-in staff member may see and do).
 *
 *   district         Administrators and district officials. See every scout, the full dashboard
 *                    and all administration. Write access still follows the WDB role.
 *   badge_secretary  Sees every scout's progress, proficiency and award details and may edit them.
 *   leader           Scout leader. Sees only scouts of their own scout group and section, may mark
 *                    event attendance for those scouts, and has a dashboard for their own group.
 *                    Leaders can never edit awards or proficiencies.
 *   none             Signed in, but not linked to a leader or district post. No scout data.
 *
 * The level is worked out from the Warrant/Leaders database (kalutar1_wdb), matched by the staff
 * member's email address:
 *   - WDB administrators are always `district` and see every scout. A section or group on their
 *     own warrant / leader record is ignored for filtering.
 *   - a current district appointment (district_posts) or a district-level warrant post -> `district`
 *   - a district post or warrant post named "Badge Secretary" -> `badge_secretary`
 *   - an active leader record -> `leader` (group = leader/warrant scout group, section = leader section)
 * An administrator can override this per staff account in Staff access (portal_staff_access, in
 * kalutar1_info). That table is portal data; kalutar1_wdb is only ever read. An override cannot
 * lower a WDB administrator.
 */

const ACCESS_DISTRICT = 'district';
const ACCESS_BADGE_SECRETARY = 'badge_secretary';
const ACCESS_LEADER = 'leader';
const ACCESS_NONE = 'none';
const ACCESS_CACHE_SECONDS = 300;

/** @return array<string,string> */
function access_level_labels(): array
{
    return [
        ACCESS_DISTRICT => 'District official / admin (all data)',
        ACCESS_BADGE_SECRETARY => 'Badge Secretary (all progress, can edit)',
        ACCESS_LEADER => 'Scout leader (own group and section)',
        ACCESS_NONE => 'No scout access',
    ];
}

function access_level_label(string $level): string
{
    return access_level_labels()[$level] ?? $level;
}

function ensure_access_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    @$conn->query(
        'CREATE TABLE IF NOT EXISTS `portal_staff_access` (
            `wdb_user_id` INT UNSIGNED NOT NULL,
            `access_level` VARCHAR(20) NOT NULL,
            `wdb_group_id` INT UNSIGNED NULL DEFAULT NULL,
            `section_name` VARCHAR(40) NULL DEFAULT NULL,
            `note` VARCHAR(200) NULL DEFAULT NULL,
            `updated_by` VARCHAR(60) NULL DEFAULT NULL,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`wdb_user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

/** Section code (SU/SI/CU/SC/RO) for a name such as "Cub Scouts" or "Junior Scout"; '' when unknown. */
function access_section_code(string $name, string $code = ''): string
{
    $code = strtoupper(trim($code));
    if ($code !== '' && in_array($code, scout_section_codes(), true)) {
        return $code;
    }
    $name = trim($name);
    if ($name === '') {
        return '';
    }
    $variants = [
        $name,
        preg_replace('/\s*scouts?$/i', '', $name),
        preg_replace('/s$/i', '', $name),
    ];
    foreach ($variants as $v) {
        $c = scout_section_code_from_name((string) $v);
        if ($c !== '') {
            return $c;
        }
    }
    return '';
}

/** Whether a post name denotes the Badge Secretary. */
function access_post_is_badge_secretary(string $name): bool
{
    return (bool) preg_match('/badge\s*secretary|proficiency\s*badge\s*secretary/i', $name);
}

/** Whether a warrant appointment post name is a district-level post. */
function access_warrant_post_is_district(string $name): bool
{
    return (bool) preg_match('/\bdistrict\b/i', $name);
}

/**
 * Classify a leader from raw WDB rows. Pure function (no database access) so it can be tested.
 *
 * @param list<array<string,mixed>> $rows rows with keys leader_id, scout_group_id, group_name, section_code,
 *        section_name, warrant_group_id, warrant_group_name, warrant_post, district_post
 * @return array{level:string,leader_id:int,group_ids:list<int>,group_names:list<string>,section_code:string,section_name:string,posts:list<string>}
 */
function access_classify_leader_rows(array $rows): array
{
    $out = [
        'level' => ACCESS_NONE,
        'leader_id' => 0,
        'group_ids' => [],
        'group_names' => [],
        'section_code' => '',
        'section_name' => '',
        'posts' => [],
    ];
    if (!$rows) {
        return $out;
    }
    $isDistrict = false;
    $isBadge = false;
    foreach ($rows as $r) {
        $out['leader_id'] = (int) ($r['leader_id'] ?? 0);
        if ($out['section_code'] === '') {
            $out['section_code'] = access_section_code((string) ($r['section_name'] ?? ''), (string) ($r['section_code'] ?? ''));
            $out['section_name'] = (string) ($r['section_name'] ?? '');
        }
        foreach (['scout_group_id' => 'group_name', 'warrant_group_id' => 'warrant_group_name'] as $idKey => $nameKey) {
            $gid = (int) ($r[$idKey] ?? 0);
            if ($gid > 0 && !in_array($gid, $out['group_ids'], true)) {
                $out['group_ids'][] = $gid;
            }
            $gname = trim((string) ($r[$nameKey] ?? ''));
            if ($gname !== '' && !in_array($gname, $out['group_names'], true)) {
                $out['group_names'][] = $gname;
            }
        }
        $district = trim((string) ($r['district_post'] ?? ''));
        $warrant = trim((string) ($r['warrant_post'] ?? ''));
        if ($district !== '') {
            $out['posts'][] = $district;
            if (access_post_is_badge_secretary($district)) {
                $isBadge = true;
            } else {
                $isDistrict = true;
            }
        }
        if ($warrant !== '') {
            $out['posts'][] = $warrant;
            if (access_post_is_badge_secretary($warrant)) {
                $isBadge = true;
            } elseif (access_warrant_post_is_district($warrant)) {
                $isDistrict = true;
            }
        }
    }
    $out['posts'] = array_values(array_unique($out['posts']));
    $out['level'] = $isDistrict ? ACCESS_DISTRICT : ($isBadge ? ACCESS_BADGE_SECRETARY : ACCESS_LEADER);
    return $out;
}

/**
 * Look the staff member up in the Warrant/Leaders database (read only), by email address or,
 * for a NIC + PIN sign-in, by people.id.
 */
function access_lookup_leader(mysqli $conn_wdb, string $email, int $personId = 0): array
{
    $email = trim($email);
    if ($email === '' && $personId <= 0) {
        return access_classify_leader_rows([]);
    }
    $sql = "SELECT l.id AS leader_id, l.scout_group_id, g.name AS group_name,
                   ss.code AS section_code, ss.name AS section_name,
                   w.scout_group_id AS warrant_group_id, wg.name AS warrant_group_name,
                   ap.name AS warrant_post, dp.name AS district_post
            FROM people p
            JOIN leaders l ON l.person_id = p.id AND l.is_active = 1
            LEFT JOIN scout_sections ss ON ss.id = l.section_id
            LEFT JOIN scout_groups g ON g.id = l.scout_group_id
            LEFT JOIN warrants w ON w.leader_id = l.id AND w.status = 'active' AND w.valid_until >= CURDATE()
            LEFT JOIN scout_groups wg ON wg.id = w.scout_group_id
            LEFT JOIN appointment_posts ap ON ap.id = w.appointment_post_id
            LEFT JOIN leader_district_appointments lda ON lda.leader_id = l.id AND lda.retired_on IS NULL
            LEFT JOIN district_posts dp ON dp.id = lda.district_post_id
            WHERE " . ($personId > 0 ? 'p.id = ?' : 'LOWER(p.email) = LOWER(?)');
    $stmt = @$conn_wdb->prepare($sql);
    if (!$stmt) {
        error_log('access_lookup_leader: ' . $conn_wdb->error);
        return access_classify_leader_rows([]);
    }
    if ($personId > 0) {
        $stmt->bind_param('i', $personId);
    } else {
        $stmt->bind_param('s', $email);
    }
    $stmt->execute();
    $rows = [];
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    $stmt->close();
    return access_classify_leader_rows($rows);
}

/** @return ?array<string,mixed> */
function access_fetch_override(mysqli $conn, int $userId): ?array
{
    ensure_access_schema($conn);
    $stmt = @$conn->prepare('SELECT * FROM portal_staff_access WHERE wdb_user_id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

/**
 * Drop group / section scope from a district-level result so a warrant section never filters data.
 *
 * @param array<string,mixed> $result
 * @return array<string,mixed>
 */
function access_clear_leader_scope(array $result): array
{
    $result['group_ids'] = [];
    $result['group_names'] = [];
    $result['section_code'] = '';
    $result['section_name'] = '';
    return $result;
}

/**
 * Work out the effective access of a staff account.
 *
 * @return array{level:string,source:string,leader_id:int,group_ids:list<int>,group_names:list<string>,section_code:string,section_name:string,posts:list<string>,computed_at:int}
 */
function resolve_staff_access(mysqli $conn, mysqli $conn_wdb, int $userId, string $role, string $email, int $personId = 0): array
{
    $found = access_lookup_leader($conn_wdb, $email, $personId);
    $result = $found + ['source' => 'wdb', 'computed_at' => time()];

    if (role_is_admin($role)) {
        // Administrators always see the whole district. Ignore group/section on their leader record.
        $result['level'] = ACCESS_DISTRICT;
        $result['source'] = 'administrator';
        return access_clear_leader_scope($result);
    }

    $override = access_fetch_override($conn, $userId);
    if ($override) {
        $level = (string) ($override['access_level'] ?? '');
        if (isset(access_level_labels()[$level])) {
            $result['level'] = $level;
            $result['source'] = 'override';
            if ($level === ACCESS_DISTRICT || $level === ACCESS_BADGE_SECRETARY) {
                return access_clear_leader_scope($result);
            }
            $gid = (int) ($override['wdb_group_id'] ?? 0);
            if ($gid > 0) {
                $result['group_ids'] = [$gid];
                $result['group_names'] = [];
                $name = function_exists('wdb_group_name') ? wdb_group_name($conn_wdb, $gid) : '';
                if ($name !== '') {
                    $result['group_names'] = [$name];
                }
            }
            $sec = trim((string) ($override['section_name'] ?? ''));
            if ($sec !== '') {
                $result['section_name'] = $sec;
                $result['section_code'] = access_section_code($sec);
            }
        }
    }

    // District officials (from warrant posts) also ignore any section on a group warrant.
    if (($result['level'] ?? '') === ACCESS_DISTRICT || ($result['level'] ?? '') === ACCESS_BADGE_SECRETARY) {
        return access_clear_leader_scope($result);
    }
    return $result;
}

/** Work out access and store it in the session (called at sign-in). */
function staff_access_refresh(): array
{
    global $conn, $conn_wdb;
    $role = normalize_user_role($_SESSION['user_role'] ?? '');
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $nicLogin = ($_SESSION['login_via'] ?? '') === 'nic' && (int) ($_SESSION['person_id'] ?? 0) > 0;
    if (!($conn instanceof mysqli) || !($conn_wdb instanceof mysqli) || ($userId <= 0 && !$nicLogin)) {
        return ['level' => ACCESS_NONE, 'source' => 'none', 'leader_id' => 0, 'group_ids' => [], 'group_names' => [],
            'section_code' => '', 'section_name' => '', 'posts' => [], 'computed_at' => time()];
    }
    if ($nicLogin) {
        // NIC + PIN sign-in: match a staff account by email when there is one, so a WDB
        // administrator who also holds a section warrant still gets full district access.
        $personId = (int) $_SESSION['person_id'];
        $email = trim((string) ($_SESSION['staff_email'] ?? ''));
        $overrideUser = 0;
        $linkedRole = 'viewer';
        if ($email !== '') {
            $ustmt = @$conn_wdb->prepare('SELECT id, role FROM users WHERE LOWER(email) = LOWER(?) ORDER BY is_active DESC LIMIT 1');
            if ($ustmt) {
                $ustmt->bind_param('s', $email);
                $ustmt->execute();
                $ustmt->bind_result($uid, $urow);
                if ($ustmt->fetch()) {
                    $overrideUser = (int) $uid;
                    $linkedRole = normalize_user_role((string) $urow);
                    if (role_is_admin($linkedRole)) {
                        $_SESSION['user_role'] = 'administrator';
                    } elseif (in_array($linkedRole, ['operator', 'viewer'], true)) {
                        $_SESSION['user_role'] = $linkedRole;
                    }
                }
                $ustmt->close();
            }
        }
        $access = resolve_staff_access($conn, $conn_wdb, $overrideUser, $linkedRole, $email, $personId);
        $_SESSION['staff_access'] = $access;
        return $access;
    }
    $email = trim((string) ($_SESSION['staff_email'] ?? ''));
    if ($email === '' && function_exists('fetch_staff_email')) {
        $email = fetch_staff_email($conn_wdb, $userId);
        $_SESSION['staff_email'] = $email;
    }
    $access = resolve_staff_access($conn, $conn_wdb, $userId, $role, $email);
    $_SESSION['staff_access'] = $access;
    return $access;
}

/** Effective access of the signed-in staff member (cached in the session for a few minutes). */
function staff_access(): array
{
    if (($_SESSION['auth_type'] ?? '') !== 'staff') {
        return ['level' => ACCESS_NONE, 'source' => 'none', 'leader_id' => 0, 'group_ids' => [], 'group_names' => [],
            'section_code' => '', 'section_name' => '', 'posts' => [], 'computed_at' => 0];
    }
    $cached = $_SESSION['staff_access'] ?? null;
    if (is_array($cached) && isset($cached['level']) && (time() - (int) ($cached['computed_at'] ?? 0)) < ACCESS_CACHE_SECONDS) {
        return $cached;
    }
    return staff_access_refresh();
}

function access_level(): string
{
    return (string) staff_access()['level'];
}

/** True when the signed-in WDB role is administrator (full district, no section filter). */
function access_is_portal_admin(): bool
{
    return function_exists('role_is_admin') && role_is_admin(app_role());
}

function access_is_district(): bool
{
    return access_is_portal_admin() || access_level() === ACCESS_DISTRICT;
}

function access_is_badge_secretary(): bool
{
    return !access_is_portal_admin() && access_level() === ACCESS_BADGE_SECRETARY;
}

function access_is_leader(): bool
{
    return !access_is_portal_admin() && access_level() === ACCESS_LEADER;
}

/** Administrators, district officials and the Badge Secretary see every scout (no section filter). */
function access_sees_all_scouts(): bool
{
    return access_is_portal_admin()
        || in_array(access_level(), [ACCESS_DISTRICT, ACCESS_BADGE_SECRETARY], true);
}

/** Register / edit scouts, issue PINs, manage catalogue, examiners and events: district level with a write role. */
function access_can_manage(): bool
{
    return access_is_district() && (access_is_portal_admin() || role_can_write(app_role()));
}

/** Record or change awards and proficiencies: Badge Secretary, or district level with a write role. */
function access_can_edit_progress(): bool
{
    return access_is_badge_secretary() || access_can_manage();
}

/** Mark event attendance: leaders (own scouts only) and district level with a write role. */
function access_can_mark_attendance(): bool
{
    return access_is_leader() || access_can_manage();
}

/** Open the Events list (leaders read it to pick an event to mark). */
function access_can_view_events(): bool
{
    return access_can_mark_attendance();
}

/** Any scout visibility at all. */
function access_can_view_scouts(): bool
{
    return access_level() !== ACCESS_NONE;
}

/** Whether the person may remove a badge or award from an examiner's allowed list. */
function access_can_remove_examiner_link(): bool
{
    return role_is_admin(app_role());
}

/** Scout section values (as stored) that belong to the leader's section. */
function access_section_values(): array
{
    global $conn;
    $code = (string) (staff_access()['section_code'] ?? '');
    if ($code === '') {
        return [];
    }
    $values = [];
    foreach (scout_section_catalog() as $s) {
        if ($s['code'] === $code) {
            $values[] = $s['name'];
        }
    }
    $values[] = scout_section_name_from_code($code);
    if ($conn instanceof mysqli) {
        $res = @$conn->query('SELECT DISTINCT sc_Section FROM scout WHERE sc_Section IS NOT NULL AND sc_Section <> \'\'');
        while ($res && ($row = $res->fetch_row())) {
            $v = (string) $row[0];
            if (scout_section_code_from_name($v) === $code || access_section_code($v) === $code) {
                $values[] = $v;
            }
        }
        if ($res) {
            $res->free();
        }
    }
    return array_values(array_unique($values));
}

/**
 * SQL condition (no leading AND) limiting `scout` rows to what the signed-in person may see.
 *
 * @param string $alias   table alias for `scout`, with or without a trailing dot
 * @param bool   $withSection leaders: also restrict to their own section (false = whole group, used for the dashboard)
 */
function access_scout_scope_sql(string $alias = '', bool $withSection = true): string
{
    global $conn;
    $a = $alias !== '' ? rtrim($alias, '.') . '.' : '';
    // Administrators and district / Badge Secretary accounts always see every scout.
    // A section on the admin's own warrant must never restrict the dashboard or lists.
    if (access_sees_all_scouts()) {
        return '1=1';
    }
    $acc = staff_access();
    if ($acc['level'] !== ACCESS_LEADER || !($conn instanceof mysqli)) {
        return '0=1';
    }
    $ids = array_values(array_filter(array_map('intval', $acc['group_ids'] ?? []), static fn ($v) => $v > 0));
    $names = [];
    foreach ($acc['group_names'] ?? [] as $n) {
        $n = trim((string) $n);
        if ($n !== '') {
            $names[] = "'" . $conn->real_escape_string($n) . "'";
        }
    }
    if (!$ids && !$names) {
        return '0=1';
    }
    $hasGroupId = column_exists($conn, 'scout', 'wdb_group_id');
    $group = [];
    if ($ids && $hasGroupId) {
        $group[] = "{$a}wdb_group_id IN (" . implode(',', $ids) . ')';
    }
    if ($names) {
        $nameList = implode(',', $names);
        $group[] = $hasGroupId
            ? "(COALESCE({$a}wdb_group_id,0)=0 AND {$a}sc_Group IN ($nameList))"
            : "{$a}sc_Group IN ($nameList)";
    }
    if (!$group) {
        return '0=1';
    }
    $sql = '(' . implode(' OR ', $group) . ')';
    if ($withSection) {
        $code = (string) ($acc['section_code'] ?? '');
        if ($code !== '') {
            $vals = access_section_values();
            if ($vals) {
                $quoted = array_map(static fn ($v) => "'" . $conn->real_escape_string($v) . "'", $vals);
                $sql .= " AND {$a}sc_Section IN (" . implode(',', $quoted) . ')';
            }
        }
    }
    return '(' . $sql . ')';
}

/** True when the scout registration number is inside the signed-in person's scope. */
function access_reg_in_scope(mysqli $conn, string $reg, bool $withSection = true): bool
{
    $reg = trim($reg);
    if ($reg === '') {
        return false;
    }
    $scope = access_scout_scope_sql('s', $withSection);
    if ($scope === '0=1') {
        return false;
    }
    $stmt = $conn->prepare("SELECT 1 FROM scout s WHERE s.sc_RegNo = ? AND $scope LIMIT 1");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('s', $reg);
    $stmt->execute();
    $stmt->store_result();
    $ok = $stmt->num_rows > 0;
    $stmt->close();
    return $ok;
}

/** Short description of what the signed-in person can see, for banners. */
function access_scope_description(): string
{
    if (access_sees_all_scouts()) {
        return access_is_badge_secretary()
            ? 'All scouts (progress, proficiency and awards)'
            : 'All scouts in the district';
    }
    $acc = staff_access();
    if ($acc['level'] === ACCESS_LEADER) {
        $group = $acc['group_names'] ? implode(', ', $acc['group_names']) : 'your scout group';
        $section = $acc['section_name'] !== '' ? $acc['section_name'] : '';
        return $group . ($section !== '' ? ' · ' . $section . ' section' : '');
    }
    return 'No scout data';
}

/* ---------- Page guards ---------- */

function access_deny(): void
{
    header('Location: /pages/unauthorized.php');
    exit();
}

/** Any signed-in staff member with at least some scout visibility. */
function require_scout_viewer(): void
{
    require_staff();
    if (!access_can_view_scouts()) {
        access_deny();
    }
}

/** District-level staff with a write role (register scouts, PINs, catalogue, examiners, events). */
function require_district_writer($conn = null): string
{
    $role = require_roles($conn, ['administrator', 'operator']);
    if (!access_is_district()) {
        access_deny();
    }
    return $role;
}

/** Badge Secretary, or district-level staff with a write role. */
function require_progress_editor(): void
{
    require_staff();
    if (!access_can_edit_progress()) {
        access_deny();
    }
}

/** Leaders and district-level writers (event attendance). */
function require_attendance_marker(): void
{
    require_staff();
    if (!access_can_mark_attendance()) {
        access_deny();
    }
}
