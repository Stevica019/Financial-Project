# Production image for the API: Apache + mod_php serving public/.
# Built by Render (see ../render.yaml and ../DEPLOY.md); any Docker host works.
# Configuration comes from environment variables at runtime, never from a baked-in .env.
FROM php:8.4-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev unzip \
    && docker-php-ext-install pdo_pgsql opcache \
    && rm -rf /var/lib/apt/lists/*

# PHP: production defaults, cached bytecode (code never changes inside the container),
# and an upload limit above the 2 MB CSV rule so Laravel's own message is shown.
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf '%s\n' \
        'opcache.enable=1' \
        'opcache.memory_consumption=64' \
        'opcache.validate_timestamps=0' \
        'upload_max_filesize=4M' \
        'post_max_size=8M' \
        'memory_limit=256M' \
        > "$PHP_INI_DIR/conf.d/zz-app.ini"

# Apache: serve public/ on $PORT (Render sets it; 10000 is its default) and allow
# Laravel's .htaccess, which forwards the Authorization header used by the mobile app.
ENV PORT=10000
COPY docker/apache-site.conf /etc/apache2/sites-available/000-default.conf
COPY docker/apache-tuning.conf /etc/apache2/conf-available/zz-app.conf
RUN sed -i 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf \
    && a2enmod rewrite \
    && a2enconf zz-app

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /var/www/html

# Dependencies first so code changes don't reinstall them.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader

COPY . .
RUN composer dump-autoload --no-dev --optimize \
    && mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

COPY docker/start.sh /usr/local/bin/start-app
RUN sed -i 's/\r$//' /usr/local/bin/start-app && chmod +x /usr/local/bin/start-app

EXPOSE 10000
CMD ["start-app"]
