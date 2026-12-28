<?php
/**
 * System integrity: fill blank values from data already stored on the scout
 * or warrant records. Existing non-blank values are left as entered.
 */

const INTEGRITY_PHONE = '000000000';
const INTEGRITY_ADDRESS = 'TO BE CONFIRMED';

function ensure_integrity_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $columns = [
        ['scout', 'section_id', 'INT UNSIGNED NULL DEFAULT NULL'],
        ['scout', 'OLD_Reg_No', "VARCHAR(50) NULL DEFAULT NULL COMMENT 'Previous registration number before current-format conversion'"],
        ['scout_section_history', 'section_id', 'INT UNSIGNED NULL DEFAULT NULL'],
        ['sc_award', 'section_id', 'INT UNSIGNED NULL DEFAULT NULL'],
        ['sc_profeciency', 'section_id', 'INT UNSIGNED NULL DEFAULT NULL'],
        ['scoutaward', 'award_id', 'INT UNSIGNED NULL DEFAULT NULL'],
        ['scoutprof', 'proficiency_id', 'INT UNSIGNED NULL DEFAULT NULL'],
    ];
    foreach ($columns as [$table, $column, $definition]) {
        if (!column_exists($conn, $table, $column)) {
            if ($conn->query('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition)) {
                column_exists($conn, $table, $column, true);
            }
        }
    }
}

function integrity_phone_default(string $phone): string
{
    $phone = trim($phone);
    return $phone === '' ? INTEGRITY_PHONE : $phone;
}

function integrity_address_default(string $address, string $fallback = ''): string
{
    $address = trim($address);
    if ($address !== '') {
        return upper_text($address);
    }
    $fallback = trim($fallback);
    if ($fallback !== '' && strcasecmp($fallback, INTEGRITY_ADDRESS) !== 0) {
        return upper_text($fallback);
    }
    return INTEGRITY_ADDRESS;
}

function integrity_blank($value): bool
{
    return trim((string) $value) === '';
}

function integrity_bad_date($value): bool
{
    $value = trim((string) $value);
    if ($value === '') {
        return false;
    }
    return str_starts_with($value, '0000') || $value < '1900-01-01';
}

function integrity_real_date($value): bool
{
    $value = trim((string) $value);
    return $value !== '' && !integrity_bad_date($value);
}

/** @param array{listed:int,notes:list<string>} $step */
function integrity_note(array &$step, string $note): void
{
    $step['listed']++;
    if (count($step['notes']) < 25) {
        $step['notes'][] = $note;
    }
}

function integrity_count(mysqli $conn, string $sql): int
{
    $res = @$conn->query($sql);
    if (!$res) {
        return 0;
    }
    $row = $res->fetch_row();
    $res->free();
    return (int) ($row[0] ?? 0);
}

function integrity_exec(mysqli $conn, string $sql, string $types, array $params): bool
{
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }
    if ($types !== '') {
        $refs = [];
        foreach ($params as $i => $value) {
            $refs[$i] = &$params[$i];
        }
        unset($value);
        $stmt->bind_param($types, ...$refs);
    }
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

/**
 * @param array<string, array{0:string,1:mixed}> $changes column => [bind type, value]
 */
function integrity_update_id(mysqli $conn, string $table, string $idColumn, int $id, array $changes): bool
{
    if ($id <= 0 || !$changes) {
        return false;
    }
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table) ?? '';
    $idColumn = preg_replace('/[^a-zA-Z0-9_]/', '', $idColumn) ?? '';
    $sets = [];
    $types = '';
    $params = [];
    foreach ($changes as $column => $pair) {
        $column = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column) ?? '';
        if ($column === '') {
            continue;
        }
        $sets[] = '`' . $column . '` = ?';
        $types .= $pair[0];
        $params[] = $pair[1];
    }
    if (!$sets) {
        return false;
    }
    $types .= 'i';
    $params[] = $id;
    $sql = 'UPDATE `' . $table . '` SET ' . implode(', ', $sets) . ' WHERE `' . $idColumn . '` = ?';
    return integrity_exec($conn, $sql, $types, $params);
}

function integrity_alias_section(string $name): string
{
    $key = strtolower(trim($name));
    $map = [
        'supipi' => 'Supipi',
        'supipi scout' => 'Supipi',
        'singithi' => 'Singithi',
        'singithi scout' => 'Singithi',
        'cub' => 'Cub',
        'cub scout' => 'Cub',
        'junior scout' => 'Junior Scout',
        'junior scouts' => 'Junior Scout',
        'senior scout' => 'Senior Scout',
        'senior scouts' => 'Senior Scout',
        'rover' => 'Rover',
        'rover scout' => 'Rover',
    ];
    return $map[$key] ?? trim($name);
}

function integrity_band_section(?string $dob): string
{
    $years = age_years_at($dob, date('Y-m-d'));
    if ($years === null) {
        return '';
    }
    if ($years >= 10.5 && $years < 14.5) {
        return 'Junior Scout';
    }
    if ($years >= 14.5 && $years < 18.0) {
        return 'Senior Scout';
    }
    return '';
}

function integrity_outside_band(string $section, float $years): bool
{
    $bands = [
        'Supipi' => [3.0, 5.0],
        'Singithi' => [5.0, 7.0],
        'Cub' => [7.0, 11.0],
        'Junior Scout' => [10.5, 14.5],
        'Senior Scout' => [14.5, 18.0],
        'Scout' => [10.5, 18.0],
        'Rover' => [17.5, 26.0],
    ];
    if (!isset($bands[$section])) {
        return false;
    }
    [$min, $max] = $bands[$section];
    if ($years < $min) {
        return true;
    }
    if ($section === 'Rover') {
        return $years >= $max;
    }
    return $years > $max;
}

/**
 * Completed-years age at which an active scout is marked aged out.
 * Supipi, Singithi, Cub and Scout (Junior and Senior) age out at 18.
 * Rover ages out at 26. An unknown section is left for a person to decide.
 * Aged-out scouts keep profile login until an administrator marks them inactive.
 */
function integrity_archive_age_limit(string $section): ?int
{
    $name = strtolower(integrity_alias_section($section));
    $raw = strtolower(trim($section));
    if ($name === 'rover' || str_contains($raw, 'rover')) {
        return 26;
    }
    $youth = ['supipi', 'singithi', 'cub', 'junior scout', 'senior scout', 'scout'];
    if (in_array($name, $youth, true) || preg_match('/supipi|singithi|\bcub\b|scout/', $raw) === 1) {
        return 18;
    }
    return null;
}

/**
 * @return array{byCode:array<string,int>}
 */
function integrity_section_ids(mysqli $conn): array
{
    $prefer = ['SU' => 'Supipi', 'SI' => 'Singithi', 'CU' => 'Cub', 'SC' => 'Scout', 'RO' => 'Rover'];
    $rows = [];
    $res = @$conn->query('SELECT scsec_Id, scsec_Name, scsec_Code, COALESCE(is_active,1) AS is_active FROM scoutsection');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        $res->free();
    }
    $byCode = [];
    foreach ($prefer as $code => $name) {
        $chosen = 0;
        foreach ($rows as $row) {
            if (strtoupper(trim((string) ($row['scsec_Code'] ?? ''))) !== $code) {
                continue;
            }
            if (strcasecmp(trim((string) $row['scsec_Name']), $name) !== 0) {
                continue;
            }
            $id = (int) $row['scsec_Id'];
            if ($chosen === 0 || (int) $row['is_active'] === 1) {
                $chosen = $id;
            }
        }
        if ($chosen > 0) {
            $byCode[$code] = $chosen;
        }
    }
    return ['byCode' => $byCode];
}

function integrity_section_id_for_name(string $name, array $byCode): int
{
    $code = scout_section_code_from_name($name);
    if ($code === '' || !isset($byCode[$code])) {
        return 0;
    }
    return (int) $byCode[$code];
}

/**
 * @return array{byId:array<int,array{name:string,school:string}>,byName:array<string,list<int>>,byNumber:array<string,list<int>>}
 */
