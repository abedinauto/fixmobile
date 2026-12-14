-- TESTING ONLY. Additive supplier directory. No changes to existing invoice history.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_suppliers` (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(80) NOT NULL,
 name_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 contact_name VARCHAR(80) NOT NULL DEFAULT '',
 phone VARCHAR(40) NOT NULL DEFAULT '',
 email VARCHAR(120) NOT NULL DEFAULT '',
 address VARCHAR(255) NOT NULL DEFAULT '',
 created_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_fm_supplier_name (name_key),
 FOREIGN KEY (created_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
