<?php
declare(strict_types=1);
// V2.68 Tiket aktif: carian (no tiket / nama / telefon) + cawangan dalam SQL, skop cawangan dikekalkan. Data rekaan "ZZ BF".
ob_start();
require dirname(__DIR__) . '/private/repair.php';
require_once dirname(__DIR__) . '/private/repair-pages.php';
$fail = 0;
function pc(string $n, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $n . "\n"; if (!$ok) $fail++; }
try { $db = db(); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; exit(0); }
$clean = static function () use ($db): void {
    $ids = "SELECT id FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ BF%'";
    foreach (["DELETE FROM fm_v2_repair_history WHERE repair_id IN ($ids)", "DELETE FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ BF%'", "DELETE FROM fm_v2_users WHERE username LIKE 'zz_bf_%'", "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ BF%'"] as $sql) $db->exec($sql);
};
try {
    $clean();
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES ('ZZ BF A'),('ZZ BF B')");
    $A = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ BF A'")->fetchColumn();
    $B = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ BF B'")->fetchColumn();
    $mk = static function (string $n, string $role, ?int $b) use ($db): array {
        $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role,branch_id) VALUES(?,?,?,?)')->execute([$n, 'x', $role, $b]);
        return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $b, 'active' => 1];
    };
    $owner = $mk('zz_bf_owner', 'owner', null); $staffA = $mk('zz_bf_a', 'staff', $A);
    $svc = new FmRepair($db);
    foreach ([['ZZ BF Ali', '0191110001', $A], ['ZZ BF Bella', '0192220002', $B], ['ZZ BF Ali 50%', '0193330003', $A]] as [$n, $ph, $br]) {
        $svc->create($owner, ['customer_name' => $n, 'customer_phone' => $ph, 'device_brand' => 'Apple', 'device_model' => 'ZZ', 'issue' => 'x', 'estimate' => '1', 'deposit' => '0', 'deposit_method' => 'cash', 'branch_id' => (string) $br]);
    }
    $names = static fn (array $rows): array => array_values(array_map(static fn ($r) => $r['customer_name'], array_filter($rows, static fn ($r) => str_starts_with($r['customer_name'], 'ZZ BF'))));
    pc('tanpa penapis: 3', count($names($svc->board($owner, false))) === 3);
    pc('cari nama', $names($svc->board($owner, false, 'Bella')) === ['ZZ BF Bella']);
    pc('cari telefon', $names($svc->board($owner, false, '0191110001')) === ['ZZ BF Ali']);
    pc('cari ticket_no', count($svc->board($owner, false, (string) $db->query("SELECT ticket_no FROM fm_v2_repairs WHERE customer_name = 'ZZ BF Bella'")->fetchColumn())) === 1);
    pc('% dianggap literal', $names($svc->board($owner, false, '50%')) === ['ZZ BF Ali 50%'] && $names($svc->board($owner, false, '%')) === ['ZZ BF Ali 50%']);
    pc('cawangan B', $names($svc->board($owner, false, '', $B)) === ['ZZ BF Bella']);
    pc('staf A tidak nampak cawangan B walau dipaksa', $names($svc->board($staffA, false, '', $B)) === []);
    $h = FmRepairPages::board($owner, $svc->board($owner, false, 'ZZ BF'), false, 'tok', '', '', 1, 'ZZ BF', $A, [['id' => $A, 'name' => 'ZZ BF A'], ['id' => $B, 'name' => 'ZZ BF B']]);
    pc('HTML: carian + cawangan + tarikh satu borang + Reset', str_contains($h, 'name="q" maxlength="60" value="ZZ BF"') && str_contains($h, '<select name="branch">') && str_contains($h, 'name="d"') && str_contains($h, 'Reset') && substr_count($h, 'fm-board-filter') === 1);
    pc('pautan status kekal q & cawangan', str_contains($h, 'q=ZZ+BF') && str_contains($h, 'branch=' . $A));
} finally {
    $clean();
}
echo $fail === 0 ? "OK\n" : "$fail GAGAL\n";
exit($fail === 0 ? 0 : 1);
