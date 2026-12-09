<?php
/**
 * Bulk scout CSV registration (template, parse, validate, insert + membership award).
 */

function ensure_scout_import_batch_table(mysqli $conn): void
{
    @$conn->query("CREATE TABLE IF NOT EXISTS `scout_import_batch` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `filename` VARCHAR(255) NOT NULL,
      `uploaded_by` VARCHAR(60) NOT NULL,
      `row_count` INT UNSIGNED NOT NULL DEFAULT 0,
      `success_count` INT UNSIGNED NOT NULL DEFAULT 0,
      `error_count` INT UNSIGNED NOT NULL DEFAULT 0,
      `status` ENUM('pending','completed','failed') NOT NULL DEFAULT 'pending',
      `error_log` TEXT NULL,
      `section_name` VARCHAR(50) NULL DEFAULT NULL,
      `result_json` LONGTEXT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `completed_at` DATETIME NULL DEFAULT NULL,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if (function_exists('column_exists')) {
        if (!column_exists($conn, 'scout_import_batch', 'section_name')) {
            @$conn->query('ALTER TABLE `scout_import_batch` ADD COLUMN `section_name` VARCHAR(50) NULL DEFAULT NULL AFTER `error_log`');
            column_exists($conn, 'scout_import_batch', 'section_name', true);
        }
        if (!column_exists($conn, 'scout_import_batch', 'result_json')) {
            @$conn->query('ALTER TABLE `scout_import_batch` ADD COLUMN `result_json` LONGTEXT NULL AFTER `section_name`');
            column_exists($conn, 'scout_import_batch', 'result_json', true);
        }
    }
}

/**
 * Load a bulk import batch (including row results) from scout_import_batch.
 *
 * @return array{batch_id:int,filename:string,section:string,success:int,failed:int,rows:list<array<string,string>>,status:string,uploaded_by:string,created_at:string,completed_at:string,row_count:int}|null
 */
function scout_bulk_batch_get(mysqli $conn, int $batchId): ?array
{
    ensure_scout_import_batch_table($conn);
    if ($batchId <= 0) {
        return null;
    }
    $stmt = $conn->prepare(
        'SELECT id, filename, uploaded_by, row_count, success_count, error_count, section_name, result_json, status, created_at, completed_at
         FROM scout_import_batch WHERE id = ? LIMIT 1'
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $batchId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }
    $rows = [];
    $json = (string) ($row['result_json'] ?? '');
    if ($json !== '') {
        $decoded = json_decode($json, true);
        if (is_array($decoded)) {
            foreach ($decoded as $item) {
                if (is_array($item)) {
                    $rows[] = array_map(static function ($v) {
                        return is_scalar($v) || $v === null ? (string) $v : '';
                    }, $item);
                }
            }
        }
    }
    return [
        'batch_id' => (int) $row['id'],
        'filename' => (string) ($row['filename'] ?? ''),
        'section' => (string) ($row['section_name'] ?? ''),
        'success' => (int) ($row['success_count'] ?? 0),
        'failed' => (int) ($row['error_count'] ?? 0),
        'rows' => $rows,
        'status' => (string) ($row['status'] ?? ''),
        'uploaded_by' => (string) ($row['uploaded_by'] ?? ''),
        'created_at' => (string) ($row['created_at'] ?? ''),
        'completed_at' => (string) ($row['completed_at'] ?? ''),
        'row_count' => (int) ($row['row_count'] ?? 0),
    ];
}

/**
 * Recent bulk import batches for the history table (newest first).
 *
 * @return list<array{batch_id:int,filename:string,uploaded_by:string,row_count:int,success:int,failed:int,section:string,status:string,created_at:string,completed_at:string,has_results:bool}>
 */
function scout_bulk_batch_list(mysqli $conn, int $limit = 100): array
{
    ensure_scout_import_batch_table($conn);
    $limit = max(1, min(500, $limit));
    $hasResultCol = function_exists('column_exists') && column_exists($conn, 'scout_import_batch', 'result_json');
    $hasSectionCol = function_exists('column_exists') && column_exists($conn, 'scout_import_batch', 'section_name');
    $resultExpr = $hasResultCol ? '(result_json IS NOT NULL AND result_json <> \'\')' : '0';
    $sectionExpr = $hasSectionCol ? 'section_name' : 'NULL';
    $sql = "SELECT id, filename, uploaded_by, row_count, success_count, error_count, {$sectionExpr} AS section_name,
                   status, created_at, completed_at, {$resultExpr} AS has_results
            FROM scout_import_batch
            ORDER BY id DESC
            LIMIT {$limit}";
    $res = @$conn->query($sql);
    if (!$res) {
        return [];
    }
    $out = [];
    while ($row = $res->fetch_assoc()) {
        $out[] = [
            'batch_id' => (int) ($row['id'] ?? 0),
            'filename' => (string) ($row['filename'] ?? ''),
            'uploaded_by' => (string) ($row['uploaded_by'] ?? ''),
            'row_count' => (int) ($row['row_count'] ?? 0),
            'success' => (int) ($row['success_count'] ?? 0),
            'failed' => (int) ($row['error_count'] ?? 0),
            'section' => (string) ($row['section_name'] ?? ''),
            'status' => (string) ($row['status'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'completed_at' => (string) ($row['completed_at'] ?? ''),
            'has_results' => !empty($row['has_results']),
        ];
    }
    $res->free();
    return $out;
}

/**
 * Canonical CSV headers for the downloadable template.
 * @return list<string>
 */
function scout_bulk_csv_headers(): array
{
    return [
        'firstname',
        'lastname',
        'name',
        'gender',
        'DOB',
        'date_of_joined',
        'date_passed_membership_badge',
        'section',
        'scout_group',
        'reg_no',
    ];
}

/**
 * @return list<string>
 */
function scout_bulk_result_headers(): array
{
    return array_merge(scout_bulk_csv_headers(), ['membership_award', 'status', 'error_message']);
}

function scout_bulk_csv_normalize_header(string $raw): string
{
    $h = strtolower(trim($raw));
    $h = preg_replace('/^\xEF\xBB\xBF/', '', $h) ?? $h;
    $h = str_replace([' ', '-'], '_', $h);
    $aliases = [
        'firstname' => 'firstname',
        'first_name' => 'firstname',
        'sc_firstname' => 'firstname',
        'lastname' => 'lastname',
        'last_name' => 'lastname',
        'surname' => 'lastname',
        'sc_lastname' => 'lastname',
        'name' => 'name',
        'full_name' => 'name',
        'fullname' => 'name',
        'gender' => 'gender',
        'sex' => 'gender',
        'sc_gender' => 'gender',
        'dob' => 'DOB',
        'date_of_birth' => 'DOB',
        'birth_date' => 'DOB',
        'sc_dob' => 'DOB',
        'date_of_joined' => 'date_of_joined',
        'join_date' => 'date_of_joined',
        'joined' => 'date_of_joined',
        'sc_joindate' => 'date_of_joined',
        'date_passed_membership_badge' => 'date_passed_membership_badge',
        'membership_badge_date' => 'date_passed_membership_badge',
        'passed_membership_badge' => 'date_passed_membership_badge',
        'membership_date' => 'date_passed_membership_badge',
        'section' => 'section',
        'sc_section' => 'section',
        'scout_group' => 'scout_group',
        'group' => 'scout_group',
        'group_name' => 'scout_group',
        'sc_group' => 'scout_group',
        'reg_no' => 'reg_no',
        'register_no' => 'reg_no',
        'registration_number' => 'reg_no',
        'sc_regno' => 'reg_no',
        'reg' => 'reg_no',
    ];
    return $aliases[$h] ?? $h;
}

/**
 * Split a combined name like Excel TEXTBEFORE/TEXTAFTER(TRIM(A2)," ",-1).
 * No error is raised for this split.
 *
 * @return array{first:string,last:string}
 */
function scout_bulk_split_full_name(string $full): array
{
    $full = trim(preg_replace('/\s+/u', ' ', trim($full)) ?? trim($full));
    if ($full === '') {
        return ['first' => '', 'last' => ''];
    }
    $pos = mb_strrpos($full, ' ', 0, 'UTF-8');
    if ($pos === false) {
        // Single token: keep last name filled so required-name validation can pass.
        return ['first' => '.', 'last' => upper_text($full)];
    }
    $first = trim(mb_substr($full, 0, $pos, 'UTF-8'));
    $last = trim(mb_substr($full, $pos + 1, null, 'UTF-8'));
    if ($first === '') {
        $first = '.';
    }
    if ($last === '') {
        $last = '.';
    }
    return ['first' => upper_text($first), 'last' => upper_text($last)];
}

function scout_bulk_gender_label(string $raw): string
{
    $g = strtolower(trim($raw));
    if ($g === 'f' || $g === 'female') {
        return 'Female';
    }
    if ($g === 'm' || $g === 'male') {
        return 'Male';
    }
    return '';
}

/**
 * Parse YYYY-MM-DD (also accepts common Excel-ish day/month/year).
 */
function scout_bulk_parse_date(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        return '';
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m)) {
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $raw : '';
    }
    if (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})$/', $raw, $m)) {
        $d = (int) $m[1];
        $mo = (int) $m[2];
        $y = (int) $m[3];
        // Prefer DMY (Sri Lanka); if month>12 and day<=12, treat as MDY.
        if ($mo > 12 && $d <= 12) {
            $tmp = $d;
            $d = $mo;
            $mo = $tmp;
        }
        if (checkdate($mo, $d, $y)) {
            return sprintf('%04d-%02d-%02d', $y, $mo, $d);
        }
    }
    return '';
}

