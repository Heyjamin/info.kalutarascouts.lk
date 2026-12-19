<?php
/**
 * Shared helpers for Kalutara Scouts Data Portal (youth data in kalutar1_info).
 * Requires config.php ($conn, $conn_wdb) and includes/auth.php.
 */

function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Uppercase a name or address for display and for values saved from forms. */
function upper_text($value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '';
    }
    return mb_strtoupper($value, 'UTF-8');
}

function h_upper($value): string
{
    return h(upper_text($value));
}

function current_username()
{
    $name = trim((string) ($_SESSION['username'] ?? ''));
    return $name !== '' ? $name : 'system';
}

function app_role($conn = null)
{
    return normalize_user_role($_SESSION['user_role'] ?? '');
}

function flash_set($type, $message)
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_pull()
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function render_flash(?array $flash)
{
    if (!$flash) {
        return;
    }
    $raw = strtolower(trim((string) ($flash['type'] ?? 'danger')));
    $map = [
        'success' => 'success',
        'warning' => 'warning',
        'warn' => 'warning',
        'info' => 'info',
        'danger' => 'danger',
        'error' => 'danger',
    ];
    $type = $map[$raw] ?? 'danger';
    echo '<div class="alert alert-' . $type . '" role="alert">' . h($flash['message']) . '</div>';
}

/**
 * Consistent finance module error banner (works with js/finance-forms.js).
 */
function render_finance_error(string $error, string $id = 'finance-form-alert'): void
{
    $has = trim($error) !== '';
    echo '<div id="' . h($id) . '" class="alert alert-danger finance-form-alert" role="alert"'
        . ($has ? ' data-server-error="1"' : ' hidden') . '>'
        . ($has ? h($error) : '')
        . '</div>';
}

/**
 * Friendly banner when the user can view a page but not perform actions.
 */
function render_finance_capability_notice(bool $canAct, string $facilityLabel, string $hint = ''): void
{
    if ($canAct) {
        return;
    }
    $msg = 'View only — you need “' . $facilityLabel . '” on Staff access (ask an administrator).';
    if (trim($hint) !== '') {
        $msg .= ' ' . trim($hint);
    }
    echo '<div class="alert alert-info finance-capability-notice" role="status">' . h($msg) . '</div>';
}

/**
 * Empty-state row helper for finance/shop tables (before DataTables init).
 *
 * @param list<string> $columns First cell gets colspan of count($columns) when $colspanAll is true.
 */
function render_finance_empty_row(int $colspan, string $message, string $actionHref = '', string $actionLabel = ''): void
{
    echo '<tr class="finance-empty-row"><td colspan="' . (int) $colspan . '">';
    echo '<div class="finance-empty">' . h($message);
    if ($actionHref !== '' && $actionLabel !== '') {
        echo ' <a href="' . h($actionHref) . '">' . h($actionLabel) . '</a>';
    }
    echo '</div></td></tr>';
}

function valid_phone($value)
{
    $v = trim((string) $value);
    if ($v === '') {
        return true;
    }
    return (bool) preg_match('/^\+?\d{9,11}$/', $v);
}

function valid_date($value)
{
    if ($value === '' || $value === null) {
        return true;
    }
    $d = DateTime::createFromFormat('Y-m-d', (string) $value);
    return $d && $d->format('Y-m-d') === $value;
}

function fmt_date($value)
{
    $value = (string) $value;
    if ($value === '' || strpos($value, '0000') === 0) {
        return '';
    }
    $ts = strtotime($value);
    return $ts ? date('d-m-Y', $ts) : '';
}

function date_input_value($value)
{
    $value = (string) $value;
    return ($value === '' || strpos($value, '0000') === 0) ? '' : $value;
}

/** Age string at a completion date: "Y Years M Months D Days" */
function age_at_date(?string $dob, ?string $onDate): string
{
    if (!$dob || !$onDate || strpos($dob, '0000') === 0) {
        return '';
    }
    try {
        $from = new DateTime($dob);
        $to = new DateTime($onDate);
        if ($to < $from) {
            return '';
        }
        $diff = $from->diff($to);
        return $diff->y . ' Years ' . $diff->m . ' Months ' . $diff->d . ' Days';
    } catch (Throwable $e) {
        return '';
    }
}

/**
 * Active Scout groups from Warrant DB (read-only).
 * @return list<array{id:int,reg:string,name:string,school:string}>
 */
