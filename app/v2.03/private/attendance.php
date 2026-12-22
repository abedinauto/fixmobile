<?php
declare(strict_types=1);
// V2.190 Kehadiran Pro (klon modul kehadiran Abe Din Auto): syif, jadual, cuti umum, lewat/OT, tuntutan punch, audit.

final class FmAttPro
{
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
        return is_array($r) ? array_merge(self::defaults(), $r) : self::defaults();
    }

    public static function audit(PDO $db, ?int $actor, string $tbl, string $action, ?int $uid, ?string $day, ?array $old, ?array $new): void
    {
        $db->prepare('INSERT INTO fm_v2_att_audit (actor, tbl, action, user_id, day, old_row, new_row) VALUES (?,?,?,?,?,?,?)')
            ->execute([$actor, $tbl, $action, $uid, $day, $old === null ? null : json_encode($old, JSON_UNESCAPED_UNICODE), $new === null ? null : json_encode($new, JSON_UNESCAPED_UNICODE)]);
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

    private static function isOwner(array $a): bool { return ($a['role'] ?? '') === 'owner' && (int) ($a['active'] ?? 1) === 1; }

    /** @return array{ok:bool,error:string} */
    public static function saveSettings(PDO $db, array $actor, array $in): array
    {
        if (!self::isOwner($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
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
        if (!self::isOwner($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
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
        }
        self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'shift', $id > 0 ? 'update' : 'insert', null, null, null, ['name' => $name, 'start' => $s, 'end' => $e, 'break' => $brk]);
        return ['ok' => true, 'error' => ''];
    }

    public static function deleteShift(PDO $db, array $actor, int $id): bool
    {
        if (!self::isOwner($actor)) return false;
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
        $w = "u.role IN ('staff','admin') AND u.active = 1 AND COALESCE(pr.position, '') <> 'counter' AND COALESCE(pr.full_name, '') NOT LIKE 'Kaunter %'";
        $p = [];
        if ($branch > 0) { $w .= ' AND u.branch_id = ?'; $p[] = $branch; }
        if ($onlyUser > 0) { $w .= ' AND u.id = ?'; $p[] = $onlyUser; }
        $q = $db->prepare("SELECT u.id, u.username, u.branch_id, COALESCE(NULLIF(pr.full_name, ''), u.username) AS name, b.name AS branch_name FROM fm_v2_users u LEFT JOIN fm_v2_staff_profiles pr ON pr.user_id = u.id LEFT JOIN fm_v2_branches b ON b.id = u.branch_id WHERE {$w} ORDER BY name");
        $q->execute($p);
        return $q->fetchAll();
    }

    public static function staffSched(PDO $db): array
    {
        $o = [];
        foreach ($db->query('SELECT user_id, shift_id, work_days FROM fm_v2_att_staff')->fetchAll() as $r) $o[(int) $r['user_id']] = ['shift_id' => $r['shift_id'] === null ? null : (int) $r['shift_id'], 'work_days' => self::parseDays($r['work_days'])];
        return $o;
    }

    public static function saveStaffSched(PDO $db, array $actor, int $uid, int $shiftId, array $days): array
    {
        if (!self::isOwner($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (self::staff($db, 0, $uid) === []) return ['ok' => false, 'error' => 'Staf tidak dijumpai.'];
        if ($shiftId > 0 && !isset(self::shifts($db)[$shiftId])) return ['ok' => false, 'error' => 'Syif tidak dijumpai.'];
        $d = [];
        foreach ($days as $x) if (is_string($x) && preg_match('/^[0-6]$/D', $x) === 1) $d[(int) $x] = (int) $x;
        ksort($d);
        $old = self::staffSched($db)[$uid] ?? null;
        self::upsert($db, 'fm_v2_att_staff', ['user_id' => $uid], ['shift_id' => $shiftId > 0 ? $shiftId : null, 'work_days' => $d ? implode(',', $d) : null]);
        self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'staff_sched', 'update', $uid, null, $old, ['shift_id' => $shiftId ?: null, 'work_days' => array_values($d)]);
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
        if (!self::isOwner($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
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

    public static function saveHoliday(PDO $db, array $actor, string $day, string $name, string $kind): array
    {
        if (!self::isOwner($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        $name = mb_substr(trim($name), 0, 80);
        if (self::validDay($day) === null || $name === '' || preg_match('/[\x00-\x1F]/', $name) === 1) return ['ok' => false, 'error' => 'Tarikh dan nama cuti diperlukan.'];
        if (!in_array($kind, ['umum', 'syarikat'], true)) $kind = 'umum';
        self::upsert($db, 'fm_v2_att_holidays', ['day' => $day], ['name' => $name, 'kind' => $kind]);
        self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'holiday', 'upsert', null, $day, null, ['name' => $name, 'kind' => $kind]);
        return ['ok' => true, 'error' => ''];
    }

    public static function deleteHoliday(PDO $db, array $actor, string $day): bool
    {
        if (!self::isOwner($actor) || self::validDay($day) === null) return false;
        $q = $db->prepare('DELETE FROM fm_v2_att_holidays WHERE day = ?');
        $q->execute([$day]);
        if ($q->rowCount() > 0) self::audit($db, (int) ($actor['id'] ?? 0) ?: null, 'holiday', 'delete', null, $day, null, null);
        return $q->rowCount() > 0;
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
        if (!self::isOwner($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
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
    /** Muat semua data jadual untuk julat tarikh. */
    public static function context(PDO $db, string $from, string $toExcl): array
    {
        return ['settings' => self::settings($db), 'shifts' => self::shifts($db), 'astaff' => self::staffSched($db), 'roster' => self::roster($db, $from, $toExcl), 'holidays' => self::holidays($db, $from, $toExcl), 'flags' => self::flags($db, $from, $toExcl), 'leaves' => self::leaves($db, $from, $toExcl)];
    }

    private static function shiftObj(array $sh): array
    {
        return ['start' => self::minOf(substr((string) $sh['start_time'], 0, 5)), 'end' => self::minOf(substr((string) $sh['end_time'], 0, 5)), 'brk' => (int) $sh['break_min'], 'name' => (string) $sh['name'], 'color' => (string) $sh['color'], 'shiftId' => (int) $sh['id']];
    }

    /** @return array{start:int,end:int,brk:int,name:string,color:?string,shiftId:?int,type:string,normallyWork:bool,ph:?array,rostered:bool} */
    public static function schedFor(array $ctx, int $uid, string $k): array
    {
        $st = $ctx['settings'];
        $a = $ctx['astaff'][$uid] ?? [];
        $r = $ctx['roster'][$uid . '|' . $k] ?? null;
        $ph = $ctx['holidays'][$k] ?? null;
        $def = isset($a['shift_id']) && $a['shift_id'] !== null ? ($ctx['shifts'][$a['shift_id']] ?? null) : null;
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
                else { $otStatus = 'pending'; $otPaid = (int) $st['ot_require_approval'] === 1 ? 0 : $ot; }
            } elseif (($f['ot_status'] ?? null) === 'approved' && !empty($f['ot_min'])) { $otStatus = 'approved'; $otPaid = min((int) $f['ot_min'], (int) round($worked)); }
            $out[] = ['key' => $k, 'sched' => $sc, 'type' => $sc['type'], 'workday' => $sc['type'] === 'work', 'list' => $list, 'present' => $present, 'worked' => $worked, 'gross' => $gross,
                'rest' => $rest, 'restCount' => $restCount, 'autoBreak' => $autoBreak, 'restOver' => $restOver, 'late' => $lateExcused ? 0 : $late, 'lateRaw' => $late, 'lateExcused' => $lateExcused,
                'ot' => $ot, 'otPaid' => $otPaid, 'otStatus' => $otStatus, 'otKind' => $sc['type'] === 'work' ? 'normal' : $sc['type'], 'early' => $early, 'open' => $open !== null, 'onRest' => $restOpen !== null,
                'future' => $k > $today || ($k === $today && !$present && $nowMin < $sc['end']), 'regular' => max(0.0, $worked - $ot), 'leave' => $lv, 'flag' => $f, 'firstIn' => $firstIn, 'lastOut' => $lastOut];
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
        if (!self::isOwner($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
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
