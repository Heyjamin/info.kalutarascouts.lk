-- =============================================================================
-- Additive FY creditors opening columns (data-safe)
-- Database: kalutar1_info
-- Existing rows get DEFAULT 0. Safe if columns already exist (run checks first).
-- Application also adds these via ensure_finance_schema() on Finance page load.
-- =============================================================================

-- Preview
SELECT COLUMN_NAME
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'finance_fy'
  AND COLUMN_NAME IN ('opening_due_to_creditors', 'closing_due_to_creditors');

-- Apply only when missing (MySQL 8+ IF NOT EXISTS supported on ADD COLUMN in 8.0.12+)
ALTER TABLE `finance_fy`
  ADD COLUMN IF NOT EXISTS `opening_due_to_creditors` DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER `opening_due_to_nhq`,
  ADD COLUMN IF NOT EXISTS `closing_due_to_creditors` DECIMAL(14,2) NULL DEFAULT NULL AFTER `closing_due_to_nhq`;
