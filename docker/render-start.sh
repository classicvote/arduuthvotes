#!/bin/sh
set -eu
cd /var/www/html
# Render persists the generated secret across deployments. Never rotate it on boot.
if [ -z "${APP_KEY:-}" ]; then
    : "${RENDER_LARAVEL_KEY:?Missing persistent Laravel encryption secret}"
    export APP_KEY="base64:${RENDER_LARAVEL_KEY}"
fi
if [ -z "${APP_URL:-}" ]; then
    : "${RENDER_EXTERNAL_URL:?Set APP_URL to the public HTTPS URL}"
    export APP_URL="$RENDER_EXTERNAL_URL"
fi
if [ "${1:-}" = migrate ]; then
    exec php artisan migrate --force
fi
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
php artisan storage:link --force
php artisan config:cache
exec apache2-foreground
