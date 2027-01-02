<?php
declare(strict_types=1);
// V2.05 Repair, stok alat ganti dan bayaran (testing). Setiap tindakan disemak kebenaran
// di halaman DAN di sini. Owner: semua cawangan. Admin/staff: cawangan sendiri sahaja.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/points.php';

const FM_PERMISSIONS = [
    'owner' => ['*'],
    // Management: LIHAT sahaja bagi tiket/invois Repair semua cawangan (tiada create/update/bayaran/refund/assign). Stok & Opay tidak berubah.
    'admin' => ['repair.view', 'parts.view', 'parts.manage', 'parts.receive', 'parts.defect', 'expense.manage',
                'transfer.request', 'transfer.ship', 'transfer.receive', 'pos.view', 'pos.discount', 'pos.refund', 'point.manage', 'supplier.manage'], // V2.358: Management tiada pos.sell (tiada jualan baru Opay)
    'staff' => ['repair.view', 'repair.create', 'repair.update', 'repair.parts', 'repair.charge', 'payment.create', 'part.refund', 'parts.view', 'parts.receive', 'parts.defect',
                'transfer.request', 'transfer.receive', 'pos.view', 'pos.sell', 'pos.refund', 'point.manage'],
];
final class FmForbidden extends RuntimeException {}
/** Akaun kaunter: peranan staf dengan jawatan Kaunter, atau profil bernama "Kaunter <cawangan>". Dicache setiap permintaan. */
function fm_is_counter(array $user): bool {
    static $cache = [];
    if (($user['role'] ?? '') !== 'staff' || !isset($user['id'])) return false;
    $id = (int) $user['id'];
    if (!isset($cache[$id])) {
        try {
            $q = db()->prepare("SELECT 1 FROM fm_v2_staff_profiles p JOIN fm_v2_users u ON u.id = p.user_id LEFT JOIN fm_v2_branches b ON b.id = u.branch_id WHERE u.id = ? AND (p.position = 'counter' OR p.full_name = CONCAT('Kaunter ', b.name))");
            $q->execute([$id]);
            $cache[$id] = (bool) $q->fetchColumn();
        } catch (Throwable $ex) { $cache[$id] = false; }
    }
    return $cache[$id];
}
function fm_can(array $user, string $permission): bool {
    if ((int)($user['active'] ?? 0) !== 1) return false;
    // Paparan baca sahaja (tiket cawangan lain untuk Management): hanya kebenaran lihat.
    if (!empty($user['ro']) && !in_array($permission, ['repair.view', 'parts.view'], true)) return false;
    $perms = FM_PERMISSIONS[(string)($user['role'] ?? '')] ?? [];
    // Kaunter: boleh rekod Pembelian & Belanja cawangan sendiri (disekat ikut cawangan di inventory.php).
    if ($permission === 'expense.manage' && fm_is_counter($user)) return true;
    // Halaman Pelanggan / point: staf biasa disekat; hanya akaun Kaunter (peranan staf), admin cawangan dan owner.
    if ($permission === 'point.manage' && ($user['role'] ?? '') === 'staff') return fm_is_counter($user);
    return in_array('*', $perms, true) || in_array($permission, $perms, true);
}
function fm_require(array $user, string $permission): void {
    if (!fm_can($user, $permission)) throw new FmForbidden($permission);
}

/**
 * Logik tiket repair. Semua akses diskop mengikut cawangan pengguna:
 * admin nampak semua cawangan; pengguna lain hanya cawangan sendiri.
 */
final class FmRepair
{
    public const STATUSES = [
        'received' => 'Diterima',
        'diagnosing' => 'Diagnosis',
        'waiting_parts' => 'Tunggu alat ganti',
        'repairing' => 'Sedang dibaiki',
        'ready' => 'Siap untuk diambil',
        'rejected' => 'Tak dapat dibaiki',
        'collected' => 'Sudah diambil',
        'cancelled' => 'Dibatalkan',
    ];

    public const DISPLAY_STATUSES = ['Delivered', 'Complete', 'Reject', 'Repair', 'Pending', 'Return', 'Cancelled'];
    public static function displayStatus(array $r): string
    {
        $status = (string) ($r['status'] ?? '');
        if (($r['kind'] ?? '') === 'warranty' && in_array($status, ['received', 'diagnosing', 'waiting_parts', 'repairing', 'ready', 'rejected'], true)) return 'Return';
        return match ($status) {
            'collected' => 'Delivered', 'ready' => 'Complete', 'rejected' => 'Reject',
            'diagnosing', 'repairing' => 'Repair', 'received', 'waiting_parts' => 'Pending',
            'cancelled' => 'Cancelled', default => $status,
        };
    }

    /** V2.118 Pilihan status Edit invois ikut nama status tiket: kumpulan => status sebenar yang disimpan. */
    public const EDIT_STATUS_OPTIONS = ['received' => 'Pending', 'repairing' => 'Repair', 'ready' => 'Complete', 'rejected' => 'Reject', 'collected' => 'Delivered', 'cancelled' => 'Cancelled'];

    /** Kumpulan paparan sesuatu status (Pending = received/waiting_parts, Repair = diagnosing/repairing). */
    public static function statusGroup(string $status): string
    {
        return self::EDIT_STATUS_OPTIONS[$status] ?? match ($status) {
            'waiting_parts' => 'Pending', 'diagnosing' => 'Repair', default => $status,
        };
    }

    /** Fixed SQL predicates, never interpolate request input. */
    public static function displayStatusFilter(string $group): ?string
    {
        $normal = "(r.kind IS NULL OR r.kind <> 'warranty')";
        return match ($group) {
            'Delivered' => "r.status = 'collected'",
            'Complete' => "r.status = 'ready' AND {$normal}",
            'Reject' => "r.status = 'rejected' AND {$normal}",
            'Repair' => "r.status IN ('diagnosing','repairing') AND {$normal}",
            'Pending' => "r.status IN ('received','waiting_parts') AND {$normal}",
            'Return' => "r.kind = 'warranty' AND r.status IN ('received','diagnosing','waiting_parts','repairing','ready','rejected')",
            'Cancelled' => "r.status = 'cancelled'",
            default => null,
        };
    }

    /** Peralihan status yang dibenarkan. collected dan cancelled adalah muktamad. */
    private const TRANSITIONS = [
        'received' => ['repairing', 'diagnosing', 'waiting_parts', 'cancelled'],
        'diagnosing' => ['waiting_parts', 'repairing', 'rejected', 'cancelled'],
        'waiting_parts' => ['repairing', 'ready', 'rejected', 'cancelled'],
        'repairing' => ['ready', 'waiting_parts', 'rejected', 'cancelled'],
        'ready' => ['collected', 'repairing'],
        'rejected' => ['collected', 'repairing'],
        'collected' => [],
        'cancelled' => [],
    ];

    public const REPORT_TAGS = ['LCD SET', 'BATTERY', 'PORT CAS', 'TROUBLESHOOT', 'TEST OK', 'WAITING PART'];

    /** Allowlisted quick reports plus free text, recorded in existing status history. */
    public static function smartReport(string $to, array $tags, string $note): array
    {
        $note = trim($note);
        $manual = array_filter(preg_split('/\r\n|\r|\n/', $note), static fn(string $line): bool => trim($line) !== '' && !in_array(trim($line), self::REPORT_TAGS, true));
        if (in_array($to, ['rejected', 'cancelled'], true) && !$manual) return ['ok'=>false, 'error'=>'Nyatakan sebab dalam catatan.'];
        $tags = array_values(array_intersect(self::REPORT_TAGS, array_filter($tags, 'is_string')));
        if (count($tags) > 1) return ['ok'=>false, 'error'=>'Pilih satu laporan pantas sahaja.'];
        // JS already puts the selected report in the note; the no-JS form still works.
        $lines = array_map('trim', preg_split('/\r\n|\r|\n/', $note));
        if ($tags && in_array($tags[0], $lines, true)) $tags = [];
        $report = implode(', ', $tags) . ($tags && $note !== '' ? ' — ' : '') . $note;
        if (mb_strlen($report) > 500) return ['ok'=>false, 'error'=>'Jumlah laporan dan catatan maksimum 500 aksara.'];
        return ['ok'=>true, 'note'=>$report];
    }

    public const FINAL = ['collected', 'cancelled'];
    /** Mod bayaran (sama seperti sistem lama dan POS). Kunci <= 10 aksara (lajur method VARCHAR(10)). */
    public const METHODS = ['cash' => 'Tunai', 'bankin' => 'Bank in', 'cash_tf' => 'Tunai & transfer', 'card' => 'Kad kredit', 'debit' => 'Kad debit', 'transfer' => 'Transfer', 'tng' => 'Touch N Go eWallet'];
    /** Kod lama dalam data sedia ada; hanya untuk paparan, tidak boleh dipilih lagi. */
    public const METHODS_LEGACY = ['ewallet' => 'E-wallet', 'boost' => 'Boost', 'drawing' => 'Drawing', 'voucher' => 'Voucher RM 10'];
    /** V2.37 Voucher RM10: direkod sebagai satu baris bayaran (kaedah 'voucher') supaya baki, resit dan laporan guna data sedia ada. Sekali setiap tiket. */
    public const VOUCHER_SEN = 1000;
    public const VOUCHER_METHOD = 'voucher';

    public static function methodLabel(string $method): string
    {
        return self::METHODS[$method] ?? self::METHODS_LEGACY[$method] ?? $method;
    }
    /** Anggaran masa repair. Nilai = minit; 'pkg' ikut pakej; 'today' = hari ini jam 9 malam. */
    public const DUE = ['pkg' => 'Ikut pakej', '60' => '1 jam', '180' => '3 jam', 'today' => 'Hari ini', '1440' => '1 hari', '4320' => '3 hari', '10080' => '1 minggu'];
    public const DAMAGES = ['LCD', 'Bateri', 'Port cas', 'Kamera', 'Speaker / mic', 'Butang', 'Software', 'Lain-lain'];
    /** V2.16 waranti asas (hari) dan tambahan berbayar (hari), ikut pilihan sistem lama. */
    public const WARRANTY = [0 => 'Tiada waranti', 7 => '1 minggu', 30 => '1 bulan', 90 => '3 bulan', 180 => '6 bulan'];
    public const WARRANTY_EXTRA = [0 => 'Tiada tambahan', 30 => '+1 bulan', 60 => '+2 bulan', 90 => '+3 bulan', 180 => '+6 bulan', 365 => '+12 bulan'];
    /** Status di mana peranti menunggu diambil (tidak dikira lewat / beban juruteknik). */
    public const WAITING = ['ready', 'rejected'];
    public const PASSCODE_TYPES = ['none' => 'Tiada password', 'pin' => 'PIN / kata laluan', 'pattern' => 'Corak (pattern)'];

    public function __construct(private PDO $db) {}

    /** @param array<string,mixed> $user */
    /** Owner nampak dan pilih semua cawangan; admin/staff hanya cawangan sendiri. */
    public static function isAdmin(array $user): bool
    {
        return ($user['role'] ?? '') === 'owner';
    }

    /** Owner dan Management (admin) boleh LIHAT semua cawangan; tulis/ubah kekal ikut scope() (admin: cawangan sendiri). */
    public static function canViewAll(array $user): bool
    {
        return in_array($user['role'] ?? '', ['owner', 'admin'], true);
    }

    /** Pengguna untuk satu baris: Management di tiket cawangan lain = baca sahaja (tiada butang tindakan). */
    public static function rowUser(array $user, array $row): array
    {
        if (($user['role'] ?? '') === 'admin' && isset($row['branch_id']) && (int) $row['branch_id'] !== (int) ($user['branch_id'] ?? 0)) {
            return $user + ['ro' => 1];
        }
        return $user;
    }

    /** Skop BACA sahaja. Jangan guna untuk tulis. @return array{0:string,1:list<int>} */
    public static function readScope(array $user, string $col = 'r.branch_id'): array
    {
        return self::canViewAll($user) ? ['1 = 1', []] : self::scope($user, $col);
    }

    /** @return list<string> */
    public static function nextStatuses(string $status): array
    {
        return self::TRANSITIONS[$status] ?? [];
    }