function integrity_group_index(?mysqli $conn_wdb): array
{
    $index = ['byId' => [], 'byName' => [], 'byNumber' => []];
    if (!$conn_wdb instanceof mysqli) {
        return $index;
    }
    foreach (fetch_wdb_groups($conn_wdb, false) as $group) {
        $id = (int) $group['id'];
        if ($id <= 0) {
            continue;
        }
        $index['byId'][$id] = [
            'name' => trim((string) $group['name']),
            'school' => trim((string) ($group['school'] ?? '')),
            'reg' => trim((string) ($group['reg'] ?? '')),
            'group_no' => trim((string) ($group['group_no'] ?? '')),
        ];
        $nameKey = strtolower(trim((string) $group['name']));
        if ($nameKey !== '') {
            $index['byName'][$nameKey][] = $id;
        }
        foreach ([(string) ($group['reg'] ?? ''), (string) ($group['group_no'] ?? '')] as $raw) {
            $digits = preg_replace('/\D+/', '', $raw) ?? '';
            $norm = ltrim($digits, '0');
            if ($norm === '') {
                $norm = $digits === '' ? '' : '0';
            }
            if ($norm !== '') {
                $index['byNumber'][$norm][] = $id;
            }
        }
    }
    foreach ($index['byNumber'] as $key => $ids) {
        $index['byNumber'][$key] = array_values(array_unique($ids));
    }
    return $index;
}

function integrity_unique(array $map, string $key): int
{
    if ($key === '' || !isset($map[$key]) || count($map[$key]) !== 1) {
        return 0;
    }
    return (int) $map[$key][0];
}

/** @return list<array<string,mixed>> */
function integrity_rows(mysqli $conn, string $sql): array
{
    $rows = [];
    $res = @$conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        $res->free();
    }
    return $rows;
}

/**
 * @param list<int> $ids
 * @return array<int, array<string,string>>
 */
function integrity_warrant_leaders(mysqli $conn_wdb, array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids || !wdb_is_leaders_schema($conn_wdb)) {
        return [];
    }
    $leaderCols = wdb_column_map($conn_wdb, 'leaders');
    $peopleCols = wdb_column_map($conn_wdb, 'people');
    $leaderPhoto = wdb_pick_column($leaderCols, ['photo_path', 'photo', 'profile_photo', 'profile_picture', 'image_path', 'avatar']);
    $peoplePhoto = wdb_pick_column($peopleCols, ['photo_path', 'photo', 'profile_photo', 'profile_picture', 'image_path', 'avatar']);
    $hasWarrants = (bool) wdb_column_map($conn_wdb, 'warrants');
    $hasPosts = (bool) wdb_column_map($conn_wdb, 'appointment_posts');
    $hasDistrict = wdb_column_map($conn_wdb, 'leader_district_appointments') && wdb_column_map($conn_wdb, 'district_posts');

    $select = [
        'l.id AS leader_id',
        "COALESCE(l.registration_number, '') AS leader_reg",
        "COALESCE(p.full_name, '') AS full_name",
        "COALESCE(p.address, '') AS address",
        "COALESCE(p.phone, '') AS contact_number",
        "COALESCE(p.email, '') AS email_address",
        "COALESCE(g.name, '') AS group_name",
        "COALESCE(g.school_or_institute, '') AS school_name",
        ($leaderPhoto ? "COALESCE(l.`$leaderPhoto`, '')" : "''") . ' AS leader_photo',
        ($peoplePhoto ? "COALESCE(p.`$peoplePhoto`, '')" : "''") . ' AS profile_photo',
    ];
    $joins = ' FROM `leaders` l INNER JOIN `people` p ON p.id = l.person_id LEFT JOIN `scout_groups` g ON g.id = l.scout_group_id';
    if ($hasWarrants) {
        $select[] = "COALESCE(w.warrant_number, '') AS warrant_no";
        $select[] = "COALESCE(wg.name, '') AS warrant_group_name";
        $select[] = "COALESCE(wg.school_or_institute, '') AS warrant_school_name";
        $joins .= " LEFT JOIN `warrants` w ON w.leader_id = l.id AND w.status = 'active'";
        $joins .= ' LEFT JOIN `scout_groups` wg ON wg.id = w.scout_group_id';
        $select[] = $hasPosts ? "COALESCE(ap.name, '') AS warrant_post" : "'' AS warrant_post";
        if ($hasPosts) {
            $joins .= ' LEFT JOIN `appointment_posts` ap ON ap.id = w.appointment_post_id';
        }
    } else {
        $select[] = "COALESCE(l.registration_number, '') AS warrant_no";
        $select[] = "'' AS warrant_group_name";
        $select[] = "'' AS warrant_school_name";
        $select[] = "'' AS warrant_post";
    }
    if ($hasDistrict) {
        $select[] = "COALESCE(dp.name, '') AS district_post";
        $joins .= ' LEFT JOIN `leader_district_appointments` lda ON lda.leader_id = l.id AND lda.retired_on IS NULL';
        $joins .= ' LEFT JOIN `district_posts` dp ON dp.id = lda.district_post_id';
    } else {
        $select[] = "'' AS district_post";
    }
    $sql = 'SELECT ' . implode(', ', $select) . $joins . ' WHERE l.id IN (' . implode(',', $ids) . ')';
    $res = @$conn_wdb->query($sql);
    if (!$res) {
        return [];
    }
    $byLeader = [];
    while ($row = $res->fetch_assoc()) {
        $id = (int) ($row['leader_id'] ?? 0);
        if ($id <= 0) {
            continue;
        }
        if (!isset($byLeader[$id])) {
            $byLeader[$id] = [
                'warrant_no' => '',
                'position_name' => '',
                'group_name' => trim((string) ($row['group_name'] ?? '')),
                'school_name' => trim((string) ($row['school_name'] ?? '')),
                'address' => trim((string) ($row['address'] ?? '')),
                'contact_number' => trim((string) ($row['contact_number'] ?? '')),
                'email_address' => trim((string) ($row['email_address'] ?? '')),
                'leader_photo' => trim((string) ($row['leader_photo'] ?? '')),
                'profile_photo' => trim((string) ($row['profile_photo'] ?? '')),
                '_posts' => [],
            ];
        }
        $warrantNo = trim((string) ($row['warrant_no'] ?? ''));
        if ($warrantNo === '') {
            $warrantNo = trim((string) ($row['leader_reg'] ?? ''));
        }
        if ($warrantNo !== '' && $byLeader[$id]['warrant_no'] === '') {
            $byLeader[$id]['warrant_no'] = $warrantNo;
        }
        if ($byLeader[$id]['group_name'] === '') {
            $byLeader[$id]['group_name'] = trim((string) ($row['warrant_group_name'] ?? ''));
        }
        if ($byLeader[$id]['school_name'] === '') {
            $byLeader[$id]['school_name'] = trim((string) ($row['warrant_school_name'] ?? ''));
        }
        if ($byLeader[$id]['leader_photo'] === '') {
            $byLeader[$id]['leader_photo'] = trim((string) ($row['leader_photo'] ?? ''));
        }
        if ($byLeader[$id]['profile_photo'] === '') {
            $byLeader[$id]['profile_photo'] = trim((string) ($row['profile_photo'] ?? ''));
        }
        foreach (['warrant_post', 'district_post'] as $postKey) {
            $post = trim((string) ($row[$postKey] ?? ''));
            if ($post !== '') {
                $byLeader[$id]['_posts'][$post] = true;
            }
        }
    }
    $res->free();
    foreach ($byLeader as $id => $row) {
        $chosen = '';
        foreach (array_keys($row['_posts']) as $post) {
            if (examiner_position_allowed($post)) {
                $chosen = $post;
                break;
            }
        }
        if ($chosen === '' && $row['_posts']) {
            $chosen = (string) array_key_first($row['_posts']);
        }
        unset($byLeader[$id]['_posts']);
        $byLeader[$id]['position_name'] = $chosen;
    }
    return $byLeader;
}

/**
 * Tables that store a scout registration number and must follow a reg change.
 *
 * @return list<array{0:string,1:string}>
 */
function integrity_reg_dependent_tables(mysqli $conn): array
{
    $candidates = [
        ['scoutaward', 'sc_RegNo'],
        ['scoutprof', 'sc_RegNo'],
        ['scout_guardian', 'sc_RegNo'],
        ['scout_section_history', 'sc_RegNo'],
        ['scout_activity_log', 'sc_RegNo'],
        ['scout_attendance', 'sc_RegNo'],
        ['sc_profilepic', 'sc_RegNo'],
        ['scout_census_payment', 'sc_RegNo'],
        ['award_request_line', 'sc_reg_no'],
        ['award_request', 'requester_reg_no'],
    ];
    $out = [];
    foreach ($candidates as [$table, $column]) {
        if (column_exists($conn, $table, $column)) {
            $out[] = [$table, $column];
        }
    }
    return $out;
}

/** Group number segment for a new register number (digits only). */
function integrity_group_reg_segment(array $groups, int $groupId, string $groupName): string
{
    if ($groupId > 0 && isset($groups['byId'][$groupId])) {
        $row = $groups['byId'][$groupId];
        $fromNo = preg_replace('/\D+/', '', (string) ($row['group_no'] ?? ''));
        if ($fromNo !== '') {
            return $fromNo;
        }
        $fromReg = preg_replace('/\D+/', '', (string) ($row['reg'] ?? ''));
        if ($fromReg !== '') {
            return $fromReg;
        }
        $fromName = group_number_from_name((string) ($row['name'] ?? ''));
        if ($fromName !== '') {
            return $fromName;
        }
    }
    return group_number_from_name($groupName);
}

