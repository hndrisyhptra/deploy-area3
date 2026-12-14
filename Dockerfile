# Image produksi IMPACT (Laravel 12 + Apache mod_php + Python GIS worker).
# Dipakai oleh 3 service di docker-compose.yml: app (web), queue, scheduler.

########################################
# 1) Build asset frontend (Vite)
########################################
FROM node:22-bookworm-slim AS assets
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js tailwind.config.js postcss.config.js ./
COPY resources ./resources
RUN npm --ignore-scripts run build

########################################
# 2) Install dependency Composer (tanpa dev)
########################################
FROM composer:2 AS vendor
WORKDIR /build
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist \
        --no-scripts --no-autoloader --ignore-platform-reqs

########################################
# 3) Runtime
########################################
FROM php:8.3-apache-bookworm AS runtime

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

RUN install-php-extensions pdo_mysql gd zip intl bcmath exif opcache pcntl \
    && apt-get update \
    && apt-get install -y --no-install-recommends python3 python3-venv mariadb-client \
    && rm -rf /var/lib/apt/lists/*

# Python worker untuk fitur "GIS to CAD Generator" (KML/KMZ -> DXF)
COPY python-worker/requirements.txt /tmp/requirements.txt
RUN python3 -m venv /opt/gis-venv \
    && /opt/gis-venv/bin/pip install --no-cache-dir -r /tmp/requirements.txt \
    && rm /tmp/requirements.txt

# Apache: document root ke /public, aktifkan rewrite, sembunyikan versi
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && a2enmod rewrite headers remoteip \
    && printf 'ServerName localhost\nServerTokens Prod\nServerSignature Off\nRemoteIPHeader CF-Connecting-IP\nRemoteIPInternalProxy 10.0.0.0/8 172.16.0.0/12 192.168.0.0/16\n' \
        > /etc/apache2/conf-available/dompis.conf \
    && a2enconf dompis

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-dompis.ini

WORKDIR /var/www/html

COPY --from=vendor /build/vendor ./vendor
COPY . .
COPY --from=assets /build/public/build ./public/build

COPY --from=vendor /usr/bin/composer /usr/local/bin/composer
RUN COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-dev --optimize --classmap-authoritative --no-scripts \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
               storage/app/public storage/logs bootstrap/cache \
    && php scripts/stamp-build.php \
    && ln -sfn ../storage/app/public public/storage \
    && mkdir -p /var/www/.config && chown www-data:www-data /var/www/.config \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x docker/entrypoint.sh

ENV GIS_CAD_PYTHON_BIN=/opt/gis-venv/bin/python

ENTRYPOINT ["/var/www/html/docker/entrypoint.sh"]
CMD ["apache2-foreground"]
