<?php
declare(strict_types=1);
// V2.190 Kehadiran Pro: paparan (owner: Harian, Kelulusan, Tetapan; staf: Rekod Saya, Tuntut punch).

final class FmAttPages
{
    public const OWNER_TABS = ['harian' => 'Harian', 'lulus' => 'Kelulusan', 'tetapan' => 'Tetapan'];
    public const STAFF_TABS = ['punch' => 'Punch', 'rekod' => 'Rekod Saya', 'tuntut' => 'Tuntut punch'];

    private static function dlg(string $id, string $title, string $body): string
    {
        return '<dialog class="fm-modal fm-rc-modal" id="' . fe($id) . '" aria-label="' . fe($title) . '"><div class="fm-thead"><h3>' . fe($title) . '</h3></div>' . $body . '</dialog>';
    }

    private static function btn(string $dlg, string $label): string { return '<button type="button" class="ghost fm-att-b" data-fm-open="' . fe($dlg) . '">' . $label . '</button>'; }

    private static function hid(string $t, array $extra = []): string
    {
        $h = '<input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="t" value="' . fe($t) . '">';
        foreach ($extra as $k => $v) $h .= '<input type="hidden" name="' . fe((string) $k) . '" value="' . fe((string) $v) . '">';
        return $h;
    }

    private const CLOSE = '<button type="button" class="ghost" data-fm-close>Tutup</button>';

