<?php
declare(strict_types=1);
// V2.344 Sebut harga pelanggan: staf cawangan hantar permintaan, owner/Management siapkan dan cetak sebut harga.
require dirname(__DIR__) . '/private/staff.php';
require_once dirname(__DIR__) . '/private/repair-pages.php';
require_once dirname(__DIR__) . '/private/quotation.php';
date_default_timezone_set('Asia/Kuala_Lumpur');
web_start();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) { http_response_code(405); exit; }

function qt_str(array $src, string $k, int $max = 60): string { return is_string($src[$k] ?? null) ? mb_substr(trim($src[$k]), 0, $max) : ''; }
function qt_err(array $e, string $k): string { return isset($e[$k]) ? '<span class="error">' . fe($e[$k]) . '</span>' : ''; }
function qt_pill(string $st): string { return '<span class="fm-pill fm-st fm-st-' . fe(FmQuotations::PILL[$st] ?? 'cancelled') . '">' . fe(FmQuotations::STATUSES[$st] ?? $st) . '</span>'; }
function qt_page(array $u, string $title, string $body): never {
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><title><?=e($title)?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.347-sebutharga-tindakan"><script src="fm.js?v=2.318-hr-tambah" defer></script></head><body>
<?php fm_shell_start($u, 'quotation', 'Sebut harga / ' . $title); ?><div class="fm-repair fm-inv fm-qt"><?=$body?></div><?php fm_shell_end(); ?></body></html><?php
    exit;
}
function qt_form(array $u, PDO $pdo, array $old = [], array $errors = []): string {
    $v = $old + ['customer_name' => '', 'customer_phone' => '', 'device' => '', 'need' => '', 'branch_id' => ''];
    $branch = '';
    if (FmQuotations::canManage($u)) {
        $branch = '<label>Cawangan<select name="branch_id" required><option value="">Pilih cawangan</option>';
        foreach ($pdo->query('SELECT id, name FROM fm_v2_branches WHERE active = 1 ORDER BY name')->fetchAll() as $b) $branch .= '<option value="' . (int) $b['id'] . '"' . ((string) $v['branch_id'] === (string) $b['id'] ? ' selected' : '') . '>' . fe($b['name']) . '</option>';
        $branch .= '</select>' . qt_err($errors, 'branch_id') . '</label>';
    }
    return '<form class="panel fm-card fm-qt-req" method="post" action="quotation.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="do" value="request">'
        . '<strong>' . (FmQuotations::canManage($u) ? 'Sebut harga baharu' : 'Minta sebut harga') . '</strong>' . ($errors ? '<p class="error" role="alert">Sila betulkan ralat di bawah.</p>' : '')
        . '<div class="fm-qt-grid">' . $branch
        . '<label>Nama pelanggan<input name="customer_name" maxlength="80" required value="' . fe((string) $v['customer_name']) . '">' . qt_err($errors, 'customer_name') . '</label>'
        . '<label>No. telefon (pilihan)<input name="customer_phone" maxlength="20" inputmode="tel" value="' . fe((string) $v['customer_phone']) . '">' . qt_err($errors, 'customer_phone') . '</label>'
        . '<label>Model / peranti (pilihan)<input name="device" maxlength="120" value="' . fe((string) $v['device']) . '">' . qt_err($errors, 'device') . '</label>'
        . '<label class="fm-qt-full">Keperluan pelanggan<textarea name="need" rows="2" maxlength="1000" required>' . fe((string) $v['need']) . '</textarea>' . qt_err($errors, 'need') . '</label></div>'
        . '<button type="submit">' . (FmQuotations::canManage($u) ? 'Simpan permintaan' : 'Hantar kepada Management') . '</button></form>';
}
function qt_table(array $rows, bool $manage): string {
    if (!$rows) return '<section class="panel fm-card"><p class="muted">Tiada sebut harga.</p></section>';
    $h = '<div class="fm-table-wrap"><table class="fm-list fm-qt-list"><thead><tr><th>No.</th><th>Tarikh</th><th>Cawangan</th><th>Pelanggan</th><th>Peranti</th><th>Jumlah</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr class="fm-st-row"><td><a class="fm-tno" href="quotation.php?id=' . (int) $r['id'] . '">' . fe(FmQuotations::no($r)) . '</a></td><td>' . fe(date('d/m/Y', strtotime((string) $r['created_at']))) . '</td>'
            . '<td>' . fe($r['branch_name']) . '</td><td class="fm-qt-name">' . fe($r['customer_name']) . '</td><td>' . fe($r['device'] !== '' ? $r['device'] : '-') . '</td>'
            . '<td>' . ($r['status'] === 'request' ? '-' : fe(FmQuotations::rm((int) $r['total_sen']))) . '</td><td>' . qt_pill((string) $r['status']) . '</td><td class="fm-st-acts">' . qt_actions($r, $manage) . '</td></tr>';
    }
    return $h . '</tbody></table></div>';
}
function qt_svg(string $path): string { return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>'; }
/** Tindakan hujung baris (ikon): cetak untuk semua yang boleh lihat; edit dan padam untuk owner/Management sahaja. */
function qt_actions(array $r, bool $manage): string {
    $id = (int) $r['id'];
    $no = FmQuotations::no($r);
    $h = '';
    if (in_array($r['status'], ['quoted', 'accepted', 'declined'], true)) $h .= '<a class="fm-qt-ic" href="quotation.php?print=' . $id . '" title="Cetak sebut harga" aria-label="Cetak ' . fe($no) . '">' . qt_svg('<path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="7"/>') . '</a>';
    if ($manage) {
        if ($h === '') $h .= '<span class="fm-qt-ic fm-qt-ph" aria-hidden="true"></span>';
        if (in_array($r['status'], FmQuotations::EDITABLE, true)) $h .= '<a class="fm-qt-ic" href="quotation.php?id=' . $id . '" title="Edit sebut harga" aria-label="Edit ' . fe($no) . '">' . qt_svg('<path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>') . '</a>';
        $h .= '<button type="button" class="fm-qt-ic fm-qt-del" data-fm-open="fm-qdel-' . $id . '" title="Padam sebut harga" aria-label="Padam ' . fe($no) . '">' . qt_svg('<path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14M10 11v6M14 11v6"/>') . '</button>'
            . '<dialog class="fm-modal fm-rc-modal fm-st-dlg" id="fm-qdel-' . $id . '" aria-label="Padam sebut harga"><form method="post" action="quotation.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="do" value="delete">'
            . '<div class="fm-st-warn">' . qt_svg('<path d="M12 3 2 21h20L12 3zM12 10v5M12 18v.01"/>') . '</div><h3>Padam sebut harga?</h3><p><strong>' . fe($no) . '</strong><br><span class="muted small">' . fe($r['customer_name']) . ($r['status'] !== 'request' ? ' &middot; ' . fe(FmQuotations::rm((int) $r['total_sen'])) : '') . '</span></p><p class="muted small">Hilang dari senarai dan tidak boleh dicetak lagi. Nombor ini tidak akan digunakan semula. Tindakan direkod dalam Log audit.</p>'
            . '<div class="fm-btn-row"><button type="button" class="ghost" data-fm-close>Batal</button><button type="submit" class="fm-btn-no">Ya, padam</button></div></form></dialog>';
    }
    return $h;
}
function qt_detail(array $u, array $r, array $items, string $error = '', ?array $draft = null, ?array $stock = null, string $cari = ''): string {
    $manage = FmQuotations::canManage($u);
    $id = (int) $r['id'];
    $row = fn (string $k, string $v, bool $wide = false) => '<dt>' . fe($k) . '</dt><dd' . ($wide ? ' class="fm-qt-w"' : '') . '>' . $v . '</dd>';
    $h = '<div class="fm-thead fm-qt-head"><a class="fm-back" href="quotation.php">&larr; Senarai</a><h2>' . fe(FmQuotations::no($r)) . '</h2>' . qt_pill((string) $r['status']) . '</div>'
        . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
        . '<section class="panel fm-card fm-qt-info"><dl>' . $row('Cawangan', fe($r['branch_name'])) . $row('Diminta oleh', fe($r['requester']) . ' &middot; ' . fe(date('d/m/Y H:i', strtotime((string) $r['created_at']))))
        . $row('Pelanggan', '<strong>' . fe($r['customer_name']) . '</strong>' . ($r['customer_phone'] !== '' ? ' &middot; ' . fe($r['customer_phone']) : ''))
        . ($r['device'] !== '' ? $row('Peranti', fe($r['device'])) : '') . $row('Keperluan', nl2br(fe($r['need'])), true);
    if ($r['status'] !== 'request') $h .= $row('Dikeluarkan', fe((string) $r['issuer']) . ' &middot; ' . fe(date('d/m/Y H:i', strtotime((string) $r['issued_at']))) . ' &middot; sah hingga ' . fe(date('d/m/Y', strtotime((string) $r['valid_until']))), true);
    $h .= '</dl></section>';
    $open = in_array($r['status'], ['request', 'quoted'], true);
    $editable = in_array($r['status'], FmQuotations::EDITABLE, true);
    if ($r['status'] !== 'request' && $r['status'] !== 'cancelled') $h .= '<p class="fm-btn-row fm-qt-print"><a class="btn" href="quotation.php?print=' . $id . '">&#128424; Cetak sebut harga</a></p>';
    if ($r['status'] !== 'request' && !($manage && $editable)) $h .= qt_items_view($r, $items);
    if ($manage && $editable) {
        $rows = $draft ?? array_map(static fn ($i) => ['d' => (string) $i['description'], 'q' => (string) $i['qty'], 'p' => number_format((int) $i['unit_price_sen'] / 100, 2, '.', '')], $items);
        if ($draft === null && count($rows) < FmQuotations::MAX_LINES) $rows[] = ['d' => '', 'q' => '', 'p' => ''];
        $f = qt_stock($r, $stock, $cari)
            . '<form class="panel fm-card" method="post" action="quotation.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="id" value="' . $id . '">'
            . '<strong class="fm-qt-ft">' . ($r['status'] === 'request' ? 'Siapkan sebut harga' : 'Kemas kini sebut harga' . ($open ? '' : ' (' . fe(strtolower(FmQuotations::STATUSES[$r['status']])) . ')')) . '</strong><div class="fm-table-wrap"><table class="fm-list fm-qt-edit"><thead><tr><th>Huraian</th><th>Kuantiti</th><th>Harga seunit (RM)</th></tr></thead><tbody>';
        foreach ($rows as $x) $f .= '<tr><td><input name="desc[]" maxlength="160" value="' . fe($x['d']) . '" aria-label="Huraian"></td><td><input name="qty[]" inputmode="numeric" maxlength="3" value="' . fe($x['q']) . '" aria-label="Kuantiti"></td><td><input name="price[]" inputmode="decimal" maxlength="12" value="' . fe($x['p']) . '" aria-label="Harga seunit"></td></tr>';
        $f .= '</tbody></table></div><div class="fm-qt-opts"><label>Diskaun (RM)<input name="discount" inputmode="decimal" maxlength="12" value="' . fe($draft !== null ? (string) ($_POST['discount'] ?? '') : ((int) $r['discount_sen'] > 0 ? number_format((int) $r['discount_sen'] / 100, 2, '.', '') : '')) . '"></label>'
            . '<label>Sah (hari)<input name="valid_days" inputmode="numeric" maxlength="2" value="' . fe($draft !== null ? (string) ($_POST['valid_days'] ?? '7') : '7') . '"></label>'
            . '<label class="fm-qt-note-l">Catatan (pilihan)<input name="note" maxlength="500" value="' . fe($draft !== null ? (string) ($_POST['note'] ?? '') : (string) $r['note']) . '"></label>'
            . '<div class="fm-btn-row">' . ($open ? '<button type="submit" name="do" value="save" class="ghost">Simpan draf</button><button type="submit" name="do" value="issue">' . ($r['status'] === 'request' ? 'Keluarkan' : 'Keluarkan semula') . '</button>' : '<button type="submit" name="do" value="issue">Simpan perubahan</button>') . '</div></div>'
            . '<p class="muted small">Harga hanya untuk sebut harga ini (stok dan harga item tidak berubah). Kosongkan huraian untuk buang baris; baris kosong untuk item lain (cth. upah).</p></form>';
        $h .= $f;
    }
    if ($manage && $open) {
        $btns = ($r['status'] === 'quoted' ? '<button type="submit" name="do" value="accepted">Tandakan diterima</button><button type="submit" name="do" value="declined" class="ghost">Pelanggan menolak</button>' : '') . '<button type="submit" name="do" value="cancelled" class="ghost">Batalkan</button>';
        $h .= '<form class="panel fm-card fm-qt-close" method="post" action="quotation.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="id" value="' . $id . '"><strong>Tutup sebut harga</strong><div class="fm-btn-row">' . $btns . '</div></form>';
    }
    return $h;
}
function qt_stock(array $r, ?array $stock, string $cari): string {
    $id = (int) $r['id'];
    $h = '<section class="panel fm-card fm-qt-stock"><div class="fm-qt-srch"><strong>Stok ' . fe($r['branch_name']) . '</strong><form method="get" action="quotation.php"><input type="hidden" name="id" value="' . $id . '"><input type="search" name="cari" placeholder="Cari nama, SKU atau barcode (hanya yang ada stok; tidak menolak stok)" maxlength="60" value="' . fe($cari) . '"><button type="submit" class="ghost">Cari</button></form></div>';
    if ($stock === null) return $h . '</section>';
    if (!$stock) return $h . '<p class="muted">Tiada item yang ada stok tersedia untuk carian ini.</p></section>';
    $h .= '<div class="fm-table-wrap"><table class="fm-list fm-qt-pick"><thead><tr><th>Item</th><th>SKU</th><th>Stok</th><th>Harga jual</th><th></th></tr></thead><tbody>';
    foreach ($stock as $x) $h .= '<tr><td class="fm-qt-name">' . fe($x['name']) . '</td><td>' . fe($x['sku']) . '</td><td>' . (int) $x['available'] . '</td><td>' . fe(FmQuotations::rm((int) $x['price_sen'])) . '</td>'
        . '<td><form method="post" action="quotation.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="do" value="add"><input type="hidden" name="part_id" value="' . (int) $x['id'] . '"><input type="hidden" name="cari" value="' . fe($cari) . '"><button type="submit" class="btn">Tambah</button></form></td></tr>';
    return $h . '</tbody></table></div></section>';
}
function qt_items_view(array $r, array $items): string {
    $h = '<section class="panel fm-card"><div class="fm-table-wrap"><table class="fm-list fm-qt-items"><thead><tr><th>#</th><th>Huraian</th><th>Kuantiti</th><th>Harga</th><th>Jumlah</th></tr></thead><tbody>';
    $sub = 0; $i = 0;
    foreach ($items as $it) { $line = (int) $it['qty'] * (int) $it['unit_price_sen']; $sub += $line; $h .= '<tr><td>' . ++$i . '</td><td class="fm-qt-name">' . fe($it['description']) . '</td><td>' . (int) $it['qty'] . '</td><td>' . fe(FmQuotations::rm((int) $it['unit_price_sen'])) . '</td><td>' . fe(FmQuotations::rm($line)) . '</td></tr>'; }
    if ((int) $r['discount_sen'] > 0) $h .= '<tr><td colspan="4" class="fm-qt-r">Diskaun</td><td>- ' . fe(FmQuotations::rm((int) $r['discount_sen'])) . '</td></tr>';
    return $h . '<tr><td colspan="4" class="fm-qt-r"><strong>Jumlah</strong></td><td><strong>' . fe(FmQuotations::rm((int) $r['total_sen'])) . '</strong></td></tr></tbody></table></div></section>';
}
function qt_print(array $u, array $r, array $items): string {
    $sub = 0;
    $rows = '';
    $i = 0;
    foreach ($items as $it) { $line = (int) $it['qty'] * (int) $it['unit_price_sen']; $sub += $line; $rows .= '<tr><td>' . ++$i . '</td><td>' . fe($it['description']) . '</td><td>' . (int) $it['qty'] . '</td><td>' . fe(FmQuotations::rm((int) $it['unit_price_sen'])) . '</td><td>' . fe(FmQuotations::rm($line)) . '</td></tr>'; }
    $tot = '<tr><td colspan="4" class="fm-qt-r">Jumlah kecil</td><td>' . fe(FmQuotations::rm($sub)) . '</td></tr>'
        . ((int) $r['discount_sen'] > 0 ? '<tr><td colspan="4" class="fm-qt-r">Diskaun</td><td>- ' . fe(FmQuotations::rm((int) $r['discount_sen'])) . '</td></tr>' : '')
        . '<tr class="fm-qt-grand"><td colspan="4" class="fm-qt-r">JUMLAH</td><td>' . fe(FmQuotations::rm((int) $r['total_sen'])) . '</td></tr>';
    return '<div class="fm-qt-doc"><div class="row fm-noprint"><a class="btn ghost" href="quotation.php?id=' . (int) $r['id'] . '">&larr; Kembali</a><button type="button" class="btn" data-fm-print>Cetak sebut harga</button></div>'
        . '<div class="fm-qt-sheet">' . fm_receipt_header_html((int) $r['branch_id'], (string) $r['branch_name'])
        . '<h2 class="fm-qt-title">SEBUT HARGA</h2><div class="fm-qt-meta"><div><small>No.</small><strong>' . fe(FmQuotations::no($r)) . '</strong></div><div><small>Tarikh</small><strong>' . fe(date('d/m/Y', strtotime((string) $r['issued_at']))) . '</strong></div><div><small>Sah hingga</small><strong>' . fe(date('d/m/Y', strtotime((string) $r['valid_until']))) . '</strong></div></div>'
        . '<p class="fm-qt-cust"><small>Kepada</small><strong>' . fe($r['customer_name']) . '</strong>' . ($r['customer_phone'] !== '' ? ' &middot; ' . fe($r['customer_phone']) : '') . ($r['device'] !== '' ? '<br>Peranti: ' . fe($r['device']) : '') . '</p>'
        . '<table class="fm-qt-tbl"><thead><tr><th>#</th><th>Huraian</th><th>Kuantiti</th><th>Harga</th><th>Jumlah</th></tr></thead><tbody>' . $rows . $tot . '</tbody></table>'
        . ($r['note'] !== '' ? '<p class="fm-qt-note">' . nl2br(fe($r['note'])) . '</p>' : '')
        . '<p class="fm-qt-foot">Sebut harga ini sah sehingga ' . fe(date('d/m/Y', strtotime((string) $r['valid_until']))) . ' dan tertakluk kepada kesediaan stok. Ia bukan invois.</p></div></div>';
}

try {
    $pdo = db();
    $u = current_user($pdo);
    if (!$u) redirect('index.php');
    $u['is_counter'] = fm_is_counter($u);
    if (!FmQuotations::canView($u)) fail_page(403);
    $svc = new FmQuotations($pdo);
    $manage = FmQuotations::canManage($u);
    $notice = (string) ($_SESSION['quotation_notice'] ?? '');
    unset($_SESSION['quotation_notice']);

    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        $do = qt_str($_POST, 'do', 10);
        if ($do === 'request') {
            $in = array_map(static fn ($v) => is_string($v) ? $v : '', $_POST);
            $res = $svc->request($u, $in);
            if (!$res['ok']) { http_response_code(422); qt_page($u, 'Minta sebut harga', '<div class="fm-cp-grid">' . qt_form($u, $pdo, $in, $res['errors']) . '</div>'); }
            $_SESSION['quotation_notice'] = $manage ? 'Permintaan disimpan.' : 'Permintaan dihantar kepada Management.';
            redirect($manage ? 'quotation.php?id=' . (int) $res['id'] : 'quotation.php');
        }
        if (!$manage) fail_page(403);
        $id = ctype_digit(qt_str($_POST, 'id', 12)) ? (int) $_POST['id'] : 0;
        if ($do === 'delete') {
            $res = $svc->delete($u, $id);
            $_SESSION['quotation_notice'] = $res['ok'] ? 'Sebut harga dipadam.' : (string) $res['error'];
            redirect('quotation.php');
        }
        if ($do === 'add') {
            $res = $svc->addItem($u, $id, ctype_digit(qt_str($_POST, 'part_id', 12)) ? (int) $_POST['part_id'] : 0);
            $cari = qt_str($_POST, 'cari', 60);
            if (!$res['ok']) {
                $r = $svc->find($u, $id);
                if ($r === null) { http_response_code(404); qt_page($u, 'Tidak dijumpai', '<p class="muted">Sebut harga tidak dijumpai.</p>'); }
                http_response_code(422);
                qt_page($u, FmQuotations::no($r), qt_detail($u, $r, $svc->items($id), (string) $res['error'], null, $svc->searchStock($u, $id, $cari), $cari));
            }
            $_SESSION['quotation_notice'] = 'Item ditambah. Ubah kuantiti atau harga jika perlu, kemudian simpan.';
            redirect('quotation.php?id=' . $id . ($cari !== '' ? '&cari=' . rawurlencode($cari) : ''));
        }
        if ($do === 'issue' || $do === 'save') {
            $res = $svc->issue($u, $id, $_POST, $do === 'issue');
            if (!$res['ok']) {
                $r = $svc->find($u, $id);
                if ($r === null) { http_response_code(404); qt_page($u, 'Tidak dijumpai', '<p class="muted">Sebut harga tidak dijumpai.</p>'); }
                $draft = [];
                foreach ((array) ($_POST['desc'] ?? []) as $k => $d) $draft[] = ['d' => is_string($d) ? mb_substr($d, 0, 160) : '', 'q' => is_string($_POST['qty'][$k] ?? null) ? mb_substr($_POST['qty'][$k], 0, 3) : '', 'p' => is_string($_POST['price'][$k] ?? null) ? mb_substr($_POST['price'][$k], 0, 12) : ''];
                http_response_code(422);
                qt_page($u, FmQuotations::no($r), qt_detail($u, $r, $svc->items($id), (string) $res['error'], array_slice($draft, 0, FmQuotations::MAX_LINES)));
            }
            $_SESSION['quotation_notice'] = $do === 'issue' ? 'Sebut harga dikeluarkan.' : 'Draf disimpan.';
            redirect('quotation.php?id=' . $id);
        }
        $res = $svc->close($u, $id, $do);
        if (!$res['ok']) {
            $r = $svc->find($u, $id);
            if ($r === null) { http_response_code(404); qt_page($u, 'Tidak dijumpai', '<p class="muted">Sebut harga tidak dijumpai.</p>'); }
            http_response_code(422);
            qt_page($u, FmQuotations::no($r), qt_detail($u, $r, $svc->items($id), (string) $res['error']));
        }
        $_SESSION['quotation_notice'] = 'Status dikemas kini.';
        redirect('quotation.php?id=' . $id);
    }

    $msg = $notice !== '' ? '<p class="fm-notice" role="status">' . fe($notice) . '</p>' : '';
    if (isset($_GET['print'])) {
        $r = is_string($_GET['print']) && ctype_digit($_GET['print']) ? $svc->find($u, (int) $_GET['print']) : null;
        if ($r === null || !in_array($r['status'], ['quoted', 'accepted', 'declined'], true)) { http_response_code(404); qt_page($u, 'Tidak dijumpai', '<p class="muted">Sebut harga tidak dijumpai atau belum dikeluarkan.</p>'); }
        qt_page($u, FmQuotations::no($r), qt_print($u, $r, $svc->items((int) $r['id'])));
    }
    if (isset($_GET['id'])) {
        $r = is_string($_GET['id']) && ctype_digit($_GET['id']) ? $svc->find($u, (int) $_GET['id']) : null;
        if ($r === null) { http_response_code(404); qt_page($u, 'Tidak dijumpai', '<p class="muted">Sebut harga tidak dijumpai.</p>'); }
        $cari = qt_str($_GET, 'cari', 60);
        qt_page($u, FmQuotations::no($r), $msg . qt_detail($u, $r, $svc->items((int) $r['id']), '', null, $manage && $cari !== '' ? $svc->searchStock($u, (int) $r['id'], $cari) : null, $cari));
    }
    if (isset($_GET['baru'])) qt_page($u, $manage ? 'Sebut harga baharu' : 'Minta sebut harga', '<div class="fm-cp-grid">' . qt_form($u, $pdo) . '</div>');
    $st = qt_str($_GET, 'status', 10);
    $status = isset(FmQuotations::STATUSES[$st]) ? $st : '';
    $search = qt_str($_GET, 'q', 60);
    $s = $svc->stats($u);
    $cards = '<div class="fm-mini-stats fm-inv-stats"><div class="fm-mini fm-st-card fm-st-pending"><span><span class="muted small">Menunggu sebut harga</span><strong>' . $s['request'] . '</strong></span></div>'
        . '<div class="fm-mini fm-st-card fm-st-paid"><span><span class="muted small">Sebut harga</span><strong>' . $s['quoted'] . '</strong></span></div>'
        . '<div class="fm-mini fm-st-card fm-st-approved"><span><span class="muted small">Diterima</span><strong>' . $s['accepted'] . '</strong></span></div>'
        . '<div class="fm-mini"><span><span class="muted small">Jumlah</span><strong>' . $s['total'] . '</strong></span></div></div>';
    $so = '<option value="">Semua status</option>';
    foreach (FmQuotations::STATUSES as $k => $label) $so .= '<option value="' . $k . '"' . ($k === $status ? ' selected' : '') . '>' . fe($label) . '</option>';
    $filter = '<form class="filters fm-adv-search" method="get" action="quotation.php" data-fm-auto><input type="search" name="q" placeholder="Cari no., pelanggan, telefon atau peranti" maxlength="60" value="' . fe($search) . '"><select name="status" aria-label="Status">' . $so . '</select>'
        . ($search !== '' || $status !== '' ? '<a class="btn ghost" href="quotation.php">Reset</a>' : '') . '</form>';
    $head = '<div class="fm-thead"><h2>Sebut harga</h2><a class="btn" href="quotation.php?baru=1">+ ' . ($manage ? 'Sebut harga baharu' : 'Minta sebut harga') . '</a></div>'
        . ($manage ? '' : '<p class="muted small">Hantar permintaan kepada Management. Sebut harga yang siap boleh dicetak di sini untuk pelanggan cawangan anda.</p>');
    qt_page($u, 'Senarai', $msg . $head . $cards . $filter . qt_table($svc->list($u, $status, $search), $manage));
} catch (DomainException $ex) {
    fail_page(403);
} catch (Throwable $ex) {
    error_log('Fix Mobile testing quotation unavailable: ' . $ex::class . ' ' . $ex->getMessage());
    fail_page(503);
}
