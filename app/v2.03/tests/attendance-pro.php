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
$db->exec("CREATE TABLE fm_v2_att_staff (user_id INT PRIMARY KEY, shift_id INT, work_days TEXT)");
$db->exec("CREATE TABLE fm_v2_att_roster (user_id INT, day TEXT, shift_id INT, note TEXT, PRIMARY KEY (user_id, day))");
$db->exec("CREATE TABLE fm_v2_att_holidays (day TEXT PRIMARY KEY, name TEXT, kind TEXT)");
$db->exec("CREATE TABLE fm_v2_att_flags (user_id INT, day TEXT, ot_status TEXT, ot_min INT, late_excused INT DEFAULT 0, note TEXT, decided_by INT, decided_at TEXT, PRIMARY KEY (user_id, day))");
$db->exec("CREATE TABLE fm_v2_att_requests (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, kind TEXT, at_time TEXT, reason TEXT, status TEXT DEFAULT 'pending', review_note TEXT, reviewed_by INT, reviewed_at TEXT, event_id INT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$db->exec("CREATE TABLE fm_v2_att_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, at_time TEXT DEFAULT CURRENT_TIMESTAMP, actor INT, tbl TEXT, action TEXT, user_id INT, day TEXT, old_row TEXT, new_row TEXT)");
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

// kiraan (Isnin 2026-12-21 = hari kerja syif 08:30-17:30; Ahad 12-20 = hari rehat staf ini)
$ev = static function (int $uid, string $kind, string $at) use ($db): void { $db->prepare('INSERT INTO fm_v2_attendance_events (user_id, kind, at_time) VALUES (?,?,?)')->execute([$uid, $kind, $at]); };
$ev(2, 'in', '2026-12-21 08:55:00'); $ev(2, 'restin', '2026-12-21 13:00:00'); $ev(2, 'restout', '2026-12-21 14:00:00'); $ev(2, 'out', '2026-12-21 18:30:00');
$ev(2, 'in', '2026-12-20 10:00:00'); $ev(2, 'out', '2026-12-20 14:00:00');
$now = strtotime('2026-12-22 10:00:00');
$ctx = FmAttPro::context($db, '2026-12-20', '2026-12-23');
$days = FmAttPro::computeDays($ctx, FmAttPro::events($db, '2026-12-20', '2026-12-23'), 2, '2026-12-20', '2026-12-23', $now);
$by = array_column($days, null, 'key');
check($by['2026-12-21']['late'] === 25 && (int) round($by['2026-12-21']['worked']) === 515 && $by['2026-12-21']['ot'] === 60 && $by['2026-12-21']['otStatus'] === 'pending' && $by['2026-12-21']['otPaid'] === 60, 'lewat 25 min, kerja 7j35m, OT 60 min menunggu');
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
echo "ALL OK\n";
