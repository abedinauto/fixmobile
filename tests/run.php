<?php
declare(strict_types=1);

// Ujian ringkas tanpa kebergantungan: php tests/run.php
use FixMobile\{Auth, Config, RateLimiter};

require dirname(__DIR__) . '/src/bootstrap.php';

$failures = 0;
function check(string $name, bool $cond): void
{
    global $failures;
    echo ($cond ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $failures += $cond ? 0 : 1;
}

function makeDb(): PDO
{
    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT UNIQUE NOT NULL, password_hash TEXT NOT NULL, role TEXT NOT NULL DEFAULT "staff", branch_id INTEGER, is_active INTEGER NOT NULL DEFAULT 1, session_version INTEGER NOT NULL DEFAULT 1, last_login_at TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $db->exec('CREATE TABLE login_attempts (id INTEGER PRIMARY KEY, username TEXT NOT NULL, ip TEXT NOT NULL, success INTEGER NOT NULL, attempted_at INTEGER NOT NULL)');
    $db->prepare('INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?)')->execute(['ali', Auth::hashPassword('betul-panjang-123'), 'admin']);
    $db->prepare('INSERT INTO users (username, password_hash, is_active) VALUES (?, ?, 0)')->execute(['nonaktif', Auth::hashPassword('betul-panjang-123')]);
    return $db;
}

$now = 1_000_000;
$clock = static function () use (&$now): int { return $now; };

$db = makeDb();
$auth = new Auth($db, new RateLimiter($db, 5, 900, $clock));

$r = $auth->attempt('ali', 'betul-panjang-123', '10.0.0.1');
check('login betul berjaya', $r['ok'] === true && !isset($r['user']['password_hash']));
check('nama pengguna tidak peka huruf', $auth->attempt('  ALI ', 'betul-panjang-123', '10.0.0.1')['ok']);
check('kata laluan salah ditolak dengan mesej generik', $auth->attempt('ali', 'salah', '10.0.0.1') === ['ok' => false, 'error' => Auth::GENERIC_ERROR]);
check('pengguna tiada: mesej sama', $auth->attempt('tiada', 'apa-apa', '10.0.0.1') === ['ok' => false, 'error' => Auth::GENERIC_ERROR]);
check('akaun nonaktif ditolak', !$auth->attempt('nonaktif', 'betul-panjang-123', '10.0.0.1')['ok']);
check('kata laluan terlalu panjang ditolak', !$auth->attempt('ali', str_repeat('a', 2000), '10.0.0.1')['ok']);

// Sekatan selepas 5 kegagalan, walaupun kata laluan betul.
$db = makeDb();
$auth = new Auth($db, new RateLimiter($db, 5, 900, $clock));
for ($i = 0; $i < 5; $i++) {
    $auth->attempt('ali', 'salah', '10.0.0.2');
}
$r = $auth->attempt('ali', 'betul-panjang-123', '10.0.0.2');
check('disekat selepas 5 kegagalan', $r === ['ok' => false, 'error' => Auth::BLOCKED_ERROR]);
$now += 901;
check('sekatan tamat selepas tetingkap', $auth->attempt('ali', 'betul-panjang-123', '10.0.0.2')['ok']);

// Sekatan IP (spray nama pengguna berbeza).
$db = makeDb();
$auth = new Auth($db, new RateLimiter($db, 5, 900, $clock));
for ($i = 0; $i < 20; $i++) {
    $auth->attempt("user{$i}", 'salah', '10.0.0.3');
}
check('IP disekat selepas spray', $auth->attempt('ali', 'betul-panjang-123', '10.0.0.3')['error'] === Auth::BLOCKED_ERROR);
check('IP lain tidak terjejas', $auth->attempt('ali', 'betul-panjang-123', '10.0.0.4')['ok']);

// Pembatalan sesi melalui session_version.
check('currentUser sah', $auth->currentUser(1, 1) !== null);
$db->exec('UPDATE users SET session_version = 2 WHERE id = 1');
check('sesi lama dibatalkan', $auth->currentUser(1, 1) === null);

// Config gagal tertutup.
$ok = static function (array $v): bool {
    try { Config::fromArray($v)->assertSafeDatabase(); return true; } catch (RuntimeException) { return false; }
};
check('DB tanpa nama ditolak', !$ok(['DB_DSN' => 'mysql:host=x;dbname=prod']));
check('DB berbeza ditolak', !$ok(['DB_DSN' => 'mysql:host=x;dbname=prod', 'DB_NAME' => 'prod', 'DB_ALLOWED_NAME' => 'fixmobil_ai_test']));
check('DSN tidak sepadan ditolak', !$ok(['DB_DSN' => 'mysql:host=x;dbname=prod', 'DB_NAME' => 'fixmobil_ai_test', 'DB_ALLOWED_NAME' => 'fixmobil_ai_test']));
check('DB ujian diterima', $ok(['DB_DSN' => 'mysql:host=x;dbname=fixmobil_ai_test;charset=utf8mb4', 'DB_NAME' => 'fixmobil_ai_test', 'DB_ALLOWED_NAME' => 'fixmobil_ai_test']));

echo $failures === 0 ? "Semua lulus\n" : "{$failures} gagal\n";
exit($failures === 0 ? 0 : 1);
