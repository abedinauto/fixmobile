<?php
declare(strict_types=1);
require_once __DIR__ . '/inventory.php';
require_once __DIR__ . '/repair-pages.php';

/** HTML Inventori (V2.08). Semua output di-escape. */
final class FmInventoryPages
{
    private static function m(int $sen): string { return fe(FmRepair::formatMoney($sen)); }

    /** Encode the stored scanner alias verbatim, or SKU if no alias exists. Code 128 B / C. */
    public static function barcodeValue(array $r): string
    {
        $code = (string) ($r['barcode'] ?? '');
        return $code !== '' ? $code : (string) ($r['sku'] ?? '');
    }

    /** Start, data, weighted modulo-103 checksum, stop. Never truncate the code. */
    public static function barcodeSymbols(string $code): array
    {
        if (!preg_match('/^[\x20-\x7e]{1,40}$/D', $code)) return [];
        if (strlen($code) % 2 === 0 && ctype_digit($code)) {
            $symbols = [105];
            foreach (str_split($code, 2) as $pair) $symbols[] = (int) $pair;
        } else {
            $symbols = [104];
            foreach (str_split($code) as $char) $symbols[] = ord($char) - 32;
        }
        $sum = $symbols[0];
        for ($i = 1; $i < count($symbols); $i++) $sum += $i * $symbols[$i];
        $symbols[] = $sum % 103;
        $symbols[] = 106;
        return $symbols;
    }

    /** Vector barcode with 10-module quiet zones. Fit a 48mm usable width at >=0.25mm/module. */
    public static function barcodeSvg(string $code): ?string
    {
        $symbols = self::barcodeSymbols($code);
        if (!$symbols) return null;
        $width = 11 * (count($symbols) - 1) + 13 + 20;
        if ($width > 192) return null;
        $patterns = explode(',', '212222,222122,222221,121223,121322,131222,122213,122312,132212,221213,221312,231212,112232,122132,122231,113222,123122,123221,223211,221132,221231,213212,223112,312131,311222,321122,321221,312212,322112,322211,212123,212321,232121,111323,131123,131321,112313,132113,132311,211313,231113,231311,112133,112331,132131,113123,113321,133121,313121,211331,231131,213113,213311,213131,311123,311321,331121,312113,312311,332111,314111,221411,431111,111224,111422,121124,121421,141122,141221,112214,112412,122114,122411,142112,142211,241211,221114,413111,241112,134111,111242,121142,121241,114212,124112,124211,411212,421112,421211,212141,214121,412121,111143,111341,131141,114113,114311,411113,411311,113141,114131,311141,411131,211412,211214,211232,2331112');
        $x = 10;
        $bars = '';
        foreach ($symbols as $symbol) {
            foreach (str_split($patterns[$symbol]) as $i => $w) {
                $n = (int) $w;
                if ($i % 2 === 0) $bars .= '<rect x="' . $x . '" y="0" width="' . $n . '" height="40" fill="#000"/>';
                $x += $n;
            }
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" class="fm-barcode-svg" viewBox="0 0 ' . $width . ' 40" preserveAspectRatio="none" role="img" aria-label="Barcode ' . fe($code) . '"><rect width="' . $width . '" height="40" fill="#fff"/>' . $bars . '</svg>';
    }

    public static function barcodeLabel(array $r, bool $price): ?string
    {
        $code = self::barcodeValue($r);
        $svg = self::barcodeSvg($code);
        if ($svg === null) return null;
        return '<section class="fm-barcode-label"><strong class="fm-barcode-brand">FIX MOBILE</strong><div class="fm-barcode-name">' . fe((string) $r['name']) . '</div>' . $svg
            . '<div class="fm-barcode-code">' . fe($code) . '</div>'
            . ($price ? '<strong class="fm-barcode-price">' . self::m((int) $r['price_sen']) . '</strong>' : '') . '</section>';
    }

    private static function barcodeLink(int $id, bool $icon = false): string
    {
        return '<a class="' . ($icon ? 'fm-act' : 'btn ghost') . '" href="inventory.php?id=' . $id . '&amp;barcode=1" title="Cetak barcode" aria-label="Cetak barcode">'
            . ($icon ? '<svg width="16" height="16" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M2 3h2v14H2zm3 0h1v14H5zm3 0h3v14H8zm5 0h1v14h-1zm3 0h2v14h-2z"/></svg>' : 'Cetak barcode') . '</a>';
    }

    /** Margin = harga jual - kos; % = margin / harga jual (sama seperti borang Item baru). Dikira, tidak disimpan. */
    public static function marginPct(int $cost, int $price): ?float { return $price > 0 ? round(($price - $cost) * 100 / $price, 1) : null; }
    private static function margin(array $r): string
    {
        $cost = (int) $r['cost_sen'];
        $price = (int) $r['price_sen'];
        $pct = self::marginPct($cost, $price);
        // V2.19.9: merah bila margin bawah 50% (atau rugi), hijau 50% ke atas.
        $cls = $pct === null || $pct < 50 ? 'fm-margin-neg' : 'fm-margin';
        return '<span class="' . $cls . '">' . self::m($price - $cost) . '</span>' . ($pct !== null ? ' <span class="small ' . $cls . '">' . fe(number_format($pct, 1)) . '%</span>' : '');
    }
    /** Margin % sahaja (lajur jadual): merah bawah 50%, hijau 50% ke atas. */
    private static function marginPctCell(array $r): string
    {
        $pct = self::marginPct((int) $r['cost_sen'], (int) $r['price_sen']);
        if ($pct === null) {
            return '<span class="muted">-</span>';
        }
        return '<span class="' . ($pct < 50 ? 'fm-margin-neg' : 'fm-margin') . '">' . fe(number_format($pct, 2)) . '</span>';
    }
    private static function hidden(string $csrf): string { return '<input type="hidden" name="csrf" value="' . fe($csrf) . '">'; }
    private static function act(string $do, int $id): string { return '<input type="hidden" name="do" value="' . e($do) . '"><input type="hidden" name="id" value="' . $id . '">'; }

    private static function level(array $r): string
    {
        return match (FmParts::level((int) $r['available'])) {
            'zero' => '<span class="fm-pill fm-zero">Tiada stok</span>',
            'low' => '<span class="fm-pill fm-bad">Rendah</span>',
            default => '<span class="fm-pill fm-ok">OK</span>',
        };
    }

    private static function select(string $name, array $opts, string $current, string $attrs = ''): string
    {
        $o = '';
        foreach ($opts as $k => $label) {
            $o .= '<option value="' . fe($k) . '"' . ((string) $k === $current ? ' selected' : '') . '>' . fe($label) . '</option>';
        }
        return '<select name="' . fe($name) . '" ' . $attrs . '>' . $o . '</select>';
    }

    private static function tstatus(string $s): string
    {
        $cls = ['requested' => 'fm-warn', 'shipped' => 'fm-tech', 'received' => 'fm-ok', 'rejected' => 'fm-bad', 'cancelled' => 'fm-bad'][$s] ?? '';
        return '<span class="fm-pill ' . $cls . '">' . fe(FmTransfers::STATUSES[$s] ?? $s) . '</span>';
    }

    /** @param array<string,mixed> $f */
    public static function list(array $user, array $rows, array $stats, array $f, array $branches): string
    {
        $manage = fm_can($user, 'parts.manage');
        $owner = FmRepair::isAdmin($user);
        $html = '<div class="row"><h2>Stok' . ($owner ? ' semua cawangan' : '') . '</h2>' . ($manage ? '<a class="btn" href="inventory.php?view=new">+ Item baru</a>' : '') . '</div>'
            . '<div class="fm-mini-stats fm-inv-stats">'
            . '<div class="fm-mini"><span><span class="muted small">Item</span><strong>' . (int) $stats['items'] . '</strong></span></div>'
            . '<div class="fm-mini"><span><span class="muted small">Unit dalam stok</span><strong>' . (int) $stats['units'] . '</strong></span></div>'
            . ($manage ? '<div class="fm-mini"><span><span class="muted small">Nilai stok (kos)</span><strong>' . self::m($stats['value_sen']) . '</strong></span></div>' : '')
            . '<a class="fm-mini" href="inventory.php?low=1"><span><span class="muted small">Stok rendah</span><strong class="fm-bad-t">' . (int) $stats['low'] . '</strong></span></a>'
            . ($manage ? '<div class="fm-mini"><span><span class="muted small">Rosak (unit)</span><strong class="fm-defect">' . (int) ($stats['defect'] ?? 0) . '</strong></span></div>' : '')
            . '<div class="fm-mini"><span><span class="muted small">Tiada stok</span><strong>' . (int) $stats['out'] . '</strong></span></div>'
            . '</div>';
        $html .= '<form class="filters" method="get" action="inventory.php" data-fm-auto><input type="search" name="q" placeholder="Cari nama atau imbas kod item" maxlength="60" value="' . fe($f['q'] ?? '') . '">'
            . self::select('category', ['' => 'Semua kategori'] + FmParts::CATEGORIES, (string) ($f['category'] ?? ''));
        if ($owner) {
            $b = ['' => 'Semua cawangan'];
            foreach ($branches as $br) {
                $b[(string) $br['id']] = (string) $br['name'];
            }
            $html .= self::select('branch', $b, (string) ($f['branch'] ?? ''));
        }
        $html .= '<label class="fm-chip"><input type="checkbox" name="low" value="1"' . (!empty($f['low']) ? ' checked' : '') . '> Stok rendah sahaja</label>' . self::select('per', ['10' => 'Papar 10', '20' => 'Papar 20', '25' => 'Papar 25', '50' => 'Papar 50', '100' => 'Papar 100'], (string) FmParts::perPage($f)) . '<button type="submit">Tapis</button><a class="btn ghost" href="inventory.php">Reset</a></form>';
        if (!$rows) {
            return $html . '<p class="muted">Tiada item.</p>';
        }
        if ($owner && empty($f['branch'])) {
            return $html . self::listByItem($rows, $branches, $manage, (max(1, (int) ($f['page'] ?? 1)) - 1) * FmParts::perPage($f));
        }
        $html .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Item</th><th>Kategori</th>' . ($owner ? '<th>Cawangan</th>' : '') . '<th>Harga</th>' . ($manage ? '<th>Kos</th><th>Margin</th>' : '') . '<th>Tersedia</th><th>Ditempah</th><th>Status</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $html .= '<tr><td><a href="inventory.php?id=' . (int) $r['id'] . '"><strong>' . fe($r['name']) . '</strong></a><span class="muted small">' . fe($r['sku']) . '' . '</span></td>'
                . '<td>' . fe(FmParts::CATEGORIES[$r['category']] ?? $r['category']) . '</td>'
                . ($owner ? '<td>' . fe($r['branch_name']) . '</td>' : '')
                . '<td>' . self::m((int) $r['price_sen']) . '</td>'
                . ($manage ? '<td>' . self::m((int) $r['cost_sen']) . '</td><td>' . self::margin($r) . '</td>' : '')
                . '<td><strong>' . (int) $r['available'] . '</strong></td>'
                . '<td>' . ((int) $r['reserved'] > 0 ? (int) $r['reserved'] : '<span class="muted">-</span>') . '</td>'
                . '<td>' . self::level($r) . '</td></tr>';
        }
        return $html . '</tbody></table></div>';
    }

