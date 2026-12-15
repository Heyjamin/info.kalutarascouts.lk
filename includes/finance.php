<?php
/**
 * District finance: accounts, invoices, cash/bank, vouchers, withdrawals, NHQ, reconciliation.
 */

function ensure_finance_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    foreach ([
        "CREATE TABLE IF NOT EXISTS `census_fee` (
          `census_year` SMALLINT UNSIGNED NOT NULL, `member_type` ENUM('scout','leader') NOT NULL,
          `fee_amount` DECIMAL(12,2) NOT NULL, `notes` VARCHAR(255) NULL, `updated_by` VARCHAR(80) NULL,
          `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`census_year`, `member_type`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `census_fee_history` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `census_year` SMALLINT UNSIGNED NOT NULL,
          `member_type` ENUM('scout','leader') NOT NULL, `fee_amount` DECIMAL(12,2) NOT NULL,
          `notes` VARCHAR(255) NULL, `changed_by` VARCHAR(80) NULL,
          `changed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `census_collection_period` (
          `census_year` SMALLINT UNSIGNED NOT NULL, `status` ENUM('open','finished') NOT NULL DEFAULT 'open',
          `finished_at` DATETIME NULL, `finished_by` VARCHAR(80) NULL, `reopened_at` DATETIME NULL,
          `reopened_by` VARCHAR(80) NULL, `reopen_reason` VARCHAR(255) NULL, `notes` VARCHAR(255) NULL,
          PRIMARY KEY (`census_year`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_invoice` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `invoice_no` VARCHAR(40) NOT NULL,
          `invoice_date` DATE NOT NULL, `fy_label` VARCHAR(20) NOT NULL,
          `payer_type` ENUM('scout','leader','donor','other') NOT NULL DEFAULT 'other',
          `payer_ref` INT UNSIGNED NULL, `payer_name` VARCHAR(200) NULL, `payer_reg_no` VARCHAR(80) NULL,
          `payer_group` VARCHAR(200) NULL, `payer_section` VARCHAR(80) NULL,
          `payer_address` VARCHAR(255) NULL, `payer_phone` VARCHAR(40) NULL, `payer_email` VARCHAR(120) NULL,
          `subtotal` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `total` DECIMAL(12,2) NOT NULL DEFAULT 0, `status` ENUM('issued','void') NOT NULL DEFAULT 'issued',
          `issued_by` VARCHAR(80) NULL, `issued_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `officer_name_snapshot` VARCHAR(150) NULL, `officer_title_snapshot` VARCHAR(150) NULL,
          `void_reason` VARCHAR(255) NULL, `voided_by` VARCHAR(80) NULL, `voided_at` DATETIME NULL,
          `notes` VARCHAR(255) NULL, PRIMARY KEY (`id`), UNIQUE KEY `uq_finance_invoice_no` (`invoice_no`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_invoice_line` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `invoice_id` INT UNSIGNED NOT NULL,
          `line_type` ENUM('census_scout','census_leader','census_recruit','donation','other') NOT NULL,
          `census_year` SMALLINT UNSIGNED NULL, `description` VARCHAR(255) NOT NULL,
          `qty` DECIMAL(10,2) NOT NULL DEFAULT 1, `unit_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `line_total` DECIMAL(12,2) NOT NULL DEFAULT 0, `sc_Id` INT UNSIGNED NULL,
          `wdb_leader_id` INT UNSIGNED NULL, PRIMARY KEY (`id`), KEY `idx_fil_invoice` (`invoice_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `scout_census_payment` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `sc_Id` INT UNSIGNED NOT NULL,
          `sc_RegNo` VARCHAR(80) NOT NULL, `census_year` SMALLINT UNSIGNED NOT NULL,
          `paid_date` DATE NOT NULL, `fee_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `invoice_id` INT UNSIGNED NULL, `invoice_line_id` INT UNSIGNED NULL,
          `source` ENUM('manual','bulk') NOT NULL DEFAULT 'manual', `recorded_by` VARCHAR(80) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (`id`),
          UNIQUE KEY `uq_scout_census_year` (`sc_Id`, `census_year`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `leader_census_payment` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `wdb_leader_id` INT UNSIGNED NOT NULL,
          `leader_reg_no` VARCHAR(40) NOT NULL, `leader_name` VARCHAR(150) NULL,
          `wdb_group_id` INT UNSIGNED NULL, `census_year` SMALLINT UNSIGNED NOT NULL,
          `paid_date` DATE NOT NULL, `fee_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
          `invoice_id` INT UNSIGNED NULL, `invoice_line_id` INT UNSIGNED NULL,
          `source` ENUM('manual','bulk') NOT NULL DEFAULT 'manual', `recorded_by` VARCHAR(80) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (`id`),
          UNIQUE KEY `uq_leader_census_year` (`wdb_leader_id`, `census_year`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_account` (
          `code` VARCHAR(40) NOT NULL, `name` VARCHAR(120) NOT NULL,
          `account_kind` ENUM('asset','liability') NOT NULL DEFAULT 'asset',
          `current_balance` DECIMAL(14,2) NOT NULL DEFAULT 0, `is_active` TINYINT(1) NOT NULL DEFAULT 1,
          PRIMARY KEY (`code`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_fy` (
          `fy_label` VARCHAR(20) NOT NULL, `start_date` DATE NOT NULL, `end_date` DATE NOT NULL,
          `opening_cash` DECIMAL(14,2) NOT NULL DEFAULT 0, `opening_bank` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `opening_due_to_nhq` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `opening_due_to_creditors` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `closing_cash` DECIMAL(14,2) NULL,
          `closing_bank` DECIMAL(14,2) NULL, `closing_due_to_nhq` DECIMAL(14,2) NULL,
          `closing_due_to_creditors` DECIMAL(14,2) NULL,
          `status` ENUM('open','closed') NOT NULL DEFAULT 'open', `closed_by` VARCHAR(80) NULL,
          `closed_at` DATETIME NULL, PRIMARY KEY (`fy_label`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_ledger_entry` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `entry_no` VARCHAR(40) NOT NULL,
          `entry_date` DATE NOT NULL, `fy_label` VARCHAR(20) NOT NULL, `account_code` VARCHAR(40) NOT NULL,
          `direction` ENUM('in','out') NOT NULL, `amount` DECIMAL(12,2) NOT NULL,
          `balance_after` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `entry_type` ENUM('invoice_receipt','bank_deposit','bank_withdrawal','nhq_payment','opening','reversal','adjustment','cash_draw','cash_payment','staff_credit','staff_credit_settle','bank_charge','bank_interest') NOT NULL,
          `ref_type` VARCHAR(40) NULL, `ref_id` INT UNSIGNED NULL, `reverses_entry_id` INT UNSIGNED NULL,
          `description` VARCHAR(255) NOT NULL DEFAULT '', `recorded_by` VARCHAR(80) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (`id`),
          UNIQUE KEY `uq_fle_entry_no` (`entry_no`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_bank_transfer` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `transfer_date` DATE NOT NULL,
          `amount` DECIMAL(12,2) NOT NULL, `description` VARCHAR(255) NOT NULL,
          `transfer_kind` ENUM('deposit','cash_draw','bank_charge','bank_interest') NOT NULL DEFAULT 'deposit',
          `cash_entry_id` INT UNSIGNED NULL, `bank_entry_id` INT UNSIGNED NULL,
          `recorded_by` VARCHAR(80) NULL, `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_withdrawal` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `request_date` DATE NOT NULL,
          `amount` DECIMAL(12,2) NOT NULL, `description` VARCHAR(255) NOT NULL,
          `purpose_type` ENUM('general','nhq_census','other_payment','staff_credit_settle') NOT NULL DEFAULT 'general',
          `census_year` SMALLINT UNSIGNED NULL,
          `credit_note_id` INT UNSIGNED NULL,
          `pay_from` ENUM('cash','bank') NOT NULL DEFAULT 'cash',
          `payee_name` VARCHAR(200) NOT NULL DEFAULT '',
          `payee_address` VARCHAR(255) NOT NULL DEFAULT '',
          `payee_phone` VARCHAR(40) NOT NULL DEFAULT '',
          `payee_email` VARCHAR(120) NULL,
          `payee_nic` VARCHAR(20) NOT NULL DEFAULT '',
          `payee_bank_details` VARCHAR(255) NULL,
          `status` ENUM('draft','pending_auth','authorized','pending_dc','approved','rejected','cancelled') NOT NULL DEFAULT 'pending_auth',
          `requested_by` VARCHAR(80) NOT NULL, `requested_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `authorized_by` VARCHAR(80) NULL, `authorized_at` DATETIME NULL, `authorizer_role_label` VARCHAR(80) NULL,
          `approved_by` VARCHAR(80) NULL, `approved_at` DATETIME NULL, `rejected_by` VARCHAR(80) NULL,
          `rejected_at` DATETIME NULL, `reject_reason` VARCHAR(255) NULL, `voucher_id` INT UNSIGNED NULL,
          `bank_entry_id` INT UNSIGNED NULL, `cash_entry_id` INT UNSIGNED NULL, `nhq_entry_id` INT UNSIGNED NULL,
          `creditor_entry_id` INT UNSIGNED NULL, PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_payment_voucher` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `voucher_no` VARCHAR(40) NOT NULL,
          `voucher_date` DATE NOT NULL, `fy_label` VARCHAR(20) NOT NULL, `payee_name` VARCHAR(200) NOT NULL,
          `payee_details` VARCHAR(255) NULL, `payee_address` VARCHAR(255) NULL,
          `payee_phone` VARCHAR(40) NULL, `payee_email` VARCHAR(120) NULL,
          `payee_nic` VARCHAR(20) NULL, `payee_bank_details` VARCHAR(255) NULL,
          `amount` DECIMAL(12,2) NOT NULL, `amount_words` VARCHAR(255) NOT NULL DEFAULT '',
          `purpose` VARCHAR(255) NOT NULL, `purpose_type` ENUM('general','nhq_census','other_payment','staff_credit_settle') NOT NULL DEFAULT 'general',
          `census_year` SMALLINT UNSIGNED NULL, `credit_note_id` INT UNSIGNED NULL, `withdrawal_id` INT UNSIGNED NULL,
          `status` ENUM('issued','void') NOT NULL DEFAULT 'issued', `authorized_by_name` VARCHAR(120) NULL,
          `authorized_at` DATETIME NULL, `approved_by_name` VARCHAR(120) NULL, `approved_at` DATETIME NULL,
          `officer_name` VARCHAR(150) NULL, `officer_title` VARCHAR(150) NULL, `issued_by` VARCHAR(80) NULL,
          `issued_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, `void_reason` VARCHAR(255) NULL,
          `voided_by` VARCHAR(80) NULL, `voided_at` DATETIME NULL, `notes` VARCHAR(255) NULL,
          PRIMARY KEY (`id`), UNIQUE KEY `uq_fpv_no` (`voucher_no`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `census_nhq_remittance` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `census_year` SMALLINT UNSIGNED NOT NULL,
          `amount` DECIMAL(12,2) NOT NULL, `remitted_on` DATE NOT NULL, `withdrawal_id` INT UNSIGNED NULL,
          `voucher_id` INT UNSIGNED NULL, `notes` VARCHAR(255) NULL, `recorded_by` VARCHAR(80) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_bank_reconciliation` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `period_month` TINYINT UNSIGNED NOT NULL,
          `period_year` SMALLINT UNSIGNED NOT NULL, `statement_date` DATE NOT NULL,
          `statement_ending_balance` DECIMAL(14,2) NOT NULL DEFAULT 0, `book_balance` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `cleared_deposits` DECIMAL(14,2) NOT NULL DEFAULT 0, `cleared_withdrawals` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `outstanding_deposits` DECIMAL(14,2) NOT NULL DEFAULT 0, `outstanding_withdrawals` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `adjusted_balance` DECIMAL(14,2) NOT NULL DEFAULT 0,
          `status` ENUM('draft','submitted','reviewed') NOT NULL DEFAULT 'draft',
          `prepared_by` VARCHAR(80) NULL, `prepared_at` DATETIME NULL, `reviewed_by` VARCHAR(80) NULL,
          `reviewed_at` DATETIME NULL, `notes` VARCHAR(255) NULL, PRIMARY KEY (`id`),
          UNIQUE KEY `uq_fbr_period` (`period_year`, `period_month`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_bank_reconciliation_line` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `reconciliation_id` INT UNSIGNED NOT NULL,
          `ledger_entry_id` INT UNSIGNED NOT NULL, `is_cleared` TINYINT(1) NOT NULL DEFAULT 1,
          PRIMARY KEY (`id`), UNIQUE KEY `uq_fbrl` (`reconciliation_id`, `ledger_entry_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_staff_capability` (
          `wdb_user_id` INT UNSIGNED NOT NULL, `collector` TINYINT(1) NOT NULL DEFAULT 0,
          `authorizer` TINYINT(1) NOT NULL DEFAULT 0, `dc_approver` TINYINT(1) NOT NULL DEFAULT 0,
          `reconciler` TINYINT(1) NOT NULL DEFAULT 0, `updated_by` VARCHAR(80) NULL,
          `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`wdb_user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_credit_note` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `credit_no` VARCHAR(40) NOT NULL,
          `credit_date` DATE NOT NULL,
          `fy_label` VARCHAR(20) NOT NULL,
          `amount` DECIMAL(12,2) NOT NULL,
          `amount_outstanding` DECIMAL(12,2) NOT NULL,
          `creditor_name` VARCHAR(200) NOT NULL,
          `creditor_address` VARCHAR(255) NOT NULL DEFAULT '',
          `creditor_phone` VARCHAR(40) NOT NULL DEFAULT '',
          `creditor_email` VARCHAR(120) NULL,
          `creditor_nic` VARCHAR(20) NOT NULL DEFAULT '',
          `creditor_bank_details` VARCHAR(255) NULL,
          `purpose` VARCHAR(255) NOT NULL DEFAULT '',
          `notes` VARCHAR(255) NULL,
          `status` ENUM('open','partially_settled','settled','void') NOT NULL DEFAULT 'open',
          `cash_entry_id` INT UNSIGNED NULL,
          `liability_entry_id` INT UNSIGNED NULL,
          `recorded_by` VARCHAR(80) NULL,
          `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `void_reason` VARCHAR(255) NULL,
          `voided_by` VARCHAR(80) NULL,
          `voided_at` DATETIME NULL,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_fcn_no` (`credit_no`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `finance_audit_log` (
          `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, `actor` VARCHAR(80) NULL, `action` VARCHAR(80) NOT NULL,
          `ref_type` VARCHAR(40) NULL, `ref_id` INT UNSIGNED NULL, `detail_json` MEDIUMTEXT NULL,
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ] as $sql) {
        @$conn->query($sql);
    }
    @$conn->query("INSERT IGNORE INTO finance_account (code, name, account_kind, current_balance, is_active) VALUES
        ('cash_on_hand','Cash on hand','asset',0,1),
        ('bank','District scout bank','asset',0,1),
        ('due_to_nhq','Due to NHQ (census)','liability',0,1),
        ('due_to_creditors','Due to creditors (staff advances)','liability',0,1)");
    foreach ([
        'finance_fy_end_month' => '12',
        'finance_census_officer_title' => 'Authorized Census Officer',
        'finance_bank_account_name' => 'Kalutara District Scout Association',
        'finance_bank_branch' => '',
        'finance_nhq_payee_name' => 'National Headquarters — Sri Lanka Scout Association',
        'finance_undeposited_warn_days' => '3',
        'finance_retention_note' => 'Retain finance records for at least 7 years for audit.',
    ] as $k => $v) {
        finance_setting_set($conn, $k, $v, 'system', false);
    }
    if (finance_setting($conn, 'census_year') === '') {
        finance_setting_set($conn, 'census_year', (string) (int) date('Y'), 'system', true);
    }

    // Existing installs: widen payer_type and add donor contact columns.
    @$conn->query("ALTER TABLE `finance_invoice` MODIFY `payer_type` ENUM('scout','leader','donor','other') NOT NULL DEFAULT 'other'");
    foreach ([
        ['finance_invoice', 'payer_section', 'VARCHAR(80) NULL DEFAULT NULL AFTER `payer_group`'],
        ['finance_invoice', 'payer_address', 'VARCHAR(255) NULL DEFAULT NULL AFTER `payer_section`'],
        ['finance_invoice', 'payer_phone', 'VARCHAR(40) NULL DEFAULT NULL AFTER `payer_address`'],
        ['finance_invoice', 'payer_email', 'VARCHAR(120) NULL DEFAULT NULL AFTER `payer_phone`'],
        ['finance_payment_voucher', 'payee_details', 'VARCHAR(255) NULL DEFAULT NULL AFTER `payee_name`'],
        ['finance_payment_voucher', 'payee_address', 'VARCHAR(255) NULL DEFAULT NULL AFTER `payee_details`'],
        ['finance_payment_voucher', 'payee_phone', 'VARCHAR(40) NULL DEFAULT NULL AFTER `payee_address`'],
        ['finance_payment_voucher', 'payee_email', 'VARCHAR(120) NULL DEFAULT NULL AFTER `payee_phone`'],
        ['finance_payment_voucher', 'payee_nic', 'VARCHAR(20) NULL DEFAULT NULL AFTER `payee_email`'],
        ['finance_payment_voucher', 'payee_bank_details', 'VARCHAR(255) NULL DEFAULT NULL AFTER `payee_nic`'],
        ['finance_payment_voucher', 'amount_words', "VARCHAR(255) NOT NULL DEFAULT '' AFTER `amount`"],
        ['finance_payment_voucher', 'officer_name', 'VARCHAR(150) NULL DEFAULT NULL AFTER `approved_at`'],
        ['finance_payment_voucher', 'officer_title', 'VARCHAR(150) NULL DEFAULT NULL AFTER `officer_name`'],
        ['finance_payment_voucher', 'census_year', 'SMALLINT UNSIGNED NULL DEFAULT NULL AFTER `purpose_type`'],
        ['finance_payment_voucher', 'withdrawal_id', 'INT UNSIGNED NULL DEFAULT NULL AFTER `census_year`'],
        ['finance_payment_voucher', 'authorized_by_name', 'VARCHAR(120) NULL DEFAULT NULL AFTER `status`'],
        ['finance_payment_voucher', 'authorized_at', 'DATETIME NULL DEFAULT NULL AFTER `authorized_by_name`'],
        ['finance_payment_voucher', 'approved_by_name', 'VARCHAR(120) NULL DEFAULT NULL AFTER `authorized_at`'],
        ['finance_payment_voucher', 'approved_at', 'DATETIME NULL DEFAULT NULL AFTER `approved_by_name`'],
        ['finance_withdrawal', 'payee_name', "VARCHAR(200) NOT NULL DEFAULT '' AFTER `census_year`"],
        ['finance_withdrawal', 'payee_address', "VARCHAR(255) NOT NULL DEFAULT '' AFTER `payee_name`"],
        ['finance_withdrawal', 'payee_phone', "VARCHAR(40) NOT NULL DEFAULT '' AFTER `payee_address`"],
        ['finance_withdrawal', 'payee_email', 'VARCHAR(120) NULL DEFAULT NULL AFTER `payee_phone`'],
        ['finance_withdrawal', 'payee_nic', "VARCHAR(20) NOT NULL DEFAULT '' AFTER `payee_email`"],
        ['finance_withdrawal', 'payee_bank_details', 'VARCHAR(255) NULL DEFAULT NULL AFTER `payee_nic`'],
        ['finance_withdrawal', 'cash_entry_id', 'INT UNSIGNED NULL DEFAULT NULL AFTER `bank_entry_id`'],
        ['finance_withdrawal', 'credit_note_id', 'INT UNSIGNED NULL DEFAULT NULL AFTER `census_year`'],
        ['finance_withdrawal', 'pay_from', "ENUM('cash','bank') NOT NULL DEFAULT 'cash' AFTER `credit_note_id`"],
        ['finance_withdrawal', 'creditor_entry_id', 'INT UNSIGNED NULL DEFAULT NULL AFTER `nhq_entry_id`'],
        ['finance_payment_voucher', 'credit_note_id', 'INT UNSIGNED NULL DEFAULT NULL AFTER `census_year`'],
        ['finance_bank_transfer', 'transfer_kind', "ENUM('deposit','cash_draw','bank_charge','bank_interest') NOT NULL DEFAULT 'deposit' AFTER `description`"],
        ['finance_credit_note', 'creditor_name', "VARCHAR(200) NOT NULL DEFAULT '' AFTER `amount_outstanding`"],
        ['finance_credit_note', 'creditor_address', "VARCHAR(255) NOT NULL DEFAULT '' AFTER `creditor_name`"],
        ['finance_credit_note', 'creditor_phone', "VARCHAR(40) NOT NULL DEFAULT '' AFTER `creditor_address`"],
        ['finance_credit_note', 'creditor_email', 'VARCHAR(120) NULL AFTER `creditor_phone`'],
        ['finance_credit_note', 'creditor_nic', "VARCHAR(20) NOT NULL DEFAULT '' AFTER `creditor_email`"],
        ['finance_credit_note', 'creditor_bank_details', 'VARCHAR(255) NULL AFTER `creditor_nic`'],
        ['finance_credit_note', 'purpose', "VARCHAR(255) NOT NULL DEFAULT '' AFTER `creditor_bank_details`"],
        ['finance_credit_note', 'notes', 'VARCHAR(255) NULL AFTER `purpose`'],
        ['finance_credit_note', 'amount_outstanding', 'DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER `amount`'],
        ['finance_fy', 'opening_due_to_creditors', 'DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER `opening_due_to_nhq`'],
        ['finance_fy', 'closing_due_to_creditors', 'DECIMAL(14,2) NULL DEFAULT NULL AFTER `closing_due_to_nhq`'],
        ['finance_staff_capability', 'procurement', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER `reconciler`'],
        ['finance_staff_capability', 'shop_cashier', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER `procurement`'],
        ['finance_staff_capability', 'shop_supervisor', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER `shop_cashier`'],
        ['finance_withdrawal', 'pay_method', "ENUM('cash','bank_transfer','cheque') NOT NULL DEFAULT 'cash' AFTER `pay_from`"],
        ['finance_withdrawal', 'cheque_id', 'INT UNSIGNED NULL DEFAULT NULL AFTER `pay_method`'],
        ['finance_payment_voucher', 'pay_method', "ENUM('cash','bank_transfer','cheque') NOT NULL DEFAULT 'cash' AFTER `amount_words`"],
        ['finance_payment_voucher', 'cheque_id', 'INT UNSIGNED NULL DEFAULT NULL AFTER `pay_method`'],
    ] as [$table, $column, $definition]) {
        if (!column_exists($conn, $table, $column)) {
            if ($conn->query('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition)) {
                column_exists($conn, $table, $column, true);
            }
        }
    }

    // Widen enums for existing installs.
    @$conn->query("ALTER TABLE `finance_ledger_entry` MODIFY `entry_type` ENUM(
        'invoice_receipt','bank_deposit','bank_withdrawal','nhq_payment','opening','reversal','adjustment','cash_draw','cash_payment','staff_credit','staff_credit_settle','bank_charge','bank_interest','account_transfer'
    ) NOT NULL");
    @$conn->query("ALTER TABLE `finance_bank_transfer` MODIFY `transfer_kind` ENUM(
        'deposit','cash_draw','bank_charge','bank_interest','account_transfer','opening'
    ) NOT NULL DEFAULT 'deposit'");
    @$conn->query("ALTER TABLE `finance_withdrawal` MODIFY `purpose_type` ENUM(
        'general','nhq_census','other_payment','staff_credit_settle'
    ) NOT NULL DEFAULT 'general'");
    @$conn->query("ALTER TABLE `finance_payment_voucher` MODIFY `purpose_type` ENUM(
        'general','nhq_census','other_payment','staff_credit_settle'
    ) NOT NULL DEFAULT 'general'");

    if (function_exists('ensure_finance_bank_accounts')) {
        ensure_finance_bank_accounts($conn);
    }
}

function table_exists(mysqli $conn, string $table): bool
{
    static $cache = [];
    if (isset($cache[$table])) {
        return $cache[$table];
    }
    $t = $conn->real_escape_string($table);
    $res = @$conn->query("SHOW TABLES LIKE '{$t}'");
    $cache[$table] = $res && $res->num_rows > 0;
    if ($res) {
        $res->free();
    }
    return $cache[$table];
}

function finance_setting(mysqli $conn, string $key, string $default = ''): string
{
    if (!column_exists($conn, 'info_settings', 'setting_key')) {
        return $default;
    }
    $stmt = $conn->prepare('SELECT setting_value FROM info_settings WHERE setting_key = ? LIMIT 1');
    if (!$stmt) {
        return $default;
    }
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $stmt->bind_result($val);
    $ok = $stmt->fetch();
    $stmt->close();
    if (!$ok || $val === null || $val === '') {
        return $default;
    }
    return (string) $val;
}

function finance_setting_set(mysqli $conn, string $key, string $value, string $by = '', bool $overwrite = true): void
{
    if (!column_exists($conn, 'info_settings', 'setting_key')) {
        return;
    }
    if (!$overwrite && finance_setting($conn, $key, '') !== '') {
        return;
    }
    $stmt = $conn->prepare('INSERT INTO info_settings (setting_key, setting_value, updated_by) VALUES (?,?,?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)');
    if ($stmt) {
        $stmt->bind_param('sss', $key, $value, $by);
        $stmt->execute();
        $stmt->close();
    }
}

/** Numeric amount with exactly two decimal places (no currency code). */
function finance_money($amount): string
{
    return number_format((float) $amount, 2, '.', ',');
}

/** Display amount as LKR with two decimals, e.g. "LKR 1,250.00". */
function finance_lkr($amount): string
{
    return 'LKR ' . finance_money($amount);
}

/**
 * Parse a posted money field. Returns null when the value is not a valid non-negative amount.
 */
function finance_parse_money_input(string $raw, bool $allowEmpty = false, float $emptyDefault = 0.0): ?float
{
    $raw = trim(str_replace([',', ' '], '', $raw));
    if ($raw === '') {
        return $allowEmpty ? $emptyDefault : null;
    }
    if (!preg_match('/^\d+(\.\d{1,2})?$/', $raw)) {
        return null;
    }
    return round((float) $raw, 2);
}

function finance_amount_in_words(float $amount): string
{
    $amount = round($amount, 2);
    $rupees = (int) floor($amount);
    $cents = (int) round(($amount - $rupees) * 100);
    $words = finance_int_to_words($rupees) . ' Sri Lankan Rupees';
    if ($cents > 0) {
        $words .= ' and ' . finance_int_to_words($cents) . ' Cents';
    }
    return $words . ' Only';
}

function finance_int_to_words(int $n): string
{
    if ($n === 0) {
        return 'Zero';
    }
    $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    $out = '';
    $scales = [[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand'], [100, 'Hundred']];
    foreach ($scales as [$div, $label]) {
        if ($n >= $div) {
            $q = intdiv($n, $div);
            $n %= $div;
            $out .= finance_int_to_words($q) . ' ' . $label . ' ';
        }
    }
    if ($n >= 20) {
        $out .= $tens[intdiv($n, 10)] . ($n % 10 ? ' ' . $ones[$n % 10] : '');
    } elseif ($n > 0) {
        $out .= $ones[$n];
    }
    return trim(preg_replace('/\s+/', ' ', $out));
}

function finance_actor(): string
{
    if (function_exists('current_username')) {
        $u = current_username();
        if ($u !== '') {
            return $u;
        }
    }
    return (string) ($_SESSION['username'] ?? $_SESSION['full_name'] ?? 'staff');
}

function finance_wdb_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? $_SESSION['wdb_user_id'] ?? 0);
}

/**
 * Resolve a staff username (or stored actor string) to printable real name + designation.
 * Never returns a bare system username when a full name is available.
 *
 * @return array{name:string,title:string}
 */
function finance_staff_display(?mysqli $conn_wdb, string $usernameOrName, string $fallbackTitle = ''): array
{
    $raw = trim($usernameOrName);
    $fallbackName = trim((string) ($_SESSION['full_name'] ?? ''));
    $out = [
        'name' => $raw !== '' ? $raw : ($fallbackName !== '' ? $fallbackName : '—'),
        'title' => trim($fallbackTitle),
    ];

    if ($raw === '' || !($conn_wdb instanceof mysqli)) {
        if ($out['title'] === '' && $fallbackTitle !== '') {
            $out['title'] = $fallbackTitle;
        }
        return $out;
    }

    $hasDesignation = false;
    $cols = @$conn_wdb->query("SHOW COLUMNS FROM users LIKE 'designation'");
    if ($cols && $cols->num_rows > 0) {
        $hasDesignation = true;
    }
    if ($cols) {
        $cols->free();
    }

    $sql = $hasDesignation
        ? 'SELECT id, full_name, username, designation FROM users WHERE username = ? OR full_name = ? LIMIT 1'
        : 'SELECT id, full_name, username, NULL AS designation FROM users WHERE username = ? OR full_name = ? LIMIT 1';
    $stmt = @$conn_wdb->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('ss', $raw, $raw);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        if ($row) {
            $name = trim((string) ($row['full_name'] ?? ''));
            if ($name !== '') {
                $out['name'] = $name;
            }
            $designation = trim((string) ($row['designation'] ?? ''));
            $uid = (int) ($row['id'] ?? 0);
            $post = finance_staff_post_label($conn_wdb, $uid, (string) ($row['username'] ?? ''), (string) ($row['full_name'] ?? ''));
            if ($post !== '') {
                $out['title'] = $post;
            } elseif ($designation !== '') {
                $out['title'] = $designation;
            } elseif ($out['title'] === '' && $fallbackTitle !== '') {
                $out['title'] = $fallbackTitle;
            }
            return $out;
        }
    }

    // Current session user shortcut.
    $sessionUser = trim((string) ($_SESSION['username'] ?? ''));
    if ($sessionUser !== '' && strcasecmp($sessionUser, $raw) === 0 && $fallbackName !== '') {
        $out['name'] = $fallbackName;
        if ($out['title'] === '') {
            $uid = finance_wdb_user_id();
            $post = finance_staff_post_label($conn_wdb, $uid, $sessionUser, $fallbackName);
            $out['title'] = $post !== '' ? $post : $fallbackTitle;
        }
    }

    return $out;
}

/** Best available district / warrant post label for a WDB user. */
function finance_staff_post_label(?mysqli $conn_wdb, int $userId, string $username = '', string $fullName = ''): string
{
    if (!($conn_wdb instanceof mysqli) || $userId <= 0) {
        return '';
    }
    $sql = "SELECT COALESCE(NULLIF(TRIM(dp.name), ''), NULLIF(TRIM(ap.name), ''), '') AS post_label
            FROM users u
            LEFT JOIN people p ON LOWER(p.email) = LOWER(u.email)
            LEFT JOIN leaders l ON l.person_id = p.id AND l.is_active = 1
            LEFT JOIN leader_district_appointments lda ON lda.leader_id = l.id AND lda.retired_on IS NULL
            LEFT JOIN district_posts dp ON dp.id = lda.district_post_id
            LEFT JOIN warrants w ON w.leader_id = l.id AND w.status = 'active' AND w.valid_until >= CURDATE()
            LEFT JOIN appointment_posts ap ON ap.id = w.appointment_post_id
            WHERE u.id = ?
            ORDER BY (dp.id IS NULL), (ap.id IS NULL)
            LIMIT 1";
    $stmt = @$conn_wdb->prepare($sql);
    if (!$stmt) {
        return '';
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $stmt->bind_result($post);
    $ok = $stmt->fetch();
    $stmt->close();
    $post = $ok ? trim((string) $post) : '';
    if ($post !== '') {
        return $post;
    }
    if (strcasecmp((string) ($_SESSION['user_role'] ?? ''), 'administrator') === 0
        && (int) ($_SESSION['user_id'] ?? 0) === $userId) {
        return 'Administrator';
    }
    unset($username, $fullName);
    return '';
}

/** Convenience: display pair for the signed-in actor. */
function finance_actor_display(?mysqli $conn_wdb, string $fallbackTitle = ''): array
{
    return finance_staff_display($conn_wdb, finance_actor(), $fallbackTitle);
}

function finance_audit(mysqli $conn, string $action, ?string $refType = null, ?int $refId = null, $detail = null): void
{
    if (!table_exists($conn, 'finance_audit_log')) {
        return;
    }
    $actor = finance_actor();
    $json = $detail === null ? null : json_encode($detail, JSON_UNESCAPED_UNICODE);
    $stmt = $conn->prepare('INSERT INTO finance_audit_log (actor, action, ref_type, ref_id, detail_json) VALUES (?,?,?,?,?)');
    if ($stmt) {
        $stmt->bind_param('sssis', $actor, $action, $refType, $refId, $json);
        $stmt->execute();
        $stmt->close();
    }
}

/** Finance is limited to district officials / administrators (not group leaders or Badge Secretary alone). */
function finance_is_district_staff(): bool
{
    if (function_exists('role_is_admin') && role_is_admin(app_role())) {
        return true;
    }
    return function_exists('access_is_district') && access_is_district();
}

/** Whether a post / designation name is specifically ADC Admin (not a generic admin or other ADC). */
function finance_label_is_adc_admin(string $name): bool
{
    $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name);
    if ($name === '') {
        return false;
    }
    return (bool) preg_match(
        '/\badc\s*[\/\-–,]?\s*admin\b|assistant\s+district\s+commissioner\s*(?:\([^)]*\)\s*)?admin\b/i',
        $name
    );
}

function finance_email_is_adc_admin(string $email): bool
{
    $email = strtolower(trim($email));
    if ($email === '') {
        return false;
    }
    // Exact local-part only — not a loose substring match.
    return (bool) preg_match('/^adc\.admin(?:\+[^@]+)?@/i', $email);
}

/**
 * Only ADC Admin may change district bank account details.
 * Portal administrator role alone is not enough.
 * Detected from current district/warrant posts, WDB designation, or adc.admin@… email.
 */
function finance_can_edit_bank_account(?mysqli $conn_wdb = null): bool
{
    if (function_exists('staff_access')) {
        $acc = staff_access();
        foreach (($acc['posts'] ?? []) as $post) {
            if (finance_label_is_adc_admin((string) $post)) {
                return true;
            }
        }
    }

    $email = strtolower(trim((string) ($_SESSION['staff_email'] ?? '')));
    if (finance_email_is_adc_admin($email)) {
        return true;
    }

    if (!$conn_wdb instanceof mysqli) {
        return false;
    }
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        return false;
    }

    $hasDesignation = false;
    $cols = @$conn_wdb->query("SHOW COLUMNS FROM users LIKE 'designation'");
    if ($cols && $cols->num_rows > 0) {
        $hasDesignation = true;
    }
    if ($cols) {
        $cols->free();
    }

    $designation = '';
    $dbEmail = '';
    if ($hasDesignation) {
        $stmt = @$conn_wdb->prepare('SELECT designation, email FROM users WHERE id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $stmt->bind_result($designation, $dbEmail);
            $stmt->fetch();
            $stmt->close();
        }
    } else {
        $stmt = @$conn_wdb->prepare('SELECT email FROM users WHERE id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $stmt->bind_result($dbEmail);
            $stmt->fetch();
            $stmt->close();
        }
    }

    if (finance_label_is_adc_admin((string) $designation) || finance_email_is_adc_admin((string) $dbEmail)) {
        return true;
    }

    // Live district appointment / warrant post check (session posts may be empty for some admins).
    $emailLookup = $email !== '' ? $email : strtolower(trim((string) $dbEmail));
    if ($emailLookup !== '' && function_exists('access_lookup_leader')) {
        $found = access_lookup_leader($conn_wdb, $emailLookup);
        foreach (($found['posts'] ?? []) as $post) {
            if (finance_label_is_adc_admin((string) $post)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Active WDB staff accounts that are district officials (administrator role, current district
 * appointment / district warrant post, or portal Staff access override to district).
 *
 * @return list<array{id:int,full_name:string,username:string,email:string,role:string,post_label:string}>
 */
function finance_list_district_officials(mysqli $conn, ?mysqli $conn_wdb): array
{
    if (!$conn_wdb instanceof mysqli) {
        return [];
    }
    $byId = [];

    // WDB administrators always qualify.
    $res = @$conn_wdb->query("SELECT id, full_name, username, email, role FROM users WHERE is_active = 1 AND role = 'administrator' ORDER BY full_name LIMIT 500");
    while ($res && ($row = $res->fetch_assoc())) {
        $id = (int) $row['id'];
        $byId[$id] = [
            'id' => $id,
            'full_name' => (string) $row['full_name'],
            'username' => (string) $row['username'],
            'email' => (string) $row['email'],
            'role' => (string) $row['role'],
            'post_label' => 'Administrator',
        ];
    }
    if ($res) {
        $res->free();
    }

    // District appointments and district-level warrant posts, matched to a signed-in user by email.
    $sql = "SELECT u.id, u.full_name, u.username, u.email, u.role,
                   COALESCE(NULLIF(TRIM(dp.name), ''), NULLIF(TRIM(ap.name), ''), 'District official') AS post_label
            FROM users u
            INNER JOIN people p ON LOWER(p.email) = LOWER(u.email)
            INNER JOIN leaders l ON l.person_id = p.id AND l.is_active = 1
            LEFT JOIN leader_district_appointments lda ON lda.leader_id = l.id AND lda.retired_on IS NULL
            LEFT JOIN district_posts dp ON dp.id = lda.district_post_id
            LEFT JOIN warrants w ON w.leader_id = l.id AND w.status = 'active' AND w.valid_until >= CURDATE()
            LEFT JOIN appointment_posts ap ON ap.id = w.appointment_post_id
            WHERE u.is_active = 1
              AND (
                    dp.id IS NOT NULL
                    OR LOWER(COALESCE(ap.name, '')) LIKE '%district%'
                  )
              AND LOWER(COALESCE(ap.name, '')) NOT LIKE '%badge%secretary%'
              AND LOWER(COALESCE(dp.name, '')) NOT LIKE '%badge%secretary%'
            ORDER BY u.full_name
            LIMIT 800";
    $res = @$conn_wdb->query($sql);
    while ($res && ($row = $res->fetch_assoc())) {
        $id = (int) $row['id'];
        if (!isset($byId[$id])) {
            $byId[$id] = [
                'id' => $id,
                'full_name' => (string) $row['full_name'],
                'username' => (string) $row['username'],
                'email' => (string) $row['email'],
                'role' => (string) $row['role'],
                'post_label' => (string) $row['post_label'],
            ];
        } elseif ($byId[$id]['post_label'] === 'Administrator' && (string) $row['post_label'] !== '') {
            // Keep admin label; otherwise first post wins.
        } elseif ($byId[$id]['post_label'] === 'Administrator') {
            // no-op
        }
    }
    if ($res) {
        $res->free();
    }

    // Portal Staff access overrides to district (even without a live district post).
    if (table_exists($conn, 'portal_staff_access')) {
        $overrideIds = [];
        $ores = @$conn->query("SELECT wdb_user_id FROM portal_staff_access WHERE access_level = 'district'");
        while ($ores && ($orow = $ores->fetch_assoc())) {
            $overrideIds[] = (int) $orow['wdb_user_id'];
        }
        if ($ores) {
            $ores->free();
        }
        foreach ($overrideIds as $oid) {
            if ($oid <= 0 || isset($byId[$oid])) {
                continue;
            }
            $stmt = @$conn_wdb->prepare('SELECT id, full_name, username, email, role FROM users WHERE id = ? AND is_active = 1 LIMIT 1');
            if (!$stmt) {
                continue;
            }
            $stmt->bind_param('i', $oid);
            $stmt->execute();
            $ures = $stmt->get_result();
            if ($urow = $ures ? $ures->fetch_assoc() : null) {
                $byId[$oid] = [
                    'id' => $oid,
                    'full_name' => (string) $urow['full_name'],
                    'username' => (string) $urow['username'],
                    'email' => (string) $urow['email'],
                    'role' => (string) $urow['role'],
                    'post_label' => 'District (access override)',
                ];
            }
            $stmt->close();
        }
    }

    $list = array_values($byId);
    usort($list, static function (array $a, array $b): int {
        return strcasecmp($a['full_name'], $b['full_name']);
    });
    return $list;
}

function finance_is_district_official_user(mysqli $conn, ?mysqli $conn_wdb, int $userId): bool
{
    if ($userId <= 0) {
        return false;
    }
    foreach (finance_list_district_officials($conn, $conn_wdb) as $u) {
        if ((int) $u['id'] === $userId) {
            return true;
        }
    }
    return false;
}

function finance_capability(mysqli $conn, int $userId = 0): array
{
    ensure_finance_schema($conn);
    $caps = [
        'collector' => false,
        'authorizer' => false,
        'dc_approver' => false,
        'reconciler' => false,
        'procurement' => false,
        'shop_cashier' => false,
        'shop_supervisor' => false,
        'is_admin' => false,
    ];
    // Checking another user's caps (e.g. officer tools) skips the signed-in district gate.
    $checkingSelf = $userId <= 0 || $userId === finance_wdb_user_id();
    if ($checkingSelf && !finance_is_district_staff()) {
        return $caps;
    }
    if (function_exists('role_is_admin') && role_is_admin(app_role()) && $checkingSelf) {
        return [
            'collector' => true,
            'authorizer' => true,
            'dc_approver' => true,
            'reconciler' => true,
            'procurement' => true,
            'shop_cashier' => true,
            'shop_supervisor' => true,
            'is_admin' => true,
        ];
    }
    $uid = $userId > 0 ? $userId : finance_wdb_user_id();
    if ($uid > 0 && table_exists($conn, 'finance_staff_capability')) {
        $cols = 'collector, authorizer, dc_approver, reconciler';
        if (column_exists($conn, 'finance_staff_capability', 'procurement')) {
            $cols .= ', procurement, shop_cashier, shop_supervisor';
        }
        $stmt = $conn->prepare("SELECT {$cols} FROM finance_staff_capability WHERE wdb_user_id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $uid);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($row = $res->fetch_assoc()) {
                $caps['collector'] = (int) $row['collector'] === 1;
                $caps['authorizer'] = (int) $row['authorizer'] === 1;
                $caps['dc_approver'] = (int) $row['dc_approver'] === 1;
                $caps['reconciler'] = (int) $row['reconciler'] === 1;
                $caps['procurement'] = (int) ($row['procurement'] ?? 0) === 1;
                $caps['shop_cashier'] = (int) ($row['shop_cashier'] ?? 0) === 1;
                $caps['shop_supervisor'] = (int) ($row['shop_supervisor'] ?? 0) === 1;
            }
            $stmt->close();
        }
    }
    return $caps;
}

/** True when the user may use any procurement / stock facility. */
function finance_can_procurement(mysqli $conn): bool
{
    return finance_can_suppliers($conn)
        || finance_can_po($conn)
        || finance_can_grn($conn)
        || finance_can_stock($conn);
}

function finance_can_facility_op(mysqli $conn, string $op): bool
{
    if (!finance_is_district_staff()) {
        return false;
    }
    if (function_exists('role_is_admin') && role_is_admin(app_role())) {
        return true;
    }
    if (function_exists('access_has_district_op') && access_has_district_op($op)) {
        return true;
    }
    $ops = function_exists('district_ops_current') ? district_ops_current() : [];
    $hasGranular = !empty($ops['finance_suppliers'])
        || !empty($ops['finance_po'])
        || !empty($ops['finance_grn'])
        || !empty($ops['finance_stock']);
    // Legacy combined grant only when no split facility ticks exist yet.
    if (!$hasGranular) {
        if (function_exists('access_has_district_op') && access_has_district_op('finance_procurement')) {
            return true;
        }
        $c = finance_capability($conn);
        if (!empty($c['is_admin']) || !empty($c['procurement'])) {
            return true;
        }
    }
    return false;
}

function finance_can_suppliers(mysqli $conn): bool
{
    return finance_can_facility_op($conn, 'finance_suppliers');
}

function finance_can_po(mysqli $conn): bool
{
    return finance_can_facility_op($conn, 'finance_po');
}

function finance_can_grn(mysqli $conn): bool
{
    return finance_can_facility_op($conn, 'finance_grn');
}

function finance_can_stock(mysqli $conn): bool
{
    // Stock is a separate Staff Access facility — not implied by Collect (FR-57a).
    return finance_can_facility_op($conn, 'finance_stock');
}

function finance_can_shop_cashier(mysqli $conn): bool
{
    if (!finance_is_district_staff()) {
        return false;
    }
    if (function_exists('access_has_district_op') && (
        access_has_district_op('finance_shop_cashier')
        || access_has_district_op('finance_shop_supervisor')
    )) {
        return true;
    }
    $c = finance_capability($conn);
    return !empty($c['shop_cashier']) || !empty($c['shop_supervisor']) || !empty($c['is_admin']);
}

function finance_can_shop_supervisor(mysqli $conn): bool
{
    if (!finance_is_district_staff()) {
        return false;
    }
    if (function_exists('access_has_district_op') && access_has_district_op('finance_shop_supervisor')) {
        return true;
    }
    $c = finance_capability($conn);
    return !empty($c['shop_supervisor']) || !empty($c['is_admin']);
}

function finance_can_collect(mysqli $conn): bool
{
    if (!finance_is_district_staff()) {
        return false;
    }
    if (function_exists('access_has_district_op') && access_has_district_op('finance_collect')) {
        return true;
    }
    $c = finance_capability($conn);
    return !empty($c['collector']) || !empty($c['is_admin']);
}

function finance_can_authorize(mysqli $conn): bool
{
    if (!finance_is_district_staff()) {
        return false;
    }
    if (function_exists('access_has_district_op') && access_has_district_op('finance_authorize')) {
        return true;
    }
    $c = finance_capability($conn);
    return !empty($c['authorizer']) || !empty($c['is_admin']);
}

function finance_can_dc_approve(mysqli $conn): bool
{
    if (!finance_is_district_staff()) {
        return false;
    }
    if (function_exists('access_has_district_op') && access_has_district_op('finance_dc')) {
        return true;
    }
    $c = finance_capability($conn);
    return !empty($c['dc_approver']) || !empty($c['is_admin']);
}

function finance_can_reconcile(mysqli $conn): bool
{
    if (!finance_is_district_staff()) {
        return false;
    }
    if (function_exists('access_has_district_op') && access_has_district_op('finance_reconcile')) {
        return true;
    }
    $c = finance_capability($conn);
    return !empty($c['reconciler']) || !empty($c['is_admin']);
}

function finance_can_view(mysqli $conn): bool
{
    if (!finance_is_district_staff()) {
        return false;
    }
    if (function_exists('access_has_district_op') && (
        access_has_district_op('finance_view')
        || access_has_district_op('finance_collect')
        || access_has_district_op('finance_authorize')
        || access_has_district_op('finance_dc')
        || access_has_district_op('finance_reconcile')
        || access_has_district_op('finance_suppliers')
        || access_has_district_op('finance_po')
        || access_has_district_op('finance_grn')
        || access_has_district_op('finance_stock')
        || access_has_district_op('finance_procurement')
        || access_has_district_op('finance_shop_cashier')
        || access_has_district_op('finance_shop_supervisor')
    )) {
        return true;
    }
    $c = finance_capability($conn);
    return !empty($c['collector'])
        || !empty($c['authorizer'])
        || !empty($c['dc_approver'])
        || !empty($c['reconciler'])
        || !empty($c['procurement'])
        || !empty($c['shop_cashier'])
        || !empty($c['shop_supervisor'])
        || !empty($c['is_admin']);
}

/**
 * Ensure a district official keeps/gains collector access (needed for census officer).
 */
function finance_ensure_collector_capability(mysqli $conn, int $userId, string $by): bool
{
    if ($userId <= 0) {
        return false;
    }
    return finance_save_capability($conn, $userId, [
        'collector' => true,
    ], $by);
}

function require_finance_view(mysqli $conn): void
{
    require_staff();
    ensure_finance_schema($conn);
    if (!finance_can_view($conn)) {
        header('Location: /pages/unauthorized.php');
        exit();
    }
}

function require_finance_collect(mysqli $conn): void
{
    require_finance_view($conn);
    if (!finance_can_collect($conn)) {
        header('Location: /pages/unauthorized.php');
        exit();
    }
}

function finance_fy_end_month(mysqli $conn): int
{
    $m = (int) finance_setting($conn, 'finance_fy_end_month', '12');
    return max(1, min(12, $m));
}

/** FY label = calendar year of the closing month containing $date. */
function finance_fy_label_for_date(mysqli $conn, string $date): string
{
    $ts = strtotime($date) ?: time();
    $y = (int) date('Y', $ts);
    $m = (int) date('n', $ts);
    $end = finance_fy_end_month($conn);
    if ($end === 12) {
        return (string) $y;
    }
    // FY ending in month $end of year Y runs from (end+1 of Y-1) to end of Y.
    if ($m > $end) {
        return (string) ($y + 1);
    }
    return (string) $y;
}

function finance_fy_dates(mysqli $conn, string $fyLabel): array
{
    $y = (int) $fyLabel;
    $endM = finance_fy_end_month($conn);
    if ($endM === 12) {
        return ['start' => sprintf('%04d-01-01', $y), 'end' => sprintf('%04d-12-31', $y)];
    }
    $startY = $y - 1;
    $startM = $endM + 1;
    $start = sprintf('%04d-%02d-01', $startY, $startM);
    $end = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $y, $endM)));
    return ['start' => $start, 'end' => $end];
}

function finance_ensure_fy(mysqli $conn, string $fyLabel): void
{
    ensure_finance_schema($conn);
    $dates = finance_fy_dates($conn, $fyLabel);
    $stmt = $conn->prepare('INSERT IGNORE INTO finance_fy (fy_label, start_date, end_date, status) VALUES (?,?,?,\'open\')');
    if ($stmt) {
        $stmt->bind_param('sss', $fyLabel, $dates['start'], $dates['end']);
        $stmt->execute();
        $stmt->close();
    }
}

/** Fetch one FY row by label, or null. */
function finance_fy_get(mysqli $conn, string $fyLabel): ?array
{
    ensure_finance_schema($conn);
    $stmt = $conn->prepare('SELECT fy_label, start_date, end_date, opening_cash, opening_bank, opening_due_to_nhq, opening_due_to_creditors, status FROM finance_fy WHERE fy_label = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $fyLabel);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if ($row && !isset($row['opening_due_to_creditors'])) {
        $row['opening_due_to_creditors'] = 0;
    }
    return $row ?: null;
}

/** Current calendar FY label (open or not yet created). */
function finance_fy_current_label(mysqli $conn): string
{
    return finance_fy_label_for_date($conn, date('Y-m-d'));
}

/**
 * Persist opening balances on finance_fy and sync ledger opening/adjustment entries
 * so cash/bank/NHQ balances reflect the seeded amounts when books allow it.
 */
function finance_set_opening_balances(
    mysqli $conn,
    string $fyLabel,
    float $openingCash,
    float $openingBank,
    float $openingDueToNhq,
    float $openingDueToCreditors = 0.0
): bool {
    ensure_finance_schema($conn);
    $fyLabel = trim($fyLabel);
    if ($fyLabel === '') {
        return false;
    }
    $openingCash = round(max(0.0, $openingCash), 2);
    $openingBank = round(max(0.0, $openingBank), 2);
    $openingDueToNhq = round(max(0.0, $openingDueToNhq), 2);
    $openingDueToCreditors = round(max(0.0, $openingDueToCreditors), 2);

    finance_ensure_fy($conn, $fyLabel);
    // Store openings and ensure this FY is open (UPDATE by label only — do not require prior open status).
    $u = $conn->prepare('UPDATE finance_fy SET opening_cash=?, opening_bank=?, opening_due_to_nhq=?, opening_due_to_creditors=?, status=\'open\', closed_by=NULL, closed_at=NULL WHERE fy_label=?');
    if (!$u) {
        return false;
    }
    $u->bind_param('dddds', $openingCash, $openingBank, $openingDueToNhq, $openingDueToCreditors, $fyLabel);
    $ok = $u->execute() && $u->affected_rows >= 0;
    $u->close();
    if (!$ok) {
        return false;
    }

    $dates = finance_fy_dates($conn, $fyLabel);
    $entryDate = $dates['start'];
    // Ledger rows use the date-derived FY label (same as finance_ledger_post).
    $ledgerFy = finance_fy_label_for_date($conn, $entryDate);
    finance_ensure_fy($conn, $ledgerFy);
    finance_sync_opening_ledger($conn, 'cash_on_hand', $openingCash, $ledgerFy, $entryDate, 'Opening cash FY ' . $fyLabel);
    finance_sync_opening_ledger($conn, 'bank', $openingBank, $ledgerFy, $entryDate, 'Opening bank FY ' . $fyLabel);
    finance_sync_opening_ledger($conn, 'due_to_nhq', $openingDueToNhq, $ledgerFy, $entryDate, 'Opening Due to NHQ FY ' . $fyLabel);
    finance_sync_opening_ledger($conn, 'due_to_creditors', $openingDueToCreditors, $ledgerFy, $entryDate, 'Opening Due to creditors FY ' . $fyLabel);
    return true;
}

/** Net amount already booked as opening (+ opening adjustments) for an account in an FY. */
function finance_opening_ledger_net(mysqli $conn, string $account, string $fyLabel): float
{
    $sql = "SELECT COALESCE(SUM(CASE WHEN direction='in' THEN amount ELSE -amount END), 0)
            FROM finance_ledger_entry
            WHERE account_code = ?
              AND fy_label = ?
              AND (
                entry_type = 'opening'
                OR (entry_type = 'adjustment' AND description LIKE 'Opening balance adjustment%')
              )";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return 0.0;
    }
    $stmt->bind_param('ss', $account, $fyLabel);
    $stmt->execute();
    $stmt->bind_result($net);
    $stmt->fetch();
    $stmt->close();
    return round((float) $net, 2);
}

function finance_sync_opening_ledger(
    mysqli $conn,
    string $account,
    float $desired,
    string $fyLabel,
    string $entryDate,
    string $openingDescription
): void {
    $desired = round(max(0.0, $desired), 2);
    $current = finance_opening_ledger_net($conn, $account, $fyLabel);
    $delta = round($desired - $current, 2);
    if (abs($delta) < 0.005) {
        return;
    }

    // First seed: only post into an empty account so we do not inflate live activity.
    if (abs($current) < 0.005) {
        if ($desired > 0 && abs(finance_account_balance($conn, $account)) < 0.005) {
            finance_ledger_post($conn, $account, 'in', $desired, 'opening', $openingDescription, $entryDate, 'fy', null);
        }
        return;
    }

    $dir = $delta > 0 ? 'in' : 'out';
    finance_ledger_post(
        $conn,
        $account,
        $dir,
        abs($delta),
        'adjustment',
        'Opening balance adjustment FY ' . $fyLabel,
        $entryDate,
        'fy',
        null
    );
}

function finance_account_balance(mysqli $conn, string $code): float
{
    ensure_finance_schema($conn);
    $stmt = $conn->prepare('SELECT current_balance FROM finance_account WHERE code = ? LIMIT 1');
    if (!$stmt) {
        return 0.0;
    }
    $stmt->bind_param('s', $code);
    $stmt->execute();
    $stmt->bind_result($bal);
    $ok = $stmt->fetch();
    $stmt->close();
    return $ok ? (float) $bal : 0.0;
}

function finance_balances(mysqli $conn): array
{
    $bankCode = function_exists('finance_bank_primary_ops') ? finance_bank_primary_ops($conn) : 'bank';
    return [
        'cash_on_hand' => finance_account_balance($conn, 'cash_on_hand'),
        'bank' => finance_account_balance($conn, $bankCode),
        'due_to_nhq' => finance_account_balance($conn, 'due_to_nhq'),
        'due_to_creditors' => finance_account_balance($conn, 'due_to_creditors'),
    ];
}

/**
 * Bank funds available to draw into cash (bank minus Due to NHQ reserved in bank).
 */
function finance_unrestricted_headroom(mysqli $conn): float
{
    $b = finance_balances($conn);
    return max(0.0, $b['bank'] - $b['due_to_nhq']);
}

/** Cash available to spend via payment voucher. */
function finance_cash_spendable(mysqli $conn): float
{
    return max(0.0, finance_account_balance($conn, 'cash_on_hand'));
}

function finance_next_doc_no(mysqli $conn, string $prefix, string $table, string $column): string
{
    $year = date('Y');
    $like = $prefix . '-' . $year . '-%';
    $sql = "SELECT {$column} FROM {$table} WHERE {$column} LIKE ? ORDER BY {$column} DESC LIMIT 1";
    $stmt = $conn->prepare($sql);
    $seq = 1;
    if ($stmt) {
        $stmt->bind_param('s', $like);
        $stmt->execute();
        $stmt->bind_result($last);
        if ($stmt->fetch() && preg_match('/-(\d+)$/', (string) $last, $m)) {
            $seq = (int) $m[1] + 1;
        }
        $stmt->close();
    }
    return sprintf('%s-%s-%05d', $prefix, $year, $seq);
}

/**
 * Post to one account and update cached balance. Returns entry id or 0.
 * Liability due_to_nhq: direction 'in' increases amount owed; 'out' decreases.
 */
function finance_ledger_post(
    mysqli $conn,
    string $account,
    string $direction,
    float $amount,
    string $entryType,
    string $description,
    string $entryDate,
    ?string $refType = null,
    ?int $refId = null,
    ?int $reversesId = null
): int {
    ensure_finance_schema($conn);
    $amount = round($amount, 2);
    if ($amount <= 0) {
        return 0;
    }
    $fy = finance_fy_label_for_date($conn, $entryDate);
    finance_ensure_fy($conn, $fy);
    $bal = finance_account_balance($conn, $account);
    if ($direction === 'in') {
        $bal += $amount;
    } else {
        $bal -= $amount;
    }
    $entryNo = finance_next_doc_no($conn, 'KS-LE', 'finance_ledger_entry', 'entry_no');
    $by = finance_actor();
    $refTypeVal = $refType !== null && $refType !== '' ? $refType : null;
    $refIdVal = $refId !== null && $refId > 0 ? (int) $refId : null;
    $revVal = $reversesId !== null && $reversesId > 0 ? (int) $reversesId : null;
    $refTypeSql = $refTypeVal !== null ? '\'' . $conn->real_escape_string($refTypeVal) . '\'' : 'NULL';
    $refIdSql = $refIdVal !== null ? (string) $refIdVal : 'NULL';
    $revSql = $revVal !== null ? (string) $revVal : 'NULL';
    $sql = 'INSERT INTO finance_ledger_entry
        (entry_no, entry_date, fy_label, account_code, direction, amount, balance_after, entry_type, ref_type, ref_id, reverses_entry_id, description, recorded_by)
        VALUES (
        \'' . $conn->real_escape_string($entryNo) . '\',
        \'' . $conn->real_escape_string($entryDate) . '\',
        \'' . $conn->real_escape_string($fy) . '\',
        \'' . $conn->real_escape_string($account) . '\',
        \'' . $conn->real_escape_string($direction) . '\',
        ' . (float) $amount . ',
        ' . (float) $bal . ',
        \'' . $conn->real_escape_string($entryType) . '\',
        ' . $refTypeSql . ',
        ' . $refIdSql . ',
        ' . $revSql . ',
        \'' . $conn->real_escape_string($description) . '\',
        \'' . $conn->real_escape_string($by) . '\'
        )';
    if (!$conn->query($sql)) {
        return 0;
    }
    $id = (int) $conn->insert_id;
    if ($id > 0 && function_exists('finance_bank_id_for_ops') && column_exists($conn, 'finance_ledger_entry', 'bank_account_id')) {
        $taggedBank = finance_bank_id_for_ops($conn, $account);
        if ($taggedBank > 0) {
            $conn->query('UPDATE finance_ledger_entry SET bank_account_id = ' . (int) $taggedBank . ' WHERE id = ' . (int) $id);
        }
    }
    $upd = $conn->prepare('UPDATE finance_account SET current_balance = ? WHERE code = ?');
    if ($upd) {
        $upd->bind_param('ds', $bal, $account);
        $upd->execute();
        $upd->close();
    }
    if (function_exists('finance_coa_bridge_ops_entry')) {
        finance_coa_bridge_ops_entry(
            $conn,
            $account,
            $direction,
            $amount,
            $entryType,
            $description,
            $entryDate,
            $refTypeVal,
            $refIdVal
        );
    }
    return $id;
}

function finance_deposit_to_bank(mysqli $conn, float $amount, string $date, string $description, int $bankAccountId = 0): array
{
    ensure_finance_schema($conn);
    $resolved = function_exists('finance_bank_resolve') ? finance_bank_resolve($conn, $bankAccountId, true) : ['ok' => true, 'account' => ['id' => 0, 'ops_code' => 'bank', 'coa_code' => '1110']];
    if (empty($resolved['ok'])) {
        return $resolved;
    }
    $bankAccount = $resolved['account'];
    $bankOps = (string) ($bankAccount['ops_code'] ?? 'bank');
    $bankCoa = (string) ($bankAccount['coa_code'] ?? '1110');
    if ($bankCoa === '') {
        $bankCoa = '1110';
    }
    $amount = round($amount, 2);
    $cash = finance_account_balance($conn, 'cash_on_hand');
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Enter a positive amount.'];
    }
    if ($amount > $cash + 0.0001) {
        return ['ok' => false, 'error' => 'Not enough cash on hand (' . finance_lkr($cash) . ').'];
    }
    $description = trim($description);
    if ($description === '') {
        return ['ok' => false, 'error' => 'Enter the purpose of this bank deposit.'];
    }
    $conn->begin_transaction();
    if (function_exists('finance_coa_bridge_suppress')) {
        finance_coa_bridge_suppress();
    }
    $cashId = finance_ledger_post($conn, 'cash_on_hand', 'out', $amount, 'bank_deposit', $description, $date, 'bank_transfer', null);
    $bankId = finance_ledger_post($conn, $bankOps, 'in', $amount, 'bank_deposit', $description, $date, 'bank_transfer', null);
    if (function_exists('finance_coa_bridge_resume')) {
        finance_coa_bridge_resume();
    }
    if ($cashId <= 0 || $bankId <= 0) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not post the deposit.'];
    }
    $by = finance_actor();
    $kind = 'deposit';
    $stmt = $conn->prepare('INSERT INTO finance_bank_transfer (transfer_date, amount, description, transfer_kind, cash_entry_id, bank_entry_id, recorded_by) VALUES (?,?,?,?,?,?,?)');
    if (!$stmt) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not save the deposit.'];
    }
    $stmt->bind_param('sdssiis', $date, $amount, $description, $kind, $cashId, $bankId, $by);
    if (!$stmt->execute()) {
        $stmt->close();
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not save the deposit.'];
    }
    $tid = (int) $stmt->insert_id;
    $stmt->close();
    $conn->query('UPDATE finance_ledger_entry SET ref_id = ' . (int) $tid . ' WHERE id IN (' . (int) $cashId . ',' . (int) $bankId . ')');
    if ((int) ($bankAccount['id'] ?? 0) > 0 && column_exists($conn, 'finance_bank_transfer', 'bank_account_id')) {
        $conn->query('UPDATE finance_bank_transfer SET bank_account_id = ' . (int) $bankAccount['id'] . ' WHERE id = ' . (int) $tid);
    }
    $conn->commit();
    if (function_exists('finance_coa_bridge_pair')) {
        finance_coa_bridge_pair($conn, $date, $bankCoa, '1010', $amount, $description, 'bridge', 'bank_transfer', $tid);
    }
    finance_audit($conn, 'bank.deposit', 'bank_transfer', $tid, ['amount' => $amount, 'description' => $description, 'bank_account_id' => (int) ($bankAccount['id'] ?? 0)]);
    return ['ok' => true, 'id' => $tid];
}

/**
 * Draw cash from the district bank into cash on hand (ATM / counter withdrawal for spending).
 * Does not create a payment voucher — spend cash later via payment voucher approval.
 */
function finance_draw_cash_from_bank(mysqli $conn, float $amount, string $date, string $description, int $bankAccountId = 0): array
{
    ensure_finance_schema($conn);
    $resolved = function_exists('finance_bank_resolve') ? finance_bank_resolve($conn, $bankAccountId, true) : ['ok' => true, 'account' => ['id' => 0, 'ops_code' => 'bank', 'coa_code' => '1110', 'is_primary' => 1]];
    if (empty($resolved['ok'])) {
        return $resolved;
    }
    $bankAccount = $resolved['account'];
    $bankOps = (string) ($bankAccount['ops_code'] ?? 'bank');
    $bankCoa = (string) ($bankAccount['coa_code'] ?? '1110');
    if ($bankCoa === '') {
        $bankCoa = '1110';
    }
    $amount = round($amount, 2);
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Enter a positive amount.'];
    }
    $description = trim($description);
    if ($description === '') {
        return ['ok' => false, 'error' => 'Enter the purpose of this cash draw.'];
    }
    $bank = finance_account_balance($conn, $bankOps);
    if ($amount > $bank + 0.0001) {
        return ['ok' => false, 'error' => 'Not enough bank balance (' . finance_lkr($bank) . ').'];
    }
    if ((int) ($bankAccount['is_primary'] ?? 1) === 1) {
        $headroom = finance_unrestricted_headroom($conn);
        if ($amount > $headroom + 0.0001) {
            return ['ok' => false, 'error' => 'This would use bank funds reserved as Due to NHQ. Unrestricted headroom is ' . finance_lkr($headroom) . '.'];
        }
    }
    $conn->begin_transaction();
    if (function_exists('finance_coa_bridge_suppress')) {
        finance_coa_bridge_suppress();
    }
    $bankId = finance_ledger_post($conn, $bankOps, 'out', $amount, 'cash_draw', $description, $date, 'bank_transfer', null);
    $cashId = finance_ledger_post($conn, 'cash_on_hand', 'in', $amount, 'cash_draw', $description, $date, 'bank_transfer', null);
    if (function_exists('finance_coa_bridge_resume')) {
        finance_coa_bridge_resume();
    }
    if ($cashId <= 0 || $bankId <= 0) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not post the cash draw.'];
    }
    $by = finance_actor();
    $kind = 'cash_draw';
    $stmt = $conn->prepare('INSERT INTO finance_bank_transfer (transfer_date, amount, description, transfer_kind, cash_entry_id, bank_entry_id, recorded_by) VALUES (?,?,?,?,?,?,?)');
    if (!$stmt) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not save the cash draw.'];
    }
    $stmt->bind_param('sdssiis', $date, $amount, $description, $kind, $cashId, $bankId, $by);
    if (!$stmt->execute()) {
        $stmt->close();
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not save the cash draw.'];
    }
    $tid = (int) $stmt->insert_id;
    $stmt->close();
    $conn->query('UPDATE finance_ledger_entry SET ref_id = ' . (int) $tid . ' WHERE id IN (' . (int) $cashId . ',' . (int) $bankId . ')');
    if ((int) ($bankAccount['id'] ?? 0) > 0 && column_exists($conn, 'finance_bank_transfer', 'bank_account_id')) {
        $conn->query('UPDATE finance_bank_transfer SET bank_account_id = ' . (int) $bankAccount['id'] . ' WHERE id = ' . (int) $tid);
    }
    $conn->commit();
    if (function_exists('finance_coa_bridge_pair')) {
        finance_coa_bridge_pair($conn, $date, '1010', $bankCoa, $amount, $description, 'bridge', 'bank_transfer', $tid);
    }
    finance_audit($conn, 'bank.cash_draw', 'bank_transfer', $tid, ['amount' => $amount, 'description' => $description, 'bank_account_id' => (int) ($bankAccount['id'] ?? 0)]);
    return ['ok' => true, 'id' => $tid];
}

/**
 * Deduct a bank charge / fee from the district bank account (statement debit).
 */
function finance_record_bank_charge(mysqli $conn, float $amount, string $date, string $description, int $bankAccountId = 0): array
{
    ensure_finance_schema($conn);
    $resolved = function_exists('finance_bank_resolve') ? finance_bank_resolve($conn, $bankAccountId, false) : ['ok' => true, 'account' => ['id' => 0, 'ops_code' => 'bank']];
    if (empty($resolved['ok'])) {
        return $resolved;
    }
    $bankAccount = $resolved['account'];
    $bankOps = (string) ($bankAccount['ops_code'] ?? 'bank');
    $amount = round($amount, 2);
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Enter a positive amount.'];
    }
    $description = trim($description);
    if ($description === '') {
        return ['ok' => false, 'error' => 'Enter what this bank charge is for.'];
    }
    $bank = finance_account_balance($conn, $bankOps);
    if ($amount > $bank + 0.0001) {
        return ['ok' => false, 'error' => 'Not enough bank balance (' . finance_lkr($bank) . ').'];
    }
    $conn->begin_transaction();
    $bankId = finance_ledger_post(
        $conn,
        $bankOps,
        'out',
        $amount,
        'bank_charge',
        $description,
        $date,
        'bank_transfer',
        null
    );
    if ($bankId <= 0) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not post the bank charge.'];
    }
    $by = finance_actor();
    $kind = 'bank_charge';
    $amountStr = number_format($amount, 2, '.', '');
    $esc = static function (string $s) use ($conn): string {
        return $conn->real_escape_string($s);
    };
    $sql = 'INSERT INTO finance_bank_transfer (transfer_date, amount, description, transfer_kind, cash_entry_id, bank_entry_id, recorded_by) VALUES ('
        . '\'' . $esc($date) . '\','
        . $amountStr . ','
        . '\'' . $esc(mb_substr($description, 0, 255)) . '\','
        . '\'' . $esc($kind) . '\','
        . 'NULL,'
        . (int) $bankId . ','
        . '\'' . $esc($by) . '\')';
    if (!$conn->query($sql)) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not save the bank charge.'];
    }
    $tid = (int) $conn->insert_id;
    $conn->query('UPDATE finance_ledger_entry SET ref_id = ' . (int) $tid . ' WHERE id = ' . (int) $bankId);
    if ((int) ($bankAccount['id'] ?? 0) > 0 && column_exists($conn, 'finance_bank_transfer', 'bank_account_id')) {
        $conn->query('UPDATE finance_bank_transfer SET bank_account_id = ' . (int) $bankAccount['id'] . ' WHERE id = ' . (int) $tid);
    }
    $conn->commit();
    finance_audit($conn, 'bank.charge', 'bank_transfer', $tid, ['amount' => $amount, 'description' => $description, 'bank_account_id' => (int) ($bankAccount['id'] ?? 0)]);
    return ['ok' => true, 'id' => $tid];
}

/**
 * Credit bank interest into the district bank account (statement credit).
 */
function finance_record_bank_interest(mysqli $conn, float $amount, string $date, string $description, int $bankAccountId = 0): array
{
    ensure_finance_schema($conn);
    $resolved = function_exists('finance_bank_resolve') ? finance_bank_resolve($conn, $bankAccountId, false) : ['ok' => true, 'account' => ['id' => 0, 'ops_code' => 'bank']];
    if (empty($resolved['ok'])) {
        return $resolved;
    }
    $bankAccount = $resolved['account'];
    $bankOps = (string) ($bankAccount['ops_code'] ?? 'bank');
    $amount = round($amount, 2);
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Enter a positive amount.'];
    }
    $description = trim($description);
    if ($description === '') {
        return ['ok' => false, 'error' => 'Enter a note for this bank interest credit.'];
    }
    $conn->begin_transaction();
    $bankId = finance_ledger_post(
        $conn,
        $bankOps,
        'in',
        $amount,
        'bank_interest',
        $description,
        $date,
        'bank_transfer',
        null
    );
    if ($bankId <= 0) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not post the bank interest.'];
    }
    $by = finance_actor();
    $kind = 'bank_interest';
    $amountStr = number_format($amount, 2, '.', '');
    $esc = static function (string $s) use ($conn): string {
        return $conn->real_escape_string($s);
    };
    $sql = 'INSERT INTO finance_bank_transfer (transfer_date, amount, description, transfer_kind, cash_entry_id, bank_entry_id, recorded_by) VALUES ('
        . '\'' . $esc($date) . '\','
        . $amountStr . ','
        . '\'' . $esc(mb_substr($description, 0, 255)) . '\','
        . '\'' . $esc($kind) . '\','
        . 'NULL,'
        . (int) $bankId . ','
        . '\'' . $esc($by) . '\')';
    if (!$conn->query($sql)) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not save the bank interest.'];
    }
    $tid = (int) $conn->insert_id;
    $conn->query('UPDATE finance_ledger_entry SET ref_id = ' . (int) $tid . ' WHERE id = ' . (int) $bankId);
    if ((int) ($bankAccount['id'] ?? 0) > 0 && column_exists($conn, 'finance_bank_transfer', 'bank_account_id')) {
        $conn->query('UPDATE finance_bank_transfer SET bank_account_id = ' . (int) $bankAccount['id'] . ' WHERE id = ' . (int) $tid);
    }
    $conn->commit();
    finance_audit($conn, 'bank.interest', 'bank_transfer', $tid, ['amount' => $amount, 'description' => $description, 'bank_account_id' => (int) ($bankAccount['id'] ?? 0)]);
    return ['ok' => true, 'id' => $tid];
}