/**
 * Match scout_group CSV value to a WDB group (exact name, contains, or unique group number).
 *
 * @param list<array<string,mixed>> $groups
 * @return array{ok:bool,group?:array<string,mixed>,error?:string}
 */
function scout_bulk_match_group(array $groups, string $raw): array
{
    $raw = trim($raw);
    if ($raw === '') {
        return ['ok' => false, 'error' => 'Scout group is required.'];
    }
    $rawLower = mb_strtolower($raw, 'UTF-8');

    foreach ($groups as $g) {
        if (mb_strtolower((string) ($g['name'] ?? ''), 'UTF-8') === $rawLower) {
            return ['ok' => true, 'group' => $g];
        }
    }

    $contains = [];
    foreach ($groups as $g) {
        $name = (string) ($g['name'] ?? '');
        if ($name !== '' && mb_stripos($name, $raw, 0, 'UTF-8') !== false) {
            $contains[] = $g;
        }
    }
    if (count($contains) === 1) {
        return ['ok' => true, 'group' => $contains[0]];
    }
    if (count($contains) > 1) {
        return ['ok' => false, 'error' => 'Scout group "' . $raw . '" matches more than one group. Use the full group name.'];
    }

    $num = preg_replace('/\D+/', '', $raw);
    if ($num !== '' && (ctype_digit(trim($raw)) || preg_match('/^\d+[A-Za-z]*$/i', trim($raw)))) {
        $byNo = [];
        foreach ($groups as $g) {
            $gNo = (string) ($g['group_no'] ?? group_number_from_name((string) ($g['name'] ?? '')));
            if ($gNo !== '' && $gNo === $num) {
                $byNo[] = $g;
            }
        }
        if (count($byNo) === 1) {
            return ['ok' => true, 'group' => $byNo[0]];
        }
        if (count($byNo) > 1) {
            return ['ok' => false, 'error' => 'Group number ' . $num . ' matches more than one Scout group. Use the full group name.'];
        }
    }

    return ['ok' => false, 'error' => 'Scout group "' . $raw . '" was not found in the Warrant DB group list.'];
}

