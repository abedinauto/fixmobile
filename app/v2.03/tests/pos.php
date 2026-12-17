<?php
declare(strict_types=1);
// POS (V2.17). Ujian kebenaran tanpa DB; ujian penuh hanya pada DB TESTING (data rekaan "ZZ", dibuang semula).
ob_start();
require dirname(__DIR__) . '/private/pos.php';
$failures = 0;
function check(string $name, bool $cond): void { global $failures; fwrite(STDOUT, ($cond ? 'PASS ' : 'FAIL ') . $name . "\n"); $failures += $cond ? 0 : 1; }
check('staff boleh jual & refund, tidak boleh potongan', fm_can(['role' => 'staff', 'active' => 1], 'pos.sell') && !fm_can(['role' => 'staff', 'active' => 1], 'pos.discount') && fm_can(['role' => 'staff', 'active' => 1], 'pos.refund'));
check('admin boleh potongan & refund', fm_can(['role' => 'admin', 'active' => 1], 'pos.discount') && fm_can(['role' => 'admin', 'active' => 1], 'pos.refund'));
check('peranan lain tiada POS', !fm_can(['role' => 'x', 'active' => 1], 'pos.view'));
try { $db = db(); } catch (RuntimeException $ex) { fwrite(STDOUT, "SKIP integrasi POS: tiada config DB testing\n"); exit($failures === 0 ? 0 : 1); }
$cleanup = static function () use ($db): void {
    $br = "SELECT id FROM fm_v2_branches WHERE name LIKE 'ZZ Pos%'";
    $sl = "SELECT id FROM fm_v2_sales WHERE branch_id IN ($br)";
    foreach (["DELETE FROM fm_v2_sale_payments WHERE sale_id IN ($sl)", "DELETE FROM fm_v2_sale_items WHERE sale_id IN ($sl)", "DELETE FROM fm_v2_sales WHERE branch_id IN ($br)",
              "DELETE FROM fm_v2_part_movements WHERE part_id IN (SELECT id FROM fm_v2_parts WHERE branch_id IN ($br))", "DELETE FROM fm_v2_parts WHERE branch_id IN ($br)", "DELETE FROM fm_v2_items WHERE sku LIKE 'ZZ-%' AND id NOT IN (SELECT item_id FROM fm_v2_parts)",
              "DELETE FROM fm_v2_users WHERE username LIKE 'zz\\_pos\\_%'", "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ Pos%'"] as $sql) $db->exec($sql);
};
$cleanup();
try {
$db->exec("INSERT INTO fm_v2_branches (name) VALUES ('ZZ Pos A'), ('ZZ Pos B')");
$B1 = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Pos A'")->fetchColumn();
$B2 = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Pos B'")->fetchColumn();
$mk = static function (string $name, string $role, ?int $branch) use ($db): array {
    $db->prepare('INSERT INTO fm_v2_users (username, password_hash, role, branch_id) VALUES (?, ?, ?, ?)')->execute([$name, 'x', $role, $branch]);
    return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $branch, 'active' => 1];
};
$owner = $mk('zz_pos_owner', 'owner', null);
$a = $mk('zz_pos_staffa', 'staff', $B1);
$b = $mk('zz_pos_staffb', 'staff', $B2);
$adm = $mk('zz_pos_admina', 'admin', $B1);
$part = static function (int $branch, string $sku, string $name, string $cat, int $price, int $qty, ?string $barcode = null) use ($db): int {
    // V2.19: satu item induk setiap SKU (dikongsi cawangan) + baris stok cawangan.
    $db->prepare('INSERT IGNORE INTO fm_v2_items (sku, name, category, cost_sen, price_sen, barcode) VALUES (?, ?, ?, ?, ?, ?)')->execute([$sku, $name, $cat, intdiv($price, 2), $price, $barcode]);
    $st = $db->prepare('SELECT id FROM fm_v2_items WHERE sku = ?');
    $st->execute([$sku]);
    $db->prepare('INSERT INTO fm_v2_parts (branch_id, item_id, qty) VALUES (?, ?, ?)')->execute([$branch, (int) $st->fetchColumn(), $qty]);
    return (int) $db->lastInsertId();
};
$case = $part($B1, 'ZZ-CASE', 'ZZ Casing iPhone 13', 'accessory', 2500, 5, '9555000000011');
$phone = $part($B1, 'ZZ-PH', 'ZZ Redmi 12', 'phone', 59900, 1);
$other = $part($B2, 'ZZ-CASE', 'ZZ Casing B', 'accessory', 2500, 5);
$pos = new FmPos($db);
check('cawangan: staff ikut cawangan sendiri', $pos->branchFor($a, $B2) === $B1);
check('cawangan: owner pilih, tidak wujud ditolak', $pos->branchFor($owner, $B2) === $B2 && $pos->branchFor($owner, 999999) === null);
check('cari ikut barcode tepat', ($pos->search($a, $B1, '9555000000011')[0]['id'] ?? 0) == $case);
check('cari tidak nampak cawangan lain', !in_array($other, array_map('intval', array_column($pos->search($a, $B1, 'ZZ'), 'id')), true));
$cat = $pos->catalog($a, $B1, 'ZZ', 1);
check('katalog: cari ZZ, 2 item cawangan sendiri, had 12', $cat['total'] === 2 && count($cat['rows']) === 2 && !in_array($other, array_map('intval', array_column($cat['rows'], 'id')), true));
check('katalog tanpa carian + halaman luar julat dihadkan', ($pos->catalog($a, $B1, '', 999)['page'] ?? 0) >= 1 && $pos->catalog($a, $B1, '9555000000011', 1)['rows'][0]['id'] == $case);
check('katalog dirender: kad klik tambah + pager', str_contains(FmPosPages::sell($a, [], $B1, '', $cat['rows'], [], 'tok', [], '', '', 1, 1, 2), 'fm-picker-hit'));
$crow = $pos->catalog($a, $B1, 'ZZ', 1)['rows'];
$html = FmPosPages::sell($a, [['id' => $B1, 'name' => 'ZZ Pos A']], $B1, '', $crow, [], 'tok', [], '', '', 1, 1, 2);
$canReq = fm_can($a, 'transfer.request');
check('minta stok: pill butang bila stok <=2 sahaja', !$canReq || (str_contains($html, 'data-fm-dlg="fm-rq-' . $phone . '"') && !str_contains($html, 'data-fm-dlg="fm-rq-' . $case . '"') && str_contains($html, 'id="fm-rq-' . $phone . '"') && !str_contains($html, ' style=')));
check('minta stok: item tiada rekod Stor Utama ditolak, cawangan lain ditolak', !$pos->requestStock($a, $B1, $phone, 1, '')['ok'] && !$pos->requestStock($a, $B1, $other, 1, '')['ok'] && !$pos->requestStock($a, $B1, $phone, 0, '')['ok']);
check('troli abaikan item cawangan lain', count($pos->cartLines($B1, [$case => 1, $other => 1])) === 1);
$base = ['method' => 'cash', 'customer_name' => 'ZZ Ali', 'customer_phone' => '012-3456789'];
check('troli kosong ditolak', !$pos->checkout($a, $B1, [], $base)['ok']);
check('stok tidak cukup ditolak', !$pos->checkout($a, $B1, [$case => 6], $base)['ok']);
check('staff tidak boleh beri potongan', (function () use ($pos, $a, $B1, $case, $base): bool { try { $pos->checkout($a, $B1, [$case => 1], ['discount' => '1'] + $base); return false; } catch (FmForbidden) { return true; } })());
check('tunai kurang ditolak', !$pos->checkout($a, $B1, [$case => 2], ['tendered' => '49'] + $base)['ok']);
check('bukan tunai mesti tepat', !$pos->checkout($a, $B1, [$case => 2], ['method' => 'card', 'tendered' => '60'] + $base)['ok']);
check('IMEI tidak sah ditolak', !$pos->checkout($a, $B1, [$phone => 1], ['imei' => [$phone => 'x"<']] + $base)['ok']);
$r = $pos->checkout($a, $B1, [$case => 2, $phone => 1], ['tendered' => '750', 'imei' => [$phone => '861234567890123'], 'wdays' => [$phone => '180', $case => '7'], 'wextra' => [$phone => '365'], 'wprice' => [$phone => '100']] + $base);
check('jualan berjaya', $r['ok'] === true);
$s = $pos->find($a, $r['id']);
check('jumlah = 2x25 + 599 + waranti 100', (int) $s['total_sen'] === 74900);
check('baki wang dikira', $r['change_sen'] === 100);
check('no resit & telefon dinormalkan', (bool) preg_match('/^S\d{2}-0+' . $r['id'] . '$/', (string) $s['sale_no']) && $s['customer_phone'] === '0123456789');
check('stok ditolak', (int) $db->query("SELECT qty FROM fm_v2_parts WHERE id = $case")->fetchColumn() === 3 && (int) $db->query("SELECT qty FROM fm_v2_parts WHERE id = $phone")->fetchColumn() === 0);
check('pergerakan stok direkod', (int) $db->query("SELECT COUNT(*) FROM fm_v2_part_movements WHERE reason = 'sale' AND part_id IN ($case, $phone)")->fetchColumn() === 2);
$items = $pos->items($r['id']);
check('item simpan IMEI, waranti & kos', count($items) === 2 && in_array('861234567890123', array_column($items, 'imei'), true) && array_sum(array_map(static fn ($i) => (int) $i['unit_cost_sen'], $items)) > 0);
check('cawangan lain tidak nampak jualan', $pos->find($b, $r['id']) === null);
$d = $pos->day($a, date('Y-m-d'));
check('laporan harian: jumlah & kaedah', $d['total_sen'] === (int) $s['total_sen'] && ($d['by_method']['cash'] ?? 0) === (int) $s['total_sen']);
check('laporan cari IMEI', count($pos->day($a, date('Y-m-d'), 0, '86123456')['rows']) === 1);
$r2 = $pos->checkout($adm, $B1, [$case => 1], ['discount' => '5', 'method' => 'tng', 'tendered' => '20', 'reference' => 'TNG123'] + $base);
check('admin potongan + e-wallet', $r2['ok'] && (int) $pos->find($adm, $r2['id'])['total_sen'] === 2000);
check('potongan lebih dari jumlah ditolak', !$pos->checkout($adm, $B1, [$case => 1], ['discount' => '30'] + $base)['ok']);
check('staff cawangan lain tidak boleh refund jualan ini', !$pos->refund($b, $r2['id'], 'x', 'cash')['ok'] && $pos->find($adm, $r2['id'])['status'] === 'paid');
check('refund perlu sebab', !$pos->refund($adm, $r2['id'], ' ', 'cash')['ok']);
check('refund berjaya, unit masuk Stok Rosak (stok jualan tidak bertambah)', $pos->refund($adm, $r2['id'], 'Rosak', 'tng')['ok'] && (int) $db->query("SELECT qty FROM fm_v2_parts WHERE id = $case")->fetchColumn() === 2 && (int) $db->query("SELECT defect_qty FROM fm_v2_parts WHERE id = $case")->fetchColumn() === 1);
check('refund dua kali ditolak', !$pos->refund($adm, $r2['id'], 'Lagi', 'cash')['ok']);
$d = $pos->day($adm, date('Y-m-d'));
check('laporan: refund diasingkan', $d['refund_sen'] === 2000 && $d['total_sen'] === (int) $s['total_sen']);
$rec = FmPosPages::receipt($pos->find($adm, $r2['id']), $pos->items($r2['id']), $pos->payments($r2['id']));
check('resit: no, potongan, refund', str_contains($rec, (string) $pos->find($adm, $r2['id'])['sale_no']) && str_contains($rec, 'Potongan') && str_contains($rec, 'REFUND'));
$rec1 = FmPosPages::receipt($s, $pos->items($r['id']), $pos->payments($r['id']));
check('resit: IMEI & waranti', str_contains($rec1, '861234567890123') && str_contains($rec1, 'Waranti 6 bulan +12 bulan'));
    $partItem = $part($B1, 'ZZ-ALAT', 'ZZ Alat Ganti LCD', 'part', 8000, 4);
