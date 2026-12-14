-- V2.28 Waranti setiap item alat ganti pada tiket (jadual "Item dipilih").
-- Import sekali ke database TESTING sahaja (selepas testing-repair*.sql). Selamat diulang. NULL = ikut waranti asal item.
ALTER TABLE `fixmobil_ai_test`.`fm_v2_repair_parts`
  ADD COLUMN IF NOT EXISTS warranty_months TINYINT UNSIGNED NULL;
