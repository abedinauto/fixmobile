<?php
declare(strict_types=1);
// V2.340 Log audit: tulis, beza lama/baharu, penyembunyian medan sensitif, carian dan kegagalan senyap. Ujian SQLite dalam memori, tanpa DB sebenar.
require dirname(__DIR__) . '/private/auth.php';
function check(bool $c, string $n): void { if (!$c) throw new RuntimeException($n); echo "PASS $n\n"; }
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec("CREATE TABLE fm_v2_users (id INTEGER PRIMARY KEY, username TEXT, role TEXT, branch_id INT, password_hash TEXT, session_version INT DEFAULT 1, active INT DEFAULT 1)");
$db->exec("CREATE TABLE fm_v2_sales (id INTEGER PRIMARY KEY, sale_no TEXT, customer_name TEXT, total_sen INT, updated_at TEXT)");
$db->exec("CREATE TABLE fm_v2_sale_items (id INTEGER PRIMARY KEY AUTOINCREMENT, sale_id INT, name TEXT, qty INT, unit_price_sen INT)");
$db->exec("CREATE TABLE fm_v2_audit_log (id INTEGER PRIMARY KEY AUTOINCREMENT, at_time TEXT DEFAULT CURRENT_TIMESTAMP, actor_id INT, actor_name TEXT, actor_role TEXT, branch_id INT, module TEXT NOT NULL, action TEXT NOT NULL, ref TEXT NOT NULL DEFAULT '', summary TEXT NOT NULL DEFAULT '', old_json TEXT, new_json TEXT, ip TEXT)");
$db->exec("INSERT INTO fm_v2_users (id, username, role, branch_id, password_hash) VALUES (1,'owner','owner',NULL,'h1'),(2,'ali','staff',3,'h2')");
$db->exec("INSERT INTO fm_v2_sales (id, sale_no, customer_name, total_sen) VALUES (10,'S-10','Ahmad',5000)");
$db->exec("INSERT INTO fm_v2_sale_items (sale_id, name, qty, unit_price_sen) VALUES (10,'Kabel',2,2500)");
$owner = ['id' => 1, 'username' => 'owner', 'role' => 'owner', 'branch_id' => null];

// 1. log() menulis baris dengan pengguna.
FmAudit::log($db, $owner, 'jualan', 'refund', 'Jualan #10', 'Refund penuh');
$r = $db->query('SELECT * FROM fm_v2_audit_log')->fetch();
check($r['actor_id'] === 1 && $r['actor_name'] === 'owner' && $r['module'] === 'jualan' && $r['summary'] === 'Refund penuh', 'log direkod dengan pengguna dan modul');

// 2. nama pengguna dicari bila hanya id diberi.
FmAudit::log($db, ['id' => 2], 'staf', 'x', 'r', 's');
check($db->query("SELECT actor_name || '/' || actor_role FROM fm_v2_audit_log WHERE action = 'x'")->fetchColumn() === 'ali/staff', 'nama dan peranan dicari daripada id');

