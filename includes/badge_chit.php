<?php
/**
 * A5 badge chits for a scout's log book.
 * Each passed award or proficiency badge can be printed with the examiner
 * signature and the Badge Secretary's stored signature.
 */

function badge_secretary_signature_dir(): string
{
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'badge-secretary-signatures';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $guard = $dir . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($guard)) {
        @file_put_contents($guard, "Require all denied\nDeny from all\n");
    }
    return $dir;
}

function badge_chit_data_uri(string $absolute): string
{
    if ($absolute === '' || !is_file($absolute)) {
        return '';
    }
    $mime = '';
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($absolute);
    }
    $allowed = ['image/jpeg' => true, 'image/png' => true, 'image/webp' => true, 'image/gif' => true];
    if (!isset($allowed[$mime])) {
        return '';
    }
    $bin = file_get_contents($absolute);
    if ($bin === false || $bin === '' || strlen($bin) > 1500000) {
        return '';
    }
    return 'data:' . $mime . ';base64,' . base64_encode($bin);
}

function badge_chit_stored_image(string $storedPath): string
{
    $storedPath = str_replace('\\', '/', trim($storedPath));
    if ($storedPath === '' || str_contains($storedPath, '..')) {
        return '';
    }
    $full = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($storedPath, '/'));
    $root = realpath(dirname(__DIR__));
    $real = realpath($full);
    if ($root === false || $real === false || !str_starts_with($real, $root) || !is_file($real)) {
        return '';
    }
    return badge_chit_data_uri($real);
}

/** @return array{ok:bool,error?:string,path?:string} */
function badge_secretary_save_signature(mysqli $conn, int $appointmentId, array $file): array
{
    ensure_award_request_schema($conn);
    if ($appointmentId <= 0) {
        return ['ok' => false, 'error' => 'Save the Badge Secretary appointment before the signature.'];
    }
    $code = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($code === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Choose a signature image.'];
    }
    if ($code !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Signature upload failed.'];
    }
    if ((int) ($file['size'] ?? 0) > 2 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Signature image must be 2 MB or smaller.'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Signature upload was not accepted.'];
    }
    $mime = '';
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp);
    }
    $map = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($map[$mime])) {
        return ['ok' => false, 'error' => 'Upload a JPG, PNG, or WEBP signature.'];
    }
    $name = 'sig_bs_' . $appointmentId . '_' . bin2hex(random_bytes(6)) . '.' . $map[$mime];
    $dest = badge_secretary_signature_dir() . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($tmp, $dest)) {
        return ['ok' => false, 'error' => 'Could not store the signature.'];
    }
    $rel = 'storage/badge-secretary-signatures/' . $name;
    $prev = '';
    $cur = $conn->prepare('SELECT signature_path FROM badge_secretary_appointment WHERE id = ? LIMIT 1');
    if ($cur) {
        $cur->bind_param('i', $appointmentId);
        $cur->execute();
        $row = $cur->get_result()->fetch_assoc();
        $cur->close();
        $prev = (string) ($row['signature_path'] ?? '');
    }
    $stmt = $conn->prepare('UPDATE badge_secretary_appointment SET signature_path = ? WHERE id = ?');
    if (!$stmt) {
        @unlink($dest);
        return ['ok' => false, 'error' => 'Could not save the signature.'];
    }
    $stmt->bind_param('si', $rel, $appointmentId);
    if (!$stmt->execute()) {
        $stmt->close();
        @unlink($dest);
        return ['ok' => false, 'error' => 'Could not save the signature.'];
    }
    $stmt->close();
    if ($prev !== '' && $prev !== $rel) {
        $old = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $prev);
        $root = realpath(badge_secretary_signature_dir());
        $real = realpath($old);
        if ($root !== false && $real !== false && str_starts_with($real, $root) && is_file($real)) {
            @unlink($real);
        }
    }
    return ['ok' => true, 'path' => $rel];
}

