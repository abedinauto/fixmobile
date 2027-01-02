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
        if (FmRepair::canViewAll($user)) {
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

    public const PER_PAGE = 10;

    /**
     * V2.24.1 Senarai Pindah stok: carian (no, nota/tiket, item, cawangan), tapis status/cawangan, paging 10.
     * status 'todo' = perlu tindakan saya (hantar permintaan masuk / sahkan terima).
     * @return array{rows:list<array<string,mixed>>,page:int,pages:int,total:int,counts:array<string,int>}
     */
    public function page(array $user, ?string $status = null, string $search = '', int $branch = 0, int $page = 1): array
    {
        fm_require($user, 'parts.view');
        [$scope, $sp] = self::scope($user);
        $admin = FmRepair::canViewAll($user);
        $own = self::branchOf($user);
        $mine = static fn (string $col): array => $admin ? ['1 = 1', []] : ["t.{$col} = ?", [$own]];
        [$shipW, $shipP] = fm_can($user, 'transfer.ship') ? $mine('from_branch') : ['1 = 0', []];
        [$recvW, $recvP] = fm_can($user, 'transfer.receive') ? $mine('to_branch') : ['1 = 0', []];
        $todoW = "((t.status = 'requested' AND {$shipW}) OR (t.status = 'shipped' AND {$recvW}))";
        $todoP = [...$shipP, ...$recvP];

        $c = $this->db->prepare("SELECT COALESCE(SUM(t.status = 'requested'), 0) AS requested, COALESCE(SUM(t.status = 'shipped'), 0) AS shipped,
                COALESCE(SUM({$todoW}), 0) AS todo
            FROM fm_v2_transfers t WHERE {$scope}");
        $c->execute([...$todoP, ...$sp]);
        $counts = array_map('intval', $c->fetch() ?: ['requested' => 0, 'shipped' => 0, 'todo' => 0]);

        $where = $scope;
        $params = $sp;
        if ($status === 'todo') {
            $where .= " AND {$todoW}";
            array_push($params, ...$todoP);
        } elseif ($status !== null && isset(self::STATUSES[$status])) {
            $where .= ' AND t.status = ?';
            $params[] = $status;
        }
        if ($branch > 0) {
            $where .= ' AND (t.from_branch = ? OR t.to_branch = ?)';
            array_push($params, $branch, $branch);
        }
        $search = mb_substr(trim($search), 0, 60);
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $where .= ' AND (t.transfer_no LIKE ? OR t.note LIKE ? OR fb.name LIKE ? OR tb.name LIKE ? OR u.username LIKE ?
                OR EXISTS (SELECT 1 FROM fm_v2_transfer_items i JOIN fm_v2_parts p ON p.id = i.part_id JOIN fm_v2_items it ON it.id = p.item_id
                           WHERE i.transfer_id = t.id AND (it.name LIKE ? OR it.sku LIKE ? OR it.barcode LIKE ?)))';
            array_push($params, $like, $like, $like, $like, $like, $like, $like, $like);
        }
        $from = 'FROM fm_v2_transfers t JOIN fm_v2_branches fb ON fb.id = t.from_branch JOIN fm_v2_branches tb ON tb.id = t.to_branch JOIN fm_v2_users u ON u.id = t.requested_by';
        $n = $this->db->prepare("SELECT COUNT(*) {$from} WHERE {$where}");
        $n->execute($params);
        $total = (int) $n->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $st = $this->db->prepare("SELECT t.*, fb.name AS from_name, tb.name AS to_name, u.username AS requested_name,
                (SELECT COUNT(*) FROM fm_v2_transfer_items i WHERE i.transfer_id = t.id) AS line_count,
                (SELECT MIN(i.part_id) FROM fm_v2_transfer_items i WHERE i.transfer_id = t.id) AS first_part,
                (SELECT COALESCE(SUM(i.qty_requested), 0) FROM fm_v2_transfer_items i WHERE i.transfer_id = t.id) AS units,
                (SELECT COUNT(*) FROM fm_v2_transfer_items i WHERE i.transfer_id = t.id AND i.qty_received IS NOT NULL AND i.qty_received <> i.qty_shipped) AS diff_lines,
                (SELECT GROUP_CONCAT(CONCAT(COALESCE(NULLIF(it.barcode, ''), it.sku), ' · ', it.name) ORDER BY i.id SEPARATOR ', ') FROM fm_v2_transfer_items i JOIN fm_v2_parts p ON p.id = i.part_id JOIN fm_v2_items it ON it.id = p.item_id WHERE i.transfer_id = t.id) AS item_names
            {$from} WHERE {$where} ORDER BY (t.status = 'requested') DESC, t.id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE));
        $st->execute($params);
        return ['rows' => $st->fetchAll(), 'page' => $page, 'pages' => $pages, 'total' => $total, 'counts' => $counts];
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
        $st = $this->db->prepare('SELECT i.*, it.sku, it.name, p.qty - (SELECT COALESCE(SUM(x.qty), 0) FROM fm_v2_repair_parts x WHERE x.part_id = p.id AND x.deducted = 0) AS available
            FROM fm_v2_transfer_items i JOIN fm_v2_parts p ON p.id = i.part_id JOIN fm_v2_items it ON it.id = p.item_id WHERE i.transfer_id = ? ORDER BY i.id');
        $st->execute([$transferId]);
        return $st->fetchAll();
    }

    /** Item aktif cawangan pengirim yang ada stok tersedia (V2.19.7: bukan 12k baris kosong). @return list<array<string,mixed>> */
    public function sourceItems(array $user, int $fromBranch): array
    {
        fm_require($user, 'transfer.request');
        $st = $this->db->prepare('SELECT p.id, it.sku, it.name, p.qty - (SELECT COALESCE(SUM(x.qty), 0) FROM fm_v2_repair_parts x WHERE x.part_id = p.id AND x.deducted = 0) AS available
            FROM fm_v2_parts p JOIN fm_v2_items it ON it.id = p.item_id WHERE p.branch_id = ? AND p.active = 1 AND it.active = 1
              AND p.qty - (SELECT COALESCE(SUM(x.qty), 0) FROM fm_v2_repair_parts x WHERE x.part_id = p.id AND x.deducted = 0) > 0 ORDER BY it.name');
        $st->execute([$fromBranch]);
        return $st->fetchAll();
    }

    public const SOURCE_PER_PAGE = 10;
    /**
     * Item di cawangan pengirim yang ada stok tersedia, dengan carian dan paging 10 satu halaman.
     * @return array{rows:list<array<string,mixed>>,page:int,pages:int,total:int}
     */
    public function sourceItemsPage(array $user, int $fromBranch, string $search = '', int $page = 1): array
    {
        fm_require($user, 'transfer.request');
        $avail = 'p.qty - (SELECT COALESCE(SUM(x.qty), 0) FROM fm_v2_repair_parts x WHERE x.part_id = p.id AND x.deducted = 0)';
        $where = "p.branch_id = ? AND p.active = 1 AND it.active = 1 AND ({$avail}) > 0";
        $params = [$fromBranch];
        $search = mb_substr(trim($search), 0, 60);
        if ($search !== '') {
            $where .= ' AND (it.name LIKE ? OR it.sku LIKE ? OR it.brand LIKE ? OR it.barcode = ?)';
            $like = '%' . addcslashes($search, '%_\\') . '%';
            array_push($params, $like, $like, $like, $search);
        }
        $c = $this->db->prepare('SELECT COUNT(*) FROM fm_v2_parts p JOIN fm_v2_items it ON it.id = p.item_id WHERE ' . $where);
        $c->execute($params);
        $total = (int) $c->fetchColumn();
        $pages = max(1, (int) ceil($total / self::SOURCE_PER_PAGE));
        $page = min(max(1, $page), $pages);
        $st = $this->db->prepare("SELECT p.id, it.sku, it.name, {$avail} AS available FROM fm_v2_parts p JOIN fm_v2_items it ON it.id = p.item_id WHERE {$where} ORDER BY it.name, p.id LIMIT " . self::SOURCE_PER_PAGE . ' OFFSET ' . (($page - 1) * self::SOURCE_PER_PAGE));
        $st->execute($params);
        return ['rows' => $st->fetchAll(), 'page' => $page, 'pages' => $pages, 'total' => $total];
    }

    /**
     * Minta stok. Staff/admin minta untuk cawangan sendiri; owner pilih kedua-dua cawangan.
     * @param array<int,int> $lines part_id => kuantiti
     * @return array{ok:true,id:int}|array{ok:false,error:string}
     */
    public function request(array $user, int $fromBranch, int $toBranch, array $lines, string $note = ''): array
    {
        fm_require($user, 'transfer.request');
        if (!FmRepair::canViewAll($user)) {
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
            $st = $this->db->prepare('SELECT 1 FROM fm_v2_parts p JOIN fm_v2_items it ON it.id = p.item_id WHERE p.id = ? AND p.branch_id = ? AND p.active = 1 AND it.active = 1');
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
        $own = static fn (string $col): bool => FmRepair::canViewAll($user) || (int) $t[$col] === self::branchOf($user);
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
        if (!$t || (!FmRepair::canViewAll($user) && (int) $t[$col] !== self::branchOf($user))) {
            return 'Pindahan tidak dijumpai.';
        }
        if ($t['status'] !== $status) {
            return 'Status pindahan telah berubah. Muat semula.';
        }
        return $t;
    }

    /** Stok item yang sama (item induk sama) di cawangan tujuan; cipta baris stok (qty 0) jika tiada. */
    private function destPart(int $srcPartId, int $toBranch): int
    {
        $st = $this->db->prepare('SELECT item_id, min_qty FROM fm_v2_parts WHERE id = ?');
        $st->execute([$srcPartId]);
        $src = $st->fetch();
        $st = $this->db->prepare('SELECT id FROM fm_v2_parts WHERE branch_id = ? AND item_id = ? FOR UPDATE');
        $st->execute([$toBranch, (int) $src['item_id']]);
        $id = $st->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }
        $this->db->prepare('INSERT INTO fm_v2_parts (branch_id, item_id, qty, min_qty) VALUES (?, ?, 0, ?)')
            ->execute([$toBranch, (int) $src['item_id'], (int) $src['min_qty']]);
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
        return $this->db->query('SELECT id, name FROM fm_v2_branches WHERE active = 1 ORDER BY ' . FmParts::BRANCH_ORDER)->fetchAll();
    }
}


