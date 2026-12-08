<?php
declare(strict_types=1);

// Data REKAAN untuk server ujian sahaja. Menolak untuk berjalan kecuali APP_ENV=test
// dan DB yang dibenarkan. Tidak menulis apa-apa jika data sudah wujud.
use FixMobile\{Auth, Config, Database, PartService, RepairService};

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/src/bootstrap.php';

$config = Config::load(dirname(__DIR__) . '/.env');
if ($config->get('APP_ENV', '') !== 'test') {
    fwrite(STDERR, "APP_ENV mesti 'test'. Dihentikan.\n");
    exit(1);
}
$db = Database::connect($config);
if ((int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
    echo "Data ujian sudah ada. Tiada perubahan.\n";
    exit(0);
}

const TEST_PASSWORD = 'Ujian-FixMobile-2026';

$db->exec("INSERT INTO branches (name) VALUES ('Cawangan Ujian A'), ('Cawangan Ujian B')");
$ins = $db->prepare('INSERT INTO users (username, password_hash, role, branch_id) VALUES (?, ?, ?, ?)');
foreach ([['admin', 'admin', null], ['pengurus', 'manager', 1], ['staf', 'staff', 1], ['stafb', 'staff', 2]] as [$u, $role, $branch]) {
    $ins->execute([$u, Auth::hashPassword(TEST_PASSWORD), $role, $branch]);
}
$ids = $db->query('SELECT username, id, role, branch_id FROM users')->fetchAll(PDO::FETCH_UNIQUE);
$user = static fn (string $u): array => ['id' => (int) $ids[$u]['id'], 'role' => $ids[$u]['role'], 'branch_id' => $ids[$u]['branch_id']];

$parts = new PartService($db);
$admin = $user('admin');
foreach ([
    ['1', 'LCD-A54', 'LCD Samsung A54', '120', '220', '5'],
    ['1', 'BAT-IP13', 'Bateri iPhone 13', '60', '120', '3'],
    ['1', 'PORT-USBC', 'Port cas USB-C', '8', '35', '10'],
    ['2', 'LCD-RN12', 'LCD Redmi Note 12', '90', '180', '2'],
] as [$b, $sku, $name, $cost, $price, $qty]) {
    $parts->create($admin, compact('sku', 'name', 'cost', 'price', 'qty') + ['branch_id' => $b]);
}

$repairs = new RepairService($db);
$staf = $user('staf');
$r1 = $repairs->create($staf, ['customer_name' => 'Pelanggan Ujian 1', 'customer_phone' => '0100000001', 'device_brand' => 'Samsung', 'device_model' => 'Galaxy A54', 'issue' => 'Skrin pecah', 'estimate' => '300', 'deposit' => '50', 'deposit_method' => 'cash'])['id'];
$repairs->changeStatus($staf, $r1, 'diagnosing');
$repairs->addPart($staf, $r1, 1, 1);
$repairs->setLabour($staf, $r1, '60');
$repairs->changeStatus($staf, $r1, 'repairing');
$repairs->create($staf, ['customer_name' => 'Pelanggan Ujian 2', 'customer_phone' => '0100000002', 'device_brand' => 'Apple', 'device_model' => 'iPhone 13', 'issue' => 'Bateri cepat habis', 'estimate' => '150']);
$repairs->create($user('stafb'), ['customer_name' => 'Pelanggan Ujian 3', 'customer_phone' => '0100000003', 'device_brand' => 'Xiaomi', 'device_model' => 'Redmi Note 12', 'issue' => 'Tidak boleh cas', 'estimate' => '80']);

echo "Data ujian dicipta. Log masuk: admin / pengurus / staf / stafb, kata laluan: " . TEST_PASSWORD . "\n";
