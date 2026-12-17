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
try { $db = db(); $r = FmStaffPoints::month($db, date('Y-m')); pp('query bulanan berjalan', is_array($r)); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; }
exit($fail === 0 ? 0 : 1);
