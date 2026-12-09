<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/auth.php';
umask(0077);
$file = __DIR__ . '/config.local.json';
function stop_setup(string $message): never { fwrite(STDERR, "STOP: $message\n"); exit(1); }
if (PHP_VERSION_ID < 80400 || PHP_VERSION_ID >= 80500 || !extension_loaded('pdo_mysql')) stop_setup('PHP 8.4 CLI with pdo_mysql is required.');
if (file_exists($file) || is_link($file)) stop_setup('Local config already exists; no changes made.');
$password = stream_get_contents(STDIN, 4097);
if (!is_string($password) || $password === '' || strlen($password) > 4096 || str_contains($password, "\0")) stop_setup('Invalid database credential input.');
try {
    $pdo = new PDO('mysql:host=localhost;dbname=' . FM_DB . ';charset=utf8mb4', FM_USER, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 5]);
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== FM_DB) stop_setup('Unexpected database.');
    $visible = $pdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN);
    if (array_diff($visible, [FM_DB, 'information_schema']) || !in_array(FM_DB, $visible, true)) stop_setup('Unexpected database visibility; review runtime grants.');
    $pdo->query('SELECT id, username, password_hash, role, active, session_version FROM fm_v2_users LIMIT 0');
    $pdo->query('SELECT bucket, window_start, attempts FROM fm_v2_login_limits LIMIT 0');
    $json = json_encode(['database'=>FM_DB, 'username'=>FM_USER, 'password'=>$password], JSON_THROW_ON_ERROR);
} catch (Throwable $ex) { stop_setup('Connection or testing schema check failed. Verify password, privileges and the two testing tables.'); }
$handle = @fopen($file, 'x');
if ($handle === false) stop_setup('Cannot create private config; no overwrite attempted.');
$ok = chmod($file, 0600) && fwrite($handle, $json . "\n") === strlen($json) + 1 && fflush($handle);
fclose($handle);
if (!$ok) { unlink($file); stop_setup('Private config could not be saved safely.'); }
unset($json, $password);
echo "DB CONNECTION OK: " . FM_DB . "\nTESTING AUTH TABLES OK\nPRIVATE CONFIG SAVED\n";
