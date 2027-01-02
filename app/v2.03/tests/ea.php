<?php
declare(strict_types=1);
// V2.350 Borang EA (C.P.8A). Jalankan: php tests/ea.php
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
$db->exec("CREATE TABLE fm_v2_audit_log (id INTEGER PRIMARY KEY AUTOINCREMENT, at_time TEXT DEFAULT CURRENT_TIMESTAMP, actor_id INT, actor_name TEXT, actor_role TEXT, branch_id INT, module TEXT NOT NULL, action TEXT NOT NULL, ref TEXT NOT NULL DEFAULT '', summary TEXT NOT NULL DEFAULT '', old_json TEXT, new_json TEXT, ip TEXT)");
$db->exec("CREATE TABLE fm_v2_att_pay (user_id INT PRIMARY KEY, pay_type TEXT, rate_sen INT, ot_rate_sen INT, late_mode TEXT, late_rate_sen INT, monthly_workdays INT, allowance_sen INT, pay_day INT, commission_type TEXT, commission_rate_sen INT)");
$db->exec("CREATE TABLE fm_v2_att_comm (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, pay_date TEXT, kind TEXT DEFAULT 'comm', amount_sen INT, basis TEXT, note TEXT, created_by INT, created_at TEXT)");
$db->exec("CREATE TABLE fm_v2_staff_requests (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, kind TEXT, amount_sen INT, months INT, monthly_sen INT, status TEXT, paid_at TEXT)");
$db->exec("CREATE TABLE fm_v2_staff_profiles (user_id INT, full_name TEXT, position TEXT, dob TEXT, nationality TEXT, epf_no TEXT, socso_no TEXT, salary_sen INT, allowance_sen INT, first_name TEXT)");
$db->exec("CREATE TABLE fm_v2_settings (name TEXT PRIMARY KEY, value TEXT)");
require_once dirname(__DIR__) . '/private/repair-pages.php';
require_once dirname(__DIR__) . '/private/attendance-pages.php';
$db->exec("CREATE TABLE fm_v2_positions (code TEXT, name TEXT, active INT, sort INT)");
$db->exec("INSERT INTO fm_v2_users VALUES (1,'owner','owner',1,NULL),(2,'ali','staff',1,1),(3,'hr','admin',1,1)");
$db->exec("INSERT INTO fm_v2_branches VALUES (1,'Shah Alam')");
$db->exec("INSERT INTO fm_v2_staff_profiles (user_id, full_name, position, epf_no, socso_no, salary_sen) VALUES (2,'Ali Contoh','technician','111','222',170000),(3,'Hana HR','manager','333','444',300000)");
$db->exec("INSERT INTO fm_v2_positions VALUES ('technician','Juruteknik',1,1)");
$owner = ['id' => 1, 'role' => 'owner', 'active' => 1]; $ali = ['id' => 2, 'role' => 'staff', 'active' => 1]; $hr = ['id' => 3, 'role' => 'admin', 'active' => 1];
$_SESSION = [];
$Y = 2026;

check(!FmEa::saveEmp($db, $ali, ['name' => 'X', 'eno' => 'E1'])['ok'], 'butiran majikan: staf biasa ditolak');
check(!FmEa::saveEmp($db, $owner, ['name' => 'Syarikat', 'eno' => 'E<1>'])['ok'] && !FmEa::saveEmp($db, $owner, ['name' => '', 'eno' => 'E1'])['ok'], 'butiran majikan: input tidak sah ditolak');
check(FmEa::problem(FmEa::figures($db, $Y, 2, null, null), FmEa::emp($db), $Y) === 'No. E majikan belum diisi', 'tanpa No. E: belum lengkap');
check(FmEa::saveEmp($db, $hr, ['name' => 'Fix Mobile Sdn Bhd', 'eno' => 'E 1234567890', 'lhdn' => 'Shah Alam', 'off' => 'Pegawai', 'ttl' => 'HR'])['ok'] && FmEa::emp($db)['eno'] === 'E 1234567890', 'Management boleh simpan butiran majikan');

// tahun 2026: lalai manual
$x = FmEa::figures($db, $Y, 2, null, null);
check($x['manual'] === true && $x['gross'] === 0 && $x['pos'] === 'Juruteknik' && $x['epfno'] === '111', '2026 lalai manual; jawatan dan No. KWSP dari profil');
check(!FmEa::save($db, $ali, $Y, 2, ['m' => 'manual'])['ok'], 'simpan: staf biasa ditolak');
check(!FmEa::save($db, $owner, $Y, 2, ['m' => 'manual', 'a' => '12a'])['ok'] && !FmEa::save($db, $owner, $Y, 2, ['m' => 'manual', 'tn' => 'ab<c'])['ok'] && !FmEa::save($db, $owner, $Y, 99, ['m' => 'manual'])['ok'], 'simpan: input tidak sah ditolak');
check(FmEa::save($db, $owner, $Y, 2, ['m' => 'manual', 'tn' => 'ig1234567890', 'k' => '2', 'a' => '30,120.00', 'c' => '7300', 'o' => '1000', 'e' => '4226.20', 's' => '189.40', 'pcb' => '0', 'ex' => ''])['ok'], 'simpan manual');
$rc = FmEa::records($db, $Y)[2]; $x = FmEa::figures($db, $Y, 2, $rc, null);
check($x['g'] === 3012000 && $x['k'] === 730000 && $x['a'] === 100000 && $x['gross'] === 3842000 && $x['epf'] === 422620 && $x['soc'] === 18940 && $x['tin'] === 'IG1234567890' && $x['kids'] === 2, 'angka manual dikira betul (sen)');
check(FmEa::problem($x, FmEa::emp($db), $Y) === '', 'lengkap selepas TIN dan angka diisi');
check(!FmEa::save($db, $hr, $Y, 3, ['m' => 'manual', 'tn' => 'X'])['ok'], 'Management tidak boleh ubah EA sendiri');

