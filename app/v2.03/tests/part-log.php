<?php
declare(strict_types=1);
// V2.55 Senarai tukar part. Data rekaan "ZZ Plog", dibuang semula.
ob_start();
require dirname(__DIR__) . '/private/repair.php';
require_once dirname(__DIR__) . '/private/repair-pages.php';
$fail = 0;
function tc(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }
try { $db = db(); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; exit(0); }
$clean = static function () use ($db): void {
    $br = "SELECT id FROM fm_v2_branches WHERE name LIKE 'ZZ Plog%'";
    foreach (["DELETE FROM fm_v2_repair_parts WHERE repair_id IN (SELECT id FROM fm_v2_repairs WHERE branch_id IN ($br))", "DELETE FROM fm_v2_repairs WHERE branch_id IN ($br)",
              "DELETE FROM fm_v2_parts WHERE branch_id IN ($br)", "DELETE FROM fm_v2_items WHERE sku LIKE 'ZZ-PL%'",
              "DELETE FROM fm_v2_users WHERE username LIKE 'zz_pl_%'", "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ Plog%'"] as $sql) $db->exec($sql);
};
try {
    $clean();
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES ('ZZ Plog A'),('ZZ Plog B')");
    $id = static fn (string $n): int => (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = '$n'")->fetchColumn();
    $A = $id('ZZ Plog A'); $B = $id('ZZ Plog B');
    $mk = static function (string $n, string $role, ?int $b) use ($db): array {
        $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role,branch_id) VALUES(?,?,?,?)')->execute([$n, 'x', $role, $b]);
        return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $b, 'active' => 1];
    };
    $owner = $mk('zz_pl_owner', 'owner', null); $staffA = $mk('zz_pl_sa', 'staff', $A); $staffB = $mk('zz_pl_sb', 'staff', $B);
    $db->prepare('INSERT INTO fm_v2_items(sku,barcode,name,cost_sen,price_sen,warranty_months) VALUES(?,?,?,1500,3000,12)')->execute(['ZZ-PL-1', 'ZZPL0001', 'ZZ Plog LCD']);
    $item = (int) $db->lastInsertId();
    $part = static function (int $b) use ($db, $item): int { $db->prepare('INSERT INTO fm_v2_parts(branch_id,item_id,qty) VALUES(?,?,7)')->execute([$b, $item]); return (int) $db->lastInsertId(); };
    $pA = $part($A); $pB = $part($B);
    $rep = static function (int $b, string $no, ?string $collected, ?int $tech) use ($db, $owner): int {
        $db->prepare("INSERT INTO fm_v2_repairs (ticket_no, branch_id, customer_name, customer_phone, device_brand, device_model, issue, status, created_by, assigned_to, collected_at) VALUES (?,?,'ZZ Cust','0123456789','X','Y','rosak','in_progress',?,?,?)")->execute([$no, $b, $owner['id'], $tech, $collected]);
        return (int) $db->lastInsertId();
    };
    $r1 = $rep($A, 'ZZPL-A1', null, $staffA['id']); $r2 = $rep($B, 'ZZPL-B1', null, null);
    $line = static function (int $r, int $p, ?int $w, string $at) use ($db, $owner): void {
        $db->prepare('INSERT INTO fm_v2_repair_parts (repair_id, part_id, qty, unit_price_sen, added_by, added_at, warranty_months) VALUES (?,?,2,3000,?,?,?)')->execute([$r, $p, $owner['id'], $at, $w]);
    };
    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
    $line($r1, $pA, null, $today . ' 10:00:00'); $line($r2, $pB, 0, $today . ' 11:00:00'); $line($r1, $pA, 99, '2020-01-02 09:00:00');
    $svc = new FmRepair($db);
    $o = $svc->partChanges($owner, ['date' => $today, 'q' => 'ZZPL']);
    tc('owner nampak 2 baris hari ini (semua cawangan)', $o['total'] === 2 && count($o['rows']) === 2);
    $byNo = []; foreach ($o['rows'] as $r) $byNo[$r['ticket_no']] = $r;
    tc('barcode, stok semasa, juruteknik, harga', ($byNo['ZZPL-A1']['code'] ?? '') === 'ZZPL0001' && (int) $byNo['ZZPL-A1']['stock'] === 7 && ($byNo['ZZPL-A1']['tech_name'] ?? '') === 'zz_pl_sa' && (int) $byNo['ZZPL-A1']['unit_price_sen'] === 3000);
    tc('waranti: item 12 bulan belum diambil = wait; 0 = none', $byNo['ZZPL-A1']['warranty_state'] === 'wait' && $byNo['ZZPL-B1']['warranty_state'] === 'none');
    $db->exec("UPDATE fm_v2_repairs SET collected_at = NOW() WHERE id = $r1");
    tc('waranti aktif selepas diambil', $svc->partChanges($owner, ['date' => $today, 'q' => 'ZZPL-A1'])['rows'][0]['warranty_state'] === 'active');
    $db->exec("UPDATE fm_v2_repairs SET collected_at = '2020-01-01 00:00:00' WHERE id = $r1");
    tc('waranti tamat jika lepas tempoh', $svc->partChanges($owner, ['date' => $today, 'q' => 'ZZPL-A1'])['rows'][0]['warranty_state'] === 'ended');
    $s = $svc->partChanges($staffA, ['date' => $today, 'q' => 'ZZPL']);
    tc('staf cawangan sendiri sahaja', $s['total'] === 1 && $s['rows'][0]['ticket_no'] === 'ZZPL-A1');
    tc('kos hanya untuk parts.manage', $o['cost'] === true && isset($o['rows'][0]['cost_sen']) && $s['cost'] === false && !isset($s['rows'][0]['cost_sen']));
    tc('hari lain: tarikh 2020-01-02 satu baris; carian barcode & item', $svc->partChanges($owner, ['date' => '2020-01-02', 'q' => 'ZZPL0001'])['total'] === 1 && $svc->partChanges($owner, ['date' => $today, 'q' => 'ZZ Plog LCD'])['total'] === 2 && $svc->partChanges($owner, ['date' => $today, 'q' => 'tiada-zz'])['total'] === 0);
    tc('tarikh tidak sah jatuh ke hari ini', $svc->partChanges($owner, ['date' => '2026-13-99', 'q' => 'ZZPL'])['date'] === $today);
    $html = FmRepairPages::partLog($o, ['q' => 'ZZPL'], [['id' => $A, 'name' => 'ZZ Plog A'], ['id' => $B, 'name' => 'ZZ Plog B']]);
    tc('halaman: tajuk, lajur Kos pengurus, navigasi hari', str_contains($html, 'Senarai tukar part') && str_contains($html, '>Kos<') && str_contains($html, 'Hari sebelum') && str_contains($html, 'ZZPL0001'));
    $hs = FmRepairPages::partLog($s, ['q' => 'ZZPL'], [['id' => $A, 'name' => 'ZZ Plog A']]);
    tc('halaman staf tiada lajur Kos', !str_contains($hs, '>Kos<'));
} finally {
    $clean();
}
exit($fail ? 1 : 0);
