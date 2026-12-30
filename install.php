<?php
// First Admin, or a new password for an Admin who forgot it. The owner proves himself with the database password.
declare(strict_types=1);
require __DIR__ . '/lib/app.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/view.php';
startSession();
db();
header('X-LiteSpeed-Purge: *');      // the old home page of this address may still be in the cache
$bad = ''; $u = 'bizskill'; $name = 'BizSkill';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkToken();
    $u = username(); $name = field('name', 80);
    $new = (string)($_POST['new1'] ?? '');
    if (blocked('#install')) $bad = 'Too many wrong tries. Wait 15 minutes.';
    elseif (!hash_equals(databaseSettings()['password'], (string)($_POST['dbp'] ?? ''))) { wrongTry('#install'); $bad = 'That database password is not correct.'; }
    elseif (!preg_match('/^[a-z0-9._-]{3,40}$/', $u)) $bad = 'Username: 3 or more small letters or numbers, without spaces.';
    elseif ($name === '') $bad = 'Enter the name.';
    elseif ($new !== (string)($_POST['new2'] ?? '')) $bad = 'The two passwords are not the same.';
    elseif (($bad = passwordProblem($new)) === '') {
        q("INSERT INTO catalogue_users (name, username, pass_hash, role, active) VALUES (?, ?, ?, 'Admin', 1) ON DUPLICATE KEY UPDATE name = VALUES(name), pass_hash = VALUES(pass_hash), role = 'Admin', active = 1", [$name, $u, password_hash($new, PASSWORD_DEFAULT)]);
        signIn(q('SELECT * FROM catalogue_users WHERE username = ?', [$u])->fetch());
        flash('Admin login is ready.');
        go(url('pending'));
    }
}
top('Set up login'); ?>
<form method="post" class="box" autocomplete="off"><h1>Set up Admin login</h1>
<?php if ($bad !== ''): ?><p class="flash bad" role="alert"><?= e($bad) ?></p><?php endif ?>
<?= token() ?>
<label>Database password<input type="password" name="dbp" required autocomplete="off"><small>From Hostinger, for this website's database. It proves that you are the owner.</small></label>
<label>Name<input name="name" required maxlength="80" value="<?= e($name) ?>"></label>
<label>Username<input name="username" required maxlength="40" value="<?= e($u) ?>" autocapitalize="none"></label>
<label>New login password<input type="password" name="new1" required minlength="8" autocomplete="new-password"></label>
<label>Same password again<input type="password" name="new2" required minlength="8" autocomplete="new-password"></label>
<button>Save and log in</button></form>
<?php bottom();
