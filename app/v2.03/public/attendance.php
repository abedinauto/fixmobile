<?php
declare(strict_types=1);
// V2.185 Kedatangan saya: Check In / Check Out + Rest In / Rest Out dengan selfie dan GPS. Owner: lihat gambar.
require dirname(__DIR__) . '/private/staff.php';
require_once dirname(__DIR__) . '/private/repair-pages.php';
date_default_timezone_set('Asia/Kuala_Lumpur');
web_start();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) { http_response_code(405); exit; }

function ck_page(array $u, string $body): never {
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Kedatangan saya | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.185.3-popup"><script src="fm.js?v=2.185-kedatangan" defer></script></head><body>
<?php fm_shell_start($u, 'attendance', 'Kedatangan saya'); ?><div class="fm-repair fm-inv fm-clock"><?=$body?></div><?php fm_shell_end(); ?></body></html><?php
    exit;
}
function ck_time(string $t): string { return date('H:i', strtotime($t)); }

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
    if ($owner) redirect('staff.php?view=attendance');
    if (!in_array($u['role'] ?? '', ['staff', 'admin'], true) || fm_is_counter($u)) fail_page(403);
    $err = '';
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
    $h = '<div class="row"><h2>Kedatangan saya</h2></div>';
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
        . ($geo === null ? '<p class="error" role="alert">Lokasi cawangan belum ditetapkan. Minta owner isi dalam Tetapan &rarr; Syarikat &amp; Cawangan.</p>' : '')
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
