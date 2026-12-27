-- V2.261 Syif bergilir ikut minggu (testing sahaja). Jalankan SELEPAS testing-attendance-loc.sql. Selamat dijalankan semula.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_att_cycle` (
  pos TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  shift_id BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `fixmobil_ai_test`.`fm_v2_att_staff`
  ADD COLUMN IF NOT EXISTS rot_start TINYINT UNSIGNED NULL;
