<?php
declare(strict_types=1);
require_once __DIR__ . '/inventory.php';
require_once __DIR__ . '/repair-pages.php';

/** HTML Inventori (V2.08). Semua output di-escape. */
final class FmInventoryPages
{
    private static function m(int $sen): string { return fe(FmRepair::formatMoney($sen)); }
    private static function hidden(string $csrf): string { return '<input type="hidden" name="csrf" value="' . fe($csrf) . '">'; }
    private static function act(string $do, int $id): string { return '<input type="hidden" name="do" value="' . e($do) . '"><input type="hidden" name="id" value="' . $id . '">'; }

    private static function level(array $r): string
    {
        $a = (int) $r['available'];
        return $a <= 0 ? '<span class="fm-pill fm-bad">Habis</span>' : ($a <= (int) $r['min_qty'] ? '<span class="fm-pill fm-warn">Rendah</span>' : '<span class="fm-pill fm-ok">OK</span>');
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
            . '<a class="fm-mini" href="inventory.php?low=1"><span><span class="muted small">Stok rendah</span><strong class="fm-warn-t">' . (int) $stats['low'] . '</strong></span></a>'
            . '<a class="fm-mini" href="inventory.php?low=1"><span><span class="muted small">Habis</span><strong class="fm-bad-t">' . (int) $stats['out'] . '</strong></span></a>'
            . '</div>';
        $html .= '<form class="filters" method="get" action="inventory.php"><input name="q" placeholder="Cari nama, SKU atau imbas barcode" maxlength="60" value="' . fe($f['q'] ?? '') . '">'
            . self::select('category', ['' => 'Semua kategori'] + FmParts::CATEGORIES, (string) ($f['category'] ?? ''));
        if ($owner) {
            $b = ['' => 'Semua cawangan'];
            foreach ($branches as $br) {
                $b[(string) $br['id']] = (string) $br['name'];
            }
            $html .= self::select('branch', $b, (string) ($f['branch'] ?? ''));
        }
        $html .= '<label class="fm-chip"><input type="checkbox" name="low" value="1"' . (!empty($f['low']) ? ' checked' : '') . '> Stok rendah sahaja</label><button type="submit">Tapis</button></form>';
        if (!$rows) {
            return $html . '<p class="muted">Tiada item.</p>';
        }
        $html .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Item</th><th>Kategori</th>' . ($owner ? '<th>Cawangan</th>' : '') . '<th>Harga</th><th>Tersedia</th><th>Ditempah</th><th>Min</th><th>Status</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $html .= '<tr><td><a href="inventory.php?id=' . (int) $r['id'] . '"><strong>' . fe($r['name']) . '</strong></a><span class="muted small">' . fe($r['sku']) . ($r['barcode'] !== null ? ' · ' . fe($r['barcode']) : '') . '</span></td>'
                . '<td>' . fe(FmParts::CATEGORIES[$r['category']] ?? $r['category']) . '</td>'
                . ($owner ? '<td>' . fe($r['branch_name']) . '</td>' : '')
                . '<td>' . self::m((int) $r['price_sen']) . '</td>'
                . '<td><strong>' . (int) $r['available'] . '</strong></td>'
                . '<td>' . ((int) $r['reserved'] > 0 ? (int) $r['reserved'] : '<span class="muted">-</span>') . '</td>'
                . '<td>' . (int) $r['min_qty'] . '</td><td>' . self::level($r) . '</td></tr>';
        }
        return $html . '</tbody></table></div>';
    }

    /** @param array{branches:list<array<string,mixed>>,rows:list<array<string,mixed>>} $mx */
    public static function matrix(array $mx, array $f): string
    {
        $html = '<div class="row"><h2>Matriks stok cawangan</h2></div><p class="muted small">Kuantiti tersedia (tolak tempahan repair). Kuning = bawah stok minimum, merah = habis, "–" = tiada item di cawangan itu.</p>'
            . '<form class="filters" method="get" action="inventory.php"><input type="hidden" name="view" value="matrix"><input name="q" placeholder="Cari nama atau SKU" maxlength="60" value="' . fe($f['q'] ?? '') . '">'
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
                $cls = $c['available'] <= 0 ? 'out' : ($c['available'] <= $c['min'] ? 'low' : '');
                $html .= '<td class="fm-cell ' . $cls . '"><a href="inventory.php?id=' . $c['id'] . '">' . $c['available'] . '</a></td>';
            }
            $html .= '<td class="fm-cell"><strong>' . (int) $r['total'] . '</strong></td></tr>';
        }
        return $html . '</tbody></table></div>';
    }

    /** @param array<string,mixed> $old @param array<string,string> $errors */
    private static function itemFields(array $old, array $errors, bool $withQty): string
    {
        $err = static fn (string $k): string => isset($errors[$k]) ? '<span class="error">' . fe($errors[$k]) . '</span>' : '';
        $field = static fn (string $n, string $l, string $a = '') => '<label>' . fe($l) . '<input name="' . $n . '" value="' . fe($old[$n] ?? '') . '" ' . $a . '>' . $err($n) . '</label>';
        return '<div class="fm-2">' . $field('name', 'Nama item', 'required maxlength="120"')
            . '<label>Kategori' . self::select('category', FmParts::CATEGORIES, (string) ($old['category'] ?? 'part')) . $err('category') . '</label>'
            . $field('barcode', 'Barcode (pilihan)', 'maxlength="40"') . $field('min_qty', 'Stok minimum', 'type="number" min="0" max="10000" placeholder="2"')
            . $field('cost', 'Kos (RM)', 'inputmode="decimal"') . $field('price', 'Harga jual (RM)', 'inputmode="decimal"')
            . ($withQty ? $field('qty', 'Stok awal', 'type="number" min="0" max="100000"') : '') . '</div>';
    }

    public static function newItem(string $csrf, bool $owner, array $branches, array $old = [], array $errors = []): string
    {
        $html = '<div class="row"><h2>Item baru</h2><a href="inventory.php">&larr; Stok</a></div><form method="post" action="inventory.php" class="panel fm-card fm-narrow">' . self::act('create', 0) . self::hidden($csrf);
        $b = [];
        foreach ($branches as $br) {
            $b[(string) $br['id']] = (string) $br['name'];
        }
        if ($owner) {
            $html .= '<label>Cawangan' . self::select('branch_id', $b, (string) ($old['branch_id'] ?? '')) . (isset($errors['branch_id']) ? '<span class="error">' . fe($errors['branch_id']) . '</span>' : '') . '</label>';
        }
        $html .= '<label>SKU<input name="sku" required maxlength="40" value="' . fe($old['sku'] ?? '') . '" placeholder="cth. LCD-A54">' . (isset($errors['sku']) ? '<span class="error">' . fe($errors['sku']) . '</span>' : '') . '<span class="muted small">Guna SKU sama di semua cawangan supaya stok boleh dipindah dan dibanding.</span></label>';
        return $html . self::itemFields($old, $errors, true) . '<button type="submit" class="fm-big-btn">Simpan item</button></form>';
    }

    public static function item(array $user, array $r, array $moves, string $csrf, string $error = '', array $errors = [], array $old = []): string
    {
        $manage = fm_can($user, 'parts.manage');
        $id = (int) $r['id'];
        $html = '<p><a href="inventory.php">&larr; Stok</a></p><div class="fm-thead"><h2>' . fe($r['name']) . '</h2>' . self::level($r) . '<span class="fm-tech">' . fe($r['branch_name']) . '</span></div>'
            . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
            . '<div class="fm-ticket"><div class="fm-tmain"><section class="panel fm-card"><div class="fm-section-head"><h3>Butiran</h3></div><dl>'
            . '<dt>SKU</dt><dd>' . fe($r['sku']) . '</dd><dt>Barcode</dt><dd>' . fe($r['barcode'] ?? '-') . '</dd>'
            . '<dt>Kategori</dt><dd>' . fe(FmParts::CATEGORIES[$r['category']] ?? $r['category']) . '</dd>'
            . '<dt>Harga jual</dt><dd>' . self::m((int) $r['price_sen']) . '</dd>' . ($manage ? '<dt>Kos</dt><dd>' . self::m((int) $r['cost_sen']) . '</dd>' : '')
            . '<dt>Stok</dt><dd><strong>' . (int) $r['qty'] . '</strong> <span class="muted small">(' . (int) $r['reserved'] . ' ditempah repair · ' . (int) $r['available'] . ' tersedia · min ' . (int) $r['min_qty'] . ')</span></dd></dl></section>';
        $types = FmParts::REASONS;
        $html .= '<section class="panel fm-card"><div class="fm-section-head"><h3>Sejarah pergerakan</h3></div>';
        if ($moves) {
            $html .= '<table class="fm-list"><thead><tr><th>Tarikh</th><th>Jenis</th><th>Kuantiti</th><th>Nota</th><th>Oleh</th></tr></thead><tbody>';
            foreach ($moves as $mv) {
                $q = (int) $mv['qty_change'];
                $html .= '<tr><td>' . fe(substr((string) $mv['created_at'], 0, 16)) . '</td><td>' . fe($types[$mv['reason']] ?? $mv['reason']) . '</td>'
                    . '<td class="' . ($q < 0 ? 'fm-bad-t' : 'fm-ok-t') . '"><strong>' . ($q > 0 ? '+' : '') . $q . '</strong></td>'
                    . '<td>' . ($mv['ticket_no'] !== null ? '<a href="repair.php?id=' . (int) $mv['repair_id'] . '">' . fe($mv['ticket_no']) . '</a> ' : '') . fe($mv['note'] ?? '') . '</td><td>' . fe($mv['username']) . '</td></tr>';
            }
            $html .= '</tbody></table>';
        } else {
            $html .= '<p class="muted small">Tiada pergerakan.</p>';
        }
        $html .= '</section></div><div class="fm-tside">';
        if ($manage) {
            $html .= '<section class="panel fm-card"><div class="fm-section-head"><h3>Stok masuk</h3></div><form method="post" action="inventory.php">' . self::act('stock_in', $id) . self::hidden($csrf)
                . '<div class="fm-2"><label>Kuantiti<input name="qty" type="number" min="1" max="100000" required></label><label>No. invois<input name="invoice" maxlength="40"></label></div>'
                . '<label>Pembekal<input name="supplier" maxlength="80"></label><button type="submit">Tambah stok</button></form></section>'
                . '<section class="panel fm-card"><div class="fm-section-head"><h3>Pelarasan</h3><span class="muted small">Rosak, hilang, kiraan</span></div><form method="post" action="inventory.php">' . self::act('adjust', $id) . self::hidden($csrf)
                . '<div class="fm-2"><label>Tambah / tolak<input name="change" type="number" min="-100000" max="100000" required placeholder="cth. -1"></label><label>Sebab<input name="note" maxlength="200" required></label></div>'
                . '<button type="submit" class="ghost">Laraskan</button></form></section>'
                . '<section class="panel fm-card"><div class="fm-section-head"><h3>Ubah item</h3></div><form method="post" action="inventory.php">' . self::act('update', $id) . self::hidden($csrf)
                . self::itemFields($errors ? $old : ['name' => $r['name'], 'category' => $r['category'], 'barcode' => $r['barcode'], 'min_qty' => $r['min_qty'],
                    'cost' => number_format((int) $r['cost_sen'] / 100, 2, '.', ''), 'price' => number_format((int) $r['price_sen'] / 100, 2, '.', '')], $errors, false)
                . '<label>Aktif' . self::select('active', ['1' => 'Ya', '0' => 'Tidak (sembunyi dari senarai)'], (string) $r['active']) . (isset($errors['active']) ? '<span class="error">' . fe($errors['active']) . '</span>' : '') . '</label>'
                . '<button type="submit" class="ghost">Simpan</button></form></section>';
        }
        return $html . '</div></div>';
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
        $html = '<div class="row"><h2>Minta stok</h2><a href="inventory.php?view=transfers">&larr; Pindah stok</a></div>'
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
        $html = '<p><a href="inventory.php?view=transfers">&larr; Pindah stok</a></p><div class="fm-thead"><h2>' . fe($t['transfer_no']) . '</h2>' . self::tstatus((string) $t['status'])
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

    private static function cstatus(string $s): string
    {
        $cls = ['open' => 'fm-tech', 'submitted' => 'fm-warn', 'approved' => 'fm-ok', 'cancelled' => 'fm-bad'][$s] ?? '';
        return '<span class="fm-pill ' . $cls . '">' . fe(FmStockCounts::STATUSES[$s] ?? $s) . '</span>';
    }

    private static function diff(int $d): string
    {
        return $d === 0 ? '<span class="muted">0</span>' : '<span class="fm-pill ' . ($d < 0 ? 'fm-bad' : 'fm-warn') . '">' . ($d > 0 ? '+' : '') . $d . '</span>';
    }

    /** Senarai kiraan stok + borang mula kiraan. */
    public static function counts(array $user, array $rows, ?string $status, string $csrf, array $branches, string $error = ''): string
    {
        $owner = FmRepair::isAdmin($user);
        $html = '<div class="row"><h2>Kiraan stok</h2></div>' . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '');
        if (fm_can($user, 'count.do')) {
            $html .= '<form method="post" action="inventory.php" class="panel fm-card inline">' . self::act('count_start', 0) . self::hidden($csrf);
            if ($owner) {
                $b = ['' => 'Pilih cawangan'];
                foreach ($branches as $br) {
                    $b[(string) $br['id']] = (string) $br['name'];
                }
                $html .= '<label class="grow">Cawangan' . self::select('branch', $b, '', 'required') . '</label>';
            }
            $html .= '<label class="grow">Kategori' . self::select('category', ['' => 'Semua item'] + FmParts::CATEGORIES, '') . '</label>'
                . '<label class="grow">Nota (pilihan)<input name="note" maxlength="255" placeholder="cth. Kiraan hujung bulan"></label>'
                . '<button type="submit">Mula kiraan</button></form>'
                . '<p class="muted small">Kiraan "buta": staf masukkan kuantiti sebenar di rak tanpa nampak stok sistem. Owner semak beza dan luluskan sebelum stok dilaras.</p>';
        }
        $html .= '<nav class="fm-filter"><a href="inventory.php?view=counts"' . ($status === null ? ' class="is-on"' : '') . '>Semua</a>';
        foreach (FmStockCounts::STATUSES as $k => $label) {
            $html .= '<a href="inventory.php?view=counts&amp;status=' . fe($k) . '"' . ($status === $k ? ' class="is-on"' : '') . '>' . fe($label) . '</a>';
        }
        $html .= '</nav>';
        if (!$rows) {
            return $html . '<p class="muted">Tiada kiraan.</p>';
        }
        $html .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>No.</th><th>Cawangan</th><th>Skop</th><th>Kemajuan</th><th>Dimulakan oleh</th><th>Status</th><th></th></tr></thead><tbody>';
        foreach ($rows as $c) {
            $acts = FmStockCounts::actions($user, $c);
            $todo = in_array('approve', $acts, true) ? 'Semak & lulus' : (in_array('save', $acts, true) ? 'Sambung kira' : '');
            $showDiff = FmStockCounts::showSystem($user, $c) && $c['status'] !== 'open';
            $html .= '<tr><td><a class="fm-tno" href="inventory.php?count=' . (int) $c['id'] . '">' . fe($c['count_no']) . '</a><span class="muted small">' . fe(substr((string) $c['created_at'], 0, 16)) . '</span></td>'
                . '<td>' . fe($c['branch_name']) . '</td><td>' . fe($c['category'] === null ? 'Semua item' : (FmParts::CATEGORIES[$c['category']] ?? $c['category'])) . '</td>'
                . '<td>' . (int) $c['counted_lines'] . ' / ' . (int) $c['line_count'] . ' item' . ($showDiff && (int) $c['diff_lines'] > 0 ? ' <span class="fm-pill fm-bad">' . (int) $c['diff_lines'] . ' beza</span>' : '') . '</td>'
                . '<td>' . fe($c['created_name']) . '</td><td>' . self::cstatus((string) $c['status']) . '</td>'
                . '<td>' . ($todo !== '' ? '<a class="btn" href="inventory.php?count=' . (int) $c['id'] . '">' . fe($todo) . '</a>' : '') . '</td></tr>';
        }
        return $html . '</tbody></table></div>';
    }

    public static function count(array $user, array $c, array $items, string $csrf, string $q, string $error = ''): string
    {
        $id = (int) $c['id'];
        $acts = FmStockCounts::actions($user, $c);
        $edit = in_array('save', $acts, true);
        $sys = FmStockCounts::showSystem($user, $c);
        $html = '<p><a href="inventory.php?view=counts">&larr; Kiraan stok</a></p><div class="fm-thead"><h2>' . fe($c['count_no']) . '</h2>' . self::cstatus((string) $c['status'])
            . '<span class="fm-tech">' . fe($c['branch_name']) . ' · ' . fe($c['category'] === null ? 'Semua item' : (FmParts::CATEGORIES[$c['category']] ?? $c['category'])) . '</span></div>'
            . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '');
        $steps = [['Dimulakan', $c['created_name'], $c['created_at']], ['Dihantar', $c['submitted_name'], $c['submitted_at']], ['Diluluskan', $c['approved_name'], $c['approved_at']]];
        $html .= '<ol class="fm-steps">';
        foreach ($steps as [$label, $who, $when]) {
            $html .= '<li class="' . ($when !== null && $c['status'] !== 'open' || $label === 'Dimulakan' ? 'done' : '') . '"><strong>' . fe($label) . '</strong><span class="muted small">' . ($when !== null ? fe($who . ' · ' . substr((string) $when, 0, 16)) : 'Belum') . '</span></li>';
        }
        $html .= '</ol>' . ($c['note'] !== null ? '<p class="muted">Nota: ' . fe($c['note']) . '</p>' : '')
            . ($c['closed_note'] !== null ? '<p class="fm-notice">' . fe(($c['status'] === 'approved' ? 'Nota kelulusan: ' : ($c['status'] === 'open' ? 'Dikembalikan untuk kira semula: ' : 'Sebab: ')) . $c['closed_note']) . '</p>' : '');

        $all = $items;
        $done = count(array_filter($all, static fn ($i) => $i['counted_qty'] !== null));
        if ($sys && $c['status'] !== 'open') {
            [$lines, $minus, $plus, $value] = [0, 0, 0, 0];
            foreach ($all as $i) {
                $d = (int) $i['counted_qty'] - (int) $i['system_qty'];
                if ($i['counted_qty'] === null || $d === 0) {
                    continue;
                }
                $lines++;
                $d < 0 ? $minus -= $d : $plus += $d;
                $value += $d * (int) $i['cost_sen'];
            }
            $html .= '<div class="fm-mini-stats fm-inv-stats">'
                . '<div class="fm-mini"><span><span class="muted small">Item dikira</span><strong>' . count($all) . '</strong></span></div>'
                . '<div class="fm-mini"><span><span class="muted small">Item ada beza</span><strong class="' . ($lines ? 'fm-warn-t' : '') . '">' . $lines . '</strong></span></div>'
                . '<div class="fm-mini"><span><span class="muted small">Unit kurang</span><strong class="fm-bad-t">' . $minus . '</strong></span></div>'
                . '<div class="fm-mini"><span><span class="muted small">Unit lebih</span><strong>' . $plus . '</strong></span></div>'
                . '<div class="fm-mini"><span><span class="muted small">Nilai beza (kos)</span><strong class="' . ($value < 0 ? 'fm-bad-t' : '') . '">' . ($value < 0 ? '-' : '') . self::m(abs($value)) . '</strong></span></div></div>';
        } else {
            $html .= '<p><strong>' . $done . ' / ' . count($all) . '</strong> <span class="muted">item sudah dikira</span></p>';
        }
        if ($edit) {
            $html .= '<form class="filters" method="get" action="inventory.php"><input type="hidden" name="count" value="' . $id . '"><input name="q" placeholder="Cari nama, SKU atau imbas barcode" maxlength="60" value="' . fe($q) . '"><button type="submit" class="ghost">Cari</button>'
                . ($q !== '' ? '<a href="inventory.php?count=' . $id . '">Tunjuk semua</a>' : '') . '</form>';
        }
        $html .= $edit ? '<form method="post" action="inventory.php" class="panel fm-card">' . self::act('count_save', $id) . self::hidden($csrf) . '<input type="hidden" name="q" value="' . fe($q) . '">' : '<section class="panel fm-card">';
        $html .= '<div class="fm-table-wrap"><table class="fm-list fm-count"><thead><tr><th>Item</th>' . ($sys ? '<th>Sistem</th>' : '') . '<th>Dikira</th>' . ($sys ? '<th>Beza</th><th>Nilai beza</th>' : '') . '<th>Dikira oleh</th></tr></thead><tbody>';
        foreach ($items as $i) {
            $counted = $i['counted_qty'];
            $d = $counted === null ? 0 : (int) $counted - (int) $i['system_qty'];
            $moved = (int) $i['current_qty'] - (int) $i['system_qty'];
            $html .= '<tr' . ($sys && $d !== 0 ? ' class="fm-diff"' : '') . '><td><strong>' . fe($i['name']) . '</strong><span class="muted small">' . fe($i['sku']) . ($i['barcode'] !== null ? ' · ' . fe($i['barcode']) : '') . '</span></td>'
                . ($sys ? '<td>' . (int) $i['system_qty'] . ($moved !== 0 && in_array($c['status'], ['open', 'submitted'], true) ? '<span class="muted small">kini ' . (int) $i['current_qty'] . '</span>' : '') . '</td>' : '')
                . '<td>' . ($edit ? '<input class="fm-qty" type="number" min="0" max="100000" name="c[' . (int) $i['id'] . ']" value="' . ($counted === null ? '' : (int) $counted) . '" placeholder="-" aria-label="Kiraan ' . fe($i['name']) . '">'
                    : ($counted === null ? '<span class="muted">-</span>' : '<strong>' . (int) $counted . '</strong>')) . '</td>'
                . ($sys ? '<td>' . ($counted === null ? '-' : self::diff($d)) . '</td><td>' . ($d === 0 ? '<span class="muted">-</span>' : ($d < 0 ? '-' : '+') . self::m(abs($d * (int) $i['cost_sen']))) . '</td>' : '')
                . '<td>' . ($i['counted_name'] !== null ? fe($i['counted_name']) : '<span class="muted">-</span>') . '</td></tr>';
        }
        if (!$items) {
            $html .= '<tr><td colspan="6" class="muted">Tiada item sepadan.</td></tr>';
        }
        $html .= '</tbody></table></div>';
        if ($edit) {
            $html .= '<p class="muted small">Masukkan kuantiti sebenar di rak (termasuk barang yang ditempah repair). Kosong = belum dikira, 0 = tiada langsung. Boleh simpan dan sambung kemudian.</p>'
                . '<div class="fm-btn-row"><button type="submit" class="ghost">Simpan</button><button type="submit" name="then" value="submit">Simpan &amp; hantar untuk kelulusan</button></div></form>';
        } else {
            $html .= '</section>';
        }
        if (in_array('approve', $acts, true)) {
            $html .= '<form method="post" action="inventory.php" class="panel fm-card">' . self::act('count_approve', $id) . self::hidden($csrf)
                . '<p class="muted small">Bila diluluskan, setiap beza ditambah/ditolak pada stok ' . fe($c['branch_name']) . ' dan direkod sebagai pergerakan "Kiraan stok". Jualan atau repair selepas kiraan dimulakan tidak terjejas.</p>'
                . '<label>Nota kelulusan (pilihan)<input name="note" maxlength="255"></label><button type="submit" class="fm-big-btn">Lulus &amp; laras stok</button></form>'
                . '<details><summary>Kembalikan untuk kira semula</summary><form method="post" action="inventory.php" class="inline">' . self::act('count_reopen', $id) . self::hidden($csrf)
                . '<label class="grow">Sebab<input name="note" maxlength="255" required placeholder="cth. Sila kira semula LCD A54"></label><button type="submit" class="ghost">Kembalikan</button></form></details>';
        }
        if (in_array('cancel', $acts, true)) {
            $html .= '<details><summary>Batal kiraan</summary><form method="post" action="inventory.php" class="inline">' . self::act('count_cancel', $id) . self::hidden($csrf)
                . '<label class="grow">Sebab<input name="note" maxlength="255" required></label><button type="submit" class="ghost">Batal kiraan</button></form></details>';
        }
        return $html;
    }
}
