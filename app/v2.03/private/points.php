<?php
declare(strict_types=1);
// V2.320 Point pelanggan: kumpul (RM1 = 10 point, had 5,000 setiap transaksi), tebus hadiah barangan (item Pointshop) di cawangan,
// invois dibayar pelanggan dan pengaktifan waranti setahun sendiri. Pelanggan dikenal melalui nombor telefon yang dinormalkan.
// Mata dikira semula (reconcile) daripada bayaran sebenar, jadi bayaran penuh, refund dan pembetulan owner sentiasa konsisten.
// Fail ini sengaja tidak menyebut fail lain semasa dimuat; kelas lain dirujuk hanya ketika dijalankan.

final class FmPoints
{
    public const DEFAULTS = ['per_rm' => 10, 'cap' => 5000, 'expire_months' => 12, 'hold_days' => 7, 'activate_days' => 7, 'signup_bonus' => 100, 'referral_bonus' => 10];
    public const RULE_LABELS = ['per_rm' => 'Point bagi setiap RM1', 'cap' => 'Had point setiap transaksi', 'expire_months' => 'Point tamat (bulan selepas aktiviti terakhir)',
                                'hold_days' => 'Tebusan tak diambil dibatalkan (hari)', 'activate_days' => 'Had aktifkan waranti (hari selepas bayaran)', 'signup_bonus' => 'Bonus point daftar akaun baharu (0 = tiada)', 'referral_bonus' => 'Point untuk pengajak bagi setiap kawan layak (0 = tiada)'];
    public const RULE_MAX = ['per_rm' => 1000, 'cap' => 1000000, 'expire_months' => 120, 'hold_days' => 90, 'activate_days' => 90, 'signup_bonus' => 100000, 'referral_bonus' => 100000];
    private const RULE_MIN = ['signup_bonus' => 0, 'referral_bonus' => 0];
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
                    if (isset($j[$k]) && is_int($j[$k]) && $j[$k] >= (self::RULE_MIN[$k] ?? 1) && $j[$k] <= self::RULE_MAX[$k]) {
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
            if (isset(self::RULE_MIN[$k]) && !array_key_exists($k, $in)) {
                $v[$k] = $this->rules()[$k];
                continue;
            }
            $s = is_string($in[$k] ?? null) ? trim($in[$k]) : '';
            if (!ctype_digit($s) || (int) $s < (self::RULE_MIN[$k] ?? 1) || (int) $s > self::RULE_MAX[$k]) {
                return ['ok' => false, 'error' => self::RULE_LABELS[$k] . ': masukkan nombor ' . (self::RULE_MIN[$k] ?? 1) . ' hingga ' . self::RULE_MAX[$k] . '.'];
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
                if ($delta > 0) {
                    $this->settleReferral($cid);
                }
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
        $q = $this->db->prepare("SELECT MAX(created_at) FROM fm_v2_point_ledger WHERE customer_id = ? AND ((kind = 'earn' OR kind = 'legacy' OR source_type IN ('signup', 'referral')) AND points > 0)");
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
    /** Hadiah yang pelanggan nampak (item Pointshop aktif dengan point), untuk tab staf. @return list<array<string,mixed>> */
    public function activeGifts(int $offset = 0, int $limit = 0, bool $all = false, string $q = ''): array
    {
        [$qs, $qa] = self::giftSearch($q);
        $st = $this->db->prepare("SELECT it.id, it.sku, it.name, it.point, (it.image IS NOT NULL AND it.image <> '') AS has_image,
              COALESCE(SUM(p.qty), 0) AS qty, MIN(p.id) AS part_id
            FROM fm_v2_items it LEFT JOIN fm_v2_parts p ON p.item_id = it.id
            WHERE it.pointshop = 1 AND it.active = 1 " . ($all ? '' : 'AND it.point > 0 ') . $qs . " GROUP BY it.id, it.sku, it.name, it.point, it.image ORDER BY it.point, it.name, it.id"
            . ($limit > 0 ? ' LIMIT ' . max(0, $offset) . ', ' . $limit : ''));
        $st->execute($qa);
        return $st->fetchAll();
    }

    /** Carian hadiah mengikut nama, SKU atau barcode. @return array{0:string,1:list<string>} */
    private static function giftSearch(string $q): array
    {
        $q = trim($q);
        if ($q === '') {
            return ['', []];
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        return [' AND (it.name LIKE ? OR it.sku LIKE ? OR it.barcode LIKE ?)', [$like, $like, $like]];
    }

    public function activeGiftCount(bool $all = false, string $q = ''): int
    {
        [$qs, $qa] = self::giftSearch($q);
        $st = $this->db->prepare('SELECT COUNT(*) FROM fm_v2_items it WHERE it.pointshop = 1 AND it.active = 1' . ($all ? '' : ' AND it.point > 0') . $qs);
        $st->execute($qa);
        return (int) $st->fetchColumn();
    }

    /** Ubah satu hadiah dari tab Hadiah aktif: point, gambar, atau keluarkan daripada hadiah (stok tidak terjejas). @return array{ok:bool,error?:string} */
    public function saveGift(array $user, int $itemId, string $point, bool $isGift, ?array $img): array
    {
        fm_require($user, 'parts.manage');
        $st = $this->db->prepare('SELECT id FROM fm_v2_items WHERE id = ? AND pointshop = 1 AND active = 1');
        $st->execute([$itemId]);
        if (!$st->fetchColumn()) {
            return ['ok' => false, 'error' => 'Hadiah tidak dijumpai.'];
        }
        $pt = preg_match('/^\d{1,7}$/', trim($point)) ? (int) $point : -1;
        if ($isGift && $pt < 1) {
            return ['ok' => false, 'error' => 'Point tebus mesti nombor 1 atau lebih.'];
        }
        $errors = [];
        if (!(new FmParts($this->db))->setItemImage($itemId, $img, $errors)) {
            return ['ok' => false, 'error' => (string) (reset($errors) ?: 'Gambar tidak sah.')];
        }
        if ($isGift) {
            $this->db->prepare('UPDATE fm_v2_items SET point = ? WHERE id = ?')->execute([$pt, $itemId]);
        } else {
            $this->db->prepare('UPDATE fm_v2_items SET pointshop = 0 WHERE id = ?')->execute([$itemId]);
        }
        return ['ok' => true];
    }

    /** Keluarkan beberapa item daripada hadiah sekali gus (pointshop = 0). Item dan stok kekal. @param list<int> $ids */
    public function removeGifts(array $user, array $ids): int
    {
        fm_require($user, 'parts.manage');
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $i): bool => $i > 0)));
        if (!$ids || count($ids) > 500) {
            return 0;
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $this->db->prepare("UPDATE fm_v2_items SET pointshop = 0 WHERE pointshop = 1 AND id IN ($in)");
        $st->execute($ids);
        return $st->rowCount();
    }

