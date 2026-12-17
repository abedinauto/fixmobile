<?php
declare(strict_types=1);
// V2.106 Point staf: formula lama (cal_komisen_new.php). Pengiraan tulen + query bulanan berjalan.
ob_start();
require dirname(__DIR__) . '/private/staff.php';
ob_end_clean();
$fail = 0;
function pp(string $n, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $n . "\n"; if (!$ok) $fail++; }
pp('bawah RM10 = 0', FmStaffPoints::ticket(9, 'LCD', 'x') === 0);
pp('RM50 biasa = 1', FmStaffPoints::ticket(50, 'Bateri', 'x') === 1);
pp('RM50 Change Glass = 3', FmStaffPoints::ticket(50, 'Change Glass', 'x') === 3);
pp('Small Shorting RM100 = 1, RM150 = 3', FmStaffPoints::ticket(100, 'Small Shorting', 'x') === 1 && FmStaffPoints::ticket(150, 'Small Shorting', 'x') === 3);
pp('FRP RM100 = 2', FmStaffPoints::ticket(100, 'FRP Software', 'x') === 2);
pp('Water Damage iPhone 7 RM50 = 1, RM100 = 2, Samsung RM50 = 2', FmStaffPoints::ticket(50, 'Water Damage', 'iPhone 7') === 1 && FmStaffPoints::ticket(100, 'Water Damage', 'iPhone 7') === 2 && FmStaffPoints::ticket(50, 'Water Damage', 'Galaxy A12') === 2);
pp('Lift Upper Glass Water Damage RM140 = 2', FmStaffPoints::ticket(140, 'Lift Upper Glass Water Damage', 'x') === 2);
pp('RM250 = 2, Sub IC = 1', FmStaffPoints::ticket(250, 'LCD', 'x') === 2 && FmStaffPoints::ticket(250, 'Sub IC', 'x') === 1);
pp('RM500 = 3, Sub IC = 1', FmStaffPoints::ticket(500, 'LCD', 'x') === 3 && FmStaffPoints::ticket(500, 'Sub IC', 'x') === 1);
pp('refund -1/-2/-5/-3', FmStaffPoints::refund(100) === -1 && FmStaffPoints::refund(250) === -2 && FmStaffPoints::refund(400) === -5 && FmStaffPoints::refund(700) === -3 && FmStaffPoints::refund(0) === 0);
pp('waranti 30/70 = 1, 120 = 2, lain 0', FmStaffPoints::warranty(3000) === 1 && FmStaffPoints::warranty(7000) === 1 && FmStaffPoints::warranty(12000) === 2 && FmStaffPoints::warranty(5000) === 0);
pp('komisen Tech 1: <=6 = 0; 7=7, 8=15, 9=24, 10=34, 11=44, 12=54, 13=64', FmStaffPoints::commission(6, 'lama') === 0 && FmStaffPoints::commission(7, 'lama') === 7 && FmStaffPoints::commission(8, 'lama') === 15 && FmStaffPoints::commission(9, 'lama') === 24 && FmStaffPoints::commission(10, 'lama') === 34 && FmStaffPoints::commission(11, 'lama') === 44 && FmStaffPoints::commission(12, 'lama') === 54 && FmStaffPoints::commission(13, 'lama') === 64 && FmStaffPoints::commission(-3, 'lama') === 0);
pp('komisen Tech baru: <=7 = 0; 8=7, 9=14 ... 14=49, 15=56', FmStaffPoints::commission(7, 'baru') === 0 && FmStaffPoints::commission(8, 'baru') === 7 && FmStaffPoints::commission(9, 'baru') === 14 && FmStaffPoints::commission(14, 'baru') === 49 && FmStaffPoints::commission(15, 'baru') === 56);
try { $db = db(); $r = FmStaffPoints::month($db, date('Y-m')); pp('query bulanan berjalan', is_array($r));
  FmStaffPoints::setLevel($db, 999999, 'baru'); $okL = (FmStaffPoints::levels($db)[999999] ?? '') === 'baru'; FmStaffPoints::setLevel($db, 999999, 'lama'); pp('kategori tech simpan/buang', $okL && !isset(FmStaffPoints::levels($db)[999999])); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; }
pp('validate nilai asal lulus', FmStaffPoints::validate(array_map('strval', FmStaffPoints::DEFAULTS))['ok'] === true);
$bad = array_map('strval', FmStaffPoints::DEFAULTS); $bad['t2_min'] = '5';
pp('validate tolak paras tidak menaik', FmStaffPoints::validate($bad)['ok'] === false);
$bad = array_map('strval', FmStaffPoints::DEFAULTS); $bad['lama_list'] = '9,7';
pp('validate tolak senarai tidak menaik', FmStaffPoints::validate($bad)['ok'] === false);
$bad = array_map('strval', FmStaffPoints::DEFAULTS); $bad['p1'] = '-1';
pp('validate tolak nilai bukan nombor', FmStaffPoints::validate($bad)['ok'] === false);
$mod = FmStaffPoints::DEFAULTS; $mod['p1'] = 4; $mod['lama_list'] = '10,20'; $mod['lama_step'] = 5; $mod['baru_step'] = 9;
pp('nilai tetapan mengubah point', FmStaffPoints::ticket(50, 'Bateri', 'x', $mod) === 4 && FmStaffPoints::commission(9, 'lama', $mod) === 25 && FmStaffPoints::commission(9, 'baru', $mod) === 18);
if (isset($db)) {
    $v = FmStaffPoints::validate(array_map('strval', $mod));
    FmStaffPoints::saveRules($db, $v['values']);
    $R = FmStaffPoints::rules($db);
    pp('simpan tetapan dibaca semula', $R['p1'] === 4 && $R['lama_list'] === '10,20');
    FmStaffPoints::resetRules($db);
    pp('tetap semula ke nilai asal', FmStaffPoints::rules($db) === FmStaffPoints::DEFAULTS);
}
exit($fail === 0 ? 0 : 1);
