#!/usr/bin/env bash
# Restore the assistant database (and optionally documents) from backup.sh files.
#
#   sudo deploy/scripts/restore.sh /var/backups/homerock-ai/homerock_ai-20270105-023000.sql.gz \
#        [/var/backups/homerock-ai/knowledge-files-20270105-023000.tar.gz]
#
# Stops the containers, replaces the homerock_ai tables, restores documents,
# starts again and runs the health check. Takes a fresh backup first.
set -euo pipefail
. "$(dirname "$0")/lib.sh"

DB_FILE="${1:-}"; FILES_FILE="${2:-}"
[ -f "$DB_FILE" ] || die "Usage: restore.sh <homerock_ai-*.sql.gz> [knowledge-files-*.tar.gz]"
gzip -t "$DB_FILE" || die "$DB_FILE is not a valid gzip file."

read -r -p "This replaces the assistant's conversations, settings and knowledge base with the backup. Type RESTORE to continue: " answer
[ "$answer" = "RESTORE" ] || die "Cancelled."

say "Safety backup of the current state"
"$(dirname "$0")/backup.sh"

DB_HOST="$(env_get DB_HOST)"; DB_PORT="$(env_get DB_PORT)"; DB_PORT="${DB_PORT:-3306}"
DB_NAME="$(env_get DB_DATABASE)"; DB_USER="$(env_get DB_USERNAME)"
export MYSQL_PWD; MYSQL_PWD="$(env_get DB_PASSWORD)"

say "Stopping the assistant"
compose stop web queue scheduler app

say "Restoring database"
gunzip -c "$DB_FILE" | docker run --rm -i --network host -e MYSQL_PWD mariadb:11 \
    mariadb -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" "$DB_NAME"
ok "Database restored"

if [ -n "$FILES_FILE" ]; then
    [ -f "$FILES_FILE" ] || die "$FILES_FILE not found."
    docker volume inspect "$STORAGE_VOLUME" >/dev/null 2>&1 || die "Storage volume $STORAGE_VOLUME not found."
    docker run --rm -i -v "$STORAGE_VOLUME":/data alpine sh -c 'rm -rf /data/* && tar -xzf - -C /data && chown -R 33:33 /data' < "$FILES_FILE"
    ok "Documents restored"
fi

say "Starting the assistant"
compose up -d
compose exec -T app php artisan migrate --force
compose exec -T app php artisan assistant:health || die "Restored, but the health check failed. See above."
ok "Restore complete"
