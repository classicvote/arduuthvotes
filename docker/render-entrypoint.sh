#!/bin/sh
set -eu
# The existing Render preview service has a malformed Docker command override.
# For this exact disposable SQLite preview, use a known startup script instead.
# Normal production services retain the official PHP image entrypoint behavior.
if [ "${DB_CONNECTION:-}" = sqlite ] && [ "${DB_DATABASE:-}" = /var/www/html/database/test.sqlite ]; then
    exec sh /var/www/html/docker/render-start.sh preview
fi
exec docker-php-entrypoint "$@"