/**
 * Move every child-table reference from an old register number to the new one, then update scout.
 */
function integrity_rekey_scout_reg(mysqli $conn, int $scoutId, string $oldReg, string $newReg): bool
{
    if ($scoutId <= 0 || $oldReg === '' || $newReg === '' || $oldReg === $newReg) {
        return false;
    }
    $conn->begin_transaction();
    foreach (integrity_reg_dependent_tables($conn) as [$table, $column]) {
        $sql = 'UPDATE `' . $table . '` SET `' . $column . '` = ? WHERE `' . $column . '` = ?';
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            $conn->rollback();
            return false;
        }
        $stmt->bind_param('ss', $newReg, $oldReg);
        if (!$stmt->execute()) {
            $stmt->close();
            $conn->rollback();
            return false;
        }
        $stmt->close();
    }
    if (column_exists($conn, 'finance_invoice', 'payer_reg_no')) {
        $sql = "UPDATE finance_invoice SET payer_reg_no = ? WHERE payer_reg_no = ? AND payer_type = 'scout'";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            $conn->rollback();
            return false;
        }
        $stmt->bind_param('ss', $newReg, $oldReg);
        if (!$stmt->execute()) {
            $stmt->close();
            $conn->rollback();
            return false;
        }
        $stmt->close();
    }
    if (column_exists($conn, 'scout', 'OLD_Reg_No')) {
        $stmt = $conn->prepare('UPDATE scout SET sc_RegNo = ?, OLD_Reg_No = COALESCE(NULLIF(TRIM(OLD_Reg_No), \'\'), ?) WHERE sc_Id = ?');
        if (!$stmt) {
            $conn->rollback();
            return false;
        }
        $stmt->bind_param('ssi', $newReg, $oldReg, $scoutId);
    } else {
        $stmt = $conn->prepare('UPDATE scout SET sc_RegNo = ? WHERE sc_Id = ?');
        if (!$stmt) {
            $conn->rollback();
            return false;
        }
        $stmt->bind_param('si', $newReg, $scoutId);
    }
    if (!$stmt->execute()) {
        $stmt->close();
        $conn->rollback();
        return false;
    }
    $stmt->close();
    $conn->commit();
    return true;
}

/**
 * Convert old / non-standard registration numbers to District/Group/Serial/Year/Section/Gender.
 * Numbers that already match the pattern are left for the group-number correction step.
 * New serials are assigned in seniority order (join date, then date of birth, then name).
 *
 * @param array{name:string,updated:int,listed:int,notes:list<string>} $step
 * @param array<string,mixed> $groups from integrity_group_index
 */
function integrity_normalize_register_numbers(mysqli $conn, array &$step, array $groups): void
{
    ensure_integrity_schema($conn);
    if (!column_exists($conn, 'scout', 'OLD_Reg_No')) {
        integrity_note($step, 'OLD_Reg_No column could not be created, so register numbers were not converted');
        return;
    }

    $hasMembershipYear = column_exists($conn, 'scout', 'membership_year');
    $hasWdbGroup = column_exists($conn, 'scout', 'wdb_group_id');
    $sql = 'SELECT sc_Id, sc_RegNo, OLD_Reg_No, sc_firstName, sc_lastName, sc_Section, sc_Group, sc_Gender, sc_DOB, sc_JoinDate';
    $sql .= $hasWdbGroup ? ', wdb_group_id' : ', 0 AS wdb_group_id';
    $sql .= $hasMembershipYear ? ', membership_year' : ', NULL AS membership_year';
    $sql .= ' FROM scout ORDER BY
        CASE WHEN sc_JoinDate IS NULL OR sc_JoinDate < \'1900-01-01\' THEN 1 ELSE 0 END,
        sc_JoinDate ASC,
        CASE WHEN sc_DOB IS NULL OR sc_DOB < \'1900-01-01\' THEN 1 ELSE 0 END,
        sc_DOB ASC,
        sc_lastName ASC, sc_firstName ASC, sc_Id ASC';

    $district = scout_district_reg_no($conn);
    $nextSerial = next_scout_serial($conn, $district);
    $taken = [];
    foreach (integrity_rows($conn, 'SELECT sc_RegNo FROM scout') as $row) {
        $taken[strtoupper(trim((string) $row['sc_RegNo']))] = true;
    }

    foreach (integrity_rows($conn, $sql) as $scout) {
        $id = (int) ($scout['sc_Id'] ?? 0);
        $reg = trim((string) ($scout['sc_RegNo'] ?? ''));
        if ($id <= 0 || $reg === '') {
            continue;
        }
        // Already in the current format: keep it, leave OLD_Reg_No null.
        if (parse_scout_reg_no($reg) !== null) {
            continue;
        }

        $section = integrity_alias_section((string) ($scout['sc_Section'] ?? ''));
        $section = normalize_scout_section($section !== '' ? $section : (string) ($scout['sc_Section'] ?? ''));
        $sectionCode = scout_section_code_from_name($section);
        if ($sectionCode === '') {
            integrity_note($step, $reg . ' — cannot convert register number: section is missing or unknown');
            continue;
        }

        $gender = trim((string) ($scout['sc_Gender'] ?? ''));
        if (strcasecmp($gender, 'male') === 0 || strcasecmp($gender, 'm') === 0) {
            $genderCode = 'M';
        } elseif (strcasecmp($gender, 'female') === 0 || strcasecmp($gender, 'f') === 0) {
            $genderCode = 'F';
        } else {
            integrity_note($step, $reg . ' — cannot convert register number: gender is missing');
            continue;
        }

        $groupId = (int) ($scout['wdb_group_id'] ?? 0);
        $groupName = trim((string) ($scout['sc_Group'] ?? ''));
        $groupSeg = integrity_group_reg_segment($groups, $groupId, $groupName);
        if ($groupSeg === '') {
            integrity_note($step, $reg . ' — cannot convert register number: Scout group number is missing');
            continue;
        }

        $year = 0;
        if (integrity_real_date($scout['sc_JoinDate'] ?? '')) {
            $year = (int) substr((string) $scout['sc_JoinDate'], 0, 4);
        }
        if ($year < 1900) {
            $year = (int) ($scout['membership_year'] ?? 0);
        }
        if ($year < 1900) {
            $year = (int) date('Y');
        }

        $newReg = '';
        $serial = $nextSerial;
        for ($attempt = 0; $attempt < 10000; $attempt++, $serial++) {
            $candidate = build_scout_reg_no($district, $groupSeg, $serial, $year, $sectionCode, $genderCode);
            if (!isset($taken[strtoupper($candidate)])) {
                $newReg = $candidate;
                $nextSerial = $serial + 1;
                break;
            }
        }
        if ($newReg === '') {
            integrity_note($step, $reg . ' — could not allocate a free serial for a new register number');
            continue;
        }

        if (!integrity_rekey_scout_reg($conn, $id, $reg, $newReg)) {
            integrity_note($step, $reg . ' — register number conversion failed while updating linked records');
            continue;
        }
        $taken[strtoupper($newReg)] = true;
        unset($taken[strtoupper($reg)]);
        $step['updated']++;
        if (count($step['notes']) < 25) {
            $step['notes'][] = $reg . ' → ' . $newReg . ' (saved previous number in OLD_Reg_No)';
        }
        if (function_exists('log_scout_activity')) {
            log_scout_activity($conn, $newReg, 'scout.reg.convert', 'Registration number converted from ' . $reg . ' to ' . $newReg, [
                'old_reg' => $reg,
                'new_reg' => $newReg,
                'serial' => $serial,
            ]);
        }
    }
}

/** Compare group-number segments, ignoring leading zeros. */
function integrity_group_numbers_equal(string $left, string $right): bool
{
    $norm = static function (string $value): string {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        $trimmed = ltrim($digits, '0');
        if ($trimmed === '') {
            return $digits === '' ? '' : '0';
        }
        return $trimmed;
    };
    $a = $norm($left);
    $b = $norm($right);
    return $a !== '' && $a === $b;
}

/**
 * Group number that belongs in the register number: first number in the scout
 * group name, or in the linked warrant group name when the scout name is blank.
 */
