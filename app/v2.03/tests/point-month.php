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
    $db->exec("DELETE FROM fm_v2_sale_payments WHERE sale_id IN (SELECT id FROM fm_v2_sales WHERE customer_name LIKE 'ZZ PM%')");
    $db->exec("DELETE FROM fm_v2_sale_items WHERE sale_id IN (SELECT id FROM fm_v2_sales WHERE customer_name LIKE 'ZZ PM%')");
    $db->exec("DELETE FROM fm_v2_sales WHERE customer_name LIKE 'ZZ PM%'");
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
    $db->prepare("INSERT INTO fm_v2_sales(branch_id,customer_name,subtotal_sen,total_sen,status,created_by,created_at) VALUES (?,'ZZ PM Jual',8500,8500,'paid',?,?)")->execute([$A, $u, $ym . '-05 11:00:00']);
    $db->prepare("INSERT INTO fm_v2_sales(branch_id,customer_name,subtotal_sen,total_sen,status,created_by,created_at) VALUES (?,'ZZ PM Jual2',1000,1000,'refunded',?,?)")->execute([$A, $u, $ym . '-05 12:00:00']);
    $d = FmStaffPoints::days($db, $u, $ym);
    $k = $ym . '-05';
    pm('hari 5 ada tiket + point', isset($d[$k]) && $d[$k]['done'] === 1 && $d[$k]['pts'] === 1 && $d[$k]['tickets'][0]['no'] === 'ZZPM1');
    pm('jualan Opay dikira (refunded diabaikan)', $d[$k]['opay_n'] === 1 && $d[$k]['opay_sen'] === 8500);
    pm('komisen harian 1 point = 0', $d[$k]['rm'] === 0);
    pm('bulan lain kosong', FmStaffPoints::days($db, $u, date('Y-m', strtotime('-3 month'))) === []);
} finally {
    $clean();
}
exit($fail === 0 ? 0 : 1);
