<?php
declare(strict_types=1);
// V2.14 Advance & pinjaman staf: staf/admin mohon untuk diri sendiri; owner lulus/tolak/bayar.
require dirname(__DIR__) . '/private/staff.php';
require_once dirname(__DIR__) . '/private/repair-pages.php';
date_default_timezone_set('Asia/Kuala_Lumpur');
web_start();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) { http_response_code(405); exit; }

function ad_str(array $src, string $k, int $max = 60): string { return is_string($src[$k] ?? null) ? mb_substr(trim($src[$k]), 0, $max) : ''; }
function ad_rm(int|string|null $sen): string { return $sen === null ? '-' : 'RM ' . number_format((int) $sen / 100, 2); }
function ad_err(array $e, string $k): string { return isset($e[$k]) ? '<span class="error">' . fe($e[$k]) . '</span>' : ''; }
/** Tahun dipilih (?year=), hanya jika ada dalam senarai. */
function ad_year(array $years): int {
    $y = (int) ad_str($_GET, 'year', 4);
    return in_array($y, $years, true) ? $y : 0;
}

/** Dropdown tahun: Semua tahun + setiap tahun yang ada permohonan. */
function ad_year_select(array $years, int $year): string {
    $h = '<select name="year" aria-label="Tahun"><option value="">Semua tahun</option>';
    foreach ($years as $y) $h .= '<option value="' . $y . '"' . ($y === $year ? ' selected' : '') . '>' . $y . '</option>';
    return $h . '</select>';
}

