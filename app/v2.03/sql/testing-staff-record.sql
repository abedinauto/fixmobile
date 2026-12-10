-- V2.13 Rekod staf penuh (testing sahaja). Jalankan SELEPAS testing-staff-profiles.sql.
-- Tambah poskod, negeri, elaun, elaun kehadiran dan tarikh lantikan pada profil staf.
-- Jangan masukkan data pekerja sebenar dalam sistem testing.
ALTER TABLE `fixmobil_ai_test`.`fm_v2_staff_profiles`
  ADD COLUMN IF NOT EXISTS postcode CHAR(5) NULL AFTER address,
  ADD COLUMN IF NOT EXISTS state VARCHAR(30) NULL AFTER postcode,
  ADD COLUMN IF NOT EXISTS appointed_date DATE NULL AFTER start_date,
  ADD COLUMN IF NOT EXISTS allowance_sen INT UNSIGNED NULL AFTER salary_sen,
  ADD COLUMN IF NOT EXISTS attendance_allowance_sen INT UNSIGNED NULL AFTER allowance_sen;
