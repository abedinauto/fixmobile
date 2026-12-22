-- V2.193 Komisen staf dan gaji mingguan manual (klon V205/V206 Abe Din Auto, testing sahaja).
-- Jalankan SELEPAS testing-attendance-pro.sql. Selamat dijalankan semula.
ALTER TABLE `fixmobil_ai_test`.`fm_v2_att_pay`
  ADD COLUMN IF NOT EXISTS commission_type VARCHAR(10) NOT NULL DEFAULT 'none',
  ADD COLUMN IF NOT EXISTS commission_rate_sen INT UNSIGNED NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_att_comm` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  pay_date DATE NOT NULL,
  kind VARCHAR(8) NOT NULL DEFAULT 'comm',
  amount_sen INT UNSIGNED NOT NULL,
  basis DECIMAL(12,2) NULL,
  note VARCHAR(120) NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_fm_v2_attcm_user (user_id, pay_date),
  CONSTRAINT fk_fm_v2_attcm_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
