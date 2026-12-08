<?php
declare(strict_types=1);

namespace FixMobile;

/**
 * Kebenaran ikut peranan. Setiap tindakan disemak di laluan DAN dalam servis.
 * Peranan tidak dikenali = tiada kebenaran (fail closed).
 */
final class Permissions
{
    private const ROLES = [
        'admin' => ['*'],
        'manager' => [
            'repair.view', 'repair.create', 'repair.update', 'repair.cancel', 'repair.parts', 'repair.charge',
            'payment.create', 'payment.refund', 'parts.view', 'parts.manage',
        ],
        'staff' => [
            'repair.view', 'repair.create', 'repair.update', 'repair.parts', 'repair.charge',
            'payment.create', 'parts.view',
        ],
    ];

    /** @param array<string,mixed> $user */
    public static function can(array $user, string $permission): bool
    {
        $perms = self::ROLES[(string) ($user['role'] ?? '')] ?? [];
        return in_array('*', $perms, true) || in_array($permission, $perms, true);
    }

    /** @param array<string,mixed> $user */
    public static function require(array $user, string $permission): void
    {
        if (!self::can($user, $permission)) {
            throw new Forbidden($permission);
        }
    }
}
