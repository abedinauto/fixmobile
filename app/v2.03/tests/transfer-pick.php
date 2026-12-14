<?php
declare(strict_types=1);
// V2.23.1 Minta stok: carian + paging 10 + kuantiti dibawa antara halaman. Data rekaan "ZZ Pick", dibuang semula.
ob_start();
require dirname(__DIR__) . '/private/inventory.php';
require_once dirname(__DIR__) . '/private/inventory-pages.php';
$fail = 0;
function tc(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }
try { $db = db(); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; exit(0); }
$clean = static function () use ($db): void {
    $items = "SELECT id FROM fm_v2_items WHERE sku LIKE 'ZZ-PICK%'";
    $db->exec("DELETE FROM fm_v2_part_movements WHERE part_id IN (SELECT id FROM fm_v2_parts WHERE item_id IN ($items))");
    $db->exec("DELETE FROM fm_v2_transfer_items WHERE part_id IN (SELECT id FROM fm_v2_parts WHERE item_id IN ($items))");
    $db->exec("DELETE FROM fm_v2_transfers WHERE from_branch IN (SELECT id FROM fm_v2_branches WHERE name LIKE 'ZZ Pick%')");
    $db->exec("DELETE FROM fm_v2_parts WHERE item_id IN ($items)");
    $db->exec("DELETE FROM fm_v2_items WHERE sku LIKE 'ZZ-PICK%'");
    $db->exec("DELETE FROM fm_v2_users WHERE username LIKE 'zz_pick_%'");
    $db->exec("DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ Pick%'");
};
try {
    $clean();
    $br = static function (string $n) use ($db): int { $db->prepare('INSERT INTO fm_v2_branches(name) VALUES(?)')->execute([$n]); return (int) $db->lastInsertId(); };
    $from = $br('ZZ Pick Dari'); $to = $br('ZZ Pick Ke');
    $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role,branch_id) VALUES(?,?,?,?)')->execute(['zz_pick_' . bin2hex(random_bytes(4)), 'x', 'staff', $to]);
    $staff = ['id' => (int) $db->lastInsertId(), 'role' => 'staff', 'branch_id' => $to, 'active' => 1];
    $ids = [];
    $ins = $db->prepare('INSERT INTO fm_v2_parts(branch_id,item_id,qty) VALUES(?,?,?)');
    for ($i = 1; $i <= 23; $i++) {
        $db->prepare('INSERT INTO fm_v2_items(sku,name,cost_sen,price_sen,brand) VALUES(?,?,100,200,?)')->execute([sprintf('ZZ-PICK-%02d', $i), sprintf('ZZ Pick Item %02d', $i), $i % 2 ? 'BrandOdd' : 'BrandEven']);
        $ins->execute([$from, (int) $db->lastInsertId(), 5]);
        $ids[$i] = (int) $db->lastInsertId();
    }
    // Satu item tanpa stok tidak dipaparkan
    $db->prepare('INSERT INTO fm_v2_items(sku,name,cost_sen,price_sen) VALUES(?,?,100,200)')->execute(['ZZ-PICK-99', 'ZZ Pick Kosong']);
    $ins->execute([$from, (int) $db->lastInsertId(), 0]);
    $t = new FmTransfers($db);
    $p1 = $t->sourceItemsPage($staff, $from, 'ZZ Pick', 1); $p2 = $t->sourceItemsPage($staff, $from, 'ZZ Pick', 2); $p3 = $t->sourceItemsPage($staff, $from, 'ZZ Pick', 3); $p9 = $t->sourceItemsPage($staff, $from, 'ZZ Pick', 9);
    tc('Paging 10 item satu halaman', count($p1['rows']) === 10 && count($p2['rows']) === 10 && count($p3['rows']) === 3 && $p1['total'] === 23 && $p1['pages'] === 3 && $p9['page'] === 3);
    tc('Item tanpa stok tidak dipaparkan', !array_filter($p1['rows'] + $p2['rows'] + $p3['rows'], static fn($r) => $r['sku'] === 'ZZ-PICK-99'));
    tc('Carian ikut kod/brand/nama', $t->sourceItemsPage($staff, $from, 'ZZ-PICK-07')['total'] === 1 && $t->sourceItemsPage($staff, $from, 'BrandOdd')['total'] === 12 && $t->sourceItemsPage($staff, $from, 'tiada-padanan')['total'] === 0);
    $branches = [['id' => $from, 'name' => 'ZZ Pick Dari'], ['id' => $to, 'name' => 'ZZ Pick Ke']];
    // Pilihan pada halaman 1 (id 1) dan halaman 3 (id 23) dibawa ke halaman 2
    $sel = [$p1['rows'][0]['id'] => 3, $p3['rows'][2]['id'] => 4];
    $html = FmInventoryPages::transferNew($staff, 'tok', $branches, $from, $to, $p2, '', 'ZZ Pick', $sel, 'nota saya');
    tc('Pilihan lain halaman dibawa sebagai input tersembunyi', substr_count($html, 'type="hidden" name="q[') === 2 && str_contains($html, 'name="q[' . $p1['rows'][0]['id'] . ']" value="3"'));
    $html1 = FmInventoryPages::transferNew($staff, 'tok', $branches, $from, $to, $p1, '', 'ZZ Pick', $sel);
    tc('Pilihan pada halaman dipapar dalam kotak kuantiti (tiada pendua)', str_contains($html1, 'name="q[' . $p1['rows'][0]['id'] . ']" placeholder="0" value="3"') && substr_count($html1, 'name="q[' . $p1['rows'][0]['id'] . ']"') === 1);
    tc('Ringkasan dipilih + pager + nota dikekalkan', str_contains($html, 'Dipilih: <strong>2</strong> item (7 unit)') && str_contains($html, 'Halaman 2 dari 3') && str_contains($html, 'name="browse" value="1"') && str_contains($html, 'name="browse" value="3"') && str_contains($html, 'value="nota saya"'));
    $first = strpos($html, 'type="submit"', (int) strpos($html, 'fm-transfer-pick'));
    tc('Butang Enter pertama ialah Cari (bukan Hantar)', $first !== false && str_contains(substr($html, $first, 90), 'name="browse"'));
    tc('Tiada skrip/gaya inline, ada CSRF', !str_contains($html, 'onclick') && !str_contains($html, ' style=') && str_contains($html, 'name="csrf"'));
    $res = $t->request($staff, $from, $to, $sel, 'ujian');
    tc('Permintaan dengan pilihan dari 2 halaman berjaya', $res['ok'] && (int) $db->query('SELECT COUNT(*) FROM fm_v2_transfer_items WHERE transfer_id = ' . (int) ($res['id'] ?? 0))->fetchColumn() === 2);
} catch (Throwable $e) {
    echo 'FAIL pengecualian: ' . $e->getMessage() . "\n"; $fail++;
} finally {
    try { $clean(); } catch (Throwable $e) { echo "AMARAN cuci: " . $e->getMessage() . "\n"; }
}
echo $fail === 0 ? "Semua lulus\n" : "$fail GAGAL\n";
exit($fail === 0 ? 0 : 1);
