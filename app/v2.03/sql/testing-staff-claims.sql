-- V2.60 Overtime & claim staf (testing sahaja). Jalankan SELEPAS testing-staff-profiles.sql.
-- Staf/admin hantar OT atau claim untuk diri sendiri; owner lulus/tolak dan tanda dibayar.
-- Tiada data pekerja sebenar. Muat naik resit belum ada (ditangguh).
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_claims` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  category VARCHAR(10) NOT NULL,
  claim_date DATE NOT NULL,
  start_time TIME NULL,
  end_time TIME NULL,
  minutes SMALLINT UNSIGNED NULL,
  amount_sen INT UNSIGNED NULL,
  reason VARCHAR(255) NOT NULL,
  location VARCHAR(80) NULL,
  pay_method VARCHAR(10) NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'pending',
  decided_by BIGINT UNSIGNED NULL,
  decided_at DATETIME NULL,
  decision_note VARCHAR(255) NULL,
  paid_by BIGINT UNSIGNED NULL,
  paid_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_fm_v2_cl_user (user_id, created_at),
  KEY idx_fm_v2_cl_status (status, created_at),
  CONSTRAINT fk_fm_v2_cl_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
  CONSTRAINT fk_fm_v2_cl_dec FOREIGN KEY (decided_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
  CONSTRAINT fk_fm_v2_cl_paid FOREIGN KEY (paid_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
