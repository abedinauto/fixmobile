<?php
declare(strict_types=1);
// V2.151 Cuti staf: staf/admin mohon untuk diri sendiri; owner lulus/tolak.
require dirname(__DIR__) . '/private/staff.php';
require_once dirname(__DIR__) . '/private/attendance.php';
require_once dirname(__DIR__) . '/private/repair-pages.php';
date_default_timezone_set('Asia/Kuala_Lumpur');
web_start();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) { http_response_code(405); exit; }

function lv_str(array $src, string $k, int $max = 60): string { return is_string($src[$k] ?? null) ? mb_substr(trim($src[$k]), 0, $max) : ''; }
function lv_err(array $e, string $k): string { return isset($e[$k]) ? '<span class="error">' . fe($e[$k]) . '</span>' : ''; }
function lv_pill(string $st): string { return '<span class="fm-pill fm-st fm-st-' . fe($st) . '">' . fe(FmStaffRequests::STATUSES[$st] ?? $st) . '</span>'; }
function lv_date(string $d): string { return date('d/m/Y', strtotime($d)); }
function lv_range(array $r): string { return $r['start_date'] === $r['end_date'] ? lv_date((string) $r['start_date']) : lv_date((string) $r['start_date']) . ' - ' . lv_date((string) $r['end_date']); }
function lv_page(array $u, string $title, string $body, string $tab): never {
    $owner = FmStaffRequests::canDecide($u);
    $tabs = !$owner && FmStaffRequests::canQuota($u) ? ['mine' => ['leave.php', 'Cuti saya'], 'quota' => ['leave.php?view=quota', 'Baki cuti staf']] : ($owner ? ['pending' => ['leave.php', 'Menunggu'], 'approved' => ['leave.php?status=approved', 'Diluluskan'], 'all' => ['leave.php?status=all', 'Semua'], 'quota' => ['leave.php?view=quota', 'Baki cuti staf']] : []);
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><title><?=e($title)?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.362-menu-hitam-kuning"><script src="fm.js?v=2.318-hr-tambah" defer></script></head><body>
<?php fm_shell_start($u, 'leave', 'Cuti staf / ' . $title); ?><div class="fm-repair fm-inv fm-adv fm-leave<?=$owner ? ' fm-claim' : ''?>"><?php if ($tabs): ?><nav class="fm-rtabs" aria-label="Cuti staf"><?php foreach ($tabs as $k => [$url, $label]): ?><a href="<?=e($url)?>"<?=$k === $tab ? ' class="is-on" aria-current="page"' : ''?>><?=e($label)?></a><?php endforeach; ?></nav><?php endif; ?><?=$body?></div><?php fm_shell_end(); ?></body></html><?php
    exit;
}
function lv_back(string $b): string { return preg_match('/^leave\.php(\?[A-Za-z0-9=&_%+.\-]*)?$/', $b) ? $b : 'leave.php'; }
function lv_table(array $rows, bool $owner, string $back = 'leave.php'): string {
    if (!$rows) return '<p class="muted">Tiada permohonan.</p>';
    // Staf: jadual padat (tarikh jadi pautan butiran) supaya muat dalam kad sebelah borang.
    $h = '<div class="fm-table-wrap fm-adv-wrap"><table class="fm-list fm-adv-list' . ($owner ? '' : ' fm-leave-mini') . '"><thead><tr>' . ($owner ? '<th>No.</th><th>Dimohon</th><th>Staf</th>' : '') . ($owner ? '<th>Tarikh</th><th>Kategori</th>' : '<th>Tarikh &amp; kategori</th>') . '<th>Hari</th>' . ($owner ? '<th>Sebab</th>' : '') . '<th>Status</th>' . ($owner ? '<th>Tindakan</th>' : '<th></th>') . '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $link = '<a class="fm-tno" href="leave.php?id=' . (int) $r['id'] . '">';
        $h .= '<tr class="fm-st-row fm-st-' . fe($r['status']) . '">'
            . ($owner ? '<td>' . $link . fe(FmLeaves::no($r)) . '</a></td>' . '<td class="fm-lv-when">' . fe(date('d/m/Y', strtotime((string) $r['created_at']))) . '<span class="muted small">' . fe(date('H:i', strtotime((string) $r['created_at']))) . '</span></td>' . '<td><strong>' . fe($r['full_name']) . '</strong><span class="muted small">' . fe($r['branch_name'] ?? '-') . '</span></td><td>' . fe(lv_range($r)) . '</td>' : '<td>' . $link . fe(lv_range($r)) . '</a><span class="muted small">' . fe(FmLeaves::CATS[$r['category']] ?? $r['category']) . '</span></td>')
            . ($owner ? '<td>' . fe(FmLeaves::CATS[$r['category']] ?? $r['category']) . '</td>' : '') . '<td>' . (int) $r['days'] . '</td>' . ($owner ? '<td class="fm-lv-why">' . fe((string) $r['reason']) . '</td>' : '') . '<td>' . lv_pill((string) $r['status']) . '</td>'
            . '<td>' . ($owner ? lv_actions($r) : lv_cancel_btn($r)) . '</td></tr>';
    }
    $h .= '</tbody></table></div>';
    if ($owner) foreach ($rows as $r) $h .= lv_modals($r, $back);
    else foreach ($rows as $r) $h .= lv_cancel_dialog($r, $back);
    return $h;
}
/** Staf: butang batal hanya untuk permohonan sendiri berstatus Menunggu. */
function lv_cancel_btn(array $r): string {
    if ($r['status'] !== 'pending') return '';
    return '<button type="button" class="fm-act fm-act-no" data-fm-open="lvc-' . (int) $r['id'] . '" title="Batal permohonan" aria-label="Batal permohonan ' . fe(FmLeaves::no($r)) . '">&#10005;</button>';
}
function lv_cancel_dialog(array $r, string $back): string {
    if ($r['status'] !== 'pending') return '';
    $id = (int) $r['id'];
    return '<dialog class="fm-modal fm-rc-modal fm-st-dlg" id="lvc-' . $id . '" aria-label="Batal permohonan cuti"><form method="post" action="leave.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back" value="' . fe($back) . '">'
        . '<div class="fm-st-warn"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 2 21h20L12 3zM12 10v5M12 18v.01"/></svg></div><h3>Batalkan permohonan?</h3>'
        . '<p><strong>' . fe(FmLeaves::no($r)) . '</strong><br><span class="muted small">' . fe(lv_range($r)) . ' · ' . fe(FmLeaves::CATS[$r['category']] ?? $r['category']) . '</span></p><p class="muted small">Status bertukar kepada Dibatalkan. Anda perlu hantar permohonan baharu jika mahu cuti semula.</p>'
        . '<div class="fm-btn-row"><button class="fm-btn-no" type="submit" name="do" value="cancel">Ya, batal</button><button type="button" class="ghost" data-fm-close>Tutup</button></div></form></dialog>';
}
/** Ikon tindakan owner; setiap ikon membuka pop-up pada halaman yang sama. */
function lv_actions(array $r): string {
    $id = (int) $r['id'];
    $no = fe(FmLeaves::no($r));
    $btn = static fn (string $cls, string $dlg, string $title, string $label) => '<button type="button" class="fm-act ' . $cls . '" data-fm-open="' . $dlg . '-' . $id . '" title="' . $title . '" aria-label="' . $title . ' ' . $no . '">' . $label . '</button>';
    $h = '<div class="fm-acts">';
    if ($r['status'] === 'pending') $h .= $btn('fm-act-ok', 'lvd', 'Lulus', '&#10003;') . $btn('fm-act-no', 'lvr', 'Tolak', '&#10005;');
    if (in_array($r['status'], ['pending', 'approved', 'rejected'], true)) $h .= $btn('fm-act-edit', 'lve', 'Edit', '&#9998;');
    if (in_array($r['status'], ['pending', 'approved', 'rejected', 'cancelled'], true)) $h .= $btn('fm-act-del', 'lvx', 'Padam', '&#128465;');
    return $h . '</div>';
}
/** Pop-up: butiran, lulus, tolak, edit, padam. */
function lv_modals(array $r, string $back): string {
    $id = (int) $r['id'];
    $f = '<input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back" value="' . fe($back) . '">';
    $head = static fn (string $t) => '<div class="fm-thead"><h3>' . fe($t) . ' ' . fe(FmLeaves::no($r)) . ' · ' . fe($r['full_name']) . '</h3>' . lv_pill((string) $r['status']) . '</div>';
    $dlg = static fn (string $key, string $body, string $title) => '<dialog class="fm-modal fm-rc-modal" id="' . $key . '-' . (int) $r['id'] . '" aria-label="' . fe($title) . '">' . $body . '</dialog>';
    $close = '<button type="button" class="ghost" data-fm-close>Tutup</button>';
    $row = static fn (string $k, string $v) => '<dt>' . fe($k) . '</dt><dd>' . $v . '</dd>';
    $dl = '<dl class="fm-rc-dl">' . $row('Cawangan', fe($r['branch_name'] ?? '-')) . $row('No. telefon', fe($r['phone'] ?: '-')) . $row('Kategori', fe(FmLeaves::CATS[$r['category']] ?? $r['category']))
        . $row('Tarikh', fe(lv_range($r))) . $row('Jumlah', (int) $r['days'] . ' hari') . $row('Dimohon', fe(date('d/m/Y H:i', strtotime((string) $r['created_at'])))) . $row('Sebab', fe((string) $r['reason'])) . ($r['decision_note'] ? $row('Catatan', fe((string) $r['decision_note'])) : '') . '</dl>';
    $h = '';
    if ($r['status'] === 'pending') {
        $h .= $dlg('lvd', $head('Lulus') . $dl . '<form method="post" action="leave.php">' . $f . '<label>Catatan (pilihan)<input name="note" maxlength="255"></label><div class="fm-btn-row"><button type="submit" name="do" value="approve">Lulus</button>' . $close . '</div></form>', 'Lulus')
            . $dlg('lvr', $head('Tolak') . $dl . '<form method="post" action="leave.php">' . $f . '<label>Sebab tolak (wajib)<input name="note" maxlength="255" required></label><div class="fm-btn-row"><button class="fm-btn-no" type="submit" name="do" value="reject">Tolak</button>' . $close . '</div></form>', 'Tolak');
    }
    if (in_array($r['status'], ['pending', 'approved', 'rejected'], true)) {
        $sel = '<select name="category" required>';
        foreach (FmLeaves::CATS as $k => $label) $sel .= '<option value="' . $k . '"' . ($r['category'] === $k ? ' selected' : '') . '>' . fe($label) . '</option>';
        $h .= $dlg('lve', $head('Edit') . '<form method="post" action="leave.php">' . $f . '<label>Kategori cuti' . $sel . '</select></label><div class="fm-form-grid"><label>Tarikh mula<input type="date" name="start_date" value="' . fe((string) $r['start_date']) . '" required></label><label>Tarikh akhir<input type="date" name="end_date" value="' . fe((string) $r['end_date']) . '" required></label></div>'
            . '<label>Sebab<textarea name="reason" rows="3" maxlength="255" required>' . fe((string) $r['reason']) . '</textarea></label><p class="muted small">Status kekal ' . fe(FmStaffRequests::STATUSES[$r['status']]) . '. Jumlah hari dikira semula.</p><div class="fm-btn-row"><button type="submit" name="do" value="edit">Simpan</button>' . $close . '</div></form>', 'Edit');
    }
    if (in_array($r['status'], ['pending', 'approved', 'rejected', 'cancelled'], true)) {
        $h .= $dlg('lvx', $head('Padam') . '<form method="post" action="leave.php">' . $f . '<p class="muted small">Rekod disimpan sebagai "Dipadam" untuk audit.</p><label>Sebab (pilihan)<input name="note" maxlength="120"></label><div class="fm-btn-row"><button class="fm-btn-no" type="submit" name="do" value="delete">Ya, padam</button>' . $close . '</div></form>', 'Padam');
    }
    return $h;
}
function lv_form(array $me, array $old = [], array $errors = []): string {
    $v = $old + ['category' => '', 'start_date' => '', 'end_date' => '', 'reason' => ''];
    $today = new DateTimeImmutable('today');
    $sel = '<select name="category" required><option value="">Pilih</option>';
    foreach (FmLeaves::CATS as $k => $label) $sel .= '<option value="' . $k . '"' . ($v['category'] === $k ? ' selected' : '') . '>' . fe($label) . '</option>';
    $min = $today->modify('-30 days')->format('Y-m-d');
    $off = class_exists('FmAttPro') ? FmAttPro::leaveOffDays(db(), (int) $me['id'], $min, 460) : [];
    return '<form class="panel fm-card" method="post" action="leave.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><h3>Mohon cuti</h3><p class="muted small">Tarikh dan masa permohonan direkodkan automatik semasa dihantar.</p>'
        . ($errors ? '<p class="error" role="alert">Sila betulkan ralat di bawah.</p>' : '')
        . '<div class="fm-form-grid"><label>Nama<input value="' . fe($me['name']) . '" readonly tabindex="-1"></label><label>No. telefon<input value="' . fe($me['phone'] !== '' ? $me['phone'] : '-') . '" readonly tabindex="-1"></label>'
        . '<label>Kategori cuti' . $sel . '</select>' . lv_err($errors, 'category') . '</label><span></span>'
        . '<label>Tarikh mula<input type="date" name="start_date" value="' . fe((string) $v['start_date']) . '" min="' . $min . '" required data-lv="start">' . lv_err($errors, 'start_date') . '</label>'
        . '<label>Tarikh akhir<input type="date" name="end_date" value="' . fe((string) $v['end_date']) . '" min="' . $min . '" required data-lv="end">' . lv_err($errors, 'end_date') . '</label>'
        . '<label>Jumlah hari bekerja<input data-lv="out" data-lv-off="' . fe(implode(',', $off)) . '" readonly tabindex="-1" placeholder="Auto"></label><span></span></div>'
        . '<label>Sebab<textarea name="reason" rows="3" maxlength="255" required placeholder="Nyatakan sebab dengan jelas supaya admin boleh semak">' . fe((string) $v['reason']) . '</textarea>' . lv_err($errors, 'reason') . '</label>'
        . '<button type="submit" name="do" value="submit" class="fm-big-btn">Hantar permohonan</button></form>';
}
function lv_summary(array $s): string {
    $bal = FmLeaves::balance($s['quota'], $s['used']);
    $rows = '';
    foreach (FmLeaves::QUOTA_CATS as $c) {
        $q = ($s['quota'][$c] ?? 0);
        $rows .= '<tr><td>' . fe(FmLeaves::CATS[$c]) . '</td><td>' . $q . '</td><td>' . (int) ($s['used'][$c] ?? 0) . '</td><td class="' . ($bal[$c] < 0 ? 'fm-lv-neg' : 'fm-lv-pos') . '"><strong>' . $bal[$c] . '</strong></td></tr>';
    }
    return '<section class="panel fm-card"><h3>Baki cuti ' . fe(date('Y')) . '</h3><table class="fm-list fm-leave-mini"><thead><tr><th>Kategori</th><th>Kelayakan</th><th>Digunakan</th><th>Baki</th></tr></thead><tbody>' . $rows . '</tbody></table>'
        . '<p class="muted small">Kelayakan ditetapkan owner.' . ((int) $s['pending'] > 0 ? ' Permohonan menunggu: ' . (int) $s['pending'] . '.' : '') . '</p></section>';
}
/** Jadual baki cuti semua staf (owner); nama membuka pop-up tukar kelayakan. */
/** Butang halaman bernombor. $url(int $page) memberi URL. */
function lv_pager(int $page, int $pages, callable $url): string {
    if ($pages <= 1) return '';
    $show = array_unique(array_filter([1, $pages, $page - 2, $page - 1, $page, $page + 1, $page + 2], static fn (int $n) => $n >= 1 && $n <= $pages));
    sort($show);
    $h = '<nav class="fm-pager fm-lv-pager" aria-label="Halaman">' . ($page > 1 ? '<a class="btn ghost" href="' . fe($url($page - 1)) . '" aria-label="Sebelum">&lsaquo;</a>' : '<span class="btn ghost fm-off">&lsaquo;</span>');
    $prev = 0;
    foreach ($show as $n) {
        if ($prev && $n - $prev > 1) $h .= '<span class="muted">&hellip;</span>';
        $h .= $n === $page ? '<span class="btn fm-lv-cur" aria-current="page">' . $n . '</span>' : '<a class="btn ghost" href="' . fe($url($n)) . '">' . $n . '</a>';
        $prev = $n;
    }
    return $h . ($page < $pages ? '<a class="btn ghost" href="' . fe($url($page + 1)) . '" aria-label="Seterusnya">&rsaquo;</a>' : '<span class="btn ghost fm-off">&rsaquo;</span>') . '</nav>';
}
function lv_quota_table(array $rows, int $year, int $branchId = 0, int $page = 1): string {
    if (!$rows) return '<p class="muted">Tiada staf.</p>';
    $cell = static fn (int $n) => '<td class="' . ($n < 0 ? 'fm-lv-neg' : '') . '">' . $n . '</td>';
    $h = '<div class="fm-table-wrap fm-adv-wrap"><table class="fm-list fm-lv-quota"><thead><tr><th>Nama penuh</th><th>Tahunan</th><th>Tahunan diterima (' . $year . ')</th><th>Sakit</th><th>Lain Lain</th><th>Khas</th><th>Ganti</th><th>Warded</th><th>Bersalin</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $b = $r['balance']; $q = $r['quota'];
        $h .= '<tr><td><button type="button" class="fm-lv-name" data-fm-open="lq-' . (int) $r['id'] . '">' . fe($r['full_name']) . '</button></td>'
            . $cell($b['tahunan']) . '<td>' . (int) ($q['tahunan'] ?? 0) . '</td>'
            . $cell($b['sakit']) . $cell($b['lain']) . $cell($b['khas']) . $cell($b['ganti']) . $cell($b['warded']) . $cell($b['bersalin']) . '</tr>';
    }
    $h .= '</tbody></table></div>';
    $labels = ['tahunan' => 'Tahunan', 'sakit' => 'Sakit', 'lain' => 'Lain Lain', 'khas' => 'Khas', 'ganti' => 'Ganti', 'warded' => 'Warded', 'bersalin' => 'Bersalin'];
    foreach ($rows as $r) {
        $id = (int) $r['id'];
        $h .= '<dialog class="fm-modal fm-lv-modal" id="lq-' . $id . '" aria-label="Kelayakan cuti ' . fe($r['full_name']) . '"><div class="fm-thead"><h3>' . fe($r['full_name']) . '</h3><span class="muted">Kelayakan cuti ' . $year . '</span></div>'
            . '<form method="post" action="leave.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="do" value="quota"><input type="hidden" name="user_id" value="' . $id . '"><input type="hidden" name="year" value="' . $year . '"><input type="hidden" name="branch" value="' . $branchId . '"><input type="hidden" name="page" value="' . $page . '"><table class="fm-list fm-lv-edit"><thead><tr><th>Kategori</th><th>Kelayakan (hari)</th><th>Digunakan</th><th>Baki</th></tr></thead><tbody>';
        foreach ($labels as $c => $label) {
            $bal = (int) $r['balance'][$c];
            $h .= '<tr><td>' . fe($label) . '</td><td><input name="q_' . $c . '" type="number" min="0" max="' . FmLeaves::MAX_QUOTA . '" step="1" inputmode="numeric" value="' . (int) ($r['quota'][$c] ?? 0) . '" aria-label="' . fe($label) . '"></td><td>' . (int) ($r['used'][$c] ?? 0) . '</td><td class="' . ($bal < 0 ? 'fm-lv-neg' : '') . '">' . $bal . '</td></tr>';
        }
        $h .= '</tbody></table><div class="fm-btn-row"><button type="submit">Simpan</button><button type="button" class="ghost" data-fm-close>Batal</button></div></form></dialog>';
    }
    return $h;
}
function lv_detail(array $u, array $r, string $error = ''): string {
    $owner = FmStaffRequests::canDecide($u);
    $csrf = '<input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="id" value="' . (int) $r['id'] . '">';
    $row = fn (string $k, string $v) => '<dt>' . fe($k) . '</dt><dd>' . $v . '</dd>';
    $h = '<div class="fm-thead"><h2>' . fe(FmLeaves::no($r)) . '</h2>' . lv_pill((string) $r['status']) . '</div>' . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
        . '<section class="panel fm-card fm-narrow"><dl>' . $row('Nama', fe($r['full_name'])) . $row('Cawangan', fe($r['branch_name'] ?? '-')) . $row('No. telefon', fe($r['phone'] ?: '-'))
        . $row('Kategori', fe(FmLeaves::CATS[$r['category']] ?? $r['category'])) . $row('Tarikh', fe(lv_range($r))) . $row('Jumlah', (int) $r['days'] . ' hari') . $row('Sebab', fe((string) $r['reason']))
        . $row('Dihantar', fe(date('d/m/Y H:i', strtotime((string) $r['created_at'])))) . ($r['decided_at'] ? $row('Keputusan', fe(date('d/m/Y H:i', strtotime((string) $r['decided_at']))) . ($r['decision_note'] ? ' · ' . fe($r['decision_note']) : '')) : '') . '</dl></section>';
    if ($owner && $r['status'] === 'pending') {
        $h .= '<form class="panel fm-card fm-narrow" method="post" action="leave.php">' . $csrf . '<h3>Keputusan</h3><label>Catatan (wajib jika tolak)<input name="note" maxlength="255"></label><div class="fm-btn-row"><button type="submit" name="do" value="approve">Lulus</button><button class="fm-btn-no" type="submit" name="do" value="reject">Tolak</button></div></form>';
    }
    if ($owner && in_array($r['status'], ['pending', 'approved', 'rejected', 'cancelled'], true)) {
        $h .= '<form class="panel fm-card fm-narrow" method="post" action="leave.php">' . $csrf . '<h3>Padam permohonan</h3><p class="muted small">Rekod disimpan sebagai "Dipadam" untuk audit.</p><label>Sebab (pilihan)<input name="note" maxlength="120"></label><button class="fm-btn-no" type="submit" name="do" value="delete">Padam</button></form>';
    }
    if (!$owner && $r['status'] === 'pending') $h .= '<form class="fm-narrow" method="post" action="leave.php">' . $csrf . '<button class="ghost" type="submit" name="do" value="cancel">Batal permohonan</button></form>';
    return '<p><a class="fm-back" href="leave.php">&larr; Senarai</a></p>' . $h;
}

