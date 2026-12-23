<?php
declare(strict_types=1);
// V2.194 Laporan jualan servis: hanya invois dibayar penuh, ikut tarikh bayaran terakhir, skop cawangan. Data rekaan "ZZ Sales", dibuang semula.
ob_start();
require dirname(__DIR__) . '/private/layout.php';
$fail = 0;
function sr(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }
try { $db = db(); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; exit(0); }
$clean = static function () use ($db): void {
    $ids = "SELECT id FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ Sales%'";
    foreach (["DELETE FROM fm_v2_repair_payments WHERE repair_id IN ($ids)", "DELETE FROM fm_v2_repair_history WHERE repair_id IN ($ids)", "DELETE FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ Sales%'", "DELETE FROM fm_v2_users WHERE username LIKE 'zz_sr_%'", "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ Sales%'"] as $sql) $db->exec($sql);
};
try {
    $clean();
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES ('ZZ Sales A'),('ZZ Sales B')");
    $A = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Sales A'")->fetchColumn();
    $B = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Sales B'")->fetchColumn();
    $mk = static function (string $n, string $role, ?int $b) use ($db): array {
        $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role,branch_id) VALUES(?,?,?,?)')->execute([$n, 'x', $role, $b]);
        return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $b, 'active' => 1];
    };
    $owner = $mk('zz_sr_owner', 'owner', null); $staffA = $mk('zz_sr_a', 'staff', $A);
    $svc = new FmRepair($db);
    $ticket = static function (string $name, int $branch, int $labour) use ($svc, $db, $owner): int {
        $r = $svc->create($owner, ['customer_name' => $name, 'customer_phone' => '0123450000', 'device_brand' => 'Apple', 'device_model' => 'ZZ', 'issue' => 'x', 'estimate' => '1', 'deposit' => '0', 'deposit_method' => 'cash', 'branch_id' => (string) $branch]);
        $id = (int) $r['id']; $db->prepare('UPDATE fm_v2_repairs SET labour_sen = ? WHERE id = ?')->execute([$labour, $id]); return $id;
    };
    $pay = static function (int $id, string $type, int $sen, string $at) use ($db, $owner): void {
        $db->prepare('INSERT INTO fm_v2_repair_payments(repair_id,type,method,amount_sen,created_by,created_at) VALUES(?,?,?,?,?,?)')->execute([$id, $type, 'cash', $sen, $owner['id'], $at]);
    };
    $t1 = $ticket('ZZ Sales 1', $A, 10000); $pay($t1, 'payment', 10000, '2030-03-05 10:00:00');
    $t2 = $ticket('ZZ Sales 2', $A, 20000); $pay($t2, 'payment', 5000, '2030-03-05 11:00:00');      // belum penuh
    $t3 = $ticket('ZZ Sales 3', $B, 30000); $pay($t3, 'payment', 10000, '2030-03-02 09:00:00'); $pay($t3, 'payment', 20000, '2030-03-06 09:00:00'); // ikut bayaran terakhir
    $t4 = $ticket('ZZ Sales 4', $A, 10000); $pay($t4, 'payment', 10000, '2030-04-01 09:00:00');      // bulan lain
    $d = fm_sales_report_data($db, $owner, 2030, 3);
    sr('Management dan Stor Utama tidak dalam laporan', !preg_grep('/^(management|stor utama)$/i', array_map('trim', $d['branches'])));
    sr('hari dalam bulan', $d['days'] === 31);
    sr('tiket penuh dikira', ($d['cells'][5][$A]['sen'] ?? 0) === 10000);
    sr('tiket separa tidak dikira', ($d['cells'][5][$A]['n'] ?? 0) === 1);
    sr('ikut tarikh bayaran terakhir', ($d['cells'][6][$B]['sen'] ?? 0) === 30000 && !isset($d['cells'][2]));
    sr('bulan lain dikecualikan', !isset($d['cells'][1]));
    $s = fm_sales_report_data($db, $staffA, 2030, 3);
    sr('skop cawangan staf', isset($s['cells'][5][$A]) && !isset($s['cells'][6][$B]));
    foreach (['heat', 'rank', 'cards'] as $v) {
        $_GET = ['y' => '2030', 'm' => '3', 'v' => $v, 'b' => (string) $A]; ob_start(); fm_sales_report_page($owner, $db); $html = (string) ob_get_clean();
        sr("paparan $v dirender", str_contains($html, 'Laporan jualan servis') && str_contains($html, 'RM 100'));
    }
} finally { $clean(); }
ob_end_flush();
exit($fail ? 1 : 0);