    /**
     * V2.19.7 paging: "Sebelum / Halaman N dari M (X item) / Seterusnya", kekalkan penapis semasa.
     * @param array<string,mixed> $f @param array{page:int,pages:int,total:int} $pg
     */
    public static function pager(array $f, array $pg): string
    {
        $page = (int) $pg['page'];
        $pages = (int) $pg['pages'];
        $total = (int) $pg['total'];
        if ($total === 0) {
            return '';
        }
        $keep = [];
        foreach (['view', 'q', 'category', 'branch', 'per'] as $k) {
            if (($f[$k] ?? '') !== '' && ($f[$k] ?? 0) !== 0) {
                $keep[$k] = (string) $f[$k];
            }
        }
        if (!empty($f['low'])) {
            $keep['low'] = '1';
        }
        $url = static fn (int $n): string => 'inventory.php?' . http_build_query($keep + ['page' => $n]);
        $html = '<nav class="fm-pager">';
        $html .= $page > 1 ? '<a class="btn ghost" href="' . fe($url($page - 1)) . '">&lsaquo; Sebelum</a>' : '<span class="btn ghost fm-off">&lsaquo; Sebelum</span>';
        $html .= '<span class="muted small">Halaman ' . $page . ' dari ' . $pages . ' (' . number_format($total) . ' item)</span>';
        $html .= $page < $pages ? '<a class="btn ghost" href="' . fe($url($page + 1)) . '">Seterusnya &rsaquo;</a>' : '<span class="btn ghost fm-off">Seterusnya &rsaquo;</span>';
        return $html . '</nav>';
    }

