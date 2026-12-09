<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

function can_manage_staff(array $actor): bool {
    return ($actor['role'] ?? null) === 'owner' && (int)($actor['active'] ?? 0) === 1;
}
function staff_username(mixed $value): string {
    if (!is_string($value) || !preg_match('/^[a-zA-Z0-9_.-]{3,64}$/D', $value)) throw new InvalidArgumentException('ID pengguna mesti 3–64 aksara (huruf, nombor, titik, sengkang atau garis bawah).');
    return strtolower($value);
}
function testing_password_valid(mixed $value, string $role): bool {
    if (!in_array($role, FM_ROLES, true) || !is_string($value) || strlen($value)>72 || str_contains($value,"\0")) return false;
    $length = preg_match_all('/./us', $value);
    return $length !== false && $length >= ($role === 'staff' ? 8 : 12);
}
function staff_hash(mixed $value, mixed $confirm): string {
    if (!testing_password_valid($value, 'staff') || $value !== $confirm) throw new InvalidArgumentException('Gunakan sekurang-kurangnya 8 aksara (maksimum 72 bait) dan pastikan pengesahan sepadan.');
    return password_hash($value, PASSWORD_DEFAULT);
}
function staff_list(PDO $pdo, array $actor): array {
    if (!can_manage_staff($actor)) throw new DomainException('Akses ditolak.');
    return $pdo->query("SELECT username, active FROM fm_v2_users WHERE role = 'staff' ORDER BY username")->fetchAll();
}
function staff_manage(PDO $pdo, array $actor, array $input): void {
    if (!can_manage_staff($actor)) throw new DomainException('Akses ditolak.');
    $name = staff_username($input['username'] ?? null);
    $action = $input['action'] ?? null;
    if ($action === 'create') {
        $hash = staff_hash($input['password'] ?? null, $input['confirm'] ?? null);
        $q = $pdo->prepare("INSERT INTO fm_v2_users (username,password_hash,role) VALUES (?,?,'staff')");
        $q->execute([$name,$hash]);
        return;
    }
    if ($action === 'reset') {
        $hash = staff_hash($input['password'] ?? null, $input['confirm'] ?? null);
        $q = $pdo->prepare("UPDATE fm_v2_users SET password_hash = ?, session_version = session_version + 1 WHERE username = ? AND role = 'staff'");
        $q->execute([$hash,$name]);
    } elseif ($action === 'disable' || $action === 'enable') {
        $q = $pdo->prepare("UPDATE fm_v2_users SET active = ?, session_version = session_version + 1 WHERE username = ? AND role = 'staff'");
        $q->execute([$action === 'enable' ? 1 : 0,$name]);
    } else { throw new InvalidArgumentException('Tindakan tidak sah.'); }
    if ($q->rowCount() !== 1) throw new InvalidArgumentException('Akaun staff tidak dijumpai.');
}
