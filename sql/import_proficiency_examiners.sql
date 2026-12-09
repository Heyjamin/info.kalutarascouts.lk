-- Import / Update Proficiency Badge Examiners (External) and their badge links
-- Source: Profeciency Badge Examiners.csv + sc_profeciency.csv
-- Target DB: kalutar1_info (tables: badge_examiner, badge_examiner_proficiency)
-- Safe to re-run: matches existing examiners by UPPER(TRIM(full_name)), updates details,
-- and inserts missing proficiency links via INSERT IGNORE.

START TRANSACTION;

-- #1: CHITHRA RANJANI PALLEARACHCHI
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'CHITHRA RANJANI PALLEARACHCHI' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', `contact_number` = '076 249 5513', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'CHITHRA RANJANI PALLEARACHCHI', 'External Examiner', 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', '076 249 5513', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 148=CUB BOOK READER (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 148);

-- #2: D. A. A. SHANTHA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'D. A. A. SHANTHA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'WEDAWATTA, MEEGAHATHANNA', `contact_number` = '076 387 5191', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'D. A. A. SHANTHA', 'External Examiner', 'WEDAWATTA, MEEGAHATHANNA', '076 387 5191', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 153=CUB ENTERTAINER (Cub Scouts), 152=CUB MUSICIAN (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 153), (@ex_id, 152);

-- #3: D.P.M.UDAGEDARA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'D.P.M.UDAGEDARA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', `contact_number` = '070 583 4694', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'D.P.M.UDAGEDARA', 'External Examiner', 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', '070 583 4694', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 152=CUB MUSICIAN (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 152);

-- #4: E.P.PRADEEPIKA SAMANMALI
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'E.P.PRADEEPIKA SAMANMALI' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', `contact_number` = '0715341676', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'E.P.PRADEEPIKA SAMANMALI', 'External Examiner', 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', '0715341676', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 143=CUB ATHLETE (Cub Scouts), 157=CUB FIRST AIDER (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 143), (@ex_id, 157);

-- #5: G P M A NUWAN JEEWANTHA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'G P M A NUWAN JEEWANTHA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'NO. 01, MUHANDIRAM WATTA, HALKANDAWILA', `contact_number` = '071 754 0800, 034 229 8981', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'G P M A NUWAN JEEWANTHA', 'External Examiner', 'NO. 01, MUHANDIRAM WATTA, HALKANDAWILA', '071 754 0800, 034 229 8981', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 7=JUNIOR FIRST AID (Junior Scout), 59=JUNIOR COLLECTOR (Junior Scout), 60=JUNIOR HAPPY HOME (Junior Scout), 61=JUNIOR SAVER (Junior Scout), 2=MISSIONER (Junior Scout), 139=Scouts Go Solar Challenge - J (Junior Scout), 68=AMBULANCE (Senior Scout), 132=Messengers of Peace (MoP) - S (Senior Scout), 93=ORGANISER (Senior Scout)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 7), (@ex_id, 59), (@ex_id, 60), (@ex_id, 61), (@ex_id, 2), (@ex_id, 139), (@ex_id, 68), (@ex_id, 132), (@ex_id, 93);

-- #6: G. A. C. D. GURUSINGHE
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'G. A. C. D. GURUSINGHE' LIMIT 1);
UPDATE `badge_examiner` SET `address` = '2ND LANE, BARODELWATTA, MEEGAHATHANNA', `contact_number` = '071 524 6454', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'G. A. C. D. GURUSINGHE', 'External Examiner', '2ND LANE, BARODELWATTA, MEEGAHATHANNA', '071 524 6454', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 163=CUB LITTLE SAVER (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 163);

-- #7: G. A. K. DEEPTHI
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'G. A. K. DEEPTHI' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'NO.646, WEDAWATTA, MEEGAHATHANNA', `contact_number` = '071 811 8838', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'G. A. K. DEEPTHI', 'External Examiner', 'NO.646, WEDAWATTA, MEEGAHATHANNA', '071 811 8838', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 157=CUB FIRST AIDER (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 157);

-- #8: GANGWARI CHANDANA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'GANGWARI CHANDANA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'NO. 189/1, PUWAKWATTA, DHARGA TOWN', `contact_number` = '071 724 8104', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'GANGWARI CHANDANA', 'External Examiner', 'NO. 189/1, PUWAKWATTA, DHARGA TOWN', '071 724 8104', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 148=CUB BOOK READER (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 148);

-- #9: H A SURANGA PERERA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'H A SURANGA PERERA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'NO. 77/B, WEDAUNHENA, KALAWILA, BERUWALA', `contact_number` = '077 751 2933', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'H A SURANGA PERERA', 'External Examiner', 'NO. 77/B, WEDAUNHENA, KALAWILA, BERUWALA', '077 751 2933', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 146=CUB SWIMMER (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 146);

