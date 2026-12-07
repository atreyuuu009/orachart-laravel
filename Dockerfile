FROM php:8.3-cli

ENV APP_ENV=production \
    COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1 \
    COMPOSER_MEMORY_LIMIT=-1

# Runtime PHP extensions needed by Laravel 12 + this app.
RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libzip-dev \
        libicu-dev \
        libonig-dev \
        libcurl4-openssl-dev \
        libxml2-dev \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql \
        mbstring \
        dom \
        xml \
        curl \
        zip \
        bcmath \
        intl \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY . .

RUN composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader \
    && mkdir -p storage/framework/cache/data \
               storage/framework/sessions \
               storage/framework/views \
               storage/logs \
               bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 8080

# Railway injects PORT. artisan serve is sufficient for a demo deployment.
# route:cache is intentionally skipped: routes/web.php has a closure route.
CMD ["sh", "-c", "php artisan storage:link --force >/dev/null 2>&1 || true; php artisan config:cache || true; php artisan view:cache || true; php artisan serve --host 0.0.0.0 --port ${PORT:-8080}"]
