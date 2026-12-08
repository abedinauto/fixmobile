<?php
declare(strict_types=1);

use FixMobile\{Auth, Config, Csrf, Database, Http, RateLimiter, Session};

require dirname(__DIR__) . '/src/bootstrap.php';

ini_set('display_errors', '0');
Http::securityHeaders();

try {
    $config = Config::load(dirname(__DIR__) . '/.env');
    $db = Database::connect($config);
} catch (Throwable $e) {
    error_log('[fixmobile] startup: ' . $e->getMessage());
    http_response_code(503);
    exit('Perkhidmatan tidak tersedia.');
}

Session::start($config);
$auth = new Auth($db, new RateLimiter($db, $config->int('LOGIN_MAX_ATTEMPTS', 5), $config->int('LOGIN_WINDOW_SECONDS', 900)));

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$user = null;
if (isset($_SESSION['uid'])) {
    $user = $auth->currentUser((int) $_SESSION['uid'], (int) ($_SESSION['sv'] ?? 0));
    if ($user === null) {
        Session::destroy();
        Session::start($config);
    }
}

function render(string $title, string $body): never
{
    echo '<!doctype html><html lang="ms"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . Http::e($title) . ' | Fix Mobile</title>'
        . '<link rel="stylesheet" href="/app.css"></head><body>' . $body . '</body></html>';
    exit;
}

function loginPage(string $error = '', string $username = ''): never
{
    $err = $error !== '' ? '<p class="error" role="alert">' . Http::e($error) . '</p>' : '';
    render('Log masuk', '<main class="card"><h1>Fix<b>Mobile</b></h1>' . $err
        . '<form method="post" action="/login" autocomplete="on">'
        . '<input type="hidden" name="csrf" value="' . Http::e(Csrf::token()) . '">'
        . '<label>Nama pengguna<input name="username" required maxlength="64" autocomplete="username" value="' . Http::e($username) . '"></label>'
        . '<label>Kata laluan<input type="password" name="password" required maxlength="1024" autocomplete="current-password"></label>'
        . '<button type="submit">Log masuk</button></form></main>');
}

switch ("{$method} {$path}") {
    case 'GET /login':
        if ($user) {
            Http::redirect('/');
        }
        loginPage();

    case 'POST /login':
        if (!Csrf::check($_POST['csrf'] ?? null)) {
            http_response_code(400);
            loginPage('Sesi tamat. Sila cuba lagi.');
        }
        $username = (string) ($_POST['username'] ?? '');
        $result = $auth->attempt($username, (string) ($_POST['password'] ?? ''), Http::clientIp());
        if (!$result['ok']) {
            http_response_code($result['error'] === Auth::BLOCKED_ERROR ? 429 : 401);
            Csrf::rotate();
            loginPage($result['error'], mb_substr($username, 0, 64));
        }
        Session::login($result['user']);
        Http::redirect('/');

    case 'POST /logout':
        if (Csrf::check($_POST['csrf'] ?? null)) {
            Session::destroy();
        }
        Http::redirect('/login');

    case 'GET /':
        if (!$user) {
            Http::redirect('/login');
        }
        render('Utama', '<main class="card"><h1>Fix<b>Mobile</b></h1>'
            . '<p>Selamat datang, <strong>' . Http::e($user['username']) . '</strong> (' . Http::e($user['role']) . ').</p>'
            . '<p class="muted">Modul Repair akan datang.</p>'
            . '<form method="post" action="/logout"><input type="hidden" name="csrf" value="' . Http::e(Csrf::token()) . '">'
            . '<button type="submit">Log keluar</button></form></main>');

    default:
        http_response_code(404);
        render('Tidak dijumpai', '<main class="card"><p>Halaman tidak dijumpai.</p></main>');
}