-- #10: H B LAHIRU SAMEERA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'H B LAHIRU SAMEERA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'NO. 245/S/24, NAGAHADUWA, PAYAGALA', `contact_number` = '071 156 3947', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'H B LAHIRU SAMEERA', 'External Examiner', 'NO. 245/S/24, NAGAHADUWA, PAYAGALA', '071 156 3947', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 166=CUB ARTIST (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 166);

-- #11: H M NISHANI SAMANTHIKA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'H M NISHANI SAMANTHIKA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'MUSAEUS COLLEGE, KALUTARA', `contact_number` = '076 328 8817', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'H M NISHANI SAMANTHIKA', 'External Examiner', 'MUSAEUS COLLEGE, KALUTARA', '076 328 8817', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 148=CUB BOOK READER (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 148);

-- #12: I. A. GEBALANA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'I. A. GEBALANA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'KUMBADUUWA, MEEGAHATHANNA', `contact_number` = '078 841 0119', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'I. A. GEBALANA', 'External Examiner', 'KUMBADUUWA, MEEGAHATHANNA', '078 841 0119', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 155=CUB COLLECTOR (Cub Scouts), 161=CUB GARDNER (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 155), (@ex_id, 161);

-- #13: IRESHA KANNANGARA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'IRESHA KANNANGARA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'MIYUSEUS VIDYALAYA, DEDIYAWALA', `contact_number` = '070 795 2160', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'IRESHA KANNANGARA', 'External Examiner', 'MIYUSEUS VIDYALAYA, DEDIYAWALA', '070 795 2160', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 164=CUB HAPPY HOME (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 164);

-- #14: K A B SWARNA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'K A B SWARNA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'NEAR THE SCHOOL, KEERANTHIDIYA, NAWUTHTHUDUWA, MATHUGAMA', `contact_number` = '070 613 7001', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'K A B SWARNA', 'External Examiner', 'NEAR THE SCHOOL, KEERANTHIDIYA, NAWUTHTHUDUWA, MATHUGAMA', '070 613 7001', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 158=CUB GUIDE (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 158);

-- #15: K D P P KAUSHALYA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'K D P P KAUSHALYA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'NO. 09, HAPUWATTA, KARADAGODA, BERUWALA', `contact_number` = '074 005 7034', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'K D P P KAUSHALYA', 'External Examiner', 'NO. 09, HAPUWATTA, KARADAGODA, BERUWALA', '074 005 7034', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 166=CUB ARTIST (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 166);

-- #16: K D THILINI
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'K D THILINI' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'MUSAEUS COLLEGE, KALUTARA', `contact_number` = '077 157 0657', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'K D THILINI', 'External Examiner', 'MUSAEUS COLLEGE, KALUTARA', '077 157 0657', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 162=CUB HOUSE ORDERLY (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 162);

-- #17: K N KARUNATHILAKA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'K N KARUNATHILAKA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'NO. 297, NEW CITY ROAD, KALAWILA, BERUWALA', `contact_number` = '077 865 5298', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'K N KARUNATHILAKA', 'External Examiner', 'NO. 297, NEW CITY ROAD, KALAWILA, BERUWALA', '077 865 5298', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 164=CUB HAPPY HOME (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 164);

-- #18: K. H. D. A. C. DAYARATHNA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'K. H. D. A. C. DAYARATHNA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'NEAR THE 7TH MILE POST, MEEGAHATHANNA', `contact_number` = '071 789 0355', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'K. H. D. A. C. DAYARATHNA', 'External Examiner', 'NEAR THE 7TH MILE POST, MEEGAHATHANNA', '071 789 0355', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 166=CUB ARTIST (Cub Scouts), 143=CUB ATHLETE (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 166), (@ex_id, 143);

-- #19: K. J. N. UDAYANGA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'K. J. N. UDAYANGA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', `contact_number` = '077 588 7319', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'K. J. N. UDAYANGA', 'External Examiner', 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', '077 588 7319', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 146=CUB SWIMMER (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 146);

-- #20: K. L. ROHINI
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'K. L. ROHINI' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', `contact_number` = '074 022 8967', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'K. L. ROHINI', 'External Examiner', 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', '074 022 8967', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 161=CUB GARDNER (Cub Scouts), 154=CUB HANDYCRAFTMAN (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 161), (@ex_id, 154);

