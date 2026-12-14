<?php
declare(strict_types=1);
// V2.24 Minta stok dari Pilih alat ganti: butang stok -> pop-up -> permintaan ke Stor Utama. Data rekaan "ZZ Pkr", dibuang semula.
ob_start();
require dirname(__DIR__) . '/private/repair-pages.php';
$fail = 0;
function tc(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }
try { $db = db(); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; exit(0); }
$clean = static function () use ($db): void {
    $it = "SELECT id FROM fm_v2_items WHERE sku LIKE 'ZZ-PKR%'";
    $br = "SELECT id FROM fm_v2_branches WHERE name LIKE 'ZZ Pkr%'";
    foreach (["DELETE FROM fm_v2_transfer_items WHERE part_id IN (SELECT id FROM fm_v2_parts WHERE item_id IN ($it))",
              "DELETE FROM fm_v2_transfers WHERE to_branch IN ($br) OR from_branch IN ($br)",
              "DELETE FROM fm_v2_repair_parts WHERE repair_id IN (SELECT id FROM fm_v2_repairs WHERE branch_id IN ($br))",
              "DELETE FROM fm_v2_repair_history WHERE repair_id IN (SELECT id FROM fm_v2_repairs WHERE branch_id IN ($br))",
              "DELETE FROM fm_v2_repairs WHERE branch_id IN ($br)",
              "DELETE FROM fm_v2_part_movements WHERE part_id IN (SELECT id FROM fm_v2_parts WHERE item_id IN ($it))",
              "DELETE FROM fm_v2_parts WHERE item_id IN ($it)", "DELETE FROM fm_v2_items WHERE sku LIKE 'ZZ-PKR%'",
              "DELETE FROM fm_v2_users WHERE username LIKE 'zz_pkr_%'", "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ Pkr%'"] as $sql) $db->exec($sql);
};
$hadStore = (int) $db->query("SELECT COUNT(*) FROM fm_v2_branches WHERE name = '" . FmParts::STORE_NAME . "'")->fetchColumn() > 0;
try {
    $clean();
    if (!$hadStore) $db->exec("INSERT INTO fm_v2_branches(name) VALUES ('" . FmParts::STORE_NAME . "')");
    $store = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = '" . FmParts::STORE_NAME . "'")->fetchColumn();
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES ('ZZ Pkr Cawangan'),('ZZ Pkr Lain')");
    $b1 = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Pkr Cawangan'")->fetchColumn();
    $b2 = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ Pkr Lain'")->fetchColumn();
    $mk = static function (string $n, string $role, ?int $b) use ($db): array {
        $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role,branch_id) VALUES(?,?,?,?)')->execute([$n, 'x', $role, $b]);
        return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $b, 'active' => 1];
    };
    $staff = $mk('zz_pkr_staff', 'staff', $b1); $other = $mk('zz_pkr_other', 'staff', $b2);
    $item = static function (string $sku, string $name, array $q) use ($db): array {
        $db->prepare('INSERT INTO fm_v2_items(sku,name,cost_sen,price_sen) VALUES(?,?,100,200)')->execute([$sku, $name]);
        $iid = (int) $db->lastInsertId(); $out = [];
        foreach ($q as $b => $n) { $db->prepare('INSERT INTO fm_v2_parts(branch_id,item_id,qty) VALUES(?,?,?)')->execute([$b, $iid, $n]); $out[$b] = (int) $db->lastInsertId(); }
        return $out;
    };
    $A = $item('ZZ-PKR-A', 'ZZ Pkr Item A', [$b1 => 0, $store => 7]);
    $N = $item('ZZ-PKR-N', 'ZZ Pkr Tiada Stor', [$b1 => 3]);
    $ACC = $item('ZZ-PKR-ACC', 'ZZ Pkr Aksesori', [$b1 => 5]);
    $db->exec("UPDATE fm_v2_items SET category = 'accessory' WHERE sku = 'ZZ-PKR-ACC'");
    $PH = $item('ZZ-PKR-PH', 'ZZ Pkr Telefon', [$b1 => 5]);
    $db->exec("UPDATE fm_v2_items SET category = 'phone' WHERE sku = 'ZZ-PKR-PH'");
    $svc = new FmRepair($db);
    $r = $svc->create($staff, ['customer_name' => 'ZZ Pkr', 'customer_phone' => '0123456789', 'device_brand' => 'X', 'device_model' => 'Y', 'serial_imei' => '356789012345678', 'issue' => 'Ujian', 'estimate' => '10', 'deposit' => '0', 'deposit_method' => 'cash', 'branch_id' => (string) $b1]);
    tc('tiket dicipta', $r['ok'] === true); $rid = (int) $r['id'];
    $t = $svc->find($staff, $rid);
    $cat = $svc->pickerCatalog($staff, $rid, 'ZZ Pkr');
    $row = array_values(array_filter($cat['rows'], static fn($x) => $x['sku'] === 'ZZ-PKR-A'))[0] ?? null;
    tc('katalog bawa stok Stor Utama', $row !== null && (int) $row['store_qty'] === 7 && (int) $row['qty'] === 0);
    $rowN = array_values(array_filter($cat['rows'], static fn($x) => $x['sku'] === 'ZZ-PKR-N'))[0] ?? null;
    tc('item tanpa rekod Stor Utama: store_qty null', $rowN !== null && $rowN['store_qty'] === null);
    $skus = array_column($cat['rows'], 'sku');
    tc('Pilih alat ganti hanya kategori Alat ganti (aksesori dan telefon tidak dipapar)', $cat['total'] === 2 && !in_array('ZZ-PKR-ACC', $skus, true) && !in_array('ZZ-PKR-PH', $skus, true) && in_array('ZZ-PKR-A', $skus, true));
    tc('carian tidak jumpa aksesori/telefon', $svc->pickerCatalog($staff, $rid, 'ZZ-PKR-ACC')['total'] === 0 && $svc->pickerCatalog($staff, $rid, 'Telefon')['total'] === 0);
    $html = FmRepairPages::partPicker($staff, $t, [], $cat, 'tok', 'grid', 'ZZ Pkr', 1);
    tc('butang jumlah stok + pop-up dipapar', str_contains($html, 'data-fm-dlg="fm-rq-' . $A[$b1] . '"') && str_contains($html, 'id="fm-rq-' . $A[$b1] . '"') && str_contains($html, 'stock_req'));
    tc('pop-up tunjuk stok Stor Utama', str_contains($html, '<dt>Stor Utama</dt><dd><strong>7</strong>') && str_contains($html, 'Tiada rekod'));
    $res = $svc->requestStock($staff, $rid, $A[$b1], 5, 'Segera');
    tc('permintaan berjaya', $res['ok'] === true && ($res['id'] ?? 0) > 0);
    $tr = $db->query('SELECT * FROM fm_v2_transfers WHERE id = ' . (int) $res['id'])->fetch();
    tc('dari Stor Utama ke cawangan tiket, status diminta', (int) $tr['from_branch'] === $store && (int) $tr['to_branch'] === $b1 && $tr['status'] === 'requested' && str_contains((string) $tr['note'], (string) $t['ticket_no']) && str_contains((string) $tr['note'], 'Segera'));
    $ti = $db->query('SELECT part_id, qty_requested FROM fm_v2_transfer_items WHERE transfer_id = ' . (int) $res['id'])->fetch();
    tc('baris permintaan ikut rekod Stor Utama', (int) $ti['part_id'] === $A[$store] && (int) $ti['qty_requested'] === 5);
    tc('item tiket tidak disentuh', (int) $db->query('SELECT COUNT(*) FROM fm_v2_repair_parts WHERE repair_id = ' . $rid)->fetchColumn() === 0);
    tc('kuantiti tidak sah ditolak', !$svc->requestStock($staff, $rid, $A[$b1], 0, '')['ok'] && !$svc->requestStock($staff, $rid, $A[$b1], 100001, '')['ok']);
    tc('item tiada di Stor Utama ditolak', !$svc->requestStock($staff, $rid, $N[$b1], 1, '')['ok']);
    tc('item cawangan lain ditolak', !$svc->requestStock($staff, $rid, $A[$store], 1, '')['ok']);
    $deny = false; try { $svc->requestStock($other, $rid, $A[$b1], 1, ''); } catch (FmForbidden) { $deny = true; }
    tc('staf cawangan lain tidak boleh minta untuk tiket ini', $deny || !($svc->requestStock($other, $rid, $A[$b1], 1, '')['ok'] ?? false));
    tc('nota terlalu panjang ditolak', !$svc->requestStock($staff, $rid, $A[$b1], 1, str_repeat('a', 151))['ok']);
    // V2.26.3 Teks kad: tiada kategori, waranti setahun + ACTIVE
    $db->exec("UPDATE fm_v2_items SET warranty_months = 12 WHERE sku = 'ZZ-PKR-N'");
    $db->exec("UPDATE fm_v2_items SET warranty_months = 6 WHERE sku = 'ZZ-PKR-ACC'");
    $htmlW = FmRepairPages::partPicker($staff, $t, [], $svc->pickerCatalog($staff, $rid, 'ZZ Pkr'), 'tok', 'grid', 'ZZ Pkr', 1);
    tc('waranti 12 bulan = Waranti setahun + ACTIVE; tiada = Tiada; kategori tidak dipapar', str_contains($htmlW, 'Waranti setahun <span class="fm-pill fm-ok fm-active-tag">ACTIVE</span>') && str_contains($htmlW, 'Waranti: Tiada') && !str_contains($htmlW, 'Waranti item:') && !str_contains($htmlW, 'ZZ-PKR-N · part'));
    tc('meta kod tanpa perkataan part', !preg_match('/ZZ-PKR-[A-Z]+( · [^<]*)? · part</', $htmlW));
    // V2.26 Tekan kad = tambah 1 unit; tekan berulang kali menggabung baris yang sama dan menghormati stok
    $htmlHit = FmRepairPages::partPicker($staff, $t, [], $svc->pickerCatalog($staff, $rid, 'ZZ Pkr'), 'tok', 'grid', 'ZZ Pkr', 1);
    tc('kad item ada stok = butang tambah seluruh kad; item habis tiada', str_contains($htmlHit, 'aria-label="Tambah ZZ Pkr Tiada Stor ke tiket"') && !str_contains($htmlHit, 'aria-label="Tambah ZZ Pkr Item A ke tiket"'));
    tc('butang Minta stok di luar borang tambah (tidak mencetuskan tambah)', !preg_match('/<form[^>]*fm-picker-hitform[^>]*>(?:(?!<\/form>).)*fm-pill-btn/s', $htmlHit));
    tc('tambah kali pertama dan kedua = satu baris kuantiti 2', $svc->addPart($staff, $rid, $N[$b1], 1)['ok'] && $svc->addPart($staff, $rid, $N[$b1], 1)['ok'] && count($svc->parts($rid)) === 1 && (int) $svc->parts($rid)[0]['qty'] === 2);
    tc('baris digabung masih hormati stok (3 sahaja)', $svc->addPart($staff, $rid, $N[$b1], 2)['ok'] === false && $svc->addPart($staff, $rid, $N[$b1], 1)['ok'] && (int) $svc->parts($rid)[0]['qty'] === 3 && $svc->addPart($staff, $rid, $N[$b1], 1)['ok'] === false);
} finally { $clean(); if (!$hadStore) $db->exec("DELETE FROM fm_v2_branches WHERE name = '" . FmParts::STORE_NAME . "'"); }
exit($fail === 0 ? 0 : 1);
