<?php
/**
 * GAAP Chart of Accounts + double-entry journals + dual-write bridge from ops ledger.
 * Additive schema only — never truncates existing finance_ledger_entry rows.
 */

function ensure_finance_coa_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    ensure_finance_schema($conn);

    foreach ([
        "CREATE TABLE IF NOT EXISTS `finance_coa_account` (
          `code` VARCHAR(20) NOT NULL,
          `name` VARCHAR(160) NOT NULL,
          `type` ENUM('asset','liability','net_assets','income','expense') NOT NULL,
          `normal_balance` ENUM('debit','credit') NOT NULL DEFAULT 'debit',
          `parent_code` VARCHAR(20) NULL,
          `level` TINYINT UNSIGNED NOT NULL DEFAULT 1,
          `is_postable` TINYINT(1) NOT NULL DEFAULT 1,
          `maps_ops_code` VARCHAR(40) NULL,
          `is_active` TINYINT(1) NOT NULL DEFAULT 1,
          `sort_order` INT NOT NULL DEFAULT 0,
          PRIMARY KEY (`code`),
          KEY `idx_coa_parent` (`parent_code`),
          KEY `idx_coa_ops` (`maps_ops_code`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_journal` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `journal_no` VARCHAR(40) NOT NULL,
          `journal_date` DATE NOT NULL,
          `fy_label` VARCHAR(20) NOT NULL,
          `source` VARCHAR(40) NOT NULL DEFAULT 'manual',
          `ref_type` VARCHAR(40) NULL,
          `ref_id` INT UNSIGNED NULL,
          `memo` VARCHAR(255) NOT NULL DEFAULT '',
          `status` ENUM('posted','reversed') NOT NULL DEFAULT 'posted',
          `reverses_journal_id` INT UNSIGNED NULL,
          `posted_by` VARCHAR(80) NULL,
          `posted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_fj_no` (`journal_no`),
          KEY `idx_fj_date` (`journal_date`),
          KEY `idx_fj_ref` (`ref_type`,`ref_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_journal_line` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `journal_id` INT UNSIGNED NOT NULL,
          `coa_code` VARCHAR(20) NOT NULL,
          `debit` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `credit` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `line_memo` VARCHAR(255) NOT NULL DEFAULT '',
          PRIMARY KEY (`id`),
          KEY `idx_fjl_journal` (`journal_id`),
          KEY `idx_fjl_coa` (`coa_code`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_report_log` (
          `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          `module` VARCHAR(40) NOT NULL DEFAULT 'finance',
          `report_key` VARCHAR(80) NOT NULL,
          `params_json` MEDIUMTEXT NULL,
          `format` VARCHAR(20) NOT NULL DEFAULT 'screen',
          `generated_by` VARCHAR(80) NULL,
          `generated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_frl_mod` (`module`,`report_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ] as $sql) {
        @$conn->query($sql);
    }

    finance_coa_seed_chart($conn);
    if (finance_setting($conn, 'finance_coa_dual_write', '') === '') {
        finance_setting_set($conn, 'finance_coa_dual_write', '1', 'system', false);
    }
    if (finance_setting($conn, 'finance_coa_system_of_record', '') === '') {
        finance_setting_set($conn, 'finance_coa_system_of_record', '0', 'system', false);
    }
}

function finance_coa_seed_chart(mysqli $conn): void
{
    $rows = [
        ['1000', 'Assets', 'asset', 'debit', null, 1, 0, null, 10],
        ['1000-A', 'Current assets', 'asset', 'debit', '1000', 2, 0, null, 11],
        ['1010', 'Cash on hand (district)', 'asset', 'debit', '1000-A', 3, 1, 'cash_on_hand', 12],
        ['1050', 'Shop cash', 'asset', 'debit', '1000-A', 3, 1, null, 13],
        ['1110', 'District bank', 'asset', 'debit', '1000-A', 3, 1, 'bank', 14],
        ['1120', 'Fixed deposits', 'asset', 'debit', '1000-A', 2, 0, null, 14],
        ['1150', 'Shop bank', 'asset', 'debit', '1000-A', 3, 1, null, 15],
        ['1200', 'Inventory (programme)', 'asset', 'debit', '1000-A', 3, 1, null, 16],
        ['1250', 'Shop inventory', 'asset', 'debit', '1000-A', 3, 1, null, 17],
        ['1280', 'Goods in transit', 'asset', 'debit', '1000-A', 3, 1, null, 18],
        ['1290', 'GRN clearing', 'asset', 'debit', '1000-A', 3, 1, null, 19],
        ['1500', 'Fixed assets', 'asset', 'debit', '1000', 2, 0, null, 20],
        ['1510', 'Property & equipment', 'asset', 'debit', '1500', 3, 1, null, 21],
        ['1590', 'Accumulated depreciation', 'asset', 'credit', '1500', 3, 1, null, 22],
        ['2000', 'Liabilities', 'liability', 'credit', null, 1, 0, null, 30],
        ['2010', 'Due to NHQ (census)', 'liability', 'credit', '2000', 2, 1, 'due_to_nhq', 31],
        ['2110', 'Due to creditors (staff)', 'liability', 'credit', '2000', 2, 1, 'due_to_creditors', 32],
        ['2200', 'Accounts payable (suppliers)', 'liability', 'credit', '2000', 2, 1, null, 33],
        ['3000', 'Net assets', 'net_assets', 'credit', null, 1, 0, null, 40],
        ['3010', 'Unrestricted net assets', 'net_assets', 'credit', '3000', 2, 1, null, 41],
        ['3100', 'Shop net assets', 'net_assets', 'credit', '3000', 2, 1, null, 42],
        ['3200', 'Revaluation surplus', 'net_assets', 'credit', '3000', 2, 1, null, 43],
        ['4000', 'Income', 'income', 'credit', null, 1, 0, null, 50],
        ['4100', 'Donations', 'income', 'credit', '4000', 2, 1, null, 51],
        ['4150', 'Other deposits income', 'income', 'credit', '4000', 2, 1, null, 52],
        ['4180', 'Bank interest', 'income', 'credit', '4000', 2, 1, null, 53],
        ['4200', 'Shop sales', 'income', 'credit', '4000', 2, 1, null, 54],
        ['5000', 'Expenses', 'expense', 'debit', null, 1, 0, null, 60],
        ['5100', 'Bank charges', 'expense', 'debit', '5000', 2, 1, null, 61],
        ['5150', 'Programme expenses', 'expense', 'debit', '5000', 2, 1, null, 62],
        ['5200', 'Shop cost of goods sold', 'expense', 'debit', '5000', 2, 1, null, 63],
        ['5210', 'Shop operating expense', 'expense', 'debit', '5000', 2, 1, null, 64],
        ['5300', 'Depreciation expense', 'expense', 'debit', '5000', 2, 1, null, 65],
        ['5400', 'Purchase price variance', 'expense', 'debit', '5000', 2, 1, null, 66],
    ];
    foreach ($rows as $r) {
        $parentSql = $r[4] === null ? 'NULL' : '\'' . $conn->real_escape_string((string) $r[4]) . '\'';
        $mapsSql = $r[7] === null ? 'NULL' : '\'' . $conn->real_escape_string((string) $r[7]) . '\'';
        $sql = 'INSERT IGNORE INTO finance_coa_account
            (code, name, type, normal_balance, parent_code, level, is_postable, maps_ops_code, sort_order)
            VALUES (
            \'' . $conn->real_escape_string($r[0]) . '\',
            \'' . $conn->real_escape_string($r[1]) . '\',
            \'' . $conn->real_escape_string($r[2]) . '\',
            \'' . $conn->real_escape_string($r[3]) . '\',
            ' . $parentSql . ',
            ' . (int) $r[5] . ',
            ' . (int) $r[6] . ',
            ' . $mapsSql . ',
            ' . (int) $r[8] . ')';
        @$conn->query($sql);
    }
}

function finance_coa_dual_write_enabled(mysqli $conn): bool
{
    return finance_setting($conn, 'finance_coa_dual_write', '1') === '1';
}

function finance_coa_is_system_of_record(mysqli $conn): bool
{
    return finance_setting($conn, 'finance_coa_system_of_record', '0') === '1';
}

function finance_coa_bridge_suppress(): void
{
    $GLOBALS['__finance_coa_bridge_depth'] = (int) ($GLOBALS['__finance_coa_bridge_depth'] ?? 0) + 1;
}

function finance_coa_bridge_resume(): void
{
    $d = (int) ($GLOBALS['__finance_coa_bridge_depth'] ?? 0);
    $GLOBALS['__finance_coa_bridge_depth'] = max(0, $d - 1);
}

function finance_coa_bridge_suppressed(): bool
{
    return (int) ($GLOBALS['__finance_coa_bridge_depth'] ?? 0) > 0;
}

/** Human-readable descriptions for seeded COA codes (docs + UI). */
function finance_coa_descriptions(): array
{
    return [
        '1000' => 'Top-level asset header.',
        '1000-A' => 'Groups cash, bank, inventory, GIT, and clearing.',
        '1010' => 'District till / undeposited cash from invoices, credit notes, and cash draws.',
        '1050' => 'Scout Shop till cash from POS cash tenders and drawer float.',
        '1110' => 'District scout bank account (deposits, draws, charges, interest, bank vouchers).',
        '1120' => 'Fixed deposits held at the bank. Each certificate has its own postable account under this heading.',
        '1150' => 'Shop bank / safe deposits and shop-bank POS tenders.',
        '1200' => 'Non-shop consumable stock held for programme use.',
        '1250' => 'Merchandise stock for Scout Shop sales (COGS credits this).',
        '1280' => 'Purchased goods shipped but not yet received (GIT).',
        '1290' => 'Temporary clearing between GRN and supplier invoice / AP.',
        '1500' => 'Header for property & equipment and contra depreciation.',
        '1510' => 'Cost of fixed assets (purchase / capitalise from PO).',
        '1590' => 'Contra-asset; credited by periodic depreciation runs.',
        '2000' => 'Top-level liability header.',
        '2010' => 'Custodial census collections held for remittance to NHQ.',
        '2110' => 'Staff personal cash advances (credit notes) awaiting settlement.',
        '2200' => 'Amounts owed to trade suppliers after matched invoices are posted.',
        '3000' => 'Equity / fund balances header (non-profit).',
        '3010' => 'District unrestricted fund; opening plug and residual bridge counterpart.',
        '3100' => 'Shop ring-fenced fund / retained shop result.',
        '3200' => 'IFRS-style upward revaluation of eligible fixed assets.',
        '4000' => 'Income header.',
        '4100' => 'Donor / well-wisher receipts (non-census).',
        '4150' => 'Other cash deposits not classified as donation or census.',
        '4180' => 'Interest credited to the district bank.',
        '4200' => 'Scout Shop sales net of discounts.',
        '5000' => 'Expense header.',
        '5100' => 'Bank fees and service charges.',
        '5150' => 'General district / programme spending.',
        '5200' => 'Cost of items sold in the Scout Shop (qty × unit cost).',
        '5210' => 'Non-COGS shop costs (e.g. delivery fees booked as expense).',
        '5300' => 'Periodic depreciation of fixed assets.',
        '5400' => 'Difference when supplier invoice cost ≠ GRN / PO cost.',
    ];
}

function finance_coa_description_for(string $code): string
{
    $map = finance_coa_descriptions();
    return $map[$code] ?? '';
}

function finance_coa_list(mysqli $conn, bool $postableOnly = false): array
{
    ensure_finance_coa_schema($conn);
    $sql = 'SELECT * FROM finance_coa_account WHERE is_active = 1';
    if ($postableOnly) {
        $sql .= ' AND is_postable = 1';
    }
    $sql .= ' ORDER BY sort_order ASC, code ASC';
    $rows = [];
    $res = @$conn->query($sql);
    while ($res && ($row = $res->fetch_assoc())) {
        $row['description'] = finance_coa_description_for((string) $row['code']);
        $rows[] = $row;
    }
    if ($res) {
        $res->free();
    }
    return $rows;
}

function finance_coa_code_for_ops(mysqli $conn, string $opsCode): ?string
{
    ensure_finance_coa_schema($conn);
    $stmt = $conn->prepare('SELECT code FROM finance_coa_account WHERE maps_ops_code = ? AND is_active = 1 LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $opsCode);
    $stmt->execute();
    $stmt->bind_result($code);
    $ok = $stmt->fetch();
    $stmt->close();
    return $ok ? (string) $code : null;
}

/**
 * Post a balanced journal. $lines = list of [coa_code, debit, credit, line_memo?]
 * @return array{ok:bool,id?:int,journal_no?:string,error?:string}
 */
function finance_journal_post(
    mysqli $conn,
    string $date,
    string $source,
    string $memo,
    array $lines,
    ?string $refType = null,
    ?int $refId = null
): array {
    ensure_finance_coa_schema($conn);
    if (!valid_date($date)) {
        return ['ok' => false, 'error' => 'Invalid journal date.'];
    }
    $debit = 0.0;
    $credit = 0.0;
    $clean = [];
    foreach ($lines as $ln) {
        $code = trim((string) ($ln['coa_code'] ?? $ln[0] ?? ''));
        $d = round((float) ($ln['debit'] ?? $ln[1] ?? 0), 2);
        $c = round((float) ($ln['credit'] ?? $ln[2] ?? 0), 2);
        $m = substr(trim((string) ($ln['line_memo'] ?? $ln[3] ?? '')), 0, 255);
        if ($code === '' || ($d <= 0 && $c <= 0)) {
            continue;
        }
        if ($d > 0 && $c > 0) {
            return ['ok' => false, 'error' => 'A journal line cannot have both debit and credit.'];
        }
        $debit += $d;
        $credit += $c;
        $clean[] = ['coa_code' => $code, 'debit' => $d, 'credit' => $c, 'line_memo' => $m];
    }
    if (count($clean) < 2) {
        return ['ok' => false, 'error' => 'Journal needs at least two lines.'];
    }
    if (abs($debit - $credit) >= 0.01) {
        return ['ok' => false, 'error' => 'Journal is not balanced (Dr ' . finance_lkr($debit) . ' vs Cr ' . finance_lkr($credit) . ').'];
    }

    $fy = finance_fy_label_for_date($conn, $date);
    finance_ensure_fy($conn, $fy);
    $journalNo = finance_next_doc_no($conn, 'KS-JE', 'finance_journal', 'journal_no');
    $by = function_exists('finance_actor') ? finance_actor() : current_username();
    $source = substr(preg_replace('/[^a-z0-9_]/i', '', $source) ?: 'manual', 0, 40);
    $memo = substr(trim($memo), 0, 255);
    $refTypeSql = ($refType !== null && $refType !== '') ? '\'' . $conn->real_escape_string($refType) . '\'' : 'NULL';
    $refIdSql = ($refId !== null && $refId > 0) ? (string) (int) $refId : 'NULL';

    // Avoid nested transactions when callers (GRN / shop sale) already hold a txn.
    $ownTx = empty($GLOBALS['__finance_coa_in_outer_tx']);
    try {
        if ($ownTx) {
            $conn->begin_transaction();
        }
        $sql = 'INSERT INTO finance_journal (journal_no, journal_date, fy_label, source, ref_type, ref_id, memo, status, posted_by) VALUES ('
            . '\'' . $conn->real_escape_string($journalNo) . '\','
            . '\'' . $conn->real_escape_string($date) . '\','
            . '\'' . $conn->real_escape_string($fy) . '\','
            . '\'' . $conn->real_escape_string($source) . '\','
            . $refTypeSql . ','
            . $refIdSql . ','
            . '\'' . $conn->real_escape_string($memo) . '\',\'posted\','
            . '\'' . $conn->real_escape_string($by) . '\')';
        if (!$conn->query($sql)) {
            throw new RuntimeException('Could not insert journal.');
        }
        $jid = (int) $conn->insert_id;
        $ls = $conn->prepare('INSERT INTO finance_journal_line (journal_id, coa_code, debit, credit, line_memo) VALUES (?,?,?,?,?)');
        if (!$ls) {
            throw new RuntimeException('Could not prepare journal lines.');
        }
        foreach ($clean as $ln) {
            $ls->bind_param('isdds', $jid, $ln['coa_code'], $ln['debit'], $ln['credit'], $ln['line_memo']);
            if (!$ls->execute()) {
                throw new RuntimeException('Could not insert journal line.');
            }
        }
        $ls->close();
        if ($ownTx) {
            $conn->commit();
        }
        finance_audit($conn, 'journal.post', 'journal', $jid, [
            'journal_no' => $journalNo,
            'source' => $source,
            'debit' => $debit,
            'credit' => $credit,
        ]);
        return ['ok' => true, 'id' => $jid, 'journal_no' => $journalNo];
    } catch (Throwable $e) {
        if ($ownTx) {
            $conn->rollback();
        }
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

function finance_coa_outer_tx_begin(): void
{
    $GLOBALS['__finance_coa_in_outer_tx'] = (int) ($GLOBALS['__finance_coa_in_outer_tx'] ?? 0) + 1;
}

function finance_coa_outer_tx_end(): void
{
    $d = (int) ($GLOBALS['__finance_coa_in_outer_tx'] ?? 0);
    $GLOBALS['__finance_coa_in_outer_tx'] = max(0, $d - 1);
}

function finance_journal_reverse(mysqli $conn, int $journalId, string $date, string $memo = ''): array
{
    ensure_finance_coa_schema($conn);
    $stmt = $conn->prepare("SELECT * FROM finance_journal WHERE id = ? AND status = 'posted' LIMIT 1");
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Journal not found.'];
    }
    $stmt->bind_param('i', $journalId);
    $stmt->execute();
    $res = $stmt->get_result();
    $j = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$j) {
        return ['ok' => false, 'error' => 'Journal not found or already reversed.'];
    }
    $lines = [];
    $lr = @$conn->query('SELECT * FROM finance_journal_line WHERE journal_id = ' . (int) $journalId);
    while ($lr && ($row = $lr->fetch_assoc())) {
        $lines[] = [
            'coa_code' => $row['coa_code'],
            'debit' => (float) $row['credit'],
            'credit' => (float) $row['debit'],
            'line_memo' => 'Reversal: ' . ($row['line_memo'] ?? ''),
        ];
    }
    if ($lr) {
        $lr->free();
    }
    $memo = $memo !== '' ? $memo : ('Reversal of ' . $j['journal_no']);
    $post = finance_journal_post($conn, $date, 'reversal', $memo, $lines, 'journal', $journalId);
    if (empty($post['ok'])) {
        return $post;
    }
    $revId = (int) $post['id'];
    $conn->query('UPDATE finance_journal SET status = \'reversed\', reverses_journal_id = ' . $revId . ' WHERE id = ' . (int) $journalId);
    $conn->query('UPDATE finance_journal SET reverses_journal_id = ' . (int) $journalId . ' WHERE id = ' . $revId);
    return $post;
}

/**
 * Bridge a single ops ledger post into a balanced journal (plug vs counter COA).
 * Skipped when bridge is suppressed (paired ops call bridge_pair instead).
 */
function finance_coa_bridge_ops_entry(
    mysqli $conn,
    string $opsAccount,
    string $direction,
    float $amount,
    string $entryType,
    string $description,
    string $entryDate,
    ?string $refType,
    ?int $refId
): void {
    if (!finance_coa_dual_write_enabled($conn) || finance_coa_bridge_suppressed() || $amount <= 0.009) {
        return;
    }
    $coa = finance_coa_code_for_ops($conn, $opsAccount);
    if ($coa === null) {
        return;
    }

    $counterMap = [
        'bank_charge' => '5100',
        'bank_interest' => '4180',
        'donation' => '4100',
        'census_collection' => '2010',
        'payment' => '5150',
        'expense' => '5150',
    ];
    $counter = $counterMap[$entryType] ?? '3010';

    $asset = $opsAccount === 'cash_on_hand' || $opsAccount === 'bank' || str_starts_with($opsAccount, 'bank_');
    $liab = in_array($opsAccount, ['due_to_nhq', 'due_to_creditors'], true);

    if ($asset) {
        $drCode = $direction === 'in' ? $coa : $counter;
        $crCode = $direction === 'in' ? $counter : $coa;
    } elseif ($liab) {
        // liability increase (in) = credit; decrease (out) = debit
        $drCode = $direction === 'out' ? $coa : $counter;
        $crCode = $direction === 'out' ? $counter : $coa;
    } else {
        $drCode = $direction === 'in' ? $coa : $counter;
        $crCode = $direction === 'in' ? $counter : $coa;
    }

    finance_journal_post($conn, $entryDate, 'bridge', $description, [
        ['coa_code' => $drCode, 'debit' => $amount, 'credit' => 0, 'line_memo' => $entryType],
        ['coa_code' => $crCode, 'debit' => 0, 'credit' => $amount, 'line_memo' => $entryType],
    ], $refType, $refId);
}

/** Post a balanced two-line bridge journal (preferred dual-write path for paired ops). */
function finance_coa_bridge_pair(
    mysqli $conn,
    string $date,
    string $debitCoa,
    string $creditCoa,
    float $amount,
    string $memo,
    string $source = 'bridge',
    ?string $refType = null,
    ?int $refId = null
): void {
    if (!finance_coa_dual_write_enabled($conn) || $amount <= 0.009) {
        return;
    }
    finance_journal_post($conn, $date, $source, $memo, [
        ['coa_code' => $debitCoa, 'debit' => $amount, 'credit' => 0],
        ['coa_code' => $creditCoa, 'debit' => 0, 'credit' => $amount],
    ], $refType, $refId);
}

function finance_coa_trial_balance(mysqli $conn, string $asAt): array
{
    ensure_finance_coa_schema($conn);
    $rows = [];
    $sql = "SELECT a.code, a.name, a.type, a.normal_balance,
              COALESCE(SUM(CASE WHEN j.status = 'posted' AND j.journal_date <= ? THEN l.debit ELSE 0 END),0) AS debit,
              COALESCE(SUM(CASE WHEN j.status = 'posted' AND j.journal_date <= ? THEN l.credit ELSE 0 END),0) AS credit
            FROM finance_coa_account a
            LEFT JOIN finance_journal_line l ON l.coa_code = a.code
            LEFT JOIN finance_journal j ON j.id = l.journal_id
            WHERE a.is_postable = 1 AND a.is_active = 1
            GROUP BY a.code, a.name, a.type, a.normal_balance, a.sort_order
            ORDER BY a.sort_order, a.code";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('ss', $asAt, $asAt);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && ($r = $res->fetch_assoc())) {
            $d = round((float) $r['debit'], 2);
            $c = round((float) $r['credit'], 2);
            $r['debit'] = $d;
            $r['credit'] = $c;
            $r['balance'] = round($d - $c, 2);
            $rows[] = $r;
        }
        $stmt->close();
    }
    return $rows;
}

