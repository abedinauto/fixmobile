<?php
declare(strict_types=1);
// V2.200 Laporan tiket technician: tiket diterima ikut tarikh terima dan technician, kumpul ikut cawangan technician, skop cawangan. Data rekaan "ZZ Tech", dibuang semula.
ob_start();
require dirname(__DIR__) . '/private/layout.php';
$fail = 0;
function st(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }
try { $db = db(); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; exit(0); }
$clean = static function () use ($db): void {
    $ids = "SELECT id FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ Tech%'";
    foreach (["DELETE FROM fm_v2_repair_history WHERE repair_id IN ($ids)", "DELETE FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ Tech%'", "DELETE FROM fm_v2_users WHERE username LIKE 'zz_tc_%'", "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ Tech%'"] as $sql) $db->exec($sql);
};
try {
    $clean();
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES ('ZZ Tech A'),('ZZ Tech B')");
    $A = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Tech A'")->fetchColumn();
    $B = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Tech B'")->fetchColumn();
    $mk = static function (string $n, string $role, ?int $b) use ($db): array {
        $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role,branch_id) VALUES(?,?,?,?)')->execute([$n, 'x', $role, $b]);
        return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $b, 'active' => 1];
    };
    $owner = $mk('zz_tc_owner', 'owner', null); $t1 = $mk('zz_tc_t1', 'staff', $A); $t2 = $mk('zz_tc_t2', 'staff', $B);
    $svc = new FmRepair($db);
    $ticket = static function (int $branch, ?int $tech, string $status, string $at) use ($svc, $db, $owner): void {
        $r = $svc->create($owner, ['customer_name' => 'ZZ Tech', 'customer_phone' => '0123450000', 'device_brand' => 'Apple', 'device_model' => 'ZZ', 'issue' => 'x', 'estimate' => '1', 'deposit' => '0', 'deposit_method' => 'cash', 'branch_id' => (string) $branch]);
        $db->prepare('UPDATE fm_v2_repairs SET status = ?, created_at = ?, assigned_to = ? WHERE id = ?')->execute([$status, $at, $tech, (int) $r['id']]);
    };
    $ticket($A, $t1['id'], 'collected', '2030-03-05 10:00:00'); $ticket($A, $t1['id'], 'repairing', '2030-03-05 11:00:00');
    $ticket($A, $t1['id'], 'cancelled', '2030-03-05 12:00:00'); $ticket($A, null, 'repairing', '2030-03-05 13:00:00');
    $ticket($A, $t1['id'], 'collected', '2030-03-12 09:00:00'); $ticket($B, $t2['id'], 'ready', '2030-03-05 09:00:00');
    $ticket($A, $t1['id'], 'collected', '2030-04-01 09:00:00');
    $d = fm_tech_report_data($db, $owner, 2030, 3);
    st('hari dalam bulan', $d['days'] === 31);
    st('technician dikira ikut tarikh terima', ($d['cells'][5][$t1['id']] ?? 0) === 2 && ($d['cells'][12][$t1['id']] ?? 0) === 1);
    st('cancelled dan tanpa technician tidak dikira', array_sum($d['cells'][5] ?? []) === 3);
    st('bulan lain dikecualikan', !isset($d['cells'][1]));
    st('technician dikumpul ikut cawangan sendiri', ($d['techs'][$t1['id']]['branch'] ?? 0) === $A && ($d['techs'][$t2['id']]['branch'] ?? 0) === $B);
    $staffA = $mk('zz_tc_a', 'staff', $A); $s = fm_tech_report_data($db, $staffA, 2030, 3);
    st('skop cawangan staf', isset($s['techs'][$t1['id']]) && !isset($s['techs'][$t2['id']]));
    foreach (['daily', 'week', 'cards'] as $v) {
        $_GET = ['y' => '2030', 'm' => '3', 'v' => $v]; ob_start(); fm_tech_report_page($owner, $db); $html = (string) ob_get_clean();
        st("paparan $v dirender", str_contains($html, 'Laporan tiket technician') && str_contains($html, 'zz_tc_t1') && str_contains($html, 'ZZ Tech A'));
    }
    $_GET = ['y' => '2030', 'm' => '3', 'v' => 'week']; ob_start(); fm_tech_report_page($owner, $db); $html = (string) ob_get_clean();
    st('minggu demi minggu ada bulan lepas', str_contains($html, 'Bulan lepas') && str_contains($html, 'Minggu 1'));
} finally { $clean(); }
ob_end_flush();
exit($fail ? 1 : 0);
