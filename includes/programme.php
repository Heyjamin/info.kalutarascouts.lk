<?php
/**
 * Award and proficiency catalogue, uploads, eligibility, and scout records.
 * Loaded from helpers.php.
 */

function ensure_programme_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $columns = [
        ['sc_award', 'age_min_years', 'DECIMAL(4,1) NULL DEFAULT NULL'],
        ['sc_award', 'age_max_years', 'DECIMAL(4,1) NULL DEFAULT NULL'],
        ['sc_award', 'age_min_months', 'SMALLINT UNSIGNED NULL DEFAULT NULL'],
        ['sc_award', 'age_max_months', 'SMALLINT UNSIGNED NULL DEFAULT NULL'],
        ['sc_award', 'sort_order', 'SMALLINT UNSIGNED NOT NULL DEFAULT 0'],
        ['sc_award', 'min_service_months', 'SMALLINT UNSIGNED NOT NULL DEFAULT 0'],
        ['sc_award', 'is_active', 'TINYINT(1) NOT NULL DEFAULT 1'],
        ['sc_profeciency', 'is_active', 'TINYINT(1) NOT NULL DEFAULT 1'],
        ['sc_profeciency', 'age_min_years', 'DECIMAL(4,1) NULL DEFAULT NULL'],
        ['sc_profeciency', 'age_max_years', 'DECIMAL(4,1) NULL DEFAULT NULL'],
        ['sc_profeciency', 'age_min_months', 'SMALLINT UNSIGNED NULL DEFAULT NULL'],
        ['sc_profeciency', 'age_max_months', 'SMALLINT UNSIGNED NULL DEFAULT NULL'],
        ['scoutaward', 'age_years', 'DECIMAL(6,2) NULL DEFAULT NULL'],
        ['scoutaward', 'award_id', 'INT UNSIGNED NULL DEFAULT NULL'],
        ['scoutprof', 'age_years', 'DECIMAL(6,2) NULL DEFAULT NULL'],
    ];
    foreach ($columns as [$table, $column, $definition]) {
        if (!column_exists($conn, $table, $column)) {
            if ($conn->query('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition)) {
                column_exists($conn, $table, $column, true);
            }
        }
    }

    if (column_exists($conn, 'sc_award', 'age_min_months')) {
        $conn->query('UPDATE sc_award SET age_min_months = ROUND(age_min_years * 12) WHERE age_min_months IS NULL AND age_min_years IS NOT NULL');
        $conn->query('UPDATE sc_award SET age_max_months = ROUND(age_max_years * 12) WHERE age_max_months IS NULL AND age_max_years IS NOT NULL');
    }
    if (column_exists($conn, 'sc_profeciency', 'age_min_months')) {
        $conn->query('UPDATE sc_profeciency SET age_min_months = ROUND(age_min_years * 12) WHERE age_min_months IS NULL AND age_min_years IS NOT NULL');
        $conn->query('UPDATE sc_profeciency SET age_max_months = ROUND(age_max_years * 12) WHERE age_max_months IS NULL AND age_max_years IS NOT NULL');
    }

    $conn->query("CREATE TABLE IF NOT EXISTS `award_required_badge` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `award_id` INT UNSIGNED NOT NULL,
        `proficiency_id` INT UNSIGNED NOT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_award_prof` (`award_id`, `proficiency_id`),
        KEY `idx_award_req_award` (`award_id`),
        KEY `idx_award_req_prof` (`proficiency_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function age_years_at(?string $dob, ?string $onDate): ?float
{
    if (!$dob || !$onDate || strpos($dob, '0000') === 0) {
        return null;
    }
    try {
        $from = new DateTime($dob);
        $to = new DateTime($onDate);
        if ($to < $from) {
            return null;
        }
        $diff = $from->diff($to);
        return $diff->y + ($diff->m / 12) + ($diff->d / 365.25);
    } catch (Throwable $e) {
        return null;
    }
}

function format_age_years(?float $years): string
{
    if ($years === null) {
        return '';
    }
    return rtrim(rtrim(number_format($years, 1, '.', ''), '0'), '.');
}

function sections_match(string $a, string $b): bool
{
    $a = trim($a);
    $b = trim($b);
    if ($a === '' || $b === '') {
        return false;
    }
    if (strcasecmp($a, $b) === 0) {
        return true;
    }
    $ca = scout_section_code_from_name($a);
    $cb = scout_section_code_from_name($b);
    if ($ca === '' || $cb === '' || $ca !== $cb) {
        return false;
    }
    // Scout section: Junior and Senior stay distinct unless one side is generic "Scout".
    if ($ca === 'SC') {
        $sa = scout_section_subgroup($a);
        $sb = scout_section_subgroup($b);
        if ($sa === 'general' || $sb === 'general') {
            return true;
        }
        return $sa === $sb;
    }
    return true;
}

function parse_age_limit(string $value, ?string &$error = null, string $label = 'Age'): ?string
{
    $value = trim($value);
    if ($value === '') {
        $error = $label . ' is required.';
        return null;
    }
    if (!is_numeric($value)) {
        $error = $label . ' must be a number of years.';
        return null;
    }
    $n = (float) $value;
    if ($n < 0 || $n > 40) {
        $error = $label . ' must be between 0 and 40 years.';
        return null;
    }
    return number_format($n, 1, '.', '');
}

/** Whole years plus 0–11 months, stored as total months. 10 y 6 m → 126. */
function parse_age_ym(string $years, string $months, ?string &$error = null, string $label = 'Age'): ?int
{
    $years = trim($years);
    $months = trim($months);
    if ($years === '' || $months === '') {
        $error = 'Enter both years and months for ' . strtolower($label) . '. Use 0 if there are none.';
        return null;
    }
    if (!preg_match('/^\d{1,2}$/', $years) || !preg_match('/^\d{1,2}$/', $months)) {
        $error = 'Use whole numbers for the years and months in ' . strtolower($label) . '.';
        return null;
    }
    $y = (int) $years;
    $m = (int) $months;
    if ($y > 40) {
        $error = ucfirst(strtolower($label)) . ' cannot be more than 40 years.';
        return null;
    }
    if ($m > 11) {
        $error = 'Months must be from 0 to 11. Put any extra months into the years.';
        return null;
    }
    return ($y * 12) + $m;
}

function parse_whole_number(string $value, int $min, int $max, ?string &$error, string $label): ?int
{
    $value = trim($value);
    if ($value === '' || !preg_match('/^\d{1,4}$/', $value)) {
        $error = $label . ' must be a whole number.';
        return null;
    }
    $n = (int) $value;
    if ($n < $min || $n > $max) {
        $error = $label . ' must be between ' . $min . ' and ' . $max . '.';
        return null;
    }
    return $n;
}

function months_to_years_decimal(int $totalMonths): string
{
    return number_format($totalMonths / 12, 1, '.', '');
}

/** Prefer exact month columns; fall back to a decimal year value already stored. */
function age_months_value($months, $years): ?int
{
    if ($months !== null && $months !== '') {
        return max(0, (int) $months);
    }
    if ($years === null || $years === '') {
        return null;
    }
    return max(0, (int) round((float) $years * 12));
}

/** @param 'age_min'|'age_max' $prefix */
function stored_age_months(array $row, string $prefix): ?int
{
    return age_months_value($row[$prefix . '_months'] ?? null, $row[$prefix . '_years'] ?? null);
}

/** @return array{0:string,1:string} years and months for a form, or blanks when unset */
function age_ym_form_parts($months, $years): array
{
    $total = age_months_value($months, $years);
    if ($total === null) {
        return ['', ''];
    }
    return [(string) intdiv($total, 12), (string) ($total % 12)];
}

function format_age_months(?int $totalMonths): string
{
    if ($totalMonths === null) {
        return '—';
    }
    $years = intdiv($totalMonths, 12);
    $months = $totalMonths % 12;
    if ($years === 0) {
        return $months . ' m';
    }
    return $years . ' y ' . $months . ' m';
}

function shift_date_by_months(string $date, int $totalMonths): ?string
{
    $base = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$base || $base->format('Y-m-d') !== $date) {
        return null;
    }
    if ($totalMonths <= 0) {
        return $base->format('Y-m-d');
    }
    $monthIndex = ((int) $base->format('Y') * 12) + ((int) $base->format('n') - 1) + $totalMonths;
    $year = intdiv($monthIndex, 12);
    $month = ($monthIndex % 12) + 1;
    $day = (int) $base->format('j');
    $first = $base->setDate($year, $month, 1);
    $last = (int) $first->format('t');
    if ($day > $last) {
        $day = $last;
    }
    return $first->setDate($year, $month, $day)->format('Y-m-d');
}

/** Completed age on a date, including leftover days so a limit miss is obvious. */
function format_completed_age(?string $dob, ?string $onDate): string
{
    if (!$dob || !$onDate || strpos($dob, '0000') === 0) {
        return '';
    }
    try {
        $from = new DateTimeImmutable($dob);
        $to = new DateTimeImmutable($onDate);
    } catch (Throwable $e) {
        return '';
    }
    if ($to < $from) {
        return '';
    }
    $diff = $from->diff($to);
    $text = $diff->y . ' y ' . $diff->m . ' m';
    if ($diff->d > 0) {
        $text .= ' ' . $diff->d . ' d';
    }
    return $text;
}

/** Compact age for error tables: "04 Y : 01 M : 30 D". */
function format_age_ymd_short(?string $dob, ?string $onDate): string
{
    if (!$dob || !$onDate || strpos($dob, '0000') === 0) {
        return '';
    }
    try {
        $from = new DateTimeImmutable($dob);
        $to = new DateTimeImmutable($onDate);
    } catch (Throwable $e) {
        return '';
    }
    if ($to < $from) {
        return '';
    }
    $diff = $from->diff($to);
    return sprintf('%02d Y : %02d M : %02d D', (int) $diff->y, (int) $diff->m, (int) $diff->d);
}

function age_limit_failure(?string $dob, string $onDate, ?int $minMonths, ?int $maxMonths, string $noun): ?string
{
    if ($minMonths === null && $maxMonths === null) {
        return null;
    }
    $short = format_age_ymd_short($dob, $onDate);
    $nounLabel = $noun === 'badge' ? 'proficiency badge' : 'award';
    if ($short === '') {
        return 'DOB required for ' . $nounLabel . ' age check';
    }
    if ($minMonths !== null) {
        $open = shift_date_by_months((string) $dob, $minMonths);
        if ($open !== null && $onDate < $open) {
            return 'Under Age: ' . $short;
        }
    }
    if ($maxMonths !== null) {
        $close = shift_date_by_months((string) $dob, $maxMonths);
        if ($close !== null && $onDate > $close) {
            return 'Over Age: ' . $short;
        }
    }
    return null;
}

/** Age-band check for an award catalogue row on the passed date. */
function award_age_failure(array $awardRow, ?string $dob, string $onDate): ?string
{
    return age_limit_failure(
        $dob,
        $onDate,
        stored_age_months($awardRow, 'age_min'),
        stored_age_months($awardRow, 'age_max'),
        'award'
    );
}

function render_assignment_error(string $error): void
{
    if ($error === '') {
        return;
    }
    $title = '';
    $detail = $error;
    if (str_starts_with($error, 'Under age.')) {
        $title = 'Under age';
        $detail = trim(substr($error, strlen('Under age.')));
    } elseif (str_starts_with($error, 'Over age.')) {
        $title = 'Over age';
        $detail = trim(substr($error, strlen('Over age.')));
    } elseif (str_starts_with($error, 'Pathway.')) {
        $title = 'Not on the award pathway';
        $detail = trim(substr($error, strlen('Pathway.')));
    } elseif (str_contains($error, 'date of birth')) {
        $title = 'Date of birth needed';
    }
    if ($title !== '') {
        echo '<div class="alert alert-danger age-limit-alert" role="alert"><strong>' . h($title) . '</strong><p>' . h($detail) . '</p></div>';
        return;
    }
    echo '<div class="alert alert-danger" role="alert">' . h($error) . '</div>';
}

function render_age_ym_fields(string $namePrefix, $years, $months): void
{
    $yName = $namePrefix . '_y';
    $mName = $namePrefix . '_m';
    echo '<div class="age-ym">';
    echo '<input class="form-control" type="number" name="' . h($yName) . '" min="0" max="40" step="1" inputmode="numeric" value="' . h($years) . '" required aria-label="Years">';
    echo '<span>y</span>';
    echo '<input class="form-control" type="number" name="' . h($mName) . '" min="0" max="11" step="1" inputmode="numeric" value="' . h($months) . '" required aria-label="Months">';
    echo '<span>m</span>';
    echo '</div>';
}

function badge_upload_root(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
}

/**
 * Store an uploaded image under uploads/{folder}/.
 * @param 'award'|'badge'|'scout'|'examiner' $kind
 */
function save_badge_image(array $file, string $kind, ?string &$error = null): ?string
{
    $error = null;
    $code = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($code === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($code !== UPLOAD_ERR_OK) {
        $error = 'Image upload failed.';
        return null;
    }
    if ((int) ($file['size'] ?? 0) > 2 * 1024 * 1024) {
        $error = 'Image must be 2 MB or smaller.';
        return null;
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        $error = 'Image upload was not accepted.';
        return null;
    }
    $mime = '';
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp);
    }
    $map = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
    if (!isset($map[$mime])) {
        $error = 'Upload a JPG, PNG, WEBP, or GIF image.';
        return null;
    }
    $folders = [
        'award' => 'awards',
        'badge' => 'badges',
        'scout' => 'scouts',
        'examiner' => 'examiners',
    ];
    $folder = $folders[$kind] ?? ($kind === 'award' ? 'awards' : 'badges');
    $dir = badge_upload_root() . DIRECTORY_SEPARATOR . $folder;
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        $error = 'Could not create the image folder.';
        return null;
    }
    $name = $folder . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $map[$mime];
    $dest = $dir . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($tmp, $dest)) {
        $error = 'Could not store the image.';
        return null;
    }
    @chmod($dest, 0644);
    return 'uploads/' . $folder . '/' . $name;
}

