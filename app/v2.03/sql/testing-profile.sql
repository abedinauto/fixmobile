-- V2.322 Profil pelanggan: emel, tarikh lahir, alamat dan jemputan kawan pada fm_v2_customers.
-- Import sekali ke database TESTING sahaja (selepas testing-points.sql). Selamat diulang; data asal tidak ditimpa.
ALTER TABLE `fixmobil_ai_test`.`fm_v2_customers`
  ADD COLUMN IF NOT EXISTS email VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS birth_date DATE NULL,
  ADD COLUMN IF NOT EXISTS address VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS referred_by INT UNSIGNED NULL;
