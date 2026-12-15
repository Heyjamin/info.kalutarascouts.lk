<?php
/**
 * Bank statement file import (CSV / OFX / QIF / MT940-ish). Never deletes ledger rows.
 */

function ensure_finance_bank_import_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (function_exists('ensure_finance_schema')) {
        ensure_finance_schema($conn);
    }
    if (function_exists('ensure_finance_cheques_schema')) {
        ensure_finance_cheques_schema($conn);
    }

    foreach ([
        "CREATE TABLE IF NOT EXISTS `finance_bank_import` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `source_name` VARCHAR(160) NOT NULL DEFAULT '',
          `format` ENUM('csv','ofx','qif','mt940','text') NOT NULL DEFAULT 'csv',
          `imported_on` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `account_label` VARCHAR(120) NOT NULL DEFAULT '',
          `line_count` INT UNSIGNED NOT NULL DEFAULT 0,
          `matched_count` INT UNSIGNED NOT NULL DEFAULT 0,
          `notes` VARCHAR(255) NOT NULL DEFAULT '',
          `recorded_by` VARCHAR(80) NULL,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_bank_import_line` (
          `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          `import_id` INT UNSIGNED NOT NULL,
          `line_date` DATE NULL,
          `amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `description` VARCHAR(255) NOT NULL DEFAULT '',
          `balance` DECIMAL(14,2) NULL,
          `dedupe_hash` CHAR(64) NOT NULL,
          `match_type` VARCHAR(40) NULL,
          `match_ref_id` INT UNSIGNED NULL,
          `match_score` DECIMAL(8,2) NOT NULL DEFAULT 0,
          `is_cleared` TINYINT(1) NOT NULL DEFAULT 0,
          `raw_text` VARCHAR(500) NULL,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_fbil_hash` (`dedupe_hash`),
          KEY `idx_fbil_import` (`import_id`),
          KEY `idx_fbil_date` (`line_date`),
          KEY `idx_fbil_match` (`match_type`,`match_ref_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ] as $sql) {
        @$conn->query($sql);
    }
    if (!column_exists($conn, 'finance_bank_import', 'bank_account_id')) {
        if ($conn->query('ALTER TABLE `finance_bank_import` ADD COLUMN `bank_account_id` INT UNSIGNED NULL DEFAULT NULL AFTER `account_label`')) {
            column_exists($conn, 'finance_bank_import', 'bank_account_id', true);
        }
    }
    if (function_exists('finance_bank_primary') && column_exists($conn, 'finance_bank_import', 'bank_account_id')) {
        $primary = finance_bank_primary($conn);
        if ($primary) {
            $conn->query('UPDATE finance_bank_import SET bank_account_id = ' . (int) $primary['id'] . ' WHERE bank_account_id IS NULL OR bank_account_id = 0');
        }
    }
}

function finance_bank_import_dedupe_hash(string $date, float $amount, string $desc): string
{
    $norm = strtolower(trim(preg_replace('/\s+/', ' ', $desc) ?? $desc));
    return hash('sha256', $date . '|' . number_format($amount, 2, '.', '') . '|' . $norm);
}

/**
 * Parse CSV with mapped columns. $map keys: date, amount, description, balance (optional).
 * @return array{ok:bool,lines?:array<int,array>,error?:string}
 */
function finance_bank_import_parse_csv(string $csvText, array $map): array
{
    $csvText = trim($csvText);
    if ($csvText === '') {
        return ['ok' => false, 'error' => 'Empty CSV.'];
    }
    $rows = preg_split('/\r\n|\r|\n/', $csvText) ?: [];
    if (count($rows) < 2) {
        return ['ok' => false, 'error' => 'CSV needs header and data rows.'];
    }
    $header = array_map(static function ($h) {
        return strtolower(trim((string) $h));
    }, str_getcsv(array_shift($rows)));

    $idx = [];
    foreach (['date', 'amount', 'description', 'balance'] as $f) {
        $want = strtolower(trim((string) ($map[$f] ?? $f)));
        $found = array_search($want, $header, true);
        if ($found === false && $f !== 'balance') {
            // soft fallback common names
            $alts = [
                'date' => ['txn_date', 'transaction date', 'value date', 'posted'],
                'amount' => ['amt', 'value', 'transaction amount'],
                'description' => ['desc', 'narration', 'particulars', 'details', 'memo'],
            ];
            foreach ($alts[$f] ?? [] as $alt) {
                $found = array_search($alt, $header, true);
                if ($found !== false) {
                    break;
                }
            }
        }
        if ($found !== false) {
            $idx[$f] = (int) $found;
        }
    }
    if (!isset($idx['date'], $idx['amount'], $idx['description'])) {
        return ['ok' => false, 'error' => 'Could not map date, amount and description columns.'];
    }

    $out = [];
    foreach ($rows as $raw) {
        if (trim($raw) === '') {
            continue;
        }
        $cols = str_getcsv($raw);
        $dateRaw = trim((string) ($cols[$idx['date']] ?? ''));
        $date = finance_bank_import_normalize_date($dateRaw);
        $amtRaw = trim((string) ($cols[$idx['amount']] ?? '0'));
        $amtRaw = str_replace([',', ' '], '', $amtRaw);
        $amount = round((float) $amtRaw, 2);
        $desc = substr(trim((string) ($cols[$idx['description']] ?? '')), 0, 255);
        $balance = null;
        if (isset($idx['balance'])) {
            $b = str_replace([',', ' '], '', trim((string) ($cols[$idx['balance']] ?? '')));
            if ($b !== '') {
                $balance = round((float) $b, 2);
            }
        }
        if ($date === null && $desc === '' && abs($amount) < 0.001) {
            continue;
        }
        $out[] = [
            'line_date' => $date,
            'amount' => $amount,
            'description' => $desc,
            'balance' => $balance,
            'raw_text' => substr($raw, 0, 500),
        ];
    }
    return ['ok' => true, 'lines' => $out];
}

function finance_bank_import_normalize_date(string $raw): ?string
{
    $raw = trim($raw);
    if ($raw === '') {
        return null;
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) && valid_date($raw)) {
        return $raw;
    }
    if (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2,4})$/', $raw, $m)) {
        $d = (int) $m[1];
        $mo = (int) $m[2];
        $y = (int) $m[3];
        if ($y < 100) {
            $y += 2000;
        }
        // Prefer DMY (LK); if month > 12 swap
        if ($mo > 12 && $d <= 12) {
            $tmp = $d;
            $d = $mo;
            $mo = $tmp;
        }
        $iso = sprintf('%04d-%02d-%02d', $y, $mo, $d);
        return valid_date($iso) ? $iso : null;
    }
    $ts = strtotime($raw);
    if ($ts !== false) {
        return date('Y-m-d', $ts);
    }
    return null;
}

/**
 * Heuristic parse for OFX / QIF / MT940-ish text blobs.
 * @return array{ok:bool,format?:string,lines?:array,error?:string}
 */
function finance_bank_import_parse_text(string $text): array
{
    $text = trim($text);
    if ($text === '') {
        return ['ok' => false, 'error' => 'Empty file.'];
    }
    $upper = strtoupper(substr($text, 0, 200));
    if (strpos($upper, 'OFXHEADER') !== false || strpos($upper, '<OFX>') !== false || strpos($text, '<STMTTRN>') !== false) {
        return finance_bank_import_parse_ofx($text);
    }
    if (preg_match('/^!Type:/mi', $text) || preg_match('/^D\d/m', $text)) {
        return finance_bank_import_parse_qif($text);
    }
    if (strpos($text, ':20:') !== false || strpos($text, ':61:') !== false || strpos($text, ':86:') !== false) {
        return finance_bank_import_parse_mt940($text);
    }
    // Fallback: try CSV with default headers
    return finance_bank_import_parse_csv($text, [
        'date' => 'date',
        'amount' => 'amount',
        'description' => 'description',
        'balance' => 'balance',
    ]);
}

function finance_bank_import_parse_ofx(string $text): array
{
    $lines = [];
    if (preg_match_all('/<STMTTRN>(.*?)<\/STMTTRN>/si', $text, $blocks)) {
        foreach ($blocks[1] as $block) {
            $date = null;
            $amt = 0.0;
            $desc = '';
            if (preg_match('/<DTPOSTED>(\d{8})/i', $block, $m)) {
                $date = substr($m[1], 0, 4) . '-' . substr($m[1], 4, 2) . '-' . substr($m[1], 6, 2);
            }
            if (preg_match('/<TRNAMT>([-0-9.]+)/i', $block, $m)) {
                $amt = round((float) $m[1], 2);
            }
            if (preg_match('/<MEMO>([^<\r\n]+)/i', $block, $m)) {
                $desc = trim($m[1]);
            } elseif (preg_match('/<NAME>([^<\r\n]+)/i', $block, $m)) {
                $desc = trim($m[1]);
            }
            $lines[] = [
                'line_date' => ($date && valid_date($date)) ? $date : null,
                'amount' => $amt,
                'description' => substr($desc, 0, 255),
                'balance' => null,
                'raw_text' => substr(trim($block), 0, 500),
            ];
        }
    }
    return ['ok' => true, 'format' => 'ofx', 'lines' => $lines];
}

function finance_bank_import_parse_qif(string $text): array
{
    $lines = [];
    $chunks = preg_split('/^\^/m', $text) ?: [];
    foreach ($chunks as $chunk) {
        $date = null;
        $amt = 0.0;
        $desc = '';
        if (preg_match('/^D(.+)$/m', $chunk, $m)) {
            $date = finance_bank_import_normalize_date(trim($m[1]));
        }
        if (preg_match('/^T(.+)$/m', $chunk, $m)) {
            $amt = round((float) str_replace([',', ' '], '', trim($m[1])), 2);
        }
        if (preg_match('/^P(.+)$/m', $chunk, $m)) {
            $desc = trim($m[1]);
        } elseif (preg_match('/^M(.+)$/m', $chunk, $m)) {
            $desc = trim($m[1]);
        }
        if ($date === null && abs($amt) < 0.001 && $desc === '') {
            continue;
        }
        $lines[] = [
            'line_date' => $date,
            'amount' => $amt,
            'description' => substr($desc, 0, 255),
            'balance' => null,
            'raw_text' => substr(trim($chunk), 0, 500),
        ];
    }
    return ['ok' => true, 'format' => 'qif', 'lines' => $lines];
}

function finance_bank_import_parse_mt940(string $text): array
{
    $lines = [];
    // :61:YYMMDD[MMDD]C/D amount ... then optional :86: narrative
    if (preg_match_all('/:61:(\d{6})(\d{4})?([CD])([0-9,\.]+)(.*?)\n(?::86:(.*?)(?=\n:|$))?/s', $text, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $m) {
            $yy = substr($m[1], 0, 2);
            $mo = substr($m[1], 2, 2);
            $dd = substr($m[1], 4, 2);
            $y = (int) $yy;
            $y += ($y < 70) ? 2000 : 1900;
            $date = sprintf('%04d-%02d-%02d', $y, (int) $mo, (int) $dd);
            $sign = strtoupper($m[3]) === 'D' ? -1.0 : 1.0;
            $amt = round($sign * (float) str_replace(',', '.', $m[4]), 2);
            $desc = trim(preg_replace('/\s+/', ' ', (string) ($m[6] ?? $m[5] ?? '')) ?? '');
            $lines[] = [
                'line_date' => valid_date($date) ? $date : null,
                'amount' => $amt,
                'description' => substr($desc, 0, 255),
                'balance' => null,
                'raw_text' => substr($m[0], 0, 500),
            ];
        }
    }
    return ['ok' => true, 'format' => 'mt940', 'lines' => $lines];
}

/**
 * Persist parsed lines with dedupe; suggest matches afterward.
 * @return array{ok:bool,id?:int,inserted?:int,skipped?:int,error?:string}
 */
function finance_bank_import_save(
    mysqli $conn,
    array $lines,
    string $format = 'csv',
    string $sourceName = 'upload',
    string $accountLabel = '',
    string $notes = '',
    int $bankAccountId = 0
): array {
    ensure_finance_bank_import_schema($conn);
    if (!$lines) {
        return ['ok' => false, 'error' => 'No lines to import.'];
    }
    $allowed = ['csv', 'ofx', 'qif', 'mt940', 'text'];
    if (!in_array($format, $allowed, true)) {
        $format = 'text';
    }
    $by = finance_actor();
    $sourceName = substr(trim($sourceName), 0, 160);
    $accountLabel = substr(trim($accountLabel), 0, 120);
    $notes = substr(trim($notes), 0, 255);
    if ($bankAccountId <= 0 && function_exists('finance_bank_primary')) {
        $primary = finance_bank_primary($conn);
        $bankAccountId = (int) ($primary['id'] ?? 0);
    }
    $bankCol = column_exists($conn, 'finance_bank_import', 'bank_account_id') ? ', bank_account_id' : '';
    $bankVal = $bankCol !== '' ? ',' . (int) $bankAccountId : '';
    $conn->query(
        'INSERT INTO finance_bank_import (source_name, format, account_label, line_count, notes, recorded_by' . $bankCol . ') VALUES ('
        . '\'' . $conn->real_escape_string($sourceName) . '\','
        . '\'' . $conn->real_escape_string($format) . '\','
        . '\'' . $conn->real_escape_string($accountLabel) . '\',0,'
        . '\'' . $conn->real_escape_string($notes) . '\','
        . '\'' . $conn->real_escape_string($by) . '\'' . $bankVal . ')'
    );
    $importId = (int) $conn->insert_id;
    $inserted = 0;
    $skipped = 0;
    foreach ($lines as $ln) {
        $date = $ln['line_date'] ?? null;
        $dateStr = is_string($date) ? $date : '';
        $amount = round((float) ($ln['amount'] ?? 0), 2);
        $desc = substr(trim((string) ($ln['description'] ?? '')), 0, 255);
        $hash = finance_bank_import_dedupe_hash($dateStr, $amount, $desc);
        $chk = $conn->prepare('SELECT id FROM finance_bank_import_line WHERE dedupe_hash = ? LIMIT 1');
        if ($chk) {
            $chk->bind_param('s', $hash);
            $chk->execute();
            $chk->store_result();
            if ($chk->num_rows > 0) {
                $chk->close();
                $skipped++;
                continue;
            }
            $chk->close();
        }
        $dateSql = ($dateStr !== '' && valid_date($dateStr)) ? '\'' . $conn->real_escape_string($dateStr) . '\'' : 'NULL';
        $bal = $ln['balance'] ?? null;
        $balSql = $bal !== null ? (string) (float) $bal : 'NULL';
        $raw = substr((string) ($ln['raw_text'] ?? ''), 0, 500);
        $ok = $conn->query(
            'INSERT INTO finance_bank_import_line
            (import_id, line_date, amount, description, balance, dedupe_hash, raw_text) VALUES ('
            . (int) $importId . ','
            . $dateSql . ','
            . (float) $amount . ','
            . '\'' . $conn->real_escape_string($desc) . '\','
            . $balSql . ','
            . '\'' . $conn->real_escape_string($hash) . '\','
            . '\'' . $conn->real_escape_string($raw) . '\')'
        );
        if ($ok) {
            $inserted++;
            $lineId = (int) $conn->insert_id;
            finance_bank_import_suggest_match($conn, $lineId);
        } else {
            $skipped++;
        }
    }
    $matched = 0;
    $mr = @$conn->query(
        'SELECT COUNT(*) AS c FROM finance_bank_import_line WHERE import_id = ' . (int) $importId
        . ' AND match_ref_id IS NOT NULL'
    );
    if ($mr && ($row = $mr->fetch_assoc())) {
        $matched = (int) $row['c'];
    }
    if ($mr) {
        $mr->free();
    }
    $conn->query(
        'UPDATE finance_bank_import SET line_count = ' . (int) $inserted
        . ', matched_count = ' . (int) $matched . ' WHERE id = ' . (int) $importId
    );
    finance_audit($conn, 'bank_import.save', 'bank_import', $importId, [
        'inserted' => $inserted,
        'skipped' => $skipped,
        'format' => $format,
    ]);
    return ['ok' => true, 'id' => $importId, 'inserted' => $inserted, 'skipped' => $skipped];
}

/**
 * Suggest match to ledger bank entry or issued cheque. Does not modify ledger.
 * @return array{ok:bool,match_type?:?string,match_ref_id?:?int,score?:float}
 */
function finance_bank_import_suggest_match(mysqli $conn, int $lineId): array
{
    ensure_finance_bank_import_schema($conn);
    $stmt = $conn->prepare('SELECT * FROM finance_bank_import_line WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return ['ok' => false];
    }
    $stmt->bind_param('i', $lineId);
    $stmt->execute();
    $res = $stmt->get_result();
    $line = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$line) {
        return ['ok' => false];
    }

    $bestType = null;
    $bestId = null;
    $bestScore = 0.0;
    $amount = abs((float) $line['amount']);
    $date = $line['line_date'];
    $desc = strtolower((string) $line['description']);

    // Ledger bank entries near date with same absolute amount
    if ($date && valid_date($date) && table_exists($conn, 'finance_ledger_entry')) {
        $from = date('Y-m-d', strtotime($date . ' -5 days'));
        $to = date('Y-m-d', strtotime($date . ' +5 days'));
        $opsCode = 'bank';
        $imp = @$conn->query(
            'SELECT i.bank_account_id FROM finance_bank_import i
             INNER JOIN finance_bank_import_line l ON l.import_id = i.id
             WHERE l.id = ' . (int) $lineId . ' LIMIT 1'
        );
        if ($imp && ($impRow = $imp->fetch_assoc()) && function_exists('finance_bank_get')) {
            $acct = finance_bank_get($conn, (int) ($impRow['bank_account_id'] ?? 0));
            if ($acct && trim((string) ($acct['ops_code'] ?? '')) !== '') {
                $opsCode = (string) $acct['ops_code'];
            }
        }
        if ($imp) {
            $imp->free();
        }
        $q = $conn->prepare(
            "SELECT id, entry_date, amount, description FROM finance_ledger_entry
             WHERE account_code = ? AND entry_date BETWEEN ? AND ?
             AND ABS(amount - ?) < 0.02
             ORDER BY ABS(DATEDIFF(entry_date, ?)) ASC LIMIT 5"
        );
        if ($q) {
            $q->bind_param('sssds', $opsCode, $from, $to, $amount, $date);
            $q->execute();
            $r = $q->get_result();
            while ($r && ($row = $r->fetch_assoc())) {
                $score = 70.0;
                if ($row['entry_date'] === $date) {
                    $score += 20;
                }
                $ld = strtolower((string) $row['description']);
                similar_text($desc, $ld, $pct);
                $score += min(10.0, $pct / 10);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestType = 'ledger_entry';
                    $bestId = (int) $row['id'];
                }
            }
            $q->close();
        }
    }

    // Issued/cleared cheques
    if (table_exists($conn, 'finance_cheque')) {
        $cq = $conn->prepare(
            "SELECT id, cheque_no, issue_date, amount, payee FROM finance_cheque
             WHERE status IN ('issued','cleared') AND ABS(amount - ?) < 0.02
             ORDER BY id DESC LIMIT 10"
        );
        if ($cq) {
            $cq->bind_param('d', $amount);
            $cq->execute();
            $r = $cq->get_result();
            while ($r && ($row = $r->fetch_assoc())) {
                $score = 60.0;
                if ($date && !empty($row['issue_date']) && abs(strtotime($date) - strtotime($row['issue_date'])) <= 86400 * 7) {
                    $score += 15;
                }
                $hay = strtolower($row['cheque_no'] . ' ' . $row['payee']);
                if ($row['cheque_no'] !== '' && strpos($desc, strtolower($row['cheque_no'])) !== false) {
                    $score += 25;
                }
                similar_text($desc, $hay, $pct);
                $score += min(10.0, $pct / 10);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestType = 'cheque';
                    $bestId = (int) $row['id'];
                }
            }
            $cq->close();
        }
    }

    if ($bestId !== null && $bestScore >= 65) {
        $up = $conn->prepare(
            'UPDATE finance_bank_import_line SET match_type = ?, match_ref_id = ?, match_score = ? WHERE id = ?'
        );
        if ($up) {
            $up->bind_param('sidi', $bestType, $bestId, $bestScore, $lineId);
            $up->execute();
            $up->close();
        }
        return ['ok' => true, 'match_type' => $bestType, 'match_ref_id' => $bestId, 'score' => $bestScore];
    }
    return ['ok' => true, 'match_type' => null, 'match_ref_id' => null, 'score' => 0.0];
}

function finance_bank_import_get(mysqli $conn, int $id): ?array
{
    ensure_finance_bank_import_schema($conn);
    $stmt = $conn->prepare('SELECT * FROM finance_bank_import WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function finance_bank_import_lines(mysqli $conn, int $importId): array
{
    ensure_finance_bank_import_schema($conn);
    $rows = [];
    $stmt = $conn->prepare('SELECT * FROM finance_bank_import_line WHERE import_id = ? ORDER BY line_date, id');
    if (!$stmt) {
        return [];
    }
    $stmt->bind_param('i', $importId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

/** High-level: parse file content then save. */
function finance_bank_import_from_content(
    mysqli $conn,
    string $content,
    string $formatHint = 'auto',
    array $csvMap = [],
    string $sourceName = 'upload',
    string $accountLabel = '',
    int $bankAccountId = 0
): array {
    if ($formatHint === 'csv' || ($formatHint === 'auto' && strpos($content, ',') !== false && preg_match('/date/i', substr($content, 0, 200)))) {
        $map = $csvMap ?: [
            'date' => 'date',
            'amount' => 'amount',
            'description' => 'description',
            'balance' => 'balance',
        ];
        $parsed = finance_bank_import_parse_csv($content, $map);
        $format = 'csv';
    } else {
        $parsed = finance_bank_import_parse_text($content);
        $format = $parsed['format'] ?? 'text';
    }
    if (empty($parsed['ok'])) {
        return $parsed;
    }
    return finance_bank_import_save(
        $conn,
        $parsed['lines'] ?? [],
        $format,
        $sourceName,
        $accountLabel,
        '',
        $bankAccountId
    );
}
