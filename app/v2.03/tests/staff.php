<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/staff.php';
function check(bool $condition,string $name):void {if (!$condition) throw new RuntimeException($name);echo "PASS $name\n";}
function rejects(callable $fn,string $type):bool {try {$fn();return false;}catch(Throwable $ex){return $ex instanceof $type;}}
$owner=['role'=>'owner','active'=>1]; $staff=['role'=>'staff','active'=>1];
check(can_manage_staff($owner),'owner allowed');
check(!can_manage_staff($staff)&&can_manage_staff(['role'=>'admin','active'=>1])&&!can_manage_staff(['role'=>'admin','active'=>0])&&!can_manage_staff(['role'=>'owner','active'=>0]),'staff and inactive denied, Management allowed');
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
check(rejects(fn()=>staff_manage($pdo,$staff,['username'=>'kaunter.a','action'=>'rename','new_username'=>'kaunter.b']),DomainException::class),'staff cannot rename accounts');
check(rejects(fn()=>staff_manage($pdo,$owner,['username'=>'staff.demo','action'=>'owner']),InvalidArgumentException::class),'invalid action rejected');
check(password_verify('Admin-123456', staff_hash('Admin-123456', 'Admin-123456', 'admin')) && rejects(fn()=>staff_hash('Admin123','Admin123','admin'),InvalidArgumentException::class), 'admin password needs 12');
check(FmStaffRequests::monthly(150000, 6) === 25000 && FmStaffRequests::monthly(100000, 3) === 33334 && FmStaffRequests::no(['kind' => 'loan', 'id' => 7]) === 'PJM-0007', 'loan monthly + numbering');
check(FmStaffRequests::canRequest(['role' => 'staff', 'active' => 1]) && !FmStaffRequests::canRequest(['role' => 'owner', 'active' => 1]) && !FmStaffRequests::canRequest(['role' => 'staff', 'active' => 0]) && FmStaffRequests::canDecide(['role' => 'admin', 'active' => 1]) && !FmStaffRequests::canDecide(['role' => 'staff', 'active' => 1]), 'request roles');
check(rejects(fn()=>(new FmStaffProfiles($pdo))->create($staff, []),DomainException::class) && rejects(fn()=>(new FmStaffProfiles($pdo))->find($staff, 'x'),DomainException::class), 'staff cannot use profiles');

