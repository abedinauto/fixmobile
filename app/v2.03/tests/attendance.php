<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/staff.php';
function check(bool $c, string $n): void { if (!$c) throw new RuntimeException($n); echo "PASS $n\n"; }
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec("CREATE TABLE fm_v2_users (id INTEGER PRIMARY KEY, username TEXT, role TEXT, active INT, branch_id INT)");
$db->exec("CREATE TABLE fm_v2_branches (id INTEGER PRIMARY KEY, name TEXT)");
$db->exec("CREATE TABLE fm_v2_staff_profiles (user_id INT, full_name TEXT)");
$db->exec("CREATE TABLE fm_v2_attendance (id INTEGER PRIMARY KEY AUTOINCREMENT, work_date TEXT, user_id INT, status TEXT, reason TEXT, recorded_by INT, UNIQUE(work_date, user_id))");
$db->exec("INSERT INTO fm_v2_branches VALUES (1,'KB'),(2,'TM')");
$db->exec("INSERT INTO fm_v2_users VALUES (1,'owner','owner',1,NULL),(2,'ali','staff',1,1),(3,'abu','admin',1,2),(4,'off','staff',0,1),(5,'del','staff',2,1)");
$db->exec("INSERT INTO fm_v2_staff_profiles VALUES (2,'Ali Bin Abu')");
$owner = ['id' => 1, 'role' => 'owner', 'active' => 1];
$today = date('Y-m-d');
check(FmAttendance::validDate($today) === $today && FmAttendance::validDate('2026-02-30') === null && FmAttendance::validDate('x') === null && FmAttendance::validDate(date('Y-m-d', strtotime('+1 day'))) === null && FmAttendance::validDate([]) === null, 'tarikh sah, bukan masa depan');
check(count(FmAttendance::roster($db, $today)) === 2 && count(FmAttendance::roster($db, $today, 2)) === 1, 'roster: staf aktif sahaja, tapis cawangan');
$r = FmAttendance::save($db, $owner, $today, [2 => 'absent', 3 => 'present', 4 => 'present', 99 => 'present', 5 => 'present'], [2 => ' demam ', 3 => 'abaikan']);
check($r['ok'] && $r['saved'] === 2, 'simpan: hanya staf aktif sah (nyahaktif/dipadam/tidak wujud diabaikan)');
$ro = array_column(FmAttendance::roster($db, $today), null, 'id');
check($ro[2]['status'] === 'absent' && $ro[2]['reason'] === 'demam' && $ro[3]['status'] === 'present' && $ro[3]['reason'] === null, 'sebab disimpan untuk tidak hadir, dibuang untuk hadir');
FmAttendance::save($db, $owner, $today, [2 => 'present'], []);
check((int) $db->query('SELECT COUNT(*) FROM fm_v2_attendance')->fetchColumn() === 2 && array_column(FmAttendance::roster($db, $today), null, 'id')[2]['status'] === 'present', 'simpan semula mengemas kini, tiada pendua');
check(!FmAttendance::save($db, ['id' => 2, 'role' => 'admin'], $today, [2 => 'absent'], [])['ok'] && !FmAttendance::save($db, $owner, 'bad', [], [])['ok'], 'bukan owner / tarikh buruk ditolak');
check(FmAttendance::save($db, $owner, $today, [2 => 'maybe', 3 => ['x']], [])['saved'] === 0, 'status tidak sah diabaikan');
$h = FmAttendance::history($db);
check(count($h) === 1 && (int) $h[0]['present'] === 2, 'sejarah: kiraan ikut tarikh');
echo "Semua lulus\n";
