-- V2.09 Kiraan stok (testing sahaja). Jalankan SELEPAS testing-inventory.sql dengan akaun pentadbir skema ujian.
-- Aliran: dibuka (open, staf kira tanpa nampak stok sistem) -> dihantar (submitted) -> diluluskan owner (approved,
-- beza dilaras sebagai pergerakan 'count' dalam fm_v2_part_movements) atau dibatalkan (cancelled).
-- Satu kiraan aktif (open/submitted) sahaja bagi setiap cawangan, disemak dalam aplikasi.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_stock_counts` (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  count_no VARCHAR(20) NULL UNIQUE,
  branch_id INT UNSIGNED NOT NULL,
  category VARCHAR(20) NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'open',
  note VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  submitted_by BIGINT UNSIGNED NULL,
  submitted_at DATETIME NULL,
  approved_by BIGINT UNSIGNED NULL,
  approved_at DATETIME NULL,
  closed_note VARCHAR(255) NULL,
  KEY idx_fm_v2_sc_branch (branch_id, status),
  CONSTRAINT fk_fm_v2_sc_branch FOREIGN KEY (branch_id) REFERENCES `fixmobil_ai_test`.`fm_v2_branches`(id),
  CONSTRAINT fk_fm_v2_sc_created FOREIGN KEY (created_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
  CONSTRAINT fk_fm_v2_sc_submitted FOREIGN KEY (submitted_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
  CONSTRAINT fk_fm_v2_sc_approved FOREIGN KEY (approved_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_stock_count_items` (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  count_id INT UNSIGNED NOT NULL,
  part_id INT UNSIGNED NOT NULL,
  system_qty INT NOT NULL,
  counted_qty INT UNSIGNED NULL,
  counted_by BIGINT UNSIGNED NULL,
  UNIQUE KEY uq_fm_v2_sci (count_id, part_id),
  CONSTRAINT fk_fm_v2_sci_count FOREIGN KEY (count_id) REFERENCES `fixmobil_ai_test`.`fm_v2_stock_counts`(id),
  CONSTRAINT fk_fm_v2_sci_part FOREIGN KEY (part_id) REFERENCES `fixmobil_ai_test`.`fm_v2_parts`(id),
  CONSTRAINT fk_fm_v2_sci_user FOREIGN KEY (counted_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
