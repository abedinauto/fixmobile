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
} finally { $cleanup(); }
exit($failures === 0 ? 0 : 1);
