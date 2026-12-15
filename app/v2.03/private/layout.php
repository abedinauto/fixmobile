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
/** Alamat cetakan resit per cawangan: fail JSON di luar public (tiada SQL). Diedit owner di Tetapan. */
function fm_receipt_file(): string { return (defined('FM_RUNTIME_DIR') ? FM_RUNTIME_DIR : __DIR__) . '/receipt-address.json'; }
function fm_receipt_addresses(): array {
    $raw = @file_get_contents(fm_receipt_file());
    $d = $raw === false ? null : json_decode($raw, true);
    $out = [];
    foreach (is_array($d) ? $d : [] as $k => $v) if (is_string($v) && ctype_digit((string) $k)) $out[(int) $k] = $v;
    return $out;
}
function fm_receipt_save(array $map): bool {
    $clean = [];
    foreach ($map as $id => $v) $clean[(int) $id] = trim(str_replace("\r", '', (string) $v)); // '' = sengaja kosong (mengatasi nilai lalai)
    $f = fm_receipt_file(); $tmp = $f . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (file_put_contents($tmp, json_encode($clean, JSON_UNESCAPED_UNICODE), LOCK_EX) === false) return false;
    @chmod($tmp, 0600);
    return rename($tmp, $f);
}
/** Nilai lalai alamat + telefon cawangan (ikut senarai owner 2026-12-15); Stor Utama sengaja tiada. Dipadan ikut nama cawangan. */
function fm_receipt_defaults(): array {
    return [
        'KUBANGKERIAN' => "Lot 1490 Wisma Ar-Rahmah, Bandar Baru, Kubang Kerian, 16150 Kota Bharu, Kelantan\n0111 9300 600",
        'TANAHMERAH' => "PT296 Jalan Klinik, 17500 Tanah Merah, Kelantan.\n014 3239 900",
        'PASIRMAS' => "PT8623 Bandar Baru Lubok Jong, 17000 Pasir Mas, Kelantan\n018 9008 100",
        'CHERAS' => "No. 28A, Ground Floor, Jalan Suarasa 8/4, Bandar Tun Hussein Onn, 43200 Cheras, Selangor.\n016 6210 200",
        'KUALAKRAI' => "No 10 Jalan Sultan Yahya Petra, 18000 Kuala Krai Kelantan\n011 5403 2600",
        'KOTABHARU' => "Pt 537, Tingkat Bawah, Sek17, Jambatan Sultan Yahya Petra, 15050 Kota Bharu, Kelantan\n018 3887 418",
        'PENGAKALANCHEPA' => "Pt 1213 Jalan Pengkalan Chepa, Taman Bendahara 16100 Kota Bharu, Kelantan\n016 9089 016",
        'PENGKALANCHEPA' => "Pt 1213 Jalan Pengkalan Chepa, Taman Bendahara 16100 Kota Bharu, Kelantan\n016 9089 016",
        'KOKLANAS' => "Lot 449 Taman Sri Mahang, 16450 Kok Lanas Kelantan\n010 2612 345",
        'IPOH' => "12, Jalan Meru Bestari A4, Medan Meru Bestari, 30020 Ipoh, Perak\n012 2377 355",
        'PASIRPUTEH' => "No. 641, Tingkat Bawah Bangunan Sentosa Jaya, Jalan Pasir Puteh-Kota Bharu 16800 Pasir Puteh, Kelantan\n013 582 2400",
    ];
}
function fm_receipt_default(string $branchName): string {
    $k = preg_replace('/[^A-Z]/', '', strtoupper($branchName)) ?? '';
    foreach (fm_receipt_defaults() as $name => $addr) if ($k === $name || str_contains($k, $name)) return $addr;
    return '';
}
/** Alamat sebenar: nilai disimpan owner (walau kosong) mengatasi nilai lalai. */
function fm_receipt_address_for(int $branchId, string $branchName): string {
    $saved = fm_receipt_addresses();
    return array_key_exists($branchId, $saved) ? $saved[$branchId] : fm_receipt_default($branchName);
}
/** Kepala resit rasmi: nama syarikat, Reg No, Cawangan, alamat dan telefon (ikut kepala surat cawangan). */
const FM_REG_NO = 'KT0390761-K';
function fm_receipt_header_html(int $branchId, string $branchName): string {
    $h = '<header class="fm-pr-brand"><b>FIX MOBILE SALE &amp; SERVICE</b><span>Reg No : ' . e(FM_REG_NO) . '</span><span>Cawangan : ' . e($branchName) . '</span>';
    $a = fm_receipt_address_for($branchId, $branchName);
    foreach ($a === '' ? [] : explode("\n", $a) as $line) {
        $line = trim($line); if ($line === '') continue;
        $h .= preg_match('/^[0-9+ -]{7,}$/', $line) ? '<span class="fm-pr-tel">' . e($line) . '</span>' : '<span class="fm-pr-addr">' . e($line) . '</span>';
    }
    return $h . '</header>';
}
function fm_settings_page(array $u): string {
    $err = ''; $ok = isset($_GET['saved']);
    $rows = db()->query('SELECT id,name FROM fm_v2_branches WHERE active=1 ORDER BY name')->fetchAll();
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $valid = array_map(static fn($r) => (int) $r['id'], $rows); $map = []; $in = $_POST['addr'] ?? [];
        if (!csrf_ok($_POST['csrf'] ?? null) || !is_array($in)) { $err = 'Sesi tidak sah. Muat semula halaman.'; }
        else {
            foreach ($valid as $id) {
                $v = isset($in[$id]) && is_string($in[$id]) ? trim(str_replace("\r", '', $in[$id])) : '';
                if (mb_strlen($v) > 200 || substr_count($v, "\n") > 3) { $err = 'Alamat terlalu panjang (maksimum 200 aksara, 4 baris).'; break; }
                $map[$id] = $v;
            }
            if ($err === '' && !fm_receipt_save($map)) $err = 'Gagal menyimpan. Semak kebenaran folder runtime.';
            if ($err === '') { header('Location: dashboard.php?module=settings&saved=1', true, 303); exit; }
        }
    }
    $h = '<p class="kicker">FIX MOBILE / TESTING</p><h2>Tetapan</h2><section class="panel fm-repair"><h3>Alamat pada resit</h3><p class="muted small">Dipaparkan di kepala resit Repair, invois Repair dan resit Opay, selepas Reg No dan nama cawangan. Baris terakhir yang berupa nombor telefon dipaparkan tebal. Kosongkan jika tidak mahu alamat.</p>';
    if ($ok) $h .= '<p class="fm-notice">Alamat disimpan.</p>';
    if ($err !== '') $h .= '<p class="error" role="alert">' . e($err) . '</p>';
    $h .= '<form method="post" action="dashboard.php?module=settings"><input type="hidden" name="csrf" value="' . e(csrf()) . '">';
    foreach ($rows as $r) $h .= '<label>' . e($r['name']) . '<textarea name="addr[' . (int) $r['id'] . ']" rows="3" maxlength="200" placeholder="No., jalan, poskod, bandar / No. telefon">' . e(fm_receipt_address_for((int) $r['id'], (string) $r['name'])) . '</textarea></label>';
    return $h . '<button type="submit">Simpan alamat</button></form></section>';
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
