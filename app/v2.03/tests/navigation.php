<?php
declare(strict_types=1);
require dirname(__DIR__).'/private/auth.php';
function verify(bool $v,string $name):void {if(!$v)throw new RuntimeException($name);echo "PASS $name\n";}
$o=fm_navigation('owner');$a=fm_navigation('admin');$s=fm_navigation('staff');
verify(count($o)===16 && $o['advance'][1]==='Pengurusan' && array_search('advance',array_keys($o))===array_search('staff',array_keys($o))+1 && isset($o['advance'][2]) && isset($a['advance'][2]) && isset($o['staff'],$o['finance'],$o['settings']),'owner navigation');
verify(count($a)===17 && $a['advance'][1]==='Pengurusan' && isset($a['staff']) && isset($a['finance']) && !isset($a['finance'][2]) && $a['finance'][0]==='Kewangan' && !isset($a['settings']) && $a['reports'][0]==='Laporan','admin navigation');
verify(array_keys($s)===['repair','pos','inventory','attendance','advance','claim','leave','complaint','sop','tnc'],'staff navigation restricted');
$k=fm_navigation('staff',true);verify(array_keys($k)===['repair','pos','inventory','customers','quotation','finance'] && $k['finance'][0]==='Kewangan','counter navigation: no Saya, adds Kewangan');
verify(fm_menu_child_key('repair','repair.php?view=paid')==='r2' && fm_menu_child_key('finance','repair.php?view=paid')==='f1' && fm_menu_child_key('inventory','inventory.php?view=expense_new')===null && fm_menu_child_key('repair','nope')===null && fm_menu_group(['role'=>'owner'])===null && fm_menu_group(['role'=>'admin'])==='admin','menu access keys');
verify(fm_menu_child_key('finance','inventory.php?view=cash_deposit')==='f3','Cash Deposit menu key for counter');
verify(fm_navigation('unknown')===[],'unknown role');
$_SESSION=[];ob_start();fm_shell_start(['username'=>'hr','role'=>'admin'],'home','Dashboard');fm_shell_end();$ah=ob_get_clean();
$pos=static fn(string $t):int=>(int)strpos($ah,$t);
verify(!str_contains($ah,'>Saya<') && $pos('Senarai staf')<$pos('Point staf') && $pos('Point staf')<$pos('Kedatangan staf') && $pos('Kedatangan staf')<$pos('Advance &amp; pinjaman') && !str_contains($ah,'Kedatangan saya') && $pos('Advance &amp; pinjaman')<$pos('Claim staf') && $pos('Claim staf')<$pos('Cuti staf') && $pos('Cuti staf')<$pos('Aduan staf') && $pos('Aduan staf')<$pos('>SOP<') && $pos('>SOP<')<$pos('Terma &amp; Syarat') && $pos('Terma &amp; Syarat')<$pos('Reset kata laluan') && !str_contains($ah,'title="Reset kata laluan" class="fm-link'),'V2.355 sidebar Management seperti owner: submenu Staf & HR, tiada kumpulan Saya');
verify(str_contains($ah,'Laporan untung rugi') && str_contains($ah,'Laporan kewangan') && str_contains($ah,'Laporan HR') && str_contains($ah,'Ringkasan kewangan') && $pos('Laporan operasi')<$pos('Laporan untung rugi') && $pos('Laporan untung rugi')<$pos('Laporan kewangan') && $pos('Laporan kewangan')<$pos('Laporan HR') && isset(fm_menu_catalog()['l5'],fm_menu_catalog()['f4'],fm_menu_catalog()['f7']) && in_array('admin',fm_menu_catalog()['f3'][2],true) && empty(fm_menu_catalog()['l6'][4]),'V2.356 sidebar Management: semua laporan seperti owner');
verify(!in_array('staff',fm_menu_catalog()['c'][2],true) && in_array('counter',fm_menu_catalog()['c'][2],true) && !isset($s['customers']) && isset($k['customers']) && isset($a['customers']),'menu Pelanggan: kaunter dan admin sahaja, staf biasa tidak');
verify(isset(fm_menu_catalog()['g'],fm_menu_catalog()['h'],fm_menu_catalog()['p'],fm_menu_catalog()['n']) && fm_menu_catalog()['g'][2]===['admin'] && fm_menu_catalog()['g3'][2]===['admin'] && empty(fm_menu_catalog()['g3'][4]) && empty(fm_menu_catalog()['xgaji'][4]) && empty(fm_menu_catalog()['xlulus'][4]) && fm_menu_catalog()['xpapan'][1]==='g3' && fm_menu_catalog()['a'][1]==='g' && fm_menu_catalog()['g1'][1]==='g' && in_array('admin',fm_menu_catalog()['p'][2],true) && !in_array('staff',fm_menu_catalog()['p'][2],true) && in_array('staff',fm_menu_catalog()['h'][2],true),'V2.351 katalog menu: Staf & HR (owner + Management), Kedatangan saya, Reset kata laluan, Notifikasi');
verify(fm_menu_child_key('staff','staff.php?view=point')==='g2' && FM_MENU_IDS['attendance']==='h' && FM_MENU_IDS['resetpw']==='p','V2.351 kunci menu Staf & HR');
verify(fm_section('finance',$s,'home')===null && fm_section(['repair'],$s,'home')===null,'forged route denied');
verify(fm_section('repair',$s,'home')==='repair' && fm_section(null,$s,'home')==='home','valid route');
verify(count(fm_staff_sections())===7 && fm_section('access',fm_staff_sections(),'access')==='access','staff sections');
$_SESSION=[];ob_start();fm_shell_start(['username'=>'<script>','role'=>'staff'],'home','Dashboard');fm_shell_end();$html=ob_get_clean();
verify(str_contains($html,'&lt;script&gt;') && !str_contains($html,'<script>'),'escaped username');
verify(!str_contains($html,'staff.php') && !str_contains($html,'module=finance') && str_contains($html,'logout.php') && str_contains($html,'advance.php'),'rendered sidebar scope and logout');
verify(fm_dashboard_blocks($s)===['avg_receipt','repair_open','chart','activity','sources','tx'],'staff dashboard blocks restricted');
verify(in_array('earning',fm_dashboard_blocks($a),true) && in_array('branches',fm_dashboard_blocks($a),true),'admin dashboard blocks follow menu (Kewangan like owner)');
verify(count(fm_dashboard_blocks($o))===9 && fm_dashboard_blocks([])===['activity'],'owner and empty role blocks');
ob_start();fm_dashboard_home(['username'=>'<b>x','role'=>'staff'],$s);$home=ob_get_clean();
verify(str_contains($home,'&lt;b&gt;x') && !str_contains($home,'Pendapatan bulan ini') && !str_contains($home,'Hasil bulan ini') && str_contains($home,'Transaksi terkini') && str_contains($home,'data contoh'),'dashboard home escaped, scoped and labelled as sample');
verify(!preg_match('/\sstyle=/',$home),'no inline styles (CSP style-src self)');

