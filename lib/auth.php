<?php
// Sign-in, sessions and form protection.
declare(strict_types=1);
function startSession(): void
{
    $dir = DATA_DIR . '/sessions';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    session_save_path($dir);
    ini_set('session.gc_maxlifetime', '43200'); ini_set('session.gc_probability', '1'); ini_set('session.gc_divisor', '100'); ini_set('session.use_strict_mode', '1');
    session_name('catalogue');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1']);
    session_cache_limiter('');
    session_start();
    $_SESSION['token'] ??= bin2hex(random_bytes(16));
}
/** The signed-in user, read again on every request, so a change in User Master works at once. */
function me(): ?array
{
    static $me = false;
    if ($me !== false) return $me;
    $me = isset($_SESSION['uid']) ? (q('SELECT * FROM catalogue_users WHERE id = ? AND active = 1', [$_SESSION['uid']])->fetch() ?: null) : null;
    if ($me && !hash_equals(hash('sha256', $me['pass_hash']), (string)($_SESSION['stamp'] ?? ''))) $me = null;
    return $me;
}
function admin(): bool { return (me()['role'] ?? '') === 'Admin'; }
function needAdmin(): void { if (!admin()) fail(403, 'Only an Admin can do this.'); }
function signIn(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$user['id']; $_SESSION['stamp'] = hash('sha256', $user['pass_hash']); $_SESSION['token'] = bin2hex(random_bytes(16));
}
function token(): string { return '<input type="hidden" name="token" value="' . e($_SESSION['token']) . '">'; }
function checkToken(): void { if (!is_string($_POST['token'] ?? null) || !hash_equals($_SESSION['token'], $_POST['token'])) fail(400, 'This page was open too long. Go back, refresh it and try again.'); }

/** Too many wrong tries in 15 minutes, for this username or this address. */
function blocked(string $username): bool
{
    q('DELETE FROM catalogue_login_fails WHERE at < ?', [time() - 900]);
    foreach (['u:' . $username => 10, 'ip:' . ($_SERVER['REMOTE_ADDR'] ?? '') => 30] as $who => $max)
        if ((int)q('SELECT COUNT(*) FROM catalogue_login_fails WHERE who = ?', [$who])->fetchColumn() >= $max) return true;
    return false;
}
function wrongTry(string $username): void { foreach (['u:' . $username, 'ip:' . ($_SERVER['REMOTE_ADDR'] ?? '')] as $who) q('INSERT INTO catalogue_login_fails (who, at) VALUES (?, ?)', [$who, time()]); }

function username(string $k = 'username'): string { return strtolower(field($k, 40)); }
function passwordProblem(string $p): string { return strlen($p) < 8 ? 'The password needs at least 8 characters.' : (strlen($p) > 72 ? 'The password is too long.' : ''); }
