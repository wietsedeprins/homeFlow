# HomeFlow local development image: PHP 8.4 CLI + Composer + Node 22.
# Used by the app, queue and vite services in docker-compose.yml.
# Not a production image; that one is built separately (see docs/RUNBOOK).

FROM node:22-bookworm-slim AS node

FROM php:8.4-cli-bookworm

ARG UID=1000
ARG GID=1000

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql pgsql redis intl zip pcntl bcmath opcache \
    && apt-get update \
    && apt-get install -y --no-install-recommends git unzip postgresql-client \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

COPY php.ini /usr/local/etc/php/conf.d/zz-homeflow.ini

# Run as an unprivileged user whose IDs match the host user (avoids root-owned files).
RUN groupadd --gid "${GID}" homeflow 2>/dev/null || true \
    && useradd --uid "${UID}" --gid "${GID}" --create-home --shell /bin/bash homeflow 2>/dev/null || true

WORKDIR /var/www/html
USER ${UID}:${GID}

EXPOSE 8000 5173
