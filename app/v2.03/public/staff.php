<?php
declare(strict_types=1);
// V2.10 Staf & HR: senarai staf, staf baru (akaun + profil), profil bertab. Owner sahaja.
require dirname(__DIR__) . '/private/staff.php';
require_once dirname(__DIR__) . '/private/repair-pages.php';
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
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=e($title)?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.119.2-point-tab"></head><body>
<?php fm_shell_start($actor, $active, 'Staf & HR / ' . $title); ?><div class="fm-repair fm-inv fm-staff"><?=$body?></div><?php fm_shell_end(); ?><script src="fm.js?v=2.119.2-point-tab"></script></body></html><?php
    exit;
}
function st_rm(?int $sen): string { return $sen === null ? '' : number_format($sen / 100, 2, '.', ''); }
function st_branch_opts(array $branches): array { $o = []; foreach ($branches as $b) $o[(string) $b['id']] = (string) $b['name']; return $o; }

function st_list(array $rows, array $f, array $branches, string $notice, array $pos, bool $cards = false, array $points = [], string $ym = ''): string {
    $active = count(array_filter($rows, fn ($r) => (int) $r['active'] === 1));
    $tech = count(array_filter($rows, fn ($r) => $r['position'] === 'technician'));
    $allPos = $GLOBALS['st_pos_all'];
    $h = '<div class="row"><h2>' . ($cards ? 'Point staf' : 'Staf') . '</h2><span class="fm-btn-row"><a class="btn ghost" href="staff.php?view=positions">Urus jawatan</a><a class="btn ghost" href="staff.php?new=1&amp;kaunter=1">+ Akaun kaunter</a><a class="btn" href="staff.php?new=1">+ Staf baru</a></span></div>' . ($notice !== '' ? '<p class="fm-notice" role="status">' . fe($notice) . '</p>' : '')
        . '<div class="fm-mini-stats fm-inv-stats"><div class="fm-mini"><span><span class="muted small">Staf (paparan ini)</span><strong>' . count($rows) . '</strong></span></div>'
        . '<div class="fm-mini"><span><span class="muted small">Aktif</span><strong>' . $active . '</strong></span></div>'
        . '<div class="fm-mini"><span><span class="muted small">Juruteknik</span><strong>' . $tech . '</strong></span></div>'
        . '<div class="fm-mini"><span><span class="muted small">Cawangan</span><strong>' . count($branches) . '</strong></span></div></div>'
        . '<form class="filters" method="get" action="staff.php" data-fm-auto>' . ($cards ? '<input type="hidden" name="view" value="point">' : '') . '<input type="search" name="q" placeholder="Cari nama, ID atau telefon" maxlength="60" value="' . fe($f['q']) . '">'
        . st_sel('branch', st_branch_opts($branches), $f['branch'] > 0 ? (string) $f['branch'] : '', 'Semua cawangan')
        . st_sel('position', $pos, $f['position'], 'Semua jawatan') . '<button type="submit">Tapis</button>' . ($f['q'] !== '' || $f['branch'] > 0 || $f['position'] !== '' ? '<a class="btn ghost" href="staff.php' . ($cards ? '?view=point' : '') . '">Reset</a>' : '') . '</form>';
    if (!$rows) return $h . '<p class="muted">Tiada staf.</p>';
    if (!$cards) {
    $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Nama</th><th>Cawangan</th><th>Jawatan</th><th>Telefon</th><th>Status</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $url = 'staff.php?u=' . rawurlencode((string) $r['username']);
        $h .= '<tr><td><a href="' . fe($url) . '"><strong>' . fe($r['full_name'] ?? $r['username']) . '</strong></a><span class="muted small">@' . fe($r['username']) . ($r['role'] === 'admin' ? ' · Admin' : '') . '</span></td>'
            . '<td>' . fe($r['branch_name'] ?? 'Tiada cawangan') . '</td><td>' . fe($allPos[$r['position'] ?? ''] ?? '-') . '</td><td>' . fe($r['phone'] ?? '-') . '</td>'
            . '<td>' . ((int) $r['active'] === 1 ? '<span class="fm-pill fm-ok">Aktif</span>' : '<span class="fm-pill fm-bad">Disekat</span>') . '</td>'
            . '<td><a class="btn" href="' . fe($url) . '">Buka profil</a></td></tr>';
    }
    return $h . '</tbody></table></div>';
    }
    $prev = date('Y-m', strtotime($ym . '-01 -1 month')); $next = date('Y-m', strtotime($ym . '-01 +1 month'));
    $mq = static fn (string $m): string => 'staff.php?' . http_build_query(array_filter(['view' => 'point', 'm' => $m, 'q' => $f['q'], 'branch' => $f['branch'] > 0 ? $f['branch'] : '', 'position' => $f['position']], static fn ($v) => $v !== '' && $v !== null));
    $h .= '<div class="fm-staff-month"><a class="fm-pg-i" href="' . fe($mq($prev)) . '" aria-label="Bulan sebelum">&laquo;</a><strong>' . fe(date('m/Y', strtotime($ym . '-01'))) . '</strong>'
        . ($ym < date('Y-m') ? '<a class="fm-pg-i" href="' . fe($mq($next)) . '" aria-label="Bulan seterusnya">&raquo;</a>' : '<span class="fm-pg-i fm-off">&raquo;</span>')
        . '<span class="muted small">Point ikut tiket Diambil bulan ini (formula sistem lama); komisen dikira setiap hari ikut jumlah point hari itu dan tahap tech.</span></div>';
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
            . '<p class="fm-staff-lvl">' . fe(FmStaffPoints::LEVELS[$levels[(int) $r['id']] ?? 'lama']) . '</p></article>';
    }
    return $h . '</div>';
}

