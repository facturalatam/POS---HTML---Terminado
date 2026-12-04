#!/bin/sh
set -e

cd /var/www/html

# Espera a MySQL y aplica las migraciones pendientes
intentos=0
until php artisan migrate --force; do
  intentos=$((intentos + 1))
  if [ "$intentos" -ge 20 ]; then
    echo "MySQL no respondió a tiempo" >&2
    exit 1
  fi
  echo "Esperando a MySQL..."
  sleep 3
done

php artisan config:cache
php artisan route:cache
php artisan view:cache

chown -R www-data:www-data storage bootstrap/cache

exec "$@"
