<?php
declare(strict_types=1);
require_once __DIR__ . '/repair.php';
function fm_navigation(string $role, bool $counter = false): array {
    $allowed = role_modules($role);
    if ($counter) $allowed[] = 'Kewangan';
    $all = [
        'repair'=>['Repair','Operasi'], 'pos'=>['Opay','Operasi'], 'inventory'=>['Inventori','Operasi'],
        'customers'=>['Pelanggan','Operasi'], 'warranty'=>['Waranti','Operasi'],
        'staff'=>['Staf & HR','Pengurusan'], 'attendance'=>['Kedatangan saya','Saya'], 'advance'=>['Advance & pinjaman', $role === 'owner' ? 'Pengurusan' : 'Saya', 'sub'], 'claim'=>['Claim staf', $role === 'owner' ? 'Pengurusan' : 'Saya', 'sub'], 'leave'=>['Cuti staf', $role === 'owner' ? 'Pengurusan' : 'Saya', 'sub'], 'complaint'=>['Aduan staf', $role === 'owner' ? 'Pengurusan' : 'Saya', 'sub'], 'sop'=>['SOP', $role === 'owner' ? 'Pengurusan' : 'Saya', 'sub'], 'tnc'=>['Terma & Syarat', $role === 'owner' ? 'Pengurusan' : 'Saya', 'sub'], 'finance'=>['Kewangan','Pengurusan'],
        'reports'=>[$role === 'admin' ? 'Laporan operasi' : 'Laporan','Pengurusan'], 'settings'=>['Tetapan','Pengurusan'],
    ];
    // Advance & pinjaman: semua peranan; bagi owner ia sub-menu di bawah Staf & HR.
    if ($role !== 'owner') unset($all['advance'][2], $all['claim'][2], $all['leave'][2], $all['complaint'][2], $all['sop'][2], $all['tnc'][2]);
    if ($role === 'owner') unset($all['attendance']);
    if ($counter) $all['finance'] = ['Kewangan', 'Pengurusan'];
    $saya = ['attendance', 'advance', 'claim', 'leave', 'complaint', 'sop', 'tnc'];
    // Akaun kaunter tidak perlu kumpulan menu Saya.
    if ($counter) { $all = array_diff_key($all, array_flip($saya)); }
    return array_filter($all, static fn(array $item, string $id): bool => in_array($item[0], $allowed, true) || (!$counter && in_array($id, ['attendance', 'advance', 'claim', 'leave', 'complaint', 'sop', 'tnc'], true) && in_array($role, ['owner', 'admin', 'staff'], true)), ARRAY_FILTER_USE_BOTH);
}
function fm_section(mixed $key, array $allowed, string $default): ?string {
    if ($key === null) return $default;
    return is_string($key) && array_key_exists($key, $allowed) ? $key : null;
}
function fm_staff_sections(): array {
    return ['personal'=>'Maklumat peribadi','employment'=>'Maklumat pekerjaan','contact'=>'Kontak & alamat','payroll'=>'Bank & gaji','education'=>'Pendidikan','documents'=>'Dokumen','access'=>'Akses sistem'];
}
/** Shared inventory links use the same permission checks as the original tabs. */
function fm_inventory_navigation(array $user): array {
    require_once __DIR__.'/repair.php';
    if (!fm_can($user,'parts.view')) return [];
    $links=['stock'=>['inventory.php','Stok']];
    // Matriks disembunyikan sementara atas arahan owner; route dan permission asal dikekalkan.
    // To restore the menu, re-enable the original owner-only link:
    // if (fm_can($user,'inventory.matrix')) $links['matrix']=['inventory.php?view=matrix','Matriks cawangan'];
    if (fm_can($user,'parts.receive')) {
        $links['purchases']=['inventory.php?view=purchase_new','Tambah Stok'];
        $links['stock_history']=['inventory.php?view=stock_history','Sejarah Stok Masuk'];
    }
    // Owner: Pembelian & Belanja ada di bawah menu Kewangan; admin (tiada menu Kewangan) kekal di sini.
    if (fm_can($user,'expense.manage') && ($user['role'] ?? '')!=='owner' && !fm_is_counter($user)) { $links['expenses']=['inventory.php?view=expense_new','Pembelian & Belanja']; $links['expense_unpaid']=['inventory.php?view=expense_unpaid','Belum bayar']; $links['pv']=['inventory.php?view=pv_list','Payment Voucher']; }
    $links['transfers']=['inventory.php?view=transfers','Minta Stok'];
    $links['rosak']=['inventory.php?view=rosak','Stok Rosak'];
    if (fm_can($user,'supplier.manage')) $links['suppliers']=['inventory.php?view=supplier_new','Supplier'];
    return $links;
}
/** Kepala resit: Reg No (fm_v2_settings) serta alamat dan telefon cawangan (fm_v2_branches), diedit owner di Tetapan. */
const FM_REG_NO = 'KT0390761-K';
/** Logo Fix Mobile (LOGO25.png, 144px) tertanam supaya tiada fail awam baharu; disajikan oleh dashboard.php?logo=1 selepas log masuk. */
const FM_LOGO_B64 = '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';
/** Tanda FM (F putih, M kuning) untuk butang sidebar yang dikecilkan; sama cara dengan logo, disajikan oleh dashboard.php?fmmark=1. */
const FM_MARK_B64 = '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';
function fm_serve_fmmark(): never {
    header('Content-Type: image/png'); header('Cache-Control: private, max-age=86400'); header('X-Content-Type-Options: nosniff');
    echo base64_decode(FM_MARK_B64); exit;
}
function fm_serve_logo(): never {
    header('Content-Type: image/png'); header('Cache-Control: private, max-age=86400'); header('X-Content-Type-Options: nosniff');
    echo base64_decode(FM_LOGO_B64); exit;
}
/** Pindah sekali alamat lama (fail JSON versi sebelumnya) ke database, jika fail masih ada. */
function fm_receipt_migrate_legacy(PDO $db): void {
    $f = (defined('FM_RUNTIME_DIR') ? FM_RUNTIME_DIR : __DIR__) . '/receipt-address.json';
    if (!is_file($f)) return;
    $d = json_decode((string) @file_get_contents($f), true);
    if (is_array($d)) {
        $up = $db->prepare('UPDATE fm_v2_branches SET address=?, phone=? WHERE id=?');
        foreach ($d as $id => $text) {
            if (!is_string($text) || !ctype_digit((string) $id)) continue;
            $lines = array_values(array_filter(array_map('trim', explode("\n", str_replace("\r", '', $text))), static fn($l) => $l !== ''));
            $phone = ''; if ($lines && preg_match('/^[0-9+ -]{7,}$/', end($lines))) $phone = (string) array_pop($lines);
            $up->execute([mb_substr(implode(', ', $lines), 0, 255) ?: null, mb_substr($phone, 0, 30) ?: null, (int) $id]);
        }
    }
    @rename($f, $f . '.migrated');
}
/** @return array{reg_no:string,address:string,phone:string} */
function fm_receipt_info(int $branchId): array {
    $reg = FM_REG_NO; $addr = ''; $phone = '';
    try {
        $db = db(); fm_receipt_migrate_legacy($db);
        $v = $db->query("SELECT value FROM fm_v2_settings WHERE name='reg_no'")->fetchColumn();
        if (is_string($v) && trim($v) !== '') $reg = trim($v);
        $st = $db->prepare('SELECT address, phone FROM fm_v2_branches WHERE id=?'); $st->execute([$branchId]);
        if ($r = $st->fetch()) { $addr = trim((string) $r['address']); $phone = trim((string) $r['phone']); }
    } catch (Throwable $ex) { error_log('Fix Mobile receipt header: ' . $ex->getMessage()); }
    return ['reg_no' => $reg, 'address' => $addr, 'phone' => $phone];
}
/** Kod QR tetap ke pautan FIXMOBILE GENG (matriks 29x29 pra-jana, tiada pustaka/fail baharu). */
const FM_GENG_QR = [
    '11111110111101110111101111111',
    '10000010101111001100101000001',
    '10111010001100001010101011101',
    '10111010111110110100001011101',
    '10111010011010101011001011101',
    '10000010001101011001101000001',
    '11111110101010101010101111111',
    '00000000110010011101000000000',
    '10110111001011010110001001011',
    '11010101100001110011011110001',
    '10111110110001001010011000110',
    '01110000010100001011010110001',
    '11100011000010110101100001100',
    '00101000100100101101001000111',
    '11110110110011011011101000111',
    '00101101101100101000111000010',
    '10100111001100111011110011010',
    '01001000000110101100100101110',
    '10100111001011111100011110100',
    '00111000101111100101010110100',
    '01010011011101101110111111100',
    '00000000111100011010100011111',
    '11111110101110110011101011010',
    '10000010101011110011100011001',
    '10111010010000001010111110101',
    '10111010110110000001110111010',
    '10111010110100000110000100101',
    '10000010010101010110101001010',
    '11111110111101000111100000010',
];
const FM_GENG_URL = 'https://fixmobile.my/fixgeng';

/** SVG QR sebaris (atribut sahaja, selamat dengan CSP). */
function fm_geng_qr_svg(): string
{
    $d = '';
    foreach (FM_GENG_QR as $y => $row) {
        $x = 0;
        $n = strlen($row);
        while ($x < $n) {
            if ($row[$x] === '1') {
                $e = $x;
                while ($e < $n && $row[$e] === '1') {
                    $e++;
                }
                $d .= 'M' . $x . ' ' . $y . 'h' . ($e - $x) . 'v1h-' . ($e - $x) . 'z';
                $x = $e;
            } else {
                $x++;
            }
        }
    }
    return '<svg class="fm-geng-qr" viewBox="-2 -2 33 33" shape-rendering="crispEdges" role="img" aria-label="Kod QR FIXMOBILE GENG"><rect x="-2" y="-2" width="33" height="33" fill="#fff"/><path d="' . $d . '" fill="#000"/></svg>';
}

/** Blok FIXMOBILE GENG + voucher RM10 (susun atur B). Sah 7 hari dari tarikh resit. */
function fm_receipt_voucher_html(int $receiptTs): string
{
    $until = date('d/m/Y', $receiptTs + 7 * 86400);
    $steps = '<ol><li>Sila daftar dan login</li><li>REPAIR HISTORY, Pilih Invoice yang berkaitan</li><li>Klik VIEW dan tekan butang ACTIVE</li><li>Sila aktifkan dalam masa seminggu</li></ol>';
    return '<section class="fm-geng"><h3>FIXMOBILE GENG</h3><b class="fm-geng-t">Jom Lanjutkan Waranti di Pointshop</b><div class="fm-geng-row">' . fm_geng_qr_svg() . $steps . '</div>'
        . '<p class="fm-geng-url">' . FM_GENG_URL . '</p><div class="fm-geng-cut">sila potong di sini</div>'
        . '<div class="fm-vch"><div class="fm-vch-top"><b>VOUCHER</b><span>RM10</span></div>'
        . '<p><b>Sah sehingga ' . e($until) . '</b> · min. repair RM 50.00</p></div>'
        . '<div class="fm-vch-terms"><b>Terma &amp; Syarat :</b><ol><li>Pihak kami berhak untuk menukarkan baucer ini dalam bentuk diskaun atau item yang bersesuaian.</li>'
        . '<li>Baucer ini sah SATU minggu selepas ' . e($until) . '</li><li>RM 50.00 Minimum repair untuk ditebus.</li></ol></div></section>';
}

