<?php
declare(strict_types=1);

// Ujian ringkas tanpa kebergantungan: php tests/run.php
use FixMobile\{Auth, Config, RateLimiter, RepairService};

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


// ---------- Repair ----------
$db = makeDb();
$db->exec('CREATE TABLE branches (id INTEGER PRIMARY KEY, name TEXT NOT NULL, is_active INTEGER NOT NULL DEFAULT 1)');
$db->exec('CREATE TABLE repairs (id INTEGER PRIMARY KEY, ticket_no TEXT UNIQUE, branch_id INTEGER NOT NULL, customer_name TEXT NOT NULL, customer_phone TEXT NOT NULL, device_brand TEXT NOT NULL, device_model TEXT NOT NULL, serial_imei TEXT, issue TEXT NOT NULL, estimate_sen INTEGER NOT NULL DEFAULT 0, deposit_sen INTEGER NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT "received", created_by INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$db->exec('CREATE TABLE repair_status_history (id INTEGER PRIMARY KEY, repair_id INTEGER NOT NULL, from_status TEXT, to_status TEXT NOT NULL, note TEXT, changed_by INTEGER NOT NULL, changed_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$db->exec("INSERT INTO branches (id, name) VALUES (1, 'Cawangan A'), (2, 'Cawangan B')");
$db->exec("INSERT INTO users (id, username, password_hash, role, branch_id) VALUES (10, 'staffa', 'x', 'staff', 1), (11, 'staffb', 'x', 'staff', 2), (12, 'tiada', 'x', 'staff', NULL)");
$admin = ['id' => 1, 'role' => 'admin', 'branch_id' => null];
$a = ['id' => 10, 'role' => 'staff', 'branch_id' => 1];
$b = ['id' => 11, 'role' => 'staff', 'branch_id' => 2];
$none = ['id' => 12, 'role' => 'staff', 'branch_id' => null];
$svc = new RepairService($db);
$valid = ['customer_name' => 'Ahmad', 'customer_phone' => '012-345 6789', 'device_brand' => 'Samsung', 'device_model' => 'A54', 'serial_imei' => '356789012345678', 'issue' => 'Skrin pecah', 'estimate' => '350', 'deposit' => '50.50', 'branch_id' => '2'];

check('parseMoney', RepairService::parseMoney('150.5') === 15050 && RepairService::parseMoney('1,200.99') === 120099 && RepairService::parseMoney('-5') === null && RepairService::parseMoney('1.234') === null);
$r = $svc->create($a, $valid);
check('staff cipta tiket', $r['ok'] === true);
$idA = $r['id'];
$t = $svc->find($a, $idA);
check('staff tidak boleh pilih cawangan lain', (int) $t['branch_id'] === 1);
check('nombor tiket dijana', (bool) preg_match('/^R\d{2}-0+' . $idA . '$/', (string) $t['ticket_no']));
check('wang disimpan dalam sen', (int) $t['estimate_sen'] === 35000 && (int) $t['deposit_sen'] === 5050);
check('telefon dinormalkan', $t['customer_phone'] === '0123456789');
check('sejarah awal direkod', count($svc->history($idA)) === 1);
$r = $svc->create($admin, $valid);
check('admin cipta di cawangan dipilih', $r['ok'] && (int) $svc->find($admin, $r['id'])['branch_id'] === 2);
$idB = $r['id'];
check('pengguna tanpa cawangan tidak boleh cipta', $svc->create($none, $valid)['ok'] === false);
$bad = $svc->create($a, ['customer_phone' => 'abc', 'estimate' => '10', 'deposit' => '20']);
check('validasi ralat', !$bad['ok'] && isset($bad['errors']['customer_name'], $bad['errors']['customer_phone'], $bad['errors']['deposit'], $bad['errors']['issue']));

check('skop: staff A tidak nampak tiket B', $svc->find($a, $idB) === null && count($svc->list($a)) === 1);
check('skop: staff B nampak tiket B sahaja', $svc->find($b, $idA) === null && count($svc->list($b)) === 1);
check('skop: admin nampak semua', count($svc->list($admin)) === 2);
check('skop: tanpa cawangan nampak kosong', $svc->list($none) === []);
check('carian', count($svc->list($admin, null, 'Ahmad')) === 2 && $svc->list($admin, null, '%') === []);
check('tapis status', count($svc->list($admin, 'received')) === 2 && $svc->list($admin, 'ready') === []);

check('staff lain tidak boleh tukar status (IDOR)', $svc->changeStatus($b, $idA, 'diagnosing')['ok'] === false && $svc->find($a, $idA)['status'] === 'received');
check('lompat status ditolak', $svc->changeStatus($a, $idA, 'collected')['ok'] === false);
check('status sah diterima', $svc->changeStatus($a, $idA, 'diagnosing')['ok'] && $svc->changeStatus($a, $idA, 'repairing')['ok'] && $svc->changeStatus($a, $idA, 'ready', 'Siap')['ok']);
check('batal perlu sebab', $svc->changeStatus($a, $idB, 'cancelled')['ok'] === false);
check('batal dengan sebab', $svc->changeStatus($admin, $idB, 'cancelled', 'Pelanggan tarik balik')['ok']);
check('status muktamad tidak boleh diubah', $svc->changeStatus($admin, $idB, 'received')['ok'] === false && RepairService::nextStatuses('cancelled') === []);
check('sejarah lengkap', count($svc->history($idA)) === 4);

echo $failures === 0 ? "Semua lulus\n" : "{$failures} gagal\n";
exit($failures === 0 ? 0 : 1);
