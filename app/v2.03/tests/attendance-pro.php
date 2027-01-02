<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/staff.php';
require dirname(__DIR__) . '/private/attendance.php';
date_default_timezone_set('Asia/Kuala_Lumpur');
function check(bool $c, string $n): void { if (!$c) throw new RuntimeException($n); echo "PASS $n\n"; }
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec("CREATE TABLE fm_v2_users (id INTEGER PRIMARY KEY, username TEXT, role TEXT, active INT, branch_id INT)");
$db->exec("CREATE TABLE fm_v2_branches (id INTEGER PRIMARY KEY, name TEXT)");
$db->exec("CREATE TABLE fm_v2_staff_profiles (user_id INT, full_name TEXT, position TEXT)");
$db->exec("CREATE TABLE fm_v2_attendance (id INTEGER PRIMARY KEY AUTOINCREMENT, work_date TEXT, user_id INT, status TEXT, reason TEXT, recorded_by INT)");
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
$db->exec("INSERT INTO fm_v2_branches VALUES (1,'KB')");
$db->exec("INSERT INTO fm_v2_users VALUES (1,'owner','owner',1,NULL),(2,'ali','staff',1,1),(3,'kaunter','staff',1,1)");
$db->exec("INSERT INTO fm_v2_staff_profiles VALUES (2,'Ali','technician'),(3,'Kaunter KB','counter')");
$owner = ['id' => 1, 'role' => 'owner', 'active' => 1];
$ali = ['id' => 2, 'role' => 'staff', 'active' => 1];

check(FmAttPro::validDay('2026-12-22') === '2026-12-22' && FmAttPro::validDay('2026-02-30') === null && FmAttPro::validDay([]) === null, 'tarikh sah');
check(FmAttPro::staff($db) === [] || count(FmAttPro::staff($db)) === 1, 'staf kedatangan tanpa kaunter');
check(array_column(FmAttPro::staff($db), 'id') == [2], 'akaun kaunter dikecualikan');

// tetapan
$in = ['work_start' => '09:00', 'work_end' => '18:00', 'work_days' => ['0', '1', '2', '3', '4', '6'], 'grace_min' => '10', 'ot_min_minutes' => '30', 'ot_restday_mult' => '1.5', 'ot_ph_mult' => '2', 'break_min' => '60', 'kpi_attend_pct' => '95', 'kpi_ontime_pct' => '90', 'kpi_late_max' => '2', 'kpi_absent_max' => '0', 'track_interval_min' => '5', 'track_stale_min' => '15', 'ot_offday_all' => '1'];
check(FmAttPro::saveSettings($db, $owner, $in)['ok'] && FmAttPro::settings($db)['break_min'] == 60 && FmAttPro::settings($db)['ot_restday_mult'] === '1.50', 'simpan tetapan');
check(!FmAttPro::saveSettings($db, $ali, $in)['ok'] && !FmAttPro::saveSettings($db, $owner, ['work_end' => '08:00'] + $in)['ok'] && !FmAttPro::saveSettings($db, $owner, ['grace_min' => '999'] + $in)['ok'], 'tetapan: bukan owner / nilai tidak sah ditolak');

// syif
check(FmAttPro::saveShift($db, $owner, 0, ['name' => 'Pagi', 'start_time' => '08:30', 'end_time' => '17:30', 'break_min' => '60', 'color' => '#112233', 'active' => '1'])['ok'], 'tambah syif');
check(!FmAttPro::saveShift($db, $owner, 0, ['name' => 'X', 'start_time' => '10:00', 'end_time' => '09:00', 'break_min' => '0'])['ok'] && !FmAttPro::saveShift($db, $ali, 0, ['name' => 'X', 'start_time' => '08:00', 'end_time' => '09:00', 'break_min' => '0'])['ok'], 'syif tidak sah / bukan owner');
$sid = (int) array_key_first(FmAttPro::shifts($db));
check(FmAttPro::saveStaffSched($db, $owner, 2, $sid, ['1', '2', '3', '4', '5'])['ok'] && FmAttPro::staffSched($db)[2]['shift_id'] === $sid && FmAttPro::staffSched($db)[2]['work_days'] === [1, 2, 3, 4, 5], 'syif lalai staf');
check(!FmAttPro::saveStaffSched($db, $owner, 3, $sid, [])['ok'] && !FmAttPro::saveStaffSched($db, $owner, 2, 999, [])['ok'], 'staf kaunter / syif tiada ditolak');
// syif bergilir ikut minggu
$s2 = (int) $db->query("SELECT COALESCE(MAX(id),0)+1 FROM fm_v2_att_shifts")->fetchColumn();
check(FmAttPro::saveShift($db, $owner, 0, ['name' => 'S2', 'start_time' => '12:00', 'end_time' => '20:00', 'break_min' => '60', 'color' => '#b58bff', 'active' => '1'])['ok'], 'syif kedua');
$s3 = $s2 + 1;
check(FmAttPro::saveShift($db, $owner, 0, ['name' => 'S3', 'start_time' => '14:00', 'end_time' => '22:00', 'break_min' => '60', 'color' => '#ff9b3d', 'active' => '1'])['ok'], 'syif ketiga');
check(!FmAttPro::saveCycle($db, $ali, [(string) $sid])['ok'] && !FmAttPro::saveCycle($db, $owner, ['999'])['ok'], 'kitaran: bukan owner / syif tiada ditolak');
check(!FmAttPro::saveStaffSched($db, $owner, 2, 0, [], 1)['ok'], 'bergilir tanpa kitaran ditolak');
check(FmAttPro::saveCycle($db, $owner, [(string) $sid, (string) $s2, (string) $s3, '0', '0', '0'])['ok'] && FmAttPro::cycle($db) === [$sid, $s2, $s3], 'simpan kitaran 3 minggu');
check(FmAttPro::saveStaffSched($db, $owner, 2, 0, ['1', '2', '3', '4', '5', '6'], 2)['ok'] && FmAttPro::staffSched($db)[2]['rot_start'] === 2, 'staf bergilir mula minggu 2');
check(!FmAttPro::saveStaffSched($db, $owner, 2, 0, [], 4)['ok'], 'minggu mula melebihi kitaran ditolak');
$cy = FmAttPro::cycle($db);
// 2025-01-06 (Isnin) = minggu 0: mula=1 -> syif 1; mula=2 -> syif 2
check(FmAttPro::rotShiftId($cy, 1, '2025-01-06') === $sid && FmAttPro::rotShiftId($cy, 2, '2025-01-06') === $s2 && FmAttPro::rotShiftId($cy, 1, '2025-01-12') === $sid, 'minggu Isnin–Ahad sama syif');
check(FmAttPro::rotShiftId($cy, 1, '2025-01-13') === $s2 && FmAttPro::rotShiftId($cy, 1, '2025-01-27') === $sid && FmAttPro::rotShiftId($cy, 1, '2025-01-05') === $s3, 'kitaran berulang, termasuk sebelum tarikh asal');
$ctx = FmAttPro::context($db, '2026-12-21', '2026-12-29');
$a = FmAttPro::schedFor($ctx, 2, '2026-12-21'); $b = FmAttPro::schedFor($ctx, 2, '2026-12-28');
check($a['shiftId'] !== $b['shiftId'] && in_array($a['shiftId'], $cy, true) && in_array($b['shiftId'], $cy, true), 'jadual harian ikut syif bergilir minggu itu');
check(FmAttPro::saveStaffSched($db, $owner, 2, $sid, ['1', '2', '3', '4', '5'], 0)['ok'] && FmAttPro::staffSched($db)[2]['rot_start'] === 0, 'kembali ke syif tetap');

// kiraan (Isnin 2026-12-21 = hari kerja syif 08:30-17:30; Ahad 12-20 = hari rehat staf ini)
$ev = static function (int $uid, string $kind, string $at) use ($db): void { $db->prepare('INSERT INTO fm_v2_attendance_events (user_id, kind, at_time) VALUES (?,?,?)')->execute([$uid, $kind, $at]); };
$ev(2, 'in', '2026-12-21 08:55:00'); $ev(2, 'restin', '2026-12-21 13:00:00'); $ev(2, 'restout', '2026-12-21 14:00:00'); $ev(2, 'out', '2026-12-21 18:30:00');
$ev(2, 'in', '2026-12-20 10:00:00'); $ev(2, 'out', '2026-12-20 14:00:00');
$now = strtotime('2026-12-22 10:00:00');
$ctx = FmAttPro::context($db, '2026-12-20', '2026-12-23');
$days = FmAttPro::computeDays($ctx, FmAttPro::events($db, '2026-12-20', '2026-12-23'), 2, '2026-12-20', '2026-12-23', $now);
$by = array_column($days, null, 'key');
check($by['2026-12-21']['late'] === 25 && (int) round($by['2026-12-21']['worked']) === 515 && $by['2026-12-21']['ot'] === 60 && $by['2026-12-21']['otStatus'] === 'pending' && $by['2026-12-21']['otPaid'] === 0, 'lewat 25 min, kerja 7j35m, OT 60 min menunggu (belum dibayar)');
check($by['2026-12-20']['type'] === 'rest' && $by['2026-12-20']['ot'] === 240 && $by['2026-12-20']['otKind'] === 'rest', 'kerja hari rehat = OT penuh');
check($by['2026-12-22']['workday'] && !$by['2026-12-22']['present'] && $by['2026-12-22']['future'], 'hari ini belum tamat syif: belum dikira tidak hadir');
$sum = FmAttPro::summarize($days);
check($sum['present'] === 2 && $sum['lateCount'] === 1 && $sum['absent'] === 0, 'rumusan hadir/lewat');