function ensure_scout_photo_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $conn->query("CREATE TABLE IF NOT EXISTS `sc_profilepic` (
        `scp_Id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `sc_RegNo` VARCHAR(50) NOT NULL,
        `sc_ProfPic` VARCHAR(200) NOT NULL,
        `uploaded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `is_current` TINYINT(1) NOT NULL DEFAULT 1,
        PRIMARY KEY (`scp_Id`),
        KEY `idx_sc_profilepic_reg` (`sc_RegNo`),
        KEY `idx_sc_profilepic_current` (`sc_RegNo`, `is_current`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function fetch_scout_photo_path(mysqli $conn, string $reg): string
{
    ensure_scout_photo_schema($conn);
    $reg = trim($reg);
    if ($reg === '') {
        return '';
    }
    $stmt = $conn->prepare('SELECT sc_ProfPic FROM sc_profilepic WHERE sc_RegNo = ? AND is_current = 1 ORDER BY scp_Id DESC LIMIT 1');
    if (!$stmt) {
        return '';
    }
    $stmt->bind_param('s', $reg);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return trim((string) ($row['sc_ProfPic'] ?? ''));
}

/** Save / replace current passport bust photo for a scout. */
function save_scout_photo(mysqli $conn, string $reg, array $file, ?string &$error = null): bool
{
    ensure_scout_photo_schema($conn);
    $reg = trim($reg);
    $error = null;
    if ($reg === '') {
        $error = 'Registration number required for photo.';
        return false;
    }
    $path = save_badge_image($file, 'scout', $error);
    if ($path === null) {
        return $error === null; // no file uploaded
    }
    $conn->query("UPDATE sc_profilepic SET is_current = 0 WHERE sc_RegNo = '" . $conn->real_escape_string($reg) . "'");
    $stmt = $conn->prepare('INSERT INTO sc_profilepic (sc_RegNo, sc_ProfPic, is_current) VALUES (?,?,1)');
    if (!$stmt) {
        $error = 'Could not save scout photo.';
        return false;
    }
    $stmt->bind_param('ss', $reg, $path);
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
        $error = 'Could not save scout photo.';
    }
    return $ok;
}

/** Local scout file when it is on this server, otherwise a warrant storage/profiles (or leader-photos) URL. */
function portrait_public_url(?string $storedPath): string
{
    $storedPath = str_replace('\\', '/', trim((string) $storedPath));
    if ($storedPath === '' || str_contains($storedPath, '..')) {
        return '';
    }
    if (preg_match('#^https?://#i', $storedPath)) {
        if (function_exists('wdb_local_media_url')) {
            $local = wdb_local_media_url($storedPath);
            if ($local !== '') {
                return $local;
            }
        }
        return $storedPath;
    }
    $local = badge_web_url($storedPath);
    if ($local !== '') {
        return $local;
    }
    if (function_exists('warrant_photo_public_url')) {
        $profile = warrant_photo_public_url($storedPath, 'profile');
        if ($profile !== '') {
            return $profile;
        }
        return warrant_photo_public_url($storedPath, 'leader');
    }
    return '';
}

function portrait_img_html(?string $storedPath, string $alt = '', string $class = 'portrait-thumb'): string
{
    $url = portrait_public_url($storedPath);
    if ($url === '') {
        return '<span class="portrait-missing" aria-hidden="true">No photo</span>';
    }
    return '<img class="' . h($class) . '" src="' . h($url) . '" alt="' . h($alt) . '">';
}

/** Render a file upload field for passport-size bust photos. */
function render_portrait_upload_field(
    string $inputName,
    string $previewId,
    string $currentPath = '',
    string $label = 'Passport photo',
    string $hint = 'Passport-size bust photo (JPG/PNG/WEBP/GIF, max 2 MB).'
): void {
    $url = portrait_public_url($currentPath);
    echo '<label class="form-label">' . h($label) . '</label>';
    echo '<div class="file-field portrait-field">';
    echo '<img id="' . h($previewId) . '" class="portrait-preview" alt="" ';
    if ($url !== '') {
        echo 'src="' . h($url) . '"';
    } else {
        echo 'hidden';
    }
    echo '>';
    echo '<input type="file" name="' . h($inputName) . '" accept="image/jpeg,image/png,image/webp,image/gif" data-file-preview="#' . h($previewId) . '">';
    echo '</div>';
    if ($hint !== '') {
        echo '<p class="hint">' . h($hint) . '</p>';
    }
}

function badge_web_url(?string $storedPath): string
{
    $storedPath = str_replace('\\', '/', trim((string) $storedPath));
    if ($storedPath === '' || str_contains($storedPath, '..')) {
        return '';
    }
    $rel = ltrim($storedPath, '/');
    $full = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    if (!is_file($full)) {
        return '';
    }
    if (function_exists('portal_url')) {
        return portal_url($rel);
    }
    return '/' . $rel;
}

function badge_img_html(?string $storedPath, string $alt = '', string $class = 'badge-thumb'): string
{
    $url = badge_web_url($storedPath);
    if ($url === '') {
        return '<span class="badge-missing" aria-hidden="true">No image</span>';
    }
    return '<img class="' . h($class) . '" src="' . h($url) . '" alt="' . h($alt) . '">';
}

/** @return list<array<string,mixed>> */
function fetch_proficiency_catalog(mysqli $conn): array
{
    $rows = [];
    $res = @$conn->query('SELECT * FROM sc_profeciency ORDER BY Section, prof_Group, scf_Name');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        $res->free();
    }
    return $rows;
}

