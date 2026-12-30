<?php
declare(strict_types=1);
require_once __DIR__ . '/repair.php';
function fe(mixed $v): string { return e((string) $v); }

/** HTML untuk halaman Repair (V2.07: terima, papan tiket, tiket & serah). Semua output di-escape. */
final class FmRepairPages
{
    public const DURATIONS = [60 => '1 jam', 120 => '2 jam', 180 => '3 jam', 360 => '6 jam', 1440 => '1 hari', 2880 => '2 hari', 4320 => '3 hari', 10080 => '1 minggu'];
    /** Active board only; Delivered and Cancelled remain in Semua tiket. */
    private const COLUMNS = ['Pending', 'Repair', 'Complete', 'Reject', 'Return'];

    private static function badge(string $status, string $kind = ''): string
    {
        $label = FmRepair::displayStatus(['status' => $status, 'kind' => $kind]);
        $detail = $label === 'Return' ? ' · ' . FmRepair::displayStatus(['status' => $status]) : '';
        return '<span class="badge s-' . fe($label === 'Return' ? 'return' : $status) . '" title="' . fe(FmRepair::STATUSES[$status] ?? $status) . '">' . fe($label . $detail) . '</span>';
    }

    private static function act(string $do, int $id): string
    {
        return '<input type="hidden" name="do" value="' . e($do) . '"><input type="hidden" name="id" value="' . $id . '">';
    }

    private static function hidden(string $csrf): string
    {
        return '<input type="hidden" name="csrf" value="' . fe($csrf) . '">';
    }

    /** Label technician dalam dropdown: nama + tiket aktif + point/had. */
    private static function techLabel(array $t): string
    {
        $cap = (int) ($t['cap'] ?? 0);
        $o = (string) $t['username'] . ' (' . (int) $t['open_count'] . ' tiket aktif';
        if ($cap > 0) {
            $o .= ', ' . (int) $t['points'] . '/' . $cap . ' point' . (!empty($t['full']) ? ', PENUH' : '');
        }
        return $o . ')';
    }

    private static function m(int $sen): string
    {
        return fe(FmRepair::formatMoney($sen));
    }

    private static function ago(int $min): string
    {
        return $min < 60 ? $min . ' min lalu' : ($min < 1440 ? intdiv($min, 60) . ' jam lalu' : intdiv($min, 1440) . ' hari lalu');
    }

    private static function due(array $r): string
    {
        if (empty($r['due_at']) || in_array($r['status'] ?? '', [...FmRepair::FINAL, 'rejected'], true)) {
            return '<span class="muted small">-</span>';
        }
        $label = 'Siap ' . substr((string) $r['due_at'], 8, 2) . '/' . substr((string) $r['due_at'], 5, 2) . ' ' . substr((string) $r['due_at'], 11, 5);
        return '<span class="fm-pill ' . (!empty($r['late']) ? 'fm-bad' : 'fm-warn') . '">' . fe(!empty($r['late']) ? 'Lewat · ' . $label : $label) . '</span>';
    }

    /** Butang kerosakan (checkbox bergaya butang, tanpa JavaScript). @param list<string> $picked */
    private static function damageChips(array $picked): string
    {
        $html = '<fieldset class="fm-dmg"><legend>Kerosakan</legend>';
        foreach (FmRepair::DAMAGES as $d) {
            $html .= '<label class="fm-chip"><input type="checkbox" name="damage[]" value="' . fe($d) . '"' . (in_array($d, $picked, true) ? ' checked' : '') . '><span>' . fe($d) . '</span></label>';
        }
        return $html . '</fieldset>';
    }

    /** Butang status pantas pada kad papan. */
    private static function quick(string $csrf, int $id, string $to, string $label, string $back, bool $primary = false): string
    {
        return '<form method="post" action="repair.php">' . self::act('status', $id) . self::hidden($csrf)
            . '<input type="hidden" name="status" value="' . fe($to) . '"><input type="hidden" name="back" value="' . fe($back) . '">'
            . '<button type="submit" class="fm-shortcut fm-sc-status' . ($primary ? ' fm-sc-primary' : '') . '" title="' . fe($label) . '" aria-label="' . fe($label) . '">' . self::actionIcon(match ($label) { 'Mula' => 'start', 'Siap' => 'ready', 'Tunggu part' => 'waiting_parts', 'Sambung' => 'resume', default => 'start' }) . '</button></form>';
    }

    /** WhatsApp only opens a draft; do not send automatically or include internal notes. */
    public static function statusWhatsApp(array $r): ?string
    {
        $raw = trim((string) ($r['customer_phone'] ?? ''));
        if (preg_match('/^0[1-9][0-9]{7,9}$/D', $raw)) $phone = '60' . substr($raw, 1);
        elseif (preg_match('/^60[1-9][0-9]{7,9}$/D', $raw)) $phone = $raw;
        elseif (preg_match('/^\+[1-9][0-9]{8,14}$/D', $raw)) $phone = substr($raw, 1);
        else return null;
        if (!isset(FmRepair::STATUSES[$r['status'] ?? ''])) return null;
        $status = FmRepair::displayStatus($r);
        if ($status === 'Return') $status .= ' · ' . FmRepair::displayStatus(['status' => $r['status']]);
        $msg = 'Salam, ini kemas kini Fix Mobile bagi tiket ' . (string) $r['ticket_no'] . ' (' . trim((string) $r['device_brand'] . ' ' . (string) $r['device_model']) . '). Status: ' . $status . '. Terima kasih.';
        return 'https://wa.me/' . $phone . '?text=' . rawurlencode($msg);
    }

    /** Local SVG icons; accessible names live on the enclosing control. */
    public static function actionIcon(string $key): string
    {
        $paths = [
            'start' => '<path d="M8 5l12 7-12 7z"/>',
            'ready' => '<path d="M5 12l4 4L19 6"/>',
            'waiting_parts' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
            'resume' => '<path d="M3 12a9 9 0 1 1 3 6.7M3 18v-6h6"/><path d="M11 8l6 4-6 4z"/>',
            'return' => '<path d="M9 7l-5 5 5 5M4 12h11a5 5 0 0 1 5 5"/>',
            'whatsapp' => '<path d="M5 19l-1 2 4-1a9 9 0 1 0-4-8.5A9 9 0 0 0 5 19z"/><path d="M9 8l2 3-1 1c1 2 2 3 4 4l1-1 3 1c-1 3-3 2-5 1-3-1-6-4-6-7 0-1 1-2 2-2z"/>',
            'receipt' => '<path d="M5 3l3 2 4-2 4 2 3-2v18l-3-2-4 2-4-2-3 2zM9 9h6M9 13h6M9 17h3"/>',
            'invoice' => '<path d="M6 3h8l5 5v13H6zM14 3v5h5M9 12h7M9 16h7"/>',
            'sticker' => '<path d="M4 4h16v10l-6 6H4zM14 20v-6h6M8 8h8"/>',
            'payment' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/>',
            'edit' => '<path d="M4 20h4L19 9l-4-4L4 16zM13 7l4 4"/>',
            'delete' => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
        ];
        return '<svg class="fm-action-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $paths[$key] . '</svg>';
    }

    public static function boardShortcuts(array $user, array $r): string
    {
        if (!fm_can($user, 'repair.view')) return '';
        $url = 'repair.php?id=' . (int) $r['id'];
        $parts = (int) ($r['part_qty'] ?? 0);
        $wa = self::statusWhatsApp($r);
        $h = '<div class="fm-ticket-shortcuts">';
        if ($wa !== null) $h .= '<a class="fm-shortcut fm-sc-wa" href="' . fe($wa) . '" target="_blank" rel="noopener noreferrer" title="Kemas kini status melalui WhatsApp" aria-label="Kemas kini status melalui WhatsApp">' . self::actionIcon('whatsapp') . '</a>';
        else $h .= '<button type="button" class="fm-shortcut" disabled title="Nombor telefon tidak sah" aria-label="WhatsApp: nombor telefon tidak sah">' . self::actionIcon('whatsapp') . '</button>';
        foreach (['invoice'=>'Invois', 'sticker'=>'Sticker'] as $kind => $label) {
            $h .= '<a class="fm-shortcut fm-sc-print" href="' . fe($url . '&print=' . $kind) . '" title="Cetak ' . fe($label) . '" aria-label="Cetak ' . fe($label) . '">' . self::actionIcon($kind) . '</a>';
        }
        if (fm_can($user, 'payment.create')) {
            if (!empty($r['fully_paid'])) {
                $h .= '<button type="button" class="fm-shortcut fm-sc-pay" disabled title="Sudah dibayar penuh" aria-label="Payment: sudah dibayar penuh">' . self::actionIcon('payment') . '</button>';
            } else $h .= $parts > 0 && !in_array($r['status'], FmRepair::FINAL, true)
                ? '<a class="fm-shortcut fm-sc-pay" href="' . fe($url . '&pay=1') . '" title="Payment" aria-label="Payment">' . self::actionIcon('payment') . '</a>'
                : '<button type="button" class="fm-shortcut fm-sc-pay" disabled title="Tambah alat ganti dahulu" aria-label="Payment: tambah alat ganti dahulu">' . self::actionIcon('payment') . '</button>';
        }
        return $h . '</div>';
    }

    public static function pickerUrl(int $id, string $layout = 'grid', string $q = '', int $page = 1): string
    {
        return 'repair.php?' . http_build_query(['id'=>$id, 'focus'=>'parts', 'layout'=>$layout === 'list' ? 'list' : 'grid', 'q'=>$q, 'pg'=>max(1, min(FmRepair::PICKER_MAX_PAGE, $page))], '', '&', PHP_QUERY_RFC3986);
    }

    public static function partPicker(array $u, array $r, array $selected, array $catalog, string $csrf, string $layout, string $q, int $page, string $error = '', string $notice = ''): string
    {
        if (!fm_can($u, 'repair.parts') || in_array($r['status'], FmRepair::FINAL, true)) return '<p class="error">Tiket tidak boleh dikemas kini.</p>';
        $id = (int) $r['id'];
        $layout = $layout === 'list' ? 'list' : 'grid';
        $page = max(1, min(FmRepair::PICKER_MAX_PAGE, $page));
        $keep = '<input type="hidden" name="back" value="picker"><input type="hidden" name="layout" value="' . fe($layout) . '"><input type="hidden" name="q" value="' . fe($q) . '"><input type="hidden" name="pg" value="' . $page . '">';
        $url = static fn(string $mode, int $pg): string => fe(self::pickerUrl($id, $mode, $q, $pg));
        $h = '<div class="fm-picker"><div class="fm-picker-head"><div><a class="fm-back" href="repair.php">&larr; Tiket aktif</a><h2>Pilih alat ganti</h2><p class="muted small">' . fe($r['ticket_no']) . ' · ' . fe($r['device_brand'] . ' ' . $r['device_model']) . '</p></div><div class="fm-picker-branch"><span class="muted small">Cawangan tiket</span><strong>' . fe($r['branch_name']) . '</strong></div></div>'
            . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
            . ($notice !== '' ? '<p class="fm-notice" role="status">' . fe($notice) . '</p>' : '')
            . '<div class="fm-picker-body"><section class="fm-picker-catalog"><div class="fm-picker-tools"><form method="get" action="repair.php" class="fm-picker-search" data-fm-auto><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="focus" value="parts"><input type="hidden" name="layout" value="' . fe($layout) . '"><input type="search" name="q" aria-label="Cari alat ganti" placeholder="Cari nama, kod item, kategori..." maxlength="60" value="' . fe($q) . '"><button type="submit">Cari</button>' . ($q !== '' ? '<a class="btn ghost" href="' . fe(self::pickerUrl($id, $layout, '', 1)) . '">Reset</a>' : '') . '</form><nav class="fm-picker-toggle" aria-label="Paparan katalog">';
        foreach (['grid'=>'Grid View', 'list'=>'List View'] as $mode=>$label) {
            $h .= '<a class="' . ($mode === $layout ? 'is-on' : '') . '" href="' . $url($mode, $page) . '"' . ($mode === $layout ? ' aria-current="page"' : '') . '>' . $label . '</a>';
        }
        $h .= '</nav></div><p class="muted small">Harga jual semasa · stok tersedia selepas tempahan · tekan kad item untuk tambah ke tiket (kuantiti 1)</p><div class="fm-picker-items fm-picker-' . $layout . '">';
        $canReq = fm_can($u, 'transfer.request') && ($r['branch_name'] ?? '') !== FmParts::STORE_NAME;
        $dialogs = '';
        foreach ($catalog['rows'] as $p) {
            $pid = (int) $p['id'];
            $qty = max(0, (int) $p['qty']);
            $image = !empty($p['has_image']) && fm_can($u, 'parts.view')
                ? '<img loading="lazy" src="inventory.php?img=' . $pid . '" alt="Gambar ' . fe($p['name']) . '">'
                : '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 5 9-5M12 12v9"/></svg>';
            $meta = implode(' · ', array_filter([(string) $p['sku'], (string) ($p['brand'] ?? '')], static fn($v) => $v !== ''));
            $wm = (int) ($p['warranty_months'] ?? 0);
            $warranty = $wm > 0 ? '<span class="muted small fm-picker-warranty">' . ($wm === 12 ? 'Waranti setahun' : 'Waranti ' . $wm . ' bulan') . ' <span class="fm-pill fm-ok fm-active-tag">ACTIVE</span></span>' : '<span class="muted small">Waranti: Tiada</span>';
            $hit = $qty > 0
                ? '<form method="post" action="repair.php" class="fm-picker-add fm-picker-hitform">' . self::act('part_add', $id) . self::hidden($csrf) . $keep . '<input type="hidden" name="part_id" value="' . $pid . '"><input type="hidden" name="qty" value="1"><button type="submit" class="fm-picker-hit" aria-label="' . fe('Tambah ' . $p['name'] . ' ke tiket') . '"></button></form>'
                : '';
            $h .= '<article class="fm-picker-item' . ($qty > 0 ? ' is-avail' : ' is-out') . '">' . $hit . '<div class="fm-picker-pic">' . $image . '</div><div class="fm-picker-name"><strong>' . fe($p['name']) . '</strong><span class="fm-picker-code">' . fe($meta) . '</span>' . $warranty . '</div><div class="fm-picker-price"><b>' . self::m((int) $p['price_sen']) . '</b>' . ($canReq ? '<button type="button" class="fm-pill fm-pill-btn ' : '<span class="fm-pill ') . ($qty >= FmParts::LOW ? 'fm-ok' : ($qty > 0 ? 'fm-warn' : 'fm-bad')) . '"' . ($canReq ? ' data-fm-dlg="fm-rq-' . $pid . '" title="Minta stok dari ' . fe(FmParts::STORE_NAME) . '" aria-label="' . fe('Minta stok ' . $p['name'] . ' (stok semasa ' . $qty . ')') . '"' : '') . '>' . ($qty > 0 ? $qty . ' stok' : 'Habis') . ($canReq ? '</button>' : '</span>') . '</div>';
            if ($canReq) {
                $sq = ($p['store_qty'] ?? null) === null ? null : max(0, (int) $p['store_qty']);
                $dialogs .= '<dialog class="fm-modal fm-rq-modal" id="fm-rq-' . $pid . '" aria-labelledby="fm-rq-h' . $pid . '"><div class="fm-section-head"><h3 id="fm-rq-h' . $pid . '">Minta stok</h3><button type="button" class="ghost" data-fm-dlg-close>Tutup</button></div>'
                    . '<form method="post" action="repair.php" class="fm-rq-form">' . self::act('stock_req', $id) . self::hidden($csrf) . $keep . '<input type="hidden" name="part_id" value="' . $pid . '">'
                    . '<dl class="fm-rq-info"><dt>Item</dt><dd><strong>' . fe($p['name']) . '</strong></dd><dt>' . fe(FmParts::STORE_NAME) . '</dt><dd><strong>' . ($sq === null ? 'Tiada rekod' : (string) $sq) . '</strong></dd><dt>Stok ' . fe((string) $r['branch_name']) . '</dt><dd>' . $qty . '</dd></dl>'
                    . ($sq === null ? '<p class="error">Item ini tiada rekod di ' . fe(FmParts::STORE_NAME) . '.</p>' : '<label>Kuantiti<input type="number" name="qty" min="1" max="1000" value="1" required inputmode="numeric"></label><label>Nota<input type="text" name="note" maxlength="150" placeholder="Nota (pilihan)"></label><div class="fm-rq-actions"><button type="submit">Hantar permintaan</button><button type="button" class="ghost" data-fm-dlg-close>Batal</button></div><p class="muted small">Permintaan masuk Pindah stok untuk cawangan ' . fe((string) $r['branch_name']) . '. Item yang sudah dipilih pada tiket tidak berubah.</p>')
                    . '</form></dialog>';
            }
            if ($qty <= 0) {
                $h .= '<button type="button" disabled class="fm-picker-unavailable">Stok habis</button>';
            }
            $h .= '</article>';
        }
        if (!$catalog['rows']) $h .= '<p class="muted">Tiada item dijumpai.</p>';
        $pages = max(1, (int) ($catalog['pages'] ?? 1));
        $h .= '</div>' . $dialogs . '<div class="fm-picker-pages">' . ($pages > 1 ? self::roundPager($page, $pages, (int) ($catalog['total'] ?? 0), 'item', static fn (int $n): string => self::pickerUrl($id, $layout, $q, $n)) : '') . '</div>';
        $h .= '</section><aside class="fm-picker-cart" aria-label="Item dipilih"><h3>Item dipilih</h3><p class="muted small">' . fe($r['customer_name']) . ' · ' . fe($r['ticket_no']) . '</p>';
        $total = 0; $units = 0; $no = 0;
        $canCharge = fm_can($u, 'repair.charge') && $r['status'] !== 'rejected';
        $canEdit = fm_can($u, 'repair.parts') && !in_array($r['status'], ['collected', 'cancelled', 'rejected'], true);
        foreach ($selected as $p) {
            $no++;
            $n = (int) $p['qty'];
            $rp = (int) $p['id'];
            $sum = $n * (int) $p['unit_price_sen'];
            $units += $n; $total += $sum;
            $w = (int) ($p['line_warranty'] ?? $p['item_warranty'] ?? $p['warranty_months'] ?? 0);
            $fid = 'fm-pl-' . $rp;
            $wsel = '<select name="warranty" form="' . $fid . '" aria-label="Waranti ' . fe($p['name']) . '"' . ($canEdit ? '' : ' disabled') . '>';
            if (!isset(FmRepair::LINE_WARRANTY[$w])) $wsel .= '<option value="' . $w . '" selected>' . $w . ' bulan</option>';
            foreach (FmRepair::LINE_WARRANTY as $wv => $wl) $wsel .= '<option value="' . $wv . '"' . ($w === $wv ? ' selected' : '') . '>' . $wl . '</option>';
            $wsel .= '</select>';
            $priceIn = $canCharge && $canEdit
                ? '<input type="number" name="unit_price" form="' . $fid . '" min="0" max="9999999.99" step="0.01" required value="' . number_format((int) $p['unit_price_sen'] / 100, 2, '.', '') . '" aria-label="Harga unit ' . fe($p['name']) . '">'
                : '<span class="fm-pl-static">' . number_format((int) $p['unit_price_sen'] / 100, 2) . '</span>';
            $qtyIn = $canEdit && (int) $p['deducted'] === 0
                ? '<input type="number" name="qty" form="' . $fid . '" min="1" max="100000" step="1" required value="' . $n . '" inputmode="numeric" aria-label="Kuantiti ' . fe($p['name']) . '">'
                : '<span class="fm-pl-static">' . $n . '</span>';
            $h .= '<div class="fm-pl-row"><span class="fm-pl-no">' . $no . '</span><div class="fm-pl-name"><strong>' . fe($p['name']) . '</strong><span class="muted small">' . fe($p['sku']) . ' · ' . ((int) $p['deducted'] === 1 ? 'Stok ditolak' : 'Stok ditempah') . '</span></div>'
                . ($canEdit ? '<form method="post" action="repair.php" class="fm-pl-del">' . self::act('part_remove', $id) . self::hidden($csrf) . $keep . '<input type="hidden" name="rp" value="' . $rp . '"><button type="submit" class="ghost" aria-label="Buang ' . fe($p['name']) . '" title="Buang item">×</button></form>' : '')
                . '<div class="fm-pl-fields"><label><span>Waranti</span>' . $wsel . '</label><label><span>Harga (RM)</span>' . $priceIn . '</label><label><span>Qty</span>' . $qtyIn . '</label></div>'
                . '<div class="fm-pl-sum"><span class="muted small">' . $n . ' × ' . self::m((int) $p['unit_price_sen']) . '</span><b>' . self::m($sum) . '</b>'
                . ($canEdit ? '<form method="post" action="repair.php" id="' . $fid . '" class="fm-pl-form" data-fm-pl>' . self::act('part_line', $id) . self::hidden($csrf) . $keep . '<input type="hidden" name="rp" value="' . $rp . '"><button type="submit" class="ghost">Simpan</button></form>' : '')
                . '</div></div>';
        }
        if (!$selected) $h .= '<p class="muted">Belum ada item dipilih.</p>';
        return $h . '<div class="fm-picker-total"><span>' . $units . ' unit</span><strong>' . self::m($total) . '</strong></div><p class="muted small">Tambah atau Buang terus menyimpan perubahan; tukar Waranti, Harga atau Qty dan perubahan disimpan sendiri. Jumlah alat ganti sahaja; upah dan bayaran di detail tiket.</p><a class="btn fm-picker-done" href="repair.php">Selesai · Tiket aktif</a><a class="fm-picker-detail" href="repair.php?id=' . $id . '">Lihat detail tiket</a></aside></div></div>';
    }

