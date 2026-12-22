-- V2.180 Cash Deposit kaunter (deposit tunai jualan harian). TESTING sahaja. Import sekali selepas testing-expenses-pv.sql.
-- Selamat diulang. Resit bank + CDM disimpan di luar public (runtime uploads/cash-deposits); lajur = nama fail sahaja.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_cash_deposits` (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 branch_id INT UNSIGNED NOT NULL,
 sales_date DATE NOT NULL,
 deposit_sen INT UNSIGNED NOT NULL,
 balance_sen INT UNSIGNED NOT NULL DEFAULT 0,
 note VARCHAR(255) NOT NULL DEFAULT '',
 bank_receipt VARCHAR(40) NULL,
 cdm_receipt VARCHAR(40) NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 UNIQUE KEY uq_fm_cd_branch_date (branch_id,sales_date),
 FOREIGN KEY (branch_id) REFERENCES `fixmobil_ai_test`.`fm_v2_branches`(id),
 FOREIGN KEY (created_by) REFERENCES `fixmobil_ai_test`.`fm_v2_users`(id),
 CHECK (deposit_sen BETWEEN 1 AND 999999999)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