    /**
     * Owner, semua cawangan: satu baris setiap item (ikut SKU), stok tersedia setiap cawangan dalam lajur sendiri.
     * Klik nombor cawangan untuk buka item di cawangan itu. Merah = tinggal 1 unit (bawah 2), kelabu 0 = tiada stok, "–" = tiada di cawangan itu.
     * @param list<array<string,mixed>> $rows @param list<array<string,mixed>> $branches
     */
    private static function listByItem(array $rows, array $branches, bool $manage = false, int $offset = 0): string
    {
        $items = [];
        foreach ($rows as $r) {
            $k = (string) $r['sku'];
            $items[$k] ??= ['r' => $r, 'cells' => [], 'total' => 0];
            $items[$k]['cells'][(int) $r['branch_id']] = $r;
            $items[$k]['total'] += max(0, (int) $r['available']);
        }
        // V2.19.12 lajur ikut jadual item sistem lama (Bil, Item + kod/jenis/brand di bawah nama, Warna, Kos, Harga, Margin, Jumlah, Status, Tindakan; Pointshop/Waranti/Point dibuang atas permintaan owner).
        $html = '<div class="fm-table-wrap"><table class="fm-list fm-stock-item fm-stock-old"><thead><tr><th>Bil</th><th>Item</th><th>Warna</th>'
            . ($manage ? '<th class="fm-num">Kos (RM)</th>' : '') . '<th class="fm-num">Harga (RM)</th>' . ($manage ? '<th class="fm-num">Margin (%)</th>' : '')
            . '<th>Jumlah</th><th>Status</th>' . ($manage ? '<th>Tindakan</th>' : '') . '</tr></thead><tbody>';
        $storeId = 0;
        foreach ($branches as $b) {
            if (strcasecmp((string) $b['name'], FmParts::STORE_NAME) === 0) {
                $storeId = (int) $b['id'];
            }
        }
        $dialogs = '';
        $n = 0;
        foreach ($items as $it) {
            $r = $it['r'];
            $n++;
            $out = 0;
            $low = 0;
            // V2.19.4 pop-up menegak: satu baris setiap cawangan (kod ringkas + nama), lajur Tersedia, Ditempah, Rosak.
            $list = '';
            foreach ($branches as $b) {
                $c = $it['cells'][(int) $b['id']] ?? null;
                $full = (string) $b['name'];
                $bn = '<td><strong>' . fe(FmParts::branchCode($full)) . '</strong> <span class="muted small">' . fe($full) . '</span></td>';
                if ($c === null) {
                    $list .= '<tr>' . $bn . '<td class="fm-cell muted" colspan="3">tiada di cawangan ini</td></tr>';
                    continue;
                }
                $a = (int) $c['available'];
                $cls = ['zero' => 'zero', 'low' => 'low', 'ok' => ''][FmParts::level($a)];
                $out += $a <= 0 ? 1 : 0;
                $low += $cls === 'low' ? 1 : 0;
                $d = (int) ($c['defect_qty'] ?? 0);
                $list .= '<tr>' . $bn . '<td class="fm-cell ' . $cls . '"><a href="inventory.php?id=' . (int) $c['id'] . '" title="' . fe($full) . ': Stok masuk / pelarasan / rosak" data-fm-cell data-id="' . (int) $c['id'] . '"'
                    . ' data-item="' . fe((string) $r['name']) . '" data-sku="' . fe((string) $r['sku']) . '" data-branch="' . fe($full) . '" data-qty="' . (int) $c['qty'] . '"'
                    . ' data-avail="' . $a . '" data-reserved="' . (int) $c['reserved'] . '" data-defect="' . $d . '">' . $a . '</a></td>'
                    . '<td class="fm-num">' . (int) $c['reserved'] . '</td><td class="fm-num' . ($d > 0 ? ' fm-defect' : '') . '">' . $d . '</td></tr>';
            }
            $summary = count($it['cells']) . ' cawangan' . ($out ? ' · ' . $out . ' tiada stok' : '') . ($low ? ' · ' . $low . ' rendah' : '');
            // Pautan item/tindakan guna baris Stor Utama jika ada (sumber stok), jika tidak baris pertama.
            $pid = (int) (($storeId && isset($it['cells'][$storeId])) ? $it['cells'][$storeId]['id'] : $r['id']);
            $html .= '<tr><td class="muted">' . ($offset + $n) . '</td>'
                . '<td><a href="inventory.php?id=' . $pid . '"><strong>' . fe($r['name']) . '</strong></a><span class="muted small">' . fe((string) $r['sku'])
                    . ' · ' . fe(FmParts::CATEGORIES[$r['category']] ?? $r['category']) . (($r['brand'] ?? '') !== '' && $r['brand'] !== null ? ' · ' . fe((string) $r['brand']) : '') . '</span></td>'
                . '<td>' . fe((string) ($r['colour'] ?? '') ?: '-') . '</td>'
                . ($manage ? '<td class="fm-num">' . number_format((int) $r['cost_sen'] / 100, 2) . '</td>' : '')
                . '<td class="fm-num">' . number_format((int) $r['price_sen'] / 100, 2) . '</td>'
                . ($manage ? '<td class="fm-num">' . self::marginPctCell($r) . '</td>' : '')
                . '<td class="fm-total"><a class="fm-total-link" href="inventory.php?view=matrix&amp;q=' . rawurlencode((string) $r['sku']) . '" data-fm-branches="fm-br-' . $n . '" title="' . fe($summary) . '">' . $it['total'] . '</a></td>'
                . '<td>' . ((int) ($r['active'] ?? 1) ? '<span class="fm-pill fm-ok">Aktif</span>' : '<span class="fm-pill fm-bad">Tidak aktif</span>') . '</td>'
                . ($manage ? '<td class="fm-stock-acts"><a class="fm-act" href="inventory.php?id=' . $pid . '#fm-ubah" title="Ubah item" aria-label="Ubah item">&#9998;</a>'
                    . '<a class="fm-act" href="inventory.php?id=' . $pid . '#fm-stok-masuk" title="Stok masuk" aria-label="Stok masuk">&#43;</a>'
                    . '<a class="fm-act" href="inventory.php?view=transfer_new" title="Pindah stok" aria-label="Pindah stok">&#8644;</a>' . self::barcodeLink($pid, true) . '</td>' : '')
                . '</tr>';
            $dialogs .= '<dialog class="fm-modal fm-branch-modal" id="fm-br-' . $n . '" aria-labelledby="fm-br-h' . $n . '"><div class="fm-section-head"><h3 id="fm-br-h' . $n . '">' . fe((string) $r['name']) . '</h3>'
                . '<button type="button" class="ghost" data-fm-br-close aria-label="Tutup">&#10005;</button></div>'
                . '<p class="muted small">' . fe((string) $r['sku']) . ' · Jumlah tersedia <strong>' . $it['total'] . '</strong>' . ($manage ? ' · Klik nombor untuk Stok masuk / Pelarasan' : '') . '</p>'
                . '<table class="fm-list fm-matrix fm-branch-list"><thead><tr><th>Cawangan</th><th>Tersedia</th><th>Ditempah</th><th>Rosak</th></tr></thead><tbody>' . $list . '</tbody></table></dialog>';
        }
        $html .= '</tbody></table></div>' . $dialogs . ($manage ? self::cellModal() : '');
        return $html . '<p class="muted small">Klik nombor Jumlah untuk lihat stok setiap cawangan. Merah = tinggal 1 unit (bawah 2), 0 = tiada stok. Pilih satu cawangan di tapisan untuk lihat item yang ada stok di cawangan itu sahaja.</p>';
    }

