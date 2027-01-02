<?php
declare(strict_types=1);
// V2.10 Staf & HR: senarai staf, staf baru (akaun + profil), profil bertab. Owner sahaja.
require dirname(__DIR__) . '/private/staff.php';
require_once dirname(__DIR__) . '/private/repair-pages.php';
require_once dirname(__DIR__) . '/private/attendance.php';
require_once dirname(__DIR__) . '/private/account-setup.php';
web_start();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) { http_response_code(405); exit; }

function st_str(array $src, string $k, int $max = 120): string { return is_string($src[$k] ?? null) ? mb_substr(trim($src[$k]), 0, $max) : ''; }
function st_sel(string $name, array $opts, string $cur, string $blank = '', string $attrs = ''): string {
    $o = $blank !== '' ? '<option value="">' . fe($blank) . '</option>' : '';
    foreach ($opts as $k => $label) $o .= '<option value="' . fe($k) . '"' . ((string) $k === $cur ? ' selected' : '') . '>' . fe($label) . '</option>';
    return '<select name="' . fe($name) . '" id="f-' . fe($name) . '" ' . $attrs . '>' . $o . '</select>';
}
function st_err(array $errors, string $k): string { return isset($errors[$k]) ? '<span class="error">' . fe($errors[$k]) . '</span>' : ''; }
function st_in(string $label, string $name, array $old, array $errors, string $type = 'text', string $attrs = ''): string {
    return '<label>' . fe($label) . '<input type="' . $type . '" name="' . fe($name) . '" value="' . fe($old[$name] ?? '') . '" ' . $attrs . '>' . st_err($errors, $name) . '</label>';
}
function st_page(array $actor, string $title, string $body, string $active = 'staff'): never {
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><title><?=e($title)?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.362-menu-hitam-kuning"></head><body>
<?php fm_shell_start($actor, $active, 'Staf & HR / ' . $title); ?><div class="fm-repair fm-inv fm-staff<?=(!empty($GLOBALS['fm_viewonly']) || (($GLOBALS['st_owner'] ?? true) === false && $active === 'staff_attendance')) ? ' fm-viewonly' : ''?>"><?=$body?></div><?php fm_shell_end(); ?><script src="fm.js?v=2.318-hr-tambah"></script></body></html><?php
    exit;
}
function st_rm(?int $sen): string { return $sen === null ? '' : number_format($sen / 100, 2, '.', ''); }
function st_branch_opts(array $branches): array { $o = []; foreach ($branches as $b) $o[(string) $b['id']] = (string) $b['name']; return $o; }

function st_list(array $rows, array $f, array $branches, string $notice, array $pos, bool $cards = false, array $points = [], string $ym = ''): string {
    $active = count(array_filter($rows, fn ($r) => (int) $r['active'] === 1));
    $tech = count(array_filter($rows, fn ($r) => $r['position'] === 'technician'));
    $allPos = $GLOBALS['st_pos_all'];
    $h = '<div class="row"><h2>' . ($cards ? 'Point staf' : 'Staf') . '</h2>' . (($GLOBALS['st_owner'] ?? false) ? '<span class="fm-btn-row"><a class="btn ghost" href="staff.php?view=positions">Urus jawatan</a><a class="btn ghost" href="staff.php?new=1&amp;kaunter=1">+ Akaun kaunter</a><a class="btn" href="staff.php?new=1">+ Staf baru</a></span>' : '') . '</div>' . ($notice !== '' ? '<p class="fm-notice" role="status">' . fe($notice) . '</p>' : '')
        . '<div class="fm-mini-stats fm-inv-stats"><div class="fm-mini"><span><span class="muted small">Staf (paparan ini)</span><strong>' . count($rows) . '</strong></span></div>'
        . '<div class="fm-mini"><span><span class="muted small">Aktif</span><strong>' . $active . '</strong></span></div>'
        . '<div class="fm-mini"><span><span class="muted small">Juruteknik</span><strong>' . $tech . '</strong></span></div>'
        . '<div class="fm-mini"><span><span class="muted small">Cawangan</span><strong>' . count($branches) . '</strong></span></div></div>'
        . '<form class="filters" method="get" action="staff.php" data-fm-auto>' . ($cards ? '<input type="hidden" name="view" value="point">' : '') . '<input type="search" name="q" placeholder="Cari nama, ID atau telefon" maxlength="60" value="' . fe($f['q']) . '">'
        . st_sel('branch', st_branch_opts($branches), $f['branch'] > 0 ? (string) $f['branch'] : '', 'Semua cawangan')
        . st_sel('position', $pos, $f['position'], 'Semua jawatan') . st_sel('status', ['active' => 'Aktif sahaja', 'off' => 'Disekat sahaja', 'all' => 'Semua status'], $f['status']) . '<button type="submit">Tapis</button>' . ($f['q'] !== '' || $f['branch'] > 0 || $f['position'] !== '' || $f['status'] !== 'active' ? '<a class="btn ghost" href="staff.php' . ($cards ? '?view=point' : '') . '">Reset</a>' : '') . '</form>';
    if (!$rows) return $h . '<p class="muted">Tiada staf.</p>';
    if (!$cards) {
    $perPage = 10; $total = count($rows); $pages = max(1, (int) ceil($total / $perPage));
    $pg = min($pages, max(1, ctype_digit(st_str($_GET, 'p', 6)) ? (int) $_GET['p'] : 1));
    $rows = array_slice($rows, ($pg - 1) * $perPage, $perPage);
    $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Nama</th><th>Cawangan</th><th>Jawatan</th><th>Telefon</th><th>Status</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $url = 'staff.php?u=' . rawurlencode((string) $r['username']);
        $h .= '<tr><td><a href="' . fe($url) . '"><strong>' . fe($r['full_name'] ?? $r['username']) . '</strong></a><span class="muted small">@' . fe($r['username']) . ($r['role'] === 'admin' ? ' · Admin' : '') . '</span></td>'
            . '<td>' . fe($r['branch_name'] ?? 'Tiada cawangan') . '</td><td>' . fe($allPos[$r['position'] ?? ''] ?? '-') . '</td><td>' . fe($r['phone'] ?? '-') . '</td>'
            . '<td>' . ((int) $r['active'] === 1 ? '<span class="fm-pill fm-ok">Aktif</span>' : '<span class="fm-pill fm-bad">Disekat</span>') . '</td>'
            . '<td class="fm-st-acts"><a class="btn" href="' . fe($url) . '">Buka profil</a> <button type="button" class="fm-st-del" data-fm-open="fm-del-' . (int) $r['id'] . '" title="Padam akaun" aria-label="Padam akaun ' . fe($r['username']) . '"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14M10 11v6M14 11v6"/></svg></button>'
            . '<dialog class="fm-modal fm-rc-modal fm-st-dlg" id="fm-del-' . (int) $r['id'] . '" aria-label="Padam akaun"><form method="post" action="staff.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="username" value="' . fe($r['username']) . '"><input type="hidden" name="action" value="delete">'
            . '<div class="fm-st-warn"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 2 21h20L12 3zM12 10v5M12 18v.01"/></svg></div><h3>Padam akaun?</h3><p><strong>' . fe($r['full_name'] ?? $r['username']) . '</strong><br><span class="muted small">@' . fe($r['username']) . '</span></p><p class="muted small">Akaun tidak boleh login lagi dan hilang dari senarai. Rekod tiket, advance dan claim kekal.</p>'
            . '<div class="fm-btn-row"><button type="button" class="ghost" data-fm-close>Batal</button><button type="submit" class="fm-btn-no">Ya, padam</button></div></form></dialog></td></tr>';
    }
    $h .= '</tbody></table></div>';
    if ($pages > 1) {
        $pq = static fn (int $n): string => 'staff.php?' . http_build_query(array_filter(['q' => $f['q'], 'branch' => $f['branch'] > 0 ? $f['branch'] : '', 'position' => $f['position'], 'status' => $f['status'] !== 'active' ? $f['status'] : '', 'p' => $n > 1 ? $n : ''], static fn ($v) => $v !== '' && $v !== null));
        $h .= '<nav class="fm-pager" aria-label="Halaman">';
        for ($i = 1; $i <= $pages; $i++) { $h .= '<a class="fm-pg-i' . ($i === $pg ? ' is-on' : '') . '" href="' . fe($pq($i)) . '">' . $i . '</a> '; }
        $h .= '</nav>';
    }
    return $h;
    }
    $prev = date('Y-m', strtotime($ym . '-01 -1 month')); $next = date('Y-m', strtotime($ym . '-01 +1 month'));
    $mq = static fn (string $m): string => 'staff.php?' . http_build_query(array_filter(['view' => 'point', 'm' => $m, 'q' => $f['q'], 'branch' => $f['branch'] > 0 ? $f['branch'] : '', 'position' => $f['position'], 'status' => $f['status'] !== 'active' ? $f['status'] : ''], static fn ($v) => $v !== '' && $v !== null));
    $h .= '<div class="fm-staff-month"><a class="fm-pg-i" href="' . fe($mq($prev)) . '" aria-label="Bulan sebelum">&laquo;</a><strong>' . fe(date('m/Y', strtotime($ym . '-01'))) . '</strong>'
        . ($ym < date('Y-m') ? '<a class="fm-pg-i" href="' . fe($mq($next)) . '" aria-label="Bulan seterusnya">&raquo;</a>' : '<span class="fm-pg-i fm-off">&raquo;</span>')
        . '<span class="muted small">Point ikut tiket Invois dibayar bulan ini (tarikh bayaran; formula sistem lama); komisen dikira setiap hari ikut jumlah point hari itu dan tahap tech.</span></div>';
    $levels = FmStaffPoints::levels($GLOBALS['pdo'] ?? db());
    $h .= '<div class="fm-staff-grid">';
    foreach ($rows as $r) {
        $url = 'staff.php?' . http_build_query(['view' => 'pointdetail', 'u' => (string) $r['username'], 'm' => $ym]);
        $name = (string) ($r['full_name'] ?? $r['username']);
        $ini = '';
        foreach (array_slice(preg_split('/\s+/u', trim($name)) ?: [], 0, 2) as $w) { $ini .= mb_strtoupper(mb_substr($w, 0, 1)); }
        $on = (int) $r['active'] === 1;
        $pt = $points[(int) $r['id']] ?? ['pts' => 0, 'done' => 0, 'neg' => 0, 'rm' => 0];
        $h .= '<article class="fm-staff-card' . ($on ? '' : ' is-off') . '"><div class="fm-staff-top"><span class="fm-staff-av">' . fe($ini !== '' ? $ini : '?') . '</span>'
            . '<div><h3><a href="' . fe($url) . '">' . fe($name) . '</a></h3><p class="fm-staff-sub">' . fe($r['branch_name'] ?? 'Tiada cawangan') . ($on ? '' : ' · Disekat') . '</p></div></div>'
            . '<div class="fm-staff-pts' . ($pt['pts'] < 0 ? ' is-neg' : '') . '">' . $pt['pts'] . ' <small>point</small></div>'
            . '<div class="fm-staff-rm">RM ' . number_format((int) ($pt['rm'] ?? 0), 2) . ' <small>komisen</small></div>'
            . '<p class="fm-staff-sub">' . $pt['done'] . ' tiket siap' . ($pt['neg'] > 0 ? ' · ' . $pt['neg'] . ' refund' : '') . '</p>'
            . '<p class="fm-staff-lvl">' . fe(FmStaffPoints::LEVELS[$levels[(int) $r['id']] ?? 'lama']) . '</p>'
            . '<a class="fm-staff-prof" href="' . fe('staff.php?u=' . rawurlencode((string) $r['username'])) . '">Profil</a></article>';
    }
    return $h . '</div>';
}

/** V2.119 Paparan point tech sebulan ikut hari (kad harian) bersama jualan Opay. */
function st_pointmonth(array $p, string $ym, array $days, string $level, array $imb = []): string {
    $name = (string) ($p['full_name'] ?? $p['username']);
    $T = ['pts' => 0, 'rm' => 0, 'sale' => 0, 'rp' => 0, 'acc' => 0, 'acc_rm' => 0.0, 'hg' => 0, 'hg_rm' => 0, 'opay' => 0];
    foreach ($days as $d) {
        $T['pts'] += $d['pts']; $T['rm'] += $d['rm']; $T['sale'] += $d['sale_sen']; $T['rp'] += $d['rp'];
        $T['acc'] += $d['acc_pts']; $T['acc_rm'] += $d['acc_rm']; $T['hg'] += $d['hydro_pcs']; $T['hg_rm'] += $d['hydro_rm']; $T['opay'] += $d['opay_sen'];
    }
    $mq = static fn (string $m): string => 'staff.php?' . http_build_query(['view' => 'pointdetail', 'u' => (string) $p['username'], 'm' => $m]);
    $prev = date('Y-m', strtotime($ym . '-01 -1 month')); $next = date('Y-m', strtotime($ym . '-01 +1 month'));
    $rm = static fn (int $sen): string => 'RM ' . number_format($sen / 100, 2);
    $h = '<p><a class="fm-back" href="staff.php?view=point&amp;m=' . fe($ym) . '">&larr; Point staf</a></p>'
        . '<div class="fm-section-head"><div><h2>' . fe($name) . ' <span class="fm-staff-lvl">' . fe(FmStaffPoints::LEVELS[$level] ?? '') . '</span></h2><p class="muted small">' . fe((string) ($p['branch_name'] ?? '')) . '</p></div>'
        . '<a class="btn ghost" href="staff.php?u=' . rawurlencode((string) $p['username']) . '">Buka profil</a></div>'
        . '<div class="fm-staff-month"><a class="fm-pg-i" href="' . fe($mq($prev)) . '" aria-label="Bulan sebelum">&laquo;</a><strong>' . fe(date('m/Y', strtotime($ym . '-01'))) . '</strong>'
        . ($ym < date('Y-m') ? '<a class="fm-pg-i" href="' . fe($mq($next)) . '" aria-label="Bulan seterusnya">&raquo;</a>' : '<span class="fm-pg-i fm-off">&raquo;</span>')
        . '<span class="muted small">Servis ikut tiket Invois dibayar (tarikh bayaran) dan jualan Opay staf ini.</span></div>';
    $zero = ['pts' => 0, 'rm' => 0, 'sp' => 0, 'wp' => 0, 'rp' => 0, 'sale_sen' => 0, 'acc_pts' => 0, 'acc_rm' => 0.0, 'hydro_pcs' => 0, 'hydro_rm' => 0, 'opay_n' => 0, 'opay_sen' => 0, 'done' => 0, 'neg' => 0];
    $last = (int) date('t', strtotime($ym . '-01'));
    $h .= '<div class="fm-pm-grid">';
    for ($i = 1; $i <= $last; $i++) {
        $key = sprintf('%s-%02d', $ym, $i);
        $d = ($days[$key] ?? []) + $zero;
        $on = $d['done'] > 0 || $d['neg'] > 0 || $d['opay_n'] > 0;
        $dl = 'staff.php?' . http_build_query(['view' => 'pointday', 'u' => (string) $p['username'], 'd' => $key]);
        $h .= '<article class="fm-pm-cell fm-pm-link' . ($on ? '' : ' is-empty') . '"><h4><a href="' . fe($dl) . '">Hari ' . $i . '</a></h4><div class="fm-pm-body">'
            . '<b class="fm-pm-sec">SERVIS</b>'
            . '<p><span>Point jualan</span><i>' . $d['sp'] . ' pt</i></p><p><span>Point waranti</span><i>' . $d['wp'] . ' pt</i></p>'
            . ($d['rp'] !== 0 ? '<p><span>Point return</span><i>' . $d['rp'] . ' pt</i></p>' : '')
            . '<p><span>Kom. servis</span><i>RM ' . number_format($d['rm'], 0) . '</i></p>'
            . '<b class="fm-pm-sec">OPAY</b>'
            . '<p><span>Point Opay</span><i>' . $d['acc_pts'] . ' pt</i></p><p><span>Kom. Opay</span><i>RM ' . rtrim(rtrim(number_format($d['acc_rm'], 2), '0'), '.') . '</i></p>'
            . '<p><span>Hydrogel</span><i>' . $d['hydro_pcs'] . ' pcs</i></p><p><span>Kom. hydrogel</span><i>RM ' . $d['hydro_rm'] . '</i></p></div></article>';
    }
    $h .= '</div><div class="fm-pm-tot">'
        . '<article class="fm-pm-cell"><h4>Total Servis</h4><div class="fm-pm-body"><p><span>Point servis</span><i>' . $T['pts'] . ' pt</i></p><p><span>Jualan servis</span><i>' . fe($rm($T['sale'])) . '</i></p><p><span>Komisen servis</span><i>RM ' . number_format($T['rm'], 2) . '</i></p>'
            . ($imb === [] ? '' : '<p class="fm-pm-imb' . ($imb['hit'] ? ' is-hit' : '') . '"><span>Imbuhan sasaran' . ($imb['target'] > 0 ? ' <small>(' . (int) $imb['pts'] . ' / ' . (int) $imb['target'] . ' pt)</small>' : ' <small>(belum ditetapkan)</small>') . '</span><i>RM ' . number_format($imb['rm'], 2) . '</i></p>')
            . '</div></article>'
        . '<article class="fm-pm-cell"><h4>Total Opay</h4><div class="fm-pm-body"><p><span>Jualan Opay</span><i>' . fe($rm($T['opay'])) . '</i></p><p><span>Point Opay</span><i>' . $T['acc'] . ' pt</i></p><p><span>Komisen aksesori</span><i>RM ' . number_format($T['acc_rm'], 2) . '</i></p><p><span>Hydrogel</span><i>' . $T['hg'] . ' pcs</i></p><p><span>Komisen hydrogel</span><i>RM ' . $T['hg_rm'] . '</i></p></div></article>'
        . '<article class="fm-pm-cell"><h4>Total Return</h4><div class="fm-pm-body"><p><span>Point tambahan (refund)</span><i>' . $T['rp'] . ' pt</i></p></div></article></div>';
    return $h;
}

