#!/bin/sh
# Builds Laravel's caches inside each container (app, queue, scheduler) at
# start, so every process reads the same .env without manual cache commands.
set -e

if [ "${APP_ENV:-production}" = "production" ]; then
    php artisan optimize --no-interaction >/dev/null
    php artisan filament:optimize --no-interaction >/dev/null
fi

exec "$@"
