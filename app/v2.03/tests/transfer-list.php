<?php
declare(strict_types=1);
// V2.24.1 Senarai Pindah stok: paging 10, carian, tapis, kaunter, perlu tindakan. Data rekaan "ZZ Tlist", dibuang semula.
ob_start();
require dirname(__DIR__) . '/private/inventory.php';
require_once dirname(__DIR__) . '/private/inventory-pages.php';
$fail = 0;
function tc(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }
try { $db = db(); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; exit(0); }
$clean = static function () use ($db): void {
    $br = "SELECT id FROM fm_v2_branches WHERE name LIKE 'ZZ Tlist%'";
    foreach (["DELETE FROM fm_v2_transfer_items WHERE transfer_id IN (SELECT id FROM fm_v2_transfers WHERE from_branch IN ($br) OR to_branch IN ($br))",
              "DELETE FROM fm_v2_transfers WHERE from_branch IN ($br) OR to_branch IN ($br)",
              "DELETE FROM fm_v2_parts WHERE branch_id IN ($br)", "DELETE FROM fm_v2_items WHERE sku LIKE 'ZZ-TL%'",
              "DELETE FROM fm_v2_users WHERE username LIKE 'zz_tl_%'", "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ Tlist%'"] as $sql) $db->exec($sql);
};
try {
    $clean();
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES ('ZZ Tlist Stor'),('ZZ Tlist Cwg'),('ZZ Tlist Lain')");
    $id = static fn (string $n): int => (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = '$n'")->fetchColumn();
    $S = $id('ZZ Tlist Stor'); $C = $id('ZZ Tlist Cwg'); $L = $id('ZZ Tlist Lain');
    $mk = static function (string $n, string $role, ?int $b) use ($db): array {
        $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role,branch_id) VALUES(?,?,?,?)')->execute([$n, 'x', $role, $b]);
        return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $b, 'active' => 1];
    };
    $owner = $mk('zz_tl_owner', 'owner', null); $adminS = $mk('zz_tl_admin', 'admin', $S); $staffC = $mk('zz_tl_staff', 'staff', $C); $staffL = $mk('zz_tl_lain', 'staff', $L);
    $db->prepare('INSERT INTO fm_v2_items(sku,name,cost_sen,price_sen) VALUES(?,?,1,2)')->execute(['ZZ-TL-1', 'ZZ Tlist LCD']);
    $item = (int) $db->lastInsertId();
    $db->prepare('INSERT INTO fm_v2_parts(branch_id,item_id,qty) VALUES(?,?,50)')->execute([$S, $item]); $ps = (int) $db->lastInsertId();
    $t = new FmTransfers($db);
    $ids = [];
    for ($i = 1; $i <= 12; $i++) {
        $r = $t->request($staffC, $S, $C, [$ps => $i], $i === 3 ? 'Tiket R26-000777: segera' : '');
        $ids[$i] = (int) $r['id'];
    }
    $db->exec('UPDATE fm_v2_transfers SET status = \'shipped\' WHERE id = ' . $ids[12]);
    $db->exec('UPDATE fm_v2_transfers SET status = \'rejected\' WHERE id = ' . $ids[11]);
    $p1 = $t->page($owner, null, 'ZZ Tlist', 0, 1); $p2 = $t->page($owner, null, 'ZZ Tlist', 0, 2);
    tc('paging 10 satu halaman', count($p1['rows']) === 10 && count($p2['rows']) === 2 && $p1['total'] === 12 && $p1['pages'] === 2);
    tc('carian ikut nota/tiket', $t->page($owner, null, 'R26-000777')['total'] === 1);
    tc('carian ikut nama item', $t->page($owner, null, 'ZZ Tlist LCD')['total'] === 12);
    tc('carian ikut kod/SKU dan kod dipaparkan dalam senarai', $t->page($owner, null, 'ZZ-TL-1')['total'] === 12 && str_contains((string) $p1['rows'][0]['item_names'], 'ZZ-TL-1 · ZZ Tlist LCD'));
    tc('carian ikut nama cawangan', $t->page($owner, null, 'ZZ Tlist Cwg')['total'] === 12 && $t->page($owner, null, 'tiada-padanan-zz')['total'] === 0);
    tc('tapis status', $t->page($owner, 'shipped', 'ZZ Tlist')['total'] === 1 && $t->page($owner, 'requested', 'ZZ Tlist')['total'] === 10 && $t->page($owner, 'rejected', 'ZZ Tlist')['total'] === 1);
    tc('tapis cawangan', $t->page($owner, null, '', $L)['total'] === 0 && $t->page($owner, null, 'ZZ Tlist', $S)['total'] === 12);
    tc('diminta disusun dahulu', $p1['rows'][0]['status'] === 'requested');
    $co = $t->page($owner, null, 'ZZ Tlist')['counts'];
    tc('kaunter owner', $co['requested'] >= 10 && $co['shipped'] >= 1 && $co['todo'] >= 11);
    $ca = $t->page($adminS, 'todo', '');
    tc('perlu tindakan admin Stor: 10 hantar (terima oleh cawangan, bukan dia)', $ca['total'] === 10 && $ca['counts']['todo'] === 10);
    $cs = $t->page($staffC, 'todo', '');
    tc('perlu tindakan staf cawangan: 1 sahkan terima', $cs['total'] === 1 && $cs['rows'][0]['status'] === 'shipped');
    tc('cawangan lain tidak nampak', $t->page($staffL, null, 'ZZ Tlist')['total'] === 0);
    $html = FmInventoryPages::transfers($adminS, $t->page($adminS, 'requested', 'ZZ Tlist'), 'requested', 'ZZ Tlist', 0, [['id' => $S, 'name' => 'ZZ Tlist Stor']]);
    tc('halaman: Reset, Hantar / Tolak, nota tiket, pager', str_contains($html, '>Reset</a>') && str_contains($html, 'Hantar / Tolak') && str_contains($html, 'Tiket R26-000777') && str_contains($html, 'Seterusnya') === false && str_contains($html, 'data-fm-auto'));
    $h0 = FmInventoryPages::transfers($owner, $t->page($owner, null, '', 0, 1), null, '', 0, []);
    tc('tanpa tapisan tiada Reset', !str_contains($h0, '>Reset</a>'));
    tc('halaman 1 ada Seterusnya', str_contains(FmInventoryPages::transfers($owner, $p1, null, 'ZZ Tlist', 0, []), 'Seterusnya'));
    $pgS = $t->page($owner, 'requested', 'ZZ Tlist'); $dl = [];
    foreach ($pgS['rows'] as $rw) $dl[(int) $rw['id']] = ['t' => $t->find($owner, (int) $rw['id']), 'items' => $t->items((int) $rw['id'])];
    $hp = FmInventoryPages::transfers($owner, $pgS, 'requested', 'ZZ Tlist', 0, [], $dl, 'tok');
    tc('butiran dalam pop-up: dialog, data-fm-inv, borang kembali ke senarai', substr_count($hp, '<dialog') === count($pgS['rows']) && str_contains($hp, 'data-fm-inv="fm-tr-') && str_contains($hp, 'name="back" value="view=transfers') && str_contains($hp, 'Buka halaman penuh'));
    tc('Diminta merah, tiada kuning (fm-warn)', str_contains($hp, 'fm-pill fm-bad">Diminta') && !str_contains($hp, 'fm-warn'));
} finally { $clean(); }
exit($fail === 0 ? 0 : 1);
