-- =============================================================================
-- Incremental update: youth sections + reg-number settings (kalutar1_info ONLY)
-- Run manually if the full kalutar1_info.sql already ran earlier.
-- Does NOT touch kalutar1_wdb.
-- =============================================================================

USE `kalutar1_info`;
SET NAMES utf8mb4;

-- Sections: Supipi, Singithi, Cub, Scout, Rover (codes SU SI CU SC RO)
UPDATE `scoutsection` SET `is_active` = 0
WHERE `scsec_Name` IN (
  'Junior Scout', 'Senior Scout', 'Junior Scouts', 'Senior Scouts',
  'Singithi Scout', 'Cub Scout', 'Rover Scout', 'Administration', 'Admin'
);

INSERT INTO `scoutsection` (`scsec_Name`, `scsec_Code`, `scsec_Description`, `age_min_years`, `age_max_years`, `sort_order`, `is_active`)
SELECT 'Supipi', 'SU', 'Supipi Scouts', 3.0, 5.0, 1, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `scoutsection` WHERE `scsec_Code` = 'SU' OR `scsec_Name` = 'Supipi');

INSERT INTO `scoutsection` (`scsec_Name`, `scsec_Code`, `scsec_Description`, `age_min_years`, `age_max_years`, `sort_order`, `is_active`)
SELECT 'Singithi', 'SI', 'Singithi Scouts (approx. 5–7 years)', 5.0, 7.0, 2, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `scoutsection` WHERE `scsec_Code` = 'SI' AND `scsec_Name` = 'Singithi');

INSERT INTO `scoutsection` (`scsec_Name`, `scsec_Code`, `scsec_Description`, `age_min_years`, `age_max_years`, `sort_order`, `is_active`)
SELECT 'Cub', 'CU', 'Cub Scouts (approx. 7–11 years)', 7.0, 11.0, 3, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `scoutsection` WHERE `scsec_Code` = 'CU' AND `scsec_Name` = 'Cub');

INSERT INTO `scoutsection` (`scsec_Name`, `scsec_Code`, `scsec_Description`, `age_min_years`, `age_max_years`, `sort_order`, `is_active`)
SELECT 'Scout', 'SC', 'Scouts (approx. 10.5–18 years)', 10.5, 18.0, 4, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `scoutsection` WHERE `scsec_Code` = 'SC' AND `scsec_Name` = 'Scout');

INSERT INTO `scoutsection` (`scsec_Name`, `scsec_Code`, `scsec_Description`, `age_min_years`, `age_max_years`, `sort_order`, `is_active`)
SELECT 'Rover', 'RO', 'Rover Scouts (approx. 17.5–26 years)', 17.5, 26.0, 5, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `scoutsection` WHERE `scsec_Code` = 'RO' AND `scsec_Name` = 'Rover');

UPDATE `scoutsection` SET `is_active` = 1, `scsec_Code` = 'SU', `sort_order` = 1 WHERE `scsec_Name` = 'Supipi';
UPDATE `scoutsection` SET `is_active` = 1, `scsec_Code` = 'SI', `sort_order` = 2 WHERE `scsec_Name` = 'Singithi';
UPDATE `scoutsection` SET `is_active` = 1, `scsec_Code` = 'CU', `sort_order` = 3 WHERE `scsec_Name` = 'Cub';
UPDATE `scoutsection` SET `is_active` = 1, `scsec_Code` = 'SC', `sort_order` = 4 WHERE `scsec_Name` = 'Scout';
UPDATE `scoutsection` SET `is_active` = 1, `scsec_Code` = 'RO', `sort_order` = 5 WHERE `scsec_Name` = 'Rover';

CREATE TABLE IF NOT EXISTS `info_settings` (
  `setting_key` VARCHAR(100) NOT NULL,
  `setting_value` TEXT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` VARCHAR(60) NULL DEFAULT NULL,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `info_settings` (`setting_key`, `setting_value`, `updated_by`) VALUES
  ('district_reg_no', '14', 'system'),
  ('scout_reg_format', 'DistrictRegNo/GroupRegNo/Serial/Year/SectionCode/Gender', 'system'),
  ('scout_reg_example', '14/129/3042/2026/SI/M', 'system')
ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`);

-- Optional check:
-- SELECT scsec_Id, scsec_Name, scsec_Code, sort_order, is_active FROM scoutsection ORDER BY sort_order, scsec_Id;