$owner=['username'=>'owner','role'=>'owner','active'=>1];
$staff=['username'=>'staff','role'=>'staff','active'=>1,'branch_id'=>2];
$admin=['username'=>'admin','role'=>'admin','active'=>1,'branch_id'=>2];
verify(array_keys(fm_inventory_navigation($owner))===['stock','purchases','stock_history','transfers','rosak','suppliers'],'owner inventory submenu order with matrix hidden');
verify(array_keys(fm_inventory_navigation($staff))===['stock','purchases','stock_history','transfers','rosak'] && array_keys(fm_inventory_navigation($admin))===['stock','purchases','stock_history','transfers','rosak','suppliers'],'staff has no expenses; Management: expenses under Kewangan, Supplier in Inventori; no matrix');
verify(fm_inventory_navigation(array_replace($staff,['active'=>0]))===[] && fm_inventory_navigation(['role'=>'unknown','active'=>1])===[],'inactive and unknown inventory submenu denied');
foreach([$owner,$staff,$admin] as $actor){
    ob_start();fm_shell_start($actor,'inventory','Inventori / Tambah Stok','purchases');fm_shell_end();$out=ob_get_clean();
    verify(str_contains($out,'<details class="fm-inventory-menu" open>') && str_contains($out,'<summary title="Inventori" class="fm-link is-parent">') && str_contains($out,'class="fm-inventory-subnav"') && str_contains($out,'href="inventory.php?view=purchase_new" class="fm-link fm-sub is-active" aria-current="page"') && substr_count($out,'aria-current="page"')===1,'inventory submenu selected for '.$actor['role']);
    verify(!str_contains($out,'href="inventory.php?view=matrix"'),'matrix sidebar hidden for '.$actor['role']);
}
ob_start();fm_shell_start($owner,'staff','Staf & HR');fm_shell_end();$out=ob_get_clean();
verify(str_contains($out,'<details class="fm-inventory-menu" open><summary title="Staf &amp; HR" class="fm-link is-parent">') && str_contains($out,'href="advance.php" class="fm-link fm-sub"') && str_contains($out,'href="staff.php" class="fm-link fm-sub is-active"'),'Staf & HR collapsible submenu with Advance');
ob_start();fm_shell_start($owner,'repair_paid','Repair');fm_shell_end();$out=ob_get_clean();
verify(str_contains($out,'<summary title="Repair" class="fm-link is-parent">') && str_contains($out,'href="repair.php?view=paid" class="fm-link fm-sub is-active"') && substr_count($out,'<details class="fm-inventory-menu"')===5 && str_contains($out,'Laporan operasi'),'Repair collapsible submenu');
ob_start();fm_shell_start($owner,'inventory','Pembelian & Belanja','expenses');fm_shell_end();$out=ob_get_clean();
verify(str_contains($out,'<summary title="Kewangan" class="fm-link is-parent">') && str_contains($out,'href="inventory.php?view=expense_new" class="fm-link fm-sub is-active"') && substr_count($out,'inventory.php?view=expense_new')===1,'Pembelian & Belanja under Kewangan for owner');
ob_start();fm_shell_start($owner,'inventory','Payment Voucher','pv');fm_shell_end();$out=ob_get_clean();
verify(str_contains($out,'href="inventory.php?view=expense_unpaid"') && str_contains($out,'href="inventory.php?view=pv_list" class="fm-link fm-sub is-active"'),'Belum bayar + Payment Voucher under Kewangan for owner');
ob_start();fm_shell_start($staff,'home','Dashboard');fm_shell_end();$out=ob_get_clean();
verify(!str_contains($out,'<details class="fm-inventory-menu" open>') && str_contains($out,'href="advance.php" title="Advance &amp; pinjaman" class="fm-link"'),'closed on other pages; staff Advance standalone');
verify(preg_match('/(?<![-\\w])style="/',file_get_contents(dirname(__DIR__).'/private/layout.php'))===0,'layout.php has no inline style (blocked by CSP)');
ob_start();fm_shell_start($staff,'notif','Notifikasi');fm_shell_end();$out=ob_get_clean();
verify(str_contains($out,'href="dashboard.php?module=notif"') && str_contains($out,'fm-nf-link is-active') && !str_contains($out,'fm-nf-n"'),'Notifikasi sidebar link, active on its page, no badge without DB');
verify(FmNotify::kinds($owner,['repair','inventory'])===['ot','stuck','pickup','low'] && FmNotify::kinds($admin,['repair','inventory'])===['ot','stuck','pickup','low'] && FmNotify::kinds($staff,['repair','inventory','pos'])===['stuck','pickup','low'] && FmNotify::kinds($staff,['pos'])===[] && !in_array('ot',FmNotify::kinds(['role'=>'staff','active'=>1],['repair']),true),'notification kinds by role and menu: OT owner and Management');
$nfSrc=file_get_contents(dirname(__DIR__).'/private/layout.php');$nfSrc=substr($nfSrc,strpos($nfSrc,'final class FmNotify'));
verify(!preg_match('/(?<![\\w:>])fe\\(/',$nfSrc),'FmNotify does not use fe() (dashboard.php does not load repair-pages.php)');
verify(FmNotify::key($owner)==='nf:o' && FmNotify::key($staff)==='nf:s2' && FmNotify::key($admin)==='nf:a2' && strlen(FmNotify::key(['role'=>'admin','branch_id'=>999999]))<=40,'notification cache keys per scope');
verify(!str_contains(file_get_contents(dirname(__DIR__).'/public/inventory.php'),'class="fm-rtabs" aria-label="Inventori"'),'old inventory horizontal tabs removed');