// Overtime & claim (V2.60), tanpa DB
check(FmClaims::minutes('18:00', '21:30') === 210 && FmClaims::minutes('21:30', '18:00') === null && FmClaims::minutes('09:00', '09:00') === null && FmClaims::minutes('00:00', '23:59') === null && FmClaims::minutes('9:00', '10:00') === null && FmClaims::minutes('08:00', '24:00') === null, 'OT minutes validated');
check(FmClaims::hm(210) === '3j 30m' && FmClaims::no(['category' => 'ot', 'id' => 7]) === 'OT-0007' && FmClaims::no(['category' => 'fuel', 'id' => 12]) === 'CLM-0012', 'claim format + numbering');
$cl = new FmClaims(new TestPDO());
$td = new DateTimeImmutable('2026-12-15');
$ok = $cl->check('ot', ['claim_date' => '2026-12-14', 'start_time' => '18:00', 'end_time' => '21:30', 'reason' => 'Siapkan backlog'], $td);
check($ok['ok'] && $ok['vals']['minutes'] === 210 && $ok['vals']['amount_sen'] === null && $ok['vals']['category'] === 'ot', 'OT accepted without RM');
$bad = $cl->check('ot', ['claim_date' => '2026-12-16', 'start_time' => '22:00', 'end_time' => '21:00', 'reason' => ''], $td);
check(isset($bad['errors']['claim_date'], $bad['errors']['end_time'], $bad['errors']['reason']), 'OT future date / reversed time / no reason rejected');
check(isset($cl->check('ot', ['claim_date' => '2026-08-01', 'start_time' => '18:00', 'end_time' => '19:00', 'reason' => 'x'], $td)['errors']['claim_date']) && isset($cl->check('ot', ['claim_date' => '2026-02-31', 'start_time' => '18:00', 'end_time' => '19:00', 'reason' => 'x'], $td)['errors']['claim_date']), 'OT old / impossible date rejected');
$c1 = $cl->check('claim', ['category' => 'fuel', 'claim_date' => '2026-12-15', 'amount' => '45', 'reason' => 'Hantar part'], $td);
check($c1['ok'] && $c1['vals']['amount_sen'] === null && $c1['vals']['minutes'] === null && ($cl->check('claim', ['category' => 'fuel', 'claim_date' => '2026-12-15'], $td)['ok']), 'claim accepted without RM or reason (photo only)');
check(isset($cl->check('claim', ['category' => 'ot', 'claim_date' => '2026-12-15'], $td)['errors']['category']) && isset($cl->check('claim', ['category' => '', 'claim_date' => '2026-12-15'], $td)['errors']['category']) && isset($cl->check('ot', ['claim_date' => '2026-12-15', 'start_time' => '18:00', 'end_time' => '19:00', 'reason' => ''], $td)['errors']['reason']), 'claim category rules; OT still needs reason');
check(FmClaims::storeReceipt(null)['error'] === 'Ambil gambar resit.' && FmClaims::storeReceipt(['error' => UPLOAD_ERR_OK, 'tmp_name' => '/etc/passwd', 'size' => 10])['error'] !== null && FmClaims::storeReceipt(['error' => UPLOAD_ERR_OK, 'tmp_name' => '/tmp/x', 'size' => FmClaims::RECEIPT_MAX + 1])['error'] === 'Gambar terlalu besar (maks 6 MB).', 'receipt required, non-uploaded file and oversize rejected');
// SOP / Terma & Syarat (V2.150), sqlite dalam memori
$pp = new PDO('sqlite::memory:'); $pp->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $pp->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pp->exec('CREATE TABLE fm_v2_settings (name VARCHAR(40) PRIMARY KEY, value VARCHAR(255) NOT NULL)');
$ow = ['role' => 'owner', 'active' => 1, 'username' => 'owner']; $sf = ['role' => 'staff', 'active' => 1]; $ot2 = ['role' => 'admin', 'active' => 1];
// V2.150 SOP dan Terma & Syarat: owner tetapkan, staf/admin baca sahaja; teks panjang dipecah kepada kepingan.
$long = str_repeat("Baris SOP é\n", 400);
check(FmPolicies::canEdit($ow) && !FmPolicies::canEdit($sf) && FmPolicies::canEdit($ot2) && FmPolicies::canRead($sf) && FmPolicies::canRead($ow), 'policy: owner and Management edit, staff reads');
check(FmPolicies::save($pp, $sf, 'sop', 'x')['ok'] === false && FmPolicies::get($pp, 'sop')['text'] === '', 'policy: staff cannot save');
check(FmPolicies::save($pp, $ow, 'sop', $long)['ok'] && FmPolicies::get($pp, 'sop')['text'] === trim($long) && FmPolicies::get($pp, 'sop')['at'] !== null, 'policy: long SOP round-trips in chunks');
check(FmPolicies::save($pp, $ow, 'sop', 'Pendek')['ok'] && FmPolicies::get($pp, 'sop')['text'] === 'Pendek' && (int) $pp->query("SELECT COUNT(*) FROM fm_v2_settings WHERE name LIKE 'pol:sop:%'")->fetchColumn() === 4, 'policy: shorter text leaves no stale chunks');
check(FmPolicies::save($pp, $ow, 'tnc', 'Denda lewat')['ok'] && FmPolicies::get($pp, 'tnc')['text'] === 'Denda lewat' && FmPolicies::get($pp, 'sop')['text'] === 'Pendek', 'policy: SOP and T&C independent');
check(FmPolicies::save($pp, $ow, 'x', 'a')['ok'] === false && FmPolicies::save($pp, $ow, 'tnc', str_repeat('a', FmPolicies::MAX + 1))['ok'] === false && FmPolicies::save($pp, $ow, 'tnc', "a\0b")['ok'] === false && FmPolicies::get($pp, 'tnc')['text'] === 'Denda lewat', 'policy: invalid kind/too long/control chars rejected');
check(FmPolicies::save($pp, $ow, 'tnc', '')['ok'] && FmPolicies::get($pp, 'tnc')['text'] === '', 'policy: owner can clear');
$pp->exec("DELETE FROM fm_v2_settings WHERE name LIKE 'pol:%'");
// Integrasi profil staf (DB TESTING sahaja, data rekaan "zz_sp_", dibuang semula)
// Aduan staf (V2.70), tanpa DB
$cp = new FmComplaints(new PDO('sqlite::memory:'));
check(FmComplaints::no(['id' => 7]) === 'ADU-0007', 'aduan numbering');
check(!$cp->check(['subject' => 'ab', 'message' => 'pendek'])['ok'] && $cp->check(['subject' => 'Aircond rosak', 'message' => 'Aircond kaunter tidak sejuk sejak Isnin'])['ok'], 'aduan subject/message rules');
check(FmComplaints::storeFile(null)['name'] === null && FmComplaints::storeFile(['error' => UPLOAD_ERR_NO_FILE])['error'] === null, 'aduan lampiran pilihan');
check(FmComplaints::storeFile(['error' => UPLOAD_ERR_OK, 'size' => 99999999, 'tmp_name' => '/tmp/x'])['error'] !== null && FmComplaints::storeFile(['error' => UPLOAD_ERR_OK, 'size' => 10, 'tmp_name' => '/etc/passwd'])['error'] !== null, 'aduan lampiran besar/bukan upload ditolak');
check(rejects(fn () => $cp->list(['role' => 'staff', 'active' => 0, 'id' => 1]), DomainException::class) && rejects(fn () => $cp->stats(['role' => 'staff', 'active' => 1, 'id' => 1]), DomainException::class), 'aduan akses: tidak aktif dan stats staf biasa ditolak');
check(!$cp->act(['role' => 'staff', 'active' => 1, 'id' => 2], 1, 'read')['ok'], 'aduan: staf biasa tidak boleh tukar status');
// Cuti staf (V2.151), tanpa DB
$lv = new FmLeaves(new PDO('sqlite::memory:'));
$td = new DateTimeImmutable('2026-12-20');
check(FmLeaves::no(['id' => 7]) === 'CUT-0007' && count(FmLeaves::CATS) === 8, 'cuti: numbering + 8 kategori');
check(FmLeaves::days('2026-12-22', '2026-12-24') === 3 && FmLeaves::days('2026-12-22', '2026-12-22') === 1 && FmLeaves::days('2026-12-24', '2026-12-22') === null && FmLeaves::days('2026-02-30', '2026-03-02') === null && FmLeaves::days('x', 'y') === null, 'cuti: hari kalendar termasuk hujung');
$ok = $lv->check(['category' => 'sakit', 'start_date' => '2026-12-22', 'end_date' => '2026-12-24', 'reason' => 'Demam'], $td);
check($ok['ok'] && $ok['vals']['days'] === 3, 'cuti: input sah');
check(!$lv->check(['category' => 'xx', 'start_date' => '2026-12-22', 'end_date' => '2026-12-24', 'reason' => 'a'], $td)['ok'] && !$lv->check(['category' => 'sakit', 'start_date' => '2026-12-22', 'end_date' => '2026-12-24', 'reason' => ' '], $td)['ok'], 'cuti: kategori/sebab wajib');
check(!$lv->check(['category' => 'sakit', 'start_date' => '2026-10-01', 'end_date' => '2026-10-02', 'reason' => 'a'], $td)['ok'] && !$lv->check(['category' => 'tahunan', 'start_date' => '2026-12-22', 'end_date' => '2027-03-01', 'reason' => 'a'], $td)['ok'] && !$lv->check(['category' => 'tahunan', 'start_date' => '2028-01-01', 'end_date' => '2028-01-02', 'reason' => 'a'], $td)['ok'], 'cuti: terlalu lama / melebihi had / terlalu jauh ditolak');
check(rejects(fn () => $lv->list(['role' => 'staff', 'active' => 0, 'id' => 1]), DomainException::class) && rejects(fn () => $lv->stats(['role' => 'staff', 'active' => 1, 'id' => 1]), DomainException::class) && rejects(fn () => $lv->submit(['role' => 'owner', 'active' => 1, 'id' => 1], []), DomainException::class), 'cuti: akses dihadkan');
check(FmLeaves::balance(['tahunan' => 20, 'sakit' => 14], ['tahunan' => 5, 'lain' => 2]) === ['tahunan' => 15, 'sakit' => 14, 'lain' => -2, 'khas' => 0, 'ganti' => 0, 'warded' => 0, 'bersalin' => 0], 'cuti: baki = kelayakan - digunakan (boleh negatif)');
check(rejects(fn () => $lv->setQuota(['role' => 'staff', 'active' => 1, 'id' => 1], 2, (int) date('Y'), []), DomainException::class) && $lv->setQuota(['role' => 'admin', 'active' => 1, 'id' => 1], 1, (int) date('Y'), [])['ok'] === false && rejects(fn () => $lv->balances(['role' => 'staff', 'active' => 1, 'id' => 1], (int) date('Y')), DomainException::class), 'cuti: hanya owner tetapkan kelayakan');
check(rejects(fn () => $lv->edit(['role' => 'staff', 'active' => 1, 'id' => 1], 1, []), DomainException::class) && $lv->check(['category' => 'sakit', 'start_date' => '2026-01-01', 'end_date' => '2026-01-02', 'reason' => 'a'], $td, true)['ok'], 'cuti: edit hanya owner; owner boleh tarikh lama');
// Nama pertama / nama akhir (V2.148), tanpa DB
$sn = new ReflectionMethod(FmStaffProfiles::class, 'splitName'); $sn->setAccessible(true); $spn = new FmStaffProfiles($pdo);
$nv = []; $ne = []; $used = $sn->invokeArgs($spn, [&$nv, ['first_name' => ' ABDUL  AZIM ', 'last_name' => 'YUSOFF'], &$ne]);
check($used && !$ne && $nv['first_name'] === 'ABDUL AZIM' && $nv['last_name'] === 'YUSOFF' && $nv['full_name'] === 'ABDUL AZIM YUSOFF', 'first/last name builds full name');
$nv = []; $ne = []; $sn->invokeArgs($spn, [&$nv, ['first_name' => 'Ali', 'last_name' => ''], &$ne]);
check(!$ne && $nv['last_name'] === null && $nv['full_name'] === 'Ali', 'last name optional');
$nv = []; $ne = []; $sn->invokeArgs($spn, [&$nv, ['first_name' => '', 'last_name' => 'X'], &$ne]);
check(isset($ne['first_name']), 'first name required');
$nv = []; $ne = []; check(!$sn->invokeArgs($spn, [&$nv, ['full_name' => 'Kaunter A'], &$ne]) && !$nv, 'no first/last input leaves full_name path');
check(FmStaffProfiles::splitFull('ABDUL AZIM YUSOFF') === ['ABDUL AZIM', 'YUSOFF'] && FmStaffProfiles::splitFull('Ali') === ['Ali', ''] && FmStaffProfiles::splitFull(null) === ['', ''], 'old full name splits at last word');
try { $db = db(); } catch (RuntimeException $ex) { echo "SKIP integrasi profil staf: tiada config DB testing\n"; exit(0); }
$clean = static function () use ($db): void {
    $db->exec("DELETE FROM fm_v2_claims WHERE user_id IN (SELECT id FROM fm_v2_users WHERE username LIKE 'zz\\_sp\\_%')");
    $db->exec("DELETE FROM fm_v2_staff_requests WHERE user_id IN (SELECT id FROM fm_v2_users WHERE username LIKE 'zz\\_sp\\_%')");
    $db->exec("DELETE FROM fm_v2_staff_profiles WHERE user_id IN (SELECT id FROM fm_v2_users WHERE username LIKE 'zz\\_sp\\_%')");
    $db->exec("DELETE FROM fm_v2_users WHERE username LIKE 'zz\\_sp\\_%'");
    $db->exec("DELETE FROM fm_v2_branches WHERE name = 'ZZ SP Cawangan'");
    $db->exec("DELETE FROM fm_v2_settings WHERE name LIKE 'menu\\_%'"); // V2.353: tetapan menu yang diuji
};
$clean();
FmSecret::useTestKey(random_bytes(32));
try {
    $db->exec("INSERT INTO fm_v2_branches (name) VALUES ('ZZ SP Cawangan')");
    $br = (string) $db->lastInsertId();
    $db->prepare("INSERT INTO fm_v2_users (username, password_hash, role) VALUES ('zz_sp_owner', 'x', 'owner')")->execute();
    $own = ['id' => (int) $db->lastInsertId(), 'role' => 'owner', 'active' => 1];
    $sp = new FmStaffProfiles($db);
    $ok = ['full_name' => 'ZZ Ujian Satu', 'ic' => '950101-03-5521', 'phone' => '012-345 6701', 'branch_id' => $br, 'position' => 'technician', 'start_date' => '2024-03-01', 'role' => 'staff', 'username' => 'zz_sp_satu', 'password' => 'Satu1234', 'confirm' => 'Satu1234'];
    $r = $sp->create($own, $ok);
    check($r['ok'] && $r['username'] === 'zz_sp_satu', 'create account + profile');
    $raw = $db->query("SELECT p.* FROM fm_v2_staff_profiles p JOIN fm_v2_users u ON u.id = p.user_id WHERE u.username = 'zz_sp_satu'")->fetch();
    check($raw['ic_last4'] === '5521' && !str_contains((string) $raw['ic_enc'], '950101'), 'IC stored encrypted');
    $p = $sp->find($own, 'zz_sp_satu');
    check($p['ic'] === '950101-03-5521' && $p['full_name'] === 'ZZ Ujian Satu' && $p['branch_name'] === 'ZZ SP Cawangan', 'owner reads profile');
    check(isset($sp->create($own, $ok)['errors']['username']), 'duplicate username rejected');
    check(isset($sp->create($own, ['username' => 'zz_sp_dua', 'role' => 'admin', 'password' => 'Dua12345', 'confirm' => 'Dua12345', 'branch_id' => $br, 'full_name' => 'Dua'])['errors']['password']), 'admin short password rejected');
    $bad = $sp->create($own, ['username' => 'zz_sp_tiga', 'password' => 'Tiga1234', 'confirm' => 'Tiga1234', 'branch_id' => $br, 'full_name' => '', 'ic' => '123', 'position' => 'ceo']);
    check(isset($bad['errors']['full_name'], $bad['errors']['ic'], $bad['errors']['position']), 'invalid fields rejected');
    check($sp->save($own, 'zz_sp_satu', 'payroll', ['bank_name' => 'Maybank', 'bank_acc' => '1140-2233-9876', 'salary' => '2200', 'commission' => '5.5'])['ok'], 'save payroll');
    $p = $sp->find($own, 'zz_sp_satu');
    check($p['bank_acc'] === '114022339876' && (int) $p['salary_sen'] === 220000 && (int) $p['commission_bp'] === 550 && $p['bank_acc_last4'] === '9876', 'payroll stored');
    check($sp->save($own, 'zz_sp_satu', 'contact', ['email' => 'bukan'])['ok'] === false, 'bad email rejected');
    check($sp->save($own, 'zz_sp_satu', 'hack', [])['ok'] === false, 'unknown tab rejected');
    check($sp->save($own, 'zz_sp_satu', 'personal', ['full_name' => 'ZZ Ujian Baru', 'ic' => ''])['ok'] && $sp->find($own, 'zz_sp_satu')['ic'] === null, 'clear IC');
    // V2.352 Management (HR): lihat + edit profil staf (gaji/bank penuh), kecuali gaji/bank sendiri; akaun kekal owner.
    $db->prepare("INSERT INTO fm_v2_users (username, password_hash, role, branch_id) VALUES ('zz_sp_hr', 'x', 'admin', ?)")->execute([$br]);
    $hr = ['id' => (int) $db->lastInsertId(), 'role' => 'admin', 'active' => 1];
    $db->prepare("INSERT INTO fm_v2_staff_profiles (user_id, full_name, updated_by) VALUES (?, 'ZZ HR', ?)")->execute([$hr['id'], $own['id']]);
    check(can_hr_staff($hr) && can_hr_staff($own) && !can_hr_staff(['role' => 'staff', 'active' => 1]) && !can_hr_staff(['role' => 'admin', 'active' => 0]) && can_manage_staff($hr), 'V2.352 can_hr_staff: owner + Management aktif sahaja');
    check($sp->save($own, 'zz_sp_satu', 'payroll', ['bank_name' => 'Maybank', 'bank_acc' => '1140-2233-9876', 'salary' => '2200'])['ok'], 'owner set payroll for HR test');
    $ph = $sp->find($hr, 'zz_sp_satu');
    check($ph['bank_acc'] === '114022339876' && (int) $ph['salary_sen'] === 220000 && count(array_filter(staff_list($db, $hr), fn ($x) => $x['username'] === 'zz_sp_satu')) === 1, 'Management nampak gaji dan no. akaun penuh + senarai');
    check($sp->save($hr, 'zz_sp_satu', 'payroll', ['bank_name' => 'CIMB', 'bank_acc' => '7000-1111-2222', 'salary' => '2400'])['ok'] && (int) $sp->find($own, 'zz_sp_satu')['salary_sen'] === 240000 && $sp->find($own, 'zz_sp_satu')['bank_acc'] === '700011112222', 'Management edit gaji/bank staf lain');
    check($sp->save($hr, 'zz_sp_satu', 'contact', ['phone' => '012-999 8888'])['ok'], 'Management edit kontak staf');
    $selfRes = $sp->save($hr, 'zz_sp_hr', 'payroll', ['bank_name' => 'CIMB', 'salary' => '9999']);
    check($selfRes['ok'] === false && $sp->find($own, 'zz_sp_hr')['salary_sen'] === null, 'Management tidak boleh ubah gaji/bank sendiri');
    check($sp->save($hr, 'zz_sp_hr', 'contact', ['phone' => '012-111 2222'])['ok'], 'Management boleh edit kontak sendiri');
    check($sp->find($hr, 'zz_sp_owner') === null, 'rekod owner tidak boleh dicapai Management');
    // V2.355: Management urus akaun staf (reset, padam lembut, cipta) tetapi tidak akaun owner/Management atau peranan itu.
    $db->prepare("INSERT INTO fm_v2_users (username, password_hash, role, branch_id) VALUES ('zz_sp_hr2', 'x', 'admin', ?)")->execute([$br]);
    check(rejects(fn () => staff_manage($db, $hr, ['username' => 'zz_sp_hr2', 'action' => 'delete']), DomainException::class) && rejects(fn () => staff_manage($db, $hr, ['username' => 'zz_sp_hr2', 'action' => 'reset', 'password' => 'Baru-12345678', 'confirm' => 'Baru-12345678']), DomainException::class) && rejects(fn () => staff_manage($db, $hr, ['username' => 'zz_sp_hr', 'action' => 'disable']), DomainException::class), 'Management tidak boleh urus akaun Management lain atau diri sendiri');
    $mk = $sp->create($hr, array_merge($ok, ['role' => 'admin', 'username' => 'zz_sp_newadm']));
    check(($mk['ok'] ?? true) === false && isset($mk['errors']['role']), 'Management tidak boleh cipta akaun Management');
    staff_manage($db, $hr, ['username' => 'zz_sp_satu', 'action' => 'disable']); staff_manage($db, $hr, ['username' => 'zz_sp_satu', 'action' => 'enable']);
    check((int) $db->query("SELECT active FROM fm_v2_users WHERE username = 'zz_sp_satu'")->fetchColumn() === 1, 'Management boleh sekat/aktifkan akaun staf biasa');
    $db->exec("DELETE FROM fm_v2_users WHERE username = 'zz_sp_hr2'");
    // V2.355 semua tab Kedatangan staf terbuka kepada Management; tetapan menu hanya menyorok
    require_once dirname(__DIR__) . '/private/attendance.php'; require_once dirname(__DIR__) . '/private/attendance-pages.php';
    $hrU = ['id' => $hr['id'], 'role' => 'admin', 'active' => 1];
    $db->exec("DELETE FROM fm_v2_settings WHERE name IN ('menu_grant:admin','menu_off:admin')");
    check(fm_menu_user_allows($hrU, 'g3') && fm_menu_user_allows($hrU, 'xsenarai') && array_keys(FmAttPages::hrBar($hrU)) === array_keys(FmAttPages::OWNER_TABS), 'V2.355 lalai: Management nampak semua tab Kedatangan staf');
    check(rejects(fn () => $sp->find(['role' => 'staff', 'active' => 1], 'zz_sp_satu'), DomainException::class) && rejects(fn () => $sp->save(['role' => 'staff', 'active' => 1], 'zz_sp_satu', 'contact', []), DomainException::class), 'staf biasa tidak boleh akses profil');
    check(count(staff_list($db, $own, ['q' => 'ZZ Ujian Baru'])) === 1 && count(staff_list($db, $own, ['position' => 'technician', 'q' => 'zz_sp'])) === 1, 'list filters');
    FmSecret::useTestKey(null);
    if (FmSecret::key() === null) check(isset($sp->save($own, 'zz_sp_satu', 'personal', ['full_name' => 'X', 'ic' => '950101035521'])['errors']['ic']), 'no key: IC refused');
    // Jawatan (V2.11)
    $db->exec("DELETE FROM fm_v2_positions WHERE name LIKE 'ZZ Jawatan%'");
    check(isset($sp->positions()['technician']) && $sp->positions()['technician'] === 'Juruteknik', 'default positions seeded');
    check($sp->savePosition($own, 0, 'ZZ Jawatan Stok', '50', true)['ok'], 'add position');
    $code = array_search('ZZ Jawatan Stok', $sp->positions(), true);
    check(is_string($code) && str_starts_with($code, 'pos'), 'position code generated');
    check($sp->savePosition($own, 0, 'ZZ Jawatan Stok', '', true)['ok'] === false && $sp->savePosition($own, 0, '', '', true)['ok'] === false, 'duplicate/empty position rejected');
    check($sp->save($own, 'zz_sp_satu', 'employment', ['position' => $code])['ok'] && $sp->find($own, 'zz_sp_satu')['position'] === $code, 'staff gets custom position');
    $pid = (int) $db->query("SELECT id FROM fm_v2_positions WHERE code = " . $db->quote($code))->fetchColumn();
    check($sp->savePosition($own, $pid, 'ZZ Jawatan Stok Baru', '50', false)['ok'] && !isset($sp->positions()[$code]) && $sp->positions(false)[$code] === 'ZZ Jawatan Stok Baru', 'rename + deactivate');
    check(isset((new FmStaffProfiles($db))->create($own, ['username' => 'zz_sp_empat', 'password' => 'Empat123', 'confirm' => 'Empat123', 'branch_id' => $br, 'full_name' => 'Empat', 'position' => $code])['errors']['position']), 'inactive position not selectable');
    check($sp->savePosition($own, 999999, 'ZZ Jawatan X', '', true)['ok'] === false, 'unknown position id rejected');
    $db->exec("UPDATE fm_v2_staff_profiles SET position = NULL WHERE position = " . $db->quote($code));
    $db->exec("DELETE FROM fm_v2_positions WHERE name LIKE 'ZZ Jawatan%'");
    // Rekod penuh (V2.13)
    check($sp->save($own, 'zz_sp_satu', 'contact', ['postcode' => '17030', 'state' => 'Kelantan'])['ok'], 'save postcode + state');
    check($sp->save($own, 'zz_sp_satu', 'contact', ['postcode' => '1703'])['ok'] === false && $sp->save($own, 'zz_sp_satu', 'contact', ['state' => 'Narnia'])['ok'] === false, 'bad postcode/state rejected');
    check($sp->save($own, 'zz_sp_satu', 'payroll', ['salary' => '1500', 'allowance' => '150.50', 'attendance_allowance' => '0'])['ok'], 'save allowances');
    check($sp->save($own, 'zz_sp_satu', 'payroll', ['allowance' => 'abc'])['ok'] === false, 'bad allowance rejected');
    check($sp->save($own, 'zz_sp_satu', 'employment', ['start_date' => '2024-05-15', 'appointed_date' => '2025-03-01'])['ok'], 'save appointed date');
    $p = $sp->find($own, 'zz_sp_satu');
    check($p['postcode'] === '17030' && $p['state'] === 'Kelantan' && (int) $p['allowance_sen'] === 15050 && (int) $p['attendance_allowance_sen'] === 0 && $p['appointed_date'] === '2025-03-01', 'record fields stored');
    $today = new DateTimeImmutable('2026-12-10');
    check(FmStaffProfiles::age('2000-12-11', null, $today) === 25 && FmStaffProfiles::age('2000-12-10', null, $today) === 26, 'age from DOB');
    check(FmStaffProfiles::age(null, '990910-03-0000', $today) === 27 && FmStaffProfiles::age(null, '050101-03-0000', $today) === 21 && FmStaffProfiles::age(null, null, $today) === null && FmStaffProfiles::age(null, '991399-00-0000', $today) === null, 'age from IC');
    // Advance & pinjaman (V2.14)
    $rq = new FmStaffRequests($db);
    $su = $db->query("SELECT * FROM fm_v2_users WHERE username = 'zz_sp_satu'")->fetch();
    $su['id'] = (int) $su['id']; $su['active'] = 1;
    $sp->save($own, 'zz_sp_satu', 'payroll', ['bank_name' => 'Bank Ujian', 'bank_acc' => '000011112222']);
    $me = $rq->me($su);
    check($me['name'] === 'ZZ Ujian Baru' && $me['bank_acc'] === '000011112222' && $me['bank_name'] === 'Bank Ujian', 'request prefill from own profile');
    check(rejects(fn()=>$rq->submit($own, 'advance', ['amount' => '100']), DomainException::class), 'owner cannot submit');
    $bad = $rq->submit($su, 'loan', ['amount' => '0', 'months' => '40', 'reason' => 'other', 'reason_note' => '', 'bank_name' => '', 'bank_acc' => '12']);
    check(isset($bad['errors']['amount'], $bad['errors']['months'], $bad['errors']['reason_note'], $bad['errors']['bank_name'], $bad['errors']['bank_acc']), 'loan validation');
    check(isset($rq->submit($su, 'advance', ['amount' => '6000'])['errors']['amount']), 'advance max');
    check(FmStaffRequests::advanceMax(150000) === 75000 && FmStaffRequests::advanceMax(null) === null && FmStaffRequests::advanceMax(0) === null, 'advance max = half basic');
    $sp->save($own, 'zz_sp_satu', 'payroll', ['salary' => '1500', 'bank_name' => 'Bank Ujian', 'bank_acc' => '000011112222']);
    check(str_contains((string) ($rq->submit($su, 'advance', ['amount' => '750.01'])['errors']['amount'] ?? ''), 'RM 750.00'), 'advance above half basic rejected');
    $adv = $rq->submit($su, 'advance', ['amount' => '200', 'pay_method' => 'cash', 'note' => 'Ujian']);
    $loan = $rq->submit($su, 'loan', ['amount' => '1500', 'months' => '6', 'reason' => 'motor', 'bank_name' => 'Bank Ujian', 'bank_acc' => '0000-1111-2222']);
    check($adv['ok'] && $loan['ok'], 'submit advance + loan');
    $l = $rq->find($own, $loan['id']);
    check((int) $l['monthly_sen'] === 25000 && $l['bank_acc'] === '000011112222' && $l['bank_acc_last4'] === '2222' && $l['status'] === 'pending', 'loan stored (encrypted bank)');
    check(count($rq->list($su)) === 2 && count($rq->list($own, 'pending')) >= 2, 'staff sees own, owner sees all');
    check($rq->act($su, $adv['id'], 'approve')['ok'] === false, 'staff cannot approve');
    check($rq->act($own, $adv['id'], 'paid', '', 'cash')['ok'] === false, 'cannot pay before approve');
    check($rq->act($own, $adv['id'], 'reject')['ok'] === false, 'reject needs reason');
    check($rq->act($own, $adv['id'], 'approve')['ok'] && $rq->act($own, $adv['id'], 'paid', '', 'bank')['ok'] === false && $rq->act($own, $adv['id'], 'paid', '', 'transfer')['ok'], 'approve then pay');
    check($rq->find($su, $adv['id'])['status'] === 'paid' && $rq->find($su, $adv['id'])['pay_method'] === 'transfer', 'status back to staff');
    check($rq->act($su, $loan['id'], 'cancel')['ok'] && $rq->act($own, $loan['id'], 'approve')['ok'] === false, 'staff cancels pending');
    $db->prepare("INSERT INTO fm_v2_users (username, password_hash, role) VALUES ('zz_sp_lain', 'x', 'staff')")->execute();
    $other = ['id' => (int) $db->lastInsertId(), 'role' => 'staff', 'active' => 1];
    check($rq->find($other, $adv['id']) === null && $rq->list($other) === [] && $rq->act($other, $loan['id'], 'cancel')['ok'] === false, 'other staff cannot see');
    $st = $rq->stats($own);
    check($st['advance_month_sen'] >= 20000 && isset($st['pending'], $st['loan_monthly_sen']), 'owner stats');
    $db->prepare("UPDATE fm_v2_staff_requests SET created_at = '2019-03-05 10:00:00' WHERE id = ?")->execute([$loan['id']]);
    $y = (int) date('Y');
    check(in_array(2019, $rq->years($su), true) && in_array($y, $rq->years($su), true) && $rq->years($other) === [], 'years from data, own scope');
    check(count($rq->list($su, '', '', 0, 2019)) === 1 && (int) $rq->list($su, '', '', 0, 2019)[0]['id'] === $loan['id'] && count($rq->list($su, '', '', 0, $y)) === 1, 'filter by year');
    check($rq->list($own, '', 'advance', 0, 2019) === [] && count($rq->list($own, '', 'loan', 0, 2019)) >= 1, 'year + kind combined');
    check($rq->yearPaid($own, $y)['advance_sen'] >= 20000, 'paid in year');
    check(count($rq->list($own, '', '', 0, 0, 'zz_sp_sat')) === 2 && $rq->list($own, '', '', 0, 0, 'zz_tiada_xx') === [] && $rq->list($own, '', '', 0, 0, '%') === [], 'search staff name (LIKE escaped)');
    $bid = (int) ($db->query('SELECT branch_id FROM fm_v2_users WHERE id = ' . (int) $su['id'])->fetchColumn() ?: 0);
    check($bid === 0 ? $rq->list($own, '', '', 0, 0, 'zz_sp_satu', 999999) === [] : count($rq->list($own, '', '', 0, 0, 'zz_sp_satu', $bid)) === 2, 'branch filter');
    $b1 = $rq->submit($su, 'advance', ['amount' => '100', 'pay_method' => 'cash']);
    $b2 = $rq->submit($su, 'advance', ['amount' => '50', 'pay_method' => 'cash']);
    $rq->act($own, $b1['id'], 'approve'); $rq->act($own, $b2['id'], 'approve');
    $denied = false; try { $rq->payMany($su, [$b1['id']], 'cash'); } catch (DomainException) { $denied = true; }
    $pm = $rq->payMany($own, [$b1['id'], $b2['id'], $adv['id'], 0], 'cash');
    check($denied && $pm['done'] === [$b1['id'], $b2['id']] && $pm['failed'] === [$adv['id']] && $rq->find($own, $b2['id'])['status'] === 'paid', 'bulk pay approved only');
    $l2 = $rq->submit($su, 'loan', ['amount' => '1500', 'months' => '6', 'reason' => 'motor', 'bank_name' => 'Bank Ujian', 'bank_acc' => '000011112222']);
    $denied = false; try { $rq->edit($su, $l2['id'], ['amount' => '100']); } catch (DomainException) { $denied = true; }
    check($l2['ok'] && $denied, 'staff cannot edit');
    check(isset($rq->edit($own, $l2['id'], ['amount' => '0', 'months' => '4'])['errors']['amount']), 'edit validates amount');
    $e = $rq->edit($own, $l2['id'], ['amount' => '1200', 'months' => '4', 'note' => 'Diubah owner']);
    $f = $rq->find($own, $l2['id']);
    check($e['ok'] && (int) $f['amount_sen'] === 120000 && (int) $f['monthly_sen'] === 30000 && $f['note'] === 'Diubah owner' && $f['bank_acc'] === '000011112222', 'owner edits pending (monthly recalculated)');
    check($rq->edit($own, $adv['id'], ['amount' => '100'])['ok'] === false, 'cannot edit non-pending');
    check($rq->act($own, $adv['id'], 'delete')['ok'] === false && $rq->act($su, $l2['id'], 'delete')['ok'] === false, 'paid not deletable; staff cannot delete');
    check($rq->act($own, $l2['id'], 'delete', 'salah masuk')['ok'], 'owner soft-deletes');
    $ids = fn (array $rows) => array_map(fn ($x) => (int) $x['id'], $rows);
    check(!in_array($l2['id'], $ids($rq->list($own)), true) && !in_array($l2['id'], $ids($rq->list($su)), true) && in_array($l2['id'], $ids($rq->list($own, 'deleted')), true) && $rq->find($su, $l2['id']) === null, 'deleted hidden, owner can filter');
    check(str_contains((string) $rq->find($own, $l2['id'])['decision_note'], 'salah masuk') && (int) $db->query('SELECT COUNT(*) FROM fm_v2_staff_requests WHERE id = ' . (int) $l2['id'])->fetchColumn() === 1, 'delete keeps record + note');
    // V2.312 HR tambah advance/pinjaman bagi staf
    $hr1 = $rq->addFor($own, (int) $su['id'], 'advance', ['amount' => '100', 'pay_method' => 'cash', 'note' => 'HR']);
    $hrr = $rq->find($own, $hr1['id']);
    check($hr1['ok'] && $hrr['status'] === 'approved' && (int) $hrr['user_id'] === (int) $su['id'] && str_contains((string) $hrr['decision_note'], 'Dimasukkan oleh'), 'HR adds advance: approved for staff, shows who');
    check(str_contains((string) ($rq->addFor($own, (int) $su['id'], 'advance', ['amount' => '750.01'])['errors']['amount'] ?? ''), 'RM 750.00'), 'HR add keeps half-basic cap');
    check(isset($rq->addFor($own, 0, 'advance', ['amount' => '10'])['errors']['staff']), 'HR add needs staff');
    $hr2 = $rq->addFor($own, (int) $su['id'], 'loan', ['amount' => '600', 'months' => '3', 'reason' => 'phone']);
    check($hr2['ok'] && $rq->find($own, $hr2['id'])['bank_acc'] === '000011112222' && (int) $rq->find($own, $hr2['id'])['monthly_sen'] === 20000, 'HR loan: bank from staff profile');
    check(rejects(fn()=>$rq->addFor($su, (int) $su['id'], 'advance', ['amount' => '10']), DomainException::class) && count($rq->staffOptions()) >= 1, 'staff cannot HR-add; options listed');
    // V2.355 Management lulus/tolak/tanda dibayar semua permohonan, tidak rekod sendiri
    $db->prepare("INSERT INTO fm_v2_users (username, password_hash, role, branch_id) VALUES ('zz_rq_hr', 'x', 'admin', ?)")->execute([$db->query('SELECT id FROM fm_v2_branches LIMIT 1')->fetchColumn() ?: null]);
    $mg = ['id' => (int) $db->lastInsertId(), 'role' => 'admin', 'active' => 1, 'username' => 'zz_rq_hr'];
    check(FmStaffRequests::canManage($mg) && count($rq->list($mg)) >= 1 && $rq->stats($mg) !== [], 'V2.355 Management nampak semua permohonan');
    check($rq->act($mg, (int) $hr1['id'], 'paid', '', 'cash')['ok'] && $rq->find($own, (int) $hr1['id'])['status'] === 'paid', 'V2.355 Management tanda dibayar');
    check(FmStaffRequests::ownRecord($mg, ['user_id' => $mg['id']]) && !FmStaffRequests::ownRecord($own + ['id' => 1], ['user_id' => 1]) && !FmStaffRequests::ownRecord($mg, ['user_id' => $su['id']]), 'V2.355 rekod sendiri dikenal pasti (owner dikecualikan)');
    check(!$rq->act($su, (int) $hr2['id'], 'approve')['ok'] && rejects(fn () => $rq->addFor($mg, (int) $mg['id'], 'advance', ['amount' => '10']), DomainException::class), 'V2.355 staf biasa tidak lulus; Management tidak tambah untuk diri sendiri');
    $cb = $db->query('SELECT id FROM fm_v2_branches LIMIT 1')->fetchColumn();
    $cbName = (string) $db->query('SELECT name FROM fm_v2_branches WHERE id = ' . (int) $cb)->fetchColumn();
    if ($cb) {
        $db->prepare("INSERT INTO fm_v2_users (username, password_hash, role, branch_id) VALUES (?, 'x', 'staff', ?)")->execute([strtoupper($cbName), $cb]);
        $names = array_column($rq->staffOptions(), 'name');
        check(!in_array(strtoupper($cbName), $names, true) && in_array((int) $su['id'], array_column($rq->staffOptions(), 'id'), true), 'staffOptions excludes branch counter account');
    }
    // Overtime & claim (V2.60)
    $cs = new FmClaims($db);
    check(rejects(fn()=>$cs->submit($own, 'claim', []), DomainException::class), 'owner cannot submit claim');
    check(rejects(fn()=>$cs->submit($su, 'ot', ['claim_date' => date('Y-m-d'), 'start_time' => '18:00', 'end_time' => '20:00', 'reason' => 'Ujian OT', 'location' => 'Kedai']), DomainException::class), 'V2.286 permohonan OT baharu ditutup');
    $db->prepare("INSERT INTO fm_v2_claims (user_id, category, claim_date, start_time, end_time, minutes, reason, location) VALUES (?, 'ot', CURDATE(), '18:00', '20:00', 120, 'Ujian OT lama', 'Kedai')")->execute([$su['id']]);
    $ot = ['ok' => true, 'id' => (int) $db->lastInsertId()]; // OT lama (sebelum V2.286) masih boleh diputuskan
    check(($cs->submit($su, 'claim', ['category' => 'fuel', 'claim_date' => date('Y-m-d')])['errors']['receipt'] ?? '') === 'Ambil gambar resit.', 'claim without photo rejected');
    $db->prepare("INSERT INTO fm_v2_claims (user_id, category, claim_date, reason) VALUES (?, 'fuel', CURDATE(), 'Ujian minyak')")->execute([$su['id']]);
    $cm = ['ok' => true, 'id' => (int) $db->lastInsertId()];
    check($ot['ok'] && $cm['ok'] && count($cs->list($su)) === 2 && count($cs->list($own, 'pending')) >= 2, 'staff submits OT + claim; owner sees all');
    check($cs->act($su, $ot['id'], 'approve', '', '', '10')['ok'] === false && $cs->act($own, $ot['id'], 'approve')['ok'] === false && $cs->act($own, $ot['id'], 'approve', '', '', 'abc')['ok'] === false, 'OT approve needs RM, staff cannot approve');
    check($cs->act($own, $ot['id'], 'approve', '', '', '16.50')['ok'] && (int) $cs->find($su, $ot['id'])['amount_sen'] === 1650, 'owner sets OT RM on approve');
    check($cs->find($su, $cm['id'])['amount_sen'] === null && $cs->act($own, $cm['id'], 'approve')['ok'] === false && $cs->act($own, $cm['id'], 'approve', '', '', '45')['ok'] && (int) $cs->find($su, $cm['id'])['amount_sen'] === 4500 && $cs->receiptFile($su, $cm['id']) === null, 'photo-only claim: owner types RM on approve');
    $db->prepare("UPDATE fm_v2_claims SET status = 'pending', amount_sen = NULL WHERE id = ?")->execute([$cm['id']]);
    check($cs->act($own, $cm['id'], 'reject')['ok'] === false && $cs->act($own, $cm['id'], 'reject', 'Tiada resit')['ok'] && $cs->find($su, $cm['id'])['status'] === 'rejected', 'claim reject needs reason');
    check($cs->act($own, $ot['id'], 'paid', '', 'bank')['ok'] === false && $cs->act($own, $ot['id'], 'paid', '', 'cash')['ok'] && $cs->find($su, $ot['id'])['status'] === 'paid', 'pay approved OT');
    check($cs->act($own, $ot['id'], 'delete')['ok'] === false && $cs->act($own, $cm['id'], 'delete', 'salah')['ok'] && $cs->find($su, $cm['id']) === null, 'paid not deletable, rejected soft-deleted');
    check($cs->find($other, $ot['id']) === null && $cs->list($other) === [] && $cs->act($other, $ot['id'], 'cancel')['ok'] === false, 'other staff cannot see claims');
    $cst = $cs->stats($own);
    check($cst['ot_minutes'] >= 120 && $cst['paid_month_sen'] >= 1650, 'claim stats');
    staff_manage($db, $own, ['username' => 'zz_sp_satu', 'action' => 'disable']);
    check((int) $db->query("SELECT active FROM fm_v2_users WHERE username = 'zz_sp_satu'")->fetchColumn() === 0, 'disable via access tab');
} finally {
    FmSecret::useTestKey(null);
    $clean();
}
echo "Semua lulus\n";