/** Supplier invoice stock intake: one receiving branch, atomic receipt, no purchasing or payment workflow. */
final class FmPurchases
{
    public function __construct(private PDO $db) {}
    private function branchAllowed(array $u, int $branch, bool $lock = false): bool
    {
        if ($branch < 1 || (!FmRepair::canViewAll($u) && $branch !== (int) ($u['branch_id'] ?? 0))) return false;
        $s = $this->db->prepare('SELECT id FROM fm_v2_branches WHERE id = ? AND active = 1' . ($lock ? ' FOR UPDATE' : ''));
        $s->execute([$branch]);
        return (bool) $s->fetchColumn();
    }
    public function search(array $u, int $branch, string $q): array
    {
        fm_require($u, 'parts.receive');
        $q = trim($q);
        if (!$this->branchAllowed($u, $branch) || $q === '' || mb_strlen($q) > 120) return [];
        $like = '%' . addcslashes($q, '\\%_') . '%';
        $s = $this->db->prepare('SELECT it.sku,it.name FROM fm_v2_parts p JOIN fm_v2_items it ON it.id=p.item_id WHERE p.branch_id=? AND p.active=1 AND it.active=1 AND (it.sku LIKE ? OR it.name LIKE ? OR it.barcode = ?) ORDER BY it.name,it.sku LIMIT 30');
        $s->execute([$branch,$like,$like,$q]);
        return $s->fetchAll();
    }
    public function list(array $u): array
    {
        fm_require($u,'parts.receive');
        [$w,$a] = FmRepair::readScope($u,'h.branch_id');
        $s = $this->db->prepare("SELECT h.*,b.name AS branch_name FROM fm_v2_purchase_invoices h JOIN fm_v2_branches b ON b.id=h.branch_id WHERE $w ORDER BY h.id DESC LIMIT 200");
        $s->execute($a);
        return $s->fetchAll();
    }
    public function find(array $u, int $id): ?array
    {
        fm_require($u,'parts.receive');
        [$w,$a] = FmRepair::readScope($u,'h.branch_id');
        $s = $this->db->prepare("SELECT h.*,b.name AS branch_name,cu.username AS created_name,ru.username AS received_name FROM fm_v2_purchase_invoices h JOIN fm_v2_branches b ON b.id=h.branch_id JOIN fm_v2_users cu ON cu.id=h.created_by LEFT JOIN fm_v2_users ru ON ru.id=h.received_by WHERE h.id=? AND $w");
        $s->execute([$id,...$a]);
        $r = $s->fetch();
        if (!$r) return null;
        $s = $this->db->prepare('SELECT * FROM fm_v2_purchase_lines WHERE invoice_id=? ORDER BY id');
        $s->execute([$id]);
        $r['lines'] = $s->fetchAll();
        return $r;
    }

    /** Existing stock movement ledger, with exact links for new supplier invoice receipts. */
    public function stockHistory(array $u,array $f=[]): array
    {
        fm_require($u,'parts.receive');
        [$w,$a]=FmRepair::readScope($u,'p.branch_id');
        $w.=" AND m.reason='stock_in' AND m.qty_change>0";
        if((int)($f['branch']??0)>0){$w.=' AND p.branch_id=?';$a[]=(int)$f['branch'];}
        foreach(['from'=>' >= ','to'=>' <= '] as $k=>$op){
            $v=$f[$k]??'';
            if($v==='')continue;
            $d=is_string($v)&&preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v)?DateTimeImmutable::createFromFormat('!Y-m-d',$v):false;
            if(!$d||$d->format('Y-m-d')!==$v||$v<'1900-01-01'||$v>'9999-12-30')return ['rows'=>[],'units'=>0,'total'=>0,'pages'=>1,'page'=>1,'error'=>'Tarikh tidak sah.'];
            if($k==='from'){$w.=' AND m.created_at>=?';$a[]=$v.' 00:00:00';}
            else{$w.=' AND m.created_at<?';$a[]=$d->modify('+1 day')->format('Y-m-d').' 00:00:00';}
        }
        if(($f['from']??'')!==''&&($f['to']??'')!==''&&$f['from']>$f['to'])return ['rows'=>[],'units'=>0,'total'=>0,'pages'=>1,'page'=>1,'error'=>'Tarikh mula mesti sebelum atau sama dengan tarikh akhir.'];
        $q=trim((string)($f['q']??''));
        if($q!==''){
            $like='%'.addcslashes(mb_substr($q,0,120),'\\%_').'%';
            $w.=' AND (it.name LIKE ? OR it.sku LIKE ? OR u.username LIKE ? OR m.note LIKE ? OR h.supplier LIKE ? OR h.invoice_no LIKE ?)';
            for($i=0;$i<6;$i++)$a[]=$like;
        }
        if(($f['source']??'')==='invoice')$w.=' AND h.id IS NOT NULL';
        if(($f['source']??'')==='manual')$w.=' AND h.id IS NULL';
        $join=' FROM fm_v2_part_movements m JOIN fm_v2_parts p ON p.id=m.part_id JOIN fm_v2_items it ON it.id=p.item_id JOIN fm_v2_branches b ON b.id=p.branch_id JOIN fm_v2_users u ON u.id=m.created_by LEFT JOIN fm_v2_purchase_lines l ON l.movement_id=m.id AND l.part_id=p.id LEFT JOIN fm_v2_purchase_invoices h ON h.id=l.invoice_id AND h.branch_id=p.branch_id WHERE '.$w;
        // Satu invois = satu baris (kumpul ikut invois); rekod manual/lama kekal satu baris setiap pergerakan.
        $grp='COALESCE(h.id,0),IF(h.id IS NULL,m.id,0)';
        $s=$this->db->prepare('SELECT COALESCE(SUM(m.qty_change),0) AS units'.$join);$s->execute($a);$units=(int)$s->fetchColumn();
        $s=$this->db->prepare('SELECT COUNT(*) FROM (SELECT 1'.$join.' GROUP BY '.$grp.') g');$s->execute($a);$total=(int)$s->fetchColumn();
        $pages=max(1,(int)ceil($total/50));$page=min($pages,max(1,(int)($f['page']??1)));
        $s=$this->db->prepare('SELECT MIN(m.created_at) AS created_at,MAX(m.id) AS last_id,MAX(m.part_id) AS part_id,SUM(m.qty_change) AS qty_change,COUNT(*) AS item_count,MAX(m.note) AS note,MAX(it.sku) AS sku,MAX(it.name) AS name,MAX(b.name) AS branch_name,MAX(u.username) AS username,h.id AS purchase_id,MAX(h.invoice_no) AS invoice_no,MAX(h.invoice_date) AS invoice_date,MAX(h.supplier) AS supplier'.$join.' GROUP BY '.$grp.' ORDER BY last_id DESC LIMIT 50 OFFSET '.(($page-1)*50));
        $s->execute($a);$rows=$s->fetchAll();
        $lines=[];
        $ids=array_values(array_unique(array_map(static fn(array $r):int=>(int)$r['purchase_id'],array_filter($rows,static fn(array $r):bool=>$r['purchase_id']!==null))));
        if($ids){
            $in=implode(',',array_fill(0,count($ids),'?'));
            $q=$this->db->prepare("SELECT l.invoice_id,p.id AS part_id,it.sku,it.name,m.qty_change,l.qty,l.invoice_cost_sen FROM fm_v2_purchase_lines l JOIN fm_v2_part_movements m ON m.id=l.movement_id JOIN fm_v2_parts p ON p.id=l.part_id JOIN fm_v2_items it ON it.id=p.item_id WHERE l.invoice_id IN ($in) AND m.qty_change>0 ORDER BY l.id");
            $q->execute($ids);
            foreach($q->fetchAll() as $l)$lines[(int)$l['invoice_id']][]=$l;
        }
        return ['rows'=>$rows,'lines'=>$lines,'units'=>$units,'total'=>$total,'pages'=>$pages,'page'=>$page,'error'=>''];
    }

    private static function err(string $s): array { return ['ok'=>false,'error'=>$s]; }
    public const COST_MODES=['keep'=>'Kekal','last'=>'Kos terakhir','avg'=>'Purata wajaran'];
    /** Kos induk baru ikut mod. avg = (stok lama x kos lama + qty x kos invois) / (stok lama + qty), dibundar ke sen. */
    public static function newCost(string $mode,int $before,int $stock,int $qty,int $inv): int
    {
        if($mode==='last') return $inv;
        if($mode==='avg'){ $den=max(1,$stock+$qty); return intdiv(max(0,$stock)*$before+$qty*$inv+intdiv($den,2),$den); }
        return $before;
    }
    /** Cadangan harga jual: kekalkan margin % lama selepas kos naik, dibundar ke atas RM1. null jika tidak perlu. */
    public static function suggestPrice(int $costBefore,int $costAfter,int $price): ?int
    {
        if($price<=0||$costAfter<=$costBefore||$costBefore>=$price) return null;
        $m=($price-$costBefore)/$price;
        $p=(int)(ceil($costAfter/(1-$m)/100)*100);
        return $p>$price&&$p<=999999999?$p:null;
    }
    private static function pct(int $cost,int $price): ?float { return $price>0?round(($price-$cost)*100/$price,1):null; }
    /** @return array{0:?int,1:?string} sen invois (null = kosong) dan mesej ralat */
    private static function lineCost(mixed $v): array
    {
        if(!is_string($v)||trim($v)==='') return [null,null];
        $c=FmRepair::parseMoney($v);
        return $c===null||$c<1||$c>99999999?[null,'Kos invois tidak sah (contoh 45.00).']:[$c,null];
    }
    private static function lineMode(mixed $v,string $def): string
    {
        $m=is_string($v)&&isset(self::COST_MODES[$v])?$v:'';
        return $m!==''?$m:(isset(self::COST_MODES[$def])?$def:'last');
    }
    /** Pratonton kos & margin (tiada tulis). Hanya parts.manage. @return array{ok:bool,error?:string,rows?:list<array<string,mixed>>} */
    public function previewCosts(array $u,int $branch,array $lines,string $defMode): array
    {
        fm_require($u,'parts.manage');
        if(!$this->branchAllowed($u,$branch)) return self::err('Pilih cawangan penerima dahulu.');
        $q=$this->db->prepare('SELECT it.id,it.sku,it.name,it.cost_sen,it.price_sen,(SELECT COALESCE(SUM(x.qty),0) FROM fm_v2_parts x WHERE x.item_id=it.id) AS stock FROM fm_v2_parts p JOIN fm_v2_items it ON it.id=p.item_id WHERE p.branch_id=? AND it.sku=? AND p.active=1 AND it.active=1');
        $rows=[];$seen=[];
        foreach($lines as $l){
            if(!is_array($l)) return self::err('Baris item tidak sah.');
            $sku=is_string($l['sku']??null)?trim($l['sku']):'';
            if($sku==='') continue;
            if(isset($seen[$sku])) return self::err('Item berulang: '.$sku.'.');
            $seen[$sku]=1;
            $qty=is_string($l['qty']??null)&&preg_match('/^\d{1,6}$/D',trim($l['qty']))?(int)trim($l['qty']):0;
            [$inv,$err]=self::lineCost($l['cost']??'');
            if($err!==null) return self::err($err.' ('.$sku.')');
            $q->execute([$branch,$sku]);$it=$q->fetch();
            if(!$it) return self::err('Item tidak aktif atau tiada dalam cawangan: '.$sku);
            $mode=$inv===null?'keep':self::lineMode($l['mode']??'',$defMode);
            $before=(int)$it['cost_sen'];$price=(int)$it['price_sen'];
            $after=$inv===null?$before:self::newCost($mode,$before,(int)$it['stock'],$qty,$inv);
            $rows[]=['sku'=>$it['sku'],'name'=>$it['name'],'qty'=>$qty,'stock'=>(int)$it['stock'],'invoice'=>$inv,'mode'=>$mode,'before'=>$before,'after'=>$after,'price'=>$price,
                'm0'=>self::pct($before,$price),'m1'=>self::pct($after,$price),'suggest'=>$inv===null?null:self::suggestPrice($before,$after,$price)];
        }
        return $rows?['ok'=>true,'rows'=>$rows]:self::err('Masukkan sekurang-kurangnya satu item.');
    }
    public function create(array $u, int $branch, string $supplier, string $number, string $date, array $lines, string $defMode='last', string $note=''): array
    {
        fm_require($u,'parts.receive');
        $costing=fm_can($u,'parts.manage');
        $supplier = trim($supplier); $number = trim($number); $note = trim($note);
        if (mb_strlen($note)>255 || preg_match('/[\x00-\x08\x0B-\x1F\x7F]/',$note)) return self::err('Nota maksimum 255 aksara tanpa aksara kawalan.');
        $d = preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date) ? DateTimeImmutable::createFromFormat('!Y-m-d',$date) : false;
        if ($supplier === '' || mb_strlen($supplier)>80 || $number === '' || mb_strlen($number)>40 || !$d || $d->format('Y-m-d') !== $date || $date < '1900-01-01' || $date > '9999-12-31') return self::err('Pembekal, no. invoice dan tarikh diperlukan (format sah).');
        if (!$this->branchAllowed($u,$branch)) return self::err('Cawangan penerima tidak sah.');
        if (!$lines || count($lines)>100) return self::err('Masukkan 1 hingga 100 item.');
        $key = hash('sha256', mb_strtolower(preg_replace('/\s+/u',' ',$supplier) ?? $supplier) . "\x1f" . mb_strtolower($number));
        $items=[]; $units=0;
        $lookup=$this->db->prepare('SELECT p.id AS part_id,it.id AS item_id,it.sku,it.name FROM fm_v2_parts p JOIN fm_v2_items it ON it.id=p.item_id WHERE p.branch_id=? AND it.sku=? AND p.active=1 AND it.active=1');
        foreach ($lines as $line) {
            if (!is_array($line)) return self::err('Baris item tidak sah.');
            $sku=is_string($line['sku']??null)?trim($line['sku']):'';
            $q=is_string($line['qty']??null)?trim($line['qty']):'';
            if ($sku==='' && $q==='') continue;
            if ($sku==='' || mb_strlen($sku)>40 || !preg_match('/^\d{1,6}$/D',$q) || (int)$q<1 || (int)$q>100000) return self::err('Kod item dan kuantiti (1–100000) diperlukan.');
            $lookup->execute([$branch,$sku]);
            $r=$lookup->fetch();
            if (!$r) return self::err('Item tidak aktif atau tiada dalam cawangan: '.$sku);
            $part=(int)$r['part_id'];
            if (isset($items[$part])) return self::err('Item berulang: '.$sku.'. Gabungkan kuantiti pada satu baris.');
            $inv=null;$priceNew=null;
            if($costing){
                [$inv,$cerr]=self::lineCost($line['cost']??'');
                if($cerr!==null) return self::err($cerr.' ('.$sku.')');
                if($inv!==null&&!empty($line['use'])&&is_string($line['price']??null)&&trim($line['price'])!==''){
                    $pn=FmRepair::parseMoney($line['price']);
                    if($pn===null||$pn<1||$pn>99999999) return self::err('Harga jual tidak sah ('.$sku.').');
                    $priceNew=$pn;
                }
            }
            $items[$part]=$r+['qty'=>(int)$q,'inv'=>$inv,'mode'=>$inv===null?null:self::lineMode($line['mode']??'',$defMode),'price_new'=>$priceNew];
            $units+=(int)$q;
        }
        if (!$items) return self::err('Masukkan sekurang-kurangnya satu item.');
        $this->db->beginTransaction();
        try {
            if (!$this->branchAllowed($u,$branch,true)) { $this->db->rollBack(); return self::err('Cawangan tidak aktif.'); }
            $this->db->prepare('INSERT INTO fm_v2_purchase_invoices (branch_id,supplier,invoice_no,invoice_date,dedupe_key,units,created_by,received_by,note) VALUES (?,?,?,?,?,?,?,?,?)')->execute([$branch,$supplier,$number,$date,$key,$units,$u['id'],$u['id'],$note===''?null:$note]);
            $id=(int)$this->db->lastInsertId();
            $up=$this->db->prepare('UPDATE fm_v2_parts p JOIN fm_v2_items it ON it.id=p.item_id SET p.qty=p.qty+? WHERE p.id=? AND p.branch_id=? AND p.item_id=? AND p.active=1 AND it.active=1 AND p.qty<=2147483647-?');
            $log=$this->db->prepare("INSERT INTO fm_v2_part_movements (part_id,qty_change,reason,note,created_by) VALUES (?,?,'stock_in',?,?)");
            $ins=$this->db->prepare('INSERT INTO fm_v2_purchase_lines (invoice_id,part_id,item_id,sku,name,qty,movement_id,invoice_cost_sen,cost_mode,cost_before_sen,cost_after_sen,price_before_sen,price_after_sen) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $lockItem=$this->db->prepare('SELECT cost_sen,price_sen FROM fm_v2_items WHERE id=? FOR UPDATE');
            $stockOf=$this->db->prepare('SELECT COALESCE(SUM(qty),0) FROM fm_v2_parts WHERE item_id=?');
            $setItem=$this->db->prepare('UPDATE fm_v2_items SET cost_sen=?,price_sen=? WHERE id=?');
            ksort($items,SORT_NUMERIC);
            foreach($items as $r) {
                $cb=$ca=$pb=$pa=null;
                if($r['inv']!==null){
                    $lockItem->execute([$r['item_id']]);$cur=$lockItem->fetch();
                    $stockOf->execute([$r['item_id']]);$stock=(int)$stockOf->fetchColumn();
                    $cb=(int)$cur['cost_sen'];$pb=(int)$cur['price_sen'];
                    $ca=self::newCost((string)$r['mode'],$cb,$stock,$r['qty'],(int)$r['inv']);
                    $pa=$r['price_new']??$pb;
                    if($ca!==$cb||$pa!==$pb) $setItem->execute([$ca,$pa,$r['item_id']]);
                }
                $up->execute([$r['qty'],$r['part_id'],$branch,$r['item_id'],$r['qty']]);
                if($up->rowCount()!==1){$this->db->rollBack();return self::err('Item atau stok tidak sah: '.$r['sku'].'. Tiada stok ditambah.');}
                $log->execute([$r['part_id'],$r['qty'],'Stok masuk #'.$id.' · '.$supplier.' · Inv: '.$number.' · Tarikh invoice: '.$date,$u['id']]);
                $movementId=(int)$this->db->lastInsertId();
                $ins->execute([$id,$r['part_id'],$r['item_id'],$r['sku'],$r['name'],$r['qty'],$movementId,$r['inv'],$r['mode'],$cb,$ca,$pb,$pa]);
            }
            $this->db->commit();
            return ['ok'=>true,'id'=>$id];
        } catch(Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ($e instanceof PDOException && ($e->errorInfo[1]??0)===1062) return self::err('Invoice supplier ini sudah direkodkan. Semak sejarah stok masuk.');
            throw $e;
        }
    }
}


