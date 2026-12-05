-- Kalutara District Warrant Register
-- Run once in phpMyAdmin, database kalutar1_wdb.
-- Creates tables only. No accounts and no passwords.
--
-- Also kept in this repo as the read-bind reference for info.kalutarascouts.lk:
-- staff auth, scout_groups picker, and badge-examiner import
-- (see docs/SRS.md §4.2, docs/spec.md §3.3, includes/examiners.php).
-- The Scout Data Portal must never ALTER/INSERT/UPDATE/DELETE these tables.

SET NAMES utf8mb4;
SET time_zone = '+05:30';

CREATE TABLE users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(150) NOT NULL,
  email VARCHAR(190) NOT NULL,
  designation VARCHAR(120) NULL,
  phone VARCHAR(40) NULL,
  address VARCHAR(300) NULL,
  username VARCHAR(60) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('administrator', 'operator', 'viewer') NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  activated_at DATETIME NULL,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_tokens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  purpose ENUM('activation', 'reset') NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_user_tokens_hash (token_hash),
  KEY ix_user_tokens_user (user_id, purpose),
  CONSTRAINT fk_user_tokens_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_presence (
  session_key CHAR(64) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  last_seen_at DATETIME NOT NULL,
  PRIMARY KEY (session_key),
  KEY ix_user_presence_seen (last_seen_at),
  KEY ix_user_presence_user (user_id),
  CONSTRAINT fk_user_presence_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE appointment_posts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  code VARCHAR(20) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_posts_name (name),
  UNIQUE KEY uq_posts_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE scout_groups (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(200) NOT NULL,
  registration_number VARCHAR(40) NOT NULL,
  nhq_registration_number VARCHAR(40) NULL,
  date_of_issue DATE NULL DEFAULT NULL,
  date_of_register DATE NULL DEFAULT NULL,
  school_or_institute VARCHAR(200) NOT NULL,
  address VARCHAR(300) NOT NULL,
  contact VARCHAR(120) NOT NULL,
  logo_path VARCHAR(80) NULL,
  scarf_path VARCHAR(80) NULL,
  certificate_path VARCHAR(80) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_scout_groups_name (name),
  UNIQUE KEY uq_scout_groups_registration (registration_number),
  UNIQUE KEY uq_scout_groups_nhq (nhq_registration_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE people (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(150) NOT NULL,
  gender ENUM('M', 'F') NOT NULL,
  date_of_birth DATE NOT NULL,
  address VARCHAR(300) NOT NULL,
  phone VARCHAR(40) NOT NULL,
  email VARCHAR(190) NULL,
  nic VARCHAR(12) NOT NULL,
  pin VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL,
  created_by INT UNSIGNED NOT NULL,
  updated_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_people_nic (nic),
  KEY ix_people_name (full_name),
  CONSTRAINT fk_people_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT fk_people_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE scout_sections (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(40) NOT NULL,
  code VARCHAR(20) NOT NULL,
  sort_order INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_scout_sections_name (name),
  UNIQUE KEY uq_scout_sections_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leaders (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  person_id INT UNSIGNED NOT NULL,
  registration_number VARCHAR(40) NOT NULL,
  section_id INT UNSIGNED NOT NULL,
  scout_group_id INT UNSIGNED NULL,
  photo_path VARCHAR(80) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NOT NULL,
  updated_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_leaders_person (person_id),
  UNIQUE KEY uq_leaders_registration (registration_number),
  KEY ix_leaders_section (section_id),
  KEY ix_leaders_group (scout_group_id),
  KEY ix_leaders_active (is_active),
  CONSTRAINT fk_leaders_person FOREIGN KEY (person_id) REFERENCES people (id) ON DELETE RESTRICT,
  CONSTRAINT fk_leaders_section FOREIGN KEY (section_id) REFERENCES scout_sections (id) ON DELETE RESTRICT,
  CONSTRAINT fk_leaders_group FOREIGN KEY (scout_group_id) REFERENCES scout_groups (id) ON DELETE RESTRICT,
  CONSTRAINT fk_leaders_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT fk_leaders_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE district_posts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_district_posts_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leader_district_appointments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  leader_id INT UNSIGNED NOT NULL,
  district_post_id INT UNSIGNED NOT NULL,
  appointed_on DATE NOT NULL,
  retired_on DATE NULL,
  current_flag TINYINT AS (CASE WHEN retired_on IS NULL THEN 1 ELSE NULL END) STORED,
  created_by INT UNSIGNED NOT NULL,
  updated_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_leader_district_current (leader_id, current_flag),
  KEY ix_leader_district_post (district_post_id),
  CONSTRAINT fk_leader_district_leader FOREIGN KEY (leader_id) REFERENCES leaders (id) ON DELETE RESTRICT,
  CONSTRAINT fk_leader_district_post FOREIGN KEY (district_post_id) REFERENCES district_posts (id) ON DELETE RESTRICT,
  CONSTRAINT fk_leader_district_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT fk_leader_district_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE training_stages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL,
  code VARCHAR(40) NOT NULL,
  sort_order INT UNSIGNED NOT NULL,
  records_award TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_training_stages_name (name),
  UNIQUE KEY uq_training_stages_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE training_statuses (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(40) NOT NULL,
  code VARCHAR(40) NOT NULL,
  sort_order INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_training_statuses_name (name),
  UNIQUE KEY uq_training_statuses_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE warrants (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  leader_id INT UNSIGNED NOT NULL,
  appointment_post_id INT UNSIGNED NOT NULL,
  warrant_number VARCHAR(40) NOT NULL,
  warrant_number_key VARCHAR(40) AS (LOWER(TRIM(warrant_number))) STORED,
  issued_on DATE NOT NULL,
  valid_until DATE NOT NULL,
  scout_group_id INT UNSIGNED NOT NULL,
  district VARCHAR(120) NOT NULL,
  status ENUM('active', 'suspended', 'cancelled') NOT NULL DEFAULT 'active',
  custody ENUM('on_hand', 'at_headquarters') NOT NULL DEFAULT 'on_hand',
  scan_storage_name VARCHAR(80) NOT NULL,
  scan_original_name VARCHAR(255) NOT NULL,
  scan_uploaded_at DATETIME NOT NULL,
  remarks VARCHAR(500) NULL,
  created_by INT UNSIGNED NOT NULL,
  updated_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_warrants_number_key (warrant_number_key),
  KEY ix_warrants_status (status),
  KEY ix_warrants_custody (custody),
  KEY ix_warrants_valid_until (valid_until),
  KEY ix_warrants_issued_on (issued_on),
  KEY ix_warrants_scout_group (scout_group_id),
  KEY ix_warrants_leader (leader_id),
  CONSTRAINT fk_warrants_leader FOREIGN KEY (leader_id) REFERENCES leaders (id) ON DELETE RESTRICT,
  CONSTRAINT fk_warrants_scout_group FOREIGN KEY (scout_group_id) REFERENCES scout_groups (id) ON DELETE RESTRICT,
  CONSTRAINT fk_warrants_post FOREIGN KEY (appointment_post_id) REFERENCES appointment_posts (id) ON DELETE RESTRICT,
  CONSTRAINT fk_warrants_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT fk_warrants_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE counsellors (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  leader_id INT UNSIGNED NOT NULL,
  registration_number VARCHAR(40) NOT NULL,
  appointment_post_id INT UNSIGNED NULL,
  warrant_id INT UNSIGNED NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NOT NULL,
  updated_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_counsellors_leader (leader_id),
  UNIQUE KEY uq_counsellors_registration (registration_number),
  UNIQUE KEY uq_counsellors_warrant (warrant_id),
  KEY ix_counsellors_post (appointment_post_id),
  CONSTRAINT fk_counsellors_leader FOREIGN KEY (leader_id) REFERENCES leaders (id) ON DELETE RESTRICT,
  CONSTRAINT fk_counsellors_post FOREIGN KEY (appointment_post_id) REFERENCES appointment_posts (id) ON DELETE RESTRICT,
  CONSTRAINT fk_counsellors_warrant FOREIGN KEY (warrant_id) REFERENCES warrants (id) ON DELETE RESTRICT,
  CONSTRAINT fk_counsellors_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT fk_counsellors_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE external_counsellors (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sequence_no INT UNSIGNED NOT NULL,
  registration_number VARCHAR(20) NOT NULL,
  full_name VARCHAR(150) NOT NULL,
  address VARCHAR(300) NOT NULL,
  gender ENUM('M', 'F') NOT NULL,
  phone VARCHAR(40) NOT NULL,
  scout_district VARCHAR(120) NOT NULL,
  designation VARCHAR(120) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NOT NULL,
  updated_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_external_counsellors_sequence (sequence_no),
  UNIQUE KEY uq_external_counsellors_registration (registration_number),
  KEY ix_external_counsellors_name (full_name),
  CONSTRAINT fk_external_counsellors_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT fk_external_counsellors_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leader_training_events (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  leader_id INT UNSIGNED NOT NULL,
  stage_id INT UNSIGNED NOT NULL,
  section_id INT UNSIGNED NULL,
  status_id INT UNSIGNED NOT NULL,
  status_on DATE NOT NULL,
  counsellor_id INT UNSIGNED NULL,
  external_counsellor_id INT UNSIGNED NULL,
  award_number VARCHAR(40) NULL,
  awarded_on DATE NULL,
  recorded_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_training_events_leader_stage (leader_id, stage_id, id),
  KEY ix_training_events_stage_status (stage_id, status_id),
  KEY ix_training_events_section (section_id),
  KEY ix_training_events_counsellor (counsellor_id),
  KEY ix_training_events_external_counsellor (external_counsellor_id),
  CONSTRAINT fk_training_events_leader FOREIGN KEY (leader_id) REFERENCES leaders (id) ON DELETE RESTRICT,
  CONSTRAINT fk_training_events_stage FOREIGN KEY (stage_id) REFERENCES training_stages (id) ON DELETE RESTRICT,
  CONSTRAINT fk_training_events_section FOREIGN KEY (section_id) REFERENCES scout_sections (id) ON DELETE RESTRICT,
  CONSTRAINT fk_training_events_status FOREIGN KEY (status_id) REFERENCES training_statuses (id) ON DELETE RESTRICT,
  CONSTRAINT fk_training_events_counsellor FOREIGN KEY (counsellor_id) REFERENCES counsellors (id) ON DELETE RESTRICT,
  CONSTRAINT fk_training_events_external_counsellor FOREIGN KEY (external_counsellor_id) REFERENCES external_counsellors (id) ON DELETE RESTRICT,
  CONSTRAINT fk_training_events_user FOREIGN KEY (recorded_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO scout_sections (name, code, sort_order)
SELECT 'Supipi', 'SU', 1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM scout_sections WHERE code = 'SU');
INSERT INTO scout_sections (name, code, sort_order)
SELECT 'Singithi', 'SI', 2 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM scout_sections WHERE code = 'SI');
INSERT INTO scout_sections (name, code, sort_order)
SELECT 'Cub', 'CU', 3 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM scout_sections WHERE code = 'CU');
INSERT INTO scout_sections (name, code, sort_order)
SELECT 'Scout', 'SC', 4 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM scout_sections WHERE code = 'SC');
INSERT INTO scout_sections (name, code, sort_order)
SELECT 'Rover', 'RO', 5 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM scout_sections WHERE code = 'RO');

INSERT INTO training_stages (name, code, sort_order, records_award)
SELECT 'Phase I', 'phase_i', 1, 0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM training_stages WHERE code = 'phase_i');
INSERT INTO training_stages (name, code, sort_order, records_award)
SELECT 'Phase II', 'phase_ii', 2, 0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM training_stages WHERE code = 'phase_ii');
INSERT INTO training_stages (name, code, sort_order, records_award)
SELECT 'Phase IV', 'phase_iv', 3, 0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM training_stages WHERE code = 'phase_iv');
INSERT INTO training_stages (name, code, sort_order, records_award)
SELECT 'Wood Badge', 'wood_badge', 4, 1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM training_stages WHERE code = 'wood_badge');

INSERT INTO training_statuses (name, code, sort_order)
SELECT 'Registered', 'registered', 1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM training_statuses WHERE code = 'registered');
INSERT INTO training_statuses (name, code, sort_order)
SELECT 'Seminar pending', 'seminar_pending', 2 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM training_statuses WHERE code = 'seminar_pending');
INSERT INTO training_statuses (name, code, sort_order)
SELECT 'In progress', 'in_progress', 3 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM training_statuses WHERE code = 'in_progress');
INSERT INTO training_statuses (name, code, sort_order)
SELECT 'Completed', 'completed', 4 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM training_statuses WHERE code = 'completed');