// OT perlu kelulusan + keputusan owner
FmAttPro::saveSettings($db, $owner, $in + ['ot_require_approval' => '1']);
$ctx = FmAttPro::context($db, '2026-12-20', '2026-12-23');
$d1 = array_column(FmAttPro::computeDays($ctx, FmAttPro::events($db, '2026-12-20', '2026-12-23'), 2, '2026-12-21', '2026-12-22', $now), null, 'key')['2026-12-21'];
check($d1['otPaid'] === 0 && $d1['otStatus'] === 'pending', 'OT perlu kelulusan: belum dibayar');
check(FmAttPro::saveFlag($db, $owner, 2, '2026-12-21', ['ot_status' => 'approved', 'ot_min' => '45', 'late_excused' => '1'])['ok'], 'owner lulus OT 45 min + maafkan lewat');
$ctx = FmAttPro::context($db, '2026-12-20', '2026-12-23');
$d1 = array_column(FmAttPro::computeDays($ctx, FmAttPro::events($db, '2026-12-20', '2026-12-23'), 2, '2026-12-21', '2026-12-22', $now), null, 'key')['2026-12-21'];
check($d1['otPaid'] === 45 && $d1['late'] === 0 && $d1['lateRaw'] === 25 && $d1['lateExcused'], 'OT lulus 45 min dan lewat dimaafkan');
check(!FmAttPro::saveFlag($db, $ali, 2, '2026-12-21', ['ot_status' => 'approved'])['ok'] && !FmAttPro::saveFlag($db, $owner, 2, '2999-01-01', [])['ok'] && !FmAttPro::saveFlag($db, $owner, 2, '2026-12-21', ['ot_status' => 'x'])['ok'], 'keputusan: bukan owner / masa depan / status tidak sah');

// roster + cuti umum
check(FmAttPro::saveRoster($db, $owner, 2, '2026-12-22', 0, 'Ganti')['ok'], 'roster: hari rehat');
check(FmAttPro::saveHoliday($db, $owner, '2026-12-25', 'Krismas', 'umum')['ok'] && !FmAttPro::saveHoliday($db, $ali, '2026-12-26', 'X', 'umum')['ok'], 'cuti umum');
$ctx = FmAttPro::context($db, '2026-12-20', '2026-12-27');
check(FmAttPro::schedFor($ctx, 2, '2026-12-22')['type'] === 'rest' && FmAttPro::schedFor($ctx, 2, '2026-12-25')['type'] === 'ph' && FmAttPro::schedFor($ctx, 2, '2026-12-23')['type'] === 'work', 'jadual: roster, cuti umum, hari biasa');
check(FmAttPro::deleteHoliday($db, $owner, '2026-12-25') && !FmAttPro::deleteHoliday($db, $owner, '2026-12-25'), 'padam cuti umum');
check(FmAttPro::saveRoster($db, $owner, 2, '2026-12-22', -1, '')['ok'] && FmAttPro::roster($db, '2026-12-22', '2026-12-23') === [], 'padam pengecualian roster');

// tuntutan punch
$n = '2026-12-22 10:00:00';
check(FmAttPro::createRequest($db, $ali, 'in', '2026-12-19', '09:00', 'Lupa punch', $n)['ok'], 'staf tuntut punch tertinggal');
check(!FmAttPro::createRequest($db, $ali, 'in', '2026-12-19', '09:00', 'Lupa punch', $n)['ok'] && !FmAttPro::createRequest($db, $ali, 'in', '2026-11-01', '09:00', 'x', $n)['ok'] && !FmAttPro::createRequest($db, $ali, 'in', '2026-12-22', '11:00', 'x', $n)['ok'] && !FmAttPro::createRequest($db, $ali, 'in', '2026-12-19', '09:00', '', $n)['ok'] && !FmAttPro::createRequest($db, $owner, 'in', '2026-12-19', '08:00', 'x', $n)['ok'], 'tuntutan pendua / terlalu lama / masa depan / tiada sebab / owner ditolak');
check(FmAttPro::pendingCount($db) === 1, 'bilangan menunggu');
$rid = (int) FmAttPro::requests($db, 'pending')[0]['id'];
check(!FmAttPro::decideRequest($db, $ali, $rid, true, '')['ok'], 'staf tidak boleh lulus');
check(FmAttPro::decideRequest($db, $owner, $rid, true, 'OK')['ok'] && (int) $db->query("SELECT COUNT(*) FROM fm_v2_attendance_events WHERE manual = 1 AND kind = 'in' AND at_time = '2026-12-19 09:00:00'")->fetchColumn() === 1 && (int) $db->query("SELECT COUNT(*) FROM fm_v2_attendance WHERE work_date = '2026-12-19' AND user_id = 2 AND status = 'present'")->fetchColumn() === 1, 'lulus: punch manual dicipta + tanda hadir');
check(!FmAttPro::decideRequest($db, $owner, $rid, true, '')['ok'] && FmAttPro::pendingCount($db) === 0, 'tidak boleh putuskan dua kali');
FmAttPro::createRequest($db, $ali, 'out', '2026-12-19', '18:00', 'Lupa', $n);
$rid2 = (int) FmAttPro::requests($db, 'pending')[0]['id'];
check(FmAttPro::decideRequest($db, $owner, $rid2, false, 'Tiada bukti')['ok'] && (int) $db->query("SELECT COUNT(*) FROM fm_v2_attendance_events WHERE kind = 'out' AND at_time = '2026-12-19 18:00:00'")->fetchColumn() === 0, 'tolak: tiada punch dicipta');
check((int) $db->query('SELECT COUNT(*) FROM fm_v2_att_audit')->fetchColumn() >= 8, 'jejak audit direkod');
check((int) $db->query('SELECT COUNT(*) FROM fm_v2_audit_log')->fetchColumn() === (int) $db->query('SELECT COUNT(*) FROM fm_v2_att_audit')->fetchColumn() && (int) $db->query("SELECT COUNT(*) FROM fm_v2_audit_log WHERE module = 'kehadiran' AND actor_name = 'owner'")->fetchColumn() > 0, 'jejak Kehadiran disalin ke Log audit seluruh sistem');

// ---- fasa 2: cuti, KPI, papan, laporan ----
$db->exec("CREATE TABLE fm_v2_leaves (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, category TEXT, start_date TEXT, end_date TEXT, days INT, status TEXT)");
$db->exec("INSERT INTO fm_v2_leaves (user_id, category, start_date, end_date, days, status) VALUES (2,'sakit','2026-12-23','2026-12-23',1,'approved'),(2,'tahunan','2026-12-24','2026-12-24',1,'pending')");
$lv = FmAttPro::leaves($db, '2026-12-20', '2026-12-28');
check(($lv['2|2026-12-23'] ?? '') === 'sakit' && !isset($lv['2|2026-12-24']), 'cuti diluluskan sahaja dipetakan');
$ctx2 = FmAttPro::context($db, '2026-12-21', '2026-12-26');
$d2 = FmAttPro::computeDays($ctx2, FmAttPro::events($db, '2026-12-21', '2026-12-26'), 2, '2026-12-21', '2026-12-26', strtotime('2026-12-27 10:00:00'));
$s2 = FmAttPro::summarize($d2);
// Isn21 hadir, Sel22 syif (roster dipadam), Rab23 cuti (bukan tidak hadir), Kha24 tidak hadir, Jum25 hari rehat staf
check($s2['present'] === 1 && $s2['absent'] === 3, 'cuti tidak dikira tidak hadir');
$km = FmAttPro::kpiMetrics($d2);
check($km['hadir'] === 1 && $km['leave'] === 1 && $km['base'] >= 1, 'kpi: cuti ditolak daripada asas');
$tg = FmAttPro::kpiTargets(FmAttPro::settings($db));
check(FmAttPro::kpiPass(['attend' => 96, 'ontime' => 80, 'late' => 3, 'absent' => 0.0], ['attend' => 95, 'ontime' => 90, 'late' => 2, 'absent' => 0.0]) === ['attend' => true, 'ontime' => false, 'late' => false, 'absent' => true], 'kpi lulus/gagal');
check(FmAttPro::saveKpi($db, $owner, ['kpi_attend_pct' => '90', 'kpi_ontime_pct' => '80', 'kpi_late_max' => '3', 'kpi_absent_max' => '1.5'])['ok'] && FmAttPro::kpiTargets(FmAttPro::settings($db))['absent'] === 1.5 && !FmAttPro::saveKpi($db, $ali, [])['ok'] && !FmAttPro::saveKpi($db, $owner, ['kpi_attend_pct' => '101', 'kpi_ontime_pct' => '1', 'kpi_late_max' => '1', 'kpi_absent_max' => '1'])['ok'], 'simpan KPI + pengesahan');
check(count(FmAttPro::kpiMonths($db, 2, '2026-12')) === 6, 'kpi 6 bulan');
$rep = FmAttPro::monthReport($db, '2026-12', strtotime('2026-12-27 10:00:00'));
check(count($rep['rows']) === 1 && count($rep['trend']) === 31 && $rep['rows'][0]['base'] >= 1, 'laporan bulanan');
$db->exec("INSERT INTO fm_v2_attendance_events (user_id, kind, at_time) VALUES (2,'in','2026-12-27 09:00:00')");
$bd = FmAttPro::board($db, '2026-12-27', 0, strtotime('2026-12-27 12:00:00'));
check(count($bd) === 1 && $bd[0]['st'] === 'kerja', 'papan: sedang bekerja');
$bd = FmAttPro::board($db, '2026-12-23', 0, strtotime('2026-12-23 12:00:00'));
check($bd[0]['st'] === 'cuti', 'papan: cuti');