/** V2.123 Butiran satu hari: ringkasan + tiket dibayar + jualan Opay (layout B). */
function st_pointday(array $p, string $date, array $day, array $dd): string {
    $name = (string) ($p['full_name'] ?? $p['username']);
    $ym = substr($date, 0, 7);
    $q = static fn (string $d, int $pg = 1): string => 'staff.php?' . http_build_query(array_filter(['view' => 'pointday', 'u' => (string) $p['username'], 'd' => $d, 'pg' => $pg > 1 ? $pg : ''], static fn ($v) => $v !== ''));
    $prev = date('Y-m-d', strtotime($date . ' -1 day')); $next = date('Y-m-d', strtotime($date . ' +1 day'));
    $wd = ['Ahad', 'Isnin', 'Selasa', 'Rabu', 'Khamis', 'Jumaat', 'Sabtu'];
    $rm = static fn (int $sen): string => 'RM ' . number_format($sen / 100, 2);
    $z = ['pts' => 0, 'rm' => 0, 'sp' => 0, 'wp' => 0, 'rp' => 0, 'sale_sen' => 0, 'acc_pts' => 0, 'acc_rm' => 0.0, 'hydro_pcs' => 0, 'hydro_rm' => 0, 'opay_n' => 0, 'opay_sen' => 0, 'done' => 0];
    $d = $day + $z;
    $h = '<p><a class="fm-back" href="staff.php?view=pointdetail&amp;u=' . rawurlencode((string) $p['username']) . '&amp;m=' . fe($ym) . '">&larr; Point sebulan</a></p>'
        . '<div class="fm-section-head"><div><h2>' . fe($name) . ' · ' . (int) date('j', strtotime($date)) . ' ' . fe(date('M Y', strtotime($date))) . ' <span class="muted small">' . fe($wd[(int) date('w', strtotime($date))]) . '</span></h2><p class="muted small">' . fe((string) ($p['branch_name'] ?? '')) . '</p></div>'
        . '<div class="fm-pm-daynav"><a class="fm-pg-i" href="' . fe($q($prev)) . '" aria-label="Hari sebelum">&laquo;</a>'
        . ($date < date('Y-m-d') ? '<a class="fm-pg-i" href="' . fe($q($next)) . '" aria-label="Hari seterusnya">&raquo;</a>' : '<span class="fm-pg-i fm-off">&raquo;</span>') . '</div></div>'
        . '<div class="fm-pm-kpi"><div class="fm-mini"><span>Point servis</span><b>' . $d['pts'] . '</b></div><div class="fm-mini"><span>Komisen servis</span><b>RM ' . number_format($d['rm'], 2) . '</b></div><div class="fm-mini"><span>Jualan servis</span><b>' . fe($rm($d['sale_sen'])) . '</b></div>'
        . '<div class="fm-mini"><span>Opay · komisen</span><b>RM ' . number_format($d['acc_rm'] + $d['hydro_rm'], 2) . '</b></div></div>';
    $rows = '';
    $n = ($dd['page'] - 1) * 10;
    $dlg = '';
    foreach ($dd['tickets'] as $t) {
        $n++;
        $id = (int) $t['id'];
        $rows .= '<tr><td>' . $n . '</td><td><button type="button" class="fm-linkbtn" data-fm-dlg="fm-tk-' . $id . '">' . fe($t['no']) . '</button></td><td>' . fe($t['customer']) . '</td><td class="fm-pm-issue">' . fe($t['fault'] !== '' ? $t['fault'] : '–') . '</td><td>' . fe($t['model']) . '</td><td class="fm-pm-g">' . fe($rm($t['sale_sen'])) . '</td><td><span class="fm-pill">' . $t['pt'] . ' pt</span></td></tr>';
        $st = FmRepair::STATUSES[$t['status']] ?? $t['status'];
        $dt = static fn (string $v, string $part): string => $v === '' ? '–' : ($part === 't' ? substr($v, 11, 8) : date('d/m/Y', strtotime($v)));
        $pr = '';
        foreach ($t['parts'] as $x) {
            $wl = $x['wm'] > 0 ? (FmRepair::LINE_WARRANTY[$x['wm']] ?? $x['wm'] . ' bulan') : 'Tiada';
            $pr .= '<tr><td>' . fe($x['name']) . ($x['qty'] > 1 ? ' ×' . $x['qty'] : '') . '</td><td class="fm-pm-bc">' . fe($x['barcode'] !== '' ? $x['barcode'] : '–') . '</td><td>' . fe(number_format($x['price_sen'] / 100, 2)) . '</td><td>' . fe($wl) . '</td></tr>';
        }
        $dlg .= '<dialog class="fm-modal fm-rq-modal fm-tp-modal" id="fm-tk-' . $id . '" aria-label="Butiran tiket ' . fe($t['no']) . '"><div class="fm-section-head"><h3>TIKET ' . fe($t['no']) . '</h3><button type="button" class="ghost" data-fm-dlg-close>Tutup</button></div>'
            . '<dl class="fm-pm-dl"><dt>Masa invois</dt><dd>' . fe($dt($t['at'], 't')) . '</dd><dt>Tarikh invois</dt><dd>' . fe($dt($t['at'], 'd')) . '</dd><dt>Masa bayaran</dt><dd>' . fe($dt($t['paid_at'], 't')) . '</dd><dt>Tarikh bayaran</dt><dd>' . fe($dt($t['paid_at'], 'd')) . '</dd>'
            . '<dt>Catatan bayaran</dt><dd>' . fe($t['pnote'] !== '' ? $t['pnote'] : '–') . '</dd><dt>Status</dt><dd>' . fe($st) . '</dd><dt>Kerosakan</dt><dd class="fm-pm-wide">' . fe($t['fault'] !== '' ? $t['fault'] : '–') . '</dd><dt>Catatan invois</dt><dd>' . fe($t['cnote'] !== '' ? $t['cnote'] : '–') . '</dd>'
            . '<dt>Pelanggan</dt><dd>' . fe($t['customer']) . '</dd><dt>Telefon</dt><dd>' . fe($t['phone']) . '</dd><dt>Model</dt><dd>' . fe(trim($t['brand'] . ' ' . $t['model'])) . '</dd></dl>'
            . ($pr !== '' ? '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Item</th><th>Barcode</th><th>Harga (RM)</th><th>Waranti</th></tr></thead><tbody>' . $pr . '</tbody></table></div>' : '<p class="muted">Tiada part ditukar pada tiket ini.</p>')
            . ($t['labour_sen'] > 0 ? '<p class="small">Upah: ' . fe($rm($t['labour_sen'])) . ' · Jualan: ' . fe($rm($t['sale_sen'])) . '</p>' : '') . '</dialog>';
    }
    $h .= '<section class="panel fm-card fm-pm-panel"><h3>Tiket dibayar (' . $dd['total'] . ')</h3>' . ($rows !== ''
        ? '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>No</th><th>Tiket</th><th>Pelanggan</th><th>Kerosakan</th><th>Model</th><th>Jualan</th><th>Point</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
        : '<p class="muted">Tiada tiket dibayar hari ini.</p>') . $dlg;
    if ($dd['pages'] > 1) {
        $h .= '<nav class="fm-pager" aria-label="Halaman">';
        for ($i = 1; $i <= $dd['pages']; $i++) { $h .= '<a class="fm-pg-i' . ($i === $dd['page'] ? ' is-on' : '') . '" href="' . fe($q($date, $i)) . '">' . $i . '</a> '; }
        $h .= '</nav>';
    }
    $h .= '</section>';
    $orows = '';
    $i = 0;
    foreach ($dd['opay'] as $o) {
        $i++;
        $orows .= '<tr><td>' . $i . '</td><td>' . fe($o['no']) . '</td><td>' . fe($o['customer'] !== '' ? $o['customer'] : '–') . '</td><td>' . fe($o['item']) . ($o['qty'] > 1 ? ' ×' . $o['qty'] : '') . ($o['kind'] !== '' ? ' <span class="fm-pill">' . fe($o['kind']) . '</span>' : '') . '</td><td class="fm-pm-g">' . fe($rm($o['sen'])) . '</td><td>' . ($o['pts'] > 0 ? $o['pts'] . ' pt' : '–') . '</td><td>' . ($o['komisen'] > 0 ? 'RM ' . number_format($o['komisen'], 2) : '–') . '</td></tr>';
    }
    $h .= '<section class="panel fm-card fm-pm-panel"><h3>Jualan Opay (' . count($dd['opay']) . ' item)</h3>' . ($orows !== ''
        ? '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>No</th><th>Invois</th><th>Pelanggan</th><th>Item</th><th>Jualan</th><th>Point</th><th>Komisen</th></tr></thead><tbody>' . $orows . '</tbody></table></div>'
          . '<p class="muted small">Aksesori ' . $d['acc_pts'] . ' pt · RM ' . number_format($d['acc_rm'], 2) . ' &nbsp;|&nbsp; Hydrogel ' . $d['hydro_pcs'] . ' pcs · RM ' . $d['hydro_rm'] . ' (RM1 bagi setiap RM10)</p>'
        : '<p class="muted">Tiada jualan Opay hari ini.</p>') . '</section>';
    return $h;
}

function st_new(array $branches, array $old = [], array $errors = []): string {
    $pos = $GLOBALS['st_pos'];
    return '<p><a class="fm-back" href="staff.php">&larr; Senarai staf</a></p><h2>Staf baru</h2>' . ($errors ? '<p class="error" role="alert">Sila betulkan ralat di bawah.</p>' : '')
        . '<form class="panel fm-card" method="post" action="staff.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="do" value="create">'
        . '<h3>Maklumat asas</h3><div class="fm-form-grid">'
        . st_in('Nama pertama', 'first_name', $old, $errors, 'text', 'required maxlength="60" autocomplete="off"') . st_in('Nama akhir', 'last_name', $old, $errors, 'text', 'maxlength="60" autocomplete="off"') . st_in('No. IC', 'ic', $old, $errors, 'text', 'maxlength="14" placeholder="950101-03-5521"')
        . st_in('No. telefon', 'phone', $old, $errors, 'tel', 'maxlength="20"')
        . '<label>Cawangan' . st_sel('branch_id', st_branch_opts($branches), (string) ($old['branch_id'] ?? ''), 'Pilih cawangan', 'required') . st_err($errors, 'branch_id') . '</label>'
        . '<label>Jawatan' . st_sel('position', $pos, (string) ($old['position'] ?? 'technician')) . st_err($errors, 'position') . '</label>'
        . st_in('Tarikh mula', 'start_date', $old, $errors, 'date') . '</div>'
        . '<h3>Akaun login</h3><div class="fm-form-grid">'
        . '<label>Peranan' . st_sel('role', FmStaffProfiles::ROLES, (string) ($old['role'] ?? 'staff')) . st_err($errors, 'role') . '</label>'
        . st_in('ID login', 'username', $old, $errors, 'text', 'required minlength="3" maxlength="64" autocomplete="off" autocapitalize="none" spellcheck="false"')
        . '<label>Kata laluan<input type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password">' . st_err($errors, 'password') . '</label>'
        . '<label>Sahkan kata laluan<input type="password" name="confirm" required minlength="8" maxlength="72" autocomplete="new-password"></label></div>'
        . '<p class="muted small">Kata laluan staf minimum 8 aksara; Management minimum 12. Maklumat lain (bank, pendidikan, alamat) boleh diisi kemudian dalam profil. Testing: jangan masukkan data pekerja sebenar.</p>'
        . '<button type="submit" class="fm-big-btn">Simpan staf</button></form>';
}

function st_counter(array $branches, array $old = [], array $errors = []): string {
    return '<p><a class="fm-back" href="staff.php">&larr; Senarai staf</a></p><h2>Akaun kaunter cawangan</h2>' . ($errors ? '<p class="error" role="alert">Sila betulkan ralat di bawah.</p>' : '')
        . '<form class="panel fm-card" method="post" action="staff.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="do" value="counter">'
        . '<p class="muted small">Satu akaun login kongsi untuk frontdesk cawangan (terima tiket, Opay, bayaran). Terikat satu cawangan sahaja; tidak perlu IC atau jawatan.</p><div class="fm-form-grid">'
        . '<label>Cawangan' . st_sel('branch_id', st_branch_opts($branches), (string) ($old['branch_id'] ?? ''), 'Pilih cawangan', 'required') . st_err($errors, 'branch_id') . '</label>'
        . '<label>Peranan' . st_sel('role', ['staff' => 'Staf (frontdesk)', 'admin' => 'Management'], (string) ($old['role'] ?? 'staff')) . st_err($errors, 'role') . '</label>'
        . st_in('ID login', 'username', $old, $errors, 'text', 'required minlength="3" maxlength="64" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="cth. kaunter.cheras"')
        . '<label>Kata laluan<input type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password">' . st_err($errors, 'password') . '</label>'
        . '<label>Sahkan kata laluan<input type="password" name="confirm" required minlength="8" maxlength="72" autocomplete="new-password"></label></div>'
        . '<p class="muted small">Kata laluan staf minimum 8 aksara; Management minimum 12. Akaun kongsi: kata laluan boleh ditukar semula oleh owner di profil.</p>'
        . '<button type="submit" class="fm-big-btn">Cipta akaun kaunter</button></form>';
}

/** Nilai semasa profil untuk borang. */
function st_vals(array $p): array {
    return [
        'first_name' => $p['first_name'] ?? FmStaffProfiles::splitFull($p['full_name'] ?? '')[0], 'last_name' => $p['last_name'] ?? FmStaffProfiles::splitFull($p['full_name'] ?? '')[1], 'ic' => $p['ic'] ?? '', 'dob' => $p['dob'] ?? '', 'gender' => $p['gender'] ?? '', 'marital' => $p['marital'] ?? '', 'nationality' => $p['nationality'] ?? '',
        'position' => $p['position'] ?? '', 'employment_type' => $p['employment_type'] ?? '', 'start_date' => $p['start_date'] ?? '', 'appointed_date' => $p['appointed_date'] ?? '',
        'postcode' => $p['postcode'] ?? '', 'state' => $p['state'] ?? '',
        'allowance' => st_rm(isset($p['allowance_sen']) ? (int) $p['allowance_sen'] : null), 'attendance_allowance' => st_rm(isset($p['attendance_allowance_sen']) ? (int) $p['attendance_allowance_sen'] : null),
        'birth_place' => $p['birth_place'] ?? '', 'religion' => $p['religion'] ?? '', 'race' => $p['race'] ?? '', 'children' => (string) ($p['children'] ?? ''), 'dependants' => (string) ($p['dependants'] ?? ''), 'mail_address' => $p['mail_address'] ?? '', 'emergency_relation' => $p['emergency_relation'] ?? '', 'tax_no' => $p['tax_no'] ?? '', 'eis_no' => $p['eis_no'] ?? '',
        'phone' => $p['phone'] ?? '', 'email' => $p['email'] ?? '', 'address' => $p['address'] ?? '', 'emergency_name' => $p['emergency_name'] ?? '', 'emergency_phone' => $p['emergency_phone'] ?? '',
        'bank_name' => $p['bank_name'] ?? '', 'bank_acc' => $p['bank_acc'] ?? '', 'salary' => $p['salary_sen'] !== null ? number_format((int) $p['salary_sen'] / 100, 2, '.', '') : '',
        'commission' => $p['commission_bp'] !== null ? rtrim(rtrim(number_format((int) $p['commission_bp'] / 100, 2, '.', ''), '0'), '.') : '', 'epf_no' => $p['epf_no'] ?? '', 'socso_no' => $p['socso_no'] ?? '',
        'edu_level' => $p['edu_level'] ?? '', 'edu_institution' => $p['edu_institution'] ?? '', 'edu_field' => $p['edu_field'] ?? '', 'edu_year' => (string) ($p['edu_year'] ?? ''),
    ];
}

