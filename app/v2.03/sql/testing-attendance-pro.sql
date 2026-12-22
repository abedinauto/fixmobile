-- V2.190 Kehadiran Pro (klon modul kehadiran Abe Din Auto): syif, jadual, cuti umum, lewat/OT, tuntutan punch,
-- jejak audit, KPI, tetapan gaji kehadiran dan jejak lokasi (testing sahaja).
-- Jalankan SELEPAS testing-attendance.sql dan testing-attendance-clock.sql. Selamat dijalankan semula.
ALTER TABLE `fixmobil_ai_test`.`fm_v2_attendance_events`
  ADD COLUMN IF NOT EXISTS manual TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS note VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS edited_by BIGINT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS edited_at DATETIME NULL;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_att_settings` (
  id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  work_start TIME NOT NULL DEFAULT '09:00:00',
  work_end TIME NOT NULL DEFAULT '18:00:00',
  work_days VARCHAR(20) NOT NULL DEFAULT '0,1,2,3,4,6',
  grace_min SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  ot_min_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  ot_offday_all TINYINT(1) NOT NULL DEFAULT 1,
  ot_restday_mult DECIMAL(4,2) NOT NULL DEFAULT 1.33,
  ot_ph_mult DECIMAL(4,2) NOT NULL DEFAULT 2.00,
  break_min SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ot_require_approval TINYINT(1) NOT NULL DEFAULT 0,
  kpi_attend_pct TINYINT UNSIGNED NOT NULL DEFAULT 95,
  kpi_ontime_pct TINYINT UNSIGNED NOT NULL DEFAULT 90,
  kpi_late_max SMALLINT UNSIGNED NOT NULL DEFAULT 2,
  kpi_absent_max DECIMAL(4,1) NOT NULL DEFAULT 0,
  track_enabled TINYINT(1) NOT NULL DEFAULT 1,
  track_interval_min SMALLINT UNSIGNED NOT NULL DEFAULT 5,
  track_stale_min SMALLINT UNSIGNED NOT NULL DEFAULT 15,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO `fixmobil_ai_test`.`fm_v2_att_settings` (id) VALUES (1);

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_att_shifts` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(60) NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  break_min SMALLINT UNSIGNED NOT NULL DEFAULT 60,
  color VARCHAR(7) NOT NULL DEFAULT '#e8b10b',
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_att_staff` (
  user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  shift_id BIGINT UNSIGNED NULL,
  work_days VARCHAR(20) NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_fm_v2_attst_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_att_roster` (
  user_id BIGINT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  shift_id BIGINT UNSIGNED NULL,
  note VARCHAR(120) NULL,
  PRIMARY KEY (user_id, day),
  KEY idx_fm_v2_attro_day (day),
  CONSTRAINT fk_fm_v2_attro_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_att_holidays` (
  day DATE NOT NULL PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  kind VARCHAR(10) NOT NULL DEFAULT 'umum'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_att_flags` (
  user_id BIGINT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  ot_status VARCHAR(10) NULL,
  ot_min SMALLINT UNSIGNED NULL,
  late_excused TINYINT(1) NOT NULL DEFAULT 0,
  note VARCHAR(255) NULL,
  decided_by BIGINT UNSIGNED NULL,
  decided_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, day),
  CONSTRAINT fk_fm_v2_attfl_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_att_requests` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  kind VARCHAR(10) NOT NULL,
  at_time DATETIME NOT NULL,
  reason VARCHAR(255) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'pending',
  review_note VARCHAR(255) NULL,
  reviewed_by BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  event_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_fm_v2_attrq_status (status, created_at),
  KEY idx_fm_v2_attrq_user (user_id, at_time),
  CONSTRAINT fk_fm_v2_attrq_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_att_audit` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  at_time DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actor BIGINT UNSIGNED NULL,
  tbl VARCHAR(30) NOT NULL,
  action VARCHAR(20) NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  day DATE NULL,
  old_row TEXT NULL,
  new_row TEXT NULL,
  KEY idx_fm_v2_attau_user (user_id, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_att_pay` (
  user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  pay_type VARCHAR(10) NOT NULL DEFAULT 'daily',
  rate_sen INT UNSIGNED NOT NULL DEFAULT 0,
  ot_rate_sen INT UNSIGNED NOT NULL DEFAULT 0,
  late_mode VARCHAR(12) NOT NULL DEFAULT 'none',
  late_rate_sen INT UNSIGNED NOT NULL DEFAULT 0,
  monthly_workdays TINYINT UNSIGNED NOT NULL DEFAULT 26,
  allowance_sen INT UNSIGNED NOT NULL DEFAULT 0,
  pay_day TINYINT UNSIGNED NOT NULL DEFAULT 4,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_fm_v2_attpay_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_att_pings` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  branch_id BIGINT UNSIGNED NULL,
  at_time DATETIME NOT NULL,
  lat DECIMAL(9,6) NOT NULL,
  lng DECIMAL(9,6) NOT NULL,
  accuracy_m SMALLINT UNSIGNED NULL,
  distance_m INT UNSIGNED NULL,
  inside TINYINT(1) NULL,
  KEY idx_fm_v2_attpg_user (user_id, at_time),
  KEY idx_fm_v2_attpg_time (at_time),
  CONSTRAINT fk_fm_v2_attpg_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
