<?php
declare(strict_types=1);

namespace FixMobile;

/** Konfigurasi dari .env / persekitaran. Gagal tertutup (fail closed). */
final class Config
{
    /** @param array<string,string> $values */
    private function __construct(private array $values, private bool $useEnv = false) {}

    public static function load(string $envFile): self
    {
        $values = [];
        if (is_file($envFile)) {
            foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $values[trim($k)] = trim(trim($v), "\"'");
            }
        }
        return new self($values, true);
    }

    /** @param array<string,string> $values */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    public function get(string $key, ?string $default = null): string
    {
        // Pemboleh ubah persekitaran mengatasi .env.
        $env = $this->useEnv ? getenv($key) : false;
        $v = $env !== false ? $env : ($this->values[$key] ?? $default);
        if ($v === null) {
            throw new \RuntimeException("Konfigurasi hilang: {$key}");
        }
        return $v;
    }

    public function int(string $key, int $default): int
    {
        return (int) $this->get($key, (string) $default);
    }

    public function bool(string $key, bool $default): bool
    {
        return $this->get($key, $default ? '1' : '0') === '1';
    }

    /** Hanya benarkan pangkalan data ujian yang dinamakan dengan tepat. */
    public function assertSafeDatabase(): void
    {
        $name = $this->get('DB_NAME', '');
        $allowed = $this->get('DB_ALLOWED_NAME', '');
        $dsn = $this->get('DB_DSN', '');
        if ($name === '' || $allowed === '' || !hash_equals($allowed, $name)) {
            throw new \RuntimeException('DB_NAME tidak dibenarkan. Aplikasi dihentikan.');
        }
        if (str_starts_with($dsn, 'mysql:') && !preg_match('/dbname=' . preg_quote($name, '/') . '(;|$)/', $dsn)) {
            throw new \RuntimeException('DB_DSN tidak sepadan dengan DB_NAME. Aplikasi dihentikan.');
        }
    }
}
