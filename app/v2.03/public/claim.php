<?php
declare(strict_types=1);
// V2.60 Overtime & claim staf: staf/admin hantar untuk diri sendiri; owner lulus/tolak/bayar.
require dirname(__DIR__) . '/private/staff.php';
require_once dirname(__DIR__) . '/private/repair-pages.php';
date_default_timezone_set('Asia/Kuala_Lumpur');
web_start();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) { http_response_code(405); exit; }

function cl_str(array $src, string $k, int $max = 60): string { return is_string($src[$k] ?? null) ? mb_substr(trim($src[$k]), 0, $max) : ''; }
function cl_rm(int|string|null $sen): string { return $sen === null ? '-' : 'RM ' . number_format((int) $sen / 100, 2); }
function cl_err(array $e, string $k): string { return isset($e[$k]) ? '<span class="error">' . fe($e[$k]) . '</span>' : ''; }
function cl_pill(string $st): string { return '<span class="fm-pill fm-st fm-st-' . fe($st) . '">' . fe(FmStaffRequests::STATUSES[$st] ?? $st) . '</span>'; }
function cl_kind(string $cat): string { return '<span class="fm-kind fm-k-' . ($cat === 'ot' ? 'ot' : 'claim') . '">' . fe(FmClaims::CATS[$cat] ?? $cat) . '</span>'; }
function cl_back(string $b): string { return preg_match('/^claim\.php(\?[A-Za-z0-9=&_%+.\-]*)?$/', $b) ? $b : 'claim.php'; }
function cl_page(array $u, string $title, string $body, string $tab): never {
    $owner = FmStaffRequests::canDecide($u);
    $tabs = $owner ? ['pending' => ['claim.php', 'Menunggu'], 'approved' => ['claim.php?status=approved', 'Untuk dibayar'], 'all' => ['claim.php?status=all', 'Semua']]
        : ['mine' => ['claim.php', 'Permohonan saya'], 'ot' => ['claim.php?new=ot', 'Overtime'], 'claim' => ['claim.php?new=claim', 'Claim perbelanjaan']];
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=e($title)?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.140.0-padat-sejarah-minta"><script src="fm.js?v=2.63-claim-fit" defer></script></head><body>
<?php fm_shell_start($u, 'claim', 'Overtime & claim / ' . $title); ?><div class="fm-repair fm-inv fm-adv fm-claim"><nav class="fm-rtabs" aria-label="Overtime & claim"><?php foreach ($tabs as $k => [$url, $label]): ?><a href="<?=e($url)?>"<?=$k === $tab ? ' class="is-on" aria-current="page"' : ''?>><?=e($label)?></a><?php endforeach; ?></nav><?=$body?></div><?php fm_shell_end(); ?></body></html><?php
    exit;
}
function cl_detail_text(array $r): string {
    $h = $r['category'] === 'ot' ? fe(date('H:i', strtotime((string) $r['start_time'])) . '-' . date('H:i', strtotime((string) $r['end_time'])) . ' · ' . $r['minutes'] . ' minit (' . FmClaims::hm((int) $r['minutes']) . ')') : '';
    return $h . '<span class="muted small">' . (!empty($r['receipt']) ? '<button type="button" class="fm-rc-btn" data-fm-open="rc-' . (int) $r['id'] . '">&#128247; resit</button> ' : '') . fe($r['reason']) . ($r['location'] ? ' · ' . fe($r['location']) : '') . '</span>';
}
function cl_actions(array $r, string $back): string {
    $id = (int) $r['id'];
    $f = '<input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back" value="' . fe($back) . '">';
    $h = '<div class="fm-acts">';
    if ($r['status'] === 'pending') {
        if ($r['amount_sen'] === null) {
            $h .= '<details class="fm-pop"><summary class="fm-act fm-act-ok" style="background:#3ddc84;color:#0b2a17" title="Lulus" aria-label="Lulus ' . fe(FmClaims::no($r)) . '">&#10003;</summary><form method="post" action="claim.php">' . $f
                . '<label>RM ' . ($r['category'] === 'ot' ? 'bayaran OT' : 'claim (dari resit)') . '<input name="amount" required inputmode="decimal" placeholder="cth. 28.00"></label><button type="submit" name="do" value="approve">Lulus</button></form></details>';
        } else {
            $h .= '<form method="post" action="claim.php">' . $f . '<button class="fm-act fm-act-ok" type="submit" name="do" value="approve" title="Lulus" aria-label="Lulus ' . fe(FmClaims::no($r)) . '">&#10003;</button></form>';
        }
        $h .= '<details class="fm-pop"><summary class="fm-act fm-act-no" title="Tolak" aria-label="Tolak ' . fe(FmClaims::no($r)) . '">&#10005;</summary><form method="post" action="claim.php">' . $f
            . '<label>Sebab tolak<input name="note" maxlength="255" required></label><button class="fm-btn-no" type="submit" name="do" value="reject">Tolak</button></form></details>';
    } elseif ($r['status'] === 'approved') {
        $h .= '<a class="fm-act fm-act-pay" href="claim.php?id=' . $id . '" title="Bayar" aria-label="Bayar ' . fe(FmClaims::no($r)) . '">RM</a>';
    }
    $h .= '<a class="fm-act fm-act-view" href="claim.php?id=' . $id . '" title="Buka" aria-label="Buka ' . fe(FmClaims::no($r)) . '">&#8599;</a>';
    if (in_array($r['status'], FmStaffRequests::DELETABLE, true)) {
        $h .= '<details class="fm-pop"><summary class="fm-act fm-act-del" title="Padam" aria-label="Padam ' . fe(FmClaims::no($r)) . '">&#128465;</summary><form method="post" action="claim.php">' . $f
            . '<p class="small">Padam ' . fe(FmClaims::no($r)) . '? Rekod disimpan sebagai "Dipadam" untuk audit.</p><label>Sebab (pilihan)<input name="note" maxlength="120"></label><button class="fm-btn-no" type="submit" name="do" value="delete">Ya, padam</button></form></details>';
    }
    return $h . '</div>';
}
function cl_table(array $rows, bool $owner, string $back = 'claim.php'): string {
    if (!$rows) return '<section class="panel fm-card"><p class="muted">Tiada permohonan.</p></section>';
    $h = '<div class="fm-table-wrap fm-adv-wrap"><table class="fm-list fm-adv-list"><thead><tr><th>No.</th>' . ($owner ? '<th>Staf</th>' : '') . '<th>Kategori</th><th>Tarikh</th><th>Butiran</th><th>Jumlah</th><th>Status</th><th>' . ($owner ? 'Tindakan' : '') . '</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr class="fm-st-row fm-st-' . fe($r['status']) . '"><td><a class="fm-tno" href="claim.php?id=' . (int) $r['id'] . '">' . fe(FmClaims::no($r)) . '</a></td>'
            . ($owner ? '<td><strong>' . fe($r['full_name']) . '</strong><span class="muted small">' . fe($r['branch_name'] ?? '-') . '</span></td>' : '')
            . '<td>' . cl_kind((string) $r['category']) . '</td><td>' . fe(date('d/m/Y', strtotime((string) $r['claim_date']))) . '</td><td>' . cl_detail_text($r) . '</td>'
            . '<td><strong>' . ($r['amount_sen'] === null ? '<span class="muted">Belum diisi</span>' : cl_rm($r['amount_sen'])) . '</strong></td><td>' . cl_pill((string) $r['status']) . '</td>'
            . '<td>' . ($owner ? cl_actions($r, $back) : '<a class="btn ghost" href="claim.php?id=' . (int) $r['id'] . '">Buka</a>') . '</td></tr>';
    }
    $h .= '</tbody></table></div>';
    foreach ($rows as $r) if (!empty($r['receipt'])) $h .= cl_receipt_modal($r, $owner, $back);
    return $h;
}
/** Pop-up resit atas senarai: gambar dimuat bila dibuka; owner boleh taip RM dan lulus/tolak terus. */
function cl_receipt_modal(array $r, bool $owner, string $back): string {
    $id = (int) $r['id'];
    $h = '<dialog class="fm-modal fm-rc-modal" id="rc-' . $id . '" aria-label="Resit ' . fe(FmClaims::no($r)) . '"><div class="fm-thead"><h3>' . fe(FmClaims::no($r)) . ' · ' . fe($r['full_name']) . '</h3>' . cl_pill((string) $r['status']) . cl_kind((string) $r['category']) . '</div>'
        . '<img class="fm-rc-img" data-src="claim.php?receipt=' . $id . '" alt="Resit ' . fe(FmClaims::no($r)) . '">'
        . '<p class="muted small">' . fe(date('d/m/Y', strtotime((string) $r['claim_date']))) . ' · ' . ($r['amount_sen'] === null ? 'RM belum ditetapkan' : cl_rm($r['amount_sen'])) . ($r['reason'] !== '' ? ' · ' . fe($r['reason']) : '') . '</p>';
    if ($owner && $r['status'] === 'pending') {
        $h .= '<form method="post" action="claim.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back" value="' . fe($back) . '">'
            . ($r['amount_sen'] === null ? '<label>RM claim (dari resit)<input name="amount" inputmode="decimal" placeholder="cth. 45.00"></label>' : '')
            . '<label>Catatan (wajib jika tolak)<input name="note" maxlength="255"></label><div class="fm-btn-row"><button type="submit" name="do" value="approve">Lulus</button><button class="ghost" type="submit" name="do" value="reject">Tolak</button><button type="button" class="ghost" data-fm-close>Tutup</button></div></form>';
    } else {
        $h .= '<div class="fm-btn-row"><a class="btn" href="claim.php?id=' . $id . '">Butiran</a><button type="button" class="ghost" data-fm-close>Tutup</button></div>';
    }
    return $h . '</dialog>';
}
function cl_form(string $kind, string $name, array $old = [], array $errors = []): string {
    $v = $old + ['category' => '', 'claim_date' => date('Y-m-d'), 'start_time' => '', 'end_time' => '', 'amount' => '', 'reason' => '', 'location' => ''];
    $now = new DateTimeImmutable('now');
    $in = fn (string $label, string $n, string $attrs = '') => '<label>' . fe($label) . '<input name="' . $n . '" value="' . fe((string) $v[$n]) . '" ' . $attrs . '>' . cl_err($errors, $n) . '</label>';
    $h = '<form class="panel fm-card fm-narrow" method="post" action="claim.php"' . ($kind === 'claim' ? ' enctype="multipart/form-data"' : '') . '><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="kind" value="' . $kind . '">'
        . '<h3>' . ($kind === 'ot' ? 'Overtime' : 'Claim perbelanjaan') . '</h3>' . ($errors ? '<p class="error" role="alert">Sila betulkan ralat di bawah.</p>' : '')
        . '<div class="fm-adv-auto"><div><span class="muted small">Nama</span><strong>' . fe($name) . '</strong></div><div><span class="muted small">Dihantar</span><strong>' . $now->format('d/m/Y') . '</strong></div><div><span class="muted small">Masa</span><strong>' . $now->format('H:i') . '</strong></div></div><div class="fm-form-grid">';
    if ($kind === 'ot') {
        $h .= $in('Tarikh overtime', 'claim_date', 'type="date" required max="' . $now->format('Y-m-d') . '"') . '<span></span>'
            . $in('Masa mula', 'start_time', 'type="time" required data-cl="start"') . $in('Masa tamat', 'end_time', 'type="time" required data-cl="end"')
            . '</div><div class="fm-adv-monthly"><span class="muted small">Total minit (auto)</span><strong data-cl="out" aria-live="polite">-</strong></div><div class="fm-form-grid">';
    } else {
        $sel = '<select name="category" required><option value="">Pilih</option>';
        foreach (FmClaims::CATS as $k => $label) if ($k !== 'ot') $sel .= '<option value="' . $k . '"' . ($v['category'] === $k ? ' selected' : '') . '>' . fe($label) . '</option>';
        $h .= '</div><label class="fm-receipt">Gambar resit<input type="file" name="receipt" accept="image/*" capture="environment" required data-fm-receipt>' . cl_err($errors, 'receipt') . '<span class="muted small">Ambil gambar resit dengan kamera. RM ditaip owner semasa meluluskan.</span></label><div class="fm-form-grid">'
            . '<label>Kategori' . $sel . '</select>' . cl_err($errors, 'category') . '</label>' . $in('Tarikh resit', 'claim_date', 'type="date" required max="' . $now->format('Y-m-d') . '"');
    }
    $h .= $in('Alasan' . ($kind === 'ot' ? '' : ' (pilihan)'), 'reason', ($kind === 'ot' ? 'required ' : '') . 'maxlength="255" placeholder="cth. ' . ($kind === 'ot' ? 'Siapkan repair backlog' : 'Hantar part ke cawangan lain') . '"') . $in('Lokasi', 'location', 'maxlength="80"') . '</div>'
        . '<p class="muted small">RM ' . ($kind === 'ot' ? 'bayaran OT' : 'claim') . ' ditetapkan owner semasa meluluskan.</p>'
        . '<button type="submit" name="do" value="submit" class="fm-big-btn">Hantar claim</button></form>';
    return $h;
}
function cl_detail(array $u, array $r, string $error = ''): string {
    $owner = FmStaffRequests::canDecide($u);
    $csrf = '<input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="id" value="' . (int) $r['id'] . '">';
    $row = fn (string $k, string $v) => '<dt>' . fe($k) . '</dt><dd>' . $v . '</dd>';
    $h = '<div class="fm-thead"><h2>' . fe(FmClaims::no($r)) . '</h2>' . cl_pill((string) $r['status']) . cl_kind((string) $r['category']) . '</div>' . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
        . '<section class="panel fm-card fm-narrow"><dl>' . $row('Nama', fe($r['full_name'])) . $row('Cawangan', fe($r['branch_name'] ?? '-')) . $row('Tarikh', fe(date('d/m/Y', strtotime((string) $r['claim_date']))));
    if ($r['category'] === 'ot') $h .= $row('Masa', fe(date('H:i', strtotime((string) $r['start_time'])) . ' - ' . date('H:i', strtotime((string) $r['end_time']))) . ' (' . (int) $r['minutes'] . ' minit)');
    if ($r['receipt'] ?? null) $h .= $row('Resit', '<a href="claim.php?receipt=' . (int) $r['id'] . '" target="_blank" rel="noopener"><img class="fm-receipt-img" src="claim.php?receipt=' . (int) $r['id'] . '" alt="Resit ' . fe(FmClaims::no($r)) . '"></a>');
    $h .= $row('Jumlah', '<strong>' . ($r['amount_sen'] === null ? 'Ditetapkan owner semasa lulus' : cl_rm($r['amount_sen'])) . '</strong>') . $row('Alasan', fe((string) $r['reason']) ?: '-') . $row('Lokasi', fe($r['location'] ?? '-'))
        . $row('Dihantar', fe(date('d/m/Y H:i', strtotime((string) $r['created_at'])))) . $row('Cara bayaran', fe($r['pay_method'] ? FmStaffRequests::PAY[$r['pay_method']] : '-'))
        . ($r['decided_at'] ? $row('Keputusan', fe(date('d/m/Y H:i', strtotime((string) $r['decided_at']))) . ($r['decision_note'] ? ' · ' . fe($r['decision_note']) : '')) : '')
        . ($r['paid_at'] ? $row('Dibayar', fe(date('d/m/Y H:i', strtotime((string) $r['paid_at'])))) : '') . '</dl></section>';
    if ($owner && $r['status'] === 'pending') {
        $h .= '<form class="panel fm-card fm-narrow" method="post" action="claim.php">' . $csrf . '<h3>Keputusan</h3>'
            . ($r['amount_sen'] === null ? '<label>RM ' . ($r['category'] === 'ot' ? 'bayaran OT' : 'claim, dari resit') . ' (wajib jika lulus)<input name="amount" inputmode="decimal" placeholder="cth. 28.00"></label>' : '')
            . '<label>Catatan (wajib jika tolak)<input name="note" maxlength="255"></label><div class="fm-btn-row"><button type="submit" name="do" value="approve">Lulus</button><button class="ghost" type="submit" name="do" value="reject">Tolak</button></div></form>';
    } elseif ($owner && $r['status'] === 'approved') {
        $sel = '<select name="pay_method">';
        foreach (FmStaffRequests::PAY as $k => $label) $sel .= '<option value="' . $k . '">' . fe($label) . '</option>';
        $h .= '<form class="panel fm-card fm-narrow inline" method="post" action="claim.php">' . $csrf . '<label class="grow">Cara bayaran' . $sel . '</select></label><button type="submit" name="do" value="paid">Tanda dibayar</button></form>';
    }
    if ($owner && in_array($r['status'], FmStaffRequests::DELETABLE, true)) {
        $h .= '<form class="panel fm-card fm-narrow" method="post" action="claim.php">' . $csrf . '<h3>Padam permohonan</h3><p class="muted small">Rekod disimpan sebagai "Dipadam" untuk audit. Yang sudah dibayar tidak boleh dipadam.</p><label>Sebab (pilihan)<input name="note" maxlength="120"></label><button class="fm-btn-no" type="submit" name="do" value="delete">Padam</button></form>';
    }
    if (!$owner && $r['status'] === 'pending') $h .= '<form class="fm-narrow" method="post" action="claim.php">' . $csrf . '<button class="ghost" type="submit" name="do" value="cancel">Batal permohonan</button></form>';
    return '<p><a class="fm-back" href="claim.php">&larr; Senarai</a></p>' . $h;
}

