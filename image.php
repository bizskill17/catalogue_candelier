<?php
// Pictures for signed-in users only.
declare(strict_types=1);
require __DIR__ . '/lib/app.php';
require __DIR__ . '/lib/auth.php';
startSession();
if (!me()) fail(403, 'Log in first.');
session_write_close();
if (isset($_GET['logo'])) { $file = DATA_DIR . '/logo.png'; $mime = 'image/png'; }
else {
    $p = q('SELECT id, name, file_name, file_path, mime FROM ' . PICTURES . ' WHERE id = ? AND deleted_at IS NULL', [(int)($_GET['id'] ?? 0)])->fetch();
    if (!$p) fail(404, 'No such picture.');
    $file = isset($_GET['full']) ? null : smaller($p, 'thumb'); $mime = 'image/jpeg';
    if ($file) publishThumb((int)$p['id']);
    if (!$file) { $file = DATA_DIR . '/' . $p['file_path']; $mime = $p['mime']; }
}
if (!is_file($file)) fail(404, 'No such picture.');
header('Cache-Control: private, max-age=' . (isset($_GET['logo']) && !isset($_GET['v']) ? 0 : 604800));
header('Content-Type: ' . $mime);
if (isset($p, $_GET['download'])) {
    $as = trim(preg_replace('/[^A-Za-z0-9_-]+/', ' ', (string)$p['name']));
    header('Content-Disposition: attachment; filename="' . ($as === '' ? $p['file_name'] : $as . '.' . strtolower(pathinfo($p['file_name'], PATHINFO_EXTENSION))) . '"');
}
header('Content-Length: ' . filesize($file));
readfile($file);
