<?php
declare(strict_types=1);
require dirname(__DIR__).'/private/auth.php';
function verify(bool $v,string $name):void {if(!$v)throw new RuntimeException($name);echo "PASS $name\n";}
$o=fm_navigation('owner');$a=fm_navigation('admin');$s=fm_navigation('staff');
verify(count($o)===9 && isset($o['staff'],$o['finance'],$o['settings']),'owner navigation');
verify(count($a)===6 && !isset($a['staff'],$a['finance'],$a['settings']) && $a['reports'][0]==='Laporan operasi','admin navigation');
verify(array_keys($s)===['repair','pos','inventory'],'staff navigation restricted');
verify(fm_navigation('unknown')===[],'unknown role');
verify(fm_section('finance',$s,'home')===null && fm_section(['repair'],$s,'home')===null,'forged route denied');
verify(fm_section('repair',$s,'home')==='repair' && fm_section(null,$s,'home')==='home','valid route');
verify(count(fm_staff_sections())===7 && fm_section('access',fm_staff_sections(),'access')==='access','staff sections');
$_SESSION=[];ob_start();fm_shell_start(['username'=>'<script>','role'=>'staff'],'home','Dashboard');fm_shell_end();$html=ob_get_clean();
verify(str_contains($html,'&lt;script&gt;') && !str_contains($html,'<script>'),'escaped username');
verify(!str_contains($html,'staff.php') && !str_contains($html,'module=finance') && str_contains($html,'logout.php'),'rendered sidebar scope and logout');
verify(array_keys(fm_dashboard_stats($s))===['repair','pos','inventory'] && !isset(fm_dashboard_stats($a)['finance']) && isset(fm_dashboard_stats($o)['finance']),'dashboard stats follow role');
verify(array_keys(fm_dashboard_actions($s))===['repair','pos'] && isset(fm_dashboard_actions($o)['staff']) && !isset(fm_dashboard_actions($a)['staff']),'dashboard actions follow role');
ob_start();fm_dashboard_home(['username'=>'<b>x','role'=>'staff'],$s);$home=ob_get_clean();
verify(str_contains($home,'&lt;b&gt;x') && !str_contains($home,'staff.php') && !str_contains($home,'module=finance') && str_contains($home,'module=repair'),'dashboard home escaped and scoped');
