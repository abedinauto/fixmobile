-- V2.235 Surat HR digital (testing sahaja). Jalankan SELEPAS testing-staff-hr.sql.
-- Draf dan surat diterbitkan bagi setiap staf. Jangan masukkan data pekerja sebenar.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_staff_letters` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  kind VARCHAR(30) NOT NULL,
  subject VARCHAR(160) NOT NULL,
  body TEXT NOT NULL,
  effective_date DATE NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'draft',
  created_by BIGINT UNSIGNED NULL,
  published_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY k_let_user (user_id, created_at),
  CONSTRAINT fk_fm_v2_let_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
