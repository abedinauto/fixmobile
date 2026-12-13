<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/inventory-pages.php';
web_start();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) { http_response_code(405); exit; }

function inv_page(array $u, string $title, string $body, string $tab = ''): never {
    $tabs = ['stock' => ['inventory.php', 'Stok']];
    if (fm_can($u, 'inventory.matrix')) $tabs['matrix'] = ['inventory.php?view=matrix', 'Matriks cawangan'];
    $tabs['transfers'] = ['inventory.php?view=transfers', 'Pindah stok'];
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=e($title)?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.19.15-barcode"></head><body>
<?php fm_shell_start($u, 'inventory', 'Inventori / ' . $title); ?><div class="fm-repair fm-inv"><nav class="fm-rtabs" aria-label="Inventori"><?php foreach ($tabs as $k => [$url, $label]): ?><a href="<?=e($url)?>"<?=$k === $tab ? ' class="is-on" aria-current="page"' : ''?>><?=e($label)?></a><?php endforeach; ?></nav><?=$body?></div><?php fm_shell_end(); ?><script src="fm.js?v=2.19.14"></script></body></html><?php
    exit;
}
function q_str(array $src, string $k, int $max = 60): string { return is_string($src[$k] ?? null) ? mb_substr(trim($src[$k]), 0, $max) : ''; }
function q_int(array $src, string $k): int { $v = q_str($src, $k, 12); return preg_match('/^-?\d{1,9}$/', $v) ? (int) $v : 0; }
/** @return array<int,int> */
function q_map(): array {
    $out = [];
    foreach ((is_array($_POST['q'] ?? null) ? $_POST['q'] : []) as $k => $v) {
        if (is_int($k) && is_string($v) && preg_match('/^\d{1,6}$/', $v)) $out[$k] = (int) $v;
    }
    return $out;
}
function inv_item(array $u, FmParts $p, int $id, string $error = '', array $errors = [], array $old = []): never {
    $r = $p->find($u, $id);
    if ($r === null) { http_response_code(404); inv_page($u, 'Tidak dijumpai', '<p class="muted">Item tidak dijumpai.</p>', 'stock'); }
    if ($error !== '' || $errors) http_response_code(422);
    inv_page($u, (string) $r['name'], FmInventoryPages::item($u, $r, $p->movements($id), csrf(), $error, $errors, $old, $p->branchStock($u, (int) $r['item_id'])), 'stock');
}

function inv_barcode(array $u, FmParts $p, int $id): never {
    $r = $p->find($u, $id);
    if ($r === null) { http_response_code(404); inv_page($u, 'Tidak dijumpai', '<p class="muted">Item tidak dijumpai.</p>', 'stock'); }
    $copies = min(100, max(1, q_int($_GET, 'copies') ?: 1));
    $price = q_str($_GET, 'price', 1) === '1';
    $label = FmInventoryPages::barcodeLabel($r, $price);
    if ($label === null) {
        http_response_code(422);
        inv_page($u, 'Cetak barcode', '<p class="error">Kod item tidak muat dengan selamat pada label 50 × 25 mm atau mengandungi aksara tidak disokong. Kod asal tidak diubah.</p><a class="btn ghost" href="inventory.php?id=' . $id . '">Kembali ke item</a>', 'stock');
    }
    header('Cache-Control: no-store');
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Cetak barcode | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.19.15-barcode"></head><body class="fm-barcode-body">
    <div class="fm-barcode-controls"><a class="fm-back" href="inventory.php?id=<?=$id?>">Kembali ke item</a><h2>Cetak barcode</h2>
    <form method="get" action="inventory.php"><input type="hidden" name="id" value="<?=$id?>"><input type="hidden" name="barcode" value="1">
    <label>Salinan<input type="number" name="copies" min="1" max="100" value="<?=$copies?>" required></label>
    <label class="fm-barcode-check"><input type="checkbox" name="price" value="1"<?=$price ? ' checked' : ''?>> Papar harga jual</label><button type="submit">Kemas kini preview</button></form>
    <button type="button" data-fm-print hidden>Cetak</button><p>Label 50 × 25 mm. Skala 100%, margin tiada, matikan header/footer. Tekan Ctrl+P jika perlu.</p></div>
    <div class="fm-barcode-sheet"><?php for ($i=0; $i<$copies; $i++) echo $label; ?></div><script src="fm.js?v=2.19.14"></script></body></html><?php
    exit;
}

