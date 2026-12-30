<?php
// Chandelier catalogue: Pending, Category Wise, and the masters.
declare(strict_types=1);
require __DIR__ . '/lib/app.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/view.php';
startSession();
$page = is_string($_GET['page'] ?? null) ? $_GET['page'] : 'pending';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post) checkToken();

if ($page === 'login') {
    if (me()) go(url('pending'));
    if (!q('SELECT 1 FROM catalogue_users LIMIT 1')->fetchColumn()) go('install.php');
    $bad = ''; $u = username();
    if ($post) {
        $user = q('SELECT * FROM catalogue_users WHERE username = ?', [$u])->fetch();
        $typed = (string)($_POST['pw'] ?? '');
        if (blocked($u)) $bad = 'Too many wrong tries. Wait 15 minutes.';
        elseif (!password_verify($typed, $user['pass_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuW1pZ2v0m0eJm8Zy0o3F4x9qk0nq3r2S') || !$user || !$user['active']) { wrongTry($u); $bad = 'Username or password is not correct.'; }
        else { signIn($user); go(url('pending')); }
    }
    top('Log in'); ?>
<form method="post" class="box"><img src="assets/icon.svg" alt="" width="56" height="56"><h1>Chandelier Catalogue</h1>
<?php if ($bad !== ''): ?><p class="flash bad" role="alert"><?= e($bad) ?></p><?php endif ?><?= token() ?>
<label>Username<input name="username" required autofocus autocapitalize="none" autocomplete="username" value="<?= e($u) ?>"></label>
<label>Password<input type="password" name="pw" required autocomplete="current-password"></label><button>Log in</button></form>
<?php bottom(); exit;
}
if (!me()) go(url('login'));
if ($page === 'logout') { if ($post) { $_SESSION = []; session_destroy(); } go(url('login')); }

/** Ids of the ticked pictures that are still there. */
function ticked(): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', is_array($_POST['ids'] ?? null) ? array_filter($_POST['ids'], 'is_string') : []))));
    if (!$ids) return [];
    return array_map('intval', q('SELECT id FROM ' . PICTURES . ' WHERE deleted_at IS NULL AND id IN (' . implode(',', array_slice($ids, 0, 500)) . ')')->fetchAll(PDO::FETCH_COLUMN));
}
function counted(int $n): string { return $n . ($n === 1 ? ' picture' : ' pictures'); }
function notes(): string { $v = $_POST['notes'] ?? ''; return is_string($v) && mb_check_encoding($v, 'UTF-8') ? mb_substr(trim(str_replace("\r", '', $v)), 0, 2000) : ''; }
/** The row stays, so that the uploader does not send the picture again. */
function deletePictures(array $ids): void
{
    needAdmin();
    q('UPDATE ' . PICTURES . ' SET deleted_at = NOW(), category_id = NULL, updated_at = NOW(), updated_by = ? WHERE id IN (' . implode(',', $ids) . ')', [me()['id']]);
    array_map('removeThumb', $ids);
    flash(counted(count($ids)) . ' deleted.');
}

if ($page === 'next-number') {      // for "one name for all": Crystal 1, Crystal 2 ... goes on after the highest one in use
    $max = 0;
    $name = is_string($_GET['name'] ?? null) ? mb_substr(trim($_GET['name']), 0, 110) : '';
    foreach (q('SELECT name FROM ' . PICTURES . ' WHERE deleted_at IS NULL AND name LIKE ?', [addcslashes($name, '%_\\') . ' %'])->fetchAll(PDO::FETCH_COLUMN) as $x)
        if (preg_match('/ (\d{1,6})$/', $x, $m) && mb_strtolower(mb_substr($x, 0, -strlen($m[0]))) === mb_strtolower($name)) $max = max($max, (int)$m[1]);
    header('Content-Type: application/json'); echo json_encode(['next' => $max + 1]); exit;
}

