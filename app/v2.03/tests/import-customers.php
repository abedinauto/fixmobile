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
$sql2 = "INSERT INTO `customer` (`customer_id`, `tarikh`, `nama`, `alamat`, `poskod`, `bandar`, `negeri`, `hp`, `email`, `laluan`, `point`, `bday`) VALUES\n"
    . "(10, '2020-01-01 00:00:00', 'Siti', 'No 1 Jalan A', 16150, 'Kota Bharu', 'Kelantan', '0123000111', 'Siti@Example.COM', NULL, 5, '1990-05-17'),\n"
    . "(11, '2020-01-01 00:00:00', 'Lalai', '-', 0, '', '', '0123000222', 'bukan-emel', NULL, 5, '" . date('Y-m-d') . "'),\n"
    . "(12, '2020-01-01 00:00:00', 'Format lain', '', NULL, '', '', '0123000333', '', NULL, 5, '17-05-1985');\n";
$p2 = plan_customers(old_customer_rows($sql2))['plan'];
check('profil: emel huruf kecil, tarikh lahir dan alamat dibina', $p2['0123000111']['email'] === 'siti@example.com' && $p2['0123000111']['birth'] === '1990-05-17' && $p2['0123000111']['address'] === 'No 1 Jalan A, 16150, Kota Bharu, Kelantan');
check('profil: emel tak sah, tarikh lalai (hari ini) dan alamat "-" diabaikan', $p2['0123000222']['email'] === null && $p2['0123000222']['birth'] === null && $p2['0123000222']['address'] === null);
check('profil: tarikh format DD-MM-YYYY diterima', $p2['0123000333']['birth'] === '1985-05-17');
// --- kemas kini berulang dengan eksport lebih baharu (perlukan DB testing tempatan; dilangkau jika tiada config)
try { require dirname(__DIR__) . '/private/pos.php'; $db = db(); } catch (Throwable) { fwrite(STDOUT, "SKIP ujian DB import: tiada config DB testing\n"); exit($failures === 0 ? 0 : 1); }
$clean = static function () use ($db): void {
    $db->exec("DELETE FROM fm_v2_point_ledger WHERE customer_id IN (SELECT id FROM fm_v2_customers WHERE phone LIKE '0199991000%')");
    $db->exec("DELETE FROM fm_v2_customers WHERE phone LIKE '0199991000%'");
};
$clean();
try {
    $ha = '$2y$11$' . str_repeat('c', 53);
    $hb = '$2y$11$' . str_repeat('d', 53);
    $mkPlan = static fn (int $pts, string $hash): array => ['0199991000' => ['phone' => '0199991000', 'points' => $pts, 'when' => '2020-01-01', 'id' => 77, 'name' => 'ZZ Import', 'hash' => $hash, 'ids' => [77]]];
    $total = static fn (): int => (int) $db->query("SELECT COALESCE(SUM(l.points), 0) FROM fm_v2_point_ledger l JOIN fm_v2_customers c ON c.id = l.customer_id WHERE c.phone = '0199991000'")->fetchColumn();
    $r = import_customers($db, $mkPlan(100, $ha), false);
    check('dry-run: kira sahaja, tiada tulis', $r['new'] === 1 && $total() === 0);
    $r = import_customers($db, $mkPlan(100, $ha), true);
    check('import pertama: pelanggan baharu dengan baki 100', $r['new'] === 1 && $total() === 100);
    $cid = (int) $db->query("SELECT id FROM fm_v2_customers WHERE phone = '0199991000'")->fetchColumn();
    $db->prepare("INSERT INTO fm_v2_point_ledger (customer_id, kind, points, note) VALUES (?, 'earn', 200, 'sistem baharu')")->execute([$cid]);
    $r = import_customers($db, $mkPlan(100, $ha), true);
    check('eksport sama diulang: tiada perubahan, tiada penggandaan', $r['same'] === 1 && $total() === 300);
    $r = import_customers($db, $mkPlan(150, $ha), true);
    check('baki lama naik 100->150: hanya +50 ditambah, point sistem baharu kekal', $r['up'] === 1 && $r['delta'] === 50 && $total() === 350);
    $r = import_customers($db, $mkPlan(120, $ha), true);
    check('baki lama turun 150->120 (tebus di sistem lama): -30, point baharu tidak dipadam', $r['down'] === 1 && $total() === 320 && (int) $db->query("SELECT SUM(points) FROM fm_v2_point_ledger WHERE customer_id = $cid AND kind = 'earn'")->fetchColumn() === 200);
    $r = import_customers($db, $mkPlan(120, $hb), true);
    check('belum pernah log masuk sistem baharu: kata laluan lama terkini dibawa', $r['pw'] === 1 && (string) $db->query("SELECT password_hash FROM fm_v2_customers WHERE id = $cid")->fetchColumn() === $hb);
    $db->exec("UPDATE fm_v2_customers SET last_login_at = NOW() WHERE id = $cid");
    $r = import_customers($db, $mkPlan(120, $ha), true);
    $pp = $mkPlan(120, $hb); $pp['0199991000'] += ['email' => 'a@b.my', 'birth' => '1990-01-01', 'address' => 'Alamat lama'];
    // Keadaan sebenar: pelanggan sudah diimport (baki sama) tetapi emel/tarikh lahir/alamat masih kosong -> mesti diisi walaupun baki tiada perubahan.
    $db->exec("UPDATE fm_v2_customers SET email = NULL, birth_date = NULL, address = NULL WHERE id = $cid");
    $dry = import_customers($db, $pp, false);
    check('import ulang (baki sama, medan kosong): dry-run mengira medan akan diisi', $dry['same'] === 1 && $dry['fe'] === 1 && $dry['fb'] === 1 && $dry['fa'] === 1 && $db->query("SELECT email FROM fm_v2_customers WHERE id = $cid")->fetchColumn() === null);
    $res = import_customers($db, $pp, true);
    $row0 = $db->query("SELECT email, birth_date, address FROM fm_v2_customers WHERE id = $cid")->fetch();
    check('import ulang (baki sama): medan kosong diisi dan dikira, tiada baris point baharu', $res['same'] === 1 && $res['fe'] === 1 && $row0['email'] === 'a@b.my' && $row0['birth_date'] === '1990-01-01' && $row0['address'] === 'Alamat lama');
    $again = import_customers($db, $pp, true);
    check('import ulang kali ketiga: tiada medan lagi untuk diisi', $again['fe'] === 0 && $again['fb'] === 0 && $again['fa'] === 0);
    $db->prepare("UPDATE fm_v2_customers SET email = 'saya@baru.my' WHERE id = ?")->execute([$cid]);
    $pp['0199991000']['email'] = 'lain@lama.my'; $pp['0199991000']['address'] = 'Alamat lama lain';
    import_customers($db, $pp, true);
    $row = $db->query("SELECT email, birth_date, address FROM fm_v2_customers WHERE id = $cid")->fetch();
    check('import: emel/tarikh lahir/alamat hanya mengisi medan kosong, suntingan pelanggan tidak ditimpa', $row['email'] === 'saya@baru.my' && $row['birth_date'] === '1990-01-01' && $row['address'] === 'Alamat lama');
    check('sudah log masuk sistem baharu: kata laluan tidak ditimpa', $r['pw'] === 0 && (string) $db->query("SELECT password_hash FROM fm_v2_customers WHERE id = $cid")->fetchColumn() === $hb);
} finally {
    $clean();
}
exit($failures === 0 ? 0 : 1);
