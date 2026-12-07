#!/bin/sh
set -eu
cd /var/www/html

if [ "${1:-}" = preview ]; then
    # A disposable preview must never use production election data.
    [ "${DB_CONNECTION:-}" = sqlite ]
    [ "${DB_DATABASE:-}" = /var/www/html/database/test.sqlite ]
    if [ -z "${APP_KEY:-}" ]; then
        keyfile=/var/www/html/database/.preview-app-key
        if [ ! -s "$keyfile" ]; then
            (umask 077; php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$keyfile")
        fi
        export APP_KEY="$(cat "$keyfile")"
    fi
fi
# Render persists this generated secret for production deployments.
if [ -z "${APP_KEY:-}" ]; then
    : "${RENDER_LARAVEL_KEY:?Missing persistent Laravel encryption secret}"
    export APP_KEY="$(php -r 'echo "base64:".base64_encode(hash("sha256", getenv("RENDER_LARAVEL_KEY"), true));')"
fi
if [ -z "${APP_URL:-}" ]; then
    : "${RENDER_EXTERNAL_URL:?Set APP_URL to the public HTTPS URL}"
    export APP_URL="$RENDER_EXTERNAL_URL"
fi
if [ "${1:-}" = migrate ]; then
    php artisan migrate --force
    if [ -n "${PRIVATE_RESTORE_SHA256:-}" ]; then
        php docker/private-restore.php
    fi
    exit 0
fi
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
if [ "${1:-}" = preview ]; then
    touch "$DB_DATABASE"
    chown www-data:www-data "$DB_DATABASE" database
    php artisan config:clear
    php artisan migrate --force
fi
php artisan storage:link --force
php artisan config:cache
chown -R www-data:www-data bootstrap/cache
exec apache2-foreground