verify(fm_can($owner,'inventory.matrix') && !fm_can($staff,'inventory.matrix') && !fm_can($admin,'inventory.matrix'),'matrix backend permission retained');
verify(str_contains(file_get_contents(dirname(__DIR__).'/public/inventory.php'),"\$view === 'matrix'" ) || str_contains(file_get_contents(dirname(__DIR__).'/public/inventory.php'),"\$view==='matrix'"),'matrix route retained');

ob_start();fm_shell_start($owner,'home','Dashboard');fm_shell_end();$closed=ob_get_clean();
verify(str_contains($closed,'<details class="fm-inventory-menu"><summary title="Inventori" class="fm-link">') && !str_contains($closed,'<details class="fm-inventory-menu" open>'),'inventory submenu collapsed outside inventory');
verify(str_contains($closed,'class="fm-inventory-arrow" aria-hidden="true"'),'inventory toggle uses native details with arrow');

// Kepala resit: data dari DB (disuntik; ujian ini tanpa DB)
$hk=fm_receipt_header_html(9,'Kubang Kerian',['reg_no'=>'KT0390761-K','address'=>'Lot <1490>, Kubang Kerian','phone'=>'0111 9300 600']);
verify(str_contains($hk,'FIX MOBILE SALE &amp; SERVICE') && str_contains($hk,'Reg No : KT0390761-K') && str_contains($hk,'Cawangan : Kubang Kerian') && str_contains($hk,'<span class="fm-pr-addr">Lot &lt;1490&gt;, Kubang Kerian</span>') && str_contains($hk,'<span class="fm-pr-tel">0111 9300 600</span>'),'receipt header with branch address (escaped)');
$hs=fm_receipt_header_html(1,'Stor Utama',['reg_no'=>'KT0390761-K','address'=>'','phone'=>'']);
verify(str_contains($hs,'Reg No : KT0390761-K') && !str_contains($hs,'fm-pr-addr') && !str_contains($hs,'fm-pr-tel'),'Stor Utama header has no address');
