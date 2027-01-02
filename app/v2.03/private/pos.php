<?php
declare(strict_types=1);
// V2.17 POS jualan kaunter, ikut O-Pay sistem lama: pelanggan, item + IMEI, waranti (asas + tambahan
// berbayar), potongan, kaedah bayaran, bayar/baki, nota dan refund. Stok cawangan ditolak semasa jualan.
require_once __DIR__ . '/repair-pages.php';

final class FmPos
{
    /** Kaedah bayaran sistem lama (Cash, Transfer, Credit Card, Debit, Boost, Touch N Go, Bank In, Loan, Cash & Transfer). */
    public const METHODS = ['cash' => 'Tunai', 'transfer' => 'Transfer', 'card' => 'Kad kredit', 'debit' => 'Kad debit',
                            'tng' => 'Touch N Go eWallet', 'bankin' => 'Bank in', 'loan' => 'Loan / ansuran', 'cash_tf' => 'Tunai & transfer'];
    /** V2.81.2 Boost dibuang dari pilihan; label kekal untuk jualan lama. */
    public const METHODS_LEGACY = ['boost' => 'Boost'];

    public static function methodLabel(string $m): string
    {
        return self::METHODS[$m] ?? self::METHODS_LEGACY[$m] ?? $m;
    }

    public const MAX_LINES = 30;
    /** Stok tersedia = stok - ditempah tiket repair (belum ditolak). */
    public const AVAILABLE_SQL = '(p.qty - (SELECT COALESCE(SUM(x.qty), 0) FROM fm_v2_repair_parts x WHERE x.part_id = p.id AND x.deducted = 0))';
    private const AVAILABLE = '(p.qty - (SELECT COALESCE(SUM(x.qty), 0) FROM fm_v2_repair_parts x WHERE x.part_id = p.id AND x.deducted = 0))';

    public function __construct(private PDO $db) {}

    /** Cawangan jualan: owner pilih; admin/staff cawangan sendiri. null jika tidak sah. */
    public function branchFor(array $user, int $requested): ?int
    {
        if (FmRepair::isAdmin($user)) {
            $st = $this->db->prepare('SELECT id FROM fm_v2_branches WHERE id = ? AND active = 1');
            $st->execute([$requested]);
            return $st->fetchColumn() !== false ? $requested : null;
        }
        $b = (int) ($user['branch_id'] ?? 0);
        return $b > 0 ? $b : null;
    }

