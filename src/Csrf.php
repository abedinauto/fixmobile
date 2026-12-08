<?php
declare(strict_types=1);

namespace FixMobile;

final class Csrf
{
    public static function token(): string
    {
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function rotate(): void
    {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    public static function check(?string $submitted): bool
    {
        $expected = $_SESSION['csrf'] ?? '';
        return is_string($submitted) && $expected !== '' && hash_equals($expected, $submitted);
    }
}
