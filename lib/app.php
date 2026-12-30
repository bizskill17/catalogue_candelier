<?php
// Start-up and shared helpers of the chandelier catalogue. Settings and pictures live outside public_html (DATA_DIR).
declare(strict_types=1);
require __DIR__ . '/../picture-upload/common.php';
date_default_timezone_set('Asia/Kolkata');
const PICTURES = TABLE;
const PAGE_SIZE = 60;

header('Cache-Control: private, no-store');
header('X-LiteSpeed-Cache-Control: no-cache');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex, nofollow');

function e(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function url(string $page, array $more = []): string { return 'index.php?' . http_build_query(['page' => $page] + $more); }
function go(string $to): never { header('Location: ' . $to, true, 303); exit; }
function flash(string $text, bool $bad = false): void { $_SESSION['flash'] = [$text, $bad]; }
function fail(int $code, string $text): never { http_response_code($code); header('Content-Type: text/plain; charset=utf-8'); exit($text); }
/** Trimmed single-line text from a form field. */
function field(string $k, int $max): string
{
    $v = $_POST[$k] ?? '';
    return is_string($v) && mb_check_encoding($v, 'UTF-8') ? mb_substr(trim(preg_replace('/\s+/u', ' ', $v)), 0, $max) : '';
}
/** The PDF font has only Western letters, so names that are printed must fit it. */
function printable(string $v): bool { return $v === '' || @iconv('UTF-8', 'CP1252', $v) !== false; }
const NOT_PRINTABLE = 'Use English letters, because the PDF can print only those.';

function db(): PDO
{
    static $db = null;
    if ($db) return $db;
    if (databaseSettings()['password'] === '') fail(503, 'The database is not connected yet. Add DB_NAME, DB_USER and DB_PASSWORD to the GitHub Secrets and run the deployment.');
    try { $db = connect(); }
    catch (PDOException $e) { error_log('catalogue: ' . $e->getMessage()); fail(503, 'The database did not accept the login. Check DB_NAME, DB_USER and DB_PASSWORD in the GitHub Secrets.'); }
    $db->exec("SET time_zone = '+05:30'");
    migrate($db);
    return $db;
}
function q(string $sql, array $args = []): PDOStatement { $s = db()->prepare($sql); $s->execute($args); return $s; }

function migrate(PDO $db): void
{
    $has = $db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'catalogue_settings'")->fetchColumn();
    if ($has) return;
    $db->exec('CREATE TABLE IF NOT EXISTS ' . PICTURES . ' (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, file_name VARCHAR(150) NOT NULL, taken_at DATETIME NOT NULL,
        file_path VARCHAR(255) NOT NULL, mime VARCHAR(40) NOT NULL, width INT UNSIGNED NOT NULL, height INT UNSIGNED NOT NULL,
        size_bytes INT UNSIGNED NOT NULL, sha256 CHAR(64) NOT NULL, uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY file_name (file_name), KEY taken_at (taken_at)) DEFAULT CHARSET=utf8mb4');
    $columns = $db->query("SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = '" . PICTURES . "'")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('category_id', $columns, true))
        $db->exec('ALTER TABLE ' . PICTURES . ' ADD name VARCHAR(120) NULL, ADD category_id INT UNSIGNED NULL, ADD notes TEXT NULL,
            ADD updated_at DATETIME NULL, ADD updated_by INT UNSIGNED NULL, ADD deleted_at DATETIME NULL, ADD KEY category_id (category_id, deleted_at)');
    $db->exec('CREATE TABLE IF NOT EXISTS catalogue_categories (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80) NOT NULL UNIQUE) DEFAULT CHARSET=utf8mb4');
    $db->exec("CREATE TABLE IF NOT EXISTS catalogue_users (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80) NOT NULL, username VARCHAR(40) NOT NULL UNIQUE,
        pass_hash VARCHAR(255) NOT NULL, role ENUM('Admin','User') NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1) DEFAULT CHARSET=utf8mb4");
    $db->exec('CREATE TABLE IF NOT EXISTS catalogue_login_fails (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, who VARCHAR(80) NOT NULL, at INT UNSIGNED NOT NULL, KEY who (who, at)) DEFAULT CHARSET=utf8mb4');
    $db->exec('CREATE TABLE IF NOT EXISTS catalogue_company (id TINYINT UNSIGNED PRIMARY KEY, name VARCHAR(100) NOT NULL, mobile VARCHAR(60) NOT NULL, has_logo TINYINT(1) NOT NULL DEFAULT 0) DEFAULT CHARSET=utf8mb4');
    // Last on purpose: its presence means that everything above is done.
    $db->exec('CREATE TABLE IF NOT EXISTS catalogue_settings (k VARCHAR(40) PRIMARY KEY, v VARCHAR(255) NOT NULL, at DATETIME NOT NULL) DEFAULT CHARSET=utf8mb4');
}

function categories(): array
{
    return q('SELECT c.id, c.name, COUNT(p.id) AS n, MAX(p.id) AS cover FROM catalogue_categories c LEFT JOIN ' . PICTURES . ' p ON p.category_id = c.id AND p.deleted_at IS NULL GROUP BY c.id, c.name ORDER BY c.name')->fetchAll();
}
function category(int $id): ?array { return q('SELECT id, name FROM catalogue_categories WHERE id = ?', [$id])->fetch() ?: null; }
function pendingCount(): int { return (int)q('SELECT COUNT(*) FROM ' . PICTURES . ' WHERE category_id IS NULL AND deleted_at IS NULL')->fetchColumn(); }
function company(): array { return q('SELECT * FROM catalogue_company WHERE id = 1')->fetch() ?: ['name' => '', 'mobile' => '', 'has_logo' => 0]; }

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
