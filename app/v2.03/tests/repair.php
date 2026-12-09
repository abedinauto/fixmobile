<?php
declare(strict_types=1);
// Repair, stok dan bayaran. Ujian kebenaran tanpa DB; ujian penuh hanya pada DB TESTING
// (perlu private/config.local.json). Data rekaan "ZZ" dicipta dan dibuang semula.
ob_start();
require dirname(__DIR__) . '/private/repair.php';
$failures = 0;
function check(string $name, bool $cond): void { global $failures; fwrite(STDOUT, ($cond ? 'PASS ' : 'FAIL ') . $name . "\n"); $failures += $cond ? 0 : 1; }
$owner = ['id' => 1, 'role' => 'owner', 'branch_id' => null, 'active' => 1];
check('owner semua kebenaran', fm_can($owner, 'parts.manage') && fm_can($owner, 'payment.refund'));
check('akaun tidak aktif tiada kebenaran', !fm_can(['role' => 'owner', 'active' => 0], 'repair.view'));
check('peranan tidak dikenali ditolak', !fm_can(['role' => 'x', 'active' => 1], 'repair.view'));
check('staff tidak boleh batal/refund/urus stok', !fm_can(['role' => 'staff', 'active' => 1], 'repair.cancel') && !fm_can(['role' => 'staff', 'active' => 1], 'payment.refund') && !fm_can(['role' => 'staff', 'active' => 1], 'parts.manage'));
check('parseMoney', FmRepair::parseMoney('150.5') === 15050 && FmRepair::parseMoney('-5') === null);
try { $db = db(); } catch (RuntimeException $ex) { fwrite(STDOUT, "SKIP integrasi Repair: tiada config DB testing\n"); exit($failures === 0 ? 0 : 1); }
$cleanup = static function () use ($db): void {
    $br = 'SELECT id FROM fm_v2_branches WHERE name LIKE \'ZZ Ujian%\'';
    $rp = "SELECT id FROM fm_v2_repairs WHERE branch_id IN ($br)";
    foreach (["DELETE FROM fm_v2_part_movements WHERE part_id IN (SELECT id FROM fm_v2_parts WHERE branch_id IN ($br))",
              "DELETE FROM fm_v2_repair_payments WHERE repair_id IN ($rp)", "DELETE FROM fm_v2_repair_parts WHERE repair_id IN ($rp)",
              "DELETE FROM fm_v2_repair_history WHERE repair_id IN ($rp)", "DELETE FROM fm_v2_repairs WHERE branch_id IN ($br)",
              "DELETE FROM fm_v2_parts WHERE branch_id IN ($br)", "DELETE FROM fm_v2_users WHERE username LIKE 'zz\\_rep\\_%'",
              "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ Ujian%'"] as $sql) $db->exec($sql);
};
$cleanup();
try {
$db->exec("INSERT INTO fm_v2_branches (name) VALUES ('ZZ Ujian A'), ('ZZ Ujian B')");
$B1 = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Ujian A'")->fetchColumn();
$B2 = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Ujian B'")->fetchColumn();
$mk = static function (string $name, string $role, ?int $branch) use ($db): array {
    $db->prepare('INSERT INTO fm_v2_users (username, password_hash, role, branch_id) VALUES (?, ?, ?, ?)')->execute([$name, 'x', $role, $branch]);
    return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $branch, 'active' => 1];
};
$admin = $mk('zz_rep_owner', 'owner', null);
$a = $mk('zz_rep_staffa', 'staff', $B1);
$b = $mk('zz_rep_staffb', 'staff', $B2);
$none = $mk('zz_rep_none', 'staff', null);
$mgr = $mk('zz_rep_admina', 'admin', $B1);
$weird = ['id' => $a['id'], 'role' => 'unknown', 'branch_id' => $B1, 'active' => 1];
$svc = new FmRepair($db);
$psvc = new FmParts($db);
$forbidden = static function (callable $fn): bool { try { $fn(); return false; } catch (FmForbidden) { return true; } };
$valid = ['customer_name' => 'ZZ Ahmad', 'customer_phone' => '012-345 6789', 'device_brand' => 'Samsung', 'device_model' => 'A54', 'serial_imei' => '356789012345678', 'issue' => 'Skrin pecah', 'estimate' => '350', 'deposit' => '50.50', 'deposit_method' => 'cash', 'branch_id' => (string) $B2];