/**
 * Active awards whose name contains "Membership".
 *
 * @return list<array<string,mixed>>
 */
function scout_bulk_membership_awards(mysqli $conn): array
{
    ensure_programme_schema($conn);
    $out = [];
    $res = @$conn->query("SELECT * FROM sc_award
        WHERE COALESCE(is_active,1)=1
          AND sca_Name LIKE '%Membership%'
        ORDER BY section_name, sca_Name");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $out[] = $row;
        }
        $res->free();
    }
    return $out;
}

/**
 * Parse uploaded scout bulk CSV.
 *
 * @return array{ok:bool,error?:string,rows?:list<array<string,string>>}
 */
function scout_bulk_parse_csv(string $path): array
{
    if (!is_readable($path)) {
        return ['ok' => false, 'error' => 'Could not read the uploaded file.'];
    }
    $raw = file_get_contents($path);
    if ($raw === false || trim($raw) === '') {
        return ['ok' => false, 'error' => 'The CSV file is empty.'];
    }
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
    $delimiter = (substr_count($raw, ';') > substr_count($raw, ',')) ? ';' : ',';
    $fh = fopen('php://memory', 'r+b');
    if (!$fh) {
        return ['ok' => false, 'error' => 'Could not open the uploaded file.'];
    }
    fwrite($fh, $raw);
    rewind($fh);
    $headerLine = fgetcsv($fh, 0, $delimiter);
    if ($headerLine === false || $headerLine === [null] || $headerLine === []) {
        fclose($fh);
        return ['ok' => false, 'error' => 'Missing CSV header row.'];
    }
    $map = [];
    foreach ($headerLine as $i => $label) {
        $canon = scout_bulk_csv_normalize_header((string) $label);
        if ($canon !== '') {
            $map[$i] = $canon;
        }
    }
    $fields = array_values($map);
    $hasNames = in_array('firstname', $fields, true) || in_array('lastname', $fields, true) || in_array('name', $fields, true);
    $required = ['gender', 'DOB', 'date_of_joined', 'date_passed_membership_badge', 'section', 'scout_group'];
    foreach ($required as $need) {
        if (!in_array($need, $fields, true)) {
            fclose($fh);
            return ['ok' => false, 'error' => 'CSV must include a "' . $need . '" column.'];
        }
    }
    if (!$hasNames) {
        fclose($fh);
        return ['ok' => false, 'error' => 'CSV must include firstname/lastname columns, or a single name column.'];
    }

    $blank = [
        'firstname' => '',
        'lastname' => '',
        'name' => '',
        'gender' => '',
        'DOB' => '',
        'date_of_joined' => '',
        'date_passed_membership_badge' => '',
        'section' => '',
        'scout_group' => '',
        'reg_no' => '',
        '_line' => '',
    ];
    $rows = [];
    $lineNo = 1;
    while (($cols = fgetcsv($fh, 0, $delimiter)) !== false) {
        $lineNo++;
        if ($cols === [null] || $cols === []) {
            continue;
        }
        $allEmpty = true;
        foreach ($cols as $c) {
            if (trim((string) $c) !== '') {
                $allEmpty = false;
                break;
            }
        }
        if ($allEmpty) {
            continue;
        }
        $row = $blank;
        $row['_line'] = (string) $lineNo;
        foreach ($map as $i => $key) {
            if (!array_key_exists($key, $row)) {
                continue;
            }
            $row[$key] = trim((string) ($cols[$i] ?? ''));
        }
        $rows[] = $row;
        if (count($rows) > 1000) {
            fclose($fh);
            return ['ok' => false, 'error' => 'CSV has more than 1000 data rows. Split the file and upload in batches.'];
        }
    }
    fclose($fh);
    if (!$rows) {
        return ['ok' => false, 'error' => 'No data rows found under the header.'];
    }
    return ['ok' => true, 'rows' => $rows];
}

