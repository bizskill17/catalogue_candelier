<?php
// Start-up and shared helpers of the chandelier catalogue. Settings and pictures live outside public_html (DATA_DIR).
declare(strict_types=1);
require __DIR__ . '/../picture-upload/common.php';
require __DIR__ . '/pictures.php';
date_default_timezone_set('Asia/Kolkata');
const PICTURES = TABLE;
/** Phones get 20 pictures on a page. */
function perPage(int $computer): int { return str_contains($_SERVER['HTTP_USER_AGENT'] ?? '', 'Mobi') ? 20 : $computer; }

header('Cache-Control: private, no-store');
header('X-LiteSpeed-Cache-Control: no-cache');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex, nofollow');

function e(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function url(string $page, array $more = []): string { return $page . ($more ? '?' . http_build_query($more) : ''); }      // .htaccess gives it to index.php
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
    catch (PDOException $e) {
        error_log('catalogue: ' . $e->getMessage());
        fail(503, in_array((int)$e->getCode(), [1044, 1045, 1049], true) ? 'The database did not accept the login. Check DB_NAME, DB_USER and DB_PASSWORD in the GitHub Secrets.' : 'The database is busy. Refresh the page in a moment.');
    }
    $db->exec("SET time_zone = '+05:30', group_concat_max_len = 1000000");
    migrate($db);
    return $db;
}
function q(string $sql, array $args = []): PDOStatement { $s = db()->prepare($sql); $s->execute($args); return $s; }

function migrate(PDO $db): void
{
    $done = DATA_DIR . '/schema-2-' . md5(databaseSettings()['name']);      // spares a slow question to the database on every page
    if (is_file($done)) return;
    $has = $db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'catalogue_settings'")->fetchColumn();
    if ($has) { manyCategories($db); @touch($done); return; }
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
    manyCategories($db);
}
/** One picture can be in many categories. The old single category (category_id) is copied once and not used any more. */
function manyCategories(PDO $db): void
{
    if ($db->query("SELECT 1 FROM catalogue_settings WHERE k = 'many_categories'")->fetchColumn()) return;
    $db->exec('CREATE TABLE IF NOT EXISTS catalogue_in_category (picture_id INT UNSIGNED NOT NULL, category_id INT UNSIGNED NOT NULL, PRIMARY KEY (picture_id, category_id), KEY category_id (category_id)) DEFAULT CHARSET=utf8mb4');
    $db->exec('INSERT IGNORE INTO catalogue_in_category (picture_id, category_id) SELECT id, category_id FROM ' . PICTURES . ' WHERE category_id IS NOT NULL AND deleted_at IS NULL');
    $db->exec("INSERT IGNORE INTO catalogue_settings (k, v, at) VALUES ('many_categories', '1', NOW())");
}
const PENDING = 'NOT EXISTS (SELECT 1 FROM catalogue_in_category x WHERE x.picture_id = ' . PICTURES . '.id)';
const IN_CATEGORY = 'id IN (SELECT picture_id FROM catalogue_in_category WHERE category_id = ?)';
/** Puts one picture in exactly these categories; none means Pending. */
function putIn(int $id, array $cats): void
{
    db()->beginTransaction();
    q('SELECT id FROM ' . PICTURES . ' WHERE id = ? FOR UPDATE', [$id]);
    q('DELETE FROM catalogue_in_category WHERE picture_id = ?', [$id]);
    foreach ($cats as $c) q('INSERT INTO catalogue_in_category (picture_id, category_id) VALUES (?, ?)', [$id, $c['id']]);
    db()->commit();
}

function categories(): array
{
    return q('SELECT c.id, c.name, COUNT(p.id) AS n, MAX(p.id) AS cover, GROUP_CONCAT(p.id) AS ids FROM catalogue_categories c LEFT JOIN catalogue_in_category x ON x.category_id = c.id LEFT JOIN ' . PICTURES . ' p ON p.id = x.picture_id AND p.deleted_at IS NULL GROUP BY c.id, c.name ORDER BY c.name')->fetchAll();
}
function category(int $id): ?array { return q('SELECT id, name FROM catalogue_categories WHERE id = ?', [$id])->fetch() ?: null; }
function pendingCount(): int { return (int)q('SELECT COUNT(*) FROM ' . PICTURES . ' WHERE deleted_at IS NULL AND ' . PENDING)->fetchColumn(); }
function company(): array { return q('SELECT * FROM catalogue_company WHERE id = 1')->fetch() ?: ['name' => '', 'mobile' => '', 'has_logo' => 0]; }