    /**
     * V2.18.8 pop-up stok cawangan (owner): klik sel stok dalam senarai -> Stok masuk / Pelarasan untuk item di cawangan itu tanpa tukar halaman.
     * fm.js isi nama, cawangan, stok dan id. Tanpa JS, sel terus buka halaman item. Pelayan semak kebenaran + CSRF seperti biasa.
     */
    private static function cellModal(): string
    {
        $h = '<input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="id" value="" data-fm-c-id><input type="hidden" name="back" value="list">';
        return '<dialog class="fm-modal fm-cell-modal" data-fm-cell-modal aria-labelledby="fm-c-h"><div class="fm-section-head"><h3 id="fm-c-h" data-fm-c-title></h3><button type="button" class="ghost" data-fm-c-close aria-label="Tutup">&#10005;</button></div>'
            . '<p class="muted small" data-fm-c-sub></p>'
            . '<div class="fm-adv-auto"><div><span class="muted small">Stok</span><strong data-fm-c-qty></strong></div><div><span class="muted small">Tersedia</span><strong data-fm-c-avail></strong></div><div><span class="muted small">Ditempah repair</span><strong data-fm-c-res></strong></div><div><span class="muted small">Rosak</span><strong data-fm-c-def></strong></div></div>'
            . '<form method="post" action="inventory.php"><input type="hidden" name="do" value="stock_in">' . $h . '<h4>Stok masuk</h4>'
            . '<div class="fm-2"><label>Kuantiti<input name="qty" type="number" min="1" max="100000" required></label><label>No. invois<input name="invoice" maxlength="40"></label></div>'
            . '<label>Pembekal<input name="supplier" maxlength="80"></label><button type="submit">Tambah stok</button></form>'
            . '<form method="post" action="inventory.php"><input type="hidden" name="do" value="adjust">' . $h . '<h4>Pelarasan <span class="muted small">rosak, hilang, kiraan</span></h4>'
            . '<div class="fm-2"><label>Tambah / tolak<input name="change" type="number" min="-100000" max="100000" required placeholder="cth. -1"></label><label>Sebab<input name="note" maxlength="200" required></label></div>'
            . '<button type="submit" class="ghost">Laraskan</button></form>'
            . self::defectForm($h)
            . '<p><a href="#" data-fm-c-open>Buka halaman penuh item &rarr;</a></p></dialog>';
    }

    /** Borang defect: tanda rosak (stok -> defect) atau buang defect. $hidden = csrf + id + (pilihan) back. */
    private static function defectForm(string $hidden): string
    {
        return '<form method="post" action="inventory.php"><input type="hidden" name="do" value="defect">' . $hidden . '<h4>Rosak <span class="muted small">unit rosak, tidak boleh dijual</span></h4>'
            . '<div class="fm-2"><label>Kuantiti<input name="qty" type="number" min="1" max="100000" required></label><label>Sebab<input name="note" maxlength="200" required placeholder="cth. LCD pecah semasa pasang"></label></div>'
            . '<div class="fm-2"><button type="submit" name="act" value="mark" class="ghost">Tanda rosak</button><button type="submit" name="act" value="writeoff" class="ghost">Buang rosak</button></div></form>';
    }

    /** @param array{branches:list<array<string,mixed>>,rows:list<array<string,mixed>>} $mx */
    public static function matrix(array $mx, array $f): string
    {
        $html = '<div class="row"><h2>Matriks stok cawangan</h2></div><p class="muted small">Kuantiti tersedia (tolak tempahan repair). Merah = tinggal 1 unit (bawah 2), 0 = tiada stok, "–" = tiada item di cawangan itu.</p>'
            . '<form class="filters" method="get" action="inventory.php"><input type="hidden" name="view" value="matrix"><input name="q" placeholder="Cari nama atau kod item" maxlength="60" value="' . fe($f['q'] ?? '') . '">'
            . self::select('category', ['' => 'Semua kategori'] + FmParts::CATEGORIES, (string) ($f['category'] ?? '')) . '<button type="submit">Tapis</button></form>';
        if (!$mx['rows']) {
            return $html . '<p class="muted">Tiada item.</p>';
        }
        $html .= '<div class="fm-table-wrap"><table class="fm-list fm-matrix"><thead><tr><th>Item</th>';
        foreach ($mx['branches'] as $b) {
            $html .= '<th>' . fe($b['name']) . '</th>';
        }
        $html .= '<th>Jumlah</th></tr></thead><tbody>';
        foreach ($mx['rows'] as $r) {
            $html .= '<tr><td><strong>' . fe($r['name']) . '</strong><span class="muted small">' . fe($r['sku']) . ' · ' . fe(FmParts::CATEGORIES[$r['category']] ?? '') . '</span></td>';
            foreach ($mx['branches'] as $b) {
                $c = $r['cells'][(int) $b['id']] ?? null;
                if ($c === null) {
                    $html .= '<td class="fm-cell muted">–</td>';
                    continue;
                }
                $cls = ['zero' => 'zero', 'low' => 'low', 'ok' => ''][FmParts::level((int) $c['available'])];
                $html .= '<td class="fm-cell ' . $cls . '"><a href="inventory.php?id=' . $c['id'] . '">' . $c['available'] . '</a></td>';
            }
            $html .= '<td class="fm-cell"><strong>' . (int) $r['total'] . '</strong></td></tr>';
        }
        return $html . '</tbody></table></div>';
    }

