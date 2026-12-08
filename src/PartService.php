<?php
declare(strict_types=1);

namespace FixMobile;

use PDO;

/** Stok alat ganti ikut cawangan. Setiap perubahan stok direkod dalam part_movements. */
final class PartService
{
    public function __construct(private PDO $db) {}

    /** @return list<array<string,mixed>> */
    public function list(array $user, string $search = ''): array
    {
        Permissions::require($user, 'parts.view');
        [$where, $params] = RepairService::scope($user, 'p.branch_id');
        $search = trim($search);
        if ($search !== '') {
            $where .= ' AND (p.sku LIKE ? OR p.name LIKE ?)';
            $like = '%' . addcslashes($search, '%_\\') . '%';
            array_push($params, $like, $like);
        }
        $st = $this->db->prepare("SELECT p.*, b.name AS branch_name FROM parts p JOIN branches b ON b.id = p.branch_id WHERE p.is_active = 1 AND {$where} ORDER BY p.name LIMIT 500");
        $st->execute($params);
        return $st->fetchAll();
    }

    /**
     * @param array<string,mixed> $input
     * @return array{ok:true,id:int}|array{ok:false,errors:array<string,string>}
     */
    public function create(array $user, array $input): array
    {
        Permissions::require($user, 'parts.manage');
        $s = static fn (string $k): string => trim((string) ($input[$k] ?? ''));
        $errors = [];
        $branchId = RepairService::isAdmin($user) ? (int) $s('branch_id') : (int) ($user['branch_id'] ?? 0);
        $st = $this->db->prepare('SELECT 1 FROM branches WHERE id = ? AND is_active = 1');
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
        $cost = RepairService::parseMoney($s('cost'));
        $price = RepairService::parseMoney($s('price'));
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
            $st = $this->db->prepare('SELECT 1 FROM parts WHERE branch_id = ? AND sku = ?');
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
            $this->db->prepare('INSERT INTO parts (branch_id, sku, name, cost_sen, price_sen, qty) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$branchId, $sku, $name, $cost, $price, $qty]);
            $id = (int) $this->db->lastInsertId();
            if ($qty > 0) {
                $this->log($id, $qty, 'stock_in', 'Stok awal', (int) $user['id']);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true, 'id' => $id];
    }

    /** Tambah stok (positif) atau pelarasan (negatif, perlu sebab). @return array{ok:bool,error?:string} */
    public function adjust(array $user, int $id, int $change, string $note): array
    {
        Permissions::require($user, 'parts.manage');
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
        [$where, $params] = RepairService::scope($user, 'branch_id');
        $this->db->beginTransaction();
        try {
            $st = $this->db->prepare("UPDATE parts SET qty = qty + ? WHERE id = ? AND qty + ? >= 0 AND {$where}");
            $st->execute([$change, $id, $change, ...$params]);
            if ($st->rowCount() !== 1) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Alat ganti tidak dijumpai atau stok tidak cukup.'];
            }
            $this->log($id, $change, $change > 0 ? 'stock_in' : 'adjust', $note ?: null, (int) $user['id']);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true];
    }

    private function log(int $partId, int $change, string $reason, ?string $note, int $userId): void
    {
        $this->db->prepare('INSERT INTO part_movements (part_id, qty_change, reason, note, created_by) VALUES (?, ?, ?, ?, ?)')
            ->execute([$partId, $change, $reason, $note, $userId]);
    }
}
