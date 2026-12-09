-- V2.07 Repair aliran baru (testing sahaja). Jalankan SELEPAS testing-repair.sql dengan akaun pentadbir skema ujian.
-- Tambah: pakej servis (biasa / Special Case), juruteknik, masa siap, catatan, password telefon berenkripsi,
-- log siapa lihat password, dan stok ditolak semasa tiket Siap (bukan semasa ditambah).
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_service_packages` (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(10) NOT NULL DEFAULT 'normal',
  name VARCHAR(80) NOT NULL,
  price_sen INT UNSIGNED NOT NULL DEFAULT 0,
  est_minutes INT UNSIGNED NOT NULL DEFAULT 1440,
  active TINYINT UNSIGNED NOT NULL DEFAULT 1,
  UNIQUE KEY uq_fm_v2_pkg_name (name),
  CONSTRAINT chk_fm_v2_pkg_kind CHECK (kind IN ('normal', 'special'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `fixmobil_ai_test`.`fm_v2_repairs`
  ADD COLUMN IF NOT EXISTS package_id INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS assigned_to BIGINT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS due_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS customer_note VARCHAR(500) NULL,
  ADD COLUMN IF NOT EXISTS tech_notes TEXT NULL,
  ADD COLUMN IF NOT EXISTS passcode_type VARCHAR(10) NOT NULL DEFAULT 'none',
  ADD COLUMN IF NOT EXISTS passcode_enc VARBINARY(255) NULL,
  ADD KEY IF NOT EXISTS idx_fm_v2_repairs_assigned (assigned_to, status),
  ADD CONSTRAINT fk_fm_v2_repairs_pkg FOREIGN KEY IF NOT EXISTS (package_id) REFERENCES `fixmobil_ai_test`.`fm_v2_service_packages`(id),
  ADD CONSTRAINT fk_fm_v2_repairs_tech FOREIGN KEY IF NOT EXISTS (assigned_to) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id);

-- 0 = ditempah untuk tiket (stok belum ditolak); 1 = stok sudah ditolak (semasa Siap).
ALTER TABLE `fixmobil_ai_test`.`fm_v2_repair_parts`
  ADD COLUMN IF NOT EXISTS deducted TINYINT UNSIGNED NOT NULL DEFAULT 1;
ALTER TABLE `fixmobil_ai_test`.`fm_v2_repair_parts`
  ALTER COLUMN deducted SET DEFAULT 0;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_passcode_views` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  repair_id INT UNSIGNED NOT NULL,
  viewed_by BIGINT UNSIGNED NOT NULL,
  viewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (repair_id),
  CONSTRAINT fk_fm_v2_pcv_repair FOREIGN KEY (repair_id) REFERENCES `fixmobil_ai_test`.`fm_v2_repairs`(id),
  CONSTRAINT fk_fm_v2_pcv_user FOREIGN KEY (viewed_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Senarai awal. Harga 0 = belum ditetapkan; owner/admin kemas kini di skrin Pakej servis.
INSERT IGNORE INTO `fixmobil_ai_test`.`fm_v2_service_packages` (kind, name, est_minutes) VALUES
  ('normal', 'Tukar skrin', 180), ('normal', 'Tukar bateri', 60), ('normal', 'Port cas', 120),
  ('normal', 'Kamera', 180), ('normal', 'Speaker / mic', 120), ('normal', 'Butang', 120),
  ('normal', 'Software / flash', 180),
  ('special', 'Apple Part Genuine', 4320), ('special', 'Back Glass', 1440), ('special', 'Battery Health', 1440),
  ('special', 'Change Glass', 1440), ('special', 'Change body Iphone', 1440),
  ('special', 'Format dan Forget Passcode/Gmail', 1440), ('special', 'Integrated Circuit', 4320),
  ('special', 'Ipad', 4320), ('special', 'Lift Upper Glass', 1440), ('special', 'Reset Password', 1440),
  ('special', 'Small Shorting', 1440), ('special', 'Sub IC', 4320), ('special', 'Sub Glass', 1440),
  ('special', 'Upah Pasang', 60), ('special', 'Water Damage', 4320);
