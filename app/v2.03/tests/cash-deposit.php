<?php
declare(strict_types=1);
// V2.180 Cash Deposit kaunter: akses kaunter sahaja, satu rekod sehari, skop cawangan, jualan tunai sistem. Data rekaan "ZZ CD", dibuang semula.
ob_start();
require dirname(__DIR__) . '/private/inventory-pages.php';
$fail = 0;
function cdc(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }
cdc('tarikh: hari ini sah, esok dan 1 tahun lepas tidak', FmCashDeposits::validDate(date('Y-m-d')) && !FmCashDeposits::validDate(date('Y-m-d', strtotime('+1 day'))) && !FmCashDeposits::validDate(date('Y-m-d', strtotime('-400 days'))) && !FmCashDeposits::validDate('2026-02-30') && !FmCashDeposits::validDate('x'));
cdc('bukan kaunter ditolak (owner/admin/staf biasa tiada id)', !FmCashDeposits::allowed(['role' => 'owner', 'id' => 1, 'branch_id' => 1, 'active' => 1]) && !FmCashDeposits::allowed(['role' => 'admin', 'id' => 1, 'branch_id' => 1, 'active' => 1]) && !FmCashDeposits::allowed([]));
try { $db = db(); } catch (RuntimeException $e) { echo "SKIP integrasi: tiada config DB testing\n"; exit($fail === 0 ? 0 : 1); }
$clean = static function () use ($db): void {
    foreach (["DELETE FROM fm_v2_cash_deposits WHERE branch_id IN (SELECT id FROM fm_v2_branches WHERE name LIKE 'ZZ CD%')",
              "DELETE FROM fm_v2_repair_payments WHERE repair_id IN (SELECT id FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ CD%')",
              "DELETE FROM fm_v2_repair_history WHERE repair_id IN (SELECT id FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ CD%')",
              "DELETE FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ CD%'",
              "DELETE FROM fm_v2_staff_profiles WHERE user_id IN (SELECT id FROM fm_v2_users WHERE username LIKE 'zz_cd_%')",
              "DELETE FROM fm_v2_users WHERE username LIKE 'zz_cd_%'", "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ CD%'"] as $sql) $db->exec($sql);
};
try {
    $clean();
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES ('ZZ CD A'),('ZZ CD B')");
    $A = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name='ZZ CD A'")->fetchColumn();
    $B = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name='ZZ CD B'")->fetchColumn();
    $mk = static function (string $n, string $role, int $br, ?string $pos) use ($db): array {
        $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role,branch_id) VALUES(?,?,?,?)')->execute([$n, 'x', $role, $br]);
        $id = (int) $db->lastInsertId();
        if ($pos !== null) $db->prepare('INSERT INTO fm_v2_staff_profiles(user_id,full_name,position) VALUES(?,?,?)')->execute([$id, $n, $pos]);
        return ['id' => $id, 'role' => $role, 'branch_id' => $br, 'active' => 1];
    };
    $ca = $mk('zz_cd_ca', 'staff', $A, 'counter'); $cb = $mk('zz_cd_cb', 'staff', $B, 'counter'); $tech = $mk('zz_cd_t', 'staff', $A, 'technician'); $adm = $mk('zz_cd_ad', 'admin', $A, null);
    cdc('kaunter dibenarkan; staf teknisyen dan admin tidak', FmCashDeposits::allowed($ca) && !FmCashDeposits::allowed($tech) && !FmCashDeposits::allowed($adm));
    $svc = new FmCashDeposits($db);
    $today = date('Y-m-d'); $yest = date('Y-m-d', strtotime('-1 day'));
    $bad = $svc->save($ca, ['sales_date' => $today, 'deposit' => 'abc'], []);
    cdc('jumlah tidak sah ditolak', !$bad['ok'] && isset($bad['errors']['deposit']));
    cdc('tarikh akan datang ditolak', isset($svc->save($ca, ['sales_date' => date('Y-m-d', strtotime('+2 days')), 'deposit' => '10'], [])['errors']['sales_date']));
    cdc('baki tidak sah ditolak', isset($svc->save($ca, ['sales_date' => $yest, 'deposit' => '10', 'balance' => '-3'], [])['errors']['balance']));
    $ok = $svc->save($ca, ['sales_date' => $yest, 'deposit' => '2,430.00', 'balance' => '0', 'note' => 'AFIQ'], []);
    $row = $svc->find($ca, $yest);
    cdc('simpan deposit semalam', $ok['ok'] && $row !== null && (int) $row['deposit_sen'] === 243000 && (int) $row['balance_sen'] === 0 && $row['note'] === 'AFIQ');
    $up = $svc->save($ca, ['sales_date' => $yest, 'deposit' => '2500', 'balance' => '10.50', 'note' => 'ubah'], []);
    $n = (int) $db->query("SELECT COUNT(*) FROM fm_v2_cash_deposits WHERE branch_id=$A AND sales_date='$yest'")->fetchColumn();
    $row = $svc->find($ca, $yest);
    cdc('simpan semula tarikh sama = kemas kini, bukan duplikat', $up['ok'] && $n === 1 && (int) $row['deposit_sen'] === 250000 && (int) $row['balance_sen'] === 1050);
    cdc('cawangan lain tidak nampak rekod', $svc->find($cb, $yest) === null && $svc->recent($cb) === []);
    cdc('fail resit tiada = null; kind tidak sah = null', $svc->file($ca, (int) $row['id'], 'bank') === null && $svc->file($ca, (int) $row['id'], 'x') === null && $svc->file($cb, (int) $row['id'], 'bank') === null);
    try { $svc->save($adm, ['sales_date' => $today, 'deposit' => '1'], []); cdc('admin tidak boleh simpan', false); } catch (FmForbidden $e) { cdc('admin tidak boleh simpan', true); }
    $strip = $svc->strip($ca, $today);
    cdc('jalur 7 hari, semalam ditanda siap, hari lain belum', count($strip) === 7 && $strip[6]['date'] === $today && $strip[5]['date'] === $yest && $strip[5]['done'] && !$strip[6]['done'] && !$strip[0]['done']);
    // Jualan tunai sistem: bayaran tunai tiket cawangan A semalam (tolak refund tunai); bayaran kad tidak dikira.
    $db->prepare("INSERT INTO fm_v2_repairs(ticket_no,branch_id,customer_name,customer_phone,device_brand,device_model,issue,status,created_by) VALUES('ZZ-CD-1',?,?,?,?,?,?,?,?)")->execute([$A, 'ZZ CD pelanggan', '0123450000', 'Apple', 'ZZ', 'x', 'paid', $ca['id']]);
    $rid = (int) $db->lastInsertId();
    $ins = $db->prepare('INSERT INTO fm_v2_repair_payments(repair_id,type,method,amount_sen,created_by,created_at) VALUES(?,?,?,?,?,?)');
    $ins->execute([$rid, 'payment', 'cash', 50000, $ca['id'], "$yest 10:00:00"]); $ins->execute([$rid, 'payment', 'card', 70000, $ca['id'], "$yest 11:00:00"]); $ins->execute([$rid, 'refund', 'cash', 5000, $ca['id'], "$yest 12:00:00"]);
    cdc('jualan tunai sistem = tunai tolak refund tunai (kad dikecualikan)', $svc->systemCash($ca, $yest) === 45000 && $svc->systemCash($cb, $yest) === 0);
    $html = FmInventoryPages::cashDeposit('tok', 'ZZ CD A', $strip, $yest, 45000, $row, [], [], [$row + ['_sys' => 45000]], true);
    cdc('halaman: jalur, borang 2 gambar, senarai terkini, escape', str_contains($html, 'name="bank"') && str_contains($html, 'name="cdm"') && str_contains($html, 'Deposit terkini') && str_contains($html, 'name="balance"') && str_contains($html, 'enctype="multipart/form-data"') && !preg_match('/\sstyle=/', $html));
    $rw = array_replace($row, ['bank_receipt' => str_repeat('a', 32) . '.png', 'cdm_receipt' => str_repeat('b', 32) . '.pdf', '_sys' => 45000]);
    $ph = FmInventoryPages::cashDeposit('tok', 'ZZ CD A', $strip, $yest, 45000, $rw, [], [], [$rw], false);
    cdc('resit gambar = pop-up <dialog> di halaman sama; PDF = pautan tab baharu', str_contains($ph, 'data-fm-open="cdr-' . (int) $rw['id'] . '-bank"') && str_contains($ph, '<dialog class="fm-modal fm-rc-modal" id="cdr-' . (int) $rw['id'] . '-bank"') && str_contains($ph, 'data-src="inventory.php?cash_file=') && !str_contains($ph, 'data-fm-open="cdr-' . (int) $rw['id'] . '-cdm"') && str_contains($ph, 'target="_blank"') && !preg_match('/\sstyle=/', $ph));
    $at = $svc->attach($ca, (int) $row['id'], []);
    cdc('upload tanpa gambar ditolak; cawangan lain tidak jumpa rekod', !$at['ok'] && str_contains($at['error'], 'Pilih gambar') && !$svc->attach($cb, (int) $row['id'], [])['ok'] && $svc->attach($cb, (int) $row['id'], [])['error'] === 'Rekod tidak dijumpai.');
    $none = array_replace($row, ['bank_receipt' => null, 'cdm_receipt' => null, '_sys' => 45000]);
    $pn = FmInventoryPages::cashDeposit('tok', 'ZZ CD A', $strip, $yest, 45000, $none, [], [], [$none], false, 'Gambar dimuat naik.', 'Ralat ujian');
    cdc('senarai: butang upload + pop-up bagi rekod tanpa gambar; tiada jika lengkap', str_contains($pn, 'data-fm-open="cdu-' . (int) $none['id'] . '"') && str_contains($pn, 'name="do" value="cash_deposit_upload"') && str_contains($pn, 'Gambar dimuat naik.') && str_contains($pn, 'Ralat ujian') && !str_contains($ph, 'cdu-'));
    // V2.181 paparan owner
    $own = ['id' => 0, 'role' => 'owner', 'active' => 1];
    $ownRow = (int) $db->query("SELECT id FROM fm_v2_users WHERE role='owner' AND active=1 ORDER BY id LIMIT 1")->fetchColumn();
    $own['id'] = $ownRow ?: (int) $ca['id'];
    cdc('owner boleh lihat; admin/staf biasa tidak; kaunter boleh', FmCashDeposits::canView($own) && FmCashDeposits::canView($ca) && !FmCashDeposits::canView($adm) && !FmCashDeposits::canView($tech));
    $nb = $svc->ownerSave($own, ['sales_date' => $yest, 'deposit' => '100'], []);
    cdc('owner mesti pilih cawangan sah', !$nb['ok'] && isset($nb['errors']['branch_id']) && isset($svc->ownerSave($own, ['branch_id' => '999999', 'sales_date' => $yest, 'deposit' => '100'], [])['errors']['branch_id']));
    $three = date('Y-m-d', strtotime('-3 days'));
    $os = $svc->ownerSave($own, ['branch_id' => (string) $B, 'sales_date' => $three, 'deposit' => '321.50', 'balance' => '1', 'note' => 'owner'], []);
    $orow = $svc->findIn($B, $three);
    cdc('owner simpan untuk cawangan B; kaunter A tidak nampak', $os['ok'] && $orow !== null && (int) $orow['deposit_sen'] === 32150 && $svc->find($ca, $three) === null && $svc->find($cb, $three) !== null);
    $dl = $svc->daily($own, $three);
    $dB = array_column($dl['rows'], null, 'name')['ZZ CD B'] ?? [];
    $dy = array_column($svc->daily($own, $yest)['rows'], null, 'name')['ZZ CD A'] ?? [];
    $dh = FmInventoryPages::cashDaily($dl);
    $thrown = false;
    try { $svc->daily($ca, $three); } catch (FmForbidden $e) { $thrown = true; }
    cdc('Cash Harian: cash in hand = deposit + baki; jualan bersih padan jualan tunai sistem; kaunter ditolak', (int) ($dB['cash'] ?? -1) === 32250 && ($dB['has'] ?? false) === true && (int) ($dy['net'] ?? -1) === $svc->systemCash($ca, $yest) && $thrown);
    cdc('Cash Harian: halaman ada kad ringkasan, jadual, navigasi tarikh, tiada style inline', str_contains($dh, 'fm-cdd-kpis') && str_contains($dh, 'ZZ CD B') && str_contains($dh, 'view=cash_daily&amp;date=') && !preg_match('/\sstyle=/', $dh));
    $dhe = FmInventoryPages::cashDaily($dl, 'tok', '', '', true);
    cdc('Cash Harian: Management tiada; mod biasa ada butang Edit kanan bawah; mod edit = medan dep[id] + Simpan + Batal', !array_key_exists('Management', array_column($dl['rows'], 'id', 'name')) && str_contains($dh, 'fm-cdd-editbtn') && str_contains($dh, 'edit=1') && !str_contains($dh, 'name="dep[') && str_contains($dhe, 'name="dep[' . $B . ']"') && str_contains($dhe, 'value="321.50"') && str_contains($dhe, 'value="cash_daily_save"') && str_contains($dhe, 'Batal') && !str_contains($dhe, 'fm-cdd-editbtn'));
    $sv0 = $svc->dailySave($own, $three, [$B => '400', 999999 => '5']);
    $sv1 = $svc->dailySave($own, $three, [$B => '400']);
    $sv2 = $svc->dailySave($own, $three, [$B => 'abc']);
    $sv3 = $svc->dailySave($own, $three, [$B => '']);
    $rowB = $svc->findIn($B, $three);
    cdc('Cash Harian: simpan mod edit menggantikan deposit, kekalkan baki/nota; sama/kosong dilangkau; tidak sah ditolak; kaunter ditolak', $sv0['saved'] === 1 && !$sv0['errors'] && (int) $rowB['deposit_sen'] === 40000 && (int) $rowB['balance_sen'] === 100 && $rowB['note'] === 'owner' && $sv1['saved'] === 0 && !$sv1['errors'] && $sv2['saved'] === 0 && count($sv2['errors']) === 1 && $sv3['saved'] === 0 && !$sv3['errors'] && (int) $db->query("SELECT COUNT(*) FROM fm_v2_cash_deposits WHERE branch_id=$B AND sales_date='$three'")->fetchColumn() === 1);
    $thr2 = false;
    try { $svc->dailySave($ca, $three, [$B => '1']); } catch (FmForbidden $e) { $thr2 = true; }
    cdc('Cash Harian: dailySave ditolak untuk bukan owner', $thr2);
    $db->exec("UPDATE fm_v2_cash_deposits SET bank_receipt='zz-test.png', cdm_receipt='zz-test.pdf' WHERE branch_id=$B AND sales_date='$three'");
    $dh2 = FmInventoryPages::cashDaily($svc->daily($own, $three), 'tok');
    cdc('Cash Harian: nilai cash in hand jadi pautan pop-up gambar (resit + CDM PDF); label tanpa (deposit)', str_contains($dh2, 'id="cdi-' . $B . '"') && str_contains($dh2, 'data-fm-open="cdi-' . $B . '"') && str_contains($dh2, 'k=cdm') && str_contains($dh2, 'k=bank') && !str_contains($dh2, 'Cash in hand (deposit)') && !str_contains($dh, 'id="cdi-' . $B . '"'));
    $yr = $svc->yearly($own, (int) date('Y', strtotime($three)));
    $yB = array_column($yr['rows'], null, 'name')['ZZ CD B'] ?? [];
    $m3 = (int) date('n', strtotime($three));
    $yh = FmInventoryPages::cashYearly($yr);
    $thr3 = false;
    try { $svc->yearly($ca, 2026); } catch (FmForbidden $e) { $thr3 = true; }
    cdc('Laporan tahunan: jumlah deposit bulan B betul, Management tiada, jumlah ikut bulan, kaunter ditolak', (int) ($yB['dep'][$m3] ?? 0) >= 40000 && (int) $yr['tdep'][$m3] >= (int) $yB['dep'][$m3] && !array_key_exists('Management', array_column($yr['rows'], 'dep', 'name')) && $thr3);
    cdc('Laporan tahunan: halaman ada dua jadual, navigasi tahun, tiada style inline; Cash Harian ada pautan laporan', str_contains($yh, 'Cash Balancing') && str_contains($yh, 'Jualan ') && str_contains($yh, 'view=cash_yearly&amp;year=') && !preg_match('/\sstyle=/', $yh) && str_contains($dh, 'view=cash_yearly'));
    $pgo = $svc->ownerPage($own, 0, '', 1);
    $pgb = $svc->ownerPage($own, $B, date('Y-m', strtotime($three)), 1);
    $stB = array_column($pgb['stats'], 'sen', 'name');
    cdc('statistik bulanan: semua cawangan disenarai, jumlah cawangan B betul', isset($stB['ZZ CD B']) && $stB['ZZ CD B'] >= 32150 && count($pgb['stats']) >= 2 && $pgb['stat_month'] === date('Y-m', strtotime($three)) && $svc->ownerPage($own, 0, '', 1)['stat_month'] === date('Y-m'));
    cdc('owner lihat semua cawangan; tapis cawangan + bulan', $pgo['total'] >= 2 && $pgb['total'] >= 1 && $pgb['rows'][0]['branch_name'] === 'ZZ CD B' && $pgb['sum'] >= 32150 && $svc->ownerPage($own, $A, '', 1)['total'] >= 1);
    try { $svc->ownerSave($ca, ['branch_id' => (string) $A, 'sales_date' => $yest, 'deposit' => '1'], []); cdc('kaunter tidak boleh guna ownerSave', false); } catch (FmForbidden $e) { cdc('kaunter tidak boleh guna ownerSave', true); }
    try { $svc->ownerPage($ca, 0, '', 1); cdc('kaunter tidak boleh guna ownerPage', false); } catch (FmForbidden $e) { cdc('kaunter tidak boleh guna ownerPage', true); }
    $ownerHtml = FmInventoryPages::cashDepositOwner('tok', [['id' => 1, 'name' => 'ZZ <i>X']], ['rows' => [array_replace($row, ['branch_name' => 'ZZ CD A', '_sys' => 45000, 'bank_receipt' => null, 'cdm_receipt' => null])], 'total' => 1, 'page' => 1, 'pages' => 2, 'sum' => 250000], 0, '', ['note' => '"><script>'], ['deposit' => 'salah'], '', '', true);
    cdc('halaman owner: butang + Tambah, pop-up borang, jadual, tapis, escape, auto-buka bila ralat', str_contains($ownerHtml, 'data-fm-open="cd-add"') && str_contains($ownerHtml, 'id="cd-add"') && str_contains($ownerHtml, 'data-fm-showopen') && str_contains($ownerHtml, 'name="branch_id"') && str_contains($ownerHtml, 'name="bank"') && str_contains($ownerHtml, 'name="cdm"') && str_contains($ownerHtml, '<th>Cawangan</th>') && str_contains($ownerHtml, 'name="month"') && !str_contains($ownerHtml, '<i>X') && !str_contains($ownerHtml, '<script>') && str_contains($ownerHtml, 'cdu-') && !preg_match('/\sstyle=/', $ownerHtml));
    $x = FmInventoryPages::cashDeposit('tok', '<u>ZZ', $strip, $yest, 0, null, ['note' => '"><script>'], ['deposit' => 'salah'], [], false);
    cdc('halaman escape input dan tunjuk ralat', !str_contains($x, '<script>') && !str_contains($x, '<u>ZZ') && str_contains($x, 'salah'));
} finally { $clean(); }
exit($fail === 0 ? 0 : 1);
