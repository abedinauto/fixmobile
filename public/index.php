<?php
declare(strict_types=1);

use FixMobile\{Auth, Config, Csrf, Database, Forbidden, Http, PartService, Permissions, RateLimiter, RepairPages, RepairService, Session};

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
        $nav = '<header><a class="brand" href="/"><img src="/logo.png" alt="" width="32" height="31"><span>Fix<b>Mobile</b></span></a><nav><a href="/repairs">Repair</a>'
            . (Permissions::can($user, 'parts.view') ? '<a href="/parts">Stok alat ganti</a>' : '') . '</nav>'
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

// Setiap tindakan disemak kebenarannya. Servis juga menyemak semula (pertahanan berlapis).
set_exception_handler(static function (Throwable $e) use ($user): void {
    if ($e instanceof Forbidden) {
        http_response_code(403);
        render('Tiada kebenaran', '<p class="error">Anda tiada kebenaran untuk tindakan ini.</p>', $user);
    }
    error_log('[fixmobile] ' . $e::class . ': ' . $e->getMessage());
    http_response_code(500);
    echo 'Ralat dalaman.';
});

$repairs = new RepairService($db);
$partsSvc = new PartService($db);
$post = static fn (string $k): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';

function showRepair(array $user, RepairService $repairs, int $id, string $error = ''): never
{
    $repair = $repairs->find($user, $id);
    if ($repair === null) {
        notFound($user);
    }
    if ($error !== '') {
        http_response_code(422);
    }
    render((string) $repair['ticket_no'], RepairPages::show($user, $repair, [
        'history' => $repairs->history($id),
        'parts' => $repairs->parts($id),
        'payments' => $repairs->payments($id),
        'summary' => $repairs->summary($id),
        'available' => $repairs->availableParts($repair),
    ], Csrf::token(), $error), $user);
}

/** @param array{ok:bool,error?:string} $result */
function afterRepairAction(array $user, RepairService $repairs, int $id, array $result): never
{
    if (!$result['ok']) {
        showRepair($user, $repairs, $id, $result['error'] ?? 'Ralat.');
    }
    Http::redirect('/repairs/' . $id);
}

if ($path === '/' && $method === 'GET') {
    Http::redirect('/repairs');
}

if ($path === '/repairs' && $method === 'GET') {
    Permissions::require($user, 'repair.view');
    $status = is_string($_GET['status'] ?? null) && $_GET['status'] !== '' ? $_GET['status'] : null;
    $q = is_string($_GET['q'] ?? null) ? mb_substr($_GET['q'], 0, 60) : '';
    render('Repair', RepairPages::list($repairs->list($user, $status, $q), $status, $q), $user);
}

if ($path === '/repairs/new' && $method === 'GET') {
    Permissions::require($user, 'repair.create');
    render('Tiket baru', RepairPages::form(Csrf::token(), $repairs->branches($user), RepairService::isAdmin($user)), $user);
}

if ($path === '/repairs' && $method === 'POST') {
    Permissions::require($user, 'repair.create');
    $input = array_map(static fn ($v) => is_string($v) ? $v : '', $_POST);
    $result = $repairs->create($user, $input);
    if (!$result['ok']) {
        http_response_code(422);
        render('Tiket baru', RepairPages::form(Csrf::token(), $repairs->branches($user), RepairService::isAdmin($user), $input, $result['errors']), $user);
    }
    Http::redirect('/repairs/' . $result['id']);
}

if (preg_match('#^/repairs/(\d{1,10})$#', $path, $m) && $method === 'GET') {
    Permissions::require($user, 'repair.view');
    showRepair($user, $repairs, (int) $m[1]);
}

if (preg_match('#^/repairs/(\d{1,10})/status$#', $path, $m) && $method === 'POST') {
    Permissions::require($user, 'repair.update');
    afterRepairAction($user, $repairs, (int) $m[1], $repairs->changeStatus($user, (int) $m[1], $post('status'), $post('note')));
}

if (preg_match('#^/repairs/(\d{1,10})/labour$#', $path, $m) && $method === 'POST') {
    Permissions::require($user, 'repair.charge');
    afterRepairAction($user, $repairs, (int) $m[1], $repairs->setLabour($user, (int) $m[1], $post('labour')));
}

if (preg_match('#^/repairs/(\d{1,10})/parts$#', $path, $m) && $method === 'POST') {
    Permissions::require($user, 'repair.parts');
    afterRepairAction($user, $repairs, (int) $m[1], $repairs->addPart($user, (int) $m[1], (int) $post('part_id'), (int) $post('qty')));
}

if (preg_match('#^/repairs/(\d{1,10})/parts/(\d{1,10})/remove$#', $path, $m) && $method === 'POST') {
    Permissions::require($user, 'repair.parts');
    afterRepairAction($user, $repairs, (int) $m[1], $repairs->removePart($user, (int) $m[1], (int) $m[2]));
}

if (preg_match('#^/repairs/(\d{1,10})/payments$#', $path, $m) && $method === 'POST') {
    Permissions::require($user, $post('type') === 'refund' ? 'payment.refund' : 'payment.create');
    afterRepairAction($user, $repairs, (int) $m[1], $repairs->addPayment($user, (int) $m[1], $post('type'), $post('method'), $post('amount'), $post('reference'), $post('note')));
}

if ($path === '/parts' && $method === 'GET') {
    Permissions::require($user, 'parts.view');
    $q = is_string($_GET['q'] ?? null) ? mb_substr($_GET['q'], 0, 60) : '';
    render('Stok alat ganti', RepairPages::parts($user, $partsSvc->list($user, $q), $q, Csrf::token(), $repairs->branches($user)), $user);
}

if ($path === '/parts' && $method === 'POST') {
    Permissions::require($user, 'parts.manage');
    $input = array_map(static fn ($v) => is_string($v) ? $v : '', $_POST);
    $result = $partsSvc->create($user, $input);
    if (!$result['ok']) {
        http_response_code(422);
        render('Stok alat ganti', RepairPages::parts($user, $partsSvc->list($user), '', Csrf::token(), $repairs->branches($user), $input, $result['errors']), $user);
    }
    Http::redirect('/parts');
}

if (preg_match('#^/parts/(\d{1,10})/adjust$#', $path, $m) && $method === 'POST') {
    Permissions::require($user, 'parts.manage');
    $change = preg_match('/^-?\d{1,6}$/', trim($post('change'))) ? (int) $post('change') : 0;
    $result = $partsSvc->adjust($user, (int) $m[1], $change, $post('note'));
    if (!$result['ok']) {
        http_response_code(422);
        render('Stok alat ganti', RepairPages::parts($user, $partsSvc->list($user), '', Csrf::token(), $repairs->branches($user), [], [], $result['error']), $user);
    }
    Http::redirect('/parts');
}

notFound($user);
