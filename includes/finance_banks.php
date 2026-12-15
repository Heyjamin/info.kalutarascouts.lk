<?php
/**
 * District and shop bank accounts, including fixed deposits.
 * The original district current account keeps ops code "bank" and chart code 1110.
 */

function ensure_finance_bank_accounts(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    @$conn->query(
        "CREATE TABLE IF NOT EXISTS `finance_bank_account` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `scope` ENUM('district','shop') NOT NULL DEFAULT 'district',
          `account_kind` ENUM('current','savings','fixed_deposit') NOT NULL DEFAULT 'current',
          `display_name` VARCHAR(120) NOT NULL DEFAULT '',
          `bank_name` VARCHAR(120) NOT NULL DEFAULT '',
          `branch_name` VARCHAR(120) NOT NULL DEFAULT '',
          `account_name` VARCHAR(150) NOT NULL DEFAULT '',
          `account_number` VARCHAR(80) NOT NULL DEFAULT '',
          `notes` VARCHAR(255) NOT NULL DEFAULT '',
          `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
          `is_active` TINYINT(1) NOT NULL DEFAULT 1,
          `ops_code` VARCHAR(40) NULL,
          `coa_code` VARCHAR(20) NOT NULL DEFAULT '',
          `fd_start` DATE NULL,
          `fd_maturity` DATE NULL,
          `fd_rate` DECIMAL(8,4) NULL,
          `fd_reference` VARCHAR(80) NOT NULL DEFAULT '',
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_fba_scope` (`scope`,`is_active`),
          KEY `idx_fba_ops` (`ops_code`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    foreach ([
        ['finance_ledger_entry', 'bank_account_id', 'INT UNSIGNED NULL DEFAULT NULL AFTER `account_code`'],
        ['finance_bank_transfer', 'bank_account_id', 'INT UNSIGNED NULL DEFAULT NULL AFTER `transfer_kind`'],
        ['finance_bank_transfer', 'counter_bank_account_id', 'INT UNSIGNED NULL DEFAULT NULL AFTER `bank_account_id`'],
        ['finance_withdrawal', 'bank_account_id', 'INT UNSIGNED NULL DEFAULT NULL AFTER `pay_from`'],
        ['finance_bank_reconciliation', 'bank_account_id', 'INT UNSIGNED NULL DEFAULT NULL AFTER `id`'],
        ['finance_cheque_book', 'bank_account_id', 'INT UNSIGNED NULL DEFAULT NULL AFTER `bank_account_label`'],
        ['finance_bank_import', 'bank_account_id', 'INT UNSIGNED NULL DEFAULT NULL AFTER `account_label`'],
    ] as [$table, $column, $definition]) {
        if (table_exists($conn, $table) && !column_exists($conn, $table, $column)) {
            if ($conn->query('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition)) {
                column_exists($conn, $table, $column, true);
            }
        }
    }

    @$conn->query("ALTER TABLE `finance_ledger_entry` MODIFY `entry_type` ENUM(
        'invoice_receipt','bank_deposit','bank_withdrawal','nhq_payment','opening','reversal','adjustment',
        'cash_draw','cash_payment','staff_credit','staff_credit_settle','bank_charge','bank_interest','account_transfer'
    ) NOT NULL");
    if (table_exists($conn, 'finance_bank_transfer')) {
        @$conn->query("ALTER TABLE `finance_bank_transfer` MODIFY `transfer_kind` ENUM(
            'deposit','cash_draw','bank_charge','bank_interest','account_transfer','opening'
        ) NOT NULL DEFAULT 'deposit'");
    }

    if (function_exists('ensure_finance_coa_schema')) {
        ensure_finance_coa_schema($conn);
    }
    finance_bank_seed_fd_heading($conn);

    $primary = finance_bank_primary($conn);
    if ($primary === null) {
        $bankName = finance_setting($conn, 'finance_bank_name', '');
        $branch = finance_setting($conn, 'finance_bank_branch', '');
        $accName = finance_setting($conn, 'finance_bank_account_name', 'Kalutara District Scout Association');
        $accNo = finance_setting($conn, 'finance_bank_account_no', '');
        $notes = finance_setting($conn, 'finance_bank_notes', '');
        $display = $bankName !== '' ? $bankName : 'District bank';
        $stmt = $conn->prepare(
            'INSERT INTO finance_bank_account
            (scope, account_kind, display_name, bank_name, branch_name, account_name, account_number, notes, is_primary, is_active, ops_code, coa_code)
            VALUES (\'district\',\'current\',?,?,?,?,?,?,1,1,\'bank\',\'1110\')'
        );
        if ($stmt) {
            $stmt->bind_param('ssssss', $display, $bankName, $branch, $accName, $accNo, $notes);
            $stmt->execute();
            $stmt->close();
        }
        $primary = finance_bank_primary($conn);
    }

    $shop = finance_bank_shop($conn);
    if ($shop === null) {
        @$conn->query(
            "INSERT INTO finance_bank_account
            (scope, account_kind, display_name, account_name, is_primary, is_active, ops_code, coa_code)
            VALUES ('shop','current','Scout Shop bank','Scout Shop',0,1,NULL,'1150')"
        );
        $shop = finance_bank_shop($conn);
    }

    $primaryId = (int) ($primary['id'] ?? 0);
    $shopId = (int) ($shop['id'] ?? 0);
    if ($primaryId > 0) {
        if (column_exists($conn, 'finance_ledger_entry', 'bank_account_id')) {
            $conn->query(
                'UPDATE finance_ledger_entry SET bank_account_id = ' . $primaryId
                . ' WHERE account_code = \'bank\' AND (bank_account_id IS NULL OR bank_account_id = 0)'
            );
        }
        if (column_exists($conn, 'finance_bank_transfer', 'bank_account_id')) {
            $conn->query(
                'UPDATE finance_bank_transfer SET bank_account_id = ' . $primaryId
                . ' WHERE bank_account_id IS NULL OR bank_account_id = 0'
            );
        }
        if (column_exists($conn, 'finance_withdrawal', 'bank_account_id')) {
            $conn->query(
                'UPDATE finance_withdrawal SET bank_account_id = ' . $primaryId
                . ' WHERE pay_from = \'bank\' AND (bank_account_id IS NULL OR bank_account_id = 0)'
            );
        }
        if (column_exists($conn, 'finance_bank_reconciliation', 'bank_account_id')) {
            $conn->query(
                'UPDATE finance_bank_reconciliation SET bank_account_id = ' . $primaryId
                . ' WHERE bank_account_id IS NULL OR bank_account_id = 0'
            );
        }
        if (table_exists($conn, 'finance_cheque_book') && column_exists($conn, 'finance_cheque_book', 'bank_account_id')) {
            $conn->query(
                'UPDATE finance_cheque_book SET bank_account_id = ' . $primaryId
                . ' WHERE scope = \'district\' AND (bank_account_id IS NULL OR bank_account_id = 0)'
            );
        }
        if (table_exists($conn, 'finance_bank_import') && column_exists($conn, 'finance_bank_import', 'bank_account_id')) {
            $conn->query(
                'UPDATE finance_bank_import SET bank_account_id = ' . $primaryId
                . ' WHERE bank_account_id IS NULL OR bank_account_id = 0'
            );
        }
    }
    if ($shopId > 0 && table_exists($conn, 'finance_cheque_book') && column_exists($conn, 'finance_cheque_book', 'bank_account_id')) {
        $conn->query(
            'UPDATE finance_cheque_book SET bank_account_id = ' . $shopId
            . ' WHERE scope = \'shop\' AND (bank_account_id IS NULL OR bank_account_id = 0)'
        );
    }

    if (table_exists($conn, 'finance_bank_reconciliation') && column_exists($conn, 'finance_bank_reconciliation', 'bank_account_id')) {
        $hasNew = false;
        $idx = @$conn->query("SHOW INDEX FROM finance_bank_reconciliation WHERE Key_name = 'uq_fbr_account_period'");
        if ($idx && $idx->num_rows > 0) {
            $hasNew = true;
        }
        if ($idx) {
            $idx->free();
        }
        if (!$hasNew) {
            $old = @$conn->query("SHOW INDEX FROM finance_bank_reconciliation WHERE Key_name = 'uq_fbr_period'");
            if ($old && $old->num_rows > 0) {
                @$conn->query('ALTER TABLE finance_bank_reconciliation DROP INDEX `uq_fbr_period`');
            }
            if ($old) {
                $old->free();
            }
            @$conn->query(
                'ALTER TABLE finance_bank_reconciliation ADD UNIQUE KEY `uq_fbr_account_period` (`bank_account_id`, `period_year`, `period_month`)'
            );
        }
    }
}

function finance_bank_seed_fd_heading(mysqli $conn): void
{
    if (!table_exists($conn, 'finance_coa_account')) {
        return;
    }
    @$conn->query(
        "INSERT IGNORE INTO finance_coa_account
        (code, name, type, normal_balance, parent_code, level, is_postable, maps_ops_code, sort_order, is_active)
        VALUES ('1120','Fixed deposits','asset','debit','1000-A',2,0,NULL,14,1)"
    );
}

/** @return list<array<string,mixed>> */
function finance_bank_accounts(mysqli $conn, ?string $scope = 'district', bool $activeOnly = true): array
{
    ensure_finance_bank_accounts($conn);
    $sql = 'SELECT * FROM finance_bank_account WHERE 1=1';
    $types = '';
    $params = [];
    if ($scope === 'district' || $scope === 'shop') {
        $sql .= ' AND scope = ?';
        $types .= 's';
        $params[] = $scope;
    }
    if ($activeOnly) {
        $sql .= ' AND is_active = 1';
    }
    $sql .= ' ORDER BY is_primary DESC, account_kind ASC, bank_name ASC, id ASC';
    $rows = [];
    if ($types !== '') {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param($types, ...$params);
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

function finance_bank_get(mysqli $conn, int $id): ?array
{
    ensure_finance_bank_accounts($conn);
    if ($id <= 0) {
        return null;
    }
    $stmt = $conn->prepare('SELECT * FROM finance_bank_account WHERE id = ? LIMIT 1');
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

function finance_bank_primary(mysqli $conn): ?array
{
    ensure_finance_bank_accounts($conn);
    $res = @$conn->query(
        "SELECT * FROM finance_bank_account WHERE scope = 'district' AND is_primary = 1 ORDER BY id ASC LIMIT 1"
    );
    $row = $res ? $res->fetch_assoc() : null;
    if ($res) {
        $res->free();
    }
    if ($row) {
        return $row;
    }
    $res = @$conn->query(
        "SELECT * FROM finance_bank_account WHERE scope = 'district' AND account_kind IN ('current','savings') AND is_active = 1 ORDER BY id ASC LIMIT 1"
    );
    $row = $res ? $res->fetch_assoc() : null;
    if ($res) {
        $res->free();
    }
    return $row ?: null;
}

function finance_bank_shop(mysqli $conn): ?array
{
    ensure_finance_bank_accounts($conn);
    $res = @$conn->query(
        "SELECT * FROM finance_bank_account WHERE scope = 'shop' AND is_active = 1 ORDER BY id ASC LIMIT 1"
    );
    $row = $res ? $res->fetch_assoc() : null;
    if ($res) {
        $res->free();
    }
    return $row ?: null;
}

function finance_bank_primary_ops(mysqli $conn): string
{
    $primary = finance_bank_primary($conn);
    $ops = trim((string) ($primary['ops_code'] ?? ''));
    return $ops !== '' ? $ops : 'bank';
}

function finance_bank_id_for_ops(mysqli $conn, string $opsCode): int
{
    ensure_finance_bank_accounts($conn);
    $opsCode = trim($opsCode);
    if ($opsCode === '') {
        return 0;
    }
    $stmt = $conn->prepare('SELECT id FROM finance_bank_account WHERE ops_code = ? LIMIT 1');
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('s', $opsCode);
    $stmt->execute();
    $stmt->bind_result($id);
    $ok = $stmt->fetch();
    $stmt->close();
    return $ok ? (int) $id : 0;
}

function finance_bank_kind_label(string $kind): string
{
    return match ($kind) {
        'savings' => 'Savings',
        'fixed_deposit' => 'Fixed deposit',
        default => 'Current',
    };
}

function finance_bank_label(array $row): string
{
    $bank = trim((string) ($row['bank_name'] ?? ''));
    $no = trim((string) ($row['account_number'] ?? ''));
    $display = trim((string) ($row['display_name'] ?? ''));
    $base = $bank !== '' ? $bank : ($display !== '' ? $display : 'Bank account');
    if ($no !== '') {
        $base .= ' ' . $no;
    }
    return $base;
}

function finance_bank_is_spendable(array $row): bool
{
    return ($row['scope'] ?? '') === 'district'
        && (int) ($row['is_active'] ?? 0) === 1
        && in_array((string) ($row['account_kind'] ?? ''), ['current', 'savings'], true)
        && trim((string) ($row['ops_code'] ?? '')) !== '';
}

function finance_bank_balance_of(mysqli $conn, array $row): float
{
    $ops = trim((string) ($row['ops_code'] ?? ''));
    if ($ops === '') {
        $coa = trim((string) ($row['coa_code'] ?? ''));
        return $coa !== '' ? finance_coa_signed_balance($conn, $coa, date('Y-m-d'), false) : 0.0;
    }
    return finance_account_balance($conn, $ops);
}

/**
 * @return array{ok:bool,error?:string,account?:array<string,mixed>}
 */
function finance_bank_resolve(mysqli $conn, int $id, bool $spendableOnly): array
{
    if ($id <= 0) {
        $primary = finance_bank_primary($conn);
        if (!$primary) {
            return ['ok' => false, 'error' => 'No primary bank account is configured.'];
        }
        $id = (int) $primary['id'];
    }
    $account = finance_bank_get($conn, $id);
    if (!$account || ($account['scope'] ?? '') !== 'district' || (int) ($account['is_active'] ?? 0) !== 1) {
        return ['ok' => false, 'error' => 'Choose an active district bank account.'];
    }
    if (trim((string) ($account['ops_code'] ?? '')) === '') {
        return ['ok' => false, 'error' => 'This bank account is not linked to the district ledger.'];
    }
    if ($spendableOnly && !finance_bank_is_spendable($account)) {
        return ['ok' => false, 'error' => 'A fixed deposit cannot be used for this movement. Transfer it back to a current account first.'];
    }
    return ['ok' => true, 'account' => $account];
}

function finance_bank_sync_primary_settings(mysqli $conn, ?array $row = null): void
{
    $row = $row ?? finance_bank_primary($conn);
    if (!$row) {
        return;
    }
    $by = function_exists('finance_actor') ? finance_actor() : 'system';
    finance_setting_set($conn, 'finance_bank_name', (string) ($row['bank_name'] ?? ''), $by, true);
    finance_setting_set($conn, 'finance_bank_branch', (string) ($row['branch_name'] ?? ''), $by, true);
    finance_setting_set($conn, 'finance_bank_account_name', (string) ($row['account_name'] ?? ''), $by, true);
    finance_setting_set($conn, 'finance_bank_account_no', (string) ($row['account_number'] ?? ''), $by, true);
    finance_setting_set($conn, 'finance_bank_notes', (string) ($row['notes'] ?? ''), $by, true);
}

function finance_bank_apply_settings_to_primary(mysqli $conn): void
{
    $primary = finance_bank_primary($conn);
    if (!$primary) {
        return;
    }
    $id = (int) $primary['id'];
    $bankName = finance_setting($conn, 'finance_bank_name', '');
    $branch = finance_setting($conn, 'finance_bank_branch', '');
    $accName = finance_setting($conn, 'finance_bank_account_name', '');
    $accNo = finance_setting($conn, 'finance_bank_account_no', '');
    $notes = finance_setting($conn, 'finance_bank_notes', '');
    $display = $bankName !== '' ? $bankName : (string) ($primary['display_name'] ?? 'District bank');
    $stmt = $conn->prepare(
        'UPDATE finance_bank_account
         SET display_name = ?, bank_name = ?, branch_name = ?, account_name = ?, account_number = ?, notes = ?
         WHERE id = ?'
    );
    if ($stmt) {
        $stmt->bind_param('ssssssi', $display, $bankName, $branch, $accName, $accNo, $notes, $id);
        $stmt->execute();
        $stmt->close();
    }
}

function finance_bank_next_coa(mysqli $conn, string $kind): string
{
    $min = $kind === 'fixed_deposit' ? 1121 : 1160;
    $max = $kind === 'fixed_deposit' ? 1149 : 1199;
    $used = [];
    $res = @$conn->query('SELECT coa_code FROM finance_bank_account');
    while ($res && ($row = $res->fetch_assoc())) {
        $used[(string) $row['coa_code']] = true;
    }
    if ($res) {
        $res->free();
    }
    if (table_exists($conn, 'finance_coa_account')) {
        $res = @$conn->query('SELECT code FROM finance_coa_account');
        while ($res && ($row = $res->fetch_assoc())) {
            $used[(string) $row['code']] = true;
        }
        if ($res) {
            $res->free();
        }
    }
    for ($n = $min; $n <= $max; $n++) {
        $code = (string) $n;
        if (!isset($used[$code])) {
            return $code;
        }
    }
    return '';
}

function finance_bank_insert_coa(mysqli $conn, string $code, string $name, string $opsCode, string $kind): void
{
    if (!table_exists($conn, 'finance_coa_account') || $code === '') {
        return;
    }
    $parent = $kind === 'fixed_deposit' ? '1120' : '1000-A';
    $parentSql = '\'' . $conn->real_escape_string($parent) . '\'';
    $check = @$conn->query("SELECT code FROM finance_coa_account WHERE code = '1120' LIMIT 1");
    if ($kind === 'fixed_deposit' && (!$check || $check->num_rows === 0)) {
        $parentSql = "'1000-A'";
    }
    if ($check) {
        $check->free();
    }
    $sort = (int) $code;
    $sql = 'INSERT IGNORE INTO finance_coa_account
        (code, name, type, normal_balance, parent_code, level, is_postable, maps_ops_code, sort_order, is_active)
        VALUES (\''
        . $conn->real_escape_string($code) . '\',\''
        . $conn->real_escape_string(mb_substr($name, 0, 160)) . '\',\'asset\',\'debit\','
        . $parentSql . ',3,1,\''
        . $conn->real_escape_string($opsCode) . '\','
        . $sort . ',1)';
    @$conn->query($sql);
}

/**
 * @param array<string,mixed> $fields
 * @return array{ok:bool,error?:string,id?:int}
 */
function finance_bank_create(mysqli $conn, array $fields, float $opening = 0.0, string $openingDate = ''): array
{
    ensure_finance_bank_accounts($conn);
    $scope = ($fields['scope'] ?? '') === 'shop' ? 'shop' : 'district';
    $kind = (string) ($fields['account_kind'] ?? 'current');
    if (!in_array($kind, ['current', 'savings', 'fixed_deposit'], true)) {
        return ['ok' => false, 'error' => 'Choose current, savings, or fixed deposit.'];
    }
    if ($scope === 'shop') {
        return ['ok' => false, 'error' => 'The shop bank account is already on the shop books. Edit it from Shop Accounts.'];
    }
    $bankName = mb_substr(trim((string) ($fields['bank_name'] ?? '')), 0, 120);
    $branch = mb_substr(trim((string) ($fields['branch_name'] ?? '')), 0, 120);
    $accName = mb_substr(trim((string) ($fields['account_name'] ?? '')), 0, 150);
    $accNo = mb_substr(trim((string) ($fields['account_number'] ?? '')), 0, 80);
    $notes = mb_substr(trim((string) ($fields['notes'] ?? '')), 0, 255);
    $fdRef = mb_substr(trim((string) ($fields['fd_reference'] ?? '')), 0, 80);
    $fdStart = trim((string) ($fields['fd_start'] ?? ''));
    $fdMaturity = trim((string) ($fields['fd_maturity'] ?? ''));
    $fdRate = $fields['fd_rate'] ?? null;
    if ($bankName === '' || $branch === '' || $accName === '' || $accNo === '') {
        return ['ok' => false, 'error' => 'Bank, branch, account name, and account number are required.'];
    }
    if ($kind === 'fixed_deposit') {
        if (!valid_date($fdStart) || !valid_date($fdMaturity)) {
            return ['ok' => false, 'error' => 'Enter the fixed deposit start and maturity dates.'];
        }
        if ($fdMaturity < $fdStart) {
            return ['ok' => false, 'error' => 'Maturity date must be on or after the start date.'];
        }
        if ($fdRef === '') {
            return ['ok' => false, 'error' => 'Enter the fixed deposit certificate or receipt number.'];
        }
    } else {
        $fdStart = '';
        $fdMaturity = '';
        $fdRate = null;
        $fdRef = '';
    }
    $opening = round($opening, 2);
    if ($opening < 0) {
        return ['ok' => false, 'error' => 'Opening balance cannot be negative.'];
    }
    if ($opening > 0.009 && !valid_date($openingDate)) {
        $openingDate = date('Y-m-d');
    }
    $coa = finance_bank_next_coa($conn, $kind);
    if ($coa === '') {
        return ['ok' => false, 'error' => 'No free chart code is left for another bank account.'];
    }
    $display = $bankName;
    $rateSql = ($fdRate === null || $fdRate === '') ? 'NULL' : (string) round((float) $fdRate, 4);
    $startSql = $fdStart !== '' ? '\'' . $conn->real_escape_string($fdStart) . '\'' : 'NULL';
    $matSql = $fdMaturity !== '' ? '\'' . $conn->real_escape_string($fdMaturity) . '\'' : 'NULL';
    $esc = static function (string $s) use ($conn): string {
        return $conn->real_escape_string($s);
    };
    $sql = 'INSERT INTO finance_bank_account
        (scope, account_kind, display_name, bank_name, branch_name, account_name, account_number, notes,
         is_primary, is_active, ops_code, coa_code, fd_start, fd_maturity, fd_rate, fd_reference)
        VALUES (\'district\',\'' . $esc($kind) . '\',\'' . $esc($display) . '\',\'' . $esc($bankName) . '\',\''
        . $esc($branch) . '\',\'' . $esc($accName) . '\',\'' . $esc($accNo) . '\',\'' . $esc($notes) . '\',0,1,\'\',\''
        . $esc($coa) . '\',' . $startSql . ',' . $matSql . ',' . $rateSql . ',\'' . $esc($fdRef) . '\')';
    if (!$conn->query($sql)) {
        return ['ok' => false, 'error' => 'Could not save the bank account.'];
    }
    $id = (int) $conn->insert_id;
    $ops = 'bank_' . $id;
    $conn->query('UPDATE finance_bank_account SET ops_code = \'' . $esc($ops) . '\' WHERE id = ' . $id);
    $accNameLedger = mb_substr($display . ($accNo !== '' ? ' ' . $accNo : ''), 0, 120);
    $ins = $conn->prepare('INSERT INTO finance_account (code, name, account_kind, current_balance, is_active) VALUES (?,?,\'asset\',0,1)');
    if ($ins) {
        $ins->bind_param('ss', $ops, $accNameLedger);
        $ins->execute();
        $ins->close();
    }
    finance_bank_insert_coa($conn, $coa, $accNameLedger, $ops, $kind);
    if ($opening > 0.009) {
        $open = finance_bank_post_opening($conn, $id, $opening, $openingDate, 'Opening balance');
        if (empty($open['ok'])) {
            return ['ok' => false, 'error' => $open['error'] ?? 'Account saved, but the opening balance could not be posted.', 'id' => $id];
        }
    }
    finance_audit($conn, 'bank.account.create', 'bank_account', $id, [
        'kind' => $kind,
        'bank' => $bankName,
        'number' => $accNo,
        'opening' => $opening,
    ]);
    return ['ok' => true, 'id' => $id];
}

/**
 * @return array{ok:bool,error?:string}
 */
function finance_bank_save_shop(mysqli $conn, array $fields): array
{
    $shop = finance_bank_shop($conn);
    if (!$shop) {
        return ['ok' => false, 'error' => 'Shop bank account is missing.'];
    }
    $bankName = mb_substr(trim((string) ($fields['bank_name'] ?? '')), 0, 120);
    $branch = mb_substr(trim((string) ($fields['branch_name'] ?? '')), 0, 120);
    $accName = mb_substr(trim((string) ($fields['account_name'] ?? '')), 0, 150);
    $accNo = mb_substr(trim((string) ($fields['account_number'] ?? '')), 0, 80);
    $notes = mb_substr(trim((string) ($fields['notes'] ?? '')), 0, 255);
    if ($bankName === '' || $accName === '' || $accNo === '') {
        return ['ok' => false, 'error' => 'Bank, account name, and account number are required.'];
    }
    $id = (int) $shop['id'];
    $display = $bankName;
    $stmt = $conn->prepare(
        'UPDATE finance_bank_account
         SET display_name = ?, bank_name = ?, branch_name = ?, account_name = ?, account_number = ?, notes = ?
         WHERE id = ? AND scope = \'shop\''
    );
    if (!$stmt) {
        return ['ok' => false, 'error' => 'Could not save the shop bank account.'];
    }
    $stmt->bind_param('ssssssi', $display, $bankName, $branch, $accName, $accNo, $notes, $id);
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
        return ['ok' => false, 'error' => 'Could not save the shop bank account.'];
    }
    finance_audit($conn, 'bank.shop.save', 'bank_account', $id, ['bank' => $bankName, 'number' => $accNo]);
    return ['ok' => true];
}

/**
 * @return array{ok:bool,error?:string}
 */
function finance_bank_set_primary(mysqli $conn, int $id): array
{
    $account = finance_bank_get($conn, $id);
    if (!$account || !finance_bank_is_spendable($account)) {
        return ['ok' => false, 'error' => 'Only an active district current or savings account can be the primary account.'];
    }
    $conn->query("UPDATE finance_bank_account SET is_primary = 0 WHERE scope = 'district'");
    $conn->query('UPDATE finance_bank_account SET is_primary = 1 WHERE id = ' . (int) $id);
    $fresh = finance_bank_get($conn, $id);
    finance_bank_sync_primary_settings($conn, $fresh);
    finance_audit($conn, 'bank.primary.set', 'bank_account', $id, [
        'ops_code' => $fresh['ops_code'] ?? '',
        'account_number' => $fresh['account_number'] ?? '',
    ]);
    return ['ok' => true];
}

/**
 * @return array{ok:bool,error?:string,id?:int}
 */
function finance_bank_post_opening(mysqli $conn, int $id, float $amount, string $date, string $description): array
{
    $resolved = finance_bank_resolve($conn, $id, false);
    if (empty($resolved['ok'])) {
        return $resolved;
    }
    $account = $resolved['account'];
    $amount = round($amount, 2);
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Enter a positive opening balance.'];
    }
    if (!valid_date($date)) {
        return ['ok' => false, 'error' => 'Enter a valid date.'];
    }
    $description = trim($description) !== '' ? trim($description) : 'Opening balance';
    $ops = (string) $account['ops_code'];
    $conn->begin_transaction();
    $entryId = finance_ledger_post($conn, $ops, 'in', $amount, 'opening', $description, $date, 'bank_account', (int) $account['id']);
    if ($entryId <= 0) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not post the opening balance.'];
    }
    $by = finance_actor();
    $kind = 'opening';
    $stmt = $conn->prepare(
        'INSERT INTO finance_bank_transfer (transfer_date, amount, description, transfer_kind, bank_account_id, bank_entry_id, recorded_by)
         VALUES (?,?,?,?,?,?,?)'
    );
    if (!$stmt) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not save the opening balance.'];
    }
    $bid = (int) $account['id'];
    $stmt->bind_param('sdssiis', $date, $amount, $description, $kind, $bid, $entryId, $by);
    if (!$stmt->execute()) {
        $stmt->close();
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not save the opening balance.'];
    }
    $tid = (int) $stmt->insert_id;
    $stmt->close();
    $conn->query('UPDATE finance_ledger_entry SET ref_id = ' . $tid . ' WHERE id = ' . (int) $entryId);
    $conn->commit();
    finance_audit($conn, 'bank.opening', 'bank_account', $bid, ['amount' => $amount]);
    return ['ok' => true, 'id' => $tid];
}

/**
 * Move money between two district bank accounts. Used for fixed-deposit placement and maturity.
 * @return array{ok:bool,error?:string,id?:int}
 */
function finance_bank_transfer_between(mysqli $conn, int $fromId, int $toId, float $amount, string $date, string $description): array
{
    $fromRes = finance_bank_resolve($conn, $fromId, false);
    $toRes = finance_bank_resolve($conn, $toId, false);
    if (empty($fromRes['ok'])) {
        return $fromRes;
    }
    if (empty($toRes['ok'])) {
        return $toRes;
    }
    $from = $fromRes['account'];
    $to = $toRes['account'];
    if ((int) $from['id'] === (int) $to['id']) {
        return ['ok' => false, 'error' => 'Choose two different bank accounts.'];
    }
    $amount = round($amount, 2);
    $description = trim($description);
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Enter a positive amount.'];
    }
    if ($description === '') {
        return ['ok' => false, 'error' => 'Enter the purpose of this transfer.'];
    }
    if (!valid_date($date)) {
        return ['ok' => false, 'error' => 'Enter a valid date.'];
    }
    $fromOps = (string) $from['ops_code'];
    $bal = finance_account_balance($conn, $fromOps);
    if ($amount > $bal + 0.0001) {
        return ['ok' => false, 'error' => 'Not enough balance on ' . finance_bank_label($from) . ' (' . finance_lkr($bal) . ').'];
    }
    if ((int) ($from['is_primary'] ?? 0) === 1) {
        $headroom = finance_unrestricted_headroom($conn);
        if ($amount > $headroom + 0.0001) {
            return ['ok' => false, 'error' => 'This would use bank funds reserved as Due to NHQ. Unrestricted headroom is ' . finance_lkr($headroom) . '.'];
        }
    }
    $memo = $description . ' — ' . finance_bank_label($from) . ' to ' . finance_bank_label($to);
    $memo = mb_substr($memo, 0, 255);
    $conn->begin_transaction();
    if (function_exists('finance_coa_bridge_suppress')) {
        finance_coa_bridge_suppress();
    }
    $outId = finance_ledger_post($conn, $fromOps, 'out', $amount, 'account_transfer', $memo, $date, 'bank_transfer', null);
    $inId = finance_ledger_post($conn, (string) $to['ops_code'], 'in', $amount, 'account_transfer', $memo, $date, 'bank_transfer', null);
    if (function_exists('finance_coa_bridge_resume')) {
        finance_coa_bridge_resume();
    }
    if ($outId <= 0 || $inId <= 0) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not post the transfer.'];
    }
    $by = finance_actor();
    $kind = 'account_transfer';
    $fromBank = (int) $from['id'];
    $toBank = (int) $to['id'];
    $stmt = $conn->prepare(
        'INSERT INTO finance_bank_transfer
        (transfer_date, amount, description, transfer_kind, bank_account_id, counter_bank_account_id, cash_entry_id, bank_entry_id, recorded_by)
        VALUES (?,?,?,?,?,?,?,?,?)'
    );
    if (!$stmt) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not save the transfer.'];
    }
    $stmt->bind_param('sdssiiiis', $date, $amount, $memo, $kind, $toBank, $fromBank, $outId, $inId, $by);
    if (!$stmt->execute()) {
        $stmt->close();
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not save the transfer.'];
    }
    $tid = (int) $stmt->insert_id;
    $stmt->close();
    $conn->query('UPDATE finance_ledger_entry SET ref_id = ' . $tid . ' WHERE id IN (' . (int) $outId . ',' . (int) $inId . ')');
    $conn->commit();
    $fromCoa = (string) ($from['coa_code'] ?? '');
    $toCoa = (string) ($to['coa_code'] ?? '');
    if ($fromCoa !== '' && $toCoa !== '' && function_exists('finance_coa_bridge_pair')) {
        finance_coa_bridge_pair($conn, $date, $toCoa, $fromCoa, $amount, $memo, 'bridge', 'bank_transfer', $tid);
    }
    finance_audit($conn, 'bank.transfer', 'bank_transfer', $tid, [
        'from' => $fromBank,
        'to' => $toBank,
        'amount' => $amount,
    ]);
    return ['ok' => true, 'id' => $tid];
}

function finance_coa_signed_balance(mysqli $conn, string $code, string $date, bool $beforeDate): float
{
    if (!function_exists('ensure_finance_coa_schema') || !table_exists($conn, 'finance_journal_line')) {
        return 0.0;
    }
    ensure_finance_coa_schema($conn);
    $cmp = $beforeDate ? 'j.journal_date < ?' : 'j.journal_date <= ?';
    $sql = 'SELECT COALESCE(SUM(l.debit),0) - COALESCE(SUM(l.credit),0)
            FROM finance_journal_line l
            INNER JOIN finance_journal j ON j.id = l.journal_id
            WHERE l.coa_code = ? AND j.status = \'posted\' AND ' . $cmp;
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return 0.0;
    }
    $stmt->bind_param('ss', $code, $date);
    $amt = 0.0;
    if ($stmt->execute()) {
        $stmt->bind_result($amt);
        $stmt->fetch();
    }
    $stmt->close();
    return round((float) $amt, 2);
}

/** @return array{debit:float,credit:float} */
function finance_coa_period_totals(mysqli $conn, string $code, string $from, string $to): array
{
    $empty = ['debit' => 0.0, 'credit' => 0.0];
    if (!function_exists('ensure_finance_coa_schema') || !table_exists($conn, 'finance_journal_line')) {
        return $empty;
    }
    ensure_finance_coa_schema($conn);
    $sql = 'SELECT COALESCE(SUM(l.debit),0) d, COALESCE(SUM(l.credit),0) c
            FROM finance_journal_line l
            INNER JOIN finance_journal j ON j.id = l.journal_id
            WHERE l.coa_code = ? AND j.status = \'posted\' AND j.journal_date BETWEEN ? AND ?';
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return $empty;
    }
    $stmt->bind_param('sss', $code, $from, $to);
    $d = 0.0;
    $c = 0.0;
    if ($stmt->execute()) {
        $stmt->bind_result($d, $c);
        $stmt->fetch();
    }
    $stmt->close();
    return ['debit' => round((float) $d, 2), 'credit' => round((float) $c, 2)];
}