// Kebenaran
check('peranan tidak dikenali: tiada kebenaran', !fm_can($weird, 'repair.view') && $forbidden(fn () => $svc->list($weird)));
check('staff tidak boleh batal / refund / urus stok', !fm_can($a, 'repair.cancel') && !fm_can($a, 'payment.refund') && !fm_can($a, 'parts.manage'));
check('manager boleh batal / refund / urus stok', fm_can($mgr, 'repair.cancel') && fm_can($mgr, 'payment.refund') && fm_can($mgr, 'parts.manage'));

check('parseMoney', FmRepair::parseMoney('150.5') === 15050 && FmRepair::parseMoney('1,200.99') === 120099 && FmRepair::parseMoney('-5') === null && FmRepair::parseMoney('1.234') === null);
$r = $svc->create($a, $valid);
check('staff cipta tiket', $r['ok'] === true);
$idA = $r['id'];
$t = $svc->find($a, $idA);
check('staff tidak boleh pilih cawangan lain', (int) $t['branch_id'] === $B1);
check('nombor tiket dijana', (bool) preg_match('/^R\d{2}-0+' . $idA . '$/', (string) $t['ticket_no']));
check('telefon dinormalkan', $t['customer_phone'] === '0123456789');
check('deposit direkod sebagai bayaran', count($svc->payments($idA)) === 1 && $svc->summary($idA)['paid_sen'] === 5050);
$r = $svc->create($admin, $valid);
check('admin cipta di cawangan dipilih', $r['ok'] && (int) $svc->find($admin, $r['id'])['branch_id'] === $B2);
$idB = $r['id'];
check('pengguna tanpa cawangan tidak boleh cipta', $svc->create($none, $valid)['ok'] === false);
$bad = $svc->create($a, ['customer_phone' => 'abc', 'estimate' => '10', 'deposit' => '20']);
check('validasi ralat', !$bad['ok'] && isset($bad['errors']['customer_name'], $bad['errors']['customer_phone'], $bad['errors']['deposit'], $bad['errors']['issue']));

check('skop: staff A tidak nampak tiket B', $svc->find($a, $idB) === null && count($svc->list($a)) === 1);
check('skop: staff B nampak tiket B sahaja', $svc->find($b, $idA) === null && count($svc->list($b)) === 1);
check('skop: owner nampak semua cawangan', count(array_filter($svc->list($admin), fn ($r) => in_array((int) $r['branch_id'], [$B1, $B2], true))) === 2);
check('skop: tanpa cawangan nampak kosong', $svc->list($none) === []);
check('carian', count($svc->list($admin, null, 'ZZ Ahmad')) === 2 && $svc->list($admin, null, '%ZZ') === []);

// Stok alat ganti
check('staff tidak boleh tambah alat ganti', $forbidden(fn () => $psvc->create($a, ['sku' => 'X1', 'name' => 'X'])));
$p1 = $psvc->create($mgr, ['sku' => 'lcd-a54', 'name' => 'LCD A54', 'cost' => '120', 'price' => '200', 'qty' => '3']);
check('manager tambah alat ganti', $p1['ok'] === true);
$p2 = $psvc->create($admin, ['sku' => 'BAT-B', 'name' => 'Bateri B', 'price' => '80', 'qty' => '5', 'branch_id' => (string) $B2]);
check('SKU pendua ditolak', $psvc->create($mgr, ['sku' => 'LCD-A54', 'name' => 'x'])['ok'] === false);
check('skop stok: staff A nampak stok A sahaja', count($psvc->list($a)) === 1 && count(array_filter($psvc->list($admin), fn ($p) => in_array((int) $p['branch_id'], [$B1, $B2], true))) === 2);
check('alat ganti cawangan lain ditolak', $svc->addPart($a, $idA, $p2['id'], 1)['ok'] === false);
check('tambah alat ganti ke tiket', $svc->addPart($a, $idA, $p1['id'], 2)['ok']);
$qty = static fn (int $id): int => (int) $db->query("SELECT qty FROM fm_v2_parts WHERE id = {$id}")->fetchColumn();
check('stok ditolak', $qty($p1['id']) === 1);
check('stok tidak cukup ditolak', $svc->addPart($a, $idA, $p1['id'], 2)['ok'] === false && $qty($p1['id']) === 1);
check('jumlah alat ganti', $svc->summary($idA)['parts_sen'] === 40000);
$rpId = (int) $svc->parts($idA)[0]['id'];
check('staff lain tidak boleh buang alat ganti (IDOR)', $svc->removePart($b, $idA, $rpId)['ok'] === false && $qty($p1['id']) === 1);
check('pelarasan tolak perlu sebab', $psvc->adjust($mgr, $p1['id'], -1, '')['ok'] === false);
check('pelarasan tidak boleh negatif', $psvc->adjust($mgr, $p1['id'], -5, 'rosak')['ok'] === false);
check('stok masuk', $psvc->adjust($mgr, $p1['id'], 4, '')['ok'] && $qty($p1['id']) === 5);
check('manager A tidak boleh laras stok B', $psvc->adjust($mgr, $p2['id'], 1, '')['ok'] === false);

