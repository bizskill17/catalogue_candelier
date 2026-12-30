<?php
// Smaller copies of the pictures. The small ones for the screen are plain files in /thumbs, so a page with 60 pictures
// needs neither PHP nor the database for them (Hostinger allows only about 20 database connections at a time).
declare(strict_types=1);
define('THUMB_DIR', dirname(__DIR__) . '/thumbs');

/** File name that can't be guessed, so only somebody who was shown the page knows the address. */
function thumbName(int $id): string
{
    static $key = null;
    if ($key === null) {
        $f = DATA_DIR . '/thumb.key';
        if (!is_file($f)) { if (!is_dir(DATA_DIR)) @mkdir(DATA_DIR, 0750, true); $h = @fopen($f, 'x'); if ($h) { fwrite($h, bin2hex(random_bytes(32))); fclose($h); chmod($f, 0600); } }
        $key = trim((string)file_get_contents($f));
        if (strlen($key) < 64) throw new RuntimeException('The key for small pictures is missing');
    }
    return $id . '-' . substr(hash_hmac('sha256', (string)$id, $key), 0, 24) . '.jpg';
}
/** Puts the finished small copy into /thumbs. */
function publishThumb(int $id): bool
{
    $to = THUMB_DIR . '/' . thumbName($id); $from = DATA_DIR . "/thumb/$id.jpg";
    if (is_file($to)) return true;
    if (!is_file($from)) return false;
    if (!is_dir(THUMB_DIR)) @mkdir(THUMB_DIR, 0755, true);
    $temp = $to . '.' . bin2hex(random_bytes(4));
    return @copy($from, $temp) && chmod($temp, 0644) && rename($temp, $to);
}
function thumbUrl(int $id): string { return publishThumb($id) ? 'thumbs/' . thumbName($id) : 'image.php?id=' . $id; }
function removeThumb(int $id): void { @unlink(THUMB_DIR . '/' . thumbName($id)); }

/** Path of a smaller JPEG copy ("thumb" for the screen, "print" for the PDF), made when first needed. Null if the picture can't be read. */
function smaller(array $p, string $kind): ?string
{
    $file = fn(string $k) => DATA_DIR . "/$k/" . $p['id'] . '.jpg';
    if (is_file($file($kind))) return $file($kind);
    $src = DATA_DIR . '/' . $p['file_path'];
    if (!is_file($src)) return null;
    @ini_set('memory_limit', '768M');
    $im = @imagecreatefromstring((string)file_get_contents($src));
    if (!$im) return null;
    foreach (['print' => [1000, 84], 'thumb' => [420, 80]] as $k => [$max, $quality]) {      // both at once: the picture is open already
        $w = imagesx($im); $h = imagesy($im); $r = min(1, $max / max($w, $h));
        $nw = max(1, (int)round($w * $r)); $nh = max(1, (int)round($h * $r));
        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
        if (!is_dir(DATA_DIR . "/$k")) @mkdir(DATA_DIR . "/$k", 0755, true);
        $temp = tempnam(DATA_DIR . "/$k", 'tmp');
        imagejpeg($out, $temp, $quality); chmod($temp, 0644); rename($temp, $file($k));
        $im = $out;
    }
    return is_file($file($kind)) ? $file($kind) : null;
}
