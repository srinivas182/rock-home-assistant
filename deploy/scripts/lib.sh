#!/usr/bin/env bash
# Shared helpers for the deploy scripts. Sourced, not run.

REPO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
ENV_FILE="$REPO_DIR/ai-service/.env"
COMPOSE_DIR="$REPO_DIR/deploy/docker"

say()  { printf '\033[1;34m==>\033[0m %s\n' "$*"; }
ok()   { printf '\033[1;32m ok\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33m !!\033[0m %s\n' "$*" >&2; }
die()  { printf '\033[1;31mERR\033[0m %s\n' "$*" >&2; exit 1; }

# Read one value from ai-service/.env without executing the file.
env_get() {
    local key="$1" line
    [ -f "$ENV_FILE" ] || die "Missing $ENV_FILE (copy ai-service/.env.example and fill it in)."
    line="$(grep -E "^${key}=" "$ENV_FILE" | tail -n1 || true)"
    line="${line#*=}"
    line="${line%\"}"; line="${line#\"}"
    line="${line%\'}"; line="${line#\'}"
    printf '%s' "$line"
}

# The domain Caddy serves, taken from APP_URL.
ai_domain() {
    local url; url="$(env_get APP_URL)"
    url="${url#https://}"; url="${url#http://}"
    printf '%s' "${url%%/*}"
}

# Docker volume holding uploaded documents (compose project "homerock-ai").
# shellcheck disable=SC2034  # used by the scripts that source this file
STORAGE_VOLUME="homerock-ai_storage"

compose() {
    (cd "$COMPOSE_DIR" && AI_DOMAIN="$(ai_domain)" docker compose "$@")
}
