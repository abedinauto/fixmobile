<?php
declare(strict_types=1);
require_once __DIR__ . '/inventory.php';
require_once __DIR__ . '/repair-pages.php';

/** HTML Inventori (V2.08). Semua output di-escape. */
final class FmInventoryPages
{
    private static function m(int $sen): string { return fe(FmRepair::formatMoney($sen)); }

    /** Malaysia date for the sticker preview; browser also refreshes it just before printing. */
    public static function stickerDate(?DateTimeImmutable $now = null): string
    {
        return ($now ?? new DateTimeImmutable('now'))->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'))->format('d/m/Y');
    }

    public static function stickerLabel(array $r): string
    {
        return '<section class="fm-item-sticker-label"><strong class="fm-item-sticker-brand">FIX MOBILE</strong><div class="fm-item-sticker-name"><span data-fm-sticker-fit>' . fe((string) $r['name']) . '</span></div>'
            . '<div class="fm-item-sticker-code">' . fe((string) $r['sku']) . '</div>'
            . '<strong class="fm-item-sticker-price">' . self::m((int) $r['price_sen']) . '</strong>'
            . '<div class="fm-item-sticker-date">Tarikh cetak: <span data-fm-sticker-date>' . self::stickerDate() . '</span></div></section>';
    }

    private static function stickerLink(int $id, bool $icon = false): string
    {
        return '<a class="' . ($icon ? 'fm-act' : 'btn ghost') . '" href="inventory.php?id=' . $id . '&amp;sticker=1" title="Cetak sticker" aria-label="Cetak sticker">'
            . ($icon ? '<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M5 7V2h10v5M5 14H2V7h16v7h-3M5 11h10v7H5z"/></svg>' : 'Cetak sticker') . '</a>';
    }



    public static function stockHistory(array $data,array $f,array $branches,array $details=[],bool $showCost=false): string
    {
        $v=static fn(string $k):string=>fe((string)($f[$k]??''));
        $opts=[0=>'Semua cawangan'];foreach($branches as $b)$opts[(int)$b['id']]=$b['name'];
        $html='<div class="row"><h2>Sejarah Stok Masuk</h2><a class="fm-back" href="inventory.php">Kembali ke stok</a></div>'
            .'<form method="get" action="inventory.php" class="panel fm-card fm-hist-filter" data-fm-auto><input type="hidden" name="view" value="stock_history"><div class="fm-item-grid"><label>Cawangan'.self::select('branch',$opts,(string)($f['branch']??0)).'</label><label>Dari<input type="date" name="from" value="'.$v('from').'"></label><label>Hingga<input type="date" name="to" value="'.$v('to').'"></label><label>Sumber'.self::select('source',[''=>'Semua','invoice'=>'Invoice supplier','manual'=>'Manual / lama'],(string)($f['source']??'')).'</label><label class="fm-span4">Cari item, supplier, invoice atau staf<input type="search" name="q" maxlength="120" value="'.$v('q').'"></label></div><button type="submit">Tapis</button>'.(((int)($f['branch']??0)>0||($f['from']??'')!==''||($f['to']??'')!==''||($f['source']??'')!==''||($f['q']??'')!=='')?' <a class="btn ghost" href="inventory.php?view=stock_history">Reset</a>':'').'</form>'
            .($data['error']!==''?'<p class="error">'.fe($data['error']).'</p>':'')
            .'<p><strong>'.(int)$data['total'].' rekod (satu invois = satu baris) · '.(int)$data['units'].' unit masuk</strong></p><div class="fm-table-wrap"><table class="fm-list fm-hist-tbl"><thead><tr><th>Tarikh / masa</th><th>Cawangan</th><th>Item</th><th>Qty masuk</th><th>Sumber / invoice</th>'.($showCost?'<th>Jumlah invois</th>':'').'<th>Staf</th></tr></thead><tbody>';
        foreach($data['rows'] as $r){
            if($r['purchase_id']!==null){
                $source='<a href="inventory.php?purchase='.(int)$r['purchase_id'].'"'.(isset($details[(int)$r['purchase_id']])?' data-fm-inv="fm-inv-'.(int)$r['purchase_id'].'"':'').'>'.fe($r['invoice_no']).'</a> · '.fe($r['supplier']).' · '.fe((string)$r['invoice_date']);
                $ls=$data['lines'][(int)$r['purchase_id']]??[];
                $cnt=$ls?count($ls):(int)$r['item_count'];
                $sum=$ls?array_sum(array_map(static fn(array $l):int=>(int)$l['qty_change'],$ls)):(int)$r['qty_change'];
                $qty='+'.$sum;
                $val=0;$miss=0;
                foreach($ls as $l){ if(($l['invoice_cost_sen']??null)===null)$miss++; else $val+=(int)$l['qty']*(int)$l['invoice_cost_sen']; }
                $total='<td>'.($miss===count($ls)?'<span class="muted">–</span>':fe(FmRepair::formatMoney($val)).($miss?'<br><span class="muted small">'.$miss.' item tiada kos</span>':'')).'</td>';
                $items='<details class="fm-inv-items"><summary>'.$cnt.' item</summary><ul>';
                foreach($ls as $l)$items.='<li><a href="inventory.php?id='.(int)$l['part_id'].'">'.fe($l['sku'].' · '.$l['name']).'</a> <b>+'.(int)$l['qty_change'].'</b></li>';
                $items.='</ul></details>';
            }else{
                $total='<td class="muted">–</td>';
                $source='Manual / lama'.(!empty($r['note'])?' · '.fe($r['note']):'');
                $qty='+'.(int)$r['qty_change'];
                $items='<a href="inventory.php?id='.(int)$r['part_id'].'">'.fe($r['sku'].' · '.$r['name']).'</a>';
            }
            $html.='<tr><td>'.fe($r['created_at']).'</td><td>'.fe($r['branch_name']).'</td><td>'.$items.'</td><td>'.$qty.'</td><td>'.$source.'</td>'.($showCost?$total:'').'<td>'.fe($r['username']).'</td></tr>';
        }
        $html.=(!$data['rows']?'<tr><td colspan="'.($showCost?7:6).'">Tiada rekod stok masuk.</td></tr>':'').'</tbody></table></div><p class="muted small">Rekod pindah stok dan pelarasan negatif tidak termasuk.</p>';
        foreach($details as $pid=>$d) $html.='<dialog class="fm-modal fm-inv-modal" id="fm-inv-'.(int)$pid.'" aria-labelledby="fm-inv-h'.(int)$pid.'"><div class="fm-section-head"><h3 id="fm-inv-h'.(int)$pid.'">Rekod Stok Masuk '.fe($d['invoice_no']).'</h3><button type="button" class="ghost" data-fm-inv-close aria-label="Tutup">Tutup</button></div>'.self::purchaseBody($d,$showCost).'<p class="small"><a href="inventory.php?purchase='.(int)$pid.'">Buka halaman penuh</a></p></dialog>';
        return $html.($data['pages']>1?FmRepairPages::roundPager((int)$data['page'],(int)$data['pages'],(int)$data['total'],'rekod',static fn(int $n):string=>'inventory.php?'.http_build_query(['view'=>'stock_history','page'=>$n]+$f)):'');
    }

    /** V2.23 halaman Stok Rosak. @param array<string,mixed> $pg hasil FmParts::defectPage @param list<array<string,mixed>> $branches */
    public static function rosak(array $user, array $pg, array $f, array $branches, string $csrf, string $error = '', bool $done = false, array $old = []): string
    {
        $manage = fm_can($user, 'parts.manage');
        $canDefect = fm_can($user, 'parts.defect');
        $owner = FmRepair::canViewAll($user);
        $v = static fn (string $k): string => fe(is_string($old[$k] ?? null) ? $old[$k] : '');
        $reasonSelect = static function (string $name, array $list, string $cur): string {
            $o = '<option value="">Pilih sebab</option>';
            foreach ($list as $r) {
                $o .= '<option value="' . fe($r) . '"' . ($r === $cur ? ' selected' : '') . '>' . fe($r) . '</option>';
            }
            return '<select name="' . $name . '" required>' . $o . '</select>';
        };
        $html = '<div class="fm-rosak-page"><div class="row"><h2>Stok Rosak</h2><a class="fm-back" href="inventory.php">Kembali ke Stok</a></div>'
            . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
            . ($done ? '<p class="fm-ok-note" role="status">Berjaya disimpan.</p>' : '')
            . '<div class="fm-mini-stats fm-inv-stats"><div class="fm-mini"><span><span class="muted small">Unit rosak</span><strong class="fm-defect">' . (int) $pg['units'] . '</strong></span></div>'
            . '<div class="fm-mini"><span><span class="muted small">Item rosak</span><strong>' . (int) $pg['items'] . '</strong></span></div>'
            . '<div class="fm-mini"><span><span class="muted small">Rekod cawangan</span><strong>' . (int) $pg['records'] . '</strong></span></div></div>'
            . '<form class="filters" method="get" action="inventory.php" data-fm-auto><input type="hidden" name="view" value="rosak"><input type="search" name="q" placeholder="Cari nama, kod atau brand" maxlength="60" value="' . fe($f['q'] ?? '') . '">';
        if ($owner) {
            $b = ['' => 'Semua cawangan'];
            foreach ($branches as $br) {
                $b[(string) $br['id']] = (string) $br['name'];
            }
            $html .= self::select('branch', $b, (string) ($f['branch'] ?? ''));
        }
        $html .= '<button type="submit">Tapis</button>' . (($f['q'] ?? '') !== '' || !empty($f['branch']) ? ' <a class="btn ghost" href="inventory.php?view=rosak">Reset</a>' : '') . '</form>'
            . '<div class="fm-table-wrap"><table class="fm-list fm-rosak-table"><thead><tr><th>Bil</th><th>Item</th><th class="fm-num">Rosak</th><th>Cawangan</th></tr></thead><tbody>';
        $n = ($pg['page'] - 1) * FmParts::DEFECT_PER_PAGE;
        foreach ($pg['rows'] as $r) {
            $n++;
            $iid = (int) $r['item_id'];
            $meta = array_filter([(string) $r['sku'], FmParts::CATEGORIES[$r['category']] ?? '', (string) ($r['brand'] ?? '')], static fn ($x) => $x !== '');
            $list = '';
            $codes = [];
            foreach ($pg['branches'][$iid] ?? [] as $br) {
                $id = (int) $br['id'];
                $qty = (int) $br['defect_qty'];
                $isStore = (string) $br['branch_name'] === FmParts::STORE_NAME;
                $when = '';
                if (!empty($br['last_at'])) {
                    try {
                        $when = (new DateTimeImmutable((string) $br['last_at']))->format('d/m/Y');
                    } catch (Throwable) {
                        $when = '';
                    }
                }
                $reason = $br['last_note'] !== null && $br['last_note'] !== '' ? fe((string) $br['last_note']) . ($when !== '' ? ' <span class="muted small">' . fe($when) . '</span>' : '') : '<span class="muted">–</span>';
                $act = '';
                if ($canDefect) {
                    $hid = self::hidden($csrf) . '<input type="hidden" name="id" value="' . $id . '">';
                    $forms = ($manage ? '<form method="post" action="inventory.php"><input type="hidden" name="do" value="rosak_off">' . $hid . '<h4>Hapus kira</h4>'
                        . '<label>Kuantiti<input name="qty" type="number" min="1" max="' . $qty . '" value="' . $qty . '" required></label>'
                        . '<label>Sebab' . $reasonSelect('reason', FmParts::WRITEOFF_REASONS, '') . '</label>'
                        . '<label>Butiran (jika Lain-lain)<input name="other" maxlength="150"></label><button type="submit" class="ghost">Hapus kira</button></form>' : '')
                        . ($isStore ? '' : '<form method="post" action="inventory.php"><input type="hidden" name="do" value="rosak_main">' . $hid . '<h4>Hantar ke ' . fe(FmParts::STORE_NAME) . '</h4>'
                            . '<label>Kuantiti<input name="qty" type="number" min="1" max="' . $qty . '" value="' . $qty . '" required></label><button type="submit" class="ghost">Hantar ke ' . fe(FmParts::STORE_NAME) . '</button></form>');
                    $act = $forms !== '' ? '<details class="fm-rosak-actin"><summary class="btn ghost">Tindakan</summary>' . $forms . '</details>' : '';
                }
                $codes[] = FmParts::branchCode((string) $br['branch_name']);
                $list .= '<div class="fm-rosak-brrow"><div class="fm-rosak-brhead"><span><b>' . fe(FmParts::branchCode((string) $br['branch_name'])) . '</b> <span class="muted">' . fe((string) $br['branch_name']) . '</span></span>'
                    . '<span class="fm-num fm-defect">' . $qty . '</span><span class="small">' . $reason . '</span></div>' . $act . '</div>';
            }
            $cnt = (int) $r['branch_count'];
            $branchCell = '<details class="fm-rosak-br" data-fm-rosak-title="' . fe((string) $r['name']) . ' · ' . $cnt . ' cawangan"><summary class="btn ghost">' . $cnt . ' cawangan</summary>' . $list . '</details>';
            $html .= '<tr><td data-label="Bil">' . $n . '</td>'
                . '<td data-label="Item"><a href="inventory.php?id=' . (int) $iid . '">' . fe((string) $r['name']) . '</a><br><span class="muted small">' . fe(implode(' · ', $meta)) . '</span></td>'
                . '<td data-label="Rosak" class="fm-num fm-defect">' . (int) $r['defect_qty'] . '</td><td data-label="Cawangan">' . $branchCell . '</td></tr>';
        }
        $html .= !$pg['rows'] ? '<tr><td colspan="4">Tiada stok rosak' . ((($f['q'] ?? '') !== '' || !empty($f['branch'])) ? ' dijumpai' : '') . '.</td></tr>' : '';
        $html .= '</tbody></table></div>';
        $keep = array_filter(['view' => 'rosak', 'q' => (string) ($f['q'] ?? ''), 'branch' => !empty($f['branch']) ? (string) (int) $f['branch'] : ''], static fn ($x) => $x !== '');
        $url = static fn (int $page): string => 'inventory.php?' . http_build_query($keep + ($page > 1 ? ['page' => $page] : []));
        $page = (int) $pg['page'];
        $pages = (int) $pg['pages'];
        $html .= '<nav class="fm-pager">' . ($page > 1 ? '<a class="btn ghost" href="' . fe($url($page - 1)) . '">&lsaquo; Sebelum</a>' : '<span class="btn ghost fm-off">&lsaquo; Sebelum</span>')
            . '<span class="muted small">Halaman ' . $page . ' dari ' . $pages . ' (' . (int) $pg['total'] . ' item)</span>'
            . ($page < $pages ? '<a class="btn ghost" href="' . fe($url($page + 1)) . '">Seterusnya &rsaquo;</a>' : '<span class="btn ghost fm-off">Seterusnya &rsaquo;</span>') . '</nav>';
        if ($canDefect) {
            $opts = '<option value="">Pilih cawangan</option>';
            foreach ($branches as $br) {
                $opts .= '<option value="' . (int) $br['id'] . '"' . ((string) $br['id'] === ($old['branch_id'] ?? '') ? ' selected' : '') . '>' . fe((string) $br['name']) . '</option>';
            }
            $html .= '<details class="panel fm-card fm-rosak-new"' . ($error !== '' && $old ? ' open' : '') . '><summary><strong>+ Catat rosak baharu</strong></summary>'
                . '<form method="post" action="inventory.php">' . self::hidden($csrf) . '<input type="hidden" name="do" value="rosak_new"><div class="fm-item-grid">'
                . '<label>Cawangan' . ($owner ? '<select name="branch_id" required>' . $opts . '</select>'
                    : '<input type="hidden" name="branch_id" value="' . (int) ($branches[0]['id'] ?? $user['branch_id'] ?? 0) . '"><input readonly value="' . fe((string) ($branches[0]['name'] ?? '')) . '">') . '</label>'
                . '<label>Kod / barcode item<input name="sku" maxlength="40" required value="' . $v('sku') . '"></label>'
                . '<label>Kuantiti rosak<input name="qty" type="number" min="1" max="100000" required value="' . $v('qty') . '"></label>'
                . '<label>Sebab' . $reasonSelect('reason', FmParts::DEFECT_REASONS, is_string($old['reason'] ?? null) ? $old['reason'] : '') . '</label>'
                . '<label class="fm-span2">Butiran (jika Lain-lain)<input name="other" maxlength="150" value="' . $v('other') . '"></label></div>'
                . '<p class="muted small">Unit rosak ditolak daripada stok tersedia dan tidak boleh dijual.</p><button type="submit">Simpan rosak</button></form></details>';
        }
        return $html . '</div>';
    }

    private static function supplierFields(array $v): string
    {
        return '<div class="fm-item-grid"><label>Nama supplier<input name="name" maxlength="80" required value="'.$v['name'].'"></label><label>Nama contact person<input name="contact_name" maxlength="80" value="'.$v['contact_name'].'"></label><label>No. telefon / WhatsApp<input name="phone" type="tel" maxlength="40" value="'.$v['phone'].'"></label><label>Emel<input name="email" type="email" maxlength="120" value="'.$v['email'].'"></label><label class="fm-span4">Alamat<textarea name="address" maxlength="255">'.$v['address'].'</textarea></label></div>';
    }

    /** Medan borang Pembelian / Perbelanjaan (tambah dan edit). */
    private static function expenseFields(array $bl, array $old, array $errors, DateTimeImmutable $now): string
    {
        $v = static fn (string $k): string => fe(is_string($old[$k] ?? null) ? $old[$k] : '');
        $err = static fn (string $k): string => isset($errors[$k]) ? '<span class="error">' . fe($errors[$k]) . '</span>' : '';
        $opts = static function (array $list, string $cur, string $blank = ''): string {
            $h = $blank !== '' ? '<option value="">' . fe($blank) . '</option>' : '';
            foreach ($list as $val => $label) { $val = (string) $val; $h .= '<option value="' . fe($val) . '"' . ($val === $cur ? ' selected' : '') . '>' . fe((string) $label) . '</option>'; }
            return $h;
        };
        $lst = static fn (array $a): array => array_combine($a, $a);
        $cur = static fn (string $k, string $d = ''): string => is_string($old[$k] ?? null) && $old[$k] !== '' ? $old[$k] : $d;
        return '<div class="fm-2">'
            . '<label>Jenis<select name="kind" required>' . $opts(FmExpenses::KINDS, $cur('kind', 'purchase')) . '</select>' . $err('kind') . '</label>'
            . '<label>Cawangan<select name="branch_id" required>' . $opts($bl, $cur('branch_id', count($bl) === 1 ? (string) array_key_first($bl) : ''), count($bl) === 1 ? '' : 'Pilih cawangan') . '</select>' . $err('branch_id') . '</label>'
            . '<label>Tarikh<input type="date" name="exp_date" value="' . fe($cur('exp_date', $now->format('Y-m-d'))) . '" required>' . $err('exp_date') . '</label>'
            . '<label>Masa<input type="time" name="exp_time" value="' . fe($cur('exp_time', $now->format('H:i'))) . '">' . $err('exp_time') . '</label>'
            . '<label>Kategori<select name="category" required data-fm-cat>' . $opts($lst(array_keys(FmExpenses::SUPPLIERS)), $cur('category'), 'Pilih kategori') . '</select>' . $err('category') . '</label>'
            . '<label>Pembekal<select name="supplier" data-fm-sup>' . self::expenseSuppliers($cur('category'), $cur('supplier')) . '</select>' . $err('supplier') . '</label>'
            . '<label>No. resit / rujukan / invois<input name="ref_no" maxlength="60" value="' . $v('ref_no') . '" placeholder="Contoh: INV-0012">' . $err('ref_no') . '</label>'
            . '<label>Harga (RM)<input name="amount" inputmode="decimal" maxlength="12" value="' . $v('amount') . '" placeholder="0.00" required>' . $err('amount') . '</label>'
            . '<label>Status<select name="status" required>' . $opts(FmExpenses::STATUSES, $cur('status', 'unpaid')) . '</select>' . $err('status') . '</label>'
            . '<label>Wang dari<select name="money_from">' . $opts($lst(FmExpenses::MONEY_FROM), $cur('money_from'), 'Pilih') . '</select>' . $err('money_from') . '</label>'
            . '<label>Cara bayaran<select name="pay_mode">' . $opts($lst(FmExpenses::PAY_MODES), $cur('pay_mode'), 'Pilih') . '</select>' . $err('pay_mode') . '</label></div>';
    }

