<?php
declare(strict_types=1);

// Ujian ringkas tanpa kebergantungan: php tests/run.php
use FixMobile\{Auth, Config, Forbidden, PartService, Permissions, RateLimiter, RepairService};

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
    $db->exec(file_get_contents(__DIR__ . '/schema_sqlite.sql'));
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
$db->exec("INSERT INTO branches (id, name) VALUES (1, 'Cawangan A'), (2, 'Cawangan B')");
$db->exec("INSERT INTO users (id, username, password_hash, role, branch_id) VALUES (10, 'staffa', 'x', 'staff', 1), (11, 'staffb', 'x', 'staff', 2), (12, 'tiada', 'x', 'staff', NULL), (13, 'mgra', 'x', 'manager', 1), (14, 'pelik', 'x', 'unknown', 1)");
$admin = ['id' => 1, 'role' => 'admin', 'branch_id' => null];
$a = ['id' => 10, 'role' => 'staff', 'branch_id' => 1];
$b = ['id' => 11, 'role' => 'staff', 'branch_id' => 2];
$none = ['id' => 12, 'role' => 'staff', 'branch_id' => null];
$mgr = ['id' => 13, 'role' => 'manager', 'branch_id' => 1];
$weird = ['id' => 14, 'role' => 'unknown', 'branch_id' => 1];
$svc = new RepairService($db);
$psvc = new PartService($db);
$forbidden = static function (callable $fn): bool {
    try { $fn(); return false; } catch (Forbidden) { return true; }
};
$valid = ['customer_name' => 'Ahmad', 'customer_phone' => '012-345 6789', 'device_brand' => 'Samsung', 'device_model' => 'A54', 'serial_imei' => '356789012345678', 'issue' => 'Skrin pecah', 'estimate' => '350', 'deposit' => '50.50', 'deposit_method' => 'cash', 'branch_id' => '2'];

// Kebenaran
check('peranan tidak dikenali: tiada kebenaran', !Permissions::can($weird, 'repair.view') && $forbidden(fn () => $svc->list($weird)));
check('staff tidak boleh batal / refund / urus stok', !Permissions::can($a, 'repair.cancel') && !Permissions::can($a, 'payment.refund') && !Permissions::can($a, 'parts.manage'));
check('manager boleh batal / refund / urus stok', Permissions::can($mgr, 'repair.cancel') && Permissions::can($mgr, 'payment.refund') && Permissions::can($mgr, 'parts.manage'));

check('parseMoney', RepairService::parseMoney('150.5') === 15050 && RepairService::parseMoney('1,200.99') === 120099 && RepairService::parseMoney('-5') === null && RepairService::parseMoney('1.234') === null);
$r = $svc->create($a, $valid);
check('staff cipta tiket', $r['ok'] === true);
$idA = $r['id'];
$t = $svc->find($a, $idA);
check('staff tidak boleh pilih cawangan lain', (int) $t['branch_id'] === 1);
check('nombor tiket dijana', (bool) preg_match('/^R\d{2}-0+' . $idA . '$/', (string) $t['ticket_no']));
check('telefon dinormalkan', $t['customer_phone'] === '0123456789');
check('deposit direkod sebagai bayaran', count($svc->payments($idA)) === 1 && $svc->summary($idA)['paid_sen'] === 5050);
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

// Stok alat ganti
check('staff tidak boleh tambah alat ganti', $forbidden(fn () => $psvc->create($a, ['sku' => 'X1', 'name' => 'X'])));
$p1 = $psvc->create($mgr, ['sku' => 'lcd-a54', 'name' => 'LCD A54', 'cost' => '120', 'price' => '200', 'qty' => '3']);
check('manager tambah alat ganti', $p1['ok'] === true);
$p2 = $psvc->create($admin, ['sku' => 'BAT-B', 'name' => 'Bateri B', 'price' => '80', 'qty' => '5', 'branch_id' => '2']);
check('SKU pendua ditolak', $psvc->create($mgr, ['sku' => 'LCD-A54', 'name' => 'x'])['ok'] === false);
check('skop stok: staff A nampak stok A sahaja', count($psvc->list($a)) === 1 && count($psvc->list($admin)) === 2);
check('alat ganti cawangan lain ditolak', $svc->addPart($a, $idA, $p2['id'], 1)['ok'] === false);
check('tambah alat ganti ke tiket', $svc->addPart($a, $idA, $p1['id'], 2)['ok']);
$qty = static fn (int $id): int => (int) $db->query("SELECT qty FROM parts WHERE id = {$id}")->fetchColumn();
check('stok ditolak', $qty($p1['id']) === 1);
check('stok tidak cukup ditolak', $svc->addPart($a, $idA, $p1['id'], 2)['ok'] === false && $qty($p1['id']) === 1);
check('jumlah alat ganti', $svc->summary($idA)['parts_sen'] === 40000);
$rpId = (int) $svc->parts($idA)[0]['id'];
check('staff lain tidak boleh buang alat ganti (IDOR)', $svc->removePart($b, $idA, $rpId)['ok'] === false && $qty($p1['id']) === 1);
check('pelarasan tolak perlu sebab', $psvc->adjust($mgr, $p1['id'], -1, '')['ok'] === false);
check('pelarasan tidak boleh negatif', $psvc->adjust($mgr, $p1['id'], -5, 'rosak')['ok'] === false);
check('stok masuk', $psvc->adjust($mgr, $p1['id'], 4, '')['ok'] && $qty($p1['id']) === 5);
check('manager A tidak boleh laras stok B', $psvc->adjust($mgr, $p2['id'], 1, '')['ok'] === false);

