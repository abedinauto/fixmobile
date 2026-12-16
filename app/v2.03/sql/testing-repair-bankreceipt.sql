-- V2.94 Bukti bayaran (bank receipt) untuk tiket repair dan jualan Opay yang dibayar bukan tunai (testing sahaja). Jalankan SELEPAS testing-repair.sql, testing-pos.sql dan testing-sale-cashier.sql, melalui phpMyAdmin.
-- Satu lajur nullable setiap jadual: nama fail gambar (disimpan di luar public, folder runtime uploads/bank-receipts).
ALTER TABLE `fixmobil_ai_test`.`fm_v2_repairs` ADD COLUMN IF NOT EXISTS bank_receipt VARCHAR(40) NULL;
ALTER TABLE `fixmobil_ai_test`.`fm_v2_sales` ADD COLUMN IF NOT EXISTS bank_receipt VARCHAR(40) NULL;
