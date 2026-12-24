-- V2.234 Rekod HR staf (testing sahaja). Jalankan SELEPAS testing-staff-record.sql.
-- Medan peribadi tambahan + Pengalaman kerja, Kronologi, Disiplin. Jangan masukkan data pekerja sebenar.
ALTER TABLE `fixmobil_ai_test`.`fm_v2_staff_profiles`
  ADD COLUMN IF NOT EXISTS birth_place VARCHAR(60) NULL,
  ADD COLUMN IF NOT EXISTS religion VARCHAR(40) NULL,
  ADD COLUMN IF NOT EXISTS race VARCHAR(40) NULL,
  ADD COLUMN IF NOT EXISTS children TINYINT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS dependants TINYINT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS mail_address VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS emergency_relation VARCHAR(40) NULL,
  ADD COLUMN IF NOT EXISTS tax_no VARCHAR(20) NULL,
  ADD COLUMN IF NOT EXISTS eis_no VARCHAR(20) NULL;
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_staff_exp` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  company VARCHAR(120) NOT NULL,
  start_date DATE NULL,
  end_date DATE NULL,
  position VARCHAR(80) NULL,
  salary_sen INT UNSIGNED NULL,
  reason VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_exp_user (user_id),
  CONSTRAINT fk_fm_v2_exp_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_staff_timeline` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  event_date DATE NOT NULL,
  kind VARCHAR(30) NOT NULL,
  from_val VARCHAR(120) NULL,
  to_val VARCHAR(120) NULL,
  reason VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_tl_user (user_id, event_date),
  CONSTRAINT fk_fm_v2_tl_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_staff_cases` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  action VARCHAR(30) NOT NULL,
  due_date DATE NULL,
  detail VARCHAR(1000) NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_case_user (user_id, created_at),
  CONSTRAINT fk_fm_v2_case_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