    /** Cari item cawangan ikut nama, SKU atau barcode (barcode tepat didahulukan). @return list<array<string,mixed>> */
    public function search(array $user, int $branch, string $q): array
    {
        fm_require($user, 'pos.view');
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $st = $this->db->prepare('SELECT p.id, it.sku, it.barcode, it.name, it.category, it.brand, it.price_sen, (it.image IS NOT NULL AND it.image <> \'\') AS has_image, ' . self::AVAILABLE . ' AS available
            FROM fm_v2_parts p JOIN fm_v2_items it ON it.id = p.item_id WHERE p.branch_id = ? AND p.active = 1 AND it.active = 1 AND (it.barcode = ? OR it.sku = ? OR it.name LIKE ? OR it.sku LIKE ?)
            ORDER BY (it.barcode = ?) DESC, it.name LIMIT 20');
        $st->execute([$branch, $q, $q, $like, $like, $q]);
        return $st->fetchAll();
    }


    public const PER_PAGE = 12;

    /**
     * V2.78 katalog jualan: semua item aktif cawangan kecuali kategori Alat ganti (part) (atau hasil carian), 12 sehalaman, yang ada stok dahulu.
     * @return array{rows:list<array<string,mixed>>,total:int,pages:int,page:int}
     */
    public function catalog(array $user, int $branch, string $q, int $page): array
    {
        fm_require($user, 'pos.view');
        $q = trim($q);
        $where = 'p.branch_id = ? AND p.active = 1 AND it.active = 1 AND it.category <> \'part\'';
        $params = [$branch];
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where .= ' AND (it.barcode = ? OR it.sku = ? OR it.name LIKE ? OR it.sku LIKE ? OR it.brand LIKE ?)';
            array_push($params, $q, $q, $like, $like, $like);
        }
        $st = $this->db->prepare("SELECT COUNT(*) FROM fm_v2_parts p JOIN fm_v2_items it ON it.id = p.item_id WHERE {$where}");
        $st->execute($params);
        $total = (int) $st->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $st = $this->db->prepare('SELECT p.id, it.sku, it.barcode, it.name, it.category, it.brand, it.price_sen, (it.image IS NOT NULL AND it.image <> \'\') AS has_image, (SELECT sp.qty FROM fm_v2_parts sp JOIN fm_v2_branches sb ON sb.id = sp.branch_id WHERE sp.item_id = it.id AND sb.name = ' . $this->db->quote(FmParts::STORE_NAME) . ' AND sp.active = 1 LIMIT 1) AS store_qty, ' . self::AVAILABLE . " AS available
            FROM fm_v2_parts p JOIN fm_v2_items it ON it.id = p.item_id WHERE {$where}
            ORDER BY (it.barcode = ?) DESC, (" . self::AVAILABLE . ' > 0) DESC, it.name LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE));
        $st->execute([...$params, $q]);
        return ['rows' => $st->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    /** V2.73 Minta stok dari kad Opay: permintaan pindah stok Stor Utama -> cawangan jualan. @return array{ok:bool,error?:string,id?:int} */
    public function requestStock(array $user, int $branch, int $partId, int $qty, string $note): array
    {
        fm_require($user, 'pos.sell');
        fm_require($user, 'transfer.request');
        if ($qty < 1 || $qty > 100000) {
            return ['ok' => false, 'error' => 'Kuantiti tidak sah.'];
        }
        $note = trim($note);
        if (mb_strlen($note) > 150) {
            return ['ok' => false, 'error' => 'Nota terlalu panjang.'];
        }
        $it = $this->db->prepare('SELECT item_id FROM fm_v2_parts WHERE id = ? AND branch_id = ? AND active = 1');
        $it->execute([$partId, $branch]);
        $itemId = $it->fetchColumn();
        if ($itemId === false) {
            return ['ok' => false, 'error' => 'Item tidak sah untuk cawangan ini.'];
        }
        $st = $this->db->prepare('SELECT s.id, s.branch_id FROM fm_v2_parts s JOIN fm_v2_branches b ON b.id = s.branch_id WHERE s.item_id = ? AND b.name = ? AND s.active = 1 AND b.active = 1 LIMIT 1');
        $st->execute([(int) $itemId, FmParts::STORE_NAME]);
        $s = $st->fetch();
        if (!$s) {
            return ['ok' => false, 'error' => 'Item ini tiada rekod di ' . FmParts::STORE_NAME . '.'];
        }
        if ((int) $s['branch_id'] === $branch) {
            return ['ok' => false, 'error' => 'Cawangan ini sudah ' . FmParts::STORE_NAME . '.'];
        }
        require_once __DIR__ . '/inventory.php';
        return (new FmTransfers($this->db))->request($user, (int) $s['branch_id'], $branch, [(int) $s['id'] => $qty], 'Opay' . ($note !== '' ? ': ' . $note : ''));
    }

    /** V2.77/V2.81 harga jualan boleh diubah oleh sesiapa yang boleh jual (juga staf/jurujual); potongan jumlah kekal pos.discount. */
    /** Kod waranti baris (FmRepair::LINE_WARRANTY) -> hari: 99 = 1 minggu, 12 = 365, n bulan = n x 30. */
    public static function warrantyDays(int $code): int
    {
        return $code === 99 ? 7 : ($code === 12 ? 365 : $code * 30);
    }

    public static function warrantyCode(int $days): int
    {
        return $days === 7 ? 99 : ($days === 365 ? 12 : (int) round($days / 30));
    }

    public static function canSetPrice(array $user): bool
    {
        return fm_can($user, 'pos.sell');
    }

    /**
     * @param list<array<string,mixed>> $lines @param array<int,int> $prices
     * @return list<array<string,mixed>>
     */
    public static function applyPrices(array $lines, array $prices): array
    {
        foreach ($lines as &$l) {
            $id = (int) $l['id'];
            if (isset($prices[$id])) {
                $l['list_price_sen'] = (int) $l['price_sen'];
                $l['price_sen'] = (int) $prices[$id];
            }
        }
        return $lines;
    }

    /**
     * V2.80 Juruwang yang boleh dipilih: staf aktif cawangan jualan + pengguna semasa (owner tiada cawangan).
     * @return array<int,string> id => nama
     */
    public function cashiers(array $user, int $branch): array
    {
        $st = $this->db->prepare('SELECT u.id, COALESCE(NULLIF(p.full_name, \'\'), u.username) AS name FROM fm_v2_users u LEFT JOIN fm_v2_staff_profiles p ON p.user_id = u.id
            WHERE u.active = 1 AND (u.branch_id = ? OR u.id = ?) AND u.role IN (\'owner\', \'admin\', \'staff\') ORDER BY name');
        $st->execute([$branch, (int) $user['id']]);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $out[(int) $r['id']] = (string) $r['name'];
        }
        return $out;
    }

    /**
     * Baris troli dari [part_id => qty] (hanya item aktif cawangan ini).
     * @param array<int,int> $cart
     * @return list<array<string,mixed>>
     */
    public function cartLines(int $branch, array $cart): array
    {
        $ids = array_values(array_filter(array_map('intval', array_keys($cart)), static fn (int $i): bool => $i > 0));
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $this->db->prepare("SELECT p.id, it.sku, it.name, it.category, it.price_sen, it.cost_sen, " . self::AVAILABLE . " AS available
            FROM fm_v2_parts p JOIN fm_v2_items it ON it.id = p.item_id WHERE p.branch_id = ? AND p.active = 1 AND it.active = 1 AND p.id IN ($in) ORDER BY it.name");
        $st->execute([$branch, ...$ids]);
        $rows = [];
        foreach ($st->fetchAll() as $r) {
            $r['qty'] = max(1, (int) ($cart[(int) $r['id']] ?? 1));
            $rows[] = $r;
        }
        return $rows;
    }

    /**
     * Jual. $input: customer_name, customer_phone, discount, method, tendered, reference, note,
     * dan bagi setiap item: imei[id], wdays[id], wextra[id], wprice[id].
     * @param array<int,int> $cart
     * @return array{ok:true,id:int,change_sen:int}|array{ok:false,error:string}
     */
    public function checkout(array $user, int $branch, array $cart, array $input): array
    {
        fm_require($user, 'pos.sell');
        $lines = $this->cartLines($branch, $cart);
        if (!$lines) {
            return ['ok' => false, 'error' => 'Troli kosong.'];
        }
        if (is_array($input['uprice'] ?? null) && self::canSetPrice($user)) {
            $prices = [];
            foreach ($lines as $l) {
                $raw = is_string($input['uprice'][(int) $l['id']] ?? null) ? trim($input['uprice'][(int) $l['id']]) : '';
                if ($raw === '') {
                    continue;
                }
                $sen = FmRepair::parseMoney($raw);
                if ($sen === null || $sen > 99999999) {
                    return ['ok' => false, 'error' => 'Harga tidak sah untuk ' . $l['name'] . '.'];
                }
                $prices[(int) $l['id']] = $sen;
            }
            $lines = self::applyPrices($lines, $prices);
        }
        if (count($lines) > self::MAX_LINES) {
            return ['ok' => false, 'error' => 'Terlalu banyak item dalam satu resit.'];
        }
        $s = static fn (string $k): string => is_string($input[$k] ?? null) ? trim($input[$k]) : '';
        $arr = static fn (string $k, int $id): string => is_array($input[$k] ?? null) && is_string($input[$k][$id] ?? null) ? trim($input[$k][$id]) : '';
        $name = $s('customer_name');
        $phone = preg_replace('/\D/', '', $s('customer_phone')) ?? '';
        if (mb_strlen($name) > 100 || ($phone !== '' && !preg_match('/^\d{9,12}$/', $phone))) {
            return ['ok' => false, 'error' => 'Nama atau nombor telefon pelanggan tidak sah.'];
        }
        $note = $s('note');
        $reference = $s('reference');
        if (mb_strlen($note) > 255 || mb_strlen($reference) > 60) {
            return ['ok' => false, 'error' => 'Nota atau rujukan terlalu panjang.'];
        }
        $method = $s('method');
        if (!isset(self::METHODS[$method])) {
            return ['ok' => false, 'error' => 'Kaedah bayaran tidak sah.'];
        }
        $items = [];
        $subtotal = 0;
        foreach ($lines as $l) {
            $id = (int) $l['id'];
            if ((int) $l['qty'] > 999) {
                return ['ok' => false, 'error' => 'Kuantiti tidak sah.'];
            }
            if ((int) $l['available'] < (int) $l['qty']) {
                return ['ok' => false, 'error' => 'Stok tidak mencukupi untuk ' . $l['name'] . ' (ada ' . max(0, (int) $l['available']) . ').'];
            }
            $imei = $arr('imei', $id);
            if ($imei !== '' && !preg_match('/^[A-Za-z0-9-]{6,40}$/', $imei)) {
                return ['ok' => false, 'error' => 'IMEI / serial tidak sah untuk ' . $l['name'] . '.'];
            }
            $wd = $arr('wdays', $id);
            $we = $arr('wextra', $id);
            $wdays = ctype_digit($wd) ? (int) $wd : 0;
            // V2.86 waranti setiap baris troli (pilihan sama seperti tiket): 0 tiada, 99 = 1 minggu, 1..6 / 12 bulan.
            $lw = $arr('lw', $id);
            if ($lw !== '') {
                if (!ctype_digit($lw) || !isset(FmRepair::LINE_WARRANTY[(int) $lw])) {
                    return ['ok' => false, 'error' => 'Waranti item tidak sah.'];
                }
                $wdays = self::warrantyDays((int) $lw);
            }
            $wextra = ctype_digit($we) ? (int) $we : 0;
            if (($lw === '' && !isset(FmRepair::WARRANTY[$wdays])) || !isset(FmRepair::WARRANTY_EXTRA[$wextra])) {
                return ['ok' => false, 'error' => 'Pilihan waranti tidak sah.'];
            }
            $wprice = $wextra > 0 ? FmRepair::parseMoney($arr('wprice', $id)) : 0;
            if ($wprice === null || $wprice > 500000) {
                return ['ok' => false, 'error' => 'Harga waranti tambahan tidak sah.'];
            }
            $line = (int) $l['qty'] * (int) $l['price_sen'] + $wprice;
            $subtotal += $line;
            $items[] = ['l' => $l, 'imei' => $imei, 'wdays' => $wdays, 'wextra' => $wextra, 'wprice' => $wprice];
        }
        $discount = FmRepair::parseMoney($s('discount'));
        if ($discount === null || $discount > $subtotal) {
            return ['ok' => false, 'error' => 'Potongan tidak sah.'];
        }
        if ($discount > 0) {
            fm_require($user, 'pos.discount');
        }
        $total = $subtotal - $discount;
        $tendered = $s('tendered') === '' ? $total : FmRepair::parseMoney($s('tendered'));
        if ($tendered === null || $tendered < $total || ($method !== 'cash' && $tendered !== $total)) {
            return ['ok' => false, 'error' => $method === 'cash' ? 'Wang diterima kurang dari jumlah.' : 'Amaun bayaran mesti sama dengan jumlah.'];
        }
        $cashiers = $this->cashiers($user, $branch);
        $cid = ctype_digit($s('cashier_id')) ? (int) $s('cashier_id') : (int) $user['id'];
        if (!isset($cashiers[$cid])) {
            return ['ok' => false, 'error' => 'Juruwang tidak sah.'];
        }
        $this->db->beginTransaction();
        try {
            $this->db->prepare('INSERT INTO fm_v2_sales (branch_id, customer_name, customer_phone, subtotal_sen, discount_sen, total_sen, note, created_by, cashier_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$branch, $name === '' ? null : $name, $phone === '' ? null : $phone, $subtotal, $discount, $total, $note === '' ? null : $note, (int) $user['id'], $cid]);
            $id = (int) $this->db->lastInsertId();
            $this->db->prepare('UPDATE fm_v2_sales SET sale_no = ? WHERE id = ?')->execute([sprintf('S%s-%06d', date('y'), $id), $id]);
            foreach ($items as $it) {
                $l = $it['l'];
                $qty = (int) $l['qty'];
                // Tolak stok secara atomik: gagal jika stok tersedia (tolak tempahan repair) tidak cukup.
                $st = $this->db->prepare('UPDATE fm_v2_parts p SET p.qty = p.qty - ? WHERE p.id = ? AND p.branch_id = ? AND ' . self::AVAILABLE . ' >= ?');
                $st->execute([$qty, (int) $l['id'], $branch, $qty]);
                if ($st->rowCount() !== 1) {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'Stok tidak mencukupi untuk ' . $l['name'] . '. Muat semula.'];
                }
                $this->db->prepare('INSERT INTO fm_v2_sale_items (sale_id, part_id, name, qty, unit_price_sen, unit_cost_sen, imei, warranty_days, warranty_extra_days, warranty_extra_sen) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$id, (int) $l['id'], (string) $l['name'], $qty, (int) $l['price_sen'], (int) $l['cost_sen'], $it['imei'] === '' ? null : $it['imei'], $it['wdays'], $it['wextra'], $it['wprice']]);
                $this->db->prepare('INSERT INTO fm_v2_part_movements (part_id, qty_change, reason, note, created_by) VALUES (?, ?, ?, ?, ?)')
                    ->execute([(int) $l['id'], -$qty, 'sale', sprintf('S%s-%06d', date('y'), $id), (int) $user['id']]);
            }
            if ($total > 0) {
                $this->db->prepare('INSERT INTO fm_v2_sale_payments (sale_id, type, method, amount_sen, tendered_sen, reference, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$id, 'payment', $method, $total, $tendered, $reference === '' ? null : $reference, (int) $user['id']]);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        FmPoints::touch($this->db, 'sale', $id);
        return ['ok' => true, 'id' => $id, 'change_sen' => $tendered - $total];
    }

    /** V2.359: owner dan Management nampak jualan semua cawangan (senarai sahaja; refund Management kekal cawangan sendiri). */
    public static function seesAll(array $user): bool
    {
        return in_array($user['role'] ?? '', ['owner', 'admin'], true) && (int) ($user['active'] ?? 0) === 1;
    }

    public function find(array $user, int $id): ?array
    {
        fm_require($user, 'pos.view');
        [$where, $params] = self::seesAll($user) ? ['1 = 1', []] : FmRepair::scope($user, 's.branch_id');
        $st = $this->db->prepare("SELECT s.*, b.name AS branch_name, COALESCE(NULLIF(cp.full_name, ''), cu.username, u.username) AS cashier, ru.username AS refunded_name FROM fm_v2_sales s JOIN fm_v2_branches b ON b.id = s.branch_id JOIN fm_v2_users u ON u.id = s.created_by LEFT JOIN fm_v2_users cu ON cu.id = s.cashier_id LEFT JOIN fm_v2_staff_profiles cp ON cp.user_id = s.cashier_id LEFT JOIN fm_v2_users ru ON ru.id = s.refunded_by WHERE s.id = ? AND {$where}");
        $st->execute([$id, ...$params]);
        return $st->fetch() ?: null;
    }

    /** @return list<array<string,mixed>> */
    public function items(int $saleId): array
    {
        $st = $this->db->prepare('SELECT i.*, it.sku, it.category FROM fm_v2_sale_items i JOIN fm_v2_parts p ON p.id = i.part_id JOIN fm_v2_items it ON it.id = p.item_id WHERE i.sale_id = ? ORDER BY i.id');
        $st->execute([$saleId]);
        return $st->fetchAll();
    }

    /** @return list<array<string,mixed>> */
    public function payments(int $saleId): array
    {
        $st = $this->db->prepare('SELECT pm.*, u.username FROM fm_v2_sale_payments pm JOIN fm_v2_users u ON u.id = pm.created_by WHERE pm.sale_id = ? ORDER BY pm.id');
        $st->execute([$saleId]);
        return $st->fetchAll();
    }

    /**
     * Jualan satu hari (laporan juruwang harian) + ringkasan ikut kaedah bayaran.
     * @return array{rows:list<array<string,mixed>>,by_method:array<string,int>,total_sen:int,refund_sen:int,count:int}
     */
    public function day(array $user, string $date, int $branch = 0, string $q = ''): array
    {
        fm_require($user, 'pos.view');
        [$where, $params] = self::seesAll($user) ? ['1 = 1', []] : FmRepair::scope($user, 's.branch_id');
        $where .= ' AND s.created_at >= ? AND s.created_at < ? + INTERVAL 1 DAY';
        array_push($params, $date, $date);
        if ($branch > 0) {
            $where .= ' AND s.branch_id = ?';
            $params[] = $branch;
        }
        $q = trim($q);
        if ($q !== '') {
            $where .= ' AND (s.sale_no LIKE ? OR s.customer_phone LIKE ? OR s.customer_name LIKE ? OR EXISTS (SELECT 1 FROM fm_v2_sale_items i WHERE i.sale_id = s.id AND i.imei LIKE ?))';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($params, $like, $like, $like, $like);
        }
        $st = $this->db->prepare("SELECT s.*, b.name AS branch_name, COALESCE(NULLIF(cp.full_name, ''), cu.username, u.username) AS cashier,
                (SELECT GROUP_CONCAT(COALESCE(NULLIF(it2.barcode, ''), it2.sku) ORDER BY i.id SEPARATOR ', ') FROM fm_v2_sale_items i JOIN fm_v2_parts p2 ON p2.id = i.part_id JOIN fm_v2_items it2 ON it2.id = p2.item_id WHERE i.sale_id = s.id) AS item_names,
                (SELECT pm.method FROM fm_v2_sale_payments pm WHERE pm.sale_id = s.id AND pm.type = 'payment' ORDER BY pm.id LIMIT 1) AS method,
                (SELECT COUNT(*) FROM fm_v2_sale_payments pn WHERE pn.sale_id = s.id AND pn.type = 'payment' AND pn.method <> 'cash') AS noncash_n,
                COALESCE((SELECT SUM(rf.amount_sen) FROM fm_v2_sale_payments rf WHERE rf.sale_id = s.id AND rf.type = 'refund'), 0) AS refunded_sen
            FROM fm_v2_sales s JOIN fm_v2_branches b ON b.id = s.branch_id JOIN fm_v2_users u ON u.id = s.created_by LEFT JOIN fm_v2_users cu ON cu.id = s.cashier_id LEFT JOIN fm_v2_staff_profiles cp ON cp.user_id = s.cashier_id
            WHERE {$where} ORDER BY s.id DESC LIMIT 500");
        $st->execute($params);
        $rows = $st->fetchAll();
        // V2.85 butiran item setiap jualan untuk pop-up (satu pertanyaan sahaja).
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $byId = [];
        if ($ids) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $it = $this->db->prepare("SELECT i.*, COALESCE(NULLIF(x.barcode, ''), x.sku) AS code FROM fm_v2_sale_items i JOIN fm_v2_parts p ON p.id = i.part_id JOIN fm_v2_items x ON x.id = p.item_id WHERE i.sale_id IN ({$in}) ORDER BY i.id");
            $it->execute($ids);
            foreach ($it->fetchAll() as $row) {
                $byId[(int) $row['sale_id']][] = $row;
            }
        }
        foreach ($rows as $k => $r) {
            $rows[$k]['items'] = $byId[(int) $r['id']] ?? [];
        }
        $by = [];
        $total = 0;
        $refund = 0;
        foreach ($rows as $r) {
            if ($r['status'] === 'refunded') {
                $refund += (int) $r['total_sen'];
                continue;
            }
            // V2.87 refund sebahagian: jualan bersih = jumlah tolak bayaran balik item.
            $net = (int) $r['total_sen'] - (int) ($r['refunded_sen'] ?? 0);
            $refund += (int) ($r['refunded_sen'] ?? 0);
            $m = (string) ($r['method'] ?? 'cash');
            $by[$m] = ($by[$m] ?? 0) + $net;
            $total += $net;
        }
        return ['rows' => $rows, 'by_method' => $by, 'total_sen' => $total, 'refund_sen' => $refund, 'count' => count($rows)];
    }

    /**
     * V2.95 Bukti bayaran (gambar) untuk jualan Opay yang ada bayaran selain tunai. Satu bukti bagi setiap jualan; muat naik baharu menggantikan yang lama.
     * @param array<string,mixed>|null $file entri $_FILES
     * @return array{ok:bool,error?:string}
     */
    public function setBankReceipt(array $user, int $id, ?array $file): array
    {
        fm_require($user, 'pos.sell');
        $s = $this->find($user, $id);
        if ($s === null) {
            return ['ok' => false, 'error' => 'Jualan tidak dijumpai.'];
        }
        $nc = $this->db->prepare("SELECT COUNT(*) FROM fm_v2_sale_payments WHERE sale_id = ? AND type = 'payment' AND method <> 'cash'");
        $nc->execute([$id]);
        if ((int) $nc->fetchColumn() < 1) {
            return ['ok' => false, 'error' => 'Bukti bayaran hanya untuk bayaran selain tunai.'];
        }
        $saved = FmRepair::storeBankImage($file);
        if ($saved['name'] === null) {
            return ['ok' => false, 'error' => (string) $saved['error']];
        }
        $old = (string) ($s['bank_receipt'] ?? '');
        $this->db->prepare('UPDATE fm_v2_sales SET bank_receipt = ? WHERE id = ?')->execute([$saved['name'], $id]);
        FmRepair::dropBankImage($old);
        return ['ok' => true];
    }

    /** Fail bukti bayaran jualan yang boleh dilihat pengguna (skop cawangan). @return array{path:string,mime:string}|null */
    public function bankReceiptFile(array $user, int $id): ?array
    {
        $s = $this->find($user, $id);
        return $s === null ? null : FmRepair::bankImagePath((string) ($s['bank_receipt'] ?? ''));
    }

    /**
     * V2.92 Unit yang direfund SENTIASA masuk Stok Rosak cawangan itu (defect_qty). "Ganti stok" = Ya bermaksud pelanggan diberi
     * unit pengganti, jadi stok baik cawangan ditolak sebanyak itu juga (mesti mencukupi). Jejak: Refund Opay +qty, Tanda rosak -qty, Ganti -qty.
     * @return bool false jika stok pengganti tidak cukup (tiada apa-apa diubah; pemanggil roll back)
     */
    private function returnUnits(int $partId, int $qty, string $saleNo, int $userId, bool $replace): bool
    {
        if ($replace) {
            $st = $this->db->prepare('UPDATE fm_v2_parts p SET p.qty = p.qty - ? WHERE p.id = ? AND ' . self::AVAILABLE . ' >= ?');
            $st->execute([$qty, $partId, $qty]);
            if ($st->rowCount() !== 1) {
                return false;
            }
        }
        $mv = $this->db->prepare('INSERT INTO fm_v2_part_movements (part_id, qty_change, reason, note, created_by) VALUES (?, ?, ?, ?, ?)');
        $this->db->prepare('UPDATE fm_v2_parts SET defect_qty = defect_qty + ? WHERE id = ?')->execute([$qty, $partId]);
        $mv->execute([$partId, $qty, 'sale_refund', $saleNo, $userId]);
        $mv->execute([$partId, -$qty, 'defect', 'Refund ' . $saleNo, $userId]);
        if ($replace) {
            $mv->execute([$partId, -$qty, 'sale', 'Ganti ' . $saleNo, $userId]);
        }
        return true;
    }

    /**
     * Owner padam jualan Opay yang belum ada refund: stok setiap item dipulangkan ke bahagian stok asal (cawangan jualan),
     * bayaran dan item dibuang. Jejak kekal pada log pergerakan stok (sebab + no resit).
     * @return array{ok:bool,error?:string,sale_no?:string,date?:string}
     */
    public function ownerDelete(array $user, int $id, string $reason): array
    {
        if (($user['role'] ?? '') !== 'owner') {
            return ['ok' => false, 'error' => 'Hanya owner boleh padam jualan.'];
        }
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 80) {
            return ['ok' => false, 'error' => 'Sebab padam wajib (maksimum 80 aksara).'];
        }
        $this->db->beginTransaction();
        try {
            $st = $this->db->prepare('SELECT * FROM fm_v2_sales WHERE id = ? FOR UPDATE');
            $st->execute([$id]);
            $s = $st->fetch();
            if (!$s) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Jualan tidak dijumpai.'];
            }
            $items = $this->items($id);
            $pr = $this->db->prepare("SELECT COUNT(*) FROM fm_v2_sale_payments WHERE sale_id = ? AND type = 'refund'");
            $pr->execute([$id]);
            $refunded = (int) $pr->fetchColumn() > 0;
            foreach ($items as $it) {
                if ((int) ($it['refunded_qty'] ?? 0) > 0) {
                    $refunded = true;
                }
            }
            if ((string) $s['status'] !== 'paid' || $refunded) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Jualan yang sudah ada refund tidak boleh dipadam.'];
            }
            $mv = $this->db->prepare('INSERT INTO fm_v2_part_movements (part_id, qty_change, reason, note, created_by) VALUES (?, ?, ?, ?, ?)');
            foreach ($items as $it) {
                $this->db->prepare('UPDATE fm_v2_parts SET qty = qty + ? WHERE id = ?')->execute([(int) $it['qty'], (int) $it['part_id']]);
                $mv->execute([(int) $it['part_id'], (int) $it['qty'], 'sale_refund', mb_substr('Padam ' . $s['sale_no'] . ': ' . $reason, 0, 120), (int) $user['id']]);
            }
            $this->db->prepare('DELETE FROM fm_v2_sale_payments WHERE sale_id = ?')->execute([$id]);
            $this->db->prepare('DELETE FROM fm_v2_sale_items WHERE sale_id = ?')->execute([$id]);
            $this->db->prepare('DELETE FROM fm_v2_sales WHERE id = ?')->execute([$id]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['ok' => true, 'sale_no' => (string) $s['sale_no'], 'date' => substr((string) $s['created_at'], 0, 10)];
    }

    /** V2.129 Owner edit butiran jualan (tanpa ubah item/harga/stok): pelanggan, telefon, IMEI, kaedah bayar (jika satu bayaran), nota. Jejak ditambah pada nota. */
    public function ownerEdit(array $user, int $id, array $in): array
    {
        if (($user['role'] ?? '') !== 'owner') {
            return ['ok' => false, 'error' => 'Hanya owner boleh edit jualan.'];
        }
        $reason = trim((string) ($in['reason'] ?? ''));
        if ($reason === '' || mb_strlen($reason) > 80) {
            return ['ok' => false, 'error' => 'Alasan ubahan wajib (maksimum 80 aksara).'];
        }
        $name = trim((string) ($in['customer_name'] ?? ''));
        $phone = trim((string) ($in['customer_phone'] ?? ''));
        $note = trim((string) ($in['note'] ?? ''));
        if (mb_strlen($name) > 100 || !preg_match('/^[0-9+\- ]{0,20}$/', $phone) || mb_strlen($note) > 120) {
            return ['ok' => false, 'error' => 'Nama (maks 100), telefon (nombor sahaja, maks 20) atau nota (maks 120) tidak sah.'];
        }
        $this->db->beginTransaction();
        try {
            $st = $this->db->prepare('SELECT * FROM fm_v2_sales WHERE id = ? FOR UPDATE');
            $st->execute([$id]);
            $s = $st->fetch();
            if (!$s) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Jualan tidak dijumpai.'];
            }
            $changes = [];
            $soldAt = trim((string) ($in['sold_at'] ?? ''));
            $newDate = substr((string) $s['created_at'], 0, 10);
            if ($soldAt !== '') {
                $dtn = DateTime::createFromFormat('Y-m-d\TH:i', $soldAt);
                if (!$dtn || $dtn->format('Y-m-d\TH:i') !== $soldAt || $dtn->getTimestamp() > time() + 60 || (int) $dtn->format('Y') < 2020) {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'Tarikh jualan tidak sah (format betul dan bukan tarikh masa depan).'];
                }
                $newAt = $dtn->format('Y-m-d H:i:00');
                if ($newAt !== substr((string) $s['created_at'], 0, 16) . ':00' && $newAt !== (string) $s['created_at']) {
                    $this->db->prepare('UPDATE fm_v2_sales SET created_at = ? WHERE id = ?')->execute([$newAt, $id]);
                    $this->db->prepare("UPDATE fm_v2_sale_payments SET created_at = ? WHERE sale_id = ? AND type = 'payment'")->execute([$newAt, $id]);
                    $changes[] = 'Tarikh';
                    $newDate = substr($newAt, 0, 10);
                }
            }
            if ($name !== (string) ($s['customer_name'] ?? '')) $changes[] = 'Pelanggan';
            if ($phone !== (string) ($s['customer_phone'] ?? '')) $changes[] = 'Telefon';
            $items = $this->db->prepare('SELECT id, part_id, name, imei, qty, unit_price_sen, unit_cost_sen, warranty_extra_sen, refunded_qty FROM fm_v2_sale_items WHERE sale_id = ?');
            $items->execute([$id]);
            $rows = $items->fetchAll();
            $imeis = is_array($in['imei'] ?? null) ? $in['imei'] : [];
            $prices = is_array($in['price'] ?? null) ? $in['price'] : [];
            $qtys = is_array($in['qty'] ?? null) ? $in['qty'] : [];
            $swaps = is_array($in['swap'] ?? null) ? $in['swap'] : [];
            $newPrice = [];
            $newQty = [];
            $newPart = [];
            $subtotal = 0;
            $priceChanged = false;
            $stockChanged = false;
            foreach ($rows as $it) {
                $iid = (int) $it['id'];
                $p = (int) $it['unit_price_sen'];
                $q = (int) $it['qty'];
                $part = null;
                if (isset($qtys[$iid]) && is_string($qtys[$iid]) && trim($qtys[$iid]) !== '') {
                    $qv = trim($qtys[$iid]);
                    if (!ctype_digit($qv) || (int) $qv < 1 || (int) $qv > 999) {
                        $this->db->rollBack();
                        return ['ok' => false, 'error' => 'Qty tidak sah (1 hingga 999).'];
                    }
                    if ((int) $qv !== $q) { $stockChanged = true; $q = (int) $qv; }
                }
                $code = isset($swaps[$iid]) && is_string($swaps[$iid]) ? trim($swaps[$iid]) : '';
                if ($code !== '') {
                    $sp = $this->db->prepare('SELECT p.id, it.name, it.price_sen, it.cost_sen FROM fm_v2_parts p JOIN fm_v2_items it ON it.id = p.item_id WHERE p.branch_id = ? AND p.active = 1 AND it.active = 1 AND (it.barcode = ? OR it.sku = ?) LIMIT 1');
                    $sp->execute([(int) $s['branch_id'], $code, $code]);
                    $part = $sp->fetch();
                    if (!$part) {
                        $this->db->rollBack();
                        return ['ok' => false, 'error' => 'Item pengganti "' . mb_substr($code, 0, 40) . '" tiada dalam cawangan jualan ini (guna barcode atau SKU).'];
                    }
                    if ((int) $part['id'] === (int) $it['part_id']) {
                        $part = null;
                    } else {
                        $stockChanged = true;
                    }
                }
                $priceIn = isset($prices[$iid]) && is_string($prices[$iid]) && trim($prices[$iid]) !== '' ? FmRepair::parseMoney($prices[$iid]) : false;
                if ($priceIn === null || ($priceIn !== false && $priceIn > 5000000)) {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'Harga item tidak sah.'];
                }
                if ($part !== null) {
                    // Tukar item: harga ikut input jika diubah, jika tidak guna harga item baharu.
                    $p = ($priceIn !== false && $priceIn !== $p) ? $priceIn : (int) $part['price_sen'];
                    $priceChanged = true;
                } elseif ($priceIn !== false && $priceIn !== $p) {
                    $priceChanged = true;
                    $p = $priceIn;
                }
                $newPrice[$iid] = $p;
                $newQty[$iid] = $q;
                $newPart[$iid] = $part;
                $subtotal += $q * $p + (int) $it['warranty_extra_sen'];
            }
            if ($priceChanged || $stockChanged) {
                $pm0 = $this->db->prepare('SELECT id, type, method, amount_sen, tendered_sen FROM fm_v2_sale_payments WHERE sale_id = ? ORDER BY id');
                $pm0->execute([$id]);
                $pp0 = $pm0->fetchAll();
                $refundedAny = false;
                foreach ($rows as $it) { if ((int) $it['refunded_qty'] > 0) $refundedAny = true; }
                if ((string) $s['status'] !== 'paid' || $refundedAny || count($pp0) !== 1 || (string) $pp0[0]['type'] !== 'payment') {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'Harga, qty atau item tidak boleh diubah: jualan sudah ada refund atau lebih dari satu bayaran. Guna Return / refund.'];
                }
                if ((int) $s['discount_sen'] > $subtotal) {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'Potongan lebih besar daripada jumlah baru.'];
                }
                $total = $subtotal - (int) $s['discount_sen'];
                if ($total <= 0) {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'Jumlah baru mesti lebih dari RM 0.'];
                }
                $mv = $this->db->prepare('INSERT INTO fm_v2_part_movements (part_id, qty_change, reason, note, created_by) VALUES (?, ?, ?, ?, ?)');
                $mvNote = 'Edit ' . (string) $s['sale_no'];
                $deduct = function (int $partId, int $qty, string $name) use ($s): bool {
                    $d = $this->db->prepare('UPDATE fm_v2_parts p SET p.qty = p.qty - ? WHERE p.id = ? AND p.branch_id = ? AND ' . self::AVAILABLE . ' >= ?');
                    $d->execute([$qty, $partId, (int) $s['branch_id'], $qty]);
                    return $d->rowCount() === 1;
                };
                foreach ($rows as $it) {
                    $iid = (int) $it['id'];
                    $oldQ = (int) $it['qty'];
                    $nq = $newQty[$iid];
                    $np = $newPart[$iid];
                    if ($np === null) {
                        $diff = $nq - $oldQ;
                        if ($diff > 0) {
                            if (!$deduct((int) $it['part_id'], $diff, (string) $it['name'])) {
                                $this->db->rollBack();
                                return ['ok' => false, 'error' => 'Stok tidak cukup untuk tambah qty ' . $it['name'] . '.'];
                            }
                            $mv->execute([(int) $it['part_id'], -$diff, 'sale_edit', $mvNote, (int) $user['id']]);
                            $changes['Qty'] = 'Qty';
                        } elseif ($diff < 0) {
                            $this->db->prepare('UPDATE fm_v2_parts SET qty = qty + ? WHERE id = ?')->execute([-$diff, (int) $it['part_id']]);
                            $mv->execute([(int) $it['part_id'], -$diff, 'sale_edit', $mvNote, (int) $user['id']]);
                            $changes['Qty'] = 'Qty';
                        }
                        $this->db->prepare('UPDATE fm_v2_sale_items SET qty = ?, unit_price_sen = ? WHERE id = ?')->execute([$nq, $newPrice[$iid], $iid]);
                    } else {
                        if (!$deduct((int) $np['id'], $nq, (string) $np['name'])) {
                            $this->db->rollBack();
                            return ['ok' => false, 'error' => 'Stok tidak cukup untuk ' . $np['name'] . ' (tukar item).'];
                        }
                        $this->db->prepare('UPDATE fm_v2_parts SET qty = qty + ? WHERE id = ?')->execute([$oldQ, (int) $it['part_id']]);
                        $mv->execute([(int) $it['part_id'], $oldQ, 'sale_edit', $mvNote . ' (tukar item)', (int) $user['id']]);
                        $mv->execute([(int) $np['id'], -$nq, 'sale_edit', $mvNote . ' (tukar item)', (int) $user['id']]);
                        $this->db->prepare('UPDATE fm_v2_sale_items SET part_id = ?, name = ?, qty = ?, unit_price_sen = ?, unit_cost_sen = ? WHERE id = ?')
                            ->execute([(int) $np['id'], mb_substr((string) $np['name'], 0, 120), $nq, $newPrice[$iid], (int) $np['cost_sen'], $iid]);
                        $changes['Item'] = 'Item';
                    }
                    if ($newPrice[$iid] !== (int) $it['unit_price_sen']) {
                        $changes['Harga'] = 'Harga';
                    }
                }
                $tend = $pp0[0]['tendered_sen'] === null ? null : max((int) $pp0[0]['tendered_sen'], $total);
                if ((string) $pp0[0]['method'] !== 'cash') $tend = $pp0[0]['tendered_sen'] === null ? null : $total;
                $this->db->prepare('UPDATE fm_v2_sale_payments SET amount_sen = ?, tendered_sen = ? WHERE id = ?')->execute([$total, $tend, (int) $pp0[0]['id']]);
                $this->db->prepare('UPDATE fm_v2_sales SET subtotal_sen = ?, total_sen = ? WHERE id = ?')->execute([$subtotal, $total, $id]);
                if (!$changes) { $changes['Harga'] = 'Harga'; }
            }
            foreach ($rows as $it) {
                $iid = (int) $it['id'];
                if (!isset($imeis[$iid]) || !is_string($imeis[$iid])) continue;
                $v = trim($imeis[$iid]);
                if (!preg_match('/^[A-Za-z0-9\-]{0,40}$/', $v)) {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'IMEI hanya huruf, nombor dan sengkang (maks 40).'];
                }
                if ($v !== (string) ($it['imei'] ?? '')) {
                    $this->db->prepare('UPDATE fm_v2_sale_items SET imei = ? WHERE id = ?')->execute([$v === '' ? null : $v, $iid]);
                    $changes[] = 'IMEI';
                }
            }
            $method = (string) ($in['method'] ?? '');
            if ($method !== '') {
                $pm = $this->db->prepare("SELECT id, method FROM fm_v2_sale_payments WHERE sale_id = ? AND type = 'payment'");
                $pm->execute([$id]);
                $pays = $pm->fetchAll();
                if (count($pays) === 1 && $method !== (string) $pays[0]['method']) {
                    if (!isset(self::METHODS[$method])) {
                        $this->db->rollBack();
                        return ['ok' => false, 'error' => 'Kaedah bayaran tidak sah.'];
                    }
                    $this->db->prepare('UPDATE fm_v2_sale_payments SET method = ? WHERE id = ?')->execute([$method, (int) $pays[0]['id']]);
                    $changes[] = 'Kaedah';
                }
            }
            $oldNote = preg_replace('/ \| Edit owner .*$/s', '', (string) ($s['note'] ?? ''));
            if ($note !== $oldNote) $changes[] = 'Nota';
            if (!$changes) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Tiada perubahan untuk disimpan.'];
            }
            $changes = array_values($changes);
            $newNote = mb_substr($note . ' | Edit owner ' . date('d/m H:i') . ' (' . implode(', ', $changes) . '): ' . $reason, 0, 255);
            $this->db->prepare('UPDATE fm_v2_sales SET customer_name = ?, customer_phone = ?, note = ? WHERE id = ?')->execute([$name === '' ? null : $name, $phone === '' ? null : $phone, $newNote, $id]);
            $this->db->commit();
            return ['ok' => true, 'changes' => $changes, 'date' => $newDate];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Refund penuh (admin/owner): unit masuk Stok Rosak, bayaran balik direkod, sebab wajib.
     * @return array{ok:bool,error?:string}
     */
    public function refund(array $user, int $id, string $reason, string $method, bool $replace = false): array
    {
        fm_require($user, 'pos.refund');
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            return ['ok' => false, 'error' => 'Sebab refund diperlukan (maks 255 aksara).'];
        }
        if (!isset(self::METHODS[$method])) {
            return ['ok' => false, 'error' => 'Kaedah refund tidak sah.'];
        }
        $this->db->beginTransaction();
        try {
            $s = $this->find($user, $id);
            if ($s !== null && ($user['role'] ?? '') === 'admin' && (int) $s['branch_id'] !== (int) ($user['branch_id'] ?? 0)) $s = null; // Management refund cawangan sendiri sahaja
            if ($s === null) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Jualan tidak dijumpai.'];
            }
            $st = $this->db->prepare("UPDATE fm_v2_sales SET status = 'refunded', refunded_by = ?, refunded_at = CURRENT_TIMESTAMP, refund_reason = ? WHERE id = ? AND status = 'paid'");
            $st->execute([(int) $user['id'], $reason, $id]);
            if ($st->rowCount() !== 1) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Jualan ini sudah direfund.'];
            }
            // V2.87 baki sahaja: unit yang belum dipulangkan dan jumlah yang belum dibayar balik.
            foreach ($this->items($id) as $it) {
                $left = (int) $it['qty'] - (int) ($it['refunded_qty'] ?? 0);
                if ($left <= 0) {
                    continue;
                }
                $this->db->prepare('UPDATE fm_v2_sale_items SET refunded_qty = qty WHERE id = ?')->execute([(int) $it['id']]);
                if (!$this->returnUnits((int) $it['part_id'], $left, (string) $s['sale_no'], (int) $user['id'], $replace)) {
                    $this->db->rollBack();
                    return ['ok' => false, 'error' => 'Stok pengganti tidak cukup untuk ' . $it['name'] . '.'];
                }
            }
            $pr = $this->db->prepare("SELECT COALESCE(SUM(amount_sen), 0) FROM fm_v2_sale_payments WHERE sale_id = ? AND type = 'refund'");
            $pr->execute([$id]);
            $remain = (int) $s['total_sen'] - (int) $pr->fetchColumn();
            if ($remain > 0) {
                $this->db->prepare('INSERT INTO fm_v2_sale_payments (sale_id, type, method, amount_sen, reference, created_by) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$id, 'refund', $method, $remain, null, (int) $user['id']]);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        FmPoints::touch($this->db, 'sale', $id);
        return ['ok' => true];
    }

    /**
     * V2.87 Refund satu item (atau sebahagian unit): stok dipulangkan, bayaran balik direkod (kaedah dipilih), sebab wajib.
     * Jumlah = harga unit x unit (+ waranti tambahan mengikut kadar) dikurangkan potongan mengikut kadar; unit terakhir menutup baki tepat.
     * Bila semua unit sudah dipulangkan, jualan jadi "refunded".
     * @return array{ok:bool,error?:string,amount_sen?:int,done?:bool}
     */
    public function refundItem(array $user, int $saleId, int $itemId, int $qty, string $reason, string $method, bool $replace = false): array
    {
        fm_require($user, 'pos.refund');
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            return ['ok' => false, 'error' => 'Sebab refund diperlukan (maks 255 aksara).'];
        }
        if (!isset(self::METHODS[$method])) {
            return ['ok' => false, 'error' => 'Kaedah refund tidak sah.'];
        }
        if ($qty < 1 || $qty > 999) {
            return ['ok' => false, 'error' => 'Kuantiti refund tidak sah.'];
        }
        $this->db->beginTransaction();
        try {
            $s = $this->find($user, $saleId);
            if ($s !== null && ($user['role'] ?? '') === 'admin' && (int) $s['branch_id'] !== (int) ($user['branch_id'] ?? 0)) $s = null; // Management refund cawangan sendiri sahaja
            if ($s === null) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Jualan tidak dijumpai.'];
            }
            // Kunci baris jualan supaya dua refund serentak tidak melebihi baki.
            $this->db->prepare('SELECT id FROM fm_v2_sales WHERE id = ? FOR UPDATE')->execute([$saleId]);
            $s = $this->find($user, $saleId);
            if ($s === null || $s['status'] !== 'paid') {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Jualan ini sudah direfund.'];
            }
            $items = $this->items($saleId);
            $it = null;
            foreach ($items as $row) {
                if ((int) $row['id'] === $itemId) {
                    $it = $row;
                }
            }
            if ($it === null) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Item tidak dijumpai dalam jualan ini.'];
            }
            $left = (int) $it['qty'] - (int) ($it['refunded_qty'] ?? 0);
            if ($qty > $left) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => $left <= 0 ? 'Item ini sudah direfund.' : 'Hanya ' . $left . ' unit boleh direfund.'];
            }
            $before = (int) ($it['refunded_qty'] ?? 0);
            $after = $before + $qty;
            $lineQty = (int) $it['qty'];
            $extra = (int) $it['warranty_extra_sen'];
            $gross = $qty * (int) $it['unit_price_sen'] + intdiv($extra * $after, $lineQty) - intdiv($extra * $before, $lineQty);
            $pr = $this->db->prepare("SELECT COALESCE(SUM(amount_sen), 0) FROM fm_v2_sale_payments WHERE sale_id = ? AND type = 'refund'");
            $pr->execute([$saleId]);
            $already = (int) $pr->fetchColumn();
            $allDone = true;
            foreach ($items as $row) {
                $r = (int) ($row['refunded_qty'] ?? 0) + ((int) $row['id'] === $itemId ? $qty : 0);
                if ($r < (int) $row['qty']) {
                    $allDone = false;
                }
            }
            $subtotal = max(1, (int) $s['subtotal_sen']);
            $amount = $allDone ? max(0, (int) $s['total_sen'] - $already) : (int) round($gross * (int) $s['total_sen'] / $subtotal);
            $amount = min($amount, max(0, (int) $s['total_sen'] - $already));
            $this->db->prepare('UPDATE fm_v2_sale_items SET refunded_qty = refunded_qty + ? WHERE id = ?')->execute([$qty, $itemId]);
            if (!$this->returnUnits((int) $it['part_id'], $qty, (string) $s['sale_no'], (int) $user['id'], $replace)) {
                $this->db->rollBack();
                return ['ok' => false, 'error' => 'Stok pengganti tidak cukup.'];
            }
            if ($amount > 0) {
                $this->db->prepare('INSERT INTO fm_v2_sale_payments (sale_id, type, method, amount_sen, reference, created_by) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$saleId, 'refund', $method, $amount, mb_substr($reason, 0, 60), (int) $user['id']]);
            }
            if ($allDone) {
                $this->db->prepare("UPDATE fm_v2_sales SET status = 'refunded', refunded_by = ?, refunded_at = CURRENT_TIMESTAMP, refund_reason = ? WHERE id = ? AND status = 'paid'")
                    ->execute([(int) $user['id'], $reason, $saleId]);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        FmPoints::touch($this->db, 'sale', $saleId);
        return ['ok' => true, 'amount_sen' => $amount, 'done' => $allDone];
    }
}

