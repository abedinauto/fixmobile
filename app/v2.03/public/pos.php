<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/pos.php';
web_start();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) { http_response_code(405); exit; }

function pos_page(array $u, string $title, string $body, string $tab): never {
    $tabs = ['sell' => ['pos.php', 'Jualan baru'], 'sales' => ['pos.php?view=sales', 'Senarai jualan']];
    if (!fm_can($u, 'pos.sell')) unset($tabs['sell']); // Management: senarai jualan sahaja
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><title><?=e($title)?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.354-vo"></head><body>
<?php fm_shell_start($u, 'pos', 'Opay / ' . $title); ?><div class="fm-repair fm-inv"><?php if (($u['role'] ?? '') !== 'owner'): ?><nav class="fm-rtabs" aria-label="Opay"><?php foreach ($tabs as $k => [$url, $label]): ?><a href="<?=e($url)?>"<?=$k === $tab ? ' class="is-on" aria-current="page"' : ''?>><?=e($label)?></a><?php endforeach; ?></nav><?php endif; ?><?=$body?></div><?php fm_shell_end(); ?><script src="fm.js?v=2.318-hr-tambah"></script></body></html><?php
    exit;
}
function pos_str(array $src, string $k, int $max = 60): string { return is_string($src[$k] ?? null) ? mb_substr(trim($src[$k]), 0, $max) : ''; }
function pos_id(array $src, string $k): int { $v = pos_str($src, $k, 10); return ctype_digit($v) ? (int) $v : 0; }
/** Troli dalam sesi: satu cawangan, [part_id => qty]. */
function pos_cart(?int $branch): array {
    $c = $_SESSION['pos_cart'] ?? null;
    if (!is_array($c) || ($c['branch'] ?? null) !== $branch || !is_array($c['lines'] ?? null)) return [];
    return array_filter($c['lines'], static fn ($q, $id): bool => is_int($id) && is_int($q) && $q > 0 && $q <= 999, ARRAY_FILTER_USE_BOTH);
}
function pos_save_cart(?int $branch, array $lines): void { $_SESSION['pos_cart'] = ['branch' => $branch, 'lines' => $lines]; if (!$lines) { unset($_SESSION['pos_prices'], $_SESSION['pos_warr']); } }
/** V2.77 harga jualan ubahan troli (sen) mengikut cawangan; hanya untuk yang boleh ubah harga. @return array<int,int> */
function pos_prices(?int $branch): array {
    $p = $_SESSION['pos_prices'] ?? null;
    if ($branch === null || !is_array($p) || ($p['branch'] ?? null) !== $branch || !is_array($p['p'] ?? null)) return [];
    return array_filter($p['p'], static fn ($v, $k): bool => is_int($k) && is_int($v) && $v >= 0, ARRAY_FILTER_USE_BOTH);
}
/** V2.86 waranti baris troli (kod LINE_WARRANTY) mengikut cawangan. @return array<int,string> */
function pos_warr(?int $branch): array {
    $w = $_SESSION['pos_warr'] ?? null;
    if ($branch === null || !is_array($w) || ($w['branch'] ?? null) !== $branch || !is_array($w['w'] ?? null)) return [];
    return array_filter($w['w'], static fn ($v, $k): bool => is_int($k) && is_string($v) && isset(FmRepair::LINE_WARRANTY[(int) $v]), ARRAY_FILTER_USE_BOTH);
}
function pos_sell(array $u, FmPos $pos, FmRepair $rep, string $q = '', array $old = [], string $error = '', string $notice = ''): never {
    $branch = pos_branch($u, $pos);
    $lines = $branch !== null ? FmPos::applyPrices($pos->cartLines($branch, pos_cart($branch)), FmPos::canSetPrice($u) ? pos_prices($branch) : []) : [];
    if ($branch !== null && !isset($old['lw'])) $old['lw'] = pos_warr($branch);
    $cat = $branch !== null ? $pos->catalog($u, $branch, $q, pos_id($_GET, 'pg')) : ['rows' => [], 'page' => 1, 'pages' => 1, 'total' => 0];
    $results = $cat['rows'];
    if ($error !== '') http_response_code(422);
    pos_page($u, 'Jualan baru', FmPosPages::sell($u, $rep->branches($u), $branch, $q, $results, $lines, csrf(), $old, $error, $notice, $cat['page'], $cat['pages'], $cat['total'], pos_str($_GET, 'layout', 4) === 'list' ? 'list' : 'grid', $branch !== null ? $pos->cashiers($u, $branch) : []), 'sell');
}
/** Owner: cawangan dari ?branch= (diingat dalam sesi). Lain: cawangan sendiri. */
function pos_branch(array $u, FmPos $pos): ?int {
    if (FmRepair::isAdmin($u)) {
        $req = pos_id($_GET, 'branch') ?: (is_int($_SESSION['pos_branch'] ?? null) ? $_SESSION['pos_branch'] : 0);
        $b = $req > 0 ? $pos->branchFor($u, $req) : null;
        if ($b !== null) $_SESSION['pos_branch'] = $b;
        return $b;
    }
    return $pos->branchFor($u, 0);
}