function fetch_wdb_groups(mysqli $conn_wdb, bool $activeOnly = true)
{
    $groups = [];
    $sql = 'SELECT id, registration_number, name, school_or_institute
            FROM scout_groups';
    if ($activeOnly) {
        $sql .= ' WHERE is_active = 1';
    }
    $sql .= ' ORDER BY name';
    $res = $conn_wdb->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $name = (string) $row['name'];
            $groups[] = [
                'id' => (int) $row['id'],
                'reg' => (string) $row['registration_number'],
                'name' => $name,
                'school' => (string) $row['school_or_institute'],
                'group_no' => group_number_from_name($name),
            ];
        }
        $res->free();
    }
    return $groups;
}

/** Display label: "12th Kalutara - C. W. W. Kannangara Central College" */
function wdb_group_option_label(array $group): string
{
    $name = trim((string) ($group['name'] ?? ''));
    $school = trim((string) ($group['school'] ?? ''));
    if ($name !== '' && $school !== '') {
        return $name . ' - ' . $school;
    }
    return $name !== '' ? $name : $school;
}

/** Resolve WDB group id → name (empty if missing) */
function wdb_group_name(mysqli $conn_wdb, $groupId): string
{
    $group = fetch_wdb_group($conn_wdb, (int) $groupId);
    return $group ? (string) ($group['name'] ?? '') : '';
}

/**
 * Full Scout group row from Warrant DB (incl. logo / scarf paths when present).
 * @return array{id:int,name:string,reg:string,school:string,logo_path:string,scarf_path:string}|null
 */
function fetch_wdb_group(mysqli $conn_wdb, int $groupId): ?array
{
    $groupId = (int) $groupId;
    if ($groupId <= 0) {
        return null;
    }
    $cols = function_exists('wdb_column_map') ? wdb_column_map($conn_wdb, 'scout_groups') : [];
    $select = ['id', 'name', 'registration_number', 'school_or_institute'];
    $hasLogo = isset($cols['logo_path']) || !$cols;
    $hasScarf = isset($cols['scarf_path']) || !$cols;
    if ($hasLogo) {
        $select[] = 'logo_path';
    }
    if ($hasScarf) {
        $select[] = 'scarf_path';
    }
    $sql = 'SELECT ' . implode(', ', $select) . ' FROM scout_groups WHERE id = ? LIMIT 1';
    $stmt = @$conn_wdb->prepare($sql);
    if (!$stmt) {
        // Retry without optional media columns if schema differs.
        $stmt = @$conn_wdb->prepare('SELECT id, name, registration_number, school_or_institute FROM scout_groups WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $hasLogo = false;
        $hasScarf = false;
    }
    $stmt->bind_param('i', $groupId);
    if (!$stmt->execute()) {
        $stmt->close();
        return null;
    }
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }
    return [
        'id' => (int) ($row['id'] ?? 0),
        'name' => (string) ($row['name'] ?? ''),
        'reg' => (string) ($row['registration_number'] ?? ''),
        'school' => (string) ($row['school_or_institute'] ?? ''),
        'logo_path' => $hasLogo ? trim((string) ($row['logo_path'] ?? '')) : '',
        'scarf_path' => $hasScarf ? trim((string) ($row['scarf_path'] ?? '')) : '',
        'group_no' => group_number_from_name((string) ($row['name'] ?? '')),
    ];
}

/**
 * Membership sections. Scout has two subsections: Junior Scout and Senior Scout.
 * Reg-number codes: SU / SI / CU / SC / RO (both Junior and Senior use SC).
 *
 * @return list<array{code:string,name:string,label:string,parent:?string,age_min:?float,age_max:?float}>
 */
function scout_section_catalog()
{
    return [
        ['code' => 'SU', 'name' => 'Supipi', 'label' => 'Supipi', 'parent' => null, 'age_min' => 3.0, 'age_max' => 5.0],
        ['code' => 'SI', 'name' => 'Singithi', 'label' => 'Singithi', 'parent' => null, 'age_min' => 5.0, 'age_max' => 7.0],
        ['code' => 'CU', 'name' => 'Cub', 'label' => 'Cub', 'parent' => null, 'age_min' => 7.0, 'age_max' => 11.0],
        ['code' => 'SC', 'name' => 'Junior Scout', 'label' => 'Junior Scout', 'parent' => 'Scout', 'age_min' => 10.5, 'age_max' => 14.5],
        ['code' => 'SC', 'name' => 'Senior Scout', 'label' => 'Senior Scout', 'parent' => 'Scout', 'age_min' => 14.5, 'age_max' => 18.0],
        ['code' => 'RO', 'name' => 'Rover', 'label' => 'Rover', 'parent' => null, 'age_min' => 17.5, 'age_max' => 26.0],
    ];
}

