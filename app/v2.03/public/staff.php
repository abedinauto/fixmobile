<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/staff.php';
web_start();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET','POST'], true)) { http_response_code(405); exit; }
$message = '';
try {
    $pdo = db();
    $actor = current_user($pdo);
    if (!$actor) redirect('index.php');
    if (!can_manage_staff($actor)) fail_page(403);
    if ($method === 'POST') {
        if (!csrf_ok($_POST['csrf'] ?? null)) fail_page(403);
        try {
            staff_manage($pdo, $actor, $_POST);
            $_SESSION['staff_notice'] = 'Perubahan akaun staff berjaya.';
            redirect('staff.php');
        } catch (InvalidArgumentException $ex) { http_response_code(400); $message = $ex->getMessage(); }
        catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') throw $ex;
            http_response_code(409); $message = 'ID sudah digunakan atau perubahan tidak dibenarkan.';
        }
    }
    $staff = staff_list($pdo, $actor);
    $notice = $_SESSION['staff_notice'] ?? '';
    unset($_SESSION['staff_notice']);
} catch (Throwable $ex) { error_log('Fix Mobile testing staff management unavailable'); fail_page(503); }
?>
<!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Akaun Staff | Fix Mobile V2.04</title><link rel="stylesheet" href="style.css"></head><body>
<header><div class="brand">FIX <b>MOBILE</b><small>BUSINESS MANAGEMENT</small></div><a class="link-button" href="dashboard.php">Dashboard</a></header>
<main class="dashboard"><p class="kicker">OWNER / TESTING</p><h2>Urus akaun staff</h2><p class="muted">Akaun testing sahaja. Kata laluan asal tidak boleh dilihat.</p>
<?php if ($message !== ''): ?><p class="error" role="alert"><?=e($message)?></p><?php endif; ?>
<?php if ($notice !== ''): ?><p role="status"><?=e($notice)?></p><?php endif; ?>
<section class="panel"><h3>Tambah atau reset akaun staff</h3><form method="post" action="staff.php"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><label for="action">Tindakan</label><select id="action" name="action"><option value="create">Tambah staff baharu</option><option value="reset">Reset kata laluan staff</option></select><label for="username">ID staff</label><input id="username" name="username" required minlength="3" maxlength="64" autocomplete="off" autocapitalize="none" spellcheck="false"><label for="password">Kata laluan baharu</label><input id="password" name="password" type="password" required minlength="8" maxlength="72" autocomplete="new-password"><label for="confirm">Sahkan kata laluan</label><input id="confirm" name="confirm" type="password" required minlength="8" maxlength="72" autocomplete="new-password"><button type="submit">Simpan akaun</button></form><p class="muted small">Reset akan menamatkan sesi lama pada permintaan seterusnya. Minimum 8 aksara (maksimum 72 bait). Gunakan kata laluan unik untuk testing.</p></section>
<section class="panel"><h3>Senarai staff</h3><?php if (!$staff): ?><p class="muted">Belum ada akaun staff.</p><?php endif; ?><?php foreach ($staff as $row): ?><div class="staff-row"><div><strong><?=e($row['username'])?></strong><p class="muted small"><?=(int)$row['active']===1?'Aktif':'Disekat'?></p></div><form method="post" action="staff.php"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="username" value="<?=e($row['username'])?>"><button class="ghost" type="submit" name="action" value="<?=(int)$row['active']===1?'disable':'enable'?>"><?=(int)$row['active']===1?'Sekat':'Aktifkan'?></button></form></div><?php endforeach; ?></section>
</main><footer>FIX MOBILE V2.04 · TESTING</footer></body></html>
