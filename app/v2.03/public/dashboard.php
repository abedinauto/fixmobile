<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/auth.php';
web_start();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { http_response_code(405); exit; }
try { $u = current_user(db()); if (!$u) redirect('index.php'); }
catch (Throwable $ex) { error_log('Fix Mobile testing dashboard unavailable'); fail_page(503); }
$modules = role_modules($u['role']);
?>
<!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Dashboard | Fix Mobile V2.04</title><link rel="stylesheet" href="style.css"></head><body><header><div class="brand">FIX <b>MOBILE</b><small>BUSINESS MANAGEMENT</small></div><form method="post" action="logout.php"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><button type="submit" class="ghost">Log keluar</button></form></header><main class="dashboard"><p class="kicker">FIX MOBILE / V2.04</p><h2>Dashboard <?=e(ucfirst($u['role']))?></h2><p class="muted">Selamat datang, <?=e($u['username'])?>. Akaun testing.</p><?php if ($u['role'] === 'owner'): ?><p><a class="link-button" href="staff.php">Urus akaun staff</a></p><?php endif; ?><div class="panel"><h3>Modul mengikut peranan</h3><div class="grid"><?php foreach ($modules as $module): ?><div class="tile"><strong><?=e($module)?></strong><p class="muted small">Belum disambungkan</p></div><?php endforeach; ?></div></div><p class="muted small">Login dan akses akaun disediakan; modul operasi dan statistik belum disambungkan. Tiada transaksi sebenar.</p></main><footer>FIX MOBILE V2.04 · TESTING</footer></body></html>
