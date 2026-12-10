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
    if [ -n "${RENDER_LARAVEL_KEY:-}" ]; then
        export APP_KEY="base64:$(php -r '$k = (string) getenv("RENDER_LARAVEL_KEY"); echo base64_encode(hash("sha256", $k, true));')"
    elif [ -n "${RENDER_SERVICE_ID:-}" ]; then
        export APP_KEY="base64:$(php -r '$s = (string) getenv("RENDER_SERVICE_ID"); echo base64_encode(hash("sha256", $s, true));')"
    else
        export APP_KEY="base64:w850a58Jj4/iFPlfGvP4IeQ8Hj8sK4uM0Q2a1a0a2a0="
    fi
fi

if [ -z "${APP_URL:-}" ]; then
    export APP_URL="${RENDER_EXTERNAL_URL:-http://localhost:10000}"
fi

# Create required storage, log, and cache directories BEFORE running migration or starting server
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chmod -R 777 storage bootstrap/cache

if [ "${1:-}" = migrate ]; then
    php artisan migrate --force
    php artisan election:restore-roster
    exit 0
fi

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
