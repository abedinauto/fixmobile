<?php
declare(strict_types=1);
// V2.344 Sebut harga pelanggan. Staf cawangan hantar permintaan; owner dan Management (admin) siapkan sebut harga.
// Akses ini TIDAK membuka suntingan tiket Repair. Staf hanya nampak sebut harga cawangan sendiri.
require_once __DIR__ . '/pos.php';

final class FmQuotations
{
    public const STATUSES = ['request' => 'Permintaan', 'quoted' => 'Sebut harga', 'accepted' => 'Diterima', 'declined' => 'Ditolak', 'cancelled' => 'Dibatalkan'];
    public const PILL = ['request' => 'pending', 'quoted' => 'paid', 'accepted' => 'approved', 'declined' => 'rejected', 'cancelled' => 'cancelled'];
    /** Status yang boleh diubah baris dan harganya oleh owner/Management (perubahan direkod dalam log audit). Dibatalkan dan Dipadam dikunci. */
    public const EDITABLE = ['request', 'quoted', 'accepted', 'declined'];
    public const MAX_LINES = 15;
    public const MAX_SEN = 99999999;

    public function __construct(private PDO $db) {}

    public static function no(array $r): string { return 'SH-' . str_pad((string) (int) $r['id'], 5, '0', STR_PAD_LEFT); }
    public static function active(array $u): bool { return (int) ($u['active'] ?? 0) === 1; }
    /** Owner dan Management menyiapkan sebut harga. */
    public static function canManage(array $u): bool { return self::active($u) && in_array($u['role'] ?? null, ['owner', 'admin'], true); }
    /** Akaun cawangan (kaunter) sahaja di kalangan staf; akaun staf individu tidak mempunyai sebut harga. 'is_counter' diisi oleh halaman daripada fm_is_counter() (pelayan); tiada nilai = ditolak. */
    public static function branchAccount(array $u): bool { return ($u['role'] ?? null) === 'staff' && !empty($u['is_counter']); }
    /** Akaun cawangan, Management dan owner boleh hantar permintaan. */
    public static function canRequest(array $u): bool { return self::active($u) && (in_array($u['role'] ?? null, ['admin', 'owner'], true) || self::branchAccount($u)); }
    public static function canView(array $u): bool { return self::canRequest($u); }