/** V2.119 Paparan point tech sebulan ikut hari (kad harian) bersama jualan Opay. */
function st_pointmonth(array $p, string $ym, array $days, string $level, string $tab = 'service'): string {
    $tab = $tab === 'opay' ? 'opay' : 'service';
    $name = (string) ($p['full_name'] ?? $p['username']);
    $tp = 0; $tr = 0; $td = 0; $to = 0; $ta = 0; $th = 0; $tn = 0; $tak = 0.0; $thr = 0;
    foreach ($days as $d) {
        $tp += $d['pts']; $tr += $d['rm']; $td += $d['done'];
        $to += $d['opay_sen']; $tn += $d['opay_n']; $ta += $d['acc_pts']; $tak += $d['acc_rm']; $th += $d['hydro_pcs']; $thr += $d['hydro_rm'];
    }
    $mq = static fn (string $m, string $t): string => 'staff.php?' . http_build_query(['view' => 'pointdetail', 'u' => (string) $p['username'], 'm' => $m, 'tab' => $t]);
    $prev = date('Y-m', strtotime($ym . '-01 -1 month')); $next = date('Y-m', strtotime($ym . '-01 +1 month'));
    $rm = static fn (int $sen): string => 'RM ' . number_format($sen / 100, 2);
    $h = '<p><a class="fm-back" href="staff.php?view=point&amp;m=' . fe($ym) . '">&larr; Point staf</a></p>'
        . '<div class="fm-section-head"><div><h2>' . fe($name) . ' <span class="fm-staff-lvl">' . fe(FmStaffPoints::LEVELS[$level] ?? '') . '</span></h2><p class="muted small">' . fe((string) ($p['branch_name'] ?? '')) . '</p></div>'
        . '<a class="btn ghost" href="staff.php?u=' . rawurlencode((string) $p['username']) . '">Buka profil</a></div>'
        . '<div class="fm-staff-month"><a class="fm-pg-i" href="' . fe($mq($prev, $tab)) . '" aria-label="Bulan sebelum">&laquo;</a><strong>' . fe(date('m/Y', strtotime($ym . '-01'))) . '</strong>'
        . ($ym < date('Y-m') ? '<a class="fm-pg-i" href="' . fe($mq($next, $tab)) . '" aria-label="Bulan seterusnya">&raquo;</a>' : '<span class="fm-pg-i fm-off">&raquo;</span>') . '</div>'
        . '<nav class="fm-pm-tabs" aria-label="Jenis point"><a href="' . fe($mq($ym, 'service')) . '"' . ($tab === 'service' ? ' class="is-on" aria-current="page"' : '') . '>Servis</a><a href="' . fe($mq($ym, 'opay')) . '"' . ($tab === 'opay' ? ' class="is-on" aria-current="page"' : '') . '>Opay</a></nav>';
    if ($tab === 'service') {
        $h .= '<div class="fm-pm-kpi"><div class="fm-mini"><span>Point servis</span><b>' . $tp . '</b></div><div class="fm-mini"><span>Komisen servis</span><b>RM ' . number_format($tr, 2) . '</b></div><div class="fm-mini"><span>Tiket siap</span><b>' . $td . '</b></div></div>';
    } else {
        $h .= '<div class="fm-pm-kpi"><div class="fm-mini"><span>Jualan Opay</span><b>' . fe($rm($to)) . '</b></div><div class="fm-mini"><span>Point aksesori</span><b>' . $ta . '</b></div><div class="fm-mini"><span>Komisen aksesori</span><b>RM ' . number_format($tak, 2) . '</b></div><div class="fm-mini"><span>Hydrogel</span><b>' . $th . ' pcs · RM ' . number_format($thr, 2) . '</b></div></div>';
    }
    $wd = ['Aha', 'Isn', 'Sel', 'Rab', 'Kha', 'Jum', 'Sab'];
    $n = 0;
    foreach ($days as $d) {
        if ($tab === 'service' && $d['done'] === 0 && $d['neg'] === 0) continue;
        if ($tab === 'opay' && $d['opay_n'] === 0) continue;
        $n++;
        $ts = strtotime($d['d']);
        $date = '<div class="fm-pm-date"><b>' . date('j', $ts) . '</b><span class="muted small">' . fe(date('M', $ts) . ' · ' . $wd[(int) date('w', $ts)]) . '</span></div>';
        if ($tab === 'service') {
            $tk = '';
            foreach ($d['tickets'] as $t) { $tk .= '<li>' . fe($t['no']) . ' · ' . fe($t['model']) . ' <span class="fm-pill">' . $t['pt'] . ' pt</span></li>'; }
            $h .= '<article class="fm-pm-day fm-pm-one">' . $date . '<div><div><span class="fm-pill">' . $d['pts'] . ' point</span> <b class="fm-pm-rm">RM ' . number_format($d['rm'], 2) . '</b></div>'
                . '<p class="muted small">' . $d['done'] . ' tiket siap' . ($d['neg'] > 0 ? ' · ' . $d['neg'] . ' refund' : '') . '</p>' . ($tk !== '' ? '<ul class="fm-pm-list">' . $tk . '</ul>' : '') . '</div></article>';
        } else {
            $h .= '<article class="fm-pm-day fm-pm-one">' . $date . '<div><div class="fm-pm-opay">' . fe($rm($d['opay_sen'])) . '</div><p class="muted small">' . $d['opay_n'] . ' jualan</p></div>'
                . '<div><p class="small">Aksesori: <b>' . $d['acc_pts'] . ' point</b> · RM ' . number_format($d['acc_rm'], 2) . '</p><p class="small">Hydrogel: <b>' . $d['hydro_pcs'] . ' pcs</b> · RM ' . number_format($d['hydro_rm'], 2) . '</p></div></article>';
        }
    }
    if ($n === 0) $h .= '<p class="muted">' . ($tab === 'service' ? 'Tiada tiket diambil bulan ini.' : 'Tiada jualan Opay bulan ini.') . '</p>';
    return $h;
}

