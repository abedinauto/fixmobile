-- V2.14 Advance & pinjaman staf (testing sahaja). Jalankan SELEPAS testing-staff-profiles.sql.
-- Staf/admin mohon untuk diri sendiri; owner lulus/tolak dan tanda dibayar.
-- No. akaun bank disimpan encrypted (sodium, passcode_key). Jangan masukkan data pekerja sebenar.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_staff_requests` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  kind VARCHAR(8) NOT NULL,
  amount_sen INT UNSIGNED NOT NULL,
  months TINYINT UNSIGNED NULL,
  monthly_sen INT UNSIGNED NULL,
  reason VARCHAR(12) NULL,
  reason_note VARCHAR(120) NULL,
  note VARCHAR(255) NULL,
  pay_method VARCHAR(10) NULL,
  bank_name VARCHAR(40) NULL,
  bank_acc_enc VARBINARY(255) NULL,
  bank_acc_last4 CHAR(4) NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'pending',
  decided_by BIGINT UNSIGNED NULL,
  decided_at DATETIME NULL,
  decision_note VARCHAR(255) NULL,
  paid_by BIGINT UNSIGNED NULL,
  paid_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_fm_v2_sr_user (user_id, created_at),
  KEY idx_fm_v2_sr_status (status, created_at),
  CONSTRAINT fk_fm_v2_sr_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
  CONSTRAINT fk_fm_v2_sr_dec FOREIGN KEY (decided_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
  CONSTRAINT fk_fm_v2_sr_paid FOREIGN KEY (paid_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