function integrity_expected_group_number(array $scout, array $groups): string
{
    $groupName = trim((string) ($scout['sc_Group'] ?? ''));
    $fromName = group_number_from_name($groupName);
    if ($fromName !== '') {
        return $fromName;
    }
    $groupId = (int) ($scout['wdb_group_id'] ?? 0);
    if ($groupId > 0 && isset($groups['byId'][$groupId])) {
        return group_number_from_name((string) ($groups['byId'][$groupId]['name'] ?? ''));
    }
    return '';
}

/**
 * When a patterned register number has the wrong group segment, replace only
 * that segment with the number in the scout group name. Serial, year, section,
 * and gender stay the same. The previous number is kept in OLD_Reg_No.
 *
 * @param array{name:string,updated:int,listed:int,notes:list<string>} $step
 * @param array<string,mixed> $groups from integrity_group_index
 */
function integrity_correct_register_group_numbers(mysqli $conn, array &$step, array $groups): void
{
    ensure_integrity_schema($conn);
    if (!column_exists($conn, 'scout', 'OLD_Reg_No')) {
        integrity_note($step, 'OLD_Reg_No column could not be created, so group numbers in register numbers were not corrected');
        return;
    }

    $hasWdbGroup = column_exists($conn, 'scout', 'wdb_group_id');
    $sql = 'SELECT sc_Id, sc_RegNo, sc_Group';
    $sql .= $hasWdbGroup ? ', wdb_group_id' : ', 0 AS wdb_group_id';
    $sql .= ' FROM scout ORDER BY sc_Id ASC';

    $taken = [];
    foreach (integrity_rows($conn, 'SELECT sc_RegNo FROM scout') as $row) {
        $taken[strtoupper(trim((string) $row['sc_RegNo']))] = true;
    }

    foreach (integrity_rows($conn, $sql) as $scout) {
        $id = (int) ($scout['sc_Id'] ?? 0);
        $reg = trim((string) ($scout['sc_RegNo'] ?? ''));
        if ($id <= 0 || $reg === '') {
            continue;
        }
        $parsed = parse_scout_reg_no($reg);
        if ($parsed === null) {
            continue;
        }

        $expected = integrity_expected_group_number($scout, $groups);
        if ($expected === '') {
            $groupName = trim((string) ($scout['sc_Group'] ?? ''));
            if ($groupName !== '' || (int) ($scout['wdb_group_id'] ?? 0) > 0) {
                integrity_note($step, $reg . ' — cannot correct group number: Scout group name has no number');
            }
            continue;
        }
        if (integrity_group_numbers_equal((string) $parsed['group'], $expected)) {
            continue;
        }

        $newReg = build_scout_reg_no(
            (string) $parsed['district'],
            $expected,
            (string) $parsed['serial'],
            (string) $parsed['year'],
            (string) $parsed['section_code'],
            (string) $parsed['gender_code']
        );
        if (isset($taken[strtoupper($newReg)])) {
            integrity_note($step, $reg . ' — cannot correct group number to ' . $newReg . ': that register number is already in use');
            continue;
        }

        if (!integrity_rekey_scout_reg($conn, $id, $reg, $newReg)) {
            integrity_note($step, $reg . ' — group number correction failed while updating linked records');
            continue;
        }
        $taken[strtoupper($newReg)] = true;
        unset($taken[strtoupper($reg)]);
        $step['updated']++;
        if (count($step['notes']) < 25) {
            $groupLabel = trim((string) ($scout['sc_Group'] ?? ''));
            $step['notes'][] = $reg . ' → ' . $newReg . ' (group number from ' . ($groupLabel !== '' ? $groupLabel : 'the linked Scout group') . '; previous number saved in OLD_Reg_No)';
        }
        if (function_exists('log_scout_activity')) {
            log_scout_activity($conn, $newReg, 'scout.reg.group', 'Registration number group segment corrected from ' . $reg . ' to ' . $newReg, [
                'old_reg' => $reg,
                'new_reg' => $newReg,
                'group_name' => (string) ($scout['sc_Group'] ?? ''),
                'group_number' => $expected,
            ]);
        }
    }
}

/**
 * @return array{steps:list<array{name:string,updated:int,listed:int,notes:list<string>}>,updated_total:int,listed_total:int}
 */
