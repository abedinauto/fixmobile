<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/auth.php';
web_start();
$message = '';
try {
    $pdo = db();
    if (current_user($pdo)) redirect('dashboard.php');
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        $result = login($pdo, $_POST['username'] ?? null, $_POST['password'] ?? null, (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        if ($result === 'ok') redirect('dashboard.php');
        http_response_code($result === 'limited' ? 429 : 401);
        $message = 'Log masuk tidak berjaya. Semak ID dan kata laluan atau cuba lagi kemudian.';
    } elseif (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { http_response_code(405); exit; }
} catch (Throwable $ex) { error_log('Fix Mobile testing login unavailable'); fail_page(503); }
?>
<!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><title>Log masuk | Fix Mobile V2.05</title><link rel="stylesheet" href="style.css?v=2.362-menu-hitam-kuning"></head><body>
<header><div class="brand">FIX <b>MOBILE</b><small>BUSINESS MANAGEMENT</small></div><span class="tag">V2.05 · TESTING</span></header>
<main class="login"><section><p class="kicker">SISTEM PENGURUSAN PERNIAGAAN</p><h1>Satu sistem.<br><b>Semua operasi.</b></h1><p class="muted">Urus pembaikan, jualan, stok dan prestasi cawangan Fix Mobile dalam satu tempat.</p></section><section class="panel"><h2>Selamat kembali</h2><p class="muted">Log masuk menggunakan akaun testing.</p>
<?php if ($message !== ''): ?><p class="error" role="alert"><?=e($message)?></p><?php endif; ?>
<form method="post" action="index.php"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><label for="username">ID pengguna</label><input id="username" name="username" autocomplete="username" maxlength="64" required><label for="password">Kata laluan</label><input id="password" name="password" type="password" autocomplete="current-password" maxlength="72" required><button type="submit">Log masuk</button></form><p class="muted small"><a href="setup.php?lupa=1">Lupa kata laluan?</a> &nbsp;·&nbsp; <a href="setup.php">Kali pertama? Sediakan akaun anda</a></p><p class="muted small">Akaun testing sahaja. Jangan gunakan kata laluan production.</p></section></main><footer>FIX MOBILE V2.05 · Ujian dalaman</footer></body></html>
