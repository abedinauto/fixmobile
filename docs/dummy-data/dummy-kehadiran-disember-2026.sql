-- DATA DUMMY sahaja (testing): kehadiran Disember 2026 untuk semua staf aktif yang ada cawangan.
-- Jalankan SELEPAS testing-attendance-clock.sql dan testing-attendance-pro.sql. Selamat dijalankan semula
-- (padam dulu baris dummy lama bertanda note='DUMMY', tidak menyentuh data sebenar).
-- Corak (tetap, ikut id staf + tarikh): ~10% tidak hadir, ~30% lewat (09:20-09:45),
-- selebihnya tepat masa (08:50-09:05); keluar 18:00-18:10, kadang-kadang OT (19:15).
-- Hari Jumaat = hari rehat (tiada data). Hari 1-23 Disember 2026.

DELETE FROM `fixmobil_ai_test`.`fm_v2_attendance_events` WHERE note = 'DUMMY';

INSERT INTO `fixmobil_ai_test`.`fm_v2_attendance_events` (user_id, branch_id, kind, at_time, manual, note)
SELECT u.id, u.branch_id, 'in',
       TIMESTAMP(d.day, SEC_TO_TIME(
         CASE WHEN ((u.id * 7 + DAYOFMONTH(d.day) * 13) % 10) BETWEEN 1 AND 3
              THEN (9 * 3600 + 20 * 60) + ((u.id * 3 + DAYOFMONTH(d.day) * 17) % 26) * 60
              ELSE (8 * 3600 + 50 * 60) + ((u.id * 3 + DAYOFMONTH(d.day) * 17) % 16) * 60 END)),
       1, 'DUMMY'
FROM `fixmobil_ai_test`.`fm_v2_users` u
JOIN (
  WITH RECURSIVE n(i) AS (SELECT 0 UNION ALL SELECT i + 1 FROM n WHERE i < 22)
  SELECT DATE_ADD('2026-12-01', INTERVAL i DAY) AS day FROM n
) d
WHERE u.active = 1 AND u.branch_id IS NOT NULL AND DAYOFWEEK(d.day) <> 6
  AND ((u.id * 7 + DAYOFMONTH(d.day) * 13) % 10) <> 0;

INSERT INTO `fixmobil_ai_test`.`fm_v2_attendance_events` (user_id, branch_id, kind, at_time, manual, note)
SELECT u.id, u.branch_id, 'out',
       TIMESTAMP(d.day, SEC_TO_TIME(
         CASE WHEN ((u.id * 5 + DAYOFMONTH(d.day) * 11) % 10) = 0
              THEN 19 * 3600 + 15 * 60
              ELSE 18 * 3600 + ((u.id + DAYOFMONTH(d.day)) % 11) * 60 END)),
       1, 'DUMMY'
FROM `fixmobil_ai_test`.`fm_v2_users` u
JOIN (
  WITH RECURSIVE n(i) AS (SELECT 0 UNION ALL SELECT i + 1 FROM n WHERE i < 22)
  SELECT DATE_ADD('2026-12-01', INTERVAL i DAY) AS day FROM n
) d
WHERE u.active = 1 AND u.branch_id IS NOT NULL AND DAYOFWEEK(d.day) <> 6
  AND ((u.id * 7 + DAYOFMONTH(d.day) * 13) % 10) <> 0;

-- Padam semula data dummy sahaja bila perlu:
-- DELETE FROM `fixmobil_ai_test`.`fm_v2_attendance_events` WHERE note = 'DUMMY';