/**
 * Normalize and validate payee fields for withdrawals / vouchers.
 * @return array{ok:bool,error?:string,payee?:array<string,string>}
 */
function finance_normalize_payee(array $raw): array
{
    $payee = [
        'name' => mb_substr(trim((string) ($raw['name'] ?? '')), 0, 200),
        'address' => mb_substr(trim((string) ($raw['address'] ?? '')), 0, 255),
        'phone' => mb_substr(trim((string) ($raw['phone'] ?? '')), 0, 40),
        'email' => mb_substr(trim((string) ($raw['email'] ?? '')), 0, 120),
        'nic' => mb_strtoupper(mb_substr(trim((string) ($raw['nic'] ?? '')), 0, 20)),
        'bank_details' => mb_substr(trim((string) ($raw['bank_details'] ?? '')), 0, 255),
    ];
    if ($payee['name'] === '') {
        return ['ok' => false, 'error' => 'Enter the name.'];
    }
    if ($payee['address'] === '') {
        return ['ok' => false, 'error' => 'Enter the address.'];
    }
    if ($payee['phone'] === '') {
        return ['ok' => false, 'error' => 'Enter the contact number.'];
    }
    if ($payee['nic'] === '') {
        return ['ok' => false, 'error' => 'Enter the NIC.'];
    }
    if (!preg_match('/^([0-9]{9}[VX]|[0-9]{12})$/i', $payee['nic'])) {
        return ['ok' => false, 'error' => 'NIC must be 9 digits + V/X, or 12 digits.'];
    }
    if ($payee['email'] !== '' && !filter_var($payee['email'], FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Enter a valid email, or leave it blank.'];
    }
    return ['ok' => true, 'payee' => $payee];
}

function finance_payee_details_summary(array $payee): string
{
    $bits = [];
    if (!empty($payee['nic'])) {
        $bits[] = 'NIC ' . $payee['nic'];
    }
    if (!empty($payee['phone'])) {
        $bits[] = 'Tel ' . $payee['phone'];
    }
    if (!empty($payee['email'])) {
        $bits[] = $payee['email'];
    }
    return mb_substr(implode(' · ', $bits), 0, 255);
}

function finance_credit_note_get(mysqli $conn, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    ensure_finance_schema($conn);
    $stmt = $conn->prepare(
        'SELECT id, credit_no, credit_date, fy_label, amount, amount_outstanding,
                creditor_name, creditor_address, creditor_phone, creditor_email, creditor_nic, creditor_bank_details,
                purpose, notes, status, cash_entry_id, liability_entry_id, recorded_by, recorded_at,
                void_reason, voided_by, voided_at
         FROM finance_credit_note WHERE id = ? LIMIT 1'
    );
    if (!$stmt) {
        // Fallback for older installs missing newer columns.
        $stmt = $conn->prepare('SELECT * FROM finance_credit_note WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$row) {
        return null;
    }
    return finance_credit_note_repair_zero_amount($conn, $row);
}

/**
 * Repair credit notes where ledger posted correctly but amount columns saved as 0
 * (mysqli DECIMAL bind edge-case on some hosts).
 *
 * @param array<string,mixed> $row
 * @return array<string,mixed>
 */
function finance_credit_note_repair_zero_amount(mysqli $conn, array $row): array
{
    $amount = (float) ($row['amount'] ?? 0);
    $outstanding = (float) ($row['amount_outstanding'] ?? 0);
    if ($amount > 0.009) {
        return $row;
    }
    $cashId = (int) ($row['cash_entry_id'] ?? 0);
    $liabId = (int) ($row['liability_entry_id'] ?? 0);
    $ledgerAmount = 0.0;
    foreach ([$cashId, $liabId] as $entryId) {
        if ($entryId <= 0) {
            continue;
        }
        $stmt = $conn->prepare('SELECT amount FROM finance_ledger_entry WHERE id = ? LIMIT 1');
        if (!$stmt) {
            continue;
        }
        $stmt->bind_param('i', $entryId);
        $stmt->execute();
        $stmt->bind_result($ledgerAmt);
        if ($stmt->fetch()) {
            $ledgerAmount = round((float) $ledgerAmt, 2);
        }
        $stmt->close();
        if ($ledgerAmount > 0.009) {
            break;
        }
    }
    if ($ledgerAmount <= 0.009) {
        return $row;
    }
    $id = (int) ($row['id'] ?? 0);
    $status = (string) ($row['status'] ?? '');
    // Fully open notes: restore both amount and outstanding from the ledger.
    $newOutstanding = $outstanding;
    if (in_array($status, ['open', ''], true) && $outstanding < 0.01) {
        $newOutstanding = $ledgerAmount;
    }
    if ($id > 0) {
        $amountStr = number_format($ledgerAmount, 2, '.', '');
        $outStr = number_format($newOutstanding, 2, '.', '');
        $conn->query(
            'UPDATE finance_credit_note SET amount = ' . $amountStr
            . ', amount_outstanding = ' . $outStr
            . ' WHERE id = ' . (int) $id . ' AND amount < 0.01'
        );
    }
    $row['amount'] = $ledgerAmount;
    $row['amount_outstanding'] = $newOutstanding;
    return $row;
}

/** @return list<array<string,mixed>> */
function finance_credit_notes_list(mysqli $conn, int $limit = 100, bool $openOnly = false): array
{
    ensure_finance_schema($conn);
    // Heal any zero-amount notes before filtering open/outstanding lists.
    $broken = @$conn->query(
        "SELECT id, credit_no, credit_date, fy_label, amount, amount_outstanding,
                creditor_name, creditor_address, creditor_phone, creditor_email, creditor_nic, creditor_bank_details,
                purpose, notes, status, cash_entry_id, liability_entry_id, recorded_by, recorded_at,
                void_reason, voided_by, voided_at
         FROM finance_credit_note
         WHERE amount < 0.01 AND status <> 'void'
         ORDER BY id DESC LIMIT 50"
    );
    while ($broken && ($brow = $broken->fetch_assoc())) {
        finance_credit_note_repair_zero_amount($conn, $brow);
    }
    if ($broken) {
        $broken->free();
    }
    $limit = max(1, min(500, $limit));
    $sql = $openOnly
        ? "SELECT * FROM finance_credit_note WHERE status IN ('open','partially_settled') AND amount_outstanding > 0.009 ORDER BY id DESC LIMIT {$limit}"
        : "SELECT * FROM finance_credit_note ORDER BY id DESC LIMIT {$limit}";
    $rows = [];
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
 * Issue a staff credit note: personal cash into till + Due to creditors liability.
 *
 * @param array<string,string> $creditorRaw
 */
function finance_issue_credit_note(
    mysqli $conn,
    float $amount,
    string $date,
    string $purpose,
    array $creditorRaw,
    string $notes = ''
): array {
    ensure_finance_schema($conn);
    $amount = round($amount, 2);
    $purpose = trim($purpose);
    $notes = mb_substr(trim($notes), 0, 255);
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Enter a positive amount.'];
    }
    if ($purpose === '') {
        return ['ok' => false, 'error' => 'Enter the project / event purpose for this credit note.'];
    }
    $creditorCheck = finance_normalize_payee($creditorRaw);
    if (empty($creditorCheck['ok'])) {
        return ['ok' => false, 'error' => $creditorCheck['error'] ?? 'Creditor details are incomplete.'];
    }
    /** @var array<string,string> $creditor */
    $creditor = $creditorCheck['payee'];
    $fy = finance_fy_label_for_date($conn, $date);
    finance_ensure_fy($conn, $fy);
    $creditNo = finance_next_doc_no($conn, 'KS-CN', 'finance_credit_note', 'credit_no');
    $by = finance_actor();

    $conn->begin_transaction();
    $cashId = finance_ledger_post(
        $conn,
        'cash_on_hand',
        'in',
        $amount,
        'staff_credit',
        'Credit note ' . $creditNo . ' — ' . $purpose,
        $date,
        'credit_note',
        null
    );
    $liabId = finance_ledger_post(
        $conn,
        'due_to_creditors',
        'in',
        $amount,
        'staff_credit',
        'Due to ' . $creditor['name'] . ' — ' . $creditNo,
        $date,
        'credit_note',
        null
    );
    if ($cashId <= 0 || $liabId <= 0) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not post credit note to the ledger.'];
    }

    $purposeSave = mb_substr($purpose, 0, 255);
    // Use empty strings (not PHP null) so mysqli bind_param stays reliable.
    // Bind DECIMAL amounts as strings — 'd' can store 0.00 on some PHP/MySQL builds.
    $emailSave = $creditor['email'];
    $bankSave = $creditor['bank_details'];
    $notesSave = $notes;
    $statusOpen = 'open';
    $amountStr = number_format($amount, 2, '.', '');
    $outstandingStr = $amountStr;
    $creditorName = $creditor['name'];
    $creditorAddress = $creditor['address'];
    $creditorPhone = $creditor['phone'];
    $creditorNic = $creditor['nic'];
    $esc = static function (string $s) use ($conn): string {
        return $conn->real_escape_string($s);
    };
    $emailSql = $emailSave === '' ? 'NULL' : ("'" . $esc($emailSave) . "'");
    $bankSql = $bankSave === '' ? 'NULL' : ("'" . $esc($bankSave) . "'");
    $notesSql = $notesSave === '' ? 'NULL' : ("'" . $esc($notesSave) . "'");
    $sql = 'INSERT INTO finance_credit_note
            (credit_no, credit_date, fy_label, amount, amount_outstanding,
             creditor_name, creditor_address, creditor_phone, creditor_email, creditor_nic, creditor_bank_details,
             purpose, notes, status, cash_entry_id, liability_entry_id, recorded_by)
         VALUES (
            \'' . $esc($creditNo) . '\',
            \'' . $esc($date) . '\',
            \'' . $esc($fy) . '\',
            ' . $amountStr . ',
            ' . $outstandingStr . ',
            \'' . $esc($creditorName) . '\',
            \'' . $esc($creditorAddress) . '\',
            \'' . $esc($creditorPhone) . '\',
            ' . $emailSql . ',
            \'' . $esc($creditorNic) . '\',
            ' . $bankSql . ',
            \'' . $esc($purposeSave) . '\',
            ' . $notesSql . ',
            \'' . $esc($statusOpen) . '\',
            ' . (int) $cashId . ',
            ' . (int) $liabId . ',
            \'' . $esc($by) . '\'
         )';
    if (!$conn->query($sql)) {
        error_log('finance_credit_note insert failed: ' . $conn->error);
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not save the credit note.'];
    }
    $id = (int) $conn->insert_id;
    if ($id <= 0) {
        $find = $conn->prepare('SELECT id FROM finance_credit_note WHERE credit_no = ? LIMIT 1');
        if ($find) {
            $find->bind_param('s', $creditNo);
            $find->execute();
            $findRes = $find->get_result();
            $found = $findRes ? $findRes->fetch_assoc() : null;
            $find->close();
            $id = (int) ($found['id'] ?? 0);
        }
    }
    if ($id <= 0) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not save the credit note.'];
    }
    // Read raw row before repair helper so we catch a true zero-amount insert.
    $check = $conn->prepare('SELECT credit_no, amount, creditor_name FROM finance_credit_note WHERE id = ? LIMIT 1');
    $verifyOk = false;
    if ($check) {
        $check->bind_param('i', $id);
        $check->execute();
        $checkRes = $check->get_result();
        $verify = $checkRes ? $checkRes->fetch_assoc() : null;
        $check->close();
        $verifyOk = $verify
            && trim((string) ($verify['creditor_name'] ?? '')) !== ''
            && trim((string) ($verify['credit_no'] ?? '')) === $creditNo
            && abs((float) ($verify['amount'] ?? 0) - $amount) < 0.01;
    }
    if (!$verifyOk) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Credit note was saved incompletely. Please try again.'];
    }
    $conn->query('UPDATE finance_ledger_entry SET ref_id = ' . (int) $id . ' WHERE id IN (' . (int) $cashId . ',' . (int) $liabId . ')');
    $conn->commit();
    finance_audit($conn, 'credit_note.issue', 'credit_note', $id, [
        'credit_no' => $creditNo,
        'amount' => $amount,
        'creditor' => $creditor['name'],
    ]);
    return ['ok' => true, 'id' => $id, 'credit_no' => $creditNo];
}

