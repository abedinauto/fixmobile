<?php
declare(strict_types=1);

namespace FixMobile;

use PDO;

final class Auth
{
    public const GENERIC_ERROR = 'Nama pengguna atau kata laluan salah.';
    public const BLOCKED_ERROR = 'Terlalu banyak cubaan. Cuba lagi kemudian.';

    private const MAX_PASSWORD_BYTES = 1024;

    public function __construct(private PDO $db, private RateLimiter $limiter) {}

    public static function hashPassword(string $password): string
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        return password_hash($password, $algo);
    }

    public static function normalizeUsername(string $username): string
    {
        return mb_strtolower(trim($username), 'UTF-8');
    }

    /**
     * @return array{ok:bool, error?:string, user?:array<string,mixed>}
     */
    public function attempt(string $username, string $password, string $ip): array
    {
        $username = self::normalizeUsername($username);
        if ($username === '' || strlen($username) > 64 || $password === '' || strlen($password) > self::MAX_PASSWORD_BYTES) {
            return ['ok' => false, 'error' => self::GENERIC_ERROR];
        }
        if ($this->limiter->isBlocked($username, $ip)) {
            return ['ok' => false, 'error' => self::BLOCKED_ERROR];
        }

        $st = $this->db->prepare('SELECT id, username, password_hash, role, branch_id, is_active, session_version FROM users WHERE username = ?');
        $st->execute([$username]);
        $user = $st->fetch() ?: null;

        // Sentiasa jalankan password_verify supaya masa respons tidak dedahkan sama ada pengguna wujud.
        $hash = $user['password_hash'] ?? self::dummyHash();
        $valid = password_verify($password, $hash) && $user !== null && (int) $user['is_active'] === 1;

        $this->limiter->record($username, $ip, $valid);
        if (!$valid) {
            return ['ok' => false, 'error' => self::GENERIC_ERROR];
        }

        if (password_needs_rehash($user['password_hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT)) {
            $this->db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([self::hashPassword($password), $user['id']]);
        }
        $this->db->prepare('UPDATE users SET last_login_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$user['id']]);
        unset($user['password_hash']);
        return ['ok' => true, 'user' => $user];
    }

    /** Pastikan pengguna sesi masih aktif dan versi sesi belum dibatalkan. */
    public function currentUser(int $id, int $sessionVersion): ?array
    {
        $st = $this->db->prepare('SELECT id, username, role, branch_id, is_active, session_version FROM users WHERE id = ?');
        $st->execute([$id]);
        $user = $st->fetch() ?: null;
        if ($user === null || (int) $user['is_active'] !== 1 || (int) $user['session_version'] !== $sessionVersion) {
            return null;
        }
        return $user;
    }

    private static function dummyHash(): string
    {
        static $hash = null;
        return $hash ??= self::hashPassword(bin2hex(random_bytes(16)));
    }
}
