<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/inventory-pages.php';
web_start();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) { http_response_code(405); exit; }

function inv_page(array $u, string $title, string $body, string $tab = ''): never {
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><title><?=e($title)?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.362-menu-hitam-kuning"></head><body>
<?php fm_shell_start($u, 'inventory', 'Inventori / ' . $title, $tab); ?><div class="fm-repair fm-inv"><?=$body?></div><?php fm_shell_end(); ?><script src="fm.js?v=2.318-hr-tambah"></script></body></html><?php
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
/** V2.181 Cash Deposit paparan owner (jadual semua cawangan + pop-up tambah). */
function cd_owner_page(array $u, PDO $pdo, array $old = [], array $errors = [], string $notice = '', string $problem = '', bool $openAdd = false): never {
    date_default_timezone_set('Asia/Kuala_Lumpur');
    $cd = new FmCashDeposits($pdo);
    $bsel = q_int($_GET, 'branch');
    $month = q_str($_GET, 'month', 7);
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) $month = '';
    inv_page($u, 'Cash Deposit', FmInventoryPages::cashDepositOwner(csrf(), $cd->branches(), $cd->ownerPage($u, $bsel, $month, max(1, q_int($_GET, 'page'))), $bsel, $month, $old, $errors, $notice, $problem, $openAdd), 'cash_deposit');
}
function inv_item(array $u, FmParts $p, int $id, string $error = '', array $errors = [], array $old = []): never {
    $r = $p->find($u, $id);
    if ($r === null) { http_response_code(404); inv_page($u, 'Tidak dijumpai', '<p class="muted">Item tidak dijumpai.</p>', 'stock'); }
    if ($error !== '' || $errors) http_response_code(422);
    inv_page($u, (string) $r['name'], FmInventoryPages::item($u, $r, $p->movements($id), csrf(), $error, $errors, $old, $p->branchStock($u, (int) $r['item_id'])), 'stock');
}

function inv_voucher(array $u, FmExpenses $x, int $id): never {
    $r = $x->voucher($u, $id);
    if ($r === null) { http_response_code(404); inv_page($u, 'Tidak dijumpai', '<p class="muted">Rekod tidak dijumpai.</p>', 'expenses'); }
    $sen = (int) $r['amount_sen'];
    $row = static fn (string $k, string $v): string => '<div class="fm-pv-row"><dt>' . e($k) . '</dt><dd>' . ($v !== '' ? e($v) : '-') . '</dd></div>';
    header('Cache-Control: no-store');
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><title>Payment Voucher PV-<?=str_pad((string) $id, 5, '0', STR_PAD_LEFT)?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.362-menu-hitam-kuning"></head><body class="fm-rec-body">
    <div class="fm-rec-bar"><a href="inventory.php?view=expense_new">&larr; Senarai rekod</a><button type="button" data-fm-print hidden>Cetak</button></div>
    <article class="fm-rec fm-pv"><header class="fm-pv-head"><img src="dashboard.php?logo=1" alt="Fix Mobile" width="106" height="102"><dl class="fm-pv-meta"><div><dt>PV No</dt><dd>PV-<?=e(str_pad((string) $id, 5, '0', STR_PAD_LEFT))?></dd></div><div><dt>Date</dt><dd><?=e(date('d/m/Y', strtotime((string) $r['exp_date'])))?></dd></div><div><dt>Branch</dt><dd><?=e((string) $r['branch_name'])?></dd></div></dl></header>
    <h2>PAYMENT VOUCHER</h2><dl class="fm-pv-body"><?=$row('Account No', '')?><?=$row('Account', (string) $r['pay_mode'])?><?=$row('Pay to', (string) $r['supplier'])?><?=$row('Pay for', trim((string) $r['ref_no'] . ' ' . (string) $r['category']))?><?=$row('Cheque No', '')?><?=$row('Amount', 'RM ' . number_format($sen / 100, 2))?><?=$row('The sum of Ringgit Malaysia', FmExpenses::words($sen))?><?=$row('Notes', (string) $r['note'])?></dl>
    <div class="fm-pv-sign"><div><span class="fm-pv-line"></span><b>Received by:</b><p>Name:</p><p>Date:</p></div><div><span class="fm-pv-line"></span><b>Approved by:</b><p>Name:</p><p>Date:</p></div></div></article><script src="fm.js?v=2.318-hr-tambah"></script></body></html><?php
    exit;
}

