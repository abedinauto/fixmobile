<?php
declare(strict_types=1);
/**
 * Import pelanggan + baki point dari eksport jadual lama `customer` (fail .sql dari phpMyAdmin) ke fm_v2_customers + fm_v2_point_ledger.
 * CLI sahaja. Fail eksport mengandungi data peribadi: JANGAN letak dalam repo/git. Skrip tidak mencetak nama atau telefon.
 *
 *   php scripts/import-old-customers.php <fail.sql> <runtime-dir> [--apply]
 *
 * <runtime-dir> = folder yang ada config.local.json (private/ yang dideploy). Tanpa --apply = dry-run (tiada tulis DB).
 * Peraturan (diluluskan pemilik): hanya telefon lengkap; akaun dengan telefon sama digabung (point dicampur); baki negatif jadi 0;
 * akaun tanpa telefon sah dilangkau. Kata laluan bcrypt lama dibawa (diterima semasa log masuk, di-hash semula pada log masuk pertama).
 * Boleh diulang: pelanggan yang sudah ada baki import dilangkau; pelanggan baharu dalam eksport terkini ditambah.
 * Tamat tempoh point dikira 12 bulan dari tarikh import (rekod 'legacy' dicop masa import).
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

/** @return list<array<string,?string>> */
function old_customer_rows(string $sql): array
{
    if (!preg_match_all('/INSERT INTO `customer` \(([^)]*)\) VALUES/', $sql, $ms, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) throw new RuntimeException('Tiada INSERT customer dalam fail.');
    $rows = [];
    foreach ($ms as $m) {
    $cols = array_map(static fn($c) => trim($c, " `"), explode(',', $m[1][0]));
    $i = $m[0][1] + strlen($m[0][0]);
    $n = strlen($sql);
    while ($i < $n) {
        while ($i < $n && ctype_space($sql[$i])) $i++;
        if ($i >= $n || $sql[$i] === ';') break;
        if ($sql[$i] === ',') { $i++; continue; }
        if ($sql[$i] !== '(') throw new RuntimeException('Format SQL tidak dijangka pada ofset ' . $i);
        $i++;
        $vals = [];
        while (true) {
            while ($i < $n && ctype_space($sql[$i])) $i++;
            if ($sql[$i] === "'") {
                $i++; $s = '';
                while (true) {
                    $c = $sql[$i];
                    if ($c === '\\') { $e = $sql[$i + 1]; $s .= ['n' => "\n", 'r' => "\r", 't' => "\t", '0' => "\0"][$e] ?? $e; $i += 2; continue; }
                    if ($c === "'") { if (($sql[$i + 1] ?? '') === "'") { $s .= "'"; $i += 2; continue; } $i++; break; }
                    $s .= $c; $i++;
                }
                $vals[] = $s;
            } else {
                $st = $i;
                while ($sql[$i] !== ',' && $sql[$i] !== ')') $i++;
                $t = trim(substr($sql, $st, $i - $st));
                $vals[] = strcasecmp($t, 'NULL') === 0 ? null : $t;
            }
            while ($i < $n && ctype_space($sql[$i])) $i++;
            if ($sql[$i] === ',') { $i++; continue; }
            if ($sql[$i] === ')') { $i++; break; }
            throw new RuntimeException('Format SQL tidak dijangka pada ofset ' . $i);
        }
        if (count($vals) !== count($cols)) throw new RuntimeException('Bilangan lajur tidak sepadan (id ' . ($vals[0] ?? '?') . ').');
        $rows[] = array_combine($cols, $vals);
    }
    }
    return $rows;
}

function clean(?string $v): string { return trim((string) preg_replace('/\s+/u', ' ', (string) $v)); }

/** Eksport lama latin1: tukar kepada UTF-8 bila perlu. */
function to_utf8(string $v): string { return mb_check_encoding($v, 'UTF-8') ? $v : mb_convert_encoding($v, 'UTF-8', 'ISO-8859-1'); }

/** Nombor mudah alih Malaysia: 01XXXXXXXX(X); 60... ditukar kepada 0...; 1XXXXXXXX(X) (0 hilang) ditambah 0; selain itu null. */
function old_phone(?string $raw): ?string
{
    $d = preg_replace('/\D/', '', (string) $raw) ?? '';
    if (str_starts_with($d, '60') && strlen($d) >= 11) $d = '0' . substr($d, 2);
    // Sistem lama sering menyimpan tanpa 0 pendahuluan (cth. 11xxxxxxxx, 17xxxxxxx): tambah 0.
    elseif (preg_match('/^1\d{8,9}$/', $d) === 1) $d = '0' . $d;
    return preg_match('/^01\d{8,9}$/', $d) === 1 ? $d : null;
}

/**
 * Rancang import: satu rekod bagi setiap nombor telefon. Akaun terbaru (tarikh) menentukan nama, kata laluan dan ID lama.
 * @param list<array<string,?string>> $rows
 * @return array{plan:array<string,array<string,mixed>>,skipped:list<int>,negative:list<int>,dupes:int,huge:list<int>}
 */
function plan_customers(array $rows): array
{
    $plan = []; $skipped = []; $negative = []; $huge = []; $dupes = 0;
    foreach ($rows as $r) {
        $id = (int) $r['customer_id'];
        $phone = old_phone($r['hp'] ?? null);
        if ($phone === null) { $skipped[] = $id; continue; }
        $pts = (int) ($r['point'] ?? 0);
        if ($pts < 0) { $negative[] = $id; $pts = 0; }
        if ($pts > 1000000) $huge[] = $id;
        $when = (string) ($r['tarikh'] ?? '');
        $hash = (string) ($r['laluan'] ?? '');
        $hash = preg_match('/^\$2y\$\d{2}\$[.\/A-Za-z0-9]{53}$/', $hash) === 1 ? $hash : null;
        if (!isset($plan[$phone])) {
            $plan[$phone] = ['phone' => $phone, 'points' => $pts, 'when' => $when, 'id' => $id, 'name' => clean(to_utf8((string) ($r['nama'] ?? ''))), 'hash' => $hash, 'ids' => [$id]];
            continue;
        }
        $dupes++;
        $p = &$plan[$phone];
        $p['points'] += $pts;
        $p['ids'][] = $id;
        if ($when >= $p['when']) {
            $p['when'] = $when; $p['id'] = $id;
            if (clean(to_utf8((string) ($r['nama'] ?? ''))) !== '') $p['name'] = clean(to_utf8((string) ($r['nama'] ?? '')));
            if ($hash !== null) $p['hash'] = $hash;
        } elseif ($p['hash'] === null && $hash !== null) {
            $p['hash'] = $hash;
        }
        unset($p);
    }
    return ['plan' => $plan, 'skipped' => $skipped, 'negative' => $negative, 'dupes' => $dupes, 'huge' => $huge];
}

if (defined('FM_IMPORT_TEST')) return; // dimuat untuk ujian sahaja

ini_set('display_errors', 'stderr');
error_reporting(E_ALL);
set_exception_handler(static function (Throwable $e): void { fwrite(STDERR, 'STOP: ' . get_class($e) . ': ' . $e->getMessage() . "\n"); exit(1); });
echo "Mula: skrip import pelanggan lama\n";
if ($argc < 3) { fwrite(STDERR, "Guna: php scripts/import-old-customers.php <fail.sql> <runtime-dir> [--apply]\n"); exit(2); }
$apply = in_array('--apply', $argv, true);
$file = $argv[1];
$rt = rtrim($argv[2], '/');
if (!is_file($file) || !is_dir($rt)) { fwrite(STDERR, "STOP: fail atau folder tidak wujud.\n"); exit(2); }
define('FM_RUNTIME_DIR', $rt);
require __DIR__ . '/../app/v2.03/private/pos.php';

$rows = old_customer_rows((string) file_get_contents($file));
$res = plan_customers($rows);
$plan = $res['plan'];
$pdo = db();
$have = [];
foreach ($pdo->query("SELECT c.phone, c.id, c.password_hash IS NOT NULL AS pw, c.name, EXISTS (SELECT 1 FROM fm_v2_point_ledger l WHERE l.customer_id = c.id AND l.kind = 'legacy') AS imported FROM fm_v2_customers c")->fetchAll() as $c) $have[$c['phone']] = $c;
$new = $upd = $already = 0; $sumPts = 0; $withPw = 0;
foreach ($plan as $p) {
    if (isset($have[$p['phone']])) { if ((int) $have[$p['phone']]['imported'] === 1) { $already++; continue; } $upd++; } else { $new++; }
    $sumPts += $p['points'];
    if ($p['hash'] !== null) $withPw++;
}
printf("Baris dibaca: %d | nombor unik dengan telefon sah: %d | akaun digabung (telefon sama): %d | dilangkau (tiada telefon sah): %d\n", count($rows), count($plan), $res['dupes'], count($res['skipped']));
printf("Pelanggan baharu: %d | sudah ada tanpa baki import (akan ditambah baki): %d | sudah diimport (dilangkau): %d | dengan kata laluan lama: %d\n", $new, $upd, $already, $withPw);
printf("Jumlah point diimport: %d | baki negatif dijadikan 0: %d akaun (ID lama %s)\n", $sumPts, count($res['negative']), implode(', ', $res['negative']) ?: '-');
if ($res['huge']) echo '  AMARAN  baki melebihi 1,000,000 pada ID lama ' . implode(', ', $res['huge']) . " (semak sebelum --apply)\n";
echo '  LANGKAU ID lama (tiada telefon sah): ' . (count($res['skipped']) > 60 ? implode(', ', array_slice($res['skipped'], 0, 60)) . ' ... (' . count($res['skipped']) . ' semua)' : implode(', ', $res['skipped'])) . "\n";
if (!$apply) { echo "DRY-RUN: tiada apa ditulis. Tambah --apply untuk import.\n"; exit(0); }

$pdo->beginTransaction();
try {
    $ins = $pdo->prepare('INSERT INTO fm_v2_customers (phone, name, password_hash, legacy_id) VALUES (?, ?, ?, ?)');
    $fill = $pdo->prepare('UPDATE fm_v2_customers SET name = COALESCE(name, ?), password_hash = COALESCE(password_hash, ?), legacy_id = COALESCE(legacy_id, ?) WHERE id = ?');
    $led = $pdo->prepare("INSERT INTO fm_v2_point_ledger (customer_id, kind, points, note) VALUES (?, 'legacy', ?, ?)");
    $done = 0;
    foreach ($plan as $p) {
        $h = $have[$p['phone']] ?? null;
        if ($h !== null && (int) $h['imported'] === 1) continue;
        $name = $p['name'] === '' ? null : mb_substr($p['name'], 0, 100);
        if ($h === null) { $ins->execute([$p['phone'], $name, $p['hash'], $p['id']]); $cid = (int) $pdo->lastInsertId(); }
        else { $cid = (int) $h['id']; $fill->execute([$name, $p['hash'], $p['id'], $cid]); }
        if ($p['points'] > 0) $led->execute([$cid, $p['points'], 'Baki sistem lama (ID lama ' . implode(', ', array_slice($p['ids'], 0, 4)) . ')']);
        else $led->execute([$cid, 0, 'Import sistem lama (baki 0)']); // penanda supaya import berulang tidak mengulang
        $done++;
    }
    $pdo->commit();
} catch (Throwable $e) { $pdo->rollBack(); fwrite(STDERR, "STOP: import dibatalkan, tiada perubahan. " . get_class($e) . "\n"); exit(1); }
echo "SIAP: $done pelanggan diimport. Tamat tempoh point dikira 12 bulan dari hari ini.\n";
