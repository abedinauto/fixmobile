-- V2.05 Repair, stok alat ganti dan bayaran. Testing sahaja; tiada jadual production dirujuk.
-- Jalankan SELEPAS testing-auth.sql menggunakan akaun pentadbir skema ujian (bukan akaun runtime).
-- Amaun dalam sen (INT), masa DATETIME, InnoDB dengan foreign key.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_branches` (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  active TINYINT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Cawangan untuk admin/staff. Owner tidak perlu cawangan (nampak semua).
ALTER TABLE `fixmobil_ai_test`.`fm_v2_users`
  ADD COLUMN IF NOT EXISTS branch_id INT UNSIGNED NULL,
  ADD CONSTRAINT fk_fm_v2_users_branch FOREIGN KEY IF NOT EXISTS (branch_id) REFERENCES `fixmobil_ai_test`.`fm_v2_branches`(id);

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_repairs` (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ticket_no VARCHAR(20) NULL UNIQUE,
  branch_id INT UNSIGNED NOT NULL,
  customer_name VARCHAR(100) NOT NULL,
  customer_phone VARCHAR(20) NOT NULL,
  device_brand VARCHAR(50) NOT NULL,
  device_model VARCHAR(80) NOT NULL,
  serial_imei VARCHAR(40) NULL,
  issue TEXT NOT NULL,
  estimate_sen INT UNSIGNED NOT NULL DEFAULT 0,
  labour_sen INT UNSIGNED NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'received',
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_fm_v2_repairs_branch_status (branch_id, status),
  CONSTRAINT fk_fm_v2_repairs_branch FOREIGN KEY (branch_id) REFERENCES `fixmobil_ai_test`.`fm_v2_branches`(id),
  CONSTRAINT fk_fm_v2_repairs_user FOREIGN KEY (created_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_repair_history` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  repair_id INT UNSIGNED NOT NULL,
  from_status VARCHAR(20) NULL,
  to_status VARCHAR(20) NOT NULL,
  note VARCHAR(500) NULL,
  changed_by BIGINT UNSIGNED NOT NULL,
  changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (repair_id),
  CONSTRAINT fk_fm_v2_history_repair FOREIGN KEY (repair_id) REFERENCES `fixmobil_ai_test`.`fm_v2_repairs`(id),
  CONSTRAINT fk_fm_v2_history_user FOREIGN KEY (changed_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_parts` (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  branch_id INT UNSIGNED NOT NULL,
  sku VARCHAR(40) NOT NULL,
  name VARCHAR(120) NOT NULL,
  cost_sen INT UNSIGNED NOT NULL DEFAULT 0,
  price_sen INT UNSIGNED NOT NULL DEFAULT 0,
  qty INT NOT NULL DEFAULT 0,
  active TINYINT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_fm_v2_parts_branch_sku (branch_id, sku),
  CONSTRAINT chk_fm_v2_parts_qty CHECK (qty >= 0),
  CONSTRAINT fk_fm_v2_parts_branch FOREIGN KEY (branch_id) REFERENCES `fixmobil_ai_test`.`fm_v2_branches`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_part_movements` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  part_id INT UNSIGNED NOT NULL,
  qty_change INT NOT NULL,
  reason VARCHAR(20) NOT NULL,
  repair_id INT UNSIGNED NULL,
  note VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (part_id),
  CONSTRAINT fk_fm_v2_mov_part FOREIGN KEY (part_id) REFERENCES `fixmobil_ai_test`.`fm_v2_parts`(id),
  CONSTRAINT fk_fm_v2_mov_repair FOREIGN KEY (repair_id) REFERENCES `fixmobil_ai_test`.`fm_v2_repairs`(id),
  CONSTRAINT fk_fm_v2_mov_user FOREIGN KEY (created_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_repair_parts` (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  repair_id INT UNSIGNED NOT NULL,
  part_id INT UNSIGNED NOT NULL,
  qty INT UNSIGNED NOT NULL,
  unit_price_sen INT UNSIGNED NOT NULL,
  added_by BIGINT UNSIGNED NOT NULL,
  added_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (repair_id),
  CONSTRAINT fk_fm_v2_rp_repair FOREIGN KEY (repair_id) REFERENCES `fixmobil_ai_test`.`fm_v2_repairs`(id),
  CONSTRAINT fk_fm_v2_rp_part FOREIGN KEY (part_id) REFERENCES `fixmobil_ai_test`.`fm_v2_parts`(id),
  CONSTRAINT fk_fm_v2_rp_user FOREIGN KEY (added_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Bayaran tidak dipadam atau diubah; pembetulan melalui refund.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_repair_payments` (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  repair_id INT UNSIGNED NOT NULL,
  type VARCHAR(10) NOT NULL,
  method VARCHAR(10) NOT NULL,
  amount_sen INT UNSIGNED NOT NULL,
  reference VARCHAR(60) NULL,
  note VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (repair_id),
  CONSTRAINT chk_fm_v2_pay_amount CHECK (amount_sen > 0),
  CONSTRAINT fk_fm_v2_pay_repair FOREIGN KEY (repair_id) REFERENCES `fixmobil_ai_test`.`fm_v2_repairs`(id),
  CONSTRAINT fk_fm_v2_pay_user FOREIGN KEY (created_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