function run_system_integrity(mysqli $conn, ?mysqli $conn_wdb = null): array
{
    ensure_portal_schema($conn);
    ensure_integrity_schema($conn);

    $regStep = ['name' => 'Registration numbers', 'updated' => 0, 'listed' => 0, 'notes' => []];
    $censusStep = ['name' => 'Census membership year', 'updated' => 0, 'listed' => 0, 'notes' => []];
    $scoutStep = ['name' => 'Scout records', 'updated' => 0, 'listed' => 0, 'notes' => []];
    $historyStep = ['name' => 'Section history', 'updated' => 0, 'listed' => 0, 'notes' => []];
    $awardStep = ['name' => 'Earned awards', 'updated' => 0, 'listed' => 0, 'notes' => []];
    $profStep = ['name' => 'Earned proficiencies', 'updated' => 0, 'listed' => 0, 'notes' => []];
    $catalogueStep = ['name' => 'Catalogue', 'updated' => 0, 'listed' => 0, 'notes' => []];
    $examinerStep = ['name' => 'Badge examiners', 'updated' => 0, 'listed' => 0, 'notes' => []];
    $guardianStep = ['name' => 'Guardians', 'updated' => 0, 'listed' => 0, 'notes' => []];
    $photoStep = ['name' => 'Photos', 'updated' => 0, 'listed' => 0, 'notes' => []];
    $eventStep = ['name' => 'Events and attendance', 'updated' => 0, 'listed' => 0, 'notes' => []];
    $attentionStep = ['name' => 'Needs a person to check', 'updated' => 0, 'listed' => 0, 'notes' => []];

    $sectionIds = integrity_section_ids($conn);
    $byCode = $sectionIds['byCode'];
    $groups = integrity_group_index($conn_wdb);
    // Convert old register numbers first so later steps see the current sc_RegNo values.
    integrity_normalize_register_numbers($conn, $regStep, $groups);
    // Then correct a patterned number whose group segment does not match the scout group name.
    integrity_correct_register_group_numbers($conn, $regStep, $groups);
    if (function_exists('census_sync_all_membership_years')) {
        ensure_finance_schema($conn);
        census_sync_all_membership_years($conn, $censusStep);
    }
    if ($conn_wdb instanceof mysqli && !$groups['byId']) {
        integrity_note($scoutStep, 'Warrant groups could not be read, so wdb_group_id was not filled');
    }

    $awardCatalog = [];
    foreach (integrity_rows($conn, 'SELECT sca_Id, sca_Name, COALESCE(sort_order,0) AS sort_order FROM sc_award') as $row) {
        $awardCatalog[strtolower(trim((string) $row['sca_Name']))][] = [
            'id' => (int) $row['sca_Id'],
            'order' => (int) $row['sort_order'],
        ];
    }
    $profCatalog = [];
    foreach (integrity_rows($conn, 'SELECT scf_Id, scf_Name, Section FROM sc_profeciency') as $row) {
        $profCatalog[strtolower(trim((string) $row['scf_Name']))][] = [
            'id' => (int) $row['scf_Id'],
            'section' => trim((string) ($row['Section'] ?? '')),
        ];
    }
    $examinersById = [];
    $examinersByName = [];
    foreach (integrity_rows($conn, 'SELECT id, full_name, position_name, warrant_no, wdb_leader_id FROM badge_examiner') as $row) {
        $id = (int) $row['id'];
        $examinersById[$id] = $row;
        $key = strtolower(trim((string) $row['full_name']));
        if ($key !== '') {
            $examinersByName[$key][] = $id;
        }
    }

    $earned = [];
    foreach (integrity_rows($conn, "SELECT sc_RegNo, sca_Name, CompleteDate FROM scoutaward") as $row) {
        if (!integrity_real_date($row['CompleteDate'] ?? '')) {
            continue;
        }
        $earned[(string) $row['sc_RegNo']][] = $row;
    }

    $has = static function (string $column) use ($conn): bool {
        return column_exists($conn, 'scout', $column);
    };
    $scoutSql = 'SELECT sc_Id, sc_RegNo, sc_firstName, sc_lastName, sc_Address, sc_Telephone, sc_Section, sc_DOB, sc_Gender, sc_Group, sc_JoinDate, sc_status';
    foreach (['wdb_group_id', 'membership_status', 'left_date', 'preferred_name', 'school_name', 'emergency_name', 'emergency_phone', 'emergency_relation', 'sc_highestAwd', 'membership_year', 'section_id', 'archived_at'] as $optional) {
        if ($has($optional)) {
            $scoutSql .= ', `' . $optional . '`';
        }
    }
    $scoutSql .= ' FROM scout';
    $scouts = integrity_rows($conn, $scoutSql);

    $prepared = [];
    foreach ($scouts as $scout) {
        $reg = trim((string) ($scout['sc_RegNo'] ?? ''));
        $id = (int) ($scout['sc_Id'] ?? 0);
        if ($id <= 0 || $reg === '') {
            continue;
        }
        $changes = [];
        $set = static function (string $column, string $type, $value) use (&$changes, &$scout): void {
            $before = $scout[$column] ?? null;
            if ($value === null) {
                if ($before === null || trim((string) $before) === '') {
                    return;
                }
            } elseif ((string) $before === (string) $value) {
                return;
            }
            $changes[$column] = [$type, $value];
            $scout[$column] = $value;
        };

        foreach (['sc_firstName', 'sc_lastName', 'sc_Section', 'sc_Group', 'sc_Telephone', 'sc_Address', 'preferred_name'] as $column) {
            if (!array_key_exists($column, $scout)) {
                continue;
            }
            $trimmed = trim((string) $scout[$column]);
            if ($trimmed !== (string) $scout[$column]) {
                $set($column, 's', $trimmed);
            }
        }
        foreach (['sc_DOB', 'sc_JoinDate', 'left_date'] as $column) {
            if (array_key_exists($column, $scout) && integrity_bad_date($scout[$column] ?? '')) {
                $set($column, 's', null);
            }
        }

        $phone = trim((string) ($scout['sc_Telephone'] ?? ''));
        if ($phone === '') {
            $set('sc_Telephone', 's', INTEGRITY_PHONE);
        }
        $address = trim((string) ($scout['sc_Address'] ?? ''));
        if ($address === '') {
            $set('sc_Address', 's', INTEGRITY_ADDRESS);
        }

        $gender = trim((string) ($scout['sc_Gender'] ?? ''));
        if (strcasecmp($gender, 'male') === 0) {
            $gender = 'Male';
        } elseif (strcasecmp($gender, 'female') === 0) {
            $gender = 'Female';
        }
        $parsed = parse_scout_reg_no($reg);
        if (!in_array($gender, ['Male', 'Female'], true) && $parsed) {
            $gender = $parsed['gender'];
        }
        if ($gender !== (string) ($scout['sc_Gender'] ?? '')) {
            $set('sc_Gender', 's', $gender);
        }

        $section = integrity_alias_section((string) ($scout['sc_Section'] ?? ''));
        $dob = integrity_real_date($scout['sc_DOB'] ?? '') ? (string) $scout['sc_DOB'] : '';
        if ($section === '' && $parsed && $parsed['section_code'] !== 'SC') {
            $section = scout_section_name_from_code($parsed['section_code']);
        }
        $genericScout = strcasecmp($section, 'Scout') === 0 || ($section === '' && $parsed && $parsed['section_code'] === 'SC');
        if ($genericScout) {
            $band = integrity_band_section($dob !== '' ? $dob : null);
            if ($band !== '') {
                $section = $band;
            }
        }
        if ($section !== (string) ($scout['sc_Section'] ?? '')) {
            $set('sc_Section', 's', $section);
        }

        $groupId = (int) ($scout['wdb_group_id'] ?? 0);
        $groupName = trim((string) ($scout['sc_Group'] ?? ''));
        $groupNoted = false;
        if ($has('wdb_group_id') && $groupId <= 0 && $groups['byId']) {
            $nameKey = strtolower($groupName);
            if ($nameKey !== '' && isset($groups['byName'][$nameKey]) && count($groups['byName'][$nameKey]) > 1) {
                integrity_note($scoutStep, $reg . ' — group name matched more than one warrant group');
                $groupNoted = true;
            } else {
                $matched = integrity_unique($groups['byName'], $nameKey);
                if ($matched <= 0 && $parsed) {
                    $number = ltrim($parsed['group'], '0');
                    if ($number === '') {
                        $number = '0';
                    }
                    if (isset($groups['byNumber'][$number]) && count($groups['byNumber'][$number]) > 1) {
                        integrity_note($scoutStep, $reg . ' — register group number matched more than one warrant group');
                        $groupNoted = true;
                    } else {
                        $matched = integrity_unique($groups['byNumber'], $number);
                    }
                }
                if ($matched > 0) {
                    $groupId = $matched;
                    $set('wdb_group_id', 'i', $groupId);
                } elseif (!$groupNoted && ($groupName !== '' || $parsed)) {
                    integrity_note($scoutStep, $reg . ' — group name did not match a warrant group');
                }
            }
        }
        if ($groupId > 0 && $groupName === '' && isset($groups['byId'][$groupId])) {
            $groupName = $groups['byId'][$groupId]['name'];
            $set('sc_Group', 's', $groupName);
        }
        if ($has('school_name') && integrity_blank($scout['school_name'] ?? '') && $groupId > 0 && isset($groups['byId'][$groupId])) {
            $school = $groups['byId'][$groupId]['school'];
            if ($school !== '') {
                $set('school_name', 's', $school);
            }
        }

        // membership_year is synced from scout_census_payment in the census integrity step.
        if ($has('preferred_name') && integrity_blank($scout['preferred_name'] ?? '') && trim((string) $scout['sc_firstName']) !== '') {
            $set('preferred_name', 's', upper_text((string) $scout['sc_firstName']));
        }

        $status = (int) ($scout['sc_status'] ?? 1);
        $membership = (string) ($scout['membership_status'] ?? 'active');
        if ($has('membership_status')) {
            if (integrity_real_date($scout['left_date'] ?? '') && $membership === 'active') {
                $membership = 'left';
                $status = 0;
            }
            if ($status === 0 && $membership === 'active') {
                $membership = 'left';
            }
            if ($membership === 'aged_out') {
                // Aged out stays off the active roll, but profile login remains until an administrator marks Inactive.
                $status = 1;
                if ($has('archived_at') && !integrity_blank($scout['archived_at'] ?? '')) {
                    $set('archived_at', 's', null);
                }
            } elseif (in_array($membership, ['inactive', 'transferred', 'left'], true) && $status === 1) {
                $status = 0;
            }
            if ($membership !== (string) ($scout['membership_status'] ?? 'active')) {
                $set('membership_status', 's', $membership);
            }
        }
        if ($status !== (int) ($scout['sc_status'] ?? 1)) {
            $set('sc_status', 'i', $status);
        }

        if ($has('section_id') && (int) ($scout['section_id'] ?? 0) <= 0) {
            $sectionId = integrity_section_id_for_name($section, $byCode);
            if ($sectionId > 0) {
                $set('section_id', 'i', $sectionId);
            }
        }

        if ($has('sc_highestAwd') && integrity_blank($scout['sc_highestAwd'] ?? '') && !empty($earned[$reg])) {
            $bestName = '';
            $bestDate = '';
            $bestOrder = -1;
            foreach ($earned[$reg] as $pass) {
                $date = (string) $pass['CompleteDate'];
                $key = strtolower(trim((string) $pass['sca_Name']));
                $order = isset($awardCatalog[$key][0]) ? (int) $awardCatalog[$key][0]['order'] : 0;
                $better = $date > $bestDate || ($date === $bestDate && $order > $bestOrder);
                if ($bestName === '' || $better) {
                    $bestName = trim((string) $pass['sca_Name']);
                    $bestDate = $date;
                    $bestOrder = $order;
                }
            }
            if ($bestName !== '') {
                $set('sc_highestAwd', 's', $bestName);
            }
        }

        $years = $dob !== '' ? age_years_at($dob, date('Y-m-d')) : null;
        $archiveLimit = integrity_archive_age_limit($section);
        $archivedNow = false;
        $stillActive = $status === 1 && (!$has('membership_status') || $membership === 'active');
        if ($years !== null && $archiveLimit !== null && $years >= $archiveLimit && $stillActive) {
            $archivedNow = true;
            $membership = 'aged_out';
            $status = 1;
            if ($has('membership_status')) {
                $set('membership_status', 's', 'aged_out');
            }
            if (count($scoutStep['notes']) < 25) {
                $scoutStep['notes'][] = $reg . ' — marked aged out at ' . format_age_years($years) . ' years. ' . $section . ' ages out at ' . $archiveLimit . '. Profile login stays open until an administrator marks the scout inactive.';
            }
        } elseif ($years !== null && $stillActive && integrity_outside_band($section, $years)) {
            integrity_note($attentionStep, $reg . ' — active in ' . ($section !== '' ? $section : 'an unset section') . ' at ' . format_age_years($years) . ' years, outside that section age band');
        }

        $prepared[] = [
            'id' => $id,
            'reg' => $reg,
            'aged_out' => $archivedNow,
            'archive_years' => $years,
            'address' => trim((string) ($scout['sc_Address'] ?? '')),
            'section' => $section,
            'join' => integrity_real_date($scout['sc_JoinDate'] ?? '') ? (string) $scout['sc_JoinDate'] : '',
            'changes' => $changes,
            'emergency_name' => (string) ($scout['emergency_name'] ?? ''),
            'emergency_phone' => (string) ($scout['emergency_phone'] ?? ''),
            'emergency_relation' => (string) ($scout['emergency_relation'] ?? ''),
            'has_emergency' => $has('emergency_name'),
        ];
    }

    $addressByReg = [];
    foreach ($prepared as $row) {
        $addressByReg[$row['reg']] = $row['address'];
    }
    integrity_guardians($conn, $guardianStep, $addressByReg);

    $guardiansByReg = [];
    if (column_exists($conn, 'scout_guardian', 'sc_RegNo')) {
        foreach (integrity_rows($conn, 'SELECT * FROM scout_guardian ORDER BY is_primary DESC, is_emergency DESC, id') as $guardian) {
            $guardiansByReg[(string) $guardian['sc_RegNo']][] = $guardian;
        }
    }
    foreach ($prepared as $row) {
        $changes = $row['changes'];
        if ($row['has_emergency']) {
            $pool = $guardiansByReg[$row['reg']] ?? [];
            $source = null;
            foreach ($pool as $guardian) {
                if ((int) ($guardian['is_primary'] ?? 0) === 1) {
                    $source = $guardian;
                    break;
                }
            }
            if ($source === null) {
                foreach ($pool as $guardian) {
                    if ((int) ($guardian['is_emergency'] ?? 0) === 1) {
                        $source = $guardian;
                        break;
                    }
                }
            }
            if ($source) {
                $fillEmergency = [
                    'emergency_name' => upper_text((string) ($source['full_name'] ?? '')),
                    'emergency_phone' => trim((string) ($source['phone'] ?? '')),
                    'emergency_relation' => trim((string) ($source['relation'] ?? '')),
                ];
                foreach ($fillEmergency as $column => $value) {
                    if ($value !== '' && integrity_blank($row[$column] ?? '')) {
                        $changes[$column] = ['s', $value];
                    }
                }
            }
        }
        if ($changes && integrity_update_id($conn, 'scout', 'sc_Id', $row['id'], $changes)) {
            $scoutStep['updated']++;
            if (!empty($row['aged_out']) && function_exists('log_scout_activity')) {
                log_scout_activity($conn, $row['reg'], 'scout.aged_out', 'Marked aged out by system integrity at ' . format_age_years($row['archive_years']) . ' years');
            }
        }
    }

    integrity_section_history($conn, $historyStep, $prepared, $byCode);
    integrity_earned($conn, $awardStep, 'scoutaward', 'scaw_Id', 'sca_Name', 'award_id', $awardCatalog, $examinersById, $examinersByName, $prepared, true);
    integrity_earned($conn, $profStep, 'scoutprof', 'scpr_Id', 'scpr_Name', 'proficiency_id', $profCatalog, $examinersById, $examinersByName, $prepared, false);
    integrity_catalogue($conn, $catalogueStep, $byCode);
    integrity_examiners($conn, $conn_wdb, $examinerStep);
    integrity_photos($conn, $photoStep);
    integrity_events($conn, $eventStep);
    integrity_attention($conn, $attentionStep);

    $steps = [$regStep, $censusStep, $scoutStep, $historyStep, $awardStep, $profStep, $catalogueStep, $examinerStep, $guardianStep, $photoStep, $eventStep, $attentionStep];
    $updated = 0;
    $listed = 0;
    foreach ($steps as $step) {
        $updated += (int) $step['updated'];
        $listed += (int) $step['listed'];
    }
    return ['steps' => $steps, 'updated_total' => $updated, 'listed_total' => $listed];
}