    /** Tukar "150.50" kepada 15050 sen. null jika tidak sah. */
    public static function parseMoney(string $input): ?int
    {
        $input = trim(str_replace(',', '', $input));
        if ($input === '') {
            return 0;
        }
        if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $input)) {
            return null;
        }
        [$rm, $sen] = array_pad(explode('.', $input, 2), 2, '0');
        return (int) $rm * 100 + (int) str_pad($sen, 2, '0');
    }

    public static function formatMoney(int $sen): string
    {
        return 'RM ' . number_format($sen / 100, 2);
    }

    /** Validate intake damage choices; a Special Case may stand alone. */
    public static function intakeIssue(array $input, ?array $package): array
    {
        $picked = array_values(array_intersect(self::DAMAGES, array_filter((array) ($input['damage'] ?? []), 'is_string')));
        $detail = is_string($input['issue'] ?? null) ? trim($input['issue']) : '';
        $special = ($package['kind'] ?? '') === 'special';
        $issue = trim(implode(', ', $picked) . ($picked && $detail !== '' ? ' — ' : '') . $detail);
        $errors = [];
        if ($special && ($picked !== [] || $detail !== '')) {
            $errors['package_id'] = 'Pilih kerosakan atau Special Case sahaja, bukan kedua-duanya.';
        } elseif ($special && $issue === '') {
            $issue = (string) $package['name'];
        } elseif (!$special && ($picked === [] || in_array('Lain-lain', $picked, true)) && $detail === '') {
            $errors['issue'] = 'Pilih kerosakan atau nyatakan kerosakan.';
        }
        if (mb_strlen($issue) > 2000) $errors['issue'] = 'Kerosakan terlalu panjang (maks 2000 aksara).';
        return ['issue' => $issue, 'errors' => $errors];
    }

    /**
     * @param array<string,mixed> $user
     * @param array<string,mixed> $input
     * @return array{ok:true,id:int}|array{ok:false,errors:array<string,string>}
     */
    public function create(array $user, array $input): array
    {
        fm_require($user, 'repair.create');
        $s = static fn (string $k): string => trim((string) ($input[$k] ?? ''));
        $errors = [];

        $branchId = self::isAdmin($user) ? (int) ($input['branch_id'] ?? 0) : (int) ($user['branch_id'] ?? 0);
        if ($branchId <= 0 || !$this->branchExists($branchId)) {
            $errors['branch_id'] = 'Cawangan tidak sah.';
        }

        $name = $s('customer_name');
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['customer_name'] = 'Nama pelanggan diperlukan (maks 100 aksara).';
        }
        $phone = preg_replace('/[\s-]/', '', $s('customer_phone'));
        if (!preg_match('/^\+?\d{9,15}$/', $phone)) {
            $errors['customer_phone'] = 'Nombor telefon tidak sah.';
        }
        $brand = $s('device_brand');
        if ($brand === '' || mb_strlen($brand) > 50) {
            $errors['device_brand'] = 'Jenama diperlukan.';
        }
        $model = $s('device_model');
        if ($model === '' || mb_strlen($model) > 80) {
            $errors['device_model'] = 'Model diperlukan.';
        }
        $serial = $s('serial_imei');
        if ($serial !== '' && !preg_match('/^[A-Za-z0-9-]{4,40}$/', $serial)) {
            $errors['serial_imei'] = 'Serial/IMEI tidak sah.';
        }
        $estimate = self::parseMoney($s('estimate'));
        $deposit = self::parseMoney($s('deposit'));
        if ($estimate === null) {
            $errors['estimate'] = 'Anggaran tidak sah.';
        }
        if ($deposit === null) {
            $errors['deposit'] = 'Deposit tidak sah.';
        }
        $depositMethod = $s('deposit_method') ?: 'cash';
        if ($deposit > 0 && !isset(self::METHODS[$depositMethod])) {
            $errors['deposit'] = 'Kaedah bayaran tidak sah.';
        }
        // Satu tiket = satu pakej (biasa ATAU Special Case), atau tiada.
        $package = null;
        if ($s('package_id') !== '') {
            $package = $this->package((int) $s('package_id'));
            if ($package === null) {
                $errors['package_id'] = 'Pakej tidak sah.';
            }
        }
        $intake = self::intakeIssue($input, $package);
        $issue = $intake['issue'];
        $errors += $intake['errors'];
        if ($estimate === 0 && $s('estimate') === '' && $package !== null) {
            $estimate = (int) $package['price_sen'];
        }
        if ($estimate !== null && $deposit !== null && $estimate > 0 && $deposit > $estimate) {
            $errors['deposit'] = 'Deposit melebihi anggaran.';
        }
        $due = $s('due') ?: 'pkg';
        if (!isset(self::DUE[$due])) {
            $errors['due'] = 'Anggaran masa tidak sah.';
        }
        $dueMinutes = $due === 'pkg' ? ($package !== null ? (int) $package['est_minutes'] : null) : ($due === 'today' ? null : (int) $due);
        $tech = null;
        if ($s('assigned_to') !== '') {
            $tech = (int) $s('assigned_to');
            if (!isset($errors['branch_id']) && !$this->isTechnician($tech, $branchId)) {
                $errors['assigned_to'] = 'Juruteknik tidak sah untuk cawangan ini.';
            }
            if (!isset($errors['branch_id']) && !isset($errors['assigned_to']) && ($capErr = $this->capError($tech)) !== null) {
                if (!(self::canOverrideCap($user) && $s('cap_override') === '1' && $s('cap_reason') !== '')) {
                    $errors['assigned_to'] = $capErr . (self::canOverrideCap($user) ? ' Tandakan "Langkau had" dan isi sebab untuk teruskan.' : ' Pilih technician lain.');
                }
            }
        }
        $customerNote = $s('customer_note');
        if (mb_strlen($customerNote) > 500) {
            $errors['customer_note'] = 'Catatan terlalu panjang (maks 500).';
        }
        $techNotes = $s('tech_notes');
        if (mb_strlen($techNotes) > 2000) {
            $errors['tech_notes'] = 'Nota juruteknik terlalu panjang.';
        }
        $pcType = $s('passcode_type') ?: 'none';
        $passcode = (string) ($input['passcode'] ?? '');
        if (!isset(self::PASSCODE_TYPES[$pcType])) {
            $errors['passcode'] = 'Jenis password tidak sah.';
        } elseif ($pcType === 'none') {
            $passcode = '';
        } elseif ($passcode === '' || strlen($passcode) > 40 || preg_match('/[\x00-\x1f\x7f]/', $passcode)) {
            $errors['passcode'] = 'Masukkan password telefon (maks 40 aksara).';
        } elseif (FmSecret::key() === null) {
            $errors['passcode'] = 'Simpanan password belum disetup oleh owner.';
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }

        $this->db->beginTransaction();
        try {
            $this->db->prepare('INSERT INTO fm_v2_repairs (branch_id, customer_name, customer_phone, device_brand, device_model, serial_imei, issue, estimate_sen, status, created_by, package_id, assigned_to, customer_note, tech_notes, passcode_type) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$branchId, $name, $phone, $brand, $model, $serial === '' ? null : $serial, $issue, $estimate, 'received', $user['id'],
                    $package['id'] ?? null, $tech, $customerNote === '' ? null : $customerNote, $techNotes === '' ? null : $techNotes, $pcType]);
            $id = (int) $this->db->lastInsertId();
            $this->db->prepare('UPDATE fm_v2_repairs SET ticket_no = ? WHERE id = ?')
                ->execute([sprintf('R%s-%06d', date('y'), $id), $id]);
            if ($due === 'today') {
                $this->db->prepare("UPDATE fm_v2_repairs SET due_at = GREATEST(NOW() + INTERVAL 1 HOUR, CONCAT(CURDATE(), ' 21:00:00')) WHERE id = ?")->execute([$id]);
            } elseif ($dueMinutes !== null) {
                $this->db->prepare('UPDATE fm_v2_repairs SET due_at = NOW() + INTERVAL ? MINUTE WHERE id = ?')->execute([$dueMinutes, $id]);
            }
            if ($passcode !== '') {
                $this->db->prepare('UPDATE fm_v2_repairs SET passcode_enc = ? WHERE id = ?')->execute([FmSecret::seal($passcode, $id), $id]);
            }
            $this->logStatus($id, null, 'received', null, (int) $user['id']);
            if ($deposit > 0) {
                $this->insertPayment($id, 'deposit', $depositMethod, $deposit, null, null, (int) $user['id']);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true, 'id' => $id];
    }

    /**
     * @param array<string,mixed> $user
     * @return list<array<string,mixed>>
     */
    public function list(array $user, ?string $status = null, string $search = '', int $limit = 100): array
    {
        fm_require($user, 'repair.view');
        [$where, $params] = self::readScope($user);
        if ($status !== null && str_starts_with($status, 'group:')) {
            $filter = self::displayStatusFilter(substr($status, 6));
            $where .= $filter !== null ? ' AND (' . $filter . ')' : ' AND 1 = 0';
        } elseif ($status !== null && isset(self::STATUSES[$status])) {
            $where .= ' AND r.status = ?';
            $params[] = $status;
        }
        $search = trim($search);
        if ($search !== '') {
            $where .= ' AND (r.ticket_no LIKE ? OR r.customer_name LIKE ? OR r.customer_phone LIKE ? OR r.serial_imei LIKE ?)';
            $like = '%' . addcslashes($search, '%_\\') . '%';
            array_push($params, $like, $like, $like, $like);
        }
        $limit = max(1, min($limit, 500));
        $st = $this->db->prepare("SELECT r.*, b.name AS branch_name, p.name AS package_name, t.username AS tech_name, (r.due_at IS NOT NULL AND r.due_at < NOW() AND r.status NOT IN ('ready','rejected','collected','cancelled')) AS late FROM fm_v2_repairs r JOIN fm_v2_branches b ON b.id = r.branch_id LEFT JOIN fm_v2_service_packages p ON p.id = r.package_id LEFT JOIN fm_v2_users t ON t.id = r.assigned_to WHERE {$where} ORDER BY r.id DESC LIMIT {$limit}");
        $st->execute($params);
        return $st->fetchAll();
    }

    /**
     * Pulangkan null jika tiket tiada ATAU di luar skop pengguna (tidak bezakan, elak IDOR).
     * @param array<string,mixed> $user
     * @return array<string,mixed>|null
     */
    public function find(array $user, int $id): ?array
    {
        fm_require($user, 'repair.view');
        [$where, $params] = $this->scope($user);
        $st = $this->db->prepare("SELECT r.*, b.name AS branch_name, p.name AS package_name, p.kind AS package_kind, t.username AS tech_name, pr.ticket_no AS parent_no, IF(r.collected_at IS NOT NULL AND r.warranty_days + r.warranty_extra_days > 0, DATE(r.collected_at + INTERVAL (r.warranty_days + r.warranty_extra_days) DAY), NULL) AS warranty_until, (r.due_at IS NOT NULL AND r.due_at < NOW() AND r.status NOT IN ('ready','rejected','collected','cancelled')) AS late FROM fm_v2_repairs r JOIN fm_v2_branches b ON b.id = r.branch_id LEFT JOIN fm_v2_service_packages p ON p.id = r.package_id LEFT JOIN fm_v2_users t ON t.id = r.assigned_to LEFT JOIN fm_v2_repairs pr ON pr.id = r.parent_id WHERE r.id = ? AND {$where}");
        $st->execute([$id, ...$params]);
        $row = $st->fetch();
        return $row ? FmPoints::adjustTicket($this->db, $row) : null;
    }

    /** Seperti find() tetapi skop baca (Management nampak semua cawangan). Hanya untuk paparan, bukan tindakan ubah. */
    public function findForView(array $user, int $id): ?array
    {
        fm_require($user, 'repair.view');
        if (!self::canViewAll($user) || self::isAdmin($user)) {
            return $this->find($user, $id);
        }
        $st = $this->db->prepare('SELECT branch_id FROM fm_v2_repairs WHERE id = ?');
        $st->execute([$id]);
        $b = $st->fetchColumn();
        if ($b === false) {
            return null;
        }
        $r = $this->find(['branch_id' => (int) $b] + $user, $id); // cawangan tiket sahaja; pengguna asal tidak diubah
        return $r;
    }

    /** @return list<array<string,mixed>> */
    public function history(int $repairId): array
    {
        $st = $this->db->prepare('SELECT h.*, u.username FROM fm_v2_repair_history h JOIN fm_v2_users u ON u.id = h.changed_by WHERE h.repair_id = ? ORDER BY h.id');
        $st->execute([$repairId]);
        return $st->fetchAll();
    }

    /**
     * @param array<string,mixed> $user
     * @return array{ok:bool,error?:string}
     */
    public function changeStatus(array $user, int $id, string $to, string $note = '', ?string $expected = null): array
    {
        fm_require($user, 'repair.update');
        if ($to === 'cancelled') {
            fm_require($user, 'repair.cancel');
        }
        $note = trim($note);
        if (mb_strlen($note) > 500) {
            return ['ok' => false, 'error' => 'Nota terlalu panjang.'];
        }
        $this->db->beginTransaction();
        try {
            $this->lockRepair($user, $id);
            $repair = $this->find($user, $id);
            if ($repair === null) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Tiket tidak dijumpai.'];
            }
            $from = (string) $repair['status'];
            if ($expected !== null && $expected !== $from) {
                $this->db->rollBack();
                return ['ok'=>false, 'error'=>'Status sudah berubah. Semak status semasa dan cuba lagi.'];
            }
            if (!in_array($to, self::nextStatuses($from), true)) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Perubahan status tidak dibenarkan.'];
            }
            if ($to === 'cancelled' && $note === '') {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Sebab pembatalan diperlukan.'];
            }
            if ($to === 'rejected' && $note === '') {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Nyatakan sebab tidak dapat dibaiki.'];
            }
            if ($to === 'collected' && $this->summary($id)['balance_sen'] !== 0) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Baki mesti RM 0.00 sebelum peranti diambil.'];
            }
            // Kemas kini bersyarat: gagal jika status diubah serentak oleh orang lain.
            $st = $this->db->prepare('UPDATE fm_v2_repairs SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = ?');
            $st->execute([$to, $id, $from]);
            if ($st->rowCount() !== 1) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Tiket telah dikemas kini oleh orang lain. Muat semula.'];
            }
            if ($to === 'ready') {
                // Stok ditolak sekarang (semasa Siap), bukan semasa alat ganti ditambah.
                $short = $this->deductReserved($id, (int) $user['id']);
                if ($short !== null) {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'Stok tidak mencukupi untuk ' . $short . '. Kemas kini stok atau buang alat ganti itu.'];
                }
            }
            $this->logStatus($id, $from, $to, $note === '' ? null : $note, (int) $user['id']);
            if ($to === 'collected') {
                $this->db->prepare('UPDATE fm_v2_repairs SET collected_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$id]);
            }
            if ($to === 'rejected') {
                // Alat ganti yang belum ditolak dari stok dilepaskan semula.
                foreach ($this->parts($id) as $rp) {
                    if ((int) $rp['deducted'] === 0) {
                        $this->returnPart($rp, (int) $user['id']);
                    }
                }
            }
            if ($to === 'cancelled') {
                // Pulangkan semua alat ganti ke stok.
                foreach ($this->parts($id) as $rp) {
                    $this->returnPart($rp, (int) $user['id']);
                }
            }
            if (in_array($to, self::FINAL, true)) {
                // Password telefon tidak disimpan selepas tiket ditutup.
                $this->db->prepare('UPDATE fm_v2_repairs SET passcode_enc = NULL WHERE id = ?')->execute([$id]);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true];
    }

    /** @return array{parts_sen:int,labour_sen:int,total_sen:int,paid_sen:int,balance_sen:int} */
    public function summary(int $repairId): array
    {
        $st = $this->db->prepare('SELECT COALESCE(SUM(qty * unit_price_sen), 0) FROM fm_v2_repair_parts WHERE repair_id = ?');
        $st->execute([$repairId]);
        $parts = (int) $st->fetchColumn();
        $st = $this->db->prepare('SELECT labour_sen, warranty_extra_sen FROM fm_v2_repairs WHERE id = ?');
        $st->execute([$repairId]);
        $row = $st->fetch() ?: ['labour_sen' => 0, 'warranty_extra_sen' => 0];
        $labour = (int) $row['labour_sen'];
        $warranty = (int) $row['warranty_extra_sen'];
        $st = $this->db->prepare("SELECT COALESCE(SUM(CASE WHEN type = 'refund' THEN -amount_sen ELSE amount_sen END), 0) FROM fm_v2_repair_payments WHERE repair_id = ?");
        $st->execute([$repairId]);
        $paid = (int) $st->fetchColumn();
        $total = $parts + $labour + $warranty;
        return ['parts_sen' => $parts, 'labour_sen' => $labour, 'warranty_sen' => $warranty, 'total_sen' => $total, 'paid_sen' => $paid, 'balance_sen' => $total - $paid];
    }

    /** @return list<array<string,mixed>> */
    public function parts(int $repairId): array
    {
        $st = $this->db->prepare('SELECT rp.*, it.sku, it.barcode, it.name, it.warranty_months AS item_warranty, COALESCE(rp.warranty_months, it.warranty_months) AS line_warranty, p.qty AS stock_qty, IF(rp.deducted = 1, p.qty, p.qty - COALESCE((SELECT SUM(x.qty) FROM fm_v2_repair_parts x WHERE x.part_id = p.id AND x.deducted = 0), 0)) AS left_qty FROM fm_v2_repair_parts rp JOIN fm_v2_parts p ON p.id = rp.part_id JOIN fm_v2_items it ON it.id = p.item_id WHERE rp.repair_id = ? ORDER BY rp.id');
        $st->execute([$repairId]);
        return $st->fetchAll();
    }

    /** @return list<array<string,mixed>> */
    public function payments(int $repairId): array
    {
        $st = $this->db->prepare('SELECT pm.*, u.username FROM fm_v2_repair_payments pm JOIN fm_v2_users u ON u.id = pm.created_by WHERE pm.repair_id = ? ORDER BY pm.id');
        $st->execute([$repairId]);
        return $st->fetchAll();
    }

    /**
     * Alat ganti cawangan tiket yang ada stok.
     * @param array<string,mixed> $repair
     * @return list<array<string,mixed>>
     */
    public function availableParts(array $repair): array
    {
        $st = $this->db->prepare('SELECT * FROM (SELECT p.id, it.sku, it.name, it.price_sen, p.qty - COALESCE((SELECT SUM(x.qty) FROM fm_v2_repair_parts x WHERE x.part_id = p.id AND x.deducted = 0), 0) AS qty FROM fm_v2_parts p JOIN fm_v2_items it ON it.id = p.item_id WHERE p.branch_id = ? AND p.active = 1 AND it.active = 1) a WHERE qty > 0 ORDER BY name');
        $st->execute([(int) $repair['branch_id']]);
        return $st->fetchAll();
    }

    public const PICKER_PAGE_SIZE = 12;
    /** 12 item satu halaman: cawangan 12k+ baris perlu lebih daripada 500 halaman. */
    public const PICKER_MAX_PAGE = 2000;

    /** Inventory from the scoped ticket branch; stock excludes all outstanding reservations. */
    public function pickerCatalog(array $user, int $id, string $q = '', int $page = 1): array
    {
        fm_require($user, 'repair.parts');
        $r = $this->find($user, $id);
        if ($r === null || in_array($r['status'], self::FINAL, true)) throw new FmForbidden('repair.parts');
        $q = trim($q);
        $page = max(1, min(self::PICKER_MAX_PAGE, $page));
        $offset = ($page - 1) * self::PICKER_PAGE_SIZE;
        $limit = self::PICKER_PAGE_SIZE + 1;
        $where = 'p.branch_id = ? AND p.active = 1 AND it.active = 1 AND it.category = ?'; // V2.25: hanya kategori Alat ganti
        $params = [(int) $r['branch_id'], 'part'];
        if ($q !== '') {
            $where .= ' AND (it.name LIKE ? OR it.sku LIKE ? OR it.barcode LIKE ? OR it.brand LIKE ? OR it.category LIKE ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }
        $st = $this->db->prepare("SELECT p.id, it.sku, it.name, it.barcode, it.brand, it.category, it.price_sen, it.warranty_months,
            (it.image IS NOT NULL AND it.image <> '') AS has_image,
            p.qty - COALESCE((SELECT SUM(x.qty) FROM fm_v2_repair_parts x WHERE x.part_id = p.id AND x.deducted = 0), 0) AS qty,
            (SELECT s.qty - COALESCE((SELECT SUM(y.qty) FROM fm_v2_repair_parts y WHERE y.part_id = s.id AND y.deducted = 0), 0)
               FROM fm_v2_parts s JOIN fm_v2_branches sb ON sb.id = s.branch_id WHERE s.item_id = p.item_id AND sb.name = '" . FmParts::STORE_NAME . "' AND s.active = 1 LIMIT 1) AS store_qty
            FROM fm_v2_parts p JOIN fm_v2_items it ON it.id = p.item_id WHERE {$where} ORDER BY it.name, p.id LIMIT {$limit} OFFSET {$offset}");
        $st->execute($params);
        $rows = $st->fetchAll();
        $cnt = $this->db->prepare("SELECT COUNT(*) FROM fm_v2_parts p JOIN fm_v2_items it ON it.id = p.item_id WHERE {$where}");
        $cnt->execute($params);
        $total = (int) $cnt->fetchColumn();
        return ['rows' => array_slice($rows, 0, self::PICKER_PAGE_SIZE), 'more' => count($rows) > self::PICKER_PAGE_SIZE && $page < self::PICKER_MAX_PAGE, 'total' => $total, 'pages' => max(1, min(self::PICKER_MAX_PAGE, (int) ceil($total / self::PICKER_PAGE_SIZE)))];
    }

    /**
     * V2.24 Minta stok terus dari halaman Pilih alat ganti: permintaan ke Stor Utama untuk cawangan tiket,
     * masuk aliran Minta stok sedia ada (Pindah stok). Item yang sudah dipilih pada tiket tidak disentuh.
     * @return array{ok:bool,error?:string,id?:int}
     */
    public function requestStock(array $user, int $id, int $partId, int $qty, string $note): array
    {
        fm_require($user, 'repair.parts');
        fm_require($user, 'transfer.request');
        $r = $this->find($user, $id);
        if ($r === null || in_array($r['status'], self::FINAL, true)) {
            return ['ok' => false, 'error' => 'Tiket tidak dijumpai atau sudah ditutup.'];
        }
        if ($qty < 1 || $qty > 100000) {
            return ['ok' => false, 'error' => 'Kuantiti tidak sah.'];
        }
        $note = trim($note);
        if (mb_strlen($note) > 150) {
            return ['ok' => false, 'error' => 'Nota terlalu panjang.'];
        }
        $item = $this->db->prepare('SELECT item_id FROM fm_v2_parts WHERE id = ? AND branch_id = ? AND active = 1');
        $item->execute([$partId, (int) $r['branch_id']]);
        $itemId = $item->fetchColumn();
        if ($itemId === false) {
            return ['ok' => false, 'error' => 'Item tidak sah untuk cawangan tiket.'];
        }
        $store = $this->db->prepare('SELECT s.id, s.branch_id FROM fm_v2_parts s JOIN fm_v2_branches b ON b.id = s.branch_id WHERE s.item_id = ? AND b.name = ? AND s.active = 1 AND b.active = 1 LIMIT 1');
        $store->execute([(int) $itemId, FmParts::STORE_NAME]);
        $s = $store->fetch();
        if (!$s) {
            return ['ok' => false, 'error' => 'Item ini tiada rekod di ' . FmParts::STORE_NAME . '.'];
        }
        if ((int) $s['branch_id'] === (int) $r['branch_id']) {
            return ['ok' => false, 'error' => 'Tiket ini sudah di ' . FmParts::STORE_NAME . '.'];
        }
        require_once __DIR__ . '/inventory.php';
        $full = 'Tiket ' . $r['ticket_no'] . ($note !== '' ? ': ' . $note : '');
        return (new FmTransfers($this->db))->request($user, (int) $s['branch_id'], (int) $r['branch_id'], [(int) $s['id'] => $qty], $full);
    }

    /** @return array{ok:bool,error?:string} */
    public function setLabour(array $user, int $id, string $amount): array
    {
        fm_require($user, 'repair.charge');
        $sen = self::parseMoney($amount);
        if ($sen === null) {
            return ['ok' => false, 'error' => 'Caj upah tidak sah.'];
        }
        $repair = $this->find($user, $id);
        if ($repair === null) {
            return ['ok' => false, 'error' => 'Tiket tidak dijumpai.'];
        }
        if (in_array($repair['status'], self::FINAL, true)) {
            return ['ok' => false, 'error' => 'Tiket sudah ditutup.'];
        }
        $this->db->prepare('UPDATE fm_v2_repairs SET labour_sen = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$sen, $id]);
        return ['ok' => true];
    }

    /** @return array{ok:bool,error?:string} */
    public function addPart(array $user, int $id, int $partId, int $qty): array
    {
        fm_require($user, 'repair.parts');
        if ($qty < 1 || $qty > 100) {
            return ['ok' => false, 'error' => 'Kuantiti tidak sah.'];
        }
        $this->db->beginTransaction();
        try {
            $this->lockRepair($user, $id);
            $repair = $this->find($user, $id);
            if ($repair === null || in_array($repair['status'], self::FINAL, true)) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => $repair === null ? 'Tiket tidak dijumpai.' : 'Tiket sudah ditutup.'];
            }
            // Alat ganti mesti dari cawangan yang sama dengan tiket.
            // Kunci baris alat ganti; stok tersedia = stok - yang sudah ditempah tiket lain.
            $st = $this->db->prepare('SELECT p.id, it.price_sen, p.qty - COALESCE((SELECT SUM(x.qty) FROM fm_v2_repair_parts x WHERE x.part_id = p.id AND x.deducted = 0), 0) AS qty FROM fm_v2_parts p JOIN fm_v2_items it ON it.id = p.item_id WHERE p.id = ? AND p.branch_id = ? AND p.active = 1 AND it.active = 1 FOR UPDATE');
            $st->execute([$partId, (int) $repair['branch_id']]);
            $part = $st->fetch();
            if (!$part) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Alat ganti tidak dijumpai.'];
            }
            // Alat ganti ditempah sahaja; stok ditolak semasa tiket Siap. Semak stok ada sekarang.
            if ((int) $part['qty'] < $qty) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Stok tidak mencukupi.'];
            }
            $deducted = $repair['status'] === 'ready' ? 1 : 0;
            if ($deducted === 1) {
                $st = $this->db->prepare('UPDATE fm_v2_parts SET qty = qty - ? WHERE id = ? AND qty >= ?');
                $st->execute([$qty, $partId, $qty]);
                if ($st->rowCount() !== 1) {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'Stok tidak mencukupi.'];
                }
            }
            // V2.26 Tekan kad item berulang kali menambah kuantiti baris yang sama (bukan baris baharu setiap kali).
            $ex = $this->db->prepare('SELECT id, qty FROM fm_v2_repair_parts WHERE repair_id = ? AND part_id = ? AND deducted = ? ORDER BY id LIMIT 1 FOR UPDATE');
            $ex->execute([$id, $partId, $deducted]);
            $line = $ex->fetch();
            if ($line) {
                if ((int) $line['qty'] + $qty > 100000) {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'Kuantiti tidak sah.'];
                }
                $this->db->prepare('UPDATE fm_v2_repair_parts SET qty = qty + ? WHERE id = ?')->execute([$qty, (int) $line['id']]);
            } else {
                $this->db->prepare('INSERT INTO fm_v2_repair_parts (repair_id, part_id, qty, unit_price_sen, added_by, deducted) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$id, $partId, $qty, (int) $part['price_sen'], $user['id'], $deducted]);
            }
            if ($deducted === 1) {
                $this->logMovement($partId, -$qty, 'repair', $id, null, (int) $user['id']);
            }
            $this->syncLineWarranty($id, (int) $user['id']);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true];
    }

    /** @return array{ok:bool,error?:string} */
    /** Change only the sale price of an existing ticket line, never inventory. */
    public function setPartPrice(array $user, int $id, int $repairPartId, string $amount): array
    {
        fm_require($user, 'repair.parts');
        fm_require($user, 'repair.charge');
        $sen = trim($amount) === '' ? null : self::parseMoney($amount);
        if ($sen === null || $sen < 0) return ['ok'=>false, 'error'=>'Harga unit tidak sah.'];
        $this->db->beginTransaction();
        try {
            $this->lockRepair($user, $id);
            $r = $this->find($user, $id);
            if ($r === null || in_array($r['status'], [...self::FINAL, 'rejected'], true)) {
                $this->db->rollBack();
                return ['ok'=>false, 'error'=>'Tiket tidak boleh dikemas kini.'];
            }
            $st = $this->db->prepare('SELECT id, qty, unit_price_sen FROM fm_v2_repair_parts WHERE id = ? AND repair_id = ? FOR UPDATE');
            $st->execute([$repairPartId, $id]);
            $line = $st->fetch();
            if (!$line) {
                $this->db->rollBack();
                return ['ok'=>false, 'error'=>'Alat ganti tidak dijumpai.'];
            }
            $old = (int) $line['unit_price_sen'];
            $sum = $this->summary($id);
            $total = $sum['total_sen'] + ($sen - $old) * (int) $line['qty'];
            if ($total < $sum['paid_sen']) {
                $this->db->rollBack();
                return ['ok'=>false, 'error'=>'Jumlah baharu kurang daripada bayaran diterima. Buat refund dahulu.'];
            }
            if ($old !== $sen) {
                $this->db->prepare('UPDATE fm_v2_repair_parts SET unit_price_sen = ? WHERE id = ? AND repair_id = ?')->execute([$sen, $repairPartId, $id]);
                $this->logStatus($id, $r['status'], $r['status'], 'Harga unit item #' . $repairPartId . ': ' . self::formatMoney($old) . ' → ' . self::formatMoney($sen), (int) $user['id']);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
        return ['ok'=>true];
    }

    /** Pilihan waranti item (sama seperti sistem lama). Kod 99 = 1 minggu (7 hari); lain-lain = bilangan bulan. */
    public const LINE_WARRANTY = [0 => 'Tiada', 99 => '1 minggu', 1 => '1 bulan', 2 => '2 bulan', 3 => '3 bulan', 4 => '4 bulan', 5 => '5 bulan', 6 => '6 bulan', 12 => '12 bulan'];

    /** Hari waranti bagi N bulan (12 bulan = setahun penuh). */
    public static function warrantyDays(int $months): int
    {
        if ($months === 99) return 7;
        return $months >= 12 ? 365 : max(0, $months) * 30;
    }

    /**
     * V2.28 Waranti tiket ikut waranti item. Hanya apabila sekurang-kurangnya satu baris dipilih secara jelas
     * (warranty_months bukan NULL); waranti asas tiket = yang terpanjang antara semua baris. Selain itu waranti asas tidak diubah.
     */
    private function syncLineWarranty(int $id, int $userId): void
    {
        $lines = $this->parts($id);
        $explicit = false;
        $days = 0;
        foreach ($lines as $l) {
            if ($l['warranty_months'] !== null) $explicit = true;
            $days = max($days, self::warrantyDays((int) $l['line_warranty']));
        }
        if (!$explicit) return;
        $st = $this->db->prepare('SELECT status, warranty_days FROM fm_v2_repairs WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $r = $st->fetch();
        if (!$r || (int) $r['warranty_days'] === $days) return;
        $this->db->prepare('UPDATE fm_v2_repairs SET warranty_days = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$days, $id]);
        $this->logStatus($id, $r['status'], $r['status'], 'Waranti tiket ikut item: ' . $days . ' hari', $userId);
    }

    /**
     * Kemas kini satu baris "Item dipilih": waranti (bulan), harga unit dan kuantiti. Medan yang tidak dihantar/diubah dibiarkan.
     * @return array{ok:bool,error?:string}
     */
    public function setPartLine(array $user, int $id, int $repairPartId, ?string $warranty, ?string $amount, ?string $qty): array
    {
        fm_require($user, 'repair.parts');
        $w = null; $sen = null; $newQty = null;
        if ($warranty !== null && $warranty !== '') {
            if (!ctype_digit($warranty) || !isset(self::LINE_WARRANTY[(int) $warranty])) return ['ok' => false, 'error' => 'Waranti item tidak sah.'];
            $w = (int) $warranty;
        }
        if ($amount !== null && trim($amount) !== '') {
            fm_require($user, 'repair.charge');
            $sen = self::parseMoney($amount);
            if ($sen === null || $sen < 0) return ['ok' => false, 'error' => 'Harga unit tidak sah.'];
        }
        if ($qty !== null && $qty !== '') {
            if (!ctype_digit($qty) || (int) $qty < 1 || (int) $qty > 100000) return ['ok' => false, 'error' => 'Kuantiti tidak sah.'];
            $newQty = (int) $qty;
        }
        $this->db->beginTransaction();
        try {
            $this->lockRepair($user, $id);
            $r = $this->find($user, $id);
            if ($r === null || in_array($r['status'], [...self::FINAL, 'rejected'], true)) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Tiket tidak boleh dikemas kini.'];
            }
            $st = $this->db->prepare('SELECT rp.id, rp.part_id, rp.qty, rp.unit_price_sen, rp.deducted, rp.warranty_months, it.warranty_months AS item_w FROM fm_v2_repair_parts rp JOIN fm_v2_parts p ON p.id = rp.part_id JOIN fm_v2_items it ON it.id = p.item_id WHERE rp.id = ? AND rp.repair_id = ? FOR UPDATE');
            $st->execute([$repairPartId, $id]);
            $line = $st->fetch();
            if (!$line) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Alat ganti tidak dijumpai.'];
            }
            $oldQty = (int) $line['qty'];
            $oldSen = (int) $line['unit_price_sen'];
            $finalQty = $oldQty;
            if ($newQty !== null && $newQty !== $oldQty) {
                if ((int) $line['deducted'] === 1) {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'Kuantiti item yang stoknya sudah ditolak tidak boleh diubah. Buang dan tambah semula.'];
                }
                // Stok tersedia = stok - semua tempahan (termasuk baris ini); baris ini boleh naik sebanyak baki itu.
                $sp = $this->db->prepare('SELECT p.qty - COALESCE((SELECT SUM(x.qty) FROM fm_v2_repair_parts x WHERE x.part_id = p.id AND x.deducted = 0), 0) AS free FROM fm_v2_parts p WHERE p.id = ? FOR UPDATE');
                $sp->execute([(int) $line['part_id']]);
                $free = (int) $sp->fetchColumn();
                if ($newQty - $oldQty > $free) {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'Stok tidak mencukupi.'];
                }
                $finalQty = $newQty;
            }
            $finalSen = $sen ?? $oldSen;
            if ($finalQty !== $oldQty || $finalSen !== $oldSen) {
                $sum = $this->summary($id);
                $total = $sum['total_sen'] + $finalSen * $finalQty - $oldSen * $oldQty;
                if ($total < $sum['paid_sen']) {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'Jumlah baharu kurang daripada bayaran diterima. Buat refund dahulu.'];
                }
                $this->db->prepare('UPDATE fm_v2_repair_parts SET qty = ?, unit_price_sen = ? WHERE id = ? AND repair_id = ?')->execute([$finalQty, $finalSen, $repairPartId, $id]);
                if ($finalSen !== $oldSen) {
                    $this->logStatus($id, $r['status'], $r['status'], 'Harga unit item #' . $repairPartId . ': ' . self::formatMoney($oldSen) . ' → ' . self::formatMoney($finalSen), (int) $user['id']);
                }
                if ($finalQty !== $oldQty) {
                    $this->logStatus($id, $r['status'], $r['status'], 'Kuantiti item #' . $repairPartId . ': ' . $oldQty . ' → ' . $finalQty, (int) $user['id']);
                }
            }
            $effective = (int) ($line['warranty_months'] ?? $line['item_w']);
            if ($w !== null && $w !== $effective) {
                $this->db->prepare('UPDATE fm_v2_repair_parts SET warranty_months = ? WHERE id = ? AND repair_id = ?')->execute([$w, $repairPartId, $id]);
                $this->logStatus($id, $r['status'], $r['status'], 'Waranti item #' . $repairPartId . ': ' . $effective . ' → ' . $w . ' bulan', (int) $user['id']);
            }
            $this->syncLineWarranty($id, (int) $user['id']);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true];
    }

    /**
     * V2.62 Pop-up Peranti di Invois dibayar: part yang ditukar setiap tiket (kod, nama, qty, kos seunit, harga jual seunit).
     * Kos hanya untuk parts.manage; skop cawangan ikut pengguna.
     * @param list<int> $ids @return array<int,list<array<string,mixed>>>
     */
    public function partsByRepair(array $user, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        [$where, $params] = $this->scope($user);
        $in = implode(',', array_fill(0, count($ids), '?'));
        [$where, $params] = self::readScope($user);
        $st = $this->db->prepare("SELECT rp.id AS rp_id, rp.repair_id, rp.qty, rp.unit_price_sen, COALESCE(NULLIF(it.barcode, ''), it.sku) AS code, it.name, it.cost_sen FROM fm_v2_repair_parts rp JOIN fm_v2_repairs r ON r.id = rp.repair_id JOIN fm_v2_parts p ON p.id = rp.part_id JOIN fm_v2_items it ON it.id = p.item_id WHERE rp.repair_id IN ($in) AND {$where} ORDER BY rp.id");
        $st->execute([...$ids, ...$params]);
        $cost = fm_can($user, 'parts.manage');
        $out = [];
        foreach ($st->fetchAll() as $row) {
            if (!$cost) {
                unset($row['cost_sen']);
            }
            $out[(int) $row['repair_id']][] = $row;
        }
        return $out;
    }

    /**
     * V2.61 Edit invois dibayar (owner sahaja): bahan pop-up untuk senarai id tiket (item + bayaran).
     * @param list<int> $ids @return array<int,array{parts:list<array<string,mixed>>,payments:list<array<string,mixed>>,log:list<array<string,mixed>>}>
     */
    public function editBundles(array $user, array $ids): array
    {
        if (!self::isAdmin($user) || !$ids) {
            return [];
        }
        $out = [];
        foreach ($ids as $id) {
            $st = $this->db->prepare("SELECT h.note, h.changed_at, u.username FROM fm_v2_repair_history h JOIN fm_v2_users u ON u.id = h.changed_by WHERE h.repair_id = ? AND h.note LIKE 'Edit owner:%' ORDER BY h.id DESC LIMIT 30");
            $st->execute([(int) $id]);
            $log = $st->fetchAll();
            $rt = $this->db->prepare('SELECT branch_id, assigned_to FROM fm_v2_repairs WHERE id = ?');
            $rt->execute([(int) $id]);
            $rr = $rt->fetch() ?: ['branch_id' => 0, 'assigned_to' => null];
            $tt = $this->db->prepare("SELECT id, username FROM fm_v2_users WHERE branch_id = ? AND active = 1 AND role IN ('staff','admin') ORDER BY username");
            $tt->execute([(int) $rr['branch_id']]);
            $out[(int) $id] = ['parts' => $this->parts((int) $id), 'payments' => $this->payments((int) $id), 'log' => $log, 'tech' => $rr['assigned_to'] !== null ? (int) $rr['assigned_to'] : null, 'techs' => $tt->fetchAll()];
        }
        return $out;
    }

    /**
     * V2.61 Owner betulkan invois yang sudah dibayar. section 'info' = pelanggan/telefon/model/kerosakan;
     * 'money' = upah, harga seunit item, amaun + mod setiap bayaran. Alasan wajib; setiap ubahan masuk fm_v2_repair_history
     * (nilai lama -> baru). Tiada SQL baharu. Bayaran kekal > 0; jumlah selepas ubah tidak dihalang (owner tanggungjawab), baki dipaparkan.
     * @param array<string,mixed> $in @return array{ok:bool,error?:string,changed?:int}
     */
    public function ownerEdit(array $user, int $id, string $section, array $in): array
    {
        if (!self::isAdmin($user)) {
            return ['ok' => false, 'error' => 'Hanya owner boleh edit invois.'];
        }
        $reason = trim((string) ($in['reason'] ?? ''));
        if ($reason === '' || mb_strlen($reason) > 200) {
            return ['ok' => false, 'error' => 'Alasan ubahan wajib (maksimum 200 aksara).'];
        }
        $this->db->beginTransaction();
        try {
            $this->lockRepair($user, $id);
            $r = $this->find($user, $id);
            if ($r === null) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Tiket tidak dijumpai.'];
            }
            $uid = (int) $user['id'];
            $log = [];
            $sections = $section === 'all' ? ['info', 'money'] : [$section];
            foreach ($sections as $sec) {
            if ($sec === 'info') {
                $fields = ['customer_name' => ['Pelanggan', 100], 'customer_phone' => ['Telefon', 20], 'device_model' => ['Model', 80], 'issue' => ['Kerosakan', 2000]];
                $set = [];
                $vals = [];
                if (is_array($in['damage'] ?? null)) {
                    $picked = array_values(array_intersect(self::DAMAGES, array_filter($in['damage'], 'is_string')));
                    $detail = trim((string) ($in['issue'] ?? ''));
                    $in['issue'] = trim(implode(', ', $picked) . ($picked && $detail !== '' ? ' — ' : '') . $detail);
                }
                foreach ($fields as $col => [$label, $max]) {
                    $new = trim((string) ($in[$col] ?? ''));
                    if (($new === '' && $col !== 'issue') || mb_strlen($new) > $max) {
                        $this->db->rollBack();
                        return ['ok' => false, 'error' => $label . ' tidak sah.'];
                    }
                    if ($col === 'customer_phone' && !preg_match('/^[0-9+\- ]{6,20}$/', $new)) {
                        $this->db->rollBack();
                        return ['ok' => false, 'error' => 'Telefon tidak sah.'];
                    }
                    if ($new !== (string) $r[$col]) {
                        $set[] = $col . ' = ?';
                        $vals[] = $new;
                        $log[] = $label . ': ' . mb_substr((string) $r[$col], 0, 60) . ' → ' . mb_substr($new, 0, 60);
                    }
                }
                if (array_key_exists('assigned_to', $in)) {
                    $newT = trim((string) $in['assigned_to']) === '' ? null : (int) $in['assigned_to'];
                    $oldT = $r['assigned_to'] !== null ? (int) $r['assigned_to'] : null;
                    if ($newT !== $oldT) {
                        if ($newT !== null && !$this->isTechnician($newT, (int) $r['branch_id'])) {
                            $this->db->rollBack();
                            return ['ok' => false, 'error' => 'Tech tidak sah untuk cawangan ini.'];
                        }
                        $names = [];
                        foreach ([$oldT, $newT] as $x) {
                            if ($x === null) { $names[] = 'Tiada'; continue; }
                            $q = $this->db->prepare('SELECT username FROM fm_v2_users WHERE id = ?');
                            $q->execute([$x]);
                            $names[] = (string) ($q->fetchColumn() ?: $x);
                        }
                        $set[] = 'assigned_to = ?';
                        $vals[] = $newT;
                        $log[] = 'Tech: ' . $names[0] . ' → ' . $names[1];
                        $this->db->prepare('INSERT INTO fm_v2_repair_assignments (repair_id, from_user, to_user, reason, changed_by) VALUES (?, ?, ?, ?, ?)')->execute([$id, $oldT, $newT, mb_substr($reason, 0, 255), $uid]);
                    }
                }
                if ($set) {
                    $this->db->prepare('UPDATE fm_v2_repairs SET ' . implode(', ', $set) . ' WHERE id = ?')->execute([...$vals, $id]);
                }
                $newS = trim((string) ($in['status'] ?? ''));
                if ($newS !== '' && $newS !== (string) $r['status'] && !(isset(self::EDIT_STATUS_OPTIONS[$newS]) && self::statusGroup($newS) === self::statusGroup((string) $r['status']))) {
                    if (!isset(self::STATUSES[$newS])) {
                        $this->db->rollBack();
                        return ['ok' => false, 'error' => 'Status tidak sah.'];
                    }
                    $this->db->prepare('UPDATE fm_v2_repairs SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$newS, $id]);
                    if ($newS === 'ready') {
                        $short = $this->deductReserved($id, $uid);
                        if ($short !== null) {
                            $this->db->rollBack();
                            return ['ok' => false, 'error' => 'Stok tidak mencukupi untuk ' . $short . '.'];
                        }
                    }
                    if ($newS === 'collected') {
                        $this->db->prepare('UPDATE fm_v2_repairs SET collected_at = COALESCE(collected_at, CURRENT_TIMESTAMP) WHERE id = ?')->execute([$id]);
                    }
                    if ($newS === 'rejected') {
                        foreach ($this->parts($id) as $rp) {
                            if ((int) $rp['deducted'] === 0) $this->returnPart($rp, $uid);
                        }
                    }
                    if ($newS === 'cancelled') {
                        foreach ($this->parts($id) as $rp) $this->returnPart($rp, $uid);
                    }
                    if (in_array($newS, self::FINAL, true)) {
                        $this->db->prepare('UPDATE fm_v2_repairs SET passcode_enc = NULL WHERE id = ?')->execute([$id]);
                    }
                    $statusChange = [(string) $r['status'], $newS];
                    $log[] = 'Status: ' . self::STATUSES[(string) $r['status']] . ' → ' . self::STATUSES[$newS];
                }
            } elseif ($sec === 'money') {
                $labour = self::parseMoney((string) ($in['labour'] ?? ''));
                if ($labour === null || $labour < 0) {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'Upah tidak sah.'];
                }
                if ($labour !== (int) $r['labour_sen']) {
                    $this->db->prepare('UPDATE fm_v2_repairs SET labour_sen = ? WHERE id = ?')->execute([$labour, $id]);
                    $log[] = 'Upah: ' . self::formatMoney((int) $r['labour_sen']) . ' → ' . self::formatMoney($labour);
                }
                $unit = is_array($in['unit'] ?? null) ? $in['unit'] : [];
                foreach ($this->parts($id) as $p) {
                    $k = (string) $p['id'];
                    if (!isset($unit[$k]) || !is_string($unit[$k])) {
                        continue;
                    }
                    $sen = self::parseMoney($unit[$k]);
                    if ($sen === null || $sen < 0) {
                        $this->db->rollBack();
                        return ['ok' => false, 'error' => 'Harga item tidak sah.'];
                    }
                    if ($sen !== (int) $p['unit_price_sen']) {
                        $this->db->prepare('UPDATE fm_v2_repair_parts SET unit_price_sen = ? WHERE id = ? AND repair_id = ?')->execute([$sen, (int) $p['id'], $id]);
                        $log[] = 'Harga item ' . ($p['barcode'] ?: $p['sku']) . ': ' . self::formatMoney((int) $p['unit_price_sen']) . ' → ' . self::formatMoney($sen);
                    }
                }
                $amt = is_array($in['amount'] ?? null) ? $in['amount'] : [];
                $meth = is_array($in['method'] ?? null) ? $in['method'] : [];
                $pdate = is_array($in['pdate'] ?? null) ? $in['pdate'] : [];
                foreach ($this->payments($id) as $pm) {
                    $k = (string) $pm['id'];
                    $newM = isset($meth[$k]) && is_string($meth[$k]) ? $meth[$k] : (string) $pm['method'];
                    if ($newM !== (string) $pm['method'] && !isset(self::METHODS[$newM])) {
                        $this->db->rollBack();
                        return ['ok' => false, 'error' => 'Mod bayaran tidak sah.'];
                    }
                    $newA = isset($amt[$k]) && is_string($amt[$k]) ? self::parseMoney($amt[$k]) : (int) $pm['amount_sen'];
                    if ($newA === null || $newA <= 0) {
                        $this->db->rollBack();
                        return ['ok' => false, 'error' => 'Amaun bayaran tidak sah.'];
                    }
                    // V2.141 Tarikh bayaran boleh ditukar (point staf ikut tarikh bayaran terakhir); bukan masa depan.
                    $pd = isset($pdate[$k]) && is_string($pdate[$k]) ? trim($pdate[$k]) : '';
                    if ($pd !== '') {
                        $dtn = \DateTime::createFromFormat('Y-m-d\TH:i', $pd, new \DateTimeZone('Asia/Kuala_Lumpur')); // jam Malaysia, tidak bergantung zon masa PHP
                        if (!$dtn || $dtn->format('Y-m-d\TH:i') !== $pd || $dtn->getTimestamp() > time() + 60 || (int) $dtn->format('Y') < 2020) {
                            $this->db->rollBack();
                            return ['ok' => false, 'error' => 'Tarikh bayaran tidak sah (format betul dan bukan tarikh masa depan).'];
                        }
                        $newAt = $dtn->format('Y-m-d H:i:00');
                        if (substr((string) $pm['created_at'], 0, 16) !== substr($newAt, 0, 16)) {
                            $this->db->prepare('UPDATE fm_v2_repair_payments SET created_at = ? WHERE id = ? AND repair_id = ?')->execute([$newAt, (int) $pm['id'], $id]);
                            $log[] = 'Tarikh bayaran #' . $pm['id'] . ': ' . substr((string) $pm['created_at'], 0, 16) . ' → ' . substr($newAt, 0, 16);
                        }
                    }
                    if ($newM !== (string) $pm['method'] || $newA !== (int) $pm['amount_sen']) {
                        $this->db->prepare('UPDATE fm_v2_repair_payments SET method = ?, amount_sen = ? WHERE id = ? AND repair_id = ?')->execute([$newM, $newA, (int) $pm['id'], $id]);
                        if ($newM !== (string) $pm['method']) {
                            $log[] = 'Mod bayaran #' . $pm['id'] . ': ' . self::methodLabel((string) $pm['method']) . ' → ' . self::methodLabel($newM);
                        }
                        if ($newA !== (int) $pm['amount_sen']) {
                            $log[] = 'Amaun bayaran #' . $pm['id'] . ': ' . self::formatMoney((int) $pm['amount_sen']) . ' → ' . self::formatMoney($newA);
                        }
                    }
                }
            } else {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Bahagian tidak sah.'];
            }
            }
            foreach ($log as $line) {
                $isSt = str_starts_with($line, 'Status:') && isset($statusChange);
                $this->logStatus($id, $isSt ? $statusChange[0] : $r['status'], $isSt ? $statusChange[1] : $r['status'], mb_substr('Edit owner: ' . $line . ' (' . $reason . ')', 0, 500), $uid);
            }
            $this->db->prepare('UPDATE fm_v2_repairs SET updated_at = NOW() WHERE id = ?')->execute([$id]);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
        $pl = $this->db->prepare("SELECT DATE(MAX(created_at)) FROM fm_v2_repair_payments WHERE repair_id = ? AND type <> 'refund'");
        $pl->execute([$id]);
        return ['ok' => true, 'changed' => count($log), 'paid_day' => (string) ($pl->fetchColumn() ?: '')];
    }

    /** Serialize ticket-price, payment, status and part mutations within branch scope. */
    private function lockRepair(array $user, int $id): void
    {
        [$where, $params] = $this->scope($user);
        $st = $this->db->prepare("SELECT r.id FROM fm_v2_repairs r WHERE r.id = ? AND {$where} FOR UPDATE");
        $st->execute([$id, ...$params]);
        $st->fetchColumn();
        $st->closeCursor();
    }

    public function removePart(array $user, int $id, int $repairPartId): array
    {
        fm_require($user, 'repair.parts');
        $this->db->beginTransaction();
        try {
            $this->lockRepair($user, $id);
            $repair = $this->find($user, $id);
            if ($repair === null || in_array($repair['status'], self::FINAL, true)) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => $repair === null ? 'Tiket tidak dijumpai.' : 'Tiket sudah ditutup.'];
            }
            $st = $this->db->prepare('SELECT * FROM fm_v2_repair_parts WHERE id = ? AND repair_id = ?');
            $st->execute([$repairPartId, $id]);
            $rp = $st->fetch();
            if (!$rp) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Alat ganti tidak dijumpai.'];
            }
            $this->returnPart($rp, (int) $user['id']);
            $this->syncLineWarranty($id, (int) $user['id']);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true];
    }

    /**
     * V2.92 Refund satu alat ganti pada tiket: baris dibuang daripada bil, wang dibayar balik (hanya lebihan bayaran
     * melebihi jumlah baharu), dan unit yang sudah ditolak masuk Stok Rosak cawangan tiket. Alat yang hanya ditempah
     * (belum ditolak) sekadar dibuang kerana tidak pernah keluar dari stok.
     * @return array{ok:bool,error?:string,amount_sen?:int}
     */
    public function refundPart(array $user, int $id, int $repairPartId, string $method, string $note, bool $replace = false): array
    {
        fm_require($user, 'part.refund');
        $note = trim($note);
        if (!isset(self::METHODS[$method])) {
            return ['ok' => false, 'error' => 'Kaedah bayaran tidak sah.'];
        }
        if ($note === '' || mb_strlen($note) > 200) {
            return ['ok' => false, 'error' => 'Sebab refund diperlukan (maks 200 aksara).'];
        }
        $this->db->beginTransaction();
        try {
            $this->lockRepair($user, $id);
            $repair = $this->find($user, $id);
            if ($repair === null) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Tiket tidak dijumpai.'];
            }
            $st = $this->db->prepare('SELECT * FROM fm_v2_repair_parts WHERE id = ? AND repair_id = ?');
            $st->execute([$repairPartId, $id]);
            $rp = $st->fetch();
            if (!$rp) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Alat ganti tidak dijumpai.'];
            }
            $sum = $this->summary($id);
            $line = (int) $rp['qty'] * (int) $rp['unit_price_sen'];
            $amount = max(0, min($line, $sum['paid_sen'] - ($sum['total_sen'] - $line)));
            $this->db->prepare('DELETE FROM fm_v2_repair_parts WHERE id = ?')->execute([$repairPartId]);
            if ((int) ($rp['deducted'] ?? 1) === 1) {
                if ($replace) {
                    $ds = $this->db->prepare('UPDATE fm_v2_parts SET qty = qty - ? WHERE id = ? AND qty >= ?');
                    $ds->execute([(int) $rp['qty'], (int) $rp['part_id'], (int) $rp['qty']]);
                    if ($ds->rowCount() !== 1) {
                        $this->db->rollBack();
                        return ['ok' => false, 'error' => 'Stok pengganti tidak cukup.'];
                    }
                    $this->logMovement((int) $rp['part_id'], -(int) $rp['qty'], 'repair', $id, 'Ganti ' . $repair['ticket_no'], (int) $user['id']);
                }
                $this->db->prepare('UPDATE fm_v2_parts SET defect_qty = defect_qty + ? WHERE id = ?')->execute([(int) $rp['qty'], (int) $rp['part_id']]);
                $this->logMovement((int) $rp['part_id'], (int) $rp['qty'], 'return', $id, null, (int) $user['id']);
                $this->logMovement((int) $rp['part_id'], -(int) $rp['qty'], 'defect', $id, 'Refund tiket ' . $repair['ticket_no'] . ': ' . $note, (int) $user['id']);
            }
            if ($amount > 0) {
                $this->insertPayment($id, 'refund', $method, $amount, null, mb_substr('Refund alat ganti: ' . $note, 0, 255), (int) $user['id']);
            }
            $this->syncLineWarranty($id, (int) $user['id']);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        FmPoints::touch($this->db, 'repair', $id);
        return ['ok' => true, 'amount_sen' => $amount];
    }

    /** @return array{ok:bool,error?:string} */
    public function addPayment(array $user, int $id, string $type, string $method, string $amount, string $reference = '', string $note = '', bool $autoDeliver = true): array
    {
        if (!in_array($type, ['payment', 'refund'], true)) {
            return ['ok' => false, 'error' => 'Jenis bayaran tidak sah.'];
        }
        fm_require($user, $type === 'refund' ? 'payment.refund' : 'payment.create');
        if (!isset(self::METHODS[$method])) {
            return ['ok' => false, 'error' => 'Kaedah bayaran tidak sah.'];
        }
        $sen = self::parseMoney($amount);
        if ($sen === null || $sen <= 0) {
            return ['ok' => false, 'error' => 'Amaun tidak sah.'];
        }
        $reference = trim($reference);
        $note = trim($note);
        if (mb_strlen($reference) > 60 || mb_strlen($note) > 255) {
            return ['ok' => false, 'error' => 'Rujukan atau nota terlalu panjang.'];
        }
        if ($type === 'refund' && $note === '') {
            return ['ok' => false, 'error' => 'Sebab refund diperlukan.'];
        }
        $this->db->beginTransaction();
        try {
            $this->lockRepair($user, $id);
            $repair = $this->find($user, $id);
            if ($repair === null) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Tiket tidak dijumpai.'];
            }
            $sum = $this->summary($id);
            if ($type === 'payment') {
                if ($repair['status'] === 'cancelled') {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'Tiket dibatalkan.'];
                }
                if ($sen > $sum['balance_sen']) {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'Amaun melebihi baki.'];
                }
            } elseif ($sen > $sum['paid_sen']) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Refund melebihi jumlah dibayar.'];
            }
            $this->insertPayment($id, $type, $method, $sen, $reference ?: null, $note ?: null, (int) $user['id']);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        FmPoints::touch($this->db, 'repair', $id);
        // V2.97 Tiket Siap (atau Tak dapat dibaiki) yang baru dibayar penuh (baki 0) terus jadi Delivered; tiket lama tidak diubah.
        if ($autoDeliver && $type === 'payment' && fm_can($user, 'repair.update')) {
            $cur = $this->find($user, $id);
            if ($cur !== null && in_array($cur['status'], self::WAITING, true) && $this->summary($id)['balance_sen'] === 0) {
                $this->changeStatus($user, $id, 'collected', $cur['status'] === 'rejected' ? 'Dipulangkan (tak dapat dibaiki), dibayar penuh' : 'Dibayar penuh, diserah automatik');
            }
        }
        return ['ok' => true];
    }

    /**
     * Guna voucher RM10 pada tiket: tolak RM10 (atau baki jika kurang) sebagai baris bayaran kaedah 'voucher'. Sekali sahaja setiap tiket;
     * panggilan berulang tidak buat apa-apa (idempotent) supaya cubaan semula selepas ralat tidak gagal.
     * @return array{ok:bool,error?:string,applied?:bool}
     */
    public function applyVoucher(array $user, int $id): array
    {
        fm_require($user, 'payment.create');
        $this->db->beginTransaction();
        try {
            $this->lockRepair($user, $id);
            $repair = $this->find($user, $id);
            if ($repair === null) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Tiket tidak dijumpai.'];
            }
            if (in_array($repair['status'], ['cancelled', 'collected'], true)) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Voucher tidak boleh digunakan pada tiket ini.'];
            }
            $st = $this->db->prepare("SELECT 1 FROM fm_v2_repair_payments WHERE repair_id = ? AND type = 'payment' AND method = ? LIMIT 1");
            $st->execute([$id, self::VOUCHER_METHOD]);
            if ($st->fetchColumn()) {
                $this->db->rollBack();
                return ['ok' => true, 'applied' => false];
            }
            $balance = $this->summary($id)['balance_sen'];
            if ($balance <= 0) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Tiada baki untuk voucher.'];
            }
            $this->insertPayment($id, 'payment', self::VOUCHER_METHOD, min(self::VOUCHER_SEN, $balance), null, 'Voucher RM 10', (int) $user['id']);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true, 'applied' => true];
    }

    /** @param array<string,mixed> $rp */
    private function returnPart(array $rp, int $userId): void
    {
        $this->db->prepare('DELETE FROM fm_v2_repair_parts WHERE id = ?')->execute([(int) $rp['id']]);
        if ((int) ($rp['deducted'] ?? 1) === 1) {
            $this->db->prepare('UPDATE fm_v2_parts SET qty = qty + ? WHERE id = ?')->execute([(int) $rp['qty'], (int) $rp['part_id']]);
            $this->logMovement((int) $rp['part_id'], (int) $rp['qty'], 'return', (int) $rp['repair_id'], null, $userId);
        }
    }

    /** Tolak stok untuk semua alat ganti yang belum ditolak. Pulangkan nama alat ganti yang tidak cukup, atau null. */
    private function deductReserved(int $repairId, int $userId): ?string
    {
        foreach ($this->parts($repairId) as $rp) {
            if ((int) $rp['deducted'] === 1) {
                continue;
            }
            $st = $this->db->prepare('UPDATE fm_v2_parts SET qty = qty - ? WHERE id = ? AND qty >= ?');
            $st->execute([(int) $rp['qty'], (int) $rp['part_id'], (int) $rp['qty']]);
            if ($st->rowCount() !== 1) {
                return (string) $rp['name'];
            }
            $this->db->prepare('UPDATE fm_v2_repair_parts SET deducted = 1 WHERE id = ?')->execute([(int) $rp['id']]);
            $this->logMovement((int) $rp['part_id'], -(int) $rp['qty'], 'repair', $repairId, null, $userId);
        }
        return null;
    }

    /** @return array<string,mixed>|null */
    public function package(int $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM fm_v2_service_packages WHERE id = ? AND active = 1');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** @return list<array<string,mixed>> Pakej aktif, biasa dahulu kemudian Special Case. */
    public function packages(bool $all = false): array
    {
        return $this->db->query('SELECT * FROM fm_v2_service_packages' . ($all ? '' : ' WHERE active = 1') . " ORDER BY kind = 'special', name")->fetchAll();
    }

    /** Juruteknik = staff/admin aktif di cawangan itu. */
    private function isTechnician(int $userId, int $branchId): bool
    {
        $st = $this->db->prepare("SELECT 1 FROM fm_v2_users WHERE id = ? AND branch_id = ? AND active = 1 AND role IN ('staff', 'admin')");
        $st->execute([$userId, $branchId]);
        return (bool) $st->fetchColumn();
    }

    /**
     * Juruteknik cawangan dengan bilangan tiket aktif masing-masing.
     * @return list<array{id:int,username:string,branch_id:int,open_count:int}>
     */
    public function technicians(array $user): array
    {
        [$where, $params] = self::scope($user, 'u.branch_id');
        $st = $this->db->prepare("SELECT u.id, u.username, u.branch_id, (SELECT COUNT(*) FROM fm_v2_repairs r WHERE r.assigned_to = u.id AND r.status NOT IN ('ready','rejected','collected','cancelled')) AS open_count FROM fm_v2_users u WHERE u.active = 1 AND u.role IN ('staff','admin') AND {$where} ORDER BY u.username");
        $st->execute($params);
        $rows = $st->fetchAll();
        $caps = self::techCaps($this->db);
        $pts = $this->activePoints(array_map(static fn ($r) => (int) $r['id'], $rows));
        $techIds = [];
        try {
            $techIds = array_map('intval', $this->db->query("SELECT user_id FROM fm_v2_staff_profiles WHERE position = 'technician'")->fetchAll(PDO::FETCH_COLUMN));
            require_once __DIR__ . '/staff.php';
            // Jawatan tambahan (cth. Manager yang juga terima tiket): fm_v2_settings 'xpos:<id>'
            foreach (FmStaffProfiles::extraPositions($this->db) as $xid => $codes) if (in_array('technician', $codes, true)) $techIds[] = (int) $xid;
        } catch (\Throwable $e) {
            // jadual profil belum ada: semua dianggap technician
            $techIds = array_map(static fn ($r) => (int) $r['id'], $rows);
        }
        $first = [];
        try {
            foreach ($this->db->query("SELECT user_id, first_name FROM fm_v2_staff_profiles WHERE first_name IS NOT NULL AND first_name <> ''")->fetchAll() as $f) {
                $first[(int) $f['user_id']] = (string) $f['first_name'];
            }
        } catch (\Throwable $e) {
            // lajur first_name belum ada: guna username
        }
        $count = [];
        foreach ($rows as $r) {
            $k = mb_strtolower($first[(int) $r['id']] ?? (string) $r['username']);
            $count[$k] = ($count[$k] ?? 0) + 1;
        }
        foreach ($rows as &$r) {
            $id = (int) $r['id'];
            $dn = $first[$id] ?? (string) $r['username'];
            $r['display_name'] = ($count[mb_strtolower($dn)] ?? 0) > 1 ? $dn . ' (' . $r['username'] . ')' : $dn;
            $r['is_tech'] = in_array($id, $techIds, true);
            $r['cap'] = $caps[$id] ?? 0;
            $r['points'] = $pts[$id] ?? 0;
            $r['full'] = $r['cap'] > 0 && $r['points'] >= $r['cap'];
        }
        unset($r);
        usort($rows, static fn ($a, $b) => strcasecmp((string) $a['display_name'], (string) $b['display_name']));
        return $rows;
    }

    /** @return array<int,int> user_id => had point tiket aktif (0 = tiada had), dari fm_v2_settings 'tech_cap:<id>'. */
    public static function techCaps(PDO $db): array
    {
        $o = [];
        try {
            foreach ($db->query("SELECT name, value FROM fm_v2_settings WHERE name LIKE 'tech\\_cap:%'")->fetchAll() as $r) {
                $v = (int) $r['value'];
                if ($v > 0) {
                    $o[(int) substr((string) $r['name'], 9)] = $v;
                }
            }
        } catch (\Throwable $e) {
            // jadual tetapan belum ada: tiada had
        }
        return $o;
    }

    /** Owner simpan had point seorang technician (0 / kosong = buang had). */
    public static function setTechCap(PDO $db, int $userId, int $cap): void
    {
        $name = 'tech_cap:' . $userId;
        if ($cap > 0) {
            $db->prepare('INSERT INTO fm_v2_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')->execute([$name, (string) min($cap, 9999)]);
        } else {
            $db->prepare('DELETE FROM fm_v2_settings WHERE name = ?')->execute([$name]);
        }
    }

    /**
     * Jumlah point tiket aktif (belum Siap/Ditolak/Diambil/Batal) setiap technician, guna formula point sedia ada.
     * Jualan = alat + upah, atau anggaran kos jika lebih besar (tiket baru belum ada upah).
     * @param list<int> $ids @return array<int,int>
     */
    public function activePoints(array $ids, ?int $excludeRepairId = null): array
    {
        if (!$ids) {
            return [];
        }
        require_once __DIR__ . '/staff.php';
        $R = FmStaffPoints::rules($this->db);
        $in = implode(',', array_map('intval', $ids));
        $q = $this->db->prepare("SELECT r.id, r.assigned_to, r.device_model, r.issue, r.labour_sen, r.estimate_sen, sp.name AS pkg,
                COALESCE((SELECT SUM(rp.qty * rp.unit_price_sen) FROM fm_v2_repair_parts rp WHERE rp.repair_id = r.id), 0) AS parts_sen
            FROM fm_v2_repairs r LEFT JOIN fm_v2_service_packages sp ON sp.id = r.package_id
            WHERE r.assigned_to IN ({$in}) AND r.status NOT IN ('ready','rejected','collected','cancelled') AND r.id <> ?");
        $q->execute([(int) $excludeRepairId]);
        $out = [];
        foreach ($q->fetchAll() as $r) {
            $sale = max((int) $r['parts_sen'] + (int) $r['labour_sen'], (int) ($r['estimate_sen'] ?? 0)) / 100;
            $t = (int) $r['assigned_to'];
            $out[$t] = ($out[$t] ?? 0) + FmStaffPoints::ticket($sale, (string) $r['issue'] . ' ' . (string) ($r['pkg'] ?? ''), (string) $r['device_model'], $R);
        }
        return $out;
    }

    /** @return ?string mesej ralat jika technician sudah penuh point, selain itu null. */
    private function capError(int $techId, ?int $excludeRepairId = null): ?string
    {
        $cap = self::techCaps($this->db)[$techId] ?? 0;
        if ($cap <= 0) {
            return null;
        }
        $pts = $this->activePoints([$techId], $excludeRepairId)[$techId] ?? 0;
        return $pts >= $cap ? 'Technician sudah penuh point (' . $pts . '/' . $cap . ').' : null;
    }

    private static function canOverrideCap(array $user): bool
    {
        return in_array($user['role'] ?? '', ['owner', 'admin'], true);
    }

    /** @return array{ok:bool,error?:string} Admin/owner tukar juruteknik tiket. */
    public function assign(array $user, int $id, ?int $techId, string $reason = '', bool $overrideCap = false): array
    {
        $reason = trim($reason);
        if (mb_strlen($reason) > 255) {
            return ['ok' => false, 'error' => 'Sebab terlalu panjang.'];
        }
        fm_require($user, 'repair.assign');
        $repair = $this->find($user, $id);
        if ($repair === null) {
            return ['ok' => false, 'error' => 'Tiket tidak dijumpai.'];
        }
        if (in_array($repair['status'], self::FINAL, true)) {
            return ['ok' => false, 'error' => 'Tiket sudah ditutup.'];
        }
        if ($techId !== null && !$this->isTechnician($techId, (int) $repair['branch_id'])) {
            return ['ok' => false, 'error' => 'Juruteknik tidak sah untuk cawangan ini.'];
        }
        $from = $repair['assigned_to'] !== null ? (int) $repair['assigned_to'] : null;
        if ($from === $techId) {
            return ['ok' => true];
        }
        if ($techId !== null && ($capErr = $this->capError($techId, $id)) !== null) {
            if (!($overrideCap && $reason !== '')) {
                return ['ok' => false, 'error' => $capErr . ' Tandakan "Langkau had" dan isi sebab untuk teruskan.'];
            }
            $reason = mb_substr('[Langkau had point] ' . $reason, 0, 255);
        }
        $this->db->beginTransaction();
        try {
            $this->db->prepare('UPDATE fm_v2_repairs SET assigned_to = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$techId, $id]);
            $this->db->prepare('INSERT INTO fm_v2_repair_assignments (repair_id, from_user, to_user, reason, changed_by) VALUES (?, ?, ?, ?, ?)')
                ->execute([$id, $from, $techId, $reason === '' ? null : $reason, (int) $user['id']]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true];
    }

    /** Log tukar juruteknik untuk satu tiket. @return list<array<string,mixed>> */
    public function assignments(int $repairId): array
    {
        $st = $this->db->prepare('SELECT a.*, f.username AS from_name, t.username AS to_name, c.username AS by_name FROM fm_v2_repair_assignments a LEFT JOIN fm_v2_users f ON f.id = a.from_user LEFT JOIN fm_v2_users t ON t.id = a.to_user JOIN fm_v2_users c ON c.id = a.changed_by WHERE a.repair_id = ? ORDER BY a.id');
        $st->execute([$repairId]);
        return $st->fetchAll();
    }

    /**
     * Tetapkan waranti asas dan tambahan berbayar (caj tambahan masuk jumlah). Hanya sebelum peranti diambil.
     * @return array{ok:bool,error?:string}
     */
    public function setWarranty(array $user, int $id, string $days, string $extraDays, string $extraPrice): array
    {
        fm_require($user, 'repair.charge');
        $base = ctype_digit($days) ? (int) $days : -1;
        $extra = ctype_digit($extraDays) ? (int) $extraDays : -1;
        if (!isset(self::WARRANTY[$base]) || !isset(self::WARRANTY_EXTRA[$extra])) {
            return ['ok' => false, 'error' => 'Pilihan waranti tidak sah.'];
        }
        $price = $extra > 0 ? self::parseMoney($extraPrice) : 0;
        if ($price === null || $price > 500000) {
            return ['ok' => false, 'error' => 'Harga waranti tambahan tidak sah.'];
        }
        $repair = $this->find($user, $id);
        if ($repair === null) {
            return ['ok' => false, 'error' => 'Tiket tidak dijumpai.'];
        }
        if (in_array($repair['status'], [...self::FINAL, 'rejected'], true)) {
            return ['ok' => false, 'error' => 'Waranti tidak boleh diubah untuk tiket ini.'];
        }
        if ($repair['kind'] === 'warranty' && $price > 0) {
            return ['ok' => false, 'error' => 'Tuntutan waranti tidak boleh dicaj waranti tambahan.'];
        }
        $this->db->prepare('UPDATE fm_v2_repairs SET warranty_days = ?, warranty_extra_days = ?, warranty_extra_sen = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
            ->execute([$base, $extra, $price, $id]);
        return ['ok' => true];
    }

    /** Tuntutan waranti terbuka (belum ditutup) bagi tiket asal, atau null. */
    public function openClaim(int $parentId): ?array
    {
        $st = $this->db->prepare("SELECT id, ticket_no FROM fm_v2_repairs WHERE parent_id = ? AND status NOT IN ('collected','cancelled') ORDER BY id DESC LIMIT 1");
        $st->execute([$parentId]);
        return $st->fetch() ?: null;
    }

    /** @return list<array<string,mixed>> Semua tuntutan waranti bagi tiket asal. */
    public function claims(int $parentId): array
    {
        $st = $this->db->prepare('SELECT r.id, r.ticket_no, r.status, r.created_at, t.username AS tech_name FROM fm_v2_repairs r LEFT JOIN fm_v2_users t ON t.id = r.assigned_to WHERE r.parent_id = ? ORDER BY r.id');
        $st->execute([$parentId]);
        return $st->fetchAll();
    }

    /**
     * Buka tiket tuntutan waranti (upah RM0) dari tiket asal yang sudah diambil dan masih dalam tempoh waranti.
     * @return array{ok:true,id:int}|array{ok:false,error:string}
     */
    public function claimWarranty(array $user, int $id, string $defect, ?int $techId): array
    {
        fm_require($user, 'repair.create');
        $defect = trim($defect);
        if ($defect === '' || mb_strlen($defect) > 1000) {
            return ['ok' => false, 'error' => 'Nyatakan masalah yang dituntut (maks 1000 aksara).'];
        }
        $p = $this->find($user, $id);
        if ($p === null) {
            return ['ok' => false, 'error' => 'Tiket tidak dijumpai.'];
        }
        if ($p['status'] !== 'collected' || $p['warranty_until'] === null || $p['warranty_until'] < date('Y-m-d')) {
            return ['ok' => false, 'error' => ($p['warranty_note'] ?? null) === 'Waranti setahun belum diaktifkan pelanggan' ? 'Waranti setahun belum diaktifkan oleh pelanggan, jadi tiada waranti aktif.' : 'Tiket ini tiada waranti aktif.'];
        }
        if ($this->openClaim($id) !== null) {
            return ['ok' => false, 'error' => 'Tuntutan waranti untuk tiket ini masih dibuka.'];
        }
        $tech = $techId ?? ($p['assigned_to'] !== null ? (int) $p['assigned_to'] : null);
        if ($tech !== null && !$this->isTechnician($tech, (int) $p['branch_id'])) {
            if ($techId !== null) {
                return ['ok' => false, 'error' => 'Juruteknik tidak sah untuk cawangan ini.'];
            }
            $tech = null;
        }
        $res = $this->create($user, [
            'branch_id' => (string) $p['branch_id'], 'customer_name' => (string) $p['customer_name'], 'customer_phone' => (string) $p['customer_phone'],
            'device_brand' => (string) $p['device_brand'], 'device_model' => (string) $p['device_model'], 'serial_imei' => (string) ($p['serial_imei'] ?? ''),
            'issue' => 'Tuntutan waranti ' . $p['ticket_no'] . ': ' . $defect, 'estimate' => '0', 'deposit' => '0', 'due' => '1440',
            'assigned_to' => $tech !== null ? (string) $tech : '', 'passcode_type' => 'none',
        ]);
        if (!$res['ok']) {
            return ['ok' => false, 'error' => implode(' ', $res['errors'])];
        }
        $this->db->prepare("UPDATE fm_v2_repairs SET kind = 'warranty', parent_id = ? WHERE id = ?")->execute([$id, $res['id']]);
        return ['ok' => true, 'id' => $res['id']];
    }

    /**
     * Senarai waranti: tiket diambil yang waranti masih aktif, dan tuntutan waranti.
     * @return list<array<string,mixed>>
     */
    public function warrantyList(array $user, string $search = '', bool $claims = false): array
    {
        fm_require($user, 'repair.view');
        [$where, $params] = self::readScope($user);
        $until = 'DATE(r.collected_at + INTERVAL (r.warranty_days + r.warranty_extra_days) DAY)';
        $where .= $claims ? " AND r.kind = 'warranty'" : " AND r.status = 'collected' AND r.warranty_days + r.warranty_extra_days > 0 AND {$until} >= CURDATE()";
        $search = trim($search);
        if ($search !== '') {
            $where .= ' AND (r.ticket_no LIKE ? OR r.customer_phone LIKE ? OR r.customer_name LIKE ?)';
            $like = '%' . addcslashes($search, '%_\\') . '%';
            array_push($params, $like, '%' . addcslashes(preg_replace('/\D/', '', $search) ?: $search, '%_\\') . '%', $like);
        }
        $st = $this->db->prepare("SELECT r.id, r.ticket_no, r.status, r.kind, r.customer_name, r.customer_phone, r.device_brand, r.device_model, r.warranty_days, r.warranty_extra_days, r.warranty_extra_sen, r.collected_at, r.created_at,
                IF(r.collected_at IS NULL, NULL, {$until}) AS warranty_until, b.name AS branch_name, t.username AS tech_name, pr.ticket_no AS parent_no, pr.id AS parent_id_ref, pt.username AS parent_tech
            FROM fm_v2_repairs r JOIN fm_v2_branches b ON b.id = r.branch_id LEFT JOIN fm_v2_users t ON t.id = r.assigned_to
            LEFT JOIN fm_v2_repairs pr ON pr.id = r.parent_id LEFT JOIN fm_v2_users pt ON pt.id = pr.assigned_to
            WHERE {$where} ORDER BY " . ($claims ? 'r.id DESC' : 'warranty_until, r.id') . ' LIMIT 300');
        $st->execute($params);
        $rows = array_map(fn (array $r): array => $claims ? $r : FmPoints::adjustTicket($this->db, $r), $st->fetchAll());
        return $claims ? $rows : array_values(array_filter($rows, static fn (array $r): bool => $r['warranty_note'] !== null || ($r['warranty_until'] ?? null) >= date('Y-m-d')));
    }

    public const BANK_RECEIPT_MAX = 6291456;
    private const BANK_RECEIPT_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** V2.94 Folder bukti bayaran: di luar public, bawah folder runtime (sama tempat gambar item/resit claim). */
    public static function bankReceiptDir(): string
    {
        return (defined('FM_RUNTIME_DIR') ? FM_RUNTIME_DIR : dirname(__DIR__) . '/private') . '/uploads/bank-receipts';
    }

    /**
     * V2.94 Simpan bukti bayaran (gambar) pada tiket yang ada bayaran bukan tunai. Jenis sebenar fail disemak, bukan nama fail.
     * Muat naik baharu menggantikan yang lama (fail lama dipadam).
     * @param array<string,mixed>|null $file entri $_FILES
     * @return array{ok:bool,error?:string}
     */
    public function setBankReceipt(array $user, int $id, ?array $file): array
    {
        fm_require($user, 'payment.create');
        $repair = $this->find($user, $id);
        if ($repair === null) {
            return ['ok' => false, 'error' => 'Tiket tidak dijumpai.'];
        }
        $nc = $this->db->prepare("SELECT COUNT(*) FROM fm_v2_repair_payments WHERE repair_id = ? AND type = 'payment' AND method <> 'cash'");
        $nc->execute([$id]);
        if ((int) $nc->fetchColumn() < 1) {
            return ['ok' => false, 'error' => 'Bukti bayaran hanya untuk bayaran selain tunai.'];
        }
        $saved = self::storeBankImage($file);
        if ($saved['name'] === null) {
            return ['ok' => false, 'error' => (string) $saved['error']];
        }
        $old = (string) $this->db->query('SELECT bank_receipt FROM fm_v2_repairs WHERE id = ' . (int) $id)->fetchColumn();
        $this->db->prepare('UPDATE fm_v2_repairs SET bank_receipt = ? WHERE id = ?')->execute([$saved['name'], $id]);
        self::dropBankImage($old);
        return ['ok' => true];
    }

    /**
     * Semak dan simpan gambar bukti bayaran (dikongsi tiket dan jualan Opay). Jenis sebenar fail disemak, bukan nama fail.
     * @param array<string,mixed>|null $file entri $_FILES
     * @return array{name:?string,error:?string}
     */
    public static function storeBankImage(?array $file): array
    {
        $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($file === null || $err === UPLOAD_ERR_NO_FILE) {
            return ['name' => null, 'error' => 'Pilih gambar bukti bayaran.'];
        }
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || (int) ($file['size'] ?? 0) > self::BANK_RECEIPT_MAX) {
            return ['name' => null, 'error' => 'Gambar terlalu besar (maks 6 MB).'];
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($err !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) {
            return ['name' => null, 'error' => 'Muat naik gambar gagal. Cuba lagi.'];
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $info = @getimagesize($tmp);
        if (!isset(self::BANK_RECEIPT_TYPES[$mime]) || !is_array($info) || ($info['mime'] ?? '') !== $mime || $info[0] < 1 || $info[1] < 1 || $info[0] > 12000 || $info[1] > 12000) {
            return ['name' => null, 'error' => 'Gambar mesti JPG, PNG atau WEBP.'];
        }
        $dir = self::bankReceiptDir();
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create bank receipt dir');
        }
        if (is_link($dir)) {
            throw new RuntimeException('Unsafe bank receipt dir');
        }
        $name = bin2hex(random_bytes(16)) . '.' . self::BANK_RECEIPT_TYPES[$mime];
        if (!move_uploaded_file($tmp, $dir . '/' . $name)) {
            throw new RuntimeException('Cannot store bank receipt');
        }
        chmod($dir . '/' . $name, 0600);
        return ['name' => $name, 'error' => null];
    }

    /** Padam fail bukti bayaran lama (nama dipadankan dengan corak ketat sebelum disentuh). */
    public static function dropBankImage(string $name): void
    {
        $path = self::bankReceiptDir() . '/' . $name;
        if (preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name) && is_file($path) && !is_link($path)) {
            @unlink($path);
        }
    }

    /** @return array{path:string,mime:string}|null fail dalam folder bukti bayaran untuk nama yang sah */
    public static function bankImagePath(string $name): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name, $m)) {
            return null;
        }
        $path = self::bankReceiptDir() . '/' . $name;
        if (!is_file($path) || is_link($path)) {
            return null;
        }
        return ['path' => $path, 'mime' => array_search($m[1], self::BANK_RECEIPT_TYPES, true) ?: 'application/octet-stream'];
    }

    /** Fail bukti bayaran untuk tiket yang boleh dilihat pengguna (skop cawangan). @return array{path:string,mime:string}|null */
    public function bankReceiptFile(array $user, int $id): ?array
    {
        $r = $this->findForView($user, $id);
        return self::bankImagePath((string) ($r['bank_receipt'] ?? ''));
    }

    public const PAID_PER_PAGE = 10;

    /**
     * Invois dibayar: tiket yang jumlah bayaran bersih (tolak refund) sudah cukup menampung jumlah caj.
     * Guna data fm_v2_repair_payments sedia ada. Tarikh = bayaran terakhir (bukan refund).
     * @param array{q?:string,from?:string,to?:string,branch?:int,method?:string,page?:int} $f
     * @return array{rows:list<array<string,mixed>>,total:int,pages:int,page:int,sum_sen:int}
     */
    /** V2.59 Hari semasa senarai Invois dibayar: tarikh sah (YYYY-MM-DD) atau hari ini (Asia/Kuala_Lumpur); tidak melebihi hari ini. */
    public static function payDay(string $d): string
    {
        $today = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
        $ok = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $d) === 1 && strtotime($d) !== false && date('Y-m-d', strtotime($d)) === $d;
        return $ok && $d <= $today ? $d : $today;
    }

    /** V2.57 Invois special case: kategori kerosakan (nama pakej Special Case). */
    public const SPECIAL_CATS = ['Sub IC', 'Back Glass', 'Apple Part Genuine'];

    public function paidInvoices(array $user, array $f): array
    {
        fm_require($user, 'repair.view');
        [$where, $params] = self::readScope($user);
        $where .= ' AND r.paid_sen > 0 AND r.paid_sen >= r.total_sen';
        if (!empty($f['special'])) {
            $cat = (string) ($f['cat'] ?? '');
            $cats = in_array($cat, self::SPECIAL_CATS, true) ? [$cat] : self::SPECIAL_CATS;
            $where .= ' AND r.pkg_name IN (' . implode(',', array_fill(0, count($cats), '?')) . ')';
            array_push($params, ...$cats);
        }
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $digits = preg_replace('/\D/', '', $q);
            $where .= ' AND (r.ticket_no LIKE ? OR r.customer_name LIKE ? OR r.customer_phone LIKE ?)';
            array_push($params, $like, $like, '%' . addcslashes($digits !== '' ? $digits : $q, '%_\\') . '%');
        }
        $date = static fn (string $d): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/D', $d) === 1 && strtotime($d) !== false;
        if ($date((string) ($f['from'] ?? ''))) {
            $where .= ' AND DATE(r.last_paid) >= ?';
            $params[] = $f['from'];
        }
        if ($date((string) ($f['to'] ?? ''))) {
            $where .= ' AND DATE(r.last_paid) <= ?';
            $params[] = $f['to'];
        }
        if ((int) ($f['branch'] ?? 0) > 0) {
            $where .= ' AND r.branch_id = ?';
            $params[] = (int) $f['branch'];
        }
        $method = (string) ($f['method'] ?? '');
        if ($method !== '' && isset(self::METHODS[$method])) {
            $where .= " AND EXISTS (SELECT 1 FROM fm_v2_repair_payments px WHERE px.repair_id = r.id AND px.type <> 'refund' AND px.method = ?)";
            $params[] = $method;
        }
        $from = "FROM (SELECT x.*, sp.name AS pkg_name, COALESCE(pp.parts, 0) + x.labour_sen + x.warranty_extra_sen AS total_sen, pay.paid_sen, pay.last_paid
                FROM fm_v2_repairs x
                LEFT JOIN fm_v2_service_packages sp ON sp.id = x.package_id AND sp.kind = 'special'
                JOIN (SELECT repair_id, SUM(CASE WHEN type = 'refund' THEN -amount_sen ELSE amount_sen END) AS paid_sen, MAX(CASE WHEN type <> 'refund' THEN created_at END) AS last_paid FROM fm_v2_repair_payments GROUP BY repair_id) pay ON pay.repair_id = x.id
                LEFT JOIN (SELECT repair_id, SUM(qty * unit_price_sen) AS parts FROM fm_v2_repair_parts GROUP BY repair_id) pp ON pp.repair_id = x.id) r
            JOIN fm_v2_branches b ON b.id = r.branch_id WHERE {$where}";
        $st = $this->db->prepare("SELECT COUNT(*), COALESCE(SUM(r.paid_sen), 0) {$from}");
        $st->execute($params);
        [$total, $sum] = array_map('intval', $st->fetch(\PDO::FETCH_NUM));
        $pages = max(1, (int) ceil($total / self::PAID_PER_PAGE));
        $page = max(1, min($pages, (int) ($f['page'] ?? 1)));
        $st = $this->db->prepare("SELECT r.id, r.branch_id, r.ticket_no, r.status, r.kind, r.customer_name, r.customer_phone, r.device_brand, r.device_model, r.total_sen, r.paid_sen, r.last_paid, r.pkg_name, r.bank_receipt, b.name AS branch_name,
                (SELECT COUNT(*) FROM fm_v2_repair_payments pn WHERE pn.repair_id = r.id AND pn.type = 'payment' AND pn.method <> 'cash') AS noncash_n,
                COALESCE((SELECT SUM(rp.qty * it.cost_sen) FROM fm_v2_repair_parts rp JOIN fm_v2_parts pt ON pt.id = rp.part_id JOIN fm_v2_items it ON it.id = pt.item_id WHERE rp.repair_id = r.id), 0) AS cost_sen,
                (SELECT GROUP_CONCAT(DISTINCT p.method ORDER BY p.method SEPARATOR ',') FROM fm_v2_repair_payments p WHERE p.repair_id = r.id AND p.type <> 'refund') AS methods,
                (SELECT GROUP_CONCAT(DISTINCT u.username ORDER BY u.username SEPARATOR ', ') FROM fm_v2_repair_payments p JOIN fm_v2_users u ON u.id = p.created_by WHERE p.repair_id = r.id AND p.type <> 'refund') AS staff
            {$from} ORDER BY r.last_paid DESC, r.id DESC LIMIT " . self::PAID_PER_PAGE . ' OFFSET ' . (($page - 1) * self::PAID_PER_PAGE));
        $st->execute($params);
        $rows = $st->fetchAll();
        // V2.58.1 Kos / Jualan / Margin / Untung: hanya parts.manage. Kos = jumlah kos item semasa bagi alat ganti tiket (tiada snapshot kos pada baris tiket).
        $showCost = fm_can($user, 'parts.manage');
        foreach ($rows as &$r) {
            if (!$showCost) { unset($r['cost_sen']); continue; }
            $sale = (int) $r['total_sen'];
            $r['profit_sen'] = $sale - (int) $r['cost_sen'];
            $r['margin_pct'] = $sale > 0 ? round($r['profit_sen'] * 100 / $sale, 1) : null;
        }
        unset($r);
        return ['rows' => $rows, 'total' => $total, 'pages' => $pages, 'page' => $page, 'sum_sen' => $sum, 'cost' => $showCost, 'canRefundPart' => fm_can($user, 'part.refund'), 'user' => $user];
    }

    public const PART_LOG_PER_PAGE = 10;

    /**
     * V2.55 Senarai tukar part: satu baris setiap alat ganti yang dipilih pada tiket (fm_v2_repair_parts) pada satu hari (tarikh ditambah).
     * Stok = stok semasa cawangan tiket (qty fizikal). Kos hanya untuk parts.manage. Staf: cawangan sendiri sahaja (scope).
     * Waranti baris: ACTIVE jika baris ada waranti dan (tiket belum diambil, atau belum tamat dari tarikh diambil).
     * @param array{date?:string,q?:string,branch?:int,page?:int} $f
     * @return array{rows:list<array<string,mixed>>,total:int,pages:int,page:int,date:string,cost:bool}
     */
    public function partChanges(array $user, array $f): array
    {
        fm_require($user, 'repair.view');
        [$where, $params] = self::readScope($user);
        $d = (string) ($f['date'] ?? '');
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $d) === 1 && strtotime($d) !== false && date('Y-m-d', strtotime($d)) === $d ? $d : (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
        $where .= ' AND DATE(rp.added_at) = ?';
        $params[] = $date;
        if ((int) ($f['branch'] ?? 0) > 0) {
            $where .= ' AND r.branch_id = ?';
            $params[] = (int) $f['branch'];
        }
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes(mb_substr($q, 0, 60), '%_\\') . '%';
            $where .= ' AND (r.ticket_no LIKE ? OR it.name LIKE ? OR it.sku LIKE ? OR it.barcode LIKE ? OR t.username LIKE ? OR b.name LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like, $like);
        }
        $from = 'FROM fm_v2_repair_parts rp JOIN fm_v2_repairs r ON r.id = rp.repair_id JOIN fm_v2_branches b ON b.id = r.branch_id JOIN fm_v2_parts p ON p.id = rp.part_id JOIN fm_v2_items it ON it.id = p.item_id LEFT JOIN fm_v2_users t ON t.id = r.assigned_to WHERE ' . $where;
        $n = $this->db->prepare('SELECT COUNT(*) ' . $from);
        $n->execute($params);
        $total = (int) $n->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PART_LOG_PER_PAGE));
        $page = max(1, min($pages, (int) ($f['page'] ?? 1)));
        $st = $this->db->prepare('SELECT rp.id, rp.qty, rp.unit_price_sen, rp.added_at, COALESCE(rp.warranty_months, it.warranty_months) AS line_warranty, r.id AS repair_id, r.ticket_no, r.status, r.kind, r.collected_at,
                b.name AS branch_name, t.username AS tech_name, COALESCE(NULLIF(it.barcode, \'\'), it.sku) AS code, it.name AS item_name, it.cost_sen, p.qty AS stock, p.id AS part_id '
            . $from . ' ORDER BY rp.added_at DESC, rp.id DESC LIMIT ' . self::PART_LOG_PER_PAGE . ' OFFSET ' . (($page - 1) * self::PART_LOG_PER_PAGE));
        $st->execute($params);
        $rows = $st->fetchAll();
        $now = time();
        foreach ($rows as &$r) {
            $days = self::warrantyDays((int) $r['line_warranty']);
            if ($days <= 0) $r['warranty_state'] = 'none';
            elseif ($r['collected_at'] === null) $r['warranty_state'] = 'wait';
            else $r['warranty_state'] = strtotime((string) $r['collected_at'] . ' +' . $days . ' days') >= $now ? 'active' : 'ended';
        }
        unset($r);
        $cost = fm_can($user, 'parts.manage');
        if (!$cost) foreach ($rows as &$r) unset($r['cost_sen']);
        unset($r);
        return ['rows' => $rows, 'total' => $total, 'pages' => $pages, 'page' => $page, 'date' => $date, 'cost' => $cost];
    }

    /** @return array{ok:bool,error?:string} */
    public function setTechNotes(array $user, int $id, string $notes): array
    {
        fm_require($user, 'repair.update');
        $notes = trim($notes);
        if (mb_strlen($notes) > 2000) {
            return ['ok' => false, 'error' => 'Nota juruteknik terlalu panjang.'];
        }
        $repair = $this->find($user, $id);
        if ($repair === null) {
            return ['ok' => false, 'error' => 'Tiket tidak dijumpai.'];
        }
        $this->db->prepare('UPDATE fm_v2_repairs SET tech_notes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$notes === '' ? null : $notes, $id]);
        return ['ok' => true];
    }

    /** Juruteknik tiket, admin cawangan dan owner sahaja. */
    public static function canSeePasscode(array $user, array $repair): bool
    {
        if ((int) ($user['active'] ?? 0) !== 1) {
            return false;
        }
        return in_array($user['role'] ?? '', ['owner', 'admin'], true) || (int) ($repair['assigned_to'] ?? 0) === (int) $user['id'];
    }

    /** @return array{ok:true,passcode:string}|array{ok:false,error:string} Setiap paparan direkod. */
    public function revealPasscode(array $user, int $id): array
    {
        $repair = $this->find($user, $id);
        if ($repair === null) {
            return ['ok' => false, 'error' => 'Tiket tidak dijumpai.'];
        }
        if (!self::canSeePasscode($user, $repair)) {
            throw new FmForbidden('repair.passcode');
        }
        if ($repair['passcode_enc'] === null) {
            return ['ok' => false, 'error' => 'Tiada password disimpan.'];
        }
        $plain = FmSecret::open((string) $repair['passcode_enc'], $id);
        if ($plain === null) {
            return ['ok' => false, 'error' => 'Password tidak dapat dibuka. Hubungi owner.'];
        }
        $this->db->prepare('INSERT INTO fm_v2_passcode_views (repair_id, viewed_by) VALUES (?, ?)')->execute([$id, $user['id']]);
        return ['ok' => true, 'passcode' => $plain];
    }

    /** @return list<array<string,mixed>> */
    public function passcodeViews(int $repairId): array
    {
        $st = $this->db->prepare('SELECT v.viewed_at, u.username FROM fm_v2_passcode_views v JOIN fm_v2_users u ON u.id = v.viewed_by WHERE v.repair_id = ? ORDER BY v.id DESC LIMIT 10');
        $st->execute([$repairId]);
        return $st->fetchAll();
    }

    /**
     * Bayar baki dan serah peranti dalam satu langkah (tiket mesti Siap).
     * @return array{ok:bool,error?:string}
     */
    public function settle(array $user, int $id, string $method, string $reference = ''): array
    {
        fm_require($user, 'repair.update');
        $reference = trim($reference);
        if (mb_strlen($reference) > 60) {
            return ['ok' => false, 'error' => 'Rujukan terlalu panjang.'];
        }
        $repair = $this->find($user, $id);
        if ($repair === null) {
            return ['ok' => false, 'error' => 'Tiket tidak dijumpai.'];
        }
        if (!in_array($repair['status'], self::WAITING, true)) {
            return ['ok' => false, 'error' => 'Tiket mesti Siap (atau Tak dapat dibaiki) sebelum diserah.'];
        }
        $balance = $this->summary($id)['balance_sen'];
        if ($balance < 0) {
            return ['ok' => false, 'error' => 'Terlebih bayar. Buat refund dahulu.'];
        }
        if ($balance > 0) {
            $res = $this->addPayment($user, $id, 'payment', $method, number_format($balance / 100, 2, '.', ''), $reference, '', false);
            if (!$res['ok']) {
                return $res;
            }
        }
        return $this->changeStatus($user, $id, 'collected', $repair['status'] === 'rejected' ? 'Dipulangkan (tak dapat dibaiki)' : 'Dibayar & diserah');
    }

    /**
     * Pelanggan lama ikut nombor telefon (dari tiket terdahulu dalam skop pengguna).
     * @return array{name:string,tickets:list<array<string,mixed>>}|null
     */
    public function customerByPhone(array $user, string $phone): ?array
    {
        fm_require($user, 'repair.view');
        $phone = preg_replace('/[\s-]/', '', $phone);
        if (!preg_match('/^\+?\d{9,15}$/', $phone)) {
            return null;
        }
        [$where, $params] = self::readScope($user);
        $st = $this->db->prepare("SELECT r.id, r.ticket_no, r.customer_name, r.device_brand, r.device_model, r.status, r.created_at FROM fm_v2_repairs r WHERE r.customer_phone = ? AND {$where} ORDER BY r.id DESC LIMIT 5");
        $st->execute([$phone, ...$params]);
        $rows = $st->fetchAll();
        return $rows ? ['name' => (string) $rows[0]['customer_name'], 'tickets' => $rows] : null;
    }

    /**
     * Tiket aktif untuk papan (bukan collected/cancelled). $mine = hanya tiket juruteknik ini.
     * @return list<array<string,mixed>>
     */
    public function board(array $user, bool $mine, string $q = '', int $branch = 0, bool $all = false): array
    {
        fm_require($user, 'repair.view');
        [$where, $params] = self::readScope($user);
        if ($mine) {
            $where .= ' AND r.assigned_to = ?';
            $params[] = (int) $user['id'];
        }
        // V2.68 carian no tiket / nama / telefon dan cawangan (skop cawangan pengguna tetap dikenakan di atas).
        $q = trim(mb_substr($q, 0, 60));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '\\%_') . '%';
            $where .= ' AND (r.ticket_no LIKE ? OR r.customer_name LIKE ? OR r.customer_phone LIKE ?' . ($all ? ' OR r.serial_imei LIKE ?' : '') . ')';
            array_push($params, $like, $like, $like);
            if ($all) $params[] = $like;
        }
        if ($branch > 0) {
            $where .= ' AND r.branch_id = ?';
            $params[] = $branch;
        }
        // V2.138 Semua tiket guna papan yang sama: semua status, terkini dahulu.
        $stSql = $all ? '1 = 1' : "r.status NOT IN ('collected','cancelled') OR EXISTS (SELECT 1 FROM fm_v2_repair_payments rf2 WHERE rf2.repair_id = r.id AND rf2.type = 'refund')";
        $orderSql = $all ? 'r.id DESC' : "r.status IN ('collected','cancelled'), r.due_at IS NULL, r.due_at, r.id";
        $st = $this->db->prepare("SELECT r.id, r.branch_id, r.ticket_no, r.status, r.customer_name, r.customer_phone, r.device_brand, r.device_model, r.issue, r.due_at, r.assigned_to,
                COALESCE((SELECT SUM(rp.qty) FROM fm_v2_repair_parts rp WHERE rp.repair_id = r.id), 0) AS part_qty,
                p.name AS package_name, t.username AS tech_name, b.name AS branch_name,
                TIMESTAMPDIFF(MINUTE, r.created_at, NOW()) AS age_min, DATE(r.created_at) AS created_date,
                (r.due_at IS NOT NULL AND r.due_at < NOW() AND r.status NOT IN ('ready','rejected','collected','cancelled')) AS late, r.kind,
                EXISTS (SELECT 1 FROM fm_v2_repair_payments rf WHERE rf.repair_id = r.id AND rf.type = 'refund') AS has_refund,
                (COALESCE((SELECT SUM(rp2.qty * rp2.unit_price_sen) FROM fm_v2_repair_parts rp2 WHERE rp2.repair_id = r.id), 0) + r.labour_sen + r.warranty_extra_sen > 0
                 AND COALESCE((SELECT SUM(CASE WHEN pm.type = 'refund' THEN -pm.amount_sen ELSE pm.amount_sen END) FROM fm_v2_repair_payments pm WHERE pm.repair_id = r.id), 0)
                     >= COALESCE((SELECT SUM(rp3.qty * rp3.unit_price_sen) FROM fm_v2_repair_parts rp3 WHERE rp3.repair_id = r.id), 0) + r.labour_sen + r.warranty_extra_sen) AS fully_paid
            FROM fm_v2_repairs r JOIN fm_v2_branches b ON b.id = r.branch_id
            LEFT JOIN fm_v2_service_packages p ON p.id = r.package_id LEFT JOIN fm_v2_users t ON t.id = r.assigned_to
            WHERE ({$stSql}) AND {$where}
            ORDER BY {$orderSql} LIMIT 300");
        $st->execute($params);
        return $st->fetchAll();
    }

    private function logMovement(int $partId, int $change, string $reason, ?int $repairId, ?string $note, int $userId): void
    {
        $this->db->prepare('INSERT INTO fm_v2_part_movements (part_id, qty_change, reason, repair_id, note, created_by) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$partId, $change, $reason, $repairId, $note, $userId]);
    }

    private function insertPayment(int $repairId, string $type, string $method, int $sen, ?string $reference, ?string $note, int $userId): void
    {
        $this->db->prepare('INSERT INTO fm_v2_repair_payments (repair_id, type, method, amount_sen, reference, note, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$repairId, $type, $method, $sen, $reference, $note, $userId]);
    }

    /** @return list<array{id:int,name:string}> */
    public function branches(array $user): array
    {
        if (self::isAdmin($user)) {
            return $this->db->query('SELECT id, name FROM fm_v2_branches WHERE active = 1 ORDER BY ' . FmParts::BRANCH_ORDER)->fetchAll();
        }
        $st = $this->db->prepare('SELECT id, name FROM fm_v2_branches WHERE id = ? AND active = 1');
        $st->execute([(int) ($user['branch_id'] ?? 0)]);
        return $st->fetchAll();
    }

    /** Senarai cawangan untuk penapis paparan (Management nampak semua). Borang tindakan kekal guna branches(). */
    public function viewBranches(array $user): array
    {
        return self::canViewAll($user) ? $this->db->query('SELECT id, name FROM fm_v2_branches WHERE active = 1 ORDER BY ' . FmParts::BRANCH_ORDER)->fetchAll() : $this->branches($user);
    }

    /** @return array{0:string,1:list<int>} */
    public static function scope(array $user, string $col = 'r.branch_id'): array
    {
        if (self::isAdmin($user)) {
            return ['1 = 1', []];
        }
        $branch = (int) ($user['branch_id'] ?? 0);
        // Pengguna tanpa cawangan tidak nampak apa-apa (fail closed).
        return $branch > 0 ? [$col . ' = ?', [$branch]] : ['1 = 0', []];
    }

    private function branchExists(int $id): bool
    {
        $st = $this->db->prepare('SELECT 1 FROM fm_v2_branches WHERE id = ? AND active = 1');
        $st->execute([$id]);
        return (bool) $st->fetchColumn();
    }

    private function logStatus(int $repairId, ?string $from, string $to, ?string $note, int $userId): void
    {
        $this->db->prepare('INSERT INTO fm_v2_repair_history (repair_id, from_status, to_status, note, changed_by) VALUES (?, ?, ?, ?, ?)')
            ->execute([$repairId, $from, $to, $note, $userId]);
    }
}

/** Stok alat ganti ikut cawangan. Setiap perubahan stok direkod dalam part_movements. */
final class FmParts
{
    /**
     * V2.19 item induk: satu baris fm_v2_items setiap item (nama, SKU, barcode, harga, brand, gambar, status);
     * fm_v2_parts = stok item itu di satu cawangan (kuantiti, minimum). Id fm_v2_parts kekal id stok cawangan.
     */
    public const FROM = 'fm_v2_parts p JOIN fm_v2_items it ON it.id = p.item_id';
    public const COLS = 'p.id, p.branch_id, p.item_id, p.qty, p.defect_qty, p.min_qty, p.created_at, it.sku, it.barcode, it.name, it.category, it.cost_sen, it.price_sen, it.promo_sen,
        it.brand, it.colour, it.point, it.pointshop, it.warranty_months, it.image, it.active';

    public function __construct(private PDO $db) {}

    /** @return list<array<string,mixed>> */
    public function list(array $user, string $search = ''): array
    {
        fm_require($user, 'parts.view');
        [$where, $params] = FmRepair::readScope($user, 'p.branch_id');
        $search = trim($search);
        if ($search !== '') {
            $where .= ' AND (it.sku LIKE ? OR it.name LIKE ?)';
            $like = '%' . addcslashes($search, '%_\\') . '%';
            array_push($params, $like, $like);
        }
        $st = $this->db->prepare('SELECT ' . self::COLS . ', b.name AS branch_name FROM ' . self::FROM . " JOIN fm_v2_branches b ON b.id = p.branch_id WHERE p.active = 1 AND it.active = 1 AND {$where} ORDER BY it.name LIMIT 500");
        $st->execute($params);
        return $st->fetchAll();
    }

    /**
     * @param array<string,mixed> $input
     * @return array{ok:true,id:int}|array{ok:false,errors:array<string,string>}
     */
    public function create(array $user, array $input, ?array $file = null): array
    {
        fm_require($user, 'parts.manage');
        $s = static fn (string $k): string => trim((string) ($input[$k] ?? ''));
        $errors = [];
        // Owner: stok awal setiap cawangan sekali gus (macam borang ADD ITEM lama). Lain: cawangan sendiri sahaja.
        $qtys = [];
        $multi = FmRepair::canViewAll($user) && (($input['all_branches'] ?? '') === '1' || array_filter(array_keys($input), static fn ($k): bool => str_starts_with((string) $k, 'qty_b')) !== []);
        if ($multi) {
            foreach ($this->db->query('SELECT id FROM fm_v2_branches WHERE active = 1 ORDER BY name')->fetchAll() as $b) {
                $qtys[(int) $b['id']] = $s('qty_b' . (int) $b['id']);
            }
            if (!$qtys) {
                $errors['qty'] = 'Tiada cawangan aktif.';
            }
        } else {
            $branchId = FmRepair::canViewAll($user) ? ((int) $s('branch_id') ?: (int) ($user['branch_id'] ?? 0)) : (int) ($user['branch_id'] ?? 0);
            $st = $this->db->prepare('SELECT 1 FROM fm_v2_branches WHERE id = ? AND active = 1');
            $st->execute([$branchId]);
            if (!$st->fetchColumn()) {
                $errors['branch_id'] = 'Cawangan tidak sah.';
            }
            $qtys[$branchId] = $s('qty');
        }
        foreach ($qtys as $bid => $q) {
            $n = $q === '' ? 0 : (ctype_digit($q) ? (int) $q : -1);
            if ($n < 0 || $n > 100000) {
                $errors[$multi ? 'qty_b' . $bid : 'qty'] = 'Kuantiti tidak sah.';
            }
            $qtys[$bid] = max(0, $n);
        }
        $sku = strtoupper($s('sku'));
        // One-code UI: normalize the scanned code; legacy callers may still supply both.
        if ($sku === '' && isset($input['barcode'])) $input['barcode'] = strtoupper(trim((string) $input['barcode']));
        if ($sku !== '' && !preg_match('/^[A-Z0-9._-]{2,40}$/', $sku)) {
            $errors['sku'] = 'SKU tidak sah (2-40 aksara A-Z 0-9 . _ -).';
        }
        $name = $s('name');
        if ($name === '' || mb_strlen($name) > 120) {
            $errors['name'] = 'Nama diperlukan.';
        }
        $cost = FmRepair::parseMoney($s('cost'));
        $price = FmRepair::parseMoney($s('price'));
        if ($cost === null) {
            $errors['cost'] = 'Kos tidak sah.';
        }
        if ($price === null) {
            $errors['price'] = 'Harga tidak sah.';
        }
        [$category, $barcode, $minQty] = $this->extra($input, $errors);
        $a = $this->attrs($input, $errors);
        $active = $s('active') === '0' ? 0 : 1;
        if (!$errors) {
            $image = $this->storeImage($file, $errors);
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        $this->db->beginTransaction();
        try {
            // Barcode auto bernombor (seperti sistem lama) bila dibiar kosong. Kunci supaya dua pengguna tidak dapat nombor sama.
            $this->db->query("SELECT GET_LOCK('fm_v2_parts_barcode', 5)")->fetchColumn();
            if ($barcode === null) {
                // Barcode auto ikut sistem lama: huruf pertama nama + 2 huruf brand + nombor id 4 digit (cth. LCD IPHONE 6S, Apple -> LAP0038).
                $prefix = self::codePrefix((string) ($a['brand'] ?? ''), $name);
                for ($n = $this->nextItemNo(); ; $n++) {
                    $barcode = $prefix . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
                    if (!$this->skuUsed($barcode) && !$this->barcodeUsed($barcode)) {
                        break;
                    }
                }
            }
            if ($sku === '') {
                $sku = strtoupper($barcode);
            }
            // Satu item induk sahaja; SKU dan barcode unik untuk semua cawangan.
            if ($this->skuUsed($sku)) {
                $errors['sku'] = 'SKU sudah wujud.';
            }
            if ($this->barcodeTaken($barcode, 0)) {
                $errors['barcode'] = 'Barcode sudah digunakan.';
            }
            if ($errors) {
                $this->db->query("SELECT RELEASE_LOCK('fm_v2_parts_barcode')")->fetchColumn();
                $this->db->rollBack();
                $this->dropImage($image);
                return ['ok' => false, 'errors' => $errors];
            }
            $this->db->prepare('INSERT INTO fm_v2_items (sku, barcode, name, category, cost_sen, price_sen, promo_sen, brand, colour, point, pointshop, warranty_months, image, active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$sku, $barcode, $name, $category, $cost, $price, $a['promo_sen'], $a['brand'], $a['colour'], $a['point'], $a['pointshop'], $a['warranty_months'], $image, $active]);
            $itemId = (int) $this->db->lastInsertId();
            // Stok cawangan: satu baris kecil (kuantiti + minimum) bagi setiap cawangan.
            $ins = $this->db->prepare('INSERT INTO fm_v2_parts (branch_id, item_id, qty, min_qty) VALUES (?, ?, ?, ?)');
            $first = 0;
            $firstStock = 0;
            foreach ($qtys as $bid => $qty) {
                $ins->execute([$bid, $itemId, $qty, $minQty]);
                $id = (int) $this->db->lastInsertId();
                $first = $first ?: $id;
                if ($qty > 0) {
                    $firstStock = $firstStock ?: $id;
                    $this->log($id, $qty, 'stock_in', 'Stok awal', (int) $user['id']);
                }
            }
            $this->db->commit();
            $this->db->query("SELECT RELEASE_LOCK('fm_v2_parts_barcode')")->fetchColumn();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->db->query("SELECT RELEASE_LOCK('fm_v2_parts_barcode')")->fetchColumn();
            $this->dropImage($image);
            throw $e;
        }
        return ['ok' => true, 'id' => $firstStock ?: $first];
    }

    public const IMG_MAX = 2097152;
    private const IMG_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** Folder gambar item: di luar public, bawah folder runtime (sama tempat sessions). */
    public static function imageDir(): string
    {
        return (defined('FM_RUNTIME_DIR') ? FM_RUNTIME_DIR : dirname(__DIR__) . '/private') . '/uploads/items';
    }

    /**
     * Simpan gambar yang dimuat naik (pilihan). Semak saiz, jenis sebenar (bukan nama fail) dan dimensi.
     * @param array<string,mixed>|null $file entri $_FILES
     */
    public function storeImage(?array $file, array &$errors): ?string
    {
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || (int) ($file['size'] ?? 0) > self::IMG_MAX) {
            $errors['image'] = 'Gambar terlalu besar (maks 2 MB).';
            return null;
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($err !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) {
            $errors['image'] = 'Muat naik gambar gagal. Cuba lagi.';
            return null;
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $info = @getimagesize($tmp);
        if (!isset(self::IMG_TYPES[$mime]) || !is_array($info) || ($info['mime'] ?? '') !== $mime || $info[0] < 1 || $info[1] < 1 || $info[0] > 8000 || $info[1] > 8000) {
            $errors['image'] = 'Gambar mesti JPG, PNG atau WEBP.';
            return null;
        }
        $dir = self::imageDir();
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create image dir');
        }
        if (is_link($dir)) {
            throw new RuntimeException('Unsafe image dir');
        }
        $name = bin2hex(random_bytes(16)) . '.' . self::IMG_TYPES[$mime];
        if (!move_uploaded_file($tmp, $dir . '/' . $name)) {
            throw new RuntimeException('Cannot store image');
        }
        chmod($dir . '/' . $name, 0600);
        return $name;
    }

    /** Buang fail gambar jika tiada item lain lagi menggunakannya. */
    /** Tukar gambar item (induk) sahaja: simpan fail baharu, buang yang lama jika tiada item lain guna. */
    public function setItemImage(int $itemId, ?array $file, array &$errors): bool
    {
        $image = $this->storeImage($file, $errors);
        if ($image === null) {
            return !$errors;
        }
        $st = $this->db->prepare('SELECT image FROM fm_v2_items WHERE id = ?');
        $st->execute([$itemId]);
        $old = $st->fetchColumn();
        $this->db->prepare('UPDATE fm_v2_items SET image = ? WHERE id = ?')->execute([$image, $itemId]);
        if (is_string($old) && $old !== '' && $old !== $image) {
            $this->dropImage($old);
        }
        return true;
    }

    private function dropImage(?string $name): void
    {
        if ($name === null || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name)) {
            return;
        }
        $st = $this->db->prepare('SELECT 1 FROM fm_v2_items WHERE image = ? LIMIT 1');
        $st->execute([$name]);
        if (!$st->fetchColumn() && is_file(self::imageDir() . '/' . $name)) {
            @unlink(self::imageDir() . '/' . $name);
        }
    }

    /** Laluan fail gambar untuk item yang boleh dilihat pengguna. @return array{path:string,mime:string}|null */
    public function imageFile(array $user, int $id): ?array
    {
        $r = $this->find($user, $id);
        $name = (string) ($r['image'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name, $m)) {
            return null;
        }
        $path = self::imageDir() . '/' . $name;
        if (!is_file($path) || is_link($path)) {
            return null;
        }
        return ['path' => $path, 'mime' => array_search($m[1], self::IMG_TYPES, true) ?: 'application/octet-stream'];
    }

    /** Awalan kod: huruf pertama nama item + 2 huruf pertama brand (X jika tiada). Sama seperti pratonton dalam fm.js. */
    public static function codePrefix(string $brand, string $name): string
    {
        $n = preg_replace('/[^A-Z]/', '', strtoupper($name)) ?? '';
        $b = preg_replace('/[^A-Z]/', '', strtoupper($brand)) ?? '';
        return ($n === '' ? 'X' : $n[0]) . str_pad(substr($b, 0, 2), 2, 'X');
    }

    /** Nombor id barang seterusnya (dikongsi semua awalan): nombor terbesar pada kod gaya AAA0000 + 1. */
    public function nextItemNo(): int
    {
        $max = (int) $this->db->query("SELECT COALESCE(MAX(CAST(SUBSTRING(barcode, 4) AS UNSIGNED)), 0) FROM fm_v2_items WHERE barcode REGEXP '^[A-Z]{3}[0-9]{4,6}$'")->fetchColumn();
        return $max + 1;
    }

    private function barcodeUsed(string $barcode): bool
    {
        $st = $this->db->prepare('SELECT 1 FROM fm_v2_items WHERE barcode = ? LIMIT 1');
        $st->execute([$barcode]);
        return (bool) $st->fetchColumn();
    }

    private function skuUsed(string $sku): bool
    {
        $st = $this->db->prepare('SELECT 1 FROM fm_v2_items WHERE sku = ? LIMIT 1');
        $st->execute([$sku]);
        return (bool) $st->fetchColumn();
    }

    /** Senarai brand / warna yang pernah digunakan (untuk cadangan dalam borang). @return array{brand:list<string>,colour:list<string>} */
    public function suggestions(): array
    {
        $out = [];
        foreach (['brand', 'colour'] as $c) {
            $out[$c] = array_map('strval', $this->db->query("SELECT DISTINCT {$c} FROM fm_v2_items WHERE {$c} IS NOT NULL AND {$c} <> '' ORDER BY {$c} LIMIT 300")->fetchAll(PDO::FETCH_COLUMN));
        }
        return $out;
    }

    /** Medan V2.18 (borang ADD ITEM lama). @return array{brand:?string,colour:?string,point:int,pointshop:int,warranty_months:int,promo_sen:int} */
    private function attrs(array $input, array &$errors): array
    {
        $s = static fn (string $k): string => trim((string) ($input[$k] ?? ''));
        $brand = mb_strtoupper($s('brand'));
        $colour = mb_strtoupper($s('colour'));
        if (mb_strlen($brand) > 40) {
            $errors['brand'] = 'Brand terlalu panjang (maks 40).';
        }
        if (mb_strlen($colour) > 30) {
            $errors['colour'] = 'Warna terlalu panjang (maks 30).';
        }
        // Point hanya untuk item Pointshop: wajib (1 ke atas) bila Pointshop Ya, diabaikan (0) bila Tidak.
        $pointshop = $s('pointshop') === '1' ? 1 : 0;
        $point = 0;
        if ($pointshop === 1) {
            $point = ctype_digit($s('point')) && (int) $s('point') >= 1 && (int) $s('point') <= 100000 ? (int) $s('point') : -1;
            if ($point < 0) {
                $errors['point'] = $s('point') === '' ? 'Point wajib diisi bila Pointshop Ya.' : 'Point tidak sah (1 hingga 100000).';
            }
        }
        $promo = $s('promo') === '' ? 0 : FmRepair::parseMoney($s('promo'));
        if ($promo === null) {
            $errors['promo'] = 'Harga promo tidak sah.';
        }
        return ['brand' => $brand === '' ? null : $brand, 'colour' => $colour === '' ? null : $colour, 'point' => max(0, $point),
            'pointshop' => $pointshop, 'warranty_months' => $s('warranty') === '12' ? 12 : 0, 'promo_sen' => (int) $promo];
    }

    /** Tambah stok (positif) atau pelarasan (negatif, perlu sebab). @return array{ok:bool,error?:string} */
    public function adjust(array $user, int $id, int $change, string $note): array
    {
        fm_require($user, 'parts.manage');
        return $this->changeStock($user,$id,$change,$note,false);
    }

    private function changeStock(array $user, int $id, int $change, string $note, bool $receipt): array
    {
        $note = trim($note);
        if ($change === 0 || abs($change) > 100000) {
            return ['ok' => false, 'error' => 'Kuantiti tidak sah.'];
        }
        if ($change < 0 && $note === '') {
            return ['ok' => false, 'error' => 'Sebab pelarasan diperlukan.'];
        }
        if (mb_strlen($note) > 255) {
            return ['ok' => false, 'error' => 'Nota terlalu panjang.'];
        }
        [$where, $params] = FmRepair::readScope($user, 'branch_id');
        $this->db->beginTransaction();
        try {
            $active = $receipt ? " AND active=1 AND EXISTS (SELECT 1 FROM fm_v2_branches b WHERE b.id=fm_v2_parts.branch_id AND b.active=1) AND EXISTS (SELECT 1 FROM fm_v2_items it WHERE it.id=fm_v2_parts.item_id AND it.active=1)" : '';
            $st = $this->db->prepare("UPDATE fm_v2_parts SET qty = qty + ? WHERE id = ? AND qty + ? >= 0 AND {$where}{$active}");
            $st->execute([$change, $id, $change, ...$params]);
            if ($st->rowCount() !== 1) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Alat ganti tidak dijumpai atau stok tidak cukup.'];
            }
            $this->log($id, $change, $change > 0 ? 'stock_in' : 'adjust', $note ?: null, (int) $user['id']);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true];
    }

    /**
     * V2.19.4 Defect: 'mark' pindah unit dari stok tersedia ke defect (tidak boleh dijual/guna); 'writeoff' buang unit defect.
     * @return array{ok:bool,error?:string}
     */
    public function defect(array $user, int $id, string $action, int $qty, string $note): array
    {
        // V2.51: catat rosak (mark) dibenarkan staf cawangan sendiri (parts.defect + skop cawangan); hapus kira kekal parts.manage.
        fm_require($user, $action === 'writeoff' ? 'parts.manage' : 'parts.defect');
        $note = trim($note);
        if (!in_array($action, ['mark', 'writeoff'], true) || $qty < 1 || $qty > 100000) {
            return ['ok' => false, 'error' => 'Kuantiti rosak tidak sah.'];
        }
        if ($note === '' || mb_strlen($note) > 200) {
            return ['ok' => false, 'error' => 'Nyatakan sebab (maks 200 aksara).'];
        }
        [$where, $params] = FmRepair::readScope($user, 'p.branch_id');
        $this->db->beginTransaction();
        try {
            $sql = $action === 'mark'
                ? 'UPDATE fm_v2_parts p SET p.qty = p.qty - ?, p.defect_qty = p.defect_qty + ? WHERE p.id = ? AND p.qty - ' . self::RESERVED . " >= ? AND {$where}"
                : "UPDATE fm_v2_parts p SET p.defect_qty = p.defect_qty - ? WHERE p.id = ? AND p.defect_qty >= ? AND {$where}";
            $st = $this->db->prepare($sql);
            $st->execute($action === 'mark' ? [$qty, $qty, $id, $qty, ...$params] : [$qty, $id, $qty, ...$params]);
            if ($st->rowCount() !== 1) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => $action === 'mark' ? 'Stok tersedia tidak cukup.' : 'Unit rosak tidak cukup.'];
            }
            $this->log($id, -$qty, $action === 'mark' ? 'defect' : 'defect_out', $note, (int) $user['id']);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true];
    }

    public const DEFECT_REASONS = ['Skrin pecah', 'Tidak berfungsi / mati', 'Rosak semasa pasang', 'Rosak dari pembekal', 'Terkena air / lembap', 'Lain-lain'];
    public const WRITEOFF_REASONS = ['Dilupuskan', 'Dipulang kepada pembekal', 'Lain-lain'];
    public const DEFECT_PER_PAGE = 10;

    /** Sebab daripada senarai tetap (+ teks bebas untuk "Lain-lain") menjadi satu nota pergerakan. @return array{0:string,1:string} nota, ralat */
    public static function reasonNote(string $reason, string $other, array $allowed): array
    {
        $reason = trim($reason);
        $other = trim($other);
        if (!in_array($reason, $allowed, true)) {
            return ['', 'Pilih sebab.'];
        }
        if ($reason === 'Lain-lain') {
            return $other === '' || mb_strlen($other) > 150 ? ['', 'Nyatakan sebab lain-lain (maks 150 aksara).'] : ['Lain-lain: ' . $other, ''];
        }
        return [$reason, ''];
    }

    /**
     * V2.50 halaman Stok Rosak: satu baris setiap ITEM (jumlah rosak semua cawangan), 10 item satu halaman.
     * 'branches' = baris rosak setiap cawangan bagi item di halaman itu (untuk pop-up cawangan).
     * @return array{rows:list<array<string,mixed>>,branches:array<int,list<array<string,mixed>>>,page:int,pages:int,total:int,units:int,items:int,records:int}
     */
    public function defectPage(array $user, array $f = []): array
    {
        fm_require($user, 'parts.view');
        [$where, $params] = FmRepair::readScope($user, 'p.branch_id');
        $where .= ' AND p.defect_qty > 0';
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $where .= ' AND (it.sku LIKE ? OR it.name LIKE ? OR it.brand LIKE ? OR it.barcode = ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($params, $like, $like, $like, $q);
        }
        if (!empty($f['branch'])) {
            $where .= ' AND p.branch_id = ?';
            $params[] = (int) $f['branch'];
        }
        $base = ' FROM ' . self::FROM . ' JOIN fm_v2_branches b ON b.id = p.branch_id WHERE ' . $where;
        $sum = $this->db->prepare('SELECT COUNT(DISTINCT p.item_id), COALESCE(SUM(p.defect_qty), 0), COUNT(*)' . $base);
        $sum->execute($params);
        [$total, $units, $records] = array_map('intval', $sum->fetch(PDO::FETCH_NUM));
        $pages = max(1, (int) ceil($total / self::DEFECT_PER_PAGE));
        $page = min(max(1, (int) ($f['page'] ?? 1)), $pages);
        $st = $this->db->prepare('SELECT p.item_id, it.sku, it.name, it.brand, it.category, SUM(p.defect_qty) AS defect_qty, COUNT(*) AS branch_count' . $base
            . ' GROUP BY p.item_id, it.sku, it.name, it.brand, it.category ORDER BY it.name, p.item_id LIMIT ' . self::DEFECT_PER_PAGE . ' OFFSET ' . (($page - 1) * self::DEFECT_PER_PAGE));
        $st->execute($params);
        $rows = $st->fetchAll();
        $branches = [];
        if ($rows) {
            $ids = array_map(static fn (array $r): int => (int) $r['item_id'], $rows);
            $last = "(SELECT %s FROM fm_v2_part_movements m WHERE m.part_id = p.id AND m.reason IN ('defect', 'defect_from_br') ORDER BY m.id DESC LIMIT 1)";
            $bs = $this->db->prepare('SELECT p.id, p.branch_id, p.item_id, p.defect_qty, b.name AS branch_name, ' . sprintf($last, 'm.note') . ' AS last_note, ' . sprintf($last, 'm.created_at') . ' AS last_at'
                . $base . ' AND p.item_id IN (' . implode(',', $ids) . ') ORDER BY (b.name = \'' . self::STORE_NAME . '\') DESC, b.name, p.id');
            $bs->execute($params);
            foreach ($bs->fetchAll() as $r) {
                $branches[(int) $r['item_id']][] = $r;
            }
        }
        return ['rows' => $rows, 'branches' => $branches, 'page' => $page, 'pages' => $pages, 'total' => $total, 'units' => $units, 'items' => $total, 'records' => $records];
    }

    /** Catat rosak baharu ikut kod/barcode item dalam satu cawangan (sebab daripada senarai). @return array{ok:bool,error?:string} */
    public function defectBySku(array $user, int $branch, string $sku, int $qty, string $reason, string $other): array
    {
        fm_require($user, 'parts.defect');
        $sku = trim($sku);
        if ($sku === '' || mb_strlen($sku) > 40) {
            return ['ok' => false, 'error' => 'Kod item diperlukan.'];
        }
        [$note, $err] = self::reasonNote($reason, $other, self::DEFECT_REASONS);
        if ($err !== '') {
            return ['ok' => false, 'error' => $err];
        }
        [$where, $params] = FmRepair::readScope($user, 'p.branch_id');
        $st = $this->db->prepare('SELECT p.id FROM ' . self::FROM . " WHERE p.branch_id = ? AND (it.sku = ? OR it.barcode = ?) AND {$where} LIMIT 1");
        $st->execute([$branch, $sku, $sku, ...$params]);
        $id = (int) $st->fetchColumn();
        if ($id < 1) {
            return ['ok' => false, 'error' => 'Item dengan kod itu tiada di cawangan dipilih.'];
        }
        return $this->defect($user, $id, 'mark', $qty, $note);
    }

    /** Buang rosak (hapus kira) dengan sebab daripada senarai. @return array{ok:bool,error?:string} */
    public function writeoffRosak(array $user, int $id, int $qty, string $reason, string $other): array
    {
        [$note, $err] = self::reasonNote($reason, $other, self::WRITEOFF_REASONS);
        return $err !== '' ? ['ok' => false, 'error' => $err] : $this->defect($user, $id, 'writeoff', $qty, $note);
    }

    /** Hantar unit rosak sebuah cawangan ke Stor Utama (rosak cawangan tolak, rosak Stor Utama tambah). @return array{ok:bool,error?:string} */
    public function defectToStore(array $user, int $id, int $qty): array
    {
        fm_require($user, 'parts.defect');
        if ($qty < 1 || $qty > 100000) {
            return ['ok' => false, 'error' => 'Kuantiti rosak tidak sah.'];
        }
        [$where, $params] = FmRepair::readScope($user, 'p.branch_id');
        $this->db->beginTransaction();
        try {
            $st = $this->db->prepare('SELECT p.item_id, p.defect_qty, b.name AS branch_name FROM fm_v2_parts p JOIN fm_v2_branches b ON b.id = p.branch_id WHERE p.id = ? AND ' . $where . ' FOR UPDATE');
            $st->execute([$id, ...$params]);
            $row = $st->fetch();
            if (!$row) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Item tidak ditemui.'];
            }
            if ($row['branch_name'] === self::STORE_NAME) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Unit ini sudah berada di ' . self::STORE_NAME . '.'];
            }
            $sp = $this->db->prepare('SELECT p2.id FROM fm_v2_parts p2 JOIN fm_v2_branches b2 ON b2.id = p2.branch_id WHERE p2.item_id = ? AND b2.name = ? FOR UPDATE');
            $sp->execute([(int) $row['item_id'], self::STORE_NAME]);
            $storeId = (int) $sp->fetchColumn();
            if ($storeId < 1) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Rekod item ini tiada di ' . self::STORE_NAME . '.'];
            }
            $out = $this->db->prepare('UPDATE fm_v2_parts SET defect_qty = defect_qty - ? WHERE id = ? AND defect_qty >= ?');
            $out->execute([$qty, $id, $qty]);
            if ($out->rowCount() !== 1) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Unit rosak tidak cukup.'];
            }
            $this->db->prepare('UPDATE fm_v2_parts SET defect_qty = defect_qty + ? WHERE id = ?')->execute([$qty, $storeId]);
            $this->log($id, -$qty, 'defect_to_main', 'Hantar rosak ke ' . self::STORE_NAME, (int) $user['id']);
            $this->log($storeId, $qty, 'defect_from_br', 'Rosak diterima dari ' . $row['branch_name'], (int) $user['id']);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true];
    }

    private function log(int $partId, int $change, string $reason, ?string $note, int $userId): void
    {
        $this->db->prepare('INSERT INTO fm_v2_part_movements (part_id, qty_change, reason, note, created_by) VALUES (?, ?, ?, ?, ?)')
            ->execute([$partId, $change, $reason, $note, $userId]);
    }

    /** V2.19.2 satu peraturan untuk semua item & cawangan: stok tersedia bawah 2 (iaitu 1) = rendah. Stok 0 = tiada stok (neutral; tak semua cawangan simpan semua item). */
    public const LOW = 2;
    /** @return 'zero'|'low'|'ok' */
    public static function level(int $available): string
    {
        return $available <= 0 ? 'zero' : ($available < self::LOW ? 'low' : 'ok');
    }

    /** Kod ringkas cawangan (V2.19.3). Cawangan sedia ada ikut senarai; lain: huruf awal setiap perkataan (1 perkataan: 3 huruf). */
    /** V2.19.5 Stor utama (gudang): sumber stok untuk pindah ke cawangan. Dipapar dahulu dalam senarai stok. */
    public const STORE_NAME = 'Stor Utama';
    public const BRANCH_ORDER = "(name = 'Stor Utama') DESC, name";
    public const BRANCH_CODES = ['stor utama' => 'MAIN', 'cheras' => 'CHR', 'ipoh' => 'IPH', 'kok lanas' => 'KLN', 'kota bharu' => 'KB', 'kuala krai' => 'KK', 'kubang kerian' => 'KBK',
        'pasir mas' => 'PM', 'pasir puteh' => 'PP', 'pengkalan chepa' => 'PC', 'tanah merah' => 'TM'];
    public static function branchCode(string $name): string
    {
        $key = strtolower(trim(preg_replace('/\s+/', ' ', $name) ?? ''));
        if (isset(self::BRANCH_CODES[$key])) {
            return self::BRANCH_CODES[$key];
        }
        $words = array_values(array_filter(preg_split('/[^A-Za-z0-9]+/', $name) ?: [], static fn (string $w): bool => $w !== ''));
        if (count($words) >= 2) {
            return strtoupper(implode('', array_map(static fn (string $w): string => $w[0], array_slice($words, 0, 3))));
        }
        return strtoupper(substr($words[0] ?? 'X', 0, 3));
    }

    public const CATEGORIES = ['part' => 'Alat ganti', 'accessory' => 'Aksesori', 'phone' => 'Telefon', 'other' => 'Lain-lain'];
    public const REASONS = ['stock_in' => 'Stok masuk', 'adjust' => 'Pelarasan', 'repair' => 'Guna repair', 'return' => 'Pulang dari repair',
                            'transfer_out' => 'Pindah keluar', 'transfer_in' => 'Pindah masuk',
                            'sale' => 'Jualan Opay', 'sale_refund' => 'Refund Opay',
                            'defect' => 'Tanda rosak', 'defect_out' => 'Rosak dibuang',
                            'defect_to_main' => 'Rosak dihantar ke Stor Utama', 'defect_from_br' => 'Rosak diterima dari cawangan'];
    /** Stok yang ditempah tiket repair (belum ditolak). */
    private const RESERVED = '(SELECT COALESCE(SUM(x.qty), 0) FROM fm_v2_repair_parts x WHERE x.part_id = p.id AND x.deducted = 0)';

    /** @return array{0:string,1:?string,2:int} kategori, barcode, stok minimum */
    private function extra(array $input, array &$errors): array
    {
        $category = trim((string) ($input['category'] ?? 'part')) ?: 'part';
        if (!isset(self::CATEGORIES[$category])) {
            $errors['category'] = 'Kategori tidak sah.';
        }
        $barcode = trim((string) ($input['barcode'] ?? ''));
        if ($barcode !== '' && !preg_match('/^[A-Za-z0-9-]{4,40}$/', $barcode)) {
            $errors['barcode'] = 'Barcode tidak sah (4-40 aksara A-Z 0-9 -).';
        }
        // Stok minimum tidak lagi diisi; amaran guna peraturan tetap (LOW). Lajur min_qty kekal untuk rekod lama.
        return [$category, $barcode === '' ? null : $barcode, self::LOW];
    }

    /** Barcode sudah dipakai item lain (semua cawangan). */
    private function barcodeTaken(?string $barcode, int $exceptItemId): bool
    {
        if ($barcode === null) {
            return false;
        }
        $st = $this->db->prepare('SELECT 1 FROM fm_v2_items WHERE barcode = ? AND id <> ? LIMIT 1');
        $st->execute([$barcode, $exceptItemId]);
        return (bool) $st->fetchColumn();
    }

    /** Item induk setiap halaman senarai Stok (V2.19.7 paging: 12k+ item dari sistem lama). */
    public const PER_PAGE = 20;
    /** Pilihan "Papar N" (V2.19.12). */
    public const PER_OPTIONS = [10, 20, 25, 50, 100];

    public static function perPage(array $f): int
    {
        $n = (int) ($f['per'] ?? 0);
        return in_array($n, self::PER_OPTIONS, true) ? $n : self::PER_PAGE;
    }

    /**
     * Senarai inventori dengan stok ditempah dan tersedia, satu halaman item induk (semua baris cawangan item itu).
     * @param array{q?:string,category?:string,branch?:int,low?:bool,inactive?:bool,page?:int} $f
     * @return list<array<string,mixed>>
     */
    public function inventory(array $user, array $f = []): array
    {
        return $this->inventoryPage($user, $f)['rows'];
    }

    /**
     * @param array{q?:string,category?:string,branch?:int,low?:bool,inactive?:bool,page?:int} $f
     * @return array{rows:list<array<string,mixed>>,page:int,pages:int,total:int}
     */
    public function inventoryPage(array $user, array $f = []): array
    {
        fm_require($user, 'parts.view');
        [$where, $params] = FmRepair::readScope($user, 'p.branch_id');
        if (empty($f['inactive'])) {
            $where .= ' AND p.active = 1 AND it.active = 1';
        }
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $where .= ' AND (it.sku LIKE ? OR it.name LIKE ? OR it.barcode = ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($params, $like, $like, $q);
        }
        if (isset(self::CATEGORIES[$f['category'] ?? ''])) {
            $where .= ' AND it.category = ?';
            $params[] = $f['category'];
        }
        if (!empty($f['branch'])) {
            $where .= ' AND p.branch_id = ?';
            $params[] = (int) $f['branch'];
        }
        $avail = '(p.qty - ' . self::RESERVED . ')';
        $low = !empty($f['low']);
        if ($low) {
            $where .= " AND {$avail} > 0 AND {$avail} < " . self::LOW;
        }
        // V2.19.10: tapis satu cawangan = hanya item yang cawangan itu ada stok tersedia (bukan 12k baris kosong).
        if (!empty($f['branch']) && !$low) {
            $where .= " AND {$avail} > 0";
        }
        $base = ' FROM ' . self::FROM . " WHERE {$where}";
        $cnt = $this->db->prepare('SELECT COUNT(DISTINCT p.item_id)' . $base);
        $cnt->execute($params);
        $total = (int) $cnt->fetchColumn();
        $per = self::perPage($f);
        $pages = max(1, (int) ceil($total / $per));
        $page = min(max(1, (int) ($f['page'] ?? 1)), $pages);
        $ids = $this->db->prepare('SELECT p.item_id' . $base . ' GROUP BY p.item_id ORDER BY MIN(it.name), p.item_id LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per));
        $ids->execute($params);
        $idList = array_map('intval', $ids->fetchAll(PDO::FETCH_COLUMN));
        if (!$idList) {
            return ['rows' => [], 'page' => $page, 'pages' => $pages, 'total' => $total];
        }
        $in = implode(',', $idList);
        $st = $this->db->prepare('SELECT ' . self::COLS . ', b.name AS branch_name, ' . self::RESERVED . ' AS reserved, p.qty - ' . self::RESERVED . ' AS available
            FROM ' . self::FROM . " JOIN fm_v2_branches b ON b.id = p.branch_id WHERE p.item_id IN ({$in}) AND {$where} ORDER BY it.name, it.id, b.name");
        $st->execute($params);
        return ['rows' => $st->fetchAll(), 'page' => $page, 'pages' => $pages, 'total' => $total];
    }

    /** Ringkasan seluruh stok dalam skop (dikira dalam SQL, bukan dari satu halaman). @return array{items:int,units:int,value_sen:int,retail_sen:int,low:int,out:int,defect:int} */
    public function stats(array $user): array
    {
        fm_require($user, 'parts.view');
        [$where, $params] = FmRepair::readScope($user, 'p.branch_id');
        $st = $this->db->prepare('SELECT COUNT(DISTINCT s.item_id) AS items, COALESCE(SUM(s.qty), 0) AS units, COALESCE(SUM(s.qty * s.cost_sen), 0) AS value_sen,
                COALESCE(SUM(s.qty * s.price_sen), 0) AS retail_sen, COALESCE(SUM(s.available <= 0), 0) AS out_n,
                COALESCE(SUM(s.available > 0 AND s.available < ' . self::LOW . '), 0) AS low_n, COALESCE(SUM(s.defect_qty), 0) AS defect
            FROM (SELECT p.item_id, p.qty, p.defect_qty, it.cost_sen, it.price_sen, p.qty - ' . self::RESERVED . ' AS available
                  FROM ' . self::FROM . " WHERE p.active = 1 AND it.active = 1 AND {$where}) s");
        $st->execute($params);
        $r = $st->fetch() ?: [];
        return ['items' => (int) ($r['items'] ?? 0), 'units' => (int) ($r['units'] ?? 0), 'value_sen' => (int) ($r['value_sen'] ?? 0),
            'retail_sen' => (int) ($r['retail_sen'] ?? 0), 'low' => (int) ($r['low_n'] ?? 0), 'out' => (int) ($r['out_n'] ?? 0), 'defect' => (int) ($r['defect'] ?? 0)];
    }

    /**
     * V2.19.14: stok item ini di setiap cawangan dalam skop pengguna (halaman item).
     * @return list<array<string,mixed>>
     */
    public function branchStock(array $user, int $itemId): array
    {
        fm_require($user, 'parts.view');
        [$where, $params] = FmRepair::readScope($user, 'p.branch_id');
        $st = $this->db->prepare('SELECT p.id, p.qty, p.defect_qty, b.name AS branch_name, ' . self::RESERVED . ' AS reserved, p.qty - ' . self::RESERVED . ' AS available
            FROM fm_v2_parts p JOIN fm_v2_branches b ON b.id = p.branch_id WHERE p.item_id = ? AND b.active = 1 AND ' . $where . ' ORDER BY (b.name = \'Stor Utama\') DESC, b.name');
        $st->execute([$itemId, ...$params]);
        return $st->fetchAll();
    }

    /** @return array<string,mixed>|null Null jika tiada atau di luar skop. */
    public function find(array $user, int $id): ?array
    {
        fm_require($user, 'parts.view');
        [$where, $params] = FmRepair::readScope($user, 'p.branch_id');
        $st = $this->db->prepare('SELECT ' . self::COLS . ', b.name AS branch_name, ' . self::RESERVED . ' AS reserved, p.qty - ' . self::RESERVED . ' AS available
            FROM ' . self::FROM . " JOIN fm_v2_branches b ON b.id = p.branch_id WHERE p.id = ? AND {$where}");
        $st->execute([$id, ...$params]);
        return $st->fetch() ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function movements(int $partId, int $limit = 50): array
    {
        $st = $this->db->prepare('SELECT m.*, u.username, r.ticket_no FROM fm_v2_part_movements m JOIN fm_v2_users u ON u.id = m.created_by
            LEFT JOIN fm_v2_repairs r ON r.id = m.repair_id WHERE m.part_id = ? ORDER BY m.id DESC LIMIT ' . max(1, min($limit, 200)));
        $st->execute([$partId]);
        return $st->fetchAll();
    }

    /** Stok item (semua cawangan) yang masih ditempah tiket repair. */
    private function reservedForItem(int $itemId): int
    {
        $st = $this->db->prepare('SELECT COALESCE(SUM(x.qty), 0) FROM fm_v2_repair_parts x JOIN fm_v2_parts p ON p.id = x.part_id WHERE p.item_id = ? AND x.deducted = 0');
        $st->execute([$itemId]);
        return (int) $st->fetchColumn();
    }

    /** @return array{ok:true}|array{ok:false,errors:array<string,string>} Ubah butiran item (bukan kuantiti). */
    public function update(array $user, int $id, array $input, ?array $file = null): array
    {
        fm_require($user, 'parts.manage');
        $item = $this->find($user, $id);
        if ($item === null) {
            return ['ok' => false, 'errors' => ['name' => 'Item tidak dijumpai.']];
        }
        $errors = [];
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120) {
            $errors['name'] = 'Nama diperlukan.';
        }
        $cost = FmRepair::parseMoney((string) ($input['cost'] ?? ''));
        $price = FmRepair::parseMoney((string) ($input['price'] ?? ''));
        if ($cost === null) {
            $errors['cost'] = 'Kos tidak sah.';
        }
        if ($price === null) {
            $errors['price'] = 'Harga tidak sah.';
        }
        [$category, $barcode, $minQty] = $this->extra($input, $errors);
        // Ordinary detail edits must not clear or change the legacy scanner alias.
        if (!array_key_exists('barcode', $input)) $barcode = $item['barcode'];
        if (array_key_exists('barcode', $input) && !isset($errors['barcode']) && $this->barcodeTaken($barcode, (int) $item['item_id'])) {
            $errors['barcode'] = 'Barcode sudah digunakan item lain.';
        }
        $a = $this->attrs($input, $errors);
        $active = ($input['active'] ?? '1') === '0' ? 0 : 1;
        if ($active === 0 && $this->reservedForItem((int) $item['item_id']) > 0) {
            $errors['active'] = 'Item masih ditempah tiket repair.';
        }
        $image = $errors ? null : $this->storeImage($file, $errors);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        // Butiran item disimpan SEKALI pada item induk: semua cawangan berubah serentak. Stok minimum ikut cawangan ini.
        $this->db->prepare('UPDATE fm_v2_items SET name = ?, cost_sen = ?, price_sen = ?, category = ?, barcode = ?, active = ?, brand = ?, colour = ?, point = ?, pointshop = ?, warranty_months = ?, promo_sen = ?' . ($image !== null ? ', image = ?' : '') . ' WHERE id = ?')
            ->execute([$name, $cost, $price, $category, $barcode, $active, $a['brand'], $a['colour'], $a['point'], $a['pointshop'], $a['warranty_months'], $a['promo_sen'], ...($image !== null ? [$image] : []), (int) $item['item_id']]);
        if ($image !== null && $item['image'] !== null && $item['image'] !== $image) {
            $this->dropImage((string) $item['image']);
        }
        return ['ok' => true];
    }

    /** Stok masuk dengan pembekal / no. invois (pilihan). @return array{ok:bool,error?:string} */
    public function stockIn(array $user, int $id, int $qty, string $supplier = '', string $invoice = '', string $invoiceDate = ''): array
    {
        fm_require($user, 'parts.receive');
        $supplier = trim($supplier);
        $invoice = trim($invoice);
        $invoiceDate = trim($invoiceDate);
        if ($invoiceDate !== '') {
            $d = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $invoiceDate) ? DateTimeImmutable::createFromFormat('!Y-m-d', $invoiceDate) : false;
            if (!$d || $d->format('Y-m-d') !== $invoiceDate || $invoiceDate < '1900-01-01') {
                return ['ok' => false, 'error' => 'Tarikh invoice tidak sah.'];
            }
        }
        if (mb_strlen($supplier) > 80 || mb_strlen($invoice) > 40) {
            return ['ok' => false, 'error' => 'Pembekal atau no. invois terlalu panjang.'];
        }
        if ($qty < 1) {
            return ['ok' => false, 'error' => 'Kuantiti tidak sah.'];
        }
        $note = implode(' · ', array_filter([$supplier !== '' ? 'Pembekal: ' . $supplier : '', $invoice !== '' ? 'Inv: ' . $invoice : '', $invoiceDate !== '' ? 'Tarikh invoice: ' . $invoiceDate : '']));
        return $this->changeStock($user, $id, $qty, $note, true);
    }

    /**
     * Matriks stok owner: satu baris setiap SKU, kuantiti tersedia setiap cawangan.
     * @return array{branches:list<array<string,mixed>>,rows:list<array<string,mixed>>,page:array{page:int,pages:int,total:int}}
     */
    public function matrix(array $user, array $f = []): array
    {
        fm_require($user, 'inventory.matrix');
        $branches = $this->db->query('SELECT id, name FROM fm_v2_branches WHERE active = 1 ORDER BY ' . FmParts::BRANCH_ORDER)->fetchAll();
        $rows = [];
        $pg = $this->inventoryPage($user, $f);
        foreach ($pg['rows'] as $r) {
            $k = (string) $r['sku'];
            $rows[$k] ??= ['sku' => $k, 'name' => $r['name'], 'category' => $r['category'], 'price_sen' => (int) $r['price_sen'], 'total' => 0, 'cells' => []];
            $rows[$k]['cells'][(int) $r['branch_id']] = ['id' => (int) $r['id'], 'available' => (int) $r['available'], 'min' => (int) $r['min_qty']];
            $rows[$k]['total'] += (int) $r['available'];
        }
        return ['branches' => $branches, 'rows' => array_values($rows), 'page' => ['page' => $pg['page'], 'pages' => $pg['pages'], 'total' => $pg['total']]];
    }
}


/**
 * Enkripsi password telefon (XChaCha20-Poly1305, libsodium). Kunci 32 bait dalam config.local.json
 * (passcode_key, base64) di luar folder web. Tanpa kunci: password tidak boleh disimpan (fail closed).
 * Data terikat kepada id tiket supaya tidak boleh disalin ke tiket lain.
 */
final class FmSecret
{
    private static ?string $testKey = null;

    public static function useTestKey(?string $key): void
    {
        self::$testKey = $key;
    }

    public static function key(): ?string
    {
        if (!extension_loaded('sodium')) {
            return null; // fail closed: medan password dimatikan, halaman tetap berfungsi
        }
        if (self::$testKey !== null) {
            return self::$testKey;
        }
        try {
            $b64 = fm_private_config()['passcode_key'] ?? null;
        } catch (Throwable) {
            return null;
        }
        $key = is_string($b64) ? base64_decode($b64, true) : false;
        return is_string($key) && strlen($key) === SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES ? $key : null;
    }

    public static function seal(string $plain, int $repairId): string
    {
        return self::sealFor($plain, 'fm-repair:' . $repairId);
    }

    public static function open(string $sealed, int $repairId): ?string
    {
        return self::openFor($sealed, 'fm-repair:' . $repairId);
    }

    /** Encrypt dengan konteks (AAD) tersendiri, cth. 'fm-staff-ic:12'. */
    public static function sealFor(string $plain, string $context): string
    {
        $key = self::key() ?? throw new RuntimeException('No passcode key');
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        return $nonce . sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plain, $context, $nonce, $key);
    }

    public static function openFor(string $sealed, string $context): ?string
    {
        $key = self::key();
        $n = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        if ($key === null || strlen($sealed) <= $n) {
            return null;
        }
        $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($sealed, $n), $context, substr($sealed, 0, $n), $key);
        return $plain === false ? null : $plain;
    }
}

/** Pakej servis (biasa / Special Case). Owner sahaja boleh ubah; semua orang guna semasa terima tiket. */
final class FmPackages
{
    public const KINDS = ['normal' => 'Pakej biasa', 'special' => 'Special Case'];

    public function __construct(private PDO $db) {}

    /** @return array{ok:bool,error?:string} */
    public function save(array $user, int $id, array $input): array
    {
        fm_require($user, 'packages.manage');
        $name = trim((string) ($input['name'] ?? ''));
        $kind = (string) ($input['kind'] ?? 'normal');
        $price = FmRepair::parseMoney((string) ($input['price'] ?? ''));
        $minutes = (string) ($input['est_minutes'] ?? '');
        $active = ($input['active'] ?? '1') === '1' ? 1 : 0;
        if ($name === '' || mb_strlen($name) > 80) {
            return ['ok' => false, 'error' => 'Nama pakej diperlukan (maks 80).'];
        }
        if (!isset(self::KINDS[$kind])) {
            return ['ok' => false, 'error' => 'Jenis pakej tidak sah.'];
        }
        if ($price === null) {
            return ['ok' => false, 'error' => 'Harga tidak sah.'];
        }
        if (!ctype_digit($minutes) || (int) $minutes < 15 || (int) $minutes > 43200) {
            return ['ok' => false, 'error' => 'Anggaran masa tidak sah.'];
        }
        $st = $this->db->prepare('SELECT 1 FROM fm_v2_service_packages WHERE name = ? AND id <> ?');
        $st->execute([$name, $id]);
        if ($st->fetchColumn()) {
            return ['ok' => false, 'error' => 'Nama pakej sudah wujud.'];
        }
        if ($id > 0) {
            $st = $this->db->prepare('UPDATE fm_v2_service_packages SET kind = ?, name = ?, price_sen = ?, est_minutes = ?, active = ? WHERE id = ?');
            $st->execute([$kind, $name, $price, (int) $minutes, $active, $id]);
        } else {
            $this->db->prepare('INSERT INTO fm_v2_service_packages (kind, name, price_sen, est_minutes, active) VALUES (?, ?, ?, ?, ?)')
                ->execute([$kind, $name, $price, (int) $minutes, $active]);
        }
        return ['ok' => true];
    }
}
