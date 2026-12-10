<?php
declare(strict_types=1);
require_once __DIR__ . '/repair.php';

function can_manage_staff(array $actor): bool {
    return ($actor['role'] ?? null) === 'owner' && (int)($actor['active'] ?? 0) === 1;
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
    if (!can_manage_staff($actor)) throw new DomainException('Akses ditolak.');
    $where = "u.role IN ('staff','admin')";
    $params = [];
    if (($f['q'] ?? '') !== '') {
        $like = '%' . addcslashes((string) $f['q'], '\\%_') . '%';
        $where .= ' AND (u.username LIKE ? OR p.full_name LIKE ? OR p.phone LIKE ?)';
        array_push($params, $like, $like, $like);
    }
    if ((int) ($f['branch'] ?? 0) > 0) { $where .= ' AND u.branch_id = ?'; $params[] = (int) $f['branch']; }
    if (($f['position'] ?? '') !== '') { $where .= ' AND p.position = ?'; $params[] = (string) $f['position']; }
    $q = $pdo->prepare("SELECT u.id, u.username, u.role, u.active, u.branch_id, b.name AS branch_name, p.full_name, p.position, p.phone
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
    if (!in_array($action, ['reset', 'branch', 'disable', 'enable'], true)) throw new InvalidArgumentException('Tindakan tidak sah.');
    $r = $pdo->prepare("SELECT role FROM fm_v2_users WHERE username = ? AND role IN ('staff','admin')");
    $r->execute([$name]);
    $role = $r->fetchColumn();
    if (!is_string($role)) throw new InvalidArgumentException('Akaun staff tidak dijumpai.');
    if ($action === 'reset') {
        $hash = staff_hash($input['password'] ?? null, $input['confirm'] ?? null, $role);
        $q = $pdo->prepare("UPDATE fm_v2_users SET password_hash = ?, session_version = session_version + 1 WHERE username = ? AND role IN ('staff','admin')");
        $q->execute([$hash,$name]);
    } elseif ($action === 'branch') {
        $branch = staff_branch($pdo, $input['branch_id'] ?? null);
        $q = $pdo->prepare("UPDATE fm_v2_users SET branch_id = ?, session_version = session_version + 1 WHERE username = ? AND role IN ('staff','admin') AND NOT (branch_id <=> ?)");
        $q->execute([$branch,$name,$branch]);
        if ($q->rowCount() === 0) return; // cawangan sama: tiada perubahan
    } else {
        $q = $pdo->prepare("UPDATE fm_v2_users SET active = ?, session_version = session_version + 1 WHERE username = ? AND role IN ('staff','admin')");
        $q->execute([$action === 'enable' ? 1 : 0,$name]);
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
    public const ROLES = ['staff' => 'Staf', 'admin' => 'Admin cawangan'];
    public const STATES = ['Johor', 'Kedah', 'Kelantan', 'Melaka', 'Negeri Sembilan', 'Pahang', 'Perak', 'Perlis', 'Pulau Pinang', 'Sabah', 'Sarawak', 'Selangor', 'Terengganu', 'WP Kuala Lumpur', 'WP Labuan', 'WP Putrajaya'];
    /** Medan yang boleh disimpan bagi setiap tab profil. */
    public const TABS = [
        'personal' => ['full_name', 'ic', 'dob', 'gender', 'marital', 'nationality'],
        'employment' => ['position', 'employment_type', 'start_date', 'appointed_date'],
        'contact' => ['phone', 'email', 'address', 'postcode', 'state', 'emergency_name', 'emergency_phone'],
        'payroll' => ['bank_name', 'bank_acc', 'salary', 'allowance', 'attendance_allowance', 'commission', 'epf_no', 'socso_no'],
        'education' => ['edu_level', 'edu_institution', 'edu_field', 'edu_year'],
    ];

    public function __construct(private PDO $db) {}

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
        $username = '';
        try { $username = staff_username($in['username'] ?? null); } catch (InvalidArgumentException $e) { $errors['username'] = $e->getMessage(); }
        $hash = '';
        try { $hash = staff_hash($in['password'] ?? null, $in['confirm'] ?? null, $role); } catch (InvalidArgumentException $e) { $errors['password'] = $e->getMessage(); }
        $branch = 0;
        try { $branch = staff_branch($this->db, $in['branch_id'] ?? null); } catch (InvalidArgumentException $e) { $errors['branch_id'] = $e->getMessage(); }
        $vals = $this->validate(['full_name', 'ic', 'phone', 'position', 'start_date'], $in, $errors);
        if (($vals['full_name'] ?? null) === null) $errors['full_name'] = 'Nama penuh diperlukan.';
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

    /** Akaun + profil (IC/akaun bank dinyahsulit untuk owner). @return array<string,mixed>|null */
    public function find(array $actor, string $username): ?array
    {
        if (!can_manage_staff($actor)) throw new DomainException('Akses ditolak.');
        $q = $this->db->prepare("SELECT u.id, u.username, u.role, u.active, u.branch_id, b.name AS branch_name, p.*,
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
        return $r;
    }

    /** Simpan satu tab profil. @return array{ok:bool,errors?:array<string,string>} */
    public function save(array $actor, string $username, string $tab, array $in): array
    {
        if (!can_manage_staff($actor)) throw new DomainException('Akses ditolak.');
        if (!isset(self::TABS[$tab])) return ['ok' => false, 'errors' => ['tab' => 'Tab tidak sah.']];
        $u = $this->find($actor, $username);
        if ($u === null) return ['ok' => false, 'errors' => ['user' => 'Staf tidak dijumpai.']];
        $errors = [];
        $vals = $this->validate(self::TABS[$tab], $in, $errors);
        if ($tab === 'personal' && ($vals['full_name'] ?? null) === null) $errors['full_name'] = 'Nama penuh diperlukan.';
        if ($errors) return ['ok' => false, 'errors' => $errors];
        $this->db->beginTransaction();
        try {
            $this->db->prepare('INSERT IGNORE INTO fm_v2_staff_profiles (user_id, full_name, updated_by) VALUES (?, ?, ?)')->execute([$u['id'], $u['username'], $actor['id']]);
            $this->write($u['id'], $vals, (int) $actor['id']);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true];
    }

    /** @param array<string,?string> $vals */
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
                case 'address':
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
                case 'epf_no': case 'socso_no':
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
