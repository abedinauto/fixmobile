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
$eleven = 'abcdefghijk'; $twelve = 'abcdefghijkl'; $seven = 'abcdefg'; $eight = 'abcdefgh';
check(password_verify($eight, staff_hash($eight, $eight)), '8 character staff password accepted');
check(rejects(fn()=>staff_hash($seven,$seven),InvalidArgumentException::class) && rejects(fn()=>staff_hash('1234567','1234567'),InvalidArgumentException::class), 'short staff password rejected');
check(testing_password_valid($eight,'staff') && !testing_password_valid($seven,'staff'), '8 character minimum for staff');
check(testing_password_valid($twelve,'owner') && testing_password_valid($twelve,'admin') && !testing_password_valid($eleven,'owner') && !testing_password_valid($eleven,'admin') && !testing_password_valid($eight,'admin'), '12 character minimum for owner/admin');
check(!testing_password_valid(str_repeat('é',7),'staff') && testing_password_valid(str_repeat('é',8),'staff'), 'UTF-8 character minimum');
check(testing_password_valid(str_repeat('a',72),'staff') && !testing_password_valid(str_repeat('a',73),'staff') && !testing_password_valid(str_repeat('é',37),'staff'), '72 byte maximum');
check(!testing_password_valid("123456789012\0",'staff') && !testing_password_valid("123456789012\xff",'staff') && !testing_password_valid([], 'staff') && !testing_password_valid($twelve,'unknown'), 'malformed input rejected');
class TestPDO extends PDO { public function __construct(){} }
$pdo=new TestPDO();
check(rejects(fn()=>staff_manage($pdo,$staff,['action'=>'create']),DomainException::class),'staff cannot create accounts');
check(rejects(fn()=>staff_list($pdo,$staff),DomainException::class),'staff cannot list accounts');
check(rejects(fn()=>staff_manage($pdo,$owner,['username'=>'staff.demo','action'=>'owner']),InvalidArgumentException::class),'invalid action rejected');
