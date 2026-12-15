-- V2.53 Nota / catatan pada invois supplier (Tambah Stok).
-- Import sekali ke database TESTING sahaja (selepas testing-purchase-invoices.sql). Selamat diulang.
-- NULL = tiada nota (invois lama).
ALTER TABLE `fixmobil_ai_test`.`fm_v2_purchase_invoices`
  ADD COLUMN IF NOT EXISTS note VARCHAR(255) NULL;