    /**
     * Medan item ikut susunan borang ADD ITEM sistem lama.
     * @param array<string,mixed> $old @param array<string,string> $errors @param list<array<string,mixed>> $branches @param array{brand?:list<string>,colour?:list<string>} $sug
     */
    private static function itemFields(array $old, array $errors, bool $withQty, array $branches = [], bool $owner = false, array $sug = [], int $nextBarcode = 0): string
    {
        $err = static fn (string $k): string => isset($errors[$k]) ? '<span class="error">' . fe($errors[$k]) . '</span>' : '';
        $field = static fn (string $n, string $l, string $a = '', string $cls = '') => '<label' . ($cls !== '' ? ' class="' . $cls . '"' : '') . '>' . fe($l) . '<input name="' . $n . '" value="' . fe((string) ($old[$n] ?? '')) . '" ' . $a . '>' . $err($n) . '</label>';
        $list = static function (string $id, array $vals): string {
            $o = '';
            foreach ($vals as $x) {
                $o .= '<option value="' . fe((string) $x) . '">';
            }
            return '<datalist id="' . $id . '">' . $o . '</datalist>';
        };
        $colours = array_values(array_unique(array_merge(['BLACK', 'WHITE', 'BLUE', 'RED', 'GOLD', 'SILVER', 'GREEN', 'PURPLE', 'PINK', 'GREY'], $sug['colour'] ?? [])));
        $brands = array_values(array_unique(array_merge(['APPLE', 'SAMSUNG', 'OPPO', 'VIVO', 'XIAOMI', 'REALME', 'HUAWEI', 'HONOR', 'INFINIX', 'NOKIA', 'ACER', 'ASUS', 'LENOVO', 'GENERAL'], $sug['brand'] ?? [])));
        $yn = ['0' => 'Tidak', '1' => 'Ya'];
        $html = '<div class="fm-item-grid">'
            . $field('name', 'Nama item (Item Description)', 'required maxlength="120" data-fm-sku-name', 'fm-span4')
            . $field('colour', 'Warna', 'maxlength="30" list="fm-colours" placeholder="cth. BLACK"')
            . $field('brand', 'Brand', 'maxlength="40" list="fm-brands" placeholder="cth. SAMSUNG" data-fm-sku-brand')
            . '<label class="fm-span2">Kategori' . self::select('category', FmParts::CATEGORIES, (string) ($old['category'] ?? 'part')) . $err('category') . '</label>'
            . $field('cost', 'Kos (RM/unit)', 'inputmode="decimal" data-fm-cost')
            . '<label>Margin (%)<input value="" readonly tabindex="-1" data-fm-margin placeholder="-"></label>'
            . $field('price', 'Harga jual (RM/unit)', 'inputmode="decimal" data-fm-sell')
            . $field('promo', 'Harga promo (RM)', 'inputmode="decimal" placeholder="0"')
            . ($withQty
                ? $field('barcode', 'Kod item (barcode)', 'maxlength="40"' . ($nextBarcode > 0 ? ' placeholder="Auto: huruf nama + brand + ' . str_pad((string) $nextBarcode, 4, '0', STR_PAD_LEFT) . '" data-fm-code="' . $nextBarcode . '"' : ''), 'fm-span2') . $err('sku')
                : '<label class="fm-span2">Kod item<input readonly value="' . fe((string) ($old['sku'] ?? '')) . '"><span class="muted small">Kod dikekalkan untuk semua rekod dan cawangan.</span></label>')
            . ($withQty ? '<label>Status' . self::select('active', ['1' => 'Aktif', '0' => 'Tak aktif'], (string) ($old['active'] ?? '1')) . '</label>' : '')
            . '<label>Pointshop' . self::select('pointshop', $yn, (string) ($old['pointshop'] ?? '0'), 'data-fm-pointshop') . '</label>'
            . $field('point', 'Point (wajib bila Pointshop Ya)', 'type="number" min="1" max="100000" placeholder="cth. 5" data-fm-point', 'fm-point')
            . '<label>Waranti (12 bulan)' . self::select('warranty', ['0' => 'Tidak', '12' => 'Ya, 12 bulan'], (string) ($old['warranty'] ?? '0')) . '</label>';
        $html .= '</div>';
        if ($withQty) {
            // Stok awal ikut cawangan dibuang buat masa ini (permintaan owner 2026-12-10). Owner: item dicipta di semua cawangan dengan stok 0;
            // stok ditambah kemudian melalui "Stok masuk". Admin/staf cawangan: stok awal cawangan sendiri.
            $html .= $owner ? '<input type="hidden" name="all_branches" value="1"><p class="muted small">Item akan wujud di semua cawangan dengan stok 0. Tambah stok melalui "Stok masuk" di halaman item.</p>'
                : '<div class="fm-item-grid">' . $field('qty', 'Stok awal (cawangan anda)', 'type="number" min="0" max="100000" placeholder="0"') . '</div>';
        }
        return $html . '<label>Gambar' . (!$withQty ? ' (baru, ganti gambar lama)' : '') . '<input type="file" name="image" accept="image/jpeg,image/png,image/webp">' . $err('image') . '<span class="muted small">JPG, PNG atau WEBP, maks 2 MB.</span></label>'
            . $list('fm-colours', $colours) . $list('fm-brands', $brands);
    }

    /** @param array{brand?:list<string>,colour?:list<string>} $sug */
    public static function newItem(string $csrf, bool $owner, array $branches, array $old = [], array $errors = [], array $sug = [], int $nextBarcode = 0): string
    {
        $html = '<div class="row"><h2>Item baru</h2><a class="fm-back" href="inventory.php">&larr; Stok</a></div><form method="post" action="inventory.php" enctype="multipart/form-data" class="panel fm-card fm-item-form">' . self::act('create', 0) . self::hidden($csrf);
        foreach (['branch_id', 'qty'] as $k) {
            if (isset($errors[$k]) && ($owner || $k !== 'qty')) {
                $html .= '<p class="error" role="alert">' . fe($errors[$k]) . '</p>';
            }
        }
        return $html . self::itemFields($old, $errors, true, $branches, $owner, $sug, $nextBarcode) . '<button type="submit" class="fm-big-btn">Simpan item</button></form>';
    }

