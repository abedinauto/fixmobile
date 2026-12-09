<?php
declare(strict_types=1);
function fm_navigation(string $role): array {
    $allowed = role_modules($role);
    $all = [
        'repair'=>['Repair','Operasi'], 'pos'=>['POS','Operasi'], 'inventory'=>['Inventori','Operasi'],
        'customers'=>['Pelanggan','Operasi'], 'warranty'=>['Waranti','Operasi'],
        'staff'=>['Staf & HR','Pengurusan'], 'finance'=>['Kewangan','Pengurusan'],
        'reports'=>[$role === 'admin' ? 'Laporan operasi' : 'Laporan','Pengurusan'], 'settings'=>['Tetapan','Pengurusan'],
    ];
    return array_filter($all, static fn(array $item): bool => in_array($item[0], $allowed, true));
}
function fm_section(mixed $key, array $allowed, string $default): ?string {
    if ($key === null) return $default;
    return is_string($key) && array_key_exists($key, $allowed) ? $key : null;
}
function fm_staff_sections(): array {
    return ['personal'=>'Maklumat peribadi','employment'=>'Maklumat pekerjaan','contact'=>'Kontak & alamat','payroll'=>'Bank & gaji','education'=>'Pendidikan','documents'=>'Dokumen','access'=>'Akses sistem'];
}
function fm_shell_start(array $user, string $active, string $title): void {
    $menu = fm_navigation($user['role']);
    ?>
<div class="fm-shell"><aside class="fm-sidebar"><div class="brand">FIX <b>MOBILE</b><small>BUSINESS MANAGEMENT</small></div><details open class="fm-menu"><summary>Menu sistem</summary><nav aria-label="Menu utama"><a href="dashboard.php" class="fm-link<?=$active==='home'?' is-active':''?>"<?=$active==='home'?' aria-current="page"':''?>>Dashboard</a>
<?php foreach (['Operasi','Pengurusan'] as $group): $items = array_filter($menu, static fn($item)=>$item[1]===$group); if (!$items) continue; ?>
<p class="fm-group"><?=e($group)?></p><?php foreach ($items as $id=>$item): $url=$id==='staff'?'staff.php':'dashboard.php?module='.$id; ?><a href="<?=e($url)?>" class="fm-link<?=$active===$id?' is-active':''?>"<?=$active===$id?' aria-current="page"':''?>><?=e($item[0])?></a><?php endforeach; endforeach; ?>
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
/** Company summary layout. Every value is '—' unless supplied in $facts; no business data is invented. */
function fm_dashboard_kpis(array $menu): array {
    $all = [
        ['pos','sales_today','Jualan hari ini','RM'], ['pos','sales_month','Jualan bulan ini','RM'],
        ['finance','profit_month','Untung bulan ini','RM'], ['repair','repair_active','Repair aktif','Tiket belum siap'],
        ['inventory','stock_low','Stok rendah','Item perlu ditambah'], ['staff','staff_active','Staf aktif','Akaun staf aktif'],
    ];
    return array_values(array_filter($all, static fn(array $k): bool => isset($menu[$k[0]])));
}
function fm_dashboard_sections(array $menu): array {
    $all = [
        'repair'=>['Aliran repair','repair',[['repair_received','Diterima'],['repair_diagnosis','Diagnosis'],['repair_parts','Tunggu alat ganti'],['repair_progress','Dalam pembaikan'],['repair_ready','Siap untuk diambil']]],
        'finance'=>['Kewangan bulan ini','finance',[['fin_revenue','Hasil'],['fin_cost','Kos & perbelanjaan'],['fin_gross','Untung kasar'],['fin_unpaid','Belum dibayar']]],
        'inventory'=>['Inventori','inventory',[['inv_value','Nilai stok (RM)'],['stock_low','Stok rendah'],['inv_out','Habis stok'],['inv_parts_used','Alat ganti diguna bulan ini']]],
        'customers'=>['Pelanggan','customers',[['cust_new','Pelanggan baru bulan ini'],['cust_repeat','Pelanggan berulang'],['cust_total','Jumlah pelanggan']]],
        'warranty'=>['Waranti','warranty',[['war_active','Waranti aktif'],['war_claims','Tuntutan dibuka'],['war_expiring','Tamat dalam 30 hari']]],
        'staff'=>['Staf','staff',[['staff_active','Staf aktif'],['staff_inactive','Staf dinyahaktifkan'],['staff_jobs','Repair siap ikut staf']]],
    ];
    return array_intersect_key($all, $menu);
}
function fm_dashboard_value(array $facts, string $key): string {
    return isset($facts[$key]) && is_int($facts[$key]) ? number_format($facts[$key]) : '—';
}
function fm_dashboard_home(array $user, array $menu, array $facts = []): void {
    $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur'));
    $hour = (int)$now->format('G');
    $greet = $hour < 12 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat tengah hari' : ($hour < 19 ? 'Selamat petang' : 'Selamat malam'));
    $days = ['Ahad','Isnin','Selasa','Rabu','Khamis','Jumaat','Sabtu'];
    $months = ['','Januari','Februari','Mac','April','Mei','Jun','Julai','Ogos','September','Oktober','November','Disember'];
    $date = $days[(int)$now->format('w')] . ', ' . $now->format('j') . ' ' . $months[(int)$now->format('n')] . ' ' . $now->format('Y');
    $month = $months[(int)$now->format('n')] . ' ' . $now->format('Y');
    ?>
<section class="fm-hero"><div><p class="kicker">RINGKASAN SYARIKAT · <?=e(strtoupper($month))?></p><h2><?=e($greet)?>, <?=e($user['username'])?></h2><p class="muted"><?=e($date)?> · <?=e(ucfirst($user['role']))?></p></div><p class="fm-note small">Data operasi belum disambungkan. Angka "—" akan diisi bila modul Repair, POS dan Inventori siap.</p></section>
<?php $kpis = fm_dashboard_kpis($menu); if ($kpis): ?><section class="fm-stats" aria-label="Angka utama"><?php foreach ($kpis as [$mod,$key,$label,$hint]): ?><div class="fm-stat"><span class="fm-stat-head"><?=fm_icon($mod)?><?=e($label)?></span><strong><?=e(fm_dashboard_value($facts,$key))?></strong><span class="muted small"><?=e($hint)?></span></div><?php endforeach; ?></section><?php endif; ?>
<div class="fm-board">
<?php if (isset($menu['pos'])): ?><section class="panel fm-card fm-wide"><div class="fm-section-head"><h3><?=fm_icon('reports')?>Trend jualan 30 hari</h3><span class="muted small">Jualan harian (RM)</span></div><div class="fm-chart-empty" role="img" aria-label="Tiada data jualan lagi"><span>Graf jualan akan dipaparkan bila POS disambungkan</span></div></section><?php endif; ?>
<?php foreach (fm_dashboard_sections($menu) as [$heading,$icon,$rows]): ?><section class="panel fm-card"><div class="fm-section-head"><h3><?=fm_icon($icon)?><?=e($heading)?></h3></div><dl class="fm-rows"><?php foreach ($rows as [$key,$label]): ?><div><dt><?=e($label)?></dt><dd><?=e(fm_dashboard_value($facts,$key))?></dd></div><?php endforeach; ?></dl></section><?php endforeach; ?>
<section class="panel fm-card fm-wide"><div class="fm-section-head"><h3><?=fm_icon('repair')?>Aktiviti terkini</h3></div><p class="muted fm-empty">Tiada aktiviti lagi. Tiket repair, jualan dan pergerakan stok terbaru akan disenaraikan di sini.</p></section>
</div>
<?php
}
