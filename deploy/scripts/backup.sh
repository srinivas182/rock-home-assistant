#!/usr/bin/env bash
# Back up the assistant: the homerock_ai tables (not the read-only views,
# which deploy/sql/02_readonly_views.sql recreates) and uploaded knowledge
# documents. Keeps BACKUP_KEEP_DAYS days locally (default 14) and, if
# BACKUP_RCLONE_REMOTE is set in .env and rclone is installed, copies each
# backup there too (for example a DigitalOcean Spaces bucket).
set -euo pipefail
. "$(dirname "$0")/lib.sh"

BACKUP_DIR="${BACKUP_DIR:-/var/backups/homerock-ai}"
KEEP_DAYS="$(env_get BACKUP_KEEP_DAYS)"; KEEP_DAYS="${KEEP_DAYS:-14}"
STAMP="$(date -u +%Y%m%d-%H%M%S)"
umask 077
mkdir -p "$BACKUP_DIR"

DB_HOST="$(env_get DB_HOST)"; DB_PORT="$(env_get DB_PORT)"; DB_PORT="${DB_PORT:-3306}"
DB_NAME="$(env_get DB_DATABASE)"; DB_USER="$(env_get DB_USERNAME)"
export MYSQL_PWD; MYSQL_PWD="$(env_get DB_PASSWORD)"

# The MariaDB client runs in a throwaway container, so nothing extra is installed.
client() { docker run --rm -i --network host -e MYSQL_PWD mariadb:11 "$@"; }

say "Listing tables in $DB_NAME"
TABLES="$(client mariadb -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" -N -B \
    -e "SELECT table_name FROM information_schema.tables WHERE table_schema='${DB_NAME}' AND table_type='BASE TABLE'" | tr '\n' ' ')"
[ -n "$TABLES" ] || die "No tables found in $DB_NAME."

DB_FILE="$BACKUP_DIR/homerock_ai-$STAMP.sql.gz"
say "Dumping database"
# shellcheck disable=SC2086
client mariadb-dump -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" \
    --single-transaction --quick --routines=false --triggers --hex-blob --no-tablespaces \
    "$DB_NAME" $TABLES | gzip -9 > "$DB_FILE"
gzip -t "$DB_FILE"
ok "$(du -h "$DB_FILE" | cut -f1) $DB_FILE"

FILES_FILE="$BACKUP_DIR/knowledge-files-$STAMP.tar.gz"
say "Archiving uploaded documents"
if docker volume inspect "$STORAGE_VOLUME" >/dev/null 2>&1; then
    docker run --rm -v "$STORAGE_VOLUME":/data:ro alpine tar -czf - -C /data . > "$FILES_FILE"
    ok "$(du -h "$FILES_FILE" | cut -f1) $FILES_FILE"
else
    warn "Storage volume not found; skipped documents."
fi

REMOTE="$(env_get BACKUP_RCLONE_REMOTE)"
if [ -n "$REMOTE" ]; then
    if command -v rclone >/dev/null 2>&1; then
        say "Copying to $REMOTE"
        rclone copy "$DB_FILE" "$REMOTE"
        [ -f "$FILES_FILE" ] && rclone copy "$FILES_FILE" "$REMOTE"
        ok "Copied off the Droplet"
    else
        warn "BACKUP_RCLONE_REMOTE is set but rclone is not installed."
    fi
fi

find "$BACKUP_DIR" -type f -name '*.gz' -mtime +"$KEEP_DAYS" -delete
ok "Backups older than $KEEP_DAYS days removed"