    /** Pilihan pembekal untuk kategori semasa; fm.js menapis semula bila kategori ditukar (data-cat pada setiap option). */
    private static function expenseSuppliers(string $cat, string $cur): string
    {
        $h = '<option value="">' . ($cat === '' ? 'Pilih kategori dahulu' : 'Pilih pembekal') . '</option>';
        foreach (FmExpenses::SUPPLIERS as $c => $list) foreach ($list as $n) $h .= '<option value="' . fe($n) . '" data-cat="' . fe($c) . '"' . ($c === $cat ? '' : ' hidden') . ($c === $cat && $n === $cur ? ' selected' : '') . '>' . fe($n) . '</option>';
        return $h;
    }

    /** Status bayaran berwarna: Dibayar hijau, Belum bayar merah. */
    private static function expenseStatus(string $st): string
    {
        return '<span class="fm-exp-st fm-exp-st-' . ($st === 'paid' ? 'paid' : 'unpaid') . '">' . fe(FmExpenses::STATUSES[$st] ?? $st) . '</span>';
    }

    /** Bar penapis jadual (sama gaya bar penapis tiket): carian, cawangan, kategori, tarikh, Tapis. */
    private static function expenseFilter(array $branches, string $q, array $f): string
    {
        $bo = '<option value="0">Semua cawangan</option>';
        foreach ($branches as $b) if ((string) $b['name'] !== FmParts::STORE_NAME) $bo .= '<option value="' . (int) $b['id'] . '"' . ((int) ($f['branch'] ?? 0) === (int) $b['id'] ? ' selected' : '') . '>' . fe((string) $b['name']) . '</option>';
        $co = '<option value="">Semua kategori</option>';
        foreach (array_keys(FmExpenses::SUPPLIERS) as $c) $co .= '<option value="' . fe((string) $c) . '"' . (($f['category'] ?? '') === $c ? ' selected' : '') . '>' . fe((string) $c) . '</option>';
        $filtered = $q !== '' || ($f['branch'] ?? 0) || ($f['category'] ?? '') !== '' || ($f['from'] ?? '') !== '' || ($f['to'] ?? '') !== '';
        return '<form method="get" action="inventory.php" class="panel fm-card fm-paid-filter fm-sp-filter fm-board-filter fm-exp-filter" data-fm-auto><input type="hidden" name="view" value="expense_new">'
            . '<div class="fm-paid-grid"><label class="fm-paid-q">Cari<input type="search" name="q" maxlength="80" value="' . fe($q) . '" placeholder="Resit / pembekal"></label>'
            . '<label>Cawangan<select name="branch">' . $bo . '</select></label><label>Kategori<select name="category">' . $co . '</select></label>'
            . '<label>Dari<input type="date" name="from" value="' . fe((string) ($f['from'] ?? '')) . '"></label><label>Hingga<input type="date" name="to" value="' . fe((string) ($f['to'] ?? '')) . '"></label></div>'
            . '<button type="submit" class="ghost">Tapis</button>' . ($filtered ? ' <a class="btn ghost" href="inventory.php?view=expense_new">Reset</a>' : '') . '</form>';
    }

    /** Butang nombor halaman bulat dengan ellipsis. */
    private static function roundPager(int $page, int $pages, callable $url): string
    {
        if ($pages <= 1) return '';
        $h = '<nav class="fm-rpager" aria-label="Halaman">' . ($page > 1 ? '<a class="fm-rp" href="' . fe($url($page - 1)) . '" aria-label="Sebelum">&lsaquo;</a>' : '<span class="fm-rp fm-rp-off">&lsaquo;</span>');
        $last = 0;
        foreach (range(1, $pages) as $n) {
            if (!($n <= 2 || $n > $pages - 2 || abs($n - $page) <= 1)) continue;
            if ($last && $n - $last > 1) $h .= '<span class="fm-rp fm-rp-gap">&hellip;</span>';
            $h .= $n === $page ? '<span class="fm-rp fm-rp-on" aria-current="page">' . $n . '</span>' : '<a class="fm-rp" href="' . fe($url($n)) . '">' . $n . '</a>';
            $last = $n;
        }
        return $h . ($page < $pages ? '<a class="fm-rp" href="' . fe($url($page + 1)) . '" aria-label="Seterusnya">&rsaquo;</a>' : '<span class="fm-rp fm-rp-off">&rsaquo;</span>') . '</nav>';
    }