/** Kepala resit rasmi ikut kepala surat: nama syarikat, Reg No, Cawangan, alamat, telefon (tebal). */
function fm_receipt_header_html(int $branchId, string $branchName, ?array $info = null): string {
    $i = $info ?? fm_receipt_info($branchId);
    $h = '<header class="fm-pr-brand fm-pr-logo"><img class="fm-pr-img" src="dashboard.php?logo=1" alt="" width="53" height="51"><div class="fm-pr-txt"><b>FIX MOBILE SALE &amp; SERVICE</b><span>Reg No : ' . e($i['reg_no']) . '</span><span>Cawangan : ' . e($branchName) . '</span>';
    if ($i['address'] !== '') $h .= '<span class="fm-pr-addr">' . e($i['address']) . '</span>';
    if ($i['phone'] !== '') $h .= '<span class="fm-pr-tel">' . e($i['phone']) . '</span>';
    return $h . '</div></header>';
}
/** Tambah cawangan baharu (owner sahaja): baris cawangan + baris stok qty 0 bagi semua item aktif, dalam satu transaksi. @return array{ok:true,id:int}|array{ok:false,error:string} */
function fm_branch_create(PDO $db, array $u, ?string $name, ?string $addr, ?string $phone): array {
    if (($u['role'] ?? null) !== 'owner') return ['ok' => false, 'error' => 'Akses ditolak.'];
    if ($name === null || mb_strlen($name) < 2 || mb_strlen($name) > 100 || preg_match('/[\x00-\x1F\x7F]/', $name)) return ['ok' => false, 'error' => 'Nama cawangan 2 hingga 100 aksara diperlukan.'];
    if ($addr === null || mb_strlen($addr) > 255 || $phone === null || mb_strlen($phone) > 30 || ($phone !== '' && !preg_match('/^[0-9+ -]{7,30}$/', $phone))) return ['ok' => false, 'error' => 'Semak alamat (maksimum 255 aksara) dan telefon (nombor sahaja, 7-30 aksara).'];
    $db->beginTransaction();
    try {
        $q = $db->prepare('SELECT 1 FROM fm_v2_branches WHERE LOWER(name) = LOWER(?) FOR UPDATE');
        $q->execute([$name]);
        if ($q->fetchColumn()) { $db->rollBack(); return ['ok' => false, 'error' => 'Cawangan "' . $name . '" sudah ada.']; }
        $db->prepare('INSERT INTO fm_v2_branches (name, active, address, phone) VALUES (?, 1, ?, ?)')->execute([$name, $addr === '' ? null : $addr, $phone === '' ? null : $phone]);
        $id = (int) $db->lastInsertId();
        $db->prepare('INSERT INTO fm_v2_parts (branch_id, item_id, qty) SELECT ?, i.id, 0 FROM fm_v2_items i WHERE i.active = 1')->execute([$id]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('Fix Mobile branch create failed');
        return ['ok' => false, 'error' => 'Gagal menambah cawangan. Cuba lagi.'];
    }
    return ['ok' => true, 'id' => $id];
}
function fm_settings_page(array $u): string {
    $err = ''; $ok = isset($_GET['saved']); $db = db();
    fm_receipt_migrate_legacy($db);
    $rows = $db->query('SELECT id,name,address,phone FROM fm_v2_branches WHERE active=1 ORDER BY name')->fetchAll();
    $byId = []; foreach ($rows as $r) $byId[(int) $r['id']] = $r;
    $sel = (int) ($_GET['cawangan'] ?? 0);
    if (!isset($byId[$sel])) { $sel = 0; foreach ($rows as $r) if (trim((string) $r['address']) !== '') { $sel = (int) $r['id']; break; } if (!$sel && $rows) $sel = (int) $rows[0]['id']; }
    $clean = static fn($v): ?string => is_string($v) ? trim(preg_replace('/\s+/', ' ', $v) ?? '') : null;
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $act = $_POST['act'] ?? '';
        if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Sesi tidak sah. Muat semula halaman.';
        elseif ($act === 'reg') {
            $reg = $clean($_POST['reg_no'] ?? null);
            if ($reg === null || $reg === '' || mb_strlen($reg) > 40) $err = 'Reg No diperlukan (maksimum 40 aksara).';
            else { try { $db->prepare("INSERT INTO fm_v2_settings (name,value) VALUES ('reg_no',?) ON DUPLICATE KEY UPDATE value=VALUES(value)")->execute([$reg]); } catch (Throwable $ex) { error_log('Fix Mobile settings save failed'); $err = 'Gagal menyimpan. Cuba lagi.'; } }
        } elseif ($act === 'newbranch') {
            $res = fm_branch_create($db, $u, $clean($_POST['name'] ?? null), $clean($_POST['address'] ?? null), $clean($_POST['phone'] ?? null));
            if ($res['ok']) { header('Location: dashboard.php?module=settings&cawangan=' . (int) $res['id'] . '&saved=newbranch', true, 303); exit; }
            $err = $res['error'];
        } elseif ($act === 'branch') {
            $id = (int) ($_POST['branch_id'] ?? 0); $a = $clean($_POST['address'] ?? null); $t = $clean($_POST['phone'] ?? null);
            if (!isset($byId[$id])) $err = 'Cawangan tidak sah.';
            elseif ($a === null || $t === null || mb_strlen($a) > 255 || mb_strlen($t) > 30 || ($t !== '' && !preg_match('/^[0-9+ -]{7,30}$/', $t))) { $err = 'Semak alamat (maksimum 255 aksara) dan telefon (nombor sahaja, 7-30 aksara).'; $sel = $id; }
            else { $sel = $id; try { $db->prepare('UPDATE fm_v2_branches SET address=?, phone=? WHERE id=?')->execute([$a === '' ? null : $a, $t === '' ? null : $t, $id]); } catch (Throwable $ex) { error_log('Fix Mobile settings save failed'); $err = 'Gagal menyimpan. Cuba lagi.'; } }
        } elseif ($act === 'pointrules' || $act === 'pointreset') {
            require_once __DIR__ . '/staff.php';
            if ($act === 'pointreset') { try { FmStaffPoints::resetRules($db); } catch (Throwable $ex) { error_log('Fix Mobile point rules reset failed'); $err = 'Gagal menetap semula.'; } }
            else {
                $v = FmStaffPoints::validate(array_map(static fn ($x) => is_string($x) ? $x : '', $_POST));
                $cu = FmStaffPoints::validateCustom($_POST);
                if (!$v['ok']) $err = $v['error'];
                elseif (!$cu['ok']) $err = $cu['error'];
                else { try { FmStaffPoints::saveRules($db, $v['values']); FmStaffPoints::saveCustom($db, $cu['list']); } catch (Throwable $ex) { error_log('Fix Mobile point rules save failed'); $err = 'Gagal menyimpan. Cuba lagi.'; } }
            }
        } elseif ($act === 'techcap' && ($u['role'] ?? '') === 'owner') {
            require_once __DIR__ . '/repair.php';
            $ids = array_map('intval', $db->query("SELECT id FROM fm_v2_users WHERE role IN ('staff','admin') AND active = 1")->fetchAll(PDO::FETCH_COLUMN));
            $in = is_array($_POST['cap'] ?? null) ? $_POST['cap'] : [];
            foreach ($in as $k => $v) { if (!in_array((int) $k, $ids, true) || !is_string($v) || !preg_match('/^\d{0,4}$/D', trim($v))) { $err = 'Had point: nombor bulat 0 hingga 9999 (kosong = tiada had).'; break; } }
            if ($err === '') { try { foreach ($in as $k => $v) FmRepair::setTechCap($db, (int) $k, (int) trim($v)); } catch (Throwable $ex) { error_log('Fix Mobile tech cap save failed'); $err = 'Gagal menyimpan. Cuba lagi.'; } }
        } elseif ($act === 'menus' && ($u['role'] ?? '') === 'owner') {
            try { fm_menu_save($db, $_POST); } catch (Throwable $ex) { error_log('Fix Mobile menu save failed'); $err = 'Gagal menyimpan. Cuba lagi.'; }
        } else $err = 'Permintaan tidak sah.';
        if ($err === '') { header('Location: dashboard.php?module=settings&tab=' . ($act === 'techcap' || str_starts_with((string) $act, 'point') ? 'staf' : ($act === 'menus' ? 'menu' : 'cawangan')) . '&cawangan=' . $sel . ($act === 'techcap' ? '&capb=' . (int) ($_POST['capb'] ?? 0) . '&cappg=' . max(1, (int) ($_POST['cappg'] ?? 1)) : '') . '&saved=' . ($act === 'reg' ? 'reg' : (str_starts_with((string) $act, 'point') ? 'point' : ($act === 'techcap' ? 'techcap' : ($act === 'menus' ? 'menus' : 'branch')))), true, 303); exit; }
    }
    $reg = fm_receipt_info(0)['reg_no']; $cur = $byId[$sel] ?? ['id' => 0, 'name' => '', 'address' => '', 'phone' => ''];
    $addr = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $err !== '' && isset($_POST['address']) ? (string) $_POST['address'] : (string) $cur['address'];
    $tel = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $err !== '' && isset($_POST['phone']) ? (string) $_POST['phone'] : (string) $cur['phone'];
    $isOwner = ($u['role'] ?? '') === 'owner';
    $tabs = ['cawangan' => 'Syarikat & Cawangan'] + ($isOwner ? ['staf' => 'Staf, Point & Komisen', 'menu' => 'Menu & Akses'] : []);
    $tab = (string) ($_GET['tab'] ?? 'cawangan'); if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') { $pa = (string) ($_POST['act'] ?? ''); $tab = $pa === 'techcap' || str_starts_with($pa, 'point') ? 'staf' : ($pa === 'menus' ? 'menu' : 'cawangan'); }
    if (!isset($tabs[$tab])) $tab = 'cawangan';
    $h = '<p class="kicker">FIX MOBILE / TESTING</p><h2>Tetapan</h2><nav class="fm-rtabs fm-set-tabs" aria-label="Kategori tetapan">';
    foreach ($tabs as $k => $lbl) $h .= '<a class="' . ($k === $tab ? ' is-on' : '') . '" href="dashboard.php?module=settings&amp;tab=' . $k . '&amp;cawangan=' . $sel . '"' . ($k === $tab ? ' aria-current="page"' : '') . '>' . e($lbl) . '</a>';
    $h .= '</nav>';
    if ($ok) $h .= '<p class="fm-notice">' . ($_GET['saved'] === 'reg' ? 'Reg No disimpan.' : ($_GET['saved'] === 'menus' ? 'Menu disimpan.' : ($_GET['saved'] === 'techcap' ? 'Had point technician disimpan.' : ($_GET['saved'] === 'point' ? 'Point & komisen disimpan.' : ($_GET['saved'] === 'newbranch' ? 'Cawangan baharu ditambah (stok 0 bagi semua item). <a href="staff.php?new=1&amp;kaunter=1&amp;branch=' . $sel . '">Seterusnya: cipta akaun kaunter &rarr;</a>' : 'Alamat dan telefon disimpan.')))))  . '</p>';
    if ($err !== '') $h .= '<p class="error" role="alert">' . e($err) . '</p>';
    if ($tab === 'staf') return $h . fm_tech_cap_section() . fm_point_rules_section();
    if ($tab === 'menu') return $h . fm_menu_section();
    $h .= '<section class="panel fm-repair fm-settings"><h3>Kepala resit</h3><p class="muted small">Dipaparkan di kepala resit Repair, invois Repair dan resit Opay.</p>';
    $h .= '<form method="post" action="dashboard.php?module=settings&amp;cawangan=' . $sel . '" class="fm-set-reg"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="act" value="reg"><label>Reg No syarikat<input name="reg_no" maxlength="40" required value="' . e($reg) . '" data-fm-prev-src="reg"></label><button type="submit">Simpan Reg No</button></form>';
    $h .= '<form method="get" action="dashboard.php" class="fm-set-pick" data-fm-auto><input type="hidden" name="module" value="settings"><input type="hidden" name="tab" value="cawangan"><label>Cawangan<select name="cawangan">';
    foreach ($rows as $r) $h .= '<option value="' . (int) $r['id'] . '"' . ((int) $r['id'] === $sel ? ' selected' : '') . '>' . e($r['name']) . '</option>';
    $h .= '</select></label><noscript><button type="submit">Papar</button></noscript></form>';
    $h .= '<div class="fm-set-split"><form method="post" action="dashboard.php?module=settings&amp;cawangan=' . $sel . '"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="act" value="branch"><input type="hidden" name="branch_id" value="' . (int) $cur['id'] . '">'
        . '<label>Alamat<textarea name="address" rows="3" maxlength="255" placeholder="No., jalan, poskod, bandar, negeri" data-fm-prev-src="address">' . e($addr) . '</textarea></label>'
        . '<label>No. telefon<input name="phone" maxlength="30" inputmode="tel" value="' . e($tel) . '" data-fm-prev-src="phone"></label>'
        . '<p class="muted small">Kosongkan alamat dan telefon jika tidak mahu dipaparkan (cth. Stor Utama).</p><button type="submit">Simpan</button></form>'
        . '<div class="fm-set-prev"><span>Pratonton resit</span><div class="fm-pr"><header class="fm-pr-brand fm-pr-logo"><img class="fm-pr-img" src="dashboard.php?logo=1" alt="" width="53" height="51"><div class="fm-pr-txt"><b>FIX MOBILE SALE &amp; SERVICE</b><span>Reg No : <i data-fm-prev="reg">' . e($reg) . '</i></span><span>Cawangan : ' . e((string) $cur['name']) . '</span><span class="fm-pr-addr" data-fm-prev="address"' . (trim($addr) === '' ? ' hidden' : '') . '>' . e(trim($addr)) . '</span><span class="fm-pr-tel" data-fm-prev="phone"' . (trim($tel) === '' ? ' hidden' : '') . '>' . e(trim($tel)) . '</span></div></header></div></div></div></section>';
    if ($isOwner) $h .= '<p class="muted small">Lokasi Check In cawangan kini di <a href="attendance.php?t=tetapan&amp;s=lokasi">Kehadiran &rarr; Tetapan &rarr; Lokasi tag (GPS)</a>.</p>';
    $h .= '<section class="panel fm-repair fm-settings fm-newbranch"><h3>Tambah cawangan</h3><p class="muted small">Cawangan baharu terus muncul dalam pilihan cawangan, stok dan pindah stok. Baris stok (qty 0) dicipta untuk semua item aktif. Selepas itu cipta akaun kaunter di Staf &amp; HR.</p>'
        . '<form method="post" action="dashboard.php?module=settings"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="act" value="newbranch">'
        . '<label>Nama cawangan<input name="name" required minlength="2" maxlength="100" autocomplete="off"' . (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['act'] ?? '') === 'newbranch' ? ' value="' . e((string) ($_POST['name'] ?? '')) . '"' : '') . '></label>'
        . '<label>Alamat (pilihan)<textarea name="address" rows="2" maxlength="255" placeholder="No., jalan, poskod, bandar, negeri"></textarea></label>'
        . '<label>No. telefon (pilihan)<input name="phone" maxlength="30" inputmode="tel"></label>'
        . '<button type="submit">Tambah cawangan</button></form></section>';
    return $h;
}
/** Tetapan > Had point technician: jadual seperti sistem lama (No, Technician, Cawangan, Had point, Point aktif). Juruteknik sahaja, penapis cawangan. */
function fm_tech_cap_section(): string {
    require_once __DIR__ . '/repair.php';
    $db = db(); $caps = FmRepair::techCaps($db);
    $branches = $db->query('SELECT id, name FROM fm_v2_branches WHERE active = 1 ORDER BY name')->fetchAll();
    $f = (int) ($_GET['capb'] ?? 0);
    require_once __DIR__ . '/staff.php';
    $xtech = implode(',', array_merge([0], array_map('intval', array_keys(array_filter(FmStaffProfiles::extraPositions($db), static fn ($c) => in_array('technician', $c, true))))));
    $q = "SELECT u.id, u.username, COALESCE(NULLIF(sp.first_name, ''), u.username) AS dname, b.name AS branch FROM fm_v2_users u JOIN fm_v2_staff_profiles sp ON sp.user_id = u.id AND (sp.position = 'technician' OR u.id IN (" . $xtech . ")) LEFT JOIN fm_v2_branches b ON b.id = u.branch_id WHERE u.role IN ('staff','admin') AND u.active = 1" . ($f > 0 ? ' AND u.branch_id = ' . $f : '') . ' ORDER BY b.name, u.username';
    $rows = $db->query($q)->fetchAll();
    require_once __DIR__ . '/repair-pages.php';
    $per = 5; $total = count($rows); $pages = max(1, (int) ceil($total / $per)); $pg = min($pages, max(1, (int) ($_GET['cappg'] ?? 1)));
    $rows = array_slice($rows, ($pg - 1) * $per, $per);
    $pts = (new FmRepair($db))->activePoints(array_map(static fn ($r) => (int) $r['id'], $rows));
    $opt = '<option value="0">Semua cawangan</option>';
    foreach ($branches as $br) $opt .= '<option value="' . (int) $br['id'] . '"' . ((int) $br['id'] === $f ? ' selected' : '') . '>' . e((string) $br['name']) . '</option>';
    $h = '<section class="panel fm-repair fm-settings fm-techcap"><h3>Had point technician</h3><p class="muted small">Jumlah maksimum point tiket aktif (belum siap) bagi setiap technician. Bila penuh, namanya dikunci dalam dropdown tiket (owner/admin boleh langkau dengan sebab). Kosong = tiada had. Point aktif merah bila sudah 60% ke atas.</p>'
        . '<form method="get" action="dashboard.php" class="fm-cap-filter" data-fm-auto><input type="hidden" name="module" value="settings"><input type="hidden" name="tab" value="staf"><label>Cawangan<select name="capb">' . $opt . '</select></label><button type="submit" class="ghost">Tapis</button></form>'
        . '<form method="post" action="dashboard.php?module=settings"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="act" value="techcap"><input type="hidden" name="capb" value="' . $f . '"><input type="hidden" name="cappg" value="' . $pg . '">'
        . '<table class="fm-cap-tbl"><thead><tr><th>No</th><th>Technician</th><th>Cawangan</th><th class="num">Had point</th><th class="num">Point aktif</th></tr></thead><tbody>';
    if (!$rows) $h .= '<tr><td colspan="5" class="muted">Tiada staf berjawatan Juruteknik.</td></tr>';
    $n = ($pg - 1) * $per;
    foreach ($rows as $r) {
        $id = (int) $r['id']; $cap = $caps[$id] ?? 0; $p = $pts[$id] ?? 0;
        $hot = $cap > 0 && $p * 100 >= $cap * 60;
        $h .= '<tr><td>' . ++$n . '</td><td>' . e((string) $r['dname']) . '</td><td>' . e((string) ($r['branch'] ?? '')) . '</td><td class="num"><input name="cap[' . $id . ']" inputmode="numeric" maxlength="4" aria-label="Had point ' . e((string) $r['dname']) . '" value="' . ($cap > 0 ? $cap : '') . '"></td><td class="num' . ($hot ? ' fm-cap-hot' : '') . '">' . $p . '</td></tr>';
    }
    $h .= '</tbody></table><button type="submit">Simpan had point</button></form>';
    if ($pages > 1) $h .= FmRepairPages::roundPager($pg, $pages, $total, 'technician', static fn (int $n): string => 'dashboard.php?' . http_build_query(['module' => 'settings', 'tab' => 'staf', 'capb' => $f, 'cappg' => $n]));
    return $h . '</section>';
}
/** Tetapan > Point & komisen: owner ubah nilai formula point tiket dan jadual komisen harian. */
function fm_point_rules_section(): string {
    require_once __DIR__ . '/staff.php';
    $R = FmStaffPoints::rules(db());
    $f = static fn (string $k, string $label, string $hint = ''): string => '<label>' . e($label) . '<input name="' . e($k) . '" inputmode="numeric" maxlength="6" required value="' . e((string) $R[$k]) . '"></label>' . ($hint !== '' ? '' : '');
    $h = '<section class="panel fm-repair fm-settings fm-pointrules"><h3>Point &amp; komisen</h3><p class="muted small">Nilai formula point tiket Complete (jualan RM = alat + upah) dan jadual komisen harian. Kad Point staf dikira semula ikut nilai di sini.</p>'
        . '<form method="post" action="dashboard.php?module=settings"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="act" value="pointrules">';
    $pin = static fn (string $k, string $aria) => '<input name="' . e($k) . '" inputmode="numeric" maxlength="6" required aria-label="' . e($aria) . '" value="' . e((string) $R[$k]) . '">';
    $tr = static fn (string $label, string $thr, string $pt) => '<div class="fm-sc-row"><b>' . e($label) . '</b><span>&ge; RM' . $pin($thr, $label . ' RM') . ' &rarr; ' . $pin($pt, $label . ' point') . ' pt</span></div>';
    $h .= '<fieldset class="fm-sc"><legend>Point tiket ikut jualan (RM)</legend><p class="muted small">Jualan di bawah paras 1 = 0 point. Dipakai bila tiada special case yang sepadan.</p>' . $tr('Paras 1 (minimum dapat point)', 'mid_min', 'p1') . $tr('Paras 2', 't2_min', 'p2') . $tr('Paras 3', 't3_min', 'p3') . '</fieldset>';
    $in = static fn (string $k, string $p, string $label, array $R): string => '<input name="sc_' . $k . '_' . $p . '" inputmode="numeric" maxlength="6" required aria-label="' . e($label . ' ' . $p) . '" value="' . e((string) $R['sc_' . $k . '_' . $p]) . '">';
    $h .= '<fieldset class="fm-sc"><legend>Point special case</legend><p class="muted small">Jualan RM (alat + upah). Jika nama kerosakan/pakej sepadan, point ini dipakai menggantikan formula biasa. Jualan di bawah &quot;min&quot; = 0 point.</p>';
    foreach (FmStaffPoints::SPECIAL as $k => [$label]) {
        $h .= '<div class="fm-sc-row"><b>' . e($label) . '</b><span>&ge; RM' . $in($k, 'thr', $label, $R) . ' &rarr; ' . $in($k, 'hi', $label, $R) . ' pt</span><span class="muted">bawah &rarr; ' . $in($k, 'lo', $label, $R) . ' pt</span><span class="muted">min RM' . $in($k, 'min', $label, $R) . '</span></div>';
    }
    $cinp = static fn (string $n, string $v, string $cls = ''): string => '<input name="cu_' . $n . '[]"' . ($cls !== '' ? ' class="' . $cls . '"' : ' inputmode="numeric" maxlength="6"') . ' value="' . e($v) . '">';
    $rows = FmStaffPoints::customList(db());
    $rows[] = ['label' => '', 'kw' => [], 'min' => 0, 'thr' => 0, 'hi' => 0, 'lo' => 0];
    $h .= '<p class="fm-sc-new muted small">Special case baru: isi nama dan kata kunci (dipadankan dengan nama kerosakan/pakej, dipisah koma). Kosongkan nama untuk membuang. Simpan untuk menambah baris kosong seterusnya.</p>';
    foreach ($rows as $c) {
        $h .= '<div class="fm-sc-row fm-sc-custom"><span>' . $cinp('label', (string) $c['label'], 'fm-sc-name') . '</span><span class="muted">kata kunci ' . $cinp('kw', implode(',', (array) $c['kw']), 'fm-sc-kw') . '</span><span>&ge; RM' . $cinp('thr', (string) $c['thr']) . ' &rarr; ' . $cinp('hi', (string) $c['hi']) . ' pt</span><span class="muted">bawah &rarr; ' . $cinp('lo', (string) $c['lo']) . ' pt</span><span class="muted">min RM' . $cinp('min', (string) $c['min']) . '</span></div>';
    }
    $h .= '</fieldset>';
    $h .= '<fieldset><legend>Tolak point bila refund (RM)</legend>' . $f('ref1_max', 'Refund hingga (RM)') . $f('ref1', 'Tolak point') . $f('ref2_max', 'Refund hingga (RM) tahap 2') . $f('ref2', 'Tolak point tahap 2') . $f('ref3_max', 'Refund hingga (RM) tahap 3') . $f('ref3', 'Tolak point tahap 3') . $f('ref4', 'Tolak point bagi refund lebih besar') . '</fieldset>';
    $h .= '<fieldset><legend>Komisen harian Tahap 1</legend>' . $f('lama_free', 'Point wajib setiap hari (tiada komisen)') . '<label>Komisen RM bagi point ke-(wajib+1), +2 ... (dipisah koma, jumlah hari itu)<input name="lama_list" maxlength="130" required value="' . e((string) $R['lama_list']) . '"></label>' . $f('lama_step', 'Selepas senarai: tambah RM setiap point') . '</fieldset>';
    $h .= '<fieldset><legend>Komisen harian Tahap 2</legend>' . $f('baru_free', 'Point wajib setiap hari (tiada komisen)') . $f('baru_step', 'RM bagi setiap point selepas wajib') . '</fieldset>';
    $h .= '<button type="submit">Simpan point &amp; komisen</button></form>'
        . '<form method="post" action="dashboard.php?module=settings" class="fm-pr-reset"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="act" value="pointreset"><button type="submit" class="ghost">Tetapkan semula ke nilai asal</button></form></section>';
    return $h;
}
/** V2.228 Ikon sidebar (garis, warna ikut teks) supaya sidebar boleh dikecilkan kepada ikon sahaja. */
function fm_nav_icon(string $id): string {
    $p = [
        'home' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'repair' => '<path d="M14.7 6.3a4 4 0 0 0-5 5L3 18l3 3 6.7-6.7a4 4 0 0 0 5-5l-2.5 2.5-2.4-.6-.6-2.4z"/>',
        'pos' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>',
        'inventory' => '<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/>',
        'customers' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.5-6 8-6s8 2 8 6"/>',
        'warranty' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'staff' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 13h18"/>',
        'attendance' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'advance' => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="3"/>',
        'claim' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
        'leave' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'complaint' => '<path d="M21 12a8 8 0 0 1-11.5 7.2L3 21l1.8-5.5A8 8 0 1 1 21 12z"/>',
        'sop' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
        'tnc' => '<path d="M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2z"/><path d="M4 21V5M8 7h7"/>',
        'reports' => '<path d="M4 21V11M10 21V3M16 21v-8M3 21h18"/>',
        'settings' => '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
        'finance' => '<path d="M3 7a2 2 0 0 1 2-2h14v4"/><path d="M3 7v10a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-3"/><path d="M21 9h-5a2 2 0 0 0 0 4h5z"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'collapse' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16"/>',
    ];
    return '<span class="fm-ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false">' . ($p[$id] ?? '<circle cx="12" cy="12" r="8"/>') . '</svg></span>';
}
function fm_shell_start(array $user, string $active, string $title, string $inventoryTab = ''): void {
    $menu = fm_navigation($user['role'], fm_is_counter($user));
    $mg = fm_menu_group($user); $menuOff = $mg !== null ? fm_menu_off($mg) : [];
    if ($menuOff) $menu = array_filter($menu, static fn($item, $id) => !in_array(FM_MENU_IDS[$id] ?? '', $menuOff, true), ARRAY_FILTER_USE_BOTH);
    ?>
<?php if (in_array($user['role'] ?? '', ['staff', 'admin'], true) && !fm_is_counter($user)): ?><div hidden data-fm-track data-csrf="<?=e(csrf())?>"></div><?php endif; ?>
<?php $fmCol = ($_COOKIE['fm_sb'] ?? '') === '1'; ?><div class="fm-shell<?=$fmCol?' is-collapsed':''?>"><aside class="fm-sidebar"><div class="fm-brandrow"><div class="brand">FIX <b>MOBILE</b><small>BUSINESS MANAGEMENT</small></div><span class="fm-mono" aria-hidden="true">FM</span><button type="button" class="fm-collapse" data-fm-collapse aria-label="Kecilkan sidebar" aria-expanded="<?=$fmCol?'false':'true'?>" title="Kecilkan / besarkan sidebar"><?=fm_nav_icon('collapse')?></button></div><details open class="fm-menu"><summary>Menu sistem</summary><nav aria-label="Menu utama"><a href="dashboard.php" title="Dashboard" class="fm-link<?=$active==='home'?' is-active':''?>"<?=$active==='home'?' aria-current="page"':''?>><?=fm_nav_icon('home')?><span class="fm-lbl">Dashboard</span></a>
<?php foreach (['Operasi','Pengurusan','Saya'] as $group): $items = array_filter($menu, static fn($item)=>$item[1]===$group); if (!$items) continue; ?>
<p class="fm-group"><?=e($group)?></p><?php foreach ($items as $id=>$item): $url=$id==='attendance'?'attendance.php':($id==='advance'?'advance.php':($id==='sop'?'complaint.php?view=sop':($id==='tnc'?'complaint.php?view=tnc':($id==='claim'?'claim.php':($id==='leave'?'leave.php':($id==='complaint'?'complaint.php':($id==='staff'?'staff.php':($id==='repair'?'repair.php':($id==='inventory'?'inventory.php':($id==='warranty'?'repair.php?view=warranty':($id==='pos'?($user['role']==='owner'?'pos.php?view=sales':'pos.php'):'dashboard.php?module='.$id))))))))))); ?>
<?php if (isset($item[2])) continue; // sub-item: dipaparkan di bawah induknya ?>
<?php
$children=null; $label=$item[0];
if ($id==='inventory') { $children=[]; foreach (fm_inventory_navigation($user) as $key=>[$href,$lbl]) $children[]=[$href,$lbl,$active==='inventory'&&($inventoryTab===$key||($inventoryTab===''&&$key==='stock'))]; $label='Inventori'; }
elseif ($id==='finance' && fm_is_counter($user)) $children=[['repair.php?view=paid','Invois dibayar',$active==='repair_paid'],['inventory.php?view=expense_new','Pembelian & Belanja',$active==='inventory'&&$inventoryTab==='expenses'],['inventory.php?view=expense_unpaid','Belum bayar',$active==='inventory'&&$inventoryTab==='expense_unpaid'],['inventory.php?view=pv_list','Payment Voucher',$active==='inventory'&&$inventoryTab==='pv'],['inventory.php?view=cash_deposit','Cash Deposit',$active==='inventory'&&$inventoryTab==='cash_deposit']];
elseif ($id==='finance' && $user['role']==='owner') $children=[['dashboard.php?module=finance','Ringkasan kewangan',$active==='finance'],['inventory.php?view=expense_new','Pembelian & Belanja',$active==='inventory'&&$inventoryTab==='expenses'],['inventory.php?view=expense_unpaid','Belum bayar',$active==='inventory'&&$inventoryTab==='expense_unpaid'],['inventory.php?view=pv_list','Payment Voucher',$active==='inventory'&&$inventoryTab==='pv'],['inventory.php?view=cash_deposit','Cash Deposit',$active==='inventory'&&$inventoryTab==='cash_deposit'],['inventory.php?view=cash_daily','Cash Harian',$active==='inventory'&&$inventoryTab==='cash_daily']];
elseif ($id==='reports') { $rr=$_GET['r'] ?? ''; $sth=$active==='reports'&&($_GET['t'] ?? '')==='laporan'; $stp=$active==='reports'&&$rr==='profit'; $stf=$active==='reports'&&$rr==='fin'; $sop=$active==='reports'&&!$sth&&!$stp&&!$stf; $children=[['dashboard.php?module=reports&r=ops','Laporan operasi',$sop]]; if ($user['role']==='owner') { $children[]=['dashboard.php?module=reports&r=profit','Laporan untung rugi',$stp]; $children[]=['dashboard.php?module=reports&r=fin','Laporan kewangan',$stf]; $children[]=['attendance.php?t=laporan','Laporan HR',$sth]; } }
elseif ($id==='repair') $children=[['repair.php','Semua tiket',$active==='repair'],['repair.php?view=paid','Invois dibayar',$active==='repair_paid'],...($user['role']==='owner'?[['repair.php?view=special','Invois special case',$active==='repair_special']]:[]),['repair.php?view=partlog','Senarai tukar part',$active==='repair_partlog']];
elseif ($id==='staff') { $children=[['staff.php','Senarai staf',$active==='staff']]; if ($user['role']==='owner') $children[]=['staff.php?view=point','Point staf',$active==='staff_point']; if ($user['role']==='owner') $children[]=['staff.php?view=attendance','Kedatangan staf',$active==='staff_attendance']; if ($user['role']==='owner' && isset($menu['advance'])) $children[]=['advance.php','Advance & pinjaman',$active==='advance']; if ($user['role']==='owner' && isset($menu['claim'])) $children[]=['claim.php','Claim staf',$active==='claim']; if ($user['role']==='owner' && isset($menu['leave'])) $children[]=['leave.php','Cuti staf',$active==='leave']; if ($user['role']==='owner' && isset($menu['complaint'])) $children[]=['complaint.php','Aduan staf',$active==='complaint']; if ($user['role']==='owner' && isset($menu['sop'])) $children[]=['complaint.php?view=sop','SOP',$active==='sop']; if ($user['role']==='owner' && isset($menu['tnc'])) $children[]=['complaint.php?view=tnc','Terma & Syarat',$active==='tnc']; }
if ($children!==null && $menuOff) { $children=array_values(array_filter($children,static fn($c)=>!in_array(fm_menu_child_key($id,$c[0]),$menuOff,true))); if (!$children) continue; }
if ($children!==null): $open=(bool)array_filter($children,static fn($c)=>$c[2]); ?>
<details class="fm-inventory-menu"<?=$open?' open':''?>><summary title="<?=e($label)?>" class="fm-link<?=$open?' is-parent':''?>"><?=fm_nav_icon($id)?><span class="fm-lbl"><?=e($label)?></span><span class="fm-inventory-arrow" aria-hidden="true"></span></summary>
<div class="fm-inventory-subnav" role="group" aria-label="Submenu <?=e($label)?>"><?php foreach($children as [$href,$lbl,$selected]): ?><a href="<?=e($href)?>" class="fm-link fm-sub<?=$selected?' is-active':''?>"<?=$selected?' aria-current="page"':''?>><?=e($lbl)?></a><?php endforeach; ?></div></details>
<?php else: ?><a href="<?=e($url)?>" title="<?=e($item[0])?>" class="fm-link<?=$active===$id?' is-active':''?>"<?=$active===$id?' aria-current="page"':''?>><?=fm_nav_icon($id)?><span class="fm-lbl"><?=e($item[0])?></span></a><?php endif; endforeach; endforeach; ?>
</nav></details><div class="fm-account"><span class="fm-avatar-s" aria-hidden="true"><?=e(strtoupper(substr((string)$user['username'],0,1)))?></span><div class="fm-who"><strong><?=e($user['username'])?></strong><span class="muted small"><?=e(ucfirst($user['role']))?> · Testing</span></div><form method="post" action="logout.php"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><button class="ghost" type="submit" title="Log keluar" aria-label="Log keluar"><?=fm_nav_icon('logout')?><span class="fm-lbl">Log keluar</span></button></form></div></aside><main class="fm-main dashboard"><div class="fm-breadcrumb">Fix Mobile / <?=e($title)?></div>
<?php
}
function fm_shell_end(): void { echo '</main></div>'; }
function fm_icon(string $id): string {
    $paths = [
        'repair'=>'<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.6 2.6-2.4-.6-.6-2.4z"/>',
        'pos'=>'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/>',
        'inventory'=>'<path d="M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8"/>',
        'customers'=>'<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M17 4a4 4 0 0 1 0 8M22 21a7 7 0 0 0-4-6.3"/>',
        'warranty'=>'<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6l8-3z"/><path d="M8.5 12l2.5 2.5 4.5-5"/>',
        'staff'=>'<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="11" r="2.5"/><path d="M5.5 17a3.5 3.5 0 0 1 7 0M15 10h3M15 14h3"/>',
        'finance'=>'<path d="M3 7h18v12H3zM3 7l3-3h12l3 3"/><circle cx="12" cy="13" r="2.5"/>',
        'reports'=>'<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'settings'=>'<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-2.9 1.2V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-2.9-1.2l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0-1.2-2.9H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.2-2.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 2.9-1.2V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 2.9 1.2l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0 1.2 2.9H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'plus'=>'<path d="M12 5v14M5 12h14"/>',
    ];
    return '<svg class="fm-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . ($paths[$id] ?? $paths['plus']) . '</svg>';
}
/** DRAFT sample figures for the dashboard design review. Fictional; replaced by module queries later. */
function fm_dashboard_demo(): array {
    return [
        'avg_receipt'=>'RM 186', 'revenue_month'=>'RM 48,320', 'repair_open'=>'37',
        'chart'=>[['Jan',[9.2,6.1,4.0]],['Feb',[10.4,5.8,6.2]],['Mac',[8.7,6.6,3.9]],['Apr',[11.3,7.2,6.8]],['Mei',[9.8,6.9,5.1]],['Jun',[7.4,4.8,3.2]],['Jul',[10.9,7.7,6.1]],['Ogo',[9.1,6.0,4.4]],['Sep',[12.2,8.1,7.3]],['Okt',[8.3,5.2,3.7]],['Nov',[11.8,7.9,6.6]],['Dis',[13.1,8.4,7.6]]],
        'series'=>['Repair','Aksesori','Telefon'], 'target_pct'=>67, 'target_growth'=>'12%', 'target'=>'RM 72,000',
        'branches'=>[['Cawangan Contoh A',21450],['Cawangan Contoh B',15870],['Cawangan Contoh C',11000]],
        'activity'=>[['9 Dis','Tiket RP-1042 siap: tukar skrin (contoh)'],['9 Dis','Stok bateri model X tinggal 3 unit'],['8 Dis','Jualan RS-2291 RM 1,299 telefon terpakai'],['8 Dis','Tuntutan waranti WR-118 dibuka']],
        'sources'=>[['Walk-in',142],['WhatsApp',96],['Online',38]],
        'tx'=>[['RS-2301','Pelanggan Contoh 1','Tunai','Dibayar','RM 120.00','9 Dis 2026'],['RS-2300','Pelanggan Contoh 2','DuitNow QR','Dibayar','RM 459.00','9 Dis 2026'],['RP-1041','Pelanggan Contoh 3','Kad debit','Deposit','RM 50.00','8 Dis 2026'],['RS-2299','Pelanggan Contoh 4','Tunai','Dipulangkan','RM 35.00','8 Dis 2026'],['RS-2298','Pelanggan Contoh 5','DuitNow QR','Dibayar','RM 1,299.00','8 Dis 2026']],
    ];
}
function fm_dashboard_blocks(array $menu): array {
    $need = ['avg_receipt'=>'pos','revenue_month'=>'finance','repair_open'=>'repair','chart'=>'pos','earning'=>'finance','branches'=>'reports','activity'=>null,'sources'=>'pos','tx'=>'pos'];
    return array_keys(array_filter($need, static fn(?string $m): bool => $m === null || isset($menu[$m])));
}
function fm_bar_chart(array $rows, array $series): string {
    $max = 0.0; foreach ($rows as [, $v]) $max = max($max, array_sum($v)); $max = ceil($max / 4) * 4;
    $w = 720; $h = 240; $pad = 30; $top = 10; $slot = ($w - $pad) / count($rows); $bw = $slot * .42;
    $svg = '<svg class="fm-chart" viewBox="0 -'.$top.' '.$w.' '.($h+24+$top).'" role="img" aria-label="Jualan bulanan contoh mengikut kategori">';
    for ($i = 0; $i <= 4; $i++) { $y = round($h - $h * $i / 4, 1); $svg .= '<line class="fm-grid" x1="'.$pad.'" x2="'.$w.'" y1="'.$y.'" y2="'.$y.'"/><text class="fm-axis" x="0" y="'.($y+4).'">'.round($max*$i/4).'k</text>'; }
    foreach ($rows as $i => [$label, $vals]) {
        $x = round($pad + $slot * $i + ($slot - $bw) / 2, 1); $y = $h;
        foreach ($vals as $k => $v) { $bh = round($h * $v / $max, 1); $y -= $bh; $svg .= '<rect class="fm-s'.$k.'" x="'.$x.'" y="'.round($y,1).'" width="'.round($bw,1).'" height="'.$bh.'"><title>'.e($label.' · '.$series[$k].': RM '.number_format($v*1000)).'</title></rect>'; }
        $svg .= '<text class="fm-axis" x="'.round($x+$bw/2,1).'" y="'.($h+18).'" text-anchor="middle">'.e($label).'</text>';
    }
    return $svg.'</svg>';
}
function fm_gauge(int $pct): string {
    $c = round(2 * M_PI * 52, 1); $on = round($c * .75 * $pct / 100, 1);
    return '<svg class="fm-gauge" viewBox="0 0 140 140" role="img" aria-label="'.$pct.'% daripada sasaran"><circle class="fm-gauge-bg" cx="70" cy="70" r="52" stroke-dasharray="'.round($c*.75,1).' '.$c.'" transform="rotate(135 70 70)"/><circle class="fm-gauge-on" cx="70" cy="70" r="52" stroke-dasharray="'.$on.' '.$c.'" transform="rotate(135 70 70)"/><text x="70" y="74" text-anchor="middle" class="fm-gauge-text">'.$pct.'%</text><text x="70" y="94" text-anchor="middle" class="fm-axis">sasaran</text></svg>';
}
function fm_meter(int $value, int $max, int $k): string {
    return '<svg class="fm-meter" viewBox="0 0 100 6" preserveAspectRatio="none" aria-hidden="true"><rect class="fm-grid-fill" width="100" height="6" rx="3"/><rect class="fm-s'.$k.'" width="'.round(100*$value/$max,1).'" height="6" rx="3"/></svg>';
}
function fm_dashboard_home(array $user, array $menu, array $facts = []): void {
    $d = fm_dashboard_demo(); $b = array_flip(fm_dashboard_blocks($menu));
    $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur')); $hour = (int)$now->format('G');
    $greet = $hour < 12 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat tengah hari' : ($hour < 19 ? 'Selamat petang' : 'Selamat malam'));
    $status = ['Dibayar'=>'ok','Deposit'=>'warn','Dipulangkan'=>'bad'];
    $stats = array_filter([['avg_receipt','pos','Purata resit'],['revenue_month','finance','Hasil bulan ini'],['repair_open','repair','Tiket repair aktif']], static fn($s)=>isset($b[$s[0]]));
    ?>
<div class="fm-demo-banner"><strong>DRAF</strong> Semua angka di bawah ialah data contoh untuk semakan reka bentuk, bukan data sebenar.</div>
<div class="fm-dash">
<div class="fm-col-main">
<?php if ($stats): ?><div class="fm-mini-stats"><?php foreach ($stats as [$key,$icon,$label]): ?><div class="fm-mini"><span class="fm-mini-icon"><?=fm_icon($icon)?></span><span><span class="muted small"><?=e($label)?></span><strong><?=e($d[$key])?></strong></span></div><?php endforeach; ?></div><?php endif; ?>
<?php if (isset($b['chart'])): ?><section class="panel fm-card"><div class="fm-section-head"><h3>Jualan bulanan 2026</h3><div class="fm-tabs" aria-hidden="true"><span class="is-on">Tahun</span><span>Bulan</span><span>Minggu</span></div></div><?=fm_bar_chart($d['chart'],$d['series'])?><div class="fm-legend"><?php foreach ($d['series'] as $k=>$name): ?><span><i class="fm-dot fm-bg<?=$k?>"></i><?=e($name)?></span><?php endforeach; ?></div></section><?php endif; ?>
</div>
<div class="fm-col-side">
<section class="panel fm-card fm-welcome"><div class="fm-welcome-top"><p class="kicker"><?=e($greet)?></p><h3>Fix Mobile</h3><p class="muted small">Ringkasan syarikat</p></div><div class="fm-welcome-body"><span class="fm-avatar"><?=e(strtoupper(substr($user['username'],0,1)))?></span><div><strong><?=e($user['username'])?></strong><span class="muted small"><?=e(ucfirst($user['role']))?></span></div><?php if (isset($b['revenue_month'])): ?><div><strong><?=e($d['revenue_month'])?></strong><span class="muted small">Hasil</span></div><?php endif; ?><?php if (isset($b['repair_open'])): ?><div><strong><?=e($d['repair_open'])?></strong><span class="muted small">Repair aktif</span></div><?php endif; ?></div></section>
<?php if (isset($b['earning'])): ?><section class="panel fm-card"><div class="fm-section-head"><h3>Pendapatan bulan ini</h3></div><div class="fm-earning"><?=fm_gauge($d['target_pct'])?><div><span class="muted small">Disember</span><strong class="fm-big"><?=e($d['revenue_month'])?></strong><span class="muted small">Berbanding bulan lepas <b class="fm-up">▲ <?=e($d['target_growth'])?></b></span><span class="muted small">Sasaran <?=e($d['target'])?></span></div></div></section><?php endif; ?>
</div>
</div>
<div class="fm-row3">
<?php if (isset($b['branches'])): $max = max(array_column($d['branches'],1)); ?><section class="panel fm-card"><div class="fm-section-head"><h3>Cawangan terlaris</h3></div><div class="fm-center"><span class="fm-mini-icon"><?=fm_icon('reports')?></span><strong class="fm-big">RM <?=number_format($d['branches'][0][1])?></strong><span class="muted small"><?=e($d['branches'][0][0])?></span></div><?php foreach ($d['branches'] as $i=>[$name,$v]): ?><div class="fm-meter-row"><?=fm_meter($v,$max,$i)?><strong>RM <?=number_format($v)?></strong><span class="muted small"><?=e($name)?></span></div><?php endforeach; ?></section><?php endif; ?>
<section class="panel fm-card"><div class="fm-section-head"><h3>Aktiviti terkini</h3></div><ol class="fm-timeline"><?php foreach ($d['activity'] as [$when,$what]): ?><li><span><?=e($what)?></span><b><?=e($when)?></b></li><?php endforeach; ?></ol></section>
<?php if (isset($b['sources'])): $tot = array_sum(array_column($d['sources'],1)); ?><section class="panel fm-card"><div class="fm-section-head"><h3>Sumber jualan</h3><span class="muted small">Bulan ini</span></div><div class="fm-center"><strong class="fm-big"><?=$tot?> jualan</strong><span class="muted small">Walk-in paling banyak</span></div><div class="fm-sources"><?php foreach ($d['sources'] as $i=>[$name,$n]): ?><div><span class="fm-slrc fm-bg<?=$i?>"><?=e(substr($name,0,1))?></span><strong><?=e($name)?></strong><span class="muted small"><?=$n?> jualan</span></div><?php endforeach; ?></div></section><?php endif; ?>
</div>
<?php if (isset($b['tx'])): ?><section class="panel fm-card fm-tx"><div class="fm-section-head"><h3>Transaksi terkini</h3></div><div class="fm-table-wrap"><table><thead><tr><th>No. rujukan</th><th>Pelanggan</th><th>Kaedah bayaran</th><th>Status</th><th>Jumlah</th><th>Tarikh</th></tr></thead><tbody><?php foreach ($d['tx'] as [$id,$cust,$pay,$st,$amt,$date]): ?><tr><td><strong><?=e($id)?></strong></td><td><?=e($cust)?></td><td><?=e($pay)?></td><td><span class="fm-pill fm-<?=$status[$st]?>"><?=e($st)?></span></td><td><?=e($amt)?></td><td class="muted"><?=e($date)?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
<?php
}

