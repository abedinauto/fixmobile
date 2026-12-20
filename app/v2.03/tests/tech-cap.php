<?php
declare(strict_types=1);
// Had point technician: had dari fm_v2_settings, tiket baru/assign disekat bila penuh, owner/admin langkau dengan sebab. Perlu DB TESTING.
ob_start();
require dirname(__DIR__) . '/private/repair-pages.php';
$db = db(); $svc = new FmRepair($db);
$ok = true; function c(string $n, bool $b){global $ok; echo ($b?'PASS ':'FAIL ').$n."\n"; $ok = $ok && $b;}
$db->exec("INSERT INTO fm_v2_branches (name, active) VALUES ('ZZB',1)"); $bid=(int)$db->lastInsertId();
$db->exec("INSERT INTO fm_v2_users (username, password_hash, role, branch_id, active) VALUES ('zztech','x','staff',$bid,1)"); $tid=(int)$db->lastInsertId();
$db->exec("INSERT INTO fm_v2_users (username, password_hash, role, branch_id, active) VALUES ('zzowner','x','owner',NULL,1)"); $oid=(int)$db->lastInsertId();
$owner=['id'=>$oid,'role'=>'owner','branch_id'=>null,'active'=>1];
$staff=['id'=>$tid,'role'=>'staff','branch_id'=>$bid,'active'=>1];
$mk=fn($u,$extra=[]) => $svc->create($u, array_merge(['branch_id'=>(string)$bid,'customer_name'=>'ZZ','customer_phone'=>'0123456789','device_brand'=>'X','device_model'=>'Y','issue'=>'LCD','estimate'=>'300','assigned_to'=>(string)$tid,'due'=>'today'],$extra));
FmRepair::setTechCap($db,$tid,3);
$r1=$mk($owner); c('tiket 1 ok '.json_encode($r1['errors']??$r1), !empty($r1['ok']));
$t=array_values(array_filter($svc->technicians($owner),fn($x)=>(int)$x['id']===$tid))[0];
c('points='.$t['points'].' cap=3', $t['points']===2 && $t['cap']===3 && !$t['full']);
$r2=$mk($owner); c('tiket 2 ok (2<3)', !empty($r2['ok']));
$t=array_values(array_filter($svc->technicians($owner),fn($x)=>(int)$x['id']===$tid))[0];
c('penuh', $t['full']===true);
$r3=$mk($owner); c('tiket 3 ditolak', empty($r3['ok']) && isset($r3['errors']['assigned_to']));
$r4=$mk($owner,['cap_override'=>'1','cap_reason'=>'urgent']); c('langkau owner ok', !empty($r4['ok']));
$r5=$mk($staff,['cap_override'=>'1','cap_reason'=>'x']); c('staf tak boleh langkau', empty($r5['ok']));
$r6=$mk($owner,['assigned_to'=>'']); $id6=(int)$r6['id'];
$a=$svc->assign($owner,$id6,$tid,''); c('assign ditolak', empty($a['ok']));
$a=$svc->assign($owner,$id6,$tid,'cth',true); c('assign langkau perlu sebab ok', !empty($a['ok']));
FmRepair::setTechCap($db,$tid,0); c('buang had', (FmRepair::techCaps($db)[$tid]??0)===0);
foreach (["repair_history","repair_assignments"] as $tb) $db->exec("DELETE FROM fm_v2_$tb WHERE repair_id IN (SELECT id FROM fm_v2_repairs WHERE branch_id=$bid)");
$db->exec("DELETE FROM fm_v2_repair_assignments WHERE repair_id IN (SELECT id FROM fm_v2_repairs WHERE branch_id=$bid)");
$db->exec("DELETE FROM fm_v2_repairs WHERE branch_id=$bid"); $db->exec("DELETE FROM fm_v2_users WHERE id IN ($tid,$oid)"); $db->exec("DELETE FROM fm_v2_branches WHERE id=$bid");
exit($ok?0:1);
