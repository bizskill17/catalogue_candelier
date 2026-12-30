#!/bin/bash
# Uploads deploy/ to the website over encrypted FTP. Files that are only on the server are left alone.
set -euo pipefail
command -v lftp >/dev/null || { sudo apt-get update -qq; sudo apt-get install -y -qq lftp >/dev/null; }
trim() { printf '%s' "$1" | tr -d '\r\n' | sed 's/^ *//; s/ *$//'; }
SERVER=$(trim "$FTP_SERVER"); LOGIN=$(trim "$FTP_USERNAME"); LFTP_PASSWORD=$(trim "$FTP_PASSWORD"); export LFTP_PASSWORD
# The certificate is not checked: Hostinger's is not made for the IP address. The connection must be encrypted, or nothing is sent.
timeout 420 lftp -c "
set cmd:fail-exit yes
set ftp:ssl-force true
set ftp:ssl-protect-data true
set ssl:verify-certificate no
set net:timeout 25
set net:max-retries 3
set net:reconnect-interval-base 5
set xfer:use-temp-file yes
set ftp:use-site-chmod no
open --env-password --user \"$LOGIN\" \"ftp://$SERVER\"
mirror --reverse --no-perms --verbose=1 --parallel=1 deploy/ ./
"
echo "Uploaded."