try {
    $pdo = db();
    $u = current_user($pdo);
    if (!$u) redirect('index.php');
    fm_require($u, 'pos.view');
    $pos = new FmPos($pdo);
    $rep = new FmRepair($pdo);

    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        $do = pos_str($_POST, 'do', 20);
        if ($do === 'bank_receipt') {
            $id = pos_id($_POST, 'id');
            $res = $pos->setBankReceipt($u, $id, is_array($_FILES['receipt'] ?? null) ? $_FILES['receipt'] : null);
            $d = pos_str($_POST, 'back_date', 10);
            $q = ['view' => 'sales', 'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4)) ? $d : date('Y-m-d')];
            foreach (['branch' => 6, 'q' => 60, 'pg' => 6] as $k => $max) {
                $v = pos_str($_POST, 'back_' . $k, $max);
                if ($v !== '') $q[$k] = $v;
            }
            $back = 'pos.php?' . http_build_query($q);
            if (!$res['ok']) { http_response_code(422); pos_page($u, 'Bukti bayaran', '<p class="error" role="alert">' . e($res['error'] ?? 'Ralat.') . '</p><p><a class="btn ghost" href="' . e($back) . '">&larr; Kembali ke Senarai jualan</a></p>', 'sales'); }
            redirect($back);
        }
        if ($do === 'owner_edit') {
            $id = pos_id($_POST, 'id');
            $au = FmAudit::begin($pdo, $u, 'jualan', 'edit_jualan', 'Jualan #' . $id, [['fm_v2_sales','id',$id],['fm_v2_sale_items','sale_id',$id],['fm_v2_sale_payments','sale_id',$id]], pos_str($_POST, 'reason', 80));
            $res = $pos->ownerEdit($u, $id, $_POST);
            if ($res['ok']) $au->done('Edit jualan: ' . implode(', ', $res['changes']) . ' (' . pos_str($_POST, 'reason', 80) . ')');
            if (!$res['ok']) {
                $s = $pos->find($u, $id);
                if ($s === null) { http_response_code(404); exit; }
                http_response_code(422);
                pos_page($u, (string) $s['sale_no'], FmPosPages::show($u, $s, $pos->items($id), $pos->payments($id), csrf(), $res['error']), 'sales');
            }
            $_SESSION['pos_notice'] = 'Jualan dikemas kini: ' . implode(', ', $res['changes']) . '.';
            redirect('pos.php?view=sales&date=' . $res['date']);
        }
        if ($do === 'owner_delete') {
            $did = pos_id($_POST, 'id');
            $au = FmAudit::begin($pdo, $u, 'jualan', 'padam_jualan', 'Jualan #' . $did, [['fm_v2_sales','id',$did],['fm_v2_sale_items','sale_id',$did],['fm_v2_sale_payments','sale_id',$did]]);
            $res = $pos->ownerDelete($u, $did, pos_str($_POST, 'reason', 80));
            if ($res['ok']) $au->done('Padam jualan ' . $res['sale_no'] . ': ' . pos_str($_POST, 'reason', 80));
            $d = pos_str($_POST, 'back_date', 10);
            if (!$res['ok']) { http_response_code(422); pos_page($u, 'Padam jualan', '<p class="error" role="alert">' . e($res['error'] ?? 'Ralat.') . '</p><p><a class="btn ghost" href="pos.php?view=sales">&larr; Kembali ke Senarai jualan</a></p>', 'sales'); }
            $_SESSION['pos_notice'] = 'Jualan ' . $res['sale_no'] . ' dipadam. Stok dipulangkan.';
            redirect('pos.php?view=sales&date=' . $res['date']);
        }
        if ($do === 'refund_item') {
            $id = pos_id($_POST, 'id');
            $method = pos_str($_POST, 'method', 10);
            $reason = pos_str($_POST, 'reason', 255);
            $replace = pos_str($_POST, 'replace', 3) === '1';
            $au = FmAudit::begin($pdo, $u, 'jualan', 'refund', 'Jualan #' . $id, [['fm_v2_sales','id',$id],['fm_v2_sale_items','sale_id',$id],['fm_v2_sale_payments','sale_id',$id]]);
            if (isset($_POST['all'])) {
                $res = $pos->refund($u, $id, $reason, $method, $replace);
                $msg = 'Semua baki jualan direfund.';
            } else {
                $item = pos_id($_POST, 'item');
                $qv = is_array($_POST['qty'] ?? null) && is_string($_POST['qty'][$item] ?? null) ? $_POST['qty'][$item] : '';
                $res = $pos->refundItem($u, $id, $item, ctype_digit($qv) ? (int) $qv : 0, $reason, $method, $replace);
                $msg = 'Item direfund: ' . FmRepair::formatMoney((int) ($res['amount_sen'] ?? 0)) . ' dibayar balik.' . (!empty($res['done']) ? ' Semua item sudah direfund.' : '');
            }
            if (!$res['ok']) {
                $s = $pos->find($u, $id);
                if ($s === null) { http_response_code(404); exit; }
                http_response_code(422);
                pos_page($u, (string) $s['sale_no'], FmPosPages::show($u, $s, $pos->items($id), $pos->payments($id), csrf(), $res['error']), 'sales');
            }
            $au->done('Refund jualan: ' . $reason . ' (' . $method . ')');
            $_SESSION['pos_notice'] = $msg;
            redirect('pos.php?id=' . $id);
        }
        if ($do === 'refund') {
            $id = pos_id($_POST, 'id');
            $au = FmAudit::begin($pdo, $u, 'jualan', 'refund', 'Jualan #' . $id, [['fm_v2_sales','id',$id],['fm_v2_sale_items','sale_id',$id],['fm_v2_sale_payments','sale_id',$id]]);
            $res = $pos->refund($u, $id, pos_str($_POST, 'reason', 255), pos_str($_POST, 'method', 10), pos_str($_POST, 'replace', 3) === '1');
            if ($res['ok']) $au->done('Refund jualan: ' . pos_str($_POST, 'reason', 255));
            if (!$res['ok']) {
                $s = $pos->find($u, $id);
                if ($s === null) { http_response_code(404); exit; }
                http_response_code(422);
                pos_page($u, (string) $s['sale_no'], FmPosPages::show($u, $s, $pos->items($id), $pos->payments($id), csrf(), $res['error']), 'sales');
            }
            redirect('pos.php?id=' . $id);
        }
        fm_require($u, 'pos.sell');
        $branch = pos_branch($u, $pos);
        if ($branch === null) { http_response_code(400); pos_sell($u, $pos, $rep, '', [], 'Pilih cawangan dahulu.'); }
        $cart = pos_cart($branch);
        $pid = pos_id($_POST, 'part_id');
        if ($do === 'stock_req' && $pid > 0) {
            $res = $pos->requestStock($u, $branch, $pid, (int) pos_str($_POST, 'qty', 6), pos_str($_POST, 'note', 150));
            if (!$res['ok']) pos_sell($u, $pos, $rep, '', [], $res['error']);
            $bq = pos_str($_POST, 'q'); $bp = pos_id($_POST, 'pg');
            redirect('pos.php?' . http_build_query(array_filter(['q' => $bq !== '' ? $bq : null, 'pg' => $bp > 1 ? $bp : null, 'layout' => pos_str($_POST, 'layout', 4) === 'list' ? 'list' : null, 'req' => (int) ($res['id'] ?? 0)], static fn ($v): bool => $v !== null)));
        }
        if ($do === 'add' && $pid > 0) {
            if (count($cart) >= FmPos::MAX_LINES && !isset($cart[$pid])) pos_sell($u, $pos, $rep, '', [], 'Troli penuh.');
            $cart[$pid] = min(999, ($cart[$pid] ?? 0) + 1);
            pos_save_cart($branch, $cart);
            $bq = pos_str($_POST, 'q'); $bp = pos_id($_POST, 'pg');
            $back = array_filter(['q' => $bq !== '' ? $bq : null, 'pg' => $bp > 1 ? $bp : null, 'layout' => pos_str($_POST, 'layout', 4) === 'list' ? 'list' : null], static fn ($v): bool => $v !== null);
            redirect('pos.php' . ($back ? '?' . http_build_query($back) : ''));
        }
        // Borang troli: qty[], butang Buang (remove), Kemas kini, Kosongkan, Bayar.
        $rm = pos_id($_POST, 'remove');
        if ($rm > 0) $do = 'remove';
        if (in_array($do, ['update', 'checkout', 'remove'], true)) {
            foreach ((is_array($_POST['qty'] ?? null) ? $_POST['qty'] : []) as $id => $v) {
                if (!is_int($id) || !isset($cart[$id]) || !is_string($v)) continue;
                if (!preg_match('/^\d{1,3}$/', $v) || (int) $v < 1) pos_sell($u, $pos, $rep, '', [], 'Kuantiti tidak sah.');
                $cart[$id] = (int) $v;
            }
            if ($rm > 0) unset($cart[$rm]);
            if (FmPos::canSetPrice($u) && is_array($_POST['uprice'] ?? null)) {
                $pr = pos_prices($branch);
                foreach ($_POST['uprice'] as $id => $v) {
                    if (!is_int($id) || !isset($cart[$id]) || !is_string($v) || trim($v) === '') continue;
                    $sen = FmRepair::parseMoney($v);
                    if ($sen === null || $sen > 99999999) pos_sell($u, $pos, $rep, '', [], 'Harga tidak sah.');
                    $pr[$id] = $sen;
                }
                $_SESSION['pos_prices'] = ['branch' => $branch, 'p' => array_intersect_key($pr, $cart)];
            }
            if (is_array($_POST['lw'] ?? null)) {
                $wl = [];
                foreach ($_POST['lw'] as $id => $v) {
                    if (!is_int($id) || !isset($cart[$id]) || !is_string($v) || !ctype_digit($v) || !isset(FmRepair::LINE_WARRANTY[(int) $v])) continue;
                    $wl[$id] = $v;
                }
                $_SESSION['pos_warr'] = ['branch' => $branch, 'w' => $wl];
            }
            pos_save_cart($branch, $cart);
            if ($do !== 'checkout') redirect('pos.php');
        }
        if ($do === 'clear') { pos_save_cart($branch, []); redirect('pos.php'); }
        if ($do === 'checkout') {
            $in = [];
            foreach (['customer_name', 'customer_phone', 'discount', 'method', 'tendered', 'reference', 'note', 'cashier_id'] as $k) $in[$k] = pos_str($_POST, $k, 255);
            foreach (['imei', 'wdays', 'wextra', 'wprice', 'lw'] as $k) {
                $in[$k] = [];
                foreach ((is_array($_POST[$k] ?? null) ? $_POST[$k] : []) as $id => $v) if (is_int($id) && is_string($v)) $in[$k][$id] = mb_substr($v, 0, 40);
            }
            $in['uprice'] = [];
            foreach ((is_array($_POST['uprice'] ?? null) ? $_POST['uprice'] : []) as $id => $v) if (is_int($id) && is_string($v)) $in['uprice'][$id] = mb_substr($v, 0, 12);
            $res = $pos->checkout($u, $branch, $cart, $in);
            if (!$res['ok']) pos_sell($u, $pos, $rep, '', $in, $res['error']);
            $manual = array_filter(pos_prices($branch), static fn ($v, $k): bool => isset($cart[$k]), ARRAY_FILTER_USE_BOTH);
            $disc = trim((string) ($in['discount'] ?? ''));
            if ($manual !== [] || ($disc !== '' && (float) $disc > 0)) FmAudit::log($pdo, $u, 'jualan', 'jualan_harga_diubah', 'Jualan #' . (int) $res['id'], 'Jualan dengan ' . ($manual !== [] ? 'harga diubah (' . count($manual) . ' baris)' : '') . ($manual !== [] && $disc !== '' && (float) $disc > 0 ? ' dan ' : '') . ($disc !== '' && (float) $disc > 0 ? 'diskaun RM ' . $disc : ''), null, ['harga_ubah_sen' => $manual, 'diskaun' => $disc]);
            pos_save_cart($branch, []);
            $_SESSION['pos_notice'] = $res['change_sen'] > 0 ? 'Baki wang: ' . FmRepair::formatMoney($res['change_sen']) : '';
            redirect('pos.php?id=' . $res['id']);
        }
        http_response_code(400);
        exit;
    }

    if (isset($_GET['id'])) {
        $id = pos_id($_GET, 'id');
        $s = $id > 0 ? $pos->find($u, $id) : null;
        if ($s === null) { http_response_code(404); pos_page($u, 'Tidak dijumpai', '<p class="muted">Jualan tidak dijumpai.</p>', 'sales'); }
        if (isset($_GET['print'])) {
            ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><title>Resit <?=e((string) $s['sale_no'])?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.354-vo"></head><body class="fm-pr-body fm-pr-receipt">
<p class="fm-rec-bar"><a class="fm-back" href="pos.php?id=<?=$id?>">&larr; Kembali ke jualan</a><button type="button" class="fm-print-btn" data-fm-print hidden>Cetak</button><span class="muted small">Kertas resit 80 mm. Tekan Ctrl+P untuk cetak.</span></p>
<main class="fm-pr"><?=FmPosPages::receipt($s, $pos->items($id), $pos->payments($id))?><?=(new FmPoints($pdo))->receiptHtml('sale', $id, (string) ($_SERVER['HTTP_HOST'] ?? ''))?></main><script src="fm.js?v=2.318-hr-tambah"></script></body></html><?php
            exit;
        }
        $notice = is_string($_SESSION['pos_notice'] ?? null) ? $_SESSION['pos_notice'] : '';
        unset($_SESSION['pos_notice']);
        pos_page($u, (string) $s['sale_no'], FmPosPages::show($u, $s, $pos->items($id), $pos->payments($id), csrf(), '', $notice, isset($_GET['return'])), 'sales');
    }
    if (isset($_GET['receipt'])) {
        // Bukti bayaran: dari folder runtime (luar public), ikut skop cawangan pengguna.
        $f = is_string($_GET['receipt']) && ctype_digit($_GET['receipt']) ? $pos->bankReceiptFile($u, (int) $_GET['receipt']) : null;
        if ($f === null) { http_response_code(404); exit; }
        header('Content-Type: ' . $f['mime']);
        header('Content-Length: ' . filesize($f['path']));
        header('Cache-Control: private, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline');
        readfile($f['path']);
        exit;
    }
    if (pos_str($_GET, 'view', 10) === 'sales') {
        $date = pos_str($_GET, 'date', 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) $date = date('Y-m-d');
        $branch = FmRepair::isAdmin($u) ? pos_id($_GET, 'branch') : 0;
        $q = pos_str($_GET, 'q');
        $sn = is_string($_SESSION['pos_notice'] ?? null) ? $_SESSION['pos_notice'] : '';
        unset($_SESSION['pos_notice']);
        pos_page($u, 'Senarai jualan', ($sn !== '' ? '<p class="fm-notice" role="status">' . e($sn) . '</p>' : '') . FmPosPages::sales($u, $pos->day($u, $date, $branch, $q), $date, $branch, $q, $rep->branches($u), csrf(), max(1, pos_id($_GET, 'pg'))), 'sales');
    }
    if (!fm_can($u, 'pos.sell')) redirect('pos.php?view=sales');
    pos_sell($u, $pos, $rep, pos_str($_GET, 'q'), [], '', pos_id($_GET, 'req') > 0 ? 'Permintaan stok dihantar (lihat Pindah stok).' : '');
} catch (FmForbidden $ex) {
    fail_page(403);
} catch (Throwable $ex) {
    error_log('Fix Mobile testing POS unavailable: ' . $ex::class);
    fail_page(503);
}
