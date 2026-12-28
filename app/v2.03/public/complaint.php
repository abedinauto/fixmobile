<?php
declare(strict_types=1);
// V2.70 Aduan staf: staf/admin hantar aduan sendiri; HANYA owner nampak semua aduan dan nama pengadu.
require dirname(__DIR__) . '/private/staff.php';
require_once dirname(__DIR__) . '/private/repair-pages.php';
date_default_timezone_set('Asia/Kuala_Lumpur');
web_start();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) { http_response_code(405); exit; }

function cp_str(array $src, string $k, int $max = 60): string { return is_string($src[$k] ?? null) ? mb_substr(trim($src[$k]), 0, $max) : ''; }
function cp_err(array $e, string $k): string { return isset($e[$k]) ? '<span class="error">' . fe($e[$k]) . '</span>' : ''; }
function cp_pill(string $st): string { return '<span class="fm-pill fm-st fm-st-' . fe(FmComplaints::PILL[$st] ?? 'cancelled') . '">' . fe(FmComplaints::STATUSES[$st] ?? $st) . '</span>'; }
function cp_page(array $u, string $title, string $body, string $active = 'complaint'): never {
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><title><?=e($title)?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.303-waktu-pejabat-jadual"><script src="fm.js?v=2.303-waktu-pejabat-jadual" defer></script></head><body>
<?php fm_shell_start($u, $active, ($active === 'complaint' ? 'Aduan staf / ' . $title : $title)); ?><div class="fm-repair fm-inv fm-adv fm-complaint"><?=$body?></div><?php fm_shell_end(); ?></body></html><?php
    exit;
}
function cp_form(array $old = [], array $errors = []): string {
    $v = $old + ['subject' => '', 'message' => ''];
    $now = new DateTimeImmutable('now');
    return '<form class="panel fm-card" method="post" action="complaint.php" enctype="multipart/form-data"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="do" value="submit">'
        . '<h3>Aduan baru</h3>' . ($errors ? '<p class="error" role="alert">Sila betulkan ralat di bawah.</p>' : '')
        . '<div class="fm-adv-auto"><div><span class="muted small">Tarikh</span><strong>' . $now->format('d/m/Y') . '</strong></div><div><span class="muted small">Masa</span><strong>' . $now->format('H:i') . '</strong></div></div>'
        . '<label>Subjek<input name="subject" maxlength="120" required value="' . fe((string) $v['subject']) . '">' . cp_err($errors, 'subject') . '</label>'
        . '<label>Butiran aduan<textarea name="message" rows="5" maxlength="3000" required>' . fe((string) $v['message']) . '</textarea>' . cp_err($errors, 'message') . '</label>'
        . '<label>&#128206; Lampiran (pilihan)<input type="file" name="attachment" accept=".jpg,.jpeg,.png,.gif,.pdf,image/*,application/pdf">' . cp_err($errors, 'attachment') . '<span class="muted small">JPG, GIF, PNG atau PDF, maks 6 MB.</span></label>'
        . '<button type="submit" class="fm-big-btn">Hantar aduan</button></form>';
}
function cp_mine(array $rows): string {
    $h = '<section class="panel fm-card"><h3>Aduan terdahulu</h3>';
    if (!$rows) return $h . '<p class="muted">Belum ada aduan.</p></section>';
    $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Tarikh</th><th>Subjek</th><th>Status</th></tr></thead><tbody>';
    foreach ($rows as $r) $h .= '<tr class="fm-st-row"><td>' . fe(date('d/m/Y', strtotime((string) $r['created_at']))) . '</td><td><a class="fm-tno" href="complaint.php?id=' . (int) $r['id'] . '">' . fe($r['subject']) . '</a></td><td>' . cp_pill((string) $r['status']) . '</td></tr>';
    return $h . '</tbody></table></div></section>';
}
function cp_policy(array $u, string $kind, array $pol, string $msg, string $error = '', ?string $draft = null): string {
    $title = FmPolicies::KINDS[$kind];
    $at = $pol['at'] !== null ? date('d/m/Y H:i', (int) strtotime($pol['at'])) : '';
    $h = $msg . '<div class="fm-thead"><h2>' . fe($title) . '</h2></div><div class="fm-pol-grid' . (FmPolicies::canEdit($u) ? ' fm-pol-edit' : '') . '">'
        . '<section class="panel fm-card fm-policy"><p class="muted small">' . ($at !== '' ? 'Dikemas kini ' . fe($at) : 'Belum ditetapkan') . ' &middot; untuk semua staf</p>'
        . ($pol['text'] !== '' ? '<div class="fm-policy-text">' . fe($pol['text']) . '</div>' : '<p class="muted">Belum ada ' . fe($title) . ' yang ditetapkan oleh owner.</p>') . '</section>';
    if (FmPolicies::canEdit($u)) {
        $h .= '<form class="panel fm-card" method="post" action="complaint.php?view=' . fe($kind) . '"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="do" value="policy"><input type="hidden" name="kind" value="' . fe($kind) . '">'
            . '<h3>Tetapkan ' . fe($title) . '</h3>' . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
            . '<label>Teks (staf akan baca teks ini)<textarea name="text" rows="12" maxlength="' . FmPolicies::MAX . '">' . fe($draft ?? $pol['text']) . '</textarea></label>'
            . '<button type="submit" class="fm-big-btn">Simpan</button></form>';
    }
    return $h . '</div>';
}
function cp_back(string $b): string { return preg_match('/^complaint\.php(\?[A-Za-z0-9=&_%+.\-]*)?$/', $b) ? $b : 'complaint.php'; }
function cp_owner_table(array $rows, string $back = 'complaint.php'): string {
    if (!$rows) return '<section class="panel fm-card"><p class="muted">Tiada aduan.</p></section>';
    $h = '<div class="fm-table-wrap fm-adv-wrap"><table class="fm-list fm-adv-list"><thead><tr><th>No.</th><th>Tarikh</th><th>Pengadu &#128274;</th><th>Cawangan</th><th>Subjek</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>';
    foreach ($rows as $r) $h .= '<tr class="fm-st-row"><td><button type="button" class="fm-cp-no" data-fm-open="cp-' . (int) $r['id'] . '">' . fe(FmComplaints::no($r)) . '</button></td><td>' . fe(date('d/m/Y H:i', strtotime((string) $r['created_at']))) . '</td>'
        . '<td><strong>' . fe($r['full_name']) . '</strong></td><td>' . fe($r['branch_name'] ?? '-') . '</td><td><button type="button" class="fm-rc-btn" data-fm-open="cp-' . (int) $r['id'] . '">' . fe($r['subject']) . '</button>' . ($r['attachment'] ? ' &#128206;' : '') . '</td><td>' . cp_pill((string) $r['status']) . '</td><td><button type="button" class="btn" data-fm-open="cp-' . (int) $r['id'] . '">Tindakan</button></td></tr>';
    $h .= '</tbody></table></div>';
    foreach ($rows as $r) $h .= cp_modal($r, $back);
    return $h;
}
/** Pop-up butiran + tindakan owner di atas senarai (tanpa buka halaman lain). */
function cp_modal(array $r, string $back): string {
    $id = (int) $r['id'];
    $row = fn (string $k, string $v) => '<dt>' . fe($k) . '</dt><dd>' . $v . '</dd>';
    $h = '<dialog class="fm-modal fm-rc-modal fm-cp-modal" id="cp-' . $id . '" aria-label="Aduan ' . fe(FmComplaints::no($r)) . '"><div class="fm-thead"><h3>' . fe(FmComplaints::no($r)) . '</h3>' . cp_pill((string) $r['status']) . '</div>'
        . '<dl>' . $row('Pengadu', '<strong>' . fe($r['full_name']) . '</strong> · ' . fe($r['branch_name'] ?? '-')) . $row('Dihantar', fe(date('d/m/Y H:i', strtotime((string) $r['created_at'])))) . $row('Subjek', fe($r['subject'])) . $row('Butiran', nl2br(fe($r['message'])))
        . ($r['attachment'] ? $row('Lampiran', '<a class="btn ghost" href="complaint.php?file=' . $id . '" target="_blank" rel="noopener">&#128206; Buka lampiran</a>') : '') . '</dl>'
        . '<form method="post" action="complaint.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back" value="' . fe($back) . '">'
        . '<label>Balasan / catatan (pilihan, staf akan nampak)<textarea name="note" rows="3" maxlength="500">' . fe((string) ($r['owner_note'] ?? '')) . '</textarea></label>'
        . '<div class="fm-btn-row"><button type="submit" name="do" value="read" class="ghost">Tandakan Dibaca</button><button type="submit" name="do" value="done">Tandakan Selesai</button><button type="button" class="ghost" data-fm-close>Tutup</button></div></form></dialog>';
    return $h;
}
function cp_detail(array $u, array $r, string $error = ''): string {
    $owner = FmStaffRequests::canDecide($u);
    $row = fn (string $k, string $v) => '<dt>' . fe($k) . '</dt><dd>' . $v . '</dd>';
    $h = '<div class="fm-thead"><h2>' . fe(FmComplaints::no($r)) . '</h2>' . cp_pill((string) $r['status']) . '</div>' . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
        . '<section class="panel fm-card fm-narrow"><dl>' . ($owner ? $row('Pengadu', '<strong>' . fe($r['full_name']) . '</strong> · ' . fe($r['branch_name'] ?? '-')) : '')
        . $row('Dihantar', fe(date('d/m/Y H:i', strtotime((string) $r['created_at'])))) . $row('Subjek', fe($r['subject'])) . $row('Butiran', nl2br(fe($r['message'])));
    if ($r['attachment']) $h .= $row('Lampiran', '<a class="btn ghost" href="complaint.php?file=' . (int) $r['id'] . '" target="_blank" rel="noopener">&#128206; Buka lampiran</a>');
    if ($r['owner_note']) $h .= $row('Balasan owner', nl2br(fe($r['owner_note'])));
    $h .= '</dl></section>';
    if ($owner) {
        $h .= '<form class="panel fm-card fm-narrow" method="post" action="complaint.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="id" value="' . (int) $r['id'] . '"><h3>Tindakan</h3>'
            . '<label>Balasan / catatan (pilihan, staf akan nampak)<textarea name="note" rows="3" maxlength="500">' . fe((string) ($r['owner_note'] ?? '')) . '</textarea></label>'
            . '<div class="fm-btn-row"><button type="submit" name="do" value="read" class="ghost">Tandakan Dibaca</button><button type="submit" name="do" value="done">Tandakan Selesai</button></div></form>';
    }
    return '<p><a class="fm-back" href="complaint.php">&larr; Senarai</a></p>' . $h;
}