function badge_secretary_signature_file(mysqli $conn, int $appointmentId): ?string
{
    ensure_award_request_schema($conn);
    if ($appointmentId <= 0 || !function_exists('column_exists') || !column_exists($conn, 'badge_secretary_appointment', 'signature_path')) {
        return null;
    }
    $stmt = $conn->prepare('SELECT signature_path FROM badge_secretary_appointment WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $appointmentId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $rel = str_replace('\\', '/', (string) ($row['signature_path'] ?? ''));
    if ($rel === '' || str_contains($rel, '..')) {
        return null;
    }
    $full = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    $root = realpath(badge_secretary_signature_dir());
    $real = realpath($full);
    if ($root === false || $real === false || !str_starts_with($real, $root) || !is_file($real)) {
        return null;
    }
    return $real;
}

function badge_chit_can_open(mysqli $conn, string $reg): bool
{
    $reg = trim($reg);
    if ($reg === '') {
        return false;
    }
    if (($_SESSION['auth_type'] ?? '') === 'scout') {
        return hash_equals((string) ($_SESSION['scout_reg_no'] ?? ''), $reg);
    }
    return function_exists('access_reg_in_scope') && access_reg_in_scope($conn, $reg, true);
}

/**
 * @return array<string,mixed>|null
 */
function badge_chit_load(mysqli $conn, string $kind, int $id): ?array
{
    if ($id <= 0 || !in_array($kind, ['award', 'proficiency'], true)) {
        return null;
    }
    ensure_award_request_schema($conn);
    if (function_exists('ensure_examiner_schema')) {
        ensure_examiner_schema($conn);
    }
    if ($kind === 'award') {
        $hasAwardId = function_exists('column_exists') && column_exists($conn, 'scoutaward', 'award_id');
        $join = $hasAwardId
            ? 'LEFT JOIN sc_award c ON ((COALESCE(a.award_id, 0) > 0 AND c.sca_Id = a.award_id) OR (COALESCE(a.award_id, 0) = 0 AND c.sca_Name = a.sca_Name))'
            : 'LEFT JOIN sc_award c ON c.sca_Name = a.sca_Name';
        $sql = "SELECT a.scaw_Id AS rid, a.sc_RegNo, a.sca_Name AS item_name, a.CompleteDate, a.age,
                a.examiner_id, a.examiner_name, a.examiner_position, a.examiner_warrant,
                c.sc_AwardPic AS pic, c.section_name, c.sca_Name AS catalog_name
                FROM scoutaward a {$join} WHERE a.scaw_Id = ? LIMIT 1";
    } else {
        $sql = "SELECT a.scpr_Id AS rid, a.sc_RegNo, a.scpr_Name AS item_name, a.CompleteDate, a.age,
                a.examiner_id, a.examiner_name, a.examiner_position, a.examiner_warrant,
                c.ProficiencyPic AS pic, c.Section AS section_name, c.scf_Name AS catalog_name,
                c.scf_RegNo AS badge_no, c.prof_Group AS badge_group
                FROM scoutprof a
                LEFT JOIN sc_profeciency c ON c.scf_Name = a.scpr_Name
                WHERE a.scpr_Id = ? LIMIT 1";
    }
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }
    $reg = (string) $row['sc_RegNo'];
    $scoutStmt = $conn->prepare('SELECT sc_RegNo, sc_firstName, sc_lastName, sc_DOB, sc_Section, sc_Group FROM scout WHERE sc_RegNo = ? LIMIT 1');
    if (!$scoutStmt) {
        return null;
    }
    $scoutStmt->bind_param('s', $reg);
    $scoutStmt->execute();
    $scout = $scoutStmt->get_result()->fetch_assoc();
    $scoutStmt->close();
    if (!$scout) {
        return null;
    }
    $display = trim((string) ($row['catalog_name'] ?? ''));
    if ($display === '') {
        $display = (string) ($row['item_name'] ?? '');
    }
    $awarded = (string) ($row['CompleteDate'] ?? '');
    $age = trim((string) ($row['age'] ?? ''));
    if ($age === '') {
        $age = age_at_date((string) ($scout['sc_DOB'] ?? ''), $awarded);
    }
    $latestName = '';
    $latestDate = '';
    $latest = $conn->prepare('SELECT sca_Name, CompleteDate FROM scoutaward WHERE sc_RegNo = ? ORDER BY CompleteDate DESC, scaw_Id DESC LIMIT 1');
    if ($latest) {
        $latest->bind_param('s', $reg);
        $latest->execute();
        $latestRow = $latest->get_result()->fetch_assoc();
        $latest->close();
        if ($latestRow) {
            $latestName = upper_text((string) ($latestRow['sca_Name'] ?? ''));
            $latestDate = (string) ($latestRow['CompleteDate'] ?? '');
        }
    }
    $examinerId = (int) ($row['examiner_id'] ?? 0);
    $examinerExtra = badge_chit_examiner($conn, $examinerId, (string) ($row['examiner_name'] ?? ''));
    if ($examinerId <= 0 && $examinerExtra) {
        $examinerId = (int) ($examinerExtra['id'] ?? 0);
    }
    $signatureFile = $examinerId > 0 ? examiner_signature_file($conn, $examinerId) : null;
    $secretary = badge_secretary_current($conn);
    $secretaryFile = $secretary ? badge_secretary_signature_file($conn, (int) $secretary['id']) : null;
    $kindLabel = $kind === 'award' ? 'Progress award' : 'Proficiency award';

    return [
        'kind' => $kind,
        'kind_label' => $kindLabel,
        'id' => (int) $row['rid'],
        'reg' => $reg,
        'badge_name' => upper_text($display),
        'badge_no' => trim((string) ($row['badge_no'] ?? '')),
        'badge_group' => trim((string) ($row['badge_group'] ?? '')),
        'badge_section' => trim((string) ($row['section_name'] ?? '')),
        'awarded_on' => $awarded,
        'age' => $age,
        'badge_image' => badge_chit_stored_image((string) ($row['pic'] ?? '')),
        'scout_name' => upper_text(trim((string) ($scout['sc_firstName'] ?? '') . ' ' . (string) ($scout['sc_lastName'] ?? ''))),
        'dob' => (string) ($scout['sc_DOB'] ?? ''),
        'section' => trim((string) ($scout['sc_Section'] ?? '')),
        'group' => trim((string) ($scout['sc_Group'] ?? '')),
        'latest_award' => $latestName,
        'latest_award_date' => $latestDate,
        'examiner_name' => upper_text((string) (($row['examiner_name'] ?? '') !== '' ? $row['examiner_name'] : ($examinerExtra['full_name'] ?? ''))),
        'examiner_position' => trim((string) (($row['examiner_position'] ?? '') !== '' ? $row['examiner_position'] : ($examinerExtra['position_name'] ?? ''))),
        'examiner_warrant' => trim((string) (($row['examiner_warrant'] ?? '') !== '' ? $row['examiner_warrant'] : ($examinerExtra['warrant_no'] ?? ''))),
        'examiner_group' => trim((string) ($examinerExtra['group_name'] ?? '')),
        'examiner_signature' => $signatureFile ? badge_chit_data_uri($signatureFile) : '',
        'secretary_name' => trim((string) ($secretary['full_name'] ?? '')),
        'secretary_signature' => $secretaryFile ? badge_chit_data_uri($secretaryFile) : '',
        'emblem' => badge_chit_stored_image('img/favicon/android-chrome-192x192.png'),
    ];
}

/** @return array<string,mixed>|null */
function badge_chit_examiner(mysqli $conn, int $examinerId, string $name): ?array
{
    if ($examinerId > 0) {
        $stmt = $conn->prepare('SELECT id, full_name, position_name, warrant_no, group_name FROM badge_examiner WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $examinerId);
    } else {
        $name = trim($name);
        if ($name === '') {
            return null;
        }
        $stmt = $conn->prepare('SELECT id, full_name, position_name, warrant_no, group_name FROM badge_examiner WHERE full_name = ? ORDER BY is_active DESC, id DESC LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('s', $name);
    }
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}
