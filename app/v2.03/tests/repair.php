<?php
declare(strict_types=1);
// Repair, stok dan bayaran. Ujian kebenaran tanpa DB; ujian penuh hanya pada DB TESTING
// (perlu private/config.local.json). Data rekaan "ZZ" dicipta dan dibuang semula.
ob_start();
require dirname(__DIR__) . '/private/repair-pages.php';
$failures = 0;
function check(string $name, bool $cond): void { global $failures; fwrite(STDOUT, ($cond ? 'PASS ' : 'FAIL ') . $name . "\n"); $failures += $cond ? 0 : 1; }
$owner = ['id' => 1, 'role' => 'owner', 'branch_id' => null, 'active' => 1];
check('owner semua kebenaran', fm_can($owner, 'parts.manage') && fm_can($owner, 'payment.refund'));
// Invois dibayar: owner pilih satu tarikh (medan Tarikh), bukan owner kekal navigasi hari
$pdata = ['rows' => [], 'total' => 0, 'pages' => 1, 'page' => 1, 'sum_sen' => 0];
$pbase = ['d' => '2026-12-24', 'q' => '', 'branch' => 0, 'method' => ''];
$ph = FmRepairPages::paidList($pdata, $pbase + ['owner_date' => true], [], 'c');
check('owner: medan Tarikh satu sahaja', str_contains($ph, 'name="d"') && substr_count($ph, 'name="d"') === 1 && str_contains($ph, 'type="date"') && str_contains($ph, 'value="2026-12-24"') && !str_contains($ph, 'name="from"'));
$ph = FmRepairPages::paidList($pdata, $pbase + ['owner_date' => false], [], 'c');
check('bukan owner: tiada medan tarikh, hidden d kekal', !str_contains($ph, 'type="date"') && str_contains($ph, 'type="hidden" name="d"'));
$ph = FmRepairPages::paidList($pdata, ['q' => 'R26-000002'] + $pbase + ['owner_date' => true], [], 'c');
check('carian: semua tarikh, tiada navigasi hari/medan tarikh', str_contains($ph, 'semua tarikh') && !str_contains($ph, 'Hari sebelum') && !str_contains($ph, 'type="date"') && str_contains($ph, 'type="hidden" name="d"') && str_contains($ph, 'sepadan dengan carian'));
check('akaun tidak aktif tiada kebenaran', !fm_can(['role' => 'owner', 'active' => 0], 'repair.view'));
check('peranan tidak dikenali ditolak', !fm_can(['role' => 'x', 'active' => 1], 'repair.view'));
check('staff tidak boleh batal/refund/urus stok', !fm_can(['role' => 'staff', 'active' => 1], 'repair.cancel') && !fm_can(['role' => 'staff', 'active' => 1], 'payment.refund') && !fm_can(['role' => 'staff', 'active' => 1], 'parts.manage'));
check('mod bayaran: boost/drawing tidak boleh dipilih tetapi label lama kekal', !isset(FmRepair::METHODS['boost']) && !isset(FmRepair::METHODS['drawing']) && FmRepair::methodLabel('boost') === 'Boost' && FmRepair::methodLabel('drawing') === 'Drawing' && FmRepair::methodLabel('ewallet') === 'E-wallet' && FmRepair::methodLabel('cash') === 'Tunai');
check('parseMoney', FmRepair::parseMoney('150.5') === 15050 && FmRepair::parseMoney('-5') === null);
foreach (['received'=>'Pending','diagnosing'=>'Repair','waiting_parts'=>'Pending','repairing'=>'Repair','ready'=>'Complete','rejected'=>'Reject','collected'=>'Delivered','cancelled'=>'Cancelled'] as $st=>$label) {
    check('display status ' . $st, FmRepair::displayStatus(['status'=>$st,'kind'=>'repair']) === $label);
    check('display warranty ' . $st, FmRepair::displayStatus(['status'=>$st,'kind'=>'warranty']) === (in_array($st,FmRepair::FINAL,true) ? $label : 'Return'));
}
foreach (FmRepair::DISPLAY_STATUSES as $label) check('display filter ' . $label, FmRepair::displayStatusFilter($label) !== null);
check('unknown display filter denied', FmRepair::displayStatusFilter('invalid') === null);
$special = ['kind' => 'special', 'name' => 'Upah Pasang'];
$normal = ['kind' => 'normal', 'name' => 'Pakej biasa'];
$intakeCases = [
    [['damage' => ['LCD', 'Bateri']], null, 'LCD, Bateri', null],
    [['damage' => ['LCD']], $special, 'LCD', 'package_id'],
    [[], $special, 'Upah Pasang', null],
    [['issue' => 'Catatan tambahan'], $special, 'Catatan tambahan', 'package_id'],
    [['damage' => ['Lain-lain']], null, 'Lain-lain', 'issue'],
    [['damage' => ['Lain-lain'], 'issue' => 'Retak'], null, 'Lain-lain — Retak', null],
    [[], null, '', 'issue'],
    [['issue' => 'Skrin'], $normal, 'Skrin', null],
    [[], $normal, '', 'issue'],
    [['damage' => ['Bukan sah']], null, '', 'issue'],
    [['issue' => str_repeat('a', 2001)], $special, str_repeat('a', 2001), 'issue'],
];
foreach ($intakeCases as $i => [$input, $pkg, $issue, $error]) {
    $r = FmRepair::intakeIssue($input, $pkg);
    check('kerosakan/Special Case ' . ($i + 1), $r['issue'] === $issue && ($error === null ? $r['errors'] === [] : isset($r['errors'][$error])));
}
$row = ['id'=>3, 'customer_phone'=>'0123456789', 'status'=>'ready', 'ticket_no'=>'ZZ-TEST', 'device_brand'=>'Test <brand>', 'device_model'=>'Model', 'part_qty'=>0, 'passcode'=>'SECRET', 'tech_notes'=>'PRIVATE'];
$emptyParts = FmRepairPages::boardParts($owner, $row);
check('single empty parts button', str_contains($emptyParts, 'fm-sc-parts-empty') && str_contains($emptyParts, '>Kosong</a>') && substr_count($emptyParts, '<a ') === 1 && !str_contains($emptyParts, '<span'));
check('empty parts link', str_contains($emptyParts, 'repair.php?id=3&amp;focus=parts'));
check('filled parts button', str_contains(FmRepairPages::boardParts($owner, array_replace($row, ['part_qty'=>2])), '>2 unit</a>') && str_contains(FmRepairPages::boardParts($owner, array_replace($row, ['part_qty'=>2])), 'fm-sc-parts-filled'));
check('no parts edit link without permission', !str_contains(FmRepairPages::boardParts(['role'=>'owner','active'=>0], $row), 'href='));
$buttons = FmRepairPages::boardShortcuts($owner, $row);
check('payment shortcut disabled without parts', str_contains($buttons, 'disabled title="Tambah alat ganti dahulu" aria-label="Payment: tambah alat ganti dahulu"') && !str_contains($buttons, 'focus=payment'));
$row['part_qty'] = 2;
$buttons = FmRepairPages::boardShortcuts($owner, $row);
check('payment shortcut enabled with parts', str_contains($buttons, '&amp;pay=1'));
check('four icon-only shortcuts', substr_count($buttons, '<svg class="fm-action-icon"') === 4 && trim(strip_tags($buttons)) === '');
check('accessible shortcut names', substr_count($buttons, 'aria-label=') === 4);
foreach (['invoice','sticker'] as $kind) check('print shortcut ' . $kind, str_contains($buttons, '&amp;print=' . $kind));
check('receipt excluded from active board', !str_contains($buttons, 'print=receipt'));
check('receipt print retained', isset(FmRepairPages::PRINTS['receipt']));
check('WhatsApp local phone', str_starts_with(FmRepairPages::statusWhatsApp($row) ?? '', 'https://wa.me/60123456789?text='));
check('WhatsApp no internal notes or passcode', !str_contains($buttons,'SECRET') && !str_contains($buttons,'PRIVATE') && str_contains($buttons,'noopener noreferrer'));
$row['customer_phone'] = '+6591234567';
check('WhatsApp international phone', str_starts_with(FmRepairPages::statusWhatsApp($row) ?? '', 'https://wa.me/6591234567?text='));
$row['customer_phone'] = 'javascript:alert(1)';
check('WhatsApp invalid phone rejected', FmRepairPages::statusWhatsApp($row) === null);
check('inactive user no shortcuts', FmRepairPages::boardShortcuts(['role'=>'owner','active'=>0], $row) === '');
$row['status'] = 'collected';
check('closed ticket payment disabled', !str_contains(FmRepairPages::boardShortcuts($owner, $row), 'pay=1'));
$row['status'] = 'repairing'; $row['part_qty'] = 1; $row['fully_paid'] = 1;
check('invois dibayar penuh: butang bayar disabled', !str_contains(FmRepairPages::boardShortcuts($owner, $row), 'pay=1') && str_contains(FmRepairPages::boardShortcuts($owner, $row), 'Sudah dibayar penuh'));
$row['fully_paid'] = 0;
check('belum bayar penuh: butang bayar aktif', str_contains(FmRepairPages::boardShortcuts($owner, $row), 'pay=1'));
$row['status'] = 'collected';
$ticket = ['id'=>3,'status'=>'repairing','ticket_no'=>'ZZ-3','device_brand'=>'Test','device_model'=>'<script>x</script>','branch_name'=>'A','customer_name'=>'Test & user'];
$catalog = ['rows'=>[
    ['id'=>5,'sku'=>'LCD1','name'=>'<script>Part</script>','barcode'=>'AB123','brand'=>'Test','category'=>'LCD','price_sen'=>15000,'qty'=>2,'has_image'=>1,'warranty_months'=>12],
    ['id'=>6,'sku'=>'BAT1','name'=>'Battery','barcode'=>null,'brand'=>null,'category'=>'Battery','price_sen'=>5000,'qty'=>0,'has_image'=>0,'warranty_months'=>0],
], 'more'=>true];
$selected = [['id'=>9,'name'=>'LCD','sku'=>'LCD1','qty'=>2,'unit_price_sen'=>15000,'deducted'=>0]];
$picker = FmRepairPages::partPicker($owner, $ticket, $selected, $catalog, 'fake-csrf', 'grid', 'AB&123', 1);
check('picker grid and list toggle', str_contains($picker,'fm-picker-grid') && str_contains($picker,'layout=list') && str_contains($picker,'AB%26123'));
check('picker escapes labels', !str_contains($picker,'<script>') && str_contains($picker,'&lt;script&gt;Part&lt;/script&gt;'));
check('picker add only in-stock', substr_count($picker,'class="fm-picker-add fm-picker-hitform"') === 1 && substr_count($picker,'class="fm-picker-hit"') === 1 && str_contains($picker,'name="qty" value="1"') && str_contains($picker,'Stok habis') && str_contains($picker,'fm-picker-item is-out'));
check('picker image uses existing route', str_contains($picker,'inventory.php?img=5') && !str_contains($picker,'inventory.php?img=6'));
check('picker selected total and removal', str_contains($picker,'300.00') && str_contains($picker,'name="rp" value="9"') && str_contains($picker,'fake-csrf'));
check('picker editable unit price', str_contains($picker, 'part_line') && str_contains($picker, 'name="unit_price"') && str_contains($picker, 'value="150.00"'));
check('picker jadual: waranti, qty, baki dan buang', str_contains($picker, 'name="warranty"') && str_contains($picker, '12 bulan') && str_contains($picker, '1 minggu') && !str_contains($picker, 'fm-pl-left') && str_contains($picker, 'name="qty" form="fm-pl-9"') && str_contains($picker, 'part_remove'));
check('picker rejected hides price control', !str_contains(FmRepairPages::partPicker($owner,array_replace($ticket,['status'=>'rejected']),$selected,$catalog,'fake','grid','',1),'name="unit_price"'));
check('picker list mode', str_contains(FmRepairPages::partPicker($owner,$ticket,[],$catalog,'fake','list','',1),'fm-picker-list'));
check('picker forbidden controls', !str_contains(FmRepairPages::partPicker(['role'=>'owner','active'=>0],$ticket,[],$catalog,'fake','grid','',1),'<form'));
check('picker closed controls', !str_contains(FmRepairPages::partPicker($owner,array_replace($ticket,['status'=>'collected']),[],$catalog,'fake','grid','',1),'<form'));
check('picker URL clamps layout and page', FmRepairPages::pickerUrl(3,'bad','a&b',99999) === 'repair.php?id=3&focus=parts&layout=grid&q=a%26b&pg=2000');
$smart = FmRepairPages::smartStatus($owner,$ticket,'fake-csrf');
check('smart status uses real allowed transitions', str_contains($smart,'value="ready"') && str_contains($smart,'value="waiting_parts"') && str_contains($smart,'value="rejected"') && !str_contains($smart,'value="collected"'));
check('smart status safe labels and csrf', !str_contains($smart,'<script>') && str_contains($smart,'fake-csrf') && str_contains($smart,'name="expected" value="repairing"'));
check('smart status staff cannot cancel', !str_contains(FmRepairPages::smartStatus(['role'=>'staff','active'=>1],$ticket,'fake'),'value="cancelled"'));
$cell = FmRepairPages::tableStatus($owner,$ticket,'fake-csrf','all','group:Repair','A&B');
check('table status opens shared dialog', str_contains($cell['cell'],'data-fm-smart-open="fm-smart-3"') && str_contains($cell['action'],'data-fm-smart-open="fm-smart-3"') && substr_count($cell['dialog'],'<dialog') === 1);
check('table status preserves all filters', str_contains($cell['cell'],'q=A%26B') && str_contains($cell['dialog'],'name="return_q" value="A&amp;B"'));
$delivered = FmRepairPages::tableStatus($owner,array_replace($ticket,['status'=>'collected']),'fake');
check('Delivered table status is static', !str_contains($delivered['cell'],'<a ') && $delivered['dialog'] === '' && $delivered['action'] === '');
$cancelled = FmRepairPages::tableStatus($owner,array_replace($ticket,['status'=>'cancelled']),'fake');
check('Cancelled opens read-only dialog', str_contains($cancelled['cell'],'data-fm-smart-open') && !str_contains($cancelled['dialog'],'<form') && $cancelled['action'] === '');
$denied = FmRepairPages::tableStatus(['role'=>'owner','active'=>0],$ticket,'fake');
check('table status respects permissions', $denied['dialog'] === '' && !str_contains($denied['cell'],'<a '));
check('smart status closed or inactive denied', FmRepairPages::statusChoices($owner,array_replace($ticket,['status'=>'collected'])) === [] && FmRepairPages::statusChoices(['role'=>'owner','active'=>0],$ticket) === []);
check('smart report allowlist and dedupe', FmRepair::smartReport('ready',['TEST OK','TEST OK','INVALID'],'Done')['note'] === 'TEST OK — Done');
check('smart reject needs real reason', !FmRepair::smartReport('rejected',['TEST OK'],' ')['ok']);
check('waiting parts can complete directly', in_array('ready', FmRepairPages::statusChoices($owner,array_replace($ticket,['status'=>'waiting_parts'])),true));
check('report reset button is non-submit', str_contains($smart,'type="button" class="ghost fm-smart-reset" data-fm-report-reset'));
check('quick report in text not duplicated', FmRepair::smartReport('ready',[],"LCD SET\nTEST OK")['note'] === "LCD SET\nTEST OK");
check('reject quick report alone is not reason', !FmRepair::smartReport('rejected',[],"LCD SET\nTEST OK")['ok']);
check('reject accepts manual reason plus tag', FmRepair::smartReport('rejected',[],"LCD SET\nPart unavailable")['ok']);
check('quick report renders native single-choice radios', str_contains($smart,'type="radio" name="report[]"') && !str_contains($smart,'type="checkbox" name="report[]"'));
check('multiple submitted quick reports refused', !FmRepair::smartReport('ready',['LCD SET','BATTERY'],'')['ok']);
check('selected quick report already in text not repeated', FmRepair::smartReport('ready',['BATTERY'],"Manual note\nBATTERY")['note'] === "Manual note\nBATTERY");
check('smart report length guarded', !FmRepair::smartReport('ready',['TEST OK'],str_repeat('a',500))['ok']);
try { $db = db(); } catch (RuntimeException $ex) { fwrite(STDOUT, "SKIP integrasi Repair: tiada config DB testing\n"); exit($failures === 0 ? 0 : 1); }
$cleanup = static function () use ($db): void {
    $br = 'SELECT id FROM fm_v2_branches WHERE name LIKE \'ZZ Ujian%\'';
    $rp = "SELECT id FROM fm_v2_repairs WHERE branch_id IN ($br)";
    foreach (["UPDATE fm_v2_repairs SET parent_id = NULL WHERE branch_id IN ($br)", "DELETE FROM fm_v2_repair_assignments WHERE repair_id IN ($rp)", "DELETE FROM fm_v2_part_movements WHERE part_id IN (SELECT id FROM fm_v2_parts WHERE branch_id IN ($br))",
              "DELETE FROM fm_v2_repair_payments WHERE repair_id IN ($rp)", "DELETE FROM fm_v2_passcode_views WHERE repair_id IN ($rp)", "DELETE FROM fm_v2_repair_parts WHERE repair_id IN ($rp)",
              "DELETE FROM fm_v2_repair_history WHERE repair_id IN ($rp)", "DELETE FROM fm_v2_repairs WHERE branch_id IN ($br)",
              "DELETE FROM fm_v2_parts WHERE branch_id IN ($br)", "DELETE FROM fm_v2_items WHERE sku LIKE 'ZZ-PK-%' AND id NOT IN (SELECT item_id FROM fm_v2_parts)", "DELETE FROM fm_v2_items WHERE sku IN ('LCD-A54', 'BAT-B', 'X1') AND id NOT IN (SELECT item_id FROM fm_v2_parts)", "DELETE FROM fm_v2_users WHERE username LIKE 'zz\\_rep\\_%'",
              "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ Ujian%'", "DELETE FROM fm_v2_service_packages WHERE name LIKE 'ZZ %'"] as $sql) $db->exec($sql);
};
$cleanup();
try {
$db->exec("INSERT INTO fm_v2_branches (name) VALUES ('ZZ Ujian A'), ('ZZ Ujian B')");
$B1 = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Ujian A'")->fetchColumn();
$B2 = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Ujian B'")->fetchColumn();
$mk = static function (string $name, string $role, ?int $branch) use ($db): array {
    $db->prepare('INSERT INTO fm_v2_users (username, password_hash, role, branch_id) VALUES (?, ?, ?, ?)')->execute([$name, 'x', $role, $branch]);
    return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $branch, 'active' => 1];
};
$admin = $mk('zz_rep_owner', 'owner', null);
$a = $mk('zz_rep_staffa', 'staff', $B1);
$b = $mk('zz_rep_staffb', 'staff', $B2);
$none = $mk('zz_rep_none', 'staff', null);
$mgr = $mk('zz_rep_admina', 'admin', $B1);
$weird = ['id' => $a['id'], 'role' => 'unknown', 'branch_id' => $B1, 'active' => 1];
$svc = new FmRepair($db);
$psvc = new FmParts($db);
$forbidden = static function (callable $fn): bool { try { $fn(); return false; } catch (FmForbidden) { return true; } };
$valid = ['customer_name' => 'ZZ Ahmad', 'customer_phone' => '012-345 6789', 'device_brand' => 'Samsung', 'device_model' => 'A54', 'serial_imei' => '356789012345678', 'issue' => 'Skrin pecah', 'estimate' => '350', 'deposit' => '50.50', 'deposit_method' => 'cash', 'branch_id' => (string) $B2];

