# syntax=docker/dockerfile:1
#
# HomeFlow production and staging image (ADR 0015). Build from the repository root:
#   docker compose -f docker-compose.prod.yml build
#
# Targets:
#   app  PHP-FPM with the code, Composer packages (no dev) and built frontend assets.
#        The same image runs the queue worker and the scheduler.
#   web  Caddy: HTTPS, static files from public/, PHP requests to app:9000.
#
# Debian trixie: its postgresql-client (17) matches the PostgreSQL 17 server, needed for pg_dump.

FROM node:22-trixie-slim AS assets
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.ts tsconfig.json ./
COPY resources ./resources
RUN npm run build

FROM php:8.4-fpm-trixie AS base
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql redis intl zip pcntl bcmath opcache \
    && apt-get update \
    && apt-get install -y --no-install-recommends postgresql-client age \
    && rm -rf /var/lib/apt/lists/*
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/production/php.ini "$PHP_INI_DIR/conf.d/zz-homeflow.ini"
COPY docker/production/php-fpm.conf /usr/local/etc/php-fpm.d/zz-homeflow.conf
WORKDIR /var/www/html

FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist
COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && php artisan package:discover --ansi

FROM base AS app
COPY --from=vendor /var/www/html /var/www/html
COPY --from=assets /build/public/build /var/www/html/public/build
COPY docker/production/entrypoint.sh /usr/local/bin/homeflow-entrypoint
RUN chmod 0755 /usr/local/bin/homeflow-entrypoint \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
ENTRYPOINT ["homeflow-entrypoint"]
CMD ["php-fpm"]
HEALTHCHECK --interval=30s --timeout=5s --start-period=30s \
    CMD ["php", "-r", "exit(@fsockopen('127.0.0.1', 9000) ? 0 : 1);"]

FROM caddy:2-alpine AS web
COPY docker/production/Caddyfile /etc/caddy/Caddyfile
COPY --from=app /var/www/html/public /var/www/html/public
