<?php
declare(strict_types=1);
// V2.23 Stok Rosak. Data rekaan "ZZ Rosak", dibuang semula. Perlu DB testing.
ob_start();
require dirname(__DIR__) . '/private/inventory.php';
require_once dirname(__DIR__) . '/private/inventory-pages.php';
$fail = 0;
function rc(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }
try { $db = db(); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; exit(0); }
$ids = ['a' => 0, 'b' => 0, 'store' => 0, 'item' => 0, 'users' => []];
$clean = static function () use ($db, &$ids): void {
    $items = "SELECT id FROM fm_v2_items WHERE sku LIKE 'ZZ-ROS%'";
    $db->exec("DELETE FROM fm_v2_part_movements WHERE part_id IN (SELECT id FROM fm_v2_parts WHERE item_id IN ($items))");
    $db->exec("DELETE FROM fm_v2_parts WHERE item_id IN ($items)");
    $db->exec("DELETE FROM fm_v2_items WHERE sku LIKE 'ZZ-ROS%'");
    $db->exec("DELETE FROM fm_v2_users WHERE username LIKE 'zz_ros_%'");
    $db->exec("DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ Rosak%'");
};
try {
    $clean();
    $br = static function (string $n) use ($db): int { $db->prepare('INSERT INTO fm_v2_branches(name) VALUES(?)')->execute([$n]); return (int) $db->lastInsertId(); };
    $a = $br('ZZ Rosak A'); $b = $br('ZZ Rosak B');
    $hasStore = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'Stor Utama'")->fetchColumn();
    $store = $hasStore ?: $br('Stor Utama');
    $mk = static function (string $role, ?int $branch) use ($db): array {
        $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role,branch_id) VALUES(?,?,?,?)')->execute(['zz_ros_' . bin2hex(random_bytes(5)), 'x', $role, $branch]);
        return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $branch, 'active' => 1];
    };
    $o = $mk('owner', null); $adm = $mk('admin', $a); $staff = $mk('staff', $a); $staffB = $mk('staff', $b);
    $db->exec("INSERT INTO fm_v2_items(sku,name,cost_sen,price_sen,brand) VALUES('ZZ-ROS-1','ZZ Rosak LCD',1000,2000,'ZZBrand')");
    $item = (int) $db->lastInsertId();
    $ins = $db->prepare('INSERT INTO fm_v2_parts(branch_id,item_id,qty,defect_qty) VALUES(?,?,?,?)');
    $ins->execute([$a, $item, 10, 0]); $pa = (int) $db->lastInsertId();
    $ins->execute([$b, $item, 5, 3]); $pb = (int) $db->lastInsertId();
    $ins->execute([$store, $item, 0, 0]); $ps = (int) $db->lastInsertId();
    $p = new FmParts($db);
    $val = static fn(int $id, string $col): int => (int) $db->query("SELECT $col FROM fm_v2_parts WHERE id = $id")->fetchColumn();

    rc('Catat rosak ikut kod: guna dropdown sebab', $p->defectBySku($o, $a, 'ZZ-ROS-1', 2, 'Skrin pecah', '')['ok'] && $val($pa, 'qty') === 8 && $val($pa, 'defect_qty') === 2);
    rc('Sebab tidak sah ditolak', !$p->defectBySku($o, $a, 'ZZ-ROS-1', 1, 'sebarang', '')['ok'] && !$p->defectBySku($o, $a, 'ZZ-ROS-1', 1, 'Lain-lain', ' ')['ok']);
    rc('Lain-lain simpan butiran', $p->defectBySku($o, $a, 'ZZ-ROS-1', 1, 'Lain-lain', 'jatuh')['ok'] && (string) $db->query("SELECT note FROM fm_v2_part_movements WHERE part_id = $pa AND reason = 'defect' ORDER BY id DESC LIMIT 1")->fetchColumn() === 'Lain-lain: jatuh');
    rc('Kod tiada / kuantiti lebih ditolak', !$p->defectBySku($o, $a, 'ZZ-NADA', 1, 'Skrin pecah', '')['ok'] && !$p->defectBySku($o, $a, 'ZZ-ROS-1', 999, 'Skrin pecah', '')['ok']);
    rc('Staf tidak boleh catat rosak di cawangan lain', !$p->defectBySku($staff, $b, 'ZZ-ROS-1', 1, 'Skrin pecah', '')['ok'] && $val($pb, 'defect_qty') === 3);

    $pg = $p->defectPage($o, ['q' => 'ZZ Rosak']);
    rc('Senarai rosak: satu baris setiap item (1 item, 2 cawangan, 6 unit)', $pg['total'] === 1 && $pg['units'] === 6 && $pg['items'] === 1 && $pg['records'] === 2 && count($pg['rows']) === 1 && (int) $pg['rows'][0]['defect_qty'] === 6 && (int) $pg['rows'][0]['branch_count'] === 2 && count($pg['branches'][(int) $pg['rows'][0]['item_id']]) === 2);
    rc('Senarai ikut sebab terakhir', (string) array_values(array_filter($pg['branches'][(int) $pg['rows'][0]['item_id']], static fn($r) => (int) $r['id'] === $pa))[0]['last_note'] === 'Lain-lain: jatuh');
    rc('Skop cawangan: staf B nampak B sahaja', $p->defectPage($staffB, ['q' => 'ZZ Rosak'])['total'] === 1 && $p->defectPage($staff, ['q' => 'ZZ Rosak', 'branch' => $b])['total'] === 0);
    rc('Tapis cawangan owner', $p->defectPage($o, ['q' => 'ZZ Rosak', 'branch' => $b])['total'] === 1);

    for ($i = 2; $i <= 12; $i++) {
        $db->prepare('INSERT INTO fm_v2_items(sku,name,cost_sen,price_sen) VALUES(?,?,1000,2000)')->execute(['ZZ-ROS-' . $i, 'ZZ Rosak Item ' . sprintf('%02d', $i)]);
        $iid = (int) $db->lastInsertId();
        $ins->execute([$a, $iid, 5, 1]);
    }
    $p1 = $p->defectPage($o, ['q' => 'ZZ Rosak']); $p2 = $p->defectPage($o, ['q' => 'ZZ Rosak', 'page' => 2]); $p9 = $p->defectPage($o, ['q' => 'ZZ Rosak', 'page' => 9]);
    rc('Paging 10 satu halaman', count($p1['rows']) === 10 && $p1['pages'] === 2 && $p1['total'] === 12 && $p1['records'] === 13 && count($p2['rows']) === 2 && $p9['page'] === 2);

    rc('Hantar rosak ke Stor Utama', $p->defectToStore($o, $pb, 2)['ok'] && $val($pb, 'defect_qty') === 1 && $val($ps, 'defect_qty') === 2);
    rc('Hantar lebih daripada rosak ditolak', !$p->defectToStore($o, $pb, 5)['ok'] && $val($pb, 'defect_qty') === 1);
    rc('Stor Utama tidak boleh hantar ke diri sendiri', !$p->defectToStore($o, $ps, 1)['ok']);
    rc('Staf tidak boleh hantar rosak cawangan lain', !$p->defectToStore($staff, $pb, 1)['ok']);
    $adminOther = $mk('admin', $b);
    rc('Hapus kira dengan sebab dropdown', $p->writeoffRosak($o, $ps, 1, 'Dilupuskan', '')['ok'] && $val($ps, 'defect_qty') === 1 && !$p->writeoffRosak($o, $ps, 1, 'Skrin pecah', '')['ok']);
    rc('Pergerakan rosak direkod', (int) $db->query("SELECT COUNT(*) FROM fm_v2_part_movements WHERE reason IN ('defect_to_main','defect_from_br') AND part_id IN ($pb,$ps)")->fetchColumn() === 2);

    $br = [['id' => $a, 'name' => 'ZZ Rosak A'], ['id' => $b, 'name' => 'ZZ Rosak B']];
    $html = FmInventoryPages::rosak($o, $p1, ['q' => 'ZZ Rosak', 'branch' => 0], $br, 'tok', '', true);
    rc('Halaman: borang, pager, CSRF, tiada gaya inline', str_contains($html, 'name="csrf"') && str_contains($html, 'rosak_new') && str_contains($html, 'rosak_off') && str_contains($html, 'Halaman 1 dari 2') && str_contains($html, 'q=ZZ+Rosak&amp;page=2') && !str_contains($html, ' style='));
    $sHtml = FmInventoryPages::rosak($staff, $p->defectPage($staff, []), [], [['id' => $a, 'name' => 'ZZ Rosak A']], 'tok');
    rc('Staf: Tindakan terhad (catat + hantar), tiada Hapus kira', str_contains($sHtml, 'rosak_new') && str_contains($sHtml, 'rosak_main') && !str_contains($sHtml, 'rosak_off') && str_contains($sHtml, 'type="hidden" name="branch_id" value="' . $a . '"') && !str_contains($sHtml, '<select name="branch_id"'));
    $pbBefore = $val($pb, 'defect_qty'); $psBefore = $val($ps, 'defect_qty');
    rc('Staf catat rosak cawangan sendiri', $p->defectBySku($staff, $a, 'ZZ-ROS-1', 1, 'Skrin pecah', '')['ok'] && $val($pa, 'defect_qty') >= 1);
    rc('Staf hantar rosak cawangan sendiri ke Stor Utama', $pbBefore >= 1 && $p->defectToStore($staffB, $pb, 1)['ok'] && $val($pb, 'defect_qty') === $pbBefore - 1 && $val($ps, 'defect_qty') === $psBefore + 1);
    try { $p->writeoffRosak($staff, $pa, 1, 'Dilupuskan', ''); rc('Staf tidak boleh hapus kira', false); } catch (FmForbidden) { rc('Staf tidak boleh hapus kira', true); }
    $viewer = $mk('staff', $a); unset($viewer);
} catch (Throwable $e) {
    echo 'FAIL pengecualian: ' . $e->getMessage() . "\n"; $fail++;
} finally {
    try { $clean(); } catch (Throwable $e) { echo "AMARAN cuci: " . $e->getMessage() . "\n"; }
}
echo $fail === 0 ? "Semua lulus\n" : "$fail GAGAL\n";
exit($fail === 0 ? 0 : 1);