function ad_pill(string $st): string {
    return '<span class="fm-pill fm-st fm-st-' . fe($st) . '">' . fe(FmStaffRequests::STATUSES[$st] ?? $st) . '</span>';
}
function ad_page(array $u, string $title, string $body, string $tab): never {
    $owner = FmStaffRequests::canDecide($u);
    $tabs = $owner ? ['pending' => ['advance.php', 'Menunggu'], 'approved' => ['advance.php?status=approved', 'Untuk dibayar'], 'all' => ['advance.php?status=all', 'Semua']]
        : ['mine' => ['advance.php', 'Permohonan saya'], 'advance' => ['advance.php?new=advance', 'Mohon advance'], 'loan' => ['advance.php?new=loan', 'Mohon pinjaman']];
    ?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><title><?=e($title)?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.312-hr-tambah"><script src="fm.js?v=2.312-hr-tambah" defer></script></head><body>
<?php fm_shell_start($u, 'advance', 'Advance & pinjaman / ' . $title); ?><div class="fm-repair fm-inv fm-adv"><nav class="fm-rtabs" aria-label="Advance & pinjaman"><?php foreach ($tabs as $k => [$url, $label]): ?><a href="<?=e($url)?>"<?=$k === $tab ? ' class="is-on" aria-current="page"' : ''?>><?=e($label)?></a><?php endforeach; ?></nav><?=$body?></div><?php fm_shell_end(); ?></body></html><?php
    exit;
}
// V2.312 HR/owner tambah advance atau pinjaman bagi staf yang tidak memohon sendiri (pop-up; rekod terus Diluluskan).
function ad_add_modal(string $kind, array $staff, array $st = []): string {
    $loan = $kind === 'loan';
    $v = ($st['in'] ?? []) + ['staff_id' => '', 'amount' => '', 'months' => '', 'reason' => '', 'reason_note' => '', 'note' => '', 'pay_method' => '', 'bank_name' => '', 'bank_acc' => ''];
    $er = $st['errors'] ?? [];
    $open = isset($st['kind']) && $st['kind'] === $kind;
    $sel = '<select name="staff_id" required><option value="">Pilih staf</option>';
    foreach ($staff as $s) $sel .= '<option value="' . (int) $s['id'] . '"' . ((string) $s['id'] === (string) $v['staff_id'] ? ' selected' : '') . '>' . fe($s['name'] . ($s['branch'] !== '' ? ' · ' . $s['branch'] : '')) . '</option>';
    $sel .= '</select>';
    $in = fn (string $label, string $name, string $attrs = '') => '<label>' . fe($label) . '<input name="' . $name . '" value="' . fe((string) $v[$name]) . '" ' . $attrs . '>' . ad_err($er, $name) . '</label>';
    $h = '<dialog class="fm-modal fm-adv-add" id="fm-add-' . $kind . '"' . ($open ? ' data-fm-showopen' : '') . ' aria-labelledby="fm-add-h-' . $kind . '"><form method="post" action="advance.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="kind" value="' . $kind . '">'
        . '<h3 id="fm-add-h-' . $kind . '">' . ($loan ? 'Tambah pinjaman staf' : 'Tambah advance staf') . '</h3>'
        . '<p class="muted small">Untuk staf yang tidak memohon sendiri. Rekod terus Diluluskan, masuk Untuk dibayar dan potongan gaji.</p>'
        . ($er ? '<p class="error" role="alert">Sila betulkan ralat di bawah.</p>' : '')
        . '<label>Staf' . $sel . ad_err($er, 'staff') . '</label><div class="fm-form-grid">';
    if ($loan) {
        $h .= $in($loan ? 'Jumlah pinjaman (RM)' : '', 'amount', 'required inputmode="decimal" placeholder="cth. 1500"') . $in('Tempoh (bulan)', 'months', 'required type="number" min="1" max="' . FmStaffRequests::MAX_MONTHS . '"')
            . '</div><fieldset class="fm-dmg"><legend>Sebab</legend>';
        foreach (FmStaffRequests::REASONS as $k => $label) $h .= '<label class="fm-chip"><input type="radio" name="reason" value="' . $k . '"' . ($v['reason'] === $k ? ' checked' : '') . '>' . fe($label) . '</label>';
        $h .= '</fieldset>' . ad_err($er, 'reason') . '<div class="fm-form-grid">' . $in('Sebab lain (jika Lain-lain)', 'reason_note', 'maxlength="120"') . $in('Catatan', 'note', 'maxlength="255"')
            . $in('Nama bank', 'bank_name', 'maxlength="40" placeholder="Kosong = ikut profil staf"') . $in('No. akaun bank', 'bank_acc', 'maxlength="24" inputmode="numeric" placeholder="Kosong = ikut profil staf"') . '</div>';
    } else {
        $pay = '<select name="pay_method"><option value="">Pilih</option>';
        foreach (FmStaffRequests::PAY as $k => $label) $pay .= '<option value="' . $k . '"' . ($v['pay_method'] === $k ? ' selected' : '') . '>' . fe($label) . '</option>';
        $h .= $in('Jumlah advance (RM)', 'amount', 'required inputmode="decimal" placeholder="cth. 200"') . '<label>Cara bayaran' . $pay . '</select>' . ad_err($er, 'pay_method') . '</label></div>'
            . '<div class="fm-form-grid">' . $in('Catatan', 'note', 'maxlength="255" placeholder="cth. Staf tidak sempat mohon"') . '</div><p class="muted small">Had advance: separuh gaji basic staf.</p>';
    }
    return $h . '<div class="fm-btn-row"><button type="submit" name="do" value="hr_add">Simpan</button><button type="button" class="ghost" data-fm-close>Batal</button></div></form></dialog>';
}
/** Pautan balik ke senarai (hanya advance.php dengan query mudah). */
function ad_back(string $b): string {
    return preg_match('/^advance\.php(\?[A-Za-z0-9=&_%+.\-]*)?$/', $b) ? $b : 'advance.php';
}
/** Butang tindakan sebaris untuk owner. */
function ad_actions(array $r, string $back): string {
    $id = (int) $r['id'];
    $f = '<input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back" value="' . fe($back) . '">';
    $h = '<div class="fm-acts">';
    if ($r['status'] === 'pending') {
        $h .= '<form method="post" action="advance.php">' . $f . '<button class="fm-act fm-act-ok" type="submit" name="do" value="approve" title="Lulus" aria-label="Lulus ' . fe(FmStaffRequests::no($r)) . '">&#10003;</button></form>'
            . '<details class="fm-pop"><summary class="fm-act fm-act-no" title="Tolak" aria-label="Tolak ' . fe(FmStaffRequests::no($r)) . '">&#10005;</summary><form method="post" action="advance.php">' . $f
            . '<label>Sebab tolak<input name="note" maxlength="255" required></label><button class="fm-btn-no" type="submit" name="do" value="reject">Tolak</button></form></details>'
            . '<a class="fm-act fm-act-edit" href="advance.php?id=' . $id . '&amp;edit=1" title="Edit" aria-label="Edit ' . fe(FmStaffRequests::no($r)) . '">&#9998;</a>';
    } elseif ($r['status'] === 'approved') {
        $h .= '<a class="fm-act fm-act-pay" href="advance.php?id=' . $id . '" title="Bayar" aria-label="Bayar ' . fe(FmStaffRequests::no($r)) . '">RM</a>';
    }
    $h .= '<a class="fm-act fm-act-view" href="advance.php?id=' . $id . '" title="Buka" aria-label="Buka ' . fe(FmStaffRequests::no($r)) . '">&#8599;</a>';
    if (in_array($r['status'], FmStaffRequests::DELETABLE, true)) {
        $h .= '<details class="fm-pop"><summary class="fm-act fm-act-del" title="Padam" aria-label="Padam ' . fe(FmStaffRequests::no($r)) . '">&#128465;</summary><form method="post" action="advance.php">' . $f
            . '<p class="small">Padam ' . fe(FmStaffRequests::no($r)) . '? Rekod disimpan sebagai "Dipadam" untuk audit.</p><label>Sebab (pilihan)<input name="note" maxlength="120"></label><button class="fm-btn-no" type="submit" name="do" value="delete">Ya, padam</button></form></details>';
    }
    return $h . '</div>';
}
function ad_table(array $rows, bool $owner, string $back = 'advance.php'): string {
    if (!$rows) return '<section class="panel fm-card"><p class="muted">Tiada permohonan.</p></section>';
    $bulk = $owner && array_filter($rows, fn ($r) => $r['status'] === 'approved');
    $h = '';
    if ($bulk) {
        $h .= '<form id="fm-bulk" class="fm-bulk" method="post" action="advance.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="back" value="' . fe($back) . '">'
            . '<span class="muted small">Tandakan permohonan <strong>Diluluskan</strong> untuk dibayar sekali gus.</span><span class="fm-bulk-count" data-fm-count hidden></span><button type="submit" name="do" value="bulk_review">Bayar yang dipilih</button></form>';
    }
    $h .= '<div class="fm-table-wrap fm-adv-wrap"><table class="fm-list fm-adv-list"><thead><tr>' . ($bulk ? '<th class="fm-chk"><input type="checkbox" data-fm-all="ids[]" aria-label="Pilih semua yang diluluskan"></th>' : '') . '<th>No.</th>' . ($owner ? '<th>Staf</th>' : '') . '<th>Jenis</th><th>Jumlah</th><th>Butiran</th><th>Status</th><th>Tarikh</th><th>' . ($owner ? 'Tindakan' : '') . '</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $det = $r['kind'] === 'loan' ? (int) $r['months'] . ' bulan · ' . ad_rm($r['monthly_sen']) . '/bulan<span class="muted small">' . fe(FmStaffRequests::REASONS[$r['reason']] ?? '-') . ($r['reason_note'] ? ': ' . fe($r['reason_note']) : '') . '</span>'
            : fe($r['pay_method'] ? FmStaffRequests::PAY[$r['pay_method']] : 'Cara bayaran belum dipilih') . ($r['note'] ? '<span class="muted small">' . fe($r['note']) . '</span>' : '');
        $h .= '<tr class="fm-st-row fm-st-' . fe($r['status']) . '">' . ($bulk ? '<td class="fm-chk">' . ($r['status'] === 'approved' ? '<input type="checkbox" name="ids[]" value="' . (int) $r['id'] . '" form="fm-bulk" data-sen="' . (int) $r['amount_sen'] . '" data-no="' . fe(FmStaffRequests::no($r)) . '" data-name="' . fe((string) $r['full_name']) . '" data-kind="' . fe($r['kind']) . '" data-kind-label="' . fe(FmStaffRequests::KINDS[$r['kind']]) . '" aria-label="Pilih ' . fe(FmStaffRequests::no($r)) . '">' : '') . '</td>' : '') . '<td><a class="fm-tno" href="advance.php?id=' . (int) $r['id'] . '">' . fe(FmStaffRequests::no($r)) . '</a></td>'
            . ($owner ? '<td><strong>' . fe($r['full_name']) . '</strong><span class="muted small">' . fe($r['branch_name'] ?? '-') . '</span></td>' : '')
            . '<td><span class="fm-kind fm-k-' . fe($r['kind']) . '">' . fe(FmStaffRequests::KINDS[$r['kind']]) . '</span></td><td><strong>' . ad_rm($r['amount_sen']) . '</strong></td><td>' . $det . '</td><td>' . ad_pill((string) $r['status']) . '</td>'
            . '<td>' . fe(date('d/m/Y H:i', strtotime((string) $r['created_at']))) . '</td><td>' . ($owner ? ad_actions($r, $back) : '<a class="btn ghost" href="advance.php?id=' . (int) $r['id'] . '">Buka</a>') . '</td></tr>';
    }
    return $h . '</tbody></table></div>' . ($bulk ? ad_bulk_modal($back) : '');
}
function ad_pay_select(): string {
    $sel = '<select name="pay_method" required><option value="">Pilih</option>';
    foreach (FmStaffRequests::PAY as $k => $label) $sel .= '<option value="' . fe($k) . '">' . fe($label) . '</option>';
    return $sel . '</select>';
}
// V2.18.2 pop-up sahkan bayaran atas senarai (fm.js isi baris yang dipilih). Tanpa JS, butang "Bayar yang dipilih" buka halaman sahkan seperti dulu.
// Pelayan tetap semak semula setiap id (mesti Diluluskan) dan CSRF.
function ad_bulk_modal(string $back): string {
    return '<dialog class="fm-modal" data-fm-bulk-modal aria-labelledby="fm-bulk-h"><form method="post" action="advance.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="back" value="' . fe($back) . '">'
        . '<h3 id="fm-bulk-h">Sahkan bayaran sekali gus</h3><div class="fm-adv-auto"><div><span class="muted small">Bilangan</span><strong data-fm-m-count></strong></div><div><span class="muted small">Jumlah</span><strong data-fm-m-total></strong></div></div>'
        . '<table class="fm-list fm-bulk-list"><thead><tr><th>No.</th><th>Staf</th><th>Jenis</th><th>Jumlah</th></tr></thead><tbody data-fm-m-rows></tbody></table>'
        . '<label>Cara bayaran (untuk semua)' . ad_pay_select() . '</label>'
        . '<div class="fm-btn-row"><button type="submit" name="do" value="bulk_paid" data-fm-m-go>Sahkan bayar</button><button type="button" class="ghost" data-fm-m-close>Batal</button></div></form></dialog>';
}
function ad_form(array $u, string $kind, array $me, array $old = [], array $errors = [], ?int $preview = null): string {
    $v = $old + ['amount' => '', 'months' => '', 'reason' => '', 'reason_note' => '', 'note' => '', 'pay_method' => '', 'bank_name' => $me['bank_name'], 'bank_acc' => $me['bank_acc']];
    $now = new DateTimeImmutable('now');
    $in = fn (string $label, string $name, string $attrs = '') => '<label>' . fe($label) . '<input name="' . $name . '" value="' . fe($v[$name]) . '" ' . $attrs . '>' . ad_err($errors, $name) . '</label>';
    $h = '<form class="panel fm-card fm-narrow" method="post" action="advance.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="kind" value="' . $kind . '">'
        . '<h3>' . ($kind === 'loan' ? 'Permohonan pinjaman' : 'Permohonan advance') . '</h3>'
        . ($errors ? '<p class="error" role="alert">Sila betulkan ralat di bawah.</p>' : '')
        . '<div class="fm-adv-auto"><div><span class="muted small">Nama</span><strong>' . fe($me['name']) . '</strong></div><div><span class="muted small">Tarikh</span><strong>' . $now->format('d/m/Y') . '</strong></div><div><span class="muted small">Masa</span><strong>' . $now->format('H:i') . '</strong></div></div>'
        . '<div class="fm-form-grid">';
    if ($kind === 'loan') {
        $h .= $in('Jumlah pinjaman (RM)', 'amount', 'required inputmode="decimal" placeholder="cth. 1500" data-adv="amount"') . $in('Tempoh (bulan)', 'months', 'required type="number" min="1" max="' . FmStaffRequests::MAX_MONTHS . '" placeholder="cth. 6" data-adv="months"')
            . '</div><div class="fm-adv-monthly"><span class="muted small">Bayaran balik sebulan</span><strong data-adv="out" aria-live="polite">' . ($preview !== null ? ad_rm($preview) . ' / bulan' : 'RM - / bulan') . '</strong><button class="ghost" type="submit" name="do" value="preview" formnovalidate data-adv="btn">Kira RM/bulan</button></div>'
            . '<fieldset class="fm-dmg"><legend>Sebab</legend>';
        foreach (FmStaffRequests::REASONS as $k => $label) $h .= '<label class="fm-chip"><input type="radio" name="reason" value="' . $k . '"' . ($v['reason'] === $k ? ' checked' : '') . '>' . fe($label) . '</label>';
        $h .= '</fieldset>' . ad_err($errors, 'reason') . '<div class="fm-form-grid">' . $in('Sebab lain (jika Lain-lain)', 'reason_note', 'maxlength="120"') . '<span></span>'
            . $in('Nama bank', 'bank_name', 'required maxlength="40"') . $in('No. akaun bank', 'bank_acc', 'required maxlength="24" inputmode="numeric"') . '</div>'
            . '<p class="muted small">Bank diisi dari profil anda. Tukar jika mahu wang dimasukkan ke akaun lain.</p>';
    } else {
        $sel = '<select name="pay_method"><option value="">Pilih</option>';
        foreach (FmStaffRequests::PAY as $k => $label) $sel .= '<option value="' . $k . '"' . ($v['pay_method'] === $k ? ' selected' : '') . '>' . fe($label) . '</option>';
        $h .= '<label>Jumlah advance (RM)<input name="amount" value="' . fe($v['amount']) . '" required inputmode="decimal" placeholder="cth. 200">'
            . (isset($errors['amount']) ? ad_err($errors, 'amount') : '<span class="muted small">Jumlah advance maksimum ialah separuh gaji basic' . (($cap = FmStaffRequests::advanceMax($me['salary_sen'])) !== null ? ' (RM ' . number_format($cap / 100, 2) . ')' : '') . '.</span>') . '</label>'
            . '<label>Cara bayaran' . $sel . '</select>' . ad_err($errors, 'pay_method') . '</label></div>'
            . '<div class="fm-form-grid">' . $in('Catatan', 'note', 'maxlength="255" placeholder="cth. Kecemasan keluarga"') . '</div>'
            . '<p class="muted small">Status akan dikemas kini oleh owner selepas semakan.</p>';
    }
    return $h . '<button type="submit" name="do" value="submit" class="fm-big-btn">Hantar</button></form>';
}
function ad_detail(array $u, array $r, string $error = ''): string {
    $owner = FmStaffRequests::canDecide($u);
    $csrf = '<input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="id" value="' . (int) $r['id'] . '">';
    $row = fn (string $k, string $v) => '<dt>' . fe($k) . '</dt><dd>' . $v . '</dd>';
    $h = '<div class="fm-thead"><h2>' . fe(FmStaffRequests::no($r)) . '</h2>' . ad_pill((string) $r['status']) . '<span class="fm-kind fm-k-' . fe($r['kind']) . '">' . fe(FmStaffRequests::KINDS[$r['kind']]) . '</span></div>'
        . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
        . '<section class="panel fm-card fm-narrow"><dl>' . $row('Nama', fe($r['full_name'])) . $row('Cawangan', fe($r['branch_name'] ?? '-'))
        . $row('Dihantar', fe(date('d/m/Y H:i', strtotime((string) $r['created_at'])))) . $row('Jumlah', '<strong>' . ad_rm($r['amount_sen']) . '</strong>');
    if ($r['kind'] === 'loan') {
        $h .= $row('Tempoh', (int) $r['months'] . ' bulan') . $row('RM/bulan', ad_rm($r['monthly_sen'])) . $row('Sebab', fe((FmStaffRequests::REASONS[$r['reason']] ?? '-') . ($r['reason_note'] ? ': ' . $r['reason_note'] : '')))
            . $row('Bank', fe($r['bank_name'] ?? '-')) . $row('No. akaun', fe($r['bank_acc'] ?? ($r['bank_acc_last4'] ? '****' . $r['bank_acc_last4'] : '-')));
    } else {
        $h .= $row('Catatan', fe($r['note'] ?? '-'));
    }
    $h .= $row('Cara bayaran', fe($r['pay_method'] ? FmStaffRequests::PAY[$r['pay_method']] : '-'))
        . ($r['decided_at'] ? $row('Keputusan', fe(date('d/m/Y H:i', strtotime((string) $r['decided_at']))) . ($r['decision_note'] ? ' · ' . fe($r['decision_note']) : '')) : '')
        . ($r['paid_at'] ? $row('Dibayar', fe(date('d/m/Y H:i', strtotime((string) $r['paid_at'])))) : '') . '</dl></section>';
    if ($owner && $r['status'] === 'pending') {
        $h .= '<form class="panel fm-card fm-narrow" method="post" action="advance.php">' . $csrf . '<h3>Keputusan</h3><label>Catatan (wajib jika tolak)<input name="note" maxlength="255"></label>'
            . '<div class="fm-btn-row"><button type="submit" name="do" value="approve">Lulus</button><button class="ghost" type="submit" name="do" value="reject">Tolak</button></div></form>';
    } elseif ($owner && $r['status'] === 'approved') {
        $sel = '<select name="pay_method">';
        foreach (FmStaffRequests::PAY as $k => $label) $sel .= '<option value="' . $k . '"' . ($r['pay_method'] === $k ? ' selected' : '') . '>' . fe($label) . '</option>';
        $h .= '<form class="panel fm-card fm-narrow inline" method="post" action="advance.php">' . $csrf . '<label class="grow">Cara bayaran' . $sel . '</select></label><button type="submit" name="do" value="paid">Tanda dibayar</button></form>';
    }
    if ($owner && $r['status'] === 'pending') $h .= '<p class="fm-narrow"><a class="btn ghost" href="advance.php?id=' . (int) $r['id'] . '&amp;edit=1">Edit jumlah / catatan</a></p>';
    if ($owner && in_array($r['status'], FmStaffRequests::DELETABLE, true)) {
        $h .= '<form class="panel fm-card fm-narrow" method="post" action="advance.php">' . $csrf . '<h3>Padam permohonan</h3><p class="muted small">Rekod tidak dibuang; status jadi "Dipadam" untuk audit. Permohonan yang sudah dibayar tidak boleh dipadam.</p>'
            . '<label>Sebab (pilihan)<input name="note" maxlength="120"></label><button class="fm-btn-no" type="submit" name="do" value="delete">Padam</button></form>';
    }
    if (!$owner && $r['status'] === 'pending') {
        $h .= '<form class="fm-narrow" method="post" action="advance.php">' . $csrf . '<button class="ghost" type="submit" name="do" value="cancel">Batal permohonan</button></form>';
    }
    return '<p><a class="fm-back" href="advance.php">&larr; Senarai</a></p>' . $h;
}

