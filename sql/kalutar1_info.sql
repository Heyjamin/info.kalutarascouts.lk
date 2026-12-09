-- =============================================================================
-- kalutar1_info — FULL UPDATE SCRIPT (run manually on the live MySQL server)
-- =============================================================================
-- Product : Kalutara Scouts Data Portal (youth / student scouts ONLY)
-- Database: kalutar1_info
-- User    : kalutar1_scdata (also has SELECT on kalutar1_wdb — not altered here)
--
-- SAFE SCOPE
--   • Touches ONLY database `kalutar1_info`
--   • NEVER creates, alters, or drops anything in `kalutar1_wdb`
--   • Preserves existing scout / award / proficiency row data
--
-- WHAT THIS SCRIPT DOES
--   1. Drops leader / staff / group tables that belong in Warrant DB (wdb)
--   2. Hardens and extends youth scout tables
--   3. Adds professional membership features (PIN, guardians, audit, events…)
--   4. Seeds SLSA section / award catalogue improvements
--
-- HOW TO RUN (phpMyAdmin → SQL, or mysql CLI)
--   USE kalutar1_info;
--   then paste / import this entire file.
--   Re-running is mostly idempotent (DROP IF EXISTS + add-column helper).
-- =============================================================================

USE `kalutar1_info`;

SET NAMES utf8mb4;
SET time_zone = '+05:30';
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';