/**
 * Age band (completed years) for a section name.
 * @return array{min:?float,max:?float,name:string}|null
 */
function scout_section_age_limits(string $section): ?array
{
    $section = normalize_scout_section($section);
    if ($section === '') {
        return null;
    }
    foreach (scout_section_catalog() as $s) {
        if (strcasecmp((string) $s['name'], $section) === 0) {
            return [
                'min' => isset($s['age_min']) ? (float) $s['age_min'] : null,
                'max' => isset($s['age_max']) ? (float) $s['age_max'] : null,
                'name' => (string) $s['name'],
            ];
        }
    }
    return null;
}

/**
 * Under/over-age message for registering into a section on $onDate (usually join date).
 * Returns null when the age is within the section band.
 */
function scout_section_age_failure(?string $dob, string $onDate, string $section): ?string
{
    $limits = scout_section_age_limits($section);
    if ($limits === null) {
        return null;
    }
    $dob = trim((string) $dob);
    $onDate = trim($onDate);
    if ($dob === '' || strpos($dob, '0000') === 0) {
        return 'DOB required';
    }
    if ($onDate === '' || !function_exists('valid_date') || !valid_date($onDate)) {
        return 'Join date required';
    }
    if (!function_exists('age_years_at')) {
        return null;
    }
    $years = age_years_at($dob, $onDate);
    if ($years === null) {
        return 'DOB must be on or before join date';
    }
    $short = function_exists('format_age_ymd_short')
        ? format_age_ymd_short($dob, $onDate)
        : (string) $years;
    if ($short === '') {
        return 'DOB required';
    }
    $min = $limits['min'];
    $max = $limits['max'];
    if ($min !== null && $years < $min) {
        return 'Under Age: ' . $short;
    }
    if ($max !== null) {
        // Rover band is open at the top until archive age (match integrity_outside_band).
        $over = strcasecmp($limits['name'], 'Rover') === 0 ? ($years >= $max) : ($years > $max);
        if ($over) {
            return 'Over Age: ' . $short;
        }
    }
    return null;
}

/** Filter / UI options including parent Scout (Junior + Senior). */
function scout_section_filter_options(): array
{
    $opts = ['all' => 'All sections', 'Scout' => 'Scout (Junior + Senior)'];
    foreach (scout_section_catalog() as $s) {
        $opts[$s['name']] = $s['label'];
    }
    return $opts;
}

function scout_section_codes()
{
    return array_values(array_unique(array_column(scout_section_catalog(), 'code')));
}

function scout_section_names(): array
{
    return array_column(scout_section_catalog(), 'name');
}

/** Parent display name for a reg-number code (SC → Scout). */
function scout_section_name_from_code(string $code): string
{
    $code = strtoupper(trim($code));
    $map = [
        'SU' => 'Supipi',
        'SI' => 'Singithi',
        'CU' => 'Cub',
        'SC' => 'Scout',
        'RO' => 'Rover',
    ];
    return $map[$code] ?? $code;
}

function scout_section_code_from_name(string $name): string
{
    $key = strtolower(trim($name));
    $aliases = [
        'supipi' => 'SU', 'supipi scout' => 'SU',
        'singithi' => 'SI', 'singithi scout' => 'SI', 'singithi scouts' => 'SI',
        'singhithi' => 'SI', 'singhithi scout' => 'SI',
        'cub' => 'CU', 'cub scout' => 'CU',
        'scout' => 'SC', 'junior scout' => 'SC', 'junior scouts' => 'SC',
        'senior scout' => 'SC', 'senior scouts' => 'SC',
        'rover' => 'RO', 'rover scout' => 'RO',
    ];
    if (isset($aliases[$key])) {
        return $aliases[$key];
    }
    $upper = strtoupper($name);
    return in_array($upper, scout_section_codes(), true) ? $upper : '';
}