function st_new(array $branches, array $old = [], array $errors = []): string {
    $pos = $GLOBALS['st_pos'];
    return '<p><a class="fm-back" href="staff.php">&larr; Senarai staf</a></p><h2>Staf baru</h2>' . ($errors ? '<p class="error" role="alert">Sila betulkan ralat di bawah.</p>' : '')
        . '<form class="panel fm-card" method="post" action="staff.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="do" value="create">'
        . '<h3>Maklumat asas</h3><div class="fm-form-grid">'
        . st_in('Nama penuh', 'full_name', $old, $errors, 'text', 'required maxlength="120"') . st_in('No. IC', 'ic', $old, $errors, 'text', 'maxlength="14" placeholder="950101-03-5521"')
        . st_in('No. telefon', 'phone', $old, $errors, 'tel', 'maxlength="20"')
        . '<label>Cawangan' . st_sel('branch_id', st_branch_opts($branches), (string) ($old['branch_id'] ?? ''), 'Pilih cawangan', 'required') . st_err($errors, 'branch_id') . '</label>'
        . '<label>Jawatan' . st_sel('position', $pos, (string) ($old['position'] ?? 'technician')) . st_err($errors, 'position') . '</label>'
        . st_in('Tarikh mula', 'start_date', $old, $errors, 'date') . '</div>'
        . '<h3>Akaun login</h3><div class="fm-form-grid">'
        . '<label>Peranan' . st_sel('role', FmStaffProfiles::ROLES, (string) ($old['role'] ?? 'staff')) . st_err($errors, 'role') . '</label>'
        . st_in('ID login', 'username', $old, $errors, 'text', 'required minlength="3" maxlength="64" autocomplete="off" autocapitalize="none" spellcheck="false"')
        . '<label>Kata laluan<input type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password">' . st_err($errors, 'password') . '</label>'
        . '<label>Sahkan kata laluan<input type="password" name="confirm" required minlength="8" maxlength="72" autocomplete="new-password"></label></div>'
        . '<p class="muted small">Kata laluan staf minimum 8 aksara; admin cawangan minimum 12. Maklumat lain (bank, pendidikan, alamat) boleh diisi kemudian dalam profil. Testing: jangan masukkan data pekerja sebenar.</p>'
        . '<button type="submit" class="fm-big-btn">Simpan staf</button></form>';
}