/** Pengalaman kerja, Kronologi, Disiplin: jadual + pop-up Tambah / Padam (owner). */
function st_hr_cards(array $p, array $hr, array $err = []): string {
    $u = (string) $p['username'];
    $csrf = '<input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="username" value="' . fe($u) . '">';
    $close = '<button type="button" class="ghost" data-fm-close>Batal</button>';
    $d = static fn (?string $x): string => ($x === null || $x === '') ? '-' : fe(date('d/m/Y', strtotime($x)));
    $t = static fn (?string $x): string => ($x === null || $x === '') ? '<span class="muted">-</span>' : fe($x);
    $in = static fn (string $l, string $n, string $type = 'text', string $a = '') => '<label>' . fe($l) . '<input type="' . $type . '" name="' . $n . '" ' . $a . '></label>';
    $dlgs = '';
    $sec = static function (string $title, string $type, array $heads, array $rows, string $addBody, string $addTitle) use ($csrf, $close, &$dlgs): string {
        $addId = 'hr-add-' . $type;
        $dlgs .= st_att_dlg($addId, $addTitle, '<form method="post" action="staff.php">' . $csrf . '<input type="hidden" name="do" value="hr_add"><input type="hidden" name="type" value="' . $type . '">' . $addBody . '<div class="fm-btn-row"><button type="submit">Simpan</button>' . $close . '</div></form>');
        $th = ''; foreach ($heads as $h) $th .= '<th>' . fe($h) . '</th>';
        $tb = '';
        foreach ($rows as $r) {
            $did = 'hr-del-' . $type . '-' . (int) $r['id'];
            $dlgs .= st_att_dlg($did, 'Padam rekod?', '<form method="post" action="staff.php">' . $csrf . '<input type="hidden" name="do" value="hr_del"><input type="hidden" name="type" value="' . $type . '"><input type="hidden" name="id" value="' . (int) $r['id'] . '"><p class="error">Rekod ini akan dipadam kekal.</p><div class="fm-btn-row"><button type="submit">Padam</button>' . $close . '</div></form>');
            $tb .= '<tr>' . $r['cells'] . '<td class="fm-pv-act-c">' . st_att_icon($did, 'del', 'Padam') . '</td></tr>';
        }
        return '<section class="panel fm-card fm-pv-card"><h3>' . fe($title) . '<button type="button" class="fm-pv-add" data-fm-open="' . $addId . '">+ Tambah</button></h3>'
            . ($rows ? '<div class="fm-table-wrap"><table class="fm-pv-tbl"><thead><tr>' . $th . '<th></th></tr></thead><tbody>' . $tb . '</tbody></table></div>' : '<p class="muted small">Tiada rekod.</p>') . '</section>';
    };
    $exp = []; foreach ($hr['exp'] ?? [] as $r) $exp[] = ['id' => $r['id'], 'cells' => '<td>' . fe((string) $r['company']) . '</td><td>' . $d($r['start_date']) . '</td><td>' . $d($r['end_date']) . '</td><td>' . $t($r['position']) . '</td><td>' . ($r['salary_sen'] === null ? '-' : 'RM ' . number_format((int) $r['salary_sen'] / 100, 2)) . '</td><td>' . $t($r['reason']) . '</td>'];
    $tl = []; foreach ($hr['tl'] ?? [] as $r) $tl[] = ['id' => $r['id'], 'cells' => '<td>' . $d($r['event_date']) . '</td><td>' . fe((string) $r['kind']) . '</td><td>' . $t($r['from_val']) . '</td><td>' . $t($r['to_val']) . '</td><td>' . $t($r['reason']) . '</td>'];
    $cs = []; foreach ($hr['case'] ?? [] as $r) $cs[] = ['id' => $r['id'], 'cells' => '<td>' . $d(substr((string) $r['created_at'], 0, 10)) . '</td><td>' . fe((string) $r['action']) . '</td><td>' . $d($r['due_date']) . '</td><td>' . $t($r['detail']) . '</td>'];
    $opts = static function (array $o): string { $x = '<option value="">-</option>'; foreach ($o as $v) $x .= '<option>' . fe($v) . '</option>'; return $x; };
    $h = $sec('Pengalaman kerja', 'exp', ['Syarikat', 'Mula', 'Berhenti', 'Jawatan', 'Gaji', 'Sebab'], $exp,
        $in('Nama syarikat', 'company', 'text', 'required maxlength="120"') . '<div class="fm-pv-two">' . $in('Mula', 'start_date', 'date') . $in('Berhenti', 'end_date', 'date') . '</div>' . $in('Jawatan', 'position', 'text', 'maxlength="80"') . $in('Gaji (RM)', 'salary', 'text', 'inputmode="decimal"') . $in('Sebab berhenti', 'reason', 'text', 'maxlength="255"'), 'Tambah pengalaman kerja');
    $h .= $sec('Kronologi', 'tl', ['Tarikh', 'Jenis', 'Dari', 'Kepada', 'Sebab'], $tl,
        $in('Tarikh', 'event_date', 'date', 'required') . '<label>Jenis<select name="kind" required>' . $opts(FmStaffHr::TL_KINDS) . '</select></label><div class="fm-pv-two">' . $in('Dari', 'from_val', 'text', 'maxlength="120"') . $in('Kepada', 'to_val', 'text', 'maxlength="120"') . '</div>' . $in('Sebab', 'reason', 'text', 'maxlength="255"'), 'Tambah kronologi');
    $h .= $sec('Disiplin & penambahbaikan', 'case', ['Tarikh', 'Tindakan', 'Akhir jawapan', 'Butiran'], $cs,
        '<label>Tindakan<select name="action" required>' . $opts(FmStaffHr::ACTIONS) . '</select></label>' . $in('Tarikh akhir jawapan', 'due_date', 'date') . '<label>Butiran / alasan dan bukti berkaitan<textarea name="detail" rows="4" required maxlength="1000"></textarea></label><p class="muted small">Tiada tindakan gaji automatik.</p>', 'Terbitkan catatan');
    return $h . $dlgs;
}

/** Surat HR digital: senarai, pop-up Sediakan / Edit draf / Terbit, cetak (owner). */
function st_letters_card(array $p, array $letters): string {
    $u = (string) $p['username'];
    $csrf = '<input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="username" value="' . fe($u) . '">';
    $close = '<button type="button" class="ghost" data-fm-close>Batal</button>';
    $kinds = '<option value="">-</option>';
    foreach (FmStaffLetters::KINDS as $k => $l) $kinds .= '<option value="' . $k . '">' . fe($l) . '</option>';
    $dlgs = st_att_dlg('let-new', 'Sediakan surat', '<form method="post" action="staff.php">' . $csrf . '<input type="hidden" name="do" value="letter_make">'
        . '<label>Jenis surat<select name="kind" required>' . $kinds . '</select></label>'
        . '<div class="fm-pv-two"><label>Tarikh kuat kuasa<input type="date" name="effective_date"></label><label>Tarikh tamat / hari akhir bertugas<input type="date" name="end_date"></label></div>'
        . '<div class="fm-pv-two"><label>Gaji baharu (RM, pelarasan gaji)<input type="text" name="salary" inputmode="decimal"></label><label>Hari (jawapan / tawaran)<input type="number" name="days" min="1" max="90" placeholder="7"></label></div>'
        . '<label>Perkara / fakta (tunjuk sebab, amaran, penamatan, surat am)<textarea name="matter" rows="3" maxlength="1000"></textarea></label>'
        . '<p class="muted small">Surat dijana daripada profil staf. Medan [ISI ...] diisi sebelum terbit. Tiada AI atau perkhidmatan luar digunakan.</p>'
        . '<div class="fm-btn-row"><button type="submit">Sediakan draf</button>' . $close . '</div></form>');
    $tb = '';
    foreach ($letters as $l) {
        $id = (int) $l['id'];
        $pub = $l['status'] === 'published';
        $dlgs .= st_att_dlg('let-' . $id, ($pub ? 'Surat diterbitkan' : 'Edit draf surat'), $pub
            ? '<h4>' . fe((string) $l['subject']) . '</h4><div class="fm-pv-letter">' . fe((string) $l['body']) . '</div><div class="fm-btn-row"><a class="btn" href="' . fe('staff.php?u=' . rawurlencode($u) . '&letter=' . $id . '&print=1') . '">Cetak</a>' . $close . '</div>'
            : '<form method="post" action="staff.php">' . $csrf . '<input type="hidden" name="do" value="letter_save"><input type="hidden" name="id" value="' . $id . '">'
                . '<label>Subjek<input type="text" name="subject" required maxlength="160" value="' . fe((string) $l['subject']) . '"></label>'
                . '<label>Kandungan surat<textarea name="body" rows="16" required class="fm-pv-letter-ta">' . fe((string) $l['body']) . '</textarea></label>'
                . '<div class="fm-btn-row"><button type="submit" name="publish" value="0" class="ghost">Simpan draf</button><button type="submit" name="publish" value="1">Terbitkan</button>' . $close . '</div></form>');
        $dlgs .= st_att_dlg('let-del-' . $id, 'Padam surat?', '<form method="post" action="staff.php">' . $csrf . '<input type="hidden" name="do" value="letter_del"><input type="hidden" name="id" value="' . $id . '"><p class="error">Surat ini akan dipadam kekal.</p><div class="fm-btn-row"><button type="submit">Padam</button>' . $close . '</div></form>');
        $tb .= '<tr><td>' . fe(date('d/m/Y', strtotime((string) $l['created_at']))) . '</td><td>' . fe((string) $l['subject']) . '</td><td>' . ($pub ? '<span class="fm-pill fm-ok">Terbit</span>' : '<span class="fm-pill fm-warn">Draf</span>') . '</td><td class="fm-pv-act-c">'
            . st_att_icon('let-' . $id, 'edit', $pub ? 'Lihat' : 'Edit draf') . st_att_icon('let-del-' . $id, 'del', 'Padam') . '</td></tr>';
    }
    return '<section class="panel fm-card fm-pv-card"><h3>Surat HR digital<button type="button" class="fm-pv-add" data-fm-open="let-new">+ Sediakan surat</button></h3>'
        . ($letters ? '<div class="fm-table-wrap"><table class="fm-pv-tbl"><thead><tr><th>Tarikh</th><th>Subjek</th><th>Status</th><th></th></tr></thead><tbody>' . $tb . '</tbody></table></div>' : '<p class="muted small">Tiada surat dalam rekod.</p>')
        . '</section>' . $dlgs;
}

/** Cetak surat HR (halaman bersih). */
function st_letter_print(array $p, array $l): never {
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><title><?=e((string) $l['subject'])?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.362-menu-hitam-kuning"></head><body class="fm-rec-body">
<p class="fm-rec-bar"><a class="fm-back" href="staff.php?u=<?=e(rawurlencode((string) $p['username']))?>">&larr; Kembali ke profil</a><span class="muted small">Tekan Ctrl+P untuk cetak atau simpan PDF.</span></p>
<main class="fm-rec"><div class="fm-rec-head"><div class="brand">FIX <b>MOBILE</b><small>SURAT RASMI</small></div></div><div class="fm-pv-letter fm-pv-letter-print"><?=e((string) $l['body'])?></div></main></body></html><?php
    exit;
}

function st_service(?string $start): string {
    if ($start === null || $start === '' || strtotime($start) === false) return '-';
    $d = (new DateTimeImmutable($start))->diff(new DateTimeImmutable('today'));
    if ($d->invert) return '-';
    return ($d->y > 0 ? $d->y . ' thn ' : '') . $d->m . ' bln';
}

