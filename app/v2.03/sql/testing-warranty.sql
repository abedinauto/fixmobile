-- V2.16 Repair: waranti, tuntutan waranti, Tak dapat dibaiki, log tukar juruteknik.
-- Import sekali ke database TESTING sahaja (selepas testing-repair*.sql).
ALTER TABLE `fixmobil_ai_test`.`fm_v2_repairs`
  ADD COLUMN IF NOT EXISTS kind VARCHAR(10) NOT NULL DEFAULT 'normal',
  ADD COLUMN IF NOT EXISTS parent_id INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS warranty_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS warranty_extra_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS warranty_extra_sen INT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS collected_at DATETIME NULL,
  ADD KEY IF NOT EXISTS idx_fm_v2_repairs_parent (parent_id),
  ADD KEY IF NOT EXISTS idx_fm_v2_repairs_collected (collected_at),
  ADD CONSTRAINT fk_fm_v2_repairs_parent FOREIGN KEY IF NOT EXISTS (parent_id) REFERENCES `fixmobil_ai_test`.`fm_v2_repairs`(id);

-- Tiket lama yang sudah diambil: anggar tarikh ambil dari sejarah status.
UPDATE `fixmobil_ai_test`.`fm_v2_repairs` r
  SET r.collected_at = (SELECT MAX(h.changed_at) FROM `fixmobil_ai_test`.`fm_v2_repair_history` h WHERE h.repair_id = r.id AND h.to_status = 'collected')
  WHERE r.status = 'collected' AND r.collected_at IS NULL;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_repair_assignments` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  repair_id INT UNSIGNED NOT NULL,
  from_user BIGINT UNSIGNED NULL,
  to_user BIGINT UNSIGNED NULL,
  reason VARCHAR(255) NULL,
  changed_by BIGINT UNSIGNED NOT NULL,
  changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (repair_id),
  KEY (changed_at),
  CONSTRAINT fk_fm_v2_asg_repair FOREIGN KEY (repair_id) REFERENCES `fixmobil_ai_test`.`fm_v2_repairs`(id),
  CONSTRAINT fk_fm_v2_asg_from FOREIGN KEY (from_user) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
  CONSTRAINT fk_fm_v2_asg_to FOREIGN KEY (to_user) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
  CONSTRAINT fk_fm_v2_asg_by FOREIGN KEY (changed_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
