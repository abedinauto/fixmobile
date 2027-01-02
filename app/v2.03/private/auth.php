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
        'owner' => ['Repair', 'Opay', 'Inventori', 'Pelanggan', 'Waranti', 'Sebut harga', 'Staf & HR', 'Kewangan', 'Laporan', 'Tetapan'],
        'admin' => ['Repair', 'Opay', 'Inventori', 'Pelanggan', 'Waranti', 'Sebut harga', 'Staf & HR', 'Laporan', 'Ringkasan kewangan', 'Reset kata laluan'],
        'staff' => ['Repair', 'Opay', 'Inventori', 'Pelanggan', 'Sebut harga'],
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
    if (!$u || !$valid || (int)$u['active'] !== 1 || !in_array($u['role'], FM_ROLES, true)) {
        if ($u && in_array($u['role'], ['owner', 'admin'], true)) FmAudit::log($pdo, ['id' => (int) $u['id'], 'role' => (string) $u['role']], 'staf', 'log_masuk_gagal', 'Staf ' . strtolower($username), 'Cubaan log masuk gagal (owner/admin)');
        return 'invalid';
    }
    // Only failed attempts count toward limits: undo this attempt for the shop IP and clear the account's failures.
    attempt_forgive($pdo, 'ip:' . $ip);
    attempt_reset($pdo, 'account:' . $u['id']);
    if (!session_regenerate_id(true)) throw new RuntimeException('Session regeneration failed');
    $_SESSION = ['uid'=>(int)$u['id'],'version'=>(int)$u['session_version'],'started'=>$now,'seen'=>$now,'csrf'=>bin2hex(random_bytes(32))];
    if (in_array($u['role'], ['owner', 'admin'], true)) FmAudit::log($pdo, ['id' => (int) $u['id'], 'role' => (string) $u['role']], 'staf', 'log_masuk', 'Staf ' . strtolower($username), 'Log masuk (owner/admin)');
    return 'ok';
}

// Shared navigation uses the existing server-side role permissions.
require_once __DIR__ . '/layout.php';

/**
 * V2.340 Log audit seluruh sistem (owner sahaja boleh baca, Tetapan > Log audit). Merekod siapa ubah apa, bila, nilai lama dan baharu.
 * Menulis log TIDAK PERNAH menghalang tindakan asal: jika jadual belum diimport atau ada ralat, ia senyap (error_log sahaja).
 * Medan sensitif (kata laluan, IC, akaun bank, token, gambar) tidak disimpan nilainya, hanya "(diubah)".
 */
final class FmAudit
{
    public const MODULES = ['jualan' => 'Jualan Opay', 'invois' => 'Invois repair', 'stok' => 'Stok & harga', 'gaji' => 'Gaji & komisen', 'kehadiran' => 'Kehadiran & syif', 'staf' => 'Staf & akaun', 'kewangan' => 'Kewangan', 'point' => 'Point pelanggan', 'sebutharga' => 'Sebut harga', 'tetapan' => 'Tetapan'];
    private const HIDE = '/pass|hash|token|secret|^ic$|ic_enc|bank_acc|bank_no|photo|image|receipt|passcode|salt|last4/i';
    private const SKIP = ['updated_at', 'created_at', 'session_version'];

    public static function log(PDO $db, ?array $actor, string $module, string $action, string $ref = '', string $summary = '', ?array $old = null, ?array $new = null): void
    {
        try {
            if ($actor !== null && isset($actor['id']) && !isset($actor['username'])) {
                $q = $db->prepare('SELECT username, role, branch_id FROM fm_v2_users WHERE id = ?');
                $q->execute([(int) $actor['id']]);
                $actor = ($q->fetch() ?: []) + $actor;
            }
            $enc = static fn (?array $a): ?string => $a === null || $a === [] ? null : mb_substr((string) json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 0, 60000);
            $db->prepare('INSERT INTO fm_v2_audit_log (actor_id, actor_name, actor_role, branch_id, module, action, ref, summary, old_json, new_json, ip) VALUES (?,?,?,?,?,?,?,?,?,?,?)')->execute([
                isset($actor['id']) ? (int) $actor['id'] : null, isset($actor['username']) ? mb_substr((string) $actor['username'], 0, 60) : null,
                isset($actor['role']) ? mb_substr((string) $actor['role'], 0, 12) : null, isset($actor['branch_id']) && $actor['branch_id'] !== null ? (int) $actor['branch_id'] : null,
                mb_substr($module, 0, 20), mb_substr($action, 0, 40), mb_substr($ref, 0, 80), mb_substr($summary, 0, 255), $enc($old), $enc($new),
                mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
            ]);
        } catch (Throwable $e) {
            error_log('Fix Mobile audit log failed: ' . get_class($e));
        }
    }