/** Normalize a posted/stored section to a canonical catalogue name. */
function normalize_scout_section(string $name): string
{
    $key = strtolower(trim($name));
    $map = [
        'supipi' => 'Supipi', 'supipi scout' => 'Supipi',
        'singithi' => 'Singithi', 'singithi scout' => 'Singithi', 'singithi scouts' => 'Singithi',
        'singhithi' => 'Singithi', 'singhithi scout' => 'Singithi',
        'cub' => 'Cub', 'cub scout' => 'Cub',
        'junior scout' => 'Junior Scout', 'junior scouts' => 'Junior Scout',
        'senior scout' => 'Senior Scout', 'senior scouts' => 'Senior Scout',
        'scout' => 'Junior Scout', // plain Scout → Junior by default when registering
        'rover' => 'Rover', 'rover scout' => 'Rover',
    ];
    if (isset($map[$key])) {
        return $map[$key];
    }
    foreach (scout_section_catalog() as $s) {
        if (strcasecmp($s['name'], $name) === 0) {
            return $s['name'];
        }
    }
    return trim($name);
}

function is_valid_scout_section(string $name): bool
{
    $normalized = normalize_scout_section($name);
    return in_array($normalized, scout_section_names(), true)
        || strcasecmp($normalized, 'Scout') === 0;
}

/** junior | senior | general | other */
function scout_section_subgroup(string $name): string
{
    $key = strtolower(trim($name));
    if (in_array($key, ['junior scout', 'junior scouts'], true)) {
        return 'junior';
    }
    if (in_array($key, ['senior scout', 'senior scouts'], true)) {
        return 'senior';
    }
    if ($key === 'scout') {
        return 'general';
    }
    return 'other';
}

/** SQL values that belong to a filter selection (including Scout parent). */
function scout_section_filter_values(string $filter): array
{
    $filter = trim($filter);
    if ($filter === '' || strcasecmp($filter, 'all') === 0) {
        return [];
    }
    if (strcasecmp($filter, 'Scout') === 0) {
        return ['Scout', 'Junior Scout', 'Senior Scout', 'Junior Scouts', 'Senior Scouts', 'SC'];
    }
    $normalized = normalize_scout_section($filter);
    $code = scout_section_code_from_name($filter);
    if ($code === '' && $normalized !== '') {
        $code = scout_section_code_from_name($normalized);
    }
    $values = [$filter, $normalized];
    if ($code !== '') {
        $values[] = $code;
        foreach (scout_section_catalog() as $s) {
            if ($s['code'] === $code) {
                $values[] = $s['name'];
                $values[] = $s['label'];
            }
        }
        // Common spellings people type into SQL or imports.
        $aliases = [
            'SU' => ['Supipi', 'Supipi Scout', 'Supipi Scouts', 'SU'],
            'SI' => ['Singithi', 'Singithi Scout', 'Singithi Scouts', 'SI'],
            'CU' => ['Cub', 'Cub Scout', 'Cub Scouts', 'CU'],
            'RO' => ['Rover', 'Rover Scout', 'Rover Scouts', 'RO'],
        ];
        if (isset($aliases[$code])) {
            $values = array_merge($values, $aliases[$code]);
        }
    }
    $out = [];
    foreach ($values as $v) {
        $v = trim((string) $v);
        if ($v === '') {
            continue;
        }
        $key = strtolower($v);
        if (!isset($out[$key])) {
            $out[$key] = $v;
        }
    }
    return array_values($out);
}

/** Map any stored section label to a dashboard / KPI key (supipi, singithi, cub, scout, rover), or ''. */
function scout_section_kpi_key(string $section): string
{
    $code = scout_section_code_from_name($section);
    $map = ['SU' => 'supipi', 'SI' => 'singithi', 'CU' => 'cub', 'SC' => 'scout', 'RO' => 'rover'];
    if ($code !== '' && isset($map[$code])) {
        return $map[$code];
    }
    $key = strtolower(trim($section));
    if ($key === '' || $key === '(unset)') {
        return '';
    }
    if (str_contains($key, 'supipi')) {
        return 'supipi';
    }
    if (str_contains($key, 'singithi') || str_contains($key, 'singhithi')) {
        return 'singithi';
    }
    if (preg_match('/\bcub\b/', $key)) {
        return 'cub';
    }
    if (str_contains($key, 'rover')) {
        return 'rover';
    }
    if (str_contains($key, 'scout')) {
        return 'scout';
    }
    return '';
}

/** District static segment for scout reg numbers (Kalutara = 14) */
function scout_district_reg_no(mysqli $conn = null): string
{
    if ($conn instanceof mysqli && column_exists($conn, 'info_settings', 'setting_key')) {
        $res = @$conn->query("SELECT setting_value FROM info_settings WHERE setting_key = 'district_reg_no' LIMIT 1");
        if ($res && ($row = $res->fetch_assoc()) && trim((string) $row['setting_value']) !== '') {
            $res->free();
            return trim((string) $row['setting_value']);
        }
        if ($res) {
            $res->free();
        }
    }
    return '14';
}

