<?php
declare(strict_types=1);
// V2.185 Kedatangan saya: Check In / Check Out + Rest In / Rest Out dengan selfie dan GPS. Owner: lihat gambar.
require dirname(__DIR__) . '/private/staff.php';
require_once dirname(__DIR__) . '/private/repair-pages.php';
require_once dirname(__DIR__) . '/private/attendance.php';
require_once dirname(__DIR__) . '/private/attendance-pages.php';
date_default_timezone_set('Asia/Kuala_Lumpur');
if (in_array($_GET['t'] ?? '', ['jejak', 'tetapan'], true) || in_array($_POST['t'] ?? '', ['tetapan'], true)) define('FM_MAP', true);
web_start();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) { http_response_code(405); exit; }

/** Staf bagi penapis nama dan cawangan di tab Kelulusan (digunakan oleh paparan dan oleh Lulus semua). @return list<array<string,mixed>> */
function att_lulus_staff(PDO $pdo, string $q, int $branch): array
{
    $q = mb_strtolower(trim($q)); $staff = FmAttPro::staff($pdo, $branch); $short = FmAttPro::staffFirst($pdo, $staff);
    return array_values(array_filter($staff, static fn (array $s): bool => $q === '' || str_contains(mb_strtolower((string) $s['name']), $q) || str_contains(mb_strtolower((string) ($short[(int) $s['id']] ?? '')), $q)));
}

function ck_page(array $u, string $body, string $active = 'attendance', string $title = 'Kedatangan saya'): never {
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><title><?=fe($title)?> | Fix Mobile</title><?php if (defined('FM_MAP')): ?><link rel="stylesheet" href="leaflet.css?v=1.9.4"><?php endif; ?><link rel="stylesheet" href="style.css?v=2.354-vo"><?php if (defined('FM_MAP')): ?><script src="leaflet.js?v=1.9.4" defer></script><script src="fm-map.js?v=2.216" defer></script><?php endif; ?><script src="fm.js?v=2.318-hr-tambah" defer></script></head><body>
<?php fm_shell_start($u, $active, $title); ?><div class="fm-repair fm-inv fm-clock fm-att<?=!empty($GLOBALS['fm_viewonly']) ? ' fm-viewonly' : ''?>"><?=$body?></div><?php fm_shell_end(); ?></body></html><?php
    exit;
}
function ck_time(string $t): string { return date('H:i', strtotime($t)); }