// Kebenaran
check('peranan tidak dikenali: tiada kebenaran', !fm_can($weird, 'repair.view') && $forbidden(fn () => $svc->list($weird)));
check('staff tidak boleh batal / refund / urus stok', !fm_can($a, 'repair.cancel') && !fm_can($a, 'payment.refund') && !fm_can($a, 'parts.manage'));
check('Management: lihat repair dan urus stok sahaja, tiada batal / refund / bayaran / assign', fm_can($mgr, 'repair.view') && fm_can($mgr, 'parts.manage') && !fm_can($mgr, 'repair.cancel') && !fm_can($mgr, 'payment.refund') && !fm_can($mgr, 'repair.update') && !fm_can($mgr, 'repair.assign') && !fm_can($mgr, 'repair.create'));

check('parseMoney', FmRepair::parseMoney('150.5') === 15050 && FmRepair::parseMoney('1,200.99') === 120099 && FmRepair::parseMoney('-5') === null && FmRepair::parseMoney('1.234') === null);
$r = $svc->create($a, $valid);
check('staff cipta tiket', $r['ok'] === true);
$idA = $r['id'];
$t = $svc->find($a, $idA);
check('staff tidak boleh pilih cawangan lain', (int) $t['branch_id'] === $B1);
check('nombor tiket dijana', (bool) preg_match('/^R\d{2}-0+' . $idA . '$/', (string) $t['ticket_no']));
check('telefon dinormalkan', $t['customer_phone'] === '0123456789');
check('deposit direkod sebagai bayaran', count($svc->payments($idA)) === 1 && $svc->summary($idA)['paid_sen'] === 5050);
$r = $svc->create($admin, $valid);
check('admin cipta di cawangan dipilih', $r['ok'] && (int) $svc->find($admin, $r['id'])['branch_id'] === $B2);
$idB = $r['id'];
check('pengguna tanpa cawangan tidak boleh cipta', $svc->create($none, $valid)['ok'] === false);
$bad = $svc->create($a, ['customer_phone' => 'abc', 'estimate' => '10', 'deposit' => '20']);
check('validasi ralat', !$bad['ok'] && isset($bad['errors']['customer_name'], $bad['errors']['customer_phone'], $bad['errors']['deposit'], $bad['errors']['issue']));

