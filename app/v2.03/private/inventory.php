<?php
declare(strict_types=1);
// V2.08 Inventori: pindah stok antara cawangan (minta -> hantar -> sahkan terima). Testing sahaja.
require_once __DIR__ . '/repair.php';

final class FmTransfers
{
    public const STATUSES = ['requested' => 'Diminta', 'shipped' => 'Dalam perjalanan', 'received' => 'Diterima',
                             'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan'];

    public function __construct(private PDO $db) {}

    private static function branchOf(array $user): int
    {
        return (int) ($user['branch_id'] ?? 0);
    }

    /** Owner semua; lain-lain hanya pindahan yang melibatkan cawangan sendiri. @return array{0:string,1:list<int>} */
    private static function scope(array $user): array
    {
        if (FmRepair::isAdmin($user)) {
            return ['1 = 1', []];
        }
        $b = self::branchOf($user);
        return $b > 0 ? ['(t.from_branch = ? OR t.to_branch = ?)', [$b, $b]] : ['1 = 0', []];
    }

    /** @return list<array<string,mixed>> */
    public function list(array $user, ?string $status = null): array
    {
        fm_require($user, 'parts.view');
        [$where, $params] = self::scope($user);
        if ($status !== null && isset(self::STATUSES[$status])) {
            $where .= ' AND t.status = ?';
            $params[] = $status;
        }
        $st = $this->db->prepare("SELECT t.*, fb.name AS from_name, tb.name AS to_name, u.username AS requested_name,
                (SELECT COUNT(*) FROM fm_v2_transfer_items i WHERE i.transfer_id = t.id) AS line_count,
                (SELECT COALESCE(SUM(i.qty_requested), 0) FROM fm_v2_transfer_items i WHERE i.transfer_id = t.id) AS units,
                (SELECT COUNT(*) FROM fm_v2_transfer_items i WHERE i.transfer_id = t.id AND i.qty_received IS NOT NULL AND i.qty_received <> i.qty_shipped) AS diff_lines
            FROM fm_v2_transfers t JOIN fm_v2_branches fb ON fb.id = t.from_branch JOIN fm_v2_branches tb ON tb.id = t.to_branch
            JOIN fm_v2_users u ON u.id = t.requested_by WHERE {$where} ORDER BY t.id DESC LIMIT 300");
        $st->execute($params);
        return $st->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function find(array $user, int $id): ?array
    {
        fm_require($user, 'parts.view');
        [$where, $params] = self::scope($user);
        $st = $this->db->prepare("SELECT t.*, fb.name AS from_name, tb.name AS to_name, ru.username AS requested_name, su.username AS shipped_name, cu.username AS received_name
            FROM fm_v2_transfers t JOIN fm_v2_branches fb ON fb.id = t.from_branch JOIN fm_v2_branches tb ON tb.id = t.to_branch
            JOIN fm_v2_users ru ON ru.id = t.requested_by LEFT JOIN fm_v2_users su ON su.id = t.shipped_by LEFT JOIN fm_v2_users cu ON cu.id = t.received_by
            WHERE t.id = ? AND {$where}");
        $st->execute([$id, ...$params]);
        return $st->fetch() ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function items(int $transferId): array
    {
        $st = $this->db->prepare('SELECT i.*, p.sku, p.name, p.qty - (SELECT COALESCE(SUM(x.qty), 0) FROM fm_v2_repair_parts x WHERE x.part_id = p.id AND x.deducted = 0) AS available
            FROM fm_v2_transfer_items i JOIN fm_v2_parts p ON p.id = i.part_id WHERE i.transfer_id = ? ORDER BY i.id');
        $st->execute([$transferId]);
        return $st->fetchAll();
    }

    /** Item aktif cawangan pengirim untuk borang permintaan. @return list<array<string,mixed>> */
    public function sourceItems(array $user, int $fromBranch): array
    {
        fm_require($user, 'transfer.request');
        $st = $this->db->prepare('SELECT p.id, p.sku, p.name, p.qty - (SELECT COALESCE(SUM(x.qty), 0) FROM fm_v2_repair_parts x WHERE x.part_id = p.id AND x.deducted = 0) AS available
            FROM fm_v2_parts p WHERE p.branch_id = ? AND p.active = 1 ORDER BY p.name');
        $st->execute([$fromBranch]);
        return $st->fetchAll();
    }

    /**
     * Minta stok. Staff/admin minta untuk cawangan sendiri; owner pilih kedua-dua cawangan.
     * @param array<int,int> $lines part_id => kuantiti
     * @return array{ok:true,id:int}|array{ok:false,error:string}
     */
    public function request(array $user, int $fromBranch, int $toBranch, array $lines, string $note = ''): array
    {
        fm_require($user, 'transfer.request');
        if (!FmRepair::isAdmin($user)) {
            $toBranch = self::branchOf($user);
        }
        $note = trim($note);
        if ($fromBranch <= 0 || $toBranch <= 0 || $fromBranch === $toBranch || !$this->branchActive($fromBranch) || !$this->branchActive($toBranch)) {
            return ['ok' => false, 'error' => 'Cawangan tidak sah.'];
        }
        if (mb_strlen($note) > 255) {
            return ['ok' => false, 'error' => 'Nota terlalu panjang.'];
        }
        $lines = array_filter($lines, static fn (int $q): bool => $q > 0);
        if (!$lines || count($lines) > 50) {
            return ['ok' => false, 'error' => 'Pilih sekurang-kurangnya satu item dengan kuantiti.'];
        }
        foreach ($lines as $partId => $q) {
            $st = $this->db->prepare('SELECT 1 FROM fm_v2_parts WHERE id = ? AND branch_id = ? AND active = 1');
            $st->execute([$partId, $fromBranch]);
            if (!$st->fetchColumn() || $q > 100000) {
                return ['ok' => false, 'error' => 'Item atau kuantiti tidak sah.'];
            }
        }
        $this->db->beginTransaction();
        try {
            $this->db->prepare('INSERT INTO fm_v2_transfers (from_branch, to_branch, note, requested_by) VALUES (?, ?, ?, ?)')
                ->execute([$fromBranch, $toBranch, $note === '' ? null : $note, $user['id']]);
            $id = (int) $this->db->lastInsertId();
            $this->db->prepare('UPDATE fm_v2_transfers SET transfer_no = ? WHERE id = ?')->execute([sprintf('PS%s-%05d', date('y'), $id), $id]);
            $ins = $this->db->prepare('INSERT INTO fm_v2_transfer_items (transfer_id, part_id, qty_requested) VALUES (?, ?, ?)');
            foreach ($lines as $partId => $q) {
                $ins->execute([$id, $partId, $q]);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true, 'id' => $id];
    }

    /**
     * Cawangan pengirim hantar: kuantiti dihantar boleh kurang dari diminta (0 = tiada). Stok keluar sekarang.
     * @param array<int,int> $shipped transfer_item_id => kuantiti
     * @return array{ok:bool,error?:string}
     */
    public function ship(array $user, int $id, array $shipped): array
    {
        fm_require($user, 'transfer.ship');
        $this->db->beginTransaction();
        try {
            $t = $this->lockFor($user, $id, 'requested', 'from_branch');
            if (is_string($t)) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => $t];
            }
            $total = 0;
            foreach ($this->items($id) as $it) {
                $q = max(0, (int) ($shipped[(int) $it['id']] ?? $it['qty_requested']));
                if ($q > (int) $it['qty_requested']) {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'Kuantiti dihantar melebihi permintaan (' . $it['name'] . ').'];
                }
                if ($q > 0) {
                    $st = $this->db->prepare('UPDATE fm_v2_parts p SET p.qty = p.qty - ? WHERE p.id = ? AND p.qty - (SELECT COALESCE(SUM(x.qty), 0) FROM fm_v2_repair_parts x WHERE x.part_id = p.id AND x.deducted = 0) >= ?');
                    $st->execute([$q, (int) $it['part_id'], $q]);
                    if ($st->rowCount() !== 1) {
                        $this->db->rollBack();
                        return ['ok' => false, 'error' => 'Stok tersedia tidak cukup untuk ' . $it['name'] . '.'];
                    }
                    $this->move((int) $it['part_id'], -$q, 'transfer_out', 'Ke ' . $t['to_name'] . ' · ' . $t['transfer_no'], (int) $user['id']);
                }
                $this->db->prepare('UPDATE fm_v2_transfer_items SET qty_shipped = ? WHERE id = ?')->execute([$q, (int) $it['id']]);
                $total += $q;
            }
            if ($total === 0) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Tiada item dihantar. Guna Tolak jika tidak dapat dihantar.'];
            }
            $this->db->prepare("UPDATE fm_v2_transfers SET status = 'shipped', shipped_by = ?, shipped_at = NOW() WHERE id = ?")->execute([$user['id'], $id]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true];
    }

    /**
     * Cawangan penerima sahkan kuantiti sebenar diterima. Stok masuk ke item SKU sama (dicipta jika tiada).
     * Beza (kurang terima) direkod dan wajib ada nota.
     * @param array<int,int> $received transfer_item_id => kuantiti
     * @return array{ok:bool,error?:string}
     */
    public function receive(array $user, int $id, array $received, string $note = ''): array
    {
        fm_require($user, 'transfer.receive');
        $note = trim($note);
        if (mb_strlen($note) > 255) {
            return ['ok' => false, 'error' => 'Nota terlalu panjang.'];
        }
        $this->db->beginTransaction();
        try {
            $t = $this->lockFor($user, $id, 'shipped', 'to_branch');
            if (is_string($t)) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => $t];
            }
            $diff = false;
            foreach ($this->items($id) as $it) {
                $sent = (int) $it['qty_shipped'];
                $q = max(0, (int) ($received[(int) $it['id']] ?? $sent));
                if ($q > $sent) {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'Kuantiti diterima melebihi dihantar (' . $it['name'] . ').'];
                }
                $diff = $diff || $q !== $sent;
                $destId = null;
                if ($q > 0) {
                    $destId = $this->destPart((int) $it['part_id'], (int) $t['to_branch']);
                    $this->db->prepare('UPDATE fm_v2_parts SET qty = qty + ?, active = 1 WHERE id = ?')->execute([$q, $destId]);
                    $this->move($destId, $q, 'transfer_in', 'Dari ' . $t['from_name'] . ' · ' . $t['transfer_no'], (int) $user['id']);
                }
                $this->db->prepare('UPDATE fm_v2_transfer_items SET qty_received = ?, dest_part_id = ? WHERE id = ?')->execute([$q, $destId, (int) $it['id']]);
            }
            if ($diff && $note === '') {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Kuantiti diterima berbeza dari dihantar. Nyatakan sebab dalam nota.'];
            }
            $this->db->prepare("UPDATE fm_v2_transfers SET status = 'received', received_by = ?, received_at = NOW(), closed_note = ? WHERE id = ?")
                ->execute([$user['id'], $note === '' ? null : $note, $id]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true];
    }

    /** Pengirim tolak, atau peminta batal, sebelum dihantar. @return array{ok:bool,error?:string} */
    public function close(array $user, int $id, string $to, string $note): array
    {
        $note = trim($note);
        if (!in_array($to, ['rejected', 'cancelled'], true)) {
            return ['ok' => false, 'error' => 'Tindakan tidak sah.'];
        }
        fm_require($user, $to === 'rejected' ? 'transfer.ship' : 'transfer.request');
        if ($note === '' || mb_strlen($note) > 255) {
            return ['ok' => false, 'error' => 'Sebab diperlukan (maks 255).'];
        }
        $this->db->beginTransaction();
        $t = $this->lockFor($user, $id, 'requested', $to === 'rejected' ? 'from_branch' : 'to_branch');
        if (is_string($t)) {
            $this->db->rollBack();
            return ['ok' => false, 'error' => $t];
        }
        $this->db->prepare('UPDATE fm_v2_transfers SET status = ?, closed_note = ? WHERE id = ?')->execute([$to, $note, $id]);
        $this->db->commit();
        return ['ok' => true];
    }

    /** Apa yang pengguna boleh buat pada pindahan ini sekarang. @return list<string> */
    public static function actions(array $user, array $t): array
    {
        $own = static fn (string $col): bool => FmRepair::isAdmin($user) || (int) $t[$col] === self::branchOf($user);
        $out = [];
        if ($t['status'] === 'requested' && fm_can($user, 'transfer.ship') && $own('from_branch')) {
            array_push($out, 'ship', 'reject');
        }
        if ($t['status'] === 'requested' && fm_can($user, 'transfer.request') && $own('to_branch')) {
            $out[] = 'cancel';
        }
        if ($t['status'] === 'shipped' && fm_can($user, 'transfer.receive') && $own('to_branch')) {
            $out[] = 'receive';
        }
        return $out;
    }

    /** Kunci baris pindahan dan semak status + cawangan pengguna. @return array<string,mixed>|string */
    private function lockFor(array $user, int $id, string $status, string $col): array|string
    {
        $st = $this->db->prepare('SELECT t.*, fb.name AS from_name, tb.name AS to_name FROM fm_v2_transfers t JOIN fm_v2_branches fb ON fb.id = t.from_branch JOIN fm_v2_branches tb ON tb.id = t.to_branch WHERE t.id = ? FOR UPDATE');
        $st->execute([$id]);
        $t = $st->fetch();
        if (!$t || (!FmRepair::isAdmin($user) && (int) $t[$col] !== self::branchOf($user))) {
            return 'Pindahan tidak dijumpai.';
        }
        if ($t['status'] !== $status) {
            return 'Status pindahan telah berubah. Muat semula.';
        }
        return $t;
    }

    /** Item SKU sama di cawangan tujuan; cipta (qty 0) jika tiada. */
    private function destPart(int $srcPartId, int $toBranch): int
    {
        $st = $this->db->prepare('SELECT * FROM fm_v2_parts WHERE id = ?');
        $st->execute([$srcPartId]);
        $src = $st->fetch();
        $st = $this->db->prepare('SELECT id FROM fm_v2_parts WHERE branch_id = ? AND sku = ? FOR UPDATE');
        $st->execute([$toBranch, $src['sku']]);
        $id = $st->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }
        $barcode = $src['barcode'];
        if ($barcode !== null) {
            $st = $this->db->prepare('SELECT 1 FROM fm_v2_parts WHERE branch_id = ? AND barcode = ?');
            $st->execute([$toBranch, $barcode]);
            if ($st->fetchColumn()) {
                $barcode = null;
            }
        }
        $this->db->prepare('INSERT INTO fm_v2_parts (branch_id, sku, name, cost_sen, price_sen, qty, category, barcode, min_qty) VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?)')
            ->execute([$toBranch, $src['sku'], $src['name'], $src['cost_sen'], $src['price_sen'], $src['category'], $barcode, $src['min_qty']]);
        return (int) $this->db->lastInsertId();
    }

    private function move(int $partId, int $change, string $reason, string $note, int $userId): void
    {
        $this->db->prepare('INSERT INTO fm_v2_part_movements (part_id, qty_change, reason, note, created_by) VALUES (?, ?, ?, ?, ?)')
            ->execute([$partId, $change, $reason, $note, $userId]);
    }

    private function branchActive(int $id): bool
    {
        $st = $this->db->prepare('SELECT 1 FROM fm_v2_branches WHERE id = ? AND active = 1');
        $st->execute([$id]);
        return (bool) $st->fetchColumn();
    }

    /** @return list<array{id:int,name:string}> */
    public function allBranches(): array
    {
        return $this->db->query('SELECT id, name FROM fm_v2_branches WHERE active = 1 ORDER BY name')->fetchAll();
    }
}

/**
 * V2.09 Kiraan stok. Admin/staf cawangan mula dan kira secara "buta" (stok sistem disembunyikan),
 * hantar, kemudian owner semak beza dan lulus (stok dilaras) atau kembalikan untuk kira semula.
 */
final class FmStockCounts
{
    public const STATUSES = ['open' => 'Sedang dikira', 'submitted' => 'Tunggu kelulusan', 'approved' => 'Diluluskan', 'cancelled' => 'Dibatalkan'];

