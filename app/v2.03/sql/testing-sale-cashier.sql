-- V2.80 Juruwang (cashier) jualan Opay: staf yang menjual (boleh berbeza daripada akaun yang merekod).
-- Import sekali ke database TESTING sahaja (selepas testing-pos.sql). Selamat diulang. NULL = juruwang ialah created_by.
ALTER TABLE `fixmobil_ai_test`.`fm_v2_sales`
  ADD COLUMN IF NOT EXISTS cashier_id BIGINT UNSIGNED NULL AFTER created_by;
