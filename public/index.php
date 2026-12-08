<?php
declare(strict_types=1);

use FixMobile\{Auth, Config, Csrf, Database, Http, RateLimiter, RepairPages, RepairService, Session};

// Pelayan pembangunan PHP: biar fail statik (CSS) dihidang terus.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH)) && !str_ends_with((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '.php')) {
    return false;
}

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

function render(string $title, string $body, ?array $user = null): never
{
    $nav = '';
    if ($user !== null) {
        $nav = '<header><a class="brand" href="/">Fix<b>Mobile</b></a><nav><a href="/repairs">Repair</a></nav>'
            . '<form method="post" action="/logout"><input type="hidden" name="csrf" value="' . Http::e(Csrf::token()) . '">'
            . '<span class="muted">' . Http::e($user['username']) . '</span> <button type="submit" class="link">Log keluar</button></form></header>';
    }
    echo '<!doctype html><html lang="ms"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . Http::e($title) . ' | Fix Mobile</title>'
        . '<link rel="stylesheet" href="/app.css"></head><body' . ($user ? ' class="app"' : '') . '>'
        . $nav . ($user ? '<main class="page">' . $body . '</main>' : $body) . '</body></html>';
    exit;
}

function loginPage(string $error = '', string $username = ''): never
{
    $err = $error !== '' ? '<p class="error" role="alert">' . Http::e($error) . '</p>' : '';
    render('Log masuk', '<main class="card"><img class="logo" src="/logo.png" alt="Logo FixMobile" width="140" height="135"><h1>Fix<b>Mobile</b></h1>' . $err
        . '<form method="post" action="/login" autocomplete="on">'
        . '<input type="hidden" name="csrf" value="' . Http::e(Csrf::token()) . '">'
        . '<label>Nama pengguna<input name="username" required maxlength="64" autocomplete="username" value="' . Http::e($username) . '"></label>'
        . '<label>Kata laluan<input type="password" name="password" required maxlength="1024" autocomplete="current-password"></label>'
        . '<button type="submit">Log masuk</button></form></main>');
}

function notFound(?array $user): never
{
    http_response_code(404);
    render('Tidak dijumpai', '<p>Halaman tidak dijumpai.</p>', $user);
}

// Laluan awam
if ($path === '/login') {
    if ($method === 'GET') {
        if ($user) {
            Http::redirect('/');
        }
        loginPage();
    }
    if ($method === 'POST') {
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
    }
}

if ($path === '/logout' && $method === 'POST') {
    if (Csrf::check($_POST['csrf'] ?? null)) {
        Session::destroy();
    }
    Http::redirect('/login');
}

// Semua laluan lain memerlukan log masuk.
if ($user === null) {
    Http::redirect('/login');
}
// Semua POST selepas ini mesti ada CSRF yang sah.
if ($method === 'POST' && !Csrf::check($_POST['csrf'] ?? null)) {
    http_response_code(400);
    render('Ralat', '<p class="error">Sesi tamat. Muat semula halaman dan cuba lagi.</p>', $user);
}

$repairs = new RepairService($db);

if ($path === '/' && $method === 'GET') {
    Http::redirect('/repairs');
}

if ($path === '/repairs' && $method === 'GET') {
    $status = is_string($_GET['status'] ?? null) && $_GET['status'] !== '' ? $_GET['status'] : null;
    $q = is_string($_GET['q'] ?? null) ? mb_substr($_GET['q'], 0, 60) : '';
    render('Repair', RepairPages::list($repairs->list($user, $status, $q), $status, $q), $user);
}

if ($path === '/repairs/new' && $method === 'GET') {
    render('Tiket baru', RepairPages::form(Csrf::token(), $repairs->branches($user), RepairService::isAdmin($user)), $user);
}

if ($path === '/repairs' && $method === 'POST') {
    $input = array_map(static fn ($v) => is_string($v) ? $v : '', $_POST);
    $result = $repairs->create($user, $input);
    if (!$result['ok']) {
        http_response_code(422);
        render('Tiket baru', RepairPages::form(Csrf::token(), $repairs->branches($user), RepairService::isAdmin($user), $input, $result['errors']), $user);
    }
    Http::redirect('/repairs/' . $result['id']);
}

if (preg_match('#^/repairs/(\d{1,10})$#', $path, $m) && $method === 'GET') {
    $repair = $repairs->find($user, (int) $m[1]);
    if ($repair === null) {
        notFound($user);
    }
    render((string) $repair['ticket_no'], RepairPages::show($repair, $repairs->history((int) $repair['id']), Csrf::token()), $user);
}

if (preg_match('#^/repairs/(\d{1,10})/status$#', $path, $m) && $method === 'POST') {
    $id = (int) $m[1];
    $result = $repairs->changeStatus($user, $id, (string) ($_POST['status'] ?? ''), (string) ($_POST['note'] ?? ''));
    if (!$result['ok']) {
        $repair = $repairs->find($user, $id);
        if ($repair === null) {
            notFound($user);
        }
        http_response_code(422);
        render((string) $repair['ticket_no'], RepairPages::show($repair, $repairs->history($id), Csrf::token(), $result['error']), $user);
    }
    Http::redirect('/repairs/' . $id);
}

notFound($user);