    /**
     * V2.19.14 halaman item baru: kad ringkasan (gambar, kod, harga, margin, stok) + tab Stok / Ubah item / Sejarah.
     * Tanpa JS semua tab dipapar bertingkat. #fm-ubah dan #fm-stok-masuk buka tab yang betul (fm.js).
     * @param list<array<string,mixed>> $branchStock
     */
    public static function item(array $user, array $r, array $moves, string $csrf, string $error = '', array $errors = [], array $old = [], array $branchStock = []): string
    {
        $manage = fm_can($user, 'parts.manage');
        $id = (int) $r['id'];
        $pct = self::marginPct((int) $r['cost_sen'], (int) $r['price_sen']);
        $meta = array_filter([(string) $r['sku'], (string) (FmParts::CATEGORIES[$r['category']] ?? $r['category']), (string) ($r['brand'] ?? ''), (string) ($r['colour'] ?? '')], static fn ($x) => $x !== '');
        $kpi = static fn (string $label, string $value, string $cls = ''): string => '<div class="fm-kpi"><span class="muted small">' . fe($label) . '</span><strong' . ($cls !== '' ? ' class="' . $cls . '"' : '') . '>' . $value . '</strong></div>';
        $total = 0;
        foreach ($branchStock as $b) {
            $total += max(0, (int) $b['available']);
        }
        $html = '<p><a class="fm-back" href="inventory.php">&larr; Stok</a></p>'
            . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
            . '<section class="panel fm-card fm-item-hero">'
            . '<div class="fm-item-pic">' . (!empty($r['image']) ? '<img src="inventory.php?img=' . $id . '" alt="Gambar ' . fe($r['name']) . '">' : '<span class="muted small">Tiada gambar</span>') . '</div>'
             . '<div class="fm-item-head"><h2>' . fe($r['name']) . '</h2>' . self::barcodeLink($id) . '<p class="muted">' . fe(implode(' · ', $meta)) . '</p>'
            . '<div class="fm-item-pills">' . ((int) ($r['active'] ?? 1) ? '<span class="fm-pill fm-ok">Aktif</span>' : '<span class="fm-pill fm-bad">Tidak aktif</span>') . self::level($r)
            . '<span class="fm-tech">' . fe($r['branch_name']) . '</span>'
            . ((int) ($r['pointshop'] ?? 0) ? '<span class="fm-pill fm-ok">Pointshop · ' . (int) ($r['point'] ?? 0) . ' point</span>' : '')
            . ((int) ($r['warranty_months'] ?? 0) ? '<span class="fm-pill fm-ok">Waranti ' . (int) $r['warranty_months'] . ' bulan</span>' : '') . '</div></div>'
            . '<div class="fm-kpis">'
            . $kpi('Harga jual', self::m((int) $r['price_sen']) . ((int) ($r['promo_sen'] ?? 0) > 0 ? '<span class="muted small"> promo ' . self::m((int) $r['promo_sen']) . '</span>' : ''))
            . ($manage ? $kpi('Kos', self::m((int) $r['cost_sen'])) . $kpi('Margin', $pct === null ? '-' : fe(number_format($pct, 1)) . '%', $pct === null || $pct < 50 ? 'fm-margin-neg' : 'fm-margin') : '')
            . $kpi('Tersedia di ' . FmParts::branchCode((string) $r['branch_name']), (string) (int) $r['available'], FmParts::level((int) $r['available']) === 'low' ? 'fm-bad-t' : '')
            . $kpi('Ditempah', (string) (int) $r['reserved']) . $kpi('Rosak', (string) (int) ($r['defect_qty'] ?? 0), (int) ($r['defect_qty'] ?? 0) > 0 ? 'fm-defect' : '')
            . (count($branchStock) > 1 ? $kpi('Semua cawangan', (string) $total) : '')
            . '</div></section>';

        $tabs = ['stok' => 'Stok', 'ubah' => 'Ubah item', 'sejarah' => 'Sejarah'];
        if (!$manage) {
            unset($tabs['ubah']);
        }
        $start = $errors ? 'ubah' : 'stok';
        $html .= '<nav class="fm-tabbar" data-fm-tabs>';
        foreach ($tabs as $k => $label) {
            $html .= '<a href="#fm-tab-' . $k . '" data-fm-tab="' . $k . '"' . ($k === $start ? ' class="is-on"' : '') . '>' . fe($label) . ($k === 'sejarah' ? ' <span class="muted small">' . count($moves) . '</span>' : '') . '</a>';
        }
        $html .= '</nav>';

        // Tab Stok: jadual cawangan + tindakan stok cawangan ini.
        $html .= '<div class="fm-tabpanel" id="fm-tab-stok" data-fm-panel="stok"' . ($start !== 'stok' ? ' data-fm-hide' : '') . '><div class="fm-item-cols">';
        if ($branchStock) {
            $html .= '<section class="panel fm-card"><div class="fm-section-head"><h3>Stok setiap cawangan</h3><span class="muted small">Klik cawangan untuk urus stok di sana</span></div>'
                . '<div class="fm-table-wrap"><table class="fm-list fm-matrix fm-branch-list"><thead><tr><th>Cawangan</th><th>Tersedia</th><th>Ditempah</th><th>Rosak</th></tr></thead><tbody>';
            foreach ($branchStock as $b) {
                $a = (int) $b['available'];
                $cls = ['zero' => 'zero', 'low' => 'low', 'ok' => ''][FmParts::level($a)];
                $cur = (int) $b['id'] === $id;
                $html .= '<tr' . ($cur ? ' class="fm-cur"' : '') . '><td><a href="inventory.php?id=' . (int) $b['id'] . '"><strong>' . fe(FmParts::branchCode((string) $b['branch_name'])) . '</strong> <span class="muted small">' . fe((string) $b['branch_name']) . '</span></a>' . ($cur ? ' <span class="fm-pill fm-tech">dipilih</span>' : '') . '</td>'
                    . '<td class="fm-cell ' . $cls . '"><a href="inventory.php?id=' . (int) $b['id'] . '">' . $a . '</a></td><td class="fm-num">' . (int) $b['reserved'] . '</td>'
                    . '<td class="fm-num' . ((int) $b['defect_qty'] > 0 ? ' fm-defect' : '') . '">' . (int) $b['defect_qty'] . '</td></tr>';
            }
            $html .= '</tbody></table></div></section>';
        }
        if ($manage) {
            $html .= '<div class="fm-item-acts">'
                . '<section class="panel fm-card" id="fm-stok-masuk"><div class="fm-section-head"><h3>Stok masuk</h3><span class="muted small">' . fe($r['branch_name']) . '</span></div><form method="post" action="inventory.php">' . self::act('stock_in', $id) . self::hidden($csrf)
                . '<div class="fm-2"><label>Kuantiti<input name="qty" type="number" min="1" max="100000" required></label><label>No. invois<input name="invoice" maxlength="40"></label></div>'
                . '<label>Pembekal<input name="supplier" maxlength="80"></label><button type="submit">Tambah stok</button></form></section>'
                . '<section class="panel fm-card"><div class="fm-section-head"><h3>Pelarasan</h3><span class="muted small">Hilang, kiraan</span></div><form method="post" action="inventory.php">' . self::act('adjust', $id) . self::hidden($csrf)
                . '<div class="fm-2"><label>Tambah / tolak<input name="change" type="number" min="-100000" max="100000" required placeholder="cth. -1"></label><label>Sebab<input name="note" maxlength="200" required></label></div>'
                . '<button type="submit" class="ghost">Laraskan</button></form></section>'
                . '<section class="panel fm-card fm-defect-card"><p class="muted small fm-defect-now">Rosak sekarang: <strong>' . (int) ($r['defect_qty'] ?? 0) . '</strong> unit</p>'
                . self::defectForm(self::hidden($csrf) . '<input type="hidden" name="id" value="' . $id . '">') . '</section></div>';
        }
        $html .= '</div></div>';

        // Tab Ubah item: borang berkumpulan dalam kad kecil.
        if ($manage) {
            $v = $errors ? $old + ['sku' => $r['sku']] : ['name' => $r['name'], 'sku' => $r['sku'], 'category' => $r['category'], 'barcode' => $r['barcode'],
                'cost' => number_format((int) $r['cost_sen'] / 100, 2, '.', ''), 'price' => number_format((int) $r['price_sen'] / 100, 2, '.', ''),
                'brand' => $r['brand'] ?? '', 'colour' => $r['colour'] ?? '', 'point' => (string) ($r['point'] ?? 0), 'pointshop' => (string) ($r['pointshop'] ?? 0),
                'warranty' => (string) ($r['warranty_months'] ?? 0), 'promo' => (int) ($r['promo_sen'] ?? 0) > 0 ? number_format((int) $r['promo_sen'] / 100, 2, '.', '') : '', 'active' => (string) $r['active']];
            $html .= '<div class="fm-tabpanel" id="fm-tab-ubah" data-fm-panel="ubah"' . ($start !== 'ubah' ? ' data-fm-hide' : '') . '><span id="fm-ubah"></span>'
                // Susun atur sama seperti halaman Item baru (permintaan owner 2026-12-13).
                . '<form method="post" action="inventory.php" enctype="multipart/form-data" class="panel fm-card fm-item-form">' . self::act('update', $id) . self::hidden($csrf)
                . '<p class="muted small">Perubahan berkuat kuasa untuk semua cawangan.</p>'
                . self::itemFields($v, $errors, false)
                . '<div class="fm-item-grid"><label class="fm-span2">Status' . self::select('active', ['1' => 'Aktif', '0' => 'Tak aktif (sembunyi dari senarai)'], (string) ($v['active'] ?? '1')) . (isset($errors['active']) ? '<span class="error">' . fe($errors['active']) . '</span>' : '') . '</label></div>'
                . '<button type="submit" class="fm-big-btn">Simpan perubahan</button></form></div>';
        }

        // Tab Sejarah.
        $types = FmParts::REASONS;
        $html .= '<div class="fm-tabpanel" id="fm-tab-sejarah" data-fm-panel="sejarah" data-fm-hide><section class="panel fm-card"><div class="fm-section-head"><h3>Sejarah pergerakan</h3><span class="muted small">' . fe($r['branch_name']) . ' · 50 terkini</span></div>';
        if ($moves) {
            $html .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Tarikh</th><th>Jenis</th><th>Kuantiti</th><th>Nota</th><th>Oleh</th></tr></thead><tbody>';
            foreach ($moves as $mv) {
                $q = (int) $mv['qty_change'];
                $html .= '<tr><td>' . fe(substr((string) $mv['created_at'], 0, 16)) . '</td><td>' . fe($types[$mv['reason']] ?? $mv['reason']) . '</td>'
                    . '<td class="' . ($q < 0 ? 'fm-bad-t' : 'fm-ok-t') . '"><strong>' . ($q > 0 ? '+' : '') . $q . '</strong></td>'
                    . '<td>' . ($mv['ticket_no'] !== null ? '<a href="repair.php?id=' . (int) $mv['repair_id'] . '">' . fe($mv['ticket_no']) . '</a> ' : '') . fe($mv['note'] ?? '') . '</td><td>' . fe($mv['username']) . '</td></tr>';
            }
            $html .= '</tbody></table></div>';
        } else {
            $html .= '<p class="muted small">Tiada pergerakan.</p>';
        }
        return $html . '</section></div>';
    }

