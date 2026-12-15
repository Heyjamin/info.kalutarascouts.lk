<?php
/**
 * Badge examiners: register Scout Leaders / District Officers from WDB,
 * and bind them onto scout proficiency / award records.
 */

function ensure_examiner_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $conn->query("CREATE TABLE IF NOT EXISTS `badge_examiner` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `wdb_leader_id` INT UNSIGNED NULL DEFAULT NULL,
        `warrant_no` VARCHAR(80) NULL DEFAULT NULL,
        `full_name` VARCHAR(200) NOT NULL,
        `position_name` VARCHAR(120) NOT NULL,
        `group_name` VARCHAR(200) NULL DEFAULT NULL,
        `school_name` VARCHAR(200) NULL DEFAULT NULL,
        `address` VARCHAR(255) NULL DEFAULT NULL,
        `contact_number` VARCHAR(30) NULL DEFAULT NULL,
        `email_address` VARCHAR(150) NULL DEFAULT NULL,
        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
        `registered_by` VARCHAR(60) NULL DEFAULT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_badge_examiner_leader` (`wdb_leader_id`),
        KEY `idx_badge_examiner_active` (`is_active`),
        KEY `idx_badge_examiner_name` (`full_name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Allow manual examiners without a Warrant DB leader id (multiple NULLs OK under UNIQUE).
    @$conn->query('ALTER TABLE `badge_examiner` MODIFY `wdb_leader_id` INT UNSIGNED NULL DEFAULT NULL');

    foreach ([
        ['badge_examiner', 'address', 'VARCHAR(255) NULL DEFAULT NULL'],
        ['badge_examiner', 'contact_number', 'VARCHAR(30) NULL DEFAULT NULL'],
        ['badge_examiner', 'email_address', 'VARCHAR(150) NULL DEFAULT NULL'],
        // internal = Scout Leader / District Officer, external = outside professional person.
        ['badge_examiner', 'examiner_type', "VARCHAR(10) NOT NULL DEFAULT 'internal'"],
        ['badge_examiner', 'nic', 'VARCHAR(20) NULL DEFAULT NULL'],
    ] as [$table, $column, $definition]) {
        if (!column_exists($conn, $table, $column)) {
            if ($conn->query('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition)) {
                column_exists($conn, $table, $column, true);
            }
        }
    }

    $conn->query("CREATE TABLE IF NOT EXISTS `badge_examiner_proficiency` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `examiner_id` INT UNSIGNED NOT NULL,
        `proficiency_id` INT UNSIGNED NOT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_examiner_prof` (`examiner_id`, `proficiency_id`),
        KEY `idx_exam_prof_examiner` (`examiner_id`),
        KEY `idx_exam_prof_badge` (`proficiency_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS `badge_examiner_award` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `examiner_id` INT UNSIGNED NOT NULL,
        `award_id` INT UNSIGNED NOT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_examiner_award` (`examiner_id`, `award_id`),
        KEY `idx_exam_award_examiner` (`examiner_id`),
        KEY `idx_exam_award_badge` (`award_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    examiner_add_foreign_key(
        $conn,
        'badge_examiner_award',
        'fk_bea_examiner',
        'ALTER TABLE `badge_examiner_award` ADD CONSTRAINT `fk_bea_examiner` FOREIGN KEY (`examiner_id`) REFERENCES `badge_examiner` (`id`) ON DELETE CASCADE'
    );
    examiner_add_foreign_key(
        $conn,
        'badge_examiner_award',
        'fk_bea_award',
        'ALTER TABLE `badge_examiner_award` ADD CONSTRAINT `fk_bea_award` FOREIGN KEY (`award_id`) REFERENCES `sc_award` (`sca_Id`) ON DELETE CASCADE'
    );
    examiner_add_foreign_key(
        $conn,
        'badge_examiner_proficiency',
        'fk_bep_examiner',
        'ALTER TABLE `badge_examiner_proficiency` ADD CONSTRAINT `fk_bep_examiner` FOREIGN KEY (`examiner_id`) REFERENCES `badge_examiner` (`id`) ON DELETE CASCADE'
    );
    examiner_add_foreign_key(
        $conn,
        'badge_examiner_proficiency',
        'fk_bep_proficiency',
        'ALTER TABLE `badge_examiner_proficiency` ADD CONSTRAINT `fk_bep_proficiency` FOREIGN KEY (`proficiency_id`) REFERENCES `sc_profeciency` (`scf_Id`) ON DELETE CASCADE'
    );

    if (!column_exists($conn, 'badge_examiner', 'photo_path')) {
        if ($conn->query('ALTER TABLE `badge_examiner` ADD COLUMN `photo_path` VARCHAR(200) NULL DEFAULT NULL AFTER `email_address`')) {
            column_exists($conn, 'badge_examiner', 'photo_path', true);
        }
    }
    if (!column_exists($conn, 'badge_examiner', 'signature_path')) {
        if ($conn->query('ALTER TABLE `badge_examiner` ADD COLUMN `signature_path` VARCHAR(200) NULL DEFAULT NULL AFTER `photo_path`')) {
            column_exists($conn, 'badge_examiner', 'signature_path', true);
        }
    }

    $conn->query("CREATE TABLE IF NOT EXISTS `portal_login_log` (
        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `auth_type` ENUM('staff','scout') NOT NULL,
        `actor_name` VARCHAR(120) NOT NULL,
        `actor_id` INT UNSIGNED NULL DEFAULT NULL,
        `full_name` VARCHAR(200) NULL DEFAULT NULL,
        `ip_address` VARCHAR(45) NULL DEFAULT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_portal_login_created` (`created_at`),
        KEY `idx_portal_login_type` (`auth_type`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $examCols = [
        ['scoutprof', 'examiner_id', 'INT UNSIGNED NULL DEFAULT NULL'],
        ['scoutprof', 'examiner_leader_id', 'INT UNSIGNED NULL DEFAULT NULL'],
        ['scoutprof', 'examiner_name', 'VARCHAR(200) NULL DEFAULT NULL'],
        ['scoutprof', 'examiner_position', 'VARCHAR(120) NULL DEFAULT NULL'],
        ['scoutprof', 'examiner_warrant', 'VARCHAR(80) NULL DEFAULT NULL'],
        ['scoutaward', 'examiner_id', 'INT UNSIGNED NULL DEFAULT NULL'],
        ['scoutaward', 'examiner_leader_id', 'INT UNSIGNED NULL DEFAULT NULL'],
        ['scoutaward', 'examiner_name', 'VARCHAR(200) NULL DEFAULT NULL'],
        ['scoutaward', 'examiner_position', 'VARCHAR(120) NULL DEFAULT NULL'],
        ['scoutaward', 'examiner_warrant', 'VARCHAR(80) NULL DEFAULT NULL'],
    ];
    foreach ($examCols as [$table, $column, $definition]) {
        if (!column_exists($conn, $table, $column)) {
            if ($conn->query('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition)) {
                column_exists($conn, $table, $column, true);
            }
        }
    }
}

function examiner_add_foreign_key(mysqli $conn, string $table, string $name, string $sql): void
{
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table) ?? '';
    $name = preg_replace('/[^a-zA-Z0-9_]/', '', $name) ?? '';
    if ($table === '' || $name === '') {
        return;
    }
    $stmt = $conn->prepare('SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = \'FOREIGN KEY\' LIMIT 1');
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('ss', $table, $name);
    $stmt->execute();
    $exists = (bool) $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($exists) {
        return;
    }
    @$conn->query($sql);
}

function log_portal_login(mysqli $conn, string $authType, string $actorName, ?int $actorId = null, string $fullName = ''): void
{
    ensure_examiner_schema($conn);
    $authType = $authType === 'scout' ? 'scout' : 'staff';
    $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $actorName = substr(trim($actorName), 0, 120);
    $fullName = substr(trim($fullName), 0, 200);
    if ($actorId !== null && $actorId > 0) {
        $stmt = @$conn->prepare('INSERT INTO portal_login_log (auth_type, actor_name, actor_id, full_name, ip_address) VALUES (?,?,?,?,?)');
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('ssiss', $authType, $actorName, $actorId, $fullName, $ip);
    } else {
        $stmt = @$conn->prepare('INSERT INTO portal_login_log (auth_type, actor_name, actor_id, full_name, ip_address) VALUES (?, ?, NULL, ?, ?)');
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('ssss', $authType, $actorName, $fullName, $ip);
    }
    $stmt->execute();
    $stmt->close();
}

function wdb_column_map(mysqli $conn, string $table): array
{
    $map = [];
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    if ($table === '') {
        return $map;
    }
    $res = @$conn->query("SHOW COLUMNS FROM `$table`");
    if (!$res) {
        // Fallback when SHOW is restricted
        $res = @$conn->query("SELECT * FROM `$table` LIMIT 0");
        if ($res) {
            $fields = $res->fetch_fields();
            if (is_array($fields)) {
                foreach ($fields as $f) {
                    $map[strtolower($f->name)] = $f->name;
                }
            }
            $res->free();
        }
        return $map;
    }
    while ($row = $res->fetch_assoc()) {
        $map[strtolower((string) $row['Field'])] = (string) $row['Field'];
    }
    $res->free();
    return $map;
}

function wdb_pick_column(array $map, array $candidates): ?string
{
    foreach ($candidates as $c) {
        $key = strtolower($c);
        if (isset($map[$key])) {
            return $map[$key];
        }
    }
    return null;
}

/**
 * True when kalutar1_wdb matches sql/Leaders_schema.sql
 * (leaders.person_id + people + warrants.appointment_post_id).
 */
function wdb_is_leaders_schema(mysqli $conn_wdb): bool
{
    $leaders = wdb_column_map($conn_wdb, 'leaders');
    $people = wdb_column_map($conn_wdb, 'people');
    return isset($leaders['id'], $leaders['person_id'], $people['id'], $people['full_name']);
}

/** Resolve the leaders table name in Warrant DB. */
function wdb_find_leaders_table(mysqli $conn_wdb): ?string
{
    // Prefer Leaders_schema.sql table `leaders` (person_id / scout_group_id).
    $preferred = ['leaders', 'sc_master', 'scout_leaders', 'leader', 'wdb_leaders'];
    $scored = [];
    foreach ($preferred as $name) {
        $map = wdb_column_map($conn_wdb, $name);
        if (!$map) {
            continue;
        }
        $score = 0;
        if ($name === 'leaders' && isset($map['person_id'], $map['scout_group_id'])) {
            $score += 20;
        }
        if (isset($map['person_id'])) {
            $score += 8;
        }
        if (isset($map['scm_id'])) {
            $score += 6;
        }
        if (isset($map['id']) || isset($map['leader_id'])) {
            $score += 5;
        }
        if (isset($map['registration_number']) || isset($map['scout_group_id'])) {
            $score += 4;
        }
        if (isset($map['scm_scposition']) || isset($map['position_name']) || isset($map['position'])) {
            $score += 3;
        }
        if (isset($map['scm_firstname']) || isset($map['full_name'])) {
            $score += 2;
        }
        $scored[$name] = $score;
    }
    if ($scored) {
        arsort($scored);
        return (string) array_key_first($scored);
    }
    $res = @$conn_wdb->query('SHOW TABLES');
    if (!$res) {
        return null;
    }
    while ($row = $res->fetch_array()) {
        $t = (string) ($row[0] ?? '');
        if ($t !== '' && preg_match('/^(leaders|sc_master)$/i', $t)) {
            $res->free();
            return $t;
        }
    }
    $res->data_seek(0);
    while ($row = $res->fetch_array()) {
        $t = (string) ($row[0] ?? '');
        if ($t !== '' && preg_match('/leader|scoutmaster/i', $t)) {
            $res->free();
            return $t;
        }
    }
    $res->free();
    return null;
}

function wdb_leaders_last_error(?string $set = null): string
{
    static $err = '';
    if ($set !== null) {
        $err = $set;
    }
    return $err;
}

/**
 * Candidates from sql/Leaders_schema.sql:
 * leaders ↔ people ↔ scout_groups ↔ warrants ↔ appointment_posts
 * (+ optional leader_district_appointments ↔ district_posts).
 *
 * @return list<array{leader_id:int,warrant_no:string,full_name:string,position_name:string,group_name:string,school_name:string,address?:string,contact_number?:string,email_address?:string}>
 */
function fetch_wdb_examiner_candidates_from_leaders_schema(mysqli $conn_wdb): array
{
    $out = [];
    $hasWarrants = (bool) wdb_column_map($conn_wdb, 'warrants');
    $hasPosts = (bool) wdb_column_map($conn_wdb, 'appointment_posts');
    $hasDistrict = wdb_column_map($conn_wdb, 'leader_district_appointments')
        && wdb_column_map($conn_wdb, 'district_posts');

    $select = [
        'l.id AS leader_id',
        'l.registration_number AS leader_reg',
        'p.full_name AS full_name',
        'COALESCE(p.nic, \'\') AS nic',
        'COALESCE(p.address, \'\') AS address',
        'COALESCE(p.phone, \'\') AS contact_number',
        'COALESCE(p.email, \'\') AS email_address',
        'COALESCE(g.name, \'\') AS group_name',
        'COALESCE(g.school_or_institute, \'\') AS school_name',
    ];
    $leaderCols = wdb_column_map($conn_wdb, 'leaders');
    $peopleCols = wdb_column_map($conn_wdb, 'people');
    $leaderPhoto = wdb_pick_column($leaderCols, ['photo_path', 'photo', 'profile_photo', 'profile_picture', 'image_path', 'avatar']);
    $peoplePhoto = wdb_pick_column($peopleCols, ['photo_path', 'photo', 'profile_photo', 'profile_picture', 'image_path', 'avatar']);
    $photoBits = [];
    if ($leaderPhoto) {
        $photoBits[] = "NULLIF(l.`$leaderPhoto`, '')";
    }
    if ($peoplePhoto) {
        $photoBits[] = "NULLIF(p.`$peoplePhoto`, '')";
    }
    $select[] = ($photoBits ? 'COALESCE(' . implode(', ', $photoBits) . ", '')" : "''") . ' AS photo_path';
    $joins = ' FROM `leaders` l
        INNER JOIN `people` p ON p.id = l.person_id
        LEFT JOIN `scout_groups` g ON g.id = l.scout_group_id';

    if ($hasWarrants) {
        $select[] = 'COALESCE(w.warrant_number, \'\') AS warrant_no';
        $select[] = 'COALESCE(wg.name, \'\') AS warrant_group_name';
        $select[] = 'COALESCE(wg.school_or_institute, \'\') AS warrant_school_name';
        $joins .= ' LEFT JOIN `warrants` w ON w.leader_id = l.id AND w.status = \'active\'';
        $joins .= ' LEFT JOIN `scout_groups` wg ON wg.id = w.scout_group_id';
        if ($hasPosts) {
            $select[] = 'COALESCE(ap.name, \'\') AS warrant_post';
            $joins .= ' LEFT JOIN `appointment_posts` ap ON ap.id = w.appointment_post_id';
        } else {
            $select[] = '\'\' AS warrant_post';
        }
    } else {
        $select[] = 'COALESCE(l.registration_number, \'\') AS warrant_no';
        $select[] = '\'\' AS warrant_group_name';
        $select[] = '\'\' AS warrant_school_name';
        $select[] = '\'\' AS warrant_post';
    }

    if ($hasDistrict) {
        $select[] = 'COALESCE(dp.name, \'\') AS district_post';
        $joins .= ' LEFT JOIN `leader_district_appointments` lda ON lda.leader_id = l.id AND lda.retired_on IS NULL';
        $joins .= ' LEFT JOIN `district_posts` dp ON dp.id = lda.district_post_id';
    } else {
        $select[] = '\'\' AS district_post';
    }

    $sql = 'SELECT ' . implode(', ', $select) . $joins . ' WHERE l.is_active = 1 ORDER BY p.full_name, l.id';
    $res = @$conn_wdb->query($sql);
    if (!$res) {
        wdb_leaders_last_error('Leaders_schema query failed: ' . $conn_wdb->error);
        return $out;
    }

    /** @var array<int, array<string,mixed>> $byLeader */
    $byLeader = [];
    while ($row = $res->fetch_assoc()) {
        $id = (int) ($row['leader_id'] ?? 0);
        if ($id <= 0) {
            continue;
        }
        if (!isset($byLeader[$id])) {
            $byLeader[$id] = [
                'leader_id' => $id,
                'warrant_no' => '',
                'full_name' => trim((string) ($row['full_name'] ?? '')),
                'nic' => examiner_normalize_nic((string) ($row['nic'] ?? '')),
                'position_name' => '',
                'group_name' => trim((string) ($row['group_name'] ?? '')),
                'school_name' => trim((string) ($row['school_name'] ?? '')),
                'address' => trim((string) ($row['address'] ?? '')),
                'contact_number' => trim((string) ($row['contact_number'] ?? '')),
                'email_address' => trim((string) ($row['email_address'] ?? '')),
                'photo_path' => trim((string) ($row['photo_path'] ?? '')),
                '_posts' => [],
            ];
        }
        if ($byLeader[$id]['photo_path'] === '') {
            $byLeader[$id]['photo_path'] = trim((string) ($row['photo_path'] ?? ''));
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
        foreach (['warrant_post', 'district_post'] as $postKey) {
            $post = trim((string) ($row[$postKey] ?? ''));
            if ($post !== '') {
                $byLeader[$id]['_posts'][$post] = true;
            }
        }
    }
    $res->free();

    foreach ($byLeader as $row) {
        $chosen = '';
        foreach (array_keys($row['_posts']) as $post) {
            if (examiner_position_allowed($post)) {
                $chosen = $post;
                break;
            }
        }
        unset($row['_posts']);
        if ($chosen === '') {
            continue;
        }
        $row['position_name'] = $chosen;
        $out[] = $row;
    }

    if (!$out) {
        wdb_leaders_last_error('No active Scout Leader / District Officer warrants or district posts matched in Leaders schema.');
    }
    return $out;
}

function examiner_position_allowed(string $position): bool
{
    $p = strtolower(trim($position));
    if ($p === '') {
        return false;
    }
    // Exclude Assistant Scout Leader / ASL (not badge examiners in this portal).
    if (preg_match('/\bassistant\s+scout\s+leader\b|\basl\b/i', $position)) {
        return false;
    }
    $ok = [
        'scout leader',
        'group scout leader',
        'gsl',
        'district officer',
        'assistant district commissioner',
        'adc',
        'district commissioner',
        'district scout commissioner',
        'dc',
    ];
    foreach ($ok as $needle) {
        if ($p === $needle || str_contains($p, $needle)) {
            return true;
        }
    }
    if (preg_match('/\bscout\s+leader\b/i', $position) && !preg_match('/\bassistant\b/i', $position)) {
        return true;
    }
    if (preg_match('/\bdistrict\b/i', $position) && preg_match('/officer|commissioner/i', $position)) {
        return true;
    }
    return false;
}

/**
 * Read Scout Leader / District Officer candidates from Warrant DB (read-only).
 * Prefers sql/Leaders_schema.sql mappings; falls back to legacy sc_master if needed.
 *
 * @return list<array{leader_id:int,warrant_no:string,full_name:string,position_name:string,group_name:string,school_name:string,address?:string,contact_number?:string,email_address?:string}>
 */
function fetch_wdb_examiner_candidates(mysqli $conn_wdb): array
{
    $out = [];
    wdb_leaders_last_error('');

    if (wdb_is_leaders_schema($conn_wdb)) {
        return fetch_wdb_examiner_candidates_from_leaders_schema($conn_wdb);
    }

    $leadersTable = wdb_find_leaders_table($conn_wdb);
    if (!$leadersTable) {
        wdb_leaders_last_error('No leaders table found in Warrant DB (expected `leaders` per Leaders_schema.sql).');
        return $out;
    }

    $leaders = wdb_column_map($conn_wdb, $leadersTable);
    if (!$leaders) {
        wdb_leaders_last_error('Could not read columns for `' . $leadersTable . '`: ' . $conn_wdb->error);
        return $out;
    }

    $leaderId = wdb_pick_column($leaders, ['id', 'leader_id', 'scm_Id', 'scm_id']);
    $personId = wdb_pick_column($leaders, ['person_id', 'people_id', 'personId']);
    $groupId = wdb_pick_column($leaders, ['scout_group_id', 'group_id', 'wdb_group_id', 'scm_GroupId', 'scg_Id']);
    $groupNameCol = wdb_pick_column($leaders, ['group_name', 'scm_Group', 'scout_group', 'group']);
    $positionId = wdb_pick_column($leaders, ['position_id', 'scm_position_id', 'scmp_Id']);
    $positionNameCol = wdb_pick_column($leaders, ['position_name', 'scout_position', 'sc_position', 'position', 'scm_ScPosition', 'scm_Position']);
    // Leaders_schema: registration_number is leader reg; warrant_number lives on warrants.
    $warrantCol = wdb_pick_column($leaders, ['warrant_number', 'warrant_no', 'registration_number', 'warrant', 'reg_no', 'scm_RegNo']);
    $activeCol = wdb_pick_column($leaders, ['is_active', 'active', 'status', 'scm_Status']);
    $nameOnLeader = wdb_pick_column($leaders, ['full_name', 'name', 'leader_name', 'scm_Name', 'scm_FullName']);
    $firstOnLeader = wdb_pick_column($leaders, ['first_name', 'firstname', 'scm_firstName']);
    $lastOnLeader = wdb_pick_column($leaders, ['last_name', 'lastname', 'scm_lastName']);

    if (!$leaderId) {
        wdb_leaders_last_error('Leaders table `' . $leadersTable . '` has no id column.');
        return $out;
    }

    $select = ["l.`$leaderId` AS leader_id"];
    $joins = '';
    $where = ['1=1'];
    $leaderRegExpr = $warrantCol ? "l.`$warrantCol`" : "''";
    $warrantExpr = $leaderRegExpr;

    $peopleTable = null;
    foreach (['people', 'persons', 'person'] as $pt) {
        if (wdb_column_map($conn_wdb, $pt)) {
            $peopleTable = $pt;
            break;
        }
    }

    $nameExpr = null;
    $peoplePhone = $peopleEmail = $peopleAddress = null;
    if ($personId && $peopleTable) {
        $people = wdb_column_map($conn_wdb, $peopleTable);
        $pId = wdb_pick_column($people, ['id', 'person_id']);
        $pFull = wdb_pick_column($people, ['full_name', 'name', 'display_name']);
        $pFirst = wdb_pick_column($people, ['first_name', 'firstname', 'given_name']);
        $pLast = wdb_pick_column($people, ['last_name', 'lastname', 'surname', 'family_name']);
        $peoplePhone = wdb_pick_column($people, ['phone', 'telephone', 'mobile', 'contact']);
        $peopleEmail = wdb_pick_column($people, ['email', 'email_address']);
        $peopleAddress = wdb_pick_column($people, ['address']);
        if ($pId) {
            $joins .= " LEFT JOIN `$peopleTable` p ON p.`$pId` = l.`$personId`";
            if ($pFull) {
                $nameExpr = "p.`$pFull`";
            } elseif ($pFirst || $pLast) {
                $nameExpr = "TRIM(CONCAT_WS(' ', " . ($pFirst ? "p.`$pFirst`" : "''") . ", " . ($pLast ? "p.`$pLast`" : "''") . "))";
            }
        }
    }
    if ($nameExpr === null && $nameOnLeader) {
        $nameExpr = "l.`$nameOnLeader`";
    } elseif ($nameExpr === null && ($firstOnLeader || $lastOnLeader)) {
        $nameExpr = "TRIM(CONCAT_WS(' ', " . ($firstOnLeader ? "l.`$firstOnLeader`" : "''") . ", " . ($lastOnLeader ? "l.`$lastOnLeader`" : "''") . "))";
    }
    if ($nameExpr === null) {
        $nameExpr = "CONCAT('Leader #', l.`$leaderId`)";
    }
    $select[] = "$nameExpr AS full_name";
    $select[] = ($peopleAddress ? "COALESCE(p.`$peopleAddress`, '')" : "''") . ' AS address';
    $select[] = ($peoplePhone ? "COALESCE(p.`$peoplePhone`, '')" : "''") . ' AS contact_number';
    $select[] = ($peopleEmail ? "COALESCE(p.`$peopleEmail`, '')" : "''") . ' AS email_address';
    $leaderPhoto = wdb_pick_column($leaders, ['photo_path', 'photo', 'profile_photo', 'profile_picture', 'image_path', 'avatar']);
    $peoplePhotoCol = null;
    if ($personId && $peopleTable && isset($people) && is_array($people)) {
        $peoplePhotoCol = wdb_pick_column($people, ['photo_path', 'photo', 'profile_photo', 'profile_picture', 'image_path', 'avatar']);
    }
    $photoBits = [];
    if ($leaderPhoto) {
        $photoBits[] = "NULLIF(l.`$leaderPhoto`, '')";
    }
    if ($peoplePhotoCol) {
        $photoBits[] = "NULLIF(p.`$peoplePhotoCol`, '')";
    }
    $select[] = ($photoBits ? 'COALESCE(' . implode(', ', $photoBits) . ", '')" : "''") . ' AS photo_path';

    // Position: appointment_posts via warrants (Leaders_schema), else legacy columns.
    $warrants = wdb_column_map($conn_wdb, 'warrants');
    $appointmentPosts = wdb_column_map($conn_wdb, 'appointment_posts');
    if ($warrants && $appointmentPosts
        && isset($warrants['leader_id'], $warrants['appointment_post_id'], $appointmentPosts['id'], $appointmentPosts['name'])) {
        $joins .= ' LEFT JOIN `warrants` w ON w.leader_id = l.`' . $leaderId . '` AND w.status = \'active\'';
        $joins .= ' LEFT JOIN `appointment_posts` ap ON ap.id = w.appointment_post_id';
        $select[] = "COALESCE(ap.name, '') AS position_name";
        if (isset($warrants['warrant_number'])) {
            $warrantExpr = "COALESCE(NULLIF(w.warrant_number, ''), $leaderRegExpr, '')";
        }
    } else {
        $posTable = null;
        if ($positionId) {
            foreach (['positions', 'scout_positions', 'scm_position', 'leader_positions'] as $pt) {
                if (wdb_column_map($conn_wdb, $pt)) {
                    $posTable = $pt;
                    break;
                }
            }
        }
        if ($positionId && $posTable) {
            $posMap = wdb_column_map($conn_wdb, $posTable);
            $posPk = wdb_pick_column($posMap, ['id', 'position_id', 'scmp_Id']);
            $posName = wdb_pick_column($posMap, ['name', 'position_name', 'title', 'scmp_Name']);
            if ($posPk && $posName) {
                $joins .= " LEFT JOIN `$posTable` pos ON pos.`$posPk` = l.`$positionId`";
                $select[] = "COALESCE(pos.`$posName`, '') AS position_name";
            } elseif ($positionNameCol) {
                $select[] = "COALESCE(l.`$positionNameCol`, '') AS position_name";
            } else {
                $select[] = "'' AS position_name";
            }
        } elseif ($positionNameCol) {
            $select[] = "COALESCE(l.`$positionNameCol`, '') AS position_name";
        } else {
            $select[] = "'' AS position_name";
        }
    }

    $select[] = "$warrantExpr AS warrant_no";

    $groups = $groupId ? wdb_column_map($conn_wdb, 'scout_groups') : [];
    if ($groupId && $groups) {
        $gId = wdb_pick_column($groups, ['id']);
        $gName = wdb_pick_column($groups, ['name']);
        $gSchool = wdb_pick_column($groups, ['school_or_institute', 'school', 'institute']);
        if ($gId && $gName) {
            $joins .= " LEFT JOIN `scout_groups` g ON g.`$gId` = l.`$groupId`";
            $select[] = "COALESCE(g.`$gName`, '') AS group_name";
            $select[] = ($gSchool ? "COALESCE(g.`$gSchool`, '')" : "''") . ' AS school_name';
        } elseif ($groupNameCol) {
            $select[] = "COALESCE(l.`$groupNameCol`, '') AS group_name";
            $select[] = "'' AS school_name";
        } else {
            $select[] = "'' AS group_name";
            $select[] = "'' AS school_name";
        }
    } elseif ($groupNameCol) {
        $select[] = "COALESCE(l.`$groupNameCol`, '') AS group_name";
        $select[] = "'' AS school_name";
    } else {
        $select[] = "'' AS group_name";
        $select[] = "'' AS school_name";
    }

    if ($activeCol && preg_match('/^(is_active|active)$/i', $activeCol)) {
        $where[] = "(l.`$activeCol` IN (1, '1', 'active', 'Active', 'Y', 'yes') OR l.`$activeCol` IS NULL)";
    }

    $sql = 'SELECT ' . implode(', ', $select) . " FROM `$leadersTable` l" . $joins . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY full_name';
    $res = @$conn_wdb->query($sql);
    if (!$res) {
        wdb_leaders_last_error('Leaders query failed on `' . $leadersTable . '`: ' . $conn_wdb->error);
        return $out;
    }

    $seen = [];
    while ($row = $res->fetch_assoc()) {
        $id = (int) ($row['leader_id'] ?? 0);
        $position = trim((string) ($row['position_name'] ?? ''));
        if ($id <= 0 || isset($seen[$id])) {
            continue;
        }
        if ($position === '' || !examiner_position_allowed($position)) {
            continue;
        }
        $seen[$id] = true;
        $out[] = [
            'leader_id' => $id,
            'warrant_no' => trim((string) ($row['warrant_no'] ?? '')),
            'full_name' => trim((string) ($row['full_name'] ?? '')),
            'position_name' => $position,
            'group_name' => trim((string) ($row['group_name'] ?? '')),
            'school_name' => trim((string) ($row['school_name'] ?? '')),
            'address' => trim((string) ($row['address'] ?? '')),
            'contact_number' => trim((string) ($row['contact_number'] ?? '')),
            'email_address' => trim((string) ($row['email_address'] ?? '')),
            'photo_path' => trim((string) ($row['photo_path'] ?? '')),
        ];
    }
    $res->free();

    if (!$out) {
        wdb_leaders_last_error('Leaders table `' . $leadersTable . '` was readable but no eligible Scout Leader / District Officer rows matched.');
    }

    return $out;
}

/** @return list<array<string,mixed>> */
function fetch_registered_examiners(mysqli $conn, bool $activeOnly = true, string $type = ''): array
{
    ensure_examiner_schema($conn);
    $rows = [];
    $where = [];
    if ($activeOnly) {
        $where[] = 'is_active = 1';
    }
    if ($type === 'external') {
        $where[] = "examiner_type = 'external'";
    } elseif ($type === 'internal') {
        $where[] = "examiner_type <> 'external'";
    }
    $sql = 'SELECT * FROM badge_examiner' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
    $sql .= ' ORDER BY full_name';
    $res = @$conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        $res->free();
    }
    return $rows;
}

function examiner_option_label(array $ex): string
{
    $name = upper_text($ex['full_name'] ?? '');
    $pos = trim((string) ($ex['position_name'] ?? ''));
    $group = trim((string) ($ex['group_name'] ?? ''));
    $warrant = trim((string) ($ex['warrant_no'] ?? ''));
    $parts = array_filter([$name, $pos, $group !== '' ? $group : null, $warrant !== '' ? 'Warrant ' . $warrant : null]);
    return implode(' · ', $parts);
}

function get_registered_examiner(mysqli $conn, int $id): ?array
{
    ensure_examiner_schema($conn);
    if ($id <= 0) {
        return null;
    }
    $stmt = $conn->prepare('SELECT * FROM badge_examiner WHERE id = ? AND is_active = 1 LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function examiner_allowed_positions(): array
{
    return [
        'Scout Leader',
        'Group Scout Leader',
        'District Officer',
        'Assistant District Commissioner',
        'District Commissioner',
    ];
}

const EXAMINER_EXTERNAL_POSITION = 'External Examiner';

function examiner_is_external(array $examiner): bool
{
    return strtolower(trim((string) ($examiner['examiner_type'] ?? ''))) === 'external';
}

/** NIC in capitals without spaces; '' when it is not a valid Sri Lankan NIC (9 digits + V/X, or 12 digits). */
function examiner_normalize_nic(string $nic): string
{
    $nic = strtoupper(preg_replace('/\s+/', '', trim($nic)) ?? '');
    return preg_match('/^(?:\d{9}[VX]|\d{12})$/', $nic) ? $nic : '';
}

function examiner_contact_valid(string $contact): bool
{
    return (bool) preg_match('/^[0-9+()\-\s]{7,30}$/', trim($contact));
}

/** Id of another examiner already holding this NIC (0 when free). */
function examiner_nic_owner(mysqli $conn, string $nic, int $exceptId = 0): int
{
    $stmt = $conn->prepare('SELECT id FROM badge_examiner WHERE nic = ? AND id <> ? LIMIT 1');
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('si', $nic, $exceptId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int) ($row['id'] ?? 0);
}

/**
 * Look up a Warrant DB leader by NIC for auto-filling when converting an external examiner to internal.
 *
 * @return array<string,string|int>|null
 */
function lookup_wdb_examiner_by_nic(mysqli $conn_wdb, string $nicInput): ?array
{
    $nic = examiner_normalize_nic($nicInput);
    if ($nic === '') {
        return null;
    }
    $sql = "SELECT
                l.id AS leader_id,
                COALESCE(p.full_name, '') AS full_name,
                COALESCE(p.phone, '') AS contact_number,
                COALESCE(p.email, '') AS email_address,
                COALESCE(p.address, '') AS address,
                COALESCE(l.registration_number, '') AS leader_reg_no,
                COALESCE(l.photo_path, '') AS leader_photo,
                COALESCE(g.name, '') AS group_name,
                COALESCE(g.school_or_institute, '') AS school_name,
                COALESCE((
                    SELECT w.warrant_number
                    FROM warrants w
                    WHERE w.leader_id = l.id
                    ORDER BY (w.status = 'active') DESC, w.valid_until DESC, w.id DESC
                    LIMIT 1
                ), '') AS warrant_no,
                COALESCE((
                    SELECT ap.name
                    FROM warrants w
                    JOIN appointment_posts ap ON ap.id = w.appointment_post_id
                    WHERE w.leader_id = l.id
                    ORDER BY (w.status = 'active') DESC, w.valid_until DESC, w.id DESC
                    LIMIT 1
                ), '') AS warrant_position,
                COALESCE((
                    SELECT wg.name
                    FROM warrants w
                    JOIN scout_groups wg ON wg.id = w.scout_group_id
                    WHERE w.leader_id = l.id
                    ORDER BY (w.status = 'active') DESC, w.valid_until DESC, w.id DESC
                    LIMIT 1
                ), '') AS warrant_group_name,
                COALESCE((
                    SELECT wg.school_or_institute
                    FROM warrants w
                    JOIN scout_groups wg ON wg.id = w.scout_group_id
                    WHERE w.leader_id = l.id
                    ORDER BY (w.status = 'active') DESC, w.valid_until DESC, w.id DESC
                    LIMIT 1
                ), '') AS warrant_school_name,
                COALESCE((
                    SELECT dp.name
                    FROM leader_district_appointments lda
                    JOIN district_posts dp ON dp.id = lda.district_post_id
                    WHERE lda.leader_id = l.id AND lda.retired_on IS NULL
                    ORDER BY lda.id DESC
                    LIMIT 1
                ), '') AS district_position
            FROM people p
            JOIN leaders l ON l.person_id = p.id
            LEFT JOIN scout_groups g ON g.id = l.scout_group_id
            WHERE UPPER(REPLACE(TRIM(p.nic), ' ', '')) = ?
            ORDER BY l.is_active DESC, l.id DESC
            LIMIT 1";
    $stmt = @$conn_wdb->prepare($sql);
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $nic);
    if (!$stmt->execute()) {
        $stmt->close();
        return null;
    }
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }
    $pos = trim((string) ($row['district_position'] ?? ''));
    if ($pos === '') {
        $pos = trim((string) ($row['warrant_position'] ?? ''));
    }
    $warrant = trim((string) ($row['warrant_no'] ?? ''));
    if ($warrant === '') {
        $warrant = trim((string) ($row['leader_reg_no'] ?? ''));
    }
    $group = trim((string) ($row['warrant_group_name'] ?? ''));
    if ($group === '') {
        $group = trim((string) ($row['group_name'] ?? ''));
    }
    $school = trim((string) ($row['warrant_school_name'] ?? ''));
    if ($school === '') {
        $school = trim((string) ($row['school_name'] ?? ''));
    }
    $leaderId = (int) ($row['leader_id'] ?? 0);
    $photoPath = trim((string) ($row['leader_photo'] ?? ''));
    if ($photoPath === '' && $leaderId > 0 && function_exists('fetch_wdb_leader_photo_path')) {
        $photoPath = fetch_wdb_leader_photo_path($conn_wdb, $leaderId);
    }
    $photoUrl = ($photoPath !== '' && function_exists('wdb_leader_photo_url'))
        ? wdb_leader_photo_url($photoPath)
        : '';
    return [
        'leader_id' => $leaderId,
        'full_name' => trim((string) ($row['full_name'] ?? '')),
        'position_name' => $pos,
        'warrant_no' => $warrant,
        'group_name' => $group,
        'school_name' => $school,
        'contact_number' => trim((string) ($row['contact_number'] ?? '')),
        'email_address' => trim((string) ($row['email_address'] ?? '')),
        'address' => trim((string) ($row['address'] ?? '')),
        'photo_path' => $photoPath,
        'photo_url' => $photoUrl,
    ];
}

/**
 * Resync an internal badge examiner from kalutar1_wdb (by wdb_leader_id or NIC) and return the refreshed row.
 *
 * @param array<string,mixed> $examiner
 * @return array<string,mixed>
 */
function sync_internal_examiner_from_wdb(mysqli $conn, mysqli $conn_wdb, array $examiner): array
{
    $id = (int) ($examiner['id'] ?? 0);
    if ($id <= 0 || examiner_is_external($examiner)) {
        return $examiner;
    }
    $leaderId = (int) ($examiner['wdb_leader_id'] ?? 0);
    $nic = examiner_normalize_nic((string) ($examiner['nic'] ?? ''));

    // If we have wdb_leader_id but no NIC yet, fetch NIC from WDB people via leaders.
    if ($nic === '' && $leaderId > 0) {
        $st = @$conn_wdb->prepare('SELECT COALESCE(p.nic, \'\') AS nic FROM leaders l JOIN people p ON p.id = l.person_id WHERE l.id = ? LIMIT 1');
        if ($st) {
            $st->bind_param('i', $leaderId);
            if ($st->execute()) {
                $r = $st->get_result()->fetch_assoc();
                if ($r) {
                    $nic = examiner_normalize_nic((string) ($r['nic'] ?? ''));
                }
            }
            $st->close();
        }
    }
    if ($nic === '') {
        return $examiner;
    }

    $wdb = lookup_wdb_examiner_by_nic($conn_wdb, $nic);
    if (!$wdb) {
        return $examiner;
    }

    $sets = ['nic=?'];
    $types = 's';
    $vals = [$nic];
    $updated = $examiner;
    $updated['nic'] = $nic;

    $map = [
        'full_name' => ['val' => strtoupper(trim((string) ($wdb['full_name'] ?? ''))), 'max' => 200],
        'position_name' => ['val' => trim((string) ($wdb['position_name'] ?? '')), 'max' => 120],
        'warrant_no' => ['val' => trim((string) ($wdb['warrant_no'] ?? '')), 'max' => 80],
        'group_name' => ['val' => trim((string) ($wdb['group_name'] ?? '')), 'max' => 200],
        'school_name' => ['val' => trim((string) ($wdb['school_name'] ?? '')), 'max' => 200],
        'address' => ['val' => strtoupper(trim((string) ($wdb['address'] ?? ''))), 'max' => 255],
        'contact_number' => ['val' => trim((string) ($wdb['contact_number'] ?? '')), 'max' => 30],
        'email_address' => ['val' => trim((string) ($wdb['email_address'] ?? '')), 'max' => 150],
        'photo_path' => ['val' => trim((string) ($wdb['photo_path'] ?? '')), 'max' => 200],
    ];
    foreach ($map as $col => $cfg) {
        if ($cfg['val'] !== '') {
            $v = substr($cfg['val'], 0, $cfg['max']);
            $sets[] = "`{$col}`=?";
            $types .= 's';
            $vals[] = $v;
            $updated[$col] = $v;
        }
    }

    $wdbLeaderId = (int) ($wdb['leader_id'] ?? 0);
    if ($wdbLeaderId > 0 && $leaderId <= 0) {
        $dup = $conn->prepare('SELECT id FROM badge_examiner WHERE wdb_leader_id = ? AND id <> ? LIMIT 1');
        $taken = false;
        if ($dup) {
            $dup->bind_param('ii', $wdbLeaderId, $id);
            $dup->execute();
            $taken = (bool) $dup->get_result()->fetch_assoc();
            $dup->close();
        }
        if (!$taken) {
            $sets[] = 'wdb_leader_id=?';
            $types .= 'i';
            $vals[] = $wdbLeaderId;
            $updated['wdb_leader_id'] = $wdbLeaderId;
        }
    }

    $types .= 'i';
    $vals[] = $id;
    $upd = $conn->prepare('UPDATE badge_examiner SET ' . implode(', ', $sets) . ' WHERE id=?');
    if ($upd) {
        $upd->bind_param($types, ...$vals);
        $upd->execute();
        $upd->close();
    }
    return $updated;
}

/**
 * Register an external badge examiner (an outside professional person, not a Scout Leader).
 * External examiners have no warrant leader id, are kept only in kalutar1_info, and are linked
 * to proficiency badges only.
 *
 * @param array{full_name:string,nic:string,address:string,contact_number:string,email_address?:string,photo_path?:string} $data
 * @return array{ok:bool,id?:int,error:?string}
 */
function register_external_badge_examiner(mysqli $conn, array $data, string $by): array
{
    ensure_examiner_schema($conn);
    $name = substr(upper_text((string) ($data['full_name'] ?? '')), 0, 200);
    $nic = examiner_normalize_nic((string) ($data['nic'] ?? ''));
    $address = substr(upper_text((string) ($data['address'] ?? '')), 0, 255);
    $phone = substr(trim((string) ($data['contact_number'] ?? '')), 0, 30);
    $email = substr(trim((string) ($data['email_address'] ?? '')), 0, 150);
    $photo = substr(trim((string) ($data['photo_path'] ?? '')), 0, 200);

    if ($name === '') {
        return ['ok' => false, 'error' => 'Examiner name is required.'];
    }
    if ($nic === '') {
        return ['ok' => false, 'error' => 'Enter a valid NIC (9 digits and V or X, or 12 digits).'];
    }
    if ($address === '') {
        return ['ok' => false, 'error' => 'Address is required.'];
    }
    if (!examiner_contact_valid($phone)) {
        return ['ok' => false, 'error' => 'Enter a valid contact number.'];
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Email address is invalid.'];
    }
    if (examiner_nic_owner($conn, $nic) > 0) {
        return ['ok' => false, 'error' => 'An examiner with this NIC is already registered.'];
    }

    $pos = EXAMINER_EXTERNAL_POSITION;
    $stmt = $conn->prepare("INSERT INTO badge_examiner
        (wdb_leader_id, warrant_no, full_name, position_name, address, contact_number, email_address, photo_path, examiner_type, nic, is_active, registered_by)
        VALUES (NULL, NULL, ?, ?, ?, ?, ?, ?, 'external', ?, 1, ?)");
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not prepare examiner registration.'];
    }
    $stmt->bind_param('ssssssss', $name, $pos, $address, $phone, $email, $photo, $nic, $by);
    $ok = $stmt->execute();
    $id = (int) $conn->insert_id;
    $stmt->close();
    return $ok
        ? ['ok' => true, 'id' => $id, 'error' => null]
        : ['ok' => false, 'error' => 'Could not register examiner.'];
}

function register_badge_examiner(mysqli $conn, array $candidate, string $by): array
{
    ensure_examiner_schema($conn);
    $leaderId = (int) ($candidate['leader_id'] ?? 0);
    if ($leaderId <= 0 || trim((string) ($candidate['full_name'] ?? '')) === '') {
        return ['ok' => false, 'error' => 'Invalid leader candidate.'];
    }
    if (!examiner_position_allowed((string) ($candidate['position_name'] ?? ''))) {
        return ['ok' => false, 'error' => 'Only Scout Leaders or District Officers can be badge examiners.'];
    }

    $warrant = substr(trim((string) ($candidate['warrant_no'] ?? '')), 0, 80);
    $name = substr(upper_text((string) $candidate['full_name']), 0, 200);
    $pos = substr(trim((string) ($candidate['position_name'] ?? '')), 0, 120);
    $group = substr(trim((string) ($candidate['group_name'] ?? '')), 0, 200);
    $school = substr(trim((string) ($candidate['school_name'] ?? '')), 0, 200);
    $address = substr(upper_text(integrity_address_default((string) ($candidate['address'] ?? ''))), 0, 255);
    $phone = substr(integrity_phone_default((string) ($candidate['contact_number'] ?? '')), 0, 30);
    $email = substr(trim((string) ($candidate['email_address'] ?? '')), 0, 150);
    $photo = trim((string) ($candidate['photo_path'] ?? ''));
    $storagePhoto = warrant_photo_storage_path($photo, 'leader');
    if ($storagePhoto === '') {
        $storagePhoto = warrant_photo_storage_path($photo, 'profile');
    }
    if ($storagePhoto !== '') {
        $photo = $storagePhoto;
    } elseif ($photo !== '' && !str_starts_with($photo, 'wdb:') && !str_starts_with($photo, 'uploads/examiners/') && !preg_match('#^https?://#i', $photo)) {
        $photo = 'wdb:' . ltrim(str_replace('\\', '/', $photo), '/');
    }
    $photo = substr($photo, 0, 200);
    $nicNorm = examiner_normalize_nic((string) ($candidate['nic'] ?? ''));
    $nicVal = $nicNorm !== '' ? $nicNorm : null;

    $stmt = $conn->prepare('INSERT INTO badge_examiner
        (wdb_leader_id, warrant_no, full_name, nic, position_name, group_name, school_name, address, contact_number, email_address, photo_path, is_active, registered_by)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,1,?)
        ON DUPLICATE KEY UPDATE
          warrant_no = VALUES(warrant_no),
          full_name = VALUES(full_name),
          nic = COALESCE(VALUES(nic), nic),
          position_name = VALUES(position_name),
          group_name = VALUES(group_name),
          school_name = VALUES(school_name),
          address = COALESCE(VALUES(address), address),
          contact_number = COALESCE(VALUES(contact_number), contact_number),
          email_address = COALESCE(VALUES(email_address), email_address),
          photo_path = COALESCE(VALUES(photo_path), photo_path),
          is_active = 1,
          registered_by = VALUES(registered_by)');
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not prepare examiner registration.'];
    }
    $stmt->bind_param('isssssssssss', $leaderId, $warrant, $name, $nicVal, $pos, $group, $school, $address, $phone, $email, $photo, $by);
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
        return ['ok' => false, 'error' => 'Could not register examiner.'];
    }
    $id = (int) $conn->insert_id;
    if ($id <= 0) {
        $find = $conn->prepare('SELECT id FROM badge_examiner WHERE wdb_leader_id = ? LIMIT 1');
        if ($find) {
            $find->bind_param('i', $leaderId);
            $find->execute();
            $row = $find->get_result()->fetch_assoc();
            $find->close();
            $id = (int) ($row['id'] ?? 0);
        }
    }
    return ['ok' => true, 'id' => $id, 'error' => null];
}

/**
 * Manual examiner registration (when Warrant DB leaders list is unavailable).
 * @param array{full_name:string,position_name:string,warrant_no?:string,group_name?:string,school_name?:string,address?:string,contact_number?:string,email_address?:string} $data
 */
function register_manual_badge_examiner(mysqli $conn, array $data, string $by): array
{
    ensure_examiner_schema($conn);
    $name = substr(upper_text((string) ($data['full_name'] ?? '')), 0, 200);
    $pos = substr(trim((string) ($data['position_name'] ?? '')), 0, 120);
    $warrant = substr(trim((string) ($data['warrant_no'] ?? '')), 0, 80);
    $group = substr(trim((string) ($data['group_name'] ?? '')), 0, 200);
    $school = substr(trim((string) ($data['school_name'] ?? '')), 0, 200);
    $address = substr(upper_text(integrity_address_default((string) ($data['address'] ?? ''))), 0, 255);
    $phone = substr(integrity_phone_default((string) ($data['contact_number'] ?? '')), 0, 30);
    $email = substr(trim((string) ($data['email_address'] ?? '')), 0, 150);
    $photo = substr(trim((string) ($data['photo_path'] ?? '')), 0, 200);

    if ($name === '') {
        return ['ok' => false, 'error' => 'Examiner name is required.'];
    }
    if (!examiner_position_allowed($pos)) {
        return ['ok' => false, 'error' => 'Position must be Scout Leader or District Officer (or equivalent).'];
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Email address is invalid.'];
    }

    if ($warrant !== '') {
        $dup = $conn->prepare('SELECT id FROM badge_examiner WHERE warrant_no = ? LIMIT 1');
        if ($dup) {
            $dup->bind_param('s', $warrant);
            $dup->execute();
            if ($dup->get_result()->fetch_assoc()) {
                $dup->close();
                return ['ok' => false, 'error' => 'An examiner with this warrant number is already registered.'];
            }
            $dup->close();
        }
    }

    $stmt = $conn->prepare('INSERT INTO badge_examiner
        (wdb_leader_id, warrant_no, full_name, position_name, group_name, school_name, address, contact_number, email_address, photo_path, is_active, registered_by)
        VALUES (NULL,?,?,?,?,?,?,?,?,?,1,?)');
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not prepare examiner registration.'];
    }
    $stmt->bind_param('ssssssssss', $warrant, $name, $pos, $group, $school, $address, $phone, $email, $photo, $by);
    $ok = $stmt->execute();
    $err = $stmt->error;
    $id = (int) $conn->insert_id;
    $stmt->close();
    return $ok
        ? ['ok' => true, 'id' => $id, 'error' => null]
        : ['ok' => false, 'error' => ($err !== '' ? $err : 'Could not register examiner.')];
}

function set_badge_examiner_active(mysqli $conn, int $id, bool $active): bool
{
    ensure_examiner_schema($conn);
    $flag = $active ? 1 : 0;
    $stmt = $conn->prepare('UPDATE badge_examiner SET is_active = ? WHERE id = ?');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ii', $flag, $id);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

function update_badge_examiner_profile(mysqli $conn, int $id, array $data): array
{
    ensure_examiner_schema($conn);
    if ($id <= 0) {
        return ['ok' => false, 'error' => 'Invalid examiner.'];
    }
    $typeStmt = $conn->prepare('SELECT examiner_type, full_name, position_name FROM badge_examiner WHERE id = ? LIMIT 1');
    $curRow = null;
    if ($typeStmt) {
        $typeStmt->bind_param('i', $id);
        $typeStmt->execute();
        $curRow = $typeStmt->get_result()->fetch_assoc() ?: null;
        $typeStmt->close();
    }
    if (!$curRow) {
        return ['ok' => false, 'error' => 'Examiner not found.'];
    }

    $requestedType = strtolower(trim((string) ($data['examiner_type'] ?? '')));
    if ($requestedType !== 'internal' && $requestedType !== 'external') {
        $requestedType = examiner_is_external($curRow) ? 'external' : 'internal';
    }
    $isExternal = $requestedType === 'external';

    $name = substr(upper_text((string) ($data['full_name'] ?? ($curRow['full_name'] ?? ''))), 0, 200);
    if ($name === '') {
        return ['ok' => false, 'error' => 'Examiner name is required.'];
    }

    $nicRaw = trim((string) ($data['nic'] ?? ''));
    $nic = null;
    if ($nicRaw !== '') {
        $nicNorm = examiner_normalize_nic($nicRaw);
        if ($nicNorm === '') {
            return ['ok' => false, 'error' => 'Enter a valid NIC (9 digits and V or X, or 12 digits).'];
        }
        if (examiner_nic_owner($conn, $nicNorm, $id) > 0) {
            return ['ok' => false, 'error' => 'Another examiner already has this NIC.'];
        }
        $nic = $nicNorm;
    }

    $address = substr(upper_text(integrity_address_default((string) ($data['address'] ?? ''))), 0, 255);
    $phone = substr(integrity_phone_default((string) ($data['contact_number'] ?? '')), 0, 30);
    $email = substr(trim((string) ($data['email_address'] ?? '')), 0, 150);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Email address is invalid.'];
    }
    $photo = array_key_exists('photo_path', $data) ? substr(trim((string) $data['photo_path']), 0, 200) : null;

    if ($isExternal) {
        $position = 'External Examiner';
        $warrantNo = null;
        $groupName = null;
        $schoolName = null;
    } else {
        $position = substr(trim((string) ($data['position_name'] ?? '')), 0, 120);
        if ($position === '' || strcasecmp($position, 'External Examiner') === 0) {
            $position = 'Scout Leader';
        }
        $warrantNo = substr(trim((string) ($data['warrant_no'] ?? '')), 0, 80);
        $warrantNo = $warrantNo !== '' ? $warrantNo : null;
        $groupName = substr(trim((string) ($data['group_name'] ?? '')), 0, 200);
        $groupName = $groupName !== '' ? $groupName : null;
        $schoolName = substr(trim((string) ($data['school_name'] ?? '')), 0, 200);
        $schoolName = $schoolName !== '' ? $schoolName : null;
    }

    $sets = [
        'examiner_type=?',
        'full_name=?',
        'nic=?',
        'position_name=?',
        'warrant_no=?',
        'group_name=?',
        'school_name=?',
        'address=?',
        'contact_number=?',
        'email_address=?',
    ];
    $types = 'ssssssssss';
    $values = [
        $requestedType,
        $name,
        $nic,
        $position,
        $warrantNo,
        $groupName,
        $schoolName,
        $address,
        $phone,
        $email,
    ];
    if ($photo !== null && $photo !== '') {
        $sets[] = 'photo_path=?';
        $types .= 's';
        $values[] = $photo;
    }
    $syncedLeaderId = isset($data['wdb_leader_id']) ? (int) $data['wdb_leader_id'] : 0;
    if (!$isExternal && $syncedLeaderId > 0) {
        $dupStmt = $conn->prepare('SELECT id FROM badge_examiner WHERE wdb_leader_id = ? AND id <> ? LIMIT 1');
        $taken = false;
        if ($dupStmt) {
            $dupStmt->bind_param('ii', $syncedLeaderId, $id);
            $dupStmt->execute();
            $taken = (bool) $dupStmt->get_result()->fetch_assoc();
            $dupStmt->close();
        }
        if (!$taken) {
            $sets[] = 'wdb_leader_id=?';
            $types .= 'i';
            $values[] = $syncedLeaderId;
        }
    }

    $types .= 'i';
    $values[] = $id;
    $stmt = $conn->prepare('UPDATE badge_examiner SET ' . implode(', ', $sets) . ' WHERE id=?');
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not update examiner.'];
    }
    $stmt->bind_param($types, ...$values);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => 'Update failed.'];
}

/**
 * Warrant site folders on this server: public_html/adm.kalutarascouts.lk next to this portal.
 * @return list<string>
 */
function wdb_site_roots(): array
{
    $roots = [];
    $env = getenv('WDB_UPLOAD_ROOT');
    if (is_string($env) && trim($env) !== '' && is_dir($env)) {
        $roots[] = rtrim($env, '/\\');
    }
    $parent = dirname(__DIR__, 2);
    foreach (['adm.kalutarascouts.lk', 'adm.kalutarascouts.lk' . DIRECTORY_SEPARATOR . 'public'] as $name) {
        $dir = $parent . DIRECTORY_SEPARATOR . $name;
        if (is_dir($dir)) {
            $roots[] = $dir;
        }
    }
    return array_values(array_unique($roots));
}

/**
 * Safe image path under the warrant site, such as storage/leader-photos, storage/profiles, or storage/groups.
 * A full https://adm.kalutarascouts.lk/storage/... URL is reduced to that relative path.
 */
function wdb_media_relative(string $path): string
{
    $path = str_replace('\\', '/', trim($path));
    if ($path === '' || str_contains($path, '..') || str_contains($path, "\0")) {
        return '';
    }
    if (preg_match('#^https?://#i', $path)) {
        $parts = parse_url($path);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host !== 'adm.kalutarascouts.lk' && $host !== 'www.adm.kalutarascouts.lk') {
            return '';
        }
        $path = (string) ($parts['path'] ?? '');
    }
    if (str_starts_with($path, 'wdb:')) {
        $path = substr($path, 4);
    }
    $path = ltrim($path, '/');
    if (!preg_match('#^(storage|uploads)/[A-Za-z0-9][A-Za-z0-9_-]{0,40}/[A-Za-z0-9][A-Za-z0-9._-]{0,180}\.(?:jpe?g|png|gif|webp)$#i', $path)) {
        return '';
    }
    return $path;
}

/** Absolute file on the warrant site, or '' when this server does not have that file. */
function wdb_storage_file(string $relative): string
{
    $relative = wdb_media_relative($relative);
    if ($relative === '') {
        return '';
    }
    $suffix = str_replace('/', DIRECTORY_SEPARATOR, $relative);
    foreach (wdb_site_roots() as $root) {
        $candidate = $root . DIRECTORY_SEPARATOR . $suffix;
        if (!is_file($candidate)) {
            continue;
        }
        $fileReal = realpath($candidate);
        $rootReal = realpath($root);
        if ($fileReal === false || $rootReal === false) {
            continue;
        }
        $fileN = str_replace('\\', '/', $fileReal);
        $rootN = rtrim(str_replace('\\', '/', $rootReal), '/');
        $inside = DIRECTORY_SEPARATOR === '\\'
            ? stripos($fileN, $rootN . '/') === 0
            : str_starts_with($fileN, $rootN . '/');
        if ($inside) {
            return $fileReal;
        }
    }
    return '';
}

/** Same-origin URL that reads the warrant file from disk. Empty when the path is not a portrait path. */
function wdb_local_media_url(string $path): string
{
    $relative = wdb_media_relative($path);
    if ($relative === '') {
        return '';
    }
    $page = function_exists('portal_url') ? portal_url('pages/WdbPhoto.php') : '/pages/WdbPhoto.php';
    return $page . '?f=' . rawurlencode($relative);
}

/**
 * Group logo and scarf files live in the warrant site folder storage/groups.
 * A bare file name, groups/file.png, or a public adm URL all become storage/groups/file.png.
 */
function wdb_group_storage_path(string $path): string
{
    $path = str_replace('\\', '/', trim($path));
    if ($path === '' || str_contains($path, '..') || str_contains($path, "\0")) {
        return '';
    }
    $relative = wdb_media_relative($path);
    if ($relative !== '' && preg_match('#^storage/groups/[^/]+$#', $relative)) {
        return $relative;
    }
    $name = basename((string) (parse_url($path, PHP_URL_PATH) ?: $path));
    if (!preg_match('#^[A-Za-z0-9][A-Za-z0-9._-]{0,180}\.(?:jpe?g|png|gif|webp)$#i', $name)) {
        return '';
    }
    return 'storage/groups/' . $name;
}

function wdb_group_media_url(string $path): string
{
    $storage = wdb_group_storage_path($path);
    return $storage === '' ? '' : wdb_media_url($storage);
}

/**
 * Staff account profile pictures live in the warrant site folder storage/profiles.
 * A bare file name, profiles/file.png, or a public adm URL all become storage/profiles/file.png.
 */
function wdb_profile_storage_path(string $path): string
{
    $path = str_replace('\\', '/', trim($path));
    if ($path === '' || str_contains($path, '..') || str_contains($path, "\0")) {
        return '';
    }
    $relative = wdb_media_relative($path);
    if ($relative !== '' && preg_match('#^storage/profiles/[^/]+$#', $relative)) {
        return $relative;
    }
    if ($relative !== '' && str_starts_with($relative, 'storage/leader-photos/')) {
        return '';
    }
    $name = basename((string) (parse_url($path, PHP_URL_PATH) ?: $path));
    if (!preg_match('#^[A-Za-z0-9][A-Za-z0-9._-]{0,180}\.(?:jpe?g|png|gif|webp)$#i', $name)) {
        return '';
    }
    return 'storage/profiles/' . $name;
}

function wdb_profile_media_url(string $path): string
{
    $storage = wdb_profile_storage_path($path);
    return $storage === '' ? '' : wdb_media_url($storage);
}

function wdb_media_url(?string $path): string
{
    $path = str_replace('\\', '/', trim((string) $path));
    if ($path === '' || str_contains($path, '..')) {
        return '';
    }
    $local = wdb_local_media_url($path);
    if ($local !== '') {
        return $local;
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $base = rtrim((string) (defined('WDB_MEDIA_BASE_URL') ? WDB_MEDIA_BASE_URL : 'https://adm.kalutarascouts.lk'), '/');
    return $base . '/' . ltrim($path, '/');
}

/**
 * Leader portrait and people profile photo stored on the warrant leader.
 * @return array{leader:string,profile:string}
 */
function fetch_wdb_leader_photo_sources(mysqli $conn_wdb, int $leaderId): array
{
    $empty = ['leader' => '', 'profile' => ''];
    if ($leaderId <= 0) {
        return $empty;
    }
    $leaderCols = wdb_column_map($conn_wdb, 'leaders');
    $peopleCols = wdb_column_map($conn_wdb, 'people');
    $leaderPhoto = wdb_pick_column($leaderCols, ['photo_path', 'photo', 'profile_photo', 'profile_picture', 'image_path', 'avatar']);
    $peoplePhoto = wdb_pick_column($peopleCols, ['photo_path', 'photo', 'profile_photo', 'profile_picture', 'image_path', 'avatar']);
    $personCol = wdb_pick_column($leaderCols, ['person_id', 'people_id']);
    $peopleId = wdb_pick_column($peopleCols, ['id', 'person_id']);
    $select = [];
    if ($leaderPhoto) {
        $select[] = "COALESCE(l.`$leaderPhoto`, '') AS leader_photo";
    } else {
        $select[] = "'' AS leader_photo";
    }
    $join = '';
    if ($peoplePhoto && $personCol && $peopleId) {
        $select[] = "COALESCE(p.`$peoplePhoto`, '') AS profile_photo";
        $join = " LEFT JOIN `people` p ON p.`$peopleId` = l.`$personCol`";
    } else {
        $select[] = "'' AS profile_photo";
    }
    $sql = 'SELECT ' . implode(', ', $select) . ' FROM `leaders` l' . $join . ' WHERE l.id = ? LIMIT 1';
    $stmt = @$conn_wdb->prepare($sql);
    if (!$stmt) {
        return $empty;
    }
    $stmt->bind_param('i', $leaderId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return $empty;
    }
    return [
        'leader' => trim((string) ($row['leader_photo'] ?? '')),
        'profile' => trim((string) ($row['profile_photo'] ?? '')),
    ];
}

function fetch_wdb_leader_photo_path(mysqli $conn_wdb, int $leaderId): string
{
    $sources = fetch_wdb_leader_photo_sources($conn_wdb, $leaderId);
    return $sources['leader'] !== '' ? $sources['leader'] : $sources['profile'];
}

/**
 * Profile picture for a signed-in staff user, stored under storage/profiles.
 * Uses the user account photo, otherwise the linked person's profile photo.
 */
function fetch_staff_photo_path(mysqli $conn_wdb, int $userId): string
{
    if ($userId <= 0) {
        return '';
    }
    $users = wdb_column_map($conn_wdb, 'users');
    if ($users === []) {
        return '';
    }
    $idCol = wdb_pick_column($users, ['id']) ?? 'id';
    $photoCol = wdb_pick_column($users, ['photo_path', 'photo', 'profile_photo', 'profile_picture', 'image_path', 'avatar']);
    $emailCol = wdb_pick_column($users, ['email']);
    $personCol = wdb_pick_column($users, ['person_id', 'people_id']);
    $select = [
        $photoCol ? "COALESCE(`$photoCol`, '') AS photo_path" : "'' AS photo_path",
        $emailCol ? "COALESCE(`$emailCol`, '') AS email" : "'' AS email",
        $personCol ? "COALESCE(`$personCol`, 0) AS person_id" : '0 AS person_id',
    ];
    $stmt = @$conn_wdb->prepare('SELECT ' . implode(', ', $select) . " FROM `users` WHERE `$idCol` = ? LIMIT 1");
    if (!$stmt) {
        return '';
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return '';
    }
    $direct = trim((string) ($row['photo_path'] ?? ''));
    if ($direct !== '') {
        return $direct;
    }
    $personId = (int) ($row['person_id'] ?? 0);
    if ($personId <= 0) {
        $personId = wdb_person_id_by_email($conn_wdb, (string) ($row['email'] ?? ''));
    }
    if ($personId <= 0) {
        return '';
    }
    $sources = wdb_person_photo_sources($conn_wdb, $personId);
    return $sources['profile'];
}

function wdb_person_id_by_email(mysqli $conn_wdb, string $email): int
{
    $email = trim($email);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 0;
    }
    $people = wdb_column_map($conn_wdb, 'people');
    $idCol = wdb_pick_column($people, ['id', 'person_id']);
    $emailCol = wdb_pick_column($people, ['email', 'email_address']);
    if (!$idCol || !$emailCol) {
        return 0;
    }
    $stmt = @$conn_wdb->prepare("SELECT `$idCol` AS id FROM `people` WHERE `$emailCol` = ? LIMIT 2");
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $res = $stmt->get_result();
    $ids = [];
    while ($row = $res->fetch_assoc()) {
        $ids[] = (int) ($row['id'] ?? 0);
    }
    $stmt->close();
    return count($ids) === 1 ? $ids[0] : 0;
}

/**
 * @return array{leader:string,profile:string}
 */
function wdb_person_photo_sources(mysqli $conn_wdb, int $personId): array
{
    $empty = ['leader' => '', 'profile' => ''];
    if ($personId <= 0) {
        return $empty;
    }
    $leaders = wdb_column_map($conn_wdb, 'leaders');
    $leaderPhoto = wdb_pick_column($leaders, ['photo_path', 'photo', 'profile_photo', 'profile_picture', 'image_path', 'avatar']);
    $leaderPerson = wdb_pick_column($leaders, ['person_id', 'people_id']);
    if ($leaderPhoto && $leaderPerson) {
        $stmt = @$conn_wdb->prepare("SELECT COALESCE(`$leaderPhoto`, '') AS photo_path FROM `leaders` WHERE `$leaderPerson` = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $personId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $empty['leader'] = trim((string) ($row['photo_path'] ?? ''));
        }
    }
    $people = wdb_column_map($conn_wdb, 'people');
    $peoplePhoto = wdb_pick_column($people, ['photo_path', 'photo', 'profile_photo', 'profile_picture', 'image_path', 'avatar']);
    $peopleId = wdb_pick_column($people, ['id', 'person_id']);
    if ($peoplePhoto && $peopleId) {
        $stmt = @$conn_wdb->prepare("SELECT COALESCE(`$peoplePhoto`, '') AS photo_path FROM `people` WHERE `$peopleId` = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $personId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $empty['profile'] = trim((string) ($row['photo_path'] ?? ''));
        }
    }
    return $empty;
}

/**
 * Relative warrant path: storage/leader-photos/file or storage/profiles/file.
 * A bare file name uses $kind. Portal uploads/ paths are left for the local site.
 */
function warrant_photo_storage_path(string $path, string $kind = 'leader'): string
{
    $path = str_replace('\\', '/', trim($path));
    if ($path === '' || str_contains($path, '..')) {
        return '';
    }
    if (preg_match('#^https?://#i', $path)) {
        return '';
    }
    if (str_starts_with($path, 'wdb:')) {
        $path = ltrim(substr($path, 4), '/');
    }
    if (preg_match('#(?:^|/)(storage/(?:leader-photos|profiles)/[^/]+)$#', $path, $m)) {
        return $m[1];
    }
    if (preg_match('#(?:^|/)leader-photos/([^/]+)$#', $path, $m)) {
        return 'storage/leader-photos/' . $m[1];
    }
    if (preg_match('#(?:^|/)profiles/([^/]+)$#', $path, $m)) {
        return 'storage/profiles/' . $m[1];
    }
    if (preg_match('#^uploads/leaders/([^/]+)$#', $path, $m)) {
        return 'storage/leader-photos/' . $m[1];
    }
    if (str_starts_with($path, 'uploads/')) {
        return '';
    }
    if (!str_contains($path, '/')) {
        $folder = $kind === 'profile' ? 'storage/profiles' : 'storage/leader-photos';
        return $folder . '/' . $path;
    }
    return '';
}

/** Public URL for a warrant storage portrait, or a local uploads file when it exists here. */
function warrant_photo_public_url(string $path, string $kind = 'leader'): string
{
    $path = str_replace('\\', '/', trim($path));
    if ($path === '' || str_contains($path, '..')) {
        return '';
    }
    if (preg_match('#^https?://#i', $path)) {
        $local = wdb_local_media_url($path);
        return $local !== '' ? $local : $path;
    }
    $raw = str_starts_with($path, 'wdb:') ? ltrim(substr($path, 4), '/') : $path;
    if (str_starts_with($raw, 'uploads/') && !str_starts_with($raw, 'uploads/leaders/')) {
        $local = function_exists('badge_web_url') ? badge_web_url($raw) : '';
        if ($local !== '') {
            return $local;
        }
    }
    $storage = warrant_photo_storage_path($path, $kind);
    if ($storage === '') {
        return '';
    }
    return wdb_media_url($storage);
}

/** Portrait URL for a path stored on the warrant registry or uploaded in this portal. */
function wdb_leader_photo_url(string $path): string
{
    return warrant_photo_public_url($path, 'leader');
}

/**
 * Resolve examiner portrait URL: local upload, stored WDB link, or the live warrant photo.
 * @param array<string,mixed> $examiner
 */
function examiner_photo_url(array $examiner, ?mysqli $conn_wdb = null): string
{
    $stored = trim((string) ($examiner['photo_path'] ?? ''));
    if (str_starts_with(str_replace('\\', '/', $stored), 'uploads/examiners/')) {
        $local = function_exists('badge_web_url') ? badge_web_url($stored) : '';
        if ($local !== '') {
            return $local;
        }
    }
    $leaderId = (int) ($examiner['wdb_leader_id'] ?? $examiner['leader_id'] ?? 0);
    if ($conn_wdb instanceof mysqli && $leaderId > 0) {
        $sources = fetch_wdb_leader_photo_sources($conn_wdb, $leaderId);
        if ($sources['leader'] !== '') {
            $live = warrant_photo_public_url($sources['leader'], 'leader');
            if ($live !== '') {
                return $live;
            }
        }
        if ($sources['profile'] !== '') {
            $live = warrant_photo_public_url($sources['profile'], 'profile');
            if ($live !== '') {
                return $live;
            }
        }
    }
    if ($stored === '') {
        return '';
    }
    $url = warrant_photo_public_url($stored, 'leader');
    if ($url !== '') {
        return $url;
    }
    return warrant_photo_public_url($stored, 'profile');
}

/**
 * Copy a portal upload into the warrant site's storage/leader-photos folder when that site is on this server.
 */
function publish_photo_to_wdb(string $localRelative): ?string
{
    $localRelative = ltrim(str_replace('\\', '/', $localRelative), '/');
    $localFull = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $localRelative);
    if (!is_file($localFull)) {
        return null;
    }
    $base = basename($localFull);
    $relative = 'storage/leader-photos/' . $base;
    $copied = false;
    foreach (wdb_site_roots() as $root) {
        $dir = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'leader-photos';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            continue;
        }
        if (@copy($localFull, $dir . DIRECTORY_SEPARATOR . $base)) {
            $copied = true;
        }
    }
    return $copied ? $relative : null;
}

/**
 * Write the leader portrait path on kalutar1_wdb.leaders.
 * Returns null on success, or an error message.
 */
function update_wdb_leader_photo(mysqli $conn_wdb, int $leaderId, string $photoPath): ?string
{
    if ($leaderId <= 0) {
        return 'This examiner is not linked to a warrant registry leader.';
    }
    $photoPath = str_replace('\\', '/', trim($photoPath));
    if ($photoPath === '' || str_contains($photoPath, '..')) {
        return 'The photo path is not valid.';
    }
    $cols = wdb_column_map($conn_wdb, 'leaders');
    $col = wdb_pick_column($cols, ['photo_path', 'photo', 'profile_photo', 'profile_picture', 'image_path', 'avatar']);
    $idCol = wdb_pick_column($cols, ['id', 'leader_id']) ?? 'id';
    if (!$col) {
        return 'The warrant registry has no photo column to update.';
    }
    @$conn_wdb->query('ALTER TABLE `leaders` MODIFY `' . $col . '` VARCHAR(255) NULL');
    $photoPath = substr($photoPath, 0, 255);
    $stmt = @$conn_wdb->prepare('UPDATE `leaders` SET `' . $col . '` = ? WHERE `' . $idCol . '` = ?');
    if (!$stmt) {
        return 'Could not update the warrant registry photo.';
    }
    $stmt->bind_param('si', $photoPath, $leaderId);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok ? null : 'Could not update the warrant registry photo.';
}

/**
 * Save an uploaded examiner portrait and, when the examiner is a warrant leader, update that registry photo too.
 *
 * @return array{path:string,warning:?string}|null
 */
function store_examiner_photo_upload(mysqli $conn_wdb, int $leaderId, array $file, ?string &$error = null): ?array
{
    $saved = save_badge_image($file, 'examiner', $error);
    if ($saved === null) {
        return null;
    }
    if ($leaderId <= 0) {
        return ['path' => $saved, 'warning' => null];
    }
    $published = publish_photo_to_wdb($saved);
    $wdbPath = $published;
    if ($wdbPath === null) {
        $host = preg_replace('/[^a-zA-Z0-9.:_-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'info.kalutarascouts.lk')) ?: 'info.kalutarascouts.lk';
        $wdbPath = 'https://' . $host . (function_exists('portal_url') ? portal_url($saved) : '/' . ltrim($saved, '/'));
    }
    $warning = update_wdb_leader_photo($conn_wdb, $leaderId, $wdbPath);
    return ['path' => $saved, 'warning' => $warning];
}

function examiner_photo_html(array $examiner, ?mysqli $conn_wdb = null, string $alt = '', string $class = 'portrait-thumb'): string
{
    $url = examiner_photo_url($examiner, $conn_wdb);
    if ($url === '') {
        return '<span class="portrait-missing" aria-hidden="true">No photo</span>';
    }
    return '<img class="' . h($class) . '" src="' . h($url) . '" alt="' . h($alt !== '' ? $alt : (string) ($examiner['full_name'] ?? 'Examiner')) . '">';
}

/** @return list<int> */
function request_id_list(string $key): array
{
    $raw = $_POST[$key] ?? null;
    if (!is_array($raw)) {
        return [];
    }
    $ids = [];
    foreach ($raw as $v) {
        $id = (int) $v;
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }
    return array_values($ids);
}

/** @return list<int> */
function fetch_examiner_proficiency_ids(mysqli $conn, int $examinerId): array
{
    ensure_examiner_schema($conn);
    $ids = [];
    $stmt = $conn->prepare('SELECT proficiency_id FROM badge_examiner_proficiency WHERE examiner_id = ?');
    if (!$stmt) {
        return $ids;
    }
    $stmt->bind_param('i', $examinerId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $ids[] = (int) $row['proficiency_id'];
    }
    $stmt->close();
    return $ids;
}

function sync_examiner_proficiencies(mysqli $conn, int $examinerId, array $proficiencyIds): bool
{
    ensure_examiner_schema($conn);
    if ($examinerId <= 0) {
        return false;
    }
    $conn->query('DELETE FROM badge_examiner_proficiency WHERE examiner_id = ' . (int) $examinerId);
    $stmt = $conn->prepare('INSERT INTO badge_examiner_proficiency (examiner_id, proficiency_id) VALUES (?,?)');
    if (!$stmt) {
        return false;
    }
    foreach ($proficiencyIds as $pid) {
        $pid = (int) $pid;
        if ($pid <= 0) {
            continue;
        }
        $stmt->bind_param('ii', $examinerId, $pid);
        $stmt->execute();
    }
    $stmt->close();
    return true;
}

/** @return list<int> */
function fetch_examiner_award_ids(mysqli $conn, int $examinerId): array
{
    ensure_examiner_schema($conn);
    $ids = [];
    $stmt = $conn->prepare('SELECT award_id FROM badge_examiner_award WHERE examiner_id = ?');
    if (!$stmt) {
        return $ids;
    }
    $stmt->bind_param('i', $examinerId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $ids[] = (int) $row['award_id'];
    }
    $stmt->close();
    return $ids;
}

/**
 * Examiners allowed to pass one award, or assess one proficiency badge.
 *
 * @return list<int>
 */
function fetch_catalogue_examiner_ids(mysqli $conn, string $kind, int $itemId): array
{
    ensure_examiner_schema($conn);
    $ids = [];
    if ($itemId <= 0) {
        return $ids;
    }
    $spec = examiner_link_spec($kind);
    if ($spec === null) {
        return $ids;
    }
    $stmt = $conn->prepare('SELECT examiner_id FROM `' . $spec['table'] . '` WHERE `' . $spec['column'] . '` = ?');
    if (!$stmt) {
        return $ids;
    }
    $stmt->bind_param('i', $itemId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $ids[] = (int) $row['examiner_id'];
    }
    $stmt->close();
    return $ids;
}

/** @return array<int,int> item id => examiner count */
function fetch_catalogue_examiner_counts(mysqli $conn, string $kind): array
{
    ensure_examiner_schema($conn);
    $counts = [];
    $spec = examiner_link_spec($kind);
    if ($spec === null) {
        return $counts;
    }
    $res = @$conn->query('SELECT `' . $spec['column'] . '` AS item_id, COUNT(*) AS c FROM `' . $spec['table'] . '` GROUP BY `' . $spec['column'] . '`');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $counts[(int) $row['item_id']] = (int) $row['c'];
        }
        $res->free();
    }
    return $counts;
}

/**
 * Replace the examiners linked to one award or one proficiency badge.
 * Other awards and badges linked to those examiners are left as they are.
 *
 * @param list<int> $examinerIds
 */
function sync_catalogue_examiners(mysqli $conn, string $kind, int $itemId, array $examinerIds): bool
{
    ensure_examiner_schema($conn);
    $spec = examiner_link_spec($kind);
    if ($spec === null || $itemId <= 0) {
        return false;
    }
    $clean = [];
    foreach ($examinerIds as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $clean[$id] = $id;
        }
    }
    $clean = array_values($clean);
    if ($clean) {
        $in = implode(',', $clean);
        $found = [];
        // External examiners can be linked to proficiency badges only, never to awards.
        $typeFilter = $kind === 'award' ? " AND examiner_type <> 'external'" : '';
        $res = @$conn->query('SELECT id FROM badge_examiner WHERE id IN (' . $in . ')' . $typeFilter);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $found[] = (int) $row['id'];
            }
            $res->free();
        }
        $clean = $found;
    }
    $started = $conn->begin_transaction();
    $deleted = $conn->query('DELETE FROM `' . $spec['table'] . '` WHERE `' . $spec['column'] . '` = ' . (int) $itemId);
    if (!$deleted) {
        if ($started) {
            $conn->rollback();
        }
        return false;
    }
    if ($clean) {
        $stmt = $conn->prepare('INSERT INTO `' . $spec['table'] . '` (examiner_id, `' . $spec['column'] . '`) VALUES (?,?)');
        if (!$stmt) {
            if ($started) {
                $conn->rollback();
            }
            return false;
        }
        foreach ($clean as $examinerId) {
            $stmt->bind_param('ii', $examinerId, $itemId);
            if (!$stmt->execute()) {
                $stmt->close();
                if ($started) {
                    $conn->rollback();
                }
                return false;
            }
        }
        $stmt->close();
    }
    if ($started) {
        $conn->commit();
    }
    return true;
}

/** @return array{table:string,column:string}|null */
function examiner_link_spec(string $kind): ?array
{
    if ($kind === 'award') {
        return ['table' => 'badge_examiner_award', 'column' => 'award_id'];
    }
    if ($kind === 'proficiency') {
        return ['table' => 'badge_examiner_proficiency', 'column' => 'proficiency_id'];
    }
    return null;
}

function sync_examiner_awards(mysqli $conn, int $examinerId, array $awardIds): bool
{
    ensure_examiner_schema($conn);
    if ($examinerId <= 0) {
        return false;
    }
    // External examiners assess proficiency badges only.
    $own = $conn->prepare('SELECT examiner_type FROM badge_examiner WHERE id = ? LIMIT 1');
    if ($own) {
        $own->bind_param('i', $examinerId);
        $own->execute();
        $ownRow = $own->get_result()->fetch_assoc();
        $own->close();
        if ($ownRow && examiner_is_external($ownRow)) {
            return false;
        }
    }
    $conn->query('DELETE FROM badge_examiner_award WHERE examiner_id = ' . (int) $examinerId);
    $stmt = $conn->prepare('INSERT INTO badge_examiner_award (examiner_id, award_id) VALUES (?,?)');
    if (!$stmt) {
        return false;
    }
    foreach ($awardIds as $aid) {
        $aid = (int) $aid;
        if ($aid <= 0) {
            continue;
        }
        $stmt->bind_param('ii', $examinerId, $aid);
        $stmt->execute();
    }
    $stmt->close();
    return true;
}

/**
 * Active examiners explicitly linked to a catalogue item.
 * @return list<array<string,mixed>>
 */
function fetch_examiners_for_linked_item(mysqli $conn, int $itemId, string $linkTable, string $itemColumn): array
{
    ensure_examiner_schema($conn);
    if ($itemId <= 0) {
        return [];
    }
    $linkTable = preg_replace('/[^a-z_]/', '', $linkTable) ?: '';
    $itemColumn = preg_replace('/[^a-z_]/', '', $itemColumn) ?: '';
    if ($linkTable === '' || $itemColumn === '') {
        return [];
    }
    $rows = [];
    $sql = "SELECT e.*
        FROM badge_examiner e
        INNER JOIN `{$linkTable}` x ON x.examiner_id = e.id
        WHERE e.is_active = 1 AND x.`{$itemColumn}` = ?
        ORDER BY e.full_name";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('i', $itemId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

/** Active examiners who may examine a given proficiency badge only. */
function fetch_examiners_for_proficiency(mysqli $conn, int $proficiencyId): array
{
    return fetch_examiners_for_linked_item($conn, $proficiencyId, 'badge_examiner_proficiency', 'proficiency_id');
}

/** Active examiners who may pass a given award only. */
function fetch_examiners_for_award(mysqli $conn, int $awardId): array
{
    return fetch_examiners_for_linked_item($conn, $awardId, 'badge_examiner_award', 'award_id');
}

function examiner_is_eligible_for_award(mysqli $conn, int $examinerId, int $awardId): bool
{
    if ($examinerId <= 0 || $awardId <= 0) {
        return false;
    }
    return in_array($awardId, fetch_examiner_award_ids($conn, $examinerId), true);
}

function examiner_is_eligible_for_proficiency(mysqli $conn, int $examinerId, int $proficiencyId): bool
{
    if ($examinerId <= 0 || $proficiencyId <= 0) {
        return false;
    }
    return in_array($proficiencyId, fetch_examiner_proficiency_ids($conn, $examinerId), true);
}

/**
 * Ids to keep when a non-administrator saves an examiner / catalogue link list.
 * Only administrators may take a badge or award away from an examiner, so for everyone else the
 * submitted list can only add to what is already stored.
 *
 * @param list<int> $existing
 * @param list<int> $submitted
 * @return list<int>
 */
function examiner_links_merge_locked(array $existing, array $submitted): array
{
    $submitted = array_values(array_unique(array_filter(array_map('intval', $submitted), static fn ($v) => $v > 0)));
    if (function_exists('access_can_remove_examiner_link') && access_can_remove_examiner_link()) {
        return $submitted;
    }
    $existing = array_values(array_unique(array_filter(array_map('intval', $existing), static fn ($v) => $v > 0)));
    return array_values(array_unique(array_merge($existing, $submitted)));
}

/**
 * Search-and-select list for examiner eligibility (replaces the old checkbox container).
 *
 * Shows the items currently allowed, a search box that adds more, and a Remove button on each
 * allowed item. Only administrators can remove an item that was already saved; everyone else sees
 * saved items as locked (the server enforces this too, see examiner_links_merge_locked()).
 * The form still posts `{$fieldName}[]` ids, so the handlers are unchanged.
 *
 * @param list<int> $selectedIds
 */
function render_examiner_eligibility_checklist(
    string $fieldName,
    array $catalog,
    array $selectedIds,
    string $idKey,
    string $labelKey,
    string $metaKey = '',
    string $emptyText = 'No catalogue items found.',
    ?bool $canRemove = null,
    string $currentLabel = 'Currently allowed'
): void {
    static $seq = 0;
    $seq++;
    $uid = 'ks-picker-' . $seq;
    if ($canRemove === null) {
        $canRemove = function_exists('access_can_remove_examiner_link') ? access_can_remove_examiner_link() : false;
    }
    $selectedIds = array_values(array_unique(array_filter(array_map('intval', $selectedIds), static fn ($v) => $v > 0)));

    $items = [];
    foreach ($catalog as $row) {
        $id = (int) ($row[$idKey] ?? 0);
        if ($id <= 0) {
            continue;
        }
        $inactive = array_key_exists('is_active', $row) && (int) $row['is_active'] !== 1;
        $items[$id] = [
            'id' => $id,
            'label' => upper_text((string) ($row[$labelKey] ?? '')) . ($inactive ? ' (inactive)' : ''),
            'meta' => $metaKey !== '' ? trim((string) ($row[$metaKey] ?? '')) : '',
            'inactive' => $inactive,
        ];
    }
    // Saved links whose item is not in the list shown (for example an inactive examiner) stay in the form.
    foreach ($selectedIds as $sid) {
        if (!isset($items[$sid])) {
            $items[$sid] = ['id' => $sid, 'label' => 'Item #' . $sid, 'meta' => '', 'inactive' => true];
        }
    }
    if (!$items) {
        echo '<p class="text-muted mb-0">' . h($emptyText) . '</p>';
        return;
    }

    echo '<div class="ks-picker" data-ks-picker data-can-remove="' . ($canRemove ? '1' : '0') . '" data-field="' . h($fieldName) . '[]">';
    echo '<label class="form-label" for="' . h($uid) . '">Search and add</label>';
    echo '<div class="ks-picker-search">';
    echo '<input type="search" id="' . h($uid) . '" class="form-control" data-picker-search autocomplete="off" '
        . 'placeholder="Type a name to search, then choose to add…" aria-controls="' . h($uid) . '-menu">';
    echo '<ul class="ks-picker-menu" id="' . h($uid) . '-menu" data-picker-menu role="listbox" hidden>';
    foreach ($items as $it) {
        if ($it['inactive']) {
            continue; // inactive items cannot be newly added
        }
        $hidden = in_array($it['id'], $selectedIds, true) ? ' hidden' : '';
        $search = strtolower($it['label'] . ' ' . $it['meta']);
        echo '<li role="option"' . $hidden . ' data-id="' . (int) $it['id'] . '" data-label="' . h($it['label']) . '" data-meta="' . h($it['meta']) . '" data-section="' . h($it['meta']) . '" data-search="' . h($search) . '">';
        echo '<button type="button" class="ks-picker-opt" data-picker-add="' . (int) $it['id'] . '">';
        echo '<span>' . h($it['label']) . '</span>';
        if ($it['meta'] !== '') {
            echo '<small>' . h($it['meta']) . '</small>';
        }
        echo '</button></li>';
    }
    echo '<li class="ks-picker-none" data-picker-none hidden>No matches</li>';
    echo '</ul></div>';

    echo '<div class="ks-picker-current">';
    echo '<div class="ks-picker-current-head"><strong>' . h($currentLabel) . '</strong> <span class="ks-picker-count" data-picker-count>' . count($selectedIds) . '</span></div>';
    echo '<ul class="ks-picker-list" data-picker-list>';
    foreach ($selectedIds as $sid) {
        $it = $items[$sid];
        echo '<li class="ks-picker-item" data-id="' . (int) $sid . '" data-section="' . h($it['meta']) . '"' . ($canRemove ? '' : ' data-locked="1"') . '>';
        echo '<span class="ks-picker-name">' . h($it['label']) . '</span>';
        if ($it['meta'] !== '') {
            echo '<small class="ks-picker-meta">' . h($it['meta']) . '</small>';
        }
        echo '<input type="hidden" name="' . h($fieldName) . '[]" value="' . (int) $sid . '">';
        if ($canRemove) {
            echo '<button type="button" class="btn btn-sm btn-outline-danger" data-picker-remove>Remove</button>';
        } else {
            echo '<span class="ks-picker-lock" title="Only an administrator can remove this">Locked</span>';
        }
        echo '</li>';
    }
    echo '</ul>';
    echo '<p class="ks-picker-empty" data-picker-empty' . ($selectedIds ? ' hidden' : '') . '>Nothing allowed yet. Search above to add.</p>';
    if (!$canRemove) {
        echo '<p class="hint ks-picker-note">Only an administrator can remove an item that is already allowed.</p>';
    }
    echo '</div></div>';
}

/**
 * @return array{examiner_id:?int,examiner_leader_id:?int,examiner_name:string,examiner_position:string,examiner_warrant:string}|null
 */
function examiner_bind_payload(mysqli $conn, int $examinerId): ?array
{
    $ex = get_registered_examiner($conn, $examinerId);
    if (!$ex) {
        return null;
    }
    return [
        'examiner_id' => (int) $ex['id'],
        'examiner_leader_id' => (int) $ex['wdb_leader_id'],
        'examiner_name' => upper_text($ex['full_name'] ?? ''),
        'examiner_position' => (string) $ex['position_name'],
        'examiner_warrant' => (string) ($ex['warrant_no'] ?? ''),
    ];
}
