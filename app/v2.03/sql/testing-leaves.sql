-- V2.151 Cuti staf (testing sahaja). Jalankan SELEPAS testing-staff-profiles.sql.
-- Staf/admin mohon cuti untuk diri sendiri; owner lulus/tolak. Tiada data pekerja sebenar.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_leaves` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  category VARCHAR(10) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  days SMALLINT UNSIGNED NOT NULL,
  reason VARCHAR(255) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'pending',
  decided_by BIGINT UNSIGNED NULL,
  decided_at DATETIME NULL,
  decision_note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_fm_v2_lv_user (user_id, start_date),
  KEY idx_fm_v2_lv_status (status, created_at),
  CONSTRAINT fk_fm_v2_lv_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
  CONSTRAINT fk_fm_v2_lv_dec FOREIGN KEY (decided_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Kelayakan cuti setiap staf setiap tahun (owner tetapkan). category: sakit, tahunan, lain, khas, ganti, warded, bersalin.
-- Baki = kelayakan - cuti diluluskan. Tahun baru: owner tetapkan jumlah baru (tiada bawa ke depan).
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_leave_quota` (
  user_id BIGINT UNSIGNED NOT NULL,
  year SMALLINT UNSIGNED NOT NULL,
  category VARCHAR(10) NOT NULL,
  days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  updated_by BIGINT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, year, category),
  CONSTRAINT fk_fm_v2_lq_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
  CONSTRAINT fk_fm_v2_lq_by FOREIGN KEY (updated_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
