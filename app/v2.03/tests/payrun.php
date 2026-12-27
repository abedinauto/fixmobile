<?php
declare(strict_types=1);
// V2.273 Senarai gaji: suis caruman, komisen Point, Sah / buka semula. Jalankan: php tests/payrun.php
require dirname(__DIR__) . '/private/staff.php';
require dirname(__DIR__) . '/private/attendance.php';
date_default_timezone_set('Asia/Kuala_Lumpur');
function check(bool $c, string $n): void { if (!$c) throw new RuntimeException($n); echo "PASS $n\n"; }
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec("CREATE TABLE fm_v2_users (id INTEGER PRIMARY KEY, username TEXT, role TEXT, active INT, branch_id INT)");
$db->exec("CREATE TABLE fm_v2_branches (id INTEGER PRIMARY KEY, name TEXT)");
$db->exec("CREATE TABLE fm_v2_attendance_events (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, branch_id INT, kind TEXT, at_time TEXT, lat REAL, lng REAL, accuracy_m INT, distance_m INT, photo TEXT, manual INT DEFAULT 0, note TEXT, edited_by INT, edited_at TEXT)");
$db->exec("CREATE TABLE fm_v2_att_settings (id INT PRIMARY KEY, work_start TEXT DEFAULT '09:00:00', work_end TEXT DEFAULT '18:00:00', work_days TEXT DEFAULT '0,1,2,3,4,6', grace_min INT DEFAULT 10, ot_min_minutes INT DEFAULT 30, ot_offday_all INT DEFAULT 1, ot_restday_mult TEXT DEFAULT '1.33', ot_ph_mult TEXT DEFAULT '2.00', break_min INT DEFAULT 0, ot_require_approval INT DEFAULT 0, kpi_attend_pct INT DEFAULT 95, kpi_ontime_pct INT DEFAULT 90, kpi_late_max INT DEFAULT 2, kpi_absent_max TEXT DEFAULT '0.0', track_enabled INT DEFAULT 1, track_interval_min INT DEFAULT 5, track_stale_min INT DEFAULT 15)");
$db->exec("INSERT INTO fm_v2_att_settings (id) VALUES (1)");
$db->exec("CREATE TABLE fm_v2_att_shifts (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, start_time TEXT, end_time TEXT, break_min INT, color TEXT, active INT)");
$db->exec("CREATE TABLE fm_v2_att_staff (user_id INT PRIMARY KEY, shift_id INT, work_days TEXT, loc_mode TEXT NOT NULL DEFAULT 'default', loc_ids TEXT, rot_start INT)");
$db->exec("CREATE TABLE fm_v2_att_cycle (pos INT PRIMARY KEY, shift_id INT NOT NULL)");
$db->exec("CREATE TABLE fm_v2_att_locs (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, lat REAL, lng REAL, radius_m INT, branch_id INT, active INT NOT NULL DEFAULT 1)");
$db->exec("CREATE TABLE fm_v2_att_roster (user_id INT, day TEXT, shift_id INT, note TEXT, PRIMARY KEY (user_id, day))");
$db->exec("CREATE TABLE fm_v2_att_holidays (day TEXT PRIMARY KEY, name TEXT, kind TEXT)");
$db->exec("CREATE TABLE fm_v2_att_flags (user_id INT, day TEXT, ot_status TEXT, ot_min INT, late_excused INT DEFAULT 0, note TEXT, decided_by INT, decided_at TEXT, PRIMARY KEY (user_id, day))");
$db->exec("CREATE TABLE fm_v2_att_requests (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, kind TEXT, at_time TEXT, reason TEXT, status TEXT DEFAULT 'pending', review_note TEXT, reviewed_by INT, reviewed_at TEXT, event_id INT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$db->exec("CREATE TABLE fm_v2_att_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, at_time TEXT DEFAULT CURRENT_TIMESTAMP, actor INT, tbl TEXT, action TEXT, user_id INT, day TEXT, old_row TEXT, new_row TEXT)");
$db->exec("CREATE TABLE fm_v2_att_pay (user_id INT PRIMARY KEY, pay_type TEXT, rate_sen INT, ot_rate_sen INT, late_mode TEXT, late_rate_sen INT, monthly_workdays INT, allowance_sen INT, pay_day INT, commission_type TEXT, commission_rate_sen INT)");
$db->exec("CREATE TABLE fm_v2_att_comm (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, pay_date TEXT, kind TEXT DEFAULT 'comm', amount_sen INT, basis TEXT, note TEXT, created_by INT, created_at TEXT)");
$db->exec("CREATE TABLE fm_v2_staff_requests (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, kind TEXT, amount_sen INT, months INT, monthly_sen INT, status TEXT, paid_at TEXT)");
$db->exec("CREATE TABLE fm_v2_staff_profiles (user_id INT, full_name TEXT, position TEXT, dob TEXT, nationality TEXT, epf_no TEXT, socso_no TEXT, salary_sen INT, allowance_sen INT, first_name TEXT)");
$db->exec("CREATE TABLE fm_v2_settings (name TEXT PRIMARY KEY, value TEXT)");
$db->exec("CREATE TABLE fm_v2_repairs (id INTEGER PRIMARY KEY, assigned_to INT, ticket_no TEXT, device_model TEXT, issue TEXT, package_id INT, warranty_extra_sen INT DEFAULT 0, labour_sen INT DEFAULT 0, status TEXT)");
$db->exec("CREATE TABLE fm_v2_service_packages (id INTEGER PRIMARY KEY, name TEXT)");
$db->exec("CREATE TABLE fm_v2_repair_parts (repair_id INT, qty INT, unit_price_sen INT)");
$db->exec("CREATE TABLE fm_v2_repair_payments (id INTEGER PRIMARY KEY, repair_id INT, type TEXT, amount_sen INT, created_at TEXT)");
$db->exec("CREATE TABLE fm_v2_sales (id INTEGER PRIMARY KEY, created_by INT, status TEXT, created_at TEXT, total_sen INT)");
$db->exec("CREATE TABLE fm_v2_sale_items (sale_id INT, qty INT, unit_price_sen INT, name TEXT, part_id INT)");
$db->exec("CREATE TABLE fm_v2_parts (id INTEGER PRIMARY KEY, item_id INT)");
$db->exec("CREATE TABLE fm_v2_items (id INTEGER PRIMARY KEY, price_sen INT, category TEXT)");
$db->exec("INSERT INTO fm_v2_users VALUES (1,'owner','owner',1,NULL),(2,'ali','staff',1,1)");
$db->exec("INSERT INTO fm_v2_staff_profiles (user_id, full_name, position, dob, nationality, epf_no, socso_no, salary_sen, allowance_sen) VALUES (2,'Ali','technician','1995-01-01','Malaysia','1','1',170000,0)");
$db->exec("INSERT INTO fm_v2_parts VALUES (1, 1)");
$db->exec("INSERT INTO fm_v2_items VALUES (1, 1000, 'acc')");
$m = date('Y-m'); $owner = ['id' => 1, 'role' => 'owner', 'active' => 1]; $ali = ['id' => 2, 'role' => 'staff', 'active' => 1];
$db->exec("INSERT INTO fm_v2_sales VALUES (1, 2, 'paid', '$m-02 10:00:00', 20000), (2, 2, 'paid', '$m-02 11:00:00', 10000)");
$db->exec("INSERT INTO fm_v2_sale_items VALUES (1, 2, 1000, 'Kabel', 1), (2, 1, 10000, 'Hydrogel biasa', NULL)");

