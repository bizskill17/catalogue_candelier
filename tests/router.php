<?php
// Does for the test server what .htaccess does on the website.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$rule = preg_match('/^RewriteRule (\S+) index\.php/m', file_get_contents(__DIR__ . '/../.htaccess'), $m) ? $m[1] : '^$';
if (!preg_match('#' . $rule . '#', ltrim($path, '/'), $m)) return false;
$_GET['page'] = $m[1]; chdir($_SERVER['DOCUMENT_ROOT']); require $_SERVER['DOCUMENT_ROOT'] . '/index.php';