function finance_void_credit_note(mysqli $conn, int $id, string $reason): array
{
    ensure_finance_schema($conn);
    $row = finance_credit_note_get($conn, $id);
    if (!$row) {
        return ['ok' => false, 'error' => 'Credit note not found.'];
    }
    if (($row['status'] ?? '') === 'void') {
        return ['ok' => false, 'error' => 'Credit note is already void.'];
    }
    if (!in_array((string) ($row['status'] ?? ''), ['open'], true)
        || abs((float) $row['amount_outstanding'] - (float) $row['amount']) > 0.009) {
        return ['ok' => false, 'error' => 'Only fully open (unsettled) credit notes can be voided.'];
    }
    $reason = trim($reason);
    if ($reason === '') {
        return ['ok' => false, 'error' => 'Enter a void reason.'];
    }
    $amount = (float) $row['amount'];
    $date = date('Y-m-d');
    $by = finance_actor();
    $conn->begin_transaction();
    $cashRev = finance_ledger_post(
        $conn,
        'cash_on_hand',
        'out',
        $amount,
        'reversal',
        'Void credit note ' . $row['credit_no'],
        $date,
        'credit_note',
        $id,
        (int) ($row['cash_entry_id'] ?? 0) ?: null
    );
    $liabRev = finance_ledger_post(
        $conn,
        'due_to_creditors',
        'out',
        $amount,
        'reversal',
        'Void credit note ' . $row['credit_no'],
        $date,
        'credit_note',
        $id,
        (int) ($row['liability_entry_id'] ?? 0) ?: null
    );
    if ($cashRev <= 0 || $liabRev <= 0) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not reverse credit note ledger entries.'];
    }
    $stmt = $conn->prepare("UPDATE finance_credit_note SET status='void', amount_outstanding=0, void_reason=?, voided_by=?, voided_at=NOW() WHERE id=? AND status='open'");
    if (!$stmt) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not void credit note.'];
    }
    $stmt->bind_param('ssi', $reason, $by, $id);
    $stmt->execute();
    $ok = $stmt->affected_rows > 0;
    $stmt->close();
    if (!$ok) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not void credit note.'];
    }
    $conn->commit();
    finance_audit($conn, 'credit_note.void', 'credit_note', $id, ['reason' => $reason]);
    return ['ok' => true];
}