/** @return list<array<string,mixed>> */
function fetch_award_catalog(mysqli $conn, bool $activeOnly = true): array
{
    $rows = [];
    $sql = 'SELECT * FROM sc_award';
    if ($activeOnly) {
        $sql .= ' WHERE COALESCE(is_active,1)=1';
    }
    $sql .= ' ORDER BY section_name, COALESCE(sort_order, sca_Id), sca_Name';
    $res = @$conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        $res->free();
    }
    return $rows;
}

/** @return list<int> */
function award_required_ids(mysqli $conn, int $awardId): array
{
    $ids = [];
    if ($awardId <= 0) {
        return $ids;
    }
    $stmt = $conn->prepare('SELECT proficiency_id FROM award_required_badge WHERE award_id = ?');
    if (!$stmt) {
        return $ids;
    }
    $stmt->bind_param('i', $awardId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $ids[] = (int) $row['proficiency_id'];
    }
    $stmt->close();
    return $ids;
}

/** @return list<array{id:int,name:string,section:string}> */
function award_required_badges(mysqli $conn, int $awardId): array
{
    $rows = [];
    $stmt = $conn->prepare('SELECT p.scf_Id, p.scf_Name, p.Section
        FROM award_required_badge r
        INNER JOIN sc_profeciency p ON p.scf_Id = r.proficiency_id
        WHERE r.award_id = ?
        ORDER BY p.scf_Name');
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('i', $awardId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $rows[] = [
            'id' => (int) $row['scf_Id'],
            'name' => upper_text($row['scf_Name'] ?? ''),
            'section' => (string) ($row['Section'] ?? ''),
        ];
    }
    $stmt->close();
    return $rows;
}

/**
 * @param list<int> $profIds
 */
function save_award_requirements(mysqli $conn, int $awardId, array $profIds, string $sectionName): ?string
{
    $clean = [];
    foreach ($profIds as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $clean[$id] = $id;
        }
    }
    if ($clean) {
        $in = implode(',', $clean);
        $res = $conn->query('SELECT scf_Id, scf_Name, Section FROM sc_profeciency WHERE scf_Id IN (' . $in . ')');
        $found = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $found[(int) $row['scf_Id']] = $row;
            }
            $res->free();
        }
        foreach ($clean as $id) {
            if (!isset($found[$id])) {
                return 'One of the selected proficiency badges no longer exists.';
            }
            if (!sections_match($sectionName, (string) ($found[$id]['Section'] ?? ''))) {
                return 'Mandatory badges must belong to the same section as the award (' . $sectionName . ').';
            }
        }
    }

    $del = $conn->prepare('DELETE FROM award_required_badge WHERE award_id = ?');
    if (!$del) {
        return 'Could not update mandatory badges.';
    }
    $del->bind_param('i', $awardId);
    $del->execute();
    $del->close();

    if (!$clean) {
        return null;
    }
    $ins = $conn->prepare('INSERT INTO award_required_badge (award_id, proficiency_id) VALUES (?, ?)');
    if (!$ins) {
        return 'Could not save mandatory badges.';
    }
    foreach ($clean as $id) {
        $ins->bind_param('ii', $awardId, $id);
        if (!$ins->execute()) {
            $ins->close();
            return 'Could not save mandatory badges.';
        }
    }
    $ins->close();
    return null;
}

