-- V2.87 Refund per item jualan Opay: bilangan unit yang sudah dipulangkan bagi setiap baris jualan.
-- Import sekali ke database TESTING sahaja (selepas testing-pos.sql). Selamat diulang. 0 = belum ada yang dipulangkan.
ALTER TABLE `fixmobil_ai_test`.`fm_v2_sale_items`
  ADD COLUMN IF NOT EXISTS refunded_qty INT UNSIGNED NOT NULL DEFAULT 0 AFTER qty;