function finance_request_withdrawal(
    mysqli $conn,
    float $amount,
    string $date,
    string $description,
    string $purposeType,
    ?int $censusYear = null,
    array $payeeRaw = [],
    ?int $creditNoteId = null,
    string $payFrom = 'cash',
    int $bankAccountId = 0
): array {
    ensure_finance_schema($conn);
    $amount = round($amount, 2);
    $description = trim($description);
    $payFrom = $payFrom === 'bank' ? 'bank' : 'cash';
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Enter a positive amount.'];
    }
    if ($description === '') {
        return ['ok' => false, 'error' => 'Enter the purpose of this payment.'];
    }
    if (!in_array($purposeType, ['general', 'nhq_census', 'other_payment', 'staff_credit_settle'], true)) {
        return ['ok' => false, 'error' => 'Invalid purpose type.'];
    }

    $creditNote = null;
    if ($purposeType === 'staff_credit_settle') {
        $creditNoteId = (int) ($creditNoteId ?? 0);
        if ($creditNoteId <= 0) {
            return ['ok' => false, 'error' => 'Choose the staff credit note to settle.'];
        }
        $creditNote = finance_credit_note_get($conn, $creditNoteId);
        if (!$creditNote || !in_array((string) $creditNote['status'], ['open', 'partially_settled'], true)) {
            return ['ok' => false, 'error' => 'Selected credit note is not open for settlement.'];
        }
        $outstanding = (float) $creditNote['amount_outstanding'];
        if ($amount > $outstanding + 0.0001) {
            return ['ok' => false, 'error' => 'Amount exceeds credit note outstanding (' . finance_lkr($outstanding) . ').'];
        }
        // Prefill payee from creditor when request omits them.
        if (trim((string) ($payeeRaw['name'] ?? '')) === '') {
            $payeeRaw = [
                'name' => (string) $creditNote['creditor_name'],
                'address' => (string) $creditNote['creditor_address'],
                'phone' => (string) $creditNote['creditor_phone'],
                'email' => (string) ($creditNote['creditor_email'] ?? ''),
                'nic' => (string) $creditNote['creditor_nic'],
                'bank_details' => (string) ($creditNote['creditor_bank_details'] ?? ''),
            ];
        }
        $censusYear = null;
    }

    $payeeCheck = finance_normalize_payee($payeeRaw);
    if (empty($payeeCheck['ok'])) {
        return ['ok' => false, 'error' => $payeeCheck['error'] ?? 'Payee details are incomplete.'];
    }
    /** @var array<string,string> $payee */
    $payee = $payeeCheck['payee'];
    if ($purposeType === 'nhq_census') {
        if ($censusYear === null || $censusYear < 1900) {
            return ['ok' => false, 'error' => 'Choose the census year for the NHQ remittance.'];
        }
        if (function_exists('census_collection_status') && census_collection_status($conn, $censusYear) !== 'finished') {
            return ['ok' => false, 'error' => 'NHQ remittance is allowed only after census collection for that year is finished.'];
        }
        $outstanding = function_exists('census_nhq_outstanding') ? census_nhq_outstanding($conn, $censusYear) : 0.0;
        if ($amount > $outstanding + 0.0001) {
            return ['ok' => false, 'error' => 'Amount exceeds outstanding due to NHQ for ' . $censusYear . ' (' . finance_lkr($outstanding) . ').'];
        }
        $creditNoteId = null;
    } elseif ($purposeType !== 'staff_credit_settle') {
        $censusYear = null;
        $creditNoteId = null;
    }

    $payBank = null;
    if ($payFrom === 'bank') {
        $resolvedBank = function_exists('finance_bank_resolve')
            ? finance_bank_resolve($conn, $bankAccountId, true)
            : ['ok' => true, 'account' => ['id' => 0, 'ops_code' => 'bank', 'is_primary' => 1]];
        if (empty($resolvedBank['ok'])) {
            return $resolvedBank;
        }
        $payBank = $resolvedBank['account'];
        $bank = finance_account_balance($conn, (string) ($payBank['ops_code'] ?? 'bank'));
        if ($amount > $bank + 0.0001) {
            return ['ok' => false, 'error' => 'Not enough bank balance (' . finance_lkr($bank) . ').'];
        }
        if ((int) ($payBank['is_primary'] ?? 1) === 1) {
            $headroom = finance_unrestricted_headroom($conn);
            if ($amount > $headroom + 0.0001) {
                return ['ok' => false, 'error' => 'This would use bank funds reserved as Due to NHQ. Unrestricted headroom is ' . finance_lkr($headroom) . '.'];
            }
        }
    } else {
        $cash = finance_cash_spendable($conn);
        if ($amount > $cash + 0.0001) {
            return ['ok' => false, 'error' => 'Not enough cash on hand (' . finance_lkr($cash) . '). Draw cash from the bank or issue a credit note first.'];
        }
    }
    $by = finance_actor();
    $cySql = $censusYear === null ? 'NULL' : (string) (int) $censusYear;
    $cnSql = ($creditNoteId !== null && $creditNoteId > 0) ? (string) (int) $creditNoteId : 'NULL';
    $esc = static function (string $s) use ($conn): string {
        return $conn->real_escape_string($s);
    };
    $emailSql = $payee['email'] === '' ? 'NULL' : ("'" . $esc($payee['email']) . "'");
    $bankSql = $payee['bank_details'] === '' ? 'NULL' : ("'" . $esc($payee['bank_details']) . "'");
    $hasCnCol = column_exists($conn, 'finance_withdrawal', 'credit_note_id');
    $hasPayFrom = column_exists($conn, 'finance_withdrawal', 'pay_from');
    $hasBankCol = column_exists($conn, 'finance_withdrawal', 'bank_account_id');
    $bankIdSql = ($payBank && (int) ($payBank['id'] ?? 0) > 0) ? (string) (int) $payBank['id'] : 'NULL';
    $sql = 'INSERT INTO finance_withdrawal
        (request_date, amount, description, purpose_type, census_year'
        . ($hasCnCol ? ', credit_note_id' : '')
        . ($hasPayFrom ? ', pay_from' : '')
        . ($hasBankCol ? ', bank_account_id' : '') . ',
         payee_name, payee_address, payee_phone, payee_email, payee_nic, payee_bank_details,
         status, requested_by)
        VALUES (
        \'' . $esc($date) . '\',
        ' . (float) $amount . ',
        \'' . $esc($description) . '\',
        \'' . $esc($purposeType) . '\',
        ' . $cySql . ','
        . ($hasCnCol ? ' ' . $cnSql . ',' : '')
        . ($hasPayFrom ? ' \'' . $esc($payFrom) . '\',' : '')
        . ($hasBankCol ? ' ' . $bankIdSql . ',' : '') . '
        \'' . $esc($payee['name']) . '\',
        \'' . $esc($payee['address']) . '\',
        \'' . $esc($payee['phone']) . '\',
        ' . $emailSql . ',
        \'' . $esc($payee['nic']) . '\',
        ' . $bankSql . ',
        \'pending_auth\',
        \'' . $esc($by) . '\'
        )';
    if (!$conn->query($sql)) {
        error_log('finance_withdrawal insert failed: ' . $conn->error);
        return ['ok' => false, 'error' => 'Could not create the request.'];
    }
    $id = (int) $conn->insert_id;
    finance_audit($conn, 'withdrawal.request', 'withdrawal', $id, [
        'amount' => $amount,
        'purpose' => $purposeType,
        'payee_name' => $payee['name'],
        'payee_nic' => $payee['nic'],
        'credit_note_id' => $creditNoteId,
    ]);
    return ['ok' => true, 'id' => $id];
}

