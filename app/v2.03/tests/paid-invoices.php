<?php
declare(strict_types=1);
// V2.36 Invois dibayar: hanya tiket yang bayaran bersihnya cukup, skop cawangan, tapisan, paging. Data rekaan "ZZ Paid", dibuang semula.
ob_start();
require dirname(__DIR__) . '/private/repair.php';
require_once dirname(__DIR__) . '/private/repair-pages.php';
$fail = 0;
function pc(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }
try { $db = db(); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; exit(0); }
$clean = static function () use ($db): void {
    $ids = "SELECT id FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ Paid%'";
    foreach (["DELETE FROM fm_v2_repair_parts WHERE repair_id IN ($ids)", "DELETE FROM fm_v2_part_movements WHERE part_id IN (SELECT id FROM fm_v2_parts WHERE item_id IN (SELECT id FROM fm_v2_items WHERE sku = 'ZZ-PD-1'))", "DELETE FROM fm_v2_parts WHERE item_id IN (SELECT id FROM fm_v2_items WHERE sku = 'ZZ-PD-1')", "DELETE FROM fm_v2_items WHERE sku = 'ZZ-PD-1'",
              "DELETE FROM fm_v2_repair_payments WHERE repair_id IN ($ids)", "DELETE FROM fm_v2_repair_history WHERE repair_id IN ($ids)",
              "DELETE FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ Paid%'", "DELETE FROM fm_v2_users WHERE username LIKE 'zz_pd_%'",
              "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ Paid%'"] as $sql) $db->exec($sql);
};
try {
    $clean();
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES ('ZZ Paid A'),('ZZ Paid B')");
    $A = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Paid A'")->fetchColumn();
    $B = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Paid B'")->fetchColumn();
    $mk = static function (string $n, string $role, ?int $b) use ($db): array {
        $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role,branch_id) VALUES(?,?,?,?)')->execute([$n, 'x', $role, $b]);
        return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $b, 'active' => 1];
    };
    $owner = $mk('zz_pd_owner', 'owner', null); $staffA = $mk('zz_pd_a', 'staff', $A);
    $svc = new FmRepair($db);
    $ticket = static function (string $name, int $branch, int $labour) use ($svc, $db, $owner): int {
        $r = $svc->create($owner, ['customer_name' => $name, 'customer_phone' => '0123450000', 'device_brand' => 'Apple', 'device_model' => 'ZZ', 'issue' => 'x', 'estimate' => '1', 'deposit' => '0', 'deposit_method' => 'cash', 'branch_id' => (string) $branch]);
        $id = (int) $r['id'];
        $db->prepare('UPDATE fm_v2_repairs SET labour_sen = ? WHERE id = ?')->execute([$labour, $id]);
        return $id;
    };
    $pay = static function (int $id, string $type, string $method, int $sen, int $uid, string $at = null) use ($db): void {
        $db->prepare('INSERT INTO fm_v2_repair_payments(repair_id,type,method,amount_sen,created_by,created_at) VALUES(?,?,?,?,?,?)')->execute([$id, $type, $method, $sen, $uid, $at ?? date('Y-m-d H:i:s')]);
    };
    $a = $ticket('ZZ Paid Penuh A', $A, 10000); $pay($a, 'payment', 'cash', 10000, $owner['id']);
    $p = $ticket('ZZ Paid Separuh', $A, 10000); $pay($p, 'payment', 'cash', 5000, $owner['id']);
    $c = $ticket('ZZ Paid Penuh C', $B, 10000); $pay($c, 'payment', 'cash', 3000, $owner['id']); $pay($c, 'payment', 'card', 7000, $owner['id']);
    $d = $ticket('ZZ Paid Refund', $A, 10000); $pay($d, 'payment', 'cash', 10000, $owner['id']); $pay($d, 'refund', 'cash', 2000, $owner['id']);
    $old = $ticket('ZZ Paid Lama', $B, 2000); $pay($old, 'payment', 'tng', 2000, $owner['id'], '2020-01-15 10:00:00');

    $names = static fn (array $res): array => array_map(static fn (array $r): string => (string) $r['customer_name'], $res['rows']);
    $all = $svc->paidInvoices($owner, ['q' => 'ZZ Paid']);
    $n = $names($all);
    pc('hanya tiket yang cukup bayar (A, C, Lama)', count($n) === 3 && in_array('ZZ Paid Penuh A', $n, true) && in_array('ZZ Paid Penuh C', $n, true) && in_array('ZZ Paid Lama', $n, true));
    pc('separuh bayar dan refund tidak masuk', !in_array('ZZ Paid Separuh', $n, true) && !in_array('ZZ Paid Refund', $n, true));
    pc('jumlah keseluruhan = 10000+10000+2000', $all['sum_sen'] === 22000 && $all['total'] === 3);
    $rowC = array_values(array_filter($all['rows'], static fn (array $r): bool => $r['customer_name'] === 'ZZ Paid Penuh C'))[0];
    pc('kaedah gabungan dan staf', $rowC['methods'] === 'card,cash' && $rowC['staff'] === 'zz_pd_owner');
    $sa = $names($svc->paidInvoices($staffA, ['q' => 'ZZ Paid']));
    pc('staf cawangan A hanya nampak cawangan sendiri', $sa === ['ZZ Paid Penuh A']);
    pc('tapis kaedah card', $names($svc->paidInvoices($owner, ['q' => 'ZZ Paid', 'method' => 'card'])) === ['ZZ Paid Penuh C']);
    pc('kaedah tidak sah diabaikan', count($svc->paidInvoices($owner, ['q' => 'ZZ Paid', 'method' => "x' OR 1=1"])['rows']) === 3);
    pc('tapis cawangan B', count($svc->paidInvoices($owner, ['q' => 'ZZ Paid', 'branch' => $B])['rows']) === 2);
    pc('tapis tarikh 2020', $names($svc->paidInvoices($owner, ['q' => 'ZZ Paid', 'from' => '2020-01-01', 'to' => '2020-12-31'])) === ['ZZ Paid Lama']);
    pc('tarikh rosak diabaikan', count($svc->paidInvoices($owner, ['q' => 'ZZ Paid', 'from' => 'abc', 'to' => '2020-13-99x'])['rows']) === 3);
    pc('susun terkini dahulu', $n[count($n) - 1] === 'ZZ Paid Lama');
    for ($i = 0; $i < 11; $i++) { $t = $ticket('ZZ Paid Banyak ' . $i, $A, 100); $pay($t, 'payment', 'cash', 100, $owner['id']); }
    $pg1 = $svc->paidInvoices($owner, ['q' => 'ZZ Paid', 'page' => 1]); $pg2 = $svc->paidInvoices($owner, ['q' => 'ZZ Paid', 'page' => 2]);
    pc('paging 10 setiap halaman', count($pg1['rows']) === 10 && count($pg2['rows']) === 4 && $pg1['pages'] === 2 && $pg1['total'] === 14);
    pc('halaman melebihi had dikunci', $svc->paidInvoices($owner, ['q' => 'ZZ Paid', 'page' => 99])['page'] === 2);
    // V2.58.1 Kos / Jualan / Margin / Untung (parts.manage sahaja): jualan RM100 (labour), kos item 4000 sen -> untung RM60, margin 60%; RM30 kos -> 70%.
    $db->exec("INSERT INTO fm_v2_items(sku,barcode,name,cost_sen,price_sen,warranty_months) VALUES('ZZ-PD-1','ZZPD0001','ZZ Paid Item',4000,9000,0)");
    $item = (int) $db->lastInsertId();
    $db->prepare('INSERT INTO fm_v2_parts(branch_id,item_id,qty) VALUES(?,?,5)')->execute([$A, $item]);
    $pt = (int) $db->lastInsertId();
    $db->prepare('INSERT INTO fm_v2_repair_parts(repair_id,part_id,qty,unit_price_sen,added_by) VALUES(?,?,1,0,?)')->execute([$a, $pt, $owner['id']]);
    $db->prepare('INSERT INTO fm_v2_repair_parts(repair_id,part_id,qty,unit_price_sen,added_by) VALUES(?,?,2,0,?)')->execute([$c, $pt, $owner['id']]);
    $cs = $svc->paidInvoices($owner, ['q' => 'ZZ Paid Penuh A']);
    pc('kos: kos item, untung, margin dikira', ($cs['rows'][0]['cost_sen'] ?? null) == 4000 && ($cs['rows'][0]['profit_sen'] ?? null) == 6000 && ($cs['rows'][0]['margin_pct'] ?? null) == 60.0 && !empty($cs['cost']));
    $ch = FmRepairPages::paidList($cs, ['q' => 'ZZ Paid Penuh A'], $svc->branches($owner));
    pc('kos HTML: lajur Kos/Jualan/Margin/Untung', str_contains($ch, 'Margin %') && str_contains($ch, 'Untung (RM)') && !str_contains($ch, 'fm-margin-neg'));
    $cd = $svc->paidInvoices($owner, ['q' => 'ZZ Paid Penuh C']);
    pc('kos: margin <50% merah', ($cd['rows'][0]['margin_pct'] ?? 100) < 50 && str_contains(FmRepairPages::paidList($cd, ['q' => 'x'], $svc->branches($owner)), 'fm-margin-neg'));
    $stf = ['id' => $staffA['id'], 'role' => 'staff', 'branch_id' => $A, 'active' => 1];
    $cst = $svc->paidInvoices($stf, ['q' => 'ZZ Paid Penuh A']);
    pc('kos: staf tidak nampak kos/margin', !array_key_exists('cost_sen', $cst['rows'][0]) && empty($cst['cost']) && !str_contains(FmRepairPages::paidList($cst, [], $svc->branches($stf)), 'Margin %'));
    // V2.57 Invois special case: hanya pakej Special Case Sub IC / Back Glass / Apple Part Genuine.
    $pk = static fn (string $n): int => (int) $db->query("SELECT id FROM fm_v2_service_packages WHERE kind = 'special' AND name = " . $db->quote($n) . ' LIMIT 1')->fetchColumn();
    $bg = $pk('Back Glass'); $si = $pk('Sub IC'); $ot = $pk('Water Damage');
    if ($bg > 0 && $si > 0 && $ot > 0) {
        $db->prepare('UPDATE fm_v2_repairs SET package_id = ? WHERE id = ?')->execute([$bg, $a]);
        $db->prepare('UPDATE fm_v2_repairs SET package_id = ? WHERE id = ?')->execute([$si, $c]);
        $db->prepare('UPDATE fm_v2_repairs SET package_id = ? WHERE id = ?')->execute([$ot, $d]);
        $sp = $svc->paidInvoices($owner, ['special' => true, 'q' => 'ZZ Paid']);
        pc('special: hanya 3 kategori (bukan Water Damage / tiada pakej)', $names($sp) !== [] && count($sp['rows']) === 2 && $sp['sum_sen'] === 20000);
        pc('special: tapis kategori Back Glass', $names($svc->paidInvoices($owner, ['special' => true, 'cat' => 'Back Glass', 'q' => 'ZZ Paid'])) === ['ZZ Paid Penuh A']);
        pc('special: kategori tidak sah = semua 3', count($svc->paidInvoices($owner, ['special' => true, 'cat' => "x' OR 1=1", 'q' => 'ZZ Paid'])['rows']) === 2);
        pc('special: skop staf cawangan A', $names($svc->paidInvoices($staffA, ['special' => true, 'q' => 'ZZ Paid'])) === ['ZZ Paid Penuh A']);
        $sh = FmRepairPages::paidList($sp, ['special' => true, 'q' => 'ZZ Paid'], $svc->branches($owner));
        pc('special HTML: tajuk, kategori, view=special', str_contains($sh, 'Invois special case') && str_contains($sh, 'Back Glass') && str_contains($sh, 'name="view" value="special"') && str_contains($sh, 'name="cat"'));
    } else echo "SKIP special: pakej tiada dalam DB\n";
    $html = FmRepairPages::paidList($pg1, ['q' => 'ZZ Paid'], $svc->branches($owner));
    pc('HTML: jadual, cetak, reset, paging', str_contains($html, 'fm-paid-table') && str_contains($html, 'print=receipt') && str_contains($html, 'Reset') && str_contains($html, 'fm-pager-round') && str_contains($html, 'fm-pg-cur'));
    pc('HTML: nama pelanggan di-escape', !str_contains(FmRepairPages::paidList(['rows' => [['id' => 1, 'ticket_no' => 'R-1', 'customer_name' => '<b>x</b>', 'customer_phone' => '1', 'device_brand' => 'a', 'device_model' => 'b', 'paid_sen' => 100, 'total_sen' => 100, 'last_paid' => null, 'branch_name' => 'c', 'methods' => 'cash', 'staff' => null, 'status' => 'collected', 'kind' => null]], 'total' => 1, 'pages' => 1, 'page' => 1, 'sum_sen' => 100], [], []), '<b>x</b>'));
    // V2.94 Bank Receipt: hanya bayaran bukan tunai; gambar disimpan di luar public dan ikut skop cawangan
    $bd = $svc->paidInvoices($owner, ['q' => 'ZZ Paid Penuh']);
    $htmlB = FmRepairPages::paidList($bd, ['q' => 'ZZ Paid Penuh'], $svc->branches($owner), 'tok');
    $rowOf = static fn (string $html, string $nm): string => (preg_match('~<tr data-href[^>]*>(?:(?!</tr>).)*' . preg_quote($nm, '~') . '(?:(?!</tr>).)*</tr>~s', $html, $m) ? $m[0] : '');
    pc('Bank Receipt: tiket tunai sahaja tiada butang muat naik', !str_contains($rowOf($htmlB, 'ZZ Paid Penuh A'), 'name="receipt"'));
    pc('Bank Receipt: tiket ada bayaran kad ada butang muat naik', str_contains($rowOf($htmlB, 'ZZ Paid Penuh C'), 'name="receipt"') && str_contains($rowOf($htmlB, 'ZZ Paid Penuh C'), 'enctype="multipart/form-data"') && str_contains($rowOf($htmlB, 'ZZ Paid Penuh C'), 'data-fm-autosubmit'));
    pc('Bank Receipt: tajuk lajur', str_contains($htmlB, 'Bank Receipt'));
    pc('Bank Receipt: tanpa fail, ralat; tanpa kebenaran bayaran ditolak', !$svc->setBankReceipt($owner, $c, null)['ok'] && !$svc->setBankReceipt($owner, $a, ['error' => UPLOAD_ERR_NO_FILE])['ok']);
    $bdir = FmRepair::bankReceiptDir(); @mkdir($bdir, 0700, true);
    $fname = bin2hex(random_bytes(16)) . '.png';
    file_put_contents($bdir . '/' . $fname, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
    $db->prepare('UPDATE fm_v2_repairs SET bank_receipt = ? WHERE id = ?')->execute([$fname, $c]);
    $htmlT = FmRepairPages::paidList($svc->paidInvoices($owner, ['q' => 'ZZ Paid Penuh']), ['q' => 'ZZ Paid Penuh'], $svc->branches($owner), 'tok');
    pc('Bank Receipt: gambar kecil dipapar dengan pautan skop', str_contains($rowOf($htmlT, 'ZZ Paid Penuh C'), 'repair.php?receipt=' . $c));
    pc('Bank Receipt: gambar buka dalam pop-up di halaman sama (dialog + data-fm-bank)', str_contains($rowOf($htmlT, 'ZZ Paid Penuh C'), 'data-fm-bank="fm-bk-r' . $c . '"') && str_contains($htmlT, '<dialog class="fm-modal fm-rc-modal fm-bank-modal" id="fm-bk-r' . $c . '"') && str_contains($htmlT, 'data-src="repair.php?receipt=' . $c . '"'));
    $own = $svc->bankReceiptFile($owner, $c);
    pc('Bank Receipt: fail dibaca owner, bukan di public', $own !== null && $own['mime'] === 'image/png' && !str_contains($own['path'], '/public/'));
    pc('Bank Receipt: staf cawangan lain tidak boleh baca (IDOR)', $svc->bankReceiptFile($staffA, $c) === null);
    @unlink($bdir . '/' . $fname);
    // V2.96 Butang Refund dalam pop-up Part ditukar (guna refundPart V2.92)
    $rpid = static fn (int $t): int => (int) $db->query('SELECT id FROM fm_v2_repair_parts WHERE repair_id = ' . $t . ' AND unit_price_sen = 5000 AND deducted = 1 ORDER BY id DESC LIMIT 1')->fetchColumn();
    $itemId = (int) $db->query("SELECT id FROM fm_v2_items WHERE sku = 'ZZ-PD-1'")->fetchColumn();
    $partId = (int) $db->query("SELECT id FROM fm_v2_parts WHERE item_id = $itemId AND branch_id = $A")->fetchColumn();
    $db->exec("UPDATE fm_v2_parts SET qty = 5, defect_qty = 0 WHERE id = $partId");
    $db->prepare('INSERT INTO fm_v2_repair_parts (repair_id, part_id, qty, unit_price_sen, added_by, deducted) VALUES (?, ?, 1, 5000, ?, 1)')->execute([$a, $partId, $owner['id']]);
    $pay($a, 'payment', 'cash', 5000, $owner['id']);
    $pdn = $svc->paidInvoices($owner, ['q' => 'ZZ Paid Penuh A']);
    $pdn['pparts'] = $svc->partsByRepair($owner, [$a]);
    $dlg = FmRepairPages::paidList($pdn, ['q' => 'ZZ Paid Penuh A'], $svc->branches($owner), 'tok');
    pc('Refund alat ganti dalam pop-up Part ditukar: borang ada (owner)', $pdn['canRefundPart'] === true && str_contains($dlg, 'name="do" value="part_refund"') && str_contains($dlg, 'name="rp" value="' . $rpid($a) . '"') && str_contains($dlg, 'name="replace"') && str_contains($dlg, 'name="back" value="paid"'));
    $pdn['canRefundPart'] = false;
    pc('Refund alat ganti: tiada borang tanpa kebenaran', !str_contains(FmRepairPages::paidList($pdn, ['q' => 'ZZ Paid Penuh A'], $svc->branches($owner), 'tok'), 'part_refund'));
    $q0 = (int) $db->query("SELECT qty FROM fm_v2_parts WHERE id = $partId")->fetchColumn();
    $rr = $svc->refundPart($owner, $a, $rpid($a), 'cash', 'Rosak', true);
    pc('Refund alat ganti (Ganti stok Ya): Stok Rosak +1, stok baik -1, bayaran balik rekod', $rr['ok'] && (int) $db->query("SELECT qty FROM fm_v2_parts WHERE id = $partId")->fetchColumn() === $q0 - 1 && (int) $db->query("SELECT defect_qty FROM fm_v2_parts WHERE id = $partId")->fetchColumn() === 1 && $rr['amount_sen'] === 5000);
    // Management (admin): LIHAT semua cawangan dan Invois special case; tulis kekal cawangan sendiri.
    $mgrA = $mk('zz_pd_mgrA', 'admin', $A);
    $mn = $names($svc->paidInvoices($mgrA, ['q' => 'ZZ Paid Penuh']));
    pc('Management nampak invois dibayar semua cawangan (A dan C)', in_array('ZZ Paid Penuh A', $mn, true) && in_array('ZZ Paid Penuh C', $mn, true));
    pc('Management boleh tapis cawangan B', count($svc->paidInvoices($mgrA, ['q' => 'ZZ Paid', 'branch' => $B])['rows']) === 2);
    pc('Management nampak senarai semua cawangan untuk penapis', count($svc->viewBranches($mgrA)) >= 2 && count($svc->branches($mgrA)) === 1 && count($svc->viewBranches($staffA)) === 1);
    pc('Management: tiada borang edit invois (editBundles kosong)', $svc->editBundles($mgrA, [$a, $c]) === []);
    pc('Management: lihat tiket cawangan lain boleh', ($svc->findForView($mgrA, $c)['id'] ?? 0) === $c && $svc->find($mgrA, $c) === null);
    pc('Staf: findForView kekal cawangan sendiri', $svc->findForView($staffA, $c) === null && ($svc->findForView($staffA, $a)['id'] ?? 0) === $a);
    $deny = static function (callable $f): bool { try { $r = $f(); return is_array($r) && empty($r['ok']); } catch (FmForbidden | Throwable $e) { return true; } };
    pc('Management tidak boleh ubah status tiket cawangan lain', $deny(fn () => $svc->changeStatus($mgrA, $c, 'cancelled', 'x')));
    pc('Management tidak boleh tambah bayaran tiket cawangan lain', $deny(fn () => $svc->addPayment($mgrA, $c, 'payment', 'cash', '1', '', '')));
    pc('Management tidak boleh edit invois (owner sahaja)', !$svc->ownerEdit($mgrA, $a, 'info', ['reason' => 'x', 'customer_name' => 'Hack'])['ok']);
    $mdata = $svc->paidInvoices($mgrA, ['q' => 'ZZ Paid Penuh']);
    $mdata['pparts'] = $svc->partsByRepair($mgrA, [$a, $c]);
    pc('Management nampak part tiket cawangan lain', !empty($mdata['pparts'][$c]));
    $mh = FmRepairPages::paidList($mdata, ['q' => 'ZZ Paid Penuh', 'owner_date' => true], $svc->viewBranches($mgrA), 'tok');
    $rowC2 = array_values(array_filter($mdata['rows'], static fn (array $r): bool => (int) $r['id'] === $c))[0];
    pc('Management: tiada borang refund/bayaran/muat naik dalam senarai', !str_contains($mh, 'part_refund') && !str_contains($mh, 'fm-bank-form') && FmRepair::rowUser($mgrA, $rowC2)['ro'] === 1 && !fm_can(FmRepair::rowUser($mgrA, $rowC2), 'payment.create') && fm_can(FmRepair::rowUser($mgrA, $rowC2), 'repair.view'));
    pc('Management: tiada pautan edit invois, ada penapis tarikh dan cawangan', !str_contains($mh, 'fm-sc-edit') && str_contains($mh, 'name="d"') && str_contains($mh, 'name="branch"'));
    $mgrOwnTicket = $a; // tiket cawangan sendiri (A) pun lihat sahaja
    pc('Management tidak boleh tindakan di cawangan sendiri (status, bayaran, refund, assign)', $deny(fn () => $svc->changeStatus($mgrA, $mgrOwnTicket, 'cancelled', 'x')) && $deny(fn () => $svc->addPayment($mgrA, $mgrOwnTicket, 'payment', 'cash', '1', '', '')) && $deny(fn () => $svc->assign($mgrA, $mgrOwnTicket, null)) && $deny(fn () => $svc->create($mgrA, ['customer_name' => 'ZZ Paid Hack', 'customer_phone' => '0123450000', 'device_brand' => 'Apple', 'device_model' => 'ZZ', 'issue' => 'x'])));
    pc('Management tiada kebenaran tindakan Repair, kekal lihat', !fm_can($mgrA, 'repair.update') && !fm_can($mgrA, 'payment.create') && !fm_can($mgrA, 'part.refund') && !fm_can($mgrA, 'repair.create') && fm_can($mgrA, 'repair.view'));
    pc('Staf biasa tidak boleh lihat skop luas', FmRepair::readScope($staffA)[0] !== '1 = 1' && !FmRepair::canViewAll($staffA));
} finally {
    $clean();
}
echo $fail === 0 ? "OK\n" : "$fail GAGAL\n";
exit($fail === 0 ? 0 : 1);