    public function __construct(private PDO $db) {}

    /** @return array{0:string,1:list<int>} */
    private static function scope(array $user): array
    {
        if (FmRepair::isAdmin($user)) {
            return ['1 = 1', []];
        }
        $b = (int) ($user['branch_id'] ?? 0);
        return $b > 0 ? ['c.branch_id = ?', [$b]] : ['1 = 0', []];
    }

    /** @return list<array<string,mixed>> */
    public function list(array $user, ?string $status = null): array
    {
        fm_require($user, 'parts.view');
        [$where, $params] = self::scope($user);
        if ($status !== null && isset(self::STATUSES[$status])) {
            $where .= ' AND c.status = ?';
            $params[] = $status;
        }
        $st = $this->db->prepare("SELECT c.*, b.name AS branch_name, u.username AS created_name,
                (SELECT COUNT(*) FROM fm_v2_stock_count_items i WHERE i.count_id = c.id) AS line_count,
                (SELECT COUNT(*) FROM fm_v2_stock_count_items i WHERE i.count_id = c.id AND i.counted_qty IS NOT NULL) AS counted_lines,
                (SELECT COUNT(*) FROM fm_v2_stock_count_items i WHERE i.count_id = c.id AND i.counted_qty IS NOT NULL AND i.counted_qty <> i.system_qty) AS diff_lines
            FROM fm_v2_stock_counts c JOIN fm_v2_branches b ON b.id = c.branch_id JOIN fm_v2_users u ON u.id = c.created_by
            WHERE {$where} ORDER BY c.id DESC LIMIT 300");
        $st->execute($params);
        return $st->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function find(array $user, int $id): ?array
    {
        fm_require($user, 'parts.view');
        [$where, $params] = self::scope($user);
        $st = $this->db->prepare("SELECT c.*, b.name AS branch_name, cu.username AS created_name, su.username AS submitted_name, au.username AS approved_name
            FROM fm_v2_stock_counts c JOIN fm_v2_branches b ON b.id = c.branch_id JOIN fm_v2_users cu ON cu.id = c.created_by
            LEFT JOIN fm_v2_users su ON su.id = c.submitted_by LEFT JOIN fm_v2_users au ON au.id = c.approved_by
            WHERE c.id = ? AND {$where}");
        $st->execute([$id, ...$params]);
        return $st->fetch() ?: null;
    }

    /** Baris kiraan dengan stok semasa (untuk owner nampak pergerakan sejak kiraan dimulakan). @return list<array<string,mixed>> */
    public function items(int $countId, string $q = ''): array
    {
        $sql = 'SELECT i.*, p.sku, p.name, p.barcode, p.category, p.cost_sen, p.qty AS current_qty, u.username AS counted_name
            FROM fm_v2_stock_count_items i JOIN fm_v2_parts p ON p.id = i.part_id LEFT JOIN fm_v2_users u ON u.id = i.counted_by WHERE i.count_id = ?';
        $params = [$countId];
        if ($q !== '') {
            $sql .= ' AND (p.name LIKE ? OR p.sku LIKE ? OR p.barcode = ?)';
            $like = '%' . addcslashes($q, '\\%_') . '%';
            array_push($params, $like, $like, $q);
        }
        $st = $this->db->prepare($sql . ' ORDER BY p.name, p.id');
        $st->execute($params);
        return $st->fetchAll();
    }

    /** Mula kiraan: ambil gambaran stok sistem semua item aktif cawangan (atau satu kategori). @return array{ok:true,id:int}|array{ok:false,error:string} */
    public function start(array $user, int $branchId, string $category = '', string $note = ''): array
    {
        fm_require($user, 'count.do');
        if (!FmRepair::isAdmin($user)) {
            $branchId = (int) ($user['branch_id'] ?? 0);
        }
        $note = trim($note);
        $category = trim($category);
        if ($category !== '' && !isset(FmParts::CATEGORIES[$category])) {
            return ['ok' => false, 'error' => 'Kategori tidak sah.'];
        }
        if (mb_strlen($note) > 255) {
            return ['ok' => false, 'error' => 'Nota terlalu panjang.'];
        }
        $this->db->beginTransaction();
        try {
            $st = $this->db->prepare('SELECT id FROM fm_v2_branches WHERE id = ? AND active = 1 FOR UPDATE');
            $st->execute([$branchId]);
            if (!$st->fetchColumn()) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Cawangan tidak sah.'];
            }
            $st = $this->db->prepare("SELECT count_no FROM fm_v2_stock_counts WHERE branch_id = ? AND status IN ('open', 'submitted') LIMIT 1");
            $st->execute([$branchId]);
            if (($open = $st->fetchColumn()) !== false) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Cawangan ini masih ada kiraan aktif (' . $open . '). Selesaikan dulu.'];
            }
            $sql = 'SELECT id, qty FROM fm_v2_parts WHERE branch_id = ? AND active = 1';
            $params = [$branchId];
            if ($category !== '') {
                $sql .= ' AND category = ?';
                $params[] = $category;
            }
            $st = $this->db->prepare($sql . ' FOR UPDATE');
            $st->execute($params);
            $parts = $st->fetchAll();
            if (!$parts) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Tiada item aktif untuk dikira.'];
            }
            $this->db->prepare('INSERT INTO fm_v2_stock_counts (branch_id, category, note, created_by) VALUES (?, ?, ?, ?)')
                ->execute([$branchId, $category === '' ? null : $category, $note === '' ? null : $note, $user['id']]);
            $id = (int) $this->db->lastInsertId();
            $this->db->prepare('UPDATE fm_v2_stock_counts SET count_no = ? WHERE id = ?')->execute([sprintf('SK%s-%05d', date('y'), $id), $id]);
            $ins = $this->db->prepare('INSERT INTO fm_v2_stock_count_items (count_id, part_id, system_qty) VALUES (?, ?, ?)');
            foreach ($parts as $p) {
                $ins->execute([$id, $p['id'], $p['qty']]);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true, 'id' => $id];
    }

    /**
     * Simpan kuantiti dikira (boleh separuh dan berkali-kali semasa status open).
     * @param array<int,int|null> $counted item_id => kuantiti (null = kosongkan)
     * @return array{ok:bool,error?:string,saved?:int}
     */
    public function save(array $user, int $id, array $counted): array
    {
        fm_require($user, 'count.do');
        $this->db->beginTransaction();
        $c = $this->lockFor($user, $id, 'open');
        if (is_string($c)) {
            $this->db->rollBack();
            return ['ok' => false, 'error' => $c];
        }
        $upd = $this->db->prepare('UPDATE fm_v2_stock_count_items SET counted_qty = ?, counted_by = ? WHERE id = ? AND count_id = ?');
        $saved = 0;
        foreach ($counted as $itemId => $q) {
            if ($q !== null && ($q < 0 || $q > 100000)) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Kuantiti tidak sah.'];
            }
            $upd->execute([$q, $q === null ? null : $user['id'], $itemId, $id]);
            $saved += $upd->rowCount();
        }
        $this->db->commit();
        return ['ok' => true, 'saved' => $saved];
    }