function finance_bank_ledger_sum(mysqli $conn, string $ops, string $from, string $to, string $entryType, string $direction): float
{
    $stmt = $conn->prepare(
        'SELECT COALESCE(SUM(amount),0) FROM finance_ledger_entry
         WHERE account_code = ? AND entry_type = ? AND direction = ? AND entry_date BETWEEN ? AND ?'
    );
    if (!$stmt) {
        return 0.0;
    }
    $stmt->bind_param('sssss', $ops, $entryType, $direction, $from, $to);
    $amt = 0.0;
    if ($stmt->execute()) {
        $stmt->bind_result($amt);
        $stmt->fetch();
    }
    $stmt->close();
    return round((float) $amt, 2);
}

/**
 * @return array<string,float|string>
 */
function finance_bank_movement(mysqli $conn, array $account, string $from, string $to): array
{
    $ops = (string) ($account['ops_code'] ?? '');
    $opening = $ops !== '' ? finance_account_balance_as_at($conn, $ops, $from, true) : 0.0;
    $closing = $ops !== '' ? finance_account_balance_as_at($conn, $ops, $to, false) : 0.0;
    $kind = (string) ($account['account_kind'] ?? 'current');
    return [
        'id' => (int) $account['id'],
        'label' => finance_bank_label($account),
        'kind' => $kind,
        'kind_label' => finance_bank_kind_label($kind),
        'bank_name' => (string) ($account['bank_name'] ?? ''),
        'branch_name' => (string) ($account['branch_name'] ?? ''),
        'account_name' => (string) ($account['account_name'] ?? ''),
        'account_number' => (string) ($account['account_number'] ?? ''),
        'is_primary' => (int) ($account['is_primary'] ?? 0),
        'fd_reference' => (string) ($account['fd_reference'] ?? ''),
        'fd_rate' => $account['fd_rate'],
        'fd_start' => (string) ($account['fd_start'] ?? ''),
        'fd_maturity' => (string) ($account['fd_maturity'] ?? ''),
        'opening' => $opening,
        'closing' => $closing,
        'deposits' => $ops !== '' ? finance_bank_ledger_sum($conn, $ops, $from, $to, 'bank_deposit', 'in') : 0.0,
        'draws' => $ops !== '' ? finance_bank_ledger_sum($conn, $ops, $from, $to, 'cash_draw', 'out') : 0.0,
        'vouchers' => $ops !== '' ? finance_bank_ledger_sum($conn, $ops, $from, $to, 'cash_payment', 'out')
            + finance_bank_ledger_sum($conn, $ops, $from, $to, 'bank_withdrawal', 'out')
            + finance_bank_ledger_sum($conn, $ops, $from, $to, 'staff_credit_settle', 'out') : 0.0,
        'nhq' => $ops !== '' ? finance_bank_ledger_sum($conn, $ops, $from, $to, 'nhq_payment', 'out') : 0.0,
        'charges' => $ops !== '' ? finance_bank_ledger_sum($conn, $ops, $from, $to, 'bank_charge', 'out') : 0.0,
        'interest' => $ops !== '' ? finance_bank_ledger_sum($conn, $ops, $from, $to, 'bank_interest', 'in') : 0.0,
        'transfers_in' => $ops !== '' ? finance_bank_ledger_sum($conn, $ops, $from, $to, 'account_transfer', 'in') : 0.0,
        'transfers_out' => $ops !== '' ? finance_bank_ledger_sum($conn, $ops, $from, $to, 'account_transfer', 'out') : 0.0,
    ];
}