function inv_transfer(array $u, FmTransfers $t, int $id, string $error = ''): never {
    $tr = $t->find($u, $id);
    if ($tr === null) { http_response_code(404); inv_page($u, 'Tidak dijumpai', '<p class="muted">Pindahan tidak dijumpai.</p>', 'transfers'); }
    if ($error !== '') http_response_code(422);
    inv_page($u, (string) $tr['transfer_no'], FmInventoryPages::transfer($u, $tr, $t->items($id), csrf(), $error), 'transfers');
}

try {
    $pdo = db();
    $u = current_user($pdo);
    if (!$u) redirect('index.php');
    fm_require($u, 'parts.view');
    $p = new FmParts($pdo);
    $t = new FmTransfers($pdo);
    $svc = new FmRepair($pdo);

    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        $do = q_str($_POST, 'do', 20);
        $id = q_int($_POST, 'id');
        $input = array_map(static fn ($v) => is_string($v) ? $v : '', $_POST);
        $img = $_FILES['image'] ?? null;
        $img = is_array($img) && is_int($img['error'] ?? null) && is_string($img['tmp_name'] ?? null) ? $img : null;
        switch ($do) {
            case 'create':
                $res = $p->create($u, $input, $img);
                if (!$res['ok']) { http_response_code(422); inv_page($u, 'Item baru', FmInventoryPages::newItem(csrf(), FmRepair::isAdmin($u), $svc->branches($u), $input, $res['errors'], $p->suggestions(), $p->nextItemNo()), 'stock'); }
                redirect('inventory.php?id=' . $res['id']);
            case 'update':
                $res = $p->update($u, $id, $input, $img);
                if (!$res['ok']) inv_item($u, $p, $id, '', $res['errors'], $input);
                redirect('inventory.php?id=' . $id);
            case 'stock_in':
            case 'adjust':
                $res = $do === 'stock_in' ? $p->stockIn($u, $id, q_int($_POST, 'qty'), q_str($_POST, 'supplier', 80), q_str($_POST, 'invoice', 40))
                    : $p->adjust($u, $id, q_int($_POST, 'change'), q_str($_POST, 'note', 200));
                if (!$res['ok']) inv_item($u, $p, $id, $res['error'] ?? 'Ralat.');
                redirect(q_str($_POST, 'back', 4) === 'list' ? 'inventory.php' : 'inventory.php?id=' . $id);
            case 'defect':
                $res = $p->defect($u, $id, q_str($_POST, 'act', 10), q_int($_POST, 'qty'), q_str($_POST, 'note', 200));
                if (!$res['ok']) inv_item($u, $p, $id, $res['error'] ?? 'Ralat.');
                redirect(q_str($_POST, 'back', 4) === 'list' ? 'inventory.php' : 'inventory.php?id=' . $id);
            case 'request':
                $res = $t->request($u, q_int($_POST, 'from'), q_int($_POST, 'to'), q_map(), q_str($_POST, 'note', 255));
                if (!$res['ok']) {
                    http_response_code(422);
                    $from = q_int($_POST, 'from');
                    inv_page($u, 'Minta stok', FmInventoryPages::transferNew($u, csrf(), $t->allBranches(), $from, q_int($_POST, 'to'), $from > 0 ? $t->sourceItems($u, $from) : [], $res['error']), 'transfers');
                }
                redirect('inventory.php?transfer=' . $res['id']);
            case 'ship':
            case 'receive':
            case 'close':
                $res = match ($do) {
                    'ship' => $t->ship($u, $id, q_map()),
                    'receive' => $t->receive($u, $id, q_map(), q_str($_POST, 'note', 255)),
                    default => $t->close($u, $id, q_str($_POST, 'to', 12), q_str($_POST, 'note', 255)),
                };
                if (!$res['ok']) inv_transfer($u, $t, $id, $res['error'] ?? 'Ralat.');
                redirect('inventory.php?transfer=' . $id);
        }
        http_response_code(400);
        exit;
    }

    if (isset($_GET['id'])) {
        if (!is_string($_GET['id']) || !ctype_digit($_GET['id'])) { http_response_code(404); exit; }
        if (q_str($_GET, 'barcode', 1) === '1') inv_barcode($u, $p, (int) $_GET['id']);
        inv_item($u, $p, (int) $_GET['id']);
    }
    if (isset($_GET['img'])) {
        // V2.18 gambar item: dari folder runtime (luar public), hanya untuk item dalam skop pengguna.
        if (!is_string($_GET['img']) || !ctype_digit($_GET['img'])) { http_response_code(404); exit; }
        $f = $p->imageFile($u, (int) $_GET['img']);
        if ($f === null) { http_response_code(404); exit; }
        header('Content-Type: ' . $f['mime']);
        header('Content-Length: ' . filesize($f['path']));
        header('Cache-Control: private, max-age=86400');
        header('Content-Disposition: inline');
        readfile($f['path']);
        exit;
    }
    if (isset($_GET['transfer'])) {
        if (!is_string($_GET['transfer']) || !ctype_digit($_GET['transfer'])) { http_response_code(404); exit; }
        inv_transfer($u, $t, (int) $_GET['transfer']);
    }
    $view = q_str($_GET, 'view', 20);
    $f = ['q' => q_str($_GET, 'q'), 'category' => q_str($_GET, 'category', 12), 'branch' => q_int($_GET, 'branch'), 'low' => q_str($_GET, 'low', 1) === '1', 'page' => max(1, q_int($_GET, 'page')), 'per' => q_int($_GET, 'per')];
    if ($view === 'new') {
        fm_require($u, 'parts.manage');
        inv_page($u, 'Item baru', FmInventoryPages::newItem(csrf(), FmRepair::isAdmin($u), $svc->branches($u), [], [], $p->suggestions(), $p->nextItemNo()), 'stock');
    }
    if ($view === 'matrix') {
        $mx = $p->matrix($u, $f);
        inv_page($u, 'Matriks cawangan', FmInventoryPages::matrix($mx, $f) . FmInventoryPages::pager($f + ['view' => 'matrix'], $mx['page']), 'matrix');
    }
    if ($view === 'transfers') {
        $st = q_str($_GET, 'status', 12);
        $st = isset(FmTransfers::STATUSES[$st]) ? $st : null;
        inv_page($u, 'Pindah stok', FmInventoryPages::transfers($u, $t->list($u, $st), $st), 'transfers');
    }
    if ($view === 'transfer_new') {
        fm_require($u, 'transfer.request');
        $from = q_int($_GET, 'from');
        $to = FmRepair::isAdmin($u) ? q_int($_GET, 'to') : (int) ($u['branch_id'] ?? 0);
        $ok = $from > 0 && $to > 0 && $from !== $to;
        inv_page($u, 'Minta stok', FmInventoryPages::transferNew($u, csrf(), $t->allBranches(), $from, $to, $ok ? $t->sourceItems($u, $from) : [], ($from > 0 && $from === $to) ? 'Cawangan pengirim dan penerima mesti berbeza.' : ''), 'transfers');
    }
    $pg = $p->inventoryPage($u, $f);
    $f['page'] = $pg['page'];
    inv_page($u, 'Stok', FmInventoryPages::list($u, $pg['rows'], $p->stats($u), $f, $t->allBranches()) . FmInventoryPages::pager($f, $pg), 'stock');
} catch (FmForbidden $ex) {
    fail_page(403);
} catch (Throwable $ex) {
    error_log('Fix Mobile testing inventory unavailable: ' . $ex::class);
    fail_page(503);
}
