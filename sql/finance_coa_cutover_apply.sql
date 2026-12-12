-- =============================================================================
-- COA cutover APPLY (SAFE DEFAULT = ROLLBACK)
-- Database: kalutar1_info
-- Does NOT delete finance_ledger_entry history.
-- 1) Run finance_coa_cutover_preview.sql and reconcile.
-- 2) Review the UPDATE below.
-- 3) Change ROLLBACK to COMMIT only when ready.
-- Prefer UI: FinanceCoa.php cutover flags.
-- =============================================================================

START TRANSACTION;

-- Enable dual-write (keep ops day-book feed) and mark COA as formal GL.
INSERT INTO info_settings (setting_key, setting_value, updated_by)
VALUES ('finance_coa_dual_write', '1', 'cutover_sql')
ON DUPLICATE KEY UPDATE setting_value = '1', updated_by = 'cutover_sql';

INSERT INTO info_settings (setting_key, setting_value, updated_by)
VALUES ('finance_coa_system_of_record', '1', 'cutover_sql')
ON DUPLICATE KEY UPDATE setting_value = '1', updated_by = 'cutover_sql';

-- Verify
SELECT setting_key, setting_value
FROM info_settings
WHERE setting_key IN ('finance_coa_dual_write','finance_coa_system_of_record');

-- SAFETY: leave as ROLLBACK until intentionally committed.
ROLLBACK;
-- COMMIT;
