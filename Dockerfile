# syntax=docker/dockerfile:1.7
# Production image for Heroku (container stack). One image serves every process type;
# docker/start.sh picks web / worker / release from Heroku's $DYNO variable.

ARG PHP_VERSION=8.5
ARG NODE_VERSION=22

# ---------- PHP runtime base ----------
FROM php:${PHP_VERSION}-apache AS base

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql intl zip opcache pcntl \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

# ---------- Composer dependencies ----------
FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-scripts --no-autoloader --no-progress

# ---------- Frontend assets (Vite/Tailwind need vendor/filament and pagination views) ----------
FROM node:${NODE_VERSION}-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci
COPY . .
COPY --from=vendor /var/www/html/vendor ./vendor
RUN npm run build

# ---------- Final image ----------
FROM base AS app

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    PORT=8080

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-trophy.ini
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
RUN echo 'Listen ${PORT}' > /etc/apache2/ports.conf \
    && echo 'ServerName localhost' > /etc/apache2/conf-enabled/servername.conf \
    # The base image disables mpm_event by deleting symlinks in a later layer; Heroku's runtime
    # does not honour those deletions ("More than one MPM loaded"). Materialise the resolved
    # *-enabled sets into new directories so the config never depends on deleted files.
    && for d in mods conf sites; do \
         mkdir -p /etc/apache2/$d-active && cp -L /etc/apache2/$d-enabled/* /etc/apache2/$d-active/; \
       done \
    && sed -i -E 's#(mods|conf|sites)-enabled#\1-active#g' /etc/apache2/apache2.conf \
    && ls /etc/apache2/mods-active | grep -c '^mpm_.*\.load$' | grep -qx 1 \
    && apache2ctl -t -D FOREGROUND 2>&1 | grep -q 'Syntax OK' || (echo 'Apache config check failed' >&2; exit 1)

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --from=vendor /var/www/html/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build

# Autoloader + package discovery + Filament assets, then fail the build if PHP/extensions are too old.
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer dump-autoload --no-dev --optimize --classmap-authoritative --no-interaction \
    && composer check-platform-reqs --no-dev \
    && php artisan view:cache \
    && rm /usr/local/bin/composer \
    # Heroku runs containers as an arbitrary non-root user.
    && chmod -R a+rwX storage bootstrap/cache /var/run/apache2 /var/lock/apache2 /var/log/apache2

COPY --chmod=755 docker/start.sh /usr/local/bin/trophy-start

ENTRYPOINT ["/usr/local/bin/trophy-start"]
CMD []
