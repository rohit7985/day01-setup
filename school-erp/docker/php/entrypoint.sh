#!/bin/sh
# Caches configuration from the container's environment, then runs the given command.
set -e
php artisan package:discover --ansi -q
if [ "$APP_ENV" = "production" ] || [ "$APP_ENV" = "staging" ]; then
    php artisan config:cache -q
    php artisan route:cache -q
fi
exec "$@"
