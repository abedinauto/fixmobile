<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/account-setup.php';
web_start();
$message = ''; $ok = ''; $mode = 'request'; $token = ''; $who = '';
try {
    $pdo = db();
    if (current_user($pdo)) redirect('dashboard.php');
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        if (!attempt_allowed($pdo, 'setup:' . $ip, 15, time())) { http_response_code(429); $message = 'Terlalu banyak cubaan. Cuba lagi sebentar.'; }
        elseif (isset($_POST['t'])) {
            $mode = 'set'; $token = is_string($_POST['t']) ? $_POST['t'] : '';
            $info = setup_lookup($pdo, $token);
            $name = $_POST['username'] ?? null;
            if (!$info) { $mode = 'dead'; }
            elseif (!setup_username_ok($name)) { $who = $info['username']; $message = 'ID pengguna mesti 3–64 aksara (huruf, nombor, titik, sengkang atau garis bawah).'; }
            elseif (!setup_password_ok($_POST['password'] ?? null, $_POST['confirm'] ?? null)) { $who = $info['username']; $message = 'Kata laluan mesti sekurang-kurangnya 8 aksara (maksimum 72 bait) dan pengesahan mesti sepadan.'; }
            else {
                $res = setup_complete($pdo, $token, (string)$name, (string)$_POST['password']);
                if ($res === 'ok') { $mode = 'done'; }
                elseif ($res === 'taken') { $who = $info['username']; $message = 'ID pengguna itu sudah digunakan. Pilih yang lain.'; }
                else $mode = 'dead';
            }
        } else {
            $email = setup_email($_POST['email'] ?? null);
            if ($email === null) { $message = 'Masukkan emel yang sah.'; }
            else { setup_request($pdo, $email, 'setup_send_mail'); $ok = 'Jika emel itu didaftarkan pada akaun staf yang belum siap, pautan telah dihantar. Semak peti masuk (dan spam). Pautan sah 30 minit.'; }
        }
    } elseif ($method === 'GET') {
        if (isset($_GET['t'])) {
            $info = setup_lookup($pdo, $_GET['t']);
            if ($info) { $mode = 'set'; $token = (string)$_GET['t']; $who = $info['username']; } else $mode = 'dead';
        }
    } else { http_response_code(405); exit; }
} catch (Throwable $ex) { error_log('Fix Mobile setup unavailable'); fail_page(503); }
?>
<!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><meta name="referrer" content="no-referrer"><title>Sediakan akaun | Fix Mobile</title><link rel="stylesheet" href="style.css"></head><body>
<header><div class="brand">FIX <b>MOBILE</b><small>BUSINESS MANAGEMENT</small></div><span class="tag">TESTING</span></header>
<main class="login"><section><p class="kicker">KALI PERTAMA SAHAJA</p><h1>Sediakan<br><b>akaun anda.</b></h1><p class="muted">Pilih ID pengguna dan kata laluan anda sendiri. Selepas ini, log masuk seperti biasa.</p></section><section class="panel">
<?php if ($mode === 'done'): ?><h2>Siap</h2><p>Akaun anda sudah disediakan. Sila log masuk dengan ID dan kata laluan baharu.</p><p><a href="index.php">Ke halaman log masuk</a></p>
<?php elseif ($mode === 'dead'): ?><h2>Pautan tidak sah</h2><p class="error" role="alert">Pautan ini tamat tempoh, sudah digunakan atau tidak sah.</p><p><a href="setup.php">Minta pautan baharu</a></p>
<?php elseif ($mode === 'set'): ?><h2>Pilih ID dan kata laluan</h2>
<?php if ($message !== ''): ?><p class="error" role="alert"><?=e($message)?></p><?php endif; ?>
<form method="post" action="setup.php"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="t" value="<?=e($token)?>"><label for="username">ID pengguna baharu</label><input id="username" name="username" value="<?=e((string)($_POST['username'] ?? $who))?>" autocomplete="username" maxlength="64" required><label for="password">Kata laluan (min. 8 aksara)</label><input id="password" name="password" type="password" autocomplete="new-password" maxlength="72" required><label for="confirm">Sahkan kata laluan</label><input id="confirm" name="confirm" type="password" autocomplete="new-password" maxlength="72" required><button type="submit">Simpan akaun</button></form>
<?php else: ?><h2>Masukkan emel anda</h2><p class="muted">Gunakan emel yang didaftarkan oleh pemilik dalam rekod staf anda. Kami hantar pautan sekali guna ke emel itu.</p>
<?php if ($message !== ''): ?><p class="error" role="alert"><?=e($message)?></p><?php endif; ?>
<?php if ($ok !== ''): ?><p role="status"><?=e($ok)?></p><?php endif; ?>
<form method="post" action="setup.php"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><label for="email">Emel</label><input id="email" name="email" type="email" autocomplete="email" maxlength="120" required><button type="submit">Hantar pautan</button></form><p class="muted small"><a href="index.php">Sudah ada akaun? Log masuk</a></p>
<?php endif; ?>
</section></main><footer>FIX MOBILE · Ujian dalaman</footer></body></html>
