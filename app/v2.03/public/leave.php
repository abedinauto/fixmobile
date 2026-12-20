<?php
declare(strict_types=1);
// V2.151 Cuti staf: staf/admin mohon untuk diri sendiri; owner lulus/tolak.
require dirname(__DIR__) . '/private/staff.php';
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
    $tabs = $owner ? ['pending' => ['leave.php', 'Menunggu'], 'approved' => ['leave.php?status=approved', 'Diluluskan'], 'all' => ['leave.php?status=all', 'Semua']] : [];
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=e($title)?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.151-cuti"><script src="fm.js?v=2.151-cuti" defer></script></head><body>
<?php fm_shell_start($u, 'leave', 'Cuti staf / ' . $title); ?><div class="fm-repair fm-inv fm-adv fm-leave"><?php if ($tabs): ?><nav class="fm-rtabs" aria-label="Cuti staf"><?php foreach ($tabs as $k => [$url, $label]): ?><a href="<?=e($url)?>"<?=$k === $tab ? ' class="is-on" aria-current="page"' : ''?>><?=e($label)?></a><?php endforeach; ?></nav><?php endif; ?><?=$body?></div><?php fm_shell_end(); ?></body></html><?php
    exit;
}
function lv_table(array $rows, bool $owner): string {
    if (!$rows) return '<p class="muted">Tiada permohonan.</p>';
    // Staf: jadual padat (tarikh jadi pautan butiran) supaya muat dalam kad sebelah borang.
    $h = '<div class="fm-table-wrap fm-adv-wrap"><table class="fm-list fm-adv-list' . ($owner ? '' : ' fm-leave-mini') . '"><thead><tr>' . ($owner ? '<th>No.</th><th>Staf</th>' : '') . ($owner ? '<th>Tarikh</th><th>Kategori</th>' : '<th>Tarikh &amp; kategori</th>') . '<th>Hari</th><th>Status</th>' . ($owner ? '<th></th>' : '') . '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $link = '<a class="fm-tno" href="leave.php?id=' . (int) $r['id'] . '">';
        $h .= '<tr class="fm-st-row fm-st-' . fe($r['status']) . '">'
            . ($owner ? '<td>' . $link . fe(FmLeaves::no($r)) . '</a></td><td><strong>' . fe($r['full_name']) . '</strong><span class="muted small">' . fe($r['branch_name'] ?? '-') . '</span></td><td>' . fe(lv_range($r)) . '</td>' : '<td>' . $link . fe(lv_range($r)) . '</a><span class="muted small">' . fe(FmLeaves::CATS[$r['category']] ?? $r['category']) . '</span></td>')
            . ($owner ? '<td>' . fe(FmLeaves::CATS[$r['category']] ?? $r['category']) . '</td>' : '') . '<td>' . (int) $r['days'] . '</td><td>' . lv_pill((string) $r['status']) . '</td>'
            . ($owner ? '<td><a class="btn ghost" href="leave.php?id=' . (int) $r['id'] . '">Buka</a></td>' : '') . '</tr>';
    }
    return $h . '</tbody></table></div>';
}
function lv_form(array $me, array $old = [], array $errors = []): string {
    $v = $old + ['category' => '', 'start_date' => '', 'end_date' => '', 'reason' => ''];
    $today = new DateTimeImmutable('today');
    $sel = '<select name="category" required><option value="">Pilih</option>';
    foreach (FmLeaves::CATS as $k => $label) $sel .= '<option value="' . $k . '"' . ($v['category'] === $k ? ' selected' : '') . '>' . fe($label) . '</option>';
    $min = $today->modify('-30 days')->format('Y-m-d');
    return '<form class="panel fm-card" method="post" action="leave.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><h3>Mohon cuti</h3>'
        . ($errors ? '<p class="error" role="alert">Sila betulkan ralat di bawah.</p>' : '')
        . '<div class="fm-form-grid"><label>Nama<input value="' . fe($me['name']) . '" readonly tabindex="-1"></label><label>No. telefon<input value="' . fe($me['phone'] !== '' ? $me['phone'] : '-') . '" readonly tabindex="-1"></label>'
        . '<label>Kategori cuti' . $sel . '</select>' . lv_err($errors, 'category') . '</label><span></span>'
        . '<label>Tarikh mula<input type="date" name="start_date" value="' . fe((string) $v['start_date']) . '" min="' . $min . '" required data-lv="start">' . lv_err($errors, 'start_date') . '</label>'
        . '<label>Tarikh akhir<input type="date" name="end_date" value="' . fe((string) $v['end_date']) . '" min="' . $min . '" required data-lv="end">' . lv_err($errors, 'end_date') . '</label>'
        . '<label>Jumlah hari<input data-lv="out" readonly tabindex="-1" placeholder="Auto"></label><span></span></div>'
        . '<label>Sebab<textarea name="reason" rows="3" maxlength="255" required placeholder="Nyatakan sebab dengan jelas supaya admin boleh semak">' . fe((string) $v['reason']) . '</textarea>' . lv_err($errors, 'reason') . '</label>'
        . '<button type="submit" name="do" value="submit" class="fm-big-btn">Hantar permohonan</button></form>';
}
function lv_summary(array $s): string {
    $year = date('Y');
    $c = static fn (string $label, string $val, string $cls = '') => '<div class="fm-mini ' . $cls . '"><span><span class="muted small">' . fe($label) . '</span><strong>' . $val . '</strong></span></div>';
    return '<section class="panel fm-card"><h3>Cuti digunakan ' . fe($year) . '</h3><div class="fm-mini-stats fm-inv-stats">'
        . $c('Tahunan', (int) ($s['used']['tahunan'] ?? 0) . ' hari') . $c('Sakit', (int) ($s['used']['sakit'] ?? 0) . ' hari')
        . $c('Lain-lain', (int) (array_sum($s['used']) - ($s['used']['tahunan'] ?? 0) - ($s['used']['sakit'] ?? 0)) . ' hari') . $c('Menunggu', (string) (int) $s['pending'], 'fm-st-card fm-st-pending')
        . '</div></section>';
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
        return ['name' => (string) (($p['full_name'] ?? '') ?: $u['username']), 'phone' => (string) ($p['phone'] ?? '')];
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
        $id = ctype_digit(lv_str($_POST, 'id', 12)) ? (int) $_POST['id'] : 0;
        $res = $svc->act($u, $id, $do, lv_str($_POST, 'note', 255));
        if (!$res['ok']) {
            $r = $svc->find($u, $id);
            if ($r === null) { http_response_code(404); lv_page($u, 'Tidak dijumpai', '<p class="muted">Permohonan tidak dijumpai.</p>', ''); }
            http_response_code(422);
            lv_page($u, FmLeaves::no($r), lv_detail($u, $r, (string) $res['error']), '');
        }
        $_SESSION['leave_notice'] = ['approve' => 'Cuti diluluskan.', 'reject' => 'Cuti ditolak.', 'cancel' => 'Permohonan dibatalkan.', 'delete' => 'Permohonan dipadam.'][$do] ?? 'Disimpan.';
        redirect($do === 'delete' ? 'leave.php' : 'leave.php?id=' . $id);
    }

    $msg = $notice !== '' ? '<p class="fm-notice" role="status">' . fe($notice) . '</p>' : '';
    if (isset($_GET['id'])) {
        $r = ctype_digit(lv_str($_GET, 'id', 12)) ? $svc->find($u, (int) $_GET['id']) : null;
        if ($r === null) { http_response_code(404); lv_page($u, 'Tidak dijumpai', '<p class="muted">Permohonan tidak dijumpai.</p>', ''); }
        lv_page($u, FmLeaves::no($r), $msg . lv_detail($u, $r), '');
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
        lv_page($u, 'Permohonan staf', $msg . '<h2>Cuti staf</h2>' . $cards . $filter . lv_table($svc->list($u, $status === 'all' ? '' : $status, 0, $search, $month), true), $tab);
    }
    lv_page($u, 'Mohon cuti', $msg . '<div class="fm-leave-grid">' . lv_form($me()) . '<div>' . lv_summary($svc->summary($u)) . '<section class="panel fm-card"><h3>Permohonan saya</h3>' . lv_table($svc->list($u), false) . '</section></div></div>', '');
} catch (Throwable $ex) {
    error_log('Fix Mobile testing leave unavailable: ' . $ex::class);
    fail_page(503);
}
