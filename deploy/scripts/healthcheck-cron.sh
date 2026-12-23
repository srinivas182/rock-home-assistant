#!/usr/bin/env bash
# Run from cron every 10 minutes (installed by setup-droplet.sh). Logs the
# result and, if HEALTH_ALERT_WEBHOOK is set in .env (Slack, Teams or any
# URL that accepts JSON), posts once when the assistant becomes unhealthy and
# once when it recovers.
set -uo pipefail
. "$(dirname "$0")/lib.sh"

STATE_FILE=/var/lib/homerock-ai-health.state
WEBHOOK="$(env_get HEALTH_ALERT_WEBHOOK)"

OUTPUT="$(compose exec -T app php artisan assistant:health --json 2>&1)"
STATUS=$?
NOW="$(date -u +%FT%TZ)"
PREVIOUS="$(cat "$STATE_FILE" 2>/dev/null || echo healthy)"

if [ $STATUS -eq 0 ]; then CURRENT=healthy; else CURRENT=unhealthy; fi
echo "$NOW $CURRENT"
echo "$CURRENT" > "$STATE_FILE"

if [ -n "$WEBHOOK" ] && [ "$CURRENT" != "$PREVIOUS" ]; then
    if [ "$CURRENT" = unhealthy ]; then
        FAILED="$(printf '%s' "$OUTPUT" | grep -o '"check": "[^"]*",[[:space:]]*"status": "fail"' | sed 's/"check": "\([^"]*\)".*/\1/' | paste -sd ', ' -)"
        TEXT="HomeRock AI assistant on $(ai_domain) is unhealthy: ${FAILED:-see /var/log/homerock-ai-health.log}"
    else
        TEXT="HomeRock AI assistant on $(ai_domain) has recovered."
    fi
    curl -fsS -m 10 -H 'Content-Type: application/json' --data "{\"text\": \"${TEXT//\"/\\\"}\"}" "$WEBHOOK" >/dev/null || echo "$NOW alert failed"
fi
exit $STATUS