/**
 * Normalize first/last names from row (split combined name silently when needed).
 *
 * @param array<string,string> $row
 * @return array{first:string,last:string}
 */
function scout_bulk_resolve_names(array $row): array
{
    $first = trim((string) ($row['firstname'] ?? ''));
    $last = trim((string) ($row['lastname'] ?? ''));
    if ($first !== '' || $last !== '') {
        return ['first' => upper_text($first), 'last' => upper_text($last)];
    }
    return scout_bulk_split_full_name((string) ($row['name'] ?? ''));
}

/**
 * Insert one scout + membership award. Returns result for the output CSV row.
 *
 * @param array<string,string> $row
 * @param array<string,mixed> $award
 * @param array<string,mixed> $exam examiner_bind_payload
 * @param list<array<string,mixed>> $groups
 * @param array<string,true> $usedRegs regs already used in this batch (by ref)
 * @return array<string,string>
 */
function scout_bulk_process_row(
    mysqli $conn,
    array $row,
    array $award,
    array $exam,
    array $groups,
    string $fileSectionNorm,
    string $fileSectionCode,
    string $district,
    int &$nextSerial,
    array &$usedRegs,
    bool $enforceRegRule = true
): array {
    $selectedAwardName = trim((string) ($award['sca_Name'] ?? ''));
    $out = [
        'firstname' => (string) ($row['firstname'] ?? ''),
        'lastname' => (string) ($row['lastname'] ?? ''),
        'name' => (string) ($row['name'] ?? ''),
        'gender' => (string) ($row['gender'] ?? ''),
        'DOB' => (string) ($row['DOB'] ?? ''),
        'date_of_joined' => (string) ($row['date_of_joined'] ?? ''),
        'date_passed_membership_badge' => (string) ($row['date_passed_membership_badge'] ?? ''),
        'section' => (string) ($row['section'] ?? ''),
        'scout_group' => (string) ($row['scout_group'] ?? ''),
        'reg_no' => (string) ($row['reg_no'] ?? ''),
        'membership_award' => $selectedAwardName,
        'status' => 'error',
        'error_message' => '',
    ];

    $names = scout_bulk_resolve_names($row);
    $out['firstname'] = $names['first'];
    $out['lastname'] = $names['last'];
    if ($out['name'] === '' && ($names['first'] !== '' || $names['last'] !== '')) {
        $out['name'] = trim($names['first'] . ' ' . $names['last']);
    }

    $err = null;
    if (!validate_person_name($names['first'], 'First name', $err)) {
        $out['error_message'] = $err ?? 'First name is invalid.';
        return $out;
    }
    if (!validate_person_name($names['last'], 'Last name', $err)) {
        $out['error_message'] = $err ?? 'Last name is invalid.';
        return $out;
    }

    $genderLabel = scout_bulk_gender_label((string) ($row['gender'] ?? ''));
    if ($genderLabel === '') {
        $out['error_message'] = 'Gender must be M/F or Male/Female.';
        return $out;
    }
    $genderCode = gender_code_from_label($genderLabel);

    $dob = scout_bulk_parse_date((string) ($row['DOB'] ?? ''));
    if ($dob === '') {
        $out['error_message'] = 'DOB is required and must be a valid date (YYYY-MM-DD).';
        return $out;
    }
    $join = scout_bulk_parse_date((string) ($row['date_of_joined'] ?? ''));
    if ($join === '') {
        $out['error_message'] = 'date_of_joined is required and must be a valid date (YYYY-MM-DD).';
        return $out;
    }
    $passed = scout_bulk_parse_date((string) ($row['date_passed_membership_badge'] ?? ''));
    if ($passed === '') {
        $out['error_message'] = 'date_passed_membership_badge is required and must be a valid date (YYYY-MM-DD).';
        return $out;
    }
    if ($passed < $dob) {
        $out['error_message'] = 'Membership badge date cannot be before date of birth.';
        return $out;
    }

    $rowSectionRaw = trim((string) ($row['section'] ?? ''));
    $rowSectionNorm = normalize_scout_section($rowSectionRaw);
    $rowSectionCode = scout_section_code_from_name($rowSectionNorm);
    if ($rowSectionCode === '' || !is_valid_scout_section($rowSectionNorm)) {
        $out['error_message'] = 'Section must be Supipi, Singithi, Cub, Junior Scout, Senior Scout, or Rover.';
        return $out;
    }
    if ($rowSectionNorm !== $fileSectionNorm) {
        $out['error_message'] = 'Section must be "' . $fileSectionNorm . '" for every row in this file.';
        return $out;
    }

    // Section + membership award age bands are measured on the badge passed date (not join date).
    $sectionAgeErr = scout_section_age_failure($dob, $passed, $rowSectionNorm);
    if ($sectionAgeErr !== null) {
        $out['error_message'] = $sectionAgeErr;
        return $out;
    }
    $awardAgeErr = function_exists('award_age_failure')
        ? award_age_failure($award, $dob, $passed)
        : age_limit_failure(
            $dob,
            $passed,
            stored_age_months($award, 'age_min'),
            stored_age_months($award, 'age_max'),
            'award'
        );
    if ($awardAgeErr !== null) {
        $out['error_message'] = $awardAgeErr;
        return $out;
    }

    $groupMatch = scout_bulk_match_group($groups, (string) ($row['scout_group'] ?? ''));
    if (empty($groupMatch['ok'])) {
        $out['error_message'] = $groupMatch['error'] ?? 'Scout group not found.';
        return $out;
    }
    /** @var array<string,mixed> $group */
    $group = $groupMatch['group'];
    $groupName = (string) ($group['name'] ?? '');
    $groupNo = (string) ($group['group_no'] ?? group_number_from_name($groupName));
    $gid = (int) ($group['id'] ?? 0);
    if ($gid <= 0 || $groupNo === '') {
        $out['error_message'] = 'Scout group has no usable group number for a register number.';
        return $out;
    }

    $providedReg = trim((string) ($row['reg_no'] ?? ''));
    $builtReg = '';
    if ($providedReg !== '') {
        if ($enforceRegRule) {
            $regErr = null;
            if (!validate_scout_reg_no($providedReg, $regErr)) {
                $out['error_message'] = $regErr ?? 'Register number format is invalid.';
                return $out;
            }
            $parts = parse_scout_reg_no($providedReg);
            if (!$parts) {
                $out['error_message'] = 'Register number format is invalid.';
                return $out;
            }
            if (strtoupper((string) $parts['section_code']) !== strtoupper($fileSectionCode)) {
                $out['error_message'] = 'Register number section code does not match this file’s section (' . $fileSectionCode . ').';
                return $out;
            }
            if (strtoupper((string) $parts['gender_code']) !== $genderCode) {
                $out['error_message'] = 'Register number gender code does not match the gender column.';
                return $out;
            }
            if ((string) $parts['group'] !== $groupNo) {
                $out['error_message'] = 'Register number group segment (' . $parts['group'] . ') does not match scout group number ' . $groupNo . '.';
                return $out;
            }
            // Normalize casing via rebuild
            $builtReg = build_scout_reg_no(
                (string) $parts['district'],
                (string) $parts['group'],
                (string) $parts['serial'],
                (string) $parts['year'],
                (string) $parts['section_code'],
                (string) $parts['gender_code']
            );
        } else {
            // Rule disabled: keep provided register number as-is; uniqueness is still checked below.
            $builtReg = $providedReg;
        }
    } else {
        $year = (int) substr($join, 0, 4);
        if ($year < 1990 || $year > ((int) date('Y') + 1)) {
            $year = (int) date('Y');
        }
        // Find next free serial (skip collisions with DB + this batch).
        $attempts = 0;
        do {
            $serial = $nextSerial;
            $nextSerial++;
            $builtReg = build_scout_reg_no($district, $groupNo, $serial, $year, $fileSectionCode, $genderCode);
            $attempts++;
            if ($attempts > 5000) {
                $out['error_message'] = 'Could not allocate a free register number.';
                return $out;
            }
        } while (isset($usedRegs[$builtReg]) || scout_bulk_reg_exists($conn, $builtReg));
    }

    if (isset($usedRegs[$builtReg])) {
        $out['error_message'] = 'Register number ' . $builtReg . ' is duplicated in this CSV.';
        return $out;
    }
    if (scout_bulk_reg_exists($conn, $builtReg)) {
        $out['error_message'] = 'Register number ' . $builtReg . ' already exists.';
        return $out;
    }

    // Soft duplicate: same name + DOB already on register.
    if (scout_bulk_soft_duplicate($conn, $names['first'], $names['last'], $dob)) {
        $out['error_message'] = 'A scout with the same name and date of birth already exists.';
        return $out;
    }

    $phone = integrity_phone_default('');
    $address = integrity_address_default('');
    $by = current_username();
    $status = 1;
    $hasExtra = column_exists($conn, 'scout', 'wdb_group_id');
    $email = '';
    $preferred = '';
    $patrol = '';
    $school = '';
    $grade = '';
    $emName = '';
    $emPhone = '';
    $emRel = '';

    $conn->begin_transaction();
    try {
        if ($hasExtra) {
            $sql = 'INSERT INTO scout (
                sc_RegNo, sc_firstName, sc_lastName, sc_Address, sc_Telephone, sc_Email, sc_Section,
                sc_DOB, sc_Gender, sc_Group, wdb_group_id, sc_JoinDate, sc_status, membership_status,
                preferred_name, patrol_name, school_name, grade_class,
                emergency_name, emergency_phone, emergency_relation,
                sc_createdBy, sc_updatedBy
            ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new RuntimeException('Could not prepare scout insert.');
            }
            $ms = 'active';
            $stmt->bind_param(
                'ssssssssssisissssssssss',
                $builtReg,
                $names['first'],
                $names['last'],
                $address,
                $phone,
                $email,
                $rowSectionNorm,
                $dob,
                $genderLabel,
                $groupName,
                $gid,
                $join,
                $status,
                $ms,
                $preferred,
                $patrol,
                $school,
                $grade,
                $emName,
                $emPhone,
                $emRel,
                $by,
                $by
            );
        } else {
            $sql = 'INSERT INTO scout (sc_RegNo, sc_firstName, sc_lastName, sc_Address, sc_Telephone, sc_Email, sc_Section, sc_DOB, sc_Gender, sc_Group, sc_JoinDate, sc_status, sc_createdBy, sc_updatedBy)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new RuntimeException('Could not prepare scout insert.');
            }
            $stmt->bind_param(
                'sssssssssssiss',
                $builtReg,
                $names['first'],
                $names['last'],
                $address,
                $phone,
                $email,
                $rowSectionNorm,
                $dob,
                $genderLabel,
                $groupName,
                $join,
                $status,
                $by,
                $by
            );
        }
        if (!$stmt->execute()) {
            $dbErr = $stmt->error;
            $stmt->close();
            throw new RuntimeException($dbErr !== '' ? $dbErr : 'Scout insert failed.');
        }
        $stmt->close();

        if (column_exists($conn, 'scout_section_history', 'sc_RegNo')) {
            $h = $conn->prepare('INSERT INTO scout_section_history (sc_RegNo, section_name, started_on, recorded_by) VALUES (?,?,?,?)');
            if ($h) {
                $h->bind_param('ssss', $builtReg, $rowSectionNorm, $join, $by);
                $h->execute();
                $h->close();
            }
        }

        $age = age_at_date($dob, $passed);
        $years = age_years_at($dob, $passed);
        $awardIns = insert_scout_award_record($conn, $builtReg, $award, $passed, $age, $years, $exam, $by);
        if (empty($awardIns['ok'])) {
            throw new RuntimeException($awardIns['error'] ?? 'Membership award insert failed.');
        }
        $awardName = (string) ($awardIns['name'] ?? ($award['sca_Name'] ?? ''));
        $exName = (string) ($exam['examiner_name'] ?? '');

        log_scout_activity($conn, $builtReg, 'scout.create', 'Scout registered (bulk CSV)');
        log_scout_activity($conn, $builtReg, 'award.add', 'Award assigned (bulk): ' . $awardName . ' (examiner: ' . $exName . ')', [
            'passed' => $passed,
            'age' => $age,
            'examiner' => $exName,
            'award_id' => (int) ($awardIns['award_id'] ?? ($award['sca_Id'] ?? 0)),
            'bulk' => 1,
        ]);

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        $out['error_message'] = 'Insert failed: ' . $e->getMessage();
        return $out;
    }

    $usedRegs[$builtReg] = true;
    $out['reg_no'] = $builtReg;
    $out['membership_award'] = $awardName !== '' ? $awardName : $selectedAwardName;
    $out['status'] = 'ok';
    $out['error_message'] = '';
    return $out;
}

