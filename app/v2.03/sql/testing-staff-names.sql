-- V2.148 Nama pertama / nama akhir staf (testing sahaja). Jalankan SELEPAS testing-staff-profiles.sql.
-- full_name kekal (dibina daripada nama pertama + nama akhir) supaya skrin lain tidak berubah.
-- Staf sedia ada dipisah: perkataan terakhir = nama akhir. Owner boleh betulkan di Staf & HR > Maklumat peribadi.
ALTER TABLE `fixmobil_ai_test`.`fm_v2_staff_profiles`
  ADD COLUMN IF NOT EXISTS first_name VARCHAR(60) NULL AFTER full_name,
  ADD COLUMN IF NOT EXISTS last_name VARCHAR(60) NULL AFTER first_name;

UPDATE `fixmobil_ai_test`.`fm_v2_staff_profiles`
SET first_name = CASE WHEN INSTR(TRIM(full_name), ' ') > 0 THEN TRIM(SUBSTRING(TRIM(full_name), 1, CHAR_LENGTH(TRIM(full_name)) - CHAR_LENGTH(SUBSTRING_INDEX(TRIM(full_name), ' ', -1)))) ELSE TRIM(full_name) END,
    last_name = CASE WHEN INSTR(TRIM(full_name), ' ') > 0 THEN SUBSTRING_INDEX(TRIM(full_name), ' ', -1) ELSE NULL END
WHERE first_name IS NULL AND last_name IS NULL AND full_name IS NOT NULL AND full_name <> '' AND full_name NOT LIKE 'Kaunter %';