/** Paparan lihat profil (V2.230): header + 2 lajur, setiap bahagian ada pautan Edit ke borang sedia ada. */
function st_overview(array $p, bool $owner, string $notice = '', bool $edit = false, array $old = [], array $errors = [], array $hr = [], array $hrErr = [], array $letters = []): string {
    $u = (string) $p['username'];
    $base = 'staff.php?u=' . rawurlencode($u);
    $counter = ($p['branch_name'] ?? '') !== '' && ($p['full_name'] ?? '') === 'Kaunter ' . $p['branch_name'];
    $v = $edit ? ($old ?: st_vals($p)) : [];
    $inp = static fn (string $n, string $type = 'text', string $attrs = ''): string => '<input class="fm-pv-in" type="' . $type . '" name="' . fe($n) . '" value="' . fe((string) ($v[$n] ?? '')) . '" ' . $attrs . '>' . st_err($errors, $n);
    $sl = static fn (string $n, array $o): string => st_sel($n, $o, (string) ($v[$n] ?? ''), '-', 'class="fm-pv-in"') . st_err($errors, $n);
    $ta = static fn (string $n, string $attrs = ''): string => '<textarea class="fm-pv-in" name="' . fe($n) . '" rows="2" ' . $attrs . '>' . fe((string) ($v[$n] ?? '')) . '</textarea>' . st_err($errors, $n);
    $val = static fn ($x): string => ($x === null || $x === '') ? '<span class="muted">-</span>' : fe((string) $x);
    // $x = teks paparan; $ctl = kawalan borang (digunakan dalam mod edit)
    // Mod lihat: baris label kiri / nilai tebal kanan (sama seperti kad Pekerjaan). Mod edit: label di atas medan.
    $f = static fn (string $l, $x, ?string $ctl = null): string => $edit && $ctl !== null
        ? '<div class="fm-pv-row is-edit"><label class="fm-pv-l">' . fe($l) . '</label>' . $ctl . '</div>'
        : '<div class="fm-pv-row"><span>' . fe($l) . '</span><strong>' . $val($x) . '</strong></div>';
    $row = static fn (string $l, $x, ?string $ctl = null): string => '<div class="fm-pv-row' . ($edit && $ctl !== null ? ' is-edit' : '') . '"><span>' . fe($l) . '</span>' . ($edit && $ctl !== null ? $ctl : '<strong>' . $val($x) . '</strong>') . '</div>';
    $card = static fn (string $t, string $sec, string $body, bool $link = true): string => '<section class="panel fm-card fm-pv-card"><h3>' . fe($t)
        . ($link && (!$edit || $sec === 'access') ? '<a class="fm-pv-edit" href="' . fe($base . ($sec === 'access' ? '&section=access' : '&edit=1')) . '">&#9998; Edit</a>' : '') . '</h3>' . $body . '</section>';
    $opt = static fn (array $o, $k) => $k === null || $k === '' ? null : ($o[$k] ?? $k);
    $rm = static fn ($sen) => $sen === null ? null : 'RM ' . number_format((int) $sen / 100, 2);
    $words = preg_split('/\s+/u', trim((string) ($p['full_name'] ?? $u))) ?: [];
    $ini = mb_strtoupper(mb_substr($words[0] ?? '?', 0, 1) . (count($words) > 1 ? mb_substr(end($words), 0, 1) : ''));
    $posName = $GLOBALS['st_pos_all'][$p['position'] ?? ''] ?? FmStaffProfiles::ROLES[$p['role']];
    $xNames = array_values(array_filter(array_map(static fn ($c) => $GLOBALS['st_pos_all'][$c] ?? null, $p['extra_positions'] ?? [])));
    $posAll = implode(' + ', array_merge([$posName], $xNames));
    $age = FmStaffProfiles::age($p['dob'] ?? null, $p['ic'] ?? null);
    $loc = trim(implode(', ', array_filter([(string) ($p['address'] ?? ''), trim((string) ($p['postcode'] ?? '') . ' ' . (string) ($p['state'] ?? ''))])));
    $acc = (string) ($p['bank_acc'] ?? '');
    $accShow = $acc === '' ? null : ($owner ? $acc : '•••• ' . substr($acc, -4));
    $act = $edit
        ? '<a class="btn ghost" href="' . fe($base) . '">Batal</a><button type="submit" class="fm-pv-save">Simpan</button>'
        : '<a class="btn ghost" href="' . fe($base . '&print=1') . '">Cetak rekod</a><a class="btn" href="' . fe($base . '&edit=1') . '">&#9998; Edit profil</a>';
    $h = '<p><a class="fm-back" href="staff.php">&larr; Senarai staf</a></p>'
        . ($edit ? '<form method="post" action="staff.php" class="fm-pv-form"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="username" value="' . fe($u) . '"><input type="hidden" name="do" value="profile_all">' : '')
        . '<header class="panel fm-card fm-pv-head"><div class="fm-pv-top"><div class="fm-pv-av">' . fe($ini) . '</div>'
        . '<div class="fm-pv-id"><h2>' . fe($p['full_name'] ?? $u) . ' ' . ((int) $p['active'] === 1 ? '<span class="fm-pill fm-ok">Aktif</span>' : '<span class="fm-pill fm-bad">' . ((int) $p['active'] === 2 ? 'Dipadam' : 'Disekat') . '</span>') . '</h2>'
        . '<p class="muted small">' . ($edit ? 'Mod edit. Tekan Simpan untuk simpan semua perubahan.' : fe($posAll . ' · ' . ($p['branch_name'] ?? 'Tiada cawangan') . (($p['start_date'] ?? '') !== '' ? ' · Sertai ' . $p['start_date'] : ''))) . '</p>' . ($edit ? '' : '<div class="fm-pv-chips">{{CHIPS}}</div>') . '</div>'
        . '{{STATS}}<div class="fm-pv-act">' . $act . '</div></div>' . ($edit ? '<div class="fm-pv-hc">{{HC}}</div>' : '') . '</header>'
        . ($notice !== '' ? '<p class="fm-notice" role="status">' . fe($notice) . '</p>' : '')
        . ($edit && $errors ? '<p class="error" role="alert">Sila betulkan ralat yang ditanda.</p>' : '');
    $contactBody = ($counter
        ? $row('Telefon', $p['branch_phone'] ?? null) . $row('Alamat', $p['branch_address'] ?? null)
        : $row('Telefon', $p['phone'] ?? null, $inp('phone', 'tel', 'maxlength="20"')) . $row('E-mel', $p['email'] ?? null, $inp('email', 'email', 'maxlength="120"'))
            . ($edit ? '<div class="fm-pv-stack"><label class="fm-pv-l">Alamat</label>' . $ta('address', 'maxlength="255"') . '</div><div class="fm-pv-two"><div><label class="fm-pv-l">Poskod</label>' . $inp('postcode', 'text', 'maxlength="5" inputmode="numeric"') . '</div><div><label class="fm-pv-l">Negeri</label>' . $sl('state', array_combine(FmStaffProfiles::STATES, FmStaffProfiles::STATES)) . '</div></div>' : $row('Alamat', $loc))
            . ($edit ? '<div class="fm-pv-stack"><label class="fm-pv-l">Alamat surat-menyurat</label>' . $ta('mail_address', 'maxlength="255"') . '</div>' : (($p['mail_address'] ?? '') !== '' ? $row('Alamat surat', $p['mail_address']) : ''))
            . $row('Waris', trim((string) ($p['emergency_name'] ?? '') . (($p['emergency_relation'] ?? '') !== '' ? ' (' . $p['emergency_relation'] . ')' : '') . ' ' . (string) ($p['emergency_phone'] ?? '')), $inp('emergency_name', 'text', 'maxlength="120" placeholder="Nama waris"') . $inp('emergency_relation', 'text', 'maxlength="40" placeholder="Hubungan (cth. isteri)"') . $inp('emergency_phone', 'tel', 'maxlength="20" placeholder="Telefon waris"')));
    $chip = static fn (string $l, string $x): string => trim($x) === '' ? '' : '<span class="fm-pv-chip"><b>' . fe($l) . '</b>' . fe($x) . '</span>';
    $chips = $counter
        ? $chip('TEL', (string) ($p['branch_phone'] ?? '')) . $chip('ALAMAT', (string) ($p['branch_address'] ?? ''))
        : $chip('TEL', (string) ($p['phone'] ?? '')) . $chip('E-MEL', (string) ($p['email'] ?? '')) . $chip('ALAMAT', $loc) . $chip('SURAT', (string) ($p['mail_address'] ?? ''))
            . $chip('WARIS', trim((string) ($p['emergency_name'] ?? '') . (($p['emergency_relation'] ?? '') !== '' ? ' (' . $p['emergency_relation'] . ')' : '') . ' ' . (string) ($p['emergency_phone'] ?? '')));
    $hstats = '';
    if (!$counter) {
        $hstats = '<div class="fm-pv-stats fm-pv-hstats">'
            . '<div class="fm-pv-stat" title="Tiket repair bulan ini"><span class="fm-pv-l">Bulan ini</span><strong>' . (int) $p['tickets_month'] . '</strong></div>'
            . '<div class="fm-pv-stat" title="Tiket aktif"><span class="fm-pv-l">Aktif</span><strong>' . (int) $p['tickets_active'] . '</strong></div>'
            . '<div class="fm-pv-stat" title="Tempoh berkhidmat"><span class="fm-pv-l">Berkhidmat</span><strong>' . fe(st_service($p['start_date'] ?? null)) . '</strong></div></div>';
    }
    $main = $card('Maklumat peribadi', 'personal', '<div class="fm-pv-grid">'
        . ($edit ? $f('Nama pertama', null, $inp('first_name', 'text', 'required maxlength="60"')) . $f('Nama akhir', null, $inp('last_name', 'text', 'maxlength="60"')) : $f('Nama penuh', $p['full_name'] ?? null))
        . $f('No. IC', $p['ic'] ?? null, $inp('ic', 'text', 'maxlength="14"')) . $f('Tarikh lahir', $p['dob'] ?? null, $inp('dob', 'date'))
        . $f('Umur', $age === null ? null : $age . ' tahun') . $f('Jantina', $opt(FmStaffProfiles::GENDERS, $p['gender'] ?? null), $sl('gender', FmStaffProfiles::GENDERS))
        . $f('Status perkahwinan', $opt(FmStaffProfiles::MARITAL, $p['marital'] ?? null), $sl('marital', FmStaffProfiles::MARITAL))
        . $f('Warganegara', $p['nationality'] ?? null, $inp('nationality', 'text', 'maxlength="40"'))
        . $f('Tempat lahir', $p['birth_place'] ?? null, $inp('birth_place', 'text', 'maxlength="60"')) . $f('Agama', $p['religion'] ?? null, $inp('religion', 'text', 'maxlength="40"')) . $f('Bangsa', $p['race'] ?? null, $inp('race', 'text', 'maxlength="40"'))
        . $f('Bilangan anak', $p['children'] ?? null, $inp('children', 'number', 'min="0" max="30"')) . $f('Bilangan tanggungan', $p['dependants'] ?? null, $inp('dependants', 'number', 'min="0" max="30"')) . '</div>');
    if (!$counter) {
        $posOpts = $GLOBALS['st_pos'] + (isset($GLOBALS['st_pos_all'][$v['position'] ?? $p['position'] ?? '']) ? [($v['position'] ?? $p['position']) => $GLOBALS['st_pos_all'][$v['position'] ?? $p['position']]] : []);
        $xpBoxes = '';
        if ($edit) {
            $primary = (string) ($p['position'] ?? '');
            $xpBoxes = '<input type="hidden" name="xp_present" value="1"><div class="fm-pv-xp">';
            $opts = $GLOBALS['st_pos'] + (isset($GLOBALS['st_pos_all'][$primary]) ? [$primary => $GLOBALS['st_pos_all'][$primary]] : []);
            foreach ($opts as $code => $nm) {
                $on = $old ? (($old['xp_' . $code] ?? '') === '1') : ((string) $code === $primary || in_array((string) $code, $p['extra_positions'] ?? [], true));
                $xpBoxes .= '<label class="fm-pv-chk"><input type="checkbox" name="xp_' . fe((string) $code) . '" value="1"' . ($on ? ' checked' : '') . '> ' . fe((string) $nm) . '</label>';
            }
            $xpBoxes .= '</div>' . st_err($errors, 'position');
        }
        $wd = st_workdays((int) $p['id']);
        $md = st_monthly_days((int) $p['id'], $wd['days']);
        $wdBlock = '';
        if ($edit) {
            $wdBlock = '<div class="fm-pv-grid"><div class="fm-pv-row is-edit"><input type="hidden" name="md_present" value="1"><label class="fm-pv-l" for="fm-md">Jumlah hari bekerja sebulan</label><input class="fm-pv-in" type="number" id="fm-md" name="monthly_workdays" min="1" max="31" value="' . (int) ($old ? ($old['monthly_workdays'] ?? $md['n']) : $md['n']) . '"></div></div>';
        } else {
            $wdBlock = '<div class="fm-pv-grid fm-pv-wdv">' . $f('Jumlah hari bekerja sebulan', $md['n'] . ' hari') . '</div>';
        }
        if (!$edit) {
            require_once __DIR__ . '/../private/attendance.php';
            $shiftTxt = '-';
            try {
                $pdo2 = db();
                $sch = FmAttPro::staffSched($pdo2)[(int) $p['id']] ?? [];
                $sid = $sch['shift_id'] ?? null;
                $cyc = FmAttPro::cycle($pdo2);
                if (!empty($sch['rot_start']) && $cyc) {
                    $sid = FmAttPro::rotShiftId($cyc, (int) $sch['rot_start'], date('Y-m-d'));
                    $nx = FmAttPro::rotShiftId($cyc, (int) $sch['rot_start'], date('Y-m-d', strtotime('+7 days')));
                    $shs = FmAttPro::shifts($pdo2);
                    $nxTxt = $nx !== null && isset($shs[$nx]) ? ' · minggu depan: ' . $shs[$nx]['name'] : '';
                }
                $sh = $sid !== null ? (FmAttPro::shifts($pdo2)[$sid] ?? null) : null;
                if ($sh !== null) $shiftTxt = (string) $sh['name'] . ' (' . substr((string) $sh['start_time'], 0, 5) . '–' . substr((string) $sh['end_time'], 0, 5) . ')'; if (!empty($sch['rot_start'])) $shiftTxt = 'Bergilir · ' . $shiftTxt . ($nxTxt ?? '');
                else { $stt = FmAttPro::settings($pdo2); $shiftTxt = 'Lalai (' . substr((string) $stt['work_start'], 0, 5) . '–' . substr((string) $stt['work_end'], 0, 5) . ')'; }
            } catch (Throwable $e) {
                // jadual Kehadiran belum ada
            }
            $dmy = static fn ($x): ?string => ($x === null || $x === '') ? null : date('d/m/Y', strtotime((string) $x));
            $kv = static fn (string $l, $x): string => '<div class="fm-pv-row"><span>' . fe($l) . '</span><strong>' . $val($x) . '</strong></div>';
            $main .= $card('Pekerjaan', 'employment', '<div class="fm-pv-kv">'
                . $kv('Tarikh mula kerja', $dmy($p['start_date'] ?? null)) . $kv('Tarikh pengesahan', $dmy($p['appointed_date'] ?? null))
                . $kv('Jawatan', $posAll) . $kv('Jenis pekerjaan', $opt(FmStaffProfiles::EMPLOYMENT, $p['employment_type'] ?? null))
                . $kv('Syif', $shiftTxt) . $kv('Jumlah hari bekerja sebulan', $md['n'] . ' hari')
                . $kv('Lokasi kerja', $p['branch_name'] ?? null) . $kv('Peranan sistem', FmStaffProfiles::ROLES[$p['role']] ?? ucfirst((string) $p['role']))
                . $kv('Tempoh berkhidmat', st_service($p['start_date'] ?? null)) . '</div>');
        } else
        $main .= $card('Pekerjaan', 'employment', '<div class="fm-pv-grid">' . $f('Jawatan', $posAll, $xpBoxes) . $f('Cawangan', $p['branch_name'] ?? null) . $f('Jenis pekerjaan', $opt(FmStaffProfiles::EMPLOYMENT, $p['employment_type'] ?? null), $sl('employment_type', FmStaffProfiles::EMPLOYMENT))
            . $f('Tarikh sertai', $p['start_date'] ?? null, $inp('start_date', 'date')) . $f('Tarikh lantikan', $p['appointed_date'] ?? null, $inp('appointed_date', 'date')) . '</div>'
            . $wdBlock
            . ($edit ? '<p class="muted small">Cawangan ditukar di Akses sistem.</p>' : ''));
        if ($owner) {
            $stOwner = (bool) ($GLOBALS['st_realowner'] ?? false);
            $payLock = !$stOwner && (int) $p['id'] === (int) ($GLOBALS['st_actor_id'] ?? 0); // Management: gaji/bank sendiri hanya lihat
            $fp = $payLock ? static fn (string $l, $x, ?string $ctl = null): string => '<div class="fm-pv-row"><span>' . fe($l) . '</span><strong>' . $val($x) . '</strong></div>' : $f;
            $coSw = '';
            if ($edit && !$payLock) {
                $offNow = $old ? array_values(array_filter(['epf', 'socso', 'eis', 'lindung'], static fn ($k) => ($old['co_' . $k] ?? '') !== '1')) : (array) ($p['stat_off'] ?? []);
                $coSw = '<input type="hidden" name="co_present" value="1"><div class="fm-pv-co"><span class="fm-pv-l">Caruman berkanun dikenakan</span><div class="fm-pv-xp">';
                foreach (['epf' => 'KWSP', 'socso' => 'PERKESO', 'eis' => 'SIP', 'lindung' => 'Lindung 24 Jam'] as $k => $nm) {
                    $coSw .= '<label class="fm-pv-chk"><input type="checkbox" name="co_' . $k . '" value="1" data-fm-co' . (in_array($k, $offNow, true) ? '' : ' checked') . '> ' . $nm . '</label>';
                }
                $coSw .= '</div></div>';
            }
            $curSal = (string) ($v['salary'] ?? '');
            $salOpts = array_map('strval', st_salary_steps());
            $curNum = $curSal === '' ? '' : number_format((float) str_replace(',', '', $curSal), 2, '.', '');
            $salSel = '<select class="fm-pv-in" name="salary" id="fm-sal"><option value="">None</option>';
            $hasCur = false;
            foreach ($salOpts as $o) { $on = $curNum !== '' && (float) $curNum === (float) $o; $hasCur = $hasCur || $on; $salSel .= '<option value="' . $o . '.00"' . ($on ? ' selected' : '') . '>' . $o . '</option>'; }
            if ($curNum !== '' && !$hasCur) $salSel .= '<option value="' . fe($curNum) . '" selected>' . fe(rtrim(rtrim($curNum, '0'), '.')) . '</option>';
            $salSel .= '</select>' . ($stOwner ? st_att_icon('fm-steps', 'edit', 'Urus tangga gaji') : '');
            $salSel = '<div class="fm-pv-salw">' . $salSel . '</div>';
            $main .= $card('Bank & gaji', 'payroll', '<div class="fm-pv-grid">' . $fp('Bank', $p['bank_name'] ?? null, $inp('bank_name', 'text', 'maxlength="40"')) . $fp('No. akaun', $accShow, $inp('bank_acc', 'text', 'maxlength="24" inputmode="numeric"'))
                . $fp('Gaji pokok (RM)', $rm($p['salary_sen'] ?? null), $salSel) . $fp('Elaun (RM)', $rm($p['allowance_sen'] ?? null), $inp('allowance', 'text', 'inputmode="decimal"'))
                . $fp('Elaun kehadiran (RM)', $rm($p['attendance_allowance_sen'] ?? null), $inp('attendance_allowance', 'text', 'inputmode="decimal"'))
                . $fp('No. KWSP', $p['epf_no'] ?? null, $inp('epf_no', 'text', 'maxlength="20"')) . $fp('No. PERKESO', $p['socso_no'] ?? null, $inp('socso_no', 'text', 'maxlength="20"'))
                . $fp('No. SIP / EIS', $p['eis_no'] ?? null, $inp('eis_no', 'text', 'maxlength="20"')) . $fp('No. cukai', $p['tax_no'] ?? null, $inp('tax_no', 'text', 'maxlength="20"')) . '</div>' . $coSw . st_statutory($p, $edit && !$payLock) . st_imb($p, $edit && $stOwner, $old, $errors));
        }
        $main .= $card('Pendidikan', 'education', '<div class="fm-pv-grid">' . $f('Tahap', $opt(FmStaffProfiles::EDU, $p['edu_level'] ?? null), $sl('edu_level', FmStaffProfiles::EDU)) . $f('Institusi', $p['edu_institution'] ?? null, $inp('edu_institution', 'text', 'maxlength="120"'))
            . $f('Bidang', $p['edu_field'] ?? null, $inp('edu_field', 'text', 'maxlength="120"')) . $f('Tahun tamat', $p['edu_year'] ?? null, $inp('edu_year', 'number', 'min="1950" max="2100"')) . '</div>');
    }
    if (!$edit && !$counter && $hr) $main .= st_hr_cards($p, $hr, $hrErr) . st_letters_card($p, $letters);
    $main .= $card('Akses sistem', 'access', '<div class="fm-pv-grid"><div class="fm-pv-row"><span>ID login</span><strong>@' . fe($u) . '</strong></div><div class="fm-pv-row"><span>Peranan</span><strong>' . fe(FmStaffProfiles::ROLES[$p['role']]) . '</strong></div><div class="fm-pv-row"><span>Status akaun</span><strong>' . ((int) $p['active'] === 1 ? 'Aktif' : 'Tidak aktif') . '</strong></div></div>', (bool) ($GLOBALS['st_owner'] ?? false) && ((bool) ($GLOBALS['st_realowner'] ?? false) || ($p['role'] ?? '') === 'staff'));
    $stepDlg = '';
    if ($edit && $owner && ($GLOBALS['st_owner'] ?? false)) {
        $stepDlg = st_att_dlg('fm-steps', 'Urus tangga gaji', '<form method="post" action="staff.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="username" value="' . fe($u) . '"><input type="hidden" name="do" value="salary_steps">'
            . '<p class="muted small">Senarai pilihan Gaji pokok untuk semua staf (RM). Tambah nombor baharu atau buang yang tidak perlu; asingkan dengan koma atau baris baharu. Gaji staf yang sedia ada tidak berubah.</p>'
            . '<textarea name="steps" rows="4" class="fm-pv-in">' . fe(implode(', ', st_salary_steps())) . '</textarea><div class="fm-btn-row"><button type="submit">Simpan tangga</button><button type="button" class="ghost" data-fm-close>Batal</button></div></form>');
    }
    return strtr($h, ['{{CHIPS}}' => $chips, '{{STATS}}' => $hstats, '{{HC}}' => $contactBody]) . '<div class="fm-pv-main fm-pv-one' . ($edit ? '' : ' is-view') . '">' . $main . '</div>' . ($edit ? '</form>' : '') . $stepDlg;
}

/** Tangga gaji pokok (RM) untuk dropdown: fm_v2_settings 'salary_steps' (koma), jika tiada guna lalai. @return list<int> */
function st_salary_steps(): array {
    $def = [1200, 1300, 1350, 1500, 1550, 1600, 1700, 1800, 1900, 2000, 2300];
    try {
        $q = db()->prepare("SELECT value FROM fm_v2_settings WHERE name = 'salary_steps'");
        $q->execute();
        $v = $q->fetchColumn();
        if (is_string($v) && $v !== '') {
            $l = array_values(array_unique(array_map('intval', array_filter(explode(',', $v), 'ctype_digit'))));
            sort($l);
            if ($l) return $l;
        }
    } catch (Throwable $e) {
        // jadual tetapan belum ada: lalai
    }
    return $def;
}
/** Simpan tangga gaji daripada teks (koma / baris baharu / ruang). @return string|null ralat */
function st_salary_steps_save(string $txt): ?string {
    $l = [];
    foreach (preg_split('/[\s,;]+/', trim($txt)) ?: [] as $x) {
        if ($x === '') continue;
        if (!ctype_digit($x) || (int) $x < 100 || (int) $x > 100000) return 'Setiap tangga gaji mesti nombor bulat RM100 hingga RM100,000.';
        $l[(int) $x] = (int) $x;
    }
    if (!$l) return 'Masukkan sekurang-kurangnya satu tangga gaji.';
    if (count($l) > 60) return 'Maksimum 60 tangga gaji.';
    ksort($l);
    db()->prepare('INSERT INTO fm_v2_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')->execute(['salary_steps', implode(',', $l)]);
    return null;
}