CREATE TABLE scout_courses (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  sort_order INT UNSIGNED NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_scout_courses_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leader_courses (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  leader_id INT UNSIGNED NOT NULL,
  course_id INT UNSIGNED NOT NULL,
  completed_on DATE NOT NULL,
  certificate_number VARCHAR(40) NULL,
  recorded_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_leader_courses_leader (leader_id),
  CONSTRAINT fk_leader_courses_leader FOREIGN KEY (leader_id) REFERENCES leaders (id) ON DELETE RESTRICT,
  CONSTRAINT fk_leader_courses_course FOREIGN KEY (course_id) REFERENCES scout_courses (id) ON DELETE RESTRICT,
  CONSTRAINT fk_leader_courses_user FOREIGN KEY (recorded_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE scout_awards (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  sort_order INT UNSIGNED NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_scout_awards_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leader_awards (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  leader_id INT UNSIGNED NOT NULL,
  award_id INT UNSIGNED NOT NULL,
  awarded_on DATE NOT NULL,
  recorded_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_leader_awards_leader (leader_id),
  CONSTRAINT fk_leader_awards_leader FOREIGN KEY (leader_id) REFERENCES leaders (id) ON DELETE RESTRICT,
  CONSTRAINT fk_leader_awards_award FOREIGN KEY (award_id) REFERENCES scout_awards (id) ON DELETE RESTRICT,
  CONSTRAINT fk_leader_awards_user FOREIGN KEY (recorded_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leader_event_involvements (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  leader_id INT UNSIGNED NOT NULL,
  event_name VARCHAR(200) NOT NULL,
  venue VARCHAR(200) NOT NULL,
  date_from DATE NOT NULL,
  date_to DATE NOT NULL,
  description VARCHAR(500) NULL,
  event_type ENUM('district', 'national', 'international') NOT NULL,
  recorded_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_leader_event_involvements_leader (leader_id, date_from),
  CONSTRAINT fk_leader_event_involvements_leader FOREIGN KEY (leader_id) REFERENCES leaders (id) ON DELETE RESTRICT,
  CONSTRAINT fk_leader_event_involvements_user FOREIGN KEY (recorded_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE warrant_applications (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  applicant_name VARCHAR(150) NOT NULL,
  nic VARCHAR(12) NOT NULL,
  appointment_post_id INT UNSIGNED NOT NULL,
  applied_on DATE NOT NULL,
  district_received_on DATE NULL,
  nhq_sent_on DATE NULL,
  warrant_received_on DATE NULL,
  status ENUM('received_district', 'sent_nhq', 'issued', 'rejected') NOT NULL DEFAULT 'received_district',
  phone VARCHAR(40) NULL,
  email VARCHAR(190) NULL,
  created_by INT UNSIGNED NOT NULL,
  updated_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_warrant_applications_nic (nic),
  KEY ix_warrant_applications_status (status),
  KEY ix_warrant_applications_applied (applied_on),
  CONSTRAINT fk_applications_post FOREIGN KEY (appointment_post_id) REFERENCES appointment_posts (id) ON DELETE RESTRICT,
  CONSTRAINT fk_applications_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT fk_applications_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE warrant_renewals (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  warrant_id INT UNSIGNED NOT NULL,
  renewed_on DATE NOT NULL,
  valid_until DATE NOT NULL,
  replaced_scan_name VARCHAR(80) NULL,
  renewed_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_renewals_warrant (warrant_id),
  KEY ix_renewals_renewed_on (renewed_on),
  CONSTRAINT fk_renewals_warrant FOREIGN KEY (warrant_id) REFERENCES warrants (id) ON DELETE RESTRICT,
  CONSTRAINT fk_renewals_user FOREIGN KEY (renewed_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE document_requests (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  warrant_id INT UNSIGNED NULL,
  warrant_number VARCHAR(40) NOT NULL,
  requester_name VARCHAR(150) NOT NULL,
  requester_email VARCHAR(190) NOT NULL,
  requester_identity VARCHAR(255) NOT NULL,
  requester_phone VARCHAR(40) NULL,
  organisation VARCHAR(200) NULL,
  purpose VARCHAR(1000) NOT NULL,
  status ENUM('pending', 'accepted', 'rejected') NOT NULL DEFAULT 'pending',
  decision_comment VARCHAR(1000) NULL,
  reviewed_by INT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  dispatch_status ENUM('not_sent', 'sent', 'failed') NOT NULL DEFAULT 'not_sent',
  dispatch_error VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_requests_status (status),
  KEY ix_requests_created (created_at),
  KEY ix_requests_warrant (warrant_id),
  CONSTRAINT fk_requests_warrant FOREIGN KEY (warrant_id) REFERENCES warrants (id) ON DELETE SET NULL,
  CONSTRAINT fk_requests_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE hq_dispatches (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sent_on DATE NOT NULL,
  reference VARCHAR(80) NULL,
  note VARCHAR(500) NULL,
  sent_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_hq_dispatches_sent_on (sent_on),
  CONSTRAINT fk_hq_dispatches_user FOREIGN KEY (sent_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE hq_dispatch_warrants (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  dispatch_id INT UNSIGNED NOT NULL,
  warrant_id INT UNSIGNED NOT NULL,
  received_on DATE NULL,
  received_by INT UNSIGNED NULL,
  receipt_note VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_hq_dispatch_warrant (dispatch_id, warrant_id),
  KEY ix_hq_items_warrant (warrant_id),
  KEY ix_hq_items_received (received_on),
  CONSTRAINT fk_hq_items_dispatch FOREIGN KEY (dispatch_id) REFERENCES hq_dispatches (id) ON DELETE RESTRICT,
  CONSTRAINT fk_hq_items_warrant FOREIGN KEY (warrant_id) REFERENCES warrants (id) ON DELETE RESTRICT,
  CONSTRAINT fk_hq_items_receiver FOREIGN KEY (received_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actor_user_id INT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  entity_type VARCHAR(40) NULL,
  entity_id INT UNSIGNED NULL,
  summary VARCHAR(500) NOT NULL,
  ip_address VARCHAR(45) NULL,
  PRIMARY KEY (id),
  KEY ix_activity_occurred (occurred_at),
  KEY ix_activity_action (action),
  CONSTRAINT fk_activity_actor FOREIGN KEY (actor_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE warrant_renewal_charges (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  amount DECIMAL(10,2) NOT NULL,
  effective_from DATE NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_renewal_charge_effective (effective_from),
  CONSTRAINT fk_renewal_charge_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE warrant_application_fees (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  amount DECIMAL(10,2) NOT NULL,
  effective_from DATE NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_application_fee_effective (effective_from),
  CONSTRAINT fk_application_fee_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE warrant_application_requests (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  language ENUM('en', 'si') NOT NULL,
  applicant_name VARCHAR(150) NOT NULL,
  school VARCHAR(200) NOT NULL,
  gender ENUM('M', 'F') NOT NULL,
  nic VARCHAR(12) NOT NULL,
  telephone VARCHAR(40) NOT NULL,
  scout_section VARCHAR(20) NOT NULL,
  email VARCHAR(190) NOT NULL,
  comment VARCHAR(1000) NULL,
  fee_amount DECIMAL(10,2) NOT NULL,
  ip_address VARCHAR(45) NULL,
  requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_application_request_email (email),
  KEY ix_application_request_nic (nic),
  KEY ix_application_request_at (requested_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE warrant_renewal_reminders (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  warrant_id INT UNSIGNED NOT NULL,
  valid_until DATE NOT NULL,
  kind VARCHAR(20) NOT NULL,
  sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_warrant_reminder (warrant_id, valid_until, kind),
  CONSTRAINT fk_warrant_reminder_warrant FOREIGN KEY (warrant_id) REFERENCES warrants (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE app_settings (
  setting_key VARCHAR(60) NOT NULL,
  setting_value VARCHAR(255) NOT NULL,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_key),
  CONSTRAINT fk_app_settings_user FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
