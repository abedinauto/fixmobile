<?php
declare(strict_types=1);
require_once __DIR__ . '/repair.php';

function can_manage_staff(array $actor): bool {
    // V2.355: Management (admin) menguruskan staf dan gaji seperti owner. Akaun owner/Management dijaga dalam staff_manage() dan create().
    return in_array($actor['role'] ?? null, ['owner', 'admin'], true) && (int)($actor['active'] ?? 0) === 1;
}
/** V2.352: owner dan Management (HR) boleh lihat dan edit profil staf (termasuk gaji/bank). Akaun (peranan, kata laluan, padam, cipta) kekal owner sahaja: can_manage_staff. */
function can_hr_staff(array $actor): bool {
    return in_array($actor['role'] ?? null, ['owner', 'admin'], true) && (int)($actor['active'] ?? 0) === 1;
}
function staff_username(mixed $value): string {
    if (!is_string($value) || !preg_match('/^[a-zA-Z0-9_.-]{3,64}$/D', $value)) throw new InvalidArgumentException('ID pengguna mesti 3–64 aksara (huruf, nombor, titik, sengkang atau garis bawah).');
    return strtolower($value);
}
function testing_password_valid(mixed $value, string $role): bool {
    if (!in_array($role, FM_ROLES, true) || !is_string($value) || strlen($value)>72 || str_contains($value,"\0")) return false;
    $length = preg_match_all('/./us', $value);
    return $length !== false && $length >= ($role === 'staff' ? 8 : 12);
}
function staff_hash(mixed $value, mixed $confirm, string $role = 'staff'): string {
    if (!testing_password_valid($value, $role) || $value !== $confirm) throw new InvalidArgumentException('Kata laluan mesti sekurang-kurangnya ' . ($role === 'staff' ? 8 : 12) . ' aksara (maksimum 72 bait) dan pastikan pengesahan sepadan.');
    return password_hash($value, PASSWORD_DEFAULT);
}
/** Staf dan admin cawangan, dengan profil (jika ada). @param array{q?:string,branch?:int,position?:string} $f */
function staff_list(PDO $pdo, array $actor, array $f = []): array {
    if (!can_hr_staff($actor)) throw new DomainException('Akses ditolak.');
    $where = "u.role IN ('staff','admin')";
    $params = [];
    if (($f['q'] ?? '') !== '') {
        $like = '%' . addcslashes((string) $f['q'], '\\%_') . '%';
        $where .= ' AND (u.username LIKE ? OR p.full_name LIKE ? OR p.phone LIKE ?)';
        array_push($params, $like, $like, $like);
    }
    if ((int) ($f['branch'] ?? 0) > 0) { $where .= ' AND u.branch_id = ?'; $params[] = (int) $f['branch']; }
    if (($f['position'] ?? '') !== '') { $where .= ' AND p.position = ?'; $params[] = (string) $f['position']; }
    $st = (string) ($f['status'] ?? 'active');
    if ($st === 'active') $where .= ' AND u.active = 1'; elseif ($st === 'off') $where .= ' AND u.active = 0'; else $where .= ' AND u.active IN (0,1)'; // active = 2: akaun dipadam (lembut), disembunyi
    $q = $pdo->prepare("SELECT u.id, u.username, u.role, u.active, u.branch_id, b.name AS branch_name, p.full_name, p.position, p.phone, p.email
        FROM fm_v2_users u LEFT JOIN fm_v2_branches b ON b.id = u.branch_id LEFT JOIN fm_v2_staff_profiles p ON p.user_id = u.id
        WHERE {$where} ORDER BY COALESCE(p.full_name, u.username)");
    $q->execute($params);
    return $q->fetchAll();
}
function staff_branches(PDO $pdo): array {
    return $pdo->query('SELECT id, name FROM fm_v2_branches WHERE active = 1 ORDER BY name')->fetchAll();
}
function staff_branch(PDO $pdo, mixed $value): int {
    $id = is_string($value) && ctype_digit($value) ? (int)$value : 0;
    $q = $pdo->prepare('SELECT 1 FROM fm_v2_branches WHERE id = ? AND active = 1');
    $q->execute([$id]);
    if ($id <= 0 || !$q->fetchColumn()) throw new InvalidArgumentException('Pilih cawangan yang sah.');
    return $id;
}
function staff_manage(PDO $pdo, array $actor, array $input): void {
    if (!can_manage_staff($actor)) throw new DomainException('Akses ditolak.');
    $name = staff_username($input['username'] ?? null);
    $action = $input['action'] ?? null;
    if ($action === 'create') {
        $hash = staff_hash($input['password'] ?? null, $input['confirm'] ?? null);
        $branch = staff_branch($pdo, $input['branch_id'] ?? null);
        $q = $pdo->prepare("INSERT INTO fm_v2_users (username,password_hash,role,branch_id) VALUES (?,?,'staff',?)");
        $q->execute([$name,$hash,$branch]);
        return;
    }
    if (!in_array($action, ['reset', 'branch', 'disable', 'enable', 'delete', 'rename'], true)) throw new InvalidArgumentException('Tindakan tidak sah.');
    $r = $pdo->prepare("SELECT role FROM fm_v2_users WHERE username = ? AND role IN ('staff','admin')");
    $r->execute([$name]);
    $role = $r->fetchColumn();
    if (!is_string($role)) throw new InvalidArgumentException('Akaun staff tidak dijumpai.');
    if (($actor['role'] ?? null) !== 'owner' && $role !== 'staff') throw new DomainException('Akaun Management hanya boleh diurus oleh owner.');
    if ($action === 'rename') {
        // Tukar ID login: akaun kaunter (jawatan Kaunter atau profil "Kaunter <cawangan>"). Sesi lama ditamatkan.
        $new = staff_username($input['new_username'] ?? null);
        $c = $pdo->prepare("SELECT 1 FROM fm_v2_users u JOIN fm_v2_staff_profiles p ON p.user_id = u.id LEFT JOIN fm_v2_branches b ON b.id = u.branch_id WHERE u.username = ? AND u.role IN ('staff','admin') AND (p.position = 'counter' OR p.full_name = CONCAT('Kaunter ', b.name))");
        $c->execute([$name]);
        if (!$c->fetchColumn()) throw new InvalidArgumentException('Tukar ID login hanya untuk akaun kaunter cawangan.');
        if ($new === $name) throw new InvalidArgumentException('ID login baharu sama dengan yang sedia ada.');
        $d = $pdo->prepare('SELECT 1 FROM fm_v2_users WHERE username = ?');
        $d->execute([$new]);
        if ($d->fetchColumn()) throw new InvalidArgumentException('ID login sudah digunakan.');
        $q = $pdo->prepare("UPDATE fm_v2_users SET username = ?, session_version = session_version + 1 WHERE username = ? AND role IN ('staff','admin')");
        $q->execute([$new, $name]);
    } elseif ($action === 'reset') {
        $hash = staff_hash($input['password'] ?? null, $input['confirm'] ?? null, $role);
        $q = $pdo->prepare("UPDATE fm_v2_users SET password_hash = ?, session_version = session_version + 1 WHERE username = ? AND role IN ('staff','admin')");
        $q->execute([$hash,$name]);
    } elseif ($action === 'branch') {
        $branch = staff_branch($pdo, $input['branch_id'] ?? null);
        $q = $pdo->prepare("UPDATE fm_v2_users SET branch_id = ?, session_version = session_version + 1 WHERE username = ? AND role IN ('staff','admin') AND NOT (branch_id <=> ?)");
        $q->execute([$branch,$name,$branch]);
        if ($q->rowCount() === 0) return; // cawangan sama: tiada perubahan
    } else {
        // Padam lembut: active = 2 (tidak boleh login, hilang dari senarai; rekod tiket/advance/claim kekal). Akaun dipadam tidak boleh diaktifkan semula di sini.
        $q = $pdo->prepare("UPDATE fm_v2_users SET active = ?, session_version = session_version + 1 WHERE username = ? AND role IN ('staff','admin') AND active IN (0,1)");
        $q->execute([$action === 'delete' ? 2 : ($action === 'enable' ? 1 : 0),$name]);
    }
    if ($q->rowCount() !== 1) throw new InvalidArgumentException('Akaun staff tidak dijumpai.');
}

/**
 * V2.10 Profil staf (owner sahaja). No. IC dan no. akaun bank disimpan encrypted (FmSecret);
 * hanya 4 digit akhir disimpan biasa untuk paparan.
 */
final class FmStaffProfiles
{
    /** @var array<string,array{name:string,active:bool}>|null jawatan dari fm_v2_positions (cache setiap permintaan) */
    private ?array $pos = null;
    public const GENDERS = ['L' => 'Lelaki', 'P' => 'Perempuan'];
    public const MARITAL = ['single' => 'Bujang', 'married' => 'Berkahwin', 'other' => 'Lain-lain'];
    public const EMPLOYMENT = ['permanent' => 'Tetap', 'contract' => 'Kontrak', 'part_time' => 'Sambilan', 'intern' => 'Praktikal'];
    public const EDU = ['spm' => 'SPM', 'skm' => 'SKM / Sijil', 'diploma' => 'Diploma', 'degree' => 'Ijazah', 'other' => 'Lain-lain'];
    public const ROLES = ['staff' => 'Staf', 'admin' => 'Management'];
    public const STATES = ['Johor', 'Kedah', 'Kelantan', 'Melaka', 'Negeri Sembilan', 'Pahang', 'Perak', 'Perlis', 'Pulau Pinang', 'Sabah', 'Sarawak', 'Selangor', 'Terengganu', 'WP Kuala Lumpur', 'WP Labuan', 'WP Putrajaya'];
    /** Medan yang boleh disimpan bagi setiap tab profil. */
    public const TABS = [
        'personal' => ['full_name', 'ic', 'dob', 'gender', 'marital', 'nationality', 'birth_place', 'religion', 'race', 'children', 'dependants'],
        'employment' => ['position', 'employment_type', 'start_date', 'appointed_date'],
        'contact' => ['phone', 'email', 'address', 'mail_address', 'postcode', 'state', 'emergency_name', 'emergency_relation', 'emergency_phone'],
        'payroll' => ['bank_name', 'bank_acc', 'salary', 'allowance', 'attendance_allowance', 'commission', 'epf_no', 'socso_no', 'tax_no', 'eis_no'],
        'education' => ['edu_level', 'edu_institution', 'edu_field', 'edu_year'],
    ];

    public function __construct(private PDO $db) {}

    /** Jawatan tambahan (selain jawatan utama) disimpan dalam fm_v2_settings 'xpos:<user_id>' = kod dipisah koma (tiada SQL baharu). @return array<int,list<string>> */
    public static function extraPositions(PDO $db): array
    {
        $o = [];
        try {
            foreach ($db->query("SELECT name, value FROM fm_v2_settings WHERE name LIKE 'xpos:%'")->fetchAll() as $r) {
                $codes = array_values(array_filter(explode(',', (string) $r['value']), static fn ($c) => $c !== ''));
                if ($codes) $o[(int) substr((string) $r['name'], 5)] = $codes;
            }
        } catch (\Throwable $e) {
            // jadual tetapan belum ada: tiada jawatan tambahan
        }
        return $o;
    }

    /** Kunci caruman yang boleh ditetapkan sendiri oleh owner (sen) di kad Caruman bulanan. */
    public const STAT_KEYS = ['epfEe', 'epfEr', 'socEe', 'socEr', 'eisEe', 'eisEr', 'lindung'];

    /** Jumlah caruman yang ditetapkan sendiri per staf (menggantikan angka auto): fm_v2_settings 'statamt:<id>' = JSON {kunci: sen}. @return array<int,array<string,int>> */
    public static function statAmt(PDO $db): array
    {
        $o = [];
        try {
            foreach ($db->query("SELECT name, value FROM fm_v2_settings WHERE name LIKE 'statamt:%'")->fetchAll() as $r) {
                $j = json_decode((string) $r['value'], true);
                if (!is_array($j)) continue;
                $l = [];
                foreach (self::STAT_KEYS as $k) if (isset($j[$k]) && is_int($j[$k]) && $j[$k] >= 0 && $j[$k] <= 9999999) $l[$k] = $j[$k];
                if ($l) $o[(int) substr((string) $r['name'], 8)] = $l;
            }
        } catch (\Throwable $e) {
            // tiada tetapan: semua auto
        }
        return $o;
    }

    /** Caruman berkanun yang dimatikan per staf (epf, socso, eis; lindung = opt-out Lindung 24 Jam): fm_v2_settings 'statoff:<id>'. @return array<int,list<string>> */
    public static function statOff(PDO $db): array
    {
        $o = [];
        try {
            foreach ($db->query("SELECT name, value FROM fm_v2_settings WHERE name LIKE 'statoff:%'")->fetchAll() as $r) {
                $l = array_values(array_intersect(['epf', 'socso', 'eis', 'lindung'], explode(',', (string) $r['value'])));
                if ($l) $o[(int) substr((string) $r['name'], 8)] = $l;
            }
        } catch (\Throwable $e) {
            // jadual tetapan belum ada: semua caruman hidup
        }
        return $o;
    }

    /** Umur (tahun) dari tarikh lahir; jika kosong, dari 6 digit awal No. IC (YYMMDD). */
    public static function age(?string $dob, ?string $ic, ?DateTimeImmutable $today = null): ?int
    {
        $today ??= new DateTimeImmutable('today');
        $d = null;
        if ($dob !== null && $dob !== '') {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $dob) ?: null;
        } elseif ($ic !== null && preg_match('/^(\d{2})(\d{2})(\d{2})/', $ic, $m)) {
            $yy = (int) $m[1];
            $year = $yy + ($yy > (int) $today->format('y') ? 1900 : 2000);
            if (checkdate((int) $m[2], (int) $m[3], $year)) $d = new DateTimeImmutable(sprintf('%04d-%s-%s', $year, $m[2], $m[3]));
        }
        if ($d === null || $d > $today) return null;
        return $d->diff($today)->y;
    }

    /** Senarai jawatan: kod => nama. @return array<string,string> */
    public function positions(bool $activeOnly = true): array
    {
        if ($this->pos === null) {
            $this->pos = [];
            foreach ($this->db->query('SELECT code, name, active FROM fm_v2_positions ORDER BY sort, name') as $r) {
                $this->pos[(string) $r['code']] = ['name' => (string) $r['name'], 'active' => (int) $r['active'] === 1];
            }
        }
        $out = [];
        foreach ($this->pos as $code => $p) {
            if (!$activeOnly || $p['active']) $out[$code] = $p['name'];
        }
        return $out;
    }

    /** @return list<array<string,mixed>> semua jawatan dengan bilangan staf */
    public function positionRows(array $actor): array
    {
        if (!can_manage_staff($actor)) throw new DomainException('Akses ditolak.');
        return $this->db->query('SELECT j.*, (SELECT COUNT(*) FROM fm_v2_staff_profiles p WHERE p.position = j.code) AS staff_count FROM fm_v2_positions j ORDER BY j.sort, j.name')->fetchAll();
    }

    /** Tambah (id 0) atau ubah jawatan: nama, susunan, aktif. @return array{ok:bool,error?:string} */
    public function savePosition(array $actor, int $id, string $name, string $sort, bool $active): array
    {
        if (!can_manage_staff($actor)) throw new DomainException('Akses ditolak.');
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 60) return ['ok' => false, 'error' => 'Nama jawatan diperlukan (maks 60 aksara).'];
        $sortN = trim($sort) === '' ? 100 : (ctype_digit(trim($sort)) && (int) $sort <= 9999 ? (int) $sort : -1);
        if ($sortN < 0) return ['ok' => false, 'error' => 'Susunan mesti nombor 0-9999.'];
        $q = $this->db->prepare('SELECT 1 FROM fm_v2_positions WHERE name = ? AND id <> ?');
        $q->execute([$name, $id]);
        if ($q->fetchColumn()) return ['ok' => false, 'error' => 'Jawatan "' . $name . '" sudah ada.'];
        if ($id > 0) {
            $q = $this->db->prepare('UPDATE fm_v2_positions SET name = ?, sort = ?, active = ? WHERE id = ?');
            $q->execute([$name, $sortN, $active ? 1 : 0, $id]);
            $q = $this->db->prepare('SELECT 1 FROM fm_v2_positions WHERE id = ?');
            $q->execute([$id]);
            if (!$q->fetchColumn()) return ['ok' => false, 'error' => 'Jawatan tidak dijumpai.'];
        } else {
            $this->db->beginTransaction();
            try {
                $this->db->prepare('INSERT INTO fm_v2_positions (code, name, sort, active) VALUES (?, ?, ?, 1)')->execute(['tmp-' . bin2hex(random_bytes(8)), $name, $sortN]);
                $new = (int) $this->db->lastInsertId();
                $this->db->prepare('UPDATE fm_v2_positions SET code = ? WHERE id = ?')->execute(['pos' . $new, $new]);
                $this->db->commit();
            } catch (Throwable $e) {
                $this->db->rollBack();
                throw $e;
            }
        }
        $this->pos = null;
        return ['ok' => true];
    }

    /** Cipta akaun login dan profil serentak. @return array{ok:true,username:string}|array{ok:false,errors:array<string,string>} */
    public function create(array $actor, array $in): array
    {
        if (!can_manage_staff($actor)) throw new DomainException('Akses ditolak.');
        $errors = [];
        $role = (string) ($in['role'] ?? 'staff');
        if (!isset(self::ROLES[$role])) { $errors['role'] = 'Peranan tidak sah.'; $role = 'staff'; }
        if ($role !== 'staff' && ($actor['role'] ?? null) !== 'owner') { $errors['role'] = 'Hanya owner boleh mencipta akaun Management.'; $role = 'staff'; }
        $username = '';
        try { $username = staff_username($in['username'] ?? null); } catch (InvalidArgumentException $e) { $errors['username'] = $e->getMessage(); }
        $hash = '';
        try { $hash = staff_hash($in['password'] ?? null, $in['confirm'] ?? null, $role); } catch (InvalidArgumentException $e) { $errors['password'] = $e->getMessage(); }
        $branch = 0;
        try { $branch = staff_branch($this->db, $in['branch_id'] ?? null); } catch (InvalidArgumentException $e) { $errors['branch_id'] = $e->getMessage(); }
        $vals = $this->validate(['full_name', 'ic', 'phone', 'position', 'start_date'], $in, $errors);
        if (!$this->splitName($vals, $in, $errors) && ($vals['full_name'] ?? null) === null) $errors['full_name'] = 'Nama penuh diperlukan.';
        if ($username !== '' && !isset($errors['username'])) {
            $q = $this->db->prepare('SELECT 1 FROM fm_v2_users WHERE username = ?');
            $q->execute([$username]);
            if ($q->fetchColumn()) $errors['username'] = 'ID login sudah digunakan.';
        }
        if ($errors) return ['ok' => false, 'errors' => $errors];
        $this->db->beginTransaction();
        try {
            $this->db->prepare('INSERT INTO fm_v2_users (username, password_hash, role, branch_id) VALUES (?, ?, ?, ?)')->execute([$username, $hash, $role, $branch]);
            $id = (int) $this->db->lastInsertId();
            $this->db->prepare('INSERT INTO fm_v2_staff_profiles (user_id, full_name, updated_by) VALUES (?, ?, ?)')->execute([$id, $vals['full_name'], $actor['id']]);
            $this->write($id, $vals, (int) $actor['id']);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true, 'username' => $username];
    }

    /** Akaun kaunter cawangan (frontdesk kongsi): akaun login terikat satu cawangan + profil ringkas "Kaunter <cawangan>". @return array{ok:true,username:string}|array{ok:false,errors:array<string,string>} */
    public function createCounter(array $actor, array $in): array
    {
        if (!can_manage_staff($actor)) throw new DomainException('Akses ditolak.');
        $role = (string) ($in['role'] ?? 'staff');
        if (!in_array($role, ['staff', 'admin'], true)) return ['ok' => false, 'errors' => ['role' => 'Peranan tidak sah.']];
        if ($role !== 'staff' && ($actor['role'] ?? null) !== 'owner') return ['ok' => false, 'errors' => ['role' => 'Hanya owner boleh mencipta akaun Management.']];
        $name = '';
        try {
            $bid = staff_branch($this->db, $in['branch_id'] ?? null);
            $q = $this->db->prepare('SELECT name FROM fm_v2_branches WHERE id = ?');
            $q->execute([$bid]);
            $name = (string) $q->fetchColumn();
        } catch (InvalidArgumentException $e) { return ['ok' => false, 'errors' => ['branch_id' => $e->getMessage()]]; }
        return $this->create($actor, ['role' => $role, 'username' => $in['username'] ?? '', 'password' => $in['password'] ?? '', 'confirm' => $in['confirm'] ?? '',
            'branch_id' => (string) $bid, 'full_name' => mb_substr('Kaunter ' . $name, 0, 120), 'position' => '', 'ic' => '', 'phone' => '', 'start_date' => '']);
    }

    /** Akaun + profil (IC/akaun bank dinyahsulit untuk owner). @return array<string,mixed>|null */
    public function find(array $actor, string $username): ?array
    {
        if (!can_hr_staff($actor)) throw new DomainException('Akses ditolak.');
        $q = $this->db->prepare("SELECT u.id, u.username, u.role, u.active, u.branch_id, b.name AS branch_name, b.address AS branch_address, b.phone AS branch_phone, p.*,
                (SELECT COUNT(*) FROM fm_v2_repairs r WHERE r.assigned_to = u.id AND r.created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')) AS tickets_month,
                (SELECT COUNT(*) FROM fm_v2_repairs r WHERE r.assigned_to = u.id AND r.status NOT IN ('collected','cancelled')) AS tickets_active
            FROM fm_v2_users u LEFT JOIN fm_v2_branches b ON b.id = u.branch_id LEFT JOIN fm_v2_staff_profiles p ON p.user_id = u.id
            WHERE u.username = ? AND u.role IN ('staff','admin')");
        $q->execute([$username]);
        $r = $q->fetch();
        if (!$r) return null;
        $r['id'] = (int) $r['id'];
        $r['ic'] = $r['ic_enc'] !== null ? FmSecret::openFor((string) $r['ic_enc'], 'fm-staff-ic:' . $r['id']) : null;
        $r['bank_acc'] = $r['bank_acc_enc'] !== null ? FmSecret::openFor((string) $r['bank_acc_enc'], 'fm-staff-bank:' . $r['id']) : null;
        unset($r['ic_enc'], $r['bank_acc_enc']);
        $r['extra_positions'] = self::extraPositions($this->db)[$r['id']] ?? [];
        $r['stat_off'] = self::statOff($this->db)[$r['id']] ?? [];
        $r['stat_amt'] = self::statAmt($this->db)[$r['id']] ?? [];
        return $r;
    }

    /** Simpan satu tab profil. @return array{ok:bool,errors?:array<string,string>} */
    public function save(array $actor, string $username, string $tab, array $in): array
    {
        if (!can_hr_staff($actor)) throw new DomainException('Akses ditolak.');
        if (!isset(self::TABS[$tab])) return ['ok' => false, 'errors' => ['tab' => 'Tab tidak sah.']];
        $u = $this->find($actor, $username);
        if ($u === null) return ['ok' => false, 'errors' => ['user' => 'Staf tidak dijumpai.']];
        // Management tidak boleh ubah gaji/bank/caruman sendiri (hanya owner).
        if ($tab === 'payroll' && ($actor['role'] ?? null) !== 'owner' && (int) $u['id'] === (int) ($actor['id'] ?? 0)) return ['ok' => false, 'errors' => ['tab' => 'Gaji dan bank sendiri hanya boleh diubah oleh owner.']];
        $errors = [];
        if ($tab === 'employment' && isset($in['xp_present'])) {
            // Jawatan = senarai kotak semak. Jawatan utama kekal jika masih ditanda, jika tidak yang pertama ditanda.
            $ticked = array_values(array_filter(array_keys($this->positions()), fn ($c) => ($in['xp_' . $c] ?? '') === '1'));
            $cur = (string) ($u['position'] ?? '');
            if ($cur !== '' && ($in['xp_' . $cur] ?? '') === '1' && !in_array($cur, $ticked, true)) $ticked[] = $cur;
            if (!$ticked) $errors['position'] = 'Pilih sekurang-kurangnya satu jawatan.';
            else $in['position'] = in_array($cur, $ticked, true) ? $cur : $ticked[0];
        }
        $vals = $this->validate(self::TABS[$tab], $in, $errors);
        if ($tab === 'personal') {
            if ($this->splitName($vals, $in, $errors)) unset($errors['full_name']);
            elseif (($vals['full_name'] ?? null) === null) $errors['full_name'] = 'Nama penuh diperlukan.';
        }
        if ($errors) return ['ok' => false, 'errors' => $errors];
        $this->db->beginTransaction();
        try {
            $this->db->prepare('INSERT IGNORE INTO fm_v2_staff_profiles (user_id, full_name, updated_by) VALUES (?, ?, ?)')->execute([$u['id'], $u['username'], $actor['id']]);
            $this->write($u['id'], $vals, (int) $actor['id']);
            if ($tab === 'employment' && isset($in['xp_present'])) {
                $primary = (string) ($vals['position'] ?? $u['position'] ?? '');
                $keep = [];
                foreach (array_keys($this->positions()) as $code) {
                    if ($code !== $primary && ($in['xp_' . $code] ?? '') === '1') $keep[] = $code;
                }
                if ($keep) $this->db->prepare('INSERT INTO fm_v2_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')->execute(['xpos:' . $u['id'], implode(',', $keep)]);
                else $this->db->prepare('DELETE FROM fm_v2_settings WHERE name = ?')->execute(['xpos:' . $u['id']]);
            }
            if ($tab === 'payroll' && isset($in['co_present'])) {
                $off = array_values(array_filter(['epf', 'socso', 'eis', 'lindung'], static fn ($k) => ($in['co_' . $k] ?? '') !== '1'));
                if ($off) $this->db->prepare('INSERT INTO fm_v2_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')->execute(['statoff:' . $u['id'], implode(',', $off)]);
                else $this->db->prepare('DELETE FROM fm_v2_settings WHERE name = ?')->execute(['statoff:' . $u['id']]);
                if (isset($in['ca_present'])) { // jumlah caruman yang diubah sendiri (berbeza daripada angka auto)
                    $amt = [];
                    foreach (self::STAT_KEYS as $k) {
                        $v = str_replace(',', '', trim((string) ($in['ca_' . $k] ?? ''))); $a = str_replace(',', '', trim((string) ($in['caa_' . $k] ?? '')));
                        if ($v === '' || !is_numeric($v) || (float) $v < 0 || (float) $v > 99999.99) continue;
                        if ($a !== '' && is_numeric($a) && abs((float) $v - (float) $a) < 0.005) continue;
                        $amt[$k] = (int) round((float) $v * 100);
                    }
                    if ($amt) $this->db->prepare('INSERT INTO fm_v2_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')->execute(['statamt:' . $u['id'], json_encode($amt)]);
                    else $this->db->prepare('DELETE FROM fm_v2_settings WHERE name = ?')->execute(['statamt:' . $u['id']]);
                }
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true];
    }

    /** @param array<string,?string> $vals */
    /**
     * Jika borang menghantar first_name/last_name: semak, simpan kedua-duanya dan bina full_name (nama pertama + nama akhir).
     * Pulangkan true jika mod nama pertama/akhir digunakan.
     * @param array<string,int|string|null> $vals
     * @param array<string,string> $errors
     */
    private function splitName(array &$vals, array $in, array &$errors): bool
    {
        if (!array_key_exists('first_name', $in) && !array_key_exists('last_name', $in)) return false;
        $first = preg_replace('/\s+/u', ' ', is_string($in['first_name'] ?? null) ? trim($in['first_name']) : '');
        $last = preg_replace('/\s+/u', ' ', is_string($in['last_name'] ?? null) ? trim($in['last_name']) : '');
        if ($first === '') $errors['first_name'] = 'Nama pertama diperlukan.';
        if (mb_strlen($first) > 60) $errors['first_name'] = 'Terlalu panjang (maks 60).';
        if (mb_strlen($last) > 60) $errors['last_name'] = 'Terlalu panjang (maks 60).';
        $vals['first_name'] = $first === '' ? null : $first;
        $vals['last_name'] = $last === '' ? null : $last;
        $vals['full_name'] = $first === '' ? null : trim($first . ' ' . $last);
        return true;
    }

    /** Pisah nama penuh lama: perkataan terakhir = nama akhir. @return array{0:string,1:string} */
    public static function splitFull(?string $full): array
    {
        $full = trim((string) $full);
        $i = mb_strrpos($full, ' ');
        return $i === false ? [$full, ''] : [trim(mb_substr($full, 0, $i)), trim(mb_substr($full, $i + 1))];
    }

    private function write(int $id, array $vals, int $by): void
    {
        $cols = [];
        $params = [];
        foreach ($vals as $k => $v) {
            if ($k === 'ic' || $k === 'bank_acc') {
                $enc = $k === 'ic' ? 'ic' : 'bank_acc';
                $ctx = ($k === 'ic' ? 'fm-staff-ic:' : 'fm-staff-bank:') . $id;
                array_push($cols, "{$enc}_enc = ?", "{$enc}_last4 = ?");
                array_push($params, $v === null ? null : FmSecret::sealFor($v, $ctx), $v === null ? null : substr($v, -4));
                continue;
            }
            $cols[] = "{$k} = ?";
            $params[] = $v;
        }
        $cols[] = 'updated_by = ?';
        $params[] = $by;
        $params[] = $id;
        $this->db->prepare('UPDATE fm_v2_staff_profiles SET ' . implode(', ', $cols) . ' WHERE user_id = ?')->execute($params);
    }

    /**
     * Semak dan normalkan input. Kosong = null. Kunci keluaran ikut lajur (salary => salary_sen, commission => commission_bp).
     * @param list<string> $fields
     * @param array<string,string> $errors
     * @return array<string,int|string|null>
     */
    private function validate(array $fields, array $in, array &$errors): array
    {
        $out = [];
        foreach ($fields as $f) {
            $v = is_string($in[$f] ?? null) ? trim($in[$f]) : '';
            $null = $v === '';
            switch ($f) {
                case 'full_name': case 'emergency_name': case 'edu_institution': case 'edu_field':
                    if (mb_strlen($v) > 120) $errors[$f] = 'Terlalu panjang (maks 120).';
                    $out[$f] = $null ? null : $v; break;
                case 'nationality':
                    if (mb_strlen($v) > 40) $errors[$f] = 'Terlalu panjang.';
                    $out[$f] = $null ? null : $v; break;
                case 'birth_place': case 'religion': case 'race': case 'emergency_relation':
                    if (mb_strlen($v) > 60) $errors[$f] = 'Terlalu panjang (maks 60).';
                    $out[$f] = $null ? null : $v; break;
                case 'children': case 'dependants':
                    if (!$null && (!ctype_digit($v) || (int) $v > 30)) $errors[$f] = 'Nombor 0-30.';
                    $out[$f] = $null || !ctype_digit($v) ? null : (int) $v; break;
                case 'address': case 'mail_address':
                    if (mb_strlen($v) > 255) $errors[$f] = 'Terlalu panjang (maks 255).';
                    $out[$f] = $null ? null : $v; break;
                case 'ic':
                    $d = preg_replace('/[\s-]/', '', $v);
                    if (!$null && !preg_match('/^\d{12}$/', (string) $d)) $errors[$f] = 'No. IC mesti 12 digit.';
                    if (!$null && FmSecret::key() === null) $errors[$f] = 'Kunci encryption belum dipasang; No. IC tidak boleh disimpan.';
                    $out[$f] = $null ? null : substr($d, 0, 6) . '-' . substr($d, 6, 2) . '-' . substr($d, 8); break;
                case 'bank_acc':
                    $d = preg_replace('/[\s-]/', '', $v);
                    if (!$null && !preg_match('/^\d{6,20}$/', (string) $d)) $errors[$f] = 'No. akaun 6-20 digit.';
                    if (!$null && FmSecret::key() === null) $errors[$f] = 'Kunci encryption belum dipasang; no. akaun tidak boleh disimpan.';
                    $out[$f] = $null ? null : $d; break;
                case 'phone': case 'emergency_phone':
                    if (!$null && !preg_match('/^\+?[0-9 -]{9,20}$/', $v)) $errors[$f] = 'No. telefon tidak sah.';
                    $out[$f] = $null ? null : $v; break;
                case 'email':
                    if (!$null && (mb_strlen($v) > 120 || filter_var($v, FILTER_VALIDATE_EMAIL) === false)) $errors[$f] = 'E-mel tidak sah.';
                    $out[$f] = $null ? null : $v; break;
                case 'postcode':
                    if (!$null && !preg_match('/^\d{5}$/', $v)) $errors[$f] = 'Poskod mesti 5 digit.';
                    $out[$f] = $null ? null : $v; break;
                case 'state':
                    if (!$null && !in_array($v, self::STATES, true)) $errors[$f] = 'Pilihan tidak sah.';
                    $out[$f] = $null ? null : $v; break;
                case 'allowance': case 'attendance_allowance':
                    $sen = $null ? null : FmRepair::parseMoney($v);
                    if (!$null && ($sen === null || $sen > 100000000)) $errors[$f] = 'Jumlah tidak sah.';
                    $out[$f . '_sen'] = $sen; break;
                case 'dob': case 'start_date': case 'appointed_date':
                    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
                    if (!$null && ($d === false || $d->format('Y-m-d') !== $v || (int) $d->format('Y') < 1940 || (int) $d->format('Y') > 2100)) $errors[$f] = 'Tarikh tidak sah.';
                    $out[$f] = $null ? null : $v; break;
                case 'gender': case 'marital': case 'position': case 'employment_type': case 'edu_level':
                    $opts = ['gender' => self::GENDERS, 'marital' => self::MARITAL, 'position' => $this->positions(), 'employment_type' => self::EMPLOYMENT, 'edu_level' => self::EDU][$f];
                    if (!$null && !isset($opts[$v])) $errors[$f] = 'Pilihan tidak sah.';
                    $out[$f] = $null ? null : $v; break;
                case 'bank_name':
                    if (mb_strlen($v) > 40) $errors[$f] = 'Terlalu panjang.';
                    $out[$f] = $null ? null : $v; break;
                case 'epf_no': case 'socso_no': case 'tax_no': case 'eis_no':
                    if (!$null && !preg_match('/^[A-Za-z0-9-]{4,20}$/', $v)) $errors[$f] = 'Nombor tidak sah.';
                    $out[$f] = $null ? null : $v; break;
                case 'salary':
                    $sen = $null ? null : FmRepair::parseMoney($v);
                    if (!$null && ($sen === null || $sen > 100000000)) $errors[$f] = 'Jumlah gaji tidak sah.';
                    $out['salary_sen'] = $sen; break;
                case 'commission':
                    $ok = preg_match('/^\d{1,2}(\.\d{1,2})?$/', $v);
                    if (!$null && !$ok) $errors[$f] = 'Komisen 0-99.99%.';
                    $out['commission_bp'] = $null || !$ok ? null : (int) round((float) $v * 100); break;
                case 'edu_year':
                    if (!$null && (!ctype_digit($v) || (int) $v < 1950 || (int) $v > 2100)) $errors[$f] = 'Tahun tidak sah.';
                    $out[$f] = $null ? null : (int) $v; break;
            }
        }
        return $out;
    }
}

/**
 * V2.14 Advance & pinjaman. Staf/admin mohon untuk diri sendiri (nama & masa auto);
 * owner nampak semua, lulus/tolak, kemudian tanda dibayar. Potongan gaji belum automatik:
 * monthly_sen disimpan untuk modul gaji nanti.
 */
final class FmStaffRequests
{
    public const KINDS = ['advance' => 'Advance', 'loan' => 'Pinjaman'];
    public const REASONS = ['motor' => 'Beli motor', 'car' => 'Beli kereta', 'pawn' => 'Gadaian', 'phone' => 'Beli phone', 'other' => 'Lain-lain'];
    public const PAY = ['cash' => 'Tunai', 'transfer' => 'Pindahan bank'];
    public const STATUSES = ['pending' => 'Menunggu', 'approved' => 'Diluluskan', 'paid' => 'Dibayar', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan', 'deleted' => 'Dipadam'];
    /** Status yang owner boleh padam (rekod kekal sebagai 'deleted'; yang sudah dibayar tidak boleh dipadam). */
    public const DELETABLE = ['pending', 'approved', 'rejected', 'cancelled'];
    public const MAX_SEN = ['advance' => 500000, 'loan' => 5000000];
    public const MAX_MONTHS = 36;

    public function __construct(private PDO $db) {}

    public static function canRequest(array $u): bool
    {
        return in_array($u['role'] ?? null, ['staff', 'admin'], true) && (int) ($u['active'] ?? 0) === 1;
    }

    public static function canDecide(array $u): bool
    {
        return can_manage_staff($u);
    }

    /** V2.355: owner dan Management (HR) nampak semua permohonan, lulus/tolak dan tanda dibayar. Padam, edit dan kelayakan cuti (canDecide) kekal owner. */
    public static function canManage(array $u): bool
    {
        return can_manage_staff($u);
    }

    /** Management tidak boleh lulus/tolak/bayar permohonan sendiri. */
    public static function ownRecord(array $u, array $r): bool
    {
        return ($u['role'] ?? null) !== 'owner' && (int) ($r['user_id'] ?? 0) === (int) ($u['id'] ?? -1);
    }

    /** Rekod keputusan dalam Log audit (senyap jika jadual belum ada). */
    public static function audit(PDO $db, array $u, string $action, string $ref, string $summary): void
    {
        try { if (class_exists('FmAudit')) FmAudit::log($db, $u, 'staf', $action, $ref, $summary); } catch (\Throwable $e) { /* log tidak boleh menghalang keputusan */ }
    }

    /** Kelayakan cuti: owner dan Management (HR). Tidak memberi hak lulus cuti/tuntutan. */
    public static function canQuota(array $u): bool
    {
        return self::canDecide($u) || (($u['role'] ?? null) === 'admin' && (int) ($u['active'] ?? 0) === 1);
    }

    public static function monthly(int $sen, int $months): int
    {
        return $months > 0 ? intdiv($sen + $months - 1, $months) : $sen;
    }

    public static function no(array $r): string
    {
        return ($r['kind'] === 'loan' ? 'PJM-' : 'ADV-') . str_pad((string) $r['id'], 4, '0', STR_PAD_LEFT);
    }

    /** Nama penuh, bank & gaji basic dari profil sendiri. @return array{name:string,bank_name:string,bank_acc:string,salary_sen:?int} */
    public function me(array $u): array
    {
        $q = $this->db->prepare('SELECT full_name, bank_name, bank_acc_enc, salary_sen FROM fm_v2_staff_profiles WHERE user_id = ?');
        $q->execute([(int) $u['id']]);
        $p = $q->fetch() ?: [];
        $acc = isset($p['bank_acc_enc']) && $p['bank_acc_enc'] !== null ? FmSecret::openFor((string) $p['bank_acc_enc'], 'fm-staff-bank:' . (int) $u['id']) : null;
        return ['name' => (string) (($p['full_name'] ?? '') ?: $u['username']), 'bank_name' => (string) ($p['bank_name'] ?? ''), 'bank_acc' => (string) ($acc ?? ''), 'salary_sen' => isset($p['salary_sen']) ? (int) $p['salary_sen'] : null];
    }

    /**
     * Semak input permohonan. @return array{ok:bool,errors:array<string,string>,vals:array<string,mixed>}
     */
    /** Had advance: separuh gaji basic (null jika gaji belum diisi). */
    public static function advanceMax(?int $salarySen): ?int
    {
        return $salarySen !== null && $salarySen > 0 ? intdiv($salarySen, 2) : null;
    }

    public function check(string $kind, array $in, ?int $salarySen = null): array
    {
        $errors = [];
        $s = static fn (string $k, int $max) => is_string($in[$k] ?? null) ? mb_substr(trim($in[$k]), 0, $max + 1) : '';
        if (!isset(self::KINDS[$kind])) return ['ok' => false, 'errors' => ['kind' => 'Jenis tidak sah.'], 'vals' => []];
        $amt = $s('amount', 12) === '' ? null : FmRepair::parseMoney($s('amount', 12));
        if ($amt === null || $amt < 100 || $amt > self::MAX_SEN[$kind]) $errors['amount'] = 'Jumlah RM 1 hingga RM ' . number_format(self::MAX_SEN[$kind] / 100) . '.';
        $v = ['kind' => $kind, 'amount_sen' => $amt ?? 0, 'months' => null, 'monthly_sen' => null, 'reason' => null, 'reason_note' => null, 'note' => null, 'pay_method' => null, 'bank_name' => null, 'bank_acc' => null];
        $note = $s('note', 255);
        if (mb_strlen($note) > 255) $errors['note'] = 'Catatan terlalu panjang.';
        $v['note'] = $note === '' ? null : $note;
        if ($kind === 'advance') {
            $cap = self::advanceMax($salarySen);
            if ($cap !== null && $amt !== null && !isset($errors['amount']) && $amt > $cap) $errors['amount'] = 'Jumlah advance maksimum ialah separuh gaji basic (RM ' . number_format($cap / 100, 2) . ').';
            $pm = $s('pay_method', 10);
            if ($pm !== '' && !isset(self::PAY[$pm])) $errors['pay_method'] = 'Pilihan tidak sah.';
            $v['pay_method'] = $pm === '' ? null : $pm;
        } else {
            $m = $s('months', 3);
            if (!ctype_digit($m) || (int) $m < 1 || (int) $m > self::MAX_MONTHS) $errors['months'] = 'Tempoh 1 hingga ' . self::MAX_MONTHS . ' bulan.';
            else { $v['months'] = (int) $m; if ($amt !== null) $v['monthly_sen'] = self::monthly($amt, (int) $m); }
            $r = $s('reason', 12);
            $rn = $s('reason_note', 120);
            if (!isset(self::REASONS[$r])) $errors['reason'] = 'Pilih sebab.';
            elseif ($r === 'other' && $rn === '') $errors['reason_note'] = 'Nyatakan sebab lain.';
            if (mb_strlen($rn) > 120) $errors['reason_note'] = 'Terlalu panjang.';
            $v['reason'] = $r ?: null;
            $v['reason_note'] = $rn === '' ? null : $rn;
            $bn = $s('bank_name', 40);
            $ba = preg_replace('/[\s-]/', '', $s('bank_acc', 24));
            if ($bn === '' || mb_strlen($bn) > 40) $errors['bank_name'] = 'Nama bank diperlukan.';
            if (!preg_match('/^\d{6,20}$/', (string) $ba)) $errors['bank_acc'] = 'No. akaun 6-20 digit.';
            elseif (FmSecret::key() === null) $errors['bank_acc'] = 'Kunci encryption belum dipasang; no. akaun tidak boleh disimpan.';
            $v['bank_name'] = $bn;
            $v['bank_acc'] = $ba;
        }
        return ['ok' => !$errors, 'errors' => $errors, 'vals' => $v];
    }

    /** @return array{ok:true,id:int}|array{ok:false,errors:array<string,string>} */
    public function submit(array $u, string $kind, array $in): array
    {
        if (!self::canRequest($u)) throw new DomainException('Akses ditolak.');
        $c = $this->check($kind, $in, $this->me($u)['salary_sen']);
        if (!$c['ok']) return ['ok' => false, 'errors' => $c['errors']];
        $v = $c['vals'];
        $q = $this->db->prepare("SELECT COUNT(*) FROM fm_v2_staff_requests WHERE user_id = ? AND kind = ? AND status = 'pending'");
        $q->execute([(int) $u['id'], $kind]);
        if ((int) $q->fetchColumn() >= 3) return ['ok' => false, 'errors' => ['amount' => 'Terlalu banyak permohonan menunggu. Tunggu keputusan owner dahulu.']];
        $this->db->beginTransaction();
        try {
            $this->db->prepare('INSERT INTO fm_v2_staff_requests (user_id, kind, amount_sen, months, monthly_sen, reason, reason_note, note, pay_method, bank_name) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([(int) $u['id'], $kind, $v['amount_sen'], $v['months'], $v['monthly_sen'], $v['reason'], $v['reason_note'], $v['note'], $v['pay_method'], $v['bank_name']]);
            $id = (int) $this->db->lastInsertId();
            if ($v['bank_acc'] !== null) {
                $this->db->prepare('UPDATE fm_v2_staff_requests SET bank_acc_enc = ?, bank_acc_last4 = ? WHERE id = ?')
                    ->execute([FmSecret::sealFor($v['bank_acc'], 'fm-staff-req-bank:' . $id), substr($v['bank_acc'], -4), $id]);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true, 'id' => $id];
    }

    /** Staf aktif (staf/admin) yang boleh diberi advance/pinjaman oleh HR; akaun kaunter cawangan dikecualikan. @return list<array{id:int,name:string,branch:string}> */
    public function staffOptions(): array
    {
        $rows = $this->db->query("SELECT u.id, COALESCE(sp.full_name, u.username) AS name, COALESCE(b.name, '') AS branch FROM fm_v2_users u LEFT JOIN fm_v2_staff_profiles sp ON sp.user_id = u.id LEFT JOIN fm_v2_branches b ON b.id = u.branch_id WHERE u.active = 1 AND u.role IN ('staff','admin') AND COALESCE(sp.position, '') <> 'counter' AND COALESCE(sp.full_name, '') NOT LIKE 'Kaunter %' AND LOWER(u.username) <> LOWER(COALESCE(b.name, '')) ORDER BY name")->fetchAll();
        return array_map(static fn (array $r) => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'branch' => (string) $r['branch']], $rows);
    }

    /**
     * HR/owner masukkan advance atau pinjaman bagi staf yang tidak memohon sendiri. Rekod terus Diluluskan
     * (muncul di "Untuk dibayar" dan dalam potongan gaji seperti biasa); decided_by + catatan tunjuk siapa memasukkannya.
     * Semakan jumlah/had sama seperti permohonan staf. @return array{ok:true,id:int}|array{ok:false,errors:array<string,string>}
     */
    public function addFor(array $u, int $staffId, string $kind, array $in): array
    {
        if (!self::canManage($u) || (($u['role'] ?? null) !== 'owner' && $staffId === (int) ($u['id'] ?? -1))) throw new DomainException('Akses ditolak.');
        $q = $this->db->prepare("SELECT id, username FROM fm_v2_users WHERE id = ? AND active = 1 AND role IN ('staff','admin')");
        $q->execute([$staffId]);
        $t = $q->fetch();
        if (!$t) return ['ok' => false, 'errors' => ['staff' => 'Pilih staf.']];
        $me = $this->me(['id' => $staffId, 'username' => (string) $t['username']]);
        // Bank pinjaman: guna profil staf jika tidak diisi.
        if ($kind === 'loan') {
            if (trim((string) ($in['bank_name'] ?? '')) === '') $in['bank_name'] = $me['bank_name'];
            if (trim((string) ($in['bank_acc'] ?? '')) === '') $in['bank_acc'] = $me['bank_acc'];
        }
        $c = $this->check($kind, $in, $me['salary_sen']);
        if (!$c['ok']) return ['ok' => false, 'errors' => $c['errors']];
        $v = $c['vals'];
        $by = ' · Dimasukkan oleh ' . ($u['username'] ?? 'HR') . ' ' . date('d/m/Y H:i');
        $this->db->beginTransaction();
        try {
            $this->db->prepare("INSERT INTO fm_v2_staff_requests (user_id, kind, amount_sen, months, monthly_sen, reason, reason_note, note, pay_method, bank_name, status, decided_by, decided_at, decision_note) VALUES (?,?,?,?,?,?,?,?,?,?,'approved',?,NOW(),?)")
                ->execute([$staffId, $kind, $v['amount_sen'], $v['months'], $v['monthly_sen'], $v['reason'], $v['reason_note'], $v['note'], $v['pay_method'], $v['bank_name'], (int) $u['id'], ltrim($by, ' ·')]);
            $id = (int) $this->db->lastInsertId();
            if ($v['bank_acc'] !== null) {
                $this->db->prepare('UPDATE fm_v2_staff_requests SET bank_acc_enc = ?, bank_acc_last4 = ? WHERE id = ?')
                    ->execute([FmSecret::sealFor($v['bank_acc'], 'fm-staff-req-bank:' . $id), substr($v['bank_acc'], -4), $id]);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true, 'id' => $id];
    }

    /** Owner: semua; staf/admin: sendiri sahaja. @return list<array<string,mixed>> */
    public function list(array $u, string $status = '', string $kind = '', int $id = 0, int $year = 0, string $search = '', int $branch = 0): array
    {
        [$w, $p] = $this->scope($u);
        $search = mb_substr(trim($search), 0, 60);
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $w[] = '(u.username LIKE ? OR sp.full_name LIKE ?)';
            array_push($p, $like, $like);
        }
        if ($branch > 0) { $w[] = 'u.branch_id = ?'; $p[] = $branch; }
        if (isset(self::STATUSES[$status])) { $w[] = 'r.status = ?'; $p[] = $status; }
        elseif ($id <= 0) $w[] = "r.status <> 'deleted'";
        if (!self::canDecide($u)) $w[] = "r.status <> 'deleted'";
        if (isset(self::KINDS[$kind])) { $w[] = 'r.kind = ?'; $p[] = $kind; }
        if ($id > 0) { $w[] = 'r.id = ?'; $p[] = $id; }
        if (self::validYear($year)) { $w[] = 'r.created_at >= ? AND r.created_at < ?'; $p[] = $year . '-01-01'; $p[] = ($year + 1) . '-01-01'; }
        $q = $this->db->prepare('SELECT r.id, r.user_id, r.kind, r.amount_sen, r.months, r.monthly_sen, r.reason, r.reason_note, r.note, r.pay_method, r.bank_name, r.bank_acc_last4, r.status, r.decision_note, r.created_at, r.decided_at, r.paid_at,
                u.username, COALESCE(sp.full_name, u.username) AS full_name, b.name AS branch_name
            FROM fm_v2_staff_requests r JOIN fm_v2_users u ON u.id = r.user_id LEFT JOIN fm_v2_staff_profiles sp ON sp.user_id = u.id LEFT JOIN fm_v2_branches b ON b.id = u.branch_id'
            . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY r.id DESC LIMIT 300');
        $q->execute($p);
        return $q->fetchAll();
    }

    /** @return array{0:list<string>,1:list<mixed>} owner: semua; staf/admin: sendiri sahaja */
    private function scope(array $u): array
    {
        if (self::canManage($u)) return [[], []];
        if (!self::canRequest($u)) throw new DomainException('Akses ditolak.');
        return [['r.user_id = ?'], [(int) $u['id']]];
    }

    public static function validYear(int $year): bool
    {
        return $year >= 2000 && $year <= 2100;
    }

    /** Cawangan aktif untuk tapisan owner. @return list<array{id:int,name:string}> */
    public function branches(): array
    {
        return $this->db->query('SELECT id, name FROM fm_v2_branches WHERE active = 1 ORDER BY name')->fetchAll();
    }

    /** Tahun yang ada permohonan (terbaru dahulu), ikut skop pengguna. @return list<int> */
    public function years(array $u): array
    {
        [$w, $p] = $this->scope($u);
        $w[] = "r.status <> 'deleted'";
        $q = $this->db->prepare('SELECT DISTINCT YEAR(r.created_at) AS y FROM fm_v2_staff_requests r WHERE ' . implode(' AND ', $w) . ' ORDER BY y DESC');
        $q->execute($p);
        return array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Jumlah dibayar dalam setahun (owner). @return array{advance_sen:int,loan_sen:int,count:int} */
    public function yearPaid(array $u, int $year): array
    {
        if (!self::canManage($u) || !self::validYear($year)) throw new DomainException('Akses ditolak.');
        $q = $this->db->prepare("SELECT COALESCE(SUM(CASE WHEN kind='advance' THEN amount_sen END),0) AS advance_sen, COALESCE(SUM(CASE WHEN kind='loan' THEN amount_sen END),0) AS loan_sen, COUNT(*) AS count
            FROM fm_v2_staff_requests WHERE status = 'paid' AND paid_at >= ? AND paid_at < ?");
        $q->execute([$year . '-01-01', ($year + 1) . '-01-01']);
        return array_map('intval', $q->fetch() ?: ['advance_sen' => 0, 'loan_sen' => 0, 'count' => 0]);
    }

    /** @return array<string,int> bilangan & jumlah untuk kad ringkasan owner */
    public function stats(array $u): array
    {
        if (!self::canManage($u)) throw new DomainException('Akses ditolak.');
        $r = $this->db->query("SELECT SUM(status='pending') AS pending, COALESCE(SUM(CASE WHEN status='pending' THEN amount_sen END),0) AS pending_sen,
            SUM(status='approved') AS approved, SUM(status='rejected' AND decided_at >= DATE_FORMAT(NOW(), '%Y-%m-01')) AS rejected_month, COALESCE(SUM(CASE WHEN status='paid' AND kind='advance' AND paid_at >= DATE_FORMAT(NOW(), '%Y-%m-01') THEN amount_sen END),0) AS advance_month_sen,
            COALESCE(SUM(CASE WHEN status='paid' AND kind='loan' THEN monthly_sen END),0) AS loan_monthly_sen FROM fm_v2_staff_requests")->fetch();
        return array_map('intval', $r ?: []);
    }

    /** Owner tanda beberapa permohonan diluluskan sebagai dibayar. @return array{done:list<int>,failed:list<int>} */
    public function payMany(array $u, array $ids, string $payMethod): array
    {
        if (!self::canManage($u) || !isset(self::PAY[$payMethod])) throw new DomainException('Akses ditolak.');
        $done = $failed = [];
        foreach (array_slice(array_values(array_unique(array_map('intval', $ids))), 0, 200) as $id) {
            if ($id <= 0) continue;
            if ($this->act($u, $id, 'paid', '', $payMethod)['ok']) $done[] = $id; else $failed[] = $id;
        }
        return ['done' => $done, 'failed' => $failed];
    }

    /** Owner ubah jumlah / tempoh / catatan semasa masih menunggu. @return array{ok:bool,errors?:array<string,string>} */
    public function edit(array $u, int $id, array $in): array
    {
        if (!self::canDecide($u)) throw new DomainException('Akses ditolak.');
        $r = $this->find($u, $id);
        if ($r === null) return ['ok' => false, 'errors' => ['amount' => 'Permohonan tidak dijumpai.']];
        if ($r['status'] !== 'pending') return ['ok' => false, 'errors' => ['amount' => 'Hanya permohonan yang menunggu boleh diubah.']];
        $q = $this->db->prepare('SELECT salary_sen FROM fm_v2_staff_profiles WHERE user_id = ?');
        $q->execute([(int) $r['user_id']]);
        $sal = $q->fetchColumn();
        // Guna nilai sedia ada untuk medan yang tidak diubah supaya semakan sama seperti permohonan baru.
        $base = ['reason' => (string) $r['reason'], 'reason_note' => (string) $r['reason_note'], 'pay_method' => (string) $r['pay_method'], 'bank_name' => (string) $r['bank_name'], 'bank_acc' => (string) ($r['bank_acc'] ?? '')];
        $c = $this->check((string) $r['kind'], array_merge($base, array_intersect_key($in, ['amount' => 1, 'months' => 1, 'note' => 1])), $sal === false || $sal === null ? null : (int) $sal);
        $errs = array_intersect_key($c['errors'], ['amount' => 1, 'months' => 1, 'note' => 1]);
        if ($errs) return ['ok' => false, 'errors' => $errs];
        $v = $c['vals'];
        $up = $this->db->prepare("UPDATE fm_v2_staff_requests SET amount_sen = ?, months = ?, monthly_sen = ?, note = ? WHERE id = ? AND status = 'pending'");
        $up->execute([$v['amount_sen'], $v['months'], $v['monthly_sen'], $v['note'], $id]);
        return ['ok' => true];
    }

    /** @return array<string,mixed>|null dengan no. akaun penuh untuk owner atau pemohon */
    public function find(array $u, int $id): ?array
    {
        foreach ($this->list($u, '', '', max(1, $id)) as $r) {
            $q = $this->db->prepare('SELECT bank_acc_enc FROM fm_v2_staff_requests WHERE id = ?');
            $q->execute([$id]);
            $enc = $q->fetchColumn();
            $r['bank_acc'] = is_string($enc) ? FmSecret::openFor($enc, 'fm-staff-req-bank:' . $id) : null;
            return $r;
        }
        return null;
    }

    /** Owner: approve | reject | paid. Staf: cancel (permohonan sendiri yang masih menunggu). @return array{ok:bool,error?:string} */
    public function act(array $u, int $id, string $action, string $note = '', string $payMethod = ''): array
    {
        $r = $this->find($u, $id);
        if ($r === null) return ['ok' => false, 'error' => 'Permohonan tidak dijumpai.'];
        $note = mb_substr(trim($note), 0, 255);
        $owner = self::canDecide($u); $mgr = self::canManage($u) && !self::ownRecord($u, $r);
        [$from, $sql, $params] = match (true) {
            $action === 'cancel' && !self::canManage($u) && (int) $r['user_id'] === (int) $u['id'] => ['pending', "status = 'cancelled'", []],
            $action === 'approve' && $mgr => ['pending', "status = 'approved', decided_by = ?, decided_at = NOW(), decision_note = ?", [(int) $u['id'], $note ?: null]],
            $action === 'reject' && $mgr => ['pending', "status = 'rejected', decided_by = ?, decided_at = NOW(), decision_note = ?", [(int) $u['id'], $note ?: null]],
            $action === 'paid' && $mgr => ['approved', "status = 'paid', paid_by = ?, paid_at = NOW(), pay_method = ?", [(int) $u['id'], $payMethod]],
            $action === 'delete' && $mgr && in_array($r['status'], self::DELETABLE, true) => [(string) $r['status'], "status = 'deleted', decision_note = LEFT(CONCAT_WS(' · ', decision_note, ?), 255)", ['Dipadam oleh ' . ($u['username'] ?? 'owner') . ' ' . date('d/m/Y H:i') . ($note !== '' ? ': ' . $note : '')]],
            default => [null, '', []],
        };
        if ($from === null) return ['ok' => false, 'error' => 'Tindakan tidak dibenarkan.'];
        if ($action === 'reject' && $note === '') return ['ok' => false, 'error' => 'Nyatakan sebab tolak.'];
        if ($action === 'paid' && !isset(self::PAY[$payMethod])) return ['ok' => false, 'error' => 'Pilih cara bayaran.'];
        $q = $this->db->prepare("UPDATE fm_v2_staff_requests SET {$sql} WHERE id = ? AND status = ?");
        $q->execute([...$params, $id, $from]);
        if ($q->rowCount() === 1 && in_array($action, ['approve', 'reject', 'paid'], true)) self::audit($this->db, $u, 'permohonan_' . $action, self::no($r), ['approve' => 'Lulus', 'reject' => 'Tolak', 'paid' => 'Tanda dibayar'][$action] . ' ' . (($r['kind'] ?? '') === 'loan' ? 'pinjaman' : 'advance') . ' ' . (string) ($r['full_name'] ?? $r['username'] ?? ''));
        return $q->rowCount() === 1 ? ['ok' => true] : ['ok' => false, 'error' => 'Status permohonan sudah berubah.'];
    }
}

/**
 * V2.60 Overtime & claim staf. Staf/admin hantar untuk diri sendiri (nama auto); owner lulus/tolak/bayar.
 * OT: tarikh + masa mula/tamat (minit dikira); RM ditetapkan owner semasa lulus. Claim: kategori + gambar resit (staf tidak taip RM).
 * Potongan/tambahan gaji belum automatik.
 */
final class FmClaims
{
    public const CATS = ['ot' => 'Overtime', 'clinic' => 'Klinik', 'fuel' => 'Minyak', 'pickup' => 'Pickup', 'purchase' => 'Pembelian', 'other' => 'Lain-lain'];
    public const MAX_SEN = 200000;
    public const MAX_MINUTES = 960;
    public const RECEIPT_MAX = 6291456;
    private const RECEIPT_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** Folder resit: di luar public, bawah folder runtime (sama tempat gambar item). */
    public static function receiptDir(): string
    {
        return (defined('FM_RUNTIME_DIR') ? FM_RUNTIME_DIR : dirname(__DIR__) . '/private') . '/uploads/claims';
    }

    /**
     * Simpan gambar resit. Semak saiz, jenis sebenar (bukan nama fail) dan dimensi.
     * @param array<string,mixed>|null $file entri $_FILES
     * @return array{name:?string,error:?string}
     */
    public static function storeReceipt(?array $file): array
    {
        $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($file === null || $err === UPLOAD_ERR_NO_FILE) return ['name' => null, 'error' => 'Ambil gambar resit.'];
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || (int) ($file['size'] ?? 0) > self::RECEIPT_MAX) return ['name' => null, 'error' => 'Gambar terlalu besar (maks 6 MB).'];
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($err !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) return ['name' => null, 'error' => 'Muat naik gambar gagal. Cuba lagi.'];
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $info = @getimagesize($tmp);
        if (!isset(self::RECEIPT_TYPES[$mime]) || !is_array($info) || ($info['mime'] ?? '') !== $mime || $info[0] < 1 || $info[1] < 1 || $info[0] > 12000 || $info[1] > 12000) return ['name' => null, 'error' => 'Gambar mesti JPG, PNG atau WEBP.'];
        $dir = self::receiptDir();
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Cannot create receipt dir');
        if (is_link($dir)) throw new RuntimeException('Unsafe receipt dir');
        $name = bin2hex(random_bytes(16)) . '.' . self::RECEIPT_TYPES[$mime];
        if (!move_uploaded_file($tmp, $dir . '/' . $name)) throw new RuntimeException('Cannot store receipt');
        chmod($dir . '/' . $name, 0600);
        return ['name' => $name, 'error' => null];
    }

    /** Laluan fail resit untuk tuntutan yang boleh dilihat pengguna. @return array{path:string,mime:string}|null */
    public function receiptFile(array $u, int $id): ?array
    {
        $r = $this->find($u, $id);
        $name = (string) ($r['receipt'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name, $m)) return null;
        $path = self::receiptDir() . '/' . $name;
        if (!is_file($path) || is_link($path)) return null;
        return ['path' => $path, 'mime' => array_search($m[1], self::RECEIPT_TYPES, true) ?: 'application/octet-stream'];
    }

    public function __construct(private PDO $db) {}

    public static function no(array $r): string
    {
        return ($r['category'] === 'ot' ? 'OT-' : 'CLM-') . str_pad((string) $r['id'], 4, '0', STR_PAD_LEFT);
    }

    /** Minit antara dua masa HH:MM pada hari yang sama, atau null jika tidak sah. */
    public static function minutes(string $start, string $end): ?int
    {
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $start, $a) || !preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $end, $b)) return null;
        $d = ((int) $b[1] * 60 + (int) $b[2]) - ((int) $a[1] * 60 + (int) $a[2]);
        return $d > 0 && $d <= self::MAX_MINUTES ? $d : null;
    }

    public static function hm(?int $min): string
    {
        return $min === null ? '-' : intdiv($min, 60) . 'j ' . ($min % 60) . 'm';
    }

    /** @return array{ok:bool,errors:array<string,string>,vals:array<string,mixed>} */
    public function check(string $kind, array $in, ?DateTimeImmutable $today = null): array
    {
        $today ??= new DateTimeImmutable('today');
        $s = static fn (string $k, int $max) => is_string($in[$k] ?? null) ? mb_substr(trim($in[$k]), 0, $max + 1) : '';
        $errors = [];
        $v = ['category' => 'ot', 'claim_date' => null, 'start_time' => null, 'end_time' => null, 'minutes' => null, 'amount_sen' => null, 'reason' => '', 'location' => null];
        if ($kind === 'ot') $v['category'] = 'ot';
        else {
            $c = $s('category', 10);
            if (!isset(self::CATS[$c]) || $c === 'ot') $errors['category'] = 'Pilih kategori.';
            else $v['category'] = $c;
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s('claim_date', 10));
        if (!$d || $d->format('Y-m-d') !== $s('claim_date', 10)) $errors['claim_date'] = 'Pilih tarikh.';
        elseif ($d > $today) $errors['claim_date'] = 'Tarikh tidak boleh pada masa depan.';
        elseif ($d < $today->modify('-90 days')) $errors['claim_date'] = 'Tarikh terlalu lama (maksimum 90 hari).';
        else $v['claim_date'] = $d->format('Y-m-d');
        if ($kind === 'ot') {
            $m = self::minutes($s('start_time', 5), $s('end_time', 5));
            if ($m === null) $errors['end_time'] = 'Masa mula & tamat perlu sah, tamat selepas mula (maksimum 16 jam, hari yang sama).';
            else { $v['minutes'] = $m; $v['start_time'] = $s('start_time', 5) . ':00'; $v['end_time'] = $s('end_time', 5) . ':00'; }
        } else {
            // Claim: staf hanya hantar gambar resit; RM ditetapkan owner semasa lulus.
        }
        $reason = $s('reason', 255);
        if ($reason === '' && $kind === 'ot') $errors['reason'] = 'Nyatakan alasan.';
        elseif (mb_strlen($reason) > 255) $errors['reason'] = 'Alasan terlalu panjang.';
        $v['reason'] = $reason;
        $loc = $s('location', 80);
        if (mb_strlen($loc) > 80) $errors['location'] = 'Lokasi terlalu panjang.';
        $v['location'] = $loc === '' ? null : $loc;
        return ['ok' => !$errors, 'errors' => $errors, 'vals' => $v];
    }

    /** @return array{ok:true,id:int}|array{ok:false,errors:array<string,string>} */
    public function submit(array $u, string $kind, array $in, ?array $file = null): array
    {
        if (!FmStaffRequests::canRequest($u)) throw new DomainException('Akses ditolak.');
        if ($kind === 'ot') throw new DomainException('Permohonan OT baharu ditutup. OT dikira daripada Kehadiran dan diluluskan di tab Kelulusan.');
        $c = $this->check($kind, $in);
        $receipt = null;
        if ($kind === 'claim') {
            if ($c['ok'] || $file !== null) {
                $st = self::storeReceipt($file);
                if ($st['error'] !== null) $c['errors']['receipt'] = $st['error'];
                $receipt = $st['name'];
                $c['ok'] = !$c['errors'];
            }
        }
        if (!$c['ok']) { if ($receipt !== null) @unlink(self::receiptDir() . '/' . $receipt); return ['ok' => false, 'errors' => $c['errors']]; }
        $v = $c['vals'];
        $q = $this->db->prepare("SELECT COUNT(*) FROM fm_v2_claims WHERE user_id = ? AND status = 'pending'");
        $q->execute([(int) $u['id']]);
        if ((int) $q->fetchColumn() >= 20) { if ($receipt !== null) @unlink(self::receiptDir() . '/' . $receipt); return ['ok' => false, 'errors' => ['reason' => 'Terlalu banyak permohonan menunggu. Tunggu keputusan owner dahulu.']]; }
        $this->db->prepare('INSERT INTO fm_v2_claims (user_id, category, claim_date, start_time, end_time, minutes, amount_sen, reason, location, receipt) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([(int) $u['id'], $v['category'], $v['claim_date'], $v['start_time'], $v['end_time'], $v['minutes'], $v['amount_sen'], $v['reason'], $v['location'], $receipt]);
        return ['ok' => true, 'id' => (int) $this->db->lastInsertId()];
    }

    /** Owner: semua; staf/admin: sendiri sahaja. @return list<array<string,mixed>> */
    public function list(array $u, string $status = '', string $cat = '', int $id = 0, string $month = '', string $search = '', int $branch = 0): array
    {
        $w = []; $p = [];
        if (!FmStaffRequests::canDecide($u)) {
            if (!FmStaffRequests::canRequest($u)) throw new DomainException('Akses ditolak.');
            $w[] = 'c.user_id = ?'; $p[] = (int) $u['id'];
            $w[] = "c.status <> 'deleted'";
        } elseif ($id <= 0 && $status !== 'deleted') $w[] = "c.status <> 'deleted'";
        $search = mb_substr(trim($search), 0, 60);
        if ($search !== '') { $like = '%' . addcslashes($search, '%_\\') . '%'; $w[] = '(u.username LIKE ? OR sp.full_name LIKE ?)'; array_push($p, $like, $like); }
        if ($branch > 0) { $w[] = 'u.branch_id = ?'; $p[] = $branch; }
        if (isset(FmStaffRequests::STATUSES[$status])) { $w[] = 'c.status = ?'; $p[] = $status; }
        if ($cat === 'claim') $w[] = "c.category <> 'ot'";
        elseif (isset(self::CATS[$cat])) { $w[] = 'c.category = ?'; $p[] = $cat; }
        if ($id > 0) { $w[] = 'c.id = ?'; $p[] = $id; }
        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month, $mm)) { $w[] = 'c.claim_date >= ? AND c.claim_date < ?'; $p[] = $month . '-01'; $p[] = date('Y-m-d', strtotime($month . '-01 +1 month')); }
        $q = $this->db->prepare('SELECT c.id, c.user_id, c.category, c.claim_date, c.start_time, c.end_time, c.minutes, c.amount_sen, c.reason, c.location, c.receipt, c.pay_method, c.status, c.decision_note, c.created_at, c.decided_at, c.paid_at,
                u.username, COALESCE(sp.full_name, u.username) AS full_name, b.name AS branch_name
            FROM fm_v2_claims c JOIN fm_v2_users u ON u.id = c.user_id LEFT JOIN fm_v2_staff_profiles sp ON sp.user_id = u.id LEFT JOIN fm_v2_branches b ON b.id = u.branch_id'
            . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY c.id DESC LIMIT 300');
        $q->execute($p);
        return $q->fetchAll();
    }

    public function find(array $u, int $id): ?array
    {
        return $this->list($u, '', '', max(1, $id))[0] ?? null;
    }

    /** @return list<array{id:int,name:string}> */
    public function branches(): array
    {
        return $this->db->query('SELECT id, name FROM fm_v2_branches WHERE active = 1 ORDER BY name')->fetchAll();
    }

    /** @return array<string,int> */
    public function stats(array $u): array
    {
        if (!FmStaffRequests::canDecide($u)) throw new DomainException('Akses ditolak.');
        $r = $this->db->query("SELECT SUM(status='pending') AS pending, SUM(status='approved') AS approved, COALESCE(SUM(CASE WHEN status='approved' THEN amount_sen END),0) AS approved_sen,
            COALESCE(SUM(CASE WHEN status='paid' AND paid_at >= DATE_FORMAT(NOW(), '%Y-%m-01') THEN amount_sen END),0) AS paid_month_sen,
            COALESCE(SUM(CASE WHEN category='ot' AND status IN ('approved','paid') AND claim_date >= DATE_FORMAT(NOW(), '%Y-%m-01') THEN minutes END),0) AS ot_minutes FROM fm_v2_claims")->fetch();
        return array_map('intval', $r ?: []);
    }

    /**
     * Owner: approve (mesti ada RM jika belum ditetapkan) | reject (sebab) | paid (cara bayar) | delete. Staf: cancel (sendiri, menunggu).
     * @return array{ok:bool,error?:string}
     */
    public function act(array $u, int $id, string $action, string $note = '', string $payMethod = '', string $amount = ''): array
    {
        $r = $this->find($u, $id);
        if ($r === null) return ['ok' => false, 'error' => 'Permohonan tidak dijumpai.'];
        $note = mb_substr(trim($note), 0, 255);
        $owner = FmStaffRequests::canDecide($u) && !FmStaffRequests::ownRecord($u, $r);
        $sen = $r['amount_sen'] === null ? null : (int) $r['amount_sen'];
        if ($action === 'approve' && $owner && ($sen === null || trim($amount) !== '')) {
            $sen = trim($amount) === '' ? null : FmRepair::parseMoney(trim($amount));
            if ($sen === null || $sen < 1 || $sen > self::MAX_SEN) return ['ok' => false, 'error' => 'Masukkan RM (RM 0.01 hingga RM ' . number_format(self::MAX_SEN / 100) . ').'];
        }
        [$from, $sql, $params] = match (true) {
            $action === 'cancel' && !FmStaffRequests::canDecide($u) && (int) $r['user_id'] === (int) $u['id'] => ['pending', "status = 'cancelled'", []],
            $action === 'approve' && $owner => ['pending', "status = 'approved', amount_sen = ?, decided_by = ?, decided_at = NOW(), decision_note = ?", [$sen, (int) $u['id'], $note ?: null]],
            $action === 'reject' && $owner => ['pending', "status = 'rejected', decided_by = ?, decided_at = NOW(), decision_note = ?", [(int) $u['id'], $note ?: null]],
            $action === 'paid' && $owner => ['approved', "status = 'paid', paid_by = ?, paid_at = NOW(), pay_method = ?", [(int) $u['id'], $payMethod]],
            $action === 'delete' && $owner && in_array($r['status'], FmStaffRequests::DELETABLE, true) => [(string) $r['status'], "status = 'deleted', decision_note = LEFT(CONCAT_WS(' · ', decision_note, ?), 255)", ['Dipadam oleh ' . ($u['username'] ?? 'owner') . ' ' . date('d/m/Y H:i') . ($note !== '' ? ': ' . $note : '')]],
            default => [null, '', []],
        };
        if ($from === null) return ['ok' => false, 'error' => 'Tindakan tidak dibenarkan.'];
        if ($action === 'reject' && $note === '') return ['ok' => false, 'error' => 'Nyatakan sebab tolak.'];
        if ($action === 'paid' && !isset(FmStaffRequests::PAY[$payMethod])) return ['ok' => false, 'error' => 'Pilih cara bayaran.'];
        $q = $this->db->prepare("UPDATE fm_v2_claims SET {$sql} WHERE id = ? AND status = ?");
        $q->execute([...$params, $id, $from]);
        if ($q->rowCount() === 1 && in_array($action, ['approve', 'reject', 'paid', 'delete'], true)) FmStaffRequests::audit($this->db, $u, 'claim_' . $action, 'CLM-' . $id, ['approve' => 'Lulus', 'reject' => 'Tolak', 'paid' => 'Tanda dibayar', 'delete' => 'Padam'][$action] . ' claim ' . (string) ($r['full_name'] ?? $r['username'] ?? ''));
        return $q->rowCount() === 1 ? ['ok' => true] : ['ok' => false, 'error' => 'Status permohonan sudah berubah.'];
    }
}

/**
 * V2.151 Cuti staf. Staf/admin mohon untuk diri sendiri (nama & telefon auto dari profil);
 * owner lulus/tolak/padam. Jumlah hari = hari kalendar termasuk tarikh mula & akhir.
 * Kelayakan cuti (baki) belum disimpan: halaman hanya tunjuk hari yang sudah digunakan.
 */
final class FmLeaves
{
    public const CATS = ['sakit' => 'Cuti Sakit', 'tahunan' => 'Cuti Tahunan', 'tanpa' => 'Cuti Tanpa Sebab', 'lain' => 'Cuti Lain Lain', 'khas' => 'Cuti Khas', 'warded' => 'Cuti Warded', 'bersalin' => 'Cuti Bersalin', 'ganti' => 'Cuti Ganti'];
    public const MAX_DAYS = 60;
    /** Kategori yang ada kelayakan (Cuti Tanpa Sebab tiada kelayakan). */
    public const QUOTA_CATS = ['tahunan', 'sakit', 'lain', 'khas', 'ganti', 'warded', 'bersalin'];
    public const MAX_QUOTA = 365;

    public function __construct(private PDO $db) {}

    public static function no(array $r): string
    {
        return 'CUT-' . str_pad((string) $r['id'], 4, '0', STR_PAD_LEFT);
    }

    /** Hari kalendar termasuk kedua-dua hujung, atau null jika tarikh tidak sah / akhir sebelum mula. */
    public static function days(string $start, string $end): ?int
    {
        $a = DateTimeImmutable::createFromFormat('!Y-m-d', $start);
        $b = DateTimeImmutable::createFromFormat('!Y-m-d', $end);
        if (!$a || !$b || $a->format('Y-m-d') !== $start || $b->format('Y-m-d') !== $end || $b < $a) return null;
        return (int) $a->diff($b)->days + 1;
    }

    /** @return array{ok:bool,errors:array<string,string>,vals:array<string,mixed>} */
    public function check(array $in, ?DateTimeImmutable $today = null, bool $allowPast = false): array
    {
        $today ??= new DateTimeImmutable('today');
        $s = static fn (string $k, int $max) => is_string($in[$k] ?? null) ? mb_substr(trim($in[$k]), 0, $max + 1) : '';
        $errors = [];
        $v = ['category' => '', 'start_date' => null, 'end_date' => null, 'days' => 0, 'reason' => ''];
        $c = $s('category', 10);
        if (!isset(self::CATS[$c])) $errors['category'] = 'Pilih kategori cuti.'; else $v['category'] = $c;
        $d = self::days($s('start_date', 10), $s('end_date', 10));
        if ($d === null) $errors['end_date'] = 'Tarikh mula & akhir perlu sah, tarikh akhir tidak sebelum tarikh mula.';
        elseif ($d > self::MAX_DAYS) $errors['end_date'] = 'Maksimum ' . self::MAX_DAYS . ' hari satu permohonan.';
        elseif (!$allowPast && $s('start_date', 10) < $today->modify('-30 days')->format('Y-m-d')) $errors['start_date'] = 'Tarikh mula terlalu lama (maksimum 30 hari lepas).';
        elseif ($s('end_date', 10) > $today->modify('+365 days')->format('Y-m-d')) $errors['end_date'] = 'Tarikh terlalu jauh (maksimum setahun).';
        else { $v['start_date'] = $s('start_date', 10); $v['end_date'] = $s('end_date', 10); $v['days'] = $d; }
        $reason = $s('reason', 255);
        if ($reason === '') $errors['reason'] = 'Nyatakan sebab cuti.';
        elseif (mb_strlen($reason) > 255) $errors['reason'] = 'Sebab terlalu panjang (maksimum 255 aksara).';
        $v['reason'] = $reason;
        return ['ok' => !$errors, 'errors' => $errors, 'vals' => $v];
    }

    /** @return array{ok:true,id:int}|array{ok:false,errors:array<string,string>} */
    public function submit(array $u, array $in): array
    {
        if (!FmStaffRequests::canRequest($u)) throw new DomainException('Akses ditolak.');
        $c = $this->check($in);
        if (!$c['ok']) return ['ok' => false, 'errors' => $c['errors']];
        $v = $c['vals'];
        $q = $this->db->prepare("SELECT COUNT(*) FROM fm_v2_leaves WHERE user_id = ? AND status = 'pending'");
        $q->execute([(int) $u['id']]);
        if ((int) $q->fetchColumn() >= 10) return ['ok' => false, 'errors' => ['reason' => 'Terlalu banyak permohonan menunggu. Tunggu keputusan owner dahulu.']];
        $q = $this->db->prepare("SELECT COUNT(*) FROM fm_v2_leaves WHERE user_id = ? AND status IN ('pending','approved') AND start_date <= ? AND end_date >= ?");
        $q->execute([(int) $u['id'], $v['end_date'], $v['start_date']]);
        if ((int) $q->fetchColumn() > 0) return ['ok' => false, 'errors' => ['start_date' => 'Tarikh ini bertindih dengan permohonan cuti lain yang masih aktif.']];
        $this->db->prepare('INSERT INTO fm_v2_leaves (user_id, category, start_date, end_date, days, reason) VALUES (?,?,?,?,?,?)')
            ->execute([(int) $u['id'], $v['category'], $v['start_date'], $v['end_date'], $v['days'], $v['reason']]);
        return ['ok' => true, 'id' => (int) $this->db->lastInsertId()];
    }

    /** Owner: semua; staf/admin: sendiri sahaja. @return list<array<string,mixed>> */
    public function list(array $u, string $status = '', int $id = 0, string $search = '', string $month = ''): array
    {
        $w = []; $p = [];
        if (!FmStaffRequests::canDecide($u)) {
            if (!FmStaffRequests::canRequest($u)) throw new DomainException('Akses ditolak.');
            $w[] = 'l.user_id = ?'; $p[] = (int) $u['id'];
            $w[] = "l.status <> 'deleted'";
        } elseif ($id <= 0 && $status !== 'deleted') $w[] = "l.status <> 'deleted'";
        $search = mb_substr(trim($search), 0, 60);
        if ($search !== '') { $like = '%' . addcslashes($search, '%_\\') . '%'; $w[] = '(u.username LIKE ? OR sp.full_name LIKE ?)'; array_push($p, $like, $like); }
        if (isset(FmStaffRequests::STATUSES[$status])) { $w[] = 'l.status = ?'; $p[] = $status; }
        if ($id > 0) { $w[] = 'l.id = ?'; $p[] = $id; }
        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month)) { $w[] = 'l.start_date < ? AND l.end_date >= ?'; $p[] = date('Y-m-d', strtotime($month . '-01 +1 month')); $p[] = $month . '-01'; }
        $q = $this->db->prepare('SELECT l.id, l.user_id, l.category, l.start_date, l.end_date, l.days, l.reason, l.status, l.decision_note, l.created_at, l.decided_at,
                u.username, COALESCE(sp.full_name, u.username) AS full_name, sp.phone, b.name AS branch_name
            FROM fm_v2_leaves l JOIN fm_v2_users u ON u.id = l.user_id LEFT JOIN fm_v2_staff_profiles sp ON sp.user_id = u.id LEFT JOIN fm_v2_branches b ON b.id = u.branch_id'
            . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY l.id DESC LIMIT 300');
        $q->execute($p);
        return $this->withWorkDays($q->fetchAll());
    }

    /** Ganti `days` (hari kalendar semasa hantar) dengan hari BEKERJA ikut jadual semasa staf: hari rehat dan cuti umum tidak dikira. */
    private function withWorkDays(array $rows): array
    {
        if ($rows && !class_exists('FmAttPro') && is_file(__DIR__ . '/attendance.php')) require_once __DIR__ . '/attendance.php';
        if (!$rows || !class_exists('FmAttPro')) return $rows;
        $lo = min(array_map(static fn (array $r): string => (string) $r['start_date'], $rows));
        $hi = max(array_map(static fn (array $r): string => (string) $r['end_date'], $rows));
        $ctx = FmAttPro::leaveCtx($this->db, $lo, date('Y-m-d', strtotime($hi . ' +1 day')));
        foreach ($rows as &$r) $r['days'] = FmAttPro::leaveWorkDays($ctx, (int) $r['user_id'], (string) $r['start_date'], (string) $r['end_date'], (int) $r['days']);
        unset($r);
        return $rows;
    }

    public function find(array $u, int $id): ?array
    {
        return $this->list($u, '', max(1, $id))[0] ?? null;
    }

    /** @return list<array{id:int,name:string}> */
    public function branches(): array
    {
        return $this->db->query('SELECT id, name FROM fm_v2_branches WHERE active = 1 ORDER BY name')->fetchAll();
    }

    /** Kelayakan satu staf untuk satu tahun: kategori => hari. @return array<string,int> */
    public function quota(int $userId, int $year): array
    {
        $q = $this->db->prepare('SELECT category, days FROM fm_v2_leave_quota WHERE user_id = ? AND year = ?');
        $q->execute([$userId, $year]);
        $o = [];
        foreach ($q->fetchAll() as $r) $o[(string) $r['category']] = (int) $r['days'];
        return $o;
    }

    /** Baki = kelayakan - hari diluluskan; boleh negatif. @return array<string,int> */
    public static function balance(array $quota, array $used): array
    {
        $b = [];
        foreach (self::QUOTA_CATS as $c) $b[$c] = ($quota[$c] ?? 0) - ($used[$c] ?? 0);
        return $b;
    }

    /**
     * Owner: semua staf/admin aktif dengan kelayakan, hari digunakan dan baki untuk tahun itu.
     * @return list<array<string,mixed>>
     */
    public function balances(array $u, int $year, string $search = '', int $branch = 0): array
    {
        if (!FmStaffRequests::canQuota($u)) throw new DomainException('Akses ditolak.');
        $w = ["u.role IN ('staff','admin')", 'u.active = 1']; $p = [];
        $search = mb_substr(trim($search), 0, 60);
        if ($search !== '') { $like = '%' . addcslashes($search, '%_\\') . '%'; $w[] = '(u.username LIKE ? OR sp.full_name LIKE ?)'; array_push($p, $like, $like); }
        if ($branch > 0) { $w[] = 'u.branch_id = ?'; $p[] = $branch; }
        $q = $this->db->prepare('SELECT u.id, u.username, COALESCE(sp.full_name, u.username) AS full_name, b.name AS branch_name FROM fm_v2_users u
            LEFT JOIN fm_v2_staff_profiles sp ON sp.user_id = u.id LEFT JOIN fm_v2_branches b ON b.id = u.branch_id WHERE ' . implode(' AND ', $w) . ' ORDER BY full_name LIMIT 1000');
        $q->execute($p);
        $rows = $q->fetchAll();
        $quota = []; $used = [];
        $qq = $this->db->prepare('SELECT user_id, category, days FROM fm_v2_leave_quota WHERE year = ?');
        $qq->execute([$year]);
        foreach ($qq->fetchAll() as $r) $quota[(int) $r['user_id']][(string) $r['category']] = (int) $r['days'];
        $uq = $this->db->prepare("SELECT user_id, category, start_date, end_date, days FROM fm_v2_leaves WHERE status = 'approved' AND start_date >= ? AND start_date < ?");
        $uq->execute([$year . '-01-01', ($year + 1) . '-01-01']);
        foreach ($this->withWorkDays($uq->fetchAll()) as $r) $used[(int) $r['user_id']][(string) $r['category']] = ($used[(int) $r['user_id']][(string) $r['category']] ?? 0) + (int) $r['days'];
        foreach ($rows as &$r) {
            $r['quota'] = $quota[(int) $r['id']] ?? [];
            $r['used'] = $used[(int) $r['id']] ?? [];
            $r['balance'] = self::balance($r['quota'], $r['used']);
        }
        return $rows;
    }

    /** Owner tetapkan kelayakan satu staf. $vals: kategori => hari. @return array{ok:bool,error?:string} */
    public function setQuota(array $u, int $userId, int $year, array $vals): array
    {
        if (!FmStaffRequests::canQuota($u)) throw new DomainException('Akses ditolak.');
        if (($u['role'] ?? null) !== 'owner' && (int) ($u['id'] ?? 0) === $userId) return ['ok' => false, 'error' => 'Management tidak boleh mengubah kelayakan cuti sendiri.'];
        $cur = (int) date('Y');
        if ($year < $cur - 1 || $year > $cur + 1) return ['ok' => false, 'error' => 'Tahun tidak sah.'];
        $q = $this->db->prepare("SELECT COUNT(*) FROM fm_v2_users WHERE id = ? AND role IN ('staff','admin') AND active = 1");
        $q->execute([$userId]);
        if ((int) $q->fetchColumn() !== 1) return ['ok' => false, 'error' => 'Staf tidak dijumpai.'];
        $clean = [];
        foreach (self::QUOTA_CATS as $c) {
            $v = is_string($vals[$c] ?? null) ? trim($vals[$c]) : '';
            if ($v === '') $v = '0';
            if (!ctype_digit($v) || strlen($v) > 3 || (int) $v > self::MAX_QUOTA) return ['ok' => false, 'error' => 'Hari mesti nombor bulat 0 hingga ' . self::MAX_QUOTA . '.'];
            $clean[$c] = (int) $v;
        }
        $ins = $this->db->prepare('INSERT INTO fm_v2_leave_quota (user_id, year, category, days, updated_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE days = VALUES(days), updated_by = VALUES(updated_by)');
        $this->db->beginTransaction();
        try { foreach ($clean as $c => $d) $ins->execute([$userId, $year, $c, $d, (int) $u['id']]); $this->db->commit(); }
        catch (Throwable $e) { $this->db->rollBack(); throw $e; }
        return ['ok' => true];
    }

    /** Hari cuti diluluskan tahun ini (untuk staf sendiri) mengikut kategori, dan bilangan menunggu. @return array{used:array<string,int>,pending:int,quota:array<string,int>} */
    public function summary(array $u, ?int $year = null): array
    {
        $y = $year ?? (int) date('Y');
        $q = $this->db->prepare("SELECT user_id, category, status, start_date, end_date, days FROM fm_v2_leaves WHERE user_id = ? AND start_date >= ? AND start_date < ? AND status IN ('pending','approved')");
        $q->execute([(int) $u['id'], $y . '-01-01', ($y + 1) . '-01-01']);
        $used = []; $pending = 0;
        foreach ($this->withWorkDays($q->fetchAll()) as $r) {
            if ($r['status'] === 'approved') $used[(string) $r['category']] = ($used[(string) $r['category']] ?? 0) + (int) $r['days'];
            else $pending++;
        }
        return ['used' => $used, 'pending' => $pending, 'quota' => $this->quota((int) $u['id'], $y)];
    }

    /** @return array<string,int> */
    public function stats(array $u): array
    {
        if (!FmStaffRequests::canDecide($u)) throw new DomainException('Akses ditolak.');
        $r = $this->db->query("SELECT COALESCE(SUM(status='pending'),0) AS pending, COALESCE(SUM(status='approved' AND start_date <= CURDATE() AND end_date >= CURDATE()),0) AS today,
            COALESCE(SUM(status='approved' AND start_date > CURDATE()),0) AS upcoming FROM fm_v2_leaves")->fetch();
        return array_map('intval', $r ?: []);
    }

    /** Owner edit: kategori, tarikh, sebab untuk permohonan menunggu/diluluskan/ditolak. @return array{ok:bool,errors?:array<string,string>,error?:string} */
    public function edit(array $u, int $id, array $in): array
    {
        if (!FmStaffRequests::canDecide($u)) throw new DomainException('Akses ditolak.');
        $r = $this->find($u, $id);
        if ($r === null) return ['ok' => false, 'error' => 'Permohonan tidak dijumpai.'];
        if (!in_array($r['status'], ['pending', 'approved', 'rejected'], true)) return ['ok' => false, 'error' => 'Permohonan ini tidak boleh diedit.'];
        $c = $this->check($in, null, true);
        if (!$c['ok']) return ['ok' => false, 'errors' => $c['errors'], 'error' => implode(' ', $c['errors'])];
        $v = $c['vals'];
        if (in_array($r['status'], ['pending', 'approved'], true)) {
            $q = $this->db->prepare("SELECT COUNT(*) FROM fm_v2_leaves WHERE user_id = ? AND id <> ? AND status IN ('pending','approved') AND start_date <= ? AND end_date >= ?");
            $q->execute([(int) $r['user_id'], $id, $v['end_date'], $v['start_date']]);
            if ((int) $q->fetchColumn() > 0) return ['ok' => false, 'error' => 'Tarikh ini bertindih dengan permohonan cuti lain yang masih aktif.'];
        }
        $note = 'Diedit oleh ' . ($u['username'] ?? 'owner') . ' ' . date('d/m/Y H:i');
        $q = $this->db->prepare("UPDATE fm_v2_leaves SET category = ?, start_date = ?, end_date = ?, days = ?, reason = ?, decision_note = LEFT(CONCAT_WS(' · ', decision_note, ?), 255) WHERE id = ? AND status = ?");
        $q->execute([$v['category'], $v['start_date'], $v['end_date'], $v['days'], $v['reason'], $note, $id, $r['status']]);
        return ['ok' => true];
    }

    /**
     * Owner: approve | reject (sebab wajib) | delete. Staf: cancel (sendiri, menunggu).
     * @return array{ok:bool,error?:string}
     */
    public function act(array $u, int $id, string $action, string $note = ''): array
    {
        $r = $this->find($u, $id);
        if ($r === null) return ['ok' => false, 'error' => 'Permohonan tidak dijumpai.'];
        $note = mb_substr(trim($note), 0, 255);
        $owner = FmStaffRequests::canDecide($u) && !FmStaffRequests::ownRecord($u, $r);
        [$from, $sql, $params] = match (true) {
            $action === 'cancel' && !FmStaffRequests::canDecide($u) && (int) $r['user_id'] === (int) $u['id'] => ['pending', "status = 'cancelled'", []],
            $action === 'approve' && $owner => ['pending', "status = 'approved', decided_by = ?, decided_at = NOW(), decision_note = ?", [(int) $u['id'], $note ?: null]],
            $action === 'reject' && $owner => ['pending', "status = 'rejected', decided_by = ?, decided_at = NOW(), decision_note = ?", [(int) $u['id'], $note ?: null]],
            $action === 'delete' && $owner && in_array($r['status'], ['pending', 'approved', 'rejected', 'cancelled'], true) => [(string) $r['status'], "status = 'deleted', decision_note = LEFT(CONCAT_WS(' · ', decision_note, ?), 255)", ['Dipadam oleh ' . ($u['username'] ?? 'owner') . ' ' . date('d/m/Y H:i') . ($note !== '' ? ': ' . $note : '')]],
            default => [null, '', []],
        };
        if ($from === null) return ['ok' => false, 'error' => 'Tindakan tidak dibenarkan.'];
        if ($action === 'reject' && $note === '') return ['ok' => false, 'error' => 'Nyatakan sebab tolak.'];
        $q = $this->db->prepare("UPDATE fm_v2_leaves SET {$sql} WHERE id = ? AND status = ?");
        $q->execute([...$params, $id, $from]);
        if ($q->rowCount() === 1 && in_array($action, ['approve', 'reject', 'delete'], true)) FmStaffRequests::audit($this->db, $u, 'cuti_' . $action, 'CUTI-' . $id, ['approve' => 'Lulus', 'reject' => 'Tolak', 'delete' => 'Padam'][$action] . ' cuti ' . (string) ($r['full_name'] ?? $r['username'] ?? ''));
        return $q->rowCount() === 1 ? ['ok' => true] : ['ok' => false, 'error' => 'Status permohonan sudah berubah.'];
    }
}

/**
 * V2.70 Aduan staf. Staf/admin hanya nampak aduan sendiri; HANYA owner nampak semua aduan dan nama pengadu.
 * Pertanyaan bukan-owner tidak pernah memilih nama/profil pengadu lain.
 */
final class FmComplaints
{
    public const STATUSES = ['new' => 'Baru', 'read' => 'Dibaca', 'done' => 'Selesai'];
    public const PILL = ['new' => 'pending', 'read' => 'paid', 'done' => 'approved'];
    public const FILE_MAX = 6291456;
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'application/pdf' => 'pdf'];

    public function __construct(private PDO $db) {}

    public static function no(array $r): string { return 'ADU-' . str_pad((string) $r['id'], 4, '0', STR_PAD_LEFT); }

    public static function dir(): string
    {
        return (defined('FM_RUNTIME_DIR') ? FM_RUNTIME_DIR : dirname(__DIR__) . '/private') . '/uploads/complaints';
    }

    /** @return array{ok:bool,errors:array<string,string>,subject:string,message:string} */
    public function check(array $in): array
    {
        $subject = mb_substr(trim((string) ($in['subject'] ?? '')), 0, 120);
        $message = mb_substr(trim((string) ($in['message'] ?? '')), 0, 3000);
        $e = [];
        if (mb_strlen($subject) < 3) $e['subject'] = 'Tulis subjek (sekurang-kurangnya 3 huruf).';
        if (mb_strlen($message) < 10) $e['message'] = 'Tulis butiran aduan (sekurang-kurangnya 10 huruf).';
        return ['ok' => !$e, 'errors' => $e, 'subject' => $subject, 'message' => $message];
    }

    /** Simpan lampiran (jpg/png/gif/pdf, maks 6 MB) ikut jenis sebenar fail. @return array{name:?string,error:?string} */
    public static function storeFile(?array $file): array
    {
        $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($file === null || $err === UPLOAD_ERR_NO_FILE) return ['name' => null, 'error' => null];
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || (int) ($file['size'] ?? 0) > self::FILE_MAX) return ['name' => null, 'error' => 'Fail terlalu besar (maks 6 MB).'];
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($err !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) return ['name' => null, 'error' => 'Muat naik gagal. Cuba lagi.'];
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!isset(self::TYPES[$mime])) return ['name' => null, 'error' => 'Lampiran mesti JPG, GIF, PNG atau PDF.'];
        if ($mime !== 'application/pdf') {
            $info = @getimagesize($tmp);
            if (!is_array($info) || ($info['mime'] ?? '') !== $mime || $info[0] < 1 || $info[1] < 1 || $info[0] > 12000 || $info[1] > 12000) return ['name' => null, 'error' => 'Gambar tidak sah.'];
        }
        $dir = self::dir();
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Cannot create complaint dir');
        if (is_link($dir)) throw new RuntimeException('Unsafe complaint dir');
        $name = bin2hex(random_bytes(16)) . '.' . self::TYPES[$mime];
        if (!move_uploaded_file($tmp, $dir . '/' . $name)) throw new RuntimeException('Cannot store attachment');
        chmod($dir . '/' . $name, 0600);
        return ['name' => $name, 'error' => null];
    }

    /** @param array<string,mixed>|null $file @return array{ok:bool,id?:int,errors?:array<string,string>} */
    public function submit(array $u, array $in, ?array $file): array
    {
        if (!FmStaffRequests::canRequest($u)) throw new DomainException('Akses ditolak.');
        $c = $this->check($in);
        $att = ['name' => null, 'error' => null];
        if ($c['ok']) {
            $att = self::storeFile($file);
            if ($att['error'] !== null) $c['errors']['attachment'] = $att['error'];
        }
        if ($c['errors']) { if ($att['name'] !== null) @unlink(self::dir() . '/' . $att['name']); return ['ok' => false, 'errors' => $c['errors']]; }
        $q = $this->db->prepare("SELECT COUNT(*) FROM fm_v2_complaints WHERE user_id = ? AND created_at > (NOW() - INTERVAL 1 DAY)");
        $q->execute([(int) $u['id']]);
        if ((int) $q->fetchColumn() >= 5) { if ($att['name'] !== null) @unlink(self::dir() . '/' . $att['name']); return ['ok' => false, 'errors' => ['subject' => 'Had 5 aduan sehari dicapai. Cuba esok.']]; }
        $this->db->prepare('INSERT INTO fm_v2_complaints (user_id, subject, message, attachment) VALUES (?,?,?,?)')->execute([(int) $u['id'], $c['subject'], $c['message'], $att['name']]);
        return ['ok' => true, 'id' => (int) $this->db->lastInsertId()];
    }

    /**
     * Owner: semua aduan + nama pengadu. Lain-lain: aduan sendiri sahaja, tanpa lajur nama.
     * @return list<array<string,mixed>>
     */
    public function list(array $u, string $status = '', int $id = 0, string $search = ''): array
    {
        $owner = FmStaffRequests::canDecide($u);
        if (!$owner && !FmStaffRequests::canRequest($u)) throw new DomainException('Akses ditolak.');
        $w = []; $p = [];
        if (!$owner) { $w[] = 'c.user_id = ?'; $p[] = (int) $u['id']; }
        if (isset(self::STATUSES[$status])) { $w[] = 'c.status = ?'; $p[] = $status; }
        if ($id > 0) { $w[] = 'c.id = ?'; $p[] = $id; }
        $search = mb_substr(trim($search), 0, 60);
        if ($owner && $search !== '') { $like = '%' . addcslashes($search, '%_\\') . '%'; $w[] = '(c.subject LIKE ? OR u.username LIKE ? OR sp.full_name LIKE ?)'; array_push($p, $like, $like, $like); }
        $cols = 'c.id, c.subject, c.message, c.attachment, c.status, c.owner_note, c.handled_at, c.created_at';
        $sql = $owner
            ? "SELECT {$cols}, c.user_id, COALESCE(sp.full_name, u.username) AS full_name, b.name AS branch_name FROM fm_v2_complaints c JOIN fm_v2_users u ON u.id = c.user_id LEFT JOIN fm_v2_staff_profiles sp ON sp.user_id = u.id LEFT JOIN fm_v2_branches b ON b.id = u.branch_id"
            : "SELECT {$cols} FROM fm_v2_complaints c";
        $q = $this->db->prepare($sql . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY c.id DESC LIMIT 300');
        $q->execute($p);
        return $q->fetchAll();
    }

    public function find(array $u, int $id): ?array { return $this->list($u, '', max(1, $id))[0] ?? null; }

    /** @return array<string,int> */
    public function stats(array $u): array
    {
        if (!FmStaffRequests::canDecide($u)) throw new DomainException('Akses ditolak.');
        $r = $this->db->query("SELECT COALESCE(SUM(status='new'),0) AS new, COALESCE(SUM(status='read'),0) AS `read`, COALESCE(SUM(status='done'),0) AS done, COUNT(*) AS total FROM fm_v2_complaints")->fetch();
        return array_map('intval', $r ?: []);
    }

    /** Fail lampiran: owner atau pemilik aduan sahaja. @return array{path:string,mime:string}|null */
    public function file(array $u, int $id): ?array
    {
        $r = $this->find($u, $id);
        $name = (string) ($r['attachment'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|gif|pdf)$/', $name, $m)) return null;
        $path = self::dir() . '/' . $name;
        if (!is_file($path) || is_link($path)) return null;
        return ['path' => $path, 'mime' => array_search($m[1], self::TYPES, true) ?: 'application/octet-stream'];
    }

    /** Owner sahaja: tukar status ('read'|'done') dengan balasan pilihan. @return array{ok:bool,error?:string} */
    public function act(array $u, int $id, string $status, string $note = ''): array
    {
        if (!FmStaffRequests::canDecide($u)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (!in_array($status, ['read', 'done'], true)) return ['ok' => false, 'error' => 'Tindakan tidak sah.'];
        $own = $this->db->prepare('SELECT user_id FROM fm_v2_complaints WHERE id = ?');
        $own->execute([$id]);
        $ou = $own->fetchColumn();
        if ($ou !== false && ($u['role'] ?? null) !== 'owner' && (int) $ou === (int) $u['id']) return ['ok' => false, 'error' => 'Aduan sendiri tidak boleh diurus sendiri.'];
        $q = $this->db->prepare('UPDATE fm_v2_complaints SET status = ?, owner_note = COALESCE(NULLIF(?, \'\'), owner_note), handled_by = ?, handled_at = NOW() WHERE id = ?');
        $q->execute([$status, mb_substr(trim($note), 0, 500), (int) $u['id'], $id]);
        $ok = $this->db->prepare('SELECT COUNT(*) FROM fm_v2_complaints WHERE id = ?');
        $ok->execute([$id]);
        if ((int) $ok->fetchColumn() !== 1) return ['ok' => false, 'error' => 'Aduan tidak dijumpai.'];
        FmStaffRequests::audit($this->db, $u, 'aduan_' . $status, 'ADU-' . $id, ($status === 'done' ? 'Aduan selesai' : 'Aduan dibaca'));
        return ['ok' => true];
    }
}

/** V2.106 Point juruteknik bulanan, mengikut formula sistem lama (cal_komisen_new.php). Tiada komisen RM. */
final class FmStaffPoints
{
    /** Special case: slug => [label, kata kunci (huruf kecil), min RM, jualan RM >=, point >=, point bawah]. Susunan = keutamaan padanan. */
    public const SPECIAL = [
        'liftwater' => ['Lift Upper Glass Water Damage', ['lift upper glass water damage'], 0, 140, 2, 1],
        'lift' => ['Lift Upper Glass', ['lift upper glass'], 100, 400, 3, 2],
        'subic' => ['Sub IC', ['sub ic'], 0, 20, 1, 0],
        'subglass' => ['Sub Glass', ['sub glass'], 0, 0, 1, 1],
        'ic' => ['Integrated Circuit', ['integrated circuit', 'big ic'], 0, 300, 5, 2],
        'ipad' => ['iPad', ['ipad'], 0, 400, 3, 2],
        'water' => ['Water Damage', ['water damage'], 0, 100, 2, 1],
        'body' => ['Change Body iPhone', ['change body'], 0, 400, 3, 2],
        'short' => ['Small Shorting', ['small shorting'], 0, 50, 2, 0],
        'glass' => ['Change Glass', ['change glass'], 0, 400, 3, 2],
        'frp' => ['FRP Software', ['frp'], 0, 100, 2, 1],
        'upah' => ['Upah Pasang', ['upah pasang'], 0, 60, 2, 1],
        'format' => ['Format / Forget Passcode / Gmail', ['format', 'forget passcode', 'gmail'], 0, 80, 2, 0],
        'battery' => ['Battery Health', ['battery health'], 0, 250, 3, 0],
    ];

    /** @return array<string,int> nilai asal special case: sc_<slug>_min|thr|hi|lo. */
    private static function scDefaults(): array
    {
        $o = [];
        foreach (self::SPECIAL as $k => [, , $min, $thr, $hi, $lo]) {
            $o["sc_{$k}_min"] = $min; $o["sc_{$k}_thr"] = $thr; $o["sc_{$k}_hi"] = $hi; $o["sc_{$k}_lo"] = $lo;
        }
        return $o;
    }

    /** Nilai asal formula (sistem lama + jadual komisen). Boleh diubah owner di Tetapan > Point & komisen (fm_v2_settings 'pr:<kunci>'). */
    public const DEFAULTS = [
        'mid_min' => 10, 't2_min' => 200, 't3_min' => 400, 'p1' => 1, 'p2' => 2, 'p3' => 3,
        'ref1_max' => 199, 'ref1' => 1, 'ref2_max' => 299, 'ref2' => 2, 'ref3_max' => 599, 'ref3' => 5, 'ref4' => 3,
        'lama_free' => 6, 'lama_list' => '7,15,24,34', 'lama_step' => 10, 'baru_free' => 7, 'baru_step' => 7,
    ];

    /** @return array<string,int|string> */
    public static function defaults(): array
    {
        return self::DEFAULTS + self::scDefaults();
    }

    /** Special case tambahan owner: senarai [label, kata kunci (koma), min, thr, hi, lo] dalam fm_v2_settings 'pr:custom' (JSON). */
    public static function customList(?PDO $db): array
    {
        if ($db === null) {
            return [];
        }
        try {
            $st = $db->prepare("SELECT value FROM fm_v2_settings WHERE name = 'pr:custom'");
            $st->execute();
            $j = json_decode((string) ($st->fetchColumn() ?: '[]'), true);
        } catch (\Throwable $e) {
            return [];
        }
        return is_array($j) ? array_values(array_filter($j, 'is_array')) : [];
    }

    /** Sahkan baris special case baru dari borang (cu_label[] dll). Nama kosong = dibuang. @return array{ok:bool,list:list<array<string,mixed>>,error:string} */
    public static function validateCustom(array $post): array
    {
        $out = [];
        $labels = is_array($post['cu_label'] ?? null) ? $post['cu_label'] : [];
        foreach ($labels as $i => $label) {
            $label = trim((string) $label);
            if ($label === '') {
                continue;
            }
            $kw = array_values(array_filter(array_map(static fn ($w) => mb_strtolower(trim($w)), explode(',', (string) ($post['cu_kw'][$i] ?? '')))));
            if (mb_strlen($label) > 60 || $kw === [] || mb_strlen(implode(',', $kw)) > 120) {
                return ['ok' => false, 'list' => [], 'error' => 'Special case baru "' . mb_substr($label, 0, 30) . '": isi kata kunci (dipisah koma, maksimum 120 aksara).'];
            }
            $row = ['label' => $label, 'kw' => $kw];
            foreach (['min', 'thr', 'hi', 'lo'] as $p) {
                $v = trim((string) ($post['cu_' . $p][$i] ?? ''));
                if (preg_match('/^\d{1,6}$/D', $v) !== 1) {
                    return ['ok' => false, 'list' => [], 'error' => 'Special case baru "' . mb_substr($label, 0, 30) . '": nilai mesti nombor bulat.'];
                }
                $row[$p] = (int) $v;
            }
            $out[] = $row;
        }
        if (count($out) > 30) {
            return ['ok' => false, 'list' => [], 'error' => 'Maksimum 30 special case tambahan.'];
        }
        return ['ok' => true, 'list' => $out, 'error' => ''];
    }

    public static function saveCustom(PDO $db, array $list): void
    {
        $db->prepare('INSERT INTO fm_v2_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')->execute(['pr:custom', json_encode($list, JSON_UNESCAPED_UNICODE)]);
    }

    /** @return array<string,int|string> nilai semasa = asal ditimpa tetapan owner. */
    public static function rules(?PDO $db = null): array
    {
        $r = self::defaults();
        if ($db !== null) {
            try {
                foreach ($db->query("SELECT name, value FROM fm_v2_settings WHERE name LIKE 'pr:%'")->fetchAll() as $x) {
                    $k = substr((string) $x['name'], 3);
                    if (array_key_exists($k, $r)) {
                        $r[$k] = is_int($r[$k]) ? (int) $x['value'] : (string) $x['value'];
                    }
                }
            } catch (\Throwable $e) {
                // jadual tetapan belum ada: guna nilai asal
            }
            $r['custom'] = self::customList($db);
        }
        return $r;
    }

    /** Sahkan input borang Tetapan. @return array{ok:bool,values:array<string,int|string>,error:string} */
    public static function validate(array $in): array
    {
        $out = [];
        foreach (self::defaults() as $k => $d) {
            $v = isset($in[$k]) && is_string($in[$k]) ? trim($in[$k]) : '';
            if (is_int($d)) {
                if (preg_match('/^\d{1,6}$/D', $v) !== 1) {
                    return ['ok' => false, 'values' => [], 'error' => 'Semak nilai "' . $k . '": nombor bulat 0 hingga 999999.'];
                }
                $out[$k] = (int) $v;
            } else {
                if (preg_match('/^\d{1,6}(,\d{1,6}){0,19}$/D', $v) !== 1) {
                    return ['ok' => false, 'values' => [], 'error' => 'Senarai komisen: nombor dipisahkan koma, contoh 7,15,24,34.'];
                }
                $nums = array_map('intval', explode(',', $v));
                $sorted = $nums;
                sort($sorted);
                if ($sorted !== $nums) {
                    return ['ok' => false, 'values' => [], 'error' => 'Senarai komisen mesti menaik.'];
                }
                $out[$k] = implode(',', $nums);
            }
        }
        if (!($out['mid_min'] < $out['t2_min'] && $out['t2_min'] < $out['t3_min'])) {
            return ['ok' => false, 'values' => [], 'error' => 'Paras jualan mesti menaik: minimum < paras 2 < paras 3.'];
        }
        if (!($out['ref1_max'] < $out['ref2_max'] && $out['ref2_max'] < $out['ref3_max'])) {
            return ['ok' => false, 'values' => [], 'error' => 'Paras refund mesti menaik.'];
        }
        return ['ok' => true, 'values' => $out, 'error' => ''];
    }

    public static function saveRules(PDO $db, array $values): void
    {
        $st = $db->prepare('INSERT INTO fm_v2_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)');
        foreach ($values as $k => $v) {
            $st->execute(['pr:' . $k, (string) $v]);
        }
    }

    public static function resetRules(PDO $db): void
    {
        $db->exec("DELETE FROM fm_v2_settings WHERE name LIKE 'pr:%'");
    }

    /** Point satu tiket Complete. $sale = RM (alat + upah), $text = kerosakan + pakej, $model = model peranti. */
    public static function ticket(float $sale, string $text, string $model, ?array $R = null): int
    {
        $R ??= self::defaults();
        $t = mb_strtolower($text);
        $has = static fn (string $k): bool => str_contains($t, $k);
        if ($sale < $R['mid_min']) {
            return 0;
        }
        foreach ((array) ($R['custom'] ?? []) as $c) {
            foreach ((array) ($c['kw'] ?? []) as $w) {
                if ($w !== '' && $has((string) $w)) {
                    return $sale < (int) $c['min'] ? 0 : (int) ($sale >= (int) $c['thr'] ? $c['hi'] : $c['lo']);
                }
            }
        }
        foreach (self::SPECIAL as $k => [, $words]) {
            foreach ($words as $w) {
                if ($has($w)) {
                    if ($sale < $R["sc_{$k}_min"]) {
                        return 0;
                    }
                    return (int) ($sale >= $R["sc_{$k}_thr"] ? $R["sc_{$k}_hi"] : $R["sc_{$k}_lo"]);
                }
            }
        }
        if ($sale >= $R['t3_min']) {
            return (int) $R['p3'];
        }
        if ($sale >= $R['t2_min']) {
            return (int) $R['p2'];
        }
        return (int) $R['p1'];
    }

    /** Tolak point untuk refund (RM), ikut paras dalam tetapan. */
    public static function refund(float $refundRm, ?array $R = null): int
    {
        $R ??= self::DEFAULTS;
        $s = abs($refundRm);
        if ($s < 1) {
            return 0;
        }
        if ($s <= $R['ref1_max']) {
            return -(int) $R['ref1'];
        }
        if ($s <= $R['ref2_max']) {
            return -(int) $R['ref2'];
        }
        if ($s <= $R['ref3_max']) {
            return -(int) $R['ref3'];
        }
        return -(int) $R['ref4'];
    }

    /** Waranti tambahan tidak lagi memberi point (dibuang dari Tetapan atas permintaan owner). */
    public static function warranty(int $extraSen, ?array $R = null): int
    {
        return 0;
    }

    public const LEVELS = ['lama' => 'Tahap 1', 'baru' => 'Tahap 2'];

    /**
     * Komisen RM satu hari ikut jumlah point hari itu (jumlah terkumpul, bukan setiap point).
     * Tahap 1: 6 point pertama wajib; 7=RM7, 8=RM15, 9=RM24, 10=RM34, kemudian +RM10 setiap point (nilai boleh diubah di Tetapan).
     * Tahap 2: 7 point pertama wajib; 8=RM7, kemudian +RM7 setiap point.
     */
    public static function commission(int $dayPts, string $level, ?array $R = null): int
    {
        $R ??= self::DEFAULTS;
        if ($level === 'baru') {
            $n = $dayPts - (int) $R['baru_free'];
            return $n >= 1 ? $n * (int) $R['baru_step'] : 0;
        }
        $n = $dayPts - (int) $R['lama_free'];
        if ($n < 1) {
            return 0;
        }
        $list = array_map('intval', explode(',', (string) $R['lama_list']));
        if ($n <= count($list)) {
            return $list[$n - 1];
        }
        return (int) end($list) + (int) $R['lama_step'] * ($n - count($list));
    }

    /** @return array<int,string> user_id => 'baru' (selain itu 'lama'), disimpan dalam fm_v2_settings 'tech_level:<id>'. */
    public static function levels(PDO $db): array
    {
        $o = [];
        foreach ($db->query("SELECT name, value FROM fm_v2_settings WHERE name LIKE 'tech\\_level:%'")->fetchAll() as $r) {
            $o[(int) substr((string) $r['name'], 11)] = $r['value'] === 'baru' ? 'baru' : 'lama';
        }
        return $o;
    }

    public static function setLevel(PDO $db, int $userId, string $level): void
    {
        $name = 'tech_level:' . $userId;
        if ($level === 'baru') {
            $db->prepare('INSERT INTO fm_v2_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')->execute([$name, 'baru']);
        } else {
            $db->prepare('DELETE FROM fm_v2_settings WHERE name = ?')->execute([$name]);
        }
    }

    /** @return array<int,array{pts:int,done:int,neg:int,rm:int}> user_id => ringkasan bulan $ym (YYYY-MM). */
    public static function month(PDO $db, string $ym): array
    {
        $start = $ym . '-01 00:00:00';
        $end = date('Y-m-d H:i:s', strtotime($start . ' +1 month'));
        $R = self::rules($db);
        $out = [];
        $days = [];
        $q = $db->prepare("SELECT r.assigned_to, DATE(pay.last_paid) AS d, r.device_model, r.issue, sp.name AS pkg, r.warranty_extra_sen,
                COALESCE((SELECT SUM(rp.qty * rp.unit_price_sen) FROM fm_v2_repair_parts rp WHERE rp.repair_id = r.id), 0) + r.labour_sen AS sale_sen
            FROM fm_v2_repairs r LEFT JOIN fm_v2_service_packages sp ON sp.id = r.package_id
            JOIN (SELECT repair_id, SUM(CASE WHEN type = 'refund' THEN -amount_sen ELSE amount_sen END) AS paid_sen, MAX(CASE WHEN type <> 'refund' THEN created_at END) AS last_paid FROM fm_v2_repair_payments GROUP BY repair_id) pay ON pay.repair_id = r.id
            WHERE r.status <> 'cancelled' AND pay.paid_sen > 0 AND pay.paid_sen >= COALESCE((SELECT SUM(rp2.qty * rp2.unit_price_sen) FROM fm_v2_repair_parts rp2 WHERE rp2.repair_id = r.id), 0) + r.labour_sen + r.warranty_extra_sen AND r.assigned_to IS NOT NULL AND pay.last_paid >= ? AND pay.last_paid < ?");
        $q->execute([$start, $end]);
        foreach ($q->fetchAll() as $r) {
            $u = (int) $r['assigned_to'];
            $out[$u] ??= ['pts' => 0, 'done' => 0, 'neg' => 0];
            $pt = self::ticket(((int) $r['sale_sen']) / 100, (string) $r['issue'] . ' ' . (string) ($r['pkg'] ?? ''), (string) $r['device_model'], $R) + self::warranty((int) $r['warranty_extra_sen'], $R);
            $out[$u]['pts'] += $pt;
            $days[$u][(string) $r['d']] = ($days[$u][(string) $r['d']] ?? 0) + $pt;
            $out[$u]['done']++;
        }
        $q = $db->prepare("SELECT r.assigned_to, DATE(p.created_at) AS d, SUM(p.amount_sen) AS sen FROM fm_v2_repair_payments p JOIN fm_v2_repairs r ON r.id = p.repair_id
            WHERE p.type = 'refund' AND r.assigned_to IS NOT NULL AND p.created_at >= ? AND p.created_at < ? GROUP BY p.id, r.assigned_to, DATE(p.created_at)");
        $q->execute([$start, $end]);
        foreach ($q->fetchAll() as $r) {
            $u = (int) $r['assigned_to'];
            $out[$u] ??= ['pts' => 0, 'done' => 0, 'neg' => 0];
            $pt = self::refund(((int) $r['sen']) / 100, $R);
            $out[$u]['pts'] += $pt;
            $days[$u][(string) $r['d']] = ($days[$u][(string) $r['d']] ?? 0) + $pt;
            $out[$u]['neg']++;
        }
        $lv = self::levels($db);
        foreach ($out as $u => &$o) {
            $o['rm'] = 0;
            foreach ($days[$u] ?? [] as $dayPts) {
                $o['rm'] += self::commission((int) $dayPts, $lv[$u] ?? 'lama', $R);
            }
        }
        unset($o);
        return $out;
    }

    /**
     * V2.119 Butiran sebulan seorang tech, dikumpul ikut hari: tiket Diambil (point), refund, komisen harian, jualan Opay.
     * @return array<string,array{d:string,pts:int,rm:int,done:int,neg:int,tickets:list<array{no:string,model:string,pt:int}>,opay_n:int,opay_sen:int,sp:int,wp:int,rp:int,sale_sen:int,acc_pts:int,acc_rm:float,hydro_pcs:int,hydro_rm:int}>
     */
    public static function days(PDO $db, int $userId, string $ym): array
    {
        $start = $ym . '-01 00:00:00';
        $end = date('Y-m-d H:i:s', strtotime($start . ' +1 month'));
        $R = self::rules($db);
        $lvl = self::levels($db)[$userId] ?? 'lama';
        $out = [];
        $day = static function (array &$o, string $d): void {
            $o[$d] ??= ['d' => $d, 'pts' => 0, 'rm' => 0, 'done' => 0, 'neg' => 0, 'tickets' => [], 'opay_n' => 0, 'opay_sen' => 0, 'sp' => 0, 'wp' => 0, 'rp' => 0, 'sale_sen' => 0, 'acc_pts' => 0, 'acc_rm' => 0.0, 'hydro_pcs' => 0, 'hydro_rm' => 0];
        };
        $q = $db->prepare("SELECT r.ticket_no, DATE(pay.last_paid) AS d, r.device_model, r.issue, sp.name AS pkg, r.warranty_extra_sen,
                COALESCE((SELECT SUM(rp.qty * rp.unit_price_sen) FROM fm_v2_repair_parts rp WHERE rp.repair_id = r.id), 0) + r.labour_sen AS sale_sen
            FROM fm_v2_repairs r LEFT JOIN fm_v2_service_packages sp ON sp.id = r.package_id
            JOIN (SELECT repair_id, SUM(CASE WHEN type = 'refund' THEN -amount_sen ELSE amount_sen END) AS paid_sen, MAX(CASE WHEN type <> 'refund' THEN created_at END) AS last_paid FROM fm_v2_repair_payments GROUP BY repair_id) pay ON pay.repair_id = r.id
            WHERE r.status <> 'cancelled' AND pay.paid_sen > 0 AND pay.paid_sen >= COALESCE((SELECT SUM(rp2.qty * rp2.unit_price_sen) FROM fm_v2_repair_parts rp2 WHERE rp2.repair_id = r.id), 0) + r.labour_sen + r.warranty_extra_sen AND r.assigned_to = ? AND pay.last_paid >= ? AND pay.last_paid < ? ORDER BY pay.last_paid");
        $q->execute([$userId, $start, $end]);
        foreach ($q->fetchAll() as $r) {
            $d = (string) $r['d'];
            $day($out, $d);
            $tpt = self::ticket(((int) $r['sale_sen']) / 100, (string) $r['issue'] . ' ' . (string) ($r['pkg'] ?? ''), (string) $r['device_model'], $R);
            $wpt = self::warranty((int) $r['warranty_extra_sen'], $R);
            $pt = $tpt + $wpt;
            $out[$d]['pts'] += $pt;
            $out[$d]['sp'] += $tpt;
            $out[$d]['wp'] += $wpt;
            $out[$d]['sale_sen'] += (int) $r['sale_sen'];
            $out[$d]['done']++;
            $out[$d]['tickets'][] = ['no' => (string) $r['ticket_no'], 'model' => (string) $r['device_model'], 'pt' => $pt];
        }
        $q = $db->prepare("SELECT DATE(p.created_at) AS d, SUM(p.amount_sen) AS sen FROM fm_v2_repair_payments p JOIN fm_v2_repairs r ON r.id = p.repair_id
            WHERE p.type = 'refund' AND r.assigned_to = ? AND p.created_at >= ? AND p.created_at < ? GROUP BY p.id, DATE(p.created_at)");
        $q->execute([$userId, $start, $end]);
        foreach ($q->fetchAll() as $r) {
            $d = (string) $r['d'];
            $day($out, $d);
            $rpt = self::refund(((int) $r['sen']) / 100, $R);
            $out[$d]['pts'] += $rpt;
            $out[$d]['rp'] += $rpt;
            $out[$d]['neg']++;
        }
        $q = $db->prepare("SELECT DATE(created_at) AS d, COUNT(*) AS n, COALESCE(SUM(total_sen), 0) AS sen FROM fm_v2_sales WHERE created_by = ? AND status = 'paid' AND created_at >= ? AND created_at < ? GROUP BY DATE(created_at)");
        $q->execute([$userId, $start, $end]);
        foreach ($q->fetchAll() as $r) {
            $d = (string) $r['d'];
            $day($out, $d);
            $out[$d]['opay_n'] = (int) $r['n'];
            $out[$d]['opay_sen'] = (int) $r['sen'];
        }
        // Opay: semua item selain hydrogel = 1 point setiap unit dijual pada harga >= harga paparan item (kurang = 0); komisen RM0.50/point.
        // Hydrogel (nama mengandungi "hydrogel") = RM1 bagi setiap RM10 jualan hari itu.
        $q = $db->prepare("SELECT DATE(s.created_at) AS d, si.qty, si.unit_price_sen, si.name, it.price_sen AS list_sen, it.category
            FROM fm_v2_sale_items si JOIN fm_v2_sales s ON s.id = si.sale_id LEFT JOIN fm_v2_parts p ON p.id = si.part_id LEFT JOIN fm_v2_items it ON it.id = p.item_id
            WHERE s.created_by = ? AND s.status = 'paid' AND s.created_at >= ? AND s.created_at < ?");
        $q->execute([$userId, $start, $end]);
        $hydroSen = [];
        foreach ($q->fetchAll() as $r) {
            $d = (string) $r['d'];
            $day($out, $d);
            if (stripos((string) $r['name'], 'hydrogel') !== false) {
                $out[$d]['hydro_pcs'] += (int) $r['qty'];
                $hydroSen[$d] = ($hydroSen[$d] ?? 0) + (int) $r['qty'] * (int) $r['unit_price_sen'];
            } elseif ((int) $r['unit_price_sen'] >= (int) ($r['list_sen'] ?? 0)) {
                $out[$d]['acc_pts'] += (int) $r['qty'];
            }
        }
        foreach ($out as $d => &$o) {
            $o['rm'] = self::commission((int) $o['pts'], $lvl, $R);
            $o['acc_rm'] = $o['acc_pts'] * 0.5;
            $o['hydro_rm'] = intdiv((int) ($hydroSen[$d] ?? 0), 1000);
        }
        unset($o);
        krsort($out);
        return $out;
    }

    /**
     * V2.123 Butiran satu hari seorang tech: tiket Invois dibayar (10 setiap halaman) + jualan Opay hari itu.
     * @return array{tickets:list<array<string,mixed>>,total:int,pages:int,page:int,opay:list<array<string,mixed>>}
     */
    public static function dayDetail(PDO $db, int $userId, string $date, int $page = 1, int $per = 10): array
    {
        $start = $date . ' 00:00:00';
        $end = date('Y-m-d H:i:s', strtotime($start . ' +1 day'));
        $R = self::rules($db);
        $from = "FROM fm_v2_repairs r LEFT JOIN fm_v2_service_packages sp ON sp.id = r.package_id
            JOIN (SELECT repair_id, SUM(CASE WHEN type = 'refund' THEN -amount_sen ELSE amount_sen END) AS paid_sen, MAX(CASE WHEN type <> 'refund' THEN created_at END) AS last_paid FROM fm_v2_repair_payments GROUP BY repair_id) pay ON pay.repair_id = r.id
            WHERE r.status <> 'cancelled' AND pay.paid_sen > 0 AND pay.paid_sen >= COALESCE((SELECT SUM(rp2.qty * rp2.unit_price_sen) FROM fm_v2_repair_parts rp2 WHERE rp2.repair_id = r.id), 0) + r.labour_sen + r.warranty_extra_sen
            AND r.assigned_to = ? AND pay.last_paid >= ? AND pay.last_paid < ?";
        $c = $db->prepare('SELECT COUNT(*) ' . $from);
        $c->execute([$userId, $start, $end]);
        $total = (int) $c->fetchColumn();
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($page, $pages));
        $q = $db->prepare("SELECT r.id, r.ticket_no, r.customer_name, r.customer_phone, r.device_brand, r.device_model, r.issue, r.status, r.labour_sen, r.created_at, r.customer_note, pay.last_paid AS paid_at, (SELECT pn.note FROM fm_v2_repair_payments pn WHERE pn.repair_id = r.id AND pn.type <> 'refund' ORDER BY pn.id DESC LIMIT 1) AS pay_note, sp.name AS pkg, r.warranty_extra_sen, pay.last_paid,
                COALESCE((SELECT SUM(rp.qty * rp.unit_price_sen) FROM fm_v2_repair_parts rp WHERE rp.repair_id = r.id), 0) + r.labour_sen AS sale_sen {$from}
            ORDER BY pay.last_paid, r.id LIMIT " . (int) $per . ' OFFSET ' . (($page - 1) * (int) $per));
        $q->execute([$userId, $start, $end]);
        $tickets = [];
        foreach ($q->fetchAll() as $r) {
            $tp = self::ticket(((int) $r['sale_sen']) / 100, (string) $r['issue'] . ' ' . (string) ($r['pkg'] ?? ''), (string) $r['device_model'], $R);
            $tickets[(int) $r['id']] = ['id' => (int) $r['id'], 'no' => (string) $r['ticket_no'], 'customer' => (string) $r['customer_name'], 'phone' => (string) $r['customer_phone'], 'brand' => (string) $r['device_brand'],
                'issue' => (string) $r['issue'], 'fault' => trim((string) ($r['pkg'] ?? '') !== '' ? ((string) $r['pkg'] . ((string) $r['issue'] !== '' ? ' · ' . (string) $r['issue'] : '')) : (string) $r['issue']), 'model' => (string) $r['device_model'], 'status' => (string) $r['status'], 'labour_sen' => (int) $r['labour_sen'], 'at' => (string) $r['created_at'], 'paid_at' => (string) $r['paid_at'], 'cnote' => (string) ($r['customer_note'] ?? ''), 'pnote' => (string) ($r['pay_note'] ?? ''), 'pkg' => (string) ($r['pkg'] ?? ''),
                'sale_sen' => (int) $r['sale_sen'], 'pt' => $tp, 'wpt' => self::warranty((int) $r['warranty_extra_sen'], $R), 'parts' => []];
        }
        if ($tickets) {
            $ids = array_keys($tickets);
            $pq = $db->prepare('SELECT rp.repair_id, it.name, it.barcode, COALESCE(rp.warranty_months, it.warranty_months, 0) AS wm, rp.qty, rp.unit_price_sen, it.cost_sen FROM fm_v2_repair_parts rp JOIN fm_v2_parts p ON p.id = rp.part_id JOIN fm_v2_items it ON it.id = p.item_id WHERE rp.repair_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY rp.id');
            $pq->execute($ids);
            foreach ($pq->fetchAll() as $pr) {
                $tickets[(int) $pr['repair_id']]['parts'][] = ['name' => (string) $pr['name'], 'qty' => (int) $pr['qty'], 'price_sen' => (int) $pr['unit_price_sen'], 'cost_sen' => (int) $pr['cost_sen'], 'barcode' => (string) ($pr['barcode'] ?? ''), 'wm' => (int) $pr['wm']];
            }
        }
        $tickets = array_values($tickets);
        $q = $db->prepare("SELECT s.sale_no, s.customer_name, si.name, si.qty, si.unit_price_sen, it.price_sen AS list_sen, it.category
            FROM fm_v2_sales s JOIN fm_v2_sale_items si ON si.sale_id = s.id LEFT JOIN fm_v2_parts p ON p.id = si.part_id LEFT JOIN fm_v2_items it ON it.id = p.item_id
            WHERE s.created_by = ? AND s.status = 'paid' AND s.created_at >= ? AND s.created_at < ? ORDER BY s.id, si.id");
        $q->execute([$userId, $start, $end]);
        $opay = [];
        foreach ($q->fetchAll() as $r) {
            $hydro = stripos((string) $r['name'], 'hydrogel') !== false;
            $acc = !$hydro && (int) $r['unit_price_sen'] >= (int) ($r['list_sen'] ?? 0);
            $opay[] = ['no' => (string) $r['sale_no'], 'customer' => (string) ($r['customer_name'] ?? ''), 'item' => (string) $r['name'], 'qty' => (int) $r['qty'],
                'sen' => (int) $r['qty'] * (int) $r['unit_price_sen'], 'kind' => $hydro ? 'hydrogel' : ($acc ? 'point' : ''), 'pts' => $acc ? (int) $r['qty'] : 0, 'komisen' => $acc ? (int) $r['qty'] * 0.5 : ($hydro ? (int) $r['qty'] * (int) $r['unit_price_sen'] / 1000 : 0.0)];
        }
        return ['tickets' => $tickets, 'total' => $total, 'pages' => $pages, 'page' => $page, 'opay' => $opay];
    }
}

/**
 * V2.150 SOP dan Terma & Syarat: owner tetapkan, semua staf boleh baca.
 * Disimpan dalam fm_v2_settings (tiada jadual baharu). Nilai hanya 255 aksara, maka teks dipecah kepada
 * kepingan 'pol:<kunci>:<n>' (nama <= 40 aksara) dengan 'pol:<kunci>:n' (bilangan kepingan) dan 'pol:<kunci>:at'.
 */
final class FmPolicies
{
    public const KINDS = ['sop' => 'SOP (Standard Operating Procedure)', 'tnc' => 'Terma & Syarat'];
    public const MAX = 12000;
    private const CHUNK = 250;

    public static function canEdit(array $u): bool { return FmStaffRequests::canDecide($u); }
    public static function canRead(array $u): bool { return FmStaffRequests::canDecide($u) || FmStaffRequests::canRequest($u); }

    /** @return array{text:string,at:?string,by:string} */
    public static function get(PDO $db, string $kind): array
    {
        if (!isset(self::KINDS[$kind])) throw new InvalidArgumentException('Jenis tidak sah.');
        $st = $db->prepare('SELECT name, value FROM fm_v2_settings WHERE name LIKE ?');
        $st->execute(['pol:' . $kind . ':%']);
        $m = [];
        foreach ($st->fetchAll() as $r) $m[(string) $r['name']] = (string) $r['value'];
        $n = (int) ($m['pol:' . $kind . ':n'] ?? 0);
        $text = '';
        for ($i = 0; $i < min($n, 80); $i++) $text .= $m['pol:' . $kind . ':' . $i] ?? '';
        return ['text' => $text, 'at' => $m['pol:' . $kind . ':at'] ?? null, 'by' => $m['pol:' . $kind . ':by'] ?? ''];
    }

    /** @return array{ok:bool,error:string} */
    public static function save(PDO $db, array $u, string $kind, string $text): array
    {
        if (!self::canEdit($u)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (!isset(self::KINDS[$kind])) return ['ok' => false, 'error' => 'Jenis tidak sah.'];
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $text) === 1) return ['ok' => false, 'error' => 'Teks mengandungi aksara tidak sah.'];
        if (mb_strlen($text) > self::MAX) return ['ok' => false, 'error' => 'Teks terlalu panjang (maks ' . self::MAX . ' aksara).'];
        $chunks = $text === '' ? [] : mb_str_split($text, self::CHUNK);
        $own = !$db->inTransaction();
        if ($own) $db->beginTransaction();
        try {
            $db->prepare('DELETE FROM fm_v2_settings WHERE name LIKE ?')->execute(['pol:' . $kind . ':%']);
            $ins = $db->prepare('INSERT INTO fm_v2_settings (name, value) VALUES (?, ?)');
            foreach ($chunks as $i => $c) $ins->execute(['pol:' . $kind . ':' . $i, $c]);
            $ins->execute(['pol:' . $kind . ':n', (string) count($chunks)]);
            $ins->execute(['pol:' . $kind . ':at', date('Y-m-d H:i:s')]);
            $ins->execute(['pol:' . $kind . ':by', mb_substr((string) ($u['username'] ?? ''), 0, 60)]);
            if ($own) $db->commit();
        } catch (Throwable $e) {
            if ($own && $db->inTransaction()) $db->rollBack();
            error_log('Fix Mobile policy save failed');
            return ['ok' => false, 'error' => 'Gagal menyimpan. Cuba lagi.'];
        }
        return ['ok' => true, 'error' => ''];
    }
}

/** V2.184 Kedatangan staf: owner tanda hadir / tidak hadir mengikut tarikh (ganti attendance.php sistem lama). */
final class FmAttendance
{
    public const STATUSES = ['present' => 'Hadir', 'absent' => 'Tidak hadir'];

    public static function validDate(mixed $d, ?string $today = null): ?string
    {
        $today ??= date('Y-m-d');
        if (!is_string($d) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $d) !== 1) return null;
        $x = DateTimeImmutable::createFromFormat('!Y-m-d', $d);
        return $x && $x->format('Y-m-d') === $d && $d <= $today ? $d : null;
    }

    /** Staf aktif (staff/admin), pilihan ikut cawangan, dengan rekod hari itu jika ada. */
    public static function roster(PDO $db, string $date, int $branch = 0): array
    {
        $w = "u.role IN ('staff','admin') AND u.active = 1 AND COALESCE(pr.position, '') <> 'counter' AND COALESCE(pr.full_name, '') NOT LIKE 'Kaunter %'"; // akaun kaunter tidak direkod kedatangan
        $p = [$date];
        if ($branch > 0) { $w .= ' AND u.branch_id = ?'; $p[] = $branch; }
        $q = $db->prepare("SELECT u.id, u.username, COALESCE(NULLIF(pr.full_name, ''), u.username) AS name, b.name AS branch_name, a.status, a.reason
            FROM fm_v2_users u LEFT JOIN fm_v2_staff_profiles pr ON pr.user_id = u.id LEFT JOIN fm_v2_branches b ON b.id = u.branch_id
            LEFT JOIN fm_v2_attendance a ON a.user_id = u.id AND a.work_date = ? WHERE {$w} ORDER BY name");
        $q->execute($p);
        return $q->fetchAll();
    }

    /** Tambah (id 0, ikut tarikh + staf) atau kemas kini rekod harian. @return array{ok:bool,error:string} */
    public static function saveRecord(PDO $db, array $actor, int $id, string $date, int $userId, string $status, string $reason): array
    {
        if (!can_manage_staff($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (!isset(self::STATUSES[$status])) return ['ok' => false, 'error' => 'Pilih Hadir atau Tidak hadir.'];
        $reason = mb_substr(trim($reason), 0, 255);
        if ($status === 'present') $reason = '';
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $reason) === 1) return ['ok' => false, 'error' => 'Sebab mengandungi aksara tidak sah.'];
        $by = (int) ($actor['id'] ?? 0) ?: null;
        if ($id > 0) {
            $q = $db->prepare('SELECT id FROM fm_v2_attendance WHERE id = ?');
            $q->execute([$id]);
            if ($q->fetchColumn() === false) return ['ok' => false, 'error' => 'Rekod tidak dijumpai.'];
            $db->prepare('UPDATE fm_v2_attendance SET status = ?, reason = ?, recorded_by = ? WHERE id = ?')->execute([$status, $reason === '' ? null : $reason, $by, $id]);
            return ['ok' => true, 'error' => ''];
        }
        if (self::validDate($date) === null) return ['ok' => false, 'error' => 'Tarikh tidak sah.'];
        if (!in_array($userId, array_map('intval', array_column(self::roster($db, $date), 'id')), true)) return ['ok' => false, 'error' => 'Staf tidak sah.'];
        $q = $db->prepare('SELECT id FROM fm_v2_attendance WHERE work_date = ? AND user_id = ?');
        $q->execute([$date, $userId]);
        $ex = $q->fetchColumn();
        if ($ex !== false) $db->prepare('UPDATE fm_v2_attendance SET status = ?, reason = ?, recorded_by = ? WHERE id = ?')->execute([$status, $reason === '' ? null : $reason, $by, (int) $ex]);
        else $db->prepare('INSERT INTO fm_v2_attendance (work_date, user_id, status, reason, recorded_by) VALUES (?, ?, ?, ?, ?)')->execute([$date, $userId, $status, $reason === '' ? null : $reason, $by]);
        return ['ok' => true, 'error' => ''];
    }

    public static function deleteRecord(PDO $db, array $actor, int $id): bool
    {
        if (!can_manage_staff($actor)) return false;
        $q = $db->prepare('DELETE FROM fm_v2_attendance WHERE id = ?');
        $q->execute([$id]);
        return $q->rowCount() > 0;
    }

    /** Tapis cawangan + nama staf (nama penuh atau ID). @return array{0:string,1:list<mixed>} */
    private static function nameFilter(int $branch, string $q, string $lead): array
    {
        $c = []; $p = [];
        if ($branch > 0) { $c[] = 'u.branch_id = ?'; $p[] = $branch; }
        $q = trim(mb_substr($q, 0, 60));
        if ($q !== '') { $like = '%' . addcslashes($q, '\\%_') . '%'; $c[] = "(pr.full_name LIKE ? OR u.username LIKE ?)"; array_push($p, $like, $like); }
        return [$c ? $lead . implode(' AND ', $c) : '', $p];
    }

    /** Rekod harian (sejarah), terbaru dahulu, dengan halaman. @return array{rows:list<array<string,mixed>>,total:int} */
    public static function records(PDO $db, int $branch = 0, int $page = 1, int $per = 15, string $q = ''): array
    {
        [$w, $p] = self::nameFilter($branch, $q, ' WHERE ');
        $c = $db->prepare("SELECT COUNT(*) FROM fm_v2_attendance a JOIN fm_v2_users u ON u.id = a.user_id LEFT JOIN fm_v2_staff_profiles pr ON pr.user_id = u.id{$w}");
        $c->execute($p);
        $total = (int) $c->fetchColumn();
        $st = $db->prepare("SELECT a.id, a.work_date, a.user_id, a.status, a.reason, COALESCE(NULLIF(pr.full_name, ''), u.username) AS name, b.name AS branch_name
            FROM fm_v2_attendance a JOIN fm_v2_users u ON u.id = a.user_id LEFT JOIN fm_v2_staff_profiles pr ON pr.user_id = u.id LEFT JOIN fm_v2_branches b ON b.id = u.branch_id{$w}
            ORDER BY a.work_date DESC, name LIMIT " . (int) $per . ' OFFSET ' . (max(1, $page) - 1) * (int) $per);
        $st->execute($p);
        return ['rows' => $st->fetchAll(), 'total' => $total];
    }

    /** Kiraan hadir / tidak hadir bagi satu tarikh (ikut cawangan jika dipilih). @return array{present:int,absent:int} */
    public static function counts(PDO $db, string $date, int $branch = 0, string $q = ''): array
    {
        [$w, $p] = self::nameFilter($branch, $q, ' AND ');
        $st = $db->prepare("SELECT a.status, COUNT(*) FROM fm_v2_attendance a JOIN fm_v2_users u ON u.id = a.user_id LEFT JOIN fm_v2_staff_profiles pr ON pr.user_id = u.id WHERE a.work_date = ?{$w} GROUP BY a.status");
        $st->execute(array_merge([$date], $p));
        $o = ['present' => 0, 'absent' => 0];
        foreach ($st->fetchAll(PDO::FETCH_NUM) as $r) if (isset($o[$r[0]])) $o[$r[0]] = (int) $r[1];
        return $o;
    }
}

/** V2.185 Check In / Check Out + Rest In / Rest Out: selfie + GPS dalam radius cawangan. */
final class FmClock
{
    public const KINDS = ['in' => 'Check In', 'out' => 'Check Out', 'restin' => 'Rest In', 'restout' => 'Rest Out'];
    public const PHOTO_KINDS = ['in', 'out'];
    public const DEFAULT_RADIUS = 40;
    public const MAX_ACCURACY = 100;
    public const REST_FREE_MIN = 60;
    public const PHOTO_MAX = 1500000;

    public static function dir(): string
    {
        return (defined('FM_RUNTIME_DIR') ? FM_RUNTIME_DIR : dirname(__DIR__) . '/private') . '/uploads/attendance';
    }

    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000.0;
        $a = deg2rad($lat2 - $lat1);
        $b = deg2rad($lng2 - $lng1);
        $h = sin($a / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($b / 2) ** 2;
        return 2 * $r * asin(min(1.0, sqrt($h)));
    }

    /** Terima pautan Google Maps panjang atau "lat,long". @return array{lat:float,lng:float}|null */
    public static function parseMap(string $s): ?array
    {
        $s = trim(urldecode($s));
        $pats = ['/!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/', '/@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/', '/[?&](?:q|ll|query|destination)=(-?\d{1,2}\.\d+)[ ,+]+(-?\d{1,3}\.\d+)/', '/^(-?\d{1,2}\.\d+)\s*[, ]\s*(-?\d{1,3}\.\d+)$/'];
        foreach ($pats as $p) {
            if (preg_match($p, $s, $m)) {
                $lat = (float) $m[1]; $lng = (float) $m[2];
                if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) return ['lat' => $lat, 'lng' => $lng];
            }
        }
        return null;
    }

    /** @return array{lat:float,lng:float,radius:int}|null */
    public static function geo(PDO $db, int $branchId): ?array
    {
        $q = $db->prepare('SELECT value FROM fm_v2_settings WHERE name = ?');
        $q->execute(['geo:' . $branchId]);
        $v = $q->fetchColumn();
        if (!is_string($v) || !preg_match('/^(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+),(\d{1,4})$/D', $v, $m)) return null;
        return ['lat' => (float) $m[1], 'lng' => (float) $m[2], 'radius' => (int) $m[3]];
    }

    /**
     * Lokasi punch yang dibenarkan bagi seorang staf: lokasi cawangan (geo:<id>) + lokasi tag (fm_v2_att_locs).
     * Mod staf: default = cawangan + lokasi tag cawangan itu / tanpa cawangan; custom = hanya lokasi dipilih; anywhere = bebas (GPS tetap direkod).
     * Tanpa jadual V2.205, hanya lokasi cawangan digunakan.
     * @return array{anywhere:bool,list:list<array{name:string,lat:float,lng:float,radius:int}>}
     */
    public static function geos(PDO $db, array $user): array
    {
        $branch = (int) ($user['branch_id'] ?? 0);
        $uid = (int) ($user['id'] ?? 0);
        $bg = $branch > 0 ? self::geo($db, $branch) : null;
        $list = $bg === null ? [] : [['name' => 'Cawangan', 'lat' => $bg['lat'], 'lng' => $bg['lng'], 'radius' => $bg['radius']]];
        try {
            $q = $db->prepare('SELECT loc_mode, loc_ids FROM fm_v2_att_staff WHERE user_id = ?');
            $q->execute([$uid]);
            $m = $q->fetch();
            $mode = is_array($m) ? (string) $m['loc_mode'] : 'default';
            if ($mode === 'anywhere') return ['anywhere' => true, 'list' => $list];
            $rows = $db->query('SELECT id, name, lat, lng, radius_m, branch_id FROM fm_v2_att_locs WHERE active = 1 ORDER BY name, id')->fetchAll();
            $ids = $mode === 'custom' && is_array($m) && is_string($m['loc_ids']) ? array_map('intval', array_filter(explode(',', $m['loc_ids']), 'ctype_digit')) : [];
            if ($mode === 'custom') $list = [];
            foreach ($rows as $r) {
                $ok = $mode === 'custom' ? in_array((int) $r['id'], $ids, true) : ($r['branch_id'] === null || (int) $r['branch_id'] === $branch);
                if ($ok) $list[] = ['name' => (string) $r['name'], 'lat' => (float) $r['lat'], 'lng' => (float) $r['lng'], 'radius' => (int) $r['radius_m']];
            }
        } catch (Throwable $e) {
            // jadual lokasi belum dipasang: guna lokasi cawangan sahaja
        }
        return ['anywhere' => false, 'list' => $list];
    }

    /** Lokasi terdekat (utamakan yang dalam radius). @return array{name:string,dist:float,inside:bool,radius:int}|null */
    public static function nearestGeo(array $geos, float $lat, float $lng): ?array
    {
        $best = null;
        foreach ($geos as $g) {
            $d = self::distance($lat, $lng, $g['lat'], $g['lng']);
            $in = $d <= $g['radius'];
            if ($best === null || ($in && !$best['inside']) || ($in === $best['inside'] && $d < $best['dist'])) $best = ['name' => $g['name'], 'dist' => $d, 'inside' => $in, 'radius' => $g['radius']];
        }
        return $best;
    }

    /** @return array{ok:bool,error:string} */
    public static function saveGeo(PDO $db, array $actor, int $branchId, string $map, string $radius): array
    {
        if (!can_manage_staff($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        $q = $db->prepare('SELECT 1 FROM fm_v2_branches WHERE id = ?');
        $q->execute([$branchId]);
        if (!$q->fetchColumn()) return ['ok' => false, 'error' => 'Cawangan tidak sah.'];
        $radius = trim($radius);
        if ($radius === '') $radius = (string) self::DEFAULT_RADIUS;
        if (!preg_match('/^\d{2,4}$/D', $radius) || (int) $radius < 10 || (int) $radius > 1000) return ['ok' => false, 'error' => 'Radius mesti 10 hingga 1000 meter.'];
        if (trim($map) === '') {
            $g = self::geo($db, $branchId);
            if ($g === null) return ['ok' => false, 'error' => 'Tampal pautan Google Maps atau koordinat.'];
            $p = ['lat' => $g['lat'], 'lng' => $g['lng']];
        } else $p = self::parseMap($map);
        if ($p === null) return ['ok' => false, 'error' => 'Koordinat tidak dijumpai. Tampal pautan Google Maps panjang (yang ada @lat,long), atau taip "lat, long". Pautan pendek (maps.app.goo.gl) tidak boleh dibaca.'];
        $val = sprintf('%.6f,%.6f,%d', $p['lat'], $p['lng'], (int) $radius);
        $db->prepare('INSERT INTO fm_v2_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')->execute(['geo:' . $branchId, $val]);
        return ['ok' => true, 'error' => ''];
    }

    /** Simpan lokasi semua cawangan sekali gus; baris tanpa perubahan dilangkau. @return array{ok:bool,error:string,saved:int} */
    public static function saveGeoAll(PDO $db, array $actor, array $branches, array $maps, array $rads): array
    {
        if (!in_array($actor['role'] ?? '', ['owner', 'admin'], true) || (int) ($actor['active'] ?? 1) !== 1) return ['ok' => false, 'error' => 'Akses ditolak.', 'saved' => 0];
        $errs = []; $saved = 0;
        foreach ($branches as $br) {
            $id = (int) $br['id'];
            $m = is_string($maps[$id] ?? null) ? trim($maps[$id]) : ''; $r = is_string($rads[$id] ?? null) ? trim($rads[$id]) : '';
            $g = self::geo($db, $id);
            if ($m === '' && ($g === null || $r === '' || $r === (string) $g['radius'])) continue; // tiada perubahan
            try { $res = self::saveGeo($db, $actor, $id, $m, $r); if ($res['ok']) $saved++; else $errs[] = $br['name'] . ': ' . $res['error']; }
            catch (Throwable $ex) { error_log('Fix Mobile geo save failed'); $errs[] = $br['name'] . ': gagal menyimpan.'; }
        }
        return ['ok' => !$errs, 'error' => implode(' ', $errs) . ($errs && $saved ? ' (' . $saved . ' cawangan lain sudah disimpan.)' : ''), 'saved' => $saved];
    }

    /** Rekod hari itu bagi seorang staf (lama ke baru). */
    public static function day(PDO $db, int $userId, string $date): array
    {
        $q = $db->prepare('SELECT id, kind, at_time, distance_m, accuracy_m, photo FROM fm_v2_attendance_events WHERE user_id = ? AND at_time >= ? AND at_time < ? ORDER BY at_time, id');
        $q->execute([$userId, $date . ' 00:00:00', date('Y-m-d', strtotime($date . ' +1 day')) . ' 00:00:00']);
        return $q->fetchAll();
    }

    /** @return array{open:bool,rest:bool,allowed:list<string>} */
    public static function state(array $events): array
    {
        $open = false; $rest = false;
        foreach ($events as $e) {
            if ($e['kind'] === 'in') { $open = true; $rest = false; }
            elseif ($e['kind'] === 'out') { $open = false; $rest = false; }
            elseif ($e['kind'] === 'restin') $rest = true;
            elseif ($e['kind'] === 'restout') $rest = false;
        }
        $allowed = !$open ? ['in'] : ($rest ? ['restout'] : ['out', 'restin']);
        return ['open' => $open, 'rest' => $rest, 'allowed' => $allowed];
    }

    /** Minit rehat bagi pasangan Rest In/Out. @return list<array{from:string,to:?string,min:int}> */
    public static function rests(array $events): array
    {
        $o = []; $from = null;
        foreach ($events as $e) {
            if ($e['kind'] === 'restin') $from = (string) $e['at_time'];
            elseif ($e['kind'] === 'restout' && $from !== null) { $o[] = ['from' => $from, 'to' => (string) $e['at_time'], 'min' => (int) round((strtotime((string) $e['at_time']) - strtotime($from)) / 60)]; $from = null; }
        }
        if ($from !== null) $o[] = ['from' => $from, 'to' => null, 'min' => 0];
        return $o;
    }

    /** Simpan gambar (data URL JPEG/PNG/WEBP) di luar folder awam. @return array{name:?string,error:?string} */
    public static function storePhoto(string $data, ?string $dir = null): array
    {
        if (!preg_match('~^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$~D', $data, $m)) return ['name' => null, 'error' => 'Gambar selfie diperlukan.'];
        $bin = base64_decode($m[2], true);
        if ($bin === false || $bin === '' || strlen($bin) > self::PHOTO_MAX) return ['name' => null, 'error' => 'Gambar terlalu besar atau rosak.'];
        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bin);
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
        $info = @getimagesizefromstring($bin);
        if ($ext === null || !is_array($info) || ($info['mime'] ?? '') !== $mime || $info[0] < 100 || $info[1] < 100 || $info[0] > 4000 || $info[1] > 4000) return ['name' => null, 'error' => 'Gambar tidak sah.'];
        $dir ??= self::dir();
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Cannot create attendance dir');
        if (is_link($dir)) throw new RuntimeException('Unsafe attendance dir');
        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        if (file_put_contents($dir . '/' . $name, $bin) === false) throw new RuntimeException('Cannot store photo');
        chmod($dir . '/' . $name, 0600);
        return ['name' => $name, 'error' => null];
    }

    public static function photoPath(string $name): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/D', $name, $m)) return null;
        $path = self::dir() . '/' . $name;
        if (!is_file($path) || is_link($path)) return null;
        return ['path' => $path, 'mime' => ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$m[1]]];
    }

    /**
     * Rekod satu peristiwa. $in: kind, lat, lng, acc, photo (data URL). Pelayan semak urutan, radius dan gambar.
     * @return array{ok:bool,error:string}
     */
    public static function record(PDO $db, array $user, array $in, ?string $now = null): array
    {
        $uid = (int) ($user['id'] ?? 0);
        if ($uid < 1 || (int) ($user['active'] ?? 0) !== 1 || !in_array($user['role'] ?? '', ['staff', 'admin'], true)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        $branch = (int) ($user['branch_id'] ?? 0);
        if ($branch < 1) return ['ok' => false, 'error' => 'Akaun anda belum ada cawangan.'];
        $kind = is_string($in['kind'] ?? null) ? $in['kind'] : '';
        if (!isset(self::KINDS[$kind])) return ['ok' => false, 'error' => 'Tindakan tidak sah.'];
        $geos = self::geos($db, $user);
        if (!$geos['anywhere'] && $geos['list'] === []) return ['ok' => false, 'error' => 'Lokasi cawangan belum ditetapkan. Minta owner isi dalam Tetapan.'];
        $num = static fn (mixed $v): ?float => is_string($v) && preg_match('/^-?\d{1,3}(\.\d{1,20})?$/D', $v) ? (float) $v : null;
        $lat = $num($in['lat'] ?? null); $lng = $num($in['lng'] ?? null); $acc = $num($in['acc'] ?? null);
        if ($lat === null || $lng === null || $acc === null || abs($lat) > 90 || abs($lng) > 180) return ['ok' => false, 'error' => 'Lokasi GPS belum diperoleh. Tekan Muat semula lokasi.'];
        if ($acc > self::MAX_ACCURACY) return ['ok' => false, 'error' => 'Ketepatan GPS terlalu rendah (±' . (int) round($acc) . 'm). Cuba lagi di tempat terbuka.'];
        $near = self::nearestGeo($geos['list'], $lat, $lng);
        $dist = $near === null ? 0.0 : $near['dist'];
        if (!$geos['anywhere'] && $near !== null && !$near['inside']) return ['ok' => false, 'error' => 'Anda di luar kawasan cawangan (' . (int) round($dist) . 'm, had ' . $near['radius'] . 'm).'];
        $now ??= date('Y-m-d H:i:s');
        $date = substr($now, 0, 10);
        $st = self::state(self::day($db, $uid, $date));
        if (!in_array($kind, $st['allowed'], true)) {
            return ['ok' => false, 'error' => match (true) { $kind === 'in' => 'Anda sudah Check In. Sila Check Out sebelum Check In semula.', $st['rest'] => 'Anda sedang berehat. Tekan Rest Out dahulu.', !$st['open'] => 'Sila Check In dahulu.', default => 'Tindakan ini tidak dibenarkan sekarang.'}];
        }
        $photo = null;
        if (in_array($kind, self::PHOTO_KINDS, true)) {
            $res = self::storePhoto(is_string($in['photo'] ?? null) ? $in['photo'] : '');
            if ($res['name'] === null) return ['ok' => false, 'error' => (string) $res['error']];
            $photo = $res['name'];
        }
        $own = !$db->inTransaction();
        if ($own) $db->beginTransaction();
        try {
            $db->prepare('INSERT INTO fm_v2_attendance_events (user_id, branch_id, kind, at_time, lat, lng, accuracy_m, distance_m, photo) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([$uid, $branch, $kind, $now, round($lat, 6), round($lng, 6), (int) round($acc), (int) round($dist), $photo]);
            if ($kind === 'in') {
                $s = $db->prepare('SELECT id FROM fm_v2_attendance WHERE work_date = ? AND user_id = ?');
                $s->execute([$date, $uid]);
                $id = $s->fetchColumn();
                if ($id !== false) $db->prepare("UPDATE fm_v2_attendance SET status = 'present', reason = NULL, recorded_by = ? WHERE id = ?")->execute([$uid, (int) $id]);
                else $db->prepare("INSERT INTO fm_v2_attendance (work_date, user_id, status, reason, recorded_by) VALUES (?, ?, 'present', NULL, ?)")->execute([$date, $uid, $uid]);
            }
            if ($own) $db->commit();
        } catch (Throwable $e) {
            if ($own && $db->inTransaction()) $db->rollBack();
            if ($photo !== null) @unlink(self::dir() . '/' . $photo);
            error_log('Fix Mobile attendance clock failed');
            return ['ok' => false, 'error' => 'Gagal menyimpan. Cuba lagi.'];
        }
        return ['ok' => true, 'error' => ''];
    }

    /** Owner betulkan jenis / masa (HH:MM) satu peristiwa; tarikh kekal. @return array{ok:bool,error:string} */
    public static function editEvent(PDO $db, array $actor, int $id, string $kind, string $time): array
    {
        if (!can_manage_staff($actor)) return ['ok' => false, 'error' => 'Akses ditolak.'];
        if (!isset(self::KINDS[$kind])) return ['ok' => false, 'error' => 'Jenis tidak sah.'];
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time) !== 1) return ['ok' => false, 'error' => 'Masa tidak sah (HH:MM).'];
        $q = $db->prepare('SELECT at_time FROM fm_v2_attendance_events WHERE id = ?');
        $q->execute([$id]);
        $at = $q->fetchColumn();
        if (!is_string($at)) return ['ok' => false, 'error' => 'Rekod tidak dijumpai.'];
        $db->prepare('UPDATE fm_v2_attendance_events SET kind = ?, at_time = ? WHERE id = ?')->execute([$kind, substr($at, 0, 10) . ' ' . $time . ':00', $id]);
        return ['ok' => true, 'error' => ''];
    }

    public static function deleteEvent(PDO $db, array $actor, int $id): bool
    {
        if (!can_manage_staff($actor)) return false;
        $q = $db->prepare('SELECT photo FROM fm_v2_attendance_events WHERE id = ?');
        $q->execute([$id]);
        $photo = $q->fetchColumn();
        if ($photo === false) return false;
        $db->prepare('DELETE FROM fm_v2_attendance_events WHERE id = ?')->execute([$id]);
        $f = is_string($photo) ? self::photoPath($photo) : null;
        if ($f !== null) @unlink($f['path']);
        return true;
    }

    /** Peristiwa semua staf pada satu tarikh (paparan owner). */
    public static function dayAll(PDO $db, string $date, int $branch = 0, string $name = ''): array
    {
        $p = [$date . ' 00:00:00', date('Y-m-d', strtotime($date . ' +1 day')) . ' 00:00:00'];
        $w = '';
        // Satu kad seorang staf: papar semua punch staf yang ada punch di cawangan ini, termasuk punch di cawangan lain.
        if ($branch > 0) { $w = ' AND e.user_id IN (SELECT x.user_id FROM fm_v2_attendance_events x WHERE x.branch_id = ? AND x.at_time >= ? AND x.at_time < ?)'; array_push($p, $branch, $p[0], $p[1]); }
        $name = trim(mb_substr($name, 0, 60));
        if ($name !== '') { $like = '%' . addcslashes($name, '\\%_') . '%'; $w .= ' AND (pr.full_name LIKE ? OR u.username LIKE ?)'; array_push($p, $like, $like); }
        $q = $db->prepare("SELECT e.id, e.user_id, e.kind, e.at_time, e.lat, e.lng, e.distance_m, e.accuracy_m, e.photo, COALESCE(NULLIF(pr.full_name, ''), u.username) AS name, b.name AS branch_name
            FROM fm_v2_attendance_events e JOIN fm_v2_users u ON u.id = e.user_id LEFT JOIN fm_v2_staff_profiles pr ON pr.user_id = u.id LEFT JOIN fm_v2_branches b ON b.id = e.branch_id
            WHERE e.at_time >= ? AND e.at_time < ?{$w} ORDER BY e.at_time, e.id");
        $q->execute($p);
        return $q->fetchAll();
    }
}

/** V2.234 Rekod HR staf: pengalaman kerja, kronologi dan kes disiplin/penambahbaikan (owner sahaja). */
final class FmStaffHr
{
    public const TYPES = ['exp' => 'fm_v2_staff_exp', 'tl' => 'fm_v2_staff_timeline', 'case' => 'fm_v2_staff_cases'];
    public const TL_KINDS = ['Lantikan', 'Pengesahan jawatan', 'Kenaikan gaji', 'Pertukaran jawatan', 'Pertukaran cawangan', 'Amaran', 'Penamatan', 'Lain-lain'];
    public const ACTIONS = ['Notis / tunjuk sebab', 'Amaran lisan', 'Amaran bertulis', 'Penggantungan', 'Penamatan', 'Pujian / penambahbaikan'];

    public function __construct(private PDO $db) {}

    /** @return array{exp:list<array<string,mixed>>,tl:list<array<string,mixed>>,case:list<array<string,mixed>>} */
    public function all(int $uid): array
    {
        $q = fn (string $sql) => (function () use ($sql, $uid): array { $st = $this->db->prepare($sql); $st->execute([$uid]); return $st->fetchAll(); })();
        return [
            'exp' => $q('SELECT * FROM fm_v2_staff_exp WHERE user_id = ? ORDER BY COALESCE(start_date, "0000-00-00") DESC, id DESC LIMIT 100'),
            'tl' => $q('SELECT * FROM fm_v2_staff_timeline WHERE user_id = ? ORDER BY event_date DESC, id DESC LIMIT 200'),
            'case' => $q('SELECT * FROM fm_v2_staff_cases WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 100'),
        ];
    }

    private static function date(string $v, bool $required, array &$err, string $k): ?string
    {
        if ($v === '') { if ($required) $err[$k] = 'Tarikh diperlukan.'; return null; }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        if ($d === false || $d->format('Y-m-d') !== $v || (int) $d->format('Y') < 1940 || (int) $d->format('Y') > 2100) { $err[$k] = 'Tarikh tidak sah.'; return null; }
        return $v;
    }

    /** @return array<string,string> ralat (kosong = berjaya) */
    public function add(array $actor, int $uid, string $type, array $in): array
    {
        if (!can_manage_staff($actor)) throw new DomainException('Akses ditolak.');
        $s = static fn (string $k, int $max) => mb_substr(trim(is_string($in[$k] ?? null) ? $in[$k] : ''), 0, $max);
        $err = [];
        if ($type === 'exp') {
            $company = $s('company', 120);
            if ($company === '') $err['company'] = 'Nama syarikat diperlukan.';
            $a = self::date($s('start_date', 10), false, $err, 'start_date');
            $b = self::date($s('end_date', 10), false, $err, 'end_date');
            if ($a !== null && $b !== null && $b < $a) $err['end_date'] = 'Tarikh berhenti sebelum tarikh mula.';
            $sal = $s('salary', 12);
            $sen = $sal === '' ? null : FmRepair::parseMoney($sal);
            if ($sal !== '' && ($sen === null || $sen > 100000000)) $err['salary'] = 'Jumlah tidak sah.';
            if ($err) return $err;
            $this->db->prepare('INSERT INTO fm_v2_staff_exp (user_id, company, start_date, end_date, position, salary_sen, reason, created_by) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$uid, $company, $a, $b, $s('position', 80) ?: null, $sen, $s('reason', 255) ?: null, $actor['id']]);
        } elseif ($type === 'tl') {
            $d = self::date($s('event_date', 10), true, $err, 'event_date');
            $kind = $s('kind', 30);
            if (!in_array($kind, self::TL_KINDS, true)) $err['kind'] = 'Pilih jenis.';
            if ($err) return $err;
            $this->db->prepare('INSERT INTO fm_v2_staff_timeline (user_id, event_date, kind, from_val, to_val, reason, created_by) VALUES (?,?,?,?,?,?,?)')
                ->execute([$uid, $d, $kind, $s('from_val', 120) ?: null, $s('to_val', 120) ?: null, $s('reason', 255) ?: null, $actor['id']]);
        } elseif ($type === 'case') {
            $action = $s('action', 30);
            if (!in_array($action, self::ACTIONS, true)) $err['action'] = 'Pilih tindakan.';
            $due = self::date($s('due_date', 10), false, $err, 'due_date');
            $detail = $s('detail', 1000);
            if ($detail === '') $err['detail'] = 'Butiran diperlukan.';
            if ($err) return $err;
            $this->db->prepare('INSERT INTO fm_v2_staff_cases (user_id, action, due_date, detail, created_by) VALUES (?,?,?,?,?)')->execute([$uid, $action, $due, $detail, $actor['id']]);
        } else {
            return ['type' => 'Jenis tidak sah.'];
        }
        return [];
    }

    public function delete(array $actor, int $uid, string $type, int $id): void
    {
        if (!can_manage_staff($actor) || !isset(self::TYPES[$type])) throw new DomainException('Akses ditolak.');
        $this->db->prepare('DELETE FROM ' . self::TYPES[$type] . ' WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
    }
}

/** V2.235 Surat HR digital: templat isi automatik daripada profil (tiada AI/integrasi luar), draf, terbit (owner sahaja). */
final class FmStaffLetters
{
    public const KINDS = [
        'appointment' => 'Surat perlantikan', 'offer' => 'Tawaran pekerjaan', 'contract' => 'Kontrak pekerjaan', 'confirm' => 'Pengesahan jawatan',
        'salary' => 'Pelarasan gaji', 'show_cause' => 'Surat tunjuk sebab', 'warning' => 'Surat amaran', 'termination' => 'Surat penamatan perkhidmatan', 'general' => 'Surat HR',
    ];
    public function __construct(private PDO $db) {}

    /** @return list<array<string,mixed>> */
    public function list(int $uid): array
    {
        $st = $this->db->prepare('SELECT * FROM fm_v2_staff_letters WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 100');
        $st->execute([$uid]);
        return $st->fetchAll();
    }

    public function find(int $uid, int $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM fm_v2_staff_letters WHERE id = ? AND user_id = ?');
        $st->execute([$id, $uid]);
        return $st->fetch() ?: null;
    }

    private static function d(?string $v): string
    {
        return ($v === null || $v === '') ? '[ISI TARIKH]' : date('d/m/Y', strtotime($v));
    }
    private static function v(?string $v, string $ph): string { return ($v === null || trim($v) === '') ? '[ISI ' . $ph . ']' : trim($v); }

    /** @return array{0:string,1:string} [subjek, kandungan] */
    public static function render(string $kind, array $p, array $x, ?DateTimeImmutable $today = null): array
    {
        $today ??= new DateTimeImmutable('today');
        $name = (string) ($p['full_name'] ?? $p['username'] ?? '');
        $pos = (string) ($GLOBALS['st_pos_all'][$p['position'] ?? ''] ?? '');
        $branch = (string) ($p['branch_name'] ?? '');
        $emp = (string) (FmStaffProfiles::EMPLOYMENT[$p['employment_type'] ?? ''] ?? '');
        $rm = static fn ($sen) => $sen === null ? '[ISI BUTIRAN]' : 'RM ' . number_format((int) $sen / 100, 2);
        $eff = self::d($x['effective_date'] ?? null);
        $head = $name . "\nNo. K/P: " . self::v($p['ic'] ?? null, 'NO. K/P') . "\n" . self::v($p['address'] ?? null, 'ALAMAT') . "\n\nTarikh: " . $today->format('d/m/Y') . "\n\nTuan/Puan,\n\n";
        $tail = "\n\nSekian, terima kasih.\n\nPengurusan FIX MOBILE";
        $matter = self::v($x['matter'] ?? null, 'BUTIRAN');
        $days = (string) (($x['days'] ?? '') !== '' ? $x['days'] : '7');
        switch ($kind) {
            case 'appointment':
                return ['Surat perlantikan', $head . "SURAT PERLANTIKAN\n\nDengan sukacitanya dimaklumkan bahawa tuan/puan dilantik sebagai " . self::v($pos, 'JAWATAN') . ($branch !== '' ? ' di cawangan ' . $branch : '') . " FIX MOBILE berkuat kuasa mulai " . $eff . ".\n\nGaji pokok: " . $rm($p['salary_sen'] ?? null) . ($p['allowance_sen'] ?? null ? "\nElaun: " . $rm($p['allowance_sen']) : '') . "\nJenis pekerjaan: " . self::v($emp, 'JENIS') . "\nWaktu dan tempat kerja: [ISI BUTIRAN]\n\nSila tandatangan sebagai tanda penerimaan perlantikan ini." . $tail];
            case 'offer':
                return ['Tawaran pekerjaan', $head . "TAWARAN PEKERJAAN\n\nKami dengan sukacitanya menawarkan jawatan " . self::v($pos, 'JAWATAN') . ($branch !== '' ? ' (' . $branch . ')' : '') . " kepada tuan/puan, berkuat kuasa mulai " . $eff . ".\n\nGaji pokok: " . $rm($p['salary_sen'] ?? null) . "\nJenis pekerjaan: " . self::v($emp, 'JENIS') . "\nTempoh percubaan: [ISI BUTIRAN]\n\nTawaran ini sah selama " . $days . " hari dari tarikh surat. Sila tandatangan dan kembalikan salinan sebagai tanda penerimaan." . $tail];
            case 'contract':
                return ['Kontrak pekerjaan', $head . "KONTRAK PEKERJAAN: " . self::v($pos, 'JAWATAN') . "\n\nSurat ini ialah perjanjian kontrak pekerjaan antara FIX MOBILE dan tuan/puan bagi jawatan " . self::v($pos, 'JAWATAN') . ($branch !== '' ? ' di ' . $branch : '') . ".\n\n1. TEMPOH: " . $eff . " hingga " . self::d($x['end_date'] ?? null) . "\n2. GAJI DAN ELAUN: " . $rm($p['salary_sen'] ?? null) . "\n3. WAKTU KERJA, REHAT, CUTI DAN OT: [ISI BUTIRAN]\n4. TUGAS DAN TANGGUNGJAWAB: [ISI BUTIRAN]\n5. PENAMATAN: Mengikut Akta Kerja 1955.\n\nKedua-dua pihak bersetuju mematuhi terma dan syarat yang dinyatakan dalam kontrak ini." . $tail];
            case 'confirm':
                return ['Pengesahan jawatan', $head . "PENGESAHAN JAWATAN\n\nSetelah menilai prestasi tuan/puan, dimaklumkan bahawa tuan/puan disahkan dalam jawatan " . self::v($pos, 'JAWATAN') . " berkuat kuasa " . $eff . "." . ($matter !== '[ISI BUTIRAN]' ? "\n\nCatatan: " . $matter : '') . $tail];
            case 'salary':
                return ['Pelarasan gaji', $head . "PELARASAN GAJI\n\nDimaklumkan bahawa gaji pokok tuan/puan dilaraskan kepada " . self::v(($x['salary'] ?? '') !== '' ? 'RM ' . $x['salary'] : null, 'GAJI BAHARU') . " berkuat kuasa " . $eff . ".\n\nGaji semasa: " . $rm($p['salary_sen'] ?? null) . ($matter !== '[ISI BUTIRAN]' ? "\nSebab: " . $matter : '') . $tail];
            case 'show_cause':
                return ['Surat tunjuk sebab', $head . "SURAT TUNJUK SEBAB\n\nPerkara: " . $matter . "\n\nTuan/puan dikehendaki memberi penjelasan bertulis dalam tempoh " . $days . " hari dari tarikh surat ini" . (($x['effective_date'] ?? '') !== '' ? ' (kejadian: ' . $eff . ')' : '') . ". Kegagalan berbuat demikian akan menyebabkan syarikat mengambil keputusan berdasarkan fakta sedia ada." . $tail];
            case 'warning':
                return ['Surat amaran', $head . "SURAT AMARAN\n\nPerkara: " . $matter . "\n\nBerdasarkan siasatan, tuan/puan didapati melanggar peraturan syarikat" . (($x['effective_date'] ?? '') !== '' ? ' pada ' . $eff : '') . ". Surat amaran ini dikeluarkan dan akan direkodkan dalam fail peribadi. Kesalahan berulang boleh membawa tindakan disiplin lanjut." . $tail];
            case 'termination':
                return ['Surat penamatan perkhidmatan', $head . "SURAT PENAMATAN PERKHIDMATAN\n\nDimaklumkan bahawa perkhidmatan tuan/puan sebagai " . self::v($pos, 'JAWATAN') . " ditamatkan berkuat kuasa " . $eff . "; hari akhir bertugas " . self::d($x['end_date'] ?? null) . ".\n\nSebab: " . $matter . "\n\nBayaran gaji akhir dan pemulangan aset syarikat hendaklah diselesaikan mengikut seksyen 20 Akta Kerja 1955." . $tail];
            default:
                return ['Surat HR', $head . $matter . $tail];
        }
    }

    /** @return array<string,string> ralat */
    public function make(array $actor, array $p, string $kind, array $in): array
    {
        if (!can_manage_staff($actor)) throw new DomainException('Akses ditolak.');
        if (!isset(self::KINDS[$kind])) return ['kind' => 'Pilih jenis surat.'];
        $err = [];
        $x = [];
        foreach (['effective_date', 'end_date'] as $k) {
            $v = is_string($in[$k] ?? null) ? trim($in[$k]) : '';
            $dt = $v === '' ? null : DateTimeImmutable::createFromFormat('!Y-m-d', $v);
            if ($v !== '' && ($dt === false || $dt->format('Y-m-d') !== $v)) $err[$k] = 'Tarikh tidak sah.';
            $x[$k] = $v;
        }
        $x['matter'] = mb_substr(trim(is_string($in['matter'] ?? null) ? $in['matter'] : ''), 0, 1000);
        $d = is_string($in['days'] ?? null) ? trim($in['days']) : '';
        if ($d !== '' && (!ctype_digit($d) || (int) $d < 1 || (int) $d > 90)) $err['days'] = 'Hari 1-90.';
        $x['days'] = $d;
        $sal = is_string($in['salary'] ?? null) ? trim($in['salary']) : '';
        if ($sal !== '' && FmRepair::parseMoney($sal) === null) $err['salary'] = 'Jumlah tidak sah.';
        $x['salary'] = $sal === '' ? '' : number_format((int) FmRepair::parseMoney($sal) / 100, 2);
        if (in_array($kind, ['show_cause', 'warning', 'termination', 'general'], true) && $x['matter'] === '') $err['matter'] = 'Perkara / fakta diperlukan.';
        if ($err) return $err;
        [$subject, $body] = self::render($kind, $p, $x);
        $this->db->prepare('INSERT INTO fm_v2_staff_letters (user_id, kind, subject, body, effective_date, created_by) VALUES (?,?,?,?,?,?)')
            ->execute([(int) $p['id'], $kind, $subject, $body, $x['effective_date'] !== '' ? $x['effective_date'] : null, $actor['id']]);
        return [];
    }

    /** @return array<string,string> ralat */
    public function save(array $actor, int $uid, int $id, string $subject, string $body, bool $publish): array
    {
        if (!can_manage_staff($actor)) throw new DomainException('Akses ditolak.');
        $l = $this->find($uid, $id);
        if ($l === null || $l['status'] !== 'draft') return ['letter' => 'Surat tidak boleh diubah.'];
        $subject = mb_substr(trim($subject), 0, 160);
        $body = mb_substr(trim($body), 0, 20000);
        if ($subject === '' || $body === '') return ['body' => 'Subjek dan kandungan diperlukan.'];
        if ($publish && str_contains($body, '[ISI ')) return ['body' => 'Masih ada ruang [ISI ...] belum diisi. Lengkapkan sebelum terbit.'];
        $this->db->prepare('UPDATE fm_v2_staff_letters SET subject = ?, body = ?, status = ?, published_at = ? WHERE id = ? AND user_id = ? AND status = "draft"')
            ->execute([$subject, $body, $publish ? 'published' : 'draft', $publish ? date('Y-m-d H:i:s') : null, $id, $uid]);
        return [];
    }

    public function delete(array $actor, int $uid, int $id): void
    {
        if (!can_manage_staff($actor)) throw new DomainException('Akses ditolak.');
        $this->db->prepare('DELETE FROM fm_v2_staff_letters WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
    }
}
