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
 * Boleh diulang dengan eksport yang lebih baharu: pelanggan baharu ditambah dan hanya PERBEZAAN baki lama ditambah/ditolak (point daripada sistem baharu tidak disentuh).
 * Emel, tarikh lahir dan alamat (sah sahaja) turut dibawa; hanya mengisi medan kosong, tidak menimpa suntingan pelanggan. IC lama tidak dibawa.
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

function old_email(?string $v): ?string
{
    $e = strtolower(trim((string) $v));
    return $e !== '' && strlen($e) <= 100 && filter_var($e, FILTER_VALIDATE_EMAIL) !== false ? $e : null;
}

/** Tarikh lahir: YYYY-MM-DD atau DD-MM-YYYY; hanya 1900 hingga 5 tahun lalu (tarikh lebih baharu ialah nilai lalai), selain itu null. */
function old_birth(?string $v): ?string
{
    $v = trim((string) $v);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m) === 1) { [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]]; }
    elseif (preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/', $v, $m) === 1) { [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]]; }
    else return null;
    if (!checkdate($mo, $d, $y)) return null;
    $iso = sprintf('%04d-%02d-%02d', $y, $mo, $d);
    return $iso >= '1900-01-01' && $iso <= date('Y-m-d', strtotime('-5 years')) ? $iso : null; // tarikh terlalu baharu = nilai lalai sistem lama
}

function old_address(array $r): ?string
{
    $parts = [];
    foreach (['alamat', 'poskod', 'bandar', 'negeri'] as $k) {
        $v = clean(to_utf8((string) ($r[$k] ?? '')));
        if ($v !== '' && $v !== '-' && $v !== '0') $parts[] = $v;
    }
    $a = mb_substr(implode(', ', $parts), 0, 255);
    return mb_strlen($a) >= 3 ? $a : null;
}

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
            $plan[$phone] = ['phone' => $phone, 'points' => $pts, 'when' => $when, 'id' => $id, 'name' => clean(to_utf8((string) ($r['nama'] ?? ''))), 'hash' => $hash, 'ids' => [$id],
                'email' => old_email($r['email'] ?? null), 'birth' => old_birth($r['bday'] ?? null), 'address' => old_address($r)];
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
            foreach (['email' => old_email($r['email'] ?? null), 'birth' => old_birth($r['bday'] ?? null), 'address' => old_address($r)] as $k => $v) if ($v !== null) $p[$k] = $v;
        } elseif ($p['hash'] === null && $hash !== null) {
            $p['hash'] = $hash;
        }
        unset($p);
    }
    return ['plan' => $plan, 'skipped' => $skipped, 'negative' => $negative, 'dupes' => $dupes, 'huge' => $huge];
}

/**
 * Import (atau kemas kini) mengikut rancangan. Setiap pelanggan ada jumlah baris 'legacy' (L) = baki lama yang sudah dibawa masuk.
 * Eksport baharu membawa baki lama terkini B: hanya perbezaan (B - L) ditambah sebagai baris 'legacy' baharu, jadi point yang diperoleh
 * dalam sistem baharu (baris 'earn', 'redeem', 'adjust') tidak disentuh dan tiada point digandakan. Kata laluan lama dikemas kini hanya
 * jika pelanggan belum pernah log masuk dalam sistem baharu dan kata laluan itu masih daripada import.
 * @param array<string,array<string,mixed>> $plan
 * @return array{new:int,up:int,down:int,same:int,delta:int,pw:int,fe:int,fb:int,fa:int} fe/fb/fa = bilangan emel/tarikh lahir/alamat yang diisi (atau akan diisi)
 */
