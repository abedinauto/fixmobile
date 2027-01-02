<?php
declare(strict_types=1);
// V2.320 Akaun pelanggan: point, tebus hadiah, invois dibayar dan pengaktifan waranti setahun. Sesi pelanggan berasingan daripada sesi staf
// (kunci sesi 'cid'); tiada halaman staf boleh dicapai dengan sesi ini.
require dirname(__DIR__) . '/private/pos.php';
web_start();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) { http_response_code(405); exit; }

const CUS_IDLE = 1800;
const CUS_MAX = 28800;
function cus_str(array $src, string $k, int $max = 80): string { return is_string($src[$k] ?? null) ? mb_substr(trim($src[$k]), 0, $max) : ''; }
function cus_id(array $src, string $k): int { $v = cus_str($src, $k, 10); return ctype_digit($v) ? (int) $v : 0; }
function cus_money(int $sen): string { return 'RM ' . number_format($sen / 100, 2); }
function cus_date(string $d): string { $t = strtotime($d); return $t ? date('d/m/Y', $t) : ''; }
function cus_page(string $title, string $body, ?array $c = null, string $tab = ''): never {
    $tabs = ['profil' => 'Profil', 'hadiah' => 'Hadiah', 'invois' => 'Invois', 'sejarah' => 'Sejarah'];
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><title><?=e($title)?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.362-menu-hitam-kuning"></head><body class="fm-cus">
<header class="fm-cus-top"><div class="brand">FIX <b>MOBILE</b></div><?php if ($c): ?><form method="post" action="akaun.php"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="do" value="logout"><button type="submit" class="ghost">Log keluar</button></form><?php endif; ?></header>
<main class="fm-cus-main"><?php if ($c): ?><nav class="fm-cus-tabs" aria-label="Akaun"><?php foreach ($tabs as $k => $label): ?><a href="akaun.php?v=<?=e($k)?>"<?=$k === $tab ? ' class="is-on" aria-current="page"' : ''?>><?=e($label)?></a><?php endforeach; ?></nav><?php endif; ?><?=$body?></main><script src="fm.js?v=2.323-point"></script></body></html><?php
    exit;
}
/** Pelanggan yang sedang log masuk, atau null (sesi tamat dibuang). */
function cus_current(PDO $pdo): ?array {
    if (!isset($_SESSION['cid'])) return null;
    $now = time();
    $s = $_SESSION;
    if (!is_int($s['cid']) || !is_int($s['cseen'] ?? null) || !is_int($s['cstart'] ?? null) || $now - $s['cseen'] >= CUS_IDLE || $now - $s['cstart'] >= CUS_MAX) { unset($_SESSION['cid'], $_SESSION['cseen'], $_SESSION['cstart']); return null; }
    $q = $pdo->prepare('SELECT id, phone, name, active FROM fm_v2_customers WHERE id = ?');
    $q->execute([$s['cid']]);
    $c = $q->fetch();
    if (!$c || (int) $c['active'] !== 1) { unset($_SESSION['cid'], $_SESSION['cseen'], $_SESSION['cstart']); return null; }
    $_SESSION['cseen'] = $now;
    return $c;
}
function cus_flash(?string $set = null): string {
    if ($set !== null) { $_SESSION['cus_flash'] = $set; return ''; }
    $v = is_string($_SESSION['cus_flash'] ?? null) ? $_SESSION['cus_flash'] : '';
    unset($_SESSION['cus_flash']);
    return $v;
}
function cus_login_form(string $error = '', string $phone = '', string $notice = ''): never {
    if ($error !== '') http_response_code(422);
    cus_page('Log masuk pelanggan', '<section class="panel fm-card fm-cus-box"><h1>Akaun point pelanggan</h1><p class="muted">Log masuk dengan nombor telefon untuk lihat point, tebus hadiah dan aktifkan waranti.</p>'
        . ($notice !== '' ? '<p class="fm-notice" role="status">' . e($notice) . '</p>' : '') . ($error !== '' ? '<p class="error" role="alert">' . e($error) . '</p>' : '')
        . '<form method="post" action="akaun.php" autocomplete="on"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="do" value="login">'
        . '<label>No. telefon<input name="phone" inputmode="tel" autocomplete="username" maxlength="20" value="' . e($phone) . '" required placeholder="cth. 0123456789"></label>'
        . '<label>Kata laluan<input type="password" name="password" autocomplete="current-password" maxlength="72" required></label><button type="submit">Log masuk</button></form>'
        . '<p class="muted small">Kali pertama? Gunakan pautan daftar pada resit anda. <a href="akaun.php?lupa=1">Lupa kata laluan?</a></p></section>');
}
function cus_forgot_form(string $phone = '', string $error = ''): never {
    if ($error !== '') http_response_code(422);
    cus_page('Lupa kata laluan', '<section class="panel fm-card fm-cus-box"><h1>Lupa kata laluan</h1><p class="muted">Masukkan no. telefon akaun anda. Kami hantar pautan set semula ke emel yang didaftarkan.</p>'
        . ($error !== '' ? '<p class="error" role="alert">' . e($error) . '</p>' : '')
        . '<form method="post" action="akaun.php"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="do" value="forgot">'
        . '<label>No. telefon<input name="phone" inputmode="tel" autocomplete="username" maxlength="20" value="' . e($phone) . '" required placeholder="cth. 0123456789"></label><button type="submit">Hantar pautan</button></form>'
        . '<p class="muted small">Tiada emel pada akaun atau emel tidak sampai? Bawa kad pengenalan ke mana-mana cawangan Fix Mobile; staf boleh bantu anda tetapkan kata laluan baharu. <a href="akaun.php">Kembali log masuk</a></p></section>');
}
function cus_reset_form(string $token, string $error = ''): never {
    if ($error !== '') http_response_code(422);
    cus_page('Kata laluan baharu', '<section class="panel fm-card fm-cus-box"><h1>Kata laluan baharu</h1>'
        . ($error !== '' ? '<p class="error" role="alert">' . e($error) . '</p>' : '')
        . '<form method="post" action="akaun.php"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="do" value="reset"><input type="hidden" name="t" value="' . e($token) . '">'
        . '<label>Kata laluan baharu (8 aksara atau lebih)<input type="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" required></label>'
        . '<label>Ulang kata laluan<input type="password" name="password2" autocomplete="new-password" minlength="8" maxlength="72" required></label><button type="submit">Simpan kata laluan</button></form></section>');
}
function cus_register_form(string $phone, string $key, string $error = ''): never {
    if ($error !== '') http_response_code(422);
    cus_page('Daftar akaun pelanggan', '<section class="panel fm-card fm-cus-box"><h1>Tetapkan kata laluan</h1><p class="muted">Akaun untuk nombor <b>' . e(substr($phone, 0, 4) . '****' . substr($phone, -3)) . '</b>.</p>'
        . ($error !== '' ? '<p class="error" role="alert">' . e($error) . '</p>' : '')
        . '<form method="post" action="akaun.php"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="do" value="register"><input type="hidden" name="d" value="' . e($phone) . '"><input type="hidden" name="k" value="' . e($key) . '">'
        . '<label>Nama<input name="name" maxlength="100" autocomplete="name"></label><label>Kata laluan (8 aksara atau lebih)<input type="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" required></label>'
        . '<label>Ulang kata laluan<input type="password" name="password2" autocomplete="new-password" minlength="8" maxlength="72" required></label><button type="submit">Daftar</button></form></section>');
}
function cus_kind(array $r): string {
    $k = ['earn' => 'Pembelian', 'redeem' => 'Tebus hadiah', 'expire' => 'Tamat tempoh', 'adjust' => 'Pelarasan', 'legacy' => 'Baki sistem lama'];
    return match ((string) ($r['source_type'] ?? '')) { 'signup' => 'Bonus daftar akaun', 'referral' => 'Jemputan kawan', default => $k[$r['kind']] ?? (string) $r['kind'] };
}
function cus_ref_form(string $code, string $phone = '', string $name = '', string $error = ''): never {
    if ($error !== '') http_response_code(422);
    cus_page('Daftar akaun pelanggan', '<section class="panel fm-card fm-cus-box"><h1>Daftar akaun Fix Mobile</h1><p class="muted">Anda dijemput oleh seorang kawan. Daftar untuk kumpul point setiap pembelian.</p>'
        . '<p class="muted small">Bonus daftar dikreditkan selepas bayaran pertama anda. Sudah pernah beli di Fix Mobile? Daftar menggunakan pautan QR pada resit anda.</p>'
        . ($error !== '' ? '<p class="error" role="alert">' . e($error) . '</p>' : '')
        . '<form method="post" action="akaun.php"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="do" value="regref"><input type="hidden" name="r" value="' . e($code) . '">'
        . '<label>No. telefon<input name="phone" inputmode="tel" autocomplete="username" maxlength="20" value="' . e($phone) . '" required placeholder="cth. 0123456789"></label><label>Nama<input name="name" maxlength="100" autocomplete="name" value="' . e($name) . '" required></label>'
        . '<label>Kata laluan (8 aksara atau lebih)<input type="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" required></label>'
        . '<label>Ulang kata laluan<input type="password" name="password2" autocomplete="new-password" minlength="8" maxlength="72" required></label><button type="submit">Daftar</button></form></section>');
}
function cus_ip(): string { $ip = $_SERVER['REMOTE_ADDR'] ?? ''; return is_string($ip) ? $ip : ''; }
function cus_throttle(PDO $pdo, string $phone): bool {
    $now = time();
    return attempt_allowed($pdo, 'cip:' . cus_ip(), 40, $now) && ($phone === '' || attempt_allowed($pdo, 'cphone:' . $phone, 10, $now));
}