function finance_coa_seed_openings_from_ops(mysqli $conn, string $date, bool $apply = false): array
{
    ensure_finance_coa_schema($conn);
    $map = [
        'cash_on_hand' => '1010',
        'bank' => '1110',
        'due_to_nhq' => '2010',
        'due_to_creditors' => '2110',
    ];
    $preview = [];
    $lines = [];
    $net = 0.0;
    foreach ($map as $ops => $coa) {
        $bal = finance_account_balance($conn, $ops);
        $preview[] = ['ops' => $ops, 'coa' => $coa, 'balance' => $bal];
        if (abs($bal) < 0.009) {
            continue;
        }
        if (in_array($ops, ['cash_on_hand', 'bank'], true)) {
            if ($bal > 0) {
                $lines[] = ['coa_code' => $coa, 'debit' => $bal, 'credit' => 0];
                $net += $bal;
            } else {
                $lines[] = ['coa_code' => $coa, 'debit' => 0, 'credit' => abs($bal)];
                $net -= abs($bal);
            }
        } else {
            if ($bal > 0) {
                $lines[] = ['coa_code' => $coa, 'debit' => 0, 'credit' => $bal];
                $net -= $bal;
            } else {
                $lines[] = ['coa_code' => $coa, 'debit' => abs($bal), 'credit' => 0];
                $net += abs($bal);
            }
        }
    }
    if (abs($net) >= 0.01) {
        if ($net > 0) {
            $lines[] = ['coa_code' => '3010', 'debit' => 0, 'credit' => $net];
        } else {
            $lines[] = ['coa_code' => '3010', 'debit' => abs($net), 'credit' => 0];
        }
    }
    $result = ['ok' => true, 'preview' => $preview, 'lines' => $lines, 'applied' => false];
    if ($apply && $lines) {
        $post = finance_journal_post($conn, $date, 'opening', 'Opening balances from ops accounts', $lines, 'opening', null);
        $result['applied'] = !empty($post['ok']);
        $result['journal'] = $post;
        if (empty($post['ok'])) {
            $result['ok'] = false;
            $result['error'] = $post['error'] ?? 'Opening journal failed.';
        }
    }
    return $result;
}

function finance_report_log_write(mysqli $conn, string $module, string $reportKey, array $params, string $format = 'screen'): void
{
    ensure_finance_coa_schema($conn);
    $by = function_exists('finance_actor') ? finance_actor() : current_username();
    $json = json_encode($params, JSON_UNESCAPED_UNICODE);
    $stmt = $conn->prepare('INSERT INTO finance_report_log (module, report_key, params_json, format, generated_by) VALUES (?,?,?,?,?)');
    if ($stmt) {
        $stmt->bind_param('sssss', $module, $reportKey, $json, $format, $by);
        $stmt->execute();
        $stmt->close();
    }
}

function shop_report_log_write(mysqli $conn, string $reportKey, array $params, string $format = 'screen'): void
{
    finance_report_log_write($conn, 'shop', $reportKey, $params, $format);
}
