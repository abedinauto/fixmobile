<?php
declare(strict_types=1);
// V2.225 Laporan kewangan: ikut cawangan, setahun ikut bulan, ikut pembekal. Data rekaan "ZZ FIN", dibuang semula.
ob_start();
require dirname(__DIR__) . '/private/layout.php';
$fail = 0;
function pl(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }
try { $db = db(); } catch (RuntimeException $e) { echo "SKIP: tiada config DB testing\n"; exit(0); }
$clean = static function () use ($db): void {
    foreach (["DELETE FROM fm_v2_expenses WHERE note = 'ZZ FIN'", "DELETE FROM fm_v2_users WHERE username LIKE 'zz_fin_%'", "DELETE FROM fm_v2_branches WHERE name LIKE 'ZZ FIN%'"] as $sql) $db->exec($sql);
};
try {
    $clean();
    $db->exec("INSERT INTO fm_v2_branches(name) VALUES ('ZZ FIN A'),('ZZ FIN B')");
    $A = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ FIN A'")->fetchColumn();
    $B = (int) $db->query("SELECT id FROM fm_v2_branches WHERE name = 'ZZ FIN B'")->fetchColumn();
    $mk = static function (string $n, string $role, ?int $b) use ($db): array {
        $db->prepare('INSERT INTO fm_v2_users(username,password_hash,role,branch_id) VALUES(?,?,?,?)')->execute([$n, 'x', $role, $b]);
        return ['id' => (int) $db->lastInsertId(), 'role' => $role, 'branch_id' => $b, 'active' => 1];
    };
    $owner = $mk('zz_fin_owner', 'owner', null); $admin = $mk('zz_fin_admin', 'admin', $A);
    $exp = static function (int $b, string $kind, string $cat, string $sup, int $sen, string $st, string $date) use ($db, $owner): void {
        $db->prepare("INSERT INTO fm_v2_expenses (kind, branch_id, exp_date, category, supplier, amount_sen, status, note, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, 'ZZ FIN', ?)")->execute([$kind, $b, $date, $cat, $sup, $sen, $st, $owner['id']]);
    };
    $exp($A, 'expense', 'Utiliti', 'TNB', 3000, 'paid', '2030-03-10'); $exp($B, 'expense', 'Utiliti', 'TNB', 1000, 'paid', '2030-03-11');
    $exp($A, 'expense', 'Utiliti', 'TNB', 999, 'unpaid', '2030-03-12'); $exp($A, 'expense', 'Petrol', 'PETROL', 500, 'paid', '2030-04-02');
    $exp($A, 'purchase', 'Spare part', 'ZZ MARS', 20000, 'unpaid', '2030-03-05'); $exp($B, 'purchase', 'Spare part', 'ZZ MARS', 5000, 'paid', '2030-03-06');
    $exp($B, 'expense', 'Lain-lain', '', 700, 'unpaid', '2030-03-07');
    $_GET = ['v' => 'br', 'y' => '2030', 'm' => '3']; $x = fm_fin_view($db, 'br', 2030, 3, 0, '');
    $ia = array_search('ZZ FIN A', $x['head'], true); $ib = array_search('ZZ FIN B', $x['head'], true);
    $row = static function (array $x, string $label): array { foreach ($x['rows'] as [$l, , $v]) if ($l === $label) return $v; return []; };
    $u = $row($x, 'Utiliti');
    pl('lajur cawangan ada', $ia !== false && $ib !== false);
    pl('kategori dibayar sahaja, ikut cawangan', ($u[$ia] ?? -1) === 3000 && ($u[$ib] ?? -1) === 1000);
    pl('jumlah kategori', end($u) >= 4000);
    pl('bulan lain tidak masuk', ($row($x, 'Petrol')[$ia] ?? 0) === 0);
    pl('pembelian tidak masuk perbelanjaan', ($row($x, 'Spare part') === []));
    $net = $row($x, 'UNTUNG / (RUGI) BERSIH'); pl('untung bersih ikut cawangan', ($net[$ia] ?? 0) <= -3000 && ($net[$ib] ?? 0) <= -1000);
    $d = fm_profit_report_data($db, 2030, 3); $tp = fm_profit_sum($d['rows'], [$A]);
    pl('sama dengan laporan untung rugi', ($net[$ia] ?? 0) === $tp['net']);
    $y = fm_fin_view($db, 'year', 2030, 1, $A, '');
    pl('setahun: 12 bulan', count($y['head']) === 12 && $y['pct'] === 'cell');
    $yu = $row($y, 'Utiliti'); pl('setahun: Mac 3000, jumlah 3000', ($yu[2] ?? 0) === 3000 && end($yu) === 3000);
    $yp = $row($y, 'Petrol'); pl('setahun: Apr petrol 500', ($yp[3] ?? 0) === 500);
    $yb = fm_fin_view($db, 'year', 2030, 1, $B, ''); pl('setahun cawangan lain asing', ($row($yb, 'Utiliti')[2] ?? 0) === 1000 && ($row($yb, 'Petrol')[3] ?? 0) === 0);
    $s = fm_fin_view($db, 'sup', 2030, 3, 0, '');
    pl('pembekal: dibayar/belum', ($s['cells']['TNB'][$A][0] ?? 0) === 3000 && ($s['cells']['TNB'][$A][1] ?? 0) === 999 && ($s['cells']['ZZ MARS'][$A][1] ?? 0) === 20000 && ($s['cells']['ZZ MARS'][$B][0] ?? 0) === 5000);
    pl('pembekal kosong dilabel', isset($s['cells']['(Tiada pembekal)'][$B][1]) && $s['cells']['(Tiada pembekal)'][$B][1] === 700);
    pl('lajur cawangan pembekal', isset($s['cols'][$A], $s['cols'][$B]));
    $s2 = fm_fin_view($db, 'sup', 2030, 3, 0, 'purchase'); pl('tapis jenis pembelian', isset($s2['cells']['ZZ MARS']) && !isset($s2['cells']['TNB']));
    foreach (['br', 'year', 'sup'] as $v) {
        $_GET = ['v' => $v, 'y' => '2030', 'm' => '3', 'b' => (string) $A]; ob_start(); fm_fin_report_page($owner, $db); $html = (string) ob_get_clean();
        pl("paparan $v dijana", str_contains($html, 'Laporan kewangan') && !str_contains($html, 'Laporan tidak'));
    }
    $_GET = ['v' => 'sup', 'y' => '2030', 'm' => '3']; ob_start(); fm_fin_report_page($owner, $db); $html = (string) ob_get_clean();
    pl('papar pembekal & angka', str_contains($html, 'ZZ MARS') && str_contains($html, '200.00'));
    ob_start(); fm_fin_report_page($admin, $db); $h2 = (string) ob_get_clean();
    pl('admin tidak boleh lihat', str_contains($h2, 'owner sahaja') && !str_contains($h2, 'ZZ MARS'));
    $dash = (string) file_get_contents(dirname(__DIR__) . '/public/dashboard.php');
    pl('dashboard.php sambung r=fin & csv', str_contains($dash, "=== 'fin') fm_fin_report_page(") && str_contains($dash, 'fm_fin_csv($u)'));
} finally { $clean(); }
echo $fail === 0 ? "OK\n" : "GAGAL: $fail\n";
exit($fail === 0 ? 0 : 1);
