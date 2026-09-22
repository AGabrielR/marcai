#!/bin/bash
set -e

role="${CONTAINER_ROLE:-app}"

wait_for_db() {
    until php -r "
        try { new PDO('mysql:host='.getenv('DB_HOST').';port='.(getenv('DB_PORT') ?: 3306), getenv('DB_USERNAME'), getenv('DB_PASSWORD')); }
        catch (Throwable \$e) { exit(1); }
    " 2>/dev/null; do
        echo "aguardando o banco..."
        sleep 2
    done
}

sync_public() {
    [ -d /var/www/html/public-dist ] || return 0

    find /var/www/html/public/build -mindepth 1 -delete 2>/dev/null || true
    cp -a /var/www/html/public-dist/. /var/www/html/public/
}

if [ "$role" = "app" ]; then
    sync_public
    wait_for_db

    php artisan migrate --force
    php artisan storage:link || true

    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    php artisan event:cache

    php artisan queue:restart || true
fi

if [ "$role" != "app" ]; then
    wait_for_db
fi

exec "$@"