function ad_bulk(array $rows, string $back, string $error = ''): string {
    $total = array_sum(array_map(fn ($r) => (int) $r['amount_sen'], $rows));
    $h = '<form class="panel fm-card fm-narrow" method="post" action="advance.php"><input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="back" value="' . fe($back) . '">'
        . '<h3>Sahkan bayaran sekali gus</h3>' . ($error !== '' ? '<p class="error" role="alert">' . fe($error) . '</p>' : '')
        . '<div class="fm-adv-auto"><div><span class="muted small">Bilangan</span><strong>' . count($rows) . ' permohonan</strong></div><div><span class="muted small">Jumlah</span><strong>' . ad_rm($total) . '</strong></div></div>'
        . '<table class="fm-list fm-bulk-list"><thead><tr><th>No.</th><th>Staf</th><th>Jenis</th><th>Jumlah</th></tr></thead><tbody>';
    foreach ($rows as $r) $h .= '<tr><td><input type="hidden" name="ids[]" value="' . (int) $r['id'] . '">' . fe(FmStaffRequests::no($r)) . '</td><td>' . fe($r['full_name']) . '</td><td><span class="fm-kind fm-k-' . fe($r['kind']) . '">' . fe(FmStaffRequests::KINDS[$r['kind']]) . '</span></td><td><strong>' . ad_rm($r['amount_sen']) . '</strong></td></tr>';
    return '<p><a class="fm-back" href="' . fe($back) . '">&larr; Senarai</a></p>' . $h . '</tbody></table><label>Cara bayaran (untuk semua)' . ad_pay_select() . '</label>'
        . '<div class="fm-btn-row"><button type="submit" name="do" value="bulk_paid">Sahkan bayar ' . count($rows) . ' permohonan</button><a class="btn ghost" href="' . fe($back) . '">Batal</a></div></form>';
}
function ad_edit(array $r, array $old = [], array $errors = []): string {
    $v = $old + ['amount' => number_format((int) $r['amount_sen'] / 100, 2, '.', ''), 'months' => (string) ($r['months'] ?? ''), 'note' => (string) ($r['note'] ?? '')];
    $h = '<p><a class="fm-back" href="advance.php?id=' . (int) $r['id'] . '">&larr; ' . fe(FmStaffRequests::no($r)) . '</a></p><form class="panel fm-card fm-narrow" method="post" action="advance.php">'
        . '<input type="hidden" name="csrf" value="' . fe(csrf()) . '"><input type="hidden" name="id" value="' . (int) $r['id'] . '">'
        . '<h3>Edit ' . fe(FmStaffRequests::no($r)) . ' · ' . fe($r['full_name']) . '</h3>' . ($errors ? '<p class="error" role="alert">Sila betulkan ralat di bawah.</p>' : '')
        . '<label>Jumlah (RM)<input name="amount" required inputmode="decimal" value="' . fe($v['amount']) . '"' . ($r['kind'] === 'loan' ? ' data-adv="amount"' : '') . '>' . ad_err($errors, 'amount') . '</label>';
    if ($r['kind'] === 'loan') {
        $h .= '<label>Tempoh (bulan)<input name="months" required type="number" min="1" max="' . FmStaffRequests::MAX_MONTHS . '" value="' . fe($v['months']) . '" data-adv="months">' . ad_err($errors, 'months') . '</label>'
            . '<p class="muted small">RM/bulan: <strong data-adv="out">' . ad_rm($r['monthly_sen']) . '</strong></p>';
    }
    return $h . '<label>Catatan<input name="note" maxlength="255" value="' . fe($v['note']) . '">' . ad_err($errors, 'note') . '</label>'
        . '<div class="fm-btn-row"><button type="submit" name="do" value="edit">Simpan</button><a class="btn ghost" href="advance.php?id=' . (int) $r['id'] . '">Batal</a></div></form>';
}

