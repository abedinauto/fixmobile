<?php
declare(strict_types=1);
// V2.119 Point tech sebulan: kumpul ikut hari + jualan Opay. Data rekaan "ZZ PM".
ob_start();
require dirname(__DIR__) . '/private/staff.php';
ob_end_clean();
$fail = 0;
function pm(string $n, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $n . "\n"; if (!$ok) $fail++; }
try { $db = db(); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; exit(0); }
$clean = static function () use ($db): void {
    $db->exec("DELETE FROM fm_v2_sale_items WHERE name LIKE 'ZZ PM%'");
    $db->exec("DELETE FROM fm_v2_parts WHERE item_id IN (SELECT id FROM fm_v2_items WHERE sku LIKE 'ZZ-PM-%')");
    $db->exec("DELETE FROM fm_v2_items WHERE sku LIKE 'ZZ-PM-%'");
    $db->exec("DELETE FROM fm_v2_sale_payments WHERE sale_id IN (SELECT id FROM fm_v2_sales WHERE customer_name LIKE 'ZZ PM%')");
    $db->exec("DELETE FROM fm_v2_sale_items WHERE sale_id IN (SELECT id FROM fm_v2_sales WHERE customer_name LIKE 'ZZ PM%')");
    $db->exec("DELETE FROM fm_v2_sales WHERE customer_name LIKE 'ZZ PM%'");
    $db->exec("DELETE FROM fm_v2_repair_payments WHERE repair_id IN (SELECT id FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ PM%')");
    $db->exec("DELETE FROM fm_v2_repair_history WHERE repair_id IN (SELECT id FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ PM%')");
    $db->exec("DELETE FROM fm_v2_repairs WHERE customer_name LIKE 'ZZ PM%'");
    $db->exec("DELETE FROM fm_v2_users WHERE username = 'zz_pm_tech'");
    $db->exec("DELETE FROM fm_v2_branches WHERE name = 'ZZ PM A'");
};
try {
    $clean();
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES ('ZZ PM A')");
    $A = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ PM A'")->fetchColumn();
    $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role,branch_id) VALUES(?,?,?,?)')->execute(['zz_pm_tech', 'x', 'staff', $A]);
    $u = (int) $db->lastInsertId();
    $ym = date('Y-m');
    $db->prepare("INSERT INTO fm_v2_repairs(ticket_no,branch_id,customer_name,customer_phone,device_brand,device_model,issue,status,created_by,assigned_to,labour_sen,collected_at) VALUES ('ZZPM1',?,'ZZ PM Satu','0123456','Vivo','y17','Bateri','collected',?,?,5000,?)")->execute([$A, $u, $u, $ym . '-05 10:00:00']);
    $rid = (int) $db->query("SELECT id FROM fm_v2_repairs WHERE ticket_no = 'ZZPM1'")->fetchColumn();
    $db->prepare("INSERT INTO fm_v2_repair_payments(repair_id,type,method,amount_sen,created_by,created_at) VALUES (?,'payment','cash',5000,?,?)")->execute([$rid, $u, $ym . '-05 10:30:00']);
    $db->prepare("INSERT INTO fm_v2_sales(branch_id,customer_name,subtotal_sen,total_sen,status,created_by,created_at) VALUES (?,'ZZ PM Jual',8500,8500,'paid',?,?)")->execute([$A, $u, $ym . '-05 11:00:00']);
    $db->prepare("INSERT INTO fm_v2_sales(branch_id,customer_name,subtotal_sen,total_sen,status,created_by,created_at) VALUES (?,'ZZ PM Jual2',1000,1000,'refunded',?,?)")->execute([$A, $u, $ym . '-05 12:00:00']);
    $db->prepare("INSERT INTO fm_v2_items(sku,name,category,price_sen,cost_sen) VALUES ('ZZ-PM-ACC','ZZ PM Case','accessory',2000,500),('ZZ-PM-HG','ZZ PM Hydrogel','accessory',1500,300)")->execute();
    $i1 = (int) $db->query("SELECT id FROM fm_v2_items WHERE sku='ZZ-PM-ACC'")->fetchColumn(); $i2 = (int) $db->query("SELECT id FROM fm_v2_items WHERE sku='ZZ-PM-HG'")->fetchColumn();
    $pids = [];
    foreach ([$i1, $i2] as $ii) { $db->prepare('INSERT INTO fm_v2_parts(branch_id,item_id,qty) VALUES (?,?,9)')->execute([$A, $ii]); $pids[] = (int) $db->lastInsertId(); }
    $sid = (int) $db->query("SELECT id FROM fm_v2_sales WHERE customer_name = 'ZZ PM Jual'")->fetchColumn();
    $ins = $db->prepare('INSERT INTO fm_v2_sale_items(sale_id,part_id,name,qty,unit_price_sen) VALUES (?,?,?,?,?)');
    $ins->execute([$sid, $pids[0], 'ZZ PM Case', 2, 2000]);
    $ins->execute([$sid, $pids[0], 'ZZ PM Case', 1, 1500]);
    $ins->execute([$sid, $pids[1], 'ZZ PM Hydrogel', 3, 1500]);
    $d = FmStaffPoints::days($db, $u, $ym);
    $k = $ym . '-05';
    pm('hari 5 ada tiket + point', isset($d[$k]) && $d[$k]['done'] === 1 && $d[$k]['pts'] === 1 && $d[$k]['tickets'][0]['no'] === 'ZZPM1');
    pm('jualan Opay dikira (refunded diabaikan)', $d[$k]['opay_n'] === 1 && $d[$k]['opay_sen'] === 8500);
    pm('komisen harian 1 point = 0', $d[$k]['rm'] === 0);
    pm('aksesori: harga >= jual = 1 point/unit, kurang = 0', $d[$k]['acc_pts'] === 2 && abs($d[$k]['acc_rm'] - 1.0) < 0.001);
    pm('hydrogel: RM45 -> RM4, 3 pcs', $d[$k]['hydro_pcs'] === 3 && $d[$k]['hydro_rm'] === 4);
    $dd = FmStaffPoints::dayDetail($db, $u, $k);
    pm('butiran hari: 1 tiket dibayar + point', $dd['total'] === 1 && $dd['tickets'][0]['no'] === 'ZZPM1' && $dd['tickets'][0]['pt'] === 1);
    pm('butiran hari: baris Opay (aksesori ada komisen, hydrogel ditanda)', count($dd['opay']) === 3 && $dd['opay'][0]['kind'] === 'aksesori' && abs($dd['opay'][0]['komisen'] - 1.0) < 0.001 && $dd['opay'][1]['kind'] === '' && $dd['opay'][2]['kind'] === 'hydrogel');
    pm('butiran hari: tiket ada parts (barcode, waranti) + catatan', isset($dd['tickets'][0]['parts'], $dd['tickets'][0]['pnote'], $dd['tickets'][0]['paid_at']) && ($dd['tickets'][0]['parts'] === [] || array_key_exists('barcode', $dd['tickets'][0]['parts'][0]) && array_key_exists('wm', $dd['tickets'][0]['parts'][0])));
    pm('butiran hari lain kosong', FmStaffPoints::dayDetail($db, $u, $ym . '-06')['total'] === 0);
    $db->exec("UPDATE fm_v2_repair_payments SET amount_sen = 4000 WHERE repair_id = $rid");
    pm('belum dibayar penuh = tiada point', (FmStaffPoints::days($db, $u, $ym)[$k]['done'] ?? 0) === 0);
    pm('bulan lain kosong', FmStaffPoints::days($db, $u, date('Y-m', strtotime('-3 month'))) === []);
} finally {
    $clean();
}
exit($fail === 0 ? 0 : 1);
