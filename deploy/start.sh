#!/bin/sh
set -eu
cd /app/backend
: "${APP_KEY:?Configure APP_KEY in Railway}"
: "${DB_DATABASE:?Configure DB_DATABASE in Railway}"
export PORT="${PORT:-8080}"
if [ "${DB_CONNECTION:-sqlite}" = sqlite ]; then
    mkdir -p "$(dirname "$DB_DATABASE")"
    if [ ! -s "$DB_DATABASE" ] && [ -f /app/deploy/initial-data.enc ]; then
        php /app/deploy/restore.php
    fi
    touch "$DB_DATABASE"
    chown www-data:www-data "$(dirname "$DB_DATABASE")" "$DB_DATABASE"
fi
php artisan migrate --force
php artisan config:cache
php artisan route:cache
chown -R www-data:www-data storage bootstrap/cache
exec frankenphp run --config /etc/caddy/Caddyfile --adapter caddyfile
