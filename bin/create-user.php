<?php
declare(strict_types=1);

// Guna: php bin/create-user.php <nama_pengguna> [role]
// Kata laluan dibaca dari input tanpa dipaparkan. Tiada akaun lalai.
use FixMobile\{Auth, Config, Database};

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/src/bootstrap.php';

$username = Auth::normalizeUsername($argv[1] ?? '');
$role = $argv[2] ?? 'staff';
if ($username === '' || !preg_match('/^[a-z0-9._-]{3,64}$/', $username)) {
    fwrite(STDERR, "Nama pengguna tidak sah (3-64 aksara: a-z 0-9 . _ -)\n");
    exit(1);
}

fwrite(STDOUT, 'Kata laluan (min 12 aksara): ');
if (DIRECTORY_SEPARATOR === '/') {
    shell_exec('stty -echo');
}
$password = rtrim((string) fgets(STDIN), "\r\n");
if (DIRECTORY_SEPARATOR === '/') {
    shell_exec('stty echo');
}
fwrite(STDOUT, "\n");
if (strlen($password) < 12) {
    fwrite(STDERR, "Kata laluan terlalu pendek.\n");
    exit(1);
}

$db = Database::connect(Config::load(dirname(__DIR__) . '/.env'));
$db->prepare('INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?)')
   ->execute([$username, Auth::hashPassword($password), $role]);
fwrite(STDOUT, "Pengguna '{$username}' dicipta.\n");
