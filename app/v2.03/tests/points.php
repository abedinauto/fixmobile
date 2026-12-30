<?php
declare(strict_types=1);
// V2.320 Point pelanggan. Ujian tanpa DB; ujian penuh hanya pada DB TESTING (data rekaan "ZZ", dibuang semula).
ob_start();
require dirname(__DIR__) . '/private/pos.php';
$failures = 0;
function check(string $name, bool $cond): void { global $failures; fwrite(STDOUT, ($cond ? 'PASS ' : 'FAIL ') . $name . "\n"); $failures += $cond ? 0 : 1; }
$qm = FmQr::matrix('https://dev.fixmobile.my/akaun.php?d=0123456789&k=0123456789abcdef0123');
check('QR: versi 5 (37 modul), tiga corak pencari, modul gelap tetap', $qm !== null && count($qm) === 37 && $qm[3][3] && $qm[3][33] && $qm[33][3] && !$qm[1][1] && $qm[29][8]);
check('QR: SVG sebaris tanpa style/skrip, teks terlalu panjang ditolak', !str_contains(FmQr::svg('abc'), 'style=') && !str_contains(FmQr::svg('abc'), '<script') && FmQr::svg(str_repeat('x', 300)) === '' && FmQr::svg('abc') === FmQr::svg('abc'));
check('telefon dinormalkan', FmPoints::normPhone('012-345 6789') === '0123456789' && FmPoints::normPhone('+60123456789') === '0123456789' && FmPoints::normPhone('60123456789') === '0123456789');
check('telefon tidak sah ditolak', FmPoints::normPhone('8') === null && FmPoints::normPhone('') === null && FmPoints::normPhone(null) === null && FmPoints::normPhone('0312345678') === null && FmPoints::normPhone('01234') === null);
$R = FmPoints::DEFAULTS;
check('RM30 = 300 point, RM500 = 5000 (had), RM9.99 = 90, negatif 0', FmPoints::pointsFor(3000, $R) === 300 && FmPoints::pointsFor(50000, $R) === 5000 && FmPoints::pointsFor(99999999, $R) === 5000 && FmPoints::pointsFor(999, $R) === 90 && FmPoints::pointsFor(-5, $R) === 0);
check('admin boleh urus tebusan, staf biasa disekat, owner sahaja laras/tetapan', !fm_can(['role' => 'staff', 'active' => 1], 'point.manage') && fm_can(['role' => 'admin', 'active' => 1], 'point.manage') && !fm_can(['role' => 'x', 'active' => 1], 'point.manage'));
try { $db = db(); } catch (RuntimeException $ex) { fwrite(STDOUT, "SKIP integrasi point: tiada config DB testing\n"); exit($failures === 0 ? 0 : 1); }
$P1 = '01999900001';
$P2 = '01999900002';
$cleanup = static function () use ($db): void {
    // Termasuk pelanggan rekaan 'ZZ ...' yang dicipta oleh ujian POS/Repair lain melalui cangkuk point.
    $cu = "SELECT id FROM fm_v2_customers WHERE legacy_id IS NULL AND (phone LIKE '0199990000%' OR name LIKE 'ZZ%')";
    $br = "SELECT id FROM fm_v2_branches WHERE name LIKE 'ZZ Pt%'";
    foreach (["DELETE FROM fm_v2_warranty_acts WHERE customer_id IN ($cu)", "DELETE FROM fm_v2_point_redemptions WHERE customer_id IN ($cu)", "DELETE FROM fm_v2_point_ledger WHERE customer_id IN ($cu)", "DELETE FROM fm_v2_customers WHERE legacy_id IS NULL AND (phone LIKE '0199990000%' OR name LIKE 'ZZ%')",
              "DELETE FROM fm_v2_repair_history WHERE repair_id IN (SELECT id FROM fm_v2_repairs WHERE branch_id IN ($br))", "DELETE FROM fm_v2_repair_assignments WHERE repair_id IN (SELECT id FROM fm_v2_repairs WHERE branch_id IN ($br))", "DELETE FROM fm_v2_repairs WHERE parent_id IS NOT NULL AND branch_id IN ($br)",
              "DELETE FROM fm_v2_repair_parts WHERE repair_id IN (SELECT id FROM fm_v2_repairs WHERE branch_id IN ($br))", "DELETE FROM fm_v2_repair_payments WHERE repair_id IN (SELECT id FROM fm_v2_repairs WHERE branch_id IN ($br))", "DELETE FROM fm_v2_repairs WHERE branch_id IN ($br)",
              "DELETE FROM fm_v2_sale_payments WHERE sale_id IN (SELECT id FROM fm_v2_sales WHERE branch_id IN ($br))", "DELETE FROM fm_v2_sale_items WHERE sale_id IN (SELECT id FROM fm_v2_sales WHERE branch_id IN ($br))", "DELETE FROM fm_v2_sales WHERE branch_id IN ($br)",
              "DELETE FROM fm_v2_part_movements WHERE part_id IN (SELECT id FROM fm_v2_parts WHERE branch_id IN ($br))", "DELETE FROM fm_v2_parts WHERE branch_id IN ($br)", "DELETE FROM fm_v2_items WHERE sku LIKE 'ZZPT-%'",
              "DELETE FROM fm_v2_staff_profiles WHERE user_id IN (SELECT id FROM fm_v2_users WHERE username LIKE 'zz\\_pt\\_%')", "DELETE FROM fm_v2_users WHERE username LIKE 'zz\\_pt\\_%'", "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ Pt%'"] as $sql) $db->exec($sql);
};
$cleanup();
try {
$db->exec("INSERT INTO fm_v2_branches (name) VALUES ('ZZ Pt A'), ('ZZ Pt B')");
$B1 = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Pt A'")->fetchColumn();
$B2 = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Pt B'")->fetchColumn();
$mk = static function (string $name, string $role, ?int $branch) use ($db): array {
    $db->prepare('INSERT INTO fm_v2_users (username, password_hash, role, branch_id) VALUES (?, ?, ?, ?)')->execute([$name, 'x', $role, $branch]);
    return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $branch, 'active' => 1, 'username' => $name];
};
$owner = $mk('zz_pt_owner', 'owner', null);
$sa = $mk('zz_pt_sa', 'staff', $B1);
$sb = $mk('zz_pt_sb', 'staff', $B2);
foreach ([$sa, $sb] as $cu) $db->prepare("INSERT INTO fm_v2_staff_profiles (user_id, full_name, position) VALUES (?, ?, 'counter')")->execute([$cu['id'], 'ZZ Kaunter ' . $cu['id']]);
$snorm = $mk('zz_pt_sn', 'staff', $B1);
$db->prepare("INSERT INTO fm_v2_staff_profiles (user_id, full_name, position) VALUES (?, 'ZZ Staf', 'technician')")->execute([$snorm['id']]);
check('akaun Kaunter boleh urus tebusan, staf biasa (bukan Kaunter) disekat', fm_can($sa, 'point.manage') && !fm_can($snorm, 'point.manage') && fm_can(['role' => 'admin', 'active' => 1], 'point.manage'));
$item = static function (string $sku, string $name, int $price, int $pointshop, int $point, int $wm = 0) use ($db): int {
    $db->prepare('INSERT INTO fm_v2_items (sku, name, category, cost_sen, price_sen, pointshop, point, warranty_months) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([$sku, $name, 'accessory', intdiv($price, 2), $price, $pointshop, $point, $wm]);
    return (int) $db->lastInsertId();
};
$part = static function (int $branch, int $itemId, int $qty) use ($db): int {
    $db->prepare('INSERT INTO fm_v2_parts (branch_id, item_id, qty) VALUES (?, ?, ?)')->execute([$branch, $itemId, $qty]);
    return (int) $db->lastInsertId();
};
$iCase = $item('ZZPT-CASE', 'ZZ Casing', 2500, 0, 0);
$iGift = $item('ZZPT-GIFT', 'ZZ Tempered glass hadiah', 500, 1, 1500);
$iBig = $item('ZZPT-BIG', 'ZZ Power bank hadiah', 4000, 1, 20000);
$iWar = $item('ZZPT-WAR', 'ZZ Telefon waranti 12', 59900, 0, 0, 12);
$pCase = $part($B1, $iCase, 50);
$pGift = $part($B1, $iGift, 2);
$pBig = $part($B1, $iBig, 1);
$pWar = $part($B1, $iWar, 5);
$pts = new FmPoints($db);
$pos = new FmPos($db);

// --- kumpul lewat jualan Opay sebenar (cangkuk checkout/refund)
$res = $pos->checkout($sa, $B1, [$pCase => 2], ['customer_name' => 'ZZ Pelanggan', 'customer_phone' => '019-9990 0001', 'method' => 'cash', 'tendered' => '50.00']);
check('checkout jualan RM50 berjaya', $res['ok'] === true);
$saleId = (int) $res['id'];
$c1 = $pts->customerByPhone($P1);
check('pelanggan dicipta ikut telefon dinormalkan, tiada kata laluan', $c1 !== null && $c1['password_hash'] === null && $c1['name'] === 'ZZ Pelanggan');
$cid = (int) $c1['id'];
check('RM50 = 500 point', $pts->balance($cid)['total'] === 500);
$pts->reconcileSale($saleId); $pts->reconcileSale($saleId);
check('reconcile berulang tidak gandakan point', $pts->balance($cid)['total'] === 500);
$r2 = $pos->checkout($sa, $B1, [$pCase => 1], ['customer_phone' => $P2, 'method' => 'cash']);
$ref = $pos->refund($sa, (int) $r2['id'], 'ujian', 'cash');
check('refund penuh menarik balik point', $ref['ok'] === true && $pts->balance((int) $pts->customerByPhone($P2)['id'])['total'] === 0);
$ri = $pos->refundItem($sa, $saleId, (int) $pos->items($saleId)[0]['id'], 1, 'ujian', 'cash');
check('refund separuh (1 daripada 2 unit) tarik balik separuh point', $ri['ok'] === true && $pts->balance($cid)['total'] === 250);
$ri2 = $pos->checkout($sa, $B1, [$pCase => 1], ['method' => 'cash']);
check('jualan tanpa telefon tiada point', $ri2['ok'] === true);

// --- repair: hanya bila dibayar penuh
$db->prepare("INSERT INTO fm_v2_repairs (branch_id, customer_name, customer_phone, device_brand, device_model, issue, labour_sen, status, created_by) VALUES (?, 'ZZ', ?, 'X', 'Y', 'lcd', 20000, 'repairing', ?)")->execute([$B1, '+6' . $P1, $sa['id']]);
$rid = (int) $db->lastInsertId();
$pay = static function (string $type, int $sen) use ($db, $rid, $sa): void { $db->prepare('INSERT INTO fm_v2_repair_payments (repair_id, type, method, amount_sen, created_by) VALUES (?, ?, ?, ?, ?)')->execute([$rid, $type, 'cash', $sen, $sa['id']]); };
$pay('payment', 10000); $pts->reconcileRepair($rid);
check('bayaran separa tiada point', $pts->balance($cid)['total'] === 250);
$pay('payment', 10000); $pts->reconcileRepair($rid);
check('bayaran penuh RM200 = 2000 point', $pts->balance($cid)['total'] === 2250);
$pay('refund', 5000); $pts->reconcileRepair($rid);
check('refund selepas bayar penuh: baki tak sifar, point ditarik balik', $pts->balance($cid)['total'] === 250);

// --- tebus hadiah
$db->prepare("INSERT INTO fm_v2_point_ledger (customer_id, kind, points, note) VALUES (?, 'adjust', 5000, 'ujian')")->execute([$cid]);
check('baki 5250 sebelum tebus', $pts->balance($cid)['total'] === 5250);
$rq = $pts->request($cid, $iGift, $B1);
check('mohon tebus berjaya, point ditahan, belum ditolak', $rq['ok'] === true && $pts->balance($cid)['held'] === 1500 && $pts->balance($cid)['available'] === 3750 && $pts->balance($cid)['total'] === 5250);
check('hadiah melebihi point ditolak', $pts->request($cid, $iBig, $B1)['ok'] === false);
check('hadiah bukan Pointshop ditolak', $pts->request($cid, $iCase, $B1)['ok'] === false);
check('cawangan tanpa stok ditolak', $pts->request($cid, $iGift, $B2)['ok'] === false);
check('cawangan tidak sah ditolak', $pts->request($cid, $iGift, 999999)['ok'] === false);
$rq2 = $pts->request($cid, $iGift, $B1);
check('stok hadiah 2: tebusan kedua diterima, ketiga ditolak (stok ditahan)', $rq2['ok'] === true && $pts->request($cid, $iGift, $B1)['ok'] === false);
check('pelanggan lain tidak boleh batal tebusan orang', $pts->cancel($cid + 99999, (int) $rq2['id'])['ok'] === false);
check('pelanggan batal tebusan sendiri, point dilepas', $pts->cancel($cid, (int) $rq2['id'])['ok'] === true && $pts->balance($cid)['held'] === 1500);
check('staf cawangan lain tidak boleh sahkan', $pts->confirm($sb, (int) $rq['id'])['ok'] === false);
$cf = $pts->confirm($sa, (int) $rq['id']);
$stock = (int) $db->query("SELECT qty FROM fm_v2_parts WHERE id = $pGift")->fetchColumn();
check('sahkan: point ditolak 1500, stok ditolak 1', $cf['ok'] === true && $pts->balance($cid)['total'] === 3750 && $stock === 1);
check('sahkan dua kali tidak menolak dua kali', $pts->confirm($sa, (int) $rq['id'])['ok'] === false && $pts->balance($cid)['total'] === 3750);
$rq3 = $pts->request($cid, $iGift, $B1);
$rj = $pts->reject($sa, (int) $rq3['id'], '');
check('tolak wajib ada sebab', $rj['ok'] === false);
check('tolak dengan sebab melepaskan point', $pts->reject($sa, (int) $rq3['id'], 'stok rosak')['ok'] === true && $pts->balance($cid)['held'] === 0);
$rq4 = $pts->request($cid, $iGift, $B1);
$db->exec('UPDATE fm_v2_parts SET qty = 0 WHERE id = ' . $pGift);
check('sahkan tanpa stok gagal, point tak ditolak', $pts->confirm($sa, (int) $rq4['id'])['ok'] === false && $pts->balance($cid)['total'] === 3750);
$db->exec("UPDATE fm_v2_point_redemptions SET expires_at = '2000-01-01 00:00:00' WHERE id = " . (int) $rq4['id']);
check('tebusan tak diambil tamat sendiri, point dilepas', $pts->mine($cid)[0]['status'] === 'expired' && $pts->balance($cid)['held'] === 0);
check('senarai staf: staf hanya nampak cawangan sendiri', count($pts->pending($sb, 'all')) === 0 && count($pts->pending($sa, 'all')) >= 3 && count($pts->pending($owner, 'all')) >= 3);
$ex = false; try { $pts->adjust($sa, $cid, '10', 'x'); } catch (FmForbidden) { $ex = true; }
check('staf tidak boleh laras point', $ex);
check('owner laras dengan sebab', $pts->adjust($owner, $cid, '-100', 'betulkan')['ok'] === true && $pts->balance($cid)['total'] === 3650 && $pts->adjust($owner, $cid, '0', 'x')['ok'] === false && $pts->adjust($owner, $cid, '5', '')['ok'] === false);

// --- tamat tempoh 12 bulan selepas aktiviti terakhir
$db->prepare('UPDATE fm_v2_point_ledger SET created_at = ? WHERE customer_id = ?')->execute([date('Y-m-d H:i:s', strtotime('-13 months')), $cid]);
$bal = $pts->balance($cid);
check('point luput selepas 12 bulan tanpa pembelian', $bal['total'] === 0 && $bal['available'] === 0);
$pts->reconcileSale($saleId);
$db->prepare("INSERT INTO fm_v2_point_ledger (customer_id, kind, points, note) VALUES (?, 'legacy', 700, 'import')")->execute([$cid]);
check('baki import dikira dari tarikh import (tidak terus luput)', $pts->balance($cid)['total'] === 700);

// --- akaun: daftar, log masuk, kata laluan lama bcrypt $2y$11
check('kunci daftar stabil dan khusus nombor', FmPoints::regKey($P1) === FmPoints::regKey($P1) && FmPoints::regKey($P1) !== FmPoints::regKey($P2));
check('daftar: kata laluan pendek ditolak', $pts->register($P1, 'ZZ', 'pendek')['ok'] === false);
check('daftar berjaya sekali sahaja', $pts->register($P1, 'ZZ', 'kata-laluan-ujian-1')['ok'] === true && $pts->register($P1, 'ZZ', 'lain-kata-laluan-2')['ok'] === false);
check('log masuk betul/salah', $pts->verifyLogin($P1, 'kata-laluan-ujian-1') !== null && $pts->verifyLogin($P1, 'salah') === null && $pts->verifyLogin($P2, 'kata-laluan-ujian-1') === null && $pts->verifyLogin('01999900009', 'x') === null);
$legacyHash = (string) $db->query("SELECT password_hash FROM fm_v2_customers WHERE phone = '$P1'")->fetchColumn();
check('akaun yang sudah ada kata laluan tidak boleh ditukar melalui pautan daftar', $pts->register($P1, 'Penyerang', 'kata-laluan-baru-99')['ok'] === false && (string) $db->query("SELECT password_hash FROM fm_v2_customers WHERE phone = '$P1'")->fetchColumn() === $legacyHash && $pts->verifyLogin($P1, 'kata-laluan-ujian-1') !== null);
$legacy = password_hash('lama-123', PASSWORD_BCRYPT, ['cost' => 11]);
$db->prepare('UPDATE fm_v2_customers SET password_hash = ? WHERE phone = ?')->execute([$legacy, $P1]);
check('kata laluan bcrypt lama diterima dan di-hash semula', $pts->verifyLogin($P1, 'lama-123') !== null);
$nh = (string) $db->query("SELECT password_hash FROM fm_v2_customers WHERE phone = '$P1'")->fetchColumn();
check('hash dikemas kini selepas log masuk pertama', $nh !== $legacy && password_verify('lama-123', $nh));
$db->prepare('UPDATE fm_v2_customers SET password_hash = ? WHERE phone = ?')->execute([$legacy, $P1]);
check('akaun lama diimport (bcrypt) tidak boleh diambil alih melalui pautan resit', $pts->register($P1, 'Penyerang', 'kata-laluan-baru-99')['ok'] === false && (string) $db->query("SELECT password_hash FROM fm_v2_customers WHERE phone = '$P1'")->fetchColumn() === $legacy && $pts->verifyLogin($P1, 'kata-laluan-baru-99') === null && $pts->verifyLogin($P1, 'lama-123') !== null);
$db->exec("UPDATE fm_v2_customers SET active = 0 WHERE phone = '$P1'");
check('akaun tidak aktif tidak boleh log masuk', $pts->verifyLogin($P1, 'lama-123') === null);
$db->exec("UPDATE fm_v2_customers SET active = 1 WHERE phone = '$P1'");

// --- invois dan waranti setahun
$setCut = static function (string $d) use ($db): void { $db->prepare("INSERT INTO fm_v2_settings (name, value) VALUES ('warranty_act_from', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)")->execute([$d]); };
$oldCut = (string) $db->query("SELECT value FROM fm_v2_settings WHERE name = 'warranty_act_from'")->fetchColumn();
$setCut('2000-01-01');
$w = $pos->checkout($sa, $B1, [$pWar => 1], ['customer_phone' => $P1, 'method' => 'cash', 'lw' => [$pWar => '12']]);
$wSale = (int) $w['id'];
$line = (int) $pos->items($wSale)[0]['id'];
$inv = null;
foreach ($pts->invoices($cid) as $x) if ($x['kind'] === 'sale' && $x['id'] === $wSale) $inv = $x;
check('invois jualan dipaparkan dengan baris waranti 12 bulan boleh diaktifkan', $inv !== null && $inv['lines'][0]['state'] === 'can' && $inv['lines'][0]['months'] === 12);
$other = $pts->customerByPhone($P2);
check('pelanggan lain (nombor lain) tidak boleh aktifkan baris itu', $pts->activate((int) $other['id'], 'sale', $line)['ok'] === false);
check('invois tidak muncul pada akaun nombor lain', array_filter($pts->invoices((int) $other['id']), static fn ($x) => $x['id'] === $wSale) === []);
check('jenis tidak sah ditolak', $pts->activate($cid, 'x', $line)['ok'] === false && $pts->activate($cid, 'sale', 0)['ok'] === false);
check('aktifkan berjaya, tamat 365 hari dari tarikh bayaran', $pts->activate($cid, 'sale', $line)['ok'] === true && $pts->activate($cid, 'sale', $line)['ok'] === false);
$act = $db->query("SELECT starts_on, ends_on FROM fm_v2_warranty_acts WHERE line_id = $line AND kind = 'sale'")->fetch();
check('tarikh waranti betul', $act['starts_on'] === date('Y-m-d') && $act['ends_on'] === date('Y-m-d', strtotime('+365 days')));
$w2 = $pos->checkout($sa, $B1, [$pWar => 1], ['customer_phone' => $P1, 'method' => 'cash', 'lw' => [$pWar => '12']]);
$line2 = (int) $pos->items((int) $w2['id'])[0]['id'];
$db->prepare('UPDATE fm_v2_sales SET created_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s', strtotime('-8 days')), (int) $w2['id']]);
check('lebih 7 hari selepas bayaran: tidak boleh aktifkan', $pts->activate($cid, 'sale', $line2)['ok'] === false);
$db->prepare('UPDATE fm_v2_sales SET created_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s', strtotime('-7 days')), (int) $w2['id']]);
check('tepat 7 hari: masih boleh', $pts->activate($cid, 'sale', $line2)['ok'] === true);
$w3 = $pos->checkout($sa, $B1, [$pCase => 1], ['customer_phone' => $P1, 'method' => 'cash']);
$line3 = (int) $pos->items((int) $w3['id'])[0]['id'];
check('item tanpa waranti 12 bulan tidak boleh diaktifkan', $pts->activate($cid, 'sale', $line3)['ok'] === false);
$pos->refund($sa, $wSale, 'ujian', 'cash');
check('invois yang direfund tidak lagi dipaparkan', array_filter($pts->invoices($cid), static fn ($x) => $x['id'] === $wSale) === []);
$rh = $pts->receiptHtml('sale', $saleId, 'dev.fixmobile.my');
check('resit: point dan baki, tiada pautan bila sudah daftar', str_contains($rh, 'Baki point') && str_contains($rh, 'akaun.php') && !str_contains($rh, 'k='));
$db->exec("UPDATE fm_v2_customers SET password_hash = NULL WHERE phone = '$P1'");
check('resit: pautan daftar bila belum ada akaun', str_contains($pts->receiptHtml('sale', $saleId, 'dev.fixmobile.my'), 'd=' . $P1 . '&amp;k=' . FmPoints::regKey($P1)) && $pts->receiptHtml('sale', $saleId, 'x y') !== '' && !str_contains($pts->receiptHtml('sale', $saleId, "x'y"), "x'y"));
// --- peraturan
$ex = false; try { $pts->saveRules($sa, []); } catch (FmForbidden) { $ex = true; }
check('staf tidak boleh ubah peraturan', $ex);
check('peraturan: nilai tidak sah ditolak', $pts->saveRules($owner, ['per_rm' => '0', 'cap' => '1', 'expire_months' => '1', 'hold_days' => '1', 'activate_days' => '1'])['ok'] === false && $pts->saveRules($owner, ['per_rm' => 'a'])['ok'] === false);
$old = $pts->rules();
check('peraturan: simpan dan baca semula', $pts->saveRules($owner, ['per_rm' => '5', 'cap' => '1000', 'expire_months' => '6', 'hold_days' => '3', 'activate_days' => '7'])['ok'] === true && $pts->rules()['per_rm'] === 5 && $pts->rules()['expire_months'] === 6);
$db->prepare("INSERT INTO fm_v2_settings (name, value) VALUES ('point_rules', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)")->execute([json_encode($old)]);
$rep = $pts->report($owner, date('Y-m'));
check('laporan: owner nampak cawangan ujian, staf cawangan sendiri sahaja', count($rep) >= 2 && count($pts->report($sa, date('Y-m'))) === 1);