function inv_sticker(array $u, FmParts $p, int $id): never {
    $r = $p->find($u, $id);
    if ($r === null) { http_response_code(404); inv_page($u, 'Tidak dijumpai', '<p class="muted">Item tidak dijumpai.</p>', 'stock'); }
    $copies = min(100, max(1, q_int($_GET, 'copies') ?: 1));
    $label = FmInventoryPages::stickerLabel($r);
    header('Cache-Control: no-store');
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><title>Cetak sticker | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.362-menu-hitam-kuning"></head><body class="fm-item-sticker-body">
    <div class="fm-item-sticker-controls"><a class="fm-back" href="inventory.php">Kembali ke jadual inventori</a><h2>Cetak sticker</h2>
    <form method="get" action="inventory.php"><input type="hidden" name="id" value="<?=$id?>"><input type="hidden" name="sticker" value="1">
    <label>Salinan<input type="number" name="copies" min="1" max="100" value="<?=$copies?>" required></label>
    <p class="muted small">Harga jualan sentiasa dipaparkan.</p><button type="submit">Kemas kini preview</button></form>
    <button type="button" data-fm-print hidden>Cetak</button><p>Label 50 × 25 mm. Skala 100%, margin tiada, matikan header/footer. Tekan Ctrl+P jika perlu.</p></div>
    <div class="fm-item-sticker-sheet"><?php for ($i=0; $i<$copies; $i++) echo $label; ?></div><script src="fm.js?v=2.318-hr-tambah"></script></body></html><?php
    exit;
}


function inv_purchase_lines(array $src): array {
    $out=[];
    $skus=is_array($src['sku']??null)?$src['sku']:[];
    $qtys=is_array($src['qty']??null)?$src['qty']:[];
    if(count($skus)>100 || count($skus)!==count($qtys)) return [null];
    foreach($skus as $k=>$sku) {
        if(!is_string($sku)||!is_string($qtys[$k]??null)) return [null];
        $row=['sku'=>$sku,'qty'=>$qtys[$k]];
        // Kos invois (hanya borang parts.manage): kos[] dan mod[] sejajar dengan sku[]; harga & tanda ikut SKU.
        foreach(['cost','mode'] as $f) if(is_array($src[$f]??null)){ if(count($src[$f])!==count($skus)||!is_string($src[$f][$k]??null)) return [null]; $row[$f]=$src[$f][$k]; }
        if(is_array($src['price']??null)&&is_string($src['price'][trim($sku)]??null)) $row['price']=$src['price'][trim($sku)];
        if(is_array($src['use_price']??null)&&isset($src['use_price'][trim($sku)])) $row['use']=true;
        $out[]=$row;
    }
    return $out;
}
function inv_purchase(array $u,FmPurchases $p,int $id,string $error=''): never {
    $r=$p->find($u,$id);
    if(!$r) { http_response_code(404); inv_page($u,'Tidak dijumpai','<p>Invoice tidak dijumpai.</p>','purchases'); }
    if($error!=='') http_response_code(422);
    inv_page($u,'Rekod Stok Masuk',FmInventoryPages::purchase($r,csrf(),$error,fm_can($u,'parts.manage')),'purchases');
}

function inv_transfer(array $u, FmTransfers $t, int $id, string $error = ''): never {
    $tr = $t->find($u, $id);
    if ($tr === null) { http_response_code(404); inv_page($u, 'Tidak dijumpai', '<p class="muted">Pindahan tidak dijumpai.</p>', 'transfers'); }
    if ($error !== '') http_response_code(422);
    inv_page($u, (string) $tr['transfer_no'], FmInventoryPages::transfer($u, $tr, $t->items($id), csrf(), $error), 'transfers');
}

