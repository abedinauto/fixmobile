<?php
declare(strict_types=1);
// V2.64 Tiket aktif: tapis tarikh diterima + pager bulat 10 setiap halaman (tanpa DB, data rekaan).
ob_start();
require dirname(__DIR__) . '/private/repair-pages.php';
$fail = 0;
function pc(string $n, bool $ok): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $n . "\n"; if (!$ok) $fail++; }
$owner = ['id' => 1, 'role' => 'owner', 'branch_id' => null, 'active' => 1];
$rows = [];
for ($i = 1; $i <= 23; $i++) {
    $rows[] = ['id' => $i, 'ticket_no' => 'ZZB' . $i, 'status' => 'received', 'kind' => 'repair', 'customer_name' => 'C' . $i, 'customer_phone' => '0123', 'device_brand' => 'Apple', 'device_model' => 'M' . $i, 'issue' => 'x', 'part_qty' => 0, 'package_name' => null, 'tech_name' => null, 'age_min' => 5, 'late' => 0, 'due_at' => null, 'has_refund' => 0, 'created_date' => $i <= 15 ? '2026-12-15' : '2026-12-16', 'assigned_to' => null, 'branch_name' => 'X'];
}
$h = FmRepairPages::board($owner, $rows, false, 'tok', '', '', 1);
pc('halaman 1: 10 tiket', substr_count($h, 'class="fm-tno"') === 10 && str_contains($h, 'ZZB1<') && !str_contains($h, 'ZZB11<'));
pc('pager bulat 3 halaman', str_contains($h, 'fm-pager-round') && str_contains($h, 'pg=2') && str_contains($h, 'pg=3'));
$h3 = FmRepairPages::board($owner, $rows, false, 'tok', '', '', 3);
pc('halaman 3: 3 tiket', substr_count($h3, 'class="fm-tno"') === 3 && str_contains($h3, 'ZZB23<'));
pc('halaman melebihi had dikunci', substr_count(FmRepairPages::board($owner, $rows, false, 'tok', '', '', 99), 'class="fm-tno"') === 3);
$hd = FmRepairPages::board($owner, $rows, false, 'tok', '', '2026-12-16', 1);
pc('tapis tarikh: 8 tiket, kiraan Semua 8', substr_count($hd, 'class="fm-tno"') === 8 && str_contains($hd, 'Semua <span>8</span>') && str_contains($hd, 'Reset') && str_contains($hd, 'name="d" value="2026-12-16"'));
pc('tarikh tidak sah diabaikan', str_contains(FmRepairPages::board($owner, $rows, false, 'tok', '', '2026-13-45', 1), 'Semua <span>23</span>'));
pc('pautan status kekal tarikh', str_contains($hd, 'd=2026-12-16&amp;g='));
pc('penapis di bawah butang status', strpos($h, 'fm-board-filter') > strpos($h, 'fm-st-lewat') && strpos($h, 'fm-board-filter') < strpos($h, '<table'));
echo $fail === 0 ? "OK\n" : "$fail GAGAL\n";
exit($fail === 0 ? 0 : 1);
