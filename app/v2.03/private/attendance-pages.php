<?php
declare(strict_types=1);
// V2.190 Kehadiran Pro: paparan (owner: Harian, Kelulusan, Tetapan; staf: Rekod Saya, Tuntut punch).

final class FmAttPages
{
    public const OWNER_TABS = ['papan' => 'Papan', 'harian' => 'Harian', 'jadual' => 'Jadual', 'kalendar' => 'Kalendar', 'grafik' => 'Grafik', 'gaji' => 'Gaji', 'senarai' => 'Senarai gaji', 'ea' => 'Borang EA', 'mingguan' => 'Gaji mgg.', 'jejak' => 'Jejak', 'lulus' => 'Kelulusan', 'tetapan' => 'Tetapan'];
    public const HR_TABS = ['gaji' => 'Gaji staf', 'ea' => 'Borang EA', 'tetapan' => 'Tetapan'];
    /** Tab kedatangan sendiri; Management (HR) turut dapat Gaji staf dan Tetapan. */
    public static function staffTabs(array $u): array { return FmAttPro::isHr($u) && ($u['role'] ?? '') !== 'owner' ? self::hrBar($u) : self::STAFF_TABS; } // Management: akaun pengurusan sahaja (tiada tab Punch/Rekod Saya)
    /** V2.353 Tab bukan-owner tanpa kebenaran tambahan: Gaji staf, Borang EA, Tetapan (Management). */
    public const HR_BASE = ['gaji', 'ea', 'tetapan'];
    /** Tab owner yang dibuka kepada Management melalui Tetapan > Menu mengikut peranan (lihat sahaja). */
    public static function granted(array $u, string $tab): bool
    {
        return ($u['role'] ?? '') === 'admin' && isset(self::OWNER_TABS[$tab]) && fm_menu_user_allows($u, 'x' . $tab); // V2.355: semua tab terbuka kepada Management; tetapan menu hanya menyorok
    }
    /** Bar tab Management (HR): Gaji staf, Borang EA, Tetapan + tab yang diberi, ikut susunan owner. @return array<string,string> */
    public static function hrBar(array $u): array
    {
        $o = [];
        foreach (self::OWNER_TABS as $k => $l) if (in_array($k, self::HR_BASE, true) || self::granted($u, $k)) $o[$k] = $k === 'gaji' ? self::HR_TABS['gaji'] : $l;
        return $o;
    }
    public const MON = ['Jan', 'Feb', 'Mac', 'Apr', 'Mei', 'Jun', 'Jul', 'Ogo', 'Sep', 'Okt', 'Nov', 'Dis'];
    public const BOARD = ['kerja' => ['Bekerja', 'ok'], 'rehat' => ['Rehat', 'pur'], 'balik' => ['Sudah balik', 'blue'], 'belum' => ['Belum masuk', ''], 'tiada' => ['Belum punch / tidak hadir', 'bad'], 'cuti' => ['Cuti', 'blue'], 'umum' => ['Cuti umum', 'pur'], 'off' => ['Hari rehat', '']];
    public const STAFF_TABS = ['punch' => 'Punch', 'rekod' => 'Rekod Saya', 'tuntut' => 'Tuntut punch', 'slip' => 'Slip gaji', 'ea' => 'Borang EA'];

    private static function dlg(string $id, string $title, string $body): string
    {
        return '<dialog class="fm-modal fm-rc-modal" id="' . fe($id) . '" aria-label="' . fe($title) . '"><div class="fm-thead"><h3>' . fe($title) . '</h3></div>' . $body . '</dialog>';
    }

    /** Warna border kad mengikut cawangan: nama dikenali dapat warna tetap, lain-lain ikut hash. */
    private static function branchTone(string $name): int
    {
        static $map = ['Kubang Kerian' => 0, 'Kota Bharu' => 1, 'Cheras' => 2, 'Pasir Puteh' => 3, 'Ipoh' => 4, 'Tanah Merah' => 5, 'Pengkalan Chepa' => 6, 'Kok Lanas' => 7, 'Pasir Mas' => 8, 'Kuala Krai' => 9, 'Management' => 10, 'Stor Utama' => 11];
        return $map[$name] ?? (12 + crc32($name) % 4);
    }

    private static function btn(string $dlg, string $label): string { return '<button type="button" class="ghost fm-att-b" data-fm-open="' . fe($dlg) . '">' . $label . '</button>'; }