check('skop: staff A tidak nampak tiket B', $svc->find($a, $idB) === null && count($svc->list($a)) === 1);
check('skop: staff B nampak tiket B sahaja', $svc->find($b, $idA) === null && count($svc->list($b)) === 1);
check('skop: owner nampak semua cawangan', count(array_filter($svc->list($admin), fn ($r) => in_array((int) $r['branch_id'], [$B1, $B2], true))) === 2);
check('skop: tanpa cawangan nampak kosong', $svc->list($none) === []);
check('carian', count($svc->list($admin, null, 'ZZ Ahmad')) === 2 && $svc->list($admin, null, '%ZZ') === []);

// Stok alat ganti
check('staff tidak boleh tambah alat ganti', $forbidden(fn () => $psvc->create($a, ['sku' => 'X1', 'name' => 'X'])));
$p1 = $psvc->create($mgr, ['sku' => 'lcd-a54', 'name' => 'LCD A54', 'cost' => '120', 'price' => '200', 'qty' => '3']);
check('manager tambah alat ganti', $p1['ok'] === true);
$p2 = $psvc->create($admin, ['sku' => 'BAT-B', 'name' => 'Bateri B', 'price' => '80', 'qty' => '5', 'branch_id' => (string) $B2]);
check('SKU pendua ditolak', $psvc->create($mgr, ['sku' => 'LCD-A54', 'name' => 'x'])['ok'] === false);
check('skop stok: staff A nampak stok A sahaja', count($psvc->list($a)) === 1 && count(array_filter($psvc->list($admin), fn ($p) => in_array((int) $p['branch_id'], [$B1, $B2], true))) === 2);
for ($i = 1; $i <= 17; $i++) {
    $db->prepare('INSERT INTO fm_v2_items (sku, name, cost_sen, price_sen) VALUES (?, ?, 100, 200)')->execute([sprintf('ZZ-PK-%02d', $i), sprintf('ZZ Pickpage %02d', $i)]);
    $db->prepare('INSERT INTO fm_v2_parts (branch_id, item_id, qty) VALUES (?, ?, 1)')->execute([$B1, (int) $db->lastInsertId()]);
}
$pc1 = $svc->pickerCatalog($a, $idA, 'ZZ Pickpage', 1); $pc2 = $svc->pickerCatalog($a, $idA, 'ZZ Pickpage', 2);
check('picker 12 item satu halaman', FmRepair::PICKER_PAGE_SIZE === 12 && count($pc1['rows']) === 12 && $pc1['more'] === true && $pc1['total'] === 17 && $pc1['pages'] === 2 && count($pc2['rows']) === 5 && $pc2['more'] === false);
check('picker carian tapis jumlah', $svc->pickerCatalog($a, $idA, 'ZZ-PK-03', 1)['total'] === 1);
$ph = FmRepairPages::partPicker($a, $svc->find($a, $idA), [], $pc1, 'tok', 'list', 'ZZ Pickpage', 1);
check('picker pager bulat: halaman semasa, kekal layout dan carian', str_contains($ph, 'fm-pager-round') && str_contains($ph, 'fm-pg-cur') && str_contains($ph, '17 item') && str_contains($ph, 'layout=list') && str_contains($ph, 'q=ZZ%20Pickpage') && str_contains($ph, 'pg=2'));
check('alat ganti cawangan lain ditolak', $svc->addPart($a, $idA, $p2['id'], 1)['ok'] === false);
check('tambah alat ganti ke tiket', $svc->addPart($a, $idA, $p1['id'], 2)['ok']);
$qty = static fn (int $id): int => (int) $db->query("SELECT qty FROM fm_v2_parts WHERE id = {$id}")->fetchColumn();
check('alat ganti ditempah: stok belum ditolak', $qty($p1['id']) === 3 && (int) $svc->parts($idA)[0]['deducted'] === 0);
check('stok tersedia tolak tempahan', (int) $svc->availableParts($svc->find($a, $idA))[0]['qty'] === 1);
check('stok tidak cukup ditolak (ambil kira tempahan)', $svc->addPart($a, $idA, $p1['id'], 2)['ok'] === false && $qty($p1['id']) === 3);
check('jumlah alat ganti', $svc->summary($idA)['parts_sen'] === 40000);
$rpId = (int) $svc->parts($idA)[0]['id'];
check('harga khas: akses cawangan lain ditolak', !$svc->setPartPrice($b,$idA,$rpId,'180')['ok']);
check('harga khas: peranan tidak sah ditolak', $forbidden(fn () => $svc->setPartPrice($weird,$idA,$rpId,'180')));
check('harga khas: item tiket lain ditolak', !$svc->setPartPrice($a,$idB,$rpId,'180')['ok']);
check('harga khas: kosong dan negatif ditolak', !$svc->setPartPrice($a,$idA,$rpId,'')['ok'] && !$svc->setPartPrice($a,$idA,$rpId,'-1')['ok']);
check('harga khas: tidak kurang daripada deposit', !$svc->setPartPrice($a,$idA,$rpId,'10')['ok']);
check('harga khas: jumlah dan baki dikira', $svc->setPartPrice($a,$idA,$rpId,'180')['ok'] && $svc->summary($idA)['parts_sen'] === 36000 && $svc->summary($idA)['balance_sen'] === 30950);
check('harga khas: inventori dan stok kekal', $qty($p1['id']) === 3 && (int)$db->query('SELECT it.price_sen FROM fm_v2_parts p JOIN fm_v2_items it ON it.id = p.item_id WHERE p.id = '.(int)$p1['id'])->fetchColumn() === 20000);
check('harga khas: boleh betulkan harga', $svc->setPartPrice($a,$idA,$rpId,'200')['ok']);
$wd = static fn (int $id): int => (int) $db->query("SELECT warranty_days FROM fm_v2_repairs WHERE id = {$id}")->fetchColumn();
$base0 = $wd($idA);
check('baris: tiada waranti jelas = waranti tiket tidak diubah', $svc->setPartLine($a,$idA,$rpId,null,'200.00','2')['ok'] && $wd($idA) === $base0 && $svc->parts($idA)[0]['warranty_months'] === null);
check('baris: 1 minggu = 7 hari', $svc->setPartLine($a,$idA,$rpId,'99',null,null)['ok'] && $wd($idA) === 7);
check('baris: waranti 13 bulan ditolak', !$svc->setPartLine($a,$idA,$rpId,'13',null,null)['ok'] && !$svc->setPartLine($a,$idA,$rpId,'7',null,null)['ok'] && !$svc->setPartLine($a,$idA,$rpId,'abc',null,null)['ok']);
check('baris: cawangan lain ditolak', !$svc->setPartLine($b,$idA,$rpId,'6',null,null)['ok'] && !$svc->setPartLine($a,$idB,$rpId,'6',null,null)['ok']);
check('baris: waranti 6 bulan ikut tiket 180 hari', $svc->setPartLine($a,$idA,$rpId,'6',null,null)['ok'] && (int)$svc->parts($idA)[0]['line_warranty'] === 6 && $wd($idA) === 180);
check('baris: 12 bulan = 365 hari', $svc->setPartLine($a,$idA,$rpId,'12',null,null)['ok'] && $wd($idA) === 365);
check('baris: kuantiti melebihi stok ditolak', !$svc->setPartLine($a,$idA,$rpId,null,null,'4')['ok'] && !$svc->setPartLine($a,$idA,$rpId,null,null,'0')['ok'] && (int)$svc->parts($idA)[0]['qty'] === 2);
check('baris: kuantiti 3 diterima, baki 0', $svc->setPartLine($a,$idA,$rpId,null,null,'3')['ok'] && (int)$svc->parts($idA)[0]['qty'] === 3 && (int)$svc->parts($idA)[0]['left_qty'] === 0 && $qty($p1['id']) === 3);
check('baris: harga dan qty kembali, jumlah dikira', $svc->setPartLine($a,$idA,$rpId,null,'180','2')['ok'] && $svc->summary($idA)['parts_sen'] === 36000 && (int)$svc->parts($idA)[0]['left_qty'] === 1);
check('baris: tiada waranti = tiket 0 hari', $svc->setPartLine($a,$idA,$rpId,'0',null,null)['ok'] && $wd($idA) === 0);
$svc->setPartLine($a,$idA,$rpId,null,'200',null);
check('staff lain tidak boleh buang alat ganti (IDOR)', $svc->removePart($b, $idA, $rpId)['ok'] === false && $qty($p1['id']) === 3);
check('buang tempahan tidak ubah stok', $svc->removePart($a, $idA, $rpId)['ok'] && $qty($p1['id']) === 3 && $svc->addPart($a, $idA, $p1['id'], 2)['ok']);
$psvc->adjust($mgr, $p1['id'], -2, 'set semula ujian');
check('pelarasan tolak perlu sebab', $psvc->adjust($mgr, $p1['id'], -1, '')['ok'] === false);
check('pelarasan tidak boleh negatif', $psvc->adjust($mgr, $p1['id'], -5, 'rosak')['ok'] === false);
check('stok masuk', $psvc->adjust($mgr, $p1['id'], 4, '')['ok'] && $qty($p1['id']) === 5);
$psvc->adjust($mgr, $p1['id'], -4, 'set semula ujian');
check('V2.360 Management A boleh laras stok cawangan B (semua cawangan)', $psvc->adjust($mgr, $p2['id'], 1, '')['ok'] === true);
$psvc->adjust($mgr, $p2['id'], -1, 'set semula ujian');

