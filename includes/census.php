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
    return (float) $scout + (float) $leader;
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

function census_nhq_outstanding(mysqli $conn, int $year): float
{
    return max(0.0, census_nhq_collected($conn, $year) - census_nhq_remitted($conn, $year));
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

function census_unpaid_scouts(mysqli $conn, int $year, string $scopeSql = '1=1'): array
{
    $rows = [];
    $sql = "SELECT s.sc_Id, s.sc_RegNo, s.sc_firstName, s.sc_lastName, s.sc_Group, s.sc_Section, s.sc_Telephone
        FROM scout s
        LEFT JOIN scout_census_payment p ON p.sc_Id = s.sc_Id AND p.census_year = " . (int) $year . "
        WHERE {$scopeSql} AND COALESCE(s.membership_status,'active')='active' AND s.sc_status=1 AND p.id IS NULL
        ORDER BY s.sc_Group, s.sc_lastName, s.sc_firstName LIMIT 2000";
    $res = @$conn->query($sql);
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    if ($res) {
        $res->free();
    }
    return $rows;
}

function census_unpaid_leaders(mysqli $conn, mysqli $conn_wdb, int $year): array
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
    $sql = 'SELECT l.id, l.registration_number, l.scout_group_id, p.full_name, g.name AS group_name
        FROM leaders l
        LEFT JOIN people p ON p.id = l.person_id
        LEFT JOIN scout_groups g ON g.id = l.scout_group_id
        WHERE l.is_active = 1
        ORDER BY g.name, p.full_name LIMIT 3000';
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
