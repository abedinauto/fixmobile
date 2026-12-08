<?php
declare(strict_types=1);

namespace FixMobile;

use FixMobile\Http as H;
use FixMobile\RepairService as R;
use FixMobile\Permissions as P;

/** HTML untuk halaman Repair. Semua output di-escape. */
final class RepairPages
{
    private static function badge(string $status): string
    {
        return '<span class="badge s-' . H::e($status) . '">' . H::e(R::STATUSES[$status] ?? $status) . '</span>';
    }

    /** @param list<array<string,mixed>> $rows */
    public static function list(array $rows, ?string $status, string $search): string
    {
        $opts = '<option value="">Semua status</option>';
        foreach (R::STATUSES as $k => $label) {
            $opts .= '<option value="' . H::e($k) . '"' . ($k === $status ? ' selected' : '') . '>' . H::e($label) . '</option>';
        }
        $html = '<div class="row"><h2>Tiket repair</h2><a class="btn" href="/repairs/new">+ Tiket baru</a></div>'
            . '<form class="filters" method="get" action="/repairs">'
            . '<input name="q" placeholder="Cari tiket, nama, telefon, IMEI" maxlength="60" value="' . H::e($search) . '">'
            . '<select name="status">' . $opts . '</select><button type="submit">Tapis</button></form>';
        if (!$rows) {
            return $html . '<p class="muted">Tiada tiket.</p>';
        }
        $html .= '<table><thead><tr><th>Tiket</th><th>Pelanggan</th><th>Peranti</th><th>Status</th><th>Cawangan</th><th>Tarikh</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $html .= '<tr><td><a href="/repairs/' . (int) $r['id'] . '">' . H::e($r['ticket_no']) . '</a></td>'
                . '<td>' . H::e($r['customer_name']) . '<br><span class="muted">' . H::e($r['customer_phone']) . '</span></td>'
                . '<td>' . H::e($r['device_brand'] . ' ' . $r['device_model']) . '</td>'
                . '<td>' . self::badge((string) $r['status']) . '</td>'
                . '<td>' . H::e($r['branch_name']) . '</td>'
                . '<td>' . H::e(substr((string) $r['created_at'], 0, 16)) . '</td></tr>';
        }
        return $html . '</tbody></table>';
    }

    /**
     * @param list<array{id:int,name:string}> $branches
     * @param array<string,mixed> $old
     * @param array<string,string> $errors
     */
    public static function form(string $csrf, array $branches, bool $isAdmin, array $old = [], array $errors = []): string
    {
        $field = static function (string $name, string $label, string $attrs = '') use ($old, $errors): string {
            $err = isset($errors[$name]) ? '<span class="error">' . H::e($errors[$name]) . '</span>' : '';
            return '<label>' . H::e($label) . '<input name="' . $name . '" value="' . H::e($old[$name] ?? '') . '" ' . $attrs . '>' . $err . '</label>';
        };
        $html = '<h2>Tiket repair baru</h2>';
        if (!$branches) {
            return $html . '<p class="error">Akaun anda tiada cawangan. Hubungi admin.</p>';
        }
        $html .= '<form method="post" action="/repairs" class="grid">'
            . '<input type="hidden" name="csrf" value="' . H::e($csrf) . '">';
        if ($isAdmin) {
            $o = '';
            foreach ($branches as $b) {
                $o .= '<option value="' . (int) $b['id'] . '"' . ((string) ($old['branch_id'] ?? '') === (string) $b['id'] ? ' selected' : '') . '>' . H::e($b['name']) . '</option>';
            }
            $err = isset($errors['branch_id']) ? '<span class="error">' . H::e($errors['branch_id']) . '</span>' : '';
            $html .= '<label>Cawangan<select name="branch_id" required>' . $o . '</select>' . $err . '</label>';
        }
        $issueErr = isset($errors['issue']) ? '<span class="error">' . H::e($errors['issue']) . '</span>' : '';
        return $html
            . $field('customer_name', 'Nama pelanggan', 'required maxlength="100"')
            . $field('customer_phone', 'Telefon', 'required maxlength="20" inputmode="tel"')
            . $field('device_brand', 'Jenama', 'required maxlength="50"')
            . $field('device_model', 'Model', 'required maxlength="80"')
            . $field('serial_imei', 'Serial / IMEI (pilihan)', 'maxlength="40"')
            . '<label class="wide">Masalah<textarea name="issue" required maxlength="2000" rows="4">' . H::e($old['issue'] ?? '') . '</textarea>' . $issueErr . '</label>'
            . $field('estimate', 'Anggaran (RM)', 'inputmode="decimal" placeholder="0.00"')
            . $field('deposit', 'Deposit (RM)', 'inputmode="decimal" placeholder="0.00"')
            . '<label>Kaedah deposit' . self::methodSelect('deposit_method', (string) ($old['deposit_method'] ?? 'cash')) . '</label>'
            . '<div class="wide"><button type="submit">Simpan tiket</button></div></form>';
    }

    private static function methodSelect(string $name, string $selected = 'cash'): string
    {
        $o = '';
        foreach (R::METHODS as $k => $label) {
            $o .= '<option value="' . H::e($k) . '"' . ($k === $selected ? ' selected' : '') . '>' . H::e($label) . '</option>';
        }
        return '<select name="' . H::e($name) . '">' . $o . '</select>';
    }

    private static function hidden(string $csrf): string
    {
        return '<input type="hidden" name="csrf" value="' . H::e($csrf) . '">';
    }

    /**
     * @param array<string,mixed> $user
     * @param array<string,mixed> $r
     * @param array<string,mixed> $d  history, parts, payments, summary, available
     */
    public static function show(array $user, array $r, array $d, string $csrf, string $error = ''): string
    {
        $id = (int) $r['id'];
        $open = !in_array($r['status'], R::FINAL, true);
        $sum = $d['summary'];
        $m = static fn (int $sen): string => H::e(R::formatMoney($sen));

        $html = '<p><a href="/repairs">&larr; Senarai</a></p>'
            . '<div class="row"><h2>' . H::e($r['ticket_no']) . '</h2>' . self::badge((string) $r['status']) . '</div>'
            . ($error !== '' ? '<p class="error" role="alert">' . H::e($error) . '</p>' : '')
            . '<dl>'
            . '<dt>Cawangan</dt><dd>' . H::e($r['branch_name']) . '</dd>'
            . '<dt>Pelanggan</dt><dd>' . H::e($r['customer_name']) . ' (' . H::e($r['customer_phone']) . ')</dd>'
            . '<dt>Peranti</dt><dd>' . H::e($r['device_brand'] . ' ' . $r['device_model']) . '</dd>'
            . '<dt>Serial / IMEI</dt><dd>' . H::e($r['serial_imei'] ?? '-') . '</dd>'
            . '<dt>Masalah</dt><dd class="pre">' . H::e($r['issue']) . '</dd>'
            . '<dt>Anggaran</dt><dd>' . $m((int) $r['estimate_sen']) . '</dd>'
            . '</dl>';

        // Caj
        $html .= '<h3>Caj</h3><div class="totals">'
            . '<div><span>Alat ganti</span><b>' . $m($sum['parts_sen']) . '</b></div>'
            . '<div><span>Upah</span><b>' . $m($sum['labour_sen']) . '</b></div>'
            . '<div><span>Jumlah</span><b>' . $m($sum['total_sen']) . '</b></div>'
            . '<div><span>Dibayar</span><b>' . $m($sum['paid_sen']) . '</b></div>'
            . '<div class="' . ($sum['balance_sen'] > 0 ? 'due' : ($sum['balance_sen'] < 0 ? 'over' : 'clear')) . '"><span>' . ($sum['balance_sen'] < 0 ? 'Perlu refund' : 'Baki') . '</span><b>' . $m(abs($sum['balance_sen'])) . '</b></div></div>';
        if ($open && P::can($user, 'repair.charge')) {
            $html .= '<form method="post" action="/repairs/' . $id . '/labour" class="inline">' . self::hidden($csrf)
                . '<label>Caj upah (RM)<input name="labour" inputmode="decimal" value="' . H::e(number_format($sum['labour_sen'] / 100, 2, '.', '')) . '"></label>'
                . '<button type="submit">Simpan upah</button></form>';
        }

        // Alat ganti
        $html .= '<h3>Alat ganti</h3>';
        if ($d['parts']) {
            $html .= '<table><thead><tr><th>SKU</th><th>Nama</th><th>Kuantiti</th><th>Harga seunit</th><th>Jumlah</th><th></th></tr></thead><tbody>';
            foreach ($d['parts'] as $p) {
                $rm = ($open && P::can($user, 'repair.parts'))
                    ? '<form method="post" action="/repairs/' . $id . '/parts/' . (int) $p['id'] . '/remove">' . self::hidden($csrf) . '<button type="submit" class="link">Buang</button></form>'
                    : '';
                $html .= '<tr><td>' . H::e($p['sku']) . '</td><td>' . H::e($p['name']) . '</td><td>' . (int) $p['qty'] . '</td><td>'
                    . $m((int) $p['unit_price_sen']) . '</td><td>' . $m((int) $p['qty'] * (int) $p['unit_price_sen']) . '</td><td>' . $rm . '</td></tr>';
            }
            $html .= '</tbody></table>';
        } else {
            $html .= '<p class="muted">Tiada alat ganti digunakan.</p>';
        }
        if ($open && P::can($user, 'repair.parts')) {
            if ($d['available']) {
                $o = '';
                foreach ($d['available'] as $p) {
                    $o .= '<option value="' . (int) $p['id'] . '">' . H::e($p['sku'] . ' · ' . $p['name'] . ' · ' . R::formatMoney((int) $p['price_sen']) . ' · stok ' . $p['qty']) . '</option>';
                }
                $html .= '<form method="post" action="/repairs/' . $id . '/parts" class="inline">' . self::hidden($csrf)
                    . '<label class="grow">Tambah alat ganti<select name="part_id" required>' . $o . '</select></label>'
                    . '<label>Kuantiti<input name="qty" type="number" min="1" max="100" value="1" required></label>'
                    . '<button type="submit">Tambah</button></form>';
            } else {
                $html .= '<p class="muted">Tiada stok alat ganti di cawangan ini.</p>';
            }
        }

        // Bayaran
        $html .= '<h3>Bayaran</h3>';
        if ($d['payments']) {
            $types = ['deposit' => 'Deposit', 'payment' => 'Bayaran', 'refund' => 'Refund'];
            $html .= '<table><thead><tr><th>Tarikh</th><th>Jenis</th><th>Kaedah</th><th>Amaun</th><th>Rujukan / nota</th><th>Oleh</th></tr></thead><tbody>';
            foreach ($d['payments'] as $p) {
                $amt = (int) $p['amount_sen'];
                $html .= '<tr><td>' . H::e(substr((string) $p['created_at'], 0, 16)) . '</td><td>' . H::e($types[$p['type']] ?? $p['type']) . '</td><td>'
                    . H::e(R::METHODS[$p['method']] ?? $p['method']) . '</td><td>' . ($p['type'] === 'refund' ? '-' : '') . $m($amt) . '</td><td>'
                    . H::e(trim(($p['reference'] ?? '') . ' ' . ($p['note'] ?? ''))) . '</td><td>' . H::e($p['username']) . '</td></tr>';
            }
            $html .= '</tbody></table>';
        } else {
            $html .= '<p class="muted">Tiada bayaran.</p>';
        }
        if ($r['status'] !== 'cancelled' && $sum['balance_sen'] > 0 && P::can($user, 'payment.create')) {
            $html .= '<form method="post" action="/repairs/' . $id . '/payments" class="inline">' . self::hidden($csrf)
                . '<input type="hidden" name="type" value="payment">'
                . '<label>Amaun (RM)<input name="amount" inputmode="decimal" required value="' . H::e(number_format($sum['balance_sen'] / 100, 2, '.', '')) . '"></label>'
                . '<label>Kaedah' . self::methodSelect('method') . '</label>'
                . '<label>Rujukan<input name="reference" maxlength="60"></label>'
                . '<button type="submit">Terima bayaran</button></form>';
        }
        if ($sum['paid_sen'] > 0 && P::can($user, 'payment.refund')) {
            $html .= '<details><summary>Refund</summary><form method="post" action="/repairs/' . $id . '/payments" class="inline">' . self::hidden($csrf)
                . '<input type="hidden" name="type" value="refund">'
                . '<label>Amaun (RM)<input name="amount" inputmode="decimal" required value="' . H::e(number_format(max(0, -$sum['balance_sen']) / 100, 2, '.', '')) . '"></label>'
                . '<label>Kaedah' . self::methodSelect('method') . '</label>'
                . '<label class="grow">Sebab<input name="note" maxlength="255" required></label>'
                . '<button type="submit">Refund</button></form></details>';
        }

        // Status
        $next = array_values(array_filter(
            R::nextStatuses((string) $r['status']),
            static fn (string $st): bool => $st !== 'cancelled' || P::can($user, 'repair.cancel')
        ));
        if ($next && P::can($user, 'repair.update')) {
            $o = '';
            foreach ($next as $st) {
                $o .= '<option value="' . H::e($st) . '">' . H::e(R::STATUSES[$st]) . '</option>';
            }
            $html .= '<h3>Kemas kini status</h3><form method="post" action="/repairs/' . $id . '/status" class="inline">' . self::hidden($csrf)
                . '<label>Status baru<select name="status" required>' . $o . '</select></label>'
                . '<label class="grow">Nota (wajib jika batal)<input name="note" maxlength="500"></label>'
                . '<button type="submit">Kemas kini</button></form>';
        }

        $html .= '<h3>Sejarah</h3><ul class="history">';
        foreach ($d['history'] as $h) {
            $html .= '<li><span class="muted">' . H::e(substr((string) $h['changed_at'], 0, 16)) . '</span> '
                . self::badge((string) $h['to_status']) . ' oleh ' . H::e($h['username'])
                . ($h['note'] !== null ? ': ' . H::e($h['note']) : '') . '</li>';
        }
        return $html . '</ul>';
    }

    /**
     * @param array<string,mixed> $user
     * @param list<array<string,mixed>> $rows
     * @param list<array{id:int,name:string}> $branches
     * @param array<string,mixed> $old
     * @param array<string,string> $errors
     */
    public static function parts(array $user, array $rows, string $search, string $csrf, array $branches, array $old = [], array $errors = [], string $error = ''): string
    {
        $m = static fn (int $sen): string => H::e(R::formatMoney($sen));
        $manage = P::can($user, 'parts.manage');
        $html = '<h2>Stok alat ganti</h2>'
            . ($error !== '' ? '<p class="error" role="alert">' . H::e($error) . '</p>' : '')
            . '<form class="filters" method="get" action="/parts"><input name="q" placeholder="Cari SKU atau nama" maxlength="60" value="' . H::e($search) . '"><button type="submit">Cari</button></form>';
        if ($rows) {
            $html .= '<table><thead><tr><th>SKU</th><th>Nama</th><th>Cawangan</th><th>Harga</th><th>Stok</th>' . ($manage ? '<th>Kos</th><th>Laraskan stok</th>' : '') . '</tr></thead><tbody>';
            foreach ($rows as $p) {
                $html .= '<tr><td>' . H::e($p['sku']) . '</td><td>' . H::e($p['name']) . '</td><td>' . H::e($p['branch_name']) . '</td><td>'
                    . $m((int) $p['price_sen']) . '</td><td class="' . ((int) $p['qty'] <= 2 ? 'low' : '') . '">' . (int) $p['qty'] . '</td>';
                if ($manage) {
                    $html .= '<td>' . $m((int) $p['cost_sen']) . '</td><td><form method="post" action="/parts/' . (int) $p['id'] . '/adjust" class="mini">' . self::hidden($csrf)
                        . '<input name="change" type="number" min="-100000" max="100000" required placeholder="+/-" aria-label="Perubahan kuantiti">'
                        . '<input name="note" maxlength="255" placeholder="Sebab (wajib jika tolak)" aria-label="Sebab">'
                        . '<button type="submit">OK</button></form></td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table>';
        } else {
            $html .= '<p class="muted">Tiada alat ganti.</p>';
        }
        if (!$manage) {
            return $html;
        }
        $field = static function (string $name, string $label, string $attrs = '') use ($old, $errors): string {
            $err = isset($errors[$name]) ? '<span class="error">' . H::e($errors[$name]) . '</span>' : '';
            return '<label>' . H::e($label) . '<input name="' . $name . '" value="' . H::e($old[$name] ?? '') . '" ' . $attrs . '>' . $err . '</label>';
        };
        $html .= '<h3>Tambah alat ganti</h3><form method="post" action="/parts" class="grid">' . self::hidden($csrf);
        if (R::isAdmin($user)) {
            $o = '';
            foreach ($branches as $b) {
                $o .= '<option value="' . (int) $b['id'] . '"' . ((string) ($old['branch_id'] ?? '') === (string) $b['id'] ? ' selected' : '') . '>' . H::e($b['name']) . '</option>';
            }
            $html .= '<label>Cawangan<select name="branch_id" required>' . $o . '</select>' . (isset($errors['branch_id']) ? '<span class="error">' . H::e($errors['branch_id']) . '</span>' : '') . '</label>';
        }
        return $html . $field('sku', 'SKU', 'required maxlength="40"') . $field('name', 'Nama', 'required maxlength="120"')
            . $field('cost', 'Kos (RM)', 'inputmode="decimal"') . $field('price', 'Harga jual (RM)', 'inputmode="decimal"')
            . $field('qty', 'Stok awal', 'type="number" min="0" max="100000"')
            . '<div class="wide"><button type="submit">Simpan</button></div></form>';
    }
}
