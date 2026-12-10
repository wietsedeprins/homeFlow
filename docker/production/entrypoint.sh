#!/bin/sh
# HomeFlow container start (ADR 0015): prepare the storage volume and cache the configuration
# from the environment. Migrations are NOT run here: they are an explicit deployment step after a
# backup (docs/RUNBOOK/DEPLOYMENT.md).
set -eu

cd /var/www/html

mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs

if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY is not set. See docs/RUNBOOK/DEPLOYMENT.md." >&2
    exit 1
fi

php artisan config:cache --no-ansi -q
php artisan route:cache --no-ansi -q
php artisan view:cache --no-ansi -q
php artisan event:cache --no-ansi -q

exec "$@"
