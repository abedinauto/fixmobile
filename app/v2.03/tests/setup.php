<?php
declare(strict_types=1);
// Unit checks plus an integration test on the TESTING database only (skipped without private/config.local.json).
// Synthetic accounts use the prefix "zz_setup_" and are removed afterwards.
ob_start();
require dirname(__DIR__) . '/private/account-setup.php';
function verify(bool $v, string $name): void { if (!$v) throw new RuntimeException($name); fwrite(STDOUT, "PASS $name\n"); }
verify(setup_email(' A@B.com ') === 'a@b.com' && setup_email("a@b.com\r\nBcc: x@y.com") === null && setup_email('x') === null && setup_email(['a']) === null, 'setup email validation');
verify(setup_token_ok(str_repeat('a', 64)) && !setup_token_ok('abc') && !setup_token_ok(str_repeat('A', 64)) && !setup_token_ok(null), 'setup token format');
verify(setup_password_ok('abcdefgh', 'abcdefgh') && !setup_password_ok('short', 'short') && !setup_password_ok('abcdefgh', 'abcdefgx') && !setup_password_ok(str_repeat('a', 73), str_repeat('a', 73)), 'setup password rules');
verify(setup_username_ok('ali.tech-1') && !setup_username_ok('a b') && !setup_username_ok('ab'), 'setup username rules');
try { $pdo = db(); } catch (RuntimeException $ex) { fwrite(STDOUT, "SKIP setup integration: no testing database config\n"); exit(0); }
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM fm_v2_account_setup WHERE user_id IN (SELECT id FROM fm_v2_users WHERE username LIKE 'zz\\_setup\\_%' OR username LIKE 'zz\\_newid\\_%')");
    $pdo->exec("DELETE FROM fm_v2_staff_profiles WHERE full_name LIKE 'ZZ SETUP%'");
    $pdo->exec("DELETE FROM fm_v2_users WHERE username LIKE 'zz\\_setup\\_%' OR username LIKE 'zz\\_newid\\_%'");
};
$clean();
try {
    $mk = static function (string $u, string $role, int $active, ?string $email) use ($pdo): int {
        $pdo->prepare('INSERT INTO fm_v2_users (username, password_hash, role, active) VALUES (?, ?, ?, ?)')->execute([$u, password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), $role, $active]);
        $id = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO fm_v2_staff_profiles (user_id, full_name, email) VALUES (?, ?, ?)')->execute([$id, 'ZZ SETUP ' . $u, $email]);
        return $id;
    };
    $a = $mk('zz_setup_a', 'staff', 1, 'zz.a@example.test');
    $mk('zz_setup_owner', 'owner', 1, 'zz.owner@example.test');
    $mk('zz_setup_off', 'staff', 0, 'zz.off@example.test');
    $sent = [];
    $send = static function (string $to, string $link) use (&$sent): void { $sent[] = [$to, $link]; };
    setup_request($pdo, 'zz.owner@example.test', $send); setup_request($pdo, 'zz.off@example.test', $send); setup_request($pdo, 'tiada@example.test', $send);
    verify($sent === [], 'owner, inactive and unknown email get no link');
    setup_request($pdo, 'ZZ.A@example.test', $send);
    verify(count($sent) === 1 && str_starts_with($sent[0][1], FM_SETUP_URL . '?t='), 'staff email gets one link');
    $t1 = substr($sent[0][1], strlen(FM_SETUP_URL . '?t='));
    verify(setup_token_ok($t1) && setup_lookup($pdo, $t1)['id'] === $a, 'link resolves to the account');
    $stored = (string)$pdo->query("SELECT token_hash FROM fm_v2_account_setup WHERE user_id = $a")->fetchColumn();
    verify($stored === setup_hash($t1) && $stored !== $t1, 'only the token hash is stored');
    setup_request($pdo, 'zz.a@example.test', $send);
    verify(count($sent) === 1, 'cooldown blocks a second email');
    $pdo->exec("UPDATE fm_v2_account_setup SET requested_at = '2000-01-01 00:00:00' WHERE user_id = $a");
    setup_request($pdo, 'zz.a@example.test', $send);
    $t2 = substr($sent[1][1], strlen(FM_SETUP_URL . '?t='));
    verify(setup_lookup($pdo, $t1) === null && setup_lookup($pdo, $t2) !== null, 'new link cancels the old one');
    $pdo->exec("UPDATE fm_v2_account_setup SET expires_at = '2000-01-01 00:00:00' WHERE user_id = $a");
    verify(setup_lookup($pdo, $t2) === null && setup_complete($pdo, $t2, 'zz_newid_a', 'password-123') === 'invalid', 'expired link rejected');
    $pdo->exec("UPDATE fm_v2_account_setup SET expires_at = '2999-01-01 00:00:00' WHERE user_id = $a");
    $mk('zz_newid_taken', 'staff', 1, null);
    verify(setup_complete($pdo, $t2, 'zz_newid_taken', 'password-123') === 'taken', 'taken username rejected, link still valid');
    verify(setup_complete($pdo, $t2, 'ZZ_newid_a', 'password-123') === 'ok', 'setup completes');
    $row = $pdo->query("SELECT username, password_hash FROM fm_v2_users WHERE id = $a")->fetch();
    verify($row['username'] === 'zz_newid_a' && password_verify('password-123', $row['password_hash']), 'username lowercased and password set');
    verify(setup_complete($pdo, $t2, 'zz_newid_b', 'password-456') === 'invalid' && setup_lookup($pdo, $t2) === null, 'link is single use');
    $pdo->exec("UPDATE fm_v2_account_setup SET requested_at = '2000-01-01 00:00:00' WHERE user_id = $a");
    $n = count($sent); setup_request($pdo, 'zz.a@example.test', $send);
    verify(count($sent) === $n, 'finished account cannot request again');
} finally { $clean(); }