    /** Gambar hadiah untuk pelanggan: hanya item Pointshop aktif, fail dari folder runtime. @return array{path:string,mime:string}|null */
    public function rewardImage(int $id): ?array
    {
        $q = $this->db->prepare('SELECT image FROM fm_v2_items WHERE id = ? AND pointshop = 1 AND active = 1 AND point > 0');
        $q->execute([$id]);
        $name = (string) ($q->fetchColumn() ?: '');
        if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name, $m)) {
            return null;
        }
        $path = FmParts::imageDir() . '/' . $name;
        if (!is_file($path) || is_link($path)) {
            return null;
        }
        return ['path' => $path, 'mime' => ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$m[1]]];
    }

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

    public const PER_PAGE = 10;

    /**
     * Senarai/cari pelanggan, 10 setiap halaman. Owner boleh lihat senarai penuh tanpa carian; staf mesti cari dahulu.
     * @return array{rows:list<array<string,mixed>>,total:int,pages:int,page:int}
     */
    public function search(array $user, string $q, int $page = 1): array
    {
        fm_require($user, 'point.manage');
        $q = trim($q);
        $empty = ['rows' => [], 'total' => 0, 'pages' => 1, 'page' => 1];
        if ($q === '' && ($user['role'] ?? '') !== 'owner') {
            return $empty;
        }
        $where = '1=1';
        $args = [];
        if ($q !== '') {
            $digits = preg_replace('/\D/', '', $q) ?? '';
            $where = '(c.phone LIKE ? OR c.name LIKE ?)';
            $args = ['%' . ($digits !== '' ? $digits : '@@') . '%', '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%'];
        }
        $cnt = $this->db->prepare('SELECT COUNT(*) FROM fm_v2_customers c WHERE ' . $where);
        $cnt->execute($args);
        $total = (int) $cnt->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $st = $this->db->prepare('SELECT c.id, c.name, c.phone, (c.password_hash IS NOT NULL) AS registered, COALESCE((SELECT SUM(l.points) FROM fm_v2_point_ledger l WHERE l.customer_id = c.id), 0) AS total
            FROM fm_v2_customers c WHERE ' . $where . ' ORDER BY c.name, c.id LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE));
        $st->execute($args);
        return ['rows' => $st->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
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

    // ---------------------------------------------------------------- profil & jemput kawan

    /** Kod jemputan pelanggan: ID + tanda HMAC (tidak boleh diteka). */
    public static function refCode(int $cid): string
    {
        $secret = (string) (fm_private_config()['password'] ?? '');
        return $cid . 'x' . substr(hash_hmac('sha256', 'fm-point-ref|' . $cid, $secret), 0, 8);
    }

    /** ID pengajak jika kod sah dan akaunnya berdaftar & aktif, jika tidak null. */
    public function referrerFromCode(string $code): ?int
    {
        if (preg_match('/^(\d{1,9})x([0-9a-f]{8})$/', $code, $m) !== 1 || !hash_equals(self::refCode((int) $m[1]), $code)) {
            return null;
        }
        $q = $this->db->prepare('SELECT id FROM fm_v2_customers WHERE id = ? AND active = 1 AND password_hash IS NOT NULL');
        $q->execute([(int) $m[1]]);
        $id = $q->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /** Nombor ini sudah ada rekod (pelanggan, tiket atau jualan)? Jika ya, mesti daftar melalui QR resit. */
    public function phoneKnown(string $phone): bool
    {
        if ($this->customerByPhone($phone) !== null) {
            return true;
        }
        [$a, $b] = self::variants($phone);
        foreach (['fm_v2_repairs', 'fm_v2_sales'] as $t) {
            $q = $this->db->prepare('SELECT 1 FROM ' . $t . ' WHERE ' . sprintf(self::PHONE_SQL, 'customer_phone') . ' IN (?, ?) LIMIT 1');
            $q->execute([$a, $b]);
            if ($q->fetchColumn()) {
                return true;
            }
        }
        return false;
    }

    /**
     * Daftar melalui pautan jemputan: hanya untuk nombor yang belum ada sebarang rekod. Bonus daftar ditahan sehingga bayaran pertama
     * (bersama point jemputan untuk pengajak), supaya akaun palsu tidak boleh mengutip point.
     * @return array{ok:bool,error?:string,id?:int}
     */
    public function registerReferred(string $phone, string $name, string $password, int $referrer): array
    {
        if (strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
            return ['ok' => false, 'error' => 'Kata laluan mesti 8 hingga 72 aksara.'];
        }
        if ($this->phoneKnown($phone)) {
            return ['ok' => false, 'error' => 'Nombor ini sudah ada rekod di Fix Mobile. Sila daftar menggunakan pautan QR pada resit anda, atau tanya di cawangan.'];
        }
        $n = mb_substr(trim($name), 0, 100);
        try {
            $this->db->prepare('INSERT INTO fm_v2_customers (phone, name, password_hash, referred_by) VALUES (?, ?, ?, ?)')
                ->execute([$phone, $n === '' ? null : $n, password_hash($password, PASSWORD_DEFAULT), $referrer]);
        } catch (PDOException) {
            return ['ok' => false, 'error' => 'Nombor ini sudah ada rekod di Fix Mobile. Sila daftar menggunakan pautan QR pada resit anda, atau tanya di cawangan.'];
        }
        return ['ok' => true, 'id' => (int) $this->db->lastInsertId()];
    }

    /**
     * Dipanggil dalam transaksi bila pelanggan jemputan mendapat point pembelian: lepaskan bonus daftar (sekali) dan beri pengajak
     * point jemputan (sekali bagi setiap kawan).
     */
    private function settleReferral(int $cid): void
    {
        $q = $this->db->prepare('SELECT referred_by FROM fm_v2_customers WHERE id = ?');
        $q->execute([$cid]);
        $ref = $q->fetchColumn();
        if ($ref === false || $ref === null) {
            return;
        }
        $rules = $this->rules();
        if ($rules['signup_bonus'] > 0) {
            $h = $this->db->prepare("SELECT 1 FROM fm_v2_point_ledger WHERE customer_id = ? AND source_type = 'signup' LIMIT 1");
            $h->execute([$cid]);
            if (!$h->fetchColumn()) {
                $this->db->prepare("INSERT INTO fm_v2_point_ledger (customer_id, kind, points, source_type, note) VALUES (?, 'adjust', ?, 'signup', 'Bonus daftar akaun baharu')")->execute([$cid, $rules['signup_bonus']]);
            }
        }
        if ($rules['referral_bonus'] > 0) {
            $a = $this->db->prepare("SELECT id FROM fm_v2_customers WHERE id = ? AND active = 1 AND id <> ?");
            $a->execute([(int) $ref, $cid]);
            if ($a->fetchColumn()) {
                $h = $this->db->prepare("SELECT 1 FROM fm_v2_point_ledger WHERE customer_id = ? AND source_type = 'referral' AND source_id = ? LIMIT 1");
                $h->execute([(int) $ref, $cid]);
                if (!$h->fetchColumn()) {
                    $this->db->prepare("INSERT INTO fm_v2_point_ledger (customer_id, kind, points, source_type, source_id, note) VALUES (?, 'adjust', ?, 'referral', ?, 'Jemputan kawan yang layak')")->execute([(int) $ref, $rules['referral_bonus'], $cid]);
                }
            }
        }
    }

    /** @return array{invited:int,qualified:int} */
    public function referralStats(int $cid): array
    {
        $q = $this->db->prepare('SELECT COUNT(*) FROM fm_v2_customers WHERE referred_by = ?');
        $q->execute([$cid]);
        $r = $this->db->prepare("SELECT COUNT(*) FROM fm_v2_point_ledger WHERE customer_id = ? AND source_type = 'referral'");
        $r->execute([$cid]);
        return ['invited' => (int) $q->fetchColumn(), 'qualified' => (int) $r->fetchColumn()];
    }

    /** @return array<string,mixed> */
    public function profile(int $cid): array
    {
        $q = $this->db->prepare('SELECT id, phone, name, email, birth_date, address, created_at, last_login_at FROM fm_v2_customers WHERE id = ?');
        $q->execute([$cid]);
        return $q->fetch() ?: [];
    }

    /** Kemas kini maklumat diri oleh pelanggan sendiri. No. telefon tidak boleh ditukar. @return array{ok:bool,error?:string} */
    public function updateProfile(int $cid, string $name, string $birth, string $email, string $address): array
    {
        $name = trim($name);
        $email = trim($email);
        $address = trim(preg_replace('/\s+/u', ' ', $address) ?? '');
        if ($name === '' || mb_strlen($name) > 100) {
            return ['ok' => false, 'error' => 'Nama diperlukan (maksimum 100 aksara).'];
        }
        $bd = null;
        if ($birth !== '') {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $birth);
            if ($d === false || $d->format('Y-m-d') !== $birth || $birth < '1900-01-01' || $birth > date('Y-m-d')) {
                return ['ok' => false, 'error' => 'Tarikh lahir tidak sah.'];
            }
            $bd = $birth;
        }
        if ($email !== '' && (mb_strlen($email) > 100 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            return ['ok' => false, 'error' => 'Emel tidak sah.'];
        }
        if (mb_strlen($address) > 255) {
            return ['ok' => false, 'error' => 'Alamat terlalu panjang (maksimum 255 aksara).'];
        }
        $this->db->prepare('UPDATE fm_v2_customers SET name = ?, birth_date = ?, email = ?, address = ? WHERE id = ?')
            ->execute([$name, $bd, $email === '' ? null : $email, $address === '' ? null : $address, $cid]);
        return ['ok' => true];
    }

    // ---------------------------------------------------------------- lupa kata laluan

    public const RESET_TTL = 1800;      // pautan sah 30 minit
    public const RESET_COOLDOWN = 120;  // 1 pautan setiap 2 minit bagi satu akaun

    /**
     * Cipta pautan set semula (yang lama terbatal). Disimpan dalam fm_v2_settings (creset:<id>) sebagai hash|tamat|dicipta|staf, tiada SQL baharu.
     * @return ?string token "<id>.<64 hex>", atau null jika akaun tiada/belum berdaftar/tidak aktif atau terlalu kerap.
     */
    public function resetCreate(string $phone, ?int $staffId = null): ?string
    {
        $c = $this->customerByPhone($phone);
        if ($c === null || $c['password_hash'] === null || (int) $c['active'] !== 1) {
            return null;
        }
        $name = 'creset:' . (int) $c['id'];
        $q = $this->db->prepare('SELECT value FROM fm_v2_settings WHERE name = ?');
        $q->execute([$name]);
        $old = explode('|', (string) $q->fetchColumn());
        if (count($old) >= 3 && time() - (int) $old[2] < self::RESET_COOLDOWN) {
            return null;
        }
        $raw = bin2hex(random_bytes(32));
        $this->db->prepare('INSERT INTO fm_v2_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')
            ->execute([$name, hash('sha256', $raw) . '|' . (time() + self::RESET_TTL) . '|' . time() . '|' . (int) $staffId]);
        return (int) $c['id'] . '.' . $raw;
    }

    /** @return ?array{id:int,phone:string} pelanggan jika pautan masih sah. */
    public function resetLookup(mixed $token): ?array
    {
        if (!is_string($token) || preg_match('/^(\d{1,9})\.([0-9a-f]{64})$/D', $token, $m) !== 1) {
            return null;
        }
        $q = $this->db->prepare('SELECT value FROM fm_v2_settings WHERE name = ?');
        $q->execute(['creset:' . (int) $m[1]]);
        $v = explode('|', (string) $q->fetchColumn());
        if (count($v) < 3 || !hash_equals($v[0], hash('sha256', $m[2])) || (int) $v[1] < time()) {
            return null;
        }
        $c = $this->db->prepare('SELECT id, phone FROM fm_v2_customers WHERE id = ? AND active = 1 AND password_hash IS NOT NULL');
        $c->execute([(int) $m[1]]);
        $row = $c->fetch();
        return $row ? ['id' => (int) $row['id'], 'phone' => (string) $row['phone']] : null;
    }

    /** Tetapkan kata laluan baharu dengan pautan yang sah (sekali guna). @return array{ok:bool,error?:string} */
    public function resetComplete(mixed $token, string $password): array
    {
        if (strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
            return ['ok' => false, 'error' => 'Kata laluan mesti 8 hingga 72 aksara.'];
        }
        $this->db->beginTransaction();
        try {
            $l = $this->resetLookup($token);
            if ($l === null) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Pautan tidak sah atau sudah tamat. Minta pautan baharu.'];
            }
            $this->db->prepare('SELECT id FROM fm_v2_customers WHERE id = ? FOR UPDATE')->execute([$l['id']]);
            $this->db->prepare('UPDATE fm_v2_customers SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $l['id']]);
            $this->db->prepare('DELETE FROM fm_v2_settings WHERE name = ?')->execute(['creset:' . $l['id']]);
            $this->db->commit();
            return ['ok' => true];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /** Hantar pautan set semula ke emel profil (cara sama seperti setup akaun staf). */
    public static function resetSendMail(string $to, string $link): void
    {
        $cfg = fm_private_config();
        $from = is_string($cfg['mail_from'] ?? null) && filter_var($cfg['mail_from'], FILTER_VALIDATE_EMAIL) !== false && !preg_match('/[\r\n]/', $cfg['mail_from']) ? $cfg['mail_from'] : 'noreply@fixmobile.my';
        $body = "Salam,\r\n\r\nKami terima permintaan set semula kata laluan akaun pelanggan Fix Mobile anda. Klik pautan ini untuk memilih kata laluan baharu:\r\n\r\n$link\r\n\r\nPautan sah 30 minit dan hanya boleh digunakan sekali. Jika anda tidak memintanya, abaikan emel ini dan kata laluan anda kekal.\r\n";
        if (!mail($to, 'Fix Mobile: set semula kata laluan', $body, "From: Fix Mobile <$from>\r\nContent-Type: text/plain; charset=UTF-8")) {
            throw new RuntimeException('mail');
        }
    }

    /** Emel profil pelanggan (untuk hantar pautan), atau null. */
    public function resetEmail(string $phone): ?string
    {
        $c = $this->customerByPhone($phone);
        if ($c === null) {
            return null;
        }
        $q = $this->db->prepare('SELECT email FROM fm_v2_customers WHERE id = ?');
        $q->execute([(int) $c['id']]);
        $e = strtolower(trim((string) $q->fetchColumn()));
        return $e !== '' && strlen($e) <= 120 && filter_var($e, FILTER_VALIDATE_EMAIL) !== false && !preg_match('/[\r\n]/', $e) ? $e : null;
    }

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
            $lg = $this->db->prepare('SELECT legacy_id FROM fm_v2_customers WHERE id = ?');
            $lg->execute([$cid]);
            $isOld = $lg->fetchColumn() !== null;
            $st = $this->db->prepare('UPDATE fm_v2_customers SET password_hash = ? WHERE id = ? AND password_hash IS NULL AND active = 1');
            $st->execute([password_hash($password, PASSWORD_DEFAULT), $cid]);
            if ($st->rowCount() !== 1) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Akaun ini sudah didaftarkan. Sila log masuk.'];
            }
            // Bonus daftar: sekali sahaja bagi setiap nombor; pelanggan import sistem lama tidak layak.
            $bonus = $this->rules()['signup_bonus'];
            if ($bonus > 0 && !$isOld) {
                $has = $this->db->prepare("SELECT 1 FROM fm_v2_point_ledger WHERE customer_id = ? AND source_type = 'signup' LIMIT 1");
                $has->execute([$cid]);
                if (!$has->fetchColumn()) {
                    $this->db->prepare("INSERT INTO fm_v2_point_ledger (customer_id, kind, points, source_type, note) VALUES (?, 'adjust', ?, 'signup', 'Bonus daftar akaun baharu')")->execute([$cid, $bonus]);
                }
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

    /** Tarikh (Y-m-d) mulai invois baharu perlu pengaktifan waranti setahun; ditetapkan oleh SQL semasa import. Invois dibayar sebelum itu kekal dengan waranti asal. */
    public function cutover(): ?string
    {
        $q = $this->db->prepare("SELECT value FROM fm_v2_settings WHERE name = 'warranty_act_from'");
        $q->execute();
        $v = $q->fetchColumn();
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 ? $v : null;
    }

    /** Baris tiket/jualan boleh diaktifkan pelanggan (waranti setahun): tetapan item Inventori = 12 bulan, atau baris itu sendiri dipilih 12 bulan. */
    private static function oneYearLine(mixed $itemW, mixed $own): bool
    {
        return (int) $itemW === 12 || ($own !== null && (int) $own === 12);
    }

    /**
     * Hari waranti basic tiket repair: yang staf tetapkan pada tiket (sentiasa terpakai). Tiket yang waranti harinya sudah 365+ kerana baris 12 bulan
     * (hanya melalui pengaktifan) memakai baris lain yang bukan 12 bulan sahaja.
     * @param list<array<string,mixed>> $lines baris dengan 'own' dan 'item_w'
     */
    private static function basicDays(int $ticketDays, array $lines): int
    {
        if ($ticketDays < self::WARRANTY_DAYS) {
            return $ticketDays;
        }
        $other = 0;
        foreach ($lines as $l) {
            if (!self::oneYearLine($l['item_w'], $l['own'])) {
                $other = max($other, FmPos::warrantyDays((int) ($l['own'] ?? $l['item_w'])));
            }
        }
        return $other;
    }

    /**
     * Tiket repair (baris tiket/senarai waranti): waranti yang staf pilih pada tiket ialah waranti basic dan sentiasa terpakai.
     * Jika item ditetapkan waranti setahun di Inventori, pelanggan boleh mengaktifkannya (dalam had hari selepas bayaran); selepas aktif jumlahnya
     * 12 bulan dari tarikh bayaran (menggantikan basic, kecuali basic lebih panjang). Tidak diaktifkan: basic kekal.
     * Tiket sebelum tarikh mula, atau tanpa baris setahun, tidak diubah.
     * @param array<string,mixed> $r
     * @return array<string,mixed>
     */
    public static function adjustTicket(PDO $db, array $r): array
    {
        $r['warranty_note'] = null;
        if (empty($r['collected_at']) || !isset($r['id'])) {
            return $r;
        }
        try {
            $self = new self($db);
            $cut = $self->cutover();
            if ($cut === null) {
                return $r;
            }
            $id = (int) $r['id'];
            $pq = $db->prepare("SELECT MAX(created_at) FROM fm_v2_repair_payments WHERE repair_id = ? AND type = 'payment'");
            $pq->execute([$id]);
            $paid = $pq->fetchColumn();
            if (!is_string($paid) || substr($paid, 0, 10) < $cut) {
                return $r;
            }
            $lq = $db->prepare('SELECT rp.id, rp.warranty_months AS own, it.warranty_months AS item_w FROM fm_v2_repair_parts rp JOIN fm_v2_parts p ON p.id = rp.part_id JOIN fm_v2_items it ON it.id = p.item_id WHERE rp.repair_id = ?');
            $lq->execute([$id]);
            $lines = $lq->fetchAll();
            $oneYear = [];
            foreach ($lines as $l) {
                if (self::oneYearLine($l['item_w'], $l['own'])) {
                    $oneYear[] = (int) $l['id'];
                }
            }
            if (!$oneYear) {
                return $r;
            }
            $basic = self::basicDays((int) ($r['warranty_days'] ?? 0), $lines);
            $extra = (int) ($r['warranty_extra_days'] ?? 0);
            $basicUntil = ($basic + $extra) > 0 ? date('Y-m-d', strtotime(substr((string) $r['collected_at'], 0, 10) . ' +' . ($basic + $extra) . ' days')) : null;
            $in = implode(',', array_fill(0, count($oneYear), '?'));
            $aq = $db->prepare("SELECT MAX(ends_on) FROM fm_v2_warranty_acts WHERE kind = 'repair' AND line_id IN ($in)");
            $aq->execute($oneYear);
            $ends = $aq->fetchColumn();
            if (is_string($ends)) {
                $actUntil = date('Y-m-d', strtotime($ends . ' +' . $extra . ' days'));
                $r['warranty_until'] = $basicUntil !== null && $basicUntil > $actUntil ? $basicUntil : $actUntil;
                $r['warranty_note'] = 'Waranti setahun diaktifkan pelanggan';
                return $r;
            }
            $r['warranty_until'] = $basicUntil;
            $r['warranty_note'] = 'Waranti setahun belum diaktifkan pelanggan';
        } catch (Throwable $e) {
            error_log('Fix Mobile waranti setahun semakan gagal: ' . $e::class);
        }
        return $r;
    }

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
        $cut = $this->cutover();
        $out = [];
        $repairSvc = new FmRepair($this->db);
        $rq = $this->db->prepare('SELECT r.id, r.ticket_no, r.branch_id, b.name AS branch_name, r.device_brand, r.device_model, r.status, r.warranty_days FROM fm_v2_repairs r JOIN fm_v2_branches b ON b.id = r.branch_id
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
            $lq = $this->db->prepare('SELECT rp.id, it.name, rp.qty, COALESCE(rp.warranty_months, it.warranty_months) AS wm, rp.warranty_months AS own, it.warranty_months AS item_w FROM fm_v2_repair_parts rp JOIN fm_v2_parts p ON p.id = rp.part_id JOIN fm_v2_items it ON it.id = p.item_id WHERE rp.repair_id = ? ORDER BY rp.id');
            $lq->execute([(int) $r['id']]);
            $rlines = $lq->fetchAll();
            $basic = self::basicDays((int) $r['warranty_days'], $rlines);
            foreach ($rlines as &$rl) {
                $rl['basic'] = $rl['own'] !== null && (int) $rl['own'] !== 12 ? FmPos::warrantyDays((int) $rl['own']) : $basic;
                if (self::oneYearLine($rl['item_w'], $rl['own'])) {
                    $rl['wm'] = 12;
                }
            }
            unset($rl);
            $earn->execute([$cid, 'repair', (int) $r['id']]);
            $out[] = ['kind' => 'repair', 'id' => (int) $r['id'], 'no' => (string) ($r['ticket_no'] ?? ('#' . $r['id'])), 'branch' => $r['branch_name'], 'title' => trim($r['device_brand'] . ' ' . $r['device_model']),
                'total_sen' => (int) $sum['total_sen'], 'paid_at' => $paid, 'points' => (int) $earn->fetchColumn(),
                'lines' => $this->lineStates('repair', $rlines, $acts, $paid, (int) $rules['activate_days'], $today, (int) $r['id'], $cut)];
        }
        $sq = $this->db->prepare("SELECT s.id, s.sale_no, b.name AS branch_name, s.total_sen, s.created_at FROM fm_v2_sales s JOIN fm_v2_branches b ON b.id = s.branch_id
            WHERE " . sprintf(self::PHONE_SQL, 's.customer_phone') . " IN (?, ?) AND s.status = 'paid' ORDER BY s.id DESC LIMIT 40");
        $sq->execute([$a, $b]);
        foreach ($sq->fetchAll() as $s) {
            $lq = $this->db->prepare('SELECT si.id, si.name, si.qty, IF(si.warranty_days = ' . self::WARRANTY_DAYS . ' OR it.warranty_months = 12, 12, 0) AS wm, si.warranty_days AS wd, IF(si.warranty_days = ' . self::WARRANTY_DAYS . ', 0, si.warranty_days) AS basic
                FROM fm_v2_sale_items si LEFT JOIN fm_v2_parts p ON p.id = si.part_id LEFT JOIN fm_v2_items it ON it.id = p.item_id WHERE si.sale_id = ? AND si.qty > COALESCE(si.refunded_qty, 0) ORDER BY si.id');
            $lq->execute([(int) $s['id']]);
            $earn->execute([$cid, 'sale', (int) $s['id']]);
            $out[] = ['kind' => 'sale', 'id' => (int) $s['id'], 'no' => (string) $s['sale_no'], 'branch' => $s['branch_name'], 'title' => 'Opay',
                'total_sen' => (int) $s['total_sen'], 'paid_at' => (string) $s['created_at'], 'points' => (int) $earn->fetchColumn(),
                'lines' => $this->lineStates('sale', $lq->fetchAll(), $acts, (string) $s['created_at'], (int) $rules['activate_days'], $today, (int) $s['id'], $cut)];
        }
        usort($out, static fn (array $x, array $y): int => strcmp((string) $y['paid_at'], (string) $x['paid_at']));
        return $out;
    }

    /** Tempoh waranti dalam hari sebagai teks: 0 = tiada, 7 = 1 minggu, selain itu bulan. */
    public static function basicText(int $days): string
    {
        return $days <= 0 ? 'tiada' : ($days === 7 ? '1 minggu' : max(1, (int) round($days / 30)) . ' bulan');
    }

    /** Sebab baris tidak boleh diaktifkan (item tiada waranti setahun): teks sebenar waranti baris itu, bukan "-". */
    private static function noActivationReason(string $kind, array $l): string
    {
        if ($kind === 'sale') {
            $d = (int) ($l['wd'] ?? 0);
            return $d <= 0 ? 'Tiada waranti' : 'Waranti ' . self::basicText($d);
        }
        if (!empty($l['own'])) {
            $m = (int) $l['wm'];
            return ($m <= 0 ? 'Tiada waranti' : ($m === 99 ? 'Waranti 1 minggu' : 'Waranti ' . $m . ' bulan')) . ' (dipilih pada tiket)';
        }
        $b = (int) ($l['basic'] ?? 0);
        return $b > 0 ? 'Waranti ' . self::basicText($b) : 'Tiada waranti';
    }

    /** @return list<array<string,mixed>> */
    private function lineStates(string $kind, array $lines, array $acts, string $paidAt, int $days, string $today, int $invoiceId, ?string $cut): array
    {
        $out = [];
        $deadline = $paidAt !== '' ? date('Y-m-d', strtotime(substr($paidAt, 0, 10) . ' +' . $days . ' days')) : null;
        foreach ($lines as $l) {
            $act = $acts[$kind . ':' . $l['id']] ?? null;
            $oneYear = (int) $l['wm'] === 12;
            $legacy = $oneYear && $act === null && $cut !== null && $paidAt !== '' && substr($paidAt, 0, 10) < $cut;
            $state = !$oneYear ? 'none' : ($act !== null ? 'active' : ($legacy ? 'legacy' : (($deadline !== null && $today <= $deadline) ? 'can' : 'expired')));
            $out[] = ['id' => (int) $l['id'], 'name' => (string) $l['name'], 'qty' => (int) $l['qty'], 'months' => (int) $l['wm'], 'state' => $state, 'deadline' => $deadline, 'ends_on' => $act['ends_on'] ?? null, 'invoice' => $invoiceId,
                'basic' => (int) ($l['basic'] ?? 0), 'basic_text' => self::basicText((int) ($l['basic'] ?? 0)),
                'why' => $state === 'none' ? self::noActivationReason($kind, $l) : ''];
        }
        return $out;
    }

    /**
     * Pelanggan aktifkan waranti setahun sendiri. Semakan di pelayan: baris mesti dalam invois nombor telefon akaun ini,
     * invois dibayar penuh, waranti 12 bulan, belum diaktifkan, dan dalam had hari selepas bayaran.
     * @return array{ok:bool,error?:string}
     */
    public function activate(int $cid, string $kind, int $lineId, bool $byOwner = false): array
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
            if ($l['state'] !== 'can' && !($byOwner && $l['state'] === 'expired')) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => $l['state'] === 'expired' ? 'Tempoh mengaktifkan waranti sudah tamat. Hubungi cawangan.' : ($l['state'] === 'legacy' ? 'Invois ini mengikut waranti asalnya dan tidak perlu diaktifkan.' : 'Item ini tiada waranti setahun.')];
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
            $url = 'https://' . $host . '/akaun.php?d=' . $phone . '&k=' . self::regKey($phone);
            $h .= '<p>Imbas untuk daftar akaun, tebus hadiah dan aktifkan waranti:</p><div class="fm-rec-qr">' . FmQr::svg($url, 3) . '</div><p class="fm-rec-url">' . $e($host . '/akaun.php?d=' . $phone . '&k=' . self::regKey($phone)) . '</p>';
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

    public static function pelanggan(array $user, string $q, array $res, ?array $cust, array $bal, array $history, string $csrf, string $resetUrl = '', array $invoices = []): string
    {
        $h = '<form method="get" action="point.php" class="panel fm-card inline"><input type="hidden" name="view" value="pelanggan"><label class="grow">Cari nama atau no. telefon<input type="search" name="q" value="' . fe($q) . '" maxlength="60" autofocus></label><button type="submit">Cari</button></form>';
        if ($cust === null) {
            if ($q !== '' || ($user['role'] ?? '') === 'owner') {
                $found = $res['rows'];
                $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Nama</th><th>Telefon</th><th>Point</th><th>Akaun</th><th></th></tr></thead><tbody>';
                if (!$found) {
                    $h .= '<tr><td colspan="5" class="muted">Tiada pelanggan dijumpai.</td></tr>';
                }
                foreach ($found as $f) {
                    $h .= '<tr><td class="l">' . fe($f['name'] ?? '-') . '</td><td>' . fe(self::mask((string) $f['phone'])) . '</td><td>' . number_format((int) $f['total']) . '</td><td>' . ((int) $f['registered'] ? 'Berdaftar' : 'Belum') . '</td><td><a class="btn ghost" href="point.php?view=pelanggan&amp;id=' . (int) $f['id'] . '">Buka</a></td></tr>';
                }
                $h .= '</tbody></table></div>';
                if ($res['pages'] > 1) {
                    $h .= FmRepairPages::roundPager($res['page'], $res['pages'], $res['total'], 'pelanggan', static fn (int $n): string => 'point.php?view=pelanggan&q=' . rawurlencode($q) . '&page=' . $n);
                }
            } else {
                $h .= '<p class="muted small">Taip nama atau no. telefon untuk mencari pelanggan.</p>';
            }
            return $h;
        }
        $h .= '<section class="panel fm-card"><h2>' . fe($cust['name'] ?? 'Pelanggan') . ' &middot; ' . fe(self::mask((string) $cust['phone'])) . '</h2><p>Baki: <b>' . number_format($bal['total']) . '</b> point (boleh guna ' . number_format($bal['available']) . ', ditahan ' . number_format($bal['held']) . ')'
            . ($bal['expires'] !== null ? ' &middot; tamat ' . fe(date('d/m/Y', strtotime($bal['expires']))) : '') . '<br><span class="muted small">' . ((int) $cust['registered'] ? 'Akaun berdaftar' : 'Belum daftar akaun') . ($cust['last_login_at'] ? ' &middot; log masuk terakhir ' . fe(self::when((string) $cust['last_login_at'])) : '') . '</span></p>';
        if ((int) $cust['registered'] === 1) {
            $h .= '<form method="post" action="point.php" class="inline">' . self::hidden($csrf, 'resetlink') . '<input type="hidden" name="id" value="' . (int) $cust['id'] . '"><button type="submit" class="ghost">Pautan set semula kata laluan</button><span class="muted small">Untuk pelanggan yang lupa kata laluan dan tiada emel. Semak identiti dahulu.</span></form>';
        }
        if ($resetUrl !== '') {
            $h .= '<div class="fm-cus-reset"><p><b>Pautan set semula (sah 30 minit, sekali guna).</b> Minta pelanggan imbas kod ini dengan telefonnya, atau hantar pautan kepadanya. Staf tidak nampak kata laluan baharu.</p>' . FmQr::svg($resetUrl, 4) . '<p class="fm-rec-url">' . fe($resetUrl) . '</p></div>';
        }
        if (($user['role'] ?? '') === 'owner') {
            $h .= '<form method="post" action="point.php" class="inline">' . self::hidden($csrf, 'adjust') . '<input type="hidden" name="id" value="' . (int) $cust['id'] . '"><label>Pelarasan point (+/-)<input name="points" inputmode="numeric" maxlength="8" required></label><label class="grow">Sebab<input name="reason" maxlength="200" required></label><button type="submit">Laras</button></form>';
        }
        $h .= '</section>' . self::invoisStaf($user, $cust, $invoices, $csrf) . '<section class="panel fm-card"><h2>Sejarah point</h2><div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Tarikh</th><th>Jenis</th><th>Cawangan</th><th>Nota</th><th>Point</th></tr></thead><tbody>';
        $kinds = ['earn' => 'Pembelian', 'redeem' => 'Tebus hadiah', 'expire' => 'Tamat tempoh', 'adjust' => 'Pelarasan', 'legacy' => 'Baki sistem lama'];
        foreach ($history as $r) {
            $n = (int) $r['points'];
            $h .= '<tr><td>' . fe(self::when((string) $r['created_at'])) . '</td><td>' . fe(match ((string) ($r['source_type'] ?? '')) { 'signup' => 'Bonus daftar akaun', 'referral' => 'Jemputan kawan', default => $kinds[$r['kind']] ?? $r['kind'] }) . '</td><td>' . fe($r['branch_name'] ?? '') . '</td><td class="l">' . fe($r['note'] ?? '') . '</td><td>' . ($n > 0 ? '+' : '') . number_format($n) . '</td></tr>';
        }
        return $h . '</tbody></table></div></section>';
    }

    /** Invois dibayar pelanggan (nombor telefon pada resit) dengan waranti; hanya owner boleh mengaktifkan, tanpa had hari. */
    private static function invoisStaf(array $user, array $cust, array $invoices, string $csrf): string
    {
        $owner = ($user['role'] ?? '') === 'owner';
        $d = static fn (string $v): string => $v !== '' ? date('d/m/Y', strtotime(substr($v, 0, 10))) : '-';
        $rows = '';
        foreach ($invoices as $inv) {
            foreach ($inv['lines'] as $l) {
                $no = $inv['kind'] === 'repair' ? '<a href="repair.php?id=' . (int) $inv['id'] . '">' . fe((string) $inv['no']) . '</a>' : fe((string) $inv['no']);
                $basic = (int) $l['basic'] > 0 ? ' <span class="muted small">Basic: ' . fe((string) $l['basic_text']) . '</span>' : '';
                $btn = $owner ? '<form method="post" action="point.php" class="fm-pt-act">' . self::hidden($csrf, 'activate') . '<input type="hidden" name="id" value="' . (int) $cust['id'] . '"><input type="hidden" name="kind" value="' . fe((string) $inv['kind']) . '"><input type="hidden" name="line" value="' . (int) $l['id'] . '"><button type="submit">Aktifkan</button></form>' : '';
                $st = match ((string) $l['state']) {
                    'active' => '<span class="fm-cus-st fm-cus-st-done">Aktif hingga ' . fe($d((string) $l['ends_on'])) . '</span>',
                    'can' => $btn . '<span class="muted small">pelanggan sebelum ' . fe($d((string) $l['deadline'])) . '</span>' . $basic,
                    'expired' => $btn . '<span class="muted small">had pelanggan tamat ' . fe($d((string) $l['deadline'])) . '</span>' . $basic,
                    'legacy' => '<span class="muted small">Waranti asal</span>',
                    default => '<span class="muted small">' . fe((string) $l['why']) . '</span>',
                };
                $rows .= '<tr><td>' . $no . '</td><td>' . fe($d((string) $inv['paid_at'])) . '</td><td class="l">' . fe((string) $l['name']) . ((int) $l['qty'] > 1 ? ' &times;' . (int) $l['qty'] : '') . ((int) $l['months'] === 12 ? ' <span class="fm-pill fm-ok">12 bulan</span>' : '') . '</td><td>' . $st . '</td></tr>';
            }
        }
        return '<section class="panel fm-card"><h2>Invois dibayar &amp; waranti</h2>' . ($rows === ''
            ? '<p class="muted small">Tiada invois dibayar penuh untuk nombor telefon ini.</p>'
            : '<div class="fm-table-wrap"><table class="fm-list fm-pt-invt"><thead><tr><th>Invois</th><th>Tarikh bayar</th><th>Item</th><th>Waranti</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
            . ($owner ? '<p class="muted small">Owner boleh mengaktifkan waranti setahun tanpa had hari; tempoh 12 bulan dikira dari tarikh bayaran.</p>' : '')) . '</section>';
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

    /**
     * Senarai hadiah yang pelanggan nampak (item Pointshop aktif). Ubah point/gambar dalam pop-up di halaman ini; tanda beberapa baris untuk keluarkan.
     * @param list<array<string,mixed>> $rows
     */
    public static function hadiah(array $rows, bool $canEdit, bool $thumbs, string $csrf = '', int $page = 1, int $pages = 1, int $total = 0, string $q = ''): string
    {
        return self::giftTable($rows, $canEdit, $thumbs, $csrf, $page, $pages, $total, 'hadiah', $q);
    }

    /** Jadual hadiah dengan edit pop-up dan keluarkan sekali gus; $view = tab asal (hadiah atau tetapan) untuk kembali selepas simpan. */
    public static function giftTable(array $rows, bool $canEdit, bool $thumbs, string $csrf, int $page, int $pages, int $total, string $view, string $q = ''): string
    {
        $total = $total > 0 ? $total : count($rows);
        $cols = $canEdit ? 6 : 4;
        $all = $view === 'tetapan';
        $h = '<section class="panel fm-card"><div class="fm-section-head"><h2>' . ($all ? 'Hadiah (item Pointshop)' : 'Hadiah aktif') . '</h2><span class="muted small">' . $total . ($all ? ' item Pointshop &middot; point 0 tidak dipaparkan kepada pelanggan' : ' hadiah &middot; dipaparkan kepada pelanggan') . '</span></div>';
        $h .= '<form method="get" action="point.php" class="fm-gift-q" data-fm-auto><input type="hidden" name="view" value="' . fe($view) . '"><label class="grow">Cari nama atau barcode<input type="search" name="q" value="' . fe($q) . '" maxlength="60" placeholder="Nama, SKU atau barcode"></label>' . ($q !== '' ? '<a class="btn ghost" href="point.php?view=' . fe($view) . '">Reset</a>' : '') . '</form>';
        if ($canEdit) {
            $h .= '<form id="fm-gift-bulk" method="post" action="point.php">' . self::hidden($csrf, 'gift_remove') . '<input type="hidden" name="page" value="' . $page . '"><input type="hidden" name="back" value="' . fe($view) . '"><input type="hidden" name="q" value="' . fe($q) . '"></form>'
                . '<div class="fm-gift-bar"><button type="button" class="ghost" data-fm-smart-open="fm-gift-rm">Keluarkan yang ditanda daripada hadiah</button><span class="muted small">Item kekal dalam stok.</span></div>'
                . '<dialog class="fm-smart-dialog" id="fm-gift-rm"><h3>Keluarkan daripada hadiah?</h3><p>Item yang ditanda tidak lagi dipaparkan kepada pelanggan. Item dan stok tidak berubah; hadiah boleh ditetapkan semula di Inventori.</p><div class="fm-btn-row"><button type="submit" form="fm-gift-bulk">Keluarkan</button><button type="button" class="ghost" data-fm-smart-close>Batal</button></div></dialog>';
        }
        $h .= '<div class="fm-table-wrap"><table class="fm-list fm-pt-gifts"><thead><tr>' . ($canEdit ? '<th><input type="checkbox" data-fm-checkall aria-label="Tanda semua"></th>' : '') . '<th>Gambar</th><th>Hadiah</th><th>Point</th><th>Stok (semua cawangan)</th>' . ($canEdit ? '<th>Tindakan</th>' : '') . '</tr></thead><tbody>';
        if (!$rows) {
            $h .= '<tr><td colspan="' . $cols . '" class="muted">' . ($q !== '' ? 'Tiada hadiah sepadan dengan carian.' : 'Belum ada hadiah aktif. Tetapkan di Inventori: Pointshop = Ya dan isi point tebus.') . '</td></tr>';
        }
        $dialogs = '';
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $pid = (int) ($r['part_id'] ?? 0);
            $pic = !empty($r['has_image']) && $thumbs && $pid > 0 ? '<img class="fm-pt-thumb" loading="lazy" src="inventory.php?img=' . $pid . '" alt="">' : (!empty($r['has_image']) ? 'Ada' : '<span class="muted">Tiada</span>');
            $h .= '<tr id="g' . $id . '">' . ($canEdit ? '<td><input type="checkbox" name="ids[]" value="' . $id . '" form="fm-gift-bulk" aria-label="Tanda ' . fe((string) $r['name']) . '"></td>' : '')
                . '<td>' . $pic . '</td><td class="l"><b>' . fe((string) $r['name']) . '</b><br><span class="muted small">' . fe((string) $r['sku']) . '</span></td><td>' . number_format((int) $r['point']) . '</td><td>' . (int) $r['qty'] . '</td>'
                . ($canEdit ? '<td><a class="fm-act" href="inventory.php?id=' . $pid . '&amp;from=hadiah#fm-ubah" data-fm-smart-open="fm-gd-' . $id . '" title="Edit hadiah" aria-label="Edit ' . fe((string) $r['name']) . '">&#9998;</a></td>' : '') . '</tr>';
            if ($canEdit) {
                $dialogs .= '<dialog class="fm-smart-dialog" id="fm-gd-' . $id . '"><h3>' . fe((string) $r['name']) . '</h3><form method="post" action="point.php" enctype="multipart/form-data" class="fm-gift-form">'
                    . self::hidden($csrf, 'gift_save') . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="page" value="' . $page . '"><input type="hidden" name="back" value="' . fe($view) . '"><input type="hidden" name="q" value="' . fe($q) . '">'
                    . '<label>Point tebus<input name="point" inputmode="numeric" maxlength="7" value="' . ((int) $r['point'] > 0 ? (int) $r['point'] : '') . '" required></label>'
                    . '<label>Gambar (pilihan, maks 2 MB)<input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>'
                    . '<label class="fm-gift-on"><input type="checkbox" name="is_gift" value="1" checked> Kekal sebagai hadiah</label>'
                    . '<div class="fm-btn-row"><button type="submit">Simpan</button><button type="button" class="ghost" data-fm-smart-close>Batal</button></div></form></dialog>';
            }
        }
        $h .= '</tbody></table></div>' . $dialogs;
        if ($pages > 1) {
            $h .= FmRepairPages::roundPager($page, $pages, $total, $view, static fn (int $n): string => 'point.php?view=' . $view . ($q !== '' ? '&q=' . rawurlencode($q) : '') . '&page=' . $n);
        }
        return $h . '<p class="muted small">Ubah point atau gambar dan keluarkan hadiah terus di halaman ini. Hadiah tidak aktif atau tanpa point tidak dipaparkan kepada pelanggan.</p></section>';
    }

    public static function tetapan(array $rules, string $csrf, string $giftsHtml, string $error = '', string $notice = ''): string
    {
        $h = ($notice !== '' ? '<p class="fm-notice" role="status">' . fe($notice) . '</p>' : '') . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
            . '<form method="post" action="point.php" class="panel fm-card fm-pt-rules' . ($error !== '' ? ' is-edit' : '') . '" data-fm-rules>' . self::hidden($csrf, 'rules')
            . '<div class="fm-pt-rules-head"><h2>Peraturan point</h2><button type="button" class="fm-act" data-fm-rules-edit title="Edit peraturan" aria-label="Edit peraturan">&#9998;</button></div>'
            . '<div class="fm-table-wrap"><table class="fm-list fm-pt-rtable"><thead><tr><th>Peraturan</th><th>Nilai</th></tr></thead><tbody>';
        foreach (FmPoints::RULE_LABELS as $k => $l) {
            $v = (int) ($error !== '' && isset($_POST[$k]) ? $_POST[$k] : $rules[$k]);
            $h .= '<tr><td class="l">' . fe($l) . '</td><td><span class="fm-rv">' . number_format($v) . '</span><input class="fm-re" name="' . fe($k) . '" inputmode="numeric" maxlength="7" value="' . $v . '" aria-label="' . fe($l) . '" required></td></tr>';
        }
        $h .= '</tbody></table></div><div class="fm-btn-row fm-re"><button type="submit">Simpan</button><button type="button" class="ghost" data-fm-rules-edit>Batal</button></div></form>';
        return $h . $giftsHtml;
    }
}

/** Penjana kod QR ringkas (mod bait, tahap pembetulan M, versi 1-10) sebagai SVG sebaris; tiada pustaka luar. */
final class FmQr
{
    /** versi => [kata kod EC setiap blok, [[bilangan blok, kata kod data setiap blok], ...]] (tahap M) */
    private const BLOCKS = [1 => [10, [[1, 16]]], 2 => [16, [[1, 28]]], 3 => [26, [[1, 44]]], 4 => [18, [[2, 32]]], 5 => [24, [[2, 43]]], 6 => [16, [[4, 27]]],
        7 => [18, [[4, 31]]], 8 => [22, [[2, 38], [2, 39]]], 9 => [22, [[3, 36], [2, 37]]], 10 => [26, [[4, 43], [1, 44]]]];
    private const ALIGN = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50]];

    /** @return list<list<bool>>|null matriks modul (gelap = true), atau null jika teks terlalu panjang */
    public static function matrix(string $text): ?array
    {
        $len = strlen($text);
        $ver = 0;
        foreach (self::BLOCKS as $v => [$ec, $groups]) {
            $data = 0;
            foreach ($groups as [$n, $k]) {
                $data += $n * $k;
            }
            if (4 + ($v <= 9 ? 8 : 16) + 8 * $len <= 8 * $data) {
                $ver = $v;
                break;
            }
        }
        if ($ver === 0 || $len > 255 * 1) {
            return null;
        }
        $size = 17 + 4 * $ver;
        [$ecLen, $groups] = self::BLOCKS[$ver];
        $dataCw = 0;
        foreach ($groups as [$n, $k]) {
            $dataCw += $n * $k;
        }
        $bits = '0100' . str_pad(decbin($len), $ver <= 9 ? 8 : 16, '0', STR_PAD_LEFT);
        foreach (str_split($text) as $ch) {
            $bits .= str_pad(decbin(ord($ch)), 8, '0', STR_PAD_LEFT);
        }
        $bits .= str_repeat('0', min(4, $dataCw * 8 - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $bytes = array_map('bindec', str_split($bits, 8));
        for ($pad = 0xEC; count($bytes) < $dataCw; $pad ^= 0xEC ^ 0x11) {
            $bytes[] = $pad;
        }
        // Blok data + pembetulan ralat Reed-Solomon, kemudian disilangkan.
        $blocks = [];
        $off = 0;
        foreach ($groups as [$n, $k]) {
            for ($i = 0; $i < $n; $i++) {
                $d = array_slice($bytes, $off, $k);
                $off += $k;
                $blocks[] = [$d, self::rs($d, $ecLen)];
            }
        }
        $out = [];
        $maxD = max(array_map(static fn (array $b): int => count($b[0]), $blocks));
        for ($i = 0; $i < $maxD; $i++) {
            foreach ($blocks as $b) {
                if (isset($b[0][$i])) {
                    $out[] = $b[0][$i];
                }
            }
        }
        for ($i = 0; $i < $ecLen; $i++) {
            foreach ($blocks as $b) {
                $out[] = $b[1][$i];
            }
        }
        // Matriks asas dengan corak fungsi.
        $m = array_fill(0, $size, array_fill(0, $size, false));
        $fn = array_fill(0, $size, array_fill(0, $size, false));
        $set = static function (int $x, int $y, bool $dark) use (&$m, &$fn, $size): void {
            if ($x >= 0 && $x < $size && $y >= 0 && $y < $size) {
                $m[$y][$x] = $dark;
                $fn[$y][$x] = true;
            }
        };
        for ($i = 0; $i < $size; $i++) {
            $set(6, $i, $i % 2 === 0);
            $set($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $dist = max(abs($dx), abs($dy));
                    $set($cx + $dx, $cy + $dy, $dist !== 2 && $dist !== 4);
                }
            }
        }
        $ap = self::ALIGN[$ver];
        $last = count($ap) - 1;
        foreach ($ap as $i => $ax) {
            foreach ($ap as $j => $ay) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $set($ax + $dx, $ay + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $fmt = static function (int $mask) use ($set, $size): void {
            $data = (0 << 3) | $mask; // tahap M = 00
            $rem = $data;
            for ($i = 0; $i < 10; $i++) {
                $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
            }
            $bits = (($data << 10) | $rem) ^ 0x5412;
            $bit = static fn (int $i): bool => (($bits >> $i) & 1) === 1;
            for ($i = 0; $i <= 5; $i++) {
                $set(8, $i, $bit($i));
            }
            $set(8, 7, $bit(6));
            $set(8, 8, $bit(7));
            $set(7, 8, $bit(8));
            for ($i = 9; $i < 15; $i++) {
                $set(14 - $i, 8, $bit($i));
            }
            for ($i = 0; $i < 8; $i++) {
                $set($size - 1 - $i, 8, $bit($i));
            }
            for ($i = 8; $i < 15; $i++) {
                $set(8, $size - 15 + $i, $bit($i));
            }
            $set(8, $size - 8, true);
        };
        $fmt(0);
        if ($ver >= 7) {
            $rem = $ver;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            }
            $vb = ($ver << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $bit = (($vb >> $i) & 1) === 1;
                $a = $size - 11 + $i % 3;
                $b = intdiv($i, 3);
                $set($a, $b, $bit);
                $set($b, $a, $bit);
            }
        }
        // Letak data secara zig-zag.
        $i = 0;
        $total = count($out) * 8;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $y = ((($right + 1) & 2) === 0) ? $size - 1 - $vert : $vert;
                    if (!$fn[$y][$x] && $i < $total) {
                        $m[$y][$x] = ((($out[$i >> 3] >> (7 - ($i & 7))) & 1) === 1);
                        $i++;
                    }
                }
            }
        }
        // Pilih topeng dengan penalti terendah.
        $best = null;
        $bestScore = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $t = $m;
            for ($y = 0; $y < $size; $y++) {
                for ($x = 0; $x < $size; $x++) {
                    if ($fn[$y][$x]) {
                        continue;
                    }
                    $inv = match ($mask) {
                        0 => ($x + $y) % 2 === 0, 1 => $y % 2 === 0, 2 => $x % 3 === 0, 3 => ($x + $y) % 3 === 0,
                        4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0, 5 => $x * $y % 2 + $x * $y % 3 === 0,
                        6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0, default => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                    };
                    if ($inv) {
                        $t[$y][$x] = !$t[$y][$x];
                    }
                }
            }
            // $fmt menulis ke $m (rujukan): tukar sementara supaya maklumat format ikut topeng ini.
            $saved = $m;
            $m = $t;
            $fmt($mask);
            $t = $m;
            $m = $saved;
            $score = self::penalty($t, $size);
            if ($score < $bestScore) {
                $bestScore = $score;
                $best = $t;
            }
        }
        return $best;
    }

    private static function penalty(array $t, int $size): int
    {
        $p = 0;
        for ($y = 0; $y < $size; $y++) {
            for ($dir = 0; $dir < 2; $dir++) {
                $run = 1;
                for ($i = 1; $i <= $size; $i++) {
                    $cur = $i < $size ? ($dir === 0 ? $t[$y][$i] : $t[$i][$y]) : null;
                    $prev = $dir === 0 ? $t[$y][$i - 1] : $t[$i - 1][$y];
                    if ($cur === $prev) {
                        $run++;
                        continue;
                    }
                    if ($run >= 5) {
                        $p += 3 + $run - 5;
                    }
                    $run = 1;
                }
            }
        }
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                if ($t[$y][$x] === $t[$y][$x + 1] && $t[$y][$x] === $t[$y + 1][$x] && $t[$y][$x] === $t[$y + 1][$x + 1]) {
                    $p += 3;
                }
            }
        }
        $dark = 0;
        foreach ($t as $row) {
            $dark += count(array_filter($row));
        }
        return $p + intdiv(abs($dark * 20 - $size * $size * 10), $size * $size) * 10;
    }

    /** @param list<int> $data @return list<int> */
    private static function rs(array $data, int $ecLen): array
    {
        static $exp = null, $log = null;
        if ($exp === null) {
            $exp = array_fill(0, 512, 0);
            $log = array_fill(0, 256, 0);
            $x = 1;
            for ($i = 0; $i < 255; $i++) {
                $exp[$i] = $x;
                $log[$x] = $i;
                $x <<= 1;
                if ($x & 0x100) {
                    $x ^= 0x11D;
                }
            }
            for ($i = 255; $i < 512; $i++) {
                $exp[$i] = $exp[$i - 255];
            }
        }
        $mul = static fn (int $a, int $b): int => ($a === 0 || $b === 0) ? 0 : $exp[$log[$a] + $log[$b]];
        $gen = [1];
        for ($i = 0; $i < $ecLen; $i++) {
            $next = array_fill(0, count($gen) + 1, 0);
            foreach ($gen as $j => $c) {
                $next[$j] ^= $c;
                $next[$j + 1] ^= $mul($c, $exp[$i]);
            }
            $gen = $next;
        }
        $res = array_fill(0, $ecLen, 0);
        foreach ($data as $b) {
            $f = $b ^ $res[0];
            array_shift($res);
            $res[] = 0;
            if ($f !== 0) {
                for ($i = 0; $i < $ecLen; $i++) {
                    $res[$i] ^= $mul($gen[$i + 1], $f);
                }
            }
        }
        return $res;
    }

    /** SVG sebaris (tiada atribut style supaya patuh CSP); $px = lebar satu modul dalam piksel. */
    public static function svg(string $text, int $px = 3): string
    {
        $m = self::matrix($text);
        if ($m === null) {
            return '';
        }
        $n = count($m);
        $q = 4;
        $d = '';
        foreach ($m as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $d .= 'M' . ($x + $q) . ',' . ($y + $q) . 'h1v1h-1z';
                }
            }
        }
        $w = $n + 2 * $q;
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $w . ' ' . $w . '" width="' . ($w * $px) . '" height="' . ($w * $px) . '" shape-rendering="crispEdges" role="img" aria-label="Kod QR daftar akaun point"><rect width="' . $w . '" height="' . $w . '" fill="#fff"/><path d="' . $d . '" fill="#000"/></svg>';
    }
}
