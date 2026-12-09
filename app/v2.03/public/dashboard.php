<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/auth.php';
web_start();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { http_response_code(405); exit; }
try { $u = current_user(db()); if (!$u) redirect('index.php'); }
catch (Throwable $ex) { error_log('Fix Mobile testing dashboard unavailable'); fail_page(503); }
$menu = fm_navigation($u['role']);
$active = fm_section($_GET['module'] ?? null, $menu, 'home');
if ($active === null) fail_page(403);
if ($active === 'staff') redirect('staff.php');
if ($active === 'repair') redirect('repair.php');
$title = $active === 'home' ? 'Dashboard '.ucfirst($u['role']) : $menu[$active][0];
?>
<!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=e($title)?> | Fix Mobile</title><link rel="stylesheet" href="style.css"></head><body>
<?php fm_shell_start($u,$active,$title); ?>
<p class="kicker">FIX MOBILE / TESTING</p><h2><?=e($title)?></h2>
<?php if ($active === 'home'): ?><p class="muted">Selamat datang, <?=e($u['username'])?>.</p><section class="panel"><h3>Modul mengikut peranan</h3><div class="grid"><?php foreach ($menu as $id=>$item): ?><a class="tile fm-module" href="<?=e($id==='staff'?'staff.php':($id==='repair'?'repair.php':'dashboard.php?module='.$id))?>"><strong><?=e($item[0])?></strong><p class="muted small"><?=$id==='staff'?'Urus akaun staff':($id==='repair'?'Tiket, alat ganti, bayaran':'Belum disambungkan')?></p></a><?php endforeach; ?></div></section><?php else: ?><section class="panel"><h3><?=e($title)?></h3><p class="muted">Ruang modul sedang disediakan. Tiada transaksi atau rekod sebenar dipaparkan.</p><a class="link-button" href="dashboard.php">Kembali ke dashboard</a></section><?php endif; ?>
<p class="muted small">Fix Mobile · Testing sahaja. Modul operasi belum disambungkan.</p><?php fm_shell_end(); ?></body></html>