// ---- fasa 3: gaji ----
$db->exec("CREATE TABLE fm_v2_att_pay (user_id INT PRIMARY KEY, pay_type TEXT, rate_sen INT, ot_rate_sen INT, late_mode TEXT, late_rate_sen INT, monthly_workdays INT, allowance_sen INT, pay_day INT, commission_type TEXT, commission_rate_sen INT)");
$db->exec("CREATE TABLE fm_v2_att_comm (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, pay_date TEXT, kind TEXT DEFAULT 'comm', amount_sen INT, basis TEXT, note TEXT, created_by INT, created_at TEXT)");
$db->exec("CREATE TABLE fm_v2_staff_requests (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, kind TEXT, amount_sen INT, months INT, monthly_sen INT, status TEXT, paid_at TEXT)");
check(FmAttPay::save($db, $owner, 2, ['pay_type' => 'daily', 'rate' => '50.00', 'ot_rate' => '10', 'late_mode' => 'per_minute', 'late_rate' => '0.50', 'allowance' => '100', 'monthly_workdays' => '26', 'pay_day' => '4'])['ok'] && FmAttPay::profiles($db)[2]['rate_sen'] == 5000, 'simpan kadar gaji');
check(FmAttPay::save($db, $owner, 2, ['pay_type' => 'daily', 'rate' => '60', 'ot_rate' => '10', 'late_mode' => 'none', 'late_rate' => '0', 'allowance' => '0', 'monthly_workdays' => '26', 'pay_day' => '4'])['ok'] && FmAttPay::profiles($db)[2]['rate_sen'] == 6000, 'kadar gaji dikemas kini');
check(!FmAttPay::save($db, $ali, 2, [])['ok'] && !FmAttPay::save($db, $owner, 3, ['pay_type' => 'daily'])['ok'] && !FmAttPay::save($db, $owner, 2, ['pay_type' => 'x', 'late_mode' => 'none'])['ok'] && !FmAttPay::save($db, $owner, 2, ['pay_type' => 'daily', 'rate' => '-5', 'ot_rate' => '0', 'late_mode' => 'none', 'late_rate' => '0', 'allowance' => '0', 'monthly_workdays' => '26', 'pay_day' => '4'])['ok'], 'kadar gaji: bukan owner / kaunter / tidak sah');
$setP = FmAttPro::settings($db);
$mkDay = static fn (array $o): array => $o + ['leave' => null, 'present' => false, 'workday' => true, 'future' => false, 'type' => 'work', 'worked' => 0.0, 'regular' => 0.0, 'ot' => 0, 'otPaid' => 0, 'otKind' => 'normal', 'otStatus' => null, 'late' => 0, 'lateRaw' => 0, 'lateExcused' => false, 'open' => false, 'key' => '2026-11-02', 'sched' => ['start' => 540, 'end' => 1080, 'brk' => 60, 'normallyWork' => true]];
$dd = [$mkDay(['present' => true, 'worked' => 480.0, 'regular' => 420.0, 'ot' => 60, 'otPaid' => 60, 'late' => 20]), $mkDay(['present' => true, 'worked' => 480.0, 'regular' => 480.0]), $mkDay([]), $mkDay(['leave' => 'sakit']), $mkDay(['leave' => 'tanpa'])];
$pDaily = ['pay_type' => 'daily', 'rate_sen' => 5000, 'ot_rate_sen' => 1000, 'late_mode' => 'per_minute', 'late_rate_sen' => 50, 'monthly_workdays' => 26, 'allowance_sen' => 10000, 'pay_day' => 4];
$c = FmAttPay::compute($dd, $pDaily, $setP, [], '2026-11');
check(abs($c['base'] - 100.0) < 0.001 && abs($c['leavePay'] - 50.0) < 0.001 && abs($c['otPay'] - 10.0) < 0.001 && abs($c['lateDeduct'] - round($c['lateMin'] * 50 / 7.5 / 60, 2)) < 0.001 && $c['absent'] === 1 && abs($c['net'] - (100 + 50 + 10 + 100 - $c['lateDeduct'])) < 0.001, 'gaji harian: asas, cuti berbayar, OT, lewat, elaun');
$c15 = FmAttPay::compute($dd, $pDaily, array_merge($setP, ['ot_normal_mult' => '1.50', 'ph_work_extra' => '0.00']), [], '2026-11');
check(abs($c15['otPay'] - 15.0) < 0.001 && abs($c['otPay'] - 10.0) < 0.001, 'kadar OT hari biasa 1.5x');
$dph = [$mkDay(['present' => true, 'type' => 'ph', 'worked' => 480.0, 'regular' => 480.0, 'sched' => ['normallyWork' => true] + ($mkDay([])['sched'] ?? [])])];
$p0 = FmAttPay::compute($dph, $pDaily, array_merge($setP, ['ot_normal_mult' => '1.00', 'ph_work_extra' => '0.00']), [], '2026-11');
$p1 = FmAttPay::compute($dph, $pDaily, array_merge($setP, ['ot_normal_mult' => '1.00', 'ph_work_extra' => '1.00']), [], '2026-11');
check(abs(($p1['holidayPay'] - $p0['holidayPay']) - 50.0) < 0.001 && abs(($p1['net'] - $p0['net']) - 50.0) < 0.001, 'tambahan gaji kerja cuti umum 1x gaji sehari');
check(count($c['otDays']) === 1 && $c['otDays'][0]['m'] === 60 && abs($c['otDays'][0]['rm'] - 10.0) < 0.001 && $c['otDays'][0]['k'] === 'normal', 'senarai OT diluluskan: tarikh, minit dan RM sepadan jumlah OT');
$cm = FmAttPay::compute($dd, ['pay_type' => 'monthly', 'rate_sen' => 260000, 'ot_rate_sen' => 0, 'late_mode' => 'none', 'late_rate_sen' => 0, 'monthly_workdays' => 26, 'allowance_sen' => 0, 'pay_day' => 4], $setP, [['amt' => 100.0, 'n' => 1, 'of' => 2, 'kind' => 'loan']], '2026-11');
check(abs($cm['absentDeduct'] - 100.0) < 0.001 && abs($cm['unpaidDeduct'] - 100.0) < 0.001 && abs($cm['net'] - (2600 - 100 - 100 - 100 + 12.5 - $cm['lateDeduct'])) < 0.001, 'gaji bulanan: potong tidak hadir, cuti tanpa gaji, advance (+ OT lalai RM12.50)');
$cl = FmAttPay::compute([$mkDay(['leave' => 'lain']), $mkDay(['leave' => 'tahunan'])], ['pay_type' => 'monthly', 'rate_sen' => 260000, 'ot_rate_sen' => 0, 'late_mode' => 'none', 'late_rate_sen' => 0, 'monthly_workdays' => 26, 'allowance_sen' => 0, 'pay_day' => 4], $setP, [], '2026-11');
check($cl['unpaidLeave'] === 1 && $cl['paidLeave'] === 1 && abs($cl['unpaidDeduct'] - 100.0) < 0.001, 'Cuti Lain Lain tanpa gaji (potong), Cuti Tahunan berbayar');
check($cl['paidCat'] === ['tahunan' => 1] && $c['paidCat'] === ['sakit' => 1], 'cuti berbayar ikut kategori dikumpul untuk slip');
// lebihan kelayakan: tanpa gaji; belum ditetapkan (tiada rekod) tidak dikira
$db->exec("CREATE TABLE fm_v2_leave_quota (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, year INT, category TEXT, days INT)");
check(FmAttPro::leaveExcess($db, '2026-12-01', '2027-01-01') === [] && FmAttPro::leaveUnset($db, 2026) === [2], 'kelayakan belum ditetapkan: tiada lebihan, staf disenaraikan');
$db->exec("INSERT INTO fm_v2_leave_quota (user_id, year, category, days) VALUES (2,2026,'tahunan',2),(2,2026,'sakit',0)");
$db->exec("INSERT INTO fm_v2_leaves (user_id, category, start_date, end_date, days, status) VALUES (2,'tahunan','2026-11-30','2026-12-02',3,'approved'),(3,'tahunan','2026-12-01','2026-12-03',3,'approved')");
$ex = FmAttPro::leaveExcess($db, '2026-12-01', '2027-01-01');
check(isset($ex['2|2026-12-02']) && !isset($ex['2|2026-12-01']) && isset($ex['2|2026-12-23']) && !isset($ex['3|2026-12-01']) && FmAttPro::leaveUnset($db, 2026) === [3], 'lebihan ikut tarikh dan kategori; kelayakan 0 = semua lebihan; staf tanpa rekod tidak terjejas');
$dx = [$mkDay(['leave' => 'tahunan', 'leaveX' => true]), $mkDay(['leave' => 'tahunan'])];
$cx = FmAttPay::compute($dx, ['pay_type' => 'monthly', 'rate_sen' => 260000, 'ot_rate_sen' => 0, 'late_mode' => 'none', 'late_rate_sen' => 0, 'monthly_workdays' => 26, 'allowance_sen' => 0, 'pay_day' => 4], $setP, [], '2026-11');
check($cx['unpaidLeave'] === 1 && $cx['paidLeave'] === 1 && $cx['paidCat'] === ['tahunan' => 1] && abs($cx['unpaidDeduct'] - 100.0) < 0.001, 'lebihan kelayakan dipotong gaji pokok ÷ 26; hanya hari berbayar masuk slip');
// hari rehat (Jumaat) dan cuti umum tidak menggunakan kelayakan / tidak dikira hari cuti
$lc = FmAttPro::leaveCtx($db, '2026-12-01', '2027-01-01');
check(FmAttPro::leaveWorkDays($lc, 2, '2026-12-03', '2026-12-06', 4) === 2 && FmAttPro::leaveWorkDays(null, 2, '2026-12-03', '2026-12-06', 4) === 4, 'cuti Khamis-Ahad: Sabtu dan Ahad ialah hari rehat staf ini, tidak dikira (2 hari bekerja)');
$db->exec("INSERT INTO fm_v2_leave_quota (user_id, year, category, days) VALUES (5,2026,'khas',1)");
$db->exec("INSERT INTO fm_v2_leaves (user_id, category, start_date, end_date, days, status) VALUES (5,'khas','2026-12-03','2026-12-05',3,'approved')");
$ex5 = FmAttPro::leaveExcess($db, '2026-12-01', '2027-01-01');
check(!isset($ex5['5|2026-12-03']) && !isset($ex5['5|2026-12-04']) && isset($ex5['5|2026-12-05']), 'lebihan: hari rehat Jumaat tidak menggunakan kelayakan, Sabtu ialah hari ke-2 (lebihan)');
$db->exec("INSERT INTO fm_v2_att_holidays (day, name, kind) VALUES ('2026-12-09','Cuti uji','public')");
check(FmAttPro::leaveWorkDays(FmAttPro::leaveCtx($db, '2026-12-01', '2027-01-01'), 2, '2026-12-08', '2026-12-10', 3) === 2, 'cuti umum tengah permohonan tidak dikira');
$db->exec("DELETE FROM fm_v2_att_holidays WHERE day = '2026-12-09'");
// V2.298 lewat staf bulanan: gaji ÷ 26 ÷ 7.5 ÷ 60 × minit lewat (bundar pada jumlah akhir)
check($cm['lateMin'] > 0 && abs($cm['lateDeduct'] - round($cm['lateMin'] * 2600 / 26 / 7.5 / 60, 2)) < 0.0001, 'lewat bulanan lalai: gaji ÷ 26 ÷ 7.5 ÷ 60 × minit');
$cp = FmAttPay::compute($dd, ['pay_type' => 'monthly', 'rate_sen' => 260000, 'ot_rate_sen' => 0, 'late_mode' => 'per_minute', 'late_rate_sen' => 50, 'monthly_workdays' => 26, 'allowance_sen' => 0, 'pay_day' => 4], $setP, [], '2026-11');
check(abs($cp['lateDeduct'] - $cm['lateDeduct']) < 0.0001, 'mod lama diabaikan: semua staf guna formula sama');
$ch = FmAttPay::compute($dd, ['pay_type' => 'hourly', 'rate_sen' => 1000, 'ot_rate_sen' => 0, 'late_mode' => 'none', 'late_rate_sen' => 0, 'monthly_workdays' => 26, 'allowance_sen' => 0, 'pay_day' => 4], $setP, [], '2026-11');
check(abs($ch['lateDeduct']) < 0.0001, 'staf gaji jam tidak ditolak lewat (dibayar ikut jam)');
check($cm['otAuto'] === true && abs($cm['otRate'] - 12.5) < 0.001 && abs($cm['otPay'] - 12.5) < 0.001, 'kadar OT lalai bulanan = gaji ÷ 26 ÷ 8 (RM2,600 = RM12.50 sejam)');
check($c['otAuto'] === false && abs($c['otRate'] - 10.0) < 0.001, 'kadar OT yang diisi mengatasi kadar lalai');
$cw = FmAttPay::compute([], ['pay_type' => 'weekly', 'rate_sen' => 30000, 'ot_rate_sen' => 0, 'late_mode' => 'none', 'late_rate_sen' => 0, 'monthly_workdays' => 26, 'allowance_sen' => 0, 'pay_day' => 4], $setP, [], '2026-12');
check(abs($cw['base'] - 5 * 300.0) < 0.001, 'gaji mingguan: 5 Khamis dalam Dis 2026');
$cn = FmAttPay::compute([], null, $setP, [], '2026-12'); check(!$cn['hasPay'] && $cn['net'] === 0.0, 'tiada kadar: sifar');
$db->exec("INSERT INTO fm_v2_staff_requests (user_id, kind, amount_sen, months, monthly_sen, status, paid_at) VALUES (2,'loan',30000,3,10000,'paid','2026-10-15 10:00:00'),(2,'advance',20000,NULL,NULL,'paid','2026-11-05 10:00:00'),(2,'advance',9999,NULL,NULL,'pending',NULL)");
$a11 = FmAttPay::advances($db, 2, '2026-11'); $a12 = FmAttPay::advances($db, 2, '2026-12'); $a09 = FmAttPay::advances($db, 2, '2026-09');
check(count($a11) === 2 && abs(array_sum(array_column($a11, 'amt')) - 3000.0 / 1 * 0 - 300.0) < 0.001 && count($a12) === 1 && abs($a12[0]['amt'] - 100.0) < 0.001 && $a09 === [], 'advance/pinjaman: bulan mula, ansuran, belum bayar diabaikan');
$mm = FmAttPay::month($db, '2026-12', strtotime('2026-12-27 10:00:00'));
check(count($mm) === 1 && $mm[0]['c']['hasPay'] && count($mm[0]['days']) === 31, 'gaji sebulan semua staf');
$db->exec("INSERT INTO fm_v2_att_comm (user_id, pay_date, kind, amount_sen) VALUES (2, '2026-12-10', 'comm', 5000)");
$mc = FmAttPay::month($db, '2026-12', strtotime('2026-12-27 10:00:00'));
check($mc[0]['p']['pay_type'] !== 'weekly' && abs($mc[0]['c']['comm']) < 0.001, 'komisen lama (rekod manual) tidak ditambah pada gaji bulanan: komisen hanya dari Point staf');
$db->exec("DELETE FROM fm_v2_att_comm WHERE kind = 'comm'");

