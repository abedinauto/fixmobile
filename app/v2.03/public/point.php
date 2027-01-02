<?php
declare(strict_types=1);
// V2.320 Pelanggan & point (staf): tebusan hadiah di cawangan (sahkan/tolak), carian pelanggan, laporan, tetapan (owner).
require dirname(__DIR__) . '/private/pos.php';
web_start();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) { http_response_code(405); exit; }

function pt_page(array $u, string $title, string $body, string $tab): never {
    $tabs = ['tebusan' => 'Tebusan hadiah', 'hadiah' => 'Hadiah aktif', 'pelanggan' => 'Pelanggan', 'laporan' => 'Laporan point'];
    if (($u['role'] ?? '') === 'owner') $tabs['tetapan'] = 'Tetapan point';
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><title><?=e($title)?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.362-menu-hitam-kuning"></head><body>
<?php fm_shell_start($u, 'customers', 'Pelanggan / ' . $title); ?><div class="fm-repair fm-inv"><nav class="fm-rtabs" aria-label="Pelanggan"><?php foreach ($tabs as $k => $label): ?><a href="point.php?view=<?=e($k)?>"<?=$k === $tab ? ' class="is-on" aria-current="page"' : ''?>><?=e($label)?></a><?php endforeach; ?></nav><?=$body?></div><?php fm_shell_end(); ?><script src="fm.js?v=2.328-point"></script></body></html><?php
    exit;
}
function pt_str(array $src, string $k, int $max = 60): string { return is_string($src[$k] ?? null) ? mb_substr(trim($src[$k]), 0, $max) : ''; }
function pt_id(array $src, string $k): int { $v = pt_str($src, $k, 10); return ctype_digit($v) ? (int) $v : 0; }
function pt_notice(?string $set = null): string {
    if ($set !== null) { $_SESSION['pt_notice'] = $set; return ''; }
    $v = is_string($_SESSION['pt_notice'] ?? null) ? $_SESSION['pt_notice'] : '';
    unset($_SESSION['pt_notice']);
    return $v === '' ? '' : (str_starts_with($v, 'ERR:') ? '<p class="error" role="alert">' . e(substr($v, 4)) . '</p>' : '<p class="fm-notice" role="status">' . e($v) . '</p>');
}

