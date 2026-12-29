<?php
declare(strict_types=1);
// V2.320 Point pelanggan: kumpul (RM1 = 10 point, had 5,000 setiap transaksi), tebus hadiah barangan (item Pointshop) di cawangan,
// invois dibayar pelanggan dan pengaktifan waranti setahun sendiri. Pelanggan dikenal melalui nombor telefon yang dinormalkan.
// Mata dikira semula (reconcile) daripada bayaran sebenar, jadi bayaran penuh, refund dan pembetulan owner sentiasa konsisten.
// Fail ini sengaja tidak menyebut fail lain semasa dimuat; kelas lain dirujuk hanya ketika dijalankan.

final class FmPoints
{
    public const DEFAULTS = ['per_rm' => 10, 'cap' => 5000, 'expire_months' => 12, 'hold_days' => 7, 'activate_days' => 7];
    public const RULE_LABELS = ['per_rm' => 'Point bagi setiap RM1', 'cap' => 'Had point setiap transaksi', 'expire_months' => 'Point tamat (bulan selepas aktiviti terakhir)',
                                'hold_days' => 'Tebusan tak diambil dibatalkan (hari)', 'activate_days' => 'Had aktifkan waranti (hari selepas bayaran)'];
    public const RULE_MAX = ['per_rm' => 1000, 'cap' => 1000000, 'expire_months' => 120, 'hold_days' => 90, 'activate_days' => 90];
    public const STATUS = ['pending' => 'Menunggu', 'done' => 'Diambil', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan', 'expired' => 'Tamat tempoh'];
    public const MAX_PENDING = 5;
    public const WARRANTY_DAYS = 365;

    public function __construct(private PDO $db) {}

    /** Nombor telefon mudah alih Malaysia: 0XXXXXXXXX (9 hingga 11 digit selepas 0). 60... ditukar kepada 0... */
    public static function normPhone(?string $raw): ?string
    {
        $d = preg_replace('/\D/', '', (string) $raw) ?? '';
        if (str_starts_with($d, '60') && strlen($d) >= 11) {
            $d = '0' . substr($d, 2);
        }
        return preg_match('/^01\d{8,9}$/', $d) === 1 ? $d : null;
    }

    /** Varian padanan SQL bagi satu nombor (0123... dan 60123...). @return array{0:string,1:string} */
    public static function variants(string $phone): array
    {
        return [$phone, '6' . $phone];
    }

    private const PHONE_SQL = "REPLACE(REPLACE(REPLACE(REPLACE(%s, '-', ''), ' ', ''), '+', ''), '.', '')";

    /** Kunci HMAC pautan daftar pada resit (tiada rahsia baharu: diterbitkan daripada konfigurasi peribadi). */
    public static function regKey(string $phone): string
    {
        $secret = (string) (fm_private_config()['password'] ?? '');
        return substr(hash_hmac('sha256', 'fm-point-reg|' . $phone, $secret), 0, 20);
    }

    /** @return array{per_rm:int,cap:int,expire_months:int,hold_days:int,activate_days:int} */
    public function rules(): array
    {
        $r = self::DEFAULTS;
        try {
            $q = $this->db->prepare("SELECT value FROM fm_v2_settings WHERE name = 'point_rules'");
            $q->execute();
            $j = json_decode((string) $q->fetchColumn(), true);
            if (is_array($j)) {
                foreach (self::DEFAULTS as $k => $d) {
                    if (isset($j[$k]) && is_int($j[$k]) && $j[$k] >= 1 && $j[$k] <= self::RULE_MAX[$k]) {
                        $r[$k] = $j[$k];
                    }
                }
            }
        } catch (Throwable) {
        }
        return $r;
    }

    /** Owner sahaja. @return array{ok:bool,error?:string} */
    public function saveRules(array $user, array $in): array
    {
        if (($user['role'] ?? '') !== 'owner') {
            throw new FmForbidden('point.rules');
        }
        $v = [];
        foreach (self::DEFAULTS as $k => $d) {
            $s = is_string($in[$k] ?? null) ? trim($in[$k]) : '';
            if (!ctype_digit($s) || (int) $s < 1 || (int) $s > self::RULE_MAX[$k]) {
                return ['ok' => false, 'error' => self::RULE_LABELS[$k] . ': masukkan nombor 1 hingga ' . self::RULE_MAX[$k] . '.'];
            }
            $v[$k] = (int) $s;
        }
        $this->db->prepare("INSERT INTO fm_v2_settings (name, value) VALUES ('point_rules', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)")->execute([json_encode($v)]);
        return ['ok' => true];
    }

    public static function pointsFor(int $netSen, array $rules): int
    {
        return max(0, min((int) $rules['cap'], intdiv(max(0, $netSen), 100) * (int) $rules['per_rm']));
    }

    /** @return ?array<string,mixed> */
    public function customerByPhone(string $phone): ?array
    {
        $q = $this->db->prepare('SELECT * FROM fm_v2_customers WHERE phone = ?');
        $q->execute([$phone]);
        return $q->fetch() ?: null;
    }

    /** Cipta pelanggan (tanpa kata laluan) jika belum ada. */
    private function ensureCustomer(string $phone, ?string $name): int
    {
        $n = $name !== null ? mb_substr(trim($name), 0, 100) : null;
        $this->db->prepare('INSERT IGNORE INTO fm_v2_customers (phone, name) VALUES (?, ?)')->execute([$phone, $n === '' ? null : $n]);
        $q = $this->db->prepare('SELECT id, name FROM fm_v2_customers WHERE phone = ?');
        $q->execute([$phone]);
        $row = $q->fetch();
        if (($row['name'] ?? null) === null && $n !== null && $n !== '') {
            $this->db->prepare('UPDATE fm_v2_customers SET name = ? WHERE id = ? AND name IS NULL')->execute([$n, (int) $row['id']]);
        }
        return (int) $row['id'];
    }

    // ---------------------------------------------------------------- kumpul point

    /** Kira semula point satu tiket repair: hanya bila dibayar penuh (baki 0); refund menarik balik point. */
    public function reconcileRepair(int $id): void
    {
        $q = $this->db->prepare('SELECT id, branch_id, customer_name, customer_phone, status FROM fm_v2_repairs WHERE id = ?');
        $q->execute([$id]);
        $r = $q->fetch();
        if (!$r) {
            return;
        }
        $sum = (new FmRepair($this->db))->summary($id);
        $full = $r['status'] !== 'cancelled' && $sum['total_sen'] > 0 && $sum['balance_sen'] === 0;
        $this->applyEarn('repair', $id, (int) $r['branch_id'], $r['customer_phone'], $r['customer_name'], $full ? self::pointsFor((int) $sum['paid_sen'], $this->rules()) : 0);
    }

    /** Jualan Opay: dibayar penuh semasa jualan; refund (penuh atau item) mengurangkan point. */
    public function reconcileSale(int $id): void
    {
        $q = $this->db->prepare('SELECT id, branch_id, customer_name, customer_phone, total_sen, status FROM fm_v2_sales WHERE id = ?');
        $q->execute([$id]);
        $s = $q->fetch();
        if (!$s) {
            return;
        }
        $net = 0;
        if ($s['status'] === 'paid') {
            $p = $this->db->prepare("SELECT COALESCE(SUM(amount_sen), 0) FROM fm_v2_sale_payments WHERE sale_id = ? AND type = 'refund'");
            $p->execute([$id]);
            $net = (int) $s['total_sen'] - (int) $p->fetchColumn();
        }
        $this->applyEarn('sale', $id, (int) $s['branch_id'], $s['customer_phone'], $s['customer_name'], self::pointsFor($net, $this->rules()));
    }

    private function applyEarn(string $type, int $sourceId, int $branch, ?string $rawPhone, ?string $name, int $expected): void
    {
        $phone = self::normPhone($rawPhone);
        if ($phone === null) {
            return;
        }
        $cur = $this->db->prepare("SELECT COALESCE(SUM(points), 0) FROM fm_v2_point_ledger WHERE source_type = ? AND source_id = ? AND kind = 'earn'");
        $cur->execute([$type, $sourceId]);
        if ((int) $cur->fetchColumn() === $expected) {
            return;
        }
        $own = !$this->db->inTransaction();
        if ($own) {
            $this->db->beginTransaction();
        }
        try {
            $cid = $this->ensureCustomer($phone, $name);
            $this->db->prepare('SELECT id FROM fm_v2_customers WHERE id = ? FOR UPDATE')->execute([$cid]);
            $cur->execute([$type, $sourceId]);
            $delta = $expected - (int) $cur->fetchColumn();
            if ($delta !== 0) {
                $this->db->prepare("INSERT INTO fm_v2_point_ledger (customer_id, kind, points, source_type, source_id, branch_id, note) VALUES (?, 'earn', ?, ?, ?, ?, ?)")
                    ->execute([$cid, $delta, $type, $sourceId, $branch, $delta > 0 ? ($expected === $delta ? 'Bayaran penuh' : 'Pelarasan bayaran') : 'Ditarik balik (refund/pembetulan)']);
            }
            if ($own) {
                $this->db->commit();
            }
        } catch (Throwable $e) {
            if ($own && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /** Panggilan selamat daripada modul lain: kegagalan point tidak boleh menghalang jualan/bayaran. */
    public static function touch(PDO $db, string $type, int $id): void
    {
        try {
            $p = new self($db);
            $type === 'repair' ? $p->reconcileRepair($id) : $p->reconcileSale($id);
        } catch (Throwable $e) {
            error_log('Fix Mobile point reconcile gagal: ' . $e::class);
        }
    }

    /** Semak semula rekod terkini (dipanggil paling kerap sekali setiap 10 minit setiap sesi staf). */
    public function sweep(int $days = 45): int
    {
        $n = 0;
        $q = $this->db->prepare('SELECT id FROM fm_v2_repairs WHERE updated_at >= ? AND customer_phone <> \'\' ORDER BY id DESC LIMIT 400');
        $q->execute([date('Y-m-d H:i:s', time() - $days * 86400)]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $this->reconcileRepair((int) $id);
            $n++;
        }
        $q = $this->db->prepare('SELECT id FROM fm_v2_sales WHERE created_at >= ? AND customer_phone IS NOT NULL ORDER BY id DESC LIMIT 400');
        $q->execute([date('Y-m-d H:i:s', time() - $days * 86400)]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $this->reconcileSale((int) $id);
            $n++;
        }
        $this->expirePending();
        return $n;
    }

    /** Semak semua tiket dan jualan satu nombor (apabila pelanggan log masuk). */
    public function reconcilePhone(string $phone): void
    {
        [$a, $b] = self::variants($phone);
        $q = $this->db->prepare('SELECT id FROM fm_v2_repairs WHERE ' . sprintf(self::PHONE_SQL, 'customer_phone') . ' IN (?, ?) ORDER BY id DESC LIMIT 200');
        $q->execute([$a, $b]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $this->reconcileRepair((int) $id);
        }
        $q = $this->db->prepare('SELECT id FROM fm_v2_sales WHERE ' . sprintf(self::PHONE_SQL, 'customer_phone') . ' IN (?, ?) ORDER BY id DESC LIMIT 200');
        $q->execute([$a, $b]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $this->reconcileSale((int) $id);
        }
    }

    // ---------------------------------------------------------------- baki, tamat tempoh

    /** Aktiviti terakhir yang memanjangkan tempoh: kutipan point atau baki import lama. */
    private function lastActivity(int $cid): ?string
    {
        $q = $this->db->prepare("SELECT MAX(created_at) FROM fm_v2_point_ledger WHERE customer_id = ? AND ((kind = 'earn' AND points > 0) OR kind = 'legacy')");
        $q->execute([$cid]);
        $v = $q->fetchColumn();
        return is_string($v) ? $v : null;
    }

    private function heldPoints(int $cid): int
    {
        $q = $this->db->prepare("SELECT COALESCE(SUM(points), 0) FROM fm_v2_point_redemptions WHERE customer_id = ? AND status = 'pending'");
        $q->execute([$cid]);
        return (int) $q->fetchColumn();
    }

    private function totalPoints(int $cid): int
    {
        $q = $this->db->prepare('SELECT COALESCE(SUM(points), 0) FROM fm_v2_point_ledger WHERE customer_id = ?');
        $q->execute([$cid]);
        return (int) $q->fetchColumn();
    }

    /** Luputkan point yang tidak ditahan bila aktiviti terakhir melebihi tempoh. */
    public function expireIfDue(int $cid): void
    {
        $last = $this->lastActivity($cid);
        if ($last === null) {
            return;
        }
        $months = $this->rules()['expire_months'];
        if (strtotime($last . ' +' . $months . ' months') >= time()) {
            return;
        }
        $this->db->beginTransaction();
        try {
            $this->db->prepare('SELECT id FROM fm_v2_customers WHERE id = ? FOR UPDATE')->execute([$cid]);
            $free = $this->totalPoints($cid) - $this->heldPoints($cid);
            if ($free > 0) {
                $this->db->prepare("INSERT INTO fm_v2_point_ledger (customer_id, kind, points, note) VALUES (?, 'expire', ?, ?)")
                    ->execute([$cid, -$free, 'Tamat tempoh ' . $months . ' bulan selepas ' . substr($last, 0, 10)]);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** @return array{total:int,held:int,available:int,expires:?string} */
    public function balance(int $cid): array
    {
        $this->expireIfDue($cid);
        $total = $this->totalPoints($cid);
        $held = $this->heldPoints($cid);
        $last = $this->lastActivity($cid);
        $exp = ($last !== null && $total > 0) ? date('Y-m-d', strtotime($last . ' +' . $this->rules()['expire_months'] . ' months')) : null;
        return ['total' => $total, 'held' => $held, 'available' => max(0, $total - $held), 'expires' => $exp];
    }

    /** @return list<array<string,mixed>> */
    public function history(int $cid, int $limit = 40): array
    {
        $q = $this->db->prepare('SELECT l.*, b.name AS branch_name FROM fm_v2_point_ledger l LEFT JOIN fm_v2_branches b ON b.id = l.branch_id WHERE l.customer_id = ? ORDER BY l.id DESC LIMIT ' . max(1, min(200, $limit)));
        $q->execute([$cid]);
        return $q->fetchAll();
    }

    // ---------------------------------------------------------------- hadiah

    /** Cawangan untuk ambil hadiah (tanpa Stor Utama / Management). @return list<array{id:int,name:string}> */
    public function pickupBranches(): array
    {
        $rows = $this->db->query("SELECT id, name FROM fm_v2_branches WHERE name NOT LIKE '%Stor Utama%' AND name NOT LIKE '%Management%' ORDER BY name")->fetchAll();
        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name']], $rows);
    }

    /** Hadiah (item Pointshop aktif) dengan stok cawangan, ditolak tebusan yang menunggu. @return list<array<string,mixed>> */
    public function rewards(int $branch): array
    {
        $q = $this->db->prepare("SELECT it.id, it.name, it.point, it.image, COALESCE(SUM(p.qty), 0) AS qty,
              (SELECT COUNT(*) FROM fm_v2_point_redemptions r WHERE r.item_id = it.id AND r.branch_id = ? AND r.status = 'pending') AS held
            FROM fm_v2_items it LEFT JOIN fm_v2_parts p ON p.item_id = it.id AND p.branch_id = ?
            WHERE it.pointshop = 1 AND it.active = 1 AND it.point > 0 GROUP BY it.id, it.name, it.point, it.image ORDER BY it.point, it.name");
        $q->execute([$branch, $branch]);
        $out = [];
        foreach ($q->fetchAll() as $r) {
            $r['left'] = max(0, (int) $r['qty'] - (int) $r['held']);
            $out[] = $r;
        }
        return $out;
    }

    /** @return array{ok:bool,error?:string,id?:int} */
    public function request(int $cid, int $itemId, int $branch): array
    {
        $this->expirePending();
        $this->db->beginTransaction();
        try {
            $this->db->prepare('SELECT id FROM fm_v2_customers WHERE id = ? FOR UPDATE')->execute([$cid]);
            $bq = $this->db->prepare("SELECT id FROM fm_v2_branches WHERE id = ? AND name NOT LIKE '%Stor Utama%' AND name NOT LIKE '%Management%'");
            $bq->execute([$branch]);
            if (!$bq->fetchColumn()) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Pilih cawangan untuk ambil hadiah.'];
            }
            $reward = null;
            foreach ($this->rewards($branch) as $r) {
                if ((int) $r['id'] === $itemId) {
                    $reward = $r;
                }
            }
            if ($reward === null) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Hadiah tidak tersedia.'];
            }
            if ((int) $reward['left'] < 1) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Stok hadiah di cawangan ini habis.'];
            }
            $n = $this->db->prepare("SELECT COUNT(*) FROM fm_v2_point_redemptions WHERE customer_id = ? AND status = 'pending'");
            $n->execute([$cid]);
            if ((int) $n->fetchColumn() >= self::MAX_PENDING) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Terlalu banyak tebusan menunggu (maksimum ' . self::MAX_PENDING . ').'];
            }
            $this->expireIfDue($cid);
            $avail = $this->totalPoints($cid) - $this->heldPoints($cid);
            $pts = (int) $reward['point'];
            if ($avail < $pts) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Point tidak mencukupi (perlu ' . $pts . ', boleh guna ' . max(0, $avail) . ').'];
            }
            $exp = date('Y-m-d H:i:s', time() + $this->rules()['hold_days'] * 86400);
            $this->db->prepare('INSERT INTO fm_v2_point_redemptions (customer_id, branch_id, item_id, points, expires_at) VALUES (?, ?, ?, ?, ?)')->execute([$cid, $branch, $itemId, $pts, $exp]);
            $id = (int) $this->db->lastInsertId();
            $this->db->commit();
            return ['ok' => true, 'id' => $id];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /** Pelanggan batal tebusannya sendiri (belum diambil). */
    public function cancel(int $cid, int $id): array
    {
        $st = $this->db->prepare("UPDATE fm_v2_point_redemptions SET status = 'cancelled', decided_at = CURRENT_TIMESTAMP WHERE id = ? AND customer_id = ? AND status = 'pending'");
        $st->execute([$id, $cid]);
        return $st->rowCount() === 1 ? ['ok' => true] : ['ok' => false, 'error' => 'Tebusan tidak boleh dibatalkan.'];
    }

    public function expirePending(): void
    {
        $this->db->exec("UPDATE fm_v2_point_redemptions SET status = 'expired', decided_at = CURRENT_TIMESTAMP WHERE status = 'pending' AND expires_at < NOW()");
    }

    /** @return list<array<string,mixed>> */
    public function mine(int $cid): array
    {
        $this->expirePending();
        $q = $this->db->prepare('SELECT r.*, it.name AS item_name, b.name AS branch_name FROM fm_v2_point_redemptions r JOIN fm_v2_items it ON it.id = r.item_id JOIN fm_v2_branches b ON b.id = r.branch_id WHERE r.customer_id = ? ORDER BY r.id DESC LIMIT 30');
        $q->execute([$cid]);
        return $q->fetchAll();
    }

    /** Cawangan yang boleh diurus staf: owner semua (0), lain cawangan sendiri. */
    private static function scopeBranch(array $user, int $requested = 0): int
    {
        if (($user['role'] ?? '') === 'owner') {
            return max(0, $requested);
        }
        return (int) ($user['branch_id'] ?? 0);
    }

    /** @return list<array<string,mixed>> */
    public function pending(array $user, string $status, int $branch = 0, int $limit = 100): array
    {
        fm_require($user, 'point.manage');
        $this->expirePending();
        $b = self::scopeBranch($user, $branch);
        if (($user['role'] ?? '') !== 'owner' && $b <= 0) {
            return [];
        }
        $where = isset(self::STATUS[$status]) ? 'r.status = ?' : '1 = 1';
        $args = isset(self::STATUS[$status]) ? [$status] : [];
        if ($b > 0) {
            $where .= ' AND r.branch_id = ?';
            $args[] = $b;
        }
        $q = $this->db->prepare("SELECT r.*, c.name AS customer_name, c.phone, it.name AS item_name, br.name AS branch_name, u.username AS decided_name
            FROM fm_v2_point_redemptions r JOIN fm_v2_customers c ON c.id = r.customer_id JOIN fm_v2_items it ON it.id = r.item_id JOIN fm_v2_branches br ON br.id = r.branch_id
            LEFT JOIN fm_v2_users u ON u.id = r.decided_by WHERE {$where} ORDER BY (r.status = 'pending') DESC, r.id DESC LIMIT " . max(1, min(300, $limit)));
        $q->execute($args);
        return $q->fetchAll();
    }

    /** Staf sahkan pelanggan sudah ambil hadiah: stok dan point ditolak di sini sahaja. */
    public function confirm(array $user, int $id): array
    {
        fm_require($user, 'point.manage');
        $this->db->beginTransaction();
        try {
            $q = $this->db->prepare('SELECT * FROM fm_v2_point_redemptions WHERE id = ? FOR UPDATE');
            $q->execute([$id]);
            $r = $q->fetch();
            if (!$r || !self::canAct($user, (int) $r['branch_id'])) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Tebusan tidak dijumpai.'];
            }
            if ($r['status'] !== 'pending') {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Tebusan ini sudah ' . strtolower(self::STATUS[$r['status']] ?? 'diproses') . '.'];
            }
            $cid = (int) $r['customer_id'];
            $this->db->prepare('SELECT id FROM fm_v2_customers WHERE id = ? FOR UPDATE')->execute([$cid]);
            if ($this->totalPoints($cid) < (int) $r['points']) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Baki point pelanggan tidak mencukupi (mungkin sudah luput atau ditarik balik). Tolak tebusan ini.'];
            }
            $st = $this->db->prepare('UPDATE fm_v2_parts p SET p.qty = p.qty - 1 WHERE p.item_id = ? AND p.branch_id = ? AND ' . FmPos::AVAILABLE_SQL . ' >= 1 ORDER BY p.qty DESC LIMIT 1');
            $st->execute([(int) $r['item_id'], (int) $r['branch_id']]);
            if ($st->rowCount() !== 1) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Stok hadiah tiada di cawangan ini.'];
            }
            $pq = $this->db->prepare('SELECT id FROM fm_v2_parts WHERE item_id = ? AND branch_id = ? LIMIT 1');
            $pq->execute([(int) $r['item_id'], (int) $r['branch_id']]);
            $partId = (int) $pq->fetchColumn();
            if ($partId > 0) {
                $this->db->prepare('INSERT INTO fm_v2_part_movements (part_id, qty_change, reason, note, created_by) VALUES (?, -1, ?, ?, ?)')->execute([$partId, 'point_reward', 'Tebus point #' . $id, (int) $user['id']]);
            }
            $this->db->prepare("INSERT INTO fm_v2_point_ledger (customer_id, kind, points, source_type, source_id, branch_id, note, created_by) VALUES (?, 'redeem', ?, 'reward', ?, ?, ?, ?)")
                ->execute([$cid, -(int) $r['points'], $id, (int) $r['branch_id'], 'Tebus hadiah', (int) $user['id']]);
            $this->db->prepare("UPDATE fm_v2_point_redemptions SET status = 'done', decided_by = ?, decided_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([(int) $user['id'], $id]);
            $this->db->commit();
            return ['ok' => true];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function reject(array $user, int $id, string $reason): array
    {
        fm_require($user, 'point.manage');
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 200) {
            return ['ok' => false, 'error' => 'Sebab tolak diperlukan (maks 200 aksara).'];
        }
        $q = $this->db->prepare('SELECT branch_id FROM fm_v2_point_redemptions WHERE id = ?');
        $q->execute([$id]);
        $b = $q->fetchColumn();
        if ($b === false || !self::canAct($user, (int) $b)) {
            return ['ok' => false, 'error' => 'Tebusan tidak dijumpai.'];
        }
        $st = $this->db->prepare("UPDATE fm_v2_point_redemptions SET status = 'rejected', reason = ?, decided_by = ?, decided_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'pending'");
        $st->execute([$reason, (int) $user['id'], $id]);
        return $st->rowCount() === 1 ? ['ok' => true] : ['ok' => false, 'error' => 'Tebusan ini sudah diproses.'];
    }

    private static function canAct(array $user, int $branch): bool
    {
        return ($user['role'] ?? '') === 'owner' || ((int) ($user['branch_id'] ?? 0) > 0 && (int) $user['branch_id'] === $branch);
    }

    // ---------------------------------------------------------------- staf: cari pelanggan, pelarasan, laporan

    /** @return list<array<string,mixed>> */
    public function search(array $user, string $q): array
    {
        fm_require($user, 'point.manage');
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $digits = preg_replace('/\D/', '', $q) ?? '';
        $st = $this->db->prepare('SELECT c.id, c.name, c.phone, (c.password_hash IS NOT NULL) AS registered, COALESCE((SELECT SUM(l.points) FROM fm_v2_point_ledger l WHERE l.customer_id = c.id), 0) AS total
            FROM fm_v2_customers c WHERE c.phone LIKE ? OR c.name LIKE ? ORDER BY c.name LIMIT 30');
        $st->execute(['%' . ($digits !== '' ? $digits : '@@') . '%', '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%']);
        return $st->fetchAll();
    }

    public function customerById(int $id): ?array
    {
        $q = $this->db->prepare('SELECT id, phone, name, (password_hash IS NOT NULL) AS registered, last_login_at, created_at FROM fm_v2_customers WHERE id = ?');
        $q->execute([$id]);
        return $q->fetch() ?: null;
    }

    /** Pelarasan manual: owner sahaja, sebab wajib, direkod bersama nama. */
    public function adjust(array $user, int $cid, string $points, string $reason): array
    {
        if (($user['role'] ?? '') !== 'owner') {
            throw new FmForbidden('point.adjust');
        }
        $reason = trim($reason);
        if (!preg_match('/^-?\d{1,7}$/', trim($points)) || (int) $points === 0) {
            return ['ok' => false, 'error' => 'Point mesti nombor bulat bukan sifar (guna - untuk tolak).'];
        }
        if ($reason === '' || mb_strlen($reason) > 200) {
            return ['ok' => false, 'error' => 'Sebab pelarasan diperlukan (maks 200 aksara).'];
        }
        $this->db->beginTransaction();
        try {
            $this->db->prepare('SELECT id FROM fm_v2_customers WHERE id = ? FOR UPDATE')->execute([$cid]);
            $c = $this->customerById($cid);
            if ($c === null) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Pelanggan tidak dijumpai.'];
            }
            $this->db->prepare("INSERT INTO fm_v2_point_ledger (customer_id, kind, points, note, created_by) VALUES (?, 'adjust', ?, ?, ?)")->execute([$cid, (int) $points, $reason, (int) $user['id']]);
            $this->db->commit();
            return ['ok' => true];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /** Laporan point mengikut cawangan untuk bulan (Y-m). @return list<array<string,mixed>> */
    public function report(array $user, string $month, int $branch = 0): array
    {
        fm_require($user, 'point.manage');
        $b = self::scopeBranch($user, $branch);
        $from = $month . '-01 00:00:00';
        $to = date('Y-m-d H:i:s', strtotime($from . ' +1 month'));
        $where = '';
        $args = [$from, $to];
        if ($b > 0) {
            $where = ' AND b.id = ?';
            $args[] = $b;
        } elseif (($user['role'] ?? '') !== 'owner') {
            return [];
        }
        $q = $this->db->prepare("SELECT b.id, b.name,
              COALESCE(SUM(CASE WHEN l.kind = 'earn' THEN l.points END), 0) AS earned,
              COALESCE(SUM(CASE WHEN l.kind = 'redeem' THEN -l.points END), 0) AS redeemed
            FROM fm_v2_branches b LEFT JOIN fm_v2_point_ledger l ON l.branch_id = b.id AND l.created_at >= ? AND l.created_at < ?
            WHERE b.name NOT LIKE '%Stor Utama%' AND b.name NOT LIKE '%Management%'{$where} GROUP BY b.id, b.name ORDER BY b.name");
        $q->execute($args);
        $rows = $q->fetchAll();
        $cost = $this->db->prepare("SELECT COALESCE(SUM(it.cost_sen), 0) FROM fm_v2_point_redemptions r JOIN fm_v2_items it ON it.id = r.item_id WHERE r.status = 'done' AND r.branch_id = ? AND r.decided_at >= ? AND r.decided_at < ?");
        foreach ($rows as &$r) {
            $cost->execute([(int) $r['id'], $from, $to]);
            $r['cost_sen'] = (int) $cost->fetchColumn();
        }
        return $rows;
    }

    /** @return array{customers:int,outstanding:int} */
    public function totals(): array
    {
        $r = $this->db->query('SELECT COUNT(DISTINCT customer_id) AS c, COALESCE(SUM(points), 0) AS p FROM fm_v2_point_ledger')->fetch();
        return ['customers' => (int) $r['c'], 'outstanding' => (int) $r['p']];
    }

    // ---------------------------------------------------------------- akaun pelanggan

    /** @return array{ok:bool,error?:string,id?:int} */
    public function register(string $phone, string $name, string $password): array
    {
        if (strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
            return ['ok' => false, 'error' => 'Kata laluan mesti 8 hingga 72 aksara.'];
        }
        $this->db->beginTransaction();
        try {
            $cid = $this->ensureCustomer($phone, $name);
            $this->db->prepare('SELECT id FROM fm_v2_customers WHERE id = ? FOR UPDATE')->execute([$cid]);
            $st = $this->db->prepare('UPDATE fm_v2_customers SET password_hash = ? WHERE id = ? AND password_hash IS NULL AND active = 1');
            $st->execute([password_hash($password, PASSWORD_DEFAULT), $cid]);
            if ($st->rowCount() !== 1) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Akaun ini sudah didaftarkan. Sila log masuk.'];
            }
            $this->db->commit();
            return ['ok' => true, 'id' => $cid];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /** @return ?array<string,mixed> pelanggan jika kata laluan betul (kata laluan lama bcrypt diterima dan dihash semula). */
    public function verifyLogin(string $phone, string $password): ?array
    {
        $c = $this->customerByPhone($phone);
        $hash = is_array($c) && is_string($c['password_hash'] ?? null) ? $c['password_hash'] : password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
        $ok = password_verify($password, $hash);
        if (!$c || !$ok || (int) $c['active'] !== 1) {
            return null;
        }
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $this->db->prepare('UPDATE fm_v2_customers SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), (int) $c['id']]);
        }
        $this->db->prepare('UPDATE fm_v2_customers SET last_login_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([(int) $c['id']]);
        return $c;
    }

    // ---------------------------------------------------------------- invois dan waranti

    /**
     * Invois dibayar penuh bagi nombor pelanggan, dengan baris yang ada waranti 12 bulan dan keadaan pengaktifannya.
     * Tarikh bayaran = bayaran terakhir tiket repair / tarikh jualan Opay. Aktifkan sebelum bayaran + hari had.
     * @return list<array<string,mixed>>
     */
    public function invoices(int $cid): array
    {
        $c = $this->customerById($cid);
        if ($c === null) {
            return [];
        }
        [$a, $b] = self::variants((string) $c['phone']);
        $rules = $this->rules();
        $acts = [];
        $aq = $this->db->prepare('SELECT kind, line_id, starts_on, ends_on FROM fm_v2_warranty_acts WHERE customer_id = ?');
        $aq->execute([$cid]);
        foreach ($aq->fetchAll() as $x) {
            $acts[$x['kind'] . ':' . $x['line_id']] = $x;
        }
        $earn = $this->db->prepare("SELECT COALESCE(SUM(points), 0) FROM fm_v2_point_ledger WHERE customer_id = ? AND source_type = ? AND source_id = ? AND kind = 'earn'");
        $today = date('Y-m-d');
        $out = [];
        $repairSvc = new FmRepair($this->db);
        $rq = $this->db->prepare('SELECT r.id, r.ticket_no, r.branch_id, b.name AS branch_name, r.device_brand, r.device_model, r.status FROM fm_v2_repairs r JOIN fm_v2_branches b ON b.id = r.branch_id
            WHERE ' . sprintf(self::PHONE_SQL, 'r.customer_phone') . " IN (?, ?) AND r.status <> 'cancelled' ORDER BY r.id DESC LIMIT 40");
        $rq->execute([$a, $b]);
        foreach ($rq->fetchAll() as $r) {
            $sum = $repairSvc->summary((int) $r['id']);
            if ($sum['total_sen'] <= 0 || $sum['balance_sen'] !== 0) {
                continue;
            }
            $pd = $this->db->prepare("SELECT MAX(created_at) FROM fm_v2_repair_payments WHERE repair_id = ? AND type = 'payment'");
            $pd->execute([(int) $r['id']]);
            $paid = (string) $pd->fetchColumn();
            $lq = $this->db->prepare('SELECT rp.id, it.name, rp.qty, COALESCE(rp.warranty_months, it.warranty_months) AS wm FROM fm_v2_repair_parts rp JOIN fm_v2_parts p ON p.id = rp.part_id JOIN fm_v2_items it ON it.id = p.item_id WHERE rp.repair_id = ? ORDER BY rp.id');
            $lq->execute([(int) $r['id']]);
            $earn->execute([$cid, 'repair', (int) $r['id']]);
            $out[] = ['kind' => 'repair', 'id' => (int) $r['id'], 'no' => (string) ($r['ticket_no'] ?? ('#' . $r['id'])), 'branch' => $r['branch_name'], 'title' => trim($r['device_brand'] . ' ' . $r['device_model']),
                'total_sen' => (int) $sum['total_sen'], 'paid_at' => $paid, 'points' => (int) $earn->fetchColumn(),
                'lines' => $this->lineStates('repair', $lq->fetchAll(), $acts, $paid, (int) $rules['activate_days'], $today, (int) $r['id'])];
        }
        $sq = $this->db->prepare("SELECT s.id, s.sale_no, b.name AS branch_name, s.total_sen, s.created_at FROM fm_v2_sales s JOIN fm_v2_branches b ON b.id = s.branch_id
            WHERE " . sprintf(self::PHONE_SQL, 's.customer_phone') . " IN (?, ?) AND s.status = 'paid' ORDER BY s.id DESC LIMIT 40");
        $sq->execute([$a, $b]);
        foreach ($sq->fetchAll() as $s) {
            $lq = $this->db->prepare('SELECT id, name, qty, IF(warranty_days = ' . self::WARRANTY_DAYS . ', 12, 0) AS wm FROM fm_v2_sale_items WHERE sale_id = ? AND qty > COALESCE(refunded_qty, 0) ORDER BY id');
            $lq->execute([(int) $s['id']]);
            $earn->execute([$cid, 'sale', (int) $s['id']]);
            $out[] = ['kind' => 'sale', 'id' => (int) $s['id'], 'no' => (string) $s['sale_no'], 'branch' => $s['branch_name'], 'title' => 'Opay',
                'total_sen' => (int) $s['total_sen'], 'paid_at' => (string) $s['created_at'], 'points' => (int) $earn->fetchColumn(),
                'lines' => $this->lineStates('sale', $lq->fetchAll(), $acts, (string) $s['created_at'], (int) $rules['activate_days'], $today, (int) $s['id'])];
        }
        usort($out, static fn (array $x, array $y): int => strcmp((string) $y['paid_at'], (string) $x['paid_at']));
        return $out;
    }

    /** @return list<array<string,mixed>> */
    private function lineStates(string $kind, array $lines, array $acts, string $paidAt, int $days, string $today, int $invoiceId): array
    {
        $out = [];
        $deadline = $paidAt !== '' ? date('Y-m-d', strtotime(substr($paidAt, 0, 10) . ' +' . $days . ' days')) : null;
        foreach ($lines as $l) {
            $act = $acts[$kind . ':' . $l['id']] ?? null;
            $oneYear = (int) $l['wm'] === 12;
            $state = !$oneYear ? 'none' : ($act !== null ? 'active' : (($deadline !== null && $today <= $deadline) ? 'can' : 'expired'));
            $out[] = ['id' => (int) $l['id'], 'name' => (string) $l['name'], 'qty' => (int) $l['qty'], 'months' => (int) $l['wm'], 'state' => $state, 'deadline' => $deadline, 'ends_on' => $act['ends_on'] ?? null, 'invoice' => $invoiceId];
        }
        return $out;
    }

    /**
     * Pelanggan aktifkan waranti setahun sendiri. Semakan di pelayan: baris mesti dalam invois nombor telefon akaun ini,
     * invois dibayar penuh, waranti 12 bulan, belum diaktifkan, dan dalam had hari selepas bayaran.
     * @return array{ok:bool,error?:string}
     */
    public function activate(int $cid, string $kind, int $lineId): array
    {
        if (!in_array($kind, ['repair', 'sale'], true) || $lineId < 1) {
            return ['ok' => false, 'error' => 'Item tidak dijumpai dalam akaun anda.'];
        }
        $this->db->beginTransaction();
        try {
            $this->db->prepare('SELECT id FROM fm_v2_customers WHERE id = ? FOR UPDATE')->execute([$cid]);
            $found = null;
            foreach ($this->invoices($cid) as $inv) {
                if ($inv['kind'] !== $kind) {
                    continue;
                }
                foreach ($inv['lines'] as $l) {
                    if ($l['id'] === $lineId) {
                        $found = [$inv, $l];
                    }
                }
            }
            if ($found === null) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Item tidak dijumpai dalam akaun anda.'];
            }
            [$inv, $l] = $found;
            if ($l['state'] === 'active') {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Waranti item ini sudah diaktifkan.'];
            }
            if ($l['state'] !== 'can') {
                $this->db->rollBack();
                return ['ok' => false, 'error' => $l['state'] === 'expired' ? 'Tempoh mengaktifkan waranti sudah tamat. Hubungi cawangan.' : 'Item ini tiada waranti setahun.'];
            }
            $start = substr((string) $inv['paid_at'], 0, 10);
            $this->db->prepare('INSERT INTO fm_v2_warranty_acts (customer_id, kind, line_id, invoice_id, starts_on, ends_on) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$cid, $kind, $lineId, (int) $inv['id'], $start, date('Y-m-d', strtotime($start . ' +' . self::WARRANTY_DAYS . ' days'))]);
            $this->db->commit();
            return ['ok' => true];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    // ---------------------------------------------------------------- resit

    /** Baris point pada resit cetak ('repair' atau 'sale'), termasuk pautan daftar jika pelanggan belum ada akaun. Kosong jika tiada telefon sah. */
    public function receiptHtml(string $type, int $id, string $host): string
    {
        $table = $type === 'repair' ? 'fm_v2_repairs' : 'fm_v2_sales';
        $q = $this->db->prepare("SELECT customer_phone FROM {$table} WHERE id = ?");
        $q->execute([$id]);
        $phone = self::normPhone((string) $q->fetchColumn());
        if ($phone === null) {
            return '';
        }
        $c = $this->customerByPhone($phone);
        if ($c === null) {
            return '';
        }
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $earn = $this->db->prepare("SELECT COALESCE(SUM(points), 0) FROM fm_v2_point_ledger WHERE customer_id = ? AND source_type = ? AND source_id = ? AND kind = 'earn'");
        $earn->execute([(int) $c['id'], $type, $id]);
        $bal = $this->balance((int) $c['id']);
        $h = '<div class="fm-rec-point"><p><b>Point Fix Mobile</b></p><p>Point diperoleh: <b>+' . number_format((int) $earn->fetchColumn()) . '</b></p><p>Baki point: <b>' . number_format($bal['total']) . '</b></p>';
        if ($c['password_hash'] === null && preg_match('/^[a-z0-9.-]{3,60}$/', $host) === 1) {
            $h .= '<p>Tebus hadiah dan aktifkan waranti: daftar di<br>' . $e($host . '/akaun.php?d=' . $phone . '&k=' . self::regKey($phone)) . '</p>';
        } else {
            $h .= '<p>Log masuk: ' . $e($host . '/akaun.php') . '</p>';
        }
        return $h . '</div>';
    }
}

/** HTML halaman staf: tebusan di cawangan, pelanggan, laporan, tetapan. Semua output di-escape. */
final class FmPointPages
{
    private static function hidden(string $csrf, string $do): string
    {
        return '<input type="hidden" name="csrf" value="' . fe($csrf) . '"><input type="hidden" name="do" value="' . fe($do) . '">';
    }

    private static function when(?string $d): string
    {
        $t = $d !== null ? strtotime($d) : false;
        return $t ? date('d/m/Y H:i', $t) : '';
    }

    private static function mask(string $phone): string
    {
        return substr($phone, 0, 4) . '-' . substr($phone, 4);
    }

    /** @param list<array{id:int|string,name:string}> $branches */
    public static function tebusan(array $user, array $rows, string $status, int $branch, array $branches, string $csrf): string
    {
        $isOwner = ($user['role'] ?? '') === 'owner';
        $h = '<form method="get" action="point.php" class="panel fm-card inline" data-fm-auto><input type="hidden" name="view" value="tebusan"><label>Status<select name="status">';
        foreach (['pending' => 'Menunggu', 'done' => 'Diambil', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan', 'expired' => 'Tamat tempoh', 'all' => 'Semua'] as $k => $l) {
            $h .= '<option value="' . $k . '"' . ($k === $status ? ' selected' : '') . '>' . fe($l) . '</option>';
        }
        $h .= '</select></label>';
        if ($isOwner) {
            $h .= '<label>Cawangan<select name="branch"><option value="0">Semua cawangan</option>';
            foreach ($branches as $b) {
                $h .= '<option value="' . (int) $b['id'] . '"' . ((int) $b['id'] === $branch ? ' selected' : '') . '>' . fe($b['name']) . '</option>';
            }
            $h .= '</select></label>';
        }
        $h .= '</form><div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Pelanggan</th><th>Telefon</th><th>Hadiah</th><th>Point</th><th>Cawangan</th><th>Dimohon</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>';
        if (!$rows) {
            $h .= '<tr><td colspan="8" class="muted">Tiada tebusan.</td></tr>';
        }
        foreach ($rows as $r) {
            $st = (string) $r['status'];
            $act = '';
            if ($st === 'pending') {
                $act = '<form method="post" action="point.php" class="fm-inline-form">' . self::hidden($csrf, 'confirm') . '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><button type="submit" class="fm-act" title="Sahkan hadiah diambil">&#10003;</button></form>'
                    . '<details class="fm-pop"><summary class="fm-act fm-act-no" title="Tolak">&#10005;</summary><form method="post" action="point.php">' . self::hidden($csrf, 'reject') . '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><label>Sebab tolak<input name="reason" maxlength="200" required></label><button type="submit" class="fm-btn-no">Tolak</button></form></details>';
            } elseif ($r['decided_name']) {
                $act = '<span class="muted small">' . fe($r['decided_name']) . '</span>';
            }
            $h .= '<tr><td class="l">' . fe($r['customer_name'] ?? '-') . '</td><td>' . fe(self::mask((string) $r['phone'])) . '</td><td class="l">' . fe($r['item_name']) . '</td><td>' . number_format((int) $r['points']) . '</td><td>' . fe($r['branch_name']) . '</td><td>' . fe(self::when((string) $r['created_at'])) . '</td>'
                . '<td><span class="fm-cus-st fm-cus-st-' . fe($st) . '">' . fe(FmPoints::STATUS[$st] ?? $st) . '</span>' . ($st === 'pending' ? '<br><span class="muted small">hingga ' . fe(date('d/m', (int) strtotime((string) $r['expires_at']))) . '</span>' : '') . ($r['reason'] ? '<br><span class="muted small">' . fe($r['reason']) . '</span>' : '') . '</td><td class="fm-acts">' . $act . '</td></tr>';
        }
        return $h . '</tbody></table></div><p class="muted small">Sahkan hanya selepas pelanggan datang dan hadiah diserahkan. Point pelanggan dan stok hadiah ditolak ketika disahkan.</p>';
    }

    public static function pelanggan(array $user, string $q, array $found, ?array $cust, array $bal, array $history, string $csrf): string
    {
        $h = '<form method="get" action="point.php" class="panel fm-card inline"><input type="hidden" name="view" value="pelanggan"><label class="grow">Cari nama atau no. telefon<input type="search" name="q" value="' . fe($q) . '" maxlength="60" autofocus></label><button type="submit">Cari</button></form>';
        if ($cust === null) {
            if ($q !== '') {
                $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Nama</th><th>Telefon</th><th>Point</th><th>Akaun</th><th></th></tr></thead><tbody>';
                if (!$found) {
                    $h .= '<tr><td colspan="5" class="muted">Tiada pelanggan dijumpai.</td></tr>';
                }
                foreach ($found as $f) {
                    $h .= '<tr><td class="l">' . fe($f['name'] ?? '-') . '</td><td>' . fe(self::mask((string) $f['phone'])) . '</td><td>' . number_format((int) $f['total']) . '</td><td>' . ((int) $f['registered'] ? 'Berdaftar' : 'Belum') . '</td><td><a class="btn ghost" href="point.php?view=pelanggan&amp;id=' . (int) $f['id'] . '">Buka</a></td></tr>';
                }
                $h .= '</tbody></table></div>';
            }
            return $h;
        }
        $h .= '<section class="panel fm-card"><h2>' . fe($cust['name'] ?? 'Pelanggan') . ' &middot; ' . fe(self::mask((string) $cust['phone'])) . '</h2><p>Baki: <b>' . number_format($bal['total']) . '</b> point (boleh guna ' . number_format($bal['available']) . ', ditahan ' . number_format($bal['held']) . ')'
            . ($bal['expires'] !== null ? ' &middot; tamat ' . fe(date('d/m/Y', strtotime($bal['expires']))) : '') . '<br><span class="muted small">' . ((int) $cust['registered'] ? 'Akaun berdaftar' : 'Belum daftar akaun') . ($cust['last_login_at'] ? ' &middot; log masuk terakhir ' . fe(self::when((string) $cust['last_login_at'])) : '') . '</span></p>';
        if (($user['role'] ?? '') === 'owner') {
            $h .= '<form method="post" action="point.php" class="inline">' . self::hidden($csrf, 'adjust') . '<input type="hidden" name="id" value="' . (int) $cust['id'] . '"><label>Pelarasan point (+/-)<input name="points" inputmode="numeric" maxlength="8" required></label><label class="grow">Sebab<input name="reason" maxlength="200" required></label><button type="submit">Laras</button></form>';
        }
        $h .= '</section><section class="panel fm-card"><h2>Sejarah point</h2><div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Tarikh</th><th>Jenis</th><th>Cawangan</th><th>Nota</th><th>Point</th></tr></thead><tbody>';
        $kinds = ['earn' => 'Pembelian', 'redeem' => 'Tebus hadiah', 'expire' => 'Tamat tempoh', 'adjust' => 'Pelarasan', 'legacy' => 'Baki sistem lama'];
        foreach ($history as $r) {
            $n = (int) $r['points'];
            $h .= '<tr><td>' . fe(self::when((string) $r['created_at'])) . '</td><td>' . fe($kinds[$r['kind']] ?? $r['kind']) . '</td><td>' . fe($r['branch_name'] ?? '') . '</td><td class="l">' . fe($r['note'] ?? '') . '</td><td>' . ($n > 0 ? '+' : '') . number_format($n) . '</td></tr>';
        }
        return $h . '</tbody></table></div></section>';
    }

    public static function laporan(array $user, array $rows, string $month, array $totals): string
    {
        $h = '<form method="get" action="point.php" class="panel fm-card inline" data-fm-auto><input type="hidden" name="view" value="laporan"><label>Bulan<input type="month" name="month" value="' . fe($month) . '"></label></form>'
            . '<div class="fm-mini-stats"><div class="fm-mini"><span><span class="muted small">Pelanggan ada point</span><strong>' . number_format($totals['customers']) . '</strong></span></div><div class="fm-mini"><span><span class="muted small">Jumlah baki point</span><strong>' . number_format($totals['outstanding']) . '</strong></span></div></div>'
            . '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Cawangan</th><th>Point diperoleh</th><th>Point ditebus</th><th>Kos hadiah</th></tr></thead><tbody>';
        $a = $b = $c = 0;
        foreach ($rows as $r) {
            $a += (int) $r['earned'];
            $b += (int) $r['redeemed'];
            $c += (int) $r['cost_sen'];
            $h .= '<tr><td class="l">' . fe($r['name']) . '</td><td>' . number_format((int) $r['earned']) . '</td><td>' . number_format((int) $r['redeemed']) . '</td><td>' . fe(FmRepair::formatMoney((int) $r['cost_sen'])) . '</td></tr>';
        }
        return $h . '<tr class="fm-total"><td class="l"><b>Jumlah</b></td><td><b>' . number_format($a) . '</b></td><td><b>' . number_format($b) . '</b></td><td><b>' . fe(FmRepair::formatMoney($c)) . '</b></td></tr></tbody></table></div><p class="muted small">Kos hadiah = kos item bagi tebusan yang disahkan pada bulan itu. Pelarasan owner, point import dan point luput tiada cawangan.</p>';
    }

    public static function tetapan(array $rules, string $csrf, array $rewards, string $error = '', string $notice = ''): string
    {
        $h = ($notice !== '' ? '<p class="fm-notice" role="status">' . fe($notice) . '</p>' : '') . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
            . '<form method="post" action="point.php" class="panel fm-card">' . self::hidden($csrf, 'rules') . '<h2>Peraturan point</h2><div class="fm-form-grid">';
        foreach (FmPoints::RULE_LABELS as $k => $l) {
            $h .= '<label>' . fe($l) . '<input name="' . fe($k) . '" inputmode="numeric" maxlength="7" value="' . (int) $rules[$k] . '" required></label>';
        }
        $h .= '</div><button type="submit">Simpan</button></form><section class="panel fm-card"><h2>Hadiah (item Pointshop)</h2><p class="muted small">Tetapkan hadiah di Inventori: borang item, Pointshop = Ya dan isi point tebus. Item tidak aktif tidak dipaparkan kepada pelanggan.</p><div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Hadiah</th><th>Point</th><th>Stok (semua cawangan)</th></tr></thead><tbody>';
        if (!$rewards) {
            $h .= '<tr><td colspan="3" class="muted">Belum ada item Pointshop.</td></tr>';
        }
        foreach ($rewards as $r) {
            $h .= '<tr><td class="l">' . fe($r['name']) . '</td><td>' . number_format((int) $r['point']) . '</td><td>' . (int) $r['qty'] . '</td></tr>';
        }
        return $h . '</tbody></table></div></section>';
    }
}