// ---- jejak lokasi ----
$db->exec("CREATE TABLE fm_v2_att_pings (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, branch_id INT, at_time TEXT, lat REAL, lng REAL, accuracy_m INT, distance_m INT, inside INT)");
$db->exec("CREATE TABLE fm_v2_settings (name TEXT PRIMARY KEY, value TEXT)");
$db->exec("INSERT INTO fm_v2_settings VALUES ('geo:1','6.100000,102.280000,50')");
FmAttPro::saveSettings($db, $owner, $in + ['track_enabled' => '1']);
$alib = ['id' => 2, 'role' => 'staff', 'active' => 1, 'branch_id' => 1];
$T = '2026-12-28';
check(FmAttPro::ping($db, $alib, '6.1', '102.28', '10', "$T 10:00:00")['reason'] === 'not_clocked_in', 'ping: belum Check In tidak direkod');
$db->exec("INSERT INTO fm_v2_attendance_events (user_id, kind, at_time) VALUES (2,'in','$T 09:00:00')");
check(FmAttPro::ping($db, $alib, null, null, null, "$T 10:00:00")['probe'] === true && (int) $db->query('SELECT COUNT(*) FROM fm_v2_att_pings')->fetchColumn() === 0, 'ping: semakan status tanpa lokasi');
$r1 = FmAttPro::ping($db, $alib, '6.1', '102.28', '10', "$T 10:00:00");
check($r1['tracking'] === true && $r1['inside'] === true && (int) $db->query('SELECT COUNT(*) FROM fm_v2_att_pings')->fetchColumn() === 1, 'ping dalam kawasan direkod');
check(!empty(FmAttPro::ping($db, $alib, '6.1', '102.28', '10', "$T 10:00:20")['skipped']) && (int) $db->query('SELECT COUNT(*) FROM fm_v2_att_pings')->fetchColumn() === 1, 'ping: elak banjir (45 saat)');
$r3 = FmAttPro::ping($db, $alib, '6.2', '102.28', '10', "$T 10:10:00");
check($r3['inside'] === false && !empty(FmAttPro::ping($db, $alib, 'abc', '1', '1', "$T 10:30:00")['error']), 'ping luar kawasan; lokasi tidak sah ditolak');
$lt = FmAttPro::liveTrack($db, $T, strtotime("$T 10:40:00"));
check($lt[0]['working'] && $lt[0]['outside'] && $lt[0]['age'] === 30 && $lt[0]['stale'], 'jejak langsung: luar kawasan + hilang');
check(count(FmAttPro::pingHistory($db, 2, $T)) === 2, 'sejarah ping');
$db->exec("INSERT INTO fm_v2_attendance_events (user_id, kind, at_time) VALUES (2,'out','$T 17:00:00')");
check(FmAttPro::ping($db, $alib, '6.1', '102.28', '10', "$T 17:30:00")['reason'] === 'not_clocked_in' && FmAttPro::ping($db, ['id' => 1, 'role' => 'owner', 'active' => 1], '6', '1', '1')['reason'] === 'not_staff', 'ping berhenti selepas Check Out; owner ditolak');

