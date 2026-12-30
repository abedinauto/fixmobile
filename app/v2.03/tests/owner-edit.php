<?php
declare(strict_types=1);
// V2.61 Owner edit invois dibayar: info, harga/bayaran, alasan wajib, rekod sejarah, bukan owner ditolak. Data rekaan "ZZ OE".
ob_start();
require dirname(__DIR__) . '/private/repair.php';
require_once dirname(__DIR__) . '/private/repair-pages.php';
$fail = 0;
function pc(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }
try { $db = db(); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; exit(0); }
$clean = static function () use ($db): void {
    $ids = "SELECT id FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ OE%'";
    foreach (["DELETE FROM fm_v2_repair_assignments WHERE repair_id IN ($ids)", "DELETE FROM fm_v2_repair_parts WHERE repair_id IN ($ids)", "DELETE FROM fm_v2_repair_payments WHERE repair_id IN ($ids)", "DELETE FROM fm_v2_repair_history WHERE repair_id IN ($ids)", "DELETE FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ OE%'", "DELETE FROM fm_v2_parts WHERE item_id IN (SELECT id FROM fm_v2_items WHERE sku = 'ZZ-OE-1')", "DELETE FROM fm_v2_items WHERE sku = 'ZZ-OE-1'", "DELETE FROM fm_v2_users WHERE username LIKE 'zz_oe_%'", "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ OE%'"] as $sql) $db->exec($sql);
};
try {
    $clean();
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES ('ZZ OE A')");
    $A = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ OE A'")->fetchColumn();
    $mk = static function (string $n, string $role, ?int $b) use ($db): array {
        $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role,branch_id) VALUES(?,?,?,?)')->execute([$n, 'x', $role, $b]);
        return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $b, 'active' => 1];
    };
    $owner = $mk('zz_oe_owner', 'owner', null); $staff = $mk('zz_oe_staff', 'staff', $A);
    $svc = new FmRepair($db);
    $r = $svc->create($owner, ['customer_name' => 'ZZ OE Satu', 'customer_phone' => '0123450000', 'device_brand' => 'Vivo', 'device_model' => 'y17', 'issue' => 'bateri', 'estimate' => '1', 'deposit' => '0', 'deposit_method' => 'cash', 'branch_id' => (string) $A]);
    $id = (int) $r['id'];
    $db->prepare('UPDATE fm_v2_repairs SET labour_sen = 9000 WHERE id = ?')->execute([$id]);
    $db->prepare("INSERT INTO fm_v2_repair_payments(repair_id,type,method,amount_sen,created_by) VALUES(?,?,?,?,?)")->execute([$id, 'payment', 'cash', 9000, $owner['id']]);
    $pid = (int) $db->query("SELECT id FROM fm_v2_repair_payments WHERE repair_id = $id")->fetchColumn();

    pc('staff ditolak', !$svc->ownerEdit($staff, $id, 'info', ['reason' => 'x', 'customer_name' => 'A', 'customer_phone' => '0123456', 'device_model' => 'm', 'issue' => 'i'])['ok']);
    pc('alasan wajib', !$svc->ownerEdit($owner, $id, 'info', ['reason' => '', 'customer_name' => 'ZZ OE Dua', 'customer_phone' => '0123456', 'device_model' => 'm', 'issue' => 'i'])['ok']);
    pc('telefon tidak sah', !$svc->ownerEdit($owner, $id, 'info', ['reason' => 'x', 'customer_name' => 'ZZ OE Dua', 'customer_phone' => 'abc', 'device_model' => 'm', 'issue' => 'i'])['ok']);
    $res = $svc->ownerEdit($owner, $id, 'info', ['reason' => 'salah nama', 'customer_name' => 'ZZ OE Dua', 'customer_phone' => '0123450000', 'device_model' => 'y17', 'issue' => 'bateri']);
    pc('info disimpan, 1 ubahan', $res['ok'] && $res['changed'] === 1 && $db->query("SELECT customer_name FROM fm_v2_repairs WHERE id = $id")->fetchColumn() === 'ZZ OE Dua');
    $res = $svc->ownerEdit($owner, $id, 'money', ['reason' => 'salah harga', 'labour' => '80.00', 'method' => [(string) $pid => 'card'], 'amount' => [(string) $pid => '80.00']]);
    pc('upah + mod + amaun', $res['ok'] && $res['changed'] === 3);
    $row = $db->query("SELECT r.labour_sen, p.method, p.amount_sen FROM fm_v2_repairs r JOIN fm_v2_repair_payments p ON p.repair_id = r.id WHERE r.id = $id")->fetch();
    pc('nilai baharu tersimpan', (int) $row['labour_sen'] === 8000 && $row['method'] === 'card' && (int) $row['amount_sen'] === 8000);
    $res = $svc->ownerEdit($owner, $id, 'all', ['reason' => 'gabung', 'customer_name' => 'ZZ OE Tiga', 'customer_phone' => '0123450000', 'device_model' => 'y17', 'issue' => '', 'labour' => '80.00']);
    pc('satu borang (all): nama berubah, kerosakan kosong dibenarkan', $res['ok'] && $res['changed'] === 2 && $db->query("SELECT customer_name FROM fm_v2_repairs WHERE id = $id")->fetchColumn() === 'ZZ OE Tiga');
    pc('mod tidak sah ditolak', !$svc->ownerEdit($owner, $id, 'money', ['reason' => 'x', 'labour' => '80', 'method' => [(string) $pid => 'zzz']])['ok']);
    pc('amaun 0 ditolak', !$svc->ownerEdit($owner, $id, 'money', ['reason' => 'x', 'labour' => '80', 'amount' => [(string) $pid => '0']])['ok']);
    $logs = (int) $db->query("SELECT COUNT(*) FROM fm_v2_repair_history WHERE repair_id = $id AND note LIKE 'Edit owner:%'")->fetchColumn();
    pc('6 rekod sejarah', $logs === 6);
    $b = $svc->editBundles($owner, [$id]);
    pc('sejarah dalam bundle', count($b[$id]['log']) === 6);
    pc('bundle owner sahaja', isset($b[$id]) && $svc->editBundles($staff, [$id]) === []);
    pc('tarikh bayaran masa depan ditolak', !$svc->ownerEdit($owner, $id, 'money', ['reason' => 'x', 'labour' => '80', 'pdate' => [(string) $pid => date('Y-m-d\TH:i', time() + 86400 * 3)]])['ok']);
    $res = $svc->ownerEdit($owner, $id, 'money', ['reason' => 'tarikh salah', 'labour' => '80', 'pdate' => [(string) $pid => '2026-12-10T14:30']]);
    pc('hari bayaran baharu dipulangkan untuk senarai', ($res['paid_day'] ?? '') === '2026-12-10');
    pc('tarikh bayaran ditukar + direkod', $res['ok'] && $res['changed'] === 1 && substr((string) $db->query("SELECT created_at FROM fm_v2_repair_payments WHERE id = $pid")->fetchColumn(), 0, 16) === '2026-12-10 14:30');
    $html = FmRepairPages::paidList(['rows' => [['id' => $id, 'ticket_no' => 'T1', 'last_paid' => date('Y-m-d H:i:s'), 'customer_name' => 'ZZ OE Dua', 'customer_phone' => '0123', 'device_brand' => 'Vivo', 'device_model' => 'y17', 'issue' => 'bateri', 'labour_sen' => 8000, 'methods' => 'card', 'branch_name' => 'X', 'staff' => 'o', 'status' => 'collected', 'kind' => '']], 'total' => 1, 'sum_sen' => 8000, 'page' => 1, 'pages' => 1, 'edit' => $b], ['d' => date('Y-m-d')], []);
    pc('input harga tanpa RM', !str_contains(preg_replace('/^.*fm-ed-form.*?<\/dialog>/s','',$html) , 'value="RM') && str_contains($html, 'name="labour" value="80.00"'));
    pc('jumlah auto: data-fm-edtotal + data-qty + data-sign', str_contains($html, 'data-fm-edtotal') && str_contains($html, 'data-fm-ed-baki') && str_contains($html, 'data-sign="1"'));
    pc('HTML ada dialog Edit', str_contains($html, 'id="fm-ed-' . $id . '"') && str_contains($html, 'data-fm-inv="fm-ed-' . $id . '"') && str_contains($html, 'owner_edit') && str_contains($html, 'Sejarah perubahan') && str_contains($html, 'Upah:'));
    $db->exec("INSERT IGNORE INTO fm_v2_items(sku,name,price_sen,cost_sen) VALUES ('ZZ-OE-1','ZZ OE Bateri',5000,2000)");
    $iid = (int) $db->query("SELECT id FROM fm_v2_items WHERE sku='ZZ-OE-1'")->fetchColumn();
    $db->prepare('INSERT INTO fm_v2_parts(branch_id,item_id,qty) VALUES (?,?,5)')->execute([$A, $iid]);
    $ptid = (int) $db->lastInsertId();
    $db->prepare('INSERT INTO fm_v2_repair_parts(repair_id,part_id,qty,unit_price_sen,added_by) VALUES (?,?,2,5000,?)')->execute([$id, $ptid, $owner['id']]);
    $pp = $svc->partsByRepair($owner, [$id]);
    pc('part ditukar + kos (owner)', count($pp[$id] ?? []) === 1 && (int) $pp[$id][0]['cost_sen'] === 2000 && (int) $pp[$id][0]['unit_price_sen'] === 5000);
    $pps = $svc->partsByRepair($staff, [$id]);
    pc('staf cawangan sama: tiada kos', count($pps[$id] ?? []) === 1 && !array_key_exists('cost_sen', $pps[$id][0]));
    $res = $svc->ownerEdit($owner, $id, 'all', ['reason' => 'tukar tech', 'customer_name' => 'ZZ OE Tiga', 'customer_phone' => '0123450000', 'device_model' => 'y17', 'issue' => '', 'labour' => '80.00', 'assigned_to' => (string) $staff['id']]);
    pc('tech ditukar pada tiket + log', $res['ok'] && (int) $db->query("SELECT assigned_to FROM fm_v2_repairs WHERE id = $id")->fetchColumn() === (int) $staff['id'] && (int) $db->query("SELECT COUNT(*) FROM fm_v2_repair_history WHERE repair_id = $id AND note LIKE 'Edit owner: Tech:%'")->fetchColumn() === 1);
    $res = $svc->ownerEdit($owner, $id, 'info', ['reason' => 'tukar status', 'customer_name' => 'ZZ OE Tiga', 'customer_phone' => '0123450000', 'device_model' => 'y17', 'issue' => '', 'status' => 'collected']);
    $sr = $db->query("SELECT status, collected_at FROM fm_v2_repairs WHERE id = $id")->fetch();
    pc('status ditukar ke Sudah diambil + collected_at + log', $res['ok'] && $sr['status'] === 'collected' && $sr['collected_at'] !== null && (int) $db->query("SELECT COUNT(*) FROM fm_v2_repair_history WHERE repair_id = $id AND note LIKE 'Edit owner: Status:%' AND to_status = 'collected'")->fetchColumn() === 1);
    $db->prepare("UPDATE fm_v2_repairs SET status = 'diagnosing' WHERE id = ?")->execute([$id]);
    $svc->ownerEdit($owner, $id, 'info', ['reason' => 'x', 'customer_name' => 'ZZ OE Tiga', 'customer_phone' => '0123450000', 'device_model' => 'y17', 'issue' => '', 'status' => 'repairing']);
    pc('kumpulan sama (Repair) tidak tukar status sebenar', $db->query("SELECT status FROM fm_v2_repairs WHERE id = $id")->fetchColumn() === 'diagnosing');
    $db->prepare("UPDATE fm_v2_repairs SET status = 'collected' WHERE id = ?")->execute([$id]);
    pc('status tidak sah ditolak', !$svc->ownerEdit($owner, $id, 'info', ['reason' => 'x', 'customer_name' => 'ZZ OE Tiga', 'customer_phone' => '0123450000', 'device_model' => 'y17', 'issue' => '', 'status' => 'zzz'])['ok']);
    pc('tech luar cawangan ditolak', !$svc->ownerEdit($owner, $id, 'all', ['reason' => 'x', 'customer_name' => 'ZZ OE Tiga', 'customer_phone' => '0123450000', 'device_model' => 'y17', 'issue' => '', 'labour' => '80.00', 'assigned_to' => (string) $owner['id']])['ok']);
    $bt = $svc->editBundles($owner, [$id]);
    pc('bundle ada senarai tech + tech semasa', ($bt[$id]['tech'] ?? 0) === (int) $staff['id'] && count($bt[$id]['techs'] ?? []) >= 1);
    $ph = FmRepairPages::paidList(['rows' => [['id' => $id, 'ticket_no' => 'T1', 'last_paid' => date('Y-m-d H:i:s'), 'customer_name' => 'ZZ OE Dua', 'customer_phone' => '0123', 'device_brand' => 'Vivo', 'device_model' => 'y17', 'issue' => 'bateri', 'labour_sen' => 8000, 'methods' => 'card', 'branch_name' => 'X', 'staff' => 'o', 'status' => 'collected', 'kind' => '']], 'total' => 1, 'sum_sen' => 8000, 'page' => 1, 'pages' => 1, 'pparts' => $pp, 'cost' => true], ['d' => date('Y-m-d')], []);
    pc('HTML pop-up part', str_contains($ph, 'data-fm-inv="fm-pt-' . $id . '"') && str_contains($ph, 'id="fm-pt-' . $id . '"') && str_contains($ph, 'ZZ OE Bateri') && str_contains($ph, 'Kos seunit'));
    $db->prepare("UPDATE fm_v2_repairs SET status = 'repairing', collected_at = NULL WHERE id = ?")->execute([$id]);
    $bh = FmRepairPages::board($owner, $svc->board($owner, false), false, 'tok', '', '', 1, '', 0, [], static fn (array $ids): array => $svc->editBundles($owner, $ids));
    $sh = FmRepairPages::board($staff, $svc->board($staff, false), false, 'tok', '', '', 1, '', 0, [], static fn (array $ids): array => $svc->editBundles($staff, $ids));
    pc('pop-up edit tiket (senarai): owner ada, staf tiada', str_contains($bh, 'id="fm-te-' . $id . '"') && str_contains($bh, 'data-fm-inv="fm-te-' . $id . '"') && str_contains($bh, 'name="back_view" value="board"') && !str_contains($sh, 'fm-te-'));
} finally {
    $clean();
}
echo $fail === 0 ? "OK\n" : "$fail GAGAL\n";
exit($fail === 0 ? 0 : 1);