if ($page === 'pending') {
    if ($post) {
        $ids = ticked(); $back = url('pending', ['p' => (int)($_GET['p'] ?? 1)]);
        if (!$ids) { flash('Select at least one picture.', true); go($back); }
        if (($_POST['do'] ?? '') === 'delete') { deletePictures($ids); go($back); }
        $c = category((int)($_POST['category'] ?? 0));
        if (!$c) { flash('Select a category.', true); go($back); }
        $names = [];
        foreach ($ids as $id) {
            $v = is_array($_POST['name'] ?? null) && is_string($_POST['name'][$id] ?? null) ? $_POST['name'][$id] : '';
            $v = mb_check_encoding($v, 'UTF-8') ? mb_substr(trim(preg_replace('/\s+/u', ' ', $v)), 0, 120) : '';
            if ($v === '') { flash('Enter a name for every selected picture. Nothing was saved.', true); go($back); }
            if (!printable($v)) { flash('"' . $v . '": ' . NOT_PRINTABLE . ' Nothing was saved.', true); go($back); }
            $names[$id] = $v;
        }
        db()->beginTransaction();
        foreach ($names as $id => $v) q('UPDATE ' . PICTURES . ' SET name = ?, category_id = ?, notes = ?, updated_at = NOW(), updated_by = ? WHERE id = ?', [$v, $c['id'], notes(), me()['id'], $id]);
        db()->commit();
        flash(counted(count($names)) . ' saved in ' . $c['name'] . '.');
        go($back);
    }
    [$rows, $total, $at] = pictures('category_id IS NULL', []);
    $cats = categories();
    top('Pending', 'pending'); ?>
<h1>Pending <small><?= counted($total) ?></small></h1>
<?php if (!$rows): ?><p class="empty">No pending pictures. New ones appear here after the uploader sends them.</p>
<?php else: if (!$cats): ?><p class="flash bad"><?= admin() ? 'Add a category first in <a href="' . e(url('category-master')) . '">Category Master</a>.' : 'There is no category yet. Ask an Admin to add one.' ?></p><?php endif ?>
<form method="post" id="grid" data-need="1"><?= token() ?>
<div class="bar">
<label class="all"><input type="checkbox" id="all"> Select All</label><output id="count">0 selected</output>
<label>Category<select name="category"><?= options($cats) ?></select></label>
<label>One name for all<span class="join"><input id="onename" maxlength="110" placeholder="e.g. Crystal"><button type="button" id="fill" class="quiet">Fill</button></span></label>
<label class="wide">Notes<input name="notes" maxlength="2000" placeholder="Optional"></label>
<span class="do"><button name="do" value="save">Save</button><?php if (admin()): ?><button name="do" value="delete" class="danger">Delete</button><?php endif ?></span>
<p id="problem" class="problem" role="alert"></p></div>
<div class="grid"><?php foreach ($rows as $p): ?>
<div class="card"><label class="pic"><input type="checkbox" name="ids[]" value="<?= $p['id'] ?>" aria-label="Select picture <?= $p['id'] ?>"><img loading="lazy" src="<?= e(thumbUrl((int)$p['id'])) ?>" alt="Picture of <?= e(date('d/m/Y h:i A', strtotime($p['taken_at']))) ?>"></label>
<input name="name[<?= $p['id'] ?>]" maxlength="120" placeholder="Name" aria-label="Name" value="<?= e($p['name']) ?>">
<p><span><?= e(date('d/m/Y h:i A', strtotime($p['taken_at']))) ?></span><a class="icon" title="Open" aria-label="Open" href="image.php?id=<?= $p['id'] ?>&amp;full" target="_blank" rel="noopener" data-view="<?= e((string)$p['name'] !== '' ? $p['name'] : $p['file_name']) ?>"><?= icon('open') ?></a></p></div>
<?php endforeach ?></div></form>
<?php pager($total, $at, fn($i) => url('pending', ['p' => $i])); endif;
    bottom(); exit;
}

