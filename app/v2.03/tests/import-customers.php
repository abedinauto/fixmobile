<?php
declare(strict_types=1);
// Ujian rancangan import pelanggan lama (data rekaan sahaja, tanpa DB).
define('FM_IMPORT_TEST', 1);
require dirname(__DIR__, 3) . '/scripts/import-old-customers.php';
$failures = 0;
function check(string $name, bool $cond): void { global $failures; fwrite(STDOUT, ($cond ? 'PASS ' : 'FAIL ') . $name . "\n"); $failures += $cond ? 0 : 1; }
$h1 = '$2y$11$' . str_repeat('a', 53);
$h2 = '$2y$11$' . str_repeat('b', 53);
$sql = "INSERT INTO `customer` (`customer_id`, `tarikh`, `nama`, `hp`, `laluan`, `point`) VALUES\n"
    . "(1, '2018-01-01 00:00:00', 'Ali', '012-345 6789', '$h1', 100),\n"
    . "(2, '2020-01-01 00:00:00', 'Ali Baru', '60123456789', '$h2', 50),\n"
    . "(3, '2019-01-01 00:00:00', 'Neg', '0111111111', 'bukan-hash', -250),\n"
    . "(4, '2019-01-01 00:00:00', 'Tiada', '', NULL, 999),\n"
    . "(5, '2019-01-01 00:00:00', 'Pendek', '8', NULL, 5),\n"
    . "(6, '2019-01-01 00:00:00', 'Tanpa 0', '1155551111', NULL, 7),\n"
    . "(7, '2019-01-01 00:00:00', 'O''Brien', '0199998888', NULL, 0);\n";
$r = plan_customers(old_customer_rows($sql));
$p = $r['plan'];
check('7 baris -> 4 nombor unik', count($p) === 4 && isset($p['0123456789'], $p['0111111111'], $p['01155551111'], $p['0199998888']));
check('telefon sama digabung: point dicampur, nama/kata laluan akaun terbaru', $p['0123456789']['points'] === 150 && $p['0123456789']['name'] === 'Ali Baru' && $p['0123456789']['hash'] === $h2 && $r['dupes'] === 1);
check('baki negatif jadi 0, kata laluan bukan bcrypt dibuang', $p['0111111111']['points'] === 0 && $p['0111111111']['hash'] === null && $r['negative'] === [3]);
check('tiada telefon / tak lengkap dilangkau (ID 4 dan 5)', $r['skipped'] === [4, 5]);
check('nombor tanpa 0 pendahuluan dibetulkan', $p['01155551111']['points'] === 7);
check('petikan dalam nama dibaca betul', $p['0199998888']['name'] === "O'Brien");
exit($failures === 0 ? 0 : 1);
