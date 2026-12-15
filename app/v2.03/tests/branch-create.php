<?php
declare(strict_types=1);
// V2.54 Tambah cawangan (owner) + akaun kaunter cawangan. Data rekaan "ZZ Bcr", dibuang semula.
ob_start();
require dirname(__DIR__) . '/private/layout.php';
require_once dirname(__DIR__) . '/private/staff.php';
$fail = 0;
function tc(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }
try { $db = db(); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; exit(0); }
$clean = static function () use ($db): void {
    foreach (["DELETE FROM fm_v2_staff_profiles WHERE user_id IN (SELECT id FROM fm_v2_users WHERE username LIKE 'zz_bcr_%')",
              "DELETE FROM fm_v2_users WHERE username LIKE 'zz_bcr_%'",
              "DELETE FROM fm_v2_parts WHERE branch_id IN (SELECT id FROM fm_v2_branches WHERE name LIKE 'ZZ Bcr%')",
              "DELETE FROM fm_v2_items WHERE sku LIKE 'ZZ-BCR%'", "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ Bcr%'"] as $sql) $db->exec($sql);
};
try {
    $clean();
    $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role) VALUES(?,?,?)')->execute(['zz_bcr_owner', 'x', 'owner']);
    $owner = ['id' => (int) $db->lastInsertId(), 'role' => 'owner', 'branch_id' => null, 'active' => 1];
    $admin = ['id' => $owner['id'], 'role' => 'admin', 'branch_id' => 1, 'active' => 1];
    $db->prepare('INSERT INTO fm_v2_items(sku,name,cost_sen,price_sen,active) VALUES(?,?,1,2,1)')->execute(['ZZ-BCR-1', 'ZZ Bcr LCD']);
    $db->prepare('INSERT INTO fm_v2_items(sku,name,cost_sen,price_sen,active) VALUES(?,?,1,2,0)')->execute(['ZZ-BCR-2', 'ZZ Bcr tidak aktif']);
    $r = fm_branch_create($db, $admin, 'ZZ Bcr Admin', '', '');
    tc('bukan owner ditolak', !$r['ok']);
    tc('nama pendek/kosong ditolak', !fm_branch_create($db, $owner, 'Z', '', '')['ok'] && !fm_branch_create($db, $owner, null, '', '')['ok']);
    tc('telefon tidak sah ditolak', !fm_branch_create($db, $owner, 'ZZ Bcr Tel', '', 'abc')['ok']);
    $r = fm_branch_create($db, $owner, 'ZZ Bcr Baru', 'Jalan 1', '012 345 6789');
    tc('owner tambah cawangan', $r['ok'] === true);
    $bid = (int) ($r['id'] ?? 0);
    $row = $db->query("SELECT name, active, address, phone FROM fm_v2_branches WHERE id = $bid")->fetch();
    tc('cawangan aktif + alamat/telefon disimpan', $row && (int) $row['active'] === 1 && $row['address'] === 'Jalan 1' && $row['phone'] === '012 345 6789');
    tc('baris stok qty 0 untuk item aktif sahaja', (int) $db->query("SELECT COUNT(*) FROM fm_v2_parts p JOIN fm_v2_items i ON i.id=p.item_id WHERE p.branch_id=$bid AND i.sku='ZZ-BCR-1' AND p.qty=0")->fetchColumn() === 1
        && (int) $db->query("SELECT COUNT(*) FROM fm_v2_parts p JOIN fm_v2_items i ON i.id=p.item_id WHERE p.branch_id=$bid AND i.sku='ZZ-BCR-2'")->fetchColumn() === 0);
    tc('nama sama (huruf besar/kecil) ditolak', !fm_branch_create($db, $owner, 'zz bcr baru', '', '')['ok']);
    $svc = new FmStaffProfiles($db);
    $pw = 'KataLaluan-123';
    $c = $svc->createCounter($owner, ['role' => 'staff', 'username' => 'zz_bcr_kaunter', 'password' => $pw, 'confirm' => $pw, 'branch_id' => (string) $bid]);
    tc('akaun kaunter dicipta', $c['ok'] === true);
    $u = $db->query("SELECT u.role, u.branch_id, p.full_name FROM fm_v2_users u JOIN fm_v2_staff_profiles p ON p.user_id=u.id WHERE u.username='zz_bcr_kaunter'")->fetch();
    tc('akaun staf terikat cawangan, profil "Kaunter ZZ Bcr Baru"', $u && $u['role'] === 'staff' && (int) $u['branch_id'] === $bid && $u['full_name'] === 'Kaunter ZZ Bcr Baru');
    tc('ID login sama ditolak', !$svc->createCounter($owner, ['role' => 'staff', 'username' => 'zz_bcr_kaunter', 'password' => $pw, 'confirm' => $pw, 'branch_id' => (string) $bid])['ok']);
    tc('peranan owner/kata laluan pendek/cawangan palsu ditolak', !$svc->createCounter($owner, ['role' => 'owner', 'username' => 'zz_bcr_x1', 'password' => $pw, 'confirm' => $pw, 'branch_id' => (string) $bid])['ok']
        && !$svc->createCounter($owner, ['role' => 'staff', 'username' => 'zz_bcr_x2', 'password' => 'pendek', 'confirm' => 'pendek', 'branch_id' => (string) $bid])['ok']
        && !$svc->createCounter($owner, ['role' => 'staff', 'username' => 'zz_bcr_x3', 'password' => $pw, 'confirm' => $pw, 'branch_id' => '99999999'])['ok']);
    $threw = false; try { $svc->createCounter($admin, ['role' => 'staff', 'username' => 'zz_bcr_x4', 'password' => $pw, 'confirm' => $pw, 'branch_id' => (string) $bid]); } catch (DomainException $e) { $threw = true; }
    tc('bukan owner tidak boleh cipta akaun kaunter', $threw);
} finally {
    $clean();
}
exit($fail ? 1 : 0);
