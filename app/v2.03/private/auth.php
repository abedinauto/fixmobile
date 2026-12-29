<?php
declare(strict_types=1);

const FM_DB = 'fixmobil_ai_test';
const FM_USER = 'fixmobil_ai_user';
const FM_ROLES = ['owner', 'admin', 'staff'];
const FM_IDLE = 1800;
const FM_MAX_SESSION = 28800;
function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function role_modules(string $role): array {
    return match ($role) {
        'owner' => ['Repair', 'Opay', 'Inventori', 'Pelanggan', 'Waranti', 'Staf & HR', 'Kewangan', 'Laporan', 'Tetapan'],
        'admin' => ['Repair', 'Opay', 'Inventori', 'Pelanggan', 'Waranti', 'Laporan operasi'],
        'staff' => ['Repair', 'Opay', 'Inventori', 'Pelanggan'],
        default => [],
    };
}
function fm_config_file(): string { return (defined('FM_RUNTIME_DIR') ? FM_RUNTIME_DIR : __DIR__) . '/config.local.json'; }
function fm_private_config(): array {
    static $c;
    if (is_array($c)) return $c;
    $file = fm_config_file();
    if (!is_file($file) || is_link($file) || (fileperms($file) & 0077) !== 0) throw new RuntimeException('Missing private config');
    return $c = json_decode((string)file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);
}
function db(): PDO {
    static $pdo;
    if ($pdo instanceof PDO) return $pdo;
    $c = fm_private_config();
    if (!is_array($c) || ($c['database'] ?? null) !== FM_DB || ($c['username'] ?? null) !== FM_USER || !is_string($c['password'] ?? null) || $c['password'] === '') throw new RuntimeException('Testing configuration only');
    $pdo = new PDO('mysql:host=localhost;dbname=' . FM_DB . ';charset=utf8mb4', FM_USER, $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 5]);
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== FM_DB) { $pdo = null; throw new RuntimeException('Unexpected database'); }
    return $pdo;
}
function fail_page(int $status): never { http_response_code($status); exit($status === 403 ? 'Akses ditolak.' : 'Sistem testing belum tersedia. Hubungi pentadbir.'); }
function web_start(): void {
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'none'; img-src 'self'" . (defined('FM_MAP') ? ' https://tile.openstreetmap.org' : '') . "; style-src 'self'; script-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    if (($_SERVER['HTTP_HOST'] ?? '') !== 'dev.fixmobile.my' || !in_array(strtolower((string)($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)) fail_page(403);
    ini_set('display_errors', '0');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    $dir = (defined('FM_RUNTIME_DIR') ? FM_RUNTIME_DIR : __DIR__) . '/sessions';
    if (!is_dir($dir) || is_link($dir) || (fileperms($dir) & 0077) !== 0 || !is_writable($dir)) fail_page(503);
    session_save_path($dir);
    session_name('FM203SESSION');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','domain'=>'','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
    if (!session_start()) fail_page(503);
}
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_ok(mixed $token): bool { return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token); }
function end_session(): void {
    $_SESSION = [];
    setcookie(session_name(), '', ['expires'=>time()-3600,'path'=>'/','domain'=>'','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
    session_destroy();
}
function redirect(string $target): never { header('Location: ' . $target, true, 303); exit; }
function session_valid(array $s, int $now): bool {
    return isset($s['uid'], $s['version'], $s['started'], $s['seen']) && is_int($s['uid']) && is_int($s['version']) && is_int($s['started']) && is_int($s['seen']) && $s['uid'] > 0 && $s['started'] <= $s['seen'] && $s['seen'] <= $now && $now - $s['seen'] < FM_IDLE && $now - $s['started'] < FM_MAX_SESSION;
}
function current_user(PDO $pdo): ?array {
    if (!isset($_SESSION['uid'])) return null;
    if (!session_valid($_SESSION, time())) { end_session(); redirect('index.php'); }
    $q = $pdo->prepare('SELECT id, username, role, active, session_version, branch_id FROM fm_v2_users WHERE id = ?');
    $q->execute([$_SESSION['uid']]);
    $u = $q->fetch();
    if (!$u || (int)$u['active'] !== 1 || (int)$u['session_version'] !== $_SESSION['version'] || !in_array($u['role'], FM_ROLES, true)) { end_session(); redirect('index.php'); }
    $_SESSION['seen'] = time();
    return $u;
}
const FM_LIMIT_WINDOW = 900;
// Atomically count an attempt before checking the password; a successful login gives it back (see login()).
function attempt_allowed(PDO $pdo, string $bucket, int $max, int $now): bool {
    $key = hash('sha256', $bucket);
    $pdo->beginTransaction();
    try {
        // Prune expired rows so the table does not grow without limit.
        $pdo->prepare('DELETE FROM fm_v2_login_limits WHERE window_start <= ? LIMIT 100')->execute([$now - FM_LIMIT_WINDOW]);
        $q = $pdo->prepare('INSERT INTO fm_v2_login_limits (bucket, window_start, attempts) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE attempts = IF(window_start <= ?, 1, LEAST(attempts + 1, 1000)), window_start = IF(window_start <= ?, ?, window_start)');
        $q->execute([$key, $now, $now-FM_LIMIT_WINDOW, $now-FM_LIMIT_WINDOW, $now]);
        $q = $pdo->prepare('SELECT attempts FROM fm_v2_login_limits WHERE bucket = ?');
        $q->execute([$key]);
        $count = (int)$q->fetchColumn();
        $pdo->commit();
        return $count <= $max;
    } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
}
function attempt_forgive(PDO $pdo, string $bucket): void {
    $q = $pdo->prepare('UPDATE fm_v2_login_limits SET attempts = IF(attempts > 0, attempts - 1, 0) WHERE bucket = ?');
    $q->execute([hash('sha256', $bucket)]);
}
function attempt_reset(PDO $pdo, string $bucket): void {
    $q = $pdo->prepare('DELETE FROM fm_v2_login_limits WHERE bucket = ?');
    $q->execute([hash('sha256', $bucket)]);
}
function login(PDO $pdo, mixed $username, mixed $password, string $ip): string {
    $now = time();
    if (!attempt_allowed($pdo, 'ip:' . $ip, 20, $now)) return 'limited';
    if (!is_string($username) || !is_string($password) || !preg_match('/^[a-zA-Z0-9_.-]{3,64}$/D', $username) || strlen($password) < 1 || strlen($password) > 72 || str_contains($password, "\0")) return 'invalid';
    $q = $pdo->prepare('SELECT id, password_hash, active, role, session_version FROM fm_v2_users WHERE username = ?');
    $q->execute([strtolower($username)]);
    $u = $q->fetch();
    if ($u && !attempt_allowed($pdo, 'account:' . $u['id'], 10, $now)) return 'limited';
    $hash = $u ? $u['password_hash'] : password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
    $valid = password_verify($password, $hash);
    if (!$u || !$valid || (int)$u['active'] !== 1 || !in_array($u['role'], FM_ROLES, true)) return 'invalid';
    // Only failed attempts count toward limits: undo this attempt for the shop IP and clear the account's failures.
    attempt_forgive($pdo, 'ip:' . $ip);
    attempt_reset($pdo, 'account:' . $u['id']);
    if (!session_regenerate_id(true)) throw new RuntimeException('Session regeneration failed');
    $_SESSION = ['uid'=>(int)$u['id'],'version'=>(int)$u['session_version'],'started'=>$now,'seen'=>$now,'csrf'=>bin2hex(random_bytes(32))];
    return 'ok';
}

// Shared navigation uses the existing server-side role permissions.
require_once __DIR__ . '/layout.php';
