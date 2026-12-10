-- V2.18 Item baru ikut borang ADD ITEM sistem lama (testing sahaja). Jalankan SELEPAS testing-inventory.sql.
-- Medan tambahan pada item stok: brand, warna, point, pointshop, waranti (bulan) dan harga promo.
-- Status Aktif/Tak aktif guna lajur `active` sedia ada. Gambar: nama fail rawak sahaja (fail di luar public, <runtime>/uploads/items).
ALTER TABLE `fixmobil_ai_test`.`fm_v2_parts`
  ADD COLUMN IF NOT EXISTS brand VARCHAR(40) NULL,
  ADD COLUMN IF NOT EXISTS colour VARCHAR(30) NULL,
  ADD COLUMN IF NOT EXISTS point INT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS pointshop TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS warranty_months TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS promo_sen INT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS image VARCHAR(80) NULL;