try {
    $pdo = db();
    $u = current_user($pdo);
    if (!$u) redirect('index.php');
    fm_require($u, 'point.manage');
    $pts = new FmPoints($pdo);
    // Kira semula rekod terkini paling kerap sekali setiap 10 minit setiap sesi (bayaran/refund juga mengira serta-merta).
    if (!is_int($_SESSION['pt_sweep'] ?? null) || time() - $_SESSION['pt_sweep'] > 600) {
        $_SESSION['pt_sweep'] = time();
        try { $pts->sweep(45); } catch (Throwable $ex) { error_log('Fix Mobile point sweep gagal: ' . $ex::class); }
    }
    $isOwner = ($u['role'] ?? '') === 'owner';
    $branches = $pts->pickupBranches();

    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        $do = pt_str($_POST, 'do', 20);
        if ($do === 'confirm') {
            $res = $pts->confirm($u, pt_id($_POST, 'id'));
            if ($res['ok']) FmAudit::log($pdo, $u, 'point', 'tebus_sah', 'Tebusan #' . pt_id($_POST, 'id'), 'Hadiah disahkan diambil (point ditolak)');
            pt_notice($res['ok'] ? 'Hadiah disahkan diambil. Point pelanggan dan stok ditolak.' : 'ERR:' . ($res['error'] ?? 'Ralat.'));
            redirect('point.php?view=tebusan');
        }
        if ($do === 'reject') {
            $res = $pts->reject($u, pt_id($_POST, 'id'), pt_str($_POST, 'reason', 200));
            pt_notice($res['ok'] ? 'Tebusan ditolak. Point dilepaskan semula.' : 'ERR:' . ($res['error'] ?? 'Ralat.'));
            redirect('point.php?view=tebusan');
        }
        if ($do === 'adjust') {
            $res = $pts->adjust($u, pt_id($_POST, 'id'), pt_str($_POST, 'points', 9), pt_str($_POST, 'reason', 200));
            if ($res['ok']) FmAudit::log($pdo, $u, 'point', 'laras_point', 'Pelanggan #' . pt_id($_POST, 'id'), 'Laras point ' . pt_str($_POST, 'points', 9) . ': ' . pt_str($_POST, 'reason', 200));
            pt_notice($res['ok'] ? 'Point dilaras.' : 'ERR:' . ($res['error'] ?? 'Ralat.'));
            redirect('point.php?view=pelanggan&id=' . pt_id($_POST, 'id'));
        }
        if ($do === 'activate') {
            if (($u['role'] ?? '') !== 'owner') { http_response_code(403); exit; }
            $res = $pts->activate(pt_id($_POST, 'id'), pt_str($_POST, 'kind', 8), pt_id($_POST, 'line'), true);
            if ($res['ok']) error_log('Fix Mobile waranti setahun diaktifkan oleh owner #' . (int) $u['id'] . ' untuk pelanggan #' . pt_id($_POST, 'id') . ' (' . pt_str($_POST, 'kind', 8) . ' baris #' . pt_id($_POST, 'line') . ')');
            pt_notice($res['ok'] ? 'Waranti setahun diaktifkan.' : 'ERR:' . ($res['error'] ?? 'Ralat.'));
            redirect('point.php?view=pelanggan&id=' . pt_id($_POST, 'id'));
        }
        if ($do === 'resetlink') {
            $c = $pts->customerById(pt_id($_POST, 'id'));
            $tok = $c !== null ? $pts->resetCreate((string) $c['phone'], (int) $u['id']) : null;
            if ($tok === null) { pt_notice('ERR:Pautan tidak dapat dibuat (akaun belum berdaftar, atau pautan baharu sudah dibuat kurang 2 minit lalu).'); }
            else {
                $_SESSION['pt_reset'] = ['id' => (int) $c['id'], 'url' => 'https://' . (string) ($_SERVER['HTTP_HOST'] ?? 'dev.fixmobile.my') . '/akaun.php?reset=' . $tok];
                error_log('Fix Mobile pautan set semula kata laluan pelanggan #' . (int) $c['id'] . ' dibuat oleh pengguna #' . (int) $u['id']);
            }
            redirect('point.php?view=pelanggan&id=' . pt_id($_POST, 'id'));
        }
        if ($do === 'gift_save' || $do === 'gift_remove') {
            $pg = max(1, pt_id($_POST, 'page'));
            $anchor = '';
            if ($do === 'gift_save') {
                $gid = pt_id($_POST, 'id');
                $f = $_FILES['image'] ?? null;
                $res = $pts->saveGift($u, $gid, pt_str($_POST, 'point', 9), pt_str($_POST, 'is_gift', 1) === '1', is_array($f) && is_int($f['error'] ?? null) && is_string($f['tmp_name'] ?? null) ? $f : null);
                pt_notice($res['ok'] ? 'Hadiah disimpan.' : 'ERR:' . ($res['error'] ?? 'Ralat.'));
                $anchor = '#g' . $gid;
            } else {
                $ids = is_array($_POST['ids'] ?? null) ? array_filter($_POST['ids'], 'is_string') : [];
                $n = $pts->removeGifts($u, array_values($ids));
                pt_notice($n > 0 ? $n . ' item dikeluarkan daripada hadiah. Item dan stok tidak berubah.' : 'ERR:Tiada item ditanda.');
                if ($n > 0) error_log('Fix Mobile hadiah dikeluarkan: ' . $n . ' item oleh pengguna #' . (int) $u['id']);
            }
            $back = pt_str($_POST, 'back', 8) === 'tetapan' && $isOwner ? 'tetapan' : 'hadiah';
            $bq = pt_str($_POST, 'q', 60);
            redirect('point.php?view=' . $back . ($bq !== '' ? '&q=' . rawurlencode($bq) : '') . '&page=' . $pg . $anchor);
        }
        if ($do === 'rules') {
            $res = $pts->saveRules($u, $_POST);
            if ($res['ok']) FmAudit::log($pdo, $u, 'point', 'peraturan_point', 'Peraturan point', 'Peraturan point pelanggan diubah');
            if (!$res['ok']) { http_response_code(422); pt_page($u, 'Tetapan point', FmPointPages::tetapan($pts->rules(), csrf(), '', $res['error'] ?? 'Ralat.'), 'tetapan'); }
            pt_notice('Peraturan point disimpan.');
            redirect('point.php?view=tetapan');
        }
        http_response_code(400);
        exit;
    }

    $view = pt_str($_GET, 'view', 12);
    $notice = pt_notice();
    if ($view === 'pelanggan') {
        $q = pt_str($_GET, 'q');
        $id = pt_id($_GET, 'id');
        $cust = $id > 0 ? $pts->customerById($id) : null;
        $resetUrl = '';
        if (is_array($_SESSION['pt_reset'] ?? null)) {
            if ($cust !== null && (int) $_SESSION['pt_reset']['id'] === (int) $cust['id']) $resetUrl = (string) $_SESSION['pt_reset']['url'];
            unset($_SESSION['pt_reset']);
        }
        $bal = $cust !== null ? $pts->balance((int) $cust['id']) : ['total' => 0, 'held' => 0, 'available' => 0, 'expires' => null];
        pt_page($u, 'Pelanggan', $notice . FmPointPages::pelanggan($u, $q, $cust === null ? $pts->search($u, $q, pt_id($_GET, 'page')) : [], $cust, $bal, $cust !== null ? $pts->history((int) $cust['id'], 60) : [], csrf(), $resetUrl, $cust !== null ? $pts->invoices((int) $cust['id']) : []), 'pelanggan');
    }
    if ($view === 'hadiah') {
        $per = 20;
        $gq = pt_str($_GET, 'q');
        $total = $pts->activeGiftCount(false, $gq);
        $pages = max(1, (int) ceil($total / $per));
        $pg = min($pages, max(1, pt_id($_GET, 'page')));
        pt_page($u, 'Hadiah aktif', $notice . FmPointPages::hadiah($pts->activeGifts(($pg - 1) * $per, $per, false, $gq), fm_can($u, 'parts.manage'), $isOwner, csrf(), $pg, $pages, $total, $gq), 'hadiah');
    }
    if ($view === 'laporan') {
        $m = pt_str($_GET, 'month', 7);
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m)) $m = date('Y-m');
        pt_page($u, 'Laporan point', FmPointPages::laporan($u, $pts->report($u, $m), $m, $pts->totals()), 'laporan');
    }
    if ($view === 'tetapan' && $isOwner) {
        $per = 20;
        $gq = pt_str($_GET, 'q');
        $total = $pts->activeGiftCount(true, $gq);
        $pages = max(1, (int) ceil($total / $per));
        $pg = min($pages, max(1, pt_id($_GET, 'page')));
        pt_page($u, 'Tetapan point', $notice . FmPointPages::tetapan($pts->rules(), csrf(), FmPointPages::giftTable($pts->activeGifts(($pg - 1) * $per, $per, true, $gq), fm_can($u, 'parts.manage'), true, csrf(), $pg, $pages, $total, 'tetapan', $gq)), 'tetapan');
    }
    $status = pt_str($_GET, 'status', 10);
    if (!isset(FmPoints::STATUS[$status]) && $status !== 'all') $status = 'pending';
    $branch = $isOwner ? pt_id($_GET, 'branch') : 0;
    pt_page($u, 'Tebusan hadiah', $notice . FmPointPages::tebusan($u, $pts->pending($u, $status, $branch), $status, $branch, $branches, csrf()), 'tebusan');
} catch (FmForbidden $ex) {
    fail_page(403);
} catch (Throwable $ex) {
    error_log('Fix Mobile point tidak tersedia: ' . $ex::class . ' ' . $ex->getMessage());
    fail_page(503);
}