function finance_authorize_withdrawal(mysqli $conn, int $id): array
{
    $row = finance_withdrawal_get($conn, $id);
    if (!$row) {
        return ['ok' => false, 'error' => 'Withdrawal not found.'];
    }
    if ($row['status'] !== 'pending_auth') {
        return ['ok' => false, 'error' => 'This request is not waiting for authorization.'];
    }
    if (strcasecmp((string) $row['requested_by'], finance_actor()) === 0 && !(function_exists('role_is_admin') && role_is_admin(app_role()))) {
        return ['ok' => false, 'error' => 'You cannot authorize your own request.'];
    }
    $by = finance_actor();
    global $conn_wdb;
    $wdb = (isset($conn_wdb) && $conn_wdb instanceof mysqli) ? $conn_wdb : null;
    $authDisp = finance_actor_display($wdb, 'Authoriser');
    $label = $authDisp['title'] !== '' ? mb_substr($authDisp['title'], 0, 80) : 'Authoriser';
    $stmt = $conn->prepare('UPDATE finance_withdrawal SET status=\'authorized\', authorized_by=?, authorized_at=NOW(), authorizer_role_label=? WHERE id=? AND status=\'pending_auth\'');
    $stmt->bind_param('ssi', $by, $label, $id);
    $stmt->execute();
    $ok = $stmt->affected_rows > 0;
    $stmt->close();
    if (!$ok) {
        return ['ok' => false, 'error' => 'Could not authorize.'];
    }
    // Move to pending_dc
    $conn->query('UPDATE finance_withdrawal SET status=\'pending_dc\' WHERE id=' . (int) $id);
    finance_audit($conn, 'withdrawal.authorize', 'withdrawal', $id, null);
    return ['ok' => true];
}

function finance_reject_withdrawal(mysqli $conn, int $id, string $reason): array
{
    $row = finance_withdrawal_get($conn, $id);
    if (!$row) {
        return ['ok' => false, 'error' => 'Not found.'];
    }
    if (!in_array($row['status'], ['pending_auth', 'authorized', 'pending_dc'], true)) {
        return ['ok' => false, 'error' => 'Cannot reject in this status.'];
    }
    $by = finance_actor();
    $stmt = $conn->prepare('UPDATE finance_withdrawal SET status=\'rejected\', rejected_by=?, rejected_at=NOW(), reject_reason=? WHERE id=?');
    $stmt->bind_param('ssi', $by, $reason, $id);
    $stmt->execute();
    $stmt->close();
    finance_audit($conn, 'withdrawal.reject', 'withdrawal', $id, ['reason' => $reason]);
    return ['ok' => true];
}