function programme_gap_date(mysqli $conn, string $table, string $reg, string $date): ?string
{
    $table = $table === 'scoutaward' ? 'scoutaward' : 'scoutprof';
    $stmt = $conn->prepare("SELECT CompleteDate FROM `{$table}` WHERE sc_RegNo = ? AND CompleteDate IS NOT NULL AND CompleteDate <> '0000-00-00' AND ABS(DATEDIFF(CompleteDate, ?)) < 7 ORDER BY CompleteDate DESC LIMIT 1");
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('ss', $reg, $date);
    $stmt->execute();
    $stmt->bind_result($found);
    $hit = $stmt->fetch() ? (string) $found : null;
    $stmt->close();
    return $hit;
}

function scout_already_has_named(mysqli $conn, string $table, string $nameColumn, string $reg, string $name): bool
{
    $table = $table === 'scoutaward' ? 'scoutaward' : 'scoutprof';
    $nameColumn = $nameColumn === 'sca_Name' ? 'sca_Name' : 'scpr_Name';
    $idCol = $table === 'scoutaward' ? 'scaw_Id' : 'scpr_Id';
    $sql = "SELECT {$idCol} FROM `{$table}` WHERE sc_RegNo = ? AND LOWER(TRIM({$nameColumn})) = LOWER(TRIM(?)) LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ss', $reg, $name);
    $stmt->execute();
    $stmt->store_result();
    $exists = $stmt->num_rows > 0;
    $stmt->close();
    return $exists;
}

/**
 * Active awards at the previous order number in the same section.
 *
 * @param list<array<string,mixed>> $catalog
 * @return list<array<string,mixed>>
 */
function award_previous_step(array $item, array $catalog): array
{
    $order = (int) ($item['sort_order'] ?? 0);
    if ($order <= 0) {
        return [];
    }
    $section = (string) ($item['section_name'] ?? '');
    $prevOrder = null;
    foreach ($catalog as $row) {
        if ((int) ($row['is_active'] ?? 1) !== 1) {
            continue;
        }
        $step = (int) ($row['sort_order'] ?? 0);
        if ($step <= 0 || $step >= $order) {
            continue;
        }
        if (!sections_match($section, (string) ($row['section_name'] ?? ''))) {
            continue;
        }
        if ($prevOrder === null || $step > $prevOrder) {
            $prevOrder = $step;
        }
    }
    if ($prevOrder === null) {
        return [];
    }
    $previous = [];
    foreach ($catalog as $row) {
        if ((int) ($row['is_active'] ?? 1) !== 1) {
            continue;
        }
        if ((int) ($row['sort_order'] ?? 0) !== $prevOrder) {
            continue;
        }
        if (!sections_match($section, (string) ($row['section_name'] ?? ''))) {
            continue;
        }
        $previous[] = $row;
    }
    return $previous;
}

function award_previous_service_note(array $item, array $catalog): string
{
    $order = (int) ($item['sort_order'] ?? 0);
    if ($order <= 0) {
        return '';
    }
    $previous = award_previous_step($item, $catalog);
    if (!$previous) {
        return 'order ' . $order;
    }
    $parts = [];
    foreach ($previous as $row) {
        $months = (int) ($row['min_service_months'] ?? 0);
        if ($months > 0) {
            $parts[] = 'after ' . $months . ' month' . ($months === 1 ? '' : 's') . ' on ' . $row['sca_Name'];
        } else {
            $parts[] = 'after ' . $row['sca_Name'];
        }
    }
    return 'order ' . $order . ' · ' . implode('; ', $parts);
}

/** @param list<array<string,mixed>> $catalog */
function award_assign_label(array $row, array $catalog): string
{
    $bits = [upper_text($row['sca_Name'] ?? ''), render_row_age_range($row)];
    $note = award_previous_service_note($row, $catalog);
    if ($note !== '') {
        $bits[] = $note;
    }
    return implode(' · ', $bits);
}

/**
 * Active awards on a section pathway, lowest step first.
 * Step 0 is off the pathway.
 *
 * @param list<array<string,mixed>> $catalog
 * @return list<array<string,mixed>>
 */
function section_pathway_awards(array $catalog, string $section): array
{
    $rows = [];
    foreach ($catalog as $row) {
        if ((int) ($row['is_active'] ?? 1) !== 1) {
            continue;
        }
        if ((int) ($row['sort_order'] ?? 0) <= 0) {
            continue;
        }
        if (!sections_match($section, (string) ($row['section_name'] ?? ''))) {
            continue;
        }
        $rows[] = $row;
    }
    usort($rows, static function (array $a, array $b): int {
        $order = ((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0));
        return $order !== 0 ? $order : strcasecmp((string) $a['sca_Name'], (string) $b['sca_Name']);
    });
    return $rows;
}

/** @param list<array<string,mixed>> $catalog */
function award_track_summary(array $catalog, string $section): string
{
    $rows = section_pathway_awards($catalog, $section);
    if (!$rows) {
        return '';
    }
    $bits = [];
    foreach ($rows as $row) {
        $label = (int) $row['sort_order'] . '. ' . upper_text($row['sca_Name'] ?? '');
        $months = (int) ($row['min_service_months'] ?? 0);
        if ($months > 0) {
            $label .= ' (hold ' . $months . ' month' . ($months === 1 ? '' : 's') . ')';
        }
        $bits[] = $label;
    }
    return implode(' → ', $bits);
}

function scout_award_passed_on(mysqli $conn, string $reg, string $name): ?string
{
    $stmt = $conn->prepare("SELECT MIN(CompleteDate) FROM scoutaward WHERE sc_RegNo = ? AND LOWER(TRIM(sca_Name)) = LOWER(TRIM(?)) AND CompleteDate IS NOT NULL AND CompleteDate > '0000-00-00'");
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('ss', $reg, $name);
    $stmt->execute();
    $stmt->bind_result($found);
    $date = ($stmt->fetch() && $found) ? (string) $found : null;
    $stmt->close();
    return $date;
}