const ST_DAYS = [1 => 'Isnin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Khamis', 5 => 'Jumaat', 6 => 'Sabtu', 0 => 'Ahad'];
/** Hari bekerja staf: jadual khas (fm_v2_att_staff) atau lalai syarikat (Kehadiran > Tetapan). @return array{days:list<int>,custom:bool} */
function st_workdays(int $uid): array {
    require_once __DIR__ . '/../private/attendance.php';
    try {
        $pdo = db();
        $own = FmAttPro::staffSched($pdo)[$uid]['work_days'] ?? [];
        if ($own) return ['days' => $own, 'custom' => true];
        return ['days' => FmAttPro::parseDays((string) (FmAttPro::settings($pdo)['work_days'] ?? '')), 'custom' => false];
    } catch (Throwable $e) {
        return ['days' => [], 'custom' => false];
    }
}
/** Hari bekerja sebulan: ikut tetapan gaji staf (fm_v2_att_pay), jika tiada dikira daripada hari seminggu (6 hari = 26). */
function st_monthly_days(int $uid, array $days): array {
    $auto = $days ? (int) round(count($days) * 52 / 12) : 26;
    try {
        $q = db()->prepare('SELECT monthly_workdays FROM fm_v2_att_pay WHERE user_id = ?');
        $q->execute([$uid]);
        $v = $q->fetchColumn();
        if ($v !== false) return ['n' => (int) $v, 'auto' => $auto, 'set' => true];
    } catch (Throwable $e) {
        // jadual belum ada
    }
    return ['n' => $auto, 'auto' => $auto, 'set' => false];
}
function st_workdays_label(array $days): string {
    if (!$days) return '-';
    $out = [];
    foreach (ST_DAYS as $n => $nm) if (in_array($n, $days, true)) $out[] = mb_substr($nm, 0, 3);
    return count($days) === 7 ? 'Setiap hari' : implode(', ', $out);
}

/** Sasaran & imbuhan point repair khas staf (tingkat 1 hingga 5). Kosong = ikut sasaran umum di Senarai gaji. */
function st_imb(array $p, bool $edit, array $old = [], array $errors = []): string {
    require_once __DIR__ . '/../private/attendance.php';
    $uid = (int) $p['id'];
    try { $pdo = db(); $rules = FmPayRun::imbuhanRules($pdo); } catch (Throwable $e) { return ''; }
    $own = $rules['u'][$uid] ?? null;
    $fmt = static fn (array $t): string => (int) $t[0] . ' pt &rarr; RM ' . number_format((float) $t[1], 2);
    $genT = FmPayRun::tiers($rules['all'] ?? []);
    $h = '<div class="fm-pv-imb"><span class="fm-pv-l">Sasaran &amp; imbuhan point repair</span>';
    if (!$edit) {
        $tiers = $own !== null ? FmPayRun::tiers($own) : [];
        if ($own === null) $h .= '<p class="muted small">Ikut sasaran umum: ' . ($genT ? implode(' &middot; ', array_map($fmt, $genT)) : 'belum ditetapkan') . '</p>';
        elseif (!$tiers) $h .= '<p class="muted small">Dimatikan untuk staf ini.</p>';
        else { $h .= '<div class="fm-pv-kv">'; foreach ($tiers as $i => $t) $h .= '<div class="fm-pv-row"><span>Tingkat ' . ($i + 1) . '</span><strong>' . $fmt($t) . '</strong></div>'; $h .= '</div>'; }
        return $h . '</div>';
    }
    $rows = [];
    if ($old && (isset($old['imb_t']) || isset($old['imb_t2']))) { for ($i = 1; $i <= 5; $i++) { $k = $i === 1 ? '' : (string) $i; $rows[] = [(string) ($old['imb_t' . $k] ?? ''), (string) ($old['imb_rm' . $k] ?? '')]; } }
    else { foreach (FmPayRun::tiers($own ?? ['t' => 0, 'rm' => 0.0, 'x' => []]) as $t) $rows[] = [(string) (int) $t[0], number_format((float) $t[1], 2, '.', '')]; }
    $filled = 0; foreach ($rows as $i => $r) if ($r[0] !== '' || $r[1] !== '') $filled = $i + 1;
    $show = max(1, min(5, $filled + 1));
    $h .= '<input type="hidden" name="imb_present" value="1">';
    for ($i = 1; $i <= 5; $i++) {
        $k = $i === 1 ? '' : (string) $i; $r = $rows[$i - 1] ?? ['', ''];
        $h .= '<div class="fm-imb-t"' . ($i > $show ? ' hidden' : '') . '><label>Tingkat ' . $i . ' (point sebulan)<input class="fm-pv-in" name="imb_t' . $k . '" inputmode="numeric" maxlength="4" value="' . fe($r[0]) . '"' . ($i === 1 && $genT ? ' placeholder="' . (int) $genT[0][0] . '"' : '') . '></label><label>Imbuhan (RM)<input class="fm-pv-in" name="imb_rm' . $k . '" inputmode="decimal" maxlength="8" value="' . fe($r[1]) . '"' . ($i === 1 && $genT ? ' placeholder="' . number_format((float) $genT[0][1], 2, '.', '') . '"' : '') . '></label></div>';
    }
    $h .= '<div class="fm-imb-t"><button type="button" class="ghost" data-fm-imb-more' . ($show >= 5 ? ' hidden' : '') . '>+ Tingkat</button>';
    $names = [];
    foreach (array_keys($rules['u']) as $su) {
        if ((int) $su === $uid) continue;
        try { $q = $pdo->prepare("SELECT COALESCE(NULLIF(pr.first_name, ''), u.username) FROM fm_v2_users u LEFT JOIN fm_v2_staff_profiles pr ON pr.user_id = u.id WHERE u.id = ?"); $q->execute([(int) $su]); $nm = $q->fetchColumn(); } catch (Throwable $e) { $nm = false; }
        if ($nm !== false) $names[(int) $su] = (string) $nm;
    }
    if ($names) { $h .= '<label>Salin dari staf lain<select class="fm-pv-in" name="imb_copy"><option value="">&ndash;</option>'; foreach ($names as $su => $nm) $h .= '<option value="' . $su . '">' . fe($nm) . '</option>'; $h .= '</select></label>'; }
    $h .= '</div><p class="muted small">Staf dapat imbuhan bagi tingkat tertinggi yang dicapai sahaja. Kosongkan semua untuk ikut sasaran umum' . ($genT ? ' (' . implode(' &middot; ', array_map($fmt, $genT)) . ')' : '') . '. Isi 0 untuk matikan bagi staf ini. Pilihan "Salin" menggantikan baris di atas apabila disimpan.</p>' . st_err($errors, 'imb_t') . '</div>';
    return $h;
}

/** Caruman berkanun bulanan (auto) daripada gaji pokok + elaun mengikut kadar rasmi FmStatutory (sama seperti Laporan HR). */
function st_statutory(array $p, bool $edit, ?int $override = null, ?array $offIn = null, ?int $epfSen = null, ?array $amtIn = null): string {
    require_once __DIR__ . '/../private/attendance.php';
    $epfSen ??= max(0, (int) ($p['salary_sen'] ?? 0)); // semua caruman dikira daripada gaji pokok sahaja (tanpa elaun, komisen dan OT)
    $sen = $epfSen;
    $o = '<div class="fm-pv-cr" id="fm-cr"' . ($edit ? ' data-fm-calc="' . fe((string) $p['username']) . '"' : '') . '>';
    if ($sen <= 0) return $o . '<p class="muted small fm-pv-cr-n">Caruman KWSP, PERKESO dan SIP dikira automatik selepas gaji pokok dipilih.</p></div>';
    $f = FmStatutory::foreign($p['nationality'] ?? null);
    $age = FmStatutory::age($p['dob'] ?? null, date('Y-m'));
    $senior = $age !== null && $age >= 60;
    $e = FmStatutory::epf($epfSen, $f === true, $senior);
    $k = FmStatutory::perkeso($sen);
    $eis = $f === true || $senior || ($age !== null && $age < 18) ? 0 : $k['eis'];
    $rm = static fn (int $v): string => number_format($v / 100, 2);
    $off = $offIn ?? (array) ($p['stat_off'] ?? []);
    $amt = $amtIn ?? (array) ($p['stat_amt'] ?? []); // jumlah yang ditetapkan sendiri oleh owner (sen), menggantikan angka auto
    // [nama, kunci pekerja, auto pekerja, kunci majikan, auto majikan, suis]
    $rows = [['KWSP (EPF)', 'epfEe', $e['ee'], 'epfEr', $e['er'], 'epf'], ['PERKESO (SOCSO)', 'socEe', $k['ee1'], 'socEr', $k['er1'], 'socso'], ['SIP (EIS)', 'eisEe', $eis, 'eisEr', $eis, 'eis']];
    if (date('Y-m') >= FmStatutory::LINDUNG_FROM) $rows[] = ['LINDUNG 24 Jam', 'lindung', $k['lindung'], null, 0, 'lindung'];
    $cell = static function (?string $key, int $auto) use ($edit, $amt, $rm): string {
        if ($key === null) return '<td class="num">' . $rm($auto) . '</td>';
        $set = isset($amt[$key]); $val = $set ? (int) $amt[$key] : $auto;
        if (!$edit) return '<td class="num' . ($set ? ' fm-pv-set' : '') . '">' . $rm($val) . ($set ? ' <span class="muted small" title="Ditetapkan oleh owner">*</span>' : '') . '</td>';
        return '<td class="num"><input type="text" inputmode="decimal" class="fm-pv-ca' . ($set ? ' is-set' : '') . '" name="ca_' . $key . '" value="' . fe($rm($val)) . '" data-auto="' . fe($rm($auto)) . '" aria-label="' . fe($key) . '" autocomplete="off"><input type="hidden" name="caa_' . $key . '" value="' . fe($rm($auto)) . '"></td>';
    };
    $t = $o . '<span class="fm-pv-l">Caruman bulanan (' . ($amt ? 'ada angka ditetapkan' : 'auto') . ')</span>' . ($edit ? '<input type="hidden" name="ca_present" value="1">' : '') . '<table class="fm-pv-tbl"><thead><tr><th>Caruman</th><th class="num">Pekerja (RM)</th><th class="num">Majikan (RM)</th></tr></thead><tbody>';
    foreach ($rows as [$n, $kEe, $aEe, $kEr, $aEr, $sw]) {
        $x = in_array($sw, $off, true) && !($sw === 'lindung' && $f === true);
        if ($sw === 'lindung' && in_array('socso', $off, true)) $x = true;
        if ($x) { $t .= '<tr class="fm-pv-off"><td>' . fe($n) . ' <span class="muted small">(tidak dikenakan)</span></td><td class="num">0.00</td><td class="num">0.00</td></tr>'; continue; }
        $t .= '<tr><td>' . fe($n) . '</td>' . $cell($kEe, (int) $aEe) . $cell($kEr, (int) $aEr) . '</tr>';
    }
    return $t . '</tbody></table><p class="muted small">Semua caruman dikira daripada gaji pokok sahaja (RM' . $rm($sen) . ') ikut kadar rasmi 2026'
        . ($f === true ? ', warga asing' : '') . ($age === null ? '; tiada tarikh lahir (dikira bawah 60)' : '') . '.'
        . ($edit ? ' Angka auto berubah terus bila gaji diubah. Boleh ubah mana-mana angka untuk tetapkan sendiri; samakan semula dengan angka auto untuk kembali ke auto. Tekan Simpan untuk kekalkan.' : ($amt ? ' * ditetapkan oleh owner.' : '')) . '</p></div>';
}

function st_profile(array $p, string $tab, array $branches, array $old = [], array $errors = [], string $notice = '', string $message = ''): string {
    $tabs = fm_staff_sections();
    // Akaun kaunter cawangan (nama "Kaunter <cawangan>"): hanya Maklumat peribadi, Kontak (daripada Tetapan) dan Akses.
    $counter = ($p['branch_name'] ?? '') !== '' && ($p['full_name'] ?? '') === 'Kaunter ' . $p['branch_name'];
    if ($counter) $tabs = array_intersect_key($tabs, array_flip(['personal', 'contact', 'access']));
    $u = (string) $p['username'];
    $base = 'staff.php?u=' . rawurlencode($u);
    $h = '<p><a class="fm-back" href="' . fe($base) . '">&larr; Profil</a> &nbsp;·&nbsp; <a class="fm-back" href="staff.php">Senarai staf</a></p><div class="fm-thead"><h2>' . fe($p['full_name'] ?? $u) . '</h2>'
        . ((int) $p['active'] === 1 ? '<span class="fm-pill fm-ok">Aktif</span>' : '<span class="fm-pill fm-bad">' . ((int) $p['active'] === 2 ? 'Dipadam' : 'Disekat') . '</span>')
        . '<span class="fm-tech">' . fe(($p['branch_name'] ?? 'Tiada cawangan') . ' · ' . ($GLOBALS['st_pos_all'][$p['position'] ?? ''] ?? FmStaffProfiles::ROLES[$p['role']])) . '</span>'
        . '<a class="btn ghost fm-print-link" href="' . fe($base . '&print=1') . '">Cetak rekod</a>'
        . '</div><nav class="fm-rtabs fm-htabs" aria-label="Profil staf">';
    foreach ($tabs as $k => $label) $h .= '<a href="' . fe($base . '&section=' . $k) . '"' . ($k === $tab ? ' class="is-on" aria-current="page"' : '') . '>' . fe($label) . '</a>';
    $h .= '</nav>' . ($notice !== '' ? '<p class="fm-notice" role="status">' . fe($notice) . '</p>' : '') . ($message !== '' ? '<p class="error" role="alert">' . fe($message) . '</p>' : '');
    $csrf = '<input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="username" value="' . fe($u) . '">';
    if ($tab === 'access') {
        $h .= '<section class="panel fm-card"><h3>Akaun login</h3><p>ID login: <strong>@' . fe($u) . '</strong> · ' . fe(FmStaffProfiles::ROLES[$p['role']]) . '</p>'
            . '<form method="post" action="staff.php" class="inline">' . $csrf . '<label class="grow">Cawangan' . st_sel('branch_id', st_branch_opts($branches), (string) ($p['branch_id'] ?? '')) . '</label><button class="ghost" type="submit" name="action" value="branch">Tukar cawangan</button></form>'
            . ((int) $p['active'] === 2 ? '<p class="muted small">Akaun ini sudah dipadam.</p>' : '<form method="post" action="staff.php" class="inline">' . $csrf . '<button class="ghost" type="submit" name="action" value="' . ((int) $p['active'] === 1 ? 'disable">Sekat akaun' : 'enable">Aktifkan akaun') . '</button></form>') . '</section>'
            . ((($counter || ($p['position'] ?? '') === 'counter') && (int) $p['active'] !== 2) ? '<form class="panel fm-card" method="post" action="staff.php">' . $csrf . '<input type="hidden" name="action" value="rename"><h3>Tukar ID login kaunter</h3><div class="fm-form-grid"><label>ID login baharu<input type="text" name="new_username" required minlength="3" maxlength="64" pattern="[a-zA-Z0-9_.-]{3,64}" autocomplete="off" autocapitalize="none" spellcheck="false" value="' . fe($u) . '"></label></div><p class="muted small">Huruf, nombor, titik, sengkang atau garis bawah (3–64). Sesi login lama ditamatkan; kata laluan tidak berubah.</p><button type="submit">Simpan ID login</button></form>' : '')
            . ((int) $p['active'] === 1 ? '<form class="panel fm-card" method="post" action="staff.php">' . $csrf . '<input type="hidden" name="do" value="reset_link"><h3>Pautan set semula sekali guna</h3><p class="muted small">Untuk staf yang lupa kata laluan dan tiada emel dalam rekod. Jana pautan, hantar kepada staf (cth. WhatsApp); staf pilih kata laluan sendiri. Sah 1 jam. Pautan lama terbatal.</p><button class="ghost" type="submit">Jana pautan</button></form>' : '')
            . '<form class="panel fm-card" method="post" action="staff.php">' . $csrf . '<input type="hidden" name="action" value="reset"><h3>Reset kata laluan</h3><div class="fm-form-grid">'
            . '<label>Kata laluan baharu<input type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password"></label><label>Sahkan kata laluan<input type="password" name="confirm" required minlength="8" maxlength="72" autocomplete="new-password"></label></div>'
            . '<p class="muted small">Kata laluan asal tidak boleh dilihat. Reset menamatkan sesi lama. Staf minimum 8 aksara; admin minimum 12.</p><button type="submit">Reset kata laluan</button></form>';
        return $h;
    }
    if ($tab === 'documents') {
        return $h . '<section class="panel fm-card"><p class="muted">Muat naik dokumen (IC, sijil, kontrak) belum tersedia. Ia perlukan storan fail selamat di luar webroot dan akan dibina kemudian.</p></section>';
    }
    if ($counter && $tab === 'contact') {
        $row = fn (string $l, string $t) => '<p><span class="muted">' . fe($l) . '</span><br><strong>' . fe($t !== '' ? $t : '-') . '</strong></p>';
        return $h . '<section class="panel fm-card"><h3>Kontak &amp; alamat cawangan</h3>'
            . $row('Cawangan', (string) $p['branch_name']) . $row('No. telefon', (string) ($p['branch_phone'] ?? '')) . $row('Alamat', (string) ($p['branch_address'] ?? ''))
            . '<p class="muted small">Diambil daripada Tetapan cawangan. Ubah alamat dan telefon di Tetapan, bukan di sini.</p></section>';
    }
    $v = $old ?: st_vals($p);
    $sel = fn (string $label, string $name, array $opts) => '<label>' . fe($label) . st_sel($name, $opts, (string) ($v[$name] ?? ''), '-') . st_err($errors, $name) . '</label>';
    $fields = match ($tab) {
        'personal' => st_in('Nama pertama', 'first_name', $v, $errors, 'text', 'required maxlength="60"') . st_in('Nama akhir', 'last_name', $v, $errors, 'text', 'maxlength="60"') . st_in('No. IC', 'ic', $v, $errors, 'text', 'maxlength="14"')
            . st_in('Tarikh lahir', 'dob', $v, $errors, 'date') . $sel('Jantina', 'gender', FmStaffProfiles::GENDERS) . $sel('Status perkahwinan', 'marital', FmStaffProfiles::MARITAL)
            . st_in('Warganegara', 'nationality', $v, $errors, 'text', 'maxlength="40"')
            . '<label>Umur<input type="text" value="' . fe(($a = FmStaffProfiles::age($p['dob'] ?? null, $p['ic'] ?? null)) === null ? '-' : $a . ' tahun') . '" readonly disabled><span class="muted small">Dikira dari tarikh lahir atau No. IC</span></label>',
        'employment' => $sel('Jawatan', 'position', $GLOBALS['st_pos'] + (isset($GLOBALS['st_pos_all'][$v['position'] ?? '']) ? [$v['position'] => $GLOBALS['st_pos_all'][$v['position']]] : [])) . $sel('Jenis pekerjaan', 'employment_type', FmStaffProfiles::EMPLOYMENT) . st_in('Tarikh sertai', 'start_date', $v, $errors, 'date') . st_in('Tarikh lantikan', 'appointed_date', $v, $errors, 'date'),
        'contact' => st_in('No. telefon', 'phone', $v, $errors, 'tel', 'maxlength="20"') . st_in('E-mel', 'email', $v, $errors, 'email', 'maxlength="120"')
            . st_in('Alamat', 'address', $v, $errors, 'text', 'maxlength="255"') . st_in('Poskod', 'postcode', $v, $errors, 'text', 'maxlength="5" inputmode="numeric"')
            . $sel('Negeri', 'state', array_combine(FmStaffProfiles::STATES, FmStaffProfiles::STATES)) . st_in('Waris kecemasan', 'emergency_name', $v, $errors, 'text', 'maxlength="120"') . st_in('Telefon waris', 'emergency_phone', $v, $errors, 'tel', 'maxlength="20"'),
        'payroll' => st_in('Bank', 'bank_name', $v, $errors, 'text', 'maxlength="40" placeholder="cth. Maybank"') . st_in('No. akaun', 'bank_acc', $v, $errors, 'text', 'maxlength="24" inputmode="numeric"')
            . st_in('Gaji pokok (RM)', 'salary', $v, $errors, 'text', 'inputmode="decimal"') . st_in('Elaun (RM)', 'allowance', $v, $errors, 'text', 'inputmode="decimal"')
            . st_in('Elaun kehadiran (RM)', 'attendance_allowance', $v, $errors, 'text', 'inputmode="decimal"')
            . st_in('No. KWSP', 'epf_no', $v, $errors, 'text', 'maxlength="20"') . st_in('No. PERKESO', 'socso_no', $v, $errors, 'text', 'maxlength="20"'),
        default => $sel('Tahap pendidikan', 'edu_level', FmStaffProfiles::EDU) . st_in('Institusi', 'edu_institution', $v, $errors, 'text', 'maxlength="120"')
            . st_in('Bidang', 'edu_field', $v, $errors, 'text', 'maxlength="120"') . st_in('Tahun tamat', 'edu_year', $v, $errors, 'number', 'min="1950" max="2100"'),
    };
    $h .= ($tab === 'payroll' ? '<p class="muted small">Hanya owner dan Management boleh lihat tab ini. No. akaun dan No. IC disimpan secara encrypted.</p>' : '')
        . '<form class="panel fm-card" method="post" action="staff.php">' . $csrf . '<input type="hidden" name="do" value="profile"><input type="hidden" name="tab" value="' . fe($tab) . '">'
        . ($errors ? '<p class="error" role="alert">Sila betulkan ralat di bawah.</p>' : '') . '<div class="fm-form-grid">' . $fields . '</div><button type="submit" class="fm-big-btn">Simpan</button></form>';
    if ($tab === 'employment' && ($GLOBALS['st_owner'] ?? false) && (($p['position'] ?? '') === 'technician' || in_array('technician', $p['extra_positions'] ?? [], true))) {
        $lv = FmStaffPoints::levels($GLOBALS['pdo'] ?? db())[(int) ($p['id'] ?? 0)] ?? 'lama';
        $h .= '<form class="panel fm-card" method="post" action="staff.php">' . $csrf . '<input type="hidden" name="do" value="techlevel"><input type="hidden" name="back" value="profile"><h3>Tahap tech</h3>'
            . '<p class="muted small">Menentukan jadual komisen harian pada kad Point staf. Kad mengesan kategori ini secara automatik.</p>'
            . '<div class="fm-form-grid"><label>Kategori' . st_sel('level', FmStaffPoints::LEVELS, $lv) . '</label></div><button type="submit" class="fm-big-btn">Simpan kategori</button></form>';
    }
    if ($tab === 'personal') {
        $h .= '<section class="panel fm-card"><h3>Ringkasan</h3><div class="fm-mini-stats fm-inv-stats">'
            . '<div class="fm-mini"><span><span class="muted small">Tiket repair bulan ini</span><strong>' . (int) $p['tickets_month'] . '</strong></span></div>'
            . '<div class="fm-mini"><span><span class="muted small">Tiket aktif</span><strong>' . (int) $p['tickets_active'] . '</strong></span></div>'
            . '<div class="fm-mini"><span><span class="muted small">Tarikh sertai</span><strong>' . fe($p['start_date'] ?? '-') . '</strong></span></div></div></section>';
    }
    return $h;
}

