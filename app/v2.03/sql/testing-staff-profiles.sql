-- V2.10 Profil staf (testing sahaja). Jalankan dengan akaun pentadbir skema ujian.
-- Satu baris profil bagi setiap akaun staf/admin. No. IC dan no. akaun bank disimpan encrypted
-- (sodium, kunci passcode_key dalam config.local.json); *_last4 untuk paparan ringkas sahaja.
-- Jangan masukkan data pekerja sebenar dalam sistem testing.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_staff_profiles` (
  user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  full_name VARCHAR(120) NOT NULL,
  ic_enc VARBINARY(255) NULL,
  ic_last4 CHAR(4) NULL,
  dob DATE NULL,
  gender VARCHAR(1) NULL,
  marital VARCHAR(12) NULL,
  nationality VARCHAR(40) NULL,
  position VARCHAR(30) NULL,
  employment_type VARCHAR(12) NULL,
  start_date DATE NULL,
  phone VARCHAR(20) NULL,
  email VARCHAR(120) NULL,
  address VARCHAR(255) NULL,
  emergency_name VARCHAR(120) NULL,
  emergency_phone VARCHAR(20) NULL,
  bank_name VARCHAR(40) NULL,
  bank_acc_enc VARBINARY(255) NULL,
  bank_acc_last4 CHAR(4) NULL,
  salary_sen INT UNSIGNED NULL,
  commission_bp INT UNSIGNED NULL,
  epf_no VARCHAR(20) NULL,
  socso_no VARCHAR(20) NULL,
  edu_level VARCHAR(20) NULL,
  edu_institution VARCHAR(120) NULL,
  edu_field VARCHAR(120) NULL,
  edu_year SMALLINT UNSIGNED NULL,
  updated_by BIGINT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_fm_v2_sp_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
  CONSTRAINT fk_fm_v2_sp_upd FOREIGN KEY (updated_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