function import_customers(PDO $pdo, array $plan, bool $apply): array
{
    $have = [];
    foreach ($pdo->query("SELECT c.phone, c.id, c.password_hash, c.last_login_at, c.legacy_id, c.email, c.birth_date, c.address,
        (SELECT COUNT(*) FROM fm_v2_point_ledger l WHERE l.customer_id = c.id AND l.kind = 'legacy') AS n,
        (SELECT COALESCE(SUM(l.points), 0) FROM fm_v2_point_ledger l WHERE l.customer_id = c.id AND l.kind = 'legacy') AS sum_legacy FROM fm_v2_customers c")->fetchAll() as $c) $have[$c['phone']] = $c;
    $r = ['new' => 0, 'up' => 0, 'down' => 0, 'same' => 0, 'delta' => 0, 'pw' => 0, 'fe' => 0, 'fb' => 0, 'fa' => 0];
    $count = static function (array &$r, array $p, ?array $h): void {
        foreach (['fe' => ['email', 'email'], 'fb' => ['birth', 'birth_date'], 'fa' => ['address', 'address']] as $k => [$pk, $col]) {
            if (($p[$pk] ?? null) !== null && ($h === null || (string) ($h[$col] ?? '') === '')) $r[$k]++;
        }
    };
    if ($apply) $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare('INSERT INTO fm_v2_customers (phone, name, password_hash, legacy_id, email, birth_date, address) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $fill = $pdo->prepare('UPDATE fm_v2_customers SET name = COALESCE(name, ?), password_hash = COALESCE(password_hash, ?), legacy_id = COALESCE(legacy_id, ?), email = COALESCE(email, ?), birth_date = COALESCE(birth_date, ?), address = COALESCE(address, ?) WHERE id = ?');
        $fillp = $pdo->prepare('UPDATE fm_v2_customers SET email = COALESCE(email, ?), birth_date = COALESCE(birth_date, ?), address = COALESCE(address, ?) WHERE id = ?');
        $newpw = $pdo->prepare('UPDATE fm_v2_customers SET password_hash = ? WHERE id = ? AND last_login_at IS NULL AND legacy_id IS NOT NULL');
        $led = $pdo->prepare("INSERT INTO fm_v2_point_ledger (customer_id, kind, points, note) VALUES (?, 'legacy', ?, ?)");
        foreach ($plan as $p) {
            $h = $have[$p['phone']] ?? null;
            $ids = implode(', ', array_slice($p['ids'], 0, 4));
            $count($r, $p, $h);
            if ($h === null) {
                $r['new']++; $r['delta'] += $p['points'];
                if (!$apply) continue;
                $name = $p['name'] === '' ? null : mb_substr($p['name'], 0, 100);
                $ins->execute([$p['phone'], $name, $p['hash'], $p['id'], $p['email'] ?? null, $p['birth'] ?? null, $p['address'] ?? null]);
                $led->execute([(int) $pdo->lastInsertId(), $p['points'], $p['points'] > 0 ? 'Baki sistem lama (ID lama ' . $ids . ')' : 'Import sistem lama (baki 0)']);
                continue;
            }
            $cid = (int) $h['id'];
            if ((int) $h['n'] === 0) {
                // Pelanggan sudah ada (cth. daripada jualan baharu) tetapi belum ada baki import.
                $r['up']++; $r['delta'] += $p['points'];
                if ($apply) {
                    $name = $p['name'] === '' ? null : mb_substr($p['name'], 0, 100);
                    $fill->execute([$name, $p['hash'], $p['id'], $p['email'] ?? null, $p['birth'] ?? null, $p['address'] ?? null, $cid]);
                    $led->execute([$cid, $p['points'], 'Baki sistem lama (ID lama ' . $ids . ')']);
                }
                continue;
            }
            $d = $p['points'] - (int) $h['sum_legacy'];
            if ($d > 0) $r['up']++; elseif ($d < 0) $r['down']++; else $r['same']++;
            $r['delta'] += $d;
            if ($p['hash'] !== null && $h['last_login_at'] === null && $h['legacy_id'] !== null && $p['hash'] !== $h['password_hash']) $r['pw']++;
            if (!$apply) continue;
            // Profil: hanya mengisi medan yang masih kosong; suntingan pelanggan sendiri tidak ditimpa.
            $fillp->execute([$p['email'] ?? null, $p['birth'] ?? null, $p['address'] ?? null, $cid]);
            if ($d !== 0) $led->execute([$cid, $d, 'Kemas kini baki sistem lama (' . ($d > 0 ? '+' : '') . $d . ', ID lama ' . $ids . ')']);
            if ($p['hash'] !== null) $newpw->execute([$p['hash'], $cid]);
        }
        if ($apply) $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    return $r;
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
if (!is_file($rt . '/config.local.json')) { fwrite(STDERR, "STOP: config.local.json tiada dalam folder runtime itu.\n"); exit(2); }
define('FM_RUNTIME_DIR', $rt);
require __DIR__ . '/../app/v2.03/private/pos.php';

$rows = old_customer_rows((string) file_get_contents($file));
$res = plan_customers($rows);
$pdo = db();
printf("Baris dibaca: %d | nombor unik dengan telefon sah: %d | akaun digabung (telefon sama): %d | dilangkau (tiada telefon sah): %d\n", count($rows), count($res['plan']), $res['dupes'], count($res['skipped']));
$r = import_customers($pdo, $res['plan'], $apply);
printf("Pelanggan baharu: %d | baki naik: %d | baki turun: %d | tiada perubahan: %d | kata laluan lama dikemas kini: %d\n", $r['new'], $r['up'], $r['down'], $r['same'], $r['pw']);
printf("Profil %s: emel %d | tarikh lahir %d | alamat %d (hanya medan yang masih kosong diisi)\n", $apply ? 'diisi' : 'akan diisi', $r['fe'], $r['fb'], $r['fa']);
printf("Perubahan jumlah point lama: %+d | baki negatif dijadikan 0: %d akaun (ID lama %s)\n", $r['delta'], count($res['negative']), implode(', ', $res['negative']) ?: '-');
if ($res['huge']) echo '  AMARAN  baki melebihi 1,000,000 pada ID lama ' . implode(', ', $res['huge']) . " (semak sebelum --apply)\n";
echo '  LANGKAU ID lama (tiada telefon sah): ' . (count($res['skipped']) > 60 ? implode(', ', array_slice($res['skipped'], 0, 60)) . ' ... (' . count($res['skipped']) . ' semua)' : implode(', ', $res['skipped'])) . "\n";
echo $apply ? "SIAP: import dilaksanakan. Tamat tempoh point dikira 12 bulan dari hari ini (baki yang naik).\n" : "DRY-RUN: tiada apa ditulis. Tambah --apply untuk import.\n";
