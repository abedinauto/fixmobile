<?php
declare(strict_types=1);

namespace FixMobile;

final class Session
{
    public static function start(Config $config): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        session_name('fm_sid');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $config->bool('COOKIE_SECURE', true),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        session_start();

        $now = time();
        $idle = $config->int('SESSION_IDLE_SECONDS', 1800);
        $absolute = $config->int('SESSION_ABSOLUTE_SECONDS', 28800);
        if (isset($_SESSION['uid'])) {
            $expired = ($now - (int) ($_SESSION['last_seen'] ?? 0)) > $idle
                || ($now - (int) ($_SESSION['started_at'] ?? 0)) > $absolute;
            if ($expired) {
                self::destroy();
                session_start();
            }
        }
        $_SESSION['last_seen'] = $now;
    }

    /** @param array<string,mixed> $user */
    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION = [
            'uid' => (int) $user['id'],
            'sv' => (int) $user['session_version'],
            'started_at' => time(),
            'last_seen' => time(),
        ];
        Csrf::rotate();
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 3600,
                'path' => $p['path'],
                'secure' => $p['secure'],
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
            session_destroy();
        }
    }
}