try {
    $pdo = db();
    $u = current_user($pdo);
    if (!$u) redirect('index.php');
    $svc = new FmComplaints($pdo);
    $owner = FmStaffRequests::canDecide($u);
    if (!$owner && !FmStaffRequests::canRequest($u)) fail_page(403);
    // V2.150: SOP dan Terma & Syarat dipaparkan melalui halaman sedia ada ini (tiada fail awam baharu).
    $pk = cp_str($_GET, 'view', 4);
    $notice = (string) ($_SESSION['complaint_notice'] ?? '');
    unset($_SESSION['complaint_notice']);

    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        $do = cp_str($_POST, 'do', 8);
        if ($do === 'policy') {
            $kind = cp_str($_POST, 'kind', 4);
            $txt = is_string($_POST['text'] ?? null) ? $_POST['text'] : '';
            $res = FmPolicies::save($pdo, $u, $kind, $txt);
            if (!$res['ok']) {
                if (!isset(FmPolicies::KINDS[$kind])) fail_page(403);
                http_response_code(422);
                cp_page($u, FmPolicies::KINDS[$kind], cp_policy($u, $kind, FmPolicies::get($pdo, $kind), '', $res['error'], $txt), $kind);
            }
            $_SESSION['complaint_notice'] = FmPolicies::KINDS[$kind] . ' disimpan.';
            redirect('complaint.php?view=' . $kind);
        }
        if ($do === 'submit') {
            if (!FmStaffRequests::canRequest($u)) fail_page(403);
            $in = array_map(static fn ($v) => is_string($v) ? $v : '', $_POST);
            $file = $_FILES['attachment'] ?? null;
            $file = is_array($file) && is_int($file['error'] ?? null) && is_string($file['tmp_name'] ?? null) ? $file : null;
            $res = $svc->submit($u, $in, $file);
            if (!$res['ok']) { http_response_code(422); cp_page($u, 'Aduan baru', '<div class="fm-cp-grid">' . cp_form($in, $res['errors']) . cp_mine($svc->list($u)) . '</div>'); }
            $_SESSION['complaint_notice'] = 'Aduan dihantar.';
            redirect('complaint.php');
        }
        $id = ctype_digit(cp_str($_POST, 'id', 12)) ? (int) $_POST['id'] : 0;
        $res = $svc->act($u, $id, $do, cp_str($_POST, 'note', 500));
        if (!$res['ok']) {
            $r = $svc->find($u, $id);
            if ($r === null) { http_response_code(404); cp_page($u, 'Tidak dijumpai', '<p class="muted">Aduan tidak dijumpai.</p>'); }
            http_response_code(422);
            cp_page($u, FmComplaints::no($r), cp_detail($u, $r, (string) $res['error']));
        }
        $_SESSION['complaint_notice'] = $do === 'done' ? 'Aduan ditanda selesai.' : 'Aduan ditanda dibaca.';
        $back = cp_str($_POST, 'back', 300);
        redirect($back !== '' ? cp_back($back) : 'complaint.php?id=' . $id);
    }

    if (isset($_GET['file'])) {
        $f = is_string($_GET['file']) && ctype_digit($_GET['file']) ? $svc->file($u, (int) $_GET['file']) : null;
        if ($f === null) { http_response_code(404); exit; }
        header('Content-Type: ' . $f['mime']);
        header('Content-Length: ' . filesize($f['path']));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline');
        readfile($f['path']);
        exit;
    }
    $msg = $notice !== '' ? '<p class="fm-notice" role="status">' . fe($notice) . '</p>' : '';
    if (isset(FmPolicies::KINDS[$pk])) cp_page($u, FmPolicies::KINDS[$pk], cp_policy($u, $pk, FmPolicies::get($pdo, $pk), $msg), $pk);
    if (isset($_GET['id'])) {
        $r = ctype_digit(cp_str($_GET, 'id', 12)) ? $svc->find($u, (int) $_GET['id']) : null;
        if ($r === null) { http_response_code(404); cp_page($u, 'Tidak dijumpai', '<p class="muted">Aduan tidak dijumpai.</p>'); }
        if ($owner && $r['status'] === 'new') { $svc->act($u, (int) $r['id'], 'read', ''); $r = $svc->find($u, (int) $r['id']) ?? $r; }
        cp_page($u, FmComplaints::no($r), $msg . cp_detail($u, $r));
    }
    if ($owner) {
        $st = cp_str($_GET, 'status', 10);
        $status = isset(FmComplaints::STATUSES[$st]) ? $st : '';
        $search = cp_str($_GET, 'q', 60);
        $s = $svc->stats($u);
        $cards = '<div class="fm-mini-stats fm-inv-stats"><div class="fm-mini fm-st-card fm-st-pending"><span><span class="muted small">Baru</span><strong>' . $s['new'] . '</strong></span></div>'
            . '<div class="fm-mini fm-st-card fm-st-paid"><span><span class="muted small">Dibaca</span><strong>' . $s['read'] . '</strong></span></div>'
            . '<div class="fm-mini fm-st-card fm-st-approved"><span><span class="muted small">Selesai</span><strong>' . $s['done'] . '</strong></span></div>'
            . '<div class="fm-mini"><span><span class="muted small">Jumlah aduan</span><strong>' . $s['total'] . '</strong></span></div></div>';
        $qs = http_build_query(array_filter(['q' => $search, 'status' => $status], fn ($v) => $v !== ''));
        $back = 'complaint.php' . ($qs !== '' ? '?' . $qs : '');
        $so = '<option value="">Semua status</option>';
        foreach (FmComplaints::STATUSES as $k => $label) $so .= '<option value="' . $k . '"' . ($k === $status ? ' selected' : '') . '>' . fe($label) . '</option>';
        $filter = '<form class="filters fm-adv-search" method="get" action="complaint.php" data-fm-auto><input type="search" name="q" placeholder="Cari subjek / nama staf" maxlength="60" value="' . fe($search) . '"><select name="status" aria-label="Status">' . $so . '</select>'
            . ($search !== '' || $status !== '' ? '<a class="btn ghost" href="complaint.php">Reset</a>' : '') . '</form>';
        cp_page($u, 'Senarai aduan', $msg . '<h2>Aduan staf <span class="fm-owner-tag">OWNER SAHAJA</span></h2><p class="muted small">Hanya anda nampak nama pengadu.</p>' . $cards . $filter . cp_owner_table($svc->list($u, $status, 0, $search), $back));
    }
    cp_page($u, 'Aduan saya', $msg . '<h2>Aduan saya</h2><div class="fm-cp-grid">' . cp_form() . cp_mine($svc->list($u)) . '</div>');
} catch (Throwable $ex) {
    error_log('Fix Mobile testing complaints unavailable: ' . $ex::class);
    fail_page(503);
}