// ---- komisen + gaji mingguan manual ----
check(FmAttPay::save($db, $owner, 2, ['pay_type' => 'weekly', 'rate' => '300', 'ot_rate' => '0', 'late_mode' => 'none', 'late_rate' => '0', 'allowance' => '80', 'monthly_workdays' => '26', 'pay_day' => '4', 'commission_type' => 'percent', 'commission_rate' => '2'])['ok'] && FmAttPay::profiles($db)[2]['commission_type'] === 'percent' && FmAttPay::profiles($db)[2]['commission_rate_sen'] == 200, 'kadar mingguan + komisen disimpan');
check(!FmAttPay::save($db, $owner, 2, ['pay_type' => 'weekly', 'rate' => '1', 'ot_rate' => '0', 'late_mode' => 'none', 'late_rate' => '0', 'allowance' => '0', 'monthly_workdays' => '26', 'pay_day' => '4', 'commission_type' => 'zzz', 'commission_rate' => '0'])['ok'], 'jenis komisen tidak sah ditolak');
check(FmAttPay::save($db, $owner, 2, ['pay_type' => 'weekly', 'rate' => '300', 'ot_rate' => '0', 'late_mode' => 'none', 'late_rate' => '0', 'allowance' => '80', 'monthly_workdays' => '26', 'pay_day' => '4'])['ok'] && FmAttPay::profiles($db)[2]['commission_type'] === 'percent' && FmAttPay::profiles($db)[2]['commission_rate_sen'] == 200, 'simpan kadar tanpa medan komisen: tetapan komisen lama dikekalkan');
check(FmAttPay::addComm($db, $owner, 2, '2026-12-03', 'comm', '12.50', '625', 'Axia')['ok'] && FmAttPay::addComm($db, $owner, 2, '2026-12-03', 'comm', '7.50', '', '')['ok'], 'tambah komisen');
check(!FmAttPay::addComm($db, $ali, 2, '2026-12-03', 'comm', '1', '', '')['ok'] && !FmAttPay::addComm($db, $owner, 2, '2026-12-03', 'comm', '0', '', '')['ok'] && !FmAttPay::addComm($db, $owner, 2, 'bad', 'comm', '1', '', '')['ok'] && !FmAttPay::addComm($db, $owner, 3, '2026-12-03', 'comm', '1', '', '')['ok'], 'komisen: bukan owner / sifar / tarikh / kaunter ditolak');
$w1 = FmAttPay::week($db, '2026-12-03', strtotime('2026-12-28 10:00:00'));
check(count($w1) === 1 && $w1[0]['weekly'] && abs($w1[0]['comm']['sum'] - 20.0) < 0.001 && $w1[0]['c']['base'] == 300.0 && $w1[0]['c']['lastWk'] === false && $w1[0]['c']['allowance'] == 0.0, 'minggu: asas + komisen, elaun bukan minggu terakhir');
check(FmAttPay::addComm($db, $owner, 2, '2026-12-03', 'salary', '250', '', 'manual')['ok'] && FmAttPay::addComm($db, $owner, 2, '2026-12-03', 'salary', '260', '', 'manual2')['ok'], 'gaji manual (ganti sedia ada)');
$w2 = FmAttPay::week($db, '2026-12-03', strtotime('2026-12-28 10:00:00'));
check(abs($w2[0]['c']['base'] - 260.0) < 0.001 && abs($w2[0]['total'] - 280.0) < 0.001 && (int) $db->query("SELECT COUNT(*) FROM fm_v2_att_comm WHERE kind = 'salary'")->fetchColumn() === 1, 'gaji manual diutamakan: 260 + komisen 20');
$w3 = FmAttPay::week($db, '2026-12-31', strtotime('2026-12-31 20:00:00'));
check($w3[0]['c']['lastWk'] === true && abs($w3[0]['c']['allowance'] - 80.0) < 0.001, 'minggu terakhir bulan: elaun dikira');
$mrow = FmAttPay::month($db, '2026-12', strtotime('2026-12-31 20:00:00'))[0]['c'];
check(abs($mrow['comm'] - 20.0) < 0.001 && str_contains($mrow['baseNote'], '1 manual'), 'gaji bulanan: komisen + manual mingguan');
$cid = (int) $db->query("SELECT id FROM fm_v2_att_comm WHERE kind = 'comm' LIMIT 1")->fetchColumn();
check(!FmAttPay::deleteComm($db, $ali, $cid) && FmAttPay::deleteComm($db, $owner, $cid) && !FmAttPay::deleteComm($db, $owner, $cid), 'padam komisen: owner sahaja, sekali');
check(FmAttPay::nextPayday(4, '2026-12-28') === '2026-12-31' && FmAttPay::nextPayday(4, '2026-12-31') === '2026-12-31', 'hari bayaran seterusnya');

// ---- punch manual owner ----
$nowT = strtotime('2026-12-23 12:00:00');
check(FmAttPro::manualPunch($db, $owner, 2, '2026-12-23', 'in', '09:05', 'lupa tekan', $nowT)['ok'] && (int) $db->query("SELECT COUNT(*) FROM fm_v2_attendance_events WHERE user_id = 2 AND manual = 1 AND at_time = '2026-12-23 09:05:00'")->fetchColumn() === 1, 'punch manual disimpan');
check(!FmAttPro::manualPunch($db, $ali, 2, '2026-12-23', 'in', '09:05', '', $nowT)['ok'] && !FmAttPro::manualPunch($db, $owner, 2, '2026-12-23', 'in', '23:00', '', $nowT)['ok'] && !FmAttPro::manualPunch($db, $owner, 2, '2026-12-23', 'zzz', '09:00', '', $nowT)['ok'] && !FmAttPro::manualPunch($db, $owner, 2, 'bad', 'in', '09:00', '', $nowT)['ok'] && !FmAttPro::manualPunch($db, $owner, 2, '2026-12-23', 'in', '25:00', '', $nowT)['ok'] && !FmAttPro::manualPunch($db, $owner, 999, '2026-12-23', 'in', '09:00', '', $nowT)['ok'], 'punch manual: bukan owner / masa depan / tidak sah ditolak');