/**
 * Every earlier step on the section pathway must already be recorded,
 * in order, and each minimum service period must be finished.
 * An award with step 0 is off the pathway.
 *
 * @param list<array<string,mixed>> $catalog
 */
function award_sequence_error(mysqli $conn, string $reg, array $item, string $date, array $catalog, array $extraPasses = []): ?string
{
    if ((int) ($item['sort_order'] ?? 0) <= 0) {
        return null;
    }
    $section = (string) ($item['section_name'] ?? '');
    $pathway = section_pathway_awards($catalog, $section);
    $targetId = (int) ($item['sca_Id'] ?? 0);
    $targetName = (string) ($item['sca_Name'] ?? '');
    $index = null;
    foreach ($pathway as $i => $row) {
        $sameId = $targetId > 0 && (int) ($row['sca_Id'] ?? 0) === $targetId;
        $sameName = strcasecmp(trim((string) ($row['sca_Name'] ?? '')), trim($targetName)) === 0;
        if ($sameId || $sameName) {
            $index = $i;
            break;
        }
    }
    if ($index === null) {
        $earlier = [];
        $order = (int) $item['sort_order'];
        foreach ($pathway as $row) {
            if ((int) ($row['sort_order'] ?? 0) < $order) {
                $earlier[] = $row;
            }
        }
    } else {
        $earlier = array_slice($pathway, 0, $index);
    }
    if (!$earlier) {
        return null;
    }

    $pathText = award_track_summary($catalog, $section);
    $missingLabels = [];
    $chain = [];
    foreach ($earlier as $row) {
        $held = scout_award_passed_on($conn, $reg, (string) $row['sca_Name']);
        if ($held === null) {
            foreach ($extraPasses as $extra) {
                if (strcasecmp(trim((string) ($extra['name'] ?? '')), trim((string) $row['sca_Name'])) === 0) {
                    $candidate = (string) ($extra['date'] ?? '');
                    if ($candidate !== '') {
                        $held = $candidate;
                        break;
                    }
                }
            }
        }
        if ($held === null) {
            $missingLabels[] = '"' . $row['sca_Name'] . '" (step ' . (int) $row['sort_order'] . ')';
            continue;
        }
        $chain[] = ['row' => $row, 'date' => $held];
    }
    if ($missingLabels) {
        $sectionLabel = $section !== '' ? $section : 'This section';
        $msg = 'Pathway. "' . $targetName . '" cannot be awarded yet. ' . $sectionLabel . ' awards follow a fixed pathway and earlier steps cannot be skipped. Record ' . implode(', ', $missingLabels) . ' before this award.';
        if ($pathText !== '') {
            $msg .= ' Configured pathway: ' . $pathText . '.';
        }
        return $msg;
    }

    $chain[] = ['row' => $item, 'date' => $date];
    $last = count($chain) - 1;
    for ($i = 1; $i < count($chain); $i++) {
        $prev = $chain[$i - 1]['row'];
        $prevDate = (string) $chain[$i - 1]['date'];
        $next = $chain[$i]['row'];
        $nextDate = (string) $chain[$i]['date'];
        $need = max(0, (int) ($prev['min_service_months'] ?? 0));
        $open = shift_date_by_months($prevDate, $need);
        if ($open === null || $nextDate >= $open) {
            continue;
        }
        $prevName = (string) $prev['sca_Name'];
        $nextName = (string) $next['sca_Name'];
        $isNew = $i === $last;
        $monthWord = $need === 1 ? 'month' : 'months';
        if ($need > 0 && $isNew) {
            return 'Pathway. The service period is not finished. "' . $prevName . '" must be held for at least ' . $need . ' ' . $monthWord . ' before "' . $nextName . '". It was passed on ' . fmt_date($prevDate) . ', so this award can be added from ' . fmt_date($open) . '.';
        }
        if ($need > 0) {
            return 'Pathway. The recorded awards do not follow the pathway. "' . $prevName . '" must be held for at least ' . $need . ' ' . $monthWord . ' before "' . $nextName . '". "' . $prevName . '" was passed on ' . fmt_date($prevDate) . ', but "' . $nextName . '" is recorded on ' . fmt_date($nextDate) . '. Correct those dates before adding another award on this pathway.';
        }
        if ($isNew) {
            return 'Pathway. "' . $nextName . '" cannot be dated before "' . $prevName . '", which was passed on ' . fmt_date($prevDate) . '.';
        }
        return 'Pathway. The recorded awards are out of pathway order. "' . $nextName . '" is dated ' . fmt_date($nextDate) . ', which is before "' . $prevName . '" on ' . fmt_date($prevDate) . '. Correct those dates before adding another award on this pathway.';
    }
    return null;
}

/**
 * Next award this scout may take on the section pathway.
 *
 * @param list<array<string,mixed>> $catalog
 */
function scout_pathway_progress_note(mysqli $conn, string $reg, array $catalog, string $section): string
{
    $pathway = section_pathway_awards($catalog, $section);
    if (!$pathway || $reg === '') {
        return '';
    }
    $done = [];
    $next = null;
    foreach ($pathway as $row) {
        $held = scout_award_passed_on($conn, $reg, (string) $row['sca_Name']);
        if ($held === null) {
            $next = $row;
            break;
        }
        $done[] = upper_text($row['sca_Name'] ?? '');
    }
    if ($next === null) {
        return 'This scout already holds every award on the ' . $section . ' pathway.';
    }
    $msg = 'Next award on the pathway: ' . upper_text($next['sca_Name'] ?? '') . ' (step ' . (int) $next['sort_order'] . ').';
    if ($done) {
        $msg .= ' Already held: ' . implode(', ', $done) . '.';
    } else {
        $msg .= ' No earlier pathway award is on this record yet.';
    }
    return $msg;
}

/**
 * @param list<array<string,mixed>> $rows
 */
function award_progression_conflicts(array $rows): ?string
{
    $count = count($rows);
    for ($i = 0; $i < $count; $i++) {
        if ((int) ($rows[$i]['is_active'] ?? 1) !== 1) {
            continue;
        }
        $leftOrder = (int) ($rows[$i]['sort_order'] ?? 0);
        if ($leftOrder <= 0) {
            continue;
        }
        for ($j = $i + 1; $j < $count; $j++) {
            if ((int) ($rows[$j]['is_active'] ?? 1) !== 1) {
                continue;
            }
            $rightOrder = (int) ($rows[$j]['sort_order'] ?? 0);
            if ($rightOrder !== $leftOrder) {
                continue;
            }
            if (!sections_match((string) ($rows[$i]['section_name'] ?? ''), (string) ($rows[$j]['section_name'] ?? ''))) {
                continue;
            }
            return 'Step ' . $leftOrder . ' is used by both "' . $rows[$i]['sca_Name'] . '" and "' . $rows[$j]['sca_Name'] . '" in the same section. Give each award its own step.';
        }
    }
    return null;
}

/**
 * Active awards only. An inactive award keeps its old step number, but that
 * number can be given to a new award in the same section.
 */
