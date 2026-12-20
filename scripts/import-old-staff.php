<?php
declare(strict_types=1);
/**
 * Import staf dari eksport jadual lama `maklumat_staff` (fail .sql dari phpMyAdmin) ke fm_v2_users + fm_v2_staff_profiles.
 * CLI sahaja. Fail eksport mengandungi data peribadi: JANGAN letak dalam repo/git.
 *
 *   php scripts/import-old-staff.php <fail.sql> <runtime-dir> [--apply]
 *
 * <runtime-dir> = folder yang ada config.local.json (private/ yang dideploy). Tanpa --apply = dry-run (tiada tulis DB).
 * Kata laluan lama TIDAK dibawa; setiap akaun dapat kata laluan rawak (owner tetapkan kemudian). IC & akaun bank disulitkan.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

const OLD_BRANCHES = [1 => 'Kubang Kerian', 2 => 'Tanah Merah', 3 => 'Pasir Mas', 4 => 'Cheras', 5 => 'Management', 6 => 'Kuala Krai', 7 => 'Kota Bharu', 8 => 'Pengkalan Chepa', 10 => 'Kok Lanas', 11 => 'Ipoh', 12 => 'Pasir Puteh'];

/** @return list<array<string,?string>> */
function old_staff_rows(string $sql): array
{
    if (!preg_match_all('/INSERT INTO `maklumat_staff` \(([^)]*)\) VALUES/', $sql, $ms, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) throw new RuntimeException('Tiada INSERT maklumat_staff dalam fail.');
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

function clean(?string $v): string { return trim(preg_replace('/\s+/u', ' ', (string) $v)); }

function slug(string $s): string { return preg_replace('/[^a-z0-9]+/', '', mb_strtolower($s)); }

if (defined('FM_IMPORT_TEST')) return; // dimuat untuk ujian sahaja

ini_set('display_errors', 'stderr');
error_reporting(E_ALL);
set_exception_handler(static function (Throwable $e): void { fwrite(STDERR, 'STOP: ' . get_class($e) . ': ' . $e->getMessage() . "\n"); exit(1); });
echo "Mula: skrip import staf lama\n";

if ($argc < 3) { fwrite(STDERR, "Guna: php scripts/import-old-staff.php <fail.sql> <runtime-dir> [--apply]\n"); exit(2); }
$apply = in_array('--apply', $argv, true);
$file = $argv[1];
$rt = rtrim($argv[2], '/');
if (!is_file($file) || !is_dir($rt)) { fwrite(STDERR, "STOP: fail atau folder tidak wujud.\n"); exit(2); }
define('FM_RUNTIME_DIR', $rt);
require __DIR__ . '/../app/v2.03/private/staff.php';

$rows = old_staff_rows((string) file_get_contents($file));
$pdo = db();
$branchIds = [];
foreach ($pdo->query('SELECT id, name FROM fm_v2_branches')->fetchAll() as $b) $branchIds[mb_strtolower($b['name'])] = (int) $b['id'];
$missing = [];
foreach (OLD_BRANCHES as $old => $name) if (!isset($branchIds[mb_strtolower($name)])) $missing[] = "$old = $name";
if ($missing) { fwrite(STDERR, "STOP: cawangan ini tiada dalam sistem baru (nama mesti sama): " . implode(', ', $missing) . "\n"); exit(1); }
$positions = array_column($pdo->query('SELECT code FROM fm_v2_positions')->fetchAll(), 'code', 'code');
if (!FmSecret::key()) { fwrite(STDERR, "STOP: kunci encryption (passcode_key) tiada.\n"); exit(1); }

$skopMap = ['TECHNICIAN' => 'technician', 'TECHNICIAN SOFTWARE' => 'technician', 'FRONTDESK' => 'counter', 'BRANCH' => 'counter', 'ADMIN' => 'branch_admin', 'MANAGER' => 'manager', 'COO' => 'manager'];
$empMap = ['TETAP' => 'permanent', 'KONTRAK' => 'contract', 'PRAKTIKAL [SYARIKAT]' => 'intern', 'PRAKTIKAL [PELAMAR]' => 'intern', 'PRAKTIKAL [PELAJAR]' => 'intern'];
$genMap = ['LELAKI' => 'L', 'PEREMPUAN' => 'P'];
$stateAlias = ['kelantan darul naim' => 'Kelantan', 'kuala lumpur' => 'WP Kuala Lumpur', 'ipoh' => 'Perak', 'putrajaya' => 'WP Putrajaya', 'labuan' => 'WP Labuan'];
$marMap = ['BUJANG' => 'single', 'BERKAHWIN' => 'married'];
$stateMap = [];
foreach (FmStaffProfiles::STATES as $s) $stateMap[mb_strtolower($s)] = $s;

$existing = [];
foreach ($pdo->query('SELECT full_name, ic_last4 FROM fm_v2_staff_profiles')->fetchAll() as $e) $existing[$e['full_name'] . '|' . $e['ic_last4']] = true;
$usernames = array_column($pdo->query('SELECT username FROM fm_v2_users')->fetchAll(), 'username', 'username');

$plan = [];
$skipped = [];
$warn = [];
foreach ($rows as $r) {
    $oldId = (int) $r['id'];
    $ob = (int) $r['branch'];
    $name = clean(($r['fname'] ?? '') . ' ' . ($r['lname'] ?? ''));
    if (!isset(OLD_BRANCHES[$ob])) { $skipped[] = "#$oldId $name (cawangan lama $ob)"; continue; }
    if ($name === '' || mb_strlen($name) > 120) { $skipped[] = "#$oldId nama tidak sah"; continue; }
    $ic = preg_replace('/\D/', '', (string) $r['kad_pengenalan']);
    $icOk = strlen($ic) === 12;
    if (!$icOk && $ic !== '') $warn[] = "#$oldId $name: IC tidak 12 digit, tidak diimport";
    $key = $name . '|' . ($icOk ? substr($ic, -4) : null);
    if (isset($existing[$key])) { $skipped[] = "#$oldId $name (sudah ada)"; continue; }
    $acc = preg_replace('/\D/', '', (string) $r['no_akaun']);
    if ($acc !== '' && (strlen($acc) < 6 || strlen($acc) > 20)) { $warn[] = "#$oldId $name: no. akaun tidak sah, tidak diimport"; $acc = ''; }
    $w = preg_split('/\s+/', preg_replace('/[^A-Za-z0-9 ]+/', ' ', $name));
    $base = slug($w[0] . ($w[1] ?? '')); if (strlen($base) < 3) $base = 'staf' . $oldId;
    $user = substr($base, 0, 40);
    if (isset($usernames[$user])) $user = substr($base, 0, 40) . '.' . $oldId;
    $usernames[$user] = $user;
    $phone = clean($r['number_phone']); if ($phone !== '' && !preg_match('/^\+?[0-9 -]{9,20}$/', $phone)) { $warn[] = "#$oldId $name: telefon tidak sah"; $phone = ''; }
    $email = clean($r['email']); if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) $email = '';
    $ewPhone = clean($r['hp_waris']); if ($ewPhone !== '' && !preg_match('/^\+?[0-9 -]{9,20}$/', $ewPhone)) $ewPhone = '';
    $pc = preg_replace('/\D/', '', (string) $r['poskod']); $pc = $pc === '' || (int) $pc === 0 ? '' : str_pad($pc, 5, '0', STR_PAD_LEFT);
    if (strlen($pc) !== 5) $pc = '';
    $date = static fn(?string $d) => ($d !== null && preg_match('/^\d{4}-\d\d-\d\d$/', $d) && $d !== '0000-00-00' && (int) $d >= 1940) ? $d : null;
    $kwsp = (string) (int) ($r['no_kwsp'] ?? 0);
    $skop = strtoupper(clean($r['skop_kerja']));
    $pos = $skopMap[$skop] ?? (preg_match('/[A-Z]{3}/', $skop) ? 'other' : null); if ($pos !== null && !isset($positions[$pos])) $pos = null;
    $plan[] = [
        'old' => $oldId, 'user' => $user, 'branch' => $branchIds[mb_strtolower(OLD_BRANCHES[$ob])], 'active' => (int) $r['status'] === 1 ? 1 : 0,
        'p' => [
            'full_name' => $name, 'first_name' => clean((string) ($r['fname'] ?? '')) ?: null, 'last_name' => clean((string) ($r['lname'] ?? '')) ?: null, 'ic' => $icOk ? $ic : null, 'dob' => $date($r['tarikh_lahir']),
            'gender' => $genMap[strtoupper(clean($r['jantina']))] ?? null, 'marital' => $marMap[strtoupper(clean($r['status_perkahwinan']))] ?? null, 'position' => $pos,
            'employment_type' => $empMap[strtoupper(clean($r['jawatan']))] ?? null,
            'start_date' => $date($r['tarikh_join']), 'appointed_date' => $date($r['tarikh_lantikan']),
            'phone' => $phone ?: null, 'email' => $email ?: null, 'address' => mb_substr(clean($r['address']), 0, 255) ?: null,
            'postcode' => $pc ?: null, 'state' => ($stateMap[mb_strtolower(clean($r['state']))] ?? $stateAlias[mb_strtolower(clean($r['state']))] ?? null),
            'emergency_name' => mb_substr(clean($r['nwaris']), 0, 120) ?: null, 'emergency_phone' => $ewPhone ?: null,
            'bank_name' => preg_match('/[A-Za-z]{3}/', clean($r['nama_bank'])) ? mb_substr(clean($r['nama_bank']), 0, 40) : null, 'bank_acc' => $acc ?: null,
            'salary_sen' => ctype_digit(clean($r['basic'])) && clean($r['basic']) !== '' ? (int) clean($r['basic']) * 100 : null,
            'allowance_sen' => (int) $r['allowance'] > 0 ? (int) $r['allowance'] * 100 : null,
            'attendance_allowance_sen' => (int) $r['attendance'] > 0 ? (int) $r['attendance'] * 100 : null,
            'epf_no' => $kwsp !== '0' && preg_match('/^\d{4,10}$/', $kwsp) ? $kwsp : null,
        ],
    ];
}

printf("Baris dibaca: %d | akan diimport: %d | dilangkau: %d | amaran: %d\n", count($rows), count($plan), count($skipped), count($warn));
foreach ($skipped as $s) echo "  LANGKAU $s\n";
foreach ($warn as $s) echo "  AMARAN  $s\n";
if (!$apply) { echo "DRY-RUN: tiada apa ditulis. Tambah --apply untuk import.\n"; exit(0); }

$pdo->beginTransaction();
try {
    $iu = $pdo->prepare('INSERT INTO fm_v2_users (username, password_hash, role, active, branch_id) VALUES (?, ?, \'staff\', ?, ?)');
    $ip = $pdo->prepare('INSERT INTO fm_v2_staff_profiles (user_id, full_name, updated_by) VALUES (?, ?, NULL)');
    foreach ($plan as $x) {
        $iu->execute([$x['user'], password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $x['active'], $x['branch']]);
        $id = (int) $pdo->lastInsertId();
        $ip->execute([$id, $x['p']['full_name']]);
        $cols = []; $par = [];
        foreach ($x['p'] as $k => $v) {
            if ($k === 'full_name') continue;
            if ($k === 'ic' || $k === 'bank_acc') {
                $ctx = ($k === 'ic' ? 'fm-staff-ic:' : 'fm-staff-bank:') . $id;
                array_push($cols, "{$k}_enc = ?", "{$k}_last4 = ?");
                $fmt = $k === 'ic' && $v !== null ? substr($v, 0, 6) . '-' . substr($v, 6, 2) . '-' . substr($v, 8) : $v;
                array_push($par, $v === null ? null : FmSecret::sealFor($fmt, $ctx), $v === null ? null : substr($v, -4));
                continue;
            }
            $cols[] = "$k = ?"; $par[] = $v;
        }
        $par[] = $id;
        $pdo->prepare('UPDATE fm_v2_staff_profiles SET ' . implode(', ', $cols) . ' WHERE user_id = ?')->execute($par);
    }
    $pdo->commit();
} catch (Throwable $e) { $pdo->rollBack(); fwrite(STDERR, "STOP: import dibatalkan, tiada perubahan. " . get_class($e) . "\n"); exit(1); }
echo "SIAP: " . count($plan) . " staf diimport.\nSenarai ID login (old id -> login):\n";
foreach ($plan as $x) echo "  {$x['old']} -> {$x['user']}\n";