    public static function transfers(array $user, array $rows, ?string $status): string
    {
        $html = '<div class="row"><h2>Pindah stok</h2>' . (fm_can($user, 'transfer.request') ? '<a class="btn" href="inventory.php?view=transfer_new">+ Minta stok</a>' : '') . '</div>'
            . '<nav class="fm-filter"><a href="inventory.php?view=transfers"' . ($status === null ? ' class="is-on"' : '') . '>Semua</a>';
        foreach (FmTransfers::STATUSES as $k => $label) {
            $html .= '<a href="inventory.php?view=transfers&amp;status=' . fe($k) . '"' . ($status === $k ? ' class="is-on"' : '') . '>' . fe($label) . '</a>';
        }
        $html .= '</nav>';
        if (!$rows) {
            return $html . '<p class="muted">Tiada pindahan.</p>';
        }
        $html .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>No.</th><th>Dari</th><th>Ke</th><th>Item</th><th>Diminta oleh</th><th>Status</th><th></th></tr></thead><tbody>';
        foreach ($rows as $t) {
            $acts = FmTransfers::actions($user, $t);
            $todo = in_array('ship', $acts, true) ? 'Perlu dihantar' : (in_array('receive', $acts, true) ? 'Perlu disahkan' : '');
            $html .= '<tr><td><a class="fm-tno" href="inventory.php?transfer=' . (int) $t['id'] . '">' . fe($t['transfer_no']) . '</a><span class="muted small">' . fe(substr((string) $t['requested_at'], 0, 16)) . '</span></td>'
                . '<td>' . fe($t['from_name']) . '</td><td>' . fe($t['to_name']) . '</td><td>' . (int) $t['line_count'] . ' item · ' . (int) $t['units'] . ' unit</td>'
                . '<td>' . fe($t['requested_name']) . '</td><td>' . self::tstatus((string) $t['status']) . ((int) $t['diff_lines'] > 0 ? ' <span class="fm-pill fm-bad">Beza</span>' : '') . '</td>'
                . '<td>' . ($todo !== '' ? '<a class="btn" href="inventory.php?transfer=' . (int) $t['id'] . '">' . fe($todo) . '</a>' : '') . '</td></tr>';
        }
        return $html . '</tbody></table></div>';
    }

