-- V2.39 Alamat, telefon cawangan dan Reg No syarikat untuk kepala resit/invois.
-- Import sekali ke database TESTING sahaja (selepas testing-repair.sql). Selamat diulang; data asal tidak ditimpa.
ALTER TABLE `fixmobil_ai_test`.`fm_v2_branches`
  ADD COLUMN IF NOT EXISTS address VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS phone VARCHAR(30) NULL;

CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_settings` (
  name VARCHAR(40) NOT NULL PRIMARY KEY,
  value VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `fixmobil_ai_test`.`fm_v2_settings` (name, value) VALUES ('reg_no', 'KT0390761-K');

-- Data awal ikut kepala surat cawangan; hanya mengisi cawangan yang alamatnya masih kosong. Stor Utama tiada alamat.
UPDATE `fixmobil_ai_test`.`fm_v2_branches` b JOIN (
  SELECT 'KUBANGKERIAN' k, 'Lot 1490 Wisma Ar-Rahmah, Bandar Baru, Kubang Kerian, 16150 Kota Bharu, Kelantan' a, '0111 9300 600' p
  UNION ALL SELECT 'TANAHMERAH', 'PT296 Jalan Klinik, 17500 Tanah Merah, Kelantan.', '014 3239 900'
  UNION ALL SELECT 'PASIRMAS', 'PT8623 Bandar Baru Lubok Jong, 17000 Pasir Mas, Kelantan', '018 9008 100'
  UNION ALL SELECT 'CHERAS', 'No. 28A, Ground Floor, Jalan Suarasa 8/4, Bandar Tun Hussein Onn, 43200 Cheras, Selangor.', '016 6210 200'
  UNION ALL SELECT 'KUALAKRAI', 'No 10 Jalan Sultan Yahya Petra, 18000 Kuala Krai Kelantan', '011 5403 2600'
  UNION ALL SELECT 'KOTABHARU', 'Pt 537, Tingkat Bawah, Sek17, Jambatan Sultan Yahya Petra, 15050 Kota Bharu, Kelantan', '018 3887 418'
  UNION ALL SELECT 'PENGAKALANCHEPA', 'Pt 1213 Jalan Pengkalan Chepa, Taman Bendahara 16100 Kota Bharu, Kelantan', '016 9089 016'
  UNION ALL SELECT 'PENGKALANCHEPA', 'Pt 1213 Jalan Pengkalan Chepa, Taman Bendahara 16100 Kota Bharu, Kelantan', '016 9089 016'
  UNION ALL SELECT 'KOKLANAS', 'Lot 449 Taman Sri Mahang, 16450 Kok Lanas Kelantan', '010 2612 345'
  UNION ALL SELECT 'IPOH', '12, Jalan Meru Bestari A4, Medan Meru Bestari, 30020 Ipoh, Perak', '012 2377 355'
  UNION ALL SELECT 'PASIRPUTEH', 'No. 641, Tingkat Bawah Bangunan Sentosa Jaya, Jalan Pasir Puteh-Kota Bharu 16800 Pasir Puteh, Kelantan', '013 582 2400'
) d ON REPLACE(UPPER(b.name), ' ', '') = d.k
SET b.address = d.a, b.phone = d.p
WHERE b.address IS NULL AND b.phone IS NULL;