function active_pathway_step_owner(mysqli $conn, string $section, int $order, int $exceptId): ?string
{
    if ($order <= 0 || $section === '') {
        return null;
    }
    foreach (fetch_award_catalog($conn, true) as $row) {
        if ((int) ($row['sca_Id'] ?? 0) === $exceptId) {
            continue;
        }
        if ((int) ($row['sort_order'] ?? 0) !== $order) {
            continue;
        }
        if (!sections_match($section, (string) ($row['section_name'] ?? ''))) {
            continue;
        }
        $name = trim((string) ($row['sca_Name'] ?? ''));
        return $name !== '' ? $name : 'another award';
    }
    return null;
}

/**
 * @param array<int|string,mixed> $orders
 * @param array<int|string,mixed> $services
 */
function save_section_award_rules(mysqli $conn, array $orders, array $services): ?string
{
    ensure_programme_schema($conn);
    $catalog = fetch_award_catalog($conn, false);
    if (!$catalog) {
        return 'There are no awards to update.';
    }
    $proposed = [];
    $updates = [];
    foreach ($catalog as $row) {
        $id = (int) $row['sca_Id'];
        $hasOrder = array_key_exists($id, $orders) || array_key_exists((string) $id, $orders);
        if (!$hasOrder) {
            $proposed[] = $row;
            continue;
        }
        $orderRaw = (string) ($orders[$id] ?? $orders[(string) $id] ?? '0');
        $serviceRaw = (string) ($services[$id] ?? $services[(string) $id] ?? '0');
        $err = null;
        $order = parse_whole_number($orderRaw, 0, 999, $err, '"' . $row['sca_Name'] . '" pathway step');
        if ($order === null) {
            return $err ?? 'Award order is invalid.';
        }
        $service = parse_whole_number($serviceRaw, 0, 240, $err, '"' . $row['sca_Name'] . '" minimum service');
        if ($service === null) {
            return $err ?? 'Minimum service period is invalid.';
        }
        $row['sort_order'] = $order;
        $row['min_service_months'] = $service;
        $proposed[] = $row;
        $updates[$id] = [$order, $service];
    }
    $conflict = award_progression_conflicts($proposed);
    if ($conflict !== null) {
        return $conflict;
    }
    if (!$updates) {
        return null;
    }
    $started = $conn->begin_transaction();
    $stmt = $conn->prepare('UPDATE sc_award SET sort_order = ?, min_service_months = ? WHERE sca_Id = ?');
    if (!$stmt) {
        if ($started) {
            $conn->rollback();
        }
        return 'Could not save the award order.';
    }
    foreach ($updates as $id => $pair) {
        $orderVal = (int) $pair[0];
        $serviceVal = (int) $pair[1];
        $idVal = (int) $id;
        $stmt->bind_param('iii', $orderVal, $serviceVal, $idVal);
        if (!$stmt->execute()) {
            $stmt->close();
            if ($started) {
                $conn->rollback();
            }
            return 'Could not save the award order.';
        }
    }
    $stmt->close();
    if ($started) {
        $conn->commit();
    }
    return null;
}

/**
 * @return array{error:?string,age:string,age_years:?float,scout:array<string,mixed>,item:array<string,mixed>}
 */
function validate_award_assignment(mysqli $conn, string $reg, int $awardId, string $date, array $extraPasses = []): array
{
    ensure_programme_schema($conn);
    $out = ['error' => null, 'age' => '', 'age_years' => null, 'scout' => [], 'item' => []];
    if ($reg === '' || $awardId <= 0 || !valid_date($date) || $date === '') {
        $out['error'] = 'Choose a scout, an award, and the date it was passed.';
        return $out;
    }
    $s = $conn->prepare('SELECT * FROM scout WHERE sc_RegNo = ? LIMIT 1');
    $s->bind_param('s', $reg);
    $s->execute();
    $scout = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$scout) {
        $out['error'] = 'No scout was found with that registration number.';
        return $out;
    }
    $out['scout'] = $scout;

    $a = $conn->prepare('SELECT * FROM sc_award WHERE sca_Id = ? AND COALESCE(is_active,1) = 1 LIMIT 1');
    $a->bind_param('i', $awardId);
    $a->execute();
    $item = $a->get_result()->fetch_assoc();
    $a->close();
    if (!$item) {
        $out['error'] = 'Choose an award from the catalogue.';
        return $out;
    }
    $out['item'] = $item;

    $awardSection = trim((string) ($item['section_name'] ?? ''));
    if ($awardSection === '' || !sections_match((string) ($scout['sc_Section'] ?? ''), $awardSection)) {
        $out['error'] = 'This award is for ' . ($awardSection !== '' ? $awardSection : 'another section') . ' scouts. This scout is in ' . ((string) (($scout['sc_Section'] ?? '') !== '' ? $scout['sc_Section'] : 'a section that is not set')) . '.';
        return $out;
    }
    if (scout_already_has_named($conn, 'scoutaward', 'sca_Name', $reg, (string) $item['sca_Name'])) {
        $out['error'] = 'This award is already on this scout\'s record.';
        return $out;
    }
    $gap = programme_gap_date($conn, 'scoutaward', $reg, $date);
    if ($gap !== null) {
        $out['error'] = 'An award was already recorded on ' . fmt_date($gap) . '. Only one award can be recorded in any 7 days.';
        return $out;
    }

    $sequenceError = award_sequence_error($conn, $reg, $item, $date, fetch_award_catalog($conn, true), $extraPasses);
    if ($sequenceError !== null) {
        $out['error'] = $sequenceError;
        return $out;
    }

    $years = age_years_at($scout['sc_DOB'] ?? '', $date);
    $out['age_years'] = $years;
    $out['age'] = age_at_date($scout['sc_DOB'] ?? '', $date);
    $ageError = award_age_failure($item, (string) ($scout['sc_DOB'] ?? ''), $date);
    if ($ageError !== null) {
        $out['error'] = $ageError;
        return $out;
    }

    $required = award_required_badges($conn, (int) $item['sca_Id']);
    $missing = [];
    foreach ($required as $badge) {
        if (!scout_already_has_named($conn, 'scoutprof', 'scpr_Name', $reg, $badge['name'])) {
            $missing[] = $badge['name'];
        }
    }
    if ($missing) {
        $out['error'] = 'Record these proficiency badges before this award: ' . implode(', ', $missing) . '.';
        return $out;
    }
    return $out;
}

/**
 * @return array{error:?string,age:string,age_years:?float,scout:array<string,mixed>,item:array<string,mixed>}
 */
