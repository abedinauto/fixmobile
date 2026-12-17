-- V2.70 Aduan staf (testing sahaja). Jalankan SELEPAS testing-staff-profiles.sql.
-- Staf/admin hantar aduan untuk diri sendiri; HANYA owner nampak semua aduan dan nama pengadu.
-- Tiada data pekerja sebenar. Lampiran disimpan di luar public (runtime uploads/complaints).
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_complaints` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  subject VARCHAR(120) NOT NULL,
  message VARCHAR(3000) NOT NULL,
  attachment VARCHAR(44) NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'new',
  owner_note VARCHAR(500) NULL,
  handled_by BIGINT UNSIGNED NULL,
  handled_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_fm_v2_cp_user (user_id, created_at),
  KEY idx_fm_v2_cp_status (status, created_at),
  CONSTRAINT fk_fm_v2_cp_user FOREIGN KEY (user_id) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
  CONSTRAINT fk_fm_v2_cp_by FOREIGN KEY (handled_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