/**
 * Scout register number format:
 * DistrictRegNo / GroupRegNo / Serial / Year / SectionCode / Gender
 * Example: 14/129/3042/2026/SI/M
 */
function scout_reg_pattern(): string
{
    $codes = implode('|', scout_section_codes());
    return '/^(\d+)\/(\d+)\/(\d+)\/((?:19|20)\d{2})\/(' . $codes . ')\/([MF])$/i';
}

function parse_scout_reg_no(string $reg): ?array
{
    $reg = trim($reg);
    if (!preg_match(scout_reg_pattern(), $reg, $m)) {
        return null;
    }
    return [
        'district' => $m[1],
        'group' => $m[2],
        'serial' => $m[3],
        'year' => $m[4],
        'section_code' => strtoupper($m[5]),
        'gender_code' => strtoupper($m[6]),
        'section_name' => scout_section_name_from_code($m[5]),
        'gender' => strtoupper($m[6]) === 'F' ? 'Female' : 'Male',
    ];
}

/**
 * Group segment of a scout register number: the first number in the group name.
 * "10th Kalutara Scout Group" → 10, "283th Kalutara" → 283.
 */
function group_number_from_name(string $name): string
{
    if (preg_match('/(\d+)/', $name, $m)) {
        return $m[1];
    }
    return '';
}

function build_scout_reg_no(string $district, string $group, $serial, $year, string $sectionCode, string $genderCode): string
{
    $district = preg_replace('/\D+/', '', $district);
    $group = preg_replace('/\D+/', '', $group);
    $serial = preg_replace('/\D+/', '', (string) $serial);
    $year = preg_replace('/\D+/', '', (string) $year);
    $sectionCode = strtoupper(trim($sectionCode));
    $genderCode = strtoupper(substr(trim($genderCode), 0, 1));
    if ($genderCode === 'E') {
        $genderCode = 'F'; // Female → F (already)
    }
    if (!in_array($genderCode, ['M', 'F'], true)) {
        $genderCode = $genderCode === 'FEMALE' ? 'F' : 'M';
    }
    return $district . '/' . $group . '/' . $serial . '/' . $year . '/' . $sectionCode . '/' . $genderCode;
}

function validate_scout_reg_no(string $reg, ?string &$error = null): bool
{
    if (parse_scout_reg_no($reg) === null) {
        $error = 'Use format District/Group/Serial/Year/Section/Gender — e.g. 14/129/3042/2026/SI/M (sections SU, SI, CU, SC, RO; gender M or F).';
        return false;
    }
    return true;
}

function gender_code_from_label(string $gender): string
{
    $g = strtolower(trim($gender));
    return ($g === 'f' || $g === 'female') ? 'F' : 'M';
}

/** Next serial number for new registrations (district-wide max + 1) */
function next_scout_serial(mysqli $conn, string $district = '14'): int
{
    $district = preg_replace('/\D+/', '', $district);
    $max = 0;
    $stmt = $conn->prepare("SELECT sc_RegNo FROM scout WHERE sc_RegNo LIKE ?");
    if ($stmt) {
        $like = $district . '/%';
        $stmt->bind_param('s', $like);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $p = parse_scout_reg_no($row['sc_RegNo']);
            if ($p && (int) $p['serial'] > $max) {
                $max = (int) $p['serial'];
            }
        }
        $stmt->close();
    }
    return $max + 1;
}

/** Youth section names for dropdowns */
function fetch_scout_sections(mysqli $conn)
{
    $sections = [];
    $res = @$conn->query("SELECT scsec_Name FROM scoutsection WHERE COALESCE(is_active,1) = 1 AND scsec_Code IN ('SU','SI','CU','SC','RO') ORDER BY COALESCE(sort_order, scsec_Id), scsec_Name");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $sections[] = $row['scsec_Name'];
        }
        $res->free();
    }
    if (count($sections) < 5) {
        $sections = array_column(scout_section_catalog(), 'name');
    }
    return $sections;
}

function membership_status_options()
{
    return [
        'active' => 'Active',
        'inactive' => 'Inactive',
        'transferred' => 'Transferred',
        'aged_out' => 'Aged out',
        'left' => 'Left',
    ];
}