    /** Langkah 1: pilih cawangan; langkah 2: pilih item & kuantiti. */
    public static function transferNew(array $user, string $csrf, array $branches, int $from, int $to, array $items, string $error = ''): string
    {
        $owner = FmRepair::isAdmin($user);
        $own = (int) ($user['branch_id'] ?? 0);
        $b = ['' => 'Pilih cawangan'];
        foreach ($branches as $br) {
            if ($owner || (int) $br['id'] !== $own) {
                $b[(string) $br['id']] = (string) $br['name'];
            }
        }
        $html = '<div class="row"><h2>Minta stok</h2><a class="fm-back" href="inventory.php?view=transfers">&larr; Pindah stok</a></div>'
            . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
            . '<form method="get" action="inventory.php" class="panel fm-card inline"><input type="hidden" name="view" value="transfer_new">'
            . '<label class="grow">Minta dari cawangan' . self::select('from', $b, $from > 0 ? (string) $from : '') . '</label>';
        if ($owner) {
            $html .= '<label class="grow">Hantar ke cawangan' . self::select('to', $b, $to > 0 ? (string) $to : '') . '</label>';
        } else {
            $name = '';
            foreach ($branches as $br) {
                $name = (int) $br['id'] === $own ? (string) $br['name'] : $name;
            }
            $html .= '<label class="grow">Hantar ke<input value="' . fe($name) . '" disabled></label>';
        }
        $html .= '<button type="submit" class="ghost">Tunjuk item</button></form>';
        if ($from <= 0 || ($owner && $to <= 0)) {
            return $html;
        }
        if (!$items) {
            return $html . '<p class="muted">Tiada item aktif di cawangan itu.</p>';
        }
        $html .= '<form method="post" action="inventory.php" class="panel fm-card">' . self::act('request', 0) . self::hidden($csrf)
            . '<input type="hidden" name="from" value="' . $from . '"><input type="hidden" name="to" value="' . $to . '">'
            . '<table class="fm-list"><thead><tr><th>Item</th><th>Tersedia di pengirim</th><th>Kuantiti diminta</th></tr></thead><tbody>';
        foreach ($items as $it) {
            $html .= '<tr><td><strong>' . fe($it['name']) . '</strong><span class="muted small">' . fe($it['sku']) . '</span></td><td>' . (int) $it['available'] . '</td>'
                . '<td><input class="fm-qty" type="number" min="0" max="100000" name="q[' . (int) $it['id'] . ']" placeholder="0" aria-label="Kuantiti ' . fe($it['name']) . '"></td></tr>';
        }
        return $html . '</tbody></table><label>Nota (pilihan)<input name="note" maxlength="255"></label><button type="submit" class="fm-big-btn">Hantar permintaan</button></form>';
    }

    public static function transfer(array $user, array $t, array $items, string $csrf, string $error = ''): string
    {
        $id = (int) $t['id'];
        $acts = FmTransfers::actions($user, $t);
        $html = '<p><a class="fm-back" href="inventory.php?view=transfers">&larr; Pindah stok</a></p><div class="fm-thead"><h2>' . fe($t['transfer_no']) . '</h2>' . self::tstatus((string) $t['status'])
            . '<span class="fm-tech">' . fe($t['from_name']) . ' → ' . fe($t['to_name']) . '</span></div>'
            . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '');
        $steps = [['Diminta', $t['requested_name'], $t['requested_at']], ['Dihantar', $t['shipped_name'], $t['shipped_at']], ['Diterima', $t['received_name'], $t['received_at']]];
        $html .= '<ol class="fm-steps">';
        foreach ($steps as [$label, $who, $when]) {
            $html .= '<li class="' . ($when !== null ? 'done' : '') . '"><strong>' . fe($label) . '</strong><span class="muted small">' . ($when !== null ? fe($who . ' · ' . substr((string) $when, 0, 16)) : 'Belum') . '</span></li>';
        }
        $html .= '</ol>' . ($t['note'] !== null ? '<p class="muted">Nota permintaan: ' . fe($t['note']) . '</p>' : '')
            . ($t['closed_note'] !== null ? '<p class="fm-notice">' . fe(($t['status'] === 'received' ? 'Nota penerimaan: ' : 'Sebab: ') . $t['closed_note']) . '</p>' : '');
        $ship = in_array('ship', $acts, true);
        $recv = in_array('receive', $acts, true);
        $html .= ($ship || $recv) ? '<form method="post" action="inventory.php" class="panel fm-card">' . self::act($ship ? 'ship' : 'receive', $id) . self::hidden($csrf) : '<section class="panel fm-card">';
        $html .= '<table class="fm-list"><thead><tr><th>Item</th><th>Diminta</th><th>Dihantar</th><th>Diterima</th>' . ($ship ? '<th>Tersedia</th>' : '') . '</tr></thead><tbody>';
        foreach ($items as $it) {
            $iid = (int) $it['id'];
            $sent = $it['qty_shipped'];
            $got = $it['qty_received'];
            $diff = $got !== null && (int) $got !== (int) $sent;
            $html .= '<tr><td><strong>' . fe($it['name']) . '</strong><span class="muted small">' . fe($it['sku']) . '</span></td><td>' . (int) $it['qty_requested'] . '</td>'
                . '<td>' . ($ship ? '<input class="fm-qty" type="number" min="0" max="' . (int) $it['qty_requested'] . '" name="q[' . $iid . ']" value="' . min((int) $it['qty_requested'], max(0, (int) $it['available'])) . '">' : ($sent === null ? '-' : (int) $sent)) . '</td>'
                . '<td>' . ($recv ? '<input class="fm-qty" type="number" min="0" max="' . (int) $sent . '" name="q[' . $iid . ']" value="' . (int) $sent . '">' : ($got === null ? '-' : (int) $got . ($diff ? ' <span class="fm-pill fm-bad">Beza ' . ((int) $got - (int) $sent) . '</span>' : ''))) . '</td>'
                . ($ship ? '<td>' . (int) $it['available'] . '</td>' : '') . '</tr>';
        }
        $html .= '</tbody></table>';
        if ($ship) {
            $html .= '<p class="muted small">Stok ditolak dari ' . fe($t['from_name']) . ' bila anda tekan Hantar. Kuantiti 0 = tidak dihantar.</p><button type="submit" class="fm-big-btn">Hantar stok</button></form>';
        } elseif ($recv) {
            $html .= '<label>Nota (wajib jika kuantiti berbeza)<input name="note" maxlength="255"></label><button type="submit" class="fm-big-btn">Sahkan terima</button></form>';
        } else {
            $html .= '</section>';
        }
        foreach (['reject' => ['rejected', 'Tolak permintaan'], 'cancel' => ['cancelled', 'Batal permintaan']] as $a => [$to, $label]) {
            if (in_array($a, $acts, true)) {
                $html .= '<details><summary>' . fe($label) . '</summary><form method="post" action="inventory.php" class="inline">' . self::act('close', $id) . self::hidden($csrf)
                    . '<input type="hidden" name="to" value="' . $to . '"><label class="grow">Sebab<input name="note" maxlength="255" required></label><button type="submit" class="ghost">' . fe($label) . '</button></form></details>';
            }
        }
        return $html;
    }
}
