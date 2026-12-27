FROM composer:2 AS vendor
WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-autoloader --ignore-platform-reqs
COPY backend/ ./
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative

FROM php:8.4-apache
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo_pgsql opcache \
    && rm -rf /var/lib/apt/lists/*
COPY docker/php.ini /usr/local/etc/php/conf.d/vatra.ini
COPY docker/apache.conf /etc/apache2/conf-enabled/vatra.conf
COPY docker/entrypoint.sh /usr/local/bin/vatra-entrypoint
WORKDIR /app
COPY --from=vendor /app ./
RUN sed -i 's#/var/www/html#/app/public#' /etc/apache2/sites-available/000-default.conf \
    && mkdir -p var/files && chown -R www-data:www-data var
ENTRYPOINT ["vatra-entrypoint"]
CMD ["apache2-foreground"]
