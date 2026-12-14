#!/bin/sh
set -e
cd /var/www/app

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chmod -R a+rwX storage bootstrap/cache

if [ "$RUN_MIGRATIONS" = "true" ]; then
    php artisan migrate --force
    php artisan db:seed --force
fi

# Cachés de producción solo en los procesos web (las pruebas y artisan manual leen el .env/entorno vigente)
case "$1" in
    supervisord) php artisan config:cache && php artisan route:cache && php artisan view:cache ;;
esac

exec "$@"
