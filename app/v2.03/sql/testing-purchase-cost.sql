-- V2.46 Kos invois supplier pada Tambah Stok (sejarah kos setiap baris invois).
-- Import sekali ke database TESTING sahaja (selepas testing-purchase-invoices.sql). Selamat diulang.
-- Semua lajur NULL = baris lama / kos tidak diisi. Kos induk (fm_v2_items.cost_sen) tidak diubah oleh SQL ini.
ALTER TABLE `fixmobil_ai_test`.`fm_v2_purchase_lines`
  ADD COLUMN IF NOT EXISTS invoice_cost_sen INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS cost_mode VARCHAR(4) NULL,
  ADD COLUMN IF NOT EXISTS cost_before_sen INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS cost_after_sen INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS price_before_sen INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS price_after_sen INT UNSIGNED NULL;