function log_scout_activity(mysqli $conn, ?string $regNo, string $action, string $summary, $meta = null)
{
    $actorType = ($_SESSION['auth_type'] ?? '') === 'scout' ? 'scout' : 'staff';
    $actor = $actorType === 'scout'
        ? (string) ($_SESSION['scout_reg_no'] ?? '')
        : current_username();
    $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    // Staff actions also record the access level they acted under (e.g. badge_secretary) and how they signed in.
    if ($actorType === 'staff' && ($meta === null || is_array($meta)) && function_exists('access_level')) {
        $meta = (array) $meta;
        $meta['acting_as'] = access_level();
        $meta['sign_in'] = ($_SESSION['login_via'] ?? '') === 'nic' ? 'nic' : 'account';
    }
    $metaJson = $meta === null ? null : json_encode($meta);

    $sql = 'INSERT INTO scout_activity_log (sc_RegNo, actor_type, actor_name, action, summary, meta_json, ip_address)
            VALUES (?, ?, ?, ?, ?, ?, ?)';
    $stmt = @$conn->prepare($sql);
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('sssssss', $regNo, $actorType, $actor, $action, $summary, $metaJson, $ip);
    $stmt->execute();
    $stmt->close();
}

function column_exists(mysqli $conn, string $table, string $column, bool $refresh = false): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (!$refresh && isset($cache[$key])) {
        return $cache[$key];
    }
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $column = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
    $res = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
    $cache[$key] = $res && $res->num_rows > 0;
    if ($res) {
        $res->free();
    }
    return $cache[$key];
}

/** @deprecated local groups removed — use fetch_wdb_groups */
function fetch_scout_groups(mysqli $conn)
{
    global $conn_wdb;
    if (!isset($conn_wdb) || !($conn_wdb instanceof mysqli)) {
        return [];
    }
    $out = [];
    foreach (fetch_wdb_groups($conn_wdb) as $g) {
        $out[] = [
            'scg_Id' => $g['id'],
            'scg_RegNo' => $g['reg'],
            'scg_Name' => $g['name'],
        ];
    }
    return $out;
}

function fetch_positions(mysqli $conn)
{
    return [];
}

function ensure_portal_schema(mysqli $conn)
{
    ensure_programme_schema($conn);
    if (function_exists('ensure_scout_photo_schema')) {
        ensure_scout_photo_schema($conn);
    }
    if (function_exists('ensure_examiner_schema')) {
        ensure_examiner_schema($conn);
    }
    if (function_exists('ensure_events_schema')) {
        ensure_events_schema($conn);
    }
    if (function_exists('ensure_integrity_schema')) {
        ensure_integrity_schema($conn);
    }
    if (function_exists('ensure_access_schema')) {
        ensure_access_schema($conn);
    }
    if (function_exists('ensure_finance_schema')) {
        ensure_finance_schema($conn);
    }
}

function portal_shell_start(string $title, string $base = '../', array $extraCss = [])
{
    echo '<!DOCTYPE html><html lang="en"><head>';
    if (function_exists('portal_analytics_tags')) {
        portal_analytics_tags();
    }
    echo '<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">';
    echo '<title>' . h($title) . '</title>';
    echo '<link rel="icon" type="image/x-icon" href="/img/favicon/favicon.ico">';
    portal_styles($base, $extraCss);
    echo '</head><body class="has-scene">';
}

function portal_shell_end(string $base = '../')
{
    include __DIR__ . '/../components/Footer.php';
    portal_scripts($base);
    echo '</body></html>';
}

require_once __DIR__ . '/programme.php';
require_once __DIR__ . '/examiners.php';
require_once __DIR__ . '/award_requests.php';
require_once __DIR__ . '/badge_chit.php';
require_once __DIR__ . '/msgraph.php';
require_once __DIR__ . '/events.php';
require_once __DIR__ . '/integrity.php';
require_once __DIR__ . '/access.php';
require_once __DIR__ . '/leader_auth.php';
require_once __DIR__ . '/finance.php';
require_once __DIR__ . '/finance_banks.php';
require_once __DIR__ . '/finance_coa.php';
require_once __DIR__ . '/finance_cheques.php';
require_once __DIR__ . '/finance_inventory.php';
require_once __DIR__ . '/finance_procurement.php';
require_once __DIR__ . '/finance_shop.php';
require_once __DIR__ . '/finance_bank_import.php';
require_once __DIR__ . '/finance_print.php';
require_once __DIR__ . '/census.php';