// Caj dan bayaran
check('caj upah', $svc->setLabour($a, $idA, '50')['ok'] && $svc->summary($idA)['total_sen'] === 45000);
check('baki dikira', $svc->summary($idA)['balance_sen'] === 45000 - 5050);
check('bayaran melebihi baki ditolak', $svc->addPayment($a, $idA, 'payment', 'cash', '500')['ok'] === false);
check('kaedah tidak sah ditolak', $svc->addPayment($a, $idA, 'payment', 'bitcoin', '10')['ok'] === false);
check('staff tidak boleh refund', $forbidden(fn () => $svc->addPayment($a, $idA, 'refund', 'cash', '10', '', 'x')));
check('staff lain tidak boleh bayar (IDOR)', $svc->addPayment($b, $idA, 'payment', 'cash', '10')['ok'] === false);

// Status
check('staff lain tidak boleh tukar status (IDOR)', $svc->changeStatus($b, $idA, 'diagnosing')['ok'] === false);
check('lompat status ditolak', $svc->changeStatus($a, $idA, 'collected')['ok'] === false);
check('smart status stale state rejected', !$svc->changeStatus($a,$idA,'repairing','Test','diagnosing')['ok'] && $svc->find($a,$idA)['status'] === 'received');
check('status sah diterima', $svc->changeStatus($a, $idA, 'diagnosing')['ok'] && $svc->changeStatus($a, $idA, 'repairing')['ok']);
check('tunggu part sebelum Complete', $svc->changeStatus($a,$idA,'waiting_parts')['ok']);
check('Siap ditolak jika stok tidak cukup', $svc->changeStatus($a, $idA, 'ready')['ok'] === false && $svc->find($a, $idA)['status'] === 'waiting_parts' && $qty($p1['id']) === 1);
$psvc->adjust($mgr, $p1['id'], 2, '');
check('Siap tolak stok', $svc->changeStatus($a, $idA, 'ready', 'Siap')['ok'] && $qty($p1['id']) === 1 && (int) $svc->parts($idA)[0]['deducted'] === 1);
check('Siap semula tidak tolak dua kali', $svc->changeStatus($a, $idA, 'repairing')['ok'] && $svc->changeStatus($a, $idA, 'ready')['ok'] && $qty($p1['id']) === 1);
check('tidak boleh ambil jika ada baki', $svc->changeStatus($a, $idA, 'collected')['ok'] === false);
check('bayar baki', $svc->addPayment($a, $idA, 'payment', 'tng', '399.50', 'TNG123')['ok'] && $svc->summary($idA)['balance_sen'] === 0);
check('ambil selepas jelas: tiket Siap dibayar penuh sudah Delivered automatik (V2.97)', $svc->find($a, $idA)['status'] === 'collected' && $svc->changeStatus($a, $idA, 'collected')['ok'] === false);
check('harga khas: tiket selesai dikunci', !$svc->setPartPrice($a,$idA,(int)$svc->parts($idA)[0]['id'],'200')['ok']);
check('tiket ditutup: tiada perubahan alat ganti / upah', $svc->addPart($a, $idA, $p1['id'], 1)['ok'] === false && $svc->setLabour($a, $idA, '1')['ok'] === false);