/** @param array<string,string> $addressByReg */
function integrity_guardians(mysqli $conn, array &$step, array $addressByReg): void
{
    if (!column_exists($conn, 'scout_guardian', 'id')) {
        return;
    }
    $grouped = [];
    foreach (integrity_rows($conn, 'SELECT * FROM scout_guardian ORDER BY sc_RegNo, id') as $row) {
        $grouped[(string) $row['sc_RegNo']][] = $row;
    }
    foreach ($grouped as $reg => $rows) {
        $primaryIds = [];
        foreach ($rows as $row) {
            if ((int) ($row['is_primary'] ?? 0) === 1) {
                $primaryIds[] = (int) $row['id'];
            }
        }
        $keepPrimary = $primaryIds ? $primaryIds[0] : (int) $rows[0]['id'];
        $scoutAddress = $addressByReg[$reg] ?? '';
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $changes = [];
            $phone = trim((string) ($row['phone'] ?? ''));
            if ($phone === '') {
                $changes['phone'] = ['s', INTEGRITY_PHONE];
            }
            $address = trim((string) ($row['address'] ?? ''));
            if ($address === '') {
                $changes['address'] = ['s', integrity_address_default('', $scoutAddress)];
            }
            if (trim((string) ($row['relation'] ?? '')) === '') {
                $changes['relation'] = ['s', 'Parent'];
            }
            $isPrimary = (int) ($row['is_primary'] ?? 0);
            $wantPrimary = $id === $keepPrimary ? 1 : 0;
            if ($primaryIds === [] || count($primaryIds) > 1) {
                if ($isPrimary !== $wantPrimary) {
                    $changes['is_primary'] = ['i', $wantPrimary];
                }
            }
            if ($changes && integrity_update_id($conn, 'scout_guardian', 'id', $id, $changes)) {
                $step['updated']++;
            }
        }
    }
}

/** @param list<array<string,mixed>> $prepared @param array<string,int> $byCode */
function integrity_section_history(mysqli $conn, array &$step, array $prepared, array $byCode): void
{
    if (!column_exists($conn, 'scout_section_history', 'sc_RegNo')) {
        return;
    }
    $hasSectionId = column_exists($conn, 'scout_section_history', 'section_id');
    $byReg = [];
    foreach (integrity_rows($conn, 'SELECT * FROM scout_section_history ORDER BY sc_RegNo, started_on, id') as $row) {
        $byReg[(string) $row['sc_RegNo']][] = $row;
    }
    foreach ($prepared as $scout) {
        $reg = $scout['reg'];
        $rows = $byReg[$reg] ?? [];
        $section = trim((string) $scout['section']);
        if (!$rows) {
            if ($section === '') {
                integrity_note($step, $reg . ' — section is blank, so no history row was added');
                continue;
            }
            $started = $scout['join'] !== '' ? $scout['join'] : date('Y-m-d');
            $sectionId = integrity_section_id_for_name($section, $byCode);
            $notes = 'Backfilled by system integrity';
            $by = 'system';
            if ($hasSectionId) {
                $ok = integrity_exec(
                    $conn,
                    'INSERT INTO scout_section_history (sc_RegNo, section_name, section_id, started_on, notes, recorded_by) VALUES (?,?,?,?,?,?)',
                    'ssisss',
                    [$reg, $section, $sectionId > 0 ? $sectionId : null, $started, $notes, $by]
                );
            } else {
                $ok = integrity_exec(
                    $conn,
                    'INSERT INTO scout_section_history (sc_RegNo, section_name, started_on, notes, recorded_by) VALUES (?,?,?,?,?)',
                    'sssss',
                    [$reg, $section, $started, $notes, $by]
                );
            }
            if ($ok) {
                $step['updated']++;
            }
            continue;
        }
        $open = [];
        foreach ($rows as $row) {
            if (!integrity_real_date($row['ended_on'] ?? '')) {
                $open[] = $row;
            }
        }
        $keep = null;
        if (count($open) > 1) {
            $keep = $open[0];
            foreach ($open as $row) {
                $started = integrity_real_date($row['started_on'] ?? '') ? (string) $row['started_on'] : '';
                $keepStarted = $keep && integrity_real_date($keep['started_on'] ?? '') ? (string) $keep['started_on'] : '';
                if ($started > $keepStarted || ($started === $keepStarted && (int) $row['id'] > (int) $keep['id'])) {
                    $keep = $row;
                }
            }
            $closeOn = $keep && integrity_real_date($keep['started_on'] ?? '') ? (string) $keep['started_on'] : date('Y-m-d');
            foreach ($open as $row) {
                if ((int) $row['id'] === (int) $keep['id']) {
                    continue;
                }
                if (integrity_update_id($conn, 'scout_section_history', 'id', (int) $row['id'], ['ended_on' => ['s', $closeOn]])) {
                    $step['updated']++;
                }
            }
        } elseif (count($open) === 1) {
            $keep = $open[0];
        }
        if ($keep && $section !== '' && strcasecmp(trim((string) $keep['section_name']), $section) !== 0) {
            $changes = ['section_name' => ['s', $section]];
            if ($hasSectionId) {
                $sectionId = integrity_section_id_for_name($section, $byCode);
                if ($sectionId > 0) {
                    $changes['section_id'] = ['i', $sectionId];
                }
            }
            if (integrity_update_id($conn, 'scout_section_history', 'id', (int) $keep['id'], $changes)) {
                $step['updated']++;
                foreach ($rows as $index => $historyRow) {
                    if ((int) $historyRow['id'] === (int) $keep['id']) {
                        $rows[$index]['section_name'] = $section;
                        if (isset($changes['section_id'])) {
                            $rows[$index]['section_id'] = $changes['section_id'][1];
                        }
                    }
                }
            }
        }
        if ($hasSectionId) {
            foreach ($rows as $row) {
                if ((int) ($row['section_id'] ?? 0) > 0) {
                    continue;
                }
                $sectionId = integrity_section_id_for_name((string) ($row['section_name'] ?? ''), $byCode);
                if ($sectionId > 0 && integrity_update_id($conn, 'scout_section_history', 'id', (int) $row['id'], ['section_id' => ['i', $sectionId]])) {
                    $step['updated']++;
                }
            }
        }
    }
}

