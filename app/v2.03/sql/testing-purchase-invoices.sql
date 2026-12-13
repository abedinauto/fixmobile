-- TESTING ONLY. Additive migration; do not run on live DB.
-- One invoice per supplier + number (across branches); cancelled drafts may be replaced.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_purchase_invoices` (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 branch_id INT UNSIGNED NOT NULL,
 supplier VARCHAR(80) NOT NULL,
 invoice_no VARCHAR(40) NOT NULL,
 invoice_date DATE NOT NULL,
 dedupe_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 status ENUM('draft','received','cancelled') NOT NULL DEFAULT 'draft',
 total_sen BIGINT UNSIGNED NOT NULL,
 units INT UNSIGNED NOT NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 received_by BIGINT UNSIGNED NULL,
 received_at DATETIME NULL,
 cancelled_by BIGINT UNSIGNED NULL,
 cancelled_at DATETIME NULL,
 UNIQUE KEY uq_fm_purchase_dedupe (dedupe_key),
 KEY idx_fm_purchase_branch (branch_id,id),
 FOREIGN KEY (branch_id) REFERENCES `fixmobil_ai_test`.`fm_v2_branches`(id),
 FOREIGN KEY (created_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
 FOREIGN KEY (received_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
 FOREIGN KEY (cancelled_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_purchase_lines` (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 invoice_id INT UNSIGNED NOT NULL,
 part_id INT UNSIGNED NOT NULL,
 item_id INT UNSIGNED NOT NULL,
 sku VARCHAR(40) NOT NULL,
 name VARCHAR(120) NOT NULL,
 qty INT UNSIGNED NOT NULL,
 cost_sen INT UNSIGNED NOT NULL,
 movement_id BIGINT UNSIGNED NULL,
 UNIQUE KEY uq_fm_purchase_movement (movement_id),
 UNIQUE KEY uq_fm_purchase_line (invoice_id,part_id),
 FOREIGN KEY (invoice_id) REFERENCES `fixmobil_ai_test`.`fm_v2_purchase_invoices`(id),
 FOREIGN KEY (part_id) REFERENCES `fixmobil_ai_test`.`fm_v2_parts`(id),
 FOREIGN KEY (item_id) REFERENCES `fixmobil_ai_test`.`fm_v2_items`(id),
 CHECK (qty BETWEEN 1 AND 100000)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
