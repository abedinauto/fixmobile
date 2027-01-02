-- V2.344 Sebut harga pelanggan (testing sahaja). Jalankan SELEPAS testing-repair.sql (cawangan) dan testing-auth.sql (pengguna).
-- Staf cawangan hantar permintaan; owner/Management siapkan sebut harga (item, jumlah, tempoh sah). Amaun dalam sen.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_quotations` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  branch_id INT UNSIGNED NOT NULL,
  customer_name VARCHAR(80) NOT NULL,
  customer_phone VARCHAR(20) NOT NULL DEFAULT '',
  device VARCHAR(120) NOT NULL DEFAULT '',
  need VARCHAR(1000) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'request',
  requested_by BIGINT UNSIGNED NOT NULL,
  issued_by BIGINT UNSIGNED NULL,
  issued_at DATETIME NULL,
  valid_until DATE NULL,
  discount_sen INT UNSIGNED NOT NULL DEFAULT 0,
  total_sen INT UNSIGNED NOT NULL DEFAULT 0,
  note VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_fm_v2_qt_branch (branch_id, status, created_at),
  KEY idx_fm_v2_qt_status (status, created_at),
  CONSTRAINT fk_fm_v2_qt_branch FOREIGN KEY (branch_id) REFERENCES `fixmobil_ai_test`.`fm_v2_branches`(id),
  CONSTRAINT fk_fm_v2_qt_req FOREIGN KEY (requested_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
  CONSTRAINT fk_fm_v2_qt_by FOREIGN KEY (issued_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_quotation_items` (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  quotation_id BIGINT UNSIGNED NOT NULL,
  description VARCHAR(160) NOT NULL,
  qty INT UNSIGNED NOT NULL DEFAULT 1,
  unit_price_sen INT UNSIGNED NOT NULL DEFAULT 0,
  KEY idx_fm_v2_qti_q (quotation_id),
  CONSTRAINT fk_fm_v2_qti_q FOREIGN KEY (quotation_id) REFERENCES `fixmobil_ai_test`.`fm_v2_quotations`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