    public static function tabs(array $tabs, string $active, int $pending = 0, string $extraFirst = ''): string
    {
        $h = '<p class="fm-chips">' . $extraFirst;
        foreach ($tabs as $k => $l) {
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
    public static function harian(array $staff, array $ctx, array $events, string $date, int $branch, array $branches, string $notice, string $error): string
    {
        $bo = '<option value="0">Semua cawangan</option>';
        foreach ($branches as $b) $bo .= '<option value="' . (int) $b['id'] . '"' . ((int) $b['id'] === $branch ? ' selected' : '') . '>' . fe($b['name']) . '</option>';
        $h = '<div class="row"><h2>Kehadiran harian</h2></div>' . self::notice($notice, $error)
            . '<form class="panel fm-card inline" method="get" action="attendance.php"><input type="hidden" name="t" value="harian"><label>Tarikh<input type="date" name="d" value="' . fe($date) . '" max="' . date('Y-m-d') . '" required></label><label>Cawangan<select name="branch">' . $bo . '</select></label><button type="submit">Papar</button></form>';
        $rows = ''; $dl = ''; $present = 0; $absent = 0; $late = 0; $otp = 0;
        $next = FmAttPro::nextDay($date);
        foreach ($staff as $s) {
            $uid = (int) $s['id'];
            $d = FmAttPro::computeDays($ctx, $events, $uid, $date, $next)[0];
            if ($d['present']) $present++; elseif ($d['workday'] && !$d['future']) $absent++;
            if ($d['late'] > 0) $late++;
            if ($d['otStatus'] === 'pending') $otp++;
            $title = $s['name'] . ' · ' . date('d/m/Y', strtotime($date));
            $id = 'fl-' . $uid;
            $f = $d['flag'] ?? ['ot_status' => null, 'ot_min' => null, 'late_excused' => false, 'note' => null];
            $rows .= '<tr><td><strong>' . fe((string) $s['name']) . '</strong></td><td>' . fe((string) ($s['branch_name'] ?? '-')) . '</td><td>' . fe(FmAttPro::schedText($d['sched'])) . '</td><td>' . self::timeOf($d['firstIn']) . '</td><td>' . self::timeOf($d['lastOut']) . '</td><td>' . ($d['present'] ? fe(FmAttPro::fmtMin($d['worked'])) : '-') . '</td>'
                . '<td>' . ($d['lateRaw'] > 0 ? fe(FmAttPro::fmtMin($d['lateRaw'])) . ($d['lateExcused'] ? ' (dimaafkan)' : '') : '-') . '</td><td>' . fe(self::otText($d)) . '</td><td>' . self::status($d) . '</td>'
                . '<td><div class="fm-att-acts">' . (($d['lateRaw'] > 0 || $d['ot'] > 0) ? self::btn($id, 'Keputusan') : '') . self::btn('rs-' . $uid, 'Jadual') . '</div></td></tr>';
            if ($d['lateRaw'] > 0 || $d['ot'] > 0) {
                $dl .= self::dlg($id, 'Keputusan ' . $title, '<form method="post" action="attendance.php">' . self::hid('harian', ['do' => 'flag', 'uid' => $uid, 'day' => $date, 'd' => $date, 'branch' => $branch])
                    . ($d['lateRaw'] > 0 ? '<label class="fm-chip"><input type="checkbox" name="late_excused" value="1"' . ($f['late_excused'] ? ' checked' : '') . '> Maafkan lewat (' . fe(FmAttPro::fmtMin($d['lateRaw'])) . ')</label>' : '')
                    . ($d['ot'] > 0 ? '<p class="small">OT dikira: <strong>' . fe(FmAttPro::fmtMin($d['ot'])) . '</strong></p><div class="fm-btn-row"><label class="fm-chip"><input type="radio" name="ot_status" value=""' . ($f['ot_status'] === null ? ' checked' : '') . '> Tunggu</label><label class="fm-chip"><input type="radio" name="ot_status" value="approved"' . ($f['ot_status'] === 'approved' ? ' checked' : '') . '> Lulus</label><label class="fm-chip"><input type="radio" name="ot_status" value="rejected"' . ($f['ot_status'] === 'rejected' ? ' checked' : '') . '> Tolak</label></div>'
                        . '<label>Minit OT diluluskan (kosong = ikut kiraan)<input name="ot_min" inputmode="numeric" maxlength="4" value="' . fe((string) ($f['ot_min'] ?? '')) . '"></label>' : '')
                    . '<label>Nota<input name="note" maxlength="255" value="' . fe((string) ($f['note'] ?? '')) . '"></label><div class="fm-btn-row"><button type="submit">Simpan</button>' . self::CLOSE . '</div></form>');
            }
            $dl .= self::dlg('rs-' . $uid, 'Jadual ' . $title, '<form method="post" action="attendance.php">' . self::hid('harian', ['do' => 'roster', 'uid' => $uid, 'day' => $date, 'd' => $date, 'branch' => $branch])
                . '<label>Untuk tarikh ini<select name="shift">' . self::shiftOptions($ctx['shifts'], $d['sched']['rostered'] ? ($ctx['roster'][$uid . '|' . $date]['shift_id'] ?? 0) : -1, true) . '</select></label>'
                . '<label>Nota<input name="note" maxlength="120" value="' . fe((string) ($ctx['roster'][$uid . '|' . $date]['note'] ?? '')) . '"></label><div class="fm-btn-row"><button type="submit">Simpan</button>' . self::CLOSE . '</div></form>');
        }
        $h .= '<p class="fm-chips"><span class="fm-chip">Hadir: <strong>' . $present . '</strong></span><span class="fm-chip">Tidak hadir: <strong>' . $absent . '</strong></span><span class="fm-chip">Lewat: <strong>' . $late . '</strong></span><span class="fm-chip">OT menunggu: <strong>' . $otp . '</strong></span></p>';
        if ($rows === '') return $h . '<p class="muted">Tiada staf.</p>';
        return $h . '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Staf</th><th>Cawangan</th><th>Jadual</th><th>Masuk</th><th>Keluar</th><th>Kerja</th><th>Lewat</th><th>OT</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>' . $rows . '</tbody></table></div>' . $dl;
    }

    /** @param int $sel -1 = ikut jadual biasa, 0 = hari rehat, >0 = syif */
    private static function shiftOptions(array $shifts, int $sel, bool $withRest): string
    {
        $o = $withRest ? '<option value="-1"' . ($sel === -1 ? ' selected' : '') . '>Ikut jadual biasa</option><option value="0"' . ($sel === 0 ? ' selected' : '') . '>Hari rehat</option>' : '<option value="0"' . ($sel === 0 ? ' selected' : '') . '>Waktu biasa (tetapan umum)</option>';
        foreach ($shifts as $s) if ((int) $s['active'] === 1 || (int) $s['id'] === $sel) $o .= '<option value="' . (int) $s['id'] . '"' . ((int) $s['id'] === $sel ? ' selected' : '') . '>' . fe($s['name'] . ' ' . FmAttPro::hhmm((string) $s['start_time']) . '–' . FmAttPro::hhmm((string) $s['end_time'])) . '</option>';
        return $o;
    }

    // ---------- Owner: Kelulusan ----------
    public static function lulus(array $reqs, array $pendingOt, string $notice, string $error): string
    {
        $h = '<div class="row"><h2>Kelulusan</h2></div>' . self::notice($notice, $error) . '<h3>Tuntutan punch tertinggal</h3>';
        $dl = '';
        if (!$reqs) $h .= '<p class="muted">Tiada tuntutan.</p>';
        else {
            $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Staf</th><th>Cawangan</th><th>Jenis</th><th>Masa</th><th>Sebab</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>';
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
        $h .= '<h3>OT menunggu kelulusan (31 hari lepas)</h3>';
        if (!$pendingOt) $h .= '<p class="muted">Tiada OT menunggu.</p>';
        else {
            $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Tarikh</th><th>Staf</th><th>Jenis</th><th>OT</th><th>Tindakan</th></tr></thead><tbody>';
            foreach ($pendingOt as $o) {
                $h .= '<tr><td>' . fe(date('d/m/Y', strtotime($o['day']))) . '</td><td><strong>' . fe($o['name']) . '</strong></td><td>' . fe(['normal' => 'Selepas waktu', 'rest' => 'Hari rehat', 'ph' => 'Cuti umum'][$o['kind']] ?? $o['kind']) . '</td><td>' . fe(FmAttPro::fmtMin($o['ot'])) . '</td>'
                    . '<td><form method="post" action="attendance.php" class="fm-att-acts">' . self::hid('lulus', ['do' => 'flag', 'uid' => $o['uid'], 'day' => $o['day']]) . '<button type="submit" name="ot_status" value="approved">Lulus</button><button type="submit" class="fm-btn-no" name="ot_status" value="rejected">Tolak</button></form></td></tr>';
            }
            $h .= '</tbody></table></div>';
        }
        return $h . $dl;
    }

    // ---------- Owner: Tetapan ----------
    public static function tetapan(array $st, array $shifts, array $staff, array $astaff, array $holidays, string $notice, string $error): string
    {
        $chk = static fn (string $n, bool $on, string $l): string => '<label class="fm-chip"><input type="checkbox" name="' . $n . '" value="1"' . ($on ? ' checked' : '') . '> ' . fe($l) . '</label>';
        $days = FmAttPro::parseDays((string) $st['work_days']);
        $dayChecks = static function (array $on, string $name = 'work_days[]'): string {
            $o = '';
            foreach (FmAttPro::DAYS as $i => $n) $o .= '<label class="fm-chip"><input type="checkbox" name="' . $name . '" value="' . $i . '"' . (in_array($i, $on, true) ? ' checked' : '') . '> ' . fe(mb_substr($n, 0, 3)) . '</label>';
            return $o;
        };
        $num = static fn (string $n, string $l, mixed $v, string $mode = 'numeric'): string => '<label>' . fe($l) . '<input name="' . $n . '" inputmode="' . $mode . '" maxlength="5" value="' . fe((string) $v) . '" required></label>';
        $h = '<div class="row"><h2>Tetapan kehadiran</h2></div>' . self::notice($notice, $error)
            . '<form class="panel fm-card" method="post" action="attendance.php">' . self::hid('tetapan', ['do' => 'settings']) . '<h3>Waktu kerja umum &amp; peraturan</h3>'
            . '<div class="fm-btn-row"><label>Mula<input type="time" name="work_start" value="' . fe(FmAttPro::hhmm((string) $st['work_start'])) . '" required></label><label>Tamat<input type="time" name="work_end" value="' . fe(FmAttPro::hhmm((string) $st['work_end'])) . '" required></label></div>'
            . '<p class="small">Hari kerja</p><div class="fm-btn-row">' . $dayChecks($days) . '</div>'
            . '<div class="fm-btn-row">' . $num('grace_min', 'Tempoh bertolak ansur lewat (minit)', $st['grace_min']) . $num('ot_min_minutes', 'OT minimum (minit)', $st['ot_min_minutes']) . $num('break_min', 'Rehat lalai (minit)', $st['break_min']) . '</div>'
            . '<div class="fm-btn-row">' . $num('ot_restday_mult', 'Kadar OT hari rehat (x)', $st['ot_restday_mult'], 'decimal') . $num('ot_ph_mult', 'Kadar OT cuti umum (x)', $st['ot_ph_mult'], 'decimal') . '</div>'
            . '<div class="fm-btn-row">' . $chk('ot_offday_all', (int) $st['ot_offday_all'] === 1, 'Kerja hari rehat dikira OT penuh') . $chk('ot_require_approval', (int) $st['ot_require_approval'] === 1, 'OT perlu kelulusan owner sebelum dibayar') . '</div>'
            . '<h3>Sasaran KPI kehadiran</h3><div class="fm-btn-row">' . $num('kpi_attend_pct', 'Kehadiran (%)', $st['kpi_attend_pct']) . $num('kpi_ontime_pct', 'Tepat masa (%)', $st['kpi_ontime_pct']) . $num('kpi_late_max', 'Lewat maksimum (kali)', $st['kpi_late_max']) . $num('kpi_absent_max', 'Tidak hadir maksimum (hari)', $st['kpi_absent_max'], 'decimal') . '</div>'
            . '<h3>Jejak lokasi</h3><div class="fm-btn-row">' . $chk('track_enabled', (int) $st['track_enabled'] === 1, 'Aktifkan jejak lokasi semasa bekerja') . $num('track_interval_min', 'Sela ping (minit)', $st['track_interval_min']) . $num('track_stale_min', 'Anggap hilang selepas (minit)', $st['track_stale_min']) . '</div>'
            . '<div class="fm-btn-row"><button type="submit">Simpan tetapan</button></div></form>';
        $dl = '';
        // syif
        $h .= '<div class="row"><h3>Syif kerja</h3><button type="button" class="btn" data-fm-open="sh-0">+ Syif baru</button></div>';
        $shiftForm = static function (array $s) use ($chk): string {
            return '<form method="post" action="attendance.php">' . self::hid('tetapan', ['do' => 'shift', 'id' => (int) ($s['id'] ?? 0)])
                . '<label>Nama<input name="name" maxlength="60" value="' . fe((string) ($s['name'] ?? '')) . '" required></label><div class="fm-btn-row"><label>Mula<input type="time" name="start_time" value="' . fe(FmAttPro::hhmm((string) ($s['start_time'] ?? '09:00'))) . '" required></label><label>Tamat<input type="time" name="end_time" value="' . fe(FmAttPro::hhmm((string) ($s['end_time'] ?? '18:00'))) . '" required></label></div>'
                . '<div class="fm-btn-row"><label>Rehat (minit)<input name="break_min" inputmode="numeric" maxlength="3" value="' . fe((string) ($s['break_min'] ?? 60)) . '" required></label><label>Warna<input type="color" name="color" value="' . fe((string) ($s['color'] ?? '#e8b10b')) . '"></label></div>'
                . $chk('active', (int) ($s['active'] ?? 1) === 1, 'Aktif') . '<div class="fm-btn-row"><button type="submit">Simpan</button>' . self::CLOSE . '</div></form>';
        };
        $dl .= self::dlg('sh-0', 'Syif baru', $shiftForm([]));
        if (!$shifts) $h .= '<p class="muted">Belum ada syif. Tanpa syif, semua staf ikut waktu kerja umum.</p>';
        else {
            $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Syif</th><th>Waktu</th><th>Rehat</th><th>Staf</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>';
            foreach ($shifts as $s) {
                $n = count(array_filter($astaff, static fn (array $a): bool => ($a['shift_id'] ?? null) === (int) $s['id']));
                $h .= '<tr><td><strong>' . fe((string) $s['name']) . '</strong> <span class="muted small">' . fe((string) $s['color']) . '</span></td><td>' . fe(FmAttPro::hhmm((string) $s['start_time']) . '–' . FmAttPro::hhmm((string) $s['end_time'])) . '</td><td>' . (int) $s['break_min'] . ' min</td><td>' . $n . '</td><td>' . ((int) $s['active'] === 1 ? 'Aktif' : 'Tidak aktif') . '</td><td><div class="fm-att-acts">' . self::btn('sh-' . (int) $s['id'], 'Edit') . self::btn('shx-' . (int) $s['id'], 'Padam') . '</div></td></tr>';
                $dl .= self::dlg('sh-' . (int) $s['id'], 'Edit syif ' . $s['name'], $shiftForm($s));
                $dl .= self::dlg('shx-' . (int) $s['id'], 'Padam syif ' . $s['name'], '<form method="post" action="attendance.php">' . self::hid('tetapan', ['do' => 'shift_del', 'id' => (int) $s['id']]) . '<p>Padam syif ini? Staf yang menggunakannya kembali ke waktu kerja umum.</p><div class="fm-btn-row"><button class="fm-btn-no" type="submit">Ya, padam</button>' . self::CLOSE . '</div></form>');
            }
            $h .= '</tbody></table></div>';
        }
        // jadual staf
        $h .= '<h3>Jadual staf</h3>';
        if (!$staff) $h .= '<p class="muted">Tiada staf.</p>';
        else {
            $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Staf</th><th>Cawangan</th><th>Syif lalai</th><th>Hari kerja</th><th>Tindakan</th></tr></thead><tbody>';
            foreach ($staff as $s) {
                $uid = (int) $s['id']; $a = $astaff[$uid] ?? ['shift_id' => null, 'work_days' => []];
                $h .= '<tr><td><strong>' . fe((string) $s['name']) . '</strong></td><td>' . fe((string) ($s['branch_name'] ?? '-')) . '</td><td>' . fe($a['shift_id'] !== null && isset($shifts[$a['shift_id']]) ? (string) $shifts[$a['shift_id']]['name'] : 'Waktu biasa') . '</td><td>' . fe($a['work_days'] ? implode(', ', array_map(static fn (int $i): string => mb_substr(FmAttPro::DAYS[$i], 0, 3), $a['work_days'])) : 'Ikut umum') . '</td><td>' . self::btn('ss-' . $uid, 'Edit') . '</td></tr>';
                $dl .= self::dlg('ss-' . $uid, 'Jadual ' . $s['name'], '<form method="post" action="attendance.php">' . self::hid('tetapan', ['do' => 'staff_sched', 'uid' => $uid])
                    . '<label>Syif lalai<select name="shift">' . self::shiftOptions($shifts, (int) ($a['shift_id'] ?? 0), false) . '</select></label><p class="small">Hari kerja (kosong = ikut tetapan umum)</p><div class="fm-btn-row">' . $dayChecks($a['work_days']) . '</div><div class="fm-btn-row"><button type="submit">Simpan</button>' . self::CLOSE . '</div></form>');
            }
            $h .= '</tbody></table></div>';
        }
        // cuti umum
        $h .= '<div class="row"><h3>Cuti umum &amp; cuti syarikat</h3><button type="button" class="btn" data-fm-open="ph-add">+ Tambah</button></div>';
        $dl .= self::dlg('ph-add', 'Tambah cuti', '<form method="post" action="attendance.php">' . self::hid('tetapan', ['do' => 'holiday']) . '<label>Tarikh<input type="date" name="day" required></label><label>Nama<input name="name" maxlength="80" required></label><label>Jenis<select name="kind"><option value="umum">Cuti umum</option><option value="syarikat">Cuti syarikat</option></select></label><div class="fm-btn-row"><button type="submit">Simpan</button>' . self::CLOSE . '</div></form>');
        if (!$holidays) $h .= '<p class="muted">Tiada cuti dalam tempoh ini.</p>';
        else {
            $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Tarikh</th><th>Nama</th><th>Jenis</th><th>Tindakan</th></tr></thead><tbody>';
            foreach ($holidays as $day => $p) {
                $h .= '<tr><td>' . fe(date('d/m/Y', strtotime((string) $day))) . '</td><td>' . fe($p['name']) . '</td><td>' . ($p['kind'] === 'umum' ? 'Cuti umum' : 'Cuti syarikat') . '</td><td>' . self::btn('phx-' . $day, 'Padam') . '</td></tr>';
                $dl .= self::dlg('phx-' . $day, 'Padam ' . $p['name'], '<form method="post" action="attendance.php">' . self::hid('tetapan', ['do' => 'holiday_del', 'day' => $day]) . '<p>Padam cuti ini?</p><div class="fm-btn-row"><button class="fm-btn-no" type="submit">Ya, padam</button>' . self::CLOSE . '</div></form>');
            }
            $h .= '</tbody></table></div>';
        }
        return $h . $dl;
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
}