    /** V2.176 Senarai Payment Voucher yang sudah disimpan. */
    public static function pvList(array $pg, string $q): string
    {
        $rows = '';
        $i = ((int) $pg['page'] - 1) * FmExpenses::UNPAID_PER_PAGE;
        foreach ($pg['rows'] as $r) {
            $i++;
            $rows .= '<tr><td>' . $i . '</td><td><strong class="fm-exp-haspv">' . fe((string) $r['pv_no']) . '</strong></td><td>' . fe(date('d/m/Y', strtotime((string) $r['exp_date']))) . '</td><td>' . fe((string) $r['branch_name']) . '</td><td>' . fe($r['supplier'] !== '' ? (string) $r['supplier'] : '-') . '</td><td>' . fe(trim((string) $r['ref_no'] . ' ' . (string) $r['category'])) . '</td><td>' . fe((string) $r['pay_mode'] !== '' ? (string) $r['pay_mode'] : '-') . '</td><td class="fm-num"><strong>' . self::m((int) $r['amount_sen']) . '</strong></td><td><a class="btn ghost" href="inventory.php?view=pv_new&amp;from=' . (int) $r['id'] . '">Buka / cetak</a></td></tr>';
        }
        $mn = ['Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
        $ym = explode('-', (string) $pg['month']);
        $title = $mn[(int) $ym[1] - 1] . ' ' . $ym[0];
        $mu = static fn (string $m): string => 'inventory.php?' . http_build_query(array_filter(['view' => 'pv_list', 'q' => $q, 'month' => $m], static fn ($x) => $x !== ''));
        $url = static fn (int $n): string => 'inventory.php?' . http_build_query(array_filter(['view' => 'pv_list', 'q' => $q, 'month' => $pg['month'], 'page' => $n > 1 ? $n : null], static fn ($x) => $x !== null && $x !== ''));
        return '<div class="row"><h2>Payment Voucher</h2><span class="fm-exp-top"><a class="fm-back" href="inventory.php?view=expense_new">&larr; Senarai rekod</a><a class="btn fm-exp-add" href="inventory.php?view=pv_new">+ PV baharu</a></span></div>'
            . '<form method="get" action="inventory.php" class="panel fm-card fm-paid-filter fm-sp-filter fm-board-filter fm-exp-filter" data-fm-auto><input type="hidden" name="view" value="pv_list"><input type="hidden" name="month" value="' . fe((string) $pg['month']) . '"><div class="fm-paid-grid"><label class="fm-paid-q">Cari<input type="search" name="q" maxlength="80" value="' . fe($q) . '" placeholder="No. PV / pembekal / rujukan"></label></div><button type="submit" class="ghost">Cari</button>' . ($q !== '' ? ' <a class="btn ghost" href="inventory.php?view=pv_list">Reset</a>' : '') . '</form>'
            . '<section class="panel fm-card fm-exp-unpaid"><div class="fm-exp-month"><a class="fm-rp" href="' . fe($mu((string) $pg['prev'])) . '" aria-label="Bulan sebelum">&larr;</a><strong>Senarai Payment Voucher &middot; ' . fe($title) . '</strong><a class="fm-rp" href="' . fe($mu((string) $pg['next'])) . '" aria-label="Bulan seterusnya">&rarr;</a></div><div class="fm-section-head"><h3>PV disimpan</h3><span class="muted small">' . (int) $pg['total'] . ' PV &middot; ' . self::m((int) $pg['sum_sen']) . '</span></div><div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>No</th><th>No. PV</th><th>Tarikh</th><th>Cawangan</th><th>Bayar kepada</th><th>Untuk</th><th>Cara bayaran</th><th>Jumlah</th><th>Tindakan</th></tr></thead><tbody>' . ($rows ?: '<tr><td colspan="9">Tiada PV disimpan bulan ini. Buka butang PV pada rekod, kemudian tekan Simpan PV.</td></tr>') . '</tbody></table></div>' . self::roundPager((int) $pg['page'], (int) $pg['pages'], $url) . '</section>';
    }

    /** V2.175 Senarai belum bayar sebulan (gaya sistem lama): anak panah tukar bulan, 10/halaman, nombor halaman bulat. */
    public static function expenseUnpaid(array $pg, string $csrf = '', bool $canPay = false, string $msg = '', string $ok = ''): string
    {
        $mn = ['Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
        $ym = explode('-', (string) $pg['month']);
        $title = $mn[(int) $ym[1] - 1] . ' ' . $ym[0];
        $u = static fn (string $m, int $n = 1): string => 'inventory.php?' . http_build_query(['view' => 'expense_unpaid', 'month' => $m] + ($n > 1 ? ['page' => $n] : []));
        $rows = '';
        $i = ((int) $pg['page'] - 1) * FmExpenses::UNPAID_PER_PAGE;
        foreach ($pg['rows'] as $r) {
            $i++;
            $t = (string) ($r['exp_time'] ?? '');
            $rows .= '<tr>' . ($canPay ? '<td><input type="checkbox" name="ids[]" value="' . (int) $r['id'] . '" data-sen="' . (int) $r['amount_sen'] . '" form="fm-ex-bulk" aria-label="Pilih ' . fe((string) $r['ref_no']) . '"></td>' : '') . '<td>' . $i . '</td><td>' . fe(date('d/m/Y', strtotime((string) $r['exp_date']))) . '</td><td>' . fe($t !== '' ? substr($t, 0, 5) : '-') . '</td><td>' . fe($r['ref_no'] !== '' ? (string) $r['ref_no'] : '-') . '</td><td>' . fe(FmExpenses::KINDS[$r['kind']] ?? '') . '</td><td>' . fe((string) $r['branch_name']) . '</td><td class="fm-num">' . self::m((int) $r['amount_sen']) . '</td><td>' . self::expenseStatus('unpaid') . '</td><td>' . fe((string) $r['money_from'] !== '' ? (string) $r['money_from'] : '-') . '</td><td>' . fe((string) $r['category']) . '</td><td>' . fe((string) $r['pay_mode'] !== '' ? (string) $r['pay_mode'] : '-') . '</td><td>' . fe($r['supplier'] !== '' ? (string) $r['supplier'] : '-') . '</td><td>' . fe((string) $r['note']) . '</td></tr>';
        }
        $page = (int) $pg['page']; $pages = (int) $pg['pages'];
        $pager = self::roundPager($page, $pages, static fn (int $n): string => $u((string) $pg['month'], $n));
        $from = (int) $pg['total'] === 0 ? 0 : ($page - 1) * FmExpenses::UNPAID_PER_PAGE + 1;
        $to = min((int) $pg['total'], $page * FmExpenses::UNPAID_PER_PAGE);
        return '<div class="row"><h2>Belum bayar</h2><a class="fm-back" href="inventory.php?view=expense_new">&larr; Senarai rekod</a></div>'
            . '<section class="panel fm-card fm-exp-unpaid"><div class="fm-exp-month"><a class="fm-rp" href="' . fe($u((string) $pg['prev'])) . '" aria-label="Bulan sebelum">&larr;</a><strong>Senarai Pembelian &amp; Perbelanjaan Belum Bayar &middot; ' . fe($title) . '</strong><a class="fm-rp" href="' . fe($u((string) $pg['next'])) . '" aria-label="Bulan seterusnya">&rarr;</a></div>'
            . '' . ($ok !== '' ? '<p class="fm-notice" role="status">' . fe($ok) . '</p>' : '') . ($msg !== '' ? '<p class="error" role="alert">' . fe($msg) . '</p>' : '') . ($canPay ? '<div class="fm-exp-bulkbar"><button type="submit" form="fm-ex-bulk" class="fm-exp-bulkbtn">Tandakan dibayar</button><span class="muted small" data-fm-count hidden></span></div>' : '') . '<div class="fm-table-wrap"><table class="fm-list"><thead><tr>' . ($canPay ? '<th><input type="checkbox" data-fm-all="ids[]" aria-label="Pilih semua"></th>' : '') . '<th>No</th><th>Tarikh</th><th>Masa</th><th>Rujukan</th><th>Jenis</th><th>Cawangan</th><th>Harga</th><th>Status</th><th>Wang dari</th><th>Kategori</th><th>Cara bayaran</th><th>Pembekal</th><th>Catatan</th></tr></thead><tbody>' . ($rows ?: '<tr><td colspan="' . ($canPay ? 14 : 13) . '">Tiada rekod belum bayar bulan ini.</td></tr>') . '</tbody></table></div>'
            . '<div class="fm-exp-foot"><span class="muted small">Menunjukkan ' . $from . ' hingga ' . $to . ' daripada ' . (int) $pg['total'] . ' rekod &middot; ' . self::m((int) $pg['sum_sen']) . '</span></div>' . $pager . ($canPay ? '<form id="fm-ex-bulk" method="post" action="inventory.php">' . self::hidden($csrf) . '<input type="hidden" name="do" value="expense_paymany"><input type="hidden" name="back" value="' . fe($u((string) $pg['month'], (int) $pg['page'])) . '"></form>' : '') . '</section>';
    }

    /** V2.173 Borang Payment Voucher (kiri) + pratonton output (kanan), kemas kini langsung melalui fm.js. Tidak disimpan. */
    public static function voucherForm(array $v, array $branches, string $branch, string $csrf = '', int $fromId = 0, string $msg = '', bool $saved = false): string
    {
        $g = static fn (string $k): string => is_string($v[$k] ?? null) ? $v[$k] : '';
        $in = static fn (string $k, string $label, string $extra = ''): string => '<label>' . fe($label) . '<input name="' . $k . '" data-fm-pv-in="' . $k . '" maxlength="120" value="' . fe($v[$k] ?? '') . '"' . $extra . '></label>';
        $acc = ''; foreach (FmExpenses::PAY_MODES as $m) $acc .= '<option value="' . fe($m) . '"' . ($g('account') === $m ? ' selected' : '') . '>' . fe($m) . '</option>';
        $bo = ''; foreach ($branches as $b) if ((string) $b['name'] !== FmParts::STORE_NAME) $bo .= '<option value="' . fe((string) $b['name']) . '"' . ($branch === (string) $b['name'] ? ' selected' : '') . '>' . fe((string) $b['name']) . '</option>';
        $form = '<section class="panel fm-card fm-pv-form"><div class="fm-section-head"><h3>Form</h3></div><form method="post" action="inventory.php" autocomplete="off">' . ($fromId > 0 ? self::hidden($csrf) . '<input type="hidden" name="do" value="expense_pv">' : '') . ($saved ? '<p class="fm-notice" role="status">PV disimpan.</p>' : '') . ($msg !== '' ? '<p class="error" role="alert">' . fe($msg) . '</p>' : '') . '<div class="fm-2">'
            . $in('pv_no', 'PV No', ' placeholder="PV Number"')
            . '<label>Date<input type="date" name="date" data-fm-pv-in="date" value="' . fe($g('date')) . '"></label>'
            . $in('account_no', 'Account No', ' placeholder="Account No"')
            . '<label>Account<select name="account" data-fm-pv-in="account"><option value="">Pilih</option>' . $acc . '</select></label>'
            . $in('pay_to', 'Pay to') . $in('pay_for', 'Pay for') . $in('cheque_no', 'Cheque No', ' placeholder="Cheque No"')
            . '<label>Amount (RM)<input name="amount" data-fm-pv-in="amount" data-fm-words inputmode="decimal" maxlength="12" value="' . fe($g('amount')) . '" placeholder="0.00"></label>'
            . '<label>Branch<select name="branch" data-fm-pv-in="branch"><option value="">Pilih</option>' . $bo . '</select></label></div>'
            . '<label>The sum of Ringgit Malaysia<textarea name="words" data-fm-pv-in="words" rows="2" maxlength="200">' . fe($g('words')) . '</textarea></label>'
            . '<label>Notes<textarea name="notes" data-fm-pv-in="notes" rows="2" maxlength="300">' . fe($g('notes')) . '</textarea></label>'
            . ($fromId > 0 ? '<input type="hidden" name="id" value="' . $fromId . '">' : '')
            . '<div class="fm-pv-btns"><button type="button" data-fm-print hidden>Cetak</button>' . ($fromId > 0 ? '<button type="submit" formmethod="post" formaction="inventory.php" class="ghost">Simpan PV</button>' : '') . '</div>'
            . ($fromId > 0 ? '<p class="muted small">Simpan PV menandakan rekod ini sudah ada voucher (nombor BLJ bertukar purple di senarai).</p>' : '<p class="muted small">PV ini hanya dicetak. Untuk simpan, buka dari butang PV pada rekod.</p>')
            . '</form></section>';
        $d = $g('date') !== '' && ($t = strtotime($g('date'))) ? date('d/m/Y', $t) : '';
        $row = static fn (string $k, string $label, string $val): string => '<div class="fm-pv-row"><dt>' . fe($label) . '</dt><dd data-fm-pv-out="' . $k . '">' . fe($val !== '' ? $val : '-') . '</dd></div>';
        $amt = $g('amount') !== '' && ($sen = FmExpenses::senFrom($g('amount'))) !== null ? 'RM ' . number_format($sen / 100, 2) : 'RM 0.00';
        $prev = '<article class="fm-rec fm-pv fm-pv-preview"><header class="fm-pv-head"><img src="dashboard.php?logo=1" alt="Fix Mobile" width="106" height="102"><dl class="fm-pv-meta"><div><dt>PV No</dt><dd data-fm-pv-out="pv_no">' . fe($g('pv_no')) . '</dd></div><div><dt>Date</dt><dd data-fm-pv-out="date">' . fe($d) . '</dd></div><div><dt>Branch</dt><dd data-fm-pv-out="branch">' . fe($branch) . '</dd></div></dl></header>'
            . '<h2>PAYMENT VOUCHER</h2><dl class="fm-pv-body">' . $row('account_no', 'Account No', $g('account_no')) . $row('account', 'Account', $g('account')) . $row('pay_to', 'Pay to', $g('pay_to')) . $row('pay_for', 'Pay for', $g('pay_for')) . $row('cheque_no', 'Cheque No', $g('cheque_no')) . $row('amount', 'Amount', $amt) . $row('words', 'The sum of Ringgit Malaysia', $g('words')) . $row('notes', 'Notes', $g('notes')) . '</dl>'
            . '<div class="fm-pv-sign"><div><span class="fm-pv-line"></span><b>Received by:</b><p>Name:</p><p>Date:</p></div><div><span class="fm-pv-line"></span><b>Approved by:</b><p>Name:</p><p>Date:</p></div></div></article>';
        return '<div class="row"><h2>Payment Voucher</h2><a class="fm-back" href="inventory.php?view=expense_new">&larr; Senarai rekod</a></div><div class="fm-pv-wrap" data-fm-pv>' . $form . $prev . '</div>';
    }

    /** V2.160 Pembelian / Perbelanjaan: borang di kiri, rekod terkini di kanan. */
    public static function expenses(string $csrf, array $branches, array $suppliers, array $pg, array $old = [], array $errors = [], string $q = '', bool $saved = false, bool $isOwner = false, string $mode = 'both', array $f = [], array $stats = [], string $notice = '', string $back = 'inventory.php?view=expense_new'): string
    {
        $v = static fn (string $k): string => fe(is_string($old[$k] ?? null) ? $old[$k] : '');
        $err = static fn (string $k): string => isset($errors[$k]) ? '<span class="error">' . fe($errors[$k]) . '</span>' : '';
        $opts = static function (array $list, string $cur, string $blank = ''): string {
            $h = $blank !== '' ? '<option value="">' . fe($blank) . '</option>' : '';
            foreach ($list as $val => $label) { $val = (string) $val; $h .= '<option value="' . fe($val) . '"' . ($val === $cur ? ' selected' : '') . '>' . fe((string) $label) . '</option>'; }
            return $h;
        };
        $bl = []; foreach ($branches as $b) if ((string) $b['name'] !== FmParts::STORE_NAME) $bl[(string) $b['id']] = (string) $b['name']; // Stor Utama bukan cawangan jualan/belanja
        $lst = static fn (array $a): array => array_combine($a, $a);
        $cur = fn (string $k, string $d = ''): string => is_string($old[$k] ?? null) && $old[$k] !== '' ? $old[$k] : $d;
        $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur'));
        $form = '<section class="panel fm-card fm-exp-form"><div class="fm-section-head"><h3>Borang baharu</h3></div>'
            . ($saved ? '<p class="fm-notice" role="status">Rekod disimpan.</p>' : '')
            . ($errors ? '<p class="error" role="alert">Semak medan bertanda merah.</p>' : '')
            . '<form method="post" action="inventory.php" enctype="multipart/form-data">' . self::hidden($csrf) . '<input type="hidden" name="do" value="expense_create">'
            . self::expenseFields($bl, $old, $errors, $now)
            . '<label>&#128206; Muat naik resit (pilihan)<input type="file" name="receipt" accept=".jpg,.jpeg,.png,.webp,.pdf,image/*,application/pdf">' . $err('receipt') . '<span class="muted small">JPG, PNG, WEBP atau PDF, maks 5 MB.</span></label>'
            . '<label>Catatan<textarea name="note" rows="3" maxlength="500" placeholder="Catatan ringkas">' . $v('note') . '</textarea></label>'
            . '<p class="muted small">Wang dari dan cara bayaran wajib jika status Dibayar. Rekod ini tidak menambah stok; guna Tambah Stok untuk terima barang.</p>'
            . '<button type="submit">Hantar</button></form></section>';
        $rows = '';
        foreach ($pg['rows'] as $r) {
            $rows .= '<tr><td><strong>' . fe(FmExpenses::no($r)) . '</strong><span class="muted small">' . fe(date('d/m/Y', strtotime((string) $r['exp_date']))) . ' · ' . fe($isOwner ? (string) $r['branch_name'] : (FmExpenses::KINDS[$r['kind']] ?? '')) . '</span></td>'
                . '<td>' . fe((string) $r['category']) . '<span class="muted small">' . fe($r['supplier'] !== '' ? (string) $r['supplier'] : '-') . ($r['ref_no'] !== '' ? ' · ' . fe((string) $r['ref_no']) : '') . ($r['receipt'] ? ' · <a href="inventory.php?expense_file=' . (int) $r['id'] . '" target="_blank" rel="noopener">&#128206; resit</a>' : '') . '</span></td>'
                . '<td class="fm-num"><strong>' . self::m((int) $r['amount_sen']) . '</strong>' . self::expenseStatus((string) $r['status']) . '</td></tr>';
        }
        $dialogs = '';
        if ($mode === 'list') {
            $rows = '';
            $bk = '<input type="hidden" name="back" value="' . fe($back) . '">';
            foreach ($pg['rows'] as $r) {
                $id = (int) $r['id'];
                $rows .= '<tr><td><strong' . ((string) ($r['pv_no'] ?? '') !== '' ? ' class="fm-exp-haspv" title="PV: ' . fe((string) $r['pv_no']) . '"' : '') . '>' . fe(FmExpenses::no($r)) . '</strong></td><td>' . fe(date('d/m/Y', strtotime((string) $r['exp_date']))) . '</td><td>' . fe((string) $r['branch_name']) . '</td><td>' . fe(FmExpenses::KINDS[$r['kind']] ?? '') . '</td><td>' . fe((string) $r['category']) . '</td><td>' . fe($r['supplier'] !== '' ? (string) $r['supplier'] : '-') . '</td>'
                    . '<td>' . fe($r['ref_no'] !== '' ? (string) $r['ref_no'] : '-') . ($r['receipt'] ? ' <a href="inventory.php?expense_file=' . $id . '" target="_blank" rel="noopener" title="Buka resit">&#128206;</a>' : '') . '</td>'
                    . '<td>' . self::expenseStatus((string) $r['status']) . '</td><td class="fm-num"><strong>' . self::m((int) $r['amount_sen']) . '</strong></td>'
                    . '<td><div class="fm-acts fm-exp-acts"><a class="fm-act fm-exp-pv" href="inventory.php?view=pv_new&amp;from=' . $id . '" title="Jana Payment Voucher" aria-label="Jana Payment Voucher">PV</a><button type="button" class="fm-act fm-exp-up" data-fm-open="ex-up-' . $id . '" title="Muat naik resit" aria-label="Muat naik resit">&#8679;</button>'
                    . ($r['status'] === 'unpaid' ? '<form method="post" action="inventory.php" class="fm-exp-payform">' . self::hidden($csrf) . '<input type="hidden" name="do" value="expense_pay"><input type="hidden" name="id" value="' . $id . '">' . $bk . '<button type="submit" class="fm-act fm-act-pay" title="Tandakan dibayar" aria-label="Tandakan dibayar">RM</button></form>' : '')
                    . '<button type="button" class="fm-act fm-act-edit" data-fm-open="ex-ed-' . $id . '" title="Edit" aria-label="Edit">&#9998;</button>'
                    . '<button type="button" class="fm-act fm-act-del" data-fm-open="ex-del-' . $id . '" title="Padam" aria-label="Padam">&#10005;</button></div></td></tr>';
                $head = static fn (string $t): string => '<div class="fm-section-head"><h3>' . fe($t) . ' · ' . fe(FmExpenses::no($r)) . '</h3><button type="button" class="ghost" data-fm-close>Tutup</button></div>';
                $open = static fn (string $k, string $enc = ''): string => '<dialog id="ex-' . $k . '-' . $id . '" class="fm-modal fm-rc-modal">';
                $form = static fn (string $do, string $inner, string $enc = ''): string => '<form method="post" action="inventory.php"' . ($enc ? ' enctype="multipart/form-data"' : '') . '>' . self::hidden($csrf) . '<input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="id" value="' . $id . '">' . $bk . $inner . '</form>';
                $dialogs .= $open('up') . $head('Resit') . $form('expense_receipt', '<label>Pilih fail resit (JPG, PNG, WEBP, PDF, maks 5 MB)<input type="file" name="receipt" accept=".jpg,.jpeg,.png,.webp,.pdf,image/*,application/pdf" required></label>' . ($r['receipt'] ? '<p class="muted small">Resit lama akan diganti.</p>' : '') . '<button type="submit">Simpan resit</button>', 'm') . '</dialog>';
                $ov = ['kind' => (string) $r['kind'], 'branch_id' => (string) $r['branch_id'], 'exp_date' => (string) $r['exp_date'], 'exp_time' => substr((string) ($r['exp_time'] ?? ''), 0, 5), 'category' => (string) $r['category'], 'supplier' => (string) $r['supplier'], 'ref_no' => (string) $r['ref_no'], 'amount' => number_format(((int) $r['amount_sen']) / 100, 2, '.', ''), 'status' => (string) $r['status'], 'money_from' => (string) $r['money_from'], 'pay_mode' => (string) $r['pay_mode'], 'note' => (string) $r['note']];
                $dialogs .= $open('ed') . $head('Edit') . $form('expense_edit', self::expenseFields($bl, $ov, [], $now) . '<label>Resit baharu (pilihan)<input type="file" name="receipt" accept=".jpg,.jpeg,.png,.webp,.pdf,image/*,application/pdf"></label><label>Catatan<textarea name="note" rows="2" maxlength="500">' . fe($ov['note']) . '</textarea></label><button type="submit">Simpan perubahan</button>', 'm') . '</dialog>';
                $dialogs .= $open('del') . $head('Padam rekod') . $form('expense_delete', '<p>Padam rekod <strong>' . fe(FmExpenses::no($r)) . '</strong> (' . self::m((int) $r['amount_sen']) . ')? Rekod akan disembunyikan daripada senarai dan statistik.</p><button type="submit" class="danger">Ya, padam</button>') . '</dialog>';
            }
        }
        $page = (int) $pg['page']; $pages = (int) $pg['pages'];
        $url = static fn (int $n): string => 'inventory.php?' . http_build_query(array_filter(['view' => 'expense_new', 'q' => $q, 'branch' => ($f['branch'] ?? 0) ?: null, 'category' => $f['category'] ?? '', 'from' => $f['from'] ?? '', 'to' => $f['to'] ?? '', 'page' => $n > 1 ? $n : null], static fn ($x) => $x !== null && $x !== ''));
        $oldsearch = '<form method="get" action="inventory.php" data-fm-auto><input type="hidden" name="view" value="expense_new"><label>Cari<input type="search" name="q" maxlength="80" value="' . fe($q) . '" placeholder="Resit, pembekal, kategori, catatan"></label></form>';
        $list = '<section class="panel fm-card fm-exp-list"><div class="fm-section-head"><h3>Rekod terkini</h3><span class="muted small">' . (int) $pg['total'] . ' rekod · ' . self::m((int) $pg['sum_sen']) . '</span></div>'
            . ($mode === 'list' ? '' : $oldsearch)
            . ($mode === 'list' ? '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>No.</th><th>Tarikh</th><th>Cawangan</th><th>Jenis</th><th>Kategori</th><th>Pembekal</th><th>Rujukan</th><th>Status</th><th>Jumlah</th><th>Tindakan</th></tr></thead><tbody>' . ($rows ?: '<tr><td colspan="10">Tiada rekod.</td></tr>') . '</tbody></table></div>' : '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>No.</th><th>Butiran</th><th>Jumlah</th></tr></thead><tbody>' . ($rows ?: '<tr><td colspan="3">Tiada rekod.</td></tr>') . '</tbody></table></div>')
            . ($pages > 1 ? '<nav class="fm-pager">' . ($page > 1 ? '<a class="btn ghost" href="' . fe($url($page - 1)) . '">&lsaquo; Sebelum</a>' : '<span class="btn ghost fm-off">&lsaquo; Sebelum</span>') . '<span class="muted small">Halaman ' . $page . ' / ' . $pages . '</span>' . ($page < $pages ? '<a class="btn ghost" href="' . fe($url($page + 1)) . '">Seterusnya &rsaquo;</a>' : '<span class="btn ghost fm-off">Seterusnya &rsaquo;</span>') . '</nav>' : '')
            . '</section>';
        if ($mode === 'list') {
            $st = static function (string $title, array $d): string {
                $p = (int) ($d['purchase'] ?? 0); $e = (int) ($d['expense'] ?? 0);
                return '<h4>' . fe($title) . '</h4><div class="fm-exp-stat"><div class="fm-exp-sr"><span>Pembelian</span><span>' . self::m($p) . '</span></div><div class="fm-exp-sr"><span>Perbelanjaan</span><span>' . self::m($e) . '</span></div><div class="fm-exp-sr fm-exp-stot"><span>Jumlah</span><strong>' . self::m($p + $e) . '</strong></div></div>';
            };
            $aside = '<aside class="panel fm-card fm-exp-stats"><div class="fm-section-head"><h3>Statistik jenis</h3></div>' . $st('Harian (hari ini)', $stats['day'] ?? []) . $st('Bulanan (bulan ini)', $stats['month'] ?? []) . '</aside>';
            return '<div class="row"><h2>Pembelian / Perbelanjaan</h2><span class="fm-exp-top"><a class="btn fm-exp-add" href="inventory.php?view=expense_add">+ Tambah</a></span></div>' . ($saved ? '<p class="fm-notice" role="status">Rekod dikemas kini.</p>' : '') . ($notice !== '' ? '<p class="error" role="alert">' . fe($notice) . '</p>' : '') . self::expenseFilter($branches, $q, $f) . '<div class="fm-exp-wrap"><div class="fm-exp fm-exp-one">' . $list . '</div>' . $aside . '</div>' . $dialogs;
        }
        if ($mode === 'form') return '<div class="row"><h2>Tambah Pembelian / Perbelanjaan</h2><a class="fm-back" href="inventory.php?view=expense_new">&larr; Senarai rekod</a></div><div class="fm-exp fm-exp-one fm-exp-formonly">' . $form . '</div>';
        return '<div class="row"><h2>Pembelian / Perbelanjaan</h2></div><div class="fm-exp">' . $form . $list . '</div>';
    }

    public static function supplierForm(string $csrf,array $pg,array $old=[],string $error='',string $q=''): string
    {
        $rows=$pg['rows'];
        $v=static function(array $src,string $k):string{ return fe(is_string($src[$k]??null)?$src[$k]:''); };
        $f=[]; foreach(['name','contact_name','phone','email','address'] as $k) $f[$k]=$v($old,$k);
        $add='<details class="panel fm-card"'.($error!==''?' open':'').'><summary><strong>+ Tambah supplier baru</strong></summary><form method="post" action="inventory.php">'.self::hidden($csrf).'<input type="hidden" name="do" value="supplier_create">'.self::supplierFields($f).'<button type="submit">Simpan Supplier</button></form></details>';
        $html='<div class="fm-supplier-page"><div class="row"><h2>Supplier ('.(int)$pg['total'].')</h2><a class="fm-back" href="inventory.php?view=purchase_new">Kembali ke Tambah Stok</a></div>'
            .($error!==''?'<p class="error" role="alert">'.fe($error).'</p>':'')
            .'<form method="get" action="inventory.php" class="panel fm-card" data-fm-auto><input type="hidden" name="view" value="supplier_new"><div class="fm-item-grid"><label class="fm-span2">Cari supplier<input type="search" name="sq" maxlength="80" placeholder="Nama, contact, telefon, emel atau alamat" value="'.fe($q).'"></label></div><button type="submit">Cari</button>'.($q!==''?' <a href="inventory.php?view=supplier_new">Reset</a>':'').'</form>'
            .'<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Nama supplier</th><th>Contact person</th><th>Telefon</th><th>Emel</th><th>Alamat</th><th>Tindakan</th></tr></thead><tbody>';
        foreach($rows as $r) $html.='<tr><td>'.fe($r['name']).'</td><td>'.fe($r['contact_name']).'</td><td>'.fe($r['phone']).'</td><td>'.fe($r['email']).'</td><td class="fm-sup-addr" title="'.fe($r['address']).'">'.fe($r['address']).'</td><td><a href="inventory.php?view=supplier_edit&amp;sid='.(int)$r['id'].'">Ubah</a></td></tr>';
        return $html.(!$rows?'<tr><td colspan="6">Tiada supplier'.($q!==''?' dijumpai':' berdaftar').'.</td></tr>':'').'</tbody></table></div><p class="muted small">Menukar nama tidak mengubah invois yang sudah direkodkan.</p>'.self::supplierPager($pg,$q).$add.'</div>';
    }

    private static function supplierPager(array $pg,string $q): string
    {
        $page=(int)$pg['page'];$pages=(int)$pg['pages'];
        $url=static fn(int $n):string=>'inventory.php?'.http_build_query(array_filter(['view'=>'supplier_new','sq'=>$q,'page'=>$n>1?$n:null],static fn($x)=>$x!==null&&$x!==''));
        return '<nav class="fm-pager">'.($page>1?'<a class="btn ghost" href="'.fe($url($page-1)).'">&lsaquo; Sebelum</a>':'<span class="btn ghost fm-off">&lsaquo; Sebelum</span>')
            .'<span class="muted small">Halaman '.$page.' dari '.$pages.' ('.(int)$pg['total'].' supplier)</span>'
            .($page<$pages?'<a class="btn ghost" href="'.fe($url($page+1)).'">Seterusnya &rsaquo;</a>':'<span class="btn ghost fm-off">Seterusnya &rsaquo;</span>').'</nav>';
    }

    public static function supplierEdit(string $csrf,array $row,string $error=''): string
    {
        $f=[]; foreach(['name','contact_name','phone','email','address'] as $k) $f[$k]=fe(is_string($row[$k]??null)?$row[$k]:'');
        return '<div class="row"><h2>Ubah supplier</h2><a class="fm-back" href="inventory.php?view=supplier_new">Kembali ke senarai supplier</a></div>'
            .($error!==''?'<p class="error" role="alert">'.fe($error).'</p>':'')
            .'<form class="panel fm-card" method="post" action="inventory.php">'.self::hidden($csrf).'<input type="hidden" name="do" value="supplier_update"><input type="hidden" name="id" value="'.(int)$row['id'].'">'.self::supplierFields($f).'<button type="submit">Simpan perubahan</button></form>'
            .'<p class="muted small">Menukar nama tidak mengubah invois yang sudah direkodkan.</p>';
    }

    public static function purchaseNew(string $csrf,array $branches,array $old=[],array $lines=[],array $results=[],string $error='',bool $owner=false,array $supplierNames=[],bool $costing=false,array $plan=[],string $defmode='last'): string
    {
        $v=static fn(string $k):string=>fe(is_string($old[$k]??null)?$old[$k]:'');
        $branch=(int)($old['branch_id']??(count($branches)===1?$branches[0]['id']:0));
        $options=[0=>'Pilih cawangan'];
        foreach($branches as $b) $options[(int)$b['id']]=$b['name'];
        $branchField=$owner?self::select('branch_id',$options,(string)$branch,'required')
            :'<input type="hidden" name="branch_id" value="'.(int)($branches[0]['id']??0).'"><input readonly value="'.fe((string)($branches[0]['name']??'Tiada cawangan aktif')).'">';
        if(!isset(FmPurchases::COST_MODES[$defmode])) $defmode='last';
        $modeOpts=static function(string $sel):string{
            $o='<option value=""'.($sel===''?' selected':'').'>Ikut mod atas</option>';
            foreach(FmPurchases::COST_MODES as $k=>$t) $o.='<option value="'.$k.'"'.($sel===$k?' selected':'').'>'.fe($t).'</option>';
            return $o;
        };
        $row=static function(array $r)use($costing,$modeOpts):string {
            $x=static fn(string $k):string=>fe(is_string($r[$k]??null)?$r[$k]:'');
            $extra=$costing?'<td><input name="cost[]" inputmode="decimal" maxlength="10" value="'.$x('cost').'" placeholder="Kos/unit RM" data-fm-purchase-cost></td><td><select name="mode[]">'.$modeOpts(is_string($r['mode']??null)?$r['mode']:'').'</select></td>':'';
            return '<tr data-fm-purchase-row><td><input name="sku[]" maxlength="40" value="'.$x('sku').'" placeholder="Kod item" data-fm-purchase-sku></td><td><input name="qty[]" type="number" min="1" max="100000" value="'.$x('qty').'" data-fm-purchase-qty></td>'.$extra.'<td><button type="button" class="ghost fm-purchase-remove" data-fm-purchase-remove aria-label="Buang item">×</button></td></tr>';
        };
        $chosen=is_string($old['supplier']??null)?trim($old['supplier']):'';
        $names=array_map('strval',$supplierNames);
        if($chosen!==''&&!in_array($chosen,$names,true)) $names[]=$chosen;
        $supplierOptions='<option value="">Pilih supplier</option>';
        foreach($names as $name) $supplierOptions.='<option value="'.fe($name).'"'.($name===$chosen?' selected':'').'>'.fe($name).'</option>';
        $html='<div class="row"><h2>Tambah Stok daripada Invoice Supplier</h2><a class="fm-back" href="inventory.php?view=stock_history">Kembali</a></div>'.($error!==''?'<p class="error" role="alert">'.fe($error).'</p>':'')
            .'<form method="post" action="inventory.php" class="panel fm-card fm-purchase-fit" data-fm-purchase-form>'.self::hidden($csrf)
            .'<div class="fm-item-grid"><label>Cawangan penerima'.$branchField.'</label><label>Supplier<select name="supplier" required>'.$supplierOptions.'</select>'.($owner?'<a href="inventory.php?view=supplier_new">+ Tambah Supplier</a>':'').'</label><label>No. invoice<input name="invoice_no" required maxlength="40" value="'.$v('invoice_no').'"></label><label>Tarikh invoice<input type="date" name="invoice_date" required value="'.fe((string)($old['invoice_date']??(new DateTimeImmutable('now',new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d'))).'"></label></div>'
            .'<div class="fm-purchase-search"><label>Cari nama item / kod<input name="item_q" maxlength="120" value="'.$v('item_q').'"></label><button name="do" value="purchase_search" formnovalidate type="submit">Cari item</button></div>';
        if ($results) {
            $html.='<div class="fm-purchase-results">';
            foreach($results as $r) $html.='<button type="button" class="ghost" data-fm-purchase-pick="'.fe($r['sku']).'">'.fe($r['sku'].' · '.$r['name']).'</button>';
            $html.='</div>';
        } elseif (($old['item_q']??'')!=='') $html.='<p class="muted">Tiada item aktif ditemui di cawangan dipilih.</p>';
        $html.='<p class="muted small">Pilih hasil carian untuk isi kod item, atau taip kod SKU terus. Cipta item di Inventori dahulu jika belum wujud di cawangan.</p><div class="fm-table-wrap"><table class="fm-list fm-purchase-lines"><thead><tr><th>Kod item</th><th>Qty</th>'.($costing?'<th>Kos invois (RM)</th><th>Mod kos</th>':'').'<th></th></tr></thead><tbody data-fm-purchase-lines>';
        foreach($lines?:[[]] as $r) $html.=$row($r);
        return $html.'</tbody></table></div><template data-fm-purchase-template>'.$row([]).'</template><div class="fm-purchase-bar"><button type="button" class="ghost" data-fm-purchase-add>+ Tambah item</button><p>Jumlah unit: <strong data-fm-purchase-total>0</strong></p><input class="fm-purchase-note" name="note" maxlength="255" value="'.$v('note').'" placeholder="Nota / catatan invois (pilihan)" aria-label="Nota / catatan invois"></div>'.self::costPanel($costing,$plan,$defmode).'<div class="fm-purchase-foot"><label><input type="checkbox" name="confirm_receipt" value="1" required> Saya sahkan semua item dan kuantiti telah diterima.</label><p class="muted small">'.($costing?'Kos induk hanya berubah bagi item yang diisi Kos invois (ikut mod). Harga jual hanya berubah jika ditanda "Guna". Kos induk dikongsi semua cawangan.':'Stok masuk sekali sahaja. Harga dan kos induk tidak berubah.').'</p><button name="do" value="purchase_create" type="submit">Sahkan Tambah Stok</button></div></form>';
    }


    /** Mod kos lalai + pratonton margin (hanya parts.manage). */
    private static function costPanel(bool $costing,array $plan,string $defmode): string
    {
        if(!$costing) return '';
        $o='';
        foreach(FmPurchases::COST_MODES as $k=>$t) $o.='<option value="'.$k.'"'.($k===$defmode?' selected':'').'>'.fe($t).'</option>';
        $h='<div class="fm-cost-box"><label>Mod kos lalai<select name="defmode">'.$o.'</select></label><p class="muted small">Isi Kos invois bagi item yang ada harga baru. Kosongkan jika kos kekal. Mod boleh ditukar bagi setiap item.</p><button name="do" value="purchase_preview" formnovalidate type="submit" class="ghost">Semak kos &amp; margin</button>';
        if($plan){
            $h.='<div class="fm-table-wrap"><table class="fm-list fm-cost-preview"><thead><tr><th>Item</th><th>Kos semasa</th><th>Kos invois</th><th>Kos baru</th><th>Harga jual</th><th>Margin</th><th>Harga jual baru</th></tr></thead><tbody>';
            foreach($plan as $r){
                $inv=$r['invoice'];
                $ind=$inv===null?'<span class="fm-cost-eq">Kekal</span>':($r['after']>$r['before']?'<span class="fm-cost-up">▲ naik</span>':($r['after']<$r['before']?'<span class="fm-cost-dn">▼ turun</span>':'<span class="fm-cost-eq">= sama</span>'));
                $m1=$r['m1'];$cls=$m1===null?'':($m1<50?' fm-margin-neg':' fm-margin');
                $sug=$r['suggest'];
                $pcell=$sug!==null?'<input name="price['.fe($r['sku']).']" inputmode="decimal" maxlength="10" value="'.fe(number_format($sug/100,2,'.','')).'"> <label class="fm-inline"><input type="checkbox" name="use_price['.fe($r['sku']).']" value="1"> Guna</label>':'<span class="muted">kekal</span>';
                $h.='<tr><td><b>'.fe($r['sku']).'</b><br><span class="muted small">'.fe($r['name']).' · stok '.(int)$r['stock'].' + '.(int)$r['qty'].'</span></td><td>'.fe(FmRepair::formatMoney($r['before'])).'</td><td>'.($inv===null?'–':fe(FmRepair::formatMoney($inv)).' '.$ind).($inv!==null?'<br><span class="muted small">'.fe(FmPurchases::COST_MODES[$r['mode']]).'</span>':'').'</td><td>'.fe(FmRepair::formatMoney($r['after'])).'</td><td>'.fe(FmRepair::formatMoney($r['price'])).'</td><td>'.($r['m0']===null?'–':fe(number_format($r['m0'],1)).'%').' → <span class="'.trim($cls).'">'.($m1===null?'–':fe(number_format($m1,1)).'%').'</span></td><td>'.$pcell.'</td></tr>';
            }
            $h.='</tbody></table></div><p class="muted small">Margin merah bila bawah 50%. Ini pratonton sahaja: tiada apa disimpan sebelum anda sahkan.</p>';
        }
        return $h.'</div>';
    }
    public static function purchase(array $r,string $csrf,string $error='',bool $canCancel=false): string
    {
        return '<div class="row"><h2>Rekod Stok Masuk '.fe($r['invoice_no']).'</h2><a class="fm-back" href="inventory.php?view=stock_history">Kembali ke sejarah</a></div><section class="panel fm-card">'.self::purchaseBody($r,$canCancel).'</section>';
    }
    /** Butiran satu invois (dikongsi halaman penuh dan pop-up Sejarah Stok Masuk). */
    private static function purchaseBody(array $r,bool $showCost): string
    {
        $html='<p><strong>'.fe($r['supplier']).'</strong> · '.fe($r['branch_name']).'</p><p>Tarikh invoice: '.fe($r['invoice_date']).'</p>'.(($r['note']??'')!==''?'<p class="fm-inv-note"><strong>Nota:</strong> '.fe((string)$r['note']).'</p>':'').'<p>Diterima: '.fe((string)$r['received_at']).' · '.fe((string)$r['received_name']).'</p><div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Item</th><th>Qty masuk</th>'.($showCost?'<th>Kos invois</th><th>Kos induk (sebelum → selepas)</th><th>Harga jual</th>':'').'</tr></thead><tbody>';
        foreach($r['lines'] as $l){
            $c='';
            if($showCost){
                $ic=$l['invoice_cost_sen']??null;
                $c='<td>'.($ic===null?'–':fe(FmRepair::formatMoney((int)$ic)).' <span class="muted small">'.fe(FmPurchases::COST_MODES[$l['cost_mode']??'']??'').'</span>').'</td><td>'.($ic===null?'–':fe(FmRepair::formatMoney((int)$l['cost_before_sen'])).' → '.fe(FmRepair::formatMoney((int)$l['cost_after_sen']))).'</td><td>'.(($l['price_after_sen']??null)===null?'–':((int)$l['price_after_sen']===(int)$l['price_before_sen']?'Tidak berubah':fe(FmRepair::formatMoney((int)$l['price_before_sen'])).' → '.fe(FmRepair::formatMoney((int)$l['price_after_sen'])))).'</td>';
            }
            $html.='<tr><td>'.fe($l['sku'].' · '.$l['name']).'</td><td>+'.(int)$l['qty'].'</td>'.$c.'</tr>';
        }
        return $html.'</tbody></table></div><p><strong>'.(int)$r['units'].' unit diterima</strong></p>';
    }

    /** Margin = harga jual - kos; % = margin / harga jual (sama seperti borang Item baru). Dikira, tidak disimpan. */
    public static function marginPct(int $cost, int $price): ?float { return $price > 0 ? round(($price - $cost) * 100 / $price, 1) : null; }
    private static function margin(array $r): string
    {
        $cost = (int) $r['cost_sen'];
        $price = (int) $r['price_sen'];
        $pct = self::marginPct($cost, $price);
        // V2.19.9: merah bila margin bawah 50% (atau rugi), hijau 50% ke atas.
        $cls = $pct === null || $pct < 50 ? 'fm-margin-neg' : 'fm-margin';
        return '<span class="' . $cls . '">' . self::m($price - $cost) . '</span>' . ($pct !== null ? ' <span class="small ' . $cls . '">' . fe(number_format($pct, 1)) . '%</span>' : '');
    }
    /** Margin % sahaja (lajur jadual): merah bawah 50%, hijau 50% ke atas. */
    private static function marginPctCell(array $r): string
    {
        $pct = self::marginPct((int) $r['cost_sen'], (int) $r['price_sen']);
        if ($pct === null) {
            return '<span class="muted">-</span>';
        }
        return '<span class="' . ($pct < 50 ? 'fm-margin-neg' : 'fm-margin') . '">' . fe(number_format($pct, 2)) . '</span>';
    }
    private static function hidden(string $csrf): string { return '<input type="hidden" name="csrf" value="' . fe($csrf) . '">'; }
    private static function act(string $do, int $id): string { return '<input type="hidden" name="do" value="' . e($do) . '"><input type="hidden" name="id" value="' . $id . '">'; }

    private static function level(array $r): string
    {
        return match (FmParts::level((int) $r['available'])) {
            'zero' => '<span class="fm-pill fm-zero">Tiada stok</span>',
            'low' => '<span class="fm-pill fm-bad">Rendah</span>',
            default => '<span class="fm-pill fm-ok">OK</span>',
        };
    }

    private static function select(string $name, array $opts, string $current, string $attrs = ''): string
    {
        $o = '';
        foreach ($opts as $k => $label) {
            $o .= '<option value="' . fe($k) . '"' . ((string) $k === $current ? ' selected' : '') . '>' . fe($label) . '</option>';
        }
        return '<select name="' . fe($name) . '" ' . $attrs . '>' . $o . '</select>';
    }

    private static function tstatus(string $s): string
    {
        $cls = ['requested' => 'fm-bad', 'shipped' => 'fm-tech', 'received' => 'fm-ok', 'rejected' => 'fm-rej', 'cancelled' => 'fm-zero'][$s] ?? '';
        return '<span class="fm-pill ' . $cls . '">' . fe(FmTransfers::STATUSES[$s] ?? $s) . '</span>';
    }

    /** @param array<string,mixed> $f */
    public static function list(array $user, array $rows, array $stats, array $f, array $branches): string
    {
        $manage = fm_can($user, 'parts.manage');
        $owner = FmRepair::canViewAll($user);
        $html = '<div class="row"><h2>Stok' . ($owner ? ' semua cawangan' : '') . '</h2>' . ($manage ? '<a class="btn" href="inventory.php?view=new">+ Item baru</a>' : '') . '</div>'
            . '<div class="fm-mini-stats fm-inv-stats">'
            . '<div class="fm-mini"><span><span class="muted small">Item</span><strong>' . (int) $stats['items'] . '</strong></span></div>'
            . '<div class="fm-mini"><span><span class="muted small">Unit dalam stok</span><strong>' . (int) $stats['units'] . '</strong></span></div>'
            . ($manage ? '<div class="fm-mini"><span><span class="muted small">Nilai stok (kos)</span><strong>' . self::m($stats['value_sen']) . '</strong></span></div>' : '')
            . '<a class="fm-mini" href="inventory.php?low=1"><span><span class="muted small">Stok rendah</span><strong class="fm-bad-t">' . (int) $stats['low'] . '</strong></span></a>'
            . ($manage ? '<div class="fm-mini"><span><span class="muted small">Rosak (unit)</span><strong class="fm-defect">' . (int) ($stats['defect'] ?? 0) . '</strong></span></div>' : '')
            . '<div class="fm-mini"><span><span class="muted small">Tiada stok</span><strong>' . (int) $stats['out'] . '</strong></span></div>'
            . '</div>';
        $html .= '<form class="filters" method="get" action="inventory.php" data-fm-auto><input type="search" name="q" placeholder="Cari nama atau imbas kod item" maxlength="60" value="' . fe($f['q'] ?? '') . '">'
            . self::select('category', ['' => 'Semua kategori'] + FmParts::CATEGORIES, (string) ($f['category'] ?? ''));
        if ($owner) {
            $b = ['' => 'Semua cawangan'];
            foreach ($branches as $br) {
                $b[(string) $br['id']] = (string) $br['name'];
            }
            $html .= self::select('branch', $b, (string) ($f['branch'] ?? ''));
        }
        $html .= '<label class="fm-chip"><input type="checkbox" name="low" value="1"' . (!empty($f['low']) ? ' checked' : '') . '> Stok rendah sahaja</label>' . self::select('per', ['10' => 'Papar 10', '20' => 'Papar 20', '25' => 'Papar 25', '50' => 'Papar 50', '100' => 'Papar 100'], (string) FmParts::perPage($f)) . '<button type="submit">Tapis</button><a class="btn ghost" href="inventory.php">Reset</a></form>';
        if (!$rows) {
            return $html . '<p class="muted">Tiada item.</p>';
        }
        if ($owner && empty($f['branch'])) {
            return $html . self::listByItem($rows, $branches, $manage, (max(1, (int) ($f['page'] ?? 1)) - 1) * FmParts::perPage($f));
        }
        $html .= '<div class="fm-table-wrap"><table class="fm-list fm-stok-tbl"><thead><tr><th>Item</th><th>Kategori</th>' . ($owner ? '<th>Cawangan</th>' : '') . '<th>Harga</th>' . ($manage ? '<th>Kos</th><th>Margin</th>' : '') . '<th>Tersedia</th><th>Ditempah</th><th>Status</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $html .= '<tr><td><a href="inventory.php?id=' . (int) $r['id'] . '"><strong>' . fe($r['name']) . '</strong></a><span class="muted small">' . fe($r['sku']) . '' . '</span></td>'
                . '<td>' . fe(FmParts::CATEGORIES[$r['category']] ?? $r['category']) . '</td>'
                . ($owner ? '<td>' . fe($r['branch_name']) . '</td>' : '')
                . '<td>' . self::m((int) $r['price_sen']) . '</td>'
                . ($manage ? '<td>' . self::m((int) $r['cost_sen']) . '</td><td>' . self::margin($r) . '</td>' : '')
                . '<td><strong>' . (int) $r['available'] . '</strong></td>'
                . '<td>' . ((int) $r['reserved'] > 0 ? (int) $r['reserved'] : '<span class="muted">-</span>') . '</td>'
                . '<td>' . self::level($r) . '</td></tr>';
        }
        return $html . '</tbody></table></div>';
    }

    /**
     * V2.19.7 paging: "Sebelum / Halaman N dari M (X item) / Seterusnya", kekalkan penapis semasa.
     * @param array<string,mixed> $f @param array{page:int,pages:int,total:int} $pg
     */
    public static function pager(array $f, array $pg): string
    {
        $page = (int) $pg['page'];
        $pages = (int) $pg['pages'];
        $total = (int) $pg['total'];
        if ($total === 0) {
            return '';
        }
        $keep = [];
        foreach (['view', 'q', 'category', 'branch', 'per'] as $k) {
            if (($f[$k] ?? '') !== '' && ($f[$k] ?? 0) !== 0) {
                $keep[$k] = (string) $f[$k];
            }
        }
        if (!empty($f['low'])) {
            $keep['low'] = '1';
        }
        $url = static fn (int $n): string => 'inventory.php?' . http_build_query($keep + ['page' => $n]);
        return FmRepairPages::roundPager($page, $pages, $total, 'item', $url);
    }

    /**
     * Owner, semua cawangan: satu baris setiap item (ikut SKU), stok tersedia setiap cawangan dalam lajur sendiri.
     * Klik nombor cawangan untuk buka item di cawangan itu. Merah = tinggal 1 unit (bawah 2), kelabu 0 = tiada stok, "–" = tiada di cawangan itu.
     * @param list<array<string,mixed>> $rows @param list<array<string,mixed>> $branches
     */
    private static function listByItem(array $rows, array $branches, bool $manage = false, int $offset = 0): string
    {
        $items = [];
        foreach ($rows as $r) {
            $k = (string) $r['sku'];
            $items[$k] ??= ['r' => $r, 'cells' => [], 'total' => 0];
            $items[$k]['cells'][(int) $r['branch_id']] = $r;
            $items[$k]['total'] += max(0, (int) $r['available']);
        }
        // V2.19.12 lajur ikut jadual item sistem lama (Bil, Item + kod/jenis/brand di bawah nama, Warna, Kos, Harga, Margin, Jumlah, Status, Tindakan; Pointshop/Waranti/Point dibuang atas permintaan owner).
        $html = '<div class="fm-table-wrap"><table class="fm-list fm-stock-item fm-stock-old"><thead><tr><th>Bil</th><th>Item</th><th>Warna</th>'
            . ($manage ? '<th class="fm-num">Kos (RM)</th>' : '') . '<th class="fm-num">Harga (RM)</th>' . ($manage ? '<th class="fm-num">Margin (%)</th>' : '')
            . '<th>Jumlah</th><th>Status</th>' . ($manage ? '<th>Tindakan</th>' : '') . '</tr></thead><tbody>';
        $storeId = 0;
        foreach ($branches as $b) {
            if (strcasecmp((string) $b['name'], FmParts::STORE_NAME) === 0) {
                $storeId = (int) $b['id'];
            }
        }
        $dialogs = '';
        $n = 0;
        foreach ($items as $it) {
            $r = $it['r'];
            $n++;
            $out = 0;
            $low = 0;
            // V2.19.4 pop-up menegak: satu baris setiap cawangan (kod ringkas + nama), lajur Tersedia, Ditempah, Rosak.
            $list = '';
            foreach ($branches as $b) {
                $c = $it['cells'][(int) $b['id']] ?? null;
                $full = (string) $b['name'];
                $bn = '<td><strong>' . fe(FmParts::branchCode($full)) . '</strong> <span class="muted small">' . fe($full) . '</span></td>';
                if ($c === null) {
                    $list .= '<tr>' . $bn . '<td class="fm-cell muted" colspan="3">tiada di cawangan ini</td></tr>';
                    continue;
                }
                $a = (int) $c['available'];
                $cls = ['zero' => 'zero', 'low' => 'low', 'ok' => ''][FmParts::level($a)];
                $out += $a <= 0 ? 1 : 0;
                $low += $cls === 'low' ? 1 : 0;
                $d = (int) ($c['defect_qty'] ?? 0);
                $list .= '<tr>' . $bn . '<td class="fm-cell ' . $cls . '"><a href="inventory.php?id=' . (int) $c['id'] . '" title="' . fe($full) . ': Stok masuk / pelarasan / rosak" data-fm-cell data-id="' . (int) $c['id'] . '"'
                    . ' data-item="' . fe((string) $r['name']) . '" data-sku="' . fe((string) $r['sku']) . '" data-branch="' . fe($full) . '" data-qty="' . (int) $c['qty'] . '"'
                    . ' data-avail="' . $a . '" data-reserved="' . (int) $c['reserved'] . '" data-defect="' . $d . '">' . $a . '</a></td>'
                    . '<td class="fm-num">' . (int) $c['reserved'] . '</td><td class="fm-num' . ($d > 0 ? ' fm-defect' : '') . '">' . $d . '</td></tr>';
            }
            $summary = count($it['cells']) . ' cawangan' . ($out ? ' · ' . $out . ' tiada stok' : '') . ($low ? ' · ' . $low . ' rendah' : '');
            // Pautan item/tindakan guna baris Stor Utama jika ada (sumber stok), jika tidak baris pertama.
            $pid = (int) (($storeId && isset($it['cells'][$storeId])) ? $it['cells'][$storeId]['id'] : $r['id']);
            $html .= '<tr><td class="muted">' . ($offset + $n) . '</td>'
                . '<td><a href="inventory.php?id=' . $pid . '"><strong>' . fe($r['name']) . '</strong></a><span class="muted small">' . fe((string) $r['sku'])
                    . ' · ' . fe(FmParts::CATEGORIES[$r['category']] ?? $r['category']) . (($r['brand'] ?? '') !== '' && $r['brand'] !== null ? ' · ' . fe((string) $r['brand']) : '') . '</span></td>'
                . '<td>' . fe((string) ($r['colour'] ?? '') ?: '-') . '</td>'
                . ($manage ? '<td class="fm-num">' . number_format((int) $r['cost_sen'] / 100, 2) . '</td>' : '')
                . '<td class="fm-num">' . number_format((int) $r['price_sen'] / 100, 2) . '</td>'
                . ($manage ? '<td class="fm-num">' . self::marginPctCell($r) . '</td>' : '')
                . '<td class="fm-total"><a class="fm-total-link" href="inventory.php?view=matrix&amp;q=' . rawurlencode((string) $r['sku']) . '" data-fm-branches="fm-br-' . $n . '" title="' . fe($summary) . '">' . $it['total'] . '</a></td>'
                . '<td>' . ((int) ($r['active'] ?? 1) ? '<span class="fm-pill fm-ok">Aktif</span>' : '<span class="fm-pill fm-bad">Tidak aktif</span>') . '</td>'
                . ($manage ? '<td class="fm-stock-acts"><a class="fm-act" href="inventory.php?id=' . $pid . '#fm-ubah" title="Ubah item" aria-label="Ubah item">&#9998;</a>'
                    . '<a class="fm-act" href="inventory.php?id=' . $pid . '#fm-stok-masuk" title="Stok masuk" aria-label="Stok masuk">&#43;</a>'
                    . '<a class="fm-act" href="inventory.php?view=transfer_new" title="Minta stok" aria-label="Minta stok">&#8644;</a>' . self::stickerLink($pid, true) . '</td>' : '')
                . '</tr>';
            $dialogs .= '<dialog class="fm-modal fm-branch-modal" id="fm-br-' . $n . '" aria-labelledby="fm-br-h' . $n . '"><div class="fm-section-head"><h3 id="fm-br-h' . $n . '">' . fe((string) $r['name']) . '</h3>'
                . '<button type="button" class="ghost" data-fm-br-close aria-label="Tutup">&#10005;</button></div>'
                . '<p class="muted small">' . fe((string) $r['sku']) . ' · Jumlah tersedia <strong>' . $it['total'] . '</strong>' . ($manage ? ' · Klik nombor untuk Stok masuk / Pelarasan' : '') . '</p>'
                . '<table class="fm-list fm-matrix fm-branch-list"><thead><tr><th>Cawangan</th><th>Tersedia</th><th>Ditempah</th><th>Rosak</th></tr></thead><tbody>' . $list . '</tbody></table></dialog>';
        }
        $html .= '</tbody></table></div>' . $dialogs . ($manage ? self::cellModal() : '');
        return $html . '<p class="muted small">Klik nombor Jumlah untuk lihat stok setiap cawangan. Merah = tinggal 1 unit (bawah 2), 0 = tiada stok. Pilih satu cawangan di tapisan untuk lihat item yang ada stok di cawangan itu sahaja.</p>';
    }

    /**
     * V2.18.8 pop-up stok cawangan (owner): klik sel stok dalam senarai -> Stok masuk / Pelarasan untuk item di cawangan itu tanpa tukar halaman.
     * fm.js isi nama, cawangan, stok dan id. Tanpa JS, sel terus buka halaman item. Pelayan semak kebenaran + CSRF seperti biasa.
     */
    private static function cellModal(): string
    {
        $h = '<input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="id" value="" data-fm-c-id><input type="hidden" name="back" value="list">';
        return '<dialog class="fm-modal fm-cell-modal" data-fm-cell-modal aria-labelledby="fm-c-h"><div class="fm-section-head"><h3 id="fm-c-h" data-fm-c-title></h3><button type="button" class="ghost" data-fm-c-close aria-label="Tutup">&#10005;</button></div>'
            . '<p class="muted small" data-fm-c-sub></p>'
            . '<div class="fm-adv-auto"><div><span class="muted small">Stok</span><strong data-fm-c-qty></strong></div><div><span class="muted small">Tersedia</span><strong data-fm-c-avail></strong></div><div><span class="muted small">Ditempah repair</span><strong data-fm-c-res></strong></div><div><span class="muted small">Rosak</span><strong data-fm-c-def></strong></div></div>'
            . '<form method="post" action="inventory.php"><input type="hidden" name="do" value="stock_in">' . $h . '<h4>Stok masuk</h4>'
            . '<div class="fm-2"><label>Kuantiti<input name="qty" type="number" min="1" max="100000" required></label><label>No. invoice<input name="invoice" maxlength="40"></label></div><label>Tarikh invoice<input type="date" name="invoice_date"></label>'
            . '<label>Pembekal<input name="supplier" maxlength="80"></label><button type="submit">Tambah stok</button></form>'
            . '<form method="post" action="inventory.php"><input type="hidden" name="do" value="adjust">' . $h . '<h4>Pelarasan <span class="muted small">rosak, hilang, kiraan</span></h4>'
            . '<div class="fm-2"><label>Tambah / tolak<input name="change" type="number" min="-100000" max="100000" required placeholder="cth. -1"></label><label>Sebab<input name="note" maxlength="200" required></label></div>'
            . '<button type="submit" class="ghost">Laraskan</button></form>'
            . self::defectForm($h)
            . '<p><a href="#" data-fm-c-open>Buka halaman penuh item &rarr;</a></p></dialog>';
    }

    /** Borang defect: tanda rosak (stok -> defect) atau buang defect. $hidden = csrf + id + (pilihan) back. */
    private static function defectForm(string $hidden): string
    {
        return '<form method="post" action="inventory.php"><input type="hidden" name="do" value="defect">' . $hidden . '<h4>Rosak <span class="muted small">unit rosak, tidak boleh dijual</span></h4>'
            . '<div class="fm-2"><label>Kuantiti<input name="qty" type="number" min="1" max="100000" required></label><label>Sebab<input name="note" maxlength="200" required placeholder="cth. LCD pecah semasa pasang"></label></div>'
            . '<div class="fm-2"><button type="submit" name="act" value="mark" class="ghost">Tanda rosak</button><button type="submit" name="act" value="writeoff" class="ghost">Buang rosak</button></div></form>';
    }

    /** @param array{branches:list<array<string,mixed>>,rows:list<array<string,mixed>>} $mx */
    public static function matrix(array $mx, array $f): string
    {
        $html = '<div class="row"><h2>Matriks stok cawangan</h2></div><p class="muted small">Kuantiti tersedia (tolak tempahan repair). Merah = tinggal 1 unit (bawah 2), 0 = tiada stok, "–" = tiada item di cawangan itu.</p>'
            . '<form class="filters" method="get" action="inventory.php" data-fm-auto><input type="hidden" name="view" value="matrix"><input type="search" name="q" placeholder="Cari nama atau kod item" maxlength="60" value="' . fe($f['q'] ?? '') . '">'
            . self::select('category', ['' => 'Semua kategori'] + FmParts::CATEGORIES, (string) ($f['category'] ?? '')) . '<button type="submit">Tapis</button>' . ((($f['q'] ?? '') !== '' || ($f['category'] ?? '') !== '') ? '<a class="btn ghost" href="inventory.php?view=matrix">Reset</a>' : '') . '</form>';
        if (!$mx['rows']) {
            return $html . '<p class="muted">Tiada item.</p>';
        }
        $html .= '<div class="fm-table-wrap"><table class="fm-list fm-matrix"><thead><tr><th>Item</th>';
        foreach ($mx['branches'] as $b) {
            $html .= '<th>' . fe($b['name']) . '</th>';
        }
        $html .= '<th>Jumlah</th></tr></thead><tbody>';
        foreach ($mx['rows'] as $r) {
            $html .= '<tr><td><strong>' . fe($r['name']) . '</strong><span class="muted small">' . fe($r['sku']) . ' · ' . fe(FmParts::CATEGORIES[$r['category']] ?? '') . '</span></td>';
            foreach ($mx['branches'] as $b) {
                $c = $r['cells'][(int) $b['id']] ?? null;
                if ($c === null) {
                    $html .= '<td class="fm-cell muted">–</td>';
                    continue;
                }
                $cls = ['zero' => 'zero', 'low' => 'low', 'ok' => ''][FmParts::level((int) $c['available'])];
                $html .= '<td class="fm-cell ' . $cls . '"><a href="inventory.php?id=' . $c['id'] . '">' . $c['available'] . '</a></td>';
            }
            $html .= '<td class="fm-cell"><strong>' . (int) $r['total'] . '</strong></td></tr>';
        }
        return $html . '</tbody></table></div>';
    }

    /**
     * Medan item ikut susunan borang ADD ITEM sistem lama.
     * @param array<string,mixed> $old @param array<string,string> $errors @param list<array<string,mixed>> $branches @param array{brand?:list<string>,colour?:list<string>} $sug
     */
    private static function itemFields(array $old, array $errors, bool $withQty, array $branches = [], bool $owner = false, array $sug = [], int $nextBarcode = 0): string
    {
        $err = static fn (string $k): string => isset($errors[$k]) ? '<span class="error">' . fe($errors[$k]) . '</span>' : '';
        $field = static fn (string $n, string $l, string $a = '', string $cls = '') => '<label' . ($cls !== '' ? ' class="' . $cls . '"' : '') . '>' . fe($l) . '<input name="' . $n . '" value="' . fe((string) ($old[$n] ?? '')) . '" ' . $a . '>' . $err($n) . '</label>';
        $list = static function (string $id, array $vals): string {
            $o = '';
            foreach ($vals as $x) {
                $o .= '<option value="' . fe((string) $x) . '">';
            }
            return '<datalist id="' . $id . '">' . $o . '</datalist>';
        };
        $colours = array_values(array_unique(array_merge(['BLACK', 'WHITE', 'BLUE', 'RED', 'GOLD', 'SILVER', 'GREEN', 'PURPLE', 'PINK', 'GREY'], $sug['colour'] ?? [])));
        $brands = array_values(array_unique(array_merge(['APPLE', 'SAMSUNG', 'OPPO', 'VIVO', 'XIAOMI', 'REALME', 'HUAWEI', 'HONOR', 'INFINIX', 'NOKIA', 'ACER', 'ASUS', 'LENOVO', 'GENERAL'], $sug['brand'] ?? [])));
        $yn = ['0' => 'Tidak', '1' => 'Ya'];
        $html = '<div class="fm-item-grid">'
            . $field('name', 'Nama item (Item Description)', 'required maxlength="120" data-fm-sku-name', 'fm-span4')
            . $field('colour', 'Warna', 'maxlength="30" list="fm-colours" placeholder="cth. BLACK"')
            . $field('brand', 'Brand', 'maxlength="40" list="fm-brands" placeholder="cth. SAMSUNG" data-fm-sku-brand')
            . '<label class="fm-span2">Kategori' . self::select('category', FmParts::CATEGORIES, (string) ($old['category'] ?? 'part')) . $err('category') . '</label>'
            . $field('cost', 'Kos (RM/unit)', 'inputmode="decimal" data-fm-cost')
            . '<label>Margin (%)<input value="" readonly tabindex="-1" data-fm-margin placeholder="-"></label>'
            . $field('price', 'Harga jual (RM/unit)', 'inputmode="decimal" data-fm-sell')
            . $field('promo', 'Harga promo (RM)', 'inputmode="decimal" placeholder="0"')
            . ($withQty
                ? $field('barcode', 'Kod item (barcode)', 'maxlength="40"' . ($nextBarcode > 0 ? ' placeholder="Auto: huruf nama + brand + ' . str_pad((string) $nextBarcode, 4, '0', STR_PAD_LEFT) . '" data-fm-code="' . $nextBarcode . '"' : ''), 'fm-span2') . $err('sku')
                : '<label class="fm-span2">Kod item<input readonly value="' . fe((string) ($old['sku'] ?? '')) . '"><span class="muted small">Kod dikekalkan untuk semua rekod dan cawangan.</span></label>')
            . ($withQty ? '<label>Status' . self::select('active', ['1' => 'Aktif', '0' => 'Tak aktif'], (string) ($old['active'] ?? '1')) . '</label>' : '')
            . '<label>Pointshop' . self::select('pointshop', $yn, (string) ($old['pointshop'] ?? '0'), 'data-fm-pointshop') . '</label>'
            . $field('point', 'Point (wajib bila Pointshop Ya)', 'type="number" min="1" max="100000" placeholder="cth. 5" data-fm-point', 'fm-point')
            . '<label>Waranti (12 bulan)' . self::select('warranty', ['0' => 'Tidak', '12' => 'Ya, 12 bulan'], (string) ($old['warranty'] ?? '0')) . '</label>';
        $html .= '</div>';
        if ($withQty) {
            // Stok awal ikut cawangan dibuang buat masa ini (permintaan owner 2026-12-10). Owner: item dicipta di semua cawangan dengan stok 0;
            // stok ditambah kemudian melalui "Stok masuk". Admin/staf cawangan: stok awal cawangan sendiri.
            $html .= $owner ? '<input type="hidden" name="all_branches" value="1"><p class="muted small">Item akan wujud di semua cawangan dengan stok 0. Tambah stok melalui "Stok masuk" di halaman item.</p>'
                : '<div class="fm-item-grid">' . $field('qty', 'Stok awal (cawangan anda)', 'type="number" min="0" max="100000" placeholder="0"') . '</div>';
        }
        return $html . '<label>Gambar' . (!$withQty ? ' (baru, ganti gambar lama)' : '') . '<input type="file" name="image" accept="image/jpeg,image/png,image/webp">' . $err('image') . '<span class="muted small">JPG, PNG atau WEBP, maks 2 MB.</span></label>'
            . $list('fm-colours', $colours) . $list('fm-brands', $brands);
    }

    /** @param array{brand?:list<string>,colour?:list<string>} $sug */
    public static function newItem(string $csrf, bool $owner, array $branches, array $old = [], array $errors = [], array $sug = [], int $nextBarcode = 0): string
    {
        $html = '<div class="row"><h2>Item baru</h2><a class="fm-back" href="inventory.php">&larr; Stok</a></div><form method="post" action="inventory.php" enctype="multipart/form-data" class="panel fm-card fm-item-form">' . self::act('create', 0) . self::hidden($csrf);
        foreach (['branch_id', 'qty'] as $k) {
            if (isset($errors[$k]) && ($owner || $k !== 'qty')) {
                $html .= '<p class="error" role="alert">' . fe($errors[$k]) . '</p>';
            }
        }
        return $html . self::itemFields($old, $errors, true, $branches, $owner, $sug, $nextBarcode) . '<button type="submit" class="fm-big-btn">Simpan item</button></form>';
    }

    /**
     * V2.19.14 halaman item baru: kad ringkasan (gambar, kod, harga, margin, stok) + tab Stok / Ubah item / Sejarah.
     * Tanpa JS semua tab dipapar bertingkat. #fm-ubah dan #fm-stok-masuk buka tab yang betul (fm.js).
     * @param list<array<string,mixed>> $branchStock
     */
    public static function item(array $user, array $r, array $moves, string $csrf, string $error = '', array $errors = [], array $old = [], array $branchStock = []): string
    {
        $manage = fm_can($user, 'parts.manage');
        $id = (int) $r['id'];
        $pct = self::marginPct((int) $r['cost_sen'], (int) $r['price_sen']);
        $meta = array_filter([(string) $r['sku'], (string) (FmParts::CATEGORIES[$r['category']] ?? $r['category']), (string) ($r['brand'] ?? ''), (string) ($r['colour'] ?? '')], static fn ($x) => $x !== '');
        $kpi = static fn (string $label, string $value, string $cls = ''): string => '<div class="fm-kpi"><span class="muted small">' . fe($label) . '</span><strong' . ($cls !== '' ? ' class="' . $cls . '"' : '') . '>' . $value . '</strong></div>';
        $total = 0;
        foreach ($branchStock as $b) {
            $total += max(0, (int) $b['available']);
        }
        $html = '<p><a class="fm-back" href="inventory.php">&larr; Stok</a></p>'
            . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
            . '<section class="panel fm-card fm-item-hero">'
            . '<div class="fm-item-pic">' . (!empty($r['image']) ? '<img src="inventory.php?img=' . $id . '" alt="Gambar ' . fe($r['name']) . '">' : '<span class="muted small">Tiada gambar</span>') . '</div>'
             . '<div class="fm-item-head"><h2>' . fe($r['name']) . '</h2>' . self::stickerLink($id) . '<p class="muted">' . fe(implode(' · ', $meta)) . '</p>'
            . '<div class="fm-item-pills">' . ((int) ($r['active'] ?? 1) ? '<span class="fm-pill fm-ok">Aktif</span>' : '<span class="fm-pill fm-bad">Tidak aktif</span>') . self::level($r)
            . '<span class="fm-tech">' . fe($r['branch_name']) . '</span>'
            . ((int) ($r['pointshop'] ?? 0) ? '<span class="fm-pill fm-ok">Pointshop · ' . (int) ($r['point'] ?? 0) . ' point</span>' : '')
            . ((int) ($r['warranty_months'] ?? 0) ? '<span class="fm-pill fm-ok">Waranti ' . (int) $r['warranty_months'] . ' bulan</span>' : '') . '</div></div>'
            . '<div class="fm-kpis">'
            . $kpi('Harga jual', self::m((int) $r['price_sen']) . ((int) ($r['promo_sen'] ?? 0) > 0 ? '<span class="muted small"> promo ' . self::m((int) $r['promo_sen']) . '</span>' : ''))
            . ($manage ? $kpi('Kos', self::m((int) $r['cost_sen'])) . $kpi('Margin', $pct === null ? '-' : fe(number_format($pct, 1)) . '%', $pct === null || $pct < 50 ? 'fm-margin-neg' : 'fm-margin') : '')
            . $kpi('Tersedia di ' . FmParts::branchCode((string) $r['branch_name']), (string) (int) $r['available'], FmParts::level((int) $r['available']) === 'low' ? 'fm-bad-t' : '')
            . $kpi('Ditempah', (string) (int) $r['reserved']) . $kpi('Rosak', (string) (int) ($r['defect_qty'] ?? 0), (int) ($r['defect_qty'] ?? 0) > 0 ? 'fm-defect' : '')
            . (count($branchStock) > 1 ? $kpi('Semua cawangan', (string) $total) : '')
            . '</div></section>';

        $tabs = ['stok' => 'Stok', 'ubah' => 'Ubah item', 'sejarah' => 'Sejarah'];
        if (!$manage) {
            unset($tabs['ubah']);
        }
        $start = $errors ? 'ubah' : 'stok';
        $html .= '<nav class="fm-tabbar" data-fm-tabs>';
        foreach ($tabs as $k => $label) {
            $html .= '<a href="#fm-tab-' . $k . '" data-fm-tab="' . $k . '"' . ($k === $start ? ' class="is-on"' : '') . '>' . fe($label) . ($k === 'sejarah' ? ' <span class="muted small">' . count($moves) . '</span>' : '') . '</a>';
        }
        $html .= '</nav>';

        // Tab Stok: jadual cawangan + tindakan stok cawangan ini.
        $html .= '<div class="fm-tabpanel" id="fm-tab-stok" data-fm-panel="stok"' . ($start !== 'stok' ? ' data-fm-hide' : '') . '><div class="fm-item-cols">';
        if ($branchStock) {
            $html .= '<section class="panel fm-card"><div class="fm-section-head"><h3>Stok setiap cawangan</h3><span class="muted small">Klik cawangan untuk urus stok di sana</span></div>'
                . '<div class="fm-table-wrap"><table class="fm-list fm-matrix fm-branch-list"><thead><tr><th>Cawangan</th><th>Tersedia</th><th>Ditempah</th><th>Rosak</th></tr></thead><tbody>';
            foreach ($branchStock as $b) {
                $a = (int) $b['available'];
                $cls = ['zero' => 'zero', 'low' => 'low', 'ok' => ''][FmParts::level($a)];
                $cur = (int) $b['id'] === $id;
                $html .= '<tr' . ($cur ? ' class="fm-cur"' : '') . '><td><a href="inventory.php?id=' . (int) $b['id'] . '"><strong>' . fe(FmParts::branchCode((string) $b['branch_name'])) . '</strong> <span class="muted small">' . fe((string) $b['branch_name']) . '</span></a>' . ($cur ? ' <span class="fm-pill fm-tech">dipilih</span>' : '') . '</td>'
                    . '<td class="fm-cell ' . $cls . '"><a href="inventory.php?id=' . (int) $b['id'] . '">' . $a . '</a></td><td class="fm-num">' . (int) $b['reserved'] . '</td>'
                    . '<td class="fm-num' . ((int) $b['defect_qty'] > 0 ? ' fm-defect' : '') . '">' . (int) $b['defect_qty'] . '</td></tr>';
            }
            $html .= '</tbody></table></div></section>';
        }
        if (fm_can($user,'parts.receive')) {
            $html .= '<div class="fm-item-acts">'
                . '<section class="panel fm-card" id="fm-stok-masuk"><div class="fm-section-head"><h3>Stok masuk</h3><span class="muted small">' . fe($r['branch_name']) . '</span></div><form method="post" action="inventory.php">' . self::act('stock_in', $id) . self::hidden($csrf)
                . '<div class="fm-2"><label>Kuantiti<input name="qty" type="number" min="1" max="100000" required></label><label>No. invoice<input name="invoice" maxlength="40"></label></div><label>Tarikh invoice<input type="date" name="invoice_date"></label>'
                . '<label>Pembekal<input name="supplier" maxlength="80"></label><button type="submit">Tambah stok</button></form></section>'
                . ($manage ? '<section class="panel fm-card"><div class="fm-section-head"><h3>Pelarasan</h3><span class="muted small">Hilang, kiraan</span></div><form method="post" action="inventory.php">' . self::act('adjust', $id) . self::hidden($csrf)
                . '<div class="fm-2"><label>Tambah / tolak<input name="change" type="number" min="-100000" max="100000" required placeholder="cth. -1"></label><label>Sebab<input name="note" maxlength="200" required></label></div>'
                . '<button type="submit" class="ghost">Laraskan</button></form></section>'
                . '<section class="panel fm-card fm-defect-card"><p class="muted small fm-defect-now">Rosak sekarang: <strong>' . (int) ($r['defect_qty'] ?? 0) . '</strong> unit</p>'
                . self::defectForm(self::hidden($csrf) . '<input type="hidden" name="id" value="' . $id . '">') . '</section>' : '') . '</div>';
        }
        $html .= '</div></div>';

        // Tab Ubah item: borang berkumpulan dalam kad kecil.
        if ($manage) {
            $v = $errors ? $old + ['sku' => $r['sku']] : ['name' => $r['name'], 'sku' => $r['sku'], 'category' => $r['category'], 'barcode' => $r['barcode'],
                'cost' => number_format((int) $r['cost_sen'] / 100, 2, '.', ''), 'price' => number_format((int) $r['price_sen'] / 100, 2, '.', ''),
                'brand' => $r['brand'] ?? '', 'colour' => $r['colour'] ?? '', 'point' => (string) ($r['point'] ?? 0), 'pointshop' => (string) ($r['pointshop'] ?? 0),
                'warranty' => (string) ($r['warranty_months'] ?? 0), 'promo' => (int) ($r['promo_sen'] ?? 0) > 0 ? number_format((int) $r['promo_sen'] / 100, 2, '.', '') : '', 'active' => (string) $r['active']];
            $html .= '<div class="fm-tabpanel" id="fm-tab-ubah" data-fm-panel="ubah"' . ($start !== 'ubah' ? ' data-fm-hide' : '') . '><span id="fm-ubah"></span>'
                // Susun atur sama seperti halaman Item baru (permintaan owner 2026-12-13).
                . '<form method="post" action="inventory.php" enctype="multipart/form-data" class="panel fm-card fm-item-form">' . self::act('update', $id) . self::hidden($csrf)
                . '<p class="muted small">Perubahan berkuat kuasa untuk semua cawangan.</p>'
                . self::itemFields($v, $errors, false)
                . '<div class="fm-item-grid"><label class="fm-span2">Status' . self::select('active', ['1' => 'Aktif', '0' => 'Tak aktif (sembunyi dari senarai)'], (string) ($v['active'] ?? '1')) . (isset($errors['active']) ? '<span class="error">' . fe($errors['active']) . '</span>' : '') . '</label></div>'
                . '<button type="submit" class="fm-big-btn">Simpan perubahan</button></form></div>';
        }

        // Tab Sejarah.
        $types = FmParts::REASONS;
        $html .= '<div class="fm-tabpanel" id="fm-tab-sejarah" data-fm-panel="sejarah" data-fm-hide><section class="panel fm-card"><div class="fm-section-head"><h3>Sejarah pergerakan</h3><span class="muted small">' . fe($r['branch_name']) . ' · 50 terkini</span></div>';
        if ($moves) {
            $html .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Tarikh</th><th>Jenis</th><th>Kuantiti</th><th>Nota</th><th>Oleh</th></tr></thead><tbody>';
            foreach ($moves as $mv) {
                $q = (int) $mv['qty_change'];
                $html .= '<tr><td>' . fe(substr((string) $mv['created_at'], 0, 16)) . '</td><td>' . fe($types[$mv['reason']] ?? $mv['reason']) . '</td>'
                    . '<td class="' . ($q < 0 ? 'fm-bad-t' : 'fm-ok-t') . '"><strong>' . ($q > 0 ? '+' : '') . $q . '</strong></td>'
                    . '<td>' . ($mv['ticket_no'] !== null ? '<a href="repair.php?id=' . (int) $mv['repair_id'] . '">' . fe($mv['ticket_no']) . '</a> ' : '') . fe($mv['note'] ?? '') . '</td><td>' . fe($mv['username']) . '</td></tr>';
            }
            $html .= '</tbody></table></div>';
        } else {
            $html .= '<p class="muted small">Tiada pergerakan.</p>';
        }
        return $html . '</section></div>';
    }

    /**
     * V2.24.1 Senarai Pindah stok / permintaan stok cawangan: kad ringkasan, carian auto, tapis status + cawangan, Reset, paging 10.
     * @param array{rows:list<array<string,mixed>>,page:int,pages:int,total:int,counts:array<string,int>} $pg
     * @param list<array<string,mixed>> $branches
     */
    public static function transfers(array $user, array $pg, ?string $status, string $q = '', int $branch = 0, array $branches = [], array $dlg = [], string $csrf = ''): string
    {
        $c = $pg['counts'];
        $card = static fn (string $label, int $n, string $cls = ''): string => '<div class="fm-mini ' . $cls . '"><span><span class="muted small">' . fe($label) . '</span><strong>' . $n . '</strong></span></div>';
        $html = '<div class="row"><h2>Minta Stok</h2>' . (fm_can($user, 'transfer.request') ? '<a class="btn" href="inventory.php?view=transfer_new">+ Minta stok</a>' : '') . '</div>'
            . '<div class="fm-mini-stats fm-inv-stats">' . $card('Perlu tindakan saya', (int) $c['todo']) . $card('Permintaan (Diminta)', (int) $c['requested']) . $card('Dalam perjalanan', (int) $c['shipped']) . '</div>';
        $opts = '<option value="">Semua status</option><option value="todo"' . ($status === 'todo' ? ' selected' : '') . '>Perlu tindakan saya</option>';
        foreach (FmTransfers::STATUSES as $k => $label) {
            $opts .= '<option value="' . fe($k) . '"' . ($status === $k ? ' selected' : '') . '>' . fe($label) . '</option>';
        }
        $bo = '<option value="0">Semua cawangan</option>';
        foreach ($branches as $b) {
            $bo .= '<option value="' . (int) $b['id'] . '"' . ((int) $b['id'] === $branch ? ' selected' : '') . '>' . fe((string) $b['name']) . '</option>';
        }
        $filtered = $status !== null || $q !== '' || $branch > 0;
        $html .= '<form method="get" action="inventory.php" class="filters" data-fm-auto><input type="hidden" name="view" value="transfers">'
            . '<input type="search" name="q" placeholder="Cari no., tiket, item, kod/barcode, cawangan atau staf" maxlength="60" value="' . fe($q) . '">'
            . '<select name="status" aria-label="Status">' . $opts . '</select><select name="branch" aria-label="Cawangan">' . $bo . '</select><button type="submit">Tapis</button>'
            . ($filtered ? '<a class="btn ghost" href="inventory.php?view=transfers">Reset</a>' : '') . '</form>';
        $manage = fm_can($user, 'parts.manage');
        $rows = $pg['rows'];
        if (!$rows) {
            return $html . '<p class="muted">' . ($filtered ? 'Tiada pindahan sepadan.' : 'Tiada pindahan.') . '</p>';
        }
        $html .= '<div class="fm-table-wrap"><table class="fm-list fm-tr-list"><thead><tr><th>No.</th><th>Dari</th><th>Ke</th><th>Kod · Item</th><th>Nota / tiket</th><th>Diminta oleh</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>';
        $keep = array_filter(['view' => 'transfers', 'q' => $q, 'status' => $status ?? '', 'branch' => $branch > 0 ? (string) $branch : ''], static fn ($v) => $v !== '');
        $dialogs = '';
        foreach ($rows as $t) {
            $acts = FmTransfers::actions($user, $t);
            $di = isset($dlg[(int) $t['id']]) ? ' data-fm-inv="fm-tr-' . (int) $t['id'] . '"' : '';
            if ($di !== '') {
                $dialogs .= '<dialog class="fm-modal fm-inv-modal" id="fm-tr-' . (int) $t['id'] . '" aria-labelledby="fm-tr-h' . (int) $t['id'] . '"><div class="fm-section-head"><h3 id="fm-tr-h' . (int) $t['id'] . '">' . fe($t['transfer_no']) . ' ' . self::tstatus((string) $t['status']) . '</h3>'
                    . '<span><a href="inventory.php?transfer=' . (int) $t['id'] . '">Buka halaman penuh</a> <button type="button" class="ghost" data-fm-inv-close>Tutup</button></span></div>'
                    . '<p class="muted small">' . fe($t['from_name']) . ' → ' . fe($t['to_name']) . '</p>'
                    . self::transferBody($user, $dlg[(int) $t['id']]['t'], $dlg[(int) $t['id']]['items'], $csrf, http_build_query($keep + ['page' => (int) $pg['page']])) . '</dialog>';
            }
            $todo = in_array('ship', $acts, true) ? 'Hantar / Tolak' : (in_array('receive', $acts, true) ? 'Sahkan terima' : '');
            $names = (string) ($t['item_names'] ?? '');
            $html .= '<tr><td data-label="No."><a class="fm-tno" href="inventory.php?transfer=' . (int) $t['id'] . '">' . fe($t['transfer_no']) . '</a><span class="muted small">' . fe(substr((string) $t['requested_at'], 0, 16)) . '</span></td>'
                . '<td data-label="Dari">' . fe($t['from_name']) . '</td><td data-label="Ke">' . fe($t['to_name']) . '</td>'
                . '<td data-label="Item">' . (int) $t['line_count'] . ' item · ' . (int) $t['units'] . ' unit' . ($names !== '' ? '<span class="muted small">' . fe(mb_strimwidth($names, 0, 90, '…')) . '</span>' : '') . '</td>'
                . '<td data-label="Nota">' . (($t['note'] ?? '') !== '' ? fe(mb_strimwidth((string) $t['note'], 0, 90, '…')) : '<span class="muted">–</span>') . '</td>'
                . '<td data-label="Diminta oleh">' . fe($t['requested_name']) . '</td><td data-label="Status">' . self::tstatus((string) $t['status']) . ((int) $t['diff_lines'] > 0 ? ' <span class="fm-pill fm-bad">Beza</span>' : '') . '</td>'
                . '<td class="fm-stock-acts"><a class="fm-act" href="inventory.php?transfer=' . (int) $t['id'] . '"' . $di . ' title="Lihat butiran" aria-label="Lihat butiran"><svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M1.5 10S4.5 4.5 10 4.5 18.5 10 18.5 10 15.5 15.5 10 15.5 1.5 10 1.5 10z"/><circle cx="10" cy="10" r="2.5"/></svg></a>'
                . ($todo !== '' ? '<a class="fm-act" href="inventory.php?transfer=' . (int) $t['id'] . '"' . $di . ' title="' . fe($todo) . '" aria-label="' . fe($todo) . '">' . (in_array('ship', $acts, true) ? '<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M18 2 9 11M18 2l-6 16-3-7-7-3z"/></svg>' : '&#10003;') . '</a>' : '')
                . ($manage && (int) $t['line_count'] === 1 && (int) ($t['first_part'] ?? 0) > 0 ? self::stickerLink((int) $t['first_part'], true) : '') . '</td></tr>';
        }
        $html .= '</tbody></table></div>' . $dialogs;
        return $html . ($pg['pages'] > 1 ? FmRepairPages::roundPager((int) $pg['page'], (int) $pg['pages'], (int) $pg['total'], 'pindahan', static fn (int $n): string => 'inventory.php?' . http_build_query($keep + ['page' => $n])) : '');
    }

    /** Langkah 1: pilih cawangan; langkah 2: pilih item & kuantiti. */
    /**
     * V2.23.1 Minta stok: carian item + paging 10 satu halaman. Kuantiti yang sudah ditaip dibawa antara halaman/carian
     * sebagai input tersembunyi q[id] (borang yang sama dihantar semula dengan butang "browse"), jadi tiada yang hilang.
     * @param array{rows:list<array<string,mixed>>,page:int,pages:int,total:int}|array{} $pg
     * @param array<int,int> $sel part_id => kuantiti yang sudah dipilih (Reset carian: butang browse=reset)
     */
    public static function transferNew(array $user, string $csrf, array $branches, int $from, int $to, array $pg, string $error = '', string $sq = '', array $sel = [], string $note = ''): string
    {
        $owner = FmRepair::canViewAll($user);
        $own = (int) ($user['branch_id'] ?? 0);
        $b = ['' => 'Pilih cawangan'];
        foreach ($branches as $br) {
            if ($owner || (int) $br['id'] !== $own) {
                $b[(string) $br['id']] = (string) $br['name'];
            }
        }
        $html = '<div class="row"><h2>Minta stok baharu</h2><a class="fm-back" href="inventory.php?view=transfers">&larr; Minta Stok</a></div>'
            . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
            . '<form method="get" action="inventory.php" class="panel fm-card inline"><input type="hidden" name="view" value="transfer_new">'
            . '<label class="grow">Minta dari cawangan' . self::select('from', $b, $from > 0 ? (string) $from : '') . '</label>';
        if ($owner) {
            $html .= '<label class="grow">Hantar ke cawangan' . self::select('to', $b, $to > 0 ? (string) $to : '') . '</label>';
        } else {
            $name = '';
            foreach ($branches as $br) {
                $name = (int) $br['id'] === $own ? (string) $br['name'] : $name;
            }
            $html .= '<label class="grow">Hantar ke<input value="' . fe($name) . '" disabled></label>';
        }
        $html .= '<button type="submit" class="ghost">Tunjuk item</button></form>';
        if ($from <= 0 || ($owner && $to <= 0) || !isset($pg['rows'])) {
            return $html;
        }
        if ($pg['total'] === 0 && $sq === '' && !$sel) {
            return $html . '<p class="muted">Tiada item aktif di cawangan itu.</p>';
        }
        $page = (int) $pg['page'];
        $pages = (int) $pg['pages'];
        $onPage = [];
        foreach ($pg['rows'] as $it) {
            $onPage[(int) $it['id']] = true;
        }
        $sel = array_filter($sel, static fn (int $q): bool => $q > 0);
        $html .= '<form method="post" action="inventory.php" class="panel fm-card fm-transfer-pick" data-fm-auto>' . self::act('request', 0) . self::hidden($csrf)
            . '<input type="hidden" name="from" value="' . $from . '"><input type="hidden" name="to" value="' . $to . '">'
            . '<div class="filters"><input type="search" name="sq" maxlength="60" placeholder="Cari nama, kod atau brand item" value="' . fe($sq) . '" aria-label="Cari item">'
            . '<button type="submit" name="browse" value="1" class="ghost" formnovalidate data-fm-auto-btn>Cari</button>'
            . ($sq !== '' ? '<button type="submit" name="browse" value="reset" class="ghost" formnovalidate>Reset</button>' : '') . '</div>';
        // Pilihan di halaman/carian lain dibawa sebagai input tersembunyi.
        foreach ($sel as $pid => $qty) {
            if (!isset($onPage[$pid])) {
                $html .= '<input type="hidden" name="q[' . (int) $pid . ']" value="' . (int) $qty . '">';
            }
        }
        $picked = count($sel);
        $html .= '<p class="muted small">' . (int) $pg['total'] . ' item' . ($sq !== '' ? ' dijumpai' : ' tersedia') . ' · Dipilih: <strong>' . $picked . '</strong> item (' . array_sum($sel) . ' unit)</p>';
        if (!$pg['rows']) {
            $html .= '<p class="muted">Tiada item sepadan dengan carian.</p>';
        } else {
            $html .= '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Item</th><th>Tersedia di pengirim</th><th>Kuantiti diminta</th></tr></thead><tbody>';
            foreach ($pg['rows'] as $it) {
                $id = (int) $it['id'];
                $html .= '<tr><td><strong>' . fe($it['name']) . '</strong><span class="muted small">' . fe($it['sku']) . '</span></td><td>' . (int) $it['available'] . '</td>'
                    . '<td><input class="fm-qty" type="number" min="0" max="100000" name="q[' . $id . ']" placeholder="0"' . (isset($sel[$id]) ? ' value="' . (int) $sel[$id] . '"' : '') . ' aria-label="Kuantiti ' . fe($it['name']) . '"></td></tr>';
            }
            $html .= '</tbody></table></div>';
        }
        $html .= '<nav class="fm-pager">' . ($page > 1 ? '<button type="submit" name="browse" value="' . ($page - 1) . '" class="btn ghost" formnovalidate>&lsaquo; Sebelum</button>' : '<span class="btn ghost fm-off">&lsaquo; Sebelum</span>')
            . '<span class="muted small">Halaman ' . $page . ' dari ' . $pages . '</span>'
            . ($page < $pages ? '<button type="submit" name="browse" value="' . ($page + 1) . '" class="btn ghost" formnovalidate>Seterusnya &rsaquo;</button>' : '<span class="btn ghost fm-off">Seterusnya &rsaquo;</span>') . '</nav>';
        return $html . '<label>Nota (pilihan)<input name="note" maxlength="255" value="' . fe($note) . '"></label><button type="submit" class="fm-big-btn">Hantar permintaan</button></form>';
    }

    public static function transfer(array $user, array $t, array $items, string $csrf, string $error = ''): string
    {
        $id = (int) $t['id'];
        $acts = FmTransfers::actions($user, $t);
        $html = '<p><a class="fm-back" href="inventory.php?view=transfers">&larr; Minta Stok</a></p><div class="fm-thead"><h2>' . fe($t['transfer_no']) . '</h2>' . self::tstatus((string) $t['status'])
            . '<span class="fm-tech">' . fe($t['from_name']) . ' → ' . fe($t['to_name']) . '</span></div>'
            . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '');
        return $html . self::transferBody($user, $t, $items, $csrf, '');
    }

    /** Badan butiran permintaan (garis masa, jadual, borang). $back = pertanyaan senarai: borang kembali ke senarai (pop-up). */
    public static function transferBody(array $user, array $t, array $items, string $csrf, string $back = ''): string
    {
        $id = (int) $t['id'];
        $acts = FmTransfers::actions($user, $t);
        $html = '';
        $bk = $back !== '' ? '<input type="hidden" name="back" value="' . fe($back) . '">' : '';
        $steps = [['Diminta', $t['requested_name'], $t['requested_at']], ['Dihantar', $t['shipped_name'], $t['shipped_at']], ['Diterima', $t['received_name'], $t['received_at']]];
        $html .= '<ol class="fm-steps">';
        $stc = ['requested' => 'st-req', 'shipped' => 'st-ship', 'received' => 'st-recv'];
        $end = ['rejected' => 'st-bad', 'cancelled' => 'st-off'][(string) $t['status']] ?? '';
        foreach ($steps as $i => [$label, $who, $when]) {
            $cls = $when !== null ? 'done ' . array_values($stc)[$i] : '';
            if ($i === 0 && $end !== '') { $cls = 'done ' . $end; }
            $html .= '<li class="' . $cls . '"><strong>' . fe($label) . '</strong><span class="muted small">' . ($when !== null ? fe($who . ' · ' . substr((string) $when, 0, 16)) : 'Belum') . '</span></li>';
        }
        $html .= '</ol>' . ($t['note'] !== null ? '<p class="muted">Nota permintaan: ' . fe($t['note']) . '</p>' : '')
            . ($t['closed_note'] !== null ? '<p class="fm-notice">' . fe(($t['status'] === 'received' ? 'Nota penerimaan: ' : 'Sebab: ') . $t['closed_note']) . '</p>' : '');
        $ship = in_array('ship', $acts, true);
        $recv = in_array('receive', $acts, true);
        $html .= ($ship || $recv) ? '<form method="post" action="inventory.php" class="panel fm-card">' . self::act($ship ? 'ship' : 'receive', $id) . self::hidden($csrf) . $bk : '<section class="panel fm-card">';
        $html .= '<table class="fm-list"><thead><tr><th>Item</th><th>Diminta</th><th>Dihantar</th><th>Diterima</th>' . ($ship ? '<th>Tersedia</th>' : '') . '</tr></thead><tbody>';
        foreach ($items as $it) {
            $iid = (int) $it['id'];
            $sent = $it['qty_shipped'];
            $got = $it['qty_received'];
            $diff = $got !== null && (int) $got !== (int) $sent;
            $html .= '<tr><td><strong>' . fe($it['name']) . '</strong><span class="muted small">' . fe($it['sku']) . '</span></td><td>' . (int) $it['qty_requested'] . '</td>'
                . '<td>' . ($ship ? '<input class="fm-qty" type="number" min="0" max="' . (int) $it['qty_requested'] . '" name="q[' . $iid . ']" value="' . (int) $it['qty_requested'] . '">' : ($sent === null ? '-' : (int) $sent)) . '</td>'
                . '<td>' . ($recv ? '<input class="fm-qty" type="number" min="0" max="' . (int) $sent . '" name="q[' . $iid . ']" value="' . (int) $sent . '">' : ($got === null ? '-' : (int) $got . ($diff ? ' <span class="fm-pill fm-bad">Beza ' . ((int) $got - (int) $sent) . '</span>' : ''))) . '</td>'
                . ($ship ? '<td>' . (int) $it['available'] . '</td>' : '') . '</tr>';
        }
        $html .= '</tbody></table>';
        if ($ship) {
            $html .= '<p class="muted small">Stok ditolak dari ' . fe($t['from_name']) . ' bila anda tekan Hantar. Dihantar diisi sama dengan Diminta; ubah jika kurang. Kuantiti 0 = tidak dihantar. Hantar gagal jika melebihi Tersedia.</p><button type="submit" class="fm-big-btn">Hantar stok</button></form>';
        } elseif ($recv) {
            $html .= '<label>Nota (wajib jika kuantiti berbeza)<input name="note" maxlength="255"></label><button type="submit" class="fm-big-btn">Sahkan terima</button></form>';
        } else {
            $html .= '</section>';
        }
        foreach (['reject' => ['rejected', 'Tolak permintaan'], 'cancel' => ['cancelled', 'Batal permintaan']] as $a => [$to, $label]) {
            if (in_array($a, $acts, true)) {
                $html .= '<details><summary>' . fe($label) . '</summary><form method="post" action="inventory.php" class="inline">' . self::act('close', $id) . self::hidden($csrf) . $bk
                    . '<input type="hidden" name="to" value="' . $to . '"><label class="grow">Sebab<input name="note" maxlength="255" required></label><button type="submit" class="ghost">' . fe($label) . '</button></form></details>';
            }
        }
        return $html;
    }

    /** Pautan resit/CDM: gambar = pop-up <dialog> di halaman sama; PDF = tab baharu. Dialog ditambah pada $dialogs. */
    private static function cdLink(array $r, string $kind, string $label, string &$dialogs): string
    {
            $col = $kind === 'cdm' ? 'cdm_receipt' : 'bank_receipt';
            $name = (string) ($r[$col] ?? '');
            if ($name === '') return '';
            $url = 'inventory.php?cash_file=' . (int) $r['id'] . '&amp;k=' . $kind;
            if (str_ends_with($name, '.pdf')) return '<a href="' . $url . '" target="_blank" rel="noopener">&#128206; ' . $label . '</a>';
            $id = 'cdr-' . (int) $r['id'] . '-' . $kind;
            $title = $kind === 'cdm' ? 'Resit CDM' : 'Resit';
            if (!str_contains($dialogs, 'id="' . $id . '"')) {
                $dialogs .= '<dialog class="fm-modal fm-rc-modal" id="' . $id . '" aria-label="' . $title . '"><div class="fm-thead"><h3>' . $title . ' ' . fe(date('d/m/Y', strtotime((string) $r['sales_date']))) . '</h3></div>'
                    . '<img class="fm-rc-img" data-src="' . $url . '" alt="' . $title . '"><div class="fm-btn-row"><a class="btn ghost" href="' . $url . '" target="_blank" rel="noopener">Buka penuh</a><button type="button" class="ghost" data-fm-close>Tutup</button></div></dialog>';
            }
            return '<a href="' . $url . '" data-fm-open="' . $id . '">&#128206; ' . $label . '</a>';
    }
    /** Butang + pop-up upload untuk gambar yang belum ada (kosong jika lengkap). */
    private static function cdUpload(array $r, string $csrf, string &$dialogs): string
    {
        $needB = (string) ($r['bank_receipt'] ?? '') === '';
        $needC = (string) ($r['cdm_receipt'] ?? '') === '';
        if (!$needB && !$needC) return '';
        $uid = 'cdu-' . (int) $r['id'];
        $dialogs .= '<dialog class="fm-modal fm-rc-modal" id="' . $uid . '" aria-label="Upload gambar"><div class="fm-thead"><h3>Upload gambar ' . fe(date('d/m/Y', strtotime((string) $r['sales_date']))) . '</h3></div>'
            . '<form method="post" action="inventory.php" enctype="multipart/form-data">' . self::hidden($csrf) . '<input type="hidden" name="do" value="cash_deposit_upload"><input type="hidden" name="id" value="' . (int) $r['id'] . '">'
            . ($needB ? '<label class="fm-cd-file">Resit<input type="file" name="bank" accept=".jpg,.jpeg,.png,.webp,.pdf,image/*,application/pdf" capture="environment"></label>' : '')
            . ($needC ? '<label class="fm-cd-file">Resit CDM<input type="file" name="cdm" accept=".jpg,.jpeg,.png,.webp,.pdf,image/*,application/pdf" capture="environment"></label>' : '')
            . '<p class="muted small">JPG, PNG, WEBP atau PDF, maks 5 MB. Gambar yang sudah ada tidak diganti.</p><div class="fm-btn-row"><button type="submit">Muat naik</button><button type="button" class="ghost" data-fm-close>Batal</button></div></form></dialog>';
        return ' <button type="button" class="fm-rc-btn" data-fm-open="' . $uid . '">&#8679; Upload ' . ($needB && $needC ? 'resit &amp; CDM' : ($needB ? 'resit' : 'CDM')) . '</button>';
    }
    /** V2.180 Cash Deposit kaunter: jalur tarikh, borang (jumlah, baki, nota, resit bank, CDM) dan senarai terkini. */
    public static function cashDeposit(string $csrf, string $branch, array $strip, string $date, int $sysSen, ?array $row, array $old, array $errors, array $recent, bool $saved, string $notice = '', string $problem = ''): string
    {
        $err = static fn (string $k): string => isset($errors[$k]) ? '<span class="error">' . fe($errors[$k]) . '</span>' : '';
        $val = static function (string $k, string $fallback) use ($old): string { return fe(is_string($old[$k] ?? null) ? $old[$k] : $fallback); };
        $rm = static fn (int $sen): string => number_format($sen / 100, 2, '.', '');
        $today = date('Y-m-d');
        $hari = ['Ahd', 'Isn', 'Sel', 'Rab', 'Kha', 'Jum', 'Sab'];
        $chips = '';
        foreach ($strip as $d) {
            $cls = 'fm-cd-chip ' . ($d['date'] === $date ? 'is-on' : ($d['done'] ? 'is-done' : ($d['date'] === $today ? 'is-today' : 'is-miss')));
            $t = strtotime($d['date']);
            $chips .= '<a class="' . $cls . '" href="inventory.php?view=cash_deposit&amp;date=' . fe($d['date']) . '"' . ($d['date'] === $date ? ' aria-current="date"' : '') . '><span class="muted small">' . $hari[(int) date('w', $t)] . '</span><b>' . date('d', $t) . '</b><span>' . ($d['done'] ? '&#10003;' : ($d['date'] === $today ? 'Hari ini' : 'Belum')) . '</span></a>';
        }
        $missing = array_values(array_filter($strip, static fn (array $d): bool => !$d['done'] && $d['date'] !== $date && $d['date'] < $today));
        $warn = $missing ? '<p class="fm-cd-warn" role="status">&#9888; ' . count($missing) . ' hari belum dideposit: ' . fe(implode(', ', array_map(static fn (array $d): string => date('d/m', strtotime($d['date'])), $missing))) . '</p>' : '';
        $dep = $val('deposit', $row ? $rm((int) $row['deposit_sen']) : '');
        $bal = $val('balance', $row ? $rm((int) $row['balance_sen']) : '0.00');
        $note = $val('note', $row ? (string) $row['note'] : '');
        $dialogs = '';
        $rcLink = static function (array $r, string $kind, string $label) use (&$dialogs): string { return self::cdLink($r, $kind, $label, $dialogs); };
        $file = static function (string $label, string $name, string $col, ?array $row, string $kind) use ($err, $rcLink): string {
            $cur = $row && (string) ($row[$col] ?? '') !== '' ? '<span class="muted small">Sudah ada: ' . $rcLink($row, $kind, 'lihat') . '. Pilih fail baharu untuk ganti.</span>' : '';
            return '<label class="fm-cd-file">' . fe($label) . '<input type="file" name="' . $name . '" accept=".jpg,.jpeg,.png,.webp,.pdf,image/*,application/pdf" capture="environment">' . $err($name) . $cur . '</label>';
        };
        $match = '';
        if ($sysSen > 0) {
            $entered = $row ? (int) $row['deposit_sen'] + (int) $row['balance_sen'] : -1;
            $match = $entered < 0 ? '' : ($entered === $sysSen ? '<p class="fm-cd-match">&#10003; Deposit + baki padan dengan jualan tunai sistem.</p>' : '<p class="fm-cd-diff">Beza RM ' . $rm(abs($entered - $sysSen)) . ' dengan jualan tunai sistem.</p>');
        }
        $pick = '<form method="get" action="inventory.php" class="fm-cd-pick"><input type="hidden" name="view" value="cash_deposit"><label>Tarikh jualan<input type="date" name="date" value="' . fe($date) . '" min="' . fe(date('Y-m-d', strtotime('-' . FmCashDeposits::MAX_BACK_DAYS . ' days'))) . '" max="' . fe($today) . '" required></label><button type="submit" class="ghost">Pilih</button></form>';
        $form = '<section class="panel fm-card fm-cd-form"><h3 class="fm-cd-h">' . ($row ? 'Kemas kini deposit' : 'Deposit baharu') . '</h3>'
            . ($saved ? '<p class="fm-notice" role="status">Deposit disimpan.</p>' : '') . ($errors ? '<p class="error" role="alert">Semak medan bertanda merah.</p>' : '')
            . '<form method="post" action="inventory.php" enctype="multipart/form-data">' . self::hidden($csrf) . '<input type="hidden" name="do" value="cash_deposit_save"><input type="hidden" name="sales_date" value="' . fe($date) . '">' . $err('sales_date')
            . '<div class="fm-cd-grid">' . '<div class="fm-cd-sys"><span class="muted small">Jualan tunai sistem ' . fe(date('d/m/Y', strtotime($date))) . '</span><strong class="fm-cd-big">RM ' . number_format($sysSen / 100, 2) . '</strong></div>' . '<label>Jumlah deposit (RM)<input name="deposit" inputmode="decimal" required value="' . $dep . '" placeholder="cth. 2430.00">' . $err('deposit') . '</label>'
            . '<label>Baki (RM)<input name="balance" inputmode="decimal" value="' . $bal . '" placeholder="0.00">' . $err('balance') . '</label>'
            . '<label>Nota<input name="note" maxlength="' . FmCashDeposits::NOTE_MAX . '" value="' . $note . '" placeholder="cth. nama staf / catatan"></label>'
            . $file('Resit', 'bank', 'bank_receipt', $row, 'bank') . $file('Resit CDM', 'cdm', 'cdm_receipt', $row, 'cdm')
            . '<button type="submit" class="fm-big-btn fm-cd-go">' . ($row ? 'Simpan perubahan' : 'Hantar deposit') . '</button></div>' . $match
            . '<p class="muted small">JPG, PNG, WEBP atau PDF, maks 5 MB setiap satu. Satu rekod sehari: simpan semula tarikh sama untuk kemas kini.</p></form></section>';
        $list = '';
        foreach ($recent as $r) {
            $sys = $r['_sys'] ?? null;
            $ok = $sys !== null && (int) $r['deposit_sen'] + (int) $r['balance_sen'] === (int) $sys;
            $links = $rcLink($r, 'bank', 'resit') . ' ' . $rcLink($r, 'cdm', 'CDM');
            $links .= self::cdUpload($r, $csrf, $dialogs);
            $list .= '<tr><td><a href="inventory.php?view=cash_deposit&amp;date=' . fe((string) $r['sales_date']) . '"><strong>' . fe(date('d/m/Y', strtotime((string) $r['sales_date']))) . '</strong></a><span class="muted small">' . fe((string) $r['note']) . '</span></td>'
                . '<td class="fm-num"><strong>RM ' . number_format((int) $r['deposit_sen'] / 100, 2) . '</strong><span class="muted small">Baki RM ' . number_format((int) $r['balance_sen'] / 100, 2) . '</span></td>'
                . '<td>' . ($sys === null ? '' : '<span class="fm-pill ' . ($ok ? 'fm-ok' : 'fm-warn') . '">' . ($ok ? 'Padan' : 'Beza') . '</span>') . '<span class="muted small">' . $links . '</span></td></tr>';
        }
        $table = $list === '' ? '<p class="muted">Belum ada deposit.</p>' : '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Tarikh</th><th class="fm-num">Deposit</th><th>Status / resit</th></tr></thead><tbody>' . $list . '</tbody></table></div>';
        return '<h2 class="fm-cd-title">Cash Deposit <span class="muted small">' . fe($branch) . '</span></h2><div class="fm-cd-top"><nav class="fm-cd-strip" aria-label="Pilih tarikh jualan">' . $chips . '</nav>' . $pick . '</div>' . ($notice !== '' ? '<p class="fm-notice" role="status">' . fe($notice) . '</p>' : '') . ($problem !== '' ? '<p class="error" role="alert">' . fe($problem) . '</p>' : '') . $warn . $form
            . '<section class="panel fm-card"><div class="fm-section-head"><h3>Deposit terkini</h3></div>' . $table . '</section>' . $dialogs;
    }
    /** V2.181 Cash Deposit paparan owner: jadual semua cawangan, butang + Tambah (pop-up borang) di atas kanan. */
    /** V2.182 Cash Harian owner: 4 kad ringkasan + jadual matriks (cawangan = lajur). @param array<string,mixed> $d */
    public static function cashDaily(array $d, string $csrf = '', string $notice = '', string $problem = '', bool $edit = false): string
    {
        $date = (string) $d['date'];
        $t = $d['tot'];
        $prev = date('Y-m-d', strtotime($date . ' -1 day'));
        $next = date('Y-m-d', strtotime($date . ' +1 day'));
        $today = date('Y-m-d');
        $nav = '<div class="fm-cdd-date"><a class="fm-cdd-nav" href="inventory.php?view=cash_daily&amp;date=' . fe($prev) . '" aria-label="Hari sebelum">&lsaquo;</a>'
            . '<form method="get" action="inventory.php" data-fm-auto><input type="hidden" name="view" value="cash_daily"><input type="date" name="date" value="' . fe($date) . '" max="' . fe($today) . '" aria-label="Tarikh"></form>'
            . ($date < $today ? '<a class="fm-cdd-nav" href="inventory.php?view=cash_daily&amp;date=' . fe($next) . '" aria-label="Hari berikut">&rsaquo;</a>' : '<span class="fm-cdd-nav fm-off">&rsaquo;</span>') . '</div>';
        $kpi = static fn (string $l, string $v, string $c = ''): string => '<div class="panel fm-card fm-cdd-kpi"><small>' . fe($l) . '</small><strong class="' . $c . '">' . $v . '</strong></div>';
        $cards = '<div class="fm-cdd-kpis">' . $kpi('Jualan bersih', 'RM ' . number_format($t['net'] / 100, 2)) . $kpi('Cash in hand', 'RM ' . number_format($t['cash'] / 100, 2))
            . $kpi('Beza keseluruhan', 'RM ' . number_format($t['diff'] / 100, 2), $t['diff'] < 0 ? 'fm-cdd-bad' : 'fm-cdd-ok') . $kpi('Cawangan belum padan', (int) $t['bad'] . ' / ' . count($d['rows'])) . '</div>';
        $m = static fn (int $sen): string => number_format($sen / 100, 2);
        $dialogs = '';
        foreach ($d['rows'] as $r) {
            $dp = $r['dep'];
            if ($dp && ($dp['bank_receipt'] || $dp['cdm_receipt'])) {
                $imgs = '';
                foreach (['bank' => ['bank_receipt', 'Resit'], 'cdm' => ['cdm_receipt', 'Resit CDM']] as $kind => [$col, $lab]) {
                    $nm = (string) ($dp[$col] ?? '');
                    if ($nm === '') continue;
                    $url = 'inventory.php?cash_file=' . (int) $dp['id'] . '&amp;k=' . $kind;
                    $imgs .= '<figure class="fm-cdd-fig"><figcaption>' . $lab . '</figcaption>' . (str_ends_with($nm, '.pdf')
                        ? '<a class="btn ghost" href="' . $url . '" target="_blank" rel="noopener">&#128206; Buka PDF</a>'
                        : '<img class="fm-rc-img" data-src="' . $url . '" alt="' . $lab . '">') . '</figure>';
                }
                $dialogs .= '<dialog class="fm-modal fm-rc-modal fm-cdd-pic" id="cdi-' . (int) $r['id'] . '" aria-label="Gambar deposit"><div class="fm-thead"><h3>' . fe($r['name']) . ' &middot; ' . fe(date('d/m/Y', strtotime($date))) . '</h3></div><div class="fm-cdd-figs">' . $imgs . '</div><div class="fm-btn-row"><button type="button" class="ghost" data-fm-close>Tutup</button></div></dialog>';
            }
        }
        $lines = [['Jualan servis', 'sv'], ['Jualan waranti', 'w'], ['Jualan Opay', 'o'], ['Refund', 'rf'], ['Belanja / pembelian (tunai)', 'ex'], ['Jualan bersih', 'net'], ['Cash in hand', 'cash']];
        $h = '<thead><tr><th></th>';
        foreach ($d['rows'] as $r) $h .= '<th>' . fe($r['name']) . '</th>';
        $h .= '<th>Jumlah</th></tr></thead><tbody>';
        foreach ($lines as [$label, $k]) {
            $h .= '<tr' . ($k === 'net' || $k === 'cash' ? ' class="fm-cdd-strong"' : '') . '><td>' . fe($label) . '</td>';
            foreach ($d['rows'] as $r) {
                if ($k === 'cash' && $edit) {
                    $dp = $r['dep'];
                    $h .= '<td><input class="fm-cdd-in" name="dep[' . (int) $r['id'] . ']" inputmode="decimal" maxlength="14" placeholder="0.00" aria-label="Cash in hand ' . fe($r['name']) . '" value="' . ($dp ? number_format((int) $dp['deposit_sen'] / 100, 2, '.', '') : '') . '">'
                        . ($dp && (int) $dp['balance_sen'] > 0 ? '<small class="muted">+ baki ' . $m((int) $dp['balance_sen']) . '</small>' : '') . '</td>';
                    continue;
                }
                $pic = $k === 'cash' && $r['dep'] && ($r['dep']['bank_receipt'] || $r['dep']['cdm_receipt']);
                $h .= '<td class="' . ($r[$k] === 0 ? 'muted' : '') . '">' . ($pic
                    ? '<a class="fm-cdd-pic-link" href="inventory.php?cash_file=' . (int) $r['dep']['id'] . '&amp;k=' . ($r['dep']['bank_receipt'] ? 'bank' : 'cdm') . '" data-fm-open="cdi-' . (int) $r['id'] . '" title="Lihat gambar">' . $m((int) $r[$k]) . '</a>'
                    : $m((int) $r[$k])) . '</td>';
            }
            $h .= '<td class="fm-cdd-tot">' . $m((int) $t[$k]) . '</td></tr>';
        }
        $h .= '<tr><td>Status</td>';
        foreach ($d['rows'] as $r) $h .= '<td><span class="fm-pill ' . ($r['diff'] >= 0 ? 'fm-ok' : 'fm-warn') . '">' . ($r['diff'] >= 0 ? '&#10003; ' : '&#9660; ') . $m((int) $r['diff']) . '</span></td>';
        $h .= '<td><span class="fm-pill ' . ($t['diff'] >= 0 ? 'fm-ok' : 'fm-warn') . '">' . $m((int) $t['diff']) . '</span></td></tr></tbody>';
        return '<div class="fm-cdd"><div class="row"><h2>Cash Harian</h2>' . $nav . '</div>'
            . ($notice !== '' ? '<p class="fm-notice" role="status">' . fe($notice) . '</p>' : '') . ($problem !== '' ? '<p class="error" role="alert">' . fe($problem) . '</p>' : '') . $cards
            . '<section class="panel fm-card">' . ($edit ? '<form method="post" action="inventory.php">' . self::hidden($csrf) . '<input type="hidden" name="do" value="cash_daily_save"><input type="hidden" name="date" value="' . fe($date) . '">' : '')
            . '<div class="fm-table-wrap"><table class="fm-list fm-cdd-table">' . $h . '</table></div>'
            . '<div class="fm-cdd-actions">' . ($edit
                ? '<a class="btn ghost" href="inventory.php?view=cash_daily&amp;date=' . fe($date) . '">Batal</a><button type="submit">Simpan</button>'
                : '<a class="btn ghost fm-cdd-editbtn" href="inventory.php?view=cash_daily&amp;date=' . fe($date) . '&amp;edit=1">&#9998; Edit</a>') . '</div>' . ($edit ? '</form>' : '')
            . '<p class="muted small">Tunai sahaja. Cash in hand = deposit + baki yang cawangan key in di Cash Deposit pada tarikh itu; beza = cash in hand tolak jualan bersih. Cawangan yang belum key in deposit menunjukkan 0.00. ' . ($edit ? 'Mod edit: ubah jumlah deposit setiap cawangan lalu tekan Simpan; kosong = tiada perubahan.' : 'Tekan Edit di bawah kanan jadual untuk ubah cash in hand.') . '</p></section>' . '<section class="panel fm-card fm-cdd-yr"><h3>Laporan Tahunan</h3><a class="btn ghost" href="inventory.php?view=cash_yearly&amp;year=' . (int) substr($date, 0, 4) . '">Lihat laporan</a></section>' . $dialogs . '</div>';
    }

    /** V2.183 Laporan tahunan owner: dua jadual (cash deposit, jualan) cawangan x bulan. @param array<string,mixed> $d */
    public static function cashYearly(array $d): string
    {
        $y = (int) $d['year'];
        $cur = (int) date('Y');
        $mn = ['Jan', 'Feb', 'Mac', 'Apr', 'Mei', 'Jun', 'Jul', 'Ogo', 'Sep', 'Okt', 'Nov', 'Dis'];
        $m = static fn (int $sen): string => number_format($sen / 100, 2);
        $nav = '<div class="fm-cdd-date"><a class="fm-cdd-nav" href="inventory.php?view=cash_yearly&amp;year=' . ($y - 1) . '" aria-label="Tahun sebelum">&lsaquo;</a><span class="fm-cdd-year">' . $y . '</span>'
            . ($y < $cur ? '<a class="fm-cdd-nav" href="inventory.php?view=cash_yearly&amp;year=' . ($y + 1) . '" aria-label="Tahun berikut">&rsaquo;</a>' : '<span class="fm-cdd-nav fm-off">&rsaquo;</span>') . '</div>';
        $table = static function (string $title, string $note, string $key, string $tkey) use ($d, $mn, $m): string {
            $h = '<h3 class="fm-cdy-title">' . fe($title) . '</h3><p class="muted small">' . fe($note) . '</p><div class="fm-table-wrap"><table class="fm-list fm-cdd-table fm-cdy-table"><thead><tr><th>Cawangan</th>';
            foreach ($mn as $x) $h .= '<th>' . $x . ' (RM)</th>';
            $h .= '<th>Jumlah</th></tr></thead><tbody>';
            foreach ($d['rows'] as $r) {
                $h .= '<tr><td>' . fe($r['name']) . '</td>';
                foreach ($r[$key] as $v) $h .= '<td class="' . ($v === 0 ? 'muted' : '') . '">' . $m((int) $v) . '</td>';
                $h .= '<td class="fm-cdd-tot">' . $m((int) array_sum($r[$key])) . '</td></tr>';
            }
            $h .= '<tr class="fm-cdd-strong"><td>Jumlah</td>';
            foreach ($d[$tkey] as $v) $h .= '<td>' . $m((int) $v) . '</td>';
            return $h . '<td class="fm-cdd-tot">' . $m((int) array_sum($d[$tkey])) . '</td></tr></tbody></table></div>';
        };
        return '<div class="fm-cdd"><div class="row"><h2>Laporan Tahunan ' . $y . '</h2>' . $nav . '</div>'
            . '<p><a class="fm-back" href="inventory.php?view=cash_daily">&larr; Cash Harian</a></p>'
            . '<section class="panel fm-card">' . $table('Cash Balancing ' . $y, 'Jumlah cash deposit setiap cawangan mengikut bulan (daripada Cash Deposit).', 'dep', 'tdep') . '</section>'
            . '<section class="panel fm-card">' . $table('Jualan ' . $y, 'Jumlah jualan setiap cawangan mengikut bulan: bayaran repair dan Opay (semua kaedah) tolak refund.', 'sale', 'tsale') . '</section></div>';
    }

    public static function cashDepositOwner(string $csrf, array $branches, array $pg, int $branchSel, string $month, array $old, array $errors, string $notice, string $problem, bool $openAdd): string
    {
        $err = static fn (string $k): string => isset($errors[$k]) ? '<span class="error">' . fe($errors[$k]) . '</span>' : '';
        $v = static fn (string $k, string $d = ''): string => fe(is_string($old[$k] ?? null) ? $old[$k] : $d);
        $today = date('Y-m-d');
        $opts = '<option value="">Pilih cawangan</option>';
        $fopts = '<option value="0">Semua cawangan</option>';
        foreach ($branches as $b) {
            $opts .= '<option value="' . (int) $b['id'] . '"' . ((string) ($old['branch_id'] ?? '') === (string) $b['id'] ? ' selected' : '') . '>' . fe((string) $b['name']) . '</option>';
            $fopts .= '<option value="' . (int) $b['id'] . '"' . ($branchSel === (int) $b['id'] ? ' selected' : '') . '>' . fe((string) $b['name']) . '</option>';
        }
        $file = static fn (string $label, string $name): string => '<label class="fm-cd-file">' . fe($label) . '<input type="file" name="' . $name . '" accept=".jpg,.jpeg,.png,.webp,.pdf,image/*,application/pdf" capture="environment">' . $err($name) . '</label>';
        $add = '<dialog class="fm-modal fm-rc-modal fm-cd-add"' . ($openAdd ? ' data-fm-showopen' : '') . ' id="cd-add" aria-label="Tambah cash deposit"><div class="fm-thead"><h3>Tambah cash deposit</h3></div>'
            . ($errors ? '<p class="error" role="alert">Semak medan bertanda merah.</p>' : '')
            . '<form method="post" action="inventory.php" enctype="multipart/form-data">' . self::hidden($csrf) . '<input type="hidden" name="do" value="cash_deposit_save">'
            . '<div class="fm-cd-ogrid"><label>Cawangan<select name="branch_id" required>' . $opts . '</select>' . $err('branch_id') . '</label>'
            . '<label>Tarikh jualan<input type="date" name="sales_date" required value="' . $v('sales_date', $today) . '" min="' . fe(date('Y-m-d', strtotime('-' . FmCashDeposits::OWNER_BACK_DAYS . ' days'))) . '" max="' . fe($today) . '">' . $err('sales_date') . '</label>'
            . '<label>Jumlah deposit (RM)<input name="deposit" inputmode="decimal" required value="' . $v('deposit') . '" placeholder="cth. 2430.00">' . $err('deposit') . '</label>'
            . '<label>Baki (RM)<input name="balance" inputmode="decimal" value="' . $v('balance', '0.00') . '" placeholder="0.00">' . $err('balance') . '</label>'
            . '<label class="fm-cd-wide">Nota<input name="note" maxlength="' . FmCashDeposits::NOTE_MAX . '" value="' . $v('note') . '" placeholder="cth. nama staf / catatan"></label>'
            . $file('Resit', 'bank') . $file('Resit CDM', 'cdm') . '</div>'
            . '<p class="muted small">JPG, PNG, WEBP atau PDF, maks 5 MB setiap satu. Satu rekod sehari bagi setiap cawangan: tarikh yang sama akan mengemas kini rekod itu.</p>'
            . '<div class="fm-btn-row"><button type="submit">Simpan deposit</button><button type="button" class="ghost" data-fm-close>Batal</button></div></form></dialog>';
        $dialogs = '';
        $rows = '';
        foreach ($pg['rows'] as $r) {
            $sys = $r['_sys'] ?? null;
            $ok = $sys !== null && (int) $r['deposit_sen'] + (int) $r['balance_sen'] === (int) $sys;
            $links = trim(self::cdLink($r, 'bank', 'resit', $dialogs) . ' ' . self::cdLink($r, 'cdm', 'CDM', $dialogs)) . self::cdUpload($r, $csrf, $dialogs);
            $rows .= '<tr><td><strong>' . fe(date('d/m/Y', strtotime((string) $r['sales_date']))) . '</strong><span class="muted small">' . fe((string) $r['note']) . '</span></td><td>' . fe((string) $r['branch_name']) . '</td>'
                . '<td class="fm-num"><strong>RM ' . number_format((int) $r['deposit_sen'] / 100, 2) . '</strong><span class="muted small">Baki RM ' . number_format((int) $r['balance_sen'] / 100, 2) . '</span></td>'
                . '<td class="fm-num">RM ' . number_format(((int) ($sys ?? 0)) / 100, 2) . '</td><td><span class="fm-pill ' . ($ok ? 'fm-ok' : 'fm-warn') . '">' . ($ok ? 'Padan' : 'Beza') . '</span></td><td>' . $links . '</td></tr>';
        }
        $table = $rows === '' ? '<p class="muted">Tiada rekod deposit.</p>' : '<div class="fm-table-wrap"><table class="fm-list"><thead><tr><th>Tarikh</th><th>Cawangan</th><th class="fm-num">Deposit</th><th class="fm-num">Jualan sistem</th><th>Status</th><th>Resit</th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
        $q = ['view' => 'cash_deposit'] + ($branchSel > 0 ? ['branch' => (string) $branchSel] : []) + ($month !== '' ? ['month' => $month] : []);
        $pager = $pg['pages'] > 1
            ? FmRepairPages::roundPager((int) $pg['page'], (int) $pg['pages'], (int) $pg['total'], 'rekod', static fn (int $n): string => 'inventory.php?' . http_build_query($q + ['page' => $n]))
            : '';
        $stat = '';
        $tot = 0;
        foreach ($pg['stats'] ?? [] as $sr) {
            $tot += (int) $sr['sen'];
            $stat .= '<div class="fm-exp-sr"><span>' . fe((string) $sr['name']) . '</span><span>' . self::m((int) $sr['sen']) . '</span></div>';
        }
        $stat = '<aside class="panel fm-card fm-exp-stats"><div class="fm-section-head"><h3>Statistik deposit</h3></div><h4>Bulanan (' . fe(date('m/Y', strtotime(((string) ($pg['stat_month'] ?? date('Y-m'))) . '-01'))) . ')</h4><div class="fm-exp-stat">' . $stat
            . '<div class="fm-exp-sr fm-exp-stot"><span>Jumlah</span><strong>' . self::m($tot) . '</strong></div></div></aside>';
        return '<div class="fm-cd-ohead"><h2>Cash Deposit</h2><button type="button" class="fm-cd-addbtn" data-fm-open="cd-add">+ Tambah deposit</button></div>'
            . ($notice !== '' ? '<p class="fm-notice" role="status">' . fe($notice) . '</p>' : '') . ($problem !== '' ? '<p class="error" role="alert">' . fe($problem) . '</p>' : '')
            . '<section class="panel fm-card fm-cd-fbar"><form method="get" action="inventory.php" class="fm-cd-ofilter"><input type="hidden" name="view" value="cash_deposit">'
            . '<label>Cawangan<select name="branch">' . $fopts . '</select></label><label>Bulan<input type="month" name="month" value="' . fe($month) . '"></label><button type="submit" class="ghost">Tapis</button>'
            . '<span class="fm-cd-osum muted small">' . (int) $pg['total'] . ' rekod · Jumlah deposit <strong>RM ' . number_format($pg['sum'] / 100, 2) . '</strong></span></form></section><div class="fm-exp-wrap"><section class="panel fm-card fm-cd-otable">' . $table . $pager . '</section>' . $stat . '</div>' . $add . $dialogs;
    }
}