check('staff tidak boleh batal', $forbidden(fn () => $svc->changeStatus($b, $idB, 'cancelled', 'x')));
$idC = $svc->create($a, $valid)['id'];
$svc->addPart($a, $idC, $p1['id'], 2);
check('batal perlu sebab', $svc->changeStatus($admin, $idC, 'cancelled')['ok'] === false);
check('batal buang tempahan tanpa ubah stok', $svc->changeStatus($admin, $idC, 'cancelled', 'Pelanggan tarik balik')['ok'] && $qty($p1['id']) === 1 && $svc->parts($idC) === []);
check('baki negatif selepas batal (perlu refund)', $svc->summary($idC)['balance_sen'] === -5050);
check('tiada bayaran pada tiket batal', $svc->addPayment($a, $idC, 'payment', 'cash', '1')['ok'] === false);
check('refund perlu sebab', $svc->addPayment($admin, $idC, 'refund', 'cash', '50.50')['ok'] === false);
check('refund melebihi dibayar ditolak', $svc->addPayment($admin, $idC, 'refund', 'cash', '60', '', 'x')['ok'] === false);
check('manager refund', $svc->addPayment($admin, $idC, 'refund', 'cash', '50.50', '', 'Batal')['ok'] && $svc->summary($idC)['balance_sen'] === 0);
check('status muktamad tidak boleh diubah', $svc->changeStatus($admin, $idC, 'received')['ok'] === false);
check('pergerakan stok direkod', (int) $db->query('SELECT COUNT(*) FROM fm_v2_part_movements m JOIN fm_v2_parts p ON p.id = m.part_id WHERE p.branch_id IN (' . $B1 . ',' . $B2 . ') AND m.reason = \'repair\'')->fetchColumn() === 1);

// V2.07: pakej, juruteknik, masa siap, password berenkripsi, papan, serah
FmSecret::useTestKey(random_bytes(32));
$pk = new FmPackages($db);
check('staff/admin tidak boleh urus pakej', $forbidden(fn () => $pk->save($a, 0, [])) && $forbidden(fn () => $pk->save($mgr, 0, [])));
check('owner tambah pakej', $pk->save($admin, 0, ['name' => 'ZZ Tukar skrin', 'kind' => 'normal', 'price' => '180', 'est_minutes' => '180'])['ok']);
check('pakej jenis tidak sah ditolak', $pk->save($admin, 0, ['name' => 'ZZ X', 'kind' => 'combo', 'price' => '1', 'est_minutes' => '60'])['ok'] === false);
check('nama pakej pendua ditolak', $pk->save($admin, 0, ['name' => 'ZZ Tukar skrin', 'kind' => 'special', 'price' => '1', 'est_minutes' => '60'])['ok'] === false);
$pkgId = (int) $db->query("SELECT id FROM fm_v2_service_packages WHERE name = 'ZZ Tukar skrin'")->fetchColumn();
$v2 = ['customer_name' => 'ZZ Siti', 'customer_phone' => '0191112222', 'device_brand' => 'Apple', 'device_model' => 'iPhone 13', 'issue' => 'Skrin', 'package_id' => (string) $pkgId,
       'due' => 'pkg', 'assigned_to' => (string) $a['id'], 'passcode_type' => 'pin', 'passcode' => '482915', 'customer_note' => 'Cover disimpan', 'tech_notes' => 'Bezel kemek'];
