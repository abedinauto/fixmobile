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
    $line=[['sku'=>'ZZ-PUR-A','qty'=>'10'],['sku'=>'ZZ-PUR-B','qty'=>'5']];
    $qty=fn(int $p)=>(int)$db->query('SELECT qty FROM fm_v2_parts WHERE id='.$p)->fetchColumn();
    $logs=fn()=>(int)$db->query('SELECT COUNT(*) FROM fm_v2_part_movements WHERE part_id IN ('.$p1.','.$p2.')')->fetchColumn();
    pc('Purchase owner/admin search within branch',count($svc->search($o,$a,'ZZ-PUR-'))===2 && count($svc->search($u,$a,'ZZ-PUR-'))===2 && !$svc->search($u,$b,'ZZ-PUR-'));
    pc('Purchase spoof branch rejected',!$svc->create($u,$b,'ZZ Sup','INV-1','2026-12-13',$line)['ok']);
    pc('Staff receipt permission without full inventory manage',fm_can($staff,'parts.receive')&&!fm_can($staff,'parts.manage')&&!$svc->search($staff,$b,'ZZ-PUR-')&&!$svc->create($staff,$b,'ZZ Sup','INV-X','2026-12-13',$line)['ok']);
    pc('Staff without branch cannot receive',!$svc->create(array_replace($staff,['branch_id'=>null]),$a,'ZZ Sup','INV-X','2026-12-13',$line)['ok']);
    pc('Invalid date and missing quantity rejected',!$svc->create($u,$a,'ZZ Sup','INV-1','2026-02-30',$line)['ok'] && !$svc->create($u,$a,'ZZ Sup','INV-1','2026-12-13',[['sku'=>'ZZ-PUR-A']])['ok']);
    pc('Duplicate line rejected',!$svc->create($u,$a,'ZZ Sup','INV-1','2026-12-13',[$line[0],$line[0]])['ok']);
    $db->exec('UPDATE fm_v2_parts SET qty=2147483647 WHERE id='.$p2);
    pc('Atomic rollback on second item overflow',!$svc->create($staff,$a,'ZZ Sup','INV-1','2026-12-13',$line)['ok'] && $qty($p1)===3 && $qty($p2)===2147483647 && $logs()===0 && !$svc->list($u));
    $db->exec('UPDATE fm_v2_parts SET qty=4 WHERE id='.$p2);
    $r=$svc->create($staff,$a,'ZZ Sup','INV-1','2026-12-13',$line);
    pc('Direct receipt updates only target branch',$r['ok'] && $qty($p1)===13 && $qty($p2)===9 && $qty($otherPart)===5 && $logs()===2);
    if(!$r['ok'])throw new RuntimeException('receipt missing');
    $id=$r['id'];$h=$svc->find($u,$id);
    pc('Receipt stores invoice metadata and 15 units',(int)$h['units']===15 && $h['invoice_date']==='2026-12-13' && (int)$h['received_by']===$staffId);
    pc('Duplicate normalized supplier/invoice across branches blocked',!$svc->create($o,$b,'zz sup','inv-1','2026-12-13',[$line[0]])['ok']);
    pc('Repeat submission cannot add stock again',!$svc->create($staff,$a,'ZZ Sup','INV-1','2026-12-13',$line)['ok'] && $qty($p1)===13 && $logs()===2);
    pc('Other branch list/detail denied',!$svc->find($v,$id) && !$svc->list($v));
    pc('Master costs and prices unchanged',(int)$db->query('SELECT cost_sen FROM fm_v2_items WHERE id='.$item1)->fetchColumn()===1000 && (int)$db->query('SELECT price_sen FROM fm_v2_items WHERE id='.$item2)->fetchColumn()===4000);
    $html=FmInventoryPages::purchase($svc->find($o,$id),'test-token');
    pc('Read-only receipt detail no financial or confirmation controls',str_contains($html,'ZZ Sup') && str_contains($html,'15 unit diterima') && !str_contains($html,'confirm_receipt') && !str_contains($html,'Kos/unit'));
    $manual=new FmParts($db);
    pc('Stock history manual receipt succeeds',$manual->stockIn($v,$otherPart,2,'ZZ Supplier B','MAN-1','2026-12-12')['ok']);
    $hist=$svc->stockHistory($o,['q'=>'ZZ-PUR-']);
    pc('Stock history one row per invoice plus manual, 17 units',$hist['total']===2 && $hist['units']===17);
    $hA=$svc->stockHistory($u,['source'=>'invoice']);
    pc('Stock history one invoice row with its item lines, branch scoped',$hA['total']===1 && $hA['units']===15 && count($hA['rows'])===1 && (int)$hA['rows'][0]['purchase_id']===$id && (int)$hA['rows'][0]['item_count']===2 && count($hA['lines'][$id])===2);
    $hB=$svc->stockHistory($v,['source'=>'manual']);
    pc('Stock history manual and other branch isolated',$hB['total']===1 && $hB['rows'][0]['purchase_id']===null && str_contains($hB['rows'][0]['note'],'Tarikh invoice: 2026-12-12') && str_contains($hB['rows'][0]['note'],'MAN-1') && $svc->stockHistory($v,['branch'=>$a])['total']===0);
    pc('Stock history date and text filters',$svc->stockHistory($o,['from'=>'1900-01-01','to'=>'1900-01-02'])['total']===0 && $svc->stockHistory($o,['q'=>'INV-1'])['total']===1 && $svc->stockHistory($o,['from'=>'2026-02-30'])['error']!=='');
    $historyHtml=FmInventoryPages::stockHistory($hA,[],[['id'=>$a,'name'=>'ZZ A']]);
    $hd=FmInventoryPages::stockHistory($hA,[],[['id'=>$a,'name'=>'ZZ A']],[$id=>$svc->find($o,$id)],true);
    pc('Sejarah: no. invois buka pop-up dengan butiran, pautan halaman penuh kekal',str_contains($hd,'data-fm-inv="fm-inv-'.$id.'"')&&str_contains($hd,'<dialog class="fm-modal fm-inv-modal" id="fm-inv-'.$id.'"')&&str_contains($hd,'15 unit diterima')&&str_contains($hd,'href="inventory.php?purchase='.$id.'"')&&str_contains($hd,'data-fm-inv-close'));
    pc('Sejarah tanpa butiran = pautan biasa tanpa dialog',!str_contains($historyHtml,'data-fm-inv')&&!str_contains($historyHtml,'<dialog'));
    pc('Stock history table links invoice and renders quantity',str_contains($historyHtml,'purchase='.$id) && str_contains($historyHtml,'15 unit masuk') && str_contains($historyHtml,'2 item') && substr_count($historyHtml,'<tr><td>')===1 && str_contains($historyHtml,' · 2026-12-13')&&!str_contains($historyHtml,'Tarikh invoice'));
    pc('Staff history scoped to own branch',$svc->stockHistory($staff)['total']===1 && $svc->stockHistory($staff,['branch'=>$b])['total']===0);
    pc('Staff manual receipt cannot target another branch',!$manual->stockIn($staff,$otherPart,1)['ok'] && $qty($otherPart)===7);
    pc('Manual invalid invoice date rejected without stock change',!$manual->stockIn($staff,$p1,1,'ZZ Sup','BAD','2026-02-30')['ok'] && $qty($p1)===13);
    pc('Staff manual receipt own branch recorded',$manual->stockIn($staff,$p1,1)['ok'] && $qty($p1)===14);
    try{$manual->adjust($staff,$p1,-1,'x');pc('Staff adjustment denied',false);}catch(FmForbidden){pc('Staff adjustment denied',true);}
    $form=FmInventoryPages::purchaseNew('test-token',[['id'=>$a,'name'=>'ZZ A']],[],[$line[0]],[['sku'=>'ZZ-PUR-A','name'=>'<LCD>']]);
    pc('Purchase form has search, multiple item arrays and escaped results',str_contains($form,'purchase_search') && str_contains($form,'name="sku[]"') && str_contains($form,'name="invoice_no" required') && str_contains($form,'name="invoice_date" required') && str_contains($form,'data-fm-purchase-template') && str_contains($form,'&lt;LCD&gt;') && str_contains($form,'type="hidden" name="branch_id" value="'.$a.'"') && !str_contains($form,'<select name="branch_id"') && !str_contains($form,'name="cost[]"') && str_contains($form,'Sahkan Tambah Stok'));
    $sup=new FmSuppliers($db);
    pc('Supplier name required and email validated',!$sup->create($o,[])['ok']&&!$sup->create($o,['name'=>'ZZ Sup Test','email'=>'invalid'])['ok']);
    pc('Owner creates supplier',$sup->create($o,['name'=>'ZZ Sup Test','contact_name'=>'<Contact>','phone'=>'0123456789','email'=>'test@example.invalid','address'=>'<Address>'])['ok']);
    pc('Supplier normalized duplicate denied',!$sup->create($o,['name'=>'zz  sup test'])['ok']);
    try{$sup->create($staff,['name'=>'ZZ Staff']);pc('Staff cannot create supplier',false);}catch(FmForbidden){pc('Staff cannot create supplier',true);}
    try{$sup->directory($u);pc('Admin cannot read supplier contacts',false);}catch(FmForbidden){pc('Admin cannot read supplier contacts',true);}
    $sid=(int)$db->query("SELECT id FROM fm_v2_suppliers WHERE name='ZZ Sup Test'")->fetchColumn();
    pc('Owner searches supplier by phone',count($sup->directory($o,'0123456'))===1&&!$sup->directory($o,'zz-tiada-padanan'));
    pc('Owner updates supplier',$sup->update($o,$sid,['name'=>'ZZ Sup Baru','contact_name'=>'<Contact>','phone'=>'0199999999','address'=>'<Address>'])['ok']&&$sup->find($o,$sid)['name']==='ZZ Sup Baru');
    pc('Duplicate rename blocked',($sup->create($o,['name'=>'ZZ Sup Lain'])['ok']&&!$sup->update($o,$sid,['name'=>' zz  sup LAIN '])['ok']));
    pc('Bad email blocked on update',!$sup->update($o,$sid,['name'=>'ZZ Sup Baru','email'=>'bukan-emel'])['ok']);
    try{$sup->update($staff,$sid,['name'=>'ZZ Hack']);pc('Staff cannot update supplier',false);}catch(FmForbidden){pc('Staff cannot update supplier',true);}
    pc('Staff reads supplier names only',in_array('ZZ Sup Baru',$sup->names($staff),true));
    $sf=FmInventoryPages::supplierForm('test-token',$sup->page($o));
    pc('Supplier form CSRF and escaped contact details',str_contains($sf,'name="csrf"')&&str_contains($sf,'supplier_create')&&str_contains($sf,'&lt;Contact&gt;')&&str_contains($sf,'&lt;Address&gt;'));
    for($i=1;$i<=12;$i++) $sup->create($o,['name'=>sprintf('ZZ Page %02d',$i)]);
    $sp1=$sup->page($o,'ZZ Page');$sp2=$sup->page($o,'ZZ Page',2);$sp9=$sup->page($o,'ZZ Page',9);
    pc('Supplier paging 10 per page across search',count($sp1['rows'])===10&&$sp1['pages']===2&&$sp1['total']===12&&count($sp2['rows'])===2&&$sp9['page']===2);
    pc('Supplier pager keeps search term',str_contains(FmInventoryPages::supplierForm('t',$sp1,[],'','ZZ Page'),'sq=ZZ+Page&amp;page=2'));
    $pf=FmInventoryPages::purchaseNew('test-token',[['id'=>$a,'name'=>'ZZ A']],[],[],[],'',true,$sup->names($o));
    pc('Receipt supplier suggestions and owner add link',str_contains($pf,'<select name="supplier" required>')&&str_contains($pf,'<option value="ZZ Sup Baru">')&&!str_contains($pf,'<datalist')&&str_contains($pf,'view=supplier_new'));
    // V2.46 kos invois
    $cost=fn(int $i)=>(int)$db->query('SELECT cost_sen FROM fm_v2_items WHERE id='.$i)->fetchColumn();
    $price=fn(int $i)=>(int)$db->query('SELECT price_sen FROM fm_v2_items WHERE id='.$i)->fetchColumn();
    $stockOf=fn(int $i)=>(int)$db->query('SELECT SUM(qty) FROM fm_v2_parts WHERE item_id='.$i)->fetchColumn();
    pc('Admin may cost, staff may not',fm_can($u,'parts.manage')&&!fm_can($staff,'parts.manage'));
    $c0=$svc->create($staff,$a,'ZZ Cost','INV-C1','2026-12-15',[['sku'=>'ZZ-PUR-A','qty'=>'1','cost'=>'30.00','mode'=>'last']]);
    $cl=$c0['ok']?$svc->find($u,$c0['id'])['lines'][0]:[];
    pc('Staff cost input ignored (master + line untouched)',$c0['ok']&&$cost($item1)===1000&&$cl['invoice_cost_sen']===null);
    pc('Mod kos terakhir + guna harga cadangan',($c1=$svc->create($u,$a,'ZZ Cost','INV-C2','2026-12-15',[['sku'=>'ZZ-PUR-A','qty'=>'4','cost'=>'12.00','mode'=>'last','use'=>true,'price'=>'25.00']]))['ok']&&$cost($item1)===1200&&$price($item1)===2500);
    $l1=$svc->find($u,$c1['id'])['lines'][0];
    pc('Baris simpan sejarah kos',(int)$l1['invoice_cost_sen']===1200&&$l1['cost_mode']==='last'&&(int)$l1['cost_before_sen']===1000&&(int)$l1['cost_after_sen']===1200&&(int)$l1['price_before_sen']===2000&&(int)$l1['price_after_sen']===2500);
    $hc=$svc->stockHistory($o,['q'=>'INV-C2']);
    $hm=FmInventoryPages::stockHistory($hc,[],[['id'=>$a,'name'=>'ZZ A']],[],true);$hn=FmInventoryPages::stockHistory($hc,[],[['id'=>$a,'name'=>'ZZ A']]);
    pc('Sejarah: lajur Jumlah invois = qty x kos invois (pengurus sahaja)',str_contains($hm,'<th>Jumlah invois</th>')&&str_contains($hm,'RM 48.00')&&!str_contains($hn,'Jumlah invois')&&!str_contains($hn,'RM 48.00'));
    $hz=FmInventoryPages::stockHistory($svc->stockHistory($o,['q'=>'INV-1']),[],[['id'=>$a,'name'=>'ZZ A']],[],true);
    pc('Invois lama tanpa kos papar tanda sengkang',str_contains($hz,'<td><span class="muted">–</span></td>'));
    $S=$stockOf($item2);
    pc('Mod purata wajaran ikut stok semua cawangan',$svc->create($u,$a,'ZZ Cost','INV-C3','2026-12-15',[['sku'=>'ZZ-PUR-B','qty'=>'5','cost'=>'30.00','mode'=>'avg']])['ok']&&$cost($item2)===intdiv($S*2000+5*3000+intdiv($S+5,2),$S+5)&&$price($item2)===4000);
    pc('Mod kekal simpan kos invois sahaja',$svc->create($u,$a,'ZZ Cost','INV-C4','2026-12-15',[['sku'=>'ZZ-PUR-A','qty'=>'1','cost'=>'99.00','mode'=>'keep']])['ok']&&$cost($item1)===1200);
    pc('Kos kosong = kos kekal',$svc->create($u,$a,'ZZ Cost','INV-C5','2026-12-15',[['sku'=>'ZZ-PUR-A','qty'=>'1','cost'=>'','mode'=>'last']])['ok']&&$cost($item1)===1200);
    $before=$stockOf($item1);
    pc('Kos tidak sah ditolak tanpa stok masuk',!$svc->create($u,$a,'ZZ Cost','INV-C6','2026-12-15',[['sku'=>'ZZ-PUR-A','qty'=>'2','cost'=>'abc']])['ok']&&$stockOf($item1)===$before);
    pc('Harga cadangan tanpa tanda tidak berubah',$svc->create($u,$a,'ZZ Cost','INV-C7','2026-12-15',[['sku'=>'ZZ-PUR-A','qty'=>'1','cost'=>'15.00','mode'=>'last','price'=>'99.00']])['ok']&&$cost($item1)===1500&&$price($item1)===2500);
    pc('newCost avg stok kosong = kos invois',FmPurchases::newCost('avg',1000,0,5,1700)===1700&&FmPurchases::newCost('keep',1000,3,3,2000)===1000);
    pc('suggestPrice kekal margin, bundar RM1',FmPurchases::suggestPrice(1200,1500,2500)===3200&&FmPurchases::suggestPrice(1500,1200,2500)===null&&FmPurchases::suggestPrice(1000,1000,2000)===null);
    $pv=$svc->previewCosts($u,$a,[['sku'=>'ZZ-PUR-A','qty'=>'2','cost'=>'20.00','mode'=>''],['sku'=>'ZZ-PUR-B','qty'=>'1','cost'=>'']],'last');
    pc('Pratonton kira kos baru, margin dan cadangan',$pv['ok']&&count($pv['rows'])===2&&$pv['rows'][0]['after']===2000&&$pv['rows'][0]['suggest']!==null&&$pv['rows'][1]['after']===$cost($item2)&&$pv['rows'][1]['invoice']===null);
    $stk=$stockOf($item1);
    pc('Pratonton tidak menulis stok/kos',$stockOf($item1)===$stk&&$cost($item1)===1500);
    try{$svc->previewCosts($staff,$a,[],'last');pc('Staff tiada pratonton',false);}catch(FmForbidden){pc('Staff tiada pratonton',true);}
    $ff=FmInventoryPages::purchaseNew('t',[['id'=>$a,'name'=>'ZZ A']],[],[['sku'=>'ZZ-PUR-A','qty'=>'2','cost'=>'20.00']],[],'',false,[],true,$pv['rows'],'avg');
    pc('Borang kos: lajur kos, mod, pratonton, margin',str_contains($ff,'name="cost[]"')&&str_contains($ff,'name="mode[]"')&&str_contains($ff,'purchase_preview')&&str_contains($ff,'fm-cost-preview')&&str_contains($ff,'name="use_price[ZZ-PUR-A]"')&&str_contains($ff,'<option value="avg" selected>'));
    $fs=FmInventoryPages::purchaseNew('t',[['id'=>$a,'name'=>'ZZ A']],[],[],[],'',false,[]);
    pc('Borang staf tiada kos',!str_contains($fs,'name="cost[]"')&&str_contains($fs,'Harga dan kos induk tidak berubah'));
    $dm=FmInventoryPages::purchase($svc->find($u,$c1['id']),'t','',true);$ds=FmInventoryPages::purchase($svc->find($u,$c1['id']),'t');
    pc('Detail invois tunjuk kos untuk pengurus sahaja',str_contains($dm,'RM 10.00 → RM 12.00')&&str_contains($dm,'RM 20.00 → RM 25.00')&&!str_contains($ds,'Kos induk')&&!str_contains($ds,'RM 12.00'));
    $nr=$svc->create($o,$a,'ZZ Sup','INV-NOTE','2026-12-14',[$line[0]],'last','  Bayar COD <b>  ');
    $nh=$nr['ok']?FmInventoryPages::purchase($svc->find($o,$nr['id']),'t'):'';
    pc('Nota invois disimpan, dipaparkan dan di-escape',$nr['ok']&&str_contains($nh,'Nota:')&&str_contains($nh,'Bayar COD &lt;b&gt;')&&!str_contains($nh,'<b>  '));
    pc('Invois tanpa nota tiada baris nota; nota >255 ditolak',!str_contains(FmInventoryPages::purchase($svc->find($u,$c1['id']),'t'),'Nota:')&&!$svc->create($o,$a,'ZZ Sup','INV-NOTE2','2026-12-14',[$line[0]],'last',str_repeat('x',256))['ok']);
    $fn=FmInventoryPages::purchaseNew('t',[['id'=>$a,'name'=>'ZZ A']],['note'=>'ulang'],[],[],'',false,[]);
    pc('Borang ada medan nota',str_contains($fn,'name="note"')&&str_contains($fn,'value="ulang"'));
} finally {
    if($ownerId) $db->exec('DELETE FROM fm_v2_suppliers WHERE created_by='.$ownerId);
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
