#!/bin/sh
# Container entrypoint: prepare Laravel with the runtime environment, then serve.
set -e
cd /var/www/html

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY is not set. Generate one with: php artisan key:generate --show" >&2
    exit 1
fi

# Render provides the public https URL; an explicit APP_URL still wins.
if [ -z "$APP_URL" ] && [ -n "$RENDER_EXTERNAL_URL" ]; then
    export APP_URL="$RENDER_EXTERNAL_URL"
fi

# Caches config, routes, events and views from the environment Render injects.
php artisan optimize
# Apply pending migrations. Fails the start (and the deploy) if the database is unreachable.
php artisan migrate --force --no-interaction
# Files written above belong to root; Apache's workers run as www-data.
chown -R www-data:www-data storage bootstrap/cache

exec apache2-foreground
