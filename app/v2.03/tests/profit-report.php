<?php
declare(strict_types=1);
// V2.224 Laporan untung rugi: hasil servis + Opay, kos item, perbelanjaan, claim, skop owner. Data rekaan "ZZ PL", dibuang semula.
ob_start();
require dirname(__DIR__) . '/private/layout.php';
$fail = 0;
function pl(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }
try { $db = db(); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; exit(0); }
$clean = static function () use ($db): void {
    $ids = "SELECT id FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ PL%'";
    foreach (["DELETE FROM fm_v2_repair_parts WHERE repair_id IN ($ids)", "DELETE FROM fm_v2_repair_payments WHERE repair_id IN ($ids)", "DELETE FROM fm_v2_repair_history WHERE repair_id IN ($ids)", "DELETE FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ PL%'",
        "DELETE FROM fm_v2_sale_items WHERE name LIKE 'ZZ PL%'", "DELETE FROM fm_v2_sales WHERE customer_name = 'ZZ PL'", "DELETE FROM fm_v2_expenses WHERE note = 'ZZ PL'", "DELETE FROM fm_v2_claims WHERE reason = 'ZZ PL'",
        "DELETE FROM fm_v2_parts WHERE item_id IN (SELECT id FROM fm_v2_items WHERE sku LIKE 'ZZPL-%')", "DELETE FROM fm_v2_items WHERE sku LIKE 'ZZPL-%'",
        "DELETE FROM fm_v2_users WHERE username LIKE 'zz_pl_%'", "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ PL%'", "DELETE FROM fm_v2_settings WHERE name = 'profit_target'"] as $sql) $db->exec($sql);
};
try {
    $clean();
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES ('ZZ PL A'),('ZZ PL B')");
    $A = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ PL A'")->fetchColumn();
    $B = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ PL B'")->fetchColumn();
    $mk = static function (string $n, string $role, ?int $b) use ($db): array {
        $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role,branch_id) VALUES(?,?,?,?)')->execute([$n, 'x', $role, $b]);
        return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $b, 'active' => 1];
    };
    $owner = $mk('zz_pl_owner', 'owner', null); $admin = $mk('zz_pl_admin', 'admin', $A); $staffA = $mk('zz_pl_a', 'staff', $A);
    $db->exec("INSERT INTO fm_v2_items (sku, name, category, cost_sen, price_sen) VALUES ('ZZPL-1', 'ZZ PL Skrin', 'part', 4000, 9000)");
    $item = (int) $db->query("SELECT id FROM fm_v2_items WHERE sku = 'ZZPL-1'")->fetchColumn();
    $db->prepare('INSERT INTO fm_v2_parts (branch_id, item_id, qty) VALUES (?, ?, 10)')->execute([$A, $item]);
    $part = (int) $db->lastInsertId();
    $svc = new FmRepair($db);
    $ticket = static function (string $name, int $branch, int $labour) use ($svc, $db, $owner): int {
        $r = $svc->create($owner, ['customer_name' => $name, 'customer_phone' => '0123450000', 'device_brand' => 'Apple', 'device_model' => 'ZZ', 'issue' => 'x', 'estimate' => '1', 'deposit' => '0', 'deposit_method' => 'cash', 'branch_id' => (string) $branch]);
        $id = (int) $r['id']; $db->prepare('UPDATE fm_v2_repairs SET labour_sen = ? WHERE id = ?')->execute([$labour, $id]); return $id;
    };
    $pay = static function (int $id, int $sen, string $at) use ($db, $owner): void {
        $db->prepare("INSERT INTO fm_v2_repair_payments(repair_id,type,method,amount_sen,created_by,created_at) VALUES(?,'payment','cash',?,?,?)")->execute([$id, $sen, $owner['id'], $at]);
    };
    $t1 = $ticket('ZZ PL 1', $A, 10000); $pay($t1, 10000, '2030-03-05 10:00:00');
    $db->prepare('INSERT INTO fm_v2_repair_parts(repair_id, part_id, qty, unit_price_sen, added_by) VALUES (?, ?, 2, 9000, ?)')->execute([$t1, $part, $owner['id']]);
    $db->prepare('UPDATE fm_v2_repairs SET labour_sen = 0 WHERE id = ?')->execute([$t1]);   // jumlah = 2 x 90 = 18000
    $db->prepare('DELETE FROM fm_v2_repair_payments WHERE repair_id = ?')->execute([$t1]); $pay($t1, 18000, '2030-03-05 10:00:00');
    $t2 = $ticket('ZZ PL 2', $B, 20000); $pay($t2, 5000, '2030-03-05 11:00:00');   // separa: tidak dikira
    $t3 = $ticket('ZZ PL 3', $B, 30000); $pay($t3, 30000, '2030-04-02 09:00:00'); // bulan lain
    $sale = static function (int $branch, string $at, string $status, array $lines) use ($db, $owner, $part): void {
        $db->prepare("INSERT INTO fm_v2_sales (branch_id, customer_name, subtotal_sen, total_sen, status, created_by, created_at) VALUES (?, 'ZZ PL', 0, 0, ?, ?, ?)")->execute([$branch, $status, $owner['id'], $at]);
        $id = (int) $db->lastInsertId();
        foreach ($lines as [$n, $qty, $price, $cost, $ref]) $db->prepare('INSERT INTO fm_v2_sale_items (sale_id, part_id, name, qty, unit_price_sen, unit_cost_sen, refunded_qty) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([$id, $part, $n, $qty, $price, $cost, $ref]);
    };
    $sale($A, '2030-03-07 10:00:00', 'paid', [['ZZ PL Casing', 3, 2000, 500, 1]]);   // bersih 2 unit: hasil 4000, kos 1000
    $sale($B, '2030-03-07 10:00:00', 'refunded', [['ZZ PL Casing', 1, 9900, 500, 0]]); // refunded: tidak dikira
    $exp = static function (int $b, string $kind, string $cat, int $sen, string $st) use ($db, $owner): void {
        $db->prepare("INSERT INTO fm_v2_expenses (kind, branch_id, exp_date, category, amount_sen, status, note, created_by) VALUES (?, ?, '2030-03-10', ?, ?, ?, 'ZZ PL', ?)")->execute([$kind, $b, $cat, $sen, $st, $owner['id']]);
    };
    $exp($A, 'expense', 'Utiliti', 3000, 'paid'); $exp($A, 'expense', 'Utiliti', 999, 'unpaid'); $exp($A, 'purchase', 'Spare part', 7777, 'paid');
    $db->prepare("INSERT INTO fm_v2_claims (user_id, category, claim_date, amount_sen, reason, status) VALUES (?, 'petrol', '2030-03-11', 1500, 'ZZ PL', 'approved'), (?, 'petrol', '2030-03-11', 888, 'ZZ PL', 'pending')")->execute([$staffA['id'], $staffA['id']]);
    $d = fm_profit_report_data($db, 2030, 3); $a = fm_profit_sum($d['rows'], [$A]); $b = fm_profit_sum($d['rows'], [$B]);
    pl('servis dibayar penuh dikira', $a['svc'] === 18000 && $a['svc_n'] === 1);
    pl('tiket separa dan bulan lain tidak dikira', $b['svc'] === 0);
    pl('kos alat ganti 2 x 40', $a['svc_cost'] === 8000);
    pl('Opay tolak refund', $a['opay'] === 4000 && $a['opay_n'] === 2 && $a['opay_cost'] === 1000);
    pl('jualan refunded tidak dikira', $b['opay'] === 0);
    pl('perbelanjaan dibayar sahaja, bukan pembelian', $a['exp'] === 3000);
    pl('claim diluluskan sahaja', $a['claim'] === 1500);
    pl('untung kasar', $a['gross'] === 22000 - 9000);
    pl('untung bersih', $a['net'] === 13000 - 4500 - $a['wage'] - $a['comm'] - $a['er']);
    pl('kategori perbelanjaan', ($d['cats']['Utiliti'] ?? 0) >= 3000);
    $all = fm_profit_sum($d['rows']);
    pl('jumlah semua cawangan termasuk cawangan ini', $all['svc'] >= 18000 && $all['rev'] === $all['svc'] + $all['opay']);
    pl('tiada nota ralat data', $d['notes'] === []);
    pl('sasaran belum ada = 0', fm_profit_target($db) === 0);
    $db->exec("INSERT INTO fm_v2_settings (name, value) VALUES ('profit_target', '8000000')");
    pl('sasaran dibaca', fm_profit_target($db) === 8000000);
    foreach (['pnl', 'br', 'goal'] as $v) {
        $_GET = ['y' => '2030', 'm' => '3', 'v' => $v, 'b' => $v === 'pnl' ? (string) $A : '0']; ob_start(); fm_profit_report_page($owner, $db); $html = (string) ob_get_clean();
        pl("paparan $v dijana", str_contains($html, 'Laporan untung rugi'));
    }
    $_GET = ['y' => '2030', 'm' => '3', 'v' => 'pnl', 'b' => (string) $A]; ob_start(); fm_profit_report_page($owner, $db); $html = (string) ob_get_clean();
    pl('penyata papar angka cawangan', str_contains($html, 'RM 220') && str_contains($html, '(RM 80)'));
    ob_start(); fm_profit_report_page($admin, $db); $h2 = (string) ob_get_clean();
    pl('admin tidak boleh lihat', str_contains($h2, 'owner sahaja') && !str_contains($h2, 'Untung bersih'));
    $dash = (string) file_get_contents(dirname(__DIR__) . '/public/dashboard.php');
    pl('dashboard.php menyambung r=profit ke laporan', str_contains($dash, "=== 'profit') fm_profit_report_page("));
} finally { $clean(); }
echo $fail === 0 ? "OK\n" : "GAGAL: $fail\n";
exit($fail === 0 ? 0 : 1);
