<?php
/**
 * Census fees, collection period, scout/leader payment helpers.
 */

function census_current_year(mysqli $conn): int
{
    ensure_finance_schema($conn);
    $y = (int) finance_setting($conn, 'census_year', (string) (int) date('Y'));
    return $y >= 1900 ? $y : (int) date('Y');
}

function census_fee_for_year(mysqli $conn, int $year, string $memberType): ?float
{
    ensure_finance_schema($conn);
    if (!in_array($memberType, ['scout', 'leader'], true)) {
        return null;
    }
    $stmt = $conn->prepare('SELECT fee_amount FROM census_fee WHERE census_year = ? AND member_type = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('is', $year, $memberType);
        $stmt->execute();
        $stmt->bind_result($amt);
        if ($stmt->fetch()) {
            $stmt->close();
            return (float) $amt;
        }
        $stmt->close();
    }
    // Fallback: latest configured fee for type
    $stmt = $conn->prepare('SELECT fee_amount FROM census_fee WHERE member_type = ? ORDER BY census_year DESC LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('s', $memberType);
        $stmt->execute();
        $stmt->bind_result($amt);
        if ($stmt->fetch()) {
            $stmt->close();
            return (float) $amt;
        }
        $stmt->close();
    }
    return null;
}

function census_set_fee(mysqli $conn, int $year, string $memberType, float $amount, string $by, string $notes = ''): bool
{
    ensure_finance_schema($conn);
    $amount = round($amount, 2);
    if ($year < 1900 || $amount < 0 || !in_array($memberType, ['scout', 'leader'], true)) {
        return false;
    }
    $stmt = $conn->prepare('INSERT INTO census_fee (census_year, member_type, fee_amount, notes, updated_by)
        VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE fee_amount=VALUES(fee_amount), notes=VALUES(notes), updated_by=VALUES(updated_by)');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('isdss', $year, $memberType, $amount, $notes, $by);
    $ok = $stmt->execute();
    $stmt->close();
    if ($ok) {
        $h = $conn->prepare('INSERT INTO census_fee_history (census_year, member_type, fee_amount, notes, changed_by) VALUES (?,?,?,?,?)');
        if ($h) {
            $h->bind_param('isdss', $year, $memberType, $amount, $notes, $by);
            $h->execute();
            $h->close();
        }
        finance_audit($conn, 'census.fee.set', 'census_fee', $year, ['type' => $memberType, 'amount' => $amount]);
    }
    return $ok;
}

function census_collection_status(mysqli $conn, int $year): string
{
    ensure_finance_schema($conn);
    $stmt = $conn->prepare('SELECT status FROM census_collection_period WHERE census_year = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $year);
        $stmt->execute();
        $stmt->bind_result($st);
        if ($stmt->fetch()) {
            $stmt->close();
            return (string) $st;
        }
        $stmt->close();
    }
    // Default open
    $conn->query('INSERT IGNORE INTO census_collection_period (census_year, status) VALUES (' . (int) $year . ', \'open\')');
    return 'open';
}

function census_collection_finish(mysqli $conn, int $year, string $by, string $notes = ''): bool
{
    ensure_finance_schema($conn);
    $stmt = $conn->prepare('INSERT INTO census_collection_period (census_year, status, finished_at, finished_by, notes)
        VALUES (?,\'finished\',NOW(),?,?)
        ON DUPLICATE KEY UPDATE status=\'finished\', finished_at=NOW(), finished_by=VALUES(finished_by), notes=VALUES(notes)');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('iss', $year, $by, $notes);
    $ok = $stmt->execute();
    $stmt->close();
    if ($ok) {
        finance_audit($conn, 'census.collection.finish', 'census_year', $year, null);
    }
    return $ok;
}

function census_collection_reopen(mysqli $conn, int $year, string $by, string $reason): bool
{
    ensure_finance_schema($conn);
    $stmt = $conn->prepare('UPDATE census_collection_period SET status=\'open\', reopened_at=NOW(), reopened_by=?, reopen_reason=? WHERE census_year=?');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ssi', $by, $reason, $year);
    $ok = $stmt->execute();
    $stmt->close();
    if ($ok) {
        finance_audit($conn, 'census.collection.reopen', 'census_year', $year, ['reason' => $reason]);
    }
    return $ok;
}

function census_nhq_collected(mysqli $conn, int $year): float
{
    $scout = 0.0;
    $leader = 0.0;
    $s = $conn->prepare('SELECT COALESCE(SUM(fee_amount),0) FROM scout_census_payment WHERE census_year=?');
    if ($s) {
        $s->bind_param('i', $year);
        $s->execute();
        $s->bind_result($scout);
        $s->fetch();
        $s->close();
    }
    $l = $conn->prepare('SELECT COALESCE(SUM(fee_amount),0) FROM leader_census_payment WHERE census_year=?');
    if ($l) {
        $l->bind_param('i', $year);
        $l->execute();
        $l->bind_result($leader);
        $l->fetch();
        $l->close();
    }
    $recruit = 0.0;
    if (table_exists($conn, 'census_recruit_payment')) {
        $r = $conn->prepare('SELECT COALESCE(SUM(fee_amount),0) FROM census_recruit_payment WHERE census_year=?');
        if ($r) {
            $r->bind_param('i', $year);
            $r->execute();
            $r->bind_result($recruit);
            $r->fetch();
            $r->close();
        }
    }
    return (float) $scout + (float) $leader + (float) $recruit;
}

function census_nhq_remitted(mysqli $conn, int $year): float
{
    $amt = 0.0;
    $s = $conn->prepare('SELECT COALESCE(SUM(amount),0) FROM census_nhq_remittance WHERE census_year=?');
    if ($s) {
        $s->bind_param('i', $year);
        $s->execute();
        $s->bind_result($amt);
        $s->fetch();
        $s->close();
    }
    return (float) $amt;
}

function census_nhq_opening(mysqli $conn, int $year): float
{
    $amt = 0.0;
    $label = (string) $year;
    $s = @$conn->prepare('SELECT COALESCE(SUM(opening_due_to_nhq), 0) FROM finance_fy WHERE fy_label = ? OR YEAR(start_date) = ?');
    if ($s) {
        $s->bind_param('si', $label, $year);
        if ($s->execute()) {
            $s->bind_result($amt);
            $s->fetch();
        }
        $s->close();
    }
    return (float) $amt;
}

function census_nhq_outstanding(mysqli $conn, int $year): float
{
    return max(0.0, census_nhq_opening($conn, $year) + census_nhq_collected($conn, $year) - census_nhq_remitted($conn, $year));
}

function census_resolve_scout(mysqli $conn, string $reg): ?array
{
    $reg = trim($reg);
    if ($reg === '') {
        return null;
    }
    if (column_exists($conn, 'scout', 'OLD_Reg_No')) {
        $stmt = $conn->prepare('SELECT sc_Id, sc_RegNo, sc_firstName, sc_lastName, sc_Group, sc_Section, sc_status, membership_status, wdb_group_id
            FROM scout WHERE sc_RegNo = ? OR (OLD_Reg_No IS NOT NULL AND OLD_Reg_No <> \'\' AND OLD_Reg_No = ?) LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('ss', $reg, $reg);
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res ? $res->fetch_assoc() : null;
            $stmt->close();
            return $row ?: null;
        }
    }
    $stmt = $conn->prepare('SELECT sc_Id, sc_RegNo, sc_firstName, sc_lastName, sc_Group, sc_Section, sc_status, membership_status, wdb_group_id
        FROM scout WHERE sc_RegNo = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $reg);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function census_resolve_leader(mysqli $conn_wdb, string $reg): ?array
{
    if (!$conn_wdb instanceof mysqli) {
        return null;
    }
    $reg = trim($reg);
    if ($reg === '') {
        return null;
    }
    $sql = 'SELECT l.id, l.registration_number, l.scout_group_id, l.is_active, p.full_name, g.name AS group_name
        FROM leaders l
        LEFT JOIN people p ON p.id = l.person_id
        LEFT JOIN scout_groups g ON g.id = l.scout_group_id
        WHERE l.registration_number = ? LIMIT 1';
    $stmt = @$conn_wdb->prepare($sql);
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $reg);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function census_is_scout_paid(mysqli $conn, int $scId, int $year): bool
{
    $stmt = $conn->prepare('SELECT id FROM scout_census_payment WHERE sc_Id=? AND census_year=? LIMIT 1');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ii', $scId, $year);
    $stmt->execute();
    $stmt->store_result();
    $ok = $stmt->num_rows > 0;
    $stmt->close();
    return $ok;
}

function census_mark_scout_paid_row(
    mysqli $conn,
    int $scId,
    string $reg,
    int $year,
    string $paidDate,
    float $fee,
    int $invoiceId,
    int $lineId,
    string $source,
    string $by
): bool {
    $stmt = $conn->prepare('INSERT INTO scout_census_payment
        (sc_Id, sc_RegNo, census_year, paid_date, fee_amount, invoice_id, invoice_line_id, source, recorded_by)
        VALUES (?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE paid_date=VALUES(paid_date), fee_amount=VALUES(fee_amount),
            invoice_id=VALUES(invoice_id), invoice_line_id=VALUES(invoice_line_id), source=VALUES(source), recorded_by=VALUES(recorded_by)');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('isisdiiss', $scId, $reg, $year, $paidDate, $fee, $invoiceId, $lineId, $source, $by);
    $ok = $stmt->execute();
    $stmt->close();
    if ($ok) {
        census_sync_membership_year($conn, $scId);
    }
    return $ok;
}

function census_mark_leader_paid_row(
    mysqli $conn,
    int $leaderId,
    string $reg,
    string $name,
    ?int $groupId,
    int $year,
    string $paidDate,
    float $fee,
    int $invoiceId,
    int $lineId,
    string $source,
    string $by
): bool {
    $stmt = $conn->prepare('INSERT INTO leader_census_payment
        (wdb_leader_id, leader_reg_no, leader_name, wdb_group_id, census_year, paid_date, fee_amount, invoice_id, invoice_line_id, source, recorded_by)
        VALUES (?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE paid_date=VALUES(paid_date), fee_amount=VALUES(fee_amount), leader_name=VALUES(leader_name),
            invoice_id=VALUES(invoice_id), invoice_line_id=VALUES(invoice_line_id), source=VALUES(source), recorded_by=VALUES(recorded_by)');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('issiisdiiss', $leaderId, $reg, $name, $groupId, $year, $paidDate, $fee, $invoiceId, $lineId, $source, $by);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

function census_sync_membership_year(mysqli $conn, int $scId): void
{
    if (!column_exists($conn, 'scout', 'membership_year')) {
        return;
    }
    $stmt = $conn->prepare('SELECT MAX(census_year) FROM scout_census_payment WHERE sc_Id = ?');
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('i', $scId);
    $stmt->execute();
    $stmt->bind_result($maxYear);
    $stmt->fetch();
    $stmt->close();
    if ($maxYear === null) {
        $u = $conn->prepare('UPDATE scout SET membership_year = NULL WHERE sc_Id = ?');
        if ($u) {
            $u->bind_param('i', $scId);
            $u->execute();
            $u->close();
        }
        return;
    }
    $y = (int) $maxYear;
    $u = $conn->prepare('UPDATE scout SET membership_year = ? WHERE sc_Id = ?');
    if ($u) {
        $u->bind_param('ii', $y, $scId);
        $u->execute();
        $u->close();
    }
}

function census_sync_all_membership_years(mysqli $conn, array &$step): void
{
    ensure_finance_schema($conn);
    if (!column_exists($conn, 'scout', 'membership_year') || !table_exists($conn, 'scout_census_payment')) {
        return;
    }
    $sql = 'SELECT s.sc_Id, s.membership_year, (
        SELECT MAX(p.census_year) FROM scout_census_payment p WHERE p.sc_Id = s.sc_Id
    ) AS last_paid FROM scout s';
    $res = @$conn->query($sql);
    if (!$res) {
        return;
    }
    while ($row = $res->fetch_assoc()) {
        $last = $row['last_paid'] !== null ? (int) $row['last_paid'] : 0;
        if ($last <= 0) {
            continue;
        }
        if ((int) ($row['membership_year'] ?? 0) === $last) {
            continue;
        }
        $id = (int) $row['sc_Id'];
        $u = $conn->prepare('UPDATE scout SET membership_year = ? WHERE sc_Id = ?');
        if ($u) {
            $u->bind_param('ii', $last, $id);
            if ($u->execute()) {
                $step['updated']++;
            }
            $u->close();
        }
    }
    $res->free();
}

/**
 * Unpaid active scouts for a census year.
 *
 * @param array{group_id?:int,section?:string} $filters Optional scout group (wdb_group_id) and section name/filter
 */
function census_unpaid_scouts(mysqli $conn, int $year, string $scopeSql = '1=1', array $filters = []): array
{
    $rows = [];
    $where = [
        $scopeSql,
        "COALESCE(s.membership_status,'active')='active'",
        's.sc_status=1',
        'p.id IS NULL',
    ];
    $types = '';
    $bind = [];

    $groupId = (int) ($filters['group_id'] ?? 0);
    $groupName = trim((string) ($filters['group_name'] ?? ''));
    if ($groupId > 0 && column_exists($conn, 'scout', 'wdb_group_id')) {
        $where[] = 's.wdb_group_id = ?';
        $types .= 'i';
        $bind[] = $groupId;
    } elseif ($groupName !== '') {
        $where[] = 's.sc_Group = ?';
        $types .= 's';
        $bind[] = $groupName;
    }

    $section = trim((string) ($filters['section'] ?? ''));
    if ($section !== '' && strcasecmp($section, 'all') !== 0) {
        $sectionValues = function_exists('scout_section_filter_values')
            ? scout_section_filter_values($section)
            : [$section];
        if ($sectionValues) {
            $placeholders = implode(',', array_fill(0, count($sectionValues), '?'));
            $where[] = "s.sc_Section IN ({$placeholders})";
            foreach ($sectionValues as $sv) {
                $types .= 's';
                $bind[] = $sv;
            }
        }
    }

    $sql = 'SELECT s.sc_Id, s.sc_RegNo, s.sc_firstName, s.sc_lastName, s.sc_Group, s.sc_Section, s.sc_Telephone'
        . (column_exists($conn, 'scout', 'wdb_group_id') ? ', s.wdb_group_id' : '')
        . ' FROM scout s
        LEFT JOIN scout_census_payment p ON p.sc_Id = s.sc_Id AND p.census_year = ' . (int) $year . '
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY s.sc_Group, s.sc_Section, s.sc_lastName, s.sc_firstName LIMIT 5000';

    if ($types !== '') {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param($types, ...$bind);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && ($row = $res->fetch_assoc())) {
            $rows[] = $row;
        }
        $stmt->close();
        return $rows;
    }

    $res = @$conn->query($sql);
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    if ($res) {
        $res->free();
    }
    return $rows;
}

/**
 * Unpaid active leaders for a census year.
 *
 * @param array{group_id?:int} $filters Optional scout_group_id filter
 */
function census_unpaid_leaders(mysqli $conn, mysqli $conn_wdb, int $year, array $filters = []): array
{
    $paid = [];
    $res = @$conn->query('SELECT wdb_leader_id FROM leader_census_payment WHERE census_year=' . (int) $year);
    while ($res && ($row = $res->fetch_assoc())) {
        $paid[(int) $row['wdb_leader_id']] = true;
    }
    if ($res) {
        $res->free();
    }
    $out = [];
    $groupId = (int) ($filters['group_id'] ?? 0);
    $sql = 'SELECT l.id, l.registration_number, l.scout_group_id, p.full_name, g.name AS group_name
        FROM leaders l
        LEFT JOIN people p ON p.id = l.person_id
        LEFT JOIN scout_groups g ON g.id = l.scout_group_id
        WHERE l.is_active = 1';
    if ($groupId > 0) {
        $sql .= ' AND l.scout_group_id = ' . $groupId;
    }
    $sql .= ' ORDER BY g.name, p.full_name LIMIT 5000';
    $r = @$conn_wdb->query($sql);
    while ($r && ($row = $r->fetch_assoc())) {
        $id = (int) $row['id'];
        if (!isset($paid[$id])) {
            $out[] = $row;
        }
    }
    if ($r) {
        $r->free();
    }
    return $out;
}

function census_scout_payment_history(mysqli $conn, int $scId): array
{
    $rows = [];
    $stmt = $conn->prepare('SELECT * FROM scout_census_payment WHERE sc_Id=? ORDER BY census_year DESC');
    if ($stmt) {
        $stmt->bind_param('i', $scId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && ($row = $res->fetch_assoc())) {
            $rows[] = $row;
        }
        $stmt->close();
    }
    return $rows;
}

/** Canonical header row for bulk census CSV import/export. */
function census_bulk_csv_headers(): array
{
    return ['member_type', 'register_no', 'census_year', 'paid_date', 'name', 'group_name', 'section'];
}

/**
 * Map a CSV header cell to a canonical field name.
 */
function census_bulk_csv_normalize_header(string $raw): string
{
    $h = strtolower(trim($raw));
    $h = preg_replace('/^\xEF\xBB\xBF/', '', $h) ?? $h;
    $h = str_replace([' ', '-'], '_', $h);
    $aliases = [
        'member_type' => 'member_type',
        'type' => 'member_type',
        'member' => 'member_type',
        'register_no' => 'register_no',
        'reg_no' => 'register_no',
        'reg' => 'register_no',
        'registration_number' => 'register_no',
        'sc_regno' => 'register_no',
        'census_year' => 'census_year',
        'year' => 'census_year',
        'paid_date' => 'paid_date',
        'date' => 'paid_date',
        'payment_date' => 'paid_date',
        'name' => 'name',
        'full_name' => 'name',
        'group_name' => 'group_name',
        'group' => 'group_name',
        'scout_group' => 'group_name',
        'section' => 'section',
        'sc_section' => 'section',
    ];
    return $aliases[$h] ?? $h;
}

/**
 * Parse an uploaded bulk census CSV into row arrays.
 * @return array{ok:bool,error?:string,rows?:list<array<string,string>>}
 */
function census_parse_bulk_csv(string $path): array
{
    if (!is_readable($path)) {
        return ['ok' => false, 'error' => 'Could not read the uploaded file.'];
    }
    $raw = file_get_contents($path);
    if ($raw === false || $raw === '') {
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
        $canon = census_bulk_csv_normalize_header((string) $label);
        if ($canon !== '') {
            $map[$i] = $canon;
        }
    }
    if (!in_array('register_no', $map, true)) {
        fclose($fh);
        return ['ok' => false, 'error' => 'CSV must include a register_no column (aliases: reg_no, reg, registration_number).'];
    }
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
        $row = [
            'member_type' => '',
            'register_no' => '',
            'census_year' => '',
            'paid_date' => '',
            'name' => '',
            'group_name' => '',
            'section' => '',
            '_line' => (string) $lineNo,
        ];
        foreach ($map as $i => $key) {
            if (!array_key_exists($key, $row)) {
                continue;
            }
            $row[$key] = trim((string) ($cols[$i] ?? ''));
        }
        if ($row['register_no'] === '') {
            continue;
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
 * Resolve CSV / pasted rows into invoice lines. Skips already-paid members.
 *
 * @param list<array<string,mixed>> $entries Each: member_type, register_no, census_year?, paid_date?
 * @return array{lines:list<array>,results:list<array{reg:string,ok:bool,msg:string}>}
 */
function census_bulk_build_lines(
    mysqli $conn,
    ?mysqli $conn_wdb,
    array $entries,
    int $defaultYear,
    string $defaultPaidDate,
    string $defaultMemberType = 'scout'
): array {
    $lines = [];
    $results = [];
    $seen = [];
    $feeCache = [];

    foreach ($entries as $entry) {
        $reg = trim((string) ($entry['register_no'] ?? $entry['reg'] ?? ''));
        if ($reg === '') {
            continue;
        }
        $typeRaw = strtolower(trim((string) ($entry['member_type'] ?? '')));
        if ($typeRaw === '' || $typeRaw === 'scouts') {
            $type = in_array($defaultMemberType, ['scout', 'leader'], true) ? $defaultMemberType : 'scout';
        } elseif (in_array($typeRaw, ['scout', 'scouts', 's'], true)) {
            $type = 'scout';
        } elseif (in_array($typeRaw, ['leader', 'leaders', 'l'], true)) {
            $type = 'leader';
        } else {
            $results[] = ['reg' => $reg, 'ok' => false, 'msg' => 'Invalid member_type (use scout or leader)'];
            continue;
        }

        $year = (int) ($entry['census_year'] ?? 0);
        if ($year < 1900) {
            $year = $defaultYear;
        }
        $paidDate = trim((string) ($entry['paid_date'] ?? ''));
        if ($paidDate === '') {
            $paidDate = $defaultPaidDate;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $paidDate)) {
            // Accept DD/MM/YYYY
            if (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})$/', $paidDate, $m)) {
                $paidDate = sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
            } else {
                $results[] = ['reg' => $reg, 'ok' => false, 'msg' => 'Invalid paid_date (use YYYY-MM-DD)'];
                continue;
            }
        }

        $dupKey = $type . '|' . strtoupper($reg) . '|' . $year;
        if (isset($seen[$dupKey])) {
            $results[] = ['reg' => $reg, 'ok' => false, 'msg' => 'Duplicate in file'];
            continue;
        }
        $seen[$dupKey] = true;

        $feeKey = $type . ':' . $year;
        if (!array_key_exists($feeKey, $feeCache)) {
            $feeCache[$feeKey] = census_fee_for_year($conn, $year, $type);
        }
        $fee = $feeCache[$feeKey];
        if ($fee === null) {
            $results[] = ['reg' => $reg, 'ok' => false, 'msg' => 'No ' . $type . ' fee configured for ' . $year];
            continue;
        }

        if ($type === 'scout') {
            $scout = census_resolve_scout($conn, $reg);
            if (!$scout) {
                $results[] = ['reg' => $reg, 'ok' => false, 'msg' => 'Scout not found'];
                continue;
            }
            if ((int) ($scout['sc_status'] ?? 1) === 0) {
                $results[] = ['reg' => $reg, 'ok' => false, 'msg' => 'Inactive scout'];
                continue;
            }
            if (census_is_scout_paid($conn, (int) $scout['sc_Id'], $year)) {
                $results[] = ['reg' => $scout['sc_RegNo'], 'ok' => false, 'msg' => 'Already paid for ' . $year];
                continue;
            }
            $lines[] = [
                'line_type' => 'census_scout',
                'description' => 'Scout census ' . $year . ' · ' . $scout['sc_RegNo'],
                'unit_amount' => (float) $fee,
                'qty' => 1,
                'census_year' => $year,
                'paid_date' => $paidDate,
                'sc_Id' => (int) $scout['sc_Id'],
                'scout_reg' => $scout['sc_RegNo'],
            ];
            $results[] = [
                'reg' => $scout['sc_RegNo'],
                'ok' => true,
                'msg' => trim(($scout['sc_firstName'] ?? '') . ' ' . ($scout['sc_lastName'] ?? '')) . ' · ' . finance_lkr($fee),
            ];
        } else {
            if (!$conn_wdb instanceof mysqli) {
                $results[] = ['reg' => $reg, 'ok' => false, 'msg' => 'Warrant DB unavailable for leaders'];
                continue;
            }
            $leader = census_resolve_leader($conn_wdb, $reg);
            if (!$leader) {
                $results[] = ['reg' => $reg, 'ok' => false, 'msg' => 'Leader not found'];
                continue;
            }
            if ((int) ($leader['is_active'] ?? 0) !== 1) {
                $results[] = ['reg' => $reg, 'ok' => false, 'msg' => 'Inactive leader'];
                continue;
            }
            if (census_is_leader_paid($conn, (int) $leader['id'], $year)) {
                $results[] = ['reg' => (string) $leader['registration_number'], 'ok' => false, 'msg' => 'Already paid for ' . $year];
                continue;
            }
            $lines[] = [
                'line_type' => 'census_leader',
                'description' => 'Leader census ' . $year . ' · ' . $leader['registration_number'],
                'unit_amount' => (float) $fee,
                'qty' => 1,
                'census_year' => $year,
                'paid_date' => $paidDate,
                'wdb_leader_id' => (int) $leader['id'],
                'leader_reg' => (string) $leader['registration_number'],
                'leader_name' => (string) ($leader['full_name'] ?? ''),
                'group_id' => (int) ($leader['scout_group_id'] ?? 0) ?: null,
            ];
            $results[] = [
                'reg' => (string) $leader['registration_number'],
                'ok' => true,
                'msg' => (string) ($leader['full_name'] ?? '') . ' · ' . finance_lkr($fee),
            ];
        }
    }

    return ['lines' => $lines, 'results' => $results];
}

function census_is_leader_paid(mysqli $conn, int $leaderId, int $year): bool
{
    $stmt = $conn->prepare('SELECT id FROM leader_census_payment WHERE wdb_leader_id=? AND census_year=? LIMIT 1');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ii', $leaderId, $year);
    $stmt->execute();
    $stmt->store_result();
    $ok = $stmt->num_rows > 0;
    $stmt->close();
    return $ok;
}

require_once __DIR__ . '/census_form.php';