-- #21: K. S. WISNAYAKE
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'K. S. WISNAYAKE' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'PITAWAKANDA, BAMBARELLA, MEEGAHATHANNA', `contact_number` = '071 452 7254', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'K. S. WISNAYAKE', 'External Examiner', 'PITAWAKANDA, BAMBARELLA, MEEGAHATHANNA', '071 452 7254', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 167=CUB FOLK DANCER (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 167);

-- #22: K. SANJU HARSHIKA DE SILVA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'K. SANJU HARSHIKA DE SILVA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', `contact_number` = '077 256 2496', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'K. SANJU HARSHIKA DE SILVA', 'External Examiner', 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', '077 256 2496', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 166=CUB ARTIST (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 166);

-- #23: K. T. D. WIJEWARDHANA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'K. T. D. WIJEWARDHANA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'GALLANAMULLA, PALAWATTA', `contact_number` = '071 609 4701', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'K. T. D. WIJEWARDHANA', 'External Examiner', 'GALLANAMULLA, PALAWATTA', '071 609 4701', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 158=CUB GUIDE (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 158);

-- #24: L. A. GUNAWARDHANA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'L. A. GUNAWARDHANA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'GURUWATTA, MEEGAHATHANNA', `contact_number` = '076 759 8263', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'L. A. GUNAWARDHANA', 'External Examiner', 'GURUWATTA, MEEGAHATHANNA', '076 759 8263', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 148=CUB BOOK READER (Cub Scouts), 151=CUB COMPUTER KNOWLEDGE (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 148), (@ex_id, 151);

-- #25: L. G. S. PRASANGIKA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'L. G. S. PRASANGIKA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'KAKUNAGEWATTA, WALALLAWITA', `contact_number` = '071 107 2628', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'L. G. S. PRASANGIKA', 'External Examiner', 'KAKUNAGEWATTA, WALALLAWITA', '071 107 2628', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 164=CUB HAPPY HOME (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 164);

-- #26: LAKMINI VIDARSHAN PATHIRAGE VIDANAPATHIRANA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'LAKMINI VIDARSHAN PATHIRAGE VIDANAPATHIRANA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'MUSAEUS COLLEGE, KALUTARA NORTH', `contact_number` = '076 912 2605', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'LAKMINI VIDARSHAN PATHIRAGE VIDANAPATHIRANA', 'External Examiner', 'MUSAEUS COLLEGE, KALUTARA NORTH', '076 912 2605', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 161=CUB GARDNER (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 161);

-- #27: M D A INDIKA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'M D A INDIKA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'NO. 647, NEW KALAWILA, BERUWALA', `contact_number` = '077 009 7217', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'M D A INDIKA', 'External Examiner', 'NO. 647, NEW KALAWILA, BERUWALA', '077 009 7217', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 157=CUB FIRST AIDER (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 157);

-- #28: M. LAHIRU RASHMIKA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'M. LAHIRU RASHMIKA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', `contact_number` = '077 597 8159', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'M. LAHIRU RASHMIKA', 'External Examiner', 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', '077 597 8159', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 144=CUB CYCLIST (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 144);

-- #29: MALANI RUDRIGO
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'MALANI RUDRIGO' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'NO.05, SAMAGIWATTA, MEEGAHATHANNA', `contact_number` = '078 976 2138', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'MALANI RUDRIGO', 'External Examiner', 'NO.05, SAMAGIWATTA, MEEGAHATHANNA', '078 976 2138', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 162=CUB HOUSE ORDERLY (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 162);

-- #30: N D CHAMARI KAUSHALYA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'N D CHAMARI KAUSHALYA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'NO. 77/B, WEDAUNHENA, KALAWILA, BERUWALA', `contact_number` = '077 307 7060', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'N D CHAMARI KAUSHALYA', 'External Examiner', 'NO. 77/B, WEDAUNHENA, KALAWILA, BERUWALA', '077 307 7060', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 148=CUB BOOK READER (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 148);

-- #31: P. M. S. PALANSOORIYA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'P. M. S. PALANSOORIYA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', `contact_number` = '070 704 9571', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'P. M. S. PALANSOORIYA', 'External Examiner', 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', '070 704 9571', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 153=CUB ENTERTAINER (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 153);

-- #32: P.C.H.DAYARATHNA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'P.C.H.DAYARATHNA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', `contact_number` = '074 036 4189', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'P.C.H.DAYARATHNA', 'External Examiner', 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', '074 036 4189', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 167=CUB FOLK DANCER (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 167);

-- #33: R. H. UDARI
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'R. H. UDARI' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', `contact_number` = '071 562 5272', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'R. H. UDARI', 'External Examiner', 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', '071 562 5272', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 150=CUB SCIENTIST (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 150);

