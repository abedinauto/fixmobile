<?php
declare(strict_types=1);

namespace FixMobile;

use PDO;

/** Had cubaan log masuk mengikut nama pengguna dan IP. */
final class RateLimiter
{
    public function __construct(
        private PDO $db,
        private int $maxAttempts,
        private int $windowSeconds,
        private ?\Closure $clock = null,
    ) {}

    private function now(): int
    {
        return $this->clock ? ($this->clock)() : time();
    }

    public function isBlocked(string $username, string $ip): bool
    {
        $since = $this->now() - $this->windowSeconds;
        $st = $this->db->prepare('SELECT COUNT(*) FROM login_attempts WHERE success = 0 AND attempted_at >= ? AND username = ?');
        $st->execute([$since, $username]);
        if ((int) $st->fetchColumn() >= $this->maxAttempts) {
            return true;
        }
        // Had IP lebih longgar untuk kurangkan kesan pada kedai yang berkongsi IP.
        $st = $this->db->prepare('SELECT COUNT(*) FROM login_attempts WHERE success = 0 AND attempted_at >= ? AND ip = ?');
        $st->execute([$since, $ip]);
        return (int) $st->fetchColumn() >= $this->maxAttempts * 4;
    }

    public function record(string $username, string $ip, bool $success): void
    {
        $st = $this->db->prepare('INSERT INTO login_attempts (username, ip, success, attempted_at) VALUES (?, ?, ?, ?)');
        $st->execute([$username, $ip, $success ? 1 : 0, $this->now()]);
        if ($success) {
            $this->db->prepare('DELETE FROM login_attempts WHERE username = ? AND success = 0')->execute([$username]);
        }
    }
}
