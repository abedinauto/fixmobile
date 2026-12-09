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
    $tabs['counts'] = ['inventory.php?view=counts', 'Kiraan stok'];
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=e($title)?> | Fix Mobile</title><link rel="stylesheet" href="style.css"></head><body>
<?php fm_shell_start($u, 'inventory', 'Inventori / ' . $title); ?><div class="fm-repair fm-inv"><nav class="fm-rtabs" aria-label="Inventori"><?php foreach ($tabs as $k => [$url, $label]): ?><a href="<?=e($url)?>"<?=$k === $tab ? ' class="is-on" aria-current="page"' : ''?>><?=e($label)?></a><?php endforeach; ?></nav><?=$body?></div><?php fm_shell_end(); ?></body></html><?php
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
    inv_page($u, (string) $r['name'], FmInventoryPages::item($u, $r, $p->movements($id), csrf(), $error, $errors, $old), 'stock');
}
function inv_transfer(array $u, FmTransfers $t, int $id, string $error = ''): never {
    $tr = $t->find($u, $id);
    if ($tr === null) { http_response_code(404); inv_page($u, 'Tidak dijumpai', '<p class="muted">Pindahan tidak dijumpai.</p>', 'transfers'); }
    if ($error !== '') http_response_code(422);
    inv_page($u, (string) $tr['transfer_no'], FmInventoryPages::transfer($u, $tr, $t->items($id), csrf(), $error), 'transfers');
}
/** @return array<int,int|null> item => kuantiti dikira (kosong = null) */
function c_map(): array {
    $out = [];
    foreach ((is_array($_POST['c'] ?? null) ? $_POST['c'] : []) as $k => $v) {
        if (!is_int($k) || !is_string($v)) continue;
        $v = trim($v);
        if ($v === '') $out[$k] = null;
        elseif (preg_match('/^\d{1,6}$/', $v)) $out[$k] = (int) $v;
    }
    return $out;
}
function inv_count(array $u, FmStockCounts $sc, int $id, string $q = '', string $error = ''): never {
    $c = $sc->find($u, $id);
    if ($c === null) { http_response_code(404); inv_page($u, 'Tidak dijumpai', '<p class="muted">Kiraan tidak dijumpai.</p>', 'counts'); }
    if ($error !== '') http_response_code(422);
    inv_page($u, (string) $c['count_no'], FmInventoryPages::count($u, $c, $sc->items($id, $q), csrf(), $q, $error), 'counts');
}

