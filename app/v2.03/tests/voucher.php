<?php
declare(strict_types=1);
// V2.37 Voucher RM10: satu baris bayaran kaedah 'voucher', sekali setiap tiket, tidak melebihi baki, ikut skop cawangan. Data rekaan "ZZ Vou", dibuang semula.
ob_start();
require dirname(__DIR__) . '/private/repair.php';
$fail = 0;
function vc(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }
try { $db = db(); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; exit(0); }
$clean = static function () use ($db): void {
    $ids = "SELECT id FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ Vou%'";
    foreach (["DELETE FROM fm_v2_repair_payments WHERE repair_id IN ($ids)", "DELETE FROM fm_v2_repair_history WHERE repair_id IN ($ids)",
              "DELETE FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ Vou%'", "DELETE FROM fm_v2_users WHERE username LIKE 'zz_vo_%'",
              "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ Vou%'"] as $sql) $db->exec($sql);
};
try {
    $clean();
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES ('ZZ Vou A'),('ZZ Vou B')");
    $A = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Vou A'")->fetchColumn();
    $B = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Vou B'")->fetchColumn();
    $mk = static function (string $n, string $role, ?int $b) use ($db): array {
        $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role,branch_id) VALUES(?,?,?,?)')->execute([$n, 'x', $role, $b]);
        return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $b, 'active' => 1];
    };
    $owner = $mk('zz_vo_owner', 'owner', null); $staffB = $mk('zz_vo_b', 'staff', $B); $staffA = $mk('zz_vo_a', 'staff', $A);
    $svc = new FmRepair($db);
    $ticket = static function (string $name, int $labour) use ($svc, $db, $owner, $A): int {
        $r = $svc->create($owner, ['customer_name' => $name, 'customer_phone' => '0123450000', 'device_brand' => 'Apple', 'device_model' => 'ZZ', 'issue' => 'x', 'estimate' => '1', 'deposit' => '0', 'deposit_method' => 'cash', 'branch_id' => (string) $A]);
        $db->prepare('UPDATE fm_v2_repairs SET labour_sen = ? WHERE id = ?')->execute([$labour, (int) $r['id']]);
        return (int) $r['id'];
    };
    $t = $ticket('ZZ Vou Satu', 5000);
    $r = $svc->applyVoucher($staffA, $t);
    $sum = $svc->summary($t);
    vc('voucher tolak RM10 daripada baki', $r['ok'] && $r['applied'] === true && $sum['balance_sen'] === 4000 && $sum['paid_sen'] === 1000);
    $pay = $svc->payments($t);
    vc('direkod sebagai bayaran kaedah voucher', count($pay) === 1 && $pay[0]['method'] === 'voucher' && $pay[0]['type'] === 'payment' && (int) $pay[0]['amount_sen'] === 1000);
    vc('label paparan', FmRepair::methodLabel('voucher') === 'Voucher RM 10');
    $r2 = $svc->applyVoucher($staffA, $t);
    vc('kali kedua tidak menambah (idempotent)', $r2['ok'] && $r2['applied'] === false && $svc->summary($t)['balance_sen'] === 4000);
    $x = $svc->addPayment($staffA, $t, 'payment', 'voucher', '10.00');
    vc('voucher tidak boleh dipilih sebagai kaedah biasa', !$x['ok']);
    $t2 = $ticket('ZZ Vou Kecil', 500);
    $svc->applyVoucher($staffA, $t2);
    vc('baki kurang RM10: voucher hanya sebanyak baki', $svc->summary($t2)['balance_sen'] === 0 && (int) $svc->payments($t2)[0]['amount_sen'] === 500);
    vc('baki sifar: voucher kali lain tidak mencipta bayaran', count($svc->payments($t2)) === 1);
    $t3 = $ticket('ZZ Vou Kosong', 0);
    vc('tiada baki: ditolak', !$svc->applyVoucher($staffA, $t3)['ok']);
    $t4 = $ticket('ZZ Vou Cawangan', 5000);
    $b = $svc->applyVoucher($staffB, $t4);
    vc('staf cawangan lain tidak boleh guna', !$b['ok'] && $svc->summary($t4)['paid_sen'] === 0);
    $db->prepare("UPDATE fm_v2_repairs SET status = 'cancelled' WHERE id = ?")->execute([$t4]);
    vc('tiket dibatalkan ditolak', !$svc->applyVoucher($staffA, $t4)['ok']);
    $t5 = $ticket('ZZ Vou Selesai', 5000);
    $db->prepare("UPDATE fm_v2_repairs SET status = 'ready' WHERE id = ?")->execute([$t5]);
    $svc->applyVoucher($staffA, $t5);
    $s = $svc->settle($staffA, $t5, 'cash');
    $sum5 = $svc->summary($t5);
    vc('voucher + bayar baki + serah: baki 0, status collected', $s['ok'] && $sum5['balance_sen'] === 0 && $sum5['paid_sen'] === 5000 && ($svc->find($owner, $t5)['status'] ?? '') === 'collected');
} finally {
    $clean();
}
echo $fail === 0 ? "OK\n" : "$fail GAGAL\n";
exit($fail === 0 ? 0 : 1);