check(FmPayRun::deductOn($db) === [] && !FmPayRun::setDeduct($db, $ali, 'epf', true)['ok'] && !FmPayRun::setDeduct($db, $owner, 'pcb', true)['ok'], 'suis lalai mati; bukan owner dan jenis salah ditolak');
check(abs(FmPayRun::pointComm($db, 2, $m) - 11.0) < 0.001, 'komisen Point automatik: 2 point Opay RM1 + hydrogel RM10');
$rows = FmPayRun::rows($db, $m, 0, '', false);
check(count($rows) === 1 && $rows[0]['pc'] == 11.0 && $rows[0]['epf'] == 0.0 && $rows[0]['socso'] == 0.0 && $rows[0]['snap'] === null, 'senarai: komisen masuk, caruman tidak ditolak ketika suis mati');
$gross = $rows[0]['net'];
check(FmPayRun::setDeduct($db, $owner, 'epf', true)['ok'] && FmPayRun::setDeduct($db, $owner, 'eis', true)['ok'] && FmPayRun::deductOn($db) === ['epf', 'eis'], 'suis KWSP dan EIS hidup');
$r2 = FmPayRun::rows($db, $m, 0, '', false)[0];
check($r2['epf'] > 0 && $r2['eis'] > 0 && $r2['socso'] == 0.0 && abs(($gross - $r2['net']) - ($r2['epf'] + $r2['eis'])) < 0.001, 'bersih menolak hanya caruman yang dihidupkan');
check(FmPayRun::setDeduct($db, $owner, 'epf', false)['ok'] && FmPayRun::deductOn($db) === ['eis'], 'matikan KWSP');
check(!FmPayRun::saveComm($db, $ali, 2, $m, '5')['ok'] && !FmPayRun::saveComm($db, $owner, 2, $m, 'abc')['ok'] && !FmPayRun::saveComm($db, $owner, 99, $m, '5')['ok'], 'edit komisen: akses dan input ditolak');
check(FmPayRun::saveComm($db, $owner, 2, $m, '50.50')['ok'], 'edit komisen disimpan');
$r3 = FmPayRun::rows($db, $m, 0, '', false)[0];
check($r3['over'] == 50.5 && $r3['pc'] == 50.5 && $r3['auto'] == 11.0 && abs($r3['comm'] - $r2['comm'] - 39.5) < 0.001 && abs($r3['net'] - ($r3['c']['net'] - $r3['eis'])) < 0.001, 'komisen diubah menggantikan automatik dalam gaji bersih');
check(FmPayRun::saveComm($db, $owner, 2, $m, '')['ok'] && FmPayRun::rows($db, $m, 0, '', false)[0]['pc'] == 11.0, 'kosong = kembali automatik');
$db->exec("INSERT INTO fm_v2_att_pay (user_id, pay_type, rate_sen, ot_rate_sen, late_mode, late_rate_sen, monthly_workdays, allowance_sen, pay_day, commission_type, commission_rate_sen) VALUES (2,'monthly',170000,0,'none',0,26,0,4,'none',0)");
$rows = FmPayRun::rows($db, $m, 0, '', false);
check(!FmPayRun::confirm($db, $ali, $m, $rows)['ok'], 'Sah: bukan owner ditolak');
$cf = FmPayRun::confirm($db, $owner, $m, $rows);
check($cf['ok'] && $cf['n'] + $cf['skip'] === 1 && ($cf['n'] === 1 || $rows[0]['c']['openDays'] > 0), 'Sah: satu staf diproses');
if ($cf['n'] === 1) {
    $s = FmPayRun::snaps($db, $m)[2];
    check($s['n'] === (int) round($rows[0]['net'] * 100) && $s['u'] === 1 && strlen((string) json_encode($s)) < 255, 'gambar gaji disimpan ringkas');
    check(!FmPayRun::saveComm($db, $owner, 2, $m, '9')['ok'], 'bulan disahkan: komisen tidak boleh diubah');
    $db->exec("UPDATE fm_v2_att_pay SET rate_sen = 250000 WHERE user_id = 2");
    check(FmPayRun::rows($db, $m, 0, '', false)[0]['snap']['n'] === $s['n'], 'kadar diubah kemudian: angka disahkan kekal');
    check(!FmPayRun::reopen($db, $ali, 2, $m)['ok'] && FmPayRun::reopen($db, $owner, 2, $m)['ok'] && FmPayRun::snaps($db, $m) === [], 'buka semula: owner sahaja');
    check(FmPayRun::saveComm($db, $owner, 2, $m, '9')['ok'], 'selepas dibuka semula komisen boleh diubah');
}

