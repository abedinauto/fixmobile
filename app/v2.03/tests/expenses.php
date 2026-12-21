<?php
declare(strict_types=1);
// V2.160 Pembelian / Perbelanjaan. Ujian tanpa DB dahulu; ujian penuh hanya pada DB TESTING (data rekaan "ZZ", dibuang semula).
ob_start();
require dirname(__DIR__) . '/private/inventory-pages.php';
$failures = 0;
function check(string $name, bool $cond): void { global $failures; fwrite(STDOUT, ($cond ? 'PASS ' : 'FAIL ') . $name . "\n"); $failures += $cond ? 0 : 1; }
check('owner dan admin boleh, staf tidak', fm_can(['role' => 'owner', 'active' => 1], 'expense.manage') && fm_can(['role' => 'admin', 'active' => 1], 'expense.manage') && !fm_can(['role' => 'staff', 'active' => 1], 'expense.manage'));
check('RM -> sen', FmExpenses::senFrom('12.5') === 1250 && FmExpenses::senFrom('1,234.50') === 123450 && FmExpenses::senFrom('0.01') === 1);
check('RM tidak sah ditolak', FmExpenses::senFrom('') === null && FmExpenses::senFrom('0') === null && FmExpenses::senFrom('-5') === null && FmExpenses::senFrom('1.234') === null && FmExpenses::senFrom('abc') === null && FmExpenses::senFrom('99999999') === null);
check('jumlah dalam perkataan', FmExpenses::words(9200) === 'Ninety Two Ringgit Only' && FmExpenses::words(9250) === 'Ninety Two Ringgit And Fifty Sen Only' && FmExpenses::words(5) === 'Five Sen Only');
check('no. rekod', FmExpenses::no(['id' => 42]) === 'BLJ-00042');
try { $db = db(); } catch (RuntimeException $ex) { fwrite(STDOUT, "SKIP integrasi: tiada config DB testing\n"); exit($failures === 0 ? 0 : 1); }
$st = $a = $b = $ownerId = $adminId = 0;
$cleanup = static function () use ($db, &$a, &$b, &$st, &$ownerId, &$adminId): void {
    foreach ([$a, $b] as $br) if ($br) $db->exec('DELETE FROM fm_v2_expenses WHERE branch_id=' . (int) $br);
    foreach ([$ownerId, $adminId] as $id) if ($id) $db->exec('DELETE FROM fm_v2_users WHERE id=' . (int) $id);
    foreach ([$a, $b, $st] as $br) if ($br) $db->exec('DELETE FROM fm_v2_branches WHERE id=' . (int) $br);
};
try {
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES('ZZ Exp A')"); $a = (int) $db->lastInsertId();
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES('ZZ Exp B')"); $b = (int) $db->lastInsertId();
    $mk = function (string $role, ?int $br) use ($db): array {
        $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role,branch_id) VALUES(?,?,?,?)')->execute(['zz_exp_' . bin2hex(random_bytes(6)), 'x', $role, $br]);
        return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $br, 'active' => 1];
    };
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES('Stor Utama')"); $st = (int) $db->lastInsertId();
    $o = $mk('owner', null); $ownerId = $o['id']; $ad = $mk('admin', $a); $adminId = $ad['id'];
    $svc = new FmExpenses($db);
    $in = ['kind' => 'purchase', 'branch_id' => (string) $a, 'exp_date' => date('Y-m-d'), 'exp_time' => '10:30', 'category' => 'Spare part', 'supplier' => 'IFIX', 'ref_no' => 'ZZ-1', 'amount' => '120.50', 'status' => 'unpaid', 'note' => 'ujian'];
    $r = $svc->create($ad, $in, null);
    check('admin simpan cawangan sendiri', $r['ok'] === true && (int) $db->query('SELECT amount_sen FROM fm_v2_expenses WHERE id=' . (int) $r['id'])->fetchColumn() === 12050);
    check('admin tidak boleh cawangan lain', !$svc->create($ad, ['branch_id' => (string) $b, 'ref_no' => 'ZZ-2'] + $in, null)['ok']);
    check('owner boleh mana-mana cawangan', $svc->create($o, ['branch_id' => (string) $b, 'ref_no' => 'ZZ-3'] + $in, null)['ok']);
    check('Stor Utama ditolak', !$svc->create($o, ['branch_id' => (string) $st, 'ref_no' => 'ZZ-7'] + $in, null)['ok']);
    check('pembekal luar senarai / salah kategori ditolak', isset($svc->create($ad, ['supplier' => 'Taip Sendiri', 'ref_no' => 'ZZ-8'] + $in, null)['errors']['supplier']) && isset($svc->create($ad, ['supplier' => 'FBADS', 'ref_no' => 'ZZ-9'] + $in, null)['errors']['supplier']) && $svc->create($ad, ['category' => 'FB Ads', 'supplier' => 'FBADS', 'ref_no' => 'ZZ-10'] + $in, null)['ok']);
    check('duplikat pembekal + rujukan ditolak', isset($svc->create($ad, $in, null)['errors']['ref_no']));
    check('dibayar wajib wang dari + cara bayaran', ($e = $svc->create($ad, ['status' => 'paid', 'ref_no' => 'ZZ-4'] + $in, null)) && isset($e['errors']['money_from'], $e['errors']['pay_mode']));
    check('dibayar sah', $svc->create($ad, ['status' => 'paid', 'money_from' => 'Petty cash', 'pay_mode' => 'Tunai', 'ref_no' => 'ZZ-5'] + $in, null)['ok']);
    check('harga/kategori tidak sah ditolak', ($e = $svc->create($ad, ['amount' => 'x', 'category' => 'Hack', 'ref_no' => 'ZZ-6'] + $in, null)) && isset($e['errors']['amount'], $e['errors']['category']));
    check('staf ditolak', (function () use ($svc, $in, $a): bool { try { $svc->create(['id' => 1, 'role' => 'staff', 'branch_id' => $a, 'active' => 1], $in, null); return false; } catch (FmForbidden) { return true; } })());
    $pa = $svc->page($ad); $po = $svc->page($o);
    check('admin nampak cawangan sendiri sahaja', $pa['total'] === 3 && $po['total'] >= 4);
    check('penapis cawangan/kategori/tarikh', $svc->page($o, '', 1, ['branch' => $b])['total'] === 1 && $svc->page($o, '', 1, ['category' => 'FB Ads'])['total'] >= 1 && $svc->page($o, '', 1, ['from' => '2999-01-01'])['total'] === 0 && $svc->page($o, '', 1, ['from' => date('Y-m-d'), 'to' => date('Y-m-d'), 'branch' => $a])['total'] === 3 && $svc->page($ad, '', 1, ['branch' => $b])['total'] === 3);
    check('carian rujukan', $svc->page($o, 'ZZ-3')['total'] === 1);
    // V2.171 tindakan owner + statistik
    $row = $db->query('SELECT id FROM fm_v2_expenses WHERE ref_no="ZZ-1" AND branch_id=' . $a)->fetch(); $rid = (int) $row['id'];
    $forb = function (callable $fn): bool { try { $fn(); return false; } catch (FmForbidden) { return true; } };
    check('admin tidak boleh edit/padam/bayar', $forb(fn () => $svc->update($ad, $rid, $in, null)) && $forb(fn () => $svc->remove($ad, $rid)) && $forb(fn () => $svc->markPaid($ad, $rid, 'Petty cash', 'Tunai')));
    check('owner tandakan dibayar terus', $svc->markPaid($o, $rid, 'Petty cash', 'Tunai')['ok'] && !$svc->markPaid($o, $rid)['ok'] && $db->query('SELECT status FROM fm_v2_expenses WHERE id=' . $rid)->fetchColumn() === 'paid');
    check('owner edit rekod (sendiri tidak dianggap duplikat)', $svc->update($o, $rid, ['amount' => '200.00', 'status' => 'paid', 'money_from' => 'Petty cash', 'pay_mode' => 'Tunai'] + $in, null)['ok'] && (int) $db->query('SELECT amount_sen FROM fm_v2_expenses WHERE id=' . $rid)->fetchColumn() === 20000);
    $stt = $svc->stats($o, $a);
    check('statistik harian/bulanan', $stt['day']['purchase'] >= 20000 && $stt['month']['purchase'] >= $stt['day']['purchase'] && $stt['day']['expense'] === 0);
    check('padam lembut: hilang dari senarai & statistik', ($n0 = $svc->page($o, 'ZZ-1')['total']) >= 1 && $svc->remove($o, $rid) && $svc->page($o, 'ZZ-1')['total'] === $n0 - 1 && $svc->stats($o, $a)['day']['purchase'] < $stt['day']['purchase'] && $svc->receiptFile($o, $rid) === null);
    check('rekod dipadam tak boleh diedit', !$svc->update($o, $rid, $in, null)['ok']);
    $v1 = $svc->create($ad, ['ref_no' => 'ZZ-PV'] + $in, null);
    check('PV: admin cawangan sendiri ya, cawangan lain tidak, dipadam tidak', $svc->voucher($ad, (int) $v1['id']) !== null && $svc->voucher(['id' => 0, 'role' => 'admin', 'branch_id' => $b, 'active' => 1], (int) $v1['id']) === null && $svc->voucher($o, (int) $v1['id'])['branch_name'] === 'ZZ Exp A' && $svc->remove($o, (int) $v1['id']) && $svc->voucher($o, (int) $v1['id']) === null);
    $v2 = $svc->create($ad, ['ref_no' => 'ZZ-PV2'] + $in, null); $v2id = (int) $v2['id'];
    check('simpan PV: admin ditolak, owner auto nombor, format salah ditolak', $forb(fn () => $svc->savePv($ad, $v2id, 'PV-9')) && !$svc->savePv($o, $v2id, '<b>')['ok'] && $svc->savePv($o, $v2id, '')['pv_no'] === 'PV-' . str_pad((string) $v2id, 5, '0', STR_PAD_LEFT) && $svc->savePv($o, $v2id, 'PV-77')['ok']);
    $pr = array_values(array_filter($svc->page($o, 'ZZ-PV2')['rows'], fn ($x) => (int) $x['id'] === $v2id))[0] ?? [];
    check('PV tersimpan dipapar pada senarai', ($pr['pv_no'] ?? '') === 'PV-77' && str_contains(FmInventoryPages::expenses('t', [], [], ['rows' => [$pr], 'total' => 1, 'page' => 1, 'pages' => 1, 'sum_sen' => 1], [], [], '', false, true, 'list'), 'fm-exp-haspv'));
    // V2.175 belum bayar sebulan
    $m0 = date('Y-m');
    for ($k = 0; $k < 12; $k++) $svc->create($ad, ['ref_no' => 'ZZ-UP' . $k, 'status' => 'unpaid'] + $in, null);
    $up = $svc->unpaidPage($o, $m0, 1, $a); $up2 = $svc->unpaidPage($o, $m0, 2, $a);
    check('belum bayar: 10 setiap halaman, halaman 2 ada baki, bulan tidak sah = semasa', count($up['rows']) === 10 && $up['pages'] >= 2 && count($up2['rows']) >= 2 && $svc->unpaidPage($o, 'x', 1, $a)['month'] === $m0 && $up['prev'] < $m0 && $up['next'] > $m0);
    check('belum bayar: bulan lain kosong, admin ikut cawangan sendiri, bayar keluar dari senarai', $svc->unpaidPage($o, '2001-01', 1, $a)['total'] === 0 && $svc->unpaidPage($ad, $m0, 1, $b)['total'] === $up['total'] && $svc->markPaid($o, (int) $up['rows'][0]['id'], 'Petty cash', 'Tunai')['ok'] && $svc->unpaidPage($o, $m0, 1, $a)['total'] === $up['total'] - 1);
    $html = FmInventoryPages::expenseUnpaid($up);
    check('belum bayar: paparan ada anak panah bulan + pager bulat', str_contains($html, 'fm-rpager') && str_contains($html, 'Bulan seterusnya') && str_contains($html, 'fm-rp-on'));
    // V2.176 senarai PV ikut bulan
    $pp = $svc->pvPage($o, '', 1);
    check('senarai PV: bulan semasa memuat PV disimpan, bulan lain kosong, 10/halaman, admin skop cawangan', $pp['total'] >= 1 && $svc->pvPage($o, '', 1, '2001-01')['total'] === 0 && $pp['next'] > $pp['month'] && count($pp['rows']) <= 10 && $svc->pvPage(['id' => 0, 'role' => 'admin', 'branch_id' => $b, 'active' => 1], '', 1)['total'] === 0);
    check('paparan senarai PV', str_contains(FmInventoryPages::pvList($pp, ''), 'Bulan seterusnya') && str_contains(FmInventoryPages::pvList($pp, ''), 'PV-77'));
    // V2.177 tandakan banyak dibayar
    $bm = []; foreach ([['ZZ-BM1', 'Petty cash', 'Tunai'], ['ZZ-BM2', '', ''], ['ZZ-BM3', 'Akaun bank', 'Kad']] as [$rf, $mf, $pm]) { $x = $svc->create($ad, ['ref_no' => $rf, 'status' => 'unpaid', 'money_from' => $mf, 'pay_mode' => $pm] + $in, null); $bm[] = (int) $x['id']; }
    $r0 = $svc->markPaidMany($o, $bm);
    check('bayar banyak: terus dibayar tanpa wang dari/cara, nilai rekod dikekalkan', $r0 === ['paid' => 3, 'skipped' => 0] && $db->query('SELECT status FROM fm_v2_expenses WHERE id=' . $bm[1])->fetchColumn() === 'paid' && $db->query('SELECT money_from FROM fm_v2_expenses WHERE id=' . $bm[0])->fetchColumn() === 'Petty cash');
    $r1 = $svc->markPaidMany($o, [$bm[1], $bm[0], 0, -3]);
    check('bayar banyak: yang sudah dibayar dilangkau', $r1 === ['paid' => 0, 'skipped' => 2]);
    $one = $svc->create($ad, ['ref_no' => 'ZZ-BM5', 'status' => 'unpaid'] + $in, null); $oneId = (int) $one['id'];
    check('bayar satu rekod terus (tanpa wang dari/cara)', $svc->markPaid($o, $oneId)['ok'] && $db->query('SELECT status FROM fm_v2_expenses WHERE id=' . $oneId)->fetchColumn() === 'paid' && !$svc->markPaid($o, $oneId)['ok']);
    check('bayar banyak: admin ditolak, nilai tidak sah tidak disimpan', $forb(fn () => $svc->markPaidMany($ad, $bm)) && ($x2 = $svc->create($ad, ['ref_no' => 'ZZ-BM4', 'status' => 'unpaid'] + $in, null)) && $svc->markPaidMany($o, [(int) $x2['id']], 'Hack', 'Hack')['paid'] === 1 && $db->query('SELECT money_from FROM fm_v2_expenses WHERE id=' . (int) $x2['id'])->fetchColumn() !== 'Hack');
    check('bayar banyak: paparan ada kotak semak + butang', str_contains(FmInventoryPages::expenseUnpaid($svc->unpaidPage($o, date('Y-m'), 1, $a), 't', true), 'data-fm-all="ids[]"') && !str_contains(FmInventoryPages::expenseUnpaid($svc->unpaidPage($o, date('Y-m'), 1, $a)), 'data-fm-all'));
} finally { $cleanup(); }
exit($failures === 0 ? 0 : 1);