try {
    $pdo = db();
    $u = current_user($pdo);
    if (!$u) redirect('index.php');
    fm_require($u, 'parts.view');
    $p = new FmParts($pdo);
    $t = new FmTransfers($pdo);
    $svc = new FmRepair($pdo);
    $sc = new FmStockCounts($pdo);

    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        $do = q_str($_POST, 'do', 20);
        $id = q_int($_POST, 'id');
        $input = array_map(static fn ($v) => is_string($v) ? $v : '', $_POST);
        switch ($do) {
            case 'create':
                $res = $p->create($u, $input);
                if (!$res['ok']) { http_response_code(422); inv_page($u, 'Item baru', FmInventoryPages::newItem(csrf(), FmRepair::isAdmin($u), $svc->branches($u), $input, $res['errors']), 'stock'); }
                redirect('inventory.php?id=' . $res['id']);
            case 'update':
                $res = $p->update($u, $id, $input);
                if (!$res['ok']) inv_item($u, $p, $id, '', $res['errors'], $input);
                redirect('inventory.php?id=' . $id);
            case 'stock_in':
            case 'adjust':
                $res = $do === 'stock_in' ? $p->stockIn($u, $id, q_int($_POST, 'qty'), q_str($_POST, 'supplier', 80), q_str($_POST, 'invoice', 40))
                    : $p->adjust($u, $id, q_int($_POST, 'change'), q_str($_POST, 'note', 200));
                if (!$res['ok']) inv_item($u, $p, $id, $res['error'] ?? 'Ralat.');
                redirect('inventory.php?id=' . $id);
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
            case 'count_start':
                $res = $sc->start($u, q_int($_POST, 'branch'), q_str($_POST, 'category', 12), q_str($_POST, 'note', 255));
                if (!$res['ok']) { http_response_code(422); inv_page($u, 'Kiraan stok', FmInventoryPages::counts($u, $sc->list($u), null, csrf(), $t->allBranches(), $res['error']), 'counts'); }
                redirect('inventory.php?count=' . $res['id']);
            case 'count_save':
                $q = q_str($_POST, 'q');
                $res = $sc->save($u, $id, c_map());
                if ($res['ok'] && q_str($_POST, 'then', 10) === 'submit') $res = $sc->submit($u, $id);
                if (!$res['ok']) inv_count($u, $sc, $id, $q, $res['error'] ?? 'Ralat.');
                redirect('inventory.php?count=' . $id . ($q !== '' ? '&q=' . rawurlencode($q) : ''));
            case 'count_approve':
            case 'count_reopen':
            case 'count_cancel':
                $note = q_str($_POST, 'note', 255);
                $res = match ($do) { 'count_approve' => $sc->approve($u, $id, $note), 'count_reopen' => $sc->reopen($u, $id, $note), default => $sc->cancel($u, $id, $note) };
                if (!$res['ok']) inv_count($u, $sc, $id, '', $res['error'] ?? 'Ralat.');
                redirect('inventory.php?count=' . $id);
        }
        http_response_code(400);
        exit;
    }

    if (isset($_GET['id'])) {
        if (!is_string($_GET['id']) || !ctype_digit($_GET['id'])) { http_response_code(404); exit; }
        inv_item($u, $p, (int) $_GET['id']);
    }
    if (isset($_GET['transfer'])) {
        if (!is_string($_GET['transfer']) || !ctype_digit($_GET['transfer'])) { http_response_code(404); exit; }
        inv_transfer($u, $t, (int) $_GET['transfer']);
    }
    if (isset($_GET['count'])) {
        if (!is_string($_GET['count']) || !ctype_digit($_GET['count'])) { http_response_code(404); exit; }
        inv_count($u, $sc, (int) $_GET['count'], q_str($_GET, 'q'));
    }
    $view = q_str($_GET, 'view', 20);
    $f = ['q' => q_str($_GET, 'q'), 'category' => q_str($_GET, 'category', 12), 'branch' => q_int($_GET, 'branch'), 'low' => q_str($_GET, 'low', 1) === '1'];
    if ($view === 'new') {
        fm_require($u, 'parts.manage');
        inv_page($u, 'Item baru', FmInventoryPages::newItem(csrf(), FmRepair::isAdmin($u), $svc->branches($u)), 'stock');
    }
    if ($view === 'matrix') inv_page($u, 'Matriks cawangan', FmInventoryPages::matrix($p->matrix($u, $f), $f), 'matrix');
    if ($view === 'transfers') {
        $st = q_str($_GET, 'status', 12);
        $st = isset(FmTransfers::STATUSES[$st]) ? $st : null;
        inv_page($u, 'Pindah stok', FmInventoryPages::transfers($u, $t->list($u, $st), $st), 'transfers');
    }
    if ($view === 'counts') {
        $st = q_str($_GET, 'status', 12);
        $st = isset(FmStockCounts::STATUSES[$st]) ? $st : null;
        inv_page($u, 'Kiraan stok', FmInventoryPages::counts($u, $sc->list($u, $st), $st, csrf(), $t->allBranches()), 'counts');
    }
    if ($view === 'transfer_new') {
        fm_require($u, 'transfer.request');
        $from = q_int($_GET, 'from');
        $to = FmRepair::isAdmin($u) ? q_int($_GET, 'to') : (int) ($u['branch_id'] ?? 0);
        $ok = $from > 0 && $to > 0 && $from !== $to;
        inv_page($u, 'Minta stok', FmInventoryPages::transferNew($u, csrf(), $t->allBranches(), $from, $to, $ok ? $t->sourceItems($u, $from) : [], ($from > 0 && $from === $to) ? 'Cawangan pengirim dan penerima mesti berbeza.' : ''), 'transfers');
    }
    inv_page($u, 'Stok', FmInventoryPages::list($u, $p->inventory($u, $f), $p->stats($u), $f, $t->allBranches()), 'stock');
} catch (FmForbidden $ex) {
    fail_page(403);
} catch (Throwable $ex) {
    error_log('Fix Mobile testing inventory unavailable: ' . $ex::class);
    fail_page(503);
}
