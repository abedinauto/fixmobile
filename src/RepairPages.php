<?php
declare(strict_types=1);

namespace FixMobile;

use FixMobile\Http as H;
use FixMobile\RepairService as R;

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
            . '<div class="wide"><button type="submit">Simpan tiket</button></div></form>';
    }

    /**
     * @param array<string,mixed> $r
     * @param list<array<string,mixed>> $history
     */
    public static function show(array $r, array $history, string $csrf, string $error = ''): string
    {
        $html = '<p><a href="/repairs">&larr; Senarai</a></p>'
            . '<div class="row"><h2>' . H::e($r['ticket_no']) . '</h2>' . self::badge((string) $r['status']) . '</div>'
            . ($error !== '' ? '<p class="error" role="alert">' . H::e($error) . '</p>' : '')
            . '<dl>'
            . '<dt>Cawangan</dt><dd>' . H::e($r['branch_name']) . '</dd>'
            . '<dt>Pelanggan</dt><dd>' . H::e($r['customer_name']) . ' (' . H::e($r['customer_phone']) . ')</dd>'
            . '<dt>Peranti</dt><dd>' . H::e($r['device_brand'] . ' ' . $r['device_model']) . '</dd>'
            . '<dt>Serial / IMEI</dt><dd>' . H::e($r['serial_imei'] ?? '-') . '</dd>'
            . '<dt>Masalah</dt><dd class="pre">' . H::e($r['issue']) . '</dd>'
            . '<dt>Anggaran</dt><dd>' . H::e(R::formatMoney((int) $r['estimate_sen'])) . '</dd>'
            . '<dt>Deposit</dt><dd>' . H::e(R::formatMoney((int) $r['deposit_sen'])) . '</dd>'
            . '</dl>';

        $next = R::nextStatuses((string) $r['status']);
        if ($next) {
            $o = '';
            foreach ($next as $s) {
                $o .= '<option value="' . H::e($s) . '">' . H::e(R::STATUSES[$s]) . '</option>';
            }
            $html .= '<h3>Kemas kini status</h3><form method="post" action="/repairs/' . (int) $r['id'] . '/status" class="grid">'
                . '<input type="hidden" name="csrf" value="' . H::e($csrf) . '">'
                . '<label>Status baru<select name="status" required>' . $o . '</select></label>'
                . '<label>Nota (wajib jika batal)<input name="note" maxlength="500"></label>'
                . '<div class="wide"><button type="submit">Kemas kini</button></div></form>';
        }

        $html .= '<h3>Sejarah</h3><ul class="history">';
        foreach ($history as $h) {
            $html .= '<li><span class="muted">' . H::e(substr((string) $h['changed_at'], 0, 16)) . '</span> '
                . self::badge((string) $h['to_status']) . ' oleh ' . H::e($h['username'])
                . ($h['note'] !== null ? ': ' . H::e($h['note']) : '') . '</li>';
        }
        return $html . '</ul>';
    }
}
