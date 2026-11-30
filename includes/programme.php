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
        ['sc_profeciency', 'age_min_years', 'DECIMAL(4,1) NULL DEFAULT NULL'],
        ['sc_profeciency', 'age_max_years', 'DECIMAL(4,1) NULL DEFAULT NULL'],
        ['scoutaward', 'age_years', 'DECIMAL(6,2) NULL DEFAULT NULL'],
        ['scoutprof', 'age_years', 'DECIMAL(6,2) NULL DEFAULT NULL'],
    ];
    foreach ($columns as [$table, $column, $definition]) {
        if (!column_exists($conn, $table, $column)) {
            if ($conn->query('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition)) {
                column_exists($conn, $table, $column, true);
            }
        }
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

function portrait_img_html(?string $storedPath, string $alt = '', string $class = 'portrait-thumb'): string
{
    $url = badge_web_url($storedPath);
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
    $url = badge_web_url($currentPath);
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
            'name' => (string) $row['scf_Name'],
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
 * @return array{error:?string,age:string,age_years:?float,scout:array<string,mixed>,item:array<string,mixed>}
 */
function validate_award_assignment(mysqli $conn, string $reg, int $awardId, string $date): array
{
    $out = ['error' => null, 'age' => '', 'age_years' => null, 'scout' => [], 'item' => []];
    if ($reg === '' || $awardId <= 0 || !valid_date($date) || $date === '') {
        $out['error'] = 'Scout, award, and passed date are required.';
        return $out;
    }
    $s = $conn->prepare('SELECT * FROM scout WHERE sc_RegNo = ? LIMIT 1');
    $s->bind_param('s', $reg);
    $s->execute();
    $scout = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$scout) {
        $out['error'] = 'Scout not found.';
        return $out;
    }
    $out['scout'] = $scout;

    $a = $conn->prepare('SELECT * FROM sc_award WHERE sca_Id = ? AND COALESCE(is_active,1) = 1 LIMIT 1');
    $a->bind_param('i', $awardId);
    $a->execute();
    $item = $a->get_result()->fetch_assoc();
    $a->close();
    if (!$item) {
        $out['error'] = 'Select an award from the catalogue.';
        return $out;
    }
    $out['item'] = $item;

    $awardSection = trim((string) ($item['section_name'] ?? ''));
    if ($awardSection === '' || !sections_match((string) ($scout['sc_Section'] ?? ''), $awardSection)) {
        $out['error'] = 'This award is for the ' . ($awardSection !== '' ? $awardSection : 'unset') . ' section. The scout is in ' . ((string) ($scout['sc_Section'] ?? 'an unset section')) . '.';
        return $out;
    }
    if (scout_already_has_named($conn, 'scoutaward', 'sca_Name', $reg, (string) $item['sca_Name'])) {
        $out['error'] = 'This award is already recorded for the scout.';
        return $out;
    }
    $gap = programme_gap_date($conn, 'scoutaward', $reg, $date);
    if ($gap !== null) {
        $out['error'] = 'This scout already received an award on ' . fmt_date($gap) . '. Only one award is allowed within 7 days.';
        return $out;
    }

    $years = age_years_at($scout['sc_DOB'] ?? '', $date);
    $out['age_years'] = $years;
    $out['age'] = age_at_date($scout['sc_DOB'] ?? '', $date);
    $min = isset($item['age_min_years']) && $item['age_min_years'] !== null && $item['age_min_years'] !== '' ? (float) $item['age_min_years'] : null;
    $max = isset($item['age_max_years']) && $item['age_max_years'] !== null && $item['age_max_years'] !== '' ? (float) $item['age_max_years'] : null;
    if (($min !== null || $max !== null) && $years === null) {
        $out['error'] = 'Date of birth is required so the scout\'s age on the passed date can be checked.';
        return $out;
    }
    if ($years !== null && $min !== null && $years < $min) {
        $out['error'] = 'On the passed date the scout is ' . format_age_years($years) . ' years old. This award is only open from ' . format_age_years($min) . ' years.';
        return $out;
    }
    if ($years !== null && $max !== null && $years > $max) {
        $out['error'] = 'On the passed date the scout is ' . format_age_years($years) . ' years old. The maximum eligible age for this award is ' . format_age_years($max) . ' years.';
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
        $out['error'] = 'Assign these mandatory proficiency badges before this award: ' . implode(', ', $missing) . '.';
        return $out;
    }
    return $out;
}

/**
 * @return array{error:?string,age:string,age_years:?float,scout:array<string,mixed>,item:array<string,mixed>}
 */
function validate_proficiency_assignment(mysqli $conn, string $reg, int $profId, string $date): array
{
    $out = ['error' => null, 'age' => '', 'age_years' => null, 'scout' => [], 'item' => []];
    if ($reg === '' || $profId <= 0 || !valid_date($date) || $date === '') {
        $out['error'] = 'Scout, proficiency badge, and passed date are required.';
        return $out;
    }
    $s = $conn->prepare('SELECT * FROM scout WHERE sc_RegNo = ? LIMIT 1');
    $s->bind_param('s', $reg);
    $s->execute();
    $scout = $s->get_result()->fetch_assoc();
    $s->close();
    if (!$scout) {
        $out['error'] = 'Scout not found.';
        return $out;
    }
    $out['scout'] = $scout;

    $p = $conn->prepare('SELECT * FROM sc_profeciency WHERE scf_Id = ? AND COALESCE(is_active,1) = 1 LIMIT 1');
    $p->bind_param('i', $profId);
    $p->execute();
    $item = $p->get_result()->fetch_assoc();
    $p->close();
    if (!$item) {
        $out['error'] = 'Select a proficiency badge from the catalogue.';
        return $out;
    }
    $out['item'] = $item;

    $section = trim((string) ($item['Section'] ?? ''));
    if ($section === '' || !sections_match((string) ($scout['sc_Section'] ?? ''), $section)) {
        $out['error'] = 'This proficiency badge is for the ' . ($section !== '' ? $section : 'unset') . ' section. The scout is in ' . ((string) ($scout['sc_Section'] ?? 'an unset section')) . '.';
        return $out;
    }
    if (scout_already_has_named($conn, 'scoutprof', 'scpr_Name', $reg, (string) $item['scf_Name'])) {
        $out['error'] = 'This proficiency badge is already recorded for the scout.';
        return $out;
    }
    $gap = programme_gap_date($conn, 'scoutprof', $reg, $date);
    if ($gap !== null) {
        $out['error'] = 'This scout already received a proficiency badge on ' . fmt_date($gap) . '. Only one proficiency badge is allowed in a 7-day week.';
        return $out;
    }

    $years = age_years_at($scout['sc_DOB'] ?? '', $date);
    $out['age_years'] = $years;
    $out['age'] = age_at_date($scout['sc_DOB'] ?? '', $date);
    $min = isset($item['age_min_years']) && $item['age_min_years'] !== null && $item['age_min_years'] !== '' ? (float) $item['age_min_years'] : null;
    $max = isset($item['age_max_years']) && $item['age_max_years'] !== null && $item['age_max_years'] !== '' ? (float) $item['age_max_years'] : null;
    if (($min !== null || $max !== null) && $years === null) {
        $out['error'] = 'Date of birth is required so the scout\'s age on the passed date can be checked.';
        return $out;
    }
    if ($years !== null && $min !== null && $years < $min) {
        $out['error'] = 'On the passed date the scout is ' . format_age_years($years) . ' years old. This badge is only open from ' . format_age_years($min) . ' years.';
        return $out;
    }
    if ($years !== null && $max !== null && $years > $max) {
        $out['error'] = 'On the passed date the scout is ' . format_age_years($years) . ' years old. The maximum eligible age for this badge is ' . format_age_years($max) . ' years.';
        return $out;
    }
    return $out;
}

/** @return list<array{name:string,CompleteDate:string,age:string,pic:string,section:string,examiner:string,examiner_position:string}> */
function fetch_scout_award_records(mysqli $conn, string $reg): array
{
    $rows = [];
    $hasExam = column_exists($conn, 'scoutaward', 'examiner_name');
    $sql = $hasExam
        ? 'SELECT a.sca_Name, a.CompleteDate, a.age, a.examiner_name, a.examiner_position, c.sc_AwardPic AS pic, c.section_name
           FROM scoutaward a LEFT JOIN sc_award c ON c.sca_Name = a.sca_Name WHERE a.sc_RegNo = ? ORDER BY a.CompleteDate, a.sca_Name'
        : 'SELECT a.sca_Name, a.CompleteDate, a.age, c.sc_AwardPic AS pic, c.section_name
           FROM scoutaward a LEFT JOIN sc_award c ON c.sca_Name = a.sca_Name WHERE a.sc_RegNo = ? ORDER BY a.CompleteDate, a.sca_Name';
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('s', $reg);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $rows[] = [
            'name' => (string) $row['sca_Name'],
            'CompleteDate' => (string) $row['CompleteDate'],
            'age' => (string) ($row['age'] ?? ''),
            'pic' => (string) ($row['pic'] ?? ''),
            'section' => (string) ($row['section_name'] ?? ''),
            'examiner' => (string) ($row['examiner_name'] ?? ''),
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
        ? 'SELECT a.scpr_Name, a.CompleteDate, a.age, a.examiner_name, a.examiner_position, c.ProficiencyPic AS pic, c.Section AS section_name
           FROM scoutprof a LEFT JOIN sc_profeciency c ON c.scf_Name = a.scpr_Name WHERE a.sc_RegNo = ? ORDER BY a.CompleteDate, a.scpr_Name'
        : 'SELECT a.scpr_Name, a.CompleteDate, a.age, c.ProficiencyPic AS pic, c.Section AS section_name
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
            'name' => (string) $row['scpr_Name'],
            'CompleteDate' => (string) $row['CompleteDate'],
            'age' => (string) ($row['age'] ?? ''),
            'pic' => (string) ($row['pic'] ?? ''),
            'section' => (string) ($row['section_name'] ?? ''),
            'examiner' => (string) ($row['examiner_name'] ?? ''),
            'examiner_position' => (string) ($row['examiner_position'] ?? ''),
        ];
    }
    $stmt->close();
    return $rows;
}

function render_programme_section(string $title, array $rows, string $dob, string $empty, string $extraClass = ''): void
{
    $class = trim('report-section ' . $extraClass);
    echo '<section class="' . h($class) . '">';
    echo '<div class="report-section-head"><h3 class="report-h">' . h($title) . '</h3></div>';
    if (!$rows) {
        echo '<p class="report-empty">' . h($empty) . '</p>';
        echo '</section>';
        return;
    }
    // Screen-only summary cards (no badge images — images appear once in the table).
    echo '<div class="badge-grid no-print">';
    foreach ($rows as $row) {
        $age = $row['age'] !== '' ? $row['age'] : age_at_date($dob, $row['CompleteDate']);
        echo '<article class="badge-card">';
        echo '<strong>' . h($row['name']) . '</strong>';
        echo '<span>' . h(fmt_date($row['CompleteDate'])) . '</span>';
        echo '<span>' . h($age) . '</span>';
        if (!empty($row['examiner'])) {
            echo '<span class="hint">Examiner: ' . h($row['examiner']) . '</span>';
        }
        echo '</article>';
    }
    echo '</div>';
    echo '<div class="report-table-wrap"><table class="table table-sm report-table">';
    echo '<thead><tr><th>Badge</th><th>Name</th><th>Passed</th><th>Age on that date</th><th>Examiner</th></tr></thead><tbody>';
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
        echo '<td>' . h($exam !== '' ? $exam : '—') . '</td></tr>';
    }
    echo '</tbody></table></div>';
    echo '</section>';
}

function render_age_range($min, $max): string
{
    $minTxt = ($min === null || $min === '') ? '—' : format_age_years((float) $min);
    $maxTxt = ($max === null || $max === '') ? '—' : format_age_years((float) $max);
    return $minTxt . ' – ' . $maxTxt . ' yrs';
}