    /** @return array{ok:bool,error?:string} */
    public function submit(array $user, int $id): array
    {
        fm_require($user, 'count.do');
        $this->db->beginTransaction();
        $c = $this->lockFor($user, $id, 'open');
        if (is_string($c)) {
            $this->db->rollBack();
            return ['ok' => false, 'error' => $c];
        }
        $st = $this->db->prepare('SELECT COUNT(*) FROM fm_v2_stock_count_items WHERE count_id = ? AND counted_qty IS NULL');
        $st->execute([$id]);
        if (($left = (int) $st->fetchColumn()) > 0) {
            $this->db->rollBack();
            return ['ok' => false, 'error' => "Masih ada {$left} item belum dikira. Masukkan 0 jika tiada."];
        }
        $this->db->prepare("UPDATE fm_v2_stock_counts SET status = 'submitted', submitted_by = ?, submitted_at = NOW() WHERE id = ?")->execute([$user['id'], $id]);
        $this->db->commit();
        return ['ok' => true];
    }

    /**
     * Owner luluskan: setiap beza (dikira - sistem semasa mula) dilaras ke stok sebagai pergerakan 'count'.
     * Jualan/repair selepas kiraan dimulakan kekal kerana hanya beza ditambah/tolak.
     * @return array{ok:bool,error?:string}
     */
    public function approve(array $user, int $id, string $note = ''): array
    {
        fm_require($user, 'count.approve');
        $note = trim($note);
        if (mb_strlen($note) > 255) {
            return ['ok' => false, 'error' => 'Nota terlalu panjang.'];
        }
        $this->db->beginTransaction();
        try {
            $c = $this->lockFor($user, $id, 'submitted');
            if (is_string($c)) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => $c];
            }
            $st = $this->db->prepare('SELECT i.part_id, CAST(i.counted_qty AS SIGNED) - i.system_qty AS diff, p.name FROM fm_v2_stock_count_items i JOIN fm_v2_parts p ON p.id = i.part_id
                WHERE i.count_id = ? AND i.counted_qty <> i.system_qty ORDER BY i.part_id FOR UPDATE');
            $st->execute([$id]);
            $upd = $this->db->prepare('UPDATE fm_v2_parts SET qty = qty + ? WHERE id = ? AND qty + ? >= 0');
            $mv = $this->db->prepare('INSERT INTO fm_v2_part_movements (part_id, qty_change, reason, note, created_by) VALUES (?, ?, ?, ?, ?)');
            foreach ($st->fetchAll() as $r) {
                $diff = (int) $r['diff'];
                $upd->execute([$diff, $r['part_id'], $diff]);
                if ($upd->rowCount() !== 1) {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'Stok ' . $r['name'] . ' telah berubah sehingga pelarasan jadi negatif. Kembalikan untuk kira semula.'];
                }
                $mv->execute([$r['part_id'], $diff, 'count', 'Kiraan ' . $c['count_no'], $user['id']]);
            }
            $this->db->prepare("UPDATE fm_v2_stock_counts SET status = 'approved', approved_by = ?, approved_at = NOW(), closed_note = ? WHERE id = ?")
                ->execute([$user['id'], $note === '' ? null : $note, $id]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true];
    }

