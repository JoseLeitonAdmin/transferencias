# Imagen única para los tres nodos. Se construye con: --build-arg APP=bank | clearing
FROM php:8.4-fpm-alpine

RUN apk add --no-cache nginx supervisor libpq-dev git unzip \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql bcmath pcntl opcache \
    && rm -rf /tmp/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_MEMORY_LIMIT=-1

ARG APP=bank
WORKDIR /var/www/app

# Biblioteca compartida (ruta relativa ../packages/iso20022 desde el composer.json de la app)
COPY packages /var/www/packages

# Dependencias primero para aprovechar la caché de capas
COPY ${APP}/composer.json ${APP}/composer.lock* ./
RUN composer install --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY ${APP}/ ./
RUN composer dump-autoload --optimize --no-interaction \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chmod -R a+rwX storage bootstrap/cache

COPY docker/nginx.conf /etc/nginx/http.d/default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-distribank.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-distribank.conf
COPY docker/supervisord.conf /etc/supervisord.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN sed -i "s/\r$//" /usr/local/bin/entrypoint.sh && chmod +x /usr/local/bin/entrypoint.sh && touch /var/www/app/.env

EXPOSE 80
ENTRYPOINT ["entrypoint.sh"]
CMD ["supervisord", "-c", "/etc/supervisord.conf"]