function validate_proficiency_assignment(mysqli $conn, string $reg, int $profId, string $date): array
{
    ensure_programme_schema($conn);
    $out = ['error' => null, 'age' => '', 'age_years' => null, 'scout' => [], 'item' => []];
    if ($reg === '' || $profId <= 0 || !valid_date($date) || $date === '') {
        $out['error'] = 'Choose a scout, a proficiency badge, and the date it was passed.';
        return $out;
    }
    $s = $conn->prepare('SELECT * FROM scout WHERE sc_RegNo = ? LIMIT 1');
    $s->bind_param('s', $reg);
    $s->execute();
    $scout = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$scout) {
        $out['error'] = 'No scout was found with that registration number.';
        return $out;
    }
    $out['scout'] = $scout;

    $p = $conn->prepare('SELECT * FROM sc_profeciency WHERE scf_Id = ? AND COALESCE(is_active,1) = 1 LIMIT 1');
    $p->bind_param('i', $profId);
    $p->execute();
    $item = $p->get_result()->fetch_assoc();
    $p->close();
    if (!$item) {
        $out['error'] = 'Choose a proficiency badge from the catalogue.';
        return $out;
    }
    $out['item'] = $item;

    $section = trim((string) ($item['Section'] ?? ''));
    if ($section === '' || !sections_match((string) ($scout['sc_Section'] ?? ''), $section)) {
        $out['error'] = 'This proficiency badge is for ' . ($section !== '' ? $section : 'another section') . ' scouts. This scout is in ' . ((string) (($scout['sc_Section'] ?? '') !== '' ? $scout['sc_Section'] : 'a section that is not set')) . '.';
        return $out;
    }
    if (scout_already_has_named($conn, 'scoutprof', 'scpr_Name', $reg, (string) $item['scf_Name'])) {
        $out['error'] = 'This proficiency badge is already on this scout\'s record.';
        return $out;
    }
    $gap = programme_gap_date($conn, 'scoutprof', $reg, $date);
    if ($gap !== null) {
        $out['error'] = 'A proficiency badge was already recorded on ' . fmt_date($gap) . '. Only one proficiency badge can be recorded in any 7 days.';
        return $out;
    }

    $years = age_years_at($scout['sc_DOB'] ?? '', $date);
    $out['age_years'] = $years;
    $out['age'] = age_at_date($scout['sc_DOB'] ?? '', $date);
    $ageError = age_limit_failure(
        (string) ($scout['sc_DOB'] ?? ''),
        $date,
        stored_age_months($item, 'age_min'),
        stored_age_months($item, 'age_max'),
        'badge'
    );
    if ($ageError !== null) {
        $out['error'] = $ageError;
        return $out;
    }
    return $out;
}

/**
 * Insert a scout award row linked to the catalogue award (by id + exact name).
 *
 * @param array<string,mixed> $awardRow sc_award row
 * @param array<string,mixed>|null $exam examiner_bind_payload() result
 * @return array{ok:bool,error?:string,name?:string,award_id?:int}
 */