    /** Owner kembalikan kiraan yang dihantar untuk dikira semula (sebab wajib). @return array{ok:bool,error?:string} */
    public function reopen(array $user, int $id, string $note): array
    {
        fm_require($user, 'count.approve');
        return $this->setStatus($user, $id, 'submitted', 'open', $note);
    }

    /** Batal: owner (bila-bila sebelum lulus) atau admin/staf cawangan semasa masih dikira. @return array{ok:bool,error?:string} */
    public function cancel(array $user, int $id, string $note): array
    {
        fm_require($user, 'count.do');
        $c = $this->find($user, $id);
        if ($c === null) {
            return ['ok' => false, 'error' => 'Kiraan tidak dijumpai.'];
        }
        if ($c['status'] === 'submitted' && !fm_can($user, 'count.approve')) {
            throw new FmForbidden('count.approve');
        }
        return $this->setStatus($user, $id, (string) $c['status'], 'cancelled', $note);
    }

    /** @return array{ok:bool,error?:string} */
    private function setStatus(array $user, int $id, string $from, string $to, string $note): array
    {
        $note = trim($note);
        if ($note === '' || mb_strlen($note) > 255) {
            return ['ok' => false, 'error' => 'Sebab diperlukan (maks 255).'];
        }
        if (!in_array($from, ['open', 'submitted'], true)) {
            return ['ok' => false, 'error' => 'Kiraan ini sudah ditutup.'];
        }
        $this->db->beginTransaction();
        $c = $this->lockFor($user, $id, $from);
        if (is_string($c)) {
            $this->db->rollBack();
            return ['ok' => false, 'error' => $c];
        }
        $this->db->prepare('UPDATE fm_v2_stock_counts SET status = ?, closed_note = ? WHERE id = ?')->execute([$to, $note, $id]);
        $this->db->commit();
        return ['ok' => true];
    }