function st_record(array $p): string {
    $row = fn (string $k, ?string $v) => '<div class="fm-rec-row"><dt>' . fe($k) . '</dt><dd>' . fe($v === null || $v === '' ? '-' : $v) . '</dd></div>';
    $rm = fn ($sen) => $sen === null ? null : 'RM ' . number_format((int) $sen / 100, 2);
    $opt = fn (array $o, $k) => $k === null ? null : ($o[$k] ?? $k);
    $age = FmStaffProfiles::age($p['dob'] ?? null, $p['ic'] ?? null);
    $sec = fn (string $t, string $rows) => '<section class="fm-rec-sec"><h2>' . fe($t) . '</h2><dl>' . $rows . '</dl></section>';
    return '<div class="fm-rec-head"><div class="brand">FIX <b>MOBILE</b><small>REKOD STAF</small></div><span>Dicetak ' . fe(date('d/m/Y')) . '</span></div>'
        . $sec('Maklumat peribadi', $row('Nama pekerja', $p['full_name'] ?? null) . $row('Kad pengenalan', $p['ic'] ?? null) . $row('Tarikh lahir', $p['dob'] ?? null)
            . $row('Umur', $age === null ? null : $age . ' tahun') . $row('Jantina', $opt(FmStaffProfiles::GENDERS, $p['gender'] ?? null)) . $row('Warganegara', $p['nationality'] ?? null)
            . $row('E-mel', $p['email'] ?? null) . $row('No. telefon', $p['phone'] ?? null) . '<div class="fm-rec-row wide"><dt>Alamat</dt><dd>' . fe(($p['address'] ?? '') ?: '-') . '</dd></div>'
            . $row('Poskod', $p['postcode'] ?? null) . $row('Negeri', $p['state'] ?? null)
            . $row('Taraf pendidikan', $opt(FmStaffProfiles::EDU, $p['edu_level'] ?? null)) . $row('Status perkahwinan', $opt(FmStaffProfiles::MARITAL, $p['marital'] ?? null)))
        . $sec('Maklumat kerja', $row('Skop kerja', $GLOBALS['st_pos_all'][$p['position'] ?? ''] ?? null) . $row('Jawatan', $opt(FmStaffProfiles::EMPLOYMENT, $p['employment_type'] ?? null))
            . $row('Cawangan', $p['branch_name'] ?? null) . $row('Status', (int) $p['active'] === 1 ? 'Aktif' : 'Disekat')
            . $row('Gaji basic', $rm($p['salary_sen'] ?? null)) . $row('Elaun', $rm($p['allowance_sen'] ?? null)) . $row('Elaun kehadiran', $rm($p['attendance_allowance_sen'] ?? null))
            . $row('Tarikh sertai', $p['start_date'] ?? null) . $row('Tarikh lantikan', $p['appointed_date'] ?? null))
        . $sec('Maklumat akaun', $row('No. akaun', $p['bank_acc'] ?? null) . $row('Bank', $p['bank_name'] ?? null) . $row('No. KWSP', $p['epf_no'] ?? null) . $row('No. PERKESO', $p['socso_no'] ?? null))
        . $sec('Maklumat waris', $row('Nama waris', $p['emergency_name'] ?? null) . $row('No. telefon waris', $p['emergency_phone'] ?? null))
        . '<p class="fm-rec-foot">Sulit. Untuk kegunaan dalaman Fix Mobile sahaja.</p>';
}
function st_print(array $p): never {
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><title>Rekod staf <?=e((string) ($p['full_name'] ?? $p['username']))?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.362-menu-hitam-kuning"></head><body class="fm-rec-body">
<p class="fm-rec-bar"><a class="fm-back" href="staff.php?u=<?=e(rawurlencode((string) $p['username']))?>">&larr; Kembali ke profil</a><span class="muted small">Tekan Ctrl+P (Windows) atau Cmd+P (Mac) untuk cetak atau simpan PDF.</span></p>
<main class="fm-rec"><?=st_record($p)?></main></body></html><?php
    exit;
}
function st_positions(array $rows, string $notice, string $error): string {
    $csrf = '<input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="do" value="position">';
    $h = '<div class="fm-pos-page"><p><a class="fm-back" href="staff.php">&larr; Senarai staf</a></p><h2>Jawatan</h2>' . ($notice !== '' ? '<p class="fm-notice" role="status">' . fe($notice) . '</p>' : '') . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
        . '<form class="panel fm-card inline" method="post" action="staff.php">' . $csrf . '<input type="hidden" name="id" value="0"><label class="grow">Jawatan baru<input name="name" required maxlength="60" placeholder="cth. Penyelia stok"></label>'
        . '<label>Susunan<input name="sort" class="fm-qty" inputmode="numeric" value="100"></label><button type="submit">+ Tambah jawatan</button></form>'
        . '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Nama jawatan</th><th>Susunan</th><th>Aktif</th><th>Staf</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $fid = 'pos-' . (int) $r['id'];
        $h .= '<tr><td><input form="' . $fid . '" name="name" required maxlength="60" value="' . fe($r['name']) . '" aria-label="Nama jawatan"></td>'
            . '<td><input form="' . $fid . '" class="fm-qty" name="sort" inputmode="numeric" value="' . (int) $r['sort'] . '" aria-label="Susunan"></td>'
            . '<td><label class="fm-chip"><input form="' . $fid . '" type="checkbox" name="active" value="1"' . ((int) $r['active'] === 1 ? ' checked' : '') . '> Aktif</label></td>'
            . '<td>' . (int) $r['staff_count'] . '</td><td><form id="' . $fid . '" method="post" action="staff.php">' . $csrf . '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><button type="submit" class="ghost">Simpan</button></form></td></tr>';
    }
    return $h . '</tbody></table></div><p class="muted small">Jawatan tidak aktif tidak dipaparkan dalam borang staf baru, tetapi staf sedia ada kekal dengan jawatan itu.</p></div>';
}

