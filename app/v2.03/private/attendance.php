<?php
declare(strict_types=1);
// V2.190 Kehadiran Pro (klon modul kehadiran Abe Din Auto): syif, jadual, cuti umum, lewat/OT, tuntutan punch, audit.

final class FmAttPro
{
    /** Kategori cuti tanpa gaji (potong gaji pokok ÷ hari bulanan): Cuti Tanpa Sebab dan Cuti Lain Lain (owner, 2026-12-30). */
    public const UNPAID_LEAVE = ['tanpa', 'lain'];
    /** Kod ringkas kategori cuti berbayar untuk slip (nilai fm_v2_settings maksimum 255 aksara). */
    public const LEAVE_CODE = ['sakit' => 's', 'tahunan' => 't', 'bersalin' => 'b', 'khas' => 'k', 'ganti' => 'g', 'warded' => 'w'];
    public const DAYS = ['Ahad', 'Isnin', 'Selasa', 'Rabu', 'Khamis', 'Jumaat', 'Sabtu'];
    public const KINDS = ['in' => 'Check In', 'out' => 'Check Out', 'restin' => 'Rest In', 'restout' => 'Rest Out'];

    public static function validDay(mixed $d): ?string
    {
        if (!is_string($d) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $d) !== 1) return null;
        $x = DateTimeImmutable::createFromFormat('!Y-m-d', $d);
        return $x && $x->format('Y-m-d') === $d ? $d : null;
    }

    public static function validMonth(mixed $m, ?string $now = null): string
    {
        $now ??= date('Y-m');
        return is_string($m) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $m) === 1 && $m <= $now ? $m : $now;
    }

    public static function nextDay(string $k): string { return date('Y-m-d', strtotime($k . ' +1 day')); }

    public static function monthRange(string $m): array { return [$m . '-01', date('Y-m-d', strtotime($m . '-01 +1 month'))]; }

    public static function hhmm(string $t): string { return substr($t, 0, 5); }

    public static function minOf(string $t): int
    {
        $p = explode(':', substr($t, 11, 5) !== '' && strlen($t) > 8 ? substr($t, 11, 5) : substr($t, 0, 5));
        return (int) $p[0] * 60 + (int) ($p[1] ?? 0);
    }

    public static function fmtMin(int|float $m): string
    {
        $m = (int) round($m);
        return $m < 60 ? $m . ' min' : intdiv($m, 60) . 'j ' . ($m % 60 ? ($m % 60) . 'm' : '');
    }

    public static function defaults(): array
    {
        return ['work_start' => '09:00:00', 'work_end' => '18:00:00', 'work_days' => '0,1,2,3,4,6', 'grace_min' => 10, 'ot_min_minutes' => 30, 'ot_offday_all' => 1, 'ot_restday_mult' => '1.33', 'ot_ph_mult' => '2.00', 'break_min' => 0, 'ot_require_approval' => 0,
            'kpi_attend_pct' => 95, 'kpi_ontime_pct' => 90, 'kpi_late_max' => 2, 'kpi_absent_max' => '0.0', 'track_enabled' => 1, 'track_interval_min' => 5, 'track_stale_min' => 15];
    }

    public static function parseDays(?string $s): array
    {
        if ($s === null || trim($s) === '') return [];
        $o = [];
        foreach (explode(',', $s) as $p) if (preg_match('/^[0-6]$/D', trim($p)) === 1) $o[(int) $p] = (int) $p;
        ksort($o);
        return array_values($o);
    }

    public static function settings(PDO $db): array
    {
        $r = $db->query('SELECT * FROM fm_v2_att_settings WHERE id = 1')->fetch();
        return array_merge(is_array($r) ? array_merge(self::defaults(), $r) : self::defaults(), self::extras($db));
    }

    public const EXTRA_KEYS = ['ot_normal_mult' => '1.00', 'ph_work_extra' => '0.00'];

    /** Tetapan tambahan (fm_v2_settings, tanpa SQL baharu): kadar OT hari biasa dan tambahan gaji bila kerja cuti umum (x gaji sehari). Lalai = kiraan lama. */
    public static function extras(PDO $db): array
    {
        $o = self::EXTRA_KEYS;
        try {
            $q = $db->query("SELECT name, value FROM fm_v2_settings WHERE name IN ('att_ot_normal_mult','att_ph_work_extra')");
            foreach ($q->fetchAll() as $r) {
                $k = substr((string) $r['name'], 4);
                if (isset($o[$k]) && preg_match('/^\d{1,2}(\.\d{1,2})?$/D', (string) $r['value']) === 1) $o[$k] = number_format((float) $r['value'], 2, '.', '');
            }
        } catch (Throwable $e) {
        }
        return $o;
    }

    private static function saveExtras(PDO $db, array $in): bool
    {
        $vals = []; $cur = self::extras($db);
        foreach (self::EXTRA_KEYS as $k => $d) {
            $v = $in[$k] ?? null;
            if ($v === null) { $v = $cur[$k] ?? $d; }
            if (!is_string($v) || preg_match('/^\d{1,2}(\.\d{1,2})?$/D', $v) !== 1 || (float) $v > 5) return false;
            $vals['att_' . $k] = number_format((float) $v, 2, '.', '');
        }
        foreach ($vals as $n => $v) {
            $c = $db->prepare('SELECT COUNT(*) FROM fm_v2_settings WHERE name = ?'); $c->execute([$n]);
            if ((int) $c->fetchColumn() > 0) $db->prepare('UPDATE fm_v2_settings SET value = ? WHERE name = ?')->execute([$v, $n]);
            else $db->prepare('INSERT INTO fm_v2_settings (name, value) VALUES (?, ?)')->execute([$n, $v]);
        }
        return true;
    }

    public static function audit(PDO $db, ?int $actor, string $tbl, string $action, ?int $uid, ?string $day, ?array $old, ?array $new): void
    {
        $db->prepare('INSERT INTO fm_v2_att_audit (actor, tbl, action, user_id, day, old_row, new_row) VALUES (?,?,?,?,?,?,?)')
            ->execute([$actor, $tbl, $action, $uid, $day, $old === null ? null : json_encode($old, JSON_UNESCAPED_UNICODE), $new === null ? null : json_encode($new, JSON_UNESCAPED_UNICODE)]);
        // V2.340: salin ke Log audit seluruh sistem (senyap jika jadual belum ada).
        FmAudit::log($db, $actor !== null ? ['id' => $actor] : null, in_array($tbl, ['pay', 'comm', 'payrun'], true) ? 'gaji' : 'kehadiran', $tbl . '.' . $action,
            ($uid !== null ? 'Staf #' . $uid : '') . ($day !== null && $day !== '' ? ' ' . $day : ''), '', $old, $new);
    }

    /** Upsert mudah (SELECT dahulu) supaya sah pada MySQL dan SQLite ujian. */
    private static function upsert(PDO $db, string $table, array $key, array $data): void
    {
        $w = implode(' AND ', array_map(static fn (string $c): string => "{$c} = ?", array_keys($key)));
        $q = $db->prepare("SELECT COUNT(*) FROM {$table} WHERE {$w}");
        $q->execute(array_values($key));
        if ((int) $q->fetchColumn() > 0) {
            $set = implode(', ', array_map(static fn (string $c): string => "{$c} = ?", array_keys($data)));
            $db->prepare("UPDATE {$table} SET {$set} WHERE {$w}")->execute([...array_values($data), ...array_values($key)]);
        } else {
            $all = $key + $data;
            $db->prepare("INSERT INTO {$table} (" . implode(', ', array_keys($all)) . ') VALUES (' . implode(',', array_fill(0, count($all), '?')) . ')')->execute(array_values($all));
        }
    }

    /** HR = owner atau Management (role admin) aktif: boleh ubah tetapan dan kadar gaji, bukan luluskan OT atau Sah gaji. */
    public static function isHr(array $a): bool { return in_array($a['role'] ?? '', ['owner', 'admin'], true) && (int) ($a['active'] ?? 1) === 1; }
    /** Management tidak boleh mengubah kadar gaji sendiri. */
    public static function isSelfHr(array $a, int $uid): bool { return ($a['role'] ?? '') !== 'owner' && (int) ($a['id'] ?? 0) === $uid; }
    /** V2.355: Management (HR) setara owner untuk kehadiran dan gaji. Rekod/bayaran diri sendiri dijaga dengan isSelfHr. */
    private static function isOwner(array $a): bool { return in_array($a['role'] ?? '', ['owner', 'admin'], true) && (int) ($a['active'] ?? 1) === 1; }

    /** @return array{ok:bool,error:string} */
    /** Medan tetapan umum ikut bahagian halaman Tetapan. */
    public const SETTING_PARTS = [
        'waktu' => ['work_start', 'work_end', 'work_days'], 'rehat' => ['break_min'], 'peraturan' => ['grace_min'],
        'ot' => ['ot_min_minutes', 'ot_restday_mult', 'ot_ph_mult', 'ot_offday_all', 'ot_require_approval'],
        'kpi' => ['kpi_attend_pct', 'kpi_ontime_pct', 'kpi_late_max', 'kpi_absent_max'], 'jejak' => ['track_enabled', 'track_interval_min', 'track_stale_min'],
    ];

    /** Simpan satu bahagian sahaja; medan bahagian lain kekal seperti dalam pangkalan data. */
    public static function saveSettingsPart(PDO $db, array $actor, string $part, array $in): array
    {
        if (!isset(self::SETTING_PARTS[$part])) return ['ok' => false, 'error' => 'Bahagian tetapan tidak sah.'];
        $cur = self::settings($db); $full = [];
        foreach (self::SETTING_PARTS as $k => $fields) foreach ($fields as $f) {
            if ($k === $part) { if (isset($in[$f])) $full[$f] = $in[$f]; continue; }
            if ($f === 'work_days') $full[$f] = array_map('strval', self::parseDays((string) $cur[$f]));
            elseif (in_array($f, ['work_start', 'work_end'], true)) $full[$f] = self::hhmm((string) $cur[$f]);
            elseif (in_array($f, ['ot_offday_all', 'ot_require_approval', 'track_enabled'], true)) { if ((int) $cur[$f] === 1) $full[$f] = '1'; }
            else $full[$f] = (string) $cur[$f];
        }
        $res = self::saveSettings($db, $actor, $full);
        if ($res['ok'] && $part === 'ot') {
            if (!self::saveExtras($db, $in)) return ['ok' => false, 'error' => 'Kadar OT hari biasa atau tambahan cuti umum tidak sah (0 hingga 5).'];
            self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'settings', 'update', null, null, $cur, self::settings($db));
        }
        return $res;
    }

    public static function saveSettings(PDO $db, array $actor, array $in): array
    {
        if (!self::isHr($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        $time = static fn (mixed $v): ?string => is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $v) === 1 ? $v . ':00' : null;
        $int = static fn (mixed $v, int $lo, int $hi): ?int => is_string($v) && preg_match('/^\d{1,4}$/D', $v) === 1 && (int) $v >= $lo && (int) $v <= $hi ? (int) $v : null;
        $dec = static fn (mixed $v, float $lo, float $hi): ?string => is_string($v) && preg_match('/^\d{1,2}(\.\d{1,2})?$/D', $v) === 1 && (float) $v >= $lo && (float) $v <= $hi ? number_format((float) $v, 2, '.', '') : null;
        $ws = $time($in['work_start'] ?? null); $we = $time($in['work_end'] ?? null);
        if ($ws === null || $we === null || $we <= $ws) return ['ok' => false, 'error' => 'Waktu kerja tidak sah (tamat mesti selepas mula).'];
        $days = [];
        foreach ((array) ($in['work_days'] ?? []) as $d) if (is_string($d) && preg_match('/^[0-6]$/D', $d) === 1) $days[(int) $d] = (int) $d;
        ksort($days);
        $grace = $int($in['grace_min'] ?? null, 0, 240); $otmin = $int($in['ot_min_minutes'] ?? null, 0, 600); $brk = $int($in['break_min'] ?? null, 0, 240);
        $rm = $dec($in['ot_restday_mult'] ?? null, 0, 5); $pm = $dec($in['ot_ph_mult'] ?? null, 0, 5);
        $ka = $int($in['kpi_attend_pct'] ?? null, 0, 100); $ko = $int($in['kpi_ontime_pct'] ?? null, 0, 100); $kl = $int($in['kpi_late_max'] ?? null, 0, 100);
        $kab = $dec($in['kpi_absent_max'] ?? null, 0, 31);
        $ti = $int($in['track_interval_min'] ?? null, 1, 60); $ts = $int($in['track_stale_min'] ?? null, 5, 240);
        if (in_array(null, [$grace, $otmin, $brk, $rm, $pm, $ka, $ko, $kl, $kab, $ti, $ts], true)) return ['ok' => false, 'error' => 'Nilai tetapan tidak sah.'];
        $old = self::settings($db);
        $db->prepare('UPDATE fm_v2_att_settings SET work_start=?, work_end=?, work_days=?, grace_min=?, ot_min_minutes=?, ot_offday_all=?, ot_restday_mult=?, ot_ph_mult=?, break_min=?, ot_require_approval=?, kpi_attend_pct=?, kpi_ontime_pct=?, kpi_late_max=?, kpi_absent_max=?, track_enabled=?, track_interval_min=?, track_stale_min=? WHERE id = 1')
            ->execute([$ws, $we, implode(',', $days), $grace, $otmin, isset($in['ot_offday_all']) ? 1 : 0, $rm, $pm, $brk, isset($in['ot_require_approval']) ? 1 : 0, $ka, $ko, $kl, $kab, isset($in['track_enabled']) ? 1 : 0, $ti, $ts]);
        self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'settings', 'update', null, null, $old, self::settings($db));
        return ['ok' => true, 'error' => ''];
    }

    // ---------- syif ----------
    public static function shifts(PDO $db, bool $activeOnly = false): array
    {
        $rows = $db->query('SELECT id, name, start_time, end_time, break_min, color, active FROM fm_v2_att_shifts' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY start_time, id')->fetchAll();
        $o = [];
        foreach ($rows as $r) $o[(int) $r['id']] = $r;
        return $o;
    }

    public static function saveShift(PDO $db, array $actor, int $id, array $in): array
    {
        if (!self::isHr($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 60);
        $s = (string) ($in['start_time'] ?? ''); $e = (string) ($in['end_time'] ?? '');
        $brk = ctype_digit((string) ($in['break_min'] ?? '')) ? (int) $in['break_min'] : -1;
        $color = (string) ($in['color'] ?? '#e8b10b');
        if ($name === '' || preg_match('/[\x00-\x1F]/', $name) === 1) return ['ok' => false, 'error' => 'Nama syif diperlukan.'];
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $s) !== 1 || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $e) !== 1 || $e <= $s) return ['ok' => false, 'error' => 'Waktu syif tidak sah (tamat mesti selepas mula).'];
        if ($brk < 0 || $brk > 240) return ['ok' => false, 'error' => 'Rehat 0 hingga 240 minit.'];
        if (preg_match('/^#[0-9a-fA-F]{6}$/D', $color) !== 1) $color = '#e8b10b';
        $active = isset($in['active']) ? 1 : 0;
        if ($id > 0) {
            $ok = $db->prepare('SELECT id FROM fm_v2_att_shifts WHERE id = ?');
            $ok->execute([$id]);
            if ($ok->fetchColumn() === false) return ['ok' => false, 'error' => 'Syif tidak dijumpai.'];
            $db->prepare('UPDATE fm_v2_att_shifts SET name=?, start_time=?, end_time=?, break_min=?, color=?, active=? WHERE id=?')->execute([$name, $s . ':00', $e . ':00', $brk, $color, $active, $id]);
        } else {
            $db->prepare('INSERT INTO fm_v2_att_shifts (name, start_time, end_time, break_min, color, active) VALUES (?,?,?,?,?,?)')->execute([$name, $s . ':00', $e . ':00', $brk, $color, $active]);
            $id = (int) $db->lastInsertId();
        }
        self::setShiftKind($db, $id, (string) ($in['kind'] ?? ''));
        self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'shift', $id > 0 ? 'update' : 'insert', null, null, null, ['name' => $name, 'start' => $s, 'end' => $e, 'break' => $brk]);
        return ['ok' => true, 'error' => ''];
    }

    /** Jenis rekod syif: 'o' = waktu pejabat, 's' = syif. Disimpan dalam fm_v2_settings 'shift_kinds' (JSON id => jenis), tanpa SQL baharu. @return array<int,string> */
    public static function shiftKinds(PDO $db): array
    {
        try {
            $q = $db->prepare("SELECT value FROM fm_v2_settings WHERE name = 'shift_kinds'"); $q->execute();
            $j = json_decode((string) ($q->fetchColumn() ?: ''), true);
        } catch (Throwable $e) { return []; }
        $o = [];
        if (is_array($j)) foreach ($j as $k => $v) if (ctype_digit((string) $k) && ($v === 'o' || $v === 's')) $o[(int) $k] = $v;
        return $o;
    }

    /** Jenis satu syif: pilihan tersimpan, jika tiada: nama bermula "office"/"pejabat" = waktu pejabat. */
    public static function shiftKind(array $kinds, array $shift): string
    {
        $id = (int) ($shift['id'] ?? 0);
        return $kinds[$id] ?? (preg_match('/^\s*(office|pejabat)/i', (string) ($shift['name'] ?? '')) === 1 ? 'o' : 's');
    }

    private static function setShiftKind(PDO $db, int $id, string $kind): void
    {
        if ($id < 1 || ($kind !== 'o' && $kind !== 's')) return;
        try {
            $k = self::shiftKinds($db); $k[$id] = $kind;
            $v = (string) json_encode($k);
            $u = $db->prepare("UPDATE fm_v2_settings SET value = ? WHERE name = 'shift_kinds'"); $u->execute([$v]);
            if ($u->rowCount() === 0) {
                $c = $db->prepare("SELECT COUNT(*) FROM fm_v2_settings WHERE name = 'shift_kinds'"); $c->execute();
                if ((int) $c->fetchColumn() === 0) $db->prepare("INSERT INTO fm_v2_settings (name, value) VALUES ('shift_kinds', ?)")->execute([$v]);
            }
        } catch (Throwable $e) { error_log('Fix Mobile shift kind save failed'); }
    }

    /** Senarai syif dari sistem lama (Shift1–Shift9): nama, mula, tamat, warna. */
    public const LEGACY_SHIFTS = [
        ['Shift1', '08:30', '17:30', '#3ec1a5'], ['Shift2', '09:30', '18:30', '#5aa9ff'], ['Shift3', '09:00', '18:00', '#e8b10b'],
        ['Shift4', '10:00', '19:00', '#f472b6'], ['Shift5', '13:00', '22:00', '#b58bff'], ['Shift6', '14:00', '23:00', '#ff9b3d'],
        ['Shift7', '13:00', '22:00', '#a3e635'], ['Shift8', '14:30', '22:00', '#22d3ee'], ['Shift9', '14:30', '23:00', '#f87171'],
    ];

    /** Masukkan syif sistem lama yang belum ada (ikut nama). Selamat diulang. @return array{ok:bool,error:string,added:int} */
    public static function seedLegacyShifts(PDO $db, array $actor): array
    {
        if (!self::isHr($actor)) return ['ok' => false, 'error' => 'Akses ditolak.', 'added' => 0];
        $have = [];
        foreach (self::shifts($db) as $r) $have[mb_strtolower((string) $r['name'])] = true;
        $n = 0;
        foreach (self::LEGACY_SHIFTS as [$name, $a, $b, $c]) {
            if (isset($have[mb_strtolower($name)])) continue;
            $r = self::saveShift($db, $actor, 0, ['name' => $name, 'start_time' => $a, 'end_time' => $b, 'break_min' => '60', 'color' => $c, 'active' => '1']);
            if (!$r['ok']) return ['ok' => false, 'error' => $r['error'], 'added' => $n];
            $n++;
        }
        return ['ok' => true, 'error' => '', 'added' => $n];
    }

    public static function deleteShift(PDO $db, array $actor, int $id): bool
    {
        if (!self::isHr($actor)) return false;
        $db->prepare('UPDATE fm_v2_att_staff SET shift_id = NULL WHERE shift_id = ?')->execute([$id]);
        $db->prepare('UPDATE fm_v2_att_roster SET shift_id = NULL WHERE shift_id = ?')->execute([$id]);
        $q = $db->prepare('DELETE FROM fm_v2_att_shifts WHERE id = ?');
        $q->execute([$id]);
        if ($q->rowCount() > 0) self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'shift', 'delete', null, null, ['id' => $id], null);
        return $q->rowCount() > 0;
    }

    /** Staf kedatangan: aktif, bukan akaun kaunter. */
    public static function staff(PDO $db, int $branch = 0, int $onlyUser = 0): array
    {
        $w = "u.role IN ('staff','admin') AND u.active = 1 AND COALESCE(pr.position, '') <> 'counter' AND COALESCE(pr.full_name, '') NOT LIKE 'Kaunter %' AND COALESCE(b.name, '') <> 'Stor Utama'";
        $p = [];
        if ($branch > 0) { $w .= ' AND u.branch_id = ?'; $p[] = $branch; }
        if ($onlyUser > 0) { $w .= ' AND u.id = ?'; $p[] = $onlyUser; }
        $q = $db->prepare("SELECT u.id, u.username, u.branch_id, COALESCE(NULLIF(pr.full_name, ''), u.username) AS name, COALESCE(pr.position, '') AS position, b.name AS branch_name FROM fm_v2_users u LEFT JOIN fm_v2_staff_profiles pr ON pr.user_id = u.id LEFT JOIN fm_v2_branches b ON b.id = u.branch_id WHERE {$w} ORDER BY name");
        $q->execute($p);
        return $q->fetchAll();
    }

    /** Kata depan yang lazim: nama pertama perlu dua perkataan supaya bermakna (cth. "Abdul Azim"). */
    private const NAME_PREFIX = ['abdul', 'abd', 'ahmad', 'muhammad', 'muhamad', 'mohammad', 'mohamad', 'mohamed', 'mohd', 'muhd', 'md', 'nur', 'nurul', 'noor', 'nor', 'siti', 'wan', 'nik', 'che', 'tengku', 'tuan', 'syed', 'sharifah'];

    /**
     * Nama pertama untuk paparan sempit. Jika dua staf mendapat nama yang sama, perkataan berikutnya ditambah.
     * @param array<int,string> $names id => nama penuh
     * @return array<int,string>
     */
    public static function firstNames(array $names): array
    {
        $words = []; $len = [];
        foreach ($names as $id => $n) {
            $all = preg_split('/\s+/u', trim($n), -1, PREG_SPLIT_NO_EMPTY) ?: [$n];
            $w = array_values(array_filter($all, static fn (string $x, int $i): bool => $i === 0 || !in_array(mb_strtolower(rtrim($x, '.')), ['bin', 'binti', 'bt', 'b', 'a/l', 'a/p'], true), ARRAY_FILTER_USE_BOTH));
            $words[$id] = $w;
            $len[$id] = min(count($w), in_array(mb_strtolower(rtrim($w[0], '.')), self::NAME_PREFIX, true) ? 2 : 1);
        }
        $show = static function (int $id) use ($words, &$len): string { return implode(' ', array_slice($words[$id], 0, $len[$id])); };
        do {
            $same = []; $grew = false;
            foreach ($words as $id => $w) $same[mb_strtolower($show($id))][] = $id;
            foreach ($same as $ids) {
                if (count($ids) < 2) continue;
                foreach ($ids as $id) if ($len[$id] < count($words[$id])) { $len[$id]++; $grew = true; }
            }
        } while ($grew);
        $out = [];
        foreach ($words as $id => $w) $out[$id] = $show($id);
        return $out;
    }

    /**
     * Nama pertama ikut rekod staf (fm_v2_staff_profiles.first_name). Rekod kosong guna firstNames(); nama yang sama ditambah username.
     * @param list<array<string,mixed>> $staff baris daripada staff()
     * @return array<int,string>
     */
    public static function staffFirst(PDO $db, array $staff): array
    {
        $first = [];
        try {
            foreach ($db->query("SELECT user_id, first_name FROM fm_v2_staff_profiles WHERE first_name IS NOT NULL AND first_name <> ''")->fetchAll() as $r) $first[(int) $r['user_id']] = trim((string) $r['first_name']);
        } catch (Throwable $e) {
            // lajur first_name belum ada: guna nama penuh yang dipendekkan
        }
        $full = [];
        foreach ($staff as $s) $full[(int) $s['id']] = (string) $s['name'];
        $out = []; $n = [];
        foreach (self::firstNames($full) as $id => $short) {
            $out[$id] = ($first[$id] ?? '') !== '' ? $first[$id] : $short;
            $k = mb_strtolower($out[$id]); $n[$k] = ($n[$k] ?? 0) + 1;
        }
        foreach ($staff as $s) if ($n[mb_strtolower($out[(int) $s['id']])] > 1) $out[(int) $s['id']] .= ' (' . $s['username'] . ')';
        return $out;
    }

    /** Lajur rot_start (syif bergilir) wujud selepas SQL testing-attendance-rot.sql diimport; kod kekal berfungsi sebelum itu. */
    private static function hasRot(PDO $db): bool
    {
        static $has = [];
        $k = spl_object_id($db);
        if (!isset($has[$k])) {
            try { $db->query('SELECT rot_start FROM fm_v2_att_staff LIMIT 1'); $has[$k] = true; } catch (Throwable $e) { $has[$k] = false; }
        }
        return $has[$k];
    }

    public static function staffSched(PDO $db): array
    {
        $o = [];
        $rot = self::hasRot($db);
        foreach ($db->query('SELECT user_id, shift_id, work_days' . ($rot ? ', rot_start' : '') . ' FROM fm_v2_att_staff')->fetchAll() as $r) $o[(int) $r['user_id']] = ['shift_id' => $r['shift_id'] === null ? null : (int) $r['shift_id'], 'work_days' => self::parseDays($r['work_days']), 'rot_start' => $rot && $r['rot_start'] !== null ? (int) $r['rot_start'] : 0, 'shifts' => []];
        foreach (self::staffShifts($db) as $uid => $ids) {
            $o[$uid] ??= ['shift_id' => null, 'work_days' => [], 'rot_start' => 0, 'shifts' => []];
            $o[$uid]['shifts'] = $ids;
        }
        return $o;
    }

    /** Syif yang dibenarkan bagi setiap staf (pilihan kotak tanda), disimpan dalam fm_v2_settings 'staff_shifts' (JSON uid => [id]), tanpa SQL baharu. @return array<int,list<int>> */
    public static function staffShifts(PDO $db): array
    {
        try {
            $q = $db->prepare("SELECT value FROM fm_v2_settings WHERE name = 'staff_shifts'"); $q->execute();
            $j = json_decode((string) ($q->fetchColumn() ?: ''), true);
        } catch (Throwable $e) { return []; }
        $o = [];
        if (is_array($j)) foreach ($j as $uid => $ids) if (ctype_digit((string) $uid) && is_array($ids)) { $l = array_values(array_unique(array_map('intval', array_filter($ids, 'is_numeric')))); if ($l) $o[(int) $uid] = $l; }
        return $o;
    }

    public static function saveStaffShifts(PDO $db, array $actor, int $uid, array $ids): array
    {
        if (!self::isHr($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (self::staff($db, 0, $uid) === []) return ['ok' => false, 'error' => 'Staf tidak dijumpai.'];
        $all = self::shifts($db);
        $l = [];
        foreach ($ids as $x) {
            if (!is_string($x) || !ctype_digit($x)) continue;
            if (!isset($all[(int) $x])) return ['ok' => false, 'error' => 'Syif tidak dijumpai.'];
            $l[(int) $x] = (int) $x;
        }
        try {
            $m = self::staffShifts($db); $old = $m[$uid] ?? [];
            if ($l) $m[$uid] = array_values($l); else unset($m[$uid]);
            $v = (string) json_encode((object) $m);
            $u = $db->prepare("UPDATE fm_v2_settings SET value = ? WHERE name = 'staff_shifts'"); $u->execute([$v]);
            if ($u->rowCount() === 0) {
                $c = $db->prepare("SELECT COUNT(*) FROM fm_v2_settings WHERE name = 'staff_shifts'"); $c->execute();
                if ((int) $c->fetchColumn() === 0) $db->prepare("INSERT INTO fm_v2_settings (name, value) VALUES ('staff_shifts', ?)")->execute([$v]);
            }
        } catch (Throwable $e) {
            error_log('Fix Mobile staff shifts save failed');
            return ['ok' => false, 'error' => 'Gagal menyimpan syif staf.'];
        }
        self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'staff_shifts', 'update', $uid, null, ['shifts' => $old], ['shifts' => array_values($l)]);
        return ['ok' => true, 'error' => ''];
    }

    // ---------- syif bergilir ikut minggu ----------
    public const ROT_EPOCH = '2025-01-06';
    public const CYCLE_MAX = 6;

    /** Senarai id syif mengikut urutan kitaran (minggu 1, 2, 3 ...). */
    public static function cycle(PDO $db): array
    {
        try { return array_map('intval', $db->query('SELECT shift_id FROM fm_v2_att_cycle ORDER BY pos')->fetchAll(PDO::FETCH_COLUMN)); } catch (Throwable $e) { return []; }
    }

    public static function saveCycle(PDO $db, array $actor, array $ids): array
    {
        if (!self::isHr($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        $shifts = self::shifts($db);
        $list = [];
        foreach ($ids as $x) {
            if (!is_string($x) && !is_int($x)) continue;
            $i = ctype_digit((string) $x) ? (int) $x : 0;
            if ($i > 0) { if (!isset($shifts[$i])) return ['ok' => false, 'error' => 'Syif tidak dijumpai.']; $list[] = $i; }
        }
        if (count($list) > self::CYCLE_MAX) return ['ok' => false, 'error' => 'Kitaran maksimum ' . self::CYCLE_MAX . ' minggu.'];
        try {
            $old = self::cycle($db);
            $own = !$db->inTransaction();
            if ($own) $db->beginTransaction();
            $db->exec('DELETE FROM fm_v2_att_cycle');
            $ins = $db->prepare('INSERT INTO fm_v2_att_cycle (pos, shift_id) VALUES (?, ?)');
            foreach ($list as $i => $sid) $ins->execute([$i + 1, $sid]);
            if ($own) $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('Fix Mobile attendance cycle save failed');
            return ['ok' => false, 'error' => 'Gagal menyimpan kitaran. Pastikan SQL syif bergilir telah diimport.'];
        }
        self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'cycle', 'update', null, null, ['cycle' => $old], ['cycle' => $list]);
        return ['ok' => true, 'error' => ''];
    }

    /** Syif bagi staf bergilir pada tarikh $day (minggu Isnin–Ahad, kitaran bermula ROT_EPOCH). */
    public static function rotShiftId(array $cycle, int $rotStart, string $day): ?int
    {
        $n = count($cycle);
        if ($n === 0 || $rotStart < 1) return null;
        $w = (int) floor((strtotime($day . ' UTC') - strtotime(self::ROT_EPOCH . ' UTC')) / 604800);
        return $cycle[(($w + $rotStart - 1) % $n + $n) % $n] ?? null;
    }

    public static function saveStaffSched(PDO $db, array $actor, int $uid, int $shiftId, array $days, int $rotStart = 0): array
    {
        if (!self::isHr($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (self::staff($db, 0, $uid) === []) return ['ok' => false, 'error' => 'Staf tidak dijumpai.'];
        if ($shiftId > 0 && !isset(self::shifts($db)[$shiftId])) return ['ok' => false, 'error' => 'Syif tidak dijumpai.'];
        $d = [];
        foreach ($days as $x) if (is_string($x) && preg_match('/^[0-6]$/D', $x) === 1) $d[(int) $x] = (int) $x;
        ksort($d);
        $old = self::staffSched($db)[$uid] ?? null;
        $n = count(self::cycle($db));
        if ($rotStart < 0 || $rotStart > max($n, 1)) return ['ok' => false, 'error' => 'Minggu mula tidak sah.'];
        if ($rotStart > 0 && $n === 0) return ['ok' => false, 'error' => 'Tetapkan kitaran syif dahulu.'];
        $data = ['shift_id' => $shiftId > 0 ? $shiftId : null, 'work_days' => $d ? implode(',', $d) : null];
        if (self::hasRot($db)) $data['rot_start'] = $rotStart > 0 ? $rotStart : null;
        elseif ($rotStart > 0) return ['ok' => false, 'error' => 'SQL syif bergilir belum diimport.'];
        self::upsert($db, 'fm_v2_att_staff', ['user_id' => $uid], $data);
        self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'staff_sched', 'update', $uid, null, $old, ['shift_id' => $shiftId ?: null, 'work_days' => array_values($d), 'rot_start' => $rotStart ?: null]);
        return ['ok' => true, 'error' => ''];
    }

    // ---------- lokasi punch berbilang (V2.205) ----------
    public const LOC_MODES = ['default' => 'Lalai (cawangan + lokasi cawangan)', 'custom' => 'Lokasi dipilih sahaja', 'anywhere' => 'Bebas lokasi (GPS direkod)'];

    /** @return list<array<string,mixed>> kosong jika jadual belum dipasang */
    public static function locs(PDO $db): array
    {
        try {
            return $db->query('SELECT id, name, lat, lng, radius_m, branch_id, active FROM fm_v2_att_locs ORDER BY name, id')->fetchAll();
        } catch (Throwable $e) {
            return [];
        }
    }

    public static function saveLoc(PDO $db, array $actor, int $id, string $name, string $map, string $radius, int $branchId, bool $active): array
    {
        if (!self::isHr($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 60 || preg_match('/[\x00-\x1F]/', $name) === 1) return ['ok' => false, 'error' => 'Nama lokasi 1 hingga 60 aksara.'];
        $radius = trim($radius) === '' ? '100' : trim($radius);
        if (preg_match('/^\d{2,4}$/D', $radius) !== 1 || (int) $radius < 10 || (int) $radius > 1000) return ['ok' => false, 'error' => 'Radius mesti 10 hingga 1000 meter.'];
        if ($branchId > 0) { $b = $db->prepare('SELECT 1 FROM fm_v2_branches WHERE id = ?'); $b->execute([$branchId]); if (!$b->fetchColumn()) return ['ok' => false, 'error' => 'Cawangan tidak sah.']; }
        $old = null;
        if ($id > 0) { $o = $db->prepare('SELECT * FROM fm_v2_att_locs WHERE id = ?'); $o->execute([$id]); $old = $o->fetch(); if (!is_array($old)) return ['ok' => false, 'error' => 'Lokasi tidak dijumpai.']; }
        if (trim($map) === '') {
            if ($old === null) return ['ok' => false, 'error' => 'Tampal pautan Google Maps atau koordinat.'];
            $p = ['lat' => (float) $old['lat'], 'lng' => (float) $old['lng']];
        } else $p = FmClock::parseMap($map);
        if ($p === null) return ['ok' => false, 'error' => 'Koordinat tidak dijumpai. Tampal pautan Google Maps panjang (ada @lat,long) atau taip "lat, long".'];
        $aid = (int) ($actor['id'] ?? 0) ?: null;
        $br = $branchId > 0 ? $branchId : null;
        if ($id > 0) $db->prepare('UPDATE fm_v2_att_locs SET name = ?, lat = ?, lng = ?, radius_m = ?, branch_id = ?, active = ? WHERE id = ?')->execute([$name, round($p['lat'], 6), round($p['lng'], 6), (int) $radius, $br, $active ? 1 : 0, $id]);
        else $db->prepare('INSERT INTO fm_v2_att_locs (name, lat, lng, radius_m, branch_id, active) VALUES (?,?,?,?,?,?)')->execute([$name, round($p['lat'], 6), round($p['lng'], 6), (int) $radius, $br, $active ? 1 : 0]);
        self::audit($db, $aid, 'att_locs', $id > 0 ? 'update' : 'insert', null, null, $old === null ? null : ['name' => $old['name'], 'radius_m' => $old['radius_m']], ['name' => $name, 'radius_m' => (int) $radius]);
        return ['ok' => true, 'error' => ''];
    }

    public static function deleteLoc(PDO $db, array $actor, int $id): bool
    {
        if (!self::isHr($actor)) return false;
        $q = $db->prepare('DELETE FROM fm_v2_att_locs WHERE id = ?');
        $q->execute([$id]);
        if ($q->rowCount() < 1) return false;
        self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'att_locs', 'delete', null, null, ['id' => $id], null);
        return true;
    }

    /** @return array<int,array{mode:string,ids:list<int>}> */
    public static function staffLocs(PDO $db): array
    {
        $o = [];
        try {
            foreach ($db->query('SELECT user_id, loc_mode, loc_ids FROM fm_v2_att_staff')->fetchAll() as $r) $o[(int) $r['user_id']] = ['mode' => (string) $r['loc_mode'], 'ids' => is_string($r['loc_ids']) && $r['loc_ids'] !== '' ? array_map('intval', array_filter(explode(',', $r['loc_ids']), 'ctype_digit')) : []];
        } catch (Throwable $e) {
        }
        return $o;
    }

    public static function saveStaffLoc(PDO $db, array $actor, int $uid, string $mode, array $ids): array
    {
        if (!self::isHr($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (!isset(self::LOC_MODES[$mode]) || self::staff($db, 0, $uid) === []) return ['ok' => false, 'error' => 'Staf atau mod tidak sah.'];
        $valid = array_map(static fn (array $l): int => (int) $l['id'], self::locs($db));
        $sel = [];
        foreach ($ids as $x) if (is_string($x) && ctype_digit($x) && in_array((int) $x, $valid, true)) $sel[(int) $x] = (int) $x;
        if ($mode === 'custom' && $sel === []) return ['ok' => false, 'error' => 'Pilih sekurang-kurangnya satu lokasi.'];
        $old = self::staffLocs($db)[$uid] ?? null;
        self::upsert($db, 'fm_v2_att_staff', ['user_id' => $uid], ['loc_mode' => $mode, 'loc_ids' => $mode === 'custom' ? implode(',', $sel) : null]);
        self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'staff_loc', 'update', $uid, null, $old, ['mode' => $mode, 'ids' => array_values($sel)]);
        return ['ok' => true, 'error' => ''];
    }

    // ---------- jadual harian (roster) ----------
    public static function roster(PDO $db, string $from, string $toExcl): array
    {
        $q = $db->prepare('SELECT user_id, day, shift_id, note FROM fm_v2_att_roster WHERE day >= ? AND day < ?');
        $q->execute([$from, $toExcl]);
        $o = [];
        foreach ($q->fetchAll() as $r) $o[(int) $r['user_id'] . '|' . $r['day']] = ['shift_id' => $r['shift_id'] === null ? null : (int) $r['shift_id'], 'note' => $r['note']];
        return $o;
    }

    /** $shiftId > 0 = syif; 0 = hari rehat; -1 = padam pengecualian. */
    public static function saveRoster(PDO $db, array $actor, int $uid, string $day, int $shiftId, string $note): array
    {
        if (!self::isOwner($actor) || FmAttPro::isSelfHr($actor, $uid)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (self::validDay($day) === null) return ['ok' => false, 'error' => 'Tarikh tidak sah.'];
        if (self::staff($db, 0, $uid) === []) return ['ok' => false, 'error' => 'Staf tidak dijumpai.'];
        $actorId = (int) ($actor['id'] ?? 0) ?: null;
        if ($shiftId === -1) {
            $db->prepare('DELETE FROM fm_v2_att_roster WHERE user_id = ? AND day = ?')->execute([$uid, $day]);
            self::audit($db, $actorId, 'roster', 'delete', $uid, $day, null, null);
            return ['ok' => true, 'error' => ''];
        }
        if ($shiftId > 0 && !isset(self::shifts($db)[$shiftId])) return ['ok' => false, 'error' => 'Syif tidak dijumpai.'];
        $note = mb_substr(trim($note), 0, 120);
        self::upsert($db, 'fm_v2_att_roster', ['user_id' => $uid, 'day' => $day], ['shift_id' => $shiftId > 0 ? $shiftId : null, 'note' => $note === '' ? null : $note]);
        self::audit($db, $actorId, 'roster', 'upsert', $uid, $day, null, ['shift_id' => $shiftId > 0 ? $shiftId : null, 'note' => $note]);
        return ['ok' => true, 'error' => ''];
    }

    // ---------- cuti umum ----------
    public static function holidays(PDO $db, string $from, string $toExcl): array
    {
        $q = $db->prepare('SELECT day, name, kind FROM fm_v2_att_holidays WHERE day >= ? AND day < ? ORDER BY day');
        $q->execute([$from, $toExcl]);
        $o = [];
        foreach ($q->fetchAll() as $r) $o[(string) $r['day']] = ['name' => (string) $r['name'], 'kind' => (string) $r['kind']];
        return $o;
    }

    public static function saveHoliday(PDO $db, array $actor, string $day, string $name, string $kind, string $old = ''): array
    {
        if (!self::isHr($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        $name = mb_substr(trim($name), 0, 80);
        if (self::validDay($day) === null || $name === '' || preg_match('/[\x00-\x1F]/', $name) === 1) return ['ok' => false, 'error' => 'Tarikh dan nama cuti diperlukan.'];
        if (!in_array($kind, ['umum', 'syarikat'], true)) $kind = 'umum';
        // Edit dengan tarikh baharu: pindahkan rekod asal, jangan timpa cuti lain pada tarikh itu.
        if ($old !== '' && $old !== $day) {
            if (self::validDay($old) === null) return ['ok' => false, 'error' => 'Cuti tidak dijumpai.'];
            $q = $db->prepare('SELECT 1 FROM fm_v2_att_holidays WHERE day = ?');
            $q->execute([$day]);
            if ($q->fetchColumn()) return ['ok' => false, 'error' => 'Sudah ada cuti lain pada ' . date('d/m/Y', strtotime($day)) . '.'];
            $q = $db->prepare('UPDATE fm_v2_att_holidays SET day = ?, name = ?, kind = ? WHERE day = ?');
            $q->execute([$day, $name, $kind, $old]);
            if ($q->rowCount() === 0) return ['ok' => false, 'error' => 'Cuti tidak dijumpai.'];
            self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'holiday', 'move', null, $day, ['day' => $old], ['name' => $name, 'kind' => $kind]);
            return ['ok' => true, 'error' => ''];
        }
        self::upsert($db, 'fm_v2_att_holidays', ['day' => $day], ['name' => $name, 'kind' => $kind]);
        self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'holiday', 'upsert', null, $day, null, ['name' => $name, 'kind' => $kind]);
        return ['ok' => true, 'error' => ''];
    }

    public static function deleteHoliday(PDO $db, array $actor, string $day): bool
    {
        if (!self::isHr($actor) || self::validDay($day) === null) return false;
        $q = $db->prepare('DELETE FROM fm_v2_att_holidays WHERE day = ?');
        $q->execute([$day]);
        if ($q->rowCount() > 0) { self::saveHolidayStates($db, $actor, $day, []); self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'holiday', 'delete', null, $day, null, null); }
        return $q->rowCount() > 0;
    }

    // ---------- cuti umum ikut negeri (tanpa SQL: fm_v2_settings 'holiday_states' dan 'branch_states') ----------
    public const STATES = ['kel' => 'Kelantan', 'sel' => 'Selangor', 'prk' => 'Perak'];

    /** @return array<string,mixed> */
    private static function settingJson(PDO $db, string $name): array
    {
        try {
            $q = $db->prepare('SELECT value FROM fm_v2_settings WHERE name = ?'); $q->execute([$name]);
            $j = json_decode((string) ($q->fetchColumn() ?: ''), true);
            return is_array($j) ? $j : [];
        } catch (Throwable $e) { return []; }
    }

    private static function putSettingJson(PDO $db, string $name, array $m): void
    {
        $v = (string) json_encode((object) $m);
        $u = $db->prepare('UPDATE fm_v2_settings SET value = ? WHERE name = ?'); $u->execute([$v, $name]);
        if ($u->rowCount() === 0) {
            $c = $db->prepare('SELECT COUNT(*) FROM fm_v2_settings WHERE name = ?'); $c->execute([$name]);
            if ((int) $c->fetchColumn() === 0) $db->prepare('INSERT INTO fm_v2_settings (name, value) VALUES (?, ?)')->execute([$name, $v]);
        }
    }

    /** Negeri bagi setiap tarikh cuti: kosong = semua negeri. @return array<string,list<string>> */
    public static function holidayStates(PDO $db): array
    {
        $o = [];
        foreach (self::settingJson($db, 'holiday_states') as $day => $l) {
            if (!is_array($l) || self::validDay((string) $day) === null) continue;
            $l = array_values(array_intersect(array_keys(self::STATES), array_map('strval', $l)));
            if ($l) $o[(string) $day] = $l;
        }
        return $o;
    }

    /** Negeri setiap cawangan. @return array<int,string> */
    public static function branchStates(PDO $db): array
    {
        $o = [];
        foreach (self::settingJson($db, 'branch_states') as $id => $c) if (ctype_digit((string) $id) && isset(self::STATES[(string) $c])) $o[(int) $id] = (string) $c;
        return $o;
    }

    public static function saveHolidayStates(PDO $db, array $actor, string $day, array $states, string $old = ''): array
    {
        if (!self::isOwner($actor) || self::validDay($day) === null) return ['ok' => false, 'error' => 'Akses ditolak.'];
        try {
            $m = self::holidayStates($db);
            if ($old !== '' && $old !== $day) unset($m[$old]);
            $l = array_values(array_intersect(array_keys(self::STATES), array_map('strval', $states)));
            if ($l && count($l) < count(self::STATES)) $m[$day] = $l; else unset($m[$day]);
            self::putSettingJson($db, 'holiday_states', $m);
        } catch (Throwable $e) { error_log('Fix Mobile holiday states save failed'); return ['ok' => false, 'error' => 'Gagal menyimpan negeri cuti.']; }
        self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'holiday', 'states', null, $day, null, ['states' => $states]);
        return ['ok' => true, 'error' => ''];
    }

    public static function saveBranchStates(PDO $db, array $actor, array $map): array
    {
        if (!self::isOwner($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        try {
            $m = [];
            foreach ($map as $id => $c) if (ctype_digit((string) $id) && isset(self::STATES[(string) $c])) $m[(int) $id] = (string) $c;
            self::putSettingJson($db, 'branch_states', $m);
        } catch (Throwable $e) { error_log('Fix Mobile branch states save failed'); return ['ok' => false, 'error' => 'Gagal menyimpan negeri cawangan.']; }
        self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'holiday', 'branch_states', null, null, null, ['map' => $m]);
        return ['ok' => true, 'error' => ''];
    }

    /** Senarai cuti umum Malaysia 2027 (Kelantan, Selangor, Perak). @return list<array{0:string,1:string,2:list<string>}> */
    public const HOLIDAYS_2027 = [
        ['2027-02-24', 'Nuzul Al-Quran', ['kel', 'sel', 'prk']],
        ['2027-03-10', 'Hari Raya Aidilfitri', ['kel', 'sel', 'prk']], ['2027-03-11', 'Hari Raya Aidilfitri', ['kel', 'sel', 'prk']],
        ['2027-05-01', 'Hari Pekerja', ['kel', 'sel', 'prk']],
        ['2027-05-17', 'Hari Raya Haji', ['kel', 'sel', 'prk']], ['2027-05-18', 'Hari Raya Haji', ['kel', 'sel', 'prk']],
        ['2027-06-07', 'Hari Keputeraan YDP Agong', ['kel', 'sel', 'prk']],
        ['2027-08-15', 'Maulidur Rasul', ['kel', 'sel', 'prk']],
        ['2027-08-31', 'Hari Kebangsaan', ['kel', 'sel', 'prk']],
        ['2027-09-16', 'Hari Malaysia', ['kel', 'sel', 'prk']],
        ['2027-09-29', 'Hari Keputeraan Sultan Kelantan', ['kel']],
        ['2027-11-05', 'Hari Keputeraan Sultan Perak', ['prk']],
        ['2027-12-11', 'Hari Keputeraan Sultan Selangor', ['kel', 'sel']],
    ];

    /** Masukkan cuti umum 2027; tarikh yang sudah ada tidak ditimpa. */
    public static function seedHolidays2027(PDO $db, array $actor): array
    {
        if (!self::isOwner($actor)) return ['ok' => false, 'error' => 'Akses ditolak.', 'added' => 0];
        $added = 0;
        try {
            $m = self::holidayStates($db);
            foreach (self::HOLIDAYS_2027 as [$day, $name, $st]) {
                $q = $db->prepare('SELECT 1 FROM fm_v2_att_holidays WHERE day = ?'); $q->execute([$day]);
                if ($q->fetchColumn()) continue;
                $db->prepare('INSERT INTO fm_v2_att_holidays (day, name, kind) VALUES (?,?,?)')->execute([$day, $name, 'umum']);
                if (count($st) < count(self::STATES)) $m[$day] = $st;
                $added++;
            }
            if ($added > 0) self::putSettingJson($db, 'holiday_states', $m);
        } catch (Throwable $e) { error_log('Fix Mobile holiday seed failed'); return ['ok' => false, 'error' => 'Gagal memasukkan cuti 2027.', 'added' => 0]; }
        self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'holiday', 'seed2027', null, null, null, ['added' => $added]);
        return ['ok' => true, 'error' => '', 'added' => $added];
    }

    // ---------- keputusan owner (OT / lewat dimaafkan) ----------
    public static function flags(PDO $db, string $from, string $toExcl): array
    {
        $q = $db->prepare('SELECT user_id, day, ot_status, ot_min, late_excused, note FROM fm_v2_att_flags WHERE day >= ? AND day < ?');
        $q->execute([$from, $toExcl]);
        $o = [];
        foreach ($q->fetchAll() as $r) $o[(int) $r['user_id'] . '|' . $r['day']] = ['ot_status' => $r['ot_status'], 'ot_min' => $r['ot_min'] === null ? null : (int) $r['ot_min'], 'late_excused' => (int) $r['late_excused'] === 1, 'note' => $r['note']];
        return $o;
    }

    /** $patch: ot_status ('approved'|'rejected'|'' = kosongkan), ot_min (int|null), late_excused (bool), note. */
    public static function saveFlag(PDO $db, array $actor, int $uid, string $day, array $patch): array
    {
        if (!self::isOwner($actor) || FmAttPro::isSelfHr($actor, $uid)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (self::validDay($day) === null || $day > date('Y-m-d')) return ['ok' => false, 'error' => 'Tarikh tidak sah.'];
        if (self::staff($db, 0, $uid) === []) return ['ok' => false, 'error' => 'Staf tidak dijumpai.'];
        $cur = self::flags($db, $day, self::nextDay($day))[$uid . '|' . $day] ?? ['ot_status' => null, 'ot_min' => null, 'late_excused' => false, 'note' => null];
        $new = $cur;
        if (array_key_exists('ot_status', $patch)) {
            $s = (string) $patch['ot_status'];
            if (!in_array($s, ['', 'approved', 'rejected'], true)) return ['ok' => false, 'error' => 'Status OT tidak sah.'];
            $new['ot_status'] = $s === '' ? null : $s;
            if ($s !== 'approved') $new['ot_min'] = null;
        }
        if (array_key_exists('ot_min', $patch)) {
            $m = $patch['ot_min'];
            if ($m === null || $m === '') $new['ot_min'] = null;
            elseif (is_numeric($m) && (int) $m >= 0 && (int) $m <= 1440) $new['ot_min'] = (int) $m;
            else return ['ok' => false, 'error' => 'Minit OT 0 hingga 1440.'];
        }
        if (array_key_exists('late_excused', $patch)) $new['late_excused'] = (bool) $patch['late_excused'];
        if (array_key_exists('note', $patch)) {
            $n = mb_substr(trim((string) $patch['note']), 0, 255);
            if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $n) === 1) return ['ok' => false, 'error' => 'Nota mengandungi aksara tidak sah.'];
            $new['note'] = $n === '' ? null : $n;
        }
        self::upsert($db, 'fm_v2_att_flags', ['user_id' => $uid, 'day' => $day], ['ot_status' => $new['ot_status'], 'ot_min' => $new['ot_min'], 'late_excused' => $new['late_excused'] ? 1 : 0, 'note' => $new['note'], 'decided_by' => (int) ($actor['id'] ?? 0) ?: null, 'decided_at' => date('Y-m-d H:i:s')]);
        self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'flag', 'upsert', $uid, $day, $cur, $new);
        return ['ok' => true, 'error' => ''];
    }

    // ---------- tuntutan punch tertinggal ----------
    /** Staf tuntut Check In/Out/Rest yang tertinggal pada tarikh lepas (maks 14 hari). */
    public static function createRequest(PDO $db, array $user, string $kind, string $day, string $time, string $reason, ?string $now = null): array
    {
        $uid = (int) ($user['id'] ?? 0);
        if ($uid < 1 || (int) ($user['active'] ?? 0) !== 1 || !in_array($user['role'] ?? '', ['staff', 'admin'], true)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (!isset(self::KINDS[$kind])) return ['ok' => false, 'error' => 'Jenis tidak sah.'];
        $now ??= date('Y-m-d H:i:s');
        $today = substr($now, 0, 10);
        if (self::validDay($day) === null || $day > $today || $day < date('Y-m-d', strtotime($today . ' -14 days'))) return ['ok' => false, 'error' => 'Tarikh mesti dalam 14 hari lepas.'];
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time) !== 1) return ['ok' => false, 'error' => 'Masa tidak sah (HH:MM).'];
        $at = $day . ' ' . $time . ':00';
        if ($at > $now) return ['ok' => false, 'error' => 'Masa tidak boleh pada masa hadapan.'];
        $reason = mb_substr(trim($reason), 0, 255);
        if ($reason === '' || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $reason) === 1) return ['ok' => false, 'error' => 'Sebab diperlukan.'];
        $dup = $db->prepare("SELECT COUNT(*) FROM fm_v2_att_requests WHERE user_id = ? AND kind = ? AND at_time = ? AND status = 'pending'");
        $dup->execute([$uid, $kind, $at]);
        if ((int) $dup->fetchColumn() > 0) return ['ok' => false, 'error' => 'Tuntutan yang sama sudah menunggu kelulusan.'];
        $n = $db->prepare("SELECT COUNT(*) FROM fm_v2_att_requests WHERE user_id = ? AND status = 'pending'");
        $n->execute([$uid]);
        if ((int) $n->fetchColumn() >= 20) return ['ok' => false, 'error' => 'Terlalu banyak tuntutan menunggu kelulusan.'];
        $db->prepare('INSERT INTO fm_v2_att_requests (user_id, kind, at_time, reason) VALUES (?,?,?,?)')->execute([$uid, $kind, $at, $reason]);
        self::audit($db, $uid, 'request', 'insert', $uid, $day, null, ['kind' => $kind, 'at' => $at, 'reason' => $reason]);
        return ['ok' => true, 'error' => ''];
    }

    public static function requests(PDO $db, string $status = '', int $uid = 0, int $limit = 100): array
    {
        $w = '1=1'; $p = [];
        if ($status !== '') { $w .= ' AND r.status = ?'; $p[] = $status; }
        if ($uid > 0) { $w .= ' AND r.user_id = ?'; $p[] = $uid; }
        $q = $db->prepare("SELECT r.*, COALESCE(NULLIF(pr.full_name, ''), u.username) AS name, b.name AS branch_name FROM fm_v2_att_requests r JOIN fm_v2_users u ON u.id = r.user_id LEFT JOIN fm_v2_staff_profiles pr ON pr.user_id = u.id LEFT JOIN fm_v2_branches b ON b.id = u.branch_id WHERE {$w} ORDER BY r.status = 'pending' DESC, r.created_at DESC, r.id DESC LIMIT " . max(1, min(500, $limit)));
        $q->execute($p);
        return $q->fetchAll();
    }

    /** Owner: tambah punch manual (ditanda manual + diaudit). Tidak boleh masa akan datang. */
    public static function manualPunch(PDO $db, array $actor, int $uid, string $day, string $kind, string $time, string $note, ?int $nowTs = null): array
    {
        if (!self::isOwner($actor) || FmAttPro::isSelfHr($actor, $uid)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (!isset(self::KINDS[$kind]) || self::validDay($day) === null || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time) !== 1) return ['ok' => false, 'error' => 'Jenis, tarikh atau masa tidak sah.'];
        $st = self::staff($db, 0, $uid);
        if ($st === []) return ['ok' => false, 'error' => 'Staf tidak dijumpai.'];
        $at = $day . ' ' . $time . ':00';
        if (strtotime($at) > ($nowTs ?? time())) return ['ok' => false, 'error' => 'Masa punch tidak boleh pada masa akan datang.'];
        $note = mb_substr(trim($note), 0, 200);
        if (preg_match('/[\x00-\x1F]/', $note) === 1) return ['ok' => false, 'error' => 'Nota tidak sah.'];
        $aid = (int) ($actor['id'] ?? 0) ?: null;
        $br = isset($st[0]['branch_id']) && $st[0]['branch_id'] !== null ? (int) $st[0]['branch_id'] : null;
        $db->prepare('INSERT INTO fm_v2_attendance_events (user_id, branch_id, kind, at_time, manual, note, edited_by, edited_at) VALUES (?,?,?,?,1,?,?,?)')
            ->execute([$uid, $br, $kind, $at, $note === '' ? 'Punch manual owner' : 'Punch manual: ' . $note, $aid, date('Y-m-d H:i:s', $nowTs ?? time())]);
        self::audit($db, $aid, 'attendance_events', 'manual', $uid, $day, null, ['kind' => $kind, 'at' => $at]);
        return ['ok' => true, 'error' => ''];
    }

    /**
     * Edit sebaris Kehadiran bulanan: tetapkan Check In pertama dan Check Out terakhir untuk satu hari (owner).
     * Kosong = padam punch itu. Semua perubahan diaudit dan ditanda manual.
     */
    public static function setDayTimes(PDO $db, array $actor, int $uid, string $day, string $in, string $out, ?int $nowTs = null): array
    {
        if (!self::isOwner($actor) || FmAttPro::isSelfHr($actor, $uid)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        $re = '/^([01]\d|2[0-3]):[0-5]\d$/D';
        if (self::validDay($day) === null || ($in !== '' && preg_match($re, $in) !== 1) || ($out !== '' && preg_match($re, $out) !== 1)) return ['ok' => false, 'error' => 'Tarikh atau masa tidak sah.'];
        if (self::staff($db, 0, $uid) === []) return ['ok' => false, 'error' => 'Staf tidak dijumpai.'];
        $now = $nowTs ?? time();
        foreach ([$in, $out] as $t) if ($t !== '' && strtotime($day . ' ' . $t . ':00') > $now) return ['ok' => false, 'error' => 'Masa tidak boleh pada masa akan datang.'];
        if ($in !== '' && $out !== '' && $out < $in) return ['ok' => false, 'error' => 'Masa keluar mesti selepas masa masuk.'];
        $q = $db->prepare('SELECT id, kind, at_time FROM fm_v2_attendance_events WHERE user_id = ? AND at_time >= ? AND at_time < ? ORDER BY at_time, id');
        $q->execute([$uid, $day . ' 00:00:00', self::nextDay($day) . ' 00:00:00']);
        $firstIn = null; $lastOut = null;
        foreach ($q->fetchAll() as $e) { if ($e['kind'] === 'in' && $firstIn === null) $firstIn = $e; if ($e['kind'] === 'out') $lastOut = $e; }
        $aid = (int) ($actor['id'] ?? 0) ?: null; $stamp = date('Y-m-d H:i:s', $now);
        $us = $db->prepare('SELECT branch_id FROM fm_v2_users WHERE id = ?'); $us->execute([$uid]);
        $br = $us->fetchColumn(); $br = $br === false || $br === null ? null : (int) $br;
        foreach ([['in', $in, $firstIn], ['out', $out, $lastOut]] as [$kind, $val, $ev]) {
            $at = $day . ' ' . $val . ':00';
            if ($val === '' && $ev !== null) {
                $db->prepare('DELETE FROM fm_v2_attendance_events WHERE id = ?')->execute([(int) $ev['id']]);
                self::audit($db, $aid, 'attendance_events', 'day_clear', $uid, $day, ['kind' => $kind, 'at' => $ev['at_time']], null);
            } elseif ($val !== '' && $ev !== null && substr((string) $ev['at_time'], 11, 5) !== $val) {
                $db->prepare('UPDATE fm_v2_attendance_events SET at_time = ?, manual = 1, edited_by = ?, edited_at = ? WHERE id = ?')->execute([$at, $aid, $stamp, (int) $ev['id']]);
                self::audit($db, $aid, 'attendance_events', 'day_edit', $uid, $day, ['kind' => $kind, 'at' => $ev['at_time']], ['kind' => $kind, 'at' => $at]);
            } elseif ($val !== '' && $ev === null) {
                $db->prepare('INSERT INTO fm_v2_attendance_events (user_id, branch_id, kind, at_time, manual, note, edited_by, edited_at) VALUES (?,?,?,?,1,?,?,?)')->execute([$uid, $br, $kind, $at, 'Edit sebaris owner', $aid, $stamp]);
                self::audit($db, $aid, 'attendance_events', 'manual', $uid, $day, null, ['kind' => $kind, 'at' => $at]);
            }
        }
        return ['ok' => true, 'error' => ''];
    }

    public static function pendingCount(PDO $db): int
    {
        return (int) $db->query("SELECT COUNT(*) FROM fm_v2_att_requests WHERE status = 'pending'")->fetchColumn();
    }

    public static function decideRequest(PDO $db, array $actor, int $id, bool $approve, string $note): array
    {
        if (!self::isOwner($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        $note = mb_substr(trim($note), 0, 255);
        $own = !$db->inTransaction();
        if ($own) $db->beginTransaction();
        try {
            $q = $db->prepare('SELECT * FROM fm_v2_att_requests WHERE id = ?' . ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''));
            $q->execute([$id]);
            $r = $q->fetch();
            if (!is_array($r) || $r['status'] !== 'pending') { if ($own) $db->rollBack(); return ['ok' => false, 'error' => 'Tuntutan tidak dijumpai atau sudah diputuskan.']; }
            if (self::isSelfHr($actor, (int) $r['user_id'])) { if ($own) $db->rollBack(); return ['ok' => false, 'error' => 'Tuntutan sendiri tidak boleh diputuskan sendiri.']; }
            $eid = null;
            if ($approve) {
                $uq = $db->prepare('SELECT branch_id FROM fm_v2_users WHERE id = ?');
                $uq->execute([(int) $r['user_id']]);
                $branch = $uq->fetchColumn();
                $db->prepare('INSERT INTO fm_v2_attendance_events (user_id, branch_id, kind, at_time, manual, note, edited_by, edited_at) VALUES (?,?,?,?,1,?,?,?)')
                    ->execute([(int) $r['user_id'], $branch === false || $branch === null ? null : (int) $branch, $r['kind'], $r['at_time'], 'Tuntutan: ' . mb_substr((string) $r['reason'], 0, 200), (int) ($actor['id'] ?? 0) ?: null, date('Y-m-d H:i:s')]);
                $eid = (int) $db->lastInsertId();
                if ($r['kind'] === 'in') {
                    $d = substr((string) $r['at_time'], 0, 10);
                    $ex = $db->prepare('SELECT id FROM fm_v2_attendance WHERE work_date = ? AND user_id = ?');
                    $ex->execute([$d, (int) $r['user_id']]);
                    $aid = $ex->fetchColumn();
                    if ($aid !== false) $db->prepare("UPDATE fm_v2_attendance SET status = 'present', reason = NULL, recorded_by = ? WHERE id = ?")->execute([(int) ($actor['id'] ?? 0) ?: null, (int) $aid]);
                    else $db->prepare("INSERT INTO fm_v2_attendance (work_date, user_id, status, reason, recorded_by) VALUES (?, ?, 'present', NULL, ?)")->execute([$d, (int) $r['user_id'], (int) ($actor['id'] ?? 0) ?: null]);
                }
            }
            $db->prepare('UPDATE fm_v2_att_requests SET status = ?, review_note = ?, reviewed_by = ?, reviewed_at = ?, event_id = ? WHERE id = ?')
                ->execute([$approve ? 'approved' : 'rejected', $note === '' ? null : $note, (int) ($actor['id'] ?? 0) ?: null, date('Y-m-d H:i:s'), $eid, $id]);
            self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'request', $approve ? 'approve' : 'reject', (int) $r['user_id'], substr((string) $r['at_time'], 0, 10), null, ['id' => $id, 'event_id' => $eid]);
            if ($own) $db->commit();
        } catch (Throwable $e) {
            if ($own && $db->inTransaction()) $db->rollBack();
            error_log('Fix Mobile attendance request decision failed');
            return ['ok' => false, 'error' => 'Gagal menyimpan. Cuba lagi.'];
        }
        return ['ok' => true, 'error' => ''];
    }

    // ---------- jadual & kiraan ----------
    /** Data jadual sahaja (syif, hari rehat, roster, cuti umum) untuk julat tarikh; tanpa cuti dan bendera. */
    public static function scheduleCtx(PDO $db, string $from, string $toExcl): array
    {
        return ['settings' => self::settings($db), 'shifts' => self::shifts($db), 'astaff' => self::staffSched($db), 'cycle' => self::cycle($db), 'roster' => self::roster($db, $from, $toExcl), 'holidays' => self::holidays($db, $from, $toExcl), 'hstates' => self::holidayStates($db), 'ustate' => self::userStates($db)];
    }

    /** Negeri setiap staf ikut cawangan. @return array<int,string> */
    public static function userStates(PDO $db): array
    {
        $bs = self::branchStates($db);
        if (!$bs) return [];
        $o = [];
        try { foreach ($db->query('SELECT id, branch_id FROM fm_v2_users WHERE branch_id IS NOT NULL')->fetchAll() as $r) if (isset($bs[(int) $r['branch_id']])) $o[(int) $r['id']] = $bs[(int) $r['branch_id']]; } catch (Throwable $e) { return []; }
        return $o;
    }

    /** Muat semua data jadual untuk julat tarikh. */
    public static function context(PDO $db, string $from, string $toExcl): array
    {
        $c = self::scheduleCtx($db, $from, $toExcl);
        $c['flags'] = self::flags($db, $from, $toExcl);
        $c['leaves'] = self::leaves($db, $from, $toExcl);
        $c['leaveX'] = self::leaveExcess($db, $from, $toExcl, $c);
        return $c;
    }

    private static function shiftObj(array $sh): array
    {
        return ['start' => self::minOf(substr((string) $sh['start_time'], 0, 5)), 'end' => self::minOf(substr((string) $sh['end_time'], 0, 5)), 'brk' => (int) $sh['break_min'], 'name' => (string) $sh['name'], 'color' => (string) $sh['color'], 'shiftId' => (int) $sh['id']];
    }

    /** Isnin bagi minggu yang mengandungi tarikh itu (tarikh tidak sah = minggu ini). */
    public static function weekStart(mixed $d): string
    {
        $k = self::validDay($d) ?? date('Y-m-d');
        return date('Y-m-d', strtotime('monday this week', strtotime($k)));
    }

    /** Siapa boleh ubah jadual seorang staf. Sekarang owner sahaja; akses manager ikut cawangan boleh ditambah di sini. */
    private static function canRoster(array $actor, int $uid): bool
    {
        return self::isOwner($actor);
    }

    /**
     * Isi jadual seminggu: $cells[uid][0..6] (Isnin..Ahad) = -1 ikut biasa, 0 hari rehat, >0 syif.
     * Hanya sel yang berubah disimpan; nota sedia ada dikekalkan. $uids = staf yang dibenarkan dalam paparan.
     * @return array{ok:bool,error:string,n:int}
     */
    public static function saveRosterWeek(PDO $db, array $actor, string $monday, array $cells, array $uids): array
    {
        if (!self::isOwner($actor)) return ['ok' => false, 'error' => 'Akses ditolak.', 'n' => 0];
        $mon = self::weekStart($monday);
        $cur = self::roster($db, $mon, date('Y-m-d', strtotime($mon . ' +7 day')));
        $allowed = array_flip(array_map('intval', $uids));
        $n = 0;
        foreach ($cells as $uid => $row) {
            $uid = (int) $uid;
            if (!isset($allowed[$uid]) || !is_array($row) || !self::canRoster($actor, $uid)) continue;
            for ($i = 0; $i < 7; $i++) {
                $v = $row[$i] ?? null;
                if (!is_string($v) || preg_match('/^(-1|\d+)$/D', $v) !== 1) continue;
                $v = (int) $v; $day = date('Y-m-d', strtotime($mon . ' +' . $i . ' day'));
                $c = $cur[$uid . '|' . $day] ?? null;
                $was = $c === null ? -1 : (int) ($c['shift_id'] ?? 0);
                if ($v === $was) continue;
                $r = self::saveRoster($db, $actor, $uid, $day, $v, (string) ($c['note'] ?? ''));
                if (!$r['ok']) return ['ok' => false, 'error' => $r['error'], 'n' => $n];
                $n++;
            }
        }
        return ['ok' => true, 'error' => '', 'n' => $n];
    }

    /** Salin jadual minggu lepas (pengecualian hari rehat/syif) ke minggu ini untuk staf dalam paparan. */
    public static function copyRosterWeek(PDO $db, array $actor, string $monday, array $uids): array
    {
        $mon = self::weekStart($monday); $prev = date('Y-m-d', strtotime($mon . ' -7 day'));
        $old = self::roster($db, $prev, $mon);
        $cells = [];
        foreach ($uids as $uid) for ($i = 0; $i < 7; $i++) {
            $r = $old[(int) $uid . '|' . date('Y-m-d', strtotime($prev . ' +' . $i . ' day'))] ?? null;
            $cells[(int) $uid][$i] = (string) ($r === null ? -1 : (int) ($r['shift_id'] ?? 0));
        }
        return self::saveRosterWeek($db, $actor, $mon, $cells, $uids);
    }

    /** @return array{start:int,end:int,brk:int,name:string,color:?string,shiftId:?int,type:string,normallyWork:bool,ph:?array,rostered:bool} */
    public static function schedFor(array $ctx, int $uid, string $k, ?int $firstInMin = null): array
    {
        $st = $ctx['settings'];
        $a = $ctx['astaff'][$uid] ?? [];
        $r = $ctx['roster'][$uid . '|' . $k] ?? null;
        $ph = $ctx['holidays'][$k] ?? null;
        // Cuti khusus negeri: staf yang cawangannya bukan di negeri itu tidak mendapat cuti tersebut.
        if ($ph !== null && !empty($ctx['hstates'][$k]) && isset($ctx['ustate'][$uid]) && !in_array($ctx['ustate'][$uid], $ctx['hstates'][$k], true)) $ph = null;
        $def = isset($a['shift_id']) && $a['shift_id'] !== null ? ($ctx['shifts'][$a['shift_id']] ?? null) : null;
        if (empty($a['rot_start']) && !empty($a['shifts'])) {
            // Beberapa syif dibenarkan: pilih yang waktu mulanya paling hampir dengan waktu masuk (tanpa rekod masuk: yang paling awal).
            $best = null; $bd = PHP_INT_MAX;
            foreach ($a['shifts'] as $sid) {
                if (!isset($ctx['shifts'][$sid])) continue;
                $sm = self::minOf(substr((string) $ctx['shifts'][$sid]['start_time'], 0, 5));
                $d = $firstInMin === null ? $sm : abs($sm - $firstInMin);
                if ($d < $bd) { $bd = $d; $best = $ctx['shifts'][$sid]; }
            }
            if ($best !== null) $def = $best;
        }
        if (!empty($a['rot_start'])) {
            $rid = self::rotShiftId($ctx['cycle'] ?? [], (int) $a['rot_start'], $k);
            if ($rid !== null && isset($ctx['shifts'][$rid])) $def = $ctx['shifts'][$rid];
        }
        $s = $def !== null ? self::shiftObj($def) : ['start' => self::minOf(substr((string) $st['work_start'], 0, 5)), 'end' => self::minOf(substr((string) $st['work_end'], 0, 5)), 'brk' => (int) $st['break_min'], 'name' => 'Waktu biasa', 'color' => null, 'shiftId' => null];
        $wd = !empty($a['work_days']) ? $a['work_days'] : self::parseDays((string) $st['work_days']);
        $type = in_array((int) date('w', strtotime($k)), $wd, true) ? 'work' : 'rest';
        if ($r !== null) {
            $sh = $r['shift_id'] !== null ? ($ctx['shifts'][$r['shift_id']] ?? null) : null;
            if ($sh !== null) { $s = self::shiftObj($sh); $type = 'work'; } else $type = 'rest';
        }
        $normally = $type === 'work';
        if ($ph !== null) $type = 'ph';
        return $s + ['type' => $type, 'normallyWork' => $normally, 'ph' => $ph, 'rostered' => $r !== null];
    }

    public static function schedText(array $sc): string
    {
        $h = static fn (int $m): string => sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
        return match ($sc['type']) {
            'ph' => 'Cuti umum · ' . $sc['ph']['name'],
            'rest' => 'Hari rehat',
            default => $sc['name'] . ' ' . $h($sc['start']) . '–' . $h($sc['end']) . ($sc['brk'] ? ' · rehat ' . $sc['brk'] . 'm' : ''),
        };
    }

    /**
     * Kira kehadiran harian bagi seorang staf. $events = baris fm_v2_attendance_events (semua staf dibenarkan; ditapis ikut $uid).
     * $nowTs untuk menentukan "masa depan" dan hari yang masih terbuka.
     * @return list<array<string,mixed>>
     */
    public static function computeDays(array $ctx, array $events, int $uid, string $from, string $toExcl, ?int $nowTs = null): array
    {
        $st = $ctx['settings'];
        $nowTs ??= time();
        $today = date('Y-m-d', $nowTs);
        $nowMin = (int) date('G', $nowTs) * 60 + (int) date('i', $nowTs);
        $by = [];
        foreach ($events as $e) if ((int) $e['user_id'] === $uid) $by[substr((string) $e['at_time'], 0, 10)][] = $e;
        $out = [];
        for ($k = $from; $k < $toExcl; $k = self::nextDay($k)) {
            $sc = self::schedFor($ctx, $uid, $k);
            $list = $by[$k] ?? [];
            usort($list, static fn (array $a, array $b): int => strcmp((string) $a['at_time'], (string) $b['at_time']) ?: ((int) $a['id'] <=> (int) $b['id']));
            $gross = 0.0; $open = null; $firstIn = null; $lastOut = null; $rest = 0.0; $restOpen = null; $restCount = 0;
            $mins = static fn (array $a, array $b): float => (strtotime((string) $b['at_time']) - strtotime((string) $a['at_time'])) / 60;
            foreach ($list as $p) {
                if ($p['kind'] === 'in') { $open ??= $p; $firstIn ??= $p; }
                elseif ($p['kind'] === 'restin') { if ($open && !$restOpen) $restOpen = $p; }
                elseif ($p['kind'] === 'restout') { if ($restOpen) { $rest += $mins($restOpen, $p); $restOpen = null; $restCount++; } }
                elseif ($p['kind'] === 'out' && $open) { $gross += $mins($open, $p); if ($restOpen) { $rest += $mins($restOpen, $p); $restOpen = null; $restCount++; } $open = null; $lastOut = $p; }
            }
            if ($firstIn !== null && count($ctx['astaff'][$uid]['shifts'] ?? []) > 1) $sc = self::schedFor($ctx, $uid, $k, self::minOf((string) $firstIn['at_time']));
            $autoBreak = !$restCount && $sc['brk'] > 0 && $gross - $rest >= 360 ? $sc['brk'] : 0;
            $worked = max(0.0, $gross - $rest - $autoBreak);
            $restOver = $restCount && $sc['brk'] > 0 && $rest > $sc['brk'] + 5 ? $rest - $sc['brk'] : 0;
            $present = $firstIn !== null;
            $late = 0; $ot = 0.0; $early = 0;
            if ($present && $sc['type'] === 'work') {
                $fi = self::minOf((string) $firstIn['at_time']);
                if ($fi - $sc['start'] > (int) $st['grace_min']) $late = $fi - $sc['start'];
                if ($lastOut && !$open) {
                    $lo = self::minOf((string) $lastOut['at_time']);
                    $o = $lo - $sc['end'];
                    if ($o >= (int) $st['ot_min_minutes'] && $o > 0) $ot = $o;
                    if ($lo < $sc['end']) $early = $sc['end'] - $lo;
                }
            } elseif ($present && $sc['type'] === 'rest' && (int) $st['ot_offday_all'] === 1) $ot = $worked;
            elseif ($present && $sc['type'] === 'ph') $ot = $worked;
            $ot = (int) round(min($ot, $worked));
            $lv = $ctx['leaves'][$uid . '|' . $k] ?? null;
            $f = $ctx['flags'][$uid . '|' . $k] ?? null;
            $lateExcused = $late > 0 && !empty($f['late_excused']);
            $otStatus = null; $otPaid = 0;
            if ($ot > 0) {
                if (($f['ot_status'] ?? null) === 'approved') { $otStatus = 'approved'; $otPaid = $f['ot_min'] !== null ? min((int) $f['ot_min'], (int) round($worked)) : $ot; }
                elseif (($f['ot_status'] ?? null) === 'rejected') $otStatus = 'rejected';
                else { $otStatus = 'pending'; $otPaid = 0; } // V2.291 OT belum lulus tidak pernah dibayar
            } elseif (($f['ot_status'] ?? null) === 'approved' && !empty($f['ot_min'])) { $otStatus = 'approved'; $otPaid = min((int) $f['ot_min'], (int) round($worked)); }
            $out[] = ['key' => $k, 'sched' => $sc, 'type' => $sc['type'], 'workday' => $sc['type'] === 'work', 'list' => $list, 'present' => $present, 'worked' => $worked, 'gross' => $gross,
                'rest' => $rest, 'restCount' => $restCount, 'autoBreak' => $autoBreak, 'restOver' => $restOver, 'late' => $lateExcused ? 0 : $late, 'lateRaw' => $late, 'lateExcused' => $lateExcused,
                'ot' => $ot, 'otPaid' => $otPaid, 'otStatus' => $otStatus, 'otKind' => $sc['type'] === 'work' ? 'normal' : $sc['type'], 'early' => $early, 'open' => $open !== null, 'onRest' => $restOpen !== null,
                'future' => $k > $today || ($k === $today && !$present && $nowMin < $sc['end']), 'regular' => max(0.0, $worked - $ot), 'leave' => $lv, 'leaveX' => $lv !== null && isset($ctx['leaveX'][$uid . '|' . $k]), 'flag' => $f, 'firstIn' => $firstIn, 'lastOut' => $lastOut];
        }
        return $out;
    }


    /** Cuti diluluskan (fm_v2_leaves) dalam julat: "uid|tarikh" => kategori. */
    public static function leaves(PDO $db, string $from, string $toExcl): array
    {
        try {
            $q = $db->prepare("SELECT user_id, category, start_date, end_date FROM fm_v2_leaves WHERE status = 'approved' AND start_date < ? AND end_date >= ?");
            $q->execute([$toExcl, $from]);
            $rows = $q->fetchAll();
        } catch (Throwable $e) {
            return [];
        }
        $o = [];
        foreach ($rows as $r) {
            $k = max((string) $r['start_date'], $from);
            $end = min((string) $r['end_date'], date('Y-m-d', strtotime($toExcl . ' -1 day')));
            for ($n = 0; $k <= $end && $n < 400; $k = self::nextDay($k), $n++) $o[(int) $r['user_id'] . '|' . $k] = (string) $r['category'];
        }
        return $o;
    }

    /** Kategori cuti berbayar yang ada kelayakan tahunan (Cuti Lain Lain dan Tanpa Sebab sudah tanpa gaji). */
    public const QUOTA_PAID = ['tahunan', 'sakit', 'bersalin', 'khas', 'ganti', 'warded'];

    /**
     * Hari cuti diluluskan yang MELEBIHI kelayakan setahun (owner 2026-12-30: lebihan tanpa gaji). Dikira ikut kategori dan tahun, ikut tarikh:
     * hari terawal menggunakan kelayakan dahulu. Staf yang belum ada rekod kelayakan langsung pada tahun itu tidak dikira (belum ditetapkan, bukan 0).
     * Hanya hari BEKERJA dikira (hari rehat staf itu dan cuti umum tidak menggunakan kelayakan).
     * @return array<string,true> "uid|tarikh" => true, dalam julat sahaja.
     */
    public static function leaveExcess(PDO $db, string $from, string $toExcl, ?array $base = null): array
    {
        try {
            $y1 = (int) substr($from, 0, 4);
            // jadual dari 1 Jan supaya hari rehat dan cuti umum sebelum bulan itu juga tidak menggunakan kelayakan
            $base ??= self::scheduleCtx($db, $y1 . '-01-01', $toExcl);
            $wide = ['roster' => self::roster($db, $y1 . '-01-01', $toExcl), 'holidays' => self::holidays($db, $y1 . '-01-01', $toExcl)] + $base;
            $in = "'" . implode("','", self::QUOTA_PAID) . "'";
            $q = $db->prepare("SELECT id, user_id, category, start_date, end_date FROM fm_v2_leaves WHERE status = 'approved' AND category IN ($in) AND start_date < ? AND end_date >= ? ORDER BY start_date, id");
            $q->execute([$toExcl, $y1 . '-01-01']);
            $rows = $q->fetchAll();
            if (!$rows) return [];
            $qq = $db->prepare('SELECT user_id, year, category, days FROM fm_v2_leave_quota WHERE year >= ? AND year <= ?');
            $qq->execute([$y1, (int) substr($toExcl, 0, 4)]);
            $quota = []; $has = [];
            foreach ($qq->fetchAll() as $r) { $quota[(int) $r['user_id'] . '|' . (int) $r['year'] . '|' . $r['category']] = (int) $r['days']; $has[(int) $r['user_id'] . '|' . (int) $r['year']] = true; }
        } catch (Throwable $e) {
            return [];
        }
        $used = []; $o = [];
        foreach ($rows as $r) {
            $end = (string) $r['end_date'];
            for ($k = max((string) $r['start_date'], $y1 . '-01-01'), $n = 0; $k <= $end && $k < $toExcl && $n < 400; $k = self::nextDay($k), $n++) {
                $y = (int) substr($k, 0, 4); $u = (int) $r['user_id'];
                if (!isset($has[$u . '|' . $y])) continue;
                if (self::schedFor($wide, $u, $k)['type'] !== 'work') continue; // hari rehat / cuti umum tidak menggunakan kelayakan
                $key = $u . '|' . $y . '|' . $r['category'];
                $used[$key] = ($used[$key] ?? 0) + 1;
                if ($used[$key] > ($quota[$key] ?? 0) && $k >= $from) $o[$u . '|' . $k] = true;
            }
        }
        return $o;
    }

    /** Konteks jadual untuk mengira hari cuti bekerja; null jika jadual tidak tersedia. */
    public static function leaveCtx(PDO $db, string $from, string $toExcl): ?array
    {
        try { return self::scheduleCtx($db, $from, $toExcl); } catch (Throwable $e) { return null; }
    }

    /** Hari BEKERJA (bukan hari rehat staf itu atau cuti umum) dalam permohonan cuti; $fallback (hari kalendar) jika jadual tiada. */
    public static function leaveWorkDays(?array $ctx, int $uid, string $start, string $end, int $fallback): int
    {
        if ($ctx === null) return $fallback;
        $n = 0;
        for ($k = $start, $i = 0; $k <= $end && $i < 400; $k = self::nextDay($k), $i++) if (self::schedFor($ctx, $uid, $k)['type'] === 'work') $n++;
        return $n;
    }

    /** Tarikh bukan hari bekerja untuk satu staf dalam julat (untuk anggaran di borang cuti). @return list<string> */
    public static function leaveOffDays(PDO $db, int $uid, string $from, int $span = 400): array
    {
        $to = date('Y-m-d', strtotime($from . ' +' . $span . ' days'));
        $ctx = self::leaveCtx($db, $from, $to);
        if ($ctx === null) return [];
        $o = [];
        for ($k = $from, $i = 0; $k < $to && $i < $span; $k = self::nextDay($k), $i++) if (self::schedFor($ctx, $uid, $k)['type'] !== 'work') $o[] = $k;
        return $o;
    }

    /** Staf aktif dengan cuti berbayar diluluskan pada tahun itu tetapi belum ada kelayakan ditetapkan (tiada rekod langsung). @return list<int> */
    public static function leaveUnset(PDO $db, int $year): array
    {
        try {
            $in = "'" . implode("','", self::QUOTA_PAID) . "'";
            $q = $db->prepare("SELECT DISTINCT l.user_id FROM fm_v2_leaves l WHERE l.status = 'approved' AND l.category IN ($in) AND l.start_date >= ? AND l.start_date < ?
                AND NOT EXISTS (SELECT 1 FROM fm_v2_leave_quota z WHERE z.user_id = l.user_id AND z.year = ?)");
            $q->execute([$year . '-01-01', ($year + 1) . '-01-01', $year]);
            return array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
        } catch (Throwable $e) {
            return [];
        }
    }

    /** Sasaran KPI kehadiran. */
    public static function kpiTargets(array $st): array
    {
        return ['attend' => (int) $st['kpi_attend_pct'], 'ontime' => (int) $st['kpi_ontime_pct'], 'late' => (int) $st['kpi_late_max'], 'absent' => (float) $st['kpi_absent_max']];
    }

    public static function kpiMetrics(array $days): array
    {
        $el = array_values(array_filter($days, static fn (array $d): bool => $d['workday'] && !$d['future']));
        $leave = count(array_filter($el, static fn (array $d): bool => $d['leave'] !== null && !$d['present']));
        $hadir = count(array_filter($el, static fn (array $d): bool => $d['present']));
        $base = count($el) - $leave;
        $ontime = count(array_filter($el, static fn (array $d): bool => $d['present'] && !($d['late'] > 0)));
        $sum = self::summarize($days);
        return ['base' => $base, 'hadir' => $hadir, 'leave' => $leave, 'attend' => $base > 0 ? min(100, (int) round($hadir / $base * 100)) : null, 'ontime' => $hadir > 0 ? (int) round($ontime / $hadir * 100) : null,
            'late' => $sum['lateCount'], 'lateMin' => $sum['lateMin'], 'absent' => (float) $sum['absent'], 'worked' => $sum['workedMin']];
    }

    /** @return array{attend:?bool,ontime:?bool,late:bool,absent:bool} */
    public static function kpiPass(array $m, array $t): array
    {
        return ['attend' => $m['attend'] === null ? null : $m['attend'] >= $t['attend'], 'ontime' => $m['ontime'] === null ? null : $m['ontime'] >= $t['ontime'], 'late' => $m['late'] <= $t['late'], 'absent' => $m['absent'] <= $t['absent']];
    }

    /** KPI 6 bulan terakhir (sehingga $endMonth) bagi satu staf. @return list<array{m:string,met:array}> */
    public static function kpiMonths(PDO $db, int $uid, string $endMonth): array
    {
        $first = date('Y-m', strtotime($endMonth . '-01 -5 months'));
        [$from] = self::monthRange($first);
        [, $to] = self::monthRange($endMonth);
        $ctx = self::context($db, $from, $to);
        $ev = self::events($db, $from, $to, $uid);
        $o = [];
        for ($i = 0; $i < 6; $i++) {
            $m = date('Y-m', strtotime($first . '-01 +' . $i . ' months'));
            [$a, $b] = self::monthRange($m);
            $o[] = ['m' => $m, 'met' => self::kpiMetrics(self::computeDays($ctx, $ev, $uid, $a, $b))];
        }
        return $o;
    }

    public static function saveKpi(PDO $db, array $actor, array $in): array
    {
        if (!self::isHr($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        $int = static fn (mixed $v, int $hi): ?int => is_string($v) && preg_match('/^\d{1,3}$/D', $v) === 1 && (int) $v <= $hi ? (int) $v : null;
        $a = $int($in['kpi_attend_pct'] ?? null, 100); $o = $int($in['kpi_ontime_pct'] ?? null, 100); $l = $int($in['kpi_late_max'] ?? null, 31);
        $ab = is_string($in['kpi_absent_max'] ?? null) && preg_match('/^\d{1,2}(\.\d)?$/D', $in['kpi_absent_max']) === 1 && (float) $in['kpi_absent_max'] <= 31 ? number_format((float) $in['kpi_absent_max'], 1, '.', '') : null;
        if (in_array(null, [$a, $o, $l, $ab], true)) return ['ok' => false, 'error' => 'Nilai KPI tidak sah.'];
        $old = self::settings($db);
        $db->prepare('UPDATE fm_v2_att_settings SET kpi_attend_pct = ?, kpi_ontime_pct = ?, kpi_late_max = ?, kpi_absent_max = ? WHERE id = 1')->execute([$a, $o, $l, $ab]);
        self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'settings', 'kpi', null, null, ['a' => $old['kpi_attend_pct'], 'o' => $old['kpi_ontime_pct']], ['a' => $a, 'o' => $o, 'l' => $l, 'ab' => $ab]);
        return ['ok' => true, 'error' => ''];
    }

    // ---------- papan langsung ----------
    /** Penapis nama: setiap perkataan carian mesti ada dalam nama atau username. */
    public static function nameMatch(array $s, string $q): bool
    {
        $hay = ($s['name'] ?? '') . ' ' . ($s['username'] ?? '');
        foreach (preg_split('/\s+/u', trim($q), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $w) if (mb_stripos($hay, $w) === false) return false;
        return true;
    }

    /** Status setiap staf pada $today. @return list<array<string,mixed>> */
    public static function board(PDO $db, string $today, int $branch = 0, ?int $nowTs = null): array
    {
        $next = self::nextDay($today);
        $ctx = self::context($db, $today, $next);
        $ev = self::events($db, $today, $next);
        $nowTs ??= time();
        $nowMin = (int) date('G', $nowTs) * 60 + (int) date('i', $nowTs);
        $out = [];
        foreach (self::staff($db, $branch) as $s) {
            $uid = (int) $s['id'];
            $d = self::computeDays($ctx, $ev, $uid, $today, $next, $nowTs)[0];
            $last = $d['list'] ? $d['list'][count($d['list']) - 1] : null;
            $sc = $d['sched'];
            if ($last !== null) $st = $last['kind'] === 'restin' ? 'rehat' : ($last['kind'] === 'out' ? 'balik' : 'kerja');
            elseif ($d['leave'] !== null && $sc['type'] === 'work') $st = 'cuti';
            elseif ($sc['type'] === 'ph') $st = 'umum';
            elseif ($sc['type'] === 'rest') $st = 'off';
            elseif ($nowMin < $sc['start'] + (int) $ctx['settings']['grace_min']) $st = 'belum';
            else $st = 'tiada';
            $out[] = ['s' => $s, 'd' => $d, 'st' => $st];
        }
        return $out;
    }

    /** Rumusan bulanan bagi senarai hari yang telah dikira. */
    public static function summarize(array $days): array
    {
        $present = 0; $absent = 0; $late = 0; $lateMin = 0; $ot = 0; $otPaid = 0; $otPending = 0; $worked = 0.0; $open = 0; $workdays = 0;
        foreach ($days as $d) {
            if ($d['present']) $present++;
            if ($d['workday'] && !$d['future']) { $workdays++; if (!$d['present'] && $d['leave'] === null) $absent++; }
            if ($d['late'] > 0) { $late++; $lateMin += $d['late']; }
            $ot += $d['ot']; $otPaid += $d['otPaid'];
            if ($d['otStatus'] === 'pending') $otPending += $d['ot'];
            $worked += $d['worked'];
            if ($d['open']) $open++;
        }
        return ['present' => $present, 'absent' => $absent, 'workdays' => $workdays, 'lateCount' => $late, 'lateMin' => $lateMin, 'otMin' => $ot, 'otPaidMin' => $otPaid, 'otPendingMin' => $otPending, 'workedMin' => (int) round($worked), 'openCount' => $open];
    }

    // ---------- jejak lokasi ----------
    /**
     * Staf hantar lokasi. Hanya direkod selagi sudah Check In dan belum Check Out hari ini.
     * @return array{tracking:bool,inside?:?bool,interval_min?:int,skipped?:bool,reason?:string,error?:string}
     */
    public static function ping(PDO $db, array $user, mixed $lat, mixed $lng, mixed $acc, ?string $now = null): array
    {
        $uid = (int) ($user['id'] ?? 0);
        if ($uid < 1 || (int) ($user['active'] ?? 0) !== 1 || !in_array($user['role'] ?? '', ['staff', 'admin'], true)) return ['tracking' => false, 'reason' => 'not_staff'];
        $st = self::settings($db);
        if ((int) $st['track_enabled'] !== 1) return ['tracking' => false, 'reason' => 'disabled'];
        $now ??= date('Y-m-d H:i:s');
        $today = substr($now, 0, 10);
        $state = FmClock::state(FmClock::day($db, $uid, $today));
        if (!$state['open']) return ['tracking' => false, 'reason' => 'not_clocked_in'];
        if ($lat === null || $lat === '') return ['tracking' => true, 'interval_min' => (int) $st['track_interval_min'], 'probe' => true];
        $num = static fn (mixed $v): ?float => is_string($v) && preg_match('/^-?\d{1,3}(\.\d{1,20})?$/D', $v) === 1 ? (float) $v : null;
        $la = $num($lat); $lo = $num($lng); $ac = $num($acc);
        if ($la === null || $lo === null || abs($la) > 90 || abs($lo) > 180) return ['tracking' => true, 'error' => 'Lokasi tidak sah.', 'interval_min' => (int) $st['track_interval_min']];
        $pq = $db->prepare('SELECT at_time, inside FROM fm_v2_att_pings WHERE user_id = ? ORDER BY at_time DESC, id DESC LIMIT 1');
        $pq->execute([$uid]);
        $prev = $pq->fetch();
        if (is_array($prev) && strtotime((string) $prev['at_time']) > strtotime($now) - 45) return ['tracking' => true, 'skipped' => true, 'interval_min' => (int) $st['track_interval_min']];
        $branch = (int) ($user['branch_id'] ?? 0);
        $geos = FmClock::geos($db, $user);
        $dist = null; $inside = null;
        $near = FmClock::nearestGeo($geos['list'], $la, $lo);
        if ($near !== null) {
            $dist = $near['dist'];
            $inside = $geos['anywhere'] || $dist <= $near['radius'] + min($ac ?? 0.0, 50.0);
        } elseif ($geos['anywhere']) $inside = true;
        $db->prepare('INSERT INTO fm_v2_att_pings (user_id, branch_id, at_time, lat, lng, accuracy_m, distance_m, inside) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$uid, $branch > 0 ? $branch : null, $now, round($la, 6), round($lo, 6), $ac === null ? null : (int) min(65535, round($ac)), $dist === null ? null : (int) round($dist), $inside === null ? null : ($inside ? 1 : 0)]);
        if (random_int(1, 100) === 1) $db->prepare('DELETE FROM fm_v2_att_pings WHERE at_time < ?')->execute([date('Y-m-d H:i:s', strtotime($now . ' -90 days'))]);
        return ['tracking' => true, 'inside' => $inside, 'interval_min' => (int) $st['track_interval_min']];
    }

    /** Ping terakhir setiap staf yang sedang bekerja hari ini (Check In belum Check Out). */
    public static function liveTrack(PDO $db, string $today, ?int $nowTs = null): array
    {
        $nowTs ??= time();
        $st = self::settings($db);
        $out = [];
        foreach (self::staff($db) as $s) {
            $uid = (int) $s['id'];
            $state = FmClock::state(FmClock::day($db, $uid, $today));
            $q = $db->prepare('SELECT at_time, lat, lng, accuracy_m, distance_m, inside FROM fm_v2_att_pings WHERE user_id = ? AND at_time >= ? ORDER BY at_time DESC, id DESC LIMIT 1');
            $q->execute([$uid, $today . ' 00:00:00']);
            $p = $q->fetch() ?: null;
            $age = $p === null ? null : (int) floor(($nowTs - strtotime((string) $p['at_time'])) / 60);
            $out[] = ['s' => $s, 'working' => $state['open'], 'p' => $p, 'age' => $age, 'stale' => $state['open'] && ($age === null || $age > (int) $st['track_stale_min']), 'outside' => $p !== null && $p['inside'] !== null && (int) $p['inside'] === 0 && $state['open']];
        }
        return $out;
    }

    public static function pingHistory(PDO $db, int $uid, string $day, int $limit = 120): array
    {
        $q = $db->prepare('SELECT at_time, lat, lng, accuracy_m, distance_m, inside FROM fm_v2_att_pings WHERE user_id = ? AND at_time >= ? AND at_time < ? ORDER BY at_time DESC, id DESC LIMIT ' . max(1, min(500, $limit)));
        $q->execute([$uid, $day . ' 00:00:00', self::nextDay($day) . ' 00:00:00']);
        return $q->fetchAll();
    }

    /** Laporan bulanan semua staf (untuk grafik). @return array{rows:list<array>,trend:list<array>,t:array} */
    public static function monthReport(PDO $db, string $month, ?int $nowTs = null): array
    {
        [$a, $b] = self::monthRange($month);
        $ctx = self::context($db, $a, $b);
        $ev = self::events($db, $a, $b);
        $t = self::kpiTargets($ctx['settings']);
        $rows = [];
        foreach (self::staff($db) as $s) {
            $days = self::computeDays($ctx, $ev, (int) $s['id'], $a, $b, $nowTs);
            $wd = array_filter($days, static fn (array $d): bool => $d['workday'] && !$d['future']);
            $hadir = count(array_filter($wd, static fn (array $d): bool => $d['present']));
            $cuti = count(array_filter($wd, static fn (array $d): bool => !$d['present'] && $d['leave'] !== null));
            $base = count($wd);
            $tiada = max(0, $base - $hadir - $cuti);
            $km = self::kpiMetrics($days); $kp = self::kpiPass($km, $t);
            $rows[] = ['s' => $s, 'days' => $days, 'sum' => self::summarize($days), 'base' => $base, 'hadir' => $hadir, 'cuti' => $cuti, 'tiada' => $tiada, 'rate' => $base ? (int) round($hadir / $base * 100) : 0, 'km' => $km,
                'kHit' => count(array_filter($kp, static fn ($v): bool => $v === true)), 'kAll' => count(array_filter($kp, static fn ($v): bool => $v !== null))];
        }
        usort($rows, static fn (array $x, array $y): int => $y['rate'] <=> $x['rate'] ?: $y['hadir'] <=> $x['hadir']);
        $trend = [];
        for ($k = $a; $k < $b; $k = self::nextDay($k)) {
            $sched = 0; $pres = 0; $late = 0; $fut = false;
            foreach ($rows as $r) {
                $d = $r['days'][(int) substr($k, 8) - 1] ?? null;
                if ($d === null) continue;
                if ($d['future']) $fut = true;
                if ($d['workday'] && !$d['future']) { $sched++; if ($d['present']) $pres++; if ($d['late'] > 0) $late++; }
            }
            $trend[] = ['k' => $k, 'sched' => $sched, 'pres' => $pres, 'late' => $late, 'fut' => $fut];
        }
        return ['rows' => $rows, 'trend' => $trend, 't' => $t];
    }

    /** Semua peristiwa dalam julat tarikh (untuk satu staf atau semua). */
    public static function events(PDO $db, string $from, string $toExcl, int $uid = 0): array
    {
        $q = $db->prepare('SELECT id, user_id, branch_id, kind, at_time, distance_m, accuracy_m, photo, manual, note FROM fm_v2_attendance_events WHERE at_time >= ? AND at_time < ?' . ($uid > 0 ? ' AND user_id = ?' : '') . ' ORDER BY at_time, id');
        $q->execute($uid > 0 ? [$from . ' 00:00:00', $toExcl . ' 00:00:00', $uid] : [$from . ' 00:00:00', $toExcl . ' 00:00:00']);
        return $q->fetchAll();
    }
}

/** V2.192 Gaji kehadiran: kadar gaji setiap staf dan kiraan gaji bulanan (port computePay Abe Din Auto). */
final class FmAttPay
{
    public const TYPES = ['daily' => 'Harian', 'hourly' => 'Sejam', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan'];
    public const LATE = ['none' => 'Tiada potongan', 'per_minute' => 'Ikut minit lewat', 'per_late' => 'Ikut bilangan lewat', 'pay_rate' => 'Ikut kadar gaji (maks 8 jam sehari)'];
    private const FULL = 480;

    public static function defaults(): array
    {
        return ['pay_type' => 'daily', 'rate_sen' => 0, 'ot_rate_sen' => 0, 'late_mode' => 'none', 'late_rate_sen' => 0, 'monthly_workdays' => 26, 'allowance_sen' => 0, 'pay_day' => 4, 'commission_type' => 'none', 'commission_rate_sen' => 0];
    }

    public const COMM = ['none' => 'Tiada komisen', 'percent' => 'Peratus jualan', 'per_unit' => 'Seunit', 'manual' => 'Manual'];

    /**
     * Kadar gaji. Gaji pokok dan elaun tetap diambil daripada profil staf (jika gaji pokok diisi di profil, jenis = bulanan);
     * OT, potongan lewat, komisen, hari kerja dan hari bayaran kekal daripada tetapan Kehadiran.
     * $fromProfile = false memulangkan data mentah fm_v2_att_pay sahaja (untuk simpan).
     */
    /** V2.291 Kadar yang kelihatan seperti gaji bulanan tersalah jenis (cth. harian RM1,900). */
    public static function suspect(?array $p): bool
    {
        if ($p === null) return false;
        $r = (int) ($p['rate_sen'] ?? 0);
        return match ((string) ($p['pay_type'] ?? '')) { 'daily' => $r > 50000, 'hourly' => $r > 10000, 'weekly' => $r > 300000, default => false };
    }

    public static function profiles(PDO $db, bool $fromProfile = true): array
    {
        $o = [];
        foreach ($db->query('SELECT user_id, pay_type, rate_sen, ot_rate_sen, late_mode, late_rate_sen, monthly_workdays, allowance_sen, pay_day, commission_type, commission_rate_sen FROM fm_v2_att_pay')->fetchAll() as $r) $o[(int) $r['user_id']] = $r;
        if (!$fromProfile) return $o;
        try { $pf = $db->query('SELECT user_id, salary_sen, allowance_sen FROM fm_v2_staff_profiles WHERE salary_sen > 0')->fetchAll(); } catch (PDOException) { return $o; } // jadual profil tiada lajur gaji (persekitaran lama / ujian)
        foreach ($pf as $r) {
            $uid = (int) $r['user_id'];
            if (isset($o[$uid]) && ($o[$uid]['pay_type'] ?? 'monthly') !== 'monthly' && (int) ($o[$uid]['rate_sen'] ?? 0) > 0 && !self::suspect($o[$uid])) continue; // jenis lain (harian/sejam/mingguan) dipilih di pop-up Kadar: guna kadar yang disimpan
            $p = $o[$uid] ?? self::defaults();
            $p['user_id'] = $uid; $p['pay_type'] = 'monthly'; $p['rate_sen'] = (int) $r['salary_sen'];
            if ($r['allowance_sen'] !== null) $p['allowance_sen'] = (int) $r['allowance_sen'];
            $p['from_profile'] = 1;
            $o[$uid] = $p;
        }
        return $o;
    }

    /** Tangga gaji pokok (RM), sama dengan dropdown profil staf: fm_v2_settings 'salary_steps'. @return list<int> */
    public static function steps(PDO $db): array
    {
        $def = [1200, 1300, 1350, 1500, 1550, 1600, 1700, 1800, 1900, 2000, 2300];
        try {
            $q = $db->prepare("SELECT value FROM fm_v2_settings WHERE name = 'salary_steps'"); $q->execute(); $v = $q->fetchColumn();
            if (is_string($v) && $v !== '') { $l = array_values(array_unique(array_map('intval', array_filter(explode(',', $v), 'ctype_digit')))); sort($l); if ($l) return $l; }
        } catch (PDOException) { /* jadual tetapan belum ada: lalai */ }
        return $def;
    }

    private static function sen(mixed $v): ?int
    {
        if (!is_string($v)) return null;
        $v = trim(str_replace(',', '', $v));
        if ($v === '') return 0;
        return preg_match('/^\d{1,6}(\.\d{1,2})?$/D', $v) === 1 ? (int) round((float) $v * 100) : null;
    }

    public static function save(PDO $db, array $actor, int $uid, array $in): array
    {
        if (!FmAttPro::isHr($actor) || FmAttPro::isSelfHr($actor, $uid)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (FmAttPro::staff($db, 0, $uid) === []) return ['ok' => false, 'error' => 'Staf tidak dijumpai.'];
        $type = (string) ($in['pay_type'] ?? ''); $late = (string) ($in['late_mode'] ?? 'none');
        if (!isset(self::TYPES[$type]) || !isset(self::LATE[$late])) return ['ok' => false, 'error' => 'Jenis gaji atau potongan tidak sah.'];
        $rate = self::sen($in['rate'] ?? null); $ot = self::sen($in['ot_rate'] ?? null); $lr = self::sen($in['late_rate'] ?? null); $al = self::sen($in['allowance'] ?? null);
        $md = is_string($in['monthly_workdays'] ?? null) && preg_match('/^\d{1,2}$/D', $in['monthly_workdays']) === 1 ? (int) $in['monthly_workdays'] : 0;
        $pd = is_string($in['pay_day'] ?? null) && preg_match('/^[0-6]$/D', $in['pay_day']) === 1 ? (int) $in['pay_day'] : -1;
        if (!array_key_exists('commission_type', $in)) { // komisen kini dari Point staf: kekalkan tetapan lama (komisen mingguan) tanpa mengubahnya
            $q0 = $db->prepare('SELECT commission_type, commission_rate_sen FROM fm_v2_att_pay WHERE user_id = ?'); $q0->execute([$uid]); $o0 = $q0->fetch();
            $in['commission_type'] = is_array($o0) ? (string) $o0['commission_type'] : 'none'; $in['commission_rate'] = is_array($o0) ? number_format((int) $o0['commission_rate_sen'] / 100, 2, '.', '') : '0';
        }
        $ct = (string) ($in['commission_type'] ?? 'none'); $cr = self::sen($in['commission_rate'] ?? '0');
        if (!isset(self::COMM[$ct]) || $cr === null) return ['ok' => false, 'error' => 'Jenis atau kadar komisen tidak sah.'];
        if (in_array(null, [$rate, $ot, $lr, $al], true)) return ['ok' => false, 'error' => 'Jumlah wang tidak sah (RM, maksimum 2 perpuluhan).'];
        if ($md < 1 || $md > 31 || $pd < 0) return ['ok' => false, 'error' => 'Hari kerja sebulan 1 hingga 31 dan hari bayaran mesti sah.'];
        if (self::suspect(['pay_type' => $type, 'rate_sen' => $rate])) return ['ok' => false, 'error' => 'Kadar ' . strtolower(self::TYPES[$type]) . ' RM' . number_format($rate / 100, 2) . ' terlalu tinggi. Jika ini gaji pokok sebulan, pilih jenis Bulanan.'];
        $old = self::profiles($db, false)[$uid] ?? null;
        $data = ['pay_type' => $type, 'rate_sen' => $rate, 'ot_rate_sen' => $ot, 'late_mode' => $late, 'late_rate_sen' => $lr, 'monthly_workdays' => $md, 'allowance_sen' => $al, 'pay_day' => $pd, 'commission_type' => $ct, 'commission_rate_sen' => $cr];
        $q = $db->prepare('SELECT COUNT(*) FROM fm_v2_att_pay WHERE user_id = ?');
        $q->execute([$uid]);
        if ((int) $q->fetchColumn() > 0) $db->prepare('UPDATE fm_v2_att_pay SET pay_type=?, rate_sen=?, ot_rate_sen=?, late_mode=?, late_rate_sen=?, monthly_workdays=?, allowance_sen=?, pay_day=?, commission_type=?, commission_rate_sen=? WHERE user_id = ?')->execute([...array_values($data), $uid]);
        else $db->prepare('INSERT INTO fm_v2_att_pay (user_id, pay_type, rate_sen, ot_rate_sen, late_mode, late_rate_sen, monthly_workdays, allowance_sen, pay_day, commission_type, commission_rate_sen) VALUES (?,?,?,?,?,?,?,?,?,?,?)')->execute([$uid, ...array_values($data)]);
        if ($type === 'monthly' && $rate > 0) { // gaji bulanan: gaji pokok dan elaun disimpan juga ke profil staf supaya kekal sama
            try { $db->prepare('UPDATE fm_v2_staff_profiles SET salary_sen = ?, allowance_sen = ? WHERE user_id = ?')->execute([$rate, $al, $uid]); } catch (PDOException) { /* lajur gaji tiada */ }
        }
        FmAttPro::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'pay', 'upsert', $uid, null, $old, $data);
        return ['ok' => true, 'error' => ''];
    }

    /** Jumlah hari bekerja sebulan sahaja (dipakai kadar harian); baris gaji dicipta dengan nilai lalai jika belum ada. */
    public static function saveMonthlyDays(PDO $db, array $actor, int $uid, int $days): array
    {
        if (!FmAttPro::isHr($actor) || FmAttPro::isSelfHr($actor, $uid)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if ($days < 1 || $days > 31) return ['ok' => false, 'error' => 'Hari kerja sebulan 1 hingga 31.'];
        if (FmAttPro::staff($db, 0, $uid) === []) return ['ok' => false, 'error' => 'Staf tidak dijumpai.'];
        $old = self::profiles($db, false)[$uid] ?? null;
        $db->prepare('INSERT INTO fm_v2_att_pay (user_id, monthly_workdays) VALUES (?, ?) ON DUPLICATE KEY UPDATE monthly_workdays = VALUES(monthly_workdays)')->execute([$uid, $days]);
        FmAttPro::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'pay', 'monthly_days', $uid, null, $old, ['monthly_workdays' => $days]);
        return ['ok' => true, 'error' => ''];
    }

    /** Potongan advance/pinjaman bagi bulan $month (Y-m): ikut fm_v2_staff_requests berstatus dibayar. @return list<array{amt:float,n:int,of:int,kind:string}> */
    public static function advances(PDO $db, int $uid, string $month): array
    {
        try {
            $q = $db->prepare("SELECT kind, amount_sen, months, monthly_sen, paid_at FROM fm_v2_staff_requests WHERE user_id = ? AND status = 'paid' AND paid_at IS NOT NULL");
            $q->execute([$uid]);
            $rows = $q->fetchAll();
        } catch (Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $start = substr((string) $r['paid_at'], 0, 7);
            $n = $r['kind'] === 'loan' ? max(1, (int) $r['months']) : 1;
            if ($r['kind'] === 'loan') $start = date('Y-m', strtotime($start . '-01 +1 month'));
            $i = ((int) substr($month, 0, 4) - (int) substr($start, 0, 4)) * 12 + (int) substr($month, 5) - (int) substr($start, 5);
            if ($i < 0 || $i >= $n) continue;
            $total = (int) $r['amount_sen'];
            $monthly = $r['kind'] === 'loan' && (int) $r['monthly_sen'] > 0 ? (int) $r['monthly_sen'] : intdiv($total, $n);
            $amt = $i === $n - 1 ? $total - $monthly * ($n - 1) : $monthly;
            if ($amt > 0) $out[] = ['amt' => $amt / 100, 'n' => $i + 1, 'of' => $n, 'kind' => (string) $r['kind']];
        }
        return $out;
    }

    private static function schedMin(array $sc): int { return max(0, $sc['end'] - $sc['start'] - $sc['brk']); }

    /** Hari dalam bulan yang jatuh pada hari bayaran mingguan. */
    private static function paydays(string $month, int $pd): array
    {
        [$a, $b] = FmAttPro::monthRange($month);
        $o = [];
        for ($k = $a; $k < $b; $k = FmAttPro::nextDay($k)) if ((int) date('w', strtotime($k)) === $pd) $o[] = $k;
        return $o;
    }

    /**
     * Kira gaji sebulan. $days = FmAttPro::computeDays(), $p = baris fm_v2_att_pay (atau null), $adv = senarai advances().
     * Semua nilai wang dalam RM (float); bulatkan ke sen pada paparan.
     */
    public static function compute(array $days, ?array $p, array $settings, array $adv, string $month, array $opt = []): array
    {
        $week = $opt['week'] ?? null; $manual = $opt['manual'] ?? []; $commSum = (float) ($opt['comm'] ?? 0.0);
        $pay = $p === null ? null : ['type' => $p['pay_type'], 'rate' => (int) $p['rate_sen'] / 100, 'ot' => (int) $p['ot_rate_sen'] / 100, 'late_mode' => $p['late_mode'], 'late_rate' => (int) $p['late_rate_sen'] / 100, 'md' => max(1, (int) $p['monthly_workdays']), 'allow' => (int) $p['allowance_sen'] / 100, 'pay_day' => (int) $p['pay_day']];
        $pay ??= ['type' => 'daily', 'rate' => 0.0, 'ot' => 0.0, 'late_mode' => 'none', 'late_rate' => 0.0, 'md' => 26, 'allow' => 0.0, 'pay_day' => 4];
        // Kadar OT sejam: ikut kadar yang diisi; jika kosong, lalai Akta Kerja 1955 (gaji bulanan ÷ 26 ÷ 8, kadar harian ÷ 8, kadar sejam).
        $otAuto = false;
        if ($pay['ot'] <= 0 && $pay['rate'] > 0) {
            $auto = match ($pay['type']) { 'monthly' => $pay['rate'] / 26 / 8, 'daily' => $pay['rate'] / 8, 'hourly' => $pay['rate'], default => 0.0 };
            if ($auto > 0) { $pay['ot'] = round($auto, 2); $otAuto = true; }
        }
        if ($pay['type'] === 'weekly' && $manual) {
            $weekOf = static function (string $k) use ($pay): string { while ((int) date('w', strtotime($k)) !== $pay['pay_day']) $k = FmAttPro::nextDay($k); return $k; };
            $days = array_values(array_filter($days, static fn (array $d): bool => !isset($manual[$weekOf($d['key'])])));
        }
        $paidLeave = 0; $unpaidLeave = 0; $absent = 0; $leaveMin = 0; $paidCat = [];
        foreach ($days as $d) {
            $L = $d['leave'];
            if ($L !== null && $d['type'] !== 'work') continue;
            if (!$d['workday'] || $d['future']) continue;
            if ($L !== null && !$d['present']) { if (in_array($L, FmAttPro::UNPAID_LEAVE, true) || !empty($d['leaveX'])) $unpaidLeave++; else { $paidLeave++; $paidCat[$L] = ($paidCat[$L] ?? 0) + 1; $leaveMin += self::schedMin($d['sched']); } }
            elseif ($L === null && !$d['present']) $absent++;
        }
        $phDays = array_filter($days, static fn (array $d): bool => $d['type'] === 'ph' && $d['sched']['normallyWork'] && !$d['future']);
        $workedMin = array_sum(array_column($days, 'worked')); $regMin = array_sum(array_column($days, 'regular'));
        $otRaw = array_sum(array_column($days, 'ot')); $otMin = array_sum(array_column($days, 'otPaid'));
        $otBy = ['normal' => 0, 'rest' => 0, 'ph' => 0];
        foreach ($days as $d) $otBy[$d['otKind']] = ($otBy[$d['otKind']] ?? 0) + $d['otPaid'];
        $otPending = array_sum(array_map(static fn (array $d): int => $d['otStatus'] === 'pending' ? $d['ot'] : 0, $days));
        $lateMin = array_sum(array_column($days, 'late')); $lateCount = count(array_filter($days, static fn (array $d): bool => $d['late'] > 0));
        $presentDays = count(array_filter($days, static fn (array $d): bool => $d['present']));
        $openDays = count(array_filter($days, static fn (array $d): bool => $d['open'] && $d['key'] < date('Y-m-d')));
        $rate = $pay['rate']; $base = 0.0; $note = ''; $absentDeduct = 0.0; $unpaidDeduct = 0.0; $leavePay = 0.0; $holidayPay = 0.0;
        $wd = max(1, count(FmAttPro::parseDays((string) $settings['work_days'])));
        if ($pay['type'] === 'daily') {
            $n = count(array_filter($days, static fn (array $d): bool => $d['present'] && ($d['type'] === 'work' || ($d['type'] === 'rest' && (int) $settings['ot_offday_all'] !== 1))));
            $base = $n * $rate; $note = $n . ' hari × RM' . number_format($rate, 2);
            $leavePay = $paidLeave * $rate; $holidayPay = count($phDays) * $rate;
        } elseif ($pay['type'] === 'hourly') {
            $cap = $regMin;
            $base = $cap / 60 * $rate; $note = number_format($cap / 60, 2) . ' jam × RM' . number_format($rate, 2);
            $leavePay = $leaveMin / 60 * $rate; $holidayPay = array_sum(array_map(fn (array $d): int => self::schedMin($d['sched']), $phDays)) / 60 * $rate;
        } elseif ($pay['type'] === 'weekly') {
            $ks = self::paydays($month, $pay['pay_day']);
            if ($week !== null) { $base = $manual[$week] ?? $rate; $note = isset($manual[$week]) ? 'Gaji manual minggu ini' : 'Gaji seminggu (bayar ' . FmAttPro::DAYS[$pay['pay_day']] . ' ' . date('d/m', strtotime($week)) . ')'; }
            else { $base = array_sum(array_map(static fn (string $k): float => $manual[$k] ?? $rate, $ks)); $note = count($ks) . ' × ' . FmAttPro::DAYS[$pay['pay_day']] . ' × RM' . number_format($rate, 2) . ($manual ? ' (' . count($manual) . ' manual)' : ''); }
            $absentDeduct = $absent * $rate / $wd; $unpaidDeduct = $unpaidLeave * $rate / $wd;
        } else {
            $base = $rate; $note = 'Gaji bulanan'; $absentDeduct = $absent * $rate / $pay['md']; $unpaidDeduct = $unpaidLeave * $rate / $pay['md'];
        }
        $rM = (float) $settings['ot_restday_mult']; $pM = (float) $settings['ot_ph_mult'];
        $otPay = $otBy['normal'] / 60 * $pay['ot'] * (float) ($settings['ot_normal_mult'] ?? 1) + $otBy['rest'] / 60 * $pay['ot'] * $rM + $otBy['ph'] / 60 * $pay['ot'] * $pM;
        $dayRate = $pay['type'] === 'daily' ? $rate : ($pay['type'] === 'monthly' ? $rate / $pay['md'] : ($pay['type'] === 'weekly' ? $rate / $wd : $rate / 60 * self::FULL));
        // Tetapan HR: tambahan gaji bila bekerja pada cuti umum (x gaji sehari); lalai 0 = tiada tambahan. Gaji jam tidak terlibat.
        if ($pay['type'] !== 'hourly' && (float) ($settings['ph_work_extra'] ?? 0) > 0) $holidayPay += (float) ($settings['ph_work_extra'] ?? 0) * $dayRate * count(array_filter($days, static fn (array $d): bool => $d['type'] === 'ph' && $d['present']));
        $shortMin = 0; $shortDays = 0;
        // V2.298: semua staf sama: gaji sehari ÷ 7.5 jam ÷ 60 × minit lewat (bundar pada jumlah akhir); gaji jam dibayar ikut jam sahaja
        $perDay = match ($pay['type']) { 'daily' => $rate, 'monthly' => $rate / max(1, (int) $pay['md']), 'weekly' => $rate / $wd, default => 0.0 };
        $lateDeduct = round($lateMin * $perDay / 7.5 / 60, 2);
        $lastWk = true;
        if ($week !== null) { $pds = self::paydays(substr($week, 0, 7), $pay['pay_day']); $lastWk = $pds !== [] && end($pds) === $week; if (!$lastWk) { $adv = []; $pay['allow'] = 0.0; } }
        $advDeduct = array_sum(array_column($adv, 'amt'));
        $net = $commSum + $base + $leavePay + $holidayPay + $otPay + $pay['allow'] - $lateDeduct - $absentDeduct - $unpaidDeduct - $advDeduct;
        return ['hasPay' => $p !== null, 'type' => $pay['type'], 'base' => $base, 'baseNote' => $note, 'leavePay' => $leavePay, 'holidayPay' => $holidayPay, 'otRate' => (float) $pay['ot'], 'otAuto' => $otAuto, 'otDays' => (static function () use ($days, $pay, $rM, $pM): array { $o = []; foreach ($days as $d) { if ($d['otPaid'] > 0) $o[] = ['d' => (string) $d['key'], 'k' => (string) $d['otKind'], 'm' => (int) $d['otPaid'], 'rm' => $d['otPaid'] / 60 * $pay['ot'] * ($d['otKind'] === 'rest' ? $rM : ($d['otKind'] === 'ph' ? $pM : 1.0))]; } return $o; })(), 'otPay' => $otPay, 'otBy' => $otBy, 'allowance' => $pay['allow'], 'lateDeduct' => $lateDeduct, 'absentDeduct' => $absentDeduct, 'unpaidDeduct' => $unpaidDeduct,
            'advDeduct' => $advDeduct, 'adv' => $adv, 'comm' => $commSum, 'lastWk' => $lastWk, 'net' => $net, 'presentDays' => $presentDays, 'absent' => $absent, 'paidLeave' => $paidLeave, 'paidCat' => $paidCat, 'unpaidLeave' => $unpaidLeave, 'phDays' => count($phDays), 'workedMin' => (int) round($workedMin), 'otMin' => (int) $otMin, 'otRaw' => (int) $otRaw, 'otPendingMin' => (int) $otPending,
            'lateMin' => (int) $lateMin, 'lateCount' => $lateCount, 'shortMin' => $shortMin, 'shortDays' => $shortDays, 'openDays' => $openDays];
    }

    /** Komisen dan gaji manual dalam julat tarikh bayaran. @return array{sum:float,manual:array<string,float>,rows:list<array>} */
    public static function commissions(PDO $db, int $uid, string $from, string $toExcl): array
    {
        try {
            $q = $db->prepare('SELECT id, pay_date, kind, amount_sen, basis, note FROM fm_v2_att_comm WHERE user_id = ? AND pay_date >= ? AND pay_date < ? ORDER BY pay_date, id');
            $q->execute([$uid, $from, $toExcl]);
            $rows = $q->fetchAll();
        } catch (Throwable $e) {
            return ['sum' => 0.0, 'manual' => [], 'rows' => []];
        }
        $sum = 0.0; $man = [];
        foreach ($rows as $r) {
            if ($r['kind'] === 'salary') $man[(string) $r['pay_date']] = ($man[(string) $r['pay_date']] ?? 0.0) + (int) $r['amount_sen'] / 100;
            else $sum += (int) $r['amount_sen'] / 100;
        }
        return ['sum' => $sum, 'manual' => $man, 'rows' => $rows];
    }

    /** Tambah komisen ($kind 'comm') atau gaji manual ($kind 'salary', menggantikan yang sedia ada pada tarikh itu). */
    public static function addComm(PDO $db, array $actor, int $uid, string $payDate, string $kind, mixed $amount, mixed $basis, string $note): array
    {
        if (($actor['role'] ?? '') !== 'owner' || (int) ($actor['active'] ?? 1) !== 1) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (!in_array($kind, ['comm', 'salary'], true) || FmAttPro::validDay($payDate) === null || FmAttPro::staff($db, 0, $uid) === []) return ['ok' => false, 'error' => 'Tarikh atau staf tidak sah.'];
        $sen = self::sen($amount);
        if ($sen === null || ($sen === 0 && $kind === 'comm')) return ['ok' => false, 'error' => 'Jumlah RM tidak sah.'];
        $b = null;
        if (is_string($basis) && trim($basis) !== '') { if (preg_match('/^\d{1,9}(\.\d{1,2})?$/D', trim($basis)) !== 1) return ['ok' => false, 'error' => 'Asas jualan/unit tidak sah.']; $b = trim($basis); }
        $note = mb_substr(trim($note), 0, 120);
        if (preg_match('/[\x00-\x1F]/', $note) === 1) return ['ok' => false, 'error' => 'Catatan tidak sah.'];
        $aid = (int) ($actor['id'] ?? 0) ?: null;
        if ($kind === 'salary') $db->prepare("DELETE FROM fm_v2_att_comm WHERE user_id = ? AND pay_date = ? AND kind = 'salary'")->execute([$uid, $payDate]);
        $db->prepare('INSERT INTO fm_v2_att_comm (user_id, pay_date, kind, amount_sen, basis, note, created_by) VALUES (?,?,?,?,?,?,?)')->execute([$uid, $payDate, $kind, $sen, $b, $note === '' ? null : $note, $aid]);
        FmAttPro::audit($db, $aid, 'comm', 'insert', $uid, $payDate, null, ['kind' => $kind, 'amount_sen' => $sen]);
        return ['ok' => true, 'error' => ''];
    }

    public static function deleteComm(PDO $db, array $actor, int $id): bool
    {
        if (($actor['role'] ?? '') !== 'owner' || (int) ($actor['active'] ?? 1) !== 1) return false;
        $q = $db->prepare('SELECT user_id, pay_date, kind, amount_sen FROM fm_v2_att_comm WHERE id = ?');
        $q->execute([$id]);
        $r = $q->fetch();
        if (!is_array($r)) return false;
        $db->prepare('DELETE FROM fm_v2_att_comm WHERE id = ?')->execute([$id]);
        FmAttPro::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'comm', 'delete', (int) $r['user_id'], (string) $r['pay_date'], $r, null);
        return true;
    }

    /** Bayaran satu hari bayaran $wk: staf bergaji mingguan (hari bayaran sepadan) dan staf berkomisen. */
    public static function week(PDO $db, string $wk, ?int $nowTs = null): array
    {
        $from = date('Y-m-d', strtotime($wk . ' -6 days')); $to = FmAttPro::nextDay($wk);
        $ctx = FmAttPro::context($db, $from, $to);
        $ev = FmAttPro::events($db, $from, $to);
        $dow = (int) date('w', strtotime($wk));
        $pp = self::profiles($db);
        $out = [];
        foreach (FmAttPro::staff($db) as $s) {
            $uid = (int) $s['id']; $p = $pp[$uid] ?? null;
            if ($p === null) continue;
            $weekly = $p['pay_type'] === 'weekly' && (int) $p['pay_day'] === $dow;
            if (!$weekly && $p['commission_type'] === 'none') continue;
            $cm = self::commissions($db, $uid, $wk, $to);
            $c = null;
            if ($weekly) {
                $days = FmAttPro::computeDays($ctx, $ev, $uid, $from, $to, $nowTs);
                $c = self::compute($days, $p, $ctx['settings'], self::advances($db, $uid, substr($wk, 0, 7)), substr($wk, 0, 7), ['week' => $wk, 'manual' => $cm['manual'], 'comm' => $cm['sum']]);
            }
            $out[] = ['s' => $s, 'p' => $p, 'weekly' => $weekly, 'c' => $c, 'comm' => $cm, 'total' => $weekly ? $c['net'] : $cm['sum']];
        }
        return $out;
    }

    /** Hari bayaran seterusnya (termasuk hari ini) bagi hari dalam minggu $pd. */
    public static function nextPayday(int $pd, ?string $from = null): string
    {
        $k = $from ?? date('Y-m-d');
        for ($i = 0; $i < 7 && (int) date('w', strtotime($k)) !== $pd; $i++) $k = FmAttPro::nextDay($k);
        return $k;
    }

    /** Gaji sebulan semua staf. @return list<array{s:array,c:array,days:array}> */
    public static function month(PDO $db, string $month, ?int $nowTs = null): array
    {
        [$a, $b] = FmAttPro::monthRange($month);
        $ctx = FmAttPro::context($db, $a, $b);
        $ev = FmAttPro::events($db, $a, $b);
        $pp = self::profiles($db);
        $out = [];
        foreach (FmAttPro::staff($db) as $s) {
            $uid = (int) $s['id'];
            $days = FmAttPro::computeDays($ctx, $ev, $uid, $a, $b, $nowTs);
            $cm = self::commissions($db, $uid, $a, $b);
            $out[] = ['s' => $s, 'days' => $days, 'p' => $pp[$uid] ?? null, 'c' => self::compute($days, $pp[$uid] ?? null, $ctx['settings'], self::advances($db, $uid, $month), $month, ['manual' => $cm['manual'], 'comm' => (($pp[$uid]['pay_type'] ?? '') === 'weekly') ? $cm['sum'] : 0.0])]; // V2.291: komisen bulanan/harian/sejam hanya dari Point staf; rekod komisen lama tidak ditambah lagi
        }
        return $out;
    }
}

/**
 * V2.221 Caruman berkanun sebulan (semua nilai dalam sen).
 * KWSP: Jadual Ketiga Akta KWSP (berkuat kuasa 1 Okt 2025). SOCSO: Jadual Ketiga Akta 4 dan EIS: Jadual Kedua Akta 800 (siling RM6,000, 1 Okt 2024).
 * Lindung 24 Jam (SKBBK): fasa 1 mulai 1 Jun 2026, dibayar pekerja sahaja.
 */
final class FmStatutory
{
    /** Had atas jalur gaji SOCSO/EIS yang pertama (RM); selepas itu setiap RM100 hingga RM6,000. */
    private const LOW = [30, 50, 70, 100, 140, 200];
    private const LOW_AMT = [
        // majikan kategori 1, pekerja kategori 1, majikan kategori 2, Lindung 24 Jam, EIS (setiap pihak)
        [40, 10, 30, 20, 5], [70, 20, 50, 30, 10], [110, 30, 80, 50, 15], [150, 40, 110, 65, 20], [210, 60, 150, 90, 25], [295, 85, 210, 125, 35],
    ];
    public const LINDUNG_FROM = '2026-06';
    public const FIRST_MONTH = '2026-01';
    private const FOREIGN = '/indonesia|bangladesh|nepal|myanmar|pakistan|filipina|philippine|thai|vietnam|kemboja|cambodia|laos|sri lanka|asing|foreign|bukan (warga|malaysia)|non.?malaysia/i';

    /** true = warga asing, false = warganegara (atau kosong), null = tidak pasti (dikira sebagai warganegara). */
    public static function foreign(?string $nat): ?bool
    {
        $nat = trim((string) $nat);
        if (preg_match(self::FOREIGN, $nat) === 1) return true;
        return $nat === '' || preg_match('/malaysia/i', $nat) === 1 ? false : null;
    }

    /** Umur genap pada hari pertama bulan $month. */
    public static function age(?string $dob, string $month): ?int
    {
        $d = is_string($dob) ? DateTimeImmutable::createFromFormat('!Y-m-d', substr($dob, 0, 10)) : false;
        if (!$d || (int) $d->format('Y') < 1900) return null;
        $m = new DateTimeImmutable($month . '-01');
        return $m < $d ? null : (int) $d->diff($m)->y;
    }

    /** Peratus $pct daripada $sen, dibundarkan naik ke ringgit penuh. */
    private static function ceilRm(int $sen, int $pct): int { return intdiv($sen * $pct + 9999, 10000) * 100; }

    /** @return array{ee:int,er:int} */
    public static function epf(int $sen, bool $foreign, bool $senior): array
    {
        if ($sen <= 0) return ['ee' => 0, 'er' => 0];
        if ($foreign) return ['ee' => self::ceilRm($sen, 2), 'er' => self::ceilRm($sen, 2)];
        if ($sen <= 1000) return ['ee' => 0, 'er' => 0];
        $top = $sen <= 500000 ? intdiv($sen + 1999, 2000) * 2000 : ($sen <= 2000000 ? intdiv($sen + 9999, 10000) * 10000 : $sen);
        if ($senior) return ['ee' => 0, 'er' => self::ceilRm($top, 4)];
        return ['ee' => self::ceilRm($top, 11), 'er' => self::ceilRm($top, $sen <= 500000 ? 13 : 12)];
    }

    /** Jadual PERKESO: kadar ke atas titik tengah jalur RM100; baki tepat 2.5 sen dibundarkan ke gandaan 5 sen yang ganjil, seperti jadual rasmi. */
    private static function mid(int $n, int $bp): int
    {
        $x = ($n * 100 - 50) * $bp; // sen x 100
        $lo = intdiv($x, 500) * 5;
        $rest = $x - $lo * 100;
        if ($rest === 250) return intdiv($lo, 5) % 2 === 0 ? $lo + 5 : $lo;
        return $rest > 250 ? $lo + 5 : $lo;
    }

    /** @return array{er1:int,ee1:int,er2:int,lindung:int,eis:int} */
    public static function perkeso(int $sen): array
    {
        if ($sen <= 0) return ['er1' => 0, 'ee1' => 0, 'er2' => 0, 'lindung' => 0, 'eis' => 0];
        foreach (self::LOW as $i => $top) if ($sen <= $top * 100) return array_combine(['er1', 'ee1', 'er2', 'lindung', 'eis'], self::LOW_AMT[$i]);
        $n = min(60, intdiv($sen + 9999, 10000));
        $er = self::mid($n, 175); $ee = self::mid($n, 50);
        return ['er1' => $er, 'ee1' => $ee, 'er2' => $er - $ee, 'lindung' => self::mid($n, 75), 'eis' => self::mid($n, 20)];
    }

    /**
     * @param array $c hasil FmAttPay::compute()
     * @param array $prof dob, nationality, epf_no, socso_no
     * @param bool $lindung tidak digunakan lagi (disimpan untuk panggilan lama); Lindung 24 Jam kini automatik untuk semua staf PERKESO, kecuali warganegara yang sudah opt-out ('lindung' dalam stat_off). Warga asing wajib.
     */
    public static function staff(array $c, array $prof, string $month, bool $lindung): array
    {
        $sen = static fn (float $v): int => max(0, (int) round($v * 100));
        // KWSP, SOCSO, EIS dan Lindung 24 Jam: semua daripada gaji pokok penuh yang ditetapkan owner di profil staf (asas + cuti bergaji), TANPA tolak lewat/tidak hadir/cuti tanpa gaji; komisen, imbuhan, elaun, upah cuti umum dan OT tidak dikira (keputusan owner).
        $wE = $sen($c['base'] + $c['leavePay']);
        $wS = $wE;
        $f = self::foreign($prof['nationality'] ?? null); $age = self::age($prof['dob'] ?? null, $month);
        $senior = $age !== null && $age >= 60;
        $e = self::epf($wE, $f === true, $senior); $p = self::perkeso($wS);
        $eis = $f === true || $senior || ($age !== null && $age < 18) ? 0 : $p['eis'];
        $out = in_array('lindung', (array) ($prof['stat_off'] ?? []), true);
        $lin = $month >= self::LINDUNG_FROM && ($f === true || !$out) ? $p['lindung'] : 0;
        $flags = [];
        if (!$c['hasPay']) $flags[] = 'Kadar gaji belum ditetapkan';
        if ($age === null) $flags[] = 'Tiada tarikh lahir';
        if ($f === null) $flags[] = 'Semak warganegara';
        if (trim((string) ($prof['epf_no'] ?? '')) === '') $flags[] = 'Tiada no. KWSP';
        if (trim((string) ($prof['socso_no'] ?? '')) === '') $flags[] = 'Tiada no. PERKESO';
        $off = (array) ($prof['stat_off'] ?? []);
        if (in_array('epf', $off, true)) $e = ['ee' => 0, 'er' => 0];
        if (in_array('socso', $off, true)) { $p['ee1'] = 0; $p['er1'] = 0; $p['er2'] = 0; $lin = 0; }
        if (in_array('eis', $off, true)) $eis = 0;
        $r = ['wageEpf' => $wE, 'wageSocso' => $wS, 'epfEe' => $e['ee'], 'epfEr' => $e['er'], 'socEe' => $senior ? 0 : $p['ee1'], 'socEr' => $senior ? $p['er2'] : $p['er1'], 'lindung' => $lin, 'eisEe' => $eis, 'eisEr' => $eis, 'flags' => $flags];
        // Jumlah yang ditetapkan sendiri oleh owner (kad Caruman bulanan, mod edit) menggantikan angka auto, kecuali caruman itu dimatikan.
        $amt = (array) ($prof['stat_amt'] ?? []);
        if ($amt) {
            $blocked = [
                'epfEe' => in_array('epf', $off, true), 'epfEr' => in_array('epf', $off, true),
                'socEe' => in_array('socso', $off, true), 'socEr' => in_array('socso', $off, true),
                'eisEe' => in_array('eis', $off, true), 'eisEr' => in_array('eis', $off, true),
                'lindung' => in_array('socso', $off, true) || $month < self::LINDUNG_FROM || ($f !== true && $out),
            ];
            foreach ($blocked as $k => $b) if (!$b && isset($amt[$k])) $r[$k] = max(0, (int) $amt[$k]);
        }
        $r['ee'] = $r['epfEe'] + $r['socEe'] + $r['lindung'] + $r['eisEe']; $r['er'] = $r['epfEr'] + $r['socEr'] + $r['eisEr'];
        return $r;
    }
}

/** V2.221 Data Laporan HR: gaji, OT, cuti dan caruman (owner sahaja; kawalan akses di public/attendance.php). */
final class FmHrReport
{
    public const RANGES = [1 => '1 bulan', 3 => '3 bulan', 6 => '6 bulan', 12 => '12 bulan'];

    /** @return array<int,array<string,mixed>> */
    private static function profiles(PDO $db): array
    {
        require_once __DIR__ . '/staff.php';
        $o = [];
        foreach ($db->query('SELECT user_id, dob, nationality, epf_no, socso_no FROM fm_v2_staff_profiles')->fetchAll() as $r) $o[(int) $r['user_id']] = $r;
        foreach (FmStaffProfiles::statOff($db) as $uid => $l) if (isset($o[$uid])) $o[$uid]['stat_off'] = $l;
        foreach (FmStaffProfiles::statAmt($db) as $uid => $l) if (isset($o[$uid])) $o[$uid]['stat_amt'] = $l;
        return $o;
    }

    private static function match(array $s, int $branch, string $q): bool
    {
        return ($branch === 0 || (int) ($s['branch_id'] ?? 0) === $branch) && FmAttPro::nameMatch($s, $q);
    }

    /** Gaji dan caruman sebulan. @return list<array{s:array,c:array,st:array,gross:float,ded:float,net:float}> */
    public static function payroll(PDO $db, string $month, int $branch, string $q, bool $lindung, array $addComm = []): array
    {
        $pr = self::profiles($db); $out = [];
        foreach (FmAttPay::month($db, $month) as $r) {
            if (!self::match($r['s'], $branch, $q)) continue;
            $c = $r['c'];
            $x = (float) ($addComm[(int) $r['s']['id']] ?? 0.0); // V2.291 komisen Point staf
            if ($x > 0) { $c['comm'] += $x; $c['net'] += $x; }
            $st = FmStatutory::staff($c, $pr[(int) $r['s']['id']] ?? [], $month, $lindung);
            $gross = $c['base'] + $c['leavePay'] + $c['holidayPay'] + $c['otPay'] + $c['allowance'] + $c['comm'];
            $ded = $c['lateDeduct'] + $c['absentDeduct'] + $c['unpaidDeduct'];
            $out[] = ['s' => $r['s'], 'c' => $c, 'p' => $r['p'] ?? null, 'st' => $st, 'gross' => $gross, 'ded' => $ded, 'net' => $c['net'] - $st['ee'] / 100];
        }
        return $out;
    }

    /** @return list<string> bulan dari yang paling awal */
    public static function months(string $end, int $n): array
    {
        $o = [];
        for ($i = $n - 1; $i >= 0; $i--) $o[] = date('Y-m', strtotime($end . '-01 -' . $i . ' month'));
        return $o;
    }

    /** OT kehadiran (diluluskan) dan claim OT (diluluskan/dibayar) setiap staf. */
    public static function ot(PDO $db, string $end, int $n, int $branch, string $q): array
    {
        $o = [];
        foreach (self::months($end, $n) as $m) foreach (FmAttPay::month($db, $m) as $r) {
            if (!self::match($r['s'], $branch, $q)) continue;
            $id = (int) $r['s']['id']; $c = $r['c'];
            $o[$id] ??= ['s' => $r['s'], 'min' => 0, 'pend' => 0, 'pay' => 0.0, 'cmin' => 0, 'cpay' => 0.0];
            $o[$id]['min'] += $c['otMin']; $o[$id]['pend'] += $c['otPendingMin']; $o[$id]['pay'] += $c['otPay'];
        }
        $w = $db->prepare("SELECT user_id, COALESCE(SUM(minutes), 0) AS mins, COALESCE(SUM(amount_sen), 0) AS amt FROM fm_v2_claims WHERE category = 'ot' AND status IN ('approved', 'paid') AND claim_date >= ? AND claim_date < ? GROUP BY user_id");
        $w->execute([self::months($end, $n)[0] . '-01', FmAttPro::monthRange($end)[1]]);
        foreach ($w->fetchAll() as $r) if (isset($o[(int) $r['user_id']])) { $o[(int) $r['user_id']]['cmin'] = (int) $r['mins']; $o[(int) $r['user_id']]['cpay'] = (int) $r['amt'] / 100; }
        $o = array_values(array_filter($o, static fn (array $r): bool => $r['min'] + $r['pend'] + $r['cmin'] > 0 || $r['cpay'] > 0));
        usort($o, static fn (array $a, array $b): int => $b['pay'] + $b['cpay'] <=> $a['pay'] + $a['cpay'] ?: $b['min'] + $b['cmin'] <=> $a['min'] + $a['cmin'] ?: strcasecmp((string) $a['s']['name'], (string) $b['s']['name']));
        return $o;
    }

    /** Permohonan cuti dalam julat bulan: hari yang jatuh dalam julat itu sahaja. */
    public static function leaves(PDO $db, string $from, string $to, int $branch, string $q): array
    {
        $a = $from . '-01'; $b = date('Y-m-d', strtotime(FmAttPro::monthRange($to)[1] . ' -1 day'));
        $w = $db->prepare("SELECT l.user_id AS id, l.category, l.start_date, l.end_date, l.status, u.username, u.branch_id, COALESCE(NULLIF(sp.full_name, ''), u.username) AS name, b.name AS branch_name
            FROM fm_v2_leaves l JOIN fm_v2_users u ON u.id = l.user_id LEFT JOIN fm_v2_staff_profiles sp ON sp.user_id = u.id LEFT JOIN fm_v2_branches b ON b.id = u.branch_id
            WHERE l.status IN ('pending', 'approved', 'rejected') AND l.start_date <= ? AND l.end_date >= ? ORDER BY name");
        $w->execute([$b, $a]);
        $o = [];
        $lctx = FmAttPro::leaveCtx($db, $a, date('Y-m-d', strtotime($b . ' +1 day')));
        foreach ($w->fetchAll() as $r) {
            if (!self::match($r, $branch, $q)) continue;
            $d0 = max($a, substr((string) $r['start_date'], 0, 10)); $d1 = min($b, substr((string) $r['end_date'], 0, 10));
            $d = FmAttPro::leaveWorkDays($lctx, (int) $r['id'], $d0, $d1, FmLeaves::days($d0, $d1) ?? 0); // hari bekerja sahaja (rehat dan cuti umum tidak dikira)
            $id = (int) $r['id'];
            $o[$id] ??= ['s' => $r, 'approved' => 0, 'pending' => 0, 'rejected' => 0, 'n' => 0, 'cat' => []];
            $o[$id][$r['status']] += $d; $o[$id]['n']++;
            if ($r['status'] === 'approved') $o[$id]['cat'][$r['category']] = ($o[$id]['cat'][$r['category']] ?? 0) + $d;
        }
        return array_values($o);
    }
}

/**
 * V2.291 Senarai gaji bulanan semua staf: suis potongan caruman, komisen Point staf (boleh diedit) dan butang Sah (kunci bulan).
 * Tiada jadual baharu: semua disimpan dalam fm_v2_settings ('payded', 'paycomm:YYYY-MM:uid', 'payrun:YYYY-MM:uid').
 */
final class FmPayRun
{
    public const DED = ['epf' => 'KWSP', 'socso' => 'SOCSO', 'eis' => 'EIS'];

    private static function owner(array $a): bool { return in_array($a['role'] ?? '', ['owner', 'admin'], true) && (int) ($a['active'] ?? 1) === 1; }

    private static function put(PDO $db, string $name, string $value): void
    {
        $u = $db->prepare('UPDATE fm_v2_settings SET value = ? WHERE name = ?'); $u->execute([$value, $name]); // sah pada MySQL dan SQLite ujian
        if ($u->rowCount() === 0) {
            $q = $db->prepare('SELECT COUNT(*) FROM fm_v2_settings WHERE name = ?'); $q->execute([$name]);
            if ((int) $q->fetchColumn() === 0) $db->prepare('INSERT INTO fm_v2_settings (name, value) VALUES (?, ?)')->execute([$name, $value]);
        }
    }

    /** Caruman pekerja yang ditolak daripada gaji bersih. @return list<string> */
    public static function deductOn(PDO $db): array
    {
        try {
            $q = $db->prepare("SELECT value FROM fm_v2_settings WHERE name = 'payded'"); $q->execute(); $v = $q->fetchColumn();
        } catch (PDOException) { return []; }
        return is_string($v) ? array_values(array_intersect(array_keys(self::DED), explode(',', $v))) : [];
    }

    public static function setDeduct(PDO $db, array $actor, string $key, bool $on): array
    {
        if (!self::owner($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (!isset(self::DED[$key])) return ['ok' => false, 'error' => 'Jenis potongan tidak sah.'];
        $old = self::deductOn($db);
        $new = array_values(array_unique($on ? [...$old, $key] : array_diff($old, [$key])));
        self::put($db, 'payded', implode(',', $new));
        FmAttPro::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'payrun', 'deduct', null, null, $old, $new);
        return ['ok' => true, 'error' => ''];
    }

    /** Komisen yang diubah owner (sen) bagi bulan: uid => sen. */
    public static function overrides(PDO $db, string $month): array
    {
        $o = [];
        try {
            $q = $db->prepare('SELECT name, value FROM fm_v2_settings WHERE name LIKE ?'); $q->execute(['paycomm:' . $month . ':%']);
            foreach ($q->fetchAll() as $r) $o[(int) substr((string) $r['name'], 16)] = (int) $r['value'];
        } catch (PDOException) { /* tiada tetapan */ }
        return $o;
    }

    /** @return array<int,array<string,mixed>> uid => gambar gaji yang disahkan */
    public static function snaps(PDO $db, string $month): array
    {
        $o = [];
        try {
            $q = $db->prepare('SELECT name, value FROM fm_v2_settings WHERE name LIKE ?'); $q->execute(['payrun:' . $month . ':%']);
            foreach ($q->fetchAll() as $r) { $j = json_decode((string) $r['value'], true); if (is_array($j)) $o[(int) substr((string) $r['name'], 15)] = $j; }
        } catch (PDOException) { /* tiada tetapan */ }
        return $o;
    }

    /** Slip komisen yang disahkan berasingan (dibayar kemudian, lalai 15hb): uid => {c: sen, u, t}. @return array<int,array<string,mixed>> */
    public static function komSnaps(PDO $db, string $month): array
    {
        $o = [];
        try {
            $q = $db->prepare('SELECT name, value FROM fm_v2_settings WHERE name LIKE ?'); $q->execute(['paykom:' . $month . ':%']);
            foreach ($q->fetchAll() as $r) { $j = json_decode((string) $r['value'], true); if (is_array($j)) $o[(int) substr((string) $r['name'], 15)] = $j; }
        } catch (PDOException) { /* tiada tetapan */ }
        return $o;
    }

    /** Tarikh bayar komisen dalam bulan berikutnya (1 hingga 28, lalai 15). */
    public static function komDay(PDO $db): int
    {
        try { $q = $db->prepare("SELECT value FROM fm_v2_settings WHERE name = 'komday'"); $q->execute(); $v = $q->fetchColumn(); } catch (PDOException) { $v = false; }
        $d = $v === false ? 15 : (int) $v;
        return $d >= 1 && $d <= 28 ? $d : 15;
    }

    public static function saveKomDay(PDO $db, array $actor, string $day): array
    {
        if (!self::owner($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (preg_match('/^\d{1,2}$/D', trim($day)) !== 1 || (int) $day < 1 || (int) $day > 28) return ['ok' => false, 'error' => 'Tarikh bayar komisen mesti 1 hingga 28.'];
        self::put($db, 'komday', (string) (int) $day);
        return ['ok' => true, 'error' => ''];
    }

    /** Staf yang ada data Point bulan itu (tiket dibayar, refund atau jualan Opay). @return list<int> */
    private static function candidates(PDO $db, string $month): array
    {
        require_once __DIR__ . '/staff.php';
        $ids = array_keys(FmStaffPoints::month($db, $month));
        [$a, $b] = FmAttPro::monthRange($month);
        try {
            $q = $db->prepare("SELECT DISTINCT created_by FROM fm_v2_sales WHERE status = 'paid' AND created_at >= ? AND created_at < ?"); $q->execute([$a, $b]);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $u) $ids[] = (int) $u;
        } catch (PDOException) { /* jadual jualan tiada */ }
        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    /** Jumlah komisen RM Point staf bulan itu (tiket + aksesori Opay + hydrogel). */
    public static function pointComm(PDO $db, int $uid, string $month): float
    {
        require_once __DIR__ . '/staff.php';
        $t = 0.0;
        foreach (FmStaffPoints::days($db, $uid, $month) as $d) $t += (float) $d['rm'] + (float) $d['acc_rm'] + (float) $d['hydro_rm'];
        return round($t, 2);
    }

    /**
     * @return list<array<string,mixed>> satu baris setiap staf: s, c, st, auto, over, pc (komisen Point dipakai), income, ded, adv, epf, socso, eis, net, snap
     */
    public static function rows(PDO $db, string $month, int $branch, string $q, bool $lindung): array
    {
        $over = self::overrides($db, $month); $snaps = self::snaps($db, $month); $ksn = self::komSnaps($db, $month); $on = self::deductOn($db);
        $auto = [];
        $pdays = [];
        require_once __DIR__ . '/staff.php';
        foreach (self::candidates($db, $month) as $u) { $auto[$u] = self::pointComm($db, $u, $month); $pdays[$u] = FmStaffPoints::days($db, $u, $month); }
        $add = $auto;
        foreach ($over as $u => $sen) $add[$u] = $sen / 100;
        $imb = []; $rules = self::imbuhanRules($db);
        foreach ($pdays as $u => $dd) { $imb[$u] = self::imbuhan($dd, $rules, (int) $u); $add[$u] = ($add[$u] ?? 0.0) + $imb[$u]['rm']; }
        $out = [];
        foreach (FmHrReport::payroll($db, $month, $branch, $q, $lindung, $add) as $r) {
            $uid = (int) $r['s']['id']; $c = $r['c']; $st = $r['st'];
            $epf = in_array('epf', $on, true) ? $st['epfEe'] / 100 : 0.0;
            $soc = in_array('socso', $on, true) ? ($st['socEe'] + $st['lindung']) / 100 : 0.0;
            $eis = in_array('eis', $on, true) ? $st['eisEe'] / 100 : 0.0;
            $out[] = ['s' => $r['s'], 'c' => $c, 'st' => $st, 'uid' => $uid, 'auto' => $auto[$uid] ?? 0.0, 'over' => isset($over[$uid]) ? $over[$uid] / 100 : null, 'pc' => $add[$uid] ?? 0.0,
                'base' => $c['base'] + $c['leavePay'] + $c['holidayPay'], 'ot' => $c['otPay'], 'allow' => $c['allowance'], 'comm' => $c['comm'],
                'imb' => $imb[$uid] ?? null, 'imbu' => $rules['u'][$uid] ?? null, 'p' => $r['p'] ?? null, 'pdays' => $pdays[$uid] ?? [], 'late' => $c['lateDeduct'], 'ded' => $c['absentDeduct'] + $c['unpaidDeduct'], 'adv' => $c['advDeduct'], 'epf' => $epf, 'socso' => $soc, 'eis' => $eis,
                'net' => $c['net'] - $epf - $soc - $eis, 'snap' => $snaps[$uid] ?? null, 'ksnap' => $ksn[$uid] ?? null, 'bad' => FmAttPay::suspect($r['p'] ?? null), 'otNoRate' => $c['otMin'] > 0 && $c['otRate'] <= 0];
            // gaji dan komisen disahkan berasingan: bulan baharu (snapshot 'sp') ada Slip 1 gaji dan Slip 2 komisen
            $k = count($out) - 1; $sn = $out[$k]['snap']; $kn = $out[$k]['ksnap'];
            $split = $sn !== null && !empty($sn['sp']);
            $out[$k]['split'] = $split;
            $out[$k]['ecomm'] = $split ? ($kn !== null ? (int) $kn['c'] / 100 : $out[$k]['comm']) : ($sn !== null ? (int) $sn['c'] / 100 : $out[$k]['comm']);
            $out[$k]['eot'] = $split ? ($kn !== null ? (int) ($kn['o'] ?? 0) / 100 : $out[$k]['ot']) : ($sn !== null ? (int) $sn['o'] / 100 : $out[$k]['ot']);
            $out[$k]['eal'] = $split ? ($kn !== null ? (int) ($kn['a'] ?? 0) / 100 : $out[$k]['allow']) : ($sn !== null ? (int) $sn['a'] / 100 : $out[$k]['allow']);
            $out[$k]['enet'] = $sn === null ? $out[$k]['net'] : ((int) $sn['n'] / 100 + ($split ? $out[$k]['ecomm'] + $out[$k]['eot'] + $out[$k]['eal'] : 0.0));
        }
        return $out;
    }

    /** No IC, bank dan akaun untuk slip (hanya dipanggil bagi owner atau staf sendiri). @return array{ic:string,bank:string,acc:string} */
    public static function identity(PDO $db, int $uid): array
    {
        $o = ['ic' => '', 'bank' => '', 'acc' => ''];
        try {
            $q = $db->prepare('SELECT ic_enc, bank_name, bank_acc_enc FROM fm_v2_staff_profiles WHERE user_id = ?');
            $q->execute([$uid]);
            $r = $q->fetch();
            if (!$r) return $o;
            $o['bank'] = (string) ($r['bank_name'] ?? '');
            if (($r['ic_enc'] ?? null) !== null) $o['ic'] = (string) (FmSecret::openFor((string) $r['ic_enc'], 'fm-staff-ic:' . $uid) ?? '');
            if (($r['bank_acc_enc'] ?? null) !== null) $o['acc'] = (string) (FmSecret::openFor((string) $r['bank_acc_enc'], 'fm-staff-bank:' . $uid) ?? '');
        } catch (Throwable) { /* tiada profil */ }
        return $o;
    }

    /** Imbuhan sasaran Point repair sebulan: lalai semua staf ('all') dan khas bagi seorang staf ('u'). Tidak berkait dengan Tahap Point staf. @return array<string,mixed> */
    public static function imbuhanRules(PDO $db): array
    {
        $o = ['all' => ['t' => 0, 'rm' => 0.0, 'x' => []], 'u' => []];
        try {
            foreach ($db->query("SELECT name, value FROM fm_v2_settings WHERE name LIKE 'imb:%'")->fetchAll() as $r) {
                $x = explode(':', (string) $r['name']);
                if (count($x) === 4 && $x[1] === 'u' && ctype_digit($x[2]) && in_array($x[3], ['t', 'rm', 'x'], true)) { // khas bagi seorang staf
                    $u = (int) $x[2]; $o['u'][$u] ??= ['t' => 0, 'rm' => 0.0, 'x' => []];
                    if ($x[3] === 't') $o['u'][$u]['t'] = (int) $r['value']; elseif ($x[3] === 'rm') $o['u'][$u]['rm'] = (int) $r['value'] / 100.0; else $o['u'][$u]['x'] = self::parseTiers((string) $r['value']);
                } elseif (count($x) === 3 && $x[1] === 'all') {
                    if ($x[2] === 't') $o['all']['t'] = (int) $r['value']; elseif ($x[2] === 'rm') $o['all']['rm'] = (int) $r['value'] / 100.0; elseif ($x[2] === 'x') $o['all']['x'] = self::parseTiers((string) $r['value']);
                }
            }
        } catch (PDOException) { /* tiada tetapan */ }
        return $o;
    }

    /** Tingkat tambahan "point:sen,point:sen" -> [[point, RM], ...]. */
    private static function parseTiers(string $v): array
    {
        $o = [];
        foreach (explode(',', $v) as $p) {
            $q = explode(':', $p);
            if (count($q) === 2 && ctype_digit($q[0]) && ctype_digit($q[1]) && (int) $q[0] > 0) $o[] = [(int) $q[0], (int) $q[1] / 100.0];
        }
        return $o;
    }

    /** Baca tingkat tambahan (tingkat 2 hingga 5) daripada borang: [csv, ralat]. @param array<string,string> $in */
    private static function formTiers(array $in, string $tk, string $rk): array
    {
        $o = [];
        for ($i = 2; $i <= 5; $i++) {
            $t = trim((string) ($in[$tk . $i] ?? '')); $a = trim(str_replace(',', '', (string) ($in[$rk . $i] ?? '')));
            if ($t === '' && $a === '') continue;
            if ($t === '') $t = '0';
            if ($a === '') $a = '0';
            if (preg_match('/^\d{1,4}$/D', $t) !== 1 || preg_match('/^\d{1,5}(\.\d{1,2})?$/D', $a) !== 1) return ['', false];
            if ((int) $t > 0 && (float) $a > 0) $o[] = (int) $t . ':' . (int) round((float) $a * 100);
        }
        return [implode(',', $o), true];
    }

    /** Sasaran lalai semua staf (tingkat 1 + tingkat tambahan). @param array<string,string> $in */
    public static function saveImbuhan(PDO $db, array $actor, array $in): array
    {
        if (!self::owner($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        $t = trim((string) ($in['t_all'] ?? '')); $a = trim(str_replace(',', '', (string) ($in['rm_all'] ?? '')));
        if ($t === '') $t = '0';
        if ($a === '') $a = '0';
        [$x, $okx] = self::formTiers($in, 't_all', 'rm_all');
        if (!$okx || preg_match('/^\d{1,4}$/D', $t) !== 1 || preg_match('/^\d{1,5}(\.\d{1,2})?$/D', $a) !== 1) return ['ok' => false, 'error' => 'Sasaran point (nombor bulat) dan imbuhan (RM) tidak sah.'];
        self::put($db, 'imb:all:t', (string) (int) $t); self::put($db, 'imb:all:rm', (string) (int) round((float) $a * 100)); self::put($db, 'imb:all:x', $x);
        FmAttPro::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'payrun', 'imbuhan', null, null, null, ['t' => (int) $t, 'rm' => (float) $a, 'x' => $x]);
        return ['ok' => true, 'error' => ''];
    }

    /** Senarai tingkat sah (point menaik): tingkat 1 + tambahan. @param array<string,mixed> $r @return list<array{0:int,1:float}> */
    public static function tiers(array $r): array
    {
        $o = [];
        if ((int) ($r['t'] ?? 0) > 0 && (float) ($r['rm'] ?? 0) > 0) $o[] = [(int) $r['t'], (float) $r['rm']];
        foreach (($r['x'] ?? []) as $x) if ((int) $x[0] > 0 && (float) $x[1] > 0) $o[] = [(int) $x[0], (float) $x[1]];
        usort($o, static fn (array $p, array $q): int => $p[0] <=> $q[0]);
        return $o;
    }

    /** @param array<int|string,array<string,mixed>> $days data harian Point staf. @param array<string,mixed> $rules @return array{pts:int,target:int,rm:float,hit:bool,own:bool} */
    public static function imbuhan(array $days, array $rules, int $uid = 0): array
    {
        $pts = 0;
        foreach ($days as $d) $pts += (int) ($d['pts'] ?? 0);
        $own = $uid > 0 && isset($rules['u'][$uid]);
        $r = $own ? $rules['u'][$uid] : ($rules['all'] ?? ['t' => 0, 'rm' => 0.0, 'x' => []]);
        // tingkat bertingkat: dapat imbuhan bagi tingkat tertinggi yang dicapai sahaja (tidak dijumlahkan)
        $tiers = self::tiers($r); $got = null; $next = null;
        foreach ($tiers as $t) { if ($pts >= $t[0]) $got = $t; elseif ($next === null) $next = $t; }
        $shown = $next ?? $got;
        return ['pts' => $pts, 'target' => $shown !== null ? $shown[0] : 0, 'rm' => $got !== null ? $got[1] : 0.0, 'hit' => $got !== null, 'own' => $own, 'tier' => $got !== null ? $got[0] : 0];
    }

    /** Salin sasaran imbuhan khas daripada staf lain (V2.312, butang "Salin dari staf lain" dalam profil staf). */
    public static function copyImbuhanStaff(PDO $db, array $actor, int $uid, int $src): array
    {
        if (!self::owner($actor) || FmAttPro::isSelfHr($actor, $uid)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if ($src === $uid || FmAttPro::staff($db, 0, $uid) === []) return ['ok' => false, 'error' => 'Staf tidak sah.'];
        $r = self::imbuhanRules($db)['u'][$src] ?? null;
        if ($r === null) return ['ok' => false, 'error' => 'Staf itu belum ada sasaran sendiri.'];
        self::put($db, 'imb:u:' . $uid . ':t', (string) (int) $r['t']); self::put($db, 'imb:u:' . $uid . ':rm', (string) (int) round((float) $r['rm'] * 100));
        self::put($db, 'imb:u:' . $uid . ':x', implode(',', array_map(static fn (array $x): string => (int) $x[0] . ':' . (int) round((float) $x[1] * 100), $r['x'] ?? [])));
        FmAttPro::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'payrun', 'imbuhan_salin', $uid, null, null, ['src' => $src]);
        return ['ok' => true, 'error' => ''];
    }

    /** Sasaran point dan imbuhan khas bagi seorang staf. Kosong kedua-duanya = ikut Tahap. */
    public static function saveImbuhanStaff(PDO $db, array $actor, int $uid, string $target, string $amount, array $in = []): array
    {
        if (!self::owner($actor) || FmAttPro::isSelfHr($actor, $uid)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (FmAttPro::staff($db, 0, $uid) === []) return ['ok' => false, 'error' => 'Staf tidak dijumpai.'];
        $t = trim($target); $a = trim(str_replace(',', '', $amount));
        $names = ['imb:u:' . $uid . ':t', 'imb:u:' . $uid . ':rm'];
        [$x, $okx] = self::formTiers($in, 'imb_t', 'imb_rm');
        if (!$okx) return ['ok' => false, 'error' => 'Sasaran point (nombor bulat) dan imbuhan (RM) tidak sah.'];
        if ($t === '' && $a === '' && $x === '') {
            $db->prepare('DELETE FROM fm_v2_settings WHERE name IN (?, ?, ?)')->execute([$names[0], $names[1], 'imb:u:' . $uid . ':x']);
            return ['ok' => true, 'error' => ''];
        }
        if ($t === '') $t = '0';
        if ($a === '') $a = '0';
        if (preg_match('/^\d{1,4}$/D', $t) !== 1 || preg_match('/^\d{1,5}(\.\d{1,2})?$/D', $a) !== 1) return ['ok' => false, 'error' => 'Sasaran point (nombor bulat) dan imbuhan (RM) tidak sah.'];
        self::put($db, $names[0], (string) (int) $t); self::put($db, $names[1], (string) (int) round((float) $a * 100)); self::put($db, 'imb:u:' . $uid . ':x', $x);
        FmAttPro::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'payrun', 'imbuhan_staf', $uid, null, null, ['t' => (int) $t, 'rm' => (float) $a, 'x' => $x]);
        return ['ok' => true, 'error' => ''];
    }

    /** Tukar gaji pokok bulanan terus dari Senarai gaji (disimpan ke kadar Kehadiran dan profil staf). */
    public static function saveBase(PDO $db, array $actor, int $uid, string $month, string $rate): array
    {
        if (!self::owner($actor) || FmAttPro::isSelfHr($actor, $uid)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (FmAttPro::staff($db, 0, $uid) === []) return ['ok' => false, 'error' => 'Staf tidak dijumpai.'];
        if (isset(self::snaps($db, $month)[$uid])) return ['ok' => false, 'error' => 'Gaji staf ini sudah disahkan. Buka semula dahulu.'];
        $cur = FmAttPay::profiles($db)[$uid] ?? FmAttPay::defaults();
        $rm = static fn (mixed $sen): string => number_format((int) $sen / 100, 2, '.', '');
        if (($cur['pay_type'] ?? 'monthly') !== 'monthly' && (int) ($cur['rate_sen'] ?? 0) > 0) return ['ok' => false, 'error' => 'Jenis gaji staf ini bukan bulanan. Ubah di tab Gaji > Kadar.'];
        $rate = trim(str_replace(',', '', $rate));
        if (preg_match('/^\d{3,6}(\.\d{1,2})?$/D', $rate) !== 1 || (float) $rate <= 0) return ['ok' => false, 'error' => 'Gaji pokok tidak sah.'];
        if ((int) round((float) $rate * 100) === (int) ($cur['rate_sen'] ?? 0)) return ['ok' => true, 'error' => ''];
        return FmAttPay::save($db, $actor, $uid, ['pay_type' => 'monthly', 'rate' => $rate, 'ot_rate' => $rm($cur['ot_rate_sen'] ?? 0), 'late_mode' => (string) ($cur['late_mode'] ?? 'none'), 'late_rate' => $rm($cur['late_rate_sen'] ?? 0),
            'monthly_workdays' => (string) max(1, (int) ($cur['monthly_workdays'] ?? 26)), 'allowance' => $rm($cur['allowance_sen'] ?? 0), 'pay_day' => (string) (int) ($cur['pay_day'] ?? 4), 'commission_type' => (string) ($cur['commission_type'] ?? 'none'), 'commission_rate' => $rm($cur['commission_rate_sen'] ?? 0)]);
    }

    public static function saveComm(PDO $db, array $actor, int $uid, string $month, string $amount): array
    {
        if (!self::owner($actor) || FmAttPro::isSelfHr($actor, $uid)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D', $month) !== 1 || FmAttPro::staff($db, 0, $uid) === []) return ['ok' => false, 'error' => 'Staf atau bulan tidak sah.'];
        $gs = self::snaps($db, $month)[$uid] ?? null;
        if (($gs !== null && empty($gs['sp'])) || isset(self::komSnaps($db, $month)[$uid])) return ['ok' => false, 'error' => 'Komisen staf ini sudah disahkan. Buka semula dahulu.'];
        $amount = trim(str_replace(',', '', $amount)); $name = 'paycomm:' . $month . ':' . $uid;
        $old = self::overrides($db, $month)[$uid] ?? null;
        if ($amount === '') { $db->prepare('DELETE FROM fm_v2_settings WHERE name = ?')->execute([$name]); $new = null; }
        else {
            if (preg_match('/^\d{1,6}(\.\d{1,2})?$/D', $amount) !== 1) return ['ok' => false, 'error' => 'Komisen: RM sahaja, maksimum 2 perpuluhan.'];
            $new = (int) round((float) $amount * 100); self::put($db, $name, (string) $new);
        }
        FmAttPro::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'payrun', 'comm', $uid, null, ['month' => $month, 'sen' => $old], ['month' => $month, 'sen' => $new]);
        return ['ok' => true, 'error' => ''];
    }

    /** Sahkan (kunci) gaji. $only = [] untuk semua baris dalam $rows. @return array{ok:bool,error:string,n:int,skip:int} */
    public static function confirm(PDO $db, array $actor, string $month, array $rows, array $only = []): array
    {
        if (!self::owner($actor)) return ['ok' => false, 'error' => 'Akses ditolak.', 'n' => 0, 'skip' => 0];
        if (preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D', $month) !== 1 || $month > date('Y-m')) return ['ok' => false, 'error' => 'Bulan tidak sah.', 'n' => 0, 'skip' => 0];
        $n = 0; $skip = 0;
        foreach ($rows as $r) {
            if ($only && !in_array($r['uid'], $only, true)) continue;
            if ($r['snap'] !== null) continue;
            if (FmAttPro::isSelfHr($actor, (int) $r['uid'])) { $skip++; continue; }
            if (!$r['c']['hasPay'] || $r['c']['openDays'] > 0 || $r['bad'] || $r['otNoRate']) { $skip++; continue; }
            $sen = static fn (float $v): int => (int) round($v * 100);
            $j = ['b' => $sen($r['base']), 'o' => 0, 'a' => 0, 'c' => 0, 'l' => $sen($r['late']), 'd' => $sen($r['ded']), 'v' => $sen($r['adv']), 'e' => $sen($r['epf']), 's' => $sen($r['socso']), 'i' => $sen($r['eis']), 'n' => $sen($r['net'] - $r['comm'] - $r['ot'] - $r['allow']), 'sp' => 1, 'u' => (int) ($actor['id'] ?? 0), 't' => date('Y-m-d H:i'),
                'dy' => (int) $r['c']['presentDays'] + (int) $r['c']['paidLeave'], 'ph' => (int) $r['c']['phDays'], 'hp' => $sen($r['c']['holidayPay']), 'ab' => (int) $r['c']['absent'] + (int) $r['c']['unpaidLeave'], 'sm' => (int) $r['c']['shortMin'],
                'va' => $sen(array_sum(array_map(static fn (array $a): float => $a['kind'] === 'loan' ? 0.0 : (float) $a['amt'], $r['c']['adv']))), 'vl' => $sen(array_sum(array_map(static fn (array $a): float => $a['kind'] === 'loan' ? (float) $a['amt'] : 0.0, $r['c']['adv'])))];
            $pc = [];
            foreach (($r['c']['paidCat'] ?? []) as $cat => $nn) if (isset(FmAttPro::LEAVE_CODE[$cat])) $pc[] = FmAttPro::LEAVE_CODE[$cat] . (int) $nn;
            if ($pc && strlen(json_encode($j + ['pc' => implode(',', $pc)], JSON_THROW_ON_ERROR)) <= 250) $j['pc'] = implode(',', $pc); // senarai cuti berbayar untuk slip; tidak mengubah jumlah
            self::put($db, 'payrun:' . $month . ':' . $r['uid'], json_encode($j, JSON_THROW_ON_ERROR));
            FmAttPro::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'payrun', 'confirm', (int) $r['uid'], null, null, ['month' => $month] + $j);
            $n++;
        }
        return ['ok' => true, 'error' => '', 'n' => $n, 'skip' => $skip];
    }

    public static function reopen(PDO $db, array $actor, int $uid, string $month): array
    {
        if (!self::owner($actor) || FmAttPro::isSelfHr($actor, $uid)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D', $month) !== 1) return ['ok' => false, 'error' => 'Bulan tidak sah.'];
        $old = self::snaps($db, $month)[$uid] ?? null;
        $db->prepare('DELETE FROM fm_v2_settings WHERE name = ?')->execute(['payrun:' . $month . ':' . $uid]);
        FmAttPro::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'payrun', 'reopen', $uid, null, $old === null ? null : ['month' => $month] + $old, null);
        return ['ok' => true, 'error' => ''];
    }

    /** Sahkan komisen (Slip 2) berasingan daripada gaji. Hanya bagi bulan yang gajinya sudah disahkan dengan slip berasingan. @return array{ok:bool,error:string,n:int,skip:int} */
    public static function confirmKom(PDO $db, array $actor, string $month, array $rows, array $only = []): array
    {
        if (!self::owner($actor)) return ['ok' => false, 'error' => 'Akses ditolak.', 'n' => 0, 'skip' => 0];
        if (preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D', $month) !== 1 || $month > date('Y-m')) return ['ok' => false, 'error' => 'Bulan tidak sah.', 'n' => 0, 'skip' => 0];
        $n = 0; $skip = 0;
        foreach ($rows as $r) {
            if ($only && !in_array($r['uid'], $only, true)) continue;
            if ($r['ksnap'] !== null || empty($r['split'])) continue;
            if (FmAttPro::isSelfHr($actor, (int) $r['uid'])) { $skip++; continue; }
            if ($r['comm'] + $r['ot'] + $r['allow'] <= 0.004) { $skip++; continue; }
            $j = ['c' => (int) round($r['comm'] * 100), 'o' => (int) round($r['ot'] * 100), 'a' => (int) round($r['allow'] * 100), 'u' => (int) ($actor['id'] ?? 0), 't' => date('Y-m-d H:i')];
            self::put($db, 'paykom:' . $month . ':' . $r['uid'], json_encode($j, JSON_THROW_ON_ERROR));
            FmAttPro::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'payrun', 'confirm_kom', (int) $r['uid'], null, null, ['month' => $month] + $j);
            $n++;
        }
        return ['ok' => true, 'error' => '', 'n' => $n, 'skip' => $skip];
    }

    public static function reopenKom(PDO $db, array $actor, int $uid, string $month): array
    {
        if (!self::owner($actor) || FmAttPro::isSelfHr($actor, $uid)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D', $month) !== 1) return ['ok' => false, 'error' => 'Bulan tidak sah.'];
        $old = self::komSnaps($db, $month)[$uid] ?? null;
        $db->prepare('DELETE FROM fm_v2_settings WHERE name = ?')->execute(['paykom:' . $month . ':' . $uid]);
        FmAttPro::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'payrun', 'reopen_kom', $uid, null, $old === null ? null : ['month' => $month] + $old, null);
        return ['ok' => true, 'error' => ''];
    }
}

/**
 * V2.350 Borang EA (C.P.8A) staf. Tiada jadual baharu: fm_v2_settings ('ea:emp' butiran majikan, 'ea:YYYY:uid' data setiap staf).
 * Angka Bahagian B dan E diambil daripada slip yang sudah Sah (payrun / paykom), atau ditaip manual (cth. 2026 daripada sistem lama).
 * Owner dan Management boleh sediakan dan terbitkan; Management tidak boleh mengubah EA sendiri. Staf hanya nampak EA sendiri yang sudah diterbitkan.
 */
final class FmEa
{
    public const FIRST_YEAR = 2026;

    private static function hr(array $a): bool { return FmAttPro::isHr($a); }

    private static function put(PDO $db, string $name, string $value): void
    {
        $u = $db->prepare('UPDATE fm_v2_settings SET value = ? WHERE name = ?'); $u->execute([$value, $name]);
        if ($u->rowCount() === 0) {
            $q = $db->prepare('SELECT COUNT(*) FROM fm_v2_settings WHERE name = ?'); $q->execute([$name]);
            if ((int) $q->fetchColumn() === 0) $db->prepare('INSERT INTO fm_v2_settings (name, value) VALUES (?, ?)')->execute([$name, $value]);
        }
    }

    /** @return list<int> */
    public static function years(): array
    {
        $o = [];
        for ($y = self::FIRST_YEAR; $y <= max(2027, (int) date('Y')); $y++) $o[] = $y;
        return $o;
    }

    public static function validYear(mixed $y): int
    {
        $y = is_string($y) && preg_match('/^20\d\d$/D', $y) === 1 ? (int) $y : 0;
        return in_array($y, self::years(), true) ? $y : max(self::FIRST_YEAR, min((int) date('Y') - 1, max(self::years())));
    }

    /** @return array{name:string,eno:string,lhdn:string,off:string,ttl:string} */
    public static function emp(PDO $db): array
    {
        $o = ['name' => 'FIX MOBILE SALE & SERVICE', 'eno' => '', 'lhdn' => '', 'off' => '', 'ttl' => ''];
        try { $q = $db->prepare("SELECT value FROM fm_v2_settings WHERE name = 'ea:emp'"); $q->execute(); $v = $q->fetchColumn(); } catch (PDOException) { return $o; }
        $j = is_string($v) ? json_decode($v, true) : null;
        if (is_array($j)) foreach ($o as $k => $d) if (is_string($j[$k] ?? null)) $o[$k] = $j[$k];
        return $o;
    }

    /** @return array{ok:bool,error:string} */
    public static function saveEmp(PDO $db, array $actor, array $in): array
    {
        if (!self::hr($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        $lim = ['name' => 60, 'eno' => 15, 'lhdn' => 25, 'off' => 40, 'ttl' => 25]; $new = [];
        foreach ($lim as $k => $n) {
            $v = trim(preg_replace('/\s+/u', ' ', mb_scrub((string) ($in[$k] ?? ''))) ?? '');
            if (mb_strlen($v) > $n) return ['ok' => false, 'error' => 'Butiran majikan terlalu panjang (maksimum ' . $n . ' aksara).'];
            if (preg_match('/[\x00-\x1f<>"\\\\]/u', $v) === 1) return ['ok' => false, 'error' => 'Butiran majikan mengandungi aksara yang tidak dibenarkan.'];
            $new[$k] = $v;
        }
        if ($new['name'] === '') return ['ok' => false, 'error' => 'Nama syarikat diperlukan.'];
        if ($new['eno'] !== '' && preg_match('/^[A-Za-z0-9 \-]{1,15}$/D', $new['eno']) !== 1) return ['ok' => false, 'error' => 'No. E majikan tidak sah.'];
        $json = json_encode($new, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (strlen($json) > 250) return ['ok' => false, 'error' => 'Butiran majikan terlalu panjang.'];
        $old = self::emp($db); self::put($db, 'ea:emp', $json);
        FmAttPro::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'ea', 'emp', null, null, $old, $new);
        return ['ok' => true, 'error' => ''];
    }

    /** Rekod EA setiap staf bagi tahun: uid => data. @return array<int,array<string,mixed>> */
    public static function records(PDO $db, int $year): array
    {
        $o = [];
        try {
            $q = $db->prepare('SELECT name, value FROM fm_v2_settings WHERE name LIKE ?'); $q->execute(['ea:' . $year . ':%']);
            foreach ($q->fetchAll() as $r) { $j = json_decode((string) $r['value'], true); if (is_array($j)) $o[(int) substr((string) $r['name'], 8)] = $j; }
        } catch (PDOException) { /* tiada tetapan */ }
        return $o;
    }

    /** Angka yang dibekukan semasa diterbitkan: uid => {g,k,a,e,s,n} (sen). @return array<int,array<string,int>> */
    public static function frozen(PDO $db, int $year): array
    {
        $o = [];
        try {
            $q = $db->prepare('SELECT name, value FROM fm_v2_settings WHERE name LIKE ?'); $q->execute(['eaf:' . $year . ':%']);
            foreach ($q->fetchAll() as $r) { $j = json_decode((string) $r['value'], true); if (is_array($j)) $o[(int) substr((string) $r['name'], 9)] = array_map('intval', $j); }
        } catch (PDOException) { /* tiada tetapan */ }
        return $o;
    }

    /** Jumlah gaji Sah sebulan-sebulan bagi satu tahun: uid => angka (sen). @return array<int,array{n:int,g:int,k:int,a:int,e:int,s:int}> */
    public static function auto(PDO $db, int $year): array
    {
        $o = []; $last = $year < (int) date('Y') ? 12 : ($year > (int) date('Y') ? 0 : (int) date('n'));
        for ($m = 1; $m <= $last; $m++) {
            $ym = sprintf('%04d-%02d', $year, $m); $ks = FmPayRun::komSnaps($db, $ym);
            foreach (FmPayRun::snaps($db, $ym) as $uid => $s) {
                $x = $o[$uid] ?? ['n' => 0, 'g' => 0, 'k' => 0, 'a' => 0, 'e' => 0, 's' => 0];
                $k = !empty($s['sp']) ? ($ks[$uid] ?? []) : [];
                $x['n']++;
                $x['g'] += (int) ($s['b'] ?? 0) + (int) ($s['o'] ?? 0) + (int) ($k['o'] ?? 0);
                $x['k'] += (int) ($s['c'] ?? 0) + (int) ($k['c'] ?? 0);
                $x['a'] += (int) ($s['a'] ?? 0) + (int) ($k['a'] ?? 0);
                $x['e'] += (int) ($s['e'] ?? 0);
                $x['s'] += (int) ($s['s'] ?? 0) + (int) ($s['i'] ?? 0);
                $o[$uid] = $x;
            }
        }
        return $o;
    }

    /** @return array{tn:string,ic:string,epfno:string,socno:string,pos:string} */
    private static function profile(PDO $db, int $uid): array
    {
        $o = ['tn' => '', 'epfno' => '', 'socno' => '', 'pos' => ''];
        try { $q = $db->prepare('SELECT tax_no FROM fm_v2_staff_profiles WHERE user_id = ?'); $q->execute([$uid]); $o['tn'] = (string) ($q->fetchColumn() ?: ''); } catch (PDOException) { /* tiada lajur */ }
        try {
            $q = $db->prepare('SELECT epf_no, socso_no, position FROM fm_v2_staff_profiles WHERE user_id = ?'); $q->execute([$uid]); $r = $q->fetch();
            if ($r) { $o['epfno'] = (string) ($r['epf_no'] ?? ''); $o['socno'] = (string) ($r['socso_no'] ?? ''); $o['pos'] = (string) ($r['position'] ?? ''); }
        } catch (PDOException) { /* tiada profil */ }
        try { $q = $db->prepare('SELECT p.name FROM fm_v2_positions p JOIN fm_v2_staff_profiles s ON s.position = p.code WHERE s.user_id = ?'); $q->execute([$uid]); $n = $q->fetchColumn(); if (is_string($n) && $n !== '') $o['pos'] = $n; } catch (PDOException) { /* tiada jawatan */ }
        $o['ic'] = FmPayRun::identity($db, $uid)['ic'];
        return $o;
    }

    /**
     * Angka lengkap satu staf. @param array<string,mixed>|null $rec @param array<string,int>|null $au
     * @return array<string,mixed>
     */
    public static function figures(PDO $db, int $year, int $uid, ?array $rec, ?array $au, bool $withProfile = true, ?array $fz = null): array
    {
        $rec ??= []; $frozenManual = null;
        if ($fz !== null && !empty($rec['p'])) { $frozenManual = (int) ($fz['mm'] ?? 0) === 1; $au = ['n' => (int) ($fz['n'] ?? 0), 'g' => (int) ($fz['g'] ?? 0), 'k' => (int) ($fz['k'] ?? 0), 'a' => (int) ($fz['a'] ?? 0), 'e' => (int) ($fz['e'] ?? 0), 's' => (int) ($fz['s'] ?? 0)]; $rec['m'] = 0; }
        $manual = isset($rec['m']) ? (int) $rec['m'] === 1 : $year <= 2026;
        $au ??= ['n' => 0, 'g' => 0, 'k' => 0, 'a' => 0, 'e' => 0, 's' => 0];
        $p = $withProfile ? self::profile($db, $uid) : ['tn' => '', 'ic' => '', 'epfno' => '', 'socno' => '', 'pos' => ''];
        $g = $manual ? (int) ($rec['a'] ?? 0) : $au['g']; $k = $manual ? (int) ($rec['c'] ?? 0) : $au['k']; $a = $manual ? (int) ($rec['o'] ?? 0) : $au['a'];
        return ['manual' => $frozenManual ?? $manual, 'months' => $au['n'], 'g' => $g, 'k' => $k, 'a' => $a, 'gross' => $g + $k + $a,
            'epf' => $manual ? (int) ($rec['e'] ?? 0) : $au['e'], 'soc' => $manual ? (int) ($rec['s'] ?? 0) : $au['s'],
            'pcb' => (int) ($rec['pcb'] ?? 0), 'cp38' => (int) ($rec['cp38'] ?? 0), 'zk' => (int) ($rec['zk'] ?? 0), 'ex' => (int) ($rec['ex'] ?? 0), 'kids' => (int) ($rec['k'] ?? 0),
            'tin' => trim((string) ($rec['tn'] ?? '')) !== '' ? trim((string) $rec['tn']) : trim($p['tn']), 'ic' => $p['ic'], 'epfno' => $p['epfno'], 'socno' => $p['socno'], 'pos' => $p['pos'],
            'pub' => is_string($rec['p'] ?? null) ? $rec['p'] : ''];
    }

    /** @return string '' jika lengkap, lain-lain sebab. */
    public static function problem(array $f, array $emp, int $year): string
    {
        if ($emp['eno'] === '') return 'No. E majikan belum diisi';
        if ($f['tin'] === '') return 'Tiada No. TIN';
        if ($f['gross'] <= 0) return 'Tiada pendapatan';
        if (!$f['manual'] && $f['months'] < 12) return 'Hanya ' . $f['months'] . ' / 12 bulan Sah';
        return '';
    }

    /** @return list<array<string,mixed>> */
    public static function rows(PDO $db, int $year, int $branch, string $q): array
    {
        $au = self::auto($db, $year); $rc = self::records($db, $year); $fz = self::frozen($db, $year); $emp = self::emp($db); $o = [];
        foreach (FmAttPro::staff($db, $branch) as $s) {
            if (!FmAttPro::nameMatch($s, $q)) continue;
            $id = (int) $s['id']; $f = self::figures($db, $year, $id, $rc[$id] ?? null, $au[$id] ?? null, true, $fz[$id] ?? null);
            $o[] = ['s' => $s, 'f' => $f, 'problem' => self::problem($f, $emp, $year), 'has' => isset($rc[$id])];
        }
        return $o;
    }

    private static function sen(mixed $v, string $label): array
    {
        $v = trim(str_replace(',', '', (string) $v));
        if ($v === '') return [0, ''];
        if (preg_match('/^\d{1,7}(\.\d{1,2})?$/D', $v) !== 1) return [0, $label . ': RM sahaja, maksimum 2 perpuluhan.'];
        return [(int) round((float) $v * 100), ''];
    }

    private static function canEdit(array $actor, int $uid): bool { return self::hr($actor) && !FmAttPro::isSelfHr($actor, $uid); }

    /** @return array{ok:bool,error:string} */
    public static function save(PDO $db, array $actor, int $year, int $uid, array $in): array
    {
        if (!self::canEdit($actor, $uid)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (!in_array($year, self::years(), true) || FmAttPro::staff($db, 0, $uid) === []) return ['ok' => false, 'error' => 'Staf atau tahun tidak sah.'];
        $old = self::records($db, $year)[$uid] ?? [];
        if (!empty($old['p'])) return ['ok' => false, 'error' => 'EA ini sudah diterbitkan. Tarik balik dahulu untuk mengubah.'];
        $tn = strtoupper(trim((string) ($in['tn'] ?? '')));
        if ($tn !== '' && preg_match('/^[A-Z0-9 \-]{1,14}$/D', $tn) !== 1) return ['ok' => false, 'error' => 'No. TIN tidak sah (huruf, nombor, maksimum 14).'];
        $kids = trim((string) ($in['k'] ?? ''));
        if ($kids !== '' && (preg_match('/^\d{1,2}$/D', $kids) !== 1)) return ['ok' => false, 'error' => 'Bil. anak mesti nombor 0 hingga 99.'];
        $r = ['m' => ($in['m'] ?? '') === 'manual' ? 1 : 0, 'tn' => $tn, 'k' => (int) $kids];
        foreach (['pcb' => 'PCB', 'cp38' => 'CP38', 'zk' => 'Zakat', 'ex' => 'Elaun bebas cukai', 'a' => 'Gaji dan upah', 'c' => 'Komisen dan bonus', 'o' => 'Elaun lain', 'e' => 'KWSP', 's' => 'SOCSO dan EIS'] as $k => $label) {
            [$v, $err] = self::sen($in[$k] ?? '', $label);
            if ($err !== '') return ['ok' => false, 'error' => $err];
            if ($v > 0 || in_array($k, ['pcb', 'cp38', 'zk', 'ex'], true)) $r[$k] = $v;
            if ($r['m'] === 0 && in_array($k, ['a', 'c', 'o', 'e', 's'], true)) unset($r[$k]);
        }
        $json = json_encode($r, JSON_THROW_ON_ERROR);
        if (strlen($json) > 250) return ['ok' => false, 'error' => 'Data terlalu panjang.'];
        self::put($db, 'ea:' . $year . ':' . $uid, $json);
        FmAttPro::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'ea', 'save', $uid, null, $old ?: null, ['year' => $year] + $r);
        return ['ok' => true, 'error' => ''];
    }

    /** Terbitkan kepada staf. $only = [] bermaksud semua yang lengkap. @return array{ok:bool,error:string,n:int,skip:int} */
    public static function publish(PDO $db, array $actor, int $year, array $only = []): array
    {
        if (!self::hr($actor)) return ['ok' => false, 'error' => 'Akses ditolak.', 'n' => 0, 'skip' => 0];
        if (!in_array($year, self::years(), true) || $year >= (int) date('Y')) return ['ok' => false, 'error' => 'EA hanya boleh diterbitkan selepas tahun itu tamat.', 'n' => 0, 'skip' => 0];
        $emp = self::emp($db); $rc = self::records($db, $year); $au = self::auto($db, $year); $n = 0; $skip = 0;
        foreach (FmAttPro::staff($db) as $s) {
            $id = (int) $s['id'];
            if (($only && !in_array($id, $only, true)) || !self::canEdit($actor, $id)) continue;
            $rec = $rc[$id] ?? []; if (!empty($rec['p'])) continue;
            $f = self::figures($db, $year, $id, $rec, $au[$id] ?? null);
            if (self::problem($f, $emp, $year) !== '') { $skip++; continue; }
            $fzj = json_encode(['mm' => $f['manual'] ? 1 : 0, 'n' => $f['months'], 'g' => $f['g'], 'k' => $f['k'], 'a' => $f['a'], 'e' => $f['epf'], 's' => $f['soc']], JSON_THROW_ON_ERROR);
            $rec['p'] = date('Y-m-d'); $rec['u'] = (int) ($actor['id'] ?? 0);
            if (!isset($rec['m'])) $rec['m'] = $f['manual'] ? 1 : 0;
            if (!isset($rec['tn']) || $rec['tn'] === '') $rec['tn'] = $f['tin'];
            $json = json_encode($rec, JSON_THROW_ON_ERROR);
            if (strlen($json) > 250) { $skip++; continue; }
            self::put($db, 'eaf:' . $year . ':' . $id, $fzj); self::put($db, 'ea:' . $year . ':' . $id, $json);
            FmAttPro::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'ea', 'publish', $id, null, null, ['year' => $year] + $rec);
            $n++;
        }
        return ['ok' => true, 'error' => '', 'n' => $n, 'skip' => $skip];
    }

    /** @return array{ok:bool,error:string} */
    public static function withdraw(PDO $db, array $actor, int $year, int $uid): array
    {
        if (!self::canEdit($actor, $uid)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        $rec = self::records($db, $year)[$uid] ?? [];
        if (empty($rec['p'])) return ['ok' => true, 'error' => ''];
        unset($rec['p'], $rec['u']);
        $db->prepare('DELETE FROM fm_v2_settings WHERE name = ?')->execute(['eaf:' . $year . ':' . $uid]);
        self::put($db, 'ea:' . $year . ':' . $uid, json_encode($rec, JSON_THROW_ON_ERROR));
        FmAttPro::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'ea', 'withdraw', $uid, null, null, ['year' => $year]);
        return ['ok' => true, 'error' => ''];
    }

    /** EA yang sudah diterbitkan bagi satu staf: tahun => angka. @return array<int,array<string,mixed>> */
    public static function published(PDO $db, int $uid): array
    {
        $o = [];
        foreach (self::years() as $y) {
            $rc = self::records($db, $y)[$uid] ?? null;
            if ($rc === null || empty($rc['p'])) continue;
            $o[$y] = self::figures($db, $y, $uid, $rc, null, true, self::frozen($db, $y)[$uid] ?? null);
        }
        return $o;
    }
}