// V2.273 kadar tersalah jenis (gaji bulanan dalam jenis harian)
check(FmAttPay::suspect(['pay_type' => 'daily', 'rate_sen' => 190000]) && !FmAttPay::suspect(['pay_type' => 'daily', 'rate_sen' => 6500]) && !FmAttPay::suspect(['pay_type' => 'monthly', 'rate_sen' => 190000]) && FmAttPay::suspect(['pay_type' => 'hourly', 'rate_sen' => 190000]) && !FmAttPay::suspect(null), 'kadar mencurigakan dikesan');
$sv = FmAttPay::save($db, $owner, 2, ['pay_type' => 'daily', 'rate' => '1900', 'ot_rate' => '0', 'late_mode' => 'none', 'late_rate' => '0', 'monthly_workdays' => '26', 'allowance' => '0', 'pay_day' => '4']);
check(!$sv['ok'] && str_contains($sv['error'], 'Bulanan'), 'simpan harian RM1,900 ditolak');
$db->exec("DELETE FROM fm_v2_settings WHERE name LIKE 'payrun:%'");
$db->exec("UPDATE fm_v2_att_pay SET pay_type = 'daily', rate_sen = 190000 WHERE user_id = 2");
$r = FmPayRun::rows($db, $m, 0, '', false)[0];
check($r['c']['type'] === 'monthly' && !$r['bad'], 'profil ada gaji pokok: rekod harian tersalah dibetulkan jadi bulanan');
$db->exec("UPDATE fm_v2_staff_profiles SET salary_sen = NULL WHERE user_id = 2");
$r = FmPayRun::rows($db, $m, 0, '', false)[0];
$cf = FmPayRun::confirm($db, $owner, $m, [$r]);
check($r['bad'] && $cf['n'] === 0 && $cf['skip'] === 1 && FmPayRun::snaps($db, $m) === [], 'tanpa gaji pokok profil: ditandai salah dan tidak boleh disahkan');
echo "ALL OK\n";