function st_counter(array $branches, array $old = [], array $errors = []): string {
    return '<p><a class="fm-back" href="staff.php">&larr; Senarai staf</a></p><h2>Akaun kaunter cawangan</h2>' . ($errors ? '<p class="error" role="alert">Sila betulkan ralat di bawah.</p>' : '')
        . '<form class="panel fm-card" method="post" action="staff.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="do" value="counter">'
        . '<p class="muted small">Satu akaun login kongsi untuk frontdesk cawangan (terima tiket, Opay, bayaran). Terikat satu cawangan sahaja; tidak perlu IC atau jawatan.</p><div class="fm-form-grid">'
        . '<label>Cawangan' . st_sel('branch_id', st_branch_opts($branches), (string) ($old['branch_id'] ?? ''), 'Pilih cawangan', 'required') . st_err($errors, 'branch_id') . '</label>'
        . '<label>Peranan' . st_sel('role', ['staff' => 'Staf (frontdesk)', 'admin' => 'Admin cawangan'], (string) ($old['role'] ?? 'staff')) . st_err($errors, 'role') . '</label>'
        . st_in('ID login', 'username', $old, $errors, 'text', 'required minlength="3" maxlength="64" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="cth. kaunter.cheras"')
        . '<label>Kata laluan<input type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password">' . st_err($errors, 'password') . '</label>'
        . '<label>Sahkan kata laluan<input type="password" name="confirm" required minlength="8" maxlength="72" autocomplete="new-password"></label></div>'
        . '<p class="muted small">Kata laluan staf minimum 8 aksara; admin cawangan minimum 12. Akaun kongsi: kata laluan boleh ditukar semula oleh owner di profil.</p>'
        . '<button type="submit" class="fm-big-btn">Cipta akaun kaunter</button></form>';
}

