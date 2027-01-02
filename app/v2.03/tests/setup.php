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

    // V2.341 Lupa kata laluan
    $r1 = $mk('zz_setup_r1', 'staff', 1, 'zz.r1@example.test');
    $ra = $mk('zz_setup_ra', 'admin', 1, 'zz.ra@example.test');
    $mk('zz_setup_rowner', 'owner', 1, 'zz.rowner@example.test');
    $mk('zz_setup_roff', 'staff', 0, 'zz.roff@example.test');
    $rs = [];
    $rsend = static function (string $to, string $link, string $u) use (&$rs): void { $rs[] = [$to, $link, $u]; };
    reset_request($pdo, 'zz.rowner@example.test', $rsend); reset_request($pdo, 'zz.roff@example.test', $rsend); reset_request($pdo, 'nobody@example.test', $rsend);
    verify($rs === [], 'reset: owner, inactive and unknown email get no link');
    reset_request($pdo, 'ZZ.R1@example.test', $rsend);
    verify(count($rs) === 1 && $rs[0][2] === 'zz_setup_r1' && str_starts_with($rs[0][1], FM_SETUP_URL . '?r='), 'reset: staff email gets a link with the username');
    $rt1 = substr($rs[0][1], strlen(FM_SETUP_URL . '?r='));
    verify(reset_lookup($pdo, $rt1)['id'] === $r1 && setup_lookup($pdo, $rt1) === null, 'reset: link resolves; first-time setup lookup ignores a finished row');
    verify((string)$pdo->query("SELECT token_hash FROM fm_v2_account_setup WHERE user_id = $r1")->fetchColumn() === setup_hash($rt1), 'reset: only the hash is stored');
    reset_request($pdo, 'zz.r1@example.test', $rsend);
    verify(count($rs) === 1, 'reset: cooldown blocks a second email');
    verify(reset_complete($pdo, $rt1, 'short', 'short') === 'weak' && reset_lookup($pdo, $rt1) !== null, 'reset: weak password rejected, link still valid');
    verify(reset_complete($pdo, $rt1, 'password-123', 'password-999') === 'weak', 'reset: mismatched confirm rejected');
    $oldv = (int)$pdo->query("SELECT session_version FROM fm_v2_users WHERE id = $r1")->fetchColumn();
    verify(reset_complete($pdo, $rt1, 'password-123', 'password-123') === 'ok', 'reset: completes');
    $row = $pdo->query("SELECT username, password_hash, session_version FROM fm_v2_users WHERE id = $r1")->fetch();
    verify($row['username'] === 'zz_setup_r1' && password_verify('password-123', $row['password_hash']) && (int)$row['session_version'] === $oldv + 1, 'reset: password set, username kept, old sessions ended');
    verify(reset_complete($pdo, $rt1, 'password-456', 'password-456') === 'invalid' && reset_lookup($pdo, $rt1) === null, 'reset: link is single use');
    $lnk = reset_issue($pdo, $r1);
    $rt2 = substr((string)$lnk, strlen(FM_SETUP_URL . '?r='));
    verify($lnk !== null && reset_lookup($pdo, $rt2) !== null, 'reset: owner-issued link works without email');
    $exp = strtotime((string)$pdo->query("SELECT expires_at FROM fm_v2_account_setup WHERE user_id = $r1")->fetchColumn());
    verify($exp > time() + 3000 && $exp <= time() + 3700, 'reset: owner-issued link lasts about 1 hour');
    $lnk2 = reset_issue($pdo, $r1);
    verify(reset_lookup($pdo, $rt2) === null && reset_lookup($pdo, substr((string)$lnk2, strlen(FM_SETUP_URL . '?r='))) !== null, 'reset: new link cancels the old one');
    verify(reset_issue($pdo, (int)$pdo->query("SELECT id FROM fm_v2_users WHERE username = 'zz_setup_rowner'")->fetchColumn()) === null && reset_issue($pdo, (int)$pdo->query("SELECT id FROM fm_v2_users WHERE username = 'zz_setup_roff'")->fetchColumn()) === null, 'reset: no link for owner or inactive account');
    $rta = substr((string)reset_issue($pdo, $ra), strlen(FM_SETUP_URL . '?r='));
    verify(reset_complete($pdo, $rta, 'abcdefgh1', 'abcdefgh1') === 'weak' && reset_complete($pdo, $rta, 'abcdefghijkl1', 'abcdefghijkl1') === 'ok', 'reset: admin needs 12 characters');
    $pdo->exec("UPDATE fm_v2_account_setup SET expires_at = '2000-01-01 00:00:00' WHERE user_id = $r1");
    verify(reset_lookup($pdo, substr((string)$lnk2, strlen(FM_SETUP_URL . '?r='))) === null, 'reset: expired link rejected');
} finally { $clean(); }