/**
 * V2.152 Tetapan menu mengikut peranan (owner sahaja). Hanya menyembunyikan menu/submenu di sidebar;
 * ia BUKAN kawalan akses. Kebenaran sebenar kekal di fm_can()/fm_require(). Owner tidak boleh dihadkan.
 * Disimpan di fm_v2_settings 'menu_off:<kumpulan>' (senarai kunci pendek yang disembunyikan; tiada SQL baharu).
 */
const FM_MENU_GROUPS = ['admin' => 'Admin cawangan', 'staff' => 'Staf', 'counter' => 'Kaunter'];
/** kunci => [label, induk|null, kumpulan berkenaan, href submenu|null] */
function fm_menu_catalog(): array {
    $all = ['admin', 'staff', 'counter'];
    $saya = ['admin', 'staff'];
    return [
        'r' => ['Repair', null, $all, null],
        'r1' => ['Semua tiket', 'r', $all, 'repair.php'], 'r2' => ['Invois dibayar', 'r', $all, 'repair.php?view=paid'], 'r3' => ['Senarai tukar part', 'r', $all, 'repair.php?view=partlog'],
        'o' => ['Opay', null, $all, null],
        'i' => ['Inventori', null, $all, null],
        'i1' => ['Stok', 'i', $all, 'inventory.php'], 'i2' => ['Tambah Stok', 'i', $all, 'inventory.php?view=purchase_new'], 'i3' => ['Sejarah Stok Masuk', 'i', $all, 'inventory.php?view=stock_history'],
        'i4' => ['Minta Stok', 'i', $all, 'inventory.php?view=transfers'], 'i5' => ['Stok Rosak', 'i', $all, 'inventory.php?view=rosak'], 'i6' => ['Supplier', 'i', ['admin'], 'inventory.php?view=supplier_new'],
        'i7' => ['Pembelian & Belanja', 'i', ['admin'], 'inventory.php?view=expense_new'],
        'c' => ['Pelanggan', null, ['admin'], null], 'w' => ['Waranti', null, ['admin'], null], 'l' => ['Laporan operasi', null, ['admin'], null],
        'l1' => ['Laporan jualan servis', 'l', ['admin'], 'dashboard.php?module=reports'], 'l2' => ['Laporan status tiket', 'l', ['admin'], 'dashboard.php?module=reports&r=status'], 'l3' => ['Laporan tiket technician', 'l', ['admin'], 'dashboard.php?module=reports&r=tech'], 'l4' => ['Laporan jualan Opay', 'l', ['admin'], 'dashboard.php?module=reports&r=opay'],
        'f' => ['Kewangan', null, ['counter'], null],
        'f1' => ['Invois dibayar', 'f', ['counter'], 'repair.php?view=paid'], 'f2' => ['Pembelian & Belanja', 'f', ['counter'], 'inventory.php?view=expense_new'], 'f3' => ['Cash Deposit', 'f', ['counter'], 'inventory.php?view=cash_deposit'],
        'a' => ['Advance & pinjaman', null, $saya, null], 'm' => ['Claim staf', null, $saya, null], 'v' => ['Cuti staf', null, $saya, null],
        'd' => ['Aduan staf', null, $saya, null], 's' => ['SOP', null, $saya, null], 't' => ['Terma & Syarat', null, $saya, null],
    ];
}
const FM_MENU_IDS = ['repair' => 'r', 'pos' => 'o', 'inventory' => 'i', 'customers' => 'c', 'warranty' => 'w', 'reports' => 'l', 'finance' => 'f', 'advance' => 'a', 'claim' => 'm', 'leave' => 'v', 'complaint' => 'd', 'sop' => 's', 'tnc' => 't'];
function fm_menu_group(array $user): ?string {
    $role = (string) ($user['role'] ?? '');
    if ($role === 'admin') return 'admin';
    if ($role === 'staff') return fm_is_counter($user) ? 'counter' : 'staff';
    return null;
}
/** @return array<int,string> kunci yang disembunyikan untuk kumpulan */
function fm_menu_off(string $group): array {
    static $cache = [];
    if (!isset($cache[$group])) {
        $cache[$group] = [];
        try {
            $q = db()->prepare('SELECT value FROM fm_v2_settings WHERE name = ?');
            $q->execute(['menu_off:' . $group]);
            $v = $q->fetchColumn();
            if (is_string($v) && $v !== '') $cache[$group] = array_values(array_intersect(explode(',', $v), array_keys(fm_menu_catalog())));
        } catch (Throwable $ex) { $cache[$group] = []; }
    }
    return $cache[$group];
}
/** Kunci submenu daripada induk (id menu) dan href. */
function fm_menu_child_key(string $parentId, string $href): ?string {
    $p = FM_MENU_IDS[$parentId] ?? null;
    foreach (fm_menu_catalog() as $k => [$label, $parent, , $h]) if ($parent === $p && $h === $href) return $k;
    return null;
}
function fm_menu_save(PDO $db, array $post): void {
    $cat = fm_menu_catalog();
    foreach (array_keys(FM_MENU_GROUPS) as $g) {
        $on = is_array($post['on'][$g] ?? null) ? array_filter($post['on'][$g], 'is_string') : [];
        $off = [];
        foreach ($cat as $k => [, , $groups]) if (in_array($g, $groups, true) && !in_array((string) $k, $on, true)) $off[] = (string) $k;
        $name = 'menu_off:' . $g;
        if ($off) $db->prepare('INSERT INTO fm_v2_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')->execute([$name, implode(',', $off)]);
        else $db->prepare('DELETE FROM fm_v2_settings WHERE name = ?')->execute([$name]);
    }
}
function fm_menu_section(): string {
    $h = '<section class="panel fm-repair fm-settings fm-menuaccess"><h3>Menu mengikut peranan</h3><p class="muted small">Tanda = menu dipaparkan di sidebar. Ini hanya menyembunyikan menu; kebenaran sebenar peranan tidak berubah. Owner sentiasa nampak semua menu.</p>'
        . '<form method="post" action="dashboard.php?module=settings"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="act" value="menus">'
        . '<table class="fm-cap-tbl"><thead><tr><th>Menu / submenu</th>';
    foreach (FM_MENU_GROUPS as $label) $h .= '<th>' . e($label) . '</th>';
    $h .= '</tr></thead><tbody>';
    $offs = []; foreach (array_keys(FM_MENU_GROUPS) as $g) $offs[$g] = fm_menu_off($g);
    foreach (fm_menu_catalog() as $k => [$label, $parent, $groups]) {
        $h .= '<tr><td>' . ($parent !== null ? '&nbsp;&nbsp;&rarr; ' : '<strong>') . e($label) . ($parent !== null ? '' : '</strong>') . '</td>';
        foreach (array_keys(FM_MENU_GROUPS) as $g) {
            $h .= in_array($g, $groups, true)
                ? '<td><input type="checkbox" name="on[' . $g . '][]" value="' . e((string) $k) . '" aria-label="' . e($label . ' - ' . FM_MENU_GROUPS[$g]) . '"' . (in_array((string) $k, $offs[$g], true) ? '' : ' checked') . '></td>'
                : '<td class="muted">&ndash;</td>';
        }
        $h .= '</tr>';
    }
    return $h . '</tbody></table><button type="submit">Simpan menu</button></form></section>';
}

