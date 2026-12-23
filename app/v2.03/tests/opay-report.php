<?php
declare(strict_types=1);
// V2.201 Laporan jualan Opay: jualan paid ikut tarikh jualan, item bersih tolak refund, hydrogel diasingkan, skop cawangan. Data rekaan "ZZ Opay", dibuang semula.
ob_start();
require dirname(__DIR__) . '/private/layout.php';
$fail = 0;
function op(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }
try { $db = db(); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; exit(0); }
$clean = static function () use ($db): void {
    foreach (["DELETE FROM fm_v2_sale_items WHERE name LIKE 'ZZ Opay%'", "DELETE FROM fm_v2_sales WHERE customer_name = 'ZZ Opay'", "DELETE FROM fm_v2_parts WHERE item_id IN (SELECT id FROM fm_v2_items WHERE sku LIKE 'ZZOP-%')", "DELETE FROM fm_v2_items WHERE sku LIKE 'ZZOP-%'", "DELETE FROM fm_v2_users WHERE username LIKE 'zz_op_%'", "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ Opay%'"] as $sql) $db->exec($sql);
};
try {
    $clean();
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES ('ZZ Opay A'),('ZZ Opay B')");
    $A = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Opay A'")->fetchColumn();
    $B = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Opay B'")->fetchColumn();
    $mk = static function (string $n, string $role, ?int $b) use ($db): array {
        $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role,branch_id) VALUES(?,?,?,?)')->execute([$n, 'x', $role, $b]);
        return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $b, 'active' => 1];
    };
    $owner = $mk('zz_op_owner', 'owner', null); $staffA = $mk('zz_op_a', 'staff', $A);
    $db->exec("INSERT INTO fm_v2_items (sku, name, category, cost_sen, price_sen) VALUES ('ZZOP-1', 'ZZ Opay Item', 'accessory', 100, 1000)");
    $item = (int) $db->query("SELECT id FROM fm_v2_items WHERE sku = 'ZZOP-1'")->fetchColumn();
    $db->prepare('INSERT INTO fm_v2_parts (branch_id, item_id, qty) VALUES (?, ?, 10)')->execute([$A, $item]);
    $part = (int) $db->lastInsertId();
    $sale = static function (int $branch, string $at, string $status, array $lines) use ($db, $owner, $part): void {
        $db->prepare("INSERT INTO fm_v2_sales (branch_id, customer_name, subtotal_sen, total_sen, status, created_by, created_at) VALUES (?, 'ZZ Opay', 0, 0, ?, ?, ?)")->execute([$branch, $status, $owner['id'], $at]);
        $id = (int) $db->lastInsertId();
        foreach ($lines as [$n, $qty, $price, $ref]) $db->prepare('INSERT INTO fm_v2_sale_items (sale_id, part_id, name, qty, unit_price_sen, refunded_qty) VALUES (?, ?, ?, ?, ?, ?)')->execute([$id, $part, $n, $qty, $price, $ref]);
    };
    $sale($A, '2030-03-05 10:00:00', 'paid', [['ZZ Opay Casing', 2, 2500, 0], ['ZZ Opay Hydrogel iPhone', 3, 1000, 0]]);
    $sale($A, '2030-03-05 15:00:00', 'paid', [['ZZ Opay Charger', 1, 4000, 1]]);   // refund penuh item: 0
    $sale($A, '2030-03-06 10:00:00', 'refunded', [['ZZ Opay Casing', 1, 9900, 1]]);  // status refunded: tidak dikira
    $sale($B, '2030-03-05 09:00:00', 'paid', [['ZZ Opay HYDROGEL', 1, 1500, 0]]);
    $sale($A, '2030-04-01 09:00:00', 'paid', [['ZZ Opay Casing', 1, 3000, 0]]);      // bulan lain
    $d = fm_opay_report_data($db, $owner, 2030, 3);
    op('Management dan Stor Utama tidak dalam laporan', !preg_grep('/^(management|stor utama)$/i', array_map('trim', $d['branches'])));
    op('hari dalam bulan', $d['days'] === 31);
    op('lain-lain dikira (2 x 25)', ($d['cells'][5][$A]['o'] ?? -1) === 5000);
    op('hydrogel diasingkan (3 x 10)', ($d['cells'][5][$A]['h'] ?? -1) === 3000);
    op('item direfund tidak dikira', ($d['cells'][5][$A]['o'] ?? 0) === 5000);
    op('jualan status refunded tidak dikira', !isset($d['cells'][6]));
    op('hydrogel tidak peka huruf besar, cawangan B', ($d['cells'][5][$B]['h'] ?? 0) === 1500);
    op('bulan lain dikecualikan', !isset($d['cells'][1]));
    $s = fm_opay_report_data($db, $staffA, 2030, 3);
    op('skop cawangan staf', isset($s['cells'][5][$A]) && !isset($s['cells'][5][$B]));
    foreach (['day', 'cards', 'trend', 'rank'] as $v) foreach (['', 'hydro', 'lain'] as $k) foreach ([0, $A] as $b) {
        $_GET = ['y' => '2030', 'm' => '3', 'v' => $v, 'k' => $k, 'b' => (string) $b]; ob_start(); fm_opay_report_page($owner, $db); $html = (string) ob_get_clean();
        op("paparan $v k=$k b=$b dirender", str_contains($html, 'Laporan jualan Opay') && str_contains($html, 'ZZ Opay A'));
    }
    $_GET = ['y' => '2030', 'm' => '3', 'v' => 'day']; ob_start(); fm_opay_report_page($owner, $db); $html = (string) ob_get_clean();
    op('jumlah bulan RM 95 (50+30+15, tolak refund)', str_contains($html, 'RM 95'));
} finally { $clean(); }
exit($fail ? 1 : 0);