/** Jadual yang dirakam log audit untuk satu part: baris part + item induk (harga/kos). */
function inv_audit_tables(PDO $pdo, int $partId): array {
    $t = [['fm_v2_parts', 'id', $partId]];
    try { $q = $pdo->prepare('SELECT item_id FROM fm_v2_parts WHERE id = ?'); $q->execute([$partId]); $i = (int) $q->fetchColumn(); if ($i > 0) $t[] = ['fm_v2_items', 'id', $i]; } catch (Throwable $e) {}
    return $t;
}
try {
    $pdo = db();
    $u = current_user($pdo);
    if (!$u) redirect('index.php');
    fm_require($u, 'parts.view');
    $p = new FmParts($pdo);
    $t = new FmTransfers($pdo);
    $svc = new FmRepair($pdo);
    $buy = new FmPurchases($pdo);
    $sup = new FmSuppliers($pdo);
    $exp = new FmExpenses($pdo);

    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        $do = q_str($_POST, 'do', 20);
        $id = q_int($_POST, 'id');
        $input = array_map(static fn ($v) => is_string($v) ? $v : '', $_POST);
        $img = $_FILES['image'] ?? null;
        $img = is_array($img) && is_int($img['error'] ?? null) && is_string($img['tmp_name'] ?? null) ? $img : null;
        switch ($do) {
            case 'expense_create':
                fm_require($u,'expense.manage');
                $rc = $_FILES['receipt'] ?? null;
                $rc = is_array($rc) && is_int($rc['error'] ?? null) && is_string($rc['tmp_name'] ?? null) ? $rc : null;
                $res = $exp->create($u,$input,$rc);
                if ($res['ok']) redirect('inventory.php?view=expense_new&saved=1');
                http_response_code(422);
                inv_page($u,'Pembelian & Belanja',FmInventoryPages::expenses(csrf(),$svc->viewBranches($u),$sup->names($u),$exp->page($u),$input,$res['errors'],'',false,FmRepair::canViewAll($u),FmRepair::canViewAll($u)?'form':'both'),'expenses');
            case 'cash_daily_save':
                if (!FmCashDeposits::isOwner($u)) fail_page(403);
                date_default_timezone_set('Asia/Kuala_Lumpur');
                $cd = new FmCashDeposits($pdo);
                $au = FmAudit::begin($pdo, $u, 'kewangan', 'cash_harian', 'Cash ' . (string) ($input['date'] ?? ''), [['fm_v2_cash_deposits', 'sales_date', (string) ($input['date'] ?? '')]]);
                $res = $cd->dailySave($u, (string) ($input['date'] ?? ''), is_array($_POST['dep'] ?? null) ? $_POST['dep'] : []);
                if (!$res['errors']) $au->done('Cash Harian disimpan');
                if (!$res['errors']) redirect('inventory.php?view=cash_daily&date=' . $res['date'] . '&saved=1');
                http_response_code(422);
                inv_page($u, 'Cash Harian', FmInventoryPages::cashDaily($cd->daily($u, $res['date']), csrf(), $res['saved'] > 0 ? $res['saved'] . ' cawangan disimpan.' : '', 'Tidak disimpan: ' . implode('; ', $res['errors']), true), 'cash_daily');
            case 'cash_deposit_save':
                if (!FmCashDeposits::canView($u)) fail_page(403);
                date_default_timezone_set('Asia/Kuala_Lumpur');
                $cd = new FmCashDeposits($pdo);
                if (FmCashDeposits::isOwner($u)) {
                    $au = FmAudit::begin($pdo, $u, 'kewangan', 'cash_deposit', 'Cash ' . (string) ($input['sales_date'] ?? ''), [['fm_v2_cash_deposits', 'sales_date', (string) ($input['sales_date'] ?? '')]]);
                    $res = $cd->ownerSave($u, $input, ['bank' => $_FILES['bank'] ?? null, 'cdm' => $_FILES['cdm'] ?? null]);
                    if ($res['ok']) $au->done('Owner simpan Cash Deposit');
                    $fromDaily = ($_POST['back'] ?? '') === 'cash_daily';
                    $dd = is_string($input['sales_date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $input['sales_date']) ? $input['sales_date'] : date('Y-m-d');
                    if ($res['ok']) redirect($fromDaily ? 'inventory.php?view=cash_daily&date=' . $dd . '&saved=1' : 'inventory.php?view=cash_deposit&saved=1');
                    http_response_code(422);
                    if ($fromDaily) inv_page($u, 'Cash Harian', FmInventoryPages::cashDaily($cd->daily($u, $dd), csrf(), '', 'Simpan gagal: ' . (string) (reset($res['errors']) ?: 'semak input.')), 'cash_daily');
                    cd_owner_page($u, $pdo, $input, $res['errors'], '', '', true);
                }
                $res = $cd->save($u, $input, ['bank' => $_FILES['bank'] ?? null, 'cdm' => $_FILES['cdm'] ?? null]);
                if ($res['ok']) redirect('inventory.php?view=cash_deposit&date=' . $res['date'] . '&saved=1');
                http_response_code(422);
                $dt = FmCashDeposits::validDate((string) ($input['sales_date'] ?? '')) ? (string) $input['sales_date'] : date('Y-m-d');
                inv_page($u, 'Cash Deposit', FmInventoryPages::cashDeposit(csrf(), $cd->branchName($u), $cd->strip($u, date('Y-m-d')), $dt, $cd->systemCash($u, $dt), $cd->find($u, $dt), $input, $res['errors'], $cd->recent($u), false), 'cash_deposit');
            case 'cash_deposit_upload':
                if (!FmCashDeposits::canView($u)) fail_page(403);
                date_default_timezone_set('Asia/Kuala_Lumpur');
                $cd = new FmCashDeposits($pdo);
                $res = $cd->attach($u, $id, ['bank' => $_FILES['bank'] ?? null, 'cdm' => $_FILES['cdm'] ?? null]);
                if ($res['ok']) redirect('inventory.php?view=cash_deposit&saved=2');
                http_response_code(422);
                if (FmCashDeposits::isOwner($u)) cd_owner_page($u, $pdo, [], [], '', $res['error']);
                $recent = $cd->recent($u);
                foreach ($recent as $i => $r) $recent[$i]['_sys'] = $cd->systemCash($u, (string) $r['sales_date']);
                $dt = date('Y-m-d');
                inv_page($u, 'Cash Deposit', FmInventoryPages::cashDeposit(csrf(), $cd->branchName($u), $cd->strip($u, $dt), $dt, $cd->systemCash($u, $dt), $cd->find($u, $dt), [], [], $recent, false, '', $res['error']), 'cash_deposit');
            case 'expense_pv':
                fm_require($u,'expense.manage');
                $r = $exp->savePv($u,$id,$input['pv_no'] ?? '');
                if ($r['ok']) redirect('inventory.php?view=pv_new&from=' . $id . '&saved=1');
                http_response_code(422);
                inv_page($u,'Payment Voucher',FmInventoryPages::voucherForm(['date'=>$input['date'] ?? date('Y-m-d'),'pv_no'=>$input['pv_no'] ?? '','account_no'=>$input['account_no'] ?? '','account'=>$input['account'] ?? '','pay_to'=>$input['pay_to'] ?? '','pay_for'=>$input['pay_for'] ?? '','cheque_no'=>$input['cheque_no'] ?? '','amount'=>$input['amount'] ?? '','words'=>$input['words'] ?? '','notes'=>$input['notes'] ?? ''],$svc->viewBranches($u),$input['branch'] ?? '',csrf(),$id,$r['error']),'pv');
            case 'expense_paymany':
                fm_require($u,'expense.manage');
                $back = is_string($_POST['back'] ?? null) && preg_match('/^inventory\.php\?view=expense_unpaid[A-Za-z0-9=&_%+.\-]*$/', $_POST['back']) ? $_POST['back'] : 'inventory.php?view=expense_unpaid';
                $ids = is_array($_POST['ids'] ?? null) ? array_filter($_POST['ids'], 'is_string') : [];
                if (!$ids) { http_response_code(422); inv_page($u,'Belum bayar',FmInventoryPages::expenseUnpaid($exp->unpaidPage($u,'',1,0),csrf(),true,'Pilih sekurang-kurangnya satu rekod.'),'expense_unpaid'); }
                $r = $exp->markPaidMany($u,$ids,$input['money_from'] ?? '',$input['pay_mode'] ?? '');
                redirect($back . (str_contains($back,'?') ? '&' : '?') . 'paid=' . $r['paid'] . '&skip=' . $r['skipped']);
            case 'expense_receipt': case 'expense_pay': case 'expense_edit': case 'expense_delete':
                fm_require($u,'expense.manage');
                $back = is_string($_POST['back'] ?? null) && preg_match('/^inventory\.php\?view=expense_new[A-Za-z0-9=&_%+.\-]*$/', $_POST['back']) ? $_POST['back'] : 'inventory.php?view=expense_new';
                $rc = $_FILES['receipt'] ?? null;
                $rc = is_array($rc) && is_int($rc['error'] ?? null) && is_string($rc['tmp_name'] ?? null) ? $rc : null;
                $ok = false; $msg = 'Tindakan gagal.';
                $au = in_array($do, ['expense_pay', 'expense_edit', 'expense_delete'], true) ? FmAudit::begin($pdo, $u, 'kewangan', $do === 'expense_pay' ? 'bayar_belanja' : ($do === 'expense_edit' ? 'edit_belanja' : 'padam_belanja'), 'Belanja #' . $id, [['fm_v2_expenses', 'id', $id]]) : null;
                if ($do === 'expense_receipt') { $r = $exp->attachReceipt($u,$id,$rc); $ok = $r['ok']; $msg = $r['error'] ?? $msg; }
                elseif ($do === 'expense_pay') { $r = $exp->markPaid($u,$id,$input['money_from'] ?? '',$input['pay_mode'] ?? ''); $ok = $r['ok']; $msg = $r['error'] ?? $msg; }
                elseif ($do === 'expense_edit') { $r = $exp->update($u,$id,$input,$rc); $ok = $r['ok']; $msg = $r['errors'] ? implode(' ', array_map('strval', $r['errors'])) : $msg; }
                else { $ok = $exp->remove($u,$id); $msg = 'Rekod tidak ditemui.'; }
                if ($ok && $au !== null) $au->done();
                if ($ok) redirect($back . (str_contains($back,'saved=1') ? '' : '&saved=1'));
                http_response_code(422);
                $ef = ['branch'=>0,'category'=>'','from'=>'','to'=>''];
                inv_page($u,'Pembelian & Belanja',FmInventoryPages::expenses(csrf(),$svc->viewBranches($u),$sup->names($u),$exp->page($u,'',1,$ef),[],[],'',false,true,'list',$ef,$exp->stats($u,0),$msg),'expenses');
            case 'supplier_create':
                $res=$sup->create($u,$input);
                if($res['ok']) redirect('inventory.php?view=purchase_new');
                http_response_code(422);
                inv_page($u,'Supplier',FmInventoryPages::supplierForm(csrf(),$sup->page($u),$input,$res['error']),'suppliers');
            case 'supplier_update':
                $res=$sup->update($u,$id,$input);
                if($res['ok']) redirect('inventory.php?view=supplier_new');
                http_response_code(422);
                $row=$sup->find($u,$id);
                if(!$row) fail_page(404);
                inv_page($u,'Ubah Supplier',FmInventoryPages::supplierEdit(csrf(),array_merge($row,array_intersect_key($input,$row),['id'=>$id]),$res['error']),'suppliers');
            case 'purchase_search':
            case 'purchase_preview':
            case 'purchase_create':
                fm_require($u,'parts.receive');
                $branch=q_int($_POST,'branch_id');
                $lines=inv_purchase_lines($_POST);
                $error='';
                if($do==='purchase_create') {
                    $res=q_str($_POST,'confirm_receipt',1)==='1'?$buy->create($u,$branch,$input['supplier']??'',$input['invoice_no']??'',$input['invoice_date']??'',$lines,q_str($_POST,'defmode',4),q_str($_POST,'note',255)):['ok'=>false,'error'=>'Sahkan penerimaan semua item dahulu.'];
                    if($res['ok']) redirect('inventory.php?purchase='.$res['id']);
                    $error=$res['error'];
                    http_response_code(422);
                }
                $results=$buy->search($u,$branch,q_str($_POST,'item_q',120));
                $plan=[];
                if($do==='purchase_preview'&&fm_can($u,'parts.manage')){
                    $plan=$buy->previewCosts($u,$branch,array_values(array_filter($lines,'is_array')),q_str($_POST,'defmode',4));
                    if(!$plan['ok']){ $error=$plan['error']; $plan=[]; http_response_code(422); } else $plan=$plan['rows'];
                }
                inv_page($u,'Tambah Stok',FmInventoryPages::purchaseNew(csrf(),$svc->viewBranches($u),$input,array_values(array_filter($lines,'is_array')),$results,$error,FmRepair::canViewAll($u),$sup->names($u),fm_can($u,'parts.manage'),$plan,q_str($_POST,'defmode',4)),'purchases');
            case 'create':
                $res = $p->create($u, $input, $img);
                if (!$res['ok']) { http_response_code(422); inv_page($u, 'Item baru', FmInventoryPages::newItem(csrf(), FmRepair::canViewAll($u), $svc->viewBranches($u), $input, $res['errors'], $p->suggestions(), $p->nextItemNo()), 'stock'); }
                redirect('inventory.php?id=' . $res['id']);
            case 'update':
                $au = FmAudit::begin($pdo, $u, 'stok', 'ubah_item', 'Part #' . $id, inv_audit_tables($pdo, $id));
                $res = $p->update($u, $id, $input, $img);
                if (!$res['ok']) inv_item($u, $p, $id, '', $res['errors'], $input);
                $au->done('Ubah maklumat/harga item');
                redirect('inventory.php?id=' . $id);
            case 'stock_in':
            case 'adjust':
                $au = FmAudit::begin($pdo, $u, 'stok', $do === 'stock_in' ? 'stok_masuk' : 'laras_stok', 'Part #' . $id, inv_audit_tables($pdo, $id), q_str($_POST, 'note', 200));
                $res = $do === 'stock_in' ? $p->stockIn($u, $id, q_int($_POST, 'qty'), q_str($_POST, 'supplier', 80), q_str($_POST, 'invoice', 40), is_string($_POST['invoice_date'] ?? null) ? $_POST['invoice_date'] : '')
                    : $p->adjust($u, $id, q_int($_POST, 'change'), q_str($_POST, 'note', 200));
                if (!$res['ok']) inv_item($u, $p, $id, $res['error'] ?? 'Ralat.');
                $au->done($do === 'stock_in' ? 'Stok masuk ' . q_int($_POST, 'qty') . ' (' . q_str($_POST, 'supplier', 80) . ' ' . q_str($_POST, 'invoice', 40) . ')' : 'Laras stok ' . q_int($_POST, 'change') . ': ' . q_str($_POST, 'note', 200));
                redirect(q_str($_POST, 'back', 4) === 'list' ? 'inventory.php' : 'inventory.php?id=' . $id);
            case 'defect':
                $au = FmAudit::begin($pdo, $u, 'stok', 'rosak_item', 'Part #' . $id, inv_audit_tables($pdo, $id), q_str($_POST, 'note', 200));
                $res = $p->defect($u, $id, q_str($_POST, 'act', 10), q_int($_POST, 'qty'), q_str($_POST, 'note', 200));
                if (!$res['ok']) inv_item($u, $p, $id, $res['error'] ?? 'Ralat.');
                $au->done('Rosak/pulih ' . q_str($_POST, 'act', 10) . ' x' . q_int($_POST, 'qty') . ': ' . q_str($_POST, 'note', 200));
                redirect(q_str($_POST, 'back', 4) === 'list' ? 'inventory.php' : 'inventory.php?id=' . $id);
            case 'rosak_new':
            case 'rosak_off':
            case 'rosak_main':
                fm_require($u, $do === 'rosak_off' ? 'parts.manage' : 'parts.defect');
                $res = $do === 'rosak_new' ? $p->defectBySku($u, q_int($_POST, 'branch_id'), q_str($_POST, 'sku', 40), q_int($_POST, 'qty'), q_str($_POST, 'reason', 40), q_str($_POST, 'other', 150))
                    : ($do === 'rosak_off' ? $p->writeoffRosak($u, $id, q_int($_POST, 'qty'), q_str($_POST, 'reason', 40), q_str($_POST, 'other', 150)) : $p->defectToStore($u, $id, q_int($_POST, 'qty')));
                if ($res['ok']) redirect('inventory.php?view=rosak&done=1');
                http_response_code(422);
                inv_page($u, 'Stok Rosak', FmInventoryPages::rosak($u, $p->defectPage($u), ['q' => '', 'branch' => 0], $svc->viewBranches($u), csrf(), (string) ($res['error'] ?? 'Ralat.'), false, $do === 'rosak_new' ? $input : []), 'rosak');
            case 'request':
                $from = q_int($_POST, 'from');
                $to = FmRepair::canViewAll($u) ? q_int($_POST, 'to') : (int) ($u['branch_id'] ?? 0);
                $sq = q_str($_POST, 'sq', 60);
                $browse = q_str($_POST, 'browse', 6);
                if ($browse !== '') {
                    // Carian / tukar halaman: papar semula dengan kuantiti yang sudah ditaip dikekalkan (tiada permintaan dihantar).
                    fm_require($u, 'transfer.request');
                    if ($browse === 'reset') { $sq = ''; $browse = '1'; }
                    $ok = $from > 0 && $to > 0 && $from !== $to;
                    inv_page($u, 'Minta stok baharu', FmInventoryPages::transferNew($u, csrf(), $t->allBranches(), $from, $to, $ok ? $t->sourceItemsPage($u, $from, $sq, max(1, q_int(['b' => $browse], 'b'))) : [], '', $sq, q_map(), q_str($_POST, 'note', 255)), 'transfers');
                }
                $res = $t->request($u, $from, q_int($_POST, 'to'), q_map(), q_str($_POST, 'note', 255));
                if (!$res['ok']) {
                    http_response_code(422);
                    inv_page($u, 'Minta stok baharu', FmInventoryPages::transferNew($u, csrf(), $t->allBranches(), $from, q_int($_POST, 'to'), $from > 0 ? $t->sourceItemsPage($u, $from, $sq, 1) : [], $res['error'], $sq, q_map(), q_str($_POST, 'note', 255)), 'transfers');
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
                $back = q_str($_POST, 'back', 200);
                if ($back !== '') {
                    // Pop-up senarai: kembali ke senarai dengan tapisan yang sama (hanya kunci dibenarkan).
                    parse_str($back, $bq);
                    $keepQ = ['view' => 'transfers'];
                    foreach (['q', 'status', 'branch', 'page'] as $k) { if (isset($bq[$k]) && is_string($bq[$k]) && $bq[$k] !== '' && mb_strlen($bq[$k]) <= 60) $keepQ[$k] = $bq[$k]; }
                    redirect('inventory.php?' . http_build_query($keepQ));
                }
                redirect('inventory.php?transfer=' . $id);
        }
        http_response_code(400);
        exit;
    }

    if (isset($_GET['purchase'])) {
        if(!is_string($_GET['purchase']) || !ctype_digit($_GET['purchase'])) { http_response_code(404); exit; }
        inv_purchase($u,$buy,(int)$_GET['purchase']);
    }
    if (isset($_GET['id'])) {
        if (!is_string($_GET['id']) || !ctype_digit($_GET['id'])) { http_response_code(404); exit; }
        if (q_str($_GET, 'sticker', 1) === '1') inv_sticker($u, $p, (int) $_GET['id']);
        inv_item($u, $p, (int) $_GET['id']);
    }
    if (isset($_GET['expense_pv'])) {
        fm_require($u,'expense.manage');
        if (!is_string($_GET['expense_pv']) || !ctype_digit($_GET['expense_pv'])) { http_response_code(404); exit; }
        inv_voucher($u,$exp,(int) $_GET['expense_pv']);
    }
    if (isset($_GET['cash_file'])) {
        // V2.180 resit bank/CDM deposit: folder runtime (luar public), akaun kaunter cawangan sendiri sahaja.
        if (!FmCashDeposits::canView($u)) { http_response_code(404); exit; }
        $f = is_string($_GET['cash_file']) && ctype_digit($_GET['cash_file']) && is_string($_GET['k'] ?? null) ? (new FmCashDeposits($pdo))->file($u, (int) $_GET['cash_file'], $_GET['k']) : null;
        if ($f === null) { http_response_code(404); exit; }
        header('Content-Type: ' . $f['mime']);
        header('Content-Length: ' . filesize($f['path']));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline');
        readfile($f['path']);
        exit;
    }
    if (isset($_GET['expense_file'])) {
        // V2.160 resit perbelanjaan: folder runtime (luar public), hanya dalam skop cawangan pengguna.
        $f = is_string($_GET['expense_file']) && ctype_digit($_GET['expense_file']) ? $exp->receiptFile($u, (int) $_GET['expense_file']) : null;
        if ($f === null) { http_response_code(404); exit; }
        header('Content-Type: ' . $f['mime']);
        header('Content-Length: ' . filesize($f['path']));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline');
        readfile($f['path']);
        exit;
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
    if ($view==='stock_history') {
        $hf=['branch'=>q_int($_GET,'branch'),'from'=>q_str($_GET,'from',10),'to'=>q_str($_GET,'to',10),'q'=>q_str($_GET,'q',120),'source'=>q_str($_GET,'source',12),'page'=>max(1,q_int($_GET,'page'))];
        $hist=$buy->stockHistory($u,$hf);
        $details=[];
        foreach($hist['rows'] as $hr) if($hr['purchase_id']!==null&&!isset($details[(int)$hr['purchase_id']])){ $d=$buy->find($u,(int)$hr['purchase_id']); if($d) $details[(int)$hr['purchase_id']]=$d; }
        inv_page($u,'Sejarah Stok Masuk',FmInventoryPages::stockHistory($hist,$hf,$svc->viewBranches($u),$details,fm_can($u,'parts.manage')),'stock_history');
    }
    if ($view==='rosak') {
        $rf=['q'=>q_str($_GET,'q'),'branch'=>q_int($_GET,'branch'),'page'=>max(1,q_int($_GET,'page'))];
        inv_page($u,'Stok Rosak',FmInventoryPages::rosak($u,$p->defectPage($u,$rf),$rf,$svc->viewBranches($u),csrf(),'',q_str($_GET,'done',1)==='1'),'rosak');
    }
    if ($view==='expense_unpaid') { fm_require($u,'expense.manage'); inv_page($u,'Belum bayar',FmInventoryPages::expenseUnpaid($exp->unpaidPage($u,q_str($_GET,'month',7),max(1,q_int($_GET,'page')),FmRepair::canViewAll($u)?q_int($_GET,'branch'):0),csrf(),FmRepair::canViewAll($u),q_int($_GET,'skip')>0?q_int($_GET,'skip').' rekod dilangkau (sudah dibayar atau tidak dijumpai).':'',isset($_GET['paid'])?q_int($_GET,'paid').' rekod ditandakan dibayar.':''),'expense_unpaid'); }
    if ($view==='pv_list') { fm_require($u,'expense.manage'); $pq=q_str($_GET,'q',80); inv_page($u,'Payment Voucher',FmInventoryPages::pvList($exp->pvPage($u,$pq,max(1,q_int($_GET,'page')),q_str($_GET,'month',7)),$pq),'pv'); }
    if ($view==='pv_new') {
        fm_require($u,'expense.manage');
        $pv = ['date'=>date('Y-m-d')]; $bn = ''; $from = 0;
        if (q_int($_GET,'from') > 0 && FmRepair::canViewAll($u) && ($r = $exp->voucher($u, q_int($_GET,'from')))) {
            $from = (int) $r['id'];
            $sen = (int) $r['amount_sen'];
            $pv = ['pv_no'=>(string) ($r['pv_no'] ?? '') !== '' ? (string) $r['pv_no'] : 'PV-'.str_pad((string) $r['id'],5,'0',STR_PAD_LEFT),'date'=>(string) $r['exp_date'],'account'=>(string) $r['pay_mode'],'pay_to'=>(string) $r['supplier'],'pay_for'=>trim((string) $r['ref_no'].' '.(string) $r['category']),'amount'=>number_format($sen/100,2,'.',''),'words'=>FmExpenses::words($sen),'notes'=>(string) $r['note']];
            $bn = (string) $r['branch_name'];
        }
        inv_page($u,'Payment Voucher',FmInventoryPages::voucherForm($pv,$svc->viewBranches($u),$bn,csrf(),$from,'',q_str($_GET,'saved',1)==='1'),'pv');
    }
    if ($view==='cash_yearly') {
        if (!FmCashDeposits::isOwner($u)) fail_page(403);
        date_default_timezone_set('Asia/Kuala_Lumpur');
        inv_page($u, 'Laporan Tahunan', FmInventoryPages::cashYearly((new FmCashDeposits($pdo))->yearly($u, q_int($_GET, 'year'))), 'cash_daily');
    }
    if ($view==='cash_daily') {
        if (!FmCashDeposits::isOwner($u)) fail_page(403);
        date_default_timezone_set('Asia/Kuala_Lumpur');
        inv_page($u, 'Cash Harian', FmInventoryPages::cashDaily((new FmCashDeposits($pdo))->daily($u, q_str($_GET, 'date', 10)), csrf(), q_str($_GET, 'saved', 1) === '1' ? 'Cash in hand disimpan.' : '', '', q_str($_GET, 'edit', 1) === '1' && FmCashDeposits::realOwner($u)), 'cash_daily');
    }
    if ($view==='cash_deposit') {
        if (!FmCashDeposits::canView($u)) fail_page(403);
        if (FmCashDeposits::isOwner($u)) cd_owner_page($u, $pdo, [], [], q_str($_GET, 'saved', 1) === '1' ? 'Deposit disimpan.' : (q_str($_GET, 'saved', 1) === '2' ? 'Gambar dimuat naik.' : ''));
        date_default_timezone_set('Asia/Kuala_Lumpur');
        $cd = new FmCashDeposits($pdo);
        $dt = q_str($_GET, 'date', 10);
        if (!FmCashDeposits::validDate($dt)) $dt = date('Y-m-d');
        $recent = $cd->recent($u);
        foreach ($recent as $i => $r) $recent[$i]['_sys'] = $cd->systemCash($u, (string) $r['sales_date']);
        inv_page($u, 'Cash Deposit', FmInventoryPages::cashDeposit(csrf(), $cd->branchName($u), $cd->strip($u, date('Y-m-d')), $dt, $cd->systemCash($u, $dt), $cd->find($u, $dt), [], [], $recent, q_str($_GET, 'saved', 1) === '1', q_str($_GET, 'saved', 1) === '2' ? 'Gambar dimuat naik.' : ''), 'cash_deposit');
    }
    if ($view==='expense_add' && FmRepair::canViewAll($u)) { fm_require($u,'expense.manage'); inv_page($u,'Tambah Pembelian & Belanja',FmInventoryPages::expenses(csrf(),$svc->viewBranches($u),$sup->names($u),['rows'=>[],'total'=>0,'page'=>1,'pages'=>1,'sum_sen'=>0],[],[],'',false,true,'form'),'expenses'); }
    if ($view==='expense_new') { fm_require($u,'expense.manage'); $eq=q_str($_GET,'q',80); $own=FmRepair::canViewAll($u); $ef=['branch'=>q_int($_GET,'branch'),'category'=>q_str($_GET,'category',40),'from'=>q_str($_GET,'from',10),'to'=>q_str($_GET,'to',10)]; inv_page($u,'Pembelian & Belanja',FmInventoryPages::expenses(csrf(),$svc->viewBranches($u),$sup->names($u),$exp->page($u,$eq,max(1,q_int($_GET,'page')),$ef),[],[],$eq,q_str($_GET,'saved',1)==='1',FmRepair::canViewAll($u),$own?'list':'both',$ef,$own?$exp->stats($u,$ef['branch']):[],'',$own?'inventory.php?'.http_build_query(array_filter(['view'=>'expense_new','q'=>$eq,'branch'=>$ef['branch']?:null,'category'=>$ef['category'],'from'=>$ef['from'],'to'=>$ef['to'],'page'=>q_int($_GET,'page')>1?q_int($_GET,'page'):null],static fn($x)=>$x!==null&&$x!=='')):'inventory.php?view=expense_new'),'expenses'); }
    if ($view==='purchases') redirect('inventory.php?view=stock_history');
    if ($view==='supplier_new') { fm_require($u,'supplier.manage'); $sq=q_str($_GET,'sq',80); inv_page($u,'Supplier',FmInventoryPages::supplierForm(csrf(),$sup->page($u,$sq,q_int($_GET,'page')),[],'',$sq),'suppliers'); }
    if ($view==='supplier_edit') { fm_require($u,'supplier.manage'); if (!in_array($u['role'] ?? '', ['owner','admin'], true)) fail_page(403); $row=$sup->find($u,q_int($_GET,'sid')); if(!$row) fail_page(404); inv_page($u,'Ubah Supplier',FmInventoryPages::supplierEdit(csrf(),$row),'suppliers'); }
    if ($view==='purchase_new') { fm_require($u,'parts.receive'); inv_page($u,'Tambah Stok',FmInventoryPages::purchaseNew(csrf(),$svc->viewBranches($u),[],[],[],'',FmRepair::canViewAll($u),$sup->names($u),fm_can($u,'parts.manage')),'purchases'); }
    if ($view === 'new') {
        fm_require($u, 'parts.manage');
        inv_page($u, 'Item baru', FmInventoryPages::newItem(csrf(), FmRepair::canViewAll($u), $svc->viewBranches($u), [], [], $p->suggestions(), $p->nextItemNo()), 'stock');
    }
    if ($view === 'matrix') {
        $mx = $p->matrix($u, $f);
        inv_page($u, 'Matriks cawangan', FmInventoryPages::matrix($mx, $f) . FmInventoryPages::pager($f + ['view' => 'matrix'], $mx['page']), 'matrix');
    }
    if ($view === 'transfers') {
        $st = q_str($_GET, 'status', 12);
        $st = ($st === 'todo' || isset(FmTransfers::STATUSES[$st])) ? $st : null;
        $tq = q_str($_GET, 'q', 60);
        $tb = q_int($_GET, 'branch');
        $tp = $t->page($u, $st, $tq, $tb, max(1, q_int($_GET, 'page')));
        $dlg = [];
        foreach ($tp['rows'] as $row) { $full = $t->find($u, (int) $row['id']); if ($full !== null) $dlg[(int) $row['id']] = ['t' => $full, 'items' => $t->items((int) $row['id'])]; }
        inv_page($u, 'Minta Stok', FmInventoryPages::transfers($u, $tp, $st, $tq, $tb, $t->allBranches(), $dlg, csrf()), 'transfers');
    }
    if ($view === 'transfer_new') {
        fm_require($u, 'transfer.request');
        $from = q_int($_GET, 'from');
        $to = FmRepair::canViewAll($u) ? q_int($_GET, 'to') : (int) ($u['branch_id'] ?? 0);
        $ok = $from > 0 && $to > 0 && $from !== $to;
        inv_page($u, 'Minta stok baharu', FmInventoryPages::transferNew($u, csrf(), $t->allBranches(), $from, $to, $ok ? $t->sourceItemsPage($u, $from, q_str($_GET, 'sq', 60), max(1, q_int($_GET, 'page'))) : [], ($from > 0 && $from === $to) ? 'Cawangan pengirim dan penerima mesti berbeza.' : '', q_str($_GET, 'sq', 60)), 'transfers');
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
