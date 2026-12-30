# Chandelier Catalogue
catalogue.bizskilledu.com - PHP 8.1+, MySQL.

- `index.php` Pending, Category Wise, Category / User / Company Master. `pdf.php` category PDF. `image.php` pictures (login needed).
- `picture-upload/` receives pictures from the uploader app. The upload key is made on the Settings page.
- `install.php` first Admin login, or a new password for a forgotten one (asks for the database password).
- `desktop-apps/` source of the Windows downloader and uploader.

## Deployment
Every push to `main` is checked and uploaded to Hostinger by GitHub Actions. It needs these repository Secrets (Settings > Secrets and variables > Actions):
`FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD` (an FTP account that opens in this website's `public_html`) and `DB_NAME`, `DB_USER`, `DB_PASSWORD`.
The database Secrets are written to `lib/secret.php` on the server only.

Passwords, the upload key and the pictures are not in this repository. The pictures are in `picture-upload-data`, beside `public_html`.
Test: `tests/run.sh` (needs MariaDB and PHP; it uses a local test database only).
