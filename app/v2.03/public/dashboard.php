<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/auth.php';
if (($_GET['icon'] ?? '') === '1') fm_serve_icon();
web_start();
$isSettings = ($_GET['module'] ?? '') === 'settings';
$isProfit = ($_GET['module'] ?? '') === 'reports' && ($_GET['r'] ?? '') === 'profit';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' && !(($isSettings || $isProfit) && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST')) { http_response_code(405); exit; }
try { $u = current_user(db()); if (!$u) redirect('index.php'); }
catch (Throwable $ex) { error_log('Fix Mobile testing dashboard unavailable'); fail_page(503); }
if (($_GET['logo'] ?? '') === '1') fm_serve_logo();
if (($_GET['fmmark'] ?? '') === '1') fm_serve_fmmark();
$menu = fm_navigation($u['role'], fm_is_counter($u));
$active = ($_GET['module'] ?? '') === 'notif' ? 'notif' : fm_section($_GET['module'] ?? null, $menu, 'home');
if ($active === null) fail_page(403);
if ($active === 'settings' && $u['role'] !== 'owner') fail_page(403);
if ($active === 'finance' && !in_array($u['role'], ['owner', 'admin'], true)) fail_page(403);
if ($active === 'reports' && $isProfit) { if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') fm_profit_target_post($u); if (($_GET['csv'] ?? '') === '1') fm_profit_csv($u); }
if ($active === 'reports' && ($_GET['r'] ?? '') === 'fin' && ($_GET['csv'] ?? '') === '1') fm_fin_csv($u);
if ($active === 'staff') redirect('staff.php');
if ($active === 'repair') redirect('repair.php');
if ($active === 'inventory') redirect('inventory.php');
$settingsHtml = $active === 'settings' ? fm_settings_page($u) : '';
$title = $active === 'home' ? 'Dashboard '.fm_role_label((string)$u['role']) : ($active === 'notif' ? 'Notifikasi' : $menu[$active][0]);
?>
<!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="dashboard.php?icon=1"><title><?=e($title)?> | Fix Mobile</title><link rel="stylesheet" href="style.css?v=2.362-menu-hitam-kuning"></head><body>
<?php fm_shell_start($u,$active,$title); ?>
<?php if ($active === 'home'): fm_dashboard_home($u, $menu); elseif ($active === 'notif'): try { echo FmNotify::page(db(), $u, array_keys($menu)); } catch (Throwable $ex) { error_log('Fix Mobile notifications failed'); echo '<section class="panel"><p class="muted">Notifikasi tidak dapat dimuatkan.</p></section>'; } elseif ($active === 'settings'): echo $settingsHtml; elseif ($active === 'reports'): try { $opsK = fm_ops_key(); if (!in_array($_GET['r'] ?? '', ['profit', 'fin'], true)) echo fm_ops_tabs($opsK); if (($_GET['r'] ?? '') === 'ops') echo fm_ops_home(); elseif (($_GET['r'] ?? '') === 'status') fm_status_report_page($u, db()); elseif (($_GET['r'] ?? '') === 'tech') fm_tech_report_page($u, db()); elseif (($_GET['r'] ?? '') === 'opay') fm_opay_report_page($u, db()); elseif (($_GET['r'] ?? '') === 'profit') fm_profit_report_page($u, db()); elseif (($_GET['r'] ?? '') === 'fin') fm_fin_report_page($u, db()); else fm_sales_report_page($u, db()); } catch (Throwable $ex) { error_log('Fix Mobile sales report failed'); echo '<p class="muted">Laporan tidak dapat dimuatkan.</p>'; } elseif ($active === 'finance'): try { fm_finance_page($u, db()); } catch (Throwable $ex) { error_log('Fix Mobile finance summary failed'); echo '<section class="panel"><p class="muted">Ringkasan kewangan tidak dapat dimuat.</p></section>'; } else: ?><p class="kicker">FIX MOBILE / TESTING</p><h2><?=e($title)?></h2><section class="panel"><h3><?=e($title)?></h3><p class="muted">Ruang modul sedang disediakan. Tiada transaksi atau rekod sebenar dipaparkan.</p><a class="fm-back" href="dashboard.php">Kembali ke dashboard</a></section><?php endif; ?>
<?php if ($active !== 'finance' && $active !== 'reports' && $active !== 'notif'): ?><p class="muted small">Fix Mobile · Testing sahaja. Modul operasi belum disambungkan.</p><?php endif; ?><?php fm_shell_end(); ?><?php if ($active === 'settings' || $active === 'reports'): ?><script src="fm.js?v=2.318-hr-tambah"></script><?php endif; ?></body></html>
