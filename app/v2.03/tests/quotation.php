<?php
declare(strict_types=1);
// V2.344 Sebut harga pelanggan: permintaan staf, keluarkan/kemas kini, skop cawangan, tutup, audit. SQLite dalam memori, tanpa DB sebenar.
require dirname(__DIR__) . '/private/auth.php';
require dirname(__DIR__) . '/private/quotation.php';
function check(bool $c, string $n): void { if (!$c) throw new RuntimeException($n); echo "PASS $n\n"; }
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec("CREATE TABLE fm_v2_users (id INTEGER PRIMARY KEY, username TEXT, role TEXT, branch_id INT, active INT DEFAULT 1)");
$db->exec("CREATE TABLE fm_v2_branches (id INTEGER PRIMARY KEY, name TEXT, active INT DEFAULT 1)");
$db->exec("CREATE TABLE fm_v2_quotations (id INTEGER PRIMARY KEY AUTOINCREMENT, branch_id INT NOT NULL, customer_name TEXT NOT NULL, customer_phone TEXT NOT NULL DEFAULT '', device TEXT NOT NULL DEFAULT '', need TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'request', requested_by INT NOT NULL, issued_by INT, issued_at TEXT, valid_until TEXT, discount_sen INT NOT NULL DEFAULT 0, total_sen INT NOT NULL DEFAULT 0, note TEXT NOT NULL DEFAULT '', created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$db->exec("CREATE TABLE fm_v2_quotation_items (id INTEGER PRIMARY KEY AUTOINCREMENT, quotation_id INT NOT NULL, description TEXT NOT NULL, qty INT NOT NULL DEFAULT 1, unit_price_sen INT NOT NULL DEFAULT 0)");
$db->exec("CREATE TABLE fm_v2_audit_log (id INTEGER PRIMARY KEY AUTOINCREMENT, at_time TEXT DEFAULT CURRENT_TIMESTAMP, actor_id INT, actor_name TEXT, actor_role TEXT, branch_id INT, module TEXT NOT NULL, action TEXT NOT NULL, ref TEXT NOT NULL DEFAULT '', summary TEXT NOT NULL DEFAULT '', old_json TEXT, new_json TEXT, ip TEXT)");
$db->exec("CREATE TABLE fm_v2_items (id INTEGER PRIMARY KEY, sku TEXT, barcode TEXT, name TEXT, brand TEXT, price_sen INT, active INT DEFAULT 1)");
$db->exec("CREATE TABLE fm_v2_parts (id INTEGER PRIMARY KEY, branch_id INT, item_id INT, qty INT, active INT DEFAULT 1)");
$db->exec("CREATE TABLE fm_v2_repair_parts (id INTEGER PRIMARY KEY, part_id INT, qty INT, deducted INT DEFAULT 0)");
$db->exec("INSERT INTO fm_v2_items (id, sku, barcode, name, brand, price_sen) VALUES (1,'LCD-13','111','LCD iPhone 13','Apple',35000),(2,'BAT-13','222','Bateri iPhone 13','Apple',9000),(3,'CVR-1','333','Cover Habis','X',1000)");
$db->exec("INSERT INTO fm_v2_parts (id, branch_id, item_id, qty) VALUES (10,2,1,5),(11,2,2,1),(12,2,3,0),(13,3,1,9)");
$db->exec("INSERT INTO fm_v2_repair_parts (part_id, qty, deducted) VALUES (11,1,0)");
$db->exec("INSERT INTO fm_v2_branches (id, name) VALUES (1,'Stor Utama'),(2,'Kubang Kerian'),(3,'Pasir Mas')");
$db->exec("INSERT INTO fm_v2_users (id, username, role, branch_id) VALUES (1,'owner','owner',NULL),(2,'mgmt','admin',2),(3,'ali','staff',2),(4,'abu','staff',3)");
$owner = ['id' => 1, 'username' => 'owner', 'role' => 'owner', 'branch_id' => null, 'active' => 1];
$mgmt = ['id' => 2, 'username' => 'mgmt', 'role' => 'admin', 'branch_id' => 2, 'active' => 1];
$ali = ['id' => 3, 'username' => 'ali', 'role' => 'staff', 'branch_id' => 2, 'active' => 1, 'is_counter' => true];
$indiv = ['id' => 5, 'username' => 'individu', 'role' => 'staff', 'branch_id' => 2, 'active' => 1, 'is_counter' => false];
$abu = ['id' => 4, 'username' => 'abu', 'role' => 'staff', 'branch_id' => 3, 'active' => 1, 'is_counter' => true];
$svc = new FmQuotations($db);

// 1. Hak akses.
check(FmQuotations::canManage($owner) && FmQuotations::canManage($mgmt) && !FmQuotations::canManage($ali) && FmQuotations::canRequest($ali) && !FmQuotations::canRequest(array_replace($ali, ['active' => 0])) && !FmQuotations::canView(['role' => 'x', 'active' => 1]), 'owner dan Management urus; staf hanya minta; akaun tidak aktif ditolak');
// 1b. Akaun staf individu (bukan akaun cawangan) tiada sebut harga langsung; pelayan menolak walaupun cawangan sama.
check(!FmQuotations::canView($indiv) && !FmQuotations::canRequest($indiv) && !FmQuotations::canView(array_diff_key($ali, ['is_counter' => 1])) && $svc->find($indiv, 1) === null && $svc->list($indiv) === [] && $svc->stats($indiv)['total'] === 0, 'staf individu (bukan kaunter/cawangan) tiada akses');
$threwI = false; try { $svc->request($indiv, ['customer_name' => 'Abu', 'need' => 'Tukar LCD']); } catch (DomainException) { $threwI = true; }
check($threwI, 'staf individu tidak boleh hantar permintaan');
// 2. Wang.
check(FmQuotations::sen('12.5') === 1250 && FmQuotations::sen('1,200') === 120000 && FmQuotations::sen('') === 0 && FmQuotations::sen('-5') === null && FmQuotations::sen('abc') === null && FmQuotations::sen('1.234') === null && FmQuotations::rm(123456) === 'RM 1,234.56', 'penghuraian RM dan format');
// 3. Staf hantar permintaan; cawangan diambil daripada akaun, bukan borang.
$r = $svc->request($ali, ['customer_name' => '  Siti  Aminah ', 'customer_phone' => '012-345 6789', 'device' => 'iPhone 13', 'need' => 'Tukar LCD original', 'branch_id' => '3']);
check($r['ok'] && $r['id'] === 1 && $svc->find($mgmt, 1)['branch_id'] == 2 && $svc->find($mgmt, 1)['customer_name'] === 'Siti Aminah' && $svc->find($mgmt, 1)['customer_phone'] === '012-3456789' && $svc->find($mgmt, 1)['status'] === 'request', 'permintaan staf guna cawangan sendiri dan dibersihkan');
$bad = $svc->request($ali, ['customer_name' => 'A', 'need' => 'x', 'customer_phone' => '12']);
check(!$bad['ok'] && isset($bad['errors']['customer_name'], $bad['errors']['need'], $bad['errors']['customer_phone']), 'permintaan tidak sah ditolak');
// 4. Skop: staf cawangan lain tidak nampak; Management nampak semua.
check($svc->find($abu, 1) === null && $svc->find($ali, 1) !== null && count($svc->list($abu)) === 0 && count($svc->list($ali)) === 1 && count($svc->list($owner)) === 1, 'staf hanya nampak cawangan sendiri');
// 5. Staf tidak boleh keluarkan atau tutup.
$threw = 0;
foreach ([fn () => $svc->issue($ali, 1, []), fn () => $svc->close($ali, 1, 'cancelled')] as $f) { try { $f(); } catch (DomainException) { $threw++; } }
check($threw === 2, 'staf tidak boleh keluarkan atau tutup sebut harga');
// 6. Management keluarkan sebut harga: jumlah dikira pelayan.
$in = ['desc' => ['LCD iPhone 13', 'Upah', '', 'Tempered'], 'qty' => ['1', '1', '', '2'], 'price' => ['350', '50.50', '', '15'], 'discount' => '10', 'valid_days' => '7', 'note' => 'Waranti 3 bulan'];
$res = $svc->issue($mgmt, 1, $in);
$q = $svc->find($ali, 1);
check($res['ok'] && $q['status'] === 'quoted' && (int) $q['total_sen'] === 35000 + 5050 + 3000 - 1000 && (int) $q['discount_sen'] === 1000 && $q['valid_until'] === (new DateTimeImmutable('today'))->modify('+7 days')->format('Y-m-d') && count($svc->items(1)) === 3 && $q['issuer'] === 'mgmt', 'sebut harga dikeluarkan, jumlah dan tarikh sah dikira');
// 7. Ubah semula: item diganti, tidak bertindih.
$res = $svc->issue($owner, 1, ['desc' => ['LCD'], 'qty' => ['2'], 'price' => ['100'], 'discount' => '', 'valid_days' => '14']);
check($res['ok'] && count($svc->items(1)) === 1 && (int) $svc->find($owner, 1)['total_sen'] === 20000, 'kemas kini menggantikan item');
// 8. Input tidak sah tidak mengubah apa-apa.
$before = $svc->find($owner, 1)['total_sen'];
$errs = [
    $svc->issue($mgmt, 1, ['desc' => [], 'qty' => [], 'price' => []]),
    $svc->issue($mgmt, 1, ['desc' => ['A'], 'qty' => ['0'], 'price' => ['1']]),
    $svc->issue($mgmt, 1, ['desc' => ['A'], 'qty' => ['1'], 'price' => ['x']]),
    $svc->issue($mgmt, 1, ['desc' => ['A'], 'qty' => ['1'], 'price' => ['5'], 'discount' => '6']),
    $svc->issue($mgmt, 1, ['desc' => ['A'], 'qty' => ['1'], 'price' => ['5'], 'valid_days' => '0']),
    $svc->issue($mgmt, 1, ['desc' => ['', 'X'], 'qty' => ['1', '1'], 'price' => ['5', '5'], 'valid_days' => '7']),
];
check(count(array_filter($errs, fn ($e) => $e['ok'] === false)) === 6 && $svc->find($owner, 1)['total_sen'] === $before && count($svc->items(1)) === 1, 'input tidak sah ditolak tanpa ubah data');
// 9. Tutup: diterima hanya dari sebut harga; selepas tutup tidak boleh diubah.
check($svc->close($mgmt, 1, 'accepted')['ok'] && $svc->find($mgmt, 1)['status'] === 'accepted' && !$svc->close($mgmt, 1, 'cancelled')['ok'] && !$svc->close($mgmt, 1, 'hack')['ok'], 'tutup sebut harga: diterima hanya dari sebut harga, tindakan palsu ditolak');
// 9b. Diterima masih boleh diedit (status kekal, perubahan dalam audit); dibatalkan dikunci.
$e = $svc->issue($mgmt, 1, ['desc' => ['LCD'], 'qty' => ['2'], 'price' => ['90'], 'valid_days' => '7']);
check($e['ok'] && $svc->find($mgmt, 1)['status'] === 'accepted' && (int) $svc->find($mgmt, 1)['total_sen'] === 18000 && (int) $db->query("SELECT COUNT(*) FROM fm_v2_audit_log WHERE action = 'kemas_kini' AND summary LIKE '%diterima kekal%'")->fetchColumn() === 1, 'sebut harga diterima boleh diedit, status kekal dan direkod dalam audit');
$p = $svc->request($mgmt, ['customer_name' => 'Ahmad', 'need' => 'Bateri Samsung', 'branch_id' => '3']);
check($p['ok'] && $svc->find($abu, $p['id']) !== null && !$svc->close($mgmt, $p['id'], 'accepted')['ok'] && $svc->close($mgmt, $p['id'], 'cancelled')['ok'], 'Management pilih cawangan; permintaan belum dikeluarkan hanya boleh dibatalkan');
$bad = $svc->request($mgmt, ['customer_name' => 'Ahmad', 'need' => 'Bateri', 'branch_id' => '99']);
check(!$bad['ok'] && isset($bad['errors']['branch_id']), 'cawangan tidak sah ditolak');
// 10. Carian dan penapis.
check(count($svc->list($owner, '', 'siti')) === 1 && count($svc->list($owner, '', 'SH-00001')) === 1 && count($svc->list($owner, '', 'SH-2')) === 1 && count($svc->list($owner, '', 'Ahmad')) === 1 && count($svc->list($owner, 'cancelled')) === 1 && count($svc->list($owner, '', '%')) === 0 && $svc->stats($owner)['total'] === 2, 'carian (nama, nombor) dan penapis status');
// 11. Audit direkod.
check((int) $db->query("SELECT COUNT(*) FROM fm_v2_audit_log WHERE module = 'sebutharga'")->fetchColumn() >= 5 && isset(FmAudit::MODULES['sebutharga']), 'tindakan direkod dalam log audit');
// 12. Halaman: tiada gaya sebaris (CSP) dan jalan awam didaftar.
$page = file_get_contents(dirname(__DIR__) . '/public/quotation.php');
check(!preg_match('/\sstyle=|onchange=|onclick=/', $page) && str_contains($page, 'csrf_ok') && str_contains($page, 'fail_page(403)'), 'halaman tanpa gaya/pengendali sebaris dan dengan CSRF');

// 13. Pilih daripada stok cawangan: hanya item tersedia (stok tolak tempahan tiket), harga boleh diedit, stok tidak berubah.
$n = $svc->request($ali, ['customer_name' => 'Razak', 'need' => 'Tukar LCD']);
$sid = $n['id'];
$hits = $svc->searchStock($mgmt, $sid, 'iphone');
check(count($hits) === 1 && $hits[0]['sku'] === 'LCD-13' && (int) $hits[0]['available'] === 5 && $svc->searchStock($mgmt, $sid, 'Habis') === [] && $svc->searchStock($ali, $sid, 'iphone') === [], 'carian stok: hanya item tersedia di cawangan sebut harga, staf tiada akses');
check($svc->addItem($mgmt, $sid, 10)['ok'] && !$svc->addItem($mgmt, $sid, 11)['ok'] && !$svc->addItem($mgmt, $sid, 12)['ok'] && !$svc->addItem($mgmt, $sid, 13)['ok'], 'tambah item: tersedia sahaja, stok habis/ditempah/cawangan lain ditolak');
$line = $svc->items($sid);
check(count($line) === 1 && $line[0]['description'] === 'LCD iPhone 13' && (int) $line[0]['unit_price_sen'] === 35000 && (int) $svc->find($mgmt, $sid)['total_sen'] === 35000 && $svc->find($mgmt, $sid)['status'] === 'request', 'baris dari stok: harga jual diisi, status kekal permintaan');
// Edit harga untuk sebut harga ini sahaja; simpan draf tidak mengeluarkan.
$res = $svc->issue($mgmt, $sid, ['desc' => ['LCD iPhone 13', 'Upah'], 'qty' => ['2', '1'], 'price' => ['320', '30'], 'discount' => '', 'valid_days' => '7'], false);
check($res['ok'] && $svc->find($mgmt, $sid)['status'] === 'request' && (int) $svc->find($mgmt, $sid)['total_sen'] === 67000 && (int) $db->query('SELECT price_sen FROM fm_v2_items WHERE id = 1')->fetchColumn() === 35000, 'harga diedit untuk sebut harga sahaja; draf tidak mengeluarkan; harga item asal kekal');
check((int) $db->query('SELECT qty FROM fm_v2_parts WHERE id = 10')->fetchColumn() === 5 && (int) $db->query('SELECT SUM(qty) FROM fm_v2_parts')->fetchColumn() === 15, 'kuantiti stok tidak berubah');
$draftEmpty = $svc->issue($mgmt, $sid, ['desc' => [], 'qty' => [], 'price' => []], false);
check($draftEmpty['ok'] && $svc->items($sid) === [] && !$svc->issue($mgmt, $sid, ['desc' => [], 'qty' => [], 'price' => []])['ok'], 'draf boleh dikosongkan; keluarkan perlu sekurang-kurangnya satu baris');
$svc->addItem($mgmt, $sid, 10);
check($svc->issue($mgmt, $sid, ['desc' => ['LCD iPhone 13'], 'qty' => ['1'], 'price' => ['340'], 'valid_days' => '7'])['ok'] && $svc->find($mgmt, $sid)['status'] === 'quoted' && (int) $svc->find($mgmt, $sid)['total_sen'] === 34000, 'keluarkan selepas pilih dari stok');

// 14. Padam: lembut (nombor tidak digunakan semula), hanya owner/Management, hilang dari senarai, carian dan statistik.
$before = count($svc->list($owner));
$thr = 0; try { $svc->delete($ali, $sid); } catch (DomainException) { $thr++; } try { $svc->delete($indiv, $sid); } catch (DomainException) { $thr++; }
check($thr === 2 && $svc->find($owner, $sid) !== null, 'akaun cawangan dan staf individu tidak boleh padam');
check($svc->delete($mgmt, $sid)['ok'] && $svc->find($owner, $sid) === null && $svc->find($ali, $sid) === null && count($svc->list($owner)) === $before - 1 && count($svc->list($owner, '', 'Razak')) === 0 && $svc->stats($owner)['total'] === $before - 1, 'padam menyembunyikan daripada senarai, carian dan statistik');
check((string) $db->query("SELECT status FROM fm_v2_quotations WHERE id = $sid")->fetchColumn() === 'deleted' && !$svc->delete($mgmt, $sid)['ok'] && !$svc->issue($mgmt, $sid, ['desc' => ['A'], 'qty' => ['1'], 'price' => ['1']])['ok'] && !$svc->addItem($mgmt, $sid, 10)['ok'], 'rekod kekal (deleted), tidak boleh diubah atau dipadam semula');
$nn = $svc->request($ali, ['customer_name' => 'Baru', 'need' => 'Cover']);
check($nn['ok'] && $nn['id'] > $sid && (int) $db->query("SELECT COUNT(*) FROM fm_v2_audit_log WHERE action = 'padam'")->fetchColumn() === 1, 'nombor tidak digunakan semula selepas padam; padam direkod dalam audit');
// 15. Lajur Tindakan: cetak untuk semua, edit/padam untuk pengurus sahaja.
check(str_contains($page, 'qt_actions') && str_contains($page, 'fm-qdel-') && str_contains($page, "'delete'") && str_contains($page, 'Cetak sebut harga'), 'halaman ada lajur Tindakan dengan ikon cetak, edit dan padam');
