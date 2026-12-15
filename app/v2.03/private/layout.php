<?php
declare(strict_types=1);
function fm_navigation(string $role): array {
    $allowed = role_modules($role);
    $all = [
        'repair'=>['Repair','Operasi'], 'pos'=>['Opay','Operasi'], 'inventory'=>['Inventori','Operasi'],
        'customers'=>['Pelanggan','Operasi'], 'warranty'=>['Waranti','Operasi'],
        'staff'=>['Staf & HR','Pengurusan'], 'advance'=>['Advance & pinjaman', $role === 'owner' ? 'Pengurusan' : 'Saya', 'sub'], 'finance'=>['Kewangan','Pengurusan'],
        'reports'=>[$role === 'admin' ? 'Laporan operasi' : 'Laporan','Pengurusan'], 'settings'=>['Tetapan','Pengurusan'],
    ];
    // Advance & pinjaman: semua peranan; bagi owner ia sub-menu di bawah Staf & HR.
    if ($role !== 'owner') unset($all['advance'][2]);
    return array_filter($all, static fn(array $item, string $id): bool => in_array($item[0], $allowed, true) || ($id === 'advance' && in_array($role, ['owner', 'admin', 'staff'], true)), ARRAY_FILTER_USE_BOTH);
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
    $links['transfers']=['inventory.php?view=transfers','Pindah stok'];
    $links['rosak']=['inventory.php?view=rosak','Stok Rosak'];
    if (fm_can($user,'supplier.manage')) $links['suppliers']=['inventory.php?view=supplier_new','Supplier'];
    return $links;
}
/** Kepala resit: Reg No (fm_v2_settings) serta alamat dan telefon cawangan (fm_v2_branches), diedit owner di Tetapan. */
const FM_REG_NO = 'KT0390761-K';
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
/** Kepala resit rasmi ikut kepala surat: nama syarikat, Reg No, Cawangan, alamat, telefon (tebal). */
function fm_receipt_header_html(int $branchId, string $branchName, ?array $info = null): string {
    $i = $info ?? fm_receipt_info($branchId);
    $h = '<header class="fm-pr-brand"><b>FIX MOBILE SALE &amp; SERVICE</b><span>Reg No : ' . e($i['reg_no']) . '</span><span>Cawangan : ' . e($branchName) . '</span>';
    if ($i['address'] !== '') $h .= '<span class="fm-pr-addr">' . e($i['address']) . '</span>';
    if ($i['phone'] !== '') $h .= '<span class="fm-pr-tel">' . e($i['phone']) . '</span>';
    return $h . '</header>';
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
        } elseif ($act === 'branch') {
            $id = (int) ($_POST['branch_id'] ?? 0); $a = $clean($_POST['address'] ?? null); $t = $clean($_POST['phone'] ?? null);
            if (!isset($byId[$id])) $err = 'Cawangan tidak sah.';
            elseif ($a === null || $t === null || mb_strlen($a) > 255 || mb_strlen($t) > 30 || ($t !== '' && !preg_match('/^[0-9+ -]{7,30}$/', $t))) { $err = 'Semak alamat (maksimum 255 aksara) dan telefon (nombor sahaja, 7-30 aksara).'; $sel = $id; }
            else { $sel = $id; try { $db->prepare('UPDATE fm_v2_branches SET address=?, phone=? WHERE id=?')->execute([$a === '' ? null : $a, $t === '' ? null : $t, $id]); } catch (Throwable $ex) { error_log('Fix Mobile settings save failed'); $err = 'Gagal menyimpan. Cuba lagi.'; } }
        } else $err = 'Permintaan tidak sah.';
        if ($err === '') { header('Location: dashboard.php?module=settings&cawangan=' . $sel . '&saved=' . ($act === 'reg' ? 'reg' : 'branch'), true, 303); exit; }
    }
    $reg = fm_receipt_info(0)['reg_no']; $cur = $byId[$sel] ?? ['id' => 0, 'name' => '', 'address' => '', 'phone' => ''];
    $addr = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $err !== '' && isset($_POST['address']) ? (string) $_POST['address'] : (string) $cur['address'];
    $tel = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $err !== '' && isset($_POST['phone']) ? (string) $_POST['phone'] : (string) $cur['phone'];
    $h = '<p class="kicker">FIX MOBILE / TESTING</p><h2>Tetapan</h2><section class="panel fm-repair fm-settings"><h3>Kepala resit</h3><p class="muted small">Dipaparkan di kepala resit Repair, invois Repair dan resit Opay.</p>';
    if ($ok) $h .= '<p class="fm-notice">' . ($_GET['saved'] === 'reg' ? 'Reg No disimpan.' : 'Alamat dan telefon disimpan.') . '</p>';
    if ($err !== '') $h .= '<p class="error" role="alert">' . e($err) . '</p>';
    $h .= '<form method="post" action="dashboard.php?module=settings&amp;cawangan=' . $sel . '" class="fm-set-reg"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="act" value="reg"><label>Reg No syarikat<input name="reg_no" maxlength="40" required value="' . e($reg) . '" data-fm-prev-src="reg"></label><button type="submit">Simpan Reg No</button></form>';
    $h .= '<form method="get" action="dashboard.php" class="fm-set-pick" data-fm-auto><input type="hidden" name="module" value="settings"><label>Cawangan<select name="cawangan">';
    foreach ($rows as $r) $h .= '<option value="' . (int) $r['id'] . '"' . ((int) $r['id'] === $sel ? ' selected' : '') . '>' . e($r['name']) . '</option>';
    $h .= '</select></label><noscript><button type="submit">Papar</button></noscript></form>';
    $h .= '<div class="fm-set-split"><form method="post" action="dashboard.php?module=settings&amp;cawangan=' . $sel . '"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="act" value="branch"><input type="hidden" name="branch_id" value="' . (int) $cur['id'] . '">'
        . '<label>Alamat<textarea name="address" rows="3" maxlength="255" placeholder="No., jalan, poskod, bandar, negeri" data-fm-prev-src="address">' . e($addr) . '</textarea></label>'
        . '<label>No. telefon<input name="phone" maxlength="30" inputmode="tel" value="' . e($tel) . '" data-fm-prev-src="phone"></label>'
        . '<p class="muted small">Kosongkan alamat dan telefon jika tidak mahu dipaparkan (cth. Stor Utama).</p><button type="submit">Simpan</button></form>'
        . '<div class="fm-set-prev"><p class="muted small">Pratonton resit</p><div class="fm-pr"><header class="fm-pr-brand"><b>FIX MOBILE SALE &amp; SERVICE</b><span>Reg No : <i data-fm-prev="reg">' . e($reg) . '</i></span><span>Cawangan : ' . e((string) $cur['name']) . '</span><span class="fm-pr-addr" data-fm-prev="address"' . (trim($addr) === '' ? ' hidden' : '') . '>' . e(trim($addr)) . '</span><span class="fm-pr-tel" data-fm-prev="phone"' . (trim($tel) === '' ? ' hidden' : '') . '>' . e(trim($tel)) . '</span></header></div></div></div></section>';
    return $h;
}
function fm_shell_start(array $user, string $active, string $title, string $inventoryTab = ''): void {
    $menu = fm_navigation($user['role']);
    ?>
<div class="fm-shell"><aside class="fm-sidebar"><div class="brand">FIX <b>MOBILE</b><small>BUSINESS MANAGEMENT</small></div><details open class="fm-menu"><summary>Menu sistem</summary><nav aria-label="Menu utama"><a href="dashboard.php" class="fm-link<?=$active==='home'?' is-active':''?>"<?=$active==='home'?' aria-current="page"':''?>>Dashboard</a>
<?php foreach (['Operasi','Pengurusan','Saya'] as $group): $items = array_filter($menu, static fn($item)=>$item[1]===$group); if (!$items) continue; ?>
<p class="fm-group"><?=e($group)?></p><?php foreach ($items as $id=>$item): $url=$id==='advance'?'advance.php':($id==='staff'?'staff.php':($id==='repair'?'repair.php':($id==='inventory'?'inventory.php':($id==='warranty'?'repair.php?view=warranty':($id==='pos'?'pos.php':'dashboard.php?module='.$id))))); ?>
<?php if (isset($item[2])) continue; // sub-item: dipaparkan di bawah induknya ?>
<?php
$children=null; $label=$item[0];
if ($id==='inventory') { $children=[]; foreach (fm_inventory_navigation($user) as $key=>[$href,$lbl]) $children[]=[$href,$lbl,$active==='inventory'&&($inventoryTab===$key||($inventoryTab===''&&$key==='stock'))]; $label='Inventori'; }
elseif ($id==='repair') $children=[['repair.php','Semua tiket',$active==='repair'],['repair.php?view=paid','Invois dibayar',$active==='repair_paid']];
elseif ($id==='staff') { $children=[['staff.php','Senarai staf',$active==='staff']]; if ($user['role']==='owner' && isset($menu['advance'])) $children[]=['advance.php','Advance & pinjaman',$active==='advance']; }
if ($children!==null): $open=(bool)array_filter($children,static fn($c)=>$c[2]); ?>
<details class="fm-inventory-menu"<?=$open?' open':''?>><summary class="fm-link<?=$open?' is-parent':''?>"><?=e($label)?><span class="fm-inventory-arrow" aria-hidden="true"></span></summary>
<div class="fm-inventory-subnav" role="group" aria-label="Submenu <?=e($label)?>"><?php foreach($children as [$href,$lbl,$selected]): ?><a href="<?=e($href)?>" class="fm-link fm-sub<?=$selected?' is-active':''?>"<?=$selected?' aria-current="page"':''?>><?=e($lbl)?></a><?php endforeach; ?></div></details>
<?php else: ?><a href="<?=e($url)?>" class="fm-link<?=$active===$id?' is-active':''?>"<?=$active===$id?' aria-current="page"':''?>><?=e($item[0])?></a><?php endif; endforeach; endforeach; ?>
</nav></details><div class="fm-account"><strong><?=e($user['username'])?></strong><span class="muted small"><?=e(ucfirst($user['role']))?> · Testing</span><form method="post" action="logout.php"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><button class="ghost" type="submit">Log keluar</button></form></div></aside><main class="fm-main dashboard"><div class="fm-breadcrumb">Fix Mobile / <?=e($title)?></div>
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
<?php if (isset($b['sources'])): $tot = array_sum(array_column($d['sources'],1)); ?><section class="panel fm-card"><div class="fm-section-head"><h3>Sumber jualan</h3><span class="muted small">Bulan ini</span></div><div class="fm-center"><strong class="fm-big"><?=$tot?> jualan</strong><span class="muted small">Walk-in paling banyak</span></div><div class="fm-sources"><?php foreach ($d['sources'] as $i=>[$name,$n]): ?><div><span class="fm-src fm-bg<?=$i?>"><?=e(substr($name,0,1))?></span><strong><?=e($name)?></strong><span class="muted small"><?=$n?> jualan</span></div><?php endforeach; ?></div></section><?php endif; ?>
</div>
<?php if (isset($b['tx'])): ?><section class="panel fm-card fm-tx"><div class="fm-section-head"><h3>Transaksi terkini</h3></div><div class="fm-table-wrap"><table><thead><tr><th>No. rujukan</th><th>Pelanggan</th><th>Kaedah bayaran</th><th>Status</th><th>Jumlah</th><th>Tarikh</th></tr></thead><tbody><?php foreach ($d['tx'] as [$id,$cust,$pay,$st,$amt,$date]): ?><tr><td><strong><?=e($id)?></strong></td><td><?=e($cust)?></td><td><?=e($pay)?></td><td><span class="fm-pill fm-<?=$status[$st]?>"><?=e($st)?></span></td><td><?=e($amt)?></td><td class="muted"><?=e($date)?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
<?php
}