/** V2.186 Kedatangan staf (owner): Check In/Out staf dan sejarah kedatangan, semua tindakan dalam pop-up. */
function st_att_url(string $date, int $branch, int $pg = 1, string $q = '', int $epg = 1): string {
    return 'staff.php?view=attendance&d=' . $date . ($branch > 0 ? '&branch=' . $branch : '') . ($q !== '' ? '&q=' . rawurlencode($q) : '') . ($pg > 1 ? '&pg=' . $pg : '') . ($epg > 1 ? '&epg=' . $epg : '');
}
function st_att_dlg(string $id, string $title, string $body): string {
    return '<dialog class="fm-modal fm-rc-modal" id="' . $id . '" aria-label="' . fe($title) . '"><div class="fm-thead"><h3>' . fe($title) . '</h3></div>' . $body . '</dialog>';
}
function st_att_icon(string $dlg, string $icon, string $label): string {
    $p = ['edit' => '<path d="M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4"/>', 'del' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5"/>'];
    return '<button type="button" class="fm-kc-i fm-kc-' . $icon . '" data-fm-open="' . fe($dlg) . '" title="' . fe($label) . '" aria-label="' . fe($label) . '"><svg class="fm-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $p[$icon] . '</svg></button>';
}
/** Susun punch satu hari ikut staf. 'in' = Check In pertama, 'out' = Check Out terakhir jika staf tidak Check In semula selepasnya, 'more' = rehat dan punch lain. */
function st_att_group(array $events): array {
    $g = [];
    foreach ($events as $e) $g[(int) $e['user_id']][] = $e;
    $out = [];
    foreach ($g as $list) {
        $in = $end = null;
        foreach ($list as $i => $e) {
            if ($e['kind'] === 'in') { $in ??= $i; $end = null; }
            elseif ($e['kind'] === 'out') $end = $i;
        }
        $more = [];
        foreach ($list as $i => $e) if ($i !== $in && $i !== $end) $more[] = $e;
        $out[] = ['name' => (string) $list[0]['name'], 'in' => $in === null ? null : $list[$in], 'out' => $end === null ? null : $list[$end], 'more' => $more];
    }
    return $out;
}
function st_attendance(array $counts, array $events, array $recs, int $total, array $roster, array $branches, string $date, int $branch, int $pg, string $notice, string $error = '', string $q = '', int $epg = 1): string {
    $today = date('Y-m-d');
    $per = 10;
    $pages = max(1, (int) ceil($total / $per));
    $back = '<input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="d" value="' . fe($date) . '"><input type="hidden" name="branch" value="' . $branch . '"><input type="hidden" name="q" value="' . fe($q) . '"><input type="hidden" name="pg" value="' . $pg . '"><input type="hidden" name="epg" value="' . $epg . '">';
    $close = '<button type="button" class="ghost" data-fm-close>Tutup</button>';
    $bo = '<option value="0">Semua cawangan</option>';
    foreach ($branches as $b) $bo .= '<option value="' . (int) $b['id'] . '"' . ((int) $b['id'] === $branch ? ' selected' : '') . '>' . fe($b['name']) . '</option>';
    require_once __DIR__ . '/../private/attendance-pages.php';
    $h = FmAttPages::tabs(($GLOBALS['st_owner'] ?? false) ? FmAttPages::OWNER_TABS : FmAttPages::hrBar(['role' => 'admin', 'active' => 1, 'id' => (int) ($GLOBALS['st_actor_id'] ?? 0)]), '', 0, '<a class="fm-chip fm-chip-on" href="staff.php?view=attendance" aria-current="page">Kedatangan</a>') . '<div class="row"><h2>Kedatangan staf</h2></div>' . ($notice !== '' ? '<p class="notice" role="status">' . fe($notice) . '</p>' : '') . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
        . '<div class="fm-att"><div class="fm-hbar fm-kf"><form method="get" action="staff.php" data-fm-auto><input type="hidden" name="view" value="attendance">'
        . '<a class="btn ghost" href="' . fe(st_att_url(date('Y-m-d', strtotime($date . ' -1 day')), $branch, 1, $q)) . '" title="Hari sebelum" aria-label="Hari sebelum">&lsaquo;</a><input type="date" name="d" aria-label="Tarikh" value="' . fe($date) . '" max="' . $today . '" required>'
        . ($date < $today ? '<a class="btn ghost" href="' . fe(st_att_url(date('Y-m-d', strtotime($date . ' +1 day')), $branch, 1, $q)) . '" title="Hari selepas" aria-label="Hari selepas">&rsaquo;</a>' : '')
        . '<select name="branch" aria-label="Cawangan">' . $bo . '</select><input type="search" name="q" aria-label="Cari nama staf" value="' . fe($q) . '" maxlength="60" placeholder="Cari nama staf" autocomplete="off"><button type="submit">Papar</button>'
        . ($date !== $today || $branch > 0 || $q !== '' ? '<a class="btn ghost fm-hreset" href="staff.php?view=attendance">Reset</a>' : '') . '</form>'
        . '<p class="fm-chips"><span class="fm-chip">Hadir <strong>' . $counts['present'] . '</strong></span><span class="fm-chip">Tidak hadir <strong>' . $counts['absent'] . '</strong></span></p></div></div>';
    // Check In / Check Out
    $h .= '<h3>Check In / Check Out staf</h3>';
    $dl = '';
    $cards = st_att_group($events);
    $evTotal = count($cards);
    $evPages = max(1, (int) ceil($evTotal / 12));
    $epg = min(max(1, $epg), $evPages);
    $cards = array_slice($cards, ($epg - 1) * 12, 12);
    if (!$evTotal) $h .= '<p class="muted">Tiada rekod Check In pada tarikh ini.</p>';
    else {
        $time = static fn (array $e): string => date('H:i', strtotime((string) $e['at_time']));
        $acts = static fn (array $e): string => '<span class="fm-kc-acts">' . st_att_icon('eve-' . (int) $e['id'], 'edit', 'Edit ' . (FmClock::KINDS[$e['kind']] ?? $e['kind']) . ' ' . $time($e)) . st_att_icon('evx-' . (int) $e['id'], 'del', 'Padam ' . (FmClock::KINDS[$e['kind']] ?? $e['kind']) . ' ' . $time($e)) . '</span>';
        $row = static function (?array $e, string $kind) use ($time, $acts): string {
            $label = FmClock::KINDS[$kind];
            $short = $kind === 'in' ? 'IN' : 'OUT';
            if ($e === null) return '<div class="fm-kc-r"><div class="fm-kc-t"><span>' . $label . ':</span> <em>Tiada data</em></div><span class="fm-kc-p fm-kc-no">Tiada ' . $short . '</span></div>';
            $id = (int) $e['id'];
            $loc = is_numeric($e['lat']) && is_numeric($e['lng'])
                ? '<a href="https://www.google.com/maps?q=' . rawurlencode($e['lat'] . ',' . $e['lng']) . '" target="_blank" rel="noopener noreferrer" aria-label="Buka peta ' . $label . ' ' . fe((string) $e['name']) . '">Peta</a>' . ($e['distance_m'] !== null ? '<span>' . (int) $e['distance_m'] . 'm (±' . (int) $e['accuracy_m'] . ')</span>' : '')
                : '<span>Tiada lokasi</span>';
            $pic = $e['photo'] ? '<button type="button" class="fm-kc-p" data-fm-open="evp-' . $id . '" title="Besarkan gambar" aria-label="Besarkan gambar ' . $label . ' ' . fe((string) $e['name']) . '"><img src="attendance.php?photo=' . $id . '" loading="lazy" alt=""></button>' : '<span class="fm-kc-p fm-kc-no">Tiada gambar</span>';
            return '<div class="fm-kc-r"><div class="fm-kc-t"><span>' . $label . ':</span> <b>' . $time($e) . '</b>' . $acts($e) . '</div><div class="fm-kc-l"><span class="fm-kc-b">' . fe((string) ($e['branch_name'] ?? '-')) . '</span>' . $loc . '</div>' . $pic . '</div>';
        };
        $h .= '<div class="fm-kc-g">';
        foreach ($cards as $c) {
            $h .= '<article class="fm-kc"><h4 title="' . fe($c['name']) . '">' . fe($c['name']) . '</h4>' . '<div class="fm-kc-d">' . $row($c['in'], 'in') . $row($c['out'], 'out') . '</div>';
            if ($c['more']) {
                $h .= '<div class="fm-kc-m">';
                foreach ($c['more'] as $e) $h .= '<span class="fm-kc-x">' . fe(FmClock::KINDS[$e['kind']] ?? $e['kind']) . ' <b>' . $time($e) . '</b>' . ($e['photo'] ? '<button type="button" class="fm-kc-v" data-fm-open="evp-' . (int) $e['id'] . '">Gambar</button>' : '') . $acts($e) . '</span>';
                $h .= '</div>';
            }
            $h .= '</article>';
        }
        $h .= '</div>';
        foreach ($cards as $c) foreach (array_filter([$c['in'], $c['out'], ...$c['more']]) as $e) {
            $id = (int) $e['id'];
            $title = ($e['name']) . ' · ' . (FmClock::KINDS[$e['kind']] ?? $e['kind']) . ' ' . date('H:i', strtotime((string) $e['at_time']));
            if ($e['photo']) $dl .= st_att_dlg('evp-' . $id, $title, '<img class="fm-att-img" data-src="attendance.php?photo=' . $id . '" alt="Gambar selfie ' . fe((string) $e['name']) . '"><div class="fm-btn-row">' . $close . '</div>');
            $ks = '';
            foreach (FmClock::KINDS as $k => $lbl) $ks .= '<option value="' . $k . '"' . ($e['kind'] === $k ? ' selected' : '') . '>' . fe($lbl) . '</option>';
            $dl .= st_att_dlg('eve-' . $id, 'Edit ' . $title, '<form method="post" action="staff.php">' . $back . '<input type="hidden" name="do" value="ev_edit"><input type="hidden" name="id" value="' . $id . '"><label>Jenis<select name="kind">' . $ks . '</select></label><label>Masa<input type="time" name="time" value="' . fe(date('H:i', strtotime((string) $e['at_time']))) . '" required></label><p class="muted small">Tarikh kekal ' . fe(date('d/m/Y', strtotime((string) $e['at_time']))) . '.</p><div class="fm-btn-row"><button type="submit">Simpan</button>' . $close . '</div></form>');
            $dl .= st_att_dlg('evx-' . $id, 'Padam ' . $title, '<form method="post" action="staff.php">' . $back . '<input type="hidden" name="do" value="ev_del"><input type="hidden" name="id" value="' . $id . '"><p>Padam rekod ini' . ($e['photo'] ? ' dan gambar selfienya' : '') . '? Tindakan ini tidak boleh diundur.</p><div class="fm-btn-row"><button class="fm-btn-no" type="submit">Ya, padam</button>' . $close . '</div></form>');
        }
        if ($evPages > 1) $h .= FmRepairPages::roundPager($epg, $evPages, $evTotal, 'staf', static fn (int $n): string => st_att_url($date, $branch, $pg, $q, $n));
    }
    // Sejarah kedatangan
    $h .= '<div class="row"><h3>Sejarah kedatangan</h3><button type="button" class="btn" data-fm-open="att-add">+ Tambah rekod</button></div>';
    if (!$recs) $h .= '<p class="muted">Tiada rekod kedatangan.</p>';
    else {
        $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Tarikh</th><th>Staf</th><th>Cawangan</th><th>Status</th><th>Sebab</th><th>Tindakan</th></tr></thead><tbody>';
        foreach ($recs as $r) {
            $id = (int) $r['id'];
            $btn = static fn (string $dlg, string $label) => '<button type="button" class="ghost fm-att-b" data-fm-open="' . $dlg . '-' . $id . '">' . $label . '</button>';
            $h .= '<tr><td>' . fe(date('d/m/Y', strtotime((string) $r['work_date']))) . '</td><td><strong>' . fe($r['name']) . '</strong></td><td>' . fe((string) ($r['branch_name'] ?? '-')) . '</td><td>' . ($r['status'] === 'present' ? '<span class="fm-pill fm-st fm-st-approved">Hadir</span>' : '<span class="fm-pill fm-st fm-st-rejected">Tidak hadir</span>') . '</td><td>' . fe((string) ($r['reason'] ?? '')) . '</td>'
                . '<td><div class="fm-att-acts">' . $btn('rce', 'Edit') . $btn('rcx', 'Padam') . '</div></td></tr>';
            $title = $r['name'] . ' · ' . date('d/m/Y', strtotime((string) $r['work_date']));
            $dl .= st_att_dlg('rce-' . $id, 'Edit ' . $title, '<form method="post" action="staff.php">' . $back . '<input type="hidden" name="do" value="att_edit"><input type="hidden" name="id" value="' . $id . '">'
                . '<div class="fm-btn-row"><label class="fm-chip"><input type="radio" name="status" value="present"' . ($r['status'] === 'present' ? ' checked' : '') . '> Hadir</label><label class="fm-chip"><input type="radio" name="status" value="absent"' . ($r['status'] === 'absent' ? ' checked' : '') . '> Tidak hadir</label></div>'
                . '<label>Sebab (jika tidak hadir)<input name="reason" maxlength="255" value="' . fe((string) ($r['reason'] ?? '')) . '"></label><div class="fm-btn-row"><button type="submit">Simpan</button>' . $close . '</div></form>');
            $dl .= st_att_dlg('rcx-' . $id, 'Padam ' . $title, '<form method="post" action="staff.php">' . $back . '<input type="hidden" name="do" value="att_del"><input type="hidden" name="id" value="' . $id . '"><p>Padam rekod kedatangan ini? Tindakan ini tidak boleh diundur.</p><div class="fm-btn-row"><button class="fm-btn-no" type="submit">Ya, padam</button>' . $close . '</div></form>');
        }
        $h .= '</tbody></table></div>';
        if ($pages > 1) $h .= FmRepairPages::roundPager($pg, $pages, $total, 'rekod', static fn (int $n): string => st_att_url($date, $branch, $n, $q, $epg));
    }
    $so = '';
    foreach ($roster as $r) $so .= '<option value="' . (int) $r['id'] . '">' . fe($r['name']) . ' (' . fe((string) ($r['branch_name'] ?? '-')) . ')</option>';
    $dl .= st_att_dlg('att-add', 'Tambah rekod kedatangan', '<form method="post" action="staff.php">' . $back . '<input type="hidden" name="do" value="att_add">'
        . '<label>Tarikh<input type="date" name="work_date" value="' . fe($date) . '" max="' . $today . '" required></label><label>Staf<select name="user_id" required><option value="">Pilih staf</option>' . $so . '</select></label>'
        . '<div class="fm-btn-row"><label class="fm-chip"><input type="radio" name="status" value="present" checked> Hadir</label><label class="fm-chip"><input type="radio" name="status" value="absent"> Tidak hadir</label></div>'
        . '<label>Sebab (jika tidak hadir)<input name="reason" maxlength="255"></label><p class="muted small">Jika staf sudah ada rekod pada tarikh itu, rekod dikemas kini.</p><div class="fm-btn-row"><button type="submit">Simpan</button>' . $close . '</div></form>');
    return $h . $dl;
}

try {
    $pdo = db();
    $actor = current_user($pdo);
    if (!$actor) redirect('index.php');
    if (($actor['role'] ?? '') === 'admin' && (int) ($actor['active'] ?? 0) === 1) {
        // Management: hanya jana pautan set semula kata laluan untuk akaun staf (bukan owner/Management lain).
        $rq = st_str($_GET, 'q', 60); $rnote = $_SESSION['staff_notice'] ?? ''; unset($_SESSION['staff_notice']);
        if ($method === 'POST' && st_str($_POST, 'do', 20) === 'reset_link') {
            if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
            $tq = $pdo->prepare("SELECT id, username FROM fm_v2_users WHERE username = ? AND role = 'staff' AND active = 1");
            $tq->execute([strtolower(st_str($_POST, 'username', 64))]);
            $tu = $tq->fetch();
            $link = $tu ? reset_issue($pdo, (int) $tu['id']) : null;
            if ($link === null) { $_SESSION['staff_notice'] = 'Akaun staf tidak dijumpai atau tidak aktif.'; redirect('staff.php?view=reset'); }
            FmAudit::log($pdo, $actor, 'staf', 'akaun_pautan_reset', 'Staf ' . (string) $tu['username'], 'Jana pautan set semula kata laluan (sah 1 jam)');
            $_SESSION['staff_notice'] = 'Pautan set semula untuk @' . (string) $tu['username'] . ' (sah 1 jam, sekali guna). Hantar kepada staf: ' . $link;
            redirect('staff.php?view=reset');
        }
        if ($method !== 'POST' && st_str($_GET, 'view', 20) === 'reset') {
        $lq = $pdo->prepare("SELECT u.username, COALESCE(p.full_name, u.username) AS full_name, b.name AS branch_name, p.email FROM fm_v2_users u LEFT JOIN fm_v2_staff_profiles p ON p.user_id = u.id LEFT JOIN fm_v2_branches b ON b.id = u.branch_id WHERE u.role = 'staff' AND u.active = 1 AND (? = '' OR u.username LIKE ? OR p.full_name LIKE ?) ORDER BY full_name LIMIT 30");
        $like = '%' . addcslashes($rq, '%_\\') . '%';
        $lq->execute([$rq, $like, $like]);
        $h = '<div class="row"><h2>Reset kata laluan staf</h2></div><p class="muted small">Jana pautan sekali guna (sah 1 jam) untuk staf yang lupa kata laluan. Hantar pautan kepada staf; staf pilih kata laluan sendiri.</p>'
            . ($rnote !== '' ? '<p class="fm-notice" role="status">' . fe($rnote) . '</p>' : '')
            . '<form class="filters" method="get" action="staff.php" data-fm-auto><input type="hidden" name="view" value="reset"><input type="search" name="q" placeholder="Cari nama atau ID" maxlength="60" value="' . fe($rq) . '"><button type="submit">Cari</button></form>'
            . '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Nama</th><th>Cawangan</th><th>Emel</th><th></th></tr></thead><tbody>';
        foreach ($lq->fetchAll() as $r) {
            $h .= '<tr><td><strong>' . fe((string) $r['full_name']) . '</strong><span class="muted small">@' . fe((string) $r['username']) . '</span></td><td>' . fe((string) ($r['branch_name'] ?? '-')) . '</td><td>' . ($r['email'] ? 'Ada' : 'Tiada') . '</td>'
                . '<td><form method="post" action="staff.php" class="inline"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="do" value="reset_link"><input type="hidden" name="username" value="' . fe((string) $r['username']) . '"><button class="ghost" type="submit">Jana pautan</button></form></td></tr>';
        }
        st_page($actor, 'Reset kata laluan', $h . '</tbody></table></div>', 'resetpw');
        }
    }
    // V2.352: owner dan Management (HR) boleh lihat/edit profil staf; akaun, jawatan, surat, rekod HR, kedatangan kekal owner sahaja.
    if (!can_hr_staff($actor)) fail_page(403);
    // V2.355: Management menguruskan staf dan gaji seperti owner. Bezanya: akaun owner/Management, dan gaji/bank sendiri.
    $isRealOwner = ($actor['role'] ?? '') === 'owner';
    $isOwner = can_manage_staff($actor);
    $GLOBALS['st_owner'] = $isOwner; $GLOBALS['st_realowner'] = $isRealOwner; $GLOBALS['st_actor_id'] = (int) ($actor['id'] ?? 0);
    $svc = new FmStaffProfiles($pdo);
    $branches = staff_branches($pdo);
    $GLOBALS['st_pos'] = $svc->positions();
    $GLOBALS['st_pos_all'] = $svc->positions(false);
    $notice = $_SESSION['staff_notice'] ?? '';
    unset($_SESSION['staff_notice']);

    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        $in = array_map(static fn ($v) => is_string($v) ? $v : '', $_POST);
        $do = st_str($_POST, 'do', 20);
        if (in_array($do, ['att_add', 'att_edit', 'att_del', 'ev_edit', 'ev_del'], true)) {
            $ad = FmAttendance::validDate(st_str($_POST, 'd', 10)) ?? date('Y-m-d');
            $ab = ctype_digit(st_str($_POST, 'branch', 9)) ? (int) $_POST['branch'] : 0;
            $apg = ctype_digit(st_str($_POST, 'pg', 5)) ? max(1, (int) $_POST['pg']) : 1;
            $aq = st_str($_POST, 'q', 60);
            $aepg = ctype_digit(st_str($_POST, 'epg', 5)) ? max(1, (int) $_POST['epg']) : 1;
            $rid = ctype_digit(st_str($_POST, 'id', 12)) ? (int) $_POST['id'] : 0;
            $ok = true; $emsg = '';
            if ($do === 'att_add') $res = FmAttendance::saveRecord($pdo, $actor, 0, st_str($_POST, 'work_date', 10), ctype_digit(st_str($_POST, 'user_id', 12)) ? (int) $_POST['user_id'] : 0, st_str($_POST, 'status', 8), st_str($_POST, 'reason', 255));
            elseif ($do === 'att_edit') $res = FmAttendance::saveRecord($pdo, $actor, $rid, '', 0, st_str($_POST, 'status', 8), st_str($_POST, 'reason', 255));
            elseif ($do === 'ev_edit') $res = FmClock::editEvent($pdo, $actor, $rid, st_str($_POST, 'kind', 10), st_str($_POST, 'time', 5));
            elseif ($do === 'att_del') $res = FmAttendance::deleteRecord($pdo, $actor, $rid) ? ['ok' => true, 'error' => ''] : ['ok' => false, 'error' => 'Rekod tidak dijumpai.'];
            else $res = FmClock::deleteEvent($pdo, $actor, $rid) ? ['ok' => true, 'error' => ''] : ['ok' => false, 'error' => 'Rekod tidak dijumpai.'];
            if (!$res['ok']) { $_SESSION['staff_notice'] = 'Ralat: ' . $res['error']; } else { $_SESSION['staff_notice'] = ['att_add' => 'Rekod kedatangan disimpan.', 'att_edit' => 'Rekod kedatangan dikemas kini.', 'att_del' => 'Rekod kedatangan dipadam.', 'ev_edit' => 'Rekod Check In/Out dikemas kini.', 'ev_del' => 'Rekod Check In/Out dipadam.'][$do]; }
            redirect(st_att_url($ad, $ab, $apg, $aq, $aepg));
        }
        if ($do === 'create') {
            $res = $svc->create($actor, $in);
            if (!$res['ok']) { http_response_code(422); unset($in['password'], $in['confirm']); st_page($actor, 'Staf baru', st_new($branches, $in, $res['errors'])); }
            FmAudit::log($pdo, $actor, 'staf', 'cipta_staf', 'Staf ' . (string) $res['username'], 'Cipta akaun staf baharu');
            $_SESSION['staff_notice'] = 'Staf baru dicipta.';
            redirect('staff.php?u=' . rawurlencode($res['username']));
        }
        if ($do === 'counter') {
            $res = $svc->createCounter($actor, $in);
            if (!$res['ok']) { http_response_code(422); unset($in['password'], $in['confirm']); st_page($actor, 'Akaun kaunter', st_counter($branches, $in, $res['errors'])); }
            FmAudit::log($pdo, $actor, 'staf', 'cipta_kaunter', 'Staf ' . (string) $res['username'], 'Cipta akaun kaunter');
            $_SESSION['staff_notice'] = 'Akaun kaunter dicipta.';
            redirect('staff.php?u=' . rawurlencode($res['username']));
        }
        if ($do === 'position') {
            $res = $svc->savePosition($actor, ctype_digit(st_str($_POST, 'id', 9)) ? (int) $_POST['id'] : 0, st_str($_POST, 'name', 60), st_str($_POST, 'sort', 6), st_str($_POST, 'active', 1) === '1' || st_str($_POST, 'id', 9) === '0');
            if (!$res['ok']) { http_response_code(422); st_page($actor, 'Jawatan', st_positions($svc->positionRows($actor), '', $res['error'])); }
            FmAudit::log($pdo, $actor, 'staf', 'jawatan', 'Jawatan ' . st_str($_POST, 'name', 60), 'Simpan jawatan (aktif: ' . st_str($_POST, 'active', 1) . ')');
            $_SESSION['staff_notice'] = 'Jawatan disimpan.';
            redirect('staff.php?view=positions');
        }
        if ($do === 'salary_steps' && $isOwner) {
            $err = st_salary_steps_save(st_str($_POST, 'steps', 600));
            $_SESSION['staff_notice'] = $err ?? 'Tangga gaji disimpan.';
            redirect('staff.php?u=' . rawurlencode(strtolower(st_str($_POST, 'username', 64))) . '&edit=1');
        }
        if ($do === 'techlevel' && $isOwner) {
            $tu = st_str($_POST, 'username', 64);
            $tp = $tu !== '' ? $svc->find($actor, strtolower($tu)) : null;
            if ($tp !== null && (($tp['position'] ?? '') === 'technician' || in_array('technician', $tp['extra_positions'] ?? [], true)) && isset(FmStaffPoints::LEVELS[st_str($_POST, 'level', 6)])) {
                $au = FmAudit::begin($pdo, $actor, 'gaji', 'tahap_tech', 'Staf ' . (string) $tp['username'], [['fm_v2_settings', 'name', 'tech_level:' . (int) $tp['id']]]);
                FmStaffPoints::setLevel($pdo, (int) $tp['id'], st_str($_POST, 'level', 6));
                $au->done('Tahap tech: ' . st_str($_POST, 'level', 6));
            }
            $_SESSION['staff_notice'] = 'Tahap tech disimpan.';
            redirect('staff.php?u=' . rawurlencode(strtolower(st_str($_POST, 'username', 64))) . '&section=employment');
        }
        $username = st_str($_POST, 'username', 64);
        $p = $username !== '' ? $svc->find($actor, strtolower($username)) : null;
        if ($p === null) { http_response_code(404); st_page($actor, 'Tidak dijumpai', '<p class="muted">Staf tidak dijumpai.</p>'); }
        if (in_array($do, ['letter_make', 'letter_save', 'letter_del'], true)) {
            $ls = new FmStaffLetters($pdo);
            $lerr = [];
            if ($do === 'letter_del') { $ls->delete($actor, (int) $p['id'], (int) st_str($in, 'id', 12)); $_SESSION['staff_notice'] = 'Surat dipadam.'; redirect('staff.php?u=' . rawurlencode((string) $p['username'])); }
            if ($do === 'letter_make') $lerr = $ls->make($actor, $p, st_str($in, 'kind', 20), $in);
            else $lerr = $ls->save($actor, (int) $p['id'], (int) st_str($in, 'id', 12), (string) ($in['subject'] ?? ''), (string) ($in['body'] ?? ''), ($in['publish'] ?? '0') === '1');
            if ($lerr) { http_response_code(422); st_page($actor, (string) ($p['full_name'] ?? $p['username']), st_overview($p, true, 'Surat tidak disimpan: ' . implode(' ', $lerr), false, [], [], (new FmStaffHr($pdo))->all((int) $p['id']), [], $ls->list((int) $p['id']))); }
            $_SESSION['staff_notice'] = $do === 'letter_make' ? 'Draf surat disediakan. Semak dan terbitkan.' : (($in['publish'] ?? '0') === '1' ? 'Surat diterbitkan.' : 'Draf disimpan.');
            redirect('staff.php?u=' . rawurlencode((string) $p['username']));
        }
        if ($do === 'hr_add' || $do === 'hr_del') {
            FmAudit::log($pdo, $actor, 'staf', $do === 'hr_add' ? 'hr_tambah' : 'hr_padam', 'Staf ' . (string) $p['username'], 'Rekod HR ' . st_str($in, 'type', 8) . ($do === 'hr_del' ? ' #' . (int) st_str($in, 'id', 12) : ''));
            $hrs = new FmStaffHr($pdo);
            $ty = st_str($in, 'type', 8);
            if ($do === 'hr_del') { $hrs->delete($actor, (int) $p['id'], $ty, (int) st_str($in, 'id', 12)); $_SESSION['staff_notice'] = 'Rekod dipadam.'; redirect('staff.php?u=' . rawurlencode((string) $p['username'])); }
            $he = $hrs->add($actor, (int) $p['id'], $ty, $in);
            if ($he) { http_response_code(422); st_page($actor, (string) ($p['full_name'] ?? $p['username']), st_overview($p, true, 'Rekod tidak disimpan: ' . implode(' ', $he), false, [], [], $hrs->all((int) $p['id']))); }
            $_SESSION['staff_notice'] = 'Rekod disimpan.';
            redirect('staff.php?u=' . rawurlencode((string) $p['username']));
        }
        $auP = in_array($do, ['profile_all', 'profile'], true) ? FmAudit::begin($pdo, $actor, 'staf', $do === 'profile_all' ? 'edit_profil' : 'edit_profil_' . st_str($_POST, 'tab', 20), 'Staf ' . (string) $p['username'], [['fm_v2_staff_profiles', 'user_id', (int) $p['id']], ['fm_v2_settings', 'name', 'statoff:' . (int) $p['id']]]) : null;
        if ($do === 'profile_all') {
            $counterAcc = ($p['branch_name'] ?? '') !== '' && ($p['full_name'] ?? '') === 'Kaunter ' . $p['branch_name'];
            $errs = [];
            $selfHr = !$isRealOwner && (int) $p['id'] === (int) $actor['id']; // Management: gaji/bank/hari kerja sendiri dikunci
            foreach ($counterAcc ? ['personal'] : ['personal', 'employment', 'contact', 'payroll', 'education'] as $t) {
                if ($t === 'payroll' && $selfHr) continue;
                $r = $svc->save($actor, (string) $p['username'], $t, $in);
                if (!$r['ok']) $errs += $r['errors'] ?? [];
            }
            if (!$errs && !$counterAcc && isset($in['md_present']) && (require_once __DIR__ . '/../private/attendance.php') !== false && !$selfHr && ctype_digit(st_str($in, 'monthly_workdays', 2))) FmAttPay::saveMonthlyDays($pdo, $actor, (int) $p['id'], (int) $in['monthly_workdays']);
            if (!$errs && !$counterAcc && $isOwner && !(!$isRealOwner && (int) $p['id'] === (int) $actor['id']) && isset($in['imb_present']) && (require_once __DIR__ . '/../private/attendance.php') !== false) {
                $cp = st_str($in, 'imb_copy', 6);
                $ri = ctype_digit($cp) && (int) $cp > 0 ? FmPayRun::copyImbuhanStaff($pdo, $actor, (int) $p['id'], (int) $cp) : FmPayRun::saveImbuhanStaff($pdo, $actor, (int) $p['id'], st_str($in, 'imb_t', 4), st_str($in, 'imb_rm', 9), $in);
                if (!$ri['ok']) $errs['imb_t'] = $ri['error'];
            }
            if ($errs) { http_response_code(422); st_page($actor, (string) ($p['full_name'] ?? $p['username']), st_overview($p, true, '', true, $in, $errs)); }
            $auP?->done('Kemas kini profil staf');
            $_SESSION['staff_notice'] = 'Profil disimpan.';
            redirect('staff.php?u=' . rawurlencode((string) $p['username']));
        }
        if ($do === 'profile') {
            $tab = st_str($_POST, 'tab', 20);
            $res = $svc->save($actor, (string) $p['username'], $tab, $in);
            if (!$res['ok']) { http_response_code(422); st_page($actor, (string) ($p['full_name'] ?? $p['username']), st_profile($p, isset(FmStaffProfiles::TABS[$tab]) ? $tab : 'personal', $branches, $in, $res['errors'])); }
            $auP?->done('Kemas kini profil staf (' . $tab . ')');
            $_SESSION['staff_notice'] = 'Profil disimpan.';
            redirect('staff.php?u=' . rawurlencode((string) $p['username']));
        }
        if ($do === 'reset_link') {
            if (!can_manage_staff($actor) || (!$isRealOwner && ($p['role'] ?? '') !== 'staff') || !csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
            $link = reset_issue($pdo, (int) $p['id']);
            if ($link === null) { http_response_code(400); st_page($actor, (string) ($p['full_name'] ?? $p['username']), st_profile($p, 'access', $branches, [], [], '', 'Akaun tidak aktif: pautan tidak boleh dijana.')); }
            FmAudit::log($pdo, $actor, 'staf', 'akaun_pautan_reset', 'Staf ' . (string) $p['username'], 'Jana pautan set semula kata laluan (sah 1 jam)');
            $_SESSION['staff_notice'] = 'Pautan set semula (sah 1 jam, sekali guna). Hantar kepada staf: ' . $link;
            redirect('staff.php?u=' . rawurlencode((string) $p['username']) . '&section=access');
        }
        try {
            $auM = FmAudit::begin($pdo, $actor, 'staf', 'akaun_' . (string) ($in['action'] ?? ''), 'Staf ' . (string) $p['username'], [['fm_v2_users', 'id', (int) $p['id']]]);
            staff_manage($pdo, $actor, $in);
            $auM->done(['reset' => 'Reset kata laluan staf', 'branch' => 'Tukar cawangan', 'disable' => 'Sekat akaun', 'enable' => 'Aktifkan akaun', 'delete' => 'Padam akaun', 'rename' => 'Tukar ID login'][(string) ($in['action'] ?? '')] ?? 'Ubah akaun');
            if (($in['action'] ?? '') === 'delete') { $_SESSION['staff_notice'] = 'Akaun ' . (string) ($p['full_name'] ?? $p['username']) . ' dipadam.'; redirect('staff.php'); }
            $_SESSION['staff_notice'] = 'Perubahan akaun berjaya.';
            $to = ($in['action'] ?? '') === 'rename' ? staff_username($in['new_username'] ?? null) : (string) $p['username'];
            redirect('staff.php?u=' . rawurlencode($to) . '&section=access');
        } catch (InvalidArgumentException $ex) {
            http_response_code(400);
            st_page($actor, (string) ($p['full_name'] ?? $p['username']), st_profile($p, 'access', $branches, [], [], '', $ex->getMessage()));
        }
    }

    if (st_str($_GET, 'view', 20) === 'attendance') {
        $ad = FmAttendance::validDate(st_str($_GET, 'd', 10)) ?? date('Y-m-d');
        $ab = ctype_digit(st_str($_GET, 'branch', 9)) ? (int) $_GET['branch'] : 0;
        $apg = ctype_digit(st_str($_GET, 'pg', 5)) ? max(1, (int) $_GET['pg']) : 1;
        $aq = st_str($_GET, 'q', 60);
        $aepg = ctype_digit(st_str($_GET, 'epg', 5)) ? max(1, (int) $_GET['epg']) : 1;
        $recs = FmAttendance::records($pdo, $ab, $apg, 10, $aq);
        if (!$recs['rows'] && $recs['total'] > 0) { $apg = (int) ceil($recs['total'] / 10); $recs = FmAttendance::records($pdo, $ab, $apg, 10, $aq); }
        st_page($actor, 'Kedatangan staf', st_attendance(FmAttendance::counts($pdo, $ad, $ab, $aq), FmClock::dayAll($pdo, $ad, $ab, $aq), $recs['rows'], $recs['total'], FmAttendance::roster($pdo, $ad, 0), $branches, $ad, $ab, $apg, $notice, '', $aq, $aepg), 'staff_attendance');
    }
    if (st_str($_GET, 'view', 20) === 'positions') st_page($actor, 'Jawatan', st_positions($svc->positionRows($actor), $notice, ''));
    if (isset($_GET['new']) && isset($_GET['kaunter'])) st_page($actor, 'Akaun kaunter', st_counter($branches, ['branch_id' => st_str($_GET, 'branch', 9)]));
    if (isset($_GET['new'])) st_page($actor, 'Staf baru', st_new($branches));
    if (st_str($_GET, 'view', 20) === 'pointday' && isset($_GET['u'])) {
        $pp = is_string($_GET['u']) ? $svc->find($actor, strtolower(mb_substr($_GET['u'], 0, 64))) : null;
        if ($pp === null) { http_response_code(404); st_page($actor, 'Tidak dijumpai', '<p class="muted">Staf tidak dijumpai.</p>', 'staff_point'); }
        $dt = st_str($_GET, 'd', 10);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $dt) !== 1 || strtotime($dt) === false || date('Y-m-d', strtotime($dt)) !== $dt || $dt > date('Y-m-d')) $dt = date('Y-m-d');
        $pg = ctype_digit(st_str($_GET, 'pg', 5)) ? max(1, (int) $_GET['pg']) : 1;
        $dayRow = FmStaffPoints::days($pdo, (int) $pp['id'], substr($dt, 0, 7))[$dt] ?? [];
        st_page($actor, 'Point ' . (string) ($pp['full_name'] ?? $pp['username']) . ' ' . $dt, st_pointday($pp, $dt, $dayRow, FmStaffPoints::dayDetail($pdo, (int) $pp['id'], $dt, $pg)), 'staff_point');
    }
    if (st_str($_GET, 'view', 20) === 'pointdetail' && isset($_GET['u'])) {
        $pp = is_string($_GET['u']) ? $svc->find($actor, strtolower(mb_substr($_GET['u'], 0, 64))) : null;
        if ($pp === null) { http_response_code(404); st_page($actor, 'Tidak dijumpai', '<p class="muted">Staf tidak dijumpai.</p>', 'staff_point'); }
        $pym = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', st_str($_GET, 'm', 7)) === 1 && st_str($_GET, 'm', 7) <= date('Y-m') ? st_str($_GET, 'm', 7) : date('Y-m');
        $plv = FmStaffPoints::levels($pdo)[(int) $pp['id']] ?? 'lama';
        $pdays = FmStaffPoints::days($pdo, (int) $pp['id'], $pym);
        st_page($actor, 'Point ' . (string) ($pp['full_name'] ?? $pp['username']), st_pointmonth($pp, $pym, $pdays, $plv, FmPayRun::imbuhan($pdays, FmPayRun::imbuhanRules($pdo), (int) $pp['id'])), 'staff_point');
    }
    if (isset($_GET['u'])) {
        $p = is_string($_GET['u']) ? $svc->find($actor, strtolower(mb_substr($_GET['u'], 0, 64))) : null;
        if ($p === null) { http_response_code(404); st_page($actor, 'Tidak dijumpai', '<p class="muted">Staf tidak dijumpai.</p>'); }
        if (isset($_GET['calc'])) {
            $sn = static fn (string $k): int => max(0, min(100000000, (int) round((float) str_replace(',', '', st_str($_GET, $k, 12)) * 100)));
            header('Content-Type: text/html; charset=utf-8');
            $offQ = array_values(array_intersect(['epf', 'socso', 'eis', 'lindung'], explode(',', st_str($_GET, 'off', 30))));
            $amtQ = [];
            foreach (FmStaffProfiles::STAT_KEYS as $ck) {
                $cv = str_replace(',', '', st_str($_GET, 'ca_' . $ck, 12));
                if ($cv !== '' && is_numeric($cv) && (float) $cv >= 0 && (float) $cv <= 99999.99) $amtQ[$ck] = (int) round((float) $cv * 100);
            }
            echo st_statutory($p, true, $sn('s') + $sn('a') + $sn('aa'), $offQ, $sn('s'), $amtQ);
            exit;
        }
        if (isset($_GET['print']) && isset($_GET['letter'])) {
            $lt = ctype_digit(st_str($_GET, 'letter', 12)) ? (new FmStaffLetters($pdo))->find((int) $p['id'], (int) $_GET['letter']) : null;
            if ($lt === null || $lt['status'] !== 'published') { http_response_code(404); st_page($actor, 'Tidak dijumpai', '<p class="muted">Surat tidak dijumpai atau belum diterbitkan.</p>'); }
            st_letter_print($p, $lt);
        }
        if (isset($_GET['print'])) st_print($p);
        if (isset($_GET['edit']) && !isset($_GET['section'])) st_page($actor, (string) ($p['full_name'] ?? $p['username']), st_overview($p, true, $notice, true));
        if (!isset($_GET['section'])) st_page($actor, (string) ($p['full_name'] ?? $p['username']), st_overview($p, true, $notice, false, [], [], $isOwner ? (new FmStaffHr($pdo))->all((int) $p['id']) : [], [], $isOwner ? (new FmStaffLetters($pdo))->list((int) $p['id']) : []));
        $tab = fm_section($_GET['section'] ?? null, fm_staff_sections(), 'personal');
        if ($tab === null) { http_response_code(404); exit; }
        if (!$isRealOwner && (($tab === 'access' && ($p['role'] ?? '') !== 'staff') || ($tab === 'payroll' && (int) $p['id'] === (int) $actor['id']))) fail_page(403);
        st_page($actor, (string) ($p['full_name'] ?? $p['username']), st_profile($p, $tab, $branches, [], [], $notice));
    }
    $f = ['q' => st_str($_GET, 'q', 60), 'branch' => ctype_digit(st_str($_GET, 'branch', 9)) ? (int) $_GET['branch'] : 0, 'position' => isset($GLOBALS['st_pos_all'][st_str($_GET, 'position', 20)]) ? st_str($_GET, 'position', 20) : '', 'status' => in_array(st_str($_GET, 'status', 8), ['off', 'all'], true) ? st_str($_GET, 'status', 8) : 'active'];
    $pointView = ($_GET['view'] ?? '') === 'point';
    $ym = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', st_str($_GET, 'm', 7)) === 1 && st_str($_GET, 'm', 7) <= date('Y-m') ? st_str($_GET, 'm', 7) : date('Y-m');
    $pts = $pointView ? FmStaffPoints::month($pdo, $ym) : [];
    st_page($actor, $pointView ? 'Point staf' : 'Senarai staf', st_list(staff_list($pdo, $actor, $f), $f, $branches, $notice, $GLOBALS['st_pos_all'], $pointView, $pts, $ym), $pointView ? 'staff_point' : 'staff');
} catch (Throwable $ex) {
    error_log('Fix Mobile testing staff management unavailable: ' . $ex::class);
    fail_page(503);
}
