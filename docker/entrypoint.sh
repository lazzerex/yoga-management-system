#!/usr/bin/env sh
set -e

PORT="${PORT:-10000}"

printf 'Listen %s\n' "$PORT" > /etc/apache2/ports.conf
sed -i -E "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

php artisan config:cache
php artisan route:cache
php artisan view:cache

if [ "${AUTO_MIGRATE:-true}" = "true" ]; then
    php artisan migrate --force
fi

if [ "${AUTO_SEED_PERMISSIONS:-false}" = "true" ]; then
    php artisan db:seed --class=PermissionSeeder --force
fi

exec apache2-foreground
