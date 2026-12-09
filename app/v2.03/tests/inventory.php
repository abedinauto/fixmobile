<?php
declare(strict_types=1);
// Inventori & pindah stok. Ujian kebenaran tanpa DB; integrasi penuh hanya pada DB TESTING (data rekaan "ZZ Inv", dibuang semula).
ob_start();
require dirname(__DIR__) . '/private/inventory.php';
$failures = 0;
function check(string $name, bool $cond): void { global $failures; fwrite(STDOUT, ($cond ? 'PASS ' : 'FAIL ') . $name . "\n"); $failures += $cond ? 0 : 1; }
check('staff boleh minta & terima, tidak hantar', fm_can(['role' => 'staff', 'active' => 1], 'transfer.request') && fm_can(['role' => 'staff', 'active' => 1], 'transfer.receive') && !fm_can(['role' => 'staff', 'active' => 1], 'transfer.ship'));
check('kiraan: staf boleh kira, lulus owner sahaja', fm_can(['role' => 'staff', 'active' => 1], 'count.do') && !fm_can(['role' => 'admin', 'active' => 1], 'count.approve') && fm_can(['role' => 'owner', 'active' => 1], 'count.approve'));
check('matriks owner sahaja', fm_can(['role' => 'owner', 'active' => 1], 'inventory.matrix') && !fm_can(['role' => 'admin', 'active' => 1], 'inventory.matrix'));
try { $db = db(); } catch (RuntimeException $ex) { fwrite(STDOUT, "SKIP integrasi Inventori: tiada config DB testing\n"); exit($failures === 0 ? 0 : 1); }
$cleanup = static function () use ($db): void {
    $br = "SELECT id FROM fm_v2_branches WHERE name LIKE 'ZZ Inv%'";
    foreach (["DELETE FROM fm_v2_stock_count_items WHERE count_id IN (SELECT id FROM fm_v2_stock_counts WHERE branch_id IN ($br))",
              "DELETE FROM fm_v2_stock_counts WHERE branch_id IN ($br)",
              "DELETE FROM fm_v2_transfer_items WHERE transfer_id IN (SELECT id FROM fm_v2_transfers WHERE from_branch IN ($br) OR to_branch IN ($br))",
              "DELETE FROM fm_v2_transfers WHERE from_branch IN ($br) OR to_branch IN ($br)",
              "DELETE FROM fm_v2_part_movements WHERE part_id IN (SELECT id FROM fm_v2_parts WHERE branch_id IN ($br))",
              "DELETE FROM fm_v2_parts WHERE branch_id IN ($br)", "DELETE FROM fm_v2_users WHERE username LIKE 'zz\\_inv\\_%'",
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
check('skop: admin B tidak nampak item A', $p->find($adB, $lcdA) === null && count($p->inventory($adB, ['q' => 'ZZ-'])) === 1);
check('penapis stok rendah', count($p->inventory($adB, ['low' => true, 'q' => 'ZZ-'])) === 1 && count($p->inventory($adA, ['low' => true, 'q' => 'ZZ-'])) === 0);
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
check('admin B tidak boleh hantar dari A', $t->ship($adB, $tid, [])['ok'] === false);
check('staff C tidak nampak pindahan A->B', $t->find($stC, $tid) === null);
$item = $t->items($tid)[0];
check('hantar melebihi permintaan ditolak', $t->ship($adA, $tid, [(int) $item['id'] => 7])['ok'] === false);
check('admin A hantar 5 dari 6', $t->ship($adA, $tid, [(int) $item['id'] => 5])['ok'] && (int) $p->find($adA, $lcdA)['qty'] === 10);
check('status dalam perjalanan', $t->find($owner, $tid)['status'] === 'shipped');
check('tidak boleh hantar dua kali', $t->ship($adA, $tid, [])['ok'] === false);
check('admin A tidak boleh terima untuk B', $t->receive($adA, $tid, [])['ok'] === false);
check('terima kurang tanpa nota ditolak', $t->receive($stB, $tid, [(int) $item['id'] => 4])['ok'] === false);
check('staff B terima 4 dengan nota', $t->receive($stB, $tid, [(int) $item['id'] => 4], '1 unit pecah')['ok']);
$dest = $p->inventory($adB, ['q' => 'ZZ-LCD']);
check('item dicipta di B dengan stok 4 & SKU sama', count($dest) === 1 && (int) $dest[0]['qty'] === 4 && $dest[0]['barcode'] === 'ZZ1234');
check('beza direkod', (int) $t->list($owner)[0]['diff_lines'] === 1 || count(array_filter($t->list($owner), fn ($x) => (int) $x['id'] === $tid && (int) $x['diff_lines'] === 1)) === 1);
check('pergerakan transfer direkod', (int) $p->movements($lcdA)[0]['qty_change'] === -5 && $p->movements((int) $dest[0]['id'])[0]['reason'] === 'transfer_in');

// Tolak & batal
$r2 = $t->request($stB, $A, $B, [$lcdA => 50]);
check('hantar ditolak jika stok tidak cukup', $t->ship($adA, $r2['id'], [])['ok'] === false && (int) $p->find($adA, $lcdA)['qty'] === 10);
check('tolak perlu sebab', $t->close($adA, $r2['id'], 'rejected', '')['ok'] === false);
check('admin A tolak', $t->close($adA, $r2['id'], 'rejected', 'Stok tidak cukup')['ok'] && $t->find($owner, $r2['id'])['status'] === 'rejected');
$r3 = $t->request($stB, $A, $B, [$lcdA => 1]);
check('pengirim tidak boleh batal bagi pihak peminta', $t->close($adA, $r3['id'], 'cancelled', 'x')['ok'] === false);
check('peminta batal', $t->close($stB, $r3['id'], 'cancelled', 'Tak jadi')['ok']);
check('tindakan ikut peranan', FmTransfers::actions($adA, ['status' => 'requested', 'from_branch' => $A, 'to_branch' => $B]) === ['ship', 'reject']
    && FmTransfers::actions($stB, ['status' => 'shipped', 'from_branch' => $A, 'to_branch' => $B]) === ['receive']
    && FmTransfers::actions($stC, ['status' => 'shipped', 'from_branch' => $A, 'to_branch' => $B]) === []);
check('statistik', $p->stats($adA)['items'] >= 1);

// Kiraan stok (V2.09)
$sc = new FmStockCounts($db);
$tg = $p->create($adB, ['sku' => 'ZZ-TG', 'name' => 'TG Ujian', 'cost' => '2', 'price' => '15', 'qty' => '20', 'category' => 'accessory'])['id'];
$lcdB = (int) $dest[0]['id'];
check('kiraan: staf C tidak boleh mula untuk B', ($x = $sc->start($stC, $B))['ok'] && (int) $sc->find($owner, $x['id'])['branch_id'] === $C || !$x['ok']);
$db->exec("DELETE FROM fm_v2_stock_count_items WHERE count_id IN (SELECT id FROM fm_v2_stock_counts WHERE branch_id = $C)");
$db->exec("DELETE FROM fm_v2_stock_counts WHERE branch_id = $C");
$k = $sc->start($stB, $B, '', 'Hujung bulan');
check('kiraan: staf B mula kiraan', $k['ok']);
$kid = $k['id'];
check('kiraan: satu kiraan aktif setiap cawangan', $sc->start($adB, $B)['ok'] === false);
$rows = $sc->items($kid);
check('kiraan: gambaran stok sistem diambil', count($rows) === 3 && array_sum(array_column($rows, 'system_qty')) === 25);
$byPart = array_column($rows, 'id', 'part_id');
check('kiraan: kiraan buta untuk staf', !FmStockCounts::showSystem($stB, $sc->find($stB, $kid)) && FmStockCounts::showSystem($owner, $sc->find($owner, $kid)));
check('kiraan: staf C tidak nampak kiraan B', $sc->find($stC, $kid) === null && $sc->save($stC, $kid, [$byPart[$tg] => 1])['ok'] === false);
check('kiraan: simpan separuh', $sc->save($stB, $kid, [$byPart[$tg] => 17])['ok']);
check('kiraan: hantar ditolak jika belum lengkap', $sc->submit($stB, $kid)['ok'] === false);
check('kiraan: kuantiti negatif ditolak', $sc->save($stB, $kid, [$byPart[$lcdB] => -1])['ok'] === false);
$caseB = (int) array_key_first(array_diff_key($byPart, [$tg => 1, $lcdB => 1]));
$sc->save($stB, $kid, [$byPart[$lcdB] => 5, $byPart[$caseB] => 1]);
$p->adjust($adB, $tg, -2, 'Jual semasa kiraan');
check('kiraan: hantar', $sc->submit($stB, $kid)['ok'] && $sc->find($owner, $kid)['status'] === 'submitted');
check('kiraan: tidak boleh ubah selepas hantar', $sc->save($stB, $kid, [$byPart[$tg] => 20])['ok'] === false);
check('kiraan: admin tidak boleh lulus', $forbidden(fn () => $sc->approve($adB, $kid)));
check('kiraan: staf tidak boleh batal selepas hantar', $forbidden(fn () => $sc->cancel($stB, $kid, 'x')));
check('kiraan: kembalikan perlu sebab', $sc->reopen($owner, $kid, '')['ok'] === false);
check('kiraan: owner kembalikan', $sc->reopen($owner, $kid, 'Kira semula TG')['ok'] && $sc->find($owner, $kid)['status'] === 'open');
check('kiraan: hantar semula', $sc->submit($adB, $kid)['ok']);
check('kiraan: owner lulus', $sc->approve($owner, $kid, 'OK')['ok']);
check('kiraan: beza dilaras, jualan semasa kiraan kekal', (int) $p->find($owner, $tg)['qty'] === 15 && (int) $p->find($owner, $lcdB)['qty'] === 5);
check('kiraan: pergerakan count direkod', $p->movements($tg)[0]['reason'] === 'count' && (int) $p->movements($tg)[0]['qty_change'] === -3);
check('kiraan: tidak boleh lulus dua kali', $sc->approve($owner, $kid)['ok'] === false);
check('kiraan: senarai & beza', count(array_filter($sc->list($owner), fn ($x) => (int) $x['id'] === $kid && (int) $x['diff_lines'] === 2)) === 1);
$k2 = $sc->start($adB, $B, 'accessory');
check('kiraan: ikut kategori', $k2['ok'] && count($sc->items($k2['id'])) === 2);
check('kiraan: batal oleh admin semasa dikira', $sc->cancel($adB, $k2['id'], 'Silap kategori')['ok'] && $sc->find($owner, $k2['id'])['status'] === 'cancelled');
} finally {
    $cleanup();
}
fwrite(STDOUT, $failures === 0 ? "Semua lulus\n" : "$failures gagal\n");
exit($failures === 0 ? 0 : 1);