    public static function boardParts(array $user, array $r): string
    {
        $qty = max(0, (int) ($r['part_qty'] ?? 0));
        $label = $qty > 0 ? $qty . ' unit' : 'Kosong';
        if (!fm_can($user, 'repair.parts')) {
            return '<span class="fm-pill ' . ($qty > 0 ? 'fm-ok' : 'fm-bad') . '">' . fe($label) . '</span>';
        }
        return '<a class="fm-shortcut fm-sc-parts ' . ($qty > 0 ? 'fm-sc-parts-filled' : 'fm-sc-parts-empty') . '" href="repair.php?id=' . (int) $r['id'] . '&amp;focus=parts" title="Kemas kini alat ganti" aria-label="' . fe('Kemas kini alat ganti: ' . $label) . '">' . fe($label) . '</a>';
    }

    /** @param list<array<string,mixed>> $rows */
    /** Smart status controls use only the existing transition and permission rules. */
    public static function statusChoices(array $u, array $r): array
    {
        if (!fm_can($u, 'repair.update')) return [];
        return array_values(array_filter(FmRepair::nextStatuses((string) $r['status']), static fn(string $s): bool => $s !== 'collected' && ($s !== 'cancelled' || fm_can($u, 'repair.cancel'))));
    }

    public static function smartStatus(array $u, array $r, string $csrf, string $back = 'board', string $group = '', array $old = [], string $search = ''): string
    {
        $next = self::statusChoices($u, $r);
        $id = (int) $r['id'];
        $labels = ['diagnosing'=>'Repair · Diagnosis', 'repairing'=>'Repair', 'waiting_parts'=>'Pending · Tunggu part', 'ready'=>'Complete', 'rejected'=>'Reject', 'cancelled'=>'Cancelled'];
        $h = '<div class="fm-smart"><div class="fm-smart-info"><strong>' . fe($r['ticket_no']) . ' · ' . fe($r['device_brand'] . ' ' . $r['device_model']) . '</strong><span class="muted small">' . fe($r['branch_name'] ?? '') . '</span><span>Status semasa: ' . self::badge((string) $r['status'], (string) ($r['kind'] ?? '')) . ' · ' . fe(FmRepair::STATUSES[$r['status']] ?? '') . '</span></div>';
        if (!$next) return $h . '<p class="muted">Tiada pertukaran status tersedia.</p><a class="fm-back" href="repair.php?id=' . $id . '">Lihat tiket / Bayar &amp; serah</a></div>';
        $h .= '<form method="post" action="repair.php" data-fm-smart-form>' . self::act('smart_status', $id) . self::hidden($csrf)
            . '<input type="hidden" name="expected" value="' . fe($r['status']) . '"><input type="hidden" name="back" value="' . fe($back) . '"><input type="hidden" name="g" value="' . fe($group) . '"><input type="hidden" name="return_q" value="' . fe($search) . '"><fieldset class="fm-smart-options"><legend>Pilih status baharu</legend>';
        foreach ($next as $st) {
            $h .= '<label class="fm-smart-option"><input type="radio" name="status" required value="' . fe($st) . '"' . (($old['status'] ?? '') === $st ? ' checked' : '') . '><span class="fm-smart-card fm-smart-' . fe($st) . '"><strong>' . fe($labels[$st] ?? $st) . '</strong><small>' . fe(FmRepair::STATUSES[$st]) . '</small></span></label>';
        }
        $h .= '</fieldset><fieldset class="fm-smart-tags"><legend>Laporan pantas (pilih satu sahaja)</legend>';
        foreach (FmRepair::REPORT_TAGS as $tag) {
            $h .= '<label class="fm-chip"><input type="radio" name="report[]" value="' . fe($tag) . '"' . (in_array($tag, $old['report'] ?? [], true) ? ' checked' : '') . '><span>' . fe($tag) . '</span></label>';
        }
        return $h . '</fieldset><div class="fm-smart-note-head"><span>Laporan juruteknik</span><button type="button" class="ghost fm-smart-reset" data-fm-report-reset hidden>Reset</button></div><label>Catatan juruteknik (wajib untuk Reject / Cancelled)<textarea name="note" rows="3" maxlength="500" placeholder="Masukkan laporan...">' . fe($old['note'] ?? '') . '</textarea></label><p class="muted small">Laporan disimpan dalam sejarah status. WhatsApp dihantar secara manual sahaja.</p><button type="submit" class="fm-smart-save">Simpan status</button></form><a class="fm-back" href="repair.php?id=' . $id . '">Lihat detail tiket / Bayar &amp; serah</a></div>';
    }

    /** The status cell and action shortcut share exactly one dialog per ticket. */
    public static function tableStatus(array $u, array $r, string $csrf, string $back = 'board', string $group = '', string $search = ''): array
    {
        $badge = self::badge((string) $r['status'], (string) ($r['kind'] ?? ''));
        if ($r['status'] === 'collected' || !fm_can($u, 'repair.update')) return ['cell'=>$badge,'action'=>'','dialog'=>''];
        $id = (int) $r['id'];
        $modalId = 'fm-smart-' . $id;
        $href = 'repair.php?' . http_build_query(['id'=>$id,'focus'=>'status','back'=>$back,'g'=>$group,'q'=>$search], '', '&', PHP_QUERY_RFC3986);
        $attrs = ' href="' . fe($href) . '" data-fm-smart-open="' . $modalId . '" aria-haspopup="dialog" aria-controls="' . $modalId . '"';
        $cell = '<a class="fm-status-trigger"' . $attrs . ' aria-label="Lihat / update status ' . fe($r['ticket_no']) . '">' . $badge . '</a>';
        $action = self::statusChoices($u, $r) ? '<a class="fm-shortcut fm-sc-status"' . $attrs . ' title="Update status" aria-label="Update status">' . self::actionIcon('start') . '</a>' : '';
        $dialog = '<dialog class="fm-smart-dialog" id="' . $modalId . '" aria-labelledby="' . $modalId . '-title"><div class="fm-smart-head"><h2 id="' . $modalId . '-title">Update status</h2><button type="button" class="ghost" data-fm-smart-close aria-label="Tutup">×</button></div>' . self::smartStatus($u, $r, $csrf, $back, $group, [], $search) . '</dialog>';
        return ['cell'=>$cell,'action'=>$action,'dialog'=>$dialog];
    }

    public const BOARD_PER_PAGE = 10;