check('juruteknik cawangan lain ditolak', isset($svc->create($a, ['assigned_to' => (string) $b['id']] + $v2)['errors']['assigned_to']));
check('password kosong ditolak bila jenis PIN', isset($svc->create($a, ['passcode' => ''] + $v2)['errors']['passcode']));
$r = $svc->create($a, $v2);
check('tiket penuh dicipta', $r['ok'] === true);
$idD = $r['id'];
$t = $svc->find($a, $idD);
check('anggaran ikut harga pakej', (int) $t['estimate_sen'] === 18000 && $t['package_name'] === 'ZZ Tukar skrin');
check('masa siap ikut pakej (~3 jam)', abs((int) $db->query("SELECT TIMESTAMPDIFF(MINUTE, NOW(), due_at) FROM fm_v2_repairs WHERE id = {$idD}")->fetchColumn() - 180) <= 1);
check('juruteknik & nota disimpan', (int) $t['assigned_to'] === $a['id'] && $t['tech_notes'] === 'Bezel kemek' && $t['customer_note'] === 'Cover disimpan');
check('password tidak disimpan teks biasa', !str_contains((string) $t['passcode_enc'], '482915') && strlen((string) $t['passcode_enc']) > 24);
$db->prepare('UPDATE fm_v2_repairs SET passcode_enc = (SELECT passcode_enc FROM (SELECT passcode_enc FROM fm_v2_repairs WHERE id = ?) z) WHERE id = ?')->execute([$idD, $idA]);
check('password terikat kepada tiket (salin ke tiket lain gagal)', FmSecret::open((string) $db->query("SELECT passcode_enc FROM fm_v2_repairs WHERE id = {$idA}")->fetchColumn(), $idA) === null);
$db->exec("UPDATE fm_v2_repairs SET passcode_enc = NULL WHERE id = {$idA}");
$c2 = $mk('zz_rep_staffa2', 'staff', $B1);
check('staff lain cawangan sama tidak boleh lihat password', $forbidden(fn () => $svc->revealPasscode($c2, $idD)));
check('staff cawangan lain tidak jumpa tiket', $svc->revealPasscode($b, $idD)['ok'] === false);
$rv = $svc->revealPasscode($a, $idD);
check('juruteknik tiket lihat password', $rv['ok'] && $rv['passcode'] === '482915');
check('admin cawangan lihat password', $svc->revealPasscode($mgr, $idD)['ok']);
check('paparan password direkod', count($svc->passcodeViews($idD)) === 2);
check('staff tidak boleh tukar juruteknik', $forbidden(fn () => $svc->assign($a, $idD, $c2['id'])));
check('admin tukar juruteknik', $svc->assign($admin, $idD, $c2['id'])['ok'] && (int) $svc->find($a, $idD)['assigned_to'] === $c2['id']);
check('assign ke cawangan lain ditolak', $svc->assign($admin, $idD, $b['id'])['ok'] === false);
check('papan: tiket saya', count($svc->board($c2, true)) === 1 && count($svc->board($a, true)) === 0);
check('papan skop cawangan', count($svc->board($b, false)) === 1);
check('juruteknik ikut cawangan', count(array_filter($svc->technicians($a), fn ($x) => (int) $x['id'] === $b['id'])) === 0);
check('cari pelanggan lama', ($svc->customerByPhone($a, '019-111 2222')['name'] ?? '') === 'ZZ Siti' && $svc->customerByPhone($b, '0191112222') === null);
check('nota juruteknik dikemas kini', $svc->setTechNotes($a, $idD, 'Tukar LCD')['ok'] && $svc->find($a, $idD)['tech_notes'] === 'Tukar LCD');
check('terima terus ke sedang dibaiki', $svc->changeStatus($c2, $idD, 'repairing')['ok']);
check('serah ditolak sebelum Siap', $svc->settle($a, $idD, 'cash')['ok'] === false);
$svc->setLabour($a, $idD, '180');
check('Siap', $svc->changeStatus($c2, $idD, 'ready')['ok']);
check('bayar & serah sekali', $svc->settle($a, $idD, 'tng', 'TNG1')['ok'] && $svc->find($a, $idD)['status'] === 'collected' && $svc->summary($idD)['balance_sen'] === 0);
check('password dipadam selepas tiket ditutup', $svc->find($a, $idD)['passcode_enc'] === null);
$dm = ['customer_name' => 'ZZ Dmg', 'customer_phone' => '0191113333', 'device_brand' => 'Oppo', 'device_model' => 'A5', 'issue' => ''];
check('kerosakan: tiada pilihan & tiada catatan ditolak', isset($svc->create($a, $dm)['errors']['issue']));
check('kerosakan: Lain-lain perlu catatan', isset($svc->create($a, ['damage' => ['Lain-lain']] + $dm)['errors']['issue']));
$r = $svc->create($a, ['damage' => ['Bateri', 'LCD', 'Bukan sah'], 'issue' => 'retak'] + $dm);
check('kerosakan: butang + catatan digabung, nilai tidak sah dibuang', $r['ok'] && $svc->find($a, $r['id'])['issue'] === 'LCD, Bateri — retak');
FmSecret::useTestKey(null);

