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
$tk = static fn (float $s, string $x): int => FmStaffPoints::ticket($s, $x, 'x');
pp('RM50 Change Glass = 2, RM400 = 3', $tk(50, 'Change Glass') === 2 && $tk(400, 'Change Glass') === 3);
pp('Small Shorting RM40 = 0, RM50 = 2, RM150 = 2', $tk(40, 'Small Shorting') === 0 && $tk(50, 'Small Shorting') === 2 && $tk(150, 'Small Shorting') === 2);
pp('FRP RM99 = 1, RM100 = 2', $tk(99, 'FRP Software') === 1 && $tk(100, 'FRP Software') === 2);
pp('Water Damage RM99 = 1, RM100 = 2', $tk(99, 'Water Damage') === 1 && $tk(100, 'Water Damage') === 2);
pp('Lift Upper Glass Water Damage RM139 = 1, RM140 = 2', $tk(139, 'Lift Upper Glass Water Damage') === 1 && $tk(140, 'Lift Upper Glass Water Damage') === 2);
pp('Lift Upper Glass RM50 = 0, RM100 = 2, RM400 = 3', $tk(50, 'Lift Upper Glass') === 0 && $tk(100, 'Lift Upper Glass') === 2 && $tk(400, 'Lift Upper Glass') === 3);
pp('IC RM299 = 2, RM300 = 5; iPad 399 = 2, 400 = 3; Change Body 399 = 2, 400 = 3', $tk(299, 'Big IC') === 2 && $tk(300, 'Integrated Circuit') === 5 && $tk(399, 'iPad') === 2 && $tk(400, 'iPad') === 3 && $tk(399, 'Change Body') === 2 && $tk(400, 'Change Body') === 3);
pp('Sub IC RM19 = 0, RM20 = 1, RM500 = 1; Sub Glass = 1', $tk(19, 'Sub IC') === 0 && $tk(20, 'Sub IC') === 1 && $tk(500, 'Sub IC') === 1 && $tk(50, 'Sub Glass') === 1);
pp('Upah Pasang 59 = 1, 60 = 2; Format 79 = 0, 80 = 2; Battery Health 249 = 0, 250 = 3', $tk(59, 'Upah Pasang') === 1 && $tk(60, 'Upah Pasang') === 2 && $tk(79, 'Format') === 0 && $tk(80, 'Forget Passcode') === 2 && $tk(249, 'Battery Health') === 0 && $tk(250, 'Battery Health') === 3);
$cu = FmStaffPoints::validateCustom(['cu_label' => ['Tukar Mic', ''], 'cu_kw' => ['MIC, speaker', ''], 'cu_min' => ['0', ''], 'cu_thr' => ['80', ''], 'cu_hi' => ['2', ''], 'cu_lo' => ['1', '']]);
$Rc = FmStaffPoints::defaults(); $Rc['custom'] = $cu['list'];
pp('special case baru: sah, kosong dibuang, padan kata kunci', $cu['ok'] && count($cu['list']) === 1 && FmStaffPoints::ticket(79, 'Tukar Mic', 'x', $Rc) === 1 && FmStaffPoints::ticket(80, 'Speaker rosak', 'x', $Rc) === 2);
pp('special case baru tanpa kata kunci ditolak', FmStaffPoints::validateCustom(['cu_label' => ['A'], 'cu_kw' => [''], 'cu_min' => ['0'], 'cu_thr' => ['0'], 'cu_hi' => ['0'], 'cu_lo' => ['0']])['ok'] === false);
pp('RM250 biasa = 2, RM500 = 3', $tk(250, 'LCD') === 2 && $tk(500, 'LCD') === 3);
pp('refund -1/-2/-5/-3', FmStaffPoints::refund(100) === -1 && FmStaffPoints::refund(250) === -2 && FmStaffPoints::refund(400) === -5 && FmStaffPoints::refund(700) === -3 && FmStaffPoints::refund(0) === 0);
pp('waranti 30/70 = 1, 120 = 2, lain 0', FmStaffPoints::warranty(3000) === 1 && FmStaffPoints::warranty(7000) === 1 && FmStaffPoints::warranty(12000) === 2 && FmStaffPoints::warranty(5000) === 0);
pp('komisen Tech 1: <=6 = 0; 7=7, 8=15, 9=24, 10=34, 11=44, 12=54, 13=64', FmStaffPoints::commission(6, 'lama') === 0 && FmStaffPoints::commission(7, 'lama') === 7 && FmStaffPoints::commission(8, 'lama') === 15 && FmStaffPoints::commission(9, 'lama') === 24 && FmStaffPoints::commission(10, 'lama') === 34 && FmStaffPoints::commission(11, 'lama') === 44 && FmStaffPoints::commission(12, 'lama') === 54 && FmStaffPoints::commission(13, 'lama') === 64 && FmStaffPoints::commission(-3, 'lama') === 0);
pp('komisen Tech baru: <=7 = 0; 8=7, 9=14 ... 14=49, 15=56', FmStaffPoints::commission(7, 'baru') === 0 && FmStaffPoints::commission(8, 'baru') === 7 && FmStaffPoints::commission(9, 'baru') === 14 && FmStaffPoints::commission(14, 'baru') === 49 && FmStaffPoints::commission(15, 'baru') === 56);
try { $db = db(); $r = FmStaffPoints::month($db, date('Y-m')); pp('query bulanan berjalan', is_array($r));
  FmStaffPoints::setLevel($db, 999999, 'baru'); $okL = (FmStaffPoints::levels($db)[999999] ?? '') === 'baru'; FmStaffPoints::setLevel($db, 999999, 'lama'); pp('kategori tech simpan/buang', $okL && !isset(FmStaffPoints::levels($db)[999999])); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; }
pp('validate nilai asal lulus', FmStaffPoints::validate(array_map('strval', FmStaffPoints::defaults()))['ok'] === true);
$bad = array_map('strval', FmStaffPoints::defaults()); $bad['t2_min'] = '5';
pp('validate tolak paras tidak menaik', FmStaffPoints::validate($bad)['ok'] === false);
$bad = array_map('strval', FmStaffPoints::defaults()); $bad['lama_list'] = '9,7';
pp('validate tolak senarai tidak menaik', FmStaffPoints::validate($bad)['ok'] === false);
$bad = array_map('strval', FmStaffPoints::defaults()); $bad['p1'] = '-1';
pp('validate tolak nilai bukan nombor', FmStaffPoints::validate($bad)['ok'] === false);
$mod = FmStaffPoints::defaults(); $mod['p1'] = 4; $mod['lama_list'] = '10,20'; $mod['lama_step'] = 5; $mod['baru_step'] = 9;
pp('nilai tetapan mengubah point', FmStaffPoints::ticket(50, 'Bateri', 'x', $mod) === 4 && FmStaffPoints::commission(9, 'lama', $mod) === 25 && FmStaffPoints::commission(9, 'baru', $mod) === 18);
if (isset($db)) {
    $v = FmStaffPoints::validate(array_map('strval', $mod));
    FmStaffPoints::saveRules($db, $v['values']);
    $R = FmStaffPoints::rules($db);
    pp('simpan tetapan dibaca semula', $R['p1'] === 4 && $R['lama_list'] === '10,20');
    FmStaffPoints::resetRules($db);
    pp('tetap semula ke nilai asal', FmStaffPoints::rules($db) === FmStaffPoints::defaults());
}
exit($fail === 0 ? 0 : 1);
