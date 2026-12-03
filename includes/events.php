<?php
/**
 * District events, scout attendance, and camping-night totals.
 */

function ensure_events_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $conn->query("CREATE TABLE IF NOT EXISTS `scout_event` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `title` VARCHAR(200) NOT NULL,
        `event_type` VARCHAR(80) NULL DEFAULT NULL,
        `location` VARCHAR(200) NULL DEFAULT NULL,
        `description` TEXT NULL,
        `starts_on` DATE NOT NULL,
        `ends_on` DATE NULL DEFAULT NULL,
        `is_night_stay` TINYINT(1) NOT NULL DEFAULT 0,
        `nights_count` SMALLINT UNSIGNED NULL DEFAULT NULL,
        `wdb_group_id` INT UNSIGNED NULL DEFAULT NULL,
        `notes` TEXT NULL,
        `created_by` VARCHAR(60) NULL DEFAULT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_event_dates` (`starts_on`, `ends_on`),
        KEY `idx_event_group` (`wdb_group_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $eventCols = [
        ['scout_event', 'description', 'TEXT NULL'],
        ['scout_event', 'is_night_stay', 'TINYINT(1) NOT NULL DEFAULT 0'],
        ['scout_event', 'nights_count', 'SMALLINT UNSIGNED NULL DEFAULT NULL'],
    ];
    foreach ($eventCols as [$table, $column, $definition]) {
        if (!column_exists($conn, $table, $column)) {
            if ($conn->query('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition)) {
                column_exists($conn, $table, $column, true);
            }
        }
    }

    $conn->query("CREATE TABLE IF NOT EXISTS `scout_attendance` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `event_id` INT UNSIGNED NOT NULL,
        `sc_RegNo` VARCHAR(50) NOT NULL,
        `status` ENUM('registered','attended','absent','excused') NOT NULL DEFAULT 'registered',
        `nights_camped` SMALLINT UNSIGNED NULL DEFAULT NULL,
        `notes` VARCHAR(255) NULL DEFAULT NULL,
        `recorded_by` VARCHAR(60) NULL DEFAULT NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_attendance_event_scout` (`event_id`, `sc_RegNo`),
        KEY `idx_attendance_reg` (`sc_RegNo`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS `scout_guardian` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `sc_RegNo` VARCHAR(50) NOT NULL,
        `full_name` VARCHAR(150) NOT NULL,
        `relation` VARCHAR(80) NOT NULL DEFAULT 'Parent',
        `phone` VARCHAR(20) NULL DEFAULT NULL,
        `email` VARCHAR(150) NULL DEFAULT NULL,
        `address` VARCHAR(255) NULL DEFAULT NULL,
        `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
        `is_emergency` TINYINT(1) NOT NULL DEFAULT 0,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_guardian_reg` (`sc_RegNo`),
        KEY `idx_guardian_primary` (`sc_RegNo`, `is_primary`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** @return list<array<string,mixed>> */
function fetch_events(mysqli $conn, int $limit = 200): array
{
    ensure_events_schema($conn);
    $rows = [];
    $limit = max(1, min(500, $limit));
    $res = @$conn->query("SELECT * FROM scout_event ORDER BY starts_on DESC, id DESC LIMIT {$limit}");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        $res->free();
    }
    return $rows;
}

function get_event(mysqli $conn, int $id): ?array
{
    ensure_events_schema($conn);
    if ($id <= 0) {
        return null;
    }
    $stmt = $conn->prepare('SELECT * FROM scout_event WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function upsert_event(mysqli $conn, array $data, string $by): array
{
    ensure_events_schema($conn);
    $id = (int) ($data['id'] ?? 0);
    $title = substr(upper_text((string) ($data['title'] ?? '')), 0, 200);
    $venue = substr(trim((string) ($data['location'] ?? '')), 0, 200);
    $desc = trim((string) ($data['description'] ?? ''));
    $from = (string) ($data['starts_on'] ?? '');
    $to = trim((string) ($data['ends_on'] ?? ''));
    $nightStay = !empty($data['is_night_stay']) ? 1 : 0;
    $nights = $nightStay ? max(0, (int) ($data['nights_count'] ?? 0)) : 0;
    $type = substr(trim((string) ($data['event_type'] ?? 'camp')), 0, 80);

    if ($title === '' || !valid_date($from)) {
        return ['ok' => false, 'error' => 'Event name and valid start date are required.', 'id' => 0];
    }
    if ($to !== '' && !valid_date($to)) {
        return ['ok' => false, 'error' => 'End date is invalid.', 'id' => 0];
    }
    if ($nightStay && $nights < 1) {
        return ['ok' => false, 'error' => 'Enter nights when night stay is ticked.', 'id' => 0];
    }
    if (!$nightStay) {
        $nights = 0;
    }
    if ($to === '') {
        $to = $from;
    }

    if ($id > 0) {
        $stmt = $conn->prepare('UPDATE scout_event SET title=?, event_type=?, location=?, description=?, starts_on=?, ends_on=?, is_night_stay=?, nights_count=?, updated_at=NOW() WHERE id=?');
        if (!$stmt) {
            return ['ok' => false, 'error' => 'Could not update event.', 'id' => 0];
        }
        $stmt->bind_param('ssssssiii', $title, $type, $venue, $desc, $from, $to, $nightStay, $nights, $id);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok ? ['ok' => true, 'error' => null, 'id' => $id] : ['ok' => false, 'error' => 'Update failed.', 'id' => 0];
    }

    $stmt = $conn->prepare('INSERT INTO scout_event (title, event_type, location, description, starts_on, ends_on, is_night_stay, nights_count, created_by) VALUES (?,?,?,?,?,?,?,?,?)');
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not create event.', 'id' => 0];
    }
    $stmt->bind_param('ssssssiis', $title, $type, $venue, $desc, $from, $to, $nightStay, $nights, $by);
    $ok = $stmt->execute();
    $newId = $ok ? (int) $conn->insert_id : 0;
    $stmt->close();
    return $ok ? ['ok' => true, 'error' => null, 'id' => $newId] : ['ok' => false, 'error' => 'Could not create event.', 'id' => 0];
}

/** @return list<array<string,mixed>> */
function fetch_event_attendance(mysqli $conn, int $eventId, string $scopeSql = ''): array
{
    ensure_events_schema($conn);
    $rows = [];
    // $scopeSql comes from access_scout_scope_sql('s'): a server-built, escaped condition on alias s.
    $scope = $scopeSql !== '' ? ' AND ' . $scopeSql : '';
    $stmt = $conn->prepare('SELECT a.*, s.sc_firstName, s.sc_lastName, s.sc_Section, s.sc_Group
        FROM scout_attendance a
        LEFT JOIN scout s ON s.sc_RegNo = a.sc_RegNo
        WHERE a.event_id = ?' . $scope . '
        ORDER BY s.sc_firstName, s.sc_lastName');
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('i', $eventId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

function upsert_event_attendance(mysqli $conn, int $eventId, string $reg, string $status, ?int $nights, string $by): array
{
    ensure_events_schema($conn);
    $event = get_event($conn, $eventId);
    if (!$event) {
        return ['ok' => false, 'error' => 'Event not found.'];
    }
    $reg = trim($reg);
    if ($reg === '') {
        return ['ok' => false, 'error' => 'Scout registration number is required.'];
    }
    $allowed = ['registered', 'attended', 'absent', 'excused'];
    if (!in_array($status, $allowed, true)) {
        $status = 'attended';
    }
    $defaultNights = ((int) ($event['is_night_stay'] ?? 0) === 1) ? (int) ($event['nights_count'] ?? 0) : 0;
    if ($status === 'attended') {
        $nightsCamped = $nights !== null ? max(0, $nights) : $defaultNights;
    } else {
        $nightsCamped = 0;
    }

    $chk = $conn->prepare('SELECT sc_Id FROM scout WHERE sc_RegNo = ? LIMIT 1');
    if (!$chk) {
        return ['ok' => false, 'error' => 'Could not validate scout.'];
    }
    $chk->bind_param('s', $reg);
    $chk->execute();
    $exists = (bool) $chk->get_result()->fetch_assoc();
    $chk->close();
    if (!$exists) {
        return ['ok' => false, 'error' => 'Scout not found.'];
    }

    $stmt = $conn->prepare('INSERT INTO scout_attendance (event_id, sc_RegNo, status, nights_camped, recorded_by)
        VALUES (?,?,?,?,?)
        ON DUPLICATE KEY UPDATE status=VALUES(status), nights_camped=VALUES(nights_camped), recorded_by=VALUES(recorded_by)');
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not save attendance.'];
    }
    $stmt->bind_param('issis', $eventId, $reg, $status, $nightsCamped, $by);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => 'Could not save attendance.'];
}

/** @return list<array<string,mixed>> */
function fetch_scout_guardians(mysqli $conn, string $reg): array
{
    ensure_events_schema($conn);
    $rows = [];
    $stmt = $conn->prepare('SELECT * FROM scout_guardian WHERE sc_RegNo = ? ORDER BY is_primary DESC, id');
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('s', $reg);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

/** @return list<string> */
function guardian_relation_options(): array
{
    return ['Parent', 'Mother', 'Father', 'Guardian', 'Grandparent', 'Aunt', 'Uncle', 'Sibling', 'Other'];
}

/** Blank guardian row for forms. */
function empty_guardian_row(): array
{
    return [
        'id' => 0,
        'full_name' => '',
        'relation' => 'Parent',
        'phone' => '',
        'email' => '',
        'address' => '',
        'is_primary' => 0,
        'is_emergency' => 0,
    ];
}

/**
 * Read guardian rows from POST (guardian[0][full_name], …).
 * @return list<array{full_name:string,relation:string,phone:string,email:string,address:string,is_primary:int,is_emergency:int}>
 */
function parse_guardians_from_post(): array
{
    $raw = $_POST['guardian'] ?? null;
    if (!is_array($raw)) {
        return [];
    }
    $out = [];
    $primarySeen = false;
    foreach ($raw as $row) {
        if (!is_array($row)) {
            continue;
        }
        $name = upper_text(sanitize_string((string) ($row['full_name'] ?? ''), 150));
        if ($name === '') {
            continue;
        }
        $relation = sanitize_string((string) ($row['relation'] ?? 'Parent'), 80);
        if ($relation === '') {
            $relation = 'Parent';
        }
        $phone = sanitize_string((string) ($row['phone'] ?? ''), 20);
        $emailRaw = trim((string) ($row['email'] ?? ''));
        $email = '';
        if ($emailRaw !== '') {
            $valid = filter_var($emailRaw, FILTER_VALIDATE_EMAIL);
            $email = $valid ? substr($valid, 0, 150) : '';
        }
        $address = upper_text(sanitize_string((string) ($row['address'] ?? ''), 255));
        $isPrimary = !empty($row['is_primary']) ? 1 : 0;
        $isEmergency = !empty($row['is_emergency']) ? 1 : 0;
        if ($isPrimary) {
            if ($primarySeen) {
                $isPrimary = 0;
            } else {
                $primarySeen = true;
            }
        }
        $out[] = [
            'full_name' => $name,
            'relation' => $relation,
            'phone' => $phone,
            'email' => $email,
            'address' => $address,
            'is_primary' => $isPrimary,
            'is_emergency' => $isEmergency,
        ];
    }
    if ($out && !$primarySeen) {
        $out[0]['is_primary'] = 1;
    }
    return $out;
}

/**
 * Replace all guardians for a scout with the provided list.
 * @param list<array<string,mixed>> $guardians
 */
function sync_scout_guardians(mysqli $conn, string $reg, array $guardians): bool
{
    ensure_events_schema($conn);
    $reg = trim($reg);
    if ($reg === '') {
        return false;
    }
    $del = $conn->prepare('DELETE FROM scout_guardian WHERE sc_RegNo = ?');
    if (!$del) {
        return false;
    }
    $del->bind_param('s', $reg);
    if (!$del->execute()) {
        $del->close();
        return false;
    }
    $del->close();

    if (!$guardians) {
        return true;
    }
    $scoutAddress = '';
    $addr = $conn->prepare('SELECT sc_Address FROM scout WHERE sc_RegNo = ? LIMIT 1');
    if ($addr) {
        $addr->bind_param('s', $reg);
        $addr->execute();
        $addrRow = $addr->get_result()->fetch_assoc();
        $addr->close();
        $scoutAddress = trim((string) ($addrRow['sc_Address'] ?? ''));
    }
    $ins = $conn->prepare('INSERT INTO scout_guardian
        (sc_RegNo, full_name, relation, phone, email, address, is_primary, is_emergency)
        VALUES (?,?,?,?,?,?,?,?)');
    if (!$ins) {
        return false;
    }
    foreach ($guardians as $g) {
        $name = substr(upper_text((string) ($g['full_name'] ?? '')), 0, 150);
        if ($name === '') {
            continue;
        }
        $relation = substr(trim((string) ($g['relation'] ?? 'Parent')), 0, 80);
        $phone = substr(integrity_phone_default((string) ($g['phone'] ?? '')), 0, 20);
        $email = substr(trim((string) ($g['email'] ?? '')), 0, 150);
        $address = substr(upper_text(integrity_address_default((string) ($g['address'] ?? ''), $scoutAddress)), 0, 255);
        $isPrimary = !empty($g['is_primary']) ? 1 : 0;
        $isEmergency = !empty($g['is_emergency']) ? 1 : 0;
        $ins->bind_param('ssssssii', $reg, $name, $relation, $phone, $email, $address, $isPrimary, $isEmergency);
        $ins->execute();
    }
    $ins->close();
    return true;
}

/**
 * Pad guardian list to $slots for form rendering.
 * @param list<array<string,mixed>> $existing
 * @return list<array<string,mixed>>
 */
function guardians_for_form(array $existing, int $slots = 2): array
{
    $rows = array_values($existing);
    while (count($rows) < $slots) {
        $rows[] = empty_guardian_row();
    }
    return $rows;
}

/** Render guardian fields block for create/edit scout forms. */
function render_guardian_form_fields(array $guardians, string $heading = 'Guardian details'): void
{
    $relations = guardian_relation_options();
    echo '<div class="form-block guardian-block">';
    echo '<h3>' . h($heading) . '</h3>';
    echo '<p class="hint">Parents or guardians for this scout. Mark one as primary; optionally mark emergency contacts.</p>';
    foreach ($guardians as $i => $g) {
        $n = (int) $i;
        $name = (string) ($g['full_name'] ?? '');
        $relation = (string) ($g['relation'] ?? 'Parent');
        $phone = (string) ($g['phone'] ?? '');
        $email = (string) ($g['email'] ?? '');
        $address = (string) ($g['address'] ?? '');
        $isPrimary = !empty($g['is_primary']);
        $isEmergency = !empty($g['is_emergency']);
        echo '<div class="guardian-card row g-3">';
        echo '<div class="col-12"><strong class="guardian-card-title">Guardian ' . ($n + 1) . '</strong></div>';
        echo '<div class="col-md-6"><label class="form-label">Full name</label>';
        echo '<input class="form-control ks-upper" name="guardian[' . $n . '][full_name]" value="' . h_upper($name) . '" maxlength="150"></div>';
        echo '<div class="col-md-6"><label class="form-label">Relation</label>';
        echo '<select class="form-select" name="guardian[' . $n . '][relation]">';
        $found = false;
        foreach ($relations as $rel) {
            $sel = strcasecmp($relation, $rel) === 0;
            if ($sel) {
                $found = true;
            }
            echo '<option value="' . h($rel) . '"' . ($sel ? ' selected' : '') . '>' . h($rel) . '</option>';
        }
        if ($relation !== '' && !$found) {
            echo '<option value="' . h($relation) . '" selected>' . h($relation) . '</option>';
        }
        echo '</select></div>';
        echo '<div class="col-md-4"><label class="form-label">Phone</label>';
        echo '<input class="form-control" name="guardian[' . $n . '][phone]" value="' . h($phone) . '" maxlength="20"></div>';
        echo '<div class="col-md-4"><label class="form-label">Email</label>';
        echo '<input type="email" class="form-control" name="guardian[' . $n . '][email]" value="' . h($email) . '" maxlength="150"></div>';
        echo '<div class="col-md-4"><label class="form-label">Address</label>';
        echo '<input class="form-control ks-upper" name="guardian[' . $n . '][address]" value="' . h_upper($address) . '" maxlength="255"></div>';
        echo '<div class="col-md-6"><label class="form-check">';
        echo '<input class="form-check-input" type="checkbox" name="guardian[' . $n . '][is_primary]" value="1"' . ($isPrimary ? ' checked' : '') . '>';
        echo '<span class="form-check-label">Primary guardian</span></label></div>';
        echo '<div class="col-md-6"><label class="form-check">';
        echo '<input class="form-check-input" type="checkbox" name="guardian[' . $n . '][is_emergency]" value="1"' . ($isEmergency ? ' checked' : '') . '>';
        echo '<span class="form-check-label">Emergency contact</span></label></div>';
        echo '</div>';
    }
    echo '</div>';
}

/**
 * Events a scout participated in (registered / attended / absent / excused).
 * @return list<array<string,mixed>>
 */
function fetch_scout_events(mysqli $conn, string $reg): array
{
    ensure_events_schema($conn);
    $rows = [];
    $stmt = $conn->prepare('SELECT a.id AS attendance_id, a.nights_camped, a.status, a.notes AS attendance_notes,
            e.id AS event_id, e.title, e.event_type, e.location, e.starts_on, e.ends_on, e.is_night_stay, e.nights_count
        FROM scout_attendance a
        INNER JOIN scout_event e ON e.id = a.event_id
        WHERE a.sc_RegNo = ?
        ORDER BY e.starts_on DESC, e.id DESC');
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('s', $reg);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

/** @deprecated use fetch_scout_events() */
function fetch_scout_event_nights(mysqli $conn, string $reg): array
{
    return fetch_scout_events($conn, $reg);
}

function scout_total_camping_nights(mysqli $conn, string $reg): int
{
    ensure_events_schema($conn);
    $stmt = $conn->prepare("SELECT COALESCE(SUM(nights_camped),0) t FROM scout_attendance WHERE sc_RegNo = ? AND status = 'attended'");
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('s', $reg);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int) ($row['t'] ?? 0);
}

function delete_event_attendance(mysqli $conn, int $eventId, string $reg): bool
{
    ensure_events_schema($conn);
    $reg = trim($reg);
    if ($eventId <= 0 || $reg === '') {
        return false;
    }
    $stmt = $conn->prepare('DELETE FROM scout_attendance WHERE event_id = ? AND sc_RegNo = ?');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('is', $eventId, $reg);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

/**
 * Active scouts for attendance / event pickers.
 * @return list<array{sc_RegNo:string,label:string,sc_Section:string,sc_Group:string}>
 */
function fetch_active_scout_options(mysqli $conn, int $limit = 2000, string $scopeSql = ''): array
{
    $rows = [];
    $limit = max(1, min(5000, $limit));
    // $scopeSql comes from access_scout_scope_sql(): a server-built, escaped condition on `scout`.
    $scope = $scopeSql !== '' ? ' AND ' . $scopeSql : '';
    $sql = "SELECT sc_RegNo, sc_firstName, sc_lastName, sc_Section, sc_Group
            FROM scout
            WHERE COALESCE(membership_status,'active') = 'active' AND sc_status = 1{$scope}
            ORDER BY sc_firstName, sc_lastName
            LIMIT {$limit}";
    $res = @$conn->query($sql);
    if (!$res) {
        return $rows;
    }
    while ($row = $res->fetch_assoc()) {
        $name = upper_text(($row['sc_firstName'] ?? '') . ' ' . ($row['sc_lastName'] ?? ''));
        $reg = (string) ($row['sc_RegNo'] ?? '');
        $rows[] = [
            'sc_RegNo' => $reg,
            'label' => $name . ' · ' . $reg,
            'sc_Section' => (string) ($row['sc_Section'] ?? ''),
            'sc_Group' => (string) ($row['sc_Group'] ?? ''),
        ];
    }
    $res->free();
    return $rows;
}

/**
 * Render events table for scout profile / report / my profile.
 */
function render_scout_events_section(array $events, int $totalNights = 0, bool $staffView = false): void
{
    echo '<section class="report-section">';
    echo '<div class="report-section-head"><h3 class="report-h">Events participated</h3></div>';
    if (!$events) {
        echo '<p class="report-empty">No event participation recorded yet.</p>';
        echo '</section>';
        return;
    }
    echo '<div class="report-table-wrap"><table class="table table-sm report-table"><thead><tr>';
    echo '<th>Event</th><th>Type</th><th>Dates</th><th>Status</th><th>Nights</th>';
    if ($staffView) {
        echo '<th class="no-print"></th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($events as $ev) {
        $title = (string) ($ev['title'] ?? '');
        $loc = trim((string) ($ev['location'] ?? ''));
        $type = trim((string) ($ev['event_type'] ?? ''));
        $status = ucfirst((string) ($ev['status'] ?? ''));
        $nights = (int) ($ev['nights_camped'] ?? 0);
        $eventId = (int) ($ev['event_id'] ?? 0);
        echo '<tr>';
        echo '<td>' . h_upper($title);
        if ($loc !== '') {
            echo '<div class="hint">' . h($loc) . '</div>';
        }
        echo '</td>';
        echo '<td>' . h($type !== '' ? ucfirst($type) : '—') . '</td>';
        echo '<td>' . h(fmt_date($ev['starts_on'] ?? ''));
        if (!empty($ev['ends_on'])) {
            echo ' – ' . h(fmt_date($ev['ends_on']));
        }
        echo '</td>';
        echo '<td>' . h($status) . '</td>';
        echo '<td>' . $nights . '</td>';
        if ($staffView && $eventId > 0) {
            echo '<td class="no-print"><a class="btn btn-sm btn-secondary" href="EventAttendance.php?id=' . $eventId . '">Event</a></td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
    echo '<p class="report-footnote"><strong>Total camping nights (attended):</strong> ' . (int) $totalNights . '</p>';
    echo '</section>';
}
