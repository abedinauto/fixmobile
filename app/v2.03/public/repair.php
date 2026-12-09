<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/repair-pages.php';
web_start();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) { http_response_code(405); exit; }

function repair_page(array $u, string $title, string $body): never {
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=e($title)?> | Fix Mobile</title><link rel="stylesheet" href="style.css"></head><body>
<?php fm_shell_start($u, 'repair', 'Repair / ' . $title); ?><div class="fm-repair"><p class="fm-tabs"><a href="repair.php">Tiket repair</a><?php if (fm_can($u, 'parts.view')): ?> · <a href="repair.php?view=parts">Stok alat ganti</a><?php endif; ?></p><?=$body?></div><?php fm_shell_end(); ?></body></html><?php
    exit;
}
function repair_show(array $u, FmRepair $svc, int $id, string $error = ''): never {
    $r = $svc->find($u, $id);
    if ($r === null) { http_response_code(404); repair_page($u, 'Tidak dijumpai', '<p class="muted">Tiket tidak dijumpai.</p>'); }
    if ($error !== '') http_response_code(422);
    repair_page($u, (string)$r['ticket_no'], FmRepairPages::show($u, $r, [
        'history' => $svc->history($id), 'parts' => $svc->parts($id), 'payments' => $svc->payments($id),
        'summary' => $svc->summary($id), 'available' => $svc->availableParts($r),
    ], csrf(), $error));
}
function post_str(string $k): string { return is_string($_POST[$k] ?? null) ? $_POST[$k] : ''; }

try {
    $pdo = db();
    $u = current_user($pdo);
    if (!$u) redirect('index.php');
    $svc = new FmRepair($pdo);
    $parts = new FmParts($pdo);
    fm_require($u, 'repair.view');

    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        $do = post_str('do');
        $id = ctype_digit(post_str('id')) ? (int)post_str('id') : 0;
        $input = array_map(static fn($v) => is_string($v) ? $v : '', $_POST);
        if ($do === 'create') {
            $res = $svc->create($u, $input);
            if (!$res['ok']) { http_response_code(422); repair_page($u, 'Tiket baru', FmRepairPages::form(csrf(), $svc->branches($u), FmRepair::isAdmin($u), $input, $res['errors'])); }
            redirect('repair.php?id=' . $res['id']);
        }
        if ($do === 'parts_create' || $do === 'parts_adjust') {
            $res = $do === 'parts_create' ? $parts->create($u, $input) : $parts->adjust($u, $id, preg_match('/^-?\d{1,6}$/', trim(post_str('change'))) ? (int)post_str('change') : 0, post_str('note'));
            if (!$res['ok']) {
                http_response_code(422);
                repair_page($u, 'Stok alat ganti', FmRepairPages::parts($u, $parts->list($u), '', csrf(), $svc->branches($u), $do === 'parts_create' ? $input : [], $res['errors'] ?? [], $res['error'] ?? ''));
            }
            redirect('repair.php?view=parts');
        }
        $res = match ($do) {
            'status' => $svc->changeStatus($u, $id, post_str('status'), post_str('note')),
            'labour' => $svc->setLabour($u, $id, post_str('labour')),
            'part_add' => $svc->addPart($u, $id, (int)post_str('part_id'), (int)post_str('qty')),
            'part_remove' => $svc->removePart($u, $id, (int)post_str('rp')),
            'payment' => $svc->addPayment($u, $id, post_str('type'), post_str('method'), post_str('amount'), post_str('reference'), post_str('note')),
            default => null,
        };
        if ($res === null) { http_response_code(400); exit; }
        if (!$res['ok']) repair_show($u, $svc, $id, $res['error'] ?? 'Ralat.');
        redirect('repair.php?id=' . $id);
    }

    $view = is_string($_GET['view'] ?? null) ? $_GET['view'] : '';
    if (isset($_GET['id'])) {
        if (!is_string($_GET['id']) || !ctype_digit($_GET['id'])) { http_response_code(404); exit; }
        repair_show($u, $svc, (int)$_GET['id']);
    }
    if ($view === 'new') {
        fm_require($u, 'repair.create');
        repair_page($u, 'Tiket baru', FmRepairPages::form(csrf(), $svc->branches($u), FmRepair::isAdmin($u)));
    }
    if ($view === 'parts') {
        $q = is_string($_GET['q'] ?? null) ? mb_substr($_GET['q'], 0, 60) : '';
        repair_page($u, 'Stok alat ganti', FmRepairPages::parts($u, $parts->list($u, $q), $q, csrf(), $svc->branches($u)));
    }
    $status = is_string($_GET['status'] ?? null) && $_GET['status'] !== '' ? $_GET['status'] : null;
    $q = is_string($_GET['q'] ?? null) ? mb_substr($_GET['q'], 0, 60) : '';
    repair_page($u, 'Tiket repair', FmRepairPages::list($svc->list($u, $status, $q), $status, $q));
} catch (FmForbidden $ex) {
    fail_page(403);
} catch (Throwable $ex) {
    error_log('Fix Mobile testing repair unavailable: ' . $ex::class);
    fail_page(503);
}