function finance_approve_withdrawal(mysqli $conn, int $id): array
{
    $row = finance_withdrawal_get($conn, $id);
    if (!$row) {
        return ['ok' => false, 'error' => 'Not found.'];
    }
    if ($row['status'] !== 'pending_dc' && $row['status'] !== 'authorized') {
        return ['ok' => false, 'error' => 'This request is not waiting for DC approval.'];
    }
    $actor = finance_actor();
    if (strcasecmp((string) $row['requested_by'], $actor) === 0 && !(function_exists('role_is_admin') && role_is_admin(app_role()))) {
        return ['ok' => false, 'error' => 'You cannot approve your own request.'];
    }
    if (!empty($row['authorized_by']) && strcasecmp((string) $row['authorized_by'], $actor) === 0 && !(function_exists('role_is_admin') && role_is_admin(app_role()))) {
        return ['ok' => false, 'error' => 'The authorizer cannot also be the DC approver on the same payment.'];
    }
    $amount = (float) $row['amount'];
    $purpose = (string) $row['purpose_type'];
    $censusYear = $row['census_year'] !== null ? (int) $row['census_year'] : null;
    $creditNoteId = isset($row['credit_note_id']) && $row['credit_note_id'] !== null ? (int) $row['credit_note_id'] : 0;
    $creditNote = null;
    $paysFromBank = (($row['pay_from'] ?? 'cash') === 'bank');
    $payBank = null;
    if ($paysFromBank) {
        $storedBankId = (int) ($row['bank_account_id'] ?? 0);
        $resolvedBank = function_exists('finance_bank_resolve')
            ? finance_bank_resolve($conn, $storedBankId, true)
            : ['ok' => true, 'account' => ['id' => 0, 'ops_code' => 'bank', 'is_primary' => 1]];
        if (empty($resolvedBank['ok'])) {
            return $resolvedBank;
        }
        $payBank = $resolvedBank['account'];
        $bank = finance_account_balance($conn, (string) ($payBank['ops_code'] ?? 'bank'));
        if ($amount > $bank + 0.0001) {
            return ['ok' => false, 'error' => 'Bank balance is insufficient (' . finance_lkr($bank) . ').'];
        }
        if ((int) ($payBank['is_primary'] ?? 1) === 1) {
            $headroom = finance_unrestricted_headroom($conn);
            if ($amount > $headroom + 0.0001) {
                return ['ok' => false, 'error' => 'This would use bank funds reserved as Due to NHQ. Unrestricted headroom is ' . finance_lkr($headroom) . '.'];
            }
        }
    } else {
        $cash = finance_cash_spendable($conn);
        if ($amount > $cash + 0.0001) {
            return ['ok' => false, 'error' => 'Cash on hand is insufficient (' . finance_lkr($cash) . '). Draw cash from the bank first if needed.'];
        }
    }
    if ($purpose === 'nhq_census') {
        $outstanding = function_exists('census_nhq_outstanding') ? census_nhq_outstanding($conn, (int) $censusYear) : 0.0;
        if ($amount > $outstanding + 0.0001) {
            return ['ok' => false, 'error' => 'Exceeds outstanding Due to NHQ.'];
        }
    } elseif ($purpose === 'staff_credit_settle') {
        if ($creditNoteId <= 0) {
            return ['ok' => false, 'error' => 'Settlement request is missing the credit note link.'];
        }
        $creditNote = finance_credit_note_get($conn, $creditNoteId);
        if (!$creditNote || !in_array((string) $creditNote['status'], ['open', 'partially_settled'], true)) {
            return ['ok' => false, 'error' => 'Linked credit note is not open for settlement.'];
        }
        if ($amount > (float) $creditNote['amount_outstanding'] + 0.0001) {
            return ['ok' => false, 'error' => 'Exceeds credit note outstanding (' . finance_lkr((float) $creditNote['amount_outstanding']) . ').'];
        }
    }

    $date = date('Y-m-d');
    $fy = finance_fy_label_for_date($conn, $date);
    $conn->begin_transaction();
    // Default: deduct cash on hand. Only deduct bank when the request selected "bank".
    $entryType = 'cash_payment';
    if ($purpose === 'nhq_census') {
        $entryType = 'nhq_payment';
    } elseif ($purpose === 'staff_credit_settle') {
        $entryType = 'staff_credit_settle';
    }
    $cashEntry = 0;
    $bankEntry = 0;
    if ($paysFromBank) {
        $bankEntry = finance_ledger_post($conn, (string) ($payBank['ops_code'] ?? 'bank'), 'out', $amount, $entryType, (string) $row['description'], $date, 'withdrawal', $id);
        if ($bankEntry <= 0) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Could not post bank payment.'];
        }
    } else {
        $cashEntry = finance_ledger_post($conn, 'cash_on_hand', 'out', $amount, $entryType, (string) $row['description'], $date, 'withdrawal', $id);
        if ($cashEntry <= 0) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Could not post cash payment.'];
        }
    }
    $nhqEntry = 0;
    $creditorEntry = 0;
    if ($purpose === 'nhq_census') {
        $nhqEntry = finance_ledger_post($conn, 'due_to_nhq', 'out', $amount, 'nhq_payment', 'NHQ remittance ' . $censusYear, $date, 'withdrawal', $id);
        if ($nhqEntry <= 0) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Could not clear Due to NHQ.'];
        }
    }
    if ($purpose === 'staff_credit_settle' && $creditNote) {
        $creditorEntry = finance_ledger_post(
            $conn,
            'due_to_creditors',
            'out',
            $amount,
            'staff_credit_settle',
            'Settle ' . $creditNote['credit_no'] . ' — ' . $creditNote['creditor_name'],
            $date,
            'withdrawal',
            $id
        );
        if ($creditorEntry <= 0) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Could not clear Due to creditors.'];
        }
    }

    $payeeFromWd = [
        'name' => trim((string) ($row['payee_name'] ?? '')),
        'address' => trim((string) ($row['payee_address'] ?? '')),
        'phone' => trim((string) ($row['payee_phone'] ?? '')),
        'email' => trim((string) ($row['payee_email'] ?? '')),
        'nic' => trim((string) ($row['payee_nic'] ?? '')),
        'bank_details' => trim((string) ($row['payee_bank_details'] ?? '')),
    ];
    // Legacy rows without payee: fall back to NHQ settings / placeholder, but prefer captured payee.
    if ($payeeFromWd['name'] === '') {
        $payeeFromWd['name'] = $purpose === 'nhq_census'
            ? finance_setting($conn, 'finance_nhq_payee_name', 'National Headquarters')
            : 'Payee as described';
    }
    if ($payeeFromWd['address'] === '' && $purpose === 'nhq_census') {
        $payeeFromWd['address'] = finance_setting($conn, 'finance_nhq_payee_details', '');
    }
    $payeeDetails = finance_payee_details_summary($payeeFromWd);
    if ($payeeDetails === '' && $purpose === 'nhq_census') {
        $payeeDetails = finance_setting($conn, 'finance_nhq_payee_details', '');
    }
    $voucherNo = finance_next_doc_no($conn, 'KS-PV', 'finance_payment_voucher', 'voucher_no');
    $words = mb_substr(finance_amount_in_words($amount), 0, 255);
    $officer = mb_substr(finance_setting($conn, 'finance_census_officer_name', ''), 0, 150);
    $officerTitle = mb_substr(finance_setting($conn, 'finance_census_officer_title', 'Authorized Census Officer'), 0, 150);
    global $conn_wdb;
    $wdb = (isset($conn_wdb) && $conn_wdb instanceof mysqli) ? $conn_wdb : null;
    $authDisp = finance_staff_display($wdb, (string) ($row['authorized_by'] ?? ''), (string) ($row['authorizer_role_label'] ?? 'Authoriser'));
    $approverDisp = finance_staff_display($wdb, $actor, 'District Commissioner / Approver');
    $issuerDisp = $approverDisp; // voucher is issued at approval time
    $authName = mb_substr($authDisp['name'], 0, 120);
    $approvedByName = mb_substr($approverDisp['name'], 0, 120);
    $issuedByName = mb_substr($issuerDisp['name'], 0, 80);
    // Prefer live designation for officer title when authoriser/approver titles are empty snapshots.
    if ($officerTitle === '' && $officer !== '') {
        $officerTitle = 'Authorized Census Officer';
    }
    $authAt = trim((string) ($row['authorized_at'] ?? ''));
    if ($authAt === '' || str_starts_with($authAt, '0000')) {
        $authAt = date('Y-m-d H:i:s');
    }
    $by = $actor; // keep username for ledger/audit identity fields
    $purposeText = mb_substr((string) $row['description'], 0, 255);
    $approvedAt = date('Y-m-d H:i:s');
    $esc = static function (string $s) use ($conn): string {
        return $conn->real_escape_string($s);
    };
    $censusSql = $censusYear === null ? 'NULL' : (string) (int) $censusYear;
    $cnSql = $creditNoteId > 0 ? (string) (int) $creditNoteId : 'NULL';
    $hasVoucherCn = column_exists($conn, 'finance_payment_voucher', 'credit_note_id');
    $nullable = static function (string $s) use ($esc): string {
        $s = trim($s);
        return $s === '' ? 'NULL' : ("'" . $esc($s) . "'");
    };
    $sql = 'INSERT INTO finance_payment_voucher
        (voucher_no, voucher_date, fy_label, payee_name, payee_details, payee_address, payee_phone, payee_email, payee_nic, payee_bank_details,
         amount, amount_words, purpose, purpose_type, census_year'
        . ($hasVoucherCn ? ', credit_note_id' : '') . ',
         withdrawal_id, status, authorized_by_name, authorized_at, approved_by_name, approved_at, officer_name, officer_title, issued_by)
        VALUES (
        \'' . $esc($voucherNo) . '\',
        \'' . $esc($date) . '\',
        \'' . $esc($fy) . '\',
        \'' . $esc(mb_substr($payeeFromWd['name'], 0, 200)) . '\',
        \'' . $esc(mb_substr($payeeDetails, 0, 255)) . '\',
        ' . $nullable(mb_substr($payeeFromWd['address'], 0, 255)) . ',
        ' . $nullable(mb_substr($payeeFromWd['phone'], 0, 40)) . ',
        ' . $nullable(mb_substr($payeeFromWd['email'], 0, 120)) . ',
        ' . $nullable(mb_substr($payeeFromWd['nic'], 0, 20)) . ',
        ' . $nullable(mb_substr($payeeFromWd['bank_details'], 0, 255)) . ',
        ' . (float) $amount . ',
        \'' . $esc($words) . '\',
        \'' . $esc($purposeText) . '\',
        \'' . $esc($purpose) . '\',
        ' . $censusSql . ','
        . ($hasVoucherCn ? ' ' . $cnSql . ',' : '') . '
        ' . (int) $id . ',
        \'issued\',
        \'' . $esc($authName) . '\',
        \'' . $esc($authAt) . '\',
        \'' . $esc($approvedByName) . '\',
        \'' . $esc($approvedAt) . '\',
        \'' . $esc($officer) . '\',
        \'' . $esc($officerTitle) . '\',
        \'' . $esc($issuedByName) . '\'
        )';
    if (!$conn->query($sql)) {
        error_log('finance_payment_voucher insert failed: ' . $conn->error . ' sql=' . $sql);
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not create payment voucher.'];
    }
    $voucherId = (int) $conn->insert_id;
    if ($voucherId <= 0) {
        error_log('finance_payment_voucher insert returned no id');
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not create payment voucher.'];
    }

    if ($purpose === 'nhq_census') {
        $rSql = 'INSERT INTO census_nhq_remittance (census_year, amount, remitted_on, withdrawal_id, voucher_id, recorded_by)
            VALUES (' . (int) $censusYear . ', ' . (float) $amount . ', \'' . $conn->real_escape_string($date) . '\', '
            . (int) $id . ', ' . (int) $voucherId . ', \'' . $conn->real_escape_string($by) . '\')';
        if (!$conn->query($rSql)) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Could not record NHQ remittance.'];
        }
    }

    if ($purpose === 'staff_credit_settle' && $creditNoteId > 0 && $creditNote) {
        $newOut = round((float) $creditNote['amount_outstanding'] - $amount, 2);
        if ($newOut < 0) {
            $newOut = 0.0;
        }
        $cnStatus = $newOut <= 0.009 ? 'settled' : 'partially_settled';
        $outStr = number_format($newOut, 2, '.', '');
        $cnSql = 'UPDATE finance_credit_note SET amount_outstanding=' . $outStr
            . ', status=\'' . $conn->real_escape_string($cnStatus) . '\''
            . ' WHERE id=' . (int) $creditNoteId
            . ' AND status IN (\'open\',\'partially_settled\')';
        if (!$conn->query($cnSql) || $conn->affected_rows < 1) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Could not update credit note outstanding.'];
        }
    }

    if (column_exists($conn, 'finance_withdrawal', 'creditor_entry_id')) {
        $u = $conn->prepare('UPDATE finance_withdrawal SET status=\'approved\', approved_by=?, approved_at=NOW(), voucher_id=?, bank_entry_id=?, cash_entry_id=?, nhq_entry_id=?, creditor_entry_id=? WHERE id=?');
        $u->bind_param('siiiiii', $by, $voucherId, $bankEntry, $cashEntry, $nhqEntry, $creditorEntry, $id);
    } elseif (column_exists($conn, 'finance_withdrawal', 'cash_entry_id')) {
        $u = $conn->prepare('UPDATE finance_withdrawal SET status=\'approved\', approved_by=?, approved_at=NOW(), voucher_id=?, bank_entry_id=?, cash_entry_id=?, nhq_entry_id=? WHERE id=?');
        $u->bind_param('siiiii', $by, $voucherId, $bankEntry, $cashEntry, $nhqEntry, $id);
    } else {
        $u = $conn->prepare('UPDATE finance_withdrawal SET status=\'approved\', approved_by=?, approved_at=NOW(), voucher_id=?, bank_entry_id=?, nhq_entry_id=? WHERE id=?');
        $u->bind_param('siiii', $by, $voucherId, $bankEntry, $nhqEntry, $id);
    }
    $u->execute();
    $u->close();
    $conn->commit();
    finance_audit($conn, 'withdrawal.approve', 'withdrawal', $id, [
        'voucher_id' => $voucherId,
        'cash_entry_id' => $cashEntry,
        'bank_entry_id' => $bankEntry,
        'credit_note_id' => $creditNoteId > 0 ? $creditNoteId : null,
        'paid_from' => $paysFromBank ? 'bank' : 'cash_on_hand',
    ]);
    return ['ok' => true, 'voucher_id' => $voucherId];
}

