-- V2.160 Pembelian / Perbelanjaan (rekod kewangan: bukan stok). TESTING sahaja. Import sekali selepas testing-purchase-invoices.sql.
-- Selamat diulang. Resit disimpan di luar public (runtime uploads/expenses); lajur receipt = nama fail sahaja.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_expenses` (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 kind VARCHAR(10) NOT NULL,
 branch_id INT UNSIGNED NOT NULL,
 exp_date DATE NOT NULL,
 exp_time TIME NULL,
 ref_no VARCHAR(60) NOT NULL DEFAULT '',
 category VARCHAR(40) NOT NULL,
 supplier VARCHAR(80) NOT NULL DEFAULT '',
 amount_sen INT UNSIGNED NOT NULL,
 status VARCHAR(10) NOT NULL,
 money_from VARCHAR(20) NOT NULL DEFAULT '',
 pay_mode VARCHAR(20) NOT NULL DEFAULT '',
 note VARCHAR(500) NOT NULL DEFAULT '',
 receipt VARCHAR(40) NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_fm_exp_branch_date (branch_id,exp_date,id),
 KEY idx_fm_exp_ref (supplier,ref_no),
 FOREIGN KEY (branch_id) REFERENCES `fixmobil_ai_test`.`fm_v2_branches`(id),
 FOREIGN KEY (created_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
 CHECK (amount_sen BETWEEN 1 AND 999999999)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