function scout_bulk_reg_exists(mysqli $conn, string $reg): bool
{
    $chk = $conn->prepare('SELECT sc_Id FROM scout WHERE sc_RegNo = ? LIMIT 1');
    if (!$chk) {
        return false;
    }
    $chk->bind_param('s', $reg);
    $chk->execute();
    $chk->store_result();
    $exists = $chk->num_rows > 0;
    $chk->close();
    return $exists;
}

function scout_bulk_soft_duplicate(mysqli $conn, string $first, string $last, string $dob): bool
{
    $stmt = $conn->prepare('SELECT sc_Id FROM scout WHERE UPPER(TRIM(sc_firstName)) = ? AND UPPER(TRIM(sc_lastName)) = ? AND sc_DOB = ? LIMIT 1');
    if (!$stmt) {
        return false;
    }
    $f = mb_strtoupper(trim($first), 'UTF-8');
    $l = mb_strtoupper(trim($last), 'UTF-8');
    $stmt->bind_param('sss', $f, $l, $dob);
    $stmt->execute();
    $stmt->store_result();
    $exists = $stmt->num_rows > 0;
    $stmt->close();
    return $exists;
}

/**
 * Run the full bulk import.
 *
 * @param list<array<string,string>> $rows
 * @param list<array<string,mixed>> $groups
 * @return array{ok:bool,error?:string,results?:list<array<string,string>>,success:int,failed:int,section?:string,batch_id?:int}
 */
