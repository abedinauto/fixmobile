<?php
declare(strict_types=1);
// V2.05 Repair, stok alat ganti dan bayaran (testing). Setiap tindakan disemak kebenaran
// di halaman DAN di sini. Owner: semua cawangan. Admin/staff: cawangan sendiri sahaja.
require_once __DIR__ . '/auth.php';

const FM_PERMISSIONS = [
    'owner' => ['*'],
    'admin' => ['repair.view', 'repair.create', 'repair.update', 'repair.cancel', 'repair.parts', 'repair.charge',
                'payment.create', 'payment.refund', 'parts.view', 'parts.manage'],
    'staff' => ['repair.view', 'repair.create', 'repair.update', 'repair.parts', 'repair.charge', 'payment.create', 'parts.view'],
];
final class FmForbidden extends RuntimeException {}
function fm_can(array $user, string $permission): bool {
    if ((int)($user['active'] ?? 0) !== 1) return false;
    $perms = FM_PERMISSIONS[(string)($user['role'] ?? '')] ?? [];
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
        'collected' => 'Sudah diambil',
        'cancelled' => 'Dibatalkan',
    ];

    /** Peralihan status yang dibenarkan. collected dan cancelled adalah muktamad. */
    private const TRANSITIONS = [
        'received' => ['diagnosing', 'cancelled'],
        'diagnosing' => ['waiting_parts', 'repairing', 'cancelled'],
        'waiting_parts' => ['repairing', 'cancelled'],
        'repairing' => ['ready', 'waiting_parts', 'cancelled'],
        'ready' => ['collected', 'repairing'],
        'collected' => [],
        'cancelled' => [],
    ];

    public const FINAL = ['collected', 'cancelled'];
    public const METHODS = ['cash' => 'Tunai', 'card' => 'Kad', 'transfer' => 'Pindahan bank', 'ewallet' => 'E-wallet'];

    public function __construct(private PDO $db) {}

    /** @param array<string,mixed> $user */
    /** Owner nampak dan pilih semua cawangan; admin/staff hanya cawangan sendiri. */
    public static function isAdmin(array $user): bool
    {
        return ($user['role'] ?? '') === 'owner';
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
        $issue = $s('issue');
        if ($issue === '' || mb_strlen($issue) > 2000) {
            $errors['issue'] = 'Masalah diperlukan (maks 2000 aksara).';
        }
        $estimate = self::parseMoney($s('estimate'));
        $deposit = self::parseMoney($s('deposit'));
        if ($estimate === null) {
            $errors['estimate'] = 'Anggaran tidak sah.';
        }
        if ($deposit === null) {
            $errors['deposit'] = 'Deposit tidak sah.';
        } elseif ($estimate !== null && $estimate > 0 && $deposit > $estimate) {
            $errors['deposit'] = 'Deposit melebihi anggaran.';
        }
        $depositMethod = $s('deposit_method') ?: 'cash';
        if ($deposit > 0 && !isset(self::METHODS[$depositMethod])) {
            $errors['deposit'] = 'Kaedah bayaran tidak sah.';
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }

        $this->db->beginTransaction();
        try {
            $this->db->prepare('INSERT INTO fm_v2_repairs (branch_id, customer_name, customer_phone, device_brand, device_model, serial_imei, issue, estimate_sen, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$branchId, $name, $phone, $brand, $model, $serial === '' ? null : $serial, $issue, $estimate, 'received', $user['id']]);
            $id = (int) $this->db->lastInsertId();
            $this->db->prepare('UPDATE fm_v2_repairs SET ticket_no = ? WHERE id = ?')
                ->execute([sprintf('R%s-%06d', date('y'), $id), $id]);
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
        [$where, $params] = $this->scope($user);
        if ($status !== null && isset(self::STATUSES[$status])) {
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
        $st = $this->db->prepare("SELECT r.*, b.name AS branch_name FROM fm_v2_repairs r JOIN fm_v2_branches b ON b.id = r.branch_id WHERE {$where} ORDER BY r.id DESC LIMIT {$limit}");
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
        $st = $this->db->prepare("SELECT r.*, b.name AS branch_name FROM fm_v2_repairs r JOIN fm_v2_branches b ON b.id = r.branch_id WHERE r.id = ? AND {$where}");
        $st->execute([$id, ...$params]);
        return $st->fetch() ?: null;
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
    public function changeStatus(array $user, int $id, string $to, string $note = ''): array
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
            $repair = $this->find($user, $id);
            if ($repair === null) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Tiket tidak dijumpai.'];
            }
            $from = (string) $repair['status'];
            if (!in_array($to, self::nextStatuses($from), true)) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Perubahan status tidak dibenarkan.'];
            }
            if ($to === 'cancelled' && $note === '') {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Sebab pembatalan diperlukan.'];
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
            $this->logStatus($id, $from, $to, $note === '' ? null : $note, (int) $user['id']);
            if ($to === 'cancelled') {
                // Pulangkan semua alat ganti ke stok.
                foreach ($this->parts($id) as $rp) {
                    $this->returnPart($rp, (int) $user['id']);
                }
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
        $st = $this->db->prepare('SELECT labour_sen FROM fm_v2_repairs WHERE id = ?');
        $st->execute([$repairId]);
        $labour = (int) $st->fetchColumn();
        $st = $this->db->prepare("SELECT COALESCE(SUM(CASE WHEN type = 'refund' THEN -amount_sen ELSE amount_sen END), 0) FROM fm_v2_repair_payments WHERE repair_id = ?");
        $st->execute([$repairId]);
        $paid = (int) $st->fetchColumn();
        $total = $parts + $labour;
        return ['parts_sen' => $parts, 'labour_sen' => $labour, 'total_sen' => $total, 'paid_sen' => $paid, 'balance_sen' => $total - $paid];
    }

    /** @return list<array<string,mixed>> */
    public function parts(int $repairId): array
    {
        $st = $this->db->prepare('SELECT rp.*, p.sku, p.name FROM fm_v2_repair_parts rp JOIN fm_v2_parts p ON p.id = rp.part_id WHERE rp.repair_id = ? ORDER BY rp.id');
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
        $st = $this->db->prepare('SELECT id, sku, name, price_sen, qty FROM fm_v2_parts WHERE branch_id = ? AND active = 1 AND qty > 0 ORDER BY name');
        $st->execute([(int) $repair['branch_id']]);
        return $st->fetchAll();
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
            $repair = $this->find($user, $id);
            if ($repair === null || in_array($repair['status'], self::FINAL, true)) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => $repair === null ? 'Tiket tidak dijumpai.' : 'Tiket sudah ditutup.'];
            }
            // Alat ganti mesti dari cawangan yang sama dengan tiket.
            $st = $this->db->prepare('SELECT id, price_sen FROM fm_v2_parts WHERE id = ? AND branch_id = ? AND active = 1');
            $st->execute([$partId, (int) $repair['branch_id']]);
            $part = $st->fetch();
            if (!$part) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Alat ganti tidak dijumpai.'];
            }
            // Tolak stok secara atomik; gagal jika stok tidak cukup.
            $st = $this->db->prepare('UPDATE fm_v2_parts SET qty = qty - ? WHERE id = ? AND qty >= ?');
            $st->execute([$qty, $partId, $qty]);
            if ($st->rowCount() !== 1) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Stok tidak mencukupi.'];
            }
            $this->db->prepare('INSERT INTO fm_v2_repair_parts (repair_id, part_id, qty, unit_price_sen, added_by) VALUES (?, ?, ?, ?, ?)')
                ->execute([$id, $partId, $qty, (int) $part['price_sen'], $user['id']]);
            $this->logMovement($partId, -$qty, 'repair', $id, null, (int) $user['id']);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true];
    }

    /** @return array{ok:bool,error?:string} */
    public function removePart(array $user, int $id, int $repairPartId): array
    {
        fm_require($user, 'repair.parts');
        $this->db->beginTransaction();
        try {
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
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true];
    }

    /** @return array{ok:bool,error?:string} */
    public function addPayment(array $user, int $id, string $type, string $method, string $amount, string $reference = '', string $note = ''): array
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
        return ['ok' => true];
    }

    /** @param array<string,mixed> $rp */
    private function returnPart(array $rp, int $userId): void
    {
        $this->db->prepare('UPDATE fm_v2_parts SET qty = qty + ? WHERE id = ?')->execute([(int) $rp['qty'], (int) $rp['part_id']]);
        $this->db->prepare('DELETE FROM fm_v2_repair_parts WHERE id = ?')->execute([(int) $rp['id']]);
        $this->logMovement((int) $rp['part_id'], (int) $rp['qty'], 'return', (int) $rp['repair_id'], null, $userId);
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
            return $this->db->query('SELECT id, name FROM fm_v2_branches WHERE active = 1 ORDER BY name')->fetchAll();
        }
        $st = $this->db->prepare('SELECT id, name FROM fm_v2_branches WHERE id = ? AND active = 1');
        $st->execute([(int) ($user['branch_id'] ?? 0)]);
        return $st->fetchAll();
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
    public function __construct(private PDO $db) {}

    /** @return list<array<string,mixed>> */
    public function list(array $user, string $search = ''): array
    {
        fm_require($user, 'parts.view');
        [$where, $params] = FmRepair::scope($user, 'p.branch_id');
        $search = trim($search);
        if ($search !== '') {
            $where .= ' AND (p.sku LIKE ? OR p.name LIKE ?)';
            $like = '%' . addcslashes($search, '%_\\') . '%';
            array_push($params, $like, $like);
        }
        $st = $this->db->prepare("SELECT p.*, b.name AS branch_name FROM fm_v2_parts p JOIN fm_v2_branches b ON b.id = p.branch_id WHERE p.active = 1 AND {$where} ORDER BY p.name LIMIT 500");
        $st->execute($params);
        return $st->fetchAll();
    }

    /**
     * @param array<string,mixed> $input
     * @return array{ok:true,id:int}|array{ok:false,errors:array<string,string>}
     */
    public function create(array $user, array $input): array
    {
        fm_require($user, 'parts.manage');
        $s = static fn (string $k): string => trim((string) ($input[$k] ?? ''));
        $errors = [];
        $branchId = FmRepair::isAdmin($user) ? (int) $s('branch_id') : (int) ($user['branch_id'] ?? 0);
        $st = $this->db->prepare('SELECT 1 FROM fm_v2_branches WHERE id = ? AND active = 1');
        $st->execute([$branchId]);
        if (!$st->fetchColumn()) {
            $errors['branch_id'] = 'Cawangan tidak sah.';
        }
        $sku = strtoupper($s('sku'));
        if (!preg_match('/^[A-Z0-9._-]{2,40}$/', $sku)) {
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
        $qty = $s('qty') === '' ? 0 : (ctype_digit($s('qty')) ? (int) $s('qty') : -1);
        if ($qty < 0 || $qty > 100000) {
            $errors['qty'] = 'Kuantiti tidak sah.';
        }
        if (!$errors) {
            $st = $this->db->prepare('SELECT 1 FROM fm_v2_parts WHERE branch_id = ? AND sku = ?');
            $st->execute([$branchId, $sku]);
            if ($st->fetchColumn()) {
                $errors['sku'] = 'SKU sudah wujud di cawangan ini.';
            }
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        $this->db->beginTransaction();
        try {
            $this->db->prepare('INSERT INTO fm_v2_parts (branch_id, sku, name, cost_sen, price_sen, qty) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$branchId, $sku, $name, $cost, $price, $qty]);
            $id = (int) $this->db->lastInsertId();
            if ($qty > 0) {
                $this->log($id, $qty, 'stock_in', 'Stok awal', (int) $user['id']);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true, 'id' => $id];
    }

    /** Tambah stok (positif) atau pelarasan (negatif, perlu sebab). @return array{ok:bool,error?:string} */
    public function adjust(array $user, int $id, int $change, string $note): array
    {
        fm_require($user, 'parts.manage');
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
        [$where, $params] = FmRepair::scope($user, 'branch_id');
        $this->db->beginTransaction();
        try {
            $st = $this->db->prepare("UPDATE fm_v2_parts SET qty = qty + ? WHERE id = ? AND qty + ? >= 0 AND {$where}");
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

    private function log(int $partId, int $change, string $reason, ?string $note, int $userId): void
    {
        $this->db->prepare('INSERT INTO fm_v2_part_movements (part_id, qty_change, reason, note, created_by) VALUES (?, ?, ?, ?, ?)')
            ->execute([$partId, $change, $reason, $note, $userId]);
    }
}