// 3. begin/done merekod hanya sel yang berubah, dan menyembunyikan medan sensitif.
$job = FmAudit::begin($db, $owner, 'jualan', 'edit_jualan', 'Jualan #10', [['fm_v2_sales', 'id', 10], ['fm_v2_sale_items', 'sale_id', 10], ['fm_v2_users', 'id', 2]]);
$db->exec("UPDATE fm_v2_sales SET customer_name = 'Ali', updated_at = 'x' WHERE id = 10");
$db->exec("UPDATE fm_v2_sale_items SET unit_price_sen = 2000 WHERE sale_id = 10");
$db->exec("INSERT INTO fm_v2_sale_items (sale_id, name, qty, unit_price_sen) VALUES (10,'Cover',1,1000)");
$db->exec("UPDATE fm_v2_users SET password_hash = 'RAHSIA-BARU', session_version = 9 WHERE id = 2");
$job->done('Edit jualan');
$r = $db->query("SELECT * FROM fm_v2_audit_log WHERE action = 'edit_jualan'")->fetch();
$o = json_decode((string) $r['old_json'], true); $n = json_decode((string) $r['new_json'], true);
check($o['fm_v2_sales#10'] === ['customer_name' => 'Ahmad'] && $n['fm_v2_sales#10'] === ['customer_name' => 'Ali'], 'beza lama/baharu hanya lajur berubah (updated_at diabaikan)');
check($o['fm_v2_sale_items#1']['unit_price_sen'] == 2500 && $n['fm_v2_sale_items#1']['unit_price_sen'] == 2000, 'harga item lama dan baharu direkod');
check(isset($n['fm_v2_sale_items#2']) && $n['fm_v2_sale_items#2']['name'] === 'Cover', 'baris baharu direkod');
check(($o['fm_v2_users#2']['password_hash'] ?? '') === '(diubah)' && ($n['fm_v2_users#2']['password_hash'] ?? '') === '(diubah)' && !str_contains((string) $r['new_json'], 'RAHSIA') && !isset($n['fm_v2_users#2']['session_version']), 'kata laluan disembunyikan, session_version diabaikan');

// 4. kegagalan senyap: jadual tiada tidak melempar ralat.
$bad = new PDO('sqlite::memory:');
$bad->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$prev = ini_set('error_log', '/dev/null');
FmAudit::log($bad, $owner, 'x', 'y');
$j2 = FmAudit::begin($bad, $owner, 'x', 'y', 'z', [['tiada', 'id', 1]]);
$j2->done();
ini_set('error_log', (string) $prev);
check(true, 'jadual log tiada: tindakan asal tidak terganggu');

// 5. carian: penapis modul, pengguna, teks, tarikh dan halaman.
for ($i = 0; $i < 65; $i++) FmAudit::log($db, $owner, 'stok', 'laras_stok', 'Part #' . $i, 'Laras ' . $i, ['qty' => 1], ['qty' => 2]);
$s = FmAudit::search($db, ['module' => 'stok'], 1);
check($s['total'] === 65 && $s['pages'] === 3 && count($s['rows']) === 30, 'penapis modul dan 30 rekod sehalaman');
check(FmAudit::search($db, ['module' => 'stok'], 3)['rows'][0]['ref'] === 'Part #4' && count(FmAudit::search($db, ['module' => 'stok'], 3)['rows']) === 5, 'halaman terakhir (terbaru dahulu)');
check(FmAudit::search($db, ['module' => 'stok'], 99)['page'] === 3, 'halaman melebihi had dipaksa ke halaman terakhir');
check(FmAudit::search($db, ['q' => 'Part #12'], 1)['total'] === 1 && FmAudit::search($db, ['actor' => 'ali'], 1)['total'] === 1 && FmAudit::search($db, ['module' => 'tiada'], 1)['total'] === 68, 'carian teks, pengguna; modul tidak sah diabaikan');
check(FmAudit::search($db, ['from' => '2000-01-01', 'to' => '2000-01-02'], 1)['total'] === 0 && FmAudit::search($db, ['from' => date('Y-m-d'), 'to' => date('Y-m-d', time() + 86400)], 1)['total'] === 68, 'penapis tarikh');
check(FmAudit::search($db, ['q' => "%' OR 1=1 --"], 1)['total'] === 0, 'carian % dan petikan tidak memintas penapis');

// 6. paparan beza dipaparkan terlepas (escape).
$h = fm_audit_changes('{"t#1":{"a":"<b>x</b>"}}', '{"t#1":{"a":"y"},"t#2":{"n":1}}');
check(str_contains($h, '&lt;b&gt;x&lt;/b&gt;') && !str_contains($h, '<b>x</b>') && str_contains($h, '<i>y</i>') && str_contains($h, 't#2'), 'paparan beza di-escape dan menunjukkan baris baharu');
check(fm_audit_changes(null, null) === '' && str_contains(fm_audit_changes('{"qty":1}', '{"qty":2}'), '<s>1</s>'), 'paparan beza format rata');
echo "ALL OK\n";