if ($page === 'categories') {
    $cats = categories();
    top('Category Wise', 'categories');
    echo '<h1>Category Wise</h1>';
    if (!$cats) echo '<p class="empty">No category yet.' . (admin() ? ' Add one in <a href="' . e(url('category-master')) . '">Category Master</a>.' : '') . '</p>';
    echo '<div class="grid tiles">';
    foreach ($cats as $c) echo '<a class="card tile" href="' . e(url('category', ['id' => $c['id']])) . '"><span class="pic">' . ($c['cover'] ? '<img loading="lazy" src="' . e(thumbUrl((int)$c['cover'])) . '" alt="">' : '') . '</span><b>' . e($c['name']) . '</b><small>' . counted((int)$c['n']) . '</small></a>';
    echo '</div>';
    bottom(); exit;
}

if ($page === 'category') {
    $c = category((int)($_GET['id'] ?? 0));
    if (!$c) { flash('That category is not there any more.', true); go(url('categories')); }
    $back = url('category', ['id' => $c['id'], 'p' => (int)($_GET['p'] ?? 1)]);
    if ($post) {
        $do = $_POST['do'] ?? '';
        $ids = ticked();
        if (!$ids) { flash('Select at least one picture.', true); go($back); }
        $in = implode(',', $ids);
        if ($do === 'delete') deletePictures($ids);
        elseif ($do === 'pending') { q('UPDATE ' . PICTURES . " SET category_id = NULL, updated_at = NOW(), updated_by = ? WHERE id IN ($in)", [me()['id']]); flash(counted(count($ids)) . ' moved to Pending.'); }
        else {
            $to = category((int)($_POST['category'] ?? 0));
            if (!$to) { flash('Select a category.', true); go($back); }
            $name = field('name', 120);
            if ($name === '' || !printable($name)) { flash($name === '' ? 'Enter the name.' : NOT_PRINTABLE, true); go($back); }
            q('UPDATE ' . PICTURES . ' SET name = ?, notes = ?, category_id = ?, updated_at = NOW(), updated_by = ? WHERE id = ?', [$name, notes(), $to['id'], me()['id'], $ids[0]]);
            flash($name . ' saved.');
        }
        go($back);
    }
    [$rows, $total, $at] = pictures('category_id = ?', [$c['id']], 200);
    $cats = categories();
    top($c['name'], 'categories'); ?>
<p class="crumb"><a href="<?= e(url('categories')) ?>">Category Wise</a></p>
<div class="head"><h1><?= e($c['name']) ?> <small><?= counted($total) ?></small></h1></div>
<?php if (!$rows): ?><p class="empty">No pictures in this category.</p><?php else: ?>
<form method="post" id="grid" data-pdf="pdf.php?id=<?= $c['id'] ?>" data-title="<?= e($c['name']) ?>"><?= token() ?><div class="bar slim">
<label class="all"><input type="checkbox" id="all"> Select All</label><output id="count">0 selected</output>
<span class="do right"><button type="button" class="icon main" data-pick="download" title="Download PDF" aria-label="Download PDF" disabled><?= icon('download') ?></button><button type="button" class="icon" data-pick="share" title="Share" aria-label="Share" disabled><?= icon('share') ?></button><?php if (admin()): ?><button name="do" value="delete" class="icon danger" data-pick="delete" title="Delete" aria-label="Delete" disabled><?= icon('delete') ?></button><?php endif ?></span>
<p id="problem" class="problem" role="alert"></p></div>
<div class="grid"><?php foreach ($rows as $p): ?>
<div class="card"><label class="pic"><input type="checkbox" name="ids[]" value="<?= $p['id'] ?>" aria-label="Select <?= e($p['name']) ?>"><img loading="lazy" src="<?= e(thumbUrl((int)$p['id'])) ?>" alt="<?= e($p['name']) ?>"></label>
<b><?= e($p['name']) ?></b><?php if ((string)$p['notes'] !== ''): ?><div class="notes"><?= nl2br(e($p['notes'])) ?></div><?php endif ?>
<p><button type="button" class="icon" title="Edit" aria-label="Edit <?= e($p['name']) ?>" data-dialog="edit" data-set="<?= e(json_encode(['ids[]' => $p['id'], 'name' => $p['name'], 'notes' => $p['notes'], 'category' => $c['id']])) ?>"><?= icon('edit') ?></button><a class="icon" title="Open" aria-label="Open" href="image.php?id=<?= $p['id'] ?>&amp;full" target="_blank" rel="noopener" data-view="<?= e((string)$p['name'] !== '' ? $p['name'] : $p['file_name']) ?>"><?= icon('open') ?></a></p></div>
<?php endforeach ?></div></form>
<dialog id="edit"><form method="post"><h2>Edit picture</h2><?= token() ?><input type="hidden" name="ids[]">
<label>Name<input name="name" required maxlength="120"></label><label>Category<select name="category" required><?= options($cats) ?></select></label>
<label>Notes<textarea name="notes" rows="3" maxlength="2000"></textarea></label>
<span class="do"><button name="do" value="edit">Save</button><button name="do" value="pending" class="quiet" formnovalidate>Back to Pending</button><button type="button" class="quiet" data-close>Cancel</button></span></form></dialog>
<?php pager($total, $at, fn($i) => url('category', ['id' => $c['id'], 'p' => $i]), 200); endif;
    bottom(); exit;
}

