#!/bin/bash
# Restore into an EMPTY database: restore.sh <backup-file> <database>. Refuses to overwrite data.
set -euo pipefail
file="${1:?backup file}"; database="${2:?target database}"
: "${BACKUP_PASSPHRASE:?set BACKUP_PASSPHRASE}"
export MYSQL_PWD="$DB_PASSWORD"
sql=(mysql --no-defaults -h"$DB_HOST" -P"${DB_PORT:-3306}" -u"$DB_USERNAME")
tables=$("${sql[@]}" -Nse "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$database'")
if [ "$tables" != "0" ]; then
    echo "Database $database has $tables tables. Restore only into an empty database." >&2
    exit 1
fi
openssl enc -d -aes-256-cbc -pbkdf2 -iter 600000 -pass env:BACKUP_PASSPHRASE -in "$file" | gunzip | "${sql[@]}" "$database"
"${sql[@]}" "$database" -e "SELECT (SELECT COUNT(*) FROM schools) AS schools, (SELECT COUNT(*) FROM users) AS users, (SELECT COUNT(*) FROM audit_logs) AS audit_logs"
