<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/auth.php';
function check(bool $condition, string $name): void { if (!$condition) throw new RuntimeException($name); echo "PASS $name\n"; }
check(e('<script>') === '&lt;script&gt;', 'escape');
check(in_array('Kewangan', role_modules('owner'), true), 'owner scope');
check(in_array('Kewangan', role_modules('admin'), true) && !in_array('Tetapan', role_modules('admin'), true) && !in_array('Staf & HR', role_modules('staff'), true), 'restricted scope');
check(role_modules('unknown') === [], 'unknown role denied');
$_SESSION = []; $token = csrf(); check(strlen($token) === 64 && csrf_ok($token) && !csrf_ok('wrong') && !csrf_ok([]), 'CSRF');
$s=['uid'=>1,'version'=>1,'started'=>1000,'seen'=>1100];
check(session_valid($s, 1200), 'valid session');
check(!session_valid($s, 2900), 'idle expiration');
$s['seen']=29800; check(!session_valid($s,29800), 'absolute expiration');
check(!session_valid(['uid'=>1],1200), 'incomplete session denied');
$password=bin2hex(random_bytes(16)); $hash=password_hash($password,PASSWORD_DEFAULT); check(password_verify($password,$hash) && !password_verify('wrong',$hash), 'password hashing');
try { db(); throw new LogicException('Expected missing config'); } catch (RuntimeException $ex) { check($ex->getMessage()==='Missing private config', 'database fails closed without config'); }
