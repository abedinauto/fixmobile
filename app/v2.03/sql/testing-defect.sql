-- V2.19.4 Stok defect (rosak) ikut cawangan (testing sahaja). Jalankan SELEPAS testing-item-master.sql, melalui phpMyAdmin.
-- Unit rosak dipindah dari stok tersedia ke defect_qty (tidak boleh dijual / guna repair) sehingga dibuang.
ALTER TABLE `fixmobil_ai_test`.`fm_v2_parts`
  ADD COLUMN IF NOT EXISTS defect_qty INT UNSIGNED NOT NULL DEFAULT 0 AFTER qty;
