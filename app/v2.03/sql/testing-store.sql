-- V2.19.5 Stor Utama (testing sahaja). Jalankan SELEPAS testing-item-master.sql dan testing-defect.sql, melalui phpMyAdmin.
-- Stor utama = "cawangan" gudang: sumber stok untuk pindah stok (minta -> hantar -> terima) ke cawangan lain.
INSERT INTO `fixmobil_ai_test`.`fm_v2_branches` (name)
SELECT 'Stor Utama' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `fixmobil_ai_test`.`fm_v2_branches` WHERE name = 'Stor Utama');

-- Baris stok (qty 0) untuk semua item sedia ada di Stor Utama, supaya boleh terus buat Stok masuk.
INSERT INTO `fixmobil_ai_test`.`fm_v2_parts` (branch_id, item_id, qty)
SELECT b.id, i.id, 0
FROM `fixmobil_ai_test`.`fm_v2_items` i
JOIN `fixmobil_ai_test`.`fm_v2_branches` b ON b.name = 'Stor Utama'
WHERE NOT EXISTS (SELECT 1 FROM `fixmobil_ai_test`.`fm_v2_parts` p WHERE p.branch_id = b.id AND p.item_id = i.id);
