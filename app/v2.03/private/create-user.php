<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/staff.php';
if ($argc !== 3 || !preg_match('/^[a-zA-Z0-9_.-]{3,64}$/D', $argv[1]) || !in_array($argv[2], FM_ROLES, true)) { fwrite(STDERR, "Usage: create-user.php <testing-id> <owner|admin|staff> (password via stdin)\n"); exit(2); }
$password = rtrim((string)fgets(STDIN), "\r\n");
if (!testing_password_valid($password, $argv[2])) { fwrite(STDERR, "Use at least " . ($argv[2] === 'staff' ? 8 : 12) . " characters, max 72 bytes, unique to testing.\n"); exit(2); }
try { $q = db()->prepare('INSERT INTO fm_v2_users (username,password_hash,role) VALUES (?,?,?)'); $q->execute([strtolower($argv[1]),password_hash($password,PASSWORD_DEFAULT),$argv[2]]); echo "Testing account created.\n"; }
catch (Throwable $ex) { fwrite(STDERR,"Account not created. Check testing setup or duplicate ID.\n"); exit(1); }
