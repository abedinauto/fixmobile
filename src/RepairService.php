<?php
declare(strict_types=1);

namespace FixMobile;

use PDO;

/**
 * Logik tiket repair. Semua akses diskop mengikut cawangan pengguna:
 * admin nampak semua cawangan; pengguna lain hanya cawangan sendiri.
 */
final class RepairService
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

    public function __construct(private PDO $db) {}

    /** @param array<string,mixed> $user */
    public static function isAdmin(array $user): bool
    {
        return ($user['role'] ?? '') === 'admin';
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
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }

        $this->db->beginTransaction();
        try {
            $this->db->prepare('INSERT INTO repairs (branch_id, customer_name, customer_phone, device_brand, device_model, serial_imei, issue, estimate_sen, deposit_sen, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$branchId, $name, $phone, $brand, $model, $serial === '' ? null : $serial, $issue, $estimate, $deposit, 'received', $user['id']]);
            $id = (int) $this->db->lastInsertId();
            $this->db->prepare('UPDATE repairs SET ticket_no = ? WHERE id = ?')
                ->execute([sprintf('R%s-%06d', date('y'), $id), $id]);
            $this->logStatus($id, null, 'received', null, (int) $user['id']);
            $this->db->commit();
        } catch (\Throwable $e) {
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
        $st = $this->db->prepare("SELECT r.*, b.name AS branch_name FROM repairs r JOIN branches b ON b.id = r.branch_id WHERE {$where} ORDER BY r.id DESC LIMIT {$limit}");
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
        [$where, $params] = $this->scope($user);
        $st = $this->db->prepare("SELECT r.*, b.name AS branch_name FROM repairs r JOIN branches b ON b.id = r.branch_id WHERE r.id = ? AND {$where}");
        $st->execute([$id, ...$params]);
        return $st->fetch() ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function history(int $repairId): array
    {
        $st = $this->db->prepare('SELECT h.*, u.username FROM repair_status_history h JOIN users u ON u.id = h.changed_by WHERE h.repair_id = ? ORDER BY h.id');
        $st->execute([$repairId]);
        return $st->fetchAll();
    }

    /**
     * @param array<string,mixed> $user
     * @return array{ok:bool,error?:string}
     */
    public function changeStatus(array $user, int $id, string $to, string $note = ''): array
    {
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
            // Kemas kini bersyarat: gagal jika status diubah serentak oleh orang lain.
            $st = $this->db->prepare('UPDATE repairs SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = ?');
            $st->execute([$to, $id, $from]);
            if ($st->rowCount() !== 1) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Tiket telah dikemas kini oleh orang lain. Muat semula.'];
            }
            $this->logStatus($id, $from, $to, $note === '' ? null : $note, (int) $user['id']);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true];
    }

    /** @return list<array{id:int,name:string}> */
    public function branches(array $user): array
    {
        if (self::isAdmin($user)) {
            return $this->db->query('SELECT id, name FROM branches WHERE is_active = 1 ORDER BY name')->fetchAll();
        }
        $st = $this->db->prepare('SELECT id, name FROM branches WHERE id = ? AND is_active = 1');
        $st->execute([(int) ($user['branch_id'] ?? 0)]);
        return $st->fetchAll();
    }

    /** @return array{0:string,1:list<int>} */
    private function scope(array $user): array
    {
        if (self::isAdmin($user)) {
            return ['1 = 1', []];
        }
        $branch = (int) ($user['branch_id'] ?? 0);
        // Pengguna tanpa cawangan tidak nampak apa-apa (fail closed).
        return $branch > 0 ? ['r.branch_id = ?', [$branch]] : ['1 = 0', []];
    }

    private function branchExists(int $id): bool
    {
        $st = $this->db->prepare('SELECT 1 FROM branches WHERE id = ? AND is_active = 1');
        $st->execute([$id]);
        return (bool) $st->fetchColumn();
    }

    private function logStatus(int $repairId, ?string $from, string $to, ?string $note, int $userId): void
    {
        $this->db->prepare('INSERT INTO repair_status_history (repair_id, from_status, to_status, note, changed_by) VALUES (?, ?, ?, ?, ?)')
            ->execute([$repairId, $from, $to, $note, $userId]);
    }
}