// Caj dan bayaran
check('caj upah', $svc->setLabour($a, $idA, '50')['ok'] && $svc->summary($idA)['total_sen'] === 45000);
check('baki dikira', $svc->summary($idA)['balance_sen'] === 45000 - 5050);
check('bayaran melebihi baki ditolak', $svc->addPayment($a, $idA, 'payment', 'cash', '500')['ok'] === false);
check('kaedah tidak sah ditolak', $svc->addPayment($a, $idA, 'payment', 'bitcoin', '10')['ok'] === false);
check('staff tidak boleh refund', $forbidden(fn () => $svc->addPayment($a, $idA, 'refund', 'cash', '10', '', 'x')));
check('staff lain tidak boleh bayar (IDOR)', $svc->addPayment($b, $idA, 'payment', 'cash', '10')['ok'] === false);

// Status
check('staff lain tidak boleh tukar status (IDOR)', $svc->changeStatus($b, $idA, 'diagnosing')['ok'] === false);
check('lompat status ditolak', $svc->changeStatus($a, $idA, 'collected')['ok'] === false);
check('status sah diterima', $svc->changeStatus($a, $idA, 'diagnosing')['ok'] && $svc->changeStatus($a, $idA, 'repairing')['ok'] && $svc->changeStatus($a, $idA, 'ready', 'Siap')['ok']);
check('tidak boleh ambil jika ada baki', $svc->changeStatus($a, $idA, 'collected')['ok'] === false);
check('bayar baki', $svc->addPayment($a, $idA, 'payment', 'ewallet', '399.50', 'TNG123')['ok'] && $svc->summary($idA)['balance_sen'] === 0);
check('ambil selepas jelas', $svc->changeStatus($a, $idA, 'collected')['ok']);
check('tiket ditutup: tiada perubahan alat ganti / upah', $svc->addPart($a, $idA, $p1['id'], 1)['ok'] === false && $svc->setLabour($a, $idA, '1')['ok'] === false);

check('staff tidak boleh batal', $forbidden(fn () => $svc->changeStatus($b, $idB, 'cancelled', 'x')));
$idC = $svc->create($a, $valid)['id'];
$svc->addPart($a, $idC, $p1['id'], 2);
check('batal perlu sebab', $svc->changeStatus($mgr, $idC, 'cancelled')['ok'] === false);
check('batal pulangkan stok', $svc->changeStatus($mgr, $idC, 'cancelled', 'Pelanggan tarik balik')['ok'] && $qty($p1['id']) === 5 && $svc->parts($idC) === []);
check('baki negatif selepas batal (perlu refund)', $svc->summary($idC)['balance_sen'] === -5050);
check('tiada bayaran pada tiket batal', $svc->addPayment($a, $idC, 'payment', 'cash', '1')['ok'] === false);
check('refund perlu sebab', $svc->addPayment($mgr, $idC, 'refund', 'cash', '50.50')['ok'] === false);
check('refund melebihi dibayar ditolak', $svc->addPayment($mgr, $idC, 'refund', 'cash', '60', '', 'x')['ok'] === false);
check('manager refund', $svc->addPayment($mgr, $idC, 'refund', 'cash', '50.50', '', 'Batal')['ok'] && $svc->summary($idC)['balance_sen'] === 0);
check('status muktamad tidak boleh diubah', $svc->changeStatus($admin, $idC, 'received')['ok'] === false);
check('pergerakan stok direkod', (int) $db->query('SELECT COUNT(*) FROM fm_v2_part_movements m JOIN fm_v2_parts p ON p.id = m.part_id WHERE p.branch_id IN (' . $B1 . ',' . $B2 . ')')->fetchColumn() === 6);

} finally {
    $cleanup();
}
fwrite(STDOUT, $failures === 0 ? "Semua lulus\n" : "$failures gagal\n");
exit($failures === 0 ? 0 : 1);