// V2.15 cetak invois / resit / sticker
$tD = $svc->find($a, $idD);
$dD = ['summary' => $svc->summary($idD), 'parts' => $svc->parts($idD), 'payments' => $svc->payments($idD)];
$inv = FmRepairPages::printDoc('invoice', $tD, $dD);
$rec = FmRepairPages::printDoc('receipt', $tD, $dD);
$stk = FmRepairPages::printDoc('sticker', $tD, $dD);
check('cetak: invois ada no tiket, pelanggan & syarat', str_contains($inv, (string) $tD['ticket_no']) && str_contains($inv, 'PERINGATAN KERAS') && str_contains($inv, e((string) $tD['customer_name'])));
check('cetak: password & nota juruteknik tidak dicetak', !str_contains($inv . $rec . $stk, '482915') && !str_contains($inv . $rec . $stk, 'Bezel kemek'));
check('cetak: resit tunjuk baki / lunas', str_contains($rec, 'LUNAS') && str_contains($rec, 'Jumlah'));
check('cetak: sticker ada no tiket', str_contains($stk, (string) $tD['ticket_no']));
// V2.16 waranti, tak dapat dibaiki, log tukar juruteknik
$w = $svc->create($a, ['deposit' => '0', 'assigned_to' => (string) $a['id']] + $valid);
$idW = $w['id'];
check('waranti: pilihan tidak sah ditolak', !$svc->setWarranty($admin, $idW, '45', '0', '')['ok']);
check('waranti: staff tidak boleh set waranti (caj)', $forbidden(fn () => $svc->setWarranty($weird, $idW, '30', '0', '')));
check('waranti: admin set 1 bulan + 2 bulan RM30', $svc->setWarranty($admin, $idW, '30', '60', '30')['ok']);
check('waranti: caj tambahan masuk jumlah', $svc->summary($idW)['warranty_sen'] === 3000 && $svc->summary($idW)['total_sen'] === 3000);
check('waranti: belum aktif sebelum diambil', $svc->find($a, $idW)['warranty_until'] === null);
check('waranti: tiada tuntutan sebelum diambil', !$svc->claimWarranty($a, $idW, 'Skrin berkelip', null)['ok']);
$svc->changeStatus($a, $idW, 'repairing');
$svc->changeStatus($a, $idW, 'ready');
check('waranti: serah selepas bayar', $svc->settle($a, $idW, 'cash')['ok']);
$tW = $svc->find($a, $idW);
check('waranti: tarikh tamat = diambil + 90 hari', $tW['warranty_until'] === date('Y-m-d', strtotime('+90 days')) && $tW['collected_at'] !== null);
check('waranti: tidak boleh ubah selepas diambil', !$svc->setWarranty($admin, $idW, '0', '0', '')['ok']);
check('waranti: senarai aktif ada tiket', in_array($idW, array_map('intval', array_column($svc->warrantyList($a, (string) $tW['ticket_no']), 'id')), true));
check('waranti: cawangan lain tidak nampak', !in_array($idW, array_map('intval', array_column($svc->warrantyList($b), 'id')), true));
check('tuntutan: masalah wajib', !$svc->claimWarranty($a, $idW, ' ', null)['ok']);
$c = $svc->claimWarranty($a, $idW, 'Skrin berkelip', null);
check('tuntutan: tiket baru dibuka', $c['ok'] === true);
$tC = $svc->find($a, $c['id']);
check('tuntutan: jenis warranty, pautan asal, juruteknik asal, RM0', $tC['kind'] === 'warranty' && (int) $tC['parent_id'] === $idW && (int) $tC['assigned_to'] === $a['id'] && $svc->summary($c['id'])['total_sen'] === 0 && str_contains((string) $tC['issue'], (string) $tW['ticket_no']));
check('tuntutan: tidak boleh dua serentak', !$svc->claimWarranty($a, $idW, 'Lagi', null)['ok']);
check('tuntutan: tidak boleh caj waranti tambahan', !$svc->setWarranty($admin, $c['id'], '30', '30', '20')['ok']);
check('tuntutan: senarai tuntutan', in_array($c['id'], array_map('intval', array_column($svc->warrantyList($a, '', true), 'id')), true));
$x = $svc->create($a, $valid);
check('tak dapat dibaiki: perlu sebab', !$svc->changeStatus($a, $x['id'], 'rejected')['ok'] && $svc->changeStatus($a, $x['id'], 'diagnosing')['ok'] && !$svc->changeStatus($a, $x['id'], 'rejected')['ok']);
check('tak dapat dibaiki: dengan sebab', $svc->changeStatus($a, $x['id'], 'rejected', 'Board rosak teruk')['ok']);
check('tak dapat dibaiki: boleh dipulangkan', in_array('collected', FmRepair::nextStatuses('rejected'), true) && $svc->addPayment($admin, $x['id'], 'refund', 'cash', '50.50', '', 'Pulang deposit')['ok'] && $svc->settle($a, $x['id'], 'cash')['ok']);
check('tak dapat dibaiki: tiada waranti', $svc->find($a, $x['id'])['warranty_until'] === null);
$y = $svc->create($admin, array_merge($valid, ['branch_id' => (string) $B1]));
check('tukar juruteknik: dilog dengan sebab', $svc->assign($admin, $y['id'], $a['id'], 'Cuti')['ok'] && $svc->assign($admin, $y['id'], $c2['id'], '')['ok']);
$log = $svc->assignments($y['id']);
check('tukar juruteknik: 2 rekod, dari/kepada betul', count($log) === 2 && $log[0]['from_user'] === null && (int) $log[0]['to_user'] === $a['id'] && $log[0]['reason'] === 'Cuti' && (int) $log[1]['from_user'] === $a['id']);
check('tukar juruteknik: sama = tiada log', $svc->assign($admin, $y['id'], $c2['id'])['ok'] && count($svc->assignments($y['id'])) === 2);
$rW = FmRepairPages::printDoc('receipt', $svc->find($a, $idW), ['summary' => $svc->summary($idW), 'parts' => $svc->parts($idW), 'payments' => $svc->payments($idW)]);
check('resit: waranti & caj tambahan dicetak', str_contains($rW, 'Waranti tambahan'));
// V2.92 refund alat ganti tiket: Tidak ganti stok = Stok Rosak, Ya = pulang ke stok
$defq = static fn (int $id): int => (int) $db->query("SELECT defect_qty FROM fm_v2_parts WHERE id = $id")->fetchColumn();
$insRp = static function () use ($db, $idA, $p1, $mgr): int { $db->exec('INSERT INTO fm_v2_repair_parts (repair_id, part_id, qty, unit_price_sen, added_by, deducted) VALUES (' . (int) $idA . ', ' . (int) $p1['id'] . ', 1, 1000, ' . (int) $mgr['id'] . ', 1)'); return (int) $db->lastInsertId(); };
$rpX = $insRp();
$qX = $qty($p1['id']); $dX = $defq($p1['id']);
check('refund alat ganti: staf cawangan lain ditolak (IDOR)', !$svc->refundPart($b, $idA, $rpX, 'cash', 'x')['ok'] && fm_can($a, 'part.refund'));
check('refund alat ganti: sebab wajib', !$svc->refundPart($admin, $idA, $rpX, 'cash', ' ')['ok']);
check('refund alat ganti: cawangan lain ditolak', !$svc->refundPart(['id' => 99999, 'role' => 'staff', 'branch_id' => $B2, 'active' => 1], $idA, $rpX, 'cash', 'x')['ok']);
check('refund alat ganti: masuk Stok Rosak, stok jualan tidak berubah, baris dibuang', $svc->refundPart($a, $idA, $rpX, 'cash', 'Rosak')['ok'] && $qty($p1['id']) === $qX && $defq($p1['id']) === $dX + 1 && count(array_filter($svc->parts($idA), static fn (array $r): bool => (int) $r['id'] === $rpX)) === 0);
$rpY = $insRp();
check('refund alat ganti: Ganti stok Ya = Stok Rosak +1 dan stok baik -1', $svc->refundPart($admin, $idA, $rpY, 'cash', 'Tukar unit', true)['ok'] && $qty($p1['id']) === $qX - 1 && $defq($p1['id']) === $dX + 2);
// V2.97 bayar penuh tiket Siap -> Delivered automatik; separa / bukan Siap tidak berubah
$mkT = static function (string $status, int $labour) use ($svc, $a, $valid, $db): int {
    $t = $svc->create($a, ['deposit' => '0', 'assigned_to' => (string) $a['id']] + $valid);
    $db->prepare('UPDATE fm_v2_repairs SET status = ?, labour_sen = ? WHERE id = ?')->execute([$status, $labour, (int) $t['id']]);
    return (int) $t['id'];
};
$stOf = static fn (int $t): string => (string) $svc->find($a, $t)['status'];
$tR = $mkT('ready', 10000);
check('auto delivered: bayaran separa, status kekal Siap', $svc->addPayment($a, $tR, 'payment', 'cash', '40')['ok'] && $stOf($tR) === 'ready');
check('auto delivered: bayar baki penuh -> Delivered + tarikh diambil', $svc->addPayment($a, $tR, 'payment', 'cash', '60')['ok'] && $stOf($tR) === 'collected' && $svc->find($a, $tR)['collected_at'] !== null);
$tP = $mkT('repairing', 5000);
check('auto delivered: tiket belum Siap dibayar penuh kekal status', $svc->addPayment($a, $tP, 'payment', 'cash', '50')['ok'] && $stOf($tP) === 'repairing');
$tS = $mkT('ready', 3000);
check('auto delivered: butang Bayar & serah (settle) masih berfungsi', $svc->settle($a, $tS, 'cash')['ok'] && $stOf($tS) === 'collected');
// V2.344 Notifikasi dalam sistem (kiraan ikut skop; tiada SQL baharu, cache di fm_v2_settings)
$nfOwner = FmNotify::counts($db, $admin, true); $nfA = FmNotify::counts($db, $a, true); $nfB = FmNotify::counts($db, $b, true); $nfM = FmNotify::counts($db, $mgr, true);
$nfT = static function (string $status, string $age, int $branchUser) use ($svc, $a, $b, $valid, $db): int {
    $who = $branchUser === 1 ? $a : $b;
    $t = $svc->create($who, ['deposit' => '0'] + $valid);
    $db->prepare('UPDATE fm_v2_repairs SET status = ?, updated_at = ? WHERE id = ?')->execute([$status, $age, (int) $t['id']]);
    return (int) $t['id'];
};
$old6 = date('Y-m-d H:i:s', strtotime('-6 days')); $old3 = date('Y-m-d H:i:s', strtotime('-3 days')); $old15 = date('Y-m-d H:i:s', strtotime('-15 days')); $old10 = date('Y-m-d H:i:s', strtotime('-10 days'));
$nf1 = $nfT('repairing', $old6, 1); $nfT('received', $old3, 1); $nfT('collected', $old15, 1); $nfT('cancelled', $old15, 1); // hanya yang pertama tersangkut
$nfT('ready', $old15, 1); $nfT('ready', $old10, 1); $nfT('rejected', $old15, 2); $nfT('waiting_parts', $old6, 2);
$db->prepare('INSERT INTO fm_v2_items (sku, name, cost_sen, price_sen) VALUES (?, ?, 100, 200), (?, ?, 100, 200), (?, ?, 100, 200), (?, ?, 100, 200), (?, ?, 100, 200)')->execute(['ZZ-PK-N1', 'ZZ Notif 1', 'ZZ-PK-N2', 'ZZ Notif 2', 'ZZ-PK-N3', 'ZZ Notif 3', 'ZZ-PK-N4', 'ZZ Notif 4', 'ZZ-PK-N5', 'ZZ Notif 5']);
$nfI = array_map('intval', $db->query("SELECT id FROM fm_v2_items WHERE sku LIKE 'ZZ-PK-N%' ORDER BY sku")->fetchAll(PDO::FETCH_COLUMN));
$db->prepare('INSERT INTO fm_v2_parts (branch_id, item_id, qty) VALUES (?, ?, 1), (?, ?, 0), (?, ?, 5), (?, ?, 1), (?, ?, 1)')->execute([$B1, $nfI[0], $B1, $nfI[1], $B2, $nfI[2], $B1, $nfI[3], $B1, $nfI[4]]);
$nfMov = static function (int $item, int $branch, string $reason, int $change, string $when) use ($db, $a): void {
    $pid = (int) $db->query('SELECT id FROM fm_v2_parts WHERE item_id = ' . $item . ' AND branch_id = ' . $branch)->fetchColumn();
    $db->prepare('INSERT INTO fm_v2_part_movements (part_id, qty_change, reason, created_by, created_at) VALUES (?, ?, ?, ?, ?)')->execute([$pid, $change, $reason, $a['id'], $when]);
};
$nfMov($nfI[0], $B1, 'sale', -1, date('Y-m-d H:i:s', strtotime('-2 days')));     // laris, stok 1: dikira
$nfMov($nfI[1], $B1, 'repair', -1, date('Y-m-d H:i:s', strtotime('-5 days')));   // laris, stok 0: dikira
$nfMov($nfI[2], $B2, 'sale', -1, date('Y-m-d H:i:s', strtotime('-2 days')));     // laris tetapi stok cukup: tidak
$nfMov($nfI[3], $B1, 'sale', -1, date('Y-m-d H:i:s', strtotime('-40 days')));    // jualan lama: tidak laris
// ZZ Notif 5: stok 1 tanpa pergerakan langsung: tidak laris
$nfA2 = FmNotify::counts($db, $a, true); $nfB2 = FmNotify::counts($db, $b, true); $nfO2 = FmNotify::counts($db, $admin, true); $nfM2 = FmNotify::counts($db, $mgr, true);
check('notifikasi staf A: tersangkut +1, lama tak diambil +1 (tiket 3 hari, Delivered, Cancelled dan 10 hari tidak dikira), stok laris rendah +2', $nfA2['stuck'] - $nfA['stuck'] === 1 && $nfA2['pickup'] - $nfA['pickup'] === 1 && $nfA2['low'] - $nfA['low'] === 2 && $nfA2['ot'] === 0);
check('notifikasi staf B: tersangkut +1, lama tak diambil +1, stok cukup tidak dikira', $nfB2['stuck'] - $nfB['stuck'] === 1 && $nfB2['pickup'] - $nfB['pickup'] === 1 && $nfB2['low'] === $nfB['low']);
check('notifikasi owner: nampak semua cawangan (tersangkut +2, lama tak diambil +2, stok laris rendah +2)', $nfO2['stuck'] - $nfOwner['stuck'] === 2 && $nfO2['pickup'] - $nfOwner['pickup'] === 2 && $nfO2['low'] - $nfOwner['low'] === 2);
check('notifikasi Management: tiket semua cawangan, stok cawangan sendiri sahaja, tiada OT', $nfM2['stuck'] - $nfM['stuck'] === 2 && $nfM2['pickup'] - $nfM['pickup'] === 2 && $nfM2['low'] - $nfM['low'] === 2 && $nfM2['ot'] === 0);
$nfL = FmNotify::tickets($db, $a, 'stuck'); $nfP = FmNotify::tickets($db, $b, 'pickup');
check('senarai tiket tersangkut ikut skop dan paling lama dahulu', $nfL !== [] && count(array_filter($nfL, static fn (array $r): bool => $r['branch_name'] !== 'ZZ Ujian A')) === 0 && in_array($nf1, array_map('intval', array_column($nfL, 'id')), true) && count(FmNotify::tickets($db, $b, 'stuck')) === 1 && count($nfP) === 1 && $nfP[0]['branch_name'] === 'ZZ Ujian B');
check('senarai stok rendah: hanya item laris 0/1, 30 hari, cawangan sendiri', count(array_filter(FmNotify::lowStock($db, $a, 50), static fn (array $r): bool => in_array($r['name'], ['ZZ Notif 1', 'ZZ Notif 2'], true))) === 2 && count(array_filter(FmNotify::lowStock($db, $a, 50), static fn (array $r): bool => in_array($r['name'], ['ZZ Notif 3', 'ZZ Notif 4', 'ZZ Notif 5'], true))) === 0);
check('jenis notifikasi ikut peranan', FmNotify::kinds($admin, ['repair', 'inventory']) === ['ot', 'stuck', 'pickup', 'low'] && FmNotify::kinds($mgr, ['repair', 'inventory']) === ['ot', 'stuck', 'pickup', 'low'] && FmNotify::kinds($a, ['repair']) === ['stuck', 'pickup'] && FmNotify::kinds($a, []) === [] && FmNotify::kinds($weird, ['repair', 'inventory']) === []);
check('OT owner = jumlah hari ikut staf; halaman owner ada jubin dan kad ikut lajur', FmNotify::counts($db, $admin, true)['ot'] === array_sum(array_column(FmNotify::otRows($db), 'days')) && str_contains(FmNotify::page($db, $admin, ['repair', 'inventory']), 'fm-nf-tiles'));
FmNotify::storeOt($db, $admin, 7);
check('OT dari halaman Kelulusan disimpan dalam cache owner, bukan staf', FmNotify::counts($db, $admin)['ot'] === 7 && FmNotify::counts($db, $a)['ot'] === 0);
$nfPg = FmNotify::page($db, $a, ['repair', 'inventory']);
check('halaman notifikasi staf: tiada OT, ada tiket dan stok, tiada style sebaris, escaped', !str_contains($nfPg, 'OT menunggu') && str_contains($nfPg, 'Tiket tersangkut') && str_contains($nfPg, 'Stok rendah (laris)') && !preg_match('/\sstyle=/', $nfPg));
check('halaman notifikasi tanpa menu berkaitan: tiada kad', str_contains(FmNotify::page($db, $a, []), 'Tiada notifikasi untuk akaun ini'));
$db->exec("DELETE FROM fm_v2_settings WHERE name LIKE 'nf:%'");
} finally {
    $cleanup();
}
fwrite(STDOUT, $failures === 0 ? "Semua lulus\n" : "$failures gagal\n");
exit($failures === 0 ? 0 : 1);
