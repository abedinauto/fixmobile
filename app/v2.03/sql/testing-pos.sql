-- V2.17 POS jualan kaunter (aksesori, telefon, alat ganti). Import sekali ke database TESTING sahaja.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_sales` (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  sale_no VARCHAR(20) NULL UNIQUE,
  branch_id INT UNSIGNED NOT NULL,
  customer_name VARCHAR(100) NULL,
  customer_phone VARCHAR(20) NULL,
  subtotal_sen INT UNSIGNED NOT NULL DEFAULT 0,
  discount_sen INT UNSIGNED NOT NULL DEFAULT 0,
  total_sen INT UNSIGNED NOT NULL DEFAULT 0,
  status VARCHAR(10) NOT NULL DEFAULT 'paid',
  note VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  refunded_by BIGINT UNSIGNED NULL,
  refunded_at DATETIME NULL,
  refund_reason VARCHAR(255) NULL,
  KEY idx_fm_v2_sales_branch_date (branch_id, created_at),
  KEY idx_fm_v2_sales_phone (customer_phone),
  CONSTRAINT chk_fm_v2_sales_status CHECK (status IN ('paid', 'refunded')),
  CONSTRAINT fk_fm_v2_sales_branch FOREIGN KEY (branch_id) REFERENCES `fixmobil_ai_test`.`fm_v2_branches`(id),
  CONSTRAINT fk_fm_v2_sales_user FOREIGN KEY (created_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
  CONSTRAINT fk_fm_v2_sales_refund_user FOREIGN KEY (refunded_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_sale_items` (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  sale_id INT UNSIGNED NOT NULL,
  part_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  qty INT UNSIGNED NOT NULL,
  unit_price_sen INT UNSIGNED NOT NULL,
  unit_cost_sen INT UNSIGNED NOT NULL DEFAULT 0,
  imei VARCHAR(40) NULL,
  warranty_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  warranty_extra_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  warranty_extra_sen INT UNSIGNED NOT NULL DEFAULT 0,
  KEY (sale_id),
  KEY (imei),
  CONSTRAINT chk_fm_v2_si_qty CHECK (qty > 0),
  CONSTRAINT fk_fm_v2_si_sale FOREIGN KEY (sale_id) REFERENCES `fixmobil_ai_test`.`fm_v2_sales`(id),
  CONSTRAINT fk_fm_v2_si_part FOREIGN KEY (part_id) REFERENCES `fixmobil_ai_test`.`fm_v2_parts`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_sale_payments` (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  sale_id INT UNSIGNED NOT NULL,
  type VARCHAR(10) NOT NULL,
  method VARCHAR(10) NOT NULL,
  amount_sen INT UNSIGNED NOT NULL,
  tendered_sen INT UNSIGNED NULL,
  reference VARCHAR(60) NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (sale_id),
  KEY (created_at),
  CONSTRAINT chk_fm_v2_spay_amount CHECK (amount_sen > 0),
  CONSTRAINT chk_fm_v2_spay_type CHECK (type IN ('payment', 'refund')),
  CONSTRAINT fk_fm_v2_spay_sale FOREIGN KEY (sale_id) REFERENCES `fixmobil_ai_test`.`fm_v2_sales`(id),
  CONSTRAINT fk_fm_v2_spay_user FOREIGN KEY (created_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
