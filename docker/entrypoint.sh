#!/usr/bin/env bash
set -euo pipefail

ROLE="${CONTAINER_ROLE:-app}"

if [ "$ROLE" = "app" ]; then
    php artisan migrate --force --no-interaction
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    exec php-fpm -F
elif [ "$ROLE" = "worker" ]; then
    exec php artisan queue:work --sleep=3 --tries=3 --max-time=3600
elif [ "$ROLE" = "scheduler" ]; then
    exec php artisan schedule:work
else
    exec "$@"
fi
