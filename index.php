<?php
// Chandelier catalogue: Pending, Category Wise, and the masters.
declare(strict_types=1);
require __DIR__ . '/lib/app.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/view.php';
if ($_SERVER['REQUEST_METHOD'] === 'GET' && is_string($_GET['page'] ?? null) && preg_match('/^[a-z-]+$/', $_GET['page']) && str_ends_with((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/index.php')) {
    $more = $_GET; unset($more['page']); go(url($_GET['page'], $more));      // old addresses and bookmarks
}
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
    [$firm, $logo] = firm();
    top('Log in'); ?>
<form method="post" class="box login"><div class="firmhead"><img src="<?= $logo ?: 'assets/icon.svg' ?>" alt=""><h1><?= e($firm) ?></h1></div>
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
/** The categories that were ticked in a form. */
function chosen(): array
{
    $ids = is_array($_POST['categories'] ?? null) ? array_unique(array_map('intval', array_filter($_POST['categories'], 'is_string'))) : [];
    return array_values(array_filter(categories(), fn($c) => in_array((int)$c['id'], $ids, true)));
}
/** The row stays, so that the uploader does not send the picture again. */
function deletePictures(array $ids): void
{
    needAdmin();
    q('UPDATE ' . PICTURES . ' SET deleted_at = NOW(), updated_at = NOW(), updated_by = ? WHERE id IN (' . implode(',', $ids) . ')', [me()['id']]);
    q('DELETE FROM catalogue_in_category WHERE picture_id IN (' . implode(',', $ids) . ')');
    array_map('removeThumb', $ids);
}

if ($page === 'pending') {
    if ($post) {      // one picture at a time; the page asks in the background and stays where it is
        $answer = function (string $text, bool $bad = false): never {
            if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') { flash($text, $bad); go(url('pending', ['p' => (int)($_GET['p'] ?? 1)])); }
            header('Content-Type: application/json');
            exit(json_encode(['ok' => !$bad, 'text' => $text, 'left' => pendingCount()]));
        };
        if (($_POST['do'] ?? '') === 'bulk') {      // the same categories for all ticked pictures
            $ids = ticked(); $in = chosen();
            if (!$in) $answer('Select a category.', true);
            $ids = $ids ? q('SELECT id FROM ' . PICTURES . ' WHERE id IN (' . implode(',', $ids) . ') AND deleted_at IS NULL AND ' . PENDING)->fetchAll(PDO::FETCH_COLUMN) : [];
            if (!$ids) $answer('These pictures are not in Pending any more. Refresh the page.', true);
            $list = implode(',', array_map('intval', $ids));
            q('INSERT IGNORE INTO catalogue_in_category (picture_id, category_id) SELECT p.id, c.id FROM ' . PICTURES . " p JOIN catalogue_categories c WHERE p.id IN ($list) AND c.id IN (" . implode(',', array_map('intval', array_column($in, 'id'))) . ')');
            q('UPDATE ' . PICTURES . " SET updated_at = NOW(), updated_by = ? WHERE id IN ($list)", [me()['id']]);
            $answer(counted(count($ids)) . ' saved in ' . implode(', ', array_column($in, 'name')) . '.');
        }
        $id = (int)($_POST['id'] ?? 0);
        if (($_POST['do'] ?? '') === 'delete') needAdmin();
        if (!q('SELECT 1 FROM ' . PICTURES . ' WHERE id = ? AND deleted_at IS NULL AND ' . PENDING, [$id])->fetchColumn()) $answer('This picture is not in Pending any more. Refresh the page.', true);
        if (($_POST['do'] ?? '') === 'delete') { deletePictures([$id]); $answer('Picture deleted.'); }
        $in = chosen();
        if (!$in) $answer('Select a category.', true);
        putIn($id, $in);
        q('UPDATE ' . PICTURES . ' SET updated_at = NOW(), updated_by = ? WHERE id = ?', [me()['id'], $id]);
        $answer('Saved in ' . implode(', ', array_column($in, 'name')) . '.');
    }
    [$rows, $total, $at] = pictures(PENDING, [], perPage(60));
    $cats = categories();
    top('Pending', 'pending'); ?>
<h1 class="said">Pending <small id="left"><?= counted($total) ?></small></h1>
<?php if (!$rows): ?><p class="empty">No pending pictures. New ones appear here after the uploader sends them.</p>
<?php else: if (!$cats): ?><p class="flash bad"><?= admin() ? 'Add a category first in <a href="' . e(url('category-master')) . '">Category Master</a>.' : 'There is no category yet. Ask an Admin to add one.' ?></p><?php endif ?>
<?php if ($cats): ?><form method="post" id="bulk" class="bar slim"><?= token() ?><label class="all"><input type="checkbox" id="bulkall" aria-label="Select All"> <span><span class="long">Select </span>All</span></label><output><b>0</b><span class="long"> selected</span></output>
<details class="many"><summary>Select category</summary><div><?= categoryTicks($cats) ?></div></details><button class="icon main" title="Save all selected" aria-label="Save all selected" disabled><?= icon('save') ?></button></form><?php endif ?>
<div class="grid" id="pending"><?php foreach ($rows as $p): ?>
<form method="post" class="card"><?= token() ?><input type="hidden" name="id" value="<?= $p['id'] ?>"><?php if ($cats): ?><input type="checkbox" class="pickcat" value="<?= $p['id'] ?>" aria-label="Select this picture"><?php endif ?>
<span class="pic still"><img loading="lazy" src="<?= e(thumbUrl((int)$p['id'])) ?>" alt="Picture of <?= e(date('d/m/Y h:i A', strtotime($p['taken_at']))) ?>"></span>
<details class="many"><summary>Select category</summary><div><?= categoryTicks($cats) ?></div></details>
<p><button class="icon main" name="do" value="save" title="Save" aria-label="Save"><?= icon('save') ?></button>
<a class="icon" title="Open" aria-label="Open" href="image.php?id=<?= $p['id'] ?>&amp;full" target="_blank" rel="noopener" data-view="Pending"><?= icon('open') ?></a>
<?php if (admin()): ?><button class="icon danger" name="do" value="delete" formnovalidate title="Delete" aria-label="Delete"><?= icon('delete') ?></button><?php endif ?></p></form>
<?php endforeach ?></div>
<?php pager($total, $at, fn($i) => url('pending', ['p' => $i]), perPage(60)); endif;
    bottom(); exit;
}

if ($page === 'categories') {
    $cats = categories();
    top('Category Wise', 'categories');
    echo '<h1 class="said">Category Wise</h1>';
    if (!$cats) echo '<p class="empty">No category yet.' . (admin() ? ' Add one in <a href="' . e(url('category-master')) . '">Category Master</a>.' : '') . '</p>';
    if (array_sum(array_column($cats, 'n'))) echo '<div class="bar slim" id="many"><label class="all"><input type="checkbox"> Select All</label><output>0 selected</output><span class="do right"><button type="button" class="icon main" data-many="download" title="Download PDFs" aria-label="Download a PDF of each selected category" disabled>' . icon('download') . '</button><button type="button" class="icon" data-many="share" title="Share PDFs" aria-label="Share a PDF of each selected category" disabled>' . icon('share') . '</button></span></div>';
    echo '<div class="grid tiles">';
    foreach ($cats as $c) echo '<div class="card tile">' . ($c['n'] ? '<input type="checkbox" class="pickcat" value="' . $c['id'] . '" aria-label="Select ' . e($c['name']) . '">' : '') . '<a href="' . e(url('category', ['id' => $c['id']])) . '"><span class="pic">' . ($c['cover'] ? '<img loading="lazy" src="' . e(thumbUrl((int)$c['cover'])) . '" alt="">' : '') . '</span><b>' . e($c['name']) . '</b><small title="' . counted((int)$c['n']) . '">' . (int)$c['n'] . '<span class="said">' . strstr(counted((int)$c['n']), ' ') . '</span></small></a>'
        . ($c['n'] ? '<p><a class="icon main" href="pdf.php?id=' . $c['id'] . '" title="Download PDF" aria-label="Download PDF of ' . e($c['name']) . '">' . icon('download') . '</a><button type="button" class="icon" data-share="pdf.php?id=' . $c['id'] . '" data-ids="' . $c['ids'] . '" data-title="' . e($c['name']) . '" title="Share" aria-label="Share ' . e($c['name']) . '">' . icon('share') . '</button></p>' : '') . '</div>';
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
        if ($do === 'delete') { deletePictures($ids); flash(counted(count($ids)) . ' deleted.'); }
        elseif ($do === 'pending') { q("DELETE FROM catalogue_in_category WHERE picture_id IN ($in)"); q('UPDATE ' . PICTURES . " SET updated_at = NOW(), updated_by = ? WHERE id IN ($in)", [me()['id']]); flash(counted(count($ids)) . ' moved to Pending.'); }
        else {
            $to = chosen();
            if (!$to) { flash('Select a category.', true); go($back); }
            putIn($ids[0], $to);
            q('UPDATE ' . PICTURES . ' SET updated_at = NOW(), updated_by = ? WHERE id = ?', [me()['id'], $ids[0]]);
            flash('Saved in ' . implode(', ', array_column($to, 'name')) . '.');
        }
        go($back);
    }
    [$rows, $total, $at] = pictures(IN_CATEGORY, [$c['id']], perPage(200));
    $cats = categories(); $in = [];
    foreach ($rows ? q('SELECT picture_id, category_id FROM catalogue_in_category WHERE picture_id IN (' . implode(',', array_column($rows, 'id')) . ')')->fetchAll() : [] as $x) $in[$x['picture_id']][] = (string)$x['category_id'];
    top($c['name'], 'categories'); ?>
<?php $head = '<a class="icon back" href="' . e(url('categories')) . '" title="Back" aria-label="Back to Category Wise">' . icon('back') . '</a><h1>' . e($c['name']) . ' <small>' . counted($total) . '</small></h1>'; if (!$rows): ?><div class="bar slim"><?= $head ?></div><p class="empty">No pictures in this category.</p><?php else: ?>
<form method="post" id="grid" data-pdf="pdf.php?id=<?= $c['id'] ?>" data-title="<?= e($c['name']) ?>"><?= token() ?><div class="bar slim"><?= $head ?>
<label class="all"><input type="checkbox" id="all"> Select All</label><output id="count">0 selected</output>
<span class="do right"><button type="button" class="icon main" data-pick="download" title="Download PDF" aria-label="Download PDF" disabled><?= icon('download') ?></button><button type="button" class="icon" data-pick="share" title="Share" aria-label="Share" disabled><?= icon('share') ?></button><?php if (admin()): ?><button name="do" value="delete" class="icon danger" data-pick="delete" title="Delete" aria-label="Delete" disabled><?= icon('delete') ?></button><?php endif ?></span>
<p id="problem" class="problem" role="alert"></p></div>
<div class="grid"><?php foreach ($rows as $p): ?>
<div class="card"><label class="pic"><input type="checkbox" name="ids[]" value="<?= $p['id'] ?>" aria-label="Select this picture"><img loading="lazy" src="<?= e(thumbUrl((int)$p['id'])) ?>" alt="<?= e($c['name']) ?>"></label>
<p><button type="button" class="icon" title="Edit" aria-label="Edit category" data-dialog="edit" data-set="<?= e(json_encode(['ids[]' => $p['id'], 'categories[]' => $in[$p['id']] ?? []])) ?>"><?= icon('edit') ?></button><a class="icon" title="Open" aria-label="Open" href="image.php?id=<?= $p['id'] ?>&amp;full" target="_blank" rel="noopener" data-view="<?= e($c['name']) ?>"><?= icon('open') ?></a><button type="button" class="icon" title="Share" aria-label="Share this picture" data-share="pdf.php?id=<?= $c['id'] ?>&amp;ids=<?= $p['id'] ?>" data-ids="<?= $p['id'] ?>" data-title="<?= e($c['name']) ?>"><?= icon('share') ?></button></p></div>
<?php endforeach ?></div></form>
<dialog id="edit"><form method="post"><h2>Edit category</h2><?= token() ?><input type="hidden" name="ids[]">
<fieldset><legend>Category</legend><?= categoryTicks($cats) ?></fieldset>
<span class="do"><button name="do" value="edit">Save</button><button name="do" value="pending" class="quiet" formnovalidate>Back to Pending</button><button type="button" class="quiet" data-close>Cancel</button></span></form></dialog>
<?php pager($total, $at, fn($i) => url('category', ['id' => $c['id'], 'p' => $i]), perPage(200)); endif;
    bottom(); exit;
}

needAdmin();
if ($page === 'category-master') {
    if ($post) {
        $id = (int)($_POST['id'] ?? 0); $name = field('name', 80);
        if (($_POST['do'] ?? '') === 'delete') {
            db()->beginTransaction();
            q('SELECT id FROM catalogue_categories WHERE id = ? FOR UPDATE', [$id]);
            $n = (int)q('SELECT COUNT(*) FROM catalogue_in_category WHERE category_id = ?', [$id])->fetchColumn();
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
<div class="head"><h1 class="said">Category Master</h1><button data-dialog="edit" data-set='{"id":"","name":""}'>Add Category</button></div>
<?php if (!$cats): ?><p class="empty">No category yet. Click Add Category.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>Category<th class="num">Pictures<th>Action</thead><tbody><?php foreach ($cats as $c): ?>
<tr><td><a href="<?= e(url('category', ['id' => $c['id']])) ?>"><?= e($c['name']) ?></a><td class="num"><?= $c['n'] ?><td class="acts">
<?php if ($c['n']): ?><a class="icon" href="pdf.php?id=<?= $c['id'] ?>" title="Download PDF" aria-label="Download PDF of <?= e($c['name']) ?>"><?= icon('download') ?></a><?php endif ?>
<button class="icon" title="Edit" aria-label="Edit <?= e($c['name']) ?>" data-dialog="edit" data-set="<?= e(json_encode(['id' => $c['id'], 'name' => $c['name']])) ?>"><?= icon('edit') ?></button>
<form method="post" data-ask="Delete the category <?= e($c['name']) ?>?"><?= token() ?><input type="hidden" name="id" value="<?= $c['id'] ?>"><button name="do" value="delete" class="icon danger" title="Delete" aria-label="Delete <?= e($c['name']) ?>"><?= icon('delete') ?></button></form>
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
<div class="head"><h1 class="said">User Master</h1><button data-dialog="edit" data-set='{"id":"","name":"","username":"","role":"User","active":"1","new":""}'>Add User</button></div>
<div class="scroll"><table><thead><tr><th>Name<th>Username<th>Role<th>Status<th>Action</thead><tbody><?php foreach ($users as $x): ?>
<tr<?= $x['active'] ? '' : ' class="off"' ?>><td><?= e($x['name']) ?><td><?= e($x['username']) ?><td><?= $x['role'] ?><td><?= $x['active'] ? 'Active' : 'Inactive' ?><td class="acts"><button class="icon" title="Edit" aria-label="Edit <?= e($x['name']) ?>" data-dialog="edit" data-set="<?= e(json_encode($x + ['new' => ''])) ?>"><?= icon('edit') ?></button>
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
<h1 class="said">Company Master</h1><form method="post" enctype="multipart/form-data" class="sheet"><?= token() ?>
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
<h1 class="said">Settings</h1><form method="post" class="sheet"<?= $has ? ' data-ask="Create a new key? The uploader stops until you paste the new key in it."' : '' ?>><?= token() ?><h2>Upload Key</h2>
<p>The uploader app on your PC needs this key to send pictures.</p>
<?php if ($new !== ''): ?><label>New upload key<span class="join"><input id="key" readonly value="<?= e($new) ?>"><button type="button" class="quiet" data-copy="key">Copy</button></span></label>
<p class="flash">Copy it now and paste it in the uploader. It is not shown again.</p>
<?php else: ?><p>Status: <b><?= $has ? 'Key is active' : 'No key yet' ?></b><?= $made ? '<br>Created: ' . e($when($made)) : '' ?><?= $last ? '<br>Last picture received: ' . e($when($last)) : '' ?></p>
<button><?= $has ? 'Create New Key' : 'Create Upload Key' ?></button><?php endif ?></form>
<?php bottom(); exit;
}
fail(404, 'No such page.');