/** HTML POS. Semua output di-escape. */
final class FmPosPages
{
    private static function m(int $sen): string
    {
        return fe(FmRepair::formatMoney($sen));
    }

    private static function hidden(string $csrf, string $do): string
    {
        return '<input type="hidden" name="csrf" value="' . fe($csrf) . '"><input type="hidden" name="do" value="' . fe($do) . '">';
    }

    private static function opts(array $list, string|int $cur): string
    {
        $o = '';
        foreach ($list as $k => $label) {
            $o .= '<option value="' . fe($k) . '"' . ((string) $k === (string) $cur ? ' selected' : '') . '>' . fe($label) . '</option>';
        }
        return $o;
    }

    /**
     * Skrin jualan: pilih cawangan (owner), cari/scan item, troli, bayar.
     * @param list<array<string,mixed>> $branches
     * @param list<array<string,mixed>> $results
     * @param list<array<string,mixed>> $lines
     */
    public static function sell(array $user, array $branches, ?int $branch, string $q, array $results, array $lines, string $csrf, array $old = [], string $error = '', string $notice = '', int $page = 1, int $pages = 1, int $total = 0, string $layout = 'grid', array $cashiers = []): string
    {
        $h = ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '') . ($notice !== '' ? '<p class="fm-notice" role="status">' . $notice . '</p>' : '');
        if (FmRepair::isAdmin($user)) {
            $h .= '<form method="get" action="pos.php" class="panel fm-card inline"><label class="grow">Cawangan jualan<select name="branch" required><option value="">Pilih cawangan</option>';
            foreach ($branches as $b) {
                $h .= '<option value="' . (int) $b['id'] . '"' . ((int) $b['id'] === $branch ? ' selected' : '') . '>' . fe($b['name']) . '</option>';
            }
            $h .= '</select></label><button type="submit" class="ghost">Pilih</button></form>';
        }
        if ($branch === null) {
            return $h . '<p class="muted">' . (FmRepair::isAdmin($user) ? 'Pilih cawangan untuk mula menjual.' : 'Akaun anda tiada cawangan. Hubungi owner.') . '</p>';
        }
        // Katalog: cari/scan + kad item + halaman
        $isA = FmRepair::isAdmin($user);
        $layout = $layout === 'list' ? 'list' : 'grid';
        $keep = ($isA ? '<input type="hidden" name="branch" value="' . $branch . '">' : '') . '<input type="hidden" name="layout" value="' . $layout . '">';
        $tog = '<nav class="fm-picker-toggle" aria-label="Paparan">';
        foreach (['grid' => 'Grid View', 'list' => 'List View'] as $mode => $lab) {
            $tog .= '<a class="' . ($mode === $layout ? 'is-on' : '') . '" href="pos.php?' . fe(http_build_query(array_filter(['branch' => $isA ? $branch : null, 'q' => $q !== '' ? $q : null, 'pg' => $page > 1 ? $page : null, 'layout' => $mode], static fn ($v): bool => $v !== null))) . '"' . ($mode === $layout ? ' aria-current="page"' : '') . '>' . $lab . '</a>';
        }
        $tog .= '</nav>';
        $h .= '<div class="fm-pos fm-pos-cat"><div class="fm-pos-left"><form method="get" action="pos.php" class="panel fm-card inline">' . $keep
            . '<label class="grow">Scan barcode atau cari item<input type="search" name="q" value="' . fe($q) . '" maxlength="60" autofocus autocomplete="off"></label><button type="submit" class="ghost">Cari</button>' . ($q !== '' ? '<a class="btn ghost" href="pos.php' . ($isA ? '?branch=' . $branch : '') . '">Reset</a>' : '') . '' . $tog . '</form>';
        if (!$results) {
            $h .= '<p class="muted">Tiada item sepadan di cawangan ini.</p>';
        } else {
            $canImg = fm_can($user, 'parts.view');
            $bn = '';
            foreach ($branches as $b) {
                if ((int) $b['id'] === $branch) {
                    $bn = (string) $b['name'];
                }
            }
            $canReq = fm_can($user, 'transfer.request') && $bn !== FmParts::STORE_NAME;
            $dialogs = '';
            $h .= '<div class="fm-picker-items fm-picker-' . $layout . '">';
            foreach ($results as $r) {
                $avail = (int) $r['available'];
                $pid = (int) $r['id'];
                $pic = !empty($r['has_image']) && $canImg
                    ? '<img loading="lazy" src="inventory.php?img=' . $pid . '" alt="">'
                    : '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 5 9-5M12 12v9"/></svg>';
                $meta = implode(' · ', array_filter([(string) $r['sku'], (string) ($r['brand'] ?? '')], static fn ($v): bool => $v !== ''));
                if ($canReq && $avail <= 2) {
                    $sq = ($r['store_qty'] ?? null) === null ? null : max(0, (int) $r['store_qty']);
                    $dialogs .= '<dialog class="fm-modal fm-rq-modal" id="fm-rq-' . $pid . '" aria-labelledby="fm-rq-h' . $pid . '"><div class="fm-section-head"><h3 id="fm-rq-h' . $pid . '">Minta stok</h3><button type="button" class="ghost" data-fm-dlg-close>Tutup</button></div>'
                        . '<form method="post" action="pos.php" class="fm-rq-form">' . self::hidden($csrf, 'stock_req') . '<input type="hidden" name="part_id" value="' . $pid . '"><input type="hidden" name="q" value="' . fe($q) . '"><input type="hidden" name="pg" value="' . $page . '"><input type="hidden" name="layout" value="' . $layout . '">'
                        . '<dl class="fm-rq-info"><dt>Item</dt><dd><strong>' . fe($r['name']) . '</strong></dd><dt>' . fe(FmParts::STORE_NAME) . '</dt><dd><strong>' . ($sq === null ? 'Tiada rekod' : (string) $sq) . '</strong></dd><dt>Stok ' . fe($bn) . '</dt><dd>' . max(0, $avail) . '</dd></dl>'
                        . ($sq === null ? '<p class="error">Item ini tiada rekod di ' . fe(FmParts::STORE_NAME) . '.</p>' : '<label>Kuantiti<input type="number" name="qty" min="1" max="1000" value="1" required inputmode="numeric"></label><label>Nota<input type="text" name="note" maxlength="150" placeholder="Nota (pilihan)"></label><div class="fm-rq-actions"><button type="submit">Hantar permintaan</button><button type="button" class="ghost" data-fm-dlg-close>Batal</button></div><p class="muted small">Permintaan masuk Pindah stok untuk cawangan ' . fe($bn) . '. Troli tidak berubah.</p>')
                        . '</form></dialog>';
                }
                $hit = $avail > 0
                    ? '<form method="post" action="pos.php" class="fm-picker-add fm-picker-hitform">' . self::hidden($csrf, 'add') . '<input type="hidden" name="part_id" value="' . $pid . '"><input type="hidden" name="q" value="' . fe($q) . '"><input type="hidden" name="pg" value="' . $page . '"><input type="hidden" name="layout" value="' . $layout . '"><button type="submit" class="fm-picker-hit" aria-label="' . fe('Tambah ' . $r['name'] . ' ke troli') . '"></button></form>'
                    : '';
                $h .= '<article class="fm-picker-item' . ($avail > 0 ? ' is-avail' : ' is-out') . '">' . $hit . '<div class="fm-picker-pic">' . $pic . '</div><div class="fm-picker-name"><strong>' . fe($r['name']) . '</strong><span class="fm-picker-code">' . fe($meta) . '</span></div>'
                    . '<div class="fm-picker-price"><b>' . self::m((int) $r['price_sen']) . '</b>' . ($canReq && $avail <= 2 ? '<button type="button" class="fm-pill fm-pill-btn ' : '<span class="fm-pill ') . ($avail >= FmParts::LOW ? 'fm-ok' : ($avail > 0 ? 'fm-warn' : 'fm-bad')) . '"' . ($canReq && $avail <= 2 ? ' data-fm-dlg="fm-rq-' . $pid . '" title="Minta stok dari ' . fe(FmParts::STORE_NAME) . '" aria-label="' . fe('Minta stok ' . $r['name'] . ' (stok semasa ' . max(0, $avail) . ')') . '"' : '') . '>' . ($avail > 0 ? $avail . ' stok' : 'Habis') . ($canReq && $avail <= 2 ? '</button>' : '</span>') . '</div>' . ($avail > 0 ? '' : '<button type="button" disabled class="fm-picker-unavailable">Stok habis</button>') . '</article>';
            }
            $h .= '</div>' . $dialogs;
            if ($pages > 1) {
                $h .= FmRepairPages::roundPager($page, $pages, $total, 'item', static fn (int $n): string => 'pos.php?' . http_build_query(array_filter(['branch' => $isA ? $branch : null, 'q' => $q !== '' ? $q : null, 'layout' => $layout === 'list' ? 'list' : null, 'pg' => $n > 1 ? $n : null], static fn ($v): bool => $v !== null)));
            }
        }
        $h .= '</div><div class="fm-pos-right"><form method="post" action="pos.php" data-fm-postotal><input type="hidden" name="csrf" value="' . fe($csrf) . '"><section class="panel fm-card"><div class="fm-section-head"><h3>Butiran bayaran</h3>'
            . ($lines ? '<span><button type="submit" name="do" value="update" class="ghost fm-pos-upd" formnovalidate>Kemas kini troli</button> <button type="submit" name="do" value="clear" class="link" formnovalidate>Kosongkan</button></span>' : '') . '</div>';
        if (!$lines) {
            return $h . '<p class="muted small">Belum ada item. Klik kad item di sebelah kiri.</p></section></form></div></div>';
        }
        $v = static fn (string $k, int $id, string $def = ''): string => is_array($old[$k] ?? null) && is_string($old[$k][$id] ?? null) ? $old[$k][$id] : $def;
        $o = static fn (string $k, string $def = ''): string => is_string($old[$k] ?? null) ? $old[$k] : $def;
        $sub = 0;
        $showCost = fm_can($user, 'parts.manage');
        $canPrice = FmPos::canSetPrice($user);
        $h .= '<div class="fm-table-wrap"><table class="fm-list fm-pos-cart"><thead><tr><th>Item</th><th>Qty</th>' . ($showCost ? '<th>Kos</th>' : '') . '<th>Harga</th><th>Waranti</th><th></th></tr></thead><tbody>';
        foreach ($lines as $l) {
            $id = (int) $l['id'];
            $sub += (int) $l['qty'] * (int) $l['price_sen'];
            $h .= '<tr data-fm-pr="' . $id . '"><td><strong>' . fe($l['name']) . '</strong><br><span class="muted small">' . fe($l['sku']) . ' · stok ' . max(0, (int) $l['available']) . '</span></td>'
                . '<td><input name="qty[' . $id . ']" type="number" min="1" max="999" value="' . (int) $l['qty'] . '" inputmode="numeric" data-fm-uq aria-label="' . fe('Kuantiti ' . $l['name']) . '"></td>'
                . ($showCost ? '<td class="num">' . number_format((int) $l['cost_sen'] / 100, 2) . '</td>' : '')
                . '<td class="num">' . ($canPrice ? '<input name="uprice[' . $id . ']" type="text" inputmode="decimal" value="' . number_format((int) $l['price_sen'] / 100, 2, '.', '') . '" class="fm-pos-up" data-fm-up aria-label="' . fe('Harga ' . $l['name']) . '">' : number_format((int) $l['price_sen'] / 100, 2)) . '</td>'
                . '<td>' . self::lwSelect($id, (string) $v('lw', $id, '0'), (string) $l['name']) . '</td>'
                . '<td><button type="submit" name="remove" value="' . $id . '" class="ghost" formnovalidate aria-label="' . fe('Buang ' . $l['name']) . '" title="Buang item">&times;</button></td></tr>';
        }
        $h .= '</tbody></table></div>';
        $canDisc = fm_can($user, 'pos.discount');
        $h .= '<div class="fm-line fm-grand"><span>Jumlah item</span><b data-fm-possum>' . self::m($sub) . '</b></div>'
            . '<p class="muted small">Tekan Enter atau Kemas kini troli selepas tukar kuantiti.</p></section>'
            . '<section class="panel fm-card"><div class="fm-section-head"><h3>Bayaran</h3></div><div class="fm-pos-pay">'
            . '<label>Nama pelanggan<input name="customer_name" maxlength="100" value="' . fe($o('customer_name')) . '"></label>'
            . '<label>No. telefon<input name="customer_phone" inputmode="tel" maxlength="20" value="' . fe($o('customer_phone')) . '"></label>'
            . '<label>Kaedah bayaran<select name="method">' . self::opts(FmPos::METHODS, $o('method', 'cash')) . '</select></label>'
            . '<label>Juruwang<select name="cashier_id">' . self::opts($cashiers, $o('cashier_id', (string) (int) $user['id'])) . '</select></label>'
            . ($canDisc ? '<label>Potongan (RM)<input name="discount" inputmode="decimal" value="' . fe($o('discount', '0.00')) . '"></label>' : '')
            . '<label' . ($canDisc ? ' class="wide"' : '') . '>Nota<input name="note" maxlength="255" value="' . fe($o('note')) . '"></label>'
            . '</div><div class="fm-cash" data-fm-cash data-fm-pos data-due="' . fe(number_format($sub / 100, 2, '.', '')) . '"><label>Wang diterima (RM)<input name="tendered" type="text" class="fm-cashin" inputmode="decimal" autocomplete="off" placeholder="0.00 (kosong = jumlah tepat)" value="' . fe($o('tendered')) . '"></label>'
            . '<div class="fm-cashq"><button type="button" data-q="exact">Tepat</button><button type="button" data-q="50">RM 50</button><button type="button" data-q="100">RM 100</button><button type="button" data-q="200">RM 200</button><button type="button" data-q="0">Kosongkan</button></div>'
            . '<div class="fm-chg"><span>Baki dikembalikan</span><b data-fm-change>RM 0.00</b></div></div>'
            . '<button type="submit" name="do" value="checkout" class="fm-big-btn">Bayar &amp; simpan</button></section></form></div></div>';
        return $h;
    }

    /** @param array<string,mixed> $day */
    public static function sales(array $user, array $day, string $date, int $branch, string $q, array $branches, string $csrf = '', int $page = 1): string
    {
        $h = '<form method="get" action="pos.php" class="panel fm-card inline fm-sp-filter" data-fm-auto><input type="hidden" name="view" value="sales">'
            . '<label>Tarikh<input type="date" name="date" value="' . fe($date) . '"></label>';
        if (FmPos::seesAll($user)) {
            $h .= '<label>Cawangan<select name="branch"><option value="0">Semua cawangan</option>';
            foreach ($branches as $b) {
                $h .= '<option value="' . (int) $b['id'] . '"' . ((int) $b['id'] === $branch ? ' selected' : '') . '>' . fe($b['name']) . '</option>';
            }
            $h .= '</select></label>';
        }
        $h .= '<label class="grow fm-paid-q">Cari no resit, telefon, nama atau IMEI<input type="search" name="q" value="' . fe($q) . '" maxlength="60"></label>' . ($q !== '' || $date !== date('Y-m-d') || (FmPos::seesAll($user) && $branch > 0) ? '<a class="btn ghost" href="pos.php?view=sales">Reset</a>' : '') . '</form>';
        // V2.139 Navigasi hari seperti Invois dibayar: ← Jualan Opay DD/MM/YYYY →; tiada hari akan datang.
        $dateOk = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && strtotime($date) !== false ? $date : date('Y-m-d');
        $todayKl = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
        $dayAt = static fn (int $off): string => date('Y-m-d', strtotime($dateOk . ' ' . ($off >= 0 ? '+' : '') . $off . ' day'));
        $navLink = static fn (string $d): string => 'pos.php?' . fe(http_build_query(array_filter(['view' => 'sales', 'date' => $d, 'branch' => $branch > 0 ? $branch : null, 'q' => $q !== '' ? $q : null], static fn ($v): bool => $v !== null)));
        $nav = '<div class="fm-pl-nav"><a class="btn ghost" href="' . $navLink($dayAt(-1)) . '" aria-label="Hari sebelum">&larr;</a><h2>Jualan Opay ' . fe(date('d/m/Y', strtotime($dateOk))) . '</h2>'
            . ($dateOk < $todayKl ? '<a class="btn ghost" href="' . $navLink($dayAt(1)) . '" aria-label="Hari selepas">&rarr;</a>' : '<span class="btn ghost fm-off" aria-hidden="true">&rarr;</span>') . '</div>';
        $card = static fn (string $label, string $value): string => '<div class="fm-mini"><span><span class="muted small">' . fe($label) . '</span><strong>' . $value . '</strong></span></div>';
        $stats = '<div class="fm-mini-stats fm-inv-stats fm-stats-padat">' . $card('Jualan bersih', self::m($day['total_sen'])) . $card('Bil. resit', (string) (int) $day['count']);
        foreach ($day['by_method'] as $m => $sen) {
            $stats .= $card(FmPos::methodLabel((string) $m), self::m($sen));
        }
        if ($day['refund_sen'] > 0) {
            $stats .= $card('Refund', self::m($day['refund_sen']));
        }
        $stats .= '</div>';
        // V2.145 kad jumlah di atas penapis; navigasi hari di bawah penapis.
        $h = $stats . $h . $nav;
        if (!$day['rows']) {
            return $h . '<p class="muted">Tiada jualan pada tarikh ini.</p>';
        }
        $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Resit</th><th>Masa</th><th>Pelanggan</th><th>Item</th><th>Kaedah</th><th>Jumlah</th><th>Juruwang</th><th>Cawangan</th><th>Tindakan</th><th class="fm-c-bank">Bank Receipt</th></tr></thead><tbody>';
        $canRet = fm_can($user, 'pos.refund');
        $dialogs = '';
        // V2.88 10 jualan setiap halaman (jumlah kad di atas tetap untuk seluruh hari).
        $per = 10;
        $total = count($day['rows']);
        $pages = max(1, (int) ceil($total / $per));
        $page = max(1, min($pages, $page));
        foreach (array_slice($day['rows'], ($page - 1) * $per, $per) as $r) {
            $h .= '<tr' . ($r['status'] === 'refunded' || (int) ($r['refunded_sen'] ?? 0) > 0 ? ' class="is-refund"' : '') . '><td><a href="pos.php?id=' . (int) $r['id'] . '">' . fe($r['sale_no']) . '</a>' . ($r['status'] === 'refunded' ? ' <span class="fm-pill fm-bad">Refund</span>' : ((int) ($r['refunded_sen'] ?? 0) > 0 ? ' <span class="fm-pill fm-bad">Refund ' . self::m((int) $r['refunded_sen']) . '</span>' : '')) . '</td><td>' . fe(substr((string) $r['created_at'], 11, 5)) . '</td>'
                . '<td>' . fe($r['customer_name'] ?? '-') . '<br><span class="muted small">' . fe($r['customer_phone'] ?? '') . '</span></td><td>' . self::saleCodes($r) . '</td>'
                . '<td>' . fe(($r['method'] ?? '') !== '' ? FmPos::methodLabel((string) $r['method']) : '-') . '</td><td class="nowrap"><b>' . self::m((int) $r['total_sen']) . '</b></td><td>' . fe($r['cashier']) . '</td><td>' . fe($r['branch_name']) . '</td>'
                . '<td class="fm-sale-acts"><a class="fm-shortcut fm-sc-print" href="pos.php?id=' . (int) $r['id'] . '&amp;print=1" title="Lihat resit" aria-label="Lihat resit">' . FmRepairPages::actionIcon('receipt') . '</a>'
                . (($user['role'] ?? '') === 'owner' ? ' <button type="button" class="fm-shortcut fm-sc-edit" data-fm-dlg="fm-se-' . (int) $r['id'] . '" title="Edit jualan" aria-label="Edit jualan">' . FmRepairPages::actionIcon('edit') . '</button>' : '')
                . (($user['role'] ?? '') === 'owner' && $r['status'] === 'paid' && !self::hasRefund($r) ? ' <button type="button" class="fm-shortcut fm-sc-del" data-fm-dlg="fm-sd-' . (int) $r['id'] . '" title="Padam jualan" aria-label="Padam jualan">' . FmRepairPages::actionIcon('delete') . '</button>' : '')
                . ($canRet && $r['status'] === 'paid' ? ' <a class="fm-shortcut fm-sc-return" href="pos.php?id=' . (int) $r['id'] . '&amp;return=1#fm-return" data-fm-dlg="fm-rq-' . (int) $r['id'] . '" title="Return / refund" aria-label="Return / refund">' . FmRepairPages::actionIcon('return') . '</a>' : '') . '</td><td class="fm-c-bank">' . self::bankReceiptCell($r, $date, $branch, $q, $page, $csrf) . '</td></tr>';
            $dialogs .= self::saleDialog($user, $r, $csrf, $canRet);
            if (($user['role'] ?? '') === 'owner') $dialogs .= self::editDialog($r, $csrf);
            if (($user['role'] ?? '') === 'owner' && $r['status'] === 'paid' && !self::hasRefund($r)) $dialogs .= self::deleteDialog($r, $csrf);
            if ((string) ($r['bank_receipt'] ?? '') !== '' && (int) ($r['noncash_n'] ?? 0) > 0) {
                $dialogs .= FmRepairPages::bankDialog('fm-bk-s' . (int) $r['id'], 'Bukti bayaran ' . (string) $r['sale_no'], 'pos.php?receipt=' . (int) $r['id']);
            }
        }
        $h .= '</tbody></table></div>';
        if ($pages > 1) {
            $h .= FmRepairPages::roundPager($page, $pages, $total, 'jualan', static fn (int $n): string => 'pos.php?' . http_build_query(array_filter(
                ['view' => 'sales', 'date' => $date, 'branch' => $branch > 0 ? $branch : null, 'q' => $q !== '' ? $q : null, 'pg' => $n > 1 ? $n : null],
                static fn ($v): bool => $v !== null
            )));
        }
        return $h . $dialogs;
    }

    private static function lwSelect(int $id, string $cur, string $name): string
    {
        $h = '<select name="lw[' . $id . ']" class="fm-pos-lw" data-fm-lw aria-label="' . fe('Waranti ' . $name) . '">';
        foreach (FmRepair::LINE_WARRANTY as $code => $label) {
            $h .= '<option value="' . $code . '"' . ((string) $code === $cur ? ' selected' : '') . '>' . fe($label) . '</option>';
        }
        return $h . '</select>';
    }

    /** Lajur Item: kod barcode sahaja; klik buka pop-up butiran/refund (tanpa JS = halaman jualan). */
    private static function saleCodes(array $r): string
    {
        // V2.89 setiap kod pada barisnya sendiri (satu di bawah yang lain).
        $codes = [];
        foreach ($r['items'] ?? [] as $it) {
            $c = trim((string) ($it['code'] ?? ''));
            if ($c !== '') {
                $codes[] = fe($c);
            }
        }
        if (!$codes) {
            $raw = trim((string) ($r['item_names'] ?? ''));
            $codes = $raw === '' ? [] : array_map('fe', array_map('trim', explode(',', $raw)));
        }
        $label = $codes ? implode('<br>', $codes) : '-';
        return '<a class="fm-sale-codes" href="pos.php?id=' . (int) $r['id'] . '" data-fm-dlg="fm-rq-' . (int) $r['id'] . '" title="Lihat butiran item">' . $label . '</a>';
    }

    /** V2.136 Pop-up Edit jualan (owner), susunan A: 3 lajur, tarikh jualan boleh ditukar, jumlah + alasan + Simpan sebaris. @param array<string,mixed> $r */
    private static function editDialog(array $r, string $csrf): string
    {
        $id = (int) $r['id'];
        $refunded = false;
        foreach ($r['items'] ?? [] as $it) { if ((int) ($it['refunded_qty'] ?? 0) > 0) $refunded = true; }
        $priceOk = (string) $r['status'] === 'paid' && !$refunded;
        $h = '<dialog class="fm-modal fm-rq-modal fm-sale-modal fm-se-modal" id="fm-se-' . $id . '" aria-labelledby="fm-se-h' . $id . '"><div class="fm-section-head"><h3 id="fm-se-h' . $id . '">Edit ' . fe($r['sale_no']) . '</h3><button type="button" class="ghost" data-fm-dlg-close>Tutup</button></div>'
            . '<form method="post" action="pos.php" class="fm-sale-edit"><input type="hidden" name="csrf" value="' . fe($csrf) . '"><input type="hidden" name="do" value="owner_edit"><input type="hidden" name="id" value="' . $id . '">'
            . '<div class="fm-se-grid3"><label>Nama<input name="customer_name" maxlength="100" value="' . fe((string) ($r['customer_name'] ?? '')) . '"></label>'
            . '<label>Telefon<input name="customer_phone" maxlength="20" inputmode="tel" value="' . fe((string) ($r['customer_phone'] ?? '')) . '"></label>'
            . '<label>Tarikh jualan<input type="datetime-local" name="sold_at" max="' . fe(date('Y-m-d\TH:i')) . '" value="' . fe(date('Y-m-d\TH:i', strtotime((string) $r['created_at']) ?: time())) . '"></label>'
            . '<label>Kaedah<select name="method"><option value="">(tidak ubah)</option>' . self::opts(FmPos::METHODS, (string) ($r['method'] ?? '')) . '</select></label>'
            . '<label class="fm-se-span2">Nota<input name="note" maxlength="120" value="' . fe((string) preg_replace('/ \| Edit owner .*$/s', '', (string) ($r['note'] ?? ''))) . '"></label></div>'
            . '<div class="fm-table-wrap"><table class="fm-list fm-se-items"><thead><tr><th>Item</th><th>Qty</th><th>Harga (RM)</th></tr></thead><tbody>';
        foreach ($r['items'] ?? [] as $it) {
            $iid = (int) $it['id'];
            $h .= '<tr><td>' . fe($it['name']) . ($priceOk ? '<input name="swap[' . $iid . ']" maxlength="40" placeholder="Tukar item: barcode / SKU" aria-label="' . fe('Tukar item ' . $it['name']) . '" class="fm-se-swap">' : '') . '</td>'
                . '<td><input type="number" name="qty[' . $iid . ']" min="1" max="999" inputmode="numeric" value="' . (int) $it['qty'] . '"' . ($priceOk ? '' : ' readonly') . ' aria-label="' . fe('Qty ' . $it['name']) . '" class="fm-se-qty"></td><td><input name="price[' . (int) $it['id'] . ']" inputmode="decimal" value="' . fe(number_format((int) $it['unit_price_sen'] / 100, 2, '.', '')) . '"' . ($priceOk ? '' : ' readonly') . ' aria-label="Harga ' . fe($it['name']) . '"></td></tr>';
        }
        return $h . '</tbody></table></div>'
            . '<div class="fm-se-foot"><label>Alasan ubahan<input name="reason" maxlength="80" required placeholder="Contoh: salah harga"></label><b class="fm-se-total">' . self::m((int) $r['total_sen']) . '</b><button type="submit">Simpan</button></div>'
            . '<p class="muted small">' . ($priceOk ? 'Harga, qty atau item baru melaraskan jumlah dan bayaran (satu bayaran sahaja) dan stok cawangan jualan.' : 'Harga, qty dan item dikunci: jualan ada refund.') . ' Tarikh baru memindahkan jualan ke hari itu. Ubahan dicatat pada nota.</p></form></dialog>';
    }

    /** @param array<string,mixed> $r */
    private static function hasRefund(array $r): bool
    {
        if ((int) ($r['refunded_sen'] ?? 0) > 0) return true;
        foreach ($r['items'] ?? [] as $it) { if ((int) ($it['refunded_qty'] ?? 0) > 0) return true; }
        return false;
    }

    /** Pop-up sahkan padam jualan (owner): stok dipulangkan ke stok asal. @param array<string,mixed> $r */
    private static function deleteDialog(array $r, string $csrf): string
    {
        $id = (int) $r['id'];
        $list = '';
        foreach ($r['items'] ?? [] as $it) $list .= '<li>' . fe($it['name']) . ' &times; ' . (int) $it['qty'] . '</li>';
        return '<dialog class="fm-modal fm-rq-modal fm-sale-modal" id="fm-sd-' . $id . '" aria-labelledby="fm-sd-h' . $id . '"><div class="fm-section-head"><h3 id="fm-sd-h' . $id . '">Padam ' . fe($r['sale_no']) . '</h3><button type="button" class="ghost" data-fm-dlg-close>Tutup</button></div>'
            . '<form method="post" action="pos.php"><input type="hidden" name="csrf" value="' . fe($csrf) . '"><input type="hidden" name="do" value="owner_delete"><input type="hidden" name="id" value="' . $id . '">'
            . '<p>Jualan ' . self::m((int) $r['total_sen']) . ' akan dipadam. Stok dipulangkan ke stok asal cawangan:</p><ul>' . $list . '</ul>'
            . '<label>Sebab padam<input name="reason" maxlength="80" required placeholder="Contoh: salah masuk jualan"></label>'
            . '<p><button type="submit" class="fm-btn-del">Padam jualan</button></p></form></dialog>';
    }

    private static function saleDialog(array $user, array $r, string $csrf, bool $canRet): string
    {
        $id = (int) $r['id'];
        $created = strtotime((string) $r['created_at']) ?: time();
        $can = $canRet && $r['status'] === 'paid';
        $h = '<dialog class="fm-modal fm-rq-modal fm-sale-modal" id="fm-rq-' . $id . '" aria-labelledby="fm-rq-h' . $id . '"><div class="fm-section-head"><h3 id="fm-rq-h' . $id . '">' . fe($r['sale_no']) . ($r['status'] === 'refunded' ? ' <span class="fm-pill fm-bad">Sudah di-refund</span>' : '') . '</h3><button type="button" class="ghost" data-fm-dlg-close>Tutup</button></div>';
        if ($can) {
            $mDef = isset(FmPos::METHODS[(string) ($r['method'] ?? '')]) ? (string) $r['method'] : 'cash';
            $h .= '<form method="post" action="pos.php" class="fm-sale-refund-form"><input type="hidden" name="csrf" value="' . fe($csrf) . '"><input type="hidden" name="do" value="refund_item"><input type="hidden" name="id" value="' . $id . '">'
                . '<div class="fm-sale-refund"><label>Kaedah bayar balik<select name="method">' . self::opts(FmPos::METHODS, $mDef) . '</select></label>'
                . '<label>Sebab refund<input name="reason" maxlength="255" required placeholder="Contoh: rosak / salah item"></label>' . '<label>Ganti stok<select name="replace"><option value="0">Tidak</option><option value="1">Ya (beri unit baru, tolak stok)</option></select></label></div>';
        }
        $h .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Kod</th><th>Nama</th><th>Qty</th><th>Waranti</th><th>RM/pc</th><th>Jumlah</th>' . ($can ? '<th>Refund</th>' : '') . '</tr></thead><tbody>';
        foreach ($r['items'] ?? [] as $it) {
            $wd = (int) $it['warranty_days'] + (int) $it['warranty_extra_days'];
            $iid = (int) $it['id'];
            $done = (int) ($it['refunded_qty'] ?? 0);
            $left = (int) $it['qty'] - $done;
            $h .= '<tr><td>' . fe($it['code']) . '</td><td>' . fe($it['name']) . '</td><td>' . (int) $it['qty'] . ($done > 0 ? '<br><span class="fm-pill fm-bad">' . $done . ' refund</span>' : '') . '</td>'
                . '<td>' . fe(FmRepairPages::warrantyText($it)) . ($wd > 0 ? '<br><span class="muted small">sehingga ' . fe(date('d/m/Y', $created + $wd * 86400)) . '</span>' : '') . '</td>'
                . '<td class="nowrap">' . number_format((int) $it['unit_price_sen'] / 100, 2) . '</td>'
                . '<td class="nowrap"><b>' . number_format(((int) $it['qty'] * (int) $it['unit_price_sen'] + (int) $it['warranty_extra_sen']) / 100, 2) . '</b></td>';
            if ($can) {
                $h .= '<td class="fm-sale-rfcell">' . ($left > 0
                    ? ($left > 1 ? '<input type="number" name="qty[' . $iid . ']" min="1" max="' . $left . '" value="' . $left . '" inputmode="numeric" aria-label="' . fe('Qty refund ' . $it['name']) . '">' : '<input type="hidden" name="qty[' . $iid . ']" value="1">')
                        . '<button type="submit" name="item" value="' . $iid . '" class="ghost fm-refund-btn" title="Refund item ini">Refund</button>'
                    : '<span class="muted small">Selesai</span>') . '</td>';
            }
            $h .= '</tr>';
        }
        $h .= '</tbody></table></div>'
            . ((int) $r['discount_sen'] > 0 ? '<div class="fm-line muted"><span>Potongan</span><b>− ' . self::m((int) $r['discount_sen']) . '</b></div>' : '')
            . '<div class="fm-line fm-grand"><span>Jumlah</span><b>' . self::m((int) $r['total_sen']) . '</b></div>'
            . ((int) ($r['refunded_sen'] ?? 0) > 0 ? '<div class="fm-line muted"><span>Sudah dibayar balik</span><b>' . self::m((int) $r['refunded_sen']) . '</b></div>' : '');
        if ($can) {
            $h .= '<div class="fm-sale-refund-all"><button type="submit" name="all" value="1" class="ghost fm-refund-btn">Refund semua baki</button></div>'
                . '<p class="muted small">Butang Refund pada baris memulangkan item itu ke stok dan merekod bayaran balik mengikut kadar (potongan dikira sama rata).</p></form>';
        }
        return $h . '</dialog>';
    }

    /** V2.95 Lajur Bank Receipt (senarai jualan): butang muat naik + gambar kecil, hanya untuk jualan yang ada bayaran bukan tunai. */
    private static function bankReceiptCell(array $r, string $date, int $branch, string $q, int $page, string $csrf): string
    {
        if ((int) ($r['noncash_n'] ?? 0) < 1) {
            return '<span class="muted small">–</span>';
        }
        $id = (int) $r['id'];
        $has = (string) ($r['bank_receipt'] ?? '') !== '';
        $label = $has ? 'Tukar bukti bayaran' : 'Muat naik bukti bayaran';
        $img = $has ? '<a class="fm-bank-thumb" href="pos.php?receipt=' . $id . '" target="_blank" rel="noopener" data-fm-bank="fm-bk-s' . $id . '" title="Lihat bukti bayaran"><img src="pos.php?receipt=' . $id . '" alt="Bukti bayaran ' . fe($r['sale_no']) . '" loading="lazy"></a>' : '';
        $up = '<form method="post" action="pos.php" enctype="multipart/form-data" class="fm-bank-form"><input type="hidden" name="do" value="bank_receipt"><input type="hidden" name="id" value="' . $id . '">'
            . '<input type="hidden" name="csrf" value="' . fe($csrf) . '"><input type="hidden" name="back_date" value="' . fe($date) . '">'
            . ($branch > 0 ? '<input type="hidden" name="back_branch" value="' . $branch . '">' : '') . ($q !== '' ? '<input type="hidden" name="back_q" value="' . fe($q) . '">' : '') . ($page > 1 ? '<input type="hidden" name="back_pg" value="' . $page . '">' : '')
            . '<label class="fm-bank-up" title="' . $label . '"><span class="fm-bank-ico" aria-hidden="true">&#8679;</span><span class="fm-sr">' . $label . '</span><input type="file" name="receipt" accept="image/*" data-fm-autosubmit></label></form>';
        return '<div class="fm-bank-cell">' . $up . $img . '</div>';
    }

    /** @param list<array<string,mixed>> $items @param list<array<string,mixed>> $pays */
    public static function show(array $user, array $s, array $items, array $pays, string $csrf, string $error = '', string $notice = '', bool $openReturn = false): string
    {
        $id = (int) $s['id'];
        $h = '<p><a class="fm-back" href="pos.php?view=sales&amp;date=' . fe(substr((string) $s['created_at'], 0, 10)) . '">&larr; Senarai jualan</a></p>'
            . '<div class="fm-thead"><h2>' . fe($s['sale_no']) . '</h2>' . ($s['status'] === 'refunded' ? '<span class="fm-pill fm-bad">Refund</span>' : '<span class="fm-pill fm-ok">Dibayar</span>')
            . '<span class="fm-print-links"><a class="btn ghost" href="pos.php?id=' . $id . '&amp;print=1">Cetak resit</a></span></div>'
            . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '') . ($notice !== '' ? '<p class="fm-notice" role="status">' . fe($notice) . '</p>' : '')
            . '<div class="fm-ticket"><div class="fm-tmain"><section class="panel fm-card"><div class="fm-section-head"><h3>Butiran</h3><span class="muted small">' . fe($s['branch_name']) . ' · ' . fe(substr((string) $s['created_at'], 0, 16)) . ' · ' . fe($s['cashier']) . '</span></div><dl>'
            . '<dt>Pelanggan</dt><dd>' . fe($s['customer_name'] ?? '-') . ($s['customer_phone'] !== null ? ' · ' . fe($s['customer_phone']) : '') . '</dd>'
            . '<dt>Nota</dt><dd>' . fe($s['note'] ?? '-') . '</dd>'
            . ($s['status'] === 'refunded' ? '<dt>Refund</dt><dd>' . fe(substr((string) $s['refunded_at'], 0, 16) . ' oleh ' . $s['refunded_name'] . ': ' . $s['refund_reason']) . '</dd>' : '')
            . '</dl></section><section class="panel fm-card"><div class="fm-section-head"><h3>Item</h3></div><div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Item</th><th>IMEI</th><th>Qty</th><th>Harga</th><th>Waranti</th><th>Jumlah</th></tr></thead><tbody>';
        $created = strtotime((string) $s['created_at']) ?: time();
        foreach ($items as $it) {
            $wd = (int) $it['warranty_days'] + (int) $it['warranty_extra_days'];
            $h .= '<tr><td>' . fe($it['name']) . '<br><span class="muted small">' . fe($it['sku']) . '</span></td><td>' . fe($it['imei'] ?? '-') . '</td><td>' . (int) $it['qty'] . '</td><td>' . self::m((int) $it['unit_price_sen']) . '</td>'
                . '<td>' . fe(FmRepairPages::warrantyText($it)) . ($wd > 0 ? '<br><span class="muted small">sehingga ' . fe(date('d/m/Y', $created + $wd * 86400)) . '</span>' : '') . ((int) $it['warranty_extra_sen'] > 0 ? '<br><span class="muted small">+' . self::m((int) $it['warranty_extra_sen']) . '</span>' : '') . '</td>'
                . '<td>' . self::m((int) $it['qty'] * (int) $it['unit_price_sen'] + (int) $it['warranty_extra_sen']) . '</td></tr>';
        }
        $h .= '</tbody></table></div></section></div><div class="fm-tside"><section class="panel fm-card fm-bill"><div class="fm-section-head"><h3>Bayaran</h3></div>'
            . '<div class="fm-line"><span>Jumlah kecil</span><b>' . self::m((int) $s['subtotal_sen']) . '</b></div>'
            . ((int) $s['discount_sen'] > 0 ? '<div class="fm-line"><span>Potongan</span><b>− ' . self::m((int) $s['discount_sen']) . '</b></div>' : '')
            . '<div class="fm-line fm-grand"><span>Jumlah</span><b>' . self::m((int) $s['total_sen']) . '</b></div>';
        foreach ($pays as $p) {
            $h .= '<div class="fm-line muted"><span>' . fe(($p['type'] === 'refund' ? 'Refund' : 'Bayaran') . ' · ' . FmPos::methodLabel((string) $p['method']) . ($p['reference'] !== null ? ' · ' . $p['reference'] : '')) . '</span><b>' . ($p['type'] === 'refund' ? '− ' : '') . self::m((int) $p['amount_sen']) . '</b></div>';
            if ($p['type'] === 'payment' && $p['tendered_sen'] !== null && (int) $p['tendered_sen'] > (int) $p['amount_sen']) {
                $h .= '<div class="fm-line muted"><span>Diterima ' . self::m((int) $p['tendered_sen']) . '</span><b>Baki ' . self::m((int) $p['tendered_sen'] - (int) $p['amount_sen']) . '</b></div>';
            }
        }
        if ($s['status'] === 'paid' && fm_can($user, 'pos.refund')) {
            $h .= '<details id="fm-return"' . ($openReturn ? ' open' : '') . '><summary>Refund jualan</summary><form method="post" action="pos.php" class="inline"><input type="hidden" name="csrf" value="' . fe($csrf) . '"><input type="hidden" name="do" value="refund"><input type="hidden" name="id" value="' . $id . '">'
                . '<label>Kaedah<select name="method">' . self::opts(FmPos::METHODS, 'cash') . '</select></label><label class="grow">Sebab<input name="reason" maxlength="255" required></label>' . '<label>Ganti stok<select name="replace"><option value="0">Tidak</option><option value="1">Ya (beri unit baru, tolak stok)</option></select></label>'
                . '<button type="submit" class="ghost">Refund ' . self::m((int) $s['total_sen']) . '</button></form><p class="muted small">Semua item dipulangkan ke stok.</p></details>';
        }
        return $h . '</section></div></div>';
    }

    /** Resit 80 mm (susun atur B, sama seperti resit Repair). */
    public static function receipt(array $s, array $items, array $pays): string
    {
        $created = strtotime((string) $s['created_at']) ?: time();
        $money = static fn (int $sen): string => fe(number_format($sen / 100, 2));
        $refunded = $s['status'] === 'refunded';
        $h = fm_receipt_header_html((int) $s['branch_id'], (string) $s['branch_name'])
            . '<div class="fm-b-top"><div><span class="fm-b-lbl">' . ($refunded ? 'RESIT JUALAN (REFUND)' : 'RESIT JUALAN') . '</span><b class="fm-b-no">' . fe($s['sale_no']) . '</b>'
            . '<span class="fm-b-lbl">' . fe(date('d/m/Y H:i', $created)) . '</span></div><span class="fm-b-pill">' . ($refunded ? 'REFUND' : 'LUNAS') . '</span></div>'
            . '<div class="fm-b-box"><div>Juruwang: <b>' . fe($s['cashier']) . '</b></div>'
            . ($s['customer_name'] !== null || $s['customer_phone'] !== null ? '<div>' . fe(trim(($s['customer_name'] ?? '') . ' ' . ($s['customer_phone'] ?? ''))) . '</div>' : '') . '</div>'
            . '<table class="fm-b-items"><tbody>';
        foreach ($items as $it) {
            $wd = (int) $it['warranty_days'] + (int) $it['warranty_extra_days'];
            $h .= '<tr><td>' . fe($it['name']) . ' x' . (int) $it['qty'] . ($it['imei'] !== null ? '<small>IMEI ' . fe($it['imei']) . '</small>' : '')
                . ($wd > 0 ? '<small>Waranti ' . fe(FmRepairPages::warrantyText($it)) . ' → ' . fe(date('d/m/Y', $created + $wd * 86400)) . '</small>' : '') . '</td>'
                . '<td>' . $money((int) $it['qty'] * (int) $it['unit_price_sen']) . '</td></tr>';
            if ((int) $it['warranty_extra_sen'] > 0) {
                $h .= '<tr><td>Waranti tambahan ' . fe(FmRepair::WARRANTY_EXTRA[(int) $it['warranty_extra_days']] ?? '') . '</td><td>' . $money((int) $it['warranty_extra_sen']) . '</td></tr>';
            }
        }
        $h .= '</tbody></table><div class="fm-b-sum"><div><span>Jumlah kecil</span><span>' . $money((int) $s['subtotal_sen']) . '</span></div>'
            . ((int) $s['discount_sen'] > 0 ? '<div><span>Potongan</span><span>-' . $money((int) $s['discount_sen']) . '</span></div>' : '')
            . '<div class="fm-b-big"><span>JUMLAH</span><span>RM ' . $money((int) $s['total_sen']) . '</span></div>';
        foreach ($pays as $p) {
            if ($p['type'] === 'payment') {
                $tendered = (int) ($p['tendered_sen'] ?? $p['amount_sen']);
                $h .= '<div><span>Bayar (' . fe(FmPos::methodLabel((string) $p['method'])) . ')</span><span>' . $money($tendered) . '</span></div>'
                    . '<div><span>Baki</span><span>' . $money($tendered - (int) $p['amount_sen']) . '</span></div>';
            } else {
                $h .= '<div><span>Refund (' . fe(FmPos::methodLabel((string) $p['method'])) . ')</span><span>-' . $money((int) $p['amount_sen']) . '</span></div>';
            }
        }
        return $h . '</div>' . ($s['note'] !== null ? '<p class="fm-b-war"><b>Nota:</b> ' . fe($s['note']) . '</p>' : '')
            . '<p class="fm-b-foot">Terima kasih. Simpan resit ini untuk tuntutan waranti.<br>YOUR SATISFACTION OUR PRIORITY</p>';
    }
}
