-- V2.61 Gambar resit untuk claim staf (testing sahaja). Jalankan SELEPAS testing-staff-claims.sql.
-- Satu lajur nullable: nama fail gambar (disimpan di luar public, folder runtime uploads/claims).
ALTER TABLE `fixmobil_ai_test`.`fm_v2_claims` ADD COLUMN IF NOT EXISTS receipt VARCHAR(40) NULL AFTER location;
