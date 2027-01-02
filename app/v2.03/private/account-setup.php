<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

const FM_SETUP_TTL = 1800;      // pautan sah 30 minit
const FM_SETUP_COOLDOWN = 120;  // had 1 emel setiap 2 minit bagi satu akaun
const FM_SETUP_URL = 'https://dev.fixmobile.my/setup.php';

function setup_email(mixed $v): ?string {
    if (!is_string($v)) return null;
    $v = strtolower(trim($v));
    return strlen($v) <= 120 && filter_var($v, FILTER_VALIDATE_EMAIL) !== false && !preg_match('/[\r\n]/', $v) ? $v : null;
}
function setup_hash(string $token): string { return hash('sha256', $token); }
function setup_token_ok(mixed $t): bool { return is_string($t) && preg_match('/^[a-f0-9]{64}$/D', $t) === 1; }
function setup_username_ok(mixed $v): bool { return is_string($v) && preg_match('/^[a-zA-Z0-9_.-]{3,64}$/D', $v) === 1; }
function setup_password_ok(mixed $p, mixed $confirm): bool {
    if (!is_string($p) || $p !== $confirm || strlen($p) > 72 || str_contains($p, "\0")) return false;
    $len = preg_match_all('/./us', $p);
    return $len !== false && $len >= 8;
}
/** Akaun staf aktif, belum siap setup, yang emel profilnya sama. @return list<array{id:int,username:string}> */
function setup_candidates(PDO $pdo, string $email): array {
    $q = $pdo->prepare("SELECT u.id, u.username FROM fm_v2_users u JOIN fm_v2_staff_profiles p ON p.user_id = u.id LEFT JOIN fm_v2_account_setup s ON s.user_id = u.id WHERE LOWER(p.email) = ? AND u.role = 'staff' AND u.active = 1 AND s.done_at IS NULL AND (s.requested_at IS NULL OR s.requested_at <= ?) ORDER BY u.id LIMIT 5");
    $q->execute([$email, date('Y-m-d H:i:s', time() - FM_SETUP_COOLDOWN)]);
    return array_map(static fn(array $r): array => ['id' => (int)$r['id'], 'username' => (string)$r['username']], $q->fetchAll());
}
/** Cipta pautan baharu (yang lama terbatal) dan hantar ke emel profil. Sentiasa senyap kepada pemanggil. */
function setup_request(PDO $pdo, string $email, callable $send): void {
    foreach (setup_candidates($pdo, $email) as $c) {
        $token = bin2hex(random_bytes(32));
        $pdo->prepare('INSERT INTO fm_v2_account_setup (user_id, token_hash, expires_at, requested_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE token_hash = VALUES(token_hash), expires_at = VALUES(expires_at), requested_at = VALUES(requested_at)')
            ->execute([$c['id'], setup_hash($token), date('Y-m-d H:i:s', time() + FM_SETUP_TTL), date('Y-m-d H:i:s')]);
        try { $send($email, FM_SETUP_URL . '?t=' . $token); } catch (Throwable $ex) { error_log('Fix Mobile setup mail failed'); }
    }
}
function setup_send_mail(string $to, string $link): void {
    $cfg = fm_private_config();
    $from = is_string($cfg['mail_from'] ?? null) && setup_email($cfg['mail_from']) ? $cfg['mail_from'] : 'noreply@fixmobile.my';
    $body = "Salam,\r\n\r\nSila klik pautan ini untuk memilih ID pengguna dan kata laluan anda di sistem Fix Mobile:\r\n\r\n$link\r\n\r\nPautan sah 30 minit dan hanya boleh digunakan sekali. Jika anda tidak memintanya, abaikan emel ini.\r\n";
    if (!mail($to, 'Fix Mobile: sediakan akaun anda', $body, "From: Fix Mobile <$from>\r\nContent-Type: text/plain; charset=UTF-8")) throw new RuntimeException('mail');
}
/** Pautan sah? Pulangkan id pengguna atau null. */
function setup_lookup(PDO $pdo, mixed $token): ?array {
    if (!setup_token_ok($token)) return null;
    $q = $pdo->prepare("SELECT s.user_id, u.username FROM fm_v2_account_setup s JOIN fm_v2_users u ON u.id = s.user_id WHERE s.token_hash = ? AND s.done_at IS NULL AND s.expires_at > ? AND u.role = 'staff' AND u.active = 1");
    $q->execute([setup_hash($token), date('Y-m-d H:i:s')]);
    $r = $q->fetch();
    return $r ? ['id' => (int)$r['user_id'], 'username' => (string)$r['username']] : null;
}
/** Siapkan akaun. @return string ok|invalid|taken */
function setup_complete(PDO $pdo, string $token, string $username, string $password): string {
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare("SELECT s.user_id FROM fm_v2_account_setup s JOIN fm_v2_users u ON u.id = s.user_id WHERE s.token_hash = ? AND s.done_at IS NULL AND s.expires_at > ? AND u.role = 'staff' AND u.active = 1 FOR UPDATE");
        $q->execute([setup_hash($token), date('Y-m-d H:i:s')]);
        $uid = $q->fetchColumn();
        if ($uid === false) { $pdo->rollBack(); return 'invalid'; }
        $x = $pdo->prepare('SELECT id FROM fm_v2_users WHERE username = ? AND id <> ?');
        $x->execute([strtolower($username), $uid]);
        if ($x->fetchColumn() !== false) { $pdo->rollBack(); return 'taken'; }
        $pdo->prepare('UPDATE fm_v2_users SET username = ?, password_hash = ?, session_version = session_version + 1 WHERE id = ?')->execute([strtolower($username), password_hash($password, PASSWORD_DEFAULT), $uid]);
        $pdo->prepare('UPDATE fm_v2_account_setup SET token_hash = NULL, expires_at = NULL, done_at = ? WHERE user_id = ?')->execute([date('Y-m-d H:i:s'), $uid]);
        $pdo->commit();
        FmAudit::log($pdo, ['id' => (int) $uid, 'role' => 'staff'], 'staf', 'tetapkan_kata_laluan_sendiri', 'Staf ' . strtolower($username), 'Staf tetapkan ID dan kata laluan sendiri melalui pautan');
        return 'ok';
    } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
}

