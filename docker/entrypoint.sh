#!/usr/bin/env bash
# Entrypoint bersama untuk service app / queue / scheduler.
set -euo pipefail

cd /var/www/html

# Pastikan struktur storage ada (volume bisa kosong saat pertama kali).
mkdir -p storage/framework/{cache/data,sessions,views} storage/app/public storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

if [ -z "${APP_KEY:-}" ]; then
    echo "[entrypoint] APP_KEY belum diset. Isi di .env (php artisan key:generate --show)." >&2
    exit 1
fi

# Tunggu database siap.
echo "[entrypoint] Menunggu database ${DB_HOST}:${DB_PORT:-3306} ..."
for i in $(seq 1 60); do
    if mariadb-admin ping -h"${DB_HOST}" -P"${DB_PORT:-3306}" -u"${DB_USERNAME}" -p"${DB_PASSWORD}" --silent 2>/dev/null; then
        break
    fi
    sleep 2
    if [ "$i" -eq 60 ]; then
        echo "[entrypoint] Database tidak bisa dihubungi." >&2
        exit 1
    fi
done

run_artisan() { su -s /bin/bash www-data -c "php artisan $*"; }

if [ "${CONTAINER_ROLE:-app}" = "app" ]; then
    run_artisan optimize:clear >/dev/null
    if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
        # Ledger migrasi sudah diisi saat init DB (docker/db/02-reference-data.sql),
        # jadi ini hanya menjalankan migrasi BARU.
        run_artisan migrate --force
    fi
fi

run_artisan config:cache
run_artisan route:cache
run_artisan view:cache
run_artisan event:cache

if [ "${CONTAINER_ROLE:-app}" = "app" ]; then
    exec "$@"   # Apache turun privilege ke www-data sendiri
else
    exec setpriv --reuid=www-data --regid=www-data --init-groups "$@"
fi
