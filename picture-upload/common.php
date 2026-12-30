<?php
// Database connection and shared settings of the website and the picture receiver.
declare(strict_types=1);
ini_set('display_errors', '0');
const TABLE = 'chandelier_pictures';
const MAX_BYTES = 32 * 1024 * 1024;

// Outside public_html: not reachable from a browser, and not wiped when the website itself is redeployed.
define('DATA_DIR', dirname(__DIR__, 2) . '/picture-upload-data');

/** Database name, user and password. GitHub writes lib/secret.php from its Secrets; lib/site.php and config.php are the older way. */
function databaseSettings(): array
{
    $read = fn(string $f): array => is_file($f) ? (array)require $f : [];
    $s = $read(__DIR__ . '/../lib/secret.php');
    if (($s['password'] ?? '') !== '') return $s;
    $old = $read(DATA_DIR . '/config.php');
    return $read(__DIR__ . '/../lib/site.php') + ['name' => '', 'user' => '', 'password' => $old['db_password'] ?? ''];
}
function connect(): PDO
{
    $s = databaseSettings();
    for ($try = 1; ; $try++)
        try {
            return new PDO('mysql:host=127.0.0.1;port=3306;dbname=' . $s['name'] . ';charset=utf8mb4', $s['user'], $s['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 10]);
        } catch (PDOException $e) {      // no free connection just now: wait a little and ask again
            if ($try >= 12 || !in_array((int)$e->getCode(), [2002, 1040, 1203, 1226], true)) throw $e;
            usleep(random_int(80000, 250000));
        }
}
/** Fingerprint of the upload key: from the Settings page, or else the one made by the first setup page. */
function uploadKeyHash(PDO $db): string
{
    try { $h = $db->query("SELECT v FROM catalogue_settings WHERE k = 'upload_key'")->fetchColumn(); }
    catch (PDOException) { $h = false; }
    if (is_string($h) && $h !== '') return $h;
    return is_file(DATA_DIR . '/config.php') ? (string)((require DATA_DIR . '/config.php')['key_hash'] ?? '') : '';
}