    public static function board(array $user, array $rows, bool $mine, string $csrf, string $group = '', string $date = '', int $page = 1, string $q = '', int $branch = 0, array $branches = [], callable|array $edit = [], bool $all = false): string
    {
        $back = $all ? 'all' : ($mine ? 'mine' : 'board');
        $view = $all ? 'all' : ($mine ? 'mine' : 'board');
        // V2.64 Penapis tarikh diterima (d=YYYY-MM-DD, kosong = semua) dikenakan sebelum kiraan/penapis status.
        $date = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $dm) && checkdate((int) $dm[2], (int) $dm[3], (int) $dm[1]) ? $date : '';
        if ($date !== '') {
            $rows = array_values(array_filter($rows, static fn (array $r): bool => (string) ($r['created_date'] ?? '') === $date));
        }
        $q = trim(mb_substr($q, 0, 60));
        $extra = ($date !== '' ? ['d' => $date] : []) + ($q !== '' ? ['q' => $q] : []) + ($branch > 0 ? ['branch' => (string) $branch] : []);
        $base = 'repair.php?view=' . $view . ($extra ? '&' . http_build_query($extra) : '');
        $html = '<div class="row"><h2>' . ($all ? 'Semua tiket' : ($mine ? 'Tiket saya' : 'Tiket aktif')) . '</h2>'
            . (fm_can($user, 'repair.create') ? '<a class="btn" href="repair.php?view=new">+ Invois</a>' : '') . '</div>';
        // V2.58 Penapis kumpulan status dengan bilangan, berwarna ikut lencana status. Semua/status/Lewat = tiket aktif sahaja;
        // Refund = mana-mana tiket (termasuk sudah diambil/dibatalkan) yang ada rekod refund.
        $activeRows = $all ? $rows : array_values(array_filter($rows, static fn (array $r): bool => !in_array($r['status'], FmRepair::FINAL, true)));
        $refundRows = array_values(array_filter($rows, static fn (array $r): bool => !empty($r['has_refund'])));
        $html .= '<nav class="fm-filter" aria-label="Tapis status"><a href="' . fe($base) . '"' . ($group === '' ? ' class="is-on"' : '') . '>Semua <span>' . count($activeRows) . '</span></a>';
        $late = count(array_filter($activeRows, static fn (array $r): bool => !empty($r['late'])));
        $group = ['Baru'=>'Pending', 'Sedang dibaiki'=>'Repair', 'Tunggu part'=>'Pending', 'Siap'=>'Complete'][$group] ?? $group;
        foreach (self::COLUMNS as $label) {
            $n = count(array_filter($activeRows, static fn (array $r): bool => FmRepair::displayStatus($r) === $label));
            $html .= '<a class="fm-st-f fm-st-' . strtolower($label) . ($group === $label ? ' is-on' : '') . '" href="' . fe($base . '&g=' . rawurlencode($label)) . '">' . fe($label) . ' <span>' . $n . '</span></a>';
        }
        $html .= '<a class="fm-st-f fm-st-refund' . ($group === 'Refund' ? ' is-on' : '') . '" href="' . fe($base . '&g=Refund') . '">Refund <span>' . count($refundRows) . '</span></a>';
        $html .= '<a class="fm-st-f fm-st-lewat' . ($group === 'Lewat' ? ' is-on' : '') . '" href="' . fe($base . '&g=Lewat') . '">Lewat <span class="' . ($late ? 'bad' : '') . '">' . $late . '</span></a></nav>';
        $bo = '<option value="0">Semua cawangan</option>';
        foreach ($branches as $bb) {
            $bo .= '<option value="' . (int) $bb['id'] . '"' . ((int) $bb['id'] === $branch ? ' selected' : '') . '>' . fe((string) $bb['name']) . '</option>';
        }
        $filtered = $date !== '' || $q !== '' || $branch > 0;
        $html .= '<form method="get" action="repair.php" class="panel fm-card fm-paid-filter fm-sp-filter fm-board-filter" data-fm-auto><input type="hidden" name="view" value="' . $view . '">' . ($group !== '' ? '<input type="hidden" name="g" value="' . fe($group) . '">' : '')
            . '<div class="fm-paid-grid"><label class="fm-paid-q">Cari no tiket, nama atau telefon<input type="search" name="q" maxlength="60" value="' . fe($q) . '"></label>'
            . (count($branches) > 1 ? '<label>Cawangan<select name="branch">' . $bo . '</select></label>' : '')
            . '<label>Tarikh diterima<input type="date" name="d" value="' . fe($date) . '" max="' . date('Y-m-d') . '"></label></div>'
            . '<button type="submit" class="ghost">Tapis</button>' . ($filtered ? ' <a class="btn ghost" href="repair.php?view=' . $view . ($group !== '' ? '&amp;g=' . rawurlencode($group) : '') . '">Reset</a>' : '') . '</form>';
        if ($group === 'Lewat') {
            $rows = array_values(array_filter($activeRows, static fn (array $r): bool => !empty($r['late'])));
        } elseif ($group === 'Refund') {
            $rows = $refundRows;
        } elseif (in_array($group, self::COLUMNS, true)) {
            $rows = array_values(array_filter($activeRows, static fn (array $r): bool => FmRepair::displayStatus($r) === $group));
        } else {
            $rows = $activeRows;
        }
        if (!$rows) {
            return $html . '<p class="muted">Tiada tiket.</p>';
        }
        $totalRows = count($rows);
        $pages = max(1, (int) ceil($totalRows / self::BOARD_PER_PAGE));
        $page = min(max(1, $page), $pages);
        $rows = array_slice($rows, ($page - 1) * self::BOARD_PER_PAGE, self::BOARD_PER_PAGE);
        if (is_callable($edit)) $edit = $edit(array_map(static fn (array $x): int => (int) $x['id'], $rows));
        $html .= '<div class="fm-table-wrap"><table class="fm-list fm-board-tbl"><thead><tr><th>Tiket</th><th>Peranti &amp; kerosakan</th><th>Pelanggan</th><th>Juruteknik</th><th>Alat ganti</th><th>Status</th><th>Siap</th><th>Tindakan</th></tr></thead><tbody>';
        $dialogs = '';
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $statusUi = self::tableStatus($user, $r, $csrf, $back, $group);
            $btns = $statusUi['action'];
            $dialogs .= $statusUi['dialog'];
            $html .= '<tr' . (!empty($r['late']) ? ' class="is-late"' : '') . '>'
                . '<td><a class="fm-tno" href="repair.php?id=' . $id . '"' . (isset($edit[$id]) ? ' data-fm-inv="fm-te-' . $id . '"' : '') . '>' . fe($r['ticket_no']) . '</a><span class="muted small">' . fe(self::ago((int) $r['age_min'])) . '</span></td>'
                . '<td><strong>' . fe($r['device_brand'] . ' ' . $r['device_model']) . '</strong><span class="muted small">' . fe($r['package_name'] ?? mb_strimwidth((string) $r['issue'], 0, 50, '…')) . '</span></td>'
                . '<td>' . fe($r['customer_name']) . '</td>'
                . '<td>' . ($r['tech_name'] !== null ? fe($r['tech_name']) : '<span class="fm-pill fm-bad">Belum assign</span>') . '</td>'
                . '<td><div class="fm-part-cell">' . self::boardParts($user, $r) . '</div></td>'
                . '<td>' . $statusUi['cell'] . '</td>'
                . '<td>' . self::due($r) . '</td>'
                . '<td><div class="fm-board-actions"><div class="fm-acts">' . ($btns !== '' && fm_can($user, 'repair.update') ? $btns : '') . '</div>' . self::boardShortcuts($user, $r) . '</div></td></tr>';
        }
        $keepPg = ['view' => $view] + ($group !== '' ? ['g' => $group] : []) + $extra;
        return $html . '</tbody></table></div>' . $dialogs . self::ticketDialogs($rows, $edit, $view) . self::roundPager($page, $pages, $totalRows, 'tiket', static fn (int $n): string => 'repair.php?' . http_build_query($keepPg + ['pg' => $n]));
    }

    /** @param list<array<string,mixed>> $rows */
    public static function list(array $rows, ?string $status, string $search, array $user = [], string $csrf = '', array $edit = []): string
    {
        $opts = '<option value="">Semua status</option>';
        foreach (FmRepair::DISPLAY_STATUSES as $label) {
            $k = 'group:' . $label;
            $opts .= '<option value="' . fe($k) . '"' . ($k === $status ? ' selected' : '') . '>' . fe($label) . '</option>';
        }
        if ($status !== null && isset(FmRepair::STATUSES[$status])) {
            $opts .= '<option value="' . fe($status) . '" selected>' . fe(FmRepair::displayStatus(['status' => $status]) . ' · ' . FmRepair::STATUSES[$status]) . '</option>';
        }
        $html = '<div class="row"><h2>Semua tiket</h2></div>'
            . '<form class="filters" method="get" action="repair.php" data-fm-auto><input type="hidden" name="view" value="all">'
            . '<input type="search" name="q" placeholder="Cari tiket, nama, telefon, IMEI" maxlength="60" value="' . fe($search) . '">'
            . '<select name="status">' . $opts . '</select><button type="submit">Tapis</button>' . (($search !== '' || ($status !== null && $status !== '')) ? '<a class="btn ghost" href="repair.php?view=all">Reset</a>' : '') . '</form>';
        if (!$rows) {
            return $html . '<p class="muted">Tiada tiket.</p>';
        }
        $html .= '<div class="fm-table-wrap"><table><thead><tr><th>Tiket</th><th>Pelanggan</th><th>Peranti</th><th>Pakej</th><th>Juruteknik</th><th>Status</th><th>Cawangan</th><th>Tarikh</th></tr></thead><tbody>';
        $dialogs = '';
        foreach ($rows as $r) {
            $statusUi = self::tableStatus($user, $r, $csrf, 'all', $status ?? '', $search);
            $dialogs .= $statusUi['dialog'];
            $html .= '<tr><td><a href="repair.php?id=' . (int) $r['id'] . '"' . (isset($edit[(int) $r['id']]) ? ' data-fm-inv="fm-te-' . (int) $r['id'] . '"' : '') . '>' . fe($r['ticket_no']) . '</a></td>'
                . '<td>' . fe($r['customer_name']) . '<br><span class="muted">' . fe($r['customer_phone']) . '</span></td>'
                . '<td>' . fe($r['device_brand'] . ' ' . $r['device_model']) . '</td>'
                . '<td>' . fe($r['package_name'] ?? '-') . '</td>'
                . '<td>' . fe($r['tech_name'] ?? '-') . '</td>'
                . '<td>' . $statusUi['cell'] . '</td>'
                . '<td>' . fe($r['branch_name']) . '</td>'
                . '<td>' . fe(substr((string) $r['created_at'], 0, 16)) . '</td></tr>';
        }
        return $html . '</tbody></table></div>' . $dialogs . self::ticketDialogs($rows, $edit, 'all');
    }

    /**
     * Skrin 1: terima peranti.
     * @param array{branches:list<array<string,mixed>>,packages:list<array<string,mixed>>,techs:list<array<string,mixed>>,lookup:?array,phone:string,can_passcode:bool} $d
     * @param array<string,mixed> $old
     * @param array<string,string> $errors
     */
    public static function form(string $csrf, bool $isOwner, array $d, array $old = [], array $errors = []): string
    {
        $html = '<div class="row"><h2>Invois</h2><a class="fm-back" href="repair.php">&larr; Tiket aktif</a></div>';
        if (!$d['branches']) {
            return $html . '<p class="error">Akaun anda tiada cawangan. Hubungi admin.</p>';
        }
        $err = static fn (string $k): string => isset($errors[$k]) ? '<span class="error">' . fe($errors[$k]) . '</span>' : '';
        $val = static fn (string $k, string $def = ''): string => fe($old[$k] ?? $def);
        $field = static fn (string $name, string $label, string $attrs = '', string $def = ''): string =>
            '<label>' . fe($label) . '<input name="' . $name . '" value="' . $val($name, $def) . '" ' . $attrs . '>' . $err($name) . '</label>';
        $sel = static function (string $name, array $opts, string $current): string {
            $o = '';
            foreach ($opts as $k => $label) {
                $o .= '<option value="' . fe($k) . '"' . ((string) $k === $current ? ' selected' : '') . '>' . fe($label) . '</option>';
            }
            return '<select name="' . fe($name) . '">' . $o . '</select>';
        };

        // Cari pelanggan lama (GET, tanpa JavaScript).
        $html .= '<section class="panel fm-card fm-lookup"><form method="get" action="repair.php" class="inline"><input type="hidden" name="view" value="new">'
            . '<label class="grow">Telefon pelanggan<input name="phone" inputmode="tel" maxlength="20" value="' . fe($d['phone']) . '" placeholder="cth. 0123456789"></label>'
            . '<button type="submit" class="ghost">Cari pelanggan</button></form>';
        if ($d['lookup'] !== null) {
            $html .= '<div class="fm-found"><span class="fm-pill fm-ok">PELANGGAN LAMA</span> <strong>' . fe($d['lookup']['name']) . '</strong><ul>';
            foreach ($d['lookup']['tickets'] as $t) {
                $html .= '<li><a href="repair.php?id=' . (int) $t['id'] . '">' . fe($t['ticket_no']) . '</a> · ' . fe($t['device_brand'] . ' ' . $t['device_model'])
                    . ' · ' . self::badge((string) $t['status']) . ' <span class="muted small">' . fe(substr((string) $t['created_at'], 0, 10)) . '</span></li>';
            }
            $html .= '</ul></div>';
        } elseif ($d['phone'] !== '') {
            $html .= '<p class="muted small">Pelanggan baru: tiada tiket terdahulu untuk nombor ini.</p>';
        }
        $html .= '</section>';

        $html .= '<form method="post" action="repair.php" class="fm-intake">' . self::act('create', 0) . self::hidden($csrf)
            . '<section class="panel fm-card"><div class="fm-section-head"><h3>Pelanggan &amp; peranti</h3></div><div class="fm-2">';
        if ($isOwner) {
            $o = [];
            foreach ($d['branches'] as $b) {
                $o[(string) $b['id']] = (string) $b['name'];
            }
            $html .= '<label>Cawangan' . $sel('branch_id', $o, (string) ($old['branch_id'] ?? '')) . $err('branch_id') . '</label>';
        }
        $html .= $field('customer_name', 'Nama pelanggan', 'required maxlength="100"', $d['lookup']['name'] ?? '')
            . $field('customer_phone', 'No. telefon', 'required maxlength="20" inputmode="tel"', $d['phone'])
            . $field('device_brand', 'Jenama', 'required maxlength="50" placeholder="cth. Samsung"')
            . $field('device_model', 'Model', 'required maxlength="80" placeholder="cth. Galaxy A54"')
            . $field('serial_imei', 'Serial / IMEI (pilihan)', 'maxlength="40"')
            . '</div>';
        // Pakej: satu sahaja. Borang terima hanya senaraikan Special Case (arahan owner); pakej biasa tidak dipaparkan.
        $pk = '<option value="">Tiada pakej</option><optgroup label="' . fe(FmPackages::KINDS['special']) . '">';
        foreach ($d['packages'] as $p) {
            if ($p['kind'] !== 'special') {
                continue;
            }
            $price = (int) $p['price_sen'] > 0 ? ' · ' . FmRepair::formatMoney((int) $p['price_sen']) : '';
            $pk .= '<option value="' . (int) $p['id'] . '"' . ((string) ($old['package_id'] ?? '') === (string) $p['id'] ? ' selected' : '') . '>' . fe($p['name'] . $price) . '</option>';
        }
        $pk .= '</optgroup>';
        $html .= ''
            . self::damageChips((array) ($old['damage'] ?? []))
            . '<label class="fm-issue"><span>Nyatakan kerosakan <span class="muted small">(wajib jika Lain-lain)</span></span><textarea name="issue" maxlength="1500" rows="3" placeholder="cth. Skrin retak penjuru kanan, sentuhan OK">' . $val('issue') . '</textarea>' . $err('issue') . '</label>'
            . '<label>Special Case (pilihan)<select name="package_id" aria-describedby="fm-intake-hint">' . $pk . '</select>' . $err('package_id') . '</label>'
            . '<p id="fm-intake-hint" class="muted small" data-fm-intake-hint aria-live="polite">Pilih kerosakan atau Special Case sahaja.</p>'
            . '<div class="fm-2"><label>Password telefon' . $sel('passcode_type', FmRepair::PASSCODE_TYPES, (string) ($old['passcode_type'] ?? 'none')) . '</label>'
            . ($d['can_passcode']
                ? '<label>Password / corak<input name="passcode" maxlength="40" autocomplete="off" placeholder="cth. 1234 atau L-3-7-9">' . $err('passcode') . '<span class="muted small">Disimpan berenkripsi. Dipadam bila tiket ditutup.</span></label>'
                : '<label>Password / corak<input name="passcode" disabled placeholder="Belum disetup oleh owner">' . $err('passcode') . '</label>')
            . '</div>'
            . '<label>Catatan pelanggan (keluar pada slip)<input name="customer_note" maxlength="500" value="' . $val('customer_note') . '" placeholder="cth. Cover dan SIM disimpan">' . $err('customer_note') . '</label>'
            . '</section>';

        // Lajur kanan: juruteknik, masa, kos, deposit.
        $techOpts = '<option value="">Belum assign</option>';
        $anyFull = false;
        $canOv = in_array($user['role'] ?? '', ['owner', 'admin'], true);
        foreach ($d['techs'] as $t) {
            $cur = (string) ($old['assigned_to'] ?? '') === (string) $t['id'];
            if (!$cur && empty($t['is_tech'])) {
                continue;
            }
            if (!empty($t['full']) && !$cur) {
                if ($canOv) {
                    $anyFull = true;
                    $techOpts .= '<option value="' . (int) $t['id'] . '" hidden disabled data-full="1">' . fe((string) ($t['display_name'] ?? $t['username'])) . '</option>';
                }
                continue;
            }
            $techOpts .= '<option value="' . (int) $t['id'] . '"' . ($cur ? ' selected' : '') . '>' . fe((string) ($t['display_name'] ?? $t['username'])) . '</option>';
        }
        $capBox = ($anyFull && in_array($user['role'] ?? '', ['owner', 'admin'], true))
            ? '<details class="small"><summary>Technician penuh? Langkau had</summary><label class="chk"><input type="checkbox" name="cap_override" value="1"' . (($old['cap_override'] ?? '') === '1' ? ' checked' : '') . '> Langkau had point</label><label>Sebab<input name="cap_reason" maxlength="200" value="' . $val('cap_reason') . '"></label><p class="muted small">Nama technician yang penuh dikunci. Tandakan langkau, isi sebab, dan pilih semula namanya (owner/admin sahaja).</p></details>'
            : '';
        $html .= '<section class="panel fm-card"><div class="fm-section-head"><h3>Kerja &amp; bayaran</h3></div>'
            . '<label>Juruteknik<select name="assigned_to">' . $techOpts . '</select>' . $err('assigned_to') . '</label>' . $capBox
            . '<label>Anggaran masa repair' . $sel('due', FmRepair::DUE, (string) ($old['due'] ?? 'pkg')) . $err('due') . '</label>'
            . $field('estimate', 'Anggaran kos (RM)', 'inputmode="decimal" placeholder="Kosong = harga pakej"')
            . '<div class="fm-2">' . $field('deposit', 'Deposit (RM)', 'inputmode="decimal" placeholder="0.00"')
            . '<label>Kaedah deposit' . $sel('deposit_method', FmRepair::METHODS, (string) ($old['deposit_method'] ?? 'cash')) . '</label></div>'
            . '<label>Nota juruteknik (dalaman, tidak keluar pada slip)<textarea name="tech_notes" maxlength="2000" rows="3">' . $val('tech_notes') . '</textarea>' . $err('tech_notes') . '</label>'
            . '<button type="submit" class="fm-big-btn">Simpan tiket</button>'
            . '</section></form>';
        return $html;
    }

    /**
     * Skrin 3: tiket (kerja, alat ganti, bayar & serah).
     * @param array<string,mixed> $d history, parts, payments, summary, available, techs, views, passcode, notice
     */
    /** V2.15: syarat pada invois servis (dari invois sistem lama). */
    public const TERMS = [
        'Saya bersetuju menyerahkan jagaan telefon saya di bawah kendalian syarikat.',
        'Resit ini harus diserahkan semasa membuat tuntutan barangan yang dibaiki.',
        'Barangan yang tidak dituntut dalam masa 2 bulan dari tarikh dimaklumkan akan dilupuskan tanpa notis bagi melunaskan kos pembaikan yang dikenakan ke atas barangan tersebut.',
        'Jika tidak dituntut, wang atau barangan anda akan dikira hangus.',
    ];
    public const PRINTS = ['invoice' => 'Invois', 'receipt' => 'Resit', 'sticker' => 'Sticker'];

    /** "1 bulan + 2 bulan" atau "Tiada waranti". */
    public static function warrantyText(array $r): string
    {
        $base = (int) ($r['warranty_days'] ?? 0);
        $extra = (int) ($r['warranty_extra_days'] ?? 0);
        if ($base + $extra === 0) {
            return 'Tiada waranti';
        }
        $note = is_string($r['warranty_note'] ?? null) ? ' (' . $r['warranty_note'] . ')' : '';
        $txt = trim(($base > 0 ? FmRepair::WARRANTY[$base] ?? ($base === 365 ? '12 bulan' : ($base % 30 === 0 ? ($base / 30) . ' bulan' : $base . ' hari')) : '') . ($extra > 0 ? ' ' . (FmRepair::WARRANTY_EXTRA[$extra] ?? '+' . $extra . ' hari') : ''));
        return $txt . $note;
    }

    /** Countdown baki waranti (bergerak setiap saat melalui fm.js); sah hingga akhir hari "Sehingga". */
    public static function warrantyCountdown(?string $until): string
    {
        if ($until === null || !($end = strtotime($until . ' 23:59:59'))) {
            return '-';
        }
        $secs = max(0, $end - time());
        return '<b class="fm-cd" data-fm-cd="' . $secs . '">' . fe(self::cdText($secs)) . '</b>';
    }

    public static function cdText(int $s): string
    {
        return intdiv($s, 86400) . 'h ' . sprintf('%02d', intdiv($s % 86400, 3600)) . 'j ' . sprintf('%02d', intdiv($s % 3600, 60)) . 'm ' . sprintf('%02d', $s % 60) . 's';
    }

    private static function dmy(?string $date): string
    {
        return $date === null ? '-' : date('d/m/Y', strtotime($date) ?: 0);
    }

    private static function prow(string $label, string $value): string
    {
        return '<div class="fm-pr-row"><dt>' . fe($label) . '</dt><dd>' . $value . '</dd></div>';
    }

    private static function pbrand(array $r, string $title): string
    {
        return fm_receipt_header_html((int) $r['branch_id'], (string) $r['branch_name'])
            . ($title === '' ? '' : '<h1 class="fm-pr-title">' . fe($title) . '</h1>');
    }

    /**
     * Dokumen cetak: invois (slip terima peranti), resit (bayaran) atau sticker 50x25mm.
     * Password telefon dan nota juruteknik TIDAK dicetak.
     * @param array<string,mixed> $r
     * @param array<string,mixed> $d summary, parts, payments
     */
    public static function printDoc(string $kind, array $r, array $d): string
    {
        $sum = $d['summary'];
        $m = [self::class, 'm'];
        $device = trim($r['device_brand'] . ' ' . $r['device_model']);
        $created = (string) $r['created_at'];
        if ($kind === 'sticker') {
            return '<div class="fm-stk"><b>' . fe($r['ticket_no']) . '</b><span>' . fe(mb_strimwidth((string) $r['customer_name'], 0, 24, '…')) . ' · ' . fe($r['customer_phone']) . '</span>'
                . '<span>' . fe(mb_strimwidth($device, 0, 30, '…')) . '</span><span>' . fe(mb_strimwidth(preg_replace('/\s+/', ' ', (string) $r['issue']), 0, 34, '…')) . '</span>'
                . '<span>' . fe(date('d/m/Y', strtotime($created) ?: 0)) . ' · ' . fe($r['tech_name'] ?? '-') . '</span></div>';
        }
        $head = '<dl class="fm-pr-dl">' . self::prow('No. invois', '<b>' . fe($r['ticket_no']) . '</b>')
            . self::prow('Tarikh', fe(date('d/m/Y', strtotime($created) ?: 0)))
            . self::prow('Masa', fe(substr($created, 11, 5)))
            . self::prow('Cawangan', fe($r['branch_name'])) . '</dl>';
        if ($kind === 'invoice') {
            $html = '<h2 class="fm-pr-need">RESIT INI DIPERLUKAN<br>UNTUK TUNTUTAN SEMULA</h2><p class="fm-pr-warnbox">SILA TANGGALKAN SIM CARD, MEMORY CARD DAN CASING. SEGALA KEHILANGAN DITANGGUNG SENDIRI</p>'
                . self::pbrand($r, 'INVOIS SERVIS') . '<div class="fm-b-top"><div><span class="fm-b-lbl">NO. INVOIS</span><b class="fm-b-no">' . fe($r['ticket_no']) . '</b>'
                . '<span class="fm-b-lbl">' . fe(date('d/m/Y', strtotime($created) ?: 0)) . ' · ' . fe(substr($created, 11, 5)) . ' · ' . fe($r['branch_name']) . '</span></div>'
                . '<span class="fm-b-pill">' . fe(strtoupper(FmRepair::displayStatus($r))) . '</span></div>'
                . '<div class="fm-b-box"><div><b>' . fe($r['customer_name']) . '</b> · ' . fe($r['customer_phone']) . '</div><div>' . fe($device) . ($r['serial_imei'] !== null ? ' · IMEI ' . fe($r['serial_imei']) : '') . '</div>'
                . '<div>KEROSAKAN: ' . fe(trim((string) preg_replace('/\s+/', ' ', (string) $r['issue']))) . '</div>'
                . ($r['package_name'] !== null ? '<small>PAKEJ: ' . fe($r['package_name']) . '</small>' : '')
                . '<small>CATATAN: ' . fe($r['customer_note'] ?? '-') . '</small></div>'
                . '<div class="fm-b-sum"><div><span>Kos repair</span><span>' . $m((int) $r['estimate_sen']) . '</span></div><div><span>Deposit</span><span>' . $m((int) $sum['paid_sen']) . '</span></div></div>'
                . '<div class="fm-b-tech"><span>Juruteknik: <b>' . fe($r['tech_name'] ?? '-') . '</b></span>'
                . (!empty($r['due_at']) ? '<span>Siap: <b>' . fe(date('d/m/Y H:i', strtotime((string) $r['due_at']) ?: 0)) . '</b></span>' : '') . '</div>'
                . '<section class="fm-pr-terms"><h2>PERINGATAN KERAS</h2><ol>';
            foreach (self::TERMS as $t) {
                $html .= '<li>' . fe($t) . '</li>';
            }
            return $html . '</ol></section>'
                . '<p class="fm-pr-foot">YOUR SATISFACTION OUR PRIORITY</p>';
        }
        // Resit (susun atur B: logo kiri, no. invois besar + status, kad pelanggan, item, blok jumlah)
        $bal = (int) $sum['balance_sen'];
        $money = static fn (int $sen): string => fe(number_format($sen / 100, 2));
        $html = self::pbrand($r, '') . '<div class="fm-b-top"><div><span class="fm-b-lbl">RESIT SERVIS</span><b class="fm-b-no">' . fe($r['ticket_no']) . '</b>'
            . '<span class="fm-b-lbl">' . fe(date('d/m/Y', strtotime($created) ?: 0)) . ' · ' . fe(substr($created, 11, 5)) . '</span></div>'
            . '<span class="fm-b-pill">' . ($bal > 0 ? 'BELUM LUNAS' : 'LUNAS') . '</span></div>'
            . '<div class="fm-b-box"><div><b>' . fe($r['customer_name']) . '</b> · ' . fe($r['customer_phone']) . '</div><div>' . fe($device) . '</div>'
            . '<div class="fm-b-fault"><b>Kerosakan:</b> ' . fe(trim((string) preg_replace('/\s+/', ' ', (string) $r['issue']))) . '</div>'
            . '<small>Juruteknik: ' . fe($r['tech_name'] ?? '-') . ' · Status: ' . fe(FmRepair::displayStatus($r) . (FmRepair::displayStatus($r) === 'Return' ? ' · ' . FmRepair::displayStatus(['status' => $r['status']]) : '')) . '</small></div>'
            . '<table class="fm-b-items"><tbody>';
        if ((int) $sum['labour_sen'] > 0 || !$d['parts']) {
            $html .= '<tr><td>Upah servis' . ($r['package_name'] !== null ? '<small>' . fe($r['package_name']) . '</small>' : '') . '</td><td>' . $money((int) $sum['labour_sen']) . '</td></tr>';
        }
        if ((int) ($sum['warranty_sen'] ?? 0) > 0) {
            $html .= '<tr><td>Waranti tambahan ' . fe(FmRepair::WARRANTY_EXTRA[(int) $r['warranty_extra_days']] ?? '') . '</td><td>' . $money((int) $sum['warranty_sen']) . '</td></tr>';
        }
        $html .= '</tbody></table>';
        if ($d['parts']) {
            // Ikut resit lama: CODE | WARRANTY | COST | QTY | SUBTOTAL, tanpa nama part (kod menggantikan nama).
            $html .= '<table class="fm-b-code"><thead><tr><th>CODE</th><th>WARRANTY</th><th>COST</th><th>QTY</th><th>SUBTOTAL</th></tr></thead><tbody>';
            foreach ($d['parts'] as $p) {
                $lw = (int) ($p['line_warranty'] ?? 0);
                $code = trim((string) ($p['barcode'] ?? '')) !== '' ? (string) $p['barcode'] : (string) ($p['sku'] ?? '');
                $html .= '<tr><td>' . fe($code) . '</td><td>' . ($lw === 99 ? '1 W' : ($lw > 0 ? $lw . ' M' : '-')) . '</td><td>' . $money((int) $p['unit_price_sen'])
                    . '</td><td>' . (int) $p['qty'] . '</td><td>RM ' . $money((int) $p['qty'] * (int) $p['unit_price_sen']) . '</td></tr>';
            }
            $html .= '</tbody></table>';
        }
        $html .= '<div class="fm-b-sum"><div><span>Jumlah</span><b>RM ' . $money((int) $sum['total_sen']) . '</b></div>';
        foreach ($d['payments'] as $pm) {
            $refund = $pm['type'] === 'refund';
            $html .= '<div><span>' . ($refund ? 'Refund' : 'Dibayar') . ' (' . fe(FmRepair::methodLabel((string) $pm['method'])) . ') ' . fe(date('d/m', strtotime((string) $pm['created_at']) ?: 0)) . '</span><span>' . ($refund ? '-' : '') . $money((int) $pm['amount_sen']) . '</span></div>';
        }
        if (!$d['payments']) {
            $html .= '<div><span>Tiada bayaran lagi</span><span></span></div>';
        }
        $html .= '<div class="fm-b-big"><span>' . ($bal > 0 ? 'BAKI' : ($bal < 0 ? 'LEBIHAN' : 'BAKI')) . '</span><span>RM ' . $money(abs($bal)) . '</span></div></div>'
            . (($r['parent_no'] ?? null) !== null ? '<p class="fm-b-war"><b>Tuntutan untuk:</b> ' . fe($r['parent_no']) . '</p>' : '')
            . '<p class="fm-b-foot">Simpan resit ini untuk tuntutan waranti.<br>YOUR SATISFACTION OUR PRIORITY</p>';
        // Voucher + FIXMOBILE GENG hanya bila resit LUNAS.
        if ($bal <= 0) {
            $html .= fm_receipt_voucher_html(strtotime($created) ?: time());
        }
        return $html;
    }

    private static function assignLog(array $rows): string
    {
        if (!$rows) {
            return '';
        }
        $h = '<p class="muted small">Sejarah tukar juruteknik</p><ul class="history">';
        foreach ($rows as $a) {
            $h .= '<li><span class="muted">' . fe(substr((string) $a['changed_at'], 0, 16)) . '</span> ' . fe($a['from_name'] ?? 'Belum assign') . ' &rarr; <b>' . fe($a['to_name'] ?? 'Belum assign') . '</b> oleh ' . fe($a['by_name'])
                . ($a['reason'] !== null ? ': ' . fe($a['reason']) : '') . '</li>';
        }
        return $h . '</ul>';
    }

    private static function warrantyBox(array $user, array $r, array $d, string $csrf): string
    {
        $id = (int) $r['id'];
        $until = $r['warranty_until'] ?? null;
        $active = $until !== null && $until >= date('Y-m-d');
        $head = '<span class="muted small">' . fe(self::warrantyText($r)) . '</span>' . ($active ? ' <span class="small">Baki ' . self::warrantyCountdown($until) . '</span>' : '');
        $h = '<section class="panel fm-card"><div class="fm-section-head"><h3>Waranti</h3>' . $head . '</div>';
        $editable = !in_array($r['status'], [...FmRepair::FINAL, 'rejected'], true) && fm_can($user, 'repair.charge');
        if ($editable) {
            $opt = static function (array $list, int $cur): string {
                $o = '';
                foreach ($list as $k => $label) {
                    $o .= '<option value="' . (int) $k . '"' . ((int) $k === $cur ? ' selected' : '') . '>' . fe($label) . '</option>';
                }
                return $o;
            };
            $h .= '<form method="post" action="repair.php" class="inline">' . self::act('warranty', $id) . self::hidden($csrf)
                . '<label>Waranti<select name="warranty_days">' . $opt(FmRepair::WARRANTY, (int) $r['warranty_days']) . '</select></label>'
                . ($r['kind'] !== 'warranty' ? '<label>Tambahan<select name="extra_days">' . $opt(FmRepair::WARRANTY_EXTRA, (int) $r['warranty_extra_days']) . '</select></label>'
                    . '<label>Harga tambahan (RM)<input name="extra_price" inputmode="decimal" class="fm-qty" value="' . fe(number_format((int) $r['warranty_extra_sen'] / 100, 2, '.', '')) . '"></label>' : '<input type="hidden" name="extra_days" value="0">')
                . '<button type="submit" class="ghost">Simpan waranti</button></form><p class="muted small">Tempoh waranti bermula pada tarikh peranti diambil. Harga tambahan masuk ke jumlah bayaran.</p>';
        } elseif ($until !== null) {
            $h .= '<p>' . ($active ? '<span class="fm-pill fm-ok">Aktif</span>' : '<span class="fm-pill fm-bad">Tamat</span>') . ' sehingga <b>' . fe(self::dmy($until)) . '</b></p>';
        } else {
            $h .= '<p class="muted small">' . ($r['status'] === 'collected' ? 'Tiket ini tiada waranti.' : 'Waranti tidak berkenaan.') . '</p>';
        }
        foreach ($d['claims'] ?? [] as $c) {
            $h .= '<p class="small">Tuntutan: <a href="repair.php?id=' . (int) $c['id'] . '">' . fe($c['ticket_no']) . '</a> ' . self::badge((string) $c['status']) . ' <span class="muted">' . fe(substr((string) $c['created_at'], 0, 10)) . ' · ' . fe($c['tech_name'] ?? '-') . '</span></p>';
        }
        if ($active && $r['status'] === 'collected' && fm_can($user, 'repair.create') && empty($d['open_claim'])) {
            $o = '<option value="">Juruteknik asal (' . fe($r['tech_name'] ?? 'belum assign') . ')</option>';
            foreach ($d['techs'] as $t) {
                if ((int) $t['branch_id'] === (int) $r['branch_id']) {
                    $o .= '<option value="' . (int) $t['id'] . '">' . fe($t['username']) . '</option>';
                }
            }
            $h .= '<details><summary>Buat tuntutan waranti</summary><form method="post" action="repair.php">' . self::act('claim', $id) . self::hidden($csrf)
                . '<label>Masalah yang dituntut<textarea name="defect" rows="2" maxlength="1000" required></textarea></label>'
                . '<label>Juruteknik<select name="tech">' . $o . '</select></label>'
                . '<button type="submit">Buka tiket tuntutan (upah RM0)</button></form></details>';
        }
        return $h . '</section>';
    }

    /** @param list<array<string,mixed>> $rows */
    public static function warrantyList(array $rows, string $q, bool $claims): string
    {
        $h = '<div class="fm-rtabs fm-subtabs"><a href="repair.php?view=warranty"' . (!$claims ? ' class="is-on"' : '') . '>Waranti aktif</a><a href="repair.php?view=warranty&amp;claims=1"' . ($claims ? ' class="is-on"' : '') . '>Tuntutan waranti</a></div>'
            . '<form method="get" action="repair.php" class="panel fm-card inline" data-fm-auto><input type="hidden" name="view" value="warranty">' . ($claims ? '<input type="hidden" name="claims" value="1">' : '')
            . '<label class="grow">Cari no tiket, telefon atau nama<input type="search" name="q" value="' . fe($q) . '" maxlength="60"></label><button type="submit" class="ghost">Cari</button>' . ($q !== '' ? '<a class="btn ghost" href="repair.php?view=warranty' . ($claims ? '&amp;claims=1' : '') . '">Reset</a>' : '') . '</form>';
        if (!$rows) {
            return $h . '<p class="muted">' . ($claims ? 'Tiada tuntutan waranti.' : 'Tiada waranti aktif.') . '</p>';
        }
        $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Tiket</th><th>Pelanggan</th><th>Peranti</th>'
            . ($claims ? '<th>Tiket asal</th><th>Juruteknik asal</th><th>Juruteknik baiki</th><th>Status</th>' : '<th>Waranti</th><th>Diambil</th><th>Sehingga</th><th>Baki</th><th>Juruteknik</th>')
            . '<th>Cawangan</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $h .= '<tr><td><a href="repair.php?id=' . (int) $r['id'] . '">' . fe($r['ticket_no']) . '</a></td><td>' . fe($r['customer_name']) . '<br><span class="muted small">' . fe($r['customer_phone']) . '</span></td><td>' . fe($r['device_brand'] . ' ' . $r['device_model']) . '</td>'
                . ($claims
                    ? '<td>' . ($r['parent_id_ref'] !== null ? '<a href="repair.php?id=' . (int) $r['parent_id_ref'] . '">' . fe($r['parent_no']) . '</a>' : '-') . '</td><td>' . fe($r['parent_tech'] ?? '-') . '</td><td>' . fe($r['tech_name'] ?? '-') . '</td><td>' . self::badge((string) $r['status'], (string) ($r['kind'] ?? '')) . '</td>'
                    : '<td>' . fe(self::warrantyText($r)) . ((int) $r['warranty_extra_sen'] > 0 ? '<br><span class="muted small">' . self::m((int) $r['warranty_extra_sen']) . '</span>' : '') . '</td><td>' . fe(self::dmy($r['collected_at'])) . '</td><td><b>' . fe(self::dmy($r['warranty_until'])) . '</b></td><td>' . self::warrantyCountdown($r['warranty_until'] ?? null) . '</td><td>' . fe($r['tech_name'] ?? '-') . '</td>')
                . '<td>' . fe($r['branch_name']) . '</td></tr>';
        }
        return $h . '</tbody></table></div>';
    }

    /** V2.63 pager bulat dikongsi: «« « 4 5 [6] 7 8 » »»; $url(n) bina pautan halaman. */
    public static function roundPager(int $page, int $pages, int $total, string $unit, callable $url): string
    {
        $a = static fn (int $n, string $t, bool $on): string => $on
            ? '<a class="fm-pg-i" href="' . fe($url($n)) . '">' . $t . '</a>'
            : '<span class="fm-pg-i fm-off">' . $t . '</span>';
        $nav = '<nav class="fm-pager fm-pager-round" aria-label="Halaman (' . number_format($total) . ' ' . $unit . ')">'
            . $a(1, '&laquo;&laquo;', $page > 1) . $a(max(1, $page - 1), '&laquo;', $page > 1);
        for ($n = max(1, $page - 2); $n <= min($pages, $page + 2); $n++) {
            $nav .= $n === $page ? '<span class="fm-pg-i fm-pg-cur" aria-current="page">' . $n . '</span>' : $a($n, (string) $n, true);
        }
        return $nav . $a(min($pages, $page + 1), '&raquo;', $page < $pages) . $a($pages, '&raquo;&raquo;', $page < $pages) . '</nav>';
    }

    /**
     * V2.62 pop-up part yang ditukar (klik nama peranti): kod, item, qty, kos seunit (parts.manage), harga jual seunit, jumlah.
     * @param array<string,mixed> $r @param list<array<string,mixed>> $parts
     */
    private static function partsDialog(array $r, array $parts, bool $showCost, bool $canRefund = false, string $csrf = '', string $view = 'paid', string $date = '', array $f = []): string
    {
        $id = (int) $r['id'];
        $rows = '';
        $sumCost = 0;
        $sumSell = 0;
        foreach ($parts as $p) {
            $q = (int) $p['qty'];
            $sell = (int) $p['unit_price_sen'];
            $sumSell += $q * $sell;
            $rows .= '<tr><td>' . fe((string) $p['code']) . '</td><td>' . fe((string) $p['name']) . '</td><td class="num">' . $q . '</td>';
            if ($showCost) {
                $c = (int) ($p['cost_sen'] ?? 0);
                $sumCost += $q * $c;
                $rows .= '<td class="num fm-c-kos">' . self::m($c) . '</td>';
            }
            $rows .= '<td class="num fm-c-jual">' . self::m($sell) . '</td>';
            if ($canRefund) {
                $keep = '';
                foreach (['q', 'branch', 'method', 'cat'] as $k) {
                    if (($f[$k] ?? '') !== '' && ($f[$k] ?? 0) !== 0) {
                        $keep .= '<input type="hidden" name="back_' . $k . '" value="' . fe((string) $f[$k]) . '">';
                    }
                }
                if ((int) ($f['page'] ?? 1) > 1) {
                    $keep .= '<input type="hidden" name="back_pg" value="' . (int) $f['page'] . '">';
                }
                $rows .= '<td class="fm-pt-rf"><details class="fm-part-refund"><summary>Refund</summary><form method="post" action="repair.php"><input type="hidden" name="do" value="part_refund"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="rp" value="' . (int) ($p['rp_id'] ?? 0) . '">'
                    . '<input type="hidden" name="csrf" value="' . fe($csrf) . '"><input type="hidden" name="back" value="paid"><input type="hidden" name="back_view" value="' . fe($view) . '"><input type="hidden" name="back_d" value="' . fe($date) . '">' . $keep
                    . '<label>Kaedah<select name="method">' . implode('', array_map(static fn ($k, $l) => '<option value="' . fe($k) . '">' . fe($l) . '</option>', array_keys(FmRepair::METHODS), FmRepair::METHODS)) . '</select></label>'
                    . '<label>Sebab<input name="note" maxlength="200" required placeholder="Contoh: rosak / pelanggan batal"></label>'
                    . '<label>Ganti stok<select name="replace"><option value="0">Tidak</option><option value="1">Ya (beri unit baru, tolak stok)</option></select></label>'
                    . '<button type="submit" class="ghost fm-refund-btn">Refund</button></form></details></td>';
            }
            $rows .= '</tr>';
        }
        $tbl = $rows === '' ? '<p class="muted">Tiada part ditukar pada tiket ini.</p>'
            : '<div class="fm-table-wrap"><table class="fm-list fm-ed-tbl fm-pt-tbl"><thead><tr><th>Kod</th><th>Part</th><th class="num">Qty</th>' . ($showCost ? '<th class="num">Kos seunit</th>' : '') . '<th class="num">Harga jual seunit</th>' . ($canRefund ? '<th></th>' : '') . '</tr></thead><tbody>' . $rows . '</tbody>'
                . '<tfoot><tr><td colspan="3"><b>Jumlah</b></td>' . ($showCost ? '<td class="num fm-c-kos"><b>' . self::m($sumCost) . '</b></td>' : '') . '<td class="num fm-c-jual"><b>' . self::m($sumSell) . '</b></td>' . ($canRefund ? '<td></td>' : '') . '</tr></tfoot></table></div>';
        return '<dialog class="fm-modal fm-inv-modal fm-pt-modal" id="fm-pt-' . $id . '" aria-labelledby="fm-pt-h' . $id . '"><div class="fm-section-head"><h3 id="fm-pt-h' . $id . '">Part ditukar: ' . fe(trim($r['device_brand'] . ' ' . $r['device_model'])) . ' (' . fe((string) $r['ticket_no']) . ')</h3><button type="button" class="ghost" data-fm-inv-close aria-label="Tutup">Tutup</button></div>' . $tbl
            . '<p class="small"><a href="repair.php?id=' . $id . '">Buka tiket</a></p></dialog>';
    }

    /** V2.134 Dialog edit tiket untuk senarai (owner). @param list<array<string,mixed>> $rows @param array<int,array<string,mixed>> $edit */
    private static function ticketDialogs(array $rows, array $edit, string $view): string
    {
        $h = '';
        foreach ($rows as $r) {
            if (isset($edit[(int) $r['id']])) $h .= self::ticketEditDialog($r, $edit[(int) $r['id']], $view);
        }
        return $h;
    }

    /**
     * V2.134 Pop-up edit tiket (senarai Tiket aktif / Tiket saya / Semua tiket), owner sahaja. Susunan C: ringkasan kiri, borang kanan.
     * Guna FmRepair::ownerEdit (seksyen "all"): alasan wajib dan direkod dalam sejarah tiket.
     * @param array<string,mixed> $r @param array<string,mixed> $b editBundles
     */
    private static function ticketEditDialog(array $r, array $b, string $view): string
    {
        $id = (int) $r['id'];
        $inp = static fn (string $n, string $label, string $val, int $max): string => '<label>' . $label . '<input type="text" name="' . $n . '" maxlength="' . $max . '" value="' . fe($val) . '" required></label>';
        $to = '<option value=""' . (($b['tech'] ?? null) === null ? ' selected' : '') . '>Tiada</option>';
        foreach ($b['techs'] ?? [] as $t) {
            $to .= '<option value="' . (int) $t['id'] . '"' . ((int) $t['id'] === (int) ($b['tech'] ?? 0) ? ' selected' : '') . '>' . fe((string) ($t['display_name'] ?? $t['username'])) . '</option>';
        }
        $so = '';
        $curG = FmRepair::statusGroup((string) ($r['status'] ?? 'received'));
        foreach (FmRepair::EDIT_STATUS_OPTIONS as $k => $label) {
            $so .= '<option value="' . fe($k) . '"' . ($label === $curG ? ' selected' : '') . '>' . fe($label) . '</option>';
        }
        $partsSen = 0;
        $pl = '';
        foreach ($b['parts'] as $p) {
            $partsSen += (int) $p['qty'] * (int) $p['unit_price_sen'];
            $pl .= '<li>' . fe((string) $p['name']) . ' ×' . (int) $p['qty'] . ' <b>' . self::m((int) $p['qty'] * (int) $p['unit_price_sen']) . '</b></li>';
        }
        $paid = 0;
        foreach ($b['payments'] as $pm) {
            $paid += ($pm['type'] === 'refund' ? -1 : 1) * (int) $pm['amount_sen'];
        }
        $total = $partsSen + (int) $r['labour_sen'] + (int) ($r['warranty_extra_sen'] ?? 0);
        $side = '<aside class="fm-te-side"><span class="fm-pill">' . fe(FmRepair::displayStatus($r)) . '</span>'
            . '<dl><dt>Diterima</dt><dd>' . fe(substr((string) $r['created_at'], 0, 16)) . '</dd><dt>Cawangan</dt><dd>' . fe((string) ($r['branch_name'] ?? '')) . '</dd><dt>Pakej</dt><dd>' . fe((string) ($r['package_name'] ?? '–')) . '</dd></dl>'
            . '<h4>Alat ganti</h4>' . ($pl !== '' ? '<ul>' . $pl . '</ul>' : '<p class="muted small">Tiada</p>')
            . '<dl><dt>Jumlah</dt><dd><b>' . self::m($total) . '</b></dd><dt>Dibayar</dt><dd><b>' . self::m($paid) . '</b></dd></dl>'
            . '<p class="small"><a href="repair.php?id=' . $id . '">Buka halaman penuh</a></p></aside>';
        return '<dialog class="fm-modal fm-inv-modal fm-te-modal" id="fm-te-' . $id . '" aria-labelledby="fm-te-h' . $id . '"><div class="fm-section-head"><h3 id="fm-te-h' . $id . '">Tiket ' . fe((string) $r['ticket_no']) . '</h3><button type="button" class="ghost" data-fm-inv-close aria-label="Tutup">Tutup</button></div>'
            . '<form method="post" action="repair.php" class="fm-te-form"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="do" value="owner_edit"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back_view" value="' . fe($view) . '"><input type="hidden" name="section" value="all">'
            . '<div class="fm-te-cols">' . $side . '<div class="fm-te-main"><div class="fm-te-grid">'
            . $inp('customer_name', 'Nama', (string) $r['customer_name'], 100) . $inp('customer_phone', 'Telefon', (string) $r['customer_phone'], 20)
            . $inp('device_model', 'Model', (string) $r['device_model'], 80) . '<label>Status<select name="status">' . $so . '</select></label>'
            . '<label>Tech<select name="assigned_to">' . $to . '</select></label>'
            . '<label>Upah (RM)<input type="text" inputmode="decimal" name="labour" value="' . number_format((int) $r['labour_sen'] / 100, 2, '.', '') . '" required></label></div>'
            . '<label>Kerosakan<textarea name="issue" rows="2" maxlength="2000">' . fe((string) $r['issue']) . '</textarea></label></div></div>'
            . '<div class="fm-te-foot"><label>Alasan ubahan (wajib)<input type="text" name="reason" maxlength="200" required placeholder="cth. salah model / tukar tech"></label><button type="submit">Simpan</button></div></form></dialog>';
    }

    /**
     * V2.61 pop-up Edit invois dibayar (owner): bahagian Maklumat, Harga & bayaran. Tiap bahagian borang sendiri + alasan wajib;
     * ubahan direkod dalam sejarah tiket. Tanpa JS pautan Edit buka halaman tiket.
     * @param array<string,mixed> $r @param array{parts:list<array<string,mixed>>,payments:list<array<string,mixed>>,log?:list<array<string,mixed>>} $b
     */
    private static function editDialog(array $r, array $b, string $view, string $date): string
    {
        $id = (int) $r['id'];
        $hid = '<input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="do" value="owner_edit"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back_view" value="' . fe($view) . '"><input type="hidden" name="back_d" value="' . fe($date) . '">';
        $inp = static fn (string $n, string $label, string $val, int $max): string => '<label>' . $label . '<input type="text" name="' . $n . '" maxlength="' . $max . '" value="' . fe($val) . '" required></label>';
        $to = '<option value=""' . (($b['tech'] ?? null) === null ? ' selected' : '') . '>Tiada</option>';
        foreach ($b['techs'] ?? [] as $t) {
            $to .= '<option value="' . (int) $t['id'] . '"' . ((int) $t['id'] === (int) ($b['tech'] ?? 0) ? ' selected' : '') . '>' . fe((string) ($t['display_name'] ?? $t['username'])) . '</option>';
        }
        $so = '';
        $curG = FmRepair::statusGroup((string) ($r['status'] ?? 'collected'));
        foreach (FmRepair::EDIT_STATUS_OPTIONS as $k => $label) {
            $so .= '<option value="' . fe($k) . '"' . ($label === $curG ? ' selected' : '') . '>' . fe($label) . '</option>';
        }
        $statusSel = '<label>Status<select name="status">' . $so . '</select></label>';
        $techSel = isset($b['techs']) ? '<label>Tech<select name="assigned_to">' . $to . '</select></label>' : '';
        $dmg = '<label>Kerosakan<textarea name="issue" rows="3" maxlength="2000">' . fe((string) $r['issue']) . '</textarea></label>';
        $info = '<div class="fm-ed-col"><h4>Maklumat</h4><div class="fm-ed-grid">'
            . $inp('customer_name', 'Pelanggan', (string) $r['customer_name'], 100) . $inp('customer_phone', 'Telefon', (string) $r['customer_phone'], 20)
            . $inp('device_model', 'Model', (string) $r['device_model'], 80) . $dmg . $techSel . $statusSel . '</div></div>';
        $rows = '';
        foreach ($b['parts'] as $p) {
            $wopts = '';
            foreach (FmRepair::LINE_WARRANTY as $wk => $wl) {
                $wopts .= '<option value="' . (int) $wk . '"' . ((int) ($p['line_warranty'] ?? 0) === (int) $wk ? ' selected' : '') . '>' . fe($wl) . '</option>';
            }
            $rows .= '<tr><td>' . fe((string) ($p['barcode'] ?: $p['sku'])) . '</td><td>' . fe((string) $p['name']) . '</td><td>' . (int) $p['qty'] . '</td><td><input type="text" inputmode="decimal" name="unit[' . (int) $p['id'] . ']" data-qty="' . (int) $p['qty'] . '" value="' . number_format((int) $p['unit_price_sen'] / 100, 2, '.', '') . '" aria-label="Harga seunit"></td><td><select name="lw[' . (int) $p['id'] . ']" aria-label="Waranti item">' . $wopts . '</select></td></tr>';
        }
        $items = $rows !== '' ? '<table class="fm-list fm-ed-tbl"><thead><tr><th>Kod</th><th>Item</th><th>Qty</th><th>Harga seunit (RM)</th><th>Waranti</th></tr></thead><tbody>' . $rows . '</tbody></table>' : '<p class="muted small">Tiada item alat ganti.</p>';
        $prow = '';
        foreach ($b['payments'] as $pm) {
            $opts = '';
            $methods = FmRepair::METHODS;
            if (!isset($methods[(string) $pm['method']])) {
                $methods = [(string) $pm['method'] => FmRepair::methodLabel((string) $pm['method'])] + $methods;
            }
            foreach ($methods as $k => $label) {
                $opts .= '<option value="' . fe((string) $k) . '"' . ((string) $k === (string) $pm['method'] ? ' selected' : '') . '>' . fe($label) . '</option>';
            }
            $refund = $pm['type'] === 'refund';
            $prow .= '<tr><td><input type="datetime-local" class="fm-ed-pdate" name="pdate[' . (int) $pm['id'] . ']" max="' . fe((new \DateTimeImmutable('now', new \DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d\TH:i')) . '" value="' . fe(date('Y-m-d\TH:i', strtotime((string) $pm['created_at']) ?: time())) . '" aria-label="Tarikh dibayar">' . ($refund ? ' <span class="fm-pill fm-bad">Refund</span>' : '') . '</td><td><select name="method[' . (int) $pm['id'] . ']" aria-label="Mod bayaran">' . $opts . '</select></td><td><input type="text" inputmode="decimal" name="amount[' . (int) $pm['id'] . ']" data-sign="' . ($refund ? '-1' : '1') . '" value="' . number_format((int) $pm['amount_sen'] / 100, 2, '.', '') . '" aria-label="Amaun"></td></tr>';
        }
        $money = '<div class="fm-ed-col"><h4>Harga &amp; bayaran</h4>'
            . '<label>Upah / harga repair (RM)<input type="text" inputmode="decimal" name="labour" value="' . number_format((int) $r['labour_sen'] / 100, 2, '.', '') . '" required></label>'
            . $items . '<table class="fm-list fm-ed-tbl"><thead><tr><th>Tarikh dibayar</th><th>Mod</th><th>Amaun (RM)</th></tr></thead><tbody>' . $prow . '</tbody></table>'
            . '<p class="muted small">Jumlah dan baki dikira semula; jika tidak sama dengan bayaran, invois keluar daripada senarai dibayar.</p></div>';
        $partsSen = 0;
        foreach ($b['parts'] as $p) {
            $partsSen += (int) $p['qty'] * (int) $p['unit_price_sen'];
        }
        $extra = isset($r['total_sen']) ? max(0, (int) $r['total_sen'] - (int) $r['labour_sen'] - $partsSen) : 0;
        $lg = '';
        foreach ($b['log'] ?? [] as $l) {
            $lg .= '<tr><td>' . fe(date('d/m/Y H:i', strtotime((string) $l['changed_at']) ?: 0)) . '</td><td>' . fe((string) $l['username']) . '</td><td>' . fe(preg_replace('/^Edit owner: /', '', (string) $l['note'])) . '</td></tr>';
        }
        $hist = '<details class="fm-ed-hist"><summary>Sejarah perubahan (' . count($b['log'] ?? []) . ')</summary>' . ($lg !== '' ? '<table class="fm-list fm-ed-tbl"><thead><tr><th>Masa</th><th>Oleh</th><th>Ubahan (alasan)</th></tr></thead><tbody>' . $lg . '</tbody></table>' : '<p class="muted small">Belum ada ubahan.</p>') . '</details>';
        return '<dialog class="fm-modal fm-inv-modal fm-ed-modal" id="fm-ed-' . $id . '" aria-labelledby="fm-ed-h' . $id . '"><div class="fm-section-head"><h3 id="fm-ed-h' . $id . '">Edit invois ' . fe((string) $r['ticket_no']) . '</h3><button type="button" class="ghost" data-fm-inv-close aria-label="Tutup">Tutup</button></div>'
            . '<form method="post" action="repair.php" class="fm-ed-form" data-fm-edtotal data-extra="' . $extra . '">' . $hid . '<input type="hidden" name="section" value="all"><div class="fm-ed-cols">' . $info . $money . '</div>'
            . '<div class="fm-ed-sum"><span>Jumlah invois <b data-fm-ed-total>RM 0.00</b></span><span>Dibayar <b data-fm-ed-paid>RM 0.00</b></span><span>Baki <b data-fm-ed-baki>RM 0.00</b></span></div><div class="fm-ed-foot"><label>Alasan ubahan (wajib)<input type="text" name="reason" maxlength="200" required placeholder="cth. salah harga / salah mod bayaran"></label><button type="submit">Simpan perubahan</button></div></form>' . $hist . '</dialog>';
    }

    /**
     * Jadual "Invois dibayar": penapis auto-hantar, jumlah di atas, paging 10, klik baris buka tiket.
     * @param array{rows:list<array<string,mixed>>,total:int,pages:int,page:int,sum_sen:int} $data
     * @param array<string,mixed> $f @param list<array{id:int,name:string}> $branches
     */
    public static function paidList(array $data, array $f, array $branches, string $csrf = ''): string
    {
        $v = static fn (string $k): string => fe((string) ($f[$k] ?? ''));
        $opt = static function (array $opts, string $cur): string {
            $o = '';
            foreach ($opts as $k => $label) {
                $o .= '<option value="' . fe((string) $k) . '"' . ((string) $k === $cur ? ' selected' : '') . '>' . fe($label) . '</option>';
            }
            return $o;
        };
        $bo = ['' => 'Semua cawangan'];
        foreach ($branches as $b) {
            $bo[(string) $b['id']] = $b['name'];
        }
        $mo = ['' => 'Semua kaedah'] + FmRepair::METHODS;
        $sp = !empty($f['special']);
        $view = $sp ? 'special' : 'paid';
        $co = ['' => 'Semua kategori'];
        foreach (FmRepair::SPECIAL_CATS as $c) $co[$c] = $c;
        // Carian (no tiket/nama/telefon) mencari semua tarikh; tarikh/hari hanya untuk paparan tanpa carian.
        $search = trim((string) ($f['q'] ?? '')) !== '';
        $filtered = ($sp && ($f['cat'] ?? '') !== '') || ($f['q'] ?? '') !== '' || (int) ($f['branch'] ?? 0) > 0 || ($f['method'] ?? '') !== '';
        // V2.59 Navigasi hari (seperti Senarai tukar part): ← tajuk + tarikh →; lalai hari ini, tiada hari akan datang.
        $date = FmRepair::payDay((string) ($f['d'] ?? ''));
        $today = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
        $day = static fn (int $off): string => date('Y-m-d', strtotime($date . ' ' . ($off >= 0 ? '+' : '') . $off . ' day'));
        $keepNav = ['view' => $view];
        foreach (['cat', 'q', 'branch', 'method'] as $k) {
            if (($f[$k] ?? '') !== '' && ($f[$k] ?? 0) !== 0) $keepNav[$k] = (string) $f[$k];
        }
        $link = static fn (string $d): string => 'repair.php?' . fe(http_build_query($keepNav + ['d' => $d]));
        $nav = '<div class="fm-pl-nav"><a class="btn ghost" href="' . $link($day(-1)) . '" aria-label="Hari sebelum">&larr;</a><h2>' . ($sp ? 'Invois special case ' : 'Invois dibayar ') . fe(date('d/m/Y', strtotime($date))) . '</h2>'
            . ($date < $today ? '<a class="btn ghost" href="' . $link($day(1)) . '" aria-label="Hari selepas">&rarr;</a>' : '<span class="btn ghost fm-off" aria-hidden="true">&rarr;</span>') . '</div>';
        if ($search) {
            $nav = '<div class="fm-pl-nav"><h2>' . ($sp ? 'Carian invois special case' : 'Carian invois dibayar') . ' (semua tarikh)</h2></div>';
        }
        $h = (isset($f['saved']) && (int) $f['saved'] > 0 ? '<p class="ok" role="status">Ubahan invois disimpan dan direkod.</p>' : '') . '<div class="fm-paid-sum"><div><span class="muted small">Jumlah dibayar</span><b>' . self::m((int) $data['sum_sen']) . '</b></div><div><span class="muted small">Bilangan invois</span><b>' . number_format((int) $data['total']) . '</b></div></div>'
            . '<form method="get" action="repair.php" class="panel fm-card fm-paid-filter fm-sp-filter" data-fm-auto><input type="hidden" name="view" value="' . $view . '">' . (!empty($f['owner_date']) && !$search ? '' : '<input type="hidden" name="d" value="' . fe($date) . '">') . '<div class="fm-paid-grid">'
            . ($sp ? '<label>Kategori<select name="cat">' . $opt($co, (string) ($f['cat'] ?? '')) . '</select></label>' : '')
            . '<label class="fm-paid-q">Cari no tiket, nama atau telefon<input type="search" name="q" maxlength="60" value="' . $v('q') . '"></label>'
            . (count($branches) > 1 ? '<label>Cawangan<select name="branch">' . $opt($bo, (string) (int) ($f['branch'] ?? 0)) . '</select></label>' : '')
            . ($sp ? '' : '<label>Kaedah<select name="method">' . $opt($mo, (string) ($f['method'] ?? '')) . '</select></label>')
            . (!empty($f['owner_date']) && !$search ? '<label class="fm-paid-date">Tarikh<input type="date" name="d" max="' . fe($today) . '" value="' . fe($date) . '"></label>' : '') . '</div>'
            . '<button type="submit" class="ghost">Tapis</button>' . ($filtered ? ' <a class="btn ghost" href="repair.php?view=' . $view . '&amp;d=' . fe($date) . '">Reset</a>' : '') . '</form>' . $nav;
        if (!$data['rows']) {
            return $h . '<p class="muted">' . ($filtered ? ($search ? 'Tiada invois dibayar yang sepadan dengan carian.' : 'Tiada invois dibayar yang sepadan dengan penapis pada hari ini.') : ($sp ? 'Tiada invois special case dibayar pada tarikh ini.' : 'Tiada invois dibayar pada tarikh ini.')) . '</p>';
        }
        $showCost = !empty($data['cost']);
        $costTh = $showCost ? '<th class="num fm-c-kos">Kos</th><th class="num fm-c-jual">Jualan (RM)</th><th class="num fm-c-margin">Margin %</th><th class="num fm-c-untung">Untung (RM)</th>' : '';
        $h .= '<div class="fm-table-wrap"><table class="fm-list fm-paid-table' . ($showCost ? ' fm-paid-cost' : '') . '"><thead><tr><th>Invois / tiket</th><th>Tarikh bayar</th><th>Pelanggan</th><th>Peranti</th>' . ($sp ? '<th>Kategori</th>' : '') . '<th>Kaedah</th><th class="num">Jumlah bayaran</th><th>Cawangan</th><th>Staf</th><th>Status</th>' . $costTh . '<th></th><th class="fm-c-bank">Bank Receipt</th></tr></thead><tbody>';
        $dialogs = '';
        foreach ($data['rows'] as $r) {
            $id = (int) $r['id'];
            $methods = implode(', ', array_map(static fn (string $k): string => FmRepair::methodLabel($k), array_filter(explode(',', (string) ($r['methods'] ?? '')))));
            $h .= '<tr data-href="repair.php?id=' . $id . '"><td data-label="Invois"><a href="repair.php?id=' . $id . '"><strong>' . fe($r['ticket_no']) . '</strong></a></td>'
                . '<td data-label="Tarikh bayar">' . fe($r['last_paid'] !== null ? date('d/m/Y H:i', strtotime((string) $r['last_paid']) ?: 0) : '-') . '</td>'
                . '<td data-label="Pelanggan"><span>' . fe($r['customer_name']) . '<span class="muted small">' . fe($r['customer_phone']) . '</span></span></td>'
                . '<td data-label="Peranti">' . (isset($data['pparts']) ? '<a href="repair.php?id=' . $id . '" class="fm-dev-link" data-fm-inv="fm-pt-' . $id . '">' . fe(trim($r['device_brand'] . ' ' . $r['device_model'])) . '</a>' : fe(trim($r['device_brand'] . ' ' . $r['device_model']))) . '</td>'
                . ($sp ? '<td data-label="Kategori"><span class="fm-pill fm-warn">' . fe((string) ($r['pkg_name'] ?? '-')) . '</span></td>' : '')
                . '<td data-label="Kaedah">' . fe($methods !== '' ? $methods : '-') . '</td>'
                . '<td data-label="Jumlah bayaran" class="num nowrap"><b>' . self::m((int) ($r['paid_sen'] ?? 0)) . '</b></td>'
                . '<td data-label="Cawangan">' . fe($r['branch_name']) . '</td>'
                . '<td data-label="Staf">' . fe((string) ($r['staff'] ?? '-')) . '</td>'
                . '<td data-label="Status">' . self::badge((string) $r['status'], (string) ($r['kind'] ?? '')) . '</td>'
                . ($showCost ? self::costCells($r) : '')
                . '<td data-label="Cetak" class="fm-paid-act"><span class="fm-paid-btns"><a class="fm-shortcut fm-sc-print" href="repair.php?id=' . $id . '&amp;print=invoice" target="_blank" rel="noopener" title="Invois" aria-label="Invois ' . fe((string) $r['ticket_no']) . '">' . self::actionIcon('invoice') . '</a>'
                . '<a class="fm-shortcut fm-sc-print" href="repair.php?id=' . $id . '&amp;print=receipt" target="_blank" rel="noopener" title="Resit" aria-label="Resit ' . fe((string) $r['ticket_no']) . '">' . self::actionIcon('receipt') . '</a>'
                . (isset($data['edit'][$id]) ? '<a class="fm-shortcut fm-sc-edit" href="repair.php?id=' . $id . '" data-fm-inv="fm-ed-' . $id . '" title="Edit invois" aria-label="Edit invois ' . fe((string) $r['ticket_no']) . '">' . self::actionIcon('edit') . '</a>' : '') . '</span></td>'
                . '<td data-label="Bank Receipt" class="fm-c-bank">' . self::bankReceiptCell($r, $view, $date, $f, $csrf) . '</td></tr>';
            if (isset($data['pparts'])) {
                $dialogs .= self::partsDialog($r, $data['pparts'][$id] ?? [], $showCost, !empty($data['canRefundPart']), $csrf, $view, $date, $f);
            }
            if ((string) ($r['bank_receipt'] ?? '') !== '' && (int) ($r['noncash_n'] ?? 0) > 0) {
                $dialogs .= self::bankDialog('fm-bk-r' . $id, 'Bukti bayaran ' . (string) $r['ticket_no'], 'repair.php?receipt=' . $id);
            }
            if (isset($data['edit'][$id])) {
                $dialogs .= self::editDialog($r, $data['edit'][$id], $view, $date);
            }
        }
        $h .= '</tbody></table></div>' . $dialogs;
        $keep = ['view' => $view, 'd' => $date];
        foreach (['q', 'branch', 'method', 'cat'] as $k) {
            if (($f[$k] ?? '') !== '' && ($f[$k] ?? 0) !== 0) {
                $keep[$k] = (string) $f[$k];
            }
        }
        $page = (int) $data['page'];
        $pages = (int) $data['pages'];
        $url = static fn (int $n): string => 'repair.php?' . http_build_query($keep + ['pg' => $n]);
        return $h . self::roundPager($page, $pages, (int) $data['total'], 'invois', $url);
    }

    /** V2.100 Pop-up gambar bukti bayaran di halaman sama (gambar dimuat bila dibuka; tanpa JS thumbnail kekal pautan ke gambar). */
    public static function bankDialog(string $dlgId, string $title, string $src): string
    {
        return '<dialog class="fm-modal fm-rc-modal fm-bank-modal" id="' . fe($dlgId) . '" aria-label="' . fe($title) . '"><div class="fm-section-head"><h3>' . fe($title) . '</h3><button type="button" class="ghost" data-fm-close>Tutup</button></div>'
            . '<img class="fm-rc-img" data-src="' . fe($src) . '" alt="' . fe($title) . '"></dialog>';
    }

    /** V2.94 Lajur Bank Receipt (invois dibayar): butang muat naik + gambar kecil, hanya untuk tiket yang ada bayaran bukan tunai. */
    private static function bankReceiptCell(array $r, string $view, string $date, array $f, string $csrf): string
    {
        if ((int) ($r['noncash_n'] ?? 0) < 1) {
            return '<span class="muted small">–</span>';
        }
        $id = (int) $r['id'];
        $has = (string) ($r['bank_receipt'] ?? '') !== '';
        $keep = '';
        foreach (['q', 'branch', 'method', 'cat'] as $k) {
            if (($f[$k] ?? '') !== '' && ($f[$k] ?? 0) !== 0) {
                $keep .= '<input type="hidden" name="back_' . $k . '" value="' . fe((string) $f[$k]) . '">';
            }
        }
        if ((int) ($f['page'] ?? 1) > 1) {
            $keep .= '<input type="hidden" name="back_pg" value="' . (int) $f['page'] . '">';
        }
        $img = $has ? '<a class="fm-bank-thumb" href="repair.php?receipt=' . $id . '" target="_blank" rel="noopener" data-fm-bank="fm-bk-r' . $id . '" title="Lihat bukti bayaran"><img src="repair.php?receipt=' . $id . '" alt="Bukti bayaran ' . fe($r['ticket_no']) . '" loading="lazy"></a>' : '';
        $up = '<form method="post" action="repair.php" enctype="multipart/form-data" class="fm-bank-form"><input type="hidden" name="do" value="bank_receipt"><input type="hidden" name="id" value="' . $id . '">'
            . '<input type="hidden" name="csrf" value="' . fe($csrf) . '"><input type="hidden" name="back_view" value="' . fe($view) . '"><input type="hidden" name="back_d" value="' . fe($date) . '">' . $keep
            . '<label class="fm-bank-up" title="' . ($has ? 'Tukar bukti bayaran' : 'Muat naik bukti bayaran') . '"><span class="fm-bank-ico" aria-hidden="true">&#8679;</span><span class="fm-sr">' . ($has ? 'Tukar bukti bayaran' : 'Muat naik bukti bayaran') . '</span>'
            . '<input type="file" name="receipt" accept="image/*" data-fm-autosubmit></label></form>';
        return '<div class="fm-bank-cell">' . $up . $img . '</div>';
    }

    /** V2.58.1 Kos, Jualan, Margin %, Untung (merah bila margin < 50%, sama seperti Stok). */
    private static function costCells(array $r): string
    {
        $mp = $r['margin_pct'] ?? null;
        $cls = $mp !== null && $mp < 50 ? ' fm-margin-neg' : '';
        return '<td data-label="Kos" class="num fm-c-kos">' . self::m((int) ($r['cost_sen'] ?? 0)) . '</td>'
            . '<td data-label="Jualan" class="num fm-c-jual">' . self::m((int) $r['total_sen']) . '</td>'
            . '<td data-label="Margin" class="num fm-c-margin' . $cls . '">' . ($mp === null ? '–' : fe(rtrim(rtrim(number_format((float) $mp, 1), '0'), '.')) . '%') . '</td>'
            . '<td data-label="Untung" class="num fm-c-untung">' . self::m((int) ($r['profit_sen'] ?? 0)) . '</td>';
    }

    /** V2.55 Senarai tukar part (seperti "List of Part Change" sistem lama): navigasi hari, carian, 10 setiap halaman. */
    public static function partLog(array $data, array $f, array $branches): string
    {
        $date = (string) $data['date'];
        $day = static fn (int $off): string => date('Y-m-d', strtotime($date . ' ' . ($off >= 0 ? '+' : '') . $off . ' day'));
        $today = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
        $keep = array_filter(['view' => 'partlog', 'q' => (string) ($f['q'] ?? ''), 'branch' => (int) ($f['branch'] ?? 0) > 0 ? (string) (int) $f['branch'] : ''], static fn ($v) => $v !== '');
        $link = static fn (string $d): string => 'repair.php?' . fe(http_build_query($keep + ['d' => $d]));
        $bo = '<option value="0">Semua cawangan</option>';
        foreach ($branches as $b) {
            $bo .= '<option value="' . (int) $b['id'] . '"' . ((int) $b['id'] === (int) ($f['branch'] ?? 0) ? ' selected' : '') . '>' . fe((string) $b['name']) . '</option>';
        }
        $filtered = ($f['q'] ?? '') !== '' || (int) ($f['branch'] ?? 0) > 0;
        $nav = '<div class="fm-pl-nav"><a class="btn ghost" href="' . $link($day(-1)) . '" aria-label="Hari sebelum">&larr;</a><h2>Senarai tukar part ' . fe(date('d/m/Y', strtotime($date))) . '</h2>'
            . ($date < $today ? '<a class="btn ghost" href="' . $link($day(1)) . '" aria-label="Hari selepas">&rarr;</a>' : '<span class="btn ghost fm-off" aria-hidden="true">&rarr;</span>') . '</div>';
        $h = '<div class="fm-partlog">'
            . '<form method="get" action="repair.php" class="fm-pl-filter" data-fm-auto><input type="hidden" name="view" value="partlog"><input type="hidden" name="d" value="' . fe($date) . '">'
            . '<input type="search" name="q" placeholder="Cari tiket, barcode, item, juruteknik atau cawangan" maxlength="60" value="' . fe((string) ($f['q'] ?? '')) . '">'
            . (count($branches) > 1 ? '<select name="branch" aria-label="Cawangan">' . $bo . '</select>' : '') . '<button type="submit" class="ghost">Cari</button>'
            . ($filtered ? ' <a class="btn ghost" href="repair.php?view=partlog&amp;d=' . fe($date) . '">Reset</a>' : '') . '</form>' . $nav;
        if (!$data['rows']) {
            return $h . '<p class="muted">' . ($filtered ? 'Tiada alat ganti sepadan pada hari ini.' : 'Tiada alat ganti dipilih pada tarikh ini.') . '</p></div>';
        }
        $cost = (bool) $data['cost'];
        $wl = ['active' => ['AKTIF', 'fm-ok'], 'wait' => ['BELUM', 'fm-tech'], 'ended' => ['TAMAT', 'fm-zero'], 'none' => ['TIADA', 'fm-zero']];
        $h .= '<div class="fm-table-wrap"><table class="fm-list fm-pl-table"><thead><tr><th>No</th><th>Masa</th><th>No. invois</th><th>Cawangan</th><th>Juruteknik</th><th>Status</th><th>Barcode</th><th>Item</th><th class="num">Stok</th>'
            . ($cost ? '<th class="num">Kos</th>' : '') . '<th class="num">Harga</th><th class="num">Qty</th><th>Waranti</th></tr></thead><tbody>';
        $no = ((int) $data['page'] - 1) * FmRepair::PART_LOG_PER_PAGE;
        foreach ($data['rows'] as $r) {
            $no++;
            [$wt0, $wc] = $wl[$r['warranty_state']];
            // Waranti = yang ditetapkan pada baris alat ganti tiket (atau lalai item jika tidak ditetapkan).
            $lw = (int) ($r['line_warranty'] ?? 0);
            $wt = fe(FmRepair::LINE_WARRANTY[$lw] ?? ($lw . ' bulan'));
            $wc = $lw > 0 ? 'fm-ok' : 'fm-zero';
            $h .= '<tr><td data-label="No">' . $no . '</td><td data-label="Masa">' . fe(date('H:i:s', strtotime((string) $r['added_at']) ?: 0)) . '</td>'
                . '<td data-label="No. invois"><a href="repair.php?id=' . (int) $r['repair_id'] . '"><strong>' . fe($r['ticket_no']) . '</strong></a></td>'
                . '<td data-label="Cawangan" title="' . fe($r['branch_name']) . '">' . fe($r['branch_name']) . '</td><td data-label="Juruteknik" title="' . fe((string) ($r['tech_name'] ?? '')) . '">' . fe((string) ($r['tech_name'] ?? '-')) . '</td>'
                . '<td data-label="Status">' . self::badge((string) $r['status'], (string) ($r['kind'] ?? '')) . '</td>'
                . '<td data-label="Barcode" class="fm-code">' . fe($r['code']) . '</td><td data-label="Item" title="' . fe($r['item_name']) . '">' . fe($r['item_name']) . '</td>'
                . '<td data-label="Stok" class="num">' . (int) $r['stock'] . '</td>'
                . ($cost ? '<td data-label="Kos" class="num">' . self::m((int) $r['cost_sen']) . '</td>' : '')
                . '<td data-label="Harga" class="num">' . self::m((int) $r['unit_price_sen']) . '</td><td data-label="Qty" class="num">' . (int) $r['qty'] . '</td>'
                . '<td data-label="Waranti"><span class="fm-pill ' . $wc . '" title="Status: ' . fe($wt0) . '">' . $wt . '</span></td></tr>';
        }
        $h .= '</tbody></table></div>';
        $page = (int) $data['page'];
        $pages = (int) $data['pages'];
        $url = static fn (int $n): string => 'repair.php?' . http_build_query($keep + ['d' => $date, 'pg' => $n]);
        return $h . self::roundPager($page, $pages, (int) $data['total'], 'baris', $url) . '</div>';
    }

    /** Panel Caj (ringkas, dalam butiran tiket) atau halaman Bayaran sahaja ($page). */
    private static function payPanel(array $user, array $r, array $d, string $csrf, bool $page, string $afterBox = ''): string
    {
        $id = (int) $r['id'];
        $open = !in_array($r['status'], FmRepair::FINAL, true);
        $sum = $d['summary'];
        $m = [self::class, 'm'];
        $voucherUsed = false;
        foreach ($d['payments'] as $px) {
            if ($px['type'] === 'payment' && $px['method'] === FmRepair::VOUCHER_METHOD) $voucherUsed = true;
        }
        $voucherSen = min(FmRepair::VOUCHER_SEN, max(0, (int) $sum['balance_sen']));
        $voucherBox = static fn (): string => '<label class="fm-voucher"><input type="checkbox" name="voucher" value="1" data-fm-voucher="' . $voucherSen . '"> Guna voucher RM ' . number_format($voucherSen / 100, 0) . '</label>';
        $canVoucher = !$voucherUsed && $voucherSen > 0 && fm_can($user, 'payment.create');
        $head = '<section id="fm-repair-payment" class="panel fm-card fm-bill"><div class="fm-section-head"><h3>' . ($page ? 'Pembayaran' : 'Caj') . '</h3></div>';
        $html = '';
        $cashBlock = static fn (int $due): string => '<div class="fm-cash" data-fm-cash data-due="' . fe(number_format($due / 100, 2, '.', '')) . '" hidden><label>Wang diterima (RM)<input type="text" class="fm-cashin" inputmode="decimal" autocomplete="off" placeholder="0.00"></label>'
            . '<div class="fm-cashq"><button type="button" data-q="exact">Tepat</button><button type="button" data-q="50">RM 50</button><button type="button" data-q="100">RM 100</button><button type="button" data-q="200">RM 200</button><button type="button" data-q="500">RM 500</button><button type="button" data-q="0">Kosongkan</button></div>'
            . '<div class="fm-chg"><span>Baki dikembalikan</span><b data-fm-change>RM 0.00</b></div></div>';
        $bk = $page ? '<input type="hidden" name="back" value="pay">' : '';
        if ($page) {
        $phoneRaw = trim((string) ($r['customer_phone'] ?? ''));
        $tel = preg_match('/^\+?[0-9]{8,15}$/D', $phoneRaw) ? '<a class="fm-paycall" href="tel:' . fe($phoneRaw) . '">' . fe($phoneRaw) . '</a>' : fe($phoneRaw !== '' ? $phoneRaw : '-');
        $waLink = self::statusWhatsApp($r);
        $html .= '<div class="fm-payinfo"><div class="fm-payinfo-top"><strong>' . fe($r['ticket_no']) . '</strong>' . self::badge((string) $r['status'], (string) ($r['kind'] ?? '')) . '</div>'
            . '<dl><dt>Pelanggan</dt><dd>' . fe((string) $r['customer_name']) . '</dd><dt>Telefon</dt><dd>' . $tel . ($waLink !== null ? ' <a class="fm-paywa" href="' . fe($waLink) . '" target="_blank" rel="noopener">WhatsApp</a>' : '') . '</dd>'
            . '<dt>Peranti</dt><dd>' . fe(trim((string) $r['device_brand'] . ' ' . (string) $r['device_model'])) . '</dd>'
            . '<dt>Cawangan</dt><dd>' . fe((string) ($r['branch_name'] ?? '')) . '</dd><dt>Diterima</dt><dd>' . fe(substr((string) $r['created_at'], 0, 16)) . '</dd></dl></div>';
        }
        foreach ($d['parts'] as $p) {
            $html .= '<div class="fm-line"><span>' . fe($p['name']) . ' × ' . (int) $p['qty'] . '</span><b>' . $m((int) $p['qty'] * (int) $p['unit_price_sen']) . '</b></div>';
        }
        $html .= '<div class="fm-line"><span>Upah' . ($r['package_name'] !== null ? ' · ' . fe($r['package_name']) : '') . '</span><b>' . $m($sum['labour_sen']) . '</b></div>';
        if ((int) ($sum['warranty_sen'] ?? 0) > 0) {
            $html .= '<div class="fm-line"><span>Waranti tambahan ' . fe(FmRepair::WARRANTY_EXTRA[(int) $r['warranty_extra_days']] ?? '') . '</span><b>' . $m((int) $sum['warranty_sen']) . '</b></div>';
        }
        $right = $page ? $html : '';
        if ($page) $html = '';
        $bal = $sum['balance_sen'];
        $total = (int) $sum['total_sen'];
        $paid = (int) $sum['paid_sen'];
        $pct = $total > 0 ? max(0, min(100, (int) round($paid * 100 / $total))) : 100;
        $html .= '<div class="fm-paybox' . ($bal < 0 ? ' is-refund' : ($bal === 0 ? ' is-paid' : '')) . '"><span class="muted">' . ($bal < 0 ? 'Perlu refund' : ($bal === 0 ? 'Telah lunas' : 'Baki perlu dibayar')) . '</span><b>' . $m(abs($bal)) . '</b>'
            . '<div class="fm-paybar" role="img" aria-label="Dibayar ' . $pct . ' peratus"><i class="fm-pw-' . (int) (round($pct / 5) * 5) . '"></i></div>'
            . '<span class="muted small">Jumlah ' . $m($total) . ' · Dibayar ' . $m($paid) . ' (' . $pct . '%)</span></div>';
        if ($page) $html .= $afterBox;

        if ($page) {
            $html .= '<div class="fm-line"><span>Jumlah alat ganti</span><b>' . $m((int) $sum['parts_sen']) . '</b></div>'
                . '<div class="fm-line"><span>Kos upah' . ($r['package_name'] !== null ? ' · ' . fe($r['package_name']) : '') . '</span><b>' . $m((int) $sum['labour_sen']) . '</b></div>'
                . ((int) ($sum['warranty_sen'] ?? 0) > 0 ? '<div class="fm-line"><span>Waranti tambahan</span><b>' . $m((int) $sum['warranty_sen']) . '</b></div>' : '')
                . '<div class="fm-line"><span>Jumlah</span><b>' . $m($total) . '</b></div>'
                . '<div class="fm-line"><span>Deposit / telah dibayar</span><b>' . $m($paid) . '</b></div>';
        }
        if ($open && fm_can($user, 'repair.charge')) {
            $html .= '<form method="post" action="repair.php" class="inline">' . self::act('labour', $id) . self::hidden($csrf) . $bk
                . '<label class="grow">Upah (RM)<input name="labour" inputmode="decimal" value="' . fe(number_format($sum['labour_sen'] / 100, 2, '.', '')) . '"></label>'
                . '<button type="submit" class="ghost">Simpan upah</button></form>';
        }
        if (!$page) {
            if (fm_can($user, 'payment.create') || fm_can($user, 'repair.update') || fm_can($user, 'payment.refund')) {
                $html .= '<a class="fm-big-btn fm-paygo" href="repair.php?id=' . $id . '&amp;pay=1">Bayaran' . (in_array($r['status'], FmRepair::WAITING, true) ? ' &amp; serah' : '') . ' &rarr;</a>';
            }
            return $head . $html . '</section>';
        }
        if (in_array($r['status'], FmRepair::WAITING, true) && fm_can($user, 'repair.update') && $bal >= 0) {
            $methods = '';
            foreach (FmRepair::METHODS as $k => $label) {
                $methods .= '<label class="fm-chip fm-meth"><input type="radio" name="method" value="' . fe($k) . '"' . ($k === 'cash' ? ' checked' : '') . '> ' . fe($label) . '</label>';
            }
            $html .= '<form method="post" action="repair.php" class="fm-settle">' . self::act('settle', $id) . self::hidden($csrf) . $bk
                . ($bal > 0 ? '<div class="fm-voucher-row"><span class="muted small">Kaedah bayaran</span>' . ($canVoucher ? $voucherBox() : '') . '</div><div class="fm-chips fm-methods">' . $methods . '</div>' . $cashBlock($bal) . '<label>Rujukan (pilihan)<input name="reference" maxlength="60"></label>' : '<input type="hidden" name="method" value="cash">')
                . '<button type="submit" class="fm-big-btn">' . ($bal > 0 ? 'Bayar &amp; serah · ' . $m($bal) : ($r['status'] === 'rejected' ? 'Pulangkan kepada pelanggan' : 'Serah kepada pelanggan')) . '</button></form>'
                . ($r['status'] === 'rejected' ? '<p class="muted small">Tak dapat dibaiki: set upah kepada caj semakan (atau RM0) dan refund deposit jika perlu sebelum pulangkan.</p>' : '');
        } elseif ($r['status'] !== 'cancelled' && $r['status'] !== 'collected' && $bal > 0 && fm_can($user, 'payment.create')) {
            $chips = '';
            foreach (FmRepair::METHODS as $k => $label) {
                $chips .= '<label class="fm-chip fm-meth"><input type="radio" name="method" value="' . fe($k) . '"' . ($k === 'cash' ? ' checked' : '') . '> ' . fe($label) . '</label>';
            }
            $html .= '<form method="post" action="repair.php" class="fm-payform" id="fm-payform">' . self::act('payment', $id) . self::hidden($csrf) . $bk
                . '<input type="hidden" name="type" value="payment">'
                . '<label>Terima bayaran (RM)<input name="amount" inputmode="decimal" required value="' . fe(number_format($bal / 100, 2, '.', '')) . '"' . (!empty($d['focus_payment']) ? ' autofocus' : '') . '></label>'
                . '<div class="fm-voucher-row"><span class="muted small">Kaedah bayaran</span>' . ($canVoucher ? $voucherBox() : '') . '</div><div class="fm-chips fm-methods">' . $chips . '</div>' . $cashBlock($bal)
                . '<button type="submit" class="fm-big-btn">Terima &amp; simpan bayaran</button></form>';
        }
        if ($d['payments']) {
            $types = ['deposit' => 'Deposit', 'payment' => 'Bayaran', 'refund' => 'Refund'];
            $html .= '<p class="muted small fm-payhead">Bayaran diterima</p>';
            foreach ($d['payments'] as $p) {
                $sign = $p['type'] === 'refund' ? '+ ' : '';
                $html .= '<div class="fm-line fm-payline"><span>' . fe(substr((string) $p['created_at'], 8, 2) . '/' . substr((string) $p['created_at'], 5, 2) . ' ' . substr((string) $p['created_at'], 11, 5) . ' · ' . ($types[$p['type']] ?? $p['type']) . ' · ' . (FmRepair::methodLabel((string) $p['method']))) . '</span><b class="' . ($p['type'] === 'refund' ? 'fm-neg' : 'fm-pos') . '">' . $sign . $m((int) $p['amount_sen']) . '</b></div>';
            }
        }
        if (fm_can($user, 'repair.view')) {
            $html .= '<a class="btn ghost fm-payprint" href="repair.php?id=' . $id . '&amp;print=receipt" target="_blank" rel="noopener">Cetak resit</a>';
        }
        if ($sum['paid_sen'] > 0 && fm_can($user, 'payment.refund')) {
            $html .= '<details><summary>Refund</summary><form method="post" action="repair.php" class="inline">' . self::act('payment', $id) . self::hidden($csrf) . $bk
                . '<input type="hidden" name="type" value="refund">'
                . '<label>Amaun (RM)<input name="amount" inputmode="decimal" required value="' . fe(number_format(max(0, -$bal) / 100, 2, '.', '')) . '"></label>'
                . '<label>Kaedah<select name="method">' . implode('', array_map(static fn ($k, $l) => '<option value="' . fe($k) . '">' . fe($l) . '</option>', array_keys(FmRepair::METHODS), FmRepair::METHODS)) . '</select></label>'
                . '<label class="grow">Sebab<input name="note" maxlength="255" required></label>'
                . '<button type="submit" class="ghost">Refund</button></form></details>';
        }
        return $head . $html . '</section>';
    }

    /** Halaman Bayaran sahaja: ringkasan tiket, caj, baki, terima bayaran, senarai bayaran, resit. */
    public static function payPage(array $user, array $r, array $d, string $csrf, string $error = ''): string
    {
        $id = (int) $r['id'];
        $phoneRaw = trim((string) ($r['customer_phone'] ?? ''));
        $waLink = self::statusWhatsApp($r);
        $rows = '';
        $no = 0;
        foreach ($d['parts'] as $p) {
            $no++;
            $w = (int) ($p['line_warranty'] ?? $p['warranty_months'] ?? 0);
            $badge = $w > 0 ? ' <span class="fm-active-tag fm-pd-warr">' . fe(mb_strtoupper(FmRepair::LINE_WARRANTY[$w] ?? ($w . ' bulan'))) . '</span>' : '';
            $rows .= '<tr><td>' . $no . '</td><td><strong>' . fe($p['name']) . '</strong>' . $badge . '<span class="muted small fm-pd-sku">' . fe($p['sku']) . '</span></td><td class="num">' . number_format((int) $p['unit_price_sen'] / 100, 2) . '</td><td class="num">' . (int) $p['qty'] . '</td></tr>';
        }
        if ($rows === '') $rows = '<tr><td colspan="4" class="muted">Tiada alat ganti pada tiket ini.</td></tr>';
        $bal = (int) $d['summary']['balance_sen'];
        $hasPayForm = !(in_array($r['status'], FmRepair::WAITING, true) && fm_can($user, 'repair.update') && $bal >= 0) && !in_array($r['status'], ['cancelled', 'collected'], true) && $bal > 0 && fm_can($user, 'payment.create');
        $ro = static fn (string $label, string $v): string => '<label class="fm-pd-f">' . fe($label) . '<input type="text" readonly value="' . fe($v) . '"></label>';
        $cell = static fn (string $label, string $html): string => '<div class="fm-pc-c"><span>' . fe($label) . '</span><b>' . $html . '</b></div>';
        $cust = '<section class="panel fm-card fm-pc"><div class="fm-pc-grid">'
            . $cell('Pelanggan', fe((string) $r['customer_name']))
            . $cell('Telefon', ($phoneRaw !== '' ? '<a class="fm-paycall" href="tel:' . fe($phoneRaw) . '">' . fe($phoneRaw) . '</a>' : '-') . ($waLink !== null ? ' <a class="fm-paywa" href="' . fe($waLink) . '" target="_blank" rel="noopener">WA</a>' : ''))
            . $cell('Peranti', fe(trim((string) $r['device_brand'] . ' ' . (string) $r['device_model'])))
            . $cell('Kerosakan', fe(mb_strimwidth((string) $r['issue'], 0, 60, '…')))
            . '</div>' . ($hasPayForm ? '<label class="fm-pc-note">Nota bayaran<input type="text" name="note" form="fm-payform" maxlength="255" placeholder="Letak catatan di sini (pilihan)"></label>' : '') . '</section>';
        $left = $cust;
        $partsBlock = '<div class="fm-pd-parts"><h4>Butiran alat ganti</h4>'
            . '<table class="fm-pd-table"><thead><tr><th>No</th><th>Item</th><th class="num">RM/PC</th><th class="num">Qty</th></tr></thead><tbody>' . $rows . '</tbody></table>'
            . '<p class="small fm-pd-hint">Harga diedit di <a href="repair.php?id=' . $id . '&amp;focus=parts">Pilih alat ganti</a>.</p></div>';
        return '<p><a class="fm-back" href="repair.php?id=' . $id . '">&larr; Butiran tiket</a></p>'
            . '<div class="fm-thead"><h2>Bayaran ' . fe($r['ticket_no']) . '</h2>' . self::badge((string) $r['status'], (string) ($r['kind'] ?? '')) . '</div>'
            . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
            . '<div class="fm-payduo">' . $left . self::payPanel($user, $r, $d, $csrf, true, $partsBlock) . '</div>';
    }

    public static function show(array $user, array $r, array $d, string $csrf, string $error = ''): string
    {
        $id = (int) $r['id'];
        $open = !in_array($r['status'], FmRepair::FINAL, true);
        $sum = $d['summary'];
        $m = [self::class, 'm'];

        $html = '<p><a class="fm-back" href="repair.php">&larr; Tiket aktif</a></p>'
            . '<div class="fm-thead"><h2>' . fe($r['ticket_no']) . '</h2>' . self::badge((string) $r['status'], (string) ($r['kind'] ?? '')) . self::due($r)
            . '<span class="fm-tech">' . fe($r['tech_name'] ?? 'Belum assign') . '</span>'
            . (($r['kind'] ?? '') === 'warranty' ? '<span class="fm-pill fm-warn">Tuntutan waranti' . (($r['parent_no'] ?? null) !== null ? ' · <a href="repair.php?id=' . (int) $r['parent_id'] . '">' . fe($r['parent_no']) . '</a>' : '') . '</span>' : '')
            . '<span class="fm-print-links">' . implode('', array_map(static fn (string $k, string $label): string => '<a class="btn ghost" href="repair.php?id=' . $id . '&amp;print=' . $k . '">Cetak ' . fe(strtolower($label)) . '</a>', array_keys(self::PRINTS), self::PRINTS)) . '</span></div>'
            . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
            . (($d['notice'] ?? '') !== '' ? '<p class="fm-notice" role="status">' . fe($d['notice']) . '</p>' : '')
            . '<div class="fm-ticket"><div class="fm-tmain">';

        // Butiran
        $html .= '<section class="panel fm-card"><div class="fm-section-head"><h3>Butiran</h3><span class="muted small">' . fe($r['branch_name']) . ' · diterima ' . fe(substr((string) $r['created_at'], 0, 16)) . '</span></div><dl>'
            . '<dt>Pelanggan</dt><dd>' . fe($r['customer_name']) . ' · ' . fe($r['customer_phone']) . '</dd>'
            . '<dt>Peranti</dt><dd>' . fe($r['device_brand'] . ' ' . $r['device_model']) . ($r['serial_imei'] !== null ? ' <span class="muted small">IMEI ' . fe($r['serial_imei']) . '</span>' : '') . '</dd>'
            . '<dt>Pakej</dt><dd>' . ($r['package_name'] !== null ? fe($r['package_name']) . ($r['package_kind'] === 'special' ? ' <span class="fm-pill fm-warn">Special Case</span>' : '') : '-') . '</dd>'
            . '<dt>Kerosakan</dt><dd class="pre">' . fe($r['issue']) . '</dd>'
            . '<dt>Catatan</dt><dd>' . fe($r['customer_note'] ?? '-') . '</dd>'
            . '<dt>Anggaran</dt><dd>' . $m((int) $r['estimate_sen']) . '</dd>'
            . '</dl></section>';

        // Alat ganti
        $html .= '<section id="fm-repair-parts" class="panel fm-card"><div class="fm-section-head"><h3>Alat ganti</h3><span class="muted small">Stok ditolak semasa Siap</span></div>';
        if ($d['parts']) {
            $html .= '<table><thead><tr><th>Alat ganti</th><th>Kuantiti</th><th>Jumlah</th><th>Stok</th><th></th></tr></thead><tbody>';
            foreach ($d['parts'] as $p) {
                $rm = ($open && fm_can($user, 'repair.parts'))
                    ? '<form method="post" action="repair.php">' . self::act('part_remove', $id) . '<input type="hidden" name="rp" value="' . (int) $p['id'] . '">' . self::hidden($csrf) . '<button type="submit" class="link">Buang</button></form>'
                    : '';
                if ($rm === '' && $d['summary']['paid_sen'] > 0 && fm_can($user, 'part.refund')) {
                    $rm = '<details class="fm-part-refund"><summary>Refund</summary><form method="post" action="repair.php">' . self::act('part_refund', $id) . '<input type="hidden" name="rp" value="' . (int) $p['id'] . '">' . self::hidden($csrf)
                        . '<label>Kaedah<select name="method">' . implode('', array_map(static fn ($k, $l) => '<option value="' . fe($k) . '">' . fe($l) . '</option>', array_keys(FmRepair::METHODS), FmRepair::METHODS)) . '</select></label>'
                        . '<label>Sebab<input name="note" maxlength="200" required placeholder="Contoh: rosak / pelanggan batal"></label>'
                        . '<label>Ganti stok<select name="replace"><option value="0">Tidak</option><option value="1">Ya (beri unit baru, tolak stok)</option></select></label>'
                        . '<button type="submit" class="ghost fm-refund-btn">Refund</button></form></details>';
                }
                $html .= '<tr><td>' . fe($p['name']) . '<br><span class="muted small">' . fe($p['sku']) . '</span></td><td>' . (int) $p['qty'] . '</td><td>'
                    . $m((int) $p['qty'] * (int) $p['unit_price_sen']) . '</td><td>'
                    . ((int) $p['deducted'] === 1 ? '<span class="fm-pill fm-ok">Ditolak</span>' : '<span class="fm-pill fm-warn">Ditempah</span>') . '</td><td>' . $rm . '</td></tr>';
            }
            $html .= '</tbody></table>';
        } else {
            $html .= '<p class="muted small">Tiada alat ganti.</p>';
        }
        if ($open && fm_can($user, 'repair.parts')) {
            $html .= '<p><a class="btn" href="repair.php?id=' . $id . '&amp;focus=parts">Pilih alat ganti</a></p>';
        }
        $html .= '</section>';

        // Password telefon
        $pc = '<section class="panel fm-card"><div class="fm-section-head"><h3>Password telefon</h3><span class="muted small">' . fe(FmRepair::PASSCODE_TYPES[$r['passcode_type']] ?? '-') . '</span></div>';
        if ($r['passcode_type'] === 'none') {
            $pc .= '<p class="muted small">Pelanggan tiada password.</p>';
        } elseif ($r['passcode_enc'] === null) {
            $pc .= '<p class="muted small">Password telah dipadam (tiket ditutup).</p>';
        } elseif (($d['passcode'] ?? null) !== null) {
            $pc .= '<p class="fm-secret">' . fe($d['passcode']) . '</p><p class="muted small">Paparan ini direkod. Jangan salin ke tempat lain.</p>';
        } elseif (FmRepair::canSeePasscode($user, $r)) {
            $pc .= '<form method="post" action="repair.php">' . self::act('passcode', $id) . self::hidden($csrf) . '<button type="submit" class="ghost">Lihat password</button></form>';
        } else {
            $pc .= '<p class="muted small">Hanya juruteknik tiket ini, admin dan owner boleh lihat.</p>';
        }
        if ($d['views']) {
            $pc .= '<p class="muted small">Dilihat: ' . fe(implode(', ', array_map(static fn (array $v): string => $v['username'] . ' ' . substr((string) $v['viewed_at'], 5, 11), $d['views']))) . '</p>';
        }
        $html .= $pc . '</section>';

        // Nota juruteknik
        $html .= '<section class="panel fm-card"><div class="fm-section-head"><h3>Nota juruteknik</h3><span class="muted small">Dalaman</span></div>';
        if (fm_can($user, 'repair.update')) {
            $html .= '<form method="post" action="repair.php">' . self::act('notes', $id) . self::hidden($csrf)
                . '<textarea name="tech_notes" rows="3" maxlength="2000">' . fe($r['tech_notes'] ?? '') . '</textarea><button type="submit" class="ghost">Simpan nota</button></form>';
        } else {
            $html .= '<p class="pre">' . fe($r['tech_notes'] ?? '-') . '</p>';
        }
        $html .= '</section>';

        // Status & sejarah
        $html .= '<section class="panel fm-card"><div class="fm-section-head"><h3>Status</h3></div>';
        if (self::statusChoices($user, $r)) $html .= self::smartStatus($user, $r, $csrf, 'detail');
        $html .= '<ul class="history">';
        foreach ($d['history'] as $h) {
            $html .= '<li><span class="muted">' . fe(substr((string) $h['changed_at'], 0, 16)) . '</span> '
                . self::badge((string) $h['to_status']) . ' oleh ' . fe($h['username'])
                . ($h['note'] !== null ? ': ' . fe($h['note']) : '') . '</li>';
        }
        $html .= '</ul></section></div>';

        // Lajur kanan: caj & bayaran
        $html .= '<div class="fm-tside">' . self::payPanel($user, $r, $d, $csrf, false);

        if ($open && fm_can($user, 'repair.assign')) {
            $o = '<option value="">Belum assign</option>';
            $anyFull = false;
            foreach ($d['techs'] as $t) {
                if ((int) $t['branch_id'] !== (int) $r['branch_id']) {
                    continue;
                }
                $isCur = (int) $t['id'] === (int) ($r['assigned_to'] ?? 0);
                if (!$isCur && empty($t['is_tech'])) {
                    continue;
                }
                if (!empty($t['full']) && !$isCur) {
                    $anyFull = true;
                    $o .= '<option value="' . (int) $t['id'] . '" hidden disabled data-full="1">' . fe((string) ($t['display_name'] ?? $t['username'])) . '</option>';
                    continue;
                }
                $o .= '<option value="' . (int) $t['id'] . '"' . ($isCur ? ' selected' : '') . '>' . fe((string) ($t['display_name'] ?? $t['username'])) . '</option>';
            }
            $html .= '<section class="panel fm-card"><div class="fm-section-head"><h3>Juruteknik</h3></div><form method="post" action="repair.php" class="inline">' . self::act('assign', $id) . self::hidden($csrf)
                . '<label class="grow">Assign kepada<select name="assigned_to">' . $o . '</select></label><label class="grow">Sebab tukar (pilihan)<input name="reason" maxlength="255"></label>'
                . ($anyFull ? '<label class="chk"><input type="checkbox" name="cap_override" value="1"> Langkau had point (sebab wajib)</label>' : '')
                . '<button type="submit" class="ghost">Tukar</button></form>';
            $html .= self::assignLog($d['assignments'] ?? []) . '</section>';
        } elseif (!empty($d['assignments'])) {
            $html .= '<section class="panel fm-card"><div class="fm-section-head"><h3>Juruteknik</h3></div>' . self::assignLog($d['assignments']) . '</section>';
        }
        $html .= self::warrantyBox($user, $r, $d, $csrf);
        return $html . '</div></div>';
    }

    /** @param list<array<string,mixed>> $rows */
    public static function packages(array $user, array $rows, string $csrf, string $error = ''): string
    {
        $manage = fm_can($user, 'packages.manage');
        $dur = static function (int $current): string {
            $o = '';
            foreach (self::DURATIONS as $k => $label) {
                $o .= '<option value="' . $k . '"' . ($k === $current ? ' selected' : '') . '>' . fe($label) . '</option>';
            }
            return '<select name="est_minutes">' . $o . '</select>';
        };
        $kind = static function (string $current): string {
            $o = '';
            foreach (FmPackages::KINDS as $k => $label) {
                $o .= '<option value="' . fe($k) . '"' . ($k === $current ? ' selected' : '') . '>' . fe($label) . '</option>';
            }
            return '<select name="kind">' . $o . '</select>';
        };
        $html = '<div class="row"><h2>Pakej servis</h2></div><p class="muted small">Satu tiket = satu pakej. Special Case digunakan bila tiada pakej biasa yang sesuai. Harga RM 0.00 = belum ditetapkan.</p>'
            . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '');
        foreach (FmPackages::KINDS as $k => $label) {
            $html .= '<section class="panel fm-card"><div class="fm-section-head"><h3>' . fe($label) . '</h3></div><div class="fm-table-wrap"><table><thead><tr><th>Nama</th><th>Harga</th><th>Anggaran masa</th>' . ($manage ? '<th>Jenis</th><th>Aktif</th><th></th>' : '') . '</tr></thead><tbody>';
            foreach ($rows as $p) {
                if ($p['kind'] !== $k) {
                    continue;
                }
                $pid = (int) $p['id'];
                if ($manage) {
                    $f = 'pkg' . $pid;
                    $html .= '<tr' . ((int) $p['active'] === 1 ? '' : ' class="muted"') . '><td><input form="' . $f . '" name="name" maxlength="80" value="' . fe($p['name']) . '"></td>'
                        . '<td><input form="' . $f . '" name="price" inputmode="decimal" class="fm-qty" value="' . fe(number_format((int) $p['price_sen'] / 100, 2, '.', '')) . '"></td>'
                        . '<td>' . str_replace('<select ', '<select form="' . $f . '" ', $dur((int) $p['est_minutes'])) . '</td>'
                        . '<td>' . str_replace('<select ', '<select form="' . $f . '" ', $kind((string) $p['kind'])) . '</td>'
                        . '<td><select form="' . $f . '" name="active"><option value="1"' . ((int) $p['active'] === 1 ? ' selected' : '') . '>Ya</option><option value="0"' . ((int) $p['active'] === 1 ? '' : ' selected') . '>Tidak</option></select></td>'
                        . '<td><form id="' . $f . '" method="post" action="repair.php">' . self::act('package_save', $pid) . self::hidden($csrf) . '<button type="submit" class="ghost">Simpan</button></form></td></tr>';
                } else {
                    $html .= '<tr><td>' . fe($p['name']) . '</td><td>' . self::m((int) $p['price_sen']) . '</td><td>' . fe(self::DURATIONS[(int) $p['est_minutes']] ?? ((int) $p['est_minutes'] . ' min')) . '</td></tr>';
                }
            }
            $html .= '</tbody></table></div></section>';
        }
        if ($manage) {
            $html .= '<section class="panel fm-card"><div class="fm-section-head"><h3>Tambah pakej</h3></div><form method="post" action="repair.php" class="inline">' . self::act('package_save', 0) . self::hidden($csrf)
                . '<label class="grow">Nama<input name="name" maxlength="80" required></label><label>Jenis' . $kind('normal') . '</label>'
                . '<label>Harga (RM)<input name="price" inputmode="decimal" class="fm-qty"></label><label>Anggaran masa' . $dur(1440) . '</label>'
                . '<input type="hidden" name="active" value="1"><button type="submit">Tambah</button></form></section>';
        }
        return $html;
    }

    /**
     * Stok alat ganti (tidak berubah dari V2.05).
     * @param list<array<string,mixed>> $rows
     * @param list<array{id:int,name:string}> $branches
     * @param array<string,mixed> $old
     * @param array<string,string> $errors
     */
    public static function parts(array $user, array $rows, string $search, string $csrf, array $branches, array $old = [], array $errors = [], string $error = ''): string
    {
        $m = [self::class, 'm'];
        $manage = fm_can($user, 'parts.manage');
        $html = '<h2>Stok alat ganti</h2>'
            . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
            . '<form class="filters" method="get" action="repair.php" data-fm-auto><input type="hidden" name="view" value="parts"><input type="search" name="q" placeholder="Cari kod item atau nama" maxlength="60" value="' . fe($search) . '"><button type="submit">Cari</button>' . ($search !== '' ? '<a class="btn ghost" href="repair.php?view=parts">Reset</a>' : '') . '</form>';
        if ($rows) {
            $html .= '<div class="fm-table-wrap"><table><thead><tr><th>Kod item</th><th>Nama</th><th>Cawangan</th><th>Harga</th><th>Stok</th>' . ($manage ? '<th>Kos</th><th>Laraskan stok</th>' : '') . '</tr></thead><tbody>';
            foreach ($rows as $p) {
                $html .= '<tr><td>' . fe($p['sku']) . '</td><td>' . fe($p['name']) . '</td><td>' . fe($p['branch_name']) . '</td><td>'
                    . $m((int) $p['price_sen']) . '</td><td class="' . ((int) $p['qty'] <= 2 ? 'low' : '') . '">' . (int) $p['qty'] . '</td>';
                if ($manage) {
                    $html .= '<td>' . $m((int) $p['cost_sen']) . '</td><td><form method="post" action="repair.php" class="mini">' . self::act('parts_adjust', (int) $p['id']) . self::hidden($csrf)
                        . '<input name="change" type="number" min="-100000" max="100000" required placeholder="+/-" aria-label="Perubahan kuantiti">'
                        . '<input name="note" maxlength="255" placeholder="Sebab (wajib jika tolak)" aria-label="Sebab">'
                        . '<button type="submit">OK</button></form></td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table></div>';
        } else {
            $html .= '<p class="muted">Tiada alat ganti.</p>';
        }
        if (!$manage) {
            return $html;
        }
        $field = static function (string $name, string $label, string $attrs = '') use ($old, $errors): string {
            $err = isset($errors[$name]) ? '<span class="error">' . fe($errors[$name]) . '</span>' : '';
            return '<label>' . fe($label) . '<input name="' . $name . '" value="' . fe($old[$name] ?? '') . '" ' . $attrs . '>' . $err . '</label>';
        };
        $html .= '<h3>Tambah alat ganti</h3><form method="post" action="repair.php" class="grid">' . self::act('parts_create', 0) . self::hidden($csrf);
        if (FmRepair::isAdmin($user)) {
            $o = '';
            foreach ($branches as $b) {
                $o .= '<option value="' . (int) $b['id'] . '"' . ((string) ($old['branch_id'] ?? '') === (string) $b['id'] ? ' selected' : '') . '>' . fe($b['name']) . '</option>';
            }
            $html .= '<label>Cawangan<select name="branch_id" required>' . $o . '</select>' . (isset($errors['branch_id']) ? '<span class="error">' . fe($errors['branch_id']) . '</span>' : '') . '</label>';
        }
        return $html . $field('barcode', 'Kod item (barcode)', 'maxlength="40"') . (isset($errors['sku']) ? '<span class="error">' . fe($errors['sku']) . '</span>' : '') . $field('name', 'Nama', 'required maxlength="120"')
            . $field('cost', 'Kos (RM)', 'inputmode="decimal"') . $field('price', 'Harga jual (RM)', 'inputmode="decimal"')
            . $field('qty', 'Stok awal', 'type="number" min="0" max="100000"')
            . '<div class="wide"><button type="submit">Simpan</button></div></form>';
    }
}