try {
    $pdo = db();
    $u = current_user($pdo);
    if (!$u) redirect('index.php');
    $svc = new FmClaims($pdo);
    $owner = FmStaffRequests::canDecide($u);
    if (!$owner && !FmStaffRequests::canRequest($u)) fail_page(403);
    $notice = (string) ($_SESSION['claim_notice'] ?? '');
    unset($_SESSION['claim_notice']);
    $myName = static function () use ($pdo, $u): string {
        $q = $pdo->prepare('SELECT full_name FROM fm_v2_staff_profiles WHERE user_id = ?');
        $q->execute([(int) $u['id']]);
        return (string) ($q->fetchColumn() ?: $u['username']);
    };

    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        $do = cl_str($_POST, 'do', 8);
        $in = array_map(static fn ($v) => is_string($v) ? $v : '', $_POST);
        if ($do === 'submit') {
            if (!FmStaffRequests::canRequest($u)) fail_page(403);
            $kind = cl_str($_POST, 'kind', 5) === 'ot' ? 'ot' : 'claim';
            $file = $_FILES['receipt'] ?? null;
            $file = is_array($file) && is_int($file['error'] ?? null) && is_string($file['tmp_name'] ?? null) ? $file : null;
            $res = $svc->submit($u, $kind, $in, $kind === 'claim' ? $file : null);
            if (!$res['ok']) { http_response_code(422); cl_page($u, $kind === 'ot' ? 'Overtime' : 'Claim perbelanjaan', cl_form($kind, $myName(), $in, $res['errors']), $kind); }
            $_SESSION['claim_notice'] = 'Permohonan dihantar. Owner akan semak.';
            redirect('claim.php?id=' . $res['id']);
        }
        $id = ctype_digit(cl_str($_POST, 'id', 12)) ? (int) $_POST['id'] : 0;
        $res = $svc->act($u, $id, $do, cl_str($_POST, 'note', 255), cl_str($_POST, 'pay_method', 10), cl_str($_POST, 'amount', 12));
        $back = cl_str($_POST, 'back', 300);
        if (!$res['ok']) {
            $r = $svc->find($u, $id);
            if ($r === null) { http_response_code(404); cl_page($u, 'Tidak dijumpai', '<p class="muted">Permohonan tidak dijumpai.</p>', ''); }
            http_response_code(422);
            cl_page($u, FmClaims::no($r), cl_detail($u, $r, (string) $res['error']), '');
        }
        $_SESSION['claim_notice'] = ['approve' => 'Permohonan diluluskan.', 'reject' => 'Permohonan ditolak.', 'paid' => 'Ditanda dibayar.', 'cancel' => 'Permohonan dibatalkan.', 'delete' => 'Permohonan dipadam.'][$do] ?? 'Disimpan.';
        redirect($back !== '' ? cl_back($back) : ($do === 'delete' ? 'claim.php' : 'claim.php?id=' . $id));
    }

    if (isset($_GET['receipt'])) {
        // Resit: dari folder runtime (luar public), hanya untuk owner atau pemilik tuntutan.
        $f = is_string($_GET['receipt']) && ctype_digit($_GET['receipt']) ? $svc->receiptFile($u, (int) $_GET['receipt']) : null;
        if ($f === null) { http_response_code(404); exit; }
        header('Content-Type: ' . $f['mime']);
        header('Content-Length: ' . filesize($f['path']));
        header('Cache-Control: private, max-age=86400');
        header('Content-Disposition: inline');
        readfile($f['path']);
        exit;
    }
    $msg = $notice !== '' ? '<p class="fm-notice" role="status">' . fe($notice) . '</p>' : '';
    if (isset($_GET['id'])) {
        $r = ctype_digit(cl_str($_GET, 'id', 12)) ? $svc->find($u, (int) $_GET['id']) : null;
        if ($r === null) { http_response_code(404); cl_page($u, 'Tidak dijumpai', '<p class="muted">Permohonan tidak dijumpai.</p>', ''); }
        cl_page($u, FmClaims::no($r), $msg . cl_detail($u, $r), '');
    }
    $new = cl_str($_GET, 'new', 5);
    if (!$owner && in_array($new, ['ot', 'claim'], true)) cl_page($u, $new === 'ot' ? 'Overtime' : 'Claim perbelanjaan', cl_form($new, $myName()), $new);
    if ($owner) {
        $st = cl_str($_GET, 'status', 10);
        $status = isset(FmStaffRequests::STATUSES[$st]) || $st === 'all' ? $st : 'pending';
        $tab = in_array($status, ['pending', 'approved', 'all'], true) ? $status : '';
        $cat = cl_str($_GET, 'cat', 10);
        $cat = isset(FmClaims::CATS[$cat]) ? $cat : '';
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', cl_str($_GET, 'month', 7)) ? cl_str($_GET, 'month', 7) : '';
        $search = cl_str($_GET, 'q', 60);
        $branches = $svc->branches();
        $branch = (int) cl_str($_GET, 'branch', 9);
        if (!in_array($branch, array_map(fn ($b) => (int) $b['id'], $branches), true)) $branch = 0;
        $s = $svc->stats($u);
        $cards = '<div class="fm-mini-stats fm-inv-stats">'
            . '<div class="fm-mini fm-st-card fm-st-pending"><span><span class="muted small">Menunggu keputusan</span><strong>' . $s['pending'] . '</strong></span></div>'
            . '<div class="fm-mini fm-st-card fm-st-approved"><span><span class="muted small">Diluluskan, belum bayar</span><strong>' . $s['approved'] . '</strong><span class="muted small">' . cl_rm($s['approved_sen']) . '</span></span></div>'
            . '<div class="fm-mini fm-st-card fm-st-paid"><span><span class="muted small">Dibayar bulan ini</span><strong>' . cl_rm($s['paid_month_sen']) . '</strong></span></div>'
            . '<div class="fm-mini"><span><span class="muted small">Jumlah OT bulan ini</span><strong>' . fe(FmClaims::hm($s['ot_minutes'])) . '</strong></span></div></div>';
        $url = static function (array $over) use ($status, $cat, $month, $search, $branch): string {
            $q = array_filter(array_merge(['status' => $status, 'cat' => $cat, 'month' => $month, 'q' => $search, 'branch' => $branch ?: ''], $over), fn ($v) => $v !== '' && $v !== 0);
            return 'claim.php?' . http_build_query($q);
        };
        $bo = '<option value="">Semua cawangan</option>';
        foreach ($branches as $b) $bo .= '<option value="' . (int) $b['id'] . '"' . ((int) $b['id'] === $branch ? ' selected' : '') . '>' . fe($b['name']) . '</option>';
        $co = '<option value="">Semua kategori</option>';
        foreach (FmClaims::CATS as $k => $label) $co .= '<option value="' . $k . '"' . ($k === $cat ? ' selected' : '') . '>' . fe($label) . '</option>';
        $so = '<option value="all">Semua status</option>';
        foreach (FmStaffRequests::STATUSES as $k => $label) $so .= '<option value="' . $k . '"' . ($k === $status ? ' selected' : '') . '>' . fe($label) . '</option>';
        $filter = '<form class="filters fm-adv-search" method="get" action="claim.php" data-fm-auto><input type="search" name="q" placeholder="Cari nama staf" maxlength="60" value="' . fe($search) . '"><select name="branch" aria-label="Cawangan">' . $bo . '</select><select name="cat" aria-label="Kategori">' . $co . '</select><select name="status" aria-label="Status">' . $so . '</select><input type="month" name="month" value="' . fe($month) . '" aria-label="Bulan"><button type="submit">Tapis</button>'
            . ($search !== '' || $branch || $cat || $month || !in_array($status, ['pending', 'approved', 'all'], true) ? '<a class="btn ghost" href="claim.php?status=all">Reset</a>' : '') . '</form>';
        cl_page($u, 'Permohonan staf', $msg . '<h2>Overtime & claim staf</h2>' . $cards . $filter . cl_table($svc->list($u, $status === 'all' ? '' : $status, $cat, 0, $month, $search, $branch), true, $url([])), $tab);
    }
    $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', cl_str($_GET, 'month', 7)) ? cl_str($_GET, 'month', 7) : '';
    cl_page($u, 'Permohonan saya', $msg . '<div class="row"><h2>Permohonan saya</h2><div class="fm-btn-row"><a class="btn" href="claim.php?new=ot">+ Overtime</a><a class="btn" href="claim.php?new=claim">+ Claim</a></div></div><form class="filters fm-adv-year" method="get" action="claim.php" data-fm-auto><input type="month" name="month" value="' . fe($month) . '" aria-label="Bulan"><button type="submit">Tapis</button></form>' . cl_table($svc->list($u, '', '', 0, $month), false), 'mine');
} catch (Throwable $ex) {
    error_log('Fix Mobile testing claims unavailable: ' . $ex::class);
    fail_page(503);
}