/** @return list<array<string,mixed>> */
function finance_shop_bank_statement(mysqli $conn, string $from, string $to): array
{
    if (!table_exists($conn, 'finance_journal')) {
        return [];
    }
    $open = finance_coa_signed_balance($conn, '1150', $from, true);
    $sql = 'SELECT j.journal_date, j.journal_no, j.memo, j.source, l.debit, l.credit, l.line_memo
            FROM finance_journal_line l
            INNER JOIN finance_journal j ON j.id = l.journal_id
            WHERE l.coa_code = \'1150\' AND j.status = \'posted\' AND j.journal_date BETWEEN ? AND ?
            ORDER BY j.journal_date ASC, j.id ASC, l.id ASC';
    $stmt = $conn->prepare($sql);
    $rows = [];
    $run = $open;
    if ($stmt) {
        $stmt->bind_param('ss', $from, $to);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && ($r = $res->fetch_assoc())) {
            $dr = round((float) $r['debit'], 2);
            $cr = round((float) $r['credit'], 2);
            $run = round($run + $dr - $cr, 2);
            $rows[] = [
                'date' => (string) $r['journal_date'],
                'ref' => (string) $r['journal_no'],
                'particulars' => trim((string) $r['memo'] . ' ' . (string) $r['line_memo']),
                'debit' => $dr,
                'credit' => $cr,
                'balance' => $run,
            ];
        }
        $stmt->close();
    }
    return $rows;
}
