-- V2.205 Lokasi punch berbilang + lokasi individu staf (klon Abe Din Auto, testing sahaja).
-- Jalankan SELEPAS testing-attendance-pro.sql. Selamat dijalankan semula.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_att_locs` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(60) NOT NULL,
  lat DECIMAL(9,6) NOT NULL,
  lng DECIMAL(9,6) NOT NULL,
  radius_m SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  branch_id BIGINT UNSIGNED NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_fm_v2_attloc_branch (branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `fixmobil_ai_test`.`fm_v2_att_staff`
  ADD COLUMN IF NOT EXISTS loc_mode VARCHAR(10) NOT NULL DEFAULT 'default',
  ADD COLUMN IF NOT EXISTS loc_ids VARCHAR(255) NULL;
