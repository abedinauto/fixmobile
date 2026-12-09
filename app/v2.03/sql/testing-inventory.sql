-- V2.08 Inventori (testing sahaja). Jalankan SELEPAS testing-repair-flow.sql dengan akaun pentadbir skema ujian.
-- Item stok kini ada kategori, barcode dan stok minimum (amaran stok rendah). Pindah stok direkod sebagai
-- pergerakan transfer_out / transfer_in dalam fm_v2_part_movements (tiada jadual baru).
ALTER TABLE `fixmobil_ai_test`.`fm_v2_parts`
  ADD COLUMN IF NOT EXISTS category VARCHAR(20) NOT NULL DEFAULT 'part',
  ADD COLUMN IF NOT EXISTS barcode VARCHAR(40) NULL,
  ADD COLUMN IF NOT EXISTS min_qty INT UNSIGNED NOT NULL DEFAULT 2,
  ADD KEY IF NOT EXISTS idx_fm_v2_parts_barcode (branch_id, barcode),
  ADD KEY IF NOT EXISTS idx_fm_v2_parts_category (branch_id, category);

-- Pindah stok antara cawangan: minta (requested) -> hantar (shipped, stok keluar) -> terima (received, stok masuk).
-- Juga rejected (ditolak pengirim) dan cancelled (dibatal peminta sebelum dihantar).
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_transfers` (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  transfer_no VARCHAR(20) NULL UNIQUE,
  from_branch INT UNSIGNED NOT NULL,
  to_branch INT UNSIGNED NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'requested',
  note VARCHAR(255) NULL,
  requested_by BIGINT UNSIGNED NOT NULL,
  requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  shipped_by BIGINT UNSIGNED NULL,
  shipped_at DATETIME NULL,
  received_by BIGINT UNSIGNED NULL,
  received_at DATETIME NULL,
  closed_note VARCHAR(255) NULL,
  KEY idx_fm_v2_tr_from (from_branch, status),
  KEY idx_fm_v2_tr_to (to_branch, status),
  CONSTRAINT chk_fm_v2_tr_branches CHECK (from_branch <> to_branch),
  CONSTRAINT fk_fm_v2_tr_from FOREIGN KEY (from_branch) REFERENCES `fixmobil_ai_test`.`fm_v2_branches`(id),
  CONSTRAINT fk_fm_v2_tr_to FOREIGN KEY (to_branch) REFERENCES `fixmobil_ai_test`.`fm_v2_branches`(id),
  CONSTRAINT fk_fm_v2_tr_req FOREIGN KEY (requested_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
  CONSTRAINT fk_fm_v2_tr_ship FOREIGN KEY (shipped_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
  CONSTRAINT fk_fm_v2_tr_recv FOREIGN KEY (received_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_transfer_items` (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  transfer_id INT UNSIGNED NOT NULL,
  part_id INT UNSIGNED NOT NULL,
  dest_part_id INT UNSIGNED NULL,
  qty_requested INT UNSIGNED NOT NULL,
  qty_shipped INT UNSIGNED NULL,
  qty_received INT UNSIGNED NULL,
  KEY (transfer_id),
  CONSTRAINT fk_fm_v2_tri_tr FOREIGN KEY (transfer_id) REFERENCES `fixmobil_ai_test`.`fm_v2_transfers`(id),
  CONSTRAINT fk_fm_v2_tri_part FOREIGN KEY (part_id) REFERENCES `fixmobil_ai_test`.`fm_v2_parts`(id),
  CONSTRAINT fk_fm_v2_tri_dest FOREIGN KEY (dest_part_id) REFERENCES `fixmobil_ai_test`.`fm_v2_parts`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
