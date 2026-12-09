<?php
declare(strict_types=1);
// Owner sahaja, sekali: tambah kunci enkripsi password telefon (passcode_key) ke config.local.json.
// Kunci tidak dicetak. Jika kunci hilang, password yang tersimpan tidak boleh dibuka (tiket baru masih boleh).
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/auth.php';
umask(0077);
function stop_key(string $message): never { fwrite(STDERR, "STOP: $message\n"); exit(1); }
if (!extension_loaded('openssl') || !in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) stop_key('PHP openssl extension with aes-256-gcm is required.');
$file = fm_config_file();
try { $c = fm_private_config(); } catch (Throwable) { stop_key('Private config missing or unsafe; run configure-testing.php first.'); }
if (isset($c['passcode_key'])) stop_key('passcode_key already exists; no changes made.');
$c['passcode_key'] = base64_encode(random_bytes(32));
$json = json_encode($c, JSON_THROW_ON_ERROR);
$tmp = $file . '.tmp-' . bin2hex(random_bytes(4));
$h = @fopen($tmp, 'x');
if ($h === false) stop_key('Cannot create temporary file.');
$ok = chmod($tmp, 0600) && fwrite($h, $json . "\n") === strlen($json) + 1 && fflush($h);
fclose($h);
if (!$ok || !rename($tmp, $file)) { @unlink($tmp); stop_key('Config could not be saved safely.'); }
unset($json, $c);
echo "PASSCODE KEY ADDED\n";
