<?php
declare(strict_types=1);
require dirname(__DIR__).'/private/auth.php';
function verify(bool $v,string $name):void {if(!$v)throw new RuntimeException($name);echo "PASS $name\n";}
$o=fm_navigation('owner');$a=fm_navigation('admin');$s=fm_navigation('staff');
verify(count($o)===10 && $o['advance'][1]==='Pengurusan' && array_search('advance',array_keys($o))===array_search('staff',array_keys($o))+1 && isset($o['advance'][2]) && !isset($a['advance'][2]) && isset($o['staff'],$o['finance'],$o['settings']),'owner navigation');
verify(count($a)===7 && $a['advance'][1]==='Saya' && !isset($a['staff'],$a['finance'],$a['settings']) && $a['reports'][0]==='Laporan operasi','admin navigation');
verify(array_keys($s)===['repair','pos','inventory','advance'],'staff navigation restricted');
verify(fm_navigation('unknown')===[],'unknown role');
verify(fm_section('finance',$s,'home')===null && fm_section(['repair'],$s,'home')===null,'forged route denied');
verify(fm_section('repair',$s,'home')==='repair' && fm_section(null,$s,'home')==='home','valid route');
verify(count(fm_staff_sections())===7 && fm_section('access',fm_staff_sections(),'access')==='access','staff sections');
$_SESSION=[];ob_start();fm_shell_start(['username'=>'<script>','role'=>'staff'],'home','Dashboard');fm_shell_end();$html=ob_get_clean();
verify(str_contains($html,'&lt;script&gt;') && !str_contains($html,'<script>'),'escaped username');
verify(!str_contains($html,'staff.php') && !str_contains($html,'module=finance') && str_contains($html,'logout.php') && str_contains($html,'advance.php'),'rendered sidebar scope and logout');
verify(fm_dashboard_blocks($s)===['avg_receipt','repair_open','chart','activity','sources','tx'],'staff dashboard blocks restricted');
verify(!in_array('earning',fm_dashboard_blocks($a),true) && !in_array('revenue_month',fm_dashboard_blocks($a),true) && in_array('branches',fm_dashboard_blocks($a),true),'admin has no finance blocks');
verify(count(fm_dashboard_blocks($o))===9 && fm_dashboard_blocks([])===['activity'],'owner and empty role blocks');
ob_start();fm_dashboard_home(['username'=>'<b>x','role'=>'staff'],$s);$home=ob_get_clean();
verify(str_contains($home,'&lt;b&gt;x') && !str_contains($home,'Pendapatan bulan ini') && !str_contains($home,'Hasil bulan ini') && str_contains($home,'Transaksi terkini') && str_contains($home,'data contoh'),'dashboard home escaped, scoped and labelled as sample');
verify(!preg_match('/\sstyle=/',$home),'no inline styles (CSP style-src self)');