/** V2.179 Ringkasan kewangan (owner sahaja). Data sebenar: bayaran Repair + Opay (tolak refund), kos barang Opay, belanja/pembelian. */
function fm_fin_range(string $p, ?DateTimeImmutable $now = null): array {
    $t = ($now ?? new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur')))->setTime(0, 0);
    if ($p === 'day') { $from = $t; $to = $t->modify('+1 day'); $pf = $t->modify('-1 day'); }
    elseif ($p === 'week') { $from = $t->modify('monday this week'); $to = $from->modify('+7 day'); $pf = $from->modify('-7 day'); }
    elseif ($p === 'year') { $from = $t->setDate((int)$t->format('Y'), 1, 1); $to = $from->modify('+1 year'); $pf = $from->modify('-1 year'); }
    else { $from = $t->modify('first day of this month'); $to = $from->modify('+1 month'); $pf = $from->modify('-1 month'); }
    return [$from, $to, $pf, $from];
}
function fm_fin_sum(PDO $db, string $sql, array $args): int { $s = $db->prepare($sql); $s->execute($args); return (int)$s->fetchColumn(); }
/** @return array{repair:int,opay:int,cost:int,expense:int} dalam sen */
function fm_fin_totals(PDO $db, DateTimeImmutable $from, DateTimeImmutable $to, ?int $branch): array {
    $a = [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')]; $bw = $branch ? ' AND x.branch_id = ?' : ''; if ($branch) $a[] = $branch;
    $net = "COALESCE(SUM(CASE WHEN p.type = 'refund' THEN -p.amount_sen ELSE p.amount_sen END), 0)";
    $d = [$from->format('Y-m-d'), $to->format('Y-m-d')]; if ($branch) $d[] = $branch;
    return [
        'repair' => fm_fin_sum($db, "SELECT $net FROM fm_v2_repair_payments p JOIN fm_v2_repairs x ON x.id = p.repair_id WHERE p.created_at >= ? AND p.created_at < ?$bw", $a),
        'opay' => fm_fin_sum($db, "SELECT $net FROM fm_v2_sale_payments p JOIN fm_v2_sales x ON x.id = p.sale_id WHERE p.created_at >= ? AND p.created_at < ?$bw", $a),
        'cost' => fm_fin_sum($db, "SELECT COALESCE(SUM(i.unit_cost_sen * (i.qty - i.refunded_qty)), 0) FROM fm_v2_sale_items i JOIN fm_v2_sales x ON x.id = i.sale_id WHERE x.status = 'paid' AND x.created_at >= ? AND x.created_at < ?$bw", $a),
        'expense' => fm_fin_sum($db, 'SELECT COALESCE(SUM(x.amount_sen), 0) FROM fm_v2_expenses x WHERE x.exp_date >= ? AND x.exp_date < ?' . $bw, $d),
    ];
}
function fm_fin_rm(int $sen): string { return 'RM ' . number_format($sen / 100, 0); }
function fm_fin_delta(int $now, int $before, bool $upGood = true): string {
    if ($before <= 0) return '<span class="muted small">Tiada data bulan/tempoh lepas</span>';
    $pct = round(($now - $before) * 100 / $before, 1); $good = ($pct >= 0) === $upGood;
    return '<span class="' . ($good ? 'fm-up' : 'fm-down') . ' small">' . ($pct >= 0 ? '▲ ' : '▼ ') . abs($pct) . '% berbanding tempoh lepas</span>';
}
function fm_finance_page(array $user, PDO $db): void {
    $labels = ['day' => 'Hari ini', 'week' => 'Minggu ini', 'month' => 'Bulan ini', 'year' => 'Tahun ini'];
    $p = isset($labels[$_GET['p'] ?? '']) ? $_GET['p'] : 'month';
    $branches = $db->query('SELECT id, name FROM fm_v2_branches WHERE active = 1 ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
    $b = (int)($_GET['b'] ?? 0); if (!isset($branches[$b])) $b = 0; $bq = $b ?: null;
    [$from, $to, $pf, $pt] = fm_fin_range($p);
    $cur = fm_fin_totals($db, $from, $to, $bq); $prev = fm_fin_totals($db, $pf, $pt, $bq);
    $sales = $cur['repair'] + $cur['opay']; $cost = $cur['cost'] + $cur['expense']; $profit = $sales - $cost;
    $psales = $prev['repair'] + $prev['opay']; $pcost = $prev['cost'] + $prev['expense'];
    $un = $db->prepare("SELECT COUNT(*), COALESCE(SUM(amount_sen), 0) FROM fm_v2_expenses WHERE status = 'unpaid'" . ($bq ? ' AND branch_id = ?' : '')); $un->execute($bq ? [$bq] : []); [$unN, $unSen] = $un->fetch(PDO::FETCH_NUM);
    $methods = ['cash' => 'Tunai']; $mt = [];
    foreach (['fm_v2_repair_payments p JOIN fm_v2_repairs x ON x.id = p.repair_id', 'fm_v2_sale_payments p JOIN fm_v2_sales x ON x.id = p.sale_id'] as $from_sql) {
        $s = $db->prepare("SELECT p.method, SUM(CASE WHEN p.type = 'refund' THEN -p.amount_sen ELSE p.amount_sen END) FROM $from_sql WHERE p.created_at >= ? AND p.created_at < ?" . ($bq ? ' AND x.branch_id = ?' : '') . ' GROUP BY p.method');
        $s->execute(array_merge([$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')], $bq ? [$bq] : []));
        foreach ($s->fetchAll(PDO::FETCH_NUM) as [$m, $v]) $mt[$m] = ($mt[$m] ?? 0) + (int)$v;
    }
    $mnames = array_merge(FmRepair::METHODS, FmRepair::METHODS_LEGACY);
    arsort($mt); $mtot = max(1, array_sum(array_filter($mt, static fn($v) => $v > 0)));
    // Carta 7 hari: jualan vs kos
    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur')))->setTime(0, 0); $days = []; $max = 1;
    for ($i = 6; $i >= 0; $i--) { $d0 = $today->modify("-$i day"); $t = fm_fin_totals($db, $d0, $d0->modify('+1 day'), $bq); $days[] = [$d0->format('j/n'), $t['repair'] + $t['opay'], $t['cost'] + $t['expense']]; $max = max($max, $days[count($days) - 1][1], $days[count($days) - 1][2]); }
    // Ikut cawangan
    $rows = [];
    foreach ($branches as $id => $name) { if ($bq && $id !== $bq) continue; $t = fm_fin_totals($db, $from, $to, (int)$id); $sv = $t['repair'] + $t['opay']; $cv = $t['cost'] + $t['expense']; if ($sv || $cv) $rows[] = [$name, $sv, $cv, $sv - $cv]; }
    usort($rows, static fn($x, $y) => $y[3] <=> $x[3]);
    $qs = static fn(array $o) => 'dashboard.php?' . http_build_query(array_merge(['module' => 'finance', 'p' => $p, 'b' => $b ?: null], $o), '', '&', PHP_QUERY_RFC3986);
    ?>
<p class="kicker">FIX MOBILE / KEWANGAN</p><h2>Ringkasan kewangan</h2>
<div class="fm-fin">
<form class="fm-fin-bar" method="get" action="dashboard.php" data-fm-auto><input type="hidden" name="module" value="finance"><nav class="fm-rtabs" aria-label="Tempoh"><?php foreach ($labels as $k => $l): ?><a<?= $k === $p ? ' class="is-on" aria-current="page"' : '' ?> href="<?= e($qs(['p' => $k])) ?>"><?= e($l) ?></a><?php endforeach; ?></nav><input type="hidden" name="p" value="<?= e($p) ?>"><select name="b" aria-label="Cawangan"><option value="0">Semua cawangan</option><?php foreach ($branches as $id => $n): ?><option value="<?= (int)$id ?>"<?= $id === $b ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select><noscript><button>Papar</button></noscript></form>
<p class="muted small"><?= e($from->format('j/n/Y')) ?> – <?= e($to->modify('-1 day')->format('j/n/Y')) ?> · bayaran diterima (tunai asas) tolak refund; kos = kos barang Opay + belanja/pembelian dalam tempoh.</p>
<div class="fm-fin-kpi">
<div class="fm-mini"><span><span class="muted small">Jumlah jualan</span><strong><?= e(fm_fin_rm($sales)) ?></strong><?= fm_fin_delta($sales, $psales) ?></span></div>
<div class="fm-mini"><span><span class="muted small">Kos (barang + belanja)</span><strong><?= e(fm_fin_rm($cost)) ?></strong><?= fm_fin_delta($cost, $pcost, false) ?></span></div>
<div class="fm-mini"><span><span class="muted small">Untung kasar</span><strong class="fm-yel"><?= e(fm_fin_rm($profit)) ?></strong><?= fm_fin_delta($profit, $psales - $pcost) ?></span></div>
<div class="fm-mini"><span><span class="muted small">Belum bayar (pembekal)</span><strong><?= e(fm_fin_rm((int)$unSen)) ?></strong><span class="muted small"><?= (int)$unN ?> rekod · <a href="inventory.php?view=expense_unpaid">Lihat</a></span></span></div>
</div>
<div class="fm-fin-mid">
<section class="panel fm-card"><div class="fm-section-head"><h3>Jualan vs kos — 7 hari</h3><span class="muted small"><i class="fm-dot fm-bg0"></i>Jualan <i class="fm-dot fm-bg1"></i>Kos</span></div><div class="fm-fin-bars"><?php foreach ($days as [$l, $sv, $cv]): ?><div title="<?= e($l . ' · Jualan ' . fm_fin_rm($sv) . ' · Kos ' . fm_fin_rm($cv)) ?>"><span class="fm-fin-pair"><i class="fm-bg0" data-fm-style="height:<?= round(max(0, $sv) * 100 / $max) ?>%"></i><i class="fm-bg1" data-fm-style="height:<?= round(max(0, $cv) * 100 / $max) ?>%"></i></span><small><?= e($l) ?></small></div><?php endforeach; ?></div></section>
<section class="panel fm-card"><div class="fm-section-head"><h3>Pecahan jualan</h3></div>
<div class="fm-fin-row"><span>Repair</span><b><?= e(fm_fin_rm($cur['repair'])) ?></b></div><div class="fm-fin-row"><span>Opay</span><b><?= e(fm_fin_rm($cur['opay'])) ?></b></div>
<?php foreach (array_slice($mt, 0, 4, true) as $m => $v): if ($v <= 0) continue; ?><div class="fm-fin-row muted"><span><?= e($mnames[$m] ?? $m) ?></span><b><?= round($v * 100 / $mtot) ?>%</b></div><?php endforeach; ?></section>
</div>
<section class="panel fm-card"><div class="fm-section-head"><h3>Ikut cawangan</h3></div><?php if (!$rows): ?><p class="muted">Tiada transaksi dalam tempoh ini.</p><?php else: ?><div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Cawangan</th><th class="fm-num">Jualan</th><th class="fm-num">Kos</th><th class="fm-num">Untung</th><th class="fm-num">Margin</th></tr></thead><tbody><?php foreach ($rows as [$n, $sv, $cv, $pv]): $mg = $sv > 0 ? (int)round($pv * 100 / $sv) : 0; ?><tr><td><?= e($n) ?></td><td class="fm-num"><?= e(number_format($sv / 100)) ?></td><td class="fm-num"><?= e(number_format($cv / 100)) ?></td><td class="fm-num"><?= e(number_format($pv / 100)) ?></td><td class="fm-num"><span class="fm-pill <?= $mg >= 40 ? 'fm-ok' : ($mg >= 25 ? 'fm-warn' : 'fm-bad') ?>"><?= $mg ?>%</span></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
</div>
<script src="fm.js?v=2.290-waktu-syif-kad"></script>
<?php
}

/** Cawangan untuk laporan: tanpa Management dan Stor Utama (tiada tiket / jualan servis di situ). */
function fm_report_branches(PDO $db): array {
    return $db->query("SELECT id, name FROM fm_v2_branches WHERE active = 1 AND LOWER(TRIM(name)) NOT IN ('management', 'stor utama') ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR);
}
/** Laporan operasi: empat laporan (servis, status tiket, technician, Opay) dalam satu halaman bertab. */
const FM_OPS_TABS = ['ops' => 'Ringkasan', 'sales' => 'Jualan servis', 'status' => 'Status tiket', 'tech' => 'Tiket technician', 'opay' => 'Jualan Opay'];
function fm_ops_key(): string { $r = $_GET['r'] ?? ''; return isset(FM_OPS_TABS[$r]) ? $r : 'sales'; }
function fm_ops_tabs(string $cur): string {
    $h = '<p class="fm-chips fm-atabs fm-noprint">';
    foreach (FM_OPS_TABS as $k => $l) $h .= '<a class="fm-chip' . ($k === $cur ? ' fm-chip-on" aria-current="page' : '') . '" href="dashboard.php?module=reports' . ($k === 'sales' ? '' : '&amp;r=' . $k) . '">' . e($l) . '</a>';
    return $h . '</p>';
}
function fm_ops_home(): string {
    $c = static fn (string $r, string $tag, string $cl, string $t, string $d): string => '<a class="fm-lh-card" href="dashboard.php?module=reports' . ($r === 'sales' ? '' : '&amp;r=' . $r) . '"><span class="fm-lh-tag fm-lh-' . $cl . '">' . e($tag) . '</span><span class="fm-lh-go" aria-hidden="true">↗</span><strong>' . e($t) . '</strong><span class="muted">' . e($d) . '</span></a>';
    return '<div class="fm-lh fm-ops"><div class="row fm-lh-top"><div><h2>Laporan operasi</h2><p class="muted small">Pilih laporan servis, tiket atau Opay untuk semakan terperinci.</p></div></div></div><div class="fm-lh-cards">'
        . $c('sales', 'Jualan', 'blue', 'Laporan jualan servis', 'Invois repair dibayar penuh mengikut tarikh bayaran.')
        . $c('status', 'Tiket', 'amber', 'Laporan status tiket', 'Tiket mengikut status dan tarikh diterima.')
        . $c('tech', 'Technician', 'green', 'Laporan tiket technician', 'Tiket diselesaikan setiap technician.')
        . $c('opay', 'Opay', 'grey', 'Laporan jualan Opay', 'Jualan aksesori dan item Opay.') . '</div>';
}

/** Laporan jualan servis: invois repair dibayar penuh, mengikut tarikh bayaran terakhir. Tiga paparan: heatmap, ranking, kad cawangan. */
function fm_sales_report_data(PDO $db, array $user, int $year, int $month): array {
    $branches = fm_report_branches($db);
    [$scope, $sp] = FmRepair::scope($user, 'x.branch_id');
    $from = sprintf('%04d-%02d-01', $year, $month);
    $to = date('Y-m-d', strtotime($from . ' +1 month'));
    $sql = "SELECT DAY(pay.last_paid) AS d, x.branch_id AS b, SUM(pay.paid_sen) AS sen, COUNT(*) AS n
        FROM fm_v2_repairs x
        JOIN (SELECT repair_id, SUM(CASE WHEN type = 'refund' THEN -amount_sen ELSE amount_sen END) AS paid_sen, MAX(CASE WHEN type <> 'refund' THEN created_at END) AS last_paid FROM fm_v2_repair_payments GROUP BY repair_id) pay ON pay.repair_id = x.id
        LEFT JOIN (SELECT repair_id, SUM(qty * unit_price_sen) AS parts FROM fm_v2_repair_parts GROUP BY repair_id) pp ON pp.repair_id = x.id
        WHERE {$scope} AND pay.paid_sen > 0 AND pay.paid_sen >= COALESCE(pp.parts, 0) + x.labour_sen + x.warranty_extra_sen
          AND pay.last_paid >= ? AND pay.last_paid < ? GROUP BY DAY(pay.last_paid), x.branch_id";
    $st = $db->prepare($sql); $st->execute(array_merge($sp, [$from, $to]));
    $cells = [];
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$d, $b, $sen, $n]) $cells[(int)$d][(int)$b] = ['sen' => (int)$sen, 'n' => (int)$n];
    return ['branches' => $branches, 'cells' => $cells, 'days' => (int)date('t', strtotime($from))];
}
function fm_sales_rm(int $sen, bool $dash = true): string { return $sen === 0 && $dash ? '<span class="fm-slr-z">–</span>' : 'RM ' . number_format($sen / 100); }
function fm_sales_report_page(array $user, PDO $db): void {
    $year = (int)($_GET['y'] ?? date('Y')); $month = (int)($_GET['m'] ?? date('n'));
    if ($year < 2020 || $year > 2100) $year = (int)date('Y');
    if ($month < 1 || $month > 12) $month = (int)date('n');
    $view = in_array($_GET['v'] ?? '', ['rank', 'cards'], true) ? $_GET['v'] : 'heat';
    $d = fm_sales_report_data($db, $user, $year, $month);
    $all = $d['branches'];
    $only = (int)($_GET['b'] ?? 0); $br = ($view !== 'cards' && isset($all[$only])) ? [$only => $all[$only]] : $all;
    $days = $d['days']; $cells = $d['cells'];
    $val = static fn (int $day, int $b): int => $cells[$day][$b]['sen'] ?? 0;
    $dayTot = []; $brTot = array_fill_keys(array_keys($br), 0); $brBest = array_fill_keys(array_keys($br), 0); $brDays = array_fill_keys(array_keys($br), 0);
    for ($i = 1; $i <= $days; $i++) { $dayTot[$i] = 0; foreach ($br as $b => $_) { $v = $val($i, $b); $dayTot[$i] += $v; $brTot[$b] += $v; $brBest[$b] = max($brBest[$b], $v); if ($v > 0) $brDays[$b]++; } }
    $grand = array_sum($brTot); $maxCell = 1; foreach ($br as $b => $_) $maxCell = max($maxCell, $brBest[$b]);
    $active = count(array_filter($dayTot)); $bestDay = $grand > 0 ? array_search(max($dayTot), $dayTot, true) : 0;
    $bestBr = $grand > 0 ? array_search(max($brTot), $brTot, true) : 0;
    $mn = ['', 'Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
    $q = static fn (array $o): string => 'dashboard.php?' . http_build_query(array_merge(['module' => 'reports'], $o));
    $base = ['y' => $year, 'm' => $month, 'v' => $view] + ($only ? ['b' => $only] : []);
    $pm = $month === 1 ? [$year - 1, 12] : [$year, $month - 1]; $nm = $month === 12 ? [$year + 1, 1] : [$year, $month + 1];
    $today = ($year === (int)date('Y') && $month === (int)date('n')) ? (int)date('j') : 0;
    ?>
<section class="fm-slr<?= $view === 'cards' ? ' fm-slr-roomy' : '' ?>">
<div class="fm-slr-top"><div><h2>Laporan jualan servis</h2><span class="muted small">Invois repair dibayar penuh, ikut tarikh bayaran</span></div>
<form method="get" action="dashboard.php" class="fm-slr-nav" data-fm-auto><input type="hidden" name="module" value="reports"><input type="hidden" name="v" value="<?= e($view) ?>"><input type="hidden" name="y" value="<?= $year ?>"><input type="hidden" name="m" value="<?= $month ?>">
<a class="fm-slr-btn" href="<?= e($q(array_merge($base, ['y' => $pm[0], 'm' => $pm[1]]))) ?>" aria-label="Bulan sebelum">‹</a><b class="fm-slr-month"><?= e($mn[$month] . ' ' . $year) ?></b><a class="fm-slr-btn" href="<?= e($q(array_merge($base, ['y' => $nm[0], 'm' => $nm[1]]))) ?>" aria-label="Bulan depan">›</a>
<select name="b" aria-label="Cawangan"><option value="0">Semua cawangan</option><?php foreach ($all as $id => $nme): ?><option value="<?= (int)$id ?>"<?= $id === $only ? ' selected' : '' ?>><?= e($nme) ?></option><?php endforeach; ?></select></form></div>
<div class="fm-slr-tabs"><?php foreach (['heat' => 'Jadual heatmap', 'rank' => 'Ranking', 'cards' => 'Kad cawangan'] as $k => $lbl): ?><a class="<?= $k === $view ? 'is-on' : '' ?>" href="<?= e($q(array_merge($base, ['v' => $k]))) ?>"><?= e($lbl) ?></a><?php endforeach; ?></div>
<div class="fm-slr-kpi">
<div><span>Jumlah bulan ini</span><b class="y">RM <?= number_format($grand / 100) ?></b></div>
<div><span>Purata sehari</span><b>RM <?= number_format($active ? $grand / $active / 100 : 0) ?></b></div>
<div><span>Cawangan terbaik</span><b><?= $bestBr ? e($br[$bestBr]) . ' · RM ' . number_format($brTot[$bestBr] / 100) : '–' ?></b></div>
<div><span>Hari terbaik</span><b><?= $bestDay ? $bestDay . ' ' . e($mn[$month]) . ' · RM ' . number_format($dayTot[$bestDay] / 100) : '–' ?></b></div></div>
<?php if ($grand === 0): ?><p class="muted">Tiada invois dibayar penuh dalam bulan ini.</p><?php endif; ?>
<?php if ($view === 'heat'): ?>
<div class="fm-slr-card fm-slr-scroll"><table class="fm-slr-t"><thead><tr><th>Tarikh</th><?php foreach ($br as $nme): ?><th><?= e($nme) ?></th><?php endforeach; ?><th>Jumlah</th></tr></thead><tbody>
<?php $wk = array_fill_keys(array_keys($br), 0); $wkSum = 0; $wn = 0;
for ($i = 1; $i <= $days; $i++):
    echo '<tr' . ($i === $today ? ' class="fm-slr-today"' : '') . '><td>' . $i . ' ' . e(substr($mn[$month], 0, 3)) . '</td>';
    foreach ($br as $b => $_) { $v = $val($i, $b); $wk[$b] += $v; $a = $v > 0 ? round(min(1, $v / $maxCell) * 0.55, 2) : 0; echo '<td class="fm-num"' . ($a ? ' data-fm-style="background:rgba(250,204,21,' . $a . ')"' : '') . '>' . fm_sales_rm($v) . '</td>'; }
    $wkSum += $dayTot[$i];
    echo '<td class="fm-num"><b>' . fm_sales_rm($dayTot[$i]) . '</b></td></tr>';
    if ($i % 7 === 0 || $i === $days) { $wn++; echo '<tr class="fm-slr-wk"><td>Minggu ' . $wn . '</td>'; foreach ($br as $b => $_) echo '<td class="fm-num">' . fm_sales_rm($wk[$b], false) . '</td>'; echo '<td class="fm-num">' . fm_sales_rm($wkSum, false) . '</td></tr>'; $wk = array_fill_keys(array_keys($br), 0); $wkSum = 0; }
endfor; ?>
<tr class="fm-slr-wk fm-slr-all"><td>JUMLAH</td><?php foreach ($br as $b => $_): ?><td class="fm-num"><?= fm_sales_rm($brTot[$b], false) ?></td><?php endforeach; ?><td class="fm-num"><?= fm_sales_rm($grand, false) ?></td></tr></tbody></table></div>
<?php elseif ($view === 'rank'): $mxB = max(1, max($brTot ?: [1])); $mxD = max(1, max($dayTot ?: [1])); arsort($brTot); ?>
<div class="fm-slr-split"><div class="fm-slr-card"><h3>Ranking cawangan</h3><?php foreach ($brTot as $b => $v): ?><div class="fm-slr-rk"><div><b><?= e($br[$b]) ?></b><span>RM <?= number_format($v / 100) ?> <i><?= $grand ? (int)round($v * 100 / $grand) : 0 ?>%</i></span></div><div class="fm-slr-bar"><span data-fm-style="width:<?= (int)round($v * 100 / $mxB) ?>%"></span></div></div><?php endforeach; ?></div>
<div class="fm-slr-card"><h3>Jualan harian</h3><table class="fm-slr-t"><?php for ($i = 1; $i <= $days; $i++): ?><tr<?= $i === $today ? ' class="fm-slr-today"' : '' ?>><td><?= $i ?> <?= e(substr($mn[$month], 0, 3)) ?></td><td class="fm-slr-w"><div class="fm-slr-bar"><span data-fm-style="width:<?= (int)round($dayTot[$i] * 100 / $mxD) ?>%"></span></div></td><td class="fm-num"><b><?= fm_sales_rm($dayTot[$i]) ?></b></td></tr><?php endfor; ?></table></div></div>
<?php else: ?>
<div class="fm-slr-cards"><?php foreach ($br as $b => $nme):
    $pts = []; for ($i = 1; $i <= $days; $i++) $pts[] = round(($i - 1) * 220 / max(1, $days - 1)) . ',' . round(34 - $val($i, $b) * 32 / max(1, $brBest[$b]));
    ?><a class="fm-slr-card fm-slr-bc<?= $only === $b ? ' is-on' : '' ?>" href="<?= e($q(['y' => $year, 'm' => $month, 'v' => 'cards', 'b' => $only === $b ? 0 : $b])) ?>"><div><b><?= e($nme) ?></b><span class="muted"><?= $grand ? (int)round($brTot[$b] * 100 / $grand) : 0 ?>%</span></div><strong>RM <?= number_format($brTot[$b] / 100) ?></strong><svg width="220" height="36" viewBox="0 0 220 36" role="img" aria-label="Graf jualan harian"><polyline points="<?= e(implode(' ', $pts)) ?>" fill="none" stroke="#facc15" stroke-width="2"/></svg><span class="muted small">Hari terbaik RM <?= number_format($brBest[$b] / 100) ?> · purata RM <?= number_format($brDays[$b] ? $brTot[$b] / $brDays[$b] / 100 : 0) ?></span></a><?php endforeach; ?></div>
<?php if ($only): ?><div class="fm-slr-card fm-slr-scroll"><h3>Jadual harian · <?= e($all[$only]) ?></h3><table class="fm-slr-t"><thead><tr><th>Tarikh</th><th>Tiket</th><th>Jualan</th></tr></thead><tbody><?php for ($i = 1; $i <= $days; $i++): ?><tr<?= $i === $today ? ' class="fm-slr-today"' : '' ?>><td><?= $i ?> <?= e(substr($mn[$month], 0, 3)) ?></td><td class="fm-num"><?= (int)($cells[$i][$only]['n'] ?? 0) ?></td><td class="fm-num"><b><?= fm_sales_rm($val($i, $only)) ?></b></td></tr><?php endfor; ?></tbody></table></div><?php else: ?><p class="muted small">Klik kad cawangan untuk lihat jadual hariannya.</p><?php endif; ?>
<?php endif; ?>
</section>
<?php
}

/** Laporan jualan Opay: jualan POS (status paid) ikut tarikh jualan, item bersih tolak refund; hydrogel (nama item mengandungi "hydrogel") diasingkan. */
/** @return array{branches: array<int,string>, cells: array<int,array<int,array{o:int,h:int}>>, days: int} cells[hari][cawangan] = sen lain-lain (o) dan hydrogel (h) */
function fm_opay_report_data(PDO $db, array $user, int $year, int $month): array
{
    $branches = fm_report_branches($db);
    [$scope, $sp] = FmRepair::scope($user, 's.branch_id');
    $from = sprintf('%04d-%02d-01', $year, $month);
    $to = date('Y-m-d', strtotime($from . ' +1 month'));
    $st = $db->prepare("SELECT DAY(s.created_at) AS d, s.branch_id AS b, (si.name LIKE '%hydrogel%') AS h, SUM((si.qty - si.refunded_qty) * si.unit_price_sen) AS sen
        FROM fm_v2_sale_items si JOIN fm_v2_sales s ON s.id = si.sale_id
        WHERE {$scope} AND s.status = 'paid' AND s.created_at >= ? AND s.created_at < ? GROUP BY DAY(s.created_at), s.branch_id, (si.name LIKE '%hydrogel%')");
    $st->execute(array_merge($sp, [$from, $to]));
    $cells = [];
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$d, $b, $h, $sen]) {
        if (!isset($branches[(int) $b])) continue;
        $cells[(int) $d][(int) $b] ??= ['o' => 0, 'h' => 0];
        $cells[(int) $d][(int) $b][$h ? 'h' : 'o'] += (int) $sen;
    }
    return ['branches' => $branches, 'cells' => $cells, 'days' => (int) date('t', strtotime($from))];
}
function fm_opay_report_page(array $user, PDO $db): void
{
    $year = (int) ($_GET['y'] ?? date('Y')); $month = (int) ($_GET['m'] ?? date('n'));
    if ($year < 2020 || $year > 2100) $year = (int) date('Y');
    if ($month < 1 || $month > 12) $month = (int) date('n');
    $view = in_array($_GET['v'] ?? '', ['cards', 'trend', 'rank'], true) ? $_GET['v'] : 'day';
    $kind = in_array($_GET['k'] ?? '', ['lain', 'hydro'], true) ? $_GET['k'] : '';
    $d = fm_opay_report_data($db, $user, $year, $month);
    $pm = $month === 1 ? [$year - 1, 12] : [$year, $month - 1]; $nm = $month === 12 ? [$year + 1, 1] : [$year, $month + 1];
    $pd = fm_opay_report_data($db, $user, $pm[0], $pm[1]);
    $all = $d['branches'];
    $only = (int) ($_GET['b'] ?? 0); $br = isset($all[$only]) ? [$only => $all[$only]] : $all;
    $days = $d['days']; $cells = $d['cells'];
    $val = static fn (array $c, int $day, int $b): int => $kind === 'hydro' ? ($c[$day][$b]['h'] ?? 0) : ($kind === 'lain' ? ($c[$day][$b]['o'] ?? 0) : ($c[$day][$b]['o'] ?? 0) + ($c[$day][$b]['h'] ?? 0));
    $dayTot = []; $dayO = []; $dayH = []; $brTot = array_fill_keys(array_keys($br), 0); $brO = $brTot; $brH = $brTot; $brBest = $brTot; $brPrev = $brTot; $brDays = $brTot;
    for ($i = 1; $i <= $days; $i++) { $dayTot[$i] = 0; $dayO[$i] = 0; $dayH[$i] = 0; foreach ($br as $b => $_) { $v = $val($cells, $i, $b); $dayTot[$i] += $v; $dayO[$i] += $cells[$i][$b]['o'] ?? 0; $dayH[$i] += $cells[$i][$b]['h'] ?? 0; $brTot[$b] += $v; $brO[$b] += $cells[$i][$b]['o'] ?? 0; $brH[$b] += $cells[$i][$b]['h'] ?? 0; $brBest[$b] = max($brBest[$b], $v); if ($v > 0) $brDays[$b]++; } }
    foreach ($pd['cells'] as $pdn => $_) foreach ($br as $b => $__) $brPrev[$b] += $val($pd['cells'], $pdn, $b);
    $grand = array_sum($brTot); $prevGrand = array_sum($brPrev); $maxCell = max(1, ...array_values($brBest));
    $active = count(array_filter($dayTot)); $bestDay = $grand > 0 ? array_search(max($dayTot), $dayTot, true) : 0;
    $bestBr = $grand > 0 ? array_search(max($brTot), $brTot, true) : 0;
    $mn = ['', 'Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
    $q = static fn (array $o): string => 'dashboard.php?' . http_build_query(array_merge(['module' => 'reports', 'r' => 'opay'], $o));
    $base = ['y' => $year, 'm' => $month, 'v' => $view] + ($only ? ['b' => $only] : []) + ($kind ? ['k' => $kind] : []);
    $today = ($year === (int) date('Y') && $month === (int) date('n')) ? (int) date('j') : 0;
    $cmp = static function (int $now, int $prev): string {
        if ($prev <= 0) return '<span class="muted small">Bulan lepas RM 0</span>';
        $p = (int) round(($now - $prev) * 100 / $prev);
        return '<span class="small" data-fm-style="color:' . ($p >= 0 ? '#4ade80' : '#f87171') . '">' . ($p >= 0 ? '▲' : '▼') . ' ' . abs($p) . '% berbanding bulan lepas (RM ' . number_format($prev / 100) . ')</span>';
    };
    ?>
<section class="fm-slr<?= $view === 'cards' || $view === 'trend' ? ' fm-slr-roomy' : '' ?>">
<div class="fm-slr-top"><div><h2>Laporan jualan Opay</h2><span class="muted small">Jualan Opay ikut tarikh jualan, tanpa item yang direfund</span></div>
<form method="get" action="dashboard.php" class="fm-slr-nav" data-fm-auto><input type="hidden" name="module" value="reports"><input type="hidden" name="r" value="opay"><input type="hidden" name="v" value="<?= e($view) ?>"><input type="hidden" name="y" value="<?= $year ?>"><input type="hidden" name="m" value="<?= $month ?>">
<a class="fm-slr-btn" href="<?= e($q(array_merge($base, ['y' => $pm[0], 'm' => $pm[1]]))) ?>" aria-label="Bulan sebelum">‹</a><b class="fm-slr-month"><?= e($mn[$month] . ' ' . $year) ?></b><a class="fm-slr-btn" href="<?= e($q(array_merge($base, ['y' => $nm[0], 'm' => $nm[1]]))) ?>" aria-label="Bulan depan">›</a>
<select name="k" aria-label="Jenis"><option value="">Semua jenis</option><option value="lain"<?= $kind === 'lain' ? ' selected' : '' ?>>Tanpa hydrogel</option><option value="hydro"<?= $kind === 'hydro' ? ' selected' : '' ?>>Hydrogel sahaja</option></select>
<select name="b" aria-label="Cawangan"><option value="0">Semua cawangan</option><?php foreach ($all as $id => $nme): ?><option value="<?= (int) $id ?>"<?= $id === $only ? ' selected' : '' ?>><?= e($nme) ?></option><?php endforeach; ?></select></form></div>
<div class="fm-slr-tabs"><?php foreach (['day' => 'Jadual harian', 'cards' => 'Kad cawangan', 'trend' => 'Trend', 'rank' => 'Ranking'] as $k => $lbl): ?><a class="<?= $k === $view ? 'is-on' : '' ?>" href="<?= e($q(array_merge($base, ['v' => $k]))) ?>"><?= e($lbl) ?></a><?php endforeach; ?></div>
<div class="fm-slr-kpi" data-fm-style="grid-template-columns:repeat(3,minmax(0,1fr))">
<div><span>Jumlah bulan ini</span><b class="y">RM <?= number_format($grand / 100) ?></b></div>
<div><span>Hydrogel</span><b data-fm-style="color:#38bdf8">RM <?= number_format(array_sum($brH) / 100) ?></b></div>
<div><span>Tanpa hydrogel</span><b>RM <?= number_format(array_sum($brO) / 100) ?></b></div>
<div><span>Purata sehari</span><b>RM <?= number_format($active ? $grand / $active / 100 : 0) ?></b></div>
<div><span>Cawangan terbaik</span><b><?= $bestBr ? e($br[$bestBr]) . ' · RM ' . number_format($brTot[$bestBr] / 100) : '–' ?></b></div>
<div><span>Hari terbaik</span><b><?= $bestDay ? $bestDay . ' ' . e($mn[$month]) . ' · RM ' . number_format($dayTot[$bestDay] / 100) : '–' ?></b></div></div>
<?php if ($grand === 0): ?><p class="muted">Tiada jualan Opay dalam bulan ini.</p><?php endif; ?>
<?php if ($view === 'day'): ?>
<div class="fm-slr-card fm-slr-scroll"><table class="fm-slr-t"><thead><tr><th>Tarikh</th><?php foreach ($br as $nme): ?><th><?= e($nme) ?></th><?php endforeach; ?><th>Jumlah</th><?php if (!$kind): ?><th>Hydrogel</th><?php endif; ?></tr></thead><tbody>
<?php $wk = array_fill_keys(array_keys($br), 0); $wkSum = 0; $wkH = 0; $wn = 0;
for ($i = 1; $i <= $days; $i++):
    echo '<tr' . ($i === $today ? ' class="fm-slr-today"' : '') . '><td>' . $i . ' ' . e(substr($mn[$month], 0, 3)) . '</td>';
    foreach ($br as $b => $_) { $v = $val($cells, $i, $b); $wk[$b] += $v; $a = $v > 0 ? round(min(1, $v / $maxCell) * 0.55, 2) : 0; echo '<td class="fm-num"' . ($a ? ' data-fm-style="background:rgba(250,204,21,' . $a . ')"' : '') . '>' . fm_sales_rm($v) . '</td>'; }
    $wkSum += $dayTot[$i]; $wkH += $dayH[$i];
    echo '<td class="fm-num"><b>' . fm_sales_rm($dayTot[$i]) . '</b></td>' . (!$kind ? '<td class="fm-num" data-fm-style="color:#38bdf8">' . fm_sales_rm($dayH[$i]) . '</td>' : '') . '</tr>';
    if ($i % 7 === 0 || $i === $days) { $wn++; echo '<tr class="fm-slr-wk"><td>Minggu ' . $wn . '</td>'; foreach ($br as $b => $_) echo '<td class="fm-num">' . fm_sales_rm($wk[$b], false) . '</td>'; echo '<td class="fm-num">' . fm_sales_rm($wkSum, false) . '</td>' . (!$kind ? '<td class="fm-num">' . fm_sales_rm($wkH, false) . '</td>' : '') . '</tr>'; $wk = array_fill_keys(array_keys($br), 0); $wkSum = 0; $wkH = 0; }
endfor; ?>
<tr class="fm-slr-wk fm-slr-all"><td>JUMLAH</td><?php foreach ($br as $b => $_): ?><td class="fm-num"><?= fm_sales_rm($brTot[$b], false) ?></td><?php endforeach; ?><td class="fm-num"><?= fm_sales_rm($grand, false) ?></td><?php if (!$kind): ?><td class="fm-num"><?= fm_sales_rm(array_sum($brH), false) ?></td><?php endif; ?></tr></tbody></table></div>
<?php elseif ($view === 'cards'): $ord = $brTot; arsort($ord); ?>
<div class="fm-slr-cards"><?php foreach ($ord as $b => $_): $nme = $br[$b];
    $pts = []; for ($i = 1; $i <= $days; $i++) $pts[] = round(($i - 1) * 220 / max(1, $days - 1)) . ',' . round(34 - $val($cells, $i, $b) * 32 / max(1, $brBest[$b]));
    ?><div class="fm-slr-card fm-slr-bc"><div><b><?= e($nme) ?></b><span class="muted"><?= $grand ? (int) round($brTot[$b] * 100 / $grand) : 0 ?>%</span></div><strong>RM <?= number_format($brTot[$b] / 100) ?></strong><svg width="220" height="36" viewBox="0 0 220 36" role="img" aria-label="Graf jualan harian"><polyline points="<?= e(implode(' ', $pts)) ?>" fill="none" stroke="#facc15" stroke-width="2"/></svg><span class="muted small">Purata RM <?= number_format($brDays[$b] ? $brTot[$b] / $brDays[$b] / 100 : 0) ?>/hari<?= !$kind ? ' · hydrogel RM ' . number_format($brH[$b] / 100) : '' ?></span><?= $cmp($brTot[$b], $brPrev[$b]) ?></div><?php endforeach; ?></div>
<?php elseif ($view === 'trend'): $mx = max(1, ...array_values($dayTot)); ?>
<div class="fm-slr-card"><div data-fm-style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap"><h3>Jualan harian<?= $only ? ' · ' . e($all[$only]) : ' semua cawangan' ?></h3><span class="muted small">Purata RM <?= number_format($active ? $grand / $active / 100 : 0) ?>/hari · <?= $cmp($grand, $prevGrand) ?></span></div>
<div data-fm-style="display:flex;gap:4px;align-items:flex-end;height:210px;margin-top:10px"><?php for ($i = 1; $i <= $days; $i++): $h = (int) round($dayTot[$i] * 190 / $mx); $hy = $dayTot[$i] > 0 ? (int) round($h * ($kind ? ($kind === 'hydro' ? 1 : 0) : $dayH[$i] / $dayTot[$i])) : 0; ?><div data-fm-style="flex:1;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;height:100%" title="<?= $i ?> <?= e($mn[$month]) ?>: RM <?= number_format($dayTot[$i] / 100) ?>"><div data-fm-style="width:70%;height:<?= $h - $hy ?>px;background:<?= $i === $today ? '#facc15' : '#a88b05' ?>"></div><div data-fm-style="width:70%;height:<?= $hy ?>px;background:#38bdf8"></div><span class="muted" data-fm-style="font-size:10px;margin-top:4px"><?= $i ?></span></div><?php endfor; ?></div>
<p class="muted small">Kuning = tanpa hydrogel, biru = hydrogel.</p></div>
<?php if (!$only): $top = $brTot; arsort($top); $top = array_slice($top, 0, 3, true); ?><div class="fm-slr-cards"><?php foreach ($top as $b => $_):
    $pts = []; for ($i = 1; $i <= $days; $i++) $pts[] = round(($i - 1) * 300 / max(1, $days - 1)) . ',' . round(46 - $val($cells, $i, $b) * 44 / max(1, $brBest[$b]));
    $wkv = []; for ($w = 0; $w < 4; $w++) { $s = 0; for ($i = $w * 7 + 1; $i <= min($days, $w * 7 + 7); $i++) $s += $val($cells, $i, $b); $wkv[] = 'RM ' . number_format($s / 100); } ?><div class="fm-slr-card"><div data-fm-style="display:flex;justify-content:space-between"><b data-fm-style="color:#facc15"><?= e($br[$b]) ?></b><b>RM <?= number_format($brTot[$b] / 100) ?></b></div><svg width="100%" height="50" viewBox="0 0 300 50" preserveAspectRatio="none"><polyline points="<?= e(implode(' ', $pts)) ?>" fill="none" stroke="#facc15" stroke-width="2"/></svg><span class="muted small">Minggu 1–4: <?= e(implode(' · ', $wkv)) ?></span></div><?php endforeach; ?></div><?php endif; ?>
<?php else: $ord = $brTot; arsort($ord); $mxB = max(1, ...array_values($brTot)); ?>
<div class="fm-slr-card fm-slr-scroll"><table class="fm-slr-t"><thead><tr><th>#</th><th>Cawangan</th><th data-fm-style="text-align:left;width:26%">Bahagian</th><th>Hari ada jualan</th><th>Purata/hari</th><th>Hydrogel</th><th>Bulan lepas</th><th>Jumlah</th></tr></thead><tbody>
<?php $n = 0; foreach ($ord as $b => $v): $n++; ?><tr><td><?= $n ?></td><td><b><?= e($br[$b]) ?></b></td><td data-fm-style="text-align:left"><div class="fm-slr-bar"><span data-fm-style="width:<?= (int) round($v * 100 / $mxB) ?>%"></span></div></td><td class="fm-num"><?= $brDays[$b] ?>/<?= $days ?></td><td class="fm-num">RM <?= number_format($brDays[$b] ? $v / $brDays[$b] / 100 : 0) ?></td><td class="fm-num" data-fm-style="color:#38bdf8">RM <?= number_format($brH[$b] / 100) ?></td><td class="fm-num" data-fm-style="color:<?= $v >= $brPrev[$b] ? '#4ade80' : '#f87171' ?>">RM <?= number_format($brPrev[$b] / 100) ?></td><td class="fm-num"><b>RM <?= number_format($v / 100) ?></b></td></tr><?php endforeach; ?>
<tr class="fm-slr-wk fm-slr-all"><td></td><td>JUMLAH</td><td></td><td></td><td class="fm-num">RM <?= number_format($active ? $grand / $active / 100 : 0) ?></td><td class="fm-num">RM <?= number_format(array_sum($brH) / 100) ?></td><td class="fm-num">RM <?= number_format($prevGrand / 100) ?></td><td class="fm-num">RM <?= number_format($grand / 100) ?></td></tr></tbody></table></div>
<?php endif; ?>
</section>
<?php
}

/** Laporan tiket technician: tiket diterima (tarikh terima) ikut technician yang ditugaskan, dikumpul ikut cawangan technician. Cancelled tidak dikira; tiket tanpa technician tidak dikira. */
/** @return array{branches: array<int,string>, techs: array<int,array{name:string,branch:int}>, cells: array<int,array<int,int>>, days: int} cells[hari][technician] = bilangan */
function fm_tech_report_data(PDO $db, array $user, int $year, int $month): array
{
    $branches = fm_report_branches($db);
    [$scope, $sp] = FmRepair::scope($user, 'r.branch_id');
    $from = sprintf('%04d-%02d-01', $year, $month);
    $to = date('Y-m-d', strtotime($from . ' +1 month'));
    $st = $db->prepare("SELECT DAY(r.created_at), r.assigned_to, u.username, COALESCE(u.branch_id, r.branch_id), COUNT(*) FROM fm_v2_repairs r JOIN fm_v2_users u ON u.id = r.assigned_to WHERE {$scope} AND r.status <> 'cancelled' AND r.assigned_to IS NOT NULL AND r.created_at >= ? AND r.created_at < ? GROUP BY DAY(r.created_at), r.assigned_to, u.username, COALESCE(u.branch_id, r.branch_id)");
    $st->execute(array_merge($sp, [$from, $to]));
    $cells = []; $techs = [];
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$d, $t, $name, $b, $n]) {
        if (!isset($branches[(int)$b])) continue; // Management / Stor Utama dikecualikan
        $techs[(int)$t] = ['name' => (string)$name, 'branch' => (int)$b];
        $cells[(int)$d][(int)$t] = ($cells[(int)$d][(int)$t] ?? 0) + (int)$n;
    }
    uasort($techs, static fn (array $a, array $c): int => [$a['branch'], strtolower($a['name'])] <=> [$c['branch'], strtolower($c['name'])]);
    return ['branches' => $branches, 'techs' => $techs, 'cells' => $cells, 'days' => (int)date('t', strtotime($from))];
}

function fm_tech_report_page(array $user, PDO $db): void
{
    $year = (int)($_GET['y'] ?? date('Y')); $month = (int)($_GET['m'] ?? date('n'));
    if ($year < 2020 || $year > 2100) $year = (int)date('Y');
    if ($month < 1 || $month > 12) $month = (int)date('n');
    $view = in_array($_GET['v'] ?? '', ['week', 'cards'], true) ? $_GET['v'] : 'daily';
    $d = fm_tech_report_data($db, $user, $year, $month);
    $pm = $month === 1 ? [$year - 1, 12] : [$year, $month - 1]; $nm = $month === 12 ? [$year + 1, 1] : [$year, $month + 1];
    $prev = fm_tech_report_data($db, $user, $pm[0], $pm[1]);
    $B = $d['branches']; $T = $d['techs']; $days = $d['days']; $cells = $d['cells'];
    $tt = []; foreach ($T as $t => $_) { $tt[$t] = 0; for ($i = 1; $i <= $days; $i++) $tt[$t] += $cells[$i][$t] ?? 0; }
    $pt = []; foreach ($prev['cells'] as $row) foreach ($row as $t => $v) $pt[$t] = ($pt[$t] ?? 0) + $v;
    $byB = []; foreach ($T as $t => $x) $byB[$x['branch']][] = $t;
    $bt = []; foreach ($byB as $b => $ts) $bt[$b] = array_sum(array_map(static fn (int $t): int => $tt[$t], $ts));
    $mn = ['', 'Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
    $q = static fn (array $o): string => 'dashboard.php?' . http_build_query(array_merge(['module' => 'reports', 'r' => 'tech'], $o));
    $base = ['y' => $year, 'm' => $month, 'v' => $view];
    $today = ($year === (int)date('Y') && $month === (int)date('n')) ? (int)date('j') : 0;
    $z = '<span class="fm-slr-z">–</span>';
    ?>
<section class="fm-slr fm-tch<?= $view === 'daily' ? '' : ' fm-slr-roomy' ?>">
<div class="fm-slr-top"><div><h2>Laporan tiket technician</h2><span class="muted small">Tiket diterima bulan ini ikut technician yang ditugaskan (tarikh terima, tanpa Cancelled)</span></div>
<div class="fm-slr-nav"><a class="fm-slr-btn" href="<?= e($q(array_merge($base, ['y' => $pm[0], 'm' => $pm[1]]))) ?>" aria-label="Bulan sebelum">‹</a><b class="fm-slr-month"><?= e($mn[$month] . ' ' . $year) ?></b><a class="fm-slr-btn" href="<?= e($q(array_merge($base, ['y' => $nm[0], 'm' => $nm[1]]))) ?>" aria-label="Bulan depan">›</a></div></div>
<div class="fm-slr-tabs"><?php foreach (['daily' => 'Jadual harian', 'week' => 'Minggu demi minggu', 'cards' => 'Kad technician'] as $k => $lbl): ?><a class="<?= $k === $view ? 'is-on' : '' ?>" href="<?= e($q(array_merge($base, ['v' => $k]))) ?>"><?= e($lbl) ?></a><?php endforeach; ?></div>
<?php if (!$T): ?><p class="muted">Tiada tiket bertugas kepada technician dalam bulan ini.</p>
<?php elseif ($view === 'daily'): ?>
<div class="fm-tch-split"><div class="fm-slr-card fm-slr-scroll"><table class="fm-slr-t fm-tch-t"><thead><tr><th rowspan="2">Tarikh</th><?php $k = 0; foreach ($byB as $b => $ts): ?><th colspan="<?= count($ts) ?>" class="fm-tch-bh <?= $k++ % 2 ? 'is-b' : 'is-a' ?>"><?= e($B[$b]) ?></th><?php endforeach; ?></tr><tr><?php foreach ($byB as $ts) foreach ($ts as $t): ?><th><?= e($T[$t]['name']) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php $wk = []; $wn = 0;
for ($i = 1; $i <= $days; $i++):
    echo '<tr' . ($i === $today ? ' class="fm-slr-today"' : '') . '><td>' . $i . ' ' . e(substr($mn[$month], 0, 3)) . '</td>';
    foreach ($byB as $ts) foreach ($ts as $t) { $v = $cells[$i][$t] ?? 0; $wk[$t] = ($wk[$t] ?? 0) + $v; echo '<td class="fm-num">' . ($v ?: $z) . '</td>'; }
    echo '</tr>';
    if ($i % 7 === 0 || $i === $days) { $wn++; echo '<tr class="fm-slr-wk"><td>Minggu ' . $wn . '</td>'; foreach ($byB as $ts) foreach ($ts as $t) echo '<td class="fm-num">' . ($wk[$t] ?? 0) . '</td>'; echo '</tr>'; $wk = []; }
endfor; ?>
<tr class="fm-slr-wk fm-slr-all"><td>JUMLAH</td><?php foreach ($byB as $ts) foreach ($ts as $t): ?><td class="fm-num"><?= $tt[$t] ?></td><?php endforeach; ?></tr></tbody></table></div>
<div class="fm-slr-card"><h3>Jumlah unit sebulan</h3><?php foreach ($byB as $b => $ts): ?><div class="fm-tch-side"><span class="muted small"><?= e($B[$b]) ?></span><?php foreach ($ts as $t): ?><div><span><?= e($T[$t]['name']) ?></span><b><?= $tt[$t] ?></b></div><?php endforeach; ?><div class="fm-tch-sum"><span>Jumlah</span><b><?= $bt[$b] ?></b></div></div><?php endforeach; ?></div></div>
<?php elseif ($view === 'week'): $nw = (int)ceil($days / 7); ?>
<?php foreach ($byB as $b => $ts): $pb = 0; foreach ($ts as $t) $pb += $pt[$t] ?? 0; $diff = $bt[$b] - $pb; ?>
<div class="fm-slr-card fm-slr-scroll"><div class="fm-tch-bhead"><b><?= e($B[$b]) ?></b><span><strong><?= $bt[$b] ?></strong> unit <em data-fm-style="color:<?= $diff >= 0 ? '#4ade80' : '#f87171' ?>"><?= $diff >= 0 ? '▲ +' : '▼ ' ?><?= $diff ?> berbanding bulan lepas (<?= $pb ?>)</em></span></div>
<table class="fm-slr-t"><thead><tr><th>Technician</th><?php for ($w = 1; $w <= $nw; $w++): ?><th>Minggu <?= $w ?></th><?php endfor; ?><th>Jumlah</th><th>Bulan lepas</th></tr></thead><tbody>
<?php foreach ($ts as $t): $p = $pt[$t] ?? 0; $df = $tt[$t] - $p; ?><tr><td><?= e($T[$t]['name']) ?></td><?php for ($w = 0; $w < $nw; $w++): $s = 0; for ($i = $w * 7 + 1; $i <= min($days, $w * 7 + 7); $i++) $s += $cells[$i][$t] ?? 0; ?><td class="fm-num"><?= $s ?: $z ?></td><?php endfor; ?><td class="fm-num"><b><?= $tt[$t] ?></b></td><td class="fm-num" data-fm-style="color:<?= $df >= 0 ? '#4ade80' : '#f87171' ?>"><?= $p ?> (<?= $df >= 0 ? '+' : '' ?><?= $df ?>)</td></tr><?php endforeach; ?></tbody></table></div>
<?php endforeach; ?>
<?php else: $mx = max(1, max($tt)); ?>
<?php foreach ($byB as $b => $ts): ?><h3 class="fm-tch-bt"><?= e($B[$b]) ?> <span class="muted small">· <?= $bt[$b] ?> unit</span></h3>
<div class="fm-slr-cards"><?php foreach ($ts as $t):
    $best = 0; $pts = []; for ($i = 1; $i <= $days; $i++) $best = max($best, $cells[$i][$t] ?? 0);
    for ($i = 1; $i <= $days; $i++) $pts[] = round(($i - 1) * 220 / max(1, $days - 1)) . ',' . round(34 - ($cells[$i][$t] ?? 0) * 32 / max(1, $best));
    ?><div class="fm-slr-card fm-slr-bc"><div><b><?= e($T[$t]['name']) ?></b><strong><?= $tt[$t] ?></strong></div><svg width="220" height="36" viewBox="0 0 220 36" role="img" aria-label="Graf harian <?= e($T[$t]['name']) ?>"><polyline points="<?= e(implode(' ', $pts)) ?>" fill="none" stroke="#facc15" stroke-width="2"/></svg><span class="fm-slr-bar"><span data-fm-style="width:<?= (int)round($tt[$t] * 100 / $mx) ?>%"></span></span><span class="muted small">Purata <?= number_format($tt[$t] / $days, 1) ?>/hari · terbanyak <?= $best ?></span></div><?php endforeach; ?></div><?php endforeach; ?>
<?php endif; ?>
</section>
<?php
}

/** Laporan status tiket: tiket diterima mengikut tarikh terima (created_at), kumpulan status semasa, setiap cawangan. */
const FM_STATUS_REPORT_GROUPS = ['Delivered' => 'D', 'Complete' => 'C', 'Repair' => 'Rep', 'Reject' => 'Rej', 'Pending' => 'Pen', 'Return' => 'Ret'];
const FM_STATUS_REPORT_COLORS = ['Delivered' => '#4ade80', 'Complete' => '#60a5fa', 'Repair' => '#facc15', 'Reject' => '#f87171', 'Pending' => '#fb923c', 'Return' => '#a78bfa'];
const FM_STATUS_REPORT_REJECT_WARN = 2.0;
const FM_STATUS_REPORT_PENDING_WARN = 5;

/** @return array{branches: array<int,string>, cells: array<int,array<int,array<string,int>>>, days: int} cells[hari][cawangan][status] = bilangan */
function fm_status_report_data(PDO $db, array $user, int $year, int $month): array
{
    $branches = fm_report_branches($db);
    [$scope, $sp] = FmRepair::scope($user, 'r.branch_id');
    $from = sprintf('%04d-%02d-01', $year, $month);
    $to = date('Y-m-d', strtotime($from . ' +1 month'));
    $st = $db->prepare("SELECT DAY(r.created_at), r.branch_id, r.status, r.kind, COUNT(*) FROM fm_v2_repairs r WHERE {$scope} AND r.created_at >= ? AND r.created_at < ? GROUP BY DAY(r.created_at), r.branch_id, r.status, r.kind");
    $st->execute(array_merge($sp, [$from, $to]));
    $cells = [];
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$d, $b, $status, $kind, $n]) {
        $g = FmRepair::displayStatus(['status' => $status, 'kind' => $kind]);
        if (!isset(FM_STATUS_REPORT_GROUPS[$g])) continue; // Cancelled tidak dikira
        $cells[(int)$d][(int)$b][$g] = ($cells[(int)$d][(int)$b][$g] ?? 0) + (int)$n;
    }
    return ['branches' => $branches, 'cells' => $cells, 'days' => (int)date('t', strtotime($from))];
}

function fm_status_report_page(array $user, PDO $db): void
{
    $year = (int)($_GET['y'] ?? date('Y')); $month = (int)($_GET['m'] ?? date('n'));
    if ($year < 2020 || $year > 2100) $year = (int)date('Y');
    if ($month < 1 || $month > 12) $month = (int)date('n');
    $view = in_array($_GET['v'] ?? '', ['heat', 'trend'], true) ? $_GET['v'] : 'cards';
    $sel = isset(FM_STATUS_REPORT_GROUPS[$_GET['s'] ?? '']) ? (string)$_GET['s'] : '';
    $d = fm_status_report_data($db, $user, $year, $month);
    $pm = $month === 1 ? [$year - 1, 12] : [$year, $month - 1]; $nm = $month === 12 ? [$year + 1, 1] : [$year, $month + 1];
    $prev = fm_status_report_data($db, $user, $pm[0], $pm[1]);
    $all = $d['branches']; $only = (int)($_GET['b'] ?? 0);
    $br = ($view !== 'cards' && isset($all[$only])) ? [$only => $all[$only]] : $all;
    if ($view === 'cards') $only = isset($all[$only]) ? $only : 0;
    $days = $d['days']; $cells = $d['cells'];
    $G = array_keys(FM_STATUS_REPORT_GROUPS);
    $n = static fn (array $c, int $day, int $b, string $g): int => $c[$day][$b][$g] ?? 0;
    // Jumlah: cawangan x status, hari x status, hari x cawangan (ikut status dipilih atau semua).
    $bt = []; $dt = []; $tot = array_fill_keys($G, 0); $ptot = array_fill_keys($G, 0);
    foreach ($all as $b => $_) $bt[$b] = array_fill_keys($G, 0);
    for ($i = 1; $i <= $days; $i++) { $dt[$i] = array_fill_keys($G, 0); foreach ($all as $b => $_) foreach ($G as $g) { $v = $n($cells, $i, $b, $g); if (isset($br[$b])) { $dt[$i][$g] += $v; $tot[$g] += $v; } $bt[$b][$g] += $v; } }
    for ($i = 1; $i <= $prev['days']; $i++) foreach ($prev['branches'] as $b => $_) { if (!isset($br[$b])) continue; foreach ($G as $g) $ptot[$g] += $n($prev['cells'], $i, $b, $g); }
    $grand = array_sum($tot);
    $mn = ['', 'Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
    $q = static fn (array $o): string => 'dashboard.php?' . http_build_query(array_merge(['module' => 'reports', 'r' => 'status'], $o));
    $base = ['y' => $year, 'm' => $month, 'v' => $view] + ($only ? ['b' => $only] : []) + ($sel ? ['s' => $sel] : []);
    $today = ($year === (int)date('Y') && $month === (int)date('n')) ? (int)date('j') : 0;
    $pct = static fn (int $a, int $b): string => $b > 0 ? number_format($a * 100 / $b, 1) . '%' : '0%';
    ?>
<section class="fm-slr fm-sts<?= $view === 'heat' ? '' : ' fm-slr-roomy' ?>">
<div class="fm-slr-top"><div><h2>Laporan status tiket</h2><span class="muted small">Tiket diterima bulan ini, ikut status semasa (Delivered, Complete, Repair, Reject, Pending, Return)</span></div>
<form method="get" action="dashboard.php" class="fm-slr-nav" data-fm-auto><input type="hidden" name="module" value="reports"><input type="hidden" name="r" value="status"><input type="hidden" name="v" value="<?= e($view) ?>"><input type="hidden" name="y" value="<?= $year ?>"><input type="hidden" name="m" value="<?= $month ?>"><?php if ($sel): ?><input type="hidden" name="s" value="<?= e($sel) ?>"><?php endif; ?>
<a class="fm-slr-btn" href="<?= e($q(array_merge($base, ['y' => $pm[0], 'm' => $pm[1]]))) ?>" aria-label="Bulan sebelum">‹</a><b class="fm-slr-month"><?= e($mn[$month] . ' ' . $year) ?></b><a class="fm-slr-btn" href="<?= e($q(array_merge($base, ['y' => $nm[0], 'm' => $nm[1]]))) ?>" aria-label="Bulan depan">›</a>
<?php if ($view !== 'cards'): ?><select name="b" aria-label="Cawangan"><option value="0">Semua cawangan</option><?php foreach ($all as $id => $nme): ?><option value="<?= (int)$id ?>"<?= $id === $only ? ' selected' : '' ?>><?= e($nme) ?></option><?php endforeach; ?></select><?php endif; ?></form></div>
<div class="fm-slr-tabs"><?php foreach (['cards' => 'Kad cawangan', 'heat' => 'Jadual harian', 'trend' => 'Trend'] as $k => $lbl): ?><a class="<?= $k === $view ? 'is-on' : '' ?>" href="<?= e($q(array_merge($base, ['v' => $k]))) ?>"><?= e($lbl) ?></a><?php endforeach; ?></div>
<?php if ($grand === 0): ?><p class="muted">Tiada tiket diterima dalam bulan ini.</p><?php endif; ?>
<?php if ($view === 'cards'): ?>
<div class="fm-slr-cards"><?php foreach ($all as $b => $nme):
    $t = array_sum($bt[$b]); if ($t === 0 && $only !== $b) continue;
    $warn = $t > 0 && ($bt[$b]['Reject'] * 100 / $t > FM_STATUS_REPORT_REJECT_WARN || $bt[$b]['Pending'] > FM_STATUS_REPORT_PENDING_WARN);
    ?><a class="fm-slr-card fm-slr-bc fm-sts-card<?= $only === $b ? ' is-on' : '' ?><?= $warn ? ' is-warn' : '' ?>" href="<?= e($q(['y' => $year, 'm' => $month, 'v' => 'cards', 'b' => $only === $b ? 0 : $b])) ?>"><div><b><?= e($nme) ?></b><span class="muted"><?= $t ?> unit</span></div>
<span class="fm-sts-bar"><?php foreach ($G as $g): if ($bt[$b][$g] > 0): ?><i data-fm-style="width:<?= max(1.5, round($bt[$b][$g] * 100 / $t, 1)) ?>%;background:<?= FM_STATUS_REPORT_COLORS[$g] ?>" title="<?= e($g . ' ' . $bt[$b][$g]) ?>"></i><?php endif; endforeach; ?></span>
<span class="fm-sts-leg"><?php foreach ($G as $g): ?><span><i class="fm-sts-dot" data-fm-style="background:<?= FM_STATUS_REPORT_COLORS[$g] ?>"></i><?= e(FM_STATUS_REPORT_GROUPS[$g]) ?> <b><?= $bt[$b][$g] ?></b></span><?php endforeach; ?></span>
<?php if ($warn): ?><span class="fm-sts-w">⚠ Reject <?= e($pct($bt[$b]['Reject'], $t)) ?> · Pending <?= $bt[$b]['Pending'] ?></span><?php else: ?><span class="fm-sts-ok">✓ Normal</span><?php endif; ?></a><?php endforeach; ?></div>
<?php if ($only): ?><div class="fm-slr-card fm-slr-scroll"><h3>Jadual harian · <?= e($all[$only]) ?></h3><table class="fm-slr-t"><thead><tr><th>Tarikh</th><?php foreach (FM_STATUS_REPORT_GROUPS as $g => $ab): ?><th title="<?= e($g) ?>"><?= e($ab) ?></th><?php endforeach; ?><th>Tot</th></tr></thead><tbody><?php for ($i = 1; $i <= $days; $i++): $rt = 0; ?><tr<?= $i === $today ? ' class="fm-slr-today"' : '' ?>><td><?= $i ?> <?= e(substr($mn[$month], 0, 3)) ?></td><?php foreach ($G as $g): $v = $n($cells, $i, $only, $g); $rt += $v; ?><td class="fm-num"><?= $v ?: '<span class="fm-slr-z">–</span>' ?></td><?php endforeach; ?><td class="fm-num"><b><?= $rt ?: '–' ?></b></td></tr><?php endfor; ?></tbody></table></div><?php else: ?><p class="muted small">Klik kad cawangan untuk lihat jadual hariannya. Amaran merah jika Reject melebihi <?= FM_STATUS_REPORT_REJECT_WARN ?>% atau Pending melebihi <?= FM_STATUS_REPORT_PENDING_WARN ?>.</p><?php endif; ?>
<?php elseif ($view === 'heat'): $maxCell = 1; ?>
<div class="fm-sts-chips"><?php foreach (['' => 'Jumlah'] + array_combine($G, $G) as $k => $lbl): ?><a class="fm-sts-chip<?= $k === $sel ? ' is-on' : '' ?>" href="<?= e($q(array_merge($base, ['s' => $k ?: null]))) ?>"><?= e($lbl) ?></a><?php endforeach; ?></div>
<?php
    $cv = static function (int $day, int $b) use ($n, $G, $sel, $cells): int { if ($sel) return $n($cells, $day, $b, $sel); $s = 0; foreach ($G as $g) $s += $n($cells, $day, $b, $g); return $s; };
    for ($i = 1; $i <= $days; $i++) foreach ($br as $b => $_) $maxCell = max($maxCell, $cv($i, $b));
    $rgb = $sel ? FM_STATUS_REPORT_COLORS[$sel] : '#facc15'; [$rr, $gg, $bb2] = sscanf($rgb, '#%02x%02x%02x');
?>
<div class="fm-slr-card fm-slr-scroll"><table class="fm-slr-t"><thead><tr><th>Tarikh</th><?php foreach ($br as $nme): ?><th><?= e($nme) ?></th><?php endforeach; ?><th>Jumlah</th></tr></thead><tbody>
<?php $wk = array_fill_keys(array_keys($br), 0); $wkSum = 0; $wn = 0; $bsum = array_fill_keys(array_keys($br), 0);
for ($i = 1; $i <= $days; $i++):
    echo '<tr' . ($i === $today ? ' class="fm-slr-today"' : '') . '><td>' . $i . ' ' . e(substr($mn[$month], 0, 3)) . '</td>'; $rs = 0;
    foreach ($br as $b => $_) { $v = $cv($i, $b); $rs += $v; $wk[$b] += $v; $bsum[$b] += $v; $a = $v > 0 ? round(min(1, $v / $maxCell) * 0.55, 2) : 0; echo '<td class="fm-num"' . ($a ? ' data-fm-style="background:rgba(' . "$rr,$gg,$bb2" . ',' . $a . ')"' : '') . '>' . ($v ?: '<span class="fm-slr-z">–</span>') . '</td>'; }
    $wkSum += $rs; echo '<td class="fm-num"><b>' . ($rs ?: '<span class="fm-slr-z">–</span>') . '</b></td></tr>';
    if ($i % 7 === 0 || $i === $days) { $wn++; echo '<tr class="fm-slr-wk"><td>Minggu ' . $wn . '</td>'; foreach ($br as $b => $_) echo '<td class="fm-num">' . $wk[$b] . '</td>'; echo '<td class="fm-num">' . $wkSum . '</td></tr>'; $wk = array_fill_keys(array_keys($br), 0); $wkSum = 0; }
endfor; ?>
<tr class="fm-slr-wk fm-slr-all"><td>JUMLAH</td><?php foreach ($br as $b => $_): ?><td class="fm-num"><?= $bsum[$b] ?></td><?php endforeach; ?><td class="fm-num"><?= array_sum($bsum) ?></td></tr></tbody></table></div>
<?php else: ?>
<div class="fm-sts-trend"><?php foreach ($G as $g):
    $pts = []; $mx = max(1, max(array_column($dt, $g) ?: [1]));
    for ($i = 1; $i <= $days; $i++) $pts[] = round(($i - 1) * 220 / max(1, $days - 1)) . ',' . round(34 - $dt[$i][$g] * 32 / $mx);
    $top = 0; $topN = ''; foreach ($br as $b => $nme) if ($bt[$b][$g] > $top) { $top = $bt[$b][$g]; $topN = $nme; }
    $diff = $tot[$g] - $ptot[$g]; $worse = in_array($g, ['Reject', 'Pending', 'Return'], true) ? $diff > 0 : $diff < 0;
    ?><div class="fm-slr-card"><div class="fm-sts-th"><span><i class="fm-sts-dot" data-fm-style="background:<?= FM_STATUS_REPORT_COLORS[$g] ?>"></i><?= e($g) ?></span><b data-fm-style="color:<?= FM_STATUS_REPORT_COLORS[$g] ?>"><?= $tot[$g] ?></b></div>
<svg width="100%" height="36" viewBox="0 0 220 36" preserveAspectRatio="none" role="img" aria-label="Graf harian <?= e($g) ?>"><polyline points="<?= e(implode(' ', $pts)) ?>" fill="none" stroke="<?= FM_STATUS_REPORT_COLORS[$g] ?>" stroke-width="2"/></svg>
<span class="muted small"><?= $top ? e($topN) . ' ' . $top . ' · terbanyak' : 'Tiada' ?></span>
<span class="small" data-fm-style="color:<?= $diff === 0 ? '#8a8a8a' : ($worse ? '#f87171' : '#4ade80') ?>"><?= $diff === 0 ? '= sama seperti bulan lepas' : ($diff > 0 ? '▲ +' : '▼ ') . $diff . ' berbanding bulan lepas (' . $ptot[$g] . ')' ?></span></div><?php endforeach; ?></div>
<?php endif; ?>
</section>
<?php
}

/**
 * Laporan untung rugi (owner sahaja). Satu bulan, setiap cawangan:
 * hasil = servis dibayar penuh (tarikh bayaran) + Opay (tarikh jualan, tolak refund);
 * kos jualan = kos item alat ganti pada invois + kos item Opay (tolak refund);
 * perbelanjaan = gaji, komisen dan caruman majikan (Kehadiran), claim staf diluluskan/dibayar, perbelanjaan cawangan dibayar (bukan "Pembelian", kerana kosnya sudah dalam kos jualan).
 * Sasaran disimpan di fm_v2_settings 'profit_target' (sen); tiada SQL baharu.
 */
const FM_PL_FIELDS = ['svc', 'svc_n', 'svc_cost', 'opay', 'opay_n', 'opay_cost', 'exp', 'claim', 'wage', 'comm', 'er'];
/** @return array{rows: array<int,array<string,int>>, cats: array<string,int>, notes: list<string>} rows[cawangan] dalam sen */
function fm_profit_report_data(PDO $db, int $year, int $month): array
{
    require_once __DIR__ . '/staff.php'; require_once __DIR__ . '/attendance.php';
    $from = sprintf('%04d-%02d-01', $year, $month);
    $to = date('Y-m-d', strtotime($from . ' +1 month'));
    $rows = []; $cats = []; $notes = [];
    foreach ($db->query('SELECT id FROM fm_v2_branches')->fetchAll(PDO::FETCH_COLUMN) as $id) $rows[(int) $id] = array_fill_keys(FM_PL_FIELDS, 0);
    $add = static function (int $b, string $k, int $v) use (&$rows): void { $rows[$b] ??= array_fill_keys(FM_PL_FIELDS, 0); $rows[$b][$k] += $v; };
    $st = $db->prepare("SELECT x.branch_id, SUM(pay.paid_sen), COUNT(*), SUM(COALESCE(pp.cost, 0))
        FROM fm_v2_repairs x
        JOIN (SELECT repair_id, SUM(CASE WHEN type = 'refund' THEN -amount_sen ELSE amount_sen END) AS paid_sen, MAX(CASE WHEN type <> 'refund' THEN created_at END) AS last_paid FROM fm_v2_repair_payments GROUP BY repair_id) pay ON pay.repair_id = x.id
        LEFT JOIN (SELECT rp.repair_id, SUM(rp.qty * rp.unit_price_sen) AS parts, SUM(rp.qty * it.cost_sen) AS cost FROM fm_v2_repair_parts rp JOIN fm_v2_parts p ON p.id = rp.part_id JOIN fm_v2_items it ON it.id = p.item_id GROUP BY rp.repair_id) pp ON pp.repair_id = x.id
        WHERE pay.paid_sen > 0 AND pay.paid_sen >= COALESCE(pp.parts, 0) + x.labour_sen + x.warranty_extra_sen AND pay.last_paid >= ? AND pay.last_paid < ? GROUP BY x.branch_id");
    $st->execute([$from, $to]);
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$b, $sen, $n, $cost]) { $add((int) $b, 'svc', (int) $sen); $add((int) $b, 'svc_n', (int) $n); $add((int) $b, 'svc_cost', (int) $cost); }
    $st = $db->prepare("SELECT s.branch_id, SUM((si.qty - si.refunded_qty) * si.unit_price_sen), SUM(GREATEST(si.qty - si.refunded_qty, 0)), SUM((si.qty - si.refunded_qty) * si.unit_cost_sen)
        FROM fm_v2_sale_items si JOIN fm_v2_sales s ON s.id = si.sale_id WHERE s.status = 'paid' AND s.created_at >= ? AND s.created_at < ? GROUP BY s.branch_id");
    $st->execute([$from, $to]);
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$b, $sen, $n, $cost]) { $add((int) $b, 'opay', (int) $sen); $add((int) $b, 'opay_n', (int) $n); $add((int) $b, 'opay_cost', (int) $cost); }
    try {
        $st = $db->prepare("SELECT branch_id, category, SUM(amount_sen) FROM fm_v2_expenses WHERE kind = 'expense' AND status = 'paid' AND exp_date >= ? AND exp_date < ? GROUP BY branch_id, category");
        $st->execute([$from, $to]);
        foreach ($st->fetchAll(PDO::FETCH_NUM) as [$b, $c, $sen]) { $add((int) $b, 'exp', (int) $sen); $cats[(string) $c] = ($cats[(string) $c] ?? 0) + (int) $sen; }
    } catch (Throwable $ex) { error_log('Fix Mobile profit report: expenses unavailable'); $notes[] = 'Perbelanjaan cawangan tidak dapat dibaca.'; }
    try {
        $st = $db->prepare("SELECT u.branch_id, SUM(c.amount_sen) FROM fm_v2_claims c JOIN fm_v2_users u ON u.id = c.user_id WHERE c.status IN ('approved', 'paid') AND c.amount_sen IS NOT NULL AND c.claim_date >= ? AND c.claim_date < ? GROUP BY u.branch_id");
        $st->execute([$from, $to]);
        foreach ($st->fetchAll(PDO::FETCH_NUM) as [$b, $sen]) $add((int) $b, 'claim', (int) $sen);
    } catch (Throwable $ex) { error_log('Fix Mobile profit report: claims unavailable'); $notes[] = 'Claim staf tidak dapat dibaca.'; }
    $ym = sprintf('%04d-%02d', $year, $month);
    if ($ym >= FmStatutory::FIRST_MONTH) {
        try {
            foreach (FmHrReport::payroll($db, $ym, 0, '', false) as $r) {
                $b = (int) ($r['s']['branch_id'] ?? 0); $c = $r['c'];
                $comm = (int) round($c['comm'] * 100); $wage = (int) round(($r['gross'] - $r['ded']) * 100) - $comm;
                $add($b, 'comm', $comm); $add($b, 'wage', max(0, $wage)); $add($b, 'er', (int) $r['st']['er']);
            }
        } catch (Throwable $ex) { error_log('Fix Mobile profit report: payroll unavailable'); $notes[] = 'Gaji staf tidak dapat dikira.'; }
    }
    arsort($cats);
    return ['rows' => $rows, 'cats' => $cats, 'notes' => $notes];
}
/** @param array<int,array<string,int>> $rows @param list<int>|null $ids null = semua cawangan */
function fm_profit_sum(array $rows, ?array $ids = null): array
{
    $t = array_fill_keys(FM_PL_FIELDS, 0);
    foreach ($rows as $b => $r) { if ($ids !== null && !in_array($b, $ids, true)) continue; foreach (FM_PL_FIELDS as $k) $t[$k] += $r[$k]; }
    $t['rev'] = $t['svc'] + $t['opay']; $t['cogs'] = $t['svc_cost'] + $t['opay_cost']; $t['gross'] = $t['rev'] - $t['cogs'];
    $t['opex'] = $t['exp'] + $t['claim'] + $t['wage'] + $t['comm'] + $t['er']; $t['net'] = $t['gross'] - $t['opex'];
    return $t;
}
function fm_profit_rm(int $sen, bool $cost = false): string
{
    $s = number_format(abs($sen) / 100);
    if ($cost) return $sen === 0 ? '<span class="fm-slr-z">–</span>' : '(RM ' . $s . ')';
    return ($sen < 0 ? '−' : '') . 'RM ' . $s;
}
function fm_profit_target(PDO $db): int
{
    try { $v = $db->query("SELECT value FROM fm_v2_settings WHERE name = 'profit_target'")->fetchColumn(); } catch (Throwable $ex) { return 0; }
    return is_string($v) && ctype_digit($v) ? (int) $v : 0;
}
/** Simpan sasaran (owner, POST). Dipanggil sebelum sebarang output. */
function fm_profit_target_post(array $user): never
{
    if ($user['role'] !== 'owner' || !csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
    $raw = str_replace(',', '', trim((string) ($_POST['target'] ?? '')));
    $back = 'dashboard.php?module=reports&r=profit&v=goal&y=' . (int) ($_POST['y'] ?? date('Y')) . '&m=' . (int) ($_POST['m'] ?? date('n'));
    if (preg_match('/^\d{1,9}$/D', $raw) !== 1) redirect($back . '&err=1');
    $sen = (int) $raw * 100;
    $db = db();
    if ($sen === 0) $db->prepare("DELETE FROM fm_v2_settings WHERE name = 'profit_target'")->execute();
    else $db->prepare("INSERT INTO fm_v2_settings (name, value) VALUES ('profit_target', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)")->execute([(string) $sen]);
    redirect($back . '&saved=1');
}
/** CSV bulan semasa laporan, satu baris setiap cawangan (owner sahaja). */
function fm_profit_csv(array $user): never
{
    if ($user['role'] !== 'owner') fail_page(403);
    $year = (int) ($_GET['y'] ?? date('Y')); $month = (int) ($_GET['m'] ?? date('n'));
    if ($year < 2020 || $year > 2100 || $month < 1 || $month > 12) fail_page(404);
    $db = db(); $d = fm_profit_report_data($db, $year, $month); $names = $db->query('SELECT id, name FROM fm_v2_branches ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="untung-rugi-' . sprintf('%04d-%02d', $year, $month) . '.csv"'); header('X-Content-Type-Options: nosniff');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['Cawangan', 'Hasil servis', 'Hasil Opay', 'Kos alat ganti', 'Kos item Opay', 'Untung kasar', 'Gaji', 'Komisen', 'Caruman majikan', 'Claim staf', 'Perbelanjaan cawangan', 'Untung bersih'], ',', '"', '');
    $rm = static fn (int $s): string => number_format($s / 100, 2, '.', '');
    foreach ($names as $id => $n) { $t = fm_profit_sum($d['rows'], [(int) $id]); if (!array_filter($t)) continue;
        fputcsv($o, [ltrim((string) $n, "=+-@\t\r"), $rm($t['svc']), $rm($t['opay']), $rm($t['svc_cost']), $rm($t['opay_cost']), $rm($t['gross']), $rm($t['wage']), $rm($t['comm']), $rm($t['er']), $rm($t['claim']), $rm($t['exp']), $rm($t['net'])], ',', '"', ''); }
    $t = fm_profit_sum($d['rows']);
    fputcsv($o, ['JUMLAH', $rm($t['svc']), $rm($t['opay']), $rm($t['svc_cost']), $rm($t['opay_cost']), $rm($t['gross']), $rm($t['wage']), $rm($t['comm']), $rm($t['er']), $rm($t['claim']), $rm($t['exp']), $rm($t['net'])], ',', '"', '');
    fclose($o); exit;
}
function fm_profit_report_page(array $user, PDO $db): void
{
    if ($user['role'] !== 'owner') { echo '<p class="muted">Laporan ini untuk owner sahaja.</p>'; return; }
    $year = (int) ($_GET['y'] ?? date('Y')); $month = (int) ($_GET['m'] ?? date('n'));
    if ($year < 2020 || $year > 2100) $year = (int) date('Y');
    if ($month < 1 || $month > 12) $month = (int) date('n');
    $view = in_array($_GET['v'] ?? '', ['br', 'goal'], true) ? $_GET['v'] : 'pnl';
    $all = fm_report_branches($db);
    $only = (int) ($_GET['b'] ?? 0); if (!isset($all[$only])) $only = 0;
    $pm = $month === 1 ? [$year - 1, 12] : [$year, $month - 1]; $nm = $month === 12 ? [$year + 1, 1] : [$year, $month + 1];
    $d = fm_profit_report_data($db, $year, $month); $pd = fm_profit_report_data($db, $pm[0], $pm[1]);
    $ids = $only ? [$only] : null; $T = fm_profit_sum($d['rows'], $ids); $P = fm_profit_sum($pd['rows'], $ids);
    $mn = ['', 'Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
    $q = static fn (array $o): string => 'dashboard.php?' . http_build_query(array_merge(['module' => 'reports', 'r' => 'profit'], $o));
    $base = ['y' => $year, 'm' => $month, 'v' => $view] + ($only && $view === 'pnl' ? ['b' => $only] : []);
    $pct = static fn (int $a, int $b): string => $b > 0 ? number_format($a * 100 / $b, 1) . '%' : '–';
    $delta = static function (int $now, int $prev, bool $goodUp = true): string {
        $x = $now - $prev; if ($x === 0) return '<span class="muted">–</span>';
        $good = ($x > 0) === $goodUp;
        return '<span class="' . ($good ? 'fm-pl-g' : 'fm-pl-r') . '">' . ($x > 0 ? '▲' : '▼') . ' RM ' . number_format(abs($x) / 100) . '</span>';
    };
    $isNow = $year === (int) date('Y') && $month === (int) date('n');
    ?>
<section class="fm-slr fm-pl">
<div class="fm-slr-top"><div><h2>Laporan untung rugi</h2><span class="muted small">Semua cawangan termasuk pejabat · hasil ikut tarikh bayaran / jualan · bulan ini setakat hari ini</span></div>
<form method="get" action="dashboard.php" class="fm-slr-nav" data-fm-auto><input type="hidden" name="module" value="reports"><input type="hidden" name="r" value="profit"><input type="hidden" name="v" value="<?= e($view) ?>"><input type="hidden" name="y" value="<?= $year ?>"><input type="hidden" name="m" value="<?= $month ?>">
<a class="fm-slr-btn" href="<?= e($q(array_merge($base, ['y' => $pm[0], 'm' => $pm[1]]))) ?>" aria-label="Bulan sebelum">‹</a><b class="fm-slr-month"><?= e($mn[$month] . ' ' . $year) ?></b><a class="fm-slr-btn" href="<?= e($q(array_merge($base, ['y' => $nm[0], 'm' => $nm[1]]))) ?>" aria-label="Bulan depan">›</a>
<?php if ($view === 'pnl'): ?><select name="b" aria-label="Cawangan"><option value="0">Semua cawangan</option><?php foreach ($all as $id => $nme): ?><option value="<?= (int) $id ?>"<?= $id === $only ? ' selected' : '' ?>><?= e($nme) ?></option><?php endforeach; ?></select><?php endif; ?>
<a class="fm-slr-btn fm-noprint" href="<?= e($q(['y' => $year, 'm' => $month, 'csv' => 1])) ?>">⬇ CSV</a><button type="button" class="fm-slr-btn fm-noprint" data-fm-print hidden>Cetak / PDF</button></form></div>
<div class="fm-slr-tabs fm-noprint"><?php foreach (['pnl' => 'Penyata', 'br' => 'Ikut cawangan', 'goal' => 'Sasaran bulanan'] as $k => $lbl): ?><a class="<?= $k === $view ? 'is-on' : '' ?>" href="<?= e($q(array_merge($base, ['v' => $k]))) ?>"><?= e($lbl) ?></a><?php endforeach; ?></div>
<?php foreach ($d['notes'] as $n): ?><p class="error" role="alert"><?= e($n) ?></p><?php endforeach; ?>
<?php if ($view === 'pnl'): ?>
<div class="fm-slr-kpi">
<div><span>Hasil jualan</span><b class="y"><?= fm_profit_rm($T['rev']) ?></b><span class="small">Servis <?= fm_profit_rm($T['svc']) ?> · Opay <?= fm_profit_rm($T['opay']) ?></span></div>
<div><span>Untung kasar</span><b><?= fm_profit_rm($T['gross']) ?></b><span class="small">Margin <?= $pct($T['gross'], $T['rev']) ?></span></div>
<div><span>Perbelanjaan operasi</span><b><?= fm_profit_rm($T['opex']) ?></b><span class="small">gaji, komisen, claim, belanja</span></div>
<div><span>Untung bersih</span><b class="<?= $T['net'] >= 0 ? 'fm-pl-g' : 'fm-pl-r' ?>"><?= fm_profit_rm($T['net']) ?></b><span class="small">Margin <?= $pct($T['net'], $T['rev']) ?> · bulan lepas <?= fm_profit_rm($P['net']) ?></span></div></div>
<?php
    $row = static function (string $label, int $v, int $p, int $rev, bool $cost, string $sub = '', bool $indent = false) use ($delta, $pct): string {
        return '<tr><td' . ($indent ? ' class="fm-pl-in"' : '') . '>' . e($label) . ($sub !== '' ? ' <span class="muted small">· ' . e($sub) . '</span>' : '') . '</td><td class="fm-num">' . fm_profit_rm($v, $cost) . '</td><td class="fm-num">' . $pct($v, $rev) . '</td><td class="fm-num muted">' . fm_profit_rm($p, $cost) . '</td><td class="fm-num">' . $delta($v, $p, !$cost) . '</td></tr>';
    };
    $tot = static function (string $label, int $v, int $p, int $rev, bool $green = false) use ($delta, $pct): string {
        return '<tr class="fm-slr-wk' . ($green ? ' fm-pl-tot' : '') . '"><td>' . e($label) . '</td><td class="fm-num">' . fm_profit_rm($v) . '</td><td class="fm-num">' . $pct($v, $rev) . '</td><td class="fm-num">' . fm_profit_rm($p) . '</td><td class="fm-num">' . $delta($v, $p) . '</td></tr>';
    };
    $sec = static fn (string $t): string => '<tr class="fm-pl-sec"><td colspan="5">' . e($t) . '</td></tr>';
    ?>
<div class="fm-slr-card fm-slr-scroll"><table class="fm-slr-t"><thead><tr><th></th><th><?= e(strtoupper(substr($mn[$month], 0, 3)) . ' ' . $year) ?></th><th>% hasil</th><th><?= e(strtoupper(substr($mn[$pm[1]], 0, 3)) . ' ' . $pm[0]) ?></th><th>Beza</th></tr></thead><tbody>
<?= $sec('A. Hasil jualan') ?><?= $row('Servis (invois dibayar penuh)', $T['svc'], $P['svc'], $T['rev'], false, number_format($T['svc_n']) . ' tiket') ?><?= $row('Jualan Opay', $T['opay'], $P['opay'], $T['rev'], false, number_format($T['opay_n']) . ' item, tolak refund') ?><?= $tot('Jumlah hasil', $T['rev'], $P['rev'], $T['rev']) ?>
<?= $sec('B. Kos jualan') ?><?= $row('Kos alat ganti (servis)', $T['svc_cost'], $P['svc_cost'], $T['rev'], true, 'kos semasa item pada invois') ?><?= $row('Kos item Opay', $T['opay_cost'], $P['opay_cost'], $T['rev'], true) ?><?= $tot('Untung kasar', $T['gross'], $P['gross'], $T['rev'], true) ?>
<?= $sec('C. Perbelanjaan operasi') ?><?= $row('Gaji dan elaun staf', $T['wage'], $P['wage'], $T['rev'], true, 'dari Kehadiran, ditolak potongan lewat / tiada') ?><?= $row('Komisen dan point', $T['comm'], $P['comm'], $T['rev'], true) ?><?= $row('Caruman majikan', $T['er'], $P['er'], $T['rev'], true, 'KWSP, SOCSO, EIS') ?><?= $row('Claim staf', $T['claim'], $P['claim'], $T['rev'], true, 'diluluskan atau dibayar') ?><?= $row('Perbelanjaan cawangan', $T['exp'], $P['exp'], $T['rev'], true, 'status dibayar, tidak termasuk Pembelian') ?>
<?php if (!$only): foreach (array_slice($d['cats'], 0, 6, true) as $c => $v): ?><?= $row((string) $c, $v, $pd['cats'][$c] ?? 0, $T['rev'], true, '', true) ?><?php endforeach; endif; ?>
<?= $tot('Jumlah perbelanjaan', $T['opex'], $P['opex'], $T['rev']) ?><?= $tot('Untung bersih', $T['net'], $P['net'], $T['rev'], true) ?></tbody></table></div>
<p class="fm-pl-note">Cara kira: hasil servis = invois dibayar penuh ikut tarikh bayaran terakhir; Opay = jualan paid ikut tarikh jualan tolak refund. Kos guna kos item semasa. Gaji, komisen dan caruman dikira daripada Kehadiran (kadar gaji belum diisi = RM 0). Perbelanjaan jenis Pembelian tidak dikira kerana kos stoknya sudah dalam kos jualan. Laporan pengurusan, bukan penyata beraudit.</p>
<?php elseif ($view === 'br'):
    $bt = []; foreach ($all as $id => $nme) { $bt[$id] = fm_profit_sum($d['rows'], [(int) $id]); }
    $hq = fm_profit_sum(array_diff_key($d['rows'], $all));
    uasort($bt, static fn (array $a, array $b): int => $b['net'] <=> $a['net']);
    $active = array_filter($bt, static fn (array $t): bool => $t['rev'] > 0 || $t['opex'] > 0);
    $best = $active ? array_key_first($active) : 0; $loss = array_filter($active, static fn (array $t): bool => $t['net'] < 0);
    $mx = max(1, ...array_map(static fn (array $t): int => abs($t['net']), $active ?: [['net' => 1]]));
    ?>
<div class="fm-slr-kpi">
<div><span>Untung bersih keseluruhan</span><b class="<?= $T['net'] >= 0 ? 'fm-pl-g' : 'fm-pl-r' ?>"><?= fm_profit_rm($T['net']) ?></b><span class="small"><?= count($active) ?> cawangan aktif</span></div>
<div><span>Cawangan terbaik</span><b><?= $best ? e($all[$best]) : '–' ?></b><span class="small"><?= $best ? fm_profit_rm($active[$best]['net']) . ' bersih' : '' ?></span></div>
<div><span>Margin bersih keseluruhan</span><b><?= $pct($T['net'], $T['rev']) ?></b><span class="small">bulan lepas <?= $pct($P['net'], $P['rev']) ?></span></div>
<div><span>Cawangan rugi</span><b class="<?= $loss ? 'fm-pl-r' : '' ?>"><?= count($loss) ?></b><span class="small"><?= e(implode(', ', array_slice(array_map(static fn ($i) => $all[$i], array_keys($loss)), 0, 2))) ?></span></div></div>
<div class="fm-slr-card fm-slr-scroll"><table class="fm-slr-t"><thead><tr><th>Cawangan</th><th>Hasil</th><th>Untung kasar</th><th>Perbelanjaan</th><th>Untung bersih</th><th>Margin</th><th data-fm-style="width:150px"></th></tr></thead><tbody>
<?php foreach ($active as $id => $t): ?><tr><td><b><?= e($all[$id]) ?></b></td><td class="fm-num"><?= fm_profit_rm($t['rev']) ?></td><td class="fm-num"><?= fm_profit_rm($t['gross']) ?></td><td class="fm-num"><?= fm_profit_rm($t['opex']) ?></td><td class="fm-num"><b class="<?= $t['net'] >= 0 ? 'fm-pl-g' : 'fm-pl-r' ?>"><?= fm_profit_rm($t['net']) ?></b></td><td class="fm-num"><?= $pct($t['net'], $t['rev']) ?></td><td><div class="fm-slr-bar"><span data-fm-style="width:<?= (int) round(abs($t['net']) * 100 / $mx) ?>%;<?= $t['net'] < 0 ? 'background:#f87171' : '' ?>"></span></div></td></tr><?php endforeach; ?>
<?php if ($hq['rev'] > 0 || $hq['opex'] > 0): ?><tr><td><b>Pejabat (Management &amp; Stor Utama)</b></td><td class="fm-num"><?= fm_profit_rm($hq['rev']) ?></td><td class="fm-num"><?= fm_profit_rm($hq['gross']) ?></td><td class="fm-num"><?= fm_profit_rm($hq['opex']) ?></td><td class="fm-num"><b class="<?= $hq['net'] >= 0 ? 'fm-pl-g' : 'fm-pl-r' ?>"><?= fm_profit_rm($hq['net']) ?></b></td><td class="fm-num">–</td><td></td></tr><?php endif; ?>
<tr class="fm-slr-wk fm-slr-all"><td>JUMLAH</td><td class="fm-num"><?= fm_profit_rm($T['rev']) ?></td><td class="fm-num"><?= fm_profit_rm($T['gross']) ?></td><td class="fm-num"><?= fm_profit_rm($T['opex']) ?></td><td class="fm-num"><?= fm_profit_rm($T['net']) ?></td><td class="fm-num"><?= $pct($T['net'], $T['rev']) ?></td><td></td></tr></tbody></table></div>
<?php if (!$active): ?><p class="muted">Tiada hasil atau perbelanjaan dalam bulan ini.</p><?php endif; ?>
<?php else:
    $target = fm_profit_target($db); $net = $T['net'];
    $dim = (int) date('t', strtotime(sprintf('%04d-%02d-01', $year, $month)));
    $elapsed = $isNow ? (int) date('j') : ($year * 12 + $month < (int) date('Y') * 12 + (int) date('n') ? $dim : 0);
    $remain = max(0, $dim - $elapsed);
    $due = $target > 0 && $elapsed > 0 ? (int) round($target * $elapsed / $dim) : 0;
    $proj = $isNow && $elapsed > 0 ? (int) round($net * $dim / $elapsed) : $net;
    $daily = $target > 0 && $remain > 0 ? (int) max(0, round(($target - $net) / $remain)) : 0;
    $reach = $target > 0 ? max(0, (int) round($net * 100 / $target)) : 0;
    $bt = []; foreach ($all as $id => $nme) { $t = fm_profit_sum($d['rows'], [(int) $id]); if ($t['rev'] > 0 || $t['opex'] > 0) $bt[$id] = $t; }
    uasort($bt, static fn (array $a, array $b): int => $a['net'] <=> $b['net']);
    $lossN = count(array_filter($bt, static fn (array $t): bool => $t['net'] < 0));
    ?>
<div class="fm-slr-card"><h3>Sasaran untung bersih <?= $target > 0 ? fm_profit_rm($target) : '' ?> sebulan</h3>
<?php if ($target > 0): ?><p class="muted small"><?= $isNow ? 'Hari ke-' . $elapsed . ' daripada ' . $dim . ' hari. Garis putih = patut berada setakat hari ini.' : 'Bulan lengkap.' ?></p>
<div class="fm-pl-prog"><span data-fm-style="width:<?= max(0, min(100, $reach)) ?>%;background:<?= $net >= $due ? '#4ade80' : '#facc15' ?>"></span><?php if ($due > 0 && $isNow): ?><i data-fm-style="left:<?= min(100, (int) round($due * 100 / $target)) ?>%"></i><?php endif; ?></div>
<div class="fm-pl-prog-l"><span><?= $reach ?>% dicapai</span><?php if ($due > 0 && $isNow): ?><span>Patut setakat hari ini: <?= fm_profit_rm($due) ?></span><?php endif; ?><span class="<?= $net >= $target ? 'fm-pl-g' : '' ?>"><?= $net >= $target ? 'Lebih ' . fm_profit_rm($net - $target) : 'Baki ' . fm_profit_rm($target - $net) ?></span></div>
<?php else: ?><p class="muted">Sasaran belum ditetapkan. Isi jumlah di bawah.</p><?php endif; ?>
<?php if (isset($_GET['saved'])): ?><p class="fm-notice" role="status">Sasaran disimpan.</p><?php endif; ?><?php if (isset($_GET['err'])): ?><p class="error" role="alert">Jumlah sasaran tidak sah (nombor bulat RM).</p><?php endif; ?>
<form method="post" action="dashboard.php?module=reports&amp;r=profit" class="fm-pl-tf fm-noprint"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="y" value="<?= $year ?>"><input type="hidden" name="m" value="<?= $month ?>"><label>Sasaran untung bersih sebulan (RM, kosong = padam)<input name="target" inputmode="numeric" maxlength="11" value="<?= $target > 0 ? (int) ($target / 100) : '' ?>"></label><button type="submit">Simpan</button></form></div>
<div class="fm-slr-kpi">
<div><span>Untung bersih bulan ini</span><b class="<?= $net >= 0 ? 'fm-pl-g' : 'fm-pl-r' ?>"><?= fm_profit_rm($net) ?></b><span class="small">hasil <?= fm_profit_rm($T['rev']) ?></span></div>
<div><span><?= $isNow ? 'Unjuran hujung bulan' : 'Bulan lepas' ?></span><b class="y"><?= fm_profit_rm($isNow ? $proj : $P['net']) ?></b><span class="small"><?= $isNow ? 'jika rentak sama (hari kalendar)' : 'untung bersih' ?></span></div>
<div><span>Sasaran harian baki</span><b><?= $target > 0 ? fm_profit_rm($daily) : '–' ?></b><span class="small"><?= $remain ?> hari lagi</span></div>
<div><span>Cawangan rugi</span><b class="<?= $lossN ? 'fm-pl-r' : '' ?>"><?= $lossN ?></b><span class="small">daripada <?= count($bt) ?> aktif</span></div></div>
<div class="fm-slr-split"><div class="fm-slr-card"><h3>Semakan</h3>
<?php $chk = [['Untung bersih ikut sasaran', $target > 0 ? $net >= ($isNow ? $due : $target) : null, $target > 0 ? fm_profit_rm($net) . ' berbanding patut ' . fm_profit_rm($isNow ? $due : $target) : 'Sasaran belum ditetapkan'], ['Unjuran capai sasaran', $target > 0 ? $proj >= $target : null, $target > 0 ? 'Unjuran ' . fm_profit_rm($proj) : '–'], ['Tiada cawangan rugi', $lossN === 0, $lossN ? $lossN . ' cawangan rugi' : 'Semua cawangan untung'], ['Untung lebih tinggi daripada bulan lepas', $net >= $P['net'], 'Bulan lepas ' . fm_profit_rm($P['net'])]];
foreach ($chk as [$l, $ok, $sub]): ?><div class="fm-pl-chk"><b class="<?= $ok === null ? 'muted' : ($ok ? 'fm-pl-g' : 'fm-pl-r') ?>"><?= $ok === null ? '–' : ($ok ? '✓' : '!') ?></b><div><?= e($l) ?><div class="muted small"><?= e($sub) ?></div></div></div><?php endforeach; ?></div>
<div class="fm-slr-card fm-slr-scroll"><h3>Cawangan ikut untung bersih (terendah dahulu)</h3><table class="fm-slr-t"><thead><tr><th>Cawangan</th><th>Hasil</th><th>Untung bersih</th><?php if ($target > 0): ?><th>Sumbangan sasaran</th><?php endif; ?></tr></thead><tbody>
<?php foreach ($bt as $id => $t): ?><tr><td><?= e($all[$id]) ?></td><td class="fm-num"><?= fm_profit_rm($t['rev']) ?></td><td class="fm-num"><b class="<?= $t['net'] >= 0 ? 'fm-pl-g' : 'fm-pl-r' ?>"><?= fm_profit_rm($t['net']) ?></b></td><?php if ($target > 0): ?><td class="fm-num"><?= (int) round($t['net'] * 100 / $target) ?>%</td><?php endif; ?></tr><?php endforeach; ?>
<?php if (!$bt): ?><tr><td colspan="4" class="muted">Tiada data bulan ini.</td></tr><?php endif; ?></tbody></table></div></div>
<?php endif; ?>
</section>
<?php
}

/**
 * Laporan kewangan (owner sahaja): tiga paparan ikut laporan sistem lama.
 * - Ikut cawangan: satu bulan, lajur setiap cawangan (Monthly Profit and Loss).
 * - Ikut bulan: Jan-Dis setahun, semua cawangan atau satu cawangan, % di bawah angka (Annual Report).
 * - Pembekal: pembelian & perbelanjaan ikut pembekal dan cawangan, dibayar / belum (Purchase & Expense Report).
 * Sumber data sama dengan Laporan untung rugi (fm_profit_report_data) + fm_v2_expenses. Tiada SQL baharu.
 */
/** @return array<int,array<string,mixed>> cawangan => medan sen + 'cats' [kategori => sen] */
function fm_fin_month(PDO $db, int $year, int $month): array
{
    $d = fm_profit_report_data($db, $year, $month); $out = [];
    foreach ($d['rows'] as $b => $r) { $r['cats'] = []; $out[(int) $b] = $r; }
    $from = sprintf('%04d-%02d-01', $year, $month); $to = date('Y-m-d', strtotime($from . ' +1 month'));
    try {
        $st = $db->prepare("SELECT branch_id, category, SUM(amount_sen) FROM fm_v2_expenses WHERE kind = 'expense' AND status = 'paid' AND exp_date >= ? AND exp_date < ? GROUP BY branch_id, category");
        $st->execute([$from, $to]);
        foreach ($st->fetchAll(PDO::FETCH_NUM) as [$b, $c, $sen]) { $out[(int) $b] ??= array_fill_keys(FM_PL_FIELDS, 0) + ['cats' => []]; $out[(int) $b]['cats'][(string) $c] = ($out[(int) $b]['cats'][(string) $c] ?? 0) + (int) $sen; }
    } catch (Throwable $ex) { error_log('Fix Mobile finance report: expense categories unavailable'); }
    return $out;
}
/** Jumlahkan beberapa cawangan (null = semua) menjadi satu lajur. */
function fm_fin_col(array $data, ?array $ids = null): array
{
    $t = array_fill_keys(FM_PL_FIELDS, 0); $t['cats'] = [];
    foreach ($data as $b => $r) {
        if ($ids !== null && !in_array($b, $ids, true)) continue;
        foreach (FM_PL_FIELDS as $k) $t[$k] += (int) ($r[$k] ?? 0);
        foreach ($r['cats'] ?? [] as $c => $v) $t['cats'][$c] = ($t['cats'][$c] ?? 0) + $v;
    }
    return $t;
}
/**
 * Bina baris penyata daripada lajur. @param array<string,array<string,mixed>> $cols label => fm_fin_col
 * @return array{head: list<string>, rows: list<array{0:string,1:string,2:list<int>}>} baris = [label, kelas, nilai setiap lajur + jumlah]
 */
function fm_fin_statement(array $cols): array
{
    $cats = [];
    foreach ($cols as $c) foreach ($c['cats'] as $k => $v) $cats[$k] = ($cats[$k] ?? 0) + $v;
    arsort($cats); $cats = array_keys($cats);
    $mk = static function (callable $f) use ($cols): array { $v = array_values(array_map($f, $cols)); $v[] = array_sum($v); return $v; };
    $rev = static fn (array $c): int => $c['svc'] + $c['opay'];
    $cogs = static fn (array $c): int => $c['svc_cost'] + $c['opay_cost'];
    $gross = static fn (array $c): int => $rev($c) - $cogs($c);
    $opex = static fn (array $c): int => $c['wage'] + $c['comm'] + $c['er'] + $c['claim'] + array_sum($c['cats']);
    $rows = [['HASIL', 'sec', []],
        ['Jualan servis', '', $mk(static fn ($c) => $c['svc'])], ['Opay', '', $mk(static fn ($c) => $c['opay'])], ['Jumlah hasil', 'tot', $mk($rev)],
        ['KOS JUALAN', 'sec', []],
        ['Alat ganti (kos item servis)', '', $mk(static fn ($c) => $c['svc_cost'])], ['Kos item Opay', '', $mk(static fn ($c) => $c['opay_cost'])], ['Jumlah kos jualan', 'tot', $mk($cogs)],
        ['UNTUNG KASAR', 'big', $mk($gross)],
        ['PERBELANJAAN', 'sec', []],
        ['Gaji & upah', '', $mk(static fn ($c) => $c['wage'])], ['Komisen', '', $mk(static fn ($c) => $c['comm'])], ['EPF / SOCSO / EIS (majikan)', '', $mk(static fn ($c) => $c['er'])], ['Claim staf', '', $mk(static fn ($c) => $c['claim'])]];
    foreach ($cats as $k) $rows[] = [(string) $k, '', $mk(static fn ($c) => (int) ($c['cats'][$k] ?? 0))];
    $rows[] = ['Jumlah perbelanjaan', 'tot', $mk($opex)];
    $rows[] = ['UNTUNG / (RUGI) BERSIH', 'big', $mk(static fn ($c) => $gross($c) - $opex($c))];
    return ['head' => array_keys($cols), 'rows' => $rows, 'rev' => $mk($rev)];
}
function fm_fin_num(int $sen): string { return $sen === 0 ? '<span class="fm-slr-z">–</span>' : ($sen < 0 ? '−' : '') . number_format(abs($sen) / 100, 2); }
function fm_fin_pct(int $a, int $b): string { return $b > 0 ? number_format($a * 100 / $b, 1) . '%' : '–'; }
/** Data paparan semasa: ['title','head','rows','rev','pct'|'tot'|none] */
function fm_fin_view(PDO $db, string $view, int $year, int $month, int $only, string $kind): array
{
    $all = fm_report_branches($db);
    if ($view === 'year') {
        $mn = ['Jan', 'Feb', 'Mac', 'Apr', 'Mei', 'Jun', 'Jul', 'Ogo', 'Sep', 'Okt', 'Nov', 'Dis']; $cols = [];
        for ($m = 1; $m <= 12; $m++) $cols[$mn[$m - 1]] = fm_fin_col(fm_fin_month($db, $year, $m), $only ? [$only] : null);
        return ['mode' => 'stmt', 'pct' => 'cell'] + fm_fin_statement($cols);
    }
    if ($view === 'sup') {
        $from = sprintf('%04d-%02d-01', $year, $month); $to = date('Y-m-d', strtotime($from . ' +1 month'));
        $st = $db->prepare("SELECT supplier, branch_id, status, SUM(amount_sen), COUNT(*) FROM fm_v2_expenses WHERE exp_date >= ? AND exp_date < ?" . ($kind !== '' ? ' AND kind = ?' : '') . " GROUP BY supplier, branch_id, status");
        $st->execute($kind !== '' ? [$from, $to, $kind] : [$from, $to]);
        $cells = []; $cols = $all; $hq = false;
        foreach ($st->fetchAll(PDO::FETCH_NUM) as [$s, $b, $stt, $sen, $n]) {
            $s = trim((string) $s) !== '' ? trim((string) $s) : '(Tiada pembekal)'; $b = isset($all[(int) $b]) ? (int) $b : 0; if ($b === 0) $hq = true;
            $k = $stt === 'paid' ? 0 : 1; $cells[$s][$b][$k] = ($cells[$s][$b][$k] ?? 0) + (int) $sen; $cells[$s][$b][2] = ($cells[$s][$b][2] ?? 0) + ($k ? (int) $n : 0);
        }
        if ($hq) $cols[0] = 'Pejabat';
        $used = []; foreach ($cells as $byB) foreach (array_keys($byB) as $b) $used[$b] = true;
        $cols = array_filter($cols, static fn ($k) => isset($used[$k]), ARRAY_FILTER_USE_KEY);
        ksort($cells, SORT_NATURAL | SORT_FLAG_CASE);
        return ['mode' => 'sup', 'cols' => $cols, 'cells' => $cells];
    }
    $cols = []; $data = fm_fin_month($db, $year, $month);
    foreach ($all as $id => $n) { $c = fm_fin_col($data, [(int) $id]); if (array_sum(array_map(static fn ($k) => $c[$k], FM_PL_FIELDS)) + array_sum($c['cats']) > 0) $cols[(string) $n] = $c; }
    $hq = fm_fin_col(array_diff_key($data, $all)); if (array_sum(array_map(static fn ($k) => $hq[$k], FM_PL_FIELDS)) + array_sum($hq['cats']) > 0) $cols['Pejabat'] = $hq;
    return ['mode' => 'stmt', 'pct' => 'tot'] + fm_fin_statement($cols);
}
function fm_fin_params(): array
{
    $year = (int) ($_GET['y'] ?? date('Y')); $month = (int) ($_GET['m'] ?? date('n'));
    if ($year < 2020 || $year > 2100) $year = (int) date('Y'); if ($month < 1 || $month > 12) $month = (int) date('n');
    $view = in_array($_GET['v'] ?? '', ['year', 'sup'], true) ? (string) $_GET['v'] : 'br';
    $kind = in_array($_GET['k'] ?? '', ['purchase', 'expense'], true) ? (string) $_GET['k'] : '';
    return [$year, $month, $view, (int) ($_GET['b'] ?? 0), $kind];
}
function fm_fin_csv(array $user): never
{
    if ($user['role'] !== 'owner') fail_page(403);
    [$year, $month, $view, $only, $kind] = fm_fin_params(); $db = db();
    if ($only && !isset(fm_report_branches($db)[$only])) $only = 0;
    $x = fm_fin_view($db, $view, $year, $month, $only, $kind);
    $name = 'kewangan-' . $view . '-' . $year . ($view === 'year' ? '' : sprintf('-%02d', $month)) . '.csv';
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="' . $name . '"'); header('X-Content-Type-Options: nosniff');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); $rm = static fn (int $s): string => number_format($s / 100, 2, '.', '');
    $safe = static fn (string $s): string => ltrim($s, "=+-@\t\r");
    if ($x['mode'] === 'sup') {
        $h = ['Pembekal']; foreach ($x['cols'] as $n) { $h[] = $safe((string) $n) . ' dibayar'; $h[] = $safe((string) $n) . ' belum bayar'; } $h[] = 'Jumlah dibayar'; $h[] = 'Jumlah belum bayar'; fputcsv($o, $h, ',', '"', '');
        foreach ($x['cells'] as $s => $byB) { $r = [$safe((string) $s)]; $tp = $tu = 0; foreach (array_keys($x['cols']) as $b) { $p = (int) ($byB[$b][0] ?? 0); $u = (int) ($byB[$b][1] ?? 0); $tp += $p; $tu += $u; $r[] = $rm($p); $r[] = $rm($u); } $r[] = $rm($tp); $r[] = $rm($tu); fputcsv($o, $r, ',', '"', ''); }
    } else {
        fputcsv($o, array_merge(['Item'], array_map($safe, array_map('strval', $x['head'])), ['JUMLAH']), ',', '"', '');
        foreach ($x['rows'] as [$l, $c, $v]) { if (!$v) continue; fputcsv($o, array_merge([$safe($l)], array_map($rm, $v)), ',', '"', ''); }
    }
    fclose($o); exit;
}
function fm_fin_report_page(array $user, PDO $db): void
{
    if ($user['role'] !== 'owner') { echo '<p class="muted">Laporan ini untuk owner sahaja.</p>'; return; }
    [$year, $month, $view, $only, $kind] = fm_fin_params(); $all = fm_report_branches($db); if (!isset($all[$only])) $only = 0;
    $mn = ['', 'Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
    $pm = $month === 1 ? [$year - 1, 12] : [$year, $month - 1]; $nm = $month === 12 ? [$year + 1, 1] : [$year, $month + 1];
    $q = static fn (array $o): string => 'dashboard.php?' . http_build_query(array_filter(array_merge(['module' => 'reports', 'r' => 'fin'], $o), static fn ($v) => $v !== 0 && $v !== ''));
    $base = ['v' => $view, 'y' => $year, 'm' => $month, 'b' => $only, 'k' => $kind];
    $x = fm_fin_view($db, $view, $year, $month, $only, $kind);
    ?>
<section class="fm-slr fm-slr-roomy fm-fin fm-pl">
<div class="fm-slr-top"><div><h2>Laporan kewangan</h2><span class="muted small">Ikut laporan sistem lama · hasil ikut tarikh bayaran / jualan · perbelanjaan dibayar sahaja</span></div>
<form method="get" action="dashboard.php" class="fm-slr-nav fm-noprint" data-fm-auto><input type="hidden" name="module" value="reports"><input type="hidden" name="r" value="fin"><input type="hidden" name="v" value="<?= e($view) ?>"><input type="hidden" name="y" value="<?= $year ?>"><input type="hidden" name="m" value="<?= $month ?>">
<?php if ($view === 'year'): ?><a class="fm-slr-btn" href="<?= e($q(array_merge($base, ['y' => $year - 1]))) ?>" aria-label="Tahun sebelum">‹</a><b class="fm-slr-month"><?= $year ?></b><a class="fm-slr-btn" href="<?= e($q(array_merge($base, ['y' => $year + 1]))) ?>" aria-label="Tahun depan">›</a>
<select name="b" aria-label="Cawangan"><option value="0">Semua cawangan</option><?php foreach ($all as $id => $nme): ?><option value="<?= (int) $id ?>"<?= $id === $only ? ' selected' : '' ?>><?= e($nme) ?></option><?php endforeach; ?></select>
<?php else: ?><a class="fm-slr-btn" href="<?= e($q(array_merge($base, ['y' => $pm[0], 'm' => $pm[1]]))) ?>" aria-label="Bulan sebelum">‹</a><b class="fm-slr-month"><?= e($mn[$month] . ' ' . $year) ?></b><a class="fm-slr-btn" href="<?= e($q(array_merge($base, ['y' => $nm[0], 'm' => $nm[1]]))) ?>" aria-label="Bulan depan">›</a><?php endif; ?>
<?php if ($view === 'sup'): ?><select name="k" aria-label="Jenis"><option value="">Semua jenis</option><option value="purchase"<?= $kind === 'purchase' ? ' selected' : '' ?>>Pembelian</option><option value="expense"<?= $kind === 'expense' ? ' selected' : '' ?>>Perbelanjaan</option></select><?php endif; ?>
<a class="fm-slr-btn" href="<?= e($q(array_merge($base, ['csv' => 1]))) ?>">⬇ CSV</a><button type="button" class="fm-slr-btn" data-fm-print hidden>Cetak / PDF</button></form></div>
<div class="fm-slr-tabs fm-noprint"><?php foreach (['br' => 'Ikut cawangan', 'year' => 'Ikut bulan (setahun)', 'sup' => 'Pembekal'] as $k => $lbl): ?><a class="<?= $k === $view ? 'is-on' : '' ?>" href="<?= e($q(array_merge($base, ['v' => $k]))) ?>"><?= e($lbl) ?></a><?php endforeach; ?></div>
<?php if ($x['mode'] === 'sup'):
    $tp = $tu = 0; $bySup = []; $unpaidN = 0;
    foreach ($x['cells'] as $s => $byB) foreach ($byB as $c) { $tp += (int) ($c[0] ?? 0); $tu += (int) ($c[1] ?? 0); $bySup[$s] = ($bySup[$s] ?? 0) + (int) ($c[0] ?? 0) + (int) ($c[1] ?? 0); $unpaidN += (int) ($c[2] ?? 0); }
    arsort($bySup); $top = $bySup ? (string) array_key_first($bySup) : '–'; ?>
<div class="fm-slr-kpi"><div><span>Sudah dibayar</span><b>RM <?= number_format($tp / 100, 2) ?></b></div><div><span>Belum dibayar</span><b class="<?= $tu > 0 ? 'fm-pl-r' : '' ?>">RM <?= number_format($tu / 100, 2) ?></b></div><div><span>Pembekal terbesar</span><b class="y"><?= e($top) ?></b></div><div><span>Rekod belum bayar</span><b><?= $unpaidN ?></b></div></div>
<div class="fm-slr-card fm-slr-scroll"><?php if (!$x['cells']): ?><p class="muted">Tiada pembelian atau perbelanjaan dalam bulan ini.</p><?php else: ?>
<table class="fm-slr-t fm-fin-t"><thead><tr><th rowspan="2">Pembekal</th><?php foreach ($x['cols'] as $n): ?><th colspan="2" class="fm-fin-c"><?= e($n) ?></th><?php endforeach; ?><th colspan="2" class="fm-fin-c">JUMLAH</th></tr>
<tr><?php for ($i = 0; $i <= count($x['cols']); $i++): ?><th>Dibayar</th><th>Belum</th><?php endfor; ?></tr></thead><tbody>
<?php $col = array_fill_keys(array_keys($x['cols']), [0, 0]); foreach ($x['cells'] as $s => $byB): $rp = $ru = 0; ?><tr><td><?= e((string) $s) ?></td>
<?php foreach (array_keys($x['cols']) as $b): $p = (int) ($byB[$b][0] ?? 0); $u = (int) ($byB[$b][1] ?? 0); $rp += $p; $ru += $u; $col[$b][0] += $p; $col[$b][1] += $u; ?><td class="fm-num"><?= fm_fin_num($p) ?></td><td class="fm-num<?= $u ? ' fm-pl-r' : '' ?>"><?= fm_fin_num($u) ?></td><?php endforeach; ?>
<td class="fm-num"><b><?= fm_fin_num($rp) ?></b></td><td class="fm-num<?= $ru ? ' fm-pl-r' : '' ?>"><b><?= fm_fin_num($ru) ?></b></td></tr><?php endforeach; ?>
<tr class="fm-slr-wk"><td>JUMLAH</td><?php foreach ($col as [$p, $u]): ?><td class="fm-num"><?= fm_fin_num($p) ?></td><td class="fm-num"><?= fm_fin_num($u) ?></td><?php endforeach; ?><td class="fm-num"><?= fm_fin_num($tp) ?></td><td class="fm-num"><?= fm_fin_num($tu) ?></td></tr></tbody></table><?php endif; ?></div>
<p class="muted small">Ikut tarikh rekod Pembelian &amp; Perbelanjaan. Invois stok pada Tambah Stok tidak termasuk di sini.</p>
<?php else: $rev = $x['rev']; $cell = $x['pct'] === 'cell'; ?>
<div class="fm-slr-card fm-slr-scroll"><?php if (!$x['head']): ?><p class="muted">Tiada data dalam bulan ini.</p><?php else: ?>
<table class="fm-slr-t fm-fin-t"><thead><tr><th>Item</th><?php foreach ($x['head'] as $h): ?><th><?= e((string) $h) ?></th><?php endforeach; ?><th>JUMLAH</th><?php if (!$cell): ?><th>%</th><?php endif; ?></tr></thead><tbody>
<?php foreach ($x['rows'] as [$l, $c, $v]): if ($c === 'sec'): ?><tr class="fm-fin-sec"><td colspan="<?= count($x['head']) + 3 ?>"><?= e($l) ?></td></tr><?php continue; endif; ?>
<tr class="<?= $c === 'big' ? 'fm-slr-wk' : ($c === 'tot' ? 'fm-fin-tot' : '') ?>"><td><?= e($l) ?></td>
<?php foreach ($v as $i => $n): $isT = $i === count($v) - 1; ?><td class="fm-num"><?= $isT ? '<b>' . fm_fin_num($n) . '</b>' : fm_fin_num($n) ?><?php if ($cell && $n !== 0): ?><span class="fm-fin-p"><?= fm_fin_pct($n, $rev[$i]) ?></span><?php endif; ?></td><?php endforeach; ?>
<?php if (!$cell): ?><td class="fm-num"><?= fm_fin_pct((int) end($v), (int) end($rev)) ?></td><?php endif; ?></tr>
<?php endforeach; ?></tbody></table><?php endif; ?></div>
<p class="muted small">Angka dalam RM. Opay dan hydrogel digabung dalam "Opay". Pejabat (Management &amp; Stor Utama) dipaparkan sebagai lajur berasingan jika ada angka; gaji &amp; komisen mengikut cawangan staf.</p>
<?php endif; ?>
</section>
<?php
}
