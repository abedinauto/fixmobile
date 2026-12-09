<?php
declare(strict_types=1);
require dirname(__DIR__) . '/private/staff.php';
web_start();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET','POST'], true)) { http_response_code(405); exit; }
$sections = fm_staff_sections();
$section = $method === 'POST' ? 'access' : fm_section($_GET['section'] ?? null, $sections, 'access');
$message = '';
try {
    $pdo = db();
    $actor = current_user($pdo);
    if (!$actor) redirect('index.php');
    if (!can_manage_staff($actor) || $section === null) fail_page(403);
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
    $staff = $section === 'access' ? staff_list($pdo, $actor) : [];
    $branches = $section === 'access' ? staff_branches($pdo) : [];
    $branchOptions = '';
    foreach ($branches as $b) $branchOptions .= '<option value="' . (int)$b['id'] . '">' . e($b['name']) . '</option>';
    $notice = $_SESSION['staff_notice'] ?? '';
    unset($_SESSION['staff_notice']);
} catch (Throwable $ex) { error_log('Fix Mobile testing staff management unavailable'); fail_page(503); }
?>
<!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Akaun Staff | Fix Mobile V2.05</title><link rel="stylesheet" href="style.css"></head><body>
<?php fm_shell_start($actor,'staff','Staf & HR / '.$sections[$section]); ?>
<h2>Pengurusan staff</h2><p class="muted">Maklumat pekerja dan akses sistem. Akaun testing sahaja.</p>
<div class="fm-staff-layout"><nav class="panel fm-subnav" aria-label="Kategori staff"><h3>Navigasi borang</h3><?php foreach ($sections as $key=>$label): ?><a class="fm-link<?=$section===$key?' is-active':''?>" href="staff.php?section=<?=e($key)?>"<?=$section===$key?' aria-current="page"':''?>><?=e($label)?></a><?php endforeach; ?></nav><div class="fm-staff-content"><h3><?=e($sections[$section])?></h3>
<?php if ($section !== 'access'): ?><section class="panel"><p class="muted">Bahagian ini dalam persediaan. Penyimpanan maklumat pekerja belum diaktifkan. Jangan masukkan data sebenar.</p><a class="link-button" href="staff.php?section=access">Urus akaun staff</a></section><?php else: ?><p class="muted small">Kata laluan asal tidak boleh dilihat.</p>
<?php if ($message !== ''): ?><p class="error" role="alert"><?=e($message)?></p><?php endif; ?>
<?php if ($notice !== ''): ?><p role="status"><?=e($notice)?></p><?php endif; ?>
<section class="panel"><h3>Tambah atau reset akaun staff</h3><form method="post" action="staff.php"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><label for="action">Tindakan</label><select id="action" name="action"><option value="create">Tambah staff baharu</option><option value="reset">Reset kata laluan staff</option></select><label for="username">ID staff</label><input id="username" name="username" required minlength="3" maxlength="64" autocomplete="off" autocapitalize="none" spellcheck="false"><label for="branch_id">Cawangan (untuk staff baharu)</label><select id="branch_id" name="branch_id"><?=$branchOptions?></select><label for="password">Kata laluan baharu</label><input id="password" name="password" type="password" required minlength="8" maxlength="72" autocomplete="new-password"><label for="confirm">Sahkan kata laluan</label><input id="confirm" name="confirm" type="password" required minlength="8" maxlength="72" autocomplete="new-password"><button type="submit">Simpan akaun</button></form><p class="muted small">Reset akan menamatkan sesi lama pada permintaan seterusnya. Kata laluan mesti sekurang-kurangnya 8 aksara (maksimum 72 bait). Gunakan kata laluan unik untuk testing.</p></section>
<section class="panel"><h3>Senarai staff</h3><?php if (!$staff): ?><p class="muted">Belum ada akaun staff.</p><?php endif; ?><?php foreach ($staff as $row): ?><div class="staff-row"><div><strong><?=e($row['username'])?></strong><p class="muted small"><?=(int)$row['active']===1?'Aktif':'Disekat'?> · <?=e($row['branch_name'] ?? 'Tiada cawangan')?></p></div><form method="post" action="staff.php" class="fm-inline-branch"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="username" value="<?=e($row['username'])?>"><select name="branch_id" aria-label="Tukar cawangan"><?=$branchOptions?></select><button class="ghost" type="submit" name="action" value="branch">Tukar cawangan</button></form><form method="post" action="staff.php"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="username" value="<?=e($row['username'])?>"><button class="ghost" type="submit" name="action" value="<?=(int)$row['active']===1?'disable':'enable'?>"><?=(int)$row['active']===1?'Sekat':'Aktifkan'?></button></form></div><?php endforeach; ?></section>
<?php endif; ?></div></div><?php fm_shell_end(); ?></body></html>
