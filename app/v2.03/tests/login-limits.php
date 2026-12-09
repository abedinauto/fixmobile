<?php
declare(strict_types=1);
// Integration test against the TESTING database only (needs private/config.local.json).
// Uses synthetic accounts with the prefix "zz_limits_" and removes them afterwards.
ob_start();
require dirname(__DIR__) . '/private/auth.php';
function verify(bool $v, string $name): void { if (!$v) throw new RuntimeException($name); fwrite(STDOUT, "PASS $name\n"); }
try { $pdo = db(); } catch (RuntimeException $ex) { fwrite(STDOUT, "SKIP login-limits: no testing database config\n"); exit(0); }
ini_set('session.save_path', sys_get_temp_dir());
@session_start();
$cleanup = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM fm_v2_users WHERE username LIKE 'zz\\_limits\\_%'");
    foreach (['ip:198.51.100.7', 'ip:198.51.100.8', 'ip:198.51.100.9'] as $b) attempt_reset($pdo, $b);
};
$cleanup();
$ins = $pdo->prepare("INSERT INTO fm_v2_users (username, password_hash, role) VALUES (?, ?, 'staff')");
for ($n = 1; $n <= 5; $n++) $ins->execute(["zz_limits_$n", password_hash("synthetic-pass-$n", PASSWORD_DEFAULT)]);
$ids = [];
for ($n = 1; $n <= 5; $n++) $ids[$n] = (int)$pdo->query("SELECT id FROM fm_v2_users WHERE username = 'zz_limits_$n'")->fetchColumn();
try {
    $ok = 0;
    for ($r = 0; $r < 6; $r++) for ($n = 1; $n <= 5; $n++) $ok += login($pdo, "zz_limits_$n", "synthetic-pass-$n", '198.51.100.7') === 'ok' ? 1 : 0;
    verify($ok === 30, '30 successful logins from one shop IP are not limited');
    $ok = 0;
    for ($i = 0; $i < 15; $i++) $ok += login($pdo, 'zz_limits_1', 'synthetic-pass-1', '198.51.100.8') === 'ok' ? 1 : 0;
    verify($ok === 15, 'repeated successful logins to one account are not limited');
    for ($i = 0; $i < 9; $i++) login($pdo, 'zz_limits_2', 'wrong', '198.51.100.8');
    verify(login($pdo, 'zz_limits_2', 'synthetic-pass-2', '198.51.100.8') === 'ok', 'success after 9 failures clears account failures');
    for ($i = 0; $i < 10; $i++) login($pdo, 'zz_limits_2', 'wrong', '198.51.100.8');
    verify(login($pdo, 'zz_limits_2', 'synthetic-pass-2', '198.51.100.8') === 'limited', 'account locked after 10 failures even with correct password');
    for ($i = 0; $i < 20; $i++) login($pdo, "zz_nobody_$i", 'wrong', '198.51.100.9');
    verify(login($pdo, 'zz_limits_3', 'synthetic-pass-3', '198.51.100.9') === 'limited', 'IP limited after 20 failures');
    $pdo->prepare('UPDATE fm_v2_login_limits SET window_start = window_start - 1000')->execute();
    login($pdo, 'zz_limits_4', 'synthetic-pass-4', '198.51.100.7');
    $old = (int)$pdo->query('SELECT COUNT(*) FROM fm_v2_login_limits WHERE window_start <= ' . (time() - 900))->fetchColumn();
    verify($old === 0, 'expired limit rows are pruned');
} finally {
    foreach ($ids as $uid) attempt_reset($pdo, 'account:' . $uid);
    $cleanup();
}
