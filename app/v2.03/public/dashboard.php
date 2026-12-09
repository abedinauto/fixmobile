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
$facts = [];
if ($active === 'home' && isset($menu['staff'])) {
    try { foreach (db()->query("SELECT active, COUNT(*) AS n FROM fm_v2_users WHERE role = 'staff' GROUP BY active") as $r) $facts[(int)$r['active'] === 1 ? 'staff_active' : 'staff_inactive'] = (int)$r['n']; $facts += ['staff_active'=>0,'staff_inactive'=>0]; }
    catch (Throwable $ex) { error_log('Fix Mobile testing dashboard staff count unavailable'); $facts = []; }
}
$title = $active === 'home' ? 'Dashboard '.ucfirst($u['role']) : $menu[$active][0];
?>
<!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=e($title)?> | Fix Mobile</title><link rel="stylesheet" href="style.css"></head><body>
<?php fm_shell_start($u,$active,$title); ?>
<?php if ($active === 'home'): fm_dashboard_home($u, $menu, $facts); else: ?><p class="kicker">FIX MOBILE / TESTING</p><h2><?=e($title)?></h2><section class="panel"><h3><?=e($title)?></h3><p class="muted">Ruang modul sedang disediakan. Tiada transaksi atau rekod sebenar dipaparkan.</p><a class="link-button" href="dashboard.php">Kembali ke dashboard</a></section><?php endif; ?>
<p class="muted small">Fix Mobile · Testing sahaja. Modul operasi belum disambungkan.</p><?php fm_shell_end(); ?></body></html>