function finance_withdrawal_get(mysqli $conn, int $id): ?array
{
    $stmt = $conn->prepare('SELECT * FROM finance_withdrawal WHERE id = ? LIMIT 1');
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

function finance_voucher_get(mysqli $conn, int $id): ?array
{
    $stmt = $conn->prepare('SELECT * FROM finance_payment_voucher WHERE id = ? LIMIT 1');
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

function finance_invoice_get(mysqli $conn, int $id): ?array
{
    $stmt = $conn->prepare('SELECT * FROM finance_invoice WHERE id = ? LIMIT 1');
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

function finance_payer_type_label(string $type): string
{
    return match ($type) {
        'scout' => 'Scout',
        'leader' => 'Scout Leader',
        'donor' => 'Well Wisher (Non-Scout)',
        'other' => 'Other deposits',
        default => 'Other',
    };
}

function finance_line_type_label(string $type): string
{
    return match ($type) {
        'census_scout' => 'Scout census',
        'census_leader' => 'Leader census',
        'census_recruit' => 'Recruit census',
        'donation' => 'Donation',
        'other' => 'Other deposit',
        default => 'Other',
    };
}

/** @return list<array{id:int,label:string,name:string,reg:string,group:string,section:string,phone:string}> */
function finance_search_scouts(mysqli $conn, string $q, int $limit = 25): array
{
    $q = trim($q);
    if (mb_strlen($q) < 2) {
        return [];
    }
    $limit = max(1, min(50, $limit));
    $scope = access_scout_scope_sql('s', false);
    $like = '%' . $q . '%';
    $sql = "SELECT s.sc_Id, s.sc_RegNo, s.sc_firstName, s.sc_lastName, s.sc_Group, s.sc_Section, s.sc_Telephone
        FROM scout s
        WHERE ({$scope})
          AND COALESCE(s.membership_status,'active')='active'
          AND s.sc_status=1
          AND (
            s.sc_RegNo LIKE ?
            OR CONCAT(COALESCE(s.sc_firstName,''),' ',COALESCE(s.sc_lastName,'')) LIKE ?
            OR s.sc_Group LIKE ?
          )
        ORDER BY s.sc_firstName, s.sc_lastName
        LIMIT {$limit}";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [];
    }
    $stmt->bind_param('sss', $like, $like, $like);
    $stmt->execute();
    $res = $stmt->get_result();
    $out = [];
    while ($res && ($row = $res->fetch_assoc())) {
        $name = trim(($row['sc_firstName'] ?? '') . ' ' . ($row['sc_lastName'] ?? ''));
        $reg = (string) ($row['sc_RegNo'] ?? '');
        $group = (string) ($row['sc_Group'] ?? '');
        $section = (string) ($row['sc_Section'] ?? '');
        $label = $name;
        if ($reg !== '') {
            $label .= ' · ' . $reg;
        }
        if ($group !== '') {
            $label .= ' · ' . $group;
        }
        $out[] = [
            'id' => (int) $row['sc_Id'],
            'label' => $label,
            'name' => $name,
            'reg' => $reg,
            'group' => $group,
            'section' => $section,
            'phone' => (string) ($row['sc_Telephone'] ?? ''),
        ];
    }
    $stmt->close();
    return $out;
}

/**
 * Search active leaders (browse list when $q is empty / short).
 *
 * @return list<array{id:int,label:string,name:string,reg:string,group:string,group_id:int,nic:string,phone:string,address:string,email:string}>
 */
function finance_search_leaders(mysqli $conn_wdb, string $q, int $limit = 25): array
{
    if (!$conn_wdb instanceof mysqli) {
        return [];
    }
    $q = trim($q);
    $limit = max(1, min(50, $limit));
    $browse = mb_strlen($q) < 1;
    $sql = "SELECT l.id, l.registration_number, l.scout_group_id, p.full_name, p.nic, p.phone, p.address, p.email,
                   g.name AS group_name
        FROM leaders l
        LEFT JOIN people p ON p.id = l.person_id
        LEFT JOIN scout_groups g ON g.id = l.scout_group_id
        WHERE (l.is_active = 1 OR l.is_active IS NULL)";
    if (!$browse) {
        $sql .= " AND (
            l.registration_number LIKE ?
            OR COALESCE(p.full_name,'') LIKE ?
            OR COALESCE(p.nic,'') LIKE ?
            OR COALESCE(g.name,'') LIKE ?
          )";
    }
    $sql .= " ORDER BY p.full_name, l.registration_number LIMIT {$limit}";
    $stmt = @$conn_wdb->prepare($sql);
    if (!$stmt) {
        return [];
    }
    if (!$browse) {
        $like = '%' . $q . '%';
        $stmt->bind_param('ssss', $like, $like, $like, $like);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $out = [];
    while ($res && ($row = $res->fetch_assoc())) {
        $name = trim((string) ($row['full_name'] ?? ''));
        $reg = (string) ($row['registration_number'] ?? '');
        $group = (string) ($row['group_name'] ?? '');
        $nic = trim((string) ($row['nic'] ?? ''));
        $label = $name !== '' ? $name : $reg;
        if ($reg !== '') {
            $label .= ' · ' . $reg;
        }
        if ($nic !== '') {
            $label .= ' · NIC ' . $nic;
        }
        if ($group !== '') {
            $label .= ' · ' . $group;
        }
        $out[] = [
            'id' => (int) $row['id'],
            'label' => $label,
            'name' => $name,
            'reg' => $reg,
            'group' => $group,
            'group_id' => (int) ($row['scout_group_id'] ?? 0),
            'nic' => $nic,
            'phone' => trim((string) ($row['phone'] ?? '')),
            'address' => trim((string) ($row['address'] ?? '')),
            'email' => trim((string) ($row['email'] ?? '')),
        ];
    }
    $stmt->close();
    return $out;
}

function finance_resolve_scout_by_id(mysqli $conn, int $scId): ?array
{
    if ($scId <= 0) {
        return null;
    }
    $stmt = $conn->prepare('SELECT sc_Id, sc_RegNo, sc_firstName, sc_lastName, sc_Group, sc_Section, sc_status, membership_status, wdb_group_id, sc_Telephone
        FROM scout WHERE sc_Id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $scId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function finance_resolve_leader_by_id(mysqli $conn_wdb, int $leaderId): ?array
{
    if (!$conn_wdb instanceof mysqli || $leaderId <= 0) {
        return null;
    }
    $sql = 'SELECT l.id, l.registration_number, l.scout_group_id, l.is_active,
                   p.full_name, p.nic, p.phone, p.address, p.email, g.name AS group_name
        FROM leaders l
        LEFT JOIN people p ON p.id = l.person_id
        LEFT JOIN scout_groups g ON g.id = l.scout_group_id
        WHERE l.id = ? LIMIT 1';
    $stmt = @$conn_wdb->prepare($sql);
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $leaderId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

/**
 * Build creditor/payee fields from a WDB leader row.
 *
 * @return array{name:string,address:string,phone:string,email:string,nic:string,bank_details:string}
 */
function finance_creditor_from_leader(array $leader): array
{
    return [
        'name' => trim((string) ($leader['full_name'] ?? '')),
        'address' => trim((string) ($leader['address'] ?? '')),
        'phone' => trim((string) ($leader['phone'] ?? '')),
        'email' => trim((string) ($leader['email'] ?? '')),
        'nic' => mb_strtoupper(trim((string) ($leader['nic'] ?? ''))),
        'bank_details' => '',
    ];
}

function finance_invoice_lines(mysqli $conn, int $invoiceId): array
{
    $rows = [];
    $stmt = $conn->prepare('SELECT * FROM finance_invoice_line WHERE invoice_id = ? ORDER BY id');
    if ($stmt) {
        $stmt->bind_param('i', $invoiceId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && ($r = $res->fetch_assoc())) {
            $rows[] = $r;
        }
        $stmt->close();
    }
    return $rows;
}

/**
 * Void an issued invoice: reverse cash/NHQ ledger posts, remove linked census payment
 * marks, keep the invoice number with status=void. Does not hard-delete the document.
 */
function finance_void_invoice(mysqli $conn, int $id, string $reason): array
{
    ensure_finance_schema($conn);
    $inv = finance_invoice_get($conn, $id);
    if (!$inv) {
        return ['ok' => false, 'error' => 'Invoice not found.'];
    }
    if ((string) ($inv['status'] ?? '') === 'void') {
        return ['ok' => false, 'error' => 'Invoice is already void.'];
    }
    if ((string) ($inv['status'] ?? '') !== 'issued') {
        return ['ok' => false, 'error' => 'Only issued invoices can be voided.'];
    }
    $reason = trim($reason);
    if ($reason === '') {
        return ['ok' => false, 'error' => 'Enter a void reason.'];
    }

    $total = round((float) ($inv['total'] ?? 0), 2);
    $lines = finance_invoice_lines($conn, $id);
    $censusTotal = 0.0;
    $scoutIds = [];
    foreach ($lines as $ln) {
        $lt = (string) ($ln['line_type'] ?? '');
        if ($lt === 'census_scout' || $lt === 'census_leader' || $lt === 'census_recruit') {
            $censusTotal += round((float) ($ln['line_total'] ?? 0), 2);
        }
        if ($lt === 'census_scout' && (int) ($ln['sc_Id'] ?? 0) > 0) {
            $scoutIds[] = (int) $ln['sc_Id'];
        }
    }
    $censusTotal = round($censusTotal, 2);

    if ($total > 0.009 && finance_account_balance($conn, 'cash_on_hand') + 0.005 < $total) {
        return ['ok' => false, 'error' => 'Cannot void: cash on hand is less than the invoice total (funds may already be deposited or spent). Use admin correction if needed.'];
    }
    if ($censusTotal > 0.009 && finance_account_balance($conn, 'due_to_nhq') + 0.005 < $censusTotal) {
        return ['ok' => false, 'error' => 'Cannot void: Due to NHQ is less than the census portion (funds may already be remitted). Use admin correction if needed.'];
    }

    $cashEntryId = 0;
    $nhqEntryId = 0;
    $ls = $conn->prepare("SELECT id, account_code FROM finance_ledger_entry WHERE ref_type='invoice' AND ref_id=? AND entry_type='invoice_receipt'");
    if ($ls) {
        $ls->bind_param('i', $id);
        $ls->execute();
        $lr = $ls->get_result();
        while ($lr && ($le = $lr->fetch_assoc())) {
            if ((string) $le['account_code'] === 'cash_on_hand') {
                $cashEntryId = (int) $le['id'];
            } elseif ((string) $le['account_code'] === 'due_to_nhq') {
                $nhqEntryId = (int) $le['id'];
            }
        }
        $ls->close();
    }

    $date = date('Y-m-d');
    $by = finance_actor();
    $invoiceNo = (string) $inv['invoice_no'];

    $conn->begin_transaction();
    try {
        if ($total > 0.009) {
            $cashRev = finance_ledger_post(
                $conn,
                'cash_on_hand',
                'out',
                $total,
                'reversal',
                'Void invoice ' . $invoiceNo,
                $date,
                'invoice',
                $id,
                $cashEntryId > 0 ? $cashEntryId : null
            );
            if ($cashRev <= 0) {
                $conn->rollback();
                return ['ok' => false, 'error' => 'Could not reverse cash receipt.'];
            }
        }
        if ($censusTotal > 0.009) {
            $nhqRev = finance_ledger_post(
                $conn,
                'due_to_nhq',
                'out',
                $censusTotal,
                'reversal',
                'Void census Due to NHQ ' . $invoiceNo,
                $date,
                'invoice',
                $id,
                $nhqEntryId > 0 ? $nhqEntryId : null
            );
            if ($nhqRev <= 0) {
                $conn->rollback();
                return ['ok' => false, 'error' => 'Could not reverse Due to NHQ.'];
            }
        }

        $d1 = $conn->prepare('DELETE FROM scout_census_payment WHERE invoice_id=?');
        if ($d1) {
            $d1->bind_param('i', $id);
            $d1->execute();
            $d1->close();
        }
        $d2 = $conn->prepare('DELETE FROM leader_census_payment WHERE invoice_id=?');
        if ($d2) {
            $d2->bind_param('i', $id);
            $d2->execute();
            $d2->close();
        }
        if (table_exists($conn, 'census_recruit_payment')) {
            $d3 = $conn->prepare('DELETE FROM census_recruit_payment WHERE invoice_id=?');
            if ($d3) {
                $d3->bind_param('i', $id);
                $d3->execute();
                $d3->close();
            }
        }

        $u = $conn->prepare("UPDATE finance_invoice SET status='void', void_reason=?, voided_by=?, voided_at=NOW() WHERE id=? AND status='issued'");
        if (!$u) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Could not void invoice.'];
        }
        $u->bind_param('ssi', $reason, $by, $id);
        $u->execute();
        $ok = $u->affected_rows > 0;
        $u->close();
        if (!$ok) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Could not void invoice.'];
        }

        $conn->commit();
        foreach (array_unique($scoutIds) as $scId) {
            if (function_exists('census_sync_membership_year')) {
                census_sync_membership_year($conn, $scId);
            }
        }
        finance_audit($conn, 'invoice.void', 'invoice', $id, [
            'invoice_no' => $invoiceNo,
            'reason' => $reason,
            'total' => $total,
            'census_total' => $censusTotal,
        ]);
        return ['ok' => true];
    } catch (Throwable $e) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not void invoice: ' . $e->getMessage()];
    }
}

/**
 * Create invoice with lines. Each line: line_type, description, unit_amount, qty?, census_year?, sc_Id?, wdb_leader_id?, scout_reg?, leader_reg?, leader_name?, group_id?
 */
function finance_create_invoice(mysqli $conn, array $header, array $lines, string $source = 'manual'): array
{
    ensure_finance_schema($conn);
    if (!function_exists('census_form_ensure_schema')) {
        require_once __DIR__ . '/census_form.php';
    }
    census_form_ensure_schema($conn);
    if (!$lines) {
        return ['ok' => false, 'error' => 'Add at least one line.'];
    }
    $date = $header['invoice_date'] ?? date('Y-m-d');
    $fy = finance_fy_label_for_date($conn, $date);
    finance_ensure_fy($conn, $fy);
    $invoiceNo = finance_next_doc_no($conn, 'KS-INV', 'finance_invoice', 'invoice_no');
    $officer = finance_setting($conn, 'finance_census_officer_name', '');
    $officerTitle = finance_setting($conn, 'finance_census_officer_title', 'Authorized Census Officer');
    $by = finance_actor();
    $total = 0.0;
    foreach ($lines as $ln) {
        $total += round(((float) ($ln['qty'] ?? 1)) * (float) ($ln['unit_amount'] ?? 0), 2);
    }
    $total = round($total, 2);
    if ($total <= 0) {
        return ['ok' => false, 'error' => 'Invoice total must be greater than zero.'];
    }

    $conn->begin_transaction();
    $payerType = $header['payer_type'] ?? 'other';
    if (!in_array($payerType, ['scout', 'leader', 'donor', 'other'], true)) {
        $payerType = 'other';
    }
    $payerRef = isset($header['payer_ref']) ? (int) $header['payer_ref'] : null;
    $payerName = (string) ($header['payer_name'] ?? '');
    $payerReg = (string) ($header['payer_reg_no'] ?? '');
    $payerGroup = (string) ($header['payer_group'] ?? '');
    $payerSection = (string) ($header['payer_section'] ?? '');
    $payerAddress = (string) ($header['payer_address'] ?? '');
    $payerPhone = (string) ($header['payer_phone'] ?? '');
    $payerEmail = (string) ($header['payer_email'] ?? '');
    $notes = (string) ($header['notes'] ?? '');

    $payerRefSql = $payerRef !== null && $payerRef > 0 ? (int) $payerRef : 'NULL';
    $invSql = 'INSERT INTO finance_invoice
        (invoice_no, invoice_date, fy_label, payer_type, payer_ref, payer_name, payer_reg_no, payer_group,
         payer_section, payer_address, payer_phone, payer_email, subtotal, total, status, issued_by,
         officer_name_snapshot, officer_title_snapshot, notes)
        VALUES (
        \'' . $conn->real_escape_string($invoiceNo) . '\',
        \'' . $conn->real_escape_string($date) . '\',
        \'' . $conn->real_escape_string($fy) . '\',
        \'' . $conn->real_escape_string($payerType) . '\',
        ' . $payerRefSql . ',
        \'' . $conn->real_escape_string($payerName) . '\',
        \'' . $conn->real_escape_string($payerReg) . '\',
        \'' . $conn->real_escape_string($payerGroup) . '\',
        \'' . $conn->real_escape_string($payerSection) . '\',
        \'' . $conn->real_escape_string($payerAddress) . '\',
        \'' . $conn->real_escape_string($payerPhone) . '\',
        \'' . $conn->real_escape_string($payerEmail) . '\',
        ' . (float) $total . ',
        ' . (float) $total . ',
        \'issued\',
        \'' . $conn->real_escape_string($by) . '\',
        \'' . $conn->real_escape_string($officer) . '\',
        \'' . $conn->real_escape_string($officerTitle) . '\',
        \'' . $conn->real_escape_string($notes) . '\'
        )';
    if (!$conn->query($invSql)) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not create invoice.'];
    }
    $invoiceId = (int) $conn->insert_id;

    $censusTotal = 0.0;
    foreach ($lines as $ln) {
        $qty = (float) ($ln['qty'] ?? 1);
        $unit = (float) ($ln['unit_amount'] ?? 0);
        $lineTotal = round($qty * $unit, 2);
        $lineType = (string) ($ln['line_type'] ?? 'other');
        $desc = (string) ($ln['description'] ?? $lineType);
        $cy = isset($ln['census_year']) ? (int) $ln['census_year'] : null;
        $scId = isset($ln['sc_Id']) ? (int) $ln['sc_Id'] : null;
        $lid = isset($ln['wdb_leader_id']) ? (int) $ln['wdb_leader_id'] : null;
        $cySql = ($cy !== null && $cy > 0) ? (string) (int) $cy : 'NULL';
        $scSql = ($scId !== null && $scId > 0) ? (string) (int) $scId : 'NULL';
        $ldSql = ($lid !== null && $lid > 0) ? (string) (int) $lid : 'NULL';
        $lineSql = 'INSERT INTO finance_invoice_line
            (invoice_id, line_type, census_year, description, qty, unit_amount, line_total, sc_Id, wdb_leader_id)
            VALUES (' . (int) $invoiceId . ',
            \'' . $conn->real_escape_string($lineType) . '\',
            ' . $cySql . ',
            \'' . $conn->real_escape_string($desc) . '\',
            ' . (float) $qty . ',
            ' . (float) $unit . ',
            ' . (float) $lineTotal . ',
            ' . $scSql . ',
            ' . $ldSql . ')';
        if (!$conn->query($lineSql)) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Could not save invoice lines.'];
        }
        $lineId = (int) $conn->insert_id;

        $linePaidDate = trim((string) ($ln['paid_date'] ?? ''));
        if ($linePaidDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $linePaidDate)) {
            $linePaidDate = $date;
        }
        if ($lineType === 'census_scout' && $scId) {
            $censusTotal += $lineTotal;
            if (!census_mark_scout_paid_row($conn, $scId, (string) ($ln['scout_reg'] ?? ''), $cy, $linePaidDate, $lineTotal, $invoiceId, $lineId, $source, $by)) {
                $conn->rollback();
                return ['ok' => false, 'error' => 'Could not record scout census payment.'];
            }
        } elseif ($lineType === 'census_leader' && $lid) {
            $censusTotal += $lineTotal;
            if (!census_mark_leader_paid_row(
                $conn,
                $lid,
                (string) ($ln['leader_reg'] ?? ''),
                (string) ($ln['leader_name'] ?? ''),
                isset($ln['group_id']) ? (int) $ln['group_id'] : null,
                $cy,
                $linePaidDate,
                $lineTotal,
                $invoiceId,
                $lineId,
                $source,
                $by
            )) {
                $conn->rollback();
                return ['ok' => false, 'error' => 'Could not record leader census payment.'];
            }
        } elseif ($lineType === 'census_recruit') {
            $censusTotal += $lineTotal;
            $heads = (int) ($ln['headcount'] ?? $qty);
            if (!census_mark_recruit_paid_row(
                $conn,
                (int) $cy,
                isset($ln['group_id']) ? (int) $ln['group_id'] : 0,
                (string) ($ln['group_name'] ?? ''),
                $heads,
                $linePaidDate,
                $lineTotal,
                $invoiceId,
                $lineId,
                $by
            )) {
                $conn->rollback();
                return ['ok' => false, 'error' => 'Could not record recruit census payment.'];
            }
        }
    }

    // Cash in
    $cashId = finance_ledger_post($conn, 'cash_on_hand', 'in', $total, 'invoice_receipt', 'Invoice ' . $invoiceNo, $date, 'invoice', $invoiceId);
    if ($cashId <= 0) {
        $conn->rollback();
        return ['ok' => false, 'error' => 'Could not post cash receipt.'];
    }
    if ($censusTotal > 0) {
        $nhqId = finance_ledger_post($conn, 'due_to_nhq', 'in', $censusTotal, 'invoice_receipt', 'Census due NHQ ' . $invoiceNo, $date, 'invoice', $invoiceId);
        if ($nhqId <= 0) {
            $conn->rollback();
            return ['ok' => false, 'error' => 'Could not post Due to NHQ.'];
        }
    }
    $conn->commit();
    finance_audit($conn, 'invoice.issue', 'invoice', $invoiceId, ['invoice_no' => $invoiceNo, 'total' => $total]);
    return ['ok' => true, 'id' => $invoiceId, 'invoice_no' => $invoiceNo];
}

function finance_undeposited_info(mysqli $conn): array
{
    $cash = finance_account_balance($conn, 'cash_on_hand');
    $oldest = null;
    $days = 0;
    // FIFO age of net cash still on hand (not oldest receipt ever).
    if ($cash > 0.009) {
        $queue = [];
        $res = @$conn->query(
            "SELECT id, entry_date, direction, amount
             FROM finance_ledger_entry
             WHERE account_code='cash_on_hand'
             ORDER BY entry_date ASC, id ASC"
        );
        while ($res && ($row = $res->fetch_assoc())) {
            $amt = round((float) $row['amount'], 2);
            if ($amt <= 0) {
                continue;
            }
            if ((string) $row['direction'] === 'in') {
                $queue[] = ['date' => (string) $row['entry_date'], 'amount' => $amt];
                continue;
            }
            $need = $amt;
            while ($need > 0.009 && $queue) {
                $take = min($queue[0]['amount'], $need);
                $queue[0]['amount'] = round($queue[0]['amount'] - $take, 2);
                $need = round($need - $take, 2);
                if ($queue[0]['amount'] <= 0.009) {
                    array_shift($queue);
                }
            }
        }
        if ($res) {
            $res->free();
        }
        if ($queue) {
            $oldest = $queue[0]['date'];
            $days = (int) floor((time() - strtotime($oldest)) / 86400);
        }
    }
    $warn = (int) finance_setting($conn, 'finance_undeposited_warn_days', '3');
    return ['cash' => $cash, 'oldest' => $oldest, 'days' => $days, 'warn_days' => $warn, 'warning' => $cash > 0.009 && $days >= $warn];
}