-- #34: S D CHAMILA KUMUDINI SIRIWARDANA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'S D CHAMILA KUMUDINI SIRIWARDANA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'MUSAEUS COLLEGE, KALUTARA', `contact_number` = '076 123 5158', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'S D CHAMILA KUMUDINI SIRIWARDANA', 'External Examiner', 'MUSAEUS COLLEGE, KALUTARA', '076 123 5158', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 158=CUB GUIDE (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 158);

-- #35: S K NISHAN MADHUSANKA DE SILVA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'S K NISHAN MADHUSANKA DE SILVA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'TEMPLE ROAD, DEWAGODA, MEEGAMA, DHARGA TOWN', `contact_number` = '076 486 0340', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'S K NISHAN MADHUSANKA DE SILVA', 'External Examiner', 'TEMPLE ROAD, DEWAGODA, MEEGAMA, DHARGA TOWN', '076 486 0340', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 143=CUB ATHLETE (Cub Scouts), 144=CUB CYCLIST (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 143), (@ex_id, 144);

-- #36: S K VITHANAGE
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'S K VITHANAGE' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'MUSAEUS COLLEGE, KALUTARA NORTH', `contact_number` = '070 761 9013', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'S K VITHANAGE', 'External Examiner', 'MUSAEUS COLLEGE, KALUTARA NORTH', '070 761 9013', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 157=CUB FIRST AIDER (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 157);

-- #37: S S FERNANDO
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'S S FERNANDO' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'KARUWALATHUDUWA, KALAWILA', `contact_number` = '074 374 0135', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'S S FERNANDO', 'External Examiner', 'KARUWALATHUDUWA, KALAWILA', '074 374 0135', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 155=CUB COLLECTOR (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 155);

-- #38: S.A.H.S.K. HIMALI
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'S.A.H.S.K. HIMALI' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', `contact_number` = '074 334 1197', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'S.A.H.S.K. HIMALI', 'External Examiner', 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', '074 334 1197', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 158=CUB GUIDE (Cub Scouts), 162=CUB HOUSE ORDERLY (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 158), (@ex_id, 162);

-- #39: SAMARASINGHE ARACHCHIGE DONA BHAGYA CHANDANI SAMARASINGHE
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'SAMARASINGHE ARACHCHIGE DONA BHAGYA CHANDANI SAMARASINGHE' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'NO. 152/A, MALEVANGODA, KALAWILA, BERUWALA', `contact_number` = '074 149 3540', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'SAMARASINGHE ARACHCHIGE DONA BHAGYA CHANDANI SAMARASINGHE', 'External Examiner', 'NO. 152/A, MALEVANGODA, KALAWILA, BERUWALA', '074 149 3540', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 162=CUB HOUSE ORDERLY (Cub Scouts), 152=CUB MUSICIAN (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 162), (@ex_id, 152);

-- #40: T A NERANJALA KUMARI
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'T A NERANJALA KUMARI' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'KADUWRA AREA, YATIYANA, AGALAWATTA', `contact_number` = '077 612 9278', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'T A NERANJALA KUMARI', 'External Examiner', 'KADUWRA AREA, YATIYANA, AGALAWATTA', '077 612 9278', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 148=CUB BOOK READER (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 148);

-- #41: THARINDRI PERERA
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'THARINDRI PERERA' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', `contact_number` = '071 640 2994', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'THARINDRI PERERA', 'External Examiner', 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', '071 640 2994', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 151=CUB COMPUTER KNOWLEDGE (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 151);

-- #42: UDENI CHITHRANGANI
SET @ex_id = (SELECT `id` FROM `badge_examiner` WHERE UPPER(TRIM(`full_name`)) = 'UDENI CHITHRANGANI' LIMIT 1);
UPDATE `badge_examiner` SET `address` = 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', `contact_number` = '077 543 0236', `position_name` = 'External Examiner', `examiner_type` = 'external', `is_active` = 1 WHERE `id` = @ex_id;
INSERT INTO `badge_examiner` (`wdb_leader_id`, `warrant_no`, `full_name`, `position_name`, `address`, `contact_number`, `examiner_type`, `is_active`, `registered_by`)
SELECT NULL, NULL, 'UDENI CHITHRANGANI', 'External Examiner', 'C.W.W.KANNANGARA CENTRAL COLLEGE, MATHUGAMA', '077 543 0236', 'external', 1, 'manual_import'
WHERE @ex_id IS NULL;
SET @ex_id = COALESCE(@ex_id, LAST_INSERT_ID());
-- Badges: 155=CUB COLLECTOR (Cub Scouts)
INSERT IGNORE INTO `badge_examiner_proficiency` (`examiner_id`, `proficiency_id`) VALUES (@ex_id, 155);

COMMIT;