try {
    $pdo = db();
    $pts = new FmPoints($pdo);

    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        $do = cus_str($_POST, 'do', 20);
        if ($do === 'login') {
            $phone = FmPoints::normPhone(cus_str($_POST, 'phone', 20));
            $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            if ($phone === null || $pw === '' || strlen($pw) > 72 || str_contains($pw, "\0")) cus_login_form('No. telefon atau kata laluan tidak betul.', cus_str($_POST, 'phone', 20));
            if (!cus_throttle($pdo, $phone)) { http_response_code(429); cus_login_form('Terlalu banyak cubaan. Cuba lagi selepas 15 minit.', $phone); }
            $c = $pts->verifyLogin($phone, $pw);
            if ($c === null) cus_login_form('No. telefon atau kata laluan tidak betul.', $phone);
            attempt_forgive($pdo, 'cip:' . cus_ip());
            attempt_reset($pdo, 'cphone:' . $phone);
            session_regenerate_id(true);
            $_SESSION['cid'] = (int) $c['id'];
            $_SESSION['cstart'] = $_SESSION['cseen'] = time();
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            $pts->reconcilePhone($phone);
            redirect('akaun.php');
        }
        if ($do === 'register') {
            $phone = FmPoints::normPhone(cus_str($_POST, 'd', 20));
            $key = cus_str($_POST, 'k', 40);
            if ($phone === null || !hash_equals(FmPoints::regKey($phone), $key)) fail_page(403);
            if (!cus_throttle($pdo, $phone)) { http_response_code(429); cus_register_form($phone, $key, 'Terlalu banyak cubaan. Cuba lagi kemudian.'); }
            $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            if (!hash_equals($pw, is_string($_POST['password2'] ?? null) ? $_POST['password2'] : "\1")) cus_register_form($phone, $key, 'Kata laluan tidak sama.');
            $res = $pts->register($phone, cus_str($_POST, 'name', 100), $pw);
            if (!$res['ok']) cus_register_form($phone, $key, $res['error'] ?? 'Ralat.');
            cus_flash('Akaun berjaya didaftarkan. Sila log masuk.');
            redirect('akaun.php');
        }
        if ($do === 'forgot') {
            $phone = FmPoints::normPhone(cus_str($_POST, 'phone', 20));
            if ($phone === null) cus_forgot_form(cus_str($_POST, 'phone', 20), 'No. telefon tidak sah.');
            if (!cus_throttle($pdo, $phone)) { http_response_code(429); cus_forgot_form($phone, 'Terlalu banyak cubaan. Cuba lagi selepas 15 minit.'); }
            // Jawapan sentiasa sama supaya nombor berdaftar tidak boleh diteka.
            $to = $pts->resetEmail($phone);
            $tok = $to !== null ? $pts->resetCreate($phone) : null;
            if ($tok !== null && $to !== null) {
                try { FmPoints::resetSendMail($to, 'https://' . (string) ($_SERVER['HTTP_HOST'] ?? 'dev.fixmobile.my') . '/akaun.php?reset=' . $tok); } catch (Throwable) { error_log('Fix Mobile emel set semula pelanggan gagal'); }
            }
            cus_flash('Jika nombor itu berdaftar dan ada emel pada akaunnya, pautan set semula telah dihantar (sah 30 minit). Semak juga folder spam.');
            redirect('akaun.php');
        }
        if ($do === 'reset') {
            $tok = cus_str($_POST, 't', 80);
            if (!cus_throttle($pdo, '')) { http_response_code(429); cus_reset_form($tok, 'Terlalu banyak cubaan. Cuba lagi kemudian.'); }
            $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            if (!hash_equals($pw, is_string($_POST['password2'] ?? null) ? $_POST['password2'] : "\1")) cus_reset_form($tok, 'Kata laluan tidak sama.');
            $res = $pts->resetComplete($tok, $pw);
            if (!$res['ok']) cus_reset_form($tok, $res['error'] ?? 'Ralat.');
            cus_flash('Kata laluan dikemas kini. Sila log masuk.');
            redirect('akaun.php');
        }
        if ($do === 'regref') {
            $code = cus_str($_POST, 'r', 30);
            $phone = FmPoints::normPhone(cus_str($_POST, 'phone', 20));
            $ref = $pts->referrerFromCode($code);
            if ($ref === null) fail_page(403);
            if ($phone === null) cus_ref_form($code, cus_str($_POST, 'phone', 20), cus_str($_POST, 'name', 100), 'No. telefon tidak sah.');
            if (!cus_throttle($pdo, $phone)) { http_response_code(429); cus_ref_form($code, $phone, cus_str($_POST, 'name', 100), 'Terlalu banyak cubaan. Cuba lagi kemudian.'); }
            $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            if (!hash_equals($pw, is_string($_POST['password2'] ?? null) ? $_POST['password2'] : "\1")) cus_ref_form($code, $phone, cus_str($_POST, 'name', 100), 'Kata laluan tidak sama.');
            if (cus_str($_POST, 'name', 100) === '') cus_ref_form($code, $phone, '', 'Nama diperlukan.');
            $res = $pts->registerReferred($phone, cus_str($_POST, 'name', 100), $pw, $ref);
            if (!$res['ok']) cus_ref_form($code, $phone, cus_str($_POST, 'name', 100), $res['error'] ?? 'Ralat.');
            cus_flash('Akaun berjaya didaftarkan. Sila log masuk.');
            redirect('akaun.php');
        }
        $c = cus_current($pdo);
        if ($c === null) redirect('akaun.php');
        $cid = (int) $c['id'];
        if ($do === 'profile') {
            $res = $pts->updateProfile($cid, cus_str($_POST, 'name', 100), cus_str($_POST, 'birth', 10), cus_str($_POST, 'email', 100), cus_str($_POST, 'address', 255));
            cus_flash($res['ok'] ? 'Maklumat diri dikemas kini.' : 'ERR:' . ($res['error'] ?? 'Ralat.'));
            redirect('akaun.php?v=profil');
        }
        if ($do === 'logout') { unset($_SESSION['cid'], $_SESSION['cseen'], $_SESSION['cstart']); redirect('akaun.php'); }
        if ($do === 'request') {
            $res = $pts->request($cid, cus_id($_POST, 'item'), cus_id($_POST, 'branch'));
            cus_flash($res['ok'] ? 'Permohonan tebus dihantar. Pergi ke cawangan yang dipilih untuk ambil hadiah; staf akan mengesahkan.' : 'ERR:' . ($res['error'] ?? 'Ralat.'));
            redirect('akaun.php?v=hadiah&branch=' . cus_id($_POST, 'branch'));
        }
        if ($do === 'cancel') {
            $res = $pts->cancel($cid, cus_id($_POST, 'id'));
            cus_flash($res['ok'] ? 'Tebusan dibatalkan. Point dilepaskan semula.' : 'ERR:' . ($res['error'] ?? 'Ralat.'));
            redirect('akaun.php?v=hadiah');
        }
        if ($do === 'activate') {
            $res = $pts->activate($cid, cus_str($_POST, 'kind', 10), cus_id($_POST, 'line'));
            cus_flash($res['ok'] ? 'Waranti setahun diaktifkan.' : 'ERR:' . ($res['error'] ?? 'Ralat.'));
            redirect('akaun.php?v=invois');
        }
        http_response_code(400);
        exit;
    }

    // GET
    $c = cus_current($pdo);
    if ($c === null) {
        $d = FmPoints::normPhone(cus_str($_GET, 'd', 20));
        if ($d !== null && hash_equals(FmPoints::regKey($d), cus_str($_GET, 'k', 40))) {
            $ex = $pts->customerByPhone($d);
            if ($ex !== null && $ex['password_hash'] !== null) cus_login_form('', $d, 'Akaun ini sudah didaftarkan. Sila log masuk.');
            cus_register_form($d, cus_str($_GET, 'k', 40));
        }
        if (cus_str($_GET, 'lupa', 1) === '1') cus_forgot_form();
        $rt = cus_str($_GET, 'reset', 80);
        if ($rt !== '') {
            if ($pts->resetLookup($rt) === null) cus_login_form('Pautan set semula tidak sah atau sudah tamat. Minta pautan baharu.');
            cus_reset_form($rt);
        }
        $rc = cus_str($_GET, 'r', 30);
        if ($rc !== '' && $pts->referrerFromCode($rc) !== null) cus_ref_form($rc);
        cus_login_form('', '', cus_flash());
    }
    $cid = (int) $c['id'];
    $flash = cus_flash();
    $notice = $flash === '' ? '' : (str_starts_with($flash, 'ERR:') ? '<p class="error" role="alert">' . e(substr($flash, 4)) . '</p>' : '<p class="fm-notice" role="status">' . e($flash) . '</p>');
    if (isset($_GET['gimg'])) {
        // Gambar hadiah (V2.324): hanya pelanggan log masuk, hanya item Pointshop aktif.
        $gi = is_string($_GET['gimg']) && ctype_digit($_GET['gimg']) ? $pts->rewardImage((int) $_GET['gimg']) : null;
        if ($gi === null) { http_response_code(404); exit; }
        header('Content-Type: ' . $gi['mime']);
        header('Content-Length: ' . filesize($gi['path']));
        header('Cache-Control: private, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        readfile($gi['path']);
        exit;
    }
    $bal = $pts->balance($cid);
    $head = '<section class="panel fm-card fm-cus-bal"><div><span class="muted small">' . e((string) ($c['name'] ?? 'Pelanggan')) . ' &middot; ' . e(substr((string) $c['phone'], 0, 4) . '****' . substr((string) $c['phone'], -3)) . '</span><strong class="fm-cus-pts">' . number_format($bal['available']) . ' point</strong>'
        . '<span class="muted small">' . ($bal['held'] > 0 ? 'Ditahan untuk tebusan menunggu: ' . number_format($bal['held']) . ' &middot; ' : '') . ($bal['expires'] !== null ? 'Tamat ' . e(cus_date($bal['expires'])) . ' jika tiada pembelian baharu' : 'Belum ada point') . '</span></div></section>';
    $v = cus_str($_GET, 'v', 10);
    if (!in_array($v, ['profil', 'hadiah', 'invois', 'sejarah'], true)) $v = 'profil';
    $csrf = csrf();
    if ($v === 'profil') {
        $pr = $pts->profile($cid);
        $mine = $pts->mine($cid);
        $pendingN = 0;
        foreach ($mine as $m) if ((string) $m['status'] === 'pending') $pendingN++;
        $todo = '';
        $today = strtotime(date('Y-m-d'));
        foreach ($pts->invoices($cid) as $inv) {
            foreach ($inv['lines'] as $l) {
                if ($l['state'] !== 'can') continue;
                $left = max(0, (int) round((strtotime((string) $l['deadline']) - $today) / 86400));
                $todo .= '<li><span><b>Aktifkan waranti 1 tahun</b><br><span class="muted small">' . e((string) $inv['no']) . ' &middot; ' . e((string) $l['name']) . ' &middot; ' . ($left > 0 ? 'tinggal ' . $left . ' hari' : 'hari ini hari terakhir') . '</span></span><a class="fm-cus-pill" href="akaun.php?v=invois&amp;q=' . rawurlencode((string) $inv['no']) . '">Aktifkan</a></li>';
            }
        }
        foreach ($mine as $m) {
            if ((string) $m['status'] !== 'pending') continue;
            $todo .= '<li><span><b>Ambil ' . e((string) $m['item_name']) . '</b><br><span class="muted small">' . e((string) $m['branch_name']) . ' &middot; sebelum ' . e(cus_date((string) $m['expires_at'])) . '</span></span><a class="fm-cus-pill" href="akaun.php?v=hadiah">Menunggu</a></li>';
        }
        $nm = (string) ($pr['name'] ?? '');
        $stt = $pts->referralStats($cid);
        $link = 'https://' . (string) ($_SERVER['HTTP_HOST'] ?? 'fixmobile.my') . '/akaun.php?r=' . FmPoints::refCode($cid);
        $rb = $pts->rules()['referral_bonus'];
        $ph = (string) $c['phone'];
        $h = '<div class="fm-cus-cols"><div><section class="panel fm-card fm-cus-prof"><div class="fm-cus-who"><span class="fm-cus-av">' . e(mb_strtoupper(mb_substr($nm !== '' ? $nm : 'P', 0, 1))) . '</span><span><span class="muted small">Selamat datang,</span><b>' . e($nm !== '' ? $nm : 'Pelanggan') . '</b></span><span class="fm-cus-st fm-cus-st-done">Aktif</span></div>'
            . '<strong class="fm-cus-pts">' . number_format($bal['available']) . ' point</strong><span class="muted small">' . ($bal['held'] > 0 ? 'Ditahan ' . number_format($bal['held']) . ' &middot; ' : '') . ($bal['expires'] !== null ? 'Tamat ' . e(cus_date($bal['expires'])) . ' jika tiada pembelian baharu' : 'Belum ada point') . '</span>'
            . '<div class="fm-cus-quick"><a href="akaun.php?v=hadiah">Tebusan saya' . ($pendingN > 0 ? ' (' . $pendingN . ')' : '') . '</a><a href="akaun.php?v=invois">Sejarah repair</a></div></section>'
            . '<section class="fm-cus-ward"><span class="fm-cus-sh">1</span><span><b>Waranti 1 tahun</b><br><span class="muted small">Aktifkan dalam ' . (int) $pts->rules()['activate_days'] . ' hari selepas bayaran, di tab Invois &amp; waranti.</span></span></section>'
            . '<section class="panel fm-card"><h2>Perlu tindakan</h2>' . ($todo !== '' ? '<ul class="fm-cus-list">' . $todo . '</ul>' : '<p class="muted small">Tiada tindakan diperlukan.</p>') . '</section></div><div>'
            . '<section class="panel fm-card"><div class="fm-cus-hd"><h2>Maklumat diri</h2><a class="fm-cus-pill" href="akaun.php?v=profil&amp;edit=1#kemas">Kemas kini</a></div>';
        if (cus_str($_GET, 'edit', 1) === '1') {
            $h .= '<form id="kemas" method="post" action="akaun.php" class="fm-cus-edit"><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="do" value="profile">'
                . '<label>Nama<input name="name" maxlength="100" value="' . e($nm) . '" required></label><label>Tarikh lahir<input type="date" name="birth" value="' . e((string) ($pr['birth_date'] ?? '')) . '" min="1900-01-01" max="' . e(date('Y-m-d')) . '"></label>'
                . '<label>Emel<input type="email" name="email" maxlength="100" value="' . e((string) ($pr['email'] ?? '')) . '"></label><label>Alamat<input name="address" maxlength="255" value="' . e((string) ($pr['address'] ?? '')) . '"></label>'
                . '<label>No. telefon (log masuk, tidak boleh ditukar sendiri)<input value="' . e(substr($ph, 0, 4) . '-' . substr($ph, 4)) . '" disabled></label><div class="fm-cus-btns"><a class="btn ghost" href="akaun.php?v=profil">Batal</a><button type="submit">Simpan</button></div></form>';
        } else {
            $bd = (string) ($pr['birth_date'] ?? '');
            $h .= '<ul class="fm-cus-list fm-cus-kv"><li><span class="muted">Nama</span><span>' . e($nm !== '' ? $nm : '-') . '</span></li><li><span class="muted">Tarikh lahir</span><span>' . ($bd !== '' ? e(date('d-m-Y', strtotime($bd))) : '-') . '</span></li>'
                . '<li><span class="muted">Telefon</span><span>' . e(substr($ph, 0, 4) . '-' . substr($ph, 4)) . '</span></li><li><span class="muted">Emel</span><span>' . e((string) ($pr['email'] ?? '') !== '' ? (string) $pr['email'] : '-') . '</span></li>'
                . '<li><span class="muted">Alamat</span><span>' . e((string) ($pr['address'] ?? '') !== '' ? (string) $pr['address'] : '-') . '</span></li></ul>';
        }
        $h .= '</section>';
        if ($rb > 0) {
            $h .= '<section class="panel fm-card"><h2>Kongsi dan dapat point</h2><p class="muted small">Setiap kawan yang layak anda jemput memberi anda ' . number_format($rb) . ' point percuma. Kawan layak selepas mendaftar dengan pautan ini dan membuat bayaran pertama.</p>'
                . '<div class="fm-cus-copy"><input id="fm-ref" readonly value="' . e($link) . '" aria-label="Pautan jemputan"><button type="button" data-fm-copy="fm-ref">Salin</button></div><p class="muted small">Kawan layak: ' . $stt['qualified'] . ' daripada ' . $stt['invited'] . ' jemputan.</p></section>';
        }
        cus_page('Profil', $notice . $h . '</div></div>', $c, 'profil');
    }
    if ($v === 'hadiah') {
        $branches = $pts->pickupBranches();
        $branch = cus_id($_GET, 'branch');
        $b = '';
        foreach ($branches as $br) if ($br['id'] === $branch) $b = $br['name'];
        $h = '<section class="panel fm-card"><h2>Pilih hadiah</h2><form method="get" action="akaun.php" class="inline" data-fm-auto><input type="hidden" name="v" value="hadiah"><label>Ambil di cawangan<select name="branch"><option value="0">Pilih cawangan</option>';
        foreach ($branches as $br) $h .= '<option value="' . $br['id'] . '"' . ($br['id'] === $branch ? ' selected' : '') . '>' . e($br['name']) . '</option>';
        $h .= '</select></label><noscript><button type="submit">Pilih</button></noscript></form>';
        if ($b === '') {
            $h .= '<p class="muted">Pilih cawangan dahulu untuk lihat hadiah dan stok.</p>';
        } else {
            $rw = $pts->rewards($branch);
            if (!$rw) $h .= '<p class="muted">Tiada hadiah tersedia buat masa ini.</p>';
            $per = 16;
            $pages = max(1, (int) ceil(count($rw) / $per));
            $pg = min($pages, max(1, cus_id($_GET, 'pg')));
            $total = count($rw);
            $rw = array_slice($rw, ($pg - 1) * $per, $per);
            $h .= '<ul class="fm-cus-grid">';
            foreach ($rw as $r) {
                $can = (int) $r['left'] > 0 && $bal['available'] >= (int) $r['point'];
                $pic = (string) ($r['image'] ?? '') !== ''
                    ? '<img loading="lazy" src="akaun.php?gimg=' . (int) $r['id'] . '" alt="">'
                    : '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M20 12v9H4v-9M2 7h20v5H2zM12 21V7M12 7H7.5a2.5 2.5 0 010-5C11 2 12 7 12 7zM12 7h4.5a2.5 2.5 0 000-5C13 2 12 7 12 7z"/></svg>';
                $note = (int) $r['left'] > 0 ? ($bal['available'] >= (int) $r['point'] ? '' : 'Point tidak cukup') : 'Stok habis';
                $h .= '<li class="fm-cus-gift' . ($can ? '' : ' is-off') . '"><div class="fm-cus-gpic">' . $pic . '</div><b class="fm-cus-gname">' . e((string) $r['name']) . '</b><span class="fm-cus-gpt">' . number_format((int) $r['point']) . ' point</span>'
                    . ($can ? '<form method="post" action="akaun.php"><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="do" value="request"><input type="hidden" name="item" value="' . (int) $r['id'] . '"><input type="hidden" name="branch" value="' . $branch . '"><button type="submit">Tebus</button></form>'
                        : '<span class="muted small">' . $note . '</span>') . '</li>';
            }
            $h .= '</ul>';
            if ($pages > 1) $h .= FmRepairPages::roundPager($pg, $pages, $total, 'hadiah', static fn (int $n): string => 'akaun.php?v=hadiah&branch=' . $branch . '&pg=' . $n);
        }
        $h .= '</section><section class="panel fm-card"><h2>Tebusan saya</h2>';
        $mine = $pts->mine($cid);
        if (!$mine) $h .= '<p class="muted">Belum ada tebusan.</p>';
        else {
            $h .= '<ul class="fm-cus-list">';
            foreach ($mine as $r) {
                $st = (string) $r['status'];
                $h .= '<li><span><b>' . e((string) $r['item_name']) . '</b><br><span class="muted small">' . e((string) $r['branch_name']) . ' &middot; ' . e(cus_date((string) $r['created_at'])) . ($st === 'pending' ? ' &middot; ambil sebelum ' . e(cus_date((string) $r['expires_at'])) : '') . ($st === 'rejected' && $r['reason'] ? ' &middot; ' . e((string) $r['reason']) : '') . '</span></span>'
                    . '<span class="fm-cus-act"><span class="fm-cus-st fm-cus-st-' . e($st) . '">' . e(FmPoints::STATUS[$st] ?? $st) . '</span>'
                    . ($st === 'pending' ? '<form method="post" action="akaun.php"><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="do" value="cancel"><input type="hidden" name="id" value="' . (int) $r['id'] . '"><button type="submit" class="ghost">Batal</button></form>' : '') . '</span></li>';
            }
            $h .= '</ul><p class="muted small">Tunjuk skrin ini kepada staf di cawangan. Point ditolak selepas staf mengesahkan hadiah diambil.</p>';
        }
        cus_page('Hadiah', $notice . $head . $h . '</section>', $c, 'hadiah');
    }
    if ($v === 'invois') {
        $q = mb_strtolower(cus_str($_GET, 'q', 30));
        $invs = $pts->invoices($cid);
        $h = '<section class="panel fm-card"><h2>Invois dibayar</h2><form method="get" action="akaun.php" class="inline"><input type="hidden" name="v" value="invois"><label class="grow">Cari no. invois<input type="search" name="q" value="' . e($q) . '" maxlength="30"></label><button type="submit" class="ghost">Cari</button></form>';
        $shown = 0;
        $rows = '';
        foreach ($invs as $inv) {
            if ($q !== '' && !str_contains(mb_strtolower((string) $inv['no']), $q)) continue;
            $shown++;
            $n = max(1, count($inv['lines']));
            $first = true;
            $lines = $inv['lines'] ?: [null];
            foreach ($lines as $l) {
                $rows .= '<tr>';
                if ($first) {
                    $rows .= '<td class="l" rowspan="' . $n . '"><b>' . e((string) $inv['no']) . '</b><br><span class="muted small">' . e((string) $inv['title']) . '</span></td><td rowspan="' . $n . '">' . e(cus_date((string) $inv['paid_at'])) . '<br><span class="muted small">' . e((string) $inv['branch']) . '</span></td><td rowspan="' . $n . '"><b>' . e(cus_money((int) $inv['total_sen'])) . '</b>' . ((int) $inv['points'] > 0 ? '<br><span class="muted small">+' . number_format((int) $inv['points']) . ' point</span>' : '') . '</td>';
                    $first = false;
                }
                if ($l === null) { $rows .= '<td class="l">-</td><td>-</td></tr>'; continue; }
                $bt = (int) $l['basic'] > 0 ? '<br><span class="muted small">Basic: ' . e((string) $l['basic_text']) . '</span>' : '';
                $st = match ($l['state']) {
                    'active' => '<span class="fm-cus-st fm-cus-st-done">Aktif hingga ' . e(cus_date((string) $l['ends_on'])) . '</span>',
                    'can' => '<form method="post" action="akaun.php"><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="do" value="activate"><input type="hidden" name="kind" value="' . e((string) $inv['kind']) . '"><input type="hidden" name="line" value="' . (int) $l['id'] . '"><button type="submit" title="Aktifkan waranti setahun (jumlah 12 bulan)">Aktifkan</button></form><span class="muted small">sebelum ' . e(cus_date((string) $l['deadline'])) . ((int) $l['basic'] > 0 ? ' &middot; Basic: ' . e((string) $l['basic_text']) : '') . '</span>',
                    'expired' => '<span class="fm-cus-st fm-cus-st-expired">Tamat tempoh aktif</span>' . $bt,
                    'legacy' => '<span class="muted small">Waranti asal</span>',
                    default => $l['state'] === 'none' ? '<span class="muted small">' . e((string) ($l['why'] ?? '')) . '</span>' : '-',
                };
                $rows .= '<td class="l">' . e((string) $l['name']) . ((int) $l['qty'] > 1 ? ' &times;' . (int) $l['qty'] : '') . ((int) $l['months'] === 12 ? ' <span class="fm-pill fm-ok">12 bulan</span>' : '') . '</td><td>' . $st . '</td></tr>';
            }
        }
        if ($rows !== '') $h .= '<div class="fm-table-wrap"><table class="fm-list fm-cus-invt"><thead><tr><th>Invois</th><th>Tarikh</th><th>Jumlah</th><th>Item</th><th>Waranti</th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
        if ($shown === 0) $h .= '<p class="muted">' . ($q !== '' ? 'Invois itu tiada dalam akaun anda.' : 'Belum ada invois yang dibayar penuh untuk nombor telefon ini.') . '</p>';
        cus_page('Invois & waranti', $notice . $head . $h . '</section>', $c, 'invois');
    }
    $h = '<section class="panel fm-card"><h2>Sejarah point</h2><div class="fm-table-wrap"><table class="fm-list fm-cus-hist"><thead><tr><th>Tarikh</th><th>Butiran</th><th>Point</th></tr></thead><tbody>';
    $kinds = ['earn' => 'Pembelian', 'redeem' => 'Tebus hadiah', 'expire' => 'Tamat tempoh', 'adjust' => 'Pelarasan', 'legacy' => 'Baki sistem lama'];
    foreach ($pts->history($cid, 60) as $r) {
        $n = (int) $r['points'];
        $h .= '<tr><td>' . e(cus_date((string) $r['created_at'])) . '</td><td class="l">' . e(cus_kind($r)) . ($r['branch_name'] ? ' &middot; ' . e((string) $r['branch_name']) : '') . '</td><td>' . ($n > 0 ? '+' : '') . number_format($n) . '</td></tr>';
    }
    cus_page('Sejarah point', $notice . $head . $h . '</tbody></table></div></section>', $c, 'sejarah');
} catch (Throwable $ex) {
    error_log('Fix Mobile akaun pelanggan tidak tersedia: ' . $ex::class . ' ' . $ex->getMessage());
    fail_page(503);
}