needAdmin();
if ($page === 'category-master') {
    if ($post) {
        $id = (int)($_POST['id'] ?? 0); $name = field('name', 80);
        if (($_POST['do'] ?? '') === 'delete') {
            db()->beginTransaction();
            q('SELECT id FROM catalogue_categories WHERE id = ? FOR UPDATE', [$id]);
            $n = (int)q('SELECT COUNT(*) FROM ' . PICTURES . ' WHERE category_id = ? AND deleted_at IS NULL', [$id])->fetchColumn();
            if ($n) flash('This category has ' . counted($n) . '. Move them first.', true);
            else { q('DELETE FROM catalogue_categories WHERE id = ?', [$id]); flash('Category deleted.'); }
            db()->commit();
        } elseif ($name === '' || !printable($name)) flash($name === '' ? 'Enter the category name.' : NOT_PRINTABLE, true);
        elseif (q('SELECT 1 FROM catalogue_categories WHERE name = ? AND id <> ?', [$name, $id])->fetchColumn()) flash($name . ' is there already.', true);
        else { $id ? q('UPDATE catalogue_categories SET name = ? WHERE id = ?', [$name, $id]) : q('INSERT INTO catalogue_categories (name) VALUES (?)', [$name]); flash($name . ' saved.'); }
        go(url('category-master'));
    }
    $cats = categories();
    top('Category Master', 'category-master'); ?>
<div class="head"><h1>Category Master</h1><button data-dialog="edit" data-set='{"id":"","name":""}'>Add Category</button></div>
<?php if (!$cats): ?><p class="empty">No category yet. Click Add Category.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>Category<th class="num">Pictures<th>Action</thead><tbody><?php foreach ($cats as $c): ?>
<tr><td><a href="<?= e(url('category', ['id' => $c['id']])) ?>"><?= e($c['name']) ?></a><td class="num"><?= $c['n'] ?><td class="acts">
<?php if ($c['n']): ?><a class="button quiet" href="pdf.php?id=<?= $c['id'] ?>">Download PDF</a><?php endif ?>
<button class="quiet" data-dialog="edit" data-set="<?= e(json_encode(['id' => $c['id'], 'name' => $c['name']])) ?>">Edit</button>
<form method="post" data-ask="Delete the category <?= e($c['name']) ?>?"><?= token() ?><input type="hidden" name="id" value="<?= $c['id'] ?>"><button name="do" value="delete" class="danger">Delete</button></form>
<?php endforeach ?></tbody></table></div><?php endif ?>
<dialog id="edit"><form method="post"><h2>Category</h2><?= token() ?><input type="hidden" name="id"><label>Name<input name="name" required maxlength="80"></label>
<span class="do"><button name="do" value="save">Save</button><button type="button" class="quiet" data-close>Cancel</button></span></form></dialog>
<?php bottom(); exit;
}

