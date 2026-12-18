<?php
/**
 * Award and proficiency requests.
 * Leaders and scouts submit a request. The Badge Secretary approves it,
 * and only then is the pass written onto the scout record.
 */

function ensure_award_request_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $conn->query(
        "CREATE TABLE IF NOT EXISTS `award_request` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `reference_no` VARCHAR(20) NOT NULL,
          `request_kind` ENUM('progress','proficiency') NOT NULL,
          `section_name` VARCHAR(40) NOT NULL,
          `source` ENUM('leader','scout') NOT NULL,
          `status` ENUM('submitted','returned','approved') NOT NULL DEFAULT 'submitted',
          `requester_label` VARCHAR(120) NOT NULL DEFAULT '',
          `requester_user_id` INT UNSIGNED NULL DEFAULT NULL,
          `requester_person_id` INT UNSIGNED NULL DEFAULT NULL,
          `requester_reg_no` VARCHAR(40) NULL DEFAULT NULL,
          `group_name` VARCHAR(160) NOT NULL DEFAULT '',
          `wdb_group_id` INT UNSIGNED NULL DEFAULT NULL,
          `secretary_note` VARCHAR(500) NOT NULL DEFAULT '',
          `submitted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `reviewed_at` DATETIME NULL DEFAULT NULL,
          `reviewed_by` VARCHAR(80) NULL DEFAULT NULL,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_award_request_ref` (`reference_no`),
          KEY `idx_award_request_status` (`status`, `submitted_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $conn->query(
        "CREATE TABLE IF NOT EXISTS `award_request_line` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `request_id` INT UNSIGNED NOT NULL,
          `line_no` INT UNSIGNED NOT NULL,
          `sc_reg_no` VARCHAR(40) NOT NULL,
          `scout_name` VARCHAR(160) NOT NULL DEFAULT '',
          `complete_date` DATE NOT NULL,
          `age_text` VARCHAR(60) NOT NULL DEFAULT '',
          `item_id` INT UNSIGNED NOT NULL,
          `item_name` VARCHAR(160) NOT NULL DEFAULT '',
          `sort_order` INT NOT NULL DEFAULT 0,
          `examiner_id` INT UNSIGNED NOT NULL,
          `examiner_name` VARCHAR(160) NOT NULL DEFAULT '',
          `earned_id` INT UNSIGNED NULL DEFAULT NULL,
          PRIMARY KEY (`id`),
          KEY `idx_award_request_line_req` (`request_id`),
          KEY `idx_award_request_line_scout` (`sc_reg_no`, `item_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $conn->query(
        "CREATE TABLE IF NOT EXISTS `badge_secretary_appointment` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `wdb_user_id` INT UNSIGNED NOT NULL,
          `full_name` VARCHAR(150) NOT NULL,
          `contact_number` VARCHAR(40) NOT NULL DEFAULT '',
          `email` VARCHAR(150) NOT NULL DEFAULT '',
          `appointment_year` SMALLINT UNSIGNED NOT NULL,
          `valid_from` DATE NULL DEFAULT NULL,
          `valid_until` DATE NULL DEFAULT NULL,
          `is_current` TINYINT(1) NOT NULL DEFAULT 1,
          `note` VARCHAR(255) NOT NULL DEFAULT '',
          `signature_path` VARCHAR(200) NULL DEFAULT NULL,
          `appointed_by` VARCHAR(60) NULL DEFAULT NULL,
          `appointed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `closed_at` DATETIME NULL DEFAULT NULL,
          PRIMARY KEY (`id`),
          KEY `idx_bsa_current` (`is_current`),
          KEY `idx_bsa_user` (`wdb_user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    if (function_exists('column_exists') && function_exists('table_exists') && table_exists($conn, 'badge_secretary_appointment')) {
        if (!column_exists($conn, 'badge_secretary_appointment', 'valid_from')) {
            @$conn->query('ALTER TABLE `badge_secretary_appointment` ADD COLUMN `valid_from` DATE NULL DEFAULT NULL AFTER `appointment_year`');
            column_exists($conn, 'badge_secretary_appointment', 'valid_from', true);
        }
        if (!column_exists($conn, 'badge_secretary_appointment', 'valid_until')) {
            @$conn->query('ALTER TABLE `badge_secretary_appointment` ADD COLUMN `valid_until` DATE NULL DEFAULT NULL AFTER `valid_from`');
            column_exists($conn, 'badge_secretary_appointment', 'valid_until', true);
        }
        if (!column_exists($conn, 'badge_secretary_appointment', 'signature_path')) {
            @$conn->query('ALTER TABLE `badge_secretary_appointment` ADD COLUMN `signature_path` VARCHAR(200) NULL DEFAULT NULL AFTER `note`');
            column_exists($conn, 'badge_secretary_appointment', 'signature_path', true);
        }
    }
    if (function_exists('ensure_examiner_schema')) {
        ensure_examiner_schema($conn);
    }
}

function award_request_can_review(): bool
{
    return (function_exists('access_is_badge_secretary') && access_is_badge_secretary())
        || (function_exists('access_is_portal_admin') && access_is_portal_admin());
}

function award_request_can_submit_bulk(): bool
{
    return (function_exists('access_is_leader') && access_is_leader())
        || (function_exists('access_is_portal_admin') && access_is_portal_admin());
}

function require_award_leader(): void
{
    require_staff();
    if (!award_request_can_submit_bulk()) {
        access_deny();
    }
}

function require_award_reviewer(): void
{
    require_staff();
    if (!award_request_can_review()) {
        access_deny();
    }
}

function examiner_signature_can_view(): bool
{
    return award_request_can_review()
        || (function_exists('access_can_manage_examiners') && access_can_manage_examiners());
}

function award_request_actor(): array
{
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    $person = (int) ($_SESSION['person_id'] ?? 0);
    if ($uid < 0) {
        $uid = 0;
    }
    return [
        'user_id' => $uid,
        'person_id' => $person,
        'label' => function_exists('current_username') ? current_username() : '',
    ];
}

function award_request_owned_by_actor(array $row): bool
{
    $actor = award_request_actor();
    if (($row['source'] ?? '') === 'scout') {
        return (string) ($row['requester_reg_no'] ?? '') !== ''
            && (string) ($row['requester_reg_no'] ?? '') === (string) ($_SESSION['scout_reg_no'] ?? '');
    }
    if ($actor['person_id'] > 0 && (int) ($row['requester_person_id'] ?? 0) === $actor['person_id']) {
        return true;
    }
    return $actor['user_id'] > 0 && (int) ($row['requester_user_id'] ?? 0) === $actor['user_id'];
}

function award_request_can_print(array $row): bool
{
    return award_request_can_review() || award_request_owned_by_actor($row);
}

/** @return list<string> */
function award_request_leader_sections(mysqli $conn): array
{
    return function_exists('scout_section_names')
        ? scout_section_names()
        : ['Supipi', 'Singithi', 'Cub', 'Junior Scout', 'Senior Scout', 'Rover'];
}

function award_request_section_allowed(mysqli $conn, string $section): bool
{
    foreach (award_request_leader_sections($conn) as $allowed) {
        if (strcasecmp(trim($allowed), trim($section)) === 0) {
            return true;
        }
    }
    return false;
}

function award_request_is_district_requester(): bool
{
    return function_exists('access_is_portal_admin') && access_is_portal_admin();
}

/** @return list<array<string,mixed>> */
function award_request_group_scouts(mysqli $conn, string $section): array
{
    if ($section === '') {
        return [];
    }
    $where = [
        "COALESCE(s.membership_status,'active') = 'active'",
        'COALESCE(s.sc_status,1) = 1',
    ];
    if (!award_request_is_district_requester()) {
        $scope = function_exists('access_scout_scope_sql') ? access_scout_scope_sql('s', false) : '0=1';
        $where[] = $scope;
    }
    $sql = 'SELECT s.sc_RegNo, s.sc_firstName, s.sc_lastName, s.sc_DOB, s.sc_Section, s.sc_Group
            FROM scout s
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY s.sc_Group, s.sc_firstName, s.sc_lastName, s.sc_RegNo';
    $rows = [];
    $res = @$conn->query($sql);
    while ($res && ($row = $res->fetch_assoc())) {
        if (!function_exists('sections_match') || !sections_match((string) ($row['sc_Section'] ?? ''), $section)) {
            continue;
        }
        $rows[] = $row;
    }
    if ($res) {
        $res->free();
    }
    return $rows;
}

function award_request_scout_in_group(mysqli $conn, string $reg, string $section): bool
{
    foreach (award_request_group_scouts($conn, $section) as $row) {
        if ((string) $row['sc_RegNo'] === $reg) {
            return true;
        }
    }
    return false;
}

/** @return array<string,mixed>|null */
function award_request_item(mysqli $conn, string $kind, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    if ($kind === 'progress') {
        $stmt = $conn->prepare('SELECT sca_Id AS id, sca_Name AS name, section_name, sort_order FROM sc_award WHERE sca_Id = ? AND COALESCE(is_active,1) = 1 LIMIT 1');
    } else {
        $stmt = $conn->prepare('SELECT scf_Id AS id, scf_Name AS name, Section AS section_name, 0 AS sort_order FROM sc_profeciency WHERE scf_Id = ? AND COALESCE(is_active,1) = 1 LIMIT 1');
    }
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

/** @return array<string,mixed>|null */
function award_request_fetch_scout(mysqli $conn, string $reg): ?array
{
    $stmt = $conn->prepare('SELECT * FROM scout WHERE sc_RegNo = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $reg);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function award_request_days_apart(string $a, string $b): int
{
    try {
        $da = new DateTime($a);
        $db = new DateTime($b);
        return (int) $da->diff($db)->days;
    } catch (Throwable $e) {
        return 99;
    }
}

function award_request_pending_clash(mysqli $conn, string $kind, string $reg, int $itemId, int $ignoreRequestId): ?string
{
    $stmt = $conn->prepare(
        'SELECT r.reference_no
         FROM award_request_line l
         INNER JOIN award_request r ON r.id = l.request_id
         WHERE r.status = \'submitted\' AND r.request_kind = ? AND r.id <> ?
           AND l.sc_reg_no = ? AND l.item_id = ?
         LIMIT 1'
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('sisi', $kind, $ignoreRequestId, $reg, $itemId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }
    return 'Already waiting on request ' . $row['reference_no'] . '.';
}

/**
 * @param list<array<string,mixed>> $lines each: reg, date, item_id, examiner_id
 * @return list<array{line:int,message:string}>
 */
function award_request_validate_lines(mysqli $conn, string $kind, string $section, array $lines, string $source, int $ignoreRequestId = 0): array
{
    ensure_award_request_schema($conn);
    $errors = [];
    $prepared = [];
    $seen = [];
    foreach ($lines as $i => $line) {
        $n = $i + 1;
        $reg = trim((string) ($line['reg'] ?? ''));
        $date = (string) ($line['date'] ?? '');
        $itemId = (int) ($line['item_id'] ?? 0);
        $examinerId = (int) ($line['examiner_id'] ?? 0);
        $scout = $reg !== '' ? award_request_fetch_scout($conn, $reg) : null;
        $who = $scout ? trim((string) ($scout['sc_firstName'] ?? '') . ' ' . (string) ($scout['sc_lastName'] ?? '')) : $reg;
        if ($who === '') {
            $who = 'Row ' . $n;
        }
        if ($reg === '' || !valid_date($date) || $itemId <= 0 || $examinerId <= 0) {
            $errors[] = ['line' => $n, 'message' => $who . ': choose a scout, a completed date, a badge, and an examiner.'];
            continue;
        }
        if ($source === 'leader' && !award_request_scout_in_group($conn, $reg, $section)) {
            $errors[] = ['line' => $n, 'message' => award_request_is_district_requester()
                ? $who . ' is not an active scout in the ' . $section . ' section.'
                : $who . ' is not in your Scout group for this section.'];
            continue;
        }
        if ($source === 'scout' && $reg !== (string) ($_SESSION['scout_reg_no'] ?? '')) {
            $errors[] = ['line' => $n, 'message' => 'A scout can request a badge only for their own record.'];
            continue;
        }
        if (!$scout || !sections_match((string) ($scout['sc_Section'] ?? ''), $section)) {
            $errors[] = ['line' => $n, 'message' => $who . ' is not in the ' . $section . ' section.'];
            continue;
        }
        $item = award_request_item($conn, $kind, $itemId);
        if (!$item || !sections_match((string) ($item['section_name'] ?? ''), $section)) {
            $errors[] = ['line' => $n, 'message' => $who . ': that badge is not in the ' . $section . ' list.'];
            continue;
        }
        $age = age_at_date((string) ($scout['sc_DOB'] ?? ''), $date);
        if ($age === '') {
            $errors[] = ['line' => $n, 'message' => $who . ': the completed date must be on or after the date of birth, and the date of birth must be on the record.'];
            continue;
        }
        $key = $reg . ':' . $itemId;
        if (isset($seen[$key])) {
            $errors[] = ['line' => $n, 'message' => $who . ' is listed twice for ' . $item['name'] . '.'];
            continue;
        }
        $seen[$key] = true;
        $clash = award_request_pending_clash($conn, $kind, $reg, $itemId, $ignoreRequestId);
        if ($clash !== null) {
            $errors[] = ['line' => $n, 'message' => $who . ' · ' . $item['name'] . ': ' . $clash];
            continue;
        }
        $eligible = $kind === 'progress'
            ? examiner_is_eligible_for_award($conn, $examinerId, $itemId)
            : examiner_is_eligible_for_proficiency($conn, $examinerId, $itemId);
        if (!$eligible) {
            $errors[] = ['line' => $n, 'message' => $who . ': that examiner cannot pass ' . $item['name'] . '.'];
            continue;
        }
        $prepared[] = [
            'index' => $i,
            'line' => $n,
            'reg' => $reg,
            'who' => $who,
            'date' => $date,
            'item_id' => $itemId,
            'item_name' => (string) $item['name'],
            'sort_order' => (int) ($item['sort_order'] ?? 0),
            'examiner_id' => $examinerId,
            'age' => $age,
            'scout' => $scout,
        ];
    }
    if ($errors && !$prepared) {
        return $errors;
    }

    usort($prepared, static function (array $a, array $b): int {
        $byReg = strcmp($a['reg'], $b['reg']);
        if ($byReg !== 0) {
            return $byReg;
        }
        if ($a['sort_order'] !== $b['sort_order']) {
            return $a['sort_order'] <=> $b['sort_order'];
        }
        return strcmp($a['date'], $b['date']);
    });

    $accepted = [];
    foreach ($prepared as $row) {
        $gapHit = null;
        foreach ($prepared as $other) {
            if ($other['reg'] !== $row['reg'] || $other['line'] === $row['line']) {
                continue;
            }
            if (award_request_days_apart($row['date'], $other['date']) < 7) {
                $gapHit = $other['date'];
                break;
            }
        }
        if ($gapHit !== null) {
            $errors[] = ['line' => $row['line'], 'message' => $row['who'] . ': only one ' . ($kind === 'progress' ? 'award' : 'proficiency badge') . ' can be recorded in any 7 days. Another row is dated ' . fmt_date($gapHit) . '.'];
            continue;
        }
        $extra = $accepted[$row['reg']] ?? [];
        if ($kind === 'progress') {
            $check = validate_award_assignment($conn, $row['reg'], $row['item_id'], $row['date'], $extra);
        } else {
            $check = validate_proficiency_assignment($conn, $row['reg'], $row['item_id'], $row['date']);
        }
        if ($check['error'] !== null) {
            $errors[] = ['line' => $row['line'], 'message' => $row['who'] . ' · ' . $row['item_name'] . ': ' . $check['error']];
            continue;
        }
        $accepted[$row['reg']][] = ['name' => $row['item_name'], 'date' => $row['date']];
    }
    usort($errors, static fn (array $a, array $b): int => $a['line'] <=> $b['line']);
    return $errors;
}

function award_request_next_reference(mysqli $conn): string
{
    $year = date('Y');
    $like = 'AR-' . $year . '-%';
    $stmt = $conn->prepare('SELECT reference_no FROM award_request WHERE reference_no LIKE ? ORDER BY id DESC LIMIT 1');
    $last = '';
    if ($stmt) {
        $stmt->bind_param('s', $like);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $last = (string) ($row['reference_no'] ?? '');
    }
    $n = 1;
    if (preg_match('/-(\d+)$/', $last, $m)) {
        $n = (int) $m[1] + 1;
    }
    return sprintf('AR-%s-%05d', $year, $n);
}

/**
 * @param array<string,mixed> $header
 * @param list<array<string,mixed>> $lines
 * @return array{ok:bool,error?:string,errors?:list<array{line:int,message:string}>,id?:int,reference?:string}
 */
function award_request_submit(mysqli $conn, array $header, array $lines, int $replaceId = 0): array
{
    ensure_award_request_schema($conn);
    $kind = ($header['request_kind'] ?? '') === 'proficiency' ? 'proficiency' : 'progress';
    $section = trim((string) ($header['section_name'] ?? ''));
    $source = ($header['source'] ?? '') === 'scout' ? 'scout' : 'leader';
    if ($section === '') {
        return ['ok' => false, 'error' => 'Choose a section.'];
    }
    if ($source === 'leader' && !award_request_section_allowed($conn, $section)) {
        return ['ok' => false, 'error' => 'That section is outside your Scout group.'];
    }
    if (!$lines) {
        return ['ok' => false, 'error' => 'Add at least one scout to the request.'];
    }
    if ($source === 'scout' && count($lines) !== 1) {
        return ['ok' => false, 'error' => 'A scout submits one badge at a time.'];
    }
    $problems = award_request_validate_lines($conn, $kind, $section, $lines, $source, $replaceId);
    if ($problems) {
        return ['ok' => false, 'error' => 'Correct or remove the rows listed below before submitting.', 'errors' => $problems];
    }

    $actor = award_request_actor();
    $existing = $replaceId > 0 ? award_request_get($conn, $replaceId) : null;
    if ($replaceId > 0) {
        if (!$existing || ($existing['status'] ?? '') !== 'returned' || !award_request_owned_by_actor($existing)) {
            return ['ok' => false, 'error' => 'That request cannot be submitted again.'];
        }
    }

    $conn->begin_transaction();
    if ($existing) {
        $requestId = (int) $existing['id'];
        $reference = (string) $existing['reference_no'];
        $conn->query('DELETE FROM award_request_line WHERE request_id = ' . $requestId);
        $note = '';
        $status = 'submitted';
        $stmt = $conn->prepare('UPDATE award_request SET request_kind=?, section_name=?, status=?, secretary_note=?, submitted_at=NOW(), reviewed_at=NULL, reviewed_by=NULL WHERE id=?');
        if (!$stmt) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Could not update the request.'];
        }
        $stmt->bind_param('ssssi', $kind, $section, $status, $note, $requestId);
        if (!$stmt->execute()) {
            $stmt->close();
            $conn->rollback();
            return ['ok' => false, 'error' => 'Could not update the request.'];
        }
        $stmt->close();
    } else {
        $reference = award_request_next_reference($conn);
        $groupName = trim((string) ($header['group_name'] ?? ''));
        $groupId = (int) ($header['wdb_group_id'] ?? 0);
        $regNo = $source === 'scout' ? (string) ($_SESSION['scout_reg_no'] ?? '') : null;
        $uid = $actor['user_id'] > 0 ? $actor['user_id'] : null;
        $person = $actor['person_id'] > 0 ? $actor['person_id'] : null;
        $label = mb_substr((string) ($header['requester_label'] ?? $actor['label']), 0, 120);
        $stmt = $conn->prepare(
            'INSERT INTO award_request
            (reference_no, request_kind, section_name, source, status, requester_label, requester_user_id, requester_person_id, requester_reg_no, group_name, wdb_group_id)
            VALUES (?,?,?,?,\'submitted\',?,?,?,?,?,?)'
        );
        if (!$stmt) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Could not save the request.'];
        }
        $stmt->bind_param('sssssiissi', $reference, $kind, $section, $source, $label, $uid, $person, $regNo, $groupName, $groupId);
        if (!$stmt->execute()) {
            $stmt->close();
            $reference = award_request_next_reference($conn);
            $stmt = $conn->prepare(
                'INSERT INTO award_request
                (reference_no, request_kind, section_name, source, status, requester_label, requester_user_id, requester_person_id, requester_reg_no, group_name, wdb_group_id)
                VALUES (?,?,?,?,\'submitted\',?,?,?,?,?,?)'
            );
            if (!$stmt) {
                $conn->rollback();
                return ['ok' => false, 'error' => 'Could not save the request.'];
            }
            $stmt->bind_param('sssssiissi', $reference, $kind, $section, $source, $label, $uid, $person, $regNo, $groupName, $groupId);
            if (!$stmt->execute()) {
                $stmt->close();
                $conn->rollback();
                return ['ok' => false, 'error' => 'Could not save the request.'];
            }
        }
        $requestId = (int) $stmt->insert_id;
        $stmt->close();
    }

    $ins = $conn->prepare(
        'INSERT INTO award_request_line
        (request_id, line_no, sc_reg_no, scout_name, complete_date, age_text, item_id, item_name, sort_order, examiner_id, examiner_name)
        VALUES (?,?,?,?,?,?,?,?,?,?,?)'
    );
    if (!$ins) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not save the request rows.'];
    }
    $n = 0;
    foreach ($lines as $line) {
        $n++;
        $reg = trim((string) $line['reg']);
        $scout = award_request_fetch_scout($conn, $reg);
        $item = award_request_item($conn, $kind, (int) $line['item_id']);
        $exam = examiner_bind_payload($conn, (int) $line['examiner_id']);
        if (!is_array($exam)) {
            $ins->close();
            $conn->rollback();
            return ['ok' => false, 'error' => 'Choose a badge examiner who can pass the selected badge.'];
        }
        $name = mb_substr(trim((string) ($scout['sc_firstName'] ?? '') . ' ' . (string) ($scout['sc_lastName'] ?? '')), 0, 160);
        $age = age_at_date((string) ($scout['sc_DOB'] ?? ''), (string) $line['date']);
        $itemName = mb_substr((string) ($item['name'] ?? ''), 0, 160);
        $sort = (int) ($item['sort_order'] ?? 0);
        $exName = mb_substr((string) ($exam['examiner_name'] ?? ''), 0, 160);
        $itemId = (int) $line['item_id'];
        $exId = (int) $line['examiner_id'];
        $date = (string) $line['date'];
        $ins->bind_param('iissssisiis', $requestId, $n, $reg, $name, $date, $age, $itemId, $itemName, $sort, $exId, $exName);
        if (!$ins->execute()) {
            $ins->close();
            $conn->rollback();
            return ['ok' => false, 'error' => 'Could not save a request row.'];
        }
    }
    $ins->close();
    $conn->commit();
    if (function_exists('log_scout_activity')) {
        log_scout_activity($conn, $source === 'scout' ? (string) ($_SESSION['scout_reg_no'] ?? '') : null, 'award_request.submit', 'Award request ' . $reference . ' submitted', [
            'kind' => $kind,
            'section' => $section,
            'lines' => count($lines),
        ]);
    }
    return ['ok' => true, 'id' => $requestId, 'reference' => $reference];
}

/** @return array<string,mixed>|null */
function award_request_get(mysqli $conn, int $id): ?array
{
    ensure_award_request_schema($conn);
    $stmt = $conn->prepare('SELECT * FROM award_request WHERE id = ? LIMIT 1');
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
    $lines = [];
    $ls = $conn->prepare('SELECT * FROM award_request_line WHERE request_id = ? ORDER BY line_no, id');
    if ($ls) {
        $ls->bind_param('i', $id);
        $ls->execute();
        $res = $ls->get_result();
        while ($res && ($line = $res->fetch_assoc())) {
            $lines[] = $line;
        }
        $ls->close();
    }
    $row['lines'] = $lines;
    return $row;
}

/** @return list<array<string,mixed>> */
function award_request_list(mysqli $conn, string $audience): array
{
    ensure_award_request_schema($conn);
    if ($audience === 'queue') {
        $sql = "SELECT * FROM award_request WHERE status = 'submitted' ORDER BY submitted_at ASC, id ASC";
        $res = @$conn->query($sql);
    } elseif ($audience === 'scout') {
        $reg = (string) ($_SESSION['scout_reg_no'] ?? '');
        $stmt = $conn->prepare('SELECT * FROM award_request WHERE source = \'scout\' AND requester_reg_no = ? ORDER BY id DESC');
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('s', $reg);
        $stmt->execute();
        $res = $stmt->get_result();
    } else {
        $actor = award_request_actor();
        $stmt = $conn->prepare(
            'SELECT * FROM award_request
             WHERE source = \'leader\' AND ((requester_person_id IS NOT NULL AND requester_person_id = ?) OR (requester_user_id IS NOT NULL AND requester_user_id = ?))
             ORDER BY id DESC'
        );
        if (!$stmt) {
            return [];
        }
        $person = $actor['person_id'];
        $uid = $actor['user_id'];
        $stmt->bind_param('ii', $person, $uid);
        $stmt->execute();
        $res = $stmt->get_result();
    }
    $rows = [];
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    if (isset($stmt) && $stmt instanceof mysqli_stmt) {
        $stmt->close();
    } elseif ($res) {
        $res->free();
    }
    return $rows;
}

/**
 * @return array{ok:bool,error?:string,id?:int}
 */
function award_request_insert_proficiency(mysqli $conn, string $reg, array $item, string $date, string $age, ?float $years, array $exam, string $by): array
{
    $name = function_exists('upper_text') ? upper_text((string) ($item['scf_Name'] ?? $item['name'] ?? '')) : (string) ($item['name'] ?? '');
    $yearsSql = $years === null ? '' : number_format($years, 2, '.', '');
    $exId = (int) ($exam['examiner_id'] ?? 0);
    $exLeader = (int) ($exam['examiner_leader_id'] ?? 0);
    $exName = (string) ($exam['examiner_name'] ?? '');
    $exPos = (string) ($exam['examiner_position'] ?? '');
    $exWarrant = (string) ($exam['examiner_warrant'] ?? '');
    if (column_exists($conn, 'scoutprof', 'examiner_id')) {
        $stmt = $conn->prepare('INSERT INTO scoutprof (sc_RegNo, scpr_Name, CompleteDate, age, age_years, recorded_by, examiner_id, examiner_leader_id, examiner_name, examiner_position, examiner_warrant) VALUES (?,?,?,?,NULLIF(?, \'\'),?,?,?,?,?,?)');
        if (!$stmt) {
            return ['ok' => false, 'error' => 'Could not prepare the proficiency record.'];
        }
        $stmt->bind_param('ssssssiisss', $reg, $name, $date, $age, $yearsSql, $by, $exId, $exLeader, $exName, $exPos, $exWarrant);
    } else {
        $stmt = $conn->prepare('INSERT INTO scoutprof (sc_RegNo, scpr_Name, CompleteDate, age) VALUES (?,?,?,?)');
        if (!$stmt) {
            return ['ok' => false, 'error' => 'Could not prepare the proficiency record.'];
        }
        $stmt->bind_param('ssss', $reg, $name, $date, $age);
    }
    if (!$stmt->execute()) {
        $err = $stmt->error;
        $stmt->close();
        return ['ok' => false, 'error' => $err !== '' ? $err : 'Could not save the proficiency badge.'];
    }
    $id = (int) $stmt->insert_id;
    $stmt->close();
    return ['ok' => true, 'id' => $id, 'name' => $name];
}

/** @return array{ok:bool,error?:string} */
function award_request_approve(mysqli $conn, int $id): array
{
    $request = award_request_get($conn, $id);
    if (!$request || ($request['status'] ?? '') !== 'submitted') {
        return ['ok' => false, 'error' => 'This request is not waiting for approval.'];
    }
    $kind = (string) $request['request_kind'];
    $lines = $request['lines'];
    usort($lines, static function (array $a, array $b): int {
        $byReg = strcmp((string) $a['sc_reg_no'], (string) $b['sc_reg_no']);
        if ($byReg !== 0) {
            return $byReg;
        }
        $order = (int) $a['sort_order'] <=> (int) $b['sort_order'];
        if ($order !== 0) {
            return $order;
        }
        return strcmp((string) $a['complete_date'], (string) $b['complete_date']);
    });
    $by = current_username();
    $conn->begin_transaction();
    foreach ($lines as $line) {
        $reg = (string) $line['sc_reg_no'];
        $date = (string) $line['complete_date'];
        $itemId = (int) $line['item_id'];
        $who = (string) $line['scout_name'];
        $exam = examiner_bind_payload($conn, (int) $line['examiner_id']);
        if (!$exam) {
            $conn->rollback();
            return ['ok' => false, 'error' => $who . ': the examiner is no longer available.'];
        }
        if ($kind === 'progress') {
            if (!examiner_is_eligible_for_award($conn, (int) $exam['examiner_id'], $itemId)) {
                $conn->rollback();
                return ['ok' => false, 'error' => $who . ': the examiner can no longer pass this award.'];
            }
            $check = validate_award_assignment($conn, $reg, $itemId, $date);
            if ($check['error'] !== null) {
                $conn->rollback();
                return ['ok' => false, 'error' => $who . ' · ' . $line['item_name'] . ': ' . $check['error']];
            }
            $saved = insert_scout_award_record($conn, $reg, $check['item'], $date, $check['age'], $check['age_years'], $exam, $by);
            if (empty($saved['ok'])) {
                $conn->rollback();
                return ['ok' => false, 'error' => $saved['error'] ?? 'Could not record the award.'];
            }
            $find = $conn->prepare('SELECT scaw_Id FROM scoutaward WHERE sc_RegNo = ? AND sca_Name = ? AND CompleteDate = ? ORDER BY scaw_Id DESC LIMIT 1');
            $earned = 0;
            if ($find) {
                $badgeName = (string) ($check['item']['sca_Name'] ?? $line['item_name']);
                $find->bind_param('sss', $reg, $badgeName, $date);
                $find->execute();
                $found = $find->get_result()->fetch_assoc();
                $find->close();
                $earned = (int) ($found['scaw_Id'] ?? 0);
            }
            log_scout_activity($conn, $reg, 'award.add', 'Award recorded from request ' . $request['reference_no'] . ': ' . $line['item_name'], [
                'passed' => $date,
                'age' => $check['age'],
                'examiner' => $exam['examiner_name'] ?? '',
                'request' => $request['reference_no'],
            ]);
        } else {
            if (!examiner_is_eligible_for_proficiency($conn, (int) $exam['examiner_id'], $itemId)) {
                $conn->rollback();
                return ['ok' => false, 'error' => $who . ': the examiner can no longer pass this badge.'];
            }
            $check = validate_proficiency_assignment($conn, $reg, $itemId, $date);
            if ($check['error'] !== null) {
                $conn->rollback();
                return ['ok' => false, 'error' => $who . ' · ' . $line['item_name'] . ': ' . $check['error']];
            }
            $saved = award_request_insert_proficiency($conn, $reg, $check['item'], $date, $check['age'], $check['age_years'], $exam, $by);
            if (empty($saved['ok'])) {
                $conn->rollback();
                return ['ok' => false, 'error' => $saved['error'] ?? 'Could not record the proficiency badge.'];
            }
            $earned = (int) ($saved['id'] ?? 0);
            log_scout_activity($conn, $reg, 'prof.add', 'Proficiency recorded from request ' . $request['reference_no'] . ': ' . $line['item_name'], [
                'passed' => $date,
                'age' => $check['age'],
                'examiner' => $exam['examiner_name'] ?? '',
                'request' => $request['reference_no'],
            ]);
        }
        $mark = $conn->prepare('UPDATE award_request_line SET earned_id = ?, age_text = ? WHERE id = ?');
        if ($mark) {
            $lineId = (int) $line['id'];
            $ageText = (string) $check['age'];
            $mark->bind_param('isi', $earned, $ageText, $lineId);
            $mark->execute();
            $mark->close();
        }
    }
    $status = 'approved';
    $upd = $conn->prepare('UPDATE award_request SET status = ?, reviewed_at = NOW(), reviewed_by = ?, secretary_note = \'\' WHERE id = ? AND status = \'submitted\'');
    if (!$upd) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not approve the request.'];
    }
    $upd->bind_param('ssi', $status, $by, $id);
    $upd->execute();
    if ($upd->affected_rows !== 1) {
        $upd->close();
        $conn->rollback();
        return ['ok' => false, 'error' => 'This request was already reviewed.'];
    }
    $upd->close();
    $conn->commit();
    return ['ok' => true];
}

/** @return array{ok:bool,error?:string} */
function award_request_return(mysqli $conn, int $id, string $note): array
{
    $note = trim($note);
    if ($note === '') {
        return ['ok' => false, 'error' => 'Write a note explaining what must be corrected.'];
    }
    $note = mb_substr($note, 0, 500);
    $by = current_username();
    $stmt = $conn->prepare('UPDATE award_request SET status = \'returned\', secretary_note = ?, reviewed_at = NOW(), reviewed_by = ? WHERE id = ? AND status = \'submitted\'');
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not return the request.'];
    }
    $stmt->bind_param('ssi', $note, $by, $id);
    $stmt->execute();
    $ok = $stmt->affected_rows === 1;
    $stmt->close();
    if (!$ok) {
        return ['ok' => false, 'error' => 'This request is not waiting for approval.'];
    }
    log_scout_activity($conn, null, 'award_request.return', 'Award request returned', ['id' => $id, 'note' => $note]);
    return ['ok' => true];
}

function examiner_signature_dir(): string
{
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'examiner-signatures';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

/** @return array{ok:bool,error?:string,path?:string} */
function examiner_save_signature(mysqli $conn, int $examinerId, array $file): array
{
    ensure_examiner_schema($conn);
    if ($examinerId <= 0) {
        return ['ok' => false, 'error' => 'Choose an examiner.'];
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
    $name = 'sig_' . $examinerId . '_' . bin2hex(random_bytes(6)) . '.' . $map[$mime];
    $dest = examiner_signature_dir() . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($tmp, $dest)) {
        return ['ok' => false, 'error' => 'Could not store the signature.'];
    }
    $rel = 'storage/examiner-signatures/' . $name;
    $prev = '';
    $cur = $conn->prepare('SELECT signature_path FROM badge_examiner WHERE id = ? LIMIT 1');
    if ($cur) {
        $cur->bind_param('i', $examinerId);
        $cur->execute();
        $row = $cur->get_result()->fetch_assoc();
        $cur->close();
        $prev = (string) ($row['signature_path'] ?? '');
    }
    $stmt = $conn->prepare('UPDATE badge_examiner SET signature_path = ? WHERE id = ?');
    if (!$stmt) {
        @unlink($dest);
        return ['ok' => false, 'error' => 'Could not save the signature.'];
    }
    $stmt->bind_param('si', $rel, $examinerId);
    if (!$stmt->execute()) {
        $stmt->close();
        @unlink($dest);
        return ['ok' => false, 'error' => 'Could not save the signature.'];
    }
    $stmt->close();
    if ($prev !== '' && $prev !== $rel) {
        $old = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $prev);
        if (is_file($old) && str_starts_with(realpath($old) ?: '', realpath(examiner_signature_dir()) ?: '___')) {
            @unlink($old);
        }
    }
    return ['ok' => true, 'path' => $rel];
}

function examiner_signature_file(mysqli $conn, int $examinerId): ?string
{
    ensure_examiner_schema($conn);
    $stmt = $conn->prepare('SELECT signature_path FROM badge_examiner WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $examinerId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $rel = str_replace('\\', '/', (string) ($row['signature_path'] ?? ''));
    if ($rel === '' || str_contains($rel, '..')) {
        return null;
    }
    $full = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    $root = realpath(examiner_signature_dir());
    $real = realpath($full);
    if ($root === false || $real === false || !str_starts_with($real, $root) || !is_file($real)) {
        return null;
    }
    return $real;
}

/** @return array<string,mixed>|null */
function badge_secretary_current(mysqli $conn): ?array
{
    ensure_award_request_schema($conn);
    $res = @$conn->query('SELECT * FROM badge_secretary_appointment WHERE is_current = 1 ORDER BY id DESC LIMIT 1');
    $row = $res ? $res->fetch_assoc() : null;
    if ($res) {
        $res->free();
    }
    return $row ?: null;
}

function badge_secretary_for_user(mysqli $conn, int $userId): ?array
{
    if ($userId <= 0) {
        return null;
    }
    ensure_award_request_schema($conn);
    $stmt = $conn->prepare('SELECT * FROM badge_secretary_appointment WHERE wdb_user_id = ? AND is_current = 1 ORDER BY id DESC LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

/** open, pending, expired, or none. A row saved before dates existed uses its appointment year. */
function badge_secretary_period_status(?array $row): string
{
    if (!$row || (int) ($row['is_current'] ?? 0) !== 1) {
        return 'none';
    }
    $from = trim((string) ($row['valid_from'] ?? ''));
    $until = trim((string) ($row['valid_until'] ?? ''));
    if ($from === '' || $until === '') {
        $year = (int) ($row['appointment_year'] ?? 0);
        if ($year >= 2000 && $year <= 2100) {
            $from = sprintf('%04d-01-01', $year);
            $until = sprintf('%04d-12-31', $year);
        }
    }
    $today = date('Y-m-d');
    if ($from !== '' && $today < $from) {
        return 'pending';
    }
    if ($until !== '' && $today > $until) {
        return 'expired';
    }
    return 'open';
}

function badge_secretary_access_open(mysqli $conn, int $userId): bool
{
    return badge_secretary_period_status(badge_secretary_for_user($conn, $userId)) === 'open';
}

function badge_secretary_period_label(?array $row): string
{
    if (!$row) {
        return '';
    }
    $from = trim((string) ($row['valid_from'] ?? ''));
    $until = trim((string) ($row['valid_until'] ?? ''));
    if ($from === '' || $until === '') {
        $year = (int) ($row['appointment_year'] ?? 0);
        return $year > 0 ? 'Year ' . $year : '';
    }
    $fmt = static function (string $d): string {
        $ts = strtotime($d);
        return $ts ? date('j M Y', $ts) : $d;
    };
    return $fmt($from) . ' – ' . $fmt($until);
}

function badge_secretary_appoint(mysqli $conn, int $userId, array $fields): array
{
    ensure_award_request_schema($conn);
    $name = mb_substr(trim((string) ($fields['full_name'] ?? '')), 0, 150);
    $phone = mb_substr(trim((string) ($fields['contact_number'] ?? '')), 0, 40);
    $email = mb_substr(trim((string) ($fields['email'] ?? '')), 0, 150);
    $from = trim((string) ($fields['valid_from'] ?? ''));
    $until = trim((string) ($fields['valid_until'] ?? ''));
    $note = mb_substr(trim((string) ($fields['note'] ?? '')), 0, 255);
    if ($userId <= 0 || $name === '') {
        return ['ok' => false, 'error' => 'Enter the Badge Secretary name.'];
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $until)) {
        return ['ok' => false, 'error' => 'Enter the validity start date and end date.'];
    }
    if ($until < $from) {
        return ['ok' => false, 'error' => 'The validity end date must be on or after the start date.'];
    }
    $year = (int) substr($from, 0, 4);
    $by = current_username();
    $current = badge_secretary_current($conn);
    if ($current && (int) $current['wdb_user_id'] === $userId) {
        $stmt = $conn->prepare('UPDATE badge_secretary_appointment SET full_name=?, contact_number=?, email=?, appointment_year=?, valid_from=?, valid_until=?, note=?, appointed_by=? WHERE id=?');
        if (!$stmt) {
            return ['ok' => false, 'error' => 'Could not update the Badge Secretary.'];
        }
        $id = (int) $current['id'];
        $stmt->bind_param('sssissssi', $name, $phone, $email, $year, $from, $until, $note, $by, $id);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok ? ['ok' => true] : ['ok' => false, 'error' => 'Could not update the Badge Secretary.'];
    }
    $conn->query('UPDATE badge_secretary_appointment SET is_current = 0, closed_at = NOW() WHERE is_current = 1');
    $stmt = $conn->prepare('INSERT INTO badge_secretary_appointment (wdb_user_id, full_name, contact_number, email, appointment_year, valid_from, valid_until, is_current, note, appointed_by) VALUES (?,?,?,?,?,?,?,1,?,?)');
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not save the Badge Secretary.'];
    }
    $stmt->bind_param('isssissss', $userId, $name, $phone, $email, $year, $from, $until, $note, $by);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok ? ['ok' => true] : ['ok' => false, 'error' => 'Could not save the Badge Secretary.'];
}

function badge_secretary_login_blocked(array $access): bool
{
    return !empty($access['badge_secretary_expired']) && (string) ($access['level'] ?? '') === ACCESS_NONE;
}

function badge_secretary_block_session(): void
{
    $_SESSION = [
        'login_notice' => 'This Badge Secretary appointment is outside its validity period. Sign-in stays closed until an administrator extends the dates in Staff access.',
    ];
}

function badge_secretary_close_user(mysqli $conn, int $userId): void
{
    ensure_award_request_schema($conn);
    $stmt = $conn->prepare('UPDATE badge_secretary_appointment SET is_current = 0, closed_at = NOW() WHERE wdb_user_id = ? AND is_current = 1');
    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $stmt->close();
    }
}

/** @return list<array<string,mixed>> */
function award_request_catalog(mysqli $conn, string $kind, string $section): array
{
    $rows = [];
    if ($kind === 'progress') {
        $res = @$conn->query('SELECT sca_Id AS id, sca_Name AS name, section_name, sort_order FROM sc_award WHERE COALESCE(is_active,1)=1 ORDER BY sort_order, sca_Name');
    } else {
        $res = @$conn->query('SELECT scf_Id AS id, scf_Name AS name, Section AS section_name, 0 AS sort_order FROM sc_profeciency WHERE COALESCE(is_active,1)=1 ORDER BY scf_Name');
    }
    while ($res && ($row = $res->fetch_assoc())) {
        if (sections_match((string) ($row['section_name'] ?? ''), $section)) {
            $rows[] = $row;
        }
    }
    if ($res) {
        $res->free();
    }
    return $rows;
}

/** @return array<int,list<array{id:int,label:string}>> */
function award_request_examiner_map(mysqli $conn, string $kind, array $items): array
{
    $map = [];
    foreach ($items as $item) {
        $id = (int) $item['id'];
        $people = $kind === 'progress' ? fetch_examiners_for_award($conn, $id) : fetch_examiners_for_proficiency($conn, $id);
        $map[$id] = [];
        foreach ($people as $ex) {
            $map[$id][] = [
                'id' => (int) $ex['id'],
                'label' => examiner_option_label($ex),
            ];
        }
    }
    return $map;
}

/**
 * Progress badges a scout may ask for: the next pathway step, and awards that sit off the pathway.
 * @return list<int>
 */
function award_request_eligible_progress_ids(mysqli $conn, string $reg, string $section): array
{
    $catalog = fetch_award_catalog($conn, true);
    $ids = [];
    $next = null;
    foreach (section_pathway_awards($catalog, $section) as $row) {
        if (scout_award_passed_on($conn, $reg, (string) $row['sca_Name']) === null) {
            $next = (int) $row['sca_Id'];
            break;
        }
    }
    if ($next) {
        $ids[] = $next;
    }
    foreach ($catalog as $row) {
        if ((int) ($row['sort_order'] ?? 0) > 0) {
            continue;
        }
        if (!sections_match((string) ($row['section_name'] ?? ''), $section)) {
            continue;
        }
        if (scout_already_has_named($conn, 'scoutaward', 'sca_Name', $reg, (string) $row['sca_Name'])) {
            continue;
        }
        $ids[] = (int) $row['sca_Id'];
    }
    return array_values(array_unique($ids));
}