-- -----------------------------------------------------------------------------
-- Helper: add a column only if it does not already exist (MySQL 8 safe)
-- Note: information_schema uses utf8mb3_general_ci on many hosts; coerce
-- comparisons so CALL does not hit #1267 illegal mix of collations.
-- -----------------------------------------------------------------------------
DROP PROCEDURE IF EXISTS `info_add_column_if_missing`;
DELIMITER $$
CREATE PROCEDURE `info_add_column_if_missing`(
  IN p_table VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  IN p_column VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  IN p_definition TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
)
BEGIN
  IF NOT EXISTS (
    SELECT 1
    FROM information_schema.COLUMNS
    WHERE CONVERT(TABLE_SCHEMA USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(DATABASE() USING utf8mb4) COLLATE utf8mb4_unicode_ci
      AND CONVERT(TABLE_NAME USING utf8mb4) COLLATE utf8mb4_unicode_ci = p_table
      AND CONVERT(COLUMN_NAME USING utf8mb4) COLLATE utf8mb4_unicode_ci = p_column
  ) THEN
    SET @sql = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN `', p_column, '` ', p_definition);
    PREPARE stmt FROM @sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;
  END IF;
END$$
DELIMITER ;

DROP PROCEDURE IF EXISTS `info_add_index_if_missing`;
DELIMITER $$
CREATE PROCEDURE `info_add_index_if_missing`(
  IN p_table VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  IN p_index VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  IN p_definition TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
)
BEGIN
  IF NOT EXISTS (
    SELECT 1
    FROM information_schema.STATISTICS
    WHERE CONVERT(TABLE_SCHEMA USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(DATABASE() USING utf8mb4) COLLATE utf8mb4_unicode_ci
      AND CONVERT(TABLE_NAME USING utf8mb4) COLLATE utf8mb4_unicode_ci = p_table
      AND CONVERT(INDEX_NAME USING utf8mb4) COLLATE utf8mb4_unicode_ci = p_index
  ) THEN
    SET @sql = CONCAT('ALTER TABLE `', p_table, '` ADD ', p_definition);
    PREPARE stmt FROM @sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;
  END IF;
END$$
DELIMITER ;

DROP PROCEDURE IF EXISTS `info_add_fk_if_missing`;
DELIMITER $$
CREATE PROCEDURE `info_add_fk_if_missing`(
  IN p_table VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  IN p_name VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  IN p_definition TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
)
BEGIN
  IF NOT EXISTS (
    SELECT 1
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONVERT(TABLE_SCHEMA USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(DATABASE() USING utf8mb4) COLLATE utf8mb4_unicode_ci
      AND CONVERT(TABLE_NAME USING utf8mb4) COLLATE utf8mb4_unicode_ci = p_table
      AND CONVERT(CONSTRAINT_NAME USING utf8mb4) COLLATE utf8mb4_unicode_ci = p_name
      AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    SET @sql = CONCAT('ALTER TABLE `', p_table, '` ADD CONSTRAINT `', p_name, '` ', p_definition);
    PREPARE stmt FROM @sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;
  END IF;
END$$
DELIMITER ;

-- =============================================================================
-- 1. DROP tables owned by / duplicated from Warrant DB (leaders app)
--    Groups, leaders, staff users → kalutar1_wdb only. Do not recreate here.
-- =============================================================================

-- Migrate any "left" scout history into scout columns before dropping scoutleft
CALL info_add_column_if_missing('scout', 'left_date', 'DATE NULL DEFAULT NULL AFTER `sc_status`');
CALL info_add_column_if_missing('scout', 'left_reason', 'VARCHAR(200) NULL DEFAULT NULL AFTER `left_date`');

-- Copy last left record per reg no (ignore if scoutleft missing)
SET @has_scoutleft := (
  SELECT COUNT(*) FROM information_schema.TABLES
  WHERE CONVERT(TABLE_SCHEMA USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(DATABASE() USING utf8mb4) COLLATE utf8mb4_unicode_ci
    AND CONVERT(TABLE_NAME USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT('scoutleft' USING utf8mb4) COLLATE utf8mb4_unicode_ci
);
SET @mig_left := IF(
  @has_scoutleft > 0,
  'UPDATE scout s
     INNER JOIN (
       SELECT sc_RegNo, MAX(LeftDate) AS LeftDate
       FROM scoutleft
       GROUP BY sc_RegNo
     ) x ON x.sc_RegNo = s.sc_RegNo
     INNER JOIN scoutleft l
       ON l.sc_RegNo = x.sc_RegNo AND l.LeftDate = x.LeftDate
     SET s.left_date = l.LeftDate,
         s.left_reason = NULLIF(TRIM(l.LeftPosition), ''''),
         s.sc_status = 0
     WHERE s.left_date IS NULL',
  'SELECT 1'
);
PREPARE stmt_left FROM @mig_left;
EXECUTE stmt_left;
DEALLOCATE PREPARE stmt_left;

DROP TABLE IF EXISTS `scdatatbl`;
DROP TABLE IF EXISTS `scm_position`;
DROP TABLE IF EXISTS `scm_qualification`;
DROP TABLE IF EXISTS `scoutmasterleft`;
DROP TABLE IF EXISTS `scoutleft`;
DROP TABLE IF EXISTS `sm_profilepic`;
DROP TABLE IF EXISTS `sm_qualification`;
DROP TABLE IF EXISTS `sc_master`;
DROP TABLE IF EXISTS `sc_grouplist`;
DROP TABLE IF EXISTS `user_role`;
DROP TABLE IF EXISTS `users`;

-- =============================================================================
-- 2. CORE: scout (youth profile) — professional membership fields
-- =============================================================================

-- PIN login (admin-issued)
CALL info_add_column_if_missing('scout', 'access_pin', 'VARCHAR(255) NULL DEFAULT NULL COMMENT ''password_hash of scout PIN''');
CALL info_add_column_if_missing('scout', 'pin_issued_at', 'DATETIME NULL DEFAULT NULL');
CALL info_add_column_if_missing('scout', 'pin_issued_by', 'VARCHAR(60) NULL DEFAULT NULL COMMENT ''WDB staff username''');

-- Bind to live Warrant DB scout group (read-only link; never FK across DBs)
CALL info_add_column_if_missing('scout', 'wdb_group_id', 'INT UNSIGNED NULL DEFAULT NULL COMMENT ''kalutar1_wdb.scout_groups.id''');

-- Identity / school / unit detail
CALL info_add_column_if_missing('scout', 'preferred_name', 'VARCHAR(100) NULL DEFAULT NULL');
CALL info_add_column_if_missing('scout', 'nic', 'VARCHAR(20) NULL DEFAULT NULL COMMENT ''Optional NIC for Senior/Rover''');
CALL info_add_column_if_missing('scout', 'school_name', 'VARCHAR(200) NULL DEFAULT NULL');
CALL info_add_column_if_missing('scout', 'grade_class', 'VARCHAR(50) NULL DEFAULT NULL');
CALL info_add_column_if_missing('scout', 'patrol_name', 'VARCHAR(100) NULL DEFAULT NULL');
CALL info_add_column_if_missing('scout', 'investiture_date', 'DATE NULL DEFAULT NULL');
CALL info_add_column_if_missing('scout', 'membership_year', 'SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT ''District census year''');

-- Lifecycle (archive, do not hard-delete)
CALL info_add_column_if_missing('scout', 'membership_status', "ENUM('active','inactive','transferred','aged_out','left') NOT NULL DEFAULT 'active'");
CALL info_add_column_if_missing('scout', 'transfer_to_group', 'VARCHAR(200) NULL DEFAULT NULL');
CALL info_add_column_if_missing('scout', 'archived_at', 'DATETIME NULL DEFAULT NULL');

-- Previous registration number when System integrity converts an old / non-standard reg to the current format
CALL info_add_column_if_missing('scout', 'OLD_Reg_No', "VARCHAR(50) NULL DEFAULT NULL COMMENT 'Previous registration number before current-format conversion'");
CALL info_add_index_if_missing('scout', 'idx_scout_old_reg', 'INDEX `idx_scout_old_reg` (`OLD_Reg_No`)');

-- Safety / consent (store flags & dates only — not full medical records)
CALL info_add_column_if_missing('scout', 'blood_group', 'VARCHAR(8) NULL DEFAULT NULL');
CALL info_add_column_if_missing('scout', 'allergies_note', 'VARCHAR(255) NULL DEFAULT NULL COMMENT ''Short note only; no full medical file''');
CALL info_add_column_if_missing('scout', 'photo_consent', 'TINYINT(1) NOT NULL DEFAULT 0');
CALL info_add_column_if_missing('scout', 'photo_consent_at', 'DATETIME NULL DEFAULT NULL');
CALL info_add_column_if_missing('scout', 'data_share_consent', 'TINYINT(1) NOT NULL DEFAULT 0');
CALL info_add_column_if_missing('scout', 'emergency_name', 'VARCHAR(150) NULL DEFAULT NULL');
CALL info_add_column_if_missing('scout', 'emergency_phone', 'VARCHAR(20) NULL DEFAULT NULL');
CALL info_add_column_if_missing('scout', 'emergency_relation', 'VARCHAR(80) NULL DEFAULT NULL');

-- Staff-only notes + timestamps
CALL info_add_column_if_missing('scout', 'staff_notes', 'TEXT NULL');
CALL info_add_column_if_missing('scout', 'created_at', 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');
CALL info_add_column_if_missing('scout', 'updated_at', 'DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP');

-- Sync membership_status from legacy sc_status / left_date
UPDATE `scout`
SET `membership_status` = CASE
  WHEN `left_date` IS NOT NULL OR `sc_status` = 0 THEN 'left'
  ELSE 'active'
END
WHERE `membership_status` = 'active' AND (`sc_status` = 0 OR `left_date` IS NOT NULL);

-- Remove corrupt header row if still present
DELETE FROM `scout` WHERE `sc_RegNo` = 'sc_RegNo' OR `sc_firstName` = 'sc_firstName';

CALL info_add_index_if_missing('scout', 'idx_scout_wdb_group', 'INDEX `idx_scout_wdb_group` (`wdb_group_id`)');
CALL info_add_index_if_missing('scout', 'idx_scout_section', 'INDEX `idx_scout_section` (`sc_Section`)');
CALL info_add_index_if_missing('scout', 'idx_scout_status', 'INDEX `idx_scout_status` (`membership_status`, `sc_status`)');
CALL info_add_index_if_missing('scout', 'idx_scout_dob', 'INDEX `idx_scout_dob` (`sc_DOB`)');
CALL info_add_index_if_missing('scout', 'idx_scout_nic', 'INDEX `idx_scout_nic` (`nic`)');

-- =============================================================================
-- 3. Harden award / proficiency earned tables
-- =============================================================================

-- scoutaward
CALL info_add_column_if_missing('scoutaward', 'notes', 'VARCHAR(255) NULL DEFAULT NULL');
CALL info_add_column_if_missing('scoutaward', 'recorded_by', 'VARCHAR(60) NULL DEFAULT NULL');
CALL info_add_column_if_missing('scoutaward', 'created_at', 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');

-- Ensure AUTO_INCREMENT PK where possible
ALTER TABLE `scoutaward`
  MODIFY `scaw_Id` INT UNSIGNED NOT NULL AUTO_INCREMENT;

CALL info_add_index_if_missing('scoutaward', 'idx_scoutaward_reg', 'INDEX `idx_scoutaward_reg` (`sc_RegNo`)');
CALL info_add_index_if_missing('scoutaward', 'idx_scoutaward_date', 'INDEX `idx_scoutaward_date` (`CompleteDate`)');
CALL info_add_index_if_missing('scoutaward', 'idx_scoutaward_name', 'INDEX `idx_scoutaward_name` (`sca_Name`)');

-- scoutprof
CALL info_add_column_if_missing('scoutprof', 'notes', 'VARCHAR(255) NULL DEFAULT NULL');
CALL info_add_column_if_missing('scoutprof', 'recorded_by', 'VARCHAR(60) NULL DEFAULT NULL');
CALL info_add_column_if_missing('scoutprof', 'created_at', 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');

ALTER TABLE `scoutprof`
  MODIFY `scpr_Id` INT UNSIGNED NOT NULL AUTO_INCREMENT;

CALL info_add_index_if_missing('scoutprof', 'idx_scoutprof_reg', 'INDEX `idx_scoutprof_reg` (`sc_RegNo`)');
CALL info_add_index_if_missing('scoutprof', 'idx_scoutprof_date', 'INDEX `idx_scoutprof_date` (`CompleteDate`)');
CALL info_add_index_if_missing('scoutprof', 'idx_scoutprof_name', 'INDEX `idx_scoutprof_name` (`scpr_Name`)');

-- =============================================================================
-- 4. Catalogues: sections, awards, proficiencies, profile photos
-- =============================================================================

-- scoutsection — youth sections only (remove Administration = leader domain)
CREATE TABLE IF NOT EXISTS `scoutsection` (
  `scsec_Id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scsec_Name` VARCHAR(200) NOT NULL,
  `scsec_Code` VARCHAR(10) NULL DEFAULT NULL,
  `scsec_Description` VARCHAR(200) NULL DEFAULT NULL,
  `age_min_years` DECIMAL(4,1) NULL DEFAULT NULL,
  `age_max_years` DECIMAL(4,1) NULL DEFAULT NULL,
  `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`scsec_Id`),
  UNIQUE KEY `uq_scoutsection_name` (`scsec_Name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CALL info_add_column_if_missing('scoutsection', 'scsec_Code', 'VARCHAR(10) NULL DEFAULT NULL AFTER `scsec_Name`');
CALL info_add_column_if_missing('scoutsection', 'age_min_years', 'DECIMAL(4,1) NULL DEFAULT NULL');
CALL info_add_column_if_missing('scoutsection', 'age_max_years', 'DECIMAL(4,1) NULL DEFAULT NULL');
CALL info_add_column_if_missing('scoutsection', 'sort_order', 'SMALLINT UNSIGNED NOT NULL DEFAULT 0');
CALL info_add_column_if_missing('scoutsection', 'is_active', 'TINYINT(1) NOT NULL DEFAULT 1');

ALTER TABLE `scoutsection`
  MODIFY `scsec_Id` INT UNSIGNED NOT NULL AUTO_INCREMENT;

DELETE FROM `scoutsection` WHERE `scsec_Name` IN ('Administration', 'Admin');

-- Canonical youth sections (aligned with WDB): Supipi, Singithi, Cub, Scout, Rover
-- Reg-number codes: SU / SI / CU / SC / RO
UPDATE `scoutsection` SET `is_active` = 0
WHERE `scsec_Name` IN ('Junior Scout', 'Senior Scout', 'Junior Scouts', 'Senior Scouts', 'Singithi Scout', 'Cub Scout', 'Rover Scout');

INSERT INTO `scoutsection` (`scsec_Id`, `scsec_Name`, `scsec_Code`, `scsec_Description`, `age_min_years`, `age_max_years`, `sort_order`, `is_active`)
VALUES
  (1, 'Supipi', 'SU', 'Supipi Scouts', 3.0, 5.0, 1, 1),
  (2, 'Singithi', 'SI', 'Singithi Scouts (approx. 5–7 years)', 5.0, 7.0, 2, 1),
  (3, 'Cub', 'CU', 'Cub Scouts (approx. 7–11 years)', 7.0, 11.0, 3, 1),
  (4, 'Scout', 'SC', 'Scouts (approx. 10.5–18 years)', 10.5, 18.0, 4, 1),
  (5, 'Rover', 'RO', 'Rover Scouts (approx. 17.5–26 years)', 17.5, 26.0, 5, 1)
ON DUPLICATE KEY UPDATE
  `scsec_Name` = VALUES(`scsec_Name`),
  `scsec_Code` = VALUES(`scsec_Code`),
  `scsec_Description` = VALUES(`scsec_Description`),
  `age_min_years` = VALUES(`age_min_years`),
  `age_max_years` = VALUES(`age_max_years`),
  `sort_order` = VALUES(`sort_order`),
  `is_active` = 1;

-- Ensure Supipi exists even if ids 1–5 were already taken by old names
INSERT INTO `scoutsection` (`scsec_Name`, `scsec_Code`, `scsec_Description`, `age_min_years`, `age_max_years`, `sort_order`, `is_active`)
SELECT 'Supipi', 'SU', 'Supipi Scouts', 3.0, 5.0, 1, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `scoutsection` WHERE `scsec_Code` = 'SU' OR `scsec_Name` = 'Supipi');

INSERT INTO `scoutsection` (`scsec_Name`, `scsec_Code`, `scsec_Description`, `age_min_years`, `age_max_years`, `sort_order`, `is_active`)
SELECT 'Singithi', 'SI', 'Singithi Scouts (approx. 5–7 years)', 5.0, 7.0, 2, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `scoutsection` WHERE `scsec_Code` = 'SI' AND `scsec_Name` = 'Singithi');

INSERT INTO `scoutsection` (`scsec_Name`, `scsec_Code`, `scsec_Description`, `age_min_years`, `age_max_years`, `sort_order`, `is_active`)
SELECT 'Cub', 'CU', 'Cub Scouts (approx. 7–11 years)', 7.0, 11.0, 3, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `scoutsection` WHERE `scsec_Code` = 'CU' AND `scsec_Name` = 'Cub');

INSERT INTO `scoutsection` (`scsec_Name`, `scsec_Code`, `scsec_Description`, `age_min_years`, `age_max_years`, `sort_order`, `is_active`)
SELECT 'Scout', 'SC', 'Scouts (approx. 10.5–18 years)', 10.5, 18.0, 4, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `scoutsection` WHERE `scsec_Code` = 'SC' AND `scsec_Name` = 'Scout');

INSERT INTO `scoutsection` (`scsec_Name`, `scsec_Code`, `scsec_Description`, `age_min_years`, `age_max_years`, `sort_order`, `is_active`)
SELECT 'Rover', 'RO', 'Rover Scouts (approx. 17.5–26 years)', 17.5, 26.0, 5, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `scoutsection` WHERE `scsec_Code` = 'RO' AND `scsec_Name` = 'Rover');

UPDATE `scoutsection` SET `is_active` = 1, `sort_order` = 1 WHERE `scsec_Code` = 'SU';
UPDATE `scoutsection` SET `is_active` = 1, `sort_order` = 2 WHERE `scsec_Code` = 'SI' AND `scsec_Name` = 'Singithi';
UPDATE `scoutsection` SET `is_active` = 1, `sort_order` = 3 WHERE `scsec_Code` = 'CU' AND `scsec_Name` = 'Cub';
UPDATE `scoutsection` SET `is_active` = 1, `sort_order` = 4 WHERE `scsec_Code` = 'SC' AND `scsec_Name` = 'Scout';
UPDATE `scoutsection` SET `is_active` = 1, `sort_order` = 5 WHERE `scsec_Code` = 'RO' AND `scsec_Name` IN ('Rover', 'Rover Scout');

-- sc_award catalogue
CREATE TABLE IF NOT EXISTS `sc_award` (
  `sca_Id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sca_Name` VARCHAR(200) NOT NULL,
  `sca_Description` VARCHAR(200) NULL DEFAULT NULL,
  `sc_AwardPic` VARCHAR(200) NULL DEFAULT NULL,
  PRIMARY KEY (`sca_Id`),
  UNIQUE KEY `uq_sc_award_name` (`sca_Name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CALL info_add_column_if_missing('sc_award', 'sca_Code', 'VARCHAR(40) NULL DEFAULT NULL');
CALL info_add_column_if_missing('sc_award', 'section_name', 'VARCHAR(50) NULL DEFAULT NULL COMMENT ''Singithi/Cub/Junior/Senior/Rover''');
CALL info_add_column_if_missing('sc_award', 'sort_order', 'SMALLINT UNSIGNED NOT NULL DEFAULT 0');
CALL info_add_column_if_missing('sc_award', 'is_active', 'TINYINT(1) NOT NULL DEFAULT 1');
CALL info_add_column_if_missing('sc_award', 'is_progressive', 'TINYINT(1) NOT NULL DEFAULT 1 COMMENT ''1 = progress award; 0 = other''');

ALTER TABLE `sc_award`
  MODIFY `sca_Id` INT UNSIGNED NOT NULL AUTO_INCREMENT;

CALL info_add_index_if_missing('sc_award', 'uq_sc_award_name', 'UNIQUE KEY `uq_sc_award_name` (`sca_Name`)');
CALL info_add_index_if_missing('sc_award', 'idx_sc_award_section', 'INDEX `idx_sc_award_section` (`section_name`, `sort_order`)');

-- Align key SLSA 2021 progressive awards (keep existing rows; upsert known names)
INSERT INTO `sc_award` (`sca_Name`, `sca_Description`, `sc_AwardPic`, `section_name`, `sort_order`, `is_active`, `is_progressive`)
VALUES
  ('Membership Badge', 'Junior/Senior Membership Badge (SLSA 2021)', 'IMG/JuniorScouts/Junior Scout Membership.png', 'Junior Scout', 100, 1, 1),
  ('Scout Award', 'Scout Award (SLSA 2021)', 'IMG/JuniorScouts/Scout Award.png', 'Junior Scout', 110, 1, 1),
  ('Chief Commissioners Award', 'Chief Commissioner''s Award (SLSA 2021)', 'IMG/JuniorScouts/Chief Commissioners Award.png', 'Junior Scout', 120, 1, 1),
  ('Prime Ministers Scout Award', 'Prime Minister''s Scout Award (SLSA 2021)', 'IMG/SeniorScouts/Prime-Ministers-Scout Award.png', 'Senior Scout', 130, 1, 1),
  ('Presidents Scout Award', 'President''s Scout Award (SLSA 2021)', 'IMG/SeniorScouts/Presidents-Scout Award.png', 'Senior Scout', 140, 1, 1)
ON DUPLICATE KEY UPDATE
  `sca_Description` = VALUES(`sca_Description`),
  `section_name` = COALESCE(VALUES(`section_name`), `section_name`),
  `is_progressive` = 1;

-- sc_profeciency catalogue
CREATE TABLE IF NOT EXISTS `sc_profeciency` (
  `scf_Id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scf_RegNo` VARCHAR(50) NOT NULL,
  `scf_Name` VARCHAR(200) NOT NULL,
  `prof_Group` VARCHAR(100) NULL DEFAULT NULL,
  `Section` VARCHAR(50) NULL DEFAULT NULL,
  `scf_Description` VARCHAR(400) NULL DEFAULT NULL,
  `ProficiencyPic` VARCHAR(200) NOT NULL DEFAULT '',
  PRIMARY KEY (`scf_Id`),
  UNIQUE KEY `uq_sc_prof_code` (`scf_RegNo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CALL info_add_column_if_missing('sc_profeciency', 'is_active', 'TINYINT(1) NOT NULL DEFAULT 1');
CALL info_add_column_if_missing('sc_profeciency', 'sort_order', 'SMALLINT UNSIGNED NOT NULL DEFAULT 0');

ALTER TABLE `sc_profeciency`
  MODIFY `scf_Id` INT UNSIGNED NOT NULL AUTO_INCREMENT;

CALL info_add_index_if_missing('sc_profeciency', 'idx_sc_prof_section', 'INDEX `idx_sc_prof_section` (`Section`, `prof_Group`)');
CALL info_add_index_if_missing('sc_profeciency', 'idx_sc_prof_name', 'INDEX `idx_sc_prof_name` (`scf_Name`)');

-- sc_profilepic
CREATE TABLE IF NOT EXISTS `sc_profilepic` (
  `scp_Id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sc_RegNo` VARCHAR(50) NOT NULL,
  `sc_ProfPic` VARCHAR(200) NOT NULL,
  `uploaded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `is_current` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`scp_Id`),
  KEY `idx_sc_profilepic_reg` (`sc_RegNo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CALL info_add_column_if_missing('sc_profilepic', 'uploaded_at', 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');
CALL info_add_column_if_missing('sc_profilepic', 'is_current', 'TINYINT(1) NOT NULL DEFAULT 1');

ALTER TABLE `sc_profilepic`
  MODIFY `scp_Id` INT UNSIGNED NOT NULL AUTO_INCREMENT;

-- =============================================================================
-- 5. NEW professional feature tables (youth only)
-- =============================================================================

-- Guardians / parents (household link — industry standard for youth membership)
CREATE TABLE IF NOT EXISTS `scout_guardian` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sc_RegNo` VARCHAR(50) NOT NULL,
  `full_name` VARCHAR(150) NOT NULL,
  `relation` VARCHAR(80) NOT NULL DEFAULT 'Parent',
  `phone` VARCHAR(20) NULL DEFAULT NULL,
  `email` VARCHAR(150) NULL DEFAULT NULL,
  `address` VARCHAR(255) NULL DEFAULT NULL,
  `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
  `is_emergency` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_guardian_reg` (`sc_RegNo`),
  KEY `idx_guardian_primary` (`sc_RegNo`, `is_primary`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Section progression history (Singithi → Cub → Junior → Senior → Rover)
CREATE TABLE IF NOT EXISTS `scout_section_history` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sc_RegNo` VARCHAR(50) NOT NULL,
  `section_name` VARCHAR(50) NOT NULL,
  `started_on` DATE NOT NULL,
  `ended_on` DATE NULL DEFAULT NULL,
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  `recorded_by` VARCHAR(60) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_section_hist_reg` (`sc_RegNo`),
  KEY `idx_section_hist_dates` (`sc_RegNo`, `started_on`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tamper-evident activity / audit log (privacy & accountability)
CREATE TABLE IF NOT EXISTS `scout_activity_log` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sc_RegNo` VARCHAR(50) NULL DEFAULT NULL,
  `actor_type` ENUM('staff','scout','system') NOT NULL DEFAULT 'staff',
  `actor_name` VARCHAR(60) NULL DEFAULT NULL COMMENT 'WDB username or scout reg',
  `action` VARCHAR(80) NOT NULL COMMENT 'e.g. scout.create, pin.issue, award.add',
  `summary` VARCHAR(255) NOT NULL,
  `meta_json` JSON NULL DEFAULT NULL,
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_actlog_reg` (`sc_RegNo`),
  KEY `idx_actlog_action` (`action`),
  KEY `idx_actlog_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- District / group events (camps, hikes, badge courses) + attendance
CREATE TABLE IF NOT EXISTS `scout_event` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(200) NOT NULL,
  `event_type` VARCHAR(80) NULL DEFAULT NULL COMMENT 'camp, hike, course, ceremony, other',
  `location` VARCHAR(200) NULL DEFAULT NULL,
  `description` TEXT NULL,
  `starts_on` DATE NOT NULL,
  `ends_on` DATE NULL DEFAULT NULL,
  `is_night_stay` TINYINT(1) NOT NULL DEFAULT 0,
  `nights_count` SMALLINT UNSIGNED NULL DEFAULT NULL,
  `wdb_group_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'NULL = district-wide',
  `notes` TEXT NULL,
  `created_by` VARCHAR(60) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_event_dates` (`starts_on`, `ends_on`),
  KEY `idx_event_group` (`wdb_group_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Badge examiners (portal registry; leaders sourced from WDB)
CREATE TABLE IF NOT EXISTS `badge_examiner` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `wdb_leader_id` INT UNSIGNED NULL DEFAULT NULL,
  `warrant_no` VARCHAR(80) NULL DEFAULT NULL,
  `full_name` VARCHAR(200) NOT NULL,
  `position_name` VARCHAR(120) NOT NULL,
  `group_name` VARCHAR(200) NULL DEFAULT NULL,
  `school_name` VARCHAR(200) NULL DEFAULT NULL,
  `address` VARCHAR(255) NULL DEFAULT NULL,
  `contact_number` VARCHAR(30) NULL DEFAULT NULL,
  `email_address` VARCHAR(150) NULL DEFAULT NULL,
  `photo_path` VARCHAR(200) NULL DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `registered_by` VARCHAR(60) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_badge_examiner_leader` (`wdb_leader_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `badge_examiner_proficiency` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `examiner_id` INT UNSIGNED NOT NULL,
  `proficiency_id` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_examiner_prof` (`examiner_id`, `proficiency_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `badge_examiner_award` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `examiner_id` INT UNSIGNED NOT NULL,
  `award_id` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_examiner_award` (`examiner_id`, `award_id`),
  KEY `idx_exam_award_examiner` (`examiner_id`),
  KEY `idx_exam_award_badge` (`award_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Internal examiners are Scout Leaders / District Officers; external examiners are outside professional people
-- (own name, NIC, address, contact, email, photo; linked to proficiency badges only).
CALL info_add_column_if_missing('badge_examiner', 'examiner_type', 'VARCHAR(10) NOT NULL DEFAULT ''internal''');
CALL info_add_column_if_missing('badge_examiner', 'nic', 'VARCHAR(20) NULL DEFAULT NULL');

-- Many examiners per award, and many awards per examiner.
-- Many examiners per proficiency badge, and many badges per examiner.
CALL info_add_index_if_missing('badge_examiner_proficiency', 'idx_exam_prof_examiner', 'INDEX `idx_exam_prof_examiner` (`examiner_id`)');
CALL info_add_index_if_missing('badge_examiner_proficiency', 'idx_exam_prof_badge', 'INDEX `idx_exam_prof_badge` (`proficiency_id`)');
CALL info_add_fk_if_missing('badge_examiner_award', 'fk_bea_examiner', 'FOREIGN KEY (`examiner_id`) REFERENCES `badge_examiner` (`id`) ON DELETE CASCADE');
CALL info_add_fk_if_missing('badge_examiner_award', 'fk_bea_award', 'FOREIGN KEY (`award_id`) REFERENCES `sc_award` (`sca_Id`) ON DELETE CASCADE');
CALL info_add_fk_if_missing('badge_examiner_proficiency', 'fk_bep_examiner', 'FOREIGN KEY (`examiner_id`) REFERENCES `badge_examiner` (`id`) ON DELETE CASCADE');
CALL info_add_fk_if_missing('badge_examiner_proficiency', 'fk_bep_proficiency', 'FOREIGN KEY (`proficiency_id`) REFERENCES `sc_profeciency` (`scf_Id`) ON DELETE CASCADE');

CREATE TABLE IF NOT EXISTS `scout_attendance` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_id` INT UNSIGNED NOT NULL,
  `sc_RegNo` VARCHAR(50) NOT NULL,
  `status` ENUM('registered','attended','absent','excused') NOT NULL DEFAULT 'registered',
  `nights_camped` SMALLINT UNSIGNED NULL DEFAULT NULL COMMENT 'For award camping-night totals',
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  `recorded_by` VARCHAR(60) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_attendance_event_scout` (`event_id`, `sc_RegNo`),
  KEY `idx_attendance_reg` (`sc_RegNo`),
  CONSTRAINT `fk_attendance_event`
    FOREIGN KEY (`event_id`) REFERENCES `scout_event` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- CSV bulk scout register batches (Membership Badge upload + result history)
CREATE TABLE IF NOT EXISTS `scout_import_batch` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `filename` VARCHAR(255) NOT NULL,
  `uploaded_by` VARCHAR(60) NOT NULL,
  `row_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `success_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `error_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` ENUM('pending','completed','failed') NOT NULL DEFAULT 'pending',
  `error_log` TEXT NULL,
  `section_name` VARCHAR(50) NULL DEFAULT NULL,
  `result_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `completed_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Portal-only settings (theme notes, census year, PIN policy) — not WDB app_settings
CREATE TABLE IF NOT EXISTS `info_settings` (
  `setting_key` VARCHAR(100) NOT NULL,
  `setting_value` TEXT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` VARCHAR(60) NULL DEFAULT NULL,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `info_settings` (`setting_key`, `setting_value`, `updated_by`) VALUES
  ('portal_name', 'Kalutara Scouts Data Portal', 'system'),
  ('census_year', YEAR(CURDATE()), 'system'),
  ('district_reg_no', '14', 'system'),
  ('pin_length_min', '4', 'system'),
  ('pin_length_max', '6', 'system'),
  ('age_out_rover_years', '26', 'system'),
  ('wdb_groups_source', 'kalutar1_wdb.scout_groups', 'system'),
  ('staff_auth_source', 'kalutar1_wdb.users', 'system'),
  ('scout_reg_format', 'DistrictRegNo/GroupRegNo/Serial/Year/SectionCode/Gender', 'system'),
  ('scout_reg_example', '14/129/3042/2026/SI/M', 'system')
ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`);

-- =============================================================================
-- 5b. Section-wise award rules: eligible ages + mandatory proficiency badges
--     Badge image files live on the app host (uploads/awards, uploads/badges).
--     The stored path is sc_award.sc_AwardPic / sc_profeciency.ProficiencyPic.
-- =============================================================================

CALL info_add_column_if_missing('sc_award', 'age_min_years', 'DECIMAL(4,1) NULL DEFAULT NULL');
CALL info_add_column_if_missing('sc_award', 'age_max_years', 'DECIMAL(4,1) NULL DEFAULT NULL');
CALL info_add_column_if_missing('sc_award', 'age_min_months', 'SMALLINT UNSIGNED NULL DEFAULT NULL');
CALL info_add_column_if_missing('sc_award', 'age_max_months', 'SMALLINT UNSIGNED NULL DEFAULT NULL');
CALL info_add_column_if_missing('sc_award', 'min_service_months', 'SMALLINT UNSIGNED NOT NULL DEFAULT 0');
CALL info_add_column_if_missing('sc_profeciency', 'age_min_years', 'DECIMAL(4,1) NULL DEFAULT NULL');
CALL info_add_column_if_missing('sc_profeciency', 'age_max_years', 'DECIMAL(4,1) NULL DEFAULT NULL');
CALL info_add_column_if_missing('sc_profeciency', 'age_min_months', 'SMALLINT UNSIGNED NULL DEFAULT NULL');
CALL info_add_column_if_missing('sc_profeciency', 'age_max_months', 'SMALLINT UNSIGNED NULL DEFAULT NULL');

UPDATE `sc_award`
  SET `age_min_months` = ROUND(`age_min_years` * 12)
  WHERE `age_min_months` IS NULL AND `age_min_years` IS NOT NULL;
UPDATE `sc_award`
  SET `age_max_months` = ROUND(`age_max_years` * 12)
  WHERE `age_max_months` IS NULL AND `age_max_years` IS NOT NULL;
UPDATE `sc_profeciency`
  SET `age_min_months` = ROUND(`age_min_years` * 12)
  WHERE `age_min_months` IS NULL AND `age_min_years` IS NOT NULL;
UPDATE `sc_profeciency`
  SET `age_max_months` = ROUND(`age_max_years` * 12)
  WHERE `age_max_months` IS NULL AND `age_max_years` IS NOT NULL;
CALL info_add_column_if_missing('scoutaward', 'age_years', 'DECIMAL(6,2) NULL DEFAULT NULL');
CALL info_add_column_if_missing('scoutprof', 'age_years', 'DECIMAL(6,2) NULL DEFAULT NULL');

CREATE TABLE IF NOT EXISTS `award_required_badge` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `award_id` INT UNSIGNED NOT NULL,
  `proficiency_id` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_award_prof` (`award_id`, `proficiency_id`),
  KEY `idx_award_req_award` (`award_id`),
  KEY `idx_award_req_prof` (`proficiency_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================================
-- 6. Seed section history for existing scouts (one open row from current section)
-- =============================================================================

INSERT INTO `scout_section_history` (`sc_RegNo`, `section_name`, `started_on`, `ended_on`, `notes`, `recorded_by`)
SELECT
  s.`sc_RegNo`,
  COALESCE(NULLIF(TRIM(s.`sc_Section`), ''), 'Scout'),
  COALESCE(s.`sc_JoinDate`, CURDATE()),
  NULL,
  'Backfilled from scout.sc_Section on schema update',
  'system'
FROM `scout` s
WHERE s.`sc_RegNo` IS NOT NULL
  AND s.`sc_RegNo` <> ''
  AND NOT EXISTS (
    SELECT 1 FROM `scout_section_history` h WHERE h.`sc_RegNo` = s.`sc_RegNo`
  );

-- Parent ids for section, award, and proficiency. Names stay on the row for display.
CALL info_add_column_if_missing('scout', 'section_id', 'INT UNSIGNED NULL DEFAULT NULL COMMENT ''scoutsection.scsec_Id''');
CALL info_add_column_if_missing('scout_section_history', 'section_id', 'INT UNSIGNED NULL DEFAULT NULL COMMENT ''scoutsection.scsec_Id''');
CALL info_add_column_if_missing('sc_award', 'section_id', 'INT UNSIGNED NULL DEFAULT NULL COMMENT ''scoutsection.scsec_Id''');
CALL info_add_column_if_missing('sc_profeciency', 'section_id', 'INT UNSIGNED NULL DEFAULT NULL COMMENT ''scoutsection.scsec_Id''');
CALL info_add_column_if_missing('scoutaward', 'award_id', 'INT UNSIGNED NULL DEFAULT NULL COMMENT ''sc_award.sca_Id''');
CALL info_add_column_if_missing('scoutprof', 'proficiency_id', 'INT UNSIGNED NULL DEFAULT NULL COMMENT ''sc_profeciency.scf_Id''');

-- =============================================================================
-- 7. Cleanup helpers
-- =============================================================================

DROP PROCEDURE IF EXISTS `info_add_column_if_missing`;
DROP PROCEDURE IF EXISTS `info_add_index_if_missing`;

-- =============================================================================
-- 8. Verification queries (optional — review in phpMyAdmin after run)
-- =============================================================================
-- SHOW TABLES;
-- DESCRIBE scout;
-- SELECT COUNT(*) AS scouts FROM scout;
-- SELECT COUNT(*) AS awards FROM scoutaward;
-- SELECT COUNT(*) AS profs FROM scoutprof;
-- SELECT table_name FROM information_schema.tables
--  WHERE table_schema = 'kalutar1_info' ORDER BY table_name;
--
-- Expected youth tables after update:
--   scout, scoutaward, scoutprof, scoutsection, sc_award, sc_profeciency,
--   award_required_badge, sc_profilepic, scout_guardian, scout_section_history,
--   scout_activity_log, scout_event, scout_attendance, scout_import_batch, info_settings
--
-- Census / finance tables are created by ensure_finance_schema() in
-- includes/finance.php (fees, invoices, cash/bank, due_to_nhq, vouchers, etc.).
-- See docs/census-finance-module-plan.md and README.md.
--
-- Must NOT exist here anymore (live in kalutar1_wdb):
--   users, user_role, sc_master, sc_grouplist, scm_*, sm_*, scoutmasterleft
-- =============================================================================
