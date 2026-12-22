-- V2.185 Check In / Check Out + Rest In / Rest Out dengan selfie dan GPS (testing sahaja).
-- Jalankan SELEPAS testing-attendance.sql. Lokasi cawangan disimpan dalam fm_v2_settings (geo:<id>), tiada ALTER.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_attendance_events` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  branch_id BIGINT UNSIGNED NULL,
  kind VARCHAR(10) NOT NULL,
  at_time DATETIME NOT NULL,
  lat DECIMAL(9,6) NULL,
  lng DECIMAL(9,6) NULL,
  accuracy_m SMALLINT UNSIGNED NULL,
  distance_m INT UNSIGNED NULL,
  photo VARCHAR(64) NULL,
  KEY idx_fm_v2_ae_user (user_id, at_time),
  KEY idx_fm_v2_ae_time (at_time),
  CONSTRAINT fk_fm_v2_ae_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
