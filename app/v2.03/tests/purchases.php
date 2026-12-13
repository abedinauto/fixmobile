<?php
declare(strict_types=1);
require dirname(__DIR__).'/private/inventory-pages.php';
$db=db();
$fail=0;
function pc(string $name,bool $ok):void { global $fail; echo ($ok?'PASS ':'FAIL ').$name."\n"; if(!$ok)$fail++; }
$a=$b=$ownerId=$adminId=$otherId=$staffId=$item1=$item2=$p1=$p2=$otherPart=0;
try {
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES('ZZ Purchase A')");
    $a=(int)$db->lastInsertId();
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES('ZZ Purchase B')");
    $b=(int)$db->lastInsertId();
    $mk=function(string $role,?int $branch)use($db):array{
        $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role,branch_id) VALUES(?,?,?,?)')->execute(['zz_pur_'.bin2hex(random_bytes(6)),'x',$role,$branch]);
        return ['id'=>(int)$db->lastInsertId(),'role'=>$role,'branch_id'=>$branch,'active'=>1];
    };
    $o=$mk('owner',null);$ownerId=$o['id'];$u=$mk('admin',$a);$adminId=$u['id'];$v=$mk('admin',$b);$otherId=$v['id'];$staff=$mk('staff',$a);$staffId=$staff['id'];
    $db->exec("INSERT INTO fm_v2_items(sku,name,cost_sen,price_sen) VALUES('ZZ-PUR-A','ZZ LCD',1000,2000)");$item1=(int)$db->lastInsertId();
    $db->exec("INSERT INTO fm_v2_items(sku,name,cost_sen,price_sen) VALUES('ZZ-PUR-B','ZZ Battery',2000,4000)");$item2=(int)$db->lastInsertId();
    $ins=$db->prepare('INSERT INTO fm_v2_parts(branch_id,item_id,qty) VALUES(?,?,?)');
    $ins->execute([$a,$item1,3]);$p1=(int)$db->lastInsertId();
    $ins->execute([$a,$item2,4]);$p2=(int)$db->lastInsertId();
    $ins->execute([$b,$item1,5]);$otherPart=(int)$db->lastInsertId();
    $svc=new FmPurchases($db);
    $line=[['sku'=>'ZZ-PUR-A','qty'=>'10','cost'=>'45'],['sku'=>'ZZ-PUR-B','qty'=>'5','cost'=>'35']];
    $qty=fn(int $p)=>(int)$db->query('SELECT qty FROM fm_v2_parts WHERE id='.$p)->fetchColumn();
    $logs=fn()=>(int)$db->query('SELECT COUNT(*) FROM fm_v2_part_movements WHERE part_id IN ('.$p1.','.$p2.')')->fetchColumn();
    pc('Purchase owner/admin search within branch',count($svc->search($o,$a,'ZZ-PUR-'))===2 && count($svc->search($u,$a,'ZZ-PUR-'))===2 && !$svc->search($u,$b,'ZZ-PUR-'));
    pc('Purchase spoof branch rejected',!$svc->create($u,$b,'ZZ Sup','INV-1','2026-12-13',$line)['ok']);
    pc('Staff receipt permission without full inventory manage',fm_can($staff,'parts.receive')&&!fm_can($staff,'parts.manage')&&!$svc->search($staff,$b,'ZZ-PUR-')&&!$svc->create($staff,$b,'ZZ Sup','INV-X','2026-12-13',$line)['ok']);
    pc('Staff without branch cannot receive',!$svc->create(array_replace($staff,['branch_id'=>null]),$a,'ZZ Sup','INV-X','2026-12-13',$line)['ok']);
    pc('Purchase invalid date and missing cost rejected',!$svc->create($u,$a,'ZZ Sup','INV-1','2026-02-30',$line)['ok'] && !$svc->create($u,$a,'ZZ Sup','INV-1','2026-12-13',[['sku'=>'ZZ-PUR-A','qty'=>'1','cost'=>'']])['ok']);
    pc('Purchase duplicate line rejected',!$svc->create($u,$a,'ZZ Sup','INV-1','2026-12-13',[$line[0],$line[0]])['ok']);
    $r=$svc->create($staff,$a,'ZZ Sup','INV-1','2026-12-13',$line);
    pc('Purchase draft created', $r['ok']); if(!$r['ok'])throw new RuntimeException('draft missing');
    $id=$r['id'];$h=$svc->find($u,$id);
    pc('Purchase total 625 and 15 units; draft stock unchanged',(int)$h['total_sen']===62500 && (int)$h['units']===15 && $qty($p1)===3 && $qty($p2)===4 && $logs()===0);
    pc('Purchase duplicate normalized supplier/invoice across branches blocked',!$svc->create($o,$b,'zz sup','inv-1','2026-12-13',[$line[0]])['ok']);
    pc('Purchase other branch list/detail/receive/cancel denied',!$svc->find($v,$id) && !$svc->list($v) && !$svc->receive($v,$id)['ok'] && !$svc->cancel($v,$id)['ok']);
    $db->exec('UPDATE fm_v2_items SET active=0 WHERE id='.$item2);
    pc('Purchase atomic rollback on second inactive item',!$svc->receive($u,$id)['ok'] && $qty($p1)===3 && $qty($p2)===4 && $logs()===0 && $svc->find($u,$id)['status']==='draft');
    $db->exec('UPDATE fm_v2_items SET active=1 WHERE id='.$item2);
    pc('Purchase receipt changes only target branch', $svc->receive($staff,$id)['ok'] && $qty($p1)===13 && $qty($p2)===9 && $qty($otherPart)===5 && $logs()===2);
    pc('Purchase repeat receipt and received cancellation denied',!$svc->receive($o,$id)['ok'] && !$svc->cancel($o,$id)['ok'] && $qty($p1)===13 && $logs()===2);
    pc('Purchase master costs and prices unchanged',(int)$db->query('SELECT cost_sen FROM fm_v2_items WHERE id='.$item1)->fetchColumn()===1000 && (int)$db->query('SELECT price_sen FROM fm_v2_items WHERE id='.$item2)->fetchColumn()===4000);
    $draft=$svc->create($u,$a,'ZZ Sup','INV-2','2026-12-13',[$line[0]]);
    pc('Purchase cancel draft releases number without touching stock',$draft['ok'] && $svc->cancel($u,$draft['id'])['ok'] && $svc->create($u,$a,'ZZ Sup','INV-2','2026-12-13',[$line[0]])['ok'] && $qty($p1)===13);
    $html=FmInventoryPages::purchase($svc->find($o,$id),'test-token');
    pc('Purchase received view shows correct supplier totals and no receive button',str_contains($html,'ZZ Sup') && str_contains($html,'625.00') && !str_contains($html,'confirm_receipt'));
    $manual=new FmParts($db);
    pc('Stock history manual receipt succeeds',$manual->stockIn($v,$otherPart,2,'ZZ Supplier B','MAN-1','2026-12-12')['ok']);
    $hist=$svc->stockHistory($o,['q'=>'ZZ-PUR-']);
    pc('Stock history owner sees 3 receipt lines and 17 units',$hist['total']===3 && $hist['units']===17);
    $hA=$svc->stockHistory($u,['source'=>'invoice']);
    pc('Stock history exact purchase link and cost, branch scoped',$hA['total']===2 && $hA['units']===15 && count(array_filter($hA['rows'],fn($x)=>(int)$x['purchase_id']===$id && (int)$x['cost_sen']>0))===2);
    $hB=$svc->stockHistory($v,['source'=>'manual']);
    pc('Stock history manual cost unknown and other branch isolated',$hB['total']===1 && $hB['rows'][0]['purchase_id']===null && $hB['rows'][0]['cost_sen']===null && str_contains($hB['rows'][0]['note'],'Tarikh invoice: 2026-12-12') && str_contains($hB['rows'][0]['note'],'MAN-1') && $svc->stockHistory($v,['branch'=>$a])['total']===0);
    pc('Stock history date and text filters',$svc->stockHistory($o,['from'=>'1900-01-01','to'=>'1900-01-02'])['total']===0 && $svc->stockHistory($o,['q'=>'INV-1'])['total']===2 && $svc->stockHistory($o,['from'=>'2026-02-30'])['error']!=='');
    $historyHtml=FmInventoryPages::stockHistory($hA,[],[['id'=>$a,'name'=>'ZZ A']]);
    pc('Stock history table links invoice and renders quantity',str_contains($historyHtml,'purchase='.$id) && str_contains($historyHtml,'15 unit masuk') && str_contains($historyHtml,'Tarikh invoice: 2026-12-13'));
    pc('Staff history scoped to own branch',$svc->stockHistory($staff)['total']===2 && $svc->stockHistory($staff,['branch'=>$b])['total']===0);
    pc('Staff manual receipt cannot target another branch',!$manual->stockIn($staff,$otherPart,1)['ok'] && $qty($otherPart)===7);
    pc('Manual invalid invoice date rejected without stock change',!$manual->stockIn($staff,$p1,1,'ZZ Sup','BAD','2026-02-30')['ok'] && $qty($p1)===13);
    pc('Staff manual receipt own branch recorded',$manual->stockIn($staff,$p1,1)['ok'] && $qty($p1)===14);
    try{$manual->adjust($staff,$p1,-1,'x');pc('Staff adjustment denied',false);}catch(FmForbidden){pc('Staff adjustment denied',true);}
    try{$svc->cancel($staff,$draft['id']);pc('Staff cancel denied',false);}catch(FmForbidden){pc('Staff cancel denied',true);}
    $form=FmInventoryPages::purchaseNew('test-token',[['id'=>$a,'name'=>'ZZ A']],[],[$line[0]],[['sku'=>'ZZ-PUR-A','name'=>'<LCD>']]);
    pc('Purchase form has search, multiple item arrays and escaped results',str_contains($form,'purchase_search') && str_contains($form,'name="sku[]"') && str_contains($form,'name="invoice_no" required') && str_contains($form,'name="invoice_date" required') && str_contains($form,'data-fm-purchase-template') && str_contains($form,'&lt;LCD&gt;') && str_contains($form,'type="hidden" name="branch_id" value="'.$a.'"') && !str_contains($form,'<select name="branch_id"'));
} finally {
    if($a && $b){
        $db->exec('DELETE FROM fm_v2_purchase_lines WHERE invoice_id IN (SELECT id FROM fm_v2_purchase_invoices WHERE branch_id IN ('.$a.','.$b.'))');
        $db->exec('DELETE FROM fm_v2_purchase_invoices WHERE branch_id IN ('.$a.','.$b.')');
    }
    if($p1||$p2||$otherPart){$db->exec('DELETE FROM fm_v2_part_movements WHERE part_id IN ('.$p1.','.$p2.','.$otherPart.')');$db->exec('DELETE FROM fm_v2_parts WHERE id IN ('.$p1.','.$p2.','.$otherPart.')');}
    $db->exec('DELETE FROM fm_v2_items WHERE id IN ('.$item1.','.$item2.')');
    $db->exec('DELETE FROM fm_v2_users WHERE id IN ('.$ownerId.','.$adminId.','.$otherId.','.$staffId.')');
    $db->exec('DELETE FROM fm_v2_branches WHERE id IN ('.$a.','.$b.')');
}
exit($fail?1:0);