// ---- lokasi punch berbilang ----
check(FmAttPro::saveLoc($db, $owner, 0, 'Showroom', '6.2, 102.3', '120', 0, true)['ok'] && FmAttPro::saveLoc($db, $owner, 0, 'Gerai', '6.3,102.4', '', 1, true)['ok'] && count(FmAttPro::locs($db)) === 2, 'lokasi ditambah');
check(!FmAttPro::saveLoc($db, $ali, 0, 'X', '6.2,102.3', '100', 0, true)['ok'] && !FmAttPro::saveLoc($db, $owner, 0, '', '6.2,102.3', '100', 0, true)['ok'] && !FmAttPro::saveLoc($db, $owner, 0, 'X', 'bukan koordinat', '100', 0, true)['ok'] && !FmAttPro::saveLoc($db, $owner, 0, 'X', '6.2,102.3', '5', 0, true)['ok'] && !FmAttPro::saveLoc($db, $owner, 0, 'X', '6.2,102.3', '100', 99, true)['ok'], 'lokasi: bukan owner / nama / koordinat / radius / cawangan ditolak');
$u2 = ['id' => 2, 'role' => 'staff', 'active' => 1, 'branch_id' => 1];
$g = FmClock::geos($db, $u2);
check(!$g['anywhere'] && count($g['list']) === 3, 'lalai: cawangan + semua lokasi tanpa cawangan/cawangan sama');
$u3 = ['id' => 2, 'role' => 'staff', 'active' => 1, 'branch_id' => 2];
check(count(FmClock::geos($db, $u3)['list']) === 1 && FmClock::geos($db, $u3)['list'][0]['name'] === 'Showroom', 'lalai cawangan lain: tiada lokasi cawangan lain');
$ids = array_column(FmAttPro::locs($db), 'id');
check(FmAttPro::saveStaffLoc($db, $owner, 2, 'custom', [(string) $ids[0]])['ok'] && count(FmClock::geos($db, $u2)['list']) === 1, 'mod dipilih: hanya lokasi dipilih');
check(!FmAttPro::saveStaffLoc($db, $owner, 2, 'custom', [])['ok'] && !FmAttPro::saveStaffLoc($db, $owner, 2, 'zzz', [])['ok'] && !FmAttPro::saveStaffLoc($db, $ali, 2, 'anywhere', [])['ok'], 'mod lokasi: kosong / tidak sah / bukan owner ditolak');
check(FmAttPro::saveStaffLoc($db, $owner, 2, 'anywhere', [])['ok'] && FmClock::geos($db, $u2)['anywhere'] === true, 'mod bebas lokasi');
FmAttPro::saveStaffLoc($db, $owner, 2, 'default', []);
$near = FmClock::nearestGeo(FmClock::geos($db, $u2)['list'], 6.2001, 102.3001);
check($near !== null && $near['name'] === 'Showroom' && $near['inside'], 'lokasi terdekat dalam radius dipilih');
check(FmAttPro::deleteLoc($db, $owner, (int) $ids[1]) && !FmAttPro::deleteLoc($db, $ali, (int) $ids[0]) && count(FmAttPro::locs($db)) === 1, 'padam lokasi: owner sahaja');
$fn = FmAttPro::firstNames([1 => 'ABDUL AZIM CONTOH', 2 => 'AIDIL CONTOH', 3 => 'AHMAD FAIZ BIN CONTOH', 4 => 'ALI BIN HASSAN', 5 => 'ALI BIN OMAR', 6 => 'doni', 7 => 'SAMA NAMA', 8 => 'SAMA NAMA', 9 => '']);
check($fn === [1 => 'ABDUL AZIM', 2 => 'AIDIL', 3 => 'AHMAD FAIZ', 4 => 'ALI HASSAN', 5 => 'ALI OMAR', 6 => 'doni', 7 => 'SAMA NAMA', 8 => 'SAMA NAMA', 9 => ''] && FmAttPro::firstNames([]) === [], 'nama pertama: kata depan, nama serupa, kosong');
$sf = [['id' => 2, 'username' => 'ali', 'name' => 'ALI BIN CONTOH'], ['id' => 8, 'username' => 'ali2', 'name' => 'MOHD ALI CONTOH'], ['id' => 9, 'username' => 'abu', 'name' => 'ABU CONTOH']];
check(FmAttPro::staffFirst($db, $sf) === [2 => 'ALI', 8 => 'MOHD ALI', 9 => 'ABU'], 'nama pertama: lajur first_name belum ada, guna nama penuh');
$db->exec('ALTER TABLE fm_v2_staff_profiles ADD COLUMN first_name TEXT');
$db->exec("UPDATE fm_v2_staff_profiles SET first_name = 'Aliff' WHERE user_id = 2");
$db->exec("INSERT INTO fm_v2_staff_profiles VALUES (8,'MOHD ALI CONTOH','technician','aliff'),(9,'ABU CONTOH','technician','')");
check(FmAttPro::staffFirst($db, $sf) === [2 => 'Aliff (ali)', 8 => 'aliff (ali2)', 9 => 'ABU'] && FmAttPro::staffFirst($db, []) === [], 'nama pertama: ikut rekod staf, nama sama tambah username, kosong guna nama penuh');
$b4 = FmAttPro::settings($db);
check(FmAttPro::saveSettingsPart($db, $owner, 'rehat', ['break_min' => '45'])['ok'] && array_diff_assoc(array_diff_key(FmAttPro::settings($db), ['updated_at' => 1]), $b4) === ['break_min' => FmAttPro::settings($db)['break_min']] && (int) FmAttPro::settings($db)['break_min'] === 45, 'tetapan sebahagian: medan lain kekal');
check(FmAttPro::saveSettingsPart($db, $owner, 'ot', ['ot_min_minutes' => '30', 'ot_restday_mult' => '1.5', 'ot_ph_mult' => '2'])['ok'] && (int) FmAttPro::settings($db)['ot_require_approval'] === 0 && FmAttPro::settings($db)['work_days'] === $b4['work_days'], 'tetapan sebahagian: kotak semak dikosongkan');
check(!FmAttPro::saveSettingsPart($db, $owner, 'zzz', [])['ok'] && !FmAttPro::saveSettingsPart($db, $owner, 'rehat', [])['ok'] && !FmAttPro::saveSettingsPart($db, $ali, 'rehat', ['break_min' => '10'])['ok'], 'tetapan sebahagian: bahagian / nilai / peranan tidak sah');
$hol = static fn (): array => array_map(static fn (array $h): string => $h['name'] . '|' . $h['kind'], FmAttPro::holidays($db, '2031-01-01', '2032-01-01'));
FmAttPro::saveHoliday($db, $owner, '2031-05-01', 'Hari A', 'umum'); FmAttPro::saveHoliday($db, $owner, '2031-05-02', 'Hari B', 'umum');
check(FmAttPro::saveHoliday($db, $owner, '2031-05-01', 'Hari A2', 'syarikat', '2031-05-01')['ok'] && $hol()['2031-05-01'] === 'Hari A2|syarikat', 'edit cuti: tarikh sama');
check(!FmAttPro::saveHoliday($db, $owner, '2031-05-02', 'Hari A2', 'umum', '2031-05-01')['ok'] && $hol() === ['2031-05-01' => 'Hari A2|syarikat', '2031-05-02' => 'Hari B|umum'], 'edit cuti: tidak menimpa cuti lain');
check(FmAttPro::saveHoliday($db, $owner, '2031-05-03', 'Hari A2', 'umum', '2031-05-01')['ok'] && $hol() === ['2031-05-02' => 'Hari B|umum', '2031-05-03' => 'Hari A2|umum'], 'edit cuti: pindah tarikh');
check(!FmAttPro::saveHoliday($db, $owner, '2031-05-04', 'X', 'umum', '2031-05-01')['ok'] && !FmAttPro::saveHoliday($db, $ali, '2031-05-04', 'X', 'umum', '2031-05-03')['ok'] && count($hol()) === 2, 'edit cuti: rekod tiada / bukan owner');
$nm = ['name' => 'AHMAD FAIZ BIN CONTOH', 'username' => 'faiz01'];
check(FmAttPro::nameMatch($nm, '') && FmAttPro::nameMatch($nm, ' contoh ahm ') && FmAttPro::nameMatch($nm, 'faiz01') && !FmAttPro::nameMatch($nm, 'ahmad ali') && FmAttPro::nameMatch([], ''), 'penapis nama: perkataan, username, tiada padanan');

