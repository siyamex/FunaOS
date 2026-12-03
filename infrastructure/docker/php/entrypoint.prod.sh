#!/bin/sh
set -eu

mkdir -p /var/www/html/storage/framework/cache \
         /var/www/html/storage/framework/sessions \
         /var/www/html/storage/framework/views \
         /var/www/html/storage/logs \
         /var/www/html/bootstrap/cache

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

if [ "${1:-php-fpm}" = "php-fpm" ] && [ -n "${APP_KEY:-}" ]; then
    php artisan storage:link --no-interaction >/dev/null 2>&1 || true
    php artisan config:cache --no-interaction
    php artisan route:cache --no-interaction
    php artisan view:cache --no-interaction
fi

exec "$@"
