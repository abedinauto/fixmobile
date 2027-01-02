<?php
declare(strict_types=1);
// Inventori & pindah stok. Ujian kebenaran tanpa DB; integrasi penuh hanya pada DB TESTING (data rekaan "ZZ Inv", dibuang semula).
ob_start();
require dirname(__DIR__) . '/private/inventory.php';
require_once dirname(__DIR__) . '/private/inventory-pages.php';
$failures = 0;
function check(string $name, bool $cond): void { global $failures; fwrite(STDOUT, ($cond ? 'PASS ' : 'FAIL ') . $name . "\n"); $failures += $cond ? 0 : 1; }
check('staff boleh minta & terima, tidak hantar', fm_can(['role' => 'staff', 'active' => 1], 'transfer.request') && fm_can(['role' => 'staff', 'active' => 1], 'transfer.receive') && !fm_can(['role' => 'staff', 'active' => 1], 'transfer.ship'));
check('matriks owner sahaja', fm_can(['role' => 'owner', 'active' => 1], 'inventory.matrix') && !fm_can(['role' => 'admin', 'active' => 1], 'inventory.matrix'));
check('V2.360 Management: supplier, Cash Deposit/Harian boleh diedit macam owner; staff tidak', fm_can(['role' => 'admin', 'active' => 1], 'supplier.manage') && !fm_can(['role' => 'staff', 'active' => 1], 'supplier.manage') && FmCashDeposits::isOwner(['role' => 'admin', 'active' => 1]) && FmCashDeposits::realOwner(['role' => 'admin', 'active' => 1]) && FmCashDeposits::realOwner(['role' => 'owner', 'active' => 1]) && !FmCashDeposits::realOwner(['role' => 'staff', 'active' => 1]));
check('Inventori default 20 item sehalaman', FmParts::perPage([]) === 20 && FmParts::perPage(['per'=>0]) === 20 && FmParts::perPage(['per'=>999]) === 20);
check('Inventori pilihan halaman lama kekal', FmParts::perPage(['per'=>25]) === 25 && FmParts::perPage(['per'=>20]) === 20 && FmParts::perPage(['per'=>100]) === 100);
check('Sticker date follows Malaysia timezone at midnight', FmInventoryPages::stickerDate(new DateTimeImmutable('2026-12-13T16:01:00Z')) === '14/12/2026');
$sticker = ['name'=>'<LCD>', 'sku'=>'ABC-123', 'barcode'=>'OLD-ALIAS', 'price_sen'=>20000];
$stickerHtml = FmInventoryPages::stickerLabel($sticker);
check('Sticker full long name preserved in fit element', str_contains(FmInventoryPages::stickerLabel(['name'=>str_repeat('W',120),'sku'=>'ABC','price_sen'=>20000]), '<span data-fm-sticker-fit>' . str_repeat('W',120) . '</span>'));
check('Sticker has name, SKU, date and mandatory price, no barcode', str_contains($stickerHtml,'&lt;LCD&gt;') && str_contains($stickerHtml,'ABC-123') && str_contains($stickerHtml,FmInventoryPages::stickerDate()) && str_contains($stickerHtml,'fm-item-sticker-price') && !str_contains($stickerHtml,'<svg') && !str_contains($stickerHtml,'OLD-ALIAS') && str_contains($stickerHtml,FmRepair::formatMoney(20000)));
check('Sticker price cannot be disabled by legacy false argument', str_contains(FmInventoryPages::stickerLabel($sticker,false),'fm-item-sticker-price'));
check('Sticker zero price still displayed', str_contains(FmInventoryPages::stickerLabel(['name'=>'LCD','sku'=>'ABC','price_sen'=>0]), '<strong class="fm-item-sticker-price">' . FmRepair::formatMoney(0) . '</strong>'));
try { $db = db(); } catch (RuntimeException $ex) { fwrite(STDOUT, "SKIP integrasi Inventori: tiada config DB testing\n"); exit($failures === 0 ? 0 : 1); }
// V2.19: butiran item dalam fm_v2_items; pv = stok cawangan + butiran item (untuk semakan terus).
const PV = '(SELECT p.id, p.branch_id, p.item_id, p.qty, it.sku, it.name, it.barcode, it.brand, it.colour, it.point, it.pointshop, it.warranty_months, it.promo_sen, it.active FROM fm_v2_parts p JOIN fm_v2_items it ON it.id = p.item_id) pv';
$cleanup = static function () use ($db): void {
    $br = "SELECT id FROM fm_v2_branches WHERE name LIKE 'ZZ Inv%'";
    $zz = "SELECT id FROM fm_v2_items WHERE name IN ('ZZ Casing', 'ZZ X', 'ZZ Y', 'ZZ Off') OR sku LIKE 'ZZ-%'";
    foreach (["DELETE FROM fm_v2_transfer_items WHERE transfer_id IN (SELECT id FROM fm_v2_transfers WHERE from_branch IN ($br) OR to_branch IN ($br))",
              "DELETE FROM fm_v2_transfers WHERE from_branch IN ($br) OR to_branch IN ($br)",
              "DELETE FROM fm_v2_part_movements WHERE part_id IN (SELECT id FROM fm_v2_parts WHERE branch_id IN ($br))",
              "DELETE FROM fm_v2_part_movements WHERE part_id IN (SELECT id FROM fm_v2_parts WHERE item_id IN ($zz))",
              "DELETE FROM fm_v2_parts WHERE item_id IN ($zz)",
              "DELETE FROM fm_v2_parts WHERE branch_id IN ($br)", "DELETE FROM fm_v2_items WHERE id IN (SELECT id FROM ($zz) z) AND id NOT IN (SELECT item_id FROM fm_v2_parts)", "DELETE FROM fm_v2_users WHERE username LIKE 'zz\\_inv\\_%'",
              "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ Inv%'"] as $sql) $db->exec($sql);
};
$cleanup();
try {
$db->exec("INSERT INTO fm_v2_branches (name) VALUES ('ZZ Inv A'), ('ZZ Inv B'), ('ZZ Inv C')");
$br = static fn (string $n): int => (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Inv $n'")->fetchColumn();
[$A, $B, $C] = [$br('A'), $br('B'), $br('C')];
$mk = static function (string $name, string $role, ?int $branch) use ($db): array {
    $db->prepare('INSERT INTO fm_v2_users (username, password_hash, role, branch_id) VALUES (?, ?, ?, ?)')->execute([$name, 'x', $role, $branch]);
    return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $branch, 'active' => 1];
};
$owner = $mk('zz_inv_owner', 'owner', null);
$adA = $mk('zz_inv_ada', 'admin', $A);
$adB = $mk('zz_inv_adb', 'admin', $B);
$stB = $mk('zz_inv_stb', 'staff', $B);
$stC = $mk('zz_inv_stc', 'staff', $C);
$p = new FmParts($db);
$t = new FmTransfers($db);
$forbidden = static function (callable $fn): bool { try { $fn(); return false; } catch (FmForbidden) { return true; } };

$r = $p->create($adA, ['sku' => 'ZZ-LCD', 'name' => 'LCD Ujian', 'cost' => '100', 'price' => '180', 'qty' => '10', 'category' => 'part', 'barcode' => 'ZZ1234', 'min_qty' => '3']);
check('cipta item dengan kategori/barcode/min', $r['ok']);
$lcdA = $r['id'];
check('kategori tidak sah ditolak', isset($p->create($adA, ['sku' => 'ZZ-X', 'name' => 'X', 'category' => 'kereta'])['errors']['category']));
check('barcode pendua cawangan sama ditolak', isset($p->create($adA, ['sku' => 'ZZ-Y', 'name' => 'Y', 'barcode' => 'ZZ1234'])['errors']['barcode']));
$p->create($adB, ['sku' => 'ZZ-CASE', 'name' => 'Casing Ujian', 'price' => '25', 'qty' => '1', 'category' => 'accessory', 'min_qty' => '5']);
check('carian barcode', count($p->inventory($adA, ['q' => 'ZZ1234'])) === 1);
check('skop: V2.360 Management B boleh buka item A (semua cawangan)', $p->find($adB, $lcdA) !== null);
check('Management B nampak stok semua cawangan (senarai) dan boleh tapis cawangan', count($p->inventory($adB, ['q' => 'ZZ-'])) === 2 && count($p->inventory($adB, ['q' => 'ZZ-', 'branch' => $B])) === 1);
check('penapis stok rendah', count($p->inventory($adB, ['low' => true, 'q' => 'ZZ-', 'branch' => $B])) === 1 && count($p->inventory($adA, ['low' => true, 'q' => 'ZZ-', 'branch' => $A])) === 0);
check('stok masuk dengan pembekal/invois', $p->stockIn($adA, $lcdA, 5, 'Pembekal Contoh', 'INV-9')['ok'] && (int) $p->find($adA, $lcdA)['qty'] === 15 && str_contains((string) $p->movements($lcdA)[0]['note'], 'INV-9'));
check('ubah item', $p->update($adA, $lcdA, ['name' => 'LCD Ujian 2', 'cost' => '100', 'price' => '190', 'category' => 'part', 'barcode' => 'ZZ1234', 'min_qty' => '3'])['ok'] && (int) $p->find($adA, $lcdA)['price_sen'] === 19000);
check('staff tidak boleh ubah item', $forbidden(fn () => $p->update($stB, $lcdA, [])));
check('admin tidak nampak matriks', $forbidden(fn () => $p->matrix($adA)));
$mx = $p->matrix($owner, ['q' => 'ZZ-']);
check('matriks owner kumpul ikut SKU', count($mx['rows']) === 2);

// Pindah stok: B minta dari A
check('staff C tidak boleh minta untuk B (ditukar ke cawangan sendiri)', ($t->request($stC, $A, $B, [$lcdA => 1])['ok'] ?? false) && (int) $db->query("SELECT to_branch FROM fm_v2_transfers ORDER BY id DESC LIMIT 1")->fetchColumn() === $C);
check('item bukan dari cawangan pengirim ditolak', $t->request($stB, $B, $A, [$lcdA => 1])['ok'] === false);
$req = $t->request($stB, $A, $B, [$lcdA => 6], 'Untuk minggu ini');
check('staff B minta stok dari A', $req['ok']);
$tid = $req['id'];
check('staff tidak boleh hantar', $forbidden(fn () => $t->ship($stB, $tid, [])));
check('V2.360 Management B boleh hantar dari A (semua cawangan)', in_array('ship', FmTransfers::actions($adB, ['status' => 'requested', 'from_branch' => $A, 'to_branch' => $B]), true));
check('staff C tidak nampak pindahan A->B', $t->find($stC, $tid) === null);
$item = $t->items($tid)[0];
check('hantar melebihi permintaan ditolak', $t->ship($adA, $tid, [(int) $item['id'] => 7])['ok'] === false);
check('admin A hantar 5 dari 6', $t->ship($adA, $tid, [(int) $item['id'] => 5])['ok'] && (int) $p->find($adA, $lcdA)['qty'] === 10);
check('status dalam perjalanan', $t->find($owner, $tid)['status'] === 'shipped');
check('tidak boleh hantar dua kali', $t->ship($adA, $tid, [])['ok'] === false);
check('V2.360 Management A boleh terima untuk B (semua cawangan)', in_array('receive', FmTransfers::actions($adA, ['status' => 'shipped', 'from_branch' => $A, 'to_branch' => $B]), true));
check('terima kurang tanpa nota ditolak', $t->receive($stB, $tid, [(int) $item['id'] => 4])['ok'] === false);
check('staff B terima 4 dengan nota', $t->receive($stB, $tid, [(int) $item['id'] => 4], '1 unit pecah')['ok']);
$dest = $p->inventory($adB, ['q' => 'ZZ-LCD', 'branch' => $B]);
check('item dicipta di B dengan stok 4 & SKU sama', count($dest) === 1 && (int) $dest[0]['qty'] === 4 && $dest[0]['barcode'] === 'ZZ1234');
check('beza direkod', (int) $t->list($owner)[0]['diff_lines'] === 1 || count(array_filter($t->list($owner), fn ($x) => (int) $x['id'] === $tid && (int) $x['diff_lines'] === 1)) === 1);
check('pergerakan transfer direkod', (int) $p->movements($lcdA)[0]['qty_change'] === -5 && $p->movements((int) $dest[0]['id'])[0]['reason'] === 'transfer_in');

// Tolak & batal
$r2 = $t->request($stB, $A, $B, [$lcdA => 50]);
check('hantar ditolak jika stok tidak cukup', $t->ship($adA, $r2['id'], [])['ok'] === false && (int) $p->find($adA, $lcdA)['qty'] === 10);
check('tolak perlu sebab', $t->close($adA, $r2['id'], 'rejected', '')['ok'] === false);
check('admin A tolak', $t->close($adA, $r2['id'], 'rejected', 'Stok tidak cukup')['ok'] && $t->find($owner, $r2['id'])['status'] === 'rejected');
$r3 = $t->request($stB, $A, $B, [$lcdA => 1]);
check('pengirim staff cawangan lain tidak boleh batal bagi pihak peminta', $t->close($stC, $r3['id'], 'cancelled', 'x')['ok'] === false);
check('peminta batal', $t->close($stB, $r3['id'], 'cancelled', 'Tak jadi')['ok']);
check('tindakan ikut peranan', FmTransfers::actions($adA, ['status' => 'requested', 'from_branch' => $A, 'to_branch' => $B]) === ['ship', 'reject', 'cancel']
    && FmTransfers::actions($stB, ['status' => 'shipped', 'from_branch' => $A, 'to_branch' => $B]) === ['receive']
    && FmTransfers::actions($stC, ['status' => 'shipped', 'from_branch' => $A, 'to_branch' => $B]) === []);
check('statistik', $p->stats($adA)['items'] >= 1);
// V2.18 borang Item baru ikut sistem lama.
$qb = [];
foreach ($db->query('SELECT id FROM fm_v2_branches WHERE active = 1')->fetchAll() as $b) $qb['qty_b' . (int) $b['id']] = '0';
$qb['qty_b' . $A] = '4'; $qb['qty_b' . $B] = '2';
$next = $p->nextItemNo();
$code = static fn (string $pre, int $n): string => $pre . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
$r = $p->create($owner, $qb + ['name' => 'ZZ Casing', 'cost' => '10', 'price' => '25', 'promo' => '20', 'brand' => 'samsung', 'colour' => 'Black', 'point' => '3', 'pointshop' => '1', 'warranty' => '12', 'active' => '1']);
check('V2.18 owner cipta item semua cawangan', $r['ok']);
$rows = $db->query("SELECT * FROM " . PV . " WHERE name = 'ZZ Casing' AND branch_id IN ($A, $B, $C) ORDER BY branch_id")->fetchAll();
$byB = array_column($rows, null, 'branch_id');
check('V2.18 stok awal ikut cawangan', count($rows) === 3 && (int) $byB[$A]['qty'] === 4 && (int) $byB[$B]['qty'] === 2 && (int) $byB[$C]['qty'] === 0);
check('V2.18.3 barcode auto huruf nama + brand + nombor (ZSA0001) dan SKU sama', $byB[$A]['barcode'] === $code('ZSA', $next) && $byB[$A]['sku'] === $code('ZSA', $next) && $byB[$C]['barcode'] === $code('ZSA', $next));
check('V2.18.3 awalan kod', FmParts::codePrefix('Apple', 'LCD IPHONE 6S') === 'LAP' && FmParts::codePrefix('', 'bateri') === 'BXX' && FmParts::codePrefix('Mi', '66') === 'XMI' && FmParts::codePrefix('o', 'casing') === 'COX');
check('V2.18 medan tambahan disimpan', $byB[$B]['brand'] === 'SAMSUNG' && $byB[$B]['colour'] === 'BLACK' && (int) $byB[$B]['point'] === 3 && (int) $byB[$B]['pointshop'] === 1 && (int) $byB[$B]['warranty_months'] === 12 && (int) $byB[$B]['promo_sen'] === 2000);
check('V2.18 pergerakan stok awal hanya cawangan berstok', (int) $db->query("SELECT COUNT(*) FROM fm_v2_part_movements WHERE part_id IN ({$byB[$A]['id']}, {$byB[$B]['id']}, {$byB[$C]['id']})")->fetchColumn() === 2);
check('V2.18 nombor id seterusnya naik', $p->nextItemNo() === $next + 1);
$again = $p->create($owner, ['name' => 'ZZ Casing', 'cost' => '10', 'price' => '25', 'brand' => 'apple'] + $qb);
check('V2.18.3 item kedua dapat nombor seterusnya', $again['ok'] && $db->query('SELECT barcode FROM ' . PV . ' WHERE id = ' . (int) $again['id'])->fetchColumn() === $code('ZAP', $next + 1));
$all = $p->create($owner, ['name' => 'ZZ Off', 'cost' => '1', 'price' => '2', 'brand' => 'nokia', 'all_branches' => '1']);
check('V2.18.4 owner tanpa stok cawangan: item di semua cawangan, stok 0', $all['ok'] && (int) $db->query("SELECT COUNT(*) FROM " . PV . " WHERE name = 'ZZ Off' AND qty = 0 AND branch_id IN ($A, $B, $C)")->fetchColumn() === 3);
$db->exec("DELETE FROM fm_v2_parts WHERE item_id IN (SELECT id FROM fm_v2_items WHERE name = 'ZZ Off')"); $db->exec("DELETE FROM fm_v2_items WHERE name = 'ZZ Off'");
$bad = $p->create($owner, ['name' => 'ZZ X', 'cost' => '1', 'price' => '2', 'promo' => 'abc', 'pointshop' => '1', 'point' => '-1', 'qty_b' . $A => 'x'] + $qb);
check('V2.18 promo/point/kuantiti tidak sah ditolak', isset($bad['errors']['promo'], $bad['errors']['point'], $bad['errors']['qty_b' . $A]));
$np = $p->create($owner, ['name' => 'ZZ X', 'cost' => '1', 'price' => '2', 'pointshop' => '1'] + $qb);
check('V2.18.5 Pointshop Ya tanpa point ditolak', ($np['errors']['point'] ?? '') === 'Point wajib diisi bila Pointshop Ya.');
$zp = $p->create($adA, ['name' => 'ZZ Y', 'cost' => '1', 'price' => '2', 'pointshop' => '0', 'point' => '7']);
check('V2.18.5 Pointshop Tidak: point diabaikan (0)', $zp['ok'] && (int) $db->query('SELECT point FROM ' . PV . ' WHERE id = ' . (int) $zp['id'])->fetchColumn() === 0);
$db->exec("DELETE FROM fm_v2_parts WHERE item_id IN (SELECT id FROM fm_v2_items WHERE name = 'ZZ Y')"); $db->exec("DELETE FROM fm_v2_items WHERE name = 'ZZ Y'");
$dup = $p->create($owner, $qb + ['name' => 'ZZ Y', 'cost' => '1', 'price' => '2', 'barcode' => (string) $next]);
check('V2.18 barcode pendua ditolak', isset($dup['errors']['barcode']) || isset($dup['errors']['sku']));
$off = $p->create($adA, ['name' => 'ZZ Off', 'cost' => '1', 'price' => '2', 'qty' => '1', 'active' => '0']);
check('V2.18 admin cawangan cipta item tak aktif', $off['ok'] && (int) $db->query('SELECT active FROM ' . PV . ' WHERE id = ' . (int) $off['id'])->fetchColumn() === 0);
check('V2.18 kemas kini medan tambahan', $p->update($owner, (int) $byB[$A]['id'], ['name' => 'ZZ Casing', 'cost' => '10', 'price' => '25', 'brand' => 'oppo', 'warranty' => '0', 'promo' => ''])['ok']
    && $db->query('SELECT brand FROM ' . PV . ' WHERE id = ' . (int) $byB[$A]['id'])->fetchColumn() === 'OPPO');
check('V2.19 satu item induk: semua cawangan berkongsi satu baris item', (int) $db->query("SELECT COUNT(DISTINCT item_id) FROM fm_v2_parts WHERE id IN ({$byB[$A]['id']}, {$byB[$B]['id']}, {$byB[$C]['id']})")->fetchColumn() === 1
    && (int) $db->query("SELECT COUNT(*) FROM fm_v2_items WHERE name = 'ZZ Casing' AND brand = 'OPPO'")->fetchColumn() === 1);
check('V2.19 ubah item di cawangan A ubah semua cawangan', $p->update($owner, (int) $byB[$A]['id'], ['name' => 'ZZ Casing', 'cost' => '10', 'price' => '27', 'brand' => 'oppo', 'min_qty' => '4'])['ok']
    && (int) $p->find($owner, (int) $byB[$C]['id'])['price_sen'] === 2700 && $p->find($owner, (int) $byB[$C]['id'])['brand'] === 'OPPO');
check('V2.19.2 amaran tetap: 0 = tiada stok, 1 = rendah, 2+ = OK', FmParts::level(0) === 'zero' && FmParts::level(1) === 'low' && FmParts::level(2) === 'ok' && FmParts::level(-1) === 'zero');
check('V2.19.2 penapis rendah: hanya stok 1 (bukan 0)', count(array_filter($p->inventory($owner, ['low' => true, 'q' => 'ZZ']), static fn ($x): bool => (int) $x['available'] !== 1)) === 0);
check('V2.19 SKU sama tidak boleh dicipta dua kali', isset($p->create($adB, ['sku' => 'ZZ-LCD', 'name' => 'Lain', 'cost' => '1', 'price' => '2'])['errors']['sku']));
check('V2.19.1 margin % = (jual - kos) / jual', FmInventoryPages::marginPct(3000, 8500) === 64.7 && FmInventoryPages::marginPct(100, 0) === null && FmInventoryPages::marginPct(2000, 1000) === -100.0);
check('V2.19.5 Stor Utama = MAIN', FmParts::branchCode('Stor Utama') === 'MAIN');
check('V2.19.3 kod cawangan ringkas', FmParts::branchCode('Kubang Kerian') === 'KBK' && FmParts::branchCode('Kuala Krai') === 'KK' && FmParts::branchCode('Cheras') === 'CHR' && FmParts::branchCode('Bukit Mertajam') === 'BM' && FmParts::branchCode('Xiaomi') === 'XIA');
$dq = static fn (int $id): array => array_map('intval', $db->query('SELECT qty, defect_qty FROM fm_v2_parts WHERE id = ' . $id)->fetch(PDO::FETCH_NUM));
[$q0, $d0] = $dq((int) $byB[$A]['id']);
check('V2.19.4 tanda rosak: stok -> defect', $p->defect($adA, (int) $byB[$A]['id'], 'mark', 2, 'LCD pecah')['ok'] && $dq((int) $byB[$A]['id']) === [$q0 - 2, $d0 + 2]);
check('V2.19.4 defect perlu sebab & tidak lebih stok', !$p->defect($adA, (int) $byB[$A]['id'], 'mark', 1, '')['ok'] && !$p->defect($adA, (int) $byB[$A]['id'], 'mark', 9999, 'x')['ok']);
check('V2.19.4 staff cawangan lain tidak boleh', !$p->defect($stB, (int) $byB[$A]['id'], 'mark', 1, 'x')['ok'] && $forbidden(fn () => $p->defect($stB, (int) $byB[$B]['id'], 'writeoff', 1, 'x')));
check('V2.19.4 buang defect', $p->defect($adA, (int) $byB[$A]['id'], 'writeoff', 1, 'Buang')['ok'] && $dq((int) $byB[$A]['id']) === [$q0 - 2, $d0 + 1]
    && !$p->defect($adA, (int) $byB[$A]['id'], 'writeoff', 5, 'x')['ok'] && $p->movements((int) $byB[$A]['id'])[0]['reason'] === 'defect_out');
check('V2.19.4 statistik defect', $p->stats($owner)['defect'] >= 1);
check('V2.18 tiada gambar = 404', $p->imageFile($owner, (int) $byB[$A]['id']) === null);
check('V2.18 fail bukan gambar ditolak', (function () use ($p): bool { $e = []; $p->storeImage(['error' => UPLOAD_ERR_OK, 'tmp_name' => __FILE__, 'size' => 100], $e); return isset($e['image']); })());
check('V2.18 gambar terlalu besar ditolak', (function () use ($p): bool { $e = []; $p->storeImage(['error' => UPLOAD_ERR_INI_SIZE, 'tmp_name' => '', 'size' => 0], $e); return ($e['image'] ?? '') === 'Gambar terlalu besar (maks 2 MB).'; })());
$single = $p->create($adA, ['name'=>'ZZ Single Code', 'barcode'=>'zz-code-123', 'price'=>'20']);
check('kod item tunggal manual', $single['ok'] && $p->find($adA,$single['id'])['sku'] === 'ZZ-CODE-123' && $p->find($adA,$single['id'])['barcode'] === 'ZZ-CODE-123');
check('kod item boleh dicari', count($p->inventory($adA,['q'=>'ZZ-CODE-123'])) === 1);
check('kod lama kekal selepas kemas kini tanpa barcode', $p->update($adA,$lcdA,['name'=>'LCD Ujian 2','price'=>'190','category'=>'part'])['ok'] && $p->find($adA,$lcdA)['barcode'] === 'ZZ1234');
// Pagination counts distinct master items, not individual branch stock rows.
for ($n = 1; $n <= 21; $n++) {
    $r = $p->create($owner, ['sku'=>sprintf('ZZ-PAGE-%02d',$n),'name'=>sprintf('ZZ Page %02d',$n),'price'=>'10','category'=>'part','all_branches'=>'1','qty_b'.$A=>'1','qty_b'.$B=>'1']);
    if (!$r['ok']) throw new RuntimeException('Cannot create paging fixture');
}
$pg1 = $p->inventoryPage($owner,['q'=>'ZZ-PAGE-']);
$pg2 = $p->inventoryPage($owner,['q'=>'ZZ-PAGE-','page'=>2]);
$ids1 = array_unique(array_column($pg1['rows'],'item_id'));
$ids2 = array_unique(array_column($pg2['rows'],'item_id'));
check('Inventori 21 item: halaman pertama 20, kedua 1', $pg1['total'] === 21 && $pg1['pages'] === 2 && count($ids1) === 20 && count($ids2) === 1 && !array_intersect($ids1,$ids2));
$mx20 = $p->matrix($owner,['q'=>'ZZ-PAGE-']);
check('Matriks ikut default 20 item', count($mx20['rows']) === 20 && $mx20['page']['total'] === 21);
$html20 = FmInventoryPages::list($owner,$pg1['rows'],$p->stats($owner),['q'=>'ZZ-PAGE-','page'=>1],$t->allBranches());
check('Inventori Papar 20 dipilih secara lalai', str_contains($html20,'value="20" selected>Papar 20'));
check('Pautan halaman kekalkan penapis dan pilihan', str_contains(FmInventoryPages::pager(['q'=>'ZZ-PAGE-','per'=>20],$pg1),'q=ZZ-PAGE-&amp;per=20'));
} finally {
    $cleanup();
}
fwrite(STDOUT, $failures === 0 ? "Semua lulus\n" : "$failures gagal\n");
exit($failures === 0 ? 0 : 1);