// ---- V2.341 Lupa kata laluan staf (tanpa jadual baharu: guna semula fm_v2_account_setup) ----
const FM_RESET_TTL_OWNER = 3600; // pautan yang dijana owner/admin sah 1 jam
function reset_roles_ok(): string { return "u.role IN ('staff','admin') AND u.active = 1"; }
/** Simpan pautan reset baharu (yang lama terbatal). done_at hanya diisi jika baris baharu, supaya setup kali pertama tidak terganggu. */
function reset_store(PDO $pdo, int $userId, int $ttl): string {
    $token = bin2hex(random_bytes(32));
    $now = date('Y-m-d H:i:s');
    $pdo->prepare('INSERT INTO fm_v2_account_setup (user_id, token_hash, expires_at, requested_at, done_at) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE token_hash = VALUES(token_hash), expires_at = VALUES(expires_at), requested_at = VALUES(requested_at)')
        ->execute([$userId, setup_hash($token), date('Y-m-d H:i:s', time() + $ttl), $now, $now]);
    return $token;
}
/** Emel "lupa kata laluan": hantar pautan kepada emel profil. Sentiasa senyap kepada pemanggil. $send(to, link, username). */
function reset_request(PDO $pdo, string $email, callable $send): void {
    $q = $pdo->prepare('SELECT u.id, u.username FROM fm_v2_users u JOIN fm_v2_staff_profiles p ON p.user_id = u.id LEFT JOIN fm_v2_account_setup s ON s.user_id = u.id WHERE LOWER(p.email) = ? AND ' . reset_roles_ok() . ' AND (s.requested_at IS NULL OR s.requested_at <= ?) ORDER BY u.id LIMIT 5');
    $q->execute([$email, date('Y-m-d H:i:s', time() - FM_SETUP_COOLDOWN)]);
    foreach ($q->fetchAll() as $r) {
        $token = reset_store($pdo, (int)$r['id'], FM_SETUP_TTL);
        try { $send($email, FM_SETUP_URL . '?r=' . $token, (string)$r['username']); } catch (Throwable $ex) { error_log('Fix Mobile reset mail failed'); }
    }
}
function reset_send_mail(string $to, string $link, string $username): void {
    $cfg = fm_private_config();
    $from = is_string($cfg['mail_from'] ?? null) && setup_email($cfg['mail_from']) ? $cfg['mail_from'] : 'noreply@fixmobile.my';
    $body = "Salam,\r\n\r\nID pengguna anda: $username\r\n\r\nSila klik pautan ini untuk menetapkan kata laluan baharu di sistem Fix Mobile:\r\n\r\n$link\r\n\r\nPautan sah 30 minit dan hanya boleh digunakan sekali. Jika anda tidak memintanya, abaikan emel ini.\r\n";
    if (!mail($to, 'Fix Mobile: set semula kata laluan', $body, "From: Fix Mobile <$from>\r\nContent-Type: text/plain; charset=UTF-8")) throw new RuntimeException('mail');
}
/** Owner/admin jana pautan sekali guna untuk staf yang tiada emel. Pulangkan pautan penuh. */
function reset_issue(PDO $pdo, int $userId): ?string {
    $q = $pdo->prepare('SELECT u.id FROM fm_v2_users u WHERE u.id = ? AND ' . reset_roles_ok());
    $q->execute([$userId]);
    if ($q->fetchColumn() === false) return null;
    return FM_SETUP_URL . '?r=' . reset_store($pdo, $userId, FM_RESET_TTL_OWNER);
}
function reset_lookup(PDO $pdo, mixed $token): ?array {
    if (!setup_token_ok($token)) return null;
    $q = $pdo->prepare('SELECT u.id, u.username, u.role FROM fm_v2_account_setup s JOIN fm_v2_users u ON u.id = s.user_id WHERE s.token_hash = ? AND s.expires_at > ? AND ' . reset_roles_ok());
    $q->execute([setup_hash($token), date('Y-m-d H:i:s')]);
    $r = $q->fetch();
    return $r ? ['id' => (int)$r['id'], 'username' => (string)$r['username'], 'role' => (string)$r['role']] : null;
}
/** Tetapkan kata laluan baharu (ID tidak berubah). @return string ok|invalid|weak */
function reset_complete(PDO $pdo, string $token, string $password, string $confirm): string {
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('SELECT u.id, u.role FROM fm_v2_account_setup s JOIN fm_v2_users u ON u.id = s.user_id WHERE s.token_hash = ? AND s.expires_at > ? AND ' . reset_roles_ok() . ' FOR UPDATE');
        $q->execute([setup_hash($token), date('Y-m-d H:i:s')]);
        $r = $q->fetch();
        if (!$r) { $pdo->rollBack(); return 'invalid'; }
        $min = $r['role'] === 'admin' ? 12 : 8;
        $len = preg_match_all('/./us', $password);
        if (!setup_password_ok($password, $confirm) || $len === false || $len < $min) { $pdo->rollBack(); return 'weak'; }
        $pdo->prepare('UPDATE fm_v2_users SET password_hash = ?, session_version = session_version + 1 WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $r['id']]);
        $pdo->prepare('UPDATE fm_v2_account_setup SET token_hash = NULL, expires_at = NULL WHERE user_id = ?')->execute([$r['id']]);
        $pdo->commit();
        FmAudit::log($pdo, ['id' => (int)$r['id'], 'role' => (string)$r['role']], 'staf', 'lupa_kata_laluan', 'Staf #' . (int)$r['id'], 'Staf tetapkan kata laluan baharu melalui pautan lupa kata laluan');
        return 'ok';
    } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
}