/**
 * @param array<string, list<array<string,mixed>>> $catalog
 * @param array<int, array<string,mixed>> $examinersById
 * @param array<string, list<int>> $examinersByName
 * @param list<array<string,mixed>> $prepared
 */
function integrity_earned(
    mysqli $conn,
    array &$step,
    string $table,
    string $idColumn,
    string $nameColumn,
    string $idLinkColumn,
    array $catalog,
    array $examinersById,
    array $examinersByName,
    array $prepared,
    bool $isAward
): void {
    $sectionByReg = [];
    $dobByReg = [];
    foreach ($prepared as $scout) {
        $sectionByReg[$scout['reg']] = (string) $scout['section'];
    }
    foreach (integrity_rows($conn, 'SELECT sc_RegNo, sc_DOB FROM scout') as $scout) {
        $dobByReg[(string) $scout['sc_RegNo']] = (string) ($scout['sc_DOB'] ?? '');
    }
    $rows = integrity_rows($conn, 'SELECT * FROM `' . $table . '`');
    foreach ($rows as $row) {
        $id = (int) ($row[$idColumn] ?? 0);
        $reg = trim((string) ($row['sc_RegNo'] ?? ''));
        $changes = [];
        $complete = (string) ($row['CompleteDate'] ?? '');
        if (integrity_bad_date($complete)) {
            $changes['CompleteDate'] = ['s', null];
            $complete = '';
        }
        $dob = $dobByReg[$reg] ?? '';
        if (integrity_real_date($complete) && integrity_real_date($dob)) {
            $ageText = age_at_date($dob, $complete);
            $ageYears = age_years_at($dob, $complete);
            if ($ageText !== '' && integrity_blank($row['age'] ?? '')) {
                $changes['age'] = ['s', $ageText];
            } elseif ($ageText !== '' && trim((string) ($row['age'] ?? '')) !== '' && trim((string) $row['age']) !== $ageText) {
                integrity_note($step, $reg . ' — stored age "' . trim((string) $row['age']) . '" differs from ' . $ageText . ' on ' . $complete);
            }
            if ($ageYears !== null && ($row['age_years'] === null || $row['age_years'] === '')) {
                $changes['age_years'] = ['s', number_format($ageYears, 2, '.', '')];
            }
        }
        $nameKey = strtolower(trim((string) ($row[$nameColumn] ?? '')));
        if (column_exists($conn, $table, $idLinkColumn) && (int) ($row[$idLinkColumn] ?? 0) <= 0 && $nameKey !== '') {
            $matches = $catalog[$nameKey] ?? [];
            if (!$isAward && count($matches) > 1) {
                $section = $sectionByReg[$reg] ?? '';
                $filtered = [];
                foreach ($matches as $item) {
                    if ($section !== '' && sections_match($section, (string) $item['section'])) {
                        $filtered[] = $item;
                    }
                }
                if ($filtered) {
                    $matches = $filtered;
                }
            }
            $ids = array_values(array_unique(array_map(static fn (array $item): int => (int) $item['id'], $matches)));
            if (count($ids) === 1) {
                $changes[$idLinkColumn] = ['i', $ids[0]];
            } elseif (count($ids) > 1) {
                integrity_note($step, $reg . ' — "' . trim((string) $row[$nameColumn]) . '" matched more than one catalogue row');
            }
        }
        $examinerId = (int) ($row['examiner_id'] ?? 0);
        $examName = strtolower(trim((string) ($row['examiner_name'] ?? '')));
        if ($examinerId <= 0 && $examName !== '' && isset($examinersByName[$examName]) && count($examinersByName[$examName]) === 1) {
            $examinerId = (int) $examinersByName[$examName][0];
            $changes['examiner_id'] = ['i', $examinerId];
        } elseif ($examinerId <= 0 && $examName !== '' && isset($examinersByName[$examName]) && count($examinersByName[$examName]) > 1) {
            integrity_note($step, $reg . ' — examiner name matched more than one examiner');
        }
        if ($examinerId > 0 && isset($examinersById[$examinerId])) {
            $examiner = $examinersById[$examinerId];
            if ((int) ($row['examiner_leader_id'] ?? 0) <= 0 && (int) ($examiner['wdb_leader_id'] ?? 0) > 0) {
                $changes['examiner_leader_id'] = ['i', (int) $examiner['wdb_leader_id']];
            }
            foreach (['examiner_name' => 'full_name', 'examiner_position' => 'position_name', 'examiner_warrant' => 'warrant_no'] as $dest => $src) {
                if (integrity_blank($row[$dest] ?? '') && trim((string) ($examiner[$src] ?? '')) !== '') {
                    $changes[$dest] = ['s', trim((string) $examiner[$src])];
                }
            }
        }
        if ($changes && integrity_update_id($conn, $table, $idColumn, $id, $changes)) {
            $step['updated']++;
        }
    }
}

/** @param array<string,int> $byCode */
function integrity_catalogue(mysqli $conn, array &$step, array $byCode): void
{
    foreach ([['sc_award', 'sca_Id', 'section_name'], ['sc_profeciency', 'scf_Id', 'Section']] as [$table, $idColumn, $nameColumn]) {
        foreach (integrity_rows($conn, 'SELECT * FROM `' . $table . '`') as $row) {
            $changes = [];
            $name = integrity_alias_section((string) ($row[$nameColumn] ?? ''));
            if ($name !== (string) ($row[$nameColumn] ?? '')) {
                $changes[$nameColumn] = ['s', $name];
            }
            if (column_exists($conn, $table, 'section_id') && (int) ($row['section_id'] ?? 0) <= 0) {
                $sectionId = integrity_section_id_for_name($name, $byCode);
                if ($sectionId > 0) {
                    $changes['section_id'] = ['i', $sectionId];
                }
            }
            if ($changes && integrity_update_id($conn, $table, $idColumn, (int) $row[$idColumn], $changes)) {
                $step['updated']++;
            }
        }
    }
    foreach (['sc_award', 'sc_profeciency'] as $table) {
        $min = integrity_count($conn, 'SELECT COUNT(*) FROM `' . $table . '` WHERE age_min_months IS NULL AND age_min_years IS NOT NULL');
        $max = integrity_count($conn, 'SELECT COUNT(*) FROM `' . $table . '` WHERE age_max_months IS NULL AND age_max_years IS NOT NULL');
        if ($min > 0) {
            $conn->query('UPDATE `' . $table . '` SET age_min_months = ROUND(age_min_years * 12) WHERE age_min_months IS NULL AND age_min_years IS NOT NULL');
            $step['updated'] += $min;
        }
        if ($max > 0) {
            $conn->query('UPDATE `' . $table . '` SET age_max_months = ROUND(age_max_years * 12) WHERE age_max_months IS NULL AND age_max_years IS NOT NULL');
            $step['updated'] += $max;
        }
    }
}