try {
    $pdo = db();
    $u = current_user($pdo);
    if (!$u) redirect('index.php');
    $svc = new FmStaffRequests($pdo);
    $owner = FmStaffRequests::canDecide($u);
    if (!$owner && !FmStaffRequests::canRequest($u)) fail_page(403);
    $notice = (string) ($_SESSION['adv_notice'] ?? '');
    unset($_SESSION['adv_notice']);

    $hrAdd = null;
    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        $do = ad_str($_POST, 'do', 12);
        $in = array_map(static fn ($v) => is_string($v) ? $v : '', $_POST);
        if ($do === 'hr_add') {
            if (!$owner) fail_page(403);
            $kind = ad_str($_POST, 'kind', 8) === 'loan' ? 'loan' : 'advance';
            $sid = ctype_digit(ad_str($_POST, 'staff_id', 12)) ? (int) $_POST['staff_id'] : 0;
            $res = $svc->addFor($u, $sid, $kind, $in);
            if ($res['ok']) {
                $_SESSION['adv_notice'] = ($kind === 'loan' ? 'Pinjaman' : 'Advance') . ' ditambah dan terus diluluskan (Untuk dibayar).';
                redirect('advance.php?status=approved');
            }
            http_response_code(422);
            $hrAdd = ['kind' => $kind, 'in' => $in + ['staff_id' => (string) $sid], 'errors' => $res['errors']];
        }
        if ($hrAdd === null) {
        if ($do === 'submit' || $do === 'preview') {
            if (!FmStaffRequests::canRequest($u)) fail_page(403);
            $kind = ad_str($_POST, 'kind', 8) === 'loan' ? 'loan' : 'advance';
            $me = $svc->me($u);
            if ($do === 'preview') {
                $c = $svc->check($kind, $in);
                $pv = isset($c['errors']['amount']) || isset($c['errors']['months']) ? null : $c['vals']['monthly_sen'];
                ad_page($u, 'Mohon pinjaman', ad_form($u, $kind, $me, $in, array_intersect_key($c['errors'], ['amount' => 1, 'months' => 1]), $pv), $kind);
            }
            $res = $svc->submit($u, $kind, $in);
            if (!$res['ok']) { http_response_code(422); ad_page($u, $kind === 'loan' ? 'Mohon pinjaman' : 'Mohon advance', ad_form($u, $kind, $me, $in, $res['errors']), $kind); }
            $_SESSION['adv_notice'] = 'Permohonan dihantar. Owner akan semak.';
            redirect('advance.php?id=' . $res['id']);
        }
        if ($do === 'bulk_review' || $do === 'bulk_paid') {
            if (!$owner) fail_page(403);
            $ids = array_values(array_filter(array_map(static fn ($v) => is_string($v) && ctype_digit($v) ? (int) $v : 0, is_array($_POST['ids'] ?? null) ? $_POST['ids'] : [])));
            $back = ad_back(ad_str($_POST, 'back', 300) ?: 'advance.php?status=approved');
            $rows = array_values(array_filter(array_map(fn (int $i) => $svc->find($u, $i), array_slice(array_unique($ids), 0, 200)), fn ($r) => $r !== null && $r['status'] === 'approved'));
            if (!$rows) { $_SESSION['adv_notice'] = 'Tiada permohonan diluluskan dipilih.'; redirect($back); }
            if ($do === 'bulk_paid') {
                $pm = ad_str($_POST, 'pay_method', 10);
                if (!isset(FmStaffRequests::PAY[$pm])) { http_response_code(422); ad_page($u, 'Bayar sekali gus', ad_bulk($rows, $back, 'Pilih cara bayaran.'), 'approved'); }
                $res = $svc->payMany($u, array_map(fn ($r) => (int) $r['id'], $rows), $pm);
                $_SESSION['adv_notice'] = count($res['done']) . ' permohonan ditanda dibayar.' . ($res['failed'] ? ' ' . count($res['failed']) . ' gagal (status sudah berubah).' : '');
                redirect($back);
            }
            ad_page($u, 'Bayar sekali gus', ad_bulk($rows, $back), 'approved');
        }
        $id = ctype_digit(ad_str($_POST, 'id', 12)) ? (int) $_POST['id'] : 0;
        if ($do === 'edit') {
            if (!$owner) fail_page(403);
            $r = $svc->find($u, $id);
            if ($r === null) { http_response_code(404); ad_page($u, 'Tidak dijumpai', '<p class="muted">Permohonan tidak dijumpai.</p>', ''); }
            $res = $svc->edit($u, $id, $in);
            if (!$res['ok']) { http_response_code(422); ad_page($u, 'Edit ' . FmStaffRequests::no($r), ad_edit($r, $in, $res['errors']), ''); }
            $_SESSION['adv_notice'] = 'Permohonan dikemas kini.';
            redirect('advance.php?id=' . $id);
        }
        $res = $svc->act($u, $id, $do, ad_str($_POST, 'note', 255), ad_str($_POST, 'pay_method', 10));
        if (!$res['ok']) {
            $r = $svc->find($u, $id);
            if ($r === null) { http_response_code(404); ad_page($u, 'Tidak dijumpai', '<p class="muted">Permohonan tidak dijumpai.</p>', ''); }
            http_response_code(422);
            ad_page($u, FmStaffRequests::no($r), ad_detail($u, $r, (string) $res['error']), '');
        }
        $_SESSION['adv_notice'] = ['approve' => 'Permohonan diluluskan.', 'reject' => 'Permohonan ditolak.', 'paid' => 'Ditanda dibayar.', 'cancel' => 'Permohonan dibatalkan.', 'delete' => 'Permohonan dipadam.'][$do] ?? 'Disimpan.';
        $back = ad_str($_POST, 'back', 300);
        redirect($back !== '' ? ad_back($back) : ($do === 'delete' ? 'advance.php' : 'advance.php?id=' . $id));
        }
    }

    $msg = $notice !== '' ? '<p class="fm-notice" role="status">' . fe($notice) . '</p>' : '';
    if ($hrAdd === null && isset($_GET['id'])) {
        $r = ctype_digit(ad_str($_GET, 'id', 12)) ? $svc->find($u, (int) $_GET['id']) : null;
        if ($r === null) { http_response_code(404); ad_page($u, 'Tidak dijumpai', '<p class="muted">Permohonan tidak dijumpai.</p>', ''); }
        if ($owner && isset($_GET['edit']) && $r['status'] === 'pending') ad_page($u, 'Edit ' . FmStaffRequests::no($r), ad_edit($r), '');
        ad_page($u, FmStaffRequests::no($r), $msg . ad_detail($u, $r), '');
    }
    $new = ad_str($_GET, 'new', 8);
    if (!$owner && isset(FmStaffRequests::KINDS[$new])) ad_page($u, $new === 'loan' ? 'Mohon pinjaman' : 'Mohon advance', ad_form($u, $new, $svc->me($u)), $new);
    if ($owner) {
        $st = ad_str($_GET, 'status', 10);
        $status = isset(FmStaffRequests::STATUSES[$st]) || $st === 'all' ? $st : 'pending';
        $tab = in_array($status, ['pending', 'approved', 'all'], true) ? $status : '';
        $kind = ad_str($_GET, 'kind', 8);
        $kind = isset(FmStaffRequests::KINDS[$kind]) ? $kind : '';
        $years = $svc->years($u);
        $year = ad_year($years);
        $s = $svc->stats($u);
        $cards = '<div class="fm-mini-stats fm-inv-stats">'
            . '<div class="fm-mini fm-st-card fm-st-pending"><span><span class="muted small">Menunggu keputusan</span><strong>' . $s['pending'] . '</strong><span class="muted small">' . ad_rm($s['pending_sen']) . '</span></span></div>'
            . '<div class="fm-mini fm-st-card fm-st-approved"><span><span class="muted small">Diluluskan, belum bayar</span><strong>' . $s['approved'] . '</strong></span></div>'
            . '<div class="fm-mini fm-st-card fm-st-rejected"><span><span class="muted small">Ditolak bulan ini</span><strong>' . $s['rejected_month'] . '</strong></span></div>'
            . '<div class="fm-mini fm-st-card fm-st-paid"><span><span class="muted small">Advance dibayar bulan ini</span><strong>' . ad_rm($s['advance_month_sen']) . '</strong></span></div>'
            . '<div class="fm-mini"><span><span class="muted small">Potongan pinjaman sebulan</span><strong>' . ad_rm($s['loan_monthly_sen']) . '</strong></span></div>';
        if ($year) {
            $yp = $svc->yearPaid($u, $year);
            $cards .= '<div class="fm-mini fm-st-card fm-st-paid"><span><span class="muted small">Dibayar tahun ' . $year . '</span><strong>' . ad_rm($yp['advance_sen'] + $yp['loan_sen']) . '</strong><span class="muted small">Advance ' . ad_rm($yp['advance_sen']) . ' · Pinjaman ' . ad_rm($yp['loan_sen']) . '</span></span></div>';
        }
        $cards .= '</div>';
        $search = ad_str($_GET, 'q', 60);
        $branches = $svc->branches();
        $branch = (int) ad_str($_GET, 'branch', 9);
        if (!in_array($branch, array_map(fn ($b) => (int) $b['id'], $branches), true)) $branch = 0;
        $url = static function (array $over) use ($status, $kind, $year, $search, $branch): string {
            $q = array_filter(array_merge(['status' => $status, 'kind' => $kind, 'year' => $year ?: '', 'q' => $search, 'branch' => $branch ?: ''], $over), fn ($v) => $v !== '' && $v !== 0);
            return 'advance.php?' . http_build_query($q);
        };
        $filter = '<nav class="fm-filter" aria-label="Jenis">';
        foreach (['' => 'Semua jenis'] + FmStaffRequests::KINDS as $k => $label) $filter .= '<a href="' . fe($url(['kind' => $k])) . '" class="' . ($k ? 'fm-kind-f fm-k-' . $k : '') . ($kind === $k ? ' is-on' : '') . '">' . fe($label) . '</a>';
        $filter .= '</nav>';
        $opts = '<option value="">Semua cawangan</option>';
        foreach ($branches as $b) $opts .= '<option value="' . (int) $b['id'] . '"' . ((int) $b['id'] === $branch ? ' selected' : '') . '>' . fe($b['name']) . '</option>';
        $sopts = '<option value="all">Semua status</option>';
        foreach (FmStaffRequests::STATUSES as $k => $label) $sopts .= '<option value="' . $k . '"' . ($k === $status ? ' selected' : '') . '>' . fe($label) . '</option>';
        $filter .= '<form class="filters fm-adv-search" method="get" action="advance.php" data-fm-auto>'
            . ($kind ? '<input type="hidden" name="kind" value="' . fe($kind) . '">' : '')
            . '<input type="search" name="q" placeholder="Cari nama staf" maxlength="60" value="' . fe($search) . '"><select name="branch" aria-label="Cawangan">' . $opts . '</select><select name="status" aria-label="Status">' . $sopts . '</select>' . ad_year_select($years, $year) . '<button type="submit">Tapis</button>'
            . ($search !== '' || $branch || $year || !in_array($status, ['pending', 'approved', 'all'], true) ? '<a class="btn ghost" href="' . fe($url(['q' => '', 'branch' => '', 'year' => '', 'status' => 'all'])) . '">Reset</a>' : '') . '</form>';
        $staffOpts = $svc->staffOptions();
        ad_page($u, 'Permohonan staf', $msg . '<div class="row"><h2>Advance & pinjaman staf</h2><div class="fm-btn-row"><button type="button" data-fm-open="fm-add-advance">+ Advance</button><button type="button" data-fm-open="fm-add-loan">+ Pinjaman</button></div></div>' . ad_add_modal('advance', $staffOpts, $hrAdd ?? []) . ad_add_modal('loan', $staffOpts, $hrAdd ?? []) . $cards . $filter . ad_table($svc->list($u, $status === 'all' ? '' : $status, $kind, 0, $year, $search, $branch), true, $url([])), $tab);
    }
    $years = $svc->years($u);
    $year = ad_year($years);
    ad_page($u, 'Permohonan saya', $msg . '<div class="row"><h2>Permohonan saya</h2><div class="fm-btn-row"><a class="btn" href="advance.php?new=advance">+ Advance</a><a class="btn" href="advance.php?new=loan">+ Pinjaman</a></div></div>' . ($years ? '<form class="filters fm-adv-year" method="get" action="advance.php" data-fm-auto>' . ad_year_select($years, $year) . '<button type="submit">Tapis</button></form>' : '') . ad_table($svc->list($u, '', '', 0, $year), false), 'mine');
} catch (Throwable $ex) {
    error_log('Fix Mobile testing staff requests unavailable: ' . $ex::class);
    fail_page(503);
}
