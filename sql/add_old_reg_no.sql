-- Previous scout registration number (filled when System integrity converts an old / non-standard reg)
-- Safe to re-run: uses helper procs from kalutar1_info.sql when present, else plain ALTER.

USE `kalutar1_info`;

SET @col_exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'scout' AND COLUMN_NAME = 'OLD_Reg_No'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `scout` ADD COLUMN `OLD_Reg_No` VARCHAR(50) NULL DEFAULT NULL COMMENT ''Previous registration number before current-format conversion'' AFTER `sc_RegNo`',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @idx_exists := (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'scout' AND INDEX_NAME = 'idx_scout_old_reg'
);
SET @sql := IF(@idx_exists = 0,
  'CREATE INDEX `idx_scout_old_reg` ON `scout` (`OLD_Reg_No`)',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