function att_back(string $t, array $extra = []): never {
    $q = ['t' => $t] + array_filter($extra, static fn ($v) => $v !== '' && $v !== 0 && $v !== null);
    redirect('attendance.php?' . http_build_query($q));
}
/** Lokasi untuk peta: lokasi cawangan + lokasi tag aktif. */
function att_map_locs(PDO $pdo): array {
    $o = [];
    foreach ($pdo->query('SELECT id, name FROM fm_v2_branches WHERE name <> \'Stor Utama\' ORDER BY name')->fetchAll() as $b) { $g = FmClock::geo($pdo, (int) $b['id']); if ($g !== null) $o[] = ['n' => (string) $b['name'], 'lat' => $g['lat'], 'lng' => $g['lng'], 'r' => $g['radius']]; }
    foreach (FmAttPro::locs($pdo) as $l) if ((int) $l['active'] === 1) $o[] = ['n' => (string) $l['name'], 'lat' => (float) $l['lat'], 'lng' => (float) $l['lng'], 'r' => (int) $l['radius_m']];
    return $o;
}
/** V2.221 Laporan HR (owner, baca sahaja). */
/** V2.252 Butiran kehadiran sebulan untuk satu staf (owner), boleh dicetak / simpan PDF. */
function att_month(PDO $pdo, array $u, string $method = 'GET'): never {
    $notice = (string) ($_SESSION['att_notice'] ?? ''); unset($_SESSION['att_notice']);
    $error = '';
    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        $pu = ctype_digit((string) ($_POST['uid'] ?? '')) ? (int) $_POST['uid'] : 0;
        $res = (string) ($_POST['do'] ?? '') === 'dayedit'
            ? FmAttPro::setDayTimes($pdo, $u, $pu, (string) ($_POST['day'] ?? ''), is_string($_POST['in'] ?? null) ? trim($_POST['in']) : '', is_string($_POST['out'] ?? null) ? trim($_POST['out']) : '')
            : ['ok' => false, 'error' => 'Tindakan tidak sah.'];
        $mm = FmAttPro::validMonth($_POST['m'] ?? null);
        if ($res['ok']) { $_SESSION['att_notice'] = 'Kehadiran hari itu disimpan.'; redirect('attendance.php?' . http_build_query(['t' => 'bulanan', 'u' => $pu, 'm' => $mm])); }
        $error = $res['error']; $_GET['u'] = (string) $pu; $_GET['m'] = $mm; http_response_code(422);
    }
    $m = FmAttPro::validMonth($_GET['m'] ?? null);
    [$from, $to] = FmAttPro::monthRange($m);
    $staff = FmAttPro::staff($pdo);
    $uid = ctype_digit((string) ($_GET['u'] ?? '')) ? (int) $_GET['u'] : 0;
    $who = null;
    foreach ($staff as $s) if ((int) $s['id'] === $uid) $who = $s;
    $days = $who === null ? [] : FmAttPro::computeDays(FmAttPro::context($pdo, $from, $to), FmAttPro::events($pdo, $from, $to, $uid), $uid, $from, $to);
    ck_page($u, FmAttPages::bulanan($staff, $who, $days, $m, $notice, $error), 'staff_attendance', 'Kehadiran bulanan');
}
function att_reports(PDO $pdo, array $u): never {
    $g = static fn (string $k): string => is_string($_GET[$k] ?? null) ? mb_substr(trim(mb_scrub($_GET[$k])), 0, 60) : '';
    $v = $g('v'); if (!isset(FmHrPages::VIEWS[$v])) $v = '';
    $m = max(FmStatutory::FIRST_MONTH, FmAttPro::validMonth($g('m')));
    $f = ['m' => $m, 'branch' => ctype_digit($g('branch')) ? (int) $g('branch') : 0, 'q' => $g('q'), 'l' => $g('l') === '1' ? 1 : 0];
    $lv = [];
    if ($v === '') ck_page($u, FmHrPages::home($f), 'reports', 'Laporan HR');
    if ($v === 'gaji' || $v === 'caruman') $rows = FmHrReport::payroll($pdo, $m, $f['branch'], $f['q'], $f['l'] === 1);
    elseif ($v === 'ot') {
        $f['n'] = isset(FmHrReport::RANGES[(int) $g('n')]) ? (int) $g('n') : 1;
        $rows = FmHrReport::ot($pdo, $m, $f['n'], $f['branch'], $f['q']);
    } else {
        $mo = static fn (string $x, string $d): string => preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D', $x) === 1 ? $x : $d;
        $f['m1'] = $mo($g('m1'), $m); $f['m2'] = $mo($g('m2'), $f['m1']);
        if ($f['m2'] < $f['m1']) [$f['m1'], $f['m2']] = [$f['m2'], $f['m1']];
        $y = (int) $g('y'); $f['y'] = abs($y - (int) date('Y')) <= 1 ? $y : (int) date('Y');
        $rows = array_values(array_filter((new FmLeaves($pdo))->balances($u, $f['y'], '', $f['branch']), static fn (array $r): bool => FmAttPro::nameMatch(['name' => $r['full_name'], 'username' => $r['username']], $f['q'])));
        $lv = FmHrReport::leaves($pdo, $f['m1'], $f['m2'], $f['branch'], $f['q']);
    }
    if (isset($_GET['csv'])) {
        $cs = static fn (string|int|float|null $x): string => is_string($x) && !is_numeric($x) ? '"' . str_replace('"', '""', preg_match('/^[=+\-@\t\r]/', $x) === 1 ? "'" . $x : $x) . '"' : (string) $x;
        header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="laporan-' . $v . '-' . $m . '.csv"'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store');
        echo "\xEF\xBB\xBF";
        foreach (FmHrPages::csv($v, $rows, $lv) as $r) echo implode(',', array_map($cs, $r)) . "\n";
        exit;
    }
    $branches = $pdo->query('SELECT id, name FROM fm_v2_branches WHERE name <> \'Stor Utama\' ORDER BY name')->fetchAll();
    ck_page($u, $v === 'cuti' ? FmHrPages::cuti($rows, $lv, $f, $branches) : FmHrPages::$v($rows, $f, $branches), 'reports', 'Laporan HR');
}
/** Staf untuk Jadual mingguan: teknikal sahaja melainkan $all = 1. */
function att_jadual_staff(PDO $pdo, int $branch, int $all): array {
    return array_values(array_filter(FmAttPro::staff($pdo, $branch), static fn (array $x): bool => $all === 1 || ($x['position'] ?? '') === 'technician'));
}
/** V2.350 Borang EA (C.P.8A): owner / Management sediakan dan terbitkan; staf lihat EA sendiri yang sudah diterbitkan. */
function att_ea(PDO $pdo, array $u, string $method): never {
    $hr = FmAttPro::isHr($u); $uid0 = (int) ($u['id'] ?? 0);
    $notice = (string) ($_SESSION['att_notice'] ?? ''); unset($_SESSION['att_notice']);
    $err = '';
    $g = static fn (string $k): string => is_string($_GET[$k] ?? null) ? mb_substr(trim(mb_scrub($_GET[$k])), 0, 60) : '';
    $year = FmEa::validYear($_POST['y'] ?? $_GET['y'] ?? null);
    $isOwnerU = ($u['role'] ?? '') === 'owner';
    $tabs = $hr ? ($isOwnerU ? FmAttPages::tabs(FmAttPages::OWNER_TABS, 'ea') : FmAttPages::tabs(FmAttPages::staffTabs($u), 'ea')) : FmAttPages::tabs(FmAttPages::staffTabs($u), 'ea');
    $menu = $hr && $isOwnerU ? 'staff_attendance' : 'attendance';
    if (!$hr && (!in_array($u['role'] ?? '', ['staff', 'admin'], true) || fm_is_counter($u))) fail_page(403);
    if ($method === 'POST') {
        if (!$hr || !csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        $post = array_map(static fn ($v) => is_string($v) ? $v : '', $_POST);
        $do = $post['do'] ?? ''; $uid = ctype_digit($post['uid'] ?? '') ? (int) $post['uid'] : 0;
        $keep = ['y' => $year, 'branch' => ctype_digit($post['branch'] ?? '') ? (int) $post['branch'] : 0, 'q' => $post['q'] ?? ''];
        $res = ['ok' => false, 'error' => 'Tindakan tidak sah.']; $msg = 'Disimpan.';
        if ($do === 'emp') { $res = FmEa::saveEmp($pdo, $u, $post); $msg = 'Butiran majikan disimpan.'; }
        elseif ($do === 'save') { $res = FmEa::save($pdo, $u, $year, $uid, $post); $msg = 'Borang EA disimpan.'; $keep = ['y' => $year, 'uid' => $uid]; }
        elseif ($do === 'withdraw') { $res = FmEa::withdraw($pdo, $u, $year, $uid); $msg = 'Penerbitan ditarik balik.'; $keep = ['y' => $year, 'uid' => $uid]; }
        elseif ($do === 'pub' || $do === 'pub_all') {
            $cf = FmEa::publish($pdo, $u, $year, $do === 'pub' ? [$uid] : []);
            $res = ['ok' => $cf['ok'], 'error' => $cf['error']]; $msg = $cf['n'] . ' EA diterbitkan.' . ($cf['skip'] > 0 ? ' ' . $cf['skip'] . ' dilangkau (belum lengkap).' : '');
            if ($do === 'pub') $keep = ['y' => $year, 'uid' => $uid];
        }
        if ($res['ok']) { $_SESSION['att_notice'] = $msg; redirect('attendance.php?' . http_build_query(['t' => 'ea'] + array_filter($keep, static fn ($v) => $v !== '' && $v !== 0))); }
        $err = $res['error']; http_response_code(422);
        if (in_array($do, ['save', 'withdraw', 'pub'], true) && $uid > 0) { $_GET['uid'] = (string) $uid; $_GET['y'] = (string) $year; }
    }
    $uid = ctype_digit($g('uid')) ? (int) $g('uid') : 0; $emp = FmEa::emp($pdo);
    if (!$hr) {
        $pubs = FmEa::published($pdo, $uid0);
        if ($g('print') === '1' && isset($pubs[$year])) {
            $who = FmAttPro::staff($pdo, 0, $uid0)[0] ?? ['id' => $uid0, 'name' => (string) ($u['username'] ?? ''), 'branch_id' => 0, 'branch_name' => ''];
            ck_page($u, FmEaPages::printPage([FmEaPages::doc($who, $pubs[$year], $emp, $year, $uid0)], $year, 'attendance.php?t=ea'), $menu, 'Borang EA');
        }
        ck_page($u, $tabs . FmEaPages::staff($pubs), $menu, 'Borang EA');
    }
    $branch = ctype_digit($g('branch')) ? (int) $g('branch') : 0; $q = $g('q');
    if ($g('print') === '1' || $g('print') === 'all') {
        $rows = FmEa::rows($pdo, $year, $g('print') === 'all' ? $branch : 0, $g('print') === 'all' ? $q : '');
        $docs = [];
        foreach ($rows as $r) if (($g('print') === 'all' || (int) $r['s']['id'] === $uid) && $r['f']['gross'] > 0) $docs[] = FmEaPages::doc($r['s'], $r['f'], $emp, $year, (int) $r['s']['id']);
        if (!$docs) { $_SESSION['att_notice'] = 'Tiada borang untuk dicetak.'; redirect('attendance.php?t=ea&y=' . $year); }
        ck_page($u, FmEaPages::printPage($docs, $year, 'attendance.php?' . http_build_query(['t' => 'ea', 'y' => $year])), $menu, 'Borang EA');
    }
    if ($g('csv') === '1') {
        $cs = static fn (string|int|float $x): string => is_string($x) && !is_numeric($x) ? '"' . str_replace('"', '""', preg_match('/^[=+\-@\t\r]/', $x) === 1 ? "'" . $x : $x) . '"' : (string) $x;
        header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="borang-ea-' . $year . '.csv"'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store');
        echo "\xEF\xBB\xBFNama,Cawangan,No. TIN,Gaji,Komisen,Elaun,Jumlah kasar,KWSP,SOCSO+EIS,PCB,CP38,Zakat,Bebas cukai,Status\n";
        $m = static fn (int $sen): string => number_format($sen / 100, 2, '.', '');
        foreach (FmEa::rows($pdo, $year, $branch, $q) as $r) { $x = $r['f'];
            echo implode(',', [$cs((string) $r['s']['name']), $cs((string) ($r['s']['branch_name'] ?? '')), $cs((string) $x['tin']), $m($x['g']), $m($x['k']), $m($x['a']), $m($x['gross']), $m($x['epf']), $m($x['soc']), $m($x['pcb']), $m($x['cp38']), $m($x['zk']), $m($x['ex']), $cs($x['pub'] !== '' ? 'Diterbitkan' : ($r['problem'] === '' ? 'Lengkap' : $r['problem']))]) . "\n"; }
        exit;
    }
    if ($uid > 0) {
        $s = FmAttPro::staff($pdo, 0, $uid)[0] ?? null;
        if ($s === null) { $_SESSION['att_notice'] = 'Staf tidak dijumpai.'; redirect('attendance.php?t=ea&y=' . $year); }
        $rc = FmEa::records($pdo, $year)[$uid] ?? []; $x = FmEa::figures($pdo, $year, $uid, $rc, FmEa::auto($pdo, $year)[$uid] ?? null, true, FmEa::frozen($pdo, $year)[$uid] ?? null);
        $canEdit = !FmAttPro::isSelfHr($u, $uid);
        ck_page($u, $tabs . FmEaPages::semak($s, $x, $rc, $year, $notice, $err, $canEdit, FmEa::problem($x, $emp, $year)), $menu, 'Borang EA');
    }
    $branches = $pdo->query('SELECT id, name FROM fm_v2_branches WHERE name <> \'Stor Utama\' ORDER BY name')->fetchAll();
    ck_page($u, $tabs . FmEaPages::lista(FmEa::rows($pdo, $year, $branch, $q), $year, ['branch' => $branch, 'q' => $q], $branches, $notice, $err, $emp, $u), $menu, 'Borang EA');
}
function att_owner(PDO $pdo, array $u, string $t, string $method): never {
    // V2.353: tab yang dibuka kepada Management melalui tetapan menu = lihat sahaja; tindakan (Sah gaji, lulus OT, ubah data) kekal owner.
    if ($method === 'POST' && ($u['role'] ?? '') !== 'owner' && !isset(FmAttPages::HR_TABS[$t])) fail_page(403);
    if (($u['role'] ?? '') !== 'owner' && !isset(FmAttPages::HR_TABS[$t])) $GLOBALS['fm_viewonly'] = true; // butang tindakan disorok (CSS)
    if ($t === 'ea') att_ea($pdo, $u, $method);
    $err = '';
    $notice = (string) ($_SESSION['att_notice'] ?? ''); unset($_SESSION['att_notice']);
    $post = array_map(static fn ($v) => is_array($v) ? $v : (is_string($v) ? $v : ''), $_POST);
    $keep = [];
    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        $do = (string) ($post['do'] ?? '');
        $uid = ctype_digit((string) ($post['uid'] ?? '')) ? (int) $post['uid'] : 0;
        $id = ctype_digit((string) ($post['id'] ?? '')) ? (int) $post['id'] : 0;
        $day = (string) ($post['day'] ?? '');
        $res = ['ok' => false, 'error' => 'Tindakan tidak sah.'];
        $msg = 'Disimpan.';
        if ($do === 'settings') { $res = FmAttPro::saveSettingsPart($pdo, $u, (string) ($post['s'] ?? ''), $post); $msg = 'Tetapan disimpan.'; }
        elseif ($do === 'shift') { $res = FmAttPro::saveShift($pdo, $u, $id, $post); $msg = 'Syif disimpan.'; }
        elseif ($do === 'shift_seed') { $res = FmAttPro::seedLegacyShifts($pdo, $u); $msg = $res['ok'] ? ($res['added'] > 0 ? $res['added'] . ' syif sistem lama dimasukkan.' : 'Semua syif sistem lama sudah ada.') : ''; }
        elseif ($do === 'shift_del') { $res = FmAttPro::deleteShift($pdo, $u, $id) ? ['ok' => true, 'error' => ''] : ['ok' => false, 'error' => 'Syif tidak dijumpai.']; $msg = 'Syif dipadam.'; }
        elseif ($do === 'staff_sched') { $res = FmAttPro::saveStaffSched($pdo, $u, $uid, ctype_digit((string) ($post['shift'] ?? '')) ? (int) $post['shift'] : 0, (array) ($post['work_days'] ?? []), ctype_digit((string) ($post['rot'] ?? '')) ? (int) $post['rot'] : 0); if ($res['ok']) $res = FmAttPro::saveStaffShifts($pdo, $u, $uid, (array) ($post['sshift'] ?? [])); $msg = 'Jadual staf disimpan.'; }
        elseif ($do === 'jadual_save' || $do === 'jadual_copy') {
            $jw = FmAttPro::weekStart($post['w'] ?? ''); $jb = ctype_digit((string) ($post['branch'] ?? '')) ? (int) $post['branch'] : 0; $ja = ($post['all'] ?? '') === '1' ? 1 : 0;
            $ids = array_map(static fn (array $x): int => (int) $x['id'], att_jadual_staff($pdo, $jb, $ja));
            $res = $do === 'jadual_save' ? FmAttPro::saveRosterWeek($pdo, $u, $jw, is_array($post['c'] ?? null) ? $post['c'] : [], $ids) : FmAttPro::copyRosterWeek($pdo, $u, $jw, $ids);
            $msg = $do === 'jadual_save' ? 'Jadual minggu disimpan (' . (int) ($res['n'] ?? 0) . ' perubahan).' : 'Jadual minggu lepas disalin.'; $keep = ['w' => $jw, 'branch' => $jb, 'all' => $ja];
        }
        elseif ($do === 'cycle') { $res = FmAttPro::saveCycle($pdo, $u, (array) ($post['cycle'] ?? [])); $msg = 'Kitaran syif disimpan.'; }
        elseif ($do === 'holiday') { $res = FmAttPro::saveHoliday($pdo, $u, $day, (string) ($post['name'] ?? ''), (string) ($post['kind'] ?? 'umum'), (string) ($post['old'] ?? '')); if ($res['ok']) $res = FmAttPro::saveHolidayStates($pdo, $u, $day, is_array($post['st'] ?? null) ? $post['st'] : [], (string) ($post['old'] ?? '')); $msg = 'Cuti disimpan.'; }
        elseif ($do === 'holiday_seed') { $res = FmAttPro::seedHolidays2027($pdo, $u); $msg = $res['ok'] ? ($res['added'] > 0 ? $res['added'] . ' hari cuti umum 2027 dimasukkan.' : 'Semua cuti umum 2027 sudah ada.') : ''; }
        elseif ($do === 'branch_states') { $res = FmAttPro::saveBranchStates($pdo, $u, is_array($post['bs'] ?? null) ? $post['bs'] : []); $msg = 'Negeri cawangan disimpan.'; }
        elseif ($do === 'holiday_del') { $res = FmAttPro::deleteHoliday($pdo, $u, $day) ? ['ok' => true, 'error' => ''] : ['ok' => false, 'error' => 'Cuti tidak dijumpai.']; $msg = 'Cuti dipadam.'; }
        elseif ($do === 'roster') { $sh = (string) ($post['shift'] ?? '-1'); $res = FmAttPro::saveRoster($pdo, $u, $uid, $day, preg_match('/^(-1|\d+)$/D', $sh) === 1 ? (int) $sh : -1, (string) ($post['note'] ?? '')); $msg = 'Jadual harian disimpan.'; $keep = ['d' => $day, 'branch' => (int) ($post['branch'] ?? 0)]; }
        elseif ($do === 'flag') {
            $patch = [];
            if (isset($post['ot_status'])) $patch['ot_status'] = (string) $post['ot_status'];
            if (array_key_exists('ot_min', $post)) $patch['ot_min'] = trim((string) $post['ot_min']) === '' ? null : trim((string) $post['ot_min']);
            if (array_key_exists('note', $post)) $patch['note'] = (string) $post['note'];
            if (isset($post['d'])) $patch['late_excused'] = isset($post['late_excused']);
            $res = FmAttPro::saveFlag($pdo, $u, $uid, $day, $patch); $msg = 'Keputusan disimpan.'; $keep = ['d' => (string) ($post['d'] ?? ''), 'branch' => (int) ($post['branch'] ?? 0)];
        }
        elseif ($do === 'geo') {
            $res = FmClock::saveGeoAll($pdo, $u, $pdo->query('SELECT id, name FROM fm_v2_branches WHERE active = 1 ORDER BY name')->fetchAll(), (array) ($post['map'] ?? []), (array) ($post['radius'] ?? []));
            $msg = $res['saved'] > 0 ? 'Lokasi ' . $res['saved'] . ' cawangan disimpan.' : 'Tiada perubahan lokasi.';
        }
        elseif ($do === 'loc') { $res = FmAttPro::saveLoc($pdo, $u, $id, (string) ($post['name'] ?? ''), (string) ($post['map'] ?? ''), (string) ($post['radius'] ?? ''), ctype_digit((string) ($post['branch'] ?? '')) ? (int) $post['branch'] : 0, isset($post['active'])); $msg = 'Lokasi disimpan.'; }
        elseif ($do === 'loc_del') { $res = FmAttPro::deleteLoc($pdo, $u, $id) ? ['ok' => true, 'error' => ''] : ['ok' => false, 'error' => 'Lokasi tidak dijumpai.']; $msg = 'Lokasi dipadam.'; }
        elseif ($do === 'staff_loc') { $res = FmAttPro::saveStaffLoc($pdo, $u, $uid, (string) ($post['mode'] ?? ''), (array) ($post['locs'] ?? [])); $msg = 'Lokasi staf disimpan.'; }
        elseif ($do === 'punch') { $res = FmAttPro::manualPunch($pdo, $u, $uid, $day, (string) ($post['kind'] ?? ''), (string) ($post['time'] ?? ''), (string) ($post['note'] ?? '')); $msg = 'Punch manual disimpan.'; $keep = ['d' => $day, 'branch' => (int) ($post['branch'] ?? 0)]; }
        elseif ($do === 'ot_all') {
            $okN = 0; $res = ['ok' => true, 'error' => ''];
            // Hanya staf yang sepadan dengan penapis nama dan cawangan yang sedang dipaparkan (disemak di pelayan).
            $allowU = array_flip(array_map('intval', array_column(att_lulus_staff($pdo, (string) ($_POST['q'] ?? ''), ctype_digit((string) ($_POST['branch'] ?? '')) ? (int) $_POST['branch'] : 0), 'id')));
            foreach (array_slice(array_filter((array) ($_POST['ot'] ?? []), 'is_string'), 0, 200) as $pair) {
                if (preg_match('/^(\d{1,9})\|(\d{4}-\d{2}-\d{2})$/D', $pair, $mm) !== 1 || !isset($allowU[(int) $mm[1]])) continue;
                $r1 = FmAttPro::saveFlag($pdo, $u, (int) $mm[1], $mm[2], ['ot_status' => 'approved']);
                if ($r1['ok']) $okN++;
            }
            $msg = $okN . ' OT diluluskan.';
        }
        elseif ($do === 'pay') { $res = FmAttPay::save($pdo, $u, $uid, $post); $msg = 'Kadar gaji disimpan.'; $keep = ['m' => (string) ($post['m'] ?? '')]; }
        elseif ($do === 'comm_add') { $res = FmAttPay::addComm($pdo, $u, $uid, (string) ($post['pay_date'] ?? ''), 'comm', $post['amount'] ?? '', $post['basis'] ?? '', (string) ($post['note'] ?? '')); $msg = 'Komisen ditambah.'; $keep = ['d' => (string) ($post['d'] ?? '')]; }
        elseif ($do === 'wk_manual') { $res = FmAttPay::addComm($pdo, $u, $uid, (string) ($post['pay_date'] ?? ''), 'salary', $post['amount'] ?? '', '', (string) ($post['note'] ?? '')); $msg = 'Gaji manual disimpan.'; $keep = ['d' => (string) ($post['d'] ?? '')]; }
        elseif ($do === 'comm_del') { $res = FmAttPay::deleteComm($pdo, $u, $id) ? ['ok' => true, 'error' => ''] : ['ok' => false, 'error' => 'Rekod tidak dijumpai.']; $msg = 'Komisen dipadam.'; $keep = ['d' => (string) ($post['d'] ?? '')]; }
        elseif ($do === 'pr_ded') { $res = FmPayRun::setDeduct($pdo, $u, (string) ($post['key'] ?? ''), (string) ($post['on'] ?? '') === '1'); $msg = 'Suis potongan dikemas kini.'; }
        elseif ($do === 'pr_imb') {
            $pm = FmAttPro::validMonth($post['m'] ?? null); $keep = ['m' => $pm, 'branch' => ctype_digit((string) ($post['branch'] ?? '')) ? (int) $post['branch'] : 0, 'q' => mb_substr(trim(mb_scrub((string) ($post['q'] ?? ''))), 0, 60), 'l' => ($post['l'] ?? '') === '1' ? 1 : 0];
            $res = FmPayRun::saveImbuhan($pdo, $u, $post); $msg = 'Sasaran imbuhan disimpan.';
        }
        elseif (in_array($do, ['pr_comm', 'pr_sah', 'pr_sah_all', 'pr_open', 'pr_sahk', 'pr_sahk_all', 'pr_openk', 'pr_komday'], true)) {
            $pm = FmAttPro::validMonth($post['m'] ?? null); $pb = ctype_digit((string) ($post['branch'] ?? '')) ? (int) $post['branch'] : 0; $pq = mb_substr(trim(mb_scrub((string) ($post['q'] ?? ''))), 0, 60); $pl = ($post['l'] ?? '') === '1' ? 1 : 0;
            $keep = ['m' => $pm, 'branch' => $pb, 'q' => $pq, 'l' => $pl];
            if ($do === 'pr_comm') {
                $res = FmPayRun::saveComm($pdo, $u, $uid, $pm, (string) ($post['amount'] ?? '')); $msg = 'Komisen disimpan.';
                if ($res['ok'] && is_string($post['rate'] ?? null) && $post['rate'] !== '') { $res = FmPayRun::saveBase($pdo, $u, $uid, $pm, $post['rate']); $msg = 'Komisen dan gaji pokok disimpan.'; }
                if ($res['ok'] && array_key_exists('imb_t', $post)) { $res = FmPayRun::saveImbuhanStaff($pdo, $u, $uid, (string) $post['imb_t'], (string) ($post['imb_rm'] ?? ''), $post); $msg = 'Maklumat gaji staf disimpan.'; }
            }
            elseif ($do === 'pr_open') { $res = FmPayRun::reopen($pdo, $u, $uid, $pm); $msg = 'Gaji dibuka semula.'; }
            elseif ($do === 'pr_openk') { $res = FmPayRun::reopenKom($pdo, $u, $uid, $pm); $msg = 'Komisen dibuka semula.'; }
            elseif ($do === 'pr_komday') { $res = FmPayRun::saveKomDay($pdo, $u, (string) ($post['komday'] ?? '')); $msg = 'Tarikh bayar komisen disimpan.'; }
            elseif ($do === 'pr_sahk' || $do === 'pr_sahk_all') {
                $cf = FmPayRun::confirmKom($pdo, $u, $pm, FmPayRun::rows($pdo, $pm, $pb, $pq, $pl === 1), $do === 'pr_sahk' ? [$uid] : []);
                $res = ['ok' => $cf['ok'], 'error' => $cf['error']]; $msg = $cf['n'] . ' komisen disahkan.' . ($cf['skip'] > 0 ? ' ' . $cf['skip'] . ' dilangkau (tiada komisen).' : '');
                if ($cf['ok'] && $cf['n'] === 0 && $cf['skip'] === 0) $msg = 'Tiada komisen untuk disahkan. Sahkan gaji dahulu.';
            }
            else {
                $cf = FmPayRun::confirm($pdo, $u, $pm, FmPayRun::rows($pdo, $pm, $pb, $pq, $pl === 1), $do === 'pr_sah' ? [$uid] : []);
                $res = ['ok' => $cf['ok'], 'error' => $cf['error']]; $msg = $cf['n'] . ' gaji disahkan.' . ($cf['skip'] > 0 ? ' ' . $cf['skip'] . ' dilangkau (tiada kadar gaji atau ada hari tiada Check Out).' : '');
                if ($cf['ok'] && $cf['n'] === 0 && $cf['skip'] === 0) $msg = 'Tiada gaji untuk disahkan.';
            }
        }
        elseif ($do === 'kpi') { $res = FmAttPro::saveKpi($pdo, $u, $post); $msg = 'Penanda aras KPI disimpan.'; $keep = ['m' => (string) ($post['m'] ?? '')]; }
        elseif ($do === 'req') { $res = FmAttPro::decideRequest($pdo, $u, $id, (string) ($post['decision'] ?? '') === 'approve', (string) ($post['note'] ?? '')); $msg = 'Tuntutan diputuskan.'; }
        if ($t === 'harian') foreach (['st', 'q'] as $k) if (is_string($post[$k] ?? null)) $keep[$k] = $post[$k];
        if ($res['ok']) { $_SESSION['att_notice'] = $msg; att_back($t, $t === 'tetapan' && is_string($post['s'] ?? null) ? ['s' => $post['s']] : $keep); }
        $err = $res['error'];
        http_response_code(422);
    }
    $branches = $pdo->query('SELECT id, name FROM fm_v2_branches WHERE name <> \'Stor Utama\' ORDER BY name')->fetchAll();
    $pending = FmAttPro::pendingCount($pdo);
    $isOwnerU = ($u['role'] ?? '') === 'owner';
    $tabs = $isOwnerU ? FmAttPages::tabs(FmAttPages::OWNER_TABS, $t === 'slip' ? 'senarai' : $t, $pending, '<a class="fm-chip" href="staff.php?view=attendance">Kedatangan</a>')
        : FmAttPages::tabs(FmAttPages::hrBar($u), $t, $pending, ($u['role'] ?? '') === 'admin' && fm_menu_user_allows($u, 'g3') ? '<a class="fm-chip" href="staff.php?view=attendance">Kedatangan</a><a class="fm-chip" href="attendance.php">Kedatangan saya</a>' : '<a class="fm-chip" href="attendance.php">Kedatangan saya</a>');
    $fs = is_string($_GET['st'] ?? $post['st'] ?? null) ? (string) ($_GET['st'] ?? $post['st']) : '';
    $fq = is_string($_GET['q'] ?? $post['q'] ?? null) ? mb_substr(trim(mb_scrub((string) ($_GET['q'] ?? $post['q']))), 0, 60) : '';
    if ($t === 'papan') {
        $b = is_string($_GET['branch'] ?? null) && ctype_digit($_GET['branch']) ? (int) $_GET['branch'] : 0;
        $today = date('Y-m-d');
        $body = FmAttPages::papan(FmAttPro::board($pdo, $today, $b), $today, $pending, FmAttPro::holidays($pdo, $today, FmAttPro::nextDay($today))[$today] ?? [], $branches, $b, $fs, $fq);
    } elseif ($t === 'jadual') {
        $jw = FmAttPro::weekStart($_GET['w'] ?? $_POST['w'] ?? null);
        $jb = is_string($_GET['branch'] ?? null) && ctype_digit($_GET['branch']) ? (int) $_GET['branch'] : 0; $ja = ($_GET['all'] ?? '') === '1' ? 1 : 0;
        $jst = att_jadual_staff($pdo, $jb, $ja);
        $body = FmAttPages::jadual($jst, FmAttPro::staffFirst($pdo, $jst), FmAttPro::context($pdo, $jw, date('Y-m-d', strtotime($jw . ' +7 day'))), FmAttPro::shifts($pdo), $jw, $jb, $ja, $branches, $notice, $err);
    } elseif ($t === 'kalendar') {
        $m = FmAttPro::validMonth($_GET['m'] ?? null);
        [$from, $to] = FmAttPro::monthRange($m);
        $stf = FmAttPro::staff($pdo);
        $adv = ['months' => [], 'rows' => []];
        for ($i = 0; $i < 6; $i++) $adv['months'][] = date('Y-m', strtotime($m . '-01 +' . $i . ' month'));
        foreach ($stf as $s) {
            $v = array_map(static fn (string $mm): float => (float) array_sum(array_column(FmAttPay::advances($pdo, (int) $s['id'], $mm), 'amt')), $adv['months']);
            if (array_sum($v) > 0) $adv['rows'][] = ['name' => (string) $s['name'], 'v' => $v];
        }
        $body = FmAttPages::kalendar($stf, FmAttPro::context($pdo, $from, $to), FmAttPro::events($pdo, $from, $to), $m, $notice, $adv);
    } elseif ($t === 'gaji') {
        $m = FmAttPro::validMonth($_GET['m'] ?? $_POST['m'] ?? null);
        if ($method === 'GET' && isset($_GET['csv'])) {
            $cs = static fn (string $v): string => '"' . str_replace('"', '""', preg_match('/^[=+\-@\t\r]/', $v) === 1 ? "'" . $v : $v) . '"';
            header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="gaji-' . $m . '.csv"'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store');
            echo "\xEF\xBB\xBFStaf,Cawangan,Jenis,Hadir,Asas,OT,Elaun,Komisen,Potongan lewat,Potongan tidak hadir,Potongan cuti tanpa gaji,Potongan advance,Bersih\n";
            foreach (FmAttPay::month($pdo, $m) as $r) {
                $c = $r['c'];
                echo implode(',', [$cs((string) $r['s']['name']), $cs((string) ($r['s']['branch_name'] ?? '')), $cs((string) $c['type']), $c['presentDays'], number_format($c['base'] + $c['leavePay'] + $c['holidayPay'], 2, '.', ''), number_format($c['otPay'], 2, '.', ''), number_format($c['allowance'], 2, '.', ''), number_format($c['comm'], 2, '.', ''), number_format($c['lateDeduct'], 2, '.', ''), number_format($c['absentDeduct'], 2, '.', ''), number_format($c['unpaidDeduct'], 2, '.', ''), number_format($c['advDeduct'], 2, '.', ''), number_format($c['net'], 2, '.', '')]) . "\n";
            }
            exit;
        }
        FmAttPages::$steps = FmAttPay::steps($pdo);
        $body = FmAttPages::gaji(FmAttPay::month($pdo, $m), $m, $notice, $err);
    } elseif ($t === 'senarai') {
        $m = FmAttPro::validMonth($_GET['m'] ?? $_POST['m'] ?? null);
        $g = static fn (string $k): string => is_string($_GET[$k] ?? null) ? mb_substr(trim(mb_scrub($_GET[$k])), 0, 60) : '';
        $sf = ['branch' => ctype_digit($g('branch')) ? (int) $g('branch') : 0, 'q' => $g('q'), 'l' => $g('l') === '1' ? 1 : 0];
        $srows = FmPayRun::rows($pdo, $m, $sf['branch'], $sf['q'], $sf['l'] === 1);
        FmAttPages::$steps = FmAttPay::steps($pdo); FmAttPages::$imbRules = FmPayRun::imbuhanRules($pdo); FmAttPages::$komDay = FmPayRun::komDay($pdo);
        FmAttPages::$leaveUnset = FmAttPro::leaveUnset($pdo, (int) substr($m, 0, 4));
        $body = FmAttPages::senarai($srows, $m, $sf, FmPayRun::deductOn($pdo), $branches, $notice, $err, FmAttPro::staffFirst($pdo, array_column($srows, 's')));
    } elseif ($t === 'slip') {
        $m = FmAttPro::validMonth($_GET['m'] ?? null);
        $uq = ctype_digit((string) ($_GET['uid'] ?? '')) ? (int) $_GET['uid'] : 0;
        $sn = FmPayRun::snaps($pdo, $m)[$uq] ?? null; $who = $uq > 0 ? (FmAttPro::staff($pdo, 0, $uq)[0] ?? null) : null;
        $ks = ($_GET['k'] ?? '') === '1' ? (FmPayRun::komSnaps($pdo, $m)[$uq] ?? null) : null;
        if (($_GET['k'] ?? '') === '1' && $who !== null && $ks !== null && $sn !== null) $body = FmAttPages::slipKom($sn ?? [], $ks, $who, $m, FmPayRun::komDay($pdo), '', 'Senarai gaji', FmPayRun::identity($pdo, $uq));
        else {
            if ($sn === null || $who === null) { $_SESSION['att_notice'] = 'Slip hanya ada selepas gaji disahkan (Sah).'; att_back('senarai', ['m' => $m]); }
            $body = FmAttPages::slip($sn, $who, $m, '', 'Senarai gaji', FmPayRun::identity($pdo, $uq));
        }
    } elseif ($t === 'mingguan') {
        $wk = FmAttPro::validDay($_GET['d'] ?? $_POST['d'] ?? null) ?? FmAttPay::nextPayday(4);
        $body = FmAttPages::mingguan(FmAttPay::week($pdo, $wk), $wk, $notice, $err);
    } elseif ($t === 'jejak') {
        $day = date('Y-m-d');
        $uq = ctype_digit((string) ($_GET['u'] ?? '')) ? (int) $_GET['u'] : 0;
        $dq = FmAttPro::validDay($_GET['d'] ?? null) ?? $day;
        $who = $uq > 0 ? (FmAttPro::staff($pdo, 0, $uq)[0] ?? null) : null;
        $body = FmAttPages::jejak(FmAttPro::liveTrack($pdo, $day), $who === null ? [] : FmAttPro::pingHistory($pdo, $uq, $dq), $who, $dq, FmAttPro::settings($pdo), att_map_locs($pdo));
    } elseif ($t === 'grafik') {
        $m = FmAttPro::validMonth($_GET['m'] ?? $_POST['m'] ?? null);
        $rep = FmAttPro::monthReport($pdo, $m);
        $body = FmAttPages::grafik($rep['rows'], $rep['trend'], $rep['t'], $m, $notice, $err, FmAttPro::staffFirst($pdo, array_column($rep['rows'], 's')));
    } elseif ($t === 'harian') {
        $d = FmAttPro::validDay($_GET['d'] ?? $_POST['d'] ?? null);
        if ($d === null || $d > date('Y-m-d')) $d = date('Y-m-d');
        $b = ctype_digit((string) ($_GET['branch'] ?? $_POST['branch'] ?? '')) ? (int) ($_GET['branch'] ?? $_POST['branch']) : 0;
        $next = FmAttPro::nextDay($d);
        $body = FmAttPages::harian(FmAttPro::staff($pdo, $b), FmAttPro::context($pdo, $d, $next), FmAttPro::events($pdo, $d, $next), $d, $b, $branches, $notice, $err, FmAttPay::profiles($pdo), $fs, $fq);
    } elseif ($t === 'lulus') {
        $from = date('Y-m-d', strtotime('-31 days')); $next = FmAttPro::nextDay(date('Y-m-d'));
        $ctx = FmAttPro::context($pdo, $from, $next);
        $ev = FmAttPro::events($pdo, $from, $next);
        $pend = []; $iss = ['late' => [], 'rec' => []];
        $staff = FmAttPro::staff($pdo); $short = FmAttPro::staffFirst($pdo, $staff);
        $lq = trim((string) ($_GET['q'] ?? '')); $lb = ctype_digit((string) ($_GET['branch'] ?? '')) ? (int) $_GET['branch'] : 0;
        $fu = array_flip(array_map('intval', array_column(att_lulus_staff($pdo, $lq, $lb), 'id'))); $otAll = 0;
        foreach ($staff as $s) foreach (FmAttPro::computeDays($ctx, $ev, (int) $s['id'], $from, $next) as $d) {
            $nm = (string) $s['name']; $uid = (int) $s['id'];
            if ($d['otStatus'] === 'pending') $otAll++;
            if ($d['otStatus'] === 'pending' && isset($fu[$uid])) $pend[] = ['day' => $d['key'], 'uid' => $uid, 'name' => $nm, 'kind' => $d['otKind'], 'ot' => $d['ot'], 'span' => ($d['firstIn'] !== null ? date('h:i A', strtotime((string) $d['firstIn']['at_time'])) : '-') . ' – ' . ($d['lastOut'] !== null ? date('h:i A', strtotime((string) $d['lastOut']['at_time'])) : '-')];
            if ($d['lateRaw'] > 0 && !$d['lateExcused']) $iss['late'][] = ['day' => $d['key'], 'uid' => $uid, 'name' => $nm, 'short' => $short[$uid], 'late' => $d['lateRaw'], 'in' => $d['firstIn'] !== null ? date('h:i A', strtotime((string) $d['firstIn']['at_time'])) : '-', 'sched' => 'syif ' . FmAttPro::schedText($d['sched'])];
            if (!$d['future'] && $d['workday'] && !$d['present'] && $d['leave'] === null) $iss['rec'][] = ['day' => $d['key'], 'uid' => $uid, 'name' => $nm, 'short' => $short[$uid], 'issue' => 'Tidak hadir tanpa cuti'];
            elseif ($d['open'] && $d['key'] < date('Y-m-d')) $iss['rec'][] = ['day' => $d['key'], 'uid' => $uid, 'name' => $nm, 'short' => $short[$uid], 'issue' => 'Tiada punch balik'];
        }
        FmNotify::storeOt($pdo, $u, $otAll);
        foreach (['late', 'rec'] as $k) usort($iss[$k], static fn (array $a, array $b): int => strcmp($b['day'], $a['day']));
        usort($pend, static fn (array $a, array $b): int => strcmp($b['day'], $a['day']));
        $body = FmAttPages::lulus(FmAttPro::requests($pdo, '', 0, 100), $pend, $notice, $err, $iss, ['q' => $lq, 'branch' => $lb, 'total' => $otAll, 'branches' => $pdo->query('SELECT id, name FROM fm_v2_branches WHERE name <> \'Stor Utama\' ORDER BY name')->fetchAll()]);
    } else {
        $from = date('Y-m-01'); $to = date('Y-m-d', strtotime($from . ' +1 year'));
        $geos = [];
        foreach ($pdo->query('SELECT id, name FROM fm_v2_branches WHERE active = 1 ORDER BY name')->fetchAll() as $b) $geos[] = ['id' => (int) $b['id'], 'name' => (string) $b['name'], 'geo' => FmClock::geo($pdo, (int) $b['id'])];
        $body = FmAttPages::tetapan(FmAttPro::settings($pdo), FmAttPro::shifts($pdo), FmAttPro::staff($pdo), FmAttPro::staffSched($pdo), FmAttPro::holidays($pdo, date('Y-01-01'), $to), $notice, $err, FmAttPro::locs($pdo), FmAttPro::staffLocs($pdo), $branches, att_map_locs($pdo), is_string($_GET['s'] ?? $_POST['s'] ?? null) ? (string) ($_GET['s'] ?? $_POST['s']) : 'waktu', $geos, $err !== '' && ($post['do'] ?? '') === 'geo' ? $post : [], FmAttPro::cycle($pdo), FmAttPro::shiftKinds($pdo), FmAttPro::holidayStates($pdo), FmAttPro::branchStates($pdo));
    }
    ck_page($u, $tabs . $body, 'staff_attendance', 'Kehadiran');
}
function att_staff(PDO $pdo, array $u, string $t, string $method): never {
    if (!in_array($u['role'] ?? '', ['staff', 'admin'], true) || fm_is_counter($u)) fail_page(403);
    if ($t === 'ea') att_ea($pdo, $u, $method);
    $err = '';
    $notice = (string) ($_SESSION['att_notice'] ?? ''); unset($_SESSION['att_notice']);
    $in = [];
    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        if ((string) ($_POST['do'] ?? '') !== 'req_new') fail_page(403);
        $in = array_map(static fn ($v) => is_string($v) ? $v : '', $_POST);
        $res = FmAttPro::createRequest($pdo, $u, (string) ($in['kind'] ?? ''), (string) ($in['day'] ?? ''), (string) ($in['time'] ?? ''), (string) ($in['reason'] ?? ''));
        if ($res['ok']) { $_SESSION['att_notice'] = 'Tuntutan dihantar. Menunggu kelulusan owner.'; att_back('tuntut'); }
        $err = $res['error'];
        http_response_code(422);
    }
    $uid = (int) $u['id'];
    if ($t === 'slip') {
        $m = is_string($_GET['m'] ?? null) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D', $_GET['m']) === 1 ? $_GET['m'] : '';
        $sn = $m !== '' ? (FmPayRun::snaps($pdo, $m)[$uid] ?? null) : null;
        $who = FmAttPro::staff($pdo, 0, $uid)[0] ?? ['name' => (string) ($u['username'] ?? ''), 'branch_name' => ''];
        $ksn = $m !== '' && ($_GET['k'] ?? '') === '1' ? (FmPayRun::komSnaps($pdo, $m)[$uid] ?? null) : null;
        if ($ksn !== null && $sn !== null) $body = FmAttPages::slipKom($sn, $ksn, $who, $m, FmPayRun::komDay($pdo), 'attendance.php?t=slip', 'Slip saya', FmPayRun::identity($pdo, $uid));
        elseif ($m !== '' && $sn !== null && ($_GET['k'] ?? '') !== '1') $body = FmAttPages::slip($sn, $who, $m, 'attendance.php?t=slip', 'Slip saya', FmPayRun::identity($pdo, $uid));
        else {
            $items = [];
            for ($i = 0; $i < 12; $i++) {
                $mm = date('Y-m', strtotime(date('Y-m-01') . ' -' . $i . ' month')); $sx = FmPayRun::snaps($pdo, $mm)[$uid] ?? null; $kx = FmPayRun::komSnaps($pdo, $mm)[$uid] ?? null;
                if ($sx !== null) $items[] = ['m' => $mm, 'n' => (int) ($sx['n'] ?? 0) / 100, 'sp' => !empty($sx['sp']), 'kn' => !empty($sx['sp']) && $kx !== null ? ((int) ($kx['c'] ?? 0) + (int) ($kx['o'] ?? 0) + (int) ($kx['a'] ?? 0)) / 100 : null];
            }
            $body = FmAttPages::slipList($items);
        }
    } elseif ($t === 'rekod') {
        $m = FmAttPro::validMonth($_GET['m'] ?? null);
        [$from, $to] = FmAttPro::monthRange($m);
        $days = FmAttPro::computeDays(FmAttPro::context($pdo, $from, $to), FmAttPro::events($pdo, $from, $to, $uid), $uid, $from, $to);
        $ctxS = FmAttPro::context($pdo, $from, $to);
        $body = FmAttPages::rekod($days, FmAttPro::summarize($days), $m, $notice, $err) . FmAttPages::kpiSection(FmAttPro::kpiMonths($pdo, $uid, $m), FmAttPro::kpiTargets($ctxS['settings']));
    } else {
        $body = FmAttPages::tuntut(FmAttPro::requests($pdo, '', $uid, 50), $notice, $err, $in);
    }
    ck_page($u, FmAttPages::tabs(FmAttPages::staffTabs($u), $t) . $body, 'attendance', 'Kedatangan saya');
}