// terbit
check(!FmEa::publish($db, $ali, $Y)['ok'] && !FmEa::publish($db, $owner, (int) date('Y'))['ok'], 'terbit: staf biasa dan tahun semasa ditolak');
$pb = FmEa::publish($db, $owner, $Y);
check($pb['ok'] && $pb['n'] === 1 && $pb['skip'] === 1, 'terbit semua lengkap: Ali terbit, Hana (tiada angka) dilangkau');
check(!FmEa::save($db, $owner, $Y, 2, ['m' => 'manual', 'a' => '1'])['ok'], 'selepas terbit: tidak boleh diubah');
$pub = FmEa::published($db, 2);
check(isset($pub[$Y]) && $pub[$Y]['gross'] === 3842000 && FmEa::published($db, 3) === [], 'staf nampak EA sendiri yang diterbitkan sahaja');
check(!FmEa::withdraw($db, $hr, $Y, 3)['ok'], 'tarik balik EA sendiri oleh Management disekat');
check(FmEa::withdraw($db, $owner, $Y, 2)['ok'] && FmEa::published($db, 2) === [] && FmEa::frozen($db, $Y) === [], 'tarik balik: tidak lagi kelihatan');
check(FmEa::save($db, $owner, $Y, 2, ['m' => 'manual', 'tn' => 'IG1', 'a' => '10', 'c' => '', 'o' => '', 'e' => '', 's' => ''])['ok'], 'selepas tarik balik boleh diubah');

// mod sistem: ambil daripada slip Sah
check(FmEa::save($db, $owner, $Y, 2, ['m' => 'auto', 'tn' => 'IG1'])['ok'], 'tukar ke sumber sistem');
for ($i = 1; $i <= 12; $i++) {
    $ym = sprintf('2026-%02d', $i);
    $db->exec("INSERT INTO fm_v2_settings (name, value) VALUES ('payrun:$ym:2', '{\"b\":170000,\"o\":0,\"a\":0,\"c\":0,\"e\":18700,\"s\":340,\"i\":340,\"n\":150000,\"sp\":1,\"u\":1}')");
    $db->exec("INSERT INTO fm_v2_settings (name, value) VALUES ('paykom:$ym:2', '{\"c\":5000,\"o\":2000,\"a\":1000,\"u\":1}')");
}
$au = FmEa::auto($db, $Y)[2] ?? null;
check($au !== null && $au['n'] === 12 && $au['g'] === 12 * (170000 + 2000) && $au['k'] === 12 * 5000 && $au['a'] === 12 * 1000 && $au['e'] === 12 * 18700 && $au['s'] === 12 * 680, 'jumlah 12 bulan Sah (gaji + OT, komisen, elaun, KWSP, SOCSO+EIS)');
$r = FmEa::rows($db, $Y, 0, '');
check(count($r) === 2 && $r[0]['problem'] === '' && $r[0]['f']['manual'] === false, 'senarai: Ali lengkap ikut sistem');
check(FmEa::publish($db, $owner, $Y, [2])['n'] === 1, 'terbit Ali');
$db->exec("DELETE FROM fm_v2_settings WHERE name LIKE 'payrun:2026-03:%'");
check(FmEa::published($db, 2)[$Y]['gross'] === 12 * (172000 + 5000 + 1000), 'angka dibekukan semasa terbit (slip dibuka semula kemudian tidak mengubah EA)');
FmEa::withdraw($db, $owner, $Y, 2);
check(FmEa::problem(FmEa::figures($db, $Y, 2, FmEa::records($db, $Y)[2], FmEa::auto($db, $Y)[2]), FmEa::emp($db), $Y) === 'Hanya 11 / 12 bulan Sah', 'kurang 12 bulan Sah: perlu semak');

// paparan
$row = FmEa::rows($db, $Y, 0, 'Ali')[0];
$html = FmEaPages::lista([$row], $Y, ['branch' => 0, 'q' => ''], [['id' => 1, 'name' => 'Shah Alam']], '', '', FmEa::emp($db), $owner);
check(str_contains($html, 'Borang EA 2026') && str_contains($html, 'Ali Contoh') && str_contains($html, 'Butiran majikan') && !str_contains($html, 'style='), 'halaman senarai dipaparkan tanpa style sebaris');
$x = FmEa::figures($db, $Y, 2, null, null); $x['pub'] = '2027-02-15'; $x['gross'] = 100;
$doc = FmEaPages::doc(['id' => 2, 'name' => 'Ali <b>Contoh</b>', 'branch_id' => 1, 'branch_name' => 'Shah Alam'], $x, FmEa::emp($db), $Y, 2);
check(str_contains($doc, 'C.P.8A') && str_contains($doc, 'BAHAGIAN E') && str_contains($doc, 'E 1234567890') && str_contains($doc, 'ALI &lt;B&gt;CONTOH&lt;/B&gt;') && !str_contains($doc, 'style='), 'borang cetak: bahagian A-F, No. E, nama di-escape');
$sm = FmEaPages::semak(['id' => 2, 'name' => 'Ali', 'branch_id' => 1], FmEa::figures($db, $Y, 2, FmEa::records($db, $Y)[2], FmEa::auto($db, $Y)[2]), FmEa::records($db, $Y)[2], $Y, '', '', true, '');
check(str_contains($sm, 'Sistem') && str_contains($sm, 'Terbitkan kepada staf') && str_contains($sm, 'name="csrf"'), 'halaman semak: tanda Sistem/Manual dan butang terbit');
echo "Semua ujian EA lulus\n";