function insert_scout_award_record(
    mysqli $conn,
    string $reg,
    array $awardRow,
    string $passedDate,
    string $ageText,
    ?float $ageYears,
    ?array $exam = null,
    string $recordedBy = ''
): array {
    ensure_programme_schema($conn);
    $awardId = (int) ($awardRow['sca_Id'] ?? 0);
    $name = trim((string) ($awardRow['sca_Name'] ?? ''));
    if ($reg === '' || $awardId <= 0 || $name === '' || !valid_date($passedDate)) {
        return ['ok' => false, 'error' => 'Award details are incomplete.'];
    }
    $by = $recordedBy !== '' ? $recordedBy : current_username();
    $yearsSql = $ageYears === null ? '' : number_format($ageYears, 2, '.', '');
    $exId = (int) ($exam['examiner_id'] ?? 0);
    $exLeader = (int) ($exam['examiner_leader_id'] ?? 0);
    $exName = (string) ($exam['examiner_name'] ?? '');
    $exPos = (string) ($exam['examiner_position'] ?? '');
    $exWarrant = (string) ($exam['examiner_warrant'] ?? '');
    $hasAwardId = column_exists($conn, 'scoutaward', 'award_id');
    $hasExam = column_exists($conn, 'scoutaward', 'examiner_id');
    $hasYears = column_exists($conn, 'scoutaward', 'age_years');
    $hasBy = column_exists($conn, 'scoutaward', 'recorded_by');

    if ($hasExam && $hasYears && $hasBy && $hasAwardId) {
        $stmt = $conn->prepare(
            'INSERT INTO scoutaward (sc_RegNo, sca_Name, CompleteDate, age, age_years, recorded_by, examiner_id, examiner_leader_id, examiner_name, examiner_position, examiner_warrant, award_id)
             VALUES (?,?,?,?,NULLIF(?, \'\'),?,?,?,?,?,?,?)'
        );
        if (!$stmt) {
            return ['ok' => false, 'error' => 'Could not prepare award insert.'];
        }
        $stmt->bind_param(
            'ssssssiisssi',
            $reg,
            $name,
            $passedDate,
            $ageText,
            $yearsSql,
            $by,
            $exId,
            $exLeader,
            $exName,
            $exPos,
            $exWarrant,
            $awardId
        );
    } elseif ($hasExam && $hasYears && $hasBy) {
        $stmt = $conn->prepare(
            'INSERT INTO scoutaward (sc_RegNo, sca_Name, CompleteDate, age, age_years, recorded_by, examiner_id, examiner_leader_id, examiner_name, examiner_position, examiner_warrant)
             VALUES (?,?,?,?,NULLIF(?, \'\'),?,?,?,?,?,?)'
        );
        if (!$stmt) {
            return ['ok' => false, 'error' => 'Could not prepare award insert.'];
        }
        $stmt->bind_param(
            'ssssssiisss',
            $reg,
            $name,
            $passedDate,
            $ageText,
            $yearsSql,
            $by,
            $exId,
            $exLeader,
            $exName,
            $exPos,
            $exWarrant
        );
    } elseif ($hasYears && $hasBy && $hasAwardId) {
        $stmt = $conn->prepare(
            'INSERT INTO scoutaward (sc_RegNo, sca_Name, CompleteDate, age, age_years, recorded_by, award_id)
             VALUES (?,?,?,?,NULLIF(?, \'\'),?,?)'
        );
        if (!$stmt) {
            return ['ok' => false, 'error' => 'Could not prepare award insert.'];
        }
        $stmt->bind_param('ssssssi', $reg, $name, $passedDate, $ageText, $yearsSql, $by, $awardId);
    } elseif ($hasYears && $hasBy) {
        $stmt = $conn->prepare(
            'INSERT INTO scoutaward (sc_RegNo, sca_Name, CompleteDate, age, age_years, recorded_by)
             VALUES (?,?,?,?,NULLIF(?, \'\'),?)'
        );
        if (!$stmt) {
            return ['ok' => false, 'error' => 'Could not prepare award insert.'];
        }
        $stmt->bind_param('ssssss', $reg, $name, $passedDate, $ageText, $yearsSql, $by);
    } elseif ($hasAwardId) {
        $stmt = $conn->prepare('INSERT INTO scoutaward (sc_RegNo, sca_Name, CompleteDate, age, award_id) VALUES (?,?,?,?,?)');
        if (!$stmt) {
            return ['ok' => false, 'error' => 'Could not prepare award insert.'];
        }
        $stmt->bind_param('ssssi', $reg, $name, $passedDate, $ageText, $awardId);
    } else {
        $stmt = $conn->prepare('INSERT INTO scoutaward (sc_RegNo, sca_Name, CompleteDate, age) VALUES (?,?,?,?)');
        if (!$stmt) {
            return ['ok' => false, 'error' => 'Could not prepare award insert.'];
        }
        $stmt->bind_param('ssss', $reg, $name, $passedDate, $ageText);
    }

    if (!$stmt->execute()) {
        $err = $stmt->error;
        $stmt->close();
        return ['ok' => false, 'error' => $err !== '' ? $err : 'Award insert failed.'];
    }
    $stmt->close();

    $upd = $conn->prepare('UPDATE scout SET sc_highestAwd = ?, sc_updatedBy = ? WHERE sc_RegNo = ?');
    if ($upd) {
        $upd->bind_param('sss', $name, $by, $reg);
        $upd->execute();
        $upd->close();
    }

    return ['ok' => true, 'name' => $name, 'award_id' => $awardId];
}

/** @return list<array{name:string,CompleteDate:string,age:string,pic:string,section:string,examiner:string,examiner_position:string}> */
function fetch_scout_award_records(mysqli $conn, string $reg): array
{
    $rows = [];
    $hasExam = column_exists($conn, 'scoutaward', 'examiner_name');
    $hasAwardId = column_exists($conn, 'scoutaward', 'award_id');
    if ($hasAwardId) {
        $join = 'LEFT JOIN sc_award c ON (
            (COALESCE(a.award_id, 0) > 0 AND c.sca_Id = a.award_id)
            OR (COALESCE(a.award_id, 0) = 0 AND c.sca_Name = a.sca_Name)
        )';
    } else {
        $join = 'LEFT JOIN sc_award c ON c.sca_Name = a.sca_Name';
    }
    $examCols = $hasExam ? ', a.examiner_name, a.examiner_position' : '';
    $sql = "SELECT a.scaw_Id AS rid, a.sca_Name, a.CompleteDate, a.age{$examCols}, c.sc_AwardPic AS pic, c.section_name, c.sca_Name AS catalog_name
            FROM scoutaward a {$join}
            WHERE a.sc_RegNo = ?
            ORDER BY a.CompleteDate, a.sca_Name";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('s', $reg);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $displayName = trim((string) ($row['catalog_name'] ?? ''));
        if ($displayName === '') {
            $displayName = (string) ($row['sca_Name'] ?? '');
        }
        $rows[] = [
            'rid' => (int) ($row['rid'] ?? 0),
            'name' => upper_text($displayName),
            'CompleteDate' => (string) $row['CompleteDate'],
            'age' => (string) ($row['age'] ?? ''),
            'pic' => (string) ($row['pic'] ?? ''),
            'section' => (string) ($row['section_name'] ?? ''),
            'examiner' => upper_text($row['examiner_name'] ?? ''),
            'examiner_position' => (string) ($row['examiner_position'] ?? ''),
        ];
    }
    $stmt->close();
    return $rows;
}

/** @return list<array{name:string,CompleteDate:string,age:string,pic:string,section:string,examiner:string,examiner_position:string}> */
function fetch_scout_proficiency_records(mysqli $conn, string $reg): array
{
    $rows = [];
    $hasExam = column_exists($conn, 'scoutprof', 'examiner_name');
    $sql = $hasExam
        ? 'SELECT a.scpr_Id AS rid, a.scpr_Name, a.CompleteDate, a.age, a.examiner_name, a.examiner_position, c.ProficiencyPic AS pic, c.Section AS section_name
           FROM scoutprof a LEFT JOIN sc_profeciency c ON c.scf_Name = a.scpr_Name WHERE a.sc_RegNo = ? ORDER BY a.CompleteDate, a.scpr_Name'
        : 'SELECT a.scpr_Id AS rid, a.scpr_Name, a.CompleteDate, a.age, c.ProficiencyPic AS pic, c.Section AS section_name
           FROM scoutprof a LEFT JOIN sc_profeciency c ON c.scf_Name = a.scpr_Name WHERE a.sc_RegNo = ? ORDER BY a.CompleteDate, a.scpr_Name';
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('s', $reg);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $rows[] = [
            'rid' => (int) ($row['rid'] ?? 0),
            'name' => upper_text($row['scpr_Name'] ?? ''),
            'CompleteDate' => (string) $row['CompleteDate'],
            'age' => (string) ($row['age'] ?? ''),
            'pic' => (string) ($row['pic'] ?? ''),
            'section' => (string) ($row['section_name'] ?? ''),
            'examiner' => upper_text($row['examiner_name'] ?? ''),
            'examiner_position' => (string) ($row['examiner_position'] ?? ''),
        ];
    }
    $stmt->close();
    return $rows;
}

/**
 * @param ?callable(array,string):string $editLink returns an edit URL for a row (staff who may edit progress); null hides the column
 * @param string $kind 'award' or 'proficiency', passed to $editLink
 */
function render_programme_section(string $title, array $rows, string $dob, string $empty, string $extraClass = '', ?callable $editLink = null, string $kind = 'award'): void
{
    $class = trim('report-section ' . $extraClass);
    echo '<section class="' . h($class) . '">';
    echo '<div class="report-section-head"><h3 class="report-h">' . h($title) . '</h3></div>';
    if (!$rows) {
        echo '<p class="report-empty">' . h($empty) . '</p>';
        echo '</section>';
        return;
    }
    echo '<div class="report-table-wrap"><table class="table table-sm report-table">';
    $chitKind = $kind === 'proficiency' ? 'proficiency' : 'award';
    echo '<thead><tr><th>Badge</th><th>Name</th><th>Passed</th><th>Age on that date</th><th>Examiner</th>'
        . '<th class="no-print">Chit</th>'
        . ($editLink ? '<th class="no-print"></th>' : '') . '</tr></thead><tbody>';
    foreach ($rows as $row) {
        $age = $row['age'] !== '' ? $row['age'] : age_at_date($dob, $row['CompleteDate']);
        $exam = trim((string) ($row['examiner'] ?? ''));
        if ($exam !== '' && !empty($row['examiner_position'])) {
            $exam .= ' · ' . $row['examiner_position'];
        }
        echo '<tr><td class="thumb-cell">' . badge_img_html($row['pic'] ?? '', $row['name']) . '</td>';
        echo '<td>' . h($row['name']) . '</td>';
        echo '<td>' . h(fmt_date($row['CompleteDate'])) . '</td>';
        echo '<td>' . h($age) . '</td>';
        echo '<td>' . h($exam !== '' ? $exam : '—') . '</td>';
        $chitId = (int) ($row['rid'] ?? 0);
        echo '<td class="no-print">';
        if ($chitId > 0) {
            echo '<a class="btn btn-sm btn-secondary report-chit-link" target="_blank" rel="noopener" href="BadgeChit.php?kind='
                . h($chitKind) . '&amp;id=' . $chitId . '">Download badge chit</a>';
        }
        echo '</td>';
        if ($editLink) {
            $href = (int) ($row['rid'] ?? 0) > 0 ? (string) $editLink($row, $kind) : '';
            echo '<td class="no-print">' . ($href !== '' ? '<a class="btn btn-sm btn-secondary" href="' . h($href) . '">Edit</a>' : '') . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
    echo '</section>';
}

function render_age_range($min, $max, $minMonths = null, $maxMonths = null): string
{
    $minM = age_months_value($minMonths, $min);
    $maxM = age_months_value($maxMonths, $max);
    return format_age_months($minM) . ' – ' . format_age_months($maxM);
}

function render_row_age_range(array $row): string
{
    return render_age_range(
        $row['age_min_years'] ?? '',
        $row['age_max_years'] ?? '',
        $row['age_min_months'] ?? null,
        $row['age_max_months'] ?? null
    );
}