/** Shared supplier directory. Only owner can create/view contact details. */
final class FmSuppliers
{
    public function __construct(private PDO $db) {}
    public function names(array $u): array {
        fm_require($u,'parts.receive');
        return $this->db->query('SELECT name FROM fm_v2_suppliers ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    }
    public function directory(array $u,string $q=''): array {
        fm_require($u,'supplier.manage');
        $q=mb_substr(trim($q),0,80);
        if($q==='') return $this->db->query('SELECT id,name,contact_name,phone,email,address FROM fm_v2_suppliers ORDER BY name LIMIT 200')->fetchAll();
        $like='%'.addcslashes($q,'\\%_').'%';
        $s=$this->db->prepare('SELECT id,name,contact_name,phone,email,address FROM fm_v2_suppliers WHERE name LIKE ? OR contact_name LIKE ? OR phone LIKE ? OR email LIKE ? OR address LIKE ? ORDER BY name LIMIT 200');
        $s->execute([$like,$like,$like,$like,$like]);
        return $s->fetchAll();
    }
    public const PER_PAGE=10;
    /** @return array{rows:list<array<string,mixed>>,page:int,pages:int,total:int} */
    public function page(array $u,string $q='',int $page=1): array {
        fm_require($u,'supplier.manage');
        $q=mb_substr(trim($q),0,80);
        $where='';$args=[];
        if($q!==''){
            $like='%'.addcslashes($q,'\\%_').'%';
            $where=' WHERE name LIKE ? OR contact_name LIKE ? OR phone LIKE ? OR email LIKE ? OR address LIKE ?';
            $args=[$like,$like,$like,$like,$like];
        }
        $c=$this->db->prepare('SELECT COUNT(*) FROM fm_v2_suppliers'.$where);
        $c->execute($args);
        $total=(int)$c->fetchColumn();
        $pages=max(1,(int)ceil($total/self::PER_PAGE));
        $page=min(max(1,$page),$pages);
        $s=$this->db->prepare('SELECT id,name,contact_name,phone,email,address FROM fm_v2_suppliers'.$where.' ORDER BY name,id LIMIT '.self::PER_PAGE.' OFFSET '.(($page-1)*self::PER_PAGE));
        $s->execute($args);
        return ['rows'=>$s->fetchAll(),'page'=>$page,'pages'=>$pages,'total'=>$total];
    }
    public function find(array $u,int $id): ?array {
        fm_require($u,'supplier.manage');
        $s=$this->db->prepare('SELECT id,name,contact_name,phone,email,address FROM fm_v2_suppliers WHERE id=?');
        $s->execute([$id]);
        return $s->fetch()?:null;
    }
    /** @return array{0:array<string,string>,1:string} cleaned values and error text */
    private function clean(array $input): array {
        $v=[];
        foreach(['name'=>80,'contact_name'=>80,'phone'=>40,'email'=>120,'address'=>255] as $key=>$max){
            $v[$key]=is_string($input[$key]??null)?trim($input[$key]):'';
            if(mb_strlen($v[$key])>$max) return [$v,'Maklumat melebihi had aksara.'];
        }
        if($v['name']==='') return [$v,'Nama supplier diperlukan.'];
        if($v['email']!==''&&!filter_var($v['email'],FILTER_VALIDATE_EMAIL)) return [$v,'Alamat emel tidak sah.'];
        return [$v,''];
    }
    private static function key(string $name): string {
        return hash('sha256',mb_strtolower(preg_replace('/\s+/u',' ',$name)??$name));
    }
    public function create(array $u,array $input): array {
        fm_require($u,'supplier.manage');
        [$v,$err]=$this->clean($input);
        if($err!=='') return ['ok'=>false,'error'=>$err];
        try{
            $this->db->prepare('INSERT INTO fm_v2_suppliers (name,name_key,contact_name,phone,email,address,created_by) VALUES (?,?,?,?,?,?,?)')->execute([$v['name'],self::key($v['name']),$v['contact_name'],$v['phone'],$v['email'],$v['address'],$u['id']]);
            return ['ok'=>true,'name'=>$v['name']];
        } catch(PDOException $e) {
            if(($e->errorInfo[1]??0)===1062) return ['ok'=>false,'error'=>'Supplier ini sudah berdaftar.'];
            throw $e;
        }
    }
    /** Invois lama menyimpan nama sebagai teks, jadi ubah nama tidak mengubah invois yang sudah direkodkan. */
    public function update(array $u,int $id,array $input): array {
        fm_require($u,'supplier.manage');
        if (!in_array($u['role'] ?? '', ['owner','admin'], true)) return ['ok'=>false,'error'=>'Hanya owner atau Management boleh mengedit supplier.'];
        if($id<1||!$this->find($u,$id)) return ['ok'=>false,'error'=>'Supplier tidak ditemui.'];
        [$v,$err]=$this->clean($input);
        if($err!=='') return ['ok'=>false,'error'=>$err];
        try{
            $this->db->prepare('UPDATE fm_v2_suppliers SET name=?,name_key=?,contact_name=?,phone=?,email=?,address=? WHERE id=?')->execute([$v['name'],self::key($v['name']),$v['contact_name'],$v['phone'],$v['email'],$v['address'],$id]);
            return ['ok'=>true,'name'=>$v['name']];
        } catch(PDOException $e) {
            if(($e->errorInfo[1]??0)===1062) return ['ok'=>false,'error'=>'Nama supplier ini sudah digunakan.'];
            throw $e;
        }
    }
}

/** V2.160 Pembelian / Perbelanjaan: rekod kewangan (tidak mengubah stok). Owner semua cawangan; admin cawangan sendiri. */
final class FmExpenses
{
    public const KINDS = ['purchase' => 'Pembelian', 'expense' => 'Perbelanjaan'];
    public const STATUSES = ['unpaid' => 'Belum bayar', 'paid' => 'Dibayar'];
    /** Pembekal ikut kategori: senarai sistem lama (dropdown Supplier). Pembekal hanya sah untuk kategorinya. */
    public const SUPPLIERS = [
        'Spare part' => ['ALPHA BILLENIUM', 'B&K', 'BANONO', 'BG PHONE', 'CME', 'CITY SHOP', 'EAST COMPUTECH', 'GEEKFIX', 'GOLDEN PHONE', 'GM', 'G PROTECH', 'IFIX', 'ISPARE', 'JOHN MOBILE', 'LML', 'MARS MOBILE', 'MDEX', 'MTC', 'MOBILE GADGET', 'MOBILE ONE STOP', 'ONE MOBILE', 'ORANGE', 'OTHER', 'PHONE TECH', 'PSPT', 'R&J', 'RAINBOW', 'RAZA MAXS', 'SAM CENTRE', 'SHOP', 'SHOPEE', 'SL MOBILE', 'SPS', 'SOS MOBILE SERVICES', 'VIVO CENTRE', 'YKL1HOUR'],
        'FB Ads' => ['FBADS'],
        'Google Ads' => ['GOOGLEADS'],
        'SIM Card' => ['SIM-CARD'],
        'E-Reload' => ['ANYPAY', 'P2U', 'E-RELOAD', 'CELCOM PULSE'],
        'Aksesori' => ['B&K', 'BANONO', 'BG PHONE', 'CME', 'CITY SHOP', 'EAST COMPUTECH', 'GOLDEN PHONE', 'HARVES', 'IFIX', 'KINE METALS ENTERPRISE', 'LML', 'MARS MOBILE', 'MDEX', 'MOBILE GADGET', 'MTC', 'OTHER', 'ORANGE', 'PHONE TECH', 'PSPT', 'R&J', 'RAINBOW', 'SHOP', 'SHOPEE', 'SUNTECH', 'SL MOBILE', 'SMART EXCESS', 'SPS'],
        'Utiliti' => ['AIR KELANTAN', 'CELCOM', 'COWAY', 'DIGI', 'INDAH WATER', 'LEMBAGA AIR IPOH', 'MAXIS', 'RENTAL PHOTOSTAT', 'SYABAS', 'TELEKOM', 'TNB', 'UMOBILE', 'YODOO'],
        'Pinjaman' => ['MAYBANK', 'PUNB'],
        'Cukai' => ['PCB (LHDN)', 'JA (LHDN)'],
        'Parking' => ['PARKING'],
        'Petrol' => ['PETROL'],
        'Yuran profesional' => ['JTB', 'OTHER FEE'],
        'Telefon' => ['ERA INTERNATIONAL', 'CITY SHOP', 'INFINIX', 'OTHER', 'OXIMATE'],
        'TV' => ['ERA INTERNATIONAL', 'CITY SHOP', 'RAINBOW'],
        'Software' => ['SOFTWARE'],
        'Sub IC' => ['ALPHA BILLENIUM', 'CJ MOBILE', 'IDHAM SOLUTION', 'IDTECH & SUPPLY', 'JOHN MOBILE', 'ONE MOBILE', 'OTHER', 'YKL1HOUR'],
        'Sub service' => ['JOHN MOBILE', 'MTC', 'OTHER', 'SPC', 'YL MOBILE'],
        'Lain-lain' => ['Lesen', 'Maintenance of Aircond', 'Maintenance of Motor Vehicle', 'Medical Expenses', 'Office Supplies / Maintenance', 'OTHER', 'Printing & Stationeries', 'Renew Domain', 'SHOPEE', 'Staff Advance', 'Staff Welfare', 'Tiktok', 'Transport'],
    ];
    public const MONEY_FROM = ['Tunai kaunter', 'Akaun bank', 'Petty cash', 'Wang staf'];
    public const PAY_MODES = ['Tunai', 'Online Transfer', 'Kad', 'Cek'];
    public const RECEIPT_MAX = 5242880;
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
    public const PER_PAGE = 15;

    public function __construct(private PDO $db) {}

    public static function dir(): string
    {
        return (defined('FM_RUNTIME_DIR') ? FM_RUNTIME_DIR : dirname(__DIR__) . '/private') . '/uploads/expenses';
    }
    public static function no(array $r): string { return 'BLJ-' . str_pad((string) $r['id'], 5, '0', STR_PAD_LEFT); }

    /** "12.50" -> 1250 sen; null jika tidak sah. */
    public static function senFrom(string $v): ?int
    {
        $v = str_replace(',', '', trim($v));
        if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $v)) return null;
        $sen = (int) round(((float) $v) * 100);
        return $sen >= 1 && $sen <= 999999999 ? $sen : null;
    }

