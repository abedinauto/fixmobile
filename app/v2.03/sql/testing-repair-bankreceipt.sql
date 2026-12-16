-- V2.94 Bukti bayaran (bank receipt) untuk tiket yang dibayar bukan tunai (testing sahaja). Jalankan SELEPAS testing-repair.sql, melalui phpMyAdmin.
-- Satu lajur nullable: nama fail gambar (disimpan di luar public, folder runtime uploads/bank-receipts).
ALTER TABLE `fixmobil_ai_test`.`fm_v2_repairs` ADD COLUMN IF NOT EXISTS bank_receipt VARCHAR(40) NULL;