function integrity_examiners(mysqli $conn, ?mysqli $conn_wdb, array &$step): void
{
    $rows = integrity_rows($conn, 'SELECT * FROM badge_examiner');
    $leaderIds = [];
    foreach ($rows as $row) {
        $leaderId = (int) ($row['wdb_leader_id'] ?? 0);
        if ($leaderId > 0) {
            $leaderIds[] = $leaderId;
        }
    }
    $leaders = [];
    if ($conn_wdb instanceof mysqli && $leaderIds) {
        $leaders = integrity_warrant_leaders($conn_wdb, $leaderIds);
        if (!$leaders && $leaderIds) {
            integrity_note($step, 'Warrant leader details could not be read, so examiner blanks were filled from defaults only');
        }
    }
    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $leaderId = (int) ($row['wdb_leader_id'] ?? 0);
        $live = $leaders[$leaderId] ?? null;
        $changes = [];
        $copy = [
            'warrant_no' => 'warrant_no',
            'position_name' => 'position_name',
            'group_name' => 'group_name',
            'school_name' => 'school_name',
            'address' => 'address',
            'contact_number' => 'contact_number',
            'email_address' => 'email_address',
        ];
        if ($live) {
            foreach ($copy as $dest => $src) {
                if (integrity_blank($row[$dest] ?? '') && trim((string) ($live[$src] ?? '')) !== '') {
                    $value = trim((string) $live[$src]);
                    if ($dest === 'address') {
                        $value = upper_text($value);
                    }
                    $changes[$dest] = ['s', $value];
                    $row[$dest] = $value;
                }
            }
        }
        if (integrity_blank($row['contact_number'] ?? '')) {
            $changes['contact_number'] = ['s', INTEGRITY_PHONE];
        }
        if (integrity_blank($row['address'] ?? '')) {
            $changes['address'] = ['s', INTEGRITY_ADDRESS];
        }
        if (integrity_blank($row['photo_path'] ?? '') && $live) {
            $photo = '';
            if (trim((string) $live['leader_photo']) !== '') {
                $photo = warrant_photo_storage_path((string) $live['leader_photo'], 'leader');
            } elseif (trim((string) $live['profile_photo']) !== '') {
                $photo = warrant_photo_storage_path((string) $live['profile_photo'], 'profile');
            }
            if ($photo !== '') {
                $changes['photo_path'] = ['s', $photo];
            }
        }
        if ($changes && integrity_update_id($conn, 'badge_examiner', 'id', $id, $changes)) {
            $step['updated']++;
        }
    }
}

function integrity_photos(mysqli $conn, array &$step): void
{
    if (!column_exists($conn, 'sc_profilepic', 'scp_Id')) {
        return;
    }
    $dupGroups = integrity_count($conn, 'SELECT COUNT(*) FROM (SELECT sc_RegNo FROM sc_profilepic WHERE is_current = 1 GROUP BY sc_RegNo HAVING COUNT(*) > 1) d');
    if ($dupGroups > 0) {
        $conn->query('UPDATE sc_profilepic p
            INNER JOIN (
                SELECT sc_RegNo, MAX(scp_Id) AS keep_id
                FROM sc_profilepic
                WHERE is_current = 1
                GROUP BY sc_RegNo
                HAVING COUNT(*) > 1
            ) d ON d.sc_RegNo = p.sc_RegNo AND p.scp_Id <> d.keep_id
            SET p.is_current = 0
            WHERE p.is_current = 1');
        $step['updated'] += max(0, $conn->affected_rows);
    }
    foreach (integrity_rows($conn, 'SELECT scp_Id, sc_ProfPic FROM sc_profilepic WHERE is_current = 1') as $row) {
        $stored = str_replace('\\', '/', trim((string) ($row['sc_ProfPic'] ?? '')));
        if ($stored === '' || badge_web_url($stored) !== '') {
            continue;
        }
        $normalized = warrant_photo_storage_path($stored, 'profile');
        if ($normalized !== '' && $normalized !== $stored) {
            if (integrity_update_id($conn, 'sc_profilepic', 'scp_Id', (int) $row['scp_Id'], ['sc_ProfPic' => ['s', $normalized]])) {
                $step['updated']++;
            }
        }
    }
}

function integrity_events(mysqli $conn, array &$step): void
{
    if (!column_exists($conn, 'scout_event', 'id')) {
        return;
    }
    $end = integrity_count($conn, "SELECT COUNT(*) FROM scout_event WHERE ends_on IS NULL OR ends_on < '1900-01-01'");
    if ($end > 0 && $conn->query("UPDATE scout_event SET ends_on = starts_on WHERE starts_on >= '1900-01-01' AND (ends_on IS NULL OR ends_on < '1900-01-01')")) {
        $step['updated'] += max(0, $conn->affected_rows);
    }
    $clearNights = integrity_count($conn, 'SELECT COUNT(*) FROM scout_event WHERE is_night_stay = 0 AND (nights_count IS NULL OR nights_count > 0)');
    if ($clearNights > 0 && $conn->query('UPDATE scout_event SET nights_count = 0 WHERE is_night_stay = 0 AND (nights_count IS NULL OR nights_count > 0)')) {
        $step['updated'] += max(0, $conn->affected_rows);
    }
    $fillNights = integrity_count($conn, "SELECT COUNT(*) FROM scout_event WHERE is_night_stay = 1 AND nights_count IS NULL AND starts_on >= '1900-01-01' AND ends_on >= '1900-01-01'");
    if ($fillNights > 0 && $conn->query("UPDATE scout_event SET nights_count = GREATEST(DATEDIFF(ends_on, starts_on), 0) WHERE is_night_stay = 1 AND nights_count IS NULL AND starts_on >= '1900-01-01' AND ends_on >= '1900-01-01'")) {
        $step['updated'] += max(0, $conn->affected_rows);
    }
    if (!column_exists($conn, 'scout_attendance', 'id')) {
        return;
    }
    $attended = integrity_count($conn, "SELECT COUNT(*) FROM scout_attendance WHERE status = 'attended' AND nights_camped IS NULL");
    if ($attended > 0 && $conn->query("UPDATE scout_attendance a INNER JOIN scout_event e ON e.id = a.event_id SET a.nights_camped = IF(e.is_night_stay = 1, COALESCE(e.nights_count, 0), 0) WHERE a.status = 'attended' AND a.nights_camped IS NULL")) {
        $step['updated'] += max(0, $conn->affected_rows);
    }
    $other = integrity_count($conn, "SELECT COUNT(*) FROM scout_attendance WHERE status <> 'attended' AND (nights_camped IS NULL OR nights_camped > 0)");
    if ($other > 0 && $conn->query("UPDATE scout_attendance SET nights_camped = 0 WHERE status <> 'attended' AND (nights_camped IS NULL OR nights_camped > 0)")) {
        $step['updated'] += max(0, $conn->affected_rows);
    }
}

function integrity_attention(mysqli $conn, array &$step): void
{
    $checks = [
        ['Earned award has no matching scout', "SELECT COUNT(*) FROM scoutaward a LEFT JOIN scout s ON s.sc_RegNo = a.sc_RegNo WHERE s.sc_RegNo IS NULL"],
        ['Earned proficiency has no matching scout', "SELECT COUNT(*) FROM scoutprof a LEFT JOIN scout s ON s.sc_RegNo = a.sc_RegNo WHERE s.sc_RegNo IS NULL"],
        ['Duplicate earned award for the same scout and name', "SELECT COUNT(*) FROM (SELECT sc_RegNo, sca_Name FROM scoutaward GROUP BY sc_RegNo, sca_Name HAVING COUNT(*) > 1) d"],
        ['Duplicate earned proficiency for the same scout and name', "SELECT COUNT(*) FROM (SELECT sc_RegNo, scpr_Name FROM scoutprof GROUP BY sc_RegNo, scpr_Name HAVING COUNT(*) > 1) d"],
        ['Award examiner link has no parent row', "SELECT COUNT(*) FROM badge_examiner_award x LEFT JOIN badge_examiner e ON e.id = x.examiner_id LEFT JOIN sc_award a ON a.sca_Id = x.award_id WHERE e.id IS NULL OR a.sca_Id IS NULL"],
        ['Proficiency examiner link has no parent row', "SELECT COUNT(*) FROM badge_examiner_proficiency x LEFT JOIN badge_examiner e ON e.id = x.examiner_id LEFT JOIN sc_profeciency p ON p.scf_Id = x.proficiency_id WHERE e.id IS NULL OR p.scf_Id IS NULL"],
        ['Section history has no matching scout', "SELECT COUNT(*) FROM scout_section_history h LEFT JOIN scout s ON s.sc_RegNo = h.sc_RegNo WHERE s.sc_RegNo IS NULL"],
    ];
    if (column_exists($conn, 'award_required_badge', 'id')) {
        $checks[] = ['Required badge link has no parent row', "SELECT COUNT(*) FROM award_required_badge x LEFT JOIN sc_award a ON a.sca_Id = x.award_id LEFT JOIN sc_profeciency p ON p.scf_Id = x.proficiency_id WHERE a.sca_Id IS NULL OR p.scf_Id IS NULL"];
    }
    foreach ($checks as [$label, $sql]) {
        $count = integrity_count($conn, $sql);
        if ($count > 0) {
            integrity_note($step, $label . ': ' . $count);
        }
    }
}
