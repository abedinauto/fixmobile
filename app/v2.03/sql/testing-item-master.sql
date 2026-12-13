-- V2.19 Item induk (testing sahaja). Jalankan SELEPAS testing-items.sql (paling akhir), melalui phpMyAdmin.
-- Satu item = SATU baris dalam fm_v2_items (nama, SKU, barcode, harga, kos, brand, gambar, status).
-- fm_v2_parts kekal sebagai stok ikut cawangan (id sama, jadi Repair, Opay, pindah stok dan sejarah pergerakan
-- tidak berubah) dan kini hanya simpan item_id, cawangan, kuantiti dan stok minimum.
-- Lajur lama pada fm_v2_parts TIDAK dipadam: ditukar nama kepada old_* supaya data asal kekal (boleh patah balik).

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_items` (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  sku VARCHAR(40) NOT NULL,
  barcode VARCHAR(40) NULL,
  name VARCHAR(120) NOT NULL,
  category VARCHAR(20) NOT NULL DEFAULT 'part',
  cost_sen INT UNSIGNED NOT NULL DEFAULT 0,
  price_sen INT UNSIGNED NOT NULL DEFAULT 0,
  promo_sen INT UNSIGNED NOT NULL DEFAULT 0,
  brand VARCHAR(40) NULL,
  colour VARCHAR(30) NULL,
  point INT UNSIGNED NOT NULL DEFAULT 0,
  pointshop TINYINT UNSIGNED NOT NULL DEFAULT 0,
  warranty_months TINYINT UNSIGNED NOT NULL DEFAULT 0,
  image VARCHAR(80) NULL,
  active TINYINT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_fm_v2_items_sku (sku),
  KEY idx_fm_v2_items_barcode (barcode),
  KEY idx_fm_v2_items_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 1. Satu item induk bagi setiap SKU. Butiran diambil dari baris cawangan pertama (id terkecil) SKU itu;
--    gambar dari mana-mana baris yang ada gambar; item aktif jika aktif di mana-mana cawangan.
INSERT IGNORE INTO `fixmobil_ai_test`.`fm_v2_items`
  (sku, barcode, name, category, cost_sen, price_sen, promo_sen, brand, colour, point, pointshop, warranty_months, image, active, created_at)
SELECT p.sku, p.barcode, p.name, p.category, p.cost_sen, p.price_sen, p.promo_sen, p.brand, p.colour, p.point, p.pointshop, p.warranty_months,
       (SELECT MAX(x.image) FROM `fixmobil_ai_test`.`fm_v2_parts` x WHERE x.sku = p.sku),
       (SELECT MAX(x.active) FROM `fixmobil_ai_test`.`fm_v2_parts` x WHERE x.sku = p.sku),
       p.created_at
FROM `fixmobil_ai_test`.`fm_v2_parts` p
JOIN (SELECT MIN(id) AS id FROM `fixmobil_ai_test`.`fm_v2_parts` GROUP BY sku) f ON f.id = p.id;

-- 2. Pautkan setiap baris stok cawangan kepada item induknya.
ALTER TABLE `fixmobil_ai_test`.`fm_v2_parts` ADD COLUMN IF NOT EXISTS item_id INT UNSIGNED NULL AFTER branch_id;
UPDATE `fixmobil_ai_test`.`fm_v2_parts` p JOIN `fixmobil_ai_test`.`fm_v2_items` i ON i.sku = p.sku SET p.item_id = i.id WHERE p.item_id IS NULL;
-- Status kini pada item induk; baris cawangan sentiasa aktif.
UPDATE `fixmobil_ai_test`.`fm_v2_parts` SET active = 1;

-- 3. Kunci struktur baru, dan simpan lajur lama sebagai old_* (tidak dibaca lagi oleh sistem).
ALTER TABLE `fixmobil_ai_test`.`fm_v2_parts`
  MODIFY item_id INT UNSIGNED NOT NULL,
  ADD UNIQUE KEY uq_fm_v2_parts_branch_item (branch_id, item_id),
  ADD CONSTRAINT fk_fm_v2_parts_item FOREIGN KEY (item_id) REFERENCES `fixmobil_ai_test`.`fm_v2_items`(id),
  CHANGE sku old_sku VARCHAR(40) NULL,
  CHANGE name old_name VARCHAR(120) NULL,
  CHANGE cost_sen old_cost_sen INT UNSIGNED NULL,
  CHANGE price_sen old_price_sen INT UNSIGNED NULL,
  CHANGE category old_category VARCHAR(20) NULL,
  CHANGE barcode old_barcode VARCHAR(40) NULL,
  CHANGE brand old_brand VARCHAR(40) NULL,
  CHANGE colour old_colour VARCHAR(30) NULL,
  CHANGE point old_point INT UNSIGNED NULL,
  CHANGE pointshop old_pointshop TINYINT UNSIGNED NULL,
  CHANGE warranty_months old_warranty_months TINYINT UNSIGNED NULL,
  CHANGE promo_sen old_promo_sen INT UNSIGNED NULL,
  CHANGE image old_image VARCHAR(80) NULL;