if ($page === 'users') {
    if ($post) {
        $id = (int)($_POST['id'] ?? 0); $name = field('name', 80); $u = username(); $new = (string)($_POST['new'] ?? '');
        $role = ($_POST['role'] ?? '') === 'Admin' ? 'Admin' : 'User'; $active = ($_POST['active'] ?? '') === '1' ? 1 : 0;
        $bad = $name === '' ? 'Enter the name.' : (!preg_match('/^[a-z0-9._-]{3,40}$/', $u) ? 'Username: 3 or more small letters or numbers, without spaces.' : '');
        if ($bad === '' && $id && !q('SELECT 1 FROM catalogue_users WHERE id = ?', [$id])->fetchColumn()) $bad = 'That user is not there any more.';
        if ($bad === '' && q('SELECT 1 FROM catalogue_users WHERE username = ? AND id <> ?', [$u, $id])->fetchColumn()) $bad = 'The username ' . $u . ' is there already.';
        if ($bad === '' && $id === (int)me()['id'] && ($role !== 'Admin' || !$active)) $bad = "You can't remove your own Admin rights.";
        if ($bad === '' && (!$id || $new !== '')) $bad = passwordProblem($new);
        if ($bad !== '') { flash($bad, true); go(url('users')); }
        if ($id) q('UPDATE catalogue_users SET name = ?, username = ?, role = ?, active = ? WHERE id = ?', [$name, $u, $role, $active, $id]);
        if (!$id || $new !== '') {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $id ? q('UPDATE catalogue_users SET pass_hash = ? WHERE id = ?', [$hash, $id]) : q('INSERT INTO catalogue_users (name, username, pass_hash, role, active) VALUES (?, ?, ?, ?, ?)', [$name, $u, $hash, $role, $active]);
            if ($id === (int)me()['id']) signIn(['id' => $id, 'pass_hash' => $hash]);
        }
        flash($name . ' saved.'); go(url('users'));
    }
    $users = q('SELECT id, name, username, role, active FROM catalogue_users ORDER BY active DESC, name')->fetchAll();
    top('User Master', 'users'); ?>
<div class="head"><h1>User Master</h1><button data-dialog="edit" data-set='{"id":"","name":"","username":"","role":"User","active":"1","new":""}'>Add User</button></div>
<div class="scroll"><table><thead><tr><th>Name<th>Username<th>Role<th>Status<th>Action</thead><tbody><?php foreach ($users as $x): ?>
<tr<?= $x['active'] ? '' : ' class="off"' ?>><td><?= e($x['name']) ?><td><?= e($x['username']) ?><td><?= $x['role'] ?><td><?= $x['active'] ? 'Active' : 'Inactive' ?><td class="acts"><button class="quiet" data-dialog="edit" data-set="<?= e(json_encode($x + ['new' => ''])) ?>">Edit</button>
<?php endforeach ?></tbody></table></div>
<dialog id="edit"><form method="post" autocomplete="off"><h2>User</h2><?= token() ?><input type="hidden" name="id"><label>Name<input name="name" required maxlength="80"></label>
<label>Username<input name="username" required maxlength="40" autocapitalize="none" autocomplete="off"></label>
<label>Password<input type="password" name="new" minlength="8" maxlength="72" autocomplete="new-password"><small>At least 8 characters. When editing, leave it empty to keep the old one.</small></label>
<label>Role<select name="role"><option>User</option><option>Admin</option></select><small>A User can't delete pictures or open the masters.</small></label><label>Status<select name="active"><option value="1">Active</option><option value="0">Inactive</option></select></label>
<span class="do"><button>Save</button><button type="button" class="quiet" data-close>Cancel</button></span></form></dialog>
<?php bottom(); exit;
}

