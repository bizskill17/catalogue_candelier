#!/bin/bash
# Runs the whole site against a local throw-away database. Never touches the live site.
set -e
cd "$(dirname "$0")/.."; R=$(mktemp -d); mkdir -p "$R/public_html"; DB=u380752258_catalogue
pgrep -x mariadbd >/dev/null || { mkdir -p /run/mysqld; chown mysql /run/mysqld; (mariadbd-safe --user=mysql --bind-address=127.0.0.1 >/dev/null 2>&1 &); sleep 7; }
mariadb -e "DROP DATABASE IF EXISTS $DB; CREATE DATABASE $DB; CREATE OR REPLACE USER '$DB'@'127.0.0.1' IDENTIFIED BY 'local-test'; GRANT ALL ON $DB.* TO '$DB'@'127.0.0.1'; CREATE OR REPLACE USER '$DB'@'localhost' IDENTIFIED BY 'local-test'; GRANT ALL ON $DB.* TO '$DB'@'localhost'"
cp -r *.php lib assets picture-upload "$R/public_html/"; rm -f "$R"/public_html/lib/{site,secret}.php
secret() { DB_NAME=$DB DB_USER=$DB DB_PASSWORD=$1 python3 .github/write-secret.py "$R/public_html/lib/secret.php"; }
secret local-test
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8090 -t "$R/public_html" tests/router.php >"$R/php.log" 2>&1 & P=$!
trap 'kill $P 2>/dev/null; pkill -f "127.0.0.1:8090" || true; rm -rf "$R"' EXIT
sleep 1
ROOT_DIR="$R" node tests/site.cjs
grep -iE "warning|fatal|deprecated|notice" "$R/php.log" && { echo "PHP messages in the log"; exit 1; } || true