// V2.221 caruman berkanun: 20 baris daripada Lampiran 1 PERKESO, sen: [majikan kat. 1, pekerja kat. 1, Lindung 24 Jam, majikan kat. 2]
$rasmi = [30 => [40, 10, 20, 30], 50 => [70, 20, 30, 50], 70 => [110, 30, 50, 80], 100 => [150, 40, 65, 110], 140 => [210, 60, 90, 150], 200 => [295, 85, 125, 210], 300 => [435, 125, 185, 310], 400 => [615, 175, 265, 440], 500 => [785, 225, 335, 560], 1000 => [1665, 475, 715, 1190], 1100 => [1835, 525, 785, 1310], 1700 => [2885, 825, 1235, 2060], 2000 => [3415, 975, 1465, 2440], 3000 => [5165, 1475, 2215, 3690], 4000 => [6915, 1975, 2965, 4940], 4100 => [7085, 2025, 3035, 5060], 5000 => [8665, 2475, 3715, 6190], 5100 => [8835, 2525, 3785, 6310], 5900 => [10235, 2925, 4385, 7310], 6000 => [10415, 2975, 4465, 7440]];
$okT = true;
foreach ($rasmi as $rm => $v) { $p = FmStatutory::perkeso($rm * 100); $okT = $okT && [$p['er1'], $p['ee1'], $p['lindung'], $p['er2']] === $v; }
check($okT && FmStatutory::perkeso(600000)['eis'] === 1190, 'SOCSO dan Lindung sama dengan 20 baris rasmi; EIS maksimum RM11.90');
check(FmStatutory::perkeso(3000)['er1'] === 40 && FmStatutory::perkeso(3001)['er1'] === 70 && FmStatutory::perkeso(20000)['ee1'] === 85 && FmStatutory::perkeso(900000) === FmStatutory::perkeso(600000) && array_sum(FmStatutory::perkeso(0)) === 0, 'jalur bawah, siling RM6,000 dan gaji sifar');
$epf = [1000 => [0, 0], 1001 => [3, 3], 4000 => [5, 6], 6000 => [7, 8], 8000 => [9, 11], 10000 => [11, 13], 14000 => [16, 19], 22000 => [25, 29], 170000 => [187, 221], 498001 => [550, 650], 500000 => [550, 650], 500001 => [561, 612], 2000000 => [2200, 2400], 2000100 => [2201, 2401]];
$okE = true; foreach ($epf as $w => [$a, $b]) $okE = $okE && FmStatutory::epf($w, false, false) === ['ee' => $a * 100, 'er' => $b * 100];
check($okE && FmStatutory::epf(200000, false, true) === ['ee' => 0, 'er' => 8000] && FmStatutory::epf(170100, true, false) === ['ee' => 3500, 'er' => 3500], 'KWSP: jalur Jadual Ketiga, umur 60+, warga asing');
check(FmStatutory::age('1966-12-01', '2026-12') === 60 && FmStatutory::age('1966-12-02', '2026-12') === 59 && FmStatutory::age(null, '2026-12') === null && FmStatutory::foreign('Warganegara Malaysia') === false && FmStatutory::foreign('Bukan Malaysia') === true && FmStatutory::foreign('Indonesia') === true && FmStatutory::foreign('India') === null, 'umur dan warganegara');
$pc = ['base' => 1700.0, 'leavePay' => 0.0, 'holidayPay' => 0.0, 'allowance' => 100.0, 'comm' => 0.0, 'lateDeduct' => 0.0, 'absentDeduct' => 100.0, 'unpaidDeduct' => 0.0, 'otPay' => 150.0, 'hasPay' => true];
$x = FmStatutory::staff($pc, ['dob' => '1995-01-01', 'nationality' => 'Malaysia', 'epf_no' => '1', 'socso_no' => '1'], '2026-12', false);
check($x['wageEpf'] === 170000 && $x['wageSocso'] === 170000 && $x['epfEe'] === 18700 && $x['socEe'] === 825 && $x['eisEe'] === 330 && $x['lindung'] === 1235 && $x['ee'] === 18700 + 825 + 330 + 1235 && $x['er'] === 22100 + 2885 + 330 && $x['flags'] === [], 'semua caruman daripada gaji pokok penuh (tanpa elaun, OT dan tanpa tolak tidak hadir); Lindung automatik');
$pk = $pc; $pk['comm'] = 745.0; $pk['holidayPay'] = 50.0;
$x = FmStatutory::staff($pk, ['dob' => '1995-01-01', 'nationality' => 'Malaysia'], '2026-12', false);
check($x['wageEpf'] === 170000 && $x['wageSocso'] === 170000, 'komisen/imbuhan, elaun, OT dan upah cuti umum tidak masuk caruman; tolak tidak hadir tidak mengurangkannya');
$x = FmStatutory::staff($pc, ['dob' => '1995-01-01', 'nationality' => 'Malaysia', 'stat_off' => ['lindung']], '2026-12', true);
check($x['lindung'] === 0 && $x['socEe'] === 825 && $x['ee'] === 18700 + 825 + 330, 'warganegara opt-out: tiada Lindung 24 Jam, SOCSO biasa kekal');
$x = FmStatutory::staff($pc, ['dob' => '1995-01-01', 'nationality' => 'Malaysia', 'stat_amt' => ['epfEe' => 20000, 'epfEr' => 25000, 'socEe' => 1000, 'lindung' => 1500]], '2026-12', false);
check($x['epfEe'] === 20000 && $x['epfEr'] === 25000 && $x['socEe'] === 1000 && $x['socEr'] === 2885 && $x['lindung'] === 1500 && $x['eisEe'] === 330 && $x['ee'] === 20000 + 1000 + 330 + 1500 && $x['er'] === 25000 + 2885 + 330, 'jumlah ditetapkan owner menggantikan angka auto; yang lain kekal auto');
$x = FmStatutory::staff($pc, ['dob' => '1995-01-01', 'nationality' => 'Malaysia', 'stat_off' => ['epf', 'lindung'], 'stat_amt' => ['epfEe' => 20000, 'epfEr' => 25000, 'lindung' => 1500]], '2026-12', false);
check($x['epfEe'] === 0 && $x['epfEr'] === 0 && $x['lindung'] === 0, 'caruman yang dimatikan atau opt-out tidak diganti jumlah ditetapkan');
$x = FmStatutory::staff($pc, ['dob' => '1995-01-01', 'nationality' => 'Nepal', 'stat_off' => ['lindung']], '2026-12', false);
check($x['lindung'] === 1235, 'warga asing: opt-out tidak terpakai (wajib)');
$x = FmStatutory::staff($pc, ['dob' => '1995-01-01', 'nationality' => 'Malaysia', 'stat_off' => ['socso']], '2026-12', false);
check($x['lindung'] === 0 && $x['socEe'] === 0, 'PERKESO dimatikan: Lindung 24 Jam turut mati');
check(FmStatutory::staff($pc, ['dob' => '1995-01-01', 'nationality' => 'Malaysia'], '2026-05', false)['lindung'] === 0, 'sebelum Jun 2026 tiada Lindung 24 Jam');
$x = FmStatutory::staff($pc, ['dob' => '1995-01-01', 'nationality' => 'Nepal'], '2026-12', false);
check($x['eisEe'] === 0 && $x['lindung'] === 1235 && $x['epfEe'] === 3400 && FmStatutory::staff($pc, ['nationality' => 'Nepal'], '2026-05', true)['lindung'] === 0, 'warga asing: tiada EIS, Lindung mulai Jun 2026');
$x = FmStatutory::staff($pc, ['dob' => '1960-01-01'], '2026-12', false);
check($x['socEe'] === 0 && $x['socEr'] === 2060 && $x['eisEr'] === 0 && $x['epfEe'] === 0 && $x['epfEr'] === 6800, 'umur 60+: SOCSO kategori 2, tiada EIS');
check(FmHrReport::months('2026-02', 3) === ['2025-12', '2026-01', '2026-02'], 'julat bulan OT');
// syif sistem lama
$before = count(FmAttPro::shifts($db));
$r = FmAttPro::seedLegacyShifts($db, $owner);
check($r['ok'] && $r['added'] === 9 && count(FmAttPro::shifts($db)) === $before + 9, 'masukkan 9 syif sistem lama');
$r2 = FmAttPro::seedLegacyShifts($db, $owner);
check($r2['ok'] && $r2['added'] === 0 && count(FmAttPro::shifts($db)) === $before + 9, 'masukkan syif lama diulang: tiada pendua');
check(!FmAttPro::seedLegacyShifts($db, $ali)['ok'], 'syif lama: bukan owner ditolak');
// jenis waktu pejabat / syif (tanpa SQL: fm_v2_settings 'shift_kinds')
check(FmAttPro::saveShift($db, $owner, 0, ['name' => 'office2', 'start_time' => '08:30', 'end_time' => '17:30', 'break_min' => '60', 'color' => '#5aa9ff', 'active' => '1'])['ok'], 'simpan office2');
$kd = FmAttPro::shiftKinds($db);
$of = array_values(array_filter(FmAttPro::shifts($db), static fn (array $x): bool => $x['name'] === 'office2'))[0];
check(FmAttPro::shiftKind($kd, $of) === 'o', 'nama office* = waktu pejabat secara lalai');
check(FmAttPro::saveShift($db, $owner, (int) $of['id'], ['name' => 'office2', 'start_time' => '08:30', 'end_time' => '17:30', 'break_min' => '60', 'color' => '#5aa9ff', 'active' => '1', 'kind' => 's'])['ok'] && FmAttPro::shiftKind(FmAttPro::shiftKinds($db), $of) === 's', 'jenis boleh ditukar ke syif');
check(FmAttPro::saveShift($db, $owner, 0, ['name' => 'Cawangan B', 'start_time' => '09:00', 'end_time' => '18:00', 'break_min' => '60', 'color' => '#e8b10b', 'active' => '1', 'kind' => 'o'])['ok'] && count(array_filter(FmAttPro::shifts($db), static fn (array $x): bool => FmAttPro::shiftKind(FmAttPro::shiftKinds($db), $x) === 'o' && $x['name'] === 'Cawangan B')) === 1, 'rekod baru jenis waktu pejabat');
// beberapa syif dibenarkan bagi satu staf (kotak tanda)
$a1 = (int) FmAttPro::shifts($db) ? array_key_first(FmAttPro::shifts($db)) : 0;
$byName = []; foreach (FmAttPro::shifts($db) as $x) $byName[$x['name']] = (int) $x['id'];
check(FmAttPro::saveStaffSched($db, $owner, 2, 0, ['1', '2', '3', '4', '5'], 0)['ok'] && FmAttPro::saveStaffShifts($db, $owner, 2, [(string) $byName['Shift2'], (string) $byName['Shift7'], (string) $byName['Shift8']])['ok'], 'simpan syif dibenarkan');
check(FmAttPro::staffSched($db)[2]['shifts'] === [$byName['Shift2'], $byName['Shift7'], $byName['Shift8']], 'syif dibenarkan dibaca semula');
check(!FmAttPro::saveStaffShifts($db, $ali, 2, [])['ok'] && !FmAttPro::saveStaffShifts($db, $owner, 2, ['99999'])['ok'] && !FmAttPro::saveStaffShifts($db, $owner, 3, [])['ok'], 'syif dibenarkan: bukan owner / syif tiada / staf kaunter ditolak');
$ctx2 = FmAttPro::context($db, '2026-12-28', '2026-12-29');
$noIn = FmAttPro::schedFor($ctx2, 2, '2026-12-28');
$eve = FmAttPro::schedFor($ctx2, 2, '2026-12-28', 13 * 60 + 5);
$mid = FmAttPro::schedFor($ctx2, 2, '2026-12-28', 14 * 60 + 20);
check($noIn['shiftId'] === $byName['Shift2'] && $eve['shiftId'] === $byName['Shift7'] && $mid['shiftId'] === $byName['Shift8'], 'syif dipilih ikut waktu masuk paling hampir');
check(FmAttPro::saveStaffShifts($db, $owner, 2, [])['ok'] && !isset(FmAttPro::staffShifts($db)[2]), 'kosongkan syif dibenarkan');
// jadual mingguan
$mon = '2026-12-28';
check(FmAttPro::weekStart('2027-01-03') === '2026-12-28' && FmAttPro::weekStart('2026-12-28') === '2026-12-28', 'weekStart Isnin');
$rw = FmAttPro::saveRosterWeek($db, $owner, $mon, [2 => ['0' => '-1', '1' => '0', '2' => (string) $byName['Shift2'], '6' => '0'], 99 => ['0' => '0']], [2]);
$rr = FmAttPro::roster($db, $mon, '2027-01-04');
check($rw['ok'] && $rw['n'] === 3 && array_key_exists('2|2026-12-29', $rr) && $rr['2|2026-12-29']['shift_id'] === null && $rr['2|2026-12-30']['shift_id'] === $byName['Shift2'] && isset($rr['2|2027-01-03']) && !isset($rr['99|2026-12-28']), 'jadual mingguan simpan sel berubah sahaja');
check(FmAttPro::saveRosterWeek($db, $owner, $mon, [2 => ['1' => '0']], [2])['n'] === 0, 'jadual mingguan tiada perubahan = 0');
check(!FmAttPro::saveRosterWeek($db, ['id' => 5, 'role' => 'staff'], $mon, [2 => ['3' => '0']], [2])['ok'], 'jadual mingguan owner sahaja');
$cp = FmAttPro::copyRosterWeek($db, $owner, '2027-01-04', [2]);
$r2 = FmAttPro::roster($db, '2027-01-04', '2027-01-11');
check($cp['ok'] && $cp['n'] === 3 && array_key_exists('2|2027-01-05', $r2) && $r2['2|2027-01-05']['shift_id'] === null && $r2['2|2027-01-06']['shift_id'] === $byName['Shift2'], 'salin minggu lepas');