    /** Butang ikon (edit/padam) yang membuka dialog. */
    private static function ibtn(string $dlg, string $icon, string $label): string
    {
        $p = ['edit' => '<path d="M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4"/>', 'del' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5"/>'];
        return '<button type="button" class="fm-ibtn fm-ibtn-' . $icon . '" data-fm-open="' . fe($dlg) . '" title="' . fe($label) . '" aria-label="' . fe($label) . '"><svg class="fm-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $p[$icon] . '</svg></button>';
    }

    /** Butang ikon hantar borang (sah / buka semula). */
    private static function sbtn(string $icon, string $label, bool $off = false): string
    {
        $p = ['ok' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>', 'undo' => '<path d="M9 7L4 12l5 5M4 12h10a6 6 0 010 8h-3"/>'];
        return '<button type="submit" class="fm-ibtn fm-ibtn-' . $icon . '" title="' . fe($label) . '" aria-label="' . fe($label) . '"' . ($off ? ' disabled' : '') . '><svg class="fm-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $p[$icon] . '</svg></button>';
    }

    private const WARN = '<svg class="fm-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3.5L2.5 20h19zM12 10v4.5M12 17.2v.1"/></svg>';

    private static function hid(string $t, array $extra = []): string
    {
        $h = '<input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="t" value="' . fe($t) . '">';
        foreach ($extra as $k => $v) $h .= '<input type="hidden" name="' . fe((string) $k) . '" value="' . fe((string) $v) . '">';
        return $h;
    }

    private const CLOSE = '<button type="button" class="ghost" data-fm-close>Tutup</button>';

    public static function tabs(array $tabs, string $active, int $pending = 0, string $extraFirst = ''): string
    {
        $h = '<p class="fm-chips fm-atabs">' . $extraFirst;
        foreach ($tabs as $k => $l) {
            $mk = ['punch' => 'hp', 'rekod' => 'hr', 'tuntut' => 'ht', 'slip' => 'hs'][$k] ?? 'x' . $k;
            if (function_exists('fm_menu_session_allows') && ($_SESSION['uid'] ?? null) !== null && !fm_menu_session_allows($mk)) continue; // disembunyikan / tidak diberi (owner sentiasa lulus)
            $url = $k === 'punch' ? 'attendance.php' : 'attendance.php?t=' . $k;
            $h .= '<a class="fm-chip' . ($k === $active ? ' fm-chip-on' : '') . '" href="' . fe($url) . '"' . ($k === $active ? ' aria-current="page"' : '') . '>' . fe($l) . ($k === 'lulus' && $pending > 0 ? ' <strong>(' . $pending . ')</strong>' : '') . '</a>';
        }
        return $h . '</p>';
    }

    public static function notice(string $n, string $e): string
    {
        return ($n !== '' ? '<p class="notice" role="status">' . fe($n) . '</p>' : '') . ($e !== '' ? '<p class="error" role="alert">' . fe($e) . '</p>' : '');
    }

    private static function status(array $d): string
    {
        if ($d['type'] === 'ph' && !$d['present']) return '<span class="fm-pill fm-st fm-st-approved">Cuti umum</span>';
        if ($d['type'] === 'rest' && !$d['present']) return '<span class="fm-pill fm-st">Hari rehat</span>';
        if ($d['present']) return $d['open'] ? '<span class="fm-pill fm-st fm-st-approved">Sedang kerja</span>' : '<span class="fm-pill fm-st fm-st-approved">Hadir</span>';
        return $d['future'] ? '<span class="fm-pill fm-st">Belum</span>' : '<span class="fm-pill fm-st fm-st-rejected">Tidak hadir</span>';
    }

    private static function otText(array $d): string
    {
        if ($d['ot'] <= 0 && $d['otPaid'] <= 0) return '-';
        $s = FmAttPro::fmtMin($d['otPaid'] > 0 ? $d['otPaid'] : $d['ot']);
        return match ($d['otStatus']) { 'approved' => $s . ' (lulus)', 'rejected' => FmAttPro::fmtMin($d['ot']) . ' (ditolak)', 'pending' => FmAttPro::fmtMin($d['ot']) . ' (menunggu)', default => $s };
    }

    private static function timeOf(?array $e): string { return $e === null ? '-' : date('H:i', strtotime((string) $e['at_time'])); }

    // ---------- Owner: Harian ----------
    public static function harian(array $staff, array $ctx, array $events, string $date, int $branch, array $branches, string $notice, string $error, array $pays = [], string $st = '', string $q = ''): string
    {
        if (!in_array($st, ['hadir', 'tiada', 'absen', 'lewat', 'ot'], true)) $st = '';
        $staff = array_values(array_filter($staff, static fn (array $s): bool => FmAttPro::nameMatch($s, $q)));
        $bo = '<option value="0">Semua cawangan</option>';
        foreach ($branches as $b) $bo .= '<option value="' . (int) $b['id'] . '"' . ((int) $b['id'] === $branch ? ' selected' : '') . '>' . fe($b['name']) . '</option>';
        $h = '<div class="row"><h2>Kehadiran harian</h2></div>' . self::notice($notice, $error);
        $cards = ''; $quiet = ''; $dl = ''; $present = 0; $absent = 0; $late = 0; $otp = 0; $total = 0.0; $deduct = 0.0; $n = 0;
        $next = FmAttPro::nextDay($date);
        $cell = static function (string $l, string $v, string $cls = ''): string { return '<div class="fm-dcell' . ($cls !== '' ? ' ' . $cls : '') . '"><span>' . fe($l) . '</span><b>' . $v . '</b></div>'; };
        foreach ($staff as $s) {
            $uid = (int) $s['id']; $n++;
            $d = FmAttPro::computeDays($ctx, $events, $uid, $date, $next)[0];
            if ($d['present']) $present++; elseif ($d['workday'] && !$d['future']) $absent++;
            if ($d['late'] > 0) $late++;
            if ($d['otStatus'] === 'pending') $otp++;
            $show = $st === '' || match ($st) { 'hadir' => $d['present'], 'tiada' => !$d['present'], 'absen' => !$d['present'] && $d['workday'] && !$d['future'], 'lewat' => $d['late'] > 0, 'ot' => $d['otStatus'] === 'pending' };
            $title = $s['name'] . ' · ' . date('d/m/Y', strtotime($date));
            $id = 'fl-' . $uid;
            $f = $d['flag'] ?? ['ot_status' => null, 'ot_min' => null, 'late_excused' => false, 'note' => null];
            // gaji setakat ini (harian / sejam sahaja; bulanan dan mingguan dikira dalam tab Gaji)
            $pr = $pays[$uid] ?? null; $payBox = ''; $amt = 0.0;
            if ($pr !== null && in_array($pr['pay_type'], ['daily', 'hourly'], true)) {
                $c = FmAttPay::compute([$d], $pr, $ctx['settings'], [], substr($date, 0, 7));
                $amt = $c['base'] + $c['leavePay'] + $c['holidayPay'] + $c['otPay']; $ded = $c['lateDeduct'] ?? 0.0;
                $total += $amt - $ded; $deduct += $ded;
                $payBox = '<div class="fm-dpay' . ($d['present'] ? ' on' : '') . '"><span>Gaji setakat ini</span><strong>' . self::rm($amt - $ded) . '</strong><small>Asas ' . self::rm($c['base']) . ($d['open'] && $d['present'] ? ' · muktamad selepas Check Out' : '') . '</small></div>';
            } else $payBox = '<div class="fm-dpay"><span>Gaji setakat ini</span><strong>-</strong><small>' . ($pr === null ? 'Gaji belum ditetapkan' : 'Gaji bulanan/mingguan: lihat tab Gaji') . '</small></div>';
            if (!$show) continue; // jumlah di atas kekal untuk semua staf dalam cawangan / carian ini
            $rest = 0;
            foreach ($d['list'] ?? [] as $i => $ev) if (($ev['kind'] ?? '') === 'restin' && isset($d['list'][$i + 1])) $rest += (int) round((strtotime((string) $d['list'][$i + 1]['at_time']) - strtotime((string) $ev['at_time'])) / 60);
            $head = '<header><strong>' . fe((string) $s['name']) . '</strong>' . self::status($d) . '</header><p class="muted small">' . fe((string) ($s['branch_name'] ?? '-')) . ' · ' . fe(FmAttPro::schedText($d['sched']));
            $acts = '<div class="fm-att-acts fm-gacts">' . (($d['lateRaw'] > 0 || $d['ot'] > 0) ? self::btn($id, 'Keputusan') : '') . self::btn('rs-' . $uid, 'Jadual') . self::btn('pm-' . $uid, '+ Punch manual') . '<a class="ghost btn fm-att-b" href="attendance.php?t=bulanan&amp;u=' . $uid . '&amp;m=' . fe(substr($date, 0, 7)) . '">Sebulan</a></div></article>';
            // Belum ada punch: kad ringkas tanpa petak kosong, disusun selepas staf yang hadir.
            if (!$d['present']) $quiet .= '<article class="fm-dcard fm-dquiet fm-bc-' . self::branchTone((string) ($s['branch_name'] ?? '')) . '" id="st-' . $uid . '">' . $head . ($pr === null ? ' · Gaji belum ditetapkan' : '') . '</p>' . ($amt > 0 ? $payBox : '') . $acts;
            else $cards .= '<article class="fm-dcard fm-bc-' . self::branchTone((string) ($s['branch_name'] ?? '')) . '" id="st-' . $uid . '">' . $head . '</p><div class="fm-dgrid">'
                . $cell('Masuk', self::timeOf($d['firstIn']), $d['late'] > 0 ? 'bad' : '') . $cell('Rehat', $rest > 0 ? fe(FmAttPro::fmtMin($rest)) : '-') . $cell('Balik', $d['open'] ? '-' : self::timeOf($d['lastOut']))
                . $cell('Jam kerja', $d['present'] ? fe(FmAttPro::fmtMin($d['worked'])) : '-') . $cell('Lewat', $d['lateRaw'] > 0 ? fe(FmAttPro::fmtMin($d['lateRaw'])) . ($d['lateExcused'] ? ' (dimaafkan)' : '') : '-', $d['late'] > 0 ? 'bad' : '') . $cell('OT', fe(self::otText($d)))
                . '</div>' . $payBox . $acts;
            $dl .= self::dlg('pm-' . $uid, 'Punch manual ' . $title, '<form method="post" action="attendance.php">' . self::hid('harian', ['do' => 'punch', 'uid' => $uid, 'day' => $date, 'd' => $date, 'branch' => $branch, 'st' => $st, 'q' => $q])
                . '<label>Jenis<select name="kind">' . implode('', array_map(static fn (string $k, string $l): string => '<option value="' . $k . '">' . fe($l) . '</option>', array_keys(FmAttPro::KINDS), FmAttPro::KINDS)) . '</select></label><label>Masa<input type="time" name="time" required></label><label>Nota<input name="note" maxlength="200"></label><div class="fm-btn-row"><button type="submit">Simpan punch</button>' . self::CLOSE . '</div></form>');
            if ($d['lateRaw'] > 0 || $d['ot'] > 0) {
                $dl .= self::dlg($id, 'Keputusan ' . $title, '<form method="post" action="attendance.php">' . self::hid('harian', ['do' => 'flag', 'uid' => $uid, 'day' => $date, 'd' => $date, 'branch' => $branch, 'st' => $st, 'q' => $q])
                    . ($d['lateRaw'] > 0 ? '<label class="fm-chip"><input type="checkbox" name="late_excused" value="1"' . ($f['late_excused'] ? ' checked' : '') . '> Maafkan lewat (' . fe(FmAttPro::fmtMin($d['lateRaw'])) . ')</label>' : '')
                    . ($d['ot'] > 0 ? '<p class="small">OT dikira: <strong>' . fe(FmAttPro::fmtMin($d['ot'])) . '</strong></p><div class="fm-btn-row"><label class="fm-chip"><input type="radio" name="ot_status" value=""' . ($f['ot_status'] === null ? ' checked' : '') . '> Tunggu</label><label class="fm-chip"><input type="radio" name="ot_status" value="approved"' . ($f['ot_status'] === 'approved' ? ' checked' : '') . '> Lulus</label><label class="fm-chip"><input type="radio" name="ot_status" value="rejected"' . ($f['ot_status'] === 'rejected' ? ' checked' : '') . '> Tolak</label></div>'
                        . '<label>Minit OT diluluskan (kosong = ikut kiraan)<input name="ot_min" inputmode="numeric" maxlength="4" value="' . fe((string) ($f['ot_min'] ?? '')) . '"></label>' : '')
                    . '<label>Nota<input name="note" maxlength="255" value="' . fe((string) ($f['note'] ?? '')) . '"></label><div class="fm-btn-row"><button type="submit">Simpan</button>' . self::CLOSE . '</div></form>');
            }
            $dl .= self::dlg('rs-' . $uid, 'Jadual ' . $title, '<form method="post" action="attendance.php">' . self::hid('harian', ['do' => 'roster', 'uid' => $uid, 'day' => $date, 'd' => $date, 'branch' => $branch, 'st' => $st, 'q' => $q])
                . '<label>Untuk tarikh ini<select name="shift">' . self::shiftOptions($ctx['shifts'], $d['sched']['rostered'] ? ($ctx['roster'][$uid . '|' . $date]['shift_id'] ?? 0) : -1, true) . '</select></label>'
                . '<label>Nota<input name="note" maxlength="120" value="' . fe((string) ($ctx['roster'][$uid . '|' . $date]['note'] ?? '')) . '"></label><div class="fm-btn-row"><button type="submit">Simpan</button>' . self::CLOSE . '</div></form>');
        }
        $prev = date('Y-m-d', strtotime($date . ' -1 day')); $nx = FmAttPro::nextDay($date);
        $tail = fe(($st !== '' ? '&st=' . $st : '') . ($q !== '' ? '&q=' . rawurlencode($q) : ''));
        $link = static fn (string $d, string $l, string $t): string => '<a class="btn ghost" title="' . $t . '" aria-label="' . $t . '" href="attendance.php?t=harian&amp;d=' . fe($d) . '&amp;branch=' . $branch . $tail . '">' . $l . '</a>';
        $chip = static fn (string $l, string $v): string => '<span class="fm-chip">' . $l . ': <strong>' . $v . '</strong></span>';
        $fc = static fn (string $k, string $l, string $v): string => '<a class="fm-chip' . ($k === $st ? ' fm-chip-on" aria-current="true' : '') . '" title="' . ($k === $st ? 'Tunjuk semua staf' : 'Tunjuk ' . $l . ' sahaja') . '" href="' . fe('attendance.php?' . http_build_query(['t' => 'harian', 'd' => $date] + array_filter(['branch' => $branch, 'q' => $q, 'st' => $k === $st ? '' : $k]))) . '">' . $l . ': <strong>' . $v . '</strong></a>';
        $h .= '<div class="fm-hbar"><form method="get" action="attendance.php" data-fm-auto><input type="hidden" name="t" value="harian">' . ($st !== '' ? '<input type="hidden" name="st" value="' . $st . '">' : '') . $link($prev, '&lsaquo;', 'Hari sebelum')
            . '<input type="date" name="d" aria-label="Tarikh" value="' . fe($date) . '" max="' . date('Y-m-d') . '" required>' . ($nx <= date('Y-m-d') ? $link($nx, '&rsaquo;', 'Hari berikut') : '')
            . '<select name="branch" aria-label="Cawangan">' . $bo . '</select><input type="search" name="q" value="' . fe($q) . '" maxlength="60" placeholder="Cari nama staf..." aria-label="Cari nama staf"><button type="submit">Papar</button>' . ($st !== '' || $q !== '' || $branch > 0 ? '<a class="btn ghost fm-hreset" href="attendance.php?t=harian&amp;d=' . fe($date) . '">Reset</a>' : '') . '</form>'
            . '<p class="fm-chips"><strong class="fm-hday">' . fe(FmAttPro::DAYS[(int) date('w', strtotime($date))] . ', ' . date('d/m', strtotime($date))) . '</strong>' . $fc('hadir', 'Hadir', $present . '/' . $n) . $fc('tiada', 'Tiada punch', (string) ($n - $present)) . $fc('absen', 'Tidak hadir', (string) $absent) . $fc('lewat', 'Lewat', (string) $late) . $fc('ot', 'OT menunggu', (string) $otp)
            . $chip('Gaji hari ini', self::rm($total)) . $chip('Potongan', self::rm($deduct)) . '</p></div>';
        if ($cards === '' && $quiet === '') return $h . '<p class="muted">' . ($q !== '' || $st !== '' || $branch > 0 ? 'Tiada staf sepadan dengan penapis ini.' : 'Tiada staf.') . '</p>';
        return $h . ($cards !== '' ? '<div class="fm-dcards">' . $cards . '</div>' : '') . ($quiet !== '' ? '<h3 class="fm-hsub">Belum ada punch</h3><div class="fm-dcards">' . $quiet . '</div>' : '') . $dl;
    }

    /** @param int $sel -1 = ikut jadual biasa, 0 = hari rehat, >0 = syif */
    private static function shiftOptionsPlain(array $shifts, int $sel, bool $short = false): string
    {
        $o = '';
        foreach ($shifts as $s) if ((int) $s['active'] === 1 || (int) $s['id'] === $sel) $o .= '<option value="' . (int) $s['id'] . '"' . ((int) $s['id'] === $sel ? ' selected' : '') . '>' . fe($short ? (string) $s['name'] : $s['name'] . ' ' . FmAttPro::hhmm((string) $s['start_time']) . '–' . FmAttPro::hhmm((string) $s['end_time'])) . '</option>';
        return $o;
    }

    private static function rotOptions(int $n, int $sel): string
    {
        $o = '';
        for ($i = 1; $i <= $n; $i++) $o .= '<option value="' . $i . '"' . ($i === $sel ? ' selected' : '') . '>Bergilir, mula di minggu ' . $i . '</option>';
        return $o;
    }

    private static function shiftOptions(array $shifts, int $sel, bool $withRest): string
    {
        $o = $withRest ? '<option value="-1"' . ($sel === -1 ? ' selected' : '') . '>Ikut jadual biasa</option><option value="0"' . ($sel === 0 ? ' selected' : '') . '>Hari rehat</option>' : '<option value="0"' . ($sel === 0 ? ' selected' : '') . '>Waktu biasa (tetapan umum)</option>';
        foreach ($shifts as $s) if ((int) $s['active'] === 1 || (int) $s['id'] === $sel) $o .= '<option value="' . (int) $s['id'] . '"' . ((int) $s['id'] === $sel ? ' selected' : '') . '>' . fe($s['name'] . ' ' . FmAttPro::hhmm((string) $s['start_time']) . '–' . FmAttPro::hhmm((string) $s['end_time'])) . '</option>';
        return $o;
    }

    // ---------- Owner: Jadual mingguan (hari rehat / syif tech setiap minggu) ----------
    public static function jadual(array $staff, array $short, array $ctx, array $shifts, string $monday, int $branch, int $all, array $branches, string $notice, string $error): string
    {
        $prev = date('Y-m-d', strtotime($monday . ' -7 day')); $next = date('Y-m-d', strtotime($monday . ' +7 day'));
        $qs = static fn (string $w): string => 'attendance.php?' . http_build_query(['t' => 'jadual', 'w' => $w] + ($branch > 0 ? ['branch' => $branch] : []) + ($all === 1 ? ['all' => 1] : []));
        $hid = static fn (string $do): string => self::hid('jadual', ['do' => $do, 'w' => $monday, 'branch' => $branch, 'all' => $all]);
        $bo = '<option value="0">Semua cawangan</option>';
        foreach ($branches as $b) $bo .= '<option value="' . (int) $b['id'] . '"' . ((int) $b['id'] === $branch ? ' selected' : '') . '>' . fe($b['name']) . '</option>';
        $dn = ['Isn', 'Sel', 'Rab', 'Kha', 'Jum', 'Sab', 'Aha'];
        $end = date('Y-m-d', strtotime($monday . ' +6 day'));
        $h = '<div class="row"><h2>Jadual mingguan</h2></div>' . self::notice($notice, $error)
            . '<section class="panel fm-card fm-jd"><div class="fm-jd-bar"><div class="fm-jd-nav"><a class="fm-chip" href="' . fe($qs($prev)) . '" aria-label="Minggu lepas">‹</a><strong>' . fe(date('d/m', strtotime($monday)) . ' – ' . date('d/m/Y', strtotime($end))) . '</strong><a class="fm-chip" href="' . fe($qs($next)) . '" aria-label="Minggu depan">›</a><a class="fm-chip" href="' . fe($qs(date('Y-m-d'))) . '">Minggu ini</a></div>'
            . '<form method="get" action="attendance.php" data-fm-auto class="fm-jd-f"><input type="hidden" name="t" value="jadual"><input type="hidden" name="w" value="' . fe($monday) . '"><select name="branch" aria-label="Cawangan">' . $bo . '</select><label class="fm-chip"><input type="checkbox" name="all" value="1"' . ($all === 1 ? ' checked' : '') . '> Semua staf</label></form></div>';
        if (!$staff) return $h . '<p class="muted">Tiada ' . ($all === 1 ? 'staf' : 'staf teknikal') . ' untuk dipaparkan.</p></section>';
        $h .= '<p class="muted small">Pilih hari rehat atau syif untuk setiap hari. Sel tanpa warna "(biasa)" = ikut jadual tetap/bergilir staf itu. Simpan sekali untuk seluruh minggu.</p>'
            . '<form method="post" action="attendance.php">' . $hid('jadual_save') . '<div class="fm-table-wrap"><table class="fm-list fm-jd-t"><thead><tr><th>Staf</th>';
        for ($i = 0; $i < 7; $i++) $h .= '<th>' . $dn[$i] . '<br><span class="muted small">' . date('d/m', strtotime($monday . ' +' . $i . ' day')) . '</span></th>';
        $h .= '</tr></thead><tbody>';
        foreach ($staff as $s) {
            $uid = (int) $s['id'];
            $h .= '<tr><td><strong class="fm-jd-n" title="' . fe((string) $s['name']) . '">' . fe((string) ($short[$uid] ?? $s['name'])) . '</strong><span class="muted small fm-jd-b">' . fe((string) ($s['branch_name'] ?? '')) . '</span></td>';
            for ($i = 0; $i < 7; $i++) {
                $k = date('Y-m-d', strtotime($monday . ' +' . $i . ' day'));
                $r = $ctx['roster'][$uid . '|' . $k] ?? null;
                $sel = $r === null ? -1 : (int) ($r['shift_id'] ?? 0);
                $sc = FmAttPro::schedFor($ctx, $uid, $k);
                $base = $sc['type'] === 'rest' && $r === null ? 'rehat' : (string) $sc['name'];
                if ($r === null && $sc['type'] === 'ph') $base = 'cuti umum';
                $o = '<option value="-1"' . ($sel === -1 ? ' selected' : '') . '>' . fe($base === 'Waktu biasa' ? 'Biasa' : $base) . ' (biasa)</option><option value="0"' . ($sel === 0 ? ' selected' : '') . '>Rehat</option>' . self::shiftOptionsPlain($shifts, $sel, true);
                $h .= '<td><select class="fm-jd-s' . ($sel === 0 ? ' fm-jd-rest' : ($sel > 0 ? ' fm-jd-set' : '')) . '" name="c[' . $uid . '][' . $i . ']" aria-label="' . fe(($short[$uid] ?? '') . ' ' . $dn[$i]) . '">' . $o . '</select></td>';
            }
            $h .= '</tr>';
        }
        $h .= '</tbody></table></div><div class="fm-btn-row"><button type="submit">Simpan minggu ini</button></div></form>'
            . '<form method="post" action="attendance.php" class="fm-jd-copy">' . $hid('jadual_copy') . '<button type="submit" class="ghost">Salin minggu lepas</button><span class="muted small">Menggantikan isian minggu ini dengan isian minggu lepas.</span></form></section>';
        return $h;
    }

    // ---------- Owner: Kelulusan ----------
    public static function lulus(array $reqs, array $pendingOt, string $notice, string $error, array $issues = [], array $of = []): string
    {
        $oq = (string) ($of['q'] ?? ''); $ob = (int) ($of['branch'] ?? 0); $otTotal = (int) ($of['total'] ?? count($pendingOt)); $ofil = $oq !== '' || $ob > 0;
        $late = $issues['late'] ?? []; $rec = $issues['rec'] ?? [];
        $open = count(array_filter($reqs, static fn (array $r): bool => $r['status'] === 'pending'));
        $jump = static fn (string $to, string $l, int $n): string => '<a class="fm-chip' . ($n > 0 ? ' fm-lu-on' : '') . '" href="#' . $to . '">' . $l . ': <strong>' . $n . '</strong></a>';
        $h = '<div class="row"><h2>Kelulusan</h2></div>' . self::notice($notice, $error)
            . '<div class="fm-hbar"><p class="fm-chips">' . $jump('lu-req', 'Tuntutan menunggu', $open) . $jump('lu-ot', 'OT menunggu', $otTotal) . $jump('lu-late', 'Lewat', count($late)) . $jump('lu-rec', 'Isu rekod', count($rec)) . '</p><span class="muted small">OT, lewat dan isu rekod: 31 hari lepas</span></div>'
            . '<div class="fm-lu"><section class="fm-apanel' . ($reqs || $pendingOt ? ' fm-lu-wide' : '') . '" id="lu-req"><h3>Tuntutan punch tertinggal <span class="fm-badge' . ($open ? '' : ' fm-badge-0') . '">' . $open . '</span></h3>';
        $dl = '';
        if (!$reqs) $h .= '<p class="muted">Tiada tuntutan.</p>';
        else {
            $h .= '<div class="fm-table-wrap fm-lu-scroll"><table class="fm-list"><thead><tr><th>Staf</th><th>Cawangan</th><th>Jenis</th><th>Masa</th><th>Sebab</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>';
            foreach ($reqs as $r) {
                $id = (int) $r['id'];
                $pill = ['pending' => '<span class="fm-pill fm-st">Menunggu</span>', 'approved' => '<span class="fm-pill fm-st fm-st-approved">Lulus</span>', 'rejected' => '<span class="fm-pill fm-st fm-st-rejected">Ditolak</span>'][$r['status']] ?? '';
                $h .= '<tr><td><strong>' . fe((string) $r['name']) . '</strong></td><td>' . fe((string) ($r['branch_name'] ?? '-')) . '</td><td>' . fe(FmAttPro::KINDS[$r['kind']] ?? $r['kind']) . '</td><td>' . fe(date('d/m/Y H:i', strtotime((string) $r['at_time']))) . '</td><td>' . fe((string) $r['reason']) . ($r['review_note'] ? '<br><span class="muted small">' . fe((string) $r['review_note']) . '</span>' : '') . '</td><td>' . $pill . '</td>'
                    . '<td>' . ($r['status'] === 'pending' ? '<div class="fm-att-acts">' . self::btn('rq-' . $id, 'Putuskan') . '</div>' : '') . '</td></tr>';
                if ($r['status'] === 'pending') $dl .= self::dlg('rq-' . $id, $r['name'] . ' · ' . (FmAttPro::KINDS[$r['kind']] ?? $r['kind']), '<form method="post" action="attendance.php">' . self::hid('lulus', ['do' => 'req', 'id' => $id])
                    . '<p>' . fe(date('d/m/Y H:i', strtotime((string) $r['at_time']))) . ' · ' . fe((string) $r['reason']) . '</p><label>Nota (pilihan)<input name="note" maxlength="255"></label><div class="fm-btn-row"><button type="submit" name="decision" value="approve">Lulus</button><button type="submit" class="fm-btn-no" name="decision" value="reject">Tolak</button>' . self::CLOSE . '</div></form>');
            }
            $h .= '</tbody></table></div>';
        }
        $h .= '</section><section class="fm-apanel' . ($reqs || $pendingOt ? ' fm-lu-wide' : '') . '" id="lu-ot"><div class="fm-ahead"><h3>OT menunggu kelulusan <span class="fm-badge' . ($pendingOt ? '' : ' fm-badge-0') . '">' . count($pendingOt) . '</span></h3>';
        if ($pendingOt) {
            $h .= '<form method="post" action="attendance.php">' . self::hid('lulus', ['do' => 'ot_all']) . '<input type="hidden" name="q" value="' . fe($oq) . '"><input type="hidden" name="branch" value="' . $ob . '">';
            foreach ($pendingOt as $o) $h .= '<input type="hidden" name="ot[]" value="' . fe($o['uid'] . '|' . $o['day']) . '">';
            $h .= '<button type="submit">Lulus semua</button></form>';
        }
        $h .= '</div>';
        $bo = '<option value="0">Semua cawangan</option>'; foreach (($of['branches'] ?? []) as $b) $bo .= '<option value="' . (int) $b['id'] . '"' . ((int) $b['id'] === $ob ? ' selected' : '') . '>' . fe((string) $b['name']) . '</option>';
        $h .= '<form method="get" action="attendance.php" class="fm-lu-f" data-fm-auto><input type="hidden" name="t" value="lulus"><input type="search" name="q" value="' . fe($oq) . '" placeholder="Cari nama staf" autocomplete="off" aria-label="Cari nama staf"><select name="branch" aria-label="Cawangan">' . $bo . '</select>' . ($ofil ? '<a class="btn ghost fm-hreset" href="attendance.php?t=lulus#lu-ot">Reset</a><span class="muted small">' . count($pendingOt) . ' daripada ' . $otTotal . '</span>' : '') . '</form>';
        if (!$pendingOt) $h .= '<p class="muted">' . ($ofil ? 'Tiada OT menunggu sepadan dengan penapis.' : 'Tiada OT menunggu.') . '</p>';
        else {
            $h .= '<div class="fm-table-wrap fm-lu-scroll"><table class="fm-list fm-lu-ot"><thead><tr><th class="fm-bil">Bil</th><th>Staf</th><th>Hari</th><th>Masa</th><th>OT</th><th>Minit lulus</th><th>Tindakan</th></tr></thead><tbody>';
            $bil = 0;
            foreach ($pendingOt as $o) {
                $h .= '<tr><td class="fm-bil">' . ++$bil . '</td><td><strong>' . fe($o['name']) . '</strong></td><td>' . fe(FmAttPro::DAYS[(int) date('w', strtotime($o['day']))] . ', ' . date('j/n', strtotime($o['day']))) . '</td><td>' . fe((string) ($o['span'] ?? '-')) . '</td><td>' . fe(FmAttPro::fmtMin($o['ot'])) . '</td>'
                    . '<td colspan="2"><form method="post" action="attendance.php" class="fm-att-acts">' . self::hid('lulus', ['do' => 'flag', 'uid' => $o['uid'], 'day' => $o['day']]) . '<input class="fm-min" name="ot_min" inputmode="numeric" maxlength="4" value="' . (int) $o['ot'] . '" aria-label="Minit OT diluluskan"><button type="submit" name="ot_status" value="approved">Lulus</button><button type="submit" class="fm-btn-no" name="ot_status" value="rejected">Tolak</button></form></td></tr>';
            }
            $h .= '</tbody></table></div>';
        }
        // Lewat: satu baris setiap rekod. Isu rekod: dikumpul ikut hari, hari terbaru dibuka.
        $lt = '';
        foreach ($late as $r) {
            $lt .= '<tr><td title="' . fe($r['name']) . '"><strong>' . fe($r['short'] ?? $r['name']) . '</strong></td><td>' . fe(date('j/n', strtotime($r['day']))) . '</td><td title="' . fe($r['sched']) . '">' . fe($r['in']) . '</td><td>' . fe(FmAttPro::fmtMin($r['late'])) . '</td><td><form method="post" action="attendance.php">' . self::hid('lulus', ['do' => 'flag', 'uid' => $r['uid'], 'day' => $r['day'], 'd' => $r['day']]) . '<input type="hidden" name="late_excused" value="1"><button class="ghost" type="submit">Maafkan</button></form></td></tr>';
        }
        $days = [];
        foreach ($rec as $r) $days[$r['day']][$r['issue']][] = $r;
        $is = '';
        foreach ($days as $day => $groups) {
            ksort($groups);
            $sum = ''; $in = '';
            foreach ($groups as $issue => $list) {
                $sum .= '<span class="fm-pill fm-st fm-st-rejected">' . fe($issue) . ': ' . count($list) . '</span>';
                $in .= (count($groups) > 1 ? '<p class="muted small">' . fe($issue) . '</p>' : '') . '<div class="fm-lu-names">';
                foreach ($list as $r) $in .= '<a class="fm-chip" title="' . fe($r['name']) . '" href="attendance.php?t=harian&amp;d=' . fe($day) . '#st-' . (int) $r['uid'] . '">' . fe($r['short'] ?? $r['name']) . '</a>';
                $in .= '</div>';
            }
            $is .= '<details class="fm-lu-day"' . ($is === '' ? ' open' : '') . '><summary><strong>' . fe(FmAttPro::DAYS[(int) date('w', strtotime($day))] . ', ' . date('j/n', strtotime($day))) . '</strong>' . $sum . '</summary>' . $in . '</details>';
        }
        $h .= '</section><section class="fm-apanel" id="lu-late"><h3>Lewat <span class="fm-badge' . ($late ? '' : ' fm-badge-0') . '">' . count($late) . '</span></h3>' . ($lt === '' ? '<p class="muted">Tiada rekod lewat.</p>' : '<div class="fm-table-wrap fm-lu-scroll"><table class="fm-list"><thead><tr><th>Staf</th><th>Hari</th><th>Masuk</th><th>Lewat</th><th></th></tr></thead><tbody>' . $lt . '</tbody></table></div>') . '</section>'
            . '<section class="fm-apanel" id="lu-rec"><h3>Isu rekod <span class="fm-badge' . ($rec ? '' : ' fm-badge-0') . '">' . count($rec) . '</span></h3>' . ($is === '' ? '<p class="muted">Tiada isu rekod.</p>' : '<p class="muted small">Tekan nama untuk buka rekod hari itu.</p><div class="fm-lu-scroll">' . $is . '</div>') . '</section></div>';
        return $h . $dl;
    }

    // ---------- Owner: Tetapan ----------
    /** Menu Tetapan: kunci => [tajuk, keterangan, warna]. */
    private const SET_MENU = [
        'syif' => ['Waktu kerja & syif', 'Waktu pejabat, syif dan kitaran bergilir mingguan.', 'teal'], 'staf' => ['Jadual individu staf', 'Syif dan hari kerja setiap staf.', 'blue'], 'rehat' => ['Rehat', 'Tempoh rehat lalai.', 'green'],
        'peraturan' => ['Peraturan kehadiran', 'Tempoh bertolak ansur lewat.', 'amber'], 'ot' => ['Kiraan gaji / OT', 'Kadar kerja lebih masa dan kelulusan OT.', 'pur'], 'kpi' => ['Sasaran KPI', 'Sasaran kehadiran staf.', 'indigo'],
        'lokasi' => ['Lokasi tag (GPS)', 'Lokasi Check In setiap cawangan dan lokasi tambahan.', 'red'], 'lokasi-staf' => ['Lokasi punch individu', 'Lokasi dibenarkan untuk setiap staf.', 'blue'], 'jejak' => ['Jejak lokasi', 'Ping lokasi semasa bekerja.', 'red'], 'cuti' => ['Lain-lain', 'Cuti umum dan cuti syarikat.', 'grey'],
    ];

    /** Ikon garis 24x24 bagi setiap menu Tetapan. */
    private const SET_ICON = [
        'waktu' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/>',
        'syif' => '<path d="M17 3l4 4-4 4M21 7H7a4 4 0 0 0-4 4M7 21l-4-4 4-4M3 17h14a4 4 0 0 0 4-4"/>',
        'staf' => '<path d="M21 11V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h6M3 9h18M8 2v4M16 2v4"/><circle cx="17.5" cy="15.5" r="2.2"/><path d="M13.5 22a4 4 0 0 1 8 0"/>',
        'rehat' => '<path d="M4 9h13v6a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5zM17 10h1.5a2.5 2.5 0 0 1 0 5H17M8 2v3M13 2v3"/>',
        'peraturan' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 2.5h6v3H9zM8.5 11l1.2 1.2 2-2.2M8.5 16l1.2 1.2 2-2.2M14 11.5h2M14 16.5h2"/>',
        'ot' => '<rect x="5" y="2.5" width="14" height="19" rx="2"/><path d="M8 6.5h8v3H8zM8.5 13.5h.01M12 13.5h.01M15.5 13.5h.01M8.5 17.5h.01M12 17.5h.01M15.5 17.5h.01"/>',
        'kpi' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>',
        'lokasi' => '<path d="M12 22s7-6.6 7-12a7 7 0 0 0-14 0c0 5.4 7 12 7 12z"/><circle cx="12" cy="10" r="2.6"/>',
        'lokasi-staf' => '<circle cx="9" cy="7" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 9-6M17.5 22s4-3.8 4-7a4 4 0 0 0-8 0c0 3.2 4 7 4 7z"/><path d="M17.5 15h.01"/>',
        'jejak' => '<circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="5.5" r="2.5"/><path d="M8 18.5h7.5a3.5 3.5 0 0 0 0-7h-7a3.5 3.5 0 0 1 0-7H16"/>',
        'cuti' => '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M3 9h18M8 2v4M16 2v4M12 11.5l1 2.1 2.3.3-1.7 1.6.4 2.3-2-1.1-2 1.1.4-2.3-1.7-1.6 2.3-.3z"/>',
    ];

    public static function tetapan(array $st, array $shifts, array $staff, array $astaff, array $holidays, string $notice, string $error, array $locs = [], array $sloc = [], array $branches = [], array $mapLocs = [], string $sec = 'syif', array $geos = [], array $old = [], array $cycle = [], array $kinds = [], array $hst = [], array $bst = []): string
    {
        $chk = static fn (string $n, bool $on, string $l): string => '<label class="fm-chip"><input type="checkbox" name="' . $n . '" value="1"' . ($on ? ' checked' : '') . '> ' . fe($l) . '</label>';
        $days = FmAttPro::parseDays((string) $st['work_days']);
        $dayChecks = static function (array $on, string $name = 'work_days[]'): string {
            $o = '';
            foreach (FmAttPro::DAYS as $i => $n) $o .= '<label class="fm-chip"><input type="checkbox" name="' . $name . '" value="' . $i . '"' . (in_array($i, $on, true) ? ' checked' : '') . '> ' . fe(mb_substr($n, 0, 3)) . '</label>';
            return $o;
        };
        $num = static fn (string $n, string $l, mixed $v, string $mode = 'numeric'): string => '<label>' . fe($l) . '<input name="' . $n . '" inputmode="' . $mode . '" maxlength="5" value="' . fe((string) $v) . '" required></label>';
        if ($sec === 'waktu') $sec = 'syif';
        if (!isset(self::SET_MENU[$sec])) $sec = 'syif';
        $h = '<nav class="fm-set-nav" aria-label="Menu tetapan kehadiran">';
        foreach (self::SET_MENU as $k => [$t, $d, $c]) $h .= '<a class="fm-set-a fm-set-' . $c . ($k === $sec ? ' is-on" aria-current="page' : '') . '" href="attendance.php?t=tetapan&amp;s=' . $k . '" title="' . fe($d) . '"><svg class="fm-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . self::SET_ICON[$k] . '</svg><span>' . fe($t) . '</span></a>';
        $h .= '</nav>' . self::notice($notice, $error) . '<section class="fm-apanel fm-set-body">';
        $top = static fn (string $btn = ''): string => '<div class="fm-ahead"><div><h2>' . fe(self::SET_MENU[$sec][0]) . '</h2><p class="muted small">' . fe(self::SET_MENU[$sec][1]) . '</p></div>' . $btn . '</div>';
        $find = '<p><input type="search" class="fm-search" data-fm-search="fm-set-tbl" placeholder="Cari nama staf..." aria-label="Cari nama staf"></p>';
        $form = [
            'waktu' => '<div class="fm-set-f"><label>Mula<input type="time" name="work_start" value="' . fe(FmAttPro::hhmm((string) $st['work_start'])) . '" required></label><label>Tamat<input type="time" name="work_end" value="' . fe(FmAttPro::hhmm((string) $st['work_end'])) . '" required></label></div><p class="small">Hari kerja</p><div class="fm-chips">' . $dayChecks($days) . '</div>',
            'rehat' => '<div class="fm-set-f">' . $num('break_min', 'Rehat lalai (minit)', $st['break_min']) . '</div><p class="muted small">Digunakan untuk staf tanpa syif. Setiap syif ada tempoh rehat sendiri.</p>',
            'peraturan' => '<div class="fm-set-f">' . $num('grace_min', 'Tempoh bertolak ansur lewat (minit)', $st['grace_min']) . '</div>',
            'ot' => '<div class="fm-set-f">' . $num('ot_min_minutes', 'OT minimum (minit)', $st['ot_min_minutes']) . $num('ot_restday_mult', 'Kadar OT hari rehat (x)', $st['ot_restday_mult'], 'decimal') . $num('ot_ph_mult', 'Kadar OT cuti umum (x)', $st['ot_ph_mult'], 'decimal') . $num('ot_normal_mult', 'Kadar OT hari biasa (x)', $st['ot_normal_mult'], 'decimal') . $num('ph_work_extra', 'Tambahan gaji kerja cuti umum (x gaji sehari)', $st['ph_work_extra'], 'decimal') . '</div><p class="muted small">Kadar OT hari biasa 1.00 = kiraan lama (undang-undang 1.5). Tambahan kerja cuti umum 0 = tiada tambahan; 1 = gaji 2x pada hari itu.</p><div class="fm-chips">' . $chk('ot_offday_all', (int) $st['ot_offday_all'] === 1, 'Kerja hari rehat dikira OT penuh') . '<span class="muted small">OT hanya dibayar selepas diluluskan owner di tab Kelulusan.</span>' . '</div>',
            'kpi' => '<div class="fm-set-f">' . $num('kpi_attend_pct', 'Kehadiran min (%)', $st['kpi_attend_pct']) . $num('kpi_ontime_pct', 'Tepat masa min (%)', $st['kpi_ontime_pct']) . $num('kpi_late_max', 'Lewat maks (kali)', $st['kpi_late_max']) . $num('kpi_absent_max', 'Tidak hadir maks (hari)', $st['kpi_absent_max'], 'decimal') . '</div>',
            'jejak' => '<div class="fm-chips">' . $chk('track_enabled', (int) $st['track_enabled'] === 1, 'Aktifkan jejak lokasi semasa bekerja') . '</div><div class="fm-set-f">' . $num('track_interval_min', 'Sela ping (minit)', $st['track_interval_min']) . $num('track_stale_min', 'Anggap hilang selepas (minit)', $st['track_stale_min']) . '</div>',
        ];
        if (isset($form[$sec])) $h .= $top() . '<form method="post" action="attendance.php">' . self::hid('tetapan', ['do' => 'settings', 's' => $sec]) . $form[$sec] . '<div class="fm-gk-save"><button type="submit">Simpan</button></div></form>';
        $dl = '';
        if ($sec === 'syif') {
            $office = array_filter($shifts, static fn (array $x): bool => FmAttPro::shiftKind($kinds, $x) === 'o');
            $rota = array_filter($shifts, static fn (array $x): bool => FmAttPro::shiftKind($kinds, $x) !== 'o');
            $h .= $top('') . '<div class="fm-ws"><section class="fm-ws-c"><div class="fm-ws-hd"><h3>Waktu pejabat</h3><button type="button" class="btn" data-fm-open="ho-0">+ Waktu pejabat lain</button></div><form method="post" action="attendance.php">' . self::hid('tetapan', ['do' => 'settings', 's' => 'waktu'])
                . '<div class="fm-ws-row"><label>Mula<input type="time" name="work_start" value="' . fe(FmAttPro::hhmm((string) $st['work_start'])) . '" required></label><span>–</span><label>Tamat<input type="time" name="work_end" value="' . fe(FmAttPro::hhmm((string) $st['work_end'])) . '" required></label></div>'
                . '<p class="muted small">Hari kerja (staf tanpa syif)</p><div class="fm-chips">' . $dayChecks($days) . '</div><div class="fm-ws-save"><button type="submit">Simpan</button></div></form><p class="muted small">Staf pejabat yang waktunya berbeza: tambah waktu lain, kemudian pilih untuk staf itu di Jadual individu staf.</p>' . '<table class="fm-list fm-ws-t"><tbody><tr><td><span class="fm-rotchip" data-fm-style="background:#9ca3af">Lalai</span></td><td>' . fe(FmAttPro::hhmm((string) $st['work_start']) . '–' . FmAttPro::hhmm((string) $st['work_end'])) . '</td><td class="muted small">lalai</td><td class="muted small">ubah di atas</td></tr>' . ($office ? implode('', array_map(static function (array $x) use ($astaff): string {
                    $n = count(array_filter($astaff, static fn (array $a): bool => ($a['shift_id'] ?? null) === (int) $x['id'] || in_array((int) $x['id'], $a['shifts'] ?? [], true)));
                    return '<tr><td><span class="fm-rotchip" data-fm-style="background:' . fe((string) $x['color']) . '">' . fe((string) $x['name']) . '</span>' . ((int) $x['active'] === 1 ? '' : ' <span class="muted small">(tidak aktif)</span>') . '</td><td>' . fe(FmAttPro::hhmm((string) $x['start_time']) . '–' . FmAttPro::hhmm((string) $x['end_time'])) . '</td><td class="muted small">' . $n . ' staf</td><td><div class="fm-att-acts">' . self::ibtn('sh-' . (int) $x['id'], 'edit', 'Edit') . self::ibtn('shx-' . (int) $x['id'], 'del', 'Padam') . '</div></td></tr>';
                }, $office)) : '') . '</tbody></table>' . '</section><section class="fm-ws-c"><div class="fm-ws-hd"><h3>Syif</h3><button type="button" class="btn" data-fm-open="sh-0">+ Syif baru</button></div>';
            $haveNames = array_map(static fn (array $r): string => mb_strtolower((string) $r['name']), $shifts);
            $missing = array_filter(FmAttPro::LEGACY_SHIFTS, static fn (array $l): bool => !in_array(mb_strtolower($l[0]), $haveNames, true));
            if ($missing) $h .= '<form method="post" action="attendance.php" class="fm-ws-seed">' . self::hid('tetapan', ['s' => $sec, 'do' => 'shift_seed']) . '<span class="muted small">' . count($missing) . ' syif sistem lama belum ada (Shift1 08:30–17:30 hingga Shift9 14:30–23:00).</span><button type="submit" class="ghost">Masukkan syif sistem lama</button></form>';
            $shiftForm = static function (array $s, string $kind = 's') use ($chk, $sec): string {
                return '<form method="post" action="attendance.php">' . self::hid('tetapan', ['s' => $sec, 'do' => 'shift', 'id' => (int) ($s['id'] ?? 0)])
                    . '<label>Jenis<select name="kind"><option value="o"' . ($kind === 'o' ? ' selected' : '') . '>Waktu pejabat</option><option value="s"' . ($kind === 's' ? ' selected' : '') . '>Syif</option></select></label><label>Nama<input name="name" maxlength="60" value="' . fe((string) ($s['name'] ?? '')) . '" required></label><div class="fm-btn-row"><label>Mula<input type="time" name="start_time" value="' . fe(FmAttPro::hhmm((string) ($s['start_time'] ?? '09:00'))) . '" required></label><label>Tamat<input type="time" name="end_time" value="' . fe(FmAttPro::hhmm((string) ($s['end_time'] ?? '18:00'))) . '" required></label></div>'
                    . '<div class="fm-btn-row"><label>Rehat (minit)<input name="break_min" inputmode="numeric" maxlength="3" value="' . fe((string) ($s['break_min'] ?? 60)) . '" required></label><label>Warna<input type="color" name="color" value="' . fe((string) ($s['color'] ?? '#e8b10b')) . '"></label></div>'
                    . $chk('active', (int) ($s['active'] ?? 1) === 1, 'Aktif') . '<div class="fm-btn-row"><button type="submit">Simpan</button>' . self::CLOSE . '</div></form>';
            };
            $dl .= self::dlg('sh-0', 'Syif baru', $shiftForm([], 's')) . self::dlg('ho-0', 'Waktu pejabat baru', $shiftForm([], 'o'));
            foreach ($shifts as $s) {
                $dl .= self::dlg('sh-' . (int) $s['id'], 'Edit ' . $s['name'], $shiftForm($s, FmAttPro::shiftKind($kinds, $s)));
                $dl .= self::dlg('shx-' . (int) $s['id'], 'Padam ' . $s['name'], '<form method="post" action="attendance.php">' . self::hid('tetapan', ['s' => $sec, 'do' => 'shift_del', 'id' => (int) $s['id']]) . '<p>Padam ini? Staf yang menggunakannya kembali ke waktu kerja umum.</p><div class="fm-btn-row"><button class="fm-btn-no" type="submit">Ya, padam</button>' . self::CLOSE . '</div></form>');
            }
            if (!$rota) $h .= '<p class="muted">Belum ada syif.</p>';
            else {
                $h .= '<table class="fm-list fm-ws-t"><tbody>';
                foreach ($rota as $s) {
                    $n = count(array_filter($astaff, static fn (array $a): bool => ($a['shift_id'] ?? null) === (int) $s['id'] || ((int) ($a['rot_start'] ?? 0) > 0 && in_array((int) $s['id'], $cycle, true))));
                    $h .= '<tr><td><span class="fm-rotchip" data-fm-style="background:' . fe((string) $s['color']) . '">' . fe((string) $s['name']) . '</span>' . ((int) $s['active'] === 1 ? '' : ' <span class="muted small">(tidak aktif)</span>') . '</td><td>' . fe(FmAttPro::hhmm((string) $s['start_time']) . '–' . FmAttPro::hhmm((string) $s['end_time'])) . '</td><td class="muted small">' . (in_array((int) $s['id'], $cycle, true) ? 'bergilir' : 'tetap') . ' · rehat ' . (int) $s['break_min'] . 'm</td><td class="muted small">' . $n . ' staf</td><td><div class="fm-att-acts">' . self::ibtn('sh-' . (int) $s['id'], 'edit', 'Edit syif') . self::ibtn('shx-' . (int) $s['id'], 'del', 'Padam syif') . '</div></td></tr>';
                }
                $h .= '</tbody></table>';
            }
            $h .= '</section></div><section class="fm-ws-c">';
            // Kitaran syif bergilir (minggu 1, 2, 3 ... berulang) dan jadual 6 minggu staf bergilir.
            $h .= '<h3>Kitaran bergilir <span class="muted small">· tech bertukar syif setiap minggu (Isnin–Ahad), kemudian ulang</span></h3>';
            if (!$shifts) $h .= '<p class="muted">Tambah syif dahulu dengan butang "+ Syif baru".</p>';
            else {
                $h .= '<form method="post" action="attendance.php">' . self::hid('tetapan', ['s' => $sec, 'do' => 'cycle']) . '<div class="fm-ws-cyc">';
                for ($i = 0; $i < FmAttPro::CYCLE_MAX; $i++) $h .= ($i ? '<span class="muted">→</span>' : '') . '<label>M' . ($i + 1) . '<select name="cycle[]"><option value="0">—</option>' . self::shiftOptionsPlain($rota, (int) ($cycle[$i] ?? 0), true) . '</select></label>';
                $h .= '<button type="submit">Simpan</button></div></form>';
            }
            $rot = array_filter($astaff, static fn (array $a): bool => (int) ($a['rot_start'] ?? 0) > 0);
            if ($cycle && $rot) {
                $mon = date('Y-m-d', strtotime('monday this week'));
                $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Staf</th>';
                for ($w = 0; $w < 6; $w++) $h .= '<th>' . fe(date('j/n', strtotime($mon . ' +' . $w . ' week'))) . '</th>';
                $h .= '</tr></thead><tbody>';
                foreach ($staff as $s) {
                    $uid = (int) $s['id'];
                    if (!isset($rot[$uid])) continue;
                    $h .= '<tr><td><strong>' . fe((string) $s['name']) . '</strong></td>';
                    for ($w = 0; $w < 6; $w++) {
                        $sid = FmAttPro::rotShiftId($cycle, (int) $rot[$uid]['rot_start'], date('Y-m-d', strtotime($mon . ' +' . $w . ' week')));
                        $sh = $sid !== null ? ($shifts[$sid] ?? null) : null;
                        $h .= '<td>' . ($sh ? '<span class="fm-rotchip" data-fm-style="background:' . fe((string) $sh['color']) . '" title="' . fe(FmAttPro::hhmm((string) $sh['start_time']) . '–' . FmAttPro::hhmm((string) $sh['end_time'])) . '">' . fe((string) $sh['name']) . '</span>' : '-') . '</td>';
                    }
                    $h .= '</tr>';
                }
                $h .= '</tbody></table></div><p class="muted small">Tukar syif untuk satu hari sahaja di Harian > Jadual.</p>';
            }
            $h .= '</section>';
        }
        if ($sec === 'staf') {
            $rotaS = array_filter($shifts, static fn (array $x): bool => FmAttPro::shiftKind($kinds, $x) !== 'o');
            $officeS = array_filter($shifts, static fn (array $x): bool => FmAttPro::shiftKind($kinds, $x) === 'o' && (int) $x['active'] === 1);
            $chkShift = static fn (array $list, array $on, string $lab): string => $list ? '<p class="muted small">' . $lab . '</p><div class="fm-chips">' . implode('', array_map(static fn (array $x): string => '<label class="fm-chip"><input type="checkbox" name="sshift[]" value="' . (int) $x['id'] . '"' . (in_array((int) $x['id'], $on, true) ? ' checked' : '') . '> ' . fe((string) $x['name'] . ' (' . FmAttPro::hhmm((string) $x['start_time']) . '–' . FmAttPro::hhmm((string) $x['end_time']) . ')') . '</label>', $list)) . '</div>' : '';
            $h .= $top() . $find;
            if (!$staff) $h .= '<p class="muted">Tiada staf.</p>';
            else {
                $h .= '<div class="fm-table-wrap"><table class="fm-list" id="fm-set-tbl"><thead><tr><th>Staf</th><th>Cawangan</th><th>Jenis</th><th>Syif</th><th>Hari kerja</th><th>Tindakan</th></tr></thead><tbody>';
                foreach ($staff as $s) {
                    $uid = (int) $s['id']; $a = $astaff[$uid] ?? ['shift_id' => null, 'work_days' => [], 'rot_start' => 0]; $rs = (int) ($a['rot_start'] ?? 0); $isTech = ($s['position'] ?? '') === 'technician'; $shf = $isTech ? array_filter($shifts, static fn (array $x): bool => FmAttPro::shiftKind($kinds, $x) !== 'o' || (int) $x['id'] === (int) ($a['shift_id'] ?? 0)) : $shifts;
                    $h .= '<tr><td><strong>' . fe((string) $s['name']) . '</strong></td><td>' . fe((string) ($s['branch_name'] ?? '-')) . '</td><td>' . ($rs > 0 ? 'Bergilir' : 'Tetap') . '</td><td>' . fe($rs > 0 ? 'Minggu ' . $rs . ' · ikut kitaran' : (!empty($a['shifts']) ? implode(', ', array_map(static fn (int $i): string => (string) ($shifts[$i]['name'] ?? '?'), $a['shifts'])) : ($a['shift_id'] !== null && isset($shifts[$a['shift_id']]) ? (string) $shifts[$a['shift_id']]['name'] : 'Waktu biasa'))) . '</td><td>' . fe($a['work_days'] ? implode(', ', array_map(static fn (int $i): string => mb_substr(FmAttPro::DAYS[$i], 0, 3), $a['work_days'])) : 'Ikut umum') . '</td><td>' . self::btn('ss-' . $uid, 'Edit') . '</td></tr>';
                    $dl .= self::dlg('ss-' . $uid, 'Jadual ' . $s['name'], '<form method="post" action="attendance.php">' . self::hid('tetapan', ['s' => $sec, 'do' => 'staff_sched', 'uid' => $uid])
                        . '<label>Jenis jadual<select name="rot"><option value="0"' . ($rs === 0 ? ' selected' : '') . '>' . ($isTech ? 'Tetap' : 'Waktu pejabat / tetap') . '</option>' . self::rotOptions(count($cycle), $rs) . '</select></label><label>' . ($isTech ? 'Syif tetap' : 'Waktu pejabat / syif tetap') . '<select name="shift">' . self::shiftOptions($shf, (int) ($a['shift_id'] ?? 0), false) . '</select></label>' . ($rotaS || $officeS ? '<p class="small">Syif / waktu dibenarkan (tanda satu atau lebih; sistem pilih yang paling hampir dengan waktu masuk staf)</p>' . ($isTech ? '' : $chkShift($officeS, $a['shifts'] ?? [], 'Waktu pejabat')) . $chkShift($rotaS, $a['shifts'] ?? [], $isTech ? '' : 'Syif') : '') . '<p class="small">Hari kerja (kosong = ikut tetapan umum)</p><div class="fm-btn-row">' . $dayChecks($a['work_days']) . '</div><div class="fm-btn-row"><button type="submit">Simpan</button>' . self::CLOSE . '</div></form>');
                }
                $h .= '</tbody></table></div>';
            }
        }
        if ($sec === 'lokasi') {
            $h .= $top('<button type="button" class="btn" data-fm-open="lc-0">+ Lokasi baru</button>') . '<div class="fm-gl-2"><div class="fm-gl-m">';
            $h .= '<div class="fm-map" data-fm-map data-goto data-pick="lc-map-0" data-locs="' . fe((string) json_encode($mapLocs)) . '" role="img" aria-label="Peta lokasi punch"></div><p class="muted small">Tekan pada peta untuk mengisi koordinat dalam borang lokasi baru. Peta dari OpenStreetMap.</p><p class="small" data-fm-map-msg role="status"></p></div>'
                . '<form method="post" action="attendance.php"><div class="fm-gl-t"><h3>Lokasi cawangan</h3><button type="button" class="fm-gl-n" data-fm-goto-all hidden>Papar semua di peta</button></div>' . self::hid('tetapan', ['do' => 'geo', 's' => $sec]) . '<div class="fm-gl"><div class="fm-gl-r fm-gl-h" aria-hidden="true"><span>Cawangan</span><span>Lokasi sekarang</span><span>Pautan Google Maps baharu</span><span>Radius (m)</span></div>';
            foreach ($geos as $b) {
                $id = $b['id']; $g = $b['geo']; $om = $old['map'][$id] ?? ''; $or = $old['radius'][$id] ?? null;
                $h .= '<div class="fm-gl-r" data-fm-goto' . ($g ? ' data-lat="' . $g['lat'] . '" data-lng="' . $g['lng'] . '" data-r="' . (int) $g['radius'] . '"' : '') . ' data-n="' . fe($b['name']) . '"><button type="button" class="fm-gl-n" title="Tunjuk di peta">' . fe($b['name']) . '</button><span class="' . ($g ? 'fm-gl-c' : 'fm-gl-c muted') . '">' . ($g ? fe(sprintf('%.6f, %.6f', $g['lat'], $g['lng'])) : 'Belum ditetapkan') . '</span>'
                    . '<input name="map[' . $id . ']" maxlength="500" autocomplete="off" placeholder="Pautan atau lat, long" value="' . fe(is_string($om) ? $om : '') . '" aria-label="Lokasi ' . fe($b['name']) . '">'
                    . '<input name="radius[' . $id . ']" inputmode="numeric" maxlength="4" value="' . fe(is_string($or) ? $or : (string) ($g['radius'] ?? FmClock::DEFAULT_RADIUS)) . '" aria-label="Radius ' . fe($b['name']) . ' (meter)"></div>';
            }
            $h .= '</div><p class="muted small">Staf hanya boleh Check In dalam radius cawangan sendiri. Guna pautan panjang yang ada pin; pautan pendek maps.app.goo.gl tidak boleh dibaca. Kosongkan untuk kekalkan lokasi sedia ada.</p><div class="fm-gk-save"><button type="submit">Simpan semua lokasi</button></div></form></div>'
                . '<h3>Lokasi tag tambahan</h3><p class="muted small">Ditambah kepada lokasi cawangan staf berkenaan, atau semua staf jika tiada cawangan dipilih.</p>';
            $bo = static function (array $branches, int $sel): string { $o = '<option value="0">Semua cawangan</option>'; foreach ($branches as $b) $o .= '<option value="' . (int) $b['id'] . '"' . ((int) $b['id'] === $sel ? ' selected' : '') . '>' . fe((string) $b['name']) . '</option>'; return $o; };
            $locForm = static function (array $l) use ($chk, $bo, $branches, $sec): string {
                $id = (int) ($l['id'] ?? 0);
                return '<form method="post" action="attendance.php">' . self::hid('tetapan', ['s' => $sec, 'do' => 'loc', 'id' => $id])
                    . '<label>Nama<input name="name" maxlength="60" value="' . fe((string) ($l['name'] ?? '')) . '" required></label>'
                    . '<label>Pautan Google Maps / koordinat' . ($id > 0 ? ' (kosong = kekalkan)' : '') . '<input id="lc-map-' . $id . '" name="map" maxlength="500" autocomplete="off"' . ($id > 0 ? '' : ' required') . '></label>'
                    . ($id > 0 ? '<p class="muted small">Sekarang: ' . fe(sprintf('%.6f, %.6f', (float) $l['lat'], (float) $l['lng'])) . '</p>' : '')
                    . '<div class="fm-btn-row"><label>Radius (m)<input name="radius" inputmode="numeric" maxlength="4" value="' . (int) ($l['radius_m'] ?? 100) . '" required></label><label>Cawangan<select name="branch">' . $bo($branches, (int) ($l['branch_id'] ?? 0)) . '</select></label></div>'
                    . $chk('active', (int) ($l['active'] ?? 1) === 1, 'Aktif') . '<div class="fm-btn-row"><button type="submit">Simpan</button>' . self::CLOSE . '</div></form>';
            };
            $dl .= self::dlg('lc-0', 'Lokasi baru', $locForm([]));
            if (!$locs) $h .= '<p class="muted">Belum ada lokasi tag. Staf menggunakan lokasi cawangan sahaja.</p>';
            else {
                $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Lokasi</th><th>Koordinat</th><th>Radius</th><th>Cawangan</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>';
                $bn = []; foreach ($branches as $b) $bn[(int) $b['id']] = (string) $b['name'];
                foreach ($locs as $l) {
                    $lid = (int) $l['id'];
                    $h .= '<tr><td><strong>' . fe((string) $l['name']) . '</strong></td><td>' . fe(sprintf('%.6f, %.6f', (float) $l['lat'], (float) $l['lng'])) . '</td><td>' . (int) $l['radius_m'] . ' m</td><td>' . fe($l['branch_id'] === null ? 'Semua' : ($bn[(int) $l['branch_id']] ?? '-')) . '</td><td>' . ((int) $l['active'] === 1 ? 'Aktif' : 'Tidak aktif') . '</td><td><div class="fm-att-acts">' . self::btn('lc-' . $lid, 'Edit') . self::btn('lcx-' . $lid, 'Padam') . '</div></td></tr>';
                    $dl .= self::dlg('lc-' . $lid, 'Edit ' . $l['name'], $locForm($l));
                    $dl .= self::dlg('lcx-' . $lid, 'Padam ' . $l['name'], '<form method="post" action="attendance.php">' . self::hid('tetapan', ['s' => $sec, 'do' => 'loc_del', 'id' => $lid]) . '<p>Padam lokasi ini? Staf yang memilihnya hanya dengan lokasi ini tidak boleh Check In sehingga dipilih semula.</p><div class="fm-btn-row"><button class="fm-btn-no" type="submit">Ya, padam</button>' . self::CLOSE . '</div></form>');
                }
                $h .= '</tbody></table></div>';
            }
        }
        if ($sec === 'lokasi-staf') {
            $h .= $top() . '<p class="muted small">Lalai: lokasi cawangan staf + lokasi tag cawangan itu. Pilih "Lokasi dipilih sahaja" atau "Bebas lokasi" bagi staf tertentu (GPS tetap direkod semasa punch).</p>' . $find;
            if (!$staff) $h .= '<p class="muted">Tiada staf.</p>';
            else {
                $h .= '<div class="fm-table-wrap"><table class="fm-list" id="fm-set-tbl"><thead><tr><th>Staf</th><th>Mod</th><th>Lokasi</th><th>Tindakan</th></tr></thead><tbody>';
                $ln = []; foreach ($locs as $l) $ln[(int) $l['id']] = (string) $l['name'];
                foreach ($staff as $s) {
                    $uid = (int) $s['id']; $m = $sloc[$uid] ?? ['mode' => 'default', 'ids' => []];
                    $h .= '<tr><td><strong>' . fe((string) $s['name']) . '</strong></td><td>' . fe(FmAttPro::LOC_MODES[$m['mode']] ?? $m['mode']) . '</td><td>' . fe($m['mode'] === 'custom' ? implode(', ', array_map(static fn (int $i): string => $ln[$i] ?? '(dipadam)', $m['ids'])) : '-') . '</td><td>' . self::btn('sl-' . $uid, 'Edit') . '</td></tr>';
                    $cb = '';
                    foreach ($locs as $l) $cb .= '<label class="fm-chip"><input type="checkbox" name="locs[]" value="' . (int) $l['id'] . '"' . (in_array((int) $l['id'], $m['ids'], true) ? ' checked' : '') . '> ' . fe((string) $l['name']) . '</label>';
                    $mo = ''; foreach (FmAttPro::LOC_MODES as $k => $lab) $mo .= '<option value="' . $k . '"' . ($m['mode'] === $k ? ' selected' : '') . '>' . fe($lab) . '</option>';
                    $dl .= self::dlg('sl-' . $uid, 'Lokasi ' . $s['name'], '<form method="post" action="attendance.php">' . self::hid('tetapan', ['s' => $sec, 'do' => 'staff_loc', 'uid' => $uid]) . '<label>Mod<select name="mode">' . $mo . '</select></label><p class="small">Lokasi (untuk "Lokasi dipilih sahaja")</p><div class="fm-btn-row">' . ($cb === '' ? '<span class="muted">Belum ada lokasi tag.</span>' : $cb) . '</div><div class="fm-btn-row"><button type="submit">Simpan</button>' . self::CLOSE . '</div></form>');
                }
                $h .= '</tbody></table></div>';
            }
        }
        if ($sec === 'cuti') {
            $stLab = static fn (array $l): string => $l ? implode(', ', array_map(static fn (string $c): string => FmAttPro::STATES[$c] ?? $c, $l)) : 'Semua negeri';
            $stBoxes = static function (array $on): string {
                $o = '<fieldset class="fm-chips"><legend class="small muted">Negeri</legend>';
                foreach (FmAttPro::STATES as $c => $n) $o .= '<label class="fm-chip"><input type="checkbox" name="st[]" value="' . $c . '"' . (!$on || in_array($c, $on, true) ? ' checked' : '') . '> ' . fe($n) . '</label>';
                return $o . '</fieldset>';
            };
            $h .= $top('<div class="fm-btn-row"><form method="post" action="attendance.php">' . self::hid('tetapan', ['s' => $sec, 'do' => 'holiday_seed']) . '<button type="submit" class="btn ghost">Muat cuti umum 2027</button></form><button type="button" class="btn" data-fm-open="ph-add">+ Tambah</button></div>');
            $phForm = static fn (string $day, string $name, string $kind, array $on) => '<form method="post" action="attendance.php">' . self::hid('tetapan', ['s' => $sec, 'do' => 'holiday', 'old' => $day])
                . '<label>Tarikh<input type="date" name="day" value="' . fe($day) . '" required></label><label>Nama<input name="name" maxlength="80" value="' . fe($name) . '" required></label><label>Jenis<select name="kind"><option value="umum">Cuti umum</option><option value="syarikat"' . ($kind === 'syarikat' ? ' selected' : '') . '>Cuti syarikat</option></select></label>' . $stBoxes($on) . '<div class="fm-btn-row"><button type="submit">Simpan</button>' . self::CLOSE . '</div></form>';
            $dl .= self::dlg('ph-add', 'Tambah cuti', $phForm('', '', 'umum', []));
            // negeri setiap cawangan: menentukan cuti khusus negeri yang mana dikira bagi staf cawangan itu
            $bf = '<form class="panel fm-card fm-bst-f" method="post" action="attendance.php">' . self::hid('tetapan', ['s' => $sec, 'do' => 'branch_states']) . '<p class="small muted">Negeri setiap cawangan. Cuti khusus negeri hanya dikira bagi staf cawangan di negeri itu. Cawangan tanpa negeri mendapat semua cuti.</p><div class="fm-bst">';
            foreach ($branches as $b) {
                $bid = (int) ($b['id'] ?? 0); if ($bid <= 0) continue;
                $bf .= '<label><span>' . fe((string) ($b['name'] ?? '')) . '</span><select name="bs[' . $bid . ']"><option value="">Tiada negeri</option>';
                foreach (FmAttPro::STATES as $c => $n) $bf .= '<option value="' . $c . '"' . (($bst[$bid] ?? '') === $c ? ' selected' : '') . '>' . fe($n) . '</option>';
                $bf .= '</select></label>';
            }
            $h .= $bf . '</div><div class="fm-btn-row"><button type="submit">Simpan</button></div></form>';
            if (!$holidays) $h .= '<p class="muted">Tiada cuti dalam tempoh ini.</p>';
            else {
                $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Tarikh</th><th>Nama</th><th>Jenis</th><th>Negeri</th><th>Tindakan</th></tr></thead><tbody>';
                foreach ($holidays as $day => $p) {
                    $h .= '<tr><td>' . fe(date('d/m/Y', strtotime((string) $day))) . '</td><td>' . fe($p['name']) . '</td><td>' . ($p['kind'] === 'umum' ? 'Cuti umum' : 'Cuti syarikat') . '</td><td>' . fe($stLab($hst[$day] ?? [])) . '</td><td>' . '<div class="fm-att-acts">' . self::ibtn('phe-' . $day, 'edit', 'Edit ' . $p['name']) . self::ibtn('phx-' . $day, 'del', 'Padam ' . $p['name']) . '</div></td></tr>';
                    $dl .= self::dlg('phe-' . $day, 'Edit cuti', $phForm((string) $day, (string) $p['name'], (string) $p['kind'], $hst[$day] ?? []));
                    $dl .= self::dlg('phx-' . $day, 'Padam cuti?', '<form method="post" action="attendance.php">' . self::hid('tetapan', ['s' => $sec, 'do' => 'holiday_del', 'day' => $day]) . '<div class="fm-warn-b">' . self::WARN . '<div><p><strong>' . fe($p['name']) . '</strong><br>' . fe(date('d/m/Y', strtotime((string) $day))) . ' · ' . ($p['kind'] === 'umum' ? 'Cuti umum' : 'Cuti syarikat') . '</p><p class="small">Selepas dipadam, tarikh ini tidak lagi dikira sebagai cuti dalam kehadiran, OT dan gaji.</p></div></div><div class="fm-btn-row"><button class="fm-btn-no" type="submit">Ya, padam</button>' . self::CLOSE . '</div></form>');
                }
                $h .= '</tbody></table></div>';
            }
        }
        return $h . '</section>' . $dl;
    }

    // ---------- Staf: Rekod Saya ----------
    public static function rekod(array $days, array $sum, string $month, string $notice, string $error): string
    {
        $h = '<div class="row"><h2>Rekod saya</h2></div>' . self::notice($notice, $error)
            . '<form class="panel fm-card inline" method="get" action="attendance.php"><input type="hidden" name="t" value="rekod"><label>Bulan<input type="month" name="m" value="' . fe($month) . '" max="' . date('Y-m') . '" required></label><button type="submit">Papar</button></form>'
            . '<p class="fm-chips"><span class="fm-chip">Hadir: <strong>' . $sum['present'] . '</strong></span><span class="fm-chip">Tidak hadir: <strong>' . $sum['absent'] . '</strong></span><span class="fm-chip">Lewat: <strong>' . $sum['lateCount'] . '</strong> (' . fe(FmAttPro::fmtMin($sum['lateMin'])) . ')</span><span class="fm-chip">OT: <strong>' . fe(FmAttPro::fmtMin($sum['otMin'])) . '</strong></span><span class="fm-chip">Jam kerja: <strong>' . fe(FmAttPro::fmtMin($sum['workedMin'])) . '</strong></span></p>'
            . '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Tarikh</th><th>Jadual</th><th>Masuk</th><th>Keluar</th><th>Kerja</th><th>Lewat</th><th>OT</th><th>Status</th></tr></thead><tbody>';
        foreach (array_reverse($days) as $d) {
            if ($d['future'] && !$d['present']) continue;
            $h .= '<tr><td>' . fe(FmAttPro::DAYS[(int) date('w', strtotime($d['key']))] . ' ' . date('d/m', strtotime($d['key']))) . '</td><td>' . fe(FmAttPro::schedText($d['sched'])) . '</td><td>' . self::timeOf($d['firstIn']) . '</td><td>' . self::timeOf($d['lastOut']) . '</td><td>' . ($d['present'] ? fe(FmAttPro::fmtMin($d['worked'])) : '-') . '</td><td>' . ($d['lateRaw'] > 0 ? fe(FmAttPro::fmtMin($d['lateRaw'])) . ($d['lateExcused'] ? ' (dimaafkan)' : '') : '-') . '</td><td>' . fe(self::otText($d)) . '</td><td>' . self::status($d) . '</td></tr>';
        }
        return $h . '</tbody></table></div>';
    }

    // ---------- Staf: Tuntut punch ----------
    public static function tuntut(array $reqs, string $notice, string $error, array $in = []): string
    {
        $ks = '';
        foreach (FmAttPro::KINDS as $k => $l) $ks .= '<option value="' . $k . '"' . (($in['kind'] ?? '') === $k ? ' selected' : '') . '>' . fe($l) . '</option>';
        $h = '<div class="row"><h2>Tuntut punch tertinggal</h2></div>' . self::notice($notice, $error)
            . '<form class="panel fm-card" method="post" action="attendance.php">' . self::hid('tuntut', ['do' => 'req_new']) . '<p class="muted small">Terlupa Check In / Check Out / Rest? Hantar tuntutan dalam 14 hari lepas. Owner akan semak sebelum rekod dimasukkan.</p>'
            . '<div class="fm-btn-row"><label>Jenis<select name="kind">' . $ks . '</select></label><label>Tarikh<input type="date" name="day" value="' . fe((string) ($in['day'] ?? '')) . '" max="' . date('Y-m-d') . '" min="' . date('Y-m-d', strtotime('-14 days')) . '" required></label><label>Masa<input type="time" name="time" value="' . fe((string) ($in['time'] ?? '')) . '" required></label></div>'
            . '<label>Sebab<input name="reason" maxlength="255" value="' . fe((string) ($in['reason'] ?? '')) . '" required></label><div class="fm-btn-row"><button type="submit">Hantar tuntutan</button></div></form><h3>Tuntutan saya</h3>';
        if (!$reqs) return $h . '<p class="muted">Tiada tuntutan.</p>';
        $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Jenis</th><th>Masa</th><th>Sebab</th><th>Status</th></tr></thead><tbody>';
        foreach ($reqs as $r) {
            $pill = ['pending' => '<span class="fm-pill fm-st">Menunggu</span>', 'approved' => '<span class="fm-pill fm-st fm-st-approved">Lulus</span>', 'rejected' => '<span class="fm-pill fm-st fm-st-rejected">Ditolak</span>'][$r['status']] ?? '';
            $h .= '<tr><td>' . fe(FmAttPro::KINDS[$r['kind']] ?? $r['kind']) . '</td><td>' . fe(date('d/m/Y H:i', strtotime((string) $r['at_time']))) . '</td><td>' . fe((string) $r['reason']) . ($r['review_note'] ? '<br><span class="muted small">' . fe((string) $r['review_note']) . '</span>' : '') . '</td><td>' . $pill . '</td></tr>';
        }
        return $h . '</tbody></table></div>';
    }

    private static function leaveName(?string $c): string
    {
        return $c === null ? '' : (class_exists('FmLeaves') ? (FmLeaves::CATS[$c] ?? $c) : $c);
    }

    // ---------- Owner: Papan langsung ----------
    public static function papan(array $board, string $today, int $pending, array $holiday = [], array $branches = [], int $branch = 0, string $st = '', string $q = ''): string
    {
        // Kad ringkasan ialah penapis status: kiraan ikut cawangan dan carian, tekan sekali lagi untuk buang.
        $groups = ['kerja' => ['Sedang bekerja', 'ok', ['kerja']], 'rehat' => ['Rehat', 'pur', ['rehat']], 'balik' => ['Sudah balik', 'blue', ['balik']], 'belum' => ['Belum punch', 'bad', ['tiada', 'belum']], 'lewat' => ['Lewat hari ini', 'warn', []], 'cuti' => ['Cuti / rehat', 'none', ['cuti', 'umum', 'off']]];
        if (!isset($groups[$st])) $st = '';
        $in = static fn (array $b, string $g): bool => $g === 'lewat' ? $b['d']['late'] > 0 : in_array($b['st'], $groups[$g][2], true);
        $any = (bool) $board;
        $board = array_values(array_filter($board, static fn (array $b): bool => FmAttPro::nameMatch($b['s'], $q)));
        $url = static fn (string $s): string => fe('attendance.php?' . http_build_query(['t' => 'papan'] + array_filter(['branch' => $branch, 'st' => $s, 'q' => $q])));
        $tiles = '';
        foreach ($groups as $g => [$l, $c]) $tiles .= '<a class="fm-tile fm-tile-' . $c . ($g === $st ? ' fm-tile-on" aria-current="true' : '') . '" href="' . $url($g === $st ? '' : $g) . '" title="' . ($g === $st ? 'Tunjuk semua staf' : 'Tunjuk ' . fe($l) . ' sahaja') . '"><span>' . fe($l) . '</span><strong>' . count(array_filter($board, static fn (array $b): bool => $in($b, $g))) . '</strong></a>';
        if ($st !== '') $board = array_values(array_filter($board, static fn (array $b): bool => $in($b, $st)));
        $h = '<div class="fm-abd" data-fm-reload="60"><section class="fm-apanel"><div class="fm-ahead"><div><h2>' . fe(FmAttPro::DAYS[(int) date('w', strtotime($today))] . ', ' . date('d/m', strtotime($today))) . '</h2>'
            . '<p class="muted small">Dikemas kini ' . fe(date('g:i A')) . ' &middot; auto setiap minit' . ($holiday ? ' &middot; ' . fe($holiday['name']) : '') . '</p></div><a class="btn ghost" href="' . $url($st) . '" aria-label="Muat semula" title="Muat semula">&#8635;</a></div>'
            . '<div class="fm-tiles">' . $tiles . '</div>';
        if ($pending > 0) $h .= '<p class="notice"><a href="attendance.php?t=lulus">' . $pending . ' tuntutan punch menunggu kelulusan &rarr; Kelulusan</a></p>';
        $bo = '<option value="0">Semua cawangan</option>';
        foreach ($branches as $b) $bo .= '<option value="' . (int) $b['id'] . '"' . ((int) $b['id'] === $branch ? ' selected' : '') . '>' . fe((string) $b['name']) . '</option>';
        $h .= '</section><section class="fm-apanel"><div class="fm-bf"><h3>' . ($st !== '' ? fe($groups[$st][0]) : 'Staf') . ' <span class="muted">' . count($board) . '</span></h3><form method="get" action="attendance.php" data-fm-auto><input type="hidden" name="t" value="papan">' . ($st !== '' ? '<input type="hidden" name="st" value="' . $st . '">' : '')
            . '<input type="search" name="q" value="' . fe($q) . '" maxlength="60" placeholder="Cari nama staf..." aria-label="Cari nama staf"><select name="branch" aria-label="Cawangan">' . $bo . '</select><button type="submit">Papar</button>' . ($st !== '' || $q !== '' || $branch > 0 ? '<a class="btn ghost" href="attendance.php?t=papan">Reset</a>' : '') . '</form></div>';
        if (!$board) return $h . '<p class="muted">' . ($any || $branch > 0 ? 'Tiada staf sepadan dengan penapis ini.' : 'Belum ada staf.') . '</p></section></div>';
        $order = ['tiada', 'kerja', 'rehat', 'belum', 'balik', 'cuti', 'umum', 'off'];
        usort($board, static fn (array $a, array $b): int => array_search($a['st'], $order, true) <=> array_search($b['st'], $order, true) ?: strcmp((string) $a['s']['name'], (string) $b['s']['name']));
        $h .= '<div class="fm-bcards">';
        $tm = static fn (array $e): string => fe(date('g:i A', strtotime((string) $e['at_time'])));
        foreach ($board as $b) {
            $d = $b['d']; $sc = $d['sched']; [$lab, $cls] = self::BOARD[$b['st']];
            $dot = match ($b['st']) { 'kerja' => 'ok', 'rehat' => 'pur', 'balik' => 'blue', 'tiada' => 'bad', default => 'none' };
            $hrs = in_array($sc['type'], ['ph', 'rest'], true) ? '' : sprintf(' &middot; %02d:%02d&ndash;%02d:%02d', intdiv($sc['start'], 60), $sc['start'] % 60, intdiv($sc['end'], 60), $sc['end'] % 60);
            $h .= '<a class="fm-bcard" href="attendance.php?t=harian&amp;d=' . fe($today) . '#st-' . (int) $b['s']['id'] . '"><i class="fm-adot fm-adot-' . $dot . '"></i><div class="fm-bbody"><div class="fm-bname"><strong>' . fe((string) $b['s']['name']) . '</strong><span class="muted">' . $hrs . '</span></div><div class="fm-bline"><span class="fm-pill fm-st fm-bd-' . ($cls ?: 'none') . '">' . fe($lab) . ($b['st'] === 'cuti' ? ' &middot; ' . fe(self::leaveName($d['leave'])) : '') . '</span>'
                . ($d['firstIn'] !== null ? '<b>Masuk ' . $tm($d['firstIn']) . '</b>' : '')
                . ($b['st'] === 'balik' && $d['lastOut'] !== null ? '<b>Balik ' . $tm($d['lastOut']) . '</b>' : '')
                . ($d['late'] > 0 ? '<span class="fm-pill fm-st fm-bd-bad">Lewat ' . fe(FmAttPro::fmtMin($d['late'])) . '</span>' : '') . '</div></div><span class="fm-bgo" aria-hidden="true">&rsaquo;</span></a>';
        }
        return $h . '</div></section></div>';
    }

    // ---------- Owner: Kalendar ----------
    private static function cell(array $d): array
    {
        $ot = $d['ot'] > 0 ? '+' : '';
        if ($d['leave'] !== null && !$d['present']) return [in_array($d['leave'], FmAttPro::UNPAID_LEAVE, true) || !empty($d['leaveX']) ? 'TG' : 'CT', 'c-cuti', self::leaveName($d['leave'])];
        if ($d['present']) {
            if ($d['open'] && $d['key'] < date('Y-m-d')) return ['?' . $ot, 'c-warn', 'Tiada punch balik'];
            if ($d['type'] === 'ph') return ['H' . $ot, 'c-umum', 'Kerja cuti umum'];
            if ($d['type'] === 'rest') return ['H' . $ot, 'c-rest', 'Kerja hari rehat'];
            return [($d['late'] ? 'L' : 'H') . $ot, $d['late'] ? 'c-late' : 'c-ok', $d['late'] ? 'Lewat ' . FmAttPro::fmtMin($d['late']) : 'Hadir'];
        }
        if ($d['type'] === 'ph') return ['CU', 'c-umum', (string) ($d['sched']['ph']['name'] ?? 'Cuti umum')];
        if ($d['type'] === 'rest') return ['·', 'c-rest', 'Hari rehat'];
        if ($d['future']) return ['', '', ''];
        return ['X', 'c-abs', 'Tidak hadir'];
    }

    public static function kalendar(array $staff, array $ctx, array $events, string $month, string $notice = '', array $adv = []): string
    {
        [$a, $b] = FmAttPro::monthRange($month);
        $head = '';
        for ($k = $a; $k < $b; $k = FmAttPro::nextDay($k)) $head .= '<th class="' . (isset($ctx['holidays'][$k]) ? 'c-umum ' : '') . ($k === date('Y-m-d') ? 'td' : '') . '" title="' . fe((string) ($ctx['holidays'][$k]['name'] ?? '')) . '">' . (int) substr($k, 8) . '<br><span>' . fe(mb_substr(FmAttPro::DAYS[(int) date('w', strtotime($k))], 0, 1)) . '</span></th>';
        $rows = '';
        foreach ($staff as $s) {
            $days = FmAttPro::computeDays($ctx, $events, (int) $s['id'], $a, $b);
            $sum = FmAttPro::summarize($days);
            $cells = '';
            foreach ($days as $d) {
                [$t, $cls, $tip] = self::cell($d);
                $cells .= '<td class="' . $cls . ($d['key'] === date('Y-m-d') ? ' td' : '') . '" title="' . fe(date('d/m', strtotime($d['key'])) . ' · ' . $tip) . '">' . ($d['key'] <= date('Y-m-d') ? '<a href="attendance.php?t=harian&amp;d=' . fe($d['key']) . '">' . fe($t === '' ? "\u{a0}" : $t) . '</a>' : '') . '</td>';
            }
            $rows .= '<tr><th class="nm" title="' . fe((string) $s['name']) . '"><div><b>' . fe((string) $s['name']) . '</b><small>' . $sum['present'] . 'H ' . $sum['lateCount'] . 'L ' . $sum['absent'] . 'X</small></div></th>' . $cells . '</tr>';
        }
        $hol = '';
        foreach ($ctx['holidays'] as $k => $p) $hol .= '<span class="fm-chip">' . (int) substr($k, 8) . ' · ' . fe($p['name']) . '</span>';
        $prev = date('Y-m', strtotime($a . ' -1 month')); $next = substr($b, 0, 7);
        $link = static fn (string $m, string $l, string $t): string => '<a class="btn ghost" title="' . $t . '" aria-label="' . $t . '" href="attendance.php?t=kalendar&amp;m=' . fe($m) . '">' . $l . '</a>';
        return '<div class="row"><h2>Kalendar kehadiran</h2></div>' . self::notice($notice, '')
            . '<div class="fm-hbar"><form method="get" action="attendance.php" data-fm-auto><input type="hidden" name="t" value="kalendar">' . $link($prev, '&lsaquo;', 'Bulan sebelum')
            . '<input type="month" name="m" aria-label="Bulan" value="' . fe($month) . '" max="' . date('Y-m') . '" required>' . ($next <= date('Y-m') ? $link($next, '&rsaquo;', 'Bulan berikut') : '') . '<button type="submit">Papar</button></form>'
            . '<p class="fm-chips fm-legend"><span class="c-ok">H Hadir</span><span class="c-late">L Lewat</span><span class="c-abs">X Tidak hadir</span><span class="c-warn">? Tiada punch balik</span><span class="c-cuti">CT/TG Cuti</span><span class="c-umum">CU Cuti umum</span><span class="c-rest">· Rehat</span><span>+ OT</span></p></div>'
            . '<div class="fm-table-wrap fm-calwrap"><table class="fm-cal"><thead><tr><th class="nm">Staf</th>' . $head . '</tr></thead><tbody>' . ($rows ?: '<tr><td>Tiada staf.</td></tr>') . '</tbody></table></div>'
            . '<p class="muted small">Tekan petak untuk lihat atau betulkan rekod hari itu.</p>' . ($hol !== '' ? '<p class="fm-chips">' . $hol . '</p>' : '')
            . self::kalendarCuti($staff, $ctx) . self::kalendarAdvance($adv);
    }

    private static function kalendarCuti(array $staff, array $ctx): string
    {
        $nm = [];
        foreach ($staff as $s) $nm[(int) $s['id']] = (string) $s['name'];
        $rows = '';
        foreach ($ctx['leaves'] as $k => $cat) {
            [$uid, $day] = explode('|', (string) $k, 2);
            if (!isset($nm[(int) $uid])) continue;
            $rows .= '<tr><td>' . fe($nm[(int) $uid]) . '</td><td><span class="fm-pill fm-st fm-bd-' . (in_array($cat, FmAttPro::UNPAID_LEAVE, true) ? 'bad' : 'blue') . '">' . fe(self::leaveName($cat)) . '</span></td><td>' . fe(FmAttPro::DAYS[(int) date('w', strtotime($day))] . ', ' . date('j/n', strtotime($day))) . '</td><td>1</td></tr>';
        }
        return '<h3>Kalendar cuti</h3>' . ($rows === '' ? '<p class="muted">Tiada cuti diluluskan bulan ini.</p>' : '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Staf</th><th>Jenis</th><th>Tarikh</th><th>Hari</th></tr></thead><tbody>' . $rows . '</tbody></table></div>');
    }

    /** @param array{months:list<string>,rows:list<array{name:string,v:list<float>}>} $adv */
    private static function kalendarAdvance(array $adv): string
    {
        if (!$adv || !$adv['rows']) return '<h3>Kalendar advance (potongan gaji)</h3><p class="muted">Tiada potongan advance atau pinjaman.</p>';
        $h = '<h3>Kalendar advance (potongan gaji)</h3><div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Staf</th>';
        foreach ($adv['months'] as $m) $h .= '<th>' . fe(substr($m, 5) . '/' . substr($m, 2, 2)) . '</th>';
        $h .= '</tr></thead><tbody>';
        foreach ($adv['rows'] as $r) {
            $h .= '<tr><td>' . fe($r['name']) . '</td>';
            foreach ($r['v'] as $v) $h .= '<td>' . ($v > 0 ? self::rm($v) : '-') . '</td>';
            $h .= '</tr>';
        }
        return $h . '</tbody></table></div>';
    }

    // ---------- carta SVG (tiada gaya sebaris) ----------
    private static function monthBars(array $months, string $key, int $target, string $label): string
    {
        $svg = '<svg class="fm-kp-svg" viewBox="0 0 120 64" role="img" aria-label="' . fe($label) . '"><line class="fm-kp-tg" x1="0" x2="120" y1="' . (50 - $target * 0.46) . '" y2="' . (50 - $target * 0.46) . '"/>';
        $x = '';
        foreach ($months as $i => $mm) {
            $v = $mm['met'][$key];
            $hgt = $v === null ? 0 : $v * 0.46;
            $ok = $v !== null && $v >= $target;
            $px = 4 + $i * 19;
            $svg .= '<rect class="' . ($v === null ? 'fm-kp-na' : ($ok ? 'fm-kp-ok' : 'fm-kp-no')) . '" x="' . $px . '" y="' . round(50 - $hgt, 2) . '" width="13" height="' . round($hgt, 2) . '" rx="2"><title>' . fe(self::MON[(int) substr($mm['m'], 5) - 1] . ' ' . substr($mm['m'], 0, 4) . ': ' . ($v === null ? 'tiada hari kerja' : $v . '%') . ' (sasaran ' . $target . '%)') . '</title></rect>'
                . '<text class="fm-kp-t" x="' . ($px + 6.5) . '" y="' . round(48 - $hgt, 2) . '" text-anchor="middle">' . ($v === null ? '–' : $v) . '</text><text class="fm-kp-m" x="' . ($px + 6.5) . '" y="60" text-anchor="middle">' . fe(self::MON[(int) substr($mm['m'], 5) - 1]) . '</text>';
        }
        return '<div class="fm-kp-chart"><p class="muted small">' . fe($label) . ' · sasaran ' . $target . '%</p>' . $svg . '</svg></div>';
    }

    public static function kpiSection(array $months, array $t, string $title = 'KPI Kehadiran Saya'): string
    {
        $cur = $months[count($months) - 1]; $m = $cur['met']; $ps = FmAttPro::kpiPass($m, $t);
        $hit = count(array_filter($ps, static fn ($v): bool => $v === true)); $all = count(array_filter($ps, static fn ($v): bool => $v !== null));
        $card = static function (string $l, string $val, ?bool $pass, string $tg) {
            return '<div class="fm-kp-c"><small>' . fe($l) . '</small><strong>' . fe($val) . '</strong><small>Sasaran: ' . fe($tg) . '</small><span class="fm-pill fm-st ' . ($pass === null ? '' : ($pass ? 'fm-st-approved' : 'fm-st-rejected')) . '">' . ($pass === null ? 'Belum ada data' : ($pass ? 'Capai sasaran' : 'Belum capai')) . '</span></div>';
        };
        return '<section class="panel fm-card"><div class="row"><h3>' . fe($title) . ' · ' . fe(self::MON[(int) substr($cur['m'], 5) - 1] . ' ' . substr($cur['m'], 0, 4)) . '</h3><span class="fm-chip">' . $hit . '/' . $all . ' sasaran dicapai</span></div><div class="fm-kp-cards">'
            . $card('Kehadiran', $m['attend'] === null ? '–' : $m['attend'] . '%', $ps['attend'], '≥ ' . $t['attend'] . '%') . $card('Tepat masa', $m['ontime'] === null ? '–' : $m['ontime'] . '%', $ps['ontime'], '≥ ' . $t['ontime'] . '%')
            . $card('Lewat', $m['late'] . ' kali', $ps['late'], '≤ ' . $t['late'] . ' kali') . $card('Tidak hadir', rtrim(rtrim(number_format($m['absent'], 1), '0'), '.') . ' hari', $ps['absent'], '≤ ' . rtrim(rtrim(number_format((float) $t['absent'], 1), '0'), '.') . ' hari') . '</div>'
            . '<div class="fm-kp-2">' . self::monthBars($months, 'attend', $t['attend'], 'Kehadiran 6 bulan (%)') . self::monthBars($months, 'ontime', $t['ontime'], 'Tepat masa 6 bulan (%)') . '</div>'
            . '<p class="muted small">Kehadiran = hari hadir ÷ hari kerja (tolak cuti diluluskan). Tepat masa = hari hadir tanpa lewat. Sasaran ditetapkan owner.</p></section>';
    }

    // ---------- Owner: Grafik ----------
    public static function grafik(array $rows, array $trend, array $t, string $month, string $notice, string $error, array $short): string
    {
        $base = array_sum(array_column($rows, 'base')); $hadir = array_sum(array_column($rows, 'hadir')); $tiada = array_sum(array_column($rows, 'tiada'));
        $lateN = array_sum(array_map(static fn (array $r): int => $r['sum']['lateCount'], $rows)); $lateM = array_sum(array_map(static fn (array $r): int => $r['sum']['lateMin'], $rows)); $otM = array_sum(array_map(static fn (array $r): int => $r['sum']['otPaidMin'], $rows));
        $rate = $base ? (int) round($hadir / $base * 100) : 0;
        $kpiOk = count(array_filter($rows, static fn (array $r): bool => $r['kAll'] > 0 && $r['kHit'] === $r['kAll']));
        $h = '<div class="row"><h2>Grafik kehadiran</h2></div>' . self::notice($notice, $error)
            . '<div class="fm-hbar"><form method="get" action="attendance.php" data-fm-auto><input type="hidden" name="t" value="grafik"><input type="month" name="m" aria-label="Bulan" value="' . fe($month) . '" max="' . date('Y-m') . '" required><button type="submit">Papar</button></form>'
            . '<p class="fm-chips"><span class="fm-chip">Kadar kehadiran: <strong>' . ($base ? $rate . '%' : '–') . '</strong> (' . $hadir . '/' . $base . ' hari)</span><span class="fm-chip">Tidak hadir: <strong>' . $tiada . '</strong> hari</span><span class="fm-chip">Lewat: <strong>' . $lateN . '</strong> kali · ' . fe(FmAttPro::fmtMin($lateM)) . '</span><span class="fm-chip">OT dibayar: <strong>' . fe(FmAttPro::fmtMin($otM)) . '</strong></span></p></div>';
        $h .= '<section class="panel fm-card"><h3>Kehadiran ikut staf</h3><p class="fm-chips fm-legend"><span class="c-ok">Hadir</span><span class="c-cuti">Cuti</span><span class="c-abs">Tidak hadir</span></p>';
        if (!$rows) $h .= '<p class="muted">Belum ada staf.</p>';
        foreach ($rows as $r) {
            $x = 0.0; $bars = '';
            foreach ([['hadir', 'fm-gk-ok'], ['cuti', 'fm-gk-cuti'], ['tiada', 'fm-gk-no']] as [$k, $cls]) {
                if ($r['base'] > 0 && $r[$k] > 0) { $w = $r[$k] / $r['base'] * 100; $bars .= '<rect class="' . $cls . '" x="' . round($x, 2) . '" y="0" width="' . round($w, 2) . '" height="10"><title>' . fe(ucfirst($k) . ': ' . $r[$k] . ' hari') . '</title></rect>'; $x += $w; }
            }
            $h .= '<div class="fm-gk-row"><span class="fm-gk-nm" title="' . fe((string) $r['s']['name']) . '">' . fe($short[(int) $r['s']['id']]) . '</span><svg class="fm-gk-bar" viewBox="0 0 100 10" preserveAspectRatio="none" role="img" aria-label="' . fe($r['s']['name'] . ': hadir ' . $r['hadir'] . ' daripada ' . $r['base'] . ' hari kerja') . '"><rect class="fm-gk-bg" x="0" y="0" width="100" height="10"/>' . $bars . '</svg><span class="fm-gk-v">' . ($r['base'] ? $r['rate'] . '%' : '–') . ($r['km']['attend'] !== null ? ($r['km']['attend'] >= $t['attend'] ? ' ✓' : ' ✗') : '') . '</span></div>';
        }
        $h .= '<p class="muted small">Peratus = hari hadir ÷ hari kerja yang sudah berlalu. ✓/✗ = capai sasaran kehadiran ' . $t['attend'] . '%.</p></section>';
        $max = max(1, count($rows), ...array_column($trend, 'sched'));
        $cols = '';
        foreach ($trend as $i => $c) {
            $x = $i * 6; $hh = $c['sched'] / $max * 26; $ph = $c['sched'] ? $hh * $c['pres'] / $c['sched'] : 0;
            $tip = date('d/m', strtotime($c['k'])) . ': ' . ($c['fut'] ? 'belum berlaku' : $c['pres'] . '/' . $c['sched'] . ' hadir' . ($c['late'] ? ', ' . $c['late'] . ' lewat' : ''));
            $cols .= '<g><title>' . fe($tip) . '</title><rect class="fm-gk-bg" x="' . $x . '" y="' . round(27 - $hh, 2) . '" width="4.4" height="' . round($hh, 2) . '"/><rect class="fm-gk-ok" x="' . $x . '" y="' . round(27 - $ph, 2) . '" width="4.4" height="' . round($ph, 2) . '"/><text class="fm-kp-m" x="' . ($x + 2.2) . '" y="33" text-anchor="middle">' . (((int) substr($c['k'], 8)) === 1 || ((int) substr($c['k'], 8)) % 5 === 0 ? (int) substr($c['k'], 8) : '') . '</text></g>';
        }
        $h .= '<div class="fm-gk-2"><section class="panel fm-card"><div class="row"><h3>Trend harian</h3><span class="muted small">Kelabu = dijadual kerja, hijau = hadir</span></div><svg class="fm-gk-trend" viewBox="0 0 ' . max(60, count($trend) * 6) . ' 34" role="img" aria-label="Trend kehadiran harian">' . $cols . '</svg></section>';
        $h .= '<section class="panel fm-card"><div class="row"><h3>Penanda aras KPI staf</h3><span class="fm-chip">' . $kpiOk . '/' . count($rows) . ' staf capai semua sasaran</span></div><form method="post" action="attendance.php">' . self::hid('grafik', ['do' => 'kpi', 'm' => $month])
            . '<div class="fm-gk-kpi"><label>Kehadiran min (%)<input name="kpi_attend_pct" inputmode="numeric" maxlength="3" value="' . (int) $t['attend'] . '" required></label><label>Tepat masa min (%)<input name="kpi_ontime_pct" inputmode="numeric" maxlength="3" value="' . (int) $t['ontime'] . '" required></label><label>Lewat maks (kali)<input name="kpi_late_max" inputmode="numeric" maxlength="2" value="' . (int) $t['late'] . '" required></label><label>Tidak hadir maks (hari)<input name="kpi_absent_max" inputmode="decimal" maxlength="4" value="' . fe(number_format((float) $t['absent'], 1, '.', '')) . '" required></label></div><div class="fm-gk-save"><button type="submit">Simpan penanda aras</button><span class="muted small">Semua staf nampak sasaran ini di tab Rekod Saya.</span></div></form></section></div>';
        $h .= '<section class="panel fm-card fm-gk-data"><h3>Jadual data</h3><div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Staf</th><th>Hari kerja</th><th>Hadir</th><th>Cuti</th><th>Tidak hadir</th><th>%</th><th>Tepat masa</th><th>Lewat</th><th>Jam kerja</th><th>OT</th><th>KPI</th></tr></thead><tbody>';
        foreach ($rows as $r) $h .= '<tr><td title="' . fe((string) $r['s']['name']) . '">' . fe($short[(int) $r['s']['id']]) . '</td><td>' . $r['base'] . '</td><td>' . $r['hadir'] . '</td><td>' . $r['cuti'] . '</td><td>' . $r['tiada'] . '</td><td>' . ($r['base'] ? $r['rate'] . '%' : '–') . '</td><td>' . ($r['km']['ontime'] === null ? '–' : $r['km']['ontime'] . '%') . '</td><td>' . $r['sum']['lateCount'] . ' · ' . fe(FmAttPro::fmtMin($r['sum']['lateMin'])) . '</td><td>' . fe(FmAttPro::fmtMin($r['sum']['workedMin'])) . '</td><td>' . fe(FmAttPro::fmtMin($r['sum']['otPaidMin'])) . '</td><td>' . $r['kHit'] . '/' . $r['kAll'] . ($r['kAll'] > 0 && $r['kHit'] === $r['kAll'] ? ' ✓' : '') . '</td></tr>';
        return $h . '</tbody></table></div></section>';
    }

    /** V2.252 Kehadiran sebulan satu staf: ringkasan + jadual harian, Cetak / PDF. */
    public static function bulanan(array $staff, ?array $who, array $days, string $month, string $notice = '', string $error = ''): string
    {
        $so = '<option value="0">Pilih staf...</option>';
        foreach ($staff as $s) $so .= '<option value="' . (int) $s['id'] . '"' . ($who !== null && (int) $s['id'] === (int) $who['id'] ? ' selected' : '') . '>' . fe((string) $s['name']) . '</option>';
        $h = '<div class="fm-mb"><div class="row"><a class="btn ghost fm-noprint fm-bback" href="attendance.php?t=gaji">&larr; Gaji &amp; laporan</a><h2>Kehadiran bulanan</h2></div>' . self::notice($notice, $error)
            . '<form class="fm-hbar fm-noprint" method="get" action="attendance.php" data-fm-auto><input type="hidden" name="t" value="bulanan"><select name="u" aria-label="Staf">' . $so . '</select><input type="month" name="m" value="' . fe($month) . '" max="' . date('Y-m') . '" aria-label="Bulan" required><button type="submit">Papar</button>'
            . ($who !== null ? '<button type="button" class="ghost" data-fm-print>&#128424; Cetak</button><button type="button" data-fm-print title="Dalam tetingkap cetak pilih Simpan sebagai PDF">&#11015; Muat turun PDF</button>' : '') . '</form>';
        if ($who === null) return $h . '<p class="muted">Pilih staf untuk melihat kehadiran sebulan.</p></div>';
        $hari = ['Ahd', 'Isn', 'Sel', 'Rab', 'Kha', 'Jum', 'Sab'];
        $pres = 0; $late = 0; $abs = 0; $leave = 0; $off = 0; $worked = 0; $ot = 0; $rows = ''; $forms = '';
        foreach ($days as $d) {
            $ts = strtotime($d['key']); $st = 'Belum'; $cl = 'fut';
            if ($d['present']) { $pres++; $st = $d['open'] ? 'Sedang kerja' : 'Hadir'; $cl = 'ok'; if ($d['late'] > 0) { $late++; $st = 'Lewat'; $cl = 'late'; } }
            elseif ($d['type'] === 'ph') { $st = 'Cuti umum'; $cl = 'off'; }
            elseif ($d['type'] === 'rest') { $off++; $st = 'Hari rehat'; $cl = 'off'; }
            elseif ($d['leave'] !== null) { $leave++; $st = self::leaveName($d['leave']) . (!empty($d['leaveX']) ? ' · melebihi kelayakan · tanpa gaji' : (in_array($d['leave'], FmAttPro::UNPAID_LEAVE, true) ? ' · tanpa gaji' : (in_array($d['leave'], ['tahunan', 'sakit', 'bersalin', 'khas'], true) ? ' · berbayar' : ''))); $cl = 'lv'; }
            elseif (!$d['future']) { $abs++; $st = 'Tidak hadir'; $cl = 'bad'; }
            $worked += $d['worked']; $ot += $d['ot'];
            if ($d['future'] && !$d['present'] && $d['type'] !== 'rest' && $d['type'] !== 'ph') continue;
            $canEdit = (string) $d['key'] <= date('Y-m-d');
            if ($canEdit) $forms .= '<form id="fm-de-' . fe((string) $d['key']) . '" method="post" action="attendance.php">' . self::hid('bulanan', ['do' => 'dayedit', 'uid' => (int) $who['id'], 'day' => (string) $d['key'], 'm' => $month]) . '</form>';
            $rows .= '<tr class="fm-mb-' . $cl . '"><td>' . date('d/m', $ts) . '</td><td>' . $hari[(int) date('w', $ts)] . '</td><td class="' . ($d['late'] > 0 ? 'fm-mb-red' : '') . '"><span class="fm-mb-val">' . fe(self::timeOf($d['firstIn'])) . '</span>' . ($canEdit ? '<input class="fm-mb-ti" type="time" name="in" form="fm-de-' . fe((string) $d['key']) . '" value="' . fe($d['firstIn'] !== null ? date('H:i', strtotime((string) $d['firstIn']['at_time'])) : '') . '" aria-label="Masuk ' . fe(date('d/m', $ts)) . '">' : '') . '</td><td><span class="fm-mb-val">' . ($d['open'] ? '-' : fe(self::timeOf($d['lastOut']))) . '</span>' . ($canEdit ? '<input class="fm-mb-ti" type="time" name="out" form="fm-de-' . fe((string) $d['key']) . '" value="' . fe($d['lastOut'] !== null ? date('H:i', strtotime((string) $d['lastOut']['at_time'])) : '') . '" aria-label="Keluar ' . fe(date('d/m', $ts)) . '">' : '') . '</td><td>' . ($d['present'] ? fe(FmAttPro::fmtMin($d['worked'])) : '-') . '</td><td>' . ($d['lateRaw'] > 0 ? fe(FmAttPro::fmtMin($d['lateRaw'])) . ($d['lateExcused'] ? ' (maaf)' : '') : '-') . '</td><td>' . ($d['ot'] > 0 ? fe(FmAttPro::fmtMin($d['ot'])) : '-') . '</td><td><span class="fm-mb-dot"></span>' . $st . '</td><td class="fm-noprint fm-mb-act">' . ($canEdit ? '<button type="button" class="fm-kc-i fm-mb-edit" data-fm-rowedit title="Edit hari ini" aria-label="Edit ' . fe(date('d/m', $ts)) . '"><svg class="fm-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4"/></svg></button><button type="submit" form="fm-de-' . fe((string) $d['key']) . '" class="fm-kc-i fm-mb-save" title="Simpan" aria-label="Simpan ' . fe(date('d/m', $ts)) . '"><svg class="fm-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 13l4 4L19 7"/></svg></button><button type="button" class="fm-kc-i fm-mb-cancel" data-fm-rowcancel title="Batal" aria-label="Batal"><svg class="fm-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18"/></svg></button>' : '') . '</td></tr>';
        }
        $chip = static fn (string $l, string $v, string $c = ''): string => '<div class="fm-mb-chip ' . $c . '"><span>' . $l . '</span><b>' . $v . '</b></div>';
        return $h . '<section class="panel fm-mb-sheet"><div class="fm-mb-head"><div><p class="fm-mb-brand">FIX MOBILE &middot; Laporan kehadiran bulanan</p><strong class="fm-mb-name">' . fe((string) $who['name']) . '</strong><p class="muted small">' . fe((string) ($who['branch_name'] ?? '-')) . ' &middot; ' . fe(FmHrPages::monthName($month)) . '</p></div><p class="small fm-mb-pr">Dicetak ' . date('d/m/Y') . '</p></div>'
            . '<div class="fm-mb-chips">' . $chip('Hadir', $pres . ' hari') . $chip('Lewat', $late . ' kali', 'late') . $chip('Tidak hadir', $abs . ' hari', 'bad') . $chip('Cuti', $leave . ' hari') . $chip('Hari rehat', (string) $off) . $chip('Jam kerja', fe(FmAttPro::fmtMin($worked))) . $chip('OT', fe(FmAttPro::fmtMin($ot))) . '</div>'
            . '<div class="fm-table-wrap"><table class="fm-list fm-mb-t"><thead><tr><th>Tarikh</th><th>Hari</th><th>Masuk</th><th>Keluar</th><th>Jam kerja</th><th>Lewat</th><th>OT</th><th>Status</th><th class="fm-noprint"></th></tr></thead><tbody>' . $rows . '</tbody></table></div>' . '<div class="fm-noprint" hidden>' . $forms . '</div>'
            . '<p class="fm-mb-sign">Tandatangan staf: ____________________ &nbsp;&nbsp;&nbsp; Pengurus: ____________________</p></section></div>';
    }

    private static function rm(float $v): string { return 'RM' . number_format($v, 2); }

    /** Medan kadar: dropdown tangga gaji (Bulanan) dan input teks (lain-lain); fm.js menukar ikut Jenis gaji. */
    public static array $steps = [];
    /** @var array<string,array{t:int,rm:float}> */
    public static array $imbRules = [];
    private static function rateField(array $p): string
    {
        $monthly = ($p['pay_type'] ?? '') === 'monthly';
        $cur = number_format((int) $p['rate_sen'] / 100, 2, '.', '');
        $steps = self::$steps ?: [1200, 1300, 1350, 1500, 1550, 1600, 1700, 1800, 1900, 2000, 2300];
        $sel = '<select name="rate" data-fm-ratesel' . ($monthly ? '' : ' hidden disabled') . '>';
        $has = false;
        foreach ($steps as $o) { $on = (float) $cur === (float) $o; $has = $has || $on; $sel .= '<option value="' . $o . '.00"' . ($on ? ' selected' : '') . '>' . $o . '</option>'; }
        if (!$has && (float) $cur > 0) $sel .= '<option value="' . fe($cur) . '" selected>' . fe(rtrim(rtrim($cur, '0'), '.')) . '</option>';
        $sel .= '</select>';
        return $sel . '<input name="rate" data-fm-rateinp inputmode="decimal" maxlength="9" value="' . fe($cur) . '"' . ($monthly ? ' hidden disabled' : ' required') . '>';
    }

    // ---------- Owner: Gaji & laporan ----------
    /** V2.291 Senarai gaji bulanan semua staf: suis caruman, komisen Point (boleh edit), Sah (kunci). */
    /** Kepala slip: logo, nama syarikat, Reg No, cawangan, alamat dan telefon (sama dengan kepala resit) serta tajuk SLIP GAJI. @param array<string,mixed> $staff */
    /** Baris tingkat imbuhan 2 hingga 5 (point + RM). @param list<array{0:int,1:float}> $x */
    private static function tierRows(string $tk, string $rk, array $x, bool $own): string
    {
        $x = array_values($x); $o = '';
        for ($i = 2; $i <= 5; $i++) {
            $r = $x[$i - 2] ?? null;
            $o .= '<div class="fm-imb-t"><label>Tingkat ' . $i . ' (point)<input name="' . $tk . $i . '" inputmode="numeric" maxlength="4" value="' . ($r !== null ? (int) $r[0] : '') . '"></label><label>Imbuhan (RM)<input name="' . $rk . $i . '" inputmode="decimal" maxlength="8" value="' . ($r !== null ? number_format((float) $r[1], 2, '.', '') : '') . '"></label></div>';
        }
        return $o;
    }

    /** Baris maklumat cuti berbayar di bawah EARNINGS (tanpa RM; sudah termasuk dalam gaji asas). */
    private static function slipLeave(string $pc): string
    {
        if ($pc === '') return '';
        $rev = array_flip(FmAttPro::LEAVE_CODE); $o = [];
        foreach (explode(',', $pc) as $x) {
            if (preg_match('/^([a-z])(\d{1,3})$/D', $x, $m) !== 1 || !isset($rev[$m[1]])) continue;
            $o[] = fe(self::leaveName($rev[$m[1]]) . ' ' . (int) $m[2] . ' hari');
        }
        return $o ? '<tr class="fm-slip-i"><td colspan="3">Cuti berbayar (termasuk dalam gaji asas): ' . implode(' &middot; ', $o) . '</td></tr>' : '';
    }

    private static function slipHead(array $staff): string
    {
        $i = function_exists('fm_receipt_info') ? fm_receipt_info((int) ($staff['branch_id'] ?? 0)) : ['reg_no' => '', 'address' => '', 'phone' => ''];
        $t = '<div class="fm-slip-h"><img src="dashboard.php?logo=1" alt="" width="53" height="51"><div class="fm-slip-hn"><b>FIX MOBILE SALE &amp; SERVICE</b>';
        if ($i['reg_no'] !== '') $t .= '<span>Reg No : ' . fe($i['reg_no']) . '</span>';
        $t .= '<span>Cawangan : ' . fe((string) ($staff['branch_name'] ?? '')) . '</span>';
        if ($i['address'] !== '') $t .= '<span>' . fe($i['address']) . '</span>';
        if ($i['phone'] !== '') $t .= '<span>Tel : ' . fe($i['phone']) . '</span>';
        return $t . '</div><div class="fm-slip-ht">SLIP GAJI</div></div>';
    }

    /** Slip gaji boleh cetak (susun atur slip lama) daripada gaji yang sudah disahkan. @param array<string,mixed> $sn @param array<string,mixed> $staff @param array{ic?:string,bank?:string,acc?:string} $id */
    public static function slip(array $sn, array $staff, string $month, string $back = '', string $backLabel = 'Senarai gaji', array $id = []): string
    {
        $v = static fn (string $k): float => (int) ($sn[$k] ?? 0) / 100;
        $has = static fn (string $k): bool => array_key_exists($k, $sn);
        $rm = static fn (float $x): string => 'RM ' . number_format($x, 2);
        $late = $v('l'); $unpaid = $v('d'); $hol = $v('hp'); $basic = $v('b') - $hol - $unpaid; // BASIC SALARY sudah ditolak cuti tanpa gaji / tidak hadir dan jam tidak lengkap
        $loan = $has('vl') ? $v('vl') : 0.0; $adv = $has('va') ? $v('va') : $v('v');
        $s1 = !empty($sn['sp']) && !isset($sn['_k']); // Slip 1 (awal bulan): hanya gaji asas dan potongan; OT, komisen, elaun dan lain-lain dalam slip penuh 15hb
        $earn = $v('b') - $unpaid + $v('o') + $v('a') + $v('c');
        $ded = $late + $v('v') + $v('e') + $v('s') + $v('i');
        $day = static fn (string $k): string => array_key_exists($k, $sn) ? (string) (int) $sn[$k] : '';
        $er = static fn (string $l, string $d, float $x): string => '<tr><td>' . $l . '</td><td class="fm-slip-d">' . $d . '</td><td class="num">' . $rm($x) . '</td></tr>';
        $dr = static fn (string $l, float $x): string => '<tr><td>' . $l . '</td><td class="num">' . $rm($x) . '</td></tr>';
        $en = strtoupper(date('F Y', strtotime($month . '-01')));
        $h = '<div class="fm-slip"><div class="row fm-noprint"><a class="btn ghost" href="' . fe($back !== '' ? $back : 'attendance.php?t=senarai&m=' . $month) . '">&larr; ' . fe($backLabel) . '</a><button type="button" class="btn" data-fm-print>Cetak slip</button></div>'
            . '<div class="fm-slip-doc"><div class="fm-slip-copy">COPY</div><div class="fm-slip-box">'
            . self::slipHead($staff)
            . '<div class="fm-slip-r"><div><strong>SALARY DETAILS ' . fe($en) . '</strong></div><div class="fm-slip-st"><strong>DISAHKAN ' . fe((string) ($sn['t'] ?? '')) . '</strong></div></div>'
            . '<div class="fm-slip-w"><div><small>NAMA</small><strong>' . fe(strtoupper((string) $staff['name'])) . '</strong></div><div><small>NO IC</small><strong>' . fe((string) ($id['ic'] ?? '')) . '</strong></div><div><small>CAWANGAN</small><strong>' . fe(strtoupper((string) ($staff['branch_name'] ?? ''))) . '</strong></div><div><small>HARI KERJA</small><strong>' . ($has('dy') ? (int) $sn['dy'] . ' hari' : '-') . '</strong></div></div>'
            . '<div class="fm-slip-g"><div class="fm-slip-c"><table><thead><tr><th>EARNINGS</th><th class="fm-slip-d">DAY</th><th class="num">AMOUNT</th></tr></thead><tbody>'
            . $er('BASIC SALARY', $day('dy'), $basic) . $er('PUBLIC', $day('ph'), $hol)
            . ($s1 ? '' : $er('OVERTIME', '', $v('o')) . $er('COMMISSION', '', $v('c')) . $er('ATTENDANCE', '', 0.0) . $er('ALLOWANCE', '', $v('a')) . $er('CLAIMS', '', 0.0) . $er('OTHER', '', 0.0))
            . self::slipLeave((string) ($sn['pc'] ?? ''))
            . '</tbody></table></div><div class="fm-slip-c"><table><thead><tr><th>DEDUCTIONS</th><th class="num">AMOUNT</th></tr></thead><tbody>'
            . $dr('EPF', $v('e')) . $dr('SOCSO', $v('s')) . $dr('SIP', $v('i')) . $dr('LATE', $late) . $dr('ADVANCE', $adv) . $dr('LOAN', $loan) . $dr('OTHER', 0.0)
            . '</tbody></table></div><div class="fm-slip-c fm-slip-bank"><strong>BANK</strong><span>' . fe(strtoupper((string) ($id['bank'] ?? ''))) . '</span><strong>ACCOUNT NO</strong><span>' . fe((string) ($id['acc'] ?? '')) . '</span></div></div>'
            . '<div class="fm-slip-t3"><div><span>TOTAL EARNINGS</span><strong>' . $rm($earn) . '</strong></div><div><span>TOTAL DEDUCTIONS</span><strong>' . $rm($ded) . '</strong></div><div class="fm-slip-gt"><span>GRAND TOTAL</span><strong>' . $rm($v('n')) . '</strong></div></div></div>'
            . '<p class="fm-slip-f"><em>DOCUMENT FOR STAFF REVIEW</em>' . (isset($sn['_k']) ? ' <span>Slip 1 (awal bulan) ' . $rm((int) ($sn['_n1'] ?? 0) / 100) . ' &middot; baki dibayar ' . fe((string) $sn['_pay']) . ' ' . $rm($v('n') - (int) ($sn['_n1'] ?? 0) / 100) . '</span>' : '') . '</p></div></div>';
        return $h;
    }

    /** Slip 15hb: slip penuh seperti slip asal (semua baris), gabungan Slip 1 dan komisen, OT, elaun yang disahkan berasingan. @param array<string,mixed> $sn @param array<string,mixed> $ks @param array<string,mixed> $staff @param array{ic?:string,bank?:string,acc?:string} $id */
    public static function slipKom(array $sn, array $ks, array $staff, string $month, int $payDay, string $back = '', string $backLabel = 'Senarai gaji', array $id = []): string
    {
        $pay = date('d/m/Y', strtotime(date('Y-m-01', strtotime($month . '-01 +1 month')) . ' +' . ($payDay - 1) . ' day'));
        $full = $sn;
        $full['o'] = (int) ($ks['o'] ?? 0); $full['a'] = (int) ($ks['a'] ?? 0); $full['c'] = (int) ($ks['c'] ?? 0);
        $full['_n1'] = (int) ($sn['n'] ?? 0); $full['n'] = $full['_n1'] + $full['o'] + $full['a'] + $full['c'];
        $full['_k'] = 1; $full['_pay'] = $pay; $full['t'] = (string) ($ks['t'] ?? $sn['t'] ?? '');
        return self::slip($full, $staff, $month, $back, $backLabel, $id);
    }

    /** Senarai slip gaji sendiri (bulan yang sudah disahkan). @param list<array{m:string,n:float}> $items */
    public static function slipList(array $items): string
    {
        $h = '<div class="row"><h2>Slip gaji</h2></div>';
        if (!$items) return $h . '<p class="muted">Belum ada slip. Slip muncul selepas owner mengesahkan gaji anda.</p>';
        $h .= '<div class="fm-table-wrap"><table class="fm-list fm-sgl fm-slipl"><thead><tr><th>Bulan</th><th>Basic</th><th>Penuh</th><th>Slip</th></tr></thead><tbody>';
        foreach ($items as $i) {
            $m = fe($i['m']); $sp = !empty($i['sp']); $kn = $i['kn'] ?? null;
            $btn = '<a class="btn ghost ' . ($sp ? 'fm-sl-b' : '') . '" href="attendance.php?t=slip&amp;m=' . $m . '">' . ($sp ? 'Basic' : 'Buka slip') . '</a>'
                . ($sp ? ($kn !== null ? '<a class="btn ghost fm-sl-p" href="attendance.php?t=slip&amp;m=' . $m . '&amp;k=1">Penuh</a>' : '<span class="btn ghost fm-sl-p is-off" title="Belum disahkan">Penuh</span>') : '');
            $h .= '<tr><td class="fm-sgl-n"><strong>' . fe(FmHrPages::monthName($i['m'])) . '</strong></td><td class="num">RM ' . number_format($i['n'], 2) . '</td><td class="num">' . ($sp ? ($kn !== null ? 'RM ' . number_format($i['n'] + $kn, 2) . '<br><small class="muted">baki 15hb RM ' . number_format($kn, 2) . '</small>' : '<span class="muted">belum disahkan</span>') : '&ndash;') . '</td><td><div class="fm-sgl-a">' . $btn . '</div></td></tr>';
        }
        return $h . '</tbody></table></div>';
    }

    public static int $komDay = 15;

    /** @var list<int> staf dengan cuti berbayar tetapi kelayakan belum ditetapkan (diisi oleh public/attendance.php). */
    public static array $leaveUnset = [];

    public static function senarai(array $rows, string $month, array $f, array $on, array $branches, string $notice, string $error, array $first = []): string
    {
        $hid = ['m' => $month, 'branch' => $f['branch'], 'q' => $f['q'], 'l' => $f['l']];
        $net = 0.0; $done = 0; $dl = ''; $tr = '';
        $doneK = 0; $nSplit = 0;
        foreach ($rows as $r) { $net += $r['enet']; if ($r['snap'] !== null) $done++; if (!empty($r['split'])) { $nSplit++; if ($r['ksnap'] !== null) $doneK++; } }
        $lu = [];
        foreach ($rows as $r) if (in_array((int) $r['uid'], self::$leaveUnset, true)) $lu[] = (string) ($first[(int) $r['uid']] ?? $r['s']['name']);
        $h = '<div class="fm-gaji"><div class="row"><h2>Senarai gaji</h2><button type="button" class="btn ghost fm-noprint" data-fm-print>Cetak</button></div>' . self::notice($notice, $error) . ($lu ? '<p class="notice fm-noprint">Kelayakan cuti belum ditetapkan untuk ' . fe(implode(', ', $lu)) . '. Cuti mereka dikira berbayar sehingga kelayakan diisi (menu Cuti).</p>' : '')
            . '<div class="fm-sgl-bar fm-noprint"><form class="inline fm-sgl-f" method="get" action="attendance.php" data-fm-auto><input type="hidden" name="t" value="senarai"><label>Bulan<input type="month" name="m" value="' . fe($month) . '" max="' . date('Y-m') . '" required></label><label>Cawangan<select name="branch"><option value="0">Semua</option>';
        foreach ($branches as $b) $h .= '<option value="' . (int) $b['id'] . '"' . ((int) $b['id'] === $f['branch'] ? ' selected' : '') . '>' . fe((string) $b['name']) . '</option>';
        $h .= '</select></label><label>Cari<input type="search" name="q" value="' . fe($f['q']) . '" placeholder="Nama staf"></label></form>';
        $h .= '<div class="fm-chips fm-sgl-sw fm-noprint" role="group" aria-label="Potongan caruman dalam gaji bersih"><span class="fm-sgl-lbl">Tolak daripada gaji bersih:</span>';
        foreach (FmPayRun::DED as $k => $l) {
            $is = in_array($k, $on, true);
            $h .= '<form method="post" action="attendance.php" class="fm-inline-form">' . self::hid('senarai', ['do' => 'pr_ded', 'key' => $k, 'on' => $is ? '0' : '1'] + $hid) . '<button class="fm-chip' . ($is ? ' fm-chip-on' : '') . '" type="submit">' . fe($l) . ': ' . ($is ? 'Hidup' : 'Mati') . '</button></form>';
        }
        $h .= '</div></div>';
        if (!$rows) return $h . '<p class="muted">Tiada staf.</p></div>';
        $h .= '<div class="fm-sgl-sum"><span class="fm-sgl-st fm-sgl-st-w">Jumlah gaji bersih <strong>' . self::rm($net) . '</strong></span><span class="fm-sgl-st fm-sgl-st-g">Gaji disahkan <strong>' . $done . ' / ' . count($rows) . '</strong></span><span class="fm-sgl-st fm-sgl-st-g">Komisen disahkan <strong>' . $doneK . ' / ' . $nSplit . '</strong></span><span class="fm-noprint">' . self::btn('pr-all', 'Sah semua gaji') . '</span> <span class="fm-noprint">' . self::btn('pr-allk', 'Sah semua komisen') . '</span> <span class="fm-noprint">' . self::btn('kd-set', 'Bayar komisen: ' . self::$komDay . 'hb') . '</span> <span class="fm-noprint">' . self::btn('imb-set', 'Imbuhan sasaran') . '</span><span class="muted small fm-noprint">Staf tanpa kadar gaji atau ada hari tiada Check Out dilangkau.</span></div>';
        $ir = self::$imbRules['all'] ?? ['t' => 0, 'rm' => 0.0];
        $dl .= self::dlg('imb-set', 'Imbuhan sasaran point repair', '<form method="post" action="attendance.php">' . self::hid('senarai', ['do' => 'pr_imb'] + $hid) . '<p class="muted small">Staf yang capai jumlah point repair sebulan (tiket dibayar) mendapat imbuhan tetap yang masuk ke Komisen dalam gaji. Ini sasaran lalai semua staf; untuk staf tertentu guna butang Edit pada baris staf itu. Isi 0 untuk matikan.</p>'
            . '<fieldset class="fm-imb-f"><legend>Sasaran lalai semua staf</legend><label>Sasaran point sebulan<input name="t_all" inputmode="numeric" maxlength="4" value="' . (int) $ir['t'] . '"></label><label>Imbuhan (RM)<input name="rm_all" inputmode="decimal" maxlength="8" value="' . number_format((float) $ir['rm'], 2, '.', '') . '"></label>' . self::tierRows('t_all', 'rm_all', $ir['x'] ?? [], false) . '<p class="muted small">Tingkat 2 hingga 5 (pilihan): staf dapat imbuhan bagi tingkat tertinggi yang dicapai sahaja, tidak dijumlahkan. Kosongkan baris untuk padam.</p></fieldset>'
            . '<div class="fm-actions"><button type="submit">Simpan</button> <button type="button" class="ghost" data-fm-close>Batal</button></div></form>');
        $dl .= self::dlg('pr-all', 'Sah semua gaji ' . $month, '<form method="post" action="attendance.php">' . self::hid('senarai', ['do' => 'pr_sah_all'] + $hid) . '<p>Sahkan dan kunci gaji semua staf yang belum disahkan bagi ' . fe(FmHrPages::monthName($month)) . '?</p><div class="fm-actions"><button type="submit">Ya, sahkan</button> <button type="button" class="ghost" data-fm-close>Batal</button></div></form>');
        $dl .= self::dlg('pr-allk', 'Sah semua komisen ' . $month, '<form method="post" action="attendance.php">' . self::hid('senarai', ['do' => 'pr_sahk_all'] + $hid) . '<p>Sahkan dan kunci Slip 2 (komisen dan imbuhan) semua staf yang gajinya sudah disahkan bagi ' . fe(FmHrPages::monthName($month)) . '? Staf boleh melihat slip komisen selepas ini.</p><div class="fm-actions"><button type="submit">Ya, sahkan</button> <button type="button" class="ghost" data-fm-close>Batal</button></div></form>');
        $dl .= self::dlg('kd-set', 'Tarikh bayar komisen', '<form method="post" action="attendance.php">' . self::hid('senarai', ['do' => 'pr_komday'] + $hid) . '<p class="muted small">Komisen dan imbuhan dibayar dalam Slip 2 pada tarikh ini setiap bulan berikutnya. Gaji asas, OT dan elaun dalam Slip 1 awal bulan.</p><label>Tarikh bayar (1 hingga 28)<input name="komday" inputmode="numeric" maxlength="2" value="' . (int) self::$komDay . '" required></label><div class="fm-actions"><button type="submit">Simpan</button> <button type="button" class="ghost" data-fm-close>Batal</button></div></form>');
        $tr = ''; $bilS = 0;
        $z = static fn (float $v, string $sg = ''): string => $v > 0.004 ? $sg . number_format($v, 2) : '&ndash;';
        foreach ($rows as $r) {
            $uid = $r['uid']; $c = $r['c']; $sn = $r['snap'];
            $v = $sn !== null ? ['b' => $sn['b'] / 100, 'o' => $sn['o'] / 100, 'a' => $sn['a'] / 100, 'c' => $sn['c'] / 100, 'l' => ($sn['l'] ?? 0) / 100, 'd' => ($sn['d'] - ($sn['l'] ?? 0)) / 100, 'v' => $sn['v'] / 100, 'e' => $sn['e'] / 100, 's' => $sn['s'] / 100, 'i' => $sn['i'] / 100, 'n' => $sn['n'] / 100]
                : ['b' => $r['base'], 'o' => $r['ot'], 'a' => $r['allow'], 'c' => $r['comm'], 'l' => $r['late'], 'd' => $r['ded'], 'v' => $r['adv'], 'e' => $r['epf'], 's' => $r['socso'], 'i' => $r['eis'], 'n' => $r['net']];
            $split = !empty($r['split']); $kn = $r['ksnap'];
            if ($split) { $v['c'] = $r['ecomm']; $v['o'] = $r['eot']; $v['a'] = $r['eal']; $v['n'] = $r['enet']; }
            $lockC = ($sn !== null && !$split) || $kn !== null;
            $warn = !$c['hasPay'] ? 'Gaji belum ditetapkan' : ($r['bad'] ? 'Kadar nampak salah: ' . strtolower(FmAttPay::TYPES[$c['type']] ?? '') . ' RM' . number_format((int) ($r['p']['rate_sen'] ?? 0) / 100, 0) . '. Tukar kepada Bulanan' : (!empty($r['otNoRate']) ? 'OT diluluskan tiada kadar OT. Isi Kadar OT di Gaji' : ($c['openDays'] > 0 ? $c['openDays'] . ' hari tiada punch balik' : '')));
            $st = $sn !== null ? ($split && $kn === null ? '<span class="fm-badge fm-badge-0" title="Gaji sah ' . fe((string) ($sn['t'] ?? '')) . '. Komisen belum disahkan">Gaji sah</span>' : '<span class="fm-badge fm-badge-ok" title="' . fe((string) ($sn['t'] ?? '')) . '">Sah</span>') : ($warn !== '' ? '<span class="fm-badge fm-badge-0" title="' . fe($warn) . '">Semak</span>' : '<span class="fm-badge">Draf</span>');
            $slipIc = static fn (string $t, string $k): string => '<a class="fm-ibtn fm-ibtn-slip" href="attendance.php?t=slip&amp;m=' . fe($month) . '&amp;uid=' . $uid . $k . '" title="' . $t . '" aria-label="' . $t . '"><svg class="fm-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M7 3h8l4 4v14H7zM15 3v4h4M10 12h6M10 16h6"/></svg></a>';
            if ($sn !== null) {
                $act = $slipIc('Slip gaji', '') . '<form method="post" action="attendance.php" class="fm-inline-form">' . self::hid('senarai', ['do' => 'pr_open', 'uid' => $uid] + $hid) . self::sbtn('undo', 'Buka semula gaji') . '</form>';
                if ($split && $kn === null) $act .= '<form method="post" action="attendance.php" class="fm-inline-form">' . self::hid('senarai', ['do' => 'pr_sahk', 'uid' => $uid] + $hid) . self::sbtn('ok', $r['comm'] + $r['ot'] + $r['allow'] > 0.004 ? 'Sah komisen, OT dan elaun (Slip 15hb)' : 'Tiada komisen, OT atau elaun untuk disahkan', $r['comm'] + $r['ot'] + $r['allow'] <= 0.004) . '</form>' . self::ibtn('pe-' . $uid, 'edit', 'Edit komisen');
                if ($split && $kn !== null) $act .= $slipIc('Slip komisen', '&amp;k=1') . '<form method="post" action="attendance.php" class="fm-inline-form">' . self::hid('senarai', ['do' => 'pr_openk', 'uid' => $uid] + $hid) . self::sbtn('undo', 'Buka semula komisen') . '</form>';
            } else $act = '<form method="post" action="attendance.php" class="fm-inline-form">' . self::hid('senarai', ['do' => 'pr_sah', 'uid' => $uid] + $hid) . self::sbtn('ok', $warn !== '' ? 'Tidak boleh disahkan: ' . $warn : 'Sah gaji', $warn !== '') . '</form>' . self::ibtn('pe-' . $uid, 'edit', 'Edit');
            $nm = (string) ($first[$uid] ?? $r['s']['name']);
            $tr .= '<tr><td class="fm-bil">' . ++$bilS . '</td><td class="fm-sgl-n" title="' . fe((string) $r['s']['name'] . ' · ' . (string) ($r['s']['branch_name'] ?? '')) . '"><strong>' . fe($nm) . '</strong></td><td class="num">' . $z($v['b']) . '</td><td class="num"><button type="button" class="fm-sgl-lk" data-fm-open="po-' . $uid . '" title="Lihat senarai OT">' . $z($v['o']) . '</button>' . (!$lockC && $c['otPendingMin'] > 0 ? '<span class="fm-sgl-ot" title="OT menunggu kelulusan, belum dibayar">+' . fe(FmAttPro::fmtMin($c['otPendingMin'])) . '</span>' : '') . '</td><td class="num">' . $z($v['a']) . '</td><td class="num"><button type="button" class="fm-sgl-lk" data-fm-open="pk-' . $uid . '" title="Lihat butiran komisen">' . $z($v['c']) . '</button>' . (!$lockC && $r['over'] !== null ? '<span class="muted" title="Diubah owner">*</span>' : '') . '</td>'
                . '<td class="num fm-neg" title="' . fe(($sn === null && $c['lateMin'] > 0) ? 'Lewat ' . FmAttPro::fmtMin((int) $c['lateMin']) : '') . '">' . $z($v['l'], '-') . '</td><td class="num fm-neg"><button type="button" class="fm-sgl-lk" data-fm-open="pd-' . $uid . '" title="Lihat pecahan potongan">' . $z($v['d'], '-') . '</button></td><td class="num fm-neg">' . $z($v['v'], '-') . '</td><td class="num fm-neg">' . $z($v['e'], '-') . '</td><td class="num fm-neg">' . $z($v['s'], '-') . '</td><td class="num fm-neg">' . $z($v['i'], '-') . '</td><td class="num"><strong>' . number_format($v['n'], 2) . '</strong></td><td>' . $st . '</td><td class="fm-noprint fm-sgl-a">' . $act . '</td></tr>';
            $live = $sn === null; $stt = $r['st']; $m = static fn (float $x): string => 'RM ' . number_format($x, 2);
            $row = static fn (string $l, string $d, float $x, string $cls = ''): string => '<tr' . ($cls !== '' ? ' class="' . $cls . '"' : '') . '><td>' . $l . ($d !== '' ? '<small>' . $d . '</small>' : '') . '</td><td class="num">' . ($x > 0.004 ? $m($x) : '&ndash;') . '</td></tr>';
            $abs = $live ? (int) $c['absent'] : 0; $unp = $live ? (int) $c['unpaidLeave'] : 0;
            $lw = $live && $c['lateMin'] > 0 ? 'Lewat ' . FmAttPro::fmtMin((int) $c['lateMin']) . ' (' . (int) $c['lateCount'] . ' kali)' : '';
            $stat = static fn (string $k) => in_array($k, $on, true) ? 'Ditolak' : 'Tidak ditolak (suis Mati)';
            $pd = '<table class="fm-sgl-pd"><tbody><tr class="fm-sgl-pdh"><th colspan="2">Tolakan kehadiran</th></tr>'
                . $row('Tidak hadir', $abs > 0 ? $abs . ' hari tanpa cuti' : '', $live ? (float) $c['absentDeduct'] : 0.0)
                . $row('Cuti tanpa gaji', $unp > 0 ? $unp . ' hari' : '', $live ? (float) $c['unpaidDeduct'] : 0.0)
                . $row('Lewat', $lw, (float) $v['l'])
                . '<tr class="fm-sgl-pdt"><td>Jumlah tolakan kehadiran</td><td class="num">' . $m((float) $v['l'] + (float) $v['d']) . '</td></tr>'
                . '<tr class="fm-sgl-pdh"><th colspan="2">Potongan lain</th></tr>'
                . $row('Advance / pinjaman', '', (float) $v['v'])
                . $row('KWSP pekerja', $live ? $stat('epf') : '', $live ? $stt['epfEe'] / 100 : (float) $v['e'])
                . $row('SOCSO pekerja', $live ? $stat('socso') : '', $live ? $stt['socEe'] / 100 : (float) $v['s'])
                . ($live && $stt['lindung'] > 0 ? $row('Lindung 24 Jam', $stat('socso'), $stt['lindung'] / 100) : '')
                . $row('EIS pekerja', $live ? $stat('eis') : '', $live ? $stt['eisEe'] / 100 : (float) $v['i'])
                . '<tr class="fm-sgl-pdt"><td>Ditolak daripada gaji</td><td class="num">' . $m((float) $v['l'] + (float) $v['d'] + (float) $v['v'] + (float) $v['e'] + (float) $v['s'] + (float) $v['i']) . '</td></tr>'
                . ($live ? '<tr class="fm-sgl-pdh"><th colspan="2">Caruman majikan (bukan tolakan staf)</th></tr>' . $row('KWSP majikan', '', $stt['epfEr'] / 100) . $row('SOCSO majikan', '', $stt['socEr'] / 100) . $row('EIS majikan', '', $stt['eisEr'] / 100) : '')
                . '</tbody></table>' . ($live ? '<p class="muted small">KWSP, SOCSO dan EIS hanya ditolak daripada gaji bersih jika suis Hidup.</p>' : '<p class="muted small">Gaji sudah disahkan: angka dikunci. Pecahan kehadiran lengkap dipaparkan selepas dibuka semula.</p>')
                . '<div class="fm-actions"><button type="button" class="ghost" data-fm-close>Tutup</button></div>';
            $kn = ['normal' => 'Hari kerja', 'rest' => 'Hari rehat', 'ph' => 'Cuti umum']; $ot = ''; $otm = 0; $otr = 0.0;
            foreach ($c['otDays'] ?? [] as $od) { $otm += $od['m']; $otr += $od['rm']; $ot .= '<tr><td>' . fe(date('d/m/Y', strtotime($od['d']))) . '</td><td>' . fe($kn[$od['k']] ?? '') . '</td><td class="num">' . fe(FmAttPro::fmtMin($od['m'])) . '</td><td class="num">' . self::rm($od['rm']) . '</td></tr>'; }
            $ot = '<table class="fm-sgl-pd fm-sgl-ot-t"><thead><tr><th>Tarikh</th><th>Jenis</th><th>Jam</th><th>RM</th></tr></thead><tbody>' . ($ot !== '' ? $ot : '<tr><td colspan="4" class="muted">Tiada OT diluluskan bulan ini.</td></tr>') . '</tbody>' . ($ot !== '' ? '<tfoot><tr><td colspan="2">Jumlah OT diluluskan</td><td class="num">' . fe(FmAttPro::fmtMin($otm)) . '</td><td class="num">' . self::rm($otr) . '</td></tr></tfoot>' : '') . '</table>'
                . '<p class="small' . (($c['otRate'] ?? 0) > 0 ? ' muted' : ' fm-neg') . '">' . (($c['otRate'] ?? 0) > 0 ? 'Kadar OT sejam: ' . self::rm((float) $c['otRate']) . (!empty($c['otAuto']) ? ' (lalai ikut gaji pokok, gaji ÷ 26 ÷ 8)' : ' (ditetapkan)') : ($c['otMin'] > 0 ? 'Kadar OT belum ditetapkan. Isi Kadar OT staf ini di Gaji sebelum Sah.' : 'Kadar OT belum ditetapkan.')) . '</p>'
                . ($c['otPendingMin'] > 0 ? '<p class="muted small">OT menunggu kelulusan: ' . fe(FmAttPro::fmtMin($c['otPendingMin'])) . ' (belum dibayar).</p>' : '')
                . ($sn !== null ? '<p class="muted small">Dikira dari kehadiran semasa; jumlah gaji yang disahkan dikunci.</p>' : '');
            $dl .= self::dlg('po-' . $uid, 'OT diluluskan ' . $nm, $ot);
            $dl .= self::dlg('pd-' . $uid, 'Pecahan potongan ' . $nm, $pd);
            $kt = ['n' => 0, 'p' => 0.0, 'o' => 0.0, 'h' => 0.0]; $kr = '';
            foreach ($r['pdays'] as $pdk) {
                $tk = array_map(static fn (array $t): string => fe((string) $t['no']), $pdk['tickets']);
                $rmT = (float) $pdk['rm']; $rmO = (float) $pdk['acc_rm']; $rmH = (float) $pdk['hydro_rm'];
                $kt['n'] += (int) $pdk['done']; $kt['p'] += $rmT; $kt['o'] += $rmO; $kt['h'] += $rmH;
                $kr .= '<tr><td>' . fe(date('d/m', strtotime((string) $pdk['d']))) . '</td><td>' . ((int) $pdk['done'] > 0 ? (int) $pdk['done'] . ' tiket <small>' . implode(', ', $tk) . '</small>' : '&ndash;') . ((int) $pdk['neg'] > 0 ? '<small>Refund ' . (int) $pdk['neg'] . '</small>' : '') . '</td><td class="num">' . ((int) $pdk['pts'] !== 0 ? (int) $pdk['pts'] : '&ndash;') . '</td><td class="num">' . ($rmT > 0.004 ? number_format($rmT, 2) : '&ndash;') . '</td><td class="num">' . ($rmO > 0.004 ? number_format($rmO, 2) : '&ndash;') . '</td><td class="num">' . ($rmH > 0.004 ? number_format($rmH, 2) : '&ndash;') . '</td><td class="num"><strong>' . number_format($rmT + $rmO + $rmH, 2) . '</strong></td></tr>';
            }
            $kb = $kr === '' ? '<p class="muted">Tiada data Point staf bulan ini.</p>' : '<table class="fm-sgl-pd fm-sgl-pk"><thead><tr><th>Hari</th><th>Tiket</th><th>Point</th><th>Tiket RM</th><th>Opay RM</th><th>Hydrogel RM</th><th>Jumlah</th></tr></thead><tbody>' . $kr
                . '<tr class="fm-sgl-pdt"><td colspan="3">Jumlah Point staf</td><td class="num">' . number_format($kt['p'], 2) . '</td><td class="num">' . number_format($kt['o'], 2) . '</td><td class="num">' . number_format($kt['h'], 2) . '</td><td class="num">' . number_format($kt['p'] + $kt['o'] + $kt['h'], 2) . '</td></tr></tbody></table>';
            $im = $r['imb'] ?? null;
            $imLine = $im === null || $im['target'] <= 0 ? '<tr><td>Imbuhan sasaran point<small>Belum ditetapkan</small></td><td class="num">&ndash;</td></tr>'
                : '<tr><td>Imbuhan sasaran ' . ($im['own'] ? '(khas staf)' : '(lalai)') . '<small>' . (int) $im['pts'] . ' / ' . (int) $im['target'] . ' point repair sebulan: ' . ($im['hit'] ? 'tercapai' : 'belum capai') . '</small></td><td class="num">' . ($im['hit'] ? self::rm($im['rm']) : '&ndash;') . '</td></tr>';
            $kb .= '<table class="fm-sgl-pd"><tbody><tr><td>Komisen automatik (Point staf)</td><td class="num">' . self::rm($r['auto']) . '</td></tr>'
                . ($r['over'] !== null ? '<tr><td>Dibetulkan owner</td><td class="num">' . self::rm($r['over']) . '</td></tr>' : '')
                . (!$lockC ? $imLine : '')
                . '<tr class="fm-sgl-pdt"><td>' . ($lockC ? 'Komisen dan imbuhan (dikunci)' : ($split ? 'Komisen dan imbuhan (Slip 2, belum disahkan)' : 'Jumlah komisen dan imbuhan dalam gaji')) . '</td><td class="num">' . self::rm((float) $v['c']) . '</td></tr></tbody></table>'
                . ($lockC ? '<p class="muted small">Komisen sudah disahkan: jumlah dikunci walaupun data Point berubah.</p>' : '')
                . '<div class="fm-actions">' . (!$lockC ? self::btn('pe-' . $uid, 'Betulkan komisen') . ' ' : '') . '<button type="button" class="ghost" data-fm-close>Tutup</button></div>';
            $dl .= self::dlg('pk-' . $uid, 'Butiran komisen ' . $nm . ' ' . $month, $kb);
$mo = ($r['p']['pay_type'] ?? '') === 'monthly'; $curS = number_format((int) ($r['p']['rate_sen'] ?? 0) / 100, 2, '.', ''); $stp = self::$steps ?: [1200, 1300, 1350, 1500, 1550, 1600, 1700, 1800, 1900, 2000, 2300]; $opt = ''; $hit = false;
            foreach ($stp as $o) { $isCur = (float) $curS === (float) $o; $hit = $hit || $isCur; $opt .= '<option value="' . $o . '.00"' . ($isCur ? ' selected' : '') . '>' . $o . '</option>'; }
            if (!$hit && (float) $curS > 0) $opt .= '<option value="' . fe($curS) . '" selected>' . fe(rtrim(rtrim($curS, '0'), '.')) . ' (semasa, bukan dalam tangga)</option>';
            $baseF = $mo ? '<label>Gaji pokok bulanan (RM)<select name="rate">' . $opt . '</select></label><p class="muted small">Disimpan juga ke profil staf dan terpakai pada kadar semasa.</p>' : '<p class="muted small">Jenis gaji bukan bulanan: ubah kadar di tab Gaji.</p>';
            $iu = $r['imbu'] ?? null; $ird = self::$imbRules['all'] ?? ['t' => 0, 'rm' => 0.0];
            $imTx = []; foreach (FmPayRun::tiers($iu ?? ($ird ?? [])) as $it) $imTx[] = (int) $it[0] . ' pt = RM ' . number_format((float) $it[1], 2);
            $impF = '<p class="muted small">Sasaran imbuhan ' . ($iu !== null ? 'staf ini' : '(umum)') . ': ' . ($imTx ? fe(implode(' · ', $imTx)) : 'belum ditetapkan') . '. Ditetapkan di <a href="staff.php?u=' . rawurlencode((string) ($r['s']['username'] ?? '')) . '">profil staf</a>.</p>';
            $tk = $op = $hy = 0.0; foreach (($r['pdays'] ?? []) as $pd) { $tk += (float) ($pd['rm'] ?? 0); $op += (float) ($pd['acc_rm'] ?? 0); $hy += (float) ($pd['hydro_rm'] ?? 0); }
            $brk = '<table class="fm-sgl-pd fm-pe-brk"><tr><td>Komisen tiket repair</td><td>' . self::rm($tk) . '</td></tr><tr><td>Komisen Opay</td><td>' . self::rm($op) . '</td></tr><tr><td>Komisen hydrogel</td><td>' . self::rm($hy) . '</td></tr><tr><td><strong>Jumlah automatik</strong></td><td><strong>' . self::rm($r['auto']) . '</strong></td></tr></table>';
            if (!$lockC) $dl .= self::dlg('pe-' . $uid, 'Edit komisen ' . $r['s']['name'], '<form method="post" action="attendance.php">' . self::hid('senarai', ['do' => 'pr_comm', 'uid' => $uid] + $hid)
                . '<p class="muted small">Komisen Point staf (tiket, Opay dan hydrogel) bulan ' . fe($month) . '. Isi jumlah lain jika ada kekeliruan, kosongkan untuk guna automatik.</p>' . $brk
                . '<label>Komisen (RM)<input name="amount" inputmode="decimal" value="' . ($r['over'] !== null ? fe(number_format($r['over'], 2, '.', '')) : '') . '" placeholder="' . fe(number_format($r['auto'], 2, '.', '')) . '" autocomplete="off"></label>' . $impF
                . '<div class="fm-actions"><button type="submit">Simpan</button> <button type="button" class="ghost" data-fm-close>Batal</button></div></form>'
                . '<p class="small"><a href="attendance.php?t=gaji&amp;m=' . fe($month) . '">Kadar, OT dan pecahan gaji</a></p>');
        }
        return $h . '<div class="fm-table-wrap"><table class="fm-list fm-sgl"><thead><tr><th class="fm-bil">Bil</th><th>Staf</th><th>Asas</th><th>OT</th><th>Elaun</th><th>Komisen</th><th>Lewat</th><th>Potongan</th><th>Advance</th><th>KWSP</th><th>SOCSO</th><th>EIS</th><th>Bersih</th><th>Status</th><th class="fm-noprint"></th></tr></thead><tbody>' . $tr . '</tbody></table></div>'
            . '<p class="muted small">Semua jumlah dalam RM. Lewat = tolakan lewat masuk. Potongan = tidak hadir dan cuti tanpa gaji. KWSP/SOCSO/EIS ditolak hanya jika suis Hidup. Komisen bertanda * diubah owner. Gaji disahkan dikunci: kehadiran atau kadar yang diubah kemudian tidak mengubah angka ini sehingga dibuka semula.</p></div>' . $dl;
    }

    public static function gaji(array $rows, string $month, string $notice, string $error): string
    {
        $dl = '';
        $tot = ['base' => 0.0, 'ot' => 0.0, 'ded' => 0.0, 'net' => 0.0];
        $h = '<div class="fm-gaji"><div class="row"><h2>Gaji &amp; laporan</h2><div class="fm-btn-row fm-noprint"><a class="btn ghost" href="attendance.php?t=gaji&amp;m=' . fe($month) . '&amp;csv=1">Muat turun CSV gaji</a><button type="button" class="btn ghost" data-fm-print>Cetak laporan</button></div></div>' . self::notice($notice, $error)
            . '<div class="fm-gtools fm-noprint"><form class="panel fm-card inline" method="get" action="attendance.php"><input type="hidden" name="t" value="gaji"><label>Bulan<input type="month" name="m" value="' . fe($month) . '" max="' . date('Y-m') . '" required></label><button type="submit">Papar</button></form><input type="search" class="fm-search" data-fm-search="fm-gaji-tbl" placeholder="Cari nama staf..." aria-label="Cari nama staf"></div>'
            . '<p class="muted small">Gaji dikira daripada kehadiran, OT, lewat dan cuti. Advance/pinjaman dipotong ikut rekod yang sudah dibayar (advance bulan dibayar, pinjaman mulai bulan berikutnya). Tuntutan claim dibayar berasingan dan tidak termasuk di sini.</p>';
        if (!$rows) return $h . '<p class="muted">Tiada staf.</p></div>';
        $inc = 0.0; $dd = 0.0; $net = 0.0; $chk = 0;
        foreach ($rows as $r) {
            $c = $r['c'];
            $inc += $c['base'] + $c['leavePay'] + $c['holidayPay'] + $c['otPay'] + $c['allowance'] + $c['comm'];
            $dd += $c['lateDeduct'] + $c['absentDeduct'] + $c['unpaidDeduct'] + $c['advDeduct'];
            $net += $c['net'];
            if (!$c['hasPay'] || $c['openDays'] > 0) $chk++;
        }
        $h .= '<div class="fm-tiles"><div class="fm-tile fm-tile-warn"><span>Jumlah gaji bersih</span><strong>' . self::rm($net) . '</strong></div><div class="fm-tile fm-tile-ok"><span>Pendapatan</span><strong>' . self::rm($inc) . '</strong></div><div class="fm-tile fm-tile-bad"><span>Potongan</span><strong>' . self::rm($dd) . '</strong></div><div class="fm-tile fm-tile-pur"><span>Perlu semak</span><strong>' . $chk . ' staf</strong></div></div>';
        $cnt = ['all' => count($rows), 'chk' => 0, 'ok' => 0, 'daily' => 0, 'weekly' => 0, 'monthly' => 0, 'hourly' => 0];
        foreach ($rows as $r) { $c0 = $r['c']; if (!$c0['hasPay'] || $c0['openDays'] > 0) $cnt['chk']++; else $cnt['ok']++; if ($c0['hasPay'] && isset($cnt[$c0['type']])) $cnt[$c0['type']]++; }
        $chipsF = ['all' => 'Semua', 'chk' => 'Perlu semak', 'ok' => 'Sedia', 'daily' => 'Harian', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan', 'hourly' => 'Sejam'];
        $h .= '<div class="fm-chips fm-noprint" role="group" aria-label="Tapis staf">';
        foreach ($chipsF as $k => $l) $h .= '<button type="button" class="fm-chip' . ($k === 'all' ? ' fm-chip-on' : '') . '" data-fm-chip="' . $k . '">' . fe($l) . ' <strong>' . $cnt[$k] . '</strong></button>';
        $h .= '</div><div class="fm-gcards" id="fm-gaji-tbl">';
        foreach ($rows as $r) {
            $c = $r['c']; $uid = (int) $r['s']['id']; $p = $r['p'] ?? FmAttPay::defaults();
            $ded = $c['lateDeduct'] + $c['absentDeduct'] + $c['unpaidDeduct'] + $c['advDeduct'];
            $base = $c['base'] + $c['leavePay'] + $c['holidayPay'];
            $tot['base'] += $base; $tot['ot'] += $c['otPay']; $tot['ded'] += $ded; $tot['net'] += $c['net'];
            $ini = strtoupper(mb_substr((string) $r['s']['name'], 0, 2));
            $warn = !$c['hasPay'] ? 'Gaji belum ditetapkan' : (FmAttPay::suspect($r['p'] ?? null) ? 'Kadar nampak salah: ' . strtolower(FmAttPay::TYPES[$c['type']] ?? '') . ' RM' . number_format((int) ($r['p']['rate_sen'] ?? 0) / 100, 0) . '. Tukar kepada Bulanan' : ($c['openDays'] > 0 ? $c['openDays'] . ' hari tiada punch balik' : ($c['otPendingMin'] > 0 ? 'OT ' . FmAttPro::fmtMin($c['otPendingMin']) . ' menunggu' : '')));
            $stat = static fn (string $l, string $v, string $cl = ''): string => '<div class="fm-gst' . ($cl !== '' ? ' ' . $cl : '') . '"><span>' . fe($l) . '</span><b>' . $v . '</b></div>';
            $h .= '<article class="fm-gcard" data-fm-g="' . (!$c['hasPay'] || $c['openDays'] > 0 ? 'chk' : 'ok') . ' ' . ($c['hasPay'] ? fe($c['type']) : 'none') . '"><header><span class="fm-av">' . fe($ini) . '</span><div><strong>' . fe((string) $r['s']['name']) . '</strong><p class="muted small">' . ($c['hasPay'] ? fe(FmAttPay::TYPES[$c['type']]) . ' · ' . self::rm((int) $p['rate_sen'] / 100) : 'Tetapan gaji belum dibuat') . '</p></div><div class="fm-gnet"><span>Gaji bersih</span><strong>' . ($c['hasPay'] ? self::rm($c['net']) : '-') . '</strong></div></header>'
                . ($warn !== '' ? '<p class="fm-gwarn">' . fe($warn) . '</p>' : '')
                . '<div class="fm-gstats">' . $stat('Hadir', $c['presentDays'] . ' hari', 'ok') . $stat('Jam kerja', fe(FmAttPro::fmtMin($c['workedMin']))) . $stat('Tidak hadir', $c['absent'] . ' hari', $c['absent'] > 0 ? 'bad' : '') . $stat('Lewat', $c['lateCount'] . ' kali', $c['lateCount'] > 0 ? 'warn' : '') . $stat('OT dibayar', fe(FmAttPro::fmtMin($c['otMin']))) . $stat('Lupa punch', (string) $c['openDays'], $c['openDays'] > 0 ? 'bad' : '') . '</div>'
                . '<div class="fm-gsum"><div class="fm-gin"><span>Pendapatan</span><strong>+' . self::rm($base + $c['otPay'] + $c['allowance'] + $c['comm']) . '</strong></div><div class="fm-gout"><span>Potongan</span><strong>-' . self::rm($ded) . '</strong></div></div>'
                . '<div class="fm-att-acts fm-gacts fm-noprint">' . self::btn('gj-' . $uid, 'Pecahan gaji') . self::btn('gp-' . $uid, $c['hasPay'] ? 'Kadar' : 'Tetapkan gaji') . '<a class="btn ghost" href="attendance.php?t=bulanan&amp;u=' . $uid . '&amp;m=' . fe($month) . '">Butiran bulan</a></div></article>';
            $det = static fn (string $l, string $v): string => '<tr><td>' . fe($l) . '</td><td class="num">' . $v . '</td></tr>';
            $dl .= self::dlg('gj-' . $uid, 'Gaji ' . $r['s']['name'] . ' · ' . $month, '<div class="fm-table-wrap fm-gdet"><table class="fm-list"><tbody>'
                . $det('Asas (' . $c['baseNote'] . ')', self::rm($c['base'])) . ($c['leavePay'] > 0 ? $det('Cuti berbayar (' . $c['paidLeave'] . ' hari)', self::rm($c['leavePay'])) : '') . ($c['holidayPay'] > 0 ? $det('Cuti umum berbayar (' . $c['phDays'] . ' hari)', self::rm($c['holidayPay'])) : '')
                . ($c['comm'] > 0 ? $det('Komisen', self::rm($c['comm'])) : '') . $det('OT dibayar (' . FmAttPro::fmtMin($c['otMin']) . ')', self::rm($c['otPay'])) . $det('Elaun tetap', self::rm($c['allowance']))
                . ($c['lateDeduct'] > 0 ? $det('Potongan lewat (' . $c['lateCount'] . ' kali, ' . FmAttPro::fmtMin($c['lateMin']) . ($c['shortMin'] ? '; kurang jam ' . FmAttPro::fmtMin($c['shortMin']) : '') . ')', '-' . self::rm($c['lateDeduct'])) : '')
                . ($c['absentDeduct'] > 0 ? $det('Tidak hadir (' . $c['absent'] . ' hari)', '-' . self::rm($c['absentDeduct'])) : '') . ($c['unpaidDeduct'] > 0 ? $det('Cuti tanpa gaji (' . $c['unpaidLeave'] . ' hari)', '-' . self::rm($c['unpaidDeduct'])) : '')
                . implode('', array_map(fn (array $a): string => $det(($a['kind'] === 'loan' ? 'Ansuran pinjaman ' : 'Advance ') . $a['n'] . '/' . $a['of'], '-' . self::rm($a['amt'])), $c['adv']))
                . '<tr><td><strong>Gaji bersih</strong></td><td class="num"><strong>' . self::rm($c['net']) . '</strong></td></tr></tbody></table></div>'
                . ($c['openDays'] > 0 ? '<p class="error">' . $c['openDays'] . ' hari tiada Check Out. Betulkan di tab Harian sebelum bayar.</p>' : '') . ($c['hasPay'] ? '' : '<p class="error">Kadar gaji belum ditetapkan untuk staf ini.</p>')
                . '<div class="fm-btn-row">' . self::CLOSE . '</div>');
            $dl .= self::dlg('gp-' . $uid, 'Kadar gaji ' . $r['s']['name'], '<form method="post" action="attendance.php">' . self::hid('gaji', ['do' => 'pay', 'uid' => $uid, 'm' => $month]) . (true ? '<p class="muted small">Gaji Bulanan: pilih gaji pokok daripada tangga gaji (sama dengan profil staf, disimpan ke profil juga). Harian, Sejam atau Mingguan guna kadar yang ditaip di sini.</p>' : '')
                . '<label>Jenis gaji<select name="pay_type">' . implode('', array_map(static fn (string $k, string $l): string => '<option value="' . $k . '"' . ($p['pay_type'] === $k ? ' selected' : '') . '>' . fe($l) . '</option>', array_keys(FmAttPay::TYPES), FmAttPay::TYPES)) . '</select></label>'
                . '<div class="fm-btn-row"><label>Kadar (RM sehari / sejam / seminggu) atau Gaji pokok (bulanan)<span class="fm-ratew">' . self::rateField($p) . '</span></label><label>Kadar OT (RM sejam)<input name="ot_rate" inputmode="decimal" maxlength="9" value="' . fe(number_format((int) $p['ot_rate_sen'] / 100, 2, '.', '')) . '" required></label></div>'
                . '<input type="hidden" name="late_mode" value="' . fe((string) $p['late_mode']) . '"><input type="hidden" name="late_rate" value="' . fe(number_format((int) $p['late_rate_sen'] / 100, 2, '.', '')) . '"><p class="muted small">Potongan lewat dikira sama untuk semua staf: gaji sehari ÷ 7.5 jam ÷ 60 × minit lewat (staf gaji jam tidak ditolak lagi kerana dibayar ikut jam).</p>'
                . '<div class="fm-btn-row"><label>Elaun tetap sebulan (RM)<input name="allowance" inputmode="decimal" maxlength="9" value="' . fe(number_format((int) $p['allowance_sen'] / 100, 2, '.', '')) . '" required></label></div>'
                . '<p class="muted small">Komisen dikira automatik dari Point staf (tiket repair, Opay dan hydrogel), sama dengan pengiraan point. Lihat dan ubah di Senarai gaji.</p>'
                . '<div class="fm-btn-row"><label>Hari kerja sebulan (gaji bulanan)<input name="monthly_workdays" inputmode="numeric" maxlength="2" value="' . (int) $p['monthly_workdays'] . '" required></label><label>Hari bayaran (gaji mingguan)<select name="pay_day">' . implode('', array_map(static fn (int $i): string => '<option value="' . $i . '"' . ((int) $p['pay_day'] === $i ? ' selected' : '') . '>' . fe(FmAttPro::DAYS[$i]) . '</option>', range(0, 6))) . '</select></label></div>'
                . '<div class="fm-btn-row"><button type="submit">Simpan kadar</button>' . self::CLOSE . '</div></form>');
        }
        $h .= '</div></div>';
        return $h . $dl;
    }

    // ---------- Owner: Jejak lokasi ----------
    private static function map(mixed $lat, mixed $lng): string { return 'https://www.google.com/maps?q=' . rawurlencode((string) $lat . ',' . (string) $lng); }

    public static function jejak(array $live, array $history, ?array $who, string $day, array $settings, array $mapLocs = []): string
    {
        $h = '<div class="row"><h2>Jejak lokasi</h2><a class="btn ghost" href="attendance.php?t=jejak">Muat semula</a></div>'
            . '<p class="muted small">Lokasi staf direkod setiap ' . (int) $settings['track_interval_min'] . ' minit selepas Check In hingga Check Out, selagi sistem dibuka pada telefon staf dan skrin menyala. ' . ((int) $settings['track_enabled'] === 1 ? '' : '<strong>Jejak lokasi dimatikan dalam Tetapan.</strong> ') . 'Dianggap hilang selepas ' . (int) $settings['track_stale_min'] . ' minit tanpa lokasi.</p>';
        $pts = []; $liveP = [];
        foreach ($history as $q) $pts[] = ['lat' => (float) $q['lat'], 'lng' => (float) $q['lng'], 't' => date('h:i A', strtotime((string) $q['at_time'])), 'in' => $q['inside'] === null ? null : (int) $q['inside'] === 1];
        foreach ($live as $r) if ($r['working'] && $r['p'] !== null) $liveP[] = ['lat' => (float) $r['p']['lat'], 'lng' => (float) $r['p']['lng'], 'n' => (string) $r['s']['name'], 'in' => !$r['outside']];
        $h .= '<div class="fm-map" data-fm-map data-locs="' . fe((string) json_encode($mapLocs)) . '" data-track="' . fe((string) json_encode($pts)) . '" data-live="' . fe((string) json_encode($liveP)) . '" role="img" aria-label="Peta jejak lokasi"></div><p class="muted small">Peta dimuat dari OpenStreetMap. Koordinat staf tidak dihantar ke luar; hanya petak peta yang diminta dan alamat IP pelayar anda.</p>';
        $rows = '';
        foreach ($live as $r) {
            if (!$r['working'] && $r['p'] === null) continue;
            $p = $r['p'];
            $stat = !$r['working'] ? '<span class="fm-pill fm-st">Sudah balik</span>' : ($r['outside'] ? '<span class="fm-pill fm-st fm-st-rejected">Luar kawasan</span>' : ($r['stale'] ? '<span class="fm-pill fm-st fm-bd-bad">Tiada lokasi</span>' : '<span class="fm-pill fm-st fm-st-approved">Dalam kawasan</span>'));
            $rows .= '<tr><td><strong>' . fe((string) $r['s']['name']) . '</strong><br><span class="muted small">' . fe((string) ($r['s']['branch_name'] ?? '-')) . '</span></td><td>' . $stat . '</td><td>' . ($p === null ? '-' : fe(date('H:i', strtotime((string) $p['at_time']))) . ' <span class="muted small">(' . (int) $r['age'] . ' min lalu)</span>') . '</td><td>' . ($p === null || $p['distance_m'] === null ? '-' : (int) $p['distance_m'] . ' m (±' . (int) $p['accuracy_m'] . ')') . '</td>'
                . '<td>' . ($p === null ? '' : '<a class="btn ghost" href="' . fe(self::map($p['lat'], $p['lng'])) . '" rel="noopener noreferrer" target="_blank">Peta</a> ') . '<a class="btn ghost" href="attendance.php?t=jejak&amp;u=' . (int) $r['s']['id'] . '&amp;d=' . fe($day) . '">Sejarah</a></td></tr>';
        }
        $h .= $rows === '' ? '<p class="muted">Tiada staf sedang bekerja atau berlokasi hari ini.</p>' : '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Staf</th><th>Status</th><th>Lokasi terakhir</th><th>Jarak dari cawangan</th><th>Tindakan</th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
        if ($who !== null) {
            $h .= '<h3>Sejarah ' . fe((string) $who['name']) . ' · ' . fe(date('d/m/Y', strtotime($day))) . '</h3>';
            if (!$history) $h .= '<p class="muted">Tiada rekod lokasi hari ini.</p>';
            else {
                $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Masa</th><th>Kawasan</th><th>Jarak</th><th>Peta</th></tr></thead><tbody>';
                foreach ($history as $p) $h .= '<tr><td>' . fe(date('H:i', strtotime((string) $p['at_time']))) . '</td><td>' . ($p['inside'] === null ? '-' : ((int) $p['inside'] === 1 ? 'Dalam' : '<strong>Luar</strong>')) . '</td><td>' . ($p['distance_m'] === null ? '-' : (int) $p['distance_m'] . ' m (±' . (int) $p['accuracy_m'] . ')') . '</td><td><a href="' . fe(self::map($p['lat'], $p['lng'])) . '" rel="noopener noreferrer" target="_blank">Buka</a></td></tr>';
                $h .= '</tbody></table></div>';
            }
        }
        return $h;
    }

    // ---------- Owner: Bayaran mingguan ----------
    public static function mingguan(array $rows, string $wk, string $notice, string $error): string
    {
        $from = date('Y-m-d', strtotime($wk . ' -6 days'));
        $h = '<div class="row"><h2>Bayaran mingguan</h2></div>' . self::notice($notice, $error)
            . '<form class="panel fm-card inline" method="get" action="attendance.php"><input type="hidden" name="t" value="mingguan"><label>Tarikh bayaran<input type="date" name="d" value="' . fe($wk) . '" required></label><button type="submit">Papar</button></form>'
            . '<p class="muted small">Gaji mingguan dan komisen untuk ' . fe(date('d/m/Y', strtotime($from))) . ' hingga ' . fe(date('d/m/Y', strtotime($wk))) . ' (bayar ' . fe(FmAttPro::DAYS[(int) date('w', strtotime($wk))]) . '). Pilih tarikh hari bayaran yang betul. Elaun bulanan dan potongan advance dikira pada hari bayaran terakhir bulan.</p>';
        if ($wk > date('Y-m-d')) $h .= '<p class="notice">Minggu ini belum habis; jumlah berubah ikut punch sehingga ' . fe(date('d/m/Y', strtotime($wk))) . '.</p>';
        if (!$rows) return $h . '<p class="muted">Tiada staf bergaji mingguan pada hari bayaran ini atau berkomisen. Tetapkan di tab Gaji, butang Kadar.</p>';
        $total = array_sum(array_column($rows, 'total'));
        $h .= '<p class="fm-chips"><span class="fm-chip">Jumlah perlu dibayar: <strong>' . self::rm($total) . '</strong></span></p>';
        $dl = '';
        foreach ($rows as $r) {
            $uid = (int) $r['s']['id']; $p = $r['p']; $c = $r['c'];
            $line = static fn (string $l, string $v): string => '<tr><td>' . fe($l) . '</td><td class="num">' . $v . '</td></tr>';
            $t = '';
            if ($r['weekly']) {
                $t .= $line(($r['comm']['manual'][$wk] ?? null) !== null ? 'Gaji manual' : 'Gaji asas', self::rm($c['base']));
                if ($c['absentDeduct'] > 0) $t .= $line('Potongan tidak hadir (' . $c['absent'] . ' hari)', '-' . self::rm($c['absentDeduct']));
                if ($c['unpaidDeduct'] > 0) $t .= $line('Cuti tanpa gaji (' . $c['unpaidLeave'] . ' hari)', '-' . self::rm($c['unpaidDeduct']));
                if ($c['otPay'] > 0) $t .= $line('OT (' . FmAttPro::fmtMin($c['otMin']) . ')', self::rm($c['otPay']));
                if ($c['lateDeduct'] > 0) $t .= $line('Potongan lewat / kurang jam', '-' . self::rm($c['lateDeduct']));
                if ($c['allowance'] > 0) $t .= $line('Elaun bulanan', self::rm($c['allowance']));
                foreach ($c['adv'] as $a) $t .= $line('Potongan ' . ($a['kind'] === 'loan' ? 'pinjaman ' : 'advance ') . $a['n'] . '/' . $a['of'], '-' . self::rm($a['amt']));
            }
            foreach ($r['comm']['rows'] as $x) if ($x['kind'] === 'comm') $t .= '<tr><td>Komisen' . ($x['note'] ? ' · ' . fe((string) $x['note']) : '') . ($x['basis'] !== null ? ' · asas ' . fe((string) $x['basis']) : '') . '</td><td class="num">' . self::rm((int) $x['amount_sen'] / 100) . ' <form class="fm-inline-form" method="post" action="attendance.php">' . self::hid('mingguan', ['do' => 'comm_del', 'id' => (int) $x['id'], 'd' => $wk]) . '<button type="submit" class="ghost fm-att-b" aria-label="Padam komisen">Padam</button></form></td></tr>';
            $h .= '<section class="panel fm-card"><div class="row"><h3>' . fe((string) $r['s']['name']) . '</h3><span class="fm-chip">' . ($r['weekly'] ? 'Mingguan ' . self::rm((int) $p['rate_sen'] / 100) : 'Komisen sahaja') . '</span></div>'
                . '<div class="fm-table-wrap"><table class="fm-list"><tbody>' . $t . '<tr><td><strong>Bayar ' . fe(date('d/m/Y', strtotime($wk))) . '</strong></td><td class="num"><strong>' . self::rm($r['total']) . '</strong></td></tr></tbody></table></div>'
                . ($r['weekly'] && $c['openDays'] > 0 ? '<p class="error">' . $c['openDays'] . ' hari tiada Check Out minggu ini.</p>' : '')
                . '<div class="fm-att-acts">' . ($r['weekly'] ? self::btn('wm-' . $uid, 'Gaji manual') : '') . ($p['commission_type'] !== 'none' ? self::btn('wc-' . $uid, '+ Komisen') : '') . '</div></section>';
            if ($r['weekly']) $dl .= self::dlg('wm-' . $uid, 'Gaji manual ' . $r['s']['name'], '<form method="post" action="attendance.php">' . self::hid('mingguan', ['do' => 'wk_manual', 'uid' => $uid, 'pay_date' => $wk, 'd' => $wk])
                . '<label>Gaji minggu ini (RM)<input name="amount" inputmode="decimal" maxlength="9" value="' . fe(isset($r['comm']['manual'][$wk]) ? number_format($r['comm']['manual'][$wk], 2, '.', '') : '') . '" required></label><label>Catatan<input name="note" maxlength="120"></label><p class="muted small">Bila diisi, potongan tidak hadir, lewat dan OT minggu ini diabaikan. Isi semula untuk menggantikan.</p><div class="fm-btn-row"><button type="submit">Simpan</button>' . self::CLOSE . '</div></form>');
            if ($p['commission_type'] !== 'none') $dl .= self::dlg('wc-' . $uid, 'Komisen ' . $r['s']['name'], '<form method="post" action="attendance.php">' . self::hid('mingguan', ['do' => 'comm_add', 'uid' => $uid, 'pay_date' => $wk, 'd' => $wk])
                . ($p['commission_type'] === 'manual' ? '' : '<label>' . ($p['commission_type'] === 'percent' ? 'Jumlah jualan (RM) × ' . rtrim(rtrim(number_format((int) $p['commission_rate_sen'] / 100, 2), '0'), '.') . '%' : 'Bilangan unit × ' . self::rm((int) $p['commission_rate_sen'] / 100)) . '<input name="basis" inputmode="decimal" maxlength="12"></label>')
                . '<label>Komisen (RM)<input name="amount" inputmode="decimal" maxlength="9" required></label><label>Catatan<input name="note" maxlength="120" placeholder="cth. Axia ABC1234"></label><div class="fm-btn-row"><button type="submit">Tambah</button>' . self::CLOSE . '</div></form>');
        }
        return $h . $dl;
    }
}

/** V2.221 Laporan HR (owner): ringkasan, gaji, OT, cuti dan caruman KWSP + SOCSO + EIS dalam satu halaman. */
final class FmHrPages
{
    public const VIEWS = ['' => 'Ringkasan', 'gaji' => 'Jumlah gaji', 'ot' => 'OT', 'cuti' => 'Cuti', 'caruman' => 'KWSP, SOCSO & EIS'];
    private const MONTHS = ['', 'Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];

    public static function url(array $p): string
    {
        return 'attendance.php?' . http_build_query(['t' => 'laporan'] + array_filter($p, static fn ($v): bool => $v !== '' && $v !== 0 && $v !== null && $v !== false));
    }

    public static function monthName(string $m): string { return self::MONTHS[(int) substr($m, 5)] . ' ' . substr($m, 0, 4); }
    private static function rm(float $v): string { return 'RM' . number_format($v, 2); }
    /** Sel nombor: sifar ditunjuk malap supaya angka sebenar mudah dilihat. */
    private static function n(float $v, string $cl = ''): string { return '<td class="fm-num' . ($cl !== '' ? ' ' . $cl : '') . '">' . (abs($v) < 0.005 ? '<span class="fm-slr-z">–</span>' : number_format($v, 2)) . '</td>'; }
    private static function s(int $sen, string $cl = ''): string { return self::n($sen / 100, $cl); }
    private static function tile(string $l, string $v, string $cl = ''): string { return '<div class="fm-tile' . ($cl !== '' ? ' fm-tile-' . $cl : '') . '"><span>' . fe($l) . '</span><strong>' . $v . '</strong></div>'; }
    private static function who(array $s): string { return '<td><b>' . fe((string) $s['name']) . '</b><span class="muted">' . fe((string) ($s['branch_name'] ?? '-')) . '</span></td>'; }

    /** Tajuk, tab dan bar tapisan. $extra = medan tambahan dalam borang. */
    private static function top(string $v, string $title, string $sub, array $f, array $branches, string $extra, bool $csv = true): string
    {
        $h = '<div class="fm-lh"><p class="fm-chips fm-atabs fm-noprint">';
        foreach (self::VIEWS as $k => $l) $h .= '<a class="fm-chip' . ($k === $v ? ' fm-chip-on" aria-current="page' : '') . '" href="' . fe(self::url(['v' => $k, 'm' => $f['m'], 'branch' => $f['branch'], 'l' => $f['l']])) . '">' . fe($l) . '</a>';
        $h .= '</p><div class="row fm-lh-top"><div><h2>' . fe($title) . '</h2><p class="muted small">' . $sub . '</p></div>';
        if ($v === '') return $h . '</div>';
        $h .= '<div class="fm-lh-act fm-noprint">' . ($csv ? '<a class="btn ghost" href="' . fe(self::url(['v' => $v, 'csv' => 1] + $f)) . '">Muat turun CSV</a>' : '') . '<button type="button" class="btn ghost" data-fm-print hidden>Cetak / simpan PDF</button></div></div>';
        $bo = '<option value="0">Semua cawangan</option>';
        foreach ($branches as $b) $bo .= '<option value="' . (int) $b['id'] . '"' . ((int) $b['id'] === $f['branch'] ? ' selected' : '') . '>' . fe((string) $b['name']) . '</option>';
        return $h . '<div class="fm-hbar fm-noprint"><form method="get" action="attendance.php" data-fm-auto><input type="hidden" name="t" value="laporan"><input type="hidden" name="v" value="' . $v . '">' . $extra
            . '<select name="branch" aria-label="Cawangan">' . $bo . '</select><input type="search" name="q" aria-label="Cari nama staf" value="' . fe($f['q']) . '" maxlength="60" placeholder="Cari nama staf" autocomplete="off"><button type="submit">Papar</button>'
            . ($f['branch'] > 0 || $f['q'] !== '' ? '<a class="btn ghost fm-hreset" href="' . fe(self::url(['v' => $v, 'm' => $f['m'], 'l' => $f['l']])) . '">Reset</a>' : '') . '</form></div>';
    }

    private static function month(array $f, string $label = 'Bulan'): string
    {
        return '<input type="month" name="m" aria-label="' . $label . '" value="' . fe($f['m']) . '" min="' . FmStatutory::FIRST_MONTH . '" max="' . date('Y-m') . '" required>';
    }
    private static function lindung(array $f): string
    {
        return '';
    }
    /** Nota staf yang perlu disemak sebelum angka digunakan. */
    private static function flags(array $rows): string
    {
        $g = [];
        foreach ($rows as $r) foreach ($r['st']['flags'] as $x) $g[$x] = ($g[$x] ?? 0) + 1;
        if (!$g) return '';
        $o = [];
        foreach ($g as $k => $n) $o[] = fe($k) . ': <b>' . $n . '</b> staf';
        return '<p class="fm-lh-warn">Perlu semak: ' . implode(' · ', $o) . '</p>';
    }

    public static function home(array $f): string
    {
        $c = static fn (string $v, string $tag, string $cl, string $t, string $d): string => '<a class="fm-lh-card" href="' . fe(self::url(['v' => $v, 'm' => $f['m']])) . '"><span class="fm-lh-tag fm-lh-' . $cl . '">' . $tag . '</span><span class="fm-lh-go" aria-hidden="true">↗</span><strong>' . $t . '</strong><span class="muted">' . $d . '</span></a>';
        return self::top('', 'Laporan HR', 'Pilih laporan gaji, OT, cuti atau caruman untuk semakan terperinci.', $f, [], '')
            . '<div class="fm-lh-cards">' . $c('gaji', 'Gaji', 'blue', 'Jumlah gaji', 'Gaji kasar, potongan, caruman dan gaji bersih setiap staf.')
            . $c('ot', 'Kelulusan', 'amber', 'Ringkasan OT', 'Minit dan bayaran OT mengikut staf dan bulan.')
            . $c('cuti', 'Cuti', 'green', 'Ringkasan cuti', 'Baki cuti setiap staf dan cuti yang diluluskan.')
            . $c('caruman', 'Berkanun', 'grey', 'KWSP, SOCSO &amp; EIS', 'Caruman pekerja dan majikan dalam satu halaman.') . '</div></div>';
    }

    public static function gaji(array $rows, array $f, array $branches): string
    {
        $h = self::top('gaji', 'Jumlah gaji ' . self::monthName($f['m']), 'Dikira terus daripada tab Gaji di Kehadiran, kemudian ditolak caruman pekerja.', $f, $branches, self::month($f) . self::lindung($f));
        $t = array_fill_keys(['asas', 'elaun', 'komisen', 'ot', 'kasar', 'pot', 'kwsp', 'socso', 'eis', 'adv', 'net'], 0.0); $b = '';
        foreach ($rows as $i => $r) {
            $c = $r['c']; $s = $r['st'];
            $x = ['asas' => $c['base'] + $c['leavePay'] + $c['holidayPay'], 'elaun' => $c['allowance'], 'komisen' => $c['comm'], 'ot' => $c['otPay'], 'kasar' => $r['gross'], 'pot' => $r['ded'], 'kwsp' => $s['epfEe'] / 100, 'socso' => ($s['socEe'] + $s['lindung']) / 100, 'eis' => $s['eisEe'] / 100, 'adv' => $c['advDeduct'], 'net' => $r['net']];
            foreach ($x as $k => $v) $t[$k] += $v;
            $b .= '<tr><td>' . ($i + 1) . '</td>' . self::who($r['s']);
            foreach ($x as $k => $v) $b .= self::n($v, $k === 'net' || $k === 'kasar' ? 'fm-lh-b' : '');
            $b .= '</tr>';
        }
        $h .= '<div class="fm-tiles">' . self::tile('Jumlah staf', (string) count($rows), 'pur') . self::tile('Gaji kasar', self::rm($t['kasar']), 'ok') . self::tile('Potongan + advance', self::rm($t['pot'] + $t['adv']), 'bad') . self::tile('Caruman pekerja', self::rm($t['kwsp'] + $t['socso'] + $t['eis']), 'blue') . self::tile('Gaji bersih', self::rm($t['net']), 'warn') . '</div>' . self::flags($rows);
        if (!$rows) return $h . '<p class="muted">Tiada staf sepadan dengan tapisan ini.</p></div>';
        $h .= '<div class="fm-slr-card fm-slr-scroll"><table class="fm-slr-t"><thead><tr><th>Bil</th><th>Nama staf</th><th>Gaji asas</th><th>Elaun</th><th>Komisen</th><th>OT</th><th>Kasar</th><th>Potongan</th><th>KWSP</th><th>SOCSO</th><th>EIS</th><th>Advance</th><th>Bersih</th></tr></thead><tbody>' . $b . '<tr class="fm-slr-wk"><td></td><td>JUMLAH</td>';
        foreach ($t as $v) $h .= self::n($v);
        return $h . '</tr></tbody></table></div><p class="muted small">Potongan = lewat, tidak hadir dan cuti tanpa gaji. SOCSO termasuk Lindung 24 Jam jika dikira. Gaji bersih di tab Gaji belum ditolak KWSP, SOCSO dan EIS, jadi angkanya lebih tinggi. Claim dibayar berasingan. PCB tidak dikira.</p></div>';
    }

    public static function ot(array $rows, array $f, array $branches): string
    {
        $ms = FmHrReport::months($f['m'], $f['n']);
        $ro = '';
        foreach (FmHrReport::RANGES as $k => $l) $ro .= '<option value="' . $k . '"' . ($k === $f['n'] ? ' selected' : '') . '>' . $l . '</option>';
        $lbl = $f['n'] === 1 ? self::monthName($f['m']) : self::monthName($ms[0]) . ' hingga ' . self::monthName($f['m']);
        $h = self::top('ot', 'Ringkasan OT', fe($lbl), $f, $branches, '<select name="n" aria-label="Julat">' . $ro . '</select>' . self::month($f, 'Bulan akhir'));
        $sum = static fn (string $k): float => (float) array_sum(array_column($rows, $k));
        $h .= '<div class="fm-tiles">' . self::tile('Jumlah minit OT', number_format($sum('min') + $sum('cmin')), 'blue') . self::tile('Staf ada OT', (string) count($rows), 'pur') . self::tile('Jumlah bayaran OT', self::rm($sum('pay') + $sum('cpay')), 'warn') . self::tile('OT menunggu', fe(FmAttPro::fmtMin((int) $sum('pend'))), $sum('pend') > 0 ? 'bad' : '') . '</div>';
        if (!$rows) return $h . '<p class="muted">Tiada OT untuk julat ini.</p></div>';
        $h .= '<div class="fm-slr-card fm-slr-scroll"><table class="fm-slr-t"><thead><tr><th>Bil</th><th>Nama staf</th><th>OT kehadiran</th><th>Menunggu</th><th>Bayaran (RM)</th><th>Claim OT</th><th>Claim (RM)</th><th>Jumlah (RM)</th></tr></thead><tbody>';
        $m = static fn (int $v): string => '<td class="fm-num">' . ($v > 0 ? fe(FmAttPro::fmtMin($v)) : '<span class="fm-slr-z">–</span>') . '</td>';
        foreach ($rows as $i => $r) $h .= '<tr><td>' . ($i + 1) . '</td>' . self::who($r['s']) . $m($r['min']) . $m($r['pend']) . self::n($r['pay']) . $m($r['cmin']) . self::n($r['cpay']) . self::n($r['pay'] + $r['cpay'], 'fm-lh-b') . '</tr>';
        return $h . '<tr class="fm-slr-wk"><td></td><td>JUMLAH</td>' . $m((int) $sum('min')) . $m((int) $sum('pend')) . self::n($sum('pay')) . $m((int) $sum('cmin')) . self::n($sum('cpay')) . self::n($sum('pay') + $sum('cpay')) . '</tr></tbody></table></div><p class="muted small">OT kehadiran = OT daripada punch yang sudah diluluskan. Claim OT = tuntutan di Overtime &amp; claim yang diluluskan atau dibayar. Kalau OT yang sama direkod di kedua-dua tempat, ia dikira dua kali.</p></div>';
    }

    public static function cuti(array $bal, array $lv, array $f, array $branches): string
    {
        $yo = '';
        for ($y = (int) date('Y') + 1; $y >= (int) date('Y') - 1; $y--) $yo .= '<option value="' . $y . '"' . ($y === $f['y'] ? ' selected' : '') . '>Baki ' . $y . '</option>';
        $h = self::top('cuti', 'Ringkasan cuti', 'Baki tahun ' . $f['y'] . ' dan permohonan ' . fe(self::monthName($f['m1'])) . ($f['m1'] !== $f['m2'] ? ' hingga ' . fe(self::monthName($f['m2'])) : ''), $f, $branches,
            '<select name="y" aria-label="Tahun baki">' . $yo . '</select><label class="fm-lh-in">Permohonan <input type="month" name="m1" aria-label="Bulan mula" value="' . fe($f['m1']) . '" required></label><label class="fm-lh-in">hingga <input type="month" name="m2" aria-label="Bulan akhir" value="' . fe($f['m2']) . '" required></label>');
        $al = array_sum(array_map(static fn (array $r): int => $r['balance']['tahunan'], $bal));
        $sum = static fn (string $k): int => (int) array_sum(array_column($lv, $k));
        $h .= '<div class="fm-tiles">' . self::tile('Jumlah staf', (string) count($bal), 'pur') . self::tile('Baki cuti tahunan', $al . ' hari', 'ok') . self::tile('Diluluskan', $sum('approved') . ' hari', 'blue') . self::tile('Menunggu', $sum('pending') . ' hari', 'warn') . self::tile('Ditolak', $sum('rejected') . ' hari', 'bad') . '</div><div class="fm-lh-2">';
        $h .= '<section class="fm-slr-card"><h3>Baki / layak ' . $f['y'] . '</h3>';
        if (!$bal) $h .= '<p class="muted">Tiada staf sepadan.</p>';
        else {
            $cats = ['tahunan' => 'Tahunan', 'sakit' => 'Sakit', 'warded' => 'Warded', 'ganti' => 'Ganti'];
            $h .= '<div class="fm-slr-scroll fm-lh-sc"><table class="fm-slr-t"><thead><tr><th>Nama staf</th>' . implode('', array_map(static fn (string $l): string => '<th>' . $l . '</th>', $cats)) . '</tr></thead><tbody>';
            foreach ($bal as $r) {
                $h .= '<tr>' . self::who(['name' => $r['full_name'], 'branch_name' => $r['branch_name']]);
                foreach ($cats as $k => $_) { $q = $r['quota'][$k] ?? 0; $u = $r['used'][$k] ?? 0; $h .= '<td class="fm-num">' . ($q + $u > 0 ? '<b' . ($r['balance'][$k] < 0 ? ' class="fm-lh-neg"' : '') . '>' . $r['balance'][$k] . '</b> <span class="muted">/ ' . $q . '</span>' : '<span class="fm-slr-z">–</span>') . '</td>'; }
                $h .= '</tr>';
            }
            $h .= '</tbody></table></div>';
        }
        $h .= '</section><section class="fm-slr-card"><h3>Permohonan cuti</h3>';
        if (!$lv) $h .= '<p class="muted">Tiada permohonan dalam julat ini.</p>';
        else {
            $h .= '<div class="fm-slr-scroll fm-lh-sc"><table class="fm-slr-t"><thead><tr><th>Nama staf</th><th>Lulus</th><th>Menunggu</th><th>Tolak</th><th>Jenis</th></tr></thead><tbody>';
            $d = static fn (int $v): string => '<td class="fm-num">' . ($v > 0 ? $v . ' hari' : '<span class="fm-slr-z">–</span>') . '</td>';
            foreach ($lv as $r) $h .= '<tr>' . self::who($r['s']) . $d($r['approved']) . $d($r['pending']) . $d($r['rejected']) . '<td class="fm-num fm-lh-w">' . fe(implode(', ', array_map(static fn (string $k, int $n): string => str_replace('Cuti ', '', FmLeaves::CATS[$k] ?? $k) . ' ' . $n, array_keys($r['cat']), $r['cat']))) . '</td></tr>';
            $h .= '</tbody></table></div>';
        }
        return $h . '</section></div></div>';
    }

    public static function caruman(array $rows, array $f, array $branches): string
    {
        $h = self::top('caruman', 'KWSP, SOCSO & EIS ' . self::monthName($f['m']), 'Caruman pekerja dan majikan daripada gaji bulan ini.', $f, $branches, self::month($f) . self::lindung($f));
        $k = ['wageEpf', 'epfEe', 'epfEr', 'wageSocso', 'socEe', 'lindung', 'socEr', 'eisEe', 'eisEr', 'ee', 'er'];
        $t = [];
        foreach ($k as $x) $t[$x] = (int) array_sum(array_map(static fn (array $r): int => $r['st'][$x], $rows));
        $lin = $t['lindung'] > 0;
        $card = static fn (string $l, string $cl, int $ee, int $er, string $note = ''): string => '<div class="fm-lh-sum fm-tile-' . $cl . '"><h3>' . $l . '</h3><dl><div><dt>Pekerja</dt><dd>' . self::rm($ee / 100) . '</dd></div><div><dt>Majikan</dt><dd>' . self::rm($er / 100) . '</dd></div><div><dt>Jumlah</dt><dd><b>' . self::rm(($ee + $er) / 100) . '</b></dd></div></dl>' . $note . '</div>';
        $h .= '<div class="fm-lh-sums">' . $card('KWSP', 'blue', $t['epfEe'], $t['epfEr']) . $card($lin ? 'SOCSO + Lindung' : 'SOCSO', 'ok', $t['socEe'] + $t['lindung'], $t['socEr']) . $card('EIS', 'pur', $t['eisEe'], $t['eisEr']) . $card('Semua', 'warn', $t['ee'], $t['er']) . '</div>' . self::flags($rows);
        if (!$rows) return $h . '<p class="muted">Tiada staf sepadan dengan tapisan ini.</p></div>';
        $h .= '<div class="fm-slr-card fm-slr-scroll"><table class="fm-slr-t fm-lh-g"><thead><tr><th rowspan="2">Bil</th><th rowspan="2">Nama staf</th><th colspan="3">KWSP</th><th colspan="' . ($lin ? 4 : 3) . '">SOCSO</th><th colspan="2">EIS</th><th colspan="2">Jumlah</th></tr>'
            . '<tr><th class="fm-lh-s">Gaji</th><th>Pekerja</th><th>Majikan</th><th class="fm-lh-s">Gaji</th><th>Pekerja</th>' . ($lin ? '<th>Lindung</th>' : '') . '<th>Majikan</th><th class="fm-lh-s">Pekerja</th><th>Majikan</th><th class="fm-lh-s">Pekerja</th><th>Majikan</th></tr></thead><tbody>';
        $line = static function (array $s) use ($lin): string {
            return self::s($s['wageEpf'], 'fm-lh-s muted') . self::s($s['epfEe']) . self::s($s['epfEr']) . self::s($s['wageSocso'], 'fm-lh-s muted') . self::s($s['socEe']) . ($lin ? self::s($s['lindung']) : '') . self::s($s['socEr']) . self::s($s['eisEe'], 'fm-lh-s') . self::s($s['eisEr']) . self::s($s['ee'], 'fm-lh-s fm-lh-b') . self::s($s['er'], 'fm-lh-b');
        };
        foreach ($rows as $i => $r) $h .= '<tr><td>' . ($i + 1) . '</td>' . self::who($r['s']) . $line($r['st']) . '</tr>';
        return $h . '<tr class="fm-slr-wk"><td></td><td>JUMLAH</td>' . $line($t) . '</tr></tbody></table></div>'
            . '<p class="muted small">Kadar jadual rasmi: KWSP 11% pekerja dan 13% majikan (12% jika gaji melebihi RM5,000); umur 60 ke atas 0% dan 4%; warga asing 2% dan 2%. SOCSO dan EIS ada siling gaji RM6,000. Semua caruman (KWSP, SOCSO, Lindung dan EIS) dikira daripada gaji pokok penuh dalam profil staf, tanpa komisen, imbuhan, elaun, OT dan tanpa tolak lewat atau tidak hadir. Claim OT tidak dikira. Warga asing tidak dikenakan EIS.'
            . ' Lindung 24 Jam (0.75% gaji, pekerja sahaja) dikira automatik untuk semua staf PERKESO mulai Jun 2026; warganegara yang sudah opt-out dimatikan di profil staf (Caruman berkanun dikenakan). Semak dengan i-Akaun KWSP dan PERKESO ASSIST sebelum membayar.</p></div>';
    }

    /** @return list<list<string|int|float>> baris pertama = tajuk */
    public static function csv(string $v, array $rows, array $lv = []): array
    {
        $o = []; $r2 = static fn (float $x): string => number_format($x, 2, '.', '');
        if ($v === 'gaji') {
            $o[] = ['Staf', 'Cawangan', 'Gaji asas', 'Elaun', 'Komisen', 'OT', 'Kasar', 'Potongan', 'KWSP', 'SOCSO', 'Lindung 24 Jam', 'EIS', 'Advance', 'Bersih'];
            foreach ($rows as $r) { $c = $r['c']; $s = $r['st']; $o[] = [$r['s']['name'], $r['s']['branch_name'] ?? '', $r2($c['base'] + $c['leavePay'] + $c['holidayPay']), $r2($c['allowance']), $r2($c['comm']), $r2($c['otPay']), $r2($r['gross']), $r2($r['ded']), $r2($s['epfEe'] / 100), $r2($s['socEe'] / 100), $r2($s['lindung'] / 100), $r2($s['eisEe'] / 100), $r2($c['advDeduct']), $r2($r['net'])]; }
        } elseif ($v === 'caruman') {
            $o[] = ['Staf', 'Cawangan', 'Gaji KWSP', 'KWSP pekerja', 'KWSP majikan', 'Gaji SOCSO/EIS', 'SOCSO pekerja', 'Lindung 24 Jam', 'SOCSO majikan', 'EIS pekerja', 'EIS majikan', 'Jumlah pekerja', 'Jumlah majikan', 'Perlu semak'];
            foreach ($rows as $r) $o[] = [$r['s']['name'], $r['s']['branch_name'] ?? '', ...array_map(static fn (string $k): string => $r2($r['st'][$k] / 100), ['wageEpf', 'epfEe', 'epfEr', 'wageSocso', 'socEe', 'lindung', 'socEr', 'eisEe', 'eisEr', 'ee', 'er']), implode('; ', $r['st']['flags'])];
        } elseif ($v === 'ot') {
            $o[] = ['Staf', 'Cawangan', 'Minit OT kehadiran', 'Minit menunggu', 'Bayaran OT', 'Minit claim OT', 'Claim OT', 'Jumlah'];
            foreach ($rows as $r) $o[] = [$r['s']['name'], $r['s']['branch_name'] ?? '', $r['min'], $r['pend'], $r2($r['pay']), $r['cmin'], $r2($r['cpay']), $r2($r['pay'] + $r['cpay'])];
        } else {
            $h = ['Staf', 'Cawangan'];
            foreach (FmLeaves::QUOTA_CATS as $c) { $n = str_replace('Cuti ', '', FmLeaves::CATS[$c]); array_push($h, $n . ' layak', $n . ' guna', $n . ' baki'); }
            $o[] = [...$h, 'Julat: lulus', 'Julat: menunggu', 'Julat: ditolak'];
            $ix = [];
            foreach ($lv as $l) $ix[(int) $l['s']['id']] = $l;
            foreach ($rows as $r) {
                $x = [$r['full_name'], $r['branch_name'] ?? ''];
                foreach (FmLeaves::QUOTA_CATS as $c) array_push($x, $r['quota'][$c] ?? 0, $r['used'][$c] ?? 0, $r['balance'][$c]);
                $l = $ix[(int) $r['id']] ?? null;
                $o[] = [...$x, $l['approved'] ?? 0, $l['pending'] ?? 0, $l['rejected'] ?? 0];
            }
        }
        return $o;
    }
}

/** V2.350 Borang EA (C.P.8A): senarai, semakan, cetak A4 dan paparan staf. Logik dalam FmEa. */
final class FmEaPages
{
    private static function hid(string $do, array $extra = []): string
    {
        $h = '<input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="t" value="ea"><input type="hidden" name="do" value="' . fe($do) . '">';
        foreach ($extra as $k => $v) $h .= '<input type="hidden" name="' . fe((string) $k) . '" value="' . fe((string) $v) . '">';
        return $h;
    }
    private static function rm(int $sen): string { return number_format($sen / 100, 2); }
    private static function in(int $sen): string { return $sen > 0 ? number_format($sen / 100, 2, '.', '') : ''; }
    private static function dlg(string $id, string $title, string $body): string
    {
        return '<dialog class="fm-modal fm-rc-modal" id="' . fe($id) . '" aria-label="' . fe($title) . '"><div class="fm-thead"><h3>' . fe($title) . '</h3></div>' . $body . '</dialog>';
    }
    private static function icon(string $href, string $label, string $path): string
    {
        return '<a class="fm-ibtn" href="' . fe($href) . '" title="' . fe($label) . '" aria-label="' . fe($label) . '"><svg class="fm-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $path . '</svg></a>';
    }
    private const I_EDIT = '<path d="M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4"/>', I_PRINT = '<path d="M7 9V3h10v6M7 17H4v-7h16v7h-3M7 14h10v7H7z"/>';

    /** @param list<array<string,mixed>> $rows @param array<string,mixed> $f @param list<array<string,mixed>> $branches @param array<string,string> $emp */
    public static function lista(array $rows, int $year, array $f, array $branches, string $notice, string $err, array $emp, array $actor): string
    {
        $n = count($rows); $ok = 0; $rev = 0; $pub = 0;
        foreach ($rows as $r) { if ($r['f']['pub'] !== '') $pub++; elseif ($r['problem'] === '') $ok++; else $rev++; }
        $past = $year < (int) date('Y');
        $h = '<div class="row"><h2>Borang EA ' . $year . '</h2></div>'
            . '<p class="muted small">Penyata gaji setahun (C.P.8A) untuk cukai pendapatan staf. Wajib diberi kepada staf selewat-lewatnya 28 Februari ' . ($year + 1) . '. Angka daripada slip gaji yang sudah Sah, atau ditaip manual.</p>';
        if ($notice !== '') $h .= '<p class="fm-notice" role="status">' . fe($notice) . '</p>';
        if ($err !== '') $h .= '<p class="fm-error" role="alert">' . fe($err) . '</p>';
        $h .= '<div class="fm-sgl-bar fm-noprint"><form class="inline fm-sgl-f" method="get" action="attendance.php" data-fm-auto><input type="hidden" name="t" value="ea"><label>Tahun<select name="y">';
        foreach (FmEa::years() as $y) $h .= '<option value="' . $y . '"' . ($y === $year ? ' selected' : '') . '>' . $y . '</option>';
        $h .= '</select></label><label>Cawangan<select name="branch"><option value="0">Semua</option>';
        foreach ($branches as $b) $h .= '<option value="' . (int) $b['id'] . '"' . ((int) $b['id'] === (int) $f['branch'] ? ' selected' : '') . '>' . fe((string) $b['name']) . '</option>';
        $h .= '</select></label><label>Cari<input type="search" name="q" value="' . fe((string) $f['q']) . '" maxlength="60" placeholder="Nama staf"></label><button type="submit" class="ghost">Cari</button></form></div>';
        $h .= '<div class="fm-sgl-sum"><span class="fm-sgl-st fm-sgl-st-g">Staf <strong>' . $n . '</strong></span><span class="fm-sgl-st fm-sgl-st-g">Lengkap <strong>' . $ok . '</strong></span><span class="fm-sgl-st fm-sgl-st-w">Perlu semak <strong>' . $rev . '</strong></span><span class="fm-sgl-st fm-sgl-st-g">Diterbitkan <strong>' . $pub . ' / ' . $n . '</strong></span>'
            . '<span class="fm-noprint"><button type="button" class="ghost fm-att-b" data-fm-open="ea-emp">Butiran majikan</button>'
            . ($past && $ok > 0 ? ' <button type="button" class="ghost fm-att-b" data-fm-open="ea-pubs">Terbitkan semua lengkap (' . $ok . ')</button>' : '')
            . ($n > 0 ? ' <a class="btn ghost fm-att-b" href="attendance.php?' . fe(http_build_query(['t' => 'ea', 'y' => $year, 'print' => 'all', 'branch' => $f['branch'], 'q' => $f['q']])) . '">Cetak semua</a> <a class="btn ghost fm-att-b" href="attendance.php?' . fe(http_build_query(['t' => 'ea', 'y' => $year, 'csv' => 1, 'branch' => $f['branch'], 'q' => $f['q']])) . '">CSV</a>' : '') . '</span></div>';
        if ($emp['eno'] === '') $h .= '<p class="fm-error" role="alert">No. E majikan belum diisi. Isi di Butiran majikan sebelum menerbitkan EA.</p>';
        if ($n === 0) return $h . '<p class="muted">Tiada staf.</p>' . self::empDlg($emp, $year, $f);
        $h .= '<div class="fm-table-wrap"><table class="fm-list fm-sgl fm-ea-l"><thead><tr><th class="fm-bil">Bil</th><th>Nama</th><th>Bulan Sah</th><th>Pendapatan kasar (B)</th><th>KWSP</th><th>SOCSO + EIS</th><th>PCB</th><th>Status</th><th class="fm-noprint">Tindakan</th></tr></thead><tbody>';
        $i = 0; $dl = '';
        foreach ($rows as $r) {
            $i++; $s = $r['s']; $x = $r['f']; $uid = (int) $s['id'];
            $st = $x['pub'] !== '' ? '<span class="fm-badge fm-ea-ok" title="Diterbitkan ' . fe($x['pub']) . '">Diterbitkan</span>'
                : ($r['problem'] === '' ? '<span class="fm-badge fm-ea-ok">Lengkap</span>' : '<span class="fm-badge fm-badge-0">' . fe($r['problem']) . '</span>');
            $q = ['t' => 'ea', 'y' => $year, 'uid' => $uid];
            $act = self::icon('attendance.php?' . http_build_query($q), 'Semak / edit', self::I_EDIT);
            if ($x['gross'] > 0) $act .= self::icon('attendance.php?' . http_build_query($q + ['print' => 1]), 'Cetak / simpan PDF', self::I_PRINT);
            $h .= '<tr><td class="fm-bil">' . $i . '</td><td class="fm-sgl-n"><strong>' . fe((string) $s['name']) . '</strong><span class="muted small">' . fe((string) ($s['branch_name'] ?? '')) . '</span></td><td>' . ($x['manual'] ? 'Manual' : $x['months'] . ' / 12') . '</td><td class="num">' . self::rm($x['gross']) . '</td><td class="num">' . self::rm($x['epf']) . '</td><td class="num">' . self::rm($x['soc']) . '</td><td class="num">' . self::rm($x['pcb']) . '</td><td>' . $st . '</td><td class="fm-noprint">' . $act . '</td></tr>';
        }
        $h .= '</tbody></table></div><p class="muted small">PCB, CP38, zakat dan elaun bebas cukai belum dikira oleh sistem: isi manual di halaman semak setiap staf.</p>';
        $hidf = ['y' => $year, 'branch' => $f['branch'], 'q' => $f['q']];
        $dl .= self::dlg('ea-pubs', 'Terbitkan EA ' . $year, '<form method="post" action="attendance.php">' . self::hid('pub_all', $hidf) . '<p>Terbitkan EA ' . $year . ' semua staf yang berstatus Lengkap? Staf boleh melihat dan memuat turun EA sendiri selepas ini. Angka dibekukan.</p><div class="fm-actions"><button type="submit">Ya, terbitkan</button> <button type="button" class="ghost" data-fm-close>Batal</button></div></form>');
        return $h . $dl . self::empDlg($emp, $year, $f);
    }

    private static function empDlg(array $emp, int $year, array $f): string
    {
        $fld = static fn (string $k, string $l, int $max): string => '<label>' . $l . '<input name="' . $k . '" maxlength="' . $max . '" value="' . fe((string) $emp[$k]) . '"></label>';
        return self::dlg('ea-emp', 'Butiran majikan untuk EA', '<form method="post" action="attendance.php">' . self::hid('emp', ['y' => $year]) . '<p class="muted small">Diisi sekali. Alamat dan telefon diambil daripada Tetapan resit cawangan.</p>'
            . self::fld('name', 'Nama syarikat', 60, $emp) . self::fld('eno', 'No. E majikan (LHDN)', 15, $emp) . self::fld('lhdn', 'Cawangan LHDNM', 25, $emp) . self::fld('off', 'Nama pegawai menandatangani', 40, $emp) . self::fld('ttl', 'Jawatan pegawai', 25, $emp)
            . '<div class="fm-actions"><button type="submit">Simpan</button> <button type="button" class="ghost" data-fm-close>Batal</button></div></form>');
    }
    private static function fld(string $k, string $l, int $max, array $emp): string { return '<label>' . $l . '<input name="' . $k . '" maxlength="' . $max . '" value="' . fe((string) $emp[$k]) . '"></label>'; }

    /** Halaman semak dan edit satu staf. @param array<string,mixed> $s @param array<string,mixed> $x @param array<string,mixed> $rec */
    public static function semak(array $s, array $x, array $rec, int $year, string $notice, string $err, bool $canEdit, string $problem): string
    {
        $uid = (int) $s['id']; $locked = $x['pub'] !== ''; $ro = !$canEdit || $locked;
        $tag = static fn (string $t): string => ' <span class="fm-ea-tag fm-ea-' . $t . '">' . ($t === 's' ? 'Sistem' : 'Manual') . '</span>';
        $inp = static fn (string $name, int $sen, bool $off): string => '<input class="fm-ea-in" name="' . $name . '" inputmode="decimal" maxlength="10" value="' . fe(self::in($sen)) . '"' . ($off ? ' disabled' : '') . '>';
        $man = (bool) $x['manual'];
        $h = '<div class="row"><h2>Borang EA ' . $year . ': ' . fe((string) $s['name']) . '</h2><a class="btn ghost fm-att-b fm-noprint" href="attendance.php?' . fe(http_build_query(['t' => 'ea', 'y' => $year])) . '">Senarai EA</a></div>';
        if ($notice !== '') $h .= '<p class="fm-notice" role="status">' . fe($notice) . '</p>';
        if ($err !== '') $h .= '<p class="fm-error" role="alert">' . fe($err) . '</p>';
        if ($locked) $h .= '<p class="fm-notice">Diterbitkan pada ' . fe($x['pub']) . '. Tarik balik untuk mengubah.</p>';
        $h .= '<form method="post" action="attendance.php" class="fm-ea-f">' . self::hid('save', ['y' => $year, 'uid' => $uid]);
        $h .= '<div class="fm-ea-g"><div><section class="fm-ea-c"><h3>Bahagian A: Butiran pekerja</h3>'
            . '<div class="fm-ea-r"><span>Nama</span><span>' . fe((string) $s['name']) . $tag('s') . '</span></div>'
            . '<div class="fm-ea-r"><span>Jawatan</span><span>' . fe($x['pos'] !== '' ? $x['pos'] : '-') . $tag('s') . '</span></div>'
            . '<div class="fm-ea-r"><span>No. KP</span><span>' . fe($x['ic'] !== '' ? $x['ic'] : 'belum diisi di profil') . $tag('s') . '</span></div>'
            . '<div class="fm-ea-r"><span>No. KWSP / SOCSO</span><span>' . fe(($x['epfno'] !== '' ? $x['epfno'] : '-') . ' / ' . ($x['socno'] !== '' ? $x['socno'] : '-')) . $tag('s') . '</span></div>'
            . '<div class="fm-ea-r"><span>No. TIN (cukai)</span><span><input class="fm-ea-in fm-ea-tx" name="tn" maxlength="14" value="' . fe((string) $x['tin']) . '"' . ($ro ? ' disabled' : '') . '>' . $tag('m') . '</span></div>'
            . '<div class="fm-ea-r"><span>Bil. anak layak pelepasan</span><span><input class="fm-ea-in" name="k" inputmode="numeric" maxlength="2" value="' . (int) $x['kids'] . '"' . ($ro ? ' disabled' : '') . '>' . $tag('m') . '</span></div></section>'
            . '<section class="fm-ea-c"><h3>Sumber angka Bahagian B dan E</h3><p class="muted small">Sistem: jumlah slip gaji yang sudah Sah bagi ' . $year . ' (' . (int) $x['months'] . ' / 12 bulan Sah). Manual: taip angka setahun, contohnya 2026 daripada sistem lama.</p>'
            . '<label class="fm-ea-rad"><input type="radio" name="m" value="auto"' . (!$man ? ' checked' : '') . ($ro ? ' disabled' : '') . '> Ambil daripada slip Sah</label><label class="fm-ea-rad"><input type="radio" name="m" value="manual"' . ($man ? ' checked' : '') . ($ro ? ' disabled' : '') . '> Taip manual</label></section>'
            . '<section class="fm-ea-c"><h3>Bahagian B: Pendapatan pekerjaan</h3>'
            . '<div class="fm-ea-r"><span>1(a) Gaji, upah (termasuk OT)</span><span>' . ($man ? $inp('a', $x['g'], $ro) . $tag('m') : 'RM ' . self::rm($x['g']) . $tag('s')) . '</span></div>'
            . '<div class="fm-ea-r"><span>1(b) Komisen / bonus</span><span>' . ($man ? $inp('c', $x['k'], $ro) . $tag('m') : 'RM ' . self::rm($x['k']) . $tag('s')) . '</span></div>'
            . '<div class="fm-ea-r"><span>1(c) Elaun / ganjaran lain</span><span>' . ($man ? $inp('o', $x['a'], $ro) . $tag('m') : 'RM ' . self::rm($x['a']) . $tag('s')) . '</span></div>'
            . '<div class="fm-ea-r fm-ea-t"><span>Jumlah kasar</span><span>RM ' . self::rm($x['gross']) . '</span></div></section></div>'
            . '<div><section class="fm-ea-c"><h3>Bahagian D: Potongan</h3>'
            . '<div class="fm-ea-r"><span>1. PCB dibayar ke LHDN</span><span>' . $inp('pcb', $x['pcb'], $ro) . $tag('m') . '</span></div>'
            . '<div class="fm-ea-r"><span>2. CP38</span><span>' . $inp('cp38', $x['cp38'], $ro) . $tag('m') . '</span></div>'
            . '<div class="fm-ea-r"><span>3. Zakat melalui gaji</span><span>' . $inp('zk', $x['zk'], $ro) . $tag('m') . '</span></div></section>'
            . '<section class="fm-ea-c"><h3>Bahagian E: Caruman pekerja</h3>'
            . '<div class="fm-ea-r"><span>KWSP (pekerja)</span><span>' . ($man ? $inp('e', $x['epf'], $ro) . $tag('m') : 'RM ' . self::rm($x['epf']) . $tag('s')) . '</span></div>'
            . '<div class="fm-ea-r"><span>SOCSO + EIS (pekerja)</span><span>' . ($man ? $inp('s', $x['soc'], $ro) . $tag('m') : 'RM ' . self::rm($x['soc']) . $tag('s')) . '</span></div></section>'
            . '<section class="fm-ea-c"><h3>Bahagian F: Elaun bebas cukai</h3><div class="fm-ea-r"><span>Jumlah</span><span>' . $inp('ex', $x['ex'], $ro) . $tag('m') . '</span></div></section>'
            . '<section class="fm-ea-c fm-ea-chk"><h3>Semakan</h3><div class="fm-ea-r"><span>' . ($problem === '' ? 'Lengkap' : fe($problem)) . '</span><span class="fm-badge ' . ($problem === '' ? 'fm-ea-ok' : 'fm-badge-0') . '">' . ($problem === '' ? 'OK' : 'Perhatian') . '</span></div>'
            . '<p class="muted small">PCB belum dikira oleh sistem, isi manual jika ada. Angka kosong dikira RM0.00.</p>';
        $h .= '<div class="fm-actions fm-noprint">' . (!$ro ? '<button type="submit">Simpan</button> ' : '') . ($x['gross'] > 0 ? '<a class="btn ghost" href="attendance.php?' . fe(http_build_query(['t' => 'ea', 'y' => $year, 'uid' => $uid, 'print' => 1])) . '">Pratonton cetak</a>' : '') . '</div></section></div></div></form>';
        if ($canEdit) {
            $act = '';
            if ($locked) $act = '<form method="post" action="attendance.php" class="fm-inline-form">' . self::hid('withdraw', ['y' => $year, 'uid' => $uid]) . '<button type="submit" class="ghost">Tarik balik penerbitan</button></form>';
            elseif ($year < (int) date('Y') && $problem === '') $act = '<form method="post" action="attendance.php" class="fm-inline-form">' . self::hid('pub', ['y' => $year, 'uid' => $uid]) . '<button type="submit">Terbitkan kepada staf</button></form>';
            elseif ($year < (int) date('Y')) $act = '<p class="muted small">Lengkapkan butiran yang ditanda Perhatian dahulu sebelum menerbitkan.</p>';
            elseif ($year >= (int) date('Y')) $act = '<p class="muted small">Boleh diterbitkan selepas tahun ' . $year . ' tamat.</p>';
            $h .= '<div class="fm-noprint">' . $act . '</div>';
        }
        return $h;
    }

    /** Borang C.P.8A boleh cetak (A4). @param array<string,mixed> $s @param array<string,mixed> $x @param array<string,string> $emp */
    public static function doc(array $s, array $x, array $emp, int $year, int $serial): string
    {
        $i = function_exists('fm_receipt_info') ? fm_receipt_info((int) ($s['branch_id'] ?? 0)) : ['address' => '', 'phone' => '', 'reg_no' => ''];
        $r = static fn (string $a, string $b): string => '<tr><td>' . $a . '</td><td class="num">' . $b . '</td></tr>';
        $tot = $x['gross'];
        $h = '<div class="fm-slip fm-slip-doc fm-ea-doc"><div class="fm-ea-top"><b>' . fe($emp['name']) . '</b><span>Borang C.P.8A</span></div>'
            . '<h1 class="fm-ea-h">PENYATA ELAUN, UPAH DAN GAJI DARIPADA PEKERJAAN<br>untuk tahun berakhir 31 Disember ' . $year . '</h1>'
            . '<p class="fm-ea-ids">No. Siri: ' . str_pad((string) $serial, 4, '0', STR_PAD_LEFT) . ' &nbsp; No. E Majikan: ' . fe($emp['eno']) . ' &nbsp; No. TIN Pekerja: ' . fe((string) $x['tin']) . ' &nbsp; Cawangan LHDNM: ' . fe($emp['lhdn']) . '</p>'
            . '<table class="fm-ea-t"><thead><tr><th colspan="2">BAHAGIAN A: BUTIRAN PEKERJA</th></tr></thead><tbody>'
            . '<tr><td>1. Nama penuh</td><td>' . fe(mb_strtoupper((string) $s['name'])) . '</td></tr><tr><td>2. Jawatan</td><td>' . fe((string) $x['pos']) . '</td></tr>'
            . '<tr><td>4. No. KP baru</td><td>' . fe((string) $x['ic']) . '</td></tr><tr><td>6. No. KWSP / 7. No. PERKESO</td><td>' . fe((string) $x['epfno']) . ' / ' . fe((string) $x['socno']) . '</td></tr>'
            . '<tr><td>8. Bil. anak layak pelepasan</td><td>' . (int) $x['kids'] . '</td></tr></tbody></table>'
            . '<table class="fm-ea-t"><thead><tr><th colspan="2">BAHAGIAN B: PENDAPATAN PEKERJAAN, FAEDAH DAN KEDIAMAN</th></tr></thead><tbody>'
            . $r('1(a) Kasar gaji, upah atau gaji cuti', self::rm($x['g'])) . $r('1(b) Fi (termasuk komisen atau bonus)', self::rm($x['k'])) . $r('1(c) Tip, perkuisit, ganjaran atau elaun lain', self::rm($x['a']))
            . '<tr class="fm-ea-sum"><td>Jumlah pendapatan pekerjaan</td><td class="num">' . self::rm($tot) . '</td></tr></tbody></table>'
            . '<table class="fm-ea-t"><thead><tr><th colspan="2">BAHAGIAN D: JUMLAH POTONGAN</th></tr></thead><tbody>'
            . $r('1. Potongan cukai bulanan (PCB) yang dibayar kepada LHDNM', self::rm($x['pcb'])) . $r('2. Potongan CP38 yang dibayar kepada LHDNM', self::rm($x['cp38'])) . $r('3. Zakat yang dibayar melalui potongan gaji', self::rm($x['zk'])) . '</tbody></table>'
            . '<table class="fm-ea-t"><thead><tr><th colspan="2">BAHAGIAN E: CARUMAN PEKERJA KEPADA KWSP DAN PERKESO</th></tr></thead><tbody>'
            . $r('KWSP (caruman wajib pekerja)', self::rm($x['epf'])) . $r('PERKESO / SOCSO dan EIS (caruman wajib pekerja)', self::rm($x['soc'])) . '</tbody></table>'
            . '<table class="fm-ea-t"><thead><tr><th colspan="2">BAHAGIAN F: JUMLAH ELAUN, PERKUISIT, HADIAH ATAU FAEDAH BEBAS CUKAI</th></tr></thead><tbody>' . $r('Jumlah (RM)', self::rm($x['ex'])) . '</tbody></table>'
            . '<p class="fm-ea-sig">Nama pegawai: ' . fe($emp['off']) . ' &nbsp; Jawatan: ' . fe($emp['ttl']) . ' &nbsp; Tarikh: ' . fe($x['pub'] !== '' ? date('d/m/Y', strtotime($x['pub'])) : date('d/m/Y')) . '<br>Nama dan alamat majikan: ' . fe($emp['name']) . ($i['address'] !== '' ? ', ' . fe($i['address']) : '') . ($i['phone'] !== '' ? ' &nbsp; Tel: ' . fe($i['phone']) : '') . '</p></div>';
        return $h;
    }

    /** Muka cetak satu atau banyak borang. @param list<string> $docs */
    public static function printPage(array $docs, int $year, string $back): string
    {
        return '<div class="row fm-noprint"><h2>Borang EA ' . $year . '</h2><span><button type="button" data-fm-print>Cetak / simpan PDF</button> <a class="btn ghost" href="' . fe($back) . '">Kembali</a></span></div>' . implode('', $docs);
    }

    /** Senarai EA untuk staf. @param array<int,array<string,mixed>> $items */
    public static function staff(array $items): string
    {
        $h = '<div class="row"><h2>Borang EA saya</h2></div>';
        if (!$items) return $h . '<p class="muted">Belum ada Borang EA. Borang muncul selepas tahun berakhir dan diterbitkan oleh HR.</p>';
        $h .= '<div class="fm-table-wrap"><table class="fm-list fm-sgl"><thead><tr><th>Tahun</th><th>Pendapatan kasar</th><th>Diterbitkan</th><th>Borang</th></tr></thead><tbody>';
        krsort($items);
        foreach ($items as $y => $x) $h .= '<tr><td><strong>' . (int) $y . '</strong></td><td class="num">RM ' . self::rm($x['gross']) . '</td><td>' . fe(date('d/m/Y', strtotime($x['pub']))) . '</td><td><a class="btn ghost" href="attendance.php?' . fe(http_build_query(['t' => 'ea', 'y' => $y, 'print' => 1])) . '">Buka</a></td></tr>';
        return $h . '</tbody></table></div><p class="muted small">Gunakan Cetak / simpan PDF untuk e-Filing LHDN atau permohonan pinjaman bank.</p>';
    }
}
