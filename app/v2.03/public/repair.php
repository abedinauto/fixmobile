<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/repair-pages.php';
web_start();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) { http_response_code(405); exit; }

function repair_page(array $u, string $title, string $body, string $tab = ''): never {
    $tabs = ['board' => ['repair.php', 'Tiket aktif'], 'mine' => ['repair.php?view=mine', 'Tiket saya'], 'all' => ['repair.php?view=all', 'Semua tiket']];
    $tabs['warranty'] = ['repair.php?view=warranty', 'Waranti'];
    $tabs['packages'] = ['repair.php?view=packages', 'Pakej servis'];
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><title><?=e($title)?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.362-menu-hitam-kuning"></head><body>
<?php fm_shell_start($u, $tab === 'warranty' ? 'warranty' : ($tab === 'paid' ? 'repair_paid' : ($tab === 'special' ? 'repair_special' : ($tab === 'partlog' ? 'repair_partlog' : 'repair'))), ($tab === 'warranty' ? 'Waranti / ' : 'Repair / ') . $title); ?><div class="fm-repair"><?php if ($tab !== 'partlog' && $tab !== 'special'): ?><nav class="fm-rtabs" aria-label="Repair"><?php foreach ($tabs as $k => [$url, $label]): ?><a href="<?=e($url)?>"<?=$k === $tab ? ' class="is-on" aria-current="page"' : ''?>><?=e($label)?></a><?php endforeach; ?></nav><?php endif; ?><?=$body?></div><?php fm_shell_end(); ?><script src="fm.js?v=2.318-hr-tambah"></script></body></html><?php
    exit;
}
function repair_show(array $u, FmRepair $svc, int $id, string $error = '', ?string $passcode = null, bool $focusPayment = false): never {
    $r = $svc->findForView($u, $id);
    if ($r === null) { http_response_code(404); repair_page($u, 'Tidak dijumpai', '<p class="muted">Tiket tidak dijumpai.</p>'); }
    $uv = FmRepair::rowUser($u, $r); // Management di tiket cawangan lain: baca sahaja
    if ($error !== '') http_response_code(422);
    if ($passcode !== null) header('Cache-Control: no-store');
    $ticketParts = $svc->parts($id);
    if ($focusPayment) {
        fm_require($u, 'payment.create');
        if (!$ticketParts || in_array($r['status'], FmRepair::FINAL, true)) {
            http_response_code(409);
            repair_page($u, 'Payment tidak tersedia', '<p class="error">Tambah alat ganti dahulu. Payment pantas hanya untuk tiket aktif.</p><a class="fm-back" href="repair.php?id=' . $id . '#fm-repair-parts">&larr; Alat ganti</a>');
        }
    }
    repair_page($u, (string)$r['ticket_no'], FmRepairPages::show($uv, $r, [
        'history' => $svc->history($id), 'parts' => $ticketParts, 'payments' => $svc->payments($id), 'focus_payment' => $focusPayment,
        'summary' => $svc->summary($id), 'available' => $svc->availableParts($r), 'techs' => $svc->technicians($u),
        'views' => $svc->passcodeViews($id), 'passcode' => $passcode,
        'assignments' => $svc->assignments($id), 'claims' => $svc->claims($id), 'open_claim' => $svc->openClaim($id),
    ], csrf(), $error));
}
function repair_pay(array $u, FmRepair $svc, int $id, string $error = ''): never {
    $r = $svc->find($u, $id);
    if ($r === null) { http_response_code(404); repair_page($u, 'Tidak dijumpai', '<p class="muted">Tiket tidak dijumpai.</p>'); }
    if ($error !== '') http_response_code(422);
    repair_page($u, 'Bayaran ' . (string)$r['ticket_no'], FmRepairPages::payPage($u, $r, [
        'parts' => $svc->parts($id), 'payments' => $svc->payments($id), 'summary' => $svc->summary($id),
    ], csrf(), $error));
}
function repair_picker(array $u, FmRepair $svc, int $id, string $layout, string $q, int $pg, string $error = ''): never {
    fm_require($u, 'repair.parts');
    $r = $svc->find($u, $id);
    if ($r === null) { http_response_code(404); repair_page($u, 'Tidak dijumpai', '<p class="muted">Tiket tidak dijumpai.</p>'); }
    if (in_array($r['status'], FmRepair::FINAL, true)) { http_response_code(409); repair_page($u, 'Tiket ditutup', '<p class="error">Tiket sudah ditutup.</p>'); }
    if ($error !== '') http_response_code(422);
    $lines = $svc->parts($id);
    $added = '';
    if (ctype_digit(get_str('add', 9)) && (int) get_str('add', 9) > 0 && $error === '') {
        foreach ($lines as $ln) if ((int) $ln['part_id'] === (int) get_str('add', 9)) { $added = 'Ditambah ke tiket: ' . $ln['name'] . ' (' . (int) $ln['qty'] . ' unit)'; break; }
    }
    repair_page($u, 'Pilih alat ganti', FmRepairPages::partPicker($u, $r, $lines, $svc->pickerCatalog($u, $id, $q, $pg), csrf(), $layout, $q, $pg, $error, $added !== '' ? $added : ((ctype_digit(get_str('req', 9)) && (int) get_str('req', 9) > 0) ? 'Permintaan stok dihantar ke Stor Utama. Semak di Pindah stok.' : '')), 'board');
}
function repair_status_return(int $id, string $back, string $g, string $search): string {
    if ($back === 'detail') return 'repair.php?id=' . $id;
    $params = $back === 'all' ? ['view'=>'all','g'=>$g,'q'=>$search] : ['view'=>$back === 'mine' ? 'mine' : 'board','g'=>$g];
    return 'repair.php?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}
function repair_status(array $u, FmRepair $svc, int $id, string $back = 'board', string $g = '', string $error = '', array $old = [], string $search = ''): never {
    fm_require($u, 'repair.update');
    $r = $svc->find($u, $id);
    if ($r === null) { http_response_code(404); repair_page($u, 'Tidak dijumpai', '<p class="muted">Tiket tidak dijumpai.</p>'); }
    if ($error !== '') http_response_code(422);
    $url = repair_status_return($id, $back, $g, $search);
    repair_page($u, 'Update status', '<p><a class="fm-back" href="' . fe($url) . '">&larr; Kembali</a></p><section class="panel fm-card fm-smart-page"><h2>Update status</h2>' . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '') . FmRepairPages::smartStatus($u, $r, csrf(), $back, $g, $old, $search) . '</section>', in_array($back, ['mine','all'], true) ? $back : 'board');
}
function repair_form(array $u, FmRepair $svc, string $phone, array $old = [], array $errors = []): never {
    fm_require($u, 'repair.create');
    $lookup = $phone !== '' ? $svc->customerByPhone($u, $phone) : null;
    repair_page($u, 'Invois', FmRepairPages::form(csrf(), FmRepair::isAdmin($u), [
        'branches' => $svc->branches($u), 'packages' => $svc->packages(), 'techs' => $svc->technicians($u),
        'lookup' => $lookup, 'phone' => $phone, 'can_passcode' => FmSecret::key() !== null,
    ], $old, $errors), 'board');
}
function repair_print(FmRepair $svc, array $r, string $kind): never {
    $id = (int) $r['id'];
    $d = ['summary' => $svc->summary($id), 'parts' => $svc->parts($id), 'payments' => $svc->payments($id)];
    $label = FmRepairPages::PRINTS[$kind];
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><title><?=e($label . ' ' . $r['ticket_no'])?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.362-menu-hitam-kuning"></head><body class="fm-pr-body fm-pr-<?=e($kind)?>">
<p class="fm-rec-bar"><a class="fm-back" href="repair.php?id=<?=$id?>">&larr; Kembali ke tiket</a><button type="button" class="fm-print-btn" data-fm-print hidden>Cetak</button><span class="muted small"><?=$kind === 'sticker' ? 'Label 50 x 25 mm.' : 'Kertas resit 80 mm.'?> Tekan Ctrl+P untuk cetak.</span></p>
<main class="fm-pr"><?=FmRepairPages::printDoc($kind, $r, $d)?><?=$kind === 'sticker' ? '' : (new FmPoints(db()))->receiptHtml('repair', (int) $r['id'], (string) ($_SERVER['HTTP_HOST'] ?? ''))?></main><script src="fm.js?v=2.318-hr-tambah"></script></body></html><?php
    exit;
}
function post_str(string $k): string { return is_string($_POST[$k] ?? null) ? $_POST[$k] : ''; }
/** Voucher RM10 (kotak tanda): guna dahulu; pulangkan ralat jika gagal, atau null untuk teruskan bayaran. */
function repair_voucher(FmRepair $svc, array $u, int $id, bool $eligible = true): ?array {
    if (!$eligible || ($_POST['voucher'] ?? '') !== '1') return null;
    $v = $svc->applyVoucher($u, $id);
    return $v['ok'] ? null : $v;
}
function get_str(string $k, int $max = 60): string { return is_string($_GET[$k] ?? null) ? mb_substr($_GET[$k], 0, $max) : ''; }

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
        $input['damage'] = is_array($_POST['damage'] ?? null) ? array_values(array_filter($_POST['damage'], 'is_string')) : [];
        if ($do === 'create') {
            $res = $svc->create($u, $input);
            if (!$res['ok']) { http_response_code(422); unset($input['passcode']); repair_form($u, $svc, post_str('customer_phone'), $input, $res['errors']); }
            redirect('repair.php');
        }
        if ($do === 'claim') {
            $res = $svc->claimWarranty($u, $id, post_str('defect'), ctype_digit(post_str('tech')) ? (int)post_str('tech') : null);
            if (!$res['ok']) repair_show($u, $svc, $id, $res['error']);
            redirect('repair.php?id=' . $res['id']);
        }
        if ($do === 'passcode') {
            $res = $svc->revealPasscode($u, $id);
            repair_show($u, $svc, $id, $res['ok'] ? '' : $res['error'], $res['ok'] ? $res['passcode'] : null);
        }
        if ($do === 'package_save') {
            $au = FmAudit::begin($pdo, $u, 'stok', 'pakej_servis', 'Pakej #' . $id, [['fm_v2_service_packages', 'id', $id]]);
            $res = (new FmPackages($pdo))->save($u, $id, $input);
            if (!empty($res['ok'])) $au->done('Simpan pakej servis');
            if (!$res['ok']) { http_response_code(422); repair_page($u, 'Pakej servis', FmRepairPages::packages($u, $svc->packages(true), csrf(), $res['error']), 'packages'); }
            redirect('repair.php?view=packages');
        }
        if ($do === 'parts_create' || $do === 'parts_adjust') {
            $au = FmAudit::begin($pdo, $u, 'stok', $do === 'parts_create' ? 'tambah_stok_part' : 'laras_stok_part', 'Part #' . $id, [['fm_v2_parts', 'id', $id]], post_str('note'));
            $res = $do === 'parts_create' ? $parts->create($u, $input) : $parts->adjust($u, $id, preg_match('/^-?\d{1,6}$/', trim(post_str('change'))) ? (int)post_str('change') : 0, post_str('note'));
            if (!empty($res['ok'])) $au->done($do === 'parts_adjust' ? 'Laras stok part: ' . post_str('change') . ' (' . post_str('note') . ')' : 'Tambah part baharu');
            if (!$res['ok']) {
                http_response_code(422);
                repair_page($u, 'Stok alat ganti', FmRepairPages::parts($u, $parts->list($u), '', csrf(), $svc->branches($u), $do === 'parts_create' ? $input : [], $res['errors'] ?? [], $res['error'] ?? ''), 'parts');
            }
            redirect('repair.php?view=parts');
        }
        if ($do === 'smart_status') {
            fm_require($u, 'repair.update');
            $back = in_array(post_str('back'), ['board','mine','detail','all'], true) ? post_str('back') : 'board';
            $g = mb_substr(post_str('g'), 0, 20);
            $search = mb_substr(post_str('return_q'), 0, 60);
            $to = post_str('status');
            $tags = is_array($_POST['report'] ?? null) ? array_values(array_filter($_POST['report'], 'is_string')) : [];
            $note = post_str('note');
            $old = ['status'=>$to,'report'=>$tags,'note'=>$note];
            $r = $svc->find($u, $id);
            if ($r === null) fail_page(404);
            $report = FmRepair::smartReport($to, $tags, $note);
            if (!in_array($to, FmRepairPages::statusChoices($u, $r), true)) repair_status($u, $svc, $id, $back, $g, 'Pertukaran status tidak dibenarkan.', $old, $search);
            if (!$report['ok']) repair_status($u, $svc, $id, $back, $g, $report['error'], $old, $search);
            $res = $svc->changeStatus($u, $id, $to, $report['note'], post_str('expected'));
            if (!$res['ok']) repair_status($u, $svc, $id, $back, $g, $res['error'], $old, $search);
            redirect(repair_status_return($id, $back, $g, $search));
        }
        if ($do === 'bank_receipt') {
            $res = $svc->setBankReceipt($u, $id, is_array($_FILES['receipt'] ?? null) ? $_FILES['receipt'] : null);
            $q = ['view' => in_array(post_str('back_view'), ['paid', 'special'], true) ? post_str('back_view') : 'paid', 'd' => FmRepair::payDay(post_str('back_d'))];
            foreach (['q' => 60, 'branch' => 6, 'method' => 10, 'cat' => 30, 'pg' => 6] as $k => $max) {
                $v = mb_substr(post_str('back_' . $k), 0, $max);
                if ($v !== '') $q[$k] = $v;
            }
            $back = 'repair.php?' . http_build_query($q);
            if (!$res['ok']) { http_response_code(422); repair_page($u, 'Bukti bayaran', '<p class="error" role="alert">' . e($res['error'] ?? 'Ralat.') . '</p><p><a class="btn ghost" href="' . e($back) . '">&larr; Kembali ke Invois dibayar</a></p>', 'paid'); }
            redirect($back);
        }
        if ($do === 'owner_edit') {
            $au = FmAudit::begin($pdo, $u, 'invois', 'edit_invois', 'Tiket #' . $id, [['fm_v2_repairs','id',$id],['fm_v2_repair_parts','repair_id',$id],['fm_v2_repair_payments','repair_id',$id]]);
            $res = $svc->ownerEdit($u, $id, post_str('section'), array_merge($input, ['damage' => is_array($_POST['damage'] ?? null) ? $_POST['damage'] : null, 'unit' => is_array($_POST['unit'] ?? null) ? $_POST['unit'] : [], 'amount' => is_array($_POST['amount'] ?? null) ? $_POST['amount'] : [], 'method' => is_array($_POST['method'] ?? null) ? $_POST['method'] : [], 'pdate' => is_array($_POST['pdate'] ?? null) ? $_POST['pdate'] : []]));
            if ($res['ok']) $au->done('Edit invois bahagian ' . post_str('section') . ': ' . post_str('reason'));
            $bv = post_str('back_view');
            $back = in_array($bv, ['board', 'mine', 'all'], true)
                ? 'repair.php?' . http_build_query(['view' => $bv, 'saved' => $res['ok'] ? $id : 0])
                : 'repair.php?' . http_build_query(['view' => in_array($bv, ['paid', 'special'], true) ? $bv : 'paid', 'd' => FmRepair::payDay($res['ok'] && ($res['paid_day'] ?? '') !== '' ? (string) $res['paid_day'] : post_str('back_d'))]) . '&saved=' . ($res['ok'] ? $id : 0);
            if (!$res['ok']) { http_response_code(422); repair_page($u, 'Edit invois', '<p class="error" role="alert">' . e($res['error'] ?? 'Ralat.') . '</div><p><a class="btn ghost" href="' . e($back) . '">Kembali ke senarai</a></p>', 'paid'); }
            redirect($back);
        }
        $auditDo = ['labour' => 'ubah_upah', 'warranty' => 'ubah_waranti', 'part_remove' => 'buang_part', 'part_refund' => 'refund_part', 'part_line' => 'ubah_baris_part', 'part_price' => 'ubah_harga_part', 'payment' => 'bayaran'];
        $au = isset($auditDo[$do]) && ($do !== 'payment' || post_str('type') !== 'payment') ? FmAudit::begin($pdo, $u, 'invois', $auditDo[$do], 'Tiket #' . $id, [['fm_v2_repairs','id',$id],['fm_v2_repair_parts','repair_id',$id],['fm_v2_repair_payments','repair_id',$id]], post_str('note') !== '' ? post_str('note') : post_str('reference')) : null;
        $res = match ($do) {
            'status' => $svc->changeStatus($u, $id, post_str('status'), post_str('note')),
            'labour' => $svc->setLabour($u, $id, post_str('labour')),
            'notes' => $svc->setTechNotes($u, $id, post_str('tech_notes')),
            'assign' => $svc->assign($u, $id, ctype_digit(post_str('assigned_to')) ? (int)post_str('assigned_to') : null, post_str('reason'), post_str('cap_override') === '1'),
            'warranty' => $svc->setWarranty($u, $id, post_str('warranty_days'), post_str('extra_days'), post_str('extra_price')),
            'settle' => repair_voucher($svc, $u, $id) ?? $svc->settle($u, $id, post_str('method'), post_str('reference')),
            'part_add' => $svc->addPart($u, $id, (int)post_str('part_id'), (int)post_str('qty')),
            'part_remove' => $svc->removePart($u, $id, (int)post_str('rp')),
            'part_refund' => $svc->refundPart($u, $id, (int)post_str('rp'), post_str('method'), post_str('note'), post_str('replace') === '1'),
            'part_line' => $svc->setPartLine($u, $id, (int)post_str('rp'), isset($_POST['warranty']) ? post_str('warranty') : null, isset($_POST['unit_price']) ? post_str('unit_price') : null, isset($_POST['qty']) ? post_str('qty') : null),
            'part_price' => $svc->setPartPrice($u, $id, (int)post_str('rp'), post_str('unit_price')),
            'stock_req' => $svc->requestStock($u, $id, (int)post_str('part_id'), (int)post_str('qty'), post_str('note')),
            'payment' => repair_voucher($svc, $u, $id, post_str('type') === 'payment') ?? ((post_str('voucher') === '1' && post_str('type') === 'payment' && FmRepair::parseMoney(post_str('amount')) === 0) ? ['ok' => true] : $svc->addPayment($u, $id, post_str('type'), post_str('method'), post_str('amount'), post_str('reference'), post_str('note'))),
            default => null,
        };
        if ($res === null) { http_response_code(400); exit; }
        if ($au !== null && !empty($res['ok'])) $au->done(match ($do) {
            'labour' => 'Upah servis RM ' . post_str('labour'),
            'warranty' => 'Waranti ' . post_str('warranty_days') . ' hari + tambahan ' . post_str('extra_days') . ' hari (RM ' . post_str('extra_price') . ')',
            'part_remove' => 'Buang part daripada tiket',
            'part_refund' => 'Refund part (' . post_str('method') . '): ' . post_str('note'),
            'part_line' => 'Ubah baris part' . (isset($_POST['unit_price']) ? ' harga RM ' . post_str('unit_price') : '') . (isset($_POST['qty']) ? ' qty ' . post_str('qty') : '') . (isset($_POST['warranty']) ? ' waranti ' . post_str('warranty') : ''),
            'part_price' => 'Harga part RM ' . post_str('unit_price'),
            default => post_str('type') . ' RM ' . post_str('amount') . ' (' . post_str('method') . ') ' . post_str('note'),
        });
        if (in_array($do, ['part_add','part_remove','part_price','part_line','stock_req'], true) && post_str('back') === 'picker') {
            $layout = post_str('layout') === 'list' ? 'list' : 'grid';
            $q = mb_substr(post_str('q'), 0, 60);
            $pg = max(1, min(FmRepair::PICKER_MAX_PAGE, (int) post_str('pg')));
            if (!$res['ok']) repair_picker($u, $svc, $id, $layout, $q, $pg, $res['error'] ?? 'Ralat.');
            redirect(FmRepairPages::pickerUrl($id, $layout, $q, $pg) . ($do === 'stock_req' ? '&req=' . (int) ($res['id'] ?? 0) : '') . ($do === 'part_add' ? '&add=' . (int) post_str('part_id') : ''));
        }
        if ($do === 'part_refund' && post_str('back') === 'paid') {
            $q = ['view' => in_array(post_str('back_view'), ['paid', 'special'], true) ? post_str('back_view') : 'paid', 'd' => FmRepair::payDay(post_str('back_d'))];
            foreach (['q' => 60, 'branch' => 6, 'method' => 10, 'cat' => 30, 'pg' => 6] as $k => $max) {
                $v = mb_substr(post_str('back_' . $k), 0, $max);
                if ($v !== '') $q[$k] = $v;
            }
            $back = 'repair.php?' . http_build_query($q);
            if (!$res['ok']) { http_response_code(422); repair_page($u, 'Refund alat ganti', '<p class="error" role="alert">' . e($res['error'] ?? 'Ralat.') . '</p><p><a class="btn ghost" href="' . e($back) . '">&larr; Kembali ke Invois dibayar</a></p>', 'paid'); }
            redirect($back);
        }
        if (post_str('back') === 'pay') {
            if (!$res['ok']) repair_pay($u, $svc, $id, $res['error'] ?? 'Ralat.');
            redirect('repair.php?id=' . $id . '&pay=1');
        }
        if (!$res['ok']) repair_show($u, $svc, $id, $res['error'] ?? 'Ralat.');
        $back = post_str('back');
        redirect($back === 'board' ? 'repair.php' : ($back === 'mine' ? 'repair.php?view=mine' : 'repair.php?id=' . $id));
    }

    if (isset($_GET['receipt'])) {
        // Bukti bayaran: dari folder runtime (luar public), ikut skop cawangan pengguna.
        $f = is_string($_GET['receipt']) && ctype_digit($_GET['receipt']) ? $svc->bankReceiptFile($u, (int) $_GET['receipt']) : null;
        if ($f === null) { http_response_code(404); exit; }
        header('Content-Type: ' . $f['mime']);
        header('Content-Length: ' . filesize($f['path']));
        header('Cache-Control: private, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline');
        readfile($f['path']);
        exit;
    }

    $view = get_str('view', 20);
    if (isset($_GET['id'])) {
        if (!is_string($_GET['id']) || !ctype_digit($_GET['id'])) { http_response_code(404); exit; }
        if (isset($_GET['print'])) {
            $kind = get_str('print', 10);
            $r = isset(FmRepairPages::PRINTS[$kind]) ? $svc->findForView($u, (int)$_GET['id']) : null;
            if ($r === null) { http_response_code(404); exit; }
            repair_print($svc, $r, $kind);
        }
        if (get_str('focus', 12) === 'status') repair_status($u, $svc, (int) $_GET['id'], get_str('back', 10), get_str('g', 20), '', [], get_str('q'));
        if (get_str('focus', 12) === 'parts') repair_picker($u, $svc, (int) $_GET['id'], get_str('layout', 10), get_str('q'), max(1, min(FmRepair::PICKER_MAX_PAGE, (int) get_str('pg', 4))));
        if (get_str('pay', 2) === '1') repair_pay($u, $svc, (int)$_GET['id']);
        repair_show($u, $svc, (int)$_GET['id'], '', null, get_str('focus', 12) === 'payment');
    }
    if ($view === 'new') repair_form($u, $svc, get_str('phone', 20));
    if ($view === 'parts') {
        $q = get_str('q');
        repair_page($u, 'Stok alat ganti', FmRepairPages::parts($u, $parts->list($u, $q), $q, csrf(), $svc->branches($u)), 'parts');
    }
    if ($view === 'warranty') {
        $q = get_str('q');
        $claims = get_str('claims', 1) === '1';
        repair_page($u, $claims ? 'Tuntutan waranti' : 'Waranti aktif', FmRepairPages::warrantyList($svc->warrantyList($u, $q, $claims), $q, $claims), 'warranty');
    }
    $vb = FmRepair::canViewAll($u) ? $svc->viewBranches($u) : $svc->branches($u);
    if ($view === 'paid') {
        $pf = ['q' => get_str('q'), 'd' => FmRepair::payDay(get_str('d', 10)), 'branch' => (int) get_str('branch', 6), 'method' => get_str('method', 10), 'page' => max(1, (int) get_str('pg', 6)), 'saved' => (int) get_str('saved', 9)];
        $pf['from'] = $pf['to'] = $pf['q'] !== '' ? '' : $pf['d']; // carian = semua tarikh
        $pf['owner_date'] = FmRepair::canViewAll($u);
        $pd = $svc->paidInvoices($u, $pf); $rid = array_map(static fn ($x) => (int) $x['id'], $pd['rows']); $pd['edit'] = $svc->editBundles($u, $rid); $pd['pparts'] = $svc->partsByRepair($u, $rid);
        repair_page($u, 'Invois dibayar', FmRepairPages::paidList($pd, $pf, $vb, csrf()), 'paid');
    }
    if ($view === 'special') {
        if (!FmRepair::canViewAll($u)) { http_response_code(403); repair_page($u, 'Tiada akses', '<p class="fm-empty">Halaman ini untuk owner dan Management sahaja.</p>', 'repair'); }
        $pf = ['special' => true, 'cat' => get_str('cat', 30), 'q' => get_str('q'), 'd' => FmRepair::payDay(get_str('d', 10)), 'branch' => (int) get_str('branch', 6), 'page' => max(1, (int) get_str('pg', 6)), 'saved' => (int) get_str('saved', 9)];
        $pf['from'] = $pf['to'] = $pf['q'] !== '' ? '' : $pf['d']; // carian = semua tarikh
        $pf['owner_date'] = FmRepair::canViewAll($u);
        $pd = $svc->paidInvoices($u, $pf); $rid = array_map(static fn ($x) => (int) $x['id'], $pd['rows']); $pd['edit'] = $svc->editBundles($u, $rid); $pd['pparts'] = $svc->partsByRepair($u, $rid);
        repair_page($u, 'Invois special case', FmRepairPages::paidList($pd, $pf, $vb, csrf()), 'special');
    }
    if ($view === 'partlog') {
        $pf = ['date' => get_str('d', 10), 'q' => get_str('q'), 'branch' => (int) get_str('branch', 6), 'page' => max(1, (int) get_str('pg', 6))];
        repair_page($u, 'Senarai tukar part', FmRepairPages::partLog($svc->partChanges($u, $pf), $pf, $svc->viewBranches($u)), 'partlog');
    }
    if ($view === 'packages') repair_page($u, 'Pakej servis', FmRepairPages::packages($u, $svc->packages(fm_can($u, 'packages.manage')), csrf()), 'packages');
    if ($view === 'all') {
        // V2.138 Semua tiket = papan yang sama seperti Tiket aktif (semua status).
        repair_page($u, 'Semua tiket', (get_str('saved') !== '' ? '<p class="ok" role="status">Ubahan tiket disimpan dan direkod.</p>' : '') . FmRepairPages::board($u, $svc->board($u, false, get_str('q'), (int) get_str('branch', 6), true), false, csrf(), get_str('g', 20), get_str('d', 10), max(1, (int) get_str('pg', 6)), get_str('q'), (int) get_str('branch', 6), $vb, static fn (array $ids): array => $svc->editBundles($u, $ids), true), 'all');
    }
    $mine = $view === 'mine';
    repair_page($u, $mine ? 'Tiket saya' : 'Tiket aktif', (get_str('saved') !== '' ? '<p class="ok" role="status">Ubahan tiket disimpan dan direkod.</p>' : '') . FmRepairPages::board($u, $svc->board($u, $mine, get_str('q'), (int) get_str('branch', 6)), $mine, csrf(), get_str('g', 20), get_str('d', 10), max(1, (int) get_str('pg', 6)), get_str('q'), (int) get_str('branch', 6), $vb, static fn (array $ids): array => $svc->editBundles($u, $ids)), $mine ? 'mine' : 'board');
} catch (FmForbidden $ex) {
    fail_page(403);
} catch (Throwable $ex) {
    error_log('Fix Mobile testing repair unavailable: ' . $ex::class);
    fail_page(503);
}