// cuti umum 2027 ikut negeri (tanpa SQL: fm_v2_settings)
$db->exec("INSERT INTO fm_v2_branches VALUES (7,'Ipoh'),(8,'Cheras')");
$db->exec("INSERT INTO fm_v2_users VALUES (71,'ipoh1','staff',1,7),(72,'cheras1','staff',1,8),(73,'kb1','staff',1,1)");
$sd = FmAttPro::seedHolidays2027($db, $owner);
check($sd['ok'] && $sd['added'] === 13 && FmAttPro::seedHolidays2027($db, $owner)['added'] === 0 && !FmAttPro::seedHolidays2027($db, $ali)['ok'], 'cuti 2027: 13 hari, tidak berganda, owner sahaja');
$h27 = FmAttPro::holidays($db, '2027-01-01', '2028-01-01'); $hs = FmAttPro::holidayStates($db);
check(count($h27) === 13 && $hs['2027-09-29'] === ['kel'] && $hs['2027-11-05'] === ['prk'] && $hs['2027-12-11'] === ['kel', 'sel'] && !isset($hs['2027-08-31']), 'cuti 2027: negeri ikut gambar');
check(FmAttPro::saveBranchStates($db, $owner, [1 => 'kel', 7 => 'prk', 8 => 'sel', 9 => 'xx'])['ok'] && FmAttPro::branchStates($db) === [1 => 'kel', 7 => 'prk', 8 => 'sel'] && !FmAttPro::saveBranchStates($db, $ali, [1 => 'sel'])['ok'], 'negeri cawangan');
$cx = FmAttPro::scheduleCtx($db, '2027-01-01', '2028-01-01');
check(FmAttPro::schedFor($cx, 71, '2027-11-05')['ph'] !== null && FmAttPro::schedFor($cx, 72, '2027-11-05')['ph'] === null && FmAttPro::schedFor($cx, 73, '2027-11-05')['ph'] === null && FmAttPro::schedFor($cx, 72, '2027-12-11')['ph'] !== null && FmAttPro::schedFor($cx, 71, '2027-12-11')['ph'] === null && FmAttPro::schedFor($cx, 73, '2027-09-29')['ph'] !== null && FmAttPro::schedFor($cx, 71, '2027-09-29')['ph'] === null && FmAttPro::schedFor($cx, 72, '2027-08-31')['ph'] !== null, 'cuti negeri: staf dapat cuti negerinya sahaja');
check(FmAttPro::saveHolidayStates($db, $owner, '2027-09-29', [], '')['ok'] && !isset(FmAttPro::holidayStates($db)['2027-09-29']) && FmAttPro::deleteHoliday($db, $owner, '2027-11-05') && !isset(FmAttPro::holidayStates($db)['2027-11-05']), 'cuti negeri: kosong = semua negeri, padam bersihkan');
// V2.342 Management (admin) sebagai HR: tetapan dan kadar gaji, bukan luluskan OT / Sah
$hr = ['id' => 9, 'role' => 'admin', 'active' => 1];
$db->exec("INSERT INTO fm_v2_users VALUES (9,'hr','admin',1,1)");
check(FmAttPro::isHr($hr) && FmAttPro::isHr($owner) && !FmAttPro::isHr(['id' => 2, 'role' => 'staff', 'active' => 1]) && !FmAttPro::isHr(['id' => 9, 'role' => 'admin', 'active' => 0]), 'isHr owner + admin sahaja');
$ex = FmAttPro::extras($db);
check($ex['ot_normal_mult'] === '1.00' && $ex['ph_work_extra'] === '0.00', 'tetapan tambahan lalai = kiraan lama');
$rs = FmAttPro::saveSettingsPart($db, $hr, 'ot', ['ot_min_minutes' => '30', 'ot_restday_mult' => '1.50', 'ot_ph_mult' => '2.00', 'ot_normal_mult' => '1.50', 'ph_work_extra' => '1.00', 'ot_offday_all' => '1']);
$ex = FmAttPro::extras($db);
check($rs['ok'] && $ex['ot_normal_mult'] === '1.50' && $ex['ph_work_extra'] === '1.00' && FmAttPro::settings($db)['ot_normal_mult'] === '1.50', 'Management simpan OT hari biasa dan tambahan cuti umum');
check(!FmAttPro::saveSettingsPart($db, $hr, 'ot', ['ot_min_minutes' => '30', 'ot_restday_mult' => '1.50', 'ot_ph_mult' => '2.00', 'ot_normal_mult' => '9.00', 'ph_work_extra' => '1.00'])['ok'], 'kadar OT di luar had ditolak');
check(!FmAttPro::saveSettingsPart($db, ['id' => 2, 'role' => 'staff', 'active' => 1], 'ot', ['ot_min_minutes' => '30', 'ot_restday_mult' => '1.50', 'ot_ph_mult' => '2.00'])['ok'], 'staf biasa tidak boleh simpan tetapan');
$pr = ['pay_type' => 'daily', 'rate' => '60', 'ot_rate' => '12', 'late_mode' => 'none', 'late_rate' => '0', 'allowance' => '0', 'monthly_workdays' => '26', 'pay_day' => '4'];
check(FmAttPay::save($db, $hr, 2, $pr)['ok'], 'Management simpan kadar gaji staf');
check(!FmAttPay::save($db, $hr, 9, $pr)['ok'] && !FmAttPay::save($db, ['id' => 2, 'role' => 'staff', 'active' => 1], 2, $pr)['ok'], 'Management tidak boleh ubah gaji sendiri; staf tidak boleh');
$yd = date('Y-m-d', strtotime('-1 day'));
check(FmAttPro::saveFlag($db, $hr, 2, $yd, ['ot_status' => 'approved'])['ok'] && !FmAttPro::saveFlag($db, $hr, 9, $yd, ['ot_status' => 'approved'])['ok'], 'Management luluskan OT staf tetapi bukan OT sendiri');
check(FmPayRun::setDeduct($db, $hr, 'epf', true)['ok'] && !FmPayRun::setDeduct($db, ['id' => 2, 'role' => 'staff', 'active' => 1], 'epf', true)['ok'], 'Management ubah suis KWSP; staf biasa tidak');
echo "ALL OK\n";
