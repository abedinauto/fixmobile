<?php
declare(strict_types=1);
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
        'f' => ['Kewangan', null, ['counter'], null],
        'f1' => ['Invois dibayar', 'f', ['counter'], 'repair.php?view=paid'], 'f2' => ['Pembelian & Belanja', 'f', ['counter'], 'inventory.php?view=expense_new'],
        'a' => ['Advance & pinjaman', null, $saya, null], 'm' => ['Overtime & claim', null, $saya, null], 'v' => ['Cuti staf', null, $saya, null],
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