    /** @return array{name:?string,error:?string} */
    public static function storeReceipt(?array $file, ?string $dirOverride = null): array
    {
        $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($file === null || $err === UPLOAD_ERR_NO_FILE) return ['name' => null, 'error' => null];
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || (int) ($file['size'] ?? 0) > self::RECEIPT_MAX) return ['name' => null, 'error' => 'Fail terlalu besar (maks 5 MB).'];
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($err !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) return ['name' => null, 'error' => 'Muat naik gagal. Cuba lagi.'];
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!is_string($mime) || !isset(self::TYPES[$mime])) return ['name' => null, 'error' => 'Resit mesti JPG, PNG, WEBP atau PDF.'];
        if ($mime !== 'application/pdf') {
            $info = @getimagesize($tmp);
            if (!is_array($info) || ($info['mime'] ?? '') !== $mime || $info[0] < 1 || $info[1] < 1 || $info[0] > 12000 || $info[1] > 12000) return ['name' => null, 'error' => 'Gambar tidak sah.'];
        }
        $dir = $dirOverride ?? self::dir();
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Cannot create expense dir');
        if (is_link($dir)) throw new RuntimeException('Unsafe expense dir');
        $name = bin2hex(random_bytes(16)) . '.' . self::TYPES[$mime];
        if (!move_uploaded_file($tmp, $dir . '/' . $name)) throw new RuntimeException('Cannot store receipt');
        chmod($dir . '/' . $name, 0600);
        return ['name' => $name, 'error' => null];
    }

    /** Semak medan borang (sama untuk tambah dan edit). @return array{e:array<string,string>,v:array<string,mixed>} */
    private function parse(array $u, array $in, int $selfId): array
    {
        $s = static fn (string $k, int $max): string => mb_substr(trim(is_string($in[$k] ?? null) ? $in[$k] : ''), 0, $max);
        $e = [];
        $kind = $s('kind', 10);
        if (!isset(self::KINDS[$kind])) $e['kind'] = 'Pilih jenis.';
        $branch = ctype_digit($s('branch_id', 9)) ? (int) $s('branch_id', 9) : 0;
        $okBranch = false;
        if ($branch > 0 && (FmRepair::canViewAll($u) || $branch === (int) ($u['branch_id'] ?? 0))) {
            $q = $this->db->prepare('SELECT 1 FROM fm_v2_branches WHERE id = ? AND active = 1 AND name <> ?');
            $q->execute([$branch, FmParts::STORE_NAME]);
            $okBranch = (bool) $q->fetchColumn();
        }
        if (!$okBranch) $e['branch_id'] = 'Pilih cawangan.';
        $date = $s('exp_date', 10);
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date || $date < '2000-01-01' || $date > date('Y-m-d', strtotime('+1 day'))) $e['exp_date'] = 'Tarikh tidak sah.';
        $time = $s('exp_time', 5);
        if ($time !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) $e['exp_time'] = 'Masa tidak sah.';
        $category = $s('category', 40);
        if (!isset(self::SUPPLIERS[$category])) $e['category'] = 'Pilih kategori.';
        $amount = self::senFrom($s('amount', 12));
        if ($amount === null) $e['amount'] = 'Masukkan harga (RM) yang sah.';
        $status = $s('status', 10);
        if (!isset(self::STATUSES[$status])) $e['status'] = 'Pilih status.';
        $from = $s('money_from', 20);
        $mode = $s('pay_mode', 20);
        if ($from !== '' && !in_array($from, self::MONEY_FROM, true)) $e['money_from'] = 'Pilihan tidak sah.';
        if ($mode !== '' && !in_array($mode, self::PAY_MODES, true)) $e['pay_mode'] = 'Pilihan tidak sah.';
        if ($status === 'paid') {
            if ($from === '') $e['money_from'] = 'Pilih sumber wang.';
            if ($mode === '') $e['pay_mode'] = 'Pilih cara bayaran.';
        }
        $ref = $s('ref_no', 60);
        $supplier = $s('supplier', 80);
        $note = $s('note', 500);
        // Pembekal wajib dipilih daripada senarai kategori yang dipilih (kosong dibenarkan).
        if ($supplier !== '' && isset(self::SUPPLIERS[$category]) && !in_array($supplier, self::SUPPLIERS[$category], true)) $e['supplier'] = 'Pilih pembekal untuk kategori ini.';
        if ($ref !== '' && $supplier !== '' && !$e) {
            $q = $this->db->prepare("SELECT id FROM fm_v2_expenses WHERE supplier = ? AND ref_no = ? AND status <> 'deleted' AND id <> ? LIMIT 1");
            $q->execute([$supplier, $ref, $selfId]);
            if ($q->fetchColumn()) $e['ref_no'] = 'Resit / rujukan ini untuk pembekal ini sudah direkodkan.';
        }
        return ['e' => $e, 'v' => ['kind' => $kind, 'branch' => $branch, 'date' => $date, 'time' => $time === '' ? null : $time . ':00', 'ref' => $ref, 'category' => $category, 'supplier' => $supplier, 'amount' => $amount, 'status' => $status, 'from' => $from, 'mode' => $mode, 'note' => $note]];
    }

    /** @return array{ok:bool,errors?:array<string,string>,id?:int} */
    public function create(array $u, array $in, ?array $file): array
    {
        fm_require($u, 'expense.manage');
        ['e' => $e, 'v' => $v] = $this->parse($u, $in, 0);
        $rc = ['name' => null, 'error' => null];
        if (!$e) {
            $rc = self::storeReceipt($file);
            if ($rc['error'] !== null) $e['receipt'] = $rc['error'];
        }
        if ($e) { if ($rc['name'] !== null) @unlink(self::dir() . '/' . $rc['name']); return ['ok' => false, 'errors' => $e]; }
        $this->db->prepare('INSERT INTO fm_v2_expenses (kind,branch_id,exp_date,exp_time,ref_no,category,supplier,amount_sen,status,money_from,pay_mode,note,receipt,created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$v['kind'], $v['branch'], $v['date'], $v['time'], $v['ref'], $v['category'], $v['supplier'], $v['amount'], $v['status'], $v['from'], $v['mode'], $v['note'], $rc['name'], (int) $u['id']]);
        return ['ok' => true, 'id' => (int) $this->db->lastInsertId()];
    }

    /** Baris yang boleh diubah oleh pengguna (owner semua cawangan; bukan yang dipadam). */
    private function editable(array $u, int $id): ?array
    {
        fm_require($u, 'expense.manage');
        if (!FmRepair::canViewAll($u)) throw new FmForbidden('expense.owner');
        $s = $this->db->prepare("SELECT * FROM fm_v2_expenses WHERE id = ? AND status <> 'deleted'");
        $s->execute([$id]);
        $r = $s->fetch();
        return $r ?: null;
    }

    /** Edit semua medan; resit baharu (jika ada) menggantikan yang lama. @return array{ok:bool,errors?:array<string,string>} */
    public function update(array $u, int $id, array $in, ?array $file): array
    {
        $r = $this->editable($u, $id);
        if ($r === null) return ['ok' => false, 'errors' => ['kind' => 'Rekod tidak ditemui.']];
        ['e' => $e, 'v' => $v] = $this->parse($u, $in, $id);
        $rc = ['name' => null, 'error' => null];
        if (!$e) {
            $rc = self::storeReceipt($file);
            if ($rc['error'] !== null) $e['receipt'] = $rc['error'];
        }
        if ($e) { if ($rc['name'] !== null) @unlink(self::dir() . '/' . $rc['name']); return ['ok' => false, 'errors' => $e]; }
        $this->db->prepare('UPDATE fm_v2_expenses SET kind=?,branch_id=?,exp_date=?,exp_time=?,ref_no=?,category=?,supplier=?,amount_sen=?,status=?,money_from=?,pay_mode=?,note=?,receipt=COALESCE(?,receipt) WHERE id=?')
            ->execute([$v['kind'], $v['branch'], $v['date'], $v['time'], $v['ref'], $v['category'], $v['supplier'], $v['amount'], $v['status'], $v['from'], $v['mode'], $v['note'], $rc['name'], $id]);
        if ($rc['name'] !== null && (string) $r['receipt'] !== '' && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|pdf)$/', (string) $r['receipt'])) @unlink(self::dir() . '/' . $r['receipt']);
        return ['ok' => true];
    }

    /** Muat naik / ganti resit sahaja. @return array{ok:bool,error?:string} */
    public function attachReceipt(array $u, int $id, ?array $file): array
    {
        $r = $this->editable($u, $id);
        if ($r === null) return ['ok' => false, 'error' => 'Rekod tidak ditemui.'];
        $rc = self::storeReceipt($file);
        if ($rc['error'] !== null) return ['ok' => false, 'error' => $rc['error']];
        if ($rc['name'] === null) return ['ok' => false, 'error' => 'Pilih fail resit.'];
        $this->db->prepare('UPDATE fm_v2_expenses SET receipt = ? WHERE id = ?')->execute([$rc['name'], $id]);
        if ((string) $r['receipt'] !== '' && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|pdf)$/', (string) $r['receipt'])) @unlink(self::dir() . '/' . $r['receipt']);
        return ['ok' => true];
    }

    /** Tanda dibayar: wang dari dan cara bayaran wajib. @return array{ok:bool,error?:string} */
    public function markPaid(array $u, int $id, string $from = '', string $mode = ''): array
    {
        $r = $this->editable($u, $id);
        if ($r === null) return ['ok' => false, 'error' => 'Rekod tidak ditemui.'];
        if ($r['status'] === 'paid') return ['ok' => false, 'error' => 'Rekod ini sudah dibayar.'];
        // Terus dibayar: Wang dari / Cara bayaran pada rekod dikekalkan; nilai baharu hanya diterima jika sah.
        $from = in_array($from, self::MONEY_FROM, true) ? $from : (string) $r['money_from'];
        $mode = in_array($mode, self::PAY_MODES, true) ? $mode : (string) $r['pay_mode'];
        $this->db->prepare("UPDATE fm_v2_expenses SET status='paid', money_from=?, pay_mode=? WHERE id=? AND status='unpaid'")->execute([$from, $mode, $id]);
        return ['ok' => true];
    }

    /** Padam lembut: status 'deleted' (tidak dipapar dan tidak dikira; rekod dan resit kekal untuk audit). */
    public function remove(array $u, int $id): bool
    {
        if ($this->editable($u, $id) === null) return false;
        $this->db->prepare("UPDATE fm_v2_expenses SET status='deleted' WHERE id=?")->execute([$id]);
        return true;
    }

    /** Statistik hari ini dan bulan ini (Pembelian, Perbelanjaan) dalam sen; ikut cawangan pilihan owner. @return array{day:array<string,int>,month:array<string,int>} */
    public function stats(array $u, int $branch = 0): array
    {
        fm_require($u, 'expense.manage');
        $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur'));
        $where = "status <> 'deleted'";
        $p = [];
        if (!FmRepair::canViewAll($u)) { $where .= ' AND branch_id = ?'; $p[] = (int) ($u['branch_id'] ?? 0); }
        elseif ($branch > 0) { $where .= ' AND branch_id = ?'; $p[] = $branch; }
        $out = ['day' => ['purchase' => 0, 'expense' => 0], 'month' => ['purchase' => 0, 'expense' => 0]];
        foreach (['day' => [$now->format('Y-m-d'), $now->format('Y-m-d')], 'month' => [$now->format('Y-m-01'), $now->format('Y-m-t')]] as $k => [$from, $to]) {
            $q = $this->db->prepare("SELECT kind, COALESCE(SUM(amount_sen),0) FROM fm_v2_expenses WHERE $where AND exp_date BETWEEN ? AND ? GROUP BY kind");
            $q->execute([...$p, $from, $to]);
            foreach ($q->fetchAll(PDO::FETCH_NUM) as [$kind, $sum]) if (isset($out[$k][$kind])) $out[$k][$kind] = (int) $sum;
        }
        return $out;
    }

    /** @return array{rows:array<int,array<string,mixed>>,total:int,page:int,pages:int,sum_sen:int} */
    public function page(array $u, string $q = '', int $page = 1, array $f = []): array
    {
        fm_require($u, 'expense.manage');
        $where = "x.status <> 'deleted'";
        $p = [];
        // Penapis owner: cawangan, kategori, julat tarikh (nilai tidak sah diabaikan).
        if (FmRepair::canViewAll($u) && (int) ($f['branch'] ?? 0) > 0) { $where .= ' AND x.branch_id = ?'; $p[] = (int) $f['branch']; }
        if (isset(self::SUPPLIERS[(string) ($f['category'] ?? '')])) { $where .= ' AND x.category = ?'; $p[] = (string) $f['category']; }
        foreach (['from' => '>=', 'to' => '<='] as $k => $op) {
            $d = (string) ($f[$k] ?? '');
            $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $d);
            if ($dt && $dt->format('Y-m-d') === $d) { $where .= " AND x.exp_date $op ?"; $p[] = $d; }
        }
        if (!FmRepair::canViewAll($u)) { $where .= ' AND x.branch_id = ?'; $p[] = (int) ($u['branch_id'] ?? 0); }
        $q = trim($q);
        if ($q !== '') {
            $like = '%' . addcslashes(mb_substr($q, 0, 80), '\\%_') . '%';
            $where .= ' AND (x.ref_no LIKE ? OR x.supplier LIKE ? OR x.category LIKE ? OR x.note LIKE ?)';
            array_push($p, $like, $like, $like, $like);
        }
        $c = $this->db->prepare("SELECT COUNT(*),COALESCE(SUM(x.amount_sen),0) FROM fm_v2_expenses x WHERE $where");
        $c->execute($p);
        [$total, $sum] = array_map('intval', $c->fetch(PDO::FETCH_NUM));
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $s = $this->db->prepare("SELECT x.id,x.kind,x.branch_id,x.exp_date,x.exp_time,x.ref_no,x.category,x.supplier,x.amount_sen,x.status,x.money_from,x.pay_mode,x.note,x.receipt,x.pv_no,b.name AS branch_name FROM fm_v2_expenses x JOIN fm_v2_branches b ON b.id=x.branch_id WHERE $where ORDER BY x.exp_date DESC,x.id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE));
        $s->execute($p);
        return ['rows' => $s->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages, 'sum_sen' => $sum];
    }

    /** @return array{path:string,mime:string}|null */
    public const UNPAID_PER_PAGE = 10;

    /** Senarai belum bayar untuk satu bulan (YYYY-MM; tidak sah = bulan semasa), 10 setiap halaman. Skop cawangan untuk admin. */
    public function unpaidPage(array $u, string $month, int $page, int $branch = 0): array
    {
        fm_require($u, 'expense.manage');
        $tz = new DateTimeZone('Asia/Kuala_Lumpur');
        $m = DateTimeImmutable::createFromFormat('!Y-m', $month, $tz);
        if (!$m || $m->format('Y-m') !== $month) $m = (new DateTimeImmutable('now', $tz))->modify('first day of this month')->setTime(0, 0);
        $from = $m->format('Y-m-d'); $to = $m->modify('last day of this month')->format('Y-m-d');
        $where = "x.status = 'unpaid' AND x.exp_date BETWEEN ? AND ?"; $p = [$from, $to];
        if (FmRepair::canViewAll($u)) { if ($branch > 0) { $where .= ' AND x.branch_id = ?'; $p[] = $branch; } }
        else { $where .= ' AND x.branch_id = ?'; $p[] = (int) ($u['branch_id'] ?? 0); }
        $c = $this->db->prepare("SELECT COUNT(*),COALESCE(SUM(x.amount_sen),0) FROM fm_v2_expenses x WHERE $where");
        $c->execute($p);
        [$total, $sum] = array_map('intval', $c->fetch(PDO::FETCH_NUM));
        $pages = max(1, (int) ceil($total / self::UNPAID_PER_PAGE));
        $page = min(max(1, $page), $pages);
        $s = $this->db->prepare("SELECT x.id,x.kind,x.exp_date,x.exp_time,x.ref_no,x.category,x.supplier,x.amount_sen,x.money_from,x.pay_mode,x.note,b.name AS branch_name FROM fm_v2_expenses x JOIN fm_v2_branches b ON b.id=x.branch_id WHERE $where ORDER BY x.exp_date,x.exp_time,x.id LIMIT " . self::UNPAID_PER_PAGE . ' OFFSET ' . (($page - 1) * self::UNPAID_PER_PAGE));
        $s->execute($p);
        return ['rows' => $s->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages, 'sum_sen' => $sum, 'month' => $m->format('Y-m'), 'prev' => $m->modify('-1 month')->format('Y-m'), 'next' => $m->modify('+1 month')->format('Y-m')];
    }

    /** Senarai PV yang sudah disimpan (rekod ada pv_no), 10 setiap halaman, carian PV/pembekal/rujukan. */
    public function pvPage(array $u, string $q, int $page, string $month = ''): array
    {
        fm_require($u, 'expense.manage');
        $tz = new DateTimeZone('Asia/Kuala_Lumpur');
        $m = DateTimeImmutable::createFromFormat('!Y-m', $month, $tz);
        if (!$m || $m->format('Y-m') !== $month) $m = (new DateTimeImmutable('now', $tz))->modify('first day of this month')->setTime(0, 0);
        $where = "x.status <> 'deleted' AND x.pv_no IS NOT NULL AND x.pv_no <> '' AND x.exp_date BETWEEN ? AND ?"; $p = [$m->format('Y-m-d'), $m->modify('last day of this month')->format('Y-m-d')];
        if (!FmRepair::canViewAll($u)) { $where .= ' AND x.branch_id = ?'; $p[] = (int) ($u['branch_id'] ?? 0); }
        $q = trim($q);
        if ($q !== '') { $like = '%' . addcslashes(mb_substr($q, 0, 80), '\\%_') . '%'; $where .= ' AND (x.pv_no LIKE ? OR x.supplier LIKE ? OR x.ref_no LIKE ?)'; array_push($p, $like, $like, $like); }
        $c = $this->db->prepare("SELECT COUNT(*),COALESCE(SUM(x.amount_sen),0) FROM fm_v2_expenses x WHERE $where");
        $c->execute($p);
        [$total, $sum] = array_map('intval', $c->fetch(PDO::FETCH_NUM));
        $pages = max(1, (int) ceil($total / self::UNPAID_PER_PAGE));
        $page = min(max(1, $page), $pages);
        $s = $this->db->prepare("SELECT x.id,x.exp_date,x.ref_no,x.category,x.supplier,x.amount_sen,x.pay_mode,x.pv_no,b.name AS branch_name FROM fm_v2_expenses x JOIN fm_v2_branches b ON b.id=x.branch_id WHERE $where ORDER BY x.exp_date DESC,x.id DESC LIMIT " . self::UNPAID_PER_PAGE . ' OFFSET ' . (($page - 1) * self::UNPAID_PER_PAGE));
        $s->execute($p);
        return ['rows' => $s->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages, 'sum_sen' => $sum, 'month' => $m->format('Y-m'), 'prev' => $m->modify('-1 month')->format('Y-m'), 'next' => $m->modify('+1 month')->format('Y-m')];
    }

    /**
     * Tandakan banyak rekod belum bayar sebagai dibayar (owner). Guna Wang dari / Cara bayaran pada rekod; jika kosong guna nilai dialog.
     * @param list<int> $ids
     * @return array{paid:int,skipped:int}
     */
    public function markPaidMany(array $u, array $ids, string $from = '', string $mode = ''): array
    {
        fm_require($u, 'expense.manage');
        if (!FmRepair::canViewAll($u)) throw new FmForbidden('expense.owner');
        $paid = $skipped = 0;
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $i): bool => $i > 0))), 0, 200);
        $sel = $this->db->prepare("SELECT money_from,pay_mode FROM fm_v2_expenses WHERE id = ? AND status = 'unpaid'");
        $upd = $this->db->prepare("UPDATE fm_v2_expenses SET status='paid',money_from=?,pay_mode=? WHERE id=? AND status='unpaid'");
        foreach ($ids as $id) {
            $sel->execute([$id]);
            $r = $sel->fetch();
            if (!$r) { $skipped++; continue; }
            $mf = (string) $r['money_from'] !== '' || !in_array($from, self::MONEY_FROM, true) ? (string) $r['money_from'] : $from;
            $pm = (string) $r['pay_mode'] !== '' || !in_array($mode, self::PAY_MODES, true) ? (string) $r['pay_mode'] : $mode;
            $upd->execute([$mf, $pm, $id]);
            $paid += $upd->rowCount();
        }
        return ['paid' => $paid, 'skipped' => $skipped];
    }

    /** Simpan nombor Payment Voucher pada rekod (owner sahaja). Kosong = auto PV-00042. */
    public function savePv(array $u, int $id, string $pvNo): array
    {
        $r = $this->editable($u, $id);
        if ($r === null) return ['ok' => false, 'error' => 'Rekod tidak ditemui.'];
        $pvNo = trim($pvNo);
        if ($pvNo === '') $pvNo = 'PV-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 \/\-]{0,19}$/', $pvNo)) return ['ok' => false, 'error' => 'No. PV tidak sah (maks 20 aksara: huruf, nombor, - atau /).'];
        $this->db->prepare('UPDATE fm_v2_expenses SET pv_no=? WHERE id=?')->execute([$pvNo, $id]);
        return ['ok' => true, 'pv_no' => $pvNo];
    }

    /** Data Payment Voucher untuk satu rekod (skop cawangan; rekod dipadam tidak dijana). */
    public function voucher(array $u, int $id): ?array
    {
        fm_require($u, 'expense.manage');
        $s = $this->db->prepare("SELECT x.*,b.name AS branch_name FROM fm_v2_expenses x JOIN fm_v2_branches b ON b.id=x.branch_id WHERE x.id = ? AND x.status <> 'deleted'");
        $s->execute([$id]);
        $r = $s->fetch();
        if (!$r) return null;
        if (!FmRepair::canViewAll($u) && (int) $r['branch_id'] !== (int) ($u['branch_id'] ?? 0)) return null;
        return $r;
    }

    /** Jumlah dalam perkataan Inggeris, contoh 9250 sen -> "Ninety Two Ringgit And Fifty Sen Only". */
    public static function words(int $sen): string
    {
        $o = ['Zero','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
        $t = [2 => 'Twenty', 3 => 'Thirty', 4 => 'Forty', 5 => 'Fifty', 6 => 'Sixty', 7 => 'Seventy', 8 => 'Eighty', 9 => 'Ninety'];
        $below = static function (int $n) use ($o, $t): string {
            $h = '';
            if ($n >= 100) { $h = $o[intdiv($n, 100)] . ' Hundred'; $n %= 100; if ($n === 0) return $h; $h .= ' '; }
            if ($n < 20) return $h . $o[$n];
            return $h . $t[intdiv($n, 10)] . ($n % 10 ? ' ' . $o[$n % 10] : '');
        };
        $conv = static function (int $n) use ($below, $o): string {
            if ($n === 0) return $o[0];
            $out = [];
            foreach ([1000000000 => 'Billion', 1000000 => 'Million', 1000 => 'Thousand'] as $d => $name) {
                if ($n >= $d) { $out[] = $below(intdiv($n, $d)) . ' ' . $name; $n %= $d; }
            }
            if ($n > 0) $out[] = $below($n);
            return implode(' ', $out);
        };
        $rm = intdiv($sen, 100); $c = $sen % 100;
        return trim(($rm > 0 || $c === 0 ? $conv($rm) . ' Ringgit' : '') . ($c > 0 ? ($rm > 0 ? ' And ' : '') . $conv($c) . ' Sen' : '')) . ' Only';
    }

    public function receiptFile(array $u, int $id): ?array
    {
        fm_require($u, 'expense.manage');
        $s = $this->db->prepare("SELECT branch_id,receipt FROM fm_v2_expenses WHERE id = ? AND status <> 'deleted'");
        $s->execute([$id]);
        $r = $s->fetch();
        if (!$r || (string) $r['receipt'] === '') return null;
        if (!FmRepair::canViewAll($u) && (int) $r['branch_id'] !== (int) ($u['branch_id'] ?? 0)) return null;
        $name = (string) $r['receipt'];
        if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|pdf)$/', $name, $m)) return null;
        $path = self::dir() . '/' . $name;
        if (!is_file($path) || is_link($path)) return null;
        return ['path' => $path, 'mime' => array_search($m[1], self::TYPES, true) ?: 'application/octet-stream'];
    }
}

