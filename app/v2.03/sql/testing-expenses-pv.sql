-- V2.174 Nombor Payment Voucher pada rekod Pembelian & Perbelanjaan (kosong = belum ada PV).
-- Import sekali ke database TESTING sahaja (selepas testing-expenses.sql). Selamat diulang.
ALTER TABLE `fixmobil_ai_test`.`fm_v2_expenses`
  ADD COLUMN IF NOT EXISTS pv_no VARCHAR(20) NULL;
