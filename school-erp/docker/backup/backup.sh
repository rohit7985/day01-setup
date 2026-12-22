#!/bin/bash
# Encrypted nightly dump: backup.sh [target-dir]. Restore: restore.sh <file> <database>.
# Needs DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD, BACKUP_PASSPHRASE.
set -euo pipefail
umask 077
target="${1:-/backups}"
: "${BACKUP_PASSPHRASE:?set BACKUP_PASSPHRASE}"
file="$target/${DB_DATABASE}-$(date -u +%Y%m%dT%H%M%SZ).sql.gz.enc"
export MYSQL_PWD="$DB_PASSWORD"
mysqldump --no-defaults -h"$DB_HOST" -P"${DB_PORT:-3306}" -u"$DB_USERNAME" \
    --single-transaction --quick --routines --triggers --no-tablespaces --set-gtid-purged=OFF "$DB_DATABASE" \
  | gzip | openssl enc -aes-256-cbc -pbkdf2 -iter 600000 -salt -pass env:BACKUP_PASSPHRASE -out "$file.part"
# Prove that the file decrypts to a complete dump before giving it its final name.
openssl enc -d -aes-256-cbc -pbkdf2 -iter 600000 -pass env:BACKUP_PASSPHRASE -in "$file.part" | gunzip | tail -n 1 | grep -q 'Dump completed'
mv "$file.part" "$file"
find "$target" -name "${DB_DATABASE}-*.sql.gz.enc" -mtime +"${BACKUP_RETENTION_DAYS:-35}" -delete
echo "$file"
