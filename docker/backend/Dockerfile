# Backend: PHP 8.4 with Apache and CodeIgniter 4. Built from the project folder (see docker-compose.yml).
#   development  tests and Composer included; the code comes from the folder backend/
#   production   only what is needed to run, code inside the image and read-only (docker-compose.production.yml)

FROM php:8.4-apache AS base

# PHP extensions. mbstring, xml, curl, ctype and fileinfo are already part of the base image.
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        unzip libncurses6 libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev; \
    docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype; \
    docker-php-ext-install -j"$(nproc)" mysqli pdo_mysql intl zip gd opcache; \
    rm -rf /var/lib/apt/lists/*; \
    a2enmod rewrite headers; \
    a2dismod --force status autoindex

# Same version as the database server; used by "php spark aaib:backup" and "aaib:restore-test"
COPY --from=mysql:8.4 /usr/bin/mysql /usr/bin/mysqldump /usr/local/bin/

COPY docker/backend/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/backend/php.ini "$PHP_INI_DIR/conf.d/zz-aaib.ini"
COPY --chmod=755 docker/backend/entrypoint.sh /usr/local/bin/aaib-entrypoint

ENV COMPOSER_HOME=/tmp/composer
WORKDIR /var/www/html
RUN chown www-data:www-data /var/www/html
ENTRYPOINT ["aaib-entrypoint"]
CMD ["apache2-foreground"]
EXPOSE 80

# ---------------------------------------------------------------------------------------------
# Packages for production, installed apart so that Composer itself stays out of the final image
FROM base AS packages
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
USER www-data
COPY --chown=www-data:www-data backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader
COPY --chown=www-data:www-data backend/app app
RUN composer dump-autoload --no-dev --classmap-authoritative && sha256sum composer.lock > vendor/.installed-lock

# ---------------------------------------------------------------------------------------------
FROM base AS production
COPY docker/backend/php-production.ini "$PHP_INI_DIR/conf.d/zzz-aaib-production.ini"
# Everything belongs to root: the web server can read the program but cannot change it.
COPY backend/composer.json backend/composer.lock backend/spark ./
COPY --from=packages --chown=root:root /var/www/html/vendor vendor
COPY backend/app app
COPY backend/public public
COPY --chown=www-data:www-data backend/writable writable
RUN chown root:root /var/www/html
USER www-data

# ---------------------------------------------------------------------------------------------
FROM base AS development
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
# Apache, "docker compose exec" and Composer all run as this account and not as root. Otherwise
# "php spark" would create log and cache files that the web server cannot change.
USER www-data
# Own layer: packages are only installed again when composer.json or composer.lock changes
COPY --chown=www-data:www-data backend/composer.json backend/composer.lock ./
RUN composer install --no-interaction --no-progress --no-scripts --no-autoloader
COPY --chown=www-data:www-data backend .
RUN composer dump-autoload --optimize && sha256sum composer.lock > vendor/.installed-lock