    /** Ambil gambar rekod sebelum tindakan; panggil ->done() selepas tindakan berjaya untuk merekod beza. $tables = [[jadual, lajur, nilai], ...] (nama dari kod sahaja). */
    public static function begin(PDO $db, ?array $actor, string $module, string $action, string $ref, array $tables, string $summary = ''): FmAuditJob
    {
        return new FmAuditJob($db, $actor, $module, $action, $ref, $summary, $tables, self::snap($db, $tables));
    }

    /** @internal */
    public static function snap(PDO $db, array $tables): array
    {
        $out = [];
        foreach ($tables as [$t, $col, $val]) {
            try {
                if (!preg_match('/^[a-z0-9_]+$/D', (string) $t) || !preg_match('/^[a-z0-9_]+$/D', (string) $col)) continue;
                $q = $db->prepare("SELECT * FROM {$t} WHERE {$col} = ? LIMIT 200");
                $q->execute([$val]);
                $rows = [];
                foreach ($q->fetchAll() as $i => $r) $rows[(string) ($r['id'] ?? $r['user_id'] ?? $r['name'] ?? $i)] = $r;
                $out[$t] = $rows;
            } catch (Throwable $e) { $out[$t] = []; }
        }
        return $out;
    }

    private static function cell(string $col, mixed $v): mixed
    {
        if ($v === null) return null;
        if (preg_match(self::HIDE, $col) === 1) return '(diubah)';
        return is_string($v) ? mb_substr($v, 0, 160) : $v;
    }

    /** @return array{0:array,1:array} [lama, baharu] hanya sel yang berubah, rekod baharu/dibuang diringkaskan. */
    public static function diff(array $before, array $after): array
    {
        $old = [];
        $new = [];
        foreach ($after + $before as $t => $_) {
            $b = $before[$t] ?? [];
            $a = $after[$t] ?? [];
            foreach ($b + $a as $k => $_r) {
                $key = $t . '#' . $k;
                if (!isset($b[$k])) { $new[$key] = self::row($a[$k]); continue; }
                if (!isset($a[$k])) { $old[$key] = self::row($b[$k]); continue; }
                foreach ($a[$k] as $c => $v) {
                    if (in_array($c, self::SKIP, true)) continue;
                    if ((string) ($b[$k][$c] ?? '') !== (string) $v) { $old[$key][$c] = self::cell((string) $c, $b[$k][$c] ?? null); $new[$key][$c] = self::cell((string) $c, $v); }
                }
            }
        }
        return [$old, $new];
    }

    private static function row(array $r): array
    {
        $o = [];
        foreach ($r as $c => $v) { if (in_array($c, self::SKIP, true) || $v === null || $v === '') continue; $o[(string) $c] = self::cell((string) $c, $v); if (count($o) >= 14) break; }
        return $o;
    }

    /** Senarai log (owner): penapis modul, pengguna, carian teks, julat tarikh; halaman 30. */
    public static function search(PDO $db, array $f, int $page, int $per = 30): array
    {
        $w = [];
        $p = [];
        if (isset(self::MODULES[$f['module'] ?? ''])) { $w[] = 'module = ?'; $p[] = $f['module']; }
        if (!empty($f['actor'])) { $w[] = 'actor_name = ?'; $p[] = (string) $f['actor']; }
        if (!empty($f['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) $f['from'])) { $w[] = 'at_time >= ?'; $p[] = $f['from'] . ' 00:00:00'; }
        if (!empty($f['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) $f['to'])) { $w[] = 'at_time <= ?'; $p[] = $f['to'] . ' 23:59:59'; }
        if (isset($f['q']) && $f['q'] !== '') { $w[] = '(ref LIKE ? OR summary LIKE ? OR action LIKE ? OR old_json LIKE ? OR new_json LIKE ?)'; $l = '%' . addcslashes((string) $f['q'], '%_\\') . '%'; array_push($p, $l, $l, $l, $l, $l); }
        $where = $w ? ' WHERE ' . implode(' AND ', $w) : '';
        $c = $db->prepare('SELECT COUNT(*) FROM fm_v2_audit_log' . $where);
        $c->execute($p);
        $total = (int) $c->fetchColumn();
        $page = max(1, min($page, max(1, (int) ceil($total / $per))));
        $q = $db->prepare('SELECT * FROM fm_v2_audit_log' . $where . ' ORDER BY id DESC LIMIT ' . (int) $per . ' OFFSET ' . (int) (($page - 1) * $per));
        $q->execute($p);
        return ['rows' => $q->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per))];
    }
}

final class FmAuditJob
{
    public function __construct(private PDO $db, private ?array $actor, private string $module, private string $action, private string $ref, private string $summary, private array $tables, private array $before) {}

    /** Panggil hanya selepas tindakan berjaya. $summary menggantikan ringkasan awal jika diberi. */
    public function done(string $summary = ''): void
    {
        try { [$o, $n] = FmAudit::diff($this->before, FmAudit::snap($this->db, $this->tables)); } catch (Throwable $e) { $o = $n = []; }
        FmAudit::log($this->db, $this->actor, $this->module, $this->action, $this->ref, $summary !== '' ? $summary : $this->summary, $o, $n);
    }
}