    /** RM (cth "12.50" atau "1,200") kepada sen; null jika tidak sah. */
    public static function sen(string $v): ?int
    {
        $v = str_replace([',', ' ', 'RM', 'rm'], '', trim($v));
        if ($v === '') return 0;
        if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $v)) return null;
        $sen = (int) round(((float) $v) * 100);
        return $sen <= self::MAX_SEN ? $sen : null;
    }
    public static function rm(int $sen): string { return 'RM ' . number_format($sen / 100, 2); }

    /** @return array{ok:bool,errors:array<string,string>,id?:int} */
    public function request(array $u, array $in): array
    {
        if (!self::canRequest($u)) throw new DomainException('Akses ditolak.');
        $err = [];
        $name = trim(preg_replace('/\s+/', ' ', (string) ($in['customer_name'] ?? '')) ?? '');
        $phone = preg_replace('/[^0-9+\-]/', '', (string) ($in['customer_phone'] ?? '')) ?? '';
        $device = trim((string) ($in['device'] ?? ''));
        $need = trim((string) ($in['need'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80 || preg_match('/[\x00-\x1F\x7F]/', $name)) $err['customer_name'] = 'Nama pelanggan 2 hingga 80 aksara diperlukan.';
        if (strlen($phone) > 20 || ($phone !== '' && strlen($phone) < 7)) $err['customer_phone'] = 'No. telefon tidak sah.';
        if (mb_strlen($device) > 120 || preg_match('/[\x00-\x1F\x7F]/', $device)) $err['device'] = 'Model/peranti maksimum 120 aksara.';
        if (mb_strlen($need) < 3 || mb_strlen($need) > 1000) $err['need'] = 'Terangkan keperluan sebut harga (3 hingga 1000 aksara).';
        $branch = self::canManage($u) ? (int) ($in['branch_id'] ?? 0) : (int) ($u['branch_id'] ?? 0);
        $b = $this->db->prepare('SELECT id FROM fm_v2_branches WHERE id = ? AND active = 1');
        $b->execute([$branch]);
        if ($branch <= 0 || $b->fetchColumn() === false) $err['branch_id'] = 'Cawangan tidak sah.';
        if ($err) return ['ok' => false, 'errors' => $err];
        $q = $this->db->prepare("INSERT INTO fm_v2_quotations (branch_id, customer_name, customer_phone, device, need, status, requested_by) VALUES (?,?,?,?,?, 'request', ?)");
        $q->execute([$branch, $name, $phone, $device, $need, (int) $u['id']]);
        $id = (int) $this->db->lastInsertId();
        FmAudit::log($this->db, $u, 'sebutharga', 'minta', 'SH-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT), 'Permintaan sebut harga untuk ' . $name);
        return ['ok' => true, 'errors' => [], 'id' => $id];
    }

    /** @return ?array<string,mixed> Baris mengikut skop: staf hanya cawangan sendiri. */
    public function find(array $u, int $id): ?array
    {
        if (!self::canView($u) || $id <= 0) return null;
        $q = $this->db->prepare('SELECT q.*, b.name AS branch_name, r.username AS requester, i.username AS issuer FROM fm_v2_quotations q JOIN fm_v2_branches b ON b.id = q.branch_id JOIN fm_v2_users r ON r.id = q.requested_by LEFT JOIN fm_v2_users i ON i.id = q.issued_by WHERE q.id = ? AND q.status <> \'deleted\'');
        $q->execute([$id]);
        $r = $q->fetch();
        if (!$r) return null;
        if (!self::canManage($u) && (int) $r['branch_id'] !== (int) ($u['branch_id'] ?? 0)) return null;
        return $r;
    }

    /** @return list<array<string,mixed>> */
    public function items(int $id): array
    {
        $q = $this->db->prepare('SELECT description, qty, unit_price_sen FROM fm_v2_quotation_items WHERE quotation_id = ? ORDER BY id');
        $q->execute([$id]);
        return $q->fetchAll();
    }

    /** @return list<array<string,mixed>> */
    public function list(array $u, string $status = '', string $search = '', int $limit = 100): array
    {
        if (!self::canView($u)) return [];
        $w = ["q.status <> 'deleted'"]; $p = [];
        if (!self::canManage($u)) { $w[] = 'q.branch_id = ?'; $p[] = (int) ($u['branch_id'] ?? 0); }
        if (isset(self::STATUSES[$status])) { $w[] = 'q.status = ?'; $p[] = $status; }
        $search = trim($search);
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $cond = 'q.customer_name LIKE ? OR q.customer_phone LIKE ? OR q.device LIKE ?';
            array_push($p, $like, $like, $like);
            if (preg_match('/^(?:SH-?)?0*(\d{1,12})$/i', $search, $m)) { $cond .= ' OR q.id = ?'; $p[] = (int) $m[1]; }
            $w[] = '(' . $cond . ')';
        }
        $sql = 'SELECT q.*, b.name AS branch_name, r.username AS requester FROM fm_v2_quotations q JOIN fm_v2_branches b ON b.id = q.branch_id JOIN fm_v2_users r ON r.id = q.requested_by' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY q.id DESC LIMIT ' . max(1, min(300, $limit));
        $q = $this->db->prepare($sql);
        $q->execute($p);
        return $q->fetchAll();
    }

    /** @return array{request:int,quoted:int,accepted:int,total:int} */
    public function stats(array $u): array
    {
        $out = ['request' => 0, 'quoted' => 0, 'accepted' => 0, 'total' => 0];
        if (!self::canView($u)) return $out;
        $scope = " WHERE status <> 'deleted'" . (self::canManage($u) ? '' : ' AND branch_id = ' . (int) ($u['branch_id'] ?? 0));
        foreach ($this->db->query('SELECT status, COUNT(*) c FROM fm_v2_quotations' . $scope . ' GROUP BY status')->fetchAll() as $r) {
            $out['total'] += (int) $r['c'];
            if (isset($out[$r['status']])) $out[$r['status']] = (int) $r['c'];
        }
        return $out;
    }

    /**
     * Simpan baris dan (jika $issue) keluarkan sebut harga (owner/Management sahaja). Tanpa $issue, status kekal dan baris boleh kosong.
     * Tidak pernah mengubah kuantiti stok atau harga item.
     * @param array<string,mixed> $in desc[], qty[], price[], discount, valid_days, note
     * @return array{ok:bool,error?:string}
     */
    public function issue(array $u, int $id, array $in, bool $issue = true): array
    {
        if (!self::canManage($u)) throw new DomainException('Akses ditolak.');
        $r = $this->find($u, $id);
        if ($r === null) return ['ok' => false, 'error' => 'Sebut harga tidak dijumpai.'];
        if (!in_array($r['status'], self::EDITABLE, true)) return ['ok' => false, 'error' => 'Sebut harga ini sudah dibatalkan dan tidak boleh diubah.'];
        $desc = is_array($in['desc'] ?? null) ? array_values($in['desc']) : [];
        $qty = is_array($in['qty'] ?? null) ? array_values($in['qty']) : [];
        $price = is_array($in['price'] ?? null) ? array_values($in['price']) : [];
        $lines = []; $total = 0;
        for ($i = 0, $n = min(count($desc), self::MAX_LINES); $i < $n; $i++) {
            $d = trim(is_string($desc[$i] ?? null) ? $desc[$i] : '');
            $qs = trim(is_string($qty[$i] ?? null) ? $qty[$i] : '');
            $ps = trim(is_string($price[$i] ?? null) ? $price[$i] : '');
            if ($d === '' && $ps === '') continue;
            if ($d === '' || mb_strlen($d) > 160 || preg_match('/[\x00-\x1F\x7F]/', $d)) return ['ok' => false, 'error' => 'Baris ' . ($i + 1) . ': huraian 1 hingga 160 aksara diperlukan.'];
            $q = $qs === '' ? 1 : (ctype_digit($qs) ? (int) $qs : 0);
            if ($q < 1 || $q > 999) return ['ok' => false, 'error' => 'Baris ' . ($i + 1) . ': kuantiti 1 hingga 999.'];
            $s = self::sen($ps);
            if ($s === null) return ['ok' => false, 'error' => 'Baris ' . ($i + 1) . ': harga tidak sah.'];
            $lines[] = [$d, $q, $s];
            $total += $q * $s;
        }
        if (!$lines && $issue) return ['ok' => false, 'error' => 'Masukkan sekurang-kurangnya satu item.'];
        $disc = self::sen((string) ($in['discount'] ?? ''));
        if ($disc === null || $disc > $total) return ['ok' => false, 'error' => 'Diskaun tidak sah (tidak boleh melebihi jumlah).'];
        $days = (string) ($in['valid_days'] ?? '7');
        if (!ctype_digit($days) || (int) $days < 1 || (int) $days > 90) return ['ok' => false, 'error' => 'Tempoh sah 1 hingga 90 hari.'];
        $note = trim((string) ($in['note'] ?? ''));
        if (mb_strlen($note) > 500) return ['ok' => false, 'error' => 'Catatan maksimum 500 aksara.'];
        $grand = $total - $disc;
        if ($total > self::MAX_SEN) return ['ok' => false, 'error' => 'Jumlah terlalu besar.'];
        $valid = (new DateTimeImmutable('today'))->modify('+' . (int) $days . ' days')->format('Y-m-d');
        $this->db->beginTransaction();
        try {
            $this->db->prepare('DELETE FROM fm_v2_quotation_items WHERE quotation_id = ?')->execute([$id]);
            $ins = $this->db->prepare('INSERT INTO fm_v2_quotation_items (quotation_id, description, qty, unit_price_sen) VALUES (?,?,?,?)');
            foreach ($lines as [$d, $q, $s]) $ins->execute([$id, $d, $q, $s]);
            $this->db->prepare("UPDATE fm_v2_quotations SET status = ?, issued_by = ?, issued_at = ?, valid_until = ?, discount_sen = ?, total_sen = ?, note = ? WHERE id = ?")->execute([$issue && in_array($r['status'], ['request', 'quoted'], true) ? 'quoted' : $r['status'], (int) $u['id'], date('Y-m-d H:i:s'), $valid, $disc, $grand, $note, $id]);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
        FmAudit::log($this->db, $u, 'sebutharga', $issue && $r['status'] === 'request' ? 'keluar' : 'kemas_kini', self::no($r), ($issue ? 'Sebut harga ' : 'Draf sebut harga ') . self::rm($grand) . ' untuk ' . $r['customer_name'] . (in_array($r['status'], ['accepted', 'declined'], true) ? ' (status ' . strtolower(self::STATUSES[$r['status']]) . ' kekal)' : ''), ['jumlah_sen' => (int) $r['total_sen']], ['jumlah_sen' => $grand]);
        return ['ok' => true];
    }

    /** Cari item stok yang ADA (tersedia > 0) di cawangan sebut harga. @return list<array<string,mixed>> */
    public function searchStock(array $u, int $id, string $q): array
    {
        if (!self::canManage($u)) return [];
        $r = $this->find($u, $id);
        $q = trim($q);
        if ($r === null || $q === '') return [];
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $st = $this->db->prepare('SELECT p.id, it.sku, it.name, it.brand, it.price_sen, ' . FmPos::AVAILABLE_SQL . ' AS available FROM fm_v2_parts p JOIN fm_v2_items it ON it.id = p.item_id
            WHERE p.branch_id = ? AND p.active = 1 AND it.active = 1 AND (it.barcode = ? OR it.sku = ? OR it.name LIKE ? OR it.sku LIKE ? OR it.brand LIKE ?) AND ' . FmPos::AVAILABLE_SQL . ' > 0 ORDER BY it.name LIMIT 20');
        $st->execute([(int) $r['branch_id'], $q, $q, $like, $like, $like]);
        return $st->fetchAll();
    }

    /** Tambah satu baris daripada stok cawangan (kuantiti 1, harga jual item; boleh diedit selepas itu). Stok tidak diubah. @return array{ok:bool,error?:string} */
    public function addItem(array $u, int $id, int $partId): array
    {
        if (!self::canManage($u)) throw new DomainException('Akses ditolak.');
        $r = $this->find($u, $id);
        if ($r === null) return ['ok' => false, 'error' => 'Sebut harga tidak dijumpai.'];
        if (!in_array($r['status'], self::EDITABLE, true)) return ['ok' => false, 'error' => 'Sebut harga ini sudah dibatalkan dan tidak boleh diubah.'];
        $st = $this->db->prepare('SELECT it.name, it.sku, it.price_sen FROM fm_v2_parts p JOIN fm_v2_items it ON it.id = p.item_id WHERE p.id = ? AND p.branch_id = ? AND p.active = 1 AND it.active = 1 AND ' . FmPos::AVAILABLE_SQL . ' > 0');
        $st->execute([$partId, (int) $r['branch_id']]);
        $it = $st->fetch();
        if (!$it) return ['ok' => false, 'error' => 'Item tiada stok tersedia di cawangan ini.'];
        if ((int) $this->db->query('SELECT COUNT(*) FROM fm_v2_quotation_items WHERE quotation_id = ' . (int) $id)->fetchColumn() >= self::MAX_LINES) return ['ok' => false, 'error' => 'Maksimum ' . self::MAX_LINES . ' baris.'];
        $this->db->beginTransaction();
        try {
            $this->db->prepare('INSERT INTO fm_v2_quotation_items (quotation_id, description, qty, unit_price_sen) VALUES (?,?,?,?)')->execute([$id, mb_substr((string) $it['name'], 0, 160), 1, (int) $it['price_sen']]);
            $sum = (int) $this->db->query('SELECT COALESCE(SUM(qty * unit_price_sen), 0) FROM fm_v2_quotation_items WHERE quotation_id = ' . (int) $id)->fetchColumn();
            $disc = min((int) $r['discount_sen'], $sum);
            $this->db->prepare('UPDATE fm_v2_quotations SET discount_sen = ?, total_sen = ? WHERE id = ?')->execute([$disc, $sum - $disc, $id]);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
        FmAudit::log($this->db, $u, 'sebutharga', 'tambah_item', self::no($r), 'Tambah ' . $it['name'] . ' (' . $it['sku'] . ')');
        return ['ok' => true];
    }

    /** Padam sebut harga (owner/Management): rekod kekal sebagai 'deleted' supaya nombor tidak digunakan semula; hilang dari senarai. @return array{ok:bool,error?:string} */
    public function delete(array $u, int $id): array
    {
        if (!self::canManage($u)) throw new DomainException('Akses ditolak.');
        $r = $this->find($u, $id);
        if ($r === null) return ['ok' => false, 'error' => 'Sebut harga tidak dijumpai.'];
        $this->db->prepare("UPDATE fm_v2_quotations SET status = 'deleted' WHERE id = ?")->execute([$id]);
        FmAudit::log($this->db, $u, 'sebutharga', 'padam', self::no($r), 'Padam sebut harga ' . $r['customer_name'] . ' (' . self::rm((int) $r['total_sen']) . ', status ' . strtolower(self::STATUSES[$r['status']] ?? $r['status']) . ')', ['status' => $r['status']], ['status' => 'deleted']);
        return ['ok' => true];
    }

    /** Tutup sebut harga: diterima, ditolak pelanggan atau dibatalkan. @return array{ok:bool,error?:string} */
    public function close(array $u, int $id, string $to): array
    {
        if (!self::canManage($u)) throw new DomainException('Akses ditolak.');
        if (!in_array($to, ['accepted', 'declined', 'cancelled'], true)) return ['ok' => false, 'error' => 'Tindakan tidak sah.'];
        $r = $this->find($u, $id);
        if ($r === null) return ['ok' => false, 'error' => 'Sebut harga tidak dijumpai.'];
        $allowed = $to === 'cancelled' ? ['request', 'quoted'] : ['quoted'];
        if (!in_array($r['status'], $allowed, true)) return ['ok' => false, 'error' => 'Status semasa tidak membenarkan tindakan ini.'];
        $this->db->prepare('UPDATE fm_v2_quotations SET status = ? WHERE id = ?')->execute([$to, $id]);
        FmAudit::log($this->db, $u, 'sebutharga', $to, self::no($r), 'Sebut harga ' . strtolower(self::STATUSES[$to]));
        return ['ok' => true];
    }
}
