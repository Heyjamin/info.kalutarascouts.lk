-- Census fees, payments, invoices, cash/bank, due-to-NHQ, vouchers, FY, bank recon
-- Safe to re-run. Apply on kalutar1_info.

USE `kalutar1_info`;

CREATE TABLE IF NOT EXISTS `census_fee` (
  `census_year` SMALLINT UNSIGNED NOT NULL,
  `member_type` ENUM('scout','leader') NOT NULL,
  `fee_amount` DECIMAL(12,2) NOT NULL,
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  `updated_by` VARCHAR(80) NULL DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`census_year`, `member_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `census_fee_history` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `census_year` SMALLINT UNSIGNED NOT NULL,
  `member_type` ENUM('scout','leader') NOT NULL,
  `fee_amount` DECIMAL(12,2) NOT NULL,
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  `changed_by` VARCHAR(80) NULL DEFAULT NULL,
  `changed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cfh_year` (`census_year`, `member_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `census_collection_period` (
  `census_year` SMALLINT UNSIGNED NOT NULL,
  `status` ENUM('open','finished') NOT NULL DEFAULT 'open',
  `finished_at` DATETIME NULL DEFAULT NULL,
  `finished_by` VARCHAR(80) NULL DEFAULT NULL,
  `reopened_at` DATETIME NULL DEFAULT NULL,
  `reopened_by` VARCHAR(80) NULL DEFAULT NULL,
  `reopen_reason` VARCHAR(255) NULL DEFAULT NULL,
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  PRIMARY KEY (`census_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `finance_invoice` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `invoice_no` VARCHAR(40) NOT NULL,
  `invoice_date` DATE NOT NULL,
  `fy_label` VARCHAR(20) NOT NULL,
  `payer_type` ENUM('scout','leader','other') NOT NULL DEFAULT 'other',
  `payer_ref` INT UNSIGNED NULL DEFAULT NULL,
  `payer_name` VARCHAR(200) NULL DEFAULT NULL,
  `payer_reg_no` VARCHAR(80) NULL DEFAULT NULL,
  `payer_group` VARCHAR(200) NULL DEFAULT NULL,
  `subtotal` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('issued','void') NOT NULL DEFAULT 'issued',
  `issued_by` VARCHAR(80) NULL DEFAULT NULL,
  `issued_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `officer_name_snapshot` VARCHAR(150) NULL DEFAULT NULL,
  `officer_title_snapshot` VARCHAR(150) NULL DEFAULT NULL,
  `void_reason` VARCHAR(255) NULL DEFAULT NULL,
  `voided_by` VARCHAR(80) NULL DEFAULT NULL,
  `voided_at` DATETIME NULL DEFAULT NULL,
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_finance_invoice_no` (`invoice_no`),
  KEY `idx_fin_inv_date` (`invoice_date`),
  KEY `idx_fin_inv_fy` (`fy_label`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `finance_invoice_line` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `invoice_id` INT UNSIGNED NOT NULL,
  `line_type` ENUM('census_scout','census_leader','donation','other') NOT NULL,
  `census_year` SMALLINT UNSIGNED NULL DEFAULT NULL,
  `description` VARCHAR(255) NOT NULL,
  `qty` DECIMAL(10,2) NOT NULL DEFAULT 1.00,
  `unit_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `line_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `sc_Id` INT UNSIGNED NULL DEFAULT NULL,
  `wdb_leader_id` INT UNSIGNED NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_fil_invoice` (`invoice_id`),
  KEY `idx_fil_scout` (`sc_Id`),
  KEY `idx_fil_leader` (`wdb_leader_id`),
  CONSTRAINT `fk_fil_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `finance_invoice` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `scout_census_payment` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sc_Id` INT UNSIGNED NOT NULL,
  `sc_RegNo` VARCHAR(80) NOT NULL,
  `census_year` SMALLINT UNSIGNED NOT NULL,
  `paid_date` DATE NOT NULL,
  `fee_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `invoice_id` INT UNSIGNED NULL DEFAULT NULL,
  `invoice_line_id` INT UNSIGNED NULL DEFAULT NULL,
  `source` ENUM('manual','bulk') NOT NULL DEFAULT 'manual',
  `recorded_by` VARCHAR(80) NULL DEFAULT NULL,
  `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_scout_census_year` (`sc_Id`, `census_year`),
  KEY `idx_scp_year` (`census_year`),
  KEY `idx_scp_reg` (`sc_RegNo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `leader_census_payment` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `wdb_leader_id` INT UNSIGNED NOT NULL,
  `leader_reg_no` VARCHAR(40) NOT NULL,
  `leader_name` VARCHAR(150) NULL DEFAULT NULL,
  `wdb_group_id` INT UNSIGNED NULL DEFAULT NULL,
  `census_year` SMALLINT UNSIGNED NOT NULL,
  `paid_date` DATE NOT NULL,
  `fee_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `invoice_id` INT UNSIGNED NULL DEFAULT NULL,
  `invoice_line_id` INT UNSIGNED NULL DEFAULT NULL,
  `source` ENUM('manual','bulk') NOT NULL DEFAULT 'manual',
  `recorded_by` VARCHAR(80) NULL DEFAULT NULL,
  `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_leader_census_year` (`wdb_leader_id`, `census_year`),
  KEY `idx_lcp_year` (`census_year`),
  KEY `idx_lcp_reg` (`leader_reg_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `finance_account` (
  `code` VARCHAR(40) NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `account_kind` ENUM('asset','liability') NOT NULL DEFAULT 'asset',
  `current_balance` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `finance_account` (`code`, `name`, `account_kind`, `current_balance`, `is_active`) VALUES
  ('cash_on_hand', 'Cash on hand', 'asset', 0.00, 1),
  ('bank', 'District scout bank', 'asset', 0.00, 1),
  ('due_to_nhq', 'Due to NHQ (census)', 'liability', 0.00, 1)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

CREATE TABLE IF NOT EXISTS `finance_fy` (
  `fy_label` VARCHAR(20) NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `opening_cash` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `opening_bank` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `opening_due_to_nhq` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `closing_cash` DECIMAL(14,2) NULL DEFAULT NULL,
  `closing_bank` DECIMAL(14,2) NULL DEFAULT NULL,
  `closing_due_to_nhq` DECIMAL(14,2) NULL DEFAULT NULL,
  `status` ENUM('open','closed') NOT NULL DEFAULT 'open',
  `closed_by` VARCHAR(80) NULL DEFAULT NULL,
  `closed_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`fy_label`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `finance_ledger_entry` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `entry_no` VARCHAR(40) NOT NULL,
  `entry_date` DATE NOT NULL,
  `fy_label` VARCHAR(20) NOT NULL,
  `account_code` VARCHAR(40) NOT NULL,
  `direction` ENUM('in','out') NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `balance_after` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `entry_type` ENUM('invoice_receipt','bank_deposit','bank_withdrawal','nhq_payment','opening','reversal','adjustment') NOT NULL,
  `ref_type` VARCHAR(40) NULL DEFAULT NULL,
  `ref_id` INT UNSIGNED NULL DEFAULT NULL,
  `reverses_entry_id` INT UNSIGNED NULL DEFAULT NULL,
  `description` VARCHAR(255) NOT NULL DEFAULT '',
  `recorded_by` VARCHAR(80) NULL DEFAULT NULL,
  `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fle_entry_no` (`entry_no`),
  KEY `idx_fle_account_date` (`account_code`, `entry_date`),
  KEY `idx_fle_fy` (`fy_label`),
  KEY `idx_fle_ref` (`ref_type`, `ref_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `finance_bank_transfer` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `transfer_date` DATE NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `description` VARCHAR(255) NOT NULL,
  `cash_entry_id` INT UNSIGNED NULL DEFAULT NULL,
  `bank_entry_id` INT UNSIGNED NULL DEFAULT NULL,
  `recorded_by` VARCHAR(80) NULL DEFAULT NULL,
  `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `finance_withdrawal` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_date` DATE NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `description` VARCHAR(255) NOT NULL,
  `purpose_type` ENUM('general','nhq_census','other_payment') NOT NULL DEFAULT 'general',
  `census_year` SMALLINT UNSIGNED NULL DEFAULT NULL,
  `status` ENUM('draft','pending_auth','authorized','pending_dc','approved','rejected','cancelled') NOT NULL DEFAULT 'pending_auth',
  `requested_by` VARCHAR(80) NOT NULL,
  `requested_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `authorized_by` VARCHAR(80) NULL DEFAULT NULL,
  `authorized_at` DATETIME NULL DEFAULT NULL,
  `authorizer_role_label` VARCHAR(80) NULL DEFAULT NULL,
  `approved_by` VARCHAR(80) NULL DEFAULT NULL,
  `approved_at` DATETIME NULL DEFAULT NULL,
  `rejected_by` VARCHAR(80) NULL DEFAULT NULL,
  `rejected_at` DATETIME NULL DEFAULT NULL,
  `reject_reason` VARCHAR(255) NULL DEFAULT NULL,
  `voucher_id` INT UNSIGNED NULL DEFAULT NULL,
  `bank_entry_id` INT UNSIGNED NULL DEFAULT NULL,
  `nhq_entry_id` INT UNSIGNED NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_fw_status` (`status`),
  KEY `idx_fw_purpose` (`purpose_type`, `census_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `finance_payment_voucher` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `voucher_no` VARCHAR(40) NOT NULL,
  `voucher_date` DATE NOT NULL,
  `fy_label` VARCHAR(20) NOT NULL,
  `payee_name` VARCHAR(200) NOT NULL,
  `payee_details` VARCHAR(255) NULL DEFAULT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `amount_words` VARCHAR(255) NOT NULL DEFAULT '',
  `purpose` VARCHAR(255) NOT NULL,
  `purpose_type` ENUM('general','nhq_census','other_payment') NOT NULL DEFAULT 'general',
  `census_year` SMALLINT UNSIGNED NULL DEFAULT NULL,
  `withdrawal_id` INT UNSIGNED NULL DEFAULT NULL,
  `status` ENUM('issued','void') NOT NULL DEFAULT 'issued',
  `authorized_by_name` VARCHAR(120) NULL DEFAULT NULL,
  `authorized_at` DATETIME NULL DEFAULT NULL,
  `approved_by_name` VARCHAR(120) NULL DEFAULT NULL,
  `approved_at` DATETIME NULL DEFAULT NULL,
  `officer_name` VARCHAR(150) NULL DEFAULT NULL,
  `officer_title` VARCHAR(150) NULL DEFAULT NULL,
  `issued_by` VARCHAR(80) NULL DEFAULT NULL,
  `issued_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `void_reason` VARCHAR(255) NULL DEFAULT NULL,
  `voided_by` VARCHAR(80) NULL DEFAULT NULL,
  `voided_at` DATETIME NULL DEFAULT NULL,
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fpv_no` (`voucher_no`),
  KEY `idx_fpv_withdrawal` (`withdrawal_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `census_nhq_remittance` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `census_year` SMALLINT UNSIGNED NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `remitted_on` DATE NOT NULL,
  `withdrawal_id` INT UNSIGNED NULL DEFAULT NULL,
  `voucher_id` INT UNSIGNED NULL DEFAULT NULL,
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  `recorded_by` VARCHAR(80) NULL DEFAULT NULL,
  `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cnr_year` (`census_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `finance_bank_reconciliation` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `period_month` TINYINT UNSIGNED NOT NULL,
  `period_year` SMALLINT UNSIGNED NOT NULL,
  `statement_date` DATE NOT NULL,
  `statement_ending_balance` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `book_balance` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `cleared_deposits` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `cleared_withdrawals` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `outstanding_deposits` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `outstanding_withdrawals` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `adjusted_balance` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('draft','submitted','reviewed') NOT NULL DEFAULT 'draft',
  `prepared_by` VARCHAR(80) NULL DEFAULT NULL,
  `prepared_at` DATETIME NULL DEFAULT NULL,
  `reviewed_by` VARCHAR(80) NULL DEFAULT NULL,
  `reviewed_at` DATETIME NULL DEFAULT NULL,
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fbr_period` (`period_year`, `period_month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `finance_bank_reconciliation_line` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reconciliation_id` INT UNSIGNED NOT NULL,
  `ledger_entry_id` INT UNSIGNED NOT NULL,
  `is_cleared` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fbrl` (`reconciliation_id`, `ledger_entry_id`),
  CONSTRAINT `fk_fbrl_recon` FOREIGN KEY (`reconciliation_id`) REFERENCES `finance_bank_reconciliation` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `finance_staff_capability` (
  `wdb_user_id` INT UNSIGNED NOT NULL,
  `collector` TINYINT(1) NOT NULL DEFAULT 0,
  `authorizer` TINYINT(1) NOT NULL DEFAULT 0,
  `dc_approver` TINYINT(1) NOT NULL DEFAULT 0,
  `reconciler` TINYINT(1) NOT NULL DEFAULT 0,
  `updated_by` VARCHAR(80) NULL DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`wdb_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `finance_audit_log` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor` VARCHAR(80) NULL DEFAULT NULL,
  `action` VARCHAR(80) NOT NULL,
  `ref_type` VARCHAR(40) NULL DEFAULT NULL,
  `ref_id` INT UNSIGNED NULL DEFAULT NULL,
  `detail_json` MEDIUMTEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_fal_action` (`action`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `info_settings` (`setting_key`, `setting_value`, `updated_by`) VALUES
  ('census_year', YEAR(CURDATE()), 'system'),
  ('finance_fy_end_month', '12', 'system'),
  ('finance_census_officer_name', '', 'system'),
  ('finance_census_officer_title', 'Authorized Census Officer', 'system'),
  ('finance_bank_name', '', 'system'),
  ('finance_bank_account_name', 'Kalutara District Scout Association', 'system'),
  ('finance_bank_account_no', '', 'system'),
  ('finance_nhq_payee_name', 'National Headquarters — Sri Lanka Scout Association', 'system'),
  ('finance_nhq_payee_details', '', 'system'),
  ('finance_undeposited_warn_days', '3', 'system'),
  ('finance_retention_note', 'Retain finance records for at least 7 years for audit.', 'system')
ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`;
