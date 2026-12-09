<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/staff.php';
function check(bool $condition,string $name):void {if (!$condition) throw new RuntimeException($name);echo "PASS $name\n";}
function rejects(callable $fn,string $type):bool {try {$fn();return false;}catch(Throwable $ex){return $ex instanceof $type;}}
$owner=['role'=>'owner','active'=>1]; $staff=['role'=>'staff','active'=>1];
check(can_manage_staff($owner),'owner allowed');
check(!can_manage_staff($staff)&&!can_manage_staff(['role'=>'admin','active'=>1])&&!can_manage_staff(['role'=>'owner','active'=>0]),'nonowner and inactive denied');
check(staff_username('Staff.Demo')==='staff.demo','normalized staff ID');
check(rejects(fn()=>staff_username("a' OR 1=1"),InvalidArgumentException::class)&&rejects(fn()=>staff_username([]),InvalidArgumentException::class),'invalid ID rejected');
$p=bin2hex(random_bytes(16)); $hash=staff_hash($p,$p);
check(password_verify($p,$hash)&&$hash!==$p,'staff password hashed');
check(rejects(fn()=>staff_hash('short','short'),InvalidArgumentException::class)&&rejects(fn()=>staff_hash($p,'different'),InvalidArgumentException::class),'invalid password rejected');
class TestPDO extends PDO { public function __construct(){} }
$pdo=new TestPDO();
check(rejects(fn()=>staff_manage($pdo,$staff,['action'=>'create']),DomainException::class),'staff cannot create accounts');
check(rejects(fn()=>staff_list($pdo,$staff),DomainException::class),'staff cannot list accounts');
check(rejects(fn()=>staff_manage($pdo,$owner,['username'=>'staff.demo','action'=>'owner']),InvalidArgumentException::class),'invalid action rejected');