function st_profile(array $p, string $tab, array $branches, array $old = [], array $errors = [], string $notice = '', string $message = ''): string {
    $tabs = fm_staff_sections();
    // Akaun kaunter cawangan (nama "Kaunter <cawangan>"): hanya Maklumat peribadi, Kontak (daripada Tetapan) dan Akses.
    $counter = ($p['branch_name'] ?? '') !== '' && ($p['full_name'] ?? '') === 'Kaunter ' . $p['branch_name'];
    if ($counter) $tabs = array_intersect_key($tabs, array_flip(['personal', 'contact', 'access']));
    $u = (string) $p['username'];
    $base = 'staff.php?u=' . rawurlencode($u);
    $h = '<p><a class="fm-back" href="staff.php">&larr; Senarai staf</a></p><div class="fm-thead"><h2>' . fe($p['full_name'] ?? $u) . '</h2>'
        . ((int) $p['active'] === 1 ? '<span class="fm-pill fm-ok">Aktif</span>' : '<span class="fm-pill fm-bad">Disekat</span>')
        . '<span class="fm-tech">' . fe(($p['branch_name'] ?? 'Tiada cawangan') . ' · ' . ($GLOBALS['st_pos_all'][$p['position'] ?? ''] ?? FmStaffProfiles::ROLES[$p['role']])) . '</span>'
        . '<a class="btn ghost fm-print-link" href="' . fe($base . '&print=1') . '">Cetak rekod</a>'
        . '</div><nav class="fm-rtabs fm-htabs" aria-label="Profil staf">';
    foreach ($tabs as $k => $label) $h .= '<a href="' . fe($base . '&section=' . $k) . '"' . ($k === $tab ? ' class="is-on" aria-current="page"' : '') . '>' . fe($label) . '</a>';
    $h .= '</nav>' . ($notice !== '' ? '<p class="fm-notice" role="status">' . fe($notice) . '</p>' : '') . ($message !== '' ? '<p class="error" role="alert">' . fe($message) . '</p>' : '');
    $csrf = '<input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="username" value="' . fe($u) . '">';
    if ($tab === 'access') {
        $h .= '<section class="panel fm-card"><h3>Akaun login</h3><p>ID login: <strong>@' . fe($u) . '</strong> · ' . fe(FmStaffProfiles::ROLES[$p['role']]) . '</p>'
            . '<form method="post" action="staff.php" class="inline">' . $csrf . '<label class="grow">Cawangan' . st_sel('branch_id', st_branch_opts($branches), (string) ($p['branch_id'] ?? '')) . '</label><button class="ghost" type="submit" name="action" value="branch">Tukar cawangan</button></form>'
            . '<form method="post" action="staff.php" class="inline">' . $csrf . '<button class="ghost" type="submit" name="action" value="' . ((int) $p['active'] === 1 ? 'disable">Sekat akaun' : 'enable">Aktifkan akaun') . '</button></form></section>'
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
    $v = $old ?: [
        'full_name' => $p['full_name'] ?? '', 'ic' => $p['ic'] ?? '', 'dob' => $p['dob'] ?? '', 'gender' => $p['gender'] ?? '', 'marital' => $p['marital'] ?? '', 'nationality' => $p['nationality'] ?? '',
        'position' => $p['position'] ?? '', 'employment_type' => $p['employment_type'] ?? '', 'start_date' => $p['start_date'] ?? '', 'appointed_date' => $p['appointed_date'] ?? '',
        'postcode' => $p['postcode'] ?? '', 'state' => $p['state'] ?? '',
        'allowance' => st_rm(isset($p['allowance_sen']) ? (int) $p['allowance_sen'] : null), 'attendance_allowance' => st_rm(isset($p['attendance_allowance_sen']) ? (int) $p['attendance_allowance_sen'] : null),
        'phone' => $p['phone'] ?? '', 'email' => $p['email'] ?? '', 'address' => $p['address'] ?? '', 'emergency_name' => $p['emergency_name'] ?? '', 'emergency_phone' => $p['emergency_phone'] ?? '',
        'bank_name' => $p['bank_name'] ?? '', 'bank_acc' => $p['bank_acc'] ?? '', 'salary' => $p['salary_sen'] !== null ? number_format((int) $p['salary_sen'] / 100, 2, '.', '') : '',
        'commission' => $p['commission_bp'] !== null ? rtrim(rtrim(number_format((int) $p['commission_bp'] / 100, 2, '.', ''), '0'), '.') : '', 'epf_no' => $p['epf_no'] ?? '', 'socso_no' => $p['socso_no'] ?? '',
        'edu_level' => $p['edu_level'] ?? '', 'edu_institution' => $p['edu_institution'] ?? '', 'edu_field' => $p['edu_field'] ?? '', 'edu_year' => (string) ($p['edu_year'] ?? ''),
    ];
    $sel = fn (string $label, string $name, array $opts) => '<label>' . fe($label) . st_sel($name, $opts, (string) ($v[$name] ?? ''), '-') . st_err($errors, $name) . '</label>';
    $fields = match ($tab) {
        'personal' => st_in('Nama penuh', 'full_name', $v, $errors, 'text', 'required maxlength="120"') . st_in('No. IC', 'ic', $v, $errors, 'text', 'maxlength="14"')
            . st_in('Tarikh lahir', 'dob', $v, $errors, 'date') . $sel('Jantina', 'gender', FmStaffProfiles::GENDERS) . $sel('Status perkahwinan', 'marital', FmStaffProfiles::MARITAL)
            . st_in('Warganegara', 'nationality', $v, $errors, 'text', 'maxlength="40"')
            . '<label>Umur<input type="text" value="' . fe(($a = FmStaffProfiles::age($p['dob'] ?? null, $p['ic'] ?? null)) === null ? '-' : $a . ' tahun') . '" readonly disabled><span class="muted small">Dikira dari tarikh lahir atau No. IC</span></label>',
        'employment' => $sel('Jawatan', 'position', $GLOBALS['st_pos'] + (isset($GLOBALS['st_pos_all'][$v['position'] ?? '']) ? [$v['position'] => $GLOBALS['st_pos_all'][$v['position']]] : [])) . $sel('Jenis pekerjaan', 'employment_type', FmStaffProfiles::EMPLOYMENT) . st_in('Tarikh sertai', 'start_date', $v, $errors, 'date') . st_in('Tarikh lantikan', 'appointed_date', $v, $errors, 'date'),
        'contact' => st_in('No. telefon', 'phone', $v, $errors, 'tel', 'maxlength="20"') . st_in('E-mel', 'email', $v, $errors, 'email', 'maxlength="120"')
            . st_in('Alamat', 'address', $v, $errors, 'text', 'maxlength="255"') . st_in('Poskod', 'postcode', $v, $errors, 'text', 'maxlength="5" inputmode="numeric"')
            . $sel('Negeri', 'state', array_combine(FmStaffProfiles::STATES, FmStaffProfiles::STATES)) . st_in('Waris kecemasan', 'emergency_name', $v, $errors, 'text', 'maxlength="120"') . st_in('Telefon waris', 'emergency_phone', $v, $errors, 'tel', 'maxlength="20"'),
        'payroll' => st_in('Bank', 'bank_name', $v, $errors, 'text', 'maxlength="40" placeholder="cth. Maybank"') . st_in('No. akaun', 'bank_acc', $v, $errors, 'text', 'maxlength="24" inputmode="numeric"')
            . st_in('Gaji pokok (RM)', 'salary', $v, $errors, 'text', 'inputmode="decimal"') . st_in('Elaun (RM)', 'allowance', $v, $errors, 'text', 'inputmode="decimal"')
            . st_in('Elaun kehadiran (RM)', 'attendance_allowance', $v, $errors, 'text', 'inputmode="decimal"') . st_in('Komisen repair (%)', 'commission', $v, $errors, 'text', 'inputmode="decimal"')
            . st_in('No. KWSP', 'epf_no', $v, $errors, 'text', 'maxlength="20"') . st_in('No. PERKESO', 'socso_no', $v, $errors, 'text', 'maxlength="20"'),
        default => $sel('Tahap pendidikan', 'edu_level', FmStaffProfiles::EDU) . st_in('Institusi', 'edu_institution', $v, $errors, 'text', 'maxlength="120"')
            . st_in('Bidang', 'edu_field', $v, $errors, 'text', 'maxlength="120"') . st_in('Tahun tamat', 'edu_year', $v, $errors, 'number', 'min="1950" max="2100"'),
    };
    $h .= ($tab === 'payroll' ? '<p class="muted small">Hanya owner boleh lihat tab ini. No. akaun dan No. IC disimpan secara encrypted.</p>' : '')
        . '<form class="panel fm-card" method="post" action="staff.php">' . $csrf . '<input type="hidden" name="do" value="profile"><input type="hidden" name="tab" value="' . fe($tab) . '">'
        . ($errors ? '<p class="error" role="alert">Sila betulkan ralat di bawah.</p>' : '') . '<div class="fm-form-grid">' . $fields . '</div><button type="submit" class="fm-big-btn">Simpan</button></form>';
    if ($tab === 'employment') {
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
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Rekod staf <?=e((string) ($p['full_name'] ?? $p['username']))?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.119.2-point-tab"></head><body class="fm-rec-body">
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

try {
    $pdo = db();
    $actor = current_user($pdo);
    if (!$actor) redirect('index.php');
    if (!can_manage_staff($actor)) fail_page(403);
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
        if ($do === 'create') {
            $res = $svc->create($actor, $in);
            if (!$res['ok']) { http_response_code(422); unset($in['password'], $in['confirm']); st_page($actor, 'Staf baru', st_new($branches, $in, $res['errors'])); }
            $_SESSION['staff_notice'] = 'Staf baru dicipta.';
            redirect('staff.php?u=' . rawurlencode($res['username']));
        }
        if ($do === 'counter') {
            $res = $svc->createCounter($actor, $in);
            if (!$res['ok']) { http_response_code(422); unset($in['password'], $in['confirm']); st_page($actor, 'Akaun kaunter', st_counter($branches, $in, $res['errors'])); }
            $_SESSION['staff_notice'] = 'Akaun kaunter dicipta.';
            redirect('staff.php?u=' . rawurlencode($res['username']));
        }
        if ($do === 'position') {
            $res = $svc->savePosition($actor, ctype_digit(st_str($_POST, 'id', 9)) ? (int) $_POST['id'] : 0, st_str($_POST, 'name', 60), st_str($_POST, 'sort', 6), st_str($_POST, 'active', 1) === '1' || st_str($_POST, 'id', 9) === '0');
            if (!$res['ok']) { http_response_code(422); st_page($actor, 'Jawatan', st_positions($svc->positionRows($actor), '', $res['error'])); }
            $_SESSION['staff_notice'] = 'Jawatan disimpan.';
            redirect('staff.php?view=positions');
        }
        if ($do === 'techlevel' && ($actor['role'] ?? '') === 'owner') {
            $tu = st_str($_POST, 'username', 64);
            $tp = $tu !== '' ? $svc->find($actor, strtolower($tu)) : null;
            if ($tp !== null && isset(FmStaffPoints::LEVELS[st_str($_POST, 'level', 6)])) {
                FmStaffPoints::setLevel($pdo, (int) $tp['id'], st_str($_POST, 'level', 6));
            }
            $_SESSION['staff_notice'] = 'Tahap tech disimpan.';
            redirect('staff.php?u=' . rawurlencode(strtolower(st_str($_POST, 'username', 64))) . '&section=employment');
        }
        $username = st_str($_POST, 'username', 64);
        $p = $username !== '' ? $svc->find($actor, strtolower($username)) : null;
        if ($p === null) { http_response_code(404); st_page($actor, 'Tidak dijumpai', '<p class="muted">Staf tidak dijumpai.</p>'); }
        if ($do === 'profile') {
            $tab = st_str($_POST, 'tab', 20);
            $res = $svc->save($actor, (string) $p['username'], $tab, $in);
            if (!$res['ok']) { http_response_code(422); st_page($actor, (string) ($p['full_name'] ?? $p['username']), st_profile($p, isset(FmStaffProfiles::TABS[$tab]) ? $tab : 'personal', $branches, $in, $res['errors'])); }
            $_SESSION['staff_notice'] = 'Profil disimpan.';
            redirect('staff.php?u=' . rawurlencode((string) $p['username']) . '&section=' . $tab);
        }
        try {
            staff_manage($pdo, $actor, $in);
            $_SESSION['staff_notice'] = 'Perubahan akaun berjaya.';
            redirect('staff.php?u=' . rawurlencode((string) $p['username']) . '&section=access');
        } catch (InvalidArgumentException $ex) {
            http_response_code(400);
            st_page($actor, (string) ($p['full_name'] ?? $p['username']), st_profile($p, 'access', $branches, [], [], '', $ex->getMessage()));
        }
    }

    if (st_str($_GET, 'view', 20) === 'positions') st_page($actor, 'Jawatan', st_positions($svc->positionRows($actor), $notice, ''));
    if (isset($_GET['new']) && isset($_GET['kaunter'])) st_page($actor, 'Akaun kaunter', st_counter($branches, ['branch_id' => st_str($_GET, 'branch', 9)]));
    if (isset($_GET['new'])) st_page($actor, 'Staf baru', st_new($branches));
    if (($actor['role'] ?? '') === 'owner' && st_str($_GET, 'view', 20) === 'pointdetail' && isset($_GET['u'])) {
        $pp = is_string($_GET['u']) ? $svc->find($actor, strtolower(mb_substr($_GET['u'], 0, 64))) : null;
        if ($pp === null) { http_response_code(404); st_page($actor, 'Tidak dijumpai', '<p class="muted">Staf tidak dijumpai.</p>', 'staff_point'); }
        $pym = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', st_str($_GET, 'm', 7)) === 1 && st_str($_GET, 'm', 7) <= date('Y-m') ? st_str($_GET, 'm', 7) : date('Y-m');
        $plv = FmStaffPoints::levels($pdo)[(int) $pp['id']] ?? 'lama';
        st_page($actor, 'Point ' . (string) ($pp['full_name'] ?? $pp['username']), st_pointmonth($pp, $pym, FmStaffPoints::days($pdo, (int) $pp['id'], $pym), $plv, st_str($_GET, 'tab', 8)), 'staff_point');
    }
    if (isset($_GET['u'])) {
        $p = is_string($_GET['u']) ? $svc->find($actor, strtolower(mb_substr($_GET['u'], 0, 64))) : null;
        if ($p === null) { http_response_code(404); st_page($actor, 'Tidak dijumpai', '<p class="muted">Staf tidak dijumpai.</p>'); }
        if (isset($_GET['print'])) st_print($p);
        $tab = fm_section($_GET['section'] ?? null, fm_staff_sections(), 'personal');
        if ($tab === null) { http_response_code(404); exit; }
        st_page($actor, (string) ($p['full_name'] ?? $p['username']), st_profile($p, $tab, $branches, [], [], $notice));
    }
    $f = ['q' => st_str($_GET, 'q', 60), 'branch' => ctype_digit(st_str($_GET, 'branch', 9)) ? (int) $_GET['branch'] : 0, 'position' => isset($GLOBALS['st_pos_all'][st_str($_GET, 'position', 20)]) ? st_str($_GET, 'position', 20) : ''];
    $pointView = ($actor['role'] ?? '') === 'owner' && ($_GET['view'] ?? '') === 'point';
    $ym = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', st_str($_GET, 'm', 7)) === 1 && st_str($_GET, 'm', 7) <= date('Y-m') ? st_str($_GET, 'm', 7) : date('Y-m');
    $pts = $pointView ? FmStaffPoints::month($pdo, $ym) : [];
    st_page($actor, $pointView ? 'Point staf' : 'Senarai staf', st_list(staff_list($pdo, $actor, $f), $f, $branches, $notice, $GLOBALS['st_pos_all'], $pointView, $pts, $ym), $pointView ? 'staff_point' : 'staff');
} catch (Throwable $ex) {
    error_log('Fix Mobile testing staff management unavailable: ' . $ex::class);
    fail_page(503);
}