// Caj dan bayaran
check('caj upah', $svc->setLabour($a, $idA, '50')['ok'] && $svc->summary($idA)['total_sen'] === 45000);
check('baki dikira', $svc->summary($idA)['balance_sen'] === 45000 - 5050);
check('bayaran melebihi baki ditolak', $svc->addPayment($a, $idA, 'payment', 'cash', '500')['ok'] === false);
check('kaedah tidak sah ditolak', $svc->addPayment($a, $idA, 'payment', 'bitcoin', '10')['ok'] === false);
check('staff tidak boleh refund', $forbidden(fn () => $svc->addPayment($a, $idA, 'refund', 'cash', '10', '', 'x')));
check('staff lain tidak boleh bayar (IDOR)', $svc->addPayment($b, $idA, 'payment', 'cash', '10')['ok'] === false);

// Status
check('staff lain tidak boleh tukar status (IDOR)', $svc->changeStatus($b, $idA, 'diagnosing')['ok'] === false);
check('lompat status ditolak', $svc->changeStatus($a, $idA, 'collected')['ok'] === false);
check('status sah diterima', $svc->changeStatus($a, $idA, 'diagnosing')['ok'] && $svc->changeStatus($a, $idA, 'repairing')['ok'] && $svc->changeStatus($a, $idA, 'ready', 'Siap')['ok']);
check('tidak boleh ambil jika ada baki', $svc->changeStatus($a, $idA, 'collected')['ok'] === false);
check('bayar baki', $svc->addPayment($a, $idA, 'payment', 'ewallet', '399.50', 'TNG123')['ok'] && $svc->summary($idA)['balance_sen'] === 0);
check('ambil selepas jelas', $svc->changeStatus($a, $idA, 'collected')['ok']);
check('tiket ditutup: tiada perubahan alat ganti / upah', $svc->addPart($a, $idA, $p1['id'], 1)['ok'] === false && $svc->setLabour($a, $idA, '1')['ok'] === false);

check('staff tidak boleh batal', $forbidden(fn () => $svc->changeStatus($b, $idB, 'cancelled', 'x')));
$idC = $svc->create($a, $valid)['id'];
$svc->addPart($a, $idC, $p1['id'], 2);
check('batal perlu sebab', $svc->changeStatus($mgr, $idC, 'cancelled')['ok'] === false);
check('batal pulangkan stok', $svc->changeStatus($mgr, $idC, 'cancelled', 'Pelanggan tarik balik')['ok'] && $qty($p1['id']) === 5 && $svc->parts($idC) === []);
check('baki negatif selepas batal (perlu refund)', $svc->summary($idC)['balance_sen'] === -5050);
check('tiada bayaran pada tiket batal', $svc->addPayment($a, $idC, 'payment', 'cash', '1')['ok'] === false);
check('refund perlu sebab', $svc->addPayment($mgr, $idC, 'refund', 'cash', '50.50')['ok'] === false);
check('refund melebihi dibayar ditolak', $svc->addPayment($mgr, $idC, 'refund', 'cash', '60', '', 'x')['ok'] === false);
check('manager refund', $svc->addPayment($mgr, $idC, 'refund', 'cash', '50.50', '', 'Batal')['ok'] && $svc->summary($idC)['balance_sen'] === 0);
check('status muktamad tidak boleh diubah', $svc->changeStatus($admin, $idC, 'received')['ok'] === false);
check('pergerakan stok direkod', (int) $db->query('SELECT COUNT(*) FROM part_movements')->fetchColumn() === 6);

echo $failures === 0 ? "Semua lulus\n" : "{$failures} gagal\n";
exit($failures === 0 ? 0 : 1);