/** V2.180 Cash Deposit kaunter: deposit tunai jualan harian ikut cawangan akaun kaunter (satu rekod sehari). Resit bank + CDM disimpan luar public. */
final class FmCashDeposits
{
    public const NOTE_MAX = 255;
    public const PER_PAGE = 15;
    public const MAX_BACK_DAYS = 120;
    public const KINDS = ['bank' => 'bank_receipt', 'cdm' => 'cdm_receipt'];

    public function __construct(private PDO $db) {}

    public static function dir(): string
    {
        return (defined('FM_RUNTIME_DIR') ? FM_RUNTIME_DIR : dirname(__DIR__) . '/private') . '/uploads/cash-deposits';
    }
    /** Hanya akaun kaunter yang ada cawangan. */
    public static function allowed(array $u): bool { return fm_is_counter($u) && (int) ($u['branch_id'] ?? 0) > 0 && (int) ($u['active'] ?? 0) === 1; }
    private static function must(array $u): int
    {
        if (!self::allowed($u)) throw new FmForbidden('cash.deposit');
        return (int) $u['branch_id'];
    }
    public static function validDate(string $d, int $maxDays = self::MAX_BACK_DAYS): bool
    {
        $x = DateTimeImmutable::createFromFormat('!Y-m-d', $d);
        return $x !== false && $x->format('Y-m-d') === $d && $d <= date('Y-m-d') && $d >= date('Y-m-d', strtotime('-' . $maxDays . ' days'));
    }
    public const OWNER_BACK_DAYS = 400;
    public const OWNER_PER_PAGE = 10;
    public static function isOwner(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'admin'], true) && (int) ($u['active'] ?? 0) === 1; } // V2.357: Management setara owner (Cash Deposit / Cash Harian)
    /** V2.357: Management boleh lihat dan tambah rekod baharu, tetapi tidak edit rekod sedia ada. */
    public static function realOwner(array $u): bool { return in_array($u['role'] ?? '', ['owner', 'admin'], true) && (int) ($u['active'] ?? 0) === 1; } // V2.360: Management boleh edit rekod sedia ada
    /** Kaunter atau owner boleh mengakses halaman/fail. */
    public static function canView(array $u): bool { return self::allowed($u) || self::isOwner($u); }
    /** Cawangan skop: kaunter = cawangan sendiri; owner = null (semua). */
    private static function scope(array $u): ?int
    {
        if (self::isOwner($u)) return null;
        return self::must($u);
    }
    public function branchName(array $u): string
    {
        $q = $this->db->prepare('SELECT name FROM fm_v2_branches WHERE id = ?');
        $q->execute([(int) ($u['branch_id'] ?? 0)]);
        return (string) ($q->fetchColumn() ?: '');
    }
    /** Jualan tunai sistem (tiket repair + Opay, tolak refund tunai) untuk satu hari cawangan. Sekadar panduan. */
    public function systemCash(array $u, string $date): int { return $this->sysFor(self::must($u), $date); }
    private function sysFor(int $b, string $date): int
    {
        $q = $this->db->prepare("SELECT COALESCE(SUM(CASE WHEN p.type = 'refund' THEN -p.amount_sen ELSE p.amount_sen END), 0) FROM fm_v2_repair_payments p JOIN fm_v2_repairs r ON r.id = p.repair_id WHERE r.branch_id = ? AND p.method = 'cash' AND DATE(p.created_at) = ?");
        $q->execute([$b, $date]);
        $a = (int) $q->fetchColumn();
        $q = $this->db->prepare("SELECT COALESCE(SUM(CASE WHEN p.type = 'refund' THEN -p.amount_sen ELSE p.amount_sen END), 0) FROM fm_v2_sale_payments p JOIN fm_v2_sales s ON s.id = p.sale_id WHERE s.branch_id = ? AND p.method = 'cash' AND DATE(p.created_at) = ?");
        $q->execute([$b, $date]);
        return max(0, $a + (int) $q->fetchColumn());
    }
    /**
     * V2.182 Cash Harian (owner): jualan tunai setiap cawangan pada satu hari + deposit (cash in hand) + beza.
     * Servis = bayaran tunai tiket biasa, Waranti = tiket waranti, Opay = jualan tunai, Refund = refund tunai,
     * Belanja = rekod dibayar dari "Tunai kaunter", Cash in hand = deposit + baki dari Cash Deposit.
     * @return array{date:string,rows:list<array<string,mixed>>,tot:array<string,int>}
     */
    public function daily(array $u, string $date): array
    {
        if (!self::isOwner($u)) throw new FmForbidden('cash.deposit');
        if (!self::validDate($date, self::OWNER_BACK_DAYS)) $date = date('Y-m-d');
        $g = static function (PDO $db, string $sql, string $date): array {
            $q = $db->prepare($sql);
            $q->execute([$date]);
            $o = [];
            foreach ($q->fetchAll(PDO::FETCH_NUM) as $x) $o[(int) $x[0]] = (int) $x[1];
            return $o;
        };
        $rp = "FROM fm_v2_repair_payments p JOIN fm_v2_repairs r ON r.id = p.repair_id WHERE p.method = 'cash' AND DATE(p.created_at) = ? ";
        $sv = $g($this->db, "SELECT r.branch_id, COALESCE(SUM(p.amount_sen),0) $rp AND p.type <> 'refund' AND r.kind <> 'warranty' GROUP BY r.branch_id", $date);
        $wr = $g($this->db, "SELECT r.branch_id, COALESCE(SUM(p.amount_sen),0) $rp AND p.type <> 'refund' AND r.kind = 'warranty' GROUP BY r.branch_id", $date);
        $rfr = $g($this->db, "SELECT r.branch_id, COALESCE(SUM(p.amount_sen),0) $rp AND p.type = 'refund' GROUP BY r.branch_id", $date);
        $sp = "FROM fm_v2_sale_payments p JOIN fm_v2_sales s ON s.id = p.sale_id WHERE p.method = 'cash' AND DATE(p.created_at) = ? ";
        $op = $g($this->db, "SELECT s.branch_id, COALESCE(SUM(p.amount_sen),0) $sp AND p.type <> 'refund' GROUP BY s.branch_id", $date);
        $rfs = $g($this->db, "SELECT s.branch_id, COALESCE(SUM(p.amount_sen),0) $sp AND p.type = 'refund' GROUP BY s.branch_id", $date);
        $ex = $g($this->db, "SELECT branch_id, COALESCE(SUM(amount_sen),0) FROM fm_v2_expenses WHERE exp_date = ? AND status = 'paid' AND money_from = 'Tunai kaunter' GROUP BY branch_id", $date);
        $cs = $g($this->db, "SELECT branch_id, deposit_sen + balance_sen FROM fm_v2_cash_deposits WHERE sales_date = ?", $date);
        $dq = $this->db->prepare('SELECT id,branch_id,deposit_sen,balance_sen,note,bank_receipt,cdm_receipt FROM fm_v2_cash_deposits WHERE sales_date = ?');
        $dq->execute([$date]);
        $dep = [];
        foreach ($dq->fetchAll() as $x) $dep[(int) $x['branch_id']] = $x;
        $rows = [];
        $tot = ['sv' => 0, 'w' => 0, 'o' => 0, 'rf' => 0, 'ex' => 0, 'net' => 0, 'cash' => 0, 'diff' => 0, 'bad' => 0];
        foreach ($this->branches() as $b) {
            $id = (int) $b['id'];
            if (strcasecmp((string) $b['name'], 'Management') === 0) continue;
            $r = ['id' => $id, 'dep' => $dep[$id] ?? null, 'name' => (string) $b['name'], 'sv' => $sv[$id] ?? 0, 'w' => $wr[$id] ?? 0, 'o' => $op[$id] ?? 0, 'rf' => ($rfr[$id] ?? 0) + ($rfs[$id] ?? 0), 'ex' => $ex[$id] ?? 0, 'cash' => $cs[$id] ?? 0, 'has' => isset($cs[$id])];
            $r['net'] = $r['sv'] + $r['w'] + $r['o'] - $r['rf'] - $r['ex'];
            $r['diff'] = $r['cash'] - $r['net'];
            foreach (['sv', 'w', 'o', 'rf', 'ex', 'net', 'cash', 'diff'] as $k) $tot[$k] += $r[$k];
            if ($r['diff'] < 0) $tot['bad']++;
            $rows[] = $r;
        }
        return ['date' => $date, 'rows' => $rows, 'tot' => $tot];
    }
    /**
     * V2.182.3 Cash Harian mod edit: simpan jumlah deposit setiap cawangan untuk satu tarikh. Kosong atau tidak berubah = langkau;
     * baki, nota dan gambar rekod sedia ada dikekalkan. @param array<mixed> $dep branch_id => jumlah (RM)
     * @return array{date:string,saved:int,errors:list<string>}
     */
    public function dailySave(array $u, string $date, array $dep): array
    {
        if (!self::isOwner($u)) throw new FmForbidden('cash.deposit');
        $date = self::validDate($date, self::OWNER_BACK_DAYS) ? $date : date('Y-m-d');
        $saved = 0;
        $errors = [];
        foreach ($this->branches() as $b) {
            if (strcasecmp((string) $b['name'], 'Management') === 0) continue;
            $id = (int) $b['id'];
            $raw = isset($dep[$id]) && is_string($dep[$id]) ? trim($dep[$id]) : '';
            if ($raw === '') continue;
            $ex = $this->findIn($id, $date);
            if ($ex !== null && !self::realOwner($u)) { $errors[] = $b['name'] . ': rekod sedia ada tidak boleh diedit oleh Management'; continue; }
            $new = FmExpenses::senFrom(str_replace(',', '', $raw));
            if ($new === null) { $errors[] = $b['name'] . ': jumlah tidak sah'; continue; }
            if ($ex !== null && (int) $ex['deposit_sen'] === $new) continue;
            $res = $this->ownerSave($u, ['branch_id' => (string) $id, 'sales_date' => $date, 'deposit' => number_format($new / 100, 2, '.', ''), 'balance' => $ex ? number_format((int) $ex['balance_sen'] / 100, 2, '.', '') : '0', 'note' => $ex ? (string) $ex['note'] : ''], []);
            if ($res['ok']) $saved++; else $errors[] = $b['name'] . ': ' . (string) (reset($res['errors']) ?: 'gagal');
        }
        return ['date' => $date, 'saved' => $saved, 'errors' => $errors];
    }
    /**
     * V2.183 Laporan tahunan (owner): jumlah deposit (Cash Deposit) dan jumlah jualan (bayaran repair + Opay tolak refund, semua kaedah)
     * setiap cawangan mengikut bulan. @return array{year:int,rows:list<array<string,mixed>>,tdep:list<int>,tsale:list<int>}
     */
    public function yearly(array $u, int $year): array
    {
        if (!self::isOwner($u)) throw new FmForbidden('cash.deposit');
        $cur = (int) date('Y');
        if ($year < 2020 || $year > $cur) $year = $cur;
        $from = sprintf('%04d-01-01', $year);
        $to = sprintf('%04d-01-01', $year + 1);
        $g = function (string $sql) use ($from, $to): array {
            $q = $this->db->prepare($sql);
            $q->execute([$from, $to]);
            $o = [];
            foreach ($q->fetchAll(PDO::FETCH_NUM) as $x) $o[(int) $x[0]][(int) $x[1]] = ($o[(int) $x[0]][(int) $x[1]] ?? 0) + (int) $x[2];
            return $o;
        };
        $dep = $g('SELECT branch_id, MONTH(sales_date), SUM(deposit_sen) FROM fm_v2_cash_deposits WHERE sales_date >= ? AND sales_date < ? GROUP BY branch_id, MONTH(sales_date)');
        $amt = "SUM(CASE WHEN p.type = 'refund' THEN -p.amount_sen ELSE p.amount_sen END)";
        $rs = $g("SELECT r.branch_id, MONTH(p.created_at), $amt FROM fm_v2_repair_payments p JOIN fm_v2_repairs r ON r.id = p.repair_id WHERE p.created_at >= ? AND p.created_at < ? GROUP BY r.branch_id, MONTH(p.created_at)");
        $ss = $g("SELECT s.branch_id, MONTH(p.created_at), $amt FROM fm_v2_sale_payments p JOIN fm_v2_sales s ON s.id = p.sale_id WHERE p.created_at >= ? AND p.created_at < ? GROUP BY s.branch_id, MONTH(p.created_at)");
        $rows = [];
        $tdep = array_fill(1, 12, 0);
        $tsale = array_fill(1, 12, 0);
        foreach ($this->branches() as $b) {
            if (strcasecmp((string) $b['name'], 'Management') === 0) continue;
            $id = (int) $b['id'];
            $r = ['name' => (string) $b['name'], 'dep' => [], 'sale' => []];
            for ($m = 1; $m <= 12; $m++) {
                $r['dep'][$m] = $dep[$id][$m] ?? 0;
                $r['sale'][$m] = ($rs[$id][$m] ?? 0) + ($ss[$id][$m] ?? 0);
                $tdep[$m] += $r['dep'][$m];
                $tsale[$m] += $r['sale'][$m];
            }
            $rows[] = $r;
        }
        return ['year' => $year, 'rows' => $rows, 'tdep' => $tdep, 'tsale' => $tsale];
    }
    /** Jalur tarikh: 7 hari terakhir (lama ke baru) dengan penanda sudah/belum deposit. @return array<int,array{date:string,done:bool}> */
    public function strip(array $u, string $end): array
    {
        $b = self::must($u);
        $from = date('Y-m-d', strtotime($end . ' -6 days'));
        $q = $this->db->prepare('SELECT sales_date FROM fm_v2_cash_deposits WHERE branch_id = ? AND sales_date BETWEEN ? AND ?');
        $q->execute([$b, $from, $end]);
        $done = array_flip(array_map('strval', $q->fetchAll(PDO::FETCH_COLUMN)));
        $out = [];
        for ($i = 6; $i >= 0; $i--) { $d = date('Y-m-d', strtotime($end . " -$i days")); $out[] = ['date' => $d, 'done' => isset($done[$d])]; }
        return $out;
    }
    /** @return array<string,mixed>|null */
    public function find(array $u, string $date): ?array { return $this->findIn(self::must($u), $date); }
    public function findIn(int $b, string $date): ?array
    {
        $q = $this->db->prepare('SELECT id,sales_date,deposit_sen,balance_sen,note,bank_receipt,cdm_receipt,created_at,updated_at FROM fm_v2_cash_deposits WHERE branch_id = ? AND sales_date = ?');
        $q->execute([$b, $date]);
        return $q->fetch() ?: null;
    }
    /** @return array<int,array<string,mixed>> */
    public function recent(array $u, int $limit = self::PER_PAGE): array
    {
        $b = self::must($u);
        $q = $this->db->prepare('SELECT id,sales_date,deposit_sen,balance_sen,note,bank_receipt,cdm_receipt FROM fm_v2_cash_deposits WHERE branch_id = ? ORDER BY sales_date DESC, id DESC LIMIT ' . max(1, min(60, $limit)));
        $q->execute([$b]);
        return $q->fetchAll();
    }
    /** Simpan (tambah atau kemas kini rekod hari itu). @return array{ok:bool,errors:array<string,string>,date:string} */
    public function save(array $u, array $in, array $files): array { return $this->saveFor($u, self::must($u), $in, $files, self::MAX_BACK_DAYS); }
    /** Owner: simpan untuk cawangan pilihan (cawangan jualan aktif sahaja). */
    public function ownerSave(array $u, array $in, array $files): array
    {
        if (!self::isOwner($u)) throw new FmForbidden('cash.deposit');
        $bid = isset($in['branch_id']) && is_string($in['branch_id']) && ctype_digit($in['branch_id']) ? (int) $in['branch_id'] : 0;
        $ok = false;
        foreach ($this->branches() as $br) if ((int) $br['id'] === $bid) $ok = true;
        if (!$ok) return ['ok' => false, 'errors' => ['branch_id' => 'Pilih cawangan.'], 'date' => (string) ($in['sales_date'] ?? '')];
        if (!self::realOwner($u) && $this->findIn($bid, is_string($in['sales_date'] ?? null) ? trim($in['sales_date']) : '') !== null) return ['ok' => false, 'errors' => ['sales_date' => 'Rekod tarikh ini sudah ada; Management tidak boleh mengedit.'], 'date' => (string) ($in['sales_date'] ?? '')];
        return $this->saveFor($u, $bid, $in, $files, self::OWNER_BACK_DAYS);
    }
    /** @return array<int,array{id:mixed,name:mixed}> cawangan jualan aktif (tanpa Stor Utama) */
    public function branches(): array
    {
        $q = $this->db->prepare('SELECT id,name FROM fm_v2_branches WHERE active = 1 AND name <> ? ORDER BY name');
        $q->execute([FmParts::STORE_NAME]);
        return $q->fetchAll();
    }
    private function saveFor(array $u, int $b, array $in, array $files, int $maxDays): array
    {
        $s = static fn (string $k, int $max): string => mb_substr(trim(is_string($in[$k] ?? null) ? $in[$k] : ''), 0, $max);
        $e = [];
        $date = $s('sales_date', 10);
        if (!self::validDate($date, $maxDays)) $e['sales_date'] = 'Tarikh tidak sah (maks ' . $maxDays . ' hari lepas, tiada tarikh akan datang).';
        $dep = FmExpenses::senFrom($s('deposit', 14));
        if ($dep === null) $e['deposit'] = 'Masukkan jumlah deposit (RM), cth. 2430.00.';
        $balRaw = str_replace(',', '', $s('balance', 14));
        $bal = 0;
        if ($balRaw !== '' && $balRaw !== '0' && $balRaw !== '0.00') { $bal = FmExpenses::senFrom($balRaw) ?? -1; if ($bal < 0) { $e['balance'] = 'Baki tidak sah.'; $bal = 0; } }
        $note = $s('note', self::NOTE_MAX);
        $names = ['bank' => null, 'cdm' => null];
        foreach (self::KINDS as $k => $col) {
            $f = $files[$k] ?? null;
            $f = is_array($f) && is_int($f['error'] ?? null) && is_string($f['tmp_name'] ?? null) ? $f : null;
            $r = FmExpenses::storeReceipt($f, self::dir());
            if ($r['error'] !== null) $e[$k] = $r['error'];
            $names[$k] = $r['name'];
        }
        $existing = $e || !self::validDate($date, $maxDays) ? null : $this->findIn($b, $date);
        if ($e) { foreach ($names as $n) if ($n !== null) @unlink(self::dir() . '/' . $n); return ['ok' => false, 'errors' => $e, 'date' => $date]; }
        if ($existing === null) {
            $this->db->prepare('INSERT INTO fm_v2_cash_deposits (branch_id,sales_date,deposit_sen,balance_sen,note,bank_receipt,cdm_receipt,created_by) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$b, $date, $dep, $bal, $note, $names['bank'], $names['cdm'], (int) $u['id']]);
        } else {
            $this->db->prepare('UPDATE fm_v2_cash_deposits SET deposit_sen=?,balance_sen=?,note=?,bank_receipt=COALESCE(?,bank_receipt),cdm_receipt=COALESCE(?,cdm_receipt),updated_at=CURRENT_TIMESTAMP WHERE id=? AND branch_id=?')
                ->execute([$dep, $bal, $note, $names['bank'], $names['cdm'], (int) $existing['id'], $b]);
            foreach (self::KINDS as $k => $col) {
                $old = (string) ($existing[$col] ?? '');
                if ($names[$k] !== null && $old !== '' && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|pdf)$/', $old)) @unlink(self::dir() . '/' . $old);
            }
        }
        return ['ok' => true, 'errors' => [], 'date' => $date];
    }
    /** Muat naik gambar yang belum ada (resit / CDM) pada rekod sedia ada. Gambar sedia ada tidak diganti. @return array{ok:bool,error:string} */
    public function attach(array $u, int $id, array $files): array
    {
        $sc = self::scope($u);
        $q = $this->db->prepare('SELECT id,branch_id,bank_receipt,cdm_receipt FROM fm_v2_cash_deposits WHERE id = ?');
        $q->execute([$id]);
        $row = $q->fetch();
        if ($row && $sc !== null && (int) $row['branch_id'] !== $sc) $row = false;
        $b = $row ? (int) $row['branch_id'] : 0;
        if (!$row) return ['ok' => false, 'error' => 'Rekod tidak dijumpai.'];
        $stored = [];
        $err = '';
        foreach (self::KINDS as $k => $col) {
            if ((string) ($row[$col] ?? '') !== '') continue; // sudah ada: tidak diganti di sini
            $f = $files[$k] ?? null;
            $f = is_array($f) && is_int($f['error'] ?? null) && is_string($f['tmp_name'] ?? null) ? $f : null;
            $r = FmExpenses::storeReceipt($f, self::dir());
            if ($r['error'] !== null) { $err = $r['error']; break; }
            if ($r['name'] !== null) $stored[$col] = $r['name'];
        }
        if ($err === '' && !$stored) $err = 'Pilih gambar untuk dimuat naik.';
        if ($err !== '') { foreach ($stored as $n) @unlink(self::dir() . '/' . $n); return ['ok' => false, 'error' => $err]; }
        foreach ($stored as $col => $name) {
            $this->db->prepare("UPDATE fm_v2_cash_deposits SET $col = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND branch_id = ? AND ($col IS NULL OR $col = '')")->execute([$name, $id, $b]);
        }
        return ['ok' => true, 'error' => ''];
    }
    /** Owner: senarai semua cawangan (tapis cawangan + bulan), berhalaman. @return array{rows:array<int,array<string,mixed>>,total:int,page:int,pages:int,sum:int} */
    public function ownerPage(array $u, int $branch, string $month, int $page): array
    {
        if (!self::isOwner($u)) throw new FmForbidden('cash.deposit');
        $w = ['1=1']; $a = [];
        if ($branch > 0) { $w[] = 'd.branch_id = ?'; $a[] = $branch; }
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) { $w[] = "DATE_FORMAT(d.sales_date,'%Y-%m') = ?"; $a[] = $month; }
        $where = implode(' AND ', $w);
        $q = $this->db->prepare("SELECT COUNT(*), COALESCE(SUM(d.deposit_sen),0) FROM fm_v2_cash_deposits d WHERE $where");
        $q->execute($a);
        [$total, $sum] = array_map('intval', $q->fetch(PDO::FETCH_NUM));
        $pages = max(1, (int) ceil($total / self::OWNER_PER_PAGE));
        $page = max(1, min($pages, $page));
        $q = $this->db->prepare("SELECT d.id,d.branch_id,d.sales_date,d.deposit_sen,d.balance_sen,d.note,d.bank_receipt,d.cdm_receipt,b.name AS branch_name FROM fm_v2_cash_deposits d JOIN fm_v2_branches b ON b.id = d.branch_id WHERE $where ORDER BY d.sales_date DESC, d.id DESC LIMIT " . self::OWNER_PER_PAGE . ' OFFSET ' . (($page - 1) * self::OWNER_PER_PAGE));
        $q->execute($a);
        $rows = $q->fetchAll();
        foreach ($rows as $i => $r) $rows[$i]['_sys'] = $this->sysFor((int) $r['branch_id'], (string) $r['sales_date']);
        $sm = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? $month : date('Y-m');
        $st = $this->db->prepare("SELECT branch_id, COALESCE(SUM(deposit_sen),0) FROM fm_v2_cash_deposits WHERE DATE_FORMAT(sales_date,'%Y-%m') = ? GROUP BY branch_id");
        $st->execute([$sm]);
        $by = [];
        foreach ($st->fetchAll(PDO::FETCH_NUM) as $x) $by[(int) $x[0]] = (int) $x[1];
        $stats = [];
        foreach ($this->branches() as $b) $stats[] = ['name' => (string) $b['name'], 'sen' => $by[(int) $b['id']] ?? 0];
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'sum' => $sum, 'stats' => $stats, 'stat_month' => $sm];
    }
    /** Fail resit/CDM (hanya cawangan sendiri). @return array{path:string,mime:string}|null */
    public function file(array $u, int $id, string $kind): ?array
    {
        $sc = self::scope($u);
        if (!isset(self::KINDS[$kind])) return null;
        $col = self::KINDS[$kind];
        $q = $this->db->prepare("SELECT $col FROM fm_v2_cash_deposits WHERE id = ?" . ($sc === null ? '' : ' AND branch_id = ?'));
        $q->execute($sc === null ? [$id] : [$id, $sc]);
        $name = (string) ($q->fetchColumn() ?: '');
        if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|pdf)$/', $name, $m)) return null;
        $path = self::dir() . '/' . $name;
        if (!is_file($path) || is_link($path)) return null;
        $mime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'][$m[1]];
        return ['path' => $path, 'mime' => $mime];
    }
}
