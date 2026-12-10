-- ============================================================================
-- Kalutara Scouts Data Portal — Reset All Finance Transactions (Fresh Start)
-- Target Database: kalutar1_info
--
-- WARNING: Permanently deletes ALL finance transactions, invoices, census
-- payments, credit notes, payment vouchers, bank transfers, reconciliations,
-- financial years, ledger entries, and finance audit logs, and resets all
-- four finance_account balances to 0.00.
--
-- PRESERVED (NOT touched):
--   - census_fee, census_fee_history (fee schedule)
--   - finance_staff_capability (assigned finance officers)
--   - info_settings (district bank account details & portal settings)
--   - All scout, award, proficiency, examiner, and event tables
-- ============================================================================

SET FOREIGN_KEY_CHECKS = 0;

TRUNCATE TABLE `finance_bank_reconciliation_line`;
TRUNCATE TABLE `finance_bank_reconciliation`;
TRUNCATE TABLE `census_nhq_remittance`;
TRUNCATE TABLE `finance_payment_voucher`;
TRUNCATE TABLE `finance_withdrawal`;
TRUNCATE TABLE `finance_bank_transfer`;
TRUNCATE TABLE `finance_credit_note`;
TRUNCATE TABLE `scout_census_payment`;
TRUNCATE TABLE `leader_census_payment`;
TRUNCATE TABLE `finance_invoice_line`;
TRUNCATE TABLE `finance_invoice`;
TRUNCATE TABLE `finance_ledger_entry`;
TRUNCATE TABLE `finance_fy`;
TRUNCATE TABLE `census_collection_period`;
TRUNCATE TABLE `finance_audit_log`;

UPDATE `finance_account` SET `current_balance` = 0.00;

SET FOREIGN_KEY_CHECKS = 1;

-- Verify all accounts are zeroed:
SELECT `code`, `name`, `account_kind`, `current_balance` FROM `finance_account`;
