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
<p class="fm-group"><?=e($group)?></p><?php foreach ($items as $id=>$item): $url=$id==='staff'?'staff.php':($id==='repair'?'repair.php':'dashboard.php?module='.$id); ?><a href="<?=e($url)?>" class="fm-link<?=$active===$id?' is-active':''?>"<?=$active===$id?' aria-current="page"':''?>><?=e($item[0])?></a><?php endforeach; endforeach; ?>
</nav></details><div class="fm-account"><strong><?=e($user['username'])?></strong><span class="muted small"><?=e(ucfirst($user['role']))?> · Testing</span><form method="post" action="logout.php"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><button class="ghost" type="submit">Log keluar</button></form></div></aside><main class="fm-main dashboard"><div class="fm-breadcrumb">Fix Mobile / <?=e($title)?></div>
<?php
}
function fm_shell_end(): void { echo '</main></div>'; }
