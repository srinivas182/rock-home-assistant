#!/usr/bin/env bash
# Deploy or update the HomeRock AI assistant on the Droplet.
#
#   sudo deploy/scripts/deploy.sh --first-run      first install
#   sudo deploy/scripts/deploy.sh                  update to the latest main
#   sudo deploy/scripts/deploy.sh --ref v1.2.0     deploy a tag or commit
#
# Steps: check .env, back up, pull, build, migrate, restart workers, run
# assistant:health. If the health check fails after an update, the previous
# code is put back automatically (database changes are additive and stay).
set -euo pipefail
. "$(dirname "$0")/lib.sh"

FIRST_RUN=0; REF="main"; ROLLBACK=1; ADMIN_EMAIL=""
while [ $# -gt 0 ]; do
    case "$1" in
        --first-run) FIRST_RUN=1 ;;
        --ref) REF="$2"; shift ;;
        --no-rollback) ROLLBACK=0 ;;
        --admin-email) ADMIN_EMAIL="$2"; shift ;;
        -h|--help) sed -n 2,12p "$0"; exit 0 ;;
        *) die "Unknown option $1" ;;
    esac
    shift
done

say "Checking ai-service/.env"
for key in APP_URL DB_HOST DB_PASSWORD READONLY_DB_PASSWORD AI_BRIDGE_SECRET RIGHTALLY_BASE_URL ANTHROPIC_API_KEY ASSISTANT_ALLOWED_ORIGINS; do
    [ -n "$(env_get "$key")" ] || die "$key is empty in ai-service/.env"
done
[ "$(env_get APP_ENV)" = "production" ] || warn "APP_ENV is not production."
[ "$(env_get APP_DEBUG)" = "false" ] || die "APP_DEBUG must be false."
[ "$(stat -c %a "$ENV_FILE")" = "600" ] || { chmod 600 "$ENV_FILE"; ok "Set .env permissions to 600"; }
ok "Domain: $(ai_domain)"

cd "$REPO_DIR"
PREVIOUS="$(git rev-parse HEAD)"

if [ "$FIRST_RUN" -eq 0 ]; then
    say "Backing up before the update"
    "$REPO_DIR/deploy/scripts/backup.sh"
fi

say "Fetching $REF"
git fetch --tags --quiet origin
git checkout --quiet "$REF"
[ "$REF" = "main" ] && git pull --ff-only --quiet origin main
CURRENT="$(git rev-parse HEAD)"
ok "Code at $(git log -1 --format='%h %s')"

if [ -z "$(env_get APP_KEY)" ]; then
    say "Generating APP_KEY"
    compose build --quiet app
    KEY="$(compose run --rm --no-deps -T --entrypoint php app artisan key:generate --show)"
    sed -i "s#^APP_KEY=.*#APP_KEY=${KEY}#" "$ENV_FILE"
    ok "APP_KEY set"
fi

start_stack() {
    say "Building and starting containers"
    compose build --quiet
    compose up -d --remove-orphans redis app
    compose run --rm public-sync >/dev/null
    say "Running database migrations"
    compose exec -T app php artisan migrate --force
    compose up -d --remove-orphans
    compose exec -T app php artisan queue:restart >/dev/null
}

start_stack

if [ "$FIRST_RUN" -eq 1 ]; then
    say "First run: default access rules"
    compose exec -T app php artisan assistant:install
    if [ -n "$ADMIN_EMAIL" ]; then
        compose exec app php artisan assistant:emergency-admin "$ADMIN_EMAIL"
    else
        warn "No --admin-email given. Create the emergency account later with:"
        warn "  cd deploy/docker && docker compose exec app php artisan assistant:emergency-admin you@homerockrealty.com"
    fi
fi

say "Waiting for the app container"
for _ in $(seq 1 30); do
    [ "$(docker inspect -f '{{.State.Health.Status}}' "$(compose ps -q app)" 2>/dev/null)" = "healthy" ] && break
    sleep 2
done
if curl -fsS -o /dev/null -m 10 "https://$(ai_domain)/up"; then
    ok "https://$(ai_domain)/up answers"
else
    warn "https://$(ai_domain)/up does not answer yet (DNS or the certificate may still be pending)."
fi

say "Health check"
if compose exec -T app php artisan assistant:health --live; then
    ok "Deployed $(git log -1 --format='%h') to https://$(ai_domain)"
    exit 0
fi

if [ "$FIRST_RUN" -eq 1 ] || [ "$ROLLBACK" -eq 0 ] || [ "$PREVIOUS" = "$CURRENT" ]; then
    die "Health check failed. Fix the FAIL lines above and run this script again."
fi

warn "Health check failed; putting back $(git log -1 --format='%h' "$PREVIOUS")"
git checkout --quiet "$PREVIOUS"
start_stack
compose exec -T app php artisan assistant:health || true
die "Update rolled back to $PREVIOUS. The database keeps any new tables or columns (they are additive). Backup taken before the update: /var/backups/homerock-ai"