function scout_bulk_import(
    mysqli $conn,
    array $rows,
    array $groups,
    int $awardId,
    int $examinerId,
    string $filename = 'upload.csv',
    bool $enforceRegRule = true
): array {
    ensure_scout_import_batch_table($conn);
    ensure_programme_schema($conn);
    ensure_examiner_schema($conn);

    if (!$rows) {
        return ['ok' => false, 'error' => 'No data rows to import.', 'success' => 0, 'failed' => 0];
    }

    // One section for the whole file.
    $sections = [];
    foreach ($rows as $row) {
        $raw = trim((string) ($row['section'] ?? ''));
        if ($raw === '') {
            continue;
        }
        $norm = normalize_scout_section($raw);
        $code = scout_section_code_from_name($norm);
        if ($code === '' || !is_valid_scout_section($norm)) {
            return ['ok' => false, 'error' => 'Invalid section value in CSV: "' . $raw . '".', 'success' => 0, 'failed' => 0];
        }
        $sections[$norm] = true;
    }
    if (count($sections) === 0) {
        return ['ok' => false, 'error' => 'Every data row must include a section.', 'success' => 0, 'failed' => 0];
    }
    if (count($sections) > 1) {
        return ['ok' => false, 'error' => 'One CSV file may contain only one section. Found: ' . implode(', ', array_keys($sections)) . '.', 'success' => 0, 'failed' => 0];
    }
    $fileSectionNorm = array_key_first($sections);
    $fileSectionCode = scout_section_code_from_name($fileSectionNorm);

    // Resolve the selected catalogue award by id (source of truth), then confirm it is a Membership award.
    $award = null;
    if ($awardId > 0) {
        $ast = $conn->prepare('SELECT * FROM sc_award WHERE sca_Id = ? AND COALESCE(is_active,1) = 1 LIMIT 1');
        if ($ast) {
            $ast->bind_param('i', $awardId);
            $ast->execute();
            $award = $ast->get_result()->fetch_assoc() ?: null;
            $ast->close();
        }
    }
    if (!$award) {
        return ['ok' => false, 'error' => 'Choose a Membership award from the list.', 'success' => 0, 'failed' => 0];
    }
    $awardNameCheck = (string) ($award['sca_Name'] ?? '');
    if (stripos($awardNameCheck, 'Membership') === false) {
        return ['ok' => false, 'error' => 'Selected award must be a Membership award (name contains “Membership”).', 'success' => 0, 'failed' => 0];
    }

    $exam = examiner_bind_payload($conn, $examinerId);
    if (!$exam) {
        return ['ok' => false, 'error' => 'Choose a badge examiner for this upload.', 'success' => 0, 'failed' => 0];
    }
    // Prefer eligibility when links exist; still allow if examiner is active and award has no linked examiners.
    $linked = fetch_examiners_for_award($conn, $awardId);
    if ($linked && !examiner_is_eligible_for_award($conn, $examinerId, $awardId)) {
        return ['ok' => false, 'error' => 'That examiner is not allowed to pass the selected Membership award.', 'success' => 0, 'failed' => 0];
    }

    $district = scout_district_reg_no($conn);
    $nextSerial = next_scout_serial($conn, $district);
    $usedRegs = [];
    $results = [];
    $success = 0;
    $failed = 0;

    $by = current_username();
    $batchId = 0;
    $ins = $conn->prepare('INSERT INTO scout_import_batch (filename, uploaded_by, row_count, status) VALUES (?,?,?,\'pending\')');
    if ($ins) {
        $rowCount = count($rows);
        $ins->bind_param('ssi', $filename, $by, $rowCount);
        if ($ins->execute()) {
            $batchId = (int) $conn->insert_id;
        }
        $ins->close();
    }

    foreach ($rows as $row) {
        $result = scout_bulk_process_row(
            $conn,
            $row,
            $award,
            $exam,
            $groups,
            $fileSectionNorm,
            $fileSectionCode,
            $district,
            $nextSerial,
            $usedRegs,
            $enforceRegRule
        );
        $results[] = $result;
        if (($result['status'] ?? '') === 'ok') {
            $success++;
        } else {
            $failed++;
        }
    }

    if ($batchId > 0) {
        $status = $success > 0 ? 'completed' : 'failed';
        $summary = 'section=' . $fileSectionNorm . '; award=' . (string) ($award['sca_Name'] ?? '') . '; examiner=' . (string) ($exam['examiner_name'] ?? '');
        $resultJson = json_encode($results, JSON_UNESCAPED_UNICODE);
        if ($resultJson === false) {
            $resultJson = '[]';
        }
        if (column_exists($conn, 'scout_import_batch', 'result_json') && column_exists($conn, 'scout_import_batch', 'section_name')) {
            $upd = $conn->prepare('UPDATE scout_import_batch SET success_count=?, error_count=?, status=?, error_log=?, section_name=?, result_json=?, completed_at=NOW() WHERE id=?');
            if ($upd) {
                $upd->bind_param('iissssi', $success, $failed, $status, $summary, $fileSectionNorm, $resultJson, $batchId);
                $upd->execute();
                $upd->close();
            }
        } else {
            $upd = $conn->prepare('UPDATE scout_import_batch SET success_count=?, error_count=?, status=?, error_log=?, completed_at=NOW() WHERE id=?');
            if ($upd) {
                $upd->bind_param('iissi', $success, $failed, $status, $summary, $batchId);
                $upd->execute();
                $upd->close();
            }
        }
    }

    return [
        'ok' => true,
        'results' => $results,
        'success' => $success,
        'failed' => $failed,
        'section' => $fileSectionNorm,
        'batch_id' => $batchId,
    ];
}