function finance_save_capability(mysqli $conn, int $userId, array $flags, string $by): bool
{
    ensure_finance_schema($conn);
    if ($userId <= 0) {
        return false;
    }
    // Merge so partial updates (e.g. bank officers form) keep facility flags.
    $existing = finance_capability($conn, $userId);
    $pick = static function (array $flags, array $existing, string $key): int {
        if (array_key_exists($key, $flags)) {
            return !empty($flags[$key]) ? 1 : 0;
        }
        return !empty($existing[$key]) ? 1 : 0;
    };
    $c = $pick($flags, $existing, 'collector');
    $a = $pick($flags, $existing, 'authorizer');
    $d = $pick($flags, $existing, 'dc_approver');
    $r = $pick($flags, $existing, 'reconciler');
    $p = $pick($flags, $existing, 'procurement');
    $sc = $pick($flags, $existing, 'shop_cashier');
    $ss = $pick($flags, $existing, 'shop_supervisor');
    if ($ss === 1) {
        $sc = 1;
    }
    $hasFacilities = column_exists($conn, 'finance_staff_capability', 'procurement');
    if ($hasFacilities) {
        $stmt = $conn->prepare(
            'INSERT INTO finance_staff_capability
                (wdb_user_id, collector, authorizer, dc_approver, reconciler, procurement, shop_cashier, shop_supervisor, updated_by)
             VALUES (?,?,?,?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE
                collector=VALUES(collector), authorizer=VALUES(authorizer),
                dc_approver=VALUES(dc_approver), reconciler=VALUES(reconciler),
                procurement=VALUES(procurement), shop_cashier=VALUES(shop_cashier),
                shop_supervisor=VALUES(shop_supervisor), updated_by=VALUES(updated_by)'
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('iiiiiiiis', $userId, $c, $a, $d, $r, $p, $sc, $ss, $by);
    } else {
        $stmt = $conn->prepare(
            'INSERT INTO finance_staff_capability (wdb_user_id, collector, authorizer, dc_approver, reconciler, updated_by)
             VALUES (?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE collector=VALUES(collector), authorizer=VALUES(authorizer),
                dc_approver=VALUES(dc_approver), reconciler=VALUES(reconciler), updated_by=VALUES(updated_by)'
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('iiiiis', $userId, $c, $a, $d, $r, $by);
    }
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

function finance_report_summary(mysqli $conn, string $fyLabel): array
{
    finance_ensure_fy($conn, $fyLabel);
    $dates = finance_fy_dates($conn, $fyLabel);
    $start = $dates['start'];
    $end = $dates['end'];
    $income = ['census_scout' => 0.0, 'census_leader' => 0.0, 'donation' => 0.0, 'other' => 0.0];
    $sql = "SELECT l.line_type, SUM(l.line_total) t FROM finance_invoice_line l
        INNER JOIN finance_invoice i ON i.id = l.invoice_id
        WHERE i.status='issued' AND i.invoice_date BETWEEN ? AND ?
        GROUP BY l.line_type";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('ss', $start, $end);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && ($row = $res->fetch_assoc())) {
            $income[(string) $row['line_type']] = (float) $row['t'];
        }
        $stmt->close();
    }
    $deposits = 0.0;
    $withdrawals = 0.0;
    $nhq = 0.0;
    $bankCharges = 0.0;
    $bankInterest = 0.0;
    $q = $conn->prepare("SELECT entry_type, direction, SUM(amount) t FROM finance_ledger_entry WHERE account_code='bank' AND entry_date BETWEEN ? AND ? GROUP BY entry_type, direction");
    if ($q) {
        $q->bind_param('ss', $start, $end);
        $q->execute();
        $res = $q->get_result();
        while ($res && ($row = $res->fetch_assoc())) {
            if ($row['entry_type'] === 'bank_deposit' && $row['direction'] === 'in') {
                $deposits += (float) $row['t'];
            }
            if (in_array($row['entry_type'], ['bank_withdrawal', 'cash_draw'], true) && $row['direction'] === 'out') {
                $withdrawals += (float) $row['t'];
            }
            if ($row['entry_type'] === 'nhq_payment' && $row['direction'] === 'out') {
                $nhq += (float) $row['t'];
            }
            if ($row['entry_type'] === 'bank_charge' && $row['direction'] === 'out') {
                $bankCharges += (float) $row['t'];
            }
            if ($row['entry_type'] === 'bank_interest' && $row['direction'] === 'in') {
                $bankInterest += (float) $row['t'];
            }
        }
        $q->close();
    }
    return [
        'fy' => $fyLabel,
        'start' => $start,
        'end' => $end,
        'income' => $income,
        'deposits' => $deposits,
        'withdrawals' => $withdrawals,
        'nhq' => $nhq,
        'bank_charges' => $bankCharges,
        'bank_interest' => $bankInterest,
        'balances' => finance_balances($conn),
    ];
}

/**
 * Cumulative balance of a ledger account as at a date.
 * When $openingForDate is true, includes all entries strictly before $date
 * plus any 'opening' entries dated on $date itself.
 */
function finance_account_balance_as_at(mysqli $conn, string $accountCode, string $date, bool $openingForDate = false): float
{
    $sql = $openingForDate
        ? "SELECT COALESCE(SUM(CASE WHEN direction='in' THEN amount ELSE -amount END), 0)
           FROM finance_ledger_entry
           WHERE account_code = ? AND (entry_date < ? OR (entry_date = ? AND entry_type = 'opening'))"
        : "SELECT COALESCE(SUM(CASE WHEN direction='in' THEN amount ELSE -amount END), 0)
           FROM finance_ledger_entry
           WHERE account_code = ? AND entry_date <= ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return 0.0;
    }
    if ($openingForDate) {
        $stmt->bind_param('sss', $accountCode, $date, $date);
    } else {
        $stmt->bind_param('ss', $accountCode, $date);
    }
    $amt = 0.0;
    if ($stmt->execute()) {
        $stmt->bind_result($amt);
        $stmt->fetch();
    }
    $stmt->close();
    return round((float) $amt, 2);
}

/** Human-readable Chartered Accountant label for a ledger entry_type. */
function finance_entry_type_label(string $entryType): string
{
    $map = [
        'opening' => 'Opening Balance',
        'invoice_receipt' => 'Receipt (Invoice)',
        'bank_deposit' => 'Cash Deposit to Bank (Contra)',
        'cash_draw' => 'Cash Drawn from Bank (Contra)',
        'cash_payment' => 'Cash Payment Voucher',
        'bank_withdrawal' => 'Bank Payment Voucher',
        'nhq_payment' => 'NHQ Census Remittance',
        'staff_credit' => 'Staff Cash Advance (Credit Note)',
        'staff_credit_settle' => 'Staff Credit Settlement',
        'bank_charge' => 'Bank Charges',
        'bank_interest' => 'Bank Interest Received',
        'account_transfer' => 'Transfer between bank accounts',
        'reversal' => 'Reversal / Void',
        'adjustment' => 'Ledger Adjustment',
    ];
    return $map[$entryType] ?? ucwords(str_replace('_', ' ', $entryType));
}

/**
 * Resolve source document numbers (KS-INV-..., KS-PV-..., KS-CN-...) for ledger rows.
 *
 * @param list<array<string,mixed>> $rows
 * @return array<string,string> keyed by "{ref_type}:{ref_id}"
 */
function finance_ledger_doc_refs(mysqli $conn, array $rows): array
{
    $byType = ['invoice' => [], 'withdrawal' => [], 'credit_note' => []];
    foreach ($rows as $r) {
        $rt = (string) ($r['ref_type'] ?? '');
        $rid = (int) ($r['ref_id'] ?? 0);
        if ($rid > 0 && isset($byType[$rt])) {
            $byType[$rt][$rid] = $rid;
        }
    }
    $refs = [];
    if ($byType['invoice']) {
        $in = implode(',', array_map('intval', $byType['invoice']));
        $res = @$conn->query("SELECT id, invoice_no FROM finance_invoice WHERE id IN ({$in})");
        while ($res && ($row = $res->fetch_assoc())) {
            $refs['invoice:' . (int) $row['id']] = (string) $row['invoice_no'];
        }
        if ($res) $res->free();
    }
    if ($byType['withdrawal']) {
        $in = implode(',', array_map('intval', $byType['withdrawal']));
        $res = @$conn->query("SELECT withdrawal_id, voucher_no FROM finance_payment_voucher WHERE withdrawal_id IN ({$in})");
        while ($res && ($row = $res->fetch_assoc())) {
            $refs['withdrawal:' . (int) $row['withdrawal_id']] = (string) $row['voucher_no'];
        }
        if ($res) $res->free();
    }
    if ($byType['credit_note']) {
        $in = implode(',', array_map('intval', $byType['credit_note']));
        $res = @$conn->query("SELECT id, credit_no FROM finance_credit_note WHERE id IN ({$in})");
        while ($res && ($row = $res->fetch_assoc())) {
            $refs['credit_note:' . (int) $row['id']] = (string) $row['credit_no'];
        }
        if ($res) $res->free();
    }
    return $refs;
}

/**
 * Chartered Accountant Standard Annual Balance Sheet (Statement of Financial Position)
 * as at the end of a financial year, with comparative opening balances.
 */
function finance_balance_sheet(mysqli $conn, string $fyLabel): array
{
    finance_ensure_fy($conn, $fyLabel);
    $dates = finance_fy_dates($conn, $fyLabel);
    $start = $dates['start'];
    $end = $dates['end'];

    $primaryOps = function_exists('finance_bank_primary_ops') ? finance_bank_primary_ops($conn) : 'bank';
    $openCash = finance_account_balance_as_at($conn, 'cash_on_hand', $start, true);
    $openBank = finance_account_balance_as_at($conn, $primaryOps, $start, true);
    $openNhq = finance_account_balance_as_at($conn, 'due_to_nhq', $start, true);
    $openCred = finance_account_balance_as_at($conn, 'due_to_creditors', $start, true);

    $closeCash = finance_account_balance_as_at($conn, 'cash_on_hand', $end, false);
    $closeBank = finance_account_balance_as_at($conn, $primaryOps, $end, false);
    $closeNhq = finance_account_balance_as_at($conn, 'due_to_nhq', $end, false);
    $closeCred = finance_account_balance_as_at($conn, 'due_to_creditors', $end, false);

    $bankLines = [];
    $fdLines = [];
    $interestLines = [];
    $chargeLines = [];
    $openOtherBanks = 0.0;
    $closeOtherBanks = 0.0;
    $openFd = 0.0;
    $closeFd = 0.0;
    if (function_exists('finance_bank_accounts')) {
        foreach (finance_bank_accounts($conn, 'district', false) as $acc) {
            if (trim((string) ($acc['ops_code'] ?? '')) === '') {
                continue;
            }
            $mov = finance_bank_movement($conn, $acc, $start, $end);
            $active = (int) ($acc['is_active'] ?? 0) === 1;
            if (!$active && abs($mov['opening']) < 0.009 && abs($mov['closing']) < 0.009) {
                continue;
            }
            if ((string) ($acc['account_kind'] ?? '') === 'fixed_deposit') {
                $fdLines[] = $mov;
                $openFd += (float) $mov['opening'];
                $closeFd += (float) $mov['closing'];
            } else {
                $bankLines[] = $mov;
                if ((int) ($acc['is_primary'] ?? 0) !== 1) {
                    $openOtherBanks += (float) $mov['opening'];
                    $closeOtherBanks += (float) $mov['closing'];
                }
            }
            if (abs((float) $mov['interest']) > 0.009) {
                $interestLines[] = ['label' => $mov['label'], 'amount' => (float) $mov['interest']];
            }
            if (abs((float) $mov['charges']) > 0.009) {
                $chargeLines[] = ['label' => $mov['label'], 'amount' => (float) $mov['charges']];
            }
        }
    }
    if ($bankLines === []) {
        $bankLines[] = [
            'label' => 'District bank',
            'kind_label' => 'Current',
            'is_primary' => 1,
            'opening' => $openBank,
            'closing' => $closeBank,
            'bank_name' => '',
            'branch_name' => '',
            'account_name' => '',
            'account_number' => '',
            'interest' => 0.0,
            'charges' => 0.0,
        ];
    }

    $shopOpen = ['cash' => 0.0, 'bank' => 0.0, 'inventory' => 0.0, 'total' => 0.0];
    $shopClose = ['cash' => 0.0, 'bank' => 0.0, 'inventory' => 0.0, 'total' => 0.0];
    if (function_exists('finance_coa_signed_balance')) {
        foreach (['cash' => '1050', 'bank' => '1150', 'inventory' => '1250'] as $key => $code) {
            $shopOpen[$key] = finance_coa_signed_balance($conn, $code, $start, true);
            $shopClose[$key] = finance_coa_signed_balance($conn, $code, $end, false);
        }
        $shopOpen['total'] = round($shopOpen['cash'] + $shopOpen['bank'] + $shopOpen['inventory'], 2);
        $shopClose['total'] = round($shopClose['cash'] + $shopClose['bank'] + $shopClose['inventory'], 2);
    }
    $shopSales = function_exists('finance_coa_period_totals') ? finance_coa_period_totals($conn, '4200', $start, $end) : ['debit' => 0.0, 'credit' => 0.0];
    $shopCogs = function_exists('finance_coa_period_totals') ? finance_coa_period_totals($conn, '5200', $start, $end) : ['debit' => 0.0, 'credit' => 0.0];
    $shopExp = function_exists('finance_coa_period_totals') ? finance_coa_period_totals($conn, '5210', $start, $end) : ['debit' => 0.0, 'credit' => 0.0];
    $shopPnl = round(($shopSales['credit'] - $shopSales['debit']) - ($shopCogs['debit'] - $shopCogs['credit']) - ($shopExp['debit'] - $shopExp['credit']), 2);

    $openDistrictAssets = round($openCash + $openBank + $openOtherBanks + $openFd, 2);
    $closeDistrictAssets = round($closeCash + $closeBank + $closeOtherBanks + $closeFd, 2);
    $openTotalLiab = round($openNhq + $openCred, 2);
    $closeTotalLiab = round($closeNhq + $closeCred, 2);
    $openFund = round($openDistrictAssets - $openTotalLiab, 2);
    $closeFund = round($closeDistrictAssets - $closeTotalLiab, 2);
    $netSurplus = round($closeFund - $openFund, 2);
    $shopSurplus = round($shopClose['total'] - $shopOpen['total'], 2);
    $openTotalAssets = round($openDistrictAssets + $shopOpen['total'], 2);
    $closeTotalAssets = round($closeDistrictAssets + $shopClose['total'], 2);

    // Income & expenditure movement notes for the FY (unrestricted receipts & expenses)
    $summary = finance_report_summary($conn, $fyLabel);
    $unrestrictedReceipts = round(
        (float) ($summary['income']['donation'] ?? 0) + (float) ($summary['income']['other'] ?? 0),
        2
    );
    $censusReceipts = round(
        (float) ($summary['income']['census_scout'] ?? 0) + (float) ($summary['income']['census_leader'] ?? 0) + (float) ($summary['income']['census_recruit'] ?? 0),
        2
    );
    $bankInterest = round((float) ($summary['bank_interest'] ?? 0), 2);
    $bankCharges = round((float) ($summary['bank_charges'] ?? 0), 2);

    $operatingPayments = 0.0;
    $stmt = $conn->prepare(
        "SELECT COALESCE(SUM(amount), 0)
         FROM finance_payment_voucher
         WHERE status = 'issued'
           AND purpose_type IN ('general', 'other_payment')
           AND voucher_date BETWEEN ? AND ?"
    );
    if ($stmt) {
        $stmt->bind_param('ss', $start, $end);
        if ($stmt->execute()) {
            $stmt->bind_result($operatingPayments);
            $stmt->fetch();
        }
        $stmt->close();
    }
    $operatingPayments = round((float) $operatingPayments, 2);

    return [
        'fy' => $fyLabel,
        'start' => $start,
        'end' => $end,
        'opening' => [
            'cash_on_hand' => $openCash,
            'bank' => $openBank,
            'bank_lines' => $bankLines,
            'fd_lines' => $fdLines,
            'shop' => $shopOpen,
            'total_assets' => $openTotalAssets,
            'due_to_nhq' => $openNhq,
            'due_to_creditors' => $openCred,
            'total_liabilities' => $openTotalLiab,
            'accumulated_fund' => $openFund,
            'shop_fund' => $shopOpen['total'],
            'total_funds_and_liabilities' => round($openFund + $shopOpen['total'] + $openTotalLiab, 2),
        ],
        'closing' => [
            'cash_on_hand' => $closeCash,
            'bank' => $closeBank,
            'bank_lines' => $bankLines,
            'fd_lines' => $fdLines,
            'shop' => $shopClose,
            'total_assets' => $closeTotalAssets,
            'due_to_nhq' => $closeNhq,
            'due_to_creditors' => $closeCred,
            'total_liabilities' => $closeTotalLiab,
            'opening_fund' => $openFund,
            'net_surplus' => $netSurplus,
            'accumulated_fund' => $closeFund,
            'shop_fund_opening' => $shopOpen['total'],
            'shop_surplus' => $shopSurplus,
            'shop_fund' => $shopClose['total'],
            'total_funds_and_liabilities' => round($closeFund + $shopClose['total'] + $closeTotalLiab, 2),
        ],
        'notes' => [
            'unrestricted_receipts' => $unrestrictedReceipts,
            'census_receipts' => $censusReceipts,
            'bank_interest' => $bankInterest,
            'interest_lines' => $interestLines,
            'operating_payments' => $operatingPayments,
            'bank_charges' => $bankCharges,
            'charge_lines' => $chargeLines,
            'nhq_remitted' => round((float) ($summary['nhq'] ?? 0), 2),
            'shop_sales' => round($shopSales['credit'] - $shopSales['debit'], 2),
            'shop_cogs' => round($shopCogs['debit'] - $shopCogs['credit'], 2),
            'shop_expenses' => round($shopExp['debit'] - $shopExp['credit'], 2),
            'shop_pnl' => $shopPnl,
            'shop_account' => function_exists('finance_bank_shop') ? finance_bank_shop($conn) : null,
        ],
        'balanced' => abs($closeTotalAssets - round($closeFund + $shopClose['total'] + $closeTotalLiab, 2)) < 0.05,
    ];
}

/**
 * Chartered Accountant Standard Two-Column Cash Book (Cash & Bank) for a date range.
 */
function finance_cash_book(mysqli $conn, string $fromDate, string $toDate): array
{
    $openCash = finance_account_balance_as_at($conn, 'cash_on_hand', $fromDate, true);
    $bankOps = function_exists('finance_bank_primary_ops') ? finance_bank_primary_ops($conn) : 'bank';
    $openBank = finance_account_balance_as_at($conn, $bankOps, $fromDate, true);

    $rawRows = [];
    $stmt = $conn->prepare(
        "SELECT id, entry_no, entry_date, account_code, direction, amount, entry_type, ref_type, ref_id, description, recorded_by
         FROM finance_ledger_entry
         WHERE account_code IN ('cash_on_hand', ?)
           AND entry_date BETWEEN ? AND ?
           AND NOT (entry_date = ? AND entry_type = 'opening')
         ORDER BY entry_date ASC, id ASC"
    );
    if ($stmt) {
        $stmt->bind_param('ssss', $bankOps, $fromDate, $toDate, $fromDate);
        if ($stmt->execute()) {
            $res = $stmt->get_result();
            while ($res && ($r = $res->fetch_assoc())) {
                $rawRows[] = $r;
            }
        }
        $stmt->close();
    }

    $docRefs = finance_ledger_doc_refs($conn, $rawRows);

    $runCash = $openCash;
    $runBank = $openBank;
    $totCashDr = 0.0;
    $totCashCr = 0.0;
    $totBankDr = 0.0;
    $totBankCr = 0.0;
    $entries = [];

    foreach ($rawRows as $r) {
        $acct = (string) $r['account_code'];
        $dir = (string) $r['direction'];
        $amt = round((float) $r['amount'], 2);
        $etype = (string) $r['entry_type'];
        $isContra = in_array($etype, ['bank_deposit', 'cash_draw'], true);
        $isTransfer = $etype === 'account_transfer';

        $cashDr = 0.0;
        $cashCr = 0.0;
        $bankDr = 0.0;
        $bankCr = 0.0;

        if ($acct === 'cash_on_hand') {
            if ($dir === 'in') {
                $cashDr = $amt;
                $totCashDr += $amt;
                $runCash = round($runCash + $amt, 2);
            } else {
                $cashCr = $amt;
                $totCashCr += $amt;
                $runCash = round($runCash - $amt, 2);
            }
        } else {
            if ($dir === 'in') {
                $bankDr = $amt;
                $totBankDr += $amt;
                $runBank = round($runBank + $amt, 2);
            } else {
                $bankCr = $amt;
                $totBankCr += $amt;
                $runBank = round($runBank - $amt, 2);
            }
        }

        $refKey = (string) ($r['ref_type'] ?? '') . ':' . (int) ($r['ref_id'] ?? 0);
        $docRef = $docRefs[$refKey] ?? (string) $r['entry_no'];

        $entries[] = [
            'id' => (int) $r['id'],
            'entry_date' => (string) $r['entry_date'],
            'entry_no' => (string) $r['entry_no'],
            'doc_ref' => $docRef,
            'description' => (string) ($r['description'] ?? ''),
            'entry_type' => $etype,
            'type_label' => finance_entry_type_label($etype),
            'contra' => $isContra ? 'C' : ($isTransfer ? 'T' : ''),
            'cash_dr' => $cashDr,
            'cash_cr' => $cashCr,
            'cash_bal' => $runCash,
            'bank_dr' => $bankDr,
            'bank_cr' => $bankCr,
            'bank_bal' => $runBank,
            'recorded_by' => (string) ($r['recorded_by'] ?? ''),
        ];
    }

    return [
        'from' => $fromDate,
        'to' => $toDate,
        'opening_cash' => $openCash,
        'opening_bank' => $openBank,
        'totals' => [
            'cash_dr' => round($totCashDr, 2),
            'cash_cr' => round($totCashCr, 2),
            'bank_dr' => round($totBankDr, 2),
            'bank_cr' => round($totBankCr, 2),
        ],
        'closing_cash' => $runCash,
        'closing_bank' => $runBank,
        'entries' => $entries,
    ];
}

/**
 * Chartered Accountant Standard Bank Transactions Report (Bank Ledger Statement) for a date range.
 */
/**
 * Return the configured district bank account details from info_settings, or null if not set.
 */
function finance_bank_account_get(mysqli $conn): ?array
{
    $name = trim(finance_setting($conn, 'finance_bank_name', ''));
    $branch = trim(finance_setting($conn, 'finance_bank_branch', ''));
    $accName = trim(finance_setting($conn, 'finance_bank_account_name', 'Kalutara District Scout Association'));
    $accNo = trim(finance_setting($conn, 'finance_bank_account_no', ''));
    if ($name === '' && $accNo === '') {
        return null;
    }
    return [
        'bank_name' => $name,
        'branch_name' => $branch,
        'account_name' => $accName,
        'account_number' => $accNo,
    ];
}

function finance_bank_transactions_report(mysqli $conn, string $fromDate, string $toDate, int $bankAccountId = 0): array
{
    $account = null;
    if (function_exists('finance_bank_resolve')) {
        $resolved = finance_bank_resolve($conn, $bankAccountId, false);
        if (!empty($resolved['ok'])) {
            $account = $resolved['account'];
        }
    }
    $bankOps = (string) ($account['ops_code'] ?? (function_exists('finance_bank_primary_ops') ? finance_bank_primary_ops($conn) : 'bank'));
    $isPrimary = $account ? (int) ($account['is_primary'] ?? 0) === 1 : true;
    $openBank = finance_account_balance_as_at($conn, $bankOps, $fromDate, true);

    $rawRows = [];
    $stmt = $conn->prepare(
        "SELECT id, entry_no, entry_date, direction, amount, entry_type, ref_type, ref_id, description, recorded_by
         FROM finance_ledger_entry
         WHERE account_code = ?
           AND entry_date BETWEEN ? AND ?
           AND NOT (entry_date = ? AND entry_type = 'opening')
         ORDER BY entry_date ASC, id ASC"
    );
    if ($stmt) {
        $stmt->bind_param('ssss', $bankOps, $fromDate, $toDate, $fromDate);
        if ($stmt->execute()) {
            $res = $stmt->get_result();
            while ($res && ($r = $res->fetch_assoc())) {
                $rawRows[] = $r;
            }
        }
        $stmt->close();
    }

    $docRefs = finance_ledger_doc_refs($conn, $rawRows);

    $run = $openBank;
    $totIn = 0.0;
    $totOut = 0.0;
    $byCategory = [];
    $entries = [];

    foreach ($rawRows as $r) {
        $dir = (string) $r['direction'];
        $amt = round((float) $r['amount'], 2);
        $etype = (string) $r['entry_type'];
        $label = finance_entry_type_label($etype);
        $inAmt = 0.0;
        $outAmt = 0.0;
        if ($dir === 'in') {
            $inAmt = $amt;
            $totIn += $amt;
            $run = round($run + $amt, 2);
        } else {
            $outAmt = $amt;
            $totOut += $amt;
            $run = round($run - $amt, 2);
        }
        if (!isset($byCategory[$label])) {
            $byCategory[$label] = ['in' => 0.0, 'out' => 0.0, 'count' => 0];
        }
        $byCategory[$label]['in'] = round($byCategory[$label]['in'] + $inAmt, 2);
        $byCategory[$label]['out'] = round($byCategory[$label]['out'] + $outAmt, 2);
        $byCategory[$label]['count']++;

        $refKey = (string) ($r['ref_type'] ?? '') . ':' . (int) ($r['ref_id'] ?? 0);
        $docRef = $docRefs[$refKey] ?? (string) $r['entry_no'];

        $entries[] = [
            'id' => (int) $r['id'],
            'entry_date' => (string) $r['entry_date'],
            'entry_no' => (string) $r['entry_no'],
            'doc_ref' => $docRef,
            'entry_type' => $etype,
            'category' => $label,
            'description' => (string) ($r['description'] ?? ''),
            'debit_in' => $inAmt,
            'credit_out' => $outAmt,
            'balance' => $run,
            'recorded_by' => (string) ($r['recorded_by'] ?? ''),
        ];
    }

    $dueToNhq = finance_account_balance_as_at($conn, 'due_to_nhq', $toDate, false);

    return [
        'from' => $fromDate,
        'to' => $toDate,
        'opening_bank' => $openBank,
        'total_in' => round($totIn, 2),
        'total_out' => round($totOut, 2),
        'closing_bank' => $run,
        'due_to_nhq_as_at' => $dueToNhq,
        'unrestricted_headroom' => $isPrimary ? max(0.0, round($run - $dueToNhq, 2)) : null,
        'is_primary' => $isPrimary,
        'account' => $account,
        'by_category' => $byCategory,
        'entries' => $entries,
    ];
}
