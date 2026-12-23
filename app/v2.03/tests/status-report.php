<?php
declare(strict_types=1);
// V2.195 Laporan status tiket cawangan: tiket diterima ikut tarikh terima, kumpulan status paparan, skop cawangan. Data rekaan "ZZ Status", dibuang semula.
ob_start();
require dirname(__DIR__) . '/private/layout.php';
$fail = 0;
function st(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }
try { $db = db(); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; exit(0); }
$clean = static function () use ($db): void {
    $ids = "SELECT id FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ Status%'";
    foreach (["DELETE FROM fm_v2_repair_history WHERE repair_id IN ($ids)", "DELETE FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ Status%'", "DELETE FROM fm_v2_users WHERE username LIKE 'zz_st_%'", "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ Status%'"] as $sql) $db->exec($sql);
};
try {
    $clean();
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES ('ZZ Status A'),('ZZ Status B')");
    $A = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Status A'")->fetchColumn();
    $B = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Status B'")->fetchColumn();
    $mk = static function (string $n, string $role, ?int $b) use ($db): array {
        $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role,branch_id) VALUES(?,?,?,?)')->execute([$n, 'x', $role, $b]);
        return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $b, 'active' => 1];
    };
    $owner = $mk('zz_st_owner', 'owner', null); $staffA = $mk('zz_st_a', 'staff', $A);
    $svc = new FmRepair($db);
    $ticket = static function (int $branch, string $status, string $at, ?string $kind = null) use ($svc, $db, $owner): void {
        $r = $svc->create($owner, ['customer_name' => 'ZZ Status', 'customer_phone' => '0123450000', 'device_brand' => 'Apple', 'device_model' => 'ZZ', 'issue' => 'x', 'estimate' => '1', 'deposit' => '0', 'deposit_method' => 'cash', 'branch_id' => (string) $branch]);
        $db->prepare('UPDATE fm_v2_repairs SET status = ?, created_at = ?, kind = ? WHERE id = ?')->execute([$status, $at, $kind ?? 'normal', (int) $r['id']]);
    };
    $ticket($A, 'collected', '2030-03-05 10:00:00'); $ticket($A, 'collected', '2030-03-05 11:00:00');
    $ticket($A, 'rejected', '2030-03-05 12:00:00'); $ticket($A, 'diagnosing', '2030-03-06 09:00:00');
    $ticket($A, 'waiting_parts', '2030-03-06 10:00:00'); $ticket($A, 'cancelled', '2030-03-06 11:00:00');
    $ticket($A, 'repairing', '2030-03-07 09:00:00', 'warranty');      // Return
    $ticket($B, 'ready', '2030-03-05 09:00:00'); $ticket($A, 'collected', '2030-04-01 09:00:00'); // bulan lain
    $d = fm_status_report_data($db, $owner, 2030, 3);
    st('Management dan Stor Utama tidak dalam laporan', !preg_grep('/^(management|stor utama)$/i', array_map('trim', $d['branches'])));
    st('hari dalam bulan', $d['days'] === 31);
    st('delivered dikira', ($d['cells'][5][$A]['Delivered'] ?? 0) === 2);
    st('reject dikira', ($d['cells'][5][$A]['Reject'] ?? 0) === 1);
    st('diagnosing = Repair', ($d['cells'][6][$A]['Repair'] ?? 0) === 1);
    st('waiting_parts = Pending', ($d['cells'][6][$A]['Pending'] ?? 0) === 1);
    st('cancelled tidak dikira', array_sum($d['cells'][6][$A] ?? []) === 2);
    st('tiket waranti = Return', ($d['cells'][7][$A]['Return'] ?? 0) === 1 && !isset($d['cells'][7][$A]['Repair']));
    st('cawangan B Complete', ($d['cells'][5][$B]['Complete'] ?? 0) === 1);
    st('bulan lain dikecualikan', !isset($d['cells'][1]));
    $s = fm_status_report_data($db, $staffA, 2030, 3);
    st('skop cawangan staf', isset($s['cells'][5][$A]) && !isset($s['cells'][5][$B]));
    foreach (['cards', 'heat', 'trend'] as $v) {
        foreach ([0, $A] as $b) {
            $_GET = ['y' => '2030', 'm' => '3', 'v' => $v, 'b' => (string) $b, 's' => $v === 'heat' ? 'Reject' : '']; ob_start(); fm_status_report_page($owner, $db); $html = (string) ob_get_clean();
            st("paparan $v b=$b dirender", str_contains($html, 'Laporan status tiket') && str_contains($html, 'ZZ Status A'));
        }
    }
    $_GET = ['y' => '2030', 'm' => '3', 'v' => 'cards', 'b' => (string) $A]; ob_start(); fm_status_report_page($owner, $db); $html = (string) ob_get_clean();
    st('kad ada jadual harian cawangan', str_contains($html, 'Jadual harian · ZZ Status A'));
    st('amaran reject tinggi', str_contains($html, 'fm-sts-w'));
} finally { $clean(); }
ob_end_flush();
exit($fail ? 1 : 0);