try {
    $pdo = db();
    $u = current_user($pdo);
    if (!$u) redirect('index.php');
    $owner = ($u['role'] ?? '') === 'owner' && (int) ($u['active'] ?? 0) === 1;
    if ($owner && isset($_GET['photo'])) {
        $q = $pdo->prepare('SELECT photo FROM fm_v2_attendance_events WHERE id = ?');
        $q->execute([is_string($_GET['photo']) && ctype_digit($_GET['photo']) ? (int) $_GET['photo'] : 0]);
        $f = FmClock::photoPath((string) ($q->fetchColumn() ?: ''));
        if ($f === null) { http_response_code(404); exit; }
        header('Content-Type: ' . $f['mime']); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=3600'); header('Content-Length: ' . filesize($f['path']));
        readfile($f['path']);
        exit;
    }
    $tab = is_string($_GET['t'] ?? $_POST['t'] ?? null) ? (string) ($_GET['t'] ?? $_POST['t']) : '';
    if ($owner) {
        if ($tab === 'laporan' && $method === 'GET') att_reports($pdo, $u);
        if ($tab === 'bulanan') att_month($pdo, $u, $method);
        if (!isset(FmAttPages::OWNER_TABS[$tab]) && $tab !== 'slip') redirect('staff.php?view=attendance');
        att_owner($pdo, $u, $tab, $method);
    }
    if (FmAttPro::isHr($u) && (isset(FmAttPages::HR_TABS[$tab]) || FmAttPages::granted($u, $tab))) att_owner($pdo, $u, $tab, $method);
    if (!in_array($u['role'] ?? '', ['staff', 'admin'], true) || fm_is_counter($u)) fail_page(403);
    if ($method === 'POST' && isset($_POST['ping'])) {
        header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
        if (!in_array($u['role'] ?? '', ['staff', 'admin'], true) || fm_is_counter($u) || !csrf_ok($_POST['csrf'] ?? null)) { http_response_code(403); echo '{"tracking":false}'; exit; }
        echo json_encode(FmAttPro::ping($pdo, $u, $_POST['lat'] ?? null, $_POST['lng'] ?? null, $_POST['acc'] ?? null));
        exit;
    }
    $err = '';
    if (isset(FmAttPages::STAFF_TABS[$tab]) && $tab !== 'punch') att_staff($pdo, $u, $tab, $method);
    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        $res = FmClock::record($pdo, $u, array_map(static fn ($v) => is_string($v) ? $v : '', $_POST));
        if ($res['ok']) { $_SESSION['clock_notice'] = ['kind' => (string) $_POST['kind'], 'time' => date('H:i')]; redirect('attendance.php'); }
        $err = $res['error'];
        http_response_code(422);
    }
    $notice = is_array($_SESSION['clock_notice'] ?? null) ? $_SESSION['clock_notice'] : null;
    unset($_SESSION['clock_notice']);
    $today = date('Y-m-d');
    $ev = FmClock::day($pdo, (int) $u['id'], $today);
    $st = FmClock::state($ev);
    $branch = (int) ($u['branch_id'] ?? 0);
    $geo = $branch > 0 ? FmClock::geo($pdo, $branch) : null;
    $bn = $pdo->prepare('SELECT name FROM fm_v2_branches WHERE id = ?');
    $bn->execute([$branch]);
    $bname = (string) ($bn->fetchColumn() ?: '-');
    $nq = $pdo->prepare('SELECT full_name FROM fm_v2_staff_profiles WHERE user_id = ?');
    $nq->execute([(int) $u['id']]);
    $u['full_name'] = (string) ($nq->fetchColumn() ?: '');
    $days = ['Ahad', 'Isnin', 'Selasa', 'Rabu', 'Khamis', 'Jumaat', 'Sabtu'];
    $btn = static function (string $kind, string $cls) use ($st, $geo): string {
        $on = $geo !== null && in_array($kind, $st['allowed'], true);
        return '<button type="button" class="fm-clock-btn ' . $cls . '" data-fm-clock-act="' . $kind . '"' . (in_array($kind, FmClock::PHOTO_KINDS, true) ? ' data-photo="1"' : '') . ($on ? '' : ' disabled') . '>' . fe(FmClock::KINDS[$kind]) . '</button>';
    };
    $h = FmAttPages::tabs(FmAttPages::staffTabs($u), 'punch') . '<div class="row"><h2>Kedatangan saya</h2></div>';
    if ($notice !== null && isset(FmClock::KINDS[(string) $notice['kind']])) {
        $remind = [
            'in' => 'Peringatan: jangan lupa tekan Check Out bila habis kerja, dan Rest In / Rest Out semasa rehat (minimum ' . FmClock::REST_FREE_MIN . ' minit, lebihan tidak dibayar).',
            'out' => 'Terima kasih atas kerja hari ini. Selamat pulang.',
            'restin' => 'Peringatan: rehat minimum ' . FmClock::REST_FREE_MIN . ' minit, lebihan dikira tidak dibayar. Jangan lupa tekan Rest Out bila kembali.',
            'restout' => 'Selamat kembali bekerja.',
        ][(string) $notice['kind']];
        $h .= '<dialog class="fm-modal fm-rc-modal fm-clock-done" id="fm-clock-done" data-fm-showopen aria-label="' . fe(FmClock::KINDS[(string) $notice['kind']]) . ' berjaya"><div class="fm-thead"><h3>' . fe(FmClock::KINDS[(string) $notice['kind']]) . ' berjaya</h3></div><p class="fm-clock-done-time">' . fe((string) $notice['time']) . '</p><p>' . fe($remind) . '</p><div class="fm-btn-row"><button type="button" class="fm-clock-btn fm-clock-in" data-fm-close>OK</button></div></dialog>';
    }
    if ($err !== '') $h .= '<p class="error" role="alert">' . fe($err) . '</p>';
    $h .= '<section class="panel fm-card" data-fm-clock data-radius="' . ($geo['radius'] ?? 0) . '">'
        . '<h3>' . fe($days[(int) date('w')] . ', ' . date('d/m/Y')) . ' · <span data-fm-clock-time>' . date('H:i') . '</span></h3><p class="muted small">' . fe($u['full_name'] !== '' ? $u['full_name'] : (string) $u['username']) . ' · ' . fe($bname) . '</p>'
        . ($geo === null ? '<p class="error" role="alert">Lokasi cawangan belum ditetapkan. Minta owner isi dalam Kehadiran &rarr; Tetapan &rarr; Lokasi tag (GPS).</p>' : '')
        . '<div class="fm-clock-cam"><video data-fm-clock-video autoplay playsinline muted></video><canvas data-fm-clock-canvas hidden></canvas><img data-fm-clock-shot alt="Gambar selfie" hidden></div>'
        . '<p class="muted small" data-fm-clock-cam-msg>Kamera belum dihidupkan.</p>'
        . '<p class="fm-clock-loc" data-fm-clock-loc>Lokasi: belum diperoleh.</p>'
        . ($st['open'] ? '<p class="fm-clock-note">' . ($st['rest'] ? 'Anda sedang berehat.' : 'Anda sudah Check In. Sila Check Out sebelum Check In semula.') . '</p>' : '')
        . '<form method="post" action="attendance.php" data-fm-clock-form><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="kind"><input type="hidden" name="lat"><input type="hidden" name="lng"><input type="hidden" name="acc"><input type="hidden" name="photo"></form>'
        . '<div class="fm-clock-btns">' . $btn('in', 'fm-clock-in') . $btn('out', 'fm-clock-out')
        . '<button type="button" class="fm-clock-btn ghost" data-fm-clock-snap>Ambil gambar</button><button type="button" class="fm-clock-btn ghost" data-fm-clock-gps>Muat semula lokasi</button></div>'
        . '<h3>Rehat (Rest In / Rest Out)</h3><p class="muted small">Polisi: minimum ' . FmClock::REST_FREE_MIN . ' minit; lebihan dikira tidak dibayar.</p>';
    $rests = FmClock::rests($ev);
    foreach ($rests as $r) $h .= '<p class="small">Rehat ' . ck_time($r['from']) . ($r['to'] ? ' - ' . ck_time($r['to']) . ' (' . $r['min'] . ' minit' . ($r['min'] > FmClock::REST_FREE_MIN ? ', lebihan ' . ($r['min'] - FmClock::REST_FREE_MIN) . ' minit tidak dibayar' : '') . ')' : ' sedang berjalan') . '</p>';
    if (!$rests) $h .= '<p class="muted small">Rehat belum bermula.</p>';
    $h .= '<div class="fm-clock-btns">' . $btn('restin', 'ghost') . $btn('restout', 'ghost') . '</div></section>';
    $h .= '<section class="panel fm-card"><div class="row"><h3>Rekod hari ini</h3><a class="btn ghost" href="attendance.php">Muat semula</a></div>';
    if (!$ev) $h .= '<p class="muted">Belum ada rekod hari ini.</p>';
    else {
        $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Masa</th><th>Jenis</th><th>Jarak</th></tr></thead><tbody>';
        foreach ($ev as $e) $h .= '<tr><td>' . ck_time((string) $e['at_time']) . '</td><td>' . fe(FmClock::KINDS[$e['kind']] ?? $e['kind']) . '</td><td>' . (int) $e['distance_m'] . 'm</td></tr>';
        $h .= '</tbody></table></div>';
    }
    ck_page($u, $h . '</section>');
} catch (Throwable $ex) {
    error_log('Fix Mobile attendance clock unavailable: ' . $ex::class);
    fail_page(503);
}
