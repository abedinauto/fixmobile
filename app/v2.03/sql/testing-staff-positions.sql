-- V2.11 Senarai jawatan staf boleh diubah owner (testing sahaja). Jalankan SELEPAS testing-staff-profiles.sql.
-- fm_v2_staff_profiles.position menyimpan `code`. Lima jawatan asal dikekalkan dengan kod yang sama.
CREATE TABLE IF NOT EXISTS `fixmobil_ai_test`.`fm_v2_positions` (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(60) NOT NULL UNIQUE,
  active TINYINT UNSIGNED NOT NULL DEFAULT 1,
  sort INT NOT NULL DEFAULT 100
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `fixmobil_ai_test`.`fm_v2_positions` (code, name, sort) VALUES
  ('technician', 'Juruteknik', 10), ('counter', 'Kaunter', 20), ('branch_admin', 'Admin cawangan', 30),
  ('manager', 'Pengurus', 40), ('other', 'Lain-lain', 999);
