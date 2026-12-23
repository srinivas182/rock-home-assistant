# HomeRock AI assistant: PHP-FPM image for app, queue and scheduler.
FROM php:8.3-fpm-bookworm AS base

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libzip-dev libicu-dev libonig-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql zip intl mbstring opcache pcntl bcmath \
    && pecl install redis && docker-php-ext-enable redis \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY deploy/php.ini /usr/local/etc/php/conf.d/zz-assistant.ini

WORKDIR /var/www/html

# Dependencies first for layer caching.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
RUN mkdir -p storage/app/knowledge storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer dump-autoload --optimize --no-dev \
    && APP_KEY=base64:$(head -c 32 /dev/urandom | base64) php artisan filament:assets \
    && chown -R www-data:www-data storage bootstrap/cache

COPY --chmod=755 deploy/entrypoint.sh /usr/local/bin/assistant-entrypoint

USER www-data
EXPOSE 9000
ENTRYPOINT ["assistant-entrypoint"]
CMD ["php-fpm"]