try {
    $pdo = db();
    $u = current_user($pdo);
    if (!$u) redirect('index.php');
    $svc = new FmLeaves($pdo);
    $owner = FmStaffRequests::canDecide($u);
    if (!$owner && !FmStaffRequests::canRequest($u)) fail_page(403);
    $notice = (string) ($_SESSION['leave_notice'] ?? '');
    unset($_SESSION['leave_notice']);
    $me = static function () use ($pdo, $u): array {
        $q = $pdo->prepare('SELECT full_name, phone FROM fm_v2_staff_profiles WHERE user_id = ?');
        $q->execute([(int) $u['id']]);
        $p = $q->fetch() ?: [];
        return ['id' => (int) $u['id'], 'name' => (string) (($p['full_name'] ?? '') ?: $u['username']), 'phone' => (string) ($p['phone'] ?? '')];
    };

    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        $do = lv_str($_POST, 'do', 8);
        $in = array_map(static fn ($v) => is_string($v) ? $v : '', $_POST);
        if ($do === 'submit') {
            if (!FmStaffRequests::canRequest($u)) fail_page(403);
            $res = $svc->submit($u, $in);
            if (!$res['ok']) { http_response_code(422); lv_page($u, 'Mohon cuti', '<div class="fm-leave-grid">' . lv_form($me(), $in, $res['errors']) . '<div>' . lv_summary($svc->summary($u)) . '</div></div>', ''); }
            $_SESSION['leave_notice'] = 'Permohonan cuti dihantar. Owner akan semak.';
            redirect('leave.php?id=' . $res['id']);
        }
        if ($do === 'quota') {
            if (!FmStaffRequests::canQuota($u)) fail_page(403);
            $yr = ctype_digit(lv_str($_POST, 'year', 4)) ? (int) $_POST['year'] : 0;
            $uid = ctype_digit(lv_str($_POST, 'user_id', 12)) ? (int) $_POST['user_id'] : 0;
            $vals = [];
            foreach (FmLeaves::QUOTA_CATS as $c) $vals[$c] = $in['q_' . $c] ?? '';
            $res = $svc->setQuota($u, $uid, $yr, $vals);
            $_SESSION['leave_notice'] = $res['ok'] ? 'Kelayakan cuti disimpan.' : (string) $res['error'];
            redirect('leave.php?view=quota&year=' . $yr . (ctype_digit(lv_str($_POST, 'branch', 9)) && (int) $_POST['branch'] > 0 ? '&branch=' . (int) $_POST['branch'] : '') . (ctype_digit(lv_str($_POST, 'page', 5)) && (int) $_POST['page'] > 1 ? '&page=' . (int) $_POST['page'] : ''));
        }
        $id = ctype_digit(lv_str($_POST, 'id', 12)) ? (int) $_POST['id'] : 0;
        $back = lv_str($_POST, 'back', 300);
        $res = $do === 'edit' ? $svc->edit($u, $id, $in) : $svc->act($u, $id, $do, lv_str($_POST, 'note', 255));
        if (!$res['ok']) {
            $r = $svc->find($u, $id);
            if ($r === null) { http_response_code(404); lv_page($u, 'Tidak dijumpai', '<p class="muted">Permohonan tidak dijumpai.</p>', ''); }
            http_response_code(422);
            lv_page($u, FmLeaves::no($r), lv_detail($u, $r, (string) $res['error']), '');
        }
        $_SESSION['leave_notice'] = ['approve' => 'Cuti diluluskan.', 'reject' => 'Cuti ditolak.', 'cancel' => 'Permohonan dibatalkan.', 'delete' => 'Permohonan dipadam.', 'edit' => 'Permohonan dikemas kini.'][$do] ?? 'Disimpan.';
        redirect($back !== '' ? lv_back($back) : ($do === 'delete' ? 'leave.php' : 'leave.php?id=' . $id));
    }

    $msg = $notice !== '' ? '<p class="fm-notice" role="status">' . fe($notice) . '</p>' : '';
    if (isset($_GET['id'])) {
        $r = ctype_digit(lv_str($_GET, 'id', 12)) ? $svc->find($u, (int) $_GET['id']) : null;
        if ($r === null) { http_response_code(404); lv_page($u, 'Tidak dijumpai', '<p class="muted">Permohonan tidak dijumpai.</p>', ''); }
        lv_page($u, FmLeaves::no($r), $msg . lv_detail($u, $r), '');
    }
    if (FmStaffRequests::canQuota($u) && lv_str($_GET, 'view', 5) === 'quota') {
        $cur = (int) date('Y');
        $year = ctype_digit(lv_str($_GET, 'year', 4)) && abs((int) $_GET['year'] - $cur) <= 1 ? (int) $_GET['year'] : $cur;
        $search = lv_str($_GET, 'q', 60);
        $branches = $svc->branches();
        $branch = (int) lv_str($_GET, 'branch', 9);
        if (!in_array($branch, array_map(fn ($b) => (int) $b['id'], $branches), true)) $branch = 0;
        $bo = '<option value="">Semua cawangan</option>';
        foreach ($branches as $b) $bo .= '<option value="' . (int) $b['id'] . '"' . ((int) $b['id'] === $branch ? ' selected' : '') . '>' . fe($b['name']) . '</option>';
        $yo = '';
        foreach ([$cur - 1, $cur, $cur + 1] as $y) $yo .= '<option value="' . $y . '"' . ($y === $year ? ' selected' : '') . '>' . $y . '</option>';
        $filter = '<form class="filters fm-adv-search" method="get" action="leave.php" data-fm-auto><input type="hidden" name="view" value="quota"><input type="search" name="q" placeholder="Cari nama staf" maxlength="60" value="' . fe($search) . '"><select name="branch" aria-label="Cawangan">' . $bo . '</select><select name="year" aria-label="Tahun">' . $yo . '</select><button type="submit">Tapis</button></form>';
        $all = $svc->balances($u, $year, $search, $branch);
        $per = 10;
        $pages = max(1, (int) ceil(count($all) / $per));
        $pg = ctype_digit(lv_str($_GET, 'page', 5)) ? min($pages, max(1, (int) $_GET['page'])) : 1;
        $pgUrl = static fn (int $n): string => 'leave.php?' . http_build_query(array_filter(['view' => 'quota', 'q' => $search, 'branch' => $branch ?: '', 'year' => $year, 'page' => $n > 1 ? $n : ''], static fn ($v) => $v !== ''));
        $qtable = lv_quota_table(array_slice($all, ($pg - 1) * $per, $per), $year, $branch, $pg) . lv_pager($pg, $pages, $pgUrl)
            . '<p class="muted small fm-lv-count">' . count($all) . ' staf</p>';
        lv_page($u, 'Baki cuti staf', $msg . '<h2>Baki cuti staf</h2><p class="muted small">Klik nama staf untuk menukar kelayakan cuti. Tahun baru: pilih tahun dan tetapkan jumlah baru, baki tahun lepas tidak dibawa. Baki = kelayakan - cuti diluluskan (boleh negatif).</p>' . $filter . $qtable, 'quota');
    }
    if ($owner) {
        $st = lv_str($_GET, 'status', 10);
        $status = isset(FmStaffRequests::STATUSES[$st]) || $st === 'all' ? $st : 'pending';
        $tab = in_array($status, ['pending', 'approved', 'all'], true) ? $status : '';
        $search = lv_str($_GET, 'q', 60);
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', lv_str($_GET, 'month', 7)) ? lv_str($_GET, 'month', 7) : '';
        $s = $svc->stats($u);
        $cards = '<div class="fm-mini-stats fm-inv-stats"><div class="fm-mini fm-st-card fm-st-pending"><span><span class="muted small">Menunggu keputusan</span><strong>' . $s['pending'] . '</strong></span></div>'
            . '<div class="fm-mini"><span><span class="muted small">Sedang bercuti hari ini</span><strong>' . $s['today'] . '</strong></span></div>'
            . '<div class="fm-mini"><span><span class="muted small">Cuti akan datang</span><strong>' . $s['upcoming'] . '</strong></span></div></div>';
        $so = '<option value="all">Semua status</option>';
        foreach (FmStaffRequests::STATUSES as $k => $label) $so .= '<option value="' . $k . '"' . ($k === $status ? ' selected' : '') . '>' . fe($label) . '</option>';
        $filter = '<form class="filters fm-adv-search" method="get" action="leave.php" data-fm-auto><input type="search" name="q" placeholder="Cari nama staf" maxlength="60" value="' . fe($search) . '"><select name="status" aria-label="Status">' . $so . '</select><input type="month" name="month" value="' . fe($month) . '" aria-label="Bulan"><button type="submit">Tapis</button></form>';
        lv_page($u, 'Permohonan staf', $msg . '<h2>Cuti staf</h2>' . $cards . $filter . lv_table($svc->list($u, $status === 'all' ? '' : $status, 0, $search, $month), true, 'leave.php?' . http_build_query(array_filter(['status' => $status, 'q' => $search, 'month' => $month], static fn ($v) => $v !== ''))), $tab);
    }
    lv_page($u, 'Mohon cuti', $msg . '<div class="fm-leave-grid">' . lv_form($me()) . '<div>' . lv_summary($svc->summary($u)) . '<section class="panel fm-card"><h3>Permohonan saya</h3>' . lv_table($svc->list($u), false) . '</section></div></div>', '');
} catch (Throwable $ex) {
    error_log('Fix Mobile testing leave unavailable: ' . $ex::class . ' ' . $ex->getMessage() . ' @' . $ex->getFile() . ':' . $ex->getLine());
    fail_page(503);
}
