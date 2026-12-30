<?php
// Receives pictures from ChandelierUploader.exe. Plain-text answers; a good one starts with "OK".
declare(strict_types=1);
require __DIR__ . '/common.php';
require __DIR__ . '/../lib/pictures.php';
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

function stop(int $code, string $text) { http_response_code($code); exit($text . "\n"); }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') stop(405, 'This address is for the Chandelier Uploader app.');

try {
    $db = connect();
    $hash = uploadKeyHash($db);
    if ($hash === '') stop(503, 'NOT SET UP');
    if (!hash_equals($hash, hash('sha256', (string)($_SERVER['HTTP_X_UPLOAD_KEY'] ?? '')))) { usleep(500000); stop(401, 'WRONG KEY'); }
    $action = (string)($_GET['action'] ?? '');

    if ($action === 'last') {
        $last = $db->query('SELECT MAX(taken_at) AS t, COUNT(*) AS n FROM ' . TABLE)->fetch();
        echo "OK\ncount=" . $last['n'] . "\n";
        if ($last['t'] !== null) {
            echo 'last=' . $last['t'] . "\n";
            $q = $db->prepare('SELECT file_name FROM ' . TABLE . ' WHERE taken_at = ? ORDER BY id');
            $q->execute([$last['t']]);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $name) echo 'name=' . $name . "\n";
        }
        exit;
    }
    if ($action !== 'upload') stop(400, 'UNKNOWN ACTION');

    $name = (string)($_GET['name'] ?? '');
    if (strlen($name) > 150 || !preg_match('/^[A-Za-z0-9 _()-]*?(\d{4}-\d\d-\d\d)_(\d\d-\d\d-\d\d)(_\d+)?\.(jpe?g|png|gif|bmp)$/iD', $name, $m)) stop(422, 'BAD NAME');
    $taken = DateTime::createFromFormat('!Y-m-d H-i-s', $m[1] . ' ' . $m[2]);
    if (!$taken || $taken->format('Y-m-d H-i-s') !== $m[1] . ' ' . $m[2]) stop(422, 'BAD DATE');

    $q = $db->prepare('SELECT 1 FROM ' . TABLE . ' WHERE file_name = ?');
    $q->execute([$name]);
    if ($q->fetchColumn()) stop(200, "OK\nresult=already there");

    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > MAX_BYTES) stop(422, 'TOO LARGE');
    $data = (string)file_get_contents('php://input', false, null, 0, MAX_BYTES + 1);
    if (strlen($data) > MAX_BYTES) stop(422, 'TOO LARGE');
    $sha = hash('sha256', $data);
    if (!hash_equals($sha, strtolower((string)($_GET['sha256'] ?? '')))) stop(400, 'INCOMPLETE');      // damaged on the way: the app tries again
    $info = @getimagesizefromstring($data);
    $types = ['image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png'], 'image/gif' => ['gif'], 'image/bmp' => ['bmp'], 'image/x-ms-bmp' => ['bmp']];
    if (!$info || !in_array(strtolower($m[4]), $types[$info['mime']] ?? [], true)) stop(422, 'NOT A PICTURE');

    $folder = 'pictures/' . substr($m[1], 0, 7);
    $dir = DATA_DIR . '/' . $folder;
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) throw new RuntimeException('Cannot create the picture folder');
    $temp = tempnam($dir, 'up-');
    if ($temp === false || file_put_contents($temp, $data) !== strlen($data) || !chmod($temp, 0644) || !rename($temp, $dir . '/' . $name))
        throw new RuntimeException('Cannot save the picture');
    $q = $db->prepare('INSERT INTO ' . TABLE . ' (file_name, taken_at, file_path, mime, width, height, size_bytes, sha256) VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE file_name = file_name');
    $q->execute([$name, $taken->format('Y-m-d H:i:s'), $folder . '/' . $name, $info['mime'], $info[0], $info[1], strlen($data), $sha]);
    $id = (int)$db->lastInsertId();
    $db = $q = null;      // the connection is free for others while the small copies are made
    if ($id) try { smaller(['id' => $id, 'file_path' => $folder . '/' . $name], 'thumb'); publishThumb($id); } catch (Throwable $e) { error_log('picture-upload: ' . $e->getMessage()); }
    echo "OK\nresult=saved\n";
} catch (Throwable $e) {
    error_log('picture-upload: ' . $e->getMessage());
    stop(500, 'SERVER ERROR');
}
