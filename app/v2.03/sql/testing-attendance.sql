-- V2.184 Kedatangan staf (testing sahaja). Jalankan SELEPAS testing-staff-profiles.sql.
-- Owner tanda hadir / tidak hadir setiap staf mengikut tarikh (macam sistem lama). Tiada data pekerja sebenar.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_attendance` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  work_date DATE NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(8) NOT NULL,
  reason VARCHAR(255) NULL,
  recorded_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_fm_v2_att_day (work_date, user_id),
  KEY idx_fm_v2_att_user (user_id, work_date),
  CONSTRAINT fk_fm_v2_att_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
  CONSTRAINT fk_fm_v2_att_by FOREIGN KEY (recorded_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
