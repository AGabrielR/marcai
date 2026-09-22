#!/bin/bash
set -e

cd /var/www/html

ROLE="${CONTAINER_ROLE:-app}"

if [ "$ROLE" = "app" ]; then
    if [ ! -f .env ]; then
        cp .env.example .env
    fi

    if [ ! -f vendor/autoload.php ]; then
        echo "==> Instalando dependencias do Composer"
        composer install --no-interaction --prefer-dist --optimize-autoloader
    fi

    mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
    chmod -R 777 storage bootstrap/cache || true

    if ! grep -q "^APP_KEY=base64" .env; then
        php artisan key:generate --force
    fi

    echo "==> Aguardando MySQL em ${DB_HOST:-mysql}"
    until mysqladmin ping -h"${DB_HOST:-mysql}" -P"${DB_PORT:-3306}" --silent >/dev/null 2>&1; do
        sleep 2
    done

    echo "==> Rodando migrations"
    php artisan migrate --force

    if [ "${DB_SEED:-true}" = "true" ]; then
        php artisan db:seed --force
    fi

    php artisan storage:link >/dev/null 2>&1 || true
    php artisan config:clear >/dev/null 2>&1 || true
else
    echo "==> Aguardando o container app preparar a aplicacao"
    until [ -f vendor/autoload.php ] && grep -q "^APP_KEY=base64" .env 2>/dev/null; do
        sleep 2
    done
fi

exec "$@"