check('katalog Opay tidak papar kategori alat ganti', !in_array($partItem, array_map('intval', array_column($pos->catalog($a, $B1, 'ZZ', 1)['rows'], 'id')), true) && $pos->catalog($a, $B1, 'ZZ Alat', 1)['total'] === 0);
$pcs = $part($B1, 'ZZ-CASHIER', 'ZZ Juruwang Item', 'accessory', 1000, 5);
$cl = $pos->cashiers($a, $B1);
check('juruwang: senarai ada staf cawangan sendiri, bukan cawangan lain', isset($cl[$a['id']], $cl[$adm['id']]) && !isset($cl[$b['id']]));
$rc = $pos->checkout($a, $B1, [$pcs => 1], ['cashier_id' => (string) $adm['id'], 'method' => 'cash'] + $base);
check('juruwang pilihan disimpan, tetap direkod oleh staf semasa', $rc['ok'] && (int) $pos->find($a, $rc['id'])['cashier_id'] === (int) $adm['id'] && (int) $pos->find($a, $rc['id'])['created_by'] === (int) $a['id'] && $pos->find($a, $rc['id'])['cashier'] === 'zz_pos_admina');
$rd = $pos->checkout($a, $B1, [$pcs => 1], ['method' => 'cash'] + $base);
check('juruwang lalai = pengguna semasa', $rd['ok'] && (int) $pos->find($a, $rd['id'])['cashier_id'] === (int) $a['id']);
check('juruwang cawangan lain ditolak', !$pos->checkout($a, $B1, [$pcs => 1], ['cashier_id' => (string) $b['id'], 'method' => 'cash'] + $base)['ok']);
check('borang Bayaran: dropdown Juruwang, tiada medan terminal/rujukan', (function () use ($a, $B1, $crow, $cl): bool { $h = FmPosPages::sell($a, [['id' => $B1, 'name' => 'ZZ Pos A']], $B1, '', $crow, [['id' => 1, 'sku' => 'S', 'name' => 'X', 'category' => 'accessory', 'price_sen' => 100, 'cost_sen' => 50, 'qty' => 1, 'available' => 3]], 'tok', [], '', '', 1, 1, 2, 'grid', $cl); return str_contains($h, 'name="cashier_id"') && str_contains($h, 'selected') && !str_contains($h, 'name="reference"') && !str_contains($h, 'Terminal'); })());
$pp = $part($B1, 'ZZ-PRICE', 'ZZ Harga Ubah', 'accessory', 3000, 5);
$rp = $pos->checkout($adm, $B1, [$pp => 1], ['uprice' => [$pp => '12.50'], 'method' => 'cash'] + $base);
check('harga ubahan oleh admin disimpan (RM12.50)', $rp['ok'] && (int) $pos->find($adm, $rp['id'])['total_sen'] === 1250 && (int) $pos->items($rp['id'])[0]['unit_price_sen'] === 1250);
check('harga ubahan tidak sah ditolak', !$pos->checkout($adm, $B1, [$pp => 1], ['uprice' => [$pp => 'abc'], 'method' => 'cash'] + $base)['ok']);
$rs = $pos->checkout($a, $B1, [$pp => 1], ['uprice' => [$pp => '1.00'], 'method' => 'cash'] + $base);
check('staff (jurujual) boleh ubah harga item', $rs['ok'] && (int) $pos->find($a, $rs['id'])['total_sen'] === 100);
check('applyPrices menggantikan harga baris', FmPos::applyPrices([['id' => 7, 'price_sen' => 100, 'qty' => 1]], [7 => 250])[0]['price_sen'] === 250);
$pw = $part($B1, 'ZZ-WARR', 'ZZ Waranti Baris', 'accessory', 2000, 9);
$rw = $pos->checkout($a, $B1, [$pw => 1], ['lw' => [$pw => '3'], 'method' => 'cash'] + $base);
$wi = $rw['ok'] ? $pos->items($rw['id'])[0] : [];
check('waranti baris 3 bulan = 90 hari, dipapar "3 bulan"', $rw['ok'] && (int) $wi['warranty_days'] === 90 && FmRepairPages::warrantyText($wi) === '3 bulan');
$rw2 = $pos->checkout($a, $B1, [$pw => 1], ['lw' => [$pw => '99'], 'method' => 'cash'] + $base);
check('waranti 1 minggu = 7 hari', $rw2['ok'] && (int) $pos->items($rw2['id'])[0]['warranty_days'] === 7);
$rw3 = $pos->checkout($a, $B1, [$pw => 1], ['lw' => [$pw => '12'], 'method' => 'cash'] + $base);
check('waranti 12 bulan = 365 hari "12 bulan"', $rw3['ok'] && FmRepairPages::warrantyText($pos->items($rw3['id'])[0]) === '12 bulan');
check('waranti baris tidak sah ditolak', !$pos->checkout($a, $B1, [$pw => 1], ['lw' => [$pw => '7'], 'method' => 'cash'] + $base)['ok']);
$rw4 = $pos->checkout($a, $B1, [$pw => 1], ['method' => 'cash'] + $base);
check('tanpa pilihan waranti = Tiada waranti', $rw4['ok'] && FmRepairPages::warrantyText($pos->items($rw4['id'])[0]) === 'Tiada waranti');
// V2.87 refund per item
$ra = $part($B1, 'ZZ-RFA', 'ZZ Refund A', 'accessory', 3000, 10);
$rb = $part($B1, 'ZZ-RFB', 'ZZ Refund B', 'accessory', 2000, 10);
$sa = $pos->checkout($adm, $B1, [$ra => 2, $rb => 1], ['discount' => '10', 'method' => 'cash'] + $base);
$sid = (int) $sa['id']; $itA = 0; $itB = 0;
foreach ($pos->items($sid) as $x) { if ((int) $x['part_id'] === $ra) $itA = (int) $x['id']; else $itB = (int) $x['id']; }
check('jualan refund-item: jumlah 80 (RM80 - RM10 potongan)', (int) $pos->find($adm, $sid)['total_sen'] === 7000);
check('staff cawangan lain tidak boleh refund item', !$pos->refundItem($b, $sid, $itA, 1, 'x', 'cash')['ok']);
check('refund item perlu sebab', !$pos->refundItem($adm, $sid, $itA, 1, ' ', 'cash')['ok']);
check('refund item melebihi baki ditolak', !$pos->refundItem($adm, $sid, $itA, 3, 'x', 'cash')['ok']);
check('refund item kepunyaan jualan lain ditolak', !$pos->refundItem($adm, $sid, 999999, 1, 'x', 'cash')['ok']);
$q0 = (int) $db->query("SELECT qty FROM fm_v2_parts WHERE id = $ra")->fetchColumn();
$f1 = $pos->refundItem($adm, $sid, $itA, 1, 'Rosak', 'cash');
check('refund 1 unit A: RM30 x 70/80 = RM26.25, Stok Rosak +1, jualan masih paid', $f1['ok'] && $f1['amount_sen'] === 2625 && !$f1['done'] && (int) $db->query("SELECT qty FROM fm_v2_parts WHERE id = $ra")->fetchColumn() === $q0 && (int) $db->query("SELECT defect_qty FROM fm_v2_parts WHERE id = $ra")->fetchColumn() === 1 && $pos->find($adm, $sid)['status'] === 'paid');
$dday = $pos->day($adm, date('Y-m-d'), 0, '');
$myRow = array_values(array_filter($dday['rows'], static fn (array $r): bool => (int) $r['id'] === $sid))[0] ?? [];
check('laporan: refund sebahagian dikira bersih', (int) ($myRow['refunded_sen'] ?? 0) === 2625 && $dday['refund_sen'] >= 2625);
$wh = $pos->refund($adm, $sid, 'Baki', 'cash');
$sumRef = (int) $db->query("SELECT SUM(amount_sen) FROM fm_v2_sale_payments WHERE sale_id = $sid AND type = 'refund'")->fetchColumn();
check('refund semua baki: jumlah bayar balik = jumlah jualan tepat, status refunded', $wh['ok'] && $sumRef === 7000 && $pos->find($adm, $sid)['status'] === 'refunded');
check('refund semua baki: semua unit masuk Stok Rosak (tiada kiraan berganda)', (int) $db->query("SELECT defect_qty FROM fm_v2_parts WHERE id = $ra")->fetchColumn() === 2 && (int) $db->query("SELECT defect_qty FROM fm_v2_parts WHERE id = $rb")->fetchColumn() === 1 && (int) $db->query("SELECT qty FROM fm_v2_parts WHERE id = $rb")->fetchColumn() === 9);
$sb = $pos->checkout($adm, $B1, [$ra => 2], ['method' => 'cash'] + $base);
$ibs = $pos->items((int) $sb['id'])[0]['id'];
$g1 = $pos->refundItem($adm, (int) $sb['id'], (int) $ibs, 1, 'a', 'cash');
$g2 = $pos->refundItem($adm, (int) $sb['id'], (int) $ibs, 1, 'b', 'cash');
check('refund item unit terakhir menutup jualan (status refunded, jumlah penuh)', $g1['ok'] && $g2['ok'] && $g2['done'] && $g1['amount_sen'] + $g2['amount_sen'] === 6000 && $pos->find($adm, (int) $sb['id'])['status'] === 'refunded');
check('refund item selepas refunded ditolak', !$pos->refundItem($adm, (int) $sb['id'], (int) $ibs, 1, 'c', 'cash')['ok']);
// V2.88 senarai jualan 10 setiap halaman
$many = $pos->day($adm, date('Y-m-d'), 0, '');
$manyRows = $many['rows'];
while (count($manyRows) < 25) { $manyRows[] = $manyRows[0]; }
$many['rows'] = $manyRows;
$p1 = FmPosPages::sales($adm, $many, date('Y-m-d'), 0, '', [], 'tok', 1);
$p3 = FmPosPages::sales($adm, $many, date('Y-m-d'), 0, '', [], 'tok', 3);
check('senarai jualan: 10 baris halaman 1, pager ada', preg_match_all('/<tr(?: class="is-refund")?><td><a href="pos\.php\?id=/', $p1) === 10 && str_contains($p1, 'fm-pager-round') && str_contains($p1, 'pg=2'));
$twoRow = $many['rows'][0]; $twoRow['items'] = [['code' => 'AAA1', 'id' => 1, 'name' => 'x', 'qty' => 1, 'unit_price_sen' => 100, 'warranty_days' => 0, 'warranty_extra_days' => 0, 'warranty_extra_sen' => 0], ['code' => 'BBB2', 'id' => 2, 'name' => 'y', 'qty' => 1, 'unit_price_sen' => 100, 'warranty_days' => 0, 'warranty_extra_days' => 0, 'warranty_extra_sen' => 0]];
$tr = FmPosPages::sales($adm, ['rows' => [$twoRow]] + $many, date('Y-m-d'), 0, '', [], 'tok', 1);
check('senarai jualan: kod item satu di bawah yang lain', str_contains($tr, 'AAA1<br>BBB2') && !str_contains($tr, 'AAA1, BBB2'));
check('senarai jualan: halaman 3 = 5 baris (25 jumlah)', preg_match_all('/<tr(?: class="is-refund")?><td><a href="pos\.php\?id=/', $p3) === 5);
$dd = $pos->day($adm, date('Y-m-d'), 0, '');
$withItems = array_values(array_filter($dd['rows'], static fn (array $r): bool => !empty($r['items'])));
check('senarai jualan: baris ada butiran item untuk pop-up', count($withItems) > 0 && isset($withItems[0]['items'][0]['code'], $withItems[0]['items'][0]['name']));
$htmlList = FmPosPages::sales($adm, $dd, date('Y-m-d'), 0, '', [], 'tok');
check('senarai jualan: lajur Item = kod, pop-up + borang refund ada', str_contains($htmlList, 'data-fm-dlg="fm-rq-') && str_contains($htmlList, 'name="do" value="refund_item"') && !str_contains($htmlList, '>HYDROGEL'));
// V2.91 staf cawangan sendiri boleh refund
$sf = $pos->checkout($a, $B1, [$ra => 1], ['method' => 'cash'] + $base);
$sfl = $pos->day($a, date('Y-m-d'), 0, '');
check('staf: jualan sendiri dipapar dengan butang refund', $sf['ok'] && str_contains(FmPosPages::sales($a, $sfl, date('Y-m-d'), 0, '', [], 'tok'), 'name="do" value="refund_item"'));
check('staf cawangan sendiri refund penuh berjaya', $pos->refund($a, (int) $sf['id'], 'Pelanggan tukar fikiran', 'cash')['ok'] && $pos->find($adm, (int) $sf['id'])['status'] === 'refunded');
// V2.92 Ganti stok Ya = unit pengganti, stok baik ditolak; unit dipulangkan tetap masuk Stok Rosak
$rg = $part($B1, 'ZZ-RFG', 'ZZ Refund G', 'accessory', 1000, 5);
$sg = $pos->checkout($adm, $B1, [$rg => 2], ['method' => 'cash'] + $base);
$itG = (int) $pos->items((int) $sg['id'])[0]['id'];
$qG = static fn (string $c): int => (int) $db->query("SELECT $c FROM fm_v2_parts WHERE id = $rg")->fetchColumn();
check('refund item Ganti stok Tidak: Stok Rosak +1, stok baik tidak berubah', $pos->refundItem($adm, (int) $sg['id'], $itG, 1, 'Rosak', 'cash')['ok'] && $qG('qty') === 3 && $qG('defect_qty') === 1);
check('refund item Ganti stok Ya: Stok Rosak +1 dan stok baik -1', $pos->refundItem($adm, (int) $sg['id'], $itG, 1, 'Tukar unit', 'cash', true)['ok'] && $qG('qty') === 2 && $qG('defect_qty') === 2);
$db->exec("UPDATE fm_v2_parts SET qty = 0 WHERE id = $rg");
$sg2 = $pos->checkout($adm, $B1, [$part($B1, 'ZZ-RFH', 'ZZ Refund H', 'accessory', 1000, 1) => 1], ['method' => 'cash'] + $base);
$itH = (int) $pos->items((int) $sg2['id'])[0]['id'];
$partH = (int) $pos->items((int) $sg2['id'])[0]['part_id'];
check('refund item Ganti stok Ya ditolak bila stok pengganti tiada (tiada perubahan)', !$pos->refundItem($adm, (int) $sg2['id'], $itH, 1, 'Tukar', 'cash', true)['ok'] && (int) $db->query("SELECT defect_qty FROM fm_v2_parts WHERE id = $partH")->fetchColumn() === 0 && $pos->find($adm, (int) $sg2['id'])['status'] === 'paid');
// V2.95 Bank Receipt pada senarai jualan Opay: hanya bayaran bukan tunai, fail di luar public, ikut skop cawangan
$sbc = $pos->checkout($adm, $B1, [$ra => 1], ['method' => 'tng', 'tendered' => '30', 'reference' => 'TNG9'] + $base);
$scash = $pos->checkout($adm, $B1, [$ra => 1], ['method' => 'cash'] + $base);
$bdd = $pos->day($adm, date('Y-m-d'), 0, '');
$bh = FmPosPages::sales($adm, $bdd, date('Y-m-d'), 0, '', [], 'tok', 1);
$rowBy = static fn (string $html, string $no): string => (preg_match('~<tr><td><a href="pos\.php\?id=\d+">' . preg_quote($no, '~') . '</a>(?:(?!</tr>).)*</tr>~s', $html, $m) ? $m[0] : '');
$noOf = static fn (int $id): string => (string) $pos->find($adm, $id)['sale_no'];
check('Bank Receipt jualan: lajur ada', str_contains($bh, '>Bank Receipt<'));
check('Bank Receipt jualan: tunai tiada butang, e-wallet ada butang muat naik', !str_contains($rowBy($bh, $noOf((int) $scash['id'])), 'name="receipt"') && str_contains($rowBy($bh, $noOf((int) $sbc['id'])), 'name="receipt"') && str_contains($rowBy($bh, $noOf((int) $sbc['id'])), 'data-fm-autosubmit'));
check('Bank Receipt jualan: tiada fail ditolak, tunai ditolak', !$pos->setBankReceipt($adm, (int) $sbc['id'], null)['ok'] && !$pos->setBankReceipt($adm, (int) $scash['id'], ['error' => UPLOAD_ERR_NO_FILE])['ok']);
$bdir = FmRepair::bankReceiptDir(); @mkdir($bdir, 0700, true);
$bfn = bin2hex(random_bytes(16)) . '.png';
file_put_contents($bdir . '/' . $bfn, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
$db->prepare('UPDATE fm_v2_sales SET bank_receipt = ? WHERE id = ?')->execute([$bfn, (int) $sbc['id']]);
$bh2 = FmPosPages::sales($adm, $pos->day($adm, date('Y-m-d'), 0, ''), date('Y-m-d'), 0, '', [], 'tok', 1);
check('Bank Receipt jualan: gambar buka dalam pop-up di halaman sama', str_contains($bh2, 'data-fm-bank="fm-bk-s' . (int) $sbc['id'] . '"') && str_contains($bh2, 'id="fm-bk-s' . (int) $sbc['id'] . '"') && str_contains($bh2, 'data-src="pos.php?receipt=' . (int) $sbc['id'] . '"'));
check('Bank Receipt jualan: gambar kecil dipapar', str_contains($rowBy($bh2, $noOf((int) $sbc['id'])), 'pos.php?receipt=' . (int) $sbc['id']));
$eo = $pos->ownerEdit($owner, (int) $sbc['id'], ['customer_name' => 'ZZ Ali', 'customer_phone' => '0123456789', 'note' => 'nota', 'reason' => 'salah nama', 'method' => 'cash']);
check('owner edit jualan: pelanggan + kaedah disimpan, jejak pada nota', $eo['ok'] && (string) $db->query('SELECT customer_name FROM fm_v2_sales WHERE id = ' . (int) $sbc['id'])->fetchColumn() === 'ZZ Ali' && str_contains((string) $db->query('SELECT note FROM fm_v2_sales WHERE id = ' . (int) $sbc['id'])->fetchColumn(), 'Edit owner') && (string) $db->query("SELECT method FROM fm_v2_sale_payments WHERE sale_id = " . (int) $sbc['id'] . " AND type = 'payment'")->fetchColumn() === 'cash');
check('owner edit jualan: admin ditolak, tanpa alasan ditolak', !$pos->ownerEdit($adm, (int) $sbc['id'], ['reason' => 'x'])['ok'] && !$pos->ownerEdit($owner, (int) $sbc['id'], ['customer_name' => 'Q'])['ok']);
$bf = $pos->bankReceiptFile($adm, (int) $sbc['id']);
check('Bank Receipt jualan: fail dibaca, bukan di public; staf cawangan lain tidak boleh (IDOR)', $bf !== null && $bf['mime'] === 'image/png' && !str_contains($bf['path'], '/public/') && $pos->bankReceiptFile($b, (int) $sbc['id']) === null && !$pos->setBankReceipt($b, (int) $sbc['id'], ['error' => UPLOAD_ERR_NO_FILE])['ok']);
@unlink($bdir . '/' . $bfn);
} finally {
    $cleanup();
}
exit($failures === 0 ? 0 : 1);
