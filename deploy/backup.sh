#!/usr/bin/env bash
# Daily backup of the database and uploaded files. Cron: 30 2 * * * /var/www/chinese-mastery-bd/deploy/backup.sh
# Copy the result to another machine or bucket as well: a backup on the same disk is lost together with it.
set -euo pipefail
umask 077
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DEST="${BACKUP_DIR:-/var/backups/chinese-mastery-bd}"
KEEP_DAYS="${KEEP_DAYS:-14}"
STAMP="$(date +%Y%m%d-%H%M%S)"
val() { grep -E "^$1=" "$ROOT/backend/.env" | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
mkdir -p "$DEST"
MYSQL_PWD="$(val DB_PASSWORD)" mysqldump --single-transaction --quick --no-tablespaces -h "$(val DB_HOST)" -P "$(val DB_PORT)" -u "$(val DB_USERNAME)" "$(val DB_DATABASE)" | gzip > "$DEST/db-$STAMP.sql.gz.part"
mv "$DEST/db-$STAMP.sql.gz.part" "$DEST/db-$STAMP.sql.gz"
tar -czf "$DEST/files-$STAMP.tar.gz" -C "$ROOT/backend/storage" app
find "$DEST" -name '*.gz' -mtime +"$KEEP_DAYS" -delete
echo "Saved $DEST/db-$STAMP.sql.gz and files-$STAMP.tar.gz"
