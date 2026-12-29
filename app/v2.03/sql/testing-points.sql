-- V2.320 Point pelanggan, tebus hadiah, invois pelanggan dan pengaktifan waranti setahun.
-- Import sekali ke database TESTING sahaja (selepas semua testing-*.sql lain). Selamat diulang. Tiada data sedia ada diubah.
-- Kadar/peraturan point disimpan dalam fm_v2_settings (nama 'point_rules'), tiada jadual tambahan.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_customers` (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  phone VARCHAR(15) NOT NULL,
  name VARCHAR(100) NULL,
  password_hash VARCHAR(255) NULL,
  active TINYINT UNSIGNED NOT NULL DEFAULT 1,
  legacy_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at DATETIME NULL,
  UNIQUE KEY uq_fm_customers_phone (phone),
  KEY idx_fm_customers_legacy (legacy_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_point_ledger` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NOT NULL,
  kind VARCHAR(10) NOT NULL,
  points INT NOT NULL,
  source_type VARCHAR(10) NULL,
  source_id INT UNSIGNED NULL,
  branch_id INT UNSIGNED NULL,
  note VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_fm_ledger_customer (customer_id, created_at),
  KEY idx_fm_ledger_source (source_type, source_id),
  KEY idx_fm_ledger_branch (branch_id, created_at),
  CONSTRAINT chk_fm_ledger_kind CHECK (kind IN ('earn', 'redeem', 'expire', 'adjust', 'legacy')),
  CONSTRAINT fk_fm_ledger_customer FOREIGN KEY (customer_id) REFERENCES `fixmobil_ai_test`.`fm_v2_customers`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_point_redemptions` (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL,
  item_id INT UNSIGNED NOT NULL,
  points INT UNSIGNED NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'pending',
  reason VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  decided_by BIGINT UNSIGNED NULL,
  decided_at DATETIME NULL,
  KEY idx_fm_redeem_branch (branch_id, status),
  KEY idx_fm_redeem_customer (customer_id, status),
  CONSTRAINT chk_fm_redeem_status CHECK (status IN ('pending', 'done', 'rejected', 'cancelled', 'expired')),
  CONSTRAINT fk_fm_redeem_customer FOREIGN KEY (customer_id) REFERENCES `fixmobil_ai_test`.`fm_v2_customers`(id),
  CONSTRAINT fk_fm_redeem_branch FOREIGN KEY (branch_id) REFERENCES `fixmobil_ai_test`.`fm_v2_branches`(id),
  CONSTRAINT fk_fm_redeem_item FOREIGN KEY (item_id) REFERENCES `fixmobil_ai_test`.`fm_v2_items`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_warranty_acts` (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NOT NULL,
  kind VARCHAR(10) NOT NULL,
  line_id INT UNSIGNED NOT NULL,
  invoice_id INT UNSIGNED NOT NULL,
  starts_on DATE NOT NULL,
  ends_on DATE NOT NULL,
  activated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_fm_wact_line (kind, line_id),
  KEY idx_fm_wact_customer (customer_id),
  CONSTRAINT chk_fm_wact_kind CHECK (kind IN ('repair', 'sale')),
  CONSTRAINT fk_fm_wact_customer FOREIGN KEY (customer_id) REFERENCES `fixmobil_ai_test`.`fm_v2_customers`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tarikh mula waranti setahun perlu diaktifkan pelanggan: hari SQL ini diimport. Invois dibayar sebelum tarikh ini kekal dengan waranti asal.
INSERT IGNORE INTO `fixmobil_ai_test`.`fm_v2_settings` (name, value) VALUES ('warranty_act_from', DATE_FORMAT(NOW(), '%Y-%m-%d'));