// --- waranti setahun sisi staf: hanya sah bila diaktifkan pelanggan; invois sebelum tarikh mula kekal asal
$setCut(date('Y-m-d', strtotime('-1 day')));
$db->prepare("INSERT INTO fm_v2_repairs (branch_id, customer_name, customer_phone, device_brand, device_model, issue, labour_sen, status, collected_at, warranty_days, created_by) VALUES (?, 'ZZ W', ?, 'X', 'Y', 'lcd', 20000, 'collected', NOW(), 365, ?)")->execute([$B1, $P2, $sa['id']]);
$wr = (int) $db->lastInsertId();
$db->prepare('INSERT INTO fm_v2_repair_payments (repair_id, type, method, amount_sen, created_by) VALUES (?, ?, ?, ?, ?)')->execute([$wr, 'payment', 'cash', 20000, $sa['id']]);
$db->prepare('INSERT INTO fm_v2_repair_parts (repair_id, part_id, qty, unit_price_sen, added_by, warranty_months) VALUES (?, ?, 1, 0, ?, 12)')->execute([$wr, $pWar, $sa['id']]);
$wLine = (int) $db->lastInsertId();
$rep = new FmRepair($db);
$t = $rep->find($owner, $wr);
check('tiket selepas tarikh mula, belum aktif: waranti tidak aktif dan dinyatakan', $t['warranty_note'] === 'Waranti setahun belum diaktifkan pelanggan' && $t['warranty_until'] === null);
$cl = $rep->claimWarranty($owner, $wr, 'rosak', null);
check('tuntutan staf ditolak dengan sebab belum diaktifkan', $cl['ok'] === false && str_contains($cl['error'], 'belum diaktifkan'));
check('senarai waranti tunjuk tiket belum aktif dengan nota', (static function () use ($rep, $owner, $wr): bool { foreach ($rep->warrantyList($owner) as $x) if ((int) $x['id'] === $wr) return $x['warranty_note'] !== null; return false; })());
check('pelanggan aktifkan baris tiket', $pts->activate((int) $pts->customerByPhone($P2)['id'], 'repair', $wLine)['ok'] === true);
$t = $rep->find($owner, $wr);
check('selepas aktif: waranti sehingga bayaran + 365 hari', $t['warranty_note'] === 'Waranti setahun diaktifkan pelanggan' && $t['warranty_until'] === date('Y-m-d', strtotime('+365 days')));
$cl = $rep->claimWarranty($owner, $wr, 'rosak', null);
check('tuntutan staf diterima selepas diaktifkan', $cl['ok'] === true);
$db->exec("UPDATE fm_v2_repairs SET status = 'collected' WHERE id = {$cl['id']}");
$setCut(date('Y-m-d', strtotime('+1 day')));
$t = $rep->find($owner, $wr);
check('tiket dibayar sebelum tarikh mula: waranti asal tidak diubah', $t['warranty_note'] === null && (int) $t['warranty_days'] === 365 && $t['warranty_until'] === date('Y-m-d', strtotime('+365 days')));
$inv = null;
foreach ($pts->invoices((int) $pts->customerByPhone($P2)['id']) as $x) if ($x['kind'] === 'repair' && $x['id'] === $wr) $inv = $x;
check('portal: invois sebelum tarikh mula, baris waranti asal (legacy)', $inv !== null && $inv['lines'][0]['state'] === 'active');
$w4 = $pos->checkout($sa, $B1, [$pWar => 1], ['customer_phone' => $P2, 'method' => 'cash', 'lw' => [$pWar => '12']]);
$l4 = (int) $pos->items((int) $w4['id'])[0]['id'];
check('jualan sebelum tarikh mula: tiada butang aktifkan (legacy) dan aktifkan ditolak', (static function () use ($pts, $P2, $w4): bool { foreach ($pts->invoices((int) $pts->customerByPhone($P2)['id']) as $x) if ($x['kind'] === 'sale' && $x['id'] === (int) $w4['id']) return $x['lines'][0]['state'] === 'legacy'; return false; })() && $pts->activate((int) $pts->customerByPhone($P2)['id'], 'sale', $l4)['ok'] === false);
// senarai pelanggan 10 setiap halaman; owner nampak senarai penuh, staf mesti cari dahulu
for ($i = 0; $i < 12; $i++) {
    $db->prepare('INSERT INTO fm_v2_customers (phone, name) VALUES (?, ?)')->execute(['0199993' . str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'ZZPG ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT)]);
}
$pg1 = $pts->search($owner, 'ZZPG', 1);
$pg2 = $pts->search($owner, 'ZZPG', 2);
$pg9 = $pts->search($owner, 'ZZPG', 99);
check('senarai: 10 setiap halaman, halaman 2 ada baki, halaman melebihi dihadkan', count($pg1['rows']) === 10 && count($pg2['rows']) === 2 && $pg1['total'] === 12 && $pg1['pages'] === 2 && $pg9['page'] === 2);
check('senarai penuh tanpa carian: owner ya, staf tidak', count($pts->search($owner, '', 1)['rows']) === 10 && $pts->search($sa, '', 1)['rows'] === []);
$db->exec("DELETE FROM fm_v2_customers WHERE phone LIKE '0199993%'");
// bonus daftar akaun baharu: sekali, boleh diubah, pelanggan import tidak layak
$pts->saveRules($owner, ['per_rm' => '10', 'cap' => '5000', 'expire_months' => '12', 'hold_days' => '7', 'activate_days' => '7', 'signup_bonus' => '100']);
check('peraturan: bonus daftar lalai 100, 0 dibenarkan', $pts->rules()['signup_bonus'] === 100 && $pts->saveRules($owner, ['per_rm' => '10', 'cap' => '5000', 'expire_months' => '12', 'hold_days' => '7', 'activate_days' => '7', 'signup_bonus' => '0'])['ok'] === true && $pts->rules()['signup_bonus'] === 0);
$pts->saveRules($owner, ['per_rm' => '10', 'cap' => '5000', 'expire_months' => '12', 'hold_days' => '7', 'activate_days' => '7', 'signup_bonus' => '100']);
$SB = '0199994001'; $SO = '0199994002';
$rg = $pts->register($SB, 'ZZ Bonus', 'kata-laluan-1');
$bal1 = $pts->balance((int) $rg['id'])['total'];
$again = $pts->register($SB, 'ZZ Bonus', 'kata-laluan-2');
check('daftar baharu dapat 100 point sekali sahaja', $rg['ok'] === true && $bal1 === 100 && $again['ok'] === false && $pts->balance((int) $rg['id'])['total'] === 100);
check('bonus daftar muncul sebagai baris sendiri dalam sejarah', $pts->history((int) $rg['id'])[0]['source_type'] === 'signup');
$db->prepare("INSERT INTO fm_v2_customers (phone, name, legacy_id) VALUES (?, 'ZZ Lama', 9001)")->execute([$SO]);
$ro = $pts->register($SO, 'ZZ Lama', 'kata-laluan-1');
check('pelanggan import lama tiada bonus daftar', $ro['ok'] === true && $pts->balance((int) $ro['id'])['total'] === 0);
$db->exec("DELETE FROM fm_v2_point_ledger WHERE customer_id IN (SELECT id FROM fm_v2_customers WHERE phone LIKE '0199994%')");
$db->exec("DELETE FROM fm_v2_customers WHERE phone LIKE '0199994%'");
// jemput kawan: pendaftaran jemputan hanya untuk nombor tanpa rekod; bonus ditahan sehingga bayaran pertama
$RF = '0199995001'; $FR = '0199995002'; $KN = '0199995003';
$rr = $pts->register($RF, 'ZZ Pengajak', 'kata-laluan-1');
$code = FmPoints::refCode((int) $rr['id']);
check('kod jemputan sah untuk pengajak berdaftar, kod diubah ditolak', $pts->referrerFromCode($code) === (int) $rr['id'] && $pts->referrerFromCode($code . '0') === null && $pts->referrerFromCode(((int) $rr['id'] + 1) . 'x' . substr($code, -8)) === null && $pts->referrerFromCode('abc') === null);
$known = $pts->register($KN, 'ZZ Sedia Ada', 'kata-laluan-1');
$db->prepare("INSERT INTO fm_v2_customers (phone, name) VALUES ('0199995004', 'ZZ Tiada Akaun')")->execute();
check('jemputan: nombor sedia ada (berdaftar atau ada rekod) tidak boleh dituntut melalui pautan', $pts->registerReferred($KN, 'X', 'kata-laluan-9', (int) $rr['id'])['ok'] === false && $pts->registerReferred('0199995004', 'X', 'kata-laluan-9', (int) $rr['id'])['ok'] === false);
$f = $pts->registerReferred($FR, 'ZZ Kawan', 'kata-laluan-1', (int) $rr['id']);
check('jemputan: kawan baharu berdaftar tanpa bonus dahulu, pengajak belum dapat apa-apa', $f['ok'] === true && $pts->balance((int) $f['id'])['total'] === 0 && $pts->balance((int) $rr['id'])['total'] === 100 && $pts->phoneKnown($FR) === true);
$sale = $pos->checkout($sa, $B1, [$pCase => 1], ['customer_phone' => $FR, 'method' => 'cash']);
$fb = $pts->balance((int) $f['id'])['total'];
$rb = $pts->balance((int) $rr['id'])['total'];
check('selepas bayaran pertama: kawan dapat point beli + bonus 100, pengajak dapat 10', $sale['ok'] === true && $fb > 100 && $rb === 110);
$sale2 = $pos->checkout($sa, $B1, [$pCase => 1], ['customer_phone' => $FR, 'method' => 'cash']);
check('pembelian seterusnya: bonus dan point jemputan tidak diberi lagi', $pts->balance((int) $rr['id'])['total'] === 110 && $pts->referralStats((int) $rr['id']) === ['invited' => 1, 'qualified' => 1]);
// profil: pelanggan kemas kini sendiri
$pu = $pts->updateProfile((int) $f['id'], 'ZZ Kawan Baru', '1990-02-30', '', '');
check('profil: tarikh lahir tidak sah ditolak, emel tak sah ditolak', $pu['ok'] === false && $pts->updateProfile((int) $f['id'], 'ZZ Kawan Baru', '1990-02-20', 'bukan emel', '')['ok'] === false && $pts->updateProfile((int) $f['id'], '', '', '', '')['ok'] === false);
$pu = $pts->updateProfile((int) $f['id'], 'ZZ Kawan Baru', '1990-02-20', 'kawan@contoh.my', '  No 1   Jalan A ');
$pf = $pts->profile((int) $f['id']);
check('profil: maklumat disimpan, telefon tidak berubah', $pu['ok'] === true && $pf['name'] === 'ZZ Kawan Baru' && $pf['birth_date'] === '1990-02-20' && $pf['email'] === 'kawan@contoh.my' && $pf['address'] === 'No 1 Jalan A' && $pf['phone'] === $FR);
// lupa kata laluan: pautan 30 minit, sekali guna, tiada SQL baharu (fm_v2_settings creset:<id>)
$rid = (int) $rr['id'];
check('set semula: akaun belum berdaftar atau tiada ditolak', $pts->resetCreate('0199995004') === null && $pts->resetCreate('0199995999') === null);
$db->prepare('UPDATE fm_v2_customers SET email = ? WHERE id = ?')->execute(['Pengajak@Contoh.my', $rid]);
check('set semula: emel profil dibaca (huruf kecil), emel tiada dikembalikan null', $pts->resetEmail($RF) === 'pengajak@contoh.my' && $pts->resetEmail($FR) === 'kawan@contoh.my' && $pts->resetEmail('0199995004') === null);
$tok = $pts->resetCreate($RF);
check('set semula: pautan dicipta dan sah, token salah ditolak', $tok !== null && ($pts->resetLookup($tok)['id'] ?? 0) === $rid && $pts->resetLookup(substr((string) $tok, 0, -1) . '0') === null && $pts->resetLookup('x') === null && $pts->resetLookup($rid . '.' . str_repeat('0', 64)) === null);
check('set semula: permintaan kedua dalam 2 minit ditolak (had kekerapan)', $pts->resetCreate($RF) === null);
check('set semula: kata laluan pendek ditolak, pautan kekal sah', $pts->resetComplete($tok, 'pendek')['ok'] === false && $pts->resetLookup($tok) !== null);
$done = $pts->resetComplete($tok, 'kata-laluan-BARU-9');
check('set semula: kata laluan baharu berfungsi, yang lama tidak', $done['ok'] === true && $pts->verifyLogin($RF, 'kata-laluan-BARU-9') !== null && $pts->verifyLogin($RF, 'kata-laluan-1') === null);
check('set semula: pautan sekali guna', $pts->resetComplete($tok, 'kata-laluan-LAIN-9')['ok'] === false && $pts->verifyLogin($RF, 'kata-laluan-BARU-9') !== null);
$db->exec("DELETE FROM fm_v2_settings WHERE name = 'creset:$rid'");
$tok2 = $pts->resetCreate($RF, (int) $owner['id']);
$db->prepare("UPDATE fm_v2_settings SET value = CONCAT(SUBSTRING_INDEX(value, '|', 1), '|', ?, '|', ?, '|', ?) WHERE name = ?")->execute([time() - 5, time() - 3000, (int) $owner['id'], 'creset:' . $rid]);
check('set semula: pautan tamat tempoh ditolak', $tok2 !== null && $pts->resetLookup($tok2) === null && $pts->resetComplete($tok2, 'kata-laluan-LAIN-9')['ok'] === false);
$db->exec("DELETE FROM fm_v2_settings WHERE name LIKE 'creset:%'");
// gambar hadiah: hanya item Pointshop aktif dengan fail sah
$gid = $item('ZZPT-GIMG', 'Hadiah gambar', 1000, 1, 500);
$gdir = FmParts::imageDir();
if (!is_dir($gdir)) mkdir($gdir, 0700, true);
$gname = bin2hex(random_bytes(16)) . '.jpg';
file_put_contents($gdir . '/' . $gname, 'x');
check('gambar hadiah: tiada gambar = null', $pts->rewardImage($gid) === null);
$db->prepare('UPDATE fm_v2_items SET image = ? WHERE id = ?')->execute([$gname, $gid]);
check('gambar hadiah: item Pointshop aktif dengan fail dibenarkan', ($pts->rewardImage($gid)['mime'] ?? '') === 'image/jpeg');
$db->prepare('UPDATE fm_v2_items SET pointshop = 0 WHERE id = ?')->execute([$gid]);
check('gambar hadiah: bukan Pointshop ditolak', $pts->rewardImage($gid) === null);
$db->prepare('UPDATE fm_v2_items SET pointshop = 1, image = ? WHERE id = ?')->execute(['../../etc/passwd', $gid]);
check('gambar hadiah: nama fail tidak sah ditolak', $pts->rewardImage($gid) === null);
@unlink($gdir . '/' . $gname);
$gl = $pts->activeGifts();
$gnames = array_column($gl, 'name');
check('hadiah aktif: item Pointshop aktif disenarai, bukan Pointshop tidak', in_array('ZZ Tempered glass hadiah', $gnames, true) && !in_array('ZZ Casing', $gnames, true));
$gh = FmPointPages::hadiah($gl, true, true);
check('hadiah aktif: jadual ada butang edit ke Inventori', str_contains($gh, 'Hadiah aktif') && str_contains($gh, 'inventory.php?id=') && str_contains($gh, '#fm-ubah'));
check('hadiah aktif: tanpa kebenaran edit tiada butang edit', !str_contains(FmPointPages::hadiah($gl, false, false), '#fm-ubah'));
$gh2 = FmPointPages::hadiah($gl, true, true, 'tok', 1, 1, count($gl));
check('hadiah aktif: pop-up edit, kotak tanda dan keluarkan sekali gus ada', str_contains($gh2, 'name="do" value="gift_save"') && str_contains($gh2, 'name="ids[]"') && str_contains($gh2, 'value="gift_remove"'));
$gid2 = $item('ZZPT-GSAVE', 'ZZ Hadiah simpan', 1000, 1, 1);
$gid3 = $item('ZZPT-GRM', 'ZZ Hadiah keluar', 1000, 1, 1);
$ptOf = static fn (int $id): array => $db->query('SELECT point, pointshop FROM fm_v2_items WHERE id = ' . $id)->fetch();
check('simpan hadiah: point baharu disimpan', $pts->saveGift($owner, $gid2, '2500', true, null)['ok'] === true && (int) $ptOf($gid2)['point'] === 2500);
check('simpan hadiah: point 0 atau bukan nombor ditolak', $pts->saveGift($owner, $gid2, '0', true, null)['ok'] === false && $pts->saveGift($owner, $gid2, 'abc', true, null)['ok'] === false && (int) $ptOf($gid2)['point'] === 2500);
check('simpan hadiah: nyahtanda keluarkan daripada hadiah, point dan item kekal', $pts->saveGift($owner, $gid2, '2500', false, null)['ok'] === true && (int) $ptOf($gid2)['pointshop'] === 0 && (int) $ptOf($gid2)['point'] === 2500);
check('simpan hadiah: item bukan hadiah ditolak', $pts->saveGift($owner, $gid2, '100', true, null)['ok'] === false);
check('keluarkan sekali gus: hanya item hadiah terjejas', $pts->removeGifts($owner, [$gid3, $gid2, 0, -5]) === 1 && (int) $ptOf($gid3)['pointshop'] === 0 && $pts->removeGifts($owner, []) === 0);
$gz = $item('ZZPT-G0', 'ZZ Hadiah sifar point', 1000, 1, 0);
$inList = static fn (array $rows): bool => in_array($gz, array_map(static fn (array $r): int => (int) $r['id'], $rows), true);
check('Tetapan: senarai penuh Pointshop ada item point 0, tab Hadiah aktif tidak', $inList($pts->activeGifts(0, 0, true)) && !$inList($pts->activeGifts()) && $pts->activeGiftCount(true) > $pts->activeGiftCount());
$tt = FmPointPages::giftTable($pts->activeGifts(0, 25, true), true, true, 'tok', 1, 1, $pts->activeGiftCount(true), 'tetapan');
check('Tetapan: jadual hadiah ada butang edit, kotak tanda dan kembali ke tab Tetapan', str_contains($tt, 'name="ids[]"') && str_contains($tt, 'name="back" value="tetapan"') && str_contains($tt, 'data-fm-smart-open="fm-gd-' . $gz . '"'));
check('Tetapan: item point 0 dijadikan hadiah dengan edit point, kemudian dikeluarkan sekali gus', $pts->saveGift($owner, $gz, '700', true, null)['ok'] === true && $inList($pts->activeGifts()) && $pts->removeGifts($owner, [$gz]) === 1 && !$inList($pts->activeGifts(0, 0, true)));
$db->prepare('UPDATE fm_v2_items SET barcode = ?, pointshop = 1, point = 0 WHERE id = ?')->execute(['ZZBC987654', $gz]);
$idsOf = static fn (array $rows): array => array_map(static fn (array $r): int => (int) $r['id'], $rows);
check('cari hadiah: ikut nama, barcode dan SKU; carian tiada padanan kosong', $idsOf($pts->activeGifts(0, 0, true, 'sifar point')) === [$gz] && $idsOf($pts->activeGifts(0, 0, true, 'zzbc9876')) === [$gz] && $idsOf($pts->activeGifts(0, 0, true, 'ZZPT-G0')) === [$gz] && $pts->activeGifts(0, 0, true, 'tiada-padanan-xyz') === [] && $pts->activeGiftCount(true, 'zzbc9876') === 1);
check('cari hadiah: aksara % dan _ tidak jadi wildcard', $pts->activeGifts(0, 0, true, '%') === [] && $pts->activeGiftCount(true, '_') === 0);
check('cari hadiah: borang carian ada dan pager/pop-up bawa carian', str_contains(FmPointPages::giftTable($pts->activeGifts(0, 20, true, 'sifar'), true, true, 'tok', 1, 2, 40, 'tetapan', 'sifar'), 'name="q" value="sifar"'));
// --- waranti basic (pilihan staf) sentiasa terpakai; setahun hanya bila pelanggan aktifkan, jumlah 12 bulan (ganti basic)
$setCut(date('Y-m-d', strtotime('-20 days')));
$cidP2 = (int) $pts->customerByPhone($P2)['id'];
$mkTicket = static function (int $days, ?int $own, string $paidAt) use ($db, $B1, $P2, $sa, $pWar): array {
    $db->prepare("INSERT INTO fm_v2_repairs (branch_id, customer_name, customer_phone, device_brand, device_model, issue, labour_sen, status, collected_at, warranty_days, created_by) VALUES (?, 'ZZ B', ?, 'X', 'Y', 'lcd', 20000, 'collected', ?, ?, ?)")->execute([$B1, $P2, $paidAt, $days, $sa['id']]);
    $rid = (int) $db->lastInsertId();
    $db->prepare('INSERT INTO fm_v2_repair_payments (repair_id, type, method, amount_sen, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?)')->execute([$rid, 'payment', 'cash', 20000, $sa['id'], $paidAt]);
    $db->prepare('INSERT INTO fm_v2_repair_parts (repair_id, part_id, qty, unit_price_sen, added_by, warranty_months) VALUES (?, ?, 1, 0, ?, ?)')->execute([$rid, $pWar, $sa['id'], $own]);
    return [$rid, (int) $db->lastInsertId()];
};
$lineBy = static function (int $rid) use ($pts, $cidP2): array { foreach ($pts->invoices($cidP2) as $x) if ($x['kind'] === 'repair' && $x['id'] === $rid) return $x['lines'][0]; return []; };
$rep2 = new FmRepair($db);
$now = date('Y-m-d H:i:s');
[$bt, $btLine] = $mkTicket(120, 4, $now);
$bl = $lineBy($bt);
check('basic 4 bulan + item setahun: boleh diaktifkan, basic dipaparkan', $bl['state'] === 'can' && $bl['basic'] === 120 && $bl['basic_text'] === '4 bulan');
$tb = $rep2->find($owner, $bt);
check('belum diaktifkan: waranti basic 120 hari terpakai (dengan nota)', $tb['warranty_until'] === date('Y-m-d', strtotime('+120 days')) && $tb['warranty_note'] === 'Waranti setahun belum diaktifkan pelanggan');
check('pelanggan aktifkan walaupun staf pilih 4 bulan', $pts->activate($cidP2, 'repair', $btLine)['ok'] === true);
$tb = $rep2->find($owner, $bt);
check('selepas aktif: jumlah 12 bulan dari bayaran (bukan basic + 12)', $tb['warranty_until'] === date('Y-m-d', strtotime('+365 days')) && $tb['warranty_note'] === 'Waranti setahun diaktifkan pelanggan');
[$bx, $bxLine] = $mkTicket(30, 1, date('Y-m-d H:i:s', strtotime('-10 days')));
$bxl = $lineBy($bx);
$tx = $rep2->find($owner, $bx);
check('tidak diaktifkan dalam 7 hari: tamat tempoh, basic 30 hari kekal', $bxl['state'] === 'expired' && $pts->activate($cidP2, 'repair', $bxLine)['ok'] === false && $tx['warranty_until'] === date('Y-m-d', strtotime('-10 days +30 days')));
$custP2 = $pts->customerById($cidP2);
$balP2 = $pts->balance($cidP2);
$pgOwner = FmPointPages::pelanggan($owner, '', [], $custP2, $balP2, [], 'tok', '', $pts->invoices($cidP2));
$pgStaff = FmPointPages::pelanggan($sa, '', [], $custP2, $balP2, [], 'tok', '', $pts->invoices($cidP2));
check('halaman pelanggan staf: owner nampak butang Aktifkan, staf biasa tidak', str_contains($pgOwner, 'value="activate"') && !str_contains($pgStaff, 'value="activate"') && str_contains($pgStaff, 'Invois dibayar'));
check('owner aktifkan selepas had 7 hari: dibenarkan, 12 bulan dari tarikh bayaran', $pts->activate($cidP2, 'repair', $bxLine, true)['ok'] === true && $rep2->find($owner, $bx)['warranty_until'] === date('Y-m-d', strtotime('-10 days +365 days')));
check('owner aktifkan dua kali ditolak', $pts->activate($cidP2, 'repair', $bxLine, true)['ok'] === false);
[$b0, $b0Line] = $mkTicket(90, null, $now);
check('baris tanpa pilihan sendiri: item setahun tetap boleh diaktifkan, basic tiket 90 hari', $lineBy($b0)['state'] === 'can' && $lineBy($b0)['basic'] === 90 && $rep2->find($owner, $b0)['warranty_until'] === date('Y-m-d', strtotime('+90 days')));
$db->exec('UPDATE fm_v2_parts SET qty = 20 WHERE id = ' . (int) $pWar);
$wsale = $pos->checkout($sa, $B1, [$pWar => 1], ['customer_phone' => $P2, 'method' => 'cash', 'lw' => [$pWar => '1']]);
$wsId = (int) $wsale['id'];
$wsl = null;
foreach ($pts->invoices($cidP2) as $x) if ($x['kind'] === 'sale' && $x['id'] === $wsId) $wsl = $x['lines'][0];
check('jualan Opay waranti basic 1 bulan + item setahun: boleh diaktifkan, basic 30 hari', $wsl !== null && $wsl['state'] === 'can' && $wsl['basic'] === 30);
$staffNoMgr = ['id' => 9002, 'role' => 'staff', 'active' => 1, 'branch_id' => null];
$denied = false;
try { $pts->removeGifts($staffNoMgr, [$gid3]); } catch (FmForbidden $ex) { $denied = true; }
check('keluarkan hadiah: pengguna tanpa kebenaran ditolak', $denied);
$setCut($oldCut !== '' ? $oldCut : date('Y-m-d'));
} finally {
    if (isset($setCut, $oldCut)) $setCut($oldCut !== '' ? $oldCut : date('Y-m-d'));
    $cleanup();
}
exit($failures === 0 ? 0 : 1);