if ($page === 'company') {
    $co = company();
    if ($post) {
        $name = field('name', 100); $mobile = field('mobile', 60); $logo = (int)$co['has_logo'];
        if (!printable($name . $mobile)) { flash(NOT_PRINTABLE, true); go(url('company')); }
        if (!empty($_POST['nologo'])) $logo = 0;
        $save = fn(int $logo) => q('REPLACE INTO catalogue_company (id, name, mobile, has_logo) VALUES (1, ?, ?, ?)', [$name, $mobile, $logo]);
        $save($logo);      // the text is kept even if the logo is refused
        $f = $_FILES['logo'] ?? null;
        if ($f && $f['error'] !== UPLOAD_ERR_NO_FILE) {
            $info = $f['error'] === UPLOAD_ERR_OK && $f['size'] <= 5 * 1048576 ? @getimagesize($f['tmp_name']) : false;
            $im = $info && in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) && $info[0] * $info[1] <= 40000000 ? @imagecreatefromstring((string)file_get_contents($f['tmp_name'])) : false;
            if (!$im) { flash('The logo was not saved. It must be a JPG, PNG or WebP picture of up to 5 MB.', true); go(url('company')); }
            $r = min(1, 700 / max($info[0], $info[1])); $w = max(1, (int)($info[0] * $r)); $h = max(1, (int)($info[1] * $r));
            $out = imagecreatetruecolor($w, $h); imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
            imagecopyresampled($out, $im, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
            if (!imagepng($out, DATA_DIR . '/logo.png')) { flash('The logo could not be saved.', true); go(url('company')); }
            $logo = 1;
        }
        $save($logo);
        flash('Company saved.'); go(url('company'));
    }
    top('Company Master', 'company'); ?>
<h1>Company Master</h1><form method="post" enctype="multipart/form-data" class="sheet"><?= token() ?><p>This is printed at the top of every PDF page.</p>
<label>Company name<input name="name" maxlength="100" value="<?= e($co['name']) ?>"></label><label>Mobile<input name="mobile" maxlength="60" value="<?= e($co['mobile']) ?>"></label>
<?php if ($co['has_logo']): ?><p><img class="logo" src="image.php?logo&amp;<?= time() ?>" alt="Logo"></p><label class="tick"><input type="checkbox" name="nologo" value="1"> Remove the logo</label><?php endif ?>
<label>Logo<input type="file" name="logo" accept="image/png,image/jpeg,image/webp"></label><button>Save</button></form>
<?php bottom(); exit;
}
if ($page === 'settings') {
    if ($post) {
        $new = bin2hex(random_bytes(24));
        if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0750, true);
        q("REPLACE INTO catalogue_settings (k, v, at) VALUES ('upload_key', ?, NOW())", [hash('sha256', $new)]);
        $_SESSION['new_key'] = $new;      // shown once, on the page that opens next
        go(url('settings'));
    }
    $new = (string)($_SESSION['new_key'] ?? ''); unset($_SESSION['new_key']);
    $made = q("SELECT at FROM catalogue_settings WHERE k = 'upload_key'")->fetchColumn();
    $has = uploadKeyHash(db()) !== '';
    $last = q('SELECT MAX(uploaded_at) FROM ' . PICTURES)->fetchColumn();
    $when = fn($t) => date('d/m/Y h:i A', strtotime((string)$t));
    top('Settings', 'settings'); ?>
<h1>Settings</h1><form method="post" class="sheet"<?= $has ? ' data-ask="Create a new key? The uploader stops until you paste the new key in it."' : '' ?>><?= token() ?><h2>Upload Key</h2>
<p>The uploader app on your PC needs this key to send pictures.</p>
<?php if ($new !== ''): ?><label>New upload key<span class="join"><input id="key" readonly value="<?= e($new) ?>"><button type="button" class="quiet" data-copy="key">Copy</button></span></label>
<p class="flash">Copy it now and paste it in the uploader. It is not shown again.</p>
<?php else: ?><p>Status: <b><?= $has ? 'Key is active' : 'No key yet' ?></b><?= $made ? '<br>Created: ' . e($when($made)) : '' ?><?= $last ? '<br>Last picture received: ' . e($when($last)) : '' ?></p>
<button><?= $has ? 'Create New Key' : 'Create Upload Key' ?></button><?php endif ?></form>
<?php bottom(); exit;
}
fail(404, 'No such page.');