    /** @return list<string> */
    public static function actions(array $user, array $c): array
    {
        $own = FmRepair::isAdmin($user) || (int) $c['branch_id'] === (int) ($user['branch_id'] ?? 0);
        $out = [];
        if ($own && $c['status'] === 'open' && fm_can($user, 'count.do')) {
            array_push($out, 'save', 'submit', 'cancel');
        }
        if ($c['status'] === 'submitted' && fm_can($user, 'count.approve')) {
            array_push($out, 'approve', 'reopen', 'cancel');
        }
        return $out;
    }

    /** Owner sahaja nampak stok sistem sebelum lulus (kiraan buta untuk staf). */
    public static function showSystem(array $user, array $c): bool
    {
        return fm_can($user, 'count.approve') || in_array($c['status'], ['approved', 'cancelled'], true);
    }

    /** @return array<string,mixed>|string */
    private function lockFor(array $user, int $id, string $status): array|string
    {
        $st = $this->db->prepare('SELECT * FROM fm_v2_stock_counts WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $c = $st->fetch();
        if (!$c || (!FmRepair::isAdmin($user) && (int) $c['branch_id'] !== (int) ($user['branch_id'] ?? 0))) {
            return 'Kiraan tidak dijumpai.';
        }
        if ($c['status'] !== $status) {
            return 'Status kiraan telah berubah. Muat semula.';
        }
        return $c;
    }
}
